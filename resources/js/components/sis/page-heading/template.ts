import type { CSSProperties } from 'react';

/**
 * «ترويسة الصفحات» — the template's shape, its default and how it is drawn (no React, no editor: every page imports
 * this; the editor is a separate chunk loaded only when someone edits). The server's twin is
 * `App\Application\Organization\Support\PageHeadingTemplate` (same rules, same defaults).
 */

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

export type BorderStyle = 'solid' | 'dashed' | 'dotted' | 'double';

export type HeadingTemplate = {
    height: number;
    margins: { top: number; right: number; bottom: number; left: number };
    border: boolean;
    /** The frame's colour (shown when `border` is on); missing on a template saved before = Oxford. */
    borderColor?: string;
    /** The frame's thickness in px and its line kind; missing on a template saved before = 1.5 px, solid. */
    borderWidth?: number;
    borderStyle?: BorderStyle;
    /** The background fill; null = no colour; missing on a template saved before = white. */
    fill?: string | null;
    boxes: HeadingBox[];
};

/** The shared prop: the school's stored heading (null = never saved → the default) and its version. */
export type PageHeadingProp = { version: number; template: HeadingTemplate | null } | null;

export const BORDER_STYLES: BorderStyle[] = ['solid', 'dashed', 'dotted', 'double'];
export const BORDER_WIDTHS = [0.5, 1, 1.5, 2, 3, 4, 6];
export const HEADING_FONTS = ['Segoe UI', 'Tahoma', 'Calibri', 'Aptos'];
export const HEADING_SIZES = [8, 9, 10, 11, 12, 13, 14, 15, 16, 18, 20, 22, 24, 26, 28, 32, 36, 40, 48];
/** The tokens a box may hold; each page fills the ones it knows (the school, the year and the page on every page). */
export const HEADING_TOKENS = ['المدرسة', 'السنة', 'الصفحة', 'الفرع', 'الاختصاص', 'الصف', 'الشعبة', 'المادة', 'مدرس المادة', 'المدرس المساعد'];

const DEFAULT_BORDER_WIDTH = 1.5;
const DEFAULT_FILL = '#ffffff';
const DEFAULT_BORDER_COLOR = '#1b263b';
export const fillOf = (tpl: HeadingTemplate): string | null => (tpl.fill === undefined ? DEFAULT_FILL : tpl.fill);
export const borderColorOf = (tpl: HeadingTemplate): string => tpl.borderColor ?? DEFAULT_BORDER_COLOR;
export const borderWidthOf = (tpl: HeadingTemplate): number => tpl.borderWidth ?? DEFAULT_BORDER_WIDTH;
export const borderStyleOf = (tpl: HeadingTemplate): BorderStyle => tpl.borderStyle ?? 'solid';

export const headingBox = (id: string, text: string, x: number, y: number, w: number, size: number, extra: Partial<HeadingBox> = {}): HeadingBox => ({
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

/**
 * The default layout for every page: the school on the right, the page's name and the year in the middle, the place
 * on the left. A box whose fields are all empty on a page is not drawn, so a page without a class shows no «الصف».
 */
export const DEFAULT_HEADING: HeadingTemplate = {
    height: 116,
    margins: { top: 10, right: 18, bottom: 10, left: 18 },
    border: true,
    borderColor: DEFAULT_BORDER_COLOR,
    borderWidth: DEFAULT_BORDER_WIDTH,
    borderStyle: 'solid',
    fill: DEFAULT_FILL,
    boxes: [
        headingBox('school', '{المدرسة}', 72, 16, 28, 20),
        headingBox('title', '{الصفحة}', 30, 0, 40, 22),
        headingBox('year', 'للعام الدراسي {السنة}', 30, 34, 40, 15),
        headingBox('subject', 'المادة : {المادة}', 30, 64, 40, 15),
        headingBox('branch', 'الفرع : {الفرع}', 0, 0, 30, 14, { align: 'right' }),
        headingBox('department', 'الاختصاص : {الاختصاص}', 0, 32, 30, 14, { align: 'right' }),
        headingBox('class', 'الصف : {الصف}', 15, 64, 15, 14, { align: 'right' }),
        headingBox('section', 'الشعبة : {الشعبة}', 0, 64, 15, 14, { align: 'right' }),
    ],
};

/** The stored template when it is usable, else the default. */
export const templateOf = (prop: PageHeadingProp): HeadingTemplate => (prop?.template && Array.isArray(prop.template.boxes) ? prop.template : DEFAULT_HEADING);

const TOKEN = /\{([^{}]+)\}/g;

/**
 * The box's text with its tokens filled; null when it holds tokens and none of them has a value on this page (a field
 * the page does not know counts as empty, so «الصف : {الصف}» disappears on a page without a class).
 */
export function fillTokens(text: string, values: Record<string, string>): string | null {
    let tokens = 0;
    let empty = 0;
    const out = text.replace(TOKEN, (match, name: string) => {
        if (!(HEADING_TOKENS as string[]).includes(name) && !(name in values)) {
            return match;
        }
        tokens++;
        const value = values[name] ?? '';
        if (value === '') {
            empty++;
        }

        return value;
    });

    return tokens > 0 && tokens === empty ? null : out;
}

export const boxStyle = (b: HeadingBox): CSSProperties => ({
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

/** The heading's own box: fill, frame, height and margins. */
export const sheetStyle = (tpl: HeadingTemplate): CSSProperties => ({
    background: fillOf(tpl) ?? 'transparent',
    ...(tpl.border ? { borderColor: borderColorOf(tpl), borderWidth: `${borderWidthOf(tpl)}px`, borderStyle: borderStyleOf(tpl) } : {}),
    height: `${tpl.height}px`,
    padding: `${tpl.margins.top}px ${tpl.margins.right}px ${tpl.margins.bottom}px ${tpl.margins.left}px`,
});

export const cloneTemplate = (tpl: HeadingTemplate): HeadingTemplate => JSON.parse(JSON.stringify(tpl)) as HeadingTemplate;
