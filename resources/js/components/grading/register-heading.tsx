import {
    AlignCenter,
    AlignJustify,
    AlignLeft,
    AlignRight,
    Bold,
    Copy,
    Italic,
    Move,
    Plus,
    RotateCcw,
    Save,
    Trash2,
    Underline,
    X,
} from 'lucide-react';
import { useEffect, useLayoutEffect, useRef, useState, type CSSProperties, type PointerEvent as ReactPointerEvent } from 'react';
import { t } from '@/i18n';

/** One text box of the heading: placed freely (x % of the width from the left, y px from the top, width %). */
export type HeadingBox = {
    id: string;
    text: string;
    x: number;
    y: number;
    w: number;
    font: string;
    size: number;
    bold: boolean;
    italic: boolean;
    underline: boolean;
    align: 'right' | 'center' | 'left' | 'justify';
    color: string;
};
export type HeadingTemplate = {
    height: number;
    margins: { top: number; right: number; bottom: number; left: number };
    border: boolean;
    boxes: HeadingBox[];
};

export const HEADING_FONTS = ['Segoe UI', 'Tahoma', 'Calibri', 'Aptos'];
const SIZES = [8, 9, 10, 11, 12, 13, 14, 15, 16, 18, 20, 22, 24, 26, 28, 32, 36, 40, 48];
/** The tokens a box may hold; each is filled with the register's place when shown. */
export const HEADING_TOKENS = ['المدرسة', 'السنة', 'الفرع', 'الاختصاص', 'الصف', 'الشعبة', 'المادة', 'مدرس المادة', 'المدرس المساعد'];

const box = (id: string, text: string, x: number, y: number, w: number, size: number, extra: Partial<HeadingBox> = {}): HeadingBox => ({
    id,
    text,
    x,
    y,
    w,
    font: 'Segoe UI',
    size,
    bold: true,
    italic: false,
    underline: false,
    align: 'center',
    color: '#0d1b2a',
    ...extra,
});

/** The default layout (owner's sample): the school on the right, the title in the middle, the place on the left. */
export const DEFAULT_HEADING: HeadingTemplate = {
    height: 116,
    margins: { top: 10, right: 18, bottom: 10, left: 18 },
    border: true,
    boxes: [
        box('school', '{المدرسة}', 72, 16, 28, 20),
        box('title', 'سجل درجات الطلبة', 30, 0, 40, 22),
        box('year', 'للعام الدراسي {السنة}', 30, 34, 40, 15),
        box('round', 'الدور الاول', 30, 64, 40, 15),
        box('branch', 'الفرع : {الفرع}', 0, 0, 30, 14, { align: 'right' }),
        box('department', 'الاختصاص : {الاختصاص}', 0, 32, 30, 14, { align: 'right' }),
        box('class', 'الصف : {الصف}', 15, 64, 15, 14, { align: 'right' }),
        box('section', 'الشعبة : {الشعبة}', 0, 64, 15, 14, { align: 'right' }),
    ],
};

const TOKEN = /\{([^{}]+)\}/g;

/** The box's text with its tokens filled; null when it holds tokens and every one of them is empty (nothing to say). */
function fill(text: string, values: Record<string, string>): string | null {
    let tokens = 0;
    let empty = 0;
    const out = text.replace(TOKEN, (match, name: string) => {
        if (!(name in values)) {
            return match;
        }
        tokens++;
        if (values[name] === '') {
            empty++;
        }

        return values[name];
    });

    return tokens > 0 && tokens === empty ? null : out;
}

const boxStyle = (b: HeadingBox): CSSProperties => ({
    left: `${b.x}%`,
    top: `${b.y}px`,
    width: `${b.w}%`,
    fontFamily: `'${b.font}', 'Segoe UI', Tahoma, sans-serif`,
    fontSize: `${b.size}px`,
    fontWeight: b.bold ? 700 : 400,
    fontStyle: b.italic ? 'italic' : 'normal',
    textDecoration: b.underline ? 'underline' : 'none',
    textAlign: b.align,
    color: b.color,
});

/** A box's text typed in place (plain text only; kept uncontrolled while focused so the caret stays put). */
function EditableText({ text, onChange, onFocus }: { text: string; onChange: (text: string) => void; onFocus: () => void }) {
    const ref = useRef<HTMLDivElement | null>(null);
    useLayoutEffect(() => {
        const el = ref.current;
        if (el && document.activeElement !== el && el.innerText !== text) {
            el.innerText = text;
        }
    }, [text]);

    return (
        <div
            ref={ref}
            className="sis-reg-head__text"
            contentEditable="plaintext-only"
            suppressContentEditableWarning
            dir="rtl"
            spellCheck={false}
            onFocus={onFocus}
            onInput={(event) => onChange(event.currentTarget.innerText.replace(/\n$/, ''))}
        />
    );
}

const clone = (tpl: HeadingTemplate): HeadingTemplate => JSON.parse(JSON.stringify(tpl)) as HeadingTemplate;

/**
 * «ترويسة سجل الدرجات»: shown above the register; in edit mode laid out like a Word header — type in each box, move it
 * by its handle, widen it by its edge, set its font, size, weight, alignment and colour, add or remove boxes, set the
 * margins and the height (drag the bottom edge). Saved for the school and year by whoever configures grading.
 */
export function RegisterHeadingSheet({
    template,
    values,
    editing,
    saving = false,
    onSave,
    onCancel,
}: {
    template: HeadingTemplate | null;
    values: Record<string, string>;
    editing: boolean;
    saving?: boolean;
    onSave: (template: HeadingTemplate) => void;
    onCancel: () => void;
}) {
    const h = t().grading.gradebook.headingEditor;
    const stored = template && Array.isArray(template.boxes) ? template : DEFAULT_HEADING;
    const [draft, setDraft] = useState<HeadingTemplate>(() => clone(stored));
    const [selected, setSelected] = useState<string | null>(null);
    const areaRef = useRef<HTMLDivElement | null>(null);

    // Each time editing starts it begins from what is stored.
    useEffect(() => {
        if (editing) {
            setDraft(clone(stored));
            setSelected(null);
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [editing]);

    const tpl = editing ? draft : stored;
    const current = draft.boxes.find((b) => b.id === selected) ?? null;
    const setBox = (id: string, patch: Partial<HeadingBox>) => setDraft((d) => ({ ...d, boxes: d.boxes.map((b) => (b.id === id ? { ...b, ...patch } : b)) }));
    const inner = Math.max(10, tpl.height - tpl.margins.top - tpl.margins.bottom);

    // Move a box (its handle), widen it (its edge) or change the height (the bottom edge) with the pointer.
    const drag = (event: ReactPointerEvent, kind: 'move' | 'width' | 'height', b?: HeadingBox) => {
        event.preventDefault();
        event.stopPropagation();
        const area = areaRef.current;
        if (!area) {
            return;
        }
        const width = area.getBoundingClientRect().width || 1;
        const sx = event.clientX;
        const sy = event.clientY;
        const start = b ? { ...b } : null;
        const startHeight = draft.height;
        const onMove = (e: PointerEvent) => {
            const dx = ((e.clientX - sx) / width) * 100;
            const dy = e.clientY - sy;
            if (kind === 'height') {
                setDraft((d) => ({ ...d, height: Math.round(Math.max(30, Math.min(600, startHeight + dy))) }));
            } else if (start && kind === 'move') {
                setBox(start.id, {
                    x: Math.round(Math.max(0, Math.min(100 - Math.min(start.w, 100), start.x + dx)) * 10) / 10,
                    y: Math.round(Math.max(0, Math.min(600, start.y + dy))),
                });
            } else if (start && kind === 'width') {
                setBox(start.id, { w: Math.round(Math.max(3, Math.min(100 - start.x, start.w + dx)) * 10) / 10 });
            }
        };
        const onUp = () => {
            window.removeEventListener('pointermove', onMove);
            window.removeEventListener('pointerup', onUp);
        };
        window.addEventListener('pointermove', onMove);
        window.addEventListener('pointerup', onUp);
    };

    const addBox = (from?: HeadingBox) => {
        const id = `t-${Date.now().toString(36)}`;
        const b = from ? { ...from, id, x: Math.min(from.x + 2, 100 - from.w), y: from.y + 20 } : box(id, h.newText, 35, Math.max(0, inner / 2 - 10), 30, 14);
        setDraft((d) => ({ ...d, boxes: [...d.boxes, b] }));
        setSelected(id);
    };
    const margin = (side: keyof HeadingTemplate['margins'], value: string) =>
        setDraft((d) => ({ ...d, margins: { ...d.margins, [side]: Math.max(0, Math.min(120, Number(value) || 0)) } }));

    return (
        // `data-print-head`: «طباعة البيانات» prints this heading as shown (owner's request, 2026-12-08); its toolbar not.
        <div className={`sis-reg-head-wrap${editing ? ' is-editing' : ''}`} data-print-head>
            {editing ? (
                <div className="sis-reg-head-toolbar" role="toolbar" aria-label={h.toolbar}>
                    <div className="sis-reg-head-toolbar__group">
                        <select aria-label={h.font} title={h.font} disabled={!current} value={current?.font ?? ''} onChange={(e) => current && setBox(current.id, { font: e.target.value })}>
                            {current ? null : <option value="">{h.font}</option>}
                            {HEADING_FONTS.map((f) => (
                                <option key={f} value={f} style={{ fontFamily: f }}>
                                    {f}
                                </option>
                            ))}
                        </select>
                        <select aria-label={h.size} title={h.size} disabled={!current} value={current?.size ?? ''} onChange={(e) => current && setBox(current.id, { size: Number(e.target.value) })}>
                            {current ? null : <option value="">{h.size}</option>}
                            {SIZES.map((s) => (
                                <option key={s} value={s}>
                                    {s}
                                </option>
                            ))}
                        </select>
                        <input type="color" aria-label={h.color} title={h.color} disabled={!current} value={current?.color ?? '#0d1b2a'} onChange={(e) => current && setBox(current.id, { color: e.target.value })} />
                    </div>
                    <div className="sis-reg-head-toolbar__group">
                        {(
                            [
                                ['bold', Bold, h.bold],
                                ['italic', Italic, h.italic],
                                ['underline', Underline, h.underline],
                            ] as const
                        ).map(([k, Icon, label]) => (
                            <button key={k} type="button" title={label} aria-label={label} aria-pressed={current?.[k] === true} disabled={!current} onClick={() => current && setBox(current.id, { [k]: !current[k] })}>
                                <Icon className="size-4" />
                            </button>
                        ))}
                    </div>
                    <div className="sis-reg-head-toolbar__group">
                        {(
                            [
                                ['right', AlignRight, h.alignRight],
                                ['center', AlignCenter, h.alignCenter],
                                ['left', AlignLeft, h.alignLeft],
                                ['justify', AlignJustify, h.alignJustify],
                            ] as const
                        ).map(([k, Icon, label]) => (
                            <button key={k} type="button" title={label} aria-label={label} aria-pressed={current?.align === k} disabled={!current} onClick={() => current && setBox(current.id, { align: k })}>
                                <Icon className="size-4" />
                            </button>
                        ))}
                    </div>
                    <div className="sis-reg-head-toolbar__group">
                        <select
                            aria-label={h.insertField}
                            title={h.insertFieldHelp}
                            disabled={!current}
                            value=""
                            onChange={(e) => current && e.target.value && setBox(current.id, { text: `${current.text}{${e.target.value}}` })}
                        >
                            <option value="">{h.insertField}</option>
                            {HEADING_TOKENS.map((k) => (
                                <option key={k} value={k}>
                                    {k}
                                </option>
                            ))}
                        </select>
                        <button type="button" title={h.addText} onClick={() => addBox()}>
                            <Plus className="size-4" /> {h.addText}
                        </button>
                        <button type="button" title={h.duplicate} aria-label={h.duplicate} disabled={!current} onClick={() => current && addBox(current)}>
                            <Copy className="size-4" />
                        </button>
                        <button
                            type="button"
                            className="is-danger"
                            title={h.remove}
                            aria-label={h.remove}
                            disabled={!current}
                            onClick={() => {
                                if (current) {
                                    setDraft((d) => ({ ...d, boxes: d.boxes.filter((b) => b.id !== current.id) }));
                                    setSelected(null);
                                }
                            }}
                        >
                            <Trash2 className="size-4" />
                        </button>
                    </div>
                    <div className="sis-reg-head-toolbar__group sis-reg-head-toolbar__margins">
                        <span>{h.margins}</span>
                        {(
                            [
                                ['top', h.top],
                                ['right', h.right],
                                ['bottom', h.bottom],
                                ['left', h.left],
                            ] as const
                        ).map(([side, label]) => (
                            <label key={side} title={`${h.margins} — ${label}`}>
                                {label}
                                <input type="number" min={0} max={120} value={draft.margins[side]} onChange={(e) => margin(side, e.target.value)} />
                            </label>
                        ))}
                        <label title={h.height}>
                            {h.height}
                            <input type="number" min={30} max={600} value={draft.height} onChange={(e) => setDraft((d) => ({ ...d, height: Math.max(30, Math.min(600, Number(e.target.value) || 30)) }))} />
                        </label>
                        <label className="sis-reg-head-toolbar__check">
                            <input type="checkbox" checked={draft.border} onChange={(e) => setDraft((d) => ({ ...d, border: e.target.checked }))} />
                            {h.border}
                        </label>
                    </div>
                    <div className="sis-reg-head-toolbar__group sis-reg-head-toolbar__end">
                        <button type="button" title={h.resetHelp} onClick={() => setDraft(clone(DEFAULT_HEADING))}>
                            <RotateCcw className="size-4" /> {h.reset}
                        </button>
                        <button type="button" className="is-save" disabled={saving} onClick={() => onSave(draft)}>
                            <Save className="size-4" /> {h.save}
                        </button>
                        <button type="button" onClick={onCancel}>
                            <X className="size-4" /> {h.cancel}
                        </button>
                    </div>
                </div>
            ) : null}
            <div
                className={`sis-reg-head${tpl.border ? ' has-border' : ''}`}
                style={{ height: `${tpl.height}px`, padding: `${tpl.margins.top}px ${tpl.margins.right}px ${tpl.margins.bottom}px ${tpl.margins.left}px` }}
                onPointerDown={() => editing && setSelected(null)}
            >
                <div ref={areaRef} className="sis-reg-head__area">
                    {tpl.boxes.map((b) => {
                        if (!editing) {
                            const text = fill(b.text, values);

                            return text === null ? null : (
                                <div key={b.id} className="sis-reg-head__box" style={boxStyle(b)} dir="rtl">
                                    {text}
                                </div>
                            );
                        }

                        return (
                            <div
                                key={b.id}
                                className={`sis-reg-head__box is-editable${selected === b.id ? ' is-selected' : ''}`}
                                style={boxStyle(b)}
                                onPointerDown={(e) => {
                                    e.stopPropagation();
                                    setSelected(b.id);
                                }}
                            >
                                <button type="button" className="sis-reg-head__grip" title={h.move} aria-label={h.move} onPointerDown={(e) => drag(e, 'move', b)}>
                                    <Move className="size-3" />
                                </button>
                                <EditableText text={b.text} onFocus={() => setSelected(b.id)} onChange={(text) => setBox(b.id, { text })} />
                                <span className="sis-reg-head__edge" title={h.width} onPointerDown={(e) => drag(e, 'width', b)} />
                            </div>
                        );
                    })}
                </div>
                {editing ? <span className="sis-reg-head__bottom" title={h.height} onPointerDown={(e) => drag(e, 'height')} /> : null}
            </div>
            {editing ? <p className="sis-reg-head-hint">{h.hint}</p> : null}
        </div>
    );
}
