# Impact analysis — the files changed by the QA session

For each: its context, the contexts that import that context (direct dependents), and the tests that name its class (or, for front-end files, its module).

| File | Context | Dependent contexts | Tests naming it |
|---|---|---|---|
| `config/inertia.php` | — | — | e2e/smoke/pages.spec.ts<br>tests/Unit/Config/InertiaDevToolsDisabledTest.php |
| `app/Console/Commands/GradingDemoCommand.php` | — | — | — |
| `app/Console/Commands/QaScaleCommand.php` | — | — | — |
| `app/Infrastructure/Persistence/Results/EloquentResultPublicationRepository.php` | Results | Grading, Portal | tests/Feature/Database/PostgreSql/TermAndTranscriptPublicationPostgreSqlTest.php |
| `app/Application/Grading/Contracts/GradingReadPort.php` | Grading | Committee, Results | — |
| `app/Application/Grading/Queries/GradingQueries.php` | Grading | Committee, Results | — |
| `app/Infrastructure/Persistence/Grading/EloquentGradingReadRepository.php` | Grading | Committee, Results | — |
| `resources/js/lib/sis-ribbon-layout.ts` | front end (8 importers) | components/admission/admission-drafts-card.tsx, components/app-sidebar-header.tsx, components/attendance/attendance-chrome.tsx, components/enrollments/enrollment-list.tsx, components/students/student-list.tsx, hooks/use-fit-table-page-size.ts, pages/leave/holidays.tsx, pages/organization/rooms.tsx | — |
