import type { ReactNode } from 'react';
import { hasIdCode, idCodeText } from '@/lib/id-code-display';

/**
 * The light background of an ID code (owner's request, 2026-12-18): the tables' own status tints — green when the
 * holder has a number, amber when not («sis-follow-up-tone--*», their `--follow-up-bg` / `--follow-up-icon`).
 */
export function IdCodeTint({ has, children }: { has: boolean; children: ReactNode }) {
    return (
        <span
            className={`inline-block rounded px-1.5 py-0.5 ${has ? 'sis-follow-up-tone--transfer' : 'sis-follow-up-tone--under-review'}`}
            style={{ background: 'var(--follow-up-bg)', color: 'var(--follow-up-icon)' }}
            dir={has ? 'ltr' : 'rtl'}
        >
            {children}
        </span>
    );
}

/**
 * A student's / teacher's ID code in a cell or a fact (PD-039): the code left-to-right, or «لا يوجد رقم تعريفي» in the
 * page's own direction when there is none or only a `STU-` placeholder — each on its light background.
 */
export function IdCode({ code }: { code: string | number | null | undefined }) {
    const has = hasIdCode(code);

    return <IdCodeTint has={has}>{has ? <bdi dir="ltr">{idCodeText(code)}</bdi> : idCodeText(code)}</IdCodeTint>;
}
