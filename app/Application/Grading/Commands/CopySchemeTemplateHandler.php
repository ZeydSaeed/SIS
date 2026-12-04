<?php

namespace App\Application\Grading\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Grading\Results\CopySchemeTemplateResult;
use App\Application\Grading\Support\GradingCommandRunner;
use App\Application\Grading\Support\SchemeTemplateService;

final class CopySchemeTemplateHandler implements CommandHandler
{
    public const COMMAND_NAME = 'Grading.CopySchemeTemplate';

    public function __construct(
        private readonly GradingCommandRunner $runner,
        private readonly SchemeTemplateService $templates,
    ) {}

    public function handle(Command $command): CopySchemeTemplateResult
    {
        assert($command instanceof CopySchemeTemplateCommand);

        return CopySchemeTemplateResult::fromPayload($this->runner->run(self::COMMAND_NAME, $command->schoolId, $command->actorUserId, $command->idempotencyKey,
            [$command->templateId, $command->copies],
            fn (): array => $this->templates->copy($command->schoolId, $command->templateId, $command->copies, $command->actorUserId),
        ));
    }
}
