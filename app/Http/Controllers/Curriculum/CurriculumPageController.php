<?php

namespace App\Http\Controllers\Curriculum;

use App\Application\Curriculum\Commands\AddSubjectPrerequisiteCommand;
use App\Application\Curriculum\Commands\AddSubjectPrerequisiteHandler;
use App\Application\Curriculum\Commands\CreateCurriculumCommand;
use App\Application\Curriculum\Commands\CreateCurriculumWithTeachersCommand;
use App\Application\Curriculum\Commands\CreateCurriculumWithTeachersHandler;
use App\Application\Curriculum\Commands\UpdateCurriculumWithTeachersCommand;
use App\Application\Curriculum\Commands\UpdateCurriculumWithTeachersHandler;
use App\Application\Enrollment\Commands\DeactivateEnrollmentSubjectCommand;
use App\Application\Enrollment\Commands\DeactivateEnrollmentSubjectHandler;
use App\Http\Requests\Curriculum\UpdateCurriculumPageRequest;
use App\Application\Curriculum\Commands\CreateSubjectCommand;
use App\Application\Curriculum\Commands\CreateSubjectHandler;
use App\Application\Curriculum\Commands\DeactivateCurriculumCommand;
use App\Application\Curriculum\Commands\DeactivateCurriculumHandler;
use App\Application\Curriculum\Commands\DeactivateCurriculumSubjectCommand;
use App\Application\Curriculum\Commands\DeactivateCurriculumSubjectHandler;
use App\Application\Curriculum\Commands\DeactivateSubjectCommand;
use App\Application\Curriculum\Commands\DeactivateSubjectHandler;
use App\Application\Curriculum\Commands\DeactivateSubjectPrerequisiteCommand;
use App\Application\Curriculum\Commands\DeactivateSubjectPrerequisiteHandler;
use App\Application\Curriculum\Commands\LinkCurriculumSubjectCommand;
use App\Application\Curriculum\Commands\LinkCurriculumSubjectHandler;
use App\Application\Curriculum\Commands\UpdateCurriculumSubjectHoursCommand;
use App\Application\Curriculum\Commands\UpdateCurriculumSubjectHoursHandler;
use App\Application\Curriculum\Commands\ReactivateCurriculumCommand;
use App\Application\Curriculum\Commands\ReactivateCurriculumHandler;
use App\Application\Curriculum\Commands\ReactivateCurriculumSubjectCommand;
use App\Application\Curriculum\Commands\ReactivateCurriculumSubjectHandler;
use App\Application\Curriculum\Commands\ReactivateSubjectCommand;
use App\Application\Curriculum\Commands\ReactivateSubjectHandler;
use App\Application\Curriculum\Commands\ReactivateSubjectPrerequisiteCommand;
use App\Application\Curriculum\Commands\ReactivateSubjectPrerequisiteHandler;
use App\Application\Curriculum\Commands\UpdateCurriculumCommand;
use App\Application\Curriculum\Commands\UpdateCurriculumHandler;
use App\Application\Curriculum\Commands\UpdateSubjectCommand;
use App\Application\Curriculum\Commands\UpdateSubjectHandler;
use App\Application\Curriculum\DTOs\CurriculumDTO;
use App\Application\Curriculum\DTOs\CurriculumSubjectDTO;
use App\Application\Curriculum\DTOs\SubjectDTO;
use App\Application\Curriculum\Queries\GetCurriculumHandler;
use App\Application\Curriculum\Queries\GetCurriculumQuery;
use App\Application\Curriculum\Queries\ListCurriculaHandler;
use App\Application\Curriculum\Queries\ListCurriculaQuery;
use App\Application\Curriculum\Queries\ListCurriculumLineStatsHandler;
use App\Application\Curriculum\Queries\ListCurriculumLineStatsQuery;
use App\Application\Curriculum\Queries\ListCurriculumSubjectsHandler;
use App\Application\Curriculum\Queries\ListCurriculumSubjectsQuery;
use App\Application\Curriculum\Queries\ListSubjectCurriculumUsageHandler;
use App\Application\Curriculum\Queries\ListSubjectCurriculumUsageQuery;
use App\Application\Curriculum\Queries\ListSubjectPrerequisitesHandler;
use App\Application\Curriculum\Queries\ListSubjectPrerequisitesQuery;
use App\Application\Curriculum\Queries\ListSubjectsHandler;
use App\Application\Curriculum\Queries\ListSubjectsQuery;
use App\Application\Enrollment\Commands\AssignEnrollmentSubjectCommand;
use App\Application\Enrollment\Commands\AssignEnrollmentSubjectHandler;
use App\Application\Enrollment\Contracts\CurriculumApplicationQueue;
use App\Application\Enrollment\Contracts\EnrollmentReadRepositoryInterface;
use App\Application\Enrollment\Queries\ListEnrollmentSubjectsHandler;
use App\Application\Enrollment\Queries\ListEnrollmentsSubjectsHandler;
use App\Application\Enrollment\Queries\ListEnrollmentsSubjectsQuery;
use App\Application\Enrollment\Queries\ListEnrollmentSubjectsQuery;
use App\Http\Requests\Enrollment\DeactivateEnrollmentSubjectRequest;
use App\Http\Support\QueryIdList;
use App\Http\Controllers\Controller;
use App\Http\Requests\Curriculum\AddSubjectPrerequisiteRequest;
use App\Http\Requests\Curriculum\ApplyCurriculumToEnrollmentsRequest;
use App\Application\Teachers\Commands\AssignCurriculumTeacherCommand;
use App\Application\Teachers\Commands\AssignCurriculumTeacherHandler;
use App\Application\Teachers\Commands\EndCurriculumTeacherCommand;
use App\Application\Teachers\Commands\EndCurriculumTeacherHandler;
use App\Application\Teachers\Queries\ListCurriculumTeachersHandler;
use App\Application\Teachers\Queries\ListCurriculumTeachersQuery;
use App\Application\Teachers\Queries\ListTeacherOptionsHandler;
use App\Application\Teachers\Queries\ListTeacherOptionsQuery;
use App\Http\Requests\Curriculum\AssignCurriculumTeacherRequest;
use App\Http\Requests\Curriculum\CreateCurriculumPageRequest;
use App\Http\Requests\Curriculum\EndCurriculumTeacherRequest;
use App\Http\Requests\Curriculum\CreateSubjectRequest;
use App\Http\Requests\Curriculum\DeactivateCurriculumRequest;
use App\Http\Requests\Curriculum\DeactivateCurriculumSubjectRequest;
use App\Http\Requests\Curriculum\DeactivateSubjectPrerequisiteRequest;
use App\Http\Requests\Curriculum\DeactivateSubjectRequest;
use App\Http\Requests\Curriculum\LinkCurriculumSubjectRequest;
use App\Http\Requests\Curriculum\UpdateCurriculumSubjectHoursRequest;
use App\Http\Requests\Curriculum\DeleteCurriculumRecordRequest;
use App\Application\Shared\Commands\DeleteRecordCommand;
use App\Application\Shared\Commands\DeleteRecordHandler;
use App\Http\Requests\Curriculum\ReactivateCurriculumRequest;
use App\Http\Requests\Curriculum\ReactivateCurriculumSubjectRequest;
use App\Http\Requests\Curriculum\ReactivateSubjectPrerequisiteRequest;
use App\Http\Requests\Curriculum\ReactivateSubjectRequest;
use App\Http\Requests\Curriculum\UpdateCurriculumRequest;
use App\Http\Requests\Curriculum\UpdateSubjectRequest;
use App\Http\Requests\Enrollment\AssignEnrollmentSubjectRequest;
use App\Http\Support\AcademicYearContextResolver;
use App\Infrastructure\Persistence\Eloquent\EnrollmentRecord;
use App\Security\Audit\Contracts\SecurityAuditLoggerInterface;
use App\Security\Audit\SecurityEventType;
use App\Security\Context\SchoolContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

final class CurriculumPageController extends Controller
{
    public function __construct(
        private readonly SchoolContext $schoolContext,
        private readonly SecurityAuditLoggerInterface $securityAudit,
        private readonly AcademicYearContextResolver $academicYears,
    ) {}

    public function index(
        Request $request,
        ListCurriculaHandler $curriculaHandler,
        ListSubjectsHandler $subjectsHandler,
        ListCurriculumSubjectsHandler $linksHandler,
        EnrollmentReadRepositoryInterface $enrollmentReads,
        ListSubjectCurriculumUsageHandler $usageHandler,
        ListCurriculumLineStatsHandler $statsHandler,
        ListTeacherOptionsHandler $teacherOptionsHandler,
    ): Response {
        $user = $request->user();
        assert($user !== null);

        if (! $user->can('viewCurriculum')) {
            throw new AuthorizationException('This action is unauthorized.');
        }

        $schoolId = $this->schoolContext->requireId();
        $allCurricula = $request->boolean('all_curricula')
            || ($request->routeIs('curriculum.curricula.overview') && ! $request->has('all_curricula') && ! $request->filled('academic_year_id'));
        $requestedYear = (! $allCurricula && $request->filled('academic_year_id'))
            ? (int) $request->query('academic_year_id')
            : null;
        // Filter option catalogs still need a year context; curricula list may span all years.
        $academicYearId = $this->academicYears->resolve($allCurricula ? null : $requestedYear);
        $selectedCurriculumId = $request->filled('curriculum_id')
            ? (int) $request->query('curriculum_id')
            : null;

        $q = trim((string) $request->query('q', ''));
        $status = $request->filled('status') ? (int) $request->query('status') : null;
        // The ribbon filters take several choices: `class_id=1,2` (see QueryIdList).
        $classIds = $allCurricula ? [] : QueryIdList::from($request, 'class_id');
        $gradeLevelIds = $allCurricula ? [] : QueryIdList::from($request, 'grade_level_id');
        $specializationIds = $allCurricula ? [] : QueryIdList::from($request, 'specialization_id');
        $branchIds = $allCurricula ? [] : QueryIdList::from($request, 'branch_id');
        $departmentFilterIds = $allCurricula ? [] : QueryIdList::from($request, 'department_id');
        $page = max(1, (int) $request->query('page', 1));
        // «المناهج» (/curriculum/curricula) is its own page; its overview is a card per curriculum, the whole year at once.
        $curriculaPage = $request->routeIs('curriculum.curricula.index', 'curriculum.curricula.overview');
        $curriculaOverview = $request->routeIs('curriculum.curricula.overview');
        $perPage = min(max(1, (int) $request->query('per_page', ($allCurricula || $curriculaOverview) ? 100 : 17)), 100);

        $subjectQ = trim((string) $request->query('subject_q', ''));
        $subjectStatus = $request->filled('subject_status') ? (int) $request->query('subject_status') : null;
        $subjectType = $request->filled('subject_type') ? (int) $request->query('subject_type') : null;
        $subjectPage = max(1, (int) $request->query('subject_page', 1));
        $subjectPerPage = min(max(1, (int) $request->query('subject_per_page', 17)), 100);

        $filterOptions = $enrollmentReads->listFilterOptions($schoolId, $academicYearId);

        $branch = $allCurricula ? '' : trim((string) $request->query('branch', ''));
        $specialization = $allCurricula ? '' : trim((string) $request->query('specialization', ''));

        // صف SSOT = enrollment.classes (الأول / الثاني / الثالث) → grade_level_id for curricula filter.
        if (! $allCurricula && $classIds !== []) {
            $gradeLevelIds = [];
            foreach ($filterOptions['classes'] ?? [] as $classRow) {
                $gradeLevel = (int) ($classRow['grade_level_id'] ?? 0);
                if ($gradeLevel > 0 && in_array((int) ($classRow['id'] ?? 0), $classIds, true)) {
                    $gradeLevelIds[$gradeLevel] = $gradeLevel;
                }
            }
            $gradeLevelIds = array_values($gradeLevelIds);
        }
        $meta = $this->buildLabelMaps($filterOptions);

        $curriculaPayload = ['data' => [], 'pagination' => ['page' => 1, 'per_page' => $perPage, 'total' => 0, 'last_page' => 1]];
        if ($allCurricula || $academicYearId !== null) {
            $result = $curriculaHandler->handle(new ListCurriculaQuery(
                schoolId: $schoolId,
                academicYearId: $allCurricula ? null : $academicYearId,
                includeInactive: true,
                status: $status,
                gradeLevelId: $gradeLevelIds,
                specializationId: $specializationIds,
                branchId: $branchIds,
                q: $q,
                page: $page,
                perPage: $perPage,
                paginate: true,
                departmentId: $departmentFilterIds,
            ));
            assert(isset($result['items']));
            $curriculaPayload = [
                'data' => array_map(
                    fn (CurriculumDTO $dto): array => $this->mapCurriculumRow($dto, $meta),
                    $result['items'],
                ),
                'pagination' => [
                    'page' => $result['page'],
                    'per_page' => $result['per_page'],
                    'total' => $result['total'],
                    'last_page' => $result['last_page'],
                ],
            ];
        }

        // Subjects tab merges the full client catalog with DB rows (status/grades).
        // Inactive subjects sort after active ones — a small page would omit them and
        // the UI would fall back to catalog default status=1. Always load the full set.
        $subjectsForCatalog = $subjectsHandler->handle(new ListSubjectsQuery(
            includeInactive: true,
            status: $subjectStatus,
            subjectType: $subjectType,
            q: $subjectQ,
            page: 1,
            perPage: 500,
            paginate: true,
        ));
        assert(isset($subjectsForCatalog['items']));
        $mapSubjectBase = static fn (SubjectDTO $dto): array => [
            'id' => $dto->id,
            'code' => $dto->code,
            'name' => $dto->name,
            'name_en' => $dto->nameEn,
            'subject_type' => $dto->subjectType,
            'subject_types' => $dto->subjectTypes,
            // type → hours as an object ({"3": 2, "4": 3}).
            'subject_type_hours' => (object) $dto->subjectTypeHours,
            'credit_hours' => $dto->creditHours,
            'max_grade' => $dto->maxGrade,
            'pass_grade' => $dto->passGrade,
            'status' => $dto->status,
            'prerequisites' => $dto->prerequisitesText ?? '',
            'abbreviation' => $dto->abbreviation,
            'color_hue' => $dto->colorHue,
        ];
        // The «حذف» warning: which of this school's curricula use each subject.
        $curriculaBySubject = $usageHandler->handle(new ListSubjectCurriculumUsageQuery($schoolId));
        $mapSubjectRow = static fn (SubjectDTO $dto): array => $mapSubjectBase($dto) + [
            'curricula' => $curriculaBySubject[$dto->id] ?? [],
        ];
        $subjectsPayload = [
            'data' => array_map($mapSubjectRow, $subjectsForCatalog['items']),
            'pagination' => [
                'page' => $subjectsForCatalog['page'],
                'per_page' => $subjectsForCatalog['per_page'],
                'total' => $subjectsForCatalog['total'],
                'last_page' => $subjectsForCatalog['last_page'],
            ],
        ];

        $subjectById = [];
        foreach ($subjectsPayload['data'] as $subject) {
            $subjectById[$subject['id']] = $subject;
        }
        // Ensure every subject (incl. inactive) is available for linked-row names.
        $allSubjects = $subjectsHandler->handle(new ListSubjectsQuery(includeInactive: true));
        assert(is_array($allSubjects) && ! isset($allSubjects['items']));
        foreach ($allSubjects as $dto) {
            assert($dto instanceof SubjectDTO);
            $subjectById[$dto->id] = $mapSubjectRow($dto);
        }

        // Subject count, weekly hours and «مكتمل» (every subject has its main teacher) — one query for the page.
        $curriculaPayload['data'] = $this->withLineStats($curriculaPayload['data'], $schoolId, $statsHandler);

        $linkedSubjects = [];
        if ($selectedCurriculumId !== null && $academicYearId !== null) {
            $links = $linksHandler->handle(new ListCurriculumSubjectsQuery(
                schoolId: $schoolId,
                curriculumId: $selectedCurriculumId,
                includeInactive: true,
            ));
            if ($links !== null) {
                $linkedSubjects = array_map(
                    static function (CurriculumSubjectDTO $dto) use ($subjectById): array {
                        $subject = $subjectById[$dto->subjectId] ?? null;

                        return [
                            'id' => $dto->id,
                            'curriculum_id' => $dto->curriculumId,
                            'subject_id' => $dto->subjectId,
                            'subject_code' => $subject['code'] ?? null,
                            'subject_name' => $subject['name'] ?? null,
                            'weekly_hours' => $dto->weeklyHours,
                            'theory_hours' => $dto->theoryHours,
                            'practical_hours' => $dto->practicalHours,
                            'is_required' => $dto->isRequired,
                            'subject_order' => $dto->subjectOrder,
                            'status' => $dto->status,
                        ];
                    },
                    $links,
                );
            }
        }

        // Attach nested subject rows for each curriculum on the current page (list UI).
        $subjectsByName = [];
        foreach ($subjectById as $subject) {
            $name = (string) ($subject['name'] ?? '');
            if ($name !== '' && ! isset($subjectsByName[$name])) {
                $subjectsByName[$name] = $subject;
            }
        }
        foreach ($curriculaPayload['data'] as $index => $curriculumRow) {
            $curriculaPayload['data'][$index]['subjects'] = $this->mapCurriculumNestedSubjects(
                schoolId: $schoolId,
                curriculumId: (int) $curriculumRow['id'],
                branchName: $curriculumRow['branch_name'] ?? null,
                departmentName: $curriculumRow['department_name'] ?? null,
                subjectById: $subjectById,
                subjectsByName: $subjectsByName,
                linksHandler: $linksHandler,
            );
        }

        $this->securityAudit->record(
            SecurityEventType::CurriculumDataAccess,
            'curriculum.web.index',
            'listed',
            $user,
            'school:'.$schoolId,
            [
                'curricula_count' => $curriculaPayload['pagination']['total'],
                'subjects_count' => $subjectsPayload['pagination']['total'],
                'academic_year_id' => $academicYearId,
                'selected_curriculum_id' => $selectedCurriculumId,
            ],
        );

        return Inertia::render($curriculaPage ? 'curriculum/curricula' : 'curriculum/index', [
            'curricula' => $curriculaPayload,
            'subjects' => $subjectsPayload,
            'linkedSubjects' => $linkedSubjects,
            // «إنشاء منهج دراسي»: the year's teachers for each subject's «المدرسون».
            'teacherOptions' => $curriculaPage && $academicYearId !== null
                ? $teacherOptionsHandler->handle(new ListTeacherOptionsQuery($schoolId, $academicYearId))
                : [],
            'filters' => [
                'academic_year_id' => $allCurricula ? null : $academicYearId,
                'all_curricula' => $allCurricula,
                'curriculum_id' => $selectedCurriculumId,
                'q' => $q,
                'status' => $status,
                'class_id' => $classIds,
                'grade_level_id' => $gradeLevelIds,
                'specialization_id' => $specializationIds,
                'branch_id' => $branchIds,
                'branch' => $branch,
                'specialization' => $specialization,
                'page' => $page,
                'per_page' => $perPage,
                'subject_q' => $subjectQ,
                'subject_status' => $subjectStatus,
                'subject_type' => $subjectType,
                'subject_page' => $subjectPage,
                'subject_per_page' => $subjectPerPage,
            ],
            'filterOptions' => [
                'classes' => $filterOptions['classes'] ?? [],
                'sections' => $filterOptions['sections'] ?? [],
                'branches' => $filterOptions['branches'] ?? [],
                'departments' => $filterOptions['departments'] ?? [],
                'specializations' => $filterOptions['specializations'] ?? [],
            ],
            'authorization' => [
                'canView' => true,
                'canManage' => $user->can('manageCurriculum'),
            ],
        ]);
    }

    public function storeCurriculum(
        CreateCurriculumPageRequest $request,
        CreateCurriculumWithTeachersHandler $handler,
        CurriculumApplicationQueue $applyQueue,
    ): RedirectResponse {
        $schoolId = $this->schoolContext->requireId();
        $subjectIds = $request->validated('subject_ids') ?? [];
        $teachers = array_map(static fn (array $row): array => [
            'subject_id' => (int) $row['subject_id'],
            'subject_type' => isset($row['subject_type']) ? (int) $row['subject_type'] : null,
            'teacher_id' => (int) $row['teacher_id'],
            'role' => (int) $row['teacher_role'],
            'section_id' => isset($row['section_id']) ? (int) $row['section_id'] : null,
        ], array_values((array) ($request->validated('teachers') ?? [])));
        $result = $handler->handle(new CreateCurriculumWithTeachersCommand(new CreateCurriculumCommand(
            schoolId: $schoolId,
            academicYearId: (int) $request->validated('academic_year_id'),
            gradeLevelId: (int) $request->validated('grade_level_id'),
            name: (string) $request->validated('name'),
            specializationId: $request->validated('specialization_id') !== null
                ? (int) $request->validated('specialization_id')
                : null,
            idempotencyKey: $this->idempotencyKey($request),
            subjectIds: array_map(static fn (mixed $id): int => (int) $id, is_array($subjectIds) ? $subjectIds : []),
            departmentId: (int) $request->validated('department_id'),
            branchId: (int) $request->validated('branch_id'),
            classId: (int) $request->validated('class_id'),
            sectionId: $request->validated('section_id') !== null ? (int) $request->validated('section_id') : null,
            plannedSubjectCount: (int) $request->validated('planned_subject_count'),
        ), $teachers));

        if ($result->failed()) {
            return redirect()->back()->withErrors([
                'curriculum' => $result->errors[0] ?? 'curriculum.curriculum_create_failed',
            ]);
        }

        $this->securityAudit->record(
            SecurityEventType::CurriculumDataModified,
            'curriculum.web.curricula.store',
            'created',
            $request->user(),
            'curriculum:'.$result->curriculumId,
            ['from_idempotency' => $result->fromIdempotencyCache],
        );
        // The class's enrolled students get the curriculum's required subjects (queued — never in the request).
        $applyQueue->queueForCurriculum($schoolId, $result->curriculumId);

        // The new curriculum opens on its own page.
        return redirect()->route('curriculum.show', ['curriculum' => $result->curriculumId])
            ->with('success', 'flash.curriculum.created');
    }

    /** «تعديل منهج»: the whole curriculum — year, place, name, «عدد المواد», subjects and teachers — in one step. */
    public function syncCurriculum(
        int $curriculum,
        UpdateCurriculumPageRequest $request,
        UpdateCurriculumWithTeachersHandler $handler,
        CurriculumApplicationQueue $applyQueue,
    ): RedirectResponse {
        $schoolId = $this->schoolContext->requireId();
        $result = $handler->handle(new UpdateCurriculumWithTeachersCommand(
            schoolId: $schoolId,
            curriculumId: $curriculum,
            academicYearId: (int) $request->validated('academic_year_id'),
            gradeLevelId: (int) $request->validated('grade_level_id'),
            branchId: (int) $request->validated('branch_id'),
            departmentId: (int) $request->validated('department_id'),
            classId: (int) $request->validated('class_id'),
            name: (string) $request->validated('name'),
            plannedSubjectCount: (int) $request->validated('planned_subject_count'),
            subjectIds: array_map(static fn (mixed $id): int => (int) $id, (array) ($request->validated('subject_ids') ?? [])),
            teachers: array_map(static fn (array $row): array => [
                'subject_id' => (int) $row['subject_id'],
                'subject_type' => isset($row['subject_type']) ? (int) $row['subject_type'] : null,
                'teacher_id' => (int) $row['teacher_id'],
                'role' => (int) $row['teacher_role'],
                'section_id' => isset($row['section_id']) ? (int) $row['section_id'] : null,
            ], array_values((array) ($request->validated('teachers') ?? []))),
            idempotencyKey: $this->idempotencyKey($request),
        ));

        if ($result->failed()) {
            return redirect()->back()->withErrors(['curriculum' => $result->errors[0] ?? 'curriculum.curriculum_update_failed']);
        }

        $this->securityAudit->record(
            SecurityEventType::CurriculumDataModified,
            'curriculum.web.curricula.sync',
            'updated',
            $request->user(),
            'curriculum:'.$curriculum,
            ['subjects' => count((array) ($request->validated('subject_ids') ?? []))],
        );
        // New subjects (or a new class) reach the enrolled students automatically.
        $applyQueue->queueForCurriculum($schoolId, $curriculum);

        return redirect()->back()->with('success', 'flash.curriculum.updated');
    }

    public function updateCurriculum(
        int $curriculum,
        UpdateCurriculumRequest $request,
        UpdateCurriculumHandler $handler,
    ): RedirectResponse {
        $fields = [];
        if ($request->exists('name')) {
            $fields['name'] = (string) $request->validated('name');
        }
        if ($request->exists('specialization_id')) {
            $fields['specialization_id'] = $request->validated('specialization_id') !== null
                ? (int) $request->validated('specialization_id')
                : null;
        }
        if ($request->exists('department_id')) {
            $fields['department_id'] = $request->validated('department_id') !== null
                ? (int) $request->validated('department_id')
                : null;
        }
        if ($request->exists('planned_subject_count')) {
            $fields['planned_subject_count'] = $request->validated('planned_subject_count') !== null
                ? (int) $request->validated('planned_subject_count')
                : null;
        }

        $result = $handler->handle(new UpdateCurriculumCommand(
            schoolId: $this->schoolContext->requireId(),
            curriculumId: $curriculum,
            fields: $fields,
            idempotencyKey: $this->idempotencyKey($request),
        ));

        if ($result->failed()) {
            return redirect()->back()->withErrors([
                'curriculum' => $result->errors[0] ?? 'curriculum.curriculum_update_failed',
            ]);
        }

        $this->securityAudit->record(
            SecurityEventType::CurriculumDataModified,
            'curriculum.web.curricula.update',
            'updated',
            $request->user(),
            'curriculum:'.$result->curriculumId,
            ['fields' => $result->fields],
        );

        return redirect()->back()->with('success', 'flash.curriculum.updated');
    }

    public function deactivateCurriculum(
        int $curriculum,
        DeactivateCurriculumRequest $request,
        DeactivateCurriculumHandler $handler,
    ): RedirectResponse {
        $result = $handler->handle(new DeactivateCurriculumCommand(
            schoolId: $this->schoolContext->requireId(),
            curriculumId: $curriculum,
            idempotencyKey: $this->idempotencyKey($request),
        ));

        if ($result->failed()) {
            return redirect()->back()->withErrors([
                'curriculum' => $result->errors[0] ?? 'curriculum.curriculum_deactivate_failed',
            ]);
        }

        $this->securityAudit->record(
            SecurityEventType::CurriculumDataModified,
            'curriculum.web.curricula.deactivate',
            'deactivated',
            $request->user(),
            'curriculum:'.$result->curriculumId,
        );

        return redirect()->back()->with('success', 'flash.curriculum.deactivated');
    }

    /** Queue: assign this curriculum's required subjects to every active enrollment it governs. */
    public function applyCurriculumToEnrollments(
        int $curriculum,
        ApplyCurriculumToEnrollmentsRequest $request,
        CurriculumApplicationQueue $queue,
    ): RedirectResponse {
        $schoolId = $this->schoolContext->requireId();
        $queue->queueForCurriculum($schoolId, $curriculum);

        $this->securityAudit->record(
            SecurityEventType::EnrollmentDataModified,
            'curriculum.web.curricula.apply_to_enrollments',
            'queued',
            $request->user(),
            'curriculum:'.$curriculum,
        );

        return redirect()->back()->with('success', 'flash.curriculum.appliedToEnrollmentsQueued');
    }

    public function reactivateCurriculum(
        int $curriculum,
        ReactivateCurriculumRequest $request,
        ReactivateCurriculumHandler $handler,
        CurriculumApplicationQueue $applyQueue,
    ): RedirectResponse {
        $schoolId = $this->schoolContext->requireId();
        $result = $handler->handle(new ReactivateCurriculumCommand(
            schoolId: $schoolId,
            curriculumId: $curriculum,
            idempotencyKey: $this->idempotencyKey($request),
        ));

        if ($result->failed()) {
            return redirect()->back()->withErrors([
                'curriculum' => $result->errors[0] ?? 'curriculum.curriculum_reactivate_failed',
            ]);
        }

        $this->securityAudit->record(
            SecurityEventType::CurriculumDataModified,
            'curriculum.web.curricula.reactivate',
            'reactivated',
            $request->user(),
            'curriculum:'.$result->curriculumId,
        );
        $applyQueue->queueForCurriculum($schoolId, $result->curriculumId);

        return redirect()->back()->with('success', 'flash.curriculum.reactivated');
    }

    public function storeSubject(
        CreateSubjectRequest $request,
        CreateSubjectHandler $handler,
    ): RedirectResponse {
        $result = $handler->handle(new CreateSubjectCommand(
            code: (string) $request->validated('code'),
            name: (string) $request->validated('name'),
            nameEn: $request->validated('name_en'),
            subjectType: (int) ($request->validated('subject_type') ?? 0),
            creditHours: $request->validated('credit_hours') !== null
                ? (int) $request->validated('credit_hours')
                : null,
            maxGrade: (int) ($request->validated('max_grade') ?? 100),
            passGrade: (int) ($request->validated('pass_grade') ?? 50),
            idempotencyKey: $this->idempotencyKey($request),
            prerequisitesText: $request->validated('prerequisites_text'),
            subjectTypes: array_map('intval', (array) ($request->validated('subject_types') ?? [])),
            subjectTypeHours: (array) ($request->validated('subject_type_hours') ?? []),
        ));

        if ($result->failed()) {
            return redirect()->back()->withErrors([
                'subject' => $result->errors[0] ?? 'curriculum.subject_create_failed',
            ]);
        }

        $this->securityAudit->record(
            SecurityEventType::CurriculumDataModified,
            'curriculum.web.subjects.store',
            'created',
            $request->user(),
            'subject:'.$result->subjectId,
        );

        return redirect()->back()->with('success', 'flash.curriculum.subjectCreated');
    }

    public function updateSubject(
        int $subject,
        UpdateSubjectRequest $request,
        UpdateSubjectHandler $handler,
    ): RedirectResponse {
        $fields = [];
        foreach (['name', 'name_en', 'subject_type', 'subject_types', 'subject_type_hours', 'credit_hours', 'max_grade', 'pass_grade', 'prerequisites_text', 'abbreviation', 'color_hue'] as $key) {
            if ($request->exists($key)) {
                $fields[$key] = $request->validated($key);
            }
        }

        $result = $handler->handle(new UpdateSubjectCommand(
            subjectId: $subject,
            fields: $fields,
            idempotencyKey: $this->idempotencyKey($request),
        ));

        if ($result->failed()) {
            return redirect()->back()->withErrors([
                'subject' => $result->errors[0] ?? 'curriculum.subject_update_failed',
            ]);
        }

        $this->securityAudit->record(
            SecurityEventType::CurriculumDataModified,
            'curriculum.web.subjects.update',
            'updated',
            $request->user(),
            'subject:'.$result->subjectId,
        );

        return redirect()->back()->with('success', 'flash.curriculum.subjectUpdated');
    }

    public function deactivateSubject(
        int $subject,
        DeactivateSubjectRequest $request,
        DeactivateSubjectHandler $handler,
    ): RedirectResponse {
        $result = $handler->handle(new DeactivateSubjectCommand(
            subjectId: $subject,
            idempotencyKey: $this->idempotencyKey($request),
        ));

        if ($result->failed()) {
            return redirect()->back()->withErrors([
                'subject' => $result->errors[0] ?? 'curriculum.subject_deactivate_failed',
            ]);
        }

        $this->securityAudit->record(
            SecurityEventType::CurriculumDataModified,
            'curriculum.web.subjects.deactivate',
            'deactivated',
            $request->user(),
            'subject:'.$result->subjectId,
        );

        return redirect()->back()->with('success', 'flash.curriculum.subjectDeactivated');
    }

    public function reactivateSubject(
        int $subject,
        ReactivateSubjectRequest $request,
        ReactivateSubjectHandler $handler,
    ): RedirectResponse {
        $result = $handler->handle(new ReactivateSubjectCommand(
            subjectId: $subject,
            idempotencyKey: $this->idempotencyKey($request),
        ));

        if ($result->failed()) {
            return redirect()->back()->withErrors([
                'subject' => $result->errors[0] ?? 'curriculum.subject_reactivate_failed',
            ]);
        }

        $this->securityAudit->record(
            SecurityEventType::CurriculumDataModified,
            'curriculum.web.subjects.reactivate',
            'reactivated',
            $request->user(),
            'subject:'.$result->subjectId,
        );

        return redirect()->back()->with('success', 'flash.curriculum.subjectReactivated');
    }

    public function storeCurriculumSubject(
        int $curriculum,
        LinkCurriculumSubjectRequest $request,
        LinkCurriculumSubjectHandler $handler,
        CurriculumApplicationQueue $applyQueue,
    ): RedirectResponse {
        $schoolId = $this->schoolContext->requireId();
        $result = $handler->handle(new LinkCurriculumSubjectCommand(
            schoolId: $schoolId,
            curriculumId: $curriculum,
            subjectId: (int) $request->validated('subject_id'),
            weeklyHours: $request->validated('weekly_hours') !== null
                ? (int) $request->validated('weekly_hours')
                : null,
            isRequired: (bool) ($request->validated('is_required') ?? true),
            subjectOrder: (int) ($request->validated('subject_order') ?? 0),
            idempotencyKey: $this->idempotencyKey($request),
            theoryHours: $this->nullableHours($request->validated('theory_hours')),
            practicalHours: $this->nullableHours($request->validated('practical_hours')),
        ));

        if ($result->failed()) {
            return redirect()->back()->withErrors([
                'link' => $result->errors[0] ?? 'curriculum.curriculum_subject_link_failed',
            ]);
        }

        $this->securityAudit->record(
            SecurityEventType::CurriculumDataModified,
            'curriculum.web.curriculum_subjects.store',
            'linked',
            $request->user(),
            'curriculum_subject:'.$result->linkId,
        );
        $applyQueue->queueForCurriculum($schoolId, $curriculum);

        return redirect()->back()->with('success', 'flash.curriculum.subjectLinked');
    }

    /** «نظري / عملي» hours of a subject in a curriculum. */
    public function updateCurriculumSubjectHours(
        int $link,
        UpdateCurriculumSubjectHoursRequest $request,
        UpdateCurriculumSubjectHoursHandler $handler,
    ): RedirectResponse {
        $result = $handler->handle(new UpdateCurriculumSubjectHoursCommand(
            schoolId: $this->schoolContext->requireId(),
            linkId: $link,
            theoryHours: $this->nullableHours($request->validated('theory_hours')),
            practicalHours: $this->nullableHours($request->validated('practical_hours')),
            idempotencyKey: $this->idempotencyKey($request),
        ));

        if ($result->failed()) {
            return redirect()->back()->withErrors([
                'link' => $result->errors[0] ?? 'curriculum.curriculum_subject_link_failed',
            ]);
        }

        $this->securityAudit->record(
            SecurityEventType::CurriculumDataModified,
            'curriculum.web.curriculum_subjects.hours',
            'updated',
            $request->user(),
            'curriculum_subject:'.$result->linkId,
        );

        return redirect()->back()->with('success', 'flash.curriculum.subjectHoursUpdated');
    }

    /** «حذف المادة» (shared catalogue) — refused while a curriculum, teacher, grade… uses it. */
    public function destroySubject(int $subject, DeleteCurriculumRecordRequest $request, DeleteRecordHandler $handler): RedirectResponse
    {
        // Linked to a curriculum: refused (`delete.linked?with=المناهج`) unless the owner chose
        // «حذف من المناهج وحذف المادة» in the warning.
        $entity = $request->boolean('detach_curricula') ? 'subject_detach' : 'subject';

        return $this->deleteRecord($request, $handler, $entity, $subject, 'flash.curriculum.subjectDeleted');
    }

    /** «حذف المنهج» — with its subject lines (the subjects stay). */
    public function destroyCurriculum(int $curriculum, DeleteCurriculumRecordRequest $request, DeleteRecordHandler $handler): RedirectResponse
    {
        return $this->deleteRecord($request, $handler, 'curriculum', $curriculum, 'flash.curriculum.curriculumDeleted');
    }

    /** «المدرسون» of a curriculum subject: the main (or only) teacher, or an assistant once the main one is set. */
    public function storeCurriculumTeacher(
        int $link,
        AssignCurriculumTeacherRequest $request,
        AssignCurriculumTeacherHandler $handler,
    ): RedirectResponse {
        $result = $handler->handle(new AssignCurriculumTeacherCommand(
            schoolId: $this->schoolContext->requireId(),
            curriculumSubjectId: $link,
            teacherId: (int) $request->validated('teacher_id'),
            role: (int) $request->validated('teacher_role'),
            idempotencyKey: $this->idempotencyKey($request),
            subjectType: $request->validated('subject_type') !== null ? (int) $request->validated('subject_type') : null,
            sectionId: $request->validated('section_id') !== null ? (int) $request->validated('section_id') : null,
        ));

        if ($result->failed()) {
            return redirect()->back()->withErrors(['teacher' => $result->errors[0] ?? 'teachers.assignment_failed']);
        }

        $this->securityAudit->record(
            SecurityEventType::CurriculumDataModified,
            'curriculum.web.curriculum_subjects.teachers.store',
            'assigned',
            $request->user(),
            'teaching_assignment:'.$result->assignmentId,
            ['curriculum_subject_id' => $link, 'role' => (int) $request->validated('teacher_role')],
        );

        return redirect()->back()->with('success', 'flash.curriculum.teacherAssigned');
    }

    /** The teacher leaves the subject (ended with today's date; the history row stays). */
    public function endCurriculumTeacher(
        int $link,
        int $assignment,
        EndCurriculumTeacherRequest $request,
        EndCurriculumTeacherHandler $handler,
    ): RedirectResponse {
        $result = $handler->handle(new EndCurriculumTeacherCommand(
            schoolId: $this->schoolContext->requireId(),
            curriculumSubjectId: $link,
            assignmentId: $assignment,
        ));

        if ($result->failed()) {
            return redirect()->back()->withErrors(['teacher' => $result->errors[0] ?? 'teachers.assignment_not_found']);
        }

        $this->securityAudit->record(
            SecurityEventType::CurriculumDataModified,
            'curriculum.web.curriculum_subjects.teachers.end',
            'ended',
            $request->user(),
            'teaching_assignment:'.$assignment,
            ['curriculum_subject_id' => $link],
        );

        return redirect()->back()->with('success', 'flash.curriculum.teacherRemoved');
    }

    /** Remove one subject line from a curriculum. */
    public function destroyCurriculumSubject(int $link, DeleteCurriculumRecordRequest $request, DeleteRecordHandler $handler): RedirectResponse
    {
        return $this->deleteRecord($request, $handler, 'curriculum_subject', $link, 'flash.curriculum.subjectLinkDeleted');
    }

    /** Remove a subject from a curriculum by the pair (curriculum, subject) — used by the curricula table. */
    public function destroyCurriculumSubjectPair(
        int $curriculum,
        int $subject,
        DeleteCurriculumRecordRequest $request,
        DeleteRecordHandler $handler,
        ListCurriculumSubjectsHandler $links,
    ): RedirectResponse {
        $match = null;
        foreach ($links->handle(new ListCurriculumSubjectsQuery($this->schoolContext->requireId(), $curriculum, true)) ?? [] as $link) {
            if ($link->subjectId === $subject) {
                $match = $link->id;
            }
        }
        if ($match === null) {
            return redirect()->back()->withErrors(['delete' => 'delete.not_found']);
        }

        return $this->deleteRecord($request, $handler, 'curriculum_subject', $match, 'flash.curriculum.subjectLinkDeleted');
    }

    public function destroyPrerequisite(int $prerequisite, DeleteCurriculumRecordRequest $request, DeleteRecordHandler $handler): RedirectResponse
    {
        return $this->deleteRecord($request, $handler, 'prerequisite', $prerequisite, 'flash.curriculum.prerequisiteDeleted');
    }

    private function deleteRecord(
        DeleteCurriculumRecordRequest $request,
        DeleteRecordHandler $handler,
        string $entity,
        int $id,
        string $flash,
    ): RedirectResponse {
        $result = $handler->handle(new DeleteRecordCommand($entity, $this->schoolContext->requireId(), $id));
        if ($result->failed()) {
            return redirect()->back()->withErrors(['delete' => $result->errors[0]]);
        }

        $this->securityAudit->record(
            SecurityEventType::CurriculumDataModified,
            'curriculum.web.'.$entity.'.delete',
            'deleted',
            $request->user(),
            $entity.':'.$id,
        );

        return redirect()->back()->with('success', $flash);
    }

    private function nullableHours(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }

    public function deactivateCurriculumSubject(
        int $link,
        DeactivateCurriculumSubjectRequest $request,
        DeactivateCurriculumSubjectHandler $handler,
    ): RedirectResponse {
        $result = $handler->handle(new DeactivateCurriculumSubjectCommand(
            schoolId: $this->schoolContext->requireId(),
            linkId: $link,
            idempotencyKey: $this->idempotencyKey($request),
        ));

        if ($result->failed()) {
            return redirect()->back()->withErrors([
                'link' => $result->errors[0] ?? 'curriculum.curriculum_subject_deactivate_failed',
            ]);
        }

        $this->securityAudit->record(
            SecurityEventType::CurriculumDataModified,
            'curriculum.web.curriculum_subjects.deactivate',
            'deactivated',
            $request->user(),
            'curriculum_subject:'.$result->linkId,
        );

        return redirect()->back()->with('success', 'flash.curriculum.subjectLinkDeactivated');
    }

    public function reactivateCurriculumSubject(
        int $link,
        ReactivateCurriculumSubjectRequest $request,
        ReactivateCurriculumSubjectHandler $handler,
        CurriculumApplicationQueue $applyQueue,
    ): RedirectResponse {
        $schoolId = $this->schoolContext->requireId();
        $result = $handler->handle(new ReactivateCurriculumSubjectCommand(
            schoolId: $schoolId,
            linkId: $link,
            idempotencyKey: $this->idempotencyKey($request),
        ));

        if ($result->failed()) {
            return redirect()->back()->withErrors([
                'link' => $result->errors[0] ?? 'curriculum.curriculum_subject_reactivate_failed',
            ]);
        }

        $this->securityAudit->record(
            SecurityEventType::CurriculumDataModified,
            'curriculum.web.curriculum_subjects.reactivate',
            'reactivated',
            $request->user(),
            'curriculum_subject:'.$result->linkId,
        );
        // The subject returns to the curriculum's students too (queued, like adding it).
        if ($result->curriculumId !== null) {
            $applyQueue->queueForCurriculum($schoolId, $result->curriculumId);
        }

        return redirect()->back()->with('success', 'flash.curriculum.subjectLinkReactivated');
    }

    public function show(
        Request $request,
        int $curriculum,
        GetCurriculumHandler $getCurriculum,
        ListCurriculumSubjectsHandler $linksHandler,
        ListSubjectsHandler $subjectsHandler,
        ListSubjectPrerequisitesHandler $prereqHandler,
        EnrollmentReadRepositoryInterface $enrollmentReads,
        ListEnrollmentSubjectsHandler $enrollmentSubjectsHandler,
        ListCurriculumTeachersHandler $teachersHandler,
        ListCurriculumLineStatsHandler $statsHandler,
        ListCurriculaHandler $curriculaHandler,
        ListEnrollmentsSubjectsHandler $studentsSubjectsHandler,
    ): Response {
        $user = $request->user();
        assert($user !== null);
        if (! $user->can('viewCurriculum')) {
            throw new AuthorizationException('This action is unauthorized.');
        }

        $schoolId = $this->schoolContext->requireId();
        $dto = $getCurriculum->handle(new GetCurriculumQuery($schoolId, $curriculum));
        if ($dto === null) {
            abort(404);
        }

        $filterOptions = $enrollmentReads->listFilterOptions($schoolId, $dto->academicYearId);
        $meta = $this->buildLabelMaps($filterOptions);
        [$plan] = $this->withLineStats([$this->mapCurriculumRow($dto, $meta)], $schoolId, $statsHandler);
        // «الصفحة الرئيسية» filters switch the curriculum shown on this page: every curriculum's place (all years, light).
        $places = $curriculaHandler->handle(new ListCurriculaQuery(
            schoolId: $schoolId,
            academicYearId: null,
            includeInactive: true,
            page: 1,
            perPage: 100,
            paginate: true,
        ));
        assert(isset($places['items']));
        $placeKeys = array_flip(['id', 'name', 'academic_year_id', 'branch_name', 'department_name', 'specialization_name', 'grade_level_id', 'grade_level_name', 'class_id', 'status']);
        $curriculumPlaces = array_map(
            fn (CurriculumDTO $row): array => array_intersect_key($this->mapCurriculumRow($row, $meta), $placeKeys),
            $places['items'],
        );
        // «المدرسون» of each subject line (main teacher first) and the school's teachers for the year.
        $curriculumTeachers = $teachersHandler->handle(new ListCurriculumTeachersQuery($schoolId, $curriculum, $dto->academicYearId));

        $subjectById = $this->subjectRowsById($subjectsHandler);
        [$links, $linkedSubjects] = $this->linkedSubjectRows(
            $schoolId,
            $curriculum,
            $subjectById,
            $curriculumTeachers['byLine'],
            $meta,
            $linksHandler,
        );
        $prerequisites = [];
        foreach ($links as $link) {
            foreach ($prereqHandler->handle(new ListSubjectPrerequisitesQuery($link->subjectId, true)) as $prereq) {
                $prerequisites[] = [
                    'id' => $prereq->id,
                    'subject_id' => $prereq->subjectId,
                    'subject_name' => $subjectById[$prereq->subjectId]['name'] ?? null,
                    'prerequisite_subject_id' => $prereq->prerequisiteSubjectId,
                    'prerequisite_subject_name' => $subjectById[$prereq->prerequisiteSubjectId]['name'] ?? null,
                    'status' => $prereq->status,
                ];
            }
        }

        $departmentId = $plan['department_id'] ?? null;
        $enrollmentsResult = $enrollmentReads->paginate(
            schoolId: $schoolId,
            academicYearId: $dto->academicYearId,
            page: max(1, (int) $request->query('enrollment_page', 1)),
            perPage: min(max(1, (int) $request->query('enrollment_per_page', 17)), 50),
            status: 1,
            q: trim((string) $request->query('enrollment_q', '')),
            // The students this curriculum governs: its class (each specialization has its own), and the section
            // chosen in the side column («الشعبة»).
            classId: $dto->classId,
            sectionId: max(0, (int) $request->query('section', 0)) ?: null,
            specializationId: $dto->specializationId,
            branchId: $plan['branch_id'] ?? null,
            departmentId: is_int($departmentId) ? $departmentId : null,
            gradeLevelId: $dto->gradeLevelId,
        );

        $selectedEnrollmentId = $request->filled('enrollment_id')
            ? (int) $request->query('enrollment_id')
            : null;
        $enrollmentSubjects = [];
        if ($selectedEnrollmentId !== null) {
            $assigned = $enrollmentSubjectsHandler->handle(new ListEnrollmentSubjectsQuery(
                schoolId: $schoolId,
                enrollmentId: $selectedEnrollmentId,
            ));
            if ($assigned !== null) {
                $enrollmentSubjects = array_map(
                    static function ($row) use ($subjectById): array {
                        $subject = $subjectById[$row->subjectId] ?? null;

                        return [
                            'id' => $row->id,
                            'enrollment_id' => $row->enrollmentId,
                            'subject_id' => $row->subjectId,
                            'subject_code' => $subject['code'] ?? null,
                            'subject_name' => $subject['name'] ?? null,
                            'is_elective' => $row->isElective,
                            'status' => $row->status,
                        ];
                    },
                    $assigned,
                );
            }
        }

        // «المواد المسندة» of the students chosen on «الطلاب» (`subjects_for=1,2,…`): asked by the form, in one read.
        $studentSubjects = [];
        $subjectsFor = array_map('intval', array_filter(explode(',', (string) $request->query('subjects_for', '')), 'is_numeric'));
        if ($subjectsFor !== []) {
            foreach ($studentsSubjectsHandler->handle(new ListEnrollmentsSubjectsQuery($schoolId, $subjectsFor)) as $enrollmentId => $rows) {
                $studentSubjects[(string) $enrollmentId] = array_map(static function ($row) use ($subjectById): array {
                    $subject = $subjectById[$row->subjectId] ?? null;

                    return [
                        'id' => $row->id,
                        'subject_id' => $row->subjectId,
                        'subject_code' => $subject['code'] ?? null,
                        'subject_name' => $subject['name'] ?? null,
                        'is_elective' => $row->isElective,
                    ];
                }, $rows);
            }
        }

        $this->securityAudit->record(
            SecurityEventType::CurriculumDataAccess,
            'curriculum.web.show',
            'viewed',
            $user,
            'curriculum:'.$curriculum,
            [],
        );

        return Inertia::render('curriculum/show', [
            'curriculum' => $plan,
            'linkedSubjects' => $linkedSubjects,
            'prerequisites' => $prerequisites,
            'subjectOptions' => array_values($subjectById),
            'curriculumPlaces' => $curriculumPlaces,
            'teacherOptions' => $curriculumTeachers['options'],
            'enrollments' => [
                'data' => array_map(static fn ($e): array => $e->toArray(), $enrollmentsResult['items']),
                'pagination' => $enrollmentsResult['pagination'],
            ],
            'selectedEnrollmentId' => $selectedEnrollmentId,
            'enrollmentSubjects' => $enrollmentSubjects,
            'studentSubjects' => (object) $studentSubjects,
            'filterOptions' => [
                'classes' => $filterOptions['classes'] ?? [],
                'sections' => $filterOptions['sections'] ?? [],
                'branches' => $filterOptions['branches'] ?? [],
                'departments' => $filterOptions['departments'] ?? [],
                'specializations' => $filterOptions['specializations'] ?? [],
            ],
            'filters' => [
                'enrollment_q' => trim((string) $request->query('enrollment_q', '')),
                'enrollment_page' => (int) $request->query('enrollment_page', 1),
                'tab' => (string) $request->query('tab', 'subjects'),
                // «الشعبة» of the side column: only that section's table (0 = every section).
                'section' => max(0, (int) $request->query('section', 0)),
            ],
            'authorization' => [
                'canView' => true,
                'canManage' => $user->can('manageCurriculum'),
                'canAssignEnrollmentSubjects' => $user->can('updateAny', EnrollmentRecord::class),
            ],
        ]);
    }

    public function storePrerequisite(
        int $subject,
        AddSubjectPrerequisiteRequest $request,
        AddSubjectPrerequisiteHandler $handler,
    ): RedirectResponse {
        $result = $handler->handle(new AddSubjectPrerequisiteCommand(
            subjectId: $subject,
            prerequisiteSubjectId: (int) $request->validated('prerequisite_subject_id'),
            idempotencyKey: $this->idempotencyKey($request),
        ));

        if ($result->failed()) {
            return redirect()->back()->withErrors([
                'prerequisite' => $result->errors[0] ?? 'curriculum.prerequisite_create_failed',
            ]);
        }

        $this->securityAudit->record(
            SecurityEventType::CurriculumDataModified,
            'curriculum.web.prerequisites.store',
            'created',
            $request->user(),
            'prerequisite:'.$result->prerequisiteId,
        );

        return redirect()->back()->with('success', 'flash.curriculum.prerequisiteCreated');
    }

    public function deactivatePrerequisite(
        int $prerequisite,
        DeactivateSubjectPrerequisiteRequest $request,
        DeactivateSubjectPrerequisiteHandler $handler,
    ): RedirectResponse {
        $result = $handler->handle(new DeactivateSubjectPrerequisiteCommand(
            prerequisiteId: $prerequisite,
            idempotencyKey: $this->idempotencyKey($request),
        ));

        if ($result->failed()) {
            return redirect()->back()->withErrors([
                'prerequisite' => $result->errors[0] ?? 'curriculum.prerequisite_deactivate_failed',
            ]);
        }

        $this->securityAudit->record(
            SecurityEventType::CurriculumDataModified,
            'curriculum.web.prerequisites.deactivate',
            'deactivated',
            $request->user(),
            'prerequisite:'.$result->prerequisiteId,
        );

        return redirect()->back()->with('success', 'flash.curriculum.prerequisiteDeactivated');
    }

    public function reactivatePrerequisite(
        int $prerequisite,
        ReactivateSubjectPrerequisiteRequest $request,
        ReactivateSubjectPrerequisiteHandler $handler,
    ): RedirectResponse {
        $result = $handler->handle(new ReactivateSubjectPrerequisiteCommand(
            prerequisiteId: $prerequisite,
            idempotencyKey: $this->idempotencyKey($request),
        ));

        if ($result->failed()) {
            return redirect()->back()->withErrors([
                'prerequisite' => $result->errors[0] ?? 'curriculum.prerequisite_reactivate_failed',
            ]);
        }

        $this->securityAudit->record(
            SecurityEventType::CurriculumDataModified,
            'curriculum.web.prerequisites.reactivate',
            'reactivated',
            $request->user(),
            'prerequisite:'.$result->prerequisiteId,
        );

        return redirect()->back()->with('success', 'flash.curriculum.prerequisiteReactivated');
    }

    public function assignEnrollmentSubject(
        int $enrollment,
        AssignEnrollmentSubjectRequest $request,
        AssignEnrollmentSubjectHandler $handler,
    ): RedirectResponse {
        $result = $handler->handle(new AssignEnrollmentSubjectCommand(
            schoolId: $this->schoolContext->requireId(),
            enrollmentId: $enrollment,
            subjectId: (int) $request->validated('subject_id'),
            isElective: (bool) ($request->validated('is_elective') ?? false),
            idempotencyKey: $this->idempotencyKey($request),
        ));

        if ($result->failed()) {
            return redirect()->back()->withErrors([
                'enrollment_subject' => $result->errors[0] ?? 'enrollment.subject_assign_failed',
            ]);
        }

        $this->securityAudit->record(
            SecurityEventType::EnrollmentDataModified,
            'curriculum.web.enrollment_subjects.store',
            'assigned',
            $request->user(),
            'enrollment_subject:'.$result->linkId,
        );

        return redirect()->back()->with('success', 'flash.curriculum.enrollmentSubjectAssigned');
    }

    /** «إلغاء» a student's subject from «المواد المسندة» (status 2; assigning it again reactivates it). */
    public function deactivateEnrollmentSubject(
        int $link,
        DeactivateEnrollmentSubjectRequest $request,
        DeactivateEnrollmentSubjectHandler $handler,
    ): RedirectResponse {
        $result = $handler->handle(new DeactivateEnrollmentSubjectCommand(
            schoolId: $this->schoolContext->requireId(),
            linkId: $link,
            idempotencyKey: $this->idempotencyKey($request),
        ));

        if ($result->failed()) {
            return redirect()->back()->withErrors([
                'enrollment_subject' => $result->errors[0] ?? 'enrollment.subject_deactivate_failed',
            ]);
        }

        $this->securityAudit->record(
            SecurityEventType::EnrollmentDataModified,
            'curriculum.web.enrollment_subjects.deactivate',
            'deactivated',
            $request->user(),
            'enrollment_subject:'.$result->linkId,
            ['from_idempotency' => $result->fromIdempotencyCache],
        );

        return redirect()->back()->with('success', 'flash.curriculum.enrollmentSubjectDeactivated');
    }

    /**
     * Every subject of the school (inactive too: a line whose subject was set «غير نشط» keeps its name and can be
     * set «نشط» again), by id, as the curriculum page reads it.
     *
     * @return array<int, array<string, mixed>>
     */
    private function subjectRowsById(ListSubjectsHandler $subjectsHandler): array
    {
        $subjects = $subjectsHandler->handle(new ListSubjectsQuery(includeInactive: true));
        assert(is_array($subjects) && ! isset($subjects['items']));
        $subjectById = [];
        foreach ($subjects as $subject) {
            assert($subject instanceof SubjectDTO);
            $subjectById[$subject->id] = [
                'id' => $subject->id,
                'code' => $subject->code,
                'name' => $subject->name,
                'name_en' => $subject->nameEn,
                'subject_type' => $subject->subjectType,
                'credit_hours' => $subject->creditHours,
                'max_grade' => $subject->maxGrade,
                'pass_grade' => $subject->passGrade,
                'status' => $subject->status,
                'subject_types' => $subject->subjectTypes,
                // type → hours as an object ({"3": 2, "4": 3}).
                'subject_type_hours' => (object) $subject->subjectTypeHours,
            ];
        }

        return $subjectById;
    }

    /**
     * A curriculum's subject lines as its table shows them: the subject's own data and «المدرسون» of each line.
     *
     * @param  array<int, array<string, mixed>>  $subjectById
     * @param  array<int, list<array<string, mixed>>>  $teachersByLine
     * @param  array<string, mixed>  $meta
     * @return array{0: list<\App\Application\Curriculum\DTOs\CurriculumSubjectDTO>, 1: list<array<string, mixed>>}
     */
    private function linkedSubjectRows(
        int $schoolId,
        int $curriculumId,
        array $subjectById,
        array $teachersByLine,
        array $meta,
        ListCurriculumSubjectsHandler $linksHandler,
    ): array {
        $links = $linksHandler->handle(new ListCurriculumSubjectsQuery($schoolId, $curriculumId, true)) ?? [];
        $rows = [];
        foreach ($links as $link) {
            $subject = $subjectById[$link->subjectId] ?? null;
            $rows[] = [
                'id' => $link->id,
                'curriculum_id' => $link->curriculumId,
                'subject_id' => $link->subjectId,
                'subject_code' => $subject['code'] ?? null,
                'subject_name' => $subject['name'] ?? null,
                'weekly_hours' => $link->weeklyHours,
                'theory_hours' => $link->theoryHours,
                'practical_hours' => $link->practicalHours,
                'is_required' => $link->isRequired,
                'subject_order' => $link->subjectOrder,
                'status' => $link->status,
                // The parts a teacher may take (نظري، عملي …).
                'subject_types' => $subject['subject_types'] ?? [],
                // The subjects table: «الاسم بالانكليزي», «نوع المادة مع الساعات», «الدرجة العظمى», «درجة النجاح».
                'subject_name_en' => $subject['name_en'] ?? null,
                'subject_status' => $subject['status'] ?? null,
                'subject_type' => $subject['subject_type'] ?? null,
                'subject_type_hours' => $subject['subject_type_hours'] ?? (object) [],
                'credit_hours' => $subject['credit_hours'] ?? null,
                'max_grade' => $subject['max_grade'] ?? null,
                'pass_grade' => $subject['pass_grade'] ?? null,
                'teachers' => array_map(static fn (array $row): array => [
                    'assignment_id' => $row['assignment_id'],
                    'teacher_id' => $row['teacher_id'],
                    'name' => $row['teacher_name'],
                    'employee_code' => $row['employee_code'],
                    'role' => $row['role'],
                    'subject_type' => $row['subject_type'],
                    'section_id' => $row['section_id'],
                    'section_name' => $row['section_id'] !== null ? ($meta['sectionNames'][$row['section_id']] ?? null) : null,
                ], $teachersByLine[$link->id] ?? []),
            ];
        }

        return [$links, $rows];
    }

    /**
     * «كل المناهج»: every curriculum (all years) as on its own page — heading, subjects, teachers, completeness,
     * hour totals — ordered by year (newest first), class, then name; ten to a page.
     */
    public function allCurricula(
        Request $request,
        EnrollmentReadRepositoryInterface $enrollmentReads,
        ListCurriculaHandler $curriculaHandler,
        ListCurriculumSubjectsHandler $linksHandler,
        ListSubjectsHandler $subjectsHandler,
        ListCurriculumTeachersHandler $teachersHandler,
        ListCurriculumLineStatsHandler $statsHandler,
    ): Response {
        $user = $request->user();
        assert($user !== null);
        if (! $user->can('viewCurriculum')) {
            throw new AuthorizationException('This action is unauthorized.');
        }

        $schoolId = $this->schoolContext->requireId();
        $result = $curriculaHandler->handle(new ListCurriculaQuery(
            schoolId: $schoolId,
            academicYearId: null,
            includeInactive: true,
            page: 1,
            perPage: 100,
            paginate: true,
        ));
        assert(isset($result['items']));
        $dtos = $result['items'];
        usort($dtos, static fn (CurriculumDTO $a, CurriculumDTO $b): int => [$b->academicYearId, $a->gradeLevelId, $a->name] <=> [$a->academicYearId, $b->gradeLevelId, $b->name]);

        $perPage = 10;
        $total = count($dtos);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, (int) $request->query('page', 1)), $lastPage);
        $pageDtos = array_slice($dtos, ($page - 1) * $perPage, $perPage);

        // Labels come from each curriculum's own year (classes and sections are per year); «تعديل منهج» reads the same.
        $metaByYear = [];
        $filterOptionsByYear = [];
        $rows = [];
        foreach ($pageDtos as $dto) {
            $year = $dto->academicYearId;
            if (! isset($metaByYear[$year])) {
                $options = $enrollmentReads->listFilterOptions($schoolId, $year);
                $metaByYear[$year] = $this->buildLabelMaps($options);
                $filterOptionsByYear[$year] = [
                    'classes' => $options['classes'] ?? [],
                    'sections' => $options['sections'] ?? [],
                    'branches' => $options['branches'] ?? [],
                    'departments' => $options['departments'] ?? [],
                    'specializations' => $options['specializations'] ?? [],
                ];
            }
            $rows[] = $this->mapCurriculumRow($dto, $metaByYear[$year]);
        }
        $rows = $this->withLineStats($rows, $schoolId, $statsHandler);

        $subjectById = $this->subjectRowsById($subjectsHandler);
        $sheets = [];
        $teacherOptionsByYear = [];
        foreach ($pageDtos as $index => $dto) {
            // Bounded: ten curricula a page, two reads each (lines, teachers).
            $teachers = $teachersHandler->handle(new ListCurriculumTeachersQuery($schoolId, $dto->id, $dto->academicYearId));
            $teacherOptionsByYear[$dto->academicYearId] ??= $teachers['options'];
            [, $lines] = $this->linkedSubjectRows(
                $schoolId,
                $dto->id,
                $subjectById,
                $teachers['byLine'],
                $metaByYear[$dto->academicYearId],
                $linksHandler,
            );
            $sheets[] = ['curriculum' => $rows[$index], 'linkedSubjects' => $lines];
        }

        $this->securityAudit->record(
            SecurityEventType::CurriculumDataAccess,
            'curriculum.web.curricula.all',
            'listed',
            $user,
            'school:'.$schoolId,
            ['curricula_count' => count($sheets), 'page' => $page],
        );

        return Inertia::render('curriculum/curricula-all', [
            'sheets' => $sheets,
            'pagination' => ['page' => $page, 'per_page' => $perPage, 'total' => $total, 'last_page' => $lastPage],
            // «تحرير ← تعديل»: the «تعديل منهج» window of the chosen curriculum.
            'subjectOptions' => array_values($subjectById),
            'filterOptionsByYear' => (object) $filterOptionsByYear,
            'teacherOptionsByYear' => (object) $teacherOptionsByYear,
            'authorization' => ['canManage' => $user->can('manageCurriculum')],
        ]);
    }

    /**
     * @param  array<string, mixed>  $filterOptions
     * @return array{gradeNames: array<int, string>, specNames: array<int, string>, specMeta: array<int, array{department_id: ?int, name: string}>, departmentMeta: array<int, array{branch_id: ?int, name: string}>, branchNames: array<int, string>, classNames: array<int, string>, sectionNames: array<int, string>}
     */
    private function buildLabelMaps(array $filterOptions): array
    {
        $gradeNames = [];
        foreach ($filterOptions['grade_levels'] ?? [] as $grade) {
            $gradeNames[(int) $grade['id']] = (string) $grade['name'];
        }
        // Shown as الصف: prefer the school's class name for that level (الأول / الثاني / الثالث).
        foreach ($filterOptions['classes'] ?? [] as $class) {
            if (isset($class['grade_level_id'], $class['name'])) {
                $gradeNames[(int) $class['grade_level_id']] = (string) $class['name'];
            }
        }
        $specNames = [];
        $specMeta = [];
        foreach ($filterOptions['specializations'] ?? [] as $spec) {
            $id = (int) $spec['id'];
            $specNames[$id] = (string) $spec['name'];
            $specMeta[$id] = [
                'department_id' => $spec['department_id'] !== null ? (int) $spec['department_id'] : null,
                'name' => (string) $spec['name'],
            ];
        }
        $departmentMeta = [];
        foreach ($filterOptions['departments'] ?? [] as $dept) {
            $departmentMeta[(int) $dept['id']] = [
                'branch_id' => $dept['branch_id'] !== null ? (int) $dept['branch_id'] : null,
                'name' => (string) $dept['name'],
            ];
        }
        $branchNames = [];
        foreach ($filterOptions['branches'] ?? [] as $branch) {
            $branchNames[(int) $branch['id']] = (string) $branch['name'];
        }
        $classNames = [];
        foreach ($filterOptions['classes'] ?? [] as $class) {
            $classNames[(int) $class['id']] = (string) $class['name'];
        }
        $sectionNames = [];
        foreach ($filterOptions['sections'] ?? [] as $section) {
            $sectionNames[(int) $section['id']] = (string) $section['name'];
        }

        return compact('gradeNames', 'specNames', 'specMeta', 'departmentMeta', 'branchNames', 'classNames', 'sectionNames');
    }

    /**
     * @param  array<int, array<string, mixed>>  $subjectById
     * @param  array<string, array<string, mixed>>  $subjectsByName
     * @return list<array{name: string, subject_type: int, credit_hours: int|null, max_grade: int|null}>
     */
    private function mapCurriculumNestedSubjects(
        int $schoolId,
        int $curriculumId,
        ?string $branchName,
        ?string $departmentName,
        array $subjectById,
        array $subjectsByName,
        ListCurriculumSubjectsHandler $linksHandler,
    ): array {
        $links = $linksHandler->handle(new ListCurriculumSubjectsQuery(
            schoolId: $schoolId,
            curriculumId: $curriculumId,
            includeInactive: false,
        )) ?? [];

        if ($links !== []) {
            $rows = [];
            foreach ($links as $link) {
                $subject = $subjectById[$link->subjectId] ?? null;
                $rows[] = [
                    'name' => (string) ($subject['name'] ?? ('#'.$link->subjectId)),
                    'subject_type' => (int) ($subject['subject_type'] ?? 1),
                    'credit_hours' => $link->weeklyHours ?? ($subject['credit_hours'] ?? null),
                    'max_grade' => isset($subject['max_grade']) ? (int) $subject['max_grade'] : null,
                ];
            }

            return $rows;
        }

        if ($branchName === null || $branchName === '') {
            return [];
        }

        $catalog = \Database\Seeders\Support\CurriculumSubjectCatalogReference::subjectsFor(
            $branchName,
            $departmentName ?? '',
        );

        $rows = [];
        foreach ($catalog as $item) {
            $matched = $subjectsByName[$item['name']] ?? null;
            $rows[] = [
                'name' => $item['name'],
                'subject_type' => (int) $item['subject_type'],
                'credit_hours' => (int) $item['credit_hours'],
                'max_grade' => isset($matched['max_grade']) ? (int) $matched['max_grade'] : 100,
            ];
        }

        return $rows;
    }

    /**
     * @param  array{gradeNames: array<int, string>, specNames: array<int, string>, specMeta: array<int, array{department_id: ?int, name: string}>, departmentMeta: array<int, array{branch_id: ?int, name: string}>, branchNames: array<int, string>, classNames: array<int, string>, sectionNames: array<int, string>}  $meta
     * @return array<string, mixed>
     */
    private function mapCurriculumRow(CurriculumDTO $dto, array $meta): array
    {
        $specId = $dto->specializationId;
        // الاختصاص = the branch department stored on the curriculum (legacy: via specialization).
        $departmentId = $dto->departmentId
            ?? ($specId !== null ? ($meta['specMeta'][$specId]['department_id'] ?? null) : null);
        // الفرع is stored on the curriculum (2026-11-27); older rows take it from the department.
        $branchId = $dto->branchId
            ?? ($departmentId !== null ? ($meta['departmentMeta'][$departmentId]['branch_id'] ?? null) : null);

        return [
            'id' => $dto->id,
            'name' => $dto->name,
            'grade_level_id' => $dto->gradeLevelId,
            'grade_level_name' => $meta['gradeNames'][$dto->gradeLevelId] ?? null,
            'specialization_id' => $specId,
            'specialization_name' => $specId !== null ? ($meta['specNames'][$specId] ?? null) : null,
            'department_id' => $departmentId,
            'department_name' => $departmentId !== null
                ? ($meta['departmentMeta'][$departmentId]['name'] ?? null)
                : null,
            'branch_id' => $branchId,
            'branch_name' => $branchId !== null ? ($meta['branchNames'][$branchId] ?? null) : null,
            'class_id' => $dto->classId,
            'class_name' => $dto->classId !== null ? ($meta['classNames'][$dto->classId] ?? null) : null,
            'section_id' => $dto->sectionId,
            'section_name' => $dto->sectionId !== null ? ($meta['sectionNames'][$dto->sectionId] ?? null) : null,
            'planned_subject_count' => $dto->plannedSubjectCount,
            'status' => $dto->status,
            'academic_year_id' => $dto->academicYearId,
            'school_id' => $dto->schoolId,
            'subjects' => [],
        ];
    }

    /**
     * Each curriculum row: its active subject lines, their total weekly hours, how many have their main teacher,
     * and «مكتمل» — the overview cards and the list read these.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function withLineStats(array $rows, int $schoolId, ListCurriculumLineStatsHandler $statsHandler): array
    {
        $stats = $statsHandler->handle(new ListCurriculumLineStatsQuery(
            $schoolId,
            array_map(static fn (array $row): int => (int) $row['id'], $rows),
            array_combine(
                array_map(static fn (array $row): int => (int) $row['id'], $rows),
                array_map(static fn (array $row): ?int => $row['planned_subject_count'] ?? null, $rows),
            ),
        ));

        return array_map(static fn (array $row): array => $row + ($stats[(int) $row['id']] ?? []), $rows);
    }

    private function idempotencyKey(Request $request): string
    {
        $header = $request->header('X-Idempotency-Key');
        if (is_string($header) && trim($header) !== '') {
            return trim($header);
        }

        return (string) Str::uuid();
    }
}
