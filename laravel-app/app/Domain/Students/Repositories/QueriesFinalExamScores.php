<?php

namespace App\Domain\Students\Repositories;

use App\Domain\Students\Support\AcademicTerm;
use App\Domain\Students\Support\ImportedFinalExam;
use App\Domain\Students\Support\LegacyTableSet;
use App\Models\User;

trait QueriesFinalExamScores
{
    public function finalExamScores(User $viewer, array $filters): array
    {
        [, , $sets] = $this->directoryTables($viewer);
        $cohorts = $this->directoryCohorts($sets, $viewer, null, null, $filters, identitiesOnly: true);
        $plans = [];
        $terms = [];
        foreach ($sets as $set) {
            $cohort = $cohorts[$set->level] ?? null;
            if ($cohort === null) {
                continue;
            }

            $grade = $this->identifier($set->grade);
            $code = $this->directoryExact('g._perf_std10');
            $identity = $this->directoryExact('roster.code');
            $from = "FROM {$grade} g INNER JOIN ({$cohort['sql']}) roster ON roster.code = g._perf_std10 AND {$identity} = {$code}";
            $regular = "TRIM(COALESCE(g.typ_code, '')) NOT IN ('1', '7')";
            $rawTerms = [];
            foreach ($this->rows("SELECT DISTINCT g._perf_semestry AS raw_term {$from} WHERE {$regular}", $cohort['bindings']) as $row) {
                $raw = (string) $row['raw_term'];
                $term = AcademicTerm::normalize($raw);
                if ($term !== null) {
                    $terms[$term] = true;
                    $rawTerms[$term][] = $raw;
                }
            }
            $plans[] = [$set, $from, $regular, $cohort['bindings'], $rawTerms];
        }
        $terms = array_keys($terms);
        usort($terms, static fn (string $a, string $b): int => AcademicTerm::compare($b, $a));
        $requested = $filters['term'] ?? null;
        $selectedTerm = $requested === 'all' ? null : (AcademicTerm::normalize($requested) ?? $terms[0] ?? null);

        return [
            'terms' => $terms,
            'selected_term' => $selectedTerm,
            'scores' => $this->readFinalExamScores($plans, $selectedTerm, $filters['subject_type'] ?? ''),
        ];
    }

    private function readFinalExamScores(array $plans, ?string $selectedTerm, string $subjectType): iterable
    {
        foreach ($plans as [$set, $from, $regular, $bindings, $rawTerms]) {
            $values = $selectedTerm === null ? array_merge(...array_values($rawTerms)) : ($rawTerms[$selectedTerm] ?? []);
            $scoreColumn = $this->firstExistingColumn($set->grade, ['final', 'final_score', 'final_exam_score']);
            if ($values === [] || $scoreColumn === null) {
                continue;
            }
            $score = 'g.'.$this->identifier($scoreColumn);
            $subject = $this->identifier($set->subject);
            $name = $this->finalExamSubjectField($set, ['sub_name', 'subname', 'name']);
            $type = $this->finalExamSubjectField($set, ['sub_type', 'subtype']);
            $slots = implode(',', array_fill(0, count($values), '?'));
            $rows = $this->connection->cursor(
                "SELECT g._perf_std10 AS student_code, g._perf_sub AS subject_code, g._perf_semestry AS raw_term,
                        g.grade AS grade_value, {$score} AS final_exam_score, {$name} AS subject_name, {$type} AS subject_type
                 {$from} LEFT JOIN {$subject} sub ON sub._perf_sub = g._perf_sub
                 WHERE {$regular} AND g._perf_semestry IN ({$slots}) AND {$score} IS NOT NULL AND TRIM({$score}) <> ''
                 ORDER BY ".$this->directoryExact('g._perf_std10').', g._perf_semestry DESC, g._perf_sub ASC, g._id ASC',
                [...$bindings, ...$values],
            );
            $student = null;
            $candidates = [];
            foreach ($rows as $row) {
                if ($student !== $row->student_code) {
                    yield from $this->studentFinalExamScores($candidates, $set, $subjectType);
                    $student = $row->student_code;
                    $candidates = [];
                }
                $term = AcademicTerm::normalize($row->raw_term);
                $code = trim((string) $row->subject_code);
                $scoreValue = ImportedFinalExam::score($row->final_exam_score, $row->grade_value);
                if ($term === null || ($selectedTerm !== null && $selectedTerm !== $term) || $code === '' || $scoreValue === null) {
                    continue;
                }
                $candidates[$term.'|'.$code][] = [...(array) $row, 'term' => $term, 'subject_code' => $code, 'score' => $scoreValue];
            }
            yield from $this->studentFinalExamScores($candidates, $set, $subjectType);
        }
    }

    private function studentFinalExamScores(array $candidates, LegacyTableSet $set, string $subjectType): iterable
    {
        foreach ($candidates as $attempts) {
            $row = $this->preferredGradeRow($attempts);
            $type = match (strtolower(trim((string) $row['subject_type']))) {
                '1', 'บังคับ', 'วิชาบังคับ', 'compulsory' => 'compulsory',
                '2', 'เลือก', 'วิชาเลือก', 'elective' => 'elective',
                default => null,
            };
            if ($subjectType !== '' && $subjectType !== $type) {
                continue;
            }
            yield [
                'term' => $row['term'],
                'level' => $set->level,
                'level_label' => $this->levelLabel($set->level),
                'subject_code' => $row['subject_code'],
                'subject_name' => trim((string) $row['subject_name']) ?: $row['subject_code'],
                'subject_type' => $type,
                'score' => $row['score'],
            ];
        }
    }

    private function finalExamSubjectField(LegacyTableSet $set, array $aliases): string
    {
        $field = $this->firstExistingColumn($set->subject, $aliases);

        return $field === null ? "''" : 'sub.'.$this->identifier($field);
    }
}
