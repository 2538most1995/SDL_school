<?php

namespace App\Domain\Students\Repositories;

use App\Models\User;

interface FinalExamScoreRepository
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array{terms: list<string>, selected_term: ?string, scores: iterable<array{term: string, level: int, level_label: string, subject_code: string, subject_name: string, subject_type: ?string, score: float}>}
     */
    public function finalExamScores(User $viewer, array $filters): array;
}
