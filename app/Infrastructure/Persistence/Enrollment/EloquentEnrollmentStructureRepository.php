<?php

namespace App\Infrastructure\Persistence\Enrollment;

use App\Database\SchemaHelper;
use App\Domain\Enrollment\Data\ClassSnapshot;
use App\Domain\Enrollment\Data\SectionSnapshot;
use App\Domain\Enrollment\Exceptions\EnrollmentStructureNotFoundException;
use App\Domain\Enrollment\Repositories\EnrollmentStructureRepositoryInterface;
use App\Domain\Enrollment\ValueObjects\EnrollmentStatus;
use App\Domain\Enrollment\ValueObjects\EnrollmentStructureStatus;
use App\Domain\Enrollment\ValueObjects\SectionLetter;
use App\Domain\Shared\ValueObjects\DisplayAppearance;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class EloquentEnrollmentStructureRepository implements EnrollmentStructureRepositoryInterface
{
    public function listClasses(int $schoolId, ?int $academicYearId = null): array
    {
        $this->setSchoolGuc($schoolId);

        $query = DB::table(SchemaHelper::qualified('enrollment', 'classes'))
            ->where('school_id', $schoolId)
            ->orderBy('code')
            ->orderBy('id');

        if ($academicYearId !== null) {
            $query->where('academic_year_id', $academicYearId);
        }

        return $query
            ->get([
                'id',
                'school_id',
                'academic_year_id',
                'grade_level_id',
                'code',
                'name',
                'capacity',
                'status',
                'created_at',
                'updated_at',
            ])
            ->map(fn (object $row): ClassSnapshot => $this->mapClass($row))
            ->all();
    }

    public function findClass(int $schoolId, int $classId): ?ClassSnapshot
    {
        $this->setSchoolGuc($schoolId);

        $row = DB::table(SchemaHelper::qualified('enrollment', 'classes'))
            ->where('id', $classId)
            ->where('school_id', $schoolId)
            ->first([
                'id',
                'school_id',
                'academic_year_id',
                'grade_level_id',
                'code',
                'name',
                'capacity',
                'status',
                'created_at',
                'updated_at',
            ]);

        return $row === null ? null : $this->mapClass($row);
    }

    public function listSectionsForClass(int $schoolId, int $classId): ?array
    {
        if ($this->findClass($schoolId, $classId) === null) {
            return null;
        }

        $this->setSchoolGuc($schoolId);

        return DB::table(SchemaHelper::qualified('enrollment', 'sections').' as s')
            ->join(SchemaHelper::qualified('enrollment', 'classes').' as c', 'c.id', '=', 's.class_id')
            ->where('s.class_id', $classId)
            ->where('c.school_id', $schoolId)
            ->orderBy('s.code')
            ->orderBy('s.id')
            ->get([
                's.id',
                's.class_id',
                'c.school_id',
                's.code',
                's.name',
                's.capacity',
                's.homeroom_teacher_id',
                's.status',
                's.created_at',
                's.updated_at',
            ])
            ->map(fn (object $row): SectionSnapshot => $this->mapSection($row))
            ->all();
    }

    public function findSection(int $schoolId, int $sectionId): ?SectionSnapshot
    {
        $this->setSchoolGuc($schoolId);

        $row = DB::table(SchemaHelper::qualified('enrollment', 'sections').' as s')
            ->join(SchemaHelper::qualified('enrollment', 'classes').' as c', 'c.id', '=', 's.class_id')
            ->where('s.id', $sectionId)
            ->where('c.school_id', $schoolId)
            ->first([
                's.id',
                's.class_id',
                'c.school_id',
                's.code',
                's.name',
                's.capacity',
                's.homeroom_teacher_id',
                's.status',
                's.created_at',
                's.updated_at',
            ]);

        return $row === null ? null : $this->mapSection($row);
    }

    public function deactivateClass(int $schoolId, int $classId, string $at): void
    {
        $this->requireClassInSchool($schoolId, $classId, activeOnly: true);
        $this->setSchoolGuc($schoolId);

        $updated = DB::table(SchemaHelper::qualified('enrollment', 'classes'))
            ->where('id', $classId)
            ->where('school_id', $schoolId)
            ->where('status', EnrollmentStructureStatus::Active->value)
            ->update([
                'status' => EnrollmentStructureStatus::Inactive->value,
                'updated_at' => $at,
            ]);

        if ($updated === 0) {
            throw EnrollmentStructureNotFoundException::forClass($classId);
        }
    }

    public function reactivateClass(int $schoolId, int $classId, string $at): void
    {
        $this->requireClassInSchool($schoolId, $classId, activeOnly: false);
        $this->setSchoolGuc($schoolId);

        $updated = DB::table(SchemaHelper::qualified('enrollment', 'classes'))
            ->where('id', $classId)
            ->where('school_id', $schoolId)
            ->where('status', EnrollmentStructureStatus::Inactive->value)
            ->update([
                'status' => EnrollmentStructureStatus::Active->value,
                'updated_at' => $at,
            ]);

        if ($updated === 0) {
            throw EnrollmentStructureNotFoundException::forClass($classId);
        }
    }

    public function deactivateSection(int $schoolId, int $sectionId, string $at): void
    {
        $this->requireSectionInSchool($schoolId, $sectionId, activeOnly: true);
        $this->setSchoolGuc($schoolId);

        $updated = DB::table(SchemaHelper::qualified('enrollment', 'sections'))
            ->where('id', $sectionId)
            ->where('status', EnrollmentStructureStatus::Active->value)
            ->whereIn('class_id', function ($query) use ($schoolId): void {
                $query->select('id')
                    ->from(SchemaHelper::qualified('enrollment', 'classes'))
                    ->where('school_id', $schoolId);
            })
            ->update([
                'status' => EnrollmentStructureStatus::Inactive->value,
                'updated_at' => $at,
            ]);

        if ($updated === 0) {
            throw EnrollmentStructureNotFoundException::forSection($sectionId);
        }
    }

    public function reactivateSection(int $schoolId, int $sectionId, string $at): void
    {
        $this->requireSectionInSchool($schoolId, $sectionId, activeOnly: false);
        $this->setSchoolGuc($schoolId);

        $updated = DB::table(SchemaHelper::qualified('enrollment', 'sections'))
            ->where('id', $sectionId)
            ->where('status', EnrollmentStructureStatus::Inactive->value)
            ->whereIn('class_id', function ($query) use ($schoolId): void {
                $query->select('id')
                    ->from(SchemaHelper::qualified('enrollment', 'classes'))
                    ->where('school_id', $schoolId);
            })
            ->update([
                'status' => EnrollmentStructureStatus::Active->value,
                'updated_at' => $at,
            ]);

        if ($updated === 0) {
            throw EnrollmentStructureNotFoundException::forSection($sectionId);
        }
    }

    public function gradeLevelExists(int $gradeLevelId): bool
    {
        return DB::table(SchemaHelper::qualified('academic', 'grade_levels'))
            ->where('id', $gradeLevelId)
            ->exists();
    }

    public function classNameTaken(int $schoolId, int $academicYearId, string $name, ?int $exceptClassId = null): bool
    {
        $this->setSchoolGuc($schoolId);

        return DB::table(SchemaHelper::qualified('enrollment', 'classes'))
            ->where('school_id', $schoolId)
            ->where('academic_year_id', $academicYearId)
            ->where('name', trim($name))
            ->when($exceptClassId !== null, fn ($query) => $query->where('id', '!=', $exceptClassId))
            ->exists();
    }

    public function sectionNameTaken(int $classId, string $name, ?int $exceptSectionId = null): bool
    {
        return DB::table(SchemaHelper::qualified('enrollment', 'sections'))
            ->where('class_id', $classId)
            ->where('name', trim($name))
            ->when($exceptSectionId !== null, fn ($query) => $query->where('id', '!=', $exceptSectionId))
            ->exists();
    }

    public function createClass(int $schoolId, int $academicYearId, int $gradeLevelId, string $name, ?int $capacity, string $at): int
    {
        $this->setSchoolGuc($schoolId);
        $table = SchemaHelper::qualified('enrollment', 'classes');
        $code = $this->nextCode(
            'enrollment.classes:'.$schoolId.':'.$academicYearId,
            'CLS',
            fn (): array => DB::table($table)->where('school_id', $schoolId)->where('academic_year_id', $academicYearId)->pluck('code')->all(),
        );

        return (int) DB::table($table)->insertGetId([
            'school_id' => $schoolId,
            'academic_year_id' => $academicYearId,
            'grade_level_id' => $gradeLevelId,
            'code' => $code,
            'name' => trim($name),
            'capacity' => $capacity,
            'status' => EnrollmentStructureStatus::Active->value,
            'created_at' => $at,
            'updated_at' => $at,
        ]);
    }

    public function updateClass(int $schoolId, int $classId, int $gradeLevelId, string $name, ?int $capacity, string $at): void
    {
        $this->setSchoolGuc($schoolId);

        $updated = DB::table(SchemaHelper::qualified('enrollment', 'classes'))
            ->where('id', $classId)
            ->where('school_id', $schoolId)
            ->update([
                'grade_level_id' => $gradeLevelId,
                'name' => trim($name),
                'capacity' => $capacity,
                'updated_at' => $at,
            ]);

        if ($updated === 0) {
            throw EnrollmentStructureNotFoundException::forClass($classId);
        }
    }

    public function createSection(int $schoolId, int $classId, string $name, ?int $capacity, ?int $homeroomTeacherId, string $at): int
    {
        $this->requireClassInSchool($schoolId, $classId, activeOnly: false);
        $table = SchemaHelper::qualified('enrollment', 'sections');
        // The code follows the letter (SEC-A …) — one source of truth with the name; numbered only for legacy names.
        $existing = fn (): array => DB::table($table)->where('class_id', $classId)->pluck('code')->all();
        $code = $this->nextCode('enrollment.sections:'.$classId, 'SEC', $existing);
        $letter = SectionLetter::normalize($name);
        if ($letter !== null && ! in_array(SectionLetter::code($letter), $existing(), true)) {
            $code = SectionLetter::code($letter);
        }

        return (int) DB::table($table)->insertGetId([
            'class_id' => $classId,
            'code' => $code,
            'name' => trim($name),
            'capacity' => $capacity,
            'homeroom_teacher_id' => $homeroomTeacherId,
            'status' => EnrollmentStructureStatus::Active->value,
            'created_at' => $at,
            'updated_at' => $at,
        ]);
    }

    public function updateSection(int $schoolId, int $sectionId, string $name, ?int $capacity, ?int $homeroomTeacherId, string $at): void
    {
        $this->requireSectionInSchool($schoolId, $sectionId, activeOnly: false);

        $table = SchemaHelper::qualified('enrollment', 'sections');
        $letter = SectionLetter::normalize($name);
        $classId = (int) DB::table($table)->where('id', $sectionId)->value('class_id');
        $codeFree = $letter !== null
            && ! DB::table($table)->where('class_id', $classId)->where('code', SectionLetter::code($letter))->where('id', '!=', $sectionId)->exists();

        DB::table($table)
            ->where('id', $sectionId)
            ->update(($codeFree ? ['code' => SectionLetter::code((string) $letter)] : []) + [
                'name' => trim($name),
                'capacity' => $capacity,
                'homeroom_teacher_id' => $homeroomTeacherId,
                'updated_at' => $at,
            ]);
    }

    public function appearanceForYear(int $schoolId, int $academicYearId): array
    {
        $this->setSchoolGuc($schoolId);
        $map = static fn ($rows): array => $rows->mapWithKeys(static fn (object $r): array => [(int) $r->id => [
            'abbreviation' => $r->abbreviation !== null ? (string) $r->abbreviation : null,
            'color_hue' => $r->color_hue !== null ? (int) $r->color_hue : null,
        ]])->all();

        return [
            'classes' => $map(DB::table(SchemaHelper::qualified('enrollment', 'classes'))
                ->where('school_id', $schoolId)->where('academic_year_id', $academicYearId)->get(['id', 'abbreviation', 'color_hue'])),
            'sections' => $map(DB::table(SchemaHelper::qualified('enrollment', 'sections').' as s')
                ->join(SchemaHelper::qualified('enrollment', 'classes').' as c', 'c.id', '=', 's.class_id')
                ->where('c.school_id', $schoolId)->where('c.academic_year_id', $academicYearId)->get(['s.id', 's.abbreviation', 's.color_hue'])),
        ];
    }

    public function setAppearance(string $target, int $schoolId, int $id, DisplayAppearance $appearance, string $at): void
    {
        if ($target === 'class') {
            $this->requireClassInSchool($schoolId, $id, activeOnly: false);
        } else {
            $this->requireSectionInSchool($schoolId, $id, activeOnly: false);
        }

        DB::table(SchemaHelper::qualified('enrollment', $target === 'class' ? 'classes' : 'sections'))
            ->where('id', $id)
            ->update($appearance->toArray() + ['updated_at' => $at]);
    }

    public function classNameTakenInDepartment(int $schoolId, int $academicYearId, ?int $departmentId, string $name, ?int $exceptClassId = null): bool
    {
        $this->setSchoolGuc($schoolId);

        return DB::table(SchemaHelper::qualified('enrollment', 'classes'))
            ->where('school_id', $schoolId)
            ->where('academic_year_id', $academicYearId)
            ->where('name', trim($name))
            ->when($departmentId === null, fn ($query) => $query->whereNull('department_id'), fn ($query) => $query->where('department_id', $departmentId))
            ->when($exceptClassId !== null, fn ($query) => $query->where('id', '!=', $exceptClassId))
            ->exists();
    }

    private const STANDARD_GRADES = ['الأول' => 1, 'الثاني' => 2, 'الثالث' => 3];

    public function gradeLevelIdForName(string $name): int
    {
        $name = trim($name);
        $table = SchemaHelper::qualified('academic', 'grade_levels');
        $find = static fn (): ?int => ($id = DB::table($table)->where('name', $name)->orderBy('level_order')->value('id')) !== null ? (int) $id : null;
        $found = $find();
        if ($found !== null) {
            return $found;
        }
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['academic.grade_levels']);
        $found = $find();
        if ($found !== null) {
            return $found;
        }
        $order = self::STANDARD_GRADES[$name] ?? ((int) DB::table($table)->max('level_order')) + 1;
        $code = 'G'.$order;
        if (DB::table($table)->where('code', $code)->exists()) {
            $code = 'G'.(((int) DB::table($table)->max('id')) + 1);
        }

        return (int) DB::table($table)->insertGetId([
            'code' => $code,
            'name' => mb_substr($name, 0, 100),
            'level_order' => $order,
            'education_stage' => 3,
            'status' => 1,
        ]);
    }

    public function soleSections(int $schoolId, ?int $academicYearId): array
    {
        $this->setSchoolGuc($schoolId);
        $rows = DB::select('
            WITH cl AS (
                SELECT c.id, c.name, COUNT(s.id) AS sections, MIN(s.id) AS section_id, MIN(s.name) AS section_name
                FROM enrollment.classes c
                JOIN enrollment.sections s ON s.class_id = c.id AND s.status = ?
                WHERE c.school_id = ? AND c.academic_year_id = COALESCE(CAST(? AS BIGINT), c.academic_year_id)
                GROUP BY c.id, c.name
            )
            SELECT cl.section_id AS id, cl.id AS class_id, cl.name AS class_name, cl.section_name AS name,
                   (SELECT COUNT(*) FROM cl c2 WHERE c2.name = cl.name) = 1 AS name_unique
            FROM cl WHERE cl.sections = 1
        ', [EnrollmentStructureStatus::Active->value, $schoolId, $academicYearId]);

        return array_map(static fn (object $r): array => [
            'id' => (int) $r->id,
            'class_id' => (int) $r->class_id,
            'class_name' => (string) $r->class_name,
            'name' => (string) $r->name,
            'name_unique' => (bool) $r->name_unique,
        ], $rows);
    }

    public function classDepartmentId(int $schoolId, int $classId): ?int
    {
        $this->setSchoolGuc($schoolId);
        $id = DB::table(SchemaHelper::qualified('enrollment', 'classes'))->where('id', $classId)->where('school_id', $schoolId)->value('department_id');

        return $id !== null ? (int) $id : null;
    }

    public function branchDepartmentError(int $schoolId, ?int $branchId, ?int $departmentId): ?string
    {
        if ($branchId === null) {
            return $departmentId === null ? null : 'enrollment.class_branch_required';
        }
        $branchOk = DB::table(SchemaHelper::qualified('organization', 'branches'))
            ->where('id', $branchId)->where('school_id', $schoolId)->where('status', 1)->exists();
        if (! $branchOk) {
            return 'enrollment.class_branch_invalid';
        }

        return $departmentId === null || DB::table(SchemaHelper::qualified('organization', 'departments'))
            ->where('id', $departmentId)->where('school_id', $schoolId)->where('status', 1)
            ->where(fn ($q) => $q->where('branch_id', $branchId)->orWhereNull('branch_id'))
            ->exists() ? null : 'enrollment.class_department_invalid';
    }

    public function classCodeTaken(int $schoolId, int $academicYearId, string $code, ?int $exceptClassId = null): bool
    {
        $this->setSchoolGuc($schoolId);

        return DB::table(SchemaHelper::qualified('enrollment', 'classes'))
            ->where('school_id', $schoolId)
            ->where('academic_year_id', $academicYearId)
            ->where('code', $code)
            ->when($exceptClassId !== null, fn ($query) => $query->where('id', '!=', $exceptClassId))
            ->exists();
    }

    public function sectionCodeTaken(int $classId, string $code, ?int $exceptSectionId = null): bool
    {
        return DB::table(SchemaHelper::qualified('enrollment', 'sections'))
            ->where('class_id', $classId)
            ->where('code', $code)
            ->when($exceptSectionId !== null, fn ($query) => $query->where('id', '!=', $exceptSectionId))
            ->exists();
    }

    public function writeClassDetails(int $schoolId, int $classId, ?int $branchId, ?int $departmentId, ?string $description, ?string $code, string $at): void
    {
        $this->setSchoolGuc($schoolId);
        DB::table(SchemaHelper::qualified('enrollment', 'classes'))
            ->where('id', $classId)
            ->where('school_id', $schoolId)
            ->update(($code !== null ? ['code' => $code] : []) + [
                'branch_id' => $branchId,
                'department_id' => $departmentId,
                'description' => $description,
                'updated_at' => $at,
            ]);
    }

    public function writeSectionDetails(int $schoolId, int $sectionId, ?int $maxCapacity, ?string $description, ?string $code, string $at): void
    {
        $this->requireSectionInSchool($schoolId, $sectionId, activeOnly: false);
        DB::table(SchemaHelper::qualified('enrollment', 'sections'))
            ->where('id', $sectionId)
            ->update(($code !== null ? ['code' => $code] : []) + [
                'max_capacity' => $maxCapacity,
                'description' => $description,
                'updated_at' => $at,
            ]);
    }

    public function detailsForYear(int $schoolId, int $academicYearId): array
    {
        $this->setSchoolGuc($schoolId);
        $classes = DB::table(SchemaHelper::qualified('enrollment', 'classes'))
            ->where('school_id', $schoolId)
            ->where('academic_year_id', $academicYearId)
            ->get(['id', 'branch_id', 'department_id', 'description']);
        $sections = DB::table(SchemaHelper::qualified('enrollment', 'sections').' as s')
            ->join(SchemaHelper::qualified('enrollment', 'classes').' as c', 'c.id', '=', 's.class_id')
            ->where('c.school_id', $schoolId)
            ->where('c.academic_year_id', $academicYearId)
            ->get(['s.id', 's.max_capacity', 's.description']);

        return [
            'classes' => $classes->mapWithKeys(static fn (object $r): array => [(int) $r->id => [
                'branch_id' => $r->branch_id !== null ? (int) $r->branch_id : null,
                'department_id' => $r->department_id !== null ? (int) $r->department_id : null,
                'description' => $r->description !== null ? (string) $r->description : null,
            ]])->all(),
            'sections' => $sections->mapWithKeys(static fn (object $r): array => [(int) $r->id => [
                'max_capacity' => $r->max_capacity !== null ? (int) $r->max_capacity : null,
                'description' => $r->description !== null ? (string) $r->description : null,
            ]])->all(),
        ];
    }

    public function activeSectionCapacitySum(int $schoolId, int $classId): int
    {
        $this->setSchoolGuc($schoolId);

        return (int) DB::table(SchemaHelper::qualified('enrollment', 'sections'))
            ->where('class_id', $classId)
            ->where('status', EnrollmentStructureStatus::Active->value)
            ->sum('capacity');
    }

    public function countActiveEnrollmentsInClass(int $schoolId, int $classId): int
    {
        $this->setSchoolGuc($schoolId);

        return $this->activeEnrollments($schoolId)->where('class_id', $classId)->count();
    }

    public function countActiveEnrollmentsInSection(int $schoolId, int $sectionId): int
    {
        $this->setSchoolGuc($schoolId);

        return $this->activeEnrollments($schoolId)->where('section_id', $sectionId)->count();
    }

    public function activeEnrollmentCountsBySection(int $schoolId, int $academicYearId): array
    {
        $this->setSchoolGuc($schoolId);

        return $this->activeEnrollments($schoolId)
            ->where('academic_year_id', $academicYearId)
            ->groupBy('section_id')
            ->pluck(DB::raw('COUNT(*) AS total'), 'section_id')
            ->mapWithKeys(fn ($total, $sectionId): array => [(int) $sectionId => (int) $total])
            ->all();
    }

    public function listSectionsForYear(int $schoolId, int $academicYearId): array
    {
        $this->setSchoolGuc($schoolId);

        return DB::table(SchemaHelper::qualified('enrollment', 'sections').' as s')
            ->join(SchemaHelper::qualified('enrollment', 'classes').' as c', 'c.id', '=', 's.class_id')
            ->where('c.school_id', $schoolId)
            ->where('c.academic_year_id', $academicYearId)
            ->orderBy('s.class_id')
            ->orderBy('s.code')
            ->orderBy('s.id')
            ->get([
                's.id',
                's.class_id',
                'c.school_id',
                's.code',
                's.name',
                's.capacity',
                's.homeroom_teacher_id',
                's.status',
                's.created_at',
                's.updated_at',
            ])
            ->map(fn (object $row): SectionSnapshot => $this->mapSection($row))
            ->all();
    }

    /** Active = status ACTIVE and still open (partial unique index enrollments_student_year_active_unique). */
    private function activeEnrollments(int $schoolId): Builder
    {
        return DB::table(SchemaHelper::qualified('enrollment', 'enrollments'))
            ->where('school_id', $schoolId)
            ->where('status', EnrollmentStatus::ACTIVE)
            ->whereNull('effective_to');
    }

    /**
     * Next PREFIX-n code. The advisory lock serializes concurrent creators of the same
     * sequence until commit, so two inserts cannot pick the same number.
     *
     * @param  callable(): list<mixed>  $existingCodes  read after the lock is held
     */
    private function nextCode(string $lockKey, string $prefix, callable $existingCodes): string
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', [$lockKey]);
        }

        $max = 0;
        foreach ($existingCodes() as $code) {
            if (preg_match('/^'.$prefix.'-(\d+)$/', (string) $code, $matches) === 1) {
                $max = max($max, (int) $matches[1]);
            }
        }

        return sprintf('%s-%d', $prefix, $max + 1);
    }

    private function requireClassInSchool(int $schoolId, int $classId, bool $activeOnly): void
    {
        $this->setSchoolGuc($schoolId);

        $query = DB::table(SchemaHelper::qualified('enrollment', 'classes'))
            ->where('id', $classId)
            ->where('school_id', $schoolId);

        if ($activeOnly) {
            $query->where('status', EnrollmentStructureStatus::Active->value);
        }

        if ($query->doesntExist()) {
            throw EnrollmentStructureNotFoundException::forClass($classId);
        }
    }

    private function requireSectionInSchool(int $schoolId, int $sectionId, bool $activeOnly): void
    {
        $this->setSchoolGuc($schoolId);

        $query = DB::table(SchemaHelper::qualified('enrollment', 'sections').' as s')
            ->join(SchemaHelper::qualified('enrollment', 'classes').' as c', 'c.id', '=', 's.class_id')
            ->where('s.id', $sectionId)
            ->where('c.school_id', $schoolId);

        if ($activeOnly) {
            $query->where('s.status', EnrollmentStructureStatus::Active->value);
        }

        if ($query->doesntExist()) {
            throw EnrollmentStructureNotFoundException::forSection($sectionId);
        }
    }

    private function mapClass(object $row): ClassSnapshot
    {
        return new ClassSnapshot(
            id: (int) $row->id,
            schoolId: (int) $row->school_id,
            academicYearId: (int) $row->academic_year_id,
            gradeLevelId: (int) $row->grade_level_id,
            code: (string) $row->code,
            name: (string) $row->name,
            capacity: $row->capacity !== null ? (int) $row->capacity : null,
            status: (int) $row->status,
            createdAt: (string) $row->created_at,
            updatedAt: (string) $row->updated_at,
        );
    }

    private function mapSection(object $row): SectionSnapshot
    {
        return new SectionSnapshot(
            id: (int) $row->id,
            classId: (int) $row->class_id,
            schoolId: (int) $row->school_id,
            code: (string) $row->code,
            name: (string) $row->name,
            capacity: $row->capacity !== null ? (int) $row->capacity : null,
            homeroomTeacherId: $row->homeroom_teacher_id !== null ? (int) $row->homeroom_teacher_id : null,
            status: (int) $row->status,
            createdAt: (string) $row->created_at,
            updatedAt: (string) $row->updated_at,
        );
    }

    private function setSchoolGuc(int $schoolId): void
    {
        DB::statement("SELECT set_config('app.current_school_id', ?, true)", [(string) $schoolId]);
    }
}
