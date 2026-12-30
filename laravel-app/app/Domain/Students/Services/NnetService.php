<?php

namespace App\Domain\Students\Services;

use App\Domain\Students\Models\NnetRosterEntry;
use App\Domain\Students\Models\Student;
use App\Domain\Students\Repositories\NnetRosterRepository;
use App\Domain\Students\Repositories\StudentRepository;
use App\Domain\Students\Support\StudentAccessScope;
use App\Domain\Students\Support\StudentIdentityGuard;
use App\Models\District;
use App\Models\NnetResult;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class NnetService
{
    public const DEFAULT_SUBJECT_NAMES = [
        'ทักษะการเรียนรู้',
        'ความรู้พื้นฐาน',
        'การประกอบอาชีพ',
        'ทักษะการดำเนินชีวิต',
        'การพัฒนาสังคม',
    ];

    public function __construct(
        private readonly StudentRepository $studentRepository
    ) {}

    public static function levelLabel(int $level): string
    {
        return match ($level) {
            1 => 'ประถมศึกษา',
            2 => 'มัธยมศึกษาตอนต้น',
            3 => 'มัธยมศึกษาตอนปลาย',
            default => "ระดับชั้น {$level}",
        };
    }

    public static function parseLevel(?string $raw): int
    {
        $text = trim((string) $raw);
        if ($text === '1' || str_contains($text, 'ประถม')) {
            return 1;
        }
        if ($text === '2' || str_contains($text, 'มัธยมศึกษาตอนต้น') || str_contains($text, 'ม.ต้น')) {
            return 2;
        }
        if ($text === '3' || str_contains($text, 'มัธยมศึกษาตอนปลาย') || str_contains($text, 'ม.ปลาย')) {
            return 3;
        }

        return 2; // Default to ม.ต้น if not clear
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function listRecords(array $filters, User $user): array
    {
        $districtId = $this->resolveDistrictId($filters['district_id'] ?? null, $user);

        $query = NnetResult::query();

        if ($districtId !== null) {
            $query->where('district_id', $districtId);
        }

        if ($user->role === 'student') {
            $hasScope = $this->applyStudentScope($query, $user);
            if (! $hasScope) {
                return ['items' => [], 'total' => 0, 'meta' => []];
            }
        }

        $optionsQuery = clone $query;
        $this->applyTeacherScope($optionsQuery, $user);
        $this->applyTeacherScope($query, $user, trim((string) ($filters['group'] ?? '')));

        if (! empty($filters['education_level'])) {
            $query->where('education_level', (int) $filters['education_level']);
        }

        if (! empty($filters['academic_year'])) {
            $query->where('academic_year', trim((string) $filters['academic_year']));
        }

        if (! empty($filters['round'])) {
            $query->where('round', (int) $filters['round']);
        }

        if (! empty($filters['status'])) {
            if ($filters['status'] === 'scored') {
                $query->where('has_score', true);
            } elseif ($filters['status'] === 'absent') {
                $query->where('has_score', false);
            }
        }

        if (! empty($filters['group']) && $user->role !== 'teacher') {
            $grp = trim((string) $filters['group']);
            $query->where(function ($q) use ($grp): void {
                $q->where('group_code', $grp)
                    ->orWhere('group_name', $grp);
            });
        }

        if (! empty($filters['search'])) {
            $s = trim((string) $filters['search']);
            $query->where(function ($q) use ($s): void {
                $q->where('student_name', 'like', "%{$s}%")
                    ->orWhere('citizen_id', 'like', "%{$s}%")
                    ->orWhere('student_code', 'like', "%{$s}%")
                    ->orWhere('seat_no', 'like', "%{$s}%")
                    ->orWhere('group_name', 'like', "%{$s}%");
            });
        }

        $sortField = $filters['sort_by'] ?? 'seat_no';
        $sortDirection = strtolower((string) ($filters['sort_direction'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';

        $allowedSorts = ['seat_no', 'student_name', 'total_score', 'citizen_id', 'student_code', 'education_level', 'created_at'];
        if (! in_array($sortField, $allowedSorts, true)) {
            $sortField = 'seat_no';
        }

        $query->orderBy($sortField, $sortDirection)->orderBy('id', 'asc');

        $pageSize = isset($filters['page_size']) ? (int) $filters['page_size'] : 50;
        if ($pageSize <= 0 || $pageSize > 500) {
            $pageSize = 50;
        }

        /** @var LengthAwarePaginator $paginator */
        $paginator = $query->paginate($pageSize);

        // Fetch distinct filter options
        $availableYears = (clone $optionsQuery)
            ->distinct()
            ->pluck('academic_year')
            ->sortDesc()
            ->values()
            ->all();

        if ($user->role === 'teacher') {
            $roster = $this->teacherReportIndex($user);
            foreach ($paginator->items() as $record) {
                $this->setTeacherReportFields($record, $roster);
            }
            $availableGroups = array_values(array_unique(array_map(fn (Student|NnetRosterEntry $student): string => $student->groupName ?: $student->groupCode, $roster)));
            sort($availableGroups, SORT_NATURAL | SORT_FLAG_CASE);
        } else {
            $availableGroups = (clone $optionsQuery)
                ->whereNotNull('group_name')
                ->where('group_name', '!=', '')
                ->distinct()
                ->pluck('group_name')
                ->sort()
                ->values()
                ->all();
        }

        return [
            'items' => $paginator->items(),
            'total' => $paginator->total(),
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'page_size' => $paginator->perPage(),
            'available_years' => $availableYears,
            'available_groups' => $availableGroups,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function summary(array $filters, User $user): array
    {
        $districtId = $this->resolveDistrictId($filters['district_id'] ?? null, $user);

        $query = NnetResult::query();

        if ($districtId !== null) {
            $query->where('district_id', $districtId);
        }

        $this->applyTeacherScope($query, $user, trim((string) ($filters['group'] ?? '')));

        $specificLevel = ! empty($filters['education_level']) ? (int) $filters['education_level'] : null;
        if ($specificLevel !== null) {
            $query->where('education_level', $specificLevel);
        }

        if (! empty($filters['academic_year'])) {
            $query->where('academic_year', trim((string) $filters['academic_year']));
        }

        if (! empty($filters['round'])) {
            $query->where('round', (int) $filters['round']);
        }

        if (! empty($filters['group']) && $user->role !== 'teacher') {
            $grp = trim((string) $filters['group']);
            $query->where(function ($q) use ($grp): void {
                $q->where('group_code', $grp)
                    ->orWhere('group_name', $grp);
            });
        }

        if ($user->role === 'student') {
            $this->applyStudentScope($query, $user);
        }

        /** @var Collection<int, NnetResult> $records */
        $records = $query->get();

        $totalCount = $records->count();
        $scoredRecords = $records->filter(fn (NnetResult $r): bool => $r->has_score && $r->total_score !== null);
        $scoredCount = $scoredRecords->count();
        $absentCount = $totalCount - $scoredCount;

        $maxTotalScore = $scoredCount > 0 ? (float) $scoredRecords->max('total_score') : 0.0;
        $minTotalScore = $scoredCount > 0 ? (float) $scoredRecords->min('total_score') : 0.0;

        // -----------------------------------------------------------------
        // กรณีที่ 1: เลือกระดับชั้นเฉพาะ (ประถม, ม.ต้น หรือ ม.ปลาย)
        // -----------------------------------------------------------------
        if ($specificLevel !== null) {
            $firstWithSubjects = $records->first(fn (NnetResult $r): bool => ! empty($r->subject_codes));
            $subjectCodes = $firstWithSubjects?->subject_codes ?? $this->defaultSubjectCodes($specificLevel);
            $subjectNames = $firstWithSubjects?->subject_names ?? [];

            $subjectStats = [];
            $bestSubject = null;
            $bestAvg = -1.0;
            $totalScoresCount = 0;

            foreach ($subjectCodes as $idx => $code) {
                $codeStr = (string) $code;
                $name = $subjectNames[$codeStr] ?? ($subjectNames[$idx] ?? (self::DEFAULT_SUBJECT_NAMES[$idx] ?? "สาระที่ {$codeStr}"));

                $scoresForSubject = [];
                foreach ($scoredRecords as $rec) {
                    $score = $this->extractSubjectScore($rec, $idx, $codeStr);
                    if ($score !== null) {
                        $scoresForSubject[] = $score;
                    }
                }

                $count = count($scoresForSubject);
                $totalScoresCount += $count;
                $avg = $count > 0 ? round(array_sum($scoresForSubject) / $count, 2) : 0.0;
                $max = $count > 0 ? max($scoresForSubject) : 0.0;
                $min = $count > 0 ? min($scoresForSubject) : 0.0;

                if ($count > 0 && $avg > $bestAvg) {
                    $bestAvg = $avg;
                    $bestSubject = [
                        'code' => $codeStr,
                        'name' => $name,
                        'avg' => $avg,
                    ];
                }

                $subjectStats[] = [
                    'code' => $codeStr,
                    'name' => $name,
                    'average' => $avg,
                    'max' => $max,
                    'min' => $min,
                    'percentage' => min(100.0, max(0.0, $avg)),
                ];
            }

            // ค่าเฉลี่ยรวม: เอาคะแนนเฉลี่ยจำแนกตามแต่ละสาระบวกกัน แล้วหารด้วยจำนวนสาระ
            $subjectAverages = array_column($subjectStats, 'average');
            $subjectCount = count($subjectAverages);
            if ($totalScoresCount > 0 && $subjectCount > 0) {
                $avgTotalScore = round(array_sum($subjectAverages) / $subjectCount, 2);
            } else {
                $avgTotalScore = $scoredCount > 0 ? round((float) $scoredRecords->avg('total_score'), 2) : 0.0;
            }

            $maxSubjectScore = 0.0;
            $maxSubjectScoreName = '';
            $maxSubjectScoreCode = '';
            foreach ($subjectStats as $sub) {
                if ($sub['max'] > $maxSubjectScore) {
                    $maxSubjectScore = (float) $sub['max'];
                    $maxSubjectScoreName = (string) $sub['name'];
                    $maxSubjectScoreCode = (string) $sub['code'];
                }
            }

            return [
                'total_students' => $totalCount,
                'scored_students' => $scoredCount,
                'absent_students' => $absentCount,
                'average_total_score' => $avgTotalScore,
                'max_total_score' => $maxTotalScore,
                'min_total_score' => $minTotalScore,
                'max_subject_score' => $maxSubjectScore,
                'max_subject_score_name' => $maxSubjectScoreName,
                'max_subject_score_code' => $maxSubjectScoreCode,
                'best_subject' => $bestSubject,
                'subjects' => $subjectStats,
            ];
        }

        // -----------------------------------------------------------------
        // กรณีที่ 2: ทุกระดับชั้น (All Levels)
        // ตามเงื่อนไข:
        // - แต่ละสาระ ให้เอาคะแนนเฉลี่ยของ ประถม ม.ต้น ม.ปลาย บวกกันแล้วหาร 3
        // - คะแนนรวมเฉลี่ย ให้เอา คะแนนรวมเฉลี่ยแต่ละระดับชั้นบวก แล้วหาร 3
        // -----------------------------------------------------------------
        $levelSubjectAverages = []; // [level => [0 => avg, 1 => avg, 2 => avg, 3 => avg, 4 => avg]]
        $levelOverallAverages = []; // [level => avg]

        $knownLevels = [1, 2, 3];
        $distinctLevels = $records->pluck('education_level')->unique()->filter()->all();
        $targetLevels = ! empty($distinctLevels)
            ? array_values(array_unique(array_merge($knownLevels, $distinctLevels)))
            : $knownLevels;

        foreach ($targetLevels as $lvl) {
            $lvlScored = $scoredRecords->where('education_level', $lvl);
            if ($lvlScored->isEmpty()) {
                continue;
            }

            $subAvgsForLvl = [];
            $totalSubScoresCountForLvl = 0;

            for ($idx = 0; $idx < 5; $idx++) {
                $scoresForSub = [];
                foreach ($lvlScored as $rec) {
                    $score = $this->extractSubjectScore($rec, $idx);
                    if ($score !== null) {
                        $scoresForSub[] = $score;
                    }
                }

                $cnt = count($scoresForSub);
                $totalSubScoresCountForLvl += $cnt;
                $subAvgsForLvl[$idx] = $cnt > 0 ? round(array_sum($scoresForSub) / $cnt, 2) : 0.0;
            }

            $levelSubjectAverages[$lvl] = $subAvgsForLvl;

            // คะแนนรวมเฉลี่ยของระดับชั้นนี้ (เฉลี่ยจาก 5 สาระของระดับนั้น)
            if ($totalSubScoresCountForLvl > 0) {
                $levelOverallAverages[$lvl] = round(array_sum($subAvgsForLvl) / 5, 2);
            } else {
                $levelOverallAverages[$lvl] = round((float) $lvlScored->avg('total_score'), 2);
            }
        }

        $activeLevelCount = count($levelSubjectAverages);

        $subjectStats = [];
        $bestSubject = null;
        $bestAvg = -1.0;

        for ($idx = 0; $idx < 5; $idx++) {
            $name = self::DEFAULT_SUBJECT_NAMES[$idx] ?? 'สาระที่ '.($idx + 1);
            $codeStr = 'สาระที่ '.($idx + 1);

            // เอาคะแนนเฉลี่ยของ ประถม ม.ต้น ม.ปลาย บวกกันแล้วหารจำนวนระดับชั้น (เช่น หาร 3)
            $sumAcrossLevels = 0.0;
            foreach ($levelSubjectAverages as $lvl => $subAvgs) {
                $sumAcrossLevels += ($subAvgs[$idx] ?? 0.0);
            }

            $avg = $activeLevelCount > 0 ? round($sumAcrossLevels / $activeLevelCount, 2) : 0.0;

            // คะแนนสูงสุด/ต่ำสุดของสาระนี้จากนักศึกษาทุกคนในทุกระดับ
            $allScoresForSub = [];
            foreach ($scoredRecords as $rec) {
                $score = $this->extractSubjectScore($rec, $idx);
                if ($score !== null) {
                    $allScoresForSub[] = $score;
                }
            }
            $max = count($allScoresForSub) > 0 ? max($allScoresForSub) : 0.0;
            $min = count($allScoresForSub) > 0 ? min($allScoresForSub) : 0.0;

            if ($avg > $bestAvg) {
                $bestAvg = $avg;
                $bestSubject = [
                    'code' => $codeStr,
                    'name' => $name,
                    'avg' => $avg,
                ];
            }

            $subjectStats[] = [
                'code' => $codeStr,
                'name' => $name,
                'average' => $avg,
                'max' => $max,
                'min' => $min,
                'percentage' => min(100.0, max(0.0, $avg)),
            ];
        }

        // คะแนนรวมเฉลี่ย: เอาคะแนนรวมเฉลี่ยแต่ละระดับชั้นบวก แล้วหาร 3 (หรือจำนวนระดับชั้นที่มีข้อมูล)
        if ($activeLevelCount > 0) {
            $avgTotalScore = round(array_sum($levelOverallAverages) / $activeLevelCount, 2);
        } else {
            $avgTotalScore = $scoredCount > 0 ? round((float) $scoredRecords->avg('total_score'), 2) : 0.0;
        }

        $maxSubjectScore = 0.0;
        $maxSubjectScoreName = '';
        $maxSubjectScoreCode = '';
        foreach ($subjectStats as $sub) {
            if ($sub['max'] > $maxSubjectScore) {
                $maxSubjectScore = (float) $sub['max'];
                $maxSubjectScoreName = (string) $sub['name'];
                $maxSubjectScoreCode = (string) $sub['code'];
            }
        }

        return [
            'total_students' => $totalCount,
            'scored_students' => $scoredCount,
            'absent_students' => $absentCount,
            'average_total_score' => $avgTotalScore,
            'max_total_score' => $maxTotalScore,
            'min_total_score' => $minTotalScore,
            'max_subject_score' => $maxSubjectScore,
            'max_subject_score_name' => $maxSubjectScoreName,
            'max_subject_score_code' => $maxSubjectScoreCode,
            'best_subject' => $bestSubject,
            'subjects' => $subjectStats,
        ];
    }

    /**
     * Bulk import N-NET results from parsed Excel data.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function bulkImport(array $payload, User $user): array
    {
        $districtId = $this->resolveDistrictId($payload['district_id'] ?? null, $user);
        if ($districtId === null) {
            throw ValidationException::withMessages(['district_id' => 'ไม่พบข้อมูลอำเภอสำหรับบันทึกข้อมูล']);
        }

        $level = (int) ($payload['education_level'] ?? 2);
        if ($level < 1 || $level > 3) {
            $level = self::parseLevel($payload['level_name'] ?? null);
        }
        $levelLabel = self::levelLabel($level);

        $academicYear = trim((string) ($payload['academic_year'] ?? '2569'));
        if ($academicYear === '') {
            $academicYear = '2569';
        }

        $round = (int) ($payload['round'] ?? 1);
        if ($round < 1) {
            $round = 1;
        }

        $rows = $payload['rows'] ?? [];
        if (! is_array($rows) || empty($rows)) {
            throw ValidationException::withMessages(['rows' => 'ไม่พบแถวข้อมูลผลการทดสอบสำหรับการนำเข้า']);
        }

        $subjectCodes = $payload['subject_codes'] ?? ['411', '412', '413', '414', '415'];
        $subjectNames = $payload['subject_names'] ?? [];

        // Build a student lookup dictionary from StudentRepository for this district
        $students = $user->role === 'teacher' ? $this->teacherRoster($user) : $this->studentRepository->students([$districtId]);
        $studentByCitizen = [];
        $studentByName = [];

        foreach ($students as $st) {
            if ($st->citizenId) {
                $cleanCitizen = preg_replace('/\D+/u', '', $st->citizenId);
                if (strlen($cleanCitizen) > 0 && strlen($cleanCitizen) < 13) {
                    $cleanCitizen = str_pad($cleanCitizen, 13, '0', STR_PAD_LEFT);
                }
                if (strlen($cleanCitizen) === 13) {
                    $studentByCitizen[$cleanCitizen] = $st;
                }
            }
            $cleanName = preg_replace('/\s+/u', '', $st->fullName());
            if ($cleanName !== '') {
                $studentByName[$cleanName] = $st;
            }
        }

        if ($user->role === 'teacher') {
            foreach ($rows as $index => $row) {
                $citizen = $this->normalizedCitizen((string) ($row['citizen'] ?? $row['citizen_id'] ?? ''));
                if ($citizen !== null) {
                    $this->teacherStudent($user, $citizen, $level, 'rows.'.$index);
                }
            }
        }

        $imported = 0;
        $updated = 0;
        $matchedCount = 0;
        $unmatchedCount = 0;

        foreach ($rows as $row) {
            $rawCitizen = trim((string) ($row['citizen'] ?? $row['citizen_id'] ?? ''));
            $cleanCitizen = preg_replace('/\D+/u', '', $rawCitizen);
            if (strlen($cleanCitizen) > 0 && strlen($cleanCitizen) < 13) {
                $cleanCitizen = str_pad($cleanCitizen, 13, '0', STR_PAD_LEFT);
            }

            if (strlen($cleanCitizen) !== 13) {
                continue; // Skip invalid citizen IDs
            }

            $name = trim((string) ($row['name'] ?? ''));
            $seatNo = trim((string) ($row['seat'] ?? $row['seat_no'] ?? ''));
            $rawTotal = $row['total'] ?? $row['total_score'] ?? null;

            $hasScore = true;
            $totalScore = null;

            if ($rawTotal === '-' || $rawTotal === null || $rawTotal === '') {
                $hasScore = false;
                $totalScore = null;
            } elseif (is_numeric($rawTotal)) {
                $totalScore = round((float) $rawTotal, 2);
                $hasScore = true;
            }

            $rawScores = $row['scores'] ?? [];
            $rawLevels = $row['levels'] ?? [];

            $formattedScores = [];
            $formattedLevels = [];

            foreach ($subjectCodes as $idx => $code) {
                $codeStr = (string) $code;
                $scoreVal = $rawScores[$idx] ?? ($rawScores[$codeStr] ?? null);
                if ($scoreVal !== null && $scoreVal !== '-' && is_numeric($scoreVal)) {
                    $formattedScores[$codeStr] = round((float) $scoreVal, 2);
                } else {
                    $formattedScores[$codeStr] = null;
                }

                $levelVal = $rawLevels[$idx] ?? ($rawLevels[$codeStr] ?? null);
                if ($levelVal !== null && $levelVal !== '-') {
                    $formattedLevels[$codeStr] = trim((string) $levelVal);
                }
            }

            // Student matching
            $matchedStudent = $user->role === 'teacher'
                ? $this->teacherStudent($user, $cleanCitizen, $level, 'rows')
                : ($studentByCitizen[$cleanCitizen] ?? null);
            if (! $matchedStudent) {
                $cleanRowName = preg_replace('/\s+/u', '', $name);
                $matchedStudent = $studentByName[$cleanRowName] ?? null;
            }

            $studentCode = null;
            $groupCode = null;
            $groupName = null;

            if ($matchedStudent) {
                $matchedCount++;
                $studentCode = $matchedStudent->code;
                $groupCode = $matchedStudent->groupCode;
                $groupName = $matchedStudent->groupName;
                if ($name === '') {
                    $name = $matchedStudent->fullName();
                }
            } else {
                $unmatchedCount++;
            }

            $existing = NnetResult::query()
                ->where('district_id', $districtId)
                ->where('academic_year', $academicYear)
                ->where('round', $round)
                ->where('education_level', $level)
                ->where('citizen_id', $cleanCitizen)
                ->first();

            $recordData = [
                'district_id' => $districtId,
                'academic_year' => $academicYear,
                'round' => $round,
                'education_level' => $level,
                'education_level_label' => $levelLabel,
                'seat_no' => $seatNo ?: null,
                'citizen_id' => $cleanCitizen,
                'student_code' => $studentCode,
                'student_name' => $name,
                'group_code' => $groupCode,
                'group_name' => $groupName,
                'total_score' => $totalScore,
                'has_score' => $hasScore,
                'subject_codes' => array_values(array_map('strval', $subjectCodes)),
                'subject_names' => $subjectNames,
                'subject_scores' => $formattedScores,
                'subject_levels' => $formattedLevels,
                'created_by' => $user->id,
            ];

            if ($existing) {
                $existing->update($recordData);
                $updated++;
            } else {
                NnetResult::create($recordData);
                $imported++;
            }
        }

        return [
            'total_processed' => $imported + $updated,
            'imported' => $imported,
            'updated' => $updated,
            'matched_students' => $matchedCount,
            'unmatched_students' => $unmatchedCount,
            'district_id' => $districtId,
            'academic_year' => $academicYear,
            'round' => $round,
            'education_level' => $level,
            'education_level_label' => $levelLabel,
        ];
    }

    /**
     * Create single record (CRUD C).
     *
     * @param  array<string, mixed>  $data
     */
    public function createRecord(array $data, User $user): NnetResult
    {
        $districtId = $this->resolveDistrictId($data['district_id'] ?? null, $user);
        if ($districtId === null) {
            throw ValidationException::withMessages(['district_id' => 'ไม่พบข้อมูลอำเภอ']);
        }

        $cleanCitizen = preg_replace('/\D+/u', '', (string) ($data['citizen_id'] ?? ''));
        if (strlen($cleanCitizen) > 0 && strlen($cleanCitizen) < 13) {
            $cleanCitizen = str_pad($cleanCitizen, 13, '0', STR_PAD_LEFT);
        }
        if (strlen($cleanCitizen) !== 13) {
            throw ValidationException::withMessages(['citizen_id' => 'เลขประจำตัวประชาชนต้องมี 13 หลัก']);
        }

        $level = (int) ($data['education_level'] ?? 2);
        $academicYear = trim((string) ($data['academic_year'] ?? '2569'));
        $round = (int) ($data['round'] ?? 1);

        $teacherStudent = $user->role === 'teacher' ? $this->teacherStudent($user, $cleanCitizen, $level, 'citizen_id') : null;
        if ($teacherStudent !== null) {
            $this->assertTeacherIdentity($data, $teacherStudent);
        }

        $exists = NnetResult::query()
            ->where('district_id', $districtId)
            ->where('academic_year', $academicYear)
            ->where('round', $round)
            ->where('education_level', $level)
            ->where('citizen_id', $cleanCitizen)
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages(['citizen_id' => 'มีข้อมูลผลสอบของนักศึกษารายนี้ในรอบและระดับชั้นดังกล่าวแล้ว']);
        }

        // Try to match student
        $students = $teacherStudent === null ? $this->studentRepository->students([$districtId]) : [$teacherStudent];
        $matched = null;
        foreach ($students as $st) {
            if ($st->citizenId) {
                $stCit = preg_replace('/\D+/u', '', $st->citizenId);
                if (strlen($stCit) > 0 && strlen($stCit) < 13) {
                    $stCit = str_pad($stCit, 13, '0', STR_PAD_LEFT);
                }
                if ($stCit === $cleanCitizen) {
                    $matched = $st;
                    break;
                }
            }
        }

        $matched = $teacherStudent ?? $matched;
        $studentCode = $data['student_code'] ?? $matched?->code;
        $groupCode = $data['group_code'] ?? $matched?->groupCode;
        $groupName = $data['group_name'] ?? $matched?->groupName;
        $studentName = trim((string) ($data['student_name'] ?? ($matched?->fullName() ?? '')));

        if ($studentName === '') {
            throw ValidationException::withMessages(['student_name' => 'กรุณาระบุชื่อ-สกุลนักศึกษา']);
        }

        $hasScore = isset($data['has_score']) ? (bool) $data['has_score'] : true;
        $totalScore = $hasScore && isset($data['total_score']) && is_numeric($data['total_score']) ? (float) $data['total_score'] : null;

        return NnetResult::create([
            'district_id' => $districtId,
            'academic_year' => $academicYear,
            'round' => $round,
            'education_level' => $level,
            'education_level_label' => self::levelLabel($level),
            'seat_no' => $data['seat_no'] ?? null,
            'citizen_id' => $cleanCitizen,
            'student_code' => $studentCode,
            'student_name' => $studentName,
            'group_code' => $groupCode,
            'group_name' => $groupName,
            'total_score' => $totalScore,
            'has_score' => $hasScore,
            'subject_codes' => $data['subject_codes'] ?? ['411', '412', '413', '414', '415'],
            'subject_names' => $data['subject_names'] ?? [],
            'subject_scores' => $data['subject_scores'] ?? [],
            'subject_levels' => $data['subject_levels'] ?? [],
            'created_by' => $user->id,
            'notes' => $data['notes'] ?? null,
        ]);
    }

    /**
     * Get single record (CRUD R).
     */
    public function getRecord(int $id, User $user): NnetResult
    {
        $record = NnetResult::with('district')->findOrFail($id);
        if ($user->role === 'teacher') {
            abort_unless($user->district_id && (int) $record->district_id === (int) $user->district_id, 403);
            $this->setTeacherReportFields($record, $this->teacherReportIndex($user));
        } else {
            $this->ensureCanAccessRecord($record, $user);
        }

        return $record;
    }

    /**
     * Update single record (CRUD U).
     *
     * @param  array<string, mixed>  $data
     */
    public function updateRecord(int $id, array $data, User $user): NnetResult
    {
        $record = NnetResult::findOrFail($id);
        $this->ensureCanAccessRecord($record, $user);
        if ($user->role === 'teacher') {
            $student = $this->teacherRecordStudent($record, $user);
            abort_if($student === null, 403, 'จัดการได้เฉพาะผู้เรียนในกลุ่มที่รับผิดชอบ');
            $this->assertTeacherIdentity($data, $student);
        }

        if (isset($data['seat_no'])) {
            $record->seat_no = $data['seat_no'] ?: null;
        }

        if (isset($data['student_name']) && trim((string) $data['student_name']) !== '') {
            $record->student_name = trim((string) $data['student_name']);
        }

        if (isset($data['student_code'])) {
            $record->student_code = $data['student_code'] ?: null;
        }

        if (isset($data['group_name'])) {
            $record->group_name = $data['group_name'] ?: null;
        }

        if (isset($data['has_score'])) {
            $record->has_score = (bool) $data['has_score'];
        }

        if (isset($data['total_score'])) {
            $record->total_score = ($record->has_score && is_numeric($data['total_score']))
                ? round((float) $data['total_score'], 2)
                : null;
        }

        foreach (['subject_scores', 'subject_levels'] as $field) {
            if (isset($data[$field])) {
                $allowedCodes = array_map('strval', $record->subject_codes ?? []);
                $submittedCodes = array_map('strval', array_keys($data[$field]));
                if (array_diff($submittedCodes, $allowedCodes) !== []) {
                    throw ValidationException::withMessages([$field => 'รหัสวิชาต้องตรงกับรายวิชาของผลสอบเดิม']);
                }
            }
        }

        if (isset($data['subject_scores'])) {
            $record->subject_scores = $data['subject_scores'];
            // Imported achievement labels refer to the previous scores; keep
            // them only when explicitly supplied with the replacement scores.
            $record->subject_levels = $data['subject_levels'] ?? [];
        } elseif (isset($data['subject_levels'])) {
            $record->subject_levels = $data['subject_levels'];
        }

        if (isset($data['notes'])) {
            $record->notes = $data['notes'];
        }

        $record->save();

        return $record;
    }

    private function resolveDistrictId(mixed $requestedDistrictId, User $user): ?int
    {
        if ($user->role === 'super_admin') {
            if ($user->relationLoaded('selectedDistrictContext')) {
                $selected = (int) $user->getRelation('selectedDistrictContext');
                abort_if($requestedDistrictId !== null && (int) $requestedDistrictId !== $selected, 422, 'กรุณาเลือกอำเภอที่ตรงกับรายงาน');

                return $selected;
            }

            return $requestedDistrictId ? (int) $requestedDistrictId : $user->district_id;
        }

        return $user->district_id;
    }

    /**
     * @return array{citizen_ids: list<string>, student_codes: list<string>, education_level?: ?int}
     */
    public function resolveStudentIdentifiers(User $user): array
    {
        if ($user->role !== 'student') {
            return ['citizen_ids' => [], 'student_codes' => []];
        }

        app(StudentIdentityGuard::class)->assertUnambiguous($user);
        $citizenIds = [];
        $studentCodes = [];
        $educationLevel = null;

        if (! empty($user->student_code)) {
            $studentCodes[] = trim((string) $user->student_code);
        }

        $cleanUsername = preg_replace('/\D+/u', '', (string) $user->username);
        if (strlen($cleanUsername) === 13) {
            $citizenIds[] = $cleanUsername;
        } elseif (strlen($cleanUsername) > 0 && strlen($cleanUsername) < 13) {
            if (strlen($cleanUsername) >= 9 && strlen($cleanUsername) <= 12) {
                $studentCodes[] = $cleanUsername;
            }
            $citizenIds[] = str_pad($cleanUsername, 13, '0', STR_PAD_LEFT);
        }

        if (! empty($user->legacy_ref)) {
            $cleanRef = preg_replace('/\D+/u', '', (string) $user->legacy_ref);
            if (strlen($cleanRef) === 13) {
                $citizenIds[] = $cleanRef;
            } elseif (strlen($cleanRef) > 0 && strlen($cleanRef) < 13) {
                $citizenIds[] = str_pad($cleanRef, 13, '0', STR_PAD_LEFT);
            }
        }

        try {
            $lookupCode = $user->student_code ?: (string) $user->username;
            if ($lookupCode !== '') {
                $student = $this->studentRepository->find($lookupCode, $user->district_id);
                if ($student !== null) {
                    $educationLevel = $student->level;
                    if (! empty($student->citizenId)) {
                        $c = preg_replace('/\D+/u', '', (string) $student->citizenId);
                        if (strlen($c) > 0 && strlen($c) < 13) {
                            $c = str_pad($c, 13, '0', STR_PAD_LEFT);
                        }
                        if (strlen($c) === 13) {
                            $citizenIds = [$c];
                        }
                    }
                    if (! empty($student->code)) {
                        $studentCodes[] = trim((string) $student->code);
                    }
                }
            }
        } catch (\Throwable) {
            // Ignore repository lookup exceptions
        }

        return [
            'citizen_ids' => array_values(array_unique(array_filter($citizenIds))),
            'student_codes' => array_values(array_unique(array_filter($studentCodes))),
            'education_level' => $educationLevel,
        ];
    }

    public function resolveStudentCitizenId(User $user): ?string
    {
        $identifiers = $this->resolveStudentIdentifiers($user);

        return $identifiers['citizen_ids'][0] ?? null;
    }

    private function applyStudentScope(Builder $query, User $user): bool
    {
        if ($user->role !== 'student') {
            return true;
        }

        $identifiers = $this->resolveStudentIdentifiers($user);
        $citizenIds = $identifiers['citizen_ids'];
        $studentCodes = $identifiers['student_codes'];

        if (empty($citizenIds) && empty($studentCodes)) {
            $query->whereRaw('1 = 0');

            return false;
        }

        // A code cannot override a known person's identity. Without a citizen
        // identifier, bind the code fallback to the uniquely resolved level.
        if ($citizenIds !== []) {
            $query->whereIn('citizen_id', $citizenIds);
        } elseif ($studentCodes !== [] && $identifiers['education_level'] !== null) {
            $query->whereIn('student_code', $studentCodes)
                ->where('education_level', $identifiers['education_level']);
        } else {
            $query->whereRaw('1 = 0');

            return false;
        }

        return true;
    }

    private function ensureCanAccessRecord(NnetResult $record, User $user): void
    {
        if ($user->role === 'super_admin') {
            if ($user->relationLoaded('selectedDistrictContext')) {
                abort_if((int) $record->district_id !== (int) $user->getRelation('selectedDistrictContext'), 403);
            }

            return;
        }

        if (! $user->district_id || (int) $record->district_id !== (int) $user->district_id) {
            abort(403, 'คุณไม่มีสิทธิ์เข้าถึงข้อมูลของอำเภออื่น');
        }

        if ($user->role === 'teacher') {
            abort_if($this->teacherRecordStudent($record, $user) === null, 403, 'ดูข้อมูลได้เฉพาะผู้เรียนในกลุ่มที่รับผิดชอบ');

            return;
        }
        if ($user->role === 'admin') {
            return;
        }

        if ($user->role === 'student') {
            $identifiers = $this->resolveStudentIdentifiers($user);
            $matchesCitizen = ! empty($identifiers['citizen_ids']) && in_array($record->citizen_id, $identifiers['citizen_ids'], true);
            $matchesCode = empty($identifiers['citizen_ids'])
                && ! empty($identifiers['student_codes'])
                && $identifiers['education_level'] !== null
                && (int) $record->education_level === $identifiers['education_level']
                && in_array($record->student_code, $identifiers['student_codes'], true);

            if (! $matchesCitizen && ! $matchesCode) {
                abort(403, 'คุณสามารถดูผลคะแนน N-NET ของตนเองได้เท่านั้น');
            }

            return;
        }

        abort(403, 'คุณไม่มีสิทธิ์ในการจัดการข้อมูลนี้');
    }

    /**
     * Writes always use the current cohort. Historical identities are for reports only.
     *
     * @return ($forReport is true ? list<Student|NnetRosterEntry> : list<Student>)
     */
    private function teacherRoster(User $user, bool $forReport = false): array
    {
        $key = ($forReport ? 'report|' : 'current|').$user->id.'|'.$user->district_id.'|'.json_encode($user->assigned_groups);
        $cached = request()->attributes->get('nnet_teacher_rosters', []);
        if (array_key_exists($key, $cached)) {
            return $cached[$key];
        }
        if (! $user->district_id || empty($user->assigned_groups)) {
            return [];
        }
        $districtId = (int) $user->district_id;
        $source = $forReport && $this->studentRepository instanceof NnetRosterRepository
            ? $this->studentRepository->nnetReportRoster($districtId)
            : $this->studentRepository->students([$districtId]);
        $students = array_filter($source, fn (Student|NnetRosterEntry $student): bool => $student->districtId === $districtId);
        $citizens = [];
        $codes = [];
        foreach ($students as $student) {
            $citizen = $this->normalizedCitizen((string) $student->citizenId);
            if ($citizen !== null) {
                $citizens[$student->level.'|'.$citizen] = ($citizens[$student->level.'|'.$citizen] ?? 0) + 1;
            }
            $codes[$student->level.'|'.$student->code] = ($codes[$student->level.'|'.$student->code] ?? 0) + 1;
        }
        $scope = StudentAccessScope::forUser($user);

        $roster = array_values(array_filter($students, function (Student|NnetRosterEntry $student) use ($scope, $citizens, $codes): bool {
            if ($student instanceof NnetRosterEntry && $codes[$student->level.'|'.$student->code] !== 1) {
                return false;
            }
            $citizen = $this->normalizedCitizen((string) $student->citizenId);
            $unambiguous = $citizen === null ? ($codes[$student->level.'|'.$student->code] ?? 0) === 1 : ($citizens[$student->level.'|'.$citizen] ?? 0) === 1;

            return ($citizen !== null || $student->code !== '') && $unambiguous && $scope->allows($student);
        }));
        $cached[$key] = $roster;
        request()->attributes->set('nnet_teacher_rosters', $cached);

        return $roster;
    }

    private function normalizedCitizen(string $value): ?string
    {
        $value = strtoupper(trim($value));
        if (str_starts_with($value, 'G')) {
            return preg_match('/^G[0-9]{12}$/D', $value) === 1 ? $value : null;
        }
        $digits = preg_replace('/\D+/u', '', $value);
        if ($digits === '' || strlen($digits) > 13) {
            return null;
        }

        return str_pad($digits, 13, '0', STR_PAD_LEFT);
    }

    /** Match current authoritative identity, never a result's stored group. */
    private function teacherRecordStudent(NnetResult $record, User $user): ?Student
    {
        $matches = array_values(array_filter($this->teacherRoster($user), function (Student $student) use ($record): bool {
            if ($student->districtId !== (int) $record->district_id || $student->level !== (int) $record->education_level) {
                return false;
            }
            $citizen = $this->normalizedCitizen((string) $student->citizenId);

            return $citizen !== null
                ? $citizen === $this->normalizedCitizen((string) $record->citizen_id)
                : $student->code !== '' && $student->code === (string) $record->student_code;
        }));

        return count($matches) === 1 ? $matches[0] : null;
    }

    private function teacherStudent(User $user, string $citizen, int $level, string $field): Student
    {
        $matches = array_values(array_filter($this->teacherRoster($user), fn (Student $student): bool => $student->level === $level
            && $this->normalizedCitizen((string) $student->citizenId) === $citizen));
        if (count($matches) !== 1) {
            throw ValidationException::withMessages([$field => 'ระบุตัวผู้เรียนในกลุ่มที่รับผิดชอบไม่ได้ กรุณาตรวจข้อมูลหรือติดต่อผู้ดูแล']);
        }

        return $matches[0];
    }

    private function assertTeacherIdentity(array $data, Student $student): void
    {
        foreach (['student_code' => $student->code, 'group_code' => $student->groupCode, 'group_name' => $student->groupName] as $field => $expected) {
            if (array_key_exists($field, $data) && (string) $data[$field] !== $expected) {
                throw ValidationException::withMessages([$field => 'ข้อมูลผู้เรียนและกลุ่มต้องตรงกับทะเบียนของกลุ่มที่รับผิดชอบ']);
            }
        }
    }

    /** @return array<string,Student|NnetRosterEntry> */
    private function teacherReportIndex(User $user): array
    {
        $index = [];
        foreach ($this->teacherRoster($user, forReport: true) as $student) {
            $citizen = $this->normalizedCitizen((string) $student->citizenId);
            $key = $student->level.'|'.($citizen === null ? 'code:'.$student->code : 'citizen:'.$citizen);
            $index[$key] = $student;
        }

        return $index;
    }

    /** @param array<string,Student|NnetRosterEntry> $roster */
    private function setTeacherReportFields(NnetResult $record, array $roster): void
    {
        $prefix = $record->education_level.'|';
        $student = $roster[$prefix.'citizen:'.$this->normalizedCitizen((string) $record->citizen_id)]
            ?? $roster[$prefix.'code:'.$record->student_code] ?? null;
        abort_if($student === null, 403, 'ดูข้อมูลได้เฉพาะผู้เรียนในกลุ่มที่รับผิดชอบ');

        // Display the same group used to authorize and filter this score.
        $record->group_code = $student->groupCode;
        $record->group_name = $student->groupName ?: $student->groupCode;
        $canEdit = ! ($student instanceof NnetRosterEntry) || $student->current;
        $record->setAttribute('can_edit', $canEdit);
        if (! $canEdit) {
            $identifier = (string) $record->citizen_id;
            $record->citizen_id = strlen($identifier) === 13 ? $identifier[0].'-xxxx-xxxxx-xx-'.substr($identifier, -1) : '';
        }
    }

    private function applyTeacherScope(Builder $query, User $user, string $group = ''): void
    {
        if ($user->role !== 'teacher') {
            return;
        }

        $levels = [];
        foreach ($this->teacherRoster($user, forReport: true) as $student) {
            if ($group !== '' && ! in_array($group, [$student->groupCode, $student->groupName], true)) {
                continue;
            }
            $citizen = $this->normalizedCitizen((string) $student->citizenId);
            $levels[$student->level][$citizen === null ? 'codes' : 'citizens'][] = $citizen ?? $student->code;
        }
        if ($levels === []) {
            $query->whereRaw('1 = 0');

            return;
        }
        $query->where(function (Builder $scope) use ($levels): void {
            foreach ($levels as $level => $identifiers) {
                $scope->orWhere(function (Builder $part) use ($level, $identifiers): void {
                    $part->where('education_level', $level)->where(function (Builder $identity) use ($identifiers): void {
                        $identity->whereIn('citizen_id', $identifiers['citizens'] ?? [])
                            ->orWhereIn('student_code', $identifiers['codes'] ?? []);
                    });
                });
            }
        });
    }

    /** @return list<string> */
    private function defaultSubjectCodes(int $level): array
    {
        $prefix = match ($level) {
            1 => '11',
            2 => '21',
            default => '41',
        };

        return array_map(fn (int $i): string => $prefix.$i, range(1, 5));
    }

    private function extractSubjectScore(NnetResult $rec, int $idx, ?string $code = null): ?float
    {
        $scores = $rec->subject_scores;
        if (! is_array($scores)) {
            return null;
        }

        // 1. Look up by provided code
        if ($code !== null && isset($scores[$code]) && is_numeric($scores[$code])) {
            return (float) $scores[$code];
        }

        // 2. Look up by record's own subject_codes at $idx
        $recCodes = $rec->subject_codes ?: $this->defaultSubjectCodes((int) $rec->education_level);
        if (is_array($recCodes) && isset($recCodes[$idx])) {
            $recCode = (string) $recCodes[$idx];
            if (isset($scores[$recCode]) && is_numeric($scores[$recCode])) {
                return (float) $scores[$recCode];
            }
        }

        // 3. Look up by index
        if (isset($scores[$idx]) && is_numeric($scores[$idx])) {
            return (float) $scores[$idx];
        }

        if (isset($scores[(string) $idx]) && is_numeric($scores[(string) $idx])) {
            return (float) $scores[(string) $idx];
        }

        return null;
    }
}
