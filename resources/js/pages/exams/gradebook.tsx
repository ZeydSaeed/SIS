import { router } from '@inertiajs/react';
import {
    CheckCheck,
    ClipboardCheck,
    Eraser,
    FileUp,
    ArrowDownToLine,
    ArrowUpToLine,
    Columns3,
    Eye,
    EyeOff,
    History,
    Lock,
    LockOpen,
    MoveHorizontal,
    PanelTop,
    RotateCcw,
    PencilLine,
    Save,
    Send,
    SearchCheck,
    Undo2,
    UserX,
    X,
} from 'lucide-react';
import { useEffect, useMemo, useState, type ClipboardEvent, type KeyboardEvent } from 'react';
import {
    AttendanceTable,
    useAttendanceHomeFilters,
    useAttendanceSelection,
    useYearFilterSpec,
    visitWith,
    type AttendanceColumn,
} from '@/components/attendance/attendance-chrome';
import { RegisterHeadingSheet, type HeadingTemplate } from '@/components/grading/register-heading';
import { GradingPage, GradingWindow, gradingPost, markText, STATUS_TONE, useGradingAbility, useGradingRibbon, usePlaceFilters, useGradeFormat, type PanelGroup, useGradingMessages, chosenIds, oneId, visitFilters } from '@/components/grading/grading-chrome';
import { RegistryListField, RegistryTextField } from '@/components/organization/registry-sheet';
import { usePageError } from '@/components/sis/page-error-context';
import type { PageRibbonCommand, PageRibbonGroup } from '@/components/sis/page-ribbon-context';
import { useRememberedSettings } from '@/components/grading/remembered-settings';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/i18n';
import { resolveUiMessage } from '@/lib/resolve-ui-message';
import type { BreadcrumbItem } from '@/types';

type Column = { id: number; title: string; title_en: string | null; max: string; pass: string | null; required: boolean; component: number | null };
type Cell = { value: string; finalized: boolean; editable: boolean; grade_id: number | null };
type Row = { enrollment_id: number; name: string; code: string | null; cells: Record<string, Cell> };
type SheetEvent = { id: number; action: number; from_status: number | null; to_status: number; note: string | null; affected: number; at: string; actor: string | null };
type Sheet = {
    plan: { id: number; name: string; version: number; decimals: number };
    period: { id: number; title: string; max: string };
    columns: Column[];
    rows: Row[];
    sheet: { id: number; submitted_name: string | null; approved_name: string | null; last_note: string | null } | null;
    status: number;
    lock_version: number | null;
    events: SheetEvent[];
    steps: string[];
    can_correct: boolean;
    stats: { students: number; columns: number; missing: number };
};
type Picker = {
    sections: Array<{ id: number; name: string; class_id: number; class_name: string }>;
    subjects: Array<{ id: number; name: string; code: string }>;
    periods: Array<{ id: number; plan_id: number; plan_name: string; title: string; max: string | null; sheet_id: number | null; status: number }>;
};
/** «سجل الدرجات» preview: the scheme's items (to choose its parts) and the chosen columns per student. */
type Register = {
    tree: Array<{ id: number; parent_id: number | null; depth: number; title: string; abbreviation: string | null; kind: number; heading: boolean; max: string | null }>;
    columns: Array<{ id: number; title: string; abbreviation: string | null; kind: number; max: string | null; leaf: boolean; period_id: number | null; group: string | null }>;
    rows: Array<{ enrollment_id: number; name: string; code: string | null; section_id: number; section: string; section_letter: string; cells: Record<string, string>; status: number; final: string | null; adjustment?: string | null; exemption?: { method: number; score: string | null } | null }>;
    decimals: number;
    heading: {
        school: string | null;
        year: string | null;
        branch: string | null;
        department: string | null;
        class: string | null;
        section: string | null;
        single_section: boolean;
        subject: string | null;
        main: string[];
        assistant: string[];
    };
    history: HistoryEntry[] | null;
    history_of: number | null;
};
/** The values of the heading's fields ({الصف} …) from the chosen place. */
function headingValues(h: Register['heading'], sectionChosen: boolean): Record<string, string> {
    const all = t().grading.gradebook.heading.all;

    return {
        المدرسة: h.school ?? '',
        // Kept left-to-right inside the Arabic line (2026-2027, not 2027-2026).
        السنة: h.year ? `\u2066${h.year.replace(/^السنة الدراسية\s*/, '')}\u2069` : '',
        الفرع: h.branch ?? all,
        الاختصاص: h.department ?? all,
        الصف: h.class ?? all,
        // A class of a single section is named by the class alone: the section field then says nothing.
        الشعبة: h.single_section ? '' : (h.section ?? (sectionChosen ? '' : all)),
        المادة: h.subject ?? '',
        'مدرس المادة': h.main.join('، '),
        'المدرس المساعد': h.assistant.join('، '),
    };
}
type HistoryEntry = { id: number; item_id: number; item: string; value: string; max: string; current: boolean; status: number; note: string | null; at: string; actor: string | null };

type Props = {
    yearId: number;
    /** The register is one subject's; each place, the scheme and its periods one or several (null = all). */
    filters: { section_id: number[] | null; subject_id: number | null; item_id: number | null; items?: number[]; branch_id?: number[] | null; department_id?: number[] | null; class_id?: number[] | null; plan_id?: number[] | null; period_id?: number[] | null };
    register?: Register | null;
    /** Several subjects chosen (owner's request, 2026-12-07): each one's register, read only. */
    registers?: Array<{ subject_id: number; register: Register }>;
    /** The chosen subjects (one, several or all). */
    subject_ids?: number[];
    registerHeading?: HeadingTemplate | null;
    picker: Picker;
    sheet: Sheet | null;
    sheetError: string | null;
    rowErrors: Array<{ enrollment_id: number; item_id: number; code: string }>;
};

const key = (enrollmentId: number, itemId: number) => `${enrollmentId}:${itemId}`;
const ABSENT = ['غ', 'غائب', 'a', 'abs'];
const EXCUSED = ['م', 'ع', 'مجاز', 'e', 'exc'];
const DIGITS: Record<string, string> = { '٠': '0', '١': '1', '٢': '2', '٣': '3', '٤': '4', '٥': '5', '٦': '6', '٧': '7', '٨': '8', '٩': '9', '٫': '.', ',': '.' };

/** The same reading rule as the server (MarkParser) — only to flag a cell at once; the server decides. */
function cellProblem(raw: string, max: string): string | null {
    const value = raw.trim().replace(/[٠-٩٫,]/g, (c) => DIGITS[c] ?? c);
    if (value === '' || ABSENT.includes(value.toLowerCase()) || EXCUSED.includes(value.toLowerCase())) {
        return null;
    }
    if (!/^\d{1,4}(\.\d{1,2})?$/.test(value)) {
        return t().grading.mark_invalid;
    }

    return Number(value) > Number(max) ? t().grading.mark_above_max : null;
}

/** The sheet states each step starts from (GradebookWorkflow::next): 1 draft, 2 sent, 3 under review, 4 approved, 5 locked. */
const STEP_FROM: Record<string, number[]> = { submit: [1], take: [2], approve: [2, 3], return: [2, 3], lock: [4], reopen: [4, 5] };
const STEP_ORDER = ['submit', 'take', 'approve', 'return', 'lock', 'reopen'];

/** A stored mark without its zero decimals (70.00 → 70, 12.50 → 12.5); «غ»/«م» and empty stay as they are. */
function wholeMark(raw: string): string {
    return /^\d+\.\d+$/.test(raw) ? raw.replace(/\.?0+$/, '') : raw;
}

/** «سجل الدرجات» — one entry period of one subject in one section, typed like a spreadsheet (ADR-026). */
export default function Gradebook(props: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t().grading.title, href: '/exams' },
        { title: t().grading.gradebook.title, href: '/exams/gradebook' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <GradebookContent {...props} />
        </AppLayout>
    );
}

function GradebookContent({ yearId, filters, picker, sheet, sheetError, rowErrors, register: oneRegister = null, registers = [], subject_ids: subjectIds = [], registerHeading = null }: Props) {
    // Opens on its last settings (owner's request, 2026-12-08); a student's history window is not kept.
    useRememberedSettings('gradebook', '/exams/gradebook', ['history', 'history_subject', 'new']);
    // Several subjects = a workbook (owner's request, 2026-12-07): one sheet per subject, chosen from the tabs under the
    // table as in Excel. The chosen sheet IS the register — the same table, colours, heading, entry and history.
    const [sheetTab, setSheetTab] = useState(0);
    const tab = registers.length === 0 ? 0 : Math.min(sheetTab, registers.length - 1);
    const register: Register | null = oneRegister ?? registers[tab]?.register ?? null;
    const registerSubject: number | null = oneRegister !== null ? filters.subject_id : (registers[tab]?.subject_id ?? null);
    // A sheet (entry of one period) is one section's: only when exactly one section is chosen.
    const oneSection = oneId(filters.section_id);
    const g = t().grading;
    const gb = g.gradebook;
    const { showInfo, showError } = usePageError();
    const [draft, setDraft] = useState<Record<string, string>>({});
    const [focusCol, setFocusCol] = useState<number | null>(null);
    const [step, setStep] = useState<string | null>(null);
    const [stepNote, setStepNote] = useState('');
    const [stepChosen, setStepChosen] = useState<number[]>([]);
    const [showLog, setShowLog] = useState(false);
    const [correcting, setCorrecting] = useState<{ enrollment: string; item: string; value: string; reason: string } | null>(null);

    // A new sheet (or a reload after saving) starts without unsaved changes.
    useEffect(() => setDraft({}), [sheet?.period.id, sheet?.lock_version, filters.section_id, filters.subject_id]);

    const serverErrors = useMemo(() => {
        const out: Record<string, string> = {};
        rowErrors.forEach((e) => {
            out[key(e.enrollment_id, e.item_id)] = resolveUiMessage(e.code);
        });

        return out;
    }, [rowErrors]);

    const columns = sheet?.columns ?? [];
    const rows = sheet?.rows ?? [];
    const format = useGradeFormat();
    // A saved mark shows whole (owner's request, 2026-12-15: 70.00 → 70); what is typed shows as typed.
    const valueOf = (row: Row, col: Column): string => draft[key(row.enrollment_id, col.id)] ?? wholeMark(row.cells[String(col.id)]?.value ?? '');
    // Pasting from Excel starts at the row's place in the sheet (the table shows it on one of its pages).
    const rowAt = (row: Row): number => rows.findIndex((x) => x.enrollment_id === row.enrollment_id);
    const changed = useMemo(
        () =>
            rows.flatMap((row) =>
                columns
                    .filter((col) => draft[key(row.enrollment_id, col.id)] !== undefined && draft[key(row.enrollment_id, col.id)] !== wholeMark(row.cells[String(col.id)]?.value ?? ''))
                    .map((col) => ({ enrollment_id: row.enrollment_id, item_id: col.id, value: draft[key(row.enrollment_id, col.id)] })),
            ),
        [draft, rows, columns],
    );
    const invalid = changed.filter((c) => {
        const col = columns.find((x) => x.id === c.item_id);

        return col !== undefined && cellProblem(c.value, col.max) !== null;
    });

    const setCell = (row: Row, col: Column, value: string) => setDraft((now) => ({ ...now, [key(row.enrollment_id, col.id)]: value }));
    const focusCell = (r: number, c: number) => {
        const el = document.querySelector<HTMLInputElement>(`[data-gb-cell="${r}:${c}"]`);
        el?.focus();
        el?.select();
    };
    const onKey = (event: KeyboardEvent<HTMLInputElement>, r: number, c: number) => {
        const moves: Record<string, [number, number]> = { Enter: [1, 0], ArrowDown: [1, 0], ArrowUp: [-1, 0], ArrowLeft: [0, 1], ArrowRight: [0, -1] };
        const move = moves[event.key];
        if (move) {
            event.preventDefault();
            focusCell(r + move[0], c + move[1]);
        }
        event.stopPropagation();
    };
    // Paste a block copied from Excel: tab-separated columns, one line per student, from this cell on.
    const onPaste = (event: ClipboardEvent<HTMLInputElement>, r: number, c: number) => {
        const text = event.clipboardData.getData('text');
        if (!text.includes('\t') && !text.includes('\n')) {
            return;
        }
        event.preventDefault();
        const lines = text.replace(/\r/g, '').replace(/\n$/, '').split('\n');
        setDraft((now) => {
            const next = { ...now };
            lines.forEach((line, i) => {
                line.split('\t').forEach((value, j) => {
                    const row = rows[r + i];
                    const col = columns[c + j];
                    if (row && col && row.cells[String(col.id)]?.editable) {
                        next[key(row.enrollment_id, col.id)] = value.trim();
                    }
                });
            });

            return next;
        });
    };

    const save = () => {
        if (sheet === null || changed.length === 0) {
            showInfo(t().results.editing.nothingChanged);

            return;
        }
        if (invalid.length > 0) {
            showError(gb.invalidCells.replace(':count', String(invalid.length)));

            return;
        }
        gradingPost('/exams/gradebook/save', {
            academic_year_id: yearId,
            section_id: oneSection,
            subject_id: filters.subject_id,
            item_id: filters.item_id,
            lock_version: sheet.lock_version,
            rows: changed,
        });
    };
    // A step («إرسال للاعتماد», «اعتماد» …) is sent after choosing its periods (owner's request, 2026-12-15): one or
    // more entry periods of this section and subject, each on its own sheet, one after the other — a refused one stops
    // the run with the server's message. Only the periods whose sheet is at a state that takes the step are offered.
    const stepPeriods = (name: string) => (picker.periods ?? []).filter((p) => p.sheet_id !== null && (STEP_FROM[name] ?? []).includes(p.status));
    const runStep = (name: string, note: string | null) => {
        const chosen = stepPeriods(name).filter((p) => stepChosen.includes(p.id));
        if (chosen.length === 0) {
            showError(gb.stepPickPeriod);

            return;
        }
        const next = (i: number) => {
            if (i >= chosen.length) {
                setStep(null);

                return;
            }
            const p = chosen[i];
            gradingPost(`/exams/gradebook/sheets/${p.sheet_id}/transition`, { action: name, note, lock_version: sheet !== null && sheet.sheet?.id === p.sheet_id ? sheet.lock_version : null }, { onSuccess: () => next(i + 1) });
        };
        next(0);
    };
    const askStep = (name: string) => {
        if (changed.length > 0 || regChanged.length > 0) {
            showError(gb.draftChanges);

            return;
        }
        if (oneSection === null || filters.subject_id === null) {
            showInfo(gb.stepNeedsPlace);

            return;
        }
        const offered = stepPeriods(name);
        if (offered.length === 0) {
            showInfo(gb.stepNoPeriods);

            return;
        }
        // The open sheet's period is chosen already; otherwise the choice is the user's.
        setStepChosen(sheet !== null && offered.some((p) => p.id === sheet.period.id) ? [sheet.period.id] : offered.length === 1 ? [offered[0].id] : []);
        setStepNote('');
        setStep(name);
    };
    const fillAbsent = () => {
        if (focusCol === null) {
            showInfo(g.common.chooseFirst);

            return;
        }
        const col = columns[focusCol];
        setDraft((now) => {
            const next = { ...now };
            rows.forEach((row) => {
                if (row.cells[String(col.id)]?.editable && valueOf(row, col) === '') {
                    next[key(row.enrollment_id, col.id)] = 'غ';
                }
            });

            return next;
        });
    };
    const clearColumn = () => {
        if (focusCol === null) {
            showInfo(g.common.chooseFirst);

            return;
        }
        const col = columns[focusCol];
        setDraft((now) => {
            const next = { ...now };
            rows.forEach((row) => {
                if (row.cells[String(col.id)]?.editable) {
                    next[key(row.enrollment_id, col.id)] = '';
                }
            });

            return next;
        });
    };
    // Import the file «تصدير Excel» produces (or the same layout): # · name · code · one column per period column.
    // Cells only fill the draft; nothing is stored until «حفظ الدرجات» (the server checks every value).
    const importCsv = () => {
        const input = document.createElement('input');
        input.type = 'file';
        input.accept = '.csv,text/csv';
        input.onchange = async () => {
            const file = input.files?.[0];
            if (!file) {
                return;
            }
            const text = (await file.text()).replace(/^\uFEFF/, '');
            const lines = text.split(/\r?\n/).filter((line) => line.trim() !== '').slice(1);
            const split = (line: string) => line.match(/("([^"]|"")*"|[^,]*)(,|$)/g)?.map((x) => x.replace(/,$/, '').replace(/^"|"$/g, '').replace(/""/g, '"').trim()) ?? [];
            let filled = 0;
            setDraft((now) => {
                const next = { ...now };
                lines.forEach((line) => {
                    const cells = split(line);
                    const row = rows.find((r) => (r.code !== null && r.code === cells[2]) || r.name === cells[1]);
                    if (!row) {
                        return;
                    }
                    columns.forEach((col, j) => {
                        const value = cells[3 + j];
                        if (value !== undefined && row.cells[String(col.id)]?.editable) {
                            next[key(row.enrollment_id, col.id)] = value;
                            filled++;
                        }
                    });
                });

                return next;
            });
            showInfo(gb.importDone.replace(':count', String(filled)));
        };
        input.click();
    };
    const validate = () => {
        let missing = 0;
        rows.forEach((row) =>
            columns.forEach((col) => {
                if (col.required && valueOf(row, col).trim() === '') {
                    missing++;
                }
            }),
        );
        if (missing === 0) {
            showInfo(gb.allComplete);
        } else {
            showError(gb.missingList.replace(':count', String(missing)));
        }
    };

    const status = sheet?.status ?? 1;
    // One mark of the open sheet — typed in the entry table and in the register (owner's request, 2026-12-15).
    const entryCell = (row: Row, col: Column, r: number, c: number) => {
        const cell = row.cells[String(col.id)];
        const value = valueOf(row, col);
        const k = key(row.enrollment_id, col.id);
        const problem = serverErrors[k] ?? (draft[k] !== undefined ? cellProblem(value, col.max) : null);

        return cell?.editable ? (
            <input
                className={`sis-att-cell-input sis-grading-cell-plain ${format.className(value, col.max)}`}
                dir="ltr"
                inputMode="decimal"
                data-gb-cell={`${r}:${c}`}
                data-dirty={draft[k] !== undefined && draft[k] !== wholeMark(cell.value ?? '') ? 'true' : undefined}
                aria-invalid={problem !== null ? true : undefined}
                aria-label={`${row.name} — ${col.title}`}
                title={problem ?? `${col.title}: 0 – ${wholeMark(col.max)}`}
                value={value}
                onFocus={() => setFocusCol(c)}
                onChange={(event) => setCell(row, col, event.target.value)}
                onKeyDown={(event) => onKey(event, r, c)}
                onPaste={(event) => onPaste(event, rowAt(row), c)}
                onClick={(event) => event.stopPropagation()}
                onDoubleClick={(event) => event.stopPropagation()}
            />
        ) : (
            <span dir="ltr" className={format.className(value, col.max)} title={cell?.finalized ? gb.finalized : undefined}>
                {value === '' ? '—' : value}
            </span>
        );
    };
    const tableColumns: AttendanceColumn<Row>[] = [
        { id: 'name', header: g.common.student, kind: 'name', cell: (row) => row.name },
        { id: 'code', header: g.common.code, kind: 'text', cell: (row) => <span dir="ltr">{row.code ?? '—'}</span>, text: (row) => row.code ?? '' },
        ...columns.map(
            (col, c): AttendanceColumn<Row> => ({
                id: `col-${col.id}`,
                header: `${col.title} (${wholeMark(col.max)})${col.component ? ` · ${g.componentType[col.component]}` : ''}${col.required ? '' : ` · ${gb.optional}`}`,
                kind: 'plain',
                cell: (row, r) => entryCell(row, col, r, c),
                text: (row) => valueOf(row, col),
                sort: (row) => {
                    const v = Number(valueOf(row, col));

                    return Number.isNaN(v) ? -1 : v;
                },
            }),
        ),
    ];

    const stepIcons: Record<string, PageRibbonCommand['icon']> = { submit: Send, take: ClipboardCheck, approve: CheckCheck, return: Undo2, lock: Lock, reopen: LockOpen };
    const stepTones: Record<string, PageRibbonCommand['iconTone']> = { submit: 'education', take: 'amber', approve: 'ok', return: 'warning', lock: 'steel', reopen: 'rose' };
    // «سجل الدرجات» entry on the preview (owner's request, 2026-12-05): the marks are typed in the table once entry is
    // opened («فتح الإدخال»), each saved on its own sheet (section × entry period) with the sheet's rules — a sheet
    // already sent or approved refuses it. Who may open entry is decided later; for now whoever may enter marks.
    const ENTRY_KEY = 'sis.grading.register.entry';
    const [entryOpen, setEntryOpen] = useState(() => {
        try {
            return window.localStorage.getItem(ENTRY_KEY) === '1';
        } catch {
            return false;
        }
    });
    const setEntry = (open: boolean) => {
        setEntryOpen(open);
        try {
            window.localStorage.setItem(ENTRY_KEY, open ? '1' : '0');
        } catch {
            // Storage may be unavailable.
        }
    };
    const [regDraft, setRegDraft] = useState<Record<string, string>>({});
    // «الترويسة»: shown or hidden for this user (browser), edited for the school and year by whoever configures grading.
    const HEAD_KEY = 'sis.grading.register.heading';
    const [headShown, setHeadShown] = useState(() => {
        try {
            return window.localStorage.getItem(HEAD_KEY) !== '0';
        } catch {
            return true;
        }
    });
    const showHead = (shown: boolean) => {
        setHeadShown(shown);
        try {
            window.localStorage.setItem(HEAD_KEY, shown ? '1' : '0');
        } catch {
            // Storage may be unavailable.
        }
    };
    const [headEditing, setHeadEditing] = useState(false);
    // «اتجاه النص» of each column header (owner's request, 2026-12-05): kept in this browser; the column then fits its
    // header text exactly. The column is picked by pressing its header.
    const DIR_KEY = 'sis.grading.register.dirs';
    const [headDirs, setHeadDirs] = useState<Record<string, 'h' | 'down' | 'up'>>(() => {
        try {
            return JSON.parse(window.localStorage.getItem(DIR_KEY) ?? '{}') as Record<string, 'h' | 'down' | 'up'>;
        } catch {
            return {};
        }
    });
    const [activeHead, setActiveHead] = useState<string | null>(null);
    const setDir = (dir: 'h' | 'down' | 'up' | null, all = false) => {
        const ids = all ? (previewColumnIds ?? []) : activeHead === null ? [] : [activeHead];
        if (ids.length === 0) {
            showInfo(gb.textDirPick);

            return;
        }
        setHeadDirs((now) => {
            const next = { ...now };
            ids.forEach((id) => {
                if (dir === null) {
                    delete next[id];
                } else {
                    next[id] = dir;
                }
            });
            try {
                window.localStorage.setItem(DIR_KEY, JSON.stringify(next));
            } catch {
                // Storage may be unavailable.
            }

            return next;
        });
    };
    // A preview column's title for the ribbon (the student, an item's abbreviation …).
    const previewColumnTitle = (id: string): string =>
        ({ name: g.common.student, code: gb.studentCode, section: g.common.section, adjustment: gb.adjustmentMarks, exemption: gb.exemption, after: gb.afterDecision, decision: gb.decision } as Record<string, string>)[id] ??
        (() => {
            const c = register?.columns.find((x) => `item-${x.id}` === id);

            return c ? (c.abbreviation ?? c.title) : id;
        })();
    const previewColumnIds = register === null ? null : ['name', 'code', 'section', ...register.columns.map((c) => `item-${c.id}`), 'adjustment', 'exemption', 'after', 'decision'];
    const canConfigure = useGradingAbility('configure');
    // «تاريخ الدرجة»: every stored mark of the chosen student in this subject (who entered or changed it, and when).
    const [historyOpen, setHistoryOpen] = useState(false);
    const openHistory = (enrollmentId: number) => {
        router.reload(
            registers.length > 0
                ? { data: { history: enrollmentId, history_subject: registerSubject }, only: ['registers'], onSuccess: () => setHistoryOpen(true) }
                : { data: { history: enrollmentId }, only: ['register'], onSuccess: () => setHistoryOpen(true) },
        );
    };
    const regChanged = useMemo(() => {
        if (register === null) {
            return [];
        }
        const out: Array<{ row: Register['rows'][number]; col: Register['columns'][number]; value: string }> = [];
        for (const row of register.rows) {
            for (const col of register.columns) {
                const v = regDraft[key(row.enrollment_id, col.id)];
                if (col.leaf && v !== undefined && v.trim() !== wholeMark(row.cells[String(col.id)] ?? '')) {
                    out.push({ row, col, value: v.trim() });
                }
            }
        }

        return out;
    }, [regDraft, register]);
    const saveRegister = () => {
        if (regChanged.length === 0 || filters.subject_id === null) {
            showInfo(t().results.editing.nothingChanged);

            return;
        }
        const bad = regChanged.filter((c) => cellProblem(c.value, c.col.max ?? '100') !== null);
        if (bad.length > 0) {
            showError(gb.invalidCells.replace(':count', String(bad.length)));

            return;
        }
        const groups = new Map<string, { section: number; period: number; rows: Array<{ enrollment_id: number; item_id: number; value: string }> }>();
        for (const c of regChanged) {
            if (c.col.period_id === null) {
                continue;
            }
            const k = `${c.row.section_id}:${c.col.period_id}`;
            const g0 = groups.get(k) ?? { section: c.row.section_id, period: c.col.period_id, rows: [] };
            g0.rows.push({ enrollment_id: c.row.enrollment_id, item_id: c.col.id, value: c.value });
            groups.set(k, g0);
        }
        const list = [...groups.values()];
        const next = (i: number) =>
            i < list.length
                ? gradingPost('/exams/gradebook/save', { academic_year_id: yearId, section_id: list[i].section, subject_id: registerSubject, item_id: list[i].period, rows: list[i].rows, lock_version: null }, { onSuccess: () => next(i + 1) })
                : setRegDraft({});
        next(0);
    };
    const previewSelection = useAttendanceSelection(register?.rows ?? [], (row) => row.enrollment_id, 'grading-register-preview');
    const historyTarget = previewSelection.targets.length === 1 ? previewSelection.targets[0].enrollment_id : null;
    // A sheet opened from «المراجعة والاعتماد» shows in the register's layout (owner's request, 2026-12-15) whenever the
    // register holds its period's columns; otherwise the plain entry table.
    const asRegister = register !== null && register.columns.length > 0 && (sheet === null || columns.some((col) => register.columns.some((rc) => rc.id === col.id)));
    // «تحرير» of an open sheet (owner's request, 2026-12-15): every command answers — with nothing to save or discard
    // it says so instead of being greyed out.
    const nothingChanged = () => showInfo(t().results.editing.nothingChanged);
    // The steps this user may take (their abilities); each asks for its periods first.
    const canEnterAny = useGradingAbility('enter_any');
    const canEnterOwn = useGradingAbility('enter_own');
    const canEnter = canEnterAny || canEnterOwn;
    const canApprove = useGradingAbility('approve');
    const canReopen = useGradingAbility('correct');
    const allowedSteps = STEP_ORDER.filter((name) => (name === 'submit' ? canEnter : name === 'reopen' ? canReopen : canApprove));
    const stepsGroup = (label: string): PageRibbonGroup => ({
        id: 'grading-gradebook-steps',
        label,
        commands: allowedSteps.map((name) => ({ id: `gb-step-${name}`, label: g.steps[name], icon: stepIcons[name] ?? Send, iconTone: stepTones[name] ?? 'sky', onSelect: () => askStep(name) })),
    });
    const edit = useMemo(
        (): PageRibbonGroup[] => {
            // The register's own groups (text direction, heading) — shown with an open sheet too when it is laid out as the register.
            const registerGroups: PageRibbonGroup[] = [
                          {
                              id: 'grading-register-textdir',
                              label: activeHead === null ? gb.textDir : `${gb.textDir}: ${previewColumnTitle(activeHead)}`,
                              commands: [
                                  { id: 'gb-dir-h', label: gb.textDirH, icon: MoveHorizontal, iconTone: 'steel', pressed: activeHead !== null && headDirs[activeHead] === 'h', title: gb.textDirHelp, onSelect: () => setDir('h') },
                                  { id: 'gb-dir-down', label: gb.textDirDown, icon: ArrowDownToLine, iconTone: 'steel', pressed: activeHead !== null && headDirs[activeHead] === 'down', title: gb.textDirHelp, onSelect: () => setDir('down') },
                                  { id: 'gb-dir-up', label: gb.textDirUp, icon: ArrowUpToLine, iconTone: 'steel', pressed: activeHead !== null && headDirs[activeHead] === 'up', title: gb.textDirHelp, onSelect: () => setDir('up') },
                                  { id: 'gb-dir-reset', label: gb.textDirReset, icon: RotateCcw, iconTone: 'warning', title: gb.textDirResetHelp, disabled: activeHead === null || headDirs[activeHead] === undefined, onSelect: () => setDir(null) },
                                  { id: 'gb-dir-all', label: gb.textDirAll, icon: Columns3, iconTone: 'education', title: gb.textDirAllHelp, disabled: activeHead === null || headDirs[activeHead] === undefined, onSelect: () => setDir(activeHead === null ? null : (headDirs[activeHead] ?? null), true) },
                              ],
                          },
                          {
                              id: 'grading-register-heading',
                              label: gb.headingGroup,
                              commands: [
                                  { id: 'gb-head-toggle', label: headShown ? gb.headingHide : gb.headingShow, icon: headShown ? EyeOff : Eye, iconTone: 'steel', pressed: headShown, onSelect: () => showHead(!headShown) },
                                  ...(canConfigure
                                      ? [
                                            {
                                                id: 'gb-head-edit',
                                                label: gb.headingEdit,
                                                icon: PanelTop,
                                                iconTone: 'education' as const,
                                                pressed: headEditing,
                                                title: gb.headingEditTitle,
                                                onSelect: () => {
                                                    showHead(true);
                                                    setHeadEditing(!headEditing);
                                                },
                                            },
                                        ]
                                      : []),
                              ],
                          },
            ];

            return sheet === null
                ? register === null
                    ? []
                    : [
                          {
                              id: 'grading-register-entry',
                              label: gb.entryGroup,
                              commands: [
                                  { id: 'gb-entry-toggle', label: entryOpen ? gb.lockEntry : gb.openEntry, icon: entryOpen ? Lock : LockOpen, iconTone: entryOpen ? 'warning' : 'ok', pressed: entryOpen, title: entryOpen ? gb.lockEntryTitle : gb.openEntryTitle, onSelect: () => setEntry(!entryOpen) },
                                  { id: 'gb-entry-save', label: gb.saveMarks, icon: Save, iconTone: 'ok', tone: 'save', count: regChanged.length || undefined, disabled: regChanged.length === 0, onSelect: saveRegister },
                                  { id: 'gb-entry-discard', label: gb.discard, icon: X, iconTone: 'danger', disabled: regChanged.length === 0, onSelect: () => setRegDraft({}) },
                                  {
                                      id: 'gb-entry-history',
                                      label: gb.history,
                                      icon: History,
                                      iconTone: 'steel',
                                      title: gb.historyHelp,
                                      disabled: historyTarget === null,
                                      onSelect: () => (historyTarget === null ? showInfo(gb.historyHelp) : openHistory(historyTarget)),
                                  },
                              ],
                          },
                          ...(oneSection !== null && filters.subject_id !== null && (picker.periods ?? []).length > 0 ? [stepsGroup(g.common.status)] : []),
                          ...registerGroups,
                      ]
                : [
                      {
                          id: 'grading-gradebook-actions',
                          label: g.common.actions,
                          commands: [
                              { id: 'gb-save', label: gb.saveMarks, icon: Save, iconTone: 'ok', tone: 'save', count: changed.length || undefined, onSelect: () => (changed.length === 0 ? nothingChanged() : save()) },
                              { id: 'gb-discard', label: gb.discard, icon: X, iconTone: 'danger', onSelect: () => (changed.length === 0 ? nothingChanged() : setDraft({})) },
                              { id: 'gb-log', label: gb.log, icon: History, iconTone: 'steel', count: sheet.events.length || undefined, onSelect: () => setShowLog(true) },
                              ...(sheet.can_correct
                                  ? [{ id: 'gb-correct', label: gb.correct, icon: PencilLine, iconTone: 'rose' as const, onSelect: () => setCorrecting({ enrollment: '', item: String(columns[0]?.id ?? ''), value: '', reason: '' }) }]
                                  : []),
                          ],
                      },
                      stepsGroup(`${g.common.status}: ${g.sheetStatus[status]}`),
                      ...(asRegister ? registerGroups : []),
                  ];
        },
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [sheet, changed.length, status, focusCol, draft, register, entryOpen, regChanged.length, historyTarget, headShown, headEditing, canConfigure, activeHead, headDirs, asRegister, picker.periods, allowedSteps.join(), regDraft],
    );
    useGradingRibbon('gradebook', {
        edit,
        tools:
            sheet === null
                ? []
                : [
                      { id: 'gb-validate', label: gb.validate, icon: SearchCheck, iconTone: 'amber', onSelect: validate },
                      { id: 'gb-import', label: gb.importCsv, icon: FileUp, iconTone: 'education', title: gb.importHelp, disabled: status !== 1, onSelect: importCsv },
                      { id: 'gb-fill-absent', label: gb.fillAbsent, icon: UserX, iconTone: 'warning', disabled: status !== 1, onSelect: fillAbsent },
                      { id: 'gb-clear-col', label: gb.clearColumn, icon: Eraser, iconTone: 'danger', disabled: status !== 1, onSelect: clearColumn },
                  ],
        exportUrl:
            sheet === null
                ? null
                : `/exams/gradebook/export?academic_year_id=${yearId}&section_id=${oneSection}&subject_id=${filters.subject_id}&item_id=${filters.item_id}`,
    });

    const go = (next: Partial<Props['filters']>) => visitWith('/exams/gradebook', { academic_year_id: yearId, ...filters, ...next });
    const yearSpec = useYearFilterSpec(yearId, (year) => visitWith('/exams/gradebook', { academic_year_id: year }));
    // The place, subject and scheme are chosen in the side panel («التصفية»); the Home tab keeps the year only.
    useAttendanceHomeFilters([yearSpec], null, [yearId, yearSpec.options.length]);
    useGradingMessages(
        sheetError !== null
            ? [{ key: `gb-error-${sheetError}`, text: resolveUiMessage(sheetError), tone: 'error' }]
            : sheet === null
              ? [
                    {
                        key: registers.length > 0 ? 'gb-several' : filters.subject_id === null ? 'gb-pick' : register !== null && register.columns.length === 0 ? 'gb-no-periods' : 'gb-preview',
                        text: registers.length > 0 ? gb.severalSubjects : filters.subject_id === null ? gb.pickPanel : register !== null && register.columns.length === 0 ? gb.noPeriods : gb.previewHelp,
                        tone: 'info',
                    },
                ]
              : status !== 1
                ? [{ key: `gb-readonly-${status}`, text: gb.readOnly, tone: 'info' }]
                : [{ key: 'gb-notation', text: `${gb.notation}\n${gb.keyboard}\n${gb.pasteHelp}`, tone: 'info' }],
        g.gradebook.title,
    );

    const title = sheet === null ? gb.title : `${gb.title} — ${sheet.period.title} · ${g.sheetStatus[status]}`;
    const logColumns: AttendanceColumn<SheetEvent>[] = [
        { id: 'at', header: g.common.at, kind: 'text', cell: (e) => <span dir="ltr">{e.at.slice(0, 16)}</span>, text: (e) => e.at },
        { id: 'action', header: g.common.actions, kind: 'status', tone: (e) => STATUS_TONE[e.to_status] ?? 0, cell: (e) => g.sheetAction[e.action] },
        { id: 'to', header: g.common.status, kind: 'text', cell: (e) => g.sheetStatus[e.to_status] },
        { id: 'affected', header: '#', kind: 'num', cell: (e) => <span dir="ltr">{e.affected}</span> },
        { id: 'actor', header: g.common.by, kind: 'text', cell: (e) => e.actor ?? '—' },
        { id: 'note', header: g.common.note, kind: 'text', cell: (e) => e.note ?? '—' },
    ];

    const historyColumns: AttendanceColumn<HistoryEntry>[] = [
        { id: 'item', header: gb.historyItem, kind: 'text', cell: (e) => e.item },
        { id: 'value', header: gb.historyValue, kind: 'num', cell: (e) => <span dir="ltr" className="sis-grading-history-value">{e.value === '' ? '—' : `${wholeMark(e.value)} / ${wholeMark(e.max)}`}</span>, text: (e) => e.value },
        { id: 'state', header: gb.historyState, kind: 'status', tone: (e) => (e.current ? 3 : 0), cell: (e) => (e.current ? gb.historyCurrent : gb.historyReplaced) },
        { id: 'actor', header: gb.historyBy, kind: 'text', cell: (e) => e.actor ?? '—' },
        { id: 'at', header: gb.historyAt, kind: 'text', cell: (e) => <span dir="ltr">{e.at.slice(0, 19)}</span>, text: (e) => e.at },
        { id: 'note', header: gb.historyNote, kind: 'text', cell: (e) => e.note ?? '—' },
    ];

    // «التصفية»: the place and the subject, then «المخطط» and «الفترة» — one period of one section opens its sheet for
    // entry (on the server); any other choice shows the preview below.
    const placeValues = { academic_year_id: yearId, branch_id: filters.branch_id ?? null, department_id: filters.department_id ?? null, class_id: filters.class_id ?? null, section_id: filters.section_id, subject_id: subjectIds.length > 0 ? subjectIds : filters.subject_id, plan_id: filters.plan_id ?? null, period_id: filters.period_id ?? null };
    // Every group one, several or all (owner's request, 2026-12-07): several subjects show each one's register (read only).
    // «أجزاء المخطط» left out of the panel (owner's request, 2026-12-08): «الفترة» chooses the parts (one period of one
    // section and subject opens its sheet, on the server); a link that still names parts (`items`) keeps working.
    const panel = usePlaceFilters('/exams/gradebook', placeValues, ['branch', 'department', 'class', 'section', 'subject', 'plan', 'period']);
    // A light tint per block of columns: each heading's columns share one, each column outside a heading has its own.
    const tintOf: Record<number, string> = {};
    if (register !== null) {
        let n = 0;
        let last: string | null = null;
        register.columns.forEach((c) => {
            const block = c.group ?? `item-${c.id}`;
            const starts = block !== last;
            if (starts) {
                n = (n % 6) + 1;
                last = block;
            }
            // The first column of a block opens with a heavier dividing line.
            tintOf[c.id] = `sis-grading-tint sis-grading-tint--${n}${starts ? ' sis-grading-block-start' : ''}`;
        });
    }
    const sheetRowOf = new Map(rows.map((x) => [x.enrollment_id, x]));
    const sheetCaption = sheet === null ? '' : `${sheet.period.title} — ${sheet.plan.name} (v${sheet.plan.version}) · ${gb.students}: ${sheet.stats.students} · ${gb.missing}: ${sheet.stats.missing}`;
    const previewColumnsBase: AttendanceColumn<Register['rows'][number]>[] = register === null ? [] : [
        { id: 'name', header: g.common.student, kind: 'name', className: 'sis-grading-tint sis-grading-tint--name sis-grading-block-start', cell: (row) => row.name },
        { id: 'code', header: gb.studentCode, kind: 'num', className: 'sis-grading-tint sis-grading-tint--code sis-grading-block-start', cell: (row) => <span dir="ltr">{row.code ?? '—'}</span>, text: (row) => row.code ?? '' },
        // The section only when the heading does not already name it: the letter once the class is above, else the class too.
        ...(oneSection === null && !register.heading.single_section
            ? [{ id: 'section', header: g.common.section, kind: 'text' as const, className: 'sis-grading-tint sis-grading-tint--section', cell: (row: Register['rows'][number]) => (chosenIds(filters.class_id).length === 1 ? row.section_letter : row.section) }]
            : []),
        ...register.columns.map((c): AttendanceColumn<Register['rows'][number]> => {
            // An open sheet (opened from «المراجعة والاعتماد»): its period's columns are typed here, through the sheet.
            const at = sheet === null ? -1 : columns.findIndex((x) => x.id === c.id);
            const typed = sheet === null && entryOpen && c.leaf;

            return {
            id: `item-${c.id}`,
            header: c.abbreviation ?? c.title,
            className: tintOf[c.id],
            kind: typed || at >= 0 ? 'plain' : 'num',
            cell: (row, r) => {
                const k = key(row.enrollment_id, c.id);
                const sheetRow = at >= 0 ? sheetRowOf.get(row.enrollment_id) : undefined;
                if (sheetRow !== undefined) {
                    return entryCell(sheetRow, columns[at], r, at);
                }
                const value = regDraft[k] ?? wholeMark(row.cells[String(c.id)] ?? '');
                if (typed) {
                    const problem = regDraft[k] !== undefined ? cellProblem(value, c.max ?? '100') : null;

                    return (
                        <input
                            className={`sis-att-cell-input sis-grading-register-input sis-grading-cell-plain ${format.className(value, c.max ?? '100')}`}
                            dir="ltr"
                            inputMode="decimal"
                            data-dirty={regDraft[k] !== undefined && regDraft[k] !== wholeMark(row.cells[String(c.id)] ?? '') ? 'true' : undefined}
                            aria-invalid={problem !== null ? true : undefined}
                            aria-label={`${row.name} — ${c.title}`}
                            title={problem ?? `${c.title}: 0 – ${wholeMark(c.max ?? '100')}`}
                            value={value}
                            onChange={(event) => setRegDraft((now) => ({ ...now, [k]: event.target.value }))}
                            onClick={(event) => event.stopPropagation()}
                            onDoubleClick={(event) => event.stopPropagation()}
                        />
                    );
                }

                return <span dir="ltr" title={c.title} className={format.className(value, c.max ?? '100')}>{value || '—'}</span>;
            },
            text: (row) => wholeMark(row.cells[String(c.id)] ?? ''),
            sort: (row) => Number(row.cells[String(c.id)] || -1),
            };
        }),
        // «سجل الدرجات» from start to end (owner's request, 2026-12-08): the approved decision marks and exemption, as
        // soon as they are approved, and the mark after them — beside the marks entered, which never change.
        {
            id: 'adjustment',
            header: gb.adjustmentMarks,
            kind: 'num',
            className: 'sis-grading-tint sis-grading-tint--decision sis-grading-block-start',
            cell: (row) => <span dir="ltr">{row.adjustment ? (Number(row.adjustment) > 0 ? `+${markText(row.adjustment)}` : markText(row.adjustment)) : '—'}</span>,
            text: (row) => row.adjustment ?? '',
            sort: (row) => Number(row.adjustment ?? 0),
        },
        {
            id: 'exemption',
            header: gb.exemption,
            kind: 'text',
            className: 'sis-grading-tint sis-grading-tint--decision',
            cell: (row) => (row.exemption ? (row.exemption.method === 1 ? gb.exemptionExcluded : <span dir="ltr">{row.exemption.score ?? '—'}</span>) : '—'),
            text: (row) => (row.exemption ? (row.exemption.method === 1 ? gb.exemptionExcluded : (row.exemption.score ?? '')) : ''),
        },
        {
            id: 'after',
            header: gb.afterDecision,
            kind: 'num',
            className: 'sis-grading-tint sis-grading-tint--decision',
            cell: (row) => <span dir="ltr" className={format.className(row.final ?? '', '100')}>{markText(row.final)}</span>,
            text: (row) => row.final ?? '',
            sort: (row) => Number(row.final ?? -1),
        },
        // «القرار»: the subject's result once the decision marks are applied.
        // Decided (passed, failed, exempt, absent) in the result's colour; not decided yet in a colour of its own.
        {
            id: 'decision',
            header: gb.decision,
            kind: 'plain',
            className: 'sis-grading-decision-col sis-grading-tint sis-grading-tint--decision sis-grading-block-start',
            cell: (row) =>
                row.status === 4 ? (
                    <span className="sis-grading-decision sis-grading-decision--pending">{gb.decisionPending}</span>
                ) : (
                    <span className={`sis-grading-decision sis-grading-decision--done sis-grading-decision--r${row.status}`}>{g.resultStatus[row.status] ?? '—'}</span>
                ),
            text: (row) => (row.status === 4 ? gb.decisionPending : (g.resultStatus[row.status] ?? '')),
            sort: (row) => row.status,
        },
    ];
    // The workbook's sheet tabs (as in Excel), under the table and its pages — the table fits its rows above them.
    const sheetTabs =
        registers.length > 1 ? (
                // The workbook's sheet tabs (as in Excel): one per subject.
                <nav className="sis-sheet-tabs" role="tablist" aria-label={gb.sheetTabs}>
                    {registers.map((r, i) => (
                        <button
                            key={r.subject_id}
                            type="button"
                            role="tab"
                            aria-selected={i === tab}
                            className="sis-sheet-tabs__tab"
                            title={r.register.heading.subject ?? ''}
                            onClick={() => {
                                if (i === tab || (regChanged.length > 0 && !window.confirm(gb.sheetTabUnsaved))) {
                                    return;
                                }
                                setRegDraft({});
                                setHistoryOpen(false);
                                setSheetTab(i);
                            }}
                        >
                            {r.register.heading.subject ?? '—'}
                        </button>
                    ))}
                </nav>
        ) : null;
    const previewColumns = previewColumnsBase.map((c) => (headDirs[c.id] ? { ...c, headerDir: headDirs[c.id] } : c));
    // The group row: each column under the heading it belongs to (الفصل الأول over its months and average …).
    const previewGroups: Record<string, string | null> = register === null ? {} : Object.fromEntries(register.columns.map((c) => [`item-${c.id}`, c.group]));
    return (
        <GradingPage title={title} current="gradebook" panel={panel}>
            {asRegister && register !== null ? (
                headShown || headEditing ? (
                    <RegisterHeadingSheet
                        template={registerHeading}
                        values={headingValues(register.heading, chosenIds(filters.section_id).length > 0)}
                        editing={headEditing}
                        onCancel={() => setHeadEditing(false)}
                        onSave={(template) => gradingPost('/exams/gradebook/heading', { academic_year_id: yearId, template }, { onSuccess: () => setHeadEditing(false) })}
                    />
                ) : null
            ) : null}
            {asRegister && register !== null ? (
                <AttendanceTable
                    caption={sheet === null ? `${gb.preview} · ${gb.students}: ${register.rows.length}` : sheetCaption}
                    storageKey="grading-register-preview"
                    rows={register.rows}
                    rowKey={(row) => row.enrollment_id}
                    columns={previewColumns}
                    emptyText={g.common.noData}
                    selection={previewSelection}
                    columnGroups={previewGroups}
                    className="sis-grading-register-table"
                    activeHeader={activeHead}
                    onHeaderSelect={setActiveHead}
                    onOpen={(row) => openHistory(row.enrollment_id)}
                    after={sheetTabs}
                />
            ) : null}
            {sheet !== null && !asRegister ? (
                <AttendanceTable
                    caption={sheetCaption}
                    storageKey={`grading-gradebook-${sheet.period.id}`}
                    rows={rows}
                    rowKey={(row) => row.enrollment_id}
                    columns={tableColumns}
                    emptyText={g.common.noData}
                />
            ) : null}

            {step !== null ? (
                <GradingWindow
                    title={g.steps[step]}
                    confirmLabel={g.steps[step]}
                    confirmDisabled={stepChosen.length === 0 || ((step === 'return' || step === 'reopen') && stepNote.trim() === '')}
                    onConfirm={() => runStep(step, stepNote.trim() === '' ? null : stepNote.trim())}
                    onClose={() => setStep(null)}
                    sections={[
                        {
                            id: 'gb-step-periods',
                            title: gb.stepPeriods,
                            content: (
                                <div className="flex min-w-0 flex-col gap-2">
                                    <p className="sis-admission-sheet__label">{gb.stepPeriodsHelp}</p>
                                    {stepPeriods(step).map((p) => (
                                        <label key={p.id} className="flex items-center gap-2">
                                            <input
                                                type="checkbox"
                                                checked={stepChosen.includes(p.id)}
                                                onChange={(e) => setStepChosen((now) => (e.target.checked ? [...now, p.id] : now.filter((x) => x !== p.id)))}
                                            />
                                            <span>
                                                {p.title} · {g.sheetStatus[p.status]}
                                            </span>
                                        </label>
                                    ))}
                                </div>
                            ),
                        },
                        ...(step === 'return' || step === 'reopen'
                            ? [{ id: 'gb-step-note', title: gb.stepNote, content: <RegistryTextField label={gb.stepNote} editing value={stepNote} onChange={setStepNote} required /> }]
                            : []),
                    ]}
                />
            ) : null}

            {historyOpen && register !== null && register.history !== null ? (
                <GradingWindow
                    title={`${gb.historyTitle} — ${register.rows.find((r) => r.enrollment_id === register.history_of)?.name ?? ''}`}
                    wide
                    onClose={() => setHistoryOpen(false)}
                    sections={[
                        {
                            id: 'gb-history',
                            title: gb.historyTitle,
                            plain: true,
                            content: (
                                <AttendanceTable
                                    caption={gb.historyTitle}
                                    storageKey="grading-register-history"
                                    rows={register.history}
                                    rowKey={(e) => e.id}
                                    columns={historyColumns}
                                    emptyText={g.common.noData}
                                    fit={false}
                                    pageSize={50}
                                />
                            ),
                        },
                    ]}
                />
            ) : null}

            {showLog && sheet !== null ? (
                <GradingWindow
                    title={gb.log}
                    wide
                    onClose={() => setShowLog(false)}
                    sections={[
                        {
                            id: 'gb-log',
                            title: gb.log,
                            plain: true,
                            content: <AttendanceTable caption={gb.log} storageKey="grading-gradebook-log" rows={sheet.events} rowKey={(e) => e.id} columns={logColumns} emptyText={g.common.noData} fit={false} pageSize={50} />,
                        },
                    ]}
                />
            ) : null}

            {correcting !== null && sheet !== null && sheet.sheet !== null ? (
                <GradingWindow
                    title={gb.correctTitle}
                    columns={2}
                    confirmLabel={g.common.save}
                    confirmDisabled={correcting.enrollment === '' || correcting.value.trim() === '' || correcting.reason.trim() === ''}
                    onConfirm={() =>
                        gradingPost(
                            `/exams/gradebook/sheets/${sheet.sheet?.id}/correct`,
                            { enrollment_id: Number(correcting.enrollment), item_id: Number(correcting.item), value: correcting.value.trim(), reason: correcting.reason.trim() },
                            { onSuccess: () => setCorrecting(null) },
                        )
                    }
                    onClose={() => setCorrecting(null)}
                    sections={[
                        {
                            id: 'gb-correct',
                            title: gb.correct,
                            content: (
                                <>
                                    <RegistryListField
                                        label={g.common.student}
                                        editing
                                        required
                                        value={correcting.enrollment}
                                        display={rows.find((r) => String(r.enrollment_id) === correcting.enrollment)?.name ?? '—'}
                                        options={rows.map((r) => ({ value: String(r.enrollment_id), label: r.name }))}
                                        onChange={(v) => setCorrecting({ ...correcting, enrollment: v })}
                                    />
                                    <RegistryListField
                                        label={g.common.period}
                                        editing
                                        required
                                        value={correcting.item}
                                        display={columns.find((c) => String(c.id) === correcting.item)?.title ?? '—'}
                                        options={columns.map((c) => ({ value: String(c.id), label: `${c.title} (${wholeMark(c.max)})` }))}
                                        onChange={(v) => setCorrecting({ ...correcting, item: v })}
                                    />
                                    <RegistryTextField label={gb.newValue} editing dir="ltr" required value={correcting.value} onChange={(v) => setCorrecting({ ...correcting, value: v })} />
                                    <RegistryTextField label={g.common.reason} editing required value={correcting.reason} onChange={(v) => setCorrecting({ ...correcting, reason: v })} />
                                </>
                            ),
                        },
                    ]}
                />
            ) : null}
        </GradingPage>
    );
}
