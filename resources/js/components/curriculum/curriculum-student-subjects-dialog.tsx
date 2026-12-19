import { router, usePage } from '@inertiajs/react';
import { BadgeCheck, Ban, CircleDashed } from 'lucide-react';
import { useCallback, useEffect, useMemo, useState } from 'react';
import AppLogo from '@/components/app-logo';
import type { CurriculumStudentRow } from '@/components/curriculum/curriculum-students-table';
import {
    newIdempotencyKey,
    type LinkedSubjectRow,
    type SubjectRow,
} from '@/components/curriculum/curriculum-workspace';
import { SheetSection } from '@/components/sis/admission-sheet';
import { ConfirmDialog } from '@/components/sis/confirm-dialog';
import { IdCode } from '@/components/sis/id-code';
import { SisListSelect } from '@/components/sis/sis-list-select';
import {
    StatusBadge,
    tableStatusCellClass,
} from '@/components/sis/table-status-badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogTitle } from '@/components/ui/dialog';
import { WindowControls } from '@/components/window-controls';
import { useDragScroll } from '@/hooks/use-drag-scroll';
import { useSheetMaximize } from '@/hooks/use-sheet-maximize';
import { useSmoothDialogDrag } from '@/hooks/use-smooth-dialog-drag';
import { t } from '@/i18n';
import { resolveErrorMessage } from '@/lib/format-inertia-errors';

/** One assigned subject of a student (the page's `studentSubjects` prop). */
export type StudentSubjectRow = {
    id: number;
    subject_id: number;
    subject_code: string | null;
    subject_name: string | null;
    is_elective: boolean;
};

/** The URL query with the chosen students' subjects asked for (`subjects_for`), on this same page. */
function loadStudentSubjects(curriculumId: number, ids: number[]): void {
    const params: Record<string, string> = Object.fromEntries(
        new URLSearchParams(window.location.search),
    );
    params.subjects_for = ids.join(',');
    router.get(`/curriculum/curricula/${curriculumId}`, params, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        only: ['studentSubjects'],
    });
}

type CancelTarget = { linkId: number; subject: string; student: string };

/**
 * «المواد المسندة» of the students chosen on a curriculum page (double click on a student, or «تحرير ← عرض المواد
 * المسندة»): the system's record window — the title bar stays, the students scroll up and down (smoothly, by wheel,
 * drag or keys), a section per student with its place, the curriculum's subjects each «معيّنة» or not, any subject
 * assigned outside the curriculum, and (with the permission) «تعيين المادة» / «إلغاء» / «تعيين كل الناقصة» /
 * «إضافة مادة».
 */
export function CurriculumStudentSubjectsDialog({
    curriculumId,
    students,
    lines,
    subjectOptions,
    studentSubjects,
    canAssign,
    onClose,
}: {
    curriculumId: number;
    students: CurriculumStudentRow[];
    /** The curriculum's active subject lines. */
    lines: LinkedSubjectRow[];
    /** The school's subjects («إضافة مادة» offers the active ones a student does not have). */
    subjectOptions: SubjectRow[];
    /** Enrollment id → its active subjects (absent until loaded). */
    studentSubjects: Record<string, StudentSubjectRow[] | undefined>;
    canAssign: boolean;
    onClose: () => void;
}) {
    const i18n = t();
    const c = i18n.curriculum;
    const idsKey = students.map((student) => student.id).join(',');
    const [pending, setPending] = useState(false);
    const [cancelTarget, setCancelTarget] = useState<CancelTarget | null>(null);
    /** «إضافة مادة»: the subject picked for each student. */
    const [picked, setPicked] = useState<Record<number, string>>({});
    const errors = (usePage().props.errors ?? {}) as Record<
        string,
        string | undefined
    >;
    const error = errors.enrollment_subject
        ? resolveErrorMessage(
              errors.enrollment_subject,
              errors.enrollment_subject,
          )
        : null;

    const reload = useCallback(() => {
        if (idsKey !== '') {
            loadStudentSubjects(curriculumId, idsKey.split(',').map(Number));
        }
    }, [curriculumId, idsKey]);
    useEffect(() => reload(), [reload]);

    const { contentRef, heroDragProps, bringToFront, resizeHandles } =
        useSmoothDialogDrag(true, {
            resizable: true,
            minSize: { width: 520, height: 360 },
        });
    const { maximized, toggleMaximize, maximizeClassName } =
        useSheetMaximize(contentRef);
    // The students glide up and down: the wheel eases, a drag coasts, the arrows / Page Up-Down / Home-End move.
    const scrollRef = useDragScroll<HTMLDivElement>(
        true,
        'input, textarea, select, button, a, label, [role="combobox"], [role="option"], [role="listbox"], [data-drag-scroll-ignore]',
    );
    const title =
        students.length > 1
            ? `${c.studentSubjectsTitle} (${students.length})`
            : c.studentSubjectsTitle;
    const curriculumSubjectIds = useMemo(
        () => new Set(lines.map((line) => line.subject_id)),
        [lines],
    );

    /** The assignments one after another (each reloads the page); a refusal stops the rest. */
    const assignAll = (
        items: Array<{
            enrollmentId: number;
            subjectId: number;
            elective: boolean;
        }>,
    ): void => {
        const queue = [...items];
        setPending(true);
        const next = (): void => {
            const item = queue.shift();
            if (item === undefined) {
                setPending(false);
                reload();

                return;
            }
            router.post(
                `/curriculum/enrollments/${item.enrollmentId}/subjects`,
                { subject_id: item.subjectId, is_elective: item.elective },
                {
                    preserveScroll: true,
                    preserveState: true,
                    headers: {
                        'X-Idempotency-Key': newIdempotencyKey(
                            'curriculum-enroll-subject',
                        ),
                    },
                    onSuccess: (visit) => {
                        const failed =
                            Object.keys(
                                (visit.props.errors ?? {}) as Record<
                                    string,
                                    unknown
                                >,
                            ).length > 0;
                        if (failed) {
                            queue.length = 0;
                        }
                        next();
                    },
                    onError: () => {
                        queue.length = 0;
                        next();
                    },
                },
            );
        };
        next();
    };

    const cancelSubject = (): void => {
        if (!cancelTarget) {
            return;
        }
        setPending(true);
        router.post(
            `/curriculum/enrollment-subjects/${cancelTarget.linkId}/deactivate`,
            {},
            {
                preserveScroll: true,
                preserveState: true,
                headers: {
                    'X-Idempotency-Key': newIdempotencyKey(
                        'curriculum-enroll-subject-cancel',
                    ),
                },
                onFinish: () => {
                    setPending(false);
                    setCancelTarget(null);
                    reload();
                },
            },
        );
    };

    if (students.length === 0) {
        return null;
    }

    return (
        <>
            <Dialog
                open
                modal={false}
                onOpenChange={(open) => {
                    if (!open) {
                        onClose();
                    }
                }}
            >
                <DialogContent
                    ref={contentRef}
                    className={`sis-admission-draft-dialog sis-admission-sheet-dialog sis-student-sheet-dialog sis-enrollment-record-sheet${maximizeClassName}`}
                    overlayClassName="sis-admission-sheet-dialog__overlay"
                    dir="rtl"
                    lang="ar"
                    onOpenAutoFocus={(event) => event.preventDefault()}
                    onCloseAutoFocus={(event) => event.preventDefault()}
                    onInteractOutside={(event) => event.preventDefault()}
                    onPointerDownOutside={(event) => event.preventDefault()}
                    onPointerDownCapture={bringToFront}
                >
                    <DialogTitle className="sr-only">{title}</DialogTitle>
                    {maximized ? null : resizeHandles}
                    <article
                        className="sis-admission-draft-form sis-admission-sheet sis-student-record-form flex min-h-0 flex-col"
                        style={{
                            maxHeight: maximized
                                ? '100%'
                                : 'calc(100vh - 0.35rem)',
                            height: '100%',
                        }}
                        dir="rtl"
                        lang="ar"
                    >
                        <header
                            className="sis-admission-sheet__hero shrink-0"
                            {...(maximized ? {} : heroDragProps)}
                        >
                            <WindowControls
                                className="sis-admission-sheet__window-controls"
                                label={i18n.window.controls}
                                minimizeLabel={i18n.window.minimize}
                                maximizeLabel={i18n.window.maximize}
                                restoreLabel={i18n.window.restore}
                                closeLabel={i18n.window.close}
                                minimizable={false}
                                maximizable
                                maximized={maximized}
                                onMaximize={toggleMaximize}
                                onClose={onClose}
                            />
                            <div className="sis-admission-sheet__hero-copy">
                                <p className="sis-admission-sheet__hero-title">
                                    {title}
                                </p>
                            </div>
                            <div className="sis-admission-sheet__hero-logo">
                                <AppLogo
                                    tone="on-dark"
                                    className="sis-admission-sheet__logo"
                                />
                            </div>
                        </header>

                        {error ? (
                            <div
                                className="shrink-0 rounded-md border border-[color:var(--sis-powder-blush)] bg-[color-mix(in_srgb,var(--sis-powder-blush)_12%,white)] p-3 text-sm"
                                role="alert"
                            >
                                {error}
                            </div>
                        ) : null}

                        {/* The students, one section after another, scrolling up and down under the fixed title bar. */}
                        <div
                            ref={scrollRef}
                            tabIndex={0}
                            className="sis-scroll-y-thin min-h-0 overflow-y-auto outline-none"
                            // The shared thin scroller fills a page (flex 1 1 0); in a window sized by its content it must
                            // take its content's height (shrinking only at the window's limit), or it collapses to nothing.
                            style={{ flex: '1 1 auto' }}
                            aria-label={title}
                        >
                            {students.map((student) => {
                                const assigned =
                                    studentSubjects[String(student.id)];
                                const assignedIds = new Set(
                                    (assigned ?? []).map(
                                        (row) => row.subject_id,
                                    ),
                                );
                                const linkOf = new Map(
                                    (assigned ?? []).map((row) => [
                                        row.subject_id,
                                        row.id,
                                    ]),
                                );
                                const outside = (assigned ?? []).filter(
                                    (row) =>
                                        !curriculumSubjectIds.has(
                                            row.subject_id,
                                        ),
                                );
                                const missing = lines.filter(
                                    (line) => !assignedIds.has(line.subject_id),
                                );
                                const inCurriculum =
                                    lines.length - missing.length;
                                const name =
                                    student.student_full_name ??
                                    String(student.id);
                                const addable = subjectOptions
                                    .filter(
                                        (subject) =>
                                            subject.status === 1 &&
                                            !assignedIds.has(subject.id),
                                    )
                                    .map((subject) => ({
                                        value: String(subject.id),
                                        label: `${subject.name} (${subject.code})`,
                                    }));
                                const pick = picked[student.id] ?? '';
                                const actions =
                                    canAssign && assigned !== undefined;
                                const cancelButton = (
                                    linkId: number,
                                    subject: string,
                                ) => (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        disabled={pending}
                                        title={c.cancelStudentSubjectTitle}
                                        onClick={() =>
                                            setCancelTarget({
                                                linkId,
                                                subject,
                                                student: name,
                                            })
                                        }
                                    >
                                        {c.cancelStudentSubject}
                                    </Button>
                                );

                                return (
                                    <SheetSection
                                        key={student.id}
                                        id={`student-subjects-${student.id}`}
                                        title={name}
                                    >
                                        <div className="sis-admission-sheet__row sis-admission-sheet__row--track5">
                                            <ReadField label={c.studentIdCode}>
                                                <IdCode
                                                    code={student.student_code}
                                                />
                                            </ReadField>
                                            <ReadField
                                                label={c.studentPlacement}
                                            >
                                                {[
                                                    student.class_name,
                                                    student.section_name,
                                                ]
                                                    .filter(Boolean)
                                                    .join(' / ') || '—'}
                                            </ReadField>
                                            <ReadField
                                                label={c.studentSubjectsTitle}
                                            >
                                                {assigned === undefined
                                                    ? c.studentSubjectsLoading
                                                    : c.studentSubjectsCount
                                                          .replace(
                                                              ':n',
                                                              String(
                                                                  inCurriculum,
                                                              ),
                                                          )
                                                          .replace(
                                                              ':total',
                                                              String(
                                                                  lines.length,
                                                              ),
                                                          )}
                                            </ReadField>
                                        </div>

                                        {actions ? (
                                            <div className="flex flex-wrap items-end gap-2 py-2">
                                                <label className="sis-admission-sheet__field">
                                                    <span className="sis-admission-sheet__label">
                                                        {c.addStudentSubject}
                                                    </span>
                                                    <SisListSelect
                                                        value={pick}
                                                        options={addable}
                                                        includeBlank
                                                        ariaLabel={`${c.addStudentSubjectPick} — ${name}`}
                                                        onChange={(value) =>
                                                            setPicked(
                                                                (current) => ({
                                                                    ...current,
                                                                    [student.id]:
                                                                        value,
                                                                }),
                                                            )
                                                        }
                                                        className="sis-admission-sheet-list-select"
                                                        triggerClassName="sis-admission-sheet__control sis-admission-draft-select"
                                                        menuClassName="sis-admission-sheet-list-select__menu"
                                                    />
                                                </label>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    disabled={
                                                        pending || pick === ''
                                                    }
                                                    onClick={() => {
                                                        const subjectId =
                                                            Number(pick);
                                                        const line = lines.find(
                                                            (item) =>
                                                                item.subject_id ===
                                                                subjectId,
                                                        );
                                                        setPicked(
                                                            (current) => ({
                                                                ...current,
                                                                [student.id]:
                                                                    '',
                                                            }),
                                                        );
                                                        // A curriculum subject keeps its kind; any other is an added (elective) subject.
                                                        assignAll([
                                                            {
                                                                enrollmentId:
                                                                    student.id,
                                                                subjectId,
                                                                elective: line
                                                                    ? !line.is_required
                                                                    : true,
                                                            },
                                                        ]);
                                                    }}
                                                >
                                                    {c.addStudentSubject}
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    disabled={
                                                        pending ||
                                                        missing.length === 0
                                                    }
                                                    onClick={() =>
                                                        assignAll(
                                                            missing.map(
                                                                (line) => ({
                                                                    enrollmentId:
                                                                        student.id,
                                                                    subjectId:
                                                                        line.subject_id,
                                                                    elective:
                                                                        !line.is_required,
                                                                }),
                                                            ),
                                                        )
                                                    }
                                                >
                                                    {c.assignMissingSubjects} (
                                                    {missing.length})
                                                </Button>
                                            </div>
                                        ) : null}

                                        <div className="sis-admission-periods-table sis-admission-drafts-table">
                                            <div className="sis-admission-drafts-table__scroller sis-scroll-x-thin">
                                                <table>
                                                    <caption className="sr-only">
                                                        {c.studentSubjectsTitle}{' '}
                                                        — {name}
                                                    </caption>
                                                    <thead>
                                                        <tr>
                                                            <th className="sis-admission-drafts-table__num">
                                                                #
                                                            </th>
                                                            <th className="sis-admission-drafts-table__name-head">
                                                                {c.subjectName}
                                                            </th>
                                                            <th>
                                                                {c.subjectCode}
                                                            </th>
                                                            <th>
                                                                {c.subjectKind}
                                                            </th>
                                                            <th>
                                                                {c.subjectState}
                                                            </th>
                                                            {actions ? (
                                                                <th>
                                                                    {
                                                                        c.studentSubjectActions
                                                                    }
                                                                </th>
                                                            ) : null}
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        {lines.map(
                                                            (line, index) => {
                                                                const has =
                                                                    assignedIds.has(
                                                                        line.subject_id,
                                                                    );
                                                                const linkId =
                                                                    linkOf.get(
                                                                        line.subject_id,
                                                                    );

                                                                return (
                                                                    <tr
                                                                        key={
                                                                            line.id
                                                                        }
                                                                    >
                                                                        <td className="sis-admission-drafts-table__num">
                                                                            {index +
                                                                                1}
                                                                        </td>
                                                                        <td className="sis-admission-drafts-table__name">
                                                                            {line.subject_name ??
                                                                                line.subject_id}
                                                                        </td>
                                                                        <td
                                                                            className="sis-admission-drafts-table__text"
                                                                            dir="ltr"
                                                                        >
                                                                            {line.subject_code ??
                                                                                '—'}
                                                                        </td>
                                                                        <td className="sis-admission-drafts-table__text">
                                                                            {line.is_required
                                                                                ? c.isRequired
                                                                                : c.subjectTypeElective}
                                                                        </td>
                                                                        {assigned ===
                                                                        undefined ? (
                                                                            <td
                                                                                className={tableStatusCellClass(
                                                                                    'withdrawn',
                                                                                )}
                                                                            >
                                                                                <StatusBadge
                                                                                    icon={
                                                                                        CircleDashed
                                                                                    }
                                                                                >
                                                                                    {
                                                                                        c.studentSubjectsLoading
                                                                                    }
                                                                                </StatusBadge>
                                                                            </td>
                                                                        ) : has ? (
                                                                            <td
                                                                                className={tableStatusCellClass(
                                                                                    'transfer',
                                                                                )}
                                                                            >
                                                                                <StatusBadge
                                                                                    icon={
                                                                                        BadgeCheck
                                                                                    }
                                                                                >
                                                                                    {
                                                                                        c.assignedYes
                                                                                    }
                                                                                </StatusBadge>
                                                                            </td>
                                                                        ) : (
                                                                            <td
                                                                                className={tableStatusCellClass(
                                                                                    'under-review',
                                                                                )}
                                                                            >
                                                                                <StatusBadge
                                                                                    icon={
                                                                                        Ban
                                                                                    }
                                                                                >
                                                                                    {
                                                                                        c.assignedNo
                                                                                    }
                                                                                </StatusBadge>
                                                                            </td>
                                                                        )}
                                                                        {actions ? (
                                                                            <td className="sis-admission-drafts-table__text">
                                                                                {has &&
                                                                                linkId !==
                                                                                    undefined ? (
                                                                                    cancelButton(
                                                                                        linkId,
                                                                                        line.subject_name ??
                                                                                            String(
                                                                                                line.subject_id,
                                                                                            ),
                                                                                    )
                                                                                ) : (
                                                                                    <Button
                                                                                        type="button"
                                                                                        variant="outline"
                                                                                        size="sm"
                                                                                        disabled={
                                                                                            pending
                                                                                        }
                                                                                        onClick={() =>
                                                                                            assignAll(
                                                                                                [
                                                                                                    {
                                                                                                        enrollmentId:
                                                                                                            student.id,
                                                                                                        subjectId:
                                                                                                            line.subject_id,
                                                                                                        elective:
                                                                                                            !line.is_required,
                                                                                                    },
                                                                                                ],
                                                                                            )
                                                                                        }
                                                                                    >
                                                                                        {
                                                                                            c.assignSubject
                                                                                        }
                                                                                    </Button>
                                                                                )}
                                                                            </td>
                                                                        ) : null}
                                                                    </tr>
                                                                );
                                                            },
                                                        )}
                                                        {outside.map(
                                                            (row, index) => (
                                                                <tr
                                                                    key={`outside-${row.id}`}
                                                                >
                                                                    <td className="sis-admission-drafts-table__num">
                                                                        {lines.length +
                                                                            index +
                                                                            1}
                                                                    </td>
                                                                    <td className="sis-admission-drafts-table__name">
                                                                        {row.subject_name ??
                                                                            row.subject_id}
                                                                    </td>
                                                                    <td
                                                                        className="sis-admission-drafts-table__text"
                                                                        dir="ltr"
                                                                    >
                                                                        {row.subject_code ??
                                                                            '—'}
                                                                    </td>
                                                                    <td className="sis-admission-drafts-table__text">
                                                                        {row.is_elective
                                                                            ? c.subjectTypeElective
                                                                            : c.isRequired}
                                                                    </td>
                                                                    <td
                                                                        className={tableStatusCellClass(
                                                                            'waitlisted',
                                                                        )}
                                                                    >
                                                                        <StatusBadge
                                                                            icon={
                                                                                BadgeCheck
                                                                            }
                                                                        >
                                                                            {
                                                                                c.outsideCurriculum
                                                                            }
                                                                        </StatusBadge>
                                                                    </td>
                                                                    {actions ? (
                                                                        <td className="sis-admission-drafts-table__text">
                                                                            {cancelButton(
                                                                                row.id,
                                                                                row.subject_name ??
                                                                                    String(
                                                                                        row.subject_id,
                                                                                    ),
                                                                            )}
                                                                        </td>
                                                                    ) : null}
                                                                </tr>
                                                            ),
                                                        )}
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                    </SheetSection>
                                );
                            })}
                        </div>

                        <div className="sis-admission-sheet__actions shrink-0">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={onClose}
                            >
                                {i18n.window.close}
                            </Button>
                        </div>
                    </article>
                </DialogContent>
            </Dialog>
            <ConfirmDialog
                open={cancelTarget !== null}
                title={c.cancelStudentSubjectTitle}
                description={
                    cancelTarget
                        ? c.confirmCancelStudentSubject
                              .replace(':subject', cancelTarget.subject)
                              .replace(':student', cancelTarget.student)
                        : ''
                }
                confirmPending={pending}
                tone="danger"
                onConfirm={cancelSubject}
                onOpenChange={(open) => {
                    if (!open) {
                        setCancelTarget(null);
                    }
                }}
            />
        </>
    );
}

/** A read-only field of the record window (label above, value in the field box). */
function ReadField({
    label,
    children,
}: {
    label: string;
    children: React.ReactNode;
}) {
    return (
        <div className="sis-admission-sheet__field">
            <span className="sis-admission-sheet__label">{label}</span>
            <div className="sis-admission-sheet__control sis-admission-draft-field--filled sis-admission-draft-readonly">
                {children}
            </div>
        </div>
    );
}
