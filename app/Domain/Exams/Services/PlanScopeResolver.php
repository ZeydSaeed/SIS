<?php

namespace App\Domain\Exams\Services;

use App\Domain\Exams\Data\PlanPlace;
use App\Domain\Exams\Data\PlanScope;
use App\Domain\Exams\Exceptions\AssessmentPlanException;

/**
 * Which active plan applies to a place (DEC-064): of the scopes that match, the most specific one wins.
 * Two active plans may never hold the same scope (see conflicts()), so a tie can only come from bad data — it fails
 * closed instead of picking one silently.
 */
final class PlanScopeResolver
{
    /**
     * @param  list<array{planId: int, scope: PlanScope}>  $candidates  the scopes of the active plans of one school-year
     */
    public static function resolve(array $candidates, PlanPlace $place): ?int
    {
        $best = null;
        $bestScore = -1;
        foreach ($candidates as $candidate) {
            if (! $candidate['scope']->matches($place)) {
                continue;
            }
            $score = $candidate['scope']->specificity();
            if ($score > $bestScore) {
                $best = $candidate['planId'];
                $bestScore = $score;
            } elseif ($score === $bestScore && $candidate['planId'] !== $best) {
                throw AssessmentPlanException::scopeConflict();
            }
        }

        return $best;
    }

    /**
     * True when a plan's scopes repeat a scope already held by another active plan of the same year.
     *
     * @param  list<PlanScope>  $scopes
     * @param  list<PlanScope>  $activeScopes  scopes of the OTHER active plans
     */
    public static function conflicts(array $scopes, array $activeScopes): bool
    {
        $taken = [];
        foreach ($activeScopes as $scope) {
            $taken[$scope->key()] = true;
        }
        foreach ($scopes as $scope) {
            if (isset($taken[$scope->key()])) {
                return true;
            }
        }

        return false;
    }
}
