<?php

namespace App\Application\IdCodes\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Contracts\IdempotencyStore;
use App\Application\Contracts\UnitOfWork;
use App\Application\IdCodes\Results\AddStaffDutyResult;
use App\Application\IdCodes\Support\IdCodeIssuer;
use App\Domain\IdCodes\Repositories\IdCodeRepositoryInterface;
use App\Domain\IdCodes\ValueObjects\IdCodeKind;
use DomainException;

/** Records a duty (and, when asked, its code). A person holds a duty category once at a time. */
final class AddStaffDutyHandler implements CommandHandler
{
    public const COMMAND_NAME = 'IdCodes.AddDuty';

    private const MAX_TITLE = 150;

    public function __construct(
        private readonly UnitOfWork $unitOfWork,
        private readonly IdempotencyStore $idempotency,
        private readonly IdCodeRepositoryInterface $codes,
        private readonly IdCodeIssuer $issuer,
    ) {}

    public function handle(Command $command): AddStaffDutyResult
    {
        assert($command instanceof AddStaffDutyCommand);
        $key = trim($command->idempotencyKey);
        if ($key === '') {
            throw new DomainException('Idempotency key is required for AddStaffDuty.');
        }
        $cached = $this->idempotency->find($key, self::COMMAND_NAME);
        if ($cached !== null) {
            return AddStaffDutyResult::fromIdempotency($cached);
        }
        $error = $this->rejection($command);
        if ($error !== null) {
            return AddStaffDutyResult::failure($error);
        }
        $title = $command->title !== null && trim($command->title) !== '' ? mb_substr(trim($command->title), 0, self::MAX_TITLE) : null;

        return $this->unitOfWork->transaction(function () use ($command, $title, $key): AddStaffDutyResult {
            $id = $this->codes->addDuty([
                'school_id' => $command->schoolId,
                'category_id' => $command->categoryId,
                'assigned_year_id' => $command->academicYearId,
                'teacher_id' => $command->personType === 'teacher' ? $command->personId : null,
                'user_id' => $command->personType === 'user' ? $command->personId : null,
                'employee_id' => $command->personType === 'employee' ? $command->personId : null,
                'title' => $title,
                'effective_from' => $command->effectiveFrom,
                'created_by' => $command->actorId,
            ]);
            $code = $command->issueCode
                ? $this->issuer->issue($command->schoolId, IdCodeKind::Duty, $id, null, $command->academicYearId, $command->actorId, new \DateTimeImmutable)
                : null;
            $result = AddStaffDutyResult::success($code !== null ? 1 : 0, $code, $id);
            $this->idempotency->store($key, self::COMMAND_NAME, $result->toCache());

            return $result;
        });
    }

    private function rejection(AddStaffDutyCommand $command): ?string
    {
        $category = $this->codes->category($command->schoolId, $command->categoryId);

        return match (true) {
            $category === null || $category['kind'] !== IdCodeKind::Duty->value || $category['status'] !== 1 => 'idcodes.duty_category_invalid',
            ! in_array($command->personType, AddStaffDutyCommand::PERSON_TYPES, true),
            ! $this->codes->personInSchool($command->schoolId, $command->personType, $command->personId) => 'idcodes.person_invalid',
            \DateTimeImmutable::createFromFormat('!Y-m-d', $command->effectiveFrom) === false => 'idcodes.date_invalid',
            $this->codes->openDutyExists($command->categoryId, $command->personType, $command->personId) => 'idcodes.duty_exists',
            default => null,
        };
    }
}
