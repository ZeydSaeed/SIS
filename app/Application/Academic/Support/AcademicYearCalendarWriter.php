<?php

namespace App\Application\Academic\Support;

use App\Application\Academic\Commands\SaveAcademicYearCommand;
use App\Domain\Academic\Exceptions\AcademicTermException;
use App\Domain\Academic\Repositories\AcademicYearRepositoryInterface;
use App\Domain\Academic\Repositories\HolidayRepositoryInterface;
use App\Domain\Academic\Repositories\YearEventRepositoryInterface;
use App\Domain\Academic\ValueObjects\AcademicYearStatus;

/** Writes a year and its checked calendar inside the handler's transaction (never deletes a term — stops it). */
final class AcademicYearCalendarWriter
{
    public function __construct(
        private readonly AcademicYearRepositoryInterface $years,
        private readonly AcademicTermsWriter $terms,
        private readonly HolidayRepositoryInterface $holidays,
        private readonly YearEventRepositoryInterface $events,
    ) {}

    /**
     * @param  list<array{id: ?int, code: string, name: string, order: int, start: string, end: string}>  $terms  checked
     * @return int the year id
     */
    public function write(SaveAcademicYearCommand $command, string $code, string $name, array $terms): int
    {
        // The calendar is written while the year is open; a closing state is set last (the lock trigger refuses
        // writes into a closed / archived year), a reopening one first.
        $locking = AcademicYearStatus::from($command->status)->locked();
        if ($command->academicYearId === null) {
            $id = $this->years->insert($code, $name, $command->startDate, $command->endDate, false, $locking ? AcademicYearStatus::Draft->value : $command->status);
        } else {
            $id = $command->academicYearId;
            $this->years->update($id, $name, $command->startDate, $command->endDate);
            if (! $locking) {
                $this->years->setStatus($id, $command->status);
            }
        }
        $this->terms->sync($id, $terms);
        $this->syncBreaks($id, $command->breaks);
        $this->syncEvents($id, $command->events);
        if ($locking) {
            $this->years->setStatus($id, $command->status);
        }
        // The first year of an empty system becomes the current one when it is active.
        $first = $command->academicYearId === null && $command->status === AcademicYearStatus::Active->value && count($this->years->listAll()) === 1;
        if ($command->makeCurrent || $first) {
            $this->years->makeCurrent($id);
        }

        return $id;
    }

    /** @param  list<array{id: ?int, name: string, type: int, start: string, end: string}>  $rows */
    private function syncBreaks(int $yearId, array $rows): void
    {
        $at = (new \DateTimeImmutable)->format('Y-m-d H:i:s');
        $current = array_map(static fn ($h): int => $h->id, $this->holidays->listGlobal($yearId));
        $kept = $this->keptIds($rows, $current);
        foreach (array_diff($current, $kept) as $id) {
            $this->holidays->deleteGlobal($yearId, $id);
        }
        foreach ($rows as $r) {
            $name = trim($r['name']);
            $r['id'] === null
                ? $this->holidays->createGlobal($yearId, $name, $r['start'], $r['end'], $r['type'], $at)
                : $this->holidays->update($r['id'], $name, $r['start'], $r['end'], $r['type'], $at);
        }
    }

    /** @param  list<array{id: ?int, name: string, type: int, start: string, end: string}>  $rows */
    private function syncEvents(int $yearId, array $rows): void
    {
        $current = array_map(static fn ($e): int => $e->id, $this->events->listForYear($yearId));
        $kept = $this->keptIds($rows, $current);
        foreach (array_diff($current, $kept) as $id) {
            $this->events->delete($id);
        }
        foreach ($rows as $r) {
            $name = trim($r['name']);
            $r['id'] === null
                ? $this->events->insert($yearId, $r['type'], $name, $r['start'], $r['end'])
                : $this->events->update($r['id'], $r['type'], $name, $r['start'], $r['end']);
        }
    }

    /**
     * The ids the list keeps — each must be one of the year's own rows.
     *
     * @param  list<array{id: ?int}>  $rows
     * @param  list<int>  $current
     * @return list<int>
     */
    private function keptIds(array $rows, array $current): array
    {
        $kept = array_values(array_filter(array_map(static fn (array $r): ?int => $r['id'], $rows)));
        foreach ($kept as $id) {
            if (! in_array($id, $current, true)) {
                throw AcademicTermException::invalid();
            }
        }

        return $kept;
    }
}
