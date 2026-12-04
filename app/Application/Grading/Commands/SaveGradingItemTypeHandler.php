<?php

namespace App\Application\Grading\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Grading\Results\SaveGradingItemTypeResult;
use App\Application\Grading\Support\GradingCommandRunner;
use App\Application\Grading\Support\GradingItemTypeService;

final class SaveGradingItemTypeHandler implements CommandHandler
{
    public const COMMAND_NAME = 'Grading.SaveItemType';

    public function __construct(
        private readonly GradingCommandRunner $runner,
        private readonly GradingItemTypeService $types,
    ) {}

    public function handle(Command $command): SaveGradingItemTypeResult
    {
        assert($command instanceof SaveGradingItemTypeCommand);

        return SaveGradingItemTypeResult::fromPayload($this->runner->run(self::COMMAND_NAME, $command->schoolId, $command->actorUserId, $command->idempotencyKey,
            [$command->category, $command->typeId, $command->name, $command->archive, $command->builtInCode, $command->code],
            fn (): array => $this->types->save($command),
        ));
    }
}
