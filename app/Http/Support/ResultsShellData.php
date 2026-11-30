<?php

namespace App\Http\Support;

use App\Application\Enrollment\Queries\GetClassStructureHandler;
use App\Application\Enrollment\Queries\GetClassStructureQuery;
use App\Domain\Attendance\ValueObjects\CalendarDate;
use App\Infrastructure\Persistence\Eloquent\TermResultRecord;
use App\Security\Context\SchoolContext;
use Illuminate\Http\Request;

/**
 * The one source of the «النتائج» pages' side panels (owner's request, 2026-11-30 — the attendance pages' layout): the
 * shown day (`?date=`, else today) for the day card and calendar, and the year's results summary for the totals card —
 * its active classes, sections and enrolled students (the class structure query: three queries, counts only; no names,
 * no marks). The rail numbers come from the same counts. Null when the viewer may not see results.
 */
final class ResultsShellData
{
    public function __construct(
        private readonly SchoolContext $schoolContext,
        private readonly AcademicYearContextResolver $academicYears,
        private readonly GetClassStructureHandler $structure,
    ) {}

    /**
     * @return array<string, mixed>|null
     */
    public function build(Request $request): ?array
    {
        $user = $request->user();
        if ($user === null || ! $user->can('viewOfficial', TermResultRecord::class)) {
            return null;
        }

        try {
            $schoolId = $this->schoolContext->requireId();
            $requestedYear = $request->filled('academic_year_id') ? (int) $request->query('academic_year_id') : null;
            $yearId = $this->academicYears->resolve($requestedYear);
            $today = now()->toDateString();
            $asked = $request->query('date');
            $date = is_string($asked) && CalendarDate::valid($asked) ? $asked : $today;

            $classes = 0;
            $sections = 0;
            $students = 0;
            if ($yearId !== null) {
                $structure = $this->structure->handle(new GetClassStructureQuery($schoolId, $yearId));
                foreach ($structure->classes as $class) {
                    if ($class->status !== 1) {
                        continue;
                    }
                    $classes++;
                    foreach ($structure->sectionsByClass[$class->id] ?? [] as $section) {
                        if ($section->status === 1) {
                            $sections++;
                            $students += $structure->enrolledBySection[$section->id] ?? 0;
                        }
                    }
                }
            }

            return [
                'date' => $date,
                'today' => $today,
                'weekday' => (int) (new \DateTimeImmutable($date))->format('w') + 1,
                'totals' => [
                    'classes' => $classes,
                    'sections' => $sections,
                    'students' => $students,
                    'published' => 0,
                ],
                // The number on the rail icons that count something the page lists.
                'counts' => [
                    'entry' => $sections,
                    'subjects' => $classes,
                    'results' => $students,
                ],
            ];
        } catch (\Throwable) {
            // The page still renders, without its side panels.
            return null;
        }
    }
}
