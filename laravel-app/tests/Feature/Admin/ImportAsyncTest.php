<?php

namespace Tests\Feature\Admin;

use App\Jobs\ProcessLegacyZipImport;
use App\Jobs\RunLegacyImportQueueOnce;
use App\Models\District;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use ZipArchive;

final class ImportAsyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_deferred_kicker_processes_the_database_queue_without_a_background_process(): void
    {
        Storage::fake('local');
        Cache::clear();
        config()->set('system_data.enabled', true);
        config()->set('system_data.write_enabled', true);
        config()->set('system_data.import_queue_connection', 'database');
        config()->set('system_data.import_autostart_connection', 'deferred');
        $district = District::create(['name' => 'อำเภอทดสอบ', 'code' => 'deferred-import']);
        $user = User::factory()->create(['role' => 'admin', 'district_id' => $district->id]);
        Sanctum::actingAs($user);

        $source = tempnam(sys_get_temp_dir(), 'sena-deferred-import-');
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($source, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
        $zip->addFromString('1/student.dbf', 'invalid-dbf-fixture');
        $zip->close();

        // Run after-response callbacks immediately in this test. The invalid
        // DBF proves that the queued import job was actually picked up, ran,
        // reported a terminal state and cleaned its staging archive.
        $this->withoutDefer();

        try {
            $response = $this->post('/api/v1/admin/imports', [
                'archive' => new UploadedFile($source, 'student-data.zip', 'application/zip', null, true),
                'academic_term' => '1/2569',
            ], ['Accept' => 'application/json'])
                ->assertAccepted()
                ->assertJsonPath('data.status', 'failed')
                ->assertJsonPath('data.progress', 100);

            $jobId = (string) $response->json('data.job_id');
            $this->assertStringContainsString('นำเข้าข้อมูลไม่สำเร็จ', (string) $response->json('data.message'));
            $this->getJson('/api/v1/admin/imports/jobs/latest')
                ->assertOk()->assertJsonPath('data.job_id', $jobId)
                ->assertJsonPath('data.status', 'failed')->assertJsonMissingPath('data.actor_id');
            $this->assertDatabaseCount('jobs', 0);
            Storage::disk('local')->assertMissing("import-queue/{$district->id}/{$jobId}.zip");
        } finally {
            @unlink($source);
        }
    }

    public function test_reload_recovers_only_the_current_actors_latest_import_in_the_selected_district(): void
    {
        Storage::fake('local');
        Bus::fake();
        config()->set('system_data.enabled', true);
        config()->set('system_data.write_enabled', true);
        $district = District::create(['name' => 'อำเภอทดสอบ', 'code' => 'resume-import']);
        $other = District::create(['name' => 'อีกอำเภอหนึ่ง', 'code' => 'other-import']);
        $owner = User::factory()->create(['role' => 'super_admin', 'district_id' => null]);
        $colleague = User::factory()->create(['role' => 'admin', 'district_id' => $district->id]);
        Sanctum::actingAs($owner);
        $headers = ['X-District-Id' => (string) $district->id];
        $otherHeaders = ['X-District-Id' => (string) $other->id];
        $latest = '/api/v1/admin/imports/jobs/latest';
        $this->getJson($latest, $headers)->assertOk()->assertJsonPath('data', null)->assertJsonPath('meta.expired', false);
        $submit = fn () => $this->post('/api/v1/admin/imports', [
            'archive' => UploadedFile::fake()->create('fixture.zip', 1, 'application/zip'),
            'academic_term' => '1/2569',
        ], [...$headers, 'Accept' => 'application/json'])->assertAccepted()->assertJsonMissingPath('data.actor_id')->json('data.job_id');

        $first = $submit();
        $job = $submit();
        $this->assertNotSame($first, $job);
        $this->getJson($latest, $headers)->assertOk()->assertJsonPath('data.job_id', $job)->assertJsonPath('data.status', 'queued');
        $this->getJson($latest, $otherHeaders)->assertOk()->assertJsonPath('data', null);
        $this->getJson("/api/v1/admin/imports/jobs/{$job}", $otherHeaders)->assertForbidden();
        Sanctum::actingAs($colleague);
        $this->getJson($latest, $headers)->assertOk()->assertJsonPath('data', null);
        $this->getJson("/api/v1/admin/imports/jobs/{$job}", $headers)->assertForbidden();
        $colleagueJob = $submit();
        $this->getJson($latest, $headers)->assertOk()->assertJsonPath('data.job_id', $colleagueJob);
        Sanctum::actingAs($owner);
        $this->getJson($latest, $headers)->assertOk()->assertJsonPath('data.job_id', $job);
        Bus::assertDispatchedTimes(ProcessLegacyZipImport::class, 3);

        $this->travel(25)->hours();
        $this->getJson($latest, $headers)->assertOk()->assertJsonPath('data', null)->assertJsonPath('meta.expired', true);
        $this->getJson("/api/v1/admin/imports/jobs/{$job}", $headers)->assertNotFound();
    }

    public function test_upload_returns_immediately_and_dispatches_import_to_queue(): void
    {
        Storage::fake('local');
        Bus::fake();
        Cache::clear();
        config()->set('system_data.enabled', true);
        config()->set('system_data.write_enabled', true);
        config()->set('system_data.import_queue_connection', 'database');
        config()->set('system_data.import_autostart_connection', 'deferred');
        $district = District::create(['name' => 'อำเภอทดสอบ', 'code' => 'async-import']);
        $user = User::factory()->create(['role' => 'admin', 'district_id' => $district->id]);
        Sanctum::actingAs($user);

        $source = tempnam(sys_get_temp_dir(), 'sena-async-import-');
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($source, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
        $zip->addFromString('1/student.dbf', 'student');
        $zip->close();

        try {
            $response = $this->post('/api/v1/admin/imports', [
                'archive' => new UploadedFile($source, 'student-data.zip', 'application/zip', null, true),
                'academic_term' => '1/2569',
            ], ['Accept' => 'application/json'])
                ->assertAccepted()
                ->assertJsonPath('data.status', 'queued');

            $jobId = (string) $response->json('data.job_id');
            Storage::disk('local')->assertExists("import-queue/{$district->id}/{$jobId}.zip");
            Bus::assertDispatched(ProcessLegacyZipImport::class, fn (ProcessLegacyZipImport $job): bool => $job->jobId === $jobId
                && $job->districtId === $district->id
                && $job->userId === $user->id
                && $job->connection === 'database'
                && $job instanceof ShouldQueue);
            Bus::assertDispatched(RunLegacyImportQueueOnce::class, fn (RunLegacyImportQueueOnce $job): bool => $job->queueConnection === 'database'
                && $job->connection === 'deferred');

            $this->getJson("/api/v1/admin/imports/jobs/{$jobId}")
                ->assertOk()
                ->assertJsonPath('data.status', 'queued')
                ->assertJsonPath('data.progress', 0)
                ->assertJsonPath('data.district_id', $district->id)
                ->assertJsonStructure(['data' => ['queued_at', 'updated_at']]);

            // Status polling has its own read limit and must not inherit the
            // old 60/minute admin bucket that caused visible HTTP 429 errors.
            for ($attempt = 0; $attempt < 65; $attempt++) {
                $this->getJson("/api/v1/admin/imports/jobs/{$jobId}")->assertOk();
            }
            Bus::assertDispatchedTimes(RunLegacyImportQueueOnce::class, 1);

            // If the first after-response callback cannot start on the host,
            // a later status poll safely kicks it again after the short lock.
            Cache::forget(ProcessLegacyZipImport::kickCacheKey($jobId));
            $this->getJson("/api/v1/admin/imports/jobs/{$jobId}")->assertOk();
            Bus::assertDispatchedTimes(RunLegacyImportQueueOnce::class, 2);
        } finally {
            @unlink($source);
        }
    }
}
