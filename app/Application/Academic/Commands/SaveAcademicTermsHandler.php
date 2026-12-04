<?php

namespace App\Application\Academic\Commands;

use App\Application\Academic\Results\SaveAcademicTermsResult;
use App\Application\Academic\Support\AcademicTermsWriter;
use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Contracts\IdempotencyStore;
use App\Application\Contracts\UnitOfWork;
use App\Domain\Academic\Exceptions\AcademicTermException;
use App\Domain\Academic\Repositories\AcademicYearRepositoryInterface;
use App\Domain\Academic\Services\TermPlanRules;

final class SaveAcademicTermsHandler implements CommandHandler
{
    public const COMMAND_NAME = 'Academic.SaveAcademicTerms';

    public function __construct(
        private readonly UnitOfWork $unitOfWork,
        private readonly IdempotencyStore $idempotency,
        private readonly AcademicYearRepositoryInterface $years,
        private readonly AcademicTermsWriter $writer,
    ) {}

    public function handle(Command $command): SaveAcademicTermsResult
    {
        assert($command instanceof SaveAcademicTermsCommand);
        $cached = $this->idempotency->find($command->idempotencyKey, self::COMMAND_NAME);
        if ($cached !== null) {
            return SaveAcademicTermsResult::success((int) $cached['added'], (int) $cached['changed'], (int) $cached['stopped'], true);
        }
        $year = $this->years->findById($command->academicYearId) ?? throw AcademicTermException::invalid();
        $rows = TermPlanRules::check($command->terms, $year->startDate, $year->endDate);

        $out = $this->unitOfWork->transaction(fn (): array => $this->writer->apply($command, $rows));

        return SaveAcademicTermsResult::success($out['added'], $out['changed'], $out['stopped']);
    }
}
