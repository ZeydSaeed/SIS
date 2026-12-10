<?php

namespace App\Infrastructure\Committee;

use App\Database\SchemaHelper;
use App\Domain\Committee\Repositories\CommitteeRepositoryInterface;
use Illuminate\Support\Facades\DB;

final class DbCommitteeRepository implements CommitteeRepositoryInterface
{
    private static function t(string $table): string
    {
        return SchemaHelper::qualified('grading', $table);
    }

    public function committee(int $schoolId, int $committeeId): ?array
    {
        $row = DB::table(self::t('committees'))->where('school_id', $schoolId)->where('id', $committeeId)->first(['id', 'academic_year_id', 'status']);

        return $row === null ? null : ['id' => (int) $row->id, 'academic_year_id' => (int) $row->academic_year_id, 'status' => (int) $row->status];
    }

    public function createCommittee(array $fields): int
    {
        return (int) DB::table(self::t('committees'))->insertGetId($fields);
    }

    public function updateCommittee(int $schoolId, int $committeeId, array $fields): void
    {
        DB::table(self::t('committees'))->where('school_id', $schoolId)->where('id', $committeeId)->update($fields);
    }

    public function setCommitteesStatus(int $schoolId, array $ids, int $status): int
    {
        return DB::table(self::t('committees'))->where('school_id', $schoolId)->whereIn('id', $ids)->where('status', '!=', $status)->update(['status' => $status, 'updated_at' => now()]);
    }

    public function teachersInSchool(int $schoolId, array $teacherIds): bool
    {
        $found = DB::table(SchemaHelper::qualified('teachers', 'teacher_schools'))
            ->where('school_id', $schoolId)
            ->whereIn('teacher_id', $teacherIds)
            ->distinct()
            ->count('teacher_id');

        return $found === count(array_unique($teacherIds));
    }

    public function activeMemberTeachers(int $committeeId): array
    {
        return DB::table(self::t('committee_members'))->where('committee_id', $committeeId)->whereNull('effective_to')->whereNotNull('teacher_id')
            ->pluck('teacher_id')->map(static fn ($id): int => (int) $id)->pipe(static fn ($c): array => array_values($c->all()));
    }

    public function addMember(int $schoolId, int $committeeId, int $teacherId, int $role, string $from, int $actorId): void
    {
        $userId = DB::table(SchemaHelper::qualified('teachers', 'teachers'))->where('id', $teacherId)->value('user_id');
        DB::table(self::t('committee_members'))->insert([
            'school_id' => $schoolId, 'committee_id' => $committeeId, 'teacher_id' => $teacherId, 'user_id' => $userId,
            'role' => $role, 'effective_from' => $from, 'created_by' => $actorId,
        ]);
    }

    public function endMembers(int $schoolId, int $committeeId, array $memberIds, string $to, int $actorId): int
    {
        return DB::table(self::t('committee_members'))->where('school_id', $schoolId)->where('committee_id', $committeeId)
            ->whereIn('id', $memberIds)->whereNull('effective_to')->update(['effective_to' => $to, 'ended_by' => $actorId]);
    }

    public function deadline(int $schoolId, int $deadlineId): ?array
    {
        $row = DB::table(self::t('entry_deadlines'))->where('school_id', $schoolId)->where('id', $deadlineId)->first(['id', 'academic_year_id', 'closes_at', 'status']);

        return $row === null ? null : [
            'id' => (int) $row->id,
            'academic_year_id' => (int) $row->academic_year_id,
            'closes_at' => new \DateTimeImmutable((string) $row->closes_at),
            'status' => (int) $row->status,
        ];
    }

    public function createDeadline(array $fields): int
    {
        return (int) DB::table(self::t('entry_deadlines'))->insertGetId($fields);
    }

    public function updateDeadline(int $schoolId, int $deadlineId, array $fields): void
    {
        DB::table(self::t('entry_deadlines'))->where('school_id', $schoolId)->where('id', $deadlineId)->update($fields);
    }

    public function cancelDeadlines(int $schoolId, array $ids, int $actorId): int
    {
        return DB::table(self::t('entry_deadlines'))->where('school_id', $schoolId)->whereIn('id', $ids)->where('status', 1)
            ->update(['status' => 2, 'cancelled_by' => $actorId, 'updated_at' => now()]);
    }

    public function addExtension(int $schoolId, int $deadlineId, int $teacherId, string $until, string $reason, int $actorId): int
    {
        return (int) DB::table(self::t('deadline_extensions'))->insertGetId([
            'school_id' => $schoolId, 'deadline_id' => $deadlineId, 'teacher_id' => $teacherId, 'until' => $until,
            'reason' => $reason, 'status' => 1, 'granted_by' => $actorId,
        ]);
    }

    public function revokeExtensions(int $schoolId, array $ids, int $actorId): int
    {
        return DB::table(self::t('deadline_extensions'))->where('school_id', $schoolId)->whereIn('id', $ids)->where('status', 1)
            ->update(['status' => 2, 'revoked_by' => $actorId]);
    }

    public function sheetsInSchool(int $schoolId, array $sheetIds): bool
    {
        return DB::table(self::t('gradebook_sheets'))->where('school_id', $schoolId)->whereIn('id', $sheetIds)->count() === count(array_unique($sheetIds));
    }

    public function addAudit(int $schoolId, int $sheetId, ?int $committeeId, int $verdict, ?string $note, int $actorId): void
    {
        DB::table(self::t('sheet_audits'))->insert([
            'school_id' => $schoolId, 'sheet_id' => $sheetId, 'committee_id' => $committeeId, 'verdict' => $verdict, 'note' => $note, 'audited_by' => $actorId,
        ]);
    }

    public function noticeAudience(int $schoolId, int $academicYearId, ?array $teacherIds): array
    {
        if ($teacherIds !== null) {
            return array_values(array_unique($teacherIds));
        }

        return DB::table(SchemaHelper::qualified('teachers', 'teaching_assignments'))
            ->where('school_id', $schoolId)
            ->where('academic_year_id', $academicYearId)
            ->distinct()
            ->orderBy('teacher_id')
            ->pluck('teacher_id')
            ->map(static fn ($id): int => (int) $id)

            ->pipe(static fn ($c): array => array_values($c->all()));
    }

    public function createNotice(array $fields, array $teacherIds): int
    {
        $id = (int) DB::table(self::t('committee_notices'))->insertGetId($fields);
        foreach (array_chunk($teacherIds, 500) as $chunk) {
            DB::table(self::t('committee_notice_recipients'))->insert(array_map(
                static fn (int $teacherId): array => ['school_id' => $fields['school_id'], 'notice_id' => $id, 'teacher_id' => $teacherId],
                $chunk,
            ));
        }

        return $id;
    }

    public function markRead(int $schoolId, int $teacherId, array $noticeIds): int
    {
        return DB::table(self::t('committee_notice_recipients'))->where('school_id', $schoolId)->where('teacher_id', $teacherId)
            ->whereIn('notice_id', $noticeIds)->whereNull('read_at')->update(['read_at' => now()]);
    }

    public function teacherOfUser(int $userId): ?int
    {
        $id = DB::table(SchemaHelper::qualified('teachers', 'teachers'))->where('user_id', $userId)->value('id');

        return $id === null ? null : (int) $id;
    }
}
