import { SheetsPage, type SheetsProps } from '@/components/committee/sheets-page';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/i18n';
import type { BreadcrumbItem } from '@/types';

/** «اللجنة الامتحانية» › «التدقيق والاعتماد»: the committee's audit and decision on the sheets. */
export default function CommitteeReview(props: SheetsProps) {
    const c = t().committee;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: c.title, href: '/committee' },
        { title: c.sections.review, href: '/committee/review' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <SheetsPage mode="review" {...props} />
        </AppLayout>
    );
}
