<?php

namespace App\Application\Admission\Support;

use App\Domain\Admission\Services\ActiveAdmissionPeriodSummarizer;
use App\Domain\Admission\Services\AdmissionWorkflowProgressCalculator;
use App\Domain\Admission\ValueObjects\ApplicationStatus;

/**
 * The admission workspace ribbon: each status and the statuses it may move to, and the progress of the pipeline
 * (per stage, and overall against the capacity of the selected period or of every bounded active period).
 */
final class AdmissionWorkflowView
{
    public function __construct(
        private readonly AdmissionWorkflowProgressCalculator $progress,
        private readonly ActiveAdmissionPeriodSummarizer $activePeriods,
    ) {}

    /**
     * @return array<int, list<int>>
     */
    public static function statusTransitions(): array
    {
        $map = [];
        foreach (ApplicationStatus::cases() as $status) {
            $map[$status->value] = array_map(
                static fn (ApplicationStatus $s): int => $s->value,
                $status->allowedTransitions(),
            );
        }

        return $map;
    }

    /**
     * @param  array<int, int>  $statusCounts
     * @param  list<array{id:int, max_applications:?int, total_count:int}>  $activeSummaries
     * @param  array<string, mixed>|null  $selected
     * @return array{overall_percent: int, stages: list<array{status:int, percent:int, count:int}>}
     */
    public function progress(array $statusCounts, array $activeSummaries, ?array $selected): array
    {
        $pipeline = [];
        foreach (ApplicationStatus::pipelineSteps() as $status) {
            $pipeline[] = $status->value;
        }

        $calculated = $this->progress->calculateFromCounts($pipeline, $statusCounts);
        $totalApps = 0;
        foreach ($statusCounts as $count) {
            $totalApps += (int) $count;
        }

        $stages = [
            ['status' => 0, 'percent' => $totalApps === 0 ? 0 : 100, 'count' => $totalApps],
        ];
        foreach ($pipeline as $status) {
            $count = (int) ($statusCounts[$status] ?? 0);
            // Ribbon «الطلبة المقبولين» shows accepted + converted (auto-convert on accept).
            if ($status === ApplicationStatus::Accepted->value) {
                $count += (int) ($statusCounts[ApplicationStatus::Converted->value] ?? 0);
            }
            $stages[] = [
                'status' => $status,
                'percent' => $calculated['stage_percents'][$status] ?? 0,
                'count' => $count,
            ];
        }

        $overall = $calculated['overall_percent'];
        if (is_array($selected) && is_int($selected['max_applications'] ?? null)) {
            $overall = $this->activePeriods->capacityPercent(
                (int) $selected['max_applications'],
                (int) ($selected['total_count'] ?? 0),
            );
        } else {
            $combinedMax = 0;
            $combinedTotal = 0;
            $hasBoundedCapacity = false;
            foreach ($activeSummaries as $summary) {
                if ($summary['max_applications'] === null) {
                    continue;
                }
                $hasBoundedCapacity = true;
                $combinedMax += (int) $summary['max_applications'];
                $combinedTotal += (int) $summary['total_count'];
            }
            if ($hasBoundedCapacity) {
                $overall = $this->activePeriods->capacityPercent($combinedMax, $combinedTotal);
            }
        }

        return [
            'overall_percent' => $overall,
            'stages' => $stages,
        ];
    }
}
