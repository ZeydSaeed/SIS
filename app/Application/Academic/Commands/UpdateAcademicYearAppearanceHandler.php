<?php

namespace App\Application\Academic\Commands;

use App\Application\Academic\Results\UpdateAcademicYearAppearanceResult;
use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Contracts\IdempotencyStore;
use App\Application\Contracts\OutboxRepository;
use App\Application\Contracts\UnitOfWork;
use App\Domain\Academic\Events\AcademicYearChanged;
use App\Domain\Academic\Repositories\AcademicYearRepositoryInterface;
use App\Domain\Academic\Services\AcademicYearGuard;
use DomainException;

final class UpdateAcademicYearAppearanceHandler implements CommandHandler
{
    public const COMMAND_NAME = 'Academic.UpdateAcademicYearAppearance';

    public function __construct(
        private readonly UnitOfWork $unitOfWork,
        private readonly IdempotencyStore $idempotency,
        private readonly OutboxRepository $outbox,
        private readonly AcademicYearRepositoryInterface $years,
        private readonly AcademicYearGuard $guard,
    ) {}

    public function handle(Command $command): UpdateAcademicYearAppearanceResult
    {
        assert($command instanceof UpdateAcademicYearAppearanceCommand);
        $key = trim($command->idempotencyKey);
        if ($key === '') {
            throw new DomainException('Idempotency key is required for UpdateAcademicYearAppearance.');
        }
        $cached = $this->idempotency->find($key, self::COMMAND_NAME);
        if ($cached !== null) {
            return UpdateAcademicYearAppearanceResult::fromIdempotency((int) $cached['id']);
        }
        $abbreviation = AcademicYearGuard::abbreviation($command->abbreviation);
        $ids = array_values(array_unique($command->academicYearIds));
        $error = $this->guard->appearanceRejection($ids, $abbreviation, $command->colorHue);
        if ($error !== null) {
            return UpdateAcademicYearAppearanceResult::failure($error);
        }

        $this->unitOfWork->transaction(function () use ($ids, $abbreviation, $command, $key): void {
            foreach ($ids as $id) {
                $this->years->setAppearance($id, $abbreviation, $command->colorHue);
                $this->outbox->stage(new AcademicYearChanged($id, 'appearance', new \DateTimeImmutable));
            }
            $this->idempotency->store($key, self::COMMAND_NAME, ['id' => $ids[0]]);
        });

        return UpdateAcademicYearAppearanceResult::success($ids[0]);
    }
}
