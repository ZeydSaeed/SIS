import { Form, Head } from '@inertiajs/react';
import { Gavel, GraduationCap, LogOut, Presentation } from 'lucide-react';
import type { ReactNode } from 'react';
import { t } from '@/i18n';

export type PortalInfo = { kind: 'student' | 'teacher' | 'committee'; school: string; path: string };

/**
 * «البوابات الأكاديمية» (PD-038): the frame of a portal page — built for a phone first, then a tablet and a computer
 * (cyber_security's PortalLayout): a sticky bar with the school, the holder's name and «خروج» (icon only on a phone),
 * the page in one centred column. No staff chrome (sidebar, ribbon): a portal is opened by the ID code alone.
 */
export default function PortalLayout({
    portal,
    title,
    holderName,
    children,
}: {
    portal: PortalInfo;
    title: string;
    holderName?: string;
    children: ReactNode;
}) {
    const p = t().portal;
    const Icon = portal.kind === 'student' ? GraduationCap : portal.kind === 'committee' ? Gavel : Presentation;

    return (
        <div
            dir="rtl"
            lang="ar"
            className="flex min-h-svh flex-col bg-(--sis-pearl) text-(--sis-oxford)"
        >
            <Head title={title} />
            <header
                className="sticky top-0 z-10 bg-(--sis-night) text-white shadow-sm"
                style={{ paddingTop: 'env(safe-area-inset-top)' }}
            >
                <div className="mx-auto flex h-14 w-full max-w-3xl items-center gap-3 px-4">
                    <Icon className="size-6 shrink-0" aria-hidden />
                    <div className="min-w-0 flex-1 leading-tight">
                        <p className="truncate text-sm font-semibold">{p.kinds[portal.kind]}</p>
                        <p className="truncate text-xs text-white/75">{portal.school}</p>
                    </div>
                    {holderName !== undefined ? (
                        <>
                            <span className="hidden max-w-[40%] truncate text-sm sm:inline">{holderName}</span>
                            <Form action={`${portal.path}/logout`} method="post" className="print:hidden">
                                <button
                                    type="submit"
                                    className="inline-flex min-h-10 min-w-10 items-center justify-center gap-2 rounded-md px-2 text-sm hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-white"
                                >
                                    <LogOut className="size-5" aria-hidden />
                                    <span className="sr-only sm:not-sr-only">{p.home.signOut}</span>
                                </button>
                            </Form>
                        </>
                    ) : null}
                </div>
            </header>
            <main
                className="mx-auto w-full max-w-3xl flex-1 px-4 py-6 sm:py-8"
                style={{ paddingBottom: 'max(1.5rem, env(safe-area-inset-bottom))' }}
            >
                {children}
            </main>
        </div>
    );
}
