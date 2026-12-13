import { Head, Link } from '@inertiajs/react';
import { t } from '@/i18n';

/** Shown instead of a blank 404 when a page needs an academic year and none exists yet (a fresh database). */
export default function AcademicYearRequired() {
    const i18n = t();

    return (
        <>
            <Head title={i18n.context.yearRequiredTitle} />
            <div className="sis-ops-hub mx-auto flex max-w-xl flex-col gap-5 p-6" dir="rtl" lang="ar">
                <header className="sis-ops-hub__hero">
                    <p className="sis-ops-hub__eyebrow">{i18n.brand}</p>
                    <h1 className="sis-ops-hub__title">{i18n.context.yearRequiredTitle}</h1>
                    <p className="sis-ops-hub__lead">{i18n.context.yearRequiredLead}</p>
                </header>

                <Link href="/dashboard" className="sis-ops-hub__link w-fit px-4 py-2 text-sm">
                    {i18n.dashboard.title}
                </Link>
            </div>
        </>
    );
}
