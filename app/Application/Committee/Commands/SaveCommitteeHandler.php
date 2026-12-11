<?php

namespace App\Application\Committee\Commands;

use App\Application\Committee\Results\CommitteeResult;
use App\Application\Committee\Results\SaveCommitteeResult;
use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Domain\Committee\Services\CommitteeRules;

/** @implements CommandHandler<SaveCommitteeCommand> */
final class SaveCommitteeHandler implements CommandHandler
{
    public function __construct(private readonly CommitteeWriter $writer) {}

    public function handle(Command $command): CommitteeResult
    {
        if (($replay = $this->writer->replay($command->idempotencyKey, 'SaveCommittee')) !== null) {
            return $replay;
        }
        if (($error = CommitteeRules::committeeError($command->name, $command->kind)) !== null) {
            return SaveCommitteeResult::failure($error);
        }
        if ($command->committeeId !== null && $this->writer->repo->committee($command->schoolId, $command->committeeId) === null) {
            return SaveCommitteeResult::failure('committee.errors.not_found');
        }
        $formed = CommitteeWriter::moment($command->formedOn);
        $fields = [
            'name' => trim($command->name),
            'kind' => $command->kind,
            'decree_no' => trim((string) $command->decreeNo) === '' ? null : trim((string) $command->decreeNo),
            'formed_on' => ($formed ?? new \DateTimeImmutable)->format('Y-m-d'),
            'notes' => trim((string) $command->notes) === '' ? null : trim((string) $command->notes),
            'updated_at' => (new \DateTimeImmutable)->format('Y-m-d H:i:s'),
        ];

        return $this->writer->write((string) $command->idempotencyKey, 'SaveCommittee', 'committee', $command->schoolId, $command->actorId, function () use ($command, $fields): array {
            if ($command->committeeId === null) {
                $id = $this->writer->repo->createCommittee($fields + ['school_id' => $command->schoolId, 'academic_year_id' => $command->academicYearId, 'status' => 1, 'created_by' => $command->actorId]);
            } else {
                $id = $command->committeeId;
                $this->writer->repo->updateCommittee($command->schoolId, $id, $fields);
            }

            return [[$id], 1];
        });
    }
}
