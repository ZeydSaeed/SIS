import { t } from '@/i18n';

/** System placeholder student numbers (`STU-000123`) are no ID code (PD-039) — server rule: AdoptLegacyIdCodesCommand::PLACEHOLDER. */
const PLACEHOLDER = /^STU-\d+$/i;

/** True when the value is a real ID code (not empty, not a `STU-` placeholder). */
export function hasIdCode(code: string | number | null | undefined): boolean {
    const value = String(code ?? '').trim();

    return value !== '' && !PLACEHOLDER.test(value);
}

/** A holder's ID code as shown in a list: the code, or «لا يوجد رقم تعريفي» when there is none (or only a placeholder). */
export function idCodeText(code: string | number | null | undefined): string {
    return hasIdCode(code) ? String(code).trim() : t().idCodes.noCode;
}
