<?php

namespace App\Application\Grading\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Grading\Results\CreateSchemeFromTemplateResult;
use App\Application\Grading\Support\GradingCommandRunner;
use App\Application\Grading\Support\SchemeTemplateService;

final class CreateSchemeFromTemplateHandler implements CommandHandler
{
    public const COMMAND_NAME = 'Grading.CreateSchemeFromTemplate';

    public function __construct(
        private readonly GradingCommandRunner $runner,
        private readonly SchemeTemplateService $templates,
    ) {}

    public function handle(Command $command): CreateSchemeFromTemplateResult
    {
        assert($command instanceof CreateSchemeFromTemplateCommand);

        return CreateSchemeFromTemplateResult::fromPayload($this->runner->run(self::COMMAND_NAME, $command->schoolId, $command->actorUserId, $command->idempotencyKey,
            [$command->academicYearId, $command->templateId, $command->code, $command->name],
            fn (): array => $this->templates->createScheme($command->schoolId, $command->academicYearId, $command->templateId, $command->code, $command->name, $command->actorUserId),
        ));
    }
}
