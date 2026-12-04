<?php

namespace App\Application\Grading\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Grading\Results\SaveSchemeTemplateResult;
use App\Application\Grading\Support\GradingCommandRunner;
use App\Application\Grading\Support\SchemeTemplateService;

final class SaveSchemeTemplateHandler implements CommandHandler
{
    public const COMMAND_NAME = 'Grading.SaveSchemeTemplate';

    public function __construct(
        private readonly GradingCommandRunner $runner,
        private readonly SchemeTemplateService $templates,
    ) {}

    public function handle(Command $command): SaveSchemeTemplateResult
    {
        assert($command instanceof SaveSchemeTemplateCommand);

        return SaveSchemeTemplateResult::fromPayload($this->runner->run(self::COMMAND_NAME, $command->schoolId, $command->actorUserId, $command->idempotencyKey,
            [$command->planId, $command->templateId, $command->name, $command->description, $command->tree, $command->settings],
            fn (): array => $this->templates->saveFromPlan($command->schoolId, $command->planId, $command->templateId, $command->name, $command->description, $command->actorUserId, $command->tree, $command->settings),
        ));
    }
}
