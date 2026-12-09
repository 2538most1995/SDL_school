<?php

namespace App\Http\Controllers\Api\Learning;

use App\Domain\Students\Services\Ksn4ExportService;
use App\Domain\Students\Support\StudentIdentityGuard;
use App\Http\Controllers\Controller;
use App\Models\District;
use App\Models\User;
use App\Support\ApplicationBasePath;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\Rule;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

final class Ksn4DocumentController extends Controller
{
    public function options(Request $request, Ksn4ExportService $export): JsonResponse
    {
        $filters = $request->validate([
            'term' => ['nullable', 'string', 'max:20'],
            'level' => ['nullable', 'integer', Rule::in([1, 2, 3])],
            'group' => ['nullable', 'string', 'max:120'],
        ]);

        return response()->json([
            'data' => $export->options($request->user(), $filters),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function signedUrl(Request $request, Ksn4ExportService $export): JsonResponse
    {
        $user = $request->user() ?? $request->user('sanctum');
        abort_if($user === null, 401, 'Unauthenticated.');
        abort_unless(in_array($user->role, ['teacher', 'admin', 'super_admin'], true), 403, 'ไม่มีสิทธิ์พิมพ์เอกสาร กศน.4');

        $filters = $this->filters($request);
        $selection = $export->build($user, $filters);

        $districtId = $request->attributes->get('district_id')
            ?: $user->district_id
            ?: $request->header('X-District-Id')
            ?: $request->query('district_id');

        $params = array_filter([
            'mode' => $filters['mode'],
            'term' => $filters['term'] ?? $selection['term'],
            'level' => (string) $filters['level'],
            'group' => $filters['group'] ?? null,
            'subject_code' => $filters['subject_code'] ?? null,
            'layout' => $filters['layout'],
            'include_scores' => $filters['include_scores'] ? '1' : '0',
            'disposition' => $request->query('disposition', 'inline'),
            'user_id' => (string) $user->id,
            'district_id' => $districtId ? (string) $districtId : null,
            'openExternalBrowser' => '1',
            'expires' => (string) now()->addHours(24)->timestamp,
        ], static fn ($v) => $v !== null && $v !== '');

        $params['signature'] = $this->signatureFor($params);
        $downloadParams = $params;
        $downloadParams['disposition'] = 'attachment';
        $downloadParams['signature'] = $this->signatureFor($downloadParams);

        return response()->json([
            'data' => [
                'url' => $this->documentUrl($request, $params),
                'pdf_url' => $this->documentUrl($request, $downloadParams),
                'booklet_count' => $selection['booklet_count'],
                'total_rows' => $selection['total_rows'],
            ],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function pdf(Request $request, Ksn4ExportService $export): Response
    {
        $user = $this->resolveUser($request);
        abort_unless(in_array($user->role, ['teacher', 'admin', 'super_admin'], true), 403, 'ไม่มีสิทธิ์พิมพ์เอกสาร กศน.4');
        $this->resolveDistrict($request, $user);

        $filters = $this->filters($request);
        $selection = $export->build($user, $filters);

        $fontDirectory = resource_path('fonts/thsarabunnew');
        $tempDirectory = storage_path('app/private/mpdf');
        File::ensureDirectoryExists($tempDirectory, 0750, true);
        $defaultFontDirectories = (new ConfigVariables)->getDefaults()['fontDir'];
        $defaultFontData = (new FontVariables)->getDefaults()['fontdata'];

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'orientation' => 'P',
            'margin_left' => 20,
            'margin_right' => 18,
            'margin_top' => 14,
            'margin_bottom' => 14,
            'tempDir' => $tempDirectory,
            'fontDir' => [...$defaultFontDirectories, $fontDirectory],
            'fontdata' => $defaultFontData + [
                'thsarabunnew' => [
                    'R' => 'THSarabunNew.ttf',
                    'B' => 'THSarabunNew Bold.ttf',
                    'I' => 'THSarabunNew Italic.ttf',
                    'BI' => 'THSarabunNew BoldItalic.ttf',
                    'useOTL' => 0,
                    'useKPP' => 0,
                ],
            ],
            'default_font' => 'thsarabunnew',
            'default_font_size' => 15,
            'useDictionaryLBR' => false,
        ]);

        $mpdf->SetTitle('กศน. 4 - เอกสารบันทึกผลการพัฒนาคุณภาพผู้เรียน');
        $mpdf->SetAuthor('SDL School');
        $mpdf->showImageErrors = false;
        $mpdf->shrink_tables_to_fit = 0;
        $mpdf->keep_table_proportions = true;
        $mpdf->packTableData = false;

        $mpdf->WriteHTML(view('pdf.ksn4', $selection)->render());
        $content = $mpdf->Output('', Destination::STRING_RETURN);
        $filename = $this->filename($selection);
        $disposition = $request->query('disposition') === 'attachment' ? 'attachment' : 'inline';

        return response($content, 200, [
            ...$this->privateHeaders(),
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "{$disposition}; filename=\"{$filename}\"",
            'Content-Length' => (string) strlen($content),
        ]);
    }

    private function resolveUser(Request $request): User
    {
        $user = $request->user() ?? $request->user('sanctum');
        if ($user !== null) {
            abort_if($user->disabled_at !== null, 401, 'บัญชีนี้ไม่ได้รับอนุญาตให้ใช้งาน');

            return $user;
        }

        abort_unless($this->verifySignature($request), 401, 'Unauthenticated.');
        $userId = (int) $request->query('user_id');
        $user = User::query()->whereNull('disabled_at')->find($userId);
        abort_if($user === null, 401, 'Unauthenticated.');

        return $user;
    }

    private function verifySignature(Request $request): bool
    {
        foreach ($request->query() as $value) {
            if (! is_scalar($value) && $value !== null) {
                return false;
            }
        }

        $signature = (string) $request->query('signature');
        $expires = (int) $request->query('expires');
        if ($signature === '' || $expires < now()->timestamp) {
            return false;
        }

        $expected = $this->signatureFor($request->query());

        return hash_equals($expected, $signature);
    }

    /** @param array<string, mixed> $query */
    private function signedPayload(array $query): array
    {
        $payload = [];
        foreach (['mode', 'term', 'level', 'group', 'subject_code', 'layout', 'include_scores', 'disposition', 'user_id', 'district_id', 'expires', 'openExternalBrowser'] as $key) {
            if (isset($query[$key]) && (string) $query[$key] !== '') {
                $payload[$key] = (string) $query[$key];
            }
        }
        ksort($payload);

        return $payload;
    }

    /** @param array<string, mixed> $query */
    private function signatureFor(array $query): string
    {
        return hash_hmac(
            'sha256',
            'ksn4:v1:'.http_build_query($this->signedPayload($query)),
            (string) config('app.key'),
        );
    }

    /** @param array<string, mixed> $query */
    private function documentUrl(Request $request, array $query): string
    {
        $basePath = ApplicationBasePath::resolve($request);

        return "{$basePath}/learning/scores/ksn4/pdf?".http_build_query($query);
    }

    private function resolveDistrict(Request $request, User $user): void
    {
        $requestedDistrict = $request->header('X-District-Id') ?: $request->query('district_id');
        abort_if(is_array($requestedDistrict), 422, 'รหัสอำเภอไม่ถูกต้อง');
        if ($user->role === 'super_admin') {
            abort_if(blank($requestedDistrict), 422, 'กรุณาเลือกอำเภอก่อนเรียกดูข้อมูล');
            $districtId = filter_var($requestedDistrict, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            abort_unless($districtId, 422, 'รหัสอำเภอไม่ถูกต้อง');
        } else {
            abort_unless($user->district_id, 403, 'บัญชีนี้ยังไม่ได้กำหนดอำเภอ');
            $districtId = (int) $user->district_id;
            if (filled($requestedDistrict) && (int) $requestedDistrict !== $districtId) {
                abort(403, 'ไม่สามารถเข้าถึงข้อมูลของอำเภออื่นได้');
            }
        }

        $isActive = District::query()
            ->whereKey($districtId)
            ->where('is_active', true)
            ->exists();
        abort_unless($isActive, 404, 'ไม่พบอำเภอที่เปิดใช้งาน');

        $request->attributes->set('district_id', (int) $districtId);
        $user->setRelation('selectedDistrictContext', (int) $districtId);
        app(StudentIdentityGuard::class)->assertUnambiguous($user);
    }

    /** @return array{mode: string, term: ?string, level: int, group: ?string, subject_code: ?string, layout: string, include_scores: bool} */
    private function filters(Request $request): array
    {
        $validated = $request->validate([
            'mode' => ['required', Rule::in(['subject', 'group_all'])],
            'term' => ['nullable', 'string', 'max:20'],
            'level' => ['required', 'integer', Rule::in([1, 2, 3])],
            'group' => ['nullable', 'string', 'max:120', 'required_if:mode,group_all'],
            'subject_code' => ['nullable', 'string', 'max:32', 'required_if:mode,subject'],
            'layout' => ['nullable', Rule::in(['full', 'compact'])],
            'include_scores' => ['nullable', Rule::in(['0', '1', 0, 1, true, false, 'true', 'false'])],
            'disposition' => ['nullable', Rule::in(['inline', 'attachment'])],
        ]);

        $rawIncludeScores = $validated['include_scores'] ?? true;
        $includeScores = ! in_array($rawIncludeScores, ['0', 0, false, 'false'], true);

        return [
            'mode' => (string) $validated['mode'],
            'term' => isset($validated['term']) && trim((string) $validated['term']) !== '' ? trim((string) $validated['term']) : null,
            'level' => (int) $validated['level'],
            'group' => isset($validated['group']) && trim((string) $validated['group']) !== '' ? trim((string) $validated['group']) : null,
            'subject_code' => isset($validated['subject_code']) && trim((string) $validated['subject_code']) !== '' ? trim((string) $validated['subject_code']) : null,
            'layout' => (string) ($validated['layout'] ?? 'full'),
            'include_scores' => $includeScores,
        ];
    }

    /** @return array<string, string> */
    private function privateHeaders(): array
    {
        return [
            'Cache-Control' => 'private, no-store, no-cache, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ];
    }

    /** @param array<string, mixed> $selection */
    private function filename(array $selection): string
    {
        $level = (int) ($selection['level'] ?? 0);
        $termSlug = preg_replace('/[^0-9]+/', '-', (string) ($selection['term'] ?? '')) ?: 'term';
        $termSlug = trim($termSlug, '-');
        $mode = $selection['mode'] === 'group_all' ? 'group-all' : 'subject';
        $count = (int) ($selection['booklet_count'] ?? 1);

        return "ksn4-level{$level}-{$termSlug}-{$mode}-{$count}.pdf";
    }
}
