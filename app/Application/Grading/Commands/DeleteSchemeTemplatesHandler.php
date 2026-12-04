<?php

namespace App\Application\Grading\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Grading\Results\DeleteSchemeTemplatesResult;
use App\Application\Grading\Support\GradingCommandRunner;
use App\Application\Grading\Support\SchemeTemplateService;

final class DeleteSchemeTemplatesHandler implements CommandHandler
{
    public const COMMAND_NAME = 'Grading.DeleteSchemeTemplates';

    public function __construct(
        private readonly GradingCommandRunner $runner,
        private readonly SchemeTemplateService $templates,
    ) {}

    public function handle(Command $command): DeleteSchemeTemplatesResult
    {
        assert($command instanceof DeleteSchemeTemplatesCommand);

        return DeleteSchemeTemplatesResult::fromPayload($this->runner->run(self::COMMAND_NAME, $command->schoolId, $command->actorUserId, $command->idempotencyKey,
            [$command->ids],
            fn (): array => $this->templates->archive($command->schoolId, $command->ids, $command->actorUserId),
        ));
    }
}
