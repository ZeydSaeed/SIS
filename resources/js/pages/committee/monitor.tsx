import { SheetsPage, type SheetsProps } from '@/components/committee/sheets-page';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/i18n';
import type { BreadcrumbItem } from '@/types';

/** «اللجنة الامتحانية» › «متابعة الإدخال»: progress, entry share and lateness of every sheet. */
export default function CommitteeMonitor(props: SheetsProps) {
    const c = t().committee;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: c.title, href: '/committee' },
        { title: c.sections.monitor, href: '/committee/monitor' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <SheetsPage mode="monitor" {...props} />
        </AppLayout>
    );
}
