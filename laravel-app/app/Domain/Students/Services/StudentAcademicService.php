<?php

namespace App\Domain\Students\Services;

use App\Domain\Students\Models\Grade;
use App\Domain\Students\Models\KpchActivity;
use App\Domain\Students\Models\MoralAssessment;
use App\Domain\Students\Models\RegisteredSubject;
use App\Domain\Students\Models\Student;
use App\Domain\Students\Repositories\FinalExamScoreRepository;
use App\Domain\Students\Repositories\StudentRepository;
use App\Domain\Students\Support\AcademicTerm;
use App\Domain\Students\Support\CurriculumCatalog;
use App\Domain\Students\Support\ImportedFinalExam;
use App\Domain\Students\Support\ImportedScoreCalculationAudit;
use App\Domain\Students\Support\RegistrationType;
use App\Domain\Students\Support\StudentGroupOptions;
use App\Models\User;

final readonly class StudentAcademicService
{
    public function __construct(
        private StudentRepository $repository,
        private StudentDirectoryService $directory,
    ) {}

    /** @return array{student: Student, items: list<Grade>, summary: array<string, mixed>}|null */
    public function grades(User $viewer, string $code, ?string $term = null, mixed $level = null, bool $directoryContext = false): ?array
    {
        $student = $directoryContext ? $this->directory->findForDirectory($viewer, $code, $level, $term) : $this->directory->findAccessible($viewer, $code, $level);

        if ($student === null) {
            return null;
        }

        $items = array_values(array_filter(
            $this->repository->gradesFor($student),
            static fn (Grade $grade): bool => $term === null || $grade->term === $term,
        ));
        usort($items, static fn (Grade $a, Grade $b): int => [$b->term, $a->subjectCode] <=> [$a->term, $b->subjectCode]);
        $summary = $this->summarizeGrades($items);
        $gradesByTerm = [];
        foreach ($items as $grade) {
            $gradesByTerm[$grade->term][] = $grade;
        }
        $termSummaries = [];
        foreach ($gradesByTerm as $academicTerm => $termGrades) {
            $termSummary = $this->summarizeGrades($termGrades);
            $termSummaries[] = [
                'term' => $academicTerm,
                'gpa' => $termSummary['gpax'],
                'earned_credits' => $termSummary['earned_credits'],
                'compulsory_credits' => $termSummary['compulsory_credits'],
                'elective_credits' => $termSummary['elective_credits'],
                'graded_credits' => $termSummary['graded_credits'],
                'registered_subjects' => $termSummary['registered_subjects'],
                'passed_subjects' => $termSummary['passed_subjects'],
            ];
        }
        usort($termSummaries, static function (array $left, array $right): int {
            $leftTerm = AcademicTerm::normalize((string) $left['term']);
            $rightTerm = AcademicTerm::normalize((string) $right['term']);

            return $leftTerm !== null && $rightTerm !== null
                ? AcademicTerm::compare($rightTerm, $leftTerm)
                : strcmp((string) $right['term'], (string) $left['term']);
        });
        $summary['term_summaries'] = $termSummaries;

        return [
            'student' => $student,
            'items' => $items,
            'summary' => $summary,
        ];
    }

    /**
     * @param  list<Student>  $students  The already authorized directory page.
     * @return array<string, ?float>
     */
    public function termGpas(array $students, string $term): array
    {
        $gpas = [];
        foreach (array_chunk($students, 500) as $page) {
            foreach ($this->repository->gradesForMany($page) as $key => $grades) {
                $termGrades = array_filter($grades, static fn (Grade $grade): bool => $grade->term === $term);
                $gpas[$key] = $this->summarizeGrades($termGrades)['gpax'];
            }
        }

        return $gpas;
    }

    /**
     * @param  list<Grade>  $items
     * @return array{gpax: ?float, earned_credits: float, compulsory_credits: float, elective_credits: float, graded_credits: float, registered_subjects: int, passed_subjects: int}
     */
    private function summarizeGrades(array $items): array
    {
        $weightedPoints = 0.0;
        $gradedCredits = 0.0;
        $earnedCredits = 0.0;
        $compulsoryCredits = 0.0;
        $electiveCredits = 0.0;
        $passedSubjects = 0;

        foreach ($items as $grade) {
            $numeric = $grade->numericGrade();
            // Preserve the established legacy GPA rule: failed numeric grades
            // do not contribute points or denominator credits.
            if ($numeric !== null && $numeric >= 1.0) {
                $weightedPoints += $numeric * $grade->credits;
                $gradedCredits += $grade->credits;
            }
            if (! $grade->isPassed()) {
                continue;
            }

            $passedSubjects++;
            $earnedCredits += $grade->credits;
            if ($grade->subjectType === 'compulsory') {
                $compulsoryCredits += $grade->credits;
            } elseif ($grade->subjectType === 'elective') {
                $electiveCredits += $grade->credits;
            }
        }

        return [
            'gpax' => $gradedCredits > 0 ? round($weightedPoints / $gradedCredits, 2) : null,
            'earned_credits' => round($earnedCredits, 2),
            'compulsory_credits' => round($compulsoryCredits, 2),
            'elective_credits' => round($electiveCredits, 2),
            'graded_credits' => round($gradedCredits, 2),
            'registered_subjects' => count($items),
            'passed_subjects' => $passedSubjects,
        ];
    }

    /** @param array<string, mixed> $filters */
    public function finalExamAverages(User $viewer, array $filters): array
    {
        abort_unless(in_array($viewer->role, ['teacher', 'admin', 'super_admin'], true), 403);
        $data = $this->repository instanceof FinalExamScoreRepository
            ? $this->repository->finalExamScores($viewer, $filters)
            : $this->finalExamScoresFromGrades($viewer, $filters);
        $subjects = [];
        foreach ($data['scores'] as $exam) {
            $key = $exam['term'].'|'.$exam['level'].'|'.$exam['subject_code'];
            $score = $exam['score'];
            unset($exam['score']);
            $subjects[$key] ??= [...$exam, 'exam_count' => 0, 'score_total' => 0.0];
            $subjects[$key]['exam_count']++;
            $subjects[$key]['score_total'] += $score;
        }

        $rows = [];
        foreach ($subjects as $subject) {
            $subject['average_final_score'] = round($subject['score_total'] / $subject['exam_count'], 2);
            unset($subject['score_total']);
            $rows[] = $subject;
        }
        usort($rows, static fn (array $a, array $b): int => AcademicTerm::compare($b['term'], $a['term'])
            ?: ([$a['level'], $a['subject_code']] <=> [$b['level'], $b['subject_code']]));

        return ['terms' => $data['terms'], 'selected_term' => $data['selected_term'], 'rows' => $rows];
    }

    private function finalExamScoresFromGrades(User $viewer, array $filters): array
    {
        $students = array_values(array_filter(
            $this->directory->accessibleStudents($viewer),
            static fn (Student $student): bool => (! isset($filters['level']) || (int) $filters['level'] === $student->level)
                && StudentGroupOptions::matches($student, (string) ($filters['group'] ?? '')),
        ));
        $grades = $this->repository->gradesForMany($students);
        $scores = [];
        $terms = [];
        $type = $filters['subject_type'] ?? '';
        foreach ($students as $student) {
            $key = "{$student->districtId}|{$student->level}|{$student->code}";
            foreach ($grades[$key] ?? [] as $grade) {
                $term = AcademicTerm::normalize($grade->term);
                if ($term === null || $grade->transferred || $grade->remedial) {
                    continue;
                }
                $terms[$term] = true;
                $score = ImportedFinalExam::score($grade->finalExamScore, $grade->grade);
                if ($score === null || ($type !== '' && $type !== $grade->subjectType)) {
                    continue;
                }
                $scores[] = [
                    'term' => $term,
                    'level' => $student->level,
                    'level_label' => $student->levelLabel,
                    'subject_code' => $grade->subjectCode,
                    'subject_name' => $grade->subjectName,
                    'subject_type' => $grade->subjectType,
                    'score' => $score,
                ];
            }
        }
        $terms = array_keys($terms);
        usort($terms, static fn (string $a, string $b): int => AcademicTerm::compare($b, $a));
        $requested = $filters['term'] ?? null;
        $selectedTerm = $requested === 'all' ? null : (AcademicTerm::normalize($requested) ?? $terms[0] ?? null);
        if ($selectedTerm !== null) {
            $scores = array_filter($scores, static fn (array $score): bool => $score['term'] === $selectedTerm);
        }

        return ['terms' => $terms, 'selected_term' => $selectedTerm, 'scores' => $scores];
    }

    /**
     * Return imported ITW51 score details for the staff score grid. Student and
     * grade reads retain the repository's latest-batch rule and directory scope.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function importedScores(User $viewer, array $filters = []): array
    {
        abort_unless(in_array($viewer->role, ['teacher', 'admin', 'super_admin'], true), 403);

        $accessible = $this->directory->accessibleStudents($viewer);
        $levels = [];
        foreach ($accessible as $student) {
            $levels[$student->level] = $student->levelLabel;
        }
        $selectedLevel = ! empty($filters['level']) ? (int) $filters['level'] : null;
        $groups = StudentGroupOptions::fromStudents($accessible, $selectedLevel);

        $students = array_values(array_filter($accessible, static function (Student $student) use ($filters): bool {
            if (! empty($filters['level']) && (int) $filters['level'] !== $student->level) {
                return false;
            }
            $group = trim((string) ($filters['group'] ?? ''));
            if ($group !== '' && ! StudentGroupOptions::matches($student, $group)) {
                return false;
            }
            $search = mb_strtolower(trim((string) ($filters['search'] ?? '')));

            return $search === '' || str_contains(mb_strtolower($student->code.' '.$student->fullName()), $search);
        }));

        $gradesByStudent = $this->repository->gradesForMany($students);
        $terms = [];
        foreach ($gradesByStudent as $grades) {
            foreach ($grades as $grade) {
                $normalized = AcademicTerm::normalize($grade->term);
                if ($normalized !== null) {
                    $terms[$normalized] = true;
                }
            }
        }
        $termOptions = array_keys($terms);
        usort($termOptions, static fn (string $left, string $right): int => AcademicTerm::compare($right, $left));
        $requestedTerm = trim((string) ($filters['term'] ?? ''));
        $selectedTerm = match (true) {
            $requestedTerm === 'all' => null,
            $requestedTerm !== '' => AcademicTerm::normalize($requestedTerm),
            default => $termOptions[0] ?? null,
        };
        $subjectCode = trim((string) ($filters['subject_code'] ?? ''));
        $calculationStatus = trim((string) ($filters['calculation_status'] ?? ''));
        $midtermStatus = trim((string) ($filters['midterm_status'] ?? ''));
        $subjects = [];
        $rows = [];
        $calculationAudit = [
            'total_rows' => 0,
            'checked_rows' => 0,
            'incorrect_rows' => 0,
            'not_checkable_rows' => 0,
            'low_midterm_rows' => 0,
        ];

        foreach ($students as $student) {
            $studentKey = "{$student->districtId}|{$student->level}|{$student->code}";
            foreach ($gradesByStudent[$studentKey] ?? [] as $grade) {
                if ($selectedTerm !== null && AcademicTerm::normalize($grade->term) !== $selectedTerm) {
                    continue;
                }

                $subjects[$student->level.'|'.$grade->subjectCode] = [
                    'code' => $grade->subjectCode,
                    'name' => $grade->subjectName,
                    'level' => $student->level,
                ];
                if ($subjectCode !== '' && $grade->subjectCode !== $subjectCode) {
                    continue;
                }

                $assessmentScores = array_slice(array_pad($grade->assessmentScores, 9, null), 0, 9);
                $audit = ImportedScoreCalculationAudit::inspect($grade);
                $isLowMidterm = $grade->courseworkScore !== null && is_numeric($grade->courseworkScore) && (float) $grade->courseworkScore < 40.0;

                $calculationAudit['total_rows']++;
                if ($isLowMidterm) {
                    $calculationAudit['low_midterm_rows']++;
                }
                if ($audit['status'] === 'not_checkable') {
                    $calculationAudit['not_checkable_rows']++;
                } else {
                    $calculationAudit['checked_rows']++;
                }
                if ($audit['status'] === 'incorrect') {
                    $calculationAudit['incorrect_rows']++;
                }
                if ($calculationStatus === 'incorrect' && $audit['status'] !== 'incorrect') {
                    continue;
                }
                if ($midtermStatus === 'below_40' && ! $isLowMidterm) {
                    continue;
                }

                $rows[] = [
                    'student_code' => $student->code,
                    'full_name' => $student->fullName(),
                    'group_code' => $student->groupCode,
                    'group_name' => $student->groupName,
                    'level' => $student->level,
                    'subject_code' => $grade->subjectCode,
                    'subject_name' => $grade->subjectName,
                    'learning_method' => $grade->learningMethod ?? '-',
                    'academic_term' => $grade->term,
                    'is_transferred' => $grade->transferred,
                    'assessment_scores' => $assessmentScores,
                    'midterm_score' => $grade->courseworkScore,
                    'coursework_score' => $grade->courseworkScore,
                    'final_exam_score' => $grade->finalExamScore,
                    'total_score' => $grade->totalScore,
                    'grade' => $grade->grade,
                    'is_remedial' => $grade->remedial,
                    'calculation_audit' => $audit,
                ];
            }
        }

        usort($rows, static fn (array $left, array $right): int => [
            $left['student_code'], $left['subject_code'],
        ] <=> [
            $right['student_code'], $right['subject_code'],
        ]);
        $subjectOptions = array_values($subjects);
        usort($subjectOptions, static fn (array $left, array $right): int => [
            $left['level'], $left['code'],
        ] <=> [
            $right['level'], $right['code'],
        ]);
        ksort($levels);
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(1000, max(1, (int) ($filters['per_page'] ?? 250)));
        $total = count($rows);
        $pagedRows = array_values(array_slice($rows, ($page - 1) * $perPage, $perPage));

        return [
            'terms' => $termOptions,
            'selected_term' => $selectedTerm,
            'levels' => array_map(
                static fn (int $value, string $label): array => ['value' => $value, 'label' => $label],
                array_keys($levels),
                array_values($levels),
            ),
            'groups' => $groups,
            'subjects' => $subjectOptions,
            'score_labels' => [
                'คะแนนบันทึกการเรียนรู้',
                'คะแนนบันทึกการฝึกทักษะ',
                'คะแนนรายงาน/รายงานเชิงปฏิบัติการ',
                'คะแนนแบบฝึกหัด',
                'คะแนนแต้มสะสมงาน',
                'คะแนนผลงาน/ชิ้นงาน',
                'คะแนนโครงงาน',
                'คะแนนทดสอบย่อย',
                'คะแนนอื่นๆ',
            ],
            'calculation_audit' => $calculationAudit,
            'rows' => $pagedRows,
            'pagination' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => max(1, (int) ceil($total / $perPage)),
            ],
        ];
    }

    /** @return array{student: Student, items: list<KpchActivity>, summary: array<string, mixed>}|null */
    public function kpch(User $viewer, string $code, ?string $term = null, mixed $level = null, bool $directoryContext = false): ?array
    {
        $student = $directoryContext ? $this->directory->findForDirectory($viewer, $code, $level, $term) : $this->directory->findAccessible($viewer, $code, $level);

        if ($student === null) {
            return null;
        }

        $items = array_values(array_filter(
            $this->repository->kpchFor($student),
            static fn (KpchActivity $activity): bool => $term === null || $activity->term === $term,
        ));
        $hours = array_sum(array_map(static fn (KpchActivity $activity): float => $activity->hours, $items));

        return [
            'student' => $student,
            'items' => $items,
            'summary' => [
                'total_hours' => $hours,
                'target_hours' => 200,
                'progress_percent' => round(min(100, ($hours / 200) * 100), 1),
                'remaining_hours' => max(0, round(200 - $hours, 1)),
                'activity_count' => count($items),
            ],
        ];
    }

    /** @return array{student: Student, items: list<MoralAssessment>, summary: array<string, mixed>}|null */
    public function moral(User $viewer, string $code, ?string $term = null, mixed $level = null): ?array
    {
        $student = $this->directory->findAccessible($viewer, $code, $level);

        if ($student === null) {
            return null;
        }

        $items = array_values(array_filter(
            $this->repository->moralFor($student),
            static fn (MoralAssessment $assessment): bool => $term === null || $assessment->term === $term,
        ));
        $latest = $items[0] ?? null;

        return [
            'student' => $student,
            'items' => $items,
            'summary' => [
                'latest_term' => $latest?->term,
                'latest_result' => $latest?->result,
                'latest_score' => $latest?->score,
                'latest_percent' => $latest !== null && $latest->maximumScore > 0
                    ? round(($latest->score / $latest->maximumScore) * 100, 1)
                    : null,
            ],
        ];
    }

    /**
     * @return array{
     *     student: Student,
     *     items: list<RegisteredSubject>,
     *     summary: array<string, mixed>,
     *     kpch?: array{items: list<KpchActivity>, summary: array<string, mixed>}
     * }|null
     */
    public function subjects(
        User $viewer,
        string $code,
        ?string $term = null,
        mixed $level = null,
        ?RegistrationType $registrationType = null,
        bool $includeKpch = false,
    ): ?array {
        $student = $registrationType === null
            ? $this->directory->findAccessible($viewer, $code, $level)
            : $this->directory->findForDirectory($viewer, $code, $level, $term);

        if ($student === null) {
            return null;
        }

        $items = array_values(array_filter(
            $this->repository->subjectsFor($student),
            static fn (RegisteredSubject $subject): bool => ($term === null || $subject->term === $term)
                && ($registrationType?->matches($subject->transferred) ?? true),
        ));

        $result = [
            'student' => $student,
            'items' => $items,
            'summary' => $this->summarizeSubjects($student, $items),
        ];

        if ($includeKpch) {
            $kpchItems = $this->repository->kpchFor($student);
            usort($kpchItems, static function (KpchActivity $left, KpchActivity $right): int {
                $leftTerm = AcademicTerm::normalize($left->term);
                $rightTerm = AcademicTerm::normalize($right->term);

                return $leftTerm !== null && $rightTerm !== null
                    ? AcademicTerm::compare($rightTerm, $leftTerm)
                    : strcmp($right->term, $left->term);
            });
            $activityHours = round(array_sum(array_map(static fn (KpchActivity $activity): float => $activity->hours, $kpchItems)), 1);
            $totalKpchHours = $kpchItems !== [] ? $activityHours : round($student->kpchHours, 1);

            $result['kpch'] = [
                'items' => $kpchItems,
                'summary' => [
                    'total_hours' => $totalKpchHours,
                    'target_hours' => 200,
                    'progress_percent' => round(min(100, ($totalKpchHours / 200) * 100), 1),
                    'remaining_hours' => max(0, round(200 - $totalKpchHours, 1)),
                    'activity_count' => count($kpchItems),
                    'is_complete' => $totalKpchHours >= 200,
                ],
            ];
        }

        return $result;
    }

    /**
     * Summarize registered and graded subjects, splitting earned and pending
     * credits by compulsory vs elective without double-counting repeated codes.
     *
     * @param  list<RegisteredSubject>  $items
     * @return array<string, mixed>
     */
    private function summarizeSubjects(Student $student, array $items): array
    {
        $requirements = CurriculumCatalog::creditRequirements($student->level);
        $requiredCredits = $requirements['total'] > 0 ? $requirements['total'] : round($student->creditsRequired, 2);
        $compulsoryRequired = $requirements['compulsory'] > 0 ? $requirements['compulsory'] : round($student->compulsoryCreditsRequired, 2);
        $electiveRequired = $requirements['elective'] > 0 ? $requirements['elective'] : round($student->electiveCreditsRequired, 2);

        $totalCredits = 0.0;
        $weightedPoints = 0.0;
        $gradedCredits = 0.0;
        $transferredSubjects = 0;
        $gradedSubjects = 0;
        $pendingSubjects = 0;
        $failedSubjects = 0;
        $earnedByCode = [];
        $pendingCandidates = [];

        foreach ($items as $index => $subject) {
            $credits = max(0.0, $subject->credits);
            $totalCredits += $credits;
            if ($subject->transferred) {
                $transferredSubjects++;
            }

            $rawGrade = $subject->grade !== null ? trim($subject->grade) : '';
            $hasGradeValue = $rawGrade !== '' && $rawGrade !== '-';
            $numeric = ($hasGradeValue && is_numeric($rawGrade)) ? (float) $rawGrade : null;
            $isPassed = $subject->transferred
                || $subject->registrationStatus === 'transferred'
                || $subject->registrationStatus === 'passed'
                || ($numeric !== null && $numeric >= 1.0)
                || in_array($rawGrade, ['ผ', 'ผ่าน'], true);
            $isGraded = $hasGradeValue || $subject->transferred || $subject->registrationStatus === 'transferred';
            $isPending = ! $isGraded;
            $isFailed = $isGraded && ! $isPassed;

            if ($isGraded) {
                $gradedSubjects++;
            } else {
                $pendingSubjects++;
            }
            if ($isFailed) {
                $failedSubjects++;
            }

            $normalizedCode = mb_strtoupper(trim($subject->code));
            $haystack = $normalizedCode.' '.mb_strtoupper(trim($subject->name));
            $isExamSubject = str_contains($haystack, 'N-NET') || str_contains($haystack, 'E-EXAM');
            if ($isExamSubject) {
                continue;
            }

            if ($numeric !== null && $numeric >= 1.0) {
                $weightedPoints += $numeric * $credits;
                $gradedCredits += $credits;
            }

            $dedupeKey = $normalizedCode !== '' ? $normalizedCode : '#'.$index;
            $type = $subject->type === 'compulsory' ? 'compulsory' : 'elective';

            if ($isPassed) {
                $earnedByCode[$dedupeKey] ??= ['type' => $type, 'credits' => $credits];
            } elseif ($isPending) {
                $pendingCandidates[] = ['key' => $dedupeKey, 'type' => $type, 'credits' => $credits];
            }
        }

        $compulsoryEarned = 0.0;
        $electiveEarned = 0.0;
        $compulsoryPassedSubjects = 0;
        $electivePassedSubjects = 0;
        foreach ($earnedByCode as $entry) {
            if ($entry['type'] === 'compulsory') {
                $compulsoryEarned += $entry['credits'];
                $compulsoryPassedSubjects++;
            } else {
                $electiveEarned += $entry['credits'];
                $electivePassedSubjects++;
            }
        }

        $pendingByCode = [];
        foreach ($pendingCandidates as $candidate) {
            if (! isset($earnedByCode[$candidate['key']])) {
                $pendingByCode[$candidate['key']] ??= $candidate;
            }
        }

        $compulsoryPending = 0.0;
        $electivePending = 0.0;
        foreach ($pendingByCode as $entry) {
            if ($entry['type'] === 'compulsory') {
                $compulsoryPending += $entry['credits'];
            } else {
                $electivePending += $entry['credits'];
            }
        }

        $earnedCredits = round($compulsoryEarned + $electiveEarned, 2);
        $pendingCredits = round($compulsoryPending + $electivePending, 2);
        $projectedCredits = round($earnedCredits + $pendingCredits, 2);
        $compulsoryProjected = round($compulsoryEarned + $compulsoryPending, 2);
        $electiveProjected = round($electiveEarned + $electivePending, 2);

        return [
            'subject_count' => count($items),
            'total_credits' => round($totalCredits, 2),
            'transferred_subjects' => $transferredSubjects,
            'passed_subjects' => count($earnedByCode),
            'graded_subjects' => $gradedSubjects,
            'pending_subjects' => $pendingSubjects,
            'failed_subjects' => $failedSubjects,
            'gpax' => $gradedCredits > 0 ? round($weightedPoints / $gradedCredits, 2) : null,
            'earned_credits' => $earnedCredits,
            'compulsory_earned_credits' => round($compulsoryEarned, 2),
            'elective_earned_credits' => round($electiveEarned, 2),
            'compulsory_passed_subjects' => $compulsoryPassedSubjects,
            'elective_passed_subjects' => $electivePassedSubjects,
            'pending_credits' => $pendingCredits,
            'compulsory_pending_credits' => round($compulsoryPending, 2),
            'elective_pending_credits' => round($electivePending, 2),
            'projected_credits' => $projectedCredits,
            'compulsory_projected_credits' => $compulsoryProjected,
            'elective_projected_credits' => $electiveProjected,
            'required_credits' => round($requiredCredits, 2),
            'compulsory_required_credits' => round($compulsoryRequired, 2),
            'elective_required_credits' => round($electiveRequired, 2),
            'remaining_credits' => max(0.0, round($requiredCredits - $earnedCredits, 2)),
            'compulsory_remaining_credits' => max(0.0, round($compulsoryRequired - $compulsoryEarned, 2)),
            'elective_remaining_credits' => max(0.0, round($electiveRequired - $electiveEarned, 2)),
            'projected_remaining_credits' => max(0.0, round($requiredCredits - $projectedCredits, 2)),
            'compulsory_projected_remaining_credits' => max(0.0, round($compulsoryRequired - $compulsoryProjected, 2)),
            'elective_projected_remaining_credits' => max(0.0, round($electiveRequired - $electiveProjected, 2)),
        ];
    }

    /**
     * Build the read-only subject/group roster used by trusted OMR clients.
     * Academic rows are loaded in one repository batch to avoid an API call or
     * database query per student.
     *
     * @return array{subjects: list<array<string, mixed>>, groups: array<string, list<array<string, mixed>>>, rosters: array<string, array<string, list<array<string, mixed>>>>}
     */
    public function registrationCatalog(User $viewer, ?string $term = null): array
    {
        $students = $this->directory->accessibleStudents($viewer);
        $gradesByStudent = $this->repository->gradesForMany($students);
        $subjects = [];
        $groups = [];
        $rosters = [];

        foreach ($students as $student) {
            $studentKey = "{$student->districtId}|{$student->level}|{$student->code}";
            foreach ($gradesByStudent[$studentKey] ?? [] as $grade) {
                if ($term !== null && $grade->term !== $term) {
                    continue;
                }

                $subjectCode = trim($grade->subjectCode);
                $groupCode = trim($student->groupCode);
                if ($subjectCode === '' || $groupCode === '') {
                    continue;
                }

                $subjects[$subjectCode] ??= [
                    'code' => $subjectCode,
                    'name' => trim($grade->subjectName) ?: $subjectCode,
                    '_students' => [],
                    '_levels' => [],
                ];
                $subjects[$subjectCode]['_students'][$studentKey] = true;
                if (in_array((int) $student->level, [1, 2, 3], true)) {
                    $subjects[$subjectCode]['_levels'][(int) $student->level] = true;
                }

                $groups[$subjectCode][$groupCode] ??= [
                    'id' => $groupCode,
                    'code' => $groupCode,
                    'name' => trim($student->groupName) ?: $groupCode,
                    '_students' => [],
                ];
                $groups[$subjectCode][$groupCode]['_students'][$studentKey] = true;

                $rosters[$subjectCode][$groupCode][$studentKey] = [
                    'code' => $student->code,
                    'full_name' => $student->fullName(),
                ];
            }
        }

        $subjectRows = [];
        foreach ($subjects as $subject) {
            $studentCount = count($subject['_students']);
            $subject['levels'] = array_keys($subject['_levels']);
            if (empty($subject['levels'])) {
                $cleanCode = preg_replace('/\s+/u', '', (string) $subject['code']) ?? '';
                if (preg_match('/^[a-zก-๙]{2}1\d{3,4}$/ui', $cleanCode)) {
                    $subject['levels'] = [1];
                } elseif (preg_match('/^[a-zก-๙]{2}2\d{3,4}$/ui', $cleanCode)) {
                    $subject['levels'] = [2];
                } elseif (preg_match('/^[a-zก-๙]{2}3\d{3,4}$/ui', $cleanCode)) {
                    $subject['levels'] = [3];
                }
            }
            sort($subject['levels'], SORT_NUMERIC);
            $subject['level'] = count($subject['levels']) === 1 ? $subject['levels'][0] : ($subject['levels'][0] ?? null);
            unset($subject['_students'], $subject['_levels']);
            $subject['student_count'] = $studentCount;
            $subjectRows[] = $subject;
        }
        usort($subjectRows, static fn (array $left, array $right): int => strnatcasecmp($left['code'], $right['code']));

        $groupRows = [];
        foreach ($groups as $subjectCode => $subjectGroups) {
            foreach ($subjectGroups as $group) {
                $studentCount = count($group['_students']);
                unset($group['_students']);
                $group['student_count'] = $studentCount;
                $groupRows[$subjectCode][] = $group;
            }
            usort($groupRows[$subjectCode], static fn (array $left, array $right): int => strnatcasecmp($left['code'], $right['code']));
        }

        $rosterRows = [];
        foreach ($rosters as $subjectCode => $subjectGroups) {
            foreach ($subjectGroups as $groupCode => $studentRows) {
                $rosterRows[$subjectCode][$groupCode] = array_values($studentRows);
                usort(
                    $rosterRows[$subjectCode][$groupCode],
                    static fn (array $left, array $right): int => strnatcasecmp($left['code'], $right['code']),
                );
            }
        }

        return ['subjects' => $subjectRows, 'groups' => $groupRows, 'rosters' => $rosterRows];
    }
}
