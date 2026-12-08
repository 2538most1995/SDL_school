<?php

namespace App\Domain\Students\Support;

final class ImportedFinalExam
{
    public static function score(mixed $value, mixed $grade): ?float
    {
        $raw = trim((string) $value);
        if (! is_numeric($raw)
            || in_array(trim((string) $grade), ['ข', 'ขาดสอบ'], true)
            || ExamEligibilityStatistics::isDisqualifyingStatus($grade)) {
            return null;
        }
        $score = (float) $raw;

        return $score >= 0 && $score <= 100 ? $score : null;
    }
}
