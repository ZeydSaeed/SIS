<?php

namespace App\Application\Grading\Support;

use App\Application\Grading\Commands\PublishGradingResultsCommand;
use App\Application\Grading\Contracts\GradingPublicationStorePort;
use App\Domain\Grading\Exceptions\GradingException;

/**
 * «نشر النتائج للطلاب» (DEC-077, phase 4): checks the section is ready and freezes its current results as a snapshot —
 * each result's id, the period's (or the final) value and maximum. Runs inside the grading command's transaction.
 */
final class GradingPublisher
{
    public function __construct(private readonly GradingPublicationStorePort $store) {}

    /** @return array<string, mixed> */
    public function publish(PublishGradingResultsCommand $c): array
    {
        $classId = $this->store->classOf($c->schoolId, $c->academicYearId, $c->sectionId) ?? throw GradingException::notFound();
        if ($this->store->activePublication($c->schoolId, $c->academicYearId, $c->sectionId, $c->periodId) !== null) {
            throw GradingException::alreadyPublished();
        }
        $results = $this->store->lockCurrentResults($c->schoolId, $c->academicYearId, $c->sectionId);
        if ($results === []
            || $this->store->unfinishedSheets($c->schoolId, $c->academicYearId, $c->sectionId, $c->periodId) > 0
            || $this->store->studentsWithoutResults($c->schoolId, $c->academicYearId, $c->sectionId) > 0
            || $this->store->staleResults($c->schoolId, $c->academicYearId, $c->sectionId) > 0) {
            throw GradingException::publishNotReady();
        }

        $snapshot = [];
        foreach ($results as $r) {
            [$value, $max] = $c->periodId === null ? [$r['final_score'], $r['max_score']] : self::periodScore($r['trace'], $c->periodId);
            if ($c->periodId !== null && $max === null) {
                continue; // the subject's scheme has no such period
            }
            $snapshot[] = [
                'enrollment_id' => $r['enrollment_id'],
                'subject_id' => $r['subject_id'],
                'result_id' => $r['result_id'],
                'version' => $r['result_id'],
                'value' => $value,
                'max' => $max,
                'status' => $c->periodId === null ? $r['status'] : null,
            ];
        }
        if ($snapshot === []) {
            throw GradingException::publishNotReady();
        }
        $fingerprint = hash('sha256', implode('|', array_map(static fn (array $s): string => $s['result_id'].':'.($s['value'] ?? 'null'), $snapshot)));
        $id = $this->store->insert($c->schoolId, $c->academicYearId, $classId, $c->sectionId, $c->periodId, $snapshot, $fingerprint, $c->actorUserId);

        return ['publication_id' => $id, 'students' => count(array_unique(array_column($snapshot, 'enrollment_id'))), 'results' => count($snapshot)];
    }

    /**
     * The period's score from a result's trace (its node of the period item).
     *
     * @return array{0: ?string, 1: ?string} score, maximum (both null when the trace has no such period)
     */
    private static function periodScore(string $trace, int $periodId): array
    {
        $decoded = json_decode($trace, true);
        foreach (is_array($decoded) ? ($decoded['nodes'] ?? []) : [] as $node) {
            if (is_array($node) && (int) ($node['id'] ?? 0) === $periodId) {
                return [isset($node['score']) ? (string) $node['score'] : null, isset($node['max']) ? (string) $node['max'] : '100.00'];
            }
        }

        return [null, null];
    }
}
