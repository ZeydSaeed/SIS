<?php

namespace App\Application\Grading\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Grading\Contracts\GradingAuthorityPort;
use App\Application\Grading\Contracts\GradingSettingsStorePort;
use App\Application\Grading\Results\SaveGradingFormatResult;
use App\Application\Grading\Support\GradingCommandRunner;
use App\Domain\Grading\Exceptions\GradingException;
use App\Domain\Grading\ValueObjects\GradingAbility;

final class SaveGradingFormatHandler implements CommandHandler
{
    public const COMMAND_NAME = 'Grading.SaveFormat';

    private const COLORS = ['red', 'orange', 'yellow', 'lime', 'green', 'teal', 'blue', 'steel'];

    public function __construct(
        private readonly GradingCommandRunner $runner,
        private readonly GradingSettingsStorePort $settings,
        private readonly GradingAuthorityPort $authority,
    ) {}

    public function handle(Command $command): SaveGradingFormatResult
    {
        assert($command instanceof SaveGradingFormatCommand);

        return SaveGradingFormatResult::fromPayload($this->runner->run(self::COMMAND_NAME, $command->schoolId, $command->actorUserId, $command->idempotencyKey,
            [$command->academicYearId, $command->format],
            function () use ($command): array {
                if (! $this->authority->allows($command->actorUserId, $command->schoolId, GradingAbility::Configure)) {
                    throw GradingException::forbidden();
                }
                $rules = [];
                foreach (array_slice((array) ($command->format['rules'] ?? []), 0, 12) as $r) {
                    $from = (float) ($r['from'] ?? -1);
                    $to = (float) ($r['to'] ?? -1);
                    if ($from < 0 || $to > 100 || $from > $to || ! in_array($r['color'] ?? '', self::COLORS, true)) {
                        throw GradingException::invalidInput();
                    }
                    $rules[] = ['from' => $from, 'to' => $to, 'color' => (string) $r['color'], 'bold' => (bool) ($r['bold'] ?? false)];
                }

                return ['version' => $this->settings->put($command->schoolId, $command->academicYearId, 'format', ['enabled' => (bool) ($command->format['enabled'] ?? true), 'rules' => $rules], $command->actorUserId)];
            },
        ));
    }
}
