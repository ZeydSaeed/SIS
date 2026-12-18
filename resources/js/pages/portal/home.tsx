import { CalendarDays, Hash, Printer } from 'lucide-react';
import { CommitteeDesk, type Desk } from '@/components/portal/committee-desk';
import { TeacherEntry, type Teaching } from '@/components/portal/teacher-entry';
import { t } from '@/i18n';
import PortalLayout, { type PortalInfo } from '@/layouts/portal-layout';

type Cell = { value: string | null; incomplete: boolean; published_at: string } | null;

type PublishedLine = {
    term_name: string;
    subject_name: string;
    value: string | null;
    incomplete: boolean;
    published_at: string;
    max?: string | null;
    status?: number | null;
};

type PublishedEnrollment = {
    enrollment_id: number;
    year_name: string;
    class_name: string;
    annual: Cell;
    gpa: Cell;
    terms: PublishedLine[];
};

type Props = {
    portal: PortalInfo;
    profile: {
        name: string;
        code: string;
        school: string;
        year: string | null;
        lines: Array<{ label: string; value: string }>;
    };
    results?: PublishedEnrollment[];
    /** The teacher's «موادي» (DEC-086); null on the student's page. */
    teaching?: Teaching | null;
    /** The committee desk (DEC-088); null elsewhere. */
    desk?: Desk | null;
};

/** «75.00» → «75», «12.50» → «12.5»; a word value («غ»، «م») stays as it is. */
function mark(value: string | null | undefined): string {
    if (value === null || value === undefined || value === '') {
        return '—';
    }
    const n = Number(value);

    return Number.isFinite(n) ? String(Math.round(n * 100) / 100) : value;
}

/** The publications of one enrollment, grouped by period in the order they were published. */
function byPeriod(lines: PublishedLine[]): Array<{ title: string; publishedAt: string; lines: PublishedLine[] }> {
    const groups = new Map<string, { title: string; publishedAt: string; lines: PublishedLine[] }>();
    for (const line of lines) {
        const group = groups.get(line.term_name) ?? { title: line.term_name, publishedAt: line.published_at, lines: [] };
        group.lines.push(line);
        groups.set(line.term_name, group);
    }

    return [...groups.values()];
}

const FAILED = 2;

/**
 * A portal's own page (PD-038): the holder's name, code and this year's placement (student) or teaching (teacher).
 * Nothing sensitive is shown, since the code alone opens it. Phase 3: the student's OFFICIALLY PUBLISHED results
 * (each publication a card: period, subject, mark / maximum, and on the final result the subject's status).
 */
export default function PortalHome({ portal, profile, results = [], teaching = null, desk = null }: Props) {
    const h = t().portal.home;
    const r = t().portal.results;
    const statusLabel = t().grading.resultStatus;
    const date = new Intl.DateTimeFormat('ar', { dateStyle: 'medium', numberingSystem: 'latn' });

    return (
        <PortalLayout portal={portal} title={profile.name} holderName={profile.name}>
            <div className="flex flex-col gap-4">
                <section className="rounded-lg border border-(--sis-mist)/40 bg-white p-4 shadow-sm sm:p-6">
                    <h1 className="text-xl font-semibold wrap-break-word sm:text-2xl">{profile.name}</h1>
                    <div className="mt-3 flex flex-wrap gap-x-6 gap-y-2 text-sm text-(--sis-steel)">
                        <span className="inline-flex items-center gap-1.5">
                            <Hash className="size-4" aria-hidden />
                            <span className="sr-only">{h.code}</span>
                            <span dir="ltr" className="font-mono">{profile.code}</span>
                        </span>
                        {profile.year !== null ? (
                            <span className="inline-flex items-center gap-1.5">
                                <CalendarDays className="size-4" aria-hidden />
                                {/* The year's own name already reads «السنة الدراسية 2026-2027». */}
                                <span>{profile.year}</span>
                            </span>
                        ) : null}
                    </div>

                    {profile.lines.length > 0 ? (
                        <dl className="mt-5 grid grid-cols-1 gap-3 sm:grid-cols-2">
                            {profile.lines.map((line) => (
                                <div key={line.label} className="rounded-md bg-(--sis-pearl)/60 p-3">
                                    <dt className="text-xs text-(--sis-steel)">{h.lines[line.label] ?? line.label}</dt>
                                    <dd className="mt-1 font-medium wrap-break-word">{line.value}</dd>
                                </div>
                            ))}
                        </dl>
                    ) : null}
                </section>

                {portal.kind === 'committee' && desk ? (
                    <CommitteeDesk desk={desk} homePath={`${portal.path}/home`} />
                ) : portal.kind === 'teacher' && teaching ? (
                    <TeacherEntry teaching={teaching} homePath={`${portal.path}/home`} />
                ) : portal.kind === 'student' && results.length > 0 ? (
                    <>
                        <div className="flex items-center justify-between gap-3 print:hidden">
                            <h2 className="text-lg font-semibold">{r.title}</h2>
                            <button
                                type="button"
                                onClick={() => window.print()}
                                className="inline-flex min-h-10 items-center gap-2 rounded-md border border-(--sis-mist) bg-white px-3 text-sm hover:bg-(--sis-pearl)"
                            >
                                <Printer className="size-4" aria-hidden />
                                {r.print}
                            </button>
                        </div>
                        {results.map((enrollment) => (
                            <div key={enrollment.enrollment_id} className="flex flex-col gap-4">
                                {results.length > 1 ? (
                                    <p className="text-sm font-medium text-(--sis-steel)">
                                        {enrollment.year_name} · {enrollment.class_name}
                                    </p>
                                ) : null}

                                {byPeriod(enrollment.terms).map((group) => (
                                    <section
                                        key={group.title}
                                        className="overflow-hidden rounded-lg border border-(--sis-mist)/40 bg-white shadow-sm break-inside-avoid"
                                    >
                                        <header className="flex flex-wrap items-baseline justify-between gap-2 bg-(--sis-steel) px-4 py-3 text-white">
                                            <h3 className="font-semibold">{group.title}</h3>
                                            <span className="text-xs text-white/80">
                                                {r.publishedOn} {date.format(new Date(group.publishedAt))}
                                            </span>
                                        </header>
                                        <ul className="divide-y divide-(--sis-pearl)">
                                            {group.lines.map((line) => {
                                                const failed = line.status === FAILED;

                                                return (
                                                    <li key={line.subject_name} className="flex items-center gap-3 px-4 py-3">
                                                        <span className="min-w-0 flex-1 wrap-break-word">{line.subject_name}</span>
                                                        {line.status !== null && line.status !== undefined ? (
                                                            <span
                                                                className={`shrink-0 rounded-full px-2 py-0.5 text-xs ${failed ? 'bg-red-50 text-red-800' : 'bg-(--sis-pearl) text-(--sis-oxford)'}`}
                                                            >
                                                                {statusLabel[line.status] ?? ''}
                                                            </span>
                                                        ) : null}
                                                        <span
                                                            dir="ltr"
                                                            className={`shrink-0 text-start font-semibold tabular-nums ${failed ? 'text-red-700' : ''}`}
                                                        >
                                                            {line.incomplete ? r.incomplete : mark(line.value)}
                                                            {line.max ? (
                                                                <span className="font-normal text-(--sis-steel)"> / {mark(line.max)}</span>
                                                            ) : null}
                                                        </span>
                                                    </li>
                                                );
                                            })}
                                        </ul>
                                    </section>
                                ))}

                                {enrollment.annual !== null || enrollment.gpa !== null ? (
                                    <dl className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                        {(
                                            [
                                                ['annual', r.annual, enrollment.annual],
                                                ['gpa', r.gpa, enrollment.gpa],
                                            ] as const
                                        ).map(([key, label, cell]) =>
                                            cell !== null ? (
                                                <div key={key} className="rounded-lg border border-(--sis-mist)/40 bg-white p-4">
                                                    <dt className="text-xs text-(--sis-steel)">{label}</dt>
                                                    <dd dir="ltr" className="mt-1 text-start text-xl font-semibold tabular-nums">
                                                        {cell.incomplete ? r.incomplete : mark(cell.value)}
                                                    </dd>
                                                </div>
                                            ) : null,
                                        )}
                                    </dl>
                                ) : null}
                            </div>
                        ))}
                    </>
                ) : (
                    <section className="rounded-lg border border-dashed border-(--sis-mist) p-4 text-center text-sm text-(--sis-steel) sm:p-6">
                        {h.soon[portal.kind]}
                    </section>
                )}
            </div>
        </PortalLayout>
    );
}
