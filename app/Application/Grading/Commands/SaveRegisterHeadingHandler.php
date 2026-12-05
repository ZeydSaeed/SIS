<?php

namespace App\Application\Grading\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Grading\Contracts\GradingAuthorityPort;
use App\Application\Grading\Contracts\GradingSettingsStorePort;
use App\Application\Grading\Results\SaveRegisterHeadingResult;
use App\Application\Grading\Support\GradingCommandRunner;
use App\Application\Grading\Support\RegisterHeadingTemplate;
use App\Domain\Grading\Exceptions\GradingException;
use App\Domain\Grading\ValueObjects\GradingAbility;

final class SaveRegisterHeadingHandler implements CommandHandler
{
    public const COMMAND_NAME = 'Grading.SaveRegisterHeading';

    public const KEY = 'register_heading';

    public function __construct(
        private readonly GradingCommandRunner $runner,
        private readonly GradingSettingsStorePort $settings,
        private readonly GradingAuthorityPort $authority,
    ) {}

    public function handle(Command $command): SaveRegisterHeadingResult
    {
        assert($command instanceof SaveRegisterHeadingCommand);

        return SaveRegisterHeadingResult::fromPayload($this->runner->run(self::COMMAND_NAME, $command->schoolId, $command->actorUserId, $command->idempotencyKey,
            [$command->academicYearId, $command->template],
            function () use ($command): array {
                if (! $this->authority->allows($command->actorUserId, $command->schoolId, GradingAbility::Configure)) {
                    throw GradingException::forbidden();
                }

                return ['version' => $this->settings->put($command->schoolId, $command->academicYearId, self::KEY, RegisterHeadingTemplate::normalize($command->template), $command->actorUserId)];
            },
        ));
    }
}
