<?php

namespace App\Application\Grading\Queries;

use App\Application\Grading\Contracts\SectionEntryReadPort;
use App\Domain\Grading\Services\AssignmentPlaceMatch;

/**
 * «روابط الإدخال» (DEC-077, phase 2): one personal link per teacher · subject · section — the teacher's teaching
 * assignments (a branch, specialization, class or section; null = all of it) laid over the places that hold students.
 * The link only opens the sheet already chosen; signing in and the gradebook's checks stay as they are.
 */
final class GetTeacherEntryLinksHandler
{
    public function __construct(private readonly SectionEntryReadPort $reads) {}

    /**
     * @param  int|null  $userId  only this user's own assignments; null = every teacher's (staff)
     * @return list<array{teacher_id: int, teacher: string, subject_id: int, subject: string, part: ?int, branch: string, department: ?string, class: string, section_id: int, section: string}>
     */
    public function handle(int $schoolId, int $academicYearId, ?int $userId): array
    {
        $places = $this->reads->places($schoolId, $academicYearId);
        $links = [];
        foreach ($this->reads->assignments($schoolId, $academicYearId) as $a) {
            if ($userId !== null && $a['user_id'] !== $userId) {
                continue;
            }
            foreach (array_filter($places, static fn (array $p): bool => AssignmentPlaceMatch::covers($a, $p)) as $p) {
                $key = $a['teacher_id'].':'.$a['subject_id'].':'.$p['section_id'].':'.($a['part'] ?? 0);
                $links[$key] ??= [
                    'teacher_id' => $a['teacher_id'],
                    'teacher' => $a['teacher'],
                    'subject_id' => $a['subject_id'],
                    'subject' => $a['subject'],
                    'part' => $a['part'],
                    'branch' => $p['branch'],
                    'department' => $p['department'],
                    'class' => $p['class'],
                    'section_id' => $p['section_id'],
                    'section' => $p['section'],
                ];
            }
        }

        return array_values($links);
    }
}
