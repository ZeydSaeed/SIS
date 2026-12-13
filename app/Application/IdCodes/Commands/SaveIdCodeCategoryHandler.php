<?php

namespace App\Application\IdCodes\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Contracts\IdempotencyStore;
use App\Application\Contracts\UnitOfWork;
use App\Application\IdCodes\Results\SaveIdCodeCategoryResult;
use App\Domain\IdCodes\Repositories\IdCodeRepositoryInterface;
use App\Domain\IdCodes\Services\IdCodeCategoryRules;
use App\Domain\IdCodes\ValueObjects\IdCodeKind;
use App\Domain\IdCodes\ValueObjects\ValidityMode;
use DomainException;

/** Adds or changes a category; one active category per letter, one for the students and one for the teachers. */
final class SaveIdCodeCategoryHandler implements CommandHandler
{
    public const COMMAND_NAME = 'IdCodes.SaveCategory';

    public function __construct(
        private readonly UnitOfWork $unitOfWork,
        private readonly IdempotencyStore $idempotency,
        private readonly IdCodeRepositoryInterface $codes,
    ) {}

    public function handle(Command $command): SaveIdCodeCategoryResult
    {
        assert($command instanceof SaveIdCodeCategoryCommand);
        $key = trim($command->idempotencyKey);
        if ($key === '') {
            throw new DomainException('Idempotency key is required for SaveIdCodeCategory.');
        }
        $cached = $this->idempotency->find($key, self::COMMAND_NAME);
        if ($cached !== null) {
            return SaveIdCodeCategoryResult::fromIdempotency($cached);
        }

        $existing = $command->categoryId !== null ? $this->codes->category($command->schoolId, $command->categoryId) : null;
        if ($command->categoryId !== null && $existing === null) {
            return SaveIdCodeCategoryResult::failure('idcodes.category_unknown');
        }
        $kind = $existing['kind'] ?? $command->kind;
        $name = trim($command->name);
        $prefix = strtoupper(trim($command->prefix));
        $value = ValidityMode::tryFrom($command->validityMode)?->takesValue() ? $command->validityValue : null;
        $error = IdCodeCategoryRules::rejection($kind, $name, $prefix, $command->validityMode, $value, $command->renewOnPromotion)
            ?? $this->clash($command, $kind, $prefix);
        if ($error !== null) {
            return SaveIdCodeCategoryResult::failure($error);
        }

        return $this->unitOfWork->transaction(function () use ($command, $kind, $name, $prefix, $value, $key): SaveIdCodeCategoryResult {
            $id = $this->codes->saveCategory($command->schoolId, $command->categoryId, [
                'kind' => $kind,
                'name' => $name,
                'prefix' => $prefix,
                'role_code' => $command->roleCode !== null && trim($command->roleCode) !== '' ? trim($command->roleCode) : null,
                'validity_mode' => $command->validityMode,
                'validity_value' => $value,
                'renew_on_promotion' => $command->renewOnPromotion,
                'status' => $command->active ? 1 : 2,
            ], $command->actorId);
            $result = SaveIdCodeCategoryResult::success(id: $id);
            $this->idempotency->store($key, self::COMMAND_NAME, $result->toCache());

            return $result;
        });
    }

    private function clash(SaveIdCodeCategoryCommand $command, int $kind, string $prefix): ?string
    {
        if (! $command->active) {
            return null;
        }
        if ($this->codes->prefixTaken($command->schoolId, $prefix, $command->categoryId)) {
            return 'idcodes.prefix_taken';
        }
        $fixed = IdCodeKind::from($kind);

        return $fixed !== IdCodeKind::Duty && $this->codes->kindTaken($command->schoolId, $fixed, $command->categoryId)
            ? 'idcodes.kind_taken'
            : null;
    }
}
