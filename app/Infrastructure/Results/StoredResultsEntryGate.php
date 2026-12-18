<?php

namespace App\Infrastructure\Results;

use App\Application\Grading\Contracts\ResultsEntryGatePort;
use App\Application\Results\Contracts\ResultsPageSettingsRepositoryInterface;
use App\Database\SchemaHelper;
use App\Domain\Results\Services\ResultsEntryPolicy;
use Illuminate\Support\Facades\DB;

/**
 * The teachers' entry rules from `results.page_settings` (pages `entry-window` and `teacher-access`, DEC-068) — read
 * through the settings repository — plus the two lookups the gradebook needs to apply them (DEC-077, phase 2).
 */
final class StoredResultsEntryGate implements ResultsEntryGatePort
{
    /** @var array<string, ResultsEntryPolicy> */
    private array $policies = [];

    /** @var array<string, ?string> school:section → the section's name */
    private array $sectionNames = [];

    public function __construct(private readonly ResultsPageSettingsRepositoryInterface $settings) {}

    public function policy(int $schoolId, int $academicYearId): ResultsEntryPolicy
    {
        return $this->policies[$schoolId.':'.$academicYearId] ??= ResultsEntryPolicy::fromSettings(
            $this->settings->find($schoolId, $academicYearId, 'entry-window')['settings'] ?? null,
            $this->settings->find($schoolId, $academicYearId, 'teacher-access')['settings'] ?? null,
        );
    }

    public function teacherSettings(int $schoolId, int $academicYearId): array
    {
        $teachers = ($this->settings->find($schoolId, $academicYearId, 'teacher-permissions')['settings'] ?? [])['teachers'] ?? [];
        $out = [];
        foreach (is_array($teachers) ? $teachers : [] as $id => $setting) {
            if (is_numeric($id) && is_array($setting)) {
                $out[(int) $id] = $setting;
            }
        }

        return $out;
    }

    public function placeKey(int $schoolId, int $sectionId, ?int $branchId, ?int $departmentId, int $classId): ?string
    {
        $key = $schoolId.':'.$sectionId;
        if (! array_key_exists($key, $this->sectionNames)) {
            $value = DB::table(SchemaHelper::qualified('enrollment', 'sections').' as s')
                ->join(SchemaHelper::qualified('enrollment', 'classes').' as c', 'c.id', '=', 's.class_id')
                ->where('s.id', $sectionId)->where('c.school_id', $schoolId)
                ->value('s.name');
            $this->sectionNames[$key] = $value === null ? null : (string) $value;
        }
        $name = $this->sectionNames[$key];

        return $name === null ? null : ResultsEntryPolicy::placeKey($branchId, $departmentId, $classId, $name);
    }

    public function firstEntered(int $schoolId, int $academicYearId, int $subjectId, array $enrollmentIds, array $itemIds): array
    {
        if ($enrollmentIds === [] || $itemIds === []) {
            return [];
        }
        $out = [];
        DB::table(SchemaHelper::qualified('exams', 'student_grades'))
            ->where('school_id', $schoolId)->where('academic_year_id', $academicYearId)->where('subject_id', $subjectId)
            ->whereIn('enrollment_id', $enrollmentIds)->whereIn('assessment_item_id', $itemIds)
            ->groupBy('enrollment_id', 'assessment_item_id')
            ->get(['enrollment_id', 'assessment_item_id', DB::raw('min(entered_at) as first_at')])
            ->each(static function (object $r) use (&$out): void {
                if ($r->first_at !== null) {
                    $out[(int) $r->enrollment_id][(int) $r->assessment_item_id] = (string) $r->first_at;
                }
            });

        return $out;
    }
}
