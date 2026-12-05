<?php

namespace App\Http\Controllers\Grading;

use App\Application\Exams\Commands\ActivateAssessmentPlanCommand;
use App\Application\Exams\Commands\ActivateAssessmentPlanHandler;
use App\Application\Exams\Commands\AddAssessmentPlanItemsCommand;
use App\Application\Exams\Commands\DeleteAssessmentPlanCommand;
use App\Application\Exams\Commands\DeleteAssessmentPlanHandler;
use App\Application\Exams\Commands\AddAssessmentPlanItemsHandler;
use App\Application\Exams\Commands\CreateAssessmentPlanCommand;
use App\Application\Exams\Commands\CreateAssessmentPlanHandler;
use App\Application\Exams\Commands\MoveAssessmentPlanItemCommand;
use App\Application\Exams\Commands\MoveAssessmentPlanItemHandler;
use App\Application\Exams\Commands\NewAssessmentPlanVersionCommand;
use App\Application\Exams\Commands\NewAssessmentPlanVersionHandler;
use App\Application\Exams\Commands\RemoveAssessmentPlanItemCommand;
use App\Application\Exams\Commands\RemoveAssessmentPlanItemHandler;
use App\Application\Exams\Commands\RenameAssessmentPlanCommand;
use App\Application\Exams\Commands\RenameAssessmentPlanHandler;
use App\Application\Exams\Commands\RetireAssessmentPlanCommand;
use App\Application\Exams\Commands\RetireAssessmentPlanHandler;
use App\Application\Exams\Commands\SetAssessmentPlanScopesCommand;
use App\Application\Exams\Commands\SetAssessmentPlanScopesHandler;
use App\Application\Exams\Commands\SetAssessmentPlanSettingsCommand;
use App\Application\Exams\Commands\SetAssessmentPlanSettingsHandler;
use App\Application\Exams\Commands\UpdateAssessmentPlanItemCommand;
use App\Application\Exams\Commands\UpdateAssessmentPlanItemHandler;
use App\Application\Exams\Contracts\AssessmentPlanReadRepositoryInterface;
use App\Application\Exams\Queries\GetAssessmentPlanHandler;
use App\Application\Exams\Queries\GetAssessmentPlanQuery;
use App\Application\Exams\Queries\ListAssessmentPlansHandler;
use App\Application\Exams\Queries\ListAssessmentPlansQuery;
use App\Application\Grading\Commands\CreateSchemeFromTemplateCommand;
use App\Application\Grading\Commands\CreateSchemeFromTemplateHandler;
use App\Application\Grading\Commands\DeleteSchemeTemplatesCommand;
use App\Application\Grading\Commands\DeleteSchemeTemplatesHandler;
use App\Application\Grading\Commands\SaveSchemeTemplateCommand;
use App\Application\Grading\Commands\SaveSchemeTemplateHandler;
use App\Application\Grading\Commands\SaveGradingItemTypeCommand;
use App\Application\Grading\Commands\SaveGradingItemTypeHandler;
use App\Application\Grading\Contracts\GradingItemTypeStorePort;
use App\Application\Grading\Contracts\SchemeTemplateStorePort;
use App\Domain\Exams\Data\PlanScope;
use App\Domain\Shared\Exceptions\SisDomainException;
use App\Http\Requests\Grading\CreateSchemeRequest;
use App\Http\Requests\Grading\GradingItemTypeRequest;
use App\Http\Requests\Grading\GradingTermsRequest;
use App\Http\Requests\Grading\SchemeTemplateCopyRequest;
use App\Application\Grading\Commands\CopySchemeTemplateCommand;
use App\Application\Grading\Commands\CopySchemeTemplateHandler;
use App\Application\Academic\Commands\SaveAcademicTermsCommand;
use App\Application\Academic\Commands\SaveAcademicTermsHandler;
use App\Http\Requests\Grading\SchemeActionRequest;
use App\Http\Requests\Grading\SchemeDeleteRequest;
use App\Http\Requests\Grading\SchemeTemplateDeleteRequest;
use App\Http\Requests\Grading\SchemeTemplateRequest;
use App\Http\Requests\Grading\SchemeItemRequest;
use App\Http\Requests\Grading\SchemeMoveRequest;
use App\Http\Requests\Grading\SchemeRenameRequest;
use App\Http\Requests\Grading\SchemeScopesRequest;
use App\Http\Requests\Grading\SchemeSettingsRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «مخططات الدرجات» — grading schemes (exams.assessment_plans): periods, components, weights, scopes and settings,
 * versioned (draft → active (frozen) → retired). The rules live in the Exams plan editor (DEC-062..065, ADR-026).
 */
final class SchemeController extends GradingController
{
    public function index(Request $request, ListAssessmentPlansHandler $handler, SchemeTemplateStorePort $templates, GetAssessmentPlanHandler $detail, AssessmentPlanReadRepositoryInterface $plans, GradingItemTypeStorePort $types, \App\Domain\Academic\Repositories\TermRepositoryInterface $termRepo, \App\Domain\Academic\Repositories\AcademicYearRepositoryInterface $yearRepo): Response
    {
        $this->assertView($request);
        $yearId = $this->yearId($request);
        $status = null;

        return Inertia::render('exams/schemes', [
            'gradingShell' => $this->shell($request, $yearId),
            'yearId' => $yearId,
            'filters' => ['status' => self::idList($request, 'status'), 'branch_id' => self::idList($request, 'branch_id'), 'department_id' => self::idList($request, 'department_id'), 'class_id' => self::idList($request, 'class_id'), 'section_id' => self::idList($request, 'section_id'), 'subject_id' => self::idList($request, 'subject_id'), 'plan_id' => self::idList($request, 'plan_id'), 'period_id' => self::idList($request, 'period_id'), 'whole_school' => $request->boolean('whole_school')],
            'list' => $handler->handle(new ListAssessmentPlansQuery(
                $this->schoolId(), $yearId, $status,
                // The side panel's filters (owner's request, 2026-12-04): schemes that apply to the chosen place.
                [
                    'branch' => self::ids($request, 'branch_id'),
                    'department' => self::ids($request, 'department_id'),
                    'class' => self::ids($request, 'class_id'),
                    'section' => self::ids($request, 'section_id'),
                    'subject' => self::ids($request, 'subject_id'),
                    'school' => $request->boolean('whole_school'),
                    // Each filter one value or several; «المخطط» and «الفترة» too (owner's request, 2026-12-05).
                    'status' => self::ids($request, 'status'),
                    'plan' => self::ids($request, 'plan_id'),
                    'period' => self::ids($request, 'period_id'),
                ],
                max(1, (int) $request->query('page', 1)), 100,
            )),
            'templates' => $templates->list($this->schoolId()),
            // One page (owner's request, 2026-12-04): a scheme opens in a window over the list (?scheme=ID).
            'detail' => self::optionalInt($request, 'scheme') === null ? null : $detail->handle(new GetAssessmentPlanQuery($this->schoolId(), (int) self::optionalInt($request, 'scheme'))),
            'terms' => $plans->terms($yearId),
            'lookups' => $this->queries->reads()->lookups($this->schoolId(), $yearId),
            'itemTypes' => $types->list($this->schoolId()),
            // Each template's tree and settings: shown when it is chosen, and edited in «إدارة القوالب».
            'templateDetails' => array_values(array_filter(array_map(fn (array $t): ?array => $templates->find($this->schoolId(), (int) $t['id']), $templates->list($this->schoolId())))),
            // «الفصول الدراسية» (shared by every school): the year's terms with dates, and whether each is in use.
            'yearTerms' => array_map(static fn (\App\Domain\Academic\Data\TermSnapshot $t): array => [
                'id' => $t->id, 'code' => $t->code, 'name' => $t->name, 'order' => $t->termOrder,
                'start' => substr($t->startDate, 0, 10), 'end' => substr($t->endDate, 0, 10), 'used' => $termRepo->usage($t->id) > 0,
            ], array_values(array_filter($termRepo->listAll($yearId), static fn (\App\Domain\Academic\Data\TermSnapshot $t): bool => $t->status === 1))),
            'year' => ($y = $yearRepo->findById($yearId)) === null ? null : ['start' => substr($y->startDate, 0, 10), 'end' => substr($y->endDate, 0, 10), 'name' => $y->name],
            'canEditTerms' => $request->user() !== null && app(\App\Security\Authorization\Contracts\AuthorizationServiceInterface::class)->userHasPermission($request->user(), \App\Security\Authorization\Permission::ENROLLMENT_CREATE),
            'functions' => array_map(static fn (\App\Domain\Exams\ValueObjects\PlanFunction $f): array => [
                'code' => $f->value, 'excel' => $f->excelName(), 'category' => $f->category(), 'arg' => $f->argKind(), 'default' => $f->defaultArgument(),
                'conditional' => $f->conditional(), 'branches' => $f->branches(),
            ], \App\Domain\Exams\ValueObjects\PlanFunction::cases()),
        ]);
    }

    /** @return list<int> the ids chosen in the side panel (one or several), or none */
    private static function ids(Request $request, string $key): array
    {
        return self::idList($request, $key) ?? [];
    }

    /** The former builder page: the scheme now opens in its window on the schemes page. */
    public function show(Request $request, int $plan): RedirectResponse
    {
        $this->assertView($request);

        return redirect('/exams/schemes?scheme='.$plan);
    }

    public function store(CreateSchemeRequest $request, CreateAssessmentPlanHandler $handler, CreateSchemeFromTemplateHandler $fromTemplate): RedirectResponse
    {
        if ($request->validated('source') === 'saved') {
            $planId = (int) $fromTemplate->handle(new CreateSchemeFromTemplateCommand(
                schoolId: $this->schoolId(),
                academicYearId: (int) $request->validated('academic_year_id'),
                templateId: (int) $request->validated('template_id'),
                code: (string) $request->validated('code'),
                name: (string) $request->validated('name'),
                actorUserId: $this->userId($request),
                idempotencyKey: $this->key($request),
            ))->data['plan_id'];

            $this->afterCreate($request, $planId);

            return redirect('/exams/schemes?scheme='.$planId)->with('success', 'grading.flash.scheme_created');
        }
        $out = $handler->handle(new CreateAssessmentPlanCommand(
            schoolId: $this->schoolId(),
            academicYearId: (int) $request->validated('academic_year_id'),
            code: (string) $request->validated('code'),
            name: (string) $request->validated('name'),
            source: (string) $request->validated('source'),
            copyFromPlanId: $request->validated('copy_from_plan_id') === null ? null : (int) $request->validated('copy_from_plan_id'),
            monthsPerTerm: (int) ($request->validated('months_per_term') ?? 2),
            deliveryMode: (int) ($request->validated('delivery_mode') ?? 1),
            actorUserId: $this->userId($request),
            idempotencyKey: $this->key($request),
        ));

        $this->afterCreate($request, $out->planId);

        return redirect('/exams/schemes?scheme='.$out->planId)->with('success', 'grading.flash.scheme_created');
    }

    /** The scopes and the type chosen in the «مخطط جديد» form, applied by the scheme commands themselves. */
    private function afterCreate(CreateSchemeRequest $request, int $planId): void
    {
        $scopes = $request->validated('scopes');
        if (is_array($scopes) && $scopes !== []) {
            app(SetAssessmentPlanScopesHandler::class)->handle(new SetAssessmentPlanScopesCommand($this->schoolId(), $planId, self::toScopes($scopes), $this->userId($request), $this->key($request).'-scopes'));
        }
        $type = $request->validated('scheme_type');
        if (is_string($type) && trim($type) !== '') {
            app(RenameAssessmentPlanHandler::class)->handle(new RenameAssessmentPlanCommand($this->schoolId(), $planId, (string) $request->validated('name'), $this->userId($request), $this->key($request).'-type', null, $type));
        }
        // The form's grading settings (filled from the chosen template or scheme, then edited) win over the source's.
        $s = $request->validated('settings');
        if (is_array($s)) {
            app(SetAssessmentPlanSettingsHandler::class)->handle(new SetAssessmentPlanSettingsCommand(
                $this->schoolId(), $planId,
                isset($s['pass']) && trim((string) $s['pass']) !== '' ? (string) $s['pass'] : null,
                (int) ($s['decimals'] ?? 2),
                isset($s['max_failed_subjects']) ? (int) $s['max_failed_subjects'] : null,
                isset($s['decision_cap']) && trim((string) $s['decision_cap']) !== '' ? (string) $s['decision_cap'] : null,
                $this->userId($request), $this->key($request).'-settings',
            ));
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return list<PlanScope>
     */
    private static function toScopes(array $rows): array
    {
        $id = static fn (mixed $v): ?int => $v === null || $v === '' ? null : (int) $v;

        return array_values(array_map(static fn (array $s): PlanScope => new PlanScope(
            $id($s['branch_id'] ?? null), $id($s['department_id'] ?? null), $id($s['class_id'] ?? null), $id($s['section_id'] ?? null), $id($s['subject_id'] ?? null),
        ), $rows));
    }

    public function rename(SchemeRenameRequest $request, int $plan, RenameAssessmentPlanHandler $handler): RedirectResponse
    {
        $handler->handle(new RenameAssessmentPlanCommand($this->schoolId(), $plan, (string) $request->validated('name'), $this->userId($request), $this->key($request), null, $request->validated('scheme_type')));

        return back()->with('success', 'grading.flash.scheme_saved');
    }

    public function settings(SchemeSettingsRequest $request, int $plan, SetAssessmentPlanSettingsHandler $handler): RedirectResponse
    {
        $handler->handle(new SetAssessmentPlanSettingsCommand(
            schoolId: $this->schoolId(),
            planId: $plan,
            passScore: $request->validated('pass'),
            decimals: (int) $request->validated('decimals'),
            maxFailedSubjects: $request->validated('max_failed_subjects') === null ? null : (int) $request->validated('max_failed_subjects'),
            decisionCap: $request->validated('decision_cap'),
            actorUserId: $this->userId($request),
            idempotencyKey: $this->key($request),
        ));

        return back()->with('success', 'grading.flash.scheme_saved');
    }

    public function addItems(SchemeItemRequest $request, int $plan, AddAssessmentPlanItemsHandler $handler): RedirectResponse
    {
        $v = $request->validated();
        $titles = array_values(array_filter(array_map('strval', (array) ($v['titles'] ?? [$v['title'] ?? ''])), static fn (string $t): bool => trim($t) !== ''));
        $handler->handle(new AddAssessmentPlanItemsCommand(
            schoolId: $this->schoolId(),
            planId: $plan,
            parentId: isset($v['parent_id']) ? (int) $v['parent_id'] : null,
            titles: $titles === [] ? [''] : $titles,
            kind: (int) $v['kind'],
            termId: isset($v['term_id']) ? (int) $v['term_id'] : null,
            examTypeId: null,
            deliveryMode: isset($v['delivery_mode']) ? (int) $v['delivery_mode'] : null,
            aggregation: isset($v['aggregation']) ? (int) $v['aggregation'] : null,
            maxScore: $v['max'] ?? null,
            weight: $v['weight'] ?? null,
            actorUserId: $this->userId($request),
            idempotencyKey: $this->key($request),
            titleEn: $v['title_en'] ?? null,
            passScore: $v['pass'] ?? null,
            isRequired: (bool) ($v['is_required'] ?? true),
            componentType: isset($v['component_type']) ? (int) $v['component_type'] : null,
            function: isset($v['function_code']) ? (string) $v['function_code'] : null,
            functionArg: $v['function_arg'] ?? null,
            evaluationType: isset($v['evaluation_type']) ? (int) $v['evaluation_type'] : null,
            functionParams: isset($v['function_params']) ? (array) $v['function_params'] : null,
            sources: isset($v['sources']) ? array_map('intval', (array) $v['sources']) : null,
            isFinal: (bool) ($v['is_final'] ?? false),
            abbreviation: isset($v['abbreviation']) ? (string) $v['abbreviation'] : null,
        ));

        return back()->with('success', 'grading.flash.scheme_saved');
    }

    public function updateItem(SchemeItemRequest $request, int $plan, int $item, UpdateAssessmentPlanItemHandler $handler): RedirectResponse
    {
        $v = $request->validated();
        $handler->handle(new UpdateAssessmentPlanItemCommand(
            schoolId: $this->schoolId(),
            planId: $plan,
            itemId: $item,
            title: (string) ($v['title'] ?? ''),
            kind: (int) $v['kind'],
            termId: isset($v['term_id']) ? (int) $v['term_id'] : null,
            examTypeId: null,
            deliveryMode: isset($v['delivery_mode']) ? (int) $v['delivery_mode'] : null,
            aggregation: isset($v['aggregation']) ? (int) $v['aggregation'] : null,
            maxScore: $v['max'] ?? null,
            weight: $v['weight'] ?? null,
            actorUserId: $this->userId($request),
            idempotencyKey: $this->key($request),
            titleEn: $v['title_en'] ?? null,
            passScore: $v['pass'] ?? null,
            isRequired: (bool) ($v['is_required'] ?? true),
            componentType: isset($v['component_type']) ? (int) $v['component_type'] : null,
            function: isset($v['function_code']) ? (string) $v['function_code'] : null,
            functionArg: $v['function_arg'] ?? null,
            evaluationType: isset($v['evaluation_type']) ? (int) $v['evaluation_type'] : null,
            functionParams: isset($v['function_params']) ? (array) $v['function_params'] : null,
            sources: isset($v['sources']) ? array_map('intval', (array) $v['sources']) : null,
            isFinal: (bool) ($v['is_final'] ?? false),
            abbreviation: isset($v['abbreviation']) ? (string) $v['abbreviation'] : null,
        ));

        return back()->with('success', 'grading.flash.scheme_saved');
    }

    public function moveItem(SchemeMoveRequest $request, int $plan, int $item, MoveAssessmentPlanItemHandler $handler): RedirectResponse
    {
        $handler->handle(new MoveAssessmentPlanItemCommand(
            $this->schoolId(), $plan, $item,
            $request->validated('parent_id') === null ? null : (int) $request->validated('parent_id'),
            (int) $request->validated('position'),
            $this->userId($request), $this->key($request),
        ));

        return back()->with('success', 'grading.flash.scheme_saved');
    }

    public function removeItem(SchemeActionRequest $request, int $plan, int $item, RemoveAssessmentPlanItemHandler $handler): RedirectResponse
    {
        $handler->handle(new RemoveAssessmentPlanItemCommand($this->schoolId(), $plan, $item, $this->userId($request), $this->key($request)));

        return back()->with('success', 'grading.flash.scheme_saved');
    }

    public function scopes(SchemeScopesRequest $request, int $plan, SetAssessmentPlanScopesHandler $handler): RedirectResponse
    {
        $id = static fn (mixed $v): ?int => $v === null || $v === '' ? null : (int) $v;
        $scopes = array_map(static fn (array $s): PlanScope => new PlanScope(
            $id($s['branch_id'] ?? null), $id($s['department_id'] ?? null), $id($s['class_id'] ?? null), $id($s['section_id'] ?? null), $id($s['subject_id'] ?? null),
        ), (array) $request->validated('scopes'));
        $handler->handle(new SetAssessmentPlanScopesCommand($this->schoolId(), $plan, $scopes, $this->userId($request), $this->key($request)));

        return back()->with('success', 'grading.flash.scheme_saved');
    }

    public function activate(SchemeActionRequest $request, int $plan, ActivateAssessmentPlanHandler $handler): RedirectResponse
    {
        $handler->handle(new ActivateAssessmentPlanCommand($this->schoolId(), $plan, $this->userId($request), $this->key($request)));

        return back()->with('success', 'grading.flash.scheme_activated');
    }

    public function retire(SchemeActionRequest $request, int $plan, RetireAssessmentPlanHandler $handler): RedirectResponse
    {
        $handler->handle(new RetireAssessmentPlanCommand($this->schoolId(), $plan, $this->userId($request), $this->key($request)));

        return back()->with('success', 'grading.flash.scheme_retired');
    }

    public function version(SchemeActionRequest $request, int $plan, NewAssessmentPlanVersionHandler $handler): RedirectResponse
    {
        $out = $handler->handle(new NewAssessmentPlanVersionCommand($this->schoolId(), $plan, $this->userId($request), $this->key($request)));

        return redirect('/exams/schemes?scheme='.$out->planId)->with('success', 'grading.flash.scheme_versioned');
    }

    /**
     * Deletes the chosen draft schemes that were never used; an active, inactive or used one is kept and reported
     * (owner's request, 2026-12-03). Each deletion is its own command (its own checks and audit).
     */
    public function destroy(SchemeDeleteRequest $request, DeleteAssessmentPlanHandler $handler): RedirectResponse
    {
        $deleted = 0;
        $refused = 0;
        foreach (array_unique(array_map('intval', (array) $request->validated('ids'))) as $i => $planId) {
            try {
                $handler->handle(new DeleteAssessmentPlanCommand($this->schoolId(), $planId, $this->userId($request), $this->key($request).'-'.$i));
                $deleted++;
            } catch (SisDomainException) {
                $refused++;
            }
        }

        return $deleted > 0
            ? back()->with('success', 'grading.flash.schemes_deleted?deleted='.$deleted.'&refused='.$refused)
            : back()->with('error', 'grading.flash.schemes_not_deleted');
    }

    /** «حفظ كقالب» (from a scheme, new or over a template) and renaming a template. */
    public function saveTemplate(SchemeTemplateRequest $request, SaveSchemeTemplateHandler $handler): RedirectResponse
    {
        $handler->handle(new SaveSchemeTemplateCommand(
            schoolId: $this->schoolId(),
            planId: $request->validated('plan_id') === null ? null : (int) $request->validated('plan_id'),
            templateId: $request->validated('template_id') === null ? null : (int) $request->validated('template_id'),
            name: (string) $request->validated('name'),
            description: $request->validated('description'),
            actorUserId: $this->userId($request),
            idempotencyKey: $this->key($request),
            tree: $request->validated('tree'),
            settings: $request->validated('settings'),
        ));

        return back()->with('success', 'grading.flash.template_saved');
    }

    /** «إضافة نوع المكوّن» / «إضافة نوع التقويم»: add, rename or archive one of the school's types. */
    public function saveType(GradingItemTypeRequest $request, SaveGradingItemTypeHandler $handler): RedirectResponse
    {
        $handler->handle(new SaveGradingItemTypeCommand(
            schoolId: $this->schoolId(),
            category: (int) $request->validated('category'),
            typeId: $request->validated('type_id') === null ? null : (int) $request->validated('type_id'),
            name: (string) ($request->validated('name') ?? ''),
            archive: (bool) ($request->validated('archive') ?? false),
            builtInCode: $request->validated('built_in_code') === null ? null : (int) $request->validated('built_in_code'),
            code: $request->validated('code') === null ? null : (int) $request->validated('code'),
            actorUserId: $this->userId($request),
            idempotencyKey: $this->key($request),
        ));

        return back()->with('success', 'grading.flash.type_saved');
    }

    /** «الفصول الدراسية»: the year's terms, saved as one list (shared by every school, owner's decision 2026-12-04). */
    public function saveTerms(GradingTermsRequest $request, SaveAcademicTermsHandler $handler): RedirectResponse
    {
        $out = $handler->handle(new SaveAcademicTermsCommand(
            academicYearId: (int) $request->validated('academic_year_id'),
            terms: array_map(static fn (array $t): array => [
                'id' => isset($t['id']) ? (int) $t['id'] : null,
                'code' => (string) $t['code'],
                'name' => (string) $t['name'],
                'order' => (int) $t['order'],
                'start' => (string) $t['start'],
                'end' => (string) $t['end'],
            ], (array) $request->validated('terms')),
            actorUserId: $this->userId($request),
            idempotencyKey: $this->key($request),
        ));

        return back()->with('success', 'grading.flash.terms_saved?added='.$out->added.'&changed='.$out->changed.'&stopped='.$out->stopped);
    }

    /** «نسخ القالب»: one or several copies of a template. */
    public function copyTemplate(SchemeTemplateCopyRequest $request, CopySchemeTemplateHandler $handler): RedirectResponse
    {
        $out = $handler->handle(new CopySchemeTemplateCommand($this->schoolId(), (int) $request->validated('template_id'), (int) $request->validated('copies'), $this->userId($request), $this->key($request)))->data;

        return back()->with('success', 'grading.flash.templates_copied?count='.count((array) ($out['template_ids'] ?? [])));
    }

    public function deleteTemplates(SchemeTemplateDeleteRequest $request, DeleteSchemeTemplatesHandler $handler): RedirectResponse
    {
        $out = $handler->handle(new DeleteSchemeTemplatesCommand($this->schoolId(), array_map('intval', (array) $request->validated('ids')), $this->userId($request), $this->key($request)))->data;

        return back()->with('success', 'grading.flash.templates_deleted?count='.($out['archived'] ?? 0));
    }

    private function key(Request $request): string
    {
        return (string) $request->header('X-Idempotency-Key');
    }
}
