<?php

namespace Tests\Feature\Learning;

use App\Domain\Students\Models\Grade;
use App\Domain\Students\Models\Student;
use App\Domain\Students\Repositories\StudentRepository;
use App\Domain\Students\Repositories\TermStudentRepository;
use App\Domain\Students\Services\Ksn4ExportService;
use App\Models\District;
use App\Models\User;
use App\Support\ThaiAdministrativeAreaLookup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Mockery;
use Tests\TestCase;

final class Ksn4PdfTest extends TestCase
{
    use RefreshDatabase;

    private District $district;

    private District $otherDistrict;

    protected function setUp(): void
    {
        parent::setUp();
        $this->district = District::create([
            'name' => 'อำเภอเสนา',
            'code' => 'sena',
            'school_code' => '1214120000',
            'is_active' => true,
        ]);
        $this->otherDistrict = District::create([
            'name' => 'อำเภอบางซ้าย',
            'code' => 'bangsai',
            'is_active' => true,
        ]);
    }

    public function test_options_return_scoped_levels_groups_and_regular_registered_subjects(): void
    {
        $this->bindSyntheticRepository();
        Sanctum::actingAs($this->viewer('admin'));

        $response = $this->getJson('/api/v1/learning/scores/ksn4/options?term=2/2569&level=1&group=210014')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');

        $response->assertJsonPath('data.selected_term', '2/2569');
        $response->assertJsonPath('data.selected_level', 1);
        $response->assertJsonPath('data.selected_group', '210014');

        $subjects = $response->json('data.subjects');
        $codes = array_column($subjects, 'code');
        // Excludes transferred (ทช11099) and remedial-only subjects; includes both regular registered subjects.
        $this->assertSame(['ทช11002', 'พท11001'], $codes);
        $this->assertSame(2, $subjects[0]['student_count']);
        $this->assertSame(1, $subjects[1]['student_count']);
    }

    public function test_admin_can_generate_single_subject_and_group_all_ksn4_pdfs(): void
    {
        $this->bindSyntheticRepository();
        Sanctum::actingAs($this->viewer('admin'));

        // 1) Single subject PDF (full 4-section booklet)
        $single = $this->get('/api/v1/learning/scores/ksn4/pdf?'.http_build_query([
            'mode' => 'subject', 'term' => '2/2569', 'level' => 1, 'group' => '210014', 'subject_code' => 'ทช11002', 'layout' => 'full',
        ]));
        $single->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Cache-Control', 'max-age=0, no-cache, no-store, private')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('%PDF-', (string) $single->getContent());
        $this->assertStringContainsString('ksn4-level1-2-2569-subject-1.pdf', (string) $single->headers->get('Content-Disposition'));

        // 2) All registered subjects of the group in one PDF (2 booklets: ทช11002 + พท11001)
        $groupAll = $this->get('/api/v1/learning/scores/ksn4/pdf?'.http_build_query([
            'mode' => 'group_all', 'term' => '2/2569', 'level' => 1, 'group' => '210014', 'layout' => 'compact', 'include_scores' => '0', 'disposition' => 'attachment',
        ]));
        $groupAll->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', (string) $groupAll->getContent());
        $this->assertStringContainsString('attachment; filename="ksn4-level1-2-2569-group-all-2.pdf"', (string) $groupAll->headers->get('Content-Disposition'));

        // 3) Single subject across all groups in level 1 (2 groups -> 2 booklets)
        $allGroups = $this->get('/api/v1/learning/scores/ksn4/pdf?'.http_build_query([
            'mode' => 'subject', 'term' => '2/2569', 'level' => 1, 'subject_code' => 'ทช11002', 'layout' => 'compact',
        ]));
        $allGroups->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('ksn4-level1-2-2569-subject-2.pdf', (string) $allGroups->headers->get('Content-Disposition'));
    }

    public function test_signed_url_grants_unauthenticated_pdf_access_and_rejects_tampering(): void
    {
        $this->bindSyntheticRepository();
        Sanctum::actingAs($this->viewer('admin'));

        $signed = $this->getJson('/api/v1/learning/scores/ksn4/signed-url?mode=group_all&term=2/2569&level=1&group=210014')
            ->assertOk()
            ->assertJsonPath('data.booklet_count', 2)
            ->assertJsonPath('data.total_rows', 3);

        $url = (string) $signed->json('data.url');
        $pdfUrl = (string) $signed->json('data.pdf_url');
        $this->assertStringStartsWith('/learning/scores/ksn4/pdf?', $url);
        $this->assertStringContainsString('signature=', $url);
        $this->assertStringContainsString('disposition=attachment', $pdfUrl);

        auth()->forgetGuards();
        $this->app['auth']->forgetGuards();

        $this->get($url)
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        // Also verify signed-url roundtrip with Thai subject_code.
        Sanctum::actingAs($this->viewer('admin'));
        $subjectSigned = $this->getJson('/api/v1/learning/scores/ksn4/signed-url?'.http_build_query([
            'mode' => 'subject', 'term' => '2/2569', 'level' => 1, 'group' => '210014', 'subject_code' => 'ทช11002', 'layout' => 'compact',
        ]))->assertOk()->assertJsonPath('data.booklet_count', 1);
        auth()->forgetGuards();
        $this->app['auth']->forgetGuards();
        $this->get((string) $subjectSigned->json('data.url'))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        // Tampering with mode or group invalidates the HMAC signature.
        $tampered = str_replace('group=210014', 'group=210015', $url);
        $this->get($tampered)->assertUnauthorized();
    }

    public function test_enforces_student_forbidden_teacher_group_scope_and_district_isolation(): void
    {
        $this->bindSyntheticRepository();

        // Student cannot access options, signed-url, or PDF.
        Sanctum::actingAs($this->viewer('student', [], '6911000194'));
        $this->getJson('/api/v1/learning/scores/ksn4/options?level=1')->assertForbidden();
        $this->getJson('/api/v1/learning/scores/ksn4/signed-url?'.http_build_query(['mode' => 'subject', 'level' => 1, 'subject_code' => 'ทช11002']))->assertForbidden();
        $this->get('/api/v1/learning/scores/ksn4/pdf?'.http_build_query(['mode' => 'subject', 'level' => 1, 'subject_code' => 'ทช11002']))->assertForbidden();

        // Teacher assigned only to 210014 can print 210014, but cannot print 210015.
        Sanctum::actingAs($this->viewer('teacher', ['210014']));
        $this->getJson('/api/v1/learning/scores/ksn4/signed-url?mode=group_all&term=2/2569&level=1&group=210014')
            ->assertOk()
            ->assertJsonPath('data.booklet_count', 2);
        $this->getJson('/api/v1/learning/scores/ksn4/signed-url?mode=group_all&term=2/2569&level=1&group=210015')
            ->assertNotFound();

        // Cross-district request is rejected.
        Sanctum::actingAs($this->viewer('admin'));
        $this->get('/api/v1/learning/scores/ksn4/pdf?'.http_build_query(['mode' => 'subject', 'level' => 1, 'subject_code' => 'ทช11002', 'district_id' => $this->otherDistrict->id]))
            ->assertForbidden();

        // Super admin must select a district.
        $superAdmin = User::factory()->create(['role' => 'super_admin', 'district_id' => null]);
        Sanctum::actingAs($superAdmin);
        $this->get('/api/v1/learning/scores/ksn4/pdf?'.http_build_query(['mode' => 'subject', 'level' => 1, 'subject_code' => 'ทช11002']))->assertUnprocessable();
        $this->withHeader('X-District-Id', (string) $this->district->id)
            ->get('/api/v1/learning/scores/ksn4/pdf?'.http_build_query(['mode' => 'subject', 'term' => '2/2569', 'level' => 1, 'group' => '210014', 'subject_code' => 'ทช11002', 'layout' => 'compact']))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_formatting_and_school_province_helpers_match_official_ksn4_layout(): void
    {
        $this->assertSame('6911-00019-4', Ksn4ExportService::formatStudentCode('6911000194'));
        $this->assertSame('ABC123', Ksn4ExportService::formatStudentCode('ABC123'));
        $this->assertSame('210014   ศกร.ระดับตำบลมารวิชัย', Ksn4ExportService::formatGroupDisplay('210014', 'ศกร.ระดับตำบลมารวิชัย'));
        $this->assertSame('0', Ksn4ExportService::formatScore(0.0));
        $this->assertSame('15', Ksn4ExportService::formatScore(15.0));
        $this->assertSame('12.5', Ksn4ExportService::formatScore(12.5));
        $this->assertSame('', Ksn4ExportService::formatScore(null));
        $this->assertTrue(Ksn4ExportService::isRedGrade('0'));
        $this->assertTrue(Ksn4ExportService::isRedGrade('ข'));
        $this->assertTrue(Ksn4ExportService::isRedGrade('มส'));
        $this->assertFalse(Ksn4ExportService::isRedGrade('4'));

        $lookup = app(ThaiAdministrativeAreaLookup::class);
        $this->assertSame('พระนครศรีอยุธยา', $lookup->provinceForDistrict('เสนา'));
        $this->assertSame(['district' => 'เสนา', 'province' => 'พระนครศรีอยุธยา'], $lookup->districtForCode('1412'));

        $this->bindSyntheticRepository();
        $payload = app(Ksn4ExportService::class)->build($this->viewer('admin'), [
            'mode' => 'subject',
            'term' => '2/2569',
            'level' => 1,
            'group' => '210014',
            'subject_code' => 'ทช11002',
            'layout' => 'full',
            'include_scores' => true,
        ]);
        $html = view('pdf.ksn4', $payload)->render();
        $coverPos = strpos($html, '<div class="cover-code">กศน. 4-ถ</div>');
        $scorePos = strpos($html, '<div class="score-main-title">การประเมินผลการเรียน</div>');
        $criteriaPos = strpos($html, '<div class="criteria-title">การวัดและประเมินผลการเรียนรู้</div>');
        $moralPos = strpos($html, '<div class="moral-title">เกณฑ์หรือข้อบ่งชี้ในการประเมินคุณธรรม</div>');
        $this->assertIsInt($coverPos);
        $this->assertIsInt($scorePos);
        $this->assertIsInt($criteriaPos);
        $this->assertIsInt($moralPos);
        $this->assertLessThan($scorePos, $coverPos);
        $this->assertLessThan($criteriaPos, $scorePos);
        $this->assertLessThan($moralPos, $criteriaPos);
    }

    private function bindSyntheticRepository(): void
    {
        $s1 = new Student(
            code: '6911000194', districtId: $this->district->id, districtName: 'อำเภอเสนา',
            prefix: 'นาง', firstName: 'ทดสอบหนึ่ง', lastName: 'ใจดี',
            level: 1, levelLabel: 'ประถมศึกษา', groupCode: '210014', groupName: 'ศกร.ระดับตำบลมารวิชัย',
            enrollmentTerm: '2/2569', currentTerm: '2/2569', status: 'active', statusLabel: 'กำลังศึกษา',
            gpax: 3.5, creditsEarned: 10, creditsRequired: 48, kpchHours: 50, moralResult: 'ดี',
        );
        $s2 = new Student(
            code: '6911000206', districtId: $this->district->id, districtName: 'อำเภอเสนา',
            prefix: 'นาย', firstName: 'ทดสอบสอง', lastName: 'รักเรียน',
            level: 1, levelLabel: 'ประถมศึกษา', groupCode: '210014', groupName: 'ศกร.ระดับตำบลมารวิชัย',
            enrollmentTerm: '2/2569', currentTerm: '2/2569', status: 'active', statusLabel: 'กำลังศึกษา',
            gpax: 2.0, creditsEarned: 4, creditsRequired: 48, kpchHours: 20, moralResult: 'ดี',
        );
        $s3 = new Student(
            code: '6911000305', districtId: $this->district->id, districtName: 'อำเภอเสนา',
            prefix: 'นางสาว', firstName: 'ทดสอบสาม', lastName: 'ต่างกลุ่ม',
            level: 1, levelLabel: 'ประถมศึกษา', groupCode: '210015', groupName: 'ศกร.ระดับตำบลบ้านแพน',
            enrollmentTerm: '2/2569', currentTerm: '2/2569', status: 'active', statusLabel: 'กำลังศึกษา',
            gpax: 3.0, creditsEarned: 6, creditsRequired: 48, kpchHours: 30, moralResult: 'ดี',
        );

        $students = [$s1, $s2, $s3];
        $grades = [
            "{$this->district->id}|1|6911000194" => [
                new Grade('6911000194', 'ทช11002', 'สุขศึกษา พลศึกษา', 2, 'compulsory', '2/2569', '4', false, true, [10, 10, 10, 10, 10, 10, null, null, null], 60, 30, 90, 'พบกลุ่ม', false),
                new Grade('6911000194', 'พท11001', 'ภาษาไทย', 3, 'compulsory', '2/2569', null, false, false, array_fill(0, 9, null), null, null, null, 'พบกลุ่ม', false),
                new Grade('6911000194', 'ทช11099', 'วิชาเทียบโอน', 2, 'elective', '2/2569', '4', true, true, array_fill(0, 9, null), null, null, null, null, false),
                new Grade('6911000194', 'ทช11002', 'สุขศึกษา พลศึกษา', 2, 'compulsory', '2/2569', '1', false, true, array_fill(0, 9, null), 30, 20, 50, 'พบกลุ่ม', true),
            ],
            "{$this->district->id}|1|6911000206" => [
                new Grade('6911000206', 'ทช11002', 'สุขศึกษา พลศึกษา', 2, 'compulsory', '2/2569', '0', false, true, [5, 5, 5, 5, 5, 5, null, null, null], 30, 10, 40, 'พบกลุ่ม', false),
            ],
            "{$this->district->id}|1|6911000305" => [
                new Grade('6911000305', 'ทช11002', 'สุขศึกษา พลศึกษา', 2, 'compulsory', '2/2569', '3.5', false, true, [8, 8, 8, 8, 8, 8, null, null, null], 48, 28, 76, 'พบกลุ่ม', false),
            ],
        ];

        $repository = Mockery::mock(StudentRepository::class, TermStudentRepository::class);
        $repository->shouldReceive('availableTerms')->andReturn(['2/2569', '1/2569']);
        $repository->shouldReceive('studentsForTerm')->andReturn($students);
        $repository->shouldReceive('students')->andReturn($students);
        $repository->shouldReceive('gradesForMany')->andReturnUsing(static function (array $requested) use ($grades): array {
            $result = [];
            foreach ($requested as $student) {
                $key = "{$student->districtId}|{$student->level}|{$student->code}";
                $result[$key] = $grades[$key] ?? [];
            }

            return $result;
        });

        $this->app->instance(StudentRepository::class, $repository);
    }

    /** @param list<string> $groups */
    private function viewer(string $role, array $groups = [], ?string $username = null): User
    {
        return User::factory()->create([
            'role' => $role,
            'district_id' => $this->district->id,
            'assigned_groups' => $groups,
            'username' => $username,
            'student_code' => $role === 'student' ? $username : null,
        ]);
    }
}
