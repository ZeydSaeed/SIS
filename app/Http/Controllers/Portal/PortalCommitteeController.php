<?php

namespace App\Http\Controllers\Portal;

use App\Application\Committee\Commands\GrantExtensionCommand;
use App\Application\Committee\Commands\GrantExtensionHandler;
use App\Application\Committee\Commands\RecordSheetAuditsCommand;
use App\Application\Committee\Commands\RecordSheetAuditsHandler;
use App\Application\Committee\Commands\SendNoticeCommand;
use App\Application\Committee\Commands\SendNoticeHandler;
use App\Application\Grading\Commands\TransitionGradebookSheetCommand;
use App\Application\Grading\Commands\TransitionGradebookSheetHandler;
use App\Application\Portal\Contracts\PortalDirectoryPort;
use App\Domain\Committee\Services\CommitteeDeskAbilities;
use App\Domain\Grading\Exceptions\GradingException;
use App\Domain\Portal\ValueObjects\PortalKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\PortalCommitteeRequest;
use App\Http\Support\PortalSession;
use App\Security\Audit\Contracts\SecurityAuditLoggerInterface;
use App\Security\Audit\SecurityEventType;
use Illuminate\Http\RedirectResponse;

/**
 * The committee desk's writes (DEC-088), opened with the member's own teacher code: audit sheets, approve / return
 * them as the chair, send notices, grant extensions. Thin: the member comes from the opened desk (PortalGate, a
 * membership in force checked on every request); this controller checks the member's role for the action (the desk
 * abilities by role) and the committee is one of theirs; the existing committee and gradebook handlers do the rest on
 * the member's internal account (prepared on «البوابات الأكاديمية») — audit trail, idempotency, four eyes.
 */
final class PortalCommitteeController extends Controller
{
    public function __construct(
        private readonly PortalDirectoryPort $directory,
        private readonly SecurityAuditLoggerInterface $securityAudit,
    ) {}

    public function audit(PortalCommitteeRequest $request, RecordSheetAuditsHandler $handler): RedirectResponse
    {
        [$school, $accountId, , $committees] = $this->member($request, CommitteeDeskAbilities::AUDIT);
        $result = $handler->handle(new RecordSheetAuditsCommand(
            $school['id'], $accountId, array_map('intval', (array) $request->validated('sheet_ids', [])),
            $this->committee($request, $committees), (int) $request->validated('verdict', 1), $request->validated('note'),
            (string) $request->header('X-Idempotency-Key'),
        ));

        return $this->done($result->failed(), $result->errors[0] ?? null, 'portal.committee.audited', 'audit', $school['id']);
    }

    public function decide(PortalCommitteeRequest $request, TransitionGradebookSheetHandler $handler): RedirectResponse
    {
        [$school, $accountId] = $this->member($request, CommitteeDeskAbilities::DECIDE);
        try {
            $handler->handle(new TransitionGradebookSheetCommand(
                schoolId: $school['id'],
                sheetId: (int) $request->validated('sheet_id'),
                action: (string) $request->validated('decision'),
                note: $request->validated('note'),
                lockVersion: null,
                actorUserId: $accountId,
                idempotencyKey: (string) $request->header('X-Idempotency-Key'),
                asCommitteeChair: true,
            ));
        } catch (GradingException $e) {
            return $this->done(true, $e->errorCode(), '', 'decide', $school['id']);
        }

        return $this->done(false, null, 'portal.committee.'.($request->validated('decision') === 'approve' ? 'approved' : 'returned'), 'decide', $school['id']);
    }

    public function notice(PortalCommitteeRequest $request, SendNoticeHandler $handler): RedirectResponse
    {
        [$school, $accountId, $yearId, $committees] = $this->member($request, CommitteeDeskAbilities::NOTIFY);
        $teachers = $request->validated('teacher_ids');
        $result = $handler->handle(new SendNoticeCommand(
            $school['id'], $yearId, $accountId, $this->committee($request, $committees), null, 4,
            (string) $request->validated('title', ''), (string) $request->validated('body', ''),
            is_array($teachers) && $teachers !== [] ? array_values(array_map('intval', $teachers)) : null,
            (string) $request->header('X-Idempotency-Key'),
        ));

        return $this->done($result->failed(), $result->errors[0] ?? null, 'portal.committee.notified', 'notice', $school['id']);
    }

    public function extend(PortalCommitteeRequest $request, GrantExtensionHandler $handler): RedirectResponse
    {
        [$school, $accountId] = $this->member($request, CommitteeDeskAbilities::EXTEND);
        $result = $handler->handle(new GrantExtensionCommand(
            $school['id'], $accountId, (int) $request->validated('deadline_id'), array_values(array_map('intval', (array) $request->validated('teacher_ids', []))),
            (string) $request->validated('until', ''), (string) $request->validated('reason', ''), (string) $request->header('X-Idempotency-Key'),
        ));

        return $this->done($result->failed(), $result->errors[0] ?? null, 'portal.committee.extended', 'extend', $school['id']);
    }

    /**
     * The opened desk's school, the member's internal account, the year and the committees where the member's role
     * allows `ability` — refused (back with the reason) otherwise.
     *
     * @return array{0: array{id: int, code: string, name: string}, 1: int, 2: int, 3: list<int>}
     */
    private function member(PortalCommitteeRequest $request, string $ability): array
    {
        $school = $request->attributes->get('portal.school');
        $kind = $request->attributes->get('portal.kind');
        $teacherId = $request->attributes->get('portal.holder');
        abort_unless(is_array($school) && $kind === PortalKind::Committee && is_int($teacherId), 404);
        $home = PortalSession::path($school, $kind).'/home';
        $yearId = $this->directory->currentYearId();
        $accountId = $this->directory->teacherAccountId($school['id'], $teacherId);
        if ($yearId === null || $accountId === null) {
            abort(redirect($home)->with('error', 'portal.teacher.not_prepared'));
        }
        $committees = [];
        foreach ($this->directory->committeeMemberships($school['id'], $teacherId, $yearId) as $m) {
            if (in_array($ability, CommitteeDeskAbilities::for([$m['role']]), true)) {
                $committees[] = $m['committee_id'];
            }
        }
        if ($committees === []) {
            abort(redirect($home)->with('error', 'portal.committee.not_allowed'));
        }

        return [$school, $accountId, $yearId, array_values(array_unique($committees))];
    }

    /** The chosen committee when it is one of the member's for this action, else their first. @param list<int> $committees */
    private function committee(PortalCommitteeRequest $request, array $committees): int
    {
        $chosen = $request->validated('committee_id');

        return is_numeric($chosen) && in_array((int) $chosen, $committees, true) ? (int) $chosen : $committees[0];
    }

    private function done(bool $failed, ?string $error, string $flash, string $action, int $schoolId): RedirectResponse
    {
        $this->securityAudit->record(SecurityEventType::GradeDataModified, 'portal.committee.'.$action, $failed ? 'denied' : 'success', null, null,
            ['school_id' => $schoolId, 'error' => $error]);

        return $failed ? back()->with('error', $error ?? 'committee.errors.save_failed') : back()->with('success', $flash);
    }
}
