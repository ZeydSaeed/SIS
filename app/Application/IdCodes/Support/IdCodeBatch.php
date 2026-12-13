<?php

namespace App\Application\IdCodes\Support;

use App\Application\Contracts\UnitOfWork;
use App\Application\IdCodes\Commands\IssueIdCodesCommand;
use App\Domain\IdCodes\Repositories\IdCodeRepositoryInterface;
use App\Domain\IdCodes\ValueObjects\IdCodeKind;

/**
 * The checks of an issue request, and its run: CHUNK holders per transaction, so a long run never holds every lock.
 */
final class IdCodeBatch
{
    private const CHUNK = 200;

    public function __construct(
        private readonly UnitOfWork $unitOfWork,
        private readonly IdCodeRepositoryInterface $codes,
        private readonly IdCodeIssuer $issuer,
    ) {}

    /**
     * The category every holder of the run takes (null for duties: each takes its duty's), or the error.
     *
     * @return array{error: ?string, category: ?array{id: int, prefix: string, validity_mode: int, validity_value: ?int}}
     */
    public function check(IssueIdCodesCommand $command, ?IdCodeKind $kind): array
    {
        $error = match (true) {
            $kind === null, ! in_array($command->target, IssueIdCodesCommand::TARGETS, true) => 'idcodes.target_invalid',
            $command->target === 'selected' && $command->ids === [] => 'idcodes.nothing_selected',
            default => null,
        };
        if ($error !== null || $kind === IdCodeKind::Duty) {
            return ['error' => $error, 'category' => null];
        }
        $category = $this->codes->activeCategoryForKind($command->schoolId, $kind);

        return ['error' => $category === null ? 'idcodes.category_missing' : null, 'category' => $category];
    }

    /**
     * @param  list<int>  $holders
     * @param  array{id: int, prefix: string, validity_mode: int, validity_value: ?int}|null  $category
     * @return array{issued: int, last: ?string}
     */
    public function run(IssueIdCodesCommand $command, IdCodeKind $kind, array $holders, ?array $category, \DateTimeImmutable $now): array
    {
        $issued = 0;
        $last = null;
        foreach (array_chunk($holders, self::CHUNK) as $chunk) {
            $this->unitOfWork->transaction(function () use ($chunk, $command, $kind, $category, $now, &$issued, &$last): void {
                foreach ($chunk as $holderId) {
                    $code = $this->issuer->issue($command->schoolId, $kind, $holderId, $category, $command->academicYearId, $command->actorId, $now);
                    if ($code !== null) {
                        $issued++;
                        $last = $code;
                    }
                }
            });
        }

        return ['issued' => $issued, 'last' => $last];
    }
}
