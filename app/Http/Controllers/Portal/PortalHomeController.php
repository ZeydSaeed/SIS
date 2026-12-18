<?php

namespace App\Http\Controllers\Portal;

use App\Application\Committee\Contracts\CommitteeReadPort;
use App\Application\Grading\Contracts\ResultsEntryGatePort;
use App\Application\Grading\Queries\GradingQueries;
use App\Application\Portal\Contracts\PortalDirectoryPort;
use App\Application\Portal\Queries\GetPortalHolderProfileHandler;
use App\Application\Portal\Queries\GetPortalHolderProfileQuery;
use App\Application\Results\Queries\GetPortalPublishedResultsHandler;
use App\Application\Results\Queries\GetPortalPublishedResultsQuery;
use App\Domain\Committee\Services\CommitteeDeskAbilities;
use App\Domain\Grading\Exceptions\GradingException;
use App\Domain\Portal\ValueObjects\PortalKind;
use App\Http\Controllers\Controller;
use App\Http\Support\PortalSession;
use App\Security\Audit\Contracts\SecurityAuditLoggerInterface;
use App\Security\Audit\SecurityEventType;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A portal's own page (PD-038): its holder comes from the opened portal (PortalGate), never from the request, so no
 * one can open another person's page by changing the address.
 *
 * Phase 3 (student): the student's OFFICIALLY PUBLISHED results only — the existing portal reader (U-02 /
 * DEC-077): an active publication's frozen snapshot whose result is still the current one; nothing unpublished,
 * withdrawn or recalculated since. Each view is written to the security audit (no marks in it).
 */
final class PortalHomeController extends Controller
{
    public function __construct(
        private readonly SecurityAuditLoggerInterface $securityAudit,
        private readonly PortalDirectoryPort $directory,
    ) {}

    public function show(Request $request, GetPortalHolderProfileHandler $profiles, GetPortalPublishedResultsHandler $published, GradingQueries $queries,
        ResultsEntryGatePort $entryGate, CommitteeReadPort $committee): Response
    {
        $school = $request->attributes->get('portal.school');
        $kind = $request->attributes->get('portal.kind');
        $holder = $request->attributes->get('portal.holder');
        abort_unless(is_array($school) && $kind instanceof PortalKind && is_int($holder), 404);

        $profile = $profiles->handle(new GetPortalHolderProfileQuery($school['id'], $kind, $holder));
        abort_if($profile === null, 404);

        $results = [];
        if ($kind === PortalKind::Student) {
            $results = $published->handle(new GetPortalPublishedResultsQuery($school['id'], [$holder]));
            $this->securityAudit->record(SecurityEventType::ResultsDataAccess, 'portal.student.results', 'success', null,
                'student:'.$holder, ['school_id' => $school['id'], 'enrollments' => count($results)]);
        }

        return Inertia::render('portal/home', [
            'portal' => ['kind' => $kind->slug(), 'school' => $school['name'], 'path' => PortalSession::path($school, $kind)],
            'profile' => $profile,
            'results' => $results,
            'teaching' => $kind === PortalKind::Teacher ? $this->teaching($request, $queries, $entryGate, $school, $holder) : null,
            'desk' => $kind === PortalKind::Committee ? $this->desk($request, $committee, $school, $holder) : null,
        ]);
    }

    /**
     * «موادي» (part 4a, DEC-086): the teacher's own sections and subjects, their periods, and the chosen sheet — the
     * gradebook's own queries run with the teacher's internal account (so only the teacher's teaching shows and only
     * what they may enter is editable). Not prepared = no internal account yet (the school prepares it).
     *
     * @param  array{id: int, code: string, name: string}  $school
     * @return array<string, mixed>
     */
    private function teaching(Request $request, GradingQueries $queries, ResultsEntryGatePort $entryGate, array $school, int $teacherId): array
    {
        $yearId = $this->directory->currentYearId();
        $accountId = $this->directory->teacherAccountId($school['id'], $teacherId);
        if ($yearId === null || $accountId === null) {
            return ['ready' => false, 'reason' => $yearId === null ? 'no_year' : 'not_prepared'];
        }
        $id = static fn (string $key): ?int => is_numeric($request->query($key)) && (int) $request->query($key) > 0 ? (int) $request->query($key) : null;
        [$sectionId, $subjectId, $itemId] = [$id('section_id'), $id('subject_id'), $id('item_id')];
        $out = ['ready' => true, 'section_id' => $sectionId, 'subject_id' => $subjectId, 'item_id' => $itemId,
            'picker' => null, 'sheet' => null, 'error' => null];
        try {
            $picker = $queries->picker($school['id'], $yearId, $accountId, $sectionId, $subjectId);
            // «الاطلاع على مواد أخرى» (DEC-087): subjects the school lets this teacher read, in the sections they teach.
            $own = array_map(static fn (array $s): int => (int) $s['id'], $picker['subjects']);
            $granted = array_values(array_diff(array_map('intval', (array) ($entryGate->teacherSettings($school['id'], $yearId)[$teacherId]['view_subjects'] ?? [])), $own));
            $picker['subjects'] = [
                ...array_map(static fn (array $s): array => $s + ['view_only' => false], $picker['subjects']),
                ...array_map(static fn (array $s): array => $s + ['view_only' => true], $this->directory->subjectNames($granted)),
            ];
            $out['picker'] = $picker;
            // Only the teacher's own sections, and only their own or granted subjects, are ever read (no other draft).
            $mySection = $sectionId !== null && in_array($sectionId, array_map(static fn (array $s): int => (int) $s['id'], $picker['sections']), true);
            $viewOnly = $subjectId !== null && in_array($subjectId, $granted, true);
            if ($mySection && $subjectId !== null && $itemId !== null && (in_array($subjectId, $own, true) || $viewOnly)) {
                $sheet = $queries->gradebook($school['id'], $yearId, $sectionId, $subjectId, $itemId, $accountId);
                if ($viewOnly) {
                    // Read only, and only once approved: a granted subject's draft is not shown.
                    $out['view_only'] = true;
                    if (! in_array((int) ($sheet['status'] ?? 1), [4, 5], true)) {
                        $sheet = null;
                        $out['error'] = 'portal.teacher.not_approved';
                    } else {
                        $sheet['steps'] = [];
                        $sheet['entry'] = ['open' => false, 'reason' => 'view'];
                        foreach ($sheet['rows'] as &$row) {
                            foreach ($row['cells'] as &$cell) {
                                $cell['editable'] = false;
                            }
                            unset($cell);
                        }
                        unset($row);
                    }
                }
                $out['sheet'] = $sheet;
                // The gradebook's own entry state for this teacher (DEC-087: the school's, the teacher's and the section's rules).
                $out['entry'] = $sheet['entry'] ?? null;
            }
        } catch (GradingException $e) {
            $out['error'] = $e->errorCode();
        }

        return $out;
    }

    /**
     * The committee desk (DEC-088): the member's committees and roles today, what those roles allow, and the year's
     * figures, sheets (server-paged, a status filter), deadlines, teachers and members — the committee module's own
     * reads. Writes need the member's internal account (`ready`).
     *
     * @param  array{id: int, code: string, name: string}  $school
     * @return array<string, mixed>
     */
    private function desk(Request $request, CommitteeReadPort $committee, array $school, int $teacherId): array
    {
        $yearId = $this->directory->currentYearId();
        if ($yearId === null) {
            return ['memberships' => [], 'abilities' => [], 'ready' => false];
        }
        $memberships = $this->directory->committeeMemberships($school['id'], $teacherId, $yearId);
        $abilities = CommitteeDeskAbilities::for(array_map(static fn (array $m): int => $m['role'], $memberships));
        $status = (int) $request->query('status', 0);
        $page = max(1, (int) $request->query('page', 1));
        $sheets = $committee->sheets($school['id'], $yearId, ['status' => in_array($status, [1, 2, 3, 4, 5], true) ? [$status] : null], $page, 20);
        $mine = array_map(static fn (array $m): int => $m['committee_id'], $memberships);

        return [
            'ready' => $this->directory->teacherAccountId($school['id'], $teacherId) !== null,
            'memberships' => $memberships,
            'abilities' => $abilities,
            'counts' => $committee->overview($school['id'], $yearId),
            'sheets' => ['rows' => $sheets['rows'], 'total' => $sheets['total'], 'page' => $page, 'per_page' => 20, 'status' => $status],
            'deadlines' => in_array(CommitteeDeskAbilities::EXTEND, $abilities, true)
                ? array_values(array_filter($committee->deadlines($school['id'], $yearId), static fn (array $d): bool => ($d['state'] ?? '') !== 'cancelled')) : [],
            'teachers' => array_intersect($abilities, [CommitteeDeskAbilities::EXTEND, CommitteeDeskAbilities::MINUTES]) !== []
                ? $committee->teacherReport($school['id'], $yearId) : [],
            'members' => in_array(CommitteeDeskAbilities::MINUTES, $abilities, true)
                ? array_values(array_filter($committee->members($school['id'], $yearId, null), static fn (array $m): bool => in_array($m['committee_id'], $mine, true) && $m['to'] === null)) : [],
        ];
    }
}
