import { FileSignature, LayoutList, Printer, UsersRound } from 'lucide-react';
import { useMemo, useRef, useState } from 'react';
import { selectionGroup } from '@/components/attendance/attendance-chrome';
import { useCommitteeSections, useCommitteeShell, visitWith, type CommitteeRow, type DeadlineRow, type SheetRow } from '@/components/committee/committee-chrome';
import AppLogo from '@/components/app-logo';
import type { PanelGroup } from '@/components/grading/grading-chrome';
import type { PageRibbonGroup } from '@/components/sis/page-ribbon-context';
import { SystemModulePage, useSystemModuleRibbon } from '@/components/sis/system-module-page';
import AppLayout from '@/layouts/app-layout';
import { printSheet } from '@/lib/print-sheet';
import { t } from '@/i18n';
import type { BreadcrumbItem } from '@/types';

type MemberRow = { id: number; name: string; code: string | null; role: number; from: string };
type TeacherRow = { id: number; name: string; code: string | null; sheets: number; approved: number; in_review: number; draft: number; late: number; corrections: number; extensions: number; percent: number };
type Props = {
    heading: { school: string | null; year: string | null };
    committees: CommitteeRow[];
    committee: CommitteeRow | null;
    members: MemberRow[];
    teachers: TeacherRow[];
    corrections: SheetRow[];
    deadlines: DeadlineRow[];
    printedAt: string;
};

const PARTS = ['members', 'summary', 'teachers', 'corrections', 'deadlines', 'decisions'] as const;
type Part = (typeof PARTS)[number];

export default function CommitteeMinutes(props: Props) {
    const c = t().committee;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: c.title, href: '/committee' },
        { title: c.sections.minutes, href: '/committee/minutes' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <MinutesContent {...props} />
        </AppLayout>
    );
}

const LTR = ({ children }: { children: React.ReactNode }) => <span dir="ltr">{children}</span>;

/**
 * «محضر اللجنة» (owner's request, 2026-12-10): the committee's minutes for the year, laid out as an official sheet —
 * the heading, the members, the sheets' figures, each teacher's account, the sheets sent back for correction, the
 * deadlines, the committee's decisions (typed before printing) and a signature line for each member in service.
 */
function MinutesContent({ heading, committees, committee, members, teachers, corrections, deadlines, printedAt }: Props) {
    const c = t().committee;
    const m = c.minutes;
    const col = c.cols;
    const sections = useCommitteeSections();
    const shell = useCommitteeShell();
    const counts = shell?.counts ?? {};
    const sheetRef = useRef<HTMLElement | null>(null);
    const [hidden, setHidden] = useState<Part[]>([]);
    const shown = (part: Part) => !hidden.includes(part);
    const title = committee ? `${m.title} — ${committee.name}` : m.title;
    const print = () => printSheet(sheetRef.current, title, shown('teachers'));

    const edit = useMemo(
        (): PageRibbonGroup[] => [
            selectionGroup('committee-minutes-sel', [], () => undefined, null, {
                extra: [{ id: 'committee-minutes-print', label: m.print, icon: Printer, iconTone: 'steel', disabled: committee === null, onSelect: print }],
            }),
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [committee?.id, hidden],
    );
    useSystemModuleRibbon('committee-minutes', c.title, sections, 'minutes', { edit, print });

    const partLabels: Record<Part, string> = {
        members: m.members,
        summary: m.summary,
        teachers: m.teachers,
        corrections: m.corrections,
        deadlines: m.deadlines,
        decisions: m.decisions,
    };
    const panel: PanelGroup[] = [
        {
            id: 'minutes-committee',
            title: m.chooseCommittee,
            icon: UsersRound,
            tone: 'authority',
            single: true,
            items: committees.map((k) => ({
                key: `minutes-committee-${k.id}`,
                label: k.status === 1 ? k.name : `${k.name} (${c.committeeStatus[2]})`,
                active: committee?.id === k.id,
                onSelect: () => committee?.id !== k.id && visitWith('/committee/minutes', { academic_year_id: shell?.yearId }, { committee_id: k.id }),
            })),
        },
        {
            id: 'minutes-parts',
            title: m.parts,
            icon: LayoutList,
            tone: 'violet',
            onSelectAll: hidden.length === 0 ? undefined : () => setHidden([]),
            onClear: hidden.length === PARTS.length ? undefined : () => setHidden([...PARTS]),
            items: PARTS.map((part) => ({
                key: `minutes-part-${part}`,
                label: partLabels[part],
                active: shown(part),
                onSelect: () => setHidden(shown(part) ? [...hidden, part] : hidden.filter((x) => x !== part)),
            })),
        },
    ];

    const summary: Array<[string, number]> = [
        [c.kpi.sheets, counts.sheets ?? 0],
        [c.kpi.approved, counts.approved ?? 0],
        [c.kpi.inReview, counts.in_review ?? 0],
        [c.kpi.draft, counts.draft ?? 0],
        [c.kpi.late, counts.late ?? 0],
        [c.kpi.audited, counts.audited ?? 0],
        [c.kpi.correction, counts.correction ?? 0],
        [c.kpi.extensions, counts.extensions ?? 0],
    ];
    const activeDeadlines = deadlines.filter((d) => d.state !== 4);
    const year = heading.year ?? '';

    return (
        <SystemModulePage title={c.sections.minutes} homeHref="/committee" label={c.title} sections={sections} current="minutes" panel={panel}>
            <div className="sis-student-result sis-grading-smooth" dir="rtl" lang="ar">
                {committee === null ? (
                    <p className="sis-student-result__empty">{m.noCommittee}</p>
                ) : (
                    <article ref={sheetRef} className="sis-student-result__sheet sis-committee-minutes">
                        <header className="sis-student-result__head">
                            <div className="sis-student-result__brand">
                                <AppLogo tone="on-light" />
                                <span>{heading.school ?? c.none}</span>
                            </div>
                            <h1 className="sis-student-result__title">
                                {m.title}
                                <span className="sis-student-result__subtitle">
                                    {committee.name}
                                    {year ? (
                                        <>
                                            {' — '}
                                            <LTR>{year}</LTR>
                                        </>
                                    ) : null}
                                </span>
                            </h1>
                        </header>

                        <dl className="sis-student-result__info">
                            <div>
                                <dt>{m.committee}</dt>
                                <dd>{committee.name}</dd>
                            </div>
                            <div>
                                <dt>{m.kind}</dt>
                                <dd>{c.kind[committee.kind] ?? c.none}</dd>
                            </div>
                            <div>
                                <dt>{m.decree}</dt>
                                <dd>
                                    <LTR>{committee.decree_no ?? c.none}</LTR>
                                </dd>
                            </div>
                            <div>
                                <dt>{m.formed}</dt>
                                <dd>
                                    <LTR>{committee.formed_on}</LTR>
                                </dd>
                            </div>
                            <div>
                                <dt>{m.year}</dt>
                                <dd>
                                    <LTR>{year || c.none}</LTR>
                                </dd>
                            </div>
                            <div>
                                <dt>{m.meetingDate}</dt>
                                <dd>
                                    <LTR>{printedAt}</LTR>
                                </dd>
                            </div>
                        </dl>

                        <p className="sis-committee-minutes__opening">{m.opening.replace(':date', printedAt).replace(':year', year)}</p>

                        {shown('members') ? (
                            <section className="sis-student-result__part">
                                <h2>{m.members}</h2>
                                {members.length === 0 ? (
                                    <p className="sis-student-result__empty">{m.noMembers}</p>
                                ) : (
                                    <table className="sis-student-result__table">
                                        <thead>
                                            <tr>
                                                <th>#</th>
                                                <th className="is-text">{col.member}</th>
                                                <th>{col.code}</th>
                                                <th>{col.role}</th>
                                                <th>{col.from}</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {members.map((x, i) => (
                                                <tr key={x.id}>
                                                    <td>{i + 1}</td>
                                                    <td className="is-text">{x.name}</td>
                                                    <td>
                                                        <LTR>{x.code ?? c.none}</LTR>
                                                    </td>
                                                    <td>{c.role[x.role] ?? c.none}</td>
                                                    <td>
                                                        <LTR>{x.from}</LTR>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                )}
                            </section>
                        ) : null}

                        {shown('summary') ? (
                            <section className="sis-student-result__part">
                                <h2>{m.summary}</h2>
                                <table className="sis-student-result__table sis-student-result__table--narrow">
                                    <thead>
                                        <tr>
                                            <th className="is-text">{col.kpi}</th>
                                            <th>{col.value}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {summary.map(([label, value]) => (
                                            <tr key={label}>
                                                <td className="is-label">{label}</td>
                                                <td>
                                                    <LTR>{value}</LTR>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </section>
                        ) : null}

                        {shown('teachers') ? (
                            <section className="sis-student-result__part">
                                <h2>{m.teachers}</h2>
                                <table className="sis-student-result__table">
                                    <thead>
                                        <tr>
                                            <th>#</th>
                                            <th className="is-text">{col.teacher}</th>
                                            <th>{col.sheets}</th>
                                            <th>{col.approved}</th>
                                            <th>{col.inReview}</th>
                                            <th>{col.draft}</th>
                                            <th>{col.late}</th>
                                            <th>{col.corrections}</th>
                                            <th>{col.extensions}</th>
                                            <th>{col.approvedShare}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {teachers.map((x, i) => (
                                            <tr key={x.id}>
                                                <td>{i + 1}</td>
                                                <td className="is-text">{x.name}</td>
                                                <td>{x.sheets}</td>
                                                <td>{x.approved}</td>
                                                <td>{x.in_review}</td>
                                                <td>{x.draft}</td>
                                                <td className={x.late > 0 ? 'sis-student-result__status--2' : undefined}>{x.late}</td>
                                                <td className={x.corrections > 0 ? 'sis-student-result__status--2' : undefined}>{x.corrections}</td>
                                                <td>{x.extensions}</td>
                                                <td>
                                                    <LTR>{x.percent}%</LTR>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </section>
                        ) : null}

                        {shown('corrections') ? (
                            <section className="sis-student-result__part">
                                <h2>{m.corrections}</h2>
                                {corrections.length === 0 ? (
                                    <p className="sis-student-result__empty">{m.noCorrections}</p>
                                ) : (
                                    <table className="sis-student-result__table">
                                        <thead>
                                            <tr>
                                                <th>#</th>
                                                <th className="is-text">{col.subject}</th>
                                                <th>{col.className}</th>
                                                <th>{col.section}</th>
                                                <th>{col.period}</th>
                                                <th className="is-text">{col.teachers}</th>
                                                <th className="is-text">{col.auditNote}</th>
                                                <th>{col.sheetStatus}</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {corrections.map((x, i) => (
                                                <tr key={x.id}>
                                                    <td>{i + 1}</td>
                                                    <td className="is-text">{x.subject}</td>
                                                    <td>{x.class_name}</td>
                                                    <td>{x.section}</td>
                                                    <td>{x.item}</td>
                                                    <td className="is-text">{x.teachers ?? c.none}</td>
                                                    <td className="is-text">{x.audit?.note ?? c.none}</td>
                                                    <td>{c.sheetStatus[x.status] ?? c.none}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                )}
                            </section>
                        ) : null}

                        {shown('deadlines') && activeDeadlines.length > 0 ? (
                            <section className="sis-student-result__part">
                                <h2>{m.deadlines}</h2>
                                <table className="sis-student-result__table">
                                    <thead>
                                        <tr>
                                            <th>#</th>
                                            <th className="is-text">{col.title}</th>
                                            <th className="is-text">{col.subject}</th>
                                            <th>{col.closes}</th>
                                            <th>{col.submit}</th>
                                            <th>{col.state}</th>
                                            <th>{col.extensions}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {activeDeadlines.map((d, i) => (
                                            <tr key={d.id}>
                                                <td>{i + 1}</td>
                                                <td className="is-text">{d.title}</td>
                                                <td className="is-text">{[d.item, d.subject, d.class_name, d.section].filter(Boolean).join(' · ') || c.all}</td>
                                                <td>
                                                    <LTR>{d.closes_at}</LTR>
                                                </td>
                                                <td>
                                                    <LTR>{d.submit_by ?? c.none}</LTR>
                                                </td>
                                                <td>{c.deadlineState[d.state]}</td>
                                                <td>{d.extensions}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </section>
                        ) : null}

                        {shown('decisions') ? (
                            <section className="sis-student-result__part">
                                <h2>{m.decisions}</h2>
                                <div className="sis-committee-minutes__decisions" contentEditable suppressContentEditableWarning role="textbox" aria-multiline="true" aria-label={m.decisions} data-placeholder={m.decisionsHint} />
                            </section>
                        ) : null}

                        <section className="sis-student-result__part sis-committee-minutes__signatures">
                            <h2>{m.signatures}</h2>
                            <div className="sis-committee-minutes__sign-grid">
                                {members.map((x) => (
                                    <div key={x.id} className="sis-committee-minutes__sign">
                                        <strong>{c.role[x.role]}</strong>
                                        <span>{x.name}</span>
                                        <span className="sis-committee-minutes__line">{m.signature}</span>
                                        <span className="sis-committee-minutes__line">{m.date}</span>
                                    </div>
                                ))}
                            </div>
                        </section>
                        <p className="sis-committee-minutes__footer">
                            <FileSignature className="inline size-3.5" aria-hidden /> {m.footer.replace(':date', printedAt)}
                        </p>
                    </article>
                )}
            </div>
        </SystemModulePage>
    );
}
