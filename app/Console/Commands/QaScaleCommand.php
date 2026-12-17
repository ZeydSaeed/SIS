<?php

namespace App\Console\Commands;

use App\Application\Admission\Commands\OpenApplicationPeriodCommand;
use App\Application\Admission\Commands\OpenApplicationPeriodHandler;
use App\Application\Admission\Commands\RegisterStudentViaAdmissionCommand;
use App\Application\Admission\Commands\RegisterStudentViaAdmissionHandler;
use App\Application\Admission\Commands\UpdateApplicationPeriodCommand;
use App\Application\Admission\Commands\UpdateApplicationPeriodHandler;
use App\Application\Enrollment\Commands\BulkEnrollStudentsCommand;
use App\Application\Enrollment\Commands\BulkEnrollStudentsHandler;
use App\Application\Enrollment\Commands\CreateSectionCommand;
use App\Application\Enrollment\Commands\CreateSectionHandler;
use App\Application\Enrollment\Commands\UpdateClassCommand;
use App\Application\Enrollment\Commands\UpdateClassHandler;
use App\Application\Enrollment\Commands\UpdateSectionCommand;
use App\Application\Enrollment\Commands\UpdateSectionHandler;
use App\Application\Teachers\Commands\AssignTeacherSubjectCommand;
use App\Application\Teachers\Commands\AssignTeacherSubjectHandler;
use App\Application\Teachers\Commands\RegisterTeacherCommand;
use App\Application\Teachers\Commands\RegisterTeacherHandler;
use App\Database\ProtectedDatabaseGuard;
use App\Database\SchemaHelper;
use App\Domain\Enrollment\Services\EnrollmentStructureGuard;
use App\Infrastructure\Jobs\ProcessOutboxJob;
use App\Infrastructure\Persistence\Outbox\EloquentOutboxRepository;
use App\Security\Context\SchoolContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * QA load stages (docs/quality — Stage B 400/100/20, Stage C 600/150/30): tops a database built by `sis:e2e-seed` up to
 * the given numbers of students, teachers and rooms. Never on the live database:
 *
 * 1. guard: not production · PostgreSQL · name starts with «sis_e2e» · allowed by {@see ProtectedDatabaseGuard};
 * 2. students through the real handlers (direct registration from admission, then bulk enrollment into placements that
 *    already hold students — so their curricula exist); a full section passes the student on to the next placement;
 * 3. teachers through the real handlers (registration + one to three subjects of the school's curricula);
 * 4. rooms as `RoomsAndWorkshopsSeeder` makes them (classrooms of 40 spread over the branches).
 *
 * Only adds: existing rows are counted and the difference is made, so a second run with the same targets does nothing.
 * Deterministic: the same targets give the same data (names, national ids and placements follow the sequence number).
 *
 * DB_DATABASE=sis_e2e_qa_b SIS_DESTRUCTIVE_ALLOWED_DATABASES=sis_e2e_qa_b php artisan sis:qa-scale --students=400 --teachers=100 --rooms=20
 */
final class QaScaleCommand extends Command
{
    protected $signature = 'sis:qa-scale
                            {--students=400 : Target number of students}
                            {--teachers=100 : Target number of teachers}
                            {--rooms=20 : Target number of rooms}
                            {--school=1 : School id}
                            {--section-capacity= : Raise every section below this capacity to it first (through the section handler) — the seeded school holds 322 seats}
                            {--sections-per-class= : Add sections (D, E, …) through the section handler until every class has this many — realistic seats instead of oversized sections}';

    protected $description = 'Top an isolated sis_e2e* database up to the QA load-stage sizes (students, teachers, rooms) through the real handlers';

    private const BOYS = ['أحمد', 'علي', 'حسن', 'حسين', 'محمد', 'يوسف', 'كرار', 'مصطفى', 'عباس', 'مرتضى', 'سجاد', 'حيدر', 'منتظر', 'باقر', 'أمير', 'ياسر'];

    private const GIRLS = ['فاطمة', 'زينب', 'مريم', 'سارة', 'رقية', 'آية', 'رغد', 'دعاء', 'تبارك', 'بنين', 'هبة', 'أمل', 'شهد', 'زهراء', 'نبأ', 'حوراء'];

    private const MEN = ['جواد', 'كاظم', 'جاسم', 'طالب', 'ناصر', 'ماجد', 'فؤاد', 'رياض', 'سعد', 'خليل', 'جبار', 'فاضل', 'عماد', 'قاسم', 'رزاق', 'عدنان', 'صباح', 'هادي', 'ثامر'];

    private const TRIBES = ['التميمي', 'الجبوري', 'العامري', 'الحسيني', 'الساعدي', 'الشمري', 'الدليمي', 'الزبيدي', 'الكعبي', 'الموسوي', 'الخفاجي', 'الربيعي', 'الطائي', 'العبيدي', 'الفتلاوي', 'المالكي', 'الكناني', 'الأسدي'];

    private const PLACES = ['بغداد', 'البصرة', 'النجف', 'كربلاء', 'بابل', 'واسط', 'ذي قار', 'ميسان', 'الديوانية', 'المثنى', 'ديالى', 'صلاح الدين'];

    public function handle(ProtectedDatabaseGuard $guard, SchoolContext $schoolContext): int
    {
        $database = (string) DB::connection()->getDatabaseName();
        if (app()->environment('production') || ! SchemaHelper::isPostgreSql() || ! str_starts_with($database, 'sis_e2e')) {
            $this->error("Refused: «{$database}» is not an isolated sis_e2e* PostgreSQL database.");

            return self::FAILURE;
        }
        $guard->assertSafeForDestructiveOperations();

        $school = (int) $this->option('school');
        $year = (int) DB::table(SchemaHelper::qualified('academic', 'academic_years'))->where('is_current', true)->value('id');
        $schoolContext->set($school);
        DB::statement("SELECT set_config('app.current_school_id', ?, false)", [(string) $school]);

        $before = $this->counts();
        if ($this->option('sections-per-class') !== null) {
            $this->addSections($school, $year, (int) $this->option('sections-per-class'), (int) ($this->option('section-capacity') ?? 40));
        }
        if ($this->option('section-capacity') !== null) {
            $this->sectionCapacity($school, $year, (int) $this->option('section-capacity'));
        }
        $this->students($school, $year, max(0, (int) $this->option('students') - $before['students']));
        $this->teachers($school, $year, max(0, (int) $this->option('teachers') - $before['teachers']));
        $this->rooms($school, max(0, (int) $this->option('rooms') - $before['rooms']));
        $after = $this->counts();

        $this->table(['', 'before', 'after', 'target'], [
            ['students', $before['students'], $after['students'], $this->option('students')],
            ['active enrollments', $before['enrollments'], $after['enrollments'], '—'],
            ['enrollment subjects', $before['enrollment_subjects'], $after['enrollment_subjects'], '—'],
            ['teachers', $before['teachers'], $after['teachers'], $this->option('teachers')],
            ['rooms', $before['rooms'], $after['rooms'], $this->option('rooms')],
        ]);

        $short = $after['students'] < (int) $this->option('students') || $after['teachers'] < (int) $this->option('teachers') || $after['rooms'] < (int) $this->option('rooms');

        return $short ? self::FAILURE : self::SUCCESS;
    }

    /** @return array<string, int> */
    private function counts(): array
    {
        $n = static fn (string $schema, string $table, ?callable $where = null): int => (int) DB::table(SchemaHelper::qualified($schema, $table))->when($where !== null, $where)->count();

        return [
            'students' => $n('students', 'students'),
            'enrollments' => $n('enrollment', 'enrollments', static fn ($q) => $q->where('status', 1)),
            'enrollment_subjects' => $n('enrollment', 'enrollment_subjects'),
            'teachers' => $n('teachers', 'teachers'),
            'rooms' => $n('organization', 'rooms'),
        ];
    }

    private function students(int $school, int $year, int $missing): void
    {
        if ($missing === 0) {
            return;
        }
        $periodId = $this->periodWithRoom($school, $year, $missing);
        // Placements that already hold active students: their curricula and subjects exist.
        $placements = DB::table(SchemaHelper::qualified('enrollment', 'enrollments').' as e')
            ->join(SchemaHelper::qualified('enrollment', 'classes').' as c', 'c.id', '=', 'e.class_id')
            ->join(SchemaHelper::qualified('organization', 'branches').' as b', 'b.id', '=', 'e.branch_id')
            ->join(SchemaHelper::qualified('organization', 'departments').' as d', 'd.id', '=', 'e.department_id')
            ->where('e.school_id', $school)->where('e.academic_year_id', $year)->where('e.status', 1)
            ->groupBy('e.class_id', 'e.section_id', 'e.branch_id', 'e.department_id', 'c.name', 'c.grade_level_id', 'b.name', 'd.name')
            ->orderBy('e.class_id')->orderBy('e.section_id')->orderBy('e.department_id')
            ->get(['e.class_id', 'e.section_id', 'e.branch_id', 'e.department_id', 'c.name as class_name', 'c.grade_level_id', 'b.name as branch_name', 'd.name as department_name'])
            ->values()->all();
        if ($placements === []) {
            $this->error('No placement holds students: run sis:e2e-seed first.');

            return;
        }

        $start = (int) DB::table(SchemaHelper::qualified('students', 'students'))->count() + 1;
        $groups = [];
        for ($seq = $start; $seq < $start + $missing; $seq++) {
            $p = $placements[$seq % count($placements)];
            $person = $this->person($seq);
            $result = app(RegisterStudentViaAdmissionHandler::class)->handle(new RegisterStudentViaAdmissionCommand(
                schoolId: $school, applicationPeriodId: $periodId,
                firstName: $person['first'], fatherName: $person['father'], grandfatherName: $person['grandfather'],
                greatGrandfatherName: $person['great'], lastName: $person['last'], motherName: $person['mother'],
                maternalFatherName: $person['mfather'], maternalGrandfatherName: $person['mgrand'],
                birthDate: sprintf('%04d-%02d-%02d', 2010 - (int) $p->grade_level_id % 3, $seq % 12 + 1, $seq % 28 + 1),
                birthPlace: self::PLACES[$seq % count(self::PLACES)], gender: $seq % 2 === 0 ? 2 : 1,
                targetSchoolId: $school, intendedGradeName: (string) $p->class_name, requestKind: 2,
                nationalId: sprintf('2010%08d', 52000000 + $seq * 41), gradeLevelId: (int) $p->grade_level_id,
                branchId: (int) $p->branch_id, branchName: (string) $p->branch_name, departmentName: (string) $p->department_name,
                governorate: self::PLACES[($seq + 1) % count(self::PLACES)], administrativeUnit: $seq % 3 + 1,
                guardianMobile: sprintf('078%08d', 30000000 + $seq * 3271),
                notes: 'QA load stage', idempotencyKey: 'qa-scale-student-'.$seq,
            ));
            if ($result->studentId === null) {
                $this->warn("student {$seq}: not registered");

                continue;
            }
            $groups[$seq % count($placements)][] = (int) $result->studentId;
        }

        // Every active section of a class can take its students — also sections that hold nobody yet (e.g. made by
        // --sections-per-class): the curriculum follows the class and department, not the section.
        $sectionsByClass = DB::table(SchemaHelper::qualified('enrollment', 'sections'))
            ->whereIn('class_id', array_values(array_unique(array_map(static fn (object $p): int => (int) $p->class_id, $placements))))
            ->where('status', 1)->orderBy('id')->get(['id', 'class_id'])->groupBy('class_id');

        $enrolled = 0;
        $codes = [];
        $unplaced = 0;
        foreach ($groups as $index => $studentIds) {
            // A full section hands its students on to another section of the SAME class and department (the student
            // registered for that class / grade); never to another class.
            $home = $placements[$index];
            $candidates = array_values(array_filter($placements, static fn (object $p): bool => (int) $p->class_id === (int) $home->class_id && (int) $p->department_id === (int) $home->department_id));
            $known = array_map(static fn (object $p): int => (int) $p->section_id, $candidates);
            foreach ($sectionsByClass->get($home->class_id, collect()) as $section) {
                if (! in_array((int) $section->id, $known, true)) {
                    $candidates[] = (object) ['class_id' => $home->class_id, 'section_id' => (int) $section->id, 'branch_id' => $home->branch_id, 'department_id' => $home->department_id];
                }
            }
            usort($candidates, static fn (object $a, object $b): int => [(int) $a->section_id !== (int) $home->section_id, $a->section_id] <=> [(int) $b->section_id !== (int) $home->section_id, $b->section_id]);
            foreach ($candidates as $try => $p) {
                if ($studentIds === []) {
                    break;
                }
                $result = app(BulkEnrollStudentsHandler::class)->handle(new BulkEnrollStudentsCommand(
                    schoolId: $school, academicYearId: $year, studentIds: $studentIds,
                    classId: (int) $p->class_id, sectionId: (int) $p->section_id, effectiveFrom: '2026-09-01',
                    branchId: (int) $p->branch_id, departmentId: (int) $p->department_id,
                    idempotencyKey: 'qa-scale-enroll-'.$index.'-'.$try.'-'.md5(implode(',', $studentIds)),
                ));
                $enrolled += count($result->enrolledStudentIds);
                foreach ($result->skipped as $skip) {
                    $codes[$skip['error_code']] = ($codes[$skip['error_code']] ?? 0) + 1;
                }
                $studentIds = array_values(array_map(static fn (array $s): int => (int) $s['student_id'], $result->skipped));
            }
            $unplaced += count($studentIds);
        }
        $this->info("students: {$missing} registered, {$enrolled} enrolled, {$unplaced} left unplaced");
        if ($codes !== []) {
            $this->line('  refusals by code (every attempt): '.json_encode($codes));
        }

        // As in production, the enrollment events in the outbox give every new enrollment its curriculum subjects.
        $outbox = app(EloquentOutboxRepository::class);
        for ($run = 0; $run < 2000 && $outbox->fetchUnprocessed(1) !== []; $run++) {
            (new ProcessOutboxJob)->handle($outbox);
        }
    }

    /**
     * An open admission period with room for $missing more applications (max_applications is a real rule): a new
     * «QA» period through OpenApplicationPeriodHandler, or — when the school allows only one open period — the open
     * one's maximum raised through UpdateApplicationPeriodHandler. Both are ordinary admin actions with their checks.
     */
    private function periodWithRoom(int $school, int $year, int $missing): int
    {
        $periods = SchemaHelper::qualified('admission', 'application_periods');
        $open = DB::table($periods)->where('school_id', $school)->where('academic_year_id', $year)->where('status', 1)->orderByDesc('id')->first();
        $used = static fn (int $id): int => (int) DB::table(SchemaHelper::qualified('admission', 'applications'))->where('application_period_id', $id)->count();
        if ($open !== null && ($open->max_applications === null || $used((int) $open->id) + $missing <= (int) $open->max_applications)) {
            return (int) $open->id;
        }
        // A period's dates must fall within its academic year (ApplicationPeriodAcademicYearGuard).
        $window = DB::table(SchemaHelper::qualified('academic', 'academic_years'))->where('id', $year)->first(['start_date', 'end_date']);
        $from = substr((string) $window->start_date, 0, 10);
        $to = substr((string) $window->end_date, 0, 10);
        try {
            $result = app(OpenApplicationPeriodHandler::class)->handle(new OpenApplicationPeriodCommand(
                schoolId: $school, academicYearId: $year, name: 'فترة قبول — مرحلة حمل QA '.$missing,
                startDate: $from, endDate: $to, maxApplications: $missing + 20, idempotencyKey: 'qa-scale-period-'.$missing,
            ));
            if ($result->success && (int) $result->periodId > 0) {
                $this->line("admission: opened period {$result->periodId} for {$missing} applications");

                return (int) $result->periodId;
            }
            $this->line('admission: a new period was refused ('.json_encode($result->errors, JSON_UNESCAPED_UNICODE).'); raising the open one');
        } catch (\Throwable $e) {
            $this->line('admission: a new period was refused ('.$e->getMessage().'); raising the open one');
        }
        if ($open === null) {
            throw new \RuntimeException('No open admission period to use.');
        }
        $id = (int) $open->id;
        $max = $used($id) + $missing + 20;
        app(UpdateApplicationPeriodHandler::class)->handle(new UpdateApplicationPeriodCommand(
            schoolId: $school, academicYearId: $year, periodId: $id, name: (string) $open->name,
            startDate: $from, endDate: $to,
            maxApplications: $max, idempotencyKey: 'qa-scale-period-max-'.$missing,
        ));
        $this->line("admission: period {$id} maximum raised to {$max}");

        return $id;
    }

    /**
     * Opt-in: the sections a load stage needs, as a school would open them — new sections (D, E, …) of every class through
     * the section handler, each with `$capacity` seats. Existing sections are kept; a second run adds nothing.
     */
    private function addSections(int $school, int $year, int $perClass, int $capacity): void
    {
        $classes = DB::table(SchemaHelper::qualified('enrollment', 'classes'))
            ->where('school_id', $school)->where('academic_year_id', $year)->orderBy('id')->get(['id', 'name']);
        $added = 0;
        foreach ($classes as $c) {
            $names = DB::table(SchemaHelper::qualified('enrollment', 'sections'))->where('class_id', $c->id)->pluck('name')->all();
            for ($i = 0; count($names) < $perClass && $i < 26; $i++) {
                $name = chr(ord('A') + $i);
                if (in_array($name, $names, true)) {
                    continue;
                }
                $result = app(CreateSectionHandler::class)->handle(new CreateSectionCommand(
                    schoolId: $school, classId: (int) $c->id, name: $name, capacity: $capacity, homeroomTeacherId: null,
                    idempotencyKey: 'qa-scale-section-'.$c->id.'-'.$name,
                ));
                if (! $result->success) {
                    $this->warn("class {$c->name} section {$name}: refused ".json_encode($result->errors));

                    break;
                }
                $names[] = $name;
                $added++;
            }
        }
        $this->line("sections: {$added} added (up to {$perClass} per class, {$capacity} seats each)");
    }

    /** Opt-in: the seeded structure (3 classes × 3 sections × 40) cannot seat a load stage; capacity is an admin setting. */
    private function sectionCapacity(int $school, int $year, int $capacity): void
    {
        $sections = DB::table(SchemaHelper::qualified('enrollment', 'sections').' as s')
            ->join(SchemaHelper::qualified('enrollment', 'classes').' as c', 'c.id', '=', 's.class_id')
            ->where('c.school_id', $school)->where('c.academic_year_id', $year)
            ->where(static fn ($q) => $q->whereNull('s.capacity')->orWhere('s.capacity', '<', $capacity))
            ->get(['s.id', 's.name', 's.homeroom_teacher_id', 's.status']);
        foreach ($sections as $s) {
            $result = app(UpdateSectionHandler::class)->handle(new UpdateSectionCommand(
                schoolId: $school, sectionId: (int) $s->id, name: (string) $s->name, capacity: $capacity,
                homeroomTeacherId: $s->homeroom_teacher_id === null ? null : (int) $s->homeroom_teacher_id,
                idempotencyKey: 'qa-scale-capacity-'.$s->id.'-'.$capacity, status: (int) $s->status,
            ));
            if (! $result->success) {
                $this->warn("section {$s->id}: capacity refused ".json_encode($result->errors));
            }
        }
        $this->line('sections: '.count($sections)." raised to capacity {$capacity}");

        // A class has its own capacity too (placementIsFull checks both): its sections × the new section capacity.
        $classes = DB::table(SchemaHelper::qualified('enrollment', 'classes').' as c')
            ->where('c.school_id', $school)->where('c.academic_year_id', $year)
            ->get(['c.id', 'c.grade_level_id', 'c.name', 'c.capacity', 'c.status']);
        foreach ($classes as $c) {
            $wanted = $capacity * (int) DB::table(SchemaHelper::qualified('enrollment', 'sections'))->where('class_id', $c->id)->count();
            // A class holds at most EnrollmentStructureGuard::MAX_CAPACITY seats (a domain rule): never ask the handler
            // for more — it refuses the whole change («class_capacity_invalid») and the class stays at its old size.
            $seats = min($wanted, EnrollmentStructureGuard::MAX_CAPACITY);
            if ($seats < $wanted) {
                $this->warn("class {$c->name}: {$wanted} seats wanted, capped at the domain maximum ".EnrollmentStructureGuard::MAX_CAPACITY);
            }
            if ($c->capacity !== null && (int) $c->capacity >= $seats) {
                continue;
            }
            $result = app(UpdateClassHandler::class)->handle(new UpdateClassCommand(
                schoolId: $school, classId: (int) $c->id, gradeLevelId: (int) $c->grade_level_id, name: (string) $c->name,
                capacity: $seats, idempotencyKey: 'qa-scale-class-capacity-'.$c->id.'-'.$seats, status: (int) $c->status,
            ));
            $this->line("class {$c->name}: capacity ".($result->success ? "raised to {$seats}" : 'refused '.json_encode($result->errors)));
        }
    }

    private function teachers(int $school, int $year, int $missing): void
    {
        if ($missing === 0) {
            return;
        }
        $subjects = DB::table(SchemaHelper::qualified('curriculum', 'curriculum_subjects').' as cs')
            ->join(SchemaHelper::qualified('curriculum', 'curricula').' as c', 'c.id', '=', 'cs.curriculum_id')
            ->where('c.school_id', $school)->where('c.academic_year_id', $year)->where('cs.status', 1)
            ->distinct()->orderBy('cs.subject_id')->pluck('cs.subject_id')->map(static fn ($v): int => (int) $v)->all();
        $start = (int) DB::table(SchemaHelper::qualified('teachers', 'teachers'))->count() + 1;
        for ($n = $start; $n < $start + $missing; $n++) {
            $person = $this->person($n * 7 + 3);
            $result = app(RegisterTeacherHandler::class)->handle(new RegisterTeacherCommand(
                schoolId: $school, academicYearId: $year, employeeCode: sprintf('T-Q%04d', $n),
                firstName: $person['first'], lastName: $person['last'], nationalId: sprintf('1985%08d', 61000000 + $n * 43),
                specializationField: 'هندسة', hireDate: sprintf('%d-09-01', 1998 + $n % 25), userId: null,
                idempotencyKey: 'qa-scale-teacher-'.$n, fatherName: $person['father'], grandfatherName: $person['grandfather'],
                employmentType: 1 + $n % 5,
            ));
            $teacherId = (int) ($result->teacherId ?? 0);
            if ($teacherId === 0 || $subjects === []) {
                continue;
            }
            for ($k = 0; $k < 1 + $n % 3; $k++) {
                $subject = $subjects[($n * 5 + $k * 11) % count($subjects)];
                app(AssignTeacherSubjectHandler::class)->handle(new AssignTeacherSubjectCommand($school, $teacherId, $subject, $year, 'qa-scale-subject-'.$n.'-'.$subject));
            }
        }
        $this->info("teachers: {$missing} registered");
    }

    private function rooms(int $school, int $missing): void
    {
        $branches = DB::table(SchemaHelper::qualified('organization', 'branches'))->where('school_id', $school)->where('status', 1)->orderBy('id')->pluck('id')->all();
        $rooms = SchemaHelper::qualified('organization', 'rooms');
        for ($i = 0, $n = 1; $i < $missing && $branches !== []; $n++) {
            $branch = (int) $branches[$n % count($branches)];
            $code = sprintf('QR-%03d', $n);
            if (DB::table($rooms)->where('branch_id', $branch)->where('code', $code)->exists()) {
                continue;
            }
            DB::table($rooms)->insert([
                'branch_id' => $branch, 'code' => $code, 'name' => 'قاعة '.$n, 'capacity' => 40,
                'room_type' => 1, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $i++;
        }
        if ($missing > 0) {
            $this->info("rooms: {$missing} added");
        }
    }

    /** @return array<string, string> deterministic Iraqi names for a sequence number */
    private function person(int $seq): array
    {
        $pick = static fn (array $list, int $k): string => $list[$k % count($list)];

        return [
            'first' => $pick($seq % 2 === 0 ? self::GIRLS : self::BOYS, intdiv($seq, 2)),
            'father' => $pick(self::MEN, $seq),
            'grandfather' => $pick(self::MEN, $seq * 3 + 1),
            'great' => $pick(self::MEN, $seq * 5 + 2),
            'last' => $pick(self::TRIBES, $seq * 7),
            'mother' => $pick(self::GIRLS, $seq * 2 + 3),
            'mfather' => $pick(self::MEN, $seq * 11 + 4),
            'mgrand' => $pick(self::MEN, $seq * 13 + 5),
        ];
    }
}
