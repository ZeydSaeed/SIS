<?php

namespace App\Http\Controllers\Results;

use App\Application\Results\Commands\SaveResultsPageSettingsCommand;
use App\Application\Results\Commands\SaveResultsPageSettingsHandler;
use App\Http\Controllers\Controller;
use App\Http\Requests\Results\SaveResultsPageSettingsRequest;
use App\Http\Support\AcademicYearContextResolver;
use App\Security\Audit\Contracts\SecurityAuditLoggerInterface;
use App\Security\Audit\SecurityEventType;
use App\Security\Context\SchoolContext;
use Illuminate\Http\RedirectResponse;

/** «احفظ الإعدادات» of the «النتائج» pages (owner's request, 2026-12-01): stored per school, year and page. */
final class ResultsSettingsController extends Controller
{
    public function save(
        SaveResultsPageSettingsRequest $request,
        string $page,
        SaveResultsPageSettingsHandler $handler,
        SchoolContext $schoolContext,
        AcademicYearContextResolver $years,
        SecurityAuditLoggerInterface $audit,
    ): RedirectResponse {
        $yearId = $years->resolve(null, $request);
        abort_if($yearId === null, 404);
        $result = $handler->handle(new SaveResultsPageSettingsCommand(
            schoolId: $schoolContext->requireId(),
            academicYearId: $yearId,
            page: $page,
            settings: (array) $request->validated('settings'),
            expectedVersion: $request->validated('version') === null ? null : (int) $request->validated('version'),
            actorUserId: (int) $request->user()?->id,
            idempotencyKey: (string) $request->header('X-Idempotency-Key'),
        ));
        $audit->record(SecurityEventType::GradeDataAccess, 'results.web.settings', 'allowed', $request->user(), 'results_page:'.$page, ['version' => $result->version]);

        return back()->with('success', 'results.settingsTable.storedSaved');
    }
}
