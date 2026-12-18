<?php

namespace App\Http\Controllers\Results;

use App\Application\Enrollment\Contracts\EnrollmentReadRepositoryInterface;
use App\Application\Enrollment\Queries\GetClassStructureHandler;
use App\Application\Enrollment\Queries\GetClassStructureQuery;
use App\Application\Grading\Commands\SaveGradebookMarksCommand;
use App\Application\Grading\Commands\SaveGradebookMarksHandler;
use App\Application\Grading\Commands\TransitionGradebookSheetCommand;
use App\Application\Grading\Commands\TransitionGradebookSheetHandler;
use App\Application\Grading\Contracts\GradingAuthorityPort;
use App\Application\Grading\Contracts\ResultsEntryGatePort;
use App\Application\Grading\Contracts\SectionEntryReadPort;
use App\Application\Grading\Queries\GetSectionEntrySheetHandler;
use App\Application\Grading\Queries\GetSectionEntrySheetQuery;
use App\Application\Results\Contracts\ResultsSheetMarksReadRepositoryInterface;
use App\Application\Results\DTOs\OfficialTermResultListItemDTO;
use App\Application\Results\Queries\GetIssuedTranscriptMetadataHandler;
use App\Application\Results\Queries\GetIssuedTranscriptMetadataQuery;
use App\Application\Results\Queries\GetOfficialAnnualResultHandler;
use App\Application\Results\Queries\GetOfficialAnnualResultQuery;
use App\Application\Results\Queries\GetOfficialTermResultHandler;
use App\Application\Results\Queries\GetOfficialTermResultQuery;
use App\Application\Results\Queries\GetOfficialYearGpaHandler;
use App\Application\Results\Queries\GetOfficialYearGpaQuery;
use App\Application\Results\Queries\GetStudentSignInsHandler;
use App\Application\Results\Queries\ListOfficialTermResultsHandler;
use App\Application\Results\Queries\ListOfficialTermResultsQuery;
use App\Application\Teachers\Queries\GetTeacherRosterHandler;
use App\Application\Teachers\Queries\GetTeacherRosterQuery;
use App\Domain\Enrollment\ValueObjects\EnrollmentStatus;
use App\Domain\Grading\Exceptions\GradingException;
use App\Domain\Grading\ValueObjects\GradingAbility;
use App\Http\Controllers\Controller;
use App\Http\Requests\Results\EnterSheetMarkRequest;
use App\Http\Requests\Results\SubmitSheetRequest;
use App\Http\Support\AcademicYearContextResolver;
use App\Http\Support\GradingShellData;
use App\Infrastructure\Persistence\Eloquent\EnrollmentRecord;
use App\Infrastructure\Persistence\Eloquent\StudentGradeRecord;
use App\Infrastructure\Persistence\Eloquent\TermResultRecord;
use App\Security\Audit\Contracts\SecurityAuditLoggerInterface;
use App\Security\Audit\SecurityEventType;
use App\Security\Context\SchoolContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ResultsPageController extends Controller
{
    public function __construct(
        private readonly SchoolContext $schoolContext,
        private readonly SecurityAuditLoggerInterface $securityAudit,
        private readonly AcademicYearContextResolver $academicYears,
    ) {}

    /**
     * «النتائج» board (owner's request, 2026-11-28): the cyber_security control panel's layout — pictures, bars and
     * order only. It reads no results, grades, students, teachers, subjects or curricula, so it records no
     * results-data access. The term-results list that was here is removed; /results/show, /term and /transcript stay.
     */
    public function index(): Response
    {
        $this->authorize('viewOfficial', TermResultRecord::class);
        $this->schoolContext->requireId();

        return Inertia::render('results/index');
    }

    /**
     * «إدخال الدرجات / إعلان النتائج للطلبة» (owner's request, 2026-11-28): the cyber_security «?tab=window» page laid
     * out in SIS. The «الصفوف والشعب» come from the school's own structure (الفرع · الاختصاص · الصف · الشعبة of the
     * year, the curriculum pages' filter options). Opening entry and publishing save nothing yet (owner's choice: no
     * grades, students or results are read), so there is no results-data access to record.
     */
    public function entryWindow(
        Request $request,
        EnrollmentReadRepositoryInterface $enrollmentReads,
        ResultsSheetMarksReadRepositoryInterface $marksRead,
    ): Response {
        $this->authorize('viewOfficial', TermResultRecord::class);
        $schoolId = $this->schoolContext->requireId();

        $requestedYear = $request->filled('academic_year_id') ? (int) $request->query('academic_year_id') : null;
        $academicYearId = $this->academicYears->resolve($requestedYear);
        $options = $academicYearId !== null ? $enrollmentReads->listFilterOptions($schoolId, $academicYearId) : [];

        return Inertia::render('results/entry-window', [
            'structure' => [
                'branches' => $options['branches'] ?? [],
                'departments' => $options['departments'] ?? [],
                'classes' => $options['classes'] ?? [],
                'sections' => $options['sections'] ?? [],
                // Only the places that hold students (owner's request, 2026-11-30: no made-up combinations).
                'places' => $academicYearId !== null ? $marksRead->occupiedPlaces($schoolId, $academicYearId) : [],
            ],
            'filters' => ['academic_year_id' => $academicYearId],
        ]);
    }

    /**
     * «روابط الدخول للمدرسين والطلاب» (owner's request, 2026-11-29): the cyber_security «?tab=links» page in SIS —
     * the addresses handed to the teachers (mark entry) and the administration («النتائج»), on the current host.
     * It reads no results, grades or students, so there is no results-data access to record.
     */
    public function links(): Response
    {
        $this->authorize('viewOfficial', TermResultRecord::class);
        $this->schoolContext->requireId();

        // The teachers' link opens «النتائج» for entry (DEC-077). The students' «نتائجي» link went with that page
        // (owner's request, 2026-12-13). Sign-in by teacher ID numbers is left for later (owner).
        return Inertia::render('results/links', [
            'links' => [
                'teacher' => route('exams.transcript.sheet'),
                'admin' => route('results.index'),
            ],
        ]);
    }

    /**
     * «دخول الطلاب وعرض النتائج» (owner's request, 2026-12-07): the year's figures — students, sign-in accounts, who
     * signed in, who opened their results, IDs saved on a device or forgotten — each card opening its students.
     */
    public function studentAccess(Request $request, GetStudentSignInsHandler $handler): Response
    {
        [$academicYearId, $data] = $this->studentSignIns($request, $handler, 'results.web.student_access');

        return Inertia::render('results/student-access', [
            'summary' => $data['summary'],
            'filters' => ['academic_year_id' => $academicYearId],
        ]);
    }

    /**
     * The students behind a figure of «دخول الطلاب وعرض النتائج»: name, class and section, sign-ins, the last one,
     * result views, and the ID's state (saved on a device / forgotten / not saved / never / no account).
     */
    public function studentAccessList(Request $request, GetStudentSignInsHandler $handler): Response
    {
        [$academicYearId, $data] = $this->studentSignIns($request, $handler, 'results.web.student_access.list');
        $state = (string) $request->query('state', 'all');
        $keep = match ($state) {
            'signed_in' => static fn (array $s): bool => $s['sign_ins'] > 0,
            'viewed' => static fn (array $s): bool => $s['views'] > 0,
            'not_signed_in' => static fn (array $s): bool => $s['sign_ins'] === 0,
            'saved', 'forgotten', 'not_saved', 'never', 'none' => static fn (array $s): bool => $s['state'] === $state,
            default => static fn (array $s): bool => true,
        };

        return Inertia::render('results/student-access-list', [
            'students' => array_values(array_filter($data['students'], $keep)),
            'summary' => $data['summary'],
            'state' => $state,
            'filters' => ['academic_year_id' => $academicYearId],
        ]);
    }

    /**
     * @return array{0: ?int, 1: array{students: list<array<string, mixed>>, summary: array<string, int>}}
     */
    private function studentSignIns(Request $request, GetStudentSignInsHandler $handler, string $action): array
    {
        $this->authorize('viewOfficial', TermResultRecord::class);
        $schoolId = $this->schoolContext->requireId();
        $user = $request->user();
        assert($user !== null);
        // Student names only to who may view the enrollments (as on the section sheet).
        abort_unless($user->can('viewAny', EnrollmentRecord::class), 403);
        $requestedYear = $request->filled('academic_year_id') ? (int) $request->query('academic_year_id') : null;
        $academicYearId = $this->academicYears->resolve($requestedYear);
        $data = $academicYearId === null
            ? ['students' => [], 'summary' => ['students' => 0, 'accounts' => 0, 'signed_in' => 0, 'viewed' => 0, 'saved' => 0, 'forgotten' => 0]]
            : $handler->handle($schoolId, $academicYearId);
        $this->securityAudit->record(SecurityEventType::ResultsDataAccess, $action, 'allowed', $user, 'student_sign_ins',
            ['academic_year_id' => $academicYearId, 'students' => count($data['students'])]);

        return [$academicYearId, $data];
    }

    /**
     * «صلاحيات المدرسين» (owner's request, 2026-11-29): the cyber_security «?tab=teachers» page laid out in SIS — the
     * teachers' sign-in limits, what they may do with marks, how long a mark stays changeable and how long a device
     * is remembered. Like «إدخال الدرجات» it saves nothing yet and reads no teachers, grades or results.
     */
    public function teacherAccess(): Response
    {
        $this->authorize('viewOfficial', TermResultRecord::class);
        $this->schoolContext->requireId();

        return Inertia::render('results/teacher-access');
    }

    /**
     * «ما يراه الطالب في النتيجة» (owner's request, 2026-11-29): the cyber_security «?tab=students» page («دخول الطلاب
     * وما يرونه في النتيجة») laid out in SIS — the students' sign-in limits, whether they may sign in, and the parts of
     * the result they see. Like the other results pages it saves nothing yet and reads no students, grades or results.
     */
    public function studentView(): Response
    {
        $this->authorize('viewOfficial', TermResultRecord::class);
        $this->schoolContext->requireId();

        return Inertia::render('results/student-view');
    }

    /**
     * «الصلاحيات الفردية لمدرس» (owner's request, 2026-11-29): the cyber_security «?tab=permissions» page in SIS — the
     * school's teachers of the year (the teachers page's roster query, read only) with the subjects and sections each
     * teaches. Only a name, a status and the places are sent, and only to a user who may view the teachers; each
     * teacher's own access is set on the page and is not stored yet (as the other results pages).
     */
    public function teacherPermissions(Request $request, GetTeacherRosterHandler $roster): Response
    {
        $this->authorize('viewOfficial', TermResultRecord::class);
        $schoolId = $this->schoolContext->requireId();
        $user = $request->user();
        assert($user !== null);

        $requestedYear = $request->filled('academic_year_id') ? (int) $request->query('academic_year_id') : null;
        $academicYearId = $this->academicYears->resolve($requestedYear);
        $canViewTeachers = $user->can('viewTeachers');

        $teachers = [];
        if ($canViewTeachers && $academicYearId !== null) {
            $result = $roster->handle(new GetTeacherRosterQuery($schoolId, $academicYearId));
            foreach ($result->teachers as $teacher) {
                $teachers[] = [
                    'id' => $teacher['id'],
                    'name' => $teacher['full_name'],
                    'active' => $teacher['status'] === 1,
                    'sections' => array_map(
                        static fn (array $row): array => [
                            'id' => $row['id'],
                            'subject_id' => $row['subject_id'],
                            'subject' => $row['subject_name'],
                            'branch' => $row['branch_name'],
                            'department' => $row['department_name'] ?? null,
                            'class' => $row['class_name'] ?? null,
                            'section' => $row['section_name'] ?? null,
                        ],
                        $result->assignmentsByTeacher[$teacher['id']] ?? [],
                    ),
                ];
            }
        }

        // DEC-087 «الاطلاع على مواد أخرى»: the subjects the school's teachers teach this year (from the same roster).
        $subjects = [];
        foreach ($teachers as $teacher) {
            foreach ($teacher['sections'] as $row) {
                $subjects[$row['subject_id']] = ['id' => $row['subject_id'], 'name' => $row['subject']];
            }
        }
        usort($subjects, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

        return Inertia::render('results/teacher-permissions', [
            'teachers' => $teachers,
            'subjects' => $subjects,
            'can_view_teachers' => $canViewTeachers,
            'filters' => ['academic_year_id' => $academicYearId],
        ]);
    }

    /**
     * «اعتراضات الطلاب» (owner's request, 2026-11-29): the cyber_security «?tab=appeals» page laid out in SIS — the
     * appeals at a glance, their settings (allowed, who answers, when, who may appeal) and those waiting. SIS has no
     * appeals yet, so the counts are 0; it reads no students, grades or results and saves nothing yet.
     */
    public function appeals(): Response
    {
        $this->authorize('viewOfficial', TermResultRecord::class);
        $this->schoolContext->requireId();

        return Inertia::render('results/appeals');
    }

    /**
     * «إعدادات نتائج الطلبة» (owner's request, 2026-11-29): the cyber_security «?tab=card» page («بطاقة النتيجة») laid
     * out in SIS — pass and exemption percentages, the absence flag, the grade bands and the colours of marks. It
     * reads no students, grades or results and saves nothing yet (as the other results pages).
     */
    public function cardSettings(): Response
    {
        $this->authorize('viewOfficial', TermResultRecord::class);
        $this->schoolContext->requireId();

        return Inertia::render('results/card-settings');
    }

    /**
     * «ما يراه المدرسون من نتائج طلابهم» (owner's request, 2026-11-29): the cyber_security «?tab=teacher-view» page
     * laid out in SIS — when teachers may read their students' results and which parts they see. It reads no
     * teachers, students, grades or results and saves nothing yet (as the other results pages).
     */
    public function teacherView(): Response
    {
        $this->authorize('viewOfficial', TermResultRecord::class);
        $this->schoolContext->requireId();

        return Inertia::render('results/teacher-view');
    }

    /**
     * «نسب إنجاز إدخال الدرجات» (owner's request, 2026-11-29): the cyber_security «?tab=subjects» page in SIS — per
     * class of the year, each subject taught there, its main teacher in each section and «أُدخلت X من Y» per section.
     * Owner's choice: the structure, the teachers and the counts are read (read only; existing queries: the class
     * structure with active enrollments per section, the teachers' roster with its teaching assignments); marks are
     * not read, so X stays 0. Teacher names (and so the subjects) only for a user who may view the teachers.
     */
    public function entryProgress(
        Request $request,
        GetClassStructureHandler $structure,
        GetTeacherRosterHandler $roster,
        SectionEntryReadPort $entryReads,
    ): Response {
        $this->authorize('viewOfficial', TermResultRecord::class);
        $schoolId = $this->schoolContext->requireId();
        $user = $request->user();
        assert($user !== null);

        $requestedYear = $request->filled('academic_year_id') ? (int) $request->query('academic_year_id') : null;
        $academicYearId = $this->academicYears->resolve($requestedYear);
        $canViewTeachers = $user->can('viewTeachers');

        $progress = $academicYearId !== null
            ? $this->schoolProgress($schoolId, $academicYearId, $canViewTeachers, $structure, $roster)
            : ['stages' => [], 'teachers' => []];
        $stages = $progress['stages'];

        // «أُدخلت X من N» (DEC-077): the students with at least one gradebook mark in the subject and section.
        $entered = [];
        foreach ($academicYearId !== null ? $entryReads->figures($schoolId, $academicYearId)['marks'] : [] as $row) {
            $entered[$row['subject_id'].':'.$row['section_id']] = $row['students'];
        }

        return Inertia::render('results/entry-progress', [
            'stages' => $stages,
            'entered' => $entered,
            'can_view_teachers' => $canViewTeachers,
            'filters' => ['academic_year_id' => $academicYearId],
        ]);
    }

    /** The sheet's ways of showing the marks (2026-12-01). */
    private const SHEET_VIEWS = ['exam', 'subject', 'all', 'teacher', 'place'];

    /**
     * «النتائج» (owner's request, 2026-11-29): the cyber_security results page in SIS — a row per student, a column
     * per subject. Since 2026-11-30 the official marks (one term and mark type); since 2026-12-01 five views: one mark
     * type, one subject across the types, every type, per teacher · subject · section, and per place (branch ·
     * specialization · class · section), with the term's mark types for the side card. The subjects come from the
     * class's teaching assignments; teacher names only to who may view the teachers; student names only to who may
     * view the enrollments.
     */
    public function sheet(
        Request $request,
        EnrollmentReadRepositoryInterface $enrollmentReads,
        GetTeacherRosterHandler $roster,
        ResultsSheetMarksReadRepositoryInterface $marksRead,
        GetSectionEntrySheetHandler $entrySheet,
        SectionEntryReadPort $entryReads,
        GradingAuthorityPort $grading,
        ResultsEntryGatePort $entryGate,
        GradingShellData $gradingShell,
    ): Response {
        $schoolId = $this->schoolContext->requireId();
        $user = $request->user();
        assert($user !== null);
        // The teachers' entry sheet (DEC-077): who may view the results, or the gradebook (grades.view / results.view,
        // as on /exams) — a teacher enters here without the results pages' own right.
        if (! $user->can('viewOfficial', TermResultRecord::class) && ! $grading->allows((int) $user->id, $schoolId, GradingAbility::View)) {
            throw new AuthorizationException('This action is unauthorized.');
        }

        $requestedYear = $request->filled('academic_year_id') ? (int) $request->query('academic_year_id') : null;
        $academicYearId = $this->academicYears->resolve($requestedYear);
        $canViewStudents = $user->can('viewAny', EnrollmentRecord::class);

        // «وصول المدرسين» / «إدخال الدرجات» (DEC-077, phase 2): a teacher (own assignments only) is held by them —
        // «بلا دخول» refuses the sheet, a closed window shows it read only (the gradebook refuses the write anyway).
        $enterAny = $grading->allows((int) $user->id, $schoolId, GradingAbility::EnterAny);
        $enterOwn = $grading->allows((int) $user->id, $schoolId, GradingAbility::EnterOwn);
        $entryClosed = false;
        if (! $enterAny && $academicYearId !== null) {
            $policy = $entryGate->policy($schoolId, $academicYearId);
            if ($enterOwn && $policy->blocksAccess() && ! $user->can('viewOfficial', TermResultRecord::class)) {
                $this->securityAudit->record(SecurityEventType::GradeDataAccess, 'results.web.sheet', 'denied', $user, 'teacher-access:blocked');
                throw new AuthorizationException('This action is unauthorized.');
            }
            $entryClosed = $enterOwn && ! $policy->mayEnter(new \DateTimeImmutable('now'));
        }

        $plan = null;
        $subjectPlans = [];
        $sheets = [];
        $places = [];
        $sectionId = null;
        $subjects = [];
        $students = [];
        $terms = [];
        $examTypes = [];
        $termId = null;
        $examTypeId = null;
        $marks = [];
        $canViewGrades = $user->can('viewAny', StudentGradeRecord::class);
        $canViewTeachers = $user->can('viewTeachers');
        // How the marks are shown (owner's request, 2026-12-01): one mark type, one subject across the types, every
        // type, per teacher · subject · section, or per place (branch · specialization · class · section).
        $view = in_array($request->query('view'), self::SHEET_VIEWS, true) ? (string) $request->query('view') : 'exam';
        $subjectId = null;
        $typeCounts = [];
        $summary = [];
        $placeStudents = [];
        $teaching = [];
        $branches = [];
        $departments = [];
        if ($academicYearId !== null) {
            $options = $enrollmentReads->listFilterOptions($schoolId, $academicYearId);
            $branches = array_map(static fn (array $b): array => ['id' => $b['id'], 'name' => $b['name']], $options['branches'] ?? []);
            $departments = array_map(static fn (array $d): array => ['id' => $d['id'], 'branch_id' => $d['branch_id'], 'name' => $d['name']], $options['departments'] ?? []);
            $classes = $options['classes'] ?? [];
            usort($classes, static fn (array $a, array $b): int => [$a['grade_level_id'] ?? 0, $a['id']] <=> [$b['grade_level_id'] ?? 0, $b['id']]);
            $sectionsByClass = [];
            foreach ($options['sections'] ?? [] as $section) {
                $sectionsByClass[$section['class_id']][] = $section;
            }
            foreach ($classes as $class) {
                $own = $sectionsByClass[$class['id']] ?? [];
                usort($own, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));
                foreach ($own as $section) {
                    $places[] = [
                        'section_id' => $section['id'],
                        'class_id' => $class['id'],
                        'class' => $class['name'],
                        'section' => $section['name'],
                    ];
                }
            }

            $requested = $request->filled('section_id') ? (int) $request->query('section_id') : null;
            $place = null;
            foreach ($places as $candidate) {
                if ($candidate['section_id'] === $requested) {
                    $place = $candidate;
                }
            }
            $place ??= $places[0] ?? null;

            if ($place !== null) {
                $sectionId = $place['section_id'];

                $result = $roster->handle(new GetTeacherRosterQuery($schoolId, $academicYearId));
                $teacherNames = [];
                foreach ($result->teachers as $teacher) {
                    $teacherNames[$teacher['id']] = $teacher['full_name'];
                }
                foreach ($result->assignmentsByTeacher as $rows) {
                    foreach ($rows as $row) {
                        if ($row['class_id'] === $place['class_id'] && ($row['section_id'] === null || $row['section_id'] === $sectionId)) {
                            $subjects[$row['subject_id']] = ['id' => $row['subject_id'], 'name' => $row['subject_name']];
                        }
                        // «حسب المدرس»: the main teacher (role 1) of each subject per section — an assignment without a
                        // section covers every section of its class; names only to who may view the teachers.
                        if ($canViewTeachers && $row['role'] === 1 && $row['class_id'] !== null) {
                            foreach ($row['section_id'] !== null ? [$row['section_id']] : array_column($sectionsByClass[$row['class_id']] ?? [], 'id') as $own) {
                                $teaching[] = [
                                    'teacher_id' => $row['teacher_id'],
                                    'teacher_name' => $teacherNames[$row['teacher_id']] ?? '—',
                                    'subject_id' => $row['subject_id'],
                                    'subject_name' => $row['subject_name'],
                                    'class_id' => $row['class_id'],
                                    'section_id' => $own,
                                ];
                            }
                        }
                    }
                }

                if ($canViewStudents) {
                    $page = $enrollmentReads->paginate(
                        schoolId: $schoolId,
                        academicYearId: $academicYearId,
                        page: 1,
                        perPage: 500,
                        status: EnrollmentStatus::ACTIVE,
                        sectionId: $sectionId,
                    );
                    foreach ($page['items'] as $enrollment) {
                        $students[] = ['id' => $enrollment->id, 'name' => (string) $enrollment->studentFullName];
                    }
                    usort($students, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));
                }

                // One source with «نظام الدرجات» (owner's request, 2026-12-06, DEC-077): the teachers enter here, the
                // gradebook on /exams collects, approves and calculates. The section's scheme gives the choices: its
                // entry periods (in place of the old «الفصل») and the period's components (in place of the old «نوع
                // الدرجة»); the marks are the gradebook's (the assessment path), never the hidden exams of DEC-061.
                if ($canViewGrades) {
                    // item_id=0 (or none) is «كل المكوّنات» of the period.
                    $requestedItem = $request->filled('item_id') ? (int) $request->query('item_id') : null;
                    $entry = $entrySheet->handle(new GetSectionEntrySheetQuery(
                        schoolId: $schoolId,
                        academicYearId: $academicYearId,
                        sectionId: $sectionId,
                        subjectIds: array_keys($subjects),
                        periodId: $request->filled('period_id') ? (int) $request->query('period_id') : null,
                        itemId: $requestedItem === 0 ? null : $requestedItem,
                        summary: in_array($view, ['teacher', 'place'], true),
                    ));
                    $plan = $entry['plan'];
                    $subjectPlans = $entry['subject_plans'];
                    $terms = $entry['periods'];
                    $termId = $entry['period_id'];
                    $examTypes = $entry['components'];
                    $typeCounts = $entry['counts'];
                    // A period without several parts is one column: «exam» needs one component.
                    $examTypeId = $entry['item_id'] ?? (count($examTypes) === 1 ? $examTypes[0]['id'] : null);
                    if ($view === 'exam' && $examTypeId === null) {
                        $view = 'all';
                    }
                    $sheets = $entry['sheets'];
                    $summary = array_map(static fn (array $r): array => ['exam_type_id' => $r['item_id']] + $r, $entry['summary']);
                    if (in_array($view, ['teacher', 'place'], true)) {
                        $placeStudents = $marksRead->placeStudents($schoolId, $academicYearId);
                    }
                    foreach ($entry['marks'] as $row) {
                        $marks[] = [
                            'exam_type_id' => $row['item_id'],
                            'subject_id' => $row['subject_id'],
                            'subject_name' => $row['subject_name'],
                            'max_grade' => (float) $row['max_score'],
                            'pass_grade' => (float) $row['pass_score'],
                            'enrollment_id' => $row['enrollment_id'],
                            'grade_id' => $row['grade_id'],
                            'score' => $row['score'],
                            'is_absent' => $row['is_absent'],
                            'is_excused' => $row['is_excused'],
                            'grade_status' => $row['status'],
                            'entered_at' => $row['entered_at'],
                            'entered_by' => $row['entered_by'],
                        ];
                    }
                    if ($termId !== null) {
                        $this->securityAudit->record(
                            SecurityEventType::GradeDataAccess,
                            'results.web.sheet',
                            'allowed',
                            $user,
                            'student_grades',
                            ['academic_year_id' => $academicYearId, 'section_id' => $sectionId, 'period_id' => $termId, 'item_id' => $examTypeId, 'view' => $view],
                        );
                    }
                }

                // One column per subject: keyed by id until here (sorting earlier re-indexed the list, so a marked
                // subject was added a second time — owner's report, 2026-11-30), then in the class's curriculum
                // order (owner's request, 2026-12-01); a subject outside the curriculum goes last, by name.
                $order = $marksRead->subjectOrder($schoolId, $academicYearId, $place['class_id']);
                usort($subjects, static fn (array $a, array $b): int => [$order[$a['id']] ?? PHP_INT_MAX, $a['name']] <=> [$order[$b['id']] ?? PHP_INT_MAX, $b['name']]);

                // «حسب المادة»: the chosen subject of the section (the first one by default).
                $requestedSubject = $request->filled('subject_id') ? (int) $request->query('subject_id') : null;
                $subjectId = in_array($requestedSubject, array_column($subjects, 'id'), true) ? $requestedSubject : ($subjects[0]['id'] ?? null);
            }
        }

        // «تاريخ الدرجة»: one mark's versions, on a partial reload (only: history) with ?history=<grade id>.
        $historyGrade = $request->filled('history') ? (int) $request->query('history') : null;

        return Inertia::render('results/sheet', [
            'places' => $places,
            'section_id' => $sectionId,
            'subjects' => array_values($subjects),
            'students' => $students,
            'can_view_students' => $canViewStudents,
            // The scheme's entry periods and the chosen period's components (DEC-077); the keys keep the sheet's names.
            'plan' => $plan,
            'subject_plans' => array_map(static fn (int $id, ?int $p): array => ['subject_id' => $id, 'plan_id' => $p], array_keys($subjectPlans), array_values($subjectPlans)),
            'sheets' => $sheets,
            'terms' => $terms,
            'exam_types' => $examTypes,
            'term_id' => $termId,
            'exam_type_id' => $examTypeId,
            'view' => $view,
            'subject_id' => $subjectId,
            'type_counts' => array_map(static fn (int $id, int $n): array => ['id' => $id, 'count' => $n], array_keys($typeCounts), array_values($typeCounts)),
            'summary' => $summary,
            'place_students' => $placeStudents,
            'teaching' => $teaching,
            'branches' => $branches,
            'departments' => $departments,
            'can_view_teachers' => $canViewTeachers,
            'marks' => $marks,
            'can_view_grades' => $canViewGrades,
            // The gradebook's abilities (the command checks them again, row by row): any mark, or the teacher's own.
            'can_enter_grades' => $enterAny || ($enterOwn && ! $entryClosed),
            'entry_closed' => $entryClosed,
            'history' => function () use ($historyGrade, $canViewGrades, $entryReads, $schoolId, $academicYearId, $user) {
                if ($historyGrade === null || ! $canViewGrades || $academicYearId === null) {
                    return null;
                }
                $this->securityAudit->record(
                    SecurityEventType::GradeDataAccess,
                    'results.web.sheet.history',
                    'allowed',
                    $user,
                    "grade:{$historyGrade}",
                );

                return $entryReads->history($schoolId, $academicYearId, $historyGrade);
            },
            // Served in «نظام الدرجات» › «نتائج الطلاب» (owner's request, 2026-12-07): its page shell and side panel.
            'gradingShell' => $academicYearId !== null ? $gradingShell->build($request, $schoolId, (int) $user->id, $academicYearId) : null,
            'yearId' => $academicYearId,
            'filters' => ['academic_year_id' => $academicYearId],
        ]);
    }

    /**
     * The year's active classes with their active sections (active enrollments each) and, for a user who may view
     * the teachers, each subject taught in the class with its main teacher per section (role 1; an assignment without
     * a section covers every section), plus every teacher of the year with their subject sections. Two existing
     * queries (the class structure, the teachers' roster), no N+1; marks are not read.
     *
     * @return array{stages: list<array<string, mixed>>, teachers: list<array{id: int, name: string, active: bool, subject_sections: int}>}
     */
    private function schoolProgress(
        int $schoolId,
        int $academicYearId,
        bool $withTeachers,
        GetClassStructureHandler $structure,
        GetTeacherRosterHandler $roster,
    ): array {
        $classes = $structure->handle(new GetClassStructureQuery($schoolId, $academicYearId));

        $names = [];
        $assignments = [];
        $teachers = [];
        if ($withTeachers) {
            $result = $roster->handle(new GetTeacherRosterQuery($schoolId, $academicYearId));
            foreach ($result->teachers as $teacher) {
                $names[$teacher['id']] = $teacher['full_name'];
            }
            foreach ($result->assignmentsByTeacher as $rows) {
                foreach ($rows as $row) {
                    // The main teacher only (role 1); an assistant does not enter the marks.
                    if ($row['role'] === 1 && $row['class_id'] !== null) {
                        $assignments[$row['class_id']][] = $row;
                    }
                }
            }
            foreach ($result->teachers as $teacher) {
                $teachers[$teacher['id']] = [
                    'id' => $teacher['id'],
                    'name' => $teacher['full_name'],
                    'active' => $teacher['status'] === 1,
                    'subject_sections' => 0,
                ];
            }
        }

        $stages = [];
        foreach ($classes->classes as $class) {
            if ($class->status !== 1) {
                continue;
            }
            $sections = [];
            foreach ($classes->sectionsByClass[$class->id] ?? [] as $section) {
                if ($section->status === 1) {
                    $sections[] = [
                        'id' => $section->id,
                        'name' => $section->name,
                        'students' => $classes->enrolledBySection[$section->id] ?? 0,
                    ];
                }
            }
            usort($sections, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

            $subjects = [];
            foreach ($assignments[$class->id] ?? [] as $row) {
                $subject = $subjects[$row['subject_id']] ?? ['id' => $row['subject_id'], 'name' => $row['subject_name'], 'teachers' => []];
                $teacher = $names[$row['teacher_id']] ?? null;
                // An assignment without a section covers every section of the class.
                foreach ($row['section_id'] !== null ? [$row['section_id']] : array_column($sections, 'id') as $sectionId) {
                    if (! isset($subject['teachers'][(string) $sectionId]) && isset($teachers[$row['teacher_id']])) {
                        $teachers[$row['teacher_id']]['subject_sections']++;
                    }
                    $subject['teachers'][(string) $sectionId] ??= $teacher;
                }
                $subjects[$row['subject_id']] = $subject;
            }
            usort($subjects, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

            $stages[] = [
                'id' => $class->id,
                'name' => $class->name,
                'grade_level_id' => $class->gradeLevelId,
                'sections' => $sections,
                'subjects' => array_values($subjects),
            ];
        }
        usort($stages, static fn (array $a, array $b): int => [$a['grade_level_id'], $a['id']] <=> [$b['grade_level_id'], $b['id']]);

        return ['stages' => $stages, 'teachers' => array_values($teachers)];
    }

    /**
     * «النتائج»: the marks of one subject's gradebook sheet (section · entry period), entered by the teachers here and
     * collected, approved and calculated on /exams (owner's request, 2026-12-06, DEC-077). The gradebook's own command:
     * a draft (or returned) sheet only, the teacher's own assignments unless they may enter any, VOID + INSERT on the
     * official source, an idempotency key, one transaction. A changed mark of a draft needs no reason; an approved sheet
     * is corrected on /exams (grades.correct + a reason).
     */
    public function storeMark(EnterSheetMarkRequest $request, SaveGradebookMarksHandler $handler): RedirectResponse
    {
        $user = $request->user();
        assert($user !== null);

        $out = $handler->handle(new SaveGradebookMarksCommand(
            schoolId: $this->schoolContext->requireId(),
            academicYearId: (int) $request->validated('academic_year_id'),
            sectionId: (int) $request->validated('section_id'),
            subjectId: (int) $request->validated('subject_id'),
            itemId: (int) $request->validated('period_id'),
            rows: array_map(static fn (array $r): array => [
                'enrollment_id' => (int) $r['enrollment_id'],
                'item_id' => (int) $r['item_id'],
                'value' => isset($r['value']) ? (string) $r['value'] : null,
            ], (array) $request->validated('rows')),
            lockVersion: null,
            actorUserId: (int) $user->id,
            idempotencyKey: (string) $request->header('X-Idempotency-Key'),
        ))->data;

        $this->securityAudit->record(
            SecurityEventType::GradeDataModified,
            'results.web.sheet.store',
            $out['errors'] === [] ? 'saved' : 'partial',
            $user,
            'gradebook_sheet:'.$out['sheet_id'],
            ['saved' => $out['saved'], 'cleared' => $out['cleared'], 'errors' => count($out['errors'])],
        );

        $params = 'saved='.$out['saved'].'&cleared='.$out['cleared'].'&failed='.count($out['errors']);
        $redirect = redirect()->back()->with('grading_errors', $out['errors']);

        return $out['errors'] === []
            ? $redirect->with('success', 'grading.flash.saved?'.$params)
            : $redirect->with('error', 'grading.flash.partial?'.$params);
    }

    /**
     * Retired (DEC-077): the sheet no longer corrects exam-path marks (DEC-060). A mark of a draft sheet is simply
     * entered again; an approved sheet is corrected on /exams (grades.correct + a reason).
     */
    public function correctMark(): never
    {
        abort(410);
    }

    /**
     * «إرسال للاعتماد» (DEC-077): the subject's sheet of the section in the period goes to the approvers on /exams —
     * the gradebook's submit (every required mark present, the teacher's own assignments).
     */
    public function submitSheet(SubmitSheetRequest $request, SectionEntryReadPort $reads, TransitionGradebookSheetHandler $handler): RedirectResponse
    {
        $schoolId = $this->schoolContext->requireId();
        $user = $request->user();
        assert($user !== null);
        $subjectId = (int) $request->validated('subject_id');

        $sheet = null;
        foreach ($reads->sheets($schoolId, (int) $request->validated('academic_year_id'), (int) $request->validated('section_id'), [(int) $request->validated('period_id')]) as $row) {
            if ($row['subject_id'] === $subjectId) {
                $sheet = $row;
            }
        }
        if ($sheet === null) {
            // Nothing entered yet: there is no sheet to send.
            throw GradingException::incompleteSheet();
        }

        $out = $handler->handle(new TransitionGradebookSheetCommand(
            schoolId: $schoolId,
            sheetId: $sheet['id'],
            action: 'submit',
            note: null,
            lockVersion: $sheet['lock_version'],
            actorUserId: (int) $user->id,
            idempotencyKey: (string) $request->header('X-Idempotency-Key'),
        ))->data;

        $this->securityAudit->record(SecurityEventType::GradeDataModified, 'results.web.sheet.submit', 'submitted', $user, 'gradebook_sheet:'.$sheet['id'], ['status' => $out['status'] ?? null]);

        return redirect()->back()->with('success', 'grading.flash.submit');
    }

    public function show(
        Request $request,
        ListOfficialTermResultsHandler $listHandler,
        GetOfficialAnnualResultHandler $annualHandler,
        GetOfficialYearGpaHandler $gpaHandler,
    ): Response {
        $this->authorize('viewOfficial', TermResultRecord::class);

        $schoolId = $this->schoolContext->requireId();
        $user = $request->user();
        assert($user !== null);

        $requestedYear = $request->filled('academic_year_id')
            ? (int) $request->query('academic_year_id')
            : null;
        $academicYearId = $this->academicYears->resolve($requestedYear);
        $enrollmentId = $request->filled('enrollment_id')
            ? (int) $request->query('enrollment_id')
            : null;

        $terms = [];
        $annual = null;
        $gpa = null;

        if ($academicYearId !== null && $enrollmentId !== null && $enrollmentId > 0) {
            $terms = array_map(
                static fn (OfficialTermResultListItemDTO $dto): array => [
                    'term_result_id' => $dto->termResultId,
                    'term_id' => $dto->termId,
                    'subject_id' => $dto->subjectId,
                    'weighted_total' => $dto->weightedTotal,
                    'pass_fail' => $dto->passFail,
                    'incomplete' => $dto->incomplete,
                ],
                $listHandler->handle(new ListOfficialTermResultsQuery(
                    schoolId: $schoolId,
                    enrollmentId: $enrollmentId,
                    academicYearId: $academicYearId,
                )),
            );

            $annualDto = $annualHandler->handle(new GetOfficialAnnualResultQuery(
                schoolId: $schoolId,
                enrollmentId: $enrollmentId,
                academicYearId: $academicYearId,
            ));
            if ($annualDto !== null) {
                $annual = [
                    'annual_result_id' => $annualDto->annualResultId,
                    'result_version' => $annualDto->resultVersion,
                    'average_weighted_total' => $annualDto->averageWeightedTotal,
                    'incomplete' => $annualDto->incomplete,
                ];
            }

            $gpaDto = $gpaHandler->handle(new GetOfficialYearGpaQuery(
                schoolId: $schoolId,
                enrollmentId: $enrollmentId,
                academicYearId: $academicYearId,
            ));
            if ($gpaDto !== null) {
                $gpa = [
                    'gpa_result_id' => $gpaDto->gpaResultId,
                    'result_version' => $gpaDto->resultVersion,
                    'gpa_value' => $gpaDto->gpaValue,
                    'scale_code' => $gpaDto->scaleCode,
                    'incomplete' => $gpaDto->incomplete,
                ];
            }
        }

        $this->securityAudit->record(
            SecurityEventType::ResultsDataAccess,
            'results.web.show',
            'allowed',
            $user,
            'results_summary',
            [
                'academic_year_id' => $academicYearId,
                'enrollment_id' => $enrollmentId,
            ],
        );

        return Inertia::render('results/show', [
            'terms' => $terms,
            'annual' => $annual,
            'gpa' => $gpa,
            'filters' => [
                'academic_year_id' => $academicYearId,
                'enrollment_id' => $enrollmentId,
            ],
        ]);
    }

    public function term(
        Request $request,
        GetOfficialTermResultHandler $handler,
    ): Response {
        $this->authorize('viewOfficial', TermResultRecord::class);

        $schoolId = $this->schoolContext->requireId();
        $user = $request->user();
        assert($user !== null);

        $requestedYear = $request->filled('academic_year_id')
            ? (int) $request->query('academic_year_id')
            : null;
        $academicYearId = $this->academicYears->resolve($requestedYear);
        $enrollmentId = $request->filled('enrollment_id') ? (int) $request->query('enrollment_id') : null;
        $termId = $request->filled('term_id') ? (int) $request->query('term_id') : null;
        $subjectId = $request->filled('subject_id') ? (int) $request->query('subject_id') : null;

        $term = null;
        if (
            $academicYearId !== null
            && $enrollmentId !== null && $enrollmentId > 0
            && $termId !== null && $termId > 0
            && $subjectId !== null && $subjectId > 0
        ) {
            $dto = $handler->handle(new GetOfficialTermResultQuery(
                schoolId: $schoolId,
                enrollmentId: $enrollmentId,
                academicYearId: $academicYearId,
                termId: $termId,
                subjectId: $subjectId,
            ));
            if ($dto !== null) {
                $term = [
                    'school_id' => $dto->schoolId,
                    'enrollment_id' => $dto->enrollmentId,
                    'academic_year_id' => $dto->academicYearId,
                    'term_id' => $dto->termId,
                    'subject_id' => $dto->subjectId,
                    'term_result_id' => $dto->termResultId,
                    'result_version' => $dto->resultVersion,
                    'weighted_total' => $dto->weightedTotal,
                    'incomplete' => $dto->incomplete,
                    'source_fingerprint' => $dto->sourceFingerprint,
                ];
            }
        }

        $this->securityAudit->record(
            SecurityEventType::ResultsDataAccess,
            'results.web.term.show',
            'allowed',
            $user,
            'term_result',
            [
                'academic_year_id' => $academicYearId,
                'enrollment_id' => $enrollmentId,
                'term_id' => $termId,
                'subject_id' => $subjectId,
            ],
        );

        return Inertia::render('results/term', [
            'term' => $term,
            'filters' => [
                'academic_year_id' => $academicYearId,
                'enrollment_id' => $enrollmentId,
                'term_id' => $termId,
                'subject_id' => $subjectId,
            ],
        ]);
    }

    public function transcript(
        Request $request,
        GetIssuedTranscriptMetadataHandler $handler,
    ): Response {
        $this->authorize('viewOfficial', TermResultRecord::class);

        $schoolId = $this->schoolContext->requireId();
        $user = $request->user();
        assert($user !== null);

        $requestedYear = $request->filled('academic_year_id')
            ? (int) $request->query('academic_year_id')
            : null;
        $academicYearId = $this->academicYears->resolve($requestedYear);
        $enrollmentId = $request->filled('enrollment_id')
            ? (int) $request->query('enrollment_id')
            : null;

        $transcript = null;
        if ($academicYearId !== null && $enrollmentId !== null && $enrollmentId > 0) {
            $dto = $handler->handle(new GetIssuedTranscriptMetadataQuery(
                schoolId: $schoolId,
                enrollmentId: $enrollmentId,
                academicYearId: $academicYearId,
            ));
            if ($dto !== null) {
                $transcript = [
                    'school_id' => $dto->schoolId,
                    'enrollment_id' => $dto->enrollmentId,
                    'student_id' => $dto->studentId,
                    'academic_year_id' => $dto->academicYearId,
                    'transcript_id' => $dto->transcriptId,
                    'transcript_version' => $dto->transcriptVersion,
                    'transcript_number' => $dto->transcriptNumber,
                    'payload_hash' => $dto->payloadHash,
                    'issued_at' => $dto->issuedAt,
                    // storage_key omitted from UI — PDF download HOLD
                ];
            }
        }

        $this->securityAudit->record(
            SecurityEventType::ResultsDataAccess,
            'results.web.transcript.show',
            'allowed',
            $user,
            'transcript',
            [
                'academic_year_id' => $academicYearId,
                'enrollment_id' => $enrollmentId,
            ],
        );

        return Inertia::render('results/transcript', [
            'transcript' => $transcript,
            'filters' => [
                'academic_year_id' => $academicYearId,
                'enrollment_id' => $enrollmentId,
            ],
        ]);
    }
}
