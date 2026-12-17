<?php

namespace App\Application\IdCodes\Contracts;

/** «الأرقام التعريفية» reads — bounded by the school, paginated on the server. */
interface IdCodeReadRepositoryInterface
{
    /** @return list<array<string, mixed>> the school's categories (active first) */
    public function categories(int $schoolId): array;

    /**
     * One page of holders of a kind with their code state and placement (branch / department / class / section of
     * the year: a student's enrollment, a teacher's teaching assignments; none for duties).
     *
     * @param  array{year?: int|null, branch?: list<int>, department?: list<int>, class?: list<int>, section?: list<int>}  $placement
     * @return array{rows: list<array<string, mixed>>, total: int, counts: array<string, int>}
     */
    public function holders(int $schoolId, int $kind, string $state, string $search, int $page, int $perPage, string $today, array $placement = []): array;

    /** @return list<array{type: string, id: int, name: string}> people a duty may be given to */
    public function people(int $schoolId): array;

    /** @return list<array<string, mixed>> a holder's codes, newest first */
    public function history(int $schoolId, int $kind, int $holderId): array;
}
