<?php

namespace Tests\Feature\Students;

use App\Domain\Students\Models\Student;
use App\Domain\Students\Repositories\DemoStudentRepository;
use App\Domain\Students\Repositories\StudentProfileRepository;
use App\Domain\Students\Repositories\StudentRepository;
use App\Domain\Students\Repositories\TermStudentRepository;
use App\Http\Controllers\Api\Students\StudentDirectoryController;
use App\Http\Controllers\Api\Students\StudentGradesController;
use App\Http\Controllers\Api\Students\StudentKpchController;
use App\Http\Controllers\Api\Students\StudentMoralController;
use App\Http\Controllers\Api\Students\StudentReportController;
use App\Http\Controllers\Api\Students\StudentSocialProfileController;
use App\Http\Controllers\Api\Students\StudentSubjectsController;
use App\Http\Resources\Students\StudentDetailResource;
use App\Models\District;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class StudentApiTest extends TestCase
{
    use RefreshDatabase;

    private District $sena;

    protected function setUp(): void
    {
        parent::setUp();

        Route::prefix('api/v1')->middleware('auth:sanctum')->group(function (): void {
            Route::get('/students', [StudentDirectoryController::class, 'index']);
            Route::get('/students/{student}', [StudentDirectoryController::class, 'show']);
            Route::patch('/students/{student}/social', [StudentSocialProfileController::class, 'update']);
            Route::get('/students/{student}/grades', StudentGradesController::class);
            Route::get('/students/{student}/kpch', StudentKpchController::class);
            Route::get('/students/{student}/moral', StudentMoralController::class);
            Route::get('/students/{student}/subjects', StudentSubjectsController::class);
            Route::get('/reports/students/overview', [StudentReportController::class, 'overview']);
            Route::get('/reports/new-students', [StudentReportController::class, 'newStudents']);
            Route::get('/reports/graduates', [StudentReportController::class, 'graduates']);
            Route::get('/reports/expected-graduates', [StudentReportController::class, 'expectedGraduates']);
            Route::get('/reports/transfers', [StudentReportController::class, 'transfers']);
            Route::get('/reports/registered-subjects', [StudentReportController::class, 'registeredSubjects']);
            Route::get('/reports/students/registration-statistics', [StudentReportController::class, 'registrationStatistics'])
                ->middleware('role:teacher,admin,super_admin');
            Route::get('/reports/students/registration-statistics/export-data', [StudentReportController::class, 'registrationStatistics'])
                ->middleware('role:teacher,admin');
            Route::get('/reports/students/grades-above-two', [StudentReportController::class, 'gradesAboveTwo']);
            Route::get('/reports/students/exam-attendance', [StudentReportController::class, 'examAttendance']);
            Route::get('/reports/students/exam-eligible', [StudentReportController::class, 'examEligibleStudents'])
                ->middleware('role:teacher,admin,super_admin');
        });

        $this->sena = District::query()->create([
            'name' => 'อำเภอเสนา',
            'code' => 'test-sena',
            'is_active' => true,
        ]);
    }

    public function test_directory_selects_current_term_and_preserves_scope_for_historical_rosters(): void
    {
        $base = (new DemoStudentRepository)->students([1])[0];
        $makeStudent = fn (string $code, string $term, string $group = 'G-01', ?int $district = null) => new Student(...[
            ...get_object_vars($base), 'code' => $code, 'currentTerm' => $term,
            'districtId' => $district ?? $this->sena->id, 'groupCode' => $group, 'groupName' => $group,
        ]);
        $repository = \Mockery::mock(
            StudentRepository::class,
            TermStudentRepository::class,
        );
        $repository->shouldReceive('availableTerms')->with([$this->sena->id])->andReturn(['2/2568', '1/2569', '1/2568']);
        $repository->shouldReceive('studentsForTerm')->with([$this->sena->id], '1/2569')->andReturn([$makeStudent('CURRENT', '1/2569')]);
        $repository->shouldReceive('studentsForTerm')->with([$this->sena->id], '2/2568')->andReturn([
            $makeStudent('OLD01', '2/2568'), $makeStudent('OLD02', '2/2568'),
            $makeStudent('OTHER_GROUP', '2/2568', 'G-02'),
            $makeStudent('OTHER_DISTRICT', '2/2568', 'G-01', $this->sena->id + 100),
        ]);
        $repository->shouldReceive('studentsForTerm')->with([$this->sena->id], '2/2567')->andReturn([]);
        $this->app->instance(StudentRepository::class, $repository);
        Sanctum::actingAs($this->viewer('admin'));

        $this->getJson('/api/v1/students')->assertOk()
            ->assertJsonPath('data.0.code', 'CURRENT')
            ->assertJsonPath('meta.current_term', '1/2569')
            ->assertJsonPath('meta.selected_term', '1/2569')
            ->assertJsonPath('meta.filter_options.terms.0.value', '1/2569')
            ->assertJsonPath('meta.filter_options.terms.1.value', '2/2568');
        $this->getJson('/api/v1/students?term=2/2568&per_page=1&page=2&group=G-01')->assertOk()
            ->assertJsonPath('data.0.code', 'OLD02')
            ->assertJsonPath('data.0.current_term', '2/2568')
            ->assertJsonPath('meta.pagination.total', 2)
            ->assertJsonPath('meta.summary.total', 2)
            ->assertJsonCount(3, 'meta.filter_options.terms');

        $teacher = $this->viewer('teacher');
        $teacher->assigned_groups = ['G-01'];
        Sanctum::actingAs($teacher);
        $this->getJson('/api/v1/students?term=2/2568')->assertOk()
            ->assertJsonCount(2, 'data')->assertJsonPath('meta.summary.total', 2);
        $this->getJson('/api/v1/students?term=2/2568&group=G-02')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/students?term=2/2567')->assertOk()
            ->assertJsonCount(0, 'data')->assertJsonCount(3, 'meta.filter_options.terms');
        $this->getJson('/api/v1/students?term=invalid')->assertUnprocessable()->assertJsonValidationErrors('term');
        $this->getJson('/api/v1/students')->assertOk()->assertJsonPath('data.0.code', 'CURRENT');
    }

    public function test_student_detail_exposes_profile_only_within_district_and_teacher_scope(): void
    {
        Sanctum::actingAs($this->viewer('admin'));
        $this->getJson('/api/v1/students/6650100001')->assertOk()
            ->assertJsonPath('data.profile.family.father.name', 'นายบิดา ตัวอย่าง')
            ->assertJsonPath('data.profile.family.father.occupation_label', 'รับราชการ')
            ->assertJsonPath('data.profile.personal.nationality_label', 'ไทย')
            ->assertJsonPath('data.profile.personal.religion_label', 'พุทธ')
            ->assertJsonPath('data.profile.family.marital_status_label', 'อยู่ด้วยกัน')
            ->assertJsonPath('data.profile.prior_education.school', 'โรงเรียนตัวอย่าง');
        $this->getJson('/api/v1/students')->assertOk()->assertJsonMissingPath('data.0.profile');

        Sanctum::actingAs($this->viewer('teacher', groups: ['SENA-P1-A']));
        $this->getJson('/api/v1/students/6650100001')->assertOk()
            ->assertJsonPath('data.profile.family.mother.name', 'นางมารดา ตัวอย่าง');
        Sanctum::actingAs($this->viewer('teacher', groups: ['SENA-M2-A']));
        $this->getJson('/api/v1/students/6650100001')->assertNotFound()->assertJsonMissingPath('data.profile');
        $otherDistrict = District::query()->create(['name' => 'อำเภออื่น', 'code' => 'profile-other', 'is_active' => true]);
        Sanctum::actingAs($this->viewer('admin', districtId: $otherDistrict->id));
        $this->getJson('/api/v1/students/6650100001')->assertNotFound();

        $record = (new DemoStudentRepository)->students([1])[0];
        $request = Request::create('/api/v1/students/'.$record->code);
        $resource = new StudentDetailResource($record, ['family' => ['private' => 'ห้ามเปิดเผย']]);
        $this->assertArrayNotHasKey('profile', $resource->resolve($request));
    }

    public function test_prior_school_province_is_descriptive_and_unknown_codes_are_not_echoed(): void
    {
        $student = (new DemoStudentRepository)->students([1])[0];
        $repository = \Mockery::mock(StudentRepository::class, StudentProfileRepository::class);
        $repository->shouldReceive('students')->with([$this->sena->id])->andReturn([$student]);
        $repository->shouldReceive('profileFor')->andReturn(
            ['prior_education' => ['province' => '14']],
            ['prior_education' => ['province' => '99']],
            ['prior_education' => ['province' => 'พระนครศรีอยุธยา']],
        );
        $this->app->instance(StudentRepository::class, $repository);
        Sanctum::actingAs($this->viewer('admin'));
        foreach (['พระนครศรีอยุธยา', 'ยังไม่พบคำอธิบายข้อมูล', 'พระนครศรีอยุธยา'] as $label) {
            $this->getJson('/api/v1/students/'.$student->code)->assertOk()
                ->assertJsonPath('data.profile.prior_education.province_label', $label);
        }
    }

    public function test_student_endpoints_reject_guests(): void
    {
        $this->getJson('/api/v1/students')->assertUnauthorized();
    }

    public function test_admin_can_filter_and_paginate_students_inside_own_district(): void
    {
        Sanctum::actingAs($this->viewer('admin'));

        $this->getJson('/api/v1/students?level=3&per_page=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.level.id', 3)
            ->assertJsonMissingPath('data.0.status')
            ->assertJsonMissingPath('meta.filter_options.statuses')
            ->assertJsonPath('meta.pagination.total', 3)
            ->assertJsonPath('meta.summary.total', 3)
            ->assertJsonPath('meta.summary.groups', 2)
            ->assertJsonPath('meta.source', 'synthetic_canonical_dataset')
            ->assertJsonPath('meta.contains_personal_data', false)
            ->assertJsonMissingPath('data.0.citizen_id');
    }

    public function test_student_directory_defaults_to_student_code_order(): void
    {
        Sanctum::actingAs($this->viewer('admin'));

        $this->getJson('/api/v1/students?per_page=50')
            ->assertOk()
            ->assertJsonPath('data.0.code', '6650100001')
            ->assertJsonPath('data.1.code', '6650100002')
            ->assertJsonPath('data.2.code', '6650200003')
            ->assertJsonPath('data.3.code', '6650200004')
            ->assertJsonPath('data.4.code', '6650200008')
            ->assertJsonPath('data.5.code', '6650300005')
            ->assertJsonPath('data.6.code', '6650300006')
            ->assertJsonPath('data.7.code', '6650300007');

        $this->getJson('/api/v1/students?sort=code&direction=desc&per_page=50')
            ->assertOk()
            ->assertJsonPath('data.0.code', '6650300007')
            ->assertJsonPath('data.7.code', '6650100001');
    }

    public function test_super_admin_requires_an_explicit_district_context(): void
    {
        Sanctum::actingAs($this->viewer('admin'));
        $this->getJson('/api/v1/students?per_page=50')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 8);

        Sanctum::actingAs($this->viewer('super_admin', null));
        $this->getJson('/api/v1/students?per_page=50')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 0);

        Sanctum::actingAs($this->viewer('super_admin', $this->sena->id));
        $this->getJson('/api/v1/students?per_page=50')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 8);
    }

    public function test_teacher_only_sees_assigned_groups(): void
    {
        Sanctum::actingAs($this->viewer('teacher', $this->sena->id, ['SENA-M3-B']));

        $this->getJson('/api/v1/students?per_page=50')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.group.code', 'SENA-M3-B')
            ->assertJsonPath('data.1.group.code', 'SENA-M3-B')
            ->assertJsonCount(1, 'meta.filter_options.groups')
            ->assertJsonFragment(['value' => 'เสนา ม.ปลาย B', 'label' => 'เสนา ม.ปลาย B']);

        $this->getJson('/api/v1/students?level=3&group=SENA-M3-B&per_page=50')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.summary.levels', 1)
            ->assertJsonPath('meta.summary.groups', 1);

        $this->getJson('/api/v1/students/6650100001')->assertNotFound();
    }

    public function test_admin_can_filter_by_group_and_receives_complete_group_options(): void
    {
        Sanctum::actingAs($this->viewer('admin'));

        $this->getJson('/api/v1/students?group=SENA-M3-B&per_page=100')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.pagination.total', 2)
            ->assertJsonPath('meta.summary.groups', 1)
            ->assertJsonPath('data.0.group.code', 'SENA-M3-B')
            ->assertJsonFragment(['value' => 'เสนา ม.ปลาย B', 'label' => 'เสนา ม.ปลาย B']);
    }

    public function test_admin_can_filter_students_by_kpch_completion_status(): void
    {
        Sanctum::actingAs($this->viewer('admin'));

        $this->getJson('/api/v1/students?kpch_status=complete&per_page=50')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', '6650200004')
            ->assertJsonPath('data.0.academic.kpch_hours', 204)
            ->assertJsonPath('meta.pagination.total', 1)
            ->assertJsonPath('meta.applied_filters.kpch_status', 'complete');

        $this->getJson('/api/v1/students?kpch_status=incomplete&per_page=50')
            ->assertOk()
            ->assertJsonCount(7, 'data')
            ->assertJsonMissing(['code' => '6650200004'])
            ->assertJsonPath('meta.pagination.total', 7)
            ->assertJsonPath('meta.applied_filters.kpch_status', 'incomplete');
    }

    public function test_student_only_sees_own_record_and_private_identifiers_are_absent(): void
    {
        Sanctum::actingAs($this->viewer('student', $this->sena->id, [], '6650100001'));

        $this->getJson('/api/v1/students')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', '6650100001');

        $this->getJson('/api/v1/students/6650100001')
            ->assertOk()
            ->assertJsonPath('data.data_classification', 'synthetic_demo')
            ->assertJsonMissingPath('data.citizen_id');

        $this->getJson('/api/v1/students/6650100002')->assertNotFound();
    }

    public function test_academic_endpoints_return_consistent_student_scoped_payloads(): void
    {
        Sanctum::actingAs($this->viewer('admin'));

        $this->getJson('/api/v1/students/6650100001/grades?term=1/2568')
            ->assertOk()
            ->assertJsonPath('data.student.code', '6650100001')
            ->assertJsonCount(3, 'data.items')
            ->assertJsonStructure(['data' => ['summary' => [
                'gpax',
                'earned_credits',
                'compulsory_credits',
                'elective_credits',
                'graded_credits',
                'registered_subjects',
                'passed_subjects',
                'term_summaries',
            ]]])
            ->assertJsonPath('data.summary.compulsory_credits', 7)
            ->assertJsonPath('data.summary.elective_credits', 0)
            ->assertJsonCount(1, 'data.summary.term_summaries')
            ->assertJsonPath('data.summary.term_summaries.0.term', '1/2568')
            ->assertJsonPath('data.summary.term_summaries.0.gpa', 2.86)
            ->assertJsonPath('meta.term', '1/2568');

        $this->getJson('/api/v1/students/6650100001/grades')
            ->assertOk()
            ->assertJsonCount(2, 'data.summary.term_summaries')
            ->assertJsonPath('data.summary.term_summaries.0.term', '2/2568')
            ->assertJsonPath('data.summary.term_summaries.1.term', '1/2568');

        $this->getJson('/api/v1/students/6650100001/kpch')
            ->assertOk()
            ->assertJsonCount(3, 'data.items')
            ->assertJsonPath('data.summary.total_hours', 128);

        $this->getJson('/api/v1/students/6650100001/moral')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.summary.latest_result', 'ดีเยี่ยม');

        $this->getJson('/api/v1/students/6650100001/subjects?term=2/2568')
            ->assertOk()
            ->assertJsonCount(3, 'data.items');

        $this->getJson('/api/v1/students/6650100001/subjects?level=1')
            ->assertOk()
            ->assertJsonPath('data.student.level.id', 1);

        $this->getJson('/api/v1/students/6650100001/subjects?level=4')
            ->assertUnprocessable();
    }

    public function test_student_subjects_endpoint_returns_graded_credit_breakdown_and_kpch_summary(): void
    {
        Sanctum::actingAs($this->viewer('admin'));

        $this->getJson('/api/v1/students/6650100001/subjects?level=1')
            ->assertOk()
            ->assertJsonPath('data.summary.subject_count', 6)
            ->assertJsonPath('data.summary.graded_subjects', 5)
            ->assertJsonPath('data.summary.pending_subjects', 1)
            ->assertJsonPath('data.summary.passed_subjects', 5)
            ->assertJsonPath('data.summary.failed_subjects', 0)
            ->assertJsonPath('data.summary.earned_credits', 12)
            ->assertJsonPath('data.summary.compulsory_earned_credits', 10)
            ->assertJsonPath('data.summary.elective_earned_credits', 2)
            ->assertJsonPath('data.summary.compulsory_passed_subjects', 4)
            ->assertJsonPath('data.summary.elective_passed_subjects', 1)
            ->assertJsonPath('data.summary.pending_credits', 2)
            ->assertJsonPath('data.summary.compulsory_pending_credits', 0)
            ->assertJsonPath('data.summary.elective_pending_credits', 2)
            ->assertJsonPath('data.summary.projected_credits', 14)
            ->assertJsonPath('data.summary.compulsory_projected_credits', 10)
            ->assertJsonPath('data.summary.elective_projected_credits', 4)
            ->assertJsonPath('data.summary.required_credits', 48)
            ->assertJsonPath('data.summary.compulsory_required_credits', 36)
            ->assertJsonPath('data.summary.elective_required_credits', 12)
            ->assertJsonPath('data.summary.compulsory_remaining_credits', 26)
            ->assertJsonPath('data.summary.elective_remaining_credits', 10)
            ->assertJsonPath('data.summary.projected_remaining_credits', 34)
            ->assertJsonPath('data.summary.compulsory_projected_remaining_credits', 26)
            ->assertJsonPath('data.summary.elective_projected_remaining_credits', 8)
            ->assertJsonPath('data.summary.gpax', 3.17)
            ->assertJsonPath('data.kpch.summary.total_hours', 128)
            ->assertJsonPath('data.kpch.summary.target_hours', 200)
            ->assertJsonPath('data.kpch.summary.remaining_hours', 72)
            ->assertJsonPath('data.kpch.summary.activity_count', 3)
            ->assertJsonPath('data.kpch.summary.is_complete', false)
            ->assertJsonCount(3, 'data.kpch.items')
            ->assertJsonPath('data.kpch.items.0.term', '2/2568');

        // Student with transferred subject (compulsory) and failed 'มส' subject (elective).
        $this->getJson('/api/v1/students/6650200003/subjects?level=2')
            ->assertOk()
            ->assertJsonPath('data.summary.graded_subjects', 6)
            ->assertJsonPath('data.summary.passed_subjects', 5)
            ->assertJsonPath('data.summary.failed_subjects', 1)
            ->assertJsonPath('data.summary.transferred_subjects', 1)
            ->assertJsonPath('data.summary.earned_credits', 15)
            ->assertJsonPath('data.summary.compulsory_earned_credits', 13)
            ->assertJsonPath('data.summary.elective_earned_credits', 2)
            ->assertJsonPath('data.summary.required_credits', 56)
            ->assertJsonPath('data.summary.compulsory_required_credits', 40)
            ->assertJsonPath('data.summary.elective_required_credits', 16)
            ->assertJsonPath('data.kpch.summary.total_hours', 146)
            ->assertJsonPath('data.kpch.summary.is_complete', false);

        // Student who has already met the 200-hour KPCH threshold.
        $this->getJson('/api/v1/students/6650200004/subjects?level=2')
            ->assertOk()
            ->assertJsonPath('data.kpch.summary.total_hours', 204)
            ->assertJsonPath('data.kpch.summary.remaining_hours', 0)
            ->assertJsonPath('data.kpch.summary.progress_percent', 100)
            ->assertJsonPath('data.kpch.summary.is_complete', true);

        // Unauthorized teacher group and other-student requests must stay denied.
        Sanctum::actingAs($this->viewer('teacher', $this->sena->id, ['SENA-M3-B']));
        $this->getJson('/api/v1/students/6650100001/subjects?level=1')->assertNotFound();

        Sanctum::actingAs($this->viewer('student', $this->sena->id, [], '6650100001'));
        $this->getJson('/api/v1/students/6650100002/subjects?level=1')->assertNotFound();
    }

    public function test_student_subjects_deduplicate_repeated_codes_and_exclude_already_passed_pending_credits(): void
    {
        $student = (new DemoStudentRepository)->students([1])[0];
        $repository = \Mockery::mock(StudentRepository::class);
        $repository->shouldReceive('students')->with([$this->sena->id])->andReturn([$student]);
        $repository->shouldReceive('subjectsFor')->with($student)->andReturn([
            new \App\Domain\Students\Models\RegisteredSubject($student->code, 'พค11001', 'คณิตศาสตร์', 3.0, 'compulsory', '2/2569', 'registered', false, null, false),
            new \App\Domain\Students\Models\RegisteredSubject($student->code, 'สค12025', 'ประวัติศาสตร์ชาติไทย', 2.0, 'elective', '2/2569', 'registered', false, null, false),
            new \App\Domain\Students\Models\RegisteredSubject($student->code, 'พค11001', 'คณิตศาสตร์', 3.0, 'compulsory', '2/2568', 'passed', false, '3', true),
            new \App\Domain\Students\Models\RegisteredSubject($student->code, 'พค11001', 'คณิตศาสตร์', 3.0, 'compulsory', '1/2568', 'needs_improvement', false, '0', true),
            new \App\Domain\Students\Models\RegisteredSubject($student->code, 'พท11001', 'ภาษาไทย', 3.0, 'compulsory', '1/2568', 'transferred', true, null, false),
            new \App\Domain\Students\Models\RegisteredSubject($student->code, 'อช11001', 'ช่องทางการเข้าสู่อาชีพ', 2.0, 'elective', '1/2568', 'passed', false, 'ผ', true),
        ]);
        $repository->shouldReceive('kpchFor')->with($student)->andReturn([
            new \App\Domain\Students\Models\KpchActivity($student->code, 'k1', 'จิตอาสา', '1/2568', 80.0, 'activity', null),
            new \App\Domain\Students\Models\KpchActivity($student->code, 'k2', 'เทียบโอน กพช.', '2/2568', 120.0, 'transfer', null),
        ]);
        $this->app->instance(StudentRepository::class, $repository);
        Sanctum::actingAs($this->viewer('admin'));

        $this->getJson('/api/v1/students/'.$student->code.'/subjects?level=1')
            ->assertOk()
            ->assertJsonPath('data.summary.earned_credits', 8)
            ->assertJsonPath('data.summary.compulsory_earned_credits', 6)
            ->assertJsonPath('data.summary.elective_earned_credits', 2)
            ->assertJsonPath('data.summary.pending_credits', 2)
            ->assertJsonPath('data.summary.compulsory_pending_credits', 0)
            ->assertJsonPath('data.summary.elective_pending_credits', 2)
            ->assertJsonPath('data.summary.projected_credits', 10)
            ->assertJsonPath('data.summary.compulsory_projected_credits', 6)
            ->assertJsonPath('data.summary.elective_projected_credits', 4)
            ->assertJsonPath('data.summary.graded_subjects', 4)
            ->assertJsonPath('data.summary.pending_subjects', 2)
            ->assertJsonPath('data.summary.failed_subjects', 1)
            ->assertJsonPath('data.kpch.summary.total_hours', 200)
            ->assertJsonPath('data.kpch.summary.is_complete', true)
            ->assertJsonPath('data.kpch.items.0.term', '2/2568');
    }

    public function test_expected_graduates_returns_sorted_student_codes_and_pending_credit_projections(): void
    {
        $base = (new DemoStudentRepository)->students([1])[0];
        $makeStudent = fn (string $code, string $firstName): Student => new Student(...[
            ...get_object_vars($base),
            'code' => $code,
            'districtId' => $this->sena->id,
            'firstName' => $firstName,
            'level' => 1,
            'levelLabel' => 'ประถมศึกษา',
            'creditsRequired' => 48.0,
        ]);
        $studentLaterCode = $makeStudent('6811000050', 'กมลภพ');
        $studentEarlierCode = $makeStudent('6711000010', 'ธนชัย');

        $repository = \Mockery::mock(StudentRepository::class);
        $repository->shouldReceive('students')->with([$this->sena->id])->andReturn([$studentLaterCode, $studentEarlierCode]);
        $repository->shouldReceive('gradesForMany')->andReturn([
            "{$this->sena->id}|1|{$studentLaterCode->code}" => [
                new \App\Domain\Students\Models\Grade($studentLaterCode->code, 'C1', 'วิชาบังคับเดิม', 30.0, 'compulsory', '1/2569', '3.0'),
                new \App\Domain\Students\Models\Grade($studentLaterCode->code, 'E1', 'วิชาเลือกเดิม', 8.0, 'elective', '1/2569', '3.5'),
                new \App\Domain\Students\Models\Grade($studentLaterCode->code, 'C2', 'วิชาบังคับรอผล', 6.0, 'compulsory', '2/2569', null),
                new \App\Domain\Students\Models\Grade($studentLaterCode->code, 'E2', 'วิชาเลือกรอผล', 4.0, 'elective', '2/2569', null),
            ],
            "{$this->sena->id}|1|{$studentEarlierCode->code}" => [
                new \App\Domain\Students\Models\Grade($studentEarlierCode->code, 'C1', 'วิชาบังคับเดิม', 36.0, 'compulsory', '1/2569', '4.0'),
                new \App\Domain\Students\Models\Grade($studentEarlierCode->code, 'E1', 'วิชาเลือกเดิม', 10.0, 'elective', '1/2569', '3.0'),
                new \App\Domain\Students\Models\Grade($studentEarlierCode->code, 'E2', 'วิชาเลือกรอผล', 2.0, 'elective', '2/2569', null),
            ],
        ]);
        $this->app->instance(StudentRepository::class, $repository);
        Sanctum::actingAs($this->viewer('admin'));

        $this->getJson('/api/v1/reports/expected-graduates?term=2/2569')
            ->assertOk()
            ->assertJsonCount(2, 'data.rows')
            ->assertJsonPath('data.rows.0.student_id', '6711000010')
            ->assertJsonPath('data.rows.0.credits_earned', 46)
            ->assertJsonPath('data.rows.0.compulsory_earned', 36)
            ->assertJsonPath('data.rows.0.elective_earned', 10)
            ->assertJsonPath('data.rows.0.credits_pending', 2)
            ->assertJsonPath('data.rows.0.elective_pending', 2)
            ->assertJsonPath('data.rows.0.credits_projected', 48)
            ->assertJsonPath('data.rows.0.credits_required', 48)
            ->assertJsonPath('data.rows.1.student_id', '6811000050')
            ->assertJsonPath('data.rows.1.credits_earned', 38)
            ->assertJsonPath('data.rows.1.credits_pending', 10)
            ->assertJsonPath('data.rows.1.compulsory_pending', 6)
            ->assertJsonPath('data.rows.1.elective_pending', 4)
            ->assertJsonPath('data.rows.1.credits_projected', 48)
            ->assertJsonPath('data.rows.1.compulsory_projected', 36)
            ->assertJsonPath('data.rows.1.elective_projected', 12)
            ->assertJsonPath('data.rows.1.pending_subjects_count', 2);
    }

    public function test_graduates_report_returns_gpax_sorted_by_student_code(): void
    {
        Sanctum::actingAs($this->viewer('admin'));

        $this->getJson('/api/v1/reports/graduates')
            ->assertOk()
            ->assertJsonCount(1, 'data.rows')
            ->assertJsonPath('data.rows.0.student_id', '6650200004')
            ->assertJsonPath('data.rows.0.gpax', 3.64);
    }

    public function test_reports_are_computed_from_the_same_accessible_dataset(): void
    {
        Sanctum::actingAs($this->viewer('teacher', $this->sena->id, ['SENA-M3-A']));

        $this->getJson('/api/v1/reports/students/overview')
            ->assertOk()
            ->assertJsonPath('data.totals.students', 1)
            ->assertJsonPath('data.by_level.2.students', 1);

        $this->getJson('/api/v1/reports/students/grades-above-two?term=2/2568')
            ->assertOk()
            ->assertJsonCount(3, 'data.items')
            ->assertJsonStructure(['data' => ['summary' => ['success_rate']]]);

        $this->getJson('/api/v1/reports/students/exam-attendance?term=2/2568')
            ->assertOk()
            ->assertJsonCount(3, 'data.items')
            ->assertJsonStructure(['data' => ['summary' => ['unique_students', 'attendance_rate']]]);

        $this->getJson('/api/v1/reports/students/grades-above-two?term=1/2568')
            ->assertOk()
            ->assertJsonCount(3, 'data.items')
            ->assertJsonPath('data.items.0.term', '1/2568');
    }

    public function test_grade_threshold_report_filters_compulsory_and_elective_subjects(): void
    {
        Sanctum::actingAs($this->viewer('admin'));

        $compulsory = $this->getJson('/api/v1/reports/students/grades-above-two?term=2/2568&view=subject&level=3&subject_type=compulsory')
            ->assertOk()
            ->assertJsonPath('data.summary.subject_count', 1);
        $this->assertNotEmpty($compulsory->json('data.items'));
        $this->assertTrue(collect($compulsory->json('data.items'))->every(
            static fn (array $item): bool => $item['subject']['type'] === 'compulsory',
        ));

        $elective = $this->getJson('/api/v1/reports/students/grades-above-two?term=2/2568&view=subject&level=3&subject_type=elective')
            ->assertOk()
            ->assertJsonPath('data.summary.subject_count', 2);
        $this->assertNotEmpty($elective->json('data.items'));
        $this->assertTrue(collect($elective->json('data.items'))->every(
            static fn (array $item): bool => $item['subject']['type'] === 'elective',
        ));

        $this->getJson('/api/v1/reports/students/grades-above-two?term=2/2568&view=student&level=3&subject_type=elective')
            ->assertOk()
            ->assertJsonPath('data.items.0.registered_subjects', 2)
            ->assertJsonPath('data.summary.subject_count', null);

        $this->getJson('/api/v1/reports/students/grades-above-two?subject_type=required')
            ->assertUnprocessable();
    }

    public function test_expected_graduates_honours_the_selected_academic_term(): void
    {
        Sanctum::actingAs($this->viewer('admin'));

        $this->getJson('/api/v1/reports/expected-graduates?term=1/2569')
            ->assertOk()
            ->assertJsonPath('data.selected_term', '1/2569')
            ->assertJsonPath('data.total', 0)
            ->assertJsonCount(0, 'data.rows');

        $this->getJson('/api/v1/reports/expected-graduates?term=1/2569&exam_status=eligible')
            ->assertOk();
        $this->getJson('/api/v1/reports/expected-graduates?term=1/2569&exam_status=not_taken')
            ->assertUnprocessable();
    }

    public function test_every_student_report_accepts_level_and_group_filters_with_teacher_scope(): void
    {
        Sanctum::actingAs($this->viewer('teacher', $this->sena->id, ['SENA-M3-B']));

        foreach ([
            '/api/v1/reports/new-students?level=3&group=SENA-M3-B',
            '/api/v1/reports/graduates?level=3&group=SENA-M3-B',
            '/api/v1/reports/transfers?level=3&group=SENA-M3-B',
            '/api/v1/reports/registered-subjects?level=3&group=SENA-M3-B&view=student',
            '/api/v1/reports/students/grades-above-two?level=3&group=SENA-M3-B&view=student',
            '/api/v1/reports/students/exam-attendance?level=3&group=SENA-M3-B&view=student',
        ] as $url) {
            $this->getJson($url)
                ->assertOk()
                ->assertJsonMissing(['status' => 'กำลังศึกษา'])
                ->assertJsonMissing(['status' => 'พ้นสภาพ/รอตรวจสอบ']);
        }
    }

    public function test_academic_reports_support_student_view_level_group_and_subject_filters(): void
    {
        Sanctum::actingAs($this->viewer('admin'));

        $this->getJson('/api/v1/reports/registered-subjects?term=2/2568&view=student&level=3&group=SENA-M3-B')
            ->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.student.level.id', 3)
            ->assertJsonPath('data.items.0.student.group.code', 'SENA-M3-B');

        $subjectReport = $this->getJson('/api/v1/reports/students/grades-above-two?term=2/2568&view=subject&level=3&search='.urlencode('วิทยาศาสตร์'))
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.registered_students', 3)
            ->assertJsonPath('data.items.0.grade_two_or_above', 3);
        $subjectCode = (string) $subjectReport->json('data.items.0.subject.code');

        $subjectStudents = $this->getJson('/api/v1/reports/students/grades-above-two?term=2/2568&view=student&level=3&subject='.urlencode($subjectCode))
            ->assertOk()
            ->assertJsonPath('data.items.0.registered_subjects', 1)
            ->assertJsonStructure(['data' => ['items' => [[
                'student' => ['code', 'full_name', 'level', 'group'],
                'grade',
                'meets_grade_threshold',
            ]]]]);
        $subjectStudentItems = collect($subjectStudents->json('data.items'));
        $this->assertCount((int) $subjectReport->json('data.items.0.registered_students'), $subjectStudentItems);
        $this->assertTrue($subjectStudentItems->every(
            static fn (array $item): bool => ($item['meets_grade_threshold'] ?? false)
                === ($item['grade'] !== null && is_numeric($item['grade']) && (float) $item['grade'] >= 2.0),
        ));
        $this->assertSame(
            (int) $subjectReport->json('data.items.0.grade_two_or_above'),
            $subjectStudentItems->where('meets_grade_threshold', true)->count(),
        );

        $this->getJson('/api/v1/reports/students/exam-attendance?term=2/2568&view=student')
            ->assertOk()
            ->assertJsonPath('data.summary.unique_students', 8)
            ->assertJsonPath('data.summary.students_attended', 8)
            ->assertJsonPath('data.summary.students_no_attendance', 0)
            ->assertJsonPath('data.summary.students_absent', 2)
            ->assertJsonPath('data.summary.students_complete', 6);
    }

    public function test_exam_eligible_report_uses_status_tokens_and_supports_filters(): void
    {
        Sanctum::actingAs($this->viewer('admin'));

        $this->getJson('/api/v1/reports/students/exam-eligible?term=2/2568')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.selected_term', '2/2568')
            ->assertJsonPath('data.summary.total_students', 8)
            ->assertJsonPath('data.summary.eligible_students', 6)
            ->assertJsonPath('data.summary.disqualified_students', 2)
            ->assertJsonPath('data.summary.group_count', 4)
            ->assertJsonCount(6, 'data.items')
            ->assertJsonCount(4, 'data.group_statistics')
            ->assertJsonMissing(['code' => '6650200003'])
            ->assertJsonMissing(['code' => '6650200008'])
            ->assertJsonMissingPath('data.items.0.grade_value')
            ->assertJsonFragment([
                'group_name' => 'เสนา ประถม A',
                'primary_students' => 2,
                'lower_secondary_students' => 0,
                'upper_secondary_students' => 0,
                'total_students' => 2,
            ])
            ->assertJsonFragment([
                'group_name' => 'เสนา ม.ปลาย B',
                'primary_students' => 0,
                'lower_secondary_students' => 0,
                'upper_secondary_students' => 2,
                'total_students' => 2,
            ])
            ->assertJsonStructure(['data' => [
                'items' => [['student' => ['code', 'full_name', 'level', 'group'], 'term', 'exam_status']],
                'group_statistics' => [['group_name', 'primary_students', 'lower_secondary_students', 'upper_secondary_students', 'total_students']],
            ]]);

        $this->getJson('/api/v1/reports/students/exam-eligible?term=2/2568&level=3&group=SENA-M3-B&search='.rawurlencode('กัญญารัตน์'))
            ->assertOk()
            ->assertJsonPath('data.summary.total_students', 1)
            ->assertJsonPath('data.summary.eligible_students', 1)
            ->assertJsonPath('data.items.0.student.code', '6650300006')
            ->assertJsonPath('data.items.0.student.level.id', 3)
            ->assertJsonPath('data.items.0.student.group.code', 'SENA-M3-B')
            ->assertJsonPath('data.group_statistics.0.group_name', 'เสนา ม.ปลาย B')
            ->assertJsonPath('data.group_statistics.0.upper_secondary_students', 1)
            ->assertJsonPath('data.group_statistics.0.total_students', 1);
    }

    public function test_exam_eligible_report_enforces_teacher_group_scope_and_rejects_students(): void
    {
        Sanctum::actingAs($this->viewer('teacher', $this->sena->id, ['SENA-M3-B']));

        $this->getJson('/api/v1/reports/students/exam-eligible?term=2/2568')
            ->assertOk()
            ->assertJsonPath('data.summary.total_students', 2)
            ->assertJsonPath('data.summary.eligible_students', 2)
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.student.group.code', 'SENA-M3-B')
            ->assertJsonPath('data.items.1.student.group.code', 'SENA-M3-B');

        Sanctum::actingAs($this->viewer('teacher', $this->sena->id, []));
        $this->getJson('/api/v1/reports/students/exam-eligible?term=2/2568')
            ->assertOk()
            ->assertJsonPath('data.summary.total_students', 0)
            ->assertJsonPath('data.summary.eligible_students', 0)
            ->assertJsonCount(0, 'data.items');

        Sanctum::actingAs($this->viewer('student', $this->sena->id, [], '6650100001'));
        $this->getJson('/api/v1/reports/students/exam-eligible')->assertForbidden();
    }

    public function test_registered_subjects_default_to_latest_term_and_expose_all_term_options(): void
    {
        Sanctum::actingAs($this->viewer('admin'));

        $this->getJson('/api/v1/reports/registered-subjects?view=subject')
            ->assertOk()
            ->assertJsonPath('data.selected_term', '2/2568')
            ->assertJsonPath('data.terms.0', '2/2568')
            ->assertJsonFragment(['1/2568']);

        $this->getJson('/api/v1/reports/registered-subjects?term=1/2568&view=subject')
            ->assertOk()
            ->assertJsonPath('data.selected_term', '1/2568')
            ->assertJsonPath('data.terms.0', '2/2568')
            ->assertJsonFragment(['1/2568']);
    }

    public function test_registration_statistics_count_unique_registered_students_by_selected_category(): void
    {
        Sanctum::actingAs($this->viewer('admin'));

        $this->getJson('/api/v1/reports/students/registration-statistics?term=2/2568&category=level')
            ->assertOk()
            ->assertJsonPath('data.selected_category', 'level')
            ->assertJsonPath('data.selected_category_label', 'ระดับชั้น')
            ->assertJsonPath('data.selected_term', '2/2568')
            ->assertJsonPath('data.summary.registered_students', 8)
            ->assertJsonPath('data.summary.category_count', 3)
            ->assertJsonPath('data.items.0.code', '1')
            ->assertJsonPath('data.items.0.count', 2)
            ->assertJsonPath('data.items.1.code', '2')
            ->assertJsonPath('data.items.1.count', 3)
            ->assertJsonPath('data.items.2.code', '3')
            ->assertJsonPath('data.items.2.count', 3);

        $this->getJson('/api/v1/reports/students/registration-statistics?term=2/2568&category=gender')
            ->assertOk()
            ->assertJsonPath('data.summary.registered_students', 8)
            ->assertJsonFragment(['label' => 'ชาย'])
            ->assertJsonFragment(['label' => 'หญิง']);

        $this->getJson('/api/v1/reports/students/registration-statistics?term=2/2568&category=target_group&gender=1&level=3&target_group=30')
            ->assertOk()
            ->assertJsonPath('data.summary.registered_students', 1)
            ->assertJsonPath('data.items.0.label', 'เด็กออกกลางคัน')
            ->assertJsonPath('data.applied_filters.gender', '1')
            ->assertJsonPath('data.applied_filters.level', '3')
            ->assertJsonPath('data.applied_filters.target_group', '30');

        $this->getJson('/api/v1/reports/students/registration-statistics?term=2/2568&category=age')
            ->assertOk()
            ->assertJsonPath('data.selected_category_label', 'อายุ')
            ->assertJsonStructure(['data' => ['filter_options' => ['age'], 'items']]);

        $this->getJson('/api/v1/reports/students/registration-statistics?term=2/2568&category=group&group_name='.rawurlencode('เสนา ม.ปลาย B'))
            ->assertOk()
            ->assertJsonPath('data.selected_category_label', 'กลุ่มเรียน')
            ->assertJsonPath('data.summary.registered_students', 2)
            ->assertJsonPath('data.summary.category_count', 1)
            ->assertJsonPath('data.items.0.code', 'เสนา ม.ปลาย B')
            ->assertJsonPath('data.items.0.label', 'เสนา ม.ปลาย B');
    }

    public function test_registration_statistics_enforce_teacher_scope_role_and_category_validation(): void
    {
        Sanctum::actingAs($this->viewer('teacher', $this->sena->id, ['SENA-M3-B']));

        $this->getJson('/api/v1/reports/students/registration-statistics?term=2/2568&category=target_group')
            ->assertOk()
            ->assertJsonPath('data.summary.registered_students', 2);

        $this->getJson('/api/v1/reports/students/registration-statistics?term=2/2568&category=group')
            ->assertOk()
            ->assertJsonPath('data.summary.registered_students', 2)
            ->assertJsonPath('data.summary.category_count', 1)
            ->assertJsonPath('data.items.0.code', 'เสนา ม.ปลาย B');

        $this->getJson('/api/v1/reports/students/registration-statistics?category=unknown')
            ->assertUnprocessable();
        $this->getJson('/api/v1/reports/students/registration-statistics?category=nnet')
            ->assertUnprocessable();

        Sanctum::actingAs($this->viewer('student', $this->sena->id, [], '6650100001'));
        $this->getJson('/api/v1/reports/students/registration-statistics')
            ->assertForbidden();
    }

    public function test_registration_statistics_build_a_real_cross_tab_from_both_axes(): void
    {
        Sanctum::actingAs($this->viewer('admin'));

        $this->getJson('/api/v1/reports/students/registration-statistics?term=2/2568&row_categories[]=level&row_categories[]=gender&column_categories[]=group&column_categories[]=age')
            ->assertOk()
            ->assertJsonPath('data.row_categories.0.key', 'level')
            ->assertJsonPath('data.row_categories.1.key', 'gender')
            ->assertJsonPath('data.column_categories.0.key', 'group')
            ->assertJsonPath('data.column_categories.1.key', 'age')
            ->assertJsonPath('data.summary.registered_students', 8)
            ->assertJsonStructure(['data' => [
                'rows' => [['key', 'label', 'parts', 'cells', 'total']],
                'columns' => [['key', 'label', 'parts', 'total']],
                'summary' => ['row_count', 'column_count', 'non_zero_cells', 'largest_cell'],
            ]]);

        $this->getJson('/api/v1/reports/students/registration-statistics?row_categories[]=level')
            ->assertUnprocessable();
        $this->getJson('/api/v1/reports/students/registration-statistics?row_categories[]=level&row_categories[]=level&column_categories[]=group')
            ->assertUnprocessable();
        $this->getJson('/api/v1/reports/students/registration-statistics?row_categories[]=unknown&column_categories[]=group')
            ->assertUnprocessable();
    }

    public function test_registration_statistics_export_data_is_available_only_to_teacher_and_admin(): void
    {
        $this->getJson('/api/v1/reports/students/registration-statistics/export-data')
            ->assertUnauthorized();

        Sanctum::actingAs($this->viewer('teacher', $this->sena->id, ['SENA-M3-B']));
        $this->getJson('/api/v1/reports/students/registration-statistics/export-data?term=2/2568&category=target_group')
            ->assertOk()
            ->assertJsonPath('data.summary.registered_students', 2);

        Sanctum::actingAs($this->viewer('admin'));
        $this->getJson('/api/v1/reports/students/registration-statistics/export-data?term=2/2568&category=group&group_name='.rawurlencode('เสนา ม.ปลาย B'))
            ->assertOk()
            ->assertJsonPath('data.summary.registered_students', 2)
            ->assertJsonPath('data.items.0.code', 'เสนา ม.ปลาย B')
            ->assertJsonPath('data.items.0.label', 'เสนา ม.ปลาย B');

        Sanctum::actingAs($this->viewer('super_admin', $this->sena->id));
        $this->getJson('/api/v1/reports/students/registration-statistics/export-data')
            ->assertForbidden();

        Sanctum::actingAs($this->viewer('student', $this->sena->id, [], '6650100001'));
        $this->getJson('/api/v1/reports/students/registration-statistics/export-data')
            ->assertForbidden();
    }

    public function test_invalid_term_and_page_size_are_rejected(): void
    {
        Sanctum::actingAs($this->viewer('admin'));

        $this->getJson('/api/v1/students?per_page=1000')
            ->assertOk()
            ->assertJsonPath('meta.pagination.per_page', 1000);
        $this->getJson('/api/v1/students?per_page=1001')->assertUnprocessable();
        $this->getJson('/api/v1/students?kpch_status=unknown')->assertUnprocessable();
        $this->getJson('/api/v1/students/6650100001/grades?term=2568/2')->assertUnprocessable();
        $this->getJson('/api/v1/reports/students/exam-eligible?term=2569/1')->assertUnprocessable();
        $this->getJson('/api/v1/reports/students/exam-eligible?level=4')->assertUnprocessable();
    }

    public function test_teacher_can_update_student_social_profile(): void
    {
        $teacher = $this->viewer('teacher', groups: ['SENA-P1-A']);
        Sanctum::actingAs($teacher);

        $response = $this->patchJson('/api/v1/students/6650100001/social', [
            'facebook_url' => 'https://facebook.com/nattacha.s',
            'line_id' => 'nattacha_line',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.social.facebook_url', 'https://facebook.com/nattacha.s')
            ->assertJsonPath('data.social.line_id', 'nattacha_line')
            ->assertJsonPath('data.social.line_url', 'https://line.me/ti/p/~nattacha_line');

        // Check that student listing returns the social profile
        $listResponse = $this->getJson('/api/v1/students?search=6650100001');
        $listResponse->assertOk()
            ->assertJsonPath('data.0.social.facebook_url', 'https://facebook.com/nattacha.s')
            ->assertJsonPath('data.0.social.line_id', 'nattacha_line')
            ->assertJsonPath('data.0.social.line_url', 'https://line.me/ti/p/~nattacha_line');

        // Check that student detail returns the social profile in contact and social
        $detailResponse = $this->getJson('/api/v1/students/6650100001');
        $detailResponse->assertOk()
            ->assertJsonPath('data.contact.facebook_url', 'https://facebook.com/nattacha.s')
            ->assertJsonPath('data.contact.line_id', 'nattacha_line')
            ->assertJsonPath('data.contact.line_url', 'https://line.me/ti/p/~nattacha_line');
    }

    public function test_teacher_cannot_update_student_outside_assigned_groups(): void
    {
        $teacher = $this->viewer('teacher', groups: ['SENA-M2-A']);
        Sanctum::actingAs($teacher);

        // 6650100001 is in SENA-P1-A
        $this->patchJson('/api/v1/students/6650100001/social', [
            'facebook_url' => 'https://facebook.com/nattacha.s',
            'line_id' => 'nattacha_line',
        ])->assertNotFound();
    }

    public function test_student_can_update_own_social_profile(): void
    {
        $studentUser = $this->viewer('student', username: '6650100001');
        Sanctum::actingAs($studentUser);

        $response = $this->patchJson('/api/v1/students/6650100001/social', [
            'facebook_url' => 'https://facebook.com/student.me',
            'line_id' => 'my_own_line',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.social.facebook_url', 'https://facebook.com/student.me')
            ->assertJsonPath('data.social.line_id', 'my_own_line');

        // Check that my-learning returns the updated social info
        $myLearning = $this->getJson('/api/v1/my-learning');
        $myLearning->assertOk()
            ->assertJsonPath('data.social.facebook_url', 'https://facebook.com/student.me')
            ->assertJsonPath('data.social.line_id', 'my_own_line')
            ->assertJsonPath('data.social.line_url', 'https://line.me/ti/p/~my_own_line');
    }

    public function test_student_cannot_update_another_student_social_profile(): void
    {
        $studentUser = $this->viewer('student', username: '6650100001');
        Sanctum::actingAs($studentUser);

        // Try updating 6650200002
        $this->patchJson('/api/v1/students/6650200002/social', [
            'facebook_url' => 'https://facebook.com/hacker',
            'line_id' => 'hacker_line',
        ])->assertNotFound();
    }

    /** @param list<string> $groups */
    private function viewer(
        string $role,
        ?int $districtId = null,
        array $groups = [],
        ?string $username = null,
    ): User {
        return User::factory()->create([
            'role' => $role,
            'district_id' => $districtId ?? ($role === 'super_admin' ? null : $this->sena->id),
            'assigned_groups' => $groups,
            'username' => $username,
            'student_code' => $role === 'student' ? $username : null,
        ]);
    }
}
