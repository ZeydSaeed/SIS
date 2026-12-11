<?php

namespace App\Application\Committee\Commands;

use App\Application\Committee\Results\CommitteeResult;
use App\Application\Committee\Results\RecordSheetAuditsResult;
use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Domain\Committee\Services\CommitteeRules;

/**
 * The committee's verdict on gradebook sheets (append-only). It does not change a sheet's state: approving and
 * returning stay with «نظام الدرجات» (its own checks and history).
 *
 * @implements CommandHandler<RecordSheetAuditsCommand>
 */
final class RecordSheetAuditsHandler implements CommandHandler
{
    public function __construct(private readonly CommitteeWriter $writer) {}

    public function handle(Command $command): CommitteeResult
    {
        if (($replay = $this->writer->replay($command->idempotencyKey, 'RecordSheetAudits')) !== null) {
            return $replay;
        }
        if (($error = CommitteeRules::auditError($command->verdict, $command->note)) !== null) {
            return RecordSheetAuditsResult::failure($error);
        }
        $sheets = CommitteeWriter::ids($command->sheetIds, 300);
        if ($sheets === [] || ! $this->writer->repo->sheetsInSchool($command->schoolId, $sheets)) {
            return RecordSheetAuditsResult::failure('committee.errors.sheet_not_found');
        }
        if ($command->committeeId !== null && $this->writer->repo->committee($command->schoolId, $command->committeeId) === null) {
            return RecordSheetAuditsResult::failure('committee.errors.not_found');
        }
        $note = trim((string) $command->note) === '' ? null : trim((string) $command->note);

        return $this->writer->write((string) $command->idempotencyKey, 'RecordSheetAudits', 'audit', $command->schoolId, $command->actorId, function () use ($command, $sheets, $note): array {
            foreach ($sheets as $sheetId) {
                $this->writer->repo->addAudit($command->schoolId, $sheetId, $command->committeeId, $command->verdict, $note, $command->actorId);
            }

            return [$sheets, count($sheets)];
        });
    }
}
