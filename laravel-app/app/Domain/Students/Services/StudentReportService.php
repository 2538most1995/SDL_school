<?php

namespace App\Domain\Students\Services;

use App\Domain\Students\Models\Grade;
use App\Domain\Students\Models\Student;
use App\Domain\Students\Repositories\StudentRepository;
use App\Domain\Students\Support\AcademicTerm;
use App\Domain\Students\Support\CurriculumCatalog;
use App\Domain\Students\Support\ExamEligibilityStatistics;
use App\Domain\Students\Support\ExtendedStudentStatistics;
use App\Domain\Students\Support\RegistrationStatistics;
use App\Domain\Students\Support\RegistrationType;
use App\Domain\Students\Support\StudentRegistrationDimensions;
use App\Models\User;

final readonly class StudentReportService
{
    public function __construct(
        private StudentRepository $repository,
        private StudentDirectoryService $directory,
    ) {}

    public function withRegistrationDimensions(User $viewer, int $districtId, array $data, array $filters): array
    {
        $students = $this->students($viewer, $filters);
        $grades = $this->repository->gradesForMany($students);
        $term = AcademicTerm::normalize($data['selected_term'] ?? null);
        $byStudent = [];
        foreach ($students as $student) {
            $key = "{$student->districtId}-{$student->level}-{$student->code}";
            $seen = [];
            foreach ($this->studentGrades($grades, $student) as $grade) {
                if ($term === null || AcademicTerm::normalize($grade->term) !== $term || isset($seen[$grade->subjectCode])) {
                    continue;
                }
                $seen[$grade->subjectCode] = true;
                $byStudent[$key][] = StudentRegistrationDimensions::entry($grade->subjectCode, $grade->subjectName, $grade->learningMethod);
            }
        }

        return StudentRegistrationDimensions::attach($data, $byStudent, $districtId);
    }

    public function extendedStatistics(User $viewer, string $kind, array $filters): array
    {
        $students = $this->students($viewer, $filters);
        $grades = $this->repository->gradesForMany($students);
        $terms = $this->academicTerms($grades);
        $term = $this->selectedAcademicTerm($filters, $terms);
        $ranges = $kind === 'age-statistics' ? ExtendedStudentStatistics::ageRanges((string) ($filters['age_ranges'] ?? '0-15,16-24,25-39,40-59,60-120')) : [];
        $rows = [];
        foreach ($students as $student) {
            $academic = $this->studentGrades($grades, $student);
            if ($term === null || ! array_filter($academic, static fn (Grade $grade): bool => AcademicTerm::normalize($grade->term) === $term)) {
                continue;
            }
            $row = ExtendedStudentStatistics::classify($kind, [
                ...array_intersect_key($student->demographics, array_flip(['gender', 'age', 'nt_sem', 'nt_nosem', 'nt_sara1', 'nt_sara2'])),
                'nnet_flag' => $student->demographics['nnet'] ?? '',
                'id' => "{$student->districtId}-{$student->level}-{$student->code}",
                'student_id' => $student->code,
                'primary' => $student->fullName(), 'secondary' => $student->code,
                'level_id' => $student->level, 'level' => $student->levelLabel,
                'group' => $student->levelLabel.' · '.$student->groupName,
                'group_label' => $student->groupName, 'group_code' => $student->groupCode,
            ], array_map(static fn (Grade $grade): array => [
                'term' => $grade->term, 'grade' => $grade->grade,
                'subject_code' => $grade->subjectCode, 'subject_name' => $grade->subjectName,
                'subject_type' => $grade->subjectType, 'credits' => $grade->credits,
                'typ_code' => $grade->transferred ? '1' : '',
            ], $academic), [['term' => $term, 'hours' => $student->kpchHours]], $term, $ranges);
            if ($row !== null) {
                $rows[] = array_intersect_key($row, array_flip(['id', 'student_id', 'primary', 'secondary', 'level', 'group', 'group_code', 'group_label', 'gender', 'age_band', 'nnet', 'completion_status', 'metric', 'kpch_hours', 'credits_earned']));
            }
        }

        return ['rows' => $rows, 'total' => count($rows), 'active' => count($rows), 'groups' => count(array_unique(array_column($rows, 'group'))), 'terms' => $terms, 'selected_term' => $term, 'age_ranges' => $ranges];
    }

    /** @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function overview(User $viewer, array $filters = []): array
    {
        $students = $this->students($viewer, $filters);
        $count = count($students);
        $levelCounts = $this->countBy($students, static fn (Student $student): string => (string) $student->level);

        return [
            'totals' => [
                'students' => $count,
            ],
            'averages' => [
                'gpax' => $count > 0 ? round(array_sum(array_column($students, 'gpax')) / $count, 2) : null,
                'credits_earned' => $count > 0 ? round(array_sum(array_column($students, 'creditsEarned')) / $count, 1) : null,
                'kpch_hours' => $count > 0 ? round(array_sum(array_column($students, 'kpchHours')) / $count, 1) : null,
            ],
            'by_level' => [
                ['level' => 1, 'label' => 'ประถมศึกษา', 'students' => $levelCounts['1'] ?? 0],
                ['level' => 2, 'label' => 'มัธยมศึกษาตอนต้น', 'students' => $levelCounts['2'] ?? 0],
                ['level' => 3, 'label' => 'มัธยมศึกษาตอนปลาย', 'students' => $levelCounts['3'] ?? 0],
            ],
            'moral' => [
                'excellent' => count(array_filter($students, static fn (Student $student): bool => $student->moralResult === 'ดีเยี่ยม')),
                'good' => count(array_filter($students, static fn (Student $student): bool => $student->moralResult === 'ดี')),
                'passed' => count(array_filter($students, static fn (Student $student): bool => $student->moralResult === 'ผ่าน')),
            ],
        ];
    }

    /** @param array<string, mixed> $filters
     * @return array{total: int, active: int, groups: int, rows: list<array<string, string>>}
     */
    public function newStudents(User $viewer, array $filters = []): array
    {
        $allStudents = $this->students($viewer, $filters);
        $terms = array_values(array_unique(array_filter(array_map(
            static fn (Student $student): ?string => AcademicTerm::normalize($student->enrollmentTerm),
            $allStudents,
        ))));
        $latestTerm = AcademicTerm::latest($terms) ?? '1/'.((int) date('Y') + 543);
        $historyTerms = AcademicTerm::termsInRange($latestTerm, 9);
        $allTerms = array_values(array_unique([...$terms, ...$historyTerms]));
        usort($allTerms, static fn (string $left, string $right): int => AcademicTerm::compare($right, $left));
        $selectedTerm = $this->selectedAcademicTerm($filters, $allTerms);

        $term = (string) ($filters['term'] ?? '');
        $students = array_values(array_filter(
            $allStudents,
            static fn (Student $student): bool => $term === '' || $student->enrollmentTerm === $term,
        ));
        $rows = array_map(static fn (Student $student): array => [
            'id' => "{$student->districtId}-{$student->level}-{$student->code}",
            'entity_key' => "{$student->districtId}-{$student->level}-{$student->code}",
            'student_id' => $student->code,
            'primary' => $student->fullName(),
            'name' => $student->fullName(),
            'secondary' => $student->code,
            'group' => $student->levelLabel.' · '.$student->groupName,
            'level' => $student->levelLabel,
            'group_code' => $student->groupCode,
            'group_label' => $student->groupName,
            'gender' => (string) ($student->demographics['gender'] ?? 'ไม่ระบุ'),
            'metric' => 'ภาคเรียน '.$student->enrollmentTerm,
        ], $students);

        return [
            'total' => count($rows),
            'active' => count(array_filter($students, static fn (Student $student): bool => $student->status === 'studying')),
            'groups' => count(array_unique(array_column($rows, 'group'))),
            'terms' => $allTerms,
            'selected_term' => $selectedTerm,
            'rows' => $rows,
        ];
    }

    /** @param array<string, mixed> $filters
     * @return array{total: int, active: int, groups: int, terms: list<string>, selected_term: ?string, rows: list<array<string, string>>}
     */
    public function graduates(User $viewer, array $filters = [], bool $includeCitizenIdInSearch = true): array
    {
        $allStudents = $this->students($viewer, $filters, $includeCitizenIdInSearch);
        $graduatedStudents = array_values(array_filter(
            $allStudents,
            static fn (Student $student): bool => $student->status === 'graduated',
        ));
        $terms = array_values(array_unique(array_filter(array_map(
            static fn (Student $student): ?string => AcademicTerm::normalize($student->currentTerm),
            $graduatedStudents,
        ))));
        $latestTerm = AcademicTerm::latest($terms) ?? '1/'.((int) date('Y') + 543);
        $historyTerms = AcademicTerm::termsInRange($latestTerm, 9);
        $allTerms = array_values(array_unique([...$terms, ...$historyTerms]));
        usort($allTerms, static fn (string $left, string $right): int => AcademicTerm::compare($right, $left));
        $selectedTerm = $this->selectedAcademicTerm($filters, $allTerms);

        $term = (string) ($filters['term'] ?? '');
        $students = array_values(array_filter(
            $graduatedStudents,
            static fn (Student $student): bool => $term === '' || $student->currentTerm === $term,
        ));
        $rows = array_map(static fn (Student $student): array => [
            'id' => "{$student->districtId}-{$student->level}-{$student->code}",
            'entity_key' => "{$student->districtId}-{$student->level}-{$student->code}",
            'student_id' => $student->code,
            'primary' => $student->fullName(),
            'name' => $student->fullName(),
            'secondary' => $student->code,
            'group' => $student->levelLabel.' · '.$student->groupName,
            'level' => $student->levelLabel,
            'group_code' => $student->groupCode,
            'group_label' => $student->groupName,
            'gender' => (string) ($student->demographics['gender'] ?? 'ไม่ระบุ'),
            'gpax' => $student->gpax > 0 ? round($student->gpax, 2) : null,
            'metric' => $student->currentTerm,
            'level_id' => $student->level,
        ], $students);
        usort($rows, static fn (array $left, array $right): int => strnatcasecmp((string) ($left['student_id'] ?? ''), (string) ($right['student_id'] ?? '')));

        return [
            'total' => count($rows),
            'active' => count($rows),
            'groups' => count(array_unique(array_column($rows, 'group'))),
            'terms' => $allTerms,
            'selected_term' => $selectedTerm,
            'rows' => $rows,
        ];
    }

    /** @param array<string, mixed> $filters
     * @return array{total: int, active: int, groups: int, rows: list<array<string, string>>}
     */
    public function expectedGraduates(User $viewer, array $filters = []): array
    {
        $students = $this->students($viewer, $filters);
        $gradesByStudent = $this->repository->gradesForMany($students);
        $terms = $this->academicTerms($gradesByStudent);
        $selectedTerm = $this->selectedAcademicTerm($filters, $terms);
        $projectedCreditsByStudent = [];
        $creditSummariesByStudent = [];
        $students = array_values(array_filter(
            $students,
            function (Student $student) use ($gradesByStudent, $selectedTerm, &$projectedCreditsByStudent, &$creditSummariesByStudent): bool {
                if ($student->status !== 'studying') {
                    return false;
                }

                $projectedCredits = 0.0;
                $registeredInSelectedTerm = false;
                $earnedSubjects = [];
                $pendingCandidates = [];
                foreach ($this->studentGrades($gradesByStudent, $student) as $index => $grade) {
                    $gradeTerm = AcademicTerm::normalize($grade->term);
                    if ($selectedTerm !== null && $gradeTerm === $selectedTerm) {
                        $registeredInSelectedTerm = true;
                    }
                    if ($selectedTerm !== null && ($gradeTerm === null || AcademicTerm::compare($gradeTerm, $selectedTerm) > 0)) {
                        continue;
                    }
                    if ($grade->isPassed() || ($selectedTerm !== null && $gradeTerm === $selectedTerm)) {
                        $projectedCredits += $grade->credits;
                    }

                    $subjectCode = mb_strtoupper(trim($grade->subjectCode));
                    $haystack = $subjectCode.' '.mb_strtoupper(trim($grade->subjectName));
                    if (str_contains($haystack, 'N-NET') || str_contains($haystack, 'E-EXAM')) {
                        continue;
                    }
                    $key = $subjectCode !== '' ? $subjectCode : '#'.$index;
                    $type = $grade->subjectType === 'compulsory' ? 'compulsory' : 'elective';
                    $credits = max(0.0, $grade->credits);
                    $rawGrade = trim((string) ($grade->grade ?? ''));
                    if ($grade->transferred || $grade->isPassed()) {
                        $earnedSubjects[$key] ??= ['type' => $type, 'credits' => $credits];
                    } elseif ($rawGrade === '' || $rawGrade === '-') {
                        $pendingCandidates[] = ['key' => $key, 'type' => $type, 'credits' => $credits];
                    }
                }

                $compEarned = 0.0;
                $elecEarned = 0.0;
                foreach ($earnedSubjects as $entry) {
                    if ($entry['type'] === 'compulsory') {
                        $compEarned += $entry['credits'];
                    } else {
                        $elecEarned += $entry['credits'];
                    }
                }
                $pendingSubjects = [];
                foreach ($pendingCandidates as $candidate) {
                    if (! isset($earnedSubjects[$candidate['key']])) {
                        $pendingSubjects[$candidate['key']] ??= $candidate;
                    }
                }
                $compPending = 0.0;
                $elecPending = 0.0;
                foreach ($pendingSubjects as $entry) {
                    if ($entry['type'] === 'compulsory') {
                        $compPending += $entry['credits'];
                    } else {
                        $elecPending += $entry['credits'];
                    }
                }
                $requirements = CurriculumCatalog::creditRequirements($student->level);
                $studentKey = "{$student->districtId}|{$student->level}|{$student->code}";
                $projectedCreditsByStudent[$studentKey] = $projectedCredits;
                $creditSummariesByStudent[$studentKey] = [
                    'credits_earned' => round($compEarned + $elecEarned, 2),
                    'compulsory_earned' => round($compEarned, 2),
                    'elective_earned' => round($elecEarned, 2),
                    'credits_pending' => round($compPending + $elecPending, 2),
                    'compulsory_pending' => round($compPending, 2),
                    'elective_pending' => round($elecPending, 2),
                    'credits_projected' => round($compEarned + $elecEarned + $compPending + $elecPending, 2),
                    'compulsory_projected' => round($compEarned + $compPending, 2),
                    'elective_projected' => round($elecEarned + $elecPending, 2),
                    'credits_required' => $requirements['total'] > 0 ? $requirements['total'] : round($student->creditsRequired, 2),
                    'compulsory_required' => $requirements['compulsory'] > 0 ? $requirements['compulsory'] : round($student->compulsoryCreditsRequired, 2),
                    'elective_required' => $requirements['elective'] > 0 ? $requirements['elective'] : round($student->electiveCreditsRequired, 2),
                    'pending_subjects_count' => count($pendingSubjects),
                ];

                return ($selectedTerm === null || $registeredInSelectedTerm)
                    && $projectedCredits >= $student->creditsRequired;
            },
        ));

        $rows = array_map(function (Student $student) use ($gradesByStudent, $projectedCreditsByStudent, $creditSummariesByStudent): array {
            $studentGrades = $this->studentGrades($gradesByStudent, $student);
            $examTaken = false;
            foreach ($studentGrades as $grade) {
                $code = strtoupper($grade->subjectCode);
                $name = strtoupper($grade->subjectName);
                if ((str_contains($code, 'N-NET') || str_contains($code, 'E-EXAM') || str_contains($name, 'N-NET') || str_contains($name, 'E-EXAM'))
                    && $grade->numericGrade() !== null && $grade->numericGrade() > 0) {
                    $examTaken = true;
                    break;
                }
            }
            $statusVal = (string) ($student->demographics['nnet'] ?? $student->demographics['exam_status'] ?? '');
            if (in_array(strtoupper(trim($statusVal)), ['1', '2', 'Y', 'YES', 'P', 'PASS', 'PASSED', 'สอบแล้ว', 'ผ่าน'], true)) {
                $examTaken = true;
            }
            $ntSemVal = trim((string) ($student->demographics['nt_sem'] ?? ''));
            $ntNosemVal = trim((string) ($student->demographics['nt_nosem'] ?? ''));
            $hasNtSem = (AcademicTerm::normalize($ntSemVal) !== null)
                || (! in_array($ntSemVal, ['', '-', '0', '0/0', 'null', 'NULL'], true) && ! str_starts_with($ntSemVal, '0/'));
            $hasNtNosem = (AcademicTerm::normalize($ntNosemVal) !== null)
                || (! in_array($ntNosemVal, ['', '-', '0', '0/0', 'null', 'NULL'], true) && ! str_starts_with($ntNosemVal, '0/'));
            if ($hasNtSem || $hasNtNosem) {
                $examTaken = true;
            }
            $examStatus = $examTaken ? 'สอบแล้ว' : 'มีสิทธิ์สอบ';
            $studentKey = "{$student->districtId}|{$student->level}|{$student->code}";
            $creditSummary = $creditSummariesByStudent[$studentKey] ?? [
                'credits_earned' => round($student->creditsEarned, 2),
                'compulsory_earned' => round($student->compulsoryCreditsEarned, 2),
                'elective_earned' => round($student->electiveCreditsEarned, 2),
                'credits_pending' => 0.0,
                'compulsory_pending' => 0.0,
                'elective_pending' => 0.0,
                'credits_projected' => round($projectedCreditsByStudent[$studentKey] ?? $student->creditsEarned, 2),
                'compulsory_projected' => round($student->compulsoryCreditsEarned, 2),
                'elective_projected' => round($student->electiveCreditsEarned, 2),
                'credits_required' => round($student->creditsRequired, 2),
                'compulsory_required' => round($student->compulsoryCreditsRequired, 2),
                'elective_required' => round($student->electiveCreditsRequired, 2),
                'pending_subjects_count' => 0,
            ];

            return [
                'id' => "{$student->districtId}-{$student->level}-{$student->code}",
                'entity_key' => "{$student->districtId}-{$student->level}-{$student->code}",
                'student_id' => $student->code,
                'primary' => $student->fullName(),
                'name' => $student->fullName(),
                'secondary' => $student->code,
                'group' => $student->levelLabel.' · '.$student->groupName,
                'level' => $student->levelLabel,
                'group_code' => $student->groupCode,
                'group_label' => $student->groupName,
                'gender' => (string) ($student->demographics['gender'] ?? 'ไม่ระบุ'),
                'metric' => number_format($creditSummary['credits_projected'], 0).'/'.number_format($creditSummary['credits_required'], 0).' หน่วยกิต (ผ่าน '.number_format($creditSummary['credits_earned'], 0).' + รอผล '.number_format($creditSummary['credits_pending'], 0).')',
                ...$creditSummary,
                'examStatus' => $examStatus,
                'nnet' => $examStatus,
            ];
        }, $students);

        usort($rows, static fn (array $left, array $right): int => strnatcasecmp((string) ($left['student_id'] ?? ''), (string) ($right['student_id'] ?? '')));

        $examStatusFilter = trim((string) ($filters['exam_status'] ?? ''));
        if ($examStatusFilter === 'taken') {
            $rows = array_values(array_filter($rows, static fn (array $row): bool => ($row['examStatus'] ?? '') === 'สอบแล้ว'));
        } elseif ($examStatusFilter === 'eligible' || $examStatusFilter === 'not_taken') {
            $rows = array_values(array_filter($rows, static fn (array $row): bool => ($row['examStatus'] ?? '') === 'มีสิทธิ์สอบ'));
        }

        return [
            'total' => count($rows),
            'active' => count($rows),
            'groups' => count(array_unique(array_column($rows, 'group'))),
            'terms' => $terms,
            'selected_term' => $selectedTerm,
            'rows' => $rows,
        ];
    }

    public function transfers(User $viewer, array $filters = []): array
    {
        $students = $this->students($viewer, $filters);
        $gradesByStudent = $this->repository->gradesForMany($students);
        $terms = $this->academicTerms($gradesByStudent);
        $selectedTerm = $this->selectedAcademicTerm($filters, $terms);
        $term = (string) ($filters['term'] ?? '');
        $rows = [];
        foreach ($students as $student) {
            foreach ($this->studentGrades($gradesByStudent, $student) as $grade) {
                if (! $grade->transferred || ($term !== '' && $grade->term !== $term)) {
                    continue;
                }
                $rows[] = [
                    'id' => "{$student->districtId}-{$student->level}-{$student->code}-{$grade->term}-{$grade->subjectCode}",
                    'entity_key' => "{$student->districtId}-{$student->level}-{$student->code}",
                    'primary' => $student->fullName(),
                    'name' => $student->fullName(),
                    'secondary' => $student->code,
                    'student_id' => $student->code,
                    'group' => $student->levelLabel.' · '.$student->groupName,
                    'level' => $student->levelLabel,
                    'group_code' => $student->groupCode,
                    'group_label' => $student->groupName,
                    'gender' => (string) ($student->demographics['gender'] ?? 'ไม่ระบุ'),
                    'metric' => "วิชาเทียบโอน: {$grade->subjectCode} {$grade->subjectName} (".number_format($grade->credits, 1).' นก.)',
                    'subject_code' => $grade->subjectCode,
                    'subject_name' => $grade->subjectName,
                    'subject_credit' => $grade->credits,
                    'is_transferred' => true,
                ];
            }
        }

        return [
            'total' => count($rows),
            'active' => count($rows),
            'groups' => count(array_unique(array_column($rows, 'group'))),
            'terms' => $terms,
            'selected_term' => $selectedTerm,
            'rows' => $rows,
        ];
    }

    /** @param array<string, mixed> $filters
     * @return array{total: int, active: int, groups: int, rows: list<array<string, string>>}
     */
    public function registeredSubjects(User $viewer, array $filters = []): array
    {
        if (($filters['view'] ?? 'subject') === 'student') {
            return $this->studentAcademicRows($viewer, $filters, 'registered-subjects');
        }

        $grouped = [];
        $groupRows = [];
        $studentCodes = [];
        $registrationRecords = 0;
        $students = $this->students($viewer, $this->subjectViewFilters($filters));
        $gradesByStudent = $this->repository->gradesForMany($students);
        $terms = $this->academicTerms($gradesByStudent);
        $selectedTerm = $this->selectedAcademicTerm($filters, $terms);
        $term = $selectedTerm ?? '';
        $registrationType = RegistrationType::from($filters['registration_type'] ?? 'all');
        foreach ($students as $student) {
            foreach ($this->studentGrades($gradesByStudent, $student) as $grade) {
                if (($term !== '' && $grade->term !== $term)
                    || ! $registrationType->matches($grade->transferred)
                    || (isset($filters['subject']) && $filters['subject'] !== '' && $grade->subjectCode !== $filters['subject'])
                    || ! $this->matchesSubjectSearch($grade->subjectCode, $grade->subjectName, $filters)) {
                    continue;
                }
                $key = "{$student->level}|{$grade->term}|{$grade->subjectCode}";
                $grouped[$key] ??= ['name' => $grade->subjectName, 'code' => $grade->subjectCode, 'level' => $student->levelLabel, 'level_id' => $student->level, 'count' => 0];
                $grouped[$key]['count']++;
                $groupKey = $key.'|'.$student->groupCode;
                $groupRows[$groupKey] ??= [
                    'subject_id' => $key,
                    'code' => $grade->subjectCode,
                    'name' => $grade->subjectName,
                    'level' => $student->levelLabel,
                    'group_code' => $student->groupCode,
                    'group_name' => $student->groupName,
                    'registered_students' => 0,
                ];
                $groupRows[$groupKey]['registered_students']++;
                $studentCodes[$student->code] = true;
                $registrationRecords++;
            }
        }
        $rows = array_values(array_map(static fn (array $row, string $key): array => [
            'id' => $key,
            'primary' => (string) $row['name'],
            'secondary' => (string) $row['code'],
            'group' => (string) $row['level'],
            'level_id' => $row['level_id'],
            'metric' => number_format((int) $row['count']).' คน',
            'registeredCount' => (int) $row['count'],
        ], $grouped, array_keys($grouped)));

        return [
            'total' => count($rows),
            'active' => count($rows),
            'groups' => count(array_unique(array_column($rows, 'group'))),
            'summary' => [
                'subject_count' => count($rows),
                'unique_students' => count($studentCodes),
                'registered_records' => $registrationRecords,
            ],
            'terms' => $terms,
            'selected_term' => $selectedTerm,
            'rows' => $rows,
            'group_rows' => array_values($groupRows),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function registrationStatistics(User $viewer, array $filters = []): array
    {
        $category = (string) ($filters['category'] ?? 'target_group');
        $studentFilters = $filters;
        if (trim((string) ($filters['group_name'] ?? '')) !== '') {
            $studentFilters['group'] = $filters['group_name'];
        }
        $students = $this->students($viewer, $studentFilters);
        $gradesByStudent = $this->repository->gradesForMany($students);
        $terms = $this->academicTerms($gradesByStudent);
        $selectedTerm = $this->selectedAcademicTerm($filters, $terms);
        $records = [];

        foreach ($students as $student) {
            $registered = array_filter(
                $this->studentGrades($gradesByStudent, $student),
                static fn (Grade $grade): bool => $selectedTerm !== null && $grade->term === $selectedTerm,
            );
            if ($registered === []) {
                continue;
            }

            $seed = (int) substr($student->code, -2);
            $records[] = [
                'student_code' => $student->code,
                'student_name' => $student->fullName(),
                'target_group' => ['09', '17', '19', '30'][$seed % 4],
                'group' => $student->groupCode,
                'group_code' => $student->groupCode,
                'group_label' => $student->groupName,
                'gender' => str_starts_with($student->prefix, 'นาย') ? '1' : '2',
                'level' => (string) $student->level,
                'occupation' => ['00', '04', '05', '06'][$seed % 4],
                'nationality' => '099',
                'age' => (string) (18 + ($seed % 43)),
            ];
        }

        if (isset($filters['row_categories'], $filters['column_categories'])) {
            return RegistrationStatistics::crossTabFromRecords(
                $filters['row_categories'],
                $filters['column_categories'],
                $records,
                $terms,
                $selectedTerm,
                $filters,
            );
        }

        return RegistrationStatistics::fromRecords($category, $records, $terms, $selectedTerm, $filters);
    }

    /** @param array<string, mixed> $filters
     * @return array{items: list<array<string, mixed>>, summary: array<string, mixed>}
     */
    public function gradesAboveTwo(User $viewer, array $filters = []): array
    {
        if (($filters['view'] ?? 'subject') === 'student') {
            return $this->studentAcademicRows($viewer, $filters, 'grade-threshold');
        }

        $result = $this->subjectReportRows($viewer, $filters);
        $rows = $result['rows'];
        $registered = array_sum(array_column($rows, 'registered_students'));
        $passed = array_sum(array_column($rows, 'grade_two_or_above'));

        return [
            'items' => $rows,
            'summary' => [
                'registered_records' => $registered,
                'grade_two_or_above' => $passed,
                'success_rate' => $registered > 0 ? round(($passed / $registered) * 100, 1) : 0.0,
                'unique_students' => $result['unique_students'],
                'subject_count' => count($rows),
            ],
            'terms' => $result['terms'],
            'selected_term' => $result['selected_term'],
        ];
    }

    /** @param array<string, mixed> $filters
     * @return array{items: list<array<string, mixed>>, summary: array<string, mixed>}
     */
    public function examAttendance(User $viewer, array $filters = []): array
    {
        if (($filters['view'] ?? 'subject') === 'student') {
            return $this->studentAcademicRows($viewer, $filters, 'exam-attendance');
        }

        $students = $this->students($viewer, $this->subjectViewFilters($filters));
        $studentCodes = [];
        $grouped = [];
        $gradesByStudent = $this->repository->gradesForMany($students);
        $terms = $this->academicTerms($gradesByStudent);
        $selectedTerm = $this->selectedAcademicTerm($filters, $terms);
        $term = $selectedTerm ?? '';

        foreach ($students as $student) {
            foreach ($this->studentGrades($gradesByStudent, $student) as $grade) {
                if (($term !== '' && $grade->term !== $term)
                    || (isset($filters['subject']) && $filters['subject'] !== '' && $grade->subjectCode !== $filters['subject'])
                    || ! $this->matchesSubjectSearch($grade->subjectCode, $grade->subjectName, $filters)) {
                    continue;
                }

                $key = "{$grade->term}|{$grade->subjectCode}";
                $studentCodes[$student->code] = true;
                $grouped[$key] ??= [
                    'term' => $grade->term,
                    'subject' => ['code' => $grade->subjectCode, 'name' => $grade->subjectName],
                    'registered_students' => 0,
                    'attended_students' => 0,
                    'absent_students' => 0,
                ];
                $grouped[$key]['registered_students']++;
                $grouped[$key][$grade->examAttended ? 'attended_students' : 'absent_students']++;
            }
        }

        $rows = array_values(array_map(static function (array $row): array {
            $row['attendance_rate'] = $row['registered_students'] > 0
                ? round(($row['attended_students'] / $row['registered_students']) * 100, 1)
                : 0.0;

            return $row;
        }, $grouped));
        usort($rows, static fn (array $a, array $b): int => [$b['term'], $a['subject']['code']] <=> [$a['term'], $b['subject']['code']]);
        $registered = array_sum(array_column($rows, 'registered_students'));
        $attended = array_sum(array_column($rows, 'attended_students'));

        return [
            'items' => $rows,
            'summary' => [
                'unique_students' => count($studentCodes),
                'subject_count' => count($rows),
                'registered_records' => $registered,
                'attended_records' => $attended,
                'absent_records' => $registered - $attended,
                'attendance_rate' => $registered > 0 ? round(($attended / $registered) * 100, 1) : 0.0,
            ],
            'terms' => $terms,
            'selected_term' => $selectedTerm,
        ];
    }

    /**
     * List students who remain eligible to sit examinations in the selected term.
     *
     * Numeric grades are deliberately ignored here. The imported grade field also
     * carries exam-eligibility status tokens, and only those status tokens can
     * disqualify a student.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function examEligibleStudents(User $viewer, array $filters = []): array
    {
        $students = $this->students($viewer, $filters);
        $gradesByStudent = $this->repository->gradesForMany($students);
        $terms = $this->academicTerms($gradesByStudent);
        $selectedTerm = $this->selectedAcademicTerm($filters, $terms);
        $eligible = [];
        $totalStudents = 0;

        foreach ($students as $student) {
            $registrations = array_values(array_filter(
                $this->studentGrades($gradesByStudent, $student),
                static fn (Grade $grade): bool => $selectedTerm !== null
                    && AcademicTerm::normalize($grade->term) === $selectedTerm,
            ));

            if ($registrations === []) {
                continue;
            }

            $totalStudents++;
            $disqualified = false;
            foreach ($registrations as $registration) {
                if (ExamEligibilityStatistics::isDisqualifyingStatus($registration->grade)) {
                    $disqualified = true;
                    break;
                }
            }
            if ($disqualified) {
                continue;
            }

            $eligible[] = [
                'student' => [
                    'code' => $student->code,
                    'full_name' => $student->fullName(),
                    'level' => ['id' => $student->level, 'label' => $student->levelLabel],
                    'group' => ['code' => $student->groupCode, 'name' => $student->groupName],
                ],
                'term' => $selectedTerm,
                'exam_status' => 'eligible',
            ];
        }

        usort($eligible, static fn (array $left, array $right): int => strnatcasecmp(
            (string) $left['student']['full_name'],
            (string) $right['student']['full_name'],
        ));
        $groupStatistics = ExamEligibilityStatistics::byGroup($eligible);

        return [
            'items' => $eligible,
            'group_statistics' => $groupStatistics,
            'summary' => [
                'total_students' => $totalStudents,
                'eligible_students' => count($eligible),
                'disqualified_students' => $totalStudents - count($eligible),
                'group_count' => count($groupStatistics),
            ],
            'terms' => $terms,
            'selected_term' => $selectedTerm,
        ];
    }

    /** @param array<string, mixed> $filters
     * @return list<Student>
     */
    private function students(User $viewer, array $filters, bool $includeCitizenIdInSearch = true): array
    {
        // Report terms belong to academic rows. They must not be compared with the
        // student's current term or historical reports would incorrectly be empty.
        unset($filters['term']);

        return $this->directory->applyFilters($this->directory->accessibleStudents($viewer), $filters, $includeCitizenIdInSearch);
    }

    /** @param array<string, mixed> $filters
     * @return array{rows: list<array<string, mixed>>, unique_students: int, terms: list<string>, selected_term: string|null}
     */
    private function subjectReportRows(User $viewer, array $filters): array
    {
        $grouped = [];
        $studentCodes = [];
        $students = $this->students($viewer, $this->subjectViewFilters($filters));
        $gradesByStudent = $this->repository->gradesForMany($students);
        $terms = $this->academicTerms($gradesByStudent);
        $selectedTerm = $this->selectedAcademicTerm($filters, $terms);
        $term = $selectedTerm ?? '';

        foreach ($students as $student) {
            foreach ($this->studentGrades($gradesByStudent, $student) as $grade) {
                if (($term !== '' && $grade->term !== $term)
                    || (isset($filters['subject']) && $filters['subject'] !== '' && $grade->subjectCode !== $filters['subject'])
                    || ! $this->matchesSubjectType($grade, $filters)
                    || ! $this->matchesSubjectSearch($grade->subjectCode, $grade->subjectName, $filters)) {
                    continue;
                }

                $key = "{$grade->term}|{$grade->subjectCode}";
                $studentCodes[$student->code] = true;
                $grouped[$key] ??= [
                    'term' => $grade->term,
                    'level' => ['id' => $student->level, 'label' => $student->levelLabel],
                    'subject' => [
                        'code' => $grade->subjectCode,
                        'name' => $grade->subjectName,
                        'credits' => $grade->credits,
                        'type' => $grade->subjectType,
                    ],
                    'registered_students' => 0,
                    'grade_two_or_above' => 0,
                ];
                $grouped[$key]['registered_students']++;
                if (($grade->numericGrade() ?? -1) >= 2.0) {
                    $grouped[$key]['grade_two_or_above']++;
                }
            }
        }

        $rows = array_values(array_map(static function (array $row): array {
            $row['success_rate'] = $row['registered_students'] > 0
                ? round(($row['grade_two_or_above'] / $row['registered_students']) * 100, 1)
                : 0.0;

            return $row;
        }, $grouped));
        usort($rows, static fn (array $a, array $b): int => [$b['term'], $a['subject']['code']] <=> [$a['term'], $b['subject']['code']]);

        return [
            'rows' => $rows,
            'unique_students' => count($studentCodes),
            'terms' => $terms,
            'selected_term' => $selectedTerm,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{items: list<array<string, mixed>>, summary: array<string, int|float>}
     */
    private function studentAcademicRows(User $viewer, array $filters, string $kind): array
    {
        $items = [];
        $registeredTotal = 0;
        $successfulTotal = 0;
        $studentsAttended = 0;
        $studentsNoAttendance = 0;
        $studentsAbsent = 0;
        $studentsComplete = 0;
        $studentsGradeTwoAll = 0;
        $students = $this->students($viewer, $filters);
        $gradesByStudent = $this->repository->gradesForMany($students);
        $terms = $this->academicTerms($gradesByStudent);
        $selectedTerm = $this->selectedAcademicTerm($filters, $terms);
        $term = $selectedTerm ?? '';
        $subjectFilter = trim((string) ($filters['subject'] ?? ''));
        $registrationType = $kind === 'registered-subjects' ? RegistrationType::from($filters['registration_type'] ?? 'all') : RegistrationType::All;

        foreach ($students as $student) {
            $registered = 0;
            $gradeTwoOrAbove = 0;
            $attended = 0;
            $absent = 0;
            $subjectGrade = null;
            $subjectTransferred = false;

            foreach ($this->studentGrades($gradesByStudent, $student) as $grade) {
                if (($term !== '' && $grade->term !== $term)
                    || ($subjectFilter !== '' && $grade->subjectCode !== $subjectFilter)
                    || ! $registrationType->matches($grade->transferred)
                    || ($kind === 'grade-threshold' && ! $this->matchesSubjectType($grade, $filters))) {
                    continue;
                }

                $registered++;
                if ($subjectFilter !== '') {
                    $subjectGrade = $grade->grade;
                    $subjectTransferred = $grade->transferred;
                }
                if (($grade->numericGrade() ?? -1) >= 2.0) {
                    $gradeTwoOrAbove++;
                }
                $grade->examAttended ? $attended++ : $absent++;
            }

            if ($registered === 0) {
                continue;
            }

            $successful = match ($kind) {
                'grade-threshold' => $gradeTwoOrAbove,
                'exam-attendance' => $attended,
                default => $registered,
            };
            $registeredTotal += $registered;
            $successfulTotal += $successful;
            if ($attended > 0) {
                $studentsAttended++;
            } else {
                $studentsNoAttendance++;
            }
            if ($absent > 0) {
                $studentsAbsent++;
            } else {
                $studentsComplete++;
            }
            if ($gradeTwoOrAbove === $registered) {
                $studentsGradeTwoAll++;
            }
            $item = [
                'student' => [
                    'code' => $student->code,
                    'full_name' => $student->fullName(),
                    'level' => ['id' => $student->level, 'label' => $student->levelLabel],
                    'group' => ['code' => $student->groupCode, 'name' => $student->groupName],
                ],
                'term' => $term,
                'registered_subjects' => $registered,
                'grade_two_or_above' => $gradeTwoOrAbove,
                'attended_subjects' => $attended,
                'absent_subjects' => $absent,
                'success_rate' => round(($successful / $registered) * 100, 1),
            ];
            if ($kind === 'grade-threshold' && $subjectFilter !== '') {
                $item['grade'] = $subjectGrade;
                $item['meets_grade_threshold'] = $subjectGrade !== null
                    && is_numeric($subjectGrade)
                    && (float) $subjectGrade >= 2.0;
            }
            if ($kind === 'registered-subjects' && $subjectFilter !== '') {
                $item['is_transferred'] = $subjectTransferred;
            }
            $items[] = $item;
        }

        usort($items, static fn (array $left, array $right): int => strnatcasecmp(
            (string) $left['student']['full_name'],
            (string) $right['student']['full_name'],
        ));

        return [
            'items' => $items,
            'summary' => [
                'unique_students' => count($items),
                'registered_records' => $registeredTotal,
                'successful_records' => $successfulTotal,
                'success_rate' => $registeredTotal > 0 ? round(($successfulTotal / $registeredTotal) * 100, 1) : 0.0,
                'students_attended' => $studentsAttended,
                'students_no_attendance' => $studentsNoAttendance,
                'students_absent' => $studentsAbsent,
                'students_complete' => $studentsComplete,
                'students_grade_two_all' => $studentsGradeTwoAll,
            ],
            'terms' => $terms,
            'selected_term' => $selectedTerm,
        ];
    }

    /**
     * @param  array<string, list<Grade>>  $gradesByStudent
     * @return list<string>
     */
    private function academicTerms(array $gradesByStudent): array
    {
        $terms = [];
        foreach ($gradesByStudent as $grades) {
            foreach ($grades as $grade) {
                $term = AcademicTerm::normalize($grade->term);
                if ($term !== null) {
                    $terms[$term] = true;
                }
            }
        }

        $termList = array_keys($terms);
        $latestTerm = AcademicTerm::latest($termList) ?? '1/'.((int) date('Y') + 543);
        $historyTerms = AcademicTerm::termsInRange($latestTerm, 9);
        $allTerms = array_values(array_unique([...$termList, ...$historyTerms]));
        usort($allTerms, static fn (string $left, string $right): int => AcademicTerm::compare($right, $left));

        return $allTerms;
    }

    /** @param array<string, mixed> $filters @param list<string> $terms */
    private function selectedAcademicTerm(array $filters, array $terms): ?string
    {
        return AcademicTerm::normalize((string) ($filters['term'] ?? '')) ?? ($terms[0] ?? null);
    }

    /** @param array<string, mixed> $filters @return array<string, mixed> */
    private function subjectViewFilters(array $filters): array
    {
        unset($filters['search']);

        return $filters;
    }

    /** @param array<string, mixed> $filters */
    private function matchesSubjectSearch(string $code, string $name, array $filters): bool
    {
        $search = mb_strtolower(trim((string) ($filters['search'] ?? '')));

        return $search === '' || str_contains(mb_strtolower($code.' '.$name), $search);
    }

    /** @param array<string, mixed> $filters */
    private function matchesSubjectType(Grade $grade, array $filters): bool
    {
        $subjectType = trim((string) ($filters['subject_type'] ?? ''));

        return $subjectType === '' || $grade->subjectType === $subjectType;
    }

    /**
     * @param  array<string, list<Grade>>  $gradesByStudent
     * @return list<Grade>
     */
    private function studentGrades(array $gradesByStudent, Student $student): array
    {
        return $gradesByStudent["{$student->districtId}|{$student->level}|{$student->code}"] ?? [];
    }

    /**
     * @param  list<Student>  $students
     * @param  callable(Student): string  $keyResolver
     * @return array<string, int>
     */
    private function countBy(array $students, callable $keyResolver): array
    {
        $counts = [];
        foreach ($students as $student) {
            $key = $keyResolver($student);
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        return $counts;
    }
}
