/**
 * «البوابات الأكاديمية» (PD-038): the staff page of the portal links, and the portals themselves (sign-in by the
 * ID code alone, the holder's page). Wording follows cyber_security's portals (owner's project).
 */
export const arPortal = {
    title: 'البوابات الأكاديمية',
    subtitle: 'روابط الطلبة والمدرسين',
    kinds: {
        student: 'بوابة الطالب',
        teacher: 'بوابة المدرس',
        committee: 'مكتب اللجنة الامتحانية',
    },
    kindsLead: {
        student: 'معلومات الطالب ودرجاته المنشورة',
        teacher: 'مواد المدرس وإدخال الدرجات',
        committee: 'مهام أعضاء اللجنة برقمهم التعريفي',
    },
    signIn: {
        titles: { student: 'نتيجتك', teacher: 'إدخال الدرجات', committee: 'مكتب اللجنة الامتحانية' },
        description: 'اكتب الرقم التعريفي الذي أعطاك إياه القسم.',
        code: 'رقمك التعريفي',
        submit: 'متابعة',
        remember: (days: number) => `تذكّر هذا الجهاز لمدة ${days} يومًا`,
        rememberHint: 'في المرة القادمة تدخل مباشرة ما لم يتغير رقمك التعريفي. لا تستخدم هذا الخيار على جهاز مشترك.',
        closed: { student: 'دخول الطلاب مغلق حاليًا.', teacher: 'دخول المدرسين مغلق حاليًا.', committee: 'دخول المدرسين مغلق حاليًا.' },
        codeChanged: 'تغيّر رقمك التعريفي. ادخل بالرقم الجديد.',
    },
    home: {
        signOut: 'خروج',
        year: 'السنة الدراسية',
        code: 'الرقم التعريفي',
        lines: {
            branch: 'الفرع',
            department: 'القسم / الاختصاص',
            class: 'الصف',
            section: 'الشعبة',
            subjects: 'المواد',
        } as Record<string, string>,
        soon: {
            student: 'لا نتائج منشورة لك بعد. ستظهر درجاتك هنا عندما تنشرها المدرسة رسميًا.',
            teacher: 'إدخال الدرجات والاطلاع على المواد سيظهران هنا في المرحلة القادمة.',
            committee: '',
        },
    },
    results: {
        title: 'نتائجي المنشورة',
        print: 'طباعة',
        publishedOn: 'نُشرت',
        incomplete: 'غير مكتمل',
        annual: 'المعدل السنوي',
        gpa: 'المعدل التراكمي',
    },
    links: {
        lead: 'كل بطاقة تفتح صفحة مستقلة يدخلها الطالب أو المدرس بالرقم التعريفي وحده. انسخ الرابط وعمّمه.',
        open: 'فتح',
        copy: 'نسخ الرابط',
        copied: 'نُسخ',
        codes: 'لهم رقم تعريفي',
        devices: 'أجهزة محفوظة',
        closed: 'مغلقة',
        localNote:
            'الروابط محلية الآن (على هذا الخادم). عند رفع المشروع إلى الخادم تُضبط عناوينها في الإعدادات (PORTAL_STUDENT_LINK و PORTAL_TEACHER_LINK).',
        noCodeNote: 'يدخل البوابة من له رقم تعريفي فعّال في «الأرقام التعريفية» فقط.',
    },
    /** The staff page's rail, side panel and ribbon (as the other base-data pages). */
    page: {
        views: { links: 'روابط البوابات', settings: 'الإعدادات' },
        filter: 'البوابة',
        all: 'كل البوابات',
        groups: { portals: 'البوابات', settings: 'الإعدادات' },
        notes: 'ملاحظات',
    },
    settings: {
        title: 'الإعدادات',
        studentsOpen: 'السماح بدخول الطلاب',
        teachersOpen: 'السماح بدخول المدرسين',
        rememberDays: 'مدة حفظ الجهاز (بالأيام)',
        rememberHint:
            'الطلاب والمدرسون الذين يختارون «تذكّر هذا الجهاز» يدخلون مباشرة خلال هذه المدة ما لم يتغير رقمهم التعريفي. القيمة 0 تلغي الخيار. الافتراضي سنة كاملة (365).',
        perMinute: 'محاولات خاطئة في الدقيقة',
        perHour: 'محاولات خاطئة في الساعة',
        save: 'حفظ الإعدادات',
        readOnly: 'لا تملك صلاحية تعديل الإعدادات.',
    },
};
