<?php

use App\Http\Controllers\Api\Admin\AnnouncementController;
use App\Http\Controllers\Api\Admin\BrandingController;
use App\Http\Controllers\Api\Admin\DistrictController;
use App\Http\Controllers\Api\Admin\ExamRoomController;
use App\Http\Controllers\Api\Admin\ImportController;
use App\Http\Controllers\Api\Admin\ImportSafetyController;
use App\Http\Controllers\Api\Admin\NavigationController;
use App\Http\Controllers\Api\Admin\PublicRelationsController;
use App\Http\Controllers\Api\Admin\StudentMenuController;
use App\Http\Controllers\Api\Admin\UserController;
use App\Http\Controllers\Api\Auth\DistrictOptionsController;
use App\Http\Controllers\Api\Auth\PublicBrandingController;
use App\Http\Controllers\Api\Integrations\LearningStudentAuthController;
use App\Http\Controllers\Api\Integrations\SenaCareTeacherController;
use App\Http\Controllers\Api\Integrations\StudentDataController;
use App\Http\Controllers\Api\Learning\AssignmentWorkflowController;
use App\Http\Controllers\Api\Learning\CalendarController;
use App\Http\Controllers\Api\Learning\ClassroomContentOrderController;
use App\Http\Controllers\Api\Learning\ClassroomLegacyDeleteController;
use App\Http\Controllers\Api\Learning\ClassroomLibraryController;
use App\Http\Controllers\Api\Learning\ClassroomTaskController;
use App\Http\Controllers\Api\Learning\ClassroomUnitController;
use App\Http\Controllers\Api\Learning\CourseRegistrationController;
use App\Http\Controllers\Api\Learning\CourseRegistrationDocumentController;
use App\Http\Controllers\Api\Learning\ExamAttendanceController;
use App\Http\Controllers\Api\Learning\ExamScheduleDocumentController;
use App\Http\Controllers\Api\Learning\Ksn4DocumentController;
use App\Http\Controllers\Api\Learning\LearningContentController;
use App\Http\Controllers\Api\Learning\LessonPlanController;
use App\Http\Controllers\Api\Learning\OnlineClassroomController;
use App\Http\Controllers\Api\Learning\OverviewController as LearningOverviewController;
use App\Http\Controllers\Api\Learning\ResourceController;
use App\Http\Controllers\Api\Learning\ResourceFileController;
use App\Http\Controllers\Api\Learning\ScheduleController;
use App\Http\Controllers\Api\Learning\ScoreController;
use App\Http\Controllers\Api\NnetController;
use App\Http\Controllers\Api\PortalController;
use App\Http\Controllers\Api\PortalDemoController;
use App\Http\Controllers\Api\Settings\AppearanceController;
use App\Http\Controllers\Api\Settings\NnetScheduleController;
use App\Http\Controllers\Api\Settings\ProfileController;
use App\Http\Controllers\Api\Settings\StatisticsReportPreferenceController;
use App\Http\Controllers\Api\Students\CurrentStudentController;
use App\Http\Controllers\Api\Students\StudentAnnouncementController;
use App\Http\Controllers\Api\Students\StudentDirectoryController;
use App\Http\Controllers\Api\Students\StudentExamScheduleController;
use App\Http\Controllers\Api\Students\StudentGradesController;
use App\Http\Controllers\Api\Students\StudentKpchController;
use App\Http\Controllers\Api\Students\StudentMoralController;
use App\Http\Controllers\Api\Students\StudentPublicRelationsController;
use App\Http\Controllers\Api\Students\StudentReportController;
use App\Http\Controllers\Api\Students\StudentSocialProfileController;
use App\Http\Controllers\Api\Students\StudentSubjectsController;
use App\Http\Controllers\Api\SystemCatalogController;
use App\Models\District;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/auth/districts', DistrictOptionsController::class);
    Route::get('/auth/branding', [PublicBrandingController::class, 'show']);
    Route::get('/auth/branding/hero', [PublicBrandingController::class, 'hero']);
    Route::get('/auth/branding/assets/{slot}', [PublicBrandingController::class, 'asset'])->whereIn('slot', ['logo', 'dashboard-hero']);
    Route::get('/learning/exam-schedule/view', [ExamScheduleDocumentController::class, 'html'])->name('api.learning.exam-schedule.view');
    Route::get('/learning/exam-schedule/pdf', [ExamScheduleDocumentController::class, 'pdf'])->name('api.learning.exam-schedule.pdf');
    Route::get('/learning/registration/view', [CourseRegistrationDocumentController::class, 'html'])->name('api.learning.registration.view');
    Route::get('/learning/registration/pdf', [CourseRegistrationDocumentController::class, 'pdf'])->name('api.learning.registration.pdf');
    Route::get('/learning/scores/ksn4/pdf', [Ksn4DocumentController::class, 'pdf'])->name('api.learning.scores.ksn4.pdf');

    if ((bool) config('sena.demo_mode')) {
        Route::get('/portal-demo', PortalDemoController::class);
    }

    Route::middleware([
        'student-data-client',
        'role:admin,super_admin',
        'throttle:student-data-api',
    ])->prefix('integrations/student-data')->group(function (): void {
        Route::get('/teachers', [SenaCareTeacherController::class, 'index']);
        Route::get('/groups', [SenaCareTeacherController::class, 'groups']);
        Route::post('/learning-student-authenticate', LearningStudentAuthController::class)->name('integration.learning-auth');
        Route::post('/teacher-authenticate', [SenaCareTeacherController::class, 'authenticate']);
        Route::get('/graduates', [StudentDataController::class, 'graduates']);
        Route::get('/students', [StudentDataController::class, 'index']);
        Route::get('/students/{student}', [StudentDataController::class, 'show']);
        Route::get('/students/{student}/profile', [StudentDataController::class, 'profile']);
        Route::get('/students/{student}/grades', [StudentDataController::class, 'grades']);
        Route::get('/students/{student}/kpch', [StudentDataController::class, 'kpch']);
        Route::get('/students/{student}/moral', [StudentDataController::class, 'moral']);
        Route::get('/students/{student}/subjects', [StudentDataController::class, 'subjects']);
        Route::get('/subjects', [StudentDataController::class, 'subjectCatalog']);
        Route::get('/subjects/{subject}/class-groups', [StudentDataController::class, 'subjectClassGroups']);
        Route::get('/subjects/{subject}/students', [StudentDataController::class, 'subjectStudents']);
        Route::get('/class-groups/{group}/students', [StudentDataController::class, 'classGroupStudents']);
    });

    Route::middleware(['auth:sanctum', 'active'])->group(function (): void {
        Route::get('/system/catalog', SystemCatalogController::class);
        Route::get('/me', function (Request $request): array {
            $user = $request->user();
            $districts = District::query()
                ->where('is_active', true)
                ->when($user->role !== 'super_admin', fn ($query) => $query->whereKey($user->district_id))
                ->orderBy('name')
                ->get(['id', 'name', 'code']);

            return ['data' => [
                'id' => $user->id,
                'name' => $user->displayName(),
                'avatar_url' => $user->avatarUrl(),
                'username' => $user->student_code ?: $user->username,
                'role' => $user->role,
                'district_id' => $user->district_id,
                'assigned_groups' => $user->assigned_groups ?? [],
                'auth_source' => $user->auth_source ?? 'local',
                'appearance' => [
                    'theme' => (string) ($user->theme ?: 'system'),
                    'colorScheme' => (string) ($user->color_scheme ?: 'blue'),
                    'fontSize' => (string) ($user->font_size ?: 'normal'),
                    'density' => (string) ($user->density ?: 'comfortable'),
                ],
                'districts' => $districts,
            ]];
        });
        Route::get('/settings/profile/avatar', [ProfileController::class, 'avatar']);
        Route::post('/settings/profile/avatar', [ProfileController::class, 'updateAvatar']);
        Route::delete('/settings/profile/avatar', [ProfileController::class, 'destroyAvatar']);
        Route::get('/learning/calendar/{event}/image', [CalendarController::class, 'image'])->middleware('learning.schema')->whereNumber('event');
    });

    Route::middleware(['auth:sanctum', 'active', 'role:super_admin'])
        ->prefix('super-admin')
        ->group(function (): void {
            Route::get('/districts', [DistrictController::class, 'index']);
            Route::post('/districts', [DistrictController::class, 'store']);
            Route::patch('/districts/{district}', [DistrictController::class, 'update'])->whereNumber('district');
        });

    Route::middleware(['auth:sanctum', 'active', 'district'])->group(function (): void {
        Route::get('/admin/navigation', [NavigationController::class, 'show'])->middleware('role:admin,super_admin');
        Route::patch('/admin/navigation', [NavigationController::class, 'update'])->middleware('role:admin,super_admin');
        Route::get('/admin/student-menu', [StudentMenuController::class, 'show'])->middleware('role:admin,super_admin');
        Route::patch('/admin/student-menu', [StudentMenuController::class, 'update'])->middleware('role:admin,super_admin');
        Route::get('/portal', PortalController::class);
        Route::get('/learning', LearningOverviewController::class)->middleware('learning.schema');
        Route::prefix('learning/classroom')->middleware('learning.schema')->group(function (): void {
            Route::get('/', [OnlineClassroomController::class, 'index']);
            Route::post('/activities/order', [ClassroomContentOrderController::class, 'batch']);
            Route::post('/activities/{activity}/position', ClassroomContentOrderController::class)->whereNumber('activity');
            Route::get('/library/sources', [ClassroomLibraryController::class, 'sources']);
            Route::get('/library', [ClassroomLibraryController::class, 'index']);
            Route::post('/library', [ClassroomLibraryController::class, 'store']);
            Route::post('/library/{template}/restore', [ClassroomLibraryController::class, 'restore'])->whereNumber('template');
            Route::delete('/library/{template}', [ClassroomLibraryController::class, 'destroy'])->whereNumber('template');
            Route::post('/units/legacy/delete', ClassroomLegacyDeleteController::class);
            Route::get('/units', [ClassroomUnitController::class, 'index']);
            Route::post('/units', [ClassroomUnitController::class, 'store']);
            Route::get('/units/{unit}', [ClassroomUnitController::class, 'show'])->whereNumber('unit');
            Route::patch('/units/{unit}', [ClassroomUnitController::class, 'update'])->whereNumber('unit');
            Route::delete('/units/{unit}', [ClassroomUnitController::class, 'destroy'])->whereNumber('unit');
            Route::get('/tasks', [ClassroomTaskController::class, 'index']);
            Route::get('/tasks/options', [ClassroomTaskController::class, 'options']);
            Route::post('/tasks', [ClassroomTaskController::class, 'store']);
            Route::get('/tasks/{task}', [ClassroomTaskController::class, 'show'])->whereNumber('task');
            Route::post('/tasks/{task}/activities/{activity}/complete', [ClassroomTaskController::class, 'complete'])->whereNumber(['task', 'activity'])->middleware('throttle:30,1');
            Route::post('/activities', [OnlineClassroomController::class, 'store']);
            Route::post('/activities/{activity}', [OnlineClassroomController::class, 'update'])->whereNumber('activity');
            Route::delete('/activities/{activity}', [OnlineClassroomController::class, 'destroy'])->whereNumber('activity');
            Route::post('/activities/{activity}/submit', [OnlineClassroomController::class, 'submit'])->whereNumber('activity')->middleware('throttle:30,1');
            Route::patch('/activities/{activity}/submissions/{submission}/review', [OnlineClassroomController::class, 'review'])->whereNumber(['activity', 'submission']);
            Route::post('/images', [OnlineClassroomController::class, 'uploadImage'])->middleware('throttle:30,1');
            Route::get('/images/{image}', [OnlineClassroomController::class, 'image'])->whereNumber('image');
        });
        Route::get('/learning/assignments', [AssignmentWorkflowController::class, 'index'])->middleware('learning.schema');
        Route::post('/learning/assignments/{assignment}/submit', [AssignmentWorkflowController::class, 'submit'])->middleware('learning.schema')->whereNumber('assignment');
        Route::get('/learning/assignments/{assignment}/submissions/{submission}/file', [AssignmentWorkflowController::class, 'file'])->middleware('learning.schema')->whereNumber(['assignment', 'submission']);
        Route::get('/learning/assignments/{assignment}/submissions/{submission}/files/{attachment}', [AssignmentWorkflowController::class, 'attachment'])->middleware('learning.schema')->whereNumber(['assignment', 'submission', 'attachment']);
        Route::get('/learning/assignments/{assignment}/material', [AssignmentWorkflowController::class, 'material'])->middleware('learning.schema')->whereNumber('assignment');
        Route::get('/learning/resources', ResourceController::class)->middleware('learning.schema');
        Route::get('/learning/resources/{resource}/file', ResourceFileController::class)->middleware('learning.schema')->whereNumber('resource');
        Route::get('/learning/lesson-plans', LessonPlanController::class)->middleware(['learning.schema', 'role:teacher,admin,super_admin']);
        Route::get('/learning/lesson-plans/{plan}/file', [LessonPlanController::class, 'file'])->middleware(['learning.schema', 'role:teacher,admin,super_admin'])->whereNumber('plan');
        Route::get('/learning/lesson-plans/{plan}/word', [LessonPlanController::class, 'word'])->middleware(['learning.schema', 'role:teacher,admin,super_admin'])->whereNumber('plan');
        Route::get('/learning/lesson-plans/{plan}/cover', [LessonPlanController::class, 'cover'])->middleware(['learning.schema', 'role:teacher,admin,super_admin'])->whereNumber('plan');
        Route::get('/learning/calendar', CalendarController::class)->middleware('learning.schema');
        Route::get('/learning/schedule', ScheduleController::class)->middleware('learning.schema');
        Route::get('/learning/scores', ScoreController::class)->middleware('learning.schema');
        Route::get('/learning/scores/workspace', [ScoreController::class, 'workspace'])->middleware(['learning.schema', 'role:teacher,admin,super_admin']);
        Route::get('/learning/scores/templates', [ScoreController::class, 'templates'])->middleware(['learning.schema', 'role:teacher,admin,super_admin']);
        Route::get('/learning/scores/imported', [ScoreController::class, 'imported'])->middleware(['learning.schema', 'role:teacher,admin,super_admin']);
        Route::get('/learning/scores/imported/final-averages', [ScoreController::class, 'finalExamAverages'])->middleware('role:teacher,admin,super_admin');
        Route::get('/learning/scores/ksn4/options', [Ksn4DocumentController::class, 'options'])->middleware('role:teacher,admin,super_admin');
        Route::get('/learning/scores/ksn4/signed-url', [Ksn4DocumentController::class, 'signedUrl'])->middleware('role:teacher,admin,super_admin');
        Route::get('/learning/exam-attendance/workspace', [ExamAttendanceController::class, 'workspace'])->middleware(['learning.schema', 'role:student,teacher,admin,super_admin']);
        Route::put('/learning/exam-attendance', [ExamAttendanceController::class, 'save'])->middleware(['learning.schema', 'role:teacher,admin,super_admin']);
        Route::get('/learning/exam-schedule/signed-url', [ExamScheduleDocumentController::class, 'signedUrl']);
        Route::get('/learning/registration/signed-url', [CourseRegistrationDocumentController::class, 'signedUrl']);
        Route::get('/learning/registration/me', [CourseRegistrationController::class, 'mine'])->middleware(['learning.schema', 'role:student']);
        Route::get('/learning/registration/workspace', [CourseRegistrationController::class, 'workspace'])->middleware('role:teacher,admin,super_admin');
        Route::get('/learning/registration/student/{student}', [CourseRegistrationController::class, 'studentRegistration'])->middleware('role:teacher,admin,super_admin');
        Route::post('/learning/registration/student/{student}', [CourseRegistrationController::class, 'saveRegistration'])->middleware('role:teacher,admin,super_admin');

        Route::get('/nnet/records', [NnetController::class, 'index']);
        Route::get('/nnet/records/{id}', [NnetController::class, 'show'])->whereNumber('id');
        Route::middleware('role:teacher,admin,super_admin')->group(function (): void {
            Route::get('/nnet/summary', [NnetController::class, 'summary']);
            Route::post('/nnet/import', [NnetController::class, 'import']);
            Route::post('/nnet/records', [NnetController::class, 'store']);
            Route::put('/nnet/records/{id}', [NnetController::class, 'update'])->whereNumber('id');
        });

        Route::get('/my-learning', [CurrentStudentController::class, 'profile']);
        Route::get('/grades', [CurrentStudentController::class, 'grades']);
        Route::get('/kpch', [CurrentStudentController::class, 'kpch']);
        Route::get('/moral', [CurrentStudentController::class, 'moral']);
        Route::get('/student/announcements/active', [StudentAnnouncementController::class, 'active'])->middleware('role:student');
        Route::get('/student/announcements/image', [StudentAnnouncementController::class, 'image'])->middleware('role:student');
        Route::get('/public-relations', [StudentPublicRelationsController::class, 'index'])->middleware('role:student');
        Route::get('/public-relations/{post}/image', [StudentPublicRelationsController::class, 'image'])->middleware('role:student')->whereNumber('post');
        Route::get('/students', [StudentDirectoryController::class, 'index']);
        Route::get('/students.php', [StudentDirectoryController::class, 'index']);
        Route::get('/students/{student}', [StudentDirectoryController::class, 'show']);
        Route::get('/students/{student}/grades', StudentGradesController::class);
        Route::get('/students/{student}/exam-schedule', StudentExamScheduleController::class);
        Route::get('/students/{student}/kpch', StudentKpchController::class);
        Route::get('/students/{student}/moral', StudentMoralController::class);
        Route::get('/students/{student}/subjects', StudentSubjectsController::class);
        Route::patch('/students/{student}/social', [StudentSocialProfileController::class, 'update']);
        Route::get('/reports/students/registration-statistics/export-data', [StudentReportController::class, 'registrationStatistics'])
            ->middleware('role:teacher,admin');
        Route::middleware('role:teacher,admin,super_admin')->group(function (): void {
            Route::get('/reports/students/overview', [StudentReportController::class, 'overview']);
            Route::get('/reports/moral', [StudentReportController::class, 'moralStatistics']);
            Route::get('/reports/new-students', [StudentReportController::class, 'newStudents']);
            Route::get('/reports/graduates', [StudentReportController::class, 'graduates']);
            Route::get('/reports/expected-graduates', [StudentReportController::class, 'expectedGraduates']);
            Route::get('/reports/transfers', [StudentReportController::class, 'transfers']);
            Route::get('/reports/statistics/{kind}', [StudentReportController::class, 'extendedStatistics']);
            Route::get('/reports/registered-subjects', [StudentReportController::class, 'registeredSubjects']);
            Route::get('/reports/students/registration-statistics', [StudentReportController::class, 'registrationStatistics']);
            Route::get('/reports/students/grades-above-two', [StudentReportController::class, 'gradesAboveTwo']);
            Route::get('/reports/students/exam-attendance', [StudentReportController::class, 'examAttendance']);
            Route::get('/reports/students/exam-eligible', [StudentReportController::class, 'examEligibleStudents']);
            Route::post('/reports/audit-export', [StudentReportController::class, 'auditExport']);
        });
        Route::get('/settings/profile', [ProfileController::class, 'show']);
        Route::patch('/settings/profile', [ProfileController::class, 'update']);
        Route::patch('/settings/password', [ProfileController::class, 'updatePassword']);
        Route::get('/settings/appearance', [AppearanceController::class, 'show']);
        Route::patch('/settings/appearance', [AppearanceController::class, 'update']);
        Route::get('/settings/statistics-report', [StatisticsReportPreferenceController::class, 'show'])
            ->middleware('role:teacher,admin,super_admin');
        Route::put('/settings/statistics-report', [StatisticsReportPreferenceController::class, 'update'])
            ->middleware('role:teacher,admin,super_admin');
        Route::get('/settings/nnet-schedule', [NnetScheduleController::class, 'show']);
        Route::put('/settings/nnet-schedule', [NnetScheduleController::class, 'update']);
    });

    Route::middleware(['auth:sanctum', 'active', 'district', 'role:admin,super_admin'])
        ->group(function (): void {
            Route::get('/admin/announcements', [AnnouncementController::class, 'index']);
            Route::post('/admin/announcements', [AnnouncementController::class, 'store']);
            Route::patch('/admin/announcements/{announcement}', [AnnouncementController::class, 'update'])->whereNumber('announcement');
            Route::patch('/admin/announcements/{announcement}/status', [AnnouncementController::class, 'updateStatus'])->whereNumber('announcement');
            Route::delete('/admin/announcements/{announcement}', [AnnouncementController::class, 'destroy'])->whereNumber('announcement');
            Route::get('/admin/announcements/{announcement}/image', [AnnouncementController::class, 'image'])->whereNumber('announcement');
            Route::get('/admin/public-relations', [PublicRelationsController::class, 'index']);
            Route::post('/admin/public-relations', [PublicRelationsController::class, 'store']);
            Route::patch('/admin/public-relations/{post}', [PublicRelationsController::class, 'update'])->whereNumber('post');
            Route::patch('/admin/public-relations/{post}/status', [PublicRelationsController::class, 'updateStatus'])->whereNumber('post');
            Route::delete('/admin/public-relations/{post}', [PublicRelationsController::class, 'destroy'])->whereNumber('post');
            Route::get('/admin/public-relations/{post}/image', [PublicRelationsController::class, 'image'])->whereNumber('post');
        });

    Route::middleware(['auth:sanctum', 'active', 'district', 'role:admin,super_admin'])
        ->group(function (): void {
            Route::get('/admin/users', [UserController::class, 'index']);
            Route::post('/admin/users', [UserController::class, 'store']);
            Route::patch('/admin/users/{user}', [UserController::class, 'update'])->whereNumber('user');
            Route::delete('/admin/users/{user}', [UserController::class, 'destroy'])->whereNumber('user');
            Route::get('/admin/imports', [ImportController::class, 'index']);
            Route::get('/admin/imports/jobs/latest', [ImportController::class, 'latest']);
            Route::get('/admin/imports/jobs/{job}', [ImportController::class, 'status'])->whereUuid('job');
            Route::post('/admin/imports', [ImportController::class, 'store']);
            Route::get('/admin/imports/{batch}/export', [ImportController::class, 'export'])
                ->where('batch', 'import_\d{10}_[A-Za-z0-9]+');
            Route::delete('/admin/imports/{batch}', [ImportController::class, 'destroy'])
                ->where('batch', 'import_\\d{10}_[A-Za-z0-9]+');
            Route::get('/admin/imports/safety', ImportSafetyController::class);
            Route::post('/admin/exam-rooms', [ExamRoomController::class, 'store']);
            Route::post('/admin/exam-rooms/sync-from-schedule', [ExamRoomController::class, 'syncFromSchedule']);
            Route::post('/admin/exam-rooms/carry-forward', [ExamRoomController::class, 'syncFromSchedule']);
            Route::delete('/admin/exam-rooms/{examRoom}', [ExamRoomController::class, 'destroy'])->whereNumber('examRoom');
            Route::get('/admin/branding', [BrandingController::class, 'show']);
            Route::patch('/admin/branding', [BrandingController::class, 'update']);
            Route::post('/admin/branding/hero', [BrandingController::class, 'updateHero']);
            Route::delete('/admin/branding/hero', [BrandingController::class, 'destroyHero']);
            Route::post('/admin/branding/assets/{slot}', [BrandingController::class, 'updateAsset'])->whereIn('slot', ['logo', 'dashboard-hero']);
            Route::delete('/admin/branding/assets/{slot}', [BrandingController::class, 'destroyAsset'])->whereIn('slot', ['logo', 'dashboard-hero']);
        });

    Route::middleware(['auth:sanctum', 'active', 'district', 'role:teacher,admin,super_admin'])
        ->group(function (): void {
            Route::get('/admin/exam-rooms', [ExamRoomController::class, 'index']);
            Route::patch('/admin/exam-rooms/bulk-update', [ExamRoomController::class, 'bulkUpdate']);
            Route::patch('/admin/exam-rooms/{examRoom}', [ExamRoomController::class, 'update'])->whereNumber('examRoom');
            Route::post('/learning/assignments', [AssignmentWorkflowController::class, 'store'])->middleware('learning.schema');
            Route::patch('/learning/assignments/{assignment}', [AssignmentWorkflowController::class, 'update'])->middleware('learning.schema')->whereNumber('assignment');
            Route::delete('/learning/assignments/{assignment}', [AssignmentWorkflowController::class, 'destroy'])->middleware('learning.schema')->whereNumber('assignment');
            Route::patch('/learning/assignments/{assignment}/submissions/{submission}', [AssignmentWorkflowController::class, 'review'])->middleware('learning.schema')->whereNumber(['assignment', 'submission']);
            Route::post('/learning/lesson-plans', [LessonPlanController::class, 'store'])->middleware('learning.schema');
            Route::patch('/learning/lesson-plans/{plan}', [LessonPlanController::class, 'update'])->middleware('learning.schema')->whereNumber('plan');
            Route::delete('/learning/lesson-plans/{plan}', [LessonPlanController::class, 'destroy'])->middleware('learning.schema')->whereNumber('plan');
            Route::post('/learning/{kind}', [LearningContentController::class, 'store'])->middleware('learning.schema')->whereIn('kind', ['resources', 'calendar']);
            Route::patch('/learning/{kind}/{content}', [LearningContentController::class, 'update'])->middleware('learning.schema')->whereIn('kind', ['resources', 'calendar'])->whereNumber('content');
            Route::delete('/learning/{kind}/{content}', [LearningContentController::class, 'destroy'])->middleware('learning.schema')->whereIn('kind', ['resources', 'calendar'])->whereNumber('content');
            Route::post('/learning/scores/imported/complete', [ScoreController::class, 'completeImported']);
            Route::put('/learning/scores/imported', [ScoreController::class, 'updateImported']);
            Route::post('/learning/scores/scorebooks', [ScoreController::class, 'store'])->middleware('learning.schema');
            Route::post('/learning/scores/templates', [ScoreController::class, 'storeTemplate'])->middleware('learning.schema');
            Route::post('/learning/scores/templates/{template}/apply', [ScoreController::class, 'applyTemplate'])->middleware('learning.schema')->whereNumber('template');
            Route::delete('/learning/scores/templates/{template}', [ScoreController::class, 'destroyTemplate'])->middleware('learning.schema')->whereNumber('template');
            Route::put('/learning/scores/scorebooks/{scorebook}/structure', [ScoreController::class, 'structure'])->middleware('learning.schema')->whereNumber('scorebook');
            Route::put('/learning/scores/scorebooks/{scorebook}/entries', [ScoreController::class, 'entries'])->middleware('learning.schema')->whereNumber('scorebook');
        });

    Route::middleware(['auth:sanctum', 'active', 'district', 'role:super_admin'])
        ->group(function (): void {
            Route::get('/super-admin/branding', [BrandingController::class, 'show']);
            Route::patch('/super-admin/branding', [BrandingController::class, 'update']);
            Route::post('/super-admin/branding/hero', [BrandingController::class, 'updateHero']);
            Route::delete('/super-admin/branding/hero', [BrandingController::class, 'destroyHero']);
            Route::post('/super-admin/branding/assets/{slot}', [BrandingController::class, 'updateAsset'])->whereIn('slot', ['logo', 'dashboard-hero']);
            Route::delete('/super-admin/branding/assets/{slot}', [BrandingController::class, 'destroyAsset'])->whereIn('slot', ['logo', 'dashboard-hero']);
        });
});
