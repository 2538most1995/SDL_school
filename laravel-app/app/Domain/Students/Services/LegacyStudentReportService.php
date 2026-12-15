<?php

namespace App\Domain\Students\Services;

use App\Domain\Students\Support\AcademicTerm;
use App\Domain\Students\Support\ExamEligibilityStatistics;
use App\Domain\Students\Support\ExtendedStudentStatistics;
use App\Domain\Students\Support\LegacyStudentStatus;
use App\Domain\Students\Support\LegacyTableSet;
use App\Domain\Students\Support\RegistrationStatistics;
use App\Domain\Students\Support\RegistrationType;
use App\Domain\Students\Support\StudentRegistrationDimensions;
use App\Models\User;
use Illuminate\Database\DatabaseManager;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Historical reports backed directly by the latest successful legacy import.
 *
 * The regular student directory deliberately exposes only the current active
 * cohort. These reports must also include historical graduates and transfer
 * records, so they use SELECT-only queries against the district's import batch.
 */
final readonly class LegacyStudentReportService
{
    public function __construct(private DatabaseManager $database) {}

    public function moralStatistics(User $viewer, int $districtId, array $filters): array
    {
        $sets = config('system_data.student_enabled') ? $this->sets($districtId) : [];
        [$terms, $term, $levels] = ($filters['graduated_only'] ?? false)
            ? $this->graduateMoralCounts($viewer, $sets, $filters)
            : $this->termMoralCounts($viewer, $sets, $filters);

        return [
            'terms' => $terms,
            'selected_term' => $term,
            'rows' => array_map(fn (int $level): array => [
                'level' => $level,
                'label' => $level === 4 ? 'ปวช.' : $this->levelLabel($level),
                'counts' => $levels[$level] ?? null,
            ], [1, 2, 3, 4]),
        ];
    }

    /** Count each assessed student once per level in the selected assessment term. */
    private function termMoralCounts(User $viewer, array $sets, array $filters): array
    {
        $sources = [];
        $terms = [];
        foreach ($sets as $set) {
            if ($set->virtue === null || $this->firstExistingColumn($set->virtue, ['sumlevel']) === null) {
                continue;
            }
            [$join, $groupName] = $this->groupJoin($set, 'st');
            [$scope, $bindings] = $this->scope($viewer, $set, 'st', $join !== '');
            $student = $this->identifier($set->student);
            $virtue = $this->identifier($set->virtue);
            $conditions = ['st._perf_id10 = v._perf_std10', $scope];
            $this->appendGroupAndSearchFilters($conditions, $bindings, $filters, $join !== '', 'st', $groupName);
            $roster = "SELECT 1 FROM {$student} st {$join} WHERE ".implode(' AND ', $conditions);
            $from = "FROM {$virtue} v WHERE v._perf_std10 <> '' AND TRIM(v.sumlevel) IN ('0', '1', '2', '3')";
            $sourceTerms = [];
            foreach ($this->rows("SELECT DISTINCT v._perf_semester AS raw_term {$from} AND EXISTS ({$roster})", $bindings) as $row) {
                $term = AcademicTerm::normalize((string) $row['raw_term']);
                if ($term !== null) {
                    $terms[] = $term;
                    $sourceTerms[$term][] = (string) $row['raw_term'];
                }
            }

            $sources[$set->level] = [$set, $virtue, $from, $roster, $bindings, $sourceTerms];
        }

        $terms = $this->sortTerms($terms);
        $term = $this->selectedTerm($filters, $terms);
        $levels = [];
        foreach ($sources as $level => [$set, $virtue, $from, $roster, $bindings, $sourceTerms]) {
            $counts = array_fill(0, 4, 0);
            $variants = $sourceTerms[$term] ?? [];
            if ($variants !== []) {
                [$graduationCutoff, $cutoffBindings] = $this->moralGraduationCutoff($set, $term);
                $placeholders = implode(', ', array_fill(0, count($variants), '?'));
                foreach ($this->rows(
                    "SELECT TRIM(assessment.sumlevel) AS result, COUNT(*) AS student_count
                     FROM {$virtue} assessment
                     INNER JOIN (
                         SELECT MAX(v._id) AS assessment_id
                         {$from} AND EXISTS ({$roster}{$graduationCutoff})
                         AND v._perf_semester IN ({$placeholders})
                         GROUP BY v._perf_std10
                     ) latest ON latest.assessment_id = assessment._id
                     GROUP BY TRIM(assessment.sumlevel)",
                    [...$bindings, ...$cutoffBindings, ...$variants],
                ) as $row) {
                    $counts[(int) $row['result']] = (int) $row['student_count'];
                }
            }
            $levels[$level] = $counts;
        }

        return [$terms, $term, $levels];
    }

    /** @return array{string, list<string>} */
    private function moralGraduationCutoff(LegacyTableSet $set, string $assessmentTerm): array
    {
        $cause = $this->firstExistingColumn($set->student, ['fin_cause', 'fincause']);
        $graduationTerm = $this->firstExistingColumn($set->student, ['fin_sem', 'fin_sem2', 'finsem']);
        if ($cause === null || $graduationTerm === null) {
            return ['', []];
        }

        $student = $this->identifier($set->student);
        $graduated = 'COALESCE(TRIM(st.'.$this->identifier($cause)."), '') = ?";
        $termColumn = 'st.'.$this->identifier($graduationTerm);
        $priorTerms = [];
        foreach ($this->rows("SELECT DISTINCT {$termColumn} AS raw_term FROM {$student} st WHERE {$graduated}", ['1']) as $row) {
            $term = AcademicTerm::normalize($row['raw_term']);
            if ($term !== null && AcademicTerm::compare($term, $assessmentTerm) < 0) {
                $priorTerms[] = (string) $row['raw_term'];
            }
        }

        if ($priorTerms === []) {
            return ['', []];
        }

        $placeholders = implode(', ', array_fill(0, count($priorTerms), '?'));

        return [" AND NOT ({$graduated} AND COALESCE({$termColumn}, '') IN ({$placeholders}))", ['1', ...$priorTerms]];
    }

    /** Use the latest valid assessment at or before the student's graduation term. */
    private function graduateMoralCounts(User $viewer, array $sets, array $filters): array
    {
        $sources = [];
        $terms = [];
        foreach ($sets as $set) {
            $cause = $this->firstExistingColumn($set->student, ['fin_cause', 'fincause']);
            $graduationTerm = $this->firstExistingColumn($set->student, ['fin_sem', 'fin_sem2', 'finsem']);
            if ($cause === null || $graduationTerm === null) {
                continue;
            }
            [$join, $groupName] = $this->groupJoin($set, 'st');
            [$scope, $bindings] = $this->scope($viewer, $set, 'st', $join !== '');
            $conditions = [$scope, 'TRIM(st.'.$this->identifier($cause).') = ?', "st._perf_id10 <> ''"];
            $bindings[] = '1';
            $this->appendGroupAndSearchFilters($conditions, $bindings, $filters, $join !== '', 'st', $groupName);
            $termColumn = 'st.'.$this->identifier($graduationTerm);
            $from = 'FROM '.$this->identifier($set->student)." st {$join} WHERE ".implode(' AND ', $conditions);
            $sourceTerms = [];
            foreach ($this->rows("SELECT DISTINCT {$termColumn} AS raw_term {$from}", $bindings) as $row) {
                $term = AcademicTerm::normalize($row['raw_term']);
                if ($term !== null) {
                    $terms[] = $term;
                    $sourceTerms[$term][] = $row['raw_term'];
                }
            }
            if ($set->virtue !== null && $this->firstExistingColumn($set->virtue, ['sumlevel']) !== null) {
                $sources[$set->level] = [$this->identifier($set->virtue), $from, $bindings, $termColumn, $sourceTerms];
            }
        }

        $terms = $this->sortTerms($terms);
        $term = $this->selectedTerm($filters, $terms);
        $levels = [];
        foreach ($sources as $level => [$virtue, $from, $bindings, $termColumn, $sourceTerms]) {
            $counts = array_fill(0, 4, 0);
            $variants = $sourceTerms[$term] ?? [];
            $assessments = [];
            if ($variants !== []) {
                $placeholders = implode(', ', array_fill(0, count($variants), '?'));
                foreach ($this->rows(
                    "SELECT graduates.student_code, v._perf_semester AS raw_term, TRIM(v.sumlevel) AS result
                     FROM (SELECT DISTINCT st._perf_id10 AS student_code
                           {$from} AND {$termColumn} IN ({$placeholders})) graduates
                     INNER JOIN {$virtue} v ON v._perf_std10 = graduates.student_code
                     WHERE TRIM(v.sumlevel) IN ('0', '1', '2', '3')
                     ORDER BY v._id DESC",
                    [...$bindings, ...$variants],
                ) as $row) {
                    $assessmentTerm = AcademicTerm::normalize($row['raw_term']);
                    if ($assessmentTerm === null || AcademicTerm::compare($assessmentTerm, $term) > 0) {
                        continue;
                    }
                    $code = $row['student_code'];
                    $previousTerm = $assessments[$code]['term'] ?? null;
                    if ($previousTerm === null || AcademicTerm::compare($assessmentTerm, $previousTerm) > 0) {
                        $assessments[$code] = ['term' => $assessmentTerm, 'result' => (int) $row['result']];
                    }
                }
            }
            foreach ($assessments as $assessment) {
                $counts[$assessment['result']]++;
            }
            $levels[$level] = $counts;
        }

        return [$terms, $term, $levels];
    }

    public function withRegistrationDimensions(User $viewer, int $districtId, array $data, array $filters): array
    {
        $term = AcademicTerm::normalize($data['selected_term'] ?? null);
        $byStudent = [];
        if ($term !== null && ($data['rows'] ?? $data['items'] ?? []) !== []) {
            $filters['view'] = 'student';
            foreach ($this->registeredSubjectRows($viewer, $this->filteredSets($this->sets($districtId), $filters), $filters, $term, true) as $row) {
                $key = $districtId.'-'.$row['level'].'-'.$row['student_code'];
                $byStudent[$key][] = StudentRegistrationDimensions::entry($row['subject_code'], $row['subject_name'], $row['learning_method'] ?? null);
            }
        }

        return StudentRegistrationDimensions::attach($data, $byStudent, $districtId);
    }

    /** Additional statistics use selected-term registration membership, including historical codes. */
    public function extendedStatistics(User $viewer, int $districtId, string $kind, array $filters): array
    {
        $sets = $this->filteredSets($this->sets($districtId), $filters);
        $terms = $this->registeredSubjectTerms($viewer, $sets, $filters);
        $term = $this->selectedTerm($filters, $terms);
        $ranges = $kind === 'age-statistics' ? ExtendedStudentStatistics::ageRanges((string) ($filters['age_ranges'] ?? '0-15,16-24,25-39,40-59,60-120')) : [];
        $result = [];
        foreach ($sets as $set) {
            if ($term === null) {
                continue;
            }
            [$join, $groupName] = $this->groupJoin($set, 'st');
            [$scope, $bindings] = $this->scope($viewer, $set, 'st', $join !== '');
            $conditions = [$scope];
            $this->appendGroupAndSearchFilters($conditions, $bindings, $filters, $join !== '', 'st', $groupName);
            $studentTable = $this->identifier($set->student);
            $gradeTable = $this->identifier($set->grade);
            $variants = AcademicTerm::variants($term);
            $placeholders = implode(',', array_fill(0, count($variants), '?'));
            $conditions[] = "EXISTS (SELECT 1 FROM {$gradeTable} selected_grade WHERE selected_grade._perf_std10 = st._perf_id10 AND TRIM(selected_grade._perf_semestry) IN ({$placeholders}))";
            array_push($bindings, ...$variants);
            $fields = [];
            foreach (['gender' => ['gender', 'sex'], 'age' => ['age'], 'nt_sem' => ['nt_sem'], 'nt_nosem' => ['nt_nosem'], 'nt_sara1' => ['nt_sara1'], 'nt_sara2' => ['nt_sara2'], 'nnet_flag' => ['nnet', 'n_net', 'eexam', 'e_exam', 'nnet_status', 'nnet_stat', 'exam_status']] as $alias => $candidates) {
                $column = $this->firstExistingColumn($set->student, $candidates);
                $fields[] = ($column === null ? "''" : 'st.'.$this->identifier($column)).' AS '.$alias;
            }
            $targetGroup = $this->targetGroupSelect($set, 'st');
            $students = $this->rows("SELECT st._perf_id10 AS code, st.prename, st.name AS first_name, st.surname AS last_name, st.grp_code AS group_code, {$groupName} AS group_name {$targetGroup}, ".implode(', ', $fields)." FROM {$studentTable} st {$join} WHERE ".implode(' AND ', $conditions), $bindings);
            $grades = [];
            $activities = [];
            if ($kind === 'credit-pending' && $students !== [] && $set->activity === null) {
                throw ValidationException::withMessages(['report' => ['ไม่พบตาราง กพช. ในชุดนำเข้า จึงยังระบุเงื่อนไขที่ขาดไม่ได้ กรุณานำเข้าชุด ITW ที่มี ACTIVITY.DBF ครบ']]);
            }
            if (! in_array($kind, ['gender-statistics', 'age-statistics'], true)) {
                $codes = array_values(array_unique(array_filter(array_column($students, 'code'))));
                foreach (array_chunk($codes, 500) as $chunk) {
                    $codePlaceholders = implode(',', array_fill(0, count($chunk), '?'));
                    $subjectTable = $this->identifier($set->subject);
                    foreach ($this->rows("SELECT g._perf_std10 AS code, g._perf_semestry AS term, g.grade, g.typ_code, g._perf_sub AS subject_code, sub.sub_name AS subject_name, sub.sub_type AS subject_type, sub.sub_credit AS credits FROM {$gradeTable} g LEFT JOIN {$subjectTable} sub ON sub._perf_sub = g._perf_sub WHERE g._perf_std10 IN ({$codePlaceholders}) ORDER BY g._id ASC", $chunk) as $row) {
                        $grades[$row['code']][] = $row;
                    }
                    if ($kind === 'credit-pending' && $set->activity !== null) {
                        $activityTable = $this->identifier($set->activity);
                        foreach ($this->rows("SELECT _perf_std10 AS code, _perf_semestry AS term, hour AS hours FROM {$activityTable} WHERE _perf_std10 IN ({$codePlaceholders})", $chunk) as $row) {
                            $activities[$row['code']][] = $row;
                        }
                    }
                }
            }
            foreach ($students as $student) {
                $code = trim((string) $student['code']);
                if ($code === '') {
                    continue;
                }
                $record = [
                    ...$student,
                    'id' => "{$districtId}-{$set->level}-{$code}",
                    'entity_key' => "{$districtId}-{$set->level}-{$code}",
                    'student_id' => $code,
                    'primary' => $this->fullName($student),
                    'secondary' => $code,
                    'level_id' => $set->level,
                    'level' => $this->levelLabel($set->level),
                    'group' => $this->levelLabel($set->level).' · '.$this->groupLabel($student),
                    'group_label' => $this->groupLabel($student),
                    'metric' => '',
                ];
                $classified = ExtendedStudentStatistics::classify($kind, $record, $grades[$code] ?? [], $activities[$code] ?? [], $term, $ranges);
                if ($classified !== null) {
                    // Explicit report projection: no raw exam/source fields or identifiers.
                    $result[$record['id']] = array_intersect_key($classified, array_flip(['id', 'entity_key', 'student_id', 'primary', 'secondary', 'level', 'group', 'group_code', 'group_label', 'gender', 'target_group_code', 'age_band', 'nnet', 'completion_status', 'metric', 'kpch_hours', 'credits_earned']));
                }
            }
        }

        return [...$this->payload(array_values($result), $terms, $term, static fn (): bool => true), 'age_ranges' => $ranges];
    }

    /** @param array<string, mixed> $filters */
    public function newStudents(User $viewer, int $districtId, array $filters): array
    {
        $sets = $this->sets($districtId);
        $terms = $this->newStudentTerms($sets);
        $latestTerm = AcademicTerm::latest($terms) ?? '1/'.((int) date('Y') + 543);
        $historyTerms = AcademicTerm::termsInRange($latestTerm, 9);
        $allTerms = $this->sortTerms(array_unique([...$terms, ...$historyTerms]));
        $selectedTerm = $this->selectedTerm($filters, $allTerms);
        $rows = [];

        foreach ($this->filteredSets($sets, $filters) as $set) {
            [$join, $groupName] = $this->groupJoin($set, 's');
            [$scopeSql, $scopeBindings] = $this->scope($viewer, $set, 's', $join !== '');
            $conditions = [$scopeSql];
            $bindings = $scopeBindings;

            if ($selectedTerm !== null) {
                [$semester, $year] = array_map('intval', explode('/', $selectedTerm));
                $conditions[] = 's._perf_id10 LIKE ?';
                $bindings[] = str_pad((string) ($year % 100), 2, '0', STR_PAD_LEFT).$semester.'%';
            }
            $this->appendGroupAndSearchFilters($conditions, $bindings, $filters, $join !== '', 's', $groupName);

            $student = $this->identifier($set->student);
            $genderCol = $this->firstExistingColumn($set->student, ['gender', 'sex']);
            $targetGroup = $this->targetGroupSelect($set, 's');
            $genderSql = $genderCol !== null ? ", s.{$this->identifier($genderCol)} AS gender" : ", '' AS gender";
            foreach ($this->rows(
                "SELECT s._perf_id10 AS student_code, s.prename, s.name AS first_name,
                        s.surname AS last_name, s.grp_code AS group_code, {$groupName} AS group_name,
                        s.dep_sem AS raw_term, s.fin_cause, s.trn_date2 AS transfer_date {$genderSql} {$targetGroup}
                 FROM {$student} s {$join}
                 WHERE ".implode(' AND ', array_filter($conditions)).'
                 ORDER BY s.name ASC, s.surname ASC, s._perf_id10 ASC',
                $bindings,
            ) as $row) {
                $code = trim((string) ($row['student_code'] ?? ''));
                $term = $this->enrollmentTerm($code, (string) ($row['raw_term'] ?? ''));
                if ($code === '' || $term === null || ($selectedTerm !== null && $term !== $selectedTerm)) {
                    continue;
                }
                [$status] = LegacyStudentStatus::resolve((string) ($row['fin_cause'] ?? ''), (string) ($row['transfer_date'] ?? ''));
                $genderLabel = $this->resolveGender((string) ($row['gender'] ?? ''), (string) ($row['prename'] ?? ''));
                $rows[] = [
                    'id' => "{$set->districtId}-{$set->level}-{$code}",
                    'entity_key' => "{$set->districtId}-{$set->level}-{$code}",
                    'student_id' => $code,
                    'primary' => $this->fullName($row),
                    'name' => $this->fullName($row),
                    'secondary' => $code,
                    'group' => $this->levelLabel($set->level).' · '.$this->groupLabel($row),
                    'level' => $this->levelLabel($set->level),
                    'group_code' => trim((string) ($row['group_code'] ?? '')),
                    'group_label' => $this->groupLabel($row),
                    'gender' => $genderLabel,
                    'target_group_code' => $row['target_group_code'] ?? null,
                    'metric' => 'ภาคเรียน '.$term,
                    '_active' => $status === 'studying',
                ];
            }
        }

        return $this->payload($rows, $allTerms, $selectedTerm, static fn (array $row): bool => (bool) ($row['_active'] ?? false));
    }

    /** @param array<string, mixed> $filters */
    public function graduates(User $viewer, int $districtId, array $filters): array
    {
        $sets = $this->sets($districtId);
        $terms = $this->distinctTerms($sets, 'student', ['fin_sem', 'fin_sem2', 'finsem'], "TRIM(COALESCE(fin_cause, '')) = '1'");
        $latestTerm = AcademicTerm::latest($terms) ?? '1/'.((int) date('Y') + 543);
        $historyTerms = AcademicTerm::termsInRange($latestTerm, 9);
        $allTerms = $this->sortTerms(array_unique([...$terms, ...$historyTerms]));
        $selectedTerm = $this->selectedTerm($filters, $allTerms);
        $rows = [];

        foreach ($this->filteredSets($sets, $filters) as $set) {
            $finSemCol = $this->firstExistingColumn($set->student, ['fin_sem', 'fin_sem2', 'finsem']);
            if ($finSemCol === null) {
                continue;
            }
            $finCauseCol = $this->firstExistingColumn($set->student, ['fin_cause', 'fincause']);
            $finDateCol = $this->firstExistingColumn($set->student, ['fin_date', 'fin_date2', 'findate']);
            $finDateSql = $finDateCol !== null ? ", s.{$this->identifier($finDateCol)} AS graduation_date" : ", '' AS graduation_date";

            [$join, $groupName] = $this->groupJoin($set, 's');
            [$scopeSql, $scopeBindings] = $this->scope($viewer, $set, 's', $join !== '');
            $causeCondition = $finCauseCol !== null ? "TRIM(COALESCE(s.{$this->identifier($finCauseCol)}, '')) = '1'" : '1=1';
            $conditions = [$scopeSql, $causeCondition];
            $bindings = $scopeBindings;
            if ($selectedTerm !== null) {
                $variants = AcademicTerm::variants($selectedTerm);
                $conditions[] = "TRIM(s.{$this->identifier($finSemCol)}) IN (".implode(',', array_fill(0, count($variants), '?')).')';
                array_push($bindings, ...$variants);
            }
            $this->appendGroupAndSearchFilters($conditions, $bindings, $filters, $join !== '', 's', $groupName);

            $student = $this->identifier($set->student);
            $genderCol = $this->firstExistingColumn($set->student, ['gender', 'sex']);
            $gpaCol = $this->firstExistingColumn($set->student, ['gpasem', 'gpa']);
            $targetGroup = $this->targetGroupSelect($set, 's');
            $genderSql = $genderCol !== null ? ", s.{$this->identifier($genderCol)} AS gender" : ", '' AS gender";
            $gpaSql = $gpaCol !== null ? ", s.{$this->identifier($gpaCol)} AS fallback_gpa" : ", '' AS fallback_gpa";
            $studentRows = $this->rows(
                "SELECT s._perf_id10 AS student_code, s.prename, s.name AS first_name,
                        s.surname AS last_name, s.grp_code AS group_code, {$groupName} AS group_name,
                        s.{$this->identifier($finSemCol)} AS raw_term {$finDateSql} {$genderSql} {$gpaSql} {$targetGroup}
                 FROM {$student} s {$join}
                 WHERE ".implode(' AND ', array_filter($conditions)).'
                 ORDER BY s._perf_id10 ASC, s.name ASC, s.surname ASC',
                $bindings,
            );
            $studentCodes = array_values(array_unique(array_filter(array_map(
                static fn (array $row): string => trim((string) ($row['student_code'] ?? '')),
                $studentRows,
            ))));
            $gpaxByCode = $this->graduateGpaxMap($set, $studentCodes);

            foreach ($studentRows as $row) {
                $code = trim((string) ($row['student_code'] ?? ''));
                $term = AcademicTerm::normalize((string) ($row['raw_term'] ?? ''));
                if ($code === '' || $term === null) {
                    continue;
                }
                $gpax = $gpaxByCode[$code] ?? null;
                if ($gpax === null) {
                    $fallbackRaw = trim((string) ($row['fallback_gpa'] ?? ''));
                    if ($fallbackRaw !== '' && is_numeric($fallbackRaw) && (float) $fallbackRaw > 0) {
                        $gpax = round((float) $fallbackRaw, 2);
                    }
                }
                $genderLabel = $this->resolveGender((string) ($row['gender'] ?? ''), (string) ($row['prename'] ?? ''));
                $rows[] = [
                    'id' => "{$set->districtId}-{$set->level}-{$code}-{$term}",
                    'entity_key' => "{$set->districtId}-{$set->level}-{$code}",
                    'student_id' => $code,
                    'primary' => $this->fullName($row),
                    'name' => $this->fullName($row),
                    'secondary' => $code,
                    'group' => $this->levelLabel($set->level).' · '.$this->groupLabel($row),
                    'level' => $this->levelLabel($set->level),
                    'group_code' => trim((string) ($row['group_code'] ?? '')),
                    'group_label' => $this->groupLabel($row),
                    'gender' => $genderLabel,
                    'target_group_code' => $row['target_group_code'] ?? null,
                    'gpax' => $gpax,
                    'metric' => 'ภาคเรียน '.$term,
                ];
            }
        }

        return $this->payload($rows, $allTerms, $selectedTerm, static fn (): bool => true);
    }

    /**
     * Compute cumulative passing GPAX per graduated student using the same
     * deduplication and passing-grade rules as the individual transcript view.
     *
     * @param  list<string>  $studentCodes
     * @return array<string, float>
     */
    private function graduateGpaxMap(LegacyTableSet $set, array $studentCodes): array
    {
        if ($studentCodes === []) {
            return [];
        }

        $gradeTable = $this->identifier($set->grade);
        $subjectTable = $this->identifier($set->subject);
        $subCreditCol = $this->firstExistingColumn($set->subject, ['sub_credit', 'subcredit', 'credit']);
        $subNameCol = $this->firstExistingColumn($set->subject, ['sub_name', 'subname', 'name']);
        $subCreditSql = $subCreditCol !== null ? "sub.{$this->identifier($subCreditCol)} AS subject_credit" : '0 AS subject_credit';
        $subNameSql = $subNameCol !== null ? "sub.{$this->identifier($subNameCol)} AS subject_name" : "'' AS subject_name";

        $groupedByStudent = [];
        foreach (array_chunk($studentCodes, 500) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '?'));
            $gradeRows = $this->rows(
                "SELECT g._perf_std10 AS student_code,
                        g._perf_sub AS subject_code,
                        g._perf_semestry AS raw_term,
                        g.grade AS grade_value,
                        {$subCreditSql},
                        {$subNameSql}
                 FROM {$gradeTable} g
                 LEFT JOIN {$subjectTable} sub ON sub._perf_sub = g._perf_sub
                 WHERE g._perf_std10 IN ({$placeholders})",
                $chunk,
            );

            foreach ($gradeRows as $row) {
                $code = trim((string) ($row['student_code'] ?? ''));
                $subjectCode = trim((string) ($row['subject_code'] ?? ''));
                if ($code === '' || $subjectCode === '') {
                    continue;
                }
                $haystack = mb_strtoupper($subjectCode.' '.trim((string) ($row['subject_name'] ?? '')));
                if (str_contains($haystack, 'N-NET') || str_contains($haystack, 'E-EXAM')) {
                    continue;
                }
                $term = AcademicTerm::normalize((string) ($row['raw_term'] ?? ''))
                    ?? trim((string) ($row['raw_term'] ?? ''));
                $groupedByStudent[$code]["{$term}|{$subjectCode}"][] = $row;
            }
        }

        $map = [];
        foreach ($groupedByStudent as $code => $subjectGroups) {
            $weightedPoints = 0.0;
            $gradedCredits = 0.0;
            foreach ($subjectGroups as $attempts) {
                $hasZero = false;
                $oneRow = null;
                $chosen = $attempts[0];
                $chosenNumeric = is_numeric(trim((string) ($chosen['grade_value'] ?? '')))
                    ? (float) $chosen['grade_value']
                    : null;

                foreach ($attempts as $attempt) {
                    $raw = trim((string) ($attempt['grade_value'] ?? ''));
                    $numeric = is_numeric($raw) ? (float) $raw : null;
                    $hasZero = $hasZero || $numeric === 0.0;
                    if ($numeric === 1.0) {
                        $oneRow = $attempt;
                    }
                    if ($numeric !== null && ($chosenNumeric === null || $numeric > $chosenNumeric)) {
                        $chosen = $attempt;
                        $chosenNumeric = $numeric;
                    }
                }

                $winner = $hasZero && $oneRow !== null ? $oneRow : $chosen;
                $rawGrade = trim((string) ($winner['grade_value'] ?? ''));
                $credits = max(0.0, (float) str_replace(',', '.', trim((string) ($winner['subject_credit'] ?? '0'))));
                if ($rawGrade !== '' && is_numeric($rawGrade) && (float) $rawGrade >= 1.0 && $credits > 0) {
                    $weightedPoints += (float) $rawGrade * $credits;
                    $gradedCredits += $credits;
                }
            }

            if ($gradedCredits > 0) {
                $map[$code] = round($weightedPoints / $gradedCredits, 2);
            }
        }

        return $map;
    }

    /**
     * Read historical graduates without loading the full district roster.
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginateGraduates(User $viewer, int $districtId, array $filters): array
    {
        $sets = $this->sets($districtId);
        $terms = [];
        foreach ($sets as $set) {
            $termColumn = $this->firstExistingColumn($set->student, ['fin_sem', 'fin_sem2', 'finsem']);
            $causeColumn = $this->firstExistingColumn($set->student, ['fin_cause', 'fincause']);
            if ($termColumn === null || $causeColumn === null) {
                continue;
            }
            foreach ($this->rows(
                'SELECT DISTINCT '.$this->identifier($termColumn).' AS raw_term FROM '.$this->identifier($set->student).
                ' WHERE TRIM('.$this->identifier($causeColumn).') = ?',
                ['1'],
            ) as $row) {
                $term = AcademicTerm::normalize((string) ($row['raw_term'] ?? ''));
                if ($term !== null) {
                    $terms[] = $term;
                }
            }
        }
        $terms = $this->sortTerms($terms);
        $selectedTerm = $this->selectedTerm($filters, $terms);
        $page = (int) ($filters['page'] ?? 1);
        $perPage = (int) ($filters['per_page'] ?? 25);
        $queries = [];
        $bindings = [];

        foreach ($this->filteredSets($sets, $filters) as $set) {
            $termColumn = $this->firstExistingColumn($set->student, ['fin_sem', 'fin_sem2', 'finsem']);
            $causeColumn = $this->firstExistingColumn($set->student, ['fin_cause', 'fincause']);
            if ($selectedTerm === null || $termColumn === null || $causeColumn === null) {
                continue;
            }
            [$join, $groupName] = $this->groupJoin($set, 's');
            [$scopeSql, $scopeBindings] = $this->scope($viewer, $set, 's', $join !== '');
            $variants = AcademicTerm::variants($selectedTerm);
            $conditions = [
                $scopeSql,
                'TRIM(s.'.$this->identifier($causeColumn).') = ?',
                'TRIM(s.'.$this->identifier($termColumn).') IN ('.implode(',', array_fill(0, count($variants), '?')).')',
                "TRIM(COALESCE(s._perf_id10, '')) <> ''",
            ];
            $queryBindings = [...$scopeBindings, '1', ...$variants];
            $this->appendGroupAndSearchFilters($conditions, $queryBindings, $filters, $join !== '', 's', $groupName);
            $documentColumns = [];
            foreach (['trnseries', 'trnrun', 'trngrp', 'certnum', 'trscp_date', 'fin_date'] as $column) {
                $existing = $this->firstExistingColumn($set->student, [$column]);
                $documentColumns[] = ($existing === null ? 'NULL' : 's.'.$this->identifier($existing)).' AS '.$this->identifier($column);
            }
            $documents = implode(', ', $documentColumns);
            $queries[] = "SELECT s._perf_id10 AS student_code, s.prename, s.name AS first_name,
                                s.surname AS last_name, s.grp_code AS group_code, {$groupName} AS group_name,
                                {$set->level} AS level_id, {$documents}
                         FROM ".$this->identifier($set->student)." s {$join}
                         WHERE ".implode(' AND ', $conditions);
            array_push($bindings, ...$queryBindings);
        }

        $total = 0;
        $items = [];
        if ($queries !== []) {
            $union = implode(' UNION ALL ', $queries);
            $total = (int) ($this->rows("SELECT COUNT(*) AS total FROM ({$union}) graduates", $bindings)[0]['total'] ?? 0);
            if ($page <= max(1, (int) ceil($total / $perPage))) {
                $items = $this->rows(
                    "SELECT student_code, prename, first_name, last_name, group_code, group_name, level_id,
                            trnseries, trnrun, trngrp, certnum, trscp_date, fin_date
                     FROM ({$union}) graduates
                     ORDER BY first_name, last_name, student_code, level_id LIMIT ? OFFSET ?",
                    [...$bindings, $perPage, ($page - 1) * $perPage],
                );
            }
        }

        return [
            'items' => array_map(fn (array $row): array => [
                'code' => trim((string) $row['student_code']),
                'name' => ['full_name' => $this->fullName($row)],
                'level' => ['id' => (int) $row['level_id'], 'label' => $this->levelLabel((int) $row['level_id'])],
                'group' => ['code' => trim((string) $row['group_code']), 'name' => $this->groupLabel($row)],
                'graduation_term' => $selectedTerm,
                'transcript_series' => $this->nullableDocumentValue($row['trnseries']),
                'transcript_number' => $this->nullableDocumentValue($row['trnrun']),
                'transcript_group' => $this->nullableDocumentValue($row['trngrp']),
                'certificate_number' => $this->nullableDocumentValue($row['certnum']),
                'transcript_date' => $this->documentDate($row['trscp_date']),
                'graduation_date' => $this->documentDate($row['fin_date']),
            ], $items),
            'terms' => $terms,
            'selected_term' => $selectedTerm,
            'pagination' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => max(1, (int) ceil($total / $perPage)),
                'from' => $items === [] ? null : (($page - 1) * $perPage) + 1,
                'to' => $items === [] ? null : min($page * $perPage, $total),
            ],
        ];
    }

    private function nullableDocumentValue(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function documentDate(mixed $value): ?string
    {
        $value = $this->nullableDocumentValue($value);
        if ($value === null || ! preg_match('/^(\d{4})-?(\d{2})-?(\d{2})$/', $value, $parts)
            || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return null;
        }

        return "{$parts[1]}-{$parts[2]}-{$parts[3]}";
    }

    /** @param array<string, mixed> $filters */
    public function expectedGraduates(User $viewer, int $districtId, array $filters): array
    {
        $sets = $this->sets($districtId);
        $terms = $this->registeredSubjectTerms($viewer, $sets, $filters);
        $latestTerm = AcademicTerm::latest($terms) ?? '1/'.((int) date('Y') + 543);
        $historyTerms = AcademicTerm::termsInRange($latestTerm, 9);
        $allTerms = $this->sortTerms(array_unique([...$terms, ...$historyTerms]));
        $selectedTerm = $this->selectedTerm($filters, $allTerms);
        $rows = $this->expectedGraduateRows($viewer, $sets, $filters, $selectedTerm, $allTerms);

        return $this->payload($rows, $allTerms, $selectedTerm, static fn (): bool => true);
    }

    /**
     * @param  list<LegacyTableSet>  $sets
     * @param  array<string, mixed>  $filters
     * @param  list<string>  $terms
     * @return list<array<string, mixed>>
     */
    private function expectedGraduateRows(User $viewer, array $sets, array $filters, ?string $selectedTerm, array $terms): array
    {
        $selectedTermVariants = $selectedTerm !== null ? AcademicTerm::variants($selectedTerm) : [];
        $rows = [];
        $isLatestTerm = $selectedTerm === null || ($terms !== [] && $selectedTerm === $terms[0]);

        foreach ($this->filteredSets($sets, $filters) as $set) {
            [$join, $groupName] = $this->groupJoin($set, 's');
            [$scopeSql, $scopeBindings] = $this->scope($viewer, $set, 's', $join !== '');
            $conditions = [$scopeSql];
            if ($isLatestTerm) {
                $conditions[] = "TRIM(COALESCE(s.fin_cause, '')) <> '1'";
            }
            $bindings = $scopeBindings;
            $this->appendGroupAndSearchFilters($conditions, $bindings, $filters, $join !== '', 's', $groupName);

            $student = $this->identifier($set->student);
            $grade = $this->identifier($set->grade);
            $subject = $this->identifier($set->subject);

            [$reqTotal, $reqComp, $reqElec] = match ($set->level) {
                1 => [48.0, 36.0, 12.0],
                2 => [56.0, 40.0, 16.0],
                3 => [76.0, 44.0, 32.0],
                default => [0.0, 0.0, 0.0],
            };

            $finSemCol = $this->firstExistingColumn($set->student, ['fin_sem']);
            $finSem2Col = $this->firstExistingColumn($set->student, ['fin_sem2']);
            $finCauseCol = $this->firstExistingColumn($set->student, ['fin_cause']);
            $expFlagCol = $this->firstExistingColumn($set->student, ['expflag', 'exp_flag']);
            $expSemCol = $this->firstExistingColumn($set->student, ['expsem', 'exp_sem']);
            $ntSara1Col = $this->firstExistingColumn($set->student, ['nt_sara1']);
            $ntSara2Col = $this->firstExistingColumn($set->student, ['nt_sara2']);
            $ntSemCol = $this->firstExistingColumn($set->student, ['nt_sem']);
            $ntNosemCol = $this->firstExistingColumn($set->student, ['nt_nosem']);
            $genderCol = $this->firstExistingColumn($set->student, ['gender', 'sex']);
            // Exhaustive list of column name variants used across different itw51 export versions.
            $nnetCol = $this->firstExistingColumn($set->student, [
                'nnet', 'n_net', 'eexam', 'e_exam',
                'nnet_stat', 'nnet_status', 'nnet_pass', 'nnet_result',
                'exm_status', 'exam_stat', 'exam_status', 'exam_pass',
                'eexam_status', 'e_exam_stat', 'e_exam_status',
                'nt_result', 'nt_res',
            ]);

            $finSemSql = $finSemCol !== null ? ", s.{$this->identifier($finSemCol)} AS fin_sem_val" : ", '' AS fin_sem_val";
            $finSem2Sql = $finSem2Col !== null ? ", s.{$this->identifier($finSem2Col)} AS fin_sem2_val" : ", '' AS fin_sem2_val";
            $finCauseSql = $finCauseCol !== null ? ", s.{$this->identifier($finCauseCol)} AS fin_cause_val" : ", '' AS fin_cause_val";
            $expFlagSql = $expFlagCol !== null ? ", s.{$this->identifier($expFlagCol)} AS expflag_val" : ", '' AS expflag_val";
            $expSemSql = $expSemCol !== null ? ", s.{$this->identifier($expSemCol)} AS expsem_val" : ", '' AS expsem_val";
            $ntSql1 = $ntSara1Col !== null ? ", s.{$this->identifier($ntSara1Col)} AS nt_sara1_val" : ", '' AS nt_sara1_val";
            $ntSql2 = $ntSara2Col !== null ? ", s.{$this->identifier($ntSara2Col)} AS nt_sara2_val" : ", '' AS nt_sara2_val";
            $ntSemSql = $ntSemCol !== null ? ", s.{$this->identifier($ntSemCol)} AS nt_sem_val" : ", '' AS nt_sem_val";
            $ntNosemSql = $ntNosemCol !== null ? ", s.{$this->identifier($ntNosemCol)} AS nt_nosem_val" : ", '' AS nt_nosem_val";
            $targetGroup = $this->targetGroupSelect($set, 's');
            $genderSql = $genderCol !== null ? ", s.{$this->identifier($genderCol)} AS gender" : ", '' AS gender";
            $nnetSql = $nnetCol !== null ? ", s.{$this->identifier($nnetCol)} AS nnet_val" : ", '' AS nnet_val";

            $studentsSql = "SELECT s._perf_id10 AS student_code, s.prename, s.name AS first_name,
                                   s.surname AS last_name, s.grp_code AS group_code, {$groupName} AS group_name
                                   {$finCauseSql} {$finSemSql} {$finSem2Sql} {$expFlagSql} {$expSemSql} {$ntSql1} {$ntSql2} {$ntSemSql} {$ntNosemSql} {$genderSql} {$targetGroup} {$nnetSql}
                            FROM {$student} s {$join}
                            WHERE ".implode(' AND ', array_filter($conditions)).'
                            ORDER BY s._perf_id10 ASC, s.name ASC, s.surname ASC';

            $studentList = $this->rows($studentsSql, $bindings);
            if ($studentList === []) {
                continue;
            }

            $studentCodes = array_values(array_unique(array_filter(array_map(
                static fn (array $row): string => trim((string) ($row['student_code'] ?? '')),
                $studentList,
            ))));

            if ($studentCodes === []) {
                continue;
            }

            $studentMetrics = [];
            $registeredInSelectedTerm = [];

            foreach (array_chunk($studentCodes, 500) as $studentCodeChunk) {
                $placeholders = implode(',', array_fill(0, count($studentCodeChunk), '?'));
                $academicSql = "SELECT g._perf_std10 AS student_code,
                                       g._perf_sub AS perf_sub,
                                       g.grade,
                                       g.typ_code,
                                       g._perf_semestry AS term,
                                       sub.sub_type,
                                       sub.sub_credit,
                                       sub.sub_code,
                                       sub.sub_name
                                FROM {$grade} g
                                LEFT JOIN {$subject} sub ON sub._perf_sub = g._perf_sub
                                WHERE g._perf_std10 IN ({$placeholders})";

                foreach ($this->rows($academicSql, $studentCodeChunk) as $rowIdx => $aRow) {
                    $code = trim((string) ($aRow['student_code'] ?? ''));
                    if ($code === '') {
                        continue;
                    }
                    $studentMetrics[$code] ??= [
                        'compulsory_earned' => 0.0,
                        'elective_earned' => 0.0,
                        'compulsory_registered' => 0.0,
                        'elective_registered' => 0.0,
                        'exam_taken' => false,
                        'earned_subjects' => [],
                        'pending_candidates' => [],
                    ];

                    $gradeVal = trim((string) ($aRow['grade'] ?? ''));
                    $subType = trim((string) ($aRow['sub_type'] ?? ''));
                    $typCode = trim((string) ($aRow['typ_code'] ?? ''));
                    $subCode = strtoupper(trim((string) ($aRow['sub_code'] ?? $aRow['perf_sub'] ?? '')));
                    $subName = strtoupper(trim((string) ($aRow['sub_name'] ?? '')));
                    $credit = max(0.0, (float) ($aRow['sub_credit'] ?? 0));
                    $rawTerm = (string) ($aRow['term'] ?? '');
                    $term = AcademicTerm::normalize($rawTerm);

                    $isTermMatch = $selectedTerm === null || ($term !== null && in_array($term, $selectedTermVariants, true)) || in_array(trim($rawTerm), $selectedTermVariants, true);

                    if ($isTermMatch) {
                        $registeredInSelectedTerm[$code] = true;
                    }

                    $isPass = false;
                    if ($typCode === '1') {
                        $isPass = true;
                    } elseif ($gradeVal !== '' && is_numeric($gradeVal)) {
                        $isPass = (float) $gradeVal >= 1.0;
                    } elseif (in_array($gradeVal, ['ผ', 'ผ่าน'], true)) {
                        $isPass = true;
                    }

                    $isCompulsory = in_array($subType, ['1', 'บังคับ', 'compulsory'], true);
                    if (! $isCompulsory && $subType === '') {
                        $isCompulsory = str_contains($subCode, 'ทร') || str_contains($subCode, 'ทช') || str_contains($subName, 'บังคับ');
                    }

                    $isExamSubject = str_contains($subCode, 'N-NET') || str_contains($subCode, 'E-EXAM') || str_contains($subName, 'N-NET') || str_contains($subName, 'E-EXAM');
                    $isTermAtOrBefore = $selectedTerm === null || $term === null || AcademicTerm::compare($term, $selectedTerm) <= 0;
                    $isPendingGrade = $typCode !== '1' && ($gradeVal === '' || $gradeVal === '-');

                    if (! $isExamSubject && $isTermAtOrBefore) {
                        $subjectKey = $subCode !== '' ? $subCode : '#'.$rowIdx;
                        $subjectKind = $isCompulsory ? 'compulsory' : 'elective';
                        if ($isPass) {
                            $studentMetrics[$code]['earned_subjects'][$subjectKey] ??= ['type' => $subjectKind, 'credits' => $credit];
                        } elseif ($isPendingGrade) {
                            $studentMetrics[$code]['pending_candidates'][] = ['key' => $subjectKey, 'type' => $subjectKind, 'credits' => $credit];
                        }
                    }

                    if ($isTermMatch) {
                        if ($isCompulsory) {
                            $studentMetrics[$code]['compulsory_registered'] += $credit;
                        } else {
                            $studentMetrics[$code]['elective_registered'] += $credit;
                        }
                    } else {
                        $isTermBefore = $selectedTerm === null || $term === null || AcademicTerm::compare($term, $selectedTerm) < 0;
                        if ($isTermBefore && $isPass) {
                            if ($isCompulsory) {
                                $studentMetrics[$code]['compulsory_earned'] += $credit;
                            } else {
                                $studentMetrics[$code]['elective_earned'] += $credit;
                            }
                        }
                    }

                    if ($isExamSubject && is_numeric($gradeVal) && (float) $gradeVal > 0) {
                        $studentMetrics[$code]['exam_taken'] = true;
                    }
                }
            }

            foreach ($studentList as $sRow) {
                $code = trim((string) ($sRow['student_code'] ?? ''));
                if ($code === '') {
                    continue;
                }

                if (! isset($registeredInSelectedTerm[$code]) && $selectedTerm !== null) {
                    continue;
                }

                $m = $studentMetrics[$code] ?? [
                    'compulsory_earned' => 0.0,
                    'elective_earned' => 0.0,
                    'compulsory_registered' => 0.0,
                    'elective_registered' => 0.0,
                    'exam_taken' => false,
                ];
                $compTotal = $m['compulsory_earned'] + $m['compulsory_registered'];
                $elecTotal = $m['elective_earned'] + $m['elective_registered'];
                $grandTotal = $compTotal + $elecTotal;

                $nnetVal = strtoupper(trim((string) ($sRow['nnet_val'] ?? '')));
                $ntSara1Val = trim((string) ($sRow['nt_sara1_val'] ?? ''));
                $ntSara2Val = trim((string) ($sRow['nt_sara2_val'] ?? ''));
                $ntSemVal = trim((string) ($sRow['nt_sem_val'] ?? ''));
                $ntNosemVal = trim((string) ($sRow['nt_nosem_val'] ?? ''));
                $expFlagVal = trim((string) ($sRow['expflag_val'] ?? ''));
                $expSemVal = trim((string) ($sRow['expsem_val'] ?? ''));

                // --- Exam-taken detection (N-NET / E-Exam) ---
                // นักศึกษาที่มีค่าใน nt_sem หรือ nt_nosem ให้มีสถานะ "สอบแล้ว" แต่ถ้าไม่มีให้ขึ้น "มีสิทธิ์สอบ"
                $hasNtSem = (AcademicTerm::normalize($ntSemVal) !== null)
                    || (! in_array($ntSemVal, ['', '-', '0', '0/0', 'null', 'NULL'], true) && ! str_starts_with($ntSemVal, '0/'));
                $hasNtNosem = (AcademicTerm::normalize($ntNosemVal) !== null)
                    || (! in_array($ntNosemVal, ['', '-', '0', '0/0', 'null', 'NULL'], true) && ! str_starts_with($ntNosemVal, '0/'));
                $hasSara1Score = is_numeric($ntSara1Val) && (float) $ntSara1Val > 0;
                $hasSara2Score = is_numeric($ntSara2Val) && (float) $ntSara2Val > 0;
                $hasStudentScore = $hasSara1Score || $hasSara2Score || $hasNtSem || $hasNtNosem;

                // Tier 2: Explicit pass/taken flag in the nnet/eexam status column across itw51 export versions.
                $hasExplicitPass = in_array($nnetVal, [
                    '1', '2',
                    'Y', 'YES', 'P', 'PASS', 'PASSED', 'OK', 'DONE', 'EXAM', 'TAKEN',
                    'สอบแล้ว', 'ผ่าน', 'สอบผ่าน', 'เข้าสอบ', 'มีผล',
                ], true) || (is_numeric($nnetVal) && $nnetVal !== '' && (float) $nnetVal > 0);

                // Tier 3: N-NET subject row found in the grade table with a non-blank grade.
                $hasExamSubjectGrade = ! empty($m['exam_taken']);

                $isExamTaken = $hasNtSem || $hasNtNosem || $hasStudentScore || $hasExplicitPass || $hasExamSubjectGrade;
                $examStatus = $isExamTaken ? 'สอบแล้ว' : 'มีสิทธิ์สอบ';

                $examStatusFilter = trim((string) ($filters['exam_status'] ?? ''));
                if ($examStatusFilter === 'taken' && ! $isExamTaken) {
                    continue;
                }
                if (($examStatusFilter === 'eligible' || $examStatusFilter === 'not_taken') && $isExamTaken) {
                    continue;
                }

                // Method 2 (pure credit calculation): Active student qualifies for expected graduation
                // if total earned credits + registered credits in selected term meet graduation requirements.
                // Applied uniformly across all academic terms and districts.
                if ($grandTotal >= $reqTotal || ($compTotal >= $reqComp && $elecTotal >= $reqElec)) {
                    $compEarnedSummary = 0.0;
                    $elecEarnedSummary = 0.0;
                    $earnedMap = $m['earned_subjects'] ?? [];
                    foreach ($earnedMap as $entry) {
                        if ($entry['type'] === 'compulsory') {
                            $compEarnedSummary += $entry['credits'];
                        } else {
                            $elecEarnedSummary += $entry['credits'];
                        }
                    }
                    $pendingMap = [];
                    foreach ($m['pending_candidates'] ?? [] as $candidate) {
                        if (! isset($earnedMap[$candidate['key']])) {
                            $pendingMap[$candidate['key']] ??= $candidate;
                        }
                    }
                    $compPendingSummary = 0.0;
                    $elecPendingSummary = 0.0;
                    foreach ($pendingMap as $entry) {
                        if ($entry['type'] === 'compulsory') {
                            $compPendingSummary += $entry['credits'];
                        } else {
                            $elecPendingSummary += $entry['credits'];
                        }
                    }
                    $earnedSummary = round($compEarnedSummary + $elecEarnedSummary, 2);
                    $pendingSummary = round($compPendingSummary + $elecPendingSummary, 2);
                    $compProjectedSummary = round($compEarnedSummary + $compPendingSummary, 2);
                    $elecProjectedSummary = round($elecEarnedSummary + $elecPendingSummary, 2);
                    $projectedSummary = round($earnedSummary + $pendingSummary, 2);

                    $genderLabel = $this->resolveGender((string) ($sRow['gender'] ?? ''), (string) ($sRow['prename'] ?? ''));
                    $rows[] = [
                        'id' => "{$set->districtId}-{$set->level}-{$code}",
                        'entity_key' => "{$set->districtId}-{$set->level}-{$code}",
                        'student_id' => $code,
                        'primary' => $this->fullName($sRow),
                        'name' => $this->fullName($sRow),
                        'secondary' => $code,
                        'group' => $this->levelLabel($set->level).' · '.$this->groupLabel($sRow),
                        'level' => $this->levelLabel($set->level),
                        'group_code' => trim((string) ($sRow['group_code'] ?? '')),
                        'group_label' => $this->groupLabel($sRow),
                        'gender' => $genderLabel,
                        'target_group_code' => $sRow['target_group_code'] ?? null,
                        'metric' => number_format($projectedSummary, 0).'/'.number_format($reqTotal, 0).' หน่วยกิต (ผ่าน '.number_format($earnedSummary, 0).' + รอผล '.number_format($pendingSummary, 0).')',
                        'credits_earned' => $earnedSummary,
                        'compulsory_earned' => round($compEarnedSummary, 2),
                        'elective_earned' => round($elecEarnedSummary, 2),
                        'credits_pending' => $pendingSummary,
                        'compulsory_pending' => round($compPendingSummary, 2),
                        'elective_pending' => round($elecPendingSummary, 2),
                        'credits_projected' => $projectedSummary,
                        'compulsory_projected' => $compProjectedSummary,
                        'elective_projected' => $elecProjectedSummary,
                        'credits_required' => round($reqTotal, 2),
                        'compulsory_required' => round($reqComp, 2),
                        'elective_required' => round($reqElec, 2),
                        'pending_subjects_count' => count($pendingMap),
                        'examStatus' => $examStatus,
                        'nnet' => $examStatus,
                    ];
                }
            }
        }

        return $rows;
    }

    /** @param array<string, mixed> $filters */
    public function transfers(User $viewer, int $districtId, array $filters): array
    {
        $sets = $this->sets($districtId);
        $terms = $this->distinctTerms($sets, 'grade', '_perf_semestry', "TRIM(COALESCE(typ_code, '')) = '1'");
        $latestTerm = AcademicTerm::latest($terms) ?? '1/'.((int) date('Y') + 543);
        $historyTerms = AcademicTerm::termsInRange($latestTerm, 9);
        $allTerms = $this->sortTerms(array_unique([...$terms, ...$historyTerms]));
        $selectedTerm = $this->selectedTerm($filters, $allTerms);
        $rows = [];
        $seen = [];

        foreach ($this->filteredSets($sets, $filters) as $set) {
            [$groupJoin, $groupName] = $this->groupJoin($set, 'st');
            [$scopeSql, $scopeBindings] = $this->scope($viewer, $set, 'st', $groupJoin !== '');
            $conditions = [$scopeSql, "TRIM(COALESCE(g.typ_code, '')) = '1'"];
            $bindings = $scopeBindings;
            if ($selectedTerm !== null) {
                $variants = AcademicTerm::variants($selectedTerm);
                $conditions[] = 'TRIM(g._perf_semestry) IN ('.implode(',', array_fill(0, count($variants), '?')).')';
                array_push($bindings, ...$variants);
            }
            $this->appendGroupAndSearchFilters($conditions, $bindings, $filters, $groupJoin !== '', 'st', $groupName, 'sub');

            $student = $this->identifier($set->student);
            $grade = $this->identifier($set->grade);
            $subject = $this->identifier($set->subject);
            $genderCol = $this->firstExistingColumn($set->student, ['gender', 'sex']);
            $targetGroup = $this->targetGroupSelect($set, 'st');
            $genderSql = $genderCol !== null ? ", st.{$this->identifier($genderCol)} AS gender" : ", '' AS gender";
            foreach ($this->rows(
                "SELECT g._id AS row_id, g._perf_std10 AS student_code, g._perf_sub AS subject_code,
                        g._perf_semestry AS raw_term, sub.sub_name AS subject_name,
                        sub.sub_credit AS subject_credit, st.prename, st.name AS first_name,
                        st.surname AS last_name, st.grp_code AS group_code, {$groupName} AS group_name {$genderSql} {$targetGroup}
                 FROM {$grade} g
                 INNER JOIN {$student} st ON st._perf_id10 = g._perf_std10
                 LEFT JOIN {$subject} sub ON sub._perf_sub = g._perf_sub
                 {$groupJoin}
                 WHERE ".implode(' AND ', array_filter($conditions)).'
                 ORDER BY g._perf_semestry DESC, g._perf_std10 ASC, g._perf_sub ASC, g._id DESC',
                $bindings,
            ) as $row) {
                $code = trim((string) ($row['student_code'] ?? ''));
                $subjectCode = trim((string) ($row['subject_code'] ?? ''));
                $term = AcademicTerm::normalize((string) ($row['raw_term'] ?? ''));
                $key = "{$set->level}|{$code}|{$term}|{$subjectCode}";
                if ($code === '' || $subjectCode === '' || $term === null || isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $subjectName = trim((string) ($row['subject_name'] ?? '')) ?: 'ไม่พบชื่อรายวิชา';
                $credits = (float) ($row['subject_credit'] ?? 0);
                $genderLabel = $this->resolveGender((string) ($row['gender'] ?? ''), (string) ($row['prename'] ?? ''));
                $rows[] = [
                    'id' => "{$set->districtId}-{$set->level}-{$code}-{$term}-{$subjectCode}",
                    'entity_key' => "{$set->districtId}-{$set->level}-{$code}",
                    'primary' => $this->fullName($row),
                    'name' => $this->fullName($row),
                    'secondary' => $code,
                    'student_id' => $code,
                    'group' => $this->levelLabel($set->level).' · '.$this->groupLabel($row),
                    'level' => $this->levelLabel($set->level),
                    'group_code' => trim((string) ($row['group_code'] ?? '')),
                    'group_label' => $this->groupLabel($row),
                    'gender' => $genderLabel,
                    'target_group_code' => $row['target_group_code'] ?? null,
                    'metric' => "วิชาเทียบโอน: {$subjectCode} {$subjectName} (".number_format($credits, 1).' นก.)',
                    'subject_code' => $subjectCode,
                    'subject_name' => $subjectName,
                    'subject_credit' => $credits,
                    'is_transferred' => true,
                ];
            }
        }

        return $this->payload($rows, $allTerms, $selectedTerm, static fn (): bool => true);
    }

    /**
     * Report registrations directly from the historical grade tables.
     *
     * The current student directory contains only the latest active cohort, so
     * using it as the starting point drops graduates, transfers and other
     * students who registered in an older term.  The legacy report instead
     * starts at grade and inner-joins student, matching the original system.
     *
     * @param  array<string, mixed>  $filters
     */
    public function registeredSubjects(User $viewer, int $districtId, array $filters): array
    {
        $sets = $this->filteredSets($this->sets($districtId), $filters);
        $terms = $this->registeredSubjectTerms($viewer, $sets, $filters);
        $latestTerm = AcademicTerm::latest($terms) ?? '1/'.((int) date('Y') + 543);
        $historyTerms = AcademicTerm::termsInRange($latestTerm, 9);
        $allTerms = $this->sortTerms(array_unique([...$terms, ...$historyTerms]));
        $selectedTerm = $this->selectedTerm($filters, $allTerms);
        $registrationType = RegistrationType::from($filters['registration_type'] ?? 'all');
        $registrations = $selectedTerm === null
            ? []
            : array_values(array_filter(
                $this->registeredSubjectRows($viewer, $sets, $filters, $selectedTerm, useDirectoryGradeOrder: true),
                static fn (array $row): bool => $registrationType->matches($row['transferred']),
            ));

        if (($filters['view'] ?? 'subject') === 'student') {
            return $this->registeredSubjectStudents($registrations, $allTerms, $selectedTerm, ! empty($filters['subject']));
        }

        $grouped = [];
        $groupRows = [];
        $studentCodes = [];
        foreach ($registrations as $registration) {
            $key = $registration['level'].'|'.$registration['subject_code'];
            $grouped[$key] ??= [
                'id' => $key,
                'primary' => $registration['subject_name'],
                'secondary' => $registration['subject_code'],
                'group' => $this->levelLabel((int) $registration['level']),
                'level_id' => $registration['level'],
                'count' => 0,
            ];
            $grouped[$key]['count']++;
            $groupKey = $key.'|'.$registration['group_code'];
            $groupRows[$groupKey] ??= [
                'subject_id' => $key,
                'code' => $registration['subject_code'],
                'name' => $registration['subject_name'],
                'level' => $this->levelLabel((int) $registration['level']),
                'group_code' => $registration['group_code'],
                'group_name' => $registration['group_name'],
                'registered_students' => 0,
            ];
            $groupRows[$groupKey]['registered_students']++;
            $studentCodes[$registration['level'].'|'.$registration['student_code']] = true;
        }

        $rows = array_values(array_map(static fn (array $row): array => [
            'id' => $row['id'],
            'primary' => $row['primary'],
            'secondary' => $row['secondary'],
            'group' => $row['group'],
            'level_id' => $row['level_id'],
            'metric' => number_format((int) $row['count']).' คน',
            'registeredCount' => (int) $row['count'],
        ], $grouped));
        usort($rows, static fn (array $left, array $right): int => [
            $left['group'], $left['secondary'],
        ] <=> [
            $right['group'], $right['secondary'],
        ]);

        return [
            'total' => count($rows),
            'active' => count($rows),
            'groups' => count(array_unique(array_column($rows, 'group'))),
            'summary' => [
                'subject_count' => count($rows),
                'unique_students' => count($studentCodes),
                'registered_records' => count($registrations),
            ],
            'terms' => $allTerms,
            'selected_term' => $selectedTerm,
            'rows' => $rows,
            'group_rows' => array_values($groupRows),
        ];
    }

    /**
     * Return the registration source used by learning scorebooks.
     *
     * This deliberately reuses the historical grade/student/subject join rather
     * than loading subjects once per student. Teacher group scope and the latest
     * successful district import remain enforced by the existing helpers.
     *
     * @param  array<string, mixed>  $filters
     * @return array{terms: list<string>, selected_term: ?string, rows: list<array<string, mixed>>}
     */
    public function scorebookRegistrations(User $viewer, int $districtId, array $filters): array
    {
        $sets = $this->filteredSets($this->sets($districtId), $filters);
        $terms = $this->registeredSubjectTerms($viewer, $sets, $filters);
        $selectedTerm = $this->selectedTerm($filters, $terms);
        $rows = $selectedTerm === null
            ? []
            : $this->registeredSubjectRows($viewer, $sets, $filters, $selectedTerm);

        return [
            'terms' => $terms,
            'selected_term' => $selectedTerm,
            'rows' => $rows,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function registrationStatistics(User $viewer, int $districtId, array $filters): array
    {
        $category = (string) ($filters['category'] ?? 'target_group');
        $sets = $this->filteredSets($this->sets($districtId), $filters);
        $queryFilters = $filters;
        if (trim((string) ($filters['group_name'] ?? '')) !== '') {
            $queryFilters['group'] = $filters['group_name'];
        }
        $terms = $this->registeredSubjectTerms($viewer, $sets, $queryFilters);
        $latestTerm = AcademicTerm::latest($terms) ?? '1/'.((int) date('Y') + 543);
        $historyTerms = AcademicTerm::termsInRange($latestTerm, 9);
        $allTerms = $this->sortTerms(array_unique([...$terms, ...$historyTerms]));
        $selectedTerm = $this->selectedTerm($filters, $allTerms);
        $records = [];

        if ($selectedTerm === null) {
            if (isset($filters['row_categories'], $filters['column_categories'])) {
                return RegistrationStatistics::crossTabFromRecords(
                    $filters['row_categories'],
                    $filters['column_categories'],
                    $records,
                    $allTerms,
                    null,
                    $filters,
                );
            }

            return RegistrationStatistics::fromRecords($category, $records, $allTerms, null, $filters);
        }

        foreach ($sets as $set) {
            [$groupJoin, $groupName] = $this->groupJoin($set, 'st');
            [$scopeSql, $scopeBindings] = $this->scope($viewer, $set, 'st', $groupJoin !== '');
            $variants = AcademicTerm::variants($selectedTerm);
            $conditions = [
                $scopeSql,
                'TRIM(g._perf_semestry) IN ('.implode(',', array_fill(0, count($variants), '?')).')',
            ];
            $bindings = [...$scopeBindings, ...$variants];
            $this->appendGroupAndSearchFilters($conditions, $bindings, $queryFilters, $groupJoin !== '', 'st', $groupName);

            $columns = [
                'target_group' => $this->firstExistingColumn($set->student, ['occtyp']),
                'gender' => $this->firstExistingColumn($set->student, ['gender']),
                'occupation' => $this->firstExistingColumn($set->student, ['occp']),
                'nationality' => $this->firstExistingColumn($set->student, ['nation']),
                'age' => $this->firstExistingColumn($set->student, ['age']),
            ];
            $valueSql = fn (?string $column): string => $column === null ? "''" : 'st.'.$this->identifier($column);
            $targetGroupSql = $valueSql($columns['target_group']);
            $genderSql = $valueSql($columns['gender']);
            $occupationSql = $valueSql($columns['occupation']);
            $nationalitySql = $valueSql($columns['nationality']);
            $ageSql = $valueSql($columns['age']);
            $student = $this->identifier($set->student);
            $grade = $this->identifier($set->grade);

            foreach ($this->rows(
                "SELECT DISTINCT st._perf_id10 AS student_code,
                        st.prename, st.name AS first_name, st.surname AS last_name,
                        {$targetGroupSql} AS target_group,
                        st.grp_code AS group_code,
                        {$groupName} AS group_label,
                        {$genderSql} AS gender,
                        {$set->level} AS level,
                        {$occupationSql} AS occupation,
                        {$nationalitySql} AS nationality,
                        {$ageSql} AS age
                 FROM {$grade} g
                 INNER JOIN {$student} st ON st._perf_id10 = g._perf_std10
                 {$groupJoin}
                 WHERE ".implode(' AND ', array_filter($conditions)),
                $bindings,
            ) as $row) {
                $code = trim((string) ($row['student_code'] ?? ''));
                if ($code === '') {
                    continue;
                }
                $records[$set->level.'|'.$code] = [
                    'student_code' => $code,
                    'student_name' => $this->fullName($row) ?: 'ไม่พบชื่อนักศึกษา',
                    'target_group' => $row['target_group'] ?? '',
                    'group' => $row['group_code'] ?? '',
                    'group_code' => $row['group_code'] ?? '',
                    'group_label' => $row['group_label'] ?? '',
                    'gender' => $row['gender'] ?? '',
                    'level' => (string) $set->level,
                    'occupation' => $row['occupation'] ?? '',
                    'nationality' => $row['nationality'] ?? '',
                    'age' => $row['age'] ?? '',
                ];
            }
        }

        if (isset($filters['row_categories'], $filters['column_categories'])) {
            return RegistrationStatistics::crossTabFromRecords(
                $filters['row_categories'],
                $filters['column_categories'],
                array_values($records),
                $allTerms,
                $selectedTerm,
                $filters,
            );
        }

        return RegistrationStatistics::fromRecords($category, array_values($records), $allTerms, $selectedTerm, $filters);
    }

    /** @param array<string, mixed> $filters */
    public function gradesAboveTwo(User $viewer, int $districtId, array $filters): array
    {
        return $this->historicalAcademicReport($viewer, $districtId, $filters, 'grade-threshold');
    }

    /** @param array<string, mixed> $filters */
    public function examAttendance(User $viewer, int $districtId, array $filters): array
    {
        return $this->historicalAcademicReport($viewer, $districtId, $filters, 'exam-attendance');
    }

    /**
     * Return the current-term exam roster after excluding students whose imported
     * registration status is marked as disqualified. Numeric grades are not used.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function examEligibleStudents(User $viewer, int $districtId, array $filters): array
    {
        $sets = $this->sets($districtId);
        $terms = $this->registeredSubjectTerms($viewer, $sets, $filters);
        $latestTerm = AcademicTerm::latest($terms) ?? '1/'.((int) date('Y') + 543);
        $historyTerms = AcademicTerm::termsInRange($latestTerm, 9);
        $allTerms = $this->sortTerms(array_unique([...$terms, ...$historyTerms]));
        $selectedTerm = $this->selectedTerm($filters, $allTerms);
        $students = [];

        if ($selectedTerm !== null) {
            $rowFilters = $filters;
            $rowFilters['view'] = 'student';
            foreach ($this->registeredSubjectRows($viewer, $sets, $rowFilters, $selectedTerm) as $registration) {
                $key = $registration['level'].'|'.$registration['student_code'];
                $students[$key] ??= [
                    'student' => [
                        'code' => $registration['student_code'],
                        'full_name' => $registration['student_name'],
                        'level' => [
                            'id' => $registration['level'],
                            'label' => $this->levelLabel((int) $registration['level']),
                        ],
                        'group' => [
                            'code' => $registration['group_code'],
                            'name' => $registration['group_name'],
                        ],
                    ],
                    'term' => $selectedTerm,
                    'exam_status' => 'eligible',
                    '_disqualified' => false,
                ];

                if (ExamEligibilityStatistics::isDisqualifyingStatus($registration['grade_value'] ?? null)) {
                    $students[$key]['_disqualified'] = true;
                }
            }
        }

        $totalStudents = count($students);
        $eligible = array_values(array_filter(
            $students,
            static fn (array $student): bool => ! $student['_disqualified'],
        ));
        $eligible = array_map(static function (array $student): array {
            unset($student['_disqualified']);

            return $student;
        }, $eligible);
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
            'terms' => $allTerms,
            'selected_term' => $selectedTerm,
        ];
    }

    /** @return list<LegacyTableSet> */
    private function sets(int $districtId): array
    {
        $connection = $this->database->connection();
        $isMysql = method_exists($connection, 'getDriverName') && $connection->getDriverName() === 'mysql';
        $binaryClause = $isMysql ? 'BINARY ih.batch_key = BINARY ib.batch_key' : 'ih.batch_key = ib.batch_key';
        $batch = $connection->selectOne(
            "SELECT ib.batch_key
             FROM import_batches ib
             INNER JOIN import_history ih ON ih.id = ib.import_history_id
                AND {$binaryClause}
                AND ih.district_id = ib.district_id AND ih.status = 'success'
             WHERE ib.district_id = ?
             ORDER BY COALESCE(ib.created_at, ih.created_at) DESC, ib.batch_key DESC LIMIT 1",
            [$districtId],
        );
        $batchKey = trim((string) ($batch->batch_key ?? ''));
        if (preg_match('/^import_\d{10}_[A-Za-z0-9]+$/', $batchKey) !== 1) {
            return [];
        }

        $tableRows = $connection->select(
            'SELECT TABLE_NAME AS table_name FROM INFORMATION_SCHEMA.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE ?',
            ["db_{$batchKey}_%"],
        );
        $prefix = 'db_'.preg_quote($batchKey, '/').'_';
        $tables = [];
        $globalGroups = [];
        $levelGroups = [];
        foreach ($tableRows as $row) {
            $table = trim((string) ($row->table_name ?? ''));
            if (! $this->validIdentifier($table) || preg_match("/^{$prefix}/", $table) !== 1) {
                continue;
            }
            if (preg_match("/^{$prefix}([123])_(student|grade|subject|activity|virtue)$/", $table, $matches) === 1) {
                $tables[(int) $matches[1]][$matches[2]] = $table;
            } elseif (preg_match("/^{$prefix}([123])_group$/", $table, $matches) === 1) {
                $levelGroups[(int) $matches[1]][] = $table;
            } elseif (str_ends_with($table, '_group')) {
                $globalGroups[] = $table;
            }
        }

        $sets = [];
        foreach ([1, 2, 3] as $level) {
            $levelTables = $tables[$level] ?? [];
            if (! isset($levelTables['student'], $levelTables['grade'], $levelTables['subject'])) {
                continue;
            }
            $groups = $levelGroups[$level] ?? $globalGroups;
            $sets[] = new LegacyTableSet($districtId, '', $batchKey, $level, $levelTables['student'], $levelTables['grade'], $levelTables['subject'], $levelTables['activity'] ?? null, $levelTables['virtue'] ?? null, count($groups) === 1 ? $groups[0] : null);
        }

        return $sets;
    }

    /** @param list<LegacyTableSet> $sets @return list<LegacyTableSet> */
    private function filteredSets(array $sets, array $filters): array
    {
        return array_values(array_filter($sets, static fn (LegacyTableSet $set): bool => ! isset($filters['level']) || (int) $filters['level'] === $set->level));
    }

    /** @return array{string, string} */
    private function groupJoin(LegacyTableSet $set, string $studentAlias): array
    {
        if ($set->group === null) {
            return ['', "{$studentAlias}.grp_code"];
        }
        $group = $this->identifier($set->group);

        return ["LEFT JOIN {$group} grp ON grp._perf_grp = {$studentAlias}._perf_grp", "COALESCE(NULLIF(TRIM(grp.grp_name), ''), {$studentAlias}.grp_code)"];
    }

    /** @return array{string, list<string>} */
    private function scope(User $viewer, LegacyTableSet $set, string $studentAlias, bool $hasGroupJoin): array
    {
        if ($viewer->role === 'student') {
            $studentCode = trim((string) $viewer->student_code);

            return $studentCode === ''
                ? ['1 = 0', []]
                : ["{$studentAlias}._perf_id10 = ?", [$studentCode]];
        }
        if ($viewer->role !== 'teacher') {
            return ['1 = 1', []];
        }
        $groups = array_values(array_unique(array_filter(array_map(static fn (mixed $group): string => trim((string) $group), is_array($viewer->assigned_groups) ? $viewer->assigned_groups : []))));
        if ($groups === []) {
            return ['1 = 0', []];
        }
        $placeholders = implode(',', array_fill(0, count($groups), '?'));
        $clauses = ["{$studentAlias}.grp_code IN ({$placeholders})"];
        $bindings = $groups;
        if ($hasGroupJoin) {
            $clauses[] = "grp.grp_name IN ({$placeholders})";
            array_push($bindings, ...$groups);
        }

        return ['('.implode(' OR ', $clauses).')', $bindings];
    }

    /** @param list<string> $conditions @param list<mixed> $bindings */
    private function appendGroupAndSearchFilters(array &$conditions, array &$bindings, array $filters, bool $hasGroupJoin, string $studentAlias, string $groupExpression, string $subjectAlias = ''): void
    {
        if (isset($filters['group']) && trim((string) $filters['group']) !== '') {
            $conditions[] = $hasGroupJoin ? "({$studentAlias}.grp_code = ? OR {$groupExpression} = ?)" : "{$studentAlias}.grp_code = ?";
            $bindings[] = trim((string) $filters['group']);
            if ($hasGroupJoin) {
                $bindings[] = trim((string) $filters['group']);
            }
        }
        $search = trim((string) ($filters['search'] ?? ''));
        if ($search === '') {
            return;
        }
        $like = '%'.$search.'%';
        $searches = ["{$studentAlias}._perf_id10 LIKE ?", "{$studentAlias}.name LIKE ?", "{$studentAlias}.surname LIKE ?", "{$studentAlias}.grp_code LIKE ?"];
        $searchBindings = [$like, $like, $like, $like];
        if ($subjectAlias !== '') {
            $searches[] = "{$subjectAlias}._perf_sub LIKE ?";
            $searches[] = "{$subjectAlias}.sub_name LIKE ?";
            $searchBindings[] = $like;
            $searchBindings[] = $like;
        }
        $conditions[] = '('.implode(' OR ', $searches).')';
        array_push($bindings, ...$searchBindings);
    }

    /** @param list<LegacyTableSet> $sets @return list<string> */
    private function newStudentTerms(array $sets): array
    {
        $terms = [];
        foreach ($sets as $set) {
            $table = $this->identifier($set->student);
            foreach ($this->rows("SELECT DISTINCT LEFT(TRIM(_perf_id10), 3) AS raw_term FROM {$table} WHERE _perf_id10 REGEXP '^[0-9]{2}[12]'") as $row) {
                $raw = (string) ($row['raw_term'] ?? '');
                if (preg_match('/^(\d{2})([12])$/', $raw, $matches) === 1) {
                    $terms[] = $matches[2].'/25'.$matches[1];
                }
            }
        }

        return $this->sortTerms($terms);
    }

    /** @param list<LegacyTableSet> $sets @param list<string>|string $column @return list<string> */
    private function distinctTerms(array $sets, string $tableProperty, array|string $column, string $where): array
    {
        $terms = [];
        $candidates = (array) $column;
        foreach ($sets as $set) {
            $tableName = $set->{$tableProperty};
            $col = $this->firstExistingColumn($tableName, $candidates);
            if ($col === null) {
                continue;
            }
            $table = $this->identifier($tableName);
            $quotedColumn = $this->identifier($col);
            foreach ($this->rows("SELECT DISTINCT {$quotedColumn} AS raw_term FROM {$table} WHERE {$where}") as $row) {
                $normalized = AcademicTerm::normalize((string) ($row['raw_term'] ?? ''));
                if ($normalized !== null) {
                    $terms[] = $normalized;
                }
            }
        }

        return $this->sortTerms($terms);
    }

    /**
     * Term options for registrations must use the same historical student join
     * and access scope as the rows themselves. This prevents an orphan grade or
     * an inaccessible teacher group from becoming the default term.
     *
     * @param  list<LegacyTableSet>  $sets
     * @param  array<string, mixed>  $filters
     * @return list<string>
     */
    private function registeredSubjectTerms(User $viewer, array $sets, array $filters): array
    {
        $terms = [];
        foreach ($sets as $set) {
            [$groupJoin, $groupName] = $this->groupJoin($set, 'st');
            [$scopeSql, $scopeBindings] = $this->scope($viewer, $set, 'st', $groupJoin !== '');
            $conditions = [$scopeSql];
            $bindings = $scopeBindings;
            $termFilters = $filters;
            unset($termFilters['search'], $termFilters['subject']);
            $this->appendGroupAndSearchFilters($conditions, $bindings, $termFilters, $groupJoin !== '', 'st', $groupName);

            $grade = $this->identifier($set->grade);
            $student = $this->identifier($set->student);
            foreach ($this->rows(
                "SELECT DISTINCT g._perf_semestry AS raw_term
                 FROM {$grade} g
                 INNER JOIN {$student} st ON st._perf_id10 = g._perf_std10
                 {$groupJoin}
                 WHERE ".implode(' AND ', array_filter($conditions)),
                $bindings,
            ) as $row) {
                $term = AcademicTerm::normalize((string) ($row['raw_term'] ?? ''));
                if ($term !== null) {
                    $terms[] = $term;
                }
            }
        }

        return $this->sortTerms($terms);
    }

    /**
     * @param  list<LegacyTableSet>  $sets
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    private function registeredSubjectRows(User $viewer, array $sets, array $filters, string $selectedTerm, bool $includeMethod = false, bool $useDirectoryGradeOrder = false): array
    {
        $candidates = [];
        $view = (string) ($filters['view'] ?? 'subject');
        $termOrder = $useDirectoryGradeOrder ? 'g._perf_semestry DESC, ' : '';

        foreach ($sets as $set) {
            [$groupJoin, $groupName] = $this->groupJoin($set, 'st');
            [$scopeSql, $scopeBindings] = $this->scope($viewer, $set, 'st', $groupJoin !== '');
            $variants = AcademicTerm::variants($selectedTerm);
            $conditions = [
                $scopeSql,
                'TRIM(g._perf_semestry) IN ('.implode(',', array_fill(0, count($variants), '?')).')',
            ];
            $bindings = [...$scopeBindings, ...$variants];

            $rowFilters = $filters;
            if ($view === 'subject') {
                unset($rowFilters['search']);
            }
            $this->appendGroupAndSearchFilters($conditions, $bindings, $rowFilters, $groupJoin !== '', 'st', $groupName);

            $subjectFilter = trim((string) ($filters['subject'] ?? ''));
            if ($subjectFilter !== '') {
                $conditions[] = 'TRIM(g._perf_sub) = ?';
                $bindings[] = $subjectFilter;
            }
            if ($view === 'subject') {
                $search = trim((string) ($filters['search'] ?? ''));
                if ($search !== '') {
                    $conditions[] = '(sub._perf_sub LIKE ? OR sub.sub_name LIKE ?)';
                    $bindings[] = '%'.$search.'%';
                    $bindings[] = '%'.$search.'%';
                }
            }

            $grade = $this->identifier($set->grade);
            $student = $this->identifier($set->student);
            $subject = $this->identifier($set->subject);
            $methodSelect = '';
            if ($includeMethod) {
                $methodValues = [];
                foreach ([['method', 'learning_method', 'learn_method'], ['learning']] as $aliases) {
                    $column = $this->firstExistingColumn($set->grade, $aliases);
                    if ($column !== null) {
                        $methodValues[] = 'NULLIF(TRIM(g.'.$this->identifier($column)."), '')";
                    }
                }
                $methodSelect = $methodValues === [] ? ', NULL AS learning_method_value' : ', COALESCE('.implode(', ', [...$methodValues, 'NULL']).') AS learning_method_value';
            }
            foreach ($this->rows(
                "SELECT g._id AS row_id, g._perf_std10 AS student_code,
                        g._perf_sub AS subject_code, g._perf_semestry AS raw_term,
                        g.grade AS grade_value, g.typ_code AS typ_code,
                        sub.sub_name AS subject_name, sub.sub_credit AS subject_credit,
                        sub.sub_type AS subject_type, st.prename,
                        st.name AS first_name, st.surname AS last_name,
                        st.grp_code AS group_code, {$groupName} AS group_name {$methodSelect}
                 FROM {$grade} g
                 INNER JOIN {$student} st ON st._perf_id10 = g._perf_std10
                 LEFT JOIN {$subject} sub ON sub._perf_sub = g._perf_sub
                 {$groupJoin}
                 WHERE ".implode(' AND ', array_filter($conditions))."
                 ORDER BY g._perf_std10 ASC, {$termOrder}g._perf_sub ASC, g._id ASC",
                $bindings,
            ) as $row) {
                $studentCode = trim((string) ($row['student_code'] ?? ''));
                $subjectCode = trim((string) ($row['subject_code'] ?? ''));
                $term = AcademicTerm::normalize((string) ($row['raw_term'] ?? ''));
                $key = $set->level.'|'.$studentCode.'|'.$term.'|'.$subjectCode;
                if ($studentCode === '' || $subjectCode === '' || $term !== $selectedTerm) {
                    continue;
                }
                $gradeValue = trim((string) ($row['grade_value'] ?? ''));
                $candidates[$key][] = [
                    'row_id' => (int) ($row['row_id'] ?? 0),
                    'level' => $set->level,
                    'student_code' => $studentCode,
                    'student_name' => $this->fullName($row) ?: 'ไม่พบชื่อนักศึกษา',
                    'group_code' => trim((string) ($row['group_code'] ?? '')),
                    'group_name' => $this->groupLabel($row),
                    'subject_code' => $subjectCode,
                    'subject_name' => trim((string) ($row['subject_name'] ?? '')) ?: 'ไม่พบชื่อรายวิชา',
                    'subject_credit' => (float) ($row['subject_credit'] ?? 0),
                    'subject_type' => trim((string) ($row['subject_type'] ?? '')) === '1' ? 'compulsory' : 'elective',
                    ...($includeMethod ? ['learning_method' => $row['learning_method_value'] ?? null] : []),
                    'grade_value' => $gradeValue === '' || $gradeValue === '-' ? null : $gradeValue,
                    'transferred' => trim((string) ($row['typ_code'] ?? '')) === '1',
                    'exam_attended' => ! in_array($gradeValue, ['', '-', 'ข', 'ม'], true),
                ];
            }
        }

        return array_values(array_map(fn (array $rows): array => $this->preferredAcademicRegistration($rows), $candidates));
    }

    /**
     * @param  list<array<string, mixed>>  $registrations
     * @param  list<string>  $terms
     */
    private function registeredSubjectStudents(array $registrations, array $terms, string $selectedTerm, bool $singleSubject): array
    {
        $students = [];
        foreach ($registrations as $registration) {
            $key = $registration['level'].'|'.$registration['student_code'];
            $students[$key] ??= [
                'student' => [
                    'code' => $registration['student_code'],
                    'full_name' => $registration['student_name'],
                    'level' => [
                        'id' => $registration['level'],
                        'label' => $this->levelLabel((int) $registration['level']),
                    ],
                    'group' => [
                        'code' => $registration['group_code'],
                        'name' => $registration['group_name'],
                    ],
                ],
                'term' => $selectedTerm,
                'registered_subjects' => 0,
                'grade_two_or_above' => 0,
                'attended_subjects' => 0,
                'absent_subjects' => 0,
                'success_rate' => 100.0,
                ...($singleSubject ? ['is_transferred' => $registration['transferred']] : []),
            ];
            $students[$key]['registered_subjects']++;
        }

        $items = array_values($students);
        usort($items, static fn (array $left, array $right): int => strnatcasecmp(
            (string) $left['student']['full_name'],
            (string) $right['student']['full_name'],
        ));

        return [
            'items' => $items,
            'summary' => [
                'unique_students' => count($items),
                'registered_records' => count($registrations),
                'successful_records' => count($registrations),
                'success_rate' => $registrations === [] ? 0.0 : 100.0,
            ],
            'terms' => $terms,
            'selected_term' => $selectedTerm,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  'grade-threshold'|'exam-attendance'  $kind
     */
    private function historicalAcademicReport(User $viewer, int $districtId, array $filters, string $kind): array
    {
        $sets = $this->filteredSets($this->sets($districtId), $filters);
        $terms = $this->registeredSubjectTerms($viewer, $sets, $filters);
        $latestTerm = AcademicTerm::latest($terms) ?? '1/'.((int) date('Y') + 543);
        $historyTerms = AcademicTerm::termsInRange($latestTerm, 9);
        $allTerms = $this->sortTerms(array_unique([...$terms, ...$historyTerms]));
        $selectedTerm = $this->selectedTerm($filters, $allTerms);
        $registrations = $selectedTerm === null
            ? []
            : $this->registeredSubjectRows($viewer, $sets, $filters, $selectedTerm);
        $subjectType = trim((string) ($filters['subject_type'] ?? ''));
        if ($kind === 'grade-threshold' && $subjectType !== '') {
            $registrations = array_values(array_filter(
                $registrations,
                static fn (array $registration): bool => ($registration['subject_type'] ?? '') === $subjectType,
            ));
        }

        if (($filters['view'] ?? 'subject') === 'student') {
            return $this->historicalAcademicStudents(
                $registrations,
                $allTerms,
                $selectedTerm,
                $kind,
                $kind === 'grade-threshold' && trim((string) ($filters['subject'] ?? '')) !== '',
            );
        }

        $grouped = [];
        $studentCodes = [];
        foreach ($registrations as $registration) {
            $key = $registration['level'].'|'.$registration['subject_code'];
            $grouped[$key] ??= [
                'term' => $selectedTerm,
                'level' => [
                    'id' => $registration['level'],
                    'label' => $this->levelLabel((int) $registration['level']),
                ],
                'subject' => [
                    'code' => $registration['subject_code'],
                    'name' => $registration['subject_name'],
                    'credits' => $registration['subject_credit'],
                    'type' => $registration['subject_type'],
                ],
                'registered_students' => 0,
                'grade_two_or_above' => 0,
                'attended_students' => 0,
                'absent_students' => 0,
            ];
            $grouped[$key]['registered_students']++;
            if ($this->isGradeTwoOrAbove($registration)) {
                $grouped[$key]['grade_two_or_above']++;
            }
            $grouped[$key][$registration['exam_attended'] ? 'attended_students' : 'absent_students']++;
            $studentCodes[$registration['level'].'|'.$registration['student_code']] = true;
        }

        $items = array_values(array_map(static function (array $row) use ($kind): array {
            $registered = (int) $row['registered_students'];
            if ($kind === 'grade-threshold') {
                $row['success_rate'] = $registered > 0
                    ? round(((int) $row['grade_two_or_above'] / $registered) * 100, 1)
                    : 0.0;
            } else {
                $row['attendance_rate'] = $registered > 0
                    ? round(((int) $row['attended_students'] / $registered) * 100, 1)
                    : 0.0;
            }

            return $row;
        }, $grouped));
        usort($items, static fn (array $left, array $right): int => [
            $left['level']['id'], $left['subject']['code'],
        ] <=> [
            $right['level']['id'], $right['subject']['code'],
        ]);

        $registered = count($registrations);
        $gradeTwo = array_sum(array_column($items, 'grade_two_or_above'));
        $attended = array_sum(array_column($items, 'attended_students'));
        $summary = [
            'unique_students' => count($studentCodes),
            'subject_count' => count($items),
            'registered_records' => $registered,
        ];
        if ($kind === 'grade-threshold') {
            $summary += [
                'grade_two_or_above' => $gradeTwo,
                'success_rate' => $registered > 0 ? round(($gradeTwo / $registered) * 100, 1) : 0.0,
            ];
        } else {
            $summary += [
                'attended_records' => $attended,
                'absent_records' => $registered - $attended,
                'attendance_rate' => $registered > 0 ? round(($attended / $registered) * 100, 1) : 0.0,
            ];
        }

        return [
            'items' => $items,
            'summary' => $summary,
            'terms' => $allTerms,
            'selected_term' => $selectedTerm,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $registrations
     * @param  list<string>  $terms
     * @param  'grade-threshold'|'exam-attendance'  $kind
     */
    private function historicalAcademicStudents(
        array $registrations,
        array $terms,
        string $selectedTerm,
        string $kind,
        bool $includeSubjectGrade,
    ): array {
        $students = [];
        foreach ($registrations as $registration) {
            $key = $registration['level'].'|'.$registration['student_code'];
            $students[$key] ??= [
                'student' => [
                    'code' => $registration['student_code'],
                    'full_name' => $registration['student_name'],
                    'level' => [
                        'id' => $registration['level'],
                        'label' => $this->levelLabel((int) $registration['level']),
                    ],
                    'group' => [
                        'code' => $registration['group_code'],
                        'name' => $registration['group_name'],
                    ],
                ],
                'term' => $selectedTerm,
                'registered_subjects' => 0,
                'grade_two_or_above' => 0,
                'attended_subjects' => 0,
                'absent_subjects' => 0,
                'success_rate' => 0.0,
            ];
            $students[$key]['registered_subjects']++;
            if ($this->isGradeTwoOrAbove($registration)) {
                $students[$key]['grade_two_or_above']++;
            }
            $students[$key][$registration['exam_attended'] ? 'attended_subjects' : 'absent_subjects']++;
            if ($includeSubjectGrade) {
                $students[$key]['grade'] = $registration['grade_value'] ?? null;
                $students[$key]['meets_grade_threshold'] = $this->isGradeTwoOrAbove($registration);
            }
        }

        $registeredTotal = 0;
        $successfulTotal = 0;
        $studentsAttended = 0;
        $studentsNoAttendance = 0;
        $studentsAbsent = 0;
        $studentsComplete = 0;
        $studentsGradeTwoAll = 0;
        foreach ($students as &$student) {
            $registered = (int) $student['registered_subjects'];
            $successful = $kind === 'grade-threshold'
                ? (int) $student['grade_two_or_above']
                : (int) $student['attended_subjects'];
            $student['success_rate'] = $registered > 0 ? round(($successful / $registered) * 100, 1) : 0.0;
            $registeredTotal += $registered;
            $successfulTotal += $successful;
            if ((int) $student['attended_subjects'] > 0) {
                $studentsAttended++;
            } else {
                $studentsNoAttendance++;
            }
            if ((int) $student['absent_subjects'] > 0) {
                $studentsAbsent++;
            } else {
                $studentsComplete++;
            }
            if ((int) $student['grade_two_or_above'] === $registered) {
                $studentsGradeTwoAll++;
            }
        }
        unset($student);

        $items = array_values($students);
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

    /** @param array<string, mixed> $registration */
    private function isGradeTwoOrAbove(array $registration): bool
    {
        $grade = $registration['grade_value'] ?? null;

        return $grade !== null && is_numeric($grade) && (float) $grade >= 2.0;
    }

    /**
     * Match the duplicate-grade preference used by LegacyStudentRepository.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function preferredAcademicRegistration(array $rows): array
    {
        $hasZero = false;
        $oneRow = null;
        $chosen = $rows[0];
        $chosenNumeric = is_numeric((string) ($chosen['grade_value'] ?? ''))
            ? (float) $chosen['grade_value']
            : null;

        foreach ($rows as $row) {
            $raw = trim((string) ($row['grade_value'] ?? ''));
            $numeric = is_numeric($raw) ? (float) $raw : null;
            $hasZero = $hasZero || $numeric === 0.0;
            if ($numeric === 1.0) {
                $oneRow = $row;
            }
            if ($numeric !== null && ($chosenNumeric === null || $numeric > $chosenNumeric)) {
                $chosen = $row;
                $chosenNumeric = $numeric;
            }
        }

        return $hasZero && $oneRow !== null ? $oneRow : $chosen;
    }

    /** @param list<string> $terms @return list<string> */
    private function sortTerms(array $terms): array
    {
        $terms = array_values(array_unique($terms));
        usort($terms, static fn (string $left, string $right): int => AcademicTerm::compare($right, $left));

        return $terms;
    }

    /** @param list<string> $candidates */
    private function firstExistingColumn(string $table, array $candidates): ?string
    {
        static $columnsByTable = [];

        if (! array_key_exists($table, $columnsByTable)) {
            $columns = [];
            try {
                foreach ($this->rows(
                    'SELECT COLUMN_NAME AS column_name
                     FROM INFORMATION_SCHEMA.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
                    [$table],
                ) as $row) {
                    $column = strtolower(trim((string) ($row['column_name'] ?? '')));
                    if ($column !== '') {
                        $columns[$column] = true;
                    }
                }
            } catch (\Throwable) {
                try {
                    foreach ($this->rows("PRAGMA table_info({$this->identifier($table)})") as $row) {
                        $column = strtolower(trim((string) ($row['name'] ?? '')));
                        if ($column !== '') {
                            $columns[$column] = true;
                        }
                    }
                } catch (\Throwable) {
                }
            }
            $columnsByTable[$table] = $columns;
        }

        foreach ($candidates as $candidate) {
            if (isset($columnsByTable[$table][strtolower($candidate)])) {
                return $candidate;
            }
        }

        return null;
    }

    /** @param list<string> $terms */
    private function selectedTerm(array $filters, array $terms): ?string
    {
        $requested = AcademicTerm::normalize((string) ($filters['term'] ?? ''));

        return $requested ?? ($terms[0] ?? null);
    }

    private function enrollmentTerm(string $studentCode, string $fallback): ?string
    {
        if (preg_match('/^(\d{2})([12])/', $studentCode, $matches) === 1) {
            return $matches[2].'/25'.$matches[1];
        }

        return AcademicTerm::normalize($fallback);
    }

    /** @param array<string, mixed> $row */
    private function fullName(array $row): string
    {
        return trim(implode(' ', array_filter([
            trim((string) ($row['prename'] ?? '')).trim((string) ($row['first_name'] ?? '')),
            trim((string) ($row['last_name'] ?? '')),
        ])));
    }

    /** @param array<string, mixed> $row */
    private function groupLabel(array $row): string
    {
        return trim((string) ($row['group_name'] ?? '')) ?: trim((string) ($row['group_code'] ?? '')) ?: 'ไม่ระบุกลุ่ม';
    }

    private function levelLabel(int $level): string
    {
        return match ($level) {
            1 => 'ประถมศึกษา', 2 => 'มัธยมศึกษาตอนต้น', 3 => 'มัธยมศึกษาตอนปลาย', default => 'ไม่ทราบระดับ',
        };
    }

    private function targetGroupSelect(LegacyTableSet $set, string $alias): string
    {
        $column = $this->firstExistingColumn($set->student, ['occtyp']);
        $value = $column === null ? 'NULL' : $alias.'.'.$this->identifier($column);

        return ", {$value} AS target_group_code";
    }

    /** @param list<array<string, string>> $rows @param list<string> $terms */
    private function payload(array $rows, array $terms, ?string $selectedTerm, callable $active): array
    {
        $activeCount = count(array_filter($rows, $active));
        $rows = array_map(static function (array $row): array {
            if (array_key_exists('target_group_code', $row)) {
                $row['target_group'] = RegistrationStatistics::itemLabel('target_group', (string) $row['target_group_code']);
                unset($row['target_group_code']);
            }
            unset($row['_active']);

            return $row;
        }, $rows);

        return [
            'total' => count($rows),
            'active' => $activeCount,
            'groups' => count(array_unique(array_column($rows, 'group'))),
            'terms' => $terms,
            'selected_term' => $selectedTerm,
            'rows' => $rows,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function rows(string $sql, array $bindings = []): array
    {
        return array_map(static fn (object $row): array => (array) $row, $this->database->connection()->select($sql, $bindings));
    }

    private function identifier(string $identifier): string
    {
        if (! $this->validIdentifier($identifier)) {
            throw new InvalidArgumentException('Unsafe legacy table or column identifier.');
        }

        return '`'.$identifier.'`';
    }

    private function resolveGender(string $genderVal, string $prename): string
    {
        $g = mb_strtoupper(trim($genderVal));
        if (in_array($g, ['1', 'M', 'ชาย'], true)) {
            return 'ชาย';
        }
        if (in_array($g, ['2', 'F', 'หญิง'], true)) {
            return 'หญิง';
        }
        $p = trim($prename);
        if (str_starts_with($p, 'นาย') || str_starts_with($p, 'ด.ช.') || str_starts_with($p, 'เด็กชาย')) {
            return 'ชาย';
        }
        if (str_starts_with($p, 'นาง') || str_starts_with($p, 'นางสาว') || str_starts_with($p, 'น.ส.') || str_starts_with($p, 'น.ส') || str_starts_with($p, 'ด.ญ.') || str_starts_with($p, 'เด็กหญิง')) {
            return 'หญิง';
        }

        return 'ไม่ระบุเพศ';
    }

    private function validIdentifier(string $identifier): bool
    {
        return preg_match('/^[A-Za-z0-9_]+$/', $identifier) === 1;
    }
}
