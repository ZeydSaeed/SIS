<?php

namespace App\Http\Controllers\Results;

use App\Application\Enrollment\Contracts\EnrollmentReadRepositoryInterface;
use App\Application\Enrollment\Queries\GetClassStructureHandler;
use App\Application\Enrollment\Queries\GetClassStructureQuery;
use App\Application\Exams\Commands\CorrectStudentGradeCommand;
use App\Application\Exams\Commands\CorrectStudentGradeHandler;
use App\Application\Exams\Commands\EnterStudentGradeCommand;
use App\Application\Exams\Commands\EnterStudentGradeHandler;
use App\Application\Results\Commands\PrepareSheetSeatCommand;
use App\Application\Results\Commands\PrepareSheetSeatHandler;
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
use App\Application\Results\Queries\ListOfficialTermResultsHandler;
use App\Application\Results\Queries\ListOfficialTermResultsQuery;
use App\Application\Teachers\Queries\GetTeacherRosterHandler;
use App\Application\Teachers\Queries\GetTeacherRosterQuery;
use App\Domain\Enrollment\ValueObjects\EnrollmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Exams\CorrectStudentGradeRequest;
use App\Http\Requests\Results\EnterSheetMarkRequest;
use App\Http\Support\AcademicYearContextResolver;
use App\Infrastructure\Persistence\Eloquent\EnrollmentRecord;
use App\Infrastructure\Persistence\Eloquent\StudentGradeRecord;
use App\Infrastructure\Persistence\Eloquent\TermResultRecord;
use App\Security\Audit\Contracts\SecurityAuditLoggerInterface;
use App\Security\Audit\SecurityEventType;
use App\Security\Context\SchoolContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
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
     * the addresses handed to the teachers (mark entry), the students («نتائجي») and the administration («النتائج»),
     * on the current host. It reads no results, grades or students, so there is no results-data access to record.
     */
    public function links(): Response
    {
        $this->authorize('viewOfficial', TermResultRecord::class);
        $this->schoolContext->requireId();

        return Inertia::render('results/links', [
            'links' => [
                'teacher' => route('grades.enter'),
                'student' => route('portal.results'),
                'admin' => route('results.index'),
            ],
        ]);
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

        return Inertia::render('results/teacher-permissions', [
            'teachers' => $teachers,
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

        return Inertia::render('results/entry-progress', [
            'stages' => $stages,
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
    ): Response {
        $this->authorize('viewOfficial', TermResultRecord::class);
        $schoolId = $this->schoolContext->requireId();
        $user = $request->user();
        assert($user !== null);

        $requestedYear = $request->filled('academic_year_id') ? (int) $request->query('academic_year_id') : null;
        $academicYearId = $this->academicYears->resolve($requestedYear);
        $canViewStudents = $user->can('viewAny', EnrollmentRecord::class);

        $places = [];
        $sectionId = null;
        $subjects = [];
        $students = [];
        $terms = [];
        $examTypes = [];
        $termId = null;
        $examTypeId = null;
        $examId = null;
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

                // The official marks (owner's request, 2026-11-30): one exam at a time, for who may view grades.
                // Direct entry (owner's decision, 2026-11-30, DEC-061): a term and a mark type, never an exam — the
                // term's exam of that type (if any) holds the marks.
                if ($canViewGrades) {
                    $terms = $marksRead->terms($academicYearId);
                    $examTypes = $marksRead->examTypes($schoolId);
                    $termIds = array_column($terms, 'id');
                    $typeIds = array_column($examTypes, 'id');
                    $requestedTerm = $request->filled('term_id') ? (int) $request->query('term_id') : null;
                    $termId = in_array($requestedTerm, $termIds, true) ? $requestedTerm : ($termIds[0] ?? null);
                    $typeCounts = $termId !== null ? $marksRead->typeCounts($schoolId, $academicYearId, $termId) : [];
                    // exam_type_id=0 is «كل الامتحانات»; without one, the first mark type that holds marks.
                    $requestedType = $request->filled('exam_type_id') ? (int) $request->query('exam_type_id') : null;
                    if ($requestedType === 0) {
                        $examTypeId = null;
                    } elseif (in_array($requestedType, $typeIds, true)) {
                        $examTypeId = $requestedType;
                    } else {
                        $examTypeId = null;
                        foreach ($typeIds as $id) {
                            if (($typeCounts[$id] ?? 0) > 0) {
                                $examTypeId = $id;
                                break;
                            }
                        }
                        $examTypeId ??= $typeIds[0] ?? null;
                    }
                    if ($view === 'exam' && $examTypeId === null) {
                        $view = 'all';
                    }
                    $examIds = [];
                    foreach ($termId !== null ? ($examTypeId !== null ? [$examTypeId] : $typeIds) : [] as $id) {
                        $found = $marksRead->examFor($schoolId, $academicYearId, $termId, $id);
                        if ($found !== null) {
                            $examIds[$id] = $found;
                        }
                    }
                    $examId = $examTypeId !== null ? ($examIds[$examTypeId] ?? null) : null;
                    if (in_array($view, ['teacher', 'place'], true)) {
                        $summary = $marksRead->summary($schoolId, $academicYearId, array_values($examIds));
                        $placeStudents = $marksRead->placeStudents($schoolId, $academicYearId);
                    } elseif ($examIds !== []) {
                        foreach ($marksRead->marks($schoolId, $academicYearId, array_values($examIds), $sectionId) as $row) {
                            $subjects[$row['subject_id']] ??= ['id' => $row['subject_id'], 'name' => $row['subject_name']];
                            $marks[] = $row;
                        }
                    }
                    if ($examIds !== []) {
                        $this->securityAudit->record(
                            SecurityEventType::GradeDataAccess,
                            'results.web.sheet',
                            'allowed',
                            $user,
                            'student_grades',
                            ['academic_year_id' => $academicYearId, 'section_id' => $sectionId, 'exam_ids' => array_values($examIds), 'view' => $view],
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

        // «تاريخ الدرجة»: one seat's mark history, on a partial reload (only: history) with ?history=<seat>.
        $historySeat = $request->filled('history') ? (int) $request->query('history') : null;

        return Inertia::render('results/sheet', [
            'places' => $places,
            'section_id' => $sectionId,
            'subjects' => array_values($subjects),
            'students' => $students,
            'can_view_students' => $canViewStudents,
            'terms' => $terms,
            'exam_types' => $examTypes,
            'term_id' => $termId,
            'exam_type_id' => $examTypeId,
            'exam_id' => $examId,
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
            'can_enter_grades' => $user->can('create', StudentGradeRecord::class),
            'history' => function () use ($historySeat, $canViewGrades, $marksRead, $schoolId, $academicYearId, $user) {
                if ($historySeat === null || ! $canViewGrades || $academicYearId === null) {
                    return null;
                }
                $this->securityAudit->record(
                    SecurityEventType::GradeDataAccess,
                    'results.web.sheet.history',
                    'allowed',
                    $user,
                    "exam_enrollment:{$historySeat}",
                );

                return $marksRead->history($schoolId, $academicYearId, $historySeat);
            },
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
     * «التقارير الأكاديمية» (owner's request, 2026-11-30): the cyber_security academic reports in SIS — eight tabs
     * (summary, results, subjects, teachers, students' sign-ins, appeals, marks' history, recommendations). As on
     * «نسب إنجاز إدخال الدرجات» (the owner's choice for these pages): the structure, the teachers and the counts are
     * read, marks are not, so every result figure is empty; no student is named. Teachers only for who may view them.
     */
    public function reports(
        Request $request,
        GetClassStructureHandler $structure,
        GetTeacherRosterHandler $roster,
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

        return Inertia::render('results/reports', [
            'stages' => $progress['stages'],
            'teachers' => $progress['teachers'],
            'can_view_teachers' => $canViewTeachers,
            'generated_at' => now()->toIso8601String(),
            'filters' => ['academic_year_id' => $academicYearId],
        ]);
    }

    /**
     * «النتائج»: enter a mark from the section sheet — the official command, request (permission + seat scope) and
     * audit of «الدرجات» (GradesPageController::store), then back to the sheet.
     */
    public function storeMark(
        EnterSheetMarkRequest $request,
        PrepareSheetSeatHandler $prepare,
        EnterStudentGradeHandler $handler,
    ): RedirectResponse {
        $schoolId = $this->schoolContext->requireId();
        $user = $request->user();
        assert($user !== null);
        $score = $request->validated('score');
        $key = (string) ($request->header('X-Idempotency-Key') ?? Str::uuid());

        // The seat the mark needs (term exam · subject session · student seat), each made only when missing through
        // the exam administration commands — their own permissions and guards (DEC-061).
        $seat = $prepare->handle(new PrepareSheetSeatCommand(
            schoolId: $schoolId,
            academicYearId: (int) $request->validated('academic_year_id'),
            termId: (int) $request->validated('term_id'),
            examTypeId: (int) $request->validated('exam_type_id'),
            subjectId: (int) $request->validated('subject_id'),
            enrollmentId: (int) $request->validated('enrollment_id'),
            actorUserId: (int) $user->id,
            idempotencyKey: $key,
        ));
        $seatId = (int) $seat->examEnrollmentId;

        // The same seat scope as «الدرجات» (EnterStudentGradeRequest).
        if (! $user->can('enterSeat', [StudentGradeRecord::class, $seatId])) {
            $this->securityAudit->record(SecurityEventType::IdorBlocked, 'results.web.sheet.scope', 'denied', $user, "exam_enrollment:{$seatId}");
            throw new AuthorizationException('This action is unauthorized.');
        }

        $result = $handler->handle(new EnterStudentGradeCommand(
            schoolId: $schoolId,
            examEnrollmentId: $seatId,
            score: $score !== null ? (string) $score : null,
            isAbsent: (bool) $request->validated('is_absent'),
            enteredBy: $user->id,
            idempotencyKey: $key.':grade',
        ));

        $this->securityAudit->record(
            SecurityEventType::GradeDataModified,
            'results.web.sheet.store',
            'created',
            $user,
            "grade:{$result->gradeId}",
            ['exam_enrollment_id' => $seatId, 'exam_id' => $seat->examId],
        );

        return redirect()->back()->with('success', 'flash.grades.entered');
    }

    /**
     * «النتائج»: change a mark from the section sheet — the official correction (void + new mark, a written reason),
     * request and audit of «الدرجات» (GradesPageController::correct), then back to the sheet.
     */
    public function correctMark(CorrectStudentGradeRequest $request, int $grade, CorrectStudentGradeHandler $handler): RedirectResponse
    {
        $schoolId = $this->schoolContext->requireId();
        $score = $request->validated('score');

        $result = $handler->handle(new CorrectStudentGradeCommand(
            schoolId: $schoolId,
            gradeId: $grade,
            academicYearId: (int) $request->validated('academic_year_id'),
            score: $score !== null ? (string) $score : null,
            isAbsent: (bool) $request->validated('is_absent'),
            reason: (string) $request->validated('reason'),
            correctedBy: $request->user()?->id,
            idempotencyKey: $request->header('X-Idempotency-Key'),
        ));

        $this->securityAudit->record(
            SecurityEventType::GradeDataModified,
            'results.web.sheet.correct',
            'corrected',
            $request->user(),
            "grade:{$result->newGradeId}",
            ['previous_grade_id' => $result->previousGradeId],
        );

        return redirect()->back()->with('success', 'flash.grades.corrected');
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
