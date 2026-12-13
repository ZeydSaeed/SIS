<?php

namespace App\Application\Academic\Support;

use App\Application\Academic\Commands\SaveAcademicTermsCommand;
use App\Application\Academic\Commands\SaveAcademicTermsHandler;
use App\Application\Contracts\IdempotencyStore;
use App\Domain\Academic\Exceptions\AcademicTermException;
use App\Domain\Academic\Repositories\TermRepositoryInterface;

/** Writes a year's checked term list: changes, additions, and stops of unused terms left out (never deletes). */
final class AcademicTermsWriter
{
    public function __construct(
        private readonly TermRepositoryInterface $terms,
        private readonly IdempotencyStore $idempotency,
    ) {}

    /**
     * @param  list<array{id: ?int, code: string, name: string, order: int, start: string, end: string}>  $rows
     * @return array{added: int, changed: int, stopped: int}
     */
    public function apply(SaveAcademicTermsCommand $command, array $rows): array
    {
        $payload = $this->sync($command->academicYearId, $rows);
        $this->idempotency->store($command->idempotencyKey, SaveAcademicTermsHandler::COMMAND_NAME, $payload);

        return $payload;
    }

    /**
     * The year's term list as given (also used by «السنوات الدراسية»): changes, additions, stops of unused terms.
     *
     * @param  list<array{id: ?int, code: string, name: string, order: int, start: string, end: string}>  $rows
     * @return array{added: int, changed: int, stopped: int}
     */
    public function sync(int $academicYearId, array $rows): array
    {
        $current = [];
        foreach ($this->terms->listAll($academicYearId) as $t) {
            $current[$t->id] = $t;
        }
        $listed = array_filter(array_map(static fn (array $r): ?int => $r['id'], $rows));
        foreach ($listed as $id) {
            if (! isset($current[$id])) {
                throw AcademicTermException::invalid();
            }
        }

        $stopped = 0;
        foreach ($current as $id => $t) {
            if ($t->status === 1 && ! in_array($id, $listed, true)) {
                if ($this->terms->usage($id) > 0) {
                    throw AcademicTermException::inUse();
                }
                $this->terms->stop($id, 'X'.$id);
                $stopped++;
            }
        }
        // Codes move out of the way first, so two terms may swap codes in one save.
        foreach ($listed as $id) {
            $this->terms->park($id);
        }
        $added = 0;
        $changed = 0;
        foreach ($rows as $r) {
            if ($r['id'] === null) {
                $this->terms->insert($academicYearId, $r['code'], $r['name'], $r['order'], $r['start'], $r['end']);
                $added++;
            } else {
                $this->terms->update($r['id'], $r['code'], $r['name'], $r['order'], $r['start'], $r['end']);
                $changed++;
            }
        }

        return ['added' => $added, 'changed' => $changed, 'stopped' => $stopped];
    }
}
