<?php

namespace App\Http\Controllers\Api\Students;

use App\Domain\Students\Services\StudentAcademicService;
use App\Domain\Students\Support\RegistrationType;
use App\Http\Resources\Students\KpchActivityResource;
use App\Http\Resources\Students\RegisteredSubjectResource;
use App\Http\Resources\Students\StudentSummaryResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class StudentSubjectsController extends StudentsApiController
{
    public function __construct(private readonly StudentAcademicService $academics) {}

    public function __invoke(Request $request, string $student): JsonResponse
    {
        $filters = $request->validate([
            'term' => ['nullable', 'regex:/^[12]\/25\d{2}$/'],
            'registration_type' => ['nullable', Rule::enum(RegistrationType::class)],
            'level' => ['nullable', 'string', 'max:40', Rule::in([
                '1', '2', '3',
                'ประถมศึกษา', 'มัธยมศึกษาตอนต้น', 'มัธยมศึกษาตอนปลาย',
                'ม.ต้น', 'ม.ปลาย',
            ])],
        ]);
        $result = $this->academics->subjects(
            $request->user(),
            $student,
            $filters['term'] ?? null,
            $filters['level'] ?? null,
            isset($filters['registration_type']) ? RegistrationType::from($filters['registration_type']) : null,
            includeKpch: true,
        );
        abort_if($result === null, 404, 'ไม่พบข้อมูลนักศึกษา');

        return response()->json([
            'data' => [
                'student' => (new StudentSummaryResource($result['student']))->resolve($request),
                'items' => array_map(static fn ($subject): array => (new RegisteredSubjectResource($subject))->resolve($request), $result['items']),
                'summary' => $result['summary'],
                'kpch' => [
                    'items' => array_map(static fn ($activity): array => (new KpchActivityResource($activity))->resolve($request), $result['kpch']['items'] ?? []),
                    'summary' => $result['kpch']['summary'] ?? [
                        'total_hours' => 0.0,
                        'target_hours' => 200,
                        'progress_percent' => 0.0,
                        'remaining_hours' => 200.0,
                        'activity_count' => 0,
                        'is_complete' => false,
                    ],
                ],
            ],
            'meta' => $this->meta(['term' => $filters['term'] ?? 'all']),
        ]);
    }
}
