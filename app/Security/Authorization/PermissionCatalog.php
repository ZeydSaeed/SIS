<?php

namespace App\Security\Authorization;

/**
 * «المستخدمون والصلاحيات» (owner's request, 2026-12-09): the one catalog of every permission in the system — the
 * 103 module permissions that the policies already check (Permission::all()) plus a fine permission for each action of
 * each page, found by reading every route. Each permission has its Arabic name, its module and its group (the order
 * the users page shows them in).
 *
 * How the fine permissions work (no existing check is weakened):
 *  - A route named in ROUTES needs its fine permission (EnforceRoutePermission) on top of the checks it already makes.
 *  - A role that holds any of a module's `parents` (module permissions) receives that module's fine permissions when
 *    the catalog is seeded, so every user keeps exactly what they could do before.
 *  - Granting a fine permission in the role editor also grants its module's base permission (`base`), so the
 *    existing policy checks let the action through; removing a fine permission takes that one action away.
 */
final class PermissionCatalog
{
    /** «ترويسة الصفحات» (owner's request, 2026-12-18): edit the school's one heading that every page shows. */
    public const PAGE_HEADING_MANAGE = 'organization.heading.manage';

    /** «البوابات الأكاديمية» (PD-038, 2026-12-18): who may open the portals by code and how long a device is remembered. */
    public const PORTALS_MANAGE = 'idcodes.portals';

    /**
     * module => [Arabic name, English name, icon key, parents (a code, or a prefix ending in "."), base permission].
     *
     * @var array<string, array{0: string, 1: string, 2: string, 3: list<string>, 4: string|null}>
     */
    public const MODULES = [
        'security' => ['المستخدمون والصلاحيات', 'Users & permissions', 'shield', ['security.'], null],
        'organization' => ['الهيكل التنظيمي', 'Organization', 'network', ['organization.', 'admission.', 'enrollment.', 'timetable.'], null],
        'academic' => ['السنوات والفصول الدراسية', 'Academic calendar', 'calendar', ['students.', 'enrollment.', 'grades.', 'results.', 'attendance.', 'organization.'], null],
        'admission' => ['القبول', 'Admission', 'user-plus', ['admission.'], 'admission.manage'],
        'students' => ['الطلاب', 'Students', 'graduation-cap', ['students.'], 'students.view'],
        'enrollment' => ['التسجيل والشعب', 'Enrollment', 'clipboard-list', ['enrollment.'], 'enrollment.view'],
        'curriculum' => ['المواد والمناهج', 'Subjects & curricula', 'book-open', ['curriculum.'], 'curriculum.manage'],
        'teachers' => ['المعلمون', 'Teachers', 'users', ['teachers.'], 'teachers.manage'],
        'timetable' => ['الجدول الدراسي', 'Timetable', 'calendar-range', ['timetable.'], 'timetable.view'],
        'attendance' => ['الحضور والغياب', 'Attendance', 'calendar-check', ['attendance.'], 'attendance.view'],
        'leave' => ['الإجازات', 'Leave', 'plane', ['leave.'], 'leave.view'],
        'grading' => ['نظام الدرجات', 'Grading', 'notebook-pen', ['grades.', 'exam.', 'results.'], 'grades.view'],
        'committee' => ['اللجنة الامتحانية', 'Exam committee', 'gavel', ['grades.finalize', 'grades.review.decide'], 'grades.view'],
        'bank' => ['بنك الأسئلة', 'Question bank', 'library', ['bank.'], 'bank.question.view'],
        'results' => ['النتائج', 'Results', 'scroll-text', ['results.', 'grades.'], 'results.view'],
        'portal' => ['بوابة الطلبة وأولياء الأمور', 'Portal', 'door-open', ['portal.'], null],
        'promotion' => ['الترحيل', 'Promotion', 'award', ['promotion.'], 'promotion.view'],
        'transfers' => ['النقل', 'Transfers', 'arrow-left-right', ['transfers.'], 'transfers.view'],
        'documents' => ['الوثائق', 'Documents', 'folder-open', ['documents.'], 'documents.view'],
        'finance' => ['المالية', 'Finance', 'banknote', ['finance.'], 'finance.view'],
        'communication' => ['التواصل والتبليغات', 'Communication', 'messages-square', ['communication.'], 'communication.view'],
        'workflow' => ['سير العمل والموافقات', 'Workflow', 'workflow', ['workflow.'], 'workflow.view'],
        'hr' => ['الموارد البشرية', 'HR', 'briefcase', ['hr.'], 'hr.view'],
        'idcodes' => ['الأرقام التعريفية', 'Identification codes', 'id-card', ['idcodes.'], 'idcodes.manage'],
        'vocational' => ['التعليم المهني', 'Vocational', 'wrench', ['vocational.'], 'vocational.view'],
        'imports' => ['الاستيراد', 'Imports', 'file-up', ['students.', 'enrollment.', 'admission.'], null],
        'reports' => ['التقارير', 'Reports', 'file-bar-chart', ['students.', 'enrollment.', 'attendance.'], null],
        'audit' => ['سجل التدقيق', 'Audit', 'history', ['audit.'], 'audit.view'],
    ];

    /**
     * module => group => code => Arabic name. Codes in Permission::all() are the module permissions; the rest are the
     * fine permissions.
     *
     * @var array<string, array<string, array<string, string>>>
     */
    private const TREE = [
        'security' => [
            'المستخدمون' => [
                'security.users.view' => 'عرض المستخدمين وبياناتهم',
                'security.users.create' => 'إضافة مستخدم جديد',
                'security.users.update' => 'تعديل بيانات المستخدم',
                'security.users.status' => 'إيقاف حساب أو تفعيله',
                'security.users.password' => 'إعادة تعيين كلمة المرور',
                'security.users.roles' => 'إسناد الأدوار للمستخدمين وإنهاؤها',
                'security.users.link_teacher' => 'ربط المستخدم بسجل معلم',
                'security.users.sessions' => 'إنهاء جلسات دخول المستخدم',
                'security.users.export' => 'تصدير قائمة المستخدمين وطباعتها',
                'security.manage_users' => 'إدارة المستخدمين (صلاحية الوحدة)',
            ],
            'الأدوار والصلاحيات' => [
                'security.roles.view' => 'عرض الأدوار وصلاحياتها',
                'security.roles.manage' => 'إنشاء دور وتعديله وإيقافه',
                'security.roles.permissions' => 'تعديل صلاحيات الدور',
            ],
            'المراقبة' => [
                'security.audit.view' => 'سجل نشاط المستخدمين والصلاحيات',
            ],
        ],
        'organization' => [
            'المديريات والمدارس' => [
                'organization.directorates.view' => 'عرض المديريات والمدارس',
                'organization.directorates.manage' => 'إدارة المديريات',
                'organization.directorates.archive' => 'أرشفة مديرية أو حذفها',
                'organization.schools.manage' => 'إدارة المدارس',
                'organization.schools.archive' => 'أرشفة مدرسة أو حذفها',
            ],
            'الفروع والاختصاصات' => [
                'organization.branches.view' => 'عرض الفروع والاختصاصات',
                'organization.branches.manage' => 'إضافة الفروع والاختصاصات وتعديلها',
                'organization.branches.delete' => 'حذف فرع أو اختصاص',
            ],
            'الصفوف والشعب' => [
                'organization.classes.view' => 'عرض الصفوف والشعب',
                'organization.classes.manage' => 'إضافة الصفوف والشعب وتعديلها',
                'organization.classes.status' => 'إيقاف صف أو شعبة وإعادتها',
                'organization.classes.delete' => 'حذف صف أو شعبة',
            ],
            'القاعات والورش' => [
                'organization.rooms.view' => 'عرض القاعات والورش',
                'organization.rooms.manage' => 'إدارة القاعات وأنواعها',
                'organization.rooms.delete' => 'حذف قاعة أو نوع قاعة',
            ],
            'المظهر' => [
                'organization.appearance.manage' => 'ألوان الهيكل ومظهره',
                self::PAGE_HEADING_MANAGE => 'تحرير ترويسة الصفحات (لكل صفحات المدرسة)',
            ],
        ],
        'academic' => [
            'التقويم الأكاديمي' => [
                'academic.years.view' => 'عرض السنوات والفصول والعطل',
                'academic.years.manage' => 'إنشاء سنة دراسية',
            ],
        ],
        'admission' => [
            'فترات القبول' => [
                'admission.view' => 'عرض القبول والطلبات',
                'admission.periods.manage' => 'إنشاء فترات القبول وتعديلها وفتحها',
                'admission.periods.archive' => 'أرشفة فترة قبول أو حذفها',
            ],
            'طلبات القبول' => [
                'admission.applications.create' => 'إضافة طلب قبول',
                'admission.applications.update' => 'تعديل الطلب ووثائقه والمتابعة',
                'admission.applications.transition' => 'قرار القبول والرفض والانتظار',
                'admission.applications.convert' => 'تحويل المقبول إلى طالب مسجل',
                'admission.manage' => 'إدارة القبول (صلاحية الوحدة)',
            ],
        ],
        'students' => [
            'سجلات الطلاب' => [
                'students.view' => 'عرض سجلات الطلاب',
                'students.create' => 'إضافة طالب',
                'students.update' => 'تعديل بيانات الطالب',
                'students.view_pii' => 'عرض البيانات الحساسة (الرقم الوطني)',
                'students.status' => 'تغيير حالة الطلاب',
                'students.delete' => 'حذف سجل طالب',
            ],
            'الوثائق وأولياء الأمور' => [
                'students.documents.manage' => 'رفع وثائق الطالب وإبطالها',
                'students.guardians.view' => 'عرض أولياء أمور الطالب',
            ],
        ],
        'enrollment' => [
            'التسجيل' => [
                'enrollment.view' => 'عرض التسجيلات',
                'enrollment.create' => 'تسجيل طالب في شعبة',
                'enrollment.update' => 'تعديل التسجيل',
                'enrollment.cancel' => 'إلغاء التسجيل',
                'enrollment.reopen' => 'إعادة فتح تسجيل ملغى',
                'enrollment.bulk' => 'التسجيل والتوزيع الجماعي',
                'enrollment.subjects.manage' => 'مواد الطالب المسجلة',
            ],
        ],
        'curriculum' => [
            'المواد' => [
                'curriculum.view' => 'عرض المواد والمناهج',
                'curriculum.subjects.manage' => 'إضافة المواد وتعديلها',
                'curriculum.subjects.status' => 'إيقاف مادة وإعادتها',
                'curriculum.subjects.delete' => 'حذف مادة',
            ],
            'المناهج' => [
                'curriculum.plans.manage' => 'إنشاء المناهج وموادها وساعاتها',
                'curriculum.plans.status' => 'إيقاف منهج أو مادة منهج وإعادتها',
                'curriculum.plans.delete' => 'حذف منهج أو مادة منهج',
                'curriculum.plans.apply' => 'تطبيق المنهج على التسجيلات',
                'curriculum.prerequisites.manage' => 'المتطلبات السابقة',
                'curriculum.teachers.assign' => 'إسناد مدرسي مواد المنهج',
                'curriculum.manage' => 'إدارة المناهج (صلاحية الوحدة)',
            ],
        ],
        'teachers' => [
            'سجلات المعلمين' => [
                'teachers.view' => 'عرض المعلمين',
                'teachers.create' => 'إضافة معلم',
                'teachers.update' => 'تعديل بيانات المعلم',
                'teachers.status' => 'إيقاف المعلم وإعادته ونوع التعيين',
                'teachers.delete' => 'حذف سجل معلم',
                'teachers.code' => 'إصدار رقم تعريفي جديد',
                'teachers.lock' => 'قفل دخول المعلم',
            ],
            'الإسناد والمؤهلات' => [
                'teachers.assignments' => 'إسناد المواد والشعب للمعلم',
                'teachers.qualifications' => 'مؤهلات المعلم وشهاداته',
                'teachers.schools' => 'نقل المعلم بين المدارس',
                'teachers.manage' => 'إدارة المعلمين (صلاحية الوحدة)',
            ],
        ],
        'timetable' => [
            'العرض' => [
                'timetable.view' => 'عرض الجدول الدراسي',
                'timetable.export' => 'تصدير الجدول وطباعته',
            ],
            'الإعداد' => [
                'timetable.periods.manage' => 'الحصص وأوقاتها',
                'timetable.places.manage' => 'القاعات والورش في الجدول',
                'timetable.activities.manage' => 'الأنشطة والتقسيمات',
                'timetable.availability.manage' => 'أوقات توفر المدرسين والقواعد',
                'timetable.constraints.manage' => 'قيود الجدول',
                'timetable.settings.manage' => 'إعدادات الجدول وعرضه',
            ],
            'الحصص' => [
                'timetable.schedule.create' => 'إضافة حصة',
                'timetable.schedule.update' => 'تعديل حصة',
                'timetable.schedule.cancel' => 'إلغاء حصة',
                'timetable.schedules.lock' => 'تثبيت الحصص',
                'timetable.substitutions' => 'الاستبدال والتبديل والإزاحة',
                'timetable.exception.create' => 'إضافة استثناء',
                'timetable.exception.update' => 'تعديل استثناء',
            ],
            'التوليد والاعتماد' => [
                'timetable.generate' => 'توليد الجدول آليًا',
                'timetable.versions.manage' => 'نسخ الجدول وإرسالها للاعتماد',
                'timetable.approve' => 'اعتماد نسخة الجدول',
                'timetable.publish' => 'نشر الجدول',
            ],
        ],
        'attendance' => [
            'التسجيل اليومي' => [
                'attendance.view' => 'عرض الحضور',
                'attendance.dashboard' => 'لوحة الحضور',
                'attendance.session.create' => 'فتح جلسة حضور',
                'attendance.lessons.open' => 'فتح حصة (عادية أو استثنائية)',
                'attendance.mark' => 'تسجيل الحضور والغياب',
                'attendance.correct' => 'تصحيح الحضور',
                'attendance.session.close' => 'إغلاق الجلسة',
                'attendance.session.cancel' => 'إلغاء الجلسة',
            ],
            'الكشوف والأعذار' => [
                'attendance.sheet.submit' => 'إرسال كشف الحضور',
                'attendance.sheet.review' => 'مراجعة كشوف الحضور',
                'attendance.review.bulk' => 'الاعتماد الجماعي للكشوف',
                'attendance.excuse.submit' => 'تقديم عذر غياب',
                'attendance.excuse.review' => 'البت في الأعذار',
            ],
            'الموظفون' => [
                'attendance.staff.record' => 'تسجيل حضور الموظفين',
                'attendance.staff.checkin' => 'تسجيل الدخول الذاتي',
                'attendance.staff.codes' => 'رموز الدخول وبطاقات NFC',
            ],
            'التقارير والسياسة' => [
                'attendance.reports.view' => 'تقارير الحضور',
                'attendance.reports.export' => 'تصدير تقارير الحضور',
                'attendance.alerts.manage' => 'تنبيهات الغياب',
                'attendance.policy.manage' => 'سياسة الحضور وإعداداته',
            ],
        ],
        'leave' => [
            'الطلبات' => [
                'leave.view' => 'عرض الإجازات',
                'leave.request.create' => 'تقديم طلب إجازة',
                'leave.request.manage' => 'إدارة طلبات الآخرين',
                'leave.request.approve' => 'البت في طلبات الإجازة',
                'leave.request.cancel' => 'إلغاء طلب إجازة',
                'leave.sensitive.view' => 'عرض التفاصيل الحساسة (المرضية)',
                'leave.delegations' => 'تفويض الصلاحيات أثناء الإجازة',
            ],
            'الأرصدة والأنواع' => [
                'leave.balance.view' => 'عرض الأرصدة',
                'leave.balance.adjust' => 'تعديل الأرصدة',
                'leave.balance.grant' => 'منح الأرصدة وترحيلها',
                'leave.policy.manage' => 'أنواع الإجازات وسياستها',
                'leave.holidays.manage' => 'العطل الرسمية',
            ],
            'التقارير' => [
                'leave.calendar' => 'تقويم الإجازات',
                'leave.reports.view' => 'تقارير الإجازات',
                'leave.reports.export' => 'تصدير تقارير الإجازات',
            ],
        ],
        'grading' => [
            'اللوحة والمخططات' => [
                'grading.dashboard' => 'لوحة الدرجات',
                'grading.schemes.view' => 'عرض مخططات التقييم',
                'grading.schemes.manage' => 'إعداد المخططات وبنودها وفتراتها',
                'grading.schemes.activate' => 'تفعيل المخطط وإيقافه ونسخه',
                'grading.schemes.delete' => 'حذف مخطط',
                'grading.templates.manage' => 'قوالب المخططات',
                'exam.type.manage' => 'أنواع الامتحانات وأوزانها',
            ],
            'سجل الدرجات' => [
                'grades.view' => 'عرض الدرجات',
                'grading.gradebook.view' => 'فتح سجل الدرجات',
                'grades.create' => 'إدخال درجات مواد المدرس نفسه',
                'grades.enter.any' => 'إدخال الدرجات لأي شعبة',
                'grading.gradebook.format' => 'تنسيق السجل وترويسته',
                'grading.gradebook.export' => 'تصدير السجلات والنتائج',
                'grading.sheets.transition' => 'إرسال السجل وتغيير حالته',
            ],
            'المراجعة والتصحيح' => [
                'grading.review.view' => 'صفحة المراجعة والاعتماد',
                'grading.review.apply' => 'تطبيق الاعتماد على عدة سجلات',
                'grades.finalize' => 'اعتماد السجلات وقفلها',
                'grades.correct' => 'تصحيح درجة بعد الاعتماد',
                'grades.void' => 'إبطال درجة',
            ],
            'النتائج والقرارات' => [
                'grading.results.view' => 'النتائج النهائية',
                'grading.results.calculate' => 'احتساب النتائج وحفظها',
                'grading.decisions.view' => 'عرض القرارات والإعفاءات',
                'grades.review.request' => 'اقتراح قرار أو إعفاء',
                'grades.review.decide' => 'البت في القرارات والإعفاءات',
                'grading.transcript.view' => 'نتيجة الطالب وكشفه',
                'grading.reports.view' => 'تقارير الدرجات',
                'grading.assignments.view' => 'إسنادات المدرسين',
            ],
            'الامتحانات' => [
                'exam.view' => 'عرض الامتحانات',
                'exam.create' => 'إنشاء امتحان',
                'exam.update' => 'تعديل امتحان',
                'exam.cancel' => 'إلغاء امتحان',
                'exam.session.create' => 'إنشاء جلسة امتحان',
                'exam.session.update' => 'تعديل جلسة امتحان',
                'exam.session.open' => 'فتح جلسة امتحان',
                'exam.session.close' => 'إغلاق جلسة امتحان',
                'exam.enrollment.create' => 'إدراج طالب في امتحان',
                'exam.enrollment.update' => 'تعديل إدراج طالب',
                'exam.enrollment.cancel' => 'إلغاء إدراج طالب',
                'exam.enrollment.present' => 'تسجيل حضور الامتحان',
            ],
        ],
        'committee' => [
            'التشكيل' => [
                'committee.view' => 'عرض اللجنة الامتحانية',
                'committee.manage' => 'تشكيل اللجان وتعيين الأعضاء',
            ],
            'المتابعة والتدقيق' => [
                'committee.monitor' => 'متابعة نسب إدخال الدرجات',
                'committee.audit' => 'تدقيق سجلات الدرجات',
                'committee.approve' => 'اعتماد السجلات المدققة',
                'committee.return' => 'إعادة السجل للمدرس للتعديل',
            ],
            'المواعيد والتبليغات' => [
                'committee.deadlines' => 'تحديد مواعيد الإدخال والتسليم',
                'committee.extensions' => 'منح تمديد لمدرس',
                'committee.notify' => 'تبليغ المدرسين',
                'committee.reports' => 'تقارير اللجنة ومحاضرها',
            ],
        ],
        'bank' => [
            'الأسئلة' => [
                'bank.question.view' => 'عرض بنك الأسئلة',
                'bank.question.author' => 'كتابة الأسئلة ومراجعتها',
                'bank.question.approve' => 'اعتماد الأسئلة وسحبها',
            ],
        ],
        'results' => [
            'العرض' => [
                'results.view' => 'عرض النتائج',
                'results.progress' => 'نسب إنجاز إدخال الدرجات',
                'results.access.view' => 'دخول الطلاب والمدرسين للنتائج',
                'results.reports' => 'تقارير النتائج',
            ],
            'الإدخال والاحتساب' => [
                'results.sheet.enter' => 'إدخال ورقة النتائج وإرسالها',
                'results.calculate' => 'احتساب النتائج',
                'results.finalize' => 'اعتماد النتائج',
                'results.rebuild' => 'إعادة بناء النتائج',
                'results.ranking.build' => 'بناء الترتيب',
            ],
            'النشر والإعدادات' => [
                'results.publish' => 'نشر النتائج وسحبها',
                'results.settings' => 'إعدادات صفحات النتائج ونافذة الإدخال',
                'results.transcript.issue' => 'إصدار كشف الدرجات',
            ],
        ],
        'portal' => [
            'البوابة' => [
                'portal.results.view' => 'عرض النتائج في البوابة',
                'portal.scopes.manage' => 'صلاحيات دخول البوابة',
            ],
        ],
        'promotion' => [
            'الترحيل' => [
                'promotion.view' => 'عرض الترحيل',
                'promotion.manage' => 'قواعد الترحيل وتنفيذه',
            ],
        ],
        'transfers' => [
            'النقل' => [
                'transfers.view' => 'عرض طلبات النقل',
                'transfers.manage' => 'تقديم طلبات النقل وإدارتها',
                'transfers.decide' => 'قبول النقل ورفضه وإكماله',
            ],
        ],
        'documents' => [
            'الوثائق' => [
                'documents.view' => 'عرض الوثائق',
                'documents.manage' => 'رفع الوثائق وإصدارها',
            ],
        ],
        'finance' => [
            'المالية' => [
                'finance.view' => 'عرض المالية',
                'finance.manage' => 'إدارة المالية (صلاحية الوحدة)',
                'finance.fees' => 'أنواع الرسوم ورسوم الطلاب',
                'finance.payments' => 'تسجيل الدفعات',
                'finance.payments.void' => 'إبطال دفعة واسترجاعها',
            ],
        ],
        'communication' => [
            'التبليغات' => [
                'communication.view' => 'عرض الرسائل والتبليغات',
                'communication.manage' => 'إدارة التواصل (صلاحية الوحدة)',
                'communication.send' => 'إرسال الرسائل والتبليغات',
                'communication.templates' => 'قوالب الرسائل',
            ],
        ],
        'workflow' => [
            'الموافقات' => [
                'workflow.view' => 'عرض سير العمل',
                'workflow.manage' => 'مسارات الموافقة',
                'workflow.decide' => 'البت في طلبات الموافقة',
            ],
        ],
        'hr' => [
            'الموظفون' => [
                'hr.view' => 'عرض الموارد البشرية',
                'hr.manage' => 'الموظفون والوظائف',
                'hr.payroll.view' => 'عرض الرواتب',
                'hr.payroll.manage' => 'إدارة الرواتب',
            ],
        ],
        'idcodes' => [
            'الأرقام التعريفية' => [
                'idcodes.view' => 'عرض الأرقام التعريفية',
                'idcodes.issue' => 'توليد الأرقام التعريفية وإعادة تعيينها وإلغاؤها',
                'idcodes.duties' => 'المناصب والواجبات وأرقامها',
                'idcodes.settings' => 'إعدادات الأرقام التعريفية (الحرف ومدة الصلاحية)',
                'idcodes.portals' => 'البوابات الأكاديمية: فتح البوابات بالرقم وحفظ الجهاز وحدود المحاولات',
                'idcodes.manage' => 'إدارة الأرقام التعريفية (صلاحية الوحدة)',
            ],
        ],
        'vocational' => [
            'التعليم المهني' => [
                'vocational.view' => 'عرض الاختصاصات والورش',
                'vocational.manage' => 'إدارة الاختصاصات والمسارات والورش',
            ],
        ],
        'imports' => [
            'الاستيراد' => [
                'imports.view' => 'عرض عمليات الاستيراد',
                'imports.run' => 'رفع ملف استيراد وتنفيذه',
            ],
        ],
        'reports' => [
            'التقارير' => [
                'reports.view' => 'التقارير العامة',
            ],
        ],
        'audit' => [
            'التدقيق' => [
                'audit.view' => 'عرض سجل التدقيق',
                'audit.manage' => 'إدارة سجل التدقيق',
            ],
        ],
    ];

    /**
     * The module permissions the policies check: Permission::all() and the four that config/security.php declares
     * without a place in that list.
     *
     * @return list<string>
     */
    public static function modulePermissions(): array
    {
        return [...Permission::all(), Permission::ADMISSION_VIEW, Permission::ADMISSION_MANAGE,
            Permission::ORGANIZATION_SCHOOLS_MANAGE, Permission::ORGANIZATION_DIRECTORATES_MANAGE];
    }

    /**
     * Fine permissions whose action is checked today by another module's permission (found by the test suite): the
     * roles holding these parents receive them too, so no one loses the action.
     *
     * @var array<string, list<string>>
     */
    private const EXTRA_PARENTS = [
        // «العطل» is managed by the school's managers (organization / enrollment), not only by leave staff.
        'leave.holidays.manage' => ['organization.', 'enrollment.'],
        // Applying a curriculum to the enrollments is an enrollment manager's action.
        'curriculum.plans.apply' => ['enrollment.'],
    ];

    /**
     * Fine permissions given ONLY to the roles holding one of these (instead of every holder of the module's parents):
     * the page heading changes every page of the school, so it goes to whoever configured the gradebook's heading
     * before (`exam.type.manage`) and to the school managers — not to every enrollment or timetable role.
     *
     * @var array<string, list<string>>
     */
    private const ONLY_PARENTS = [
        self::PAGE_HEADING_MANAGE => [Permission::EXAM_TYPE_MANAGE, Permission::ORGANIZATION_SCHOOLS_MANAGE],
        // «البوابات الأكاديمية» (PD-038): who opens the portals by code — the ID codes' managers, not their viewers.
        self::PORTALS_MANAGE => ['idcodes.manage', Permission::ORGANIZATION_SCHOOLS_MANAGE],
    ];

    /** Permissions that change official records or access — the users page marks them. */
    public const SENSITIVE = [
        'security.users.password', 'security.users.roles', 'security.users.status', 'security.roles.permissions', 'security.manage_users',
        'organization.directorates.archive', 'organization.schools.archive', 'organization.branches.delete', 'organization.classes.delete',
        'admission.periods.archive', 'admission.applications.convert', 'students.view_pii', 'students.delete', 'enrollment.cancel',
        'curriculum.subjects.delete', 'curriculum.plans.delete', 'teachers.delete', 'teachers.code', 'teachers.lock',
        'timetable.publish', 'attendance.correct', 'attendance.staff.codes', 'leave.sensitive.view', 'leave.balance.adjust',
        'grading.schemes.delete', 'grades.enter.any', 'grades.finalize', 'grades.correct', 'grades.void', 'grades.review.decide',
        'committee.manage', 'committee.approve', 'committee.extensions', 'results.finalize', 'results.rebuild', 'results.publish',
        'transfers.decide', 'finance.payments.void', 'hr.payroll.manage', 'audit.manage', 'idcodes.issue', 'idcodes.settings',
        'idcodes.portals',
    ];

    /**
     * Route name (fnmatch pattern) => the fine permission it needs on top of its own checks; the first match wins.
     * Routes left out keep exactly their present checks (home, settings, context switching, portal, ops pages).
     *
     * @var array<string, string>
     */
    public const ROUTES = [
        // المستخدمون والصلاحيات
        'users.index' => 'security.users.view',
        'users.list' => 'security.users.view',
        'users.teachers' => 'security.users.view',
        'users.roles' => 'security.roles.view',
        'users.permissions' => 'security.roles.view',
        'users.activity' => 'security.audit.view',
        'users.accounts.store' => 'security.users.create',
        'users.accounts.update' => 'security.users.update',
        'users.accounts.status' => 'security.users.status',
        'users.accounts.password' => 'security.users.password',
        'users.accounts.roles' => 'security.users.roles',
        'users.accounts.departments' => 'security.users.roles',
        'users.accounts.sessions' => 'security.users.sessions',
        'users.teachers.accounts' => 'security.users.create',
        'users.roles.permissions' => 'security.roles.permissions',
        'users.roles.*' => 'security.roles.manage',
        // الهيكل التنظيمي
        'organization.directorates-schools.index' => 'organization.directorates.view',
        'organization.directorates.archive' => 'organization.directorates.archive',
        'organization.directorates.delete' => 'organization.directorates.archive',
        'organization.directorates.*' => 'organization.directorates.manage',
        // «السنوات الدراسية»: shared by every school — seen with the directorates, changed with their permission.
        'organization.academic-years.index' => 'organization.directorates.view',
        'organization.academic-years.show' => 'organization.directorates.view',
        'organization.academic-years.*' => 'organization.directorates.manage',
        'organization.schools.archive' => 'organization.schools.archive',
        'organization.schools.delete' => 'organization.schools.archive',
        'organization.schools.*' => 'organization.schools.manage',
        'organization.branches.index' => 'organization.branches.view',
        'organization.branches.delete' => 'organization.branches.delete',
        'organization.departments.delete' => 'organization.branches.delete',
        'organization.branches.*' => 'organization.branches.manage',
        'organization.departments.*' => 'organization.branches.manage',
        'organization.classes-sections.index' => 'organization.classes.view',
        'organization.classes-sections.appearance' => 'organization.appearance.manage',
        'organization.appearance.update' => 'organization.appearance.manage',
        'organization.page-heading.*' => self::PAGE_HEADING_MANAGE,
        'organization.classes.delete' => 'organization.classes.delete',
        'organization.sections.delete' => 'organization.classes.delete',
        'organization.classes.deactivate' => 'organization.classes.status',
        'organization.classes.reactivate' => 'organization.classes.status',
        'organization.sections.deactivate' => 'organization.classes.status',
        'organization.sections.reactivate' => 'organization.classes.status',
        'organization.classes.*' => 'organization.classes.manage',
        'organization.sections.*' => 'organization.classes.manage',
        'organization.rooms.index' => 'organization.rooms.view',
        'organization.rooms.overview' => 'organization.rooms.view',
        'organization.rooms.delete' => 'organization.rooms.delete',
        'organization.room-types.delete' => 'organization.rooms.delete',
        'organization.rooms.*' => 'organization.rooms.manage',
        'organization.room-types.*' => 'organization.rooms.manage',
        'api.academic.years.store' => 'academic.years.manage',
        'api.academic.*' => 'academic.years.view',
        // القبول
        'admission.periods.archive' => 'admission.periods.archive',
        'admission.periods.delete' => 'admission.periods.archive',
        'admission.periods.*' => 'admission.periods.manage',
        'admission.applications.store' => 'admission.applications.create',
        'admission.applications.transition' => 'admission.applications.transition',
        'admission.applications.bulk-transition' => 'admission.applications.transition',
        'admission.applications.convert' => 'admission.applications.convert',
        'admission.applications.register-student' => 'admission.applications.convert',
        'admission.applications.*' => 'admission.applications.update',
        'admission.*' => 'admission.view',
        // الطلاب
        'students.bulk-status' => 'students.status',
        'students.delete' => 'students.delete',
        'students.documents.upload' => 'students.documents.manage',
        'api.students.documents.store' => 'students.documents.manage',
        'api.students.documents.upload' => 'students.documents.manage',
        'api.student_documents.void' => 'students.documents.manage',
        'api.student_documents.restore' => 'students.documents.manage',
        'api.students.guardians.index' => 'students.guardians.view',
        // التسجيل
        'enrollments.bulk-*' => 'enrollment.bulk',
        'api.enrollments.reopen' => 'enrollment.reopen',
        'api.enrollments.subjects.store' => 'enrollment.subjects.manage',
        'api.enrollment_subjects.deactivate' => 'enrollment.subjects.manage',
        'api.enrollment_subjects.reactivate' => 'enrollment.subjects.manage',
        'curriculum.enrollment_subjects.store' => 'enrollment.subjects.manage',
        // المواد والمناهج
        'curriculum.subjects.delete' => 'curriculum.subjects.delete',
        'curriculum.subjects.deactivate' => 'curriculum.subjects.status',
        'curriculum.subjects.reactivate' => 'curriculum.subjects.status',
        'curriculum.subjects.*' => 'curriculum.subjects.manage',
        'curriculum.curricula.delete' => 'curriculum.plans.delete',
        'curriculum.curriculum_subjects.delete' => 'curriculum.plans.delete',
        'curriculum.curriculum_subjects.delete-pair' => 'curriculum.plans.delete',
        'curriculum.prerequisites.delete' => 'curriculum.plans.delete',
        'curriculum.curricula.deactivate' => 'curriculum.plans.status',
        'curriculum.curricula.reactivate' => 'curriculum.plans.status',
        'curriculum.curriculum_subjects.deactivate' => 'curriculum.plans.status',
        'curriculum.curriculum_subjects.reactivate' => 'curriculum.plans.status',
        'curriculum.prerequisites.deactivate' => 'curriculum.plans.status',
        'curriculum.prerequisites.reactivate' => 'curriculum.plans.status',
        'curriculum.curricula.apply-to-enrollments' => 'curriculum.plans.apply',
        'curriculum.curriculum_subjects.teachers.*' => 'curriculum.teachers.assign',
        'curriculum.prerequisites.store' => 'curriculum.prerequisites.manage',
        'curriculum.curricula.store' => 'curriculum.plans.manage',
        'curriculum.curricula.update' => 'curriculum.plans.manage',
        'curriculum.curricula.sync' => 'curriculum.plans.manage',
        'curriculum.curriculum_subjects.*' => 'curriculum.plans.manage',
        'api.curriculum.prerequisites.store' => 'curriculum.prerequisites.manage',
        'api.curriculum.subjects.deactivate' => 'curriculum.subjects.status',
        'api.curriculum.subjects.reactivate' => 'curriculum.subjects.status',
        'api.curriculum.subjects.store' => 'curriculum.subjects.manage',
        'api.curriculum.subjects.update' => 'curriculum.subjects.manage',
        // الأرقام التعريفية
        'id-codes.issue' => 'idcodes.issue',
        'id-codes.revoke' => 'idcodes.issue',
        'id-codes.duties.*' => 'idcodes.duties',
        'id-codes.categories.*' => 'idcodes.settings',
        // البوابات الأكاديمية (PD-038)
        'portals.index' => 'idcodes.view',
        'portals.settings' => 'idcodes.portals',
        'portals.teachers.prepare' => 'idcodes.portals',
        // المعلمون
        'teachers.store' => 'teachers.create',
        'api.teachers.store' => 'teachers.create',
        'teachers.update' => 'teachers.update',
        'teachers.appearance' => 'teachers.update',
        'api.teachers.update' => 'teachers.update',
        'teachers.delete' => 'teachers.delete',
        'teachers.deactivate' => 'teachers.status',
        'teachers.reactivate' => 'teachers.status',
        'teachers.bulk-*' => 'teachers.status',
        'api.teachers.deactivate' => 'teachers.status',
        'api.teachers.reactivate' => 'teachers.status',
        'teachers.new-code' => 'teachers.code',
        'api.teachers.change-employee-code' => 'teachers.code',
        'teachers.access-lock' => 'teachers.lock',
        'teachers.assignments.*' => 'teachers.assignments',
        'teachers.subjects.*' => 'teachers.assignments',
        'api.teachers.subjects.assign' => 'teachers.assignments',
        'api.teachers.subjects.unlink' => 'teachers.assignments',
        'api.teachers.qualifications.*' => 'teachers.qualifications',
        'api.teachers.assign-school' => 'teachers.schools',
        'api.teachers.leave-school' => 'teachers.schools',
        'api.teachers.set-primary-school' => 'teachers.schools',
        // الجدول الدراسي
        'timetable.export' => 'timetable.export',
        'timetable.periods.*' => 'timetable.periods.manage',
        'timetable.places.*' => 'timetable.places.manage',
        'timetable.activities.*' => 'timetable.activities.manage',
        'timetable.divisions.*' => 'timetable.activities.manage',
        'timetable.availability.*' => 'timetable.availability.manage',
        'timetable.rules.*' => 'timetable.availability.manage',
        'timetable.settings.save' => 'timetable.settings.manage',
        'timetable.display.save' => 'timetable.settings.manage',
        'timetable.runs.*' => 'timetable.generate',
        'timetable.versions.decide' => 'timetable.approve',
        'timetable.versions.publish' => 'timetable.publish',
        'timetable.versions.*' => 'timetable.versions.manage',
        'timetable.schedules.lock' => 'timetable.schedules.lock',
        'timetable.schedules.substitute' => 'timetable.substitutions',
        'timetable.schedules.swap' => 'timetable.substitutions',
        'timetable.schedules.shift' => 'timetable.substitutions',
        'timetable.schedules.cancel' => 'timetable.schedule.cancel',
        'timetable.schedules.update' => 'timetable.schedule.update',
        'timetable.schedules.*' => 'timetable.schedule.create',
        // الحضور والغياب
        'attendance.dashboard' => 'attendance.dashboard',
        'attendance.lessons.*' => 'attendance.lessons.open',
        'attendance.review.bulk-approve' => 'attendance.review.bulk',
        'attendance.reports.export' => 'attendance.reports.export',
        'attendance.reports.exports.*' => 'attendance.reports.export',
        'attendance.staff.codes' => 'attendance.staff.codes',
        'attendance.staff.nfc-token' => 'attendance.staff.codes',
        'attendance.staff.teacher-account' => 'attendance.staff.codes',
        // الإجازات
        'leave.delegations.store' => 'leave.delegations',
        'leave.delegations.revoke' => 'leave.delegations',
        'leave.holidays.store' => 'leave.holidays.manage',
        'leave.holidays.update' => 'leave.holidays.manage',
        'leave.holidays.delete' => 'leave.holidays.manage',
        'leave.holidays.status' => 'leave.holidays.manage',
        'leave.balances.grant' => 'leave.balance.grant',
        'leave.balances.carryover' => 'leave.balance.grant',
        'leave.reports.export' => 'leave.reports.export',
        'leave.calendar' => 'leave.calendar',
        // نظام الدرجات
        'exams.index' => 'grading.dashboard',
        'exams.dashboard' => 'grading.dashboard',
        'exams.schemes.index' => 'grading.schemes.view',
        'exams.schemes.show' => 'grading.schemes.view',
        'exams.schemes.delete' => 'grading.schemes.delete',
        'exams.schemes.templates.*' => 'grading.templates.manage',
        'exams.schemes.activate' => 'grading.schemes.activate',
        'exams.schemes.retire' => 'grading.schemes.activate',
        'exams.schemes.version' => 'grading.schemes.activate',
        'exams.schemes.*' => 'grading.schemes.manage',
        'exams.gradebook' => 'grading.gradebook.view',
        'exams.gradebook.export' => 'grading.gradebook.export',
        'exams.results.export' => 'grading.gradebook.export',
        'exams.transcript.export' => 'grading.gradebook.export',
        'exams.format.save' => 'grading.gradebook.format',
        'exams.gradebook.transition' => 'grading.sheets.transition',
        'exams.review' => 'grading.review.view',
        'exams.review.apply' => 'grading.review.apply',
        'exams.results' => 'grading.results.view',
        'exams.results.commit' => 'grading.results.calculate',
        'exams.results.calculate_all' => 'grading.results.calculate',
        'exams.decisions' => 'grading.decisions.view',
        'exams.transcript*' => 'grading.transcript.view',
        'exams.reports' => 'grading.reports.view',
        'exams.student_reports' => 'grading.reports.view',
        'exams.assignments' => 'grading.assignments.view',
        // اللجنة الامتحانية
        // A teacher reads the committee's notices to them (no committee permission needed).
        'committee.inbox' => 'grades.view',
        'committee.inbox.read' => 'grades.view',
        'committee.committees.*' => 'committee.manage',
        'committee.members.*' => 'committee.manage',
        'committee.deadlines.*' => 'committee.deadlines',
        'committee.extensions.*' => 'committee.extensions',
        'committee.notices.*' => 'committee.notify',
        'committee.sheets.audit' => 'committee.audit',
        'committee.monitor' => 'committee.monitor',
        'committee.review' => 'committee.audit',
        'committee.reports' => 'committee.reports',
        'committee.minutes' => 'committee.reports',
        'committee.*' => 'committee.view',
        // النتائج
        'results.entry_progress' => 'results.progress',
        'results.student_access*' => 'results.access.view',
        'results.teacher_access' => 'results.access.view',
        'results.links' => 'results.access.view',
        'results.reports' => 'results.reports',
        'results.settings.save' => 'results.settings',
        'results.sheet.marks.*' => 'results.sheet.enter',
        'results.sheet.submit' => 'results.sheet.enter',
        // Publishing is left to its handlers: they check results.publish themselves and give their own reasons.
        // النقل والمالية والتواصل والموارد البشرية
        'api.transfers.requests.approve' => 'transfers.decide',
        'api.transfers.requests.reject' => 'transfers.decide',
        'api.transfers.requests.complete' => 'transfers.decide',
        'api.finance.payments.void' => 'finance.payments.void',
        'api.finance.payments.restore' => 'finance.payments.void',
        'api.finance.payments.store' => 'finance.payments',
        'api.finance.fee-types.*' => 'finance.fees',
        'api.finance.student-fees.*' => 'finance.fees',
        'api.communication.messages.store' => 'communication.send',
        'api.communication.messages.requeue' => 'communication.send',
        'api.communication.jobs.store' => 'communication.send',
        'api.communication.templates.store' => 'communication.templates',
        'api.communication.templates.deactivate' => 'communication.templates',
        'api.communication.templates.reactivate' => 'communication.templates',
        // الاستيراد والتقارير
        'imports.index' => 'imports.view',
        'imports.errors' => 'imports.view',
        'imports.template' => 'imports.view',
        'imports.*' => 'imports.run',
        'reports.*' => 'reports.view',
    ];

    /**
     * The job roles (owner's request, 2026-12-09) — each a list of permissions or patterns ("module.*"). The
     * system administrator holds every permission.
     *
     * @var array<string, array{0: string, 1: string, 2: list<string>}>
     */
    public const JOB_ROLES = [
        'system_admin' => ['مدير النظام', 'كل الصلاحيات، ومنها إدارة المستخدمين والأدوار', ['*']],
        'academic_assistant' => ['المعاون العلمي', 'متابعة المناهج والجداول والدرجات والنتائج', [
            'students.view', 'enrollment.view', 'organization.*.view', 'academic.years.view', 'curriculum.*', 'teachers.view', 'teachers.assignments',
            'timetable.view', 'timetable.export', 'timetable.approve', 'attendance.view', 'attendance.dashboard', 'attendance.reports.*',
            'grading.*', 'grades.view', 'grades.finalize', 'grades.review.decide', 'exam.view', 'committee.view', 'committee.monitor', 'committee.reports',
            'results.view', 'results.progress', 'results.reports', 'results.calculate', 'bank.question.view', 'reports.view', 'leave.view', 'leave.request.create',
        ]],
        'administrative_assistant' => ['المعاون الإداري', 'المعلمون والموظفون والإجازات والقاعات والوثائق', [
            'teachers.*', 'hr.view', 'hr.manage', 'leave.*', 'attendance.view', 'attendance.staff.*', 'attendance.reports.*',
            'organization.*.view', 'organization.rooms.manage', 'academic.years.view', 'timetable.view', 'documents.*',
            'communication.view', 'communication.send', 'workflow.view', 'workflow.decide', 'reports.view',
            // «الأرقام التعريفية» (owner's request, 2026-12-13).
            'idcodes.*',
        ]],
        'student_affairs_assistant' => ['معاون شؤون الطلبة', 'القبول والطلاب والتسجيل والحضور والنقل', [
            'admission.*', 'students.*', 'enrollment.*', 'attendance.view', 'attendance.dashboard', 'attendance.excuse.*', 'attendance.alerts.manage',
            'attendance.reports.*', 'transfers.*', 'documents.view', 'communication.view', 'communication.send', 'organization.*.view',
            'academic.years.view', 'imports.view', 'reports.view', 'leave.view', 'leave.request.create',
        ]],
        'department_head' => ['رئيس القسم', 'متابعة مدرسي القسم وطلابه ودرجاته', [
            'students.view', 'enrollment.view', 'organization.*.view', 'academic.years.view', 'curriculum.view', 'teachers.view',
            'timetable.view', 'timetable.export', 'attendance.view', 'attendance.dashboard', 'attendance.sheet.review', 'attendance.reports.view',
            'grades.view', 'grading.dashboard', 'grading.schemes.view', 'grading.gradebook.view', 'grading.review.view', 'grading.results.view',
            'grading.transcript.view', 'grading.reports.view', 'grading.assignments.view', 'committee.view', 'committee.monitor',
            'results.view', 'results.progress', 'leave.view', 'leave.request.create', 'leave.request.approve', 'reports.view',
        ]],
        'teacher' => ['مدرس', 'إدخال درجات مواده وحضور طلابه وطلب الإجازة', [
            'students.view', 'enrollment.view', 'timetable.view', 'attendance.view', 'attendance.session.create', 'attendance.lessons.open',
            'attendance.mark', 'attendance.sheet.submit', 'attendance.staff.checkin', 'grades.view', 'grades.create', 'grading.dashboard',
            'grading.gradebook.view', 'grading.sheets.transition', 'grading.transcript.view', 'exam.view', 'bank.question.view',
            'bank.question.author', 'leave.view', 'leave.request.create', 'leave.request.cancel', 'leave.balance.view',
        ]],
        'clerk' => ['الكاتب', 'إدخال بيانات الطلاب والقبول والوثائق', [
            'students.view', 'students.create', 'students.update', 'students.documents.manage', 'students.guardians.view',
            'admission.view', 'admission.applications.create', 'admission.applications.update', 'admission.manage',
            'enrollment.view', 'enrollment.create', 'enrollment.update', 'documents.*', 'imports.*', 'attendance.view',
            'organization.*.view', 'academic.years.view', 'reports.view', 'leave.view', 'leave.request.create',
        ]],
        'exam_committee_chair' => ['رئيس اللجنة الامتحانية', 'تشكيل اللجنة والمواعيد والتدقيق والاعتماد', [
            'committee.*', 'grades.view', 'grades.finalize', 'grades.correct', 'grades.review.decide', 'grading.*', 'exam.view',
            'results.view', 'results.progress', 'results.reports', 'results.calculate', 'teachers.view', 'students.view',
            'enrollment.view', 'organization.*.view', 'academic.years.view', 'communication.view', 'communication.send',
        ]],
        'exam_committee_member' => ['عضو اللجنة الامتحانية', 'متابعة السجلات وتدقيقها وإعادتها للمدرسين', [
            'committee.view', 'committee.monitor', 'committee.audit', 'committee.return', 'committee.notify', 'committee.reports',
            'grades.view', 'grading.dashboard', 'grading.gradebook.view', 'grading.review.view', 'grading.results.view',
            'grading.transcript.view', 'grading.reports.view', 'grading.assignments.view', 'results.view', 'results.progress',
            'teachers.view', 'students.view', 'enrollment.view', 'organization.*.view', 'academic.years.view',
        ]],
        // «البوابات الأكاديمية» (DEC-086): the internal account behind a teacher's code portal — entering and sending
        // their own marks only; no password sign-in (random, never shown), no other module.
        'portal_teacher' => ['مدرس البوابة', 'حساب داخلي يُدخل به المدرس درجات مواده من بوابته بالرقم التعريفي', [
            'grades.view', 'grades.create', 'grading.gradebook.view', 'grading.sheets.transition',
        ]],
    ];

    /** Arabic names of the module roles of config('security.roles') (they stay as permission bundles). */
    public const BUNDLE_NAMES = [
        'student_manager' => 'إدارة الطلاب', 'student_viewer' => 'عرض الطلاب', 'enrollment_manager' => 'إدارة التسجيل',
        'enrollment_viewer' => 'عرض التسجيل', 'admission_viewer' => 'عرض القبول', 'admission_manager' => 'إدارة القبول',
        'grades_manager' => 'إدارة الدرجات', 'grades_teacher' => 'إدخال الدرجات (مدرس)', 'grades_viewer' => 'عرض الدرجات',
        'attendance_viewer' => 'عرض الحضور', 'attendance_teacher' => 'تسجيل الحضور (مدرس)', 'attendance_manager' => 'إدارة الحضور',
        'timetable_manager' => 'إدارة الجدول', 'timetable_approver' => 'اعتماد الجدول', 'results_viewer' => 'عرض النتائج',
        'results_manager' => 'إدارة النتائج', 'results_publisher' => 'نشر النتائج', 'portal_results_viewer' => 'نتائج البوابة',
        'portal_scopes_manager' => 'صلاحيات البوابة', 'teachers_viewer' => 'عرض المعلمين', 'teachers_manager' => 'إدارة المعلمين',
        'promotion_viewer' => 'عرض الترحيل', 'promotion_manager' => 'إدارة الترحيل', 'transfers_viewer' => 'عرض النقل',
        'transfers_manager' => 'إدارة النقل', 'documents_viewer' => 'عرض الوثائق', 'documents_manager' => 'إدارة الوثائق',
        'finance_viewer' => 'عرض المالية', 'finance_manager' => 'إدارة المالية', 'communication_viewer' => 'عرض التواصل',
        'communication_manager' => 'إدارة التواصل', 'audit_viewer' => 'عرض التدقيق', 'audit_manager' => 'إدارة التدقيق',
        'workflow_viewer' => 'عرض سير العمل', 'workflow_manager' => 'إدارة سير العمل', 'hr_viewer' => 'عرض الموارد البشرية',
        'hr_manager' => 'إدارة الموارد البشرية', 'hr_payroll_viewer' => 'عرض الرواتب', 'hr_payroll_manager' => 'إدارة الرواتب',
        'idcodes_viewer' => 'عرض الأرقام التعريفية', 'idcodes_manager' => 'إدارة الأرقام التعريفية',
        'vocational_manager' => 'إدارة التعليم المهني', 'curriculum_viewer' => 'عرض المناهج', 'curriculum_manager' => 'إدارة المناهج',
        'leave_requester' => 'طلب الإجازة', 'leave_viewer' => 'عرض الإجازات', 'leave_approver' => 'معتمد الإجازات',
        'leave_manager' => 'إدارة الإجازات', 'school_manager' => 'إدارة المدارس والمديريات',
    ];

    /**
     * Every permission in the users page's order.
     *
     * @return list<array{code: string, name: string, module: string, group: string, sensitive: bool, fine: bool}>
     */
    public static function definitions(): array
    {
        $legacy = array_flip(self::modulePermissions());
        $out = [];
        foreach (self::TREE as $module => $groups) {
            foreach ($groups as $group => $permissions) {
                foreach ($permissions as $code => $name) {
                    $out[] = [
                        'code' => $code,
                        'name' => $name,
                        'module' => $module,
                        'group' => $group,
                        'sensitive' => in_array($code, self::SENSITIVE, true),
                        'fine' => ! isset($legacy[$code]),
                    ];
                }
            }
        }

        return $out;
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return array_column(self::definitions(), 'code');
    }

    public static function moduleOf(string $code): ?string
    {
        foreach (self::TREE as $module => $groups) {
            foreach ($groups as $permissions) {
                if (isset($permissions[$code])) {
                    return $module;
                }
            }
        }

        return null;
    }

    /** The fine permission a route needs, or null when the route keeps only its own checks. */
    public static function routePermission(?string $routeName): ?string
    {
        if ($routeName === null || $routeName === '') {
            return null;
        }
        foreach (self::ROUTES as $pattern => $code) {
            if ($pattern === $routeName || fnmatch($pattern, $routeName)) {
                return $code;
            }
        }

        return null;
    }

    /**
     * The fine permissions a role receives for the module permissions it already holds (no one loses an action).
     *
     * @param  list<string>  $held
     * @return list<string>
     */
    public static function derivedFor(array $held): array
    {
        $legacy = array_flip(self::modulePermissions());
        $base = array_values(array_filter($held, static fn (string $c): bool => isset($legacy[$c])));
        $out = [];
        foreach (self::definitions() as $def) {
            if (! $def['fine']) {
                continue;
            }
            foreach (self::ONLY_PARENTS[$def['code']] ?? [...self::MODULES[$def['module']][3], ...(self::EXTRA_PARENTS[$def['code']] ?? [])] as $parent) {
                $hit = str_ends_with($parent, '.')
                    ? array_filter($base, static fn (string $c): bool => str_starts_with($c, $parent)) !== []
                    : in_array($parent, $base, true);
                if ($hit) {
                    $out[] = $def['code'];
                    break;
                }
            }
        }

        return $out;
    }

    /**
     * Patterns ("*", "module.*", "a.*.view", exact codes) to the catalog's codes.
     *
     * @param  list<string>  $patterns
     * @return list<string>
     */
    public static function expand(array $patterns): array
    {
        $all = self::codes();
        $out = [];
        foreach ($patterns as $pattern) {
            foreach ($all as $code) {
                if ($pattern === '*' || $pattern === $code || fnmatch($pattern, $code)) {
                    $out[$code] = true;
                }
            }
        }

        return array_keys($out);
    }

    /**
     * A set of permissions with the module permission each fine one needs to pass the policies (granting a fine
     * permission grants its module's base too).
     *
     * @param  list<string>  $codes
     * @return list<string>
     */
    public static function withBases(array $codes): array
    {
        $out = array_flip($codes);
        foreach ($codes as $code) {
            $module = self::moduleOf($code);
            $base = $module !== null ? self::MODULES[$module][4] : null;
            if ($base !== null) {
                $out[$base] = true;
            }
        }

        return array_keys($out);
    }
}
