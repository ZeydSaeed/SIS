import { router } from '@inertiajs/react';
import { useCallback, useMemo, useRef } from 'react';
import { Pagination } from '@/components/attendance/attendance-chrome';
import type { CurriculumPagination } from '@/components/curriculum/curriculum-workspace';
import { IdCode } from '@/components/sis/id-code';
import {
    ariaSort,
    SortButton,
    useTableSort,
} from '@/components/sis/table-sort';
import { useAutoFitTableColumns } from '@/hooks/use-auto-fit-table-columns';
import { useFitTablePageSize } from '@/hooks/use-fit-table-page-size';
import { useSmoothVerticalScroll } from '@/hooks/use-smooth-vertical-scroll';
import { t } from '@/i18n';
import {
    clipRowsToFitPageSize,
    fitAwareLastPage,
    useDebouncedFitPageSync,
} from '@/lib/sis-ribbon-layout';

export type CurriculumStudentRow = {
    id: number;
    student_code: string | null;
    student_full_name: string | null;
    student_gender?: number | null;
    class_name: string | null;
    section_name: string | null;
};

/**
 * «الطلاب» of a curriculum page as the students and teachers lists (owner's request, 2026-12-19): as many rows as the
 * screen holds — the server pages by that size (a quiet `enrollment_per_page` visit once the layout settles; the rows
 * are clipped meanwhile) — columns fitted to their text and kept per user, the smooth scroll, header sort of the page
 * on screen and the pager. The first column ticks students (one, several, or all of the page); a click picks that
 * student alone, a double click opens its «المواد المسندة».
 */
export function CurriculumStudentsTable({
    curriculumId,
    rows,
    pagination,
    checkedIds,
    onCheckedChange,
    onOpen,
    searching,
}: {
    curriculumId: number;
    rows: CurriculumStudentRow[];
    pagination: CurriculumPagination;
    checkedIds: number[];
    onCheckedChange: (ids: number[]) => void;
    /** «المواد المسندة» of these students. */
    onOpen: (ids: number[]) => void;
    searching: boolean;
}) {
    const i18n = t();
    const c = i18n.curriculum;
    const tableRef = useRef<HTMLTableElement>(null);
    const scrollerRef = useRef<HTMLDivElement>(null);

    const fitPageSize = useFitTablePageSize(scrollerRef, {
        fallbackRows: pagination.per_page,
        enabled: true,
    });
    const pageRows = useMemo(
        () => clipRowsToFitPageSize(rows, fitPageSize),
        [rows, fitPageSize],
    );
    const genderText = (gender: number | null | undefined): string =>
        gender === 1
            ? i18n.students.male
            : gender === 2
              ? i18n.students.female
              : '—';
    const { rows: displayRows, sort } = useTableSort(pageRows, (row, key) => {
        switch (key) {
            case 'code':
                return row.student_code ?? null;
            case 'name':
                return row.student_full_name ?? null;
            case 'gender':
                return row.student_gender ?? null;
            case 'class':
                return row.class_name ?? null;
            case 'section':
                return row.section_name ?? null;
            default:
                return null;
        }
    });
    const lastPage = fitAwareLastPage(
        pagination.total,
        fitPageSize,
        Math.max(1, pagination.last_page),
    );
    const rowOffset = (pagination.page - 1) * pagination.per_page;
    const allChecked =
        displayRows.length > 0 &&
        displayRows.every((row) => checkedIds.includes(row.id));
    const toggle = (id: number): void =>
        onCheckedChange(
            checkedIds.includes(id)
                ? checkedIds.filter((value) => value !== id)
                : [...checkedIds, id],
        );

    /** A visit of this page with the current query (tab, search, section …) and the given changes. */
    const visit = useCallback(
        (
            changes: Record<string, string | number | null>,
            quiet: boolean,
            only: string[],
        ) => {
            const params: Record<string, string> = Object.fromEntries(
                new URLSearchParams(window.location.search),
            );
            params.tab = 'students';
            delete params.subjects_for;
            delete params.enrollment_id;
            for (const [key, value] of Object.entries(changes)) {
                if (value === null) {
                    delete params[key];
                } else {
                    params[key] = String(value);
                }
            }
            router.get(`/curriculum/curricula/${curriculumId}`, params, {
                preserveState: true,
                preserveScroll: true,
                replace: quiet,
                only,
                showProgress: !quiet,
            });
        },
        [curriculumId],
    );
    const syncFitPageSize = useCallback(
        (nextPerPage: number) =>
            visit(
                {
                    enrollment_per_page: nextPerPage,
                    enrollment_page: Math.min(
                        pagination.page,
                        Math.max(
                            1,
                            Math.ceil(
                                pagination.total / Math.max(1, nextPerPage),
                            ),
                        ),
                    ),
                },
                true,
                ['enrollments', 'filters'],
            ),
        [pagination.page, pagination.total, visit],
    );
    useDebouncedFitPageSync(fitPageSize, pagination.per_page, syncFitPageSize);

    useAutoFitTableColumns(tableRef, scrollerRef, {
        storageKey: 'curriculum.students.v2',
        columnSignature: 'v2',
        enabled: displayRows.length > 0,
        rowsKey: displayRows.map((row) => row.id).join(','),
    });
    useSmoothVerticalScroll(scrollerRef, displayRows.length > 0);

    const head = (key: string, label: string) => (
        <th
            aria-sort={ariaSort(sort, key)}
            className={
                key === 'name'
                    ? 'sis-admission-drafts-table__name-head'
                    : undefined
            }
        >
            <SortButton sort={sort} column={key}>
                {label}
            </SortButton>
        </th>
    );

    return (
        <section
            aria-label={c.enrollmentsTitle}
            className="flex min-h-0 flex-1 flex-col"
        >
            <div className="sis-admission-periods-table sis-admission-drafts-table">
                <div
                    className="sis-admission-drafts-table__scroller"
                    ref={scrollerRef}
                >
                    <table ref={tableRef}>
                        <caption className="sr-only">
                            {c.enrollmentsCaption}
                        </caption>
                        <thead>
                            <tr>
                                <th className="sis-admission-drafts-table__select">
                                    <input
                                        type="checkbox"
                                        checked={allChecked}
                                        disabled={displayRows.length === 0}
                                        onChange={() =>
                                            onCheckedChange(
                                                allChecked
                                                    ? []
                                                    : displayRows.map(
                                                          (row) => row.id,
                                                      ),
                                            )
                                        }
                                        aria-label={c.selectAllStudents}
                                    />
                                </th>
                                <th className="sis-admission-drafts-table__num">
                                    #
                                </th>
                                {head('code', c.studentIdCode)}
                                {head('name', c.studentName)}
                                {head('gender', i18n.students.gender)}
                                {head('class', c.gradeLevel)}
                                {head('section', c.section)}
                            </tr>
                        </thead>
                        <tbody>
                            {displayRows.length === 0 ? (
                                <tr className="sis-attendance-table__empty">
                                    <td colSpan={7}>
                                        {searching
                                            ? c.emptySearch
                                            : c.enrollmentsEmptyTitle}
                                    </td>
                                </tr>
                            ) : null}
                            {displayRows.map((row, index) => {
                                const checked = checkedIds.includes(row.id);

                                return (
                                    <tr
                                        key={row.id}
                                        className={
                                            checked
                                                ? 'sis-admission-periods-table__row--selected'
                                                : undefined
                                        }
                                        aria-selected={checked}
                                        tabIndex={0}
                                        // A click picks this student alone; a double click opens its subjects.
                                        onClick={() =>
                                            onCheckedChange([row.id])
                                        }
                                        onDoubleClick={() => onOpen([row.id])}
                                        onKeyDown={(event) => {
                                            if (event.key === 'Enter') {
                                                event.preventDefault();
                                                onOpen([row.id]);
                                            } else if (event.key === ' ') {
                                                event.preventDefault();
                                                toggle(row.id);
                                            }
                                        }}
                                    >
                                        <td className="sis-admission-drafts-table__select">
                                            <input
                                                type="checkbox"
                                                checked={checked}
                                                onChange={() => toggle(row.id)}
                                                onClick={(event) =>
                                                    event.stopPropagation()
                                                }
                                                onDoubleClick={(event) =>
                                                    event.stopPropagation()
                                                }
                                                aria-label={
                                                    row.student_full_name ??
                                                    String(row.id)
                                                }
                                            />
                                        </td>
                                        <td className="sis-admission-drafts-table__num">
                                            {rowOffset + index + 1}
                                        </td>
                                        <td className="sis-admission-drafts-table__text">
                                            <IdCode code={row.student_code} />
                                        </td>
                                        <td className="sis-admission-drafts-table__name">
                                            <div className="sis-students-table__cell-scroll">
                                                {row.student_full_name ?? '—'}
                                            </div>
                                        </td>
                                        <td className="sis-admission-drafts-table__text">
                                            {genderText(row.student_gender)}
                                        </td>
                                        <td className="sis-admission-drafts-table__text">
                                            {row.class_name ?? '—'}
                                        </td>
                                        <td className="sis-admission-drafts-table__text">
                                            {row.section_name ?? '—'}
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>
            </div>
            <Pagination
                page={Math.min(pagination.page, lastPage)}
                lastPage={lastPage}
                onPage={(n) => {
                    if (n >= 1 && n <= lastPage && n !== pagination.page) {
                        onCheckedChange([]);
                        visit(
                            {
                                enrollment_page: n,
                                enrollment_per_page: fitPageSize,
                            },
                            false,
                            ['enrollments', 'filters'],
                        );
                    }
                }}
                label={c.enrollmentsTitle}
            />
        </section>
    );
}
