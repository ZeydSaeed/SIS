<?php

namespace App\Http\Support;

use App\Domain\Academic\Repositories\AcademicYearRepositoryInterface;
use Illuminate\Http\Request;

final class AcademicYearContextResolver
{
    public function __construct(
        private readonly AcademicYearRepositoryInterface $years,
    ) {}

    /**
     * 18-page-speed.mdc (PP-013, 2026-12-17): one request resolved the year 3–5 times (shared props, the page, its
     * handlers), each with its own query. The answer is kept on the request — per requested id — and dies with it. A
     * request naming a year also becomes the answer of «no year named», because the session now holds it.
     */
    private const MEMO = 'sis.academic_year.resolved';

    public function resolve(?int $requestedId, ?Request $request = null): ?int
    {
        $current = $request ?? request();
        // Only a routed HTTP request holds the memo: a queue worker's placeholder request lives across jobs.
        if ($current instanceof Request && $current->route() === null) {
            return $this->resolveUncached($requestedId, $request);
        }
        $memoKey = $requestedId !== null && $requestedId >= 1 ? $requestedId : 0;
        /** @var array<int, int|null> $memo */
        $memo = $current instanceof Request ? (array) $current->attributes->get(self::MEMO, []) : [];
        if (array_key_exists($memoKey, $memo)) {
            return $memo[$memoKey];
        }
        $resolved = $this->resolveUncached($requestedId, $request);
        if ($current instanceof Request) {
            $memo[$memoKey] = $resolved;
            // The named year went to the session only when the caller passed its request (as before).
            if ($memoKey !== 0 && $resolved === $requestedId && $request?->hasSession()) {
                $memo[0] = $resolved;
            }
            $current->attributes->set(self::MEMO, $memo);
        }

        return $resolved;
    }

    /** The resolution as it always was (unchanged): the named year, else the session's, else the current one. */
    private function resolveUncached(?int $requestedId, ?Request $request): ?int
    {
        if ($requestedId !== null && $requestedId >= 1) {
            $found = $this->years->findById($requestedId)?->id;
            if ($found !== null) {
                if ($request?->hasSession()) {
                    $request->session()->put('current_academic_year_id', $found);
                }

                return $found;
            }
        }

        $request ??= request();
        if ($request instanceof Request && $request->hasSession()) {
            $fromSession = $request->session()->get('current_academic_year_id');
            if (is_numeric($fromSession)) {
                $candidate = (int) $fromSession;
                $found = $this->years->findById($candidate)?->id;
                if ($found !== null) {
                    return $found;
                }
                $request->session()->forget('current_academic_year_id');
            }
        }

        $fallback = null;
        foreach ($this->years->listAll() as $year) {
            if ($year->isCurrent) {
                if ($request instanceof Request && $request->hasSession()) {
                    $request->session()->put('current_academic_year_id', $year->id);
                }

                return $year->id;
            }
            $fallback ??= $year->id;
        }

        if ($fallback !== null && $request instanceof Request && $request->hasSession()) {
            $request->session()->put('current_academic_year_id', $fallback);
        }

        return $fallback;
    }
}
