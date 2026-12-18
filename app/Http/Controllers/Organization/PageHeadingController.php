<?php

namespace App\Http\Controllers\Organization;

use App\Application\Organization\Commands\SavePageHeadingCommand;
use App\Application\Organization\Commands\SavePageHeadingHandler;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organization\SavePageHeadingRequest;
use App\Security\Audit\Contracts\SecurityAuditLoggerInterface;
use App\Security\Audit\SecurityEventType;
use App\Security\Context\SchoolContext;
use Illuminate\Http\RedirectResponse;

/** «ترويسة الصفحات»: save the school's one heading (every page re-reads it through the shared `pageHeading` prop). */
final class PageHeadingController extends Controller
{
    public function __construct(
        private readonly SchoolContext $schoolContext,
        private readonly SecurityAuditLoggerInterface $securityAudit,
    ) {}

    public function update(SavePageHeadingRequest $request, SavePageHeadingHandler $handler): RedirectResponse
    {
        $user = $request->user();
        assert($user !== null);
        $template = (array) $request->validated('template');
        $template['boxes'] = array_map(static fn (array $b): array => [...$b, 'text' => (string) ($b['text'] ?? '')], (array) ($template['boxes'] ?? []));
        $result = $handler->handle(new SavePageHeadingCommand(
            $this->schoolContext->requireId(), $template, (int) $user->id, (string) $request->header('X-Idempotency-Key'),
        ));
        if ($result->failed()) {
            return redirect()->back()->with('error', 'flash.page_heading.'.str_replace('page_heading.', '', $result->errors[0] ?? 'invalid'));
        }
        $this->securityAudit->record(SecurityEventType::OrganizationDataModified, 'organization.web.page_heading.update', 'success', $user,
            'page_heading:v'.$result->id, ['from_idempotency' => $result->fromIdempotencyCache]);

        return redirect()->back()->with('success', 'flash.page_heading.saved');
    }
}
