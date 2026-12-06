<?php

namespace App\Application\Grading\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Grading\Contracts\GradingAuthorityPort;
use App\Application\Grading\Results\PublishGradingResultsResult;
use App\Application\Grading\Support\GradingCommandRunner;
use App\Application\Grading\Support\GradingPublisher;
use App\Domain\Grading\Exceptions\GradingException;
use App\Domain\Grading\ValueObjects\GradingAbility;

/**
 * «نشر النتائج للطلاب» (DEC-077, phase 4; DEC-002 / DEC-003: publishing is its own step and right). Only when every
 * gradebook sheet of the section (of the period) is approved or locked, every active student has a current result,
 * and no result predates a later change of its marks. The snapshot keeps each result's id and value as published; the
 * students see a value only while that result is still the current one (GradingPublisher).
 *
 * @implements CommandHandler<PublishGradingResultsCommand>
 */
final class PublishGradingResultsHandler implements CommandHandler
{
    public const COMMAND_NAME = 'Grading.PublishResults';

    public function __construct(
        private readonly GradingCommandRunner $runner,
        private readonly GradingAuthorityPort $authority,
        private readonly GradingPublisher $publisher,
    ) {}

    public function handle(Command $command): PublishGradingResultsResult
    {
        if (! $this->authority->allows($command->actorUserId, $command->schoolId, GradingAbility::Publish)) {
            throw GradingException::forbidden();
        }

        return PublishGradingResultsResult::fromPayload($this->runner->run(self::COMMAND_NAME, $command->schoolId, $command->actorUserId, $command->idempotencyKey,
            ['academic_year_id' => $command->academicYearId, 'section_id' => $command->sectionId, 'period_id' => $command->periodId],
            fn (): array => $this->publisher->publish($command),
        ));
    }
}
