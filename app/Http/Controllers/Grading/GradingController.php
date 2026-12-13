<?php

namespace App\Http\Controllers\Grading;

use App\Application\Grading\Queries\GradingQueries;
use App\Domain\Grading\ValueObjects\GradingAbility;
use App\Http\Controllers\Controller;
use App\Http\Support\AcademicYearContextResolver;
use App\Http\Support\GradingShellData;
use App\Security\Context\SchoolContext;
use Illuminate\Http\Request;

/** Shared plumbing of the «نظام الدرجات» controllers: school, user, year and the page shell. */
abstract class GradingController extends Controller
{
    public function __construct(
        protected readonly SchoolContext $schoolContext,
        protected readonly AcademicYearContextResolver $years,
        protected readonly GradingQueries $queries,
    ) {}

    protected function schoolId(): int
    {
        return $this->schoolContext->requireId();
    }

    protected function userId(Request $request): int
    {
        $user = $request->user();
        abort_if($user === null, 401);

        return (int) $user->id;
    }

    protected function yearId(Request $request): int
    {
        $year = $this->years->resolve($request->filled('academic_year_id') ? (int) $request->query('academic_year_id') : null, $request);
        if ($year === null) {
            // No academic year exists yet (a fresh database): a notice page instead of a blank 404.
            throw new \Illuminate\Http\Exceptions\HttpResponseException(
                \Inertia\Inertia::render('errors/academic-year-required')->toResponse($request)->setStatusCode(409),
            );
        }

        return $year;
    }

    /**
     * Before the grading migration is applied on this database every page shows one notice instead of failing
     * (the live database is migrated by the owner — docs/examis/GRADING-SYSTEM-DESIGN.md §J).
     */
    protected function assertReady(): void
    {
        if (! $this->queries->reads()->ready()) {
            throw new \Symfony\Component\HttpKernel\Exception\HttpException(503, 'grading.not_migrated');
        }
    }

    /** Every page needs grades.view in the request's school (403 otherwise). */
    protected function assertView(Request $request): void
    {
        $this->assertReady();
        abort_unless($this->queries->abilities($this->userId($request), $this->schoolId())[GradingAbility::View->value] ?? false, 403);
    }

    /**
     * The side panel chooses one value or several (owner's request, 2026-12-05): `1,4,7` (or a single id).
     *
     * @return list<int>|null null when nothing is chosen (no filter)
     */
    protected static function idList(Request $request, string $key): ?array
    {
        $raw = $request->query($key);
        $parts = is_array($raw) ? $raw : explode(',', (string) $raw);
        $ids = array_values(array_unique(array_filter(array_map(static fn ($v): int => is_numeric($v) ? (int) $v : 0, $parts), static fn (int $v): bool => $v > 0)));

        return $ids === [] ? null : array_slice($ids, 0, 200);
    }

    protected static function optionalInt(Request $request, string $key): ?int
    {
        $value = $request->query($key);

        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }

    /**
     * The side panel and rail of every page: today, the year's summary, the counts per section.
     *
     * @return array<string, mixed>
     */
    protected function shell(Request $request, int $yearId): array
    {
        return app(GradingShellData::class)->build($request, $this->schoolId(), $this->userId($request), $yearId);
    }
}
