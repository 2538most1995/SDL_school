<?php

namespace App\Domain\Students\Services;

use App\Domain\Students\Models\Grade;
use App\Domain\Students\Models\Student;
use App\Domain\Students\Repositories\StudentRepository;
use App\Domain\Students\Repositories\TermStudentRepository;
use App\Domain\Students\Support\AcademicTerm;
use App\Domain\Students\Support\CurriculumCatalog;
use App\Domain\Students\Support\StudentGroupOptions;
use App\Models\District;
use App\Models\User;
use App\Services\Learning\ImportedScoreEditService;
use App\Support\ThaiAdministrativeAreaLookup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final readonly class Ksn4ExportService
{
    public const MAX_BOOKLETS = 60;

    public const MAX_STUDENT_ROWS = 3000;

    public const ROWS_PER_SCORE_PAGE = 18;

    private const ASSESSMENT_HEADERS = [
        'บันทึกการเรียนรู้',
        'บันทึกการฝึกทักษะ',
        'รายงาน/รายงานเชิงปฏิบัติการ',
        'แบบฝึกหัด',
        'แฟ้มสะสมงาน',
        'ผลงาน/ชิ้นงาน',
        'โครงงาน',
        'ทดสอบย่อย',
        'อื่นๆ',
    ];

    public function __construct(
        private StudentDirectoryService $directory,
        private StudentRepository $repository,
        private ThaiAdministrativeAreaLookup $areaLookup,
    ) {}

    /**
     * Return scoped terms, levels, groups, and registered subjects for the กศน.4 print modal.
     *
     * @param  array{term?: ?string, level?: ?int, group?: ?string}  $filters
     * @return array<string, mixed>
     */
    public function options(User $viewer, array $filters = []): array
    {
        $this->assertStaff($viewer);

        $districtId = $this->districtId($viewer);
        $terms = $this->availableTerms($viewer, $districtId);
        $requestedTerm = trim((string) ($filters['term'] ?? ''));
        $selectedTerm = $requestedTerm !== ''
            ? (AcademicTerm::normalize($requestedTerm) ?? ($terms[0] ?? null))
            : ($terms[0] ?? null);

        $accessible = $this->directory->accessibleStudents($viewer, $selectedTerm);

        $levelMap = [];
        foreach ($accessible as $student) {
            $levelMap[$student->level] = CurriculumCatalog::levelLabel($student->level);
        }
        ksort($levelMap);

        $requestedLevel = isset($filters['level']) && $filters['level'] !== '' ? (int) $filters['level'] : null;
        $selectedLevel = $requestedLevel !== null && in_array($requestedLevel, [1, 2, 3], true)
            ? $requestedLevel
            : (array_key_first($levelMap) !== null ? (int) array_key_first($levelMap) : null);

        $levelStudents = $selectedLevel === null
            ? []
            : array_values(array_filter(
                $accessible,
                static fn (Student $student): bool => $student->level === $selectedLevel,
            ));

        $groups = $this->summarizeGroups($levelStudents);
        $selectedGroup = trim((string) ($filters['group'] ?? ''));
        if ($selectedGroup !== '' && ! $this->groupExists($groups, $selectedGroup)) {
            $selectedGroup = '';
        }

        $scopedStudents = $selectedGroup === ''
            ? $levelStudents
            : array_values(array_filter(
                $levelStudents,
                static fn (Student $student): bool => StudentGroupOptions::matches($student, $selectedGroup),
            ));

        $subjects = $this->summarizeRegisteredSubjects($scopedStudents, $selectedTerm);

        return [
            'terms' => $terms,
            'selected_term' => $selectedTerm,
            'levels' => array_map(
                static fn (int $value, string $label): array => ['value' => $value, 'label' => $label],
                array_keys($levelMap),
                array_values($levelMap),
            ),
            'selected_level' => $selectedLevel,
            'groups' => $groups,
            'selected_group' => $selectedGroup,
            'subjects' => $subjects,
        ];
    }

    /**
     * Build complete กศน.4 booklet payloads ready for PDF rendering.
     *
     * @param  array{mode: string, term?: ?string, level: int, group?: ?string, subject_code?: ?string, layout?: ?string, include_scores?: bool}  $filters
     * @return array<string, mixed>
     */
    public function build(User $viewer, array $filters): array
    {
        $this->assertStaff($viewer);

        $mode = (string) ($filters['mode'] ?? 'subject');
        $level = (int) ($filters['level'] ?? 0);
        abort_unless(in_array($level, [1, 2, 3], true), 422, 'กรุณาเลือกระดับการศึกษา');

        $groupFilter = trim((string) ($filters['group'] ?? ''));
        $subjectFilter = trim((string) ($filters['subject_code'] ?? ''));
        $layout = ($filters['layout'] ?? 'full') === 'compact' ? 'compact' : 'full';
        $includeScores = (bool) ($filters['include_scores'] ?? true);

        if ($mode === 'group_all') {
            abort_if($groupFilter === '', 422, 'กรุณาเลือกกลุ่มเรียนก่อนพิมพ์รายวิชาทั้งหมดของกลุ่ม');
        } else {
            abort_if($subjectFilter === '', 422, 'กรุณาเลือกรายวิชาที่ต้องการพิมพ์ กศน.4');
        }

        $districtId = $this->districtId($viewer);
        $terms = $this->availableTerms($viewer, $districtId);
        $requestedTerm = trim((string) ($filters['term'] ?? ''));
        $selectedTerm = $requestedTerm !== ''
            ? (AcademicTerm::normalize($requestedTerm) ?? $requestedTerm)
            : ($terms[0] ?? null);
        abort_if($selectedTerm === null || $selectedTerm === '', 404, 'ไม่พบภาคเรียนที่มีข้อมูลลงทะเบียน');

        $accessible = $this->directory->accessibleStudents($viewer, $selectedTerm);
        $scopedStudents = array_values(array_filter(
            $accessible,
            static function (Student $student) use ($level, $groupFilter): bool {
                if ($student->level !== $level) {
                    return false;
                }

                return $groupFilter === '' || StudentGroupOptions::matches($student, $groupFilter);
            },
        ));

        abort_if($scopedStudents === [], 404, 'ไม่พบนักศึกษาตามระดับชั้นและกลุ่มเรียนที่เลือก');

        $gradesByStudent = $this->repository->gradesForMany($scopedStudents);

        // Organize normal (non-transferred, non-remedial) registrations by group + subject.
        /** @var array<string, array{group_code: string, group_name: string, subject_code: string, subject_name: string, entries: array<string, array{student: Student, grade: Grade}>}> $buckets */
        $buckets = [];
        foreach ($scopedStudents as $student) {
            $studentKey = "{$student->districtId}|{$student->level}|{$student->code}";
            foreach ($gradesByStudent[$studentKey] ?? [] as $grade) {
                if (! $this->isRegularRegistrationForTerm($grade, $selectedTerm)) {
                    continue;
                }
                if ($mode === 'subject' && $grade->subjectCode !== $subjectFilter) {
                    continue;
                }

                $groupKey = $this->groupKey($student);
                $bucketKey = $groupKey.'|'.$grade->subjectCode;
                if (! isset($buckets[$bucketKey])) {
                    $buckets[$bucketKey] = [
                        'group_code' => $student->groupCode,
                        'group_name' => $student->groupName,
                        'subject_code' => $grade->subjectCode,
                        'subject_name' => $grade->subjectName,
                        'entries' => [],
                    ];
                }

                $existing = $buckets[$bucketKey]['entries'][$student->code] ?? null;
                if ($existing === null || $this->gradeRichness($grade) > $this->gradeRichness($existing['grade'])) {
                    $buckets[$bucketKey]['entries'][$student->code] = [
                        'student' => $student,
                        'grade' => $grade,
                    ];
                }
            }
        }

        abort_if($buckets === [], 404, 'ไม่พบรายชื่อนักศึกษาที่ลงทะเบียนตามเงื่อนไขที่เลือก');

        $orderedBuckets = array_values($buckets);
        usort($orderedBuckets, static fn (array $left, array $right): int => strnatcasecmp(
            $left['group_code'] ?: $left['group_name'],
            $right['group_code'] ?: $right['group_name'],
        ) ?: strnatcasecmp($left['subject_code'], $right['subject_code']));

        abort_if(
            count($orderedBuckets) > self::MAX_BOOKLETS,
            422,
            'จำนวนชุดเอกสาร กศน.4 เกิน '.self::MAX_BOOKLETS.' ชุด กรุณาเลือกกลุ่มเรียนหรือรายวิชาให้แคบลง',
        );

        $totalRows = 0;
        foreach ($orderedBuckets as $bucket) {
            $totalRows += count($bucket['entries']);
        }
        abort_if(
            $totalRows > self::MAX_STUDENT_ROWS,
            422,
            'จำนวนรายชื่อนักศึกษารวมเกิน '.self::MAX_STUDENT_ROWS.' รายการ กรุณาแบ่งพิมพ์ทีละกลุ่มหรือรายวิชา',
        );

        $schoolMeta = $this->resolveSchoolMetadata($districtId);
        $subjectRatios = $this->loadSubjectRatios($districtId, $level);
        [$termNo, $termYear] = $this->splitTerm($selectedTerm);
        $levelTitle = CurriculumCatalog::levelDocumentTitle($level);

        $booklets = [];
        foreach ($orderedBuckets as $bucket) {
            $entries = array_values($bucket['entries']);
            usort($entries, static fn (array $a, array $b): int => strnatcasecmp($a['student']->code, $b['student']->code));

            $ratio = $subjectRatios[$bucket['subject_code']] ?? ['midterm' => 60, 'final' => 40];
            $passedCount = 0;
            $rows = [];

            foreach ($entries as $index => $entry) {
                /** @var Student $student */
                $student = $entry['student'];
                /** @var Grade $grade */
                $grade = $entry['grade'];

                if ($grade->isPassed()) {
                    $passedCount++;
                }

                $assessments = array_slice(array_pad($grade->assessmentScores, 9, null), 0, 9);
                $gradeText = $includeScores ? $this->formatGrade($grade->grade) : '';

                $rows[] = [
                    'number' => $index + 1,
                    'student_code_raw' => $student->code,
                    'student_code' => self::formatStudentCode($student->code),
                    'full_name' => $this->formatOfficialName($student),
                    'assessments' => $includeScores
                        ? array_map(self::formatScore(...), $assessments)
                        : array_fill(0, 9, ''),
                    'midterm_score' => $includeScores ? self::formatScore($grade->courseworkScore) : '',
                    'final_exam_score' => $includeScores ? self::formatScore($grade->finalExamScore) : '',
                    'total_score' => $includeScores ? self::formatScore($grade->totalScore) : '',
                    'grade' => $gradeText,
                    'grade_is_red' => $includeScores && self::isRedGrade($gradeText),
                    'remark' => '',
                ];
            }

            $studentCount = count($rows);
            $chunks = array_chunk($rows, self::ROWS_PER_SCORE_PAGE);
            $totalPages = max(1, count($chunks));
            $scorePages = [];
            foreach ($chunks as $pageIndex => $chunk) {
                $scorePages[] = [
                    'page_number' => $pageIndex + 1,
                    'total_pages' => $totalPages,
                    'rows' => $chunk,
                ];
            }

            $booklets[] = [
                'level' => $level,
                'level_title' => $levelTitle,
                'term' => $selectedTerm,
                'term_no' => $termNo,
                'term_year' => $termYear,
                'school_name' => $schoolMeta['school_name'],
                'district_name' => $schoolMeta['district_name'],
                'province_name' => $schoolMeta['province_name'],
                'group_code' => $bucket['group_code'],
                'group_name' => $bucket['group_name'],
                'group_display' => self::formatGroupDisplay($bucket['group_code'], $bucket['group_name']),
                'subject_code' => $bucket['subject_code'],
                'subject_name' => $bucket['subject_name'],
                'midterm_ratio' => $ratio['midterm'],
                'final_ratio' => $ratio['final'],
                'total_students' => $studentCount,
                'passed_students' => $includeScores ? (string) $passedCount : '',
                'failed_students' => $includeScores ? (string) ($studentCount - $passedCount) : '',
                'score_pages' => $scorePages,
            ];
        }

        $garudaPath = resource_path('images/garuda-ksn4.png');

        return [
            'mode' => $mode,
            'layout' => $layout,
            'include_scores' => $includeScores,
            'level' => $level,
            'term' => $selectedTerm,
            'group' => $groupFilter,
            'subject_code' => $subjectFilter,
            'booklet_count' => count($booklets),
            'total_rows' => $totalRows,
            'assessment_headers' => self::ASSESSMENT_HEADERS,
            'garuda_path' => is_file($garudaPath) ? $garudaPath : null,
            'booklets' => $booklets,
        ];
    }

    public static function formatStudentCode(string $code): string
    {
        $clean = trim($code);
        if (preg_match('/^\d{10}$/', $clean) === 1) {
            return substr($clean, 0, 4).'-'.substr($clean, 4, 5).'-'.substr($clean, 9, 1);
        }

        return $clean;
    }

    public static function formatGroupDisplay(string $groupCode, string $groupName): string
    {
        $code = trim($groupCode);
        $name = trim($groupName);
        if ($code === '') {
            return $name;
        }
        if ($name === '' || $name === $code) {
            return $code;
        }
        if (str_starts_with($name, $code)) {
            return $name;
        }

        return $code.'   '.$name;
    }

    public static function formatScore(?float $value): string
    {
        if ($value === null || ! is_finite($value)) {
            return '';
        }

        $rounded = round($value, 2);
        if (abs($rounded - round($rounded)) < 0.00001) {
            return (string) (int) round($rounded);
        }

        return rtrim(rtrim(number_format($rounded, 2, '.', ''), '0'), '.');
    }

    public static function isRedGrade(string $grade): bool
    {
        return in_array(trim($grade), ['0', 'ข', 'ขส', 'มส', 'มผ'], true);
    }

    private function assertStaff(User $viewer): void
    {
        abort_unless(in_array($viewer->role, ['teacher', 'admin', 'super_admin'], true), 403, 'ไม่มีสิทธิ์พิมพ์เอกสาร กศน.4');
    }

    private function districtId(User $viewer): int
    {
        return $viewer->relationLoaded('selectedDistrictContext')
            ? (int) $viewer->getRelation('selectedDistrictContext')
            : (int) $viewer->district_id;
    }

    /** @return list<string> */
    private function availableTerms(User $viewer, int $districtId): array
    {
        $terms = [];
        if ($this->repository instanceof TermStudentRepository && $districtId > 0) {
            $terms = $this->repository->availableTerms([$districtId]);
        }
        if ($terms === []) {
            $accessible = $this->directory->accessibleStudents($viewer);
            $gradesByStudent = $this->repository->gradesForMany($accessible);
            $seen = [];
            foreach ($gradesByStudent as $grades) {
                foreach ($grades as $grade) {
                    $normalized = AcademicTerm::normalize($grade->term);
                    if ($normalized !== null) {
                        $seen[$normalized] = true;
                    }
                }
            }
            $terms = array_keys($seen);
        }
        $terms = array_values(array_unique(array_filter($terms)));
        usort($terms, static fn (string $left, string $right): int => AcademicTerm::compare($right, $left));

        return $terms;
    }

    /**
     * @param  list<Student>  $students
     * @return list<array{code: string, name: string, label: string, student_count: int}>
     */
    private function summarizeGroups(array $students): array
    {
        $groups = [];
        foreach ($students as $student) {
            $key = $this->groupKey($student);
            if ($key === '') {
                continue;
            }
            if (! isset($groups[$key])) {
                $groups[$key] = [
                    'code' => $student->groupCode !== '' ? $student->groupCode : $student->groupName,
                    'name' => $student->groupName !== '' ? $student->groupName : $student->groupCode,
                    'label' => self::formatGroupDisplay($student->groupCode, $student->groupName),
                    'student_count' => 0,
                ];
            }
            $groups[$key]['student_count']++;
        }

        $list = array_values($groups);
        usort($list, static fn (array $left, array $right): int => strnatcasecmp($left['code'], $right['code'])
            ?: strnatcasecmp($left['name'], $right['name']));

        return $list;
    }

    /** @param list<array{code: string, name: string, label: string, student_count: int}> $groups */
    private function groupExists(array $groups, string $value): bool
    {
        foreach ($groups as $group) {
            if ($group['code'] === $value || $group['name'] === $value) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<Student>  $students
     * @return list<array{code: string, name: string, student_count: int, group_count: int}>
     */
    private function summarizeRegisteredSubjects(array $students, ?string $selectedTerm): array
    {
        if ($students === [] || $selectedTerm === null) {
            return [];
        }

        $gradesByStudent = $this->repository->gradesForMany($students);
        $subjects = [];
        foreach ($students as $student) {
            $studentKey = "{$student->districtId}|{$student->level}|{$student->code}";
            $groupKey = $this->groupKey($student);
            foreach ($gradesByStudent[$studentKey] ?? [] as $grade) {
                if (! $this->isRegularRegistrationForTerm($grade, $selectedTerm)) {
                    continue;
                }
                $code = $grade->subjectCode;
                if (! isset($subjects[$code])) {
                    $subjects[$code] = [
                        'code' => $code,
                        'name' => $grade->subjectName,
                        'students' => [],
                        'groups' => [],
                    ];
                }
                $subjects[$code]['students'][$student->code] = true;
                $subjects[$code]['groups'][$groupKey] = true;
            }
        }

        $list = array_map(
            static fn (array $item): array => [
                'code' => $item['code'],
                'name' => $item['name'],
                'student_count' => count($item['students']),
                'group_count' => count($item['groups']),
            ],
            array_values($subjects),
        );
        usort($list, static fn (array $left, array $right): int => strnatcasecmp($left['code'], $right['code']));

        return $list;
    }

    private function isRegularRegistrationForTerm(Grade $grade, string $selectedTerm): bool
    {
        return ! $grade->transferred
            && ! $grade->remedial
            && AcademicTerm::normalize($grade->term) === $selectedTerm;
    }

    private function gradeRichness(Grade $grade): int
    {
        $score = 0;
        if ($grade->grade !== null && trim($grade->grade) !== '' && trim($grade->grade) !== '-') {
            $score += 100;
        }
        if ($grade->totalScore !== null) {
            $score += 20;
        }
        if ($grade->finalExamScore !== null) {
            $score += 10;
        }
        if ($grade->courseworkScore !== null) {
            $score += 10;
        }
        foreach ($grade->assessmentScores as $item) {
            if ($item !== null) {
                $score++;
            }
        }

        return $score;
    }

    private function groupKey(Student $student): string
    {
        return trim($student->groupCode !== '' ? $student->groupCode : $student->groupName);
    }

    private function formatOfficialName(Student $student): string
    {
        $front = trim($student->prefix.$student->firstName);
        $last = trim($student->lastName);

        return $last === '' ? $front : ($front !== '' ? "{$front}  {$last}" : $last);
    }

    private function formatGrade(?string $grade): string
    {
        $clean = trim((string) $grade);

        return $clean === '-' ? '' : $clean;
    }

    /** @return array{0: string, 1: string} */
    private function splitTerm(string $term): array
    {
        $normalized = AcademicTerm::normalize($term) ?? trim($term);
        if (preg_match('/^([1-4])\/(2\d{3})$/', $normalized, $match) === 1) {
            return [$match[1], $match[2]];
        }

        return ['', ''];
    }

    /** @return array{school_name: string, district_name: string, province_name: string} */
    private function resolveSchoolMetadata(int $districtId): array
    {
        $district = $districtId > 0 ? District::query()->find($districtId) : null;
        $rawName = trim((string) ($district?->name ?? ''));
        $schoolName = CurriculumCatalog::formatDistrictCenterName($rawName !== '' ? $rawName : null);
        $bareDistrict = $this->stripDistrictPrefixes($rawName);

        $schoolCode = trim((string) ($district?->school_code ?? ''));
        if ($schoolCode === '' && $districtId > 0 && config('system_data.enabled')) {
            $schoolCode = $this->detectSchoolCodeFromBatch($districtId) ?? '';
        }

        $provinceName = '';
        if (preg_match('/^\d{10}$/', $schoolCode) === 1) {
            $area = $this->areaLookup->districtForCode(substr($schoolCode, 2, 4));
            if ($area !== null) {
                if ($bareDistrict === '') {
                    $bareDistrict = $area['district'];
                }
                $provinceName = $area['province'];
            } else {
                $provinceName = $this->areaLookup->provinceForCode(substr($schoolCode, 2, 2)) ?? '';
            }
        }
        if ($provinceName === '' && $bareDistrict !== '') {
            $provinceName = $this->areaLookup->provinceForDistrict($bareDistrict) ?? '';
        }

        return [
            'school_name' => $schoolName,
            'district_name' => $bareDistrict,
            'province_name' => $provinceName,
        ];
    }

    private function stripDistrictPrefixes(string $rawName): string
    {
        $name = trim($rawName);
        $prefixes = [
            'ศูนย์ส่งเสริมการเรียนรู้ระดับอำเภอ',
            'ศูนย์ส่งเสริมการเรียนรู้อำเภอ',
            'สกร.ระดับอำเภอ',
            'สกร.อำเภอ',
            'สกร.อ.',
            'กศน.ระดับอำเภอ',
            'กศน.อำเภอ',
            'กศน.อ.',
            'อำเภอ',
            'เขต',
        ];
        $changed = true;
        while ($changed) {
            $changed = false;
            foreach ($prefixes as $prefix) {
                if (str_starts_with($name, $prefix)) {
                    $name = trim(substr($name, strlen($prefix)));
                    $changed = true;
                    break;
                }
            }
        }

        return $name;
    }

    private function detectSchoolCodeFromBatch(int $districtId): ?string
    {
        $batch = ImportedScoreEditService::currentBatch($districtId);
        if ($batch === null) {
            return null;
        }
        $prefix = 'db_'.$batch.'_';
        foreach (Schema::getTableListing() as $table) {
            $name = str_contains($table, '.') ? substr($table, strrpos($table, '.') + 1) : $table;
            if (preg_match('/^'.preg_quote($prefix, '/').'([0-9]{10})_group$/', $name, $match) === 1) {
                return $match[1];
            }
        }

        return null;
    }

    /** @return array<string, array{midterm: int, final: int}> */
    private function loadSubjectRatios(int $districtId, int $level): array
    {
        if ($districtId <= 0 || ! config('system_data.enabled')) {
            return [];
        }
        $batch = ImportedScoreEditService::currentBatch($districtId);
        if ($batch === null) {
            return [];
        }
        $table = 'db_'.$batch.'_'.$level.'_subject';
        if (! Schema::hasTable($table)) {
            return [];
        }

        $columns = array_map('strtolower', Schema::getColumnListing($table));
        if (! in_array('midterm', $columns, true) || ! in_array('final', $columns, true)) {
            return [];
        }
        $codeCol = in_array('_perf_sub', $columns, true) ? '_perf_sub' : (in_array('sub_code', $columns, true) ? 'sub_code' : null);
        if ($codeCol === null) {
            return [];
        }
        $select = [$codeCol.' as code', 'midterm', 'final'];
        $hasDefFlag = in_array('defmidfin', $columns, true);
        if ($hasDefFlag) {
            $select[] = 'defmidfin';
        }

        $ratios = [];
        foreach (DB::table($table)->select($select)->get() as $row) {
            $code = trim((string) ($row->code ?? ''));
            if ($code === '') {
                continue;
            }
            if ($hasDefFlag) {
                $flag = strtoupper(trim((string) ($row->defmidfin ?? '')));
                if (in_array($flag, ['1', 'T', 'Y', 'TRUE'], true)) {
                    continue;
                }
            }
            if (! is_numeric($row->midterm) || ! is_numeric($row->final)) {
                continue;
            }
            $mid = (int) round((float) $row->midterm);
            $fin = (int) round((float) $row->final);
            if ($mid > 0 && $fin > 0 && ($mid + $fin) === 100) {
                $ratios[$code] = ['midterm' => $mid, 'final' => $fin];
            }
        }

        return $ratios;
    }
}
