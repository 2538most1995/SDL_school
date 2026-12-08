<?php

namespace Tests\Feature\Learning;

use App\Models\District;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class ImportedFinalAveragesTest extends TestCase
{
    use RefreshDatabase;

    private const PATH = '/api/v1/learning/scores/imported/final-averages';

    protected function setUp(): void
    {
        parent::setUp();

        config(['system_data.enabled' => true, 'system_data.student_enabled' => true, 'system_data.write_enabled' => false]);
        $connection = DB::connection();
        $connection->getPdo()->sqliteCreateFunction('DATABASE', static fn (): string => 'main');
        $connection->getPdo()->sqliteCreateFunction('regexp', static fn (string $pattern, mixed $value): bool => preg_match('~'.$pattern.'~u', (string) $value) === 1);
        $connection->getPdo()->sqliteCreateFunction('CHAR_LENGTH', static fn (mixed $value): int => mb_strlen((string) $value));
        $connection->getPdo()->sqliteCreateFunction('CONCAT', static fn (...$values): string => implode('', $values));
        if (! in_array('INFORMATION_SCHEMA', array_column($connection->select('PRAGMA database_list'), 'name'), true)) {
            $connection->statement("ATTACH DATABASE ':memory:' AS INFORMATION_SCHEMA");
        }
        $connection->statement('CREATE TABLE IF NOT EXISTS INFORMATION_SCHEMA.TABLES (TABLE_SCHEMA TEXT, TABLE_NAME TEXT)');
    }

    public function test_averages_use_eligible_final_scores_once_per_learner_course_level_and_term(): void
    {
        $district = District::create(['name' => 'Synthetic District', 'code' => 'final-report', 'is_active' => true]);
        $batch = $this->importBatch($district);
        $primary = $this->importLevel($batch, 1);
        $upper = $this->importLevel($batch, 3);
        $this->registrations($primary, [
            ['A', 'CORE', '69/2', '25.5', '2', '0'],
            ['A', 'CORE', '2/2569', '30.5', '3', '0'],
            ['A', 'CORE', '2/2569', '99', '4', '1'],
            ['A', 'CORE', '2/2569', '90', '1', '7'],
            ['B', 'CORE', '2/2569', '0', '0', '0'],
            ['C', 'CORE', '2/2569', '14', null, '0'],
            ['D', 'CORE', '2/2569', '92', 'ข', '0'],
            ['D', 'CORE', '2/2569', '89', 'ขาดสอบ', '0'],
            ['E', 'CORE', '2/2569', '95', 'ม', '0'],
            ['E', 'CORE', '2/2569', '97', 'มส', '0'],
            ['F', 'CORE', '2/2569', null, '3', '0'],
            ['F', 'CORE', '2/2569', '', '3', '0'],
            ['F', 'CORE', '2/2569', 'wrong', '3', '0'],
            ['G', 'CORE', '2/2569', '101', '3', '0'],
            ['G', 'CORE', '2/2569', '-1', '3', '0'],
            ['H', 'CORE', '2/2569', '100', '4', '1'],
            ['H', 'CORE', '2/2569', '30', '1', '7'],
            ['MISSING-ROSTER', 'CORE', '2/2569', '88', '4', '0'],
            ['A', 'ELECT', '๒-๒๕๖๙', '18.25', '2', '0'],
            ['B', 'ELECT', '2/2569', '21', '3', '0'],
            ['C', 'ELECT', '2/2569', '100', '4', '1'],
            ['A', 'CORE', '69/1', '25', '3', '0'],
            ['B', 'UNCATALOGUED', '69/1', '15', '2', '0'],
        ]);
        $this->registrations($upper, [['A', 'CORE', '2/2569', '35', '4', '0']]);
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'district_id' => $district->id]));

        $current = $this->getJson(self::PATH)
            ->assertOk()
            ->assertJsonPath('data.terms', ['2/2569', '1/2569'])
            ->assertJsonPath('data.selected_term', '2/2569')
            ->assertJsonCount(3, 'data.rows');
        $indexed = collect($current->json('data.rows'))->keyBy(static fn (array $row): string => $row['level'].'|'.$row['subject_code']);
        $this->assertSame('วิชาบังคับทดสอบ', $indexed['1|CORE']['subject_name']);
        $this->assertSame('compulsory', $indexed['1|CORE']['subject_type']);
        $this->assertSame(3, $indexed['1|CORE']['exam_count']);
        $this->assertEquals(14.83, $indexed['1|CORE']['average_final_score']);
        $this->assertSame('elective', $indexed['1|ELECT']['subject_type']);
        $this->assertSame(2, $indexed['1|ELECT']['exam_count']);
        $this->assertEquals(19.63, $indexed['1|ELECT']['average_final_score']);
        $this->assertSame(1, $indexed['3|CORE']['exam_count']);
        $this->assertEquals(35, $indexed['3|CORE']['average_final_score']);
        $current->assertJsonMissingPath('data.rows.0.student_code');
        $current->assertJsonMissingPath('data.rows.0.full_name');

        $this->getJson(self::PATH.'?term=1/2569')
            ->assertOk()
            ->assertJsonCount(2, 'data.rows')
            ->assertJsonPath('data.rows.0.term', '1/2569')
            ->assertJsonPath('data.rows.0.exam_count', 1)
            ->assertJsonPath('data.rows.0.average_final_score', 25)
            ->assertJsonPath('data.rows.1.subject_code', 'UNCATALOGUED')
            ->assertJsonPath('data.rows.1.subject_type', null);
        $this->getJson(self::PATH.'?term=all&subject_type=compulsory&level=1')
            ->assertOk()
            ->assertJsonPath('data.selected_term', null)
            ->assertJsonCount(2, 'data.rows')
            ->assertJsonPath('data.rows.0.term', '2/2569')
            ->assertJsonPath('data.rows.1.term', '1/2569');
        $this->getJson(self::PATH.'?term=all&subject_type=elective')
            ->assertOk()
            ->assertJsonCount(1, 'data.rows')
            ->assertJsonPath('data.rows.0.subject_code', 'ELECT');
        $this->getJson(self::PATH.'?term=1/2569&subject_type=elective')->assertOk()->assertJsonCount(0, 'data.rows');
        $this->getJson(self::PATH.'?subject_type=transfer')->assertUnprocessable();
        $this->getJson(self::PATH.'?level=4')->assertUnprocessable();
    }

    public function test_final_averages_enforce_staff_role_district_and_assigned_groups(): void
    {
        $local = District::create(['name' => 'Local Synthetic District', 'code' => 'final-local', 'is_active' => true]);
        $other = District::create(['name' => 'Other Synthetic District', 'code' => 'final-other', 'is_active' => true]);
        $oldLevel = $this->importLevel($this->importBatch($local, '2026-10-01 00:00:00'), 1);
        $localLevel = $this->importLevel($this->importBatch($local, '2026-11-01 00:00:00'), 1);
        $failedLevel = $this->importLevel($this->importBatch($local, '2026-12-01 00:00:00', 'failed'), 1);
        $otherLevel = $this->importLevel($this->importBatch($other, '2026-11-01 00:00:00'), 1);
        $this->registrations($oldLevel, [['A', 'CORE', '2/2569', '70', '3', '0']]);
        $this->registrations($localLevel, [['A', 'CORE', '2/2569', '10', '3', '0'], ['B', 'CORE', '2/2569', '30', '4', '0']]);
        $this->registrations($failedLevel, [['A', 'CORE', '2/2569', '80', '3', '0']]);
        $this->registrations($otherLevel, [['A', 'CORE', '2/2569', '90', '4', '0']]);
        DB::table($localLevel.'student')->where('_perf_id10', 'B')->update(['_perf_grp' => '02', 'grp_code' => '02']);

        $this->getJson(self::PATH)->assertUnauthorized();
        Sanctum::actingAs(User::factory()->create(['role' => 'student', 'district_id' => $local->id, 'student_code' => 'A']));
        $this->getJson(self::PATH)->assertForbidden();

        Sanctum::actingAs(User::factory()->create(['role' => 'teacher', 'district_id' => $local->id, 'assigned_groups' => ['กลุ่มหนึ่ง']]));
        $this->getJson(self::PATH)
            ->assertOk()
            ->assertJsonCount(1, 'data.rows')
            ->assertJsonPath('data.rows.0.exam_count', 1)
            ->assertJsonPath('data.rows.0.average_final_score', 10);
        $this->getJson(self::PATH.'?group=02')->assertOk()->assertJsonCount(0, 'data.rows');
        $this->getJson(self::PATH, ['X-District-Id' => (string) $other->id])->assertForbidden();

        Sanctum::actingAs(User::factory()->create(['role' => 'teacher', 'district_id' => $local->id, 'assigned_groups' => []]));
        $this->getJson(self::PATH)->assertOk()->assertJsonCount(0, 'data.rows');

        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'district_id' => $local->id]));
        $this->getJson(self::PATH)
            ->assertOk()
            ->assertJsonPath('data.rows.0.exam_count', 2)
            ->assertJsonPath('data.rows.0.average_final_score', 20);
        $this->getJson(self::PATH.'?group=02')->assertOk()->assertJsonPath('data.rows.0.average_final_score', 30);
        $this->getJson(self::PATH, ['X-District-Id' => (string) $other->id])->assertForbidden();

        Sanctum::actingAs(User::factory()->create(['role' => 'super_admin', 'district_id' => null]));
        $this->getJson(self::PATH)->assertUnprocessable();
        $this->getJson(self::PATH, ['X-District-Id' => (string) $other->id])
            ->assertOk()
            ->assertJsonPath('data.rows.0.exam_count', 1)
            ->assertJsonPath('data.rows.0.average_final_score', 90);
    }

    private function importBatch(District $district, string $createdAt = '2026-11-01 00:00:00', string $status = 'success'): string
    {
        $batch = 'import_1700000300_'.bin2hex(random_bytes(5));
        $history = DB::table('import_history')->insertGetId([
            'file_name' => 'synthetic.zip',
            'saved_file_name' => 'synthetic.zip',
            'batch_key' => $batch,
            'district_id' => $district->id,
            'status' => $status,
            'created_at' => $createdAt,
        ]);
        DB::table('import_batches')->insert([
            'batch_key' => $batch,
            'district_id' => $district->id,
            'import_history_id' => $history,
            'created_at' => $createdAt,
        ]);

        return $batch;
    }

    private function importLevel(string $batch, int $level): string
    {
        $prefix = "db_{$batch}_{$level}_";
        Schema::create($prefix.'student', static function (Blueprint $table): void {
            $table->id('_id');
            $table->string('_perf_id10');
            $table->string('_perf_grp');
            $table->string('grp_code');
            $table->string('prename')->default('');
            $table->string('name')->default('Synthetic');
            $table->string('surname')->default('Learner');
        });
        Schema::create($prefix.'grade', static function (Blueprint $table): void {
            $table->id('_id');
            $table->string('_perf_std10');
            $table->string('_perf_sub');
            $table->string('_perf_semestry');
            $table->string('final')->nullable();
            $table->string('grade')->nullable();
            $table->string('typ_code')->nullable();
            $table->index(['_perf_std10', '_perf_semestry', '_perf_sub'], 'idx_'.$table->getTable());
        });
        Schema::create($prefix.'subject', static function (Blueprint $table): void {
            $table->string('_perf_sub');
            $table->string('sub_name');
            $table->string('sub_type');
            $table->string('sub_credit')->default('3');
        });
        Schema::create($prefix.'group', static function (Blueprint $table): void {
            $table->string('_perf_grp');
            $table->string('grp_name');
        });
        foreach (['student', 'grade', 'subject', 'group'] as $name) {
            DB::table('INFORMATION_SCHEMA.TABLES')->insert(['TABLE_SCHEMA' => 'main', 'TABLE_NAME' => $prefix.$name]);
        }
        DB::table($prefix.'student')->insert(array_map(
            static fn (string $code): array => ['_perf_id10' => $code, '_perf_grp' => '01', 'grp_code' => '01'],
            range('A', 'H'),
        ));
        DB::table($prefix.'subject')->insert([
            ['_perf_sub' => 'CORE', 'sub_name' => 'วิชาบังคับทดสอบ', 'sub_type' => '1'],
            ['_perf_sub' => 'ELECT', 'sub_name' => 'วิชาเลือกทดสอบ', 'sub_type' => '2'],
        ]);
        DB::table($prefix.'group')->insert([
            ['_perf_grp' => '01', 'grp_name' => 'กลุ่มหนึ่ง'],
            ['_perf_grp' => '02', 'grp_name' => 'กลุ่มสอง'],
        ]);

        return $prefix;
    }

    /** @param list<array{string, string, string, ?string, ?string, string}> $rows */
    private function registrations(string $prefix, array $rows): void
    {
        DB::table($prefix.'grade')->insert(array_map(
            static fn (array $row): array => array_combine(['_perf_std10', '_perf_sub', '_perf_semestry', 'final', 'grade', 'typ_code'], $row),
            $rows,
        ));
    }
}
