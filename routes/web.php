<?php

use App\Http\Controllers\Academic\HolidayPageController;
use App\Http\Controllers\Admission\AdmissionPageController;
use App\Http\Controllers\Attendance\AttendanceAlertController;
use App\Http\Controllers\Attendance\AttendanceExcuseController;
use App\Http\Controllers\Attendance\AttendancePageController;
use App\Http\Controllers\Attendance\AttendancePolicyController;
use App\Http\Controllers\Attendance\AttendanceReportController;
use App\Http\Controllers\Attendance\AttendanceReviewController;
use App\Http\Controllers\Attendance\AttendanceSheetController;
use App\Http\Controllers\Attendance\StaffAttendanceController;
use App\Http\Controllers\Curriculum\CurriculumPageController;
use App\Http\Controllers\Enrollment\ClassSectionPageController;
use App\Http\Controllers\Enrollment\EnrollmentPageController;
use App\Http\Controllers\Bank\QuestionBankController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\IdCodes\IdCodesPageController;
use App\Http\Controllers\Imports\ImportPageController;
use App\Http\Controllers\Intelligence\RecommendationController;
use App\Http\Controllers\Leave\LeaveDelegationController;
use App\Http\Controllers\Leave\LeaveNotificationController;
use App\Http\Controllers\Leave\LeavePageController;
use App\Http\Controllers\Leave\LeaveRequestController;
use App\Http\Controllers\Leave\LeaveSettingsController;
use App\Http\Controllers\Organization\BranchStructurePageController;
use App\Http\Controllers\Organization\DirectorateRegistryController;
use App\Http\Controllers\Organization\DirectorateSchoolPageController;
use App\Http\Controllers\Organization\RoomCataloguePageController;
use App\Http\Controllers\Organization\SchoolRegistryController;
use App\Http\Controllers\Results\ResultPublicationController;
use App\Http\Controllers\Results\ResultsPageController;
use App\Http\Controllers\Results\TermResultPublicationController;
use App\Http\Controllers\SchoolContextController;
use App\Http\Controllers\Student\StudentPageController;
use App\Http\Controllers\Teachers\TeacherPageController;
use App\Http\Controllers\Timetable\TimetableEngineController;
use App\Http\Controllers\Timetable\TimetablePageController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    // Legacy /hub bookmarks → dashboard only (no guest workspace).
    Route::get('/hub', function (Request $request) {
        $desktop = $request->boolean('desktop') || $request->boolean('shell');

        return redirect($desktop ? '/dashboard?desktop=1' : route('dashboard'));
    })->name('hub');

    Route::inertia('dashboard', 'dashboard')->name('dashboard');
    Route::post('/context/school', [SchoolContextController::class, 'updateSchool'])->name('context.school');
    Route::post('/context/academic-year', [SchoolContextController::class, 'updateYear'])->name('context.academic-year');
    Route::post('/context/ops-bootstrap', [SchoolContextController::class, 'bootstrapOps'])->name('context.ops-bootstrap');

    Route::prefix('students')->name('students.')->middleware('require.school.context')->group(function (): void {
        Route::get('/', [StudentPageController::class, 'index'])->name('index');
        // The module's overview (cards) opens first; the list is the module's own path.
        Route::get('/overview', [StudentPageController::class, 'index'])->name('overview');
        // «البطاقات التعريفية للطلاب» — print and cut, inside the app (before /{student}).
        Route::get('/cards', [StudentPageController::class, 'cards'])->name('cards');
        Route::post('/', [StudentPageController::class, 'store'])->name('store');
        Route::post('/bulk-status', [StudentPageController::class, 'bulkStatus'])->name('bulk-status');
        Route::put('/{student}', [StudentPageController::class, 'update'])->whereNumber('student')->name('update');
        // «حذف» — safe delete (refused when grades / attendance / results… reference the student).
        Route::post('/{student}/delete', [StudentPageController::class, 'destroy'])->whereNumber('student')->name('delete');
        Route::post('/{student}/documents/upload', [StudentPageController::class, 'uploadDocument'])
            ->whereNumber('student')
            ->name('documents.upload');
        Route::get('/{student}', [StudentPageController::class, 'show'])->name('show');
    });

    Route::prefix('organization')->name('organization.')->middleware('require.school.context')->group(function (): void {
        // «المديريات والمدارس» — directorates → schools → branches (writes below; delete = deactivate).
        Route::get('/directorates-schools', [DirectorateSchoolPageController::class, 'index'])->name('directorates-schools.index');
        // «السنوات الدراسية» (owner's requests, 2026-12-13): the list, each year's page (terms, breaks, other items),
        // states, colours, current year, safe delete.
        Route::get('/academic-years', [\App\Http\Controllers\Academic\AcademicYearPageController::class, 'index'])->name('academic-years.index');
        Route::get('/academic-years/create', [\App\Http\Controllers\Academic\AcademicYearPageController::class, 'create'])->name('academic-years.create');
        Route::get('/academic-years/{year}', [\App\Http\Controllers\Academic\AcademicYearPageController::class, 'show'])->whereNumber('year')->name('academic-years.show');
        Route::post('/academic-years', [\App\Http\Controllers\Academic\AcademicYearPageController::class, 'store'])->name('academic-years.store');
        Route::patch('/academic-years/{year}', [\App\Http\Controllers\Academic\AcademicYearPageController::class, 'update'])->whereNumber('year')->name('academic-years.update');
        Route::post('/academic-years/status', [\App\Http\Controllers\Academic\AcademicYearPageController::class, 'status'])->name('academic-years.status');
        Route::patch('/academic-years/appearance', [\App\Http\Controllers\Academic\AcademicYearPageController::class, 'appearance'])->name('academic-years.appearance');
        Route::post('/academic-years/delete', [\App\Http\Controllers\Academic\AcademicYearPageController::class, 'destroy'])->name('academic-years.delete');
        Route::post('/academic-years/{year}/current', [\App\Http\Controllers\Academic\AcademicYearPageController::class, 'makeCurrent'])->whereNumber('year')->name('academic-years.current');
        Route::post('/schools', [SchoolRegistryController::class, 'store'])->name('schools.store');
        Route::patch('/schools/{school}', [SchoolRegistryController::class, 'update'])
            ->whereNumber('school')
            ->name('schools.update');
        Route::post('/schools/{school}/deactivate', [SchoolRegistryController::class, 'deactivate'])
            ->whereNumber('school')
            ->name('schools.deactivate');
        Route::post('/schools/{school}/reactivate', [SchoolRegistryController::class, 'reactivate'])
            ->whereNumber('school')
            ->name('schools.reactivate');
        Route::post('/schools/{school}/archive', [SchoolRegistryController::class, 'archive'])
            ->whereNumber('school')
            ->name('schools.archive');
        // «حذف» — safe deletes (refused, with the reason, while other data uses the record).
        Route::post('/schools/{school}/delete', [SchoolRegistryController::class, 'destroy'])->whereNumber('school')->name('schools.delete');
        Route::post('/directorates/{directorate}/delete', [DirectorateRegistryController::class, 'destroy'])->whereNumber('directorate')->name('directorates.delete');
        Route::post('/classes/{class}/delete', [ClassSectionPageController::class, 'destroyClass'])->whereNumber('class')->name('classes.delete');
        Route::post('/sections/{section}/delete', [ClassSectionPageController::class, 'destroySection'])->whereNumber('section')->name('sections.delete');
        Route::post('/rooms/{room}/delete', [RoomCataloguePageController::class, 'destroyRoom'])->whereNumber('room')->name('rooms.delete');
        Route::post('/room-types/{type}/delete', [RoomCataloguePageController::class, 'destroyType'])->whereNumber('type')->name('room-types.delete');
        Route::post('/directorates', [DirectorateRegistryController::class, 'store'])->name('directorates.store');
        Route::patch('/directorates/{directorate}', [DirectorateRegistryController::class, 'update'])
            ->whereNumber('directorate')
            ->name('directorates.update');
        Route::post('/directorates/{directorate}/deactivate', [DirectorateRegistryController::class, 'deactivate'])
            ->whereNumber('directorate')
            ->name('directorates.deactivate');
        Route::post('/directorates/{directorate}/reactivate', [DirectorateRegistryController::class, 'reactivate'])
            ->whereNumber('directorate')
            ->name('directorates.reactivate');
        Route::post('/directorates/{directorate}/archive', [DirectorateRegistryController::class, 'archive'])
            ->whereNumber('directorate')
            ->name('directorates.archive');

        // «الفروع والاختصاصات» — branches and departments of the current school («حذف» = safe delete).
        Route::get('/branches', [BranchStructurePageController::class, 'index'])->name('branches.index');
        // «الصفوف والشعب» — classes / sections of the year with capacity and homeroom teacher («حذف» = safe delete).
        Route::get('/classes-sections', [ClassSectionPageController::class, 'index'])->name('classes-sections.index');
        Route::post('/classes', [ClassSectionPageController::class, 'storeClass'])->name('classes.store');
        Route::patch('/classes/{class}', [ClassSectionPageController::class, 'updateClass'])->whereNumber('class')->name('classes.update');
        Route::post('/classes/{class}/deactivate', [ClassSectionPageController::class, 'deactivateClass'])->whereNumber('class')->name('classes.deactivate');
        Route::post('/classes/{class}/reactivate', [ClassSectionPageController::class, 'reactivateClass'])->whereNumber('class')->name('classes.reactivate');
        Route::post('/sections', [ClassSectionPageController::class, 'storeSection'])->name('sections.store');
        Route::patch('/sections/{section}', [ClassSectionPageController::class, 'updateSection'])->whereNumber('section')->name('sections.update');
        Route::post('/sections/{section}/deactivate', [ClassSectionPageController::class, 'deactivateSection'])->whereNumber('section')->name('sections.deactivate');
        Route::post('/sections/{section}/reactivate', [ClassSectionPageController::class, 'reactivateSection'])->whereNumber('section')->name('sections.reactivate');
        Route::patch('/classes-sections/appearance', [ClassSectionPageController::class, 'updateAppearance'])->name('classes-sections.appearance');
        Route::post('/branches', [BranchStructurePageController::class, 'storeBranch'])->name('branches.store');
        Route::patch('/branches/{branch}', [BranchStructurePageController::class, 'updateBranch'])
            ->whereNumber('branch')
            ->name('branches.update');
        Route::post('/branches/{branch}/delete', [BranchStructurePageController::class, 'destroyBranch'])
            ->whereNumber('branch')
            ->name('branches.delete');
        Route::post('/departments', [BranchStructurePageController::class, 'storeDepartment'])->name('departments.store');
        Route::patch('/departments/{department}', [BranchStructurePageController::class, 'updateDepartment'])
            ->whereNumber('department')
            ->name('departments.update');
        Route::post('/departments/delete', [BranchStructurePageController::class, 'destroyDepartments'])
            ->name('departments.delete');

        // «الغرف الدراسية» — rooms and managed room types (source of truth for the timetable; delete = out of service).
        Route::get('/rooms', [RoomCataloguePageController::class, 'index'])->name('rooms.index');
        Route::get('/rooms/overview', [RoomCataloguePageController::class, 'index'])->name('rooms.overview');
        Route::post('/rooms', [RoomCataloguePageController::class, 'storeRoom'])->name('rooms.store');
        Route::patch('/rooms/{room}', [RoomCataloguePageController::class, 'updateRoom'])->whereNumber('room')->name('rooms.update');
        Route::post('/rooms/{room}/status', [RoomCataloguePageController::class, 'changeRoomStatus'])->whereNumber('room')->name('rooms.status');
        Route::post('/room-types', [RoomCataloguePageController::class, 'storeType'])->name('room-types.store');
        Route::patch('/room-types/{type}', [RoomCataloguePageController::class, 'updateType'])->whereNumber('type')->name('room-types.update');
        Route::post('/room-types/{type}/status', [RoomCataloguePageController::class, 'changeTypeStatus'])->whereNumber('type')->name('room-types.status');
        // «الاختصار واللون» of a branch / department / room / room type (the timetable's context menu uses it too).
        Route::patch('/appearance', [RoomCataloguePageController::class, 'updateAppearance'])->name('appearance.update');
        // «ترويسة الصفحات»: the school's one heading, shown on every page (`organization.heading.manage`).
        Route::put('/page-heading', [\App\Http\Controllers\Organization\PageHeadingController::class, 'update'])->name('page-heading.update');
    });

    Route::prefix('admission')->name('admission.')->middleware('require.school.context')->group(function (): void {
        Route::get('/', [AdmissionPageController::class, 'index'])->name('index');
        Route::get('/drafts', [AdmissionPageController::class, 'drafts'])->name('drafts');
        Route::get('/submitted', [AdmissionPageController::class, 'submitted'])->name('submitted');
        Route::get('/under-review', [AdmissionPageController::class, 'underReview'])->name('under-review');
        Route::get('/interview', [AdmissionPageController::class, 'interview'])->name('interview');
        Route::get('/waitlisted', [AdmissionPageController::class, 'waitlisted'])->name('waitlisted');
        Route::get('/accepted', [AdmissionPageController::class, 'accepted'])->name('accepted');
        Route::get('/withdrawn', [AdmissionPageController::class, 'withdrawn'])->name('withdrawn');
        Route::get('/rejected', [AdmissionPageController::class, 'rejected'])->name('rejected');
        Route::get('/converted', [AdmissionPageController::class, 'converted'])->name('converted');
        // «متابعة طلبات التقديم»: a full page with its own ribbon (was a window over the admission page).
        Route::get('/follow-up', [AdmissionPageController::class, 'followUp'])->name('follow-up');
        // Its derived list: the applications of one category (or all), filtered and paged.
        Route::get('/follow-up/list', [AdmissionPageController::class, 'followUpList'])->name('follow-up.list');
        // One application of the follow-up roster: data, documents, history and its status actions.
        Route::get('/follow-up/applications/{application}', [AdmissionPageController::class, 'followUpShow'])
            ->whereNumber('application')
            ->name('follow-up.show');
        Route::post('/periods', [AdmissionPageController::class, 'storePeriod'])->name('periods.store');
        Route::put('/periods/{period}', [AdmissionPageController::class, 'updatePeriod'])
            ->whereNumber('period')
            ->name('periods.update');
        Route::patch('/periods/{period}/status', [AdmissionPageController::class, 'changePeriodStatus'])
            ->whereNumber('period')
            ->name('periods.status');
        Route::post('/periods/{period}/archive', [AdmissionPageController::class, 'archivePeriod'])
            ->whereNumber('period')
            ->name('periods.archive');
        Route::post('/periods/{period}/delete', [AdmissionPageController::class, 'destroyPeriod'])->whereNumber('period')->name('periods.delete');
        Route::post('/applications', [AdmissionPageController::class, 'storeApplication'])->name('applications.store');
        Route::post('/applications/register-student', [AdmissionPageController::class, 'registerStudent'])
            ->name('applications.register-student');
        Route::put('/applications/follow-up', [AdmissionPageController::class, 'updateFollowUp'])
            ->name('applications.follow-up');
        Route::put('/applications/{application}', [AdmissionPageController::class, 'updateApplication'])
            ->whereNumber('application')
            ->name('applications.update');
        Route::post('/applications/bulk-transition', [AdmissionPageController::class, 'bulkTransition'])
            ->name('applications.bulk-transition');
        Route::post('/applications/{application}/transition', [AdmissionPageController::class, 'transition'])
            ->whereNumber('application')
            ->name('applications.transition');
        Route::post('/applications/{application}/convert', [AdmissionPageController::class, 'convert'])
            ->whereNumber('application')
            ->name('applications.convert');
        Route::post('/applications/{application}/documents', [AdmissionPageController::class, 'storeDocument'])
            ->whereNumber('application')
            ->name('applications.documents.store');
    });

    Route::prefix('enrollments')->name('enrollments.')->middleware('require.school.context')->group(function (): void {
        Route::get('/', [EnrollmentPageController::class, 'index'])->name('index');
        Route::get('/overview', [EnrollmentPageController::class, 'index'])->name('overview');
        Route::get('/create', [EnrollmentPageController::class, 'create'])->name('create');
        Route::post('/', [EnrollmentPageController::class, 'store'])->name('store');
        Route::post('/bulk', [EnrollmentPageController::class, 'bulkStore'])->name('bulk-store');
        Route::post('/bulk-status', [EnrollmentPageController::class, 'bulkStatus'])->name('bulk-status');
        Route::post('/bulk-placement', [EnrollmentPageController::class, 'bulkPlacement'])->name('bulk-placement');
        Route::get('/{enrollment}', [EnrollmentPageController::class, 'show'])->name('show');
        Route::get('/{enrollment}/edit', [EnrollmentPageController::class, 'edit'])->name('edit');
        Route::put('/{enrollment}', [EnrollmentPageController::class, 'update'])->name('update');
    });

    Route::prefix('attendance')->name('attendance.')->middleware('require.school.context')->group(function (): void {
        // Attendance & absence management (teacher day → sheet → review), staff, excuses, reports, alerts, policy.
        Route::get('/my', [AttendanceSheetController::class, 'myDay'])->name('my');
        Route::post('/lessons/open', [AttendanceSheetController::class, 'openLesson'])->name('lessons.open');
        Route::post('/lessons/exceptional', [AttendanceSheetController::class, 'openExceptional'])->name('lessons.exceptional');
        Route::get('/sheets/{session}', [AttendanceSheetController::class, 'show'])->whereNumber('session')->name('sheets.show');
        Route::post('/sheets/{session}/draft', [AttendanceSheetController::class, 'saveDraft'])->whereNumber('session')->name('sheets.draft');
        Route::post('/sheets/{session}/submit', [AttendanceSheetController::class, 'submit'])->whereNumber('session')->name('sheets.submit');
        Route::post('/sheets/{session}/review', [AttendanceSheetController::class, 'review'])->whereNumber('session')->name('sheets.review');
        Route::post('/sheets/{session}/students/{student}/correct', [AttendanceSheetController::class, 'correct'])
            ->whereNumber(['session', 'student'])->name('sheets.correct');
        Route::get('/review', [AttendanceReviewController::class, 'index'])->name('review');
        Route::post('/review/bulk-approve', [AttendanceReviewController::class, 'bulkApprove'])->name('review.bulk-approve');
        Route::get('/dashboard', [AttendanceReviewController::class, 'dashboard'])->name('dashboard');
        Route::get('/excuses', [AttendanceExcuseController::class, 'index'])->name('excuses.index');
        Route::post('/excuses', [AttendanceExcuseController::class, 'store'])->name('excuses.store');
        Route::post('/excuses/{excuse}/decide', [AttendanceExcuseController::class, 'decide'])->whereNumber('excuse')->name('excuses.decide');
        Route::get('/staff', [StaffAttendanceController::class, 'index'])->name('staff.index');
        Route::post('/staff', [StaffAttendanceController::class, 'store'])->name('staff.store');
        Route::post('/staff/check-in', [StaffAttendanceController::class, 'checkIn'])->middleware('throttle:10,1')->name('staff.check-in');
        Route::post('/staff/codes', [StaffAttendanceController::class, 'issueCode'])->middleware('throttle:20,1')->name('staff.codes');
        Route::post('/staff/nfc-token', [StaffAttendanceController::class, 'issueNfcToken'])->middleware('throttle:10,1')->name('staff.nfc-token');
        Route::post('/staff/teachers/{teacher}/account', [StaffAttendanceController::class, 'linkAccount'])->whereNumber('teacher')->name('staff.teacher-account');
        Route::get('/reports', [AttendanceReportController::class, 'index'])->name('reports');
        Route::get('/reports/export', [AttendanceReportController::class, 'export'])->middleware('throttle:20,1')->name('reports.export');
        Route::post('/reports/exports', [AttendanceReportController::class, 'requestExport'])->middleware('throttle:10,1')->name('reports.exports.store');
        Route::get('/reports/exports/{export}/download', [AttendanceReportController::class, 'download'])->whereNumber('export')->name('reports.exports.download');
        Route::get('/alerts', [AttendanceAlertController::class, 'index'])->name('alerts.index');
        Route::post('/alerts/detect', [AttendanceAlertController::class, 'detect'])->middleware('throttle:6,1')->name('alerts.detect');
        Route::post('/alerts/{alert}', [AttendanceAlertController::class, 'update'])->whereNumber('alert')->name('alerts.update');
        Route::get('/settings', [AttendancePolicyController::class, 'edit'])->name('settings');
        Route::post('/settings', [AttendancePolicyController::class, 'update'])->name('settings.update');

        // The module's overview: a card per section of the side rail.
        Route::inertia('/overview', 'attendance/overview')->name('overview');
        Route::get('/', [AttendancePageController::class, 'index'])->name('index');
        Route::get('/create', [AttendancePageController::class, 'create'])->name('create');
        Route::post('/', [AttendancePageController::class, 'store'])->name('store');
        Route::get('/{session}', [AttendancePageController::class, 'show'])->name('show');
        Route::get('/{session}/mark', [AttendancePageController::class, 'markForm'])->name('mark');
        Route::post('/{session}/mark', [AttendancePageController::class, 'markStore'])->name('mark.store');
        Route::post('/{session}/close', [AttendancePageController::class, 'close'])->name('close');
    });

    // «الأرقام التعريفية» (2026-12-13): codes for students, teachers and staff duties; per category the first letter and validity.
    Route::prefix('id-codes')->name('id-codes.')->middleware('require.school.context')->group(function (): void {
        Route::get('/', [IdCodesPageController::class, 'index'])->name('index');
        Route::get('/duties/cards', [IdCodesPageController::class, 'dutyCards'])->name('duties.cards');
        Route::post('/issue', [IdCodesPageController::class, 'issue'])->name('issue');
        Route::post('/revoke', [IdCodesPageController::class, 'revoke'])->name('revoke');
        Route::post('/categories', [IdCodesPageController::class, 'storeCategory'])->name('categories.store');
        Route::patch('/categories/{category}', [IdCodesPageController::class, 'updateCategory'])->whereNumber('category')->name('categories.update');
        Route::post('/duties', [IdCodesPageController::class, 'storeDuty'])->name('duties.store');
        Route::post('/duties/{duty}/end', [IdCodesPageController::class, 'endDuty'])->whereNumber('duty')->name('duties.end');
    });

    Route::prefix('teachers')->name('teachers.')->middleware('require.school.context')->group(function (): void {
        Route::get('/', [TeacherPageController::class, 'index'])->name('index');
        Route::get('/overview', [TeacherPageController::class, 'index'])->name('overview');
        // «البطاقات التعريفية للمعلمين» — print and cut, inside the app.
        Route::get('/cards', [TeacherPageController::class, 'cards'])->name('cards');
        Route::get('/{teacher}', [TeacherPageController::class, 'show'])->whereNumber('teacher')->name('show');
        Route::post('/', [TeacherPageController::class, 'store'])->name('store');
        Route::patch('/{teacher}', [TeacherPageController::class, 'update'])->whereNumber('teacher')->name('update');
        Route::patch('/{teacher}/appearance', [TeacherPageController::class, 'updateAppearance'])->whereNumber('teacher')->name('appearance');
        Route::post('/{teacher}/deactivate', [TeacherPageController::class, 'deactivate'])->whereNumber('teacher')->name('deactivate');
        Route::post('/{teacher}/reactivate', [TeacherPageController::class, 'reactivate'])->whereNumber('teacher')->name('reactivate');
        // «حذف» — safe delete (refused when schedules / attendance / leave… reference the teacher).
        Route::post('/{teacher}/delete', [TeacherPageController::class, 'destroy'])->whereNumber('teacher')->name('delete');
        Route::post('/{teacher}/subjects', [TeacherPageController::class, 'assignSubject'])->whereNumber('teacher')->name('subjects.assign');
        Route::post('/{teacher}/subjects/unlink', [TeacherPageController::class, 'unlinkSubject'])->whereNumber('teacher')->name('subjects.unlink');
        Route::post('/bulk-status', [TeacherPageController::class, 'bulkStatus'])->name('bulk-status');
        Route::post('/bulk-employment-type', [TeacherPageController::class, 'bulkEmploymentType'])->name('bulk-employment-type');
        // «تعيين رقم جديد» (generated «الرقم التعريفي») and «قفل» (no sign-in through the link).
        Route::post('/{teacher}/new-code', [TeacherPageController::class, 'assignNewCode'])->whereNumber('teacher')->name('new-code');
        Route::post('/access-lock', [TeacherPageController::class, 'accessLock'])->name('access-lock');
        Route::post('/{teacher}/assignments', [TeacherPageController::class, 'addAssignment'])->whereNumber('teacher')->name('assignments.add');
        Route::post('/{teacher}/assignments/{assignment}/end', [TeacherPageController::class, 'endAssignment'])
            ->whereNumber('teacher')
            ->whereNumber('assignment')
            ->name('assignments.end');
    });

    Route::prefix('timetable')->name('timetable.')->middleware('require.school.context')->group(function (): void {
        Route::get('/', [TimetablePageController::class, 'index'])->name('index');
        Route::get('/{schedule}', [TimetablePageController::class, 'show'])->whereNumber('schedule')->name('show');
        Route::post('/periods', [TimetablePageController::class, 'storePeriod'])->name('periods.store');
        Route::post('/periods/arrange', [TimetablePageController::class, 'arrangeDay'])->name('periods.arrange');
        Route::post('/periods/reshape', [TimetablePageController::class, 'reshapeDay'])->name('periods.reshape');
        Route::patch('/periods/{period}', [TimetablePageController::class, 'updatePeriod'])->whereNumber('period')->name('periods.update');
        Route::post('/schedules', [TimetablePageController::class, 'storeSchedule'])->name('schedules.store');
        Route::patch('/schedules/{schedule}', [TimetablePageController::class, 'updateSchedule'])->whereNumber('schedule')->name('schedules.update');
        Route::post('/schedules/{schedule}/cancel', [TimetablePageController::class, 'cancelSchedule'])->whereNumber('schedule')->name('schedules.cancel');
        Route::post('/schedules/{schedule}/swap', [TimetablePageController::class, 'swapSchedules'])->whereNumber('schedule')->name('schedules.swap');
        Route::post('/schedules/{schedule}/shift', [TimetablePageController::class, 'shiftSchedule'])->whereNumber('schedule')->name('schedules.shift');
        Route::post('/schedules/auto-place', [TimetablePageController::class, 'autoPlace'])->name('schedules.auto');
        // Timetable engine (docs/timetable): configuration, generation runs, locks, versions, student view, export.
        Route::post('/schedules/lock', [TimetableEngineController::class, 'lockSchedules'])->name('schedules.lock');
        Route::post('/schedules/{schedule}/substitute', [TimetablePageController::class, 'storeException'])->whereNumber('schedule')->name('schedules.substitute');
        Route::post('/settings', [TimetableEngineController::class, 'saveSettings'])->name('settings.save');
        Route::post('/activities', [TimetableEngineController::class, 'storeActivity'])->name('activities.store');
        Route::post('/activities/sync', [TimetableEngineController::class, 'syncActivities'])->name('activities.sync');
        Route::patch('/activities/{activity}', [TimetableEngineController::class, 'updateActivity'])->whereNumber('activity')->name('activities.update');
        Route::post('/activities/{activity}/end', [TimetableEngineController::class, 'endActivity'])->whereNumber('activity')->name('activities.end');
        Route::post('/divisions', [TimetableEngineController::class, 'storeDivision'])->name('divisions.store');
        Route::post('/divisions/{division}/end', [TimetableEngineController::class, 'endDivision'])->whereNumber('division')->name('divisions.end');
        Route::post('/availability', [TimetableEngineController::class, 'saveAvailability'])->name('availability.save');
        Route::post('/places/rooms', [TimetableEngineController::class, 'storeRoom'])->name('places.rooms.store');
        Route::patch('/places/rooms/{room}', [TimetableEngineController::class, 'updateRoom'])->whereNumber('room')->name('places.rooms.update');
        Route::post('/places/workshops', [TimetableEngineController::class, 'storeWorkshop'])->name('places.workshops.store');
        Route::patch('/places/workshops/{workshop}', [TimetableEngineController::class, 'updateWorkshop'])->whereNumber('workshop')->name('places.workshops.update');
        Route::post('/places/status', [TimetableEngineController::class, 'changePlaceStatus'])->name('places.status');
        Route::post('/rules', [TimetableEngineController::class, 'storeRule'])->name('rules.store');
        Route::post('/rules/{rule}/end', [TimetableEngineController::class, 'endRule'])->whereNumber('rule')->name('rules.end');
        Route::post('/runs', [TimetableEngineController::class, 'storeRun'])->name('runs.store');
        Route::post('/test/marks', [TimetableEngineController::class, 'markTestIssue'])->name('test.marks');
        Route::post('/display', [TimetableEngineController::class, 'saveDisplay'])->name('display.save');
        Route::post('/runs/{run}/cancel', [TimetableEngineController::class, 'cancelRun'])->whereNumber('run')->name('runs.cancel');
        Route::post('/runs/{run}/apply', [TimetableEngineController::class, 'applyRun'])->whereNumber('run')->name('runs.apply');
        Route::post('/runs/{run}/discard', [TimetableEngineController::class, 'discardRun'])->whereNumber('run')->name('runs.discard');
        Route::post('/versions', [TimetableEngineController::class, 'storeVersion'])->name('versions.store');
        Route::post('/versions/{version}/submit', [TimetableEngineController::class, 'submitVersion'])->whereNumber('version')->name('versions.submit');
        Route::post('/versions/{version}/decide', [TimetableEngineController::class, 'decideVersion'])->whereNumber('version')->name('versions.decide');
        Route::post('/versions/{version}/publish', [TimetableEngineController::class, 'publishVersion'])->whereNumber('version')->name('versions.publish');
        Route::post('/versions/{version}/archive', [TimetableEngineController::class, 'archiveVersion'])->whereNumber('version')->name('versions.archive');
        Route::post('/versions/{version}/restore', [TimetableEngineController::class, 'restoreVersion'])->whereNumber('version')->name('versions.restore');
        Route::get('/students/{student}', [TimetablePageController::class, 'student'])->whereNumber('student')->name('students.show');
        Route::get('/export', [TimetablePageController::class, 'export'])->name('export');
    });

    // «مركز الاستيراد» — Excel / CSV import (template → upload → preview → commit → report).
    Route::prefix('imports')->name('imports.')->middleware('require.school.context')->group(function (): void {
        Route::get('/', [ImportPageController::class, 'index'])->name('index');
        Route::get('/templates/{kind}', [ImportPageController::class, 'template'])->whereIn('kind', ['teachers', 'structure', 'students', 'subjects'])->name('template');
        Route::post('/batches/{batch}/commit', [ImportPageController::class, 'commit'])->whereNumber('batch')->name('commit');
        Route::post('/batches/{batch}/cancel', [ImportPageController::class, 'cancel'])->whereNumber('batch')->name('cancel');
        Route::get('/batches/{batch}/errors', [ImportPageController::class, 'errors'])->whereNumber('batch')->name('errors');
        Route::post('/{kind}', [ImportPageController::class, 'store'])->whereIn('kind', ['teachers', 'structure', 'students', 'subjects'])->name('store');
    });

    Route::prefix('curriculum')->name('curriculum.')->middleware('require.school.context')->group(function (): void {
        Route::get('/', [CurriculumPageController::class, 'index'])->name('index');
        Route::get('/overview', [CurriculumPageController::class, 'index'])->name('overview');
        // «المناهج» is its own page (and overview), apart from «المواد» (/curriculum).
        Route::get('/curricula', [CurriculumPageController::class, 'index'])->name('curricula.index');
        Route::get('/curricula/overview', [CurriculumPageController::class, 'index'])->name('curricula.overview');
        // «كل المناهج»: every curriculum as on its own page, in order.
        Route::get('/curricula/all', [CurriculumPageController::class, 'allCurricula'])->name('curricula.all');
        Route::get('/curricula/{curriculum}', [CurriculumPageController::class, 'show'])
            ->whereNumber('curriculum')
            ->name('show');
        Route::post('/curricula', [CurriculumPageController::class, 'storeCurriculum'])->name('curricula.store');
        // «تعديل منهج»: the whole curriculum (place, subjects, teachers) in one step.
        Route::put('/curricula/{curriculum}/full', [CurriculumPageController::class, 'syncCurriculum'])
            ->whereNumber('curriculum')
            ->name('curricula.sync');
        Route::patch('/curricula/{curriculum}', [CurriculumPageController::class, 'updateCurriculum'])
            ->whereNumber('curriculum')
            ->name('curricula.update');
        Route::post('/curricula/{curriculum}/deactivate', [CurriculumPageController::class, 'deactivateCurriculum'])
            ->whereNumber('curriculum')
            ->name('curricula.deactivate');
        Route::post('/curricula/{curriculum}/reactivate', [CurriculumPageController::class, 'reactivateCurriculum'])
            ->whereNumber('curriculum')
            ->name('curricula.reactivate');
        Route::post('/curricula/{curriculum}/apply-to-enrollments', [CurriculumPageController::class, 'applyCurriculumToEnrollments'])
            ->whereNumber('curriculum')
            ->name('curricula.apply-to-enrollments');
        Route::post('/curricula/{curriculum}/subjects', [CurriculumPageController::class, 'storeCurriculumSubject'])
            ->whereNumber('curriculum')
            ->name('curriculum_subjects.store');
        Route::post('/curriculum-subjects/{link}/deactivate', [CurriculumPageController::class, 'deactivateCurriculumSubject'])
            ->whereNumber('link')
            ->name('curriculum_subjects.deactivate');
        Route::post('/curriculum-subjects/{link}/reactivate', [CurriculumPageController::class, 'reactivateCurriculumSubject'])
            ->whereNumber('link')
            ->name('curriculum_subjects.reactivate');
        // «حذف» — safe deletes (refused, with the reason, while other data uses the record).
        Route::post('/subjects/{subject}/delete', [CurriculumPageController::class, 'destroySubject'])->whereNumber('subject')->name('subjects.delete');
        Route::post('/curricula/{curriculum}/delete', [CurriculumPageController::class, 'destroyCurriculum'])->whereNumber('curriculum')->name('curricula.delete');
        Route::post('/curriculum-subjects/{link}/delete', [CurriculumPageController::class, 'destroyCurriculumSubject'])->whereNumber('link')->name('curriculum_subjects.delete');
        Route::post('/curricula/{curriculum}/subjects/{subject}/delete', [CurriculumPageController::class, 'destroyCurriculumSubjectPair'])
            ->whereNumber(['curriculum', 'subject'])
            ->name('curriculum_subjects.delete-pair');
        Route::post('/prerequisites/{prerequisite}/delete', [CurriculumPageController::class, 'destroyPrerequisite'])->whereNumber('prerequisite')->name('prerequisites.delete');
        // «نظري / عملي» hours of a subject in a curriculum (weekly hours = their sum).
        Route::patch('/curriculum-subjects/{link}/hours', [CurriculumPageController::class, 'updateCurriculumSubjectHours'])
            ->whereNumber('link')
            ->name('curriculum_subjects.hours');
        // «المدرسون» of a subject in a curriculum: main (or only) teacher, then assistants.
        Route::post('/curriculum-subjects/{link}/teachers', [CurriculumPageController::class, 'storeCurriculumTeacher'])
            ->whereNumber('link')
            ->name('curriculum_subjects.teachers.store');
        Route::post('/curriculum-subjects/{link}/teachers/{assignment}/end', [CurriculumPageController::class, 'endCurriculumTeacher'])
            ->whereNumber(['link', 'assignment'])
            ->name('curriculum_subjects.teachers.end');
        Route::post('/subjects', [CurriculumPageController::class, 'storeSubject'])->name('subjects.store');
        Route::patch('/subjects/{subject}', [CurriculumPageController::class, 'updateSubject'])
            ->whereNumber('subject')
            ->name('subjects.update');
        Route::post('/subjects/{subject}/deactivate', [CurriculumPageController::class, 'deactivateSubject'])
            ->whereNumber('subject')
            ->name('subjects.deactivate');
        Route::post('/subjects/{subject}/reactivate', [CurriculumPageController::class, 'reactivateSubject'])
            ->whereNumber('subject')
            ->name('subjects.reactivate');
        Route::post('/subjects/{subject}/prerequisites', [CurriculumPageController::class, 'storePrerequisite'])
            ->whereNumber('subject')
            ->name('prerequisites.store');
        Route::post('/prerequisites/{prerequisite}/deactivate', [CurriculumPageController::class, 'deactivatePrerequisite'])
            ->whereNumber('prerequisite')
            ->name('prerequisites.deactivate');
        Route::post('/prerequisites/{prerequisite}/reactivate', [CurriculumPageController::class, 'reactivatePrerequisite'])
            ->whereNumber('prerequisite')
            ->name('prerequisites.reactivate');
        Route::post('/enrollments/{enrollment}/subjects', [CurriculumPageController::class, 'assignEnrollmentSubject'])
            ->whereNumber('enrollment')
            ->name('enrollment_subjects.store');
        // «إلغاء» a subject of a student (status, never a delete; the automatic application does not bring it back).
        Route::post('/enrollment-subjects/{link}/deactivate', [CurriculumPageController::class, 'deactivateEnrollmentSubject'])
            ->whereNumber('link')
            ->name('enrollment_subjects.deactivate');
    });

    Route::prefix('results')->name('results.')->middleware('require.school.context')->group(function (): void {
        Route::get('/', [ResultsPageController::class, 'index'])->name('index');
        // «إدخال الدرجات / إعلان النتائج للطلبة» (2026-11-28): the cyber_security window tab's layout only — no data, saves nothing.
        Route::get('/entry-window', [ResultsPageController::class, 'entryWindow'])->name('entry_window');
        // Stored settings of the results pages (owner's request, 2026-12-01).
        Route::post('/settings/{page}', [\App\Http\Controllers\Results\ResultsSettingsController::class, 'save'])
            ->where('page', 'entry-window|teacher-access|student-view|teacher-permissions|appeals|card-settings|teacher-view')
            ->name('settings.save');
        // «روابط الدخول للمدرسين والطلاب» (2026-11-29): the cyber_security links tab — the addresses only, reads nothing.
        Route::get('/links', [ResultsPageController::class, 'links'])->name('links');
        // «دخول الطلاب وعرض النتائج» (2026-12-07): the figures, then the students (?state= one of the figures).
        Route::get('/student-access', [ResultsPageController::class, 'studentAccess'])->name('student_access');
        Route::get('/student-access/students', [ResultsPageController::class, 'studentAccessList'])->name('student_access.list');
        // «صلاحيات المدرسين» (2026-11-29): the cyber_security teachers tab's layout — reads nothing, saves nothing yet.
        Route::get('/teacher-access', [ResultsPageController::class, 'teacherAccess'])->name('teacher_access');
        // «ما يراه الطالب في النتيجة» (2026-11-29): the cyber_security students tab's layout — reads nothing, saves nothing yet.
        Route::get('/student-view', [ResultsPageController::class, 'studentView'])->name('student_view');
        // «الصلاحيات الفردية لمدرس» (2026-11-29): the cyber_security permissions tab — the school's teachers (read only).
        Route::get('/teacher-permissions', [ResultsPageController::class, 'teacherPermissions'])->name('teacher_permissions');
        // «اعتراضات الطلاب» (2026-11-29): the cyber_security appeals tab's layout — reads nothing, saves nothing yet.
        Route::get('/appeals', [ResultsPageController::class, 'appeals'])->name('appeals');
        // «إعدادات نتائج الطلبة» (2026-11-29): the cyber_security result card tab's layout — reads nothing, saves nothing yet.
        Route::get('/card-settings', [ResultsPageController::class, 'cardSettings'])->name('card_settings');
        // «ما يراه المدرسون من نتائج طلابهم» (2026-11-29): the cyber_security teacher-view tab's layout — reads nothing, saves nothing yet.
        Route::get('/teacher-view', [ResultsPageController::class, 'teacherView'])->name('teacher_view');
        // «نسب إنجاز إدخال الدرجات» (2026-11-29): classes, subjects, teachers and section counts (read only; no marks).
        Route::get('/entry-progress', [ResultsPageController::class, 'entryProgress'])->name('entry_progress');
        // «النتائج» (2026-11-29; DEC-077 2026-12-06): the teachers' entry sheet on the gradebook's source.
        // Moved into «نظام الدرجات» › «نتائج الطلاب» (owner's request, 2026-12-07): the old address keeps working.
        Route::get('/sheet', static fn (\Illuminate\Http\Request $request) => redirect()->route('exams.transcript.sheet', $request->query()))->name('sheet');
        // «النتائج» sheet: a subject's marks in an entry period, and «إرسال للاعتماد» — the gradebook's commands (DEC-077).
        Route::post('/sheet/marks', [ResultsPageController::class, 'storeMark'])->name('sheet.marks.store');
        Route::post('/sheet/submit', [ResultsPageController::class, 'submitSheet'])->name('sheet.submit');
        // The exam-path correction of DEC-060 is retired (DEC-077): an approved sheet is corrected on /exams.
        Route::post('/sheet/marks/{grade}/correct', [ResultsPageController::class, 'correctMark'])->whereNumber('grade')->name('sheet.marks.correct');
        // «التقارير الأكاديمية» (2026-11-30): structure, teachers and counts (read only; marks are not read).
        // «التقارير الأكاديمية» moved into «نظام الدرجات» › «التقارير» (owner's request, 2026-12-07).
        // «تقارير الطلاب» (owner's request, 2026-12-08): «النتائج»'s reports are the students' reports.
        // «تقارير الطلاب» live here only, in the «النتائج» shell (owner's request, 2026-12-09).
        Route::get('/reports', [\App\Http\Controllers\Grading\GradingPageController::class, 'studentReports'])->name('reports');
        Route::get('/show', [ResultsPageController::class, 'show'])->name('show');
        Route::get('/term', [ResultsPageController::class, 'term'])->name('term');
        Route::get('/transcript', [ResultsPageController::class, 'transcript'])->name('transcript');
        // EXAMIS U-01 — publish / withdraw official annual results and year GPAs of a class.
        Route::get('/publications', [ResultPublicationController::class, 'index'])->name('publications.index');
        Route::post('/publications', [ResultPublicationController::class, 'store'])->name('publications.store');
        Route::post('/publications/{publication}/withdraw', [ResultPublicationController::class, 'withdraw'])
            ->whereNumber('publication')
            ->name('publications.withdraw');
        // EXAMIS U-03 — publish official term results (one term + subject) of a class; withdrawal above.
        Route::get('/term-publications', [TermResultPublicationController::class, 'index'])->name('term_publications.index');
        Route::post('/term-publications', [TermResultPublicationController::class, 'store'])->name('term_publications.store');
        // «نشر النتائج للطلاب» from «نظام الدرجات» (DEC-077 phase 4): a section's calculated results, a period or the final one.
        Route::get('/grading-publications', [\App\Http\Controllers\Results\GradingPublicationController::class, 'index'])->name('grading_publications.index');
        Route::post('/grading-publications', [\App\Http\Controllers\Results\GradingPublicationController::class, 'store'])->name('grading_publications.store');
    });

    // «المستخدمون والصلاحيات» (owner's request, 2026-12-09 — PD-013..PD-017): accounts, roles, the permission catalog,
    // the teachers' accounts and the activity log. Each route's permission is in PermissionCatalog::ROUTES.
    Route::prefix('users')->name('users.')->middleware('require.school.context')->group(function (): void {
        Route::get('/', [\App\Http\Controllers\Users\UsersPageController::class, 'index'])->name('index');
        Route::get('/list', [\App\Http\Controllers\Users\UsersPageController::class, 'list'])->name('list');
        Route::get('/roles', [\App\Http\Controllers\Users\UsersPageController::class, 'roles'])->name('roles');
        Route::get('/permissions', [\App\Http\Controllers\Users\UsersPageController::class, 'permissions'])->name('permissions');
        Route::get('/teachers', [\App\Http\Controllers\Users\UsersPageController::class, 'teachers'])->name('teachers');
        Route::get('/activity', [\App\Http\Controllers\Users\UsersPageController::class, 'activity'])->name('activity');
        Route::middleware('throttle:60,1')->group(function (): void {
            Route::post('/accounts', [\App\Http\Controllers\Users\UsersActionController::class, 'store'])->name('accounts.store');
            Route::post('/accounts/status', [\App\Http\Controllers\Users\UsersActionController::class, 'status'])->name('accounts.status');
            Route::post('/accounts/password', [\App\Http\Controllers\Users\UsersActionController::class, 'password'])->name('accounts.password');
            Route::post('/accounts/roles', [\App\Http\Controllers\Users\UsersActionController::class, 'roles'])->name('accounts.roles');
            Route::post('/accounts/departments', [\App\Http\Controllers\Users\UsersActionController::class, 'departments'])->name('accounts.departments');
            Route::post('/accounts/sessions', [\App\Http\Controllers\Users\UsersActionController::class, 'sessions'])->name('accounts.sessions');
            Route::post('/accounts/{user}', [\App\Http\Controllers\Users\UsersActionController::class, 'update'])->whereNumber('user')->name('accounts.update');
            Route::post('/roles', [\App\Http\Controllers\Users\UsersActionController::class, 'storeRole'])->name('roles.store');
            Route::post('/roles/status', [\App\Http\Controllers\Users\UsersActionController::class, 'roleStatus'])->name('roles.status');
            Route::post('/roles/{role}/permissions', [\App\Http\Controllers\Users\UsersActionController::class, 'rolePermissions'])->whereNumber('role')->name('roles.permissions');
            Route::post('/roles/{role}', [\App\Http\Controllers\Users\UsersActionController::class, 'updateRole'])->whereNumber('role')->name('roles.update');
            Route::post('/teacher-accounts', [\App\Http\Controllers\Users\UsersActionController::class, 'teacherAccounts'])->name('teachers.accounts');
        });
    });

    // «اللجنة الامتحانية» (owner's request, 2026-12-09 — PD-013, PD-016): committees and members, entry deadlines and
    // extensions, monitoring, audit, notices and reports. Each route's permission is in PermissionCatalog::ROUTES.
    Route::prefix('committee')->name('committee.')->middleware('require.school.context')->group(function (): void {
        $c = \App\Http\Controllers\Committee\CommitteePageController::class;
        $a = \App\Http\Controllers\Committee\CommitteeActionController::class;
        Route::get('/', [$c, 'index'])->name('index');
        Route::get('/dashboard', [$c, 'dashboard'])->name('dashboard');
        Route::get('/committees', [$c, 'committees'])->name('committees');
        Route::get('/deadlines', [$c, 'deadlines'])->name('deadlines');
        Route::get('/monitor', [$c, 'monitor'])->name('monitor');
        Route::get('/review', [$c, 'review'])->name('review');
        Route::get('/notices', [$c, 'notices'])->name('notices');
        Route::get('/reports', [$c, 'reports'])->name('reports');
        Route::get('/minutes', [$c, 'minutes'])->name('minutes');
        Route::get('/inbox', [$c, 'inbox'])->name('inbox');
        Route::middleware('throttle:60,1')->group(function () use ($a): void {
            Route::post('/committees', [$a, 'storeCommittee'])->name('committees.store');
            Route::post('/committees/status', [$a, 'committeesStatus'])->name('committees.status');
            Route::post('/committees/{committee}', [$a, 'updateCommittee'])->whereNumber('committee')->name('committees.update');
            Route::post('/members', [$a, 'addMembers'])->name('members.store');
            Route::post('/members/end', [$a, 'endMembers'])->name('members.end');
            Route::post('/deadlines', [$a, 'storeDeadline'])->name('deadlines.store');
            Route::post('/deadlines/cancel', [$a, 'cancelDeadlines'])->name('deadlines.cancel');
            Route::post('/deadlines/{deadline}', [$a, 'updateDeadline'])->whereNumber('deadline')->name('deadlines.update');
            Route::post('/extensions', [$a, 'grantExtension'])->name('extensions.store');
            Route::post('/extensions/revoke', [$a, 'revokeExtensions'])->name('extensions.revoke');
            Route::post('/audits', [$a, 'audit'])->name('sheets.audit');
            Route::post('/notices', [$a, 'sendNotice'])->name('notices.store');
            Route::post('/inbox/read', [$a, 'markRead'])->name('inbox.read');
        });
    });

    // «نظام الدرجات» (ADR-026, DEC-067): grades, assessment periods, schemes, gradebook, approval and results — no
    // examination management. Every page checks grades.view; every write is a FormRequest + an idempotent command.
    Route::prefix('exams')->name('exams.')->middleware('require.school.context')->group(function (): void {
        Route::get('/', [\App\Http\Controllers\Grading\GradingPageController::class, 'index'])->name('index');
        // «لوحة الدرجات» (owner's request, 2026-12-08): its own page again, opened from the home's card.
        Route::get('/dashboard', [\App\Http\Controllers\Grading\GradingPageController::class, 'dashboard'])->name('dashboard');
        Route::get('/gradebook', [\App\Http\Controllers\Grading\GradingPageController::class, 'gradebook'])->name('gradebook');
        Route::get('/gradebook/export', [\App\Http\Controllers\Grading\GradingActionController::class, 'exportGradebook'])->name('gradebook.export');
        Route::post('/gradebook/save', [\App\Http\Controllers\Grading\GradingActionController::class, 'saveMarks'])->middleware('throttle:120,1')->name('gradebook.save');
        Route::post('/gradebook/sheets/{sheet}/transition', [\App\Http\Controllers\Grading\GradingActionController::class, 'transition'])->whereNumber('sheet')->name('gradebook.transition');
        Route::post('/review/apply', [\App\Http\Controllers\Grading\GradingActionController::class, 'applySheets'])->middleware('throttle:30,1')->name('review.apply');
        Route::post('/gradebook/sheets/{sheet}/correct', [\App\Http\Controllers\Grading\GradingActionController::class, 'correct'])->whereNumber('sheet')->name('gradebook.correct');
        Route::get('/review', [\App\Http\Controllers\Grading\GradingPageController::class, 'review'])->name('review');
        Route::get('/results', [\App\Http\Controllers\Grading\GradingPageController::class, 'results'])->name('results');
        Route::get('/results/export', [\App\Http\Controllers\Grading\GradingActionController::class, 'exportResults'])->name('results.export');
        Route::post('/results/commit', [\App\Http\Controllers\Grading\GradingActionController::class, 'commitResults'])->name('results.commit');
        Route::post('/results/calculate-all', [\App\Http\Controllers\Grading\GradingActionController::class, 'calculateYear'])->middleware('throttle:6,1')->name('results.calculate_all');
        Route::get('/transcript', [\App\Http\Controllers\Grading\GradingPageController::class, 'transcript'])->name('transcript');
        // «كشف الشعبة» in «نتائج الطلاب» (owner's request, 2026-12-07): the section sheet — entry, «إرسال للاعتماد» (DEC-077).
        Route::get('/transcript/sheet', [ResultsPageController::class, 'sheet'])->name('transcript.sheet');
        // «نتيجة الطالب» — one student's result page, opened from «نتائج الطلاب».
        Route::get('/transcript/{enrollment}', [\App\Http\Controllers\Grading\StudentResultController::class, 'show'])->whereNumber('enrollment')->name('transcript.show');
        Route::get('/transcript/{enrollment}/export', [\App\Http\Controllers\Grading\StudentResultController::class, 'export'])->whereNumber('enrollment')->name('transcript.export');
        Route::get('/reports', [\App\Http\Controllers\Grading\GradingPageController::class, 'reports'])->name('reports');
        // «تقارير الطلاب» (owner's request, 2026-12-08): the students' reports, opened from «النتائج».
        // Old address of «تقارير الطلاب»: they are in «النتائج» only (2026-12-09).
        Route::get('/student-reports', static fn (\Illuminate\Http\Request $request) => redirect()->route('results.reports', $request->query()))->name('student_reports');
        Route::get('/assignments', [\App\Http\Controllers\Grading\GradingPageController::class, 'assignments'])->name('assignments');
        Route::get('/{kind}', [\App\Http\Controllers\Grading\GradingPageController::class, 'decisions'])->where('kind', 'adjustments|exemptions')->name('decisions');
        Route::post('/adjustments', [\App\Http\Controllers\Grading\GradingActionController::class, 'proposeAdjustment'])->name('adjustments.store');
        Route::post('/format', [\App\Http\Controllers\Grading\GradingActionController::class, 'saveFormat'])->name('format.save');
        Route::post('/adjustments/apply', [\App\Http\Controllers\Grading\GradingActionController::class, 'applyDecisions'])->name('adjustments.apply');
        Route::post('/exemptions', [\App\Http\Controllers\Grading\GradingActionController::class, 'proposeExemption'])->name('exemptions.store');
        Route::post('/{kind}/{id}/decide', [\App\Http\Controllers\Grading\GradingActionController::class, 'decide'])->where('kind', 'adjustments|exemptions')->whereNumber('id')->name('decisions.decide');
        Route::prefix('schemes')->name('schemes.')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Grading\SchemeController::class, 'index'])->name('index');
            Route::post('/', [\App\Http\Controllers\Grading\SchemeController::class, 'store'])->name('store');
            Route::post('/delete', [\App\Http\Controllers\Grading\SchemeController::class, 'destroy'])->name('delete');
            Route::post('/templates', [\App\Http\Controllers\Grading\SchemeController::class, 'saveTemplate'])->name('templates.save');
            Route::post('/templates/delete', [\App\Http\Controllers\Grading\SchemeController::class, 'deleteTemplates'])->name('templates.delete');
            Route::post('/types', [\App\Http\Controllers\Grading\SchemeController::class, 'saveType'])->name('types.save');
            Route::post('/templates/copy', [\App\Http\Controllers\Grading\SchemeController::class, 'copyTemplate'])->name('templates.copy');
            Route::post('/terms', [\App\Http\Controllers\Grading\SchemeController::class, 'saveTerms'])->name('terms.save');
            Route::get('/{plan}', [\App\Http\Controllers\Grading\SchemeController::class, 'show'])->whereNumber('plan')->name('show');
            Route::post('/{plan}/rename', [\App\Http\Controllers\Grading\SchemeController::class, 'rename'])->whereNumber('plan')->name('rename');
            Route::post('/{plan}/settings', [\App\Http\Controllers\Grading\SchemeController::class, 'settings'])->whereNumber('plan')->name('settings');
            Route::post('/{plan}/items', [\App\Http\Controllers\Grading\SchemeController::class, 'addItems'])->whereNumber('plan')->name('items.store');
            Route::post('/{plan}/items/{item}/update', [\App\Http\Controllers\Grading\SchemeController::class, 'updateItem'])->whereNumber(['plan', 'item'])->name('items.update');
            Route::post('/{plan}/items/{item}/move', [\App\Http\Controllers\Grading\SchemeController::class, 'moveItem'])->whereNumber(['plan', 'item'])->name('items.move');
            Route::post('/{plan}/items/{item}/remove', [\App\Http\Controllers\Grading\SchemeController::class, 'removeItem'])->whereNumber(['plan', 'item'])->name('items.remove');
            Route::post('/{plan}/scopes', [\App\Http\Controllers\Grading\SchemeController::class, 'scopes'])->whereNumber('plan')->name('scopes');
            Route::post('/{plan}/activate', [\App\Http\Controllers\Grading\SchemeController::class, 'activate'])->whereNumber('plan')->name('activate');
            Route::post('/{plan}/retire', [\App\Http\Controllers\Grading\SchemeController::class, 'retire'])->whereNumber('plan')->name('retire');
            Route::post('/{plan}/version', [\App\Http\Controllers\Grading\SchemeController::class, 'version'])->whereNumber('plan')->name('version');
        });
    });

    // EXAMIS 7.3a — «بنك الأسئلة»: questions with versions, four-eyes approval, retire (never delete).
    Route::prefix('bank/questions')->name('bank.questions.')->middleware('require.school.context')->group(function (): void {
        Route::get('/', [QuestionBankController::class, 'index'])->name('index');
        Route::get('/{question}', [QuestionBankController::class, 'show'])->whereNumber('question')->name('show');
        Route::post('/', [QuestionBankController::class, 'store'])->middleware('throttle:60,1')->name('store');
        Route::post('/{question}/revise', [QuestionBankController::class, 'revise'])->whereNumber('question')->name('revise');
        Route::post('/{question}/retire', [QuestionBankController::class, 'retire'])->whereNumber('question')->name('retire');
        Route::post('/versions/{version}/update', [QuestionBankController::class, 'update'])->whereNumber('version')->name('versions.update');
        Route::post('/versions/{version}/submit', [QuestionBankController::class, 'submit'])->whereNumber('version')->name('versions.submit');
        Route::post('/versions/{version}/decide', [QuestionBankController::class, 'decide'])->whereNumber('version')->name('versions.decide');
    });

    // «الإجازات والغياب» — staff leave: dashboard, requests + approvals, balances, types & policies, calendar, reports.
    // Student leave stays in attendance («الأعذار»); holidays in «الاجازات»; lesson cover through the timetable.
    Route::prefix('leave')->name('leave.')->middleware('require.school.context')->group(function (): void {
        Route::get('/', [LeavePageController::class, 'dashboard'])->name('dashboard');
        Route::get('/overview', [LeavePageController::class, 'overview'])->name('overview');
        Route::get('/requests', [LeavePageController::class, 'requests'])->name('requests.index');
        Route::post('/requests', [LeaveRequestController::class, 'store'])->name('requests.store');
        Route::patch('/requests/{leaveRequest}', [LeaveRequestController::class, 'update'])->whereNumber('leaveRequest')->name('requests.update');
        Route::post('/requests/{leaveRequest}/submit', [LeaveRequestController::class, 'submit'])->whereNumber('leaveRequest')->name('requests.submit');
        Route::post('/requests/{leaveRequest}/decide', [LeaveRequestController::class, 'decide'])->whereNumber('leaveRequest')->name('requests.decide');
        Route::post('/requests/{leaveRequest}/withdraw', [LeaveRequestController::class, 'withdraw'])->whereNumber('leaveRequest')->name('requests.withdraw');
        Route::post('/requests/{leaveRequest}/cancel', [LeaveRequestController::class, 'cancel'])->whereNumber('leaveRequest')->name('requests.cancel');
        Route::post('/requests/{leaveRequest}/attachments', [LeaveRequestController::class, 'attach'])->whereNumber('leaveRequest')->middleware('throttle:20,1')->name('requests.attach');
        Route::get('/requests/{leaveRequest}/attachments/{document}', [LeavePageController::class, 'attachment'])->whereNumber(['leaveRequest', 'document'])->name('requests.attachment');
        // «العطل» — the school calendar's holidays (out of the calendar = status; «حذف» = safe delete).
        Route::get('/holidays', [HolidayPageController::class, 'index'])->name('holidays.index');
        Route::post('/holidays', [HolidayPageController::class, 'store'])->name('holidays.store');
        Route::patch('/holidays/{holiday}', [HolidayPageController::class, 'update'])->whereNumber('holiday')->name('holidays.update');
        Route::post('/holidays/{holiday}/status', [HolidayPageController::class, 'changeStatus'])->whereNumber('holiday')->name('holidays.status');
        Route::post('/holidays/{holiday}/delete', [HolidayPageController::class, 'destroy'])->whereNumber('holiday')->name('holidays.delete');
        Route::get('/delegations', [LeaveDelegationController::class, 'index'])->name('delegations.index');
        Route::post('/delegations', [LeaveDelegationController::class, 'store'])->name('delegations.store');
        Route::post('/delegations/{delegation}/revoke', [LeaveDelegationController::class, 'revoke'])->whereNumber('delegation')->name('delegations.revoke');
        Route::get('/notifications', [LeavePageController::class, 'notifications'])->name('notifications.index');
        Route::post('/notifications/read', [LeaveNotificationController::class, 'read'])->name('notifications.read');
        Route::get('/balances', [LeavePageController::class, 'balances'])->name('balances.index');
        Route::post('/balances/adjust', [LeaveSettingsController::class, 'adjust'])->name('balances.adjust');
        Route::post('/balances/grant', [LeaveSettingsController::class, 'grant'])->name('balances.grant');
        Route::post('/balances/carry-over', [LeaveSettingsController::class, 'carryOver'])->name('balances.carryover');
        Route::get('/types', [LeavePageController::class, 'types'])->name('types.index');
        Route::post('/types', [LeaveSettingsController::class, 'storeType'])->name('types.store');
        Route::post('/types/suggested', [LeaveSettingsController::class, 'addSuggested'])->name('types.suggested');
        Route::patch('/types/{type}', [LeaveSettingsController::class, 'updateType'])->whereNumber('type')->name('types.update');
        Route::post('/types/{type}/status', [LeaveSettingsController::class, 'typeStatus'])->whereNumber('type')->name('types.status');
        Route::post('/types/{type}/delete', [LeaveSettingsController::class, 'destroyType'])->whereNumber('type')->name('types.delete');
        Route::post('/types/{type}/policy', [LeaveSettingsController::class, 'publishPolicy'])->whereNumber('type')->name('types.policy');
        Route::get('/calendar', [LeavePageController::class, 'calendar'])->name('calendar');
        Route::get('/reports', [LeavePageController::class, 'reports'])->name('reports');
        Route::get('/reports/export', [LeavePageController::class, 'exportReport'])->name('reports.export');
    });

    Route::prefix('intelligence')->name('intelligence.')->group(function () {
        Route::get('recommendations', [RecommendationController::class, 'index'])
            ->name('recommendations.index');
        Route::get('recommendations/{recommendation}', [RecommendationController::class, 'show'])
            ->name('recommendations.show');
        Route::post('recommendations/{recommendation}/approve', [RecommendationController::class, 'approve'])
            ->name('recommendations.approve');
        Route::post('recommendations/{recommendation}/reject', [RecommendationController::class, 'reject'])
            ->name('recommendations.reject');
    });
});

require __DIR__.'/settings.php';
require __DIR__.'/portal.php';
