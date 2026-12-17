<?php

namespace App\Http\Controllers\Teachers;

use App\Application\Curriculum\DTOs\SubjectDTO;
use App\Application\Curriculum\Queries\ListSubjectsHandler;
use App\Application\Curriculum\Queries\ListSubjectsQuery;
use App\Application\Shared\Results\ApplicationResult;
use App\Application\Enrollment\DTOs\SectionDTO;
use App\Application\Enrollment\Queries\GetClassStructureHandler;
use App\Application\Enrollment\Queries\GetClassStructureQuery;
use App\Application\Organization\Queries\GetBranchStructureHandler;
use App\Application\Organization\Queries\GetBranchStructureQuery;
use App\Application\Teachers\Commands\AddTeachingAssignmentCommand;
use App\Application\Teachers\Commands\AddTeachingAssignmentHandler;
use App\Application\Teachers\Commands\AssignTeacherNewCodeCommand;
use App\Application\Teachers\Commands\AssignTeacherNewCodeHandler;
use App\Application\Teachers\Commands\AssignTeacherSubjectCommand;
use App\Application\Teachers\Commands\AssignTeacherSubjectHandler;
use App\Application\Teachers\Commands\ChangeTeachersStatusCommand;
use App\Application\Teachers\Commands\ChangeTeachersStatusHandler;
use App\Application\Teachers\Commands\DeactivateTeacherCommand;
use App\Application\Teachers\Commands\DeactivateTeacherHandler;
use App\Application\Teachers\Commands\ReactivateTeacherCommand;
use App\Application\Teachers\Commands\ReactivateTeacherHandler;
use App\Application\Teachers\Commands\EndTeachingAssignmentCommand;
use App\Application\Teachers\Commands\EndTeachingAssignmentHandler;
use App\Application\Teachers\Commands\RegisterTeacherCommand;
use App\Application\Teachers\Commands\RegisterTeacherHandler;
use App\Application\Teachers\Commands\SetTeachersAccessLockCommand;
use App\Application\Teachers\Commands\SetTeachersAccessLockHandler;
use App\Application\Teachers\Commands\SetTeachersEmploymentTypeCommand;
use App\Application\Teachers\Commands\SetTeachersEmploymentTypeHandler;
use App\Application\Teachers\Commands\UnlinkTeacherSubjectCommand;
use App\Application\Teachers\Commands\UnlinkTeacherSubjectHandler;
use App\Application\Teachers\Commands\UpdateTeacherCommand;
use App\Application\Teachers\Commands\UpdateTeacherHandler;
use App\Application\Teachers\Queries\GetTeacherHandler;
use App\Application\Teachers\Queries\GetTeacherQuery;
use App\Application\Teachers\Queries\GetTeacherRosterHandler;
use App\Application\Teachers\Queries\GetTeacherRosterQuery;
use App\Application\Teachers\Queries\ListAcademicTitlesHandler;
use App\Application\Teachers\Queries\ListAcademicTitlesQuery;
use App\Application\Teachers\Commands\UpdateTeacherAppearanceCommand;
use App\Application\Teachers\Commands\UpdateTeacherAppearanceHandler;
use App\Http\Requests\Teachers\UpdateTeacherAppearanceRequest;
use App\Http\Controllers\Controller;
use App\Http\Requests\Teachers\AddTeachingAssignmentRequest;
use App\Http\Requests\Teachers\AssignTeacherNewCodeRequest;
use App\Http\Requests\Teachers\AssignTeacherSubjectRequest;
use App\Http\Requests\Teachers\ChangeTeachersStatusRequest;
use App\Http\Requests\Teachers\DeactivateTeacherRequest;
use App\Http\Requests\Teachers\EndTeachingAssignmentRequest;
use App\Http\Requests\Teachers\ReactivateTeacherRequest;
use App\Http\Requests\Teachers\RegisterTeacherRequest;
use App\Http\Requests\Teachers\SetTeachersAccessLockRequest;
use App\Http\Requests\Teachers\SetTeachersEmploymentTypeRequest;
use App\Http\Requests\Teachers\UnlinkTeacherSubjectRequest;
use App\Http\Requests\Teachers\UpdateTeacherRequest;
use App\Http\Support\AcademicYearContextResolver;
use App\Security\Audit\Contracts\SecurityAuditLoggerInterface;
use App\Security\Audit\SecurityEventType;
use App\Security\Context\SchoolContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «المعلمون» page — the school's teaching staff for the year with the «تحرير» ribbon:
 * register / edit / deactivate / reactivate teachers and assign / unlink subjects.
 */
final class TeacherPageController extends Controller
{
    /** Active status of classes / sections (EnrollmentStructureStatus::Active). */
    private const ACTIVE = 1;

    public function __construct(
        private readonly SchoolContext $schoolContext,
        private readonly SecurityAuditLoggerInterface $securityAudit,
        private readonly AcademicYearContextResolver $academicYears,
    ) {}

    public function index(
        Request $request,
        GetTeacherRosterHandler $roster,
        ListSubjectsHandler $subjects,
        GetBranchStructureHandler $branches,
        GetClassStructureHandler $classes,
        ListAcademicTitlesHandler $titles,
    ): Response {
        $user = $request->user();
        assert($user !== null);

        if (! $user->can('viewTeachers')) {
            throw new AuthorizationException('This action is unauthorized.');
        }

        $schoolId = $this->schoolContext->requireId();
        $requestedYear = $request->filled('academic_year_id')
            ? (int) $request->query('academic_year_id')
            : null;
        $academicYearId = $this->academicYears->resolve($requestedYear);

        $teachers = [];
        $total = 0;
        $curriculumSubjects = ['general' => [], 'by_department' => []];
        $classOptions = [];
        if ($academicYearId !== null) {
            $result = $roster->handle(new GetTeacherRosterQuery($schoolId, $academicYearId));
            $total = $result->total;
            $curriculumSubjects = $result->curriculumSubjects;
            $teachers = array_map(
                static fn (array $t): array => $t + [
                    'subject_ids' => $result->subjectIdsByTeacher[$t['id']] ?? [],
                    'assignments' => $result->assignmentsByTeacher[$t['id']] ?? [],
                    'total_hours' => $result->hoursByTeacher[$t['id']] ?? null,
                ],
                $result->teachers,
            );

            $structure = $classes->handle(new GetClassStructureQuery($schoolId, $academicYearId));
            foreach ($structure->classes as $class) {
                if ($class->status !== self::ACTIVE) {
                    continue;
                }
                $classOptions[] = [
                    'id' => $class->id,
                    'name' => $class->name,
                    'sections' => array_values(array_map(
                        static fn (SectionDTO $s): array => ['id' => $s->id, 'code' => $s->code, 'name' => $s->name],
                        array_filter($structure->sectionsByClass[$class->id] ?? [], static fn (SectionDTO $s): bool => $s->status === self::ACTIVE),
                    )),
                ];
            }
        }

        $this->securityAudit->record(
            SecurityEventType::TeacherDataAccess,
            'teachers.web.index',
            'viewed',
            $user,
            'school:'.$schoolId,
            ['academic_year_id' => $academicYearId, 'total' => $total],
        );

        return Inertia::render('teachers/index', [
            'teachers' => $teachers,
            'total' => $total,
            'subjects' => array_map(
                static fn (SubjectDTO $s): array => ['id' => $s->id, 'code' => $s->code, 'name' => $s->name],
                $subjects->handle(new ListSubjectsQuery),
            ),
            'branches' => array_map(
                static fn (array $b): array => [
                    'id' => $b['id'],
                    'name' => $b['name'],
                    'departments' => array_map(static fn (array $d): array => ['id' => $d['id'], 'name' => $d['name']], $b['departments']),
                ],
                $branches->handle(new GetBranchStructureQuery($schoolId)),
            ),
            'classes' => $classOptions,
            'curriculumSubjects' => $curriculumSubjects,
            'academicTitles' => $titles->handle(new ListAcademicTitlesQuery),
            'filters' => ['academic_year_id' => $academicYearId],
            'authorization' => ['can_manage' => $user->can('manageTeachers')],
        ]);
    }

    /**
     * «البطاقات التعريفية للمعلمين» (owner's request, 2026-12-15): one card per teacher of the year — the name with
     * the academic title, the specialty, the post and «الرقم التعريفي» — to print and cut, inside the app (as the
     * other pages, not a separate tab). Reads the same roster as the list; opening it is recorded.
     */
    public function cards(Request $request, GetTeacherRosterHandler $roster, ListAcademicTitlesHandler $titles): Response
    {
        $user = $request->user();
        assert($user !== null);

        if (! $user->can('viewTeachers')) {
            throw new AuthorizationException('This action is unauthorized.');
        }

        $schoolId = $this->schoolContext->requireId();
        $requestedYear = $request->filled('academic_year_id')
            ? (int) $request->query('academic_year_id')
            : null;
        $academicYearId = $this->academicYears->resolve($requestedYear);

        $titleNames = [];
        foreach ($titles->handle(new ListAcademicTitlesQuery) as $title) {
            $titleNames[$title['id']] = $title['name'];
        }

        $cards = [];
        if ($academicYearId !== null) {
            $result = $roster->handle(new GetTeacherRosterQuery($schoolId, $academicYearId));
            foreach ($result->teachers as $t) {
                $cards[] = [
                    'id' => $t['id'],
                    'name' => $t['full_name'],
                    'title' => $t['academic_title_id'] !== null ? ($titleNames[$t['academic_title_id']] ?? null) : null,
                    'code' => $t['employee_code'] !== '' ? $t['employee_code'] : null,
                    'degree' => $t['degree'],
                    'specialty' => $t['specialization_field'],
                    'position' => $t['position_title'],
                    'active' => $t['status'] === 1,
                    'subjects' => $this->cardSubjects($result->assignmentsByTeacher[$t['id']] ?? []),
                    // For the side filters (owner's request, 2026-12-16).
                    'title_id' => $t['academic_title_id'],
                    'employment' => $t['employment_type'],
                    'places' => array_values(array_map(static fn (array $a): array => [
                        'branch_id' => $a['branch_id'], 'branch' => $a['branch_name'],
                        'department_id' => $a['department_id'], 'department' => $a['department_name'],
                        'subject_id' => $a['subject_id'], 'subject' => $a['subject_name'],
                        'class_id' => $a['class_id'], 'class' => $a['class_name'],
                        'section_id' => $a['section_id'], 'section' => $a['section_name'],
                        'types' => $a['subject_type'] !== null ? [(int) $a['subject_type']] : $a['subject_types'],
                    ], $result->assignmentsByTeacher[$t['id']] ?? [])),
                ];
            }
        }

        $this->securityAudit->record(
            SecurityEventType::TeacherDataAccess,
            'teachers.web.cards',
            'viewed',
            $user,
            'school:'.$schoolId,
            ['academic_year_id' => $academicYearId, 'total' => count($cards)],
        );

        return Inertia::render('teachers/cards', [
            'cards' => $cards,
            // «رابط المدرسين» — the same address as «روابط الدخول للمدرسين والطلاب».
            'link' => route('exams.transcript.sheet'),
            'filters' => ['academic_year_id' => $academicYearId],
        ]);
    }

    /**
     * A teacher's subjects on the card: one line per subject, class, kind and hours, the sections taught that way
     * together. The kind is the part taught, or — the whole subject taught — the subject's own types (its page).
     *
     * @param  list<array<string, mixed>>  $assignments
     * @return list<array{subject: string, types: list<int>, class: string|null, sections: list<string>, hours: int|null}>
     */
    private function cardSubjects(array $assignments): array
    {
        $lines = [];
        foreach ($assignments as $a) {
            $types = $a['subject_type'] !== null ? [(int) $a['subject_type']] : ($a['subject_types'] ?? []);
            $key = $a['subject_id'].'|'.($a['class_id'] ?? '').'|'.implode(',', $types).'|'.($a['hours'] ?? '');
            $lines[$key] ??= ['subject' => (string) $a['subject_name'], 'types' => $types, 'class' => $a['class_name'], 'sections' => [], 'hours' => $a['hours']];
            if ($a['section_name'] !== null && ! in_array($a['section_name'], $lines[$key]['sections'], true)) {
                $lines[$key]['sections'][] = (string) $a['section_name'];
            }
        }

        return array_values($lines);
    }

    public function show(Request $request, int $teacher, GetTeacherHandler $handler): Response
    {
        $user = $request->user();
        assert($user !== null);

        if (! $user->can('viewTeachers')) {
            throw new AuthorizationException('This action is unauthorized.');
        }

        $schoolId = $this->schoolContext->requireId();
        $requestedYear = $request->filled('academic_year_id')
            ? (int) $request->query('academic_year_id')
            : null;
        $academicYearId = $this->academicYears->resolve($requestedYear);

        $dto = $handler->handle(new GetTeacherQuery(
            schoolId: $schoolId,
            teacherId: $teacher,
            academicYearId: $academicYearId,
        ));

        if ($dto === null) {
            abort(404);
        }

        $this->securityAudit->record(
            SecurityEventType::TeacherDataAccess,
            'teachers.web.show',
            'viewed',
            $user,
            'teacher:'.$teacher,
            ['academic_year_id' => $academicYearId],
        );

        return Inertia::render('teachers/show', [
            'teacher' => [
                'id' => $dto->id,
                'employee_code' => $dto->employeeCode,
                'full_name' => $dto->fullName,
                'specialization_field' => $dto->specializationField,
                'status' => $dto->status,
                'is_primary' => $dto->isPrimary,
                'academic_year_id' => $dto->academicYearId,
                'hire_date' => $dto->hireDate,
            ],
            'filters' => [
                'academic_year_id' => $academicYearId,
            ],
        ]);
    }

    public function store(RegisterTeacherRequest $request, RegisterTeacherHandler $handler): RedirectResponse
    {
        $result = $handler->handle(new RegisterTeacherCommand(
            schoolId: $this->schoolContext->requireId(),
            academicYearId: (int) $request->validated('academic_year_id'),
            employeeCode: (string) $request->validated('employee_code'),
            firstName: (string) $request->validated('first_name'),
            lastName: (string) $request->validated('last_name'),
            nationalId: $request->validated('national_id'),
            specializationField: $request->validated('specialization_field'),
            hireDate: $request->validated('hire_date'),
            userId: null,
            idempotencyKey: $request->header('X-Idempotency-Key'),
            fatherName: $request->validated('father_name'),
            grandfatherName: $request->validated('grandfather_name'),
            employmentType: $this->nullableInt($request->validated('employment_type')),
            academicTitleId: $this->nullableInt($request->validated('academic_title_id')),
            abbreviation: $request->validated('abbreviation'),
        ));

        return $this->respond($request, $result, 'teachers.web.register', 'created', 'teacher:'.($result->teacherId ?? 0), 'flash.teachers.registered');
    }

    public function update(int $teacher, UpdateTeacherRequest $request, UpdateTeacherHandler $handler): RedirectResponse
    {
        $result = $handler->handle(new UpdateTeacherCommand(
            schoolId: $this->schoolContext->requireId(),
            teacherId: $teacher,
            firstName: (string) $request->validated('first_name'),
            lastName: (string) $request->validated('last_name'),
            nationalId: $request->validated('national_id'),
            specializationField: $request->validated('specialization_field'),
            hireDate: $request->validated('hire_date'),
            userId: null,
            idempotencyKey: $request->header('X-Idempotency-Key'),
            fatherName: $request->validated('father_name'),
            grandfatherName: $request->validated('grandfather_name'),
            academicYearId: $this->nullableInt($request->validated('academic_year_id')),
            employmentType: $this->nullableInt($request->validated('employment_type')),
            updateWorkload: $request->has('weekly_lessons_min') || $request->has('weekly_lessons_max') || $request->has('daily_lessons_max'),
            weeklyLessonsMin: $this->nullableInt($request->validated('weekly_lessons_min')),
            weeklyLessonsMax: $this->nullableInt($request->validated('weekly_lessons_max')),
            dailyLessonsMax: $this->nullableInt($request->validated('daily_lessons_max')),
            updateTitle: $request->has('academic_title_id') || $request->has('abbreviation'),
            academicTitleId: $this->nullableInt($request->validated('academic_title_id')),
            abbreviation: $request->validated('abbreviation'),
            updateDegree: $request->has('degree'),
            degree: $this->nullableInt($request->validated('degree')),
        ));

        return $this->respond($request, $result, 'teachers.web.update', 'updated', 'teacher:'.$teacher, 'flash.teachers.updated');
    }

    /** «الاختصار واللون» of a teacher (also from the timetable's context menu). */
    public function updateAppearance(int $teacher, UpdateTeacherAppearanceRequest $request, UpdateTeacherAppearanceHandler $handler): RedirectResponse
    {
        $hue = $request->validated('color_hue');
        $result = $handler->handle(new UpdateTeacherAppearanceCommand(
            schoolId: $this->schoolContext->requireId(),
            teacherId: $teacher,
            abbreviation: $request->validated('abbreviation'),
            colorHue: $hue === null ? null : (int) $hue,
            idempotencyKey: $request->header('X-Idempotency-Key'),
        ));

        return $this->respond($request, $result, 'teachers.web.appearance', 'updated', 'teacher:'.$teacher, 'flash.appearance.updated');
    }

    public function deactivate(int $teacher, DeactivateTeacherRequest $request, DeactivateTeacherHandler $handler): RedirectResponse
    {
        $result = $handler->handle(new DeactivateTeacherCommand(
            schoolId: $this->schoolContext->requireId(),
            teacherId: $teacher,
            idempotencyKey: $request->header('X-Idempotency-Key'),
        ));

        return $this->respond($request, $result, 'teachers.web.deactivate', 'deactivated', 'teacher:'.$teacher, 'flash.teachers.deactivated');
    }

    /** «حذف المدرس» — real delete when nothing else uses the teacher; otherwise refused (deactivate instead). */
    public function destroy(int $teacher, \App\Http\Requests\Teachers\DeleteTeacherRequest $request, \App\Application\Shared\Commands\DeleteRecordHandler $handler): RedirectResponse
    {
        $result = $handler->handle(new \App\Application\Shared\Commands\DeleteRecordCommand('teacher', $this->schoolContext->requireId(), $teacher));

        return $this->respond($request, $result, 'teachers.web.delete', 'deleted', 'teacher:'.$teacher, 'flash.teachers.deleted');
    }

    public function reactivate(int $teacher, ReactivateTeacherRequest $request, ReactivateTeacherHandler $handler): RedirectResponse
    {
        $result = $handler->handle(new ReactivateTeacherCommand(
            schoolId: $this->schoolContext->requireId(),
            teacherId: $teacher,
            idempotencyKey: $request->header('X-Idempotency-Key'),
        ));

        return $this->respond($request, $result, 'teachers.web.reactivate', 'reactivated', 'teacher:'.$teacher, 'flash.teachers.reactivated');
    }

    public function assignSubject(int $teacher, AssignTeacherSubjectRequest $request, AssignTeacherSubjectHandler $handler): RedirectResponse
    {
        $result = $handler->handle(new AssignTeacherSubjectCommand(
            schoolId: $this->schoolContext->requireId(),
            teacherId: $teacher,
            subjectId: (int) $request->validated('subject_id'),
            academicYearId: (int) $request->validated('academic_year_id'),
            idempotencyKey: $request->header('X-Idempotency-Key'),
        ));

        return $this->respond($request, $result, 'teachers.web.subject.assign', 'assigned', 'teacher:'.$teacher, 'flash.teachers.subjectAssigned');
    }

    public function unlinkSubject(int $teacher, UnlinkTeacherSubjectRequest $request, UnlinkTeacherSubjectHandler $handler): RedirectResponse
    {
        $result = $handler->handle(new UnlinkTeacherSubjectCommand(
            schoolId: $this->schoolContext->requireId(),
            teacherId: $teacher,
            subjectId: (int) $request->validated('subject_id'),
            academicYearId: (int) $request->validated('academic_year_id'),
        ));

        return $this->respond($request, $result, 'teachers.web.subject.unlink', 'unlinked', 'teacher:'.$teacher, 'flash.teachers.subjectUnlinked');
    }

    public function bulkStatus(ChangeTeachersStatusRequest $request, ChangeTeachersStatusHandler $handler): RedirectResponse
    {
        $result = $handler->handle(new ChangeTeachersStatusCommand(
            schoolId: $this->schoolContext->requireId(),
            teacherIds: array_map('intval', (array) $request->validated('teacher_ids')),
            status: (int) $request->validated('teacher_status'),
            idempotencyKey: $request->header('X-Idempotency-Key'),
        ));

        return $this->respond($request, $result, 'teachers.web.bulk_status', 'updated', 'teachers:'.implode(',', $result->teacherIds), 'flash.teachers.statusChanged');
    }

    public function bulkEmploymentType(SetTeachersEmploymentTypeRequest $request, SetTeachersEmploymentTypeHandler $handler): RedirectResponse
    {
        $result = $handler->handle(new SetTeachersEmploymentTypeCommand(
            schoolId: $this->schoolContext->requireId(),
            academicYearId: (int) $request->validated('academic_year_id'),
            teacherIds: array_map('intval', (array) $request->validated('teacher_ids')),
            employmentType: (int) $request->validated('employment_type'),
            idempotencyKey: $request->header('X-Idempotency-Key'),
        ));

        return $this->respond($request, $result, 'teachers.web.bulk_employment_type', 'updated', 'teachers:'.implode(',', $result->teacherIds), 'flash.teachers.employmentTypeChanged');
    }

    /** «تعيين رقم جديد» — the application makes the selected teacher a new «الرقم التعريفي». */
    public function assignNewCode(int $teacher, AssignTeacherNewCodeRequest $request, AssignTeacherNewCodeHandler $handler): RedirectResponse
    {
        $result = $handler->handle(new AssignTeacherNewCodeCommand(
            schoolId: $this->schoolContext->requireId(),
            teacherId: $teacher,
            idempotencyKey: $request->header('X-Idempotency-Key'),
            actorId: $request->user()?->id,
            academicYearId: $this->academicYears->resolve(null),
        ));

        return $this->respond($request, $result, 'teachers.web.new_code', 'updated', 'teacher:'.$teacher, 'flash.teachers.newCodeAssigned');
    }

    /** «قفل» / «فتح القفل» — whether the selected teachers may sign in through the link. */
    public function accessLock(SetTeachersAccessLockRequest $request, SetTeachersAccessLockHandler $handler): RedirectResponse
    {
        $locked = (bool) $request->validated('locked');
        $result = $handler->handle(new SetTeachersAccessLockCommand(
            schoolId: $this->schoolContext->requireId(),
            teacherIds: array_map('intval', (array) $request->validated('teacher_ids')),
            locked: $locked,
            idempotencyKey: $request->header('X-Idempotency-Key'),
        ));

        return $this->respond($request, $result, 'teachers.web.access_lock', $locked ? 'locked' : 'unlocked', 'teachers:'.implode(',', $result->teacherIds), $locked ? 'flash.teachers.accessLocked' : 'flash.teachers.accessUnlocked');
    }

    public function addAssignment(int $teacher, AddTeachingAssignmentRequest $request, AddTeachingAssignmentHandler $handler): RedirectResponse
    {
        $result = $handler->handle(new AddTeachingAssignmentCommand(
            schoolId: $this->schoolContext->requireId(),
            academicYearId: (int) $request->validated('academic_year_id'),
            teacherId: $teacher,
            subjectId: (int) $request->validated('subject_id'),
            branchId: (int) $request->validated('branch_id'),
            departmentId: $this->nullableInt($request->validated('department_id')),
            classId: $this->nullableInt($request->validated('class_id')),
            sectionId: $this->nullableInt($request->validated('section_id')),
            idempotencyKey: $request->header('X-Idempotency-Key'),
        ));

        return $this->respond($request, $result, 'teachers.web.assignment.add', 'assigned', 'teacher:'.$teacher, 'flash.teachers.assignmentAdded');
    }

    public function endAssignment(int $teacher, int $assignment, EndTeachingAssignmentRequest $request, EndTeachingAssignmentHandler $handler): RedirectResponse
    {
        $result = $handler->handle(new EndTeachingAssignmentCommand(
            schoolId: $this->schoolContext->requireId(),
            teacherId: $teacher,
            assignmentId: $assignment,
        ));

        return $this->respond($request, $result, 'teachers.web.assignment.end', 'ended', 'teacher:'.$teacher, 'flash.teachers.assignmentEnded');
    }

    private function nullableInt(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }

    private function respond(
        Request $request,
        ApplicationResult $result,
        string $auditAction,
        string $outcome,
        string $resource,
        string $flash,
    ): RedirectResponse {
        if ($result->failed()) {
            return redirect()->back()->withErrors(['teacher' => $result->errors[0] ?? 'teachers.save_failed']);
        }

        $user = $request->user();
        assert($user !== null);
        $this->securityAudit->record(
            SecurityEventType::TeacherDataModified,
            $auditAction,
            $outcome,
            $user,
            $resource,
            ['from_idempotency' => $result->fromIdempotencyCache],
        );

        $redirect = redirect()->back()->with('success', $flash);

        // A successful write that still needs attention (e.g. a deactivated teacher keeps lessons on the grid).
        return $result->warnings === [] ? $redirect : $redirect->with('toast', ['type' => 'warning', 'message' => $result->warnings[0]]);
    }
}
