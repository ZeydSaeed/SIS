import { router } from '@inertiajs/react';
import { BadgeCheck, Ban, CircleDashed } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import AppLogo from '@/components/app-logo';
import type { CurriculumStudentRow } from '@/components/curriculum/curriculum-students-table';
import {
    newIdempotencyKey,
    type LinkedSubjectRow,
} from '@/components/curriculum/curriculum-workspace';
import { SheetSection } from '@/components/sis/admission-sheet';
import { IdCode } from '@/components/sis/id-code';
import {
    StatusBadge,
    tableStatusCellClass,
} from '@/components/sis/table-status-badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogTitle } from '@/components/ui/dialog';
import { WindowControls } from '@/components/window-controls';
import { useSheetMaximize } from '@/hooks/use-sheet-maximize';
import { useSmoothDialogDrag } from '@/hooks/use-smooth-dialog-drag';
import { t } from '@/i18n';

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

/**
 * «المواد المسندة» of the students chosen on a curriculum page (double click on a student, or «تحرير ← عرض المواد
 * المسندة»): the system's record window — a section per student with its place, then the curriculum's subjects, each
 * «معيّنة» or not (with «إسناد» for one that is missing), and any subject assigned outside the curriculum.
 */
export function CurriculumStudentSubjectsDialog({
    curriculumId,
    students,
    lines,
    studentSubjects,
    canAssign,
    onClose,
}: {
    curriculumId: number;
    students: CurriculumStudentRow[];
    /** The curriculum's active subject lines. */
    lines: LinkedSubjectRow[];
    /** Enrollment id → its active subjects (absent until loaded). */
    studentSubjects: Record<string, StudentSubjectRow[] | undefined>;
    canAssign: boolean;
    onClose: () => void;
}) {
    const i18n = t();
    const c = i18n.curriculum;
    const idsKey = students.map((student) => student.id).join(',');
    const [pending, setPending] = useState<string | null>(null);

    useEffect(() => {
        if (idsKey !== '') {
            loadStudentSubjects(curriculumId, idsKey.split(',').map(Number));
        }
    }, [curriculumId, idsKey]);

    const { contentRef, heroDragProps, bringToFront, resizeHandles } =
        useSmoothDialogDrag(true, {
            resizable: true,
            minSize: { width: 520, height: 360 },
        });
    const { maximized, toggleMaximize, maximizeClassName } =
        useSheetMaximize(contentRef);
    const title =
        students.length > 1
            ? `${c.studentSubjectsTitle} (${students.length})`
            : c.studentSubjectsTitle;
    const curriculumSubjectIds = useMemo(
        () => new Set(lines.map((line) => line.subject_id)),
        [lines],
    );

    const assign = (enrollmentId: number, line: LinkedSubjectRow): void => {
        const key = `${enrollmentId}:${line.subject_id}`;
        setPending(key);
        router.post(
            `/curriculum/enrollments/${enrollmentId}/subjects`,
            { subject_id: line.subject_id, is_elective: !line.is_required },
            {
                preserveScroll: true,
                preserveState: true,
                headers: {
                    'X-Idempotency-Key': newIdempotencyKey(
                        'curriculum-enroll-subject',
                    ),
                },
                onFinish: () => {
                    setPending(null);
                    loadStudentSubjects(
                        curriculumId,
                        students.map((student) => student.id),
                    );
                },
            },
        );
    };

    if (students.length === 0) {
        return null;
    }

    return (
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
                    className="sis-admission-draft-form sis-admission-sheet sis-student-record-form"
                    dir="rtl"
                    lang="ar"
                >
                    <header
                        className="sis-admission-sheet__hero"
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

                    {students.map((student) => {
                        const assigned = studentSubjects[String(student.id)];
                        const assignedIds = new Set(
                            (assigned ?? []).map((row) => row.subject_id),
                        );
                        const outside = (assigned ?? []).filter(
                            (row) => !curriculumSubjectIds.has(row.subject_id),
                        );
                        const inCurriculum = lines.filter((line) =>
                            assignedIds.has(line.subject_id),
                        ).length;

                        return (
                            <SheetSection
                                key={student.id}
                                id={`student-subjects-${student.id}`}
                                title={
                                    student.student_full_name ??
                                    String(student.id)
                                }
                            >
                                <div className="sis-admission-sheet__row sis-admission-sheet__row--track5">
                                    <ReadField label={c.studentIdCode}>
                                        <IdCode code={student.student_code} />
                                    </ReadField>
                                    <ReadField label={c.studentPlacement}>
                                        {[
                                            student.class_name,
                                            student.section_name,
                                        ]
                                            .filter(Boolean)
                                            .join(' / ') || '—'}
                                    </ReadField>
                                    <ReadField label={c.studentSubjectsTitle}>
                                        {assigned === undefined
                                            ? c.studentSubjectsLoading
                                            : c.studentSubjectsCount
                                                  .replace(
                                                      ':n',
                                                      String(inCurriculum),
                                                  )
                                                  .replace(
                                                      ':total',
                                                      String(lines.length),
                                                  )}
                                    </ReadField>
                                </div>
                                <div className="sis-admission-periods-table sis-admission-drafts-table">
                                    <div className="sis-admission-drafts-table__scroller sis-scroll-x-thin">
                                        <table>
                                            <caption className="sr-only">
                                                {c.studentSubjectsTitle} —{' '}
                                                {student.student_full_name}
                                            </caption>
                                            <thead>
                                                <tr>
                                                    <th className="sis-admission-drafts-table__num">
                                                        #
                                                    </th>
                                                    <th className="sis-admission-drafts-table__name-head">
                                                        {c.subjectName}
                                                    </th>
                                                    <th>{c.subjectCode}</th>
                                                    <th>{c.subjectKind}</th>
                                                    <th>{c.subjectState}</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {lines.map((line, index) => {
                                                    const has = assignedIds.has(
                                                        line.subject_id,
                                                    );
                                                    const key = `${student.id}:${line.subject_id}`;

                                                    return (
                                                        <tr key={line.id}>
                                                            <td className="sis-admission-drafts-table__num">
                                                                {index + 1}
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
                                                                    <span className="flex flex-wrap items-center gap-2">
                                                                        <StatusBadge
                                                                            icon={
                                                                                Ban
                                                                            }
                                                                        >
                                                                            {
                                                                                c.assignedNo
                                                                            }
                                                                        </StatusBadge>
                                                                        {canAssign ? (
                                                                            <Button
                                                                                type="button"
                                                                                variant="outline"
                                                                                size="sm"
                                                                                disabled={
                                                                                    pending !==
                                                                                    null
                                                                                }
                                                                                aria-busy={
                                                                                    pending ===
                                                                                    key
                                                                                }
                                                                                onClick={() =>
                                                                                    assign(
                                                                                        student.id,
                                                                                        line,
                                                                                    )
                                                                                }
                                                                            >
                                                                                {
                                                                                    c.assignSubject
                                                                                }
                                                                            </Button>
                                                                        ) : null}
                                                                    </span>
                                                                </td>
                                                            )}
                                                        </tr>
                                                    );
                                                })}
                                                {outside.map((row, index) => (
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
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </SheetSection>
                        );
                    })}

                    <div className="sis-admission-sheet__actions">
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
