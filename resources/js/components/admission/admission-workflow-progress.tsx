import type { LucideIcon } from 'lucide-react';
import {
    CheckCircle2,
    ClipboardList,
    Clock3,
    FilePen,
    FilePlus2,
    MessagesSquare,
    Send,
    UserMinus,
    XCircle,
} from 'lucide-react';
import type {
    AdmissionWorkflowProgress as WorkflowProgressData,
} from '@/components/admission/admission-workspace';
import { t } from '@/i18n';

export type AdmissionWorkflowStep = { status: number; key: string };

type StageVisual = {
    status: number;
    label: string;
    icon: LucideIcon;
    percent: number;
    count: number;
    tone: 'light' | 'dark';
};

const ADMISSION_REQUEST_STEP: AdmissionWorkflowStep = { status: 0, key: 'AdmissionRequest' };

const STAGE_ICONS: Record<number, LucideIcon> = {
    0: FilePlus2,
    1: FilePen,
    2: Send,
    3: ClipboardList,
    4: MessagesSquare,
    5: Clock3,
    6: CheckCircle2,
    7: XCircle,
    8: UserMinus,
};

/** Stages with light backgrounds use dark text; dark backgrounds use white. */
const STAGE_TONE: Record<number, 'light' | 'dark'> = {
    0: 'dark',
    2: 'light',
    3: 'light',
    4: 'dark',
    5: 'light',
    6: 'dark',
    7: 'dark',
    8: 'dark',
};

function labelForStatus(status: number): string {
    const i18n = t().admission;
    const map: Record<number, string> = {
        0: i18n.statusAdmissionRequest,
        1: i18n.statusDraft,
        2: i18n.statusSubmitted,
        3: i18n.statusUnderReview,
        4: i18n.statusInterview,
        5: i18n.statusWaitlisted,
        6: i18n.statusAcceptedStudents,
        7: i18n.statusRejected,
        8: i18n.statusWithdrawn,
        9: i18n.statusConverted,
    };
    return map[status] ?? String(status);
}

function clampPercent(value: number): number {
    if (value < 0) {
        return 0;
    }
    if (value > 100) {
        return 100;
    }

    return Math.round(value);
}

function percentForStatus(status: number, progress: WorkflowProgressData): number {
    const match = progress.stages.find((stage) => stage.status === status);

    return clampPercent(match?.percent ?? 0);
}

function countForStatus(status: number, progress: WorkflowProgressData): number {
    const match = progress.stages.find((stage) => stage.status === status);
    const count = match?.count ?? 0;

    return count < 0 ? 0 : Math.round(count);
}

/** One stage as the bar shows it (label, icon, count) — the admission rail reads the same. */
export function admissionStageVisual(status: number, progress: WorkflowProgressData | undefined): StageVisual {
    const data = progress ?? { overall_percent: 0, stages: [] };

    return {
        status,
        label: labelForStatus(status),
        icon: STAGE_ICONS[status] ?? ClipboardList,
        percent: percentForStatus(status, data),
        count: countForStatus(status, data),
        tone: STAGE_TONE[status] ?? 'light',
    };
}

/** The stages the bar shows, in its order («طلب قبول» first). */
export function admissionDisplaySteps(steps: AdmissionWorkflowStep[]): AdmissionWorkflowStep[] {
    const ribbonSteps = steps.filter(
        (step) => step.status !== 1 && step.status !== 7 && step.status !== 8 && step.status !== 9,
    );

    return ribbonSteps[0]?.status === ADMISSION_REQUEST_STEP.status ? ribbonSteps : [ADMISSION_REQUEST_STEP, ...ribbonSteps];
}

function buildStages(
    steps: AdmissionWorkflowStep[],
    progress: WorkflowProgressData,
): StageVisual[] {
    return steps.map((step) => admissionStageVisual(step.status, progress));
}

type Props = {
    steps: AdmissionWorkflowStep[];
    progress?: WorkflowProgressData;
    activeStatus?: number | null;
    onStageSelect?: (status: number) => void;
};

/** Segmented RTL admission workflow — each stage is an actionable button. */
export function AdmissionWorkflowProgress({
    steps,
    progress,
    activeStatus = null,
    onStageSelect,
}: Props) {
    const i18n = t();
    const displaySteps = admissionDisplaySteps(steps);
    const stages = buildStages(displaySteps, progress ?? { overall_percent: 0, stages: [] });
    const overallPercent = clampPercent(progress?.overall_percent ?? 0);

    return (
        <section aria-label={i18n.admission.workflowTitle} className="sis-admission-progress flex flex-col">
            <ol className="sis-admission-progress__track" dir="rtl">
                {stages.map((stage) => {
                    const Icon = stage.icon;
                    const isActive = activeStatus === stage.status;

                    return (
                        <li key={stage.status} className="sis-admission-progress__item">
                            <button
                                type="button"
                                className={`sis-admission-progress__segment sis-admission-progress__segment--status-${stage.status} sis-admission-progress__segment--tone-${stage.tone}${isActive ? ' sis-admission-progress__segment--active' : ''}`}
                                aria-label={`${stage.label} ${stage.count}`}
                                aria-pressed={isActive}
                                aria-current={isActive ? 'true' : undefined}
                                data-active={isActive ? 'true' : undefined}
                                title={
                                    stage.status === 0
                                        ? i18n.admission.draftDialogTitle
                                        : stage.status === 6
                                            ? i18n.admission.acceptedStudentsDialogTitle
                                            : i18n.admission.stageFilterHint
                                }
                                onClick={() => onStageSelect?.(stage.status)}
                            >
                                <span
                                    className="sis-admission-progress__fill"
                                    style={{ width: `${stage.percent}%` }}
                                    aria-hidden="true"
                                />
                                <span className="sis-admission-progress__content">
                                    <Icon className="sis-admission-progress__icon" aria-hidden="true" />
                                    <span className="sis-admission-progress__label">{stage.label}</span>
                                    <span className="sis-admission-progress__count" dir="ltr">
                                        {stage.count}
                                    </span>
                                </span>
                            </button>
                        </li>
                    );
                })}
            </ol>

            <div className="sis-admission-progress__overall-block">
                <div
                    className="sis-admission-progress__overall-track"
                    role="progressbar"
                    aria-label={i18n.admission.overallProgress}
                    aria-valuemin={0}
                    aria-valuemax={100}
                    aria-valuenow={overallPercent}
                    data-contrast={overallPercent >= 45 ? 'light' : 'dark'}
                    dir="rtl"
                >
                    <span
                        className="sis-admission-progress__overall-fill"
                        style={{ width: `${overallPercent}%` }}
                    />
                    <span className="sis-admission-progress__overall-value" dir="ltr">
                        {overallPercent}%
                    </span>
                </div>
            </div>
        </section>
    );
}
