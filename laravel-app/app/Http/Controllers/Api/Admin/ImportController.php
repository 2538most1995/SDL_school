<?php

namespace App\Http\Controllers\Api\Admin;

use App\Domain\Imports\DemoImportRegistry;
use App\Domain\Learning\DemoQueryRules;
use App\Domain\Learning\DemoResponseMeta;
use App\Http\Controllers\Controller;
use App\Jobs\ProcessLegacyZipImport;
use App\Jobs\RunLegacyImportQueueOnce;
use App\Services\Legacy\LearningTransferService;
use App\Services\Legacy\LegacyPortalReadService;
use App\Services\Legacy\LegacyZipImportService;
use App\Support\DbfWriteException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class ImportController extends Controller
{
    public function __invoke(Request $request, DemoImportRegistry $registry, LegacyPortalReadService $legacy): JsonResponse
    {
        return $this->index($request, $registry, $legacy);
    }

    public function index(Request $request, DemoImportRegistry $registry, LegacyPortalReadService $legacy): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['nullable', 'string', Rule::in(['validated', 'active', 'archived', 'failed'])],
            'search' => DemoQueryRules::search(),
        ]);

        $items = config('system_data.enabled')
            ? $legacy->imports((int) $request->attributes->get('district_id'), $filters['status'] ?? null, $filters['search'] ?? null)
            : $registry->batches($filters['status'] ?? null, $filters['search'] ?? null);
        $writeEnabled = (bool) config('system_data.enabled') && (bool) config('system_data.write_enabled');

        return response()->json([
            'data' => $items,
            'meta' => [
                ...(config('system_data.enabled')
                    ? ['mode' => 'production', 'source' => 'system_database', 'read_only' => ! $writeEnabled, 'pagination' => ['page' => 1, 'per_page' => count($items), 'total' => count($items), 'last_page' => 1], 'filters' => $filters]
                    : DemoResponseMeta::collection(count($items), $filters)),
                'system_database_connected' => (bool) config('system_data.enabled'),
                'write_operations_enabled' => $writeEnabled,
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless((bool) config('system_data.enabled') && (bool) config('system_data.write_enabled'), 503, 'ระบบนำเข้าข้อมูลจริงยังไม่เปิดใช้งาน');

        try {
            $archive = $request->file('archive');
            if (! $archive || ! $archive->isValid()) {
                return response()->json(['message' => 'กรุณาเลือกไฟล์ ZIP ที่ถูกต้อง หรือไฟล์มีขนาดเกินขีดจำกัดที่เซิร์ฟเวอร์ตั้งไว้'], 422);
            }

            $ext = strtolower($archive->getClientOriginalExtension());
            if ($ext !== 'zip') {
                return response()->json(['message' => 'ระบบรองรับเฉพาะไฟล์นามสกุล .zip เท่านั้น'], 422);
            }

            $validated = $request->validate([
                'archive' => ['required', 'file', 'max:92160'],
                'academic_term' => ['required', 'string', 'max:20', 'regex:/^(?:[12]\/25\d{2}|25\d{2}\/[12])$/'],
            ], [
                'archive.required' => 'กรุณาเลือกไฟล์ ZIP',
                'archive.max' => 'ไฟล์มีขนาดใหญ่เกินกำหนด (สูงสุด 90 MB)',
                'academic_term.required' => 'กรุณาระบุภาคเรียน',
                'academic_term.regex' => 'กรุณาระบุภาคเรียน เช่น 1/2569',
            ]);

            $districtId = (int) $request->attributes->get('district_id');
            $userId = (int) $request->user()->id;
            $jobId = (string) Str::uuid();
            $stagingPath = $archive->storeAs("import-queue/{$districtId}", $jobId.'.zip', 'local');
            abort_if($stagingPath === false, 500, 'ไม่สามารถบันทึกไฟล์รอนำเข้าในพื้นที่ดิสก์ได้');
            $status = [
                'job_id' => $jobId,
                'district_id' => $districtId,
                'status' => 'queued',
                'message' => 'รับไฟล์แล้วและกำลังเริ่มนำเข้าข้อมูล',
                'progress' => 0,
                'queued_at' => now()->toIso8601String(),
                'updated_at' => now()->toIso8601String(),
            ];
            Cache::put(ProcessLegacyZipImport::cacheKey($jobId), [...$status, 'actor_id' => $userId], now()->addDay());
            // Only a new submission may change this pointer. An older worker may finish later.
            // Keep the ID longer than the status so a reload can explain an expired result.
            Cache::put(ProcessLegacyZipImport::latestKey($districtId, $userId), $jobId, now()->addDays(2));

            $this->ensureJobsQueueTablesExist();

            $queueConnection = (string) config('system_data.import_queue_connection', 'database');
            try {
                ProcessLegacyZipImport::dispatch(
                    $jobId,
                    $stagingPath,
                    basename($archive->getClientOriginalName()),
                    (string) $validated['academic_term'],
                    $districtId,
                    $userId,
                    $request->ip(),
                )->onConnection($queueConnection);
            } catch (Throwable $dispatchError) {
                Log::warning('Queue dispatch failed, running import inline: '.$dispatchError->getMessage());
                ProcessLegacyZipImport::dispatchSync(
                    $jobId,
                    $stagingPath,
                    basename($archive->getClientOriginalName()),
                    (string) $validated['academic_term'],
                    $districtId,
                    $userId,
                    $request->ip(),
                );
            }

            $this->kickImportQueue($jobId, $queueConnection);
            $status = Cache::get(ProcessLegacyZipImport::cacheKey($jobId), $status);
            unset($status['actor_id']);

            return response()->json(['data' => $status, 'meta' => [
                'source' => 'system_database',
                'read_only' => false,
            ]], 202);
        } catch (ValidationException $e) {
            $firstError = collect($e->errors())->flatten()->first() ?? 'ข้อมูลที่ส่งมาไม่ถูกต้อง';

            return response()->json(['message' => $firstError, 'errors' => $e->errors()], 422);
        } catch (Throwable $e) {
            Log::error('Import store error: '.$e->getMessage(), ['exception' => $e]);

            return response()->json(['message' => 'เกิดข้อผิดพลาดระหว่างเตรียมนำเข้าข้อมูล กรุณาลองใหม่หรือติดต่อผู้ดูแลระบบ'], 500);
        }
    }

    public function latest(Request $request): JsonResponse
    {
        $key = ProcessLegacyZipImport::latestKey((int) $request->attributes->get('district_id'), (int) $request->user()->id);
        $job = config('system_data.enabled') ? Cache::get($key) : null;
        $status = is_string($job) ? $this->readJob($request, $job) : null;

        return response()->json(['data' => $status, 'meta' => [
            'expired' => $job !== null && $status === null,
        ]])->header('Cache-Control', 'private, no-store');
    }

    /** @return array<string, mixed>|null */
    private function readJob(Request $request, string $job): ?array
    {
        abort_unless(config('system_data.enabled') && Str::isUuid($job), 404);
        $status = Cache::get(ProcessLegacyZipImport::cacheKey($job));
        if (! is_array($status)) {
            return null;
        }
        abort_unless((int) ($status['district_id'] ?? 0) === (int) $request->attributes->get('district_id'), 403);
        abort_unless((int) ($status['actor_id'] ?? 0) === (int) $request->user()->id, 403);
        unset($status['actor_id']);

        return $status;
    }

    public function status(Request $request, string $job): JsonResponse
    {
        $status = $this->readJob($request, $job);
        abort_if($status === null, 404, 'ไม่พบสถานะงานนำเข้า');
        if (($status['status'] ?? null) === 'queued') {
            $this->kickImportQueue($job, (string) config('system_data.import_queue_connection', 'database'));
        }

        return response()->json(['data' => $status, 'meta' => [
            'source' => 'system_database',
            'read_only' => false,
        ]])->header('Cache-Control', 'private, no-store');
    }

    public function export(Request $request, string $batch, LearningTransferService $transfer): StreamedResponse
    {
        $options = $request->validate(['format' => ['sometimes', Rule::in(['sdl', 'itw'])], 'scores' => ['sometimes', Rule::in(['imported', 'scorebooks'])]]);
        $itw = ($options['format'] ?? 'sdl') === 'itw';
        abort_unless((bool) config('system_data.enabled'), 503, 'ระบบส่งออกข้อมูลจริงยังไม่เปิดใช้งาน');
        abort_unless(preg_match('/^import_\d{10}_[A-Za-z0-9]+$/D', $batch) === 1, 404);
        $districtId = (int) $request->attributes->get('district_id');
        $registered = DB::table('import_batches as batches')
            ->join('import_history as history', function ($join): void {
                $join->on('history.id', '=', 'batches.import_history_id')
                    ->on('history.district_id', '=', 'batches.district_id')
                    ->on('history.batch_key', '=', 'batches.batch_key');
            })
            ->where('batches.district_id', $districtId)
            ->where('batches.batch_key', $batch)
            ->where('history.status', 'success')
            ->exists();
        abort_unless($registered, 404, 'ไม่พบชุดข้อมูลที่นำเข้าสำเร็จในอำเภอที่เลือก');

        $root = realpath((string) config('system_data.zip_root'));
        $path = $root === false ? false : $root.DIRECTORY_SEPARATOR.$batch.'.zip';
        abort_unless($path !== false && ! is_link($path) && realpath($path) === $path && is_file($path) && is_readable($path), 404,
            'ไม่พบไฟล์ ZIP ต้นฉบับของชุดนี้ กรุณาใช้ไฟล์ต้นฉบับจาก ITW เพื่อนำเข้าบนเครื่องใหม่');

        // Open before streaming so replacement/deletion cannot remove the file
        // between authorization and the response callback on Unix hosts.
        $stream = @fopen($path, 'rb');
        abort_if($stream === false, 404, 'ไม่สามารถเปิดไฟล์ ZIP ต้นฉบับได้ กรุณาลองใหม่');

        try {
            $exportPath = $transfer->create($stream, $districtId, $batch, $itw, ($options['scores'] ?? 'imported') === 'scorebooks');
        } catch (DbfWriteException $exception) {
            abort(422, $exception->getMessage());
        } catch (Throwable $exception) {
            report($exception);
            abort(503, 'ไม่สามารถเตรียม ZIP รวมทะเบียนและคะแนนได้ กรุณาตรวจโครงสร้างฐานข้อมูลและพื้นที่ว่าง หรือติดต่อผู้ดูแลระบบ');
        } finally {
            fclose($stream);
        }
        $stream = @fopen($exportPath, 'rb');
        if ($stream === false) {
            @unlink($exportPath);
            @rmdir(dirname($exportPath));
            abort(503, 'ไม่สามารถเปิดไฟล์ส่งออกได้ กรุณาลองใหม่');
        }

        try {
            DB::table('audit_logs')->insert([
                'user_id' => (int) $request->user()->id,
                'district_id' => $districtId,
                'event' => 'admin.import.exported',
                'auditable_type' => 'system_import_batch',
                'auditable_id' => null,
                'ip_address' => $request->ip(),
                'after' => json_encode(['batch_key' => $batch, 'format' => $itw ? 'itw' : 'sdl'], JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);
        } catch (Throwable $exception) {
            report($exception);
        }

        return response()->streamDownload(static function () use ($stream, $exportPath): void {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
                @unlink($exportPath);
                @rmdir(dirname($exportPath));
            }
        }, ($itw ? 'itw-' : '').'district-'.$districtId.'-'.$batch.'.zip', [
            'Content-Type' => 'application/zip',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Request $request, string $batch, LegacyZipImportService $importer): JsonResponse
    {
        abort_unless((bool) config('system_data.enabled') && (bool) config('system_data.write_enabled'), 503, 'ระบบลบข้อมูลจริงยังไม่เปิดใช้งาน');
        $districtId = (int) $request->attributes->get('district_id');

        try {
            $result = $importer->deleteDistrictBatch($districtId, $batch);
        } catch (InvalidArgumentException $exception) {
            abort(404, $exception->getMessage());
        }

        try {
            DB::table('audit_logs')->insert([
                'user_id' => (int) $request->user()->id,
                'district_id' => $districtId,
                'event' => 'admin.import.deleted',
                'auditable_type' => 'system_import_batch',
                'auditable_id' => null,
                'ip_address' => $request->ip(),
                'before' => json_encode(['batch_key' => $batch], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'after' => json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);
        } catch (Throwable $exception) {
            report($exception);
        }

        return response()->json(['data' => ['deleted' => true, ...$result], 'meta' => [
            'source' => 'system_database',
            'read_only' => false,
        ]]);
    }

    private function ensureJobsQueueTablesExist(): void
    {
        try {
            $schema = Schema::connection(config('database.default'));
            if (! $schema->hasTable('jobs')) {
                $schema->create('jobs', function (Blueprint $table): void {
                    $table->id();
                    $table->string('queue')->index();
                    $table->longText('payload');
                    $table->unsignedSmallInteger('attempts');
                    $table->unsignedInteger('reserved_at')->nullable();
                    $table->unsignedInteger('available_at');
                    $table->unsignedInteger('created_at');
                });
            }
            if (! $schema->hasTable('job_batches')) {
                $schema->create('job_batches', function (Blueprint $table): void {
                    $table->string('id')->primary();
                    $table->string('name');
                    $table->integer('total_jobs');
                    $table->integer('pending_jobs');
                    $table->integer('failed_jobs');
                    $table->longText('failed_job_ids');
                    $table->mediumText('options')->nullable();
                    $table->integer('cancelled_at')->nullable();
                    $table->integer('created_at');
                    $table->integer('finished_at')->nullable();
                });
            }
            if (! $schema->hasTable('failed_jobs')) {
                $schema->create('failed_jobs', function (Blueprint $table): void {
                    $table->id();
                    $table->string('uuid')->unique();
                    $table->string('connection');
                    $table->string('queue');
                    $table->longText('payload');
                    $table->longText('exception');
                    $table->timestamp('failed_at')->useCurrent();

                    $table->index(['connection', 'queue', 'failed_at']);
                });
            }
        } catch (Throwable) {
            // Ignore if schema checks fail or table already exists
        }
    }

    private function kickImportQueue(string $jobId, string $queueConnection): void
    {
        $kickKey = ProcessLegacyZipImport::kickCacheKey($jobId);
        if (! Cache::add($kickKey, true, now()->addSeconds(15))) {
            return;
        }

        try {
            // The deferred driver runs after the 202 response has been sent and
            // does not require proc_open or a long-running daemon. This is the
            // reliable path on Plesk/shared hosting. The OS lock in the runner
            // still prevents overlap with a scheduled queue worker.
            RunLegacyImportQueueOnce::dispatch($queueConnection)
                ->onConnection((string) config('system_data.import_autostart_connection', 'deferred'));
        } catch (Throwable $exception) {
            Cache::forget($kickKey);
            Log::warning('Unable to start deferred import worker', [
                'job_id' => $jobId,
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);
        }
    }
}
