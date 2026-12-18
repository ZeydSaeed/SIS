import {
    AlignCenter,
    AlignJustify,
    AlignLeft,
    AlignRight,
    Bold,
    Baseline,
    Copy,
    Italic,
    Move,
    PaintBucket,
    Plus,
    RotateCcw,
    Save,
    Trash2,
    Underline,
    X,
} from 'lucide-react';
import { useLayoutEffect, useRef, useState, type PointerEvent as ReactPointerEvent, type ReactNode } from 'react';
import { t } from '@/i18n';
import {
    BORDER_STYLES,
    BORDER_WIDTHS,
    DEFAULT_HEADING,
    HEADING_FONTS,
    HEADING_SIZES,
    HEADING_TOKENS,
    borderColorOf,
    borderStyleOf,
    borderWidthOf,
    boxStyle,
    cloneTemplate,
    fillOf,
    headingBox,
    sheetStyle,
    type BorderStyle,
    type HeadingBox,
    type HeadingTemplate,
} from './template';

const RIBBON_TABS = ['home', 'insert', 'layout', 'shape'] as const;
type RibbonTab = (typeof RIBBON_TABS)[number];
/** One ribbon group: its controls, then its name underneath (as in Word). */
function RibbonGroup({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="sis-reg-ribbon__group" role="group" aria-label={label}>
            <div className="sis-reg-ribbon__group-body">{children}</div>
            <div className="sis-reg-ribbon__group-label">{label}</div>
        </div>
    );
}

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

/**
 * «ترويسة الصفحات» — the editor (a separate chunk, loaded only when someone edits): laid out like a Word header — type
 * in each box, move it by its handle, widen it by its edge, set its font, size, weight, alignment and colour, add or
 * remove boxes, set the margins, the height (drag the bottom edge), the fill and the frame. Saved for the whole school
 * (every page) by whoever holds `organization.heading.manage`; the server checks it again.
 */
export default function PageHeadingEditor({
    template,
    saving = false,
    onSave,
    onCancel,
}: {
    template: HeadingTemplate;
    saving?: boolean;
    onSave: (template: HeadingTemplate) => void;
    onCancel: () => void;
}) {
    const h = t().pageHeading.editor;
    const stored = template;
    const [draft, setDraft] = useState<HeadingTemplate>(() => cloneTemplate(stored));
    const [selected, setSelected] = useState<string | null>(null);
    const [tab, setTab] = useState<RibbonTab>('home');
    // The colour «بدون لون» returns to when unticked (the last one picked).
    const [lastFill, setLastFill] = useState<string>(() => fillOf(stored) ?? '#ffffff');
    const areaRef = useRef<HTMLDivElement | null>(null);

    const tpl = draft;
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
        const b = from ? { ...from, id, x: Math.min(from.x + 2, 100 - from.w), y: from.y + 20 } : headingBox(id, h.newText, 35, Math.max(0, inner / 2 - 10), 30, 14);
        setDraft((d) => ({ ...d, boxes: [...d.boxes, b] }));
        setSelected(id);
    };
    const margin = (side: keyof HeadingTemplate['margins'], value: string) =>
        setDraft((d) => ({ ...d, margins: { ...d.margins, [side]: Math.max(0, Math.min(120, Number(value) || 0)) } }));

    return (
        <div className="sis-reg-head-wrap is-editing" data-print-skip>
            {(
                // «ترويسة»: a Word-like ribbon — tabs, then the tab's groups, each named under its controls.
                <div className="sis-reg-head-toolbar sis-reg-ribbon" role="toolbar" aria-label={h.toolbar}>
                    <div className="sis-reg-ribbon__bar">
                        <div className="sis-reg-ribbon__tabs" role="tablist" aria-label={h.toolbar}>
                            {RIBBON_TABS.map((k) => (
                                <button
                                    key={k}
                                    type="button"
                                    role="tab"
                                    id={`sis-reg-tab-${k}`}
                                    aria-selected={tab === k}
                                    aria-controls="sis-reg-ribbon-panel"
                                    className="sis-reg-ribbon__tab"
                                    onClick={() => setTab(k)}
                                >
                                    {h.tabs[k]}
                                </button>
                            ))}
                        </div>
                        <div className="sis-reg-ribbon__actions">
                            <button type="button" title={h.resetHelp} onClick={() => setDraft(cloneTemplate(DEFAULT_HEADING))}>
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
                    <div className="sis-reg-ribbon__panel" role="tabpanel" id="sis-reg-ribbon-panel" aria-labelledby={`sis-reg-tab-${tab}`}>
                        {tab === 'home' ? (
                            <>
                                <RibbonGroup label={h.groups.font}>
                                    <div className="sis-reg-ribbon__row">
                                        <select className="sis-reg-ribbon__font" aria-label={h.font} title={h.font} disabled={!current} value={current?.font ?? ''} onChange={(e) => current && setBox(current.id, { font: e.target.value })}>
                                            {current ? null : <option value="">{h.font}</option>}
                                            {HEADING_FONTS.map((f) => (
                                                <option key={f} value={f} style={{ fontFamily: f }}>
                                                    {f}
                                                </option>
                                            ))}
                                        </select>
                                        <select aria-label={h.size} title={h.size} disabled={!current} value={current?.size ?? ''} onChange={(e) => current && setBox(current.id, { size: Number(e.target.value) })}>
                                            {current ? null : <option value="">{h.size}</option>}
                                            {HEADING_SIZES.map((sz) => (
                                                <option key={sz} value={sz}>
                                                    {sz}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                    <div className="sis-reg-ribbon__row">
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
                                        <label className="sis-reg-ribbon__swatch" title={h.color}>
                                            <Baseline className="size-4" aria-hidden />
                                            <input type="color" aria-label={h.color} disabled={!current} value={current?.color ?? '#0d1b2a'} onChange={(e) => current && setBox(current.id, { color: e.target.value })} />
                                        </label>
                                    </div>
                                </RibbonGroup>
                                <RibbonGroup label={h.groups.paragraph}>
                                    <div className="sis-reg-ribbon__row">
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
                                </RibbonGroup>
                                {current ? null : <p className="sis-reg-ribbon__note">{h.selectFirst}</p>}
                            </>
                        ) : null}
                        {tab === 'insert' ? (
                            <>
                                <RibbonGroup label={h.groups.texts}>
                                    <div className="sis-reg-ribbon__row">
                                        <button type="button" className="sis-reg-ribbon__big" title={h.addText} onClick={() => addBox()}>
                                            <Plus className="size-6" /> {h.addText}
                                        </button>
                                        <div className="sis-reg-ribbon__stack">
                                            <button type="button" title={h.duplicate} disabled={!current} onClick={() => current && addBox(current)}>
                                                <Copy className="size-4" /> {h.duplicate}
                                            </button>
                                            <button
                                                type="button"
                                                className="is-danger"
                                                title={h.remove}
                                                disabled={!current}
                                                onClick={() => {
                                                    if (current) {
                                                        setDraft((d) => ({ ...d, boxes: d.boxes.filter((b) => b.id !== current.id) }));
                                                        setSelected(null);
                                                    }
                                                }}
                                            >
                                                <Trash2 className="size-4" /> {h.remove}
                                            </button>
                                        </div>
                                    </div>
                                </RibbonGroup>
                                <RibbonGroup label={h.groups.fields}>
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
                                </RibbonGroup>
                            </>
                        ) : null}
                        {tab === 'layout' ? (
                            <>
                                <RibbonGroup label={h.margins}>
                                    <div className="sis-reg-ribbon__grid">
                                        {(
                                            [
                                                ['top', h.top],
                                                ['bottom', h.bottom],
                                                ['right', h.right],
                                                ['left', h.left],
                                            ] as const
                                        ).map(([side, label]) => (
                                            <label key={side} title={`${h.margins} — ${label}`}>
                                                <span>{label}</span>
                                                <input type="number" min={0} max={120} value={draft.margins[side]} onChange={(e) => margin(side, e.target.value)} />
                                            </label>
                                        ))}
                                    </div>
                                </RibbonGroup>
                                <RibbonGroup label={h.groups.size}>
                                    <label className="sis-reg-ribbon__field" title={h.height}>
                                        <span>{h.height}</span>
                                        <input type="number" min={30} max={600} value={draft.height} onChange={(e) => setDraft((d) => ({ ...d, height: Math.max(30, Math.min(600, Number(e.target.value) || 30)) }))} />
                                    </label>
                                </RibbonGroup>
                            </>
                        ) : null}
                        {tab === 'shape' ? (
                            <>
                                <RibbonGroup label={h.groups.fill}>
                                    <label className="sis-reg-ribbon__field" title={h.fill}>
                                        <PaintBucket className="size-4" aria-hidden />
                                        <span>{h.fill}</span>
                                        <input
                                            type="color"
                                            aria-label={h.fill}
                                            value={fillOf(draft) ?? lastFill}
                                            onChange={(e) => {
                                                setLastFill(e.target.value);
                                                setDraft((d) => ({ ...d, fill: e.target.value }));
                                            }}
                                        />
                                    </label>
                                    <label className="sis-reg-ribbon__field sis-reg-head-toolbar__check" title={h.noFill}>
                                        <input type="checkbox" checked={fillOf(draft) === null} onChange={(e) => setDraft((d) => ({ ...d, fill: e.target.checked ? null : lastFill }))} />
                                        <span>{h.noFill}</span>
                                    </label>
                                </RibbonGroup>
                                <RibbonGroup label={h.groups.border}>
                                    <div className="sis-reg-ribbon__grid">
                                        <label title={h.borderColor}>
                                            <span>{h.borderColor}</span>
                                            <input type="color" aria-label={h.borderColor} value={borderColorOf(draft)} onChange={(e) => setDraft((d) => ({ ...d, borderColor: e.target.value, border: true }))} />
                                        </label>
                                        <label title={h.borderWidth}>
                                            <span>{h.borderWidth}</span>
                                            <select aria-label={h.borderWidth} value={borderWidthOf(draft)} onChange={(e) => setDraft((d) => ({ ...d, borderWidth: Number(e.target.value), border: true }))}>
                                                {BORDER_WIDTHS.map((w) => (
                                                    <option key={w} value={w}>
                                                        {w}
                                                    </option>
                                                ))}
                                            </select>
                                        </label>
                                        <label title={h.borderStyle}>
                                            <span>{h.borderStyle}</span>
                                            <select aria-label={h.borderStyle} value={borderStyleOf(draft)} onChange={(e) => setDraft((d) => ({ ...d, borderStyle: e.target.value as BorderStyle, border: true }))}>
                                                {BORDER_STYLES.map((st) => (
                                                    <option key={st} value={st}>
                                                        {h.borderStyles[st]}
                                                    </option>
                                                ))}
                                            </select>
                                        </label>
                                        <label className="sis-reg-head-toolbar__check" title={h.noBorder}>
                                            <input type="checkbox" checked={!draft.border} onChange={(e) => setDraft((d) => ({ ...d, border: !e.target.checked }))} />
                                            <span>{h.noBorder}</span>
                                        </label>
                                    </div>
                                </RibbonGroup>
                            </>
                        ) : null}
                    </div>
                </div>
            )}
            <div className={`sis-reg-head${tpl.border ? ' has-border' : ''}`} style={sheetStyle(tpl)} onPointerDown={() => setSelected(null)}>
                <div ref={areaRef} className="sis-reg-head__area">
                    {tpl.boxes.map((b) => {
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
                <span className="sis-reg-head__bottom" title={h.height} onPointerDown={(e) => drag(e, 'height')} />
            </div>
            <p className="sis-reg-head-hint">{h.hint}</p>
        </div>
    );
}
