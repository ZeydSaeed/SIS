<?php

namespace App\Http\Controllers\Committee;

use App\Application\Committee\Commands\AddCommitteeMembersCommand;
use App\Application\Committee\Commands\AddCommitteeMembersHandler;
use App\Application\Committee\Commands\CancelDeadlinesCommand;
use App\Application\Committee\Commands\CancelDeadlinesHandler;
use App\Application\Committee\Commands\EndCommitteeMembersCommand;
use App\Application\Committee\Commands\EndCommitteeMembersHandler;
use App\Application\Committee\Commands\GrantExtensionCommand;
use App\Application\Committee\Commands\GrantExtensionHandler;
use App\Application\Committee\Commands\MarkNoticesReadCommand;
use App\Application\Committee\Commands\MarkNoticesReadHandler;
use App\Application\Committee\Commands\RecordSheetAuditsCommand;
use App\Application\Committee\Commands\RecordSheetAuditsHandler;
use App\Application\Committee\Commands\RevokeExtensionsCommand;
use App\Application\Committee\Commands\RevokeExtensionsHandler;
use App\Application\Committee\Commands\SaveCommitteeCommand;
use App\Application\Committee\Commands\SaveCommitteeHandler;
use App\Application\Committee\Commands\SaveDeadlineCommand;
use App\Application\Committee\Commands\SaveDeadlineHandler;
use App\Application\Committee\Commands\SendNoticeCommand;
use App\Application\Committee\Commands\SendNoticeHandler;
use App\Application\Committee\Commands\SetCommitteesStatusCommand;
use App\Application\Committee\Commands\SetCommitteesStatusHandler;
use App\Application\Committee\Contracts\CommitteeReadPort;
use App\Application\Committee\Results\CommitteeResult;
use App\Http\Requests\Committee\AddCommitteeMembersRequest;
use App\Http\Requests\Committee\CancelDeadlinesRequest;
use App\Http\Requests\Committee\EndCommitteeMembersRequest;
use App\Http\Requests\Committee\GrantExtensionRequest;
use App\Http\Requests\Committee\MarkNoticesReadRequest;
use App\Http\Requests\Committee\RecordSheetAuditsRequest;
use App\Http\Requests\Committee\RevokeExtensionsRequest;
use App\Http\Requests\Committee\SaveCommitteeRequest;
use App\Http\Requests\Committee\SaveDeadlineRequest;
use App\Http\Requests\Committee\SendNoticeRequest;
use App\Http\Requests\Committee\SetCommitteesStatusRequest;
use App\Http\Support\AcademicYearContextResolver;
use App\Security\Audit\Contracts\SecurityAuditLoggerInterface;
use App\Security\Audit\SecurityEventType;
use App\Security\Authorization\Contracts\AuthorizationServiceInterface;
use App\Security\Context\SchoolContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The writes of «اللجنة الامتحانية»: each builds its command for its handler; every outcome is in the audit log. */
final class CommitteeActionController extends CommitteeController
{
    public function __construct(
        CommitteeReadPort $reads,
        SchoolContext $schoolContext,
        AcademicYearContextResolver $years,
        AuthorizationServiceInterface $authorization,
        private readonly SecurityAuditLoggerInterface $audit,
    ) {
        parent::__construct($reads, $schoolContext, $years, $authorization);
    }

    private function key(Request $request): ?string
    {
        return $request->header('X-Idempotency-Key');
    }

    public function storeCommittee(SaveCommitteeRequest $request, SaveCommitteeHandler $handler): RedirectResponse
    {
        return $this->saveCommittee($request, $handler, null);
    }

    public function updateCommittee(int $committee, SaveCommitteeRequest $request, SaveCommitteeHandler $handler): RedirectResponse
    {
        return $this->saveCommittee($request, $handler, $committee);
    }

    private function saveCommittee(SaveCommitteeRequest $request, SaveCommitteeHandler $handler, ?int $committeeId): RedirectResponse
    {
        $result = $handler->handle(new SaveCommitteeCommand(
            $this->schoolId(), $this->yearId($request), $this->actor($request)->id, $committeeId,
            (string) $request->validated('name'), (int) $request->validated('kind'), $request->validated('decree_no'),
            $request->validated('formed_on'), $request->validated('notes'), $this->key($request),
        ));

        return $this->respond($request, $result, 'committee.web.save', $committeeId === null ? 'committee.flash.created' : 'committee.flash.updated');
    }

    public function committeesStatus(SetCommitteesStatusRequest $request, SetCommitteesStatusHandler $handler): RedirectResponse
    {
        $status = (int) $request->validated('status');
        $result = $handler->handle(new SetCommitteesStatusCommand($this->schoolId(), $this->actor($request)->id, $request->ids('committee_ids'), $status, $this->key($request)));

        return $this->respond($request, $result, 'committee.web.status', $status === 1 ? 'committee.flash.activated' : 'committee.flash.dissolved');
    }

    public function addMembers(AddCommitteeMembersRequest $request, AddCommitteeMembersHandler $handler): RedirectResponse
    {
        $result = $handler->handle(new AddCommitteeMembersCommand(
            $this->schoolId(), $this->actor($request)->id, (int) $request->validated('committee_id'), $request->ids('teacher_ids'), (int) $request->validated('role'), $this->key($request),
        ));

        return $this->respond($request, $result, 'committee.web.members.add', 'committee.flash.members_added');
    }

    public function endMembers(EndCommitteeMembersRequest $request, EndCommitteeMembersHandler $handler): RedirectResponse
    {
        $result = $handler->handle(new EndCommitteeMembersCommand(
            $this->schoolId(), $this->actor($request)->id, (int) $request->validated('committee_id'), $request->ids('member_ids'), $this->key($request),
        ));

        return $this->respond($request, $result, 'committee.web.members.end', 'committee.flash.members_ended');
    }

    public function storeDeadline(SaveDeadlineRequest $request, SaveDeadlineHandler $handler): RedirectResponse
    {
        return $this->saveDeadline($request, $handler, null);
    }

    public function updateDeadline(int $deadline, SaveDeadlineRequest $request, SaveDeadlineHandler $handler): RedirectResponse
    {
        return $this->saveDeadline($request, $handler, $deadline);
    }

    private function saveDeadline(SaveDeadlineRequest $request, SaveDeadlineHandler $handler, ?int $deadlineId): RedirectResponse
    {
        $result = $handler->handle(new SaveDeadlineCommand(
            $this->schoolId(), $this->yearId($request), $this->actor($request)->id, $deadlineId, $request->optionalId('committee_id'),
            (string) $request->validated('title'), $request->optionalId('item_id'), $request->optionalId('subject_id'),
            $request->optionalId('class_id'), $request->optionalId('section_id'), $request->validated('opens_at'),
            (string) $request->validated('closes_at'), $request->validated('submit_by'), $request->validated('note'), $this->key($request),
        ));

        return $this->respond($request, $result, 'committee.web.deadline', $deadlineId === null ? 'committee.flash.deadline_created' : 'committee.flash.deadline_updated');
    }

    public function cancelDeadlines(CancelDeadlinesRequest $request, CancelDeadlinesHandler $handler): RedirectResponse
    {
        $result = $handler->handle(new CancelDeadlinesCommand($this->schoolId(), $this->actor($request)->id, $request->ids('deadline_ids'), $this->key($request)));

        return $this->respond($request, $result, 'committee.web.deadline.cancel', 'committee.flash.deadlines_cancelled');
    }

    public function grantExtension(GrantExtensionRequest $request, GrantExtensionHandler $handler): RedirectResponse
    {
        $result = $handler->handle(new GrantExtensionCommand(
            $this->schoolId(), $this->actor($request)->id, (int) $request->validated('deadline_id'), $request->ids('teacher_ids'),
            (string) $request->validated('until'), (string) $request->validated('reason'), $this->key($request),
        ));

        return $this->respond($request, $result, 'committee.web.extension', 'committee.flash.extension_granted');
    }

    public function revokeExtensions(RevokeExtensionsRequest $request, RevokeExtensionsHandler $handler): RedirectResponse
    {
        $result = $handler->handle(new RevokeExtensionsCommand($this->schoolId(), $this->actor($request)->id, $request->ids('extension_ids'), $this->key($request)));

        return $this->respond($request, $result, 'committee.web.extension.revoke', 'committee.flash.extensions_revoked');
    }

    public function audit(RecordSheetAuditsRequest $request, RecordSheetAuditsHandler $handler): RedirectResponse
    {
        $result = $handler->handle(new RecordSheetAuditsCommand(
            $this->schoolId(), $this->actor($request)->id, $request->ids('sheet_ids'), $request->optionalId('committee_id'),
            (int) $request->validated('verdict'), $request->validated('note'), $this->key($request),
        ));

        return $this->respond($request, $result, 'committee.web.audit', 'committee.flash.audited');
    }

    public function sendNotice(SendNoticeRequest $request, SendNoticeHandler $handler): RedirectResponse
    {
        $teachers = $request->validated('teacher_ids');
        $result = $handler->handle(new SendNoticeCommand(
            $this->schoolId(), $this->yearId($request), $this->actor($request)->id, $request->optionalId('committee_id'), $request->optionalId('deadline_id'),
            (int) $request->validated('kind'), (string) $request->validated('title'), (string) $request->validated('body'),
            is_array($teachers) && $teachers !== [] ? array_values(array_map('intval', $teachers)) : null, $this->key($request),
        ));

        return $this->respond($request, $result, 'committee.web.notice', 'committee.flash.notice_sent');
    }

    public function markRead(MarkNoticesReadRequest $request, MarkNoticesReadHandler $handler): RedirectResponse
    {
        $result = $handler->handle(new MarkNoticesReadCommand($this->schoolId(), $this->actor($request)->id, $request->ids('notice_ids')));

        return $result->failed() ? back()->with('error', $result->errors[0] ?? 'committee.errors.save_failed') : back();
    }

    private function respond(Request $request, CommitteeResult $result, string $action, string $flash): RedirectResponse
    {
        $this->audit->record(
            SecurityEventType::GradeDataModified,
            $action,
            $result->failed() ? 'denied' : 'success',
            $this->actor($request),
            $result->ids === [] ? null : 'committee:'.implode(',', $result->ids),
            ['count' => $result->count, 'error' => $result->errors[0] ?? null, 'from_idempotency' => $result->fromIdempotencyCache],
        );
        if ($result->failed()) {
            return back()->with('error', $result->errors[0] ?? 'committee.errors.save_failed');
        }

        return back()->with('success', $flash.'?count='.$result->count);
    }
}
