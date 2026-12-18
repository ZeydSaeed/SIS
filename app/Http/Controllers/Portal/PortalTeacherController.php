<?php

namespace App\Http\Controllers\Portal;

use App\Application\Grading\Commands\SaveGradebookMarksCommand;
use App\Application\Grading\Commands\SaveGradebookMarksHandler;
use App\Application\Grading\Commands\TransitionGradebookSheetCommand;
use App\Application\Grading\Commands\TransitionGradebookSheetHandler;
use App\Application\Grading\Queries\GradingQueries;
use App\Application\Portal\Contracts\PortalDirectoryPort;
use App\Domain\Grading\Exceptions\GradingException;
use App\Domain\Portal\ValueObjects\PortalKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\PortalTeacherMarksRequest;
use App\Http\Support\PortalSession;
use App\Security\Audit\Contracts\SecurityAuditLoggerInterface;
use App\Security\Audit\SecurityEventType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The teacher's code portal — part 4a (DEC-086): the writes of «موادي» (the page is PortalHomeController's) — save
 * the marks of one sheet, send it for approval. Thin: the teacher comes from the opened portal (PortalGate, never from
 * the request), their internal account is the actor, and the gradebook's own queries and handlers decide everything —
 * own assignments only, the entry window, «وصول المدرسين», the committee's deadlines, the sheet's status.
 */
final class PortalTeacherController extends Controller
{
    public function __construct(
        private readonly PortalDirectoryPort $directory,
        private readonly SecurityAuditLoggerInterface $securityAudit,
    ) {}

    public function save(PortalTeacherMarksRequest $request, SaveGradebookMarksHandler $handler): RedirectResponse
    {
        [$school, $accountId, $yearId, $teacherId] = $this->actor($request);
        try {
            $out = $handler->handle(new SaveGradebookMarksCommand(
                schoolId: $school['id'],
                academicYearId: $yearId,
                sectionId: (int) $request->validated('section_id'),
                subjectId: (int) $request->validated('subject_id'),
                itemId: (int) $request->validated('item_id'),
                rows: array_map(static fn (array $r): array => [
                    'enrollment_id' => (int) $r['enrollment_id'],
                    'item_id' => (int) $r['item_id'],
                    'value' => isset($r['value']) && $r['value'] !== '' ? (string) $r['value'] : null,
                ], (array) $request->validated('rows', [])),
                lockVersion: $request->validated('lock_version') === null ? null : (int) $request->validated('lock_version'),
                actorUserId: $accountId,
                idempotencyKey: (string) $request->header('X-Idempotency-Key'),
            ))->data;
        } catch (GradingException $e) {
            return back()->with('error', $e->errorCode());
        }
        $this->securityAudit->record(SecurityEventType::GradeDataModified, 'portal.teacher.marks.save', 'success', null,
            'teacher:'.$teacherId, ['school_id' => $school['id'], 'sheet_id' => $out['sheet_id'] ?? null, 'saved' => $out['saved'] ?? 0,
                'cleared' => $out['cleared'] ?? 0, 'errors' => count($out['errors'] ?? [])]);

        $errors = array_values(array_unique(array_map(static fn ($e): string => is_array($e) ? (string) ($e['code'] ?? $e['error'] ?? 'grading.invalid') : (string) $e, $out['errors'] ?? [])));

        return $errors === []
            ? back()->with('success', 'portal.teacher.saved?saved='.($out['saved'] ?? 0))
            : back()->with('error', $errors[0])->with('row_errors', $out['errors']);
    }

    public function submit(PortalTeacherMarksRequest $request, TransitionGradebookSheetHandler $handler, GradingQueries $queries): RedirectResponse
    {
        [$school, $accountId, $yearId, $teacherId] = $this->actor($request);
        $sectionId = (int) $request->validated('section_id');
        $subjectId = (int) $request->validated('subject_id');
        $itemId = (int) $request->validated('item_id');
        try {
            // Only the teacher's own subject in their own section is ever sent (a granted subject is read only, DEC-087).
            $picker = $queries->picker($school['id'], $yearId, $accountId, $sectionId, $subjectId);
            if (! in_array($sectionId, array_map(static fn (array $s): int => (int) $s['id'], $picker['sections']), true)
                || ! in_array($subjectId, array_map(static fn (array $s): int => (int) $s['id'], $picker['subjects']), true)) {
                return back()->with('error', 'grading.not_assigned');
            }
            $sheet = $queries->gradebook($school['id'], $yearId, $sectionId, $subjectId, $itemId, $accountId)['sheet'] ?? null;
            if (! is_array($sheet) || ! isset($sheet['id'])) {
                return back()->with('error', 'grading.sheet_not_found');
            }
            $handler->handle(new TransitionGradebookSheetCommand(
                schoolId: $school['id'],
                sheetId: (int) $sheet['id'],
                action: 'submit',
                note: null,
                lockVersion: $request->validated('lock_version') === null ? null : (int) $request->validated('lock_version'),
                actorUserId: $accountId,
                idempotencyKey: (string) $request->header('X-Idempotency-Key'),
            ));
        } catch (GradingException $e) {
            return back()->with('error', $e->errorCode());
        }
        $this->securityAudit->record(SecurityEventType::GradeDataModified, 'portal.teacher.sheet.submit', 'success', null,
            'teacher:'.$teacherId, ['school_id' => $school['id'], 'sheet_id' => (int) $sheet['id']]);

        return back()->with('success', 'portal.teacher.submitted');
    }

    /**
     * The opened teacher portal's school, internal account, year and teacher — refused (back with the reason) when the
     * teacher is not prepared for entry.
     *
     * @return array{0: array{id: int, code: string, name: string}, 1: int, 2: int, 3: int}
     */
    private function actor(Request $request): array
    {
        $school = $request->attributes->get('portal.school');
        $kind = $request->attributes->get('portal.kind');
        $teacherId = $request->attributes->get('portal.holder');
        abort_unless(is_array($school) && $kind === PortalKind::Teacher && is_int($teacherId), 404);
        $yearId = $this->directory->currentYearId();
        $accountId = $this->directory->teacherAccountId($school['id'], $teacherId);
        if ($yearId === null || $accountId === null) {
            abort(redirect(PortalSession::path($school, $kind).'/home')->with('error', 'portal.teacher.not_prepared'));
        }

        return [$school, $accountId, $yearId, $teacherId];
    }
}
