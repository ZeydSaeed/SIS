<?php

namespace App\Application\Results\Support;

use App\Application\Contracts\IdempotencyStore;
use App\Application\Contracts\UnitOfWork;
use App\Application\Results\Commands\SaveResultsPageSettingsCommand;
use App\Application\Results\Contracts\ResultsPageSettingsRepositoryInterface;
use App\Application\Results\Contracts\ResultsSettingsAuthorityPort;
use App\Domain\Results\Exceptions\ResultsPageSettingsException;
use App\Domain\Results\Services\ResultsPageSettingsRules;

/**
 * Saves one page's settings: results.finalize, idempotent, optimistic version (no silent overwrite of someone else's
 * save), and every saved version kept in the history.
 */
final class ResultsPageSettingsWriter
{
    public function __construct(
        private readonly ResultsPageSettingsRepositoryInterface $settings,
        private readonly ResultsSettingsAuthorityPort $authority,
        private readonly UnitOfWork $unitOfWork,
        private readonly IdempotencyStore $idempotency,
    ) {}

    /** @return array{version: int, replayed: bool} */
    public function save(SaveResultsPageSettingsCommand $c, string $commandName): array
    {
        if (trim($c->idempotencyKey) === '') {
            throw ResultsPageSettingsException::keyRequired();
        }
        if (! $this->authority->mayChange($c->actorUserId, $c->schoolId)) {
            throw ResultsPageSettingsException::forbidden();
        }
        $page = ResultsPageSettingsRules::page($c->page);
        $values = ResultsPageSettingsRules::settings($c->settings);

        return $this->unitOfWork->transaction(function () use ($c, $page, $values, $commandName): array {
            $cached = $this->idempotency->find($c->idempotencyKey, $commandName);
            if ($cached !== null) {
                return ['version' => (int) ($cached['version'] ?? 0), 'replayed' => true];
            }
            $row = $this->settings->find($c->schoolId, $c->academicYearId, $page, true);
            if ($row !== null && $c->expectedVersion !== null && $c->expectedVersion !== $row['version']) {
                throw ResultsPageSettingsException::stale();
            }
            if ($row === null) {
                $id = $this->settings->insert($c->schoolId, $c->academicYearId, $page, $values, $c->actorUserId);
                $version = 1;
            } else {
                $id = $row['id'];
                $version = $row['version'] + 1;
                $this->settings->update($id, $values, $version, $c->actorUserId);
            }
            $this->settings->addEvent($id, $c->schoolId, $page, $version, $values, $c->actorUserId);
            $this->idempotency->store($c->idempotencyKey, $commandName, ['version' => $version, 'school_id' => $c->schoolId]);

            return ['version' => $version, 'replayed' => false];
        });
    }
}
