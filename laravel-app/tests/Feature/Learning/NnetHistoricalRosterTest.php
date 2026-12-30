<?php

namespace Tests\Feature\Learning;

use App\Domain\Students\Repositories\LegacyStudentRepository;
use App\Domain\Students\Repositories\StudentRepository;
use App\Models\District;
use App\Models\NnetResult;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class NnetHistoricalRosterTest extends TestCase
{
    use RefreshDatabase;

    private District $district;

    protected function setUp(): void
    {
        parent::setUp();
        $this->district = District::create(['name' => 'Synthetic district', 'code' => 'nnet-history', 'is_active' => true]);
        $batch = 'import_1700000000_NnetHistory';
        $history = DB::table('import_history')->insertGetId([
            'file_name' => 'test.zip', 'saved_file_name' => 'test.zip', 'batch_key' => $batch,
            'district_id' => $this->district->id, 'status' => 'success', 'created_at' => now(),
        ]);
        DB::table('import_batches')->insert([
            'batch_key' => $batch, 'district_id' => $this->district->id, 'import_history_id' => $history, 'created_at' => now(),
        ]);

        $db = DB::connection();
        $db->getPdo()->sqliteCreateFunction('DATABASE', static fn () => 'main');
        $db->getPdo()->sqliteCreateFunction('regexp', static fn ($pattern, $value) => preg_match('~'.$pattern.'~u', (string) $value) === 1);
        $db->getPdo()->sqliteCreateFunction('CHAR_LENGTH', static fn ($value) => mb_strlen((string) $value));
        $db->getPdo()->sqliteCreateFunction('CONCAT', static fn (...$values) => implode('', $values));
        if (! in_array('INFORMATION_SCHEMA', array_column($db->select('PRAGMA database_list'), 'name'), true)) {
            $db->statement("ATTACH DATABASE ':memory:' AS INFORMATION_SCHEMA");
        }
        $db->statement('CREATE TABLE IF NOT EXISTS INFORMATION_SCHEMA.TABLES (TABLE_SCHEMA TEXT, TABLE_NAME TEXT)');
        $prefix = "db_{$batch}_2_";
        foreach ([
            'student' => '_perf_id10 TEXT, _perf_grp TEXT, _perf_cardid TEXT, prename TEXT, name TEXT, surname TEXT, grp_code TEXT',
            'grade' => '_perf_std10 TEXT, _perf_semestry TEXT, _perf_sub TEXT, grade TEXT',
            'subject' => '_perf_sub TEXT, sub_type TEXT, sub_credit TEXT',
            'group' => '_perf_grp TEXT, grp_code TEXT, grp_name TEXT',
        ] as $type => $columns) {
            $db->statement("CREATE TABLE {$prefix}{$type} ({$columns})");
            DB::table('INFORMATION_SCHEMA.TABLES')->insert(['TABLE_SCHEMA' => 'main', 'TABLE_NAME' => $prefix.$type]);
        }
        foreach (['001', '002'] as $group) {
            DB::table($prefix.'group')->insert(['_perf_grp' => $group, 'grp_code' => $group, 'grp_name' => 'Group '.$group]);
        }
        // The repository also includes the two greatest codes in its current roster.
        // Keep both above every historical learner, including both ambiguous identities.
        foreach ([
            ['2000000001', '1111111111111', '001', '68/2'],
            ['2000000002', '2222222222222', '002', '68/2'],
            ['2000000003', '3333333333333', '001', '68/2'],
            ['2000000004', '3333333333333', '002', '68/2'],
            ['2000000005', '5555555555555', '001', '69/1'],
            ['2000000006', '6666666666666', '002', '69/1'],
        ] as [$code, $citizen, $group, $term]) {
            DB::table($prefix.'student')->insert([
                '_perf_id10' => $code, '_perf_cardid' => $citizen, '_perf_grp' => $group, 'grp_code' => $group,
                'prename' => '', 'name' => 'Synthetic', 'surname' => $code,
            ]);
            DB::table($prefix.'grade')->insert(['_perf_std10' => $code, '_perf_semestry' => $term, '_perf_sub' => 'A', 'grade' => '3']);
        }

        $this->app->instance(StudentRepository::class, new LegacyStudentRepository($db));
        Sanctum::actingAs(User::factory()->create(['role' => 'teacher', 'district_id' => $this->district->id, 'assigned_groups' => ['001']]));
    }

    private function examResult(string $citizen, array $overrides = []): NnetResult
    {
        return NnetResult::create([
            'district_id' => $this->district->id, 'academic_year' => '2568', 'round' => 2, 'education_level' => 2,
            'citizen_id' => $citizen, 'student_name' => 'Synthetic learner', 'has_score' => true, 'total_score' => 42,
            'subject_codes' => ['211'], 'subject_scores' => ['211' => 42], ...$overrides,
        ]);
    }

    public function test_teacher_can_read_but_not_change_an_older_result_for_an_assigned_learner(): void
    {
        $own = $this->examResult('1111111111111');
        $current = app(StudentRepository::class)->students([$this->district->id]);
        $this->assertSame(['2000000005', '2000000006'], array_column($current, 'code'));

        $filters = '?academic_year=2568&round=2&education_level=2&group=001';
        $this->getJson('/api/v1/nnet/records'.$filters)->assertOk()
            ->assertJsonPath('data.total', 1)->assertJsonPath('data.items.0.id', $own->id)
            ->assertJsonPath('data.items.0.total_score', 42)->assertJsonPath('data.available_years', ['2568'])
            ->assertJsonPath('data.items.0.group_name', 'Group 001')
            ->assertJsonPath('data.items.0.can_edit', false)
            ->assertJsonPath('data.items.0.citizen_id', '1-xxxx-xxxxx-xx-1');
        $this->getJson('/api/v1/nnet/summary'.$filters)->assertOk()
            ->assertJsonPath('data.scored_students', 1)->assertJsonPath('data.average_total_score', 42);
        $this->getJson('/api/v1/nnet/records/'.$own->id)->assertOk()->assertJsonPath('data.subject_scores.211', 42);
        $this->putJson('/api/v1/nnet/records/'.$own->id, ['total_score' => 99])->assertForbidden();
        $this->assertSame(42.0, $own->fresh()->total_score);
    }

    public function test_historical_results_require_unambiguous_district_level_and_group_membership_for_teachers(): void
    {
        $other = District::create(['name' => 'Other district', 'code' => 'nnet-other', 'is_active' => true]);
        $own = $this->examResult('1111111111111', ['group_code' => '002']);
        $foreignGroup = $this->examResult('2222222222222', ['group_code' => '001']);
        $ambiguous = $this->examResult('3333333333333', ['group_code' => '001']);
        $wrongLevel = $this->examResult('1111111111111', ['education_level' => 3]);
        $foreignDistrict = $this->examResult('1111111111111', ['district_id' => $other->id]);

        $this->getJson('/api/v1/nnet/records')->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.items.0.id', $own->id);
        $this->getJson('/api/v1/nnet/records?group=Group%20001')->assertOk()->assertJsonPath('data.total', 1);
        $this->getJson('/api/v1/nnet/records?group=002')->assertOk()->assertJsonPath('data.total', 0);
        $this->getJson('/api/v1/nnet/summary')->assertOk()->assertJsonPath('data.total_students', 1);
        foreach ([$foreignGroup, $ambiguous, $wrongLevel, $foreignDistrict] as $record) {
            $this->getJson('/api/v1/nnet/records/'.$record->id)->assertForbidden();
        }

        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'district_id' => $this->district->id]));
        $this->getJson('/api/v1/nnet/records')->assertOk()->assertJsonPath('data.total', 4);
        $this->getJson('/api/v1/nnet/summary')->assertOk()->assertJsonPath('data.total_students', 4);
        $this->getJson('/api/v1/nnet/records/'.$ambiguous->id)->assertOk();
        $this->getJson('/api/v1/nnet/records/'.$foreignDistrict->id)->assertForbidden();
    }

    public function test_older_and_current_scores_have_different_edit_permissions_and_zero_scores_are_preserved(): void
    {
        $this->examResult('1111111111111');
        $current = $this->examResult('5555555555555', [
            'academic_year' => '2569', 'round' => 1, 'total_score' => 0,
            'subject_codes' => null, 'subject_scores' => ['211' => 0, '212' => 30],
        ]);
        $this->getJson('/api/v1/nnet/records')->assertOk()
            ->assertJsonPath('data.available_years', ['2569', '2568'])
            ->assertJsonPath('data.total', 2);
        $this->getJson('/api/v1/nnet/records?academic_year=2569&round=1')->assertOk()
            ->assertJsonPath('data.items.0.id', $current->id)->assertJsonPath('data.items.0.can_edit', true)
            ->assertJsonPath('data.items.0.total_score', 0);
        $this->getJson('/api/v1/nnet/summary?education_level=2&academic_year=2569&round=1')->assertOk()
            ->assertJsonPath('data.subjects.0.code', '211')->assertJsonPath('data.subjects.0.average', 0)
            ->assertJsonPath('data.subjects.1.average', 30);
        $this->putJson('/api/v1/nnet/records/'.$current->id, ['total_score' => 10])->assertOk();
    }

    public function test_a_g_identifier_cannot_be_converted_to_a_different_numeric_identity(): void
    {
        DB::table('db_import_1700000000_NnetHistory_2_student')
            ->where('_perf_id10', '2000000001')->update(['_perf_cardid' => 'G111111111111']);
        $numeric = $this->examResult('0111111111111');
        $this->getJson('/api/v1/nnet/records')->assertOk()->assertJsonPath('data.total', 0);
        $this->getJson('/api/v1/nnet/summary')->assertOk()->assertJsonPath('data.total_students', 0);
        $this->getJson('/api/v1/nnet/records/'.$numeric->id)->assertForbidden();
    }

    public function test_super_admin_report_and_detail_follow_the_selected_district(): void
    {
        $other = District::create(['name' => 'Other district', 'code' => 'other-nnet', 'is_active' => true]);
        $own = $this->examResult('1111111111111');
        $foreign = $this->examResult('2222222222222', ['district_id' => $other->id]);
        Sanctum::actingAs(User::factory()->create(['role' => 'super_admin', 'district_id' => null]));
        $headers = ['X-District-Id' => (string) $this->district->id];
        $this->getJson('/api/v1/nnet/records', $headers)->assertOk()
            ->assertJsonPath('data.total', 1)->assertJsonPath('data.items.0.id', $own->id);
        $this->getJson('/api/v1/nnet/summary', $headers)->assertOk()->assertJsonPath('data.total_students', 1);
        $this->getJson('/api/v1/nnet/records/'.$foreign->id, $headers)->assertForbidden();
        $this->getJson('/api/v1/nnet/records?district_id='.$other->id, $headers)->assertUnprocessable();
        $this->getJson('/api/v1/nnet/records/'.$foreign->id, ['X-District-Id' => (string) $other->id])->assertOk();
    }
}
