<?php

return [
    // Each action's fine permission (PermissionCatalog) on top of the module checks; false = the module checks only.
    'fine_permissions' => env('SECURITY_FINE_PERMISSIONS', true),

    'permissions' => [
        'students.view' => 'View student records',
        'students.create' => 'Create student records',
        'students.update' => 'Update student records',
        'students.view_pii' => 'View student PII (national ID)',
        'admission.view' => 'View admission periods and applications',
        'admission.manage' => 'Manage admission periods, applications, documents, and conversion',
        'enrollment.view' => 'View enrollment records',
        'enrollment.create' => 'Create enrollment records',
        'enrollment.update' => 'Update enrollment placement',
        'enrollment.cancel' => 'Cancel enrollment records',
        'grades.view' => 'View student grades',
        'grades.create' => 'Enter student grades',
        'grades.enter.any' => 'Enter grades for any seat of the school (otherwise limited to own teaching assignments)',
        'grades.correct' => 'Correct student grades',
        'grades.void' => 'Void student grades',
        'grades.finalize' => 'Finalize student grades',
        'grades.review.request' => 'Open or withdraw a review (objection) of an official grade',
        'grades.review.decide' => 'Take and decide grade reviews (accept = official correction, reject); never on own request or own entry',
        // EXAMIS 7.3a question bank (DEC-050/058).
        'bank.question.view' => 'View questions of the question bank (answer keys only for authors and approvers)',
        'bank.question.author' => 'Write question drafts and send them for review (own teaching subjects unless also an approver)',
        'bank.question.approve' => 'Approve or reject question versions of any subject (never own versions) and retire questions',
        'exam.view' =>'View exams, sessions, and exam enrollments',
        'exam.create' => 'Create exams',
        'exam.update' => 'Update exams',
        'exam.cancel' => 'Cancel exams',
        'exam.session.create' => 'Create exam sessions',
        'exam.session.update' => 'Update exam sessions (includes CancelExamSession)',
        'exam.session.open' => 'Open exam sessions',
        'exam.session.close' => 'Close exam sessions',
        'exam.enrollment.create' => 'Create exam enrollments',
        'exam.enrollment.update' => 'Update exam enrollments',
        'exam.enrollment.cancel' => 'Cancel exam enrollments',
        'exam.enrollment.present' => 'Mark exam enrollment present',
        'exam.type.manage' => 'Manage the school exam types and their weights',
        'attendance.view' => 'View attendance sessions and records',
        'attendance.session.create' => 'Create attendance sessions',
        'attendance.mark' => 'Mark attendance for open sessions',
        'attendance.correct' => 'Correct attendance with audited reason',
        'attendance.session.close' => 'Close open attendance sessions',
        'attendance.session.cancel' => 'Cancel open or closed attendance sessions',
        'attendance.sheet.submit' => 'Submit attendance sheets of own lessons for administrative review',
        'attendance.sheet.review' => 'Review, approve, return or reject attendance sheets (may act on behalf of teachers)',
        'attendance.excuse.submit' => 'Record absence excuses',
        'attendance.excuse.review' => 'Approve or reject absence excuses',
        'attendance.staff.record' => 'Record and correct teacher work attendance; issue check-in codes',
        'attendance.staff.checkin' => 'Check in / out with the school check-in code',
        'attendance.reports.view' => 'View and export attendance reports, dashboards and analytics',
        'attendance.alerts.manage' => 'Review, acknowledge and resolve attendance alerts',
        'attendance.policy.manage' => 'Manage attendance policies (versioned)',
        'timetable.schedule.create' => 'Create timetable schedules',
        'timetable.view' => 'View timetable schedules',
        'timetable.schedule.update' => 'Update active timetable schedules',
        'timetable.schedule.cancel' => 'Cancel active timetable schedules',
        'timetable.exception.create' => 'Create timetable schedule exceptions',
        'timetable.exception.update' => 'Update timetable schedule exceptions',
        'timetable.constraints.manage' => 'Configure the timetable engine (settings, activities, groups, availability, rules)',
        'timetable.generate' => 'Generate, apply and discard timetable generation runs',
        'timetable.approve' => 'Approve or reject timetable versions (with the workflow role)',
        'timetable.publish' => 'Snapshot, submit, publish, archive and restore timetable versions',
        'results.view' => 'View official results, GPA, ranking, and issued transcript metadata',
        'results.calculate' => 'Calculate operational term/annual/GPA results',
        'results.finalize' => 'Finalize official term/annual/GPA results',
        'results.ranking.build' => 'Build comparative ranking snapshots',
        'results.transcript.issue' => 'Issue transcript metadata (no PDF bytes)',
        'results.rebuild' => 'Rebuild operational or official term/annual/GPA results',
        'results.publish' => 'Publish or withdraw official annual results / year GPA to students (separate from finalize)',
        'portal.results.view' => 'View own or linked-student official results via portal (ownership required)',
        'portal.scopes.manage' => 'Link/unlink/list portal party scopes (student|guardian) for users',
        'teachers.view' => 'View teachers assigned to the current school',
        'teachers.manage' => 'Register and manage teachers for the current school',
        'promotion.view' => 'View promotion rules and decisions for the current school',
        'promotion.manage' => 'Manage promotion rules and record promotion decisions',
        'transfers.view' => 'View transfer requests involving the current school',
        'transfers.manage' => 'Create and decide transfer requests involving the current school',
        'documents.view' => 'View document metadata for the current school',
        'documents.manage' => 'Register document metadata for the current school',
        'finance.view' => 'View finance fee catalog for the current school',
        'finance.manage' => 'Manage finance fee catalog for the current school (no payments in v1)',
        'communication.view' => 'View notification templates for the current school',
        'communication.manage' => 'Manage notification templates for the current school (no send in v1)',
        'workflow.view' => 'View approval flow definitions for the current school',
        'workflow.manage' => 'Manage approval flow definitions and cancel open approval requests',
        'workflow.decide' => 'Decide pending approval requests when assigned the step role',
        'hr.view' => 'View HR job positions and employees for the current school',
        'hr.manage' => 'Manage HR job positions and register employees for the current school (no payroll)',
        'hr.payroll.view' => 'View payroll AuthZ-gated surfaces for the current school (no pay runs until schema ballot)',
        'hr.payroll.manage' => 'Manage payroll AuthZ-gated surfaces for the current school (no pay runs until schema ballot)',
        'idcodes.view' => 'View the identification codes of the current school',
        'idcodes.manage' => 'Issue, revoke and configure identification codes and staff duties for the current school',
        'vocational.manage' => 'Manage vocational specializations, tracks, and subject links',
        'vocational.view' => 'View vocational specializations, tracks, and subject links',
        'curriculum.view' => 'View curriculum subject prerequisites',
        'curriculum.manage' => 'Manage curriculum subject prerequisites (soft deactivate only)',
        'audit.view' => 'View domain audit logs for the current school',
        'audit.manage' => 'Register domain audit log entries for the current school',
        'security.manage_users' => 'Manage users and security settings',
        'leave.view' => 'View the school leave module: dashboard, all staff requests, calendar',
        'leave.request.create' => 'Create, submit and withdraw own leave requests (linked teacher / employee account)',
        'leave.request.manage' => 'Create, edit, submit and withdraw leave requests on behalf of any staff member of the school',
        'leave.request.approve' => 'Approve, reject or return leave requests for more information (never own requests)',
        'leave.request.cancel' => 'Cancel approved leave requests with a reason (restores any deducted balance)',
        'leave.policy.manage' => 'Manage leave types and publish new versions of their policies',
        'leave.balance.view' => 'View leave balances and ledgers of all staff of the school',
        'leave.balance.adjust' => 'Grant annual entitlements and record audited balance adjustments',
        'leave.sensitive.view' => 'See the reason and attachments of sensitive (e.g. medical) leave of other staff',
        'leave.reports.view' => 'View leave reports',
        'organization.schools.manage' => 'Add and edit schools linked to the user (creator is linked to new schools)',
        'organization.directorates.manage' => 'Add and edit directorates (shared reference data for schools)',
    ],

    'roles' => [
        'student_manager' => [
            'students.view',
            'students.create',
            'students.update',
            'students.view_pii',
        ],
        'student_viewer' => [
            'students.view',
        ],
        'enrollment_manager' => [
            'enrollment.view',
            'enrollment.create',
            'enrollment.update',
            'enrollment.cancel',
            'students.view',
            'admission.view',
            'admission.manage',
        ],
        'admission_viewer' => [
            'admission.view',
            'students.view',
        ],
        'admission_manager' => [
            'admission.view',
            'admission.manage',
            'students.view',
            'students.create',
        ],
        'enrollment_viewer' => [
            'enrollment.view',
            'students.view',
        ],
        'grades_manager' => [
            'grades.view',
            'grades.create',
            'grades.enter.any',
            'grades.correct',
            'grades.void',
            'grades.finalize',
            'grades.review.request',
            'grades.review.decide',
            'exam.view',
            'exam.create',
            'exam.update',
            'exam.cancel',
            'exam.session.create',
            'exam.session.update',
            'exam.session.open',
            'exam.session.close',
            'exam.enrollment.create',
            'exam.enrollment.update',
            'exam.enrollment.cancel',
            'exam.enrollment.present',
            'exam.type.manage',
            'bank.question.view',
            'bank.question.author',
            'bank.question.approve',
            'students.view',
            'enrollment.view',
        ],
        'grades_teacher' => [
            'grades.view',
            'grades.create',
            'exam.view',
            'bank.question.view',
            'bank.question.author',
            'students.view',
            'enrollment.view',
        ],
        'grades_viewer' => [
            'grades.view',
            'exam.view',
            'students.view',
            'enrollment.view',
        ],
        'attendance_viewer' => [
            'attendance.view',
            'attendance.reports.view',
        ],
        'attendance_teacher' => [
            'attendance.view',
            'attendance.session.create',
            'attendance.mark',
            'attendance.session.close',
            'attendance.sheet.submit',
            'attendance.staff.checkin',
        ],
        'attendance_manager' => [
            'attendance.view',
            'attendance.session.create',
            'attendance.mark',
            'attendance.correct',
            'attendance.session.close',
            'attendance.session.cancel',
            'attendance.sheet.submit',
            'attendance.sheet.review',
            'attendance.excuse.submit',
            'attendance.excuse.review',
            'attendance.staff.record',
            'attendance.reports.view',
            'attendance.alerts.manage',
            'attendance.policy.manage',
        ],
        'timetable_manager' => [
            'timetable.view',
            'timetable.schedule.create',
            'timetable.schedule.update',
            'timetable.schedule.cancel',
            'timetable.exception.create',
            'timetable.exception.update',
            'timetable.constraints.manage',
            'timetable.generate',
            'timetable.publish',
        ],
        // Approves timetable versions: holds the permission and is the role of the default «timetable_version» workflow step.
        'timetable_approver' => [
            'timetable.view',
            'timetable.approve',
            'workflow.view',
            'workflow.decide',
        ],
        'results_viewer' => [
            'results.view',
        ],
        'results_manager' => [
            'results.view',
            'results.calculate',
            'results.finalize',
            'results.ranking.build',
            'results.transcript.issue',
            'results.rebuild',
        ],
        // Separation of duties: publishing official results is not implied by calculating or finalizing them.
        'results_publisher' => [
            'results.view',
            'results.publish',
        ],
        'portal_results_viewer' => [
            'portal.results.view',
        ],
        'portal_scopes_manager' => [
            'portal.scopes.manage',
        ],
        'teachers_viewer' => [
            'teachers.view',
        ],
        'teachers_manager' => [
            'teachers.view',
            'teachers.manage',
        ],
        'promotion_viewer' => [
            'promotion.view',
        ],
        'promotion_manager' => [
            'promotion.view',
            'promotion.manage',
        ],
        'transfers_viewer' => [
            'transfers.view',
        ],
        'transfers_manager' => [
            'transfers.view',
            'transfers.manage',
            'workflow.decide',
        ],
        'documents_viewer' => [
            'documents.view',
        ],
        'documents_manager' => [
            'documents.view',
            'documents.manage',
        ],
        'finance_viewer' => [
            'finance.view',
        ],
        'finance_manager' => [
            'finance.view',
            'finance.manage',
        ],
        'communication_viewer' => [
            'communication.view',
        ],
        'communication_manager' => [
            'communication.view',
            'communication.manage',
        ],
        'audit_viewer' => [
            'audit.view',
        ],
        'audit_manager' => [
            'audit.view',
            'audit.manage',
        ],
        'workflow_viewer' => [
            'workflow.view',
        ],
        'workflow_manager' => [
            'workflow.view',
            'workflow.manage',
            'workflow.decide',
        ],
        'hr_viewer' => [
            'hr.view',
        ],
        'hr_manager' => [
            'hr.view',
            'hr.manage',
        ],
        'idcodes_viewer' => [
            'idcodes.view',
        ],
        'idcodes_manager' => [
            'idcodes.view',
            'idcodes.manage',
        ],
        'hr_payroll_viewer' => [
            'hr.payroll.view',
        ],
        'hr_payroll_manager' => [
            'hr.payroll.view',
            'hr.payroll.manage',
        ],
        'vocational_manager' => [
            'vocational.view',
            'vocational.manage',
        ],
        'curriculum_viewer' => [
            'curriculum.view',
        ],
        'curriculum_manager' => [
            'curriculum.view',
            'curriculum.manage',
        ],
        'leave_requester' => [
            'leave.request.create',
        ],
        'leave_viewer' => [
            'leave.view',
            'leave.balance.view',
            'leave.reports.view',
        ],
        'leave_approver' => [
            'leave.view',
            'leave.request.approve',
            'leave.balance.view',
            'leave.sensitive.view',
            'leave.reports.view',
        ],
        'leave_manager' => [
            'leave.view',
            'leave.request.create',
            'leave.request.manage',
            'leave.request.cancel',
            'leave.policy.manage',
            'leave.balance.view',
            'leave.balance.adjust',
            'leave.sensitive.view',
            'leave.reports.view',
        ],
        'school_manager' => [
            'organization.schools.manage',
            'organization.directorates.manage',
        ],
    ],

    'rate_limits' => [
        'api' => ['max_attempts' => 120, 'decay_minutes' => 1],
        'api_students' => ['max_attempts' => 60, 'decay_minutes' => 1],
        'api_search' => ['max_attempts' => 30, 'decay_minutes' => 1],
    ],

    'headers' => [
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'SAMEORIGIN',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
    ],

    /*
     * Content-Security-Policy (review 2026-12-11). `{nonce}` is replaced per request (Vite tags and the inline theme
     * script carry it). ionicons is loaded from cdn.jsdelivr.net (script + its SVG fetches). Not sent while the Vite
     * dev server runs (its own origin and HMR socket). Inline style stays allowed: React style attributes, print sheets.
     */
    'csp' => [
        'enabled' => (bool) env('SECURITY_CSP_ENABLED', true),
        'policy' => implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-{nonce}' https://cdn.jsdelivr.net",
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data: blob:",
            "font-src 'self' data:",
            "connect-src 'self' https://cdn.jsdelivr.net",
            "worker-src 'self'",
            "frame-src 'self'",
            "frame-ancestors 'self'",
            "manifest-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
        ]),
    ],

    'public_api_routes' => [
        'api.health',
    ],

    'dependency_audit_enabled' => env('SECURITY_DEPENDENCY_AUDIT_ENABLED', true),

    /*
    | When the user has exactly one allowed school, resolve it without X-School-Id.
    | Safe for single-tenant operators; multi-school still requires session/header.
    */
    'allow_implicit_single_school' => env('SECURITY_ALLOW_IMPLICIT_SINGLE_SCHOOL', true),

    /*
    | Web Inertia: if authenticated and session has no school, bind the first allowed
    | school into session so Window Manager iframes and ops pages are not blank 403s.
    | Switching schools remains explicit via POST /context/school.
    */
    'bootstrap_web_school_session' => env('SECURITY_BOOTSTRAP_WEB_SCHOOL_SESSION', true),

    /*
    | Local/ops only: allow seeding demo school + year and binding the signed-in user
    | via POST /context/ops-bootstrap and `php artisan sis:ops-bootstrap`.
    | Defaults on in local; must be explicitly enabled elsewhere.
    */
    'ops_bootstrap_enabled' => env(
        'SECURITY_OPS_BOOTSTRAP_ENABLED',
        env('APP_ENV', 'production') === 'local',
    ),
];
