# SIS — سجل التغييرات المهمة (عام)

سجل موجز بالأحدث أولًا. تاريخ الكود الكامل في `git log`؛ تغييرات EXAMIS في `docs/examis/EXAMIS-CHANGELOG.md`؛ تقارير الوحدات في `docs/SIS-CHANGE-REPORT-*.md`.
يُسجَّل ما نُفّذ فعلًا فقط، مع نتيجة الاختبار أو `NOT RUN`.

## 2026-12-19 — فحص المتصفح: نافذة «المواد المسندة» كانت فارغة — أُصلحت؛ شريط «تحرير» مطوي؛ زر للمحددين (جلسة `9b26ef90`، بلا commit)

- **فحص المتصفح (منفّذ):** نسخة مؤقتة `sis_cur_probe` من `sis` (pg_dump → pg_restore) + `php -S 127.0.0.1:8123` + Chrome headless/CDP بنقر فأرة حقيقي. **الخلل:** النافذة تُفتح والبيانات تصل (`subjects_for`) لكن منطقة المحتوى ارتفاعها 0 (يظهر الشريط و«إغلاق» فقط): الصنف المشترك `.sis-scroll-y-thin` (×4) يفرض `flex: 1 1 0` لصفحات الإطار، فينهار داخل نافذة ارتفاعها بقدر محتواها. **الإصلاح:** `style={{ flex: '1 1 auto' }}` على منطقة التمرير في `curriculum-student-subjects-dialog.tsx`.
- **طلبات المالك:** «الطلاب» يُفتح وشريط الأوامر مطوي (`CHROME_BY_CONTENT.students = null`؛ «تقارير» ما زال يقود إليه)؛ زر «عرض المواد المسندة (n)» و«إلغاء التحديد» فوق الجدول عند تحديد طالب أو أكثر (`curriculum-detail.tsx`).
- **التحقق بعد الإصلاح (المتصفح):** الشريط مطوي؛ تحديد طالبين يُظهر الزر «(2)»؛ النافذة 740px ومنطقة التمرير 653px من 1411px؛ العجلة نزلت 755px إلى الطالب الثاني؛ قسمان و24 حالة. لم تُجرَّب «إضافة/إلغاء» في المتصفح (مغطاة باختبارات PHP). القاعدة المؤقتة حُذفت والخادم أُوقف وملفات الفحص أُزيلت؛ لم يُكتب شيء في `sis`.
- **build:** مرتان (13:27 ثم بعد الإصلاح)، نسخة ما قبلهما `build-before-dialog-height` في مجلد الجلسة. types نظيف؛ `vp check` نظيف للنافذة.

## 2026-12-19 — نافذة «المواد المسندة»: تمرير عمودي ناعم + إضافة/إلغاء/تعيين كل الناقصة (جلسة `9b26ef90`، بلا commit)

- **قبلها:** commit `72fa79b7` مرفوع إلى `origin/V2` بطلب المالك (ملفات هذه الجلسة فقط + `id-code.tsx` و`id-code-display.ts` وسطر `noCode` في `ar-id-codes.ts` بموافقة المالك؛ بقية ملفات الجلسات الأخرى بقيت غير محفوظة). فحص أنواع اللقطة المرفوعة في مجلد مستقل: 0 أخطاء عدا ملفات Wayfinder المولّدة.
- **طلب المالك:** تصفح ناعم أعلى/أسفل في النافذة عند عدة طلاب؛ إضافة مادة أو إلغاؤها مع اقتراح خيارات.
- **منفّذ:** `curriculum-student-subjects-dialog.tsx` — شريط العنوان ثابت والطلاب يمرّون عمودياً (`useDragScroll`: عجلة ناعمة، سحب منزلق، لوحة المفاتيح)؛ لكل طالب: «إضافة مادة» (قائمة مواد المدرسة النشطة غير المسندة؛ مادة المنهج بنوعها، وغيرها اختيارية)، «تعيين كل الناقصة (n)»، وعمود «الإجراء»: «تعيين المادة» للناقصة و«إلغاء» للمسندة (تأكيد؛ حالة 2، لا حذف؛ التعيين مرة أخرى يعيد تفعيلها؛ التطبيق التلقائي لا يعيدها). رسالة الرفض تظهر داخل النافذة. الخادم: `POST /curriculum/enrollment-subjects/{link}/deactivate` (`deactivateEnrollmentSubject` بالمعالج والطلب القائمين `DeactivateEnrollmentSubject*` — صلاحية `update` على التسجيل). مفاتيح جديدة في `ar.ts`.
- **الاختبارات:** `--filter Curriculum` 44/44 (590 تأكيداً) على قاعدة مؤقتة حُذفت — الإلغاء بالحالة، لا يعود بالتطبيق التلقائي، ومرفوض بلا صلاحية التسجيل؛ types نظيف؛ `vp check` نظيف للنافذة؛ pint نظيف للاختبار ومطابق لـ HEAD للمتحكم؛ fitness كالسابق. build بموافقة المالك 13:16 (نسخة السابق `build-before-subjects-edit`). **NOT RUN:** المتصفح.

## 2026-12-19 — «الطلاب» في صفحة المنهج: تحديد الطلاب + نافذة «المواد المسندة» + سطر العنوان (جلسة `9b26ef90`، بلا commit)

- **طلب المالك:** «اكتمال المنهج · المواد · الحالة» في السطر الأول مع الفرع والاختصاص؛ عمود تحديد لكل طالب وللكل؛ النقر المزدوج أو «تحرير» يعرض المواد المسندة للطالب أو الطلاب المحددين في فورم مرتب.
- **الواجهة:** `curriculum-sheet.tsx` (`CurriculumPlaceStatus` بخاصية `inline`)، `curriculum-detail.tsx` (سطر واحد للعنوان والحالة فوق العروض عدا «المواد»؛ تحديد الطلاب؛ «تحرير» في عرض «الطلاب»: «عرض المواد المسندة» / «تحديد كل الطلاب» / «إلغاء التحديد»؛ لوحة «مواد التسجيل» القديمة تحت الجدول حُذفت)، `curriculum-students-table.tsx` (عمود تحديد، نقر = هذا الطالب وحده، نقر مزدوج أو Enter = النافذة، مسافة = تبديل التحديد؛ مفتاح الأعمدة `curriculum.students.v2`)، `curriculum-student-subjects-dialog.tsx` (جديد: نافذة السجل المعتادة — شريط علوي، تحكم النافذة، سحب وتكبير — قسم لكل طالب: الرقم التعريفي، الصف/الشعبة، عدد المواد، ثم جدول مواد المنهج بحالة «معيّنة/غير معيّنة» و«تعيين المادة» للناقصة لمن له الصلاحية، ومواد مسندة «خارج المنهج»). مفاتيح جديدة في `ar.ts`.
- **الخادم:** قراءة واحدة لعدة تسجيلات: `EnrollmentSubjectRepositoryInterface::listActiveForEnrollments` (ربط بـ `enrollments.school_id` — لا تعتمد على RLS)، `ListEnrollmentsSubjectsQuery/Handler` (حد 50)، الخاصية `studentSubjects` في `show` عند `?subjects_for=` فقط.
- **الاختبارات:** `--filter Curriculum` 44/44 (586 تأكيداً) على قاعدة مؤقتة حُذفت — الاختبار `a_subject_added_…` يتحقق من القراءة الجماعية ومن أن تسجيل مدرسة أخرى يعود فارغاً؛ types نظيف؛ `vp check` على الملفين الجديدين نظيف؛ pint نظيف للملفات المعدّلة؛ fitness كالسابق. build بموافقة المالك 12:56 (نسخة السابق `build-before-student-subjects`). **NOT RUN:** المتصفح.

## 2026-12-19 — مهمة المجدول في Windows + «الطلاب» في صفحة المنهج بنمط قوائم الطلاب والمعلمين (جلسة `9b26ef90`، بلا commit)

- **المجدول (بطلب المالك):** `scripts/register-scheduler-task.ps1` (جديد؛ `-Remove` للإزالة) سجّل المهمة «SIS Laravel Scheduler»: `php artisan schedule:work` مخفية عند دخول المستخدم، إعادة تشغيل كل دقيقة عند التوقف (999 مرة)، بلا حد زمني، نسخة واحدة. PHP: `C:\Users\TWENTY F C\.config\herd\bin\php84\php.exe`. أُوقف قبلها `schedule:work` الذي شغّلته الجلسة. التحقق: الحالة Running، outbox نزل ~4200 → 3466 (1150 معالجة)، 0 مهام فاشلة.
- **«الطلاب» (`/curriculum/curricula/{id}?tab=students`):** `resources/js/components/curriculum/curriculum-students-table.tsx` (جديد) بنمط جدول البوابات/الطلاب/المعلمين: صفوف بقدر الشاشة مع `enrollment_per_page` الهادئ، ملاءمة الأعمدة (`curriculum.students.v1`)، تمرير ناعم، فرز بالعناوين، `Pagination` المشترك، الأعمدة # · الرقم التعريفي (`IdCode`) · اسم الطالب · الجنس · الصف · الشعبة، والنقر على صف يفتح «مواد التسجيل» تحته. البحث في شريط العنوان (`useRegisterPageTitlebarSearch`) بدل نموذج البحث، وحُذف التلميح وأزرار السابق/التالي و`DataTable` القديم. الخادم: القائمة صارت طلاب **صف المنهج** (كانت كل صفوف المرحلة للاختصاص) و`?section=` يصفّيها. «الشعبة» في العمود الأيمن تُبقي العرض المفتوح. مفتاح جديد `curriculum.studentIdCode`.
- **الاختبارات:** `--filter Curriculum` 44/44 على قاعدة مؤقتة (حُذفت)؛ types نظيف؛ `vp check` على الملف الجديد نظيف؛ pint مطابق لـ HEAD. build بموافقة المالك 12:40 (نسخة السابق `build-before-curriculum-students`). **NOT RUN:** المتصفح.

## 2026-12-19 — «المناهج»: التطبيق على الطلاب تلقائي، شريط أيسر أقصر، تصفيات يمنى من بيانات المدرسة (جلسة `9b26ef90`، بلا commit)

- **طلب المالك:** تطبيق المنهج تلقائي، حذف زر «تطبيق المنهج على الطلاب» من «تقارير»، حذف «بيانات المنهج» و«المتطلبات السابقة» من الشريط الأيسر («الطلاب» إن لم يكن ضرورياً)، وفي صفحة المنهج: الفرع · الاختصاص · الصف · الشعبة في العمود الأيمن تعرض منهج ما يُختار.
- **تلقائي:** كان قائماً للطالب الجديد/المنقول (مستمعا outbox). أُضيف الاتجاه الآخر: `CurriculumPageController` يضع `ApplyCurriculumToEnrollmentsJob` في الطابور بعد إنشاء منهج، «تعديل منهج»، إضافة مادة، وإعادة تفعيل منهج (المهمة تضيف المواد الإلزامية الناقصة فقط ولا تعيد المعطّلة). مسار `apply-to-enrollments` باقٍ في الخادم بلا زر. **غير مغطى:** إعادة تفعيل سطر مادة (`reactivateCurriculumSubject`) لا يعرف المنهج من الرابط — يُطبَّق عند أي حفظ لاحق للمنهج.
- **الواجهة:** `curriculum-detail.tsx` — الشريط الأيسر «المواد» و«الطلاب» فقط («الطلاب» باقٍ: الموضع الوحيد لإسناد مادة اختيارية لطالب)؛ زر «تقارير» وتأكيده حُذفا. `curriculum-detail-home-ribbon.tsx` — التصفيات (السنة، الفرع، الاختصاص، الصف، الشعبة) اختيار واحد، من فروع المدرسة واختصاصاتها الحقيقية (كانت من قائمة ثابتة: «الحاسوب وتقنية المعلومات» ≠ «…تقنيات…» في `sis`)، و«الشعبة» (`?section=`) تُظهر جدول تلك الشعبة وحدها (`curriculum-sheet.tsx` `onlySectionId`؛ الخادم يمرّر `filters.section`).
- **الاختبارات:** `--filter "Curriculum|Enroll"` على قاعدة مؤقتة (حُذفت): 84/85 — الفاشل `GraduationWritePathPostgreSqlTest::multi_enrollment_outcomes_are_independent` سابق ومعروف؛ اختبار جديد `a_subject_added_to_a_curriculum_reaches_its_enrolled_students_without_the_button`. types نظيف؛ pint مطابق لـ HEAD؛ fitness كالسابق. **NOT RUN:** build، المتصفح.
- **مكتشف على `sis` (قراءة فقط):** المجدول/عامل الطابور لا يعمل محلياً: `audit.outbox_messages` 1796 غير معالجة و0 معالجة؛ `jobs` 14 معلقة منذ 2026-12-13 (11 `RunSchemaGuardianJob`، 3 `ApplyCurriculumToEnrollmentsJob`)؛ 782 تسجيلاً فعّالاً بلا أي مادة. التلقائي (والزر القديم) لا يعمل قبل تشغيل `php artisan schedule:work` — قرار المالك.
- **بعدها بموافقة المالك:** build؛ نسخة `sis-before-scheduler-backlog-2026-12-19.dump` ثم `schedule:work` (14 مهمة نُفّذت، 0 فاشلة)؛ المنهج 3 نُقل إلى الصف 3 عبر معالج «تعديل منهج» (المنهج 4 نقله المالك من الواجهة). النتيجة: 241 طالباً في صفوف المناهج الأربعة لهم مواد منهجهم كاملة، 0 مادة خارج المنهج.

## 2026-12-19 — «المناهج»: جدول لكل شعبة + صف الاختصاص الصحيح (جلسة `9b26ef90`، بلا commit)

- **طلب المالك:** في `/curriculum/curricula/4` (الصناعي — الميكانيك — الأول، شعبتان) تظهر الشعب في المنهج، ولكل شعبة مدرسوها في المادة نفسها، لكل الاختصاصات.
- **العرض:** `resources/js/components/curriculum/curriculum-sheet.tsx` — إن لم يسمِّ المنهج شعبة وكان لصفه شعبتان أو أكثر، يُرسم جدول المواد مرة لكل شعبة («الشعبة : A»، «الشعبة : B») بمدرسيها الرئيسيين والمساعدين؛ مدرس «كل الشعب» يظهر في كل جدول؛ العنوان «الشعبة : A · B». شعبة واحدة = الجدول القديم كما هو. يمرّ على صفحة المنهج (`curriculum-detail.tsx`) و«كل المناهج» (`curricula-all.tsx`). الإدخال كان يدعم الشعبة لكل إسناد قبلها (لا تغيير في الجداول).
- **الخلل المكتشف:** نافذة «إنشاء/تعديل منهج» كانت تأخذ أول صف للمرحلة في المدرسة (صف الأمن السبراني `class_id=1`) مهما كان الاختصاص، فالمنهجان 3 (الكهرباء — الأول) و4 (الميكانيك — الأول) على `sis` مربوطان بالصف 1 (شعبة واحدة) لا بصفّيهما 3 و6 (الصف 6 فيه A وB). الإصلاح: `curriculum-create-sheet.tsx` يختار صف المرحلة **للاختصاص المختار** (ثم صف الفرع العام، ثم الصف الوحيد للمدارس التي لا تربط صفوفها باختصاص)، ويمسح الشعب المختارة إذا تغيّر الصف؛ والخادم يرفض صف اختصاص آخر: `CurriculumRepositoryInterface::classFitsPlace` + `CreateCurriculumGuard` (`curriculum.class_not_in_department`، رسالة في `ar.ts`)؛ نوع `classes` في `curriculum-workspace.tsx` يحمل `branch_id/department_id` (كان يصل من الخادم أصلاً).
- **الاختبارات:** `--filter Curriculum` على قاعدة مؤقتة `sis_test_cursec` (حُذفت): 43/43، 572 تأكيداً (حالة جديدة في `CurriculumScopeTeachersPostgreSqlTest`)؛ `types:check` نظيف؛ pint: لا جديد (ما يظهر في المستودع والاختبار موجود في HEAD)؛ fitness PASS عدا `SEC-DEP-001` القائم. `npm run build` بموافقة المالك 10:22 (نسخة السابق `build-before-curriculum-sections`). **NOT RUN:** فحص المتصفح.
- **لم يُكتب شيء في `sis`.** تصحيح المنهجين 3 و4 ينتظر المالك: بعد البناء، «تعديل منهج» ثم حفظ ينقل كلاً منهما إلى صف اختصاصه (المعالج القائم ينهي إسنادات الصف القديم بالحالة ويعيد إنشاء المدرسين على الصف الجديد).

## 2026-12-18 — «البوابات الأكاديمية»: دخول الطالب والمدرس بالرقم التعريفي وحده + حفظ الجهاز + صفحة الروابط (PD-038، بلا commit)

- **جلسة `8a80ae80`، طلب المالك:** روابط محلية لصفحة مستقلة للطالب وللمدرس، تُفتح بالرقم التعريفي فقط، مع حفظ الرقم لمدة يحددها المسؤول (الافتراضي سنة)، صفحات متجاوبة، وصفحة روابط بأيقونات ملوّنة ونسخ الرابط. الآلية من مشروع المالك cyber_security (قُرئ فقط؛ الموقع `admin.mahani-iq.com` يعيد صفحة فارغة تُبنى بالجافاسكربت، فلم يُحلَّل منه شيء).
- **ما بُني:** انظر `PROJECT-NEXT-SESSION.md` (نفس التاريخ) و`database-blueprint.md` (`security.portal_devices`، مفتاح `portals`).
- **الاختبارات:** `PortalAccessPostgreSqlTest` 7/7؛ ذات الصلة 23/23 + 5/5 + 11/11؛ types:check نظيف؛ fitness PASS عدا SEC-DEP-001 القائم.
- **بعدها بطلب المالك:** نسخة احتياطية → migration البوابات وحدها على `sis` → بذر `idcodes.portals` → `npm run build`؛ فحص Chrome headless على نسخة مؤقتة (4 مقاسات، الطالب والمدرس وصفحة الروابط) ناجح؛ إصلاح تكرار «السنة الدراسية». `optimize` لم يُشغَّل (لا cache مفعّل).

## 2026-12-18 — قرار البوابات المستقلة بالرقم التعريفي PD-037 (وثائق فقط، بلا commit)

- **جلسة `8a80ae80`:** خطة البوابات الثلاث (`/me`، `/teach`، `/committee-desk`) اعتُمدت، وسُجّل PD-037 (يعدّل البند 1 من PP-005).
- **ما تغيّر:** `PROJECT-DECISIONS.md` (سطر PD-037 + شطب «لا دخول للبوابة بالرقم بعد» في PP-005). لا كود، لا migration.
- **الاختبارات:** NOT RUN (لا كود).

## 2026-12-18 — الشريط الجانبي: اسم المستخدم واضح + الاختيار يبقى ثابتاً (بلا commit)

- **طلب المالك:** اسم المستخدم أسفل الشريط الجانبي بلون واضح (لون hover الشريط)؛ الأيقونة المختارة تبقى مختارة والشريط لا يتحرك حتى يُغيَّر الاختيار.
- **التنفيذ:** `nav-user.tsx`: النص `text-sidebar-accent` (= `--sis-hover`) والقائمة المفتوحة بنص داكن. `hooks/use-sidebar-selection.ts` (جديد): آخر عنصر مضغوط وموضع تمرير القائمة في `sessionStorage` (`sis.sidebar.selected` / `sis.sidebar.scroll`)، لأن كل صفحة تركّب التخطيط من جديد. `nav-main.tsx`: العنصر المختار يبقى ما دامت الصفحة له أو لا تخص عنصراً آخر؛ صفحة تخص عنصراً آخر تختاره. `app-sidebar.tsx`: يستعيد التمرير، والـ dashboard يمسح الاختيار.
- **الاختبارات:** `tsc --noEmit` 0؛ build PASS (بموافقة المالك)؛ الفحص في المتصفح NOT RUN.

## 2026-12-18 — لوحة التحكم بتنسيق «نظرة عامة» للطلاب + تمرير بشريط مخفي (بلا commit)

- **طلب المالك:** صفحة `/dashboard` بنفس نسق وتنظيم `/students/overview`، مع تمرير بسكرول مخفي.
- **التنفيذ:** `pages/dashboard.tsx` فقط: غلاف `sisListPageClass({ extra: 'sis-follow-up-page sis-dashboard-overview', hiddenScroll: true })` + `sis-follow-up-overview` / `__stage` / `__inner` / `sis-follow-up-cards`، وكل وحدة بطاقة `sis-follow-up-card` بأيقونة في `__avatar` واسمها في `__label`، والألوان تدور على نغمات `sis-follow-up-tone--*` السبع. بحث شريط العنوان (تصفية البطاقات) والبطاقة المعطّلة وبطاقة «نتائجي» للبوابة كما كانت. لم يُغيَّر `app.css` (قواعد `sis-dashboard-launch__*` القديمة باقية، و`__empty` ما زالت مستخدمة).
- **الاختبارات:** `tsc --noEmit` 0؛ build PASS (بموافقة المالك)؛ الفحص البصري NOT RUN.
- **ثم (طلب المالك):** خمس بطاقات في الصف (`app.css`: `.sis-dashboard-overview` عرض 20% و`max-width: 64rem` من 40rem فأعلى) وأيقونات بنمط «/exams» (أيقونة مجرّدة `size-10` بلون البطاقة، والبطاقة تأخذ لونها عبر `--card-hue/--card-fill` من رموز ألوان «/exams»). أُعيدت كتابة الملف بنمط المشروع (prettier بلا إعداد كان قد حوّله لعلامات تنصيص مزدوجة).
- **ونفس الآلية على 6 صفحات نظرة عامة:** خاصية `launch` جديدة في `ModuleOverview` (أيقونات مجرّدة بلون نغمة البطاقة، 5 أعمدة، تمرير بشريط مخفي) مفعّلة في students، enrollments، teachers، organization/rooms، attendance/overview، leave/overview. بقية مستخدمي `ModuleOverview` (exams، results، committee، users، curriculum) بلا تغيير. `tsc --noEmit` 0؛ build PASS (بموافقة المالك، شمل تعديلات CSS غير مكتملة لجلسة أخرى على الترويسة)؛ الفحص البصري NOT RUN.

## 2026-12-18 — الشريط الجانبي الأيمن قابل للتحجيم بالسحب

- **طلب المالك:** تكبير/تصغير عرض الشريط الجانبي بمقبض سحب يمين/يسار، بسلاسة عالية.
- **التنفيذ:** `components/ui/sidebar.tsx`: `SidebarResizeHandle` على الحافة الداخلية (يظهر خط رفيع عند المرور، في الوضع الموسّع فقط)؛ السحب يكتب `--sidebar-width` مباشرة على DOM مرة لكل إطار (`requestAnimationFrame`، بلا render) مع إيقاف انتقال العرض أثناء السحب (`data-resizing`)؛ الحدود 160–480px (ونصف الشاشة كحد أعلى)؛ النقر المزدوج/Enter يعيد الافتراضي 12rem؛ الأسهم ±16px؛ الحفظ في `localStorage` `sis.sidebar.width`؛ `--sis-sidebar-width` على الجذر و`app.css` (`--sis-admission-sidebar-rail`) يتبعه بدل 12rem الثابتة.
- **الاختبارات:** `types:check` 0؛ build PASS (بموافقة المالك)؛ فحص متصفح معزول (Vite مكوّن فقط + Chrome headless/CDP بسحب فأرة حقيقي، sis.test لم يُلمس) **21/21**: الحافة تتبع المؤشر 0px تأخير في كل إطار، الانتقال متوقف أثناء السحب ويعود بعده، الحدود 160/480، الحفظ بعد إعادة التحميل، الأسهم، النقر المزدوج، يختفي عند الطيّ، إطارات median 16.6ms / p95 17.2ms بلا إطار >50ms، بلا أخطاء console. صفحات التطبيق الحقيقية (بيانات + Inertia) NOT RUN.

## 2026-12-18 (جلسة `850f97b8`) — البطاقات التعريفية من «الأرقام التعريفية» (PD-035، بلا commit)

- **«ملف» في `/id-codes`:** `useIdCardsFileRibbon` (المصدر نفسه لصفحات المعلمين والطلاب والتسجيل) لكل تبويب: «طباعة البيانات» + زر البطاقات؛ الإعدادات بلا زر. الطلاب → `/students/cards?from=id-codes&…`، المعلمون → `/teachers/cards?from=id-codes&…` بفلاتر الصفحة؛ الصفحتان تعرفان `from=id-codes` (مسار الرجوع)، وبطاقات المعلمين تبدأ بفلاتر الفرع/الاختصاص/الصف/الشعبة من العنوان.
- **بطاقات المناصب والواجبات (جديد):** `GET /id-codes/duties/cards` (`IdCodesPageController::dutyCards`، صلاحية `viewIdCodes`، قراءة تبويب الواجبات نفسها حتى 1000) + `pages/id-codes/duty-cards.tsx` على `IdCardsPage`: الشريط (الكل، المستمرة، المنتهية، لها رقم، بلا رقم)، فلاتر (المنصب، حالة الواجب، الرقم التعريفي) بأعدادها، «حقول البطاقة» (المنصب، المدة، الرابط، الرقم)، عدد البطاقات في الصفحة، «ملف» › «طباعة البطاقات». نوع `IdCardsKind` و`idCards.duties` في `ar-id-cards.ts`.
- **الاختبارات:** قاعدة معزولة (حُذفت) `IdCodes|TeachersCodeLockDegree|PhaseUiTeachTeachersPage|StudentCards|TeacherCards` 25/25 (فحص صفحة بطاقات الواجبات أُضيف إلى اختبار الواجبات)؛ `types:check` 0؛ Pint نظيف؛ build 01:03 PASS؛ المتصفح NOT RUN.

## 2026-12-18 (جلسة `850f97b8`) — رقم المدرس من مصدر واحد مع «الأرقام التعريفية» (PD-034، بلا commit)

## 2026-12-18 (جلسة `244035b7`) — «ترويسة الصفحات»: ترويسة واحدة لكل صفحات المدرسة (PD-036، بلا commit)

- **طلب المالك:** ترويسة «سجل الدرجات» وإعداداتها وتحريرها وإخفاؤها في كل صفحات المشروع، بمصدر حقيقة واحد، مع optimization. إجاباته: ترويسة واحدة للمدرسة (لا لكل سنة)، الإخفاء لكل صفحة ولكل مستخدم، صلاحية جديدة.
- **قاعدة البيانات:** migration `2026_12_18_120000_create_organization_page_settings` (جدول `organization.page_settings`، FORCE RLS، لا حذف، تنقل آخر `register_heading` لكل مدرسة). blueprint محدّث.
- **الخادم:** `PageHeadingTemplate` (القواعد، نُقلت من الدرجات)، `SavePageHeadingCommand/Handler/Result`، `PageHeadingStorePort` + `EloquentPageHeadingStore` (scoped، memo، يتحمّل غياب الجدول قبل الـ migration)، `PageHeadingAuthorityPort` + `PermissionPageHeadingAuthority`، `PUT /organization/page-heading` (`PageHeadingController`، `SavePageHeadingRequest`)، `PermissionCatalog`: `organization.heading.manage` + `ONLY_PARENTS`. الـ prop المشترك `pageHeading` (once-prop بمفتاح `page-heading:{school}:{version}`، لا يُقرأ في التحميل الجزئي) + `pageHeadingCanEdit`. **أُزيل** مسار الدرجات القديم (`POST /exams/gradebook/heading`، `SaveRegisterHeading*`، `RegisterHeadingTemplate/Request`، prop `registerHeading`).
- **الواجهة:** `components/sis/page-heading/` (`template.ts`، `page-heading.tsx`: المزوّد والعرض وزر «الترويسة» في «تحرير» لكل الصفحات و`usePageHeadingValues`؛ `page-heading-editor.tsx` حزمة منفصلة 3.55KB gzip). التخطيط `app-sidebar-layout.tsx` يرسمها فوق الصفحة؛ الصفحات ذات الارتفاع الكامل تتقلّص تحتها (`sis-page-surface--locked`). حقل جديد `{الصفحة}`؛ الافتراضي عام (المدرسة، اسم الصفحة، السنة، والمكان حيث يُعرف). «سجل الدرجات» يمرّر قيمه فقط. الطباعة (`print-page-data.ts`، `grading-chrome.tsx`) تضعها فوق البيانات. `page-ribbon-context.tsx`: تحديث المجموعة في مكانها (لم تعد تقفز عند تغيّر زر).
- **الاختبارات:** قاعدة معزولة (حُذفت): `GradingSystemWebPostgreSqlTest|PermissionCatalog|PostgreSqlFoundationVerification|GradingRulesPostgreSqlTest|PersistentConnectionIsolation|SchoolBindingDedupe` **41/41**؛ اختبار الترويسة 90 تأكيداً (الصلاحية، القواعد، النسخ، once-prop، التحميل الجزئي، رفض الحذف). الـ migration على قاعدة معزولة: نسخ آخر ترويسة لكل مدرسة صحيح، الرجوع يرفض مع وجود بيانات، والفشل يتراجع كاملاً. `types:check` 0؛ `pint --test` للملفات الجديدة PASS (الملفات القديمة المعدّلة فشلها سابق)؛ `architecture:validate --fitness` كلها PASS عدا `security_architecture` (composer audit، سابق)؛ `feature-check Organization` PASS؛ build PASS. فحص حي معزول (`sis_e2e_head` + `php -S :8126` + Chrome): 4 صفحات بالترويسة، الإخفاء لصفحة واحدة يبقى بعد العودة، التحرير والحفظ ينعكسان على صفحة أخرى، بلا أخطاء console؛ القاعدة الحية لم تُكتب (الجدول غير موجود فيها). perf-probe على `sis` (قراءة): dashboard 19.6ms/13 استعلام، students 100.9ms/22، gradebook 102.5ms/47 (warm)؛ «قبل» NOT RUN (الكود كان قد طُبّق).
- **على `sis` (بموافقة المالك، 2026-12-18):** نسخة `D:\Projects\sis-db-backups\sis-before-page-heading-2026-12-18.dump` (`pg_dump -Fc`، 1.7MB، 205 جدول بيانات؛ الاسترجاع `pg_restore --clean -d sis <الملف>`)؛ الـ migration وحدها بـ `--path` (بنك الأسئلة `2026_10_27_100000` باقٍ Pending عمداً) — نُسخت ترويسة المدرسة 1 (v1)؛ `SecurityPermissionSeeder` أضاف `organization.heading.manage` فقط (تحقّق قبله) ومنحها grades_manager وschool_manager وsystem_admin؛ مُسحت ذاكرة صلاحيات حامليها؛ المستخدم 1: يحرّر = true.
- **الافتراضي مخفية + صفحات بلا ترويسة (طلب المالك):** الترويسة مخفية افتراضياً في كل صفحة، ويُظهرها المستخدم لصفحة بعينها من «الترويسة» › «إظهار الترويسة» (`localStorage` `sis.page-heading.shown`؛ المفتاح القديم `sis.page-heading.hidden` يُحذف). 18 صفحة بلا ترويسة ولا مجموعة «الترويسة» إطلاقاً (`NO_HEADING_PATHS` في `page-heading.tsx`، بالمسار دون الاستعلام): dashboard، admission، admission/follow-up، students/overview، enrollments/overview، organization/branches، organization/classes-sections، curriculum/curricula/overview، teachers/overview، exams، results، organization/rooms/overview، timetable، attendance/overview، leave/overview، committee، committee/inbox، users. `types:check` 0؛ فحص المطابقة (18 مسدودة، 6 صفحات أخرى مسموحة) PASS؛ build PASS؛ الفحص البصري NOT RUN.
- **الترويسة في الطباعة (طلب المالك):** `headingForPrint` في `print-page-data.ts` يستعمله «ملف» › «طباعة البيانات» (`printPageData`) و«طباعة» صفحات الدرجات (`grading-chrome.tsx` `printPage`): إن كانت الترويسة ظاهرة على الشاشة تُطبع فوق البيانات كاملة — بعرضها وارتفاعها على الشاشة (القاعدة `height:auto !important` للنسخة كانت تطوي صندوقها) ثم تُصغَّر كقطعة واحدة إلى عرض الورقة، ولا تنقسم بين صفحتين؛ المخفية لا تُطبع. فحص معزول (`sis_e2e_head`، حُذفت): 3 طباعات (الدرجات بزرّيه، الغرف) التُقطت من إطار الطباعة: الترويسة موجودة، بعرض الورقة 712/1040px، كل نصوصها داخل إطارها، وصورة الورقة سليمة. `types:check` 0؛ build PASS. طباعة المتصفح (Ctrl+P) لم تتغيّر.
- **Ctrl+P = «طباعة البيانات» (طلب المالك):** `printShortcut` في `print-page-data.ts`، مسجّل في `app-sidebar-layout.tsx` (كل الصفحات): Ctrl/⌘+P (بموضع المفتاح `KeyP`، يعمل بالتخطيط العربي) يمنع طباعة المتصفح ويستدعي `printPageData` — البيانات مع الترويسة إن كانت ظاهرة. أوامر الطباعة الخاصة بالصفحات (الجدول، النتيجة، البطاقات، المحضر) لم تتغيّر. `types:check` 0؛ build PASS؛ ESLint لم يعمل (إعداده يطلب ترحيلاً)؛ الفحص في المتصفح NOT RUN.
- **موضع المجموعة (طلب المالك):** «الترويسة» في وسط تبويب «تحرير» (`PageRibbonGroup.center`، يرتّبها `TitleBarRibbon` في منتصف مجموعات التبويب). `types:check` 0؛ build PASS؛ الفحص البصري لهذا الموضع NOT RUN.
- **انتبه:** إن كانت المدرسة قد حفظت ترويسة «سجل الدرجات» فهي التي ستظهر في كل الصفحات (بنصّها «سجل درجات الطلبة» إن وُجد) — يُستبدل بالحقل `{الصفحة}` من «تحرير الترويسة».

- **السبب:** زرّا صفحة المعلمين كانا يكتبان `employee_code` مباشرة دون السجل، فتعرض «الأرقام التعريفية» الرقم الصادر القديم وصفحة المعلمين الجديد، ولا يتبع حساب المدرس (`staff_code`).
- **التنفيذ:** `IdCodeIssuer` + `assignGiven()` (رقم معطى: ينهي الفعّال «مستبدَلاً»، يسجّل الجديد بصلاحية الفئة، يكتب الملف والحساب؛ بلا فئة فعّالة: ينهي الفعّال ويكتب الملف)، و`draw()`/`activeCategory()`/`codeTaken()` عامة. `ChangeTeacherEmployeeCodeHandler` يمرّ عليه ويرفض رقماً أُعطي من قبل؛ `AssignTeacherNewCodeHandler` يسحب بحرف الفئة. الأمران يحملان `actorId`/`academicYearId` من المتحكمين.
- **الاختبارات:** قاعدة معزولة (حُذفت): `IdCodes|Phase84ChangeTeacherEmployeeCode|TeachersCodeLockDegree|PhaseUiTeachTeachersPage|Phase8TeachersHttpApi` 31/31 (منها `the_teachers_page_code_buttons_go_through_the_registry`)؛ `architecture:validate --fitness` PASS عدا SEC-DEP-001 السابق؛ Pint نظيف للملفات الجديدة؛ `sis` قراءة فقط: 22 رقماً فعّالاً للمدرسين، 0 اختلاف.

## 2026-12-17 (جلسة `850f97b8`) — «الأرقام التعريفية»: فلاتر وأعمدة الفرع والاختصاص والصف والشعبة (بلا commit)

- **طلب المالك:** في `/id-codes` (الطلاب والمدرسون) عمود جانبي أيمن بفلاتر الفرع/الاختصاص/الصف/الشعبة مع إظهار الأعمدة وإخفائها، والحقول نفسها أعمدة في الجدول.
- **الخادم:** `holders()` يأخذ `placement` (السنة + معرّفات الفلاتر) ويعيد `branch_name`/`department_name`/`class_name`/`section_name`. الطالب: تسجيله الفعّال في السنة (الفرع/الاختصاص من التسجيل أو من الطالب). المدرس: إسناداته الفعّالة في السنة، يُعرض إن طابق إسناد واحد كل الفلاتر، والأعمدة قيم مميّزة مجمّعة. حرف الشعبة يظهر فقط لصف بأكثر من شعبة (PD-029). الواجبات والإعدادات بلا تغيير. المتحكم يرسل `filterOptions` من `listFilterOptions` (للطلاب والمدرسين فقط).
- **الواجهة:** نفس سلوك فلاتر «التسجيل» («الأول» = كل صفوف المرحلة؛ الشعبة داخل الصفوف المختارة)، زر «إلغاء التصفية» في العمود الجانبي، و«إظهار الأعمدة» يلتقط الأعمدة الجديدة تلقائياً؛ مفتاح عرض الأعمدة المحفوظ `v2`.
- **الملفات:** `GetIdCodesWorkspaceQuery/Handler.php`، `IdCodeReadRepositoryInterface.php`، `PostgresIdCodeReadRepository.php`، `IdCodesPageController.php`، `resources/js/pages/id-codes/index.tsx`، `IdCodesPostgreSqlTest.php` (اختبار جديد).
- **الاختبارات:** `IdCodesPostgreSqlTest` على قاعدة معزولة (حُذفت) 11/11؛ قراءة فقط على `sis`: كهرباء 143، كهرباء+الثاني 41، ميكانيك الأول B 34، الصناعي 654، مدرسو الأمن السبراني 18 — مطابقة؛ `types:check` 0؛ Pint نظيف للملفات المعدَّلة؛ build 19:04 PASS؛ المتصفح NOT RUN.

## 2026-12-17 (جلسة `850f97b8`) — تصفية «الصف» وإسناده مع صفوف لكل اختصاص (بلا commit)

- **السبب:** بعد إضافة صفوف الفرع الصناعي صار لكل اختصاص «الأول/الثاني/الثالث» خاصّ به، و`resolveSisClassId` يعيد أول صف بالاسم في المدرسة (الأمن السبراني) — فرغت قائمة `/enrollments` عند اختيار اختصاص صناعي مع صف.
- **التصفية (`/enrollments` العمود الجانبي والشريط، و«المناهج»):** الصف = كل صفوف المرحلة (`resolveSisClassIds`، `sisClassFilterKey`)، والخادم يقاطعها مع الفرع/الاختصاص.
- **الإسناد (وضع التعديل الجماعي والتسليم):** الصف يُحدَّد داخل اختصاص الطلاب المحددين/المختار (`resolveSisClassIdInDepartment`)؛ الشعبة داخل صف الطلاب المحددين نفسه؛ تحديد مختلط → تنبيه بدل التخمين؛ تغيير الاختصاص في التسليم يُفرغ الصف والشعبة. الخادم يرسل `branch_id`/`department_id` لكل صف في `listFilterOptions` (إضافة فقط).
- **الملفات:** `sis-class-section-options.ts`، `enrollment-list.tsx`، `enrollment-types.ts`، `curriculum-workspace.tsx`، `ar.ts` (3 رسائل)، `EloquentEnrollmentReadRepository.php`، `EnrollmentReadRepositoryInterface.php` (docblock؛ تنبيه Pint `phpdoc_align` سابق).
- **الاختبارات:** `types:check` 0؛ PostgreSQL على قاعدة معزولة (حُذفت) `EnrollmentUiTest|PhaseUiCurCurriculumPage|CurriculumScopeTeachers|EnrollStudentApi|UpdateEnrollmentApi` 14/14؛ build 17:06 PASS؛ المتصفح NOT RUN.

## 2026-12-17 (جلسة `850f97b8`) — استيراد 654 طالباً للفرع الصناعي إلى `sis` (PD-033، لا تغيير في الكود)

- **المصدر:** 5 ملفات xlsx في `docs/خاص بالمدرسة/` (الإعلام، التكييف، الكهرباء، المعادن، الميكانيك)، 16 ورقة، 654 اسماً بلا تكرار، 27 «انتساب».
- **الطريقة:** نسخة قبلها `D:\Projects\sis-db-backups\sis-before-industrial-students-2026-12-17.dump` (1.58MB، 205 جدول بيانات)؛ تمرين كامل على `sis_import_rehearsal` (حُذفت) مع إعادة تشغيل ثانية = 0 جديد (idempotent)؛ ثم `sis` عبر `CreateStudent` + `EnrollStudent` بمفاتيح idempotency ثابتة وتخطي من هو مسجّل بالاسم نفسه في الصف نفسه. تقسيم الاسم: «عبد/ابو/ذو + التالي» و«اسم + الـ…» (مثل «زين العابدين») اسم واحد، ثم الاسم/الأب/الجد/الباقي لقب؛ `full_name` مطابق للقائمة حرفياً.
- **النتيجة على `sis` (تحقق آلي مقابل الملفات):** 654/654، 0 مفقود، 0 اختلاف (الاسم وأجزاؤه، الفرع/الاختصاص/المرحلة على الطالب والتسجيل، الشعبة، الجنس، التاريخ، الملاحظة)؛ الطلاب 782؛ الرموز `STU-000129..STU-000782` بلا تكرار؛ تسجيلات الأمن السبراني الـ128 كما هي. الأعداد: كهرباء 46/41/56، معادن 53/34/25، ميكانيك 33+34/31/29، إعلام 47/30/45، تكييف 55/55/40.
- **تنبيه متوقع:** `no_curriculum_for_placement` للـ654 (لا منهج للاختصاصات الصناعية بعد). المتصفح: NOT RUN.

## 2026-12-17 (جلسة `7dcd85cf`) — PP-021 (ADR-027) و PP-022 (كلفة PHP) و PP-023 مخطَّط (بلا commit)

- PP-022: `scripts/perf-probe.php` خيار `PROBE_PROPS=1` (كلفة كل خاصية عبر إعادة تحميل جزئي بـ `X-Inertia-Partial-Data`؛ الفروق لكل خاصية ضمن الضجيج، أما الخط الأساسي فثابت: الطلاب 40 من 62 ms، الدرجات 62 من 61 ms و44 من 48 استعلاماً ⇒ المتحكمات تحسب مسبقاً). الوسطاء بالإعدادات المستهدفة (نسخة `sis-load`): 7 استعلامات/~3 ms. `OpsWorkspaceBootstrap::isNeeded`: `exists()` بدل `count()`؛ `HandleInertiaRequests`: `opsBootstrap` كسولة. اختبارات: `OpsWorkflowPagesSmoke|NoAcademicYearPages|AcademicYearsPage` 8/8 (قاعدة معزولة). `HandleInertiaRequests.php` كان يفشل pint قبل التعديل (دين سابق، لم يُعَد تنسيقه).
- PP-021: **ADR-027** (بيئة الإنتاج: فصل القاعدة، PHP-FPM متعدد العمّال، Redis، إعدادات PostgreSQL وPHP، حجوم ابتدائية) + سطره في `adr/README.md` (الفهرس ينقصه ADR-023..026 — دين سابق).
- PP-023: مخطَّط كوحدة مستقلة (انظر PROJECT-DECISIONS).

## 2026-12-17 (جلسة `7dcd85cf`) — اختبار الضغط الأول (Run 1) + إصلاحات أدواته (بلا commit)

- PP-017: OPcache في `php84/php.ini` (256 MB، 32 MB نصوص، 32531 ملفاً؛ `validate_timestamps` كما هو)، Herd أُعيد تشغيله. PP-018: إعدادات PostgreSQL قُرئت (افتراضية).
- PP-019: `D:\Projects\sis-load` (worktree) + موقع Herd `sis-load.test` على `sis_e2e_load`، `optimize` فيه فقط.
- **خلل مُصلَح في `sis:qa-scale`:** طلب سعة صف 750 > الحد 500 (`EnrollmentStructureGuard::MAX_CAPACITY`) فرُفض التغيير كله وبقي الصف 120 ⇒ 1,841 طالباً بلا شعبة. الآن: السعة تُقصّ عند 500 مع تنبيه، خيار `--sections-per-class` ينشئ الشعب عبر `CreateSectionHandler`، والطلاب يدخلون أي شعبة فعّالة من صفهم وقسمهم. بعده: 1,280 مسجَّلاً و1,280 مُدرجاً، 0 بلا شعبة. `QaScaleCommandTest` 2/2.
- **خلل في السيناريو لا في النظام:** أول تشغيل فشل 28% = 403 صحيحة (حسابات بلا صلاحيات بعض الصفحات) ⇒ `make-sessions.php`: `LOAD_USERS` + دعم جلسات الملفات؛ `authenticated-pages.js`: `RESOLVE` لاسم موقع Herd.
- النتائج (load-test-results.md): 10 مستخدمين P95 406 ms ✅؛ 25 → 2.98 ث، 50 → 7.4 ث، 100 → 11.6 ث ❌؛ 0 أخطاء حتى 100؛ السقف ~7 طلبات/ث (معالج 4 خيوط) ⇒ PP-021..PP-023.

## 2026-12-17 (جلسة `7dcd85cf`) — مراجعة إعدادات التشغيل + أدوات اختبار الضغط (بلا commit)

- `.env`: لم يُعدَّل بعد (Debug مفعّل، الكاش والجلسات في القاعدة) ⇒ `optimize` مؤجَّل (كان سيثبّت القيم الحالية).
- OPcache/عمليات PHP/PostgreSQL: انظر PP-017..PP-018 (قراءة إعدادات PostgreSQL المباشرة رُفضت؛ `db:show`: 18.2، 10.75 MB، 14 اتصالاً).
- **خلل مُصلَح في `scripts/perf-probe.php`:** Inertia 3 يضع الصفحة في `<script data-page="app" type="application/json">` لا في سمة ⇒ لم يُلتقط الإصدار وكانت مرحلة «inertia» تحميلاً كاملاً للصفحة. كل أرقام «inertia» السابقة في هذا السجل = **تحميل كامل** (أثقل قليلاً من زيارة داخل التطبيق؛ المقارنات قبل/بعد تبقى صحيحة). الآن تُعلَّم الزيارة غير الحقيقية `FULL!`. بعد الإصلاح: الطلاب 47.6→37.3 KB، الدرجات 24→13.6 KB لكل زيارة.
- أدوات جديدة: `tests/load/make-sessions.php` (جلسات لكل مستخدم افتراضي، يرفض غير `sis_e2e*`) و`tests/load/authenticated-pages.js` (k6: زيارات Inertia مسجّلة لثماني صفحات، عتبات من PERFORMANCE-BUDGET). خلل الاستخراج نفسه أُصلح فيه. تجربة دخان: 2 مستخدمين 20 ث على `sis_e2e_load` + `php -S`: 33 طلباً، 0 فشل، كل الفحوص نجحت. `.gitignore`: `/tests/load/sessions*.json`.
- `sis:qa-scale`: 1,000 طالب + 50 مدرساً في 158 ث؛ 880 طالباً بلا شعبة **ليس خللاً** (المقاعد 322 — الخيار `--section-capacity` موثّق). القاعدتان المؤقتتان حُذفتا.

## 2026-12-17 (جلسة `7dcd85cf`) — فحص الصفحات في المتصفح + قياس PP-015

- commit `7c341636` (PP-014/016) مرفوع إلى `origin/V2` بطلب المالك.
- `.env` (PP-010/011): رُفض التعديل مرتين من نظام الصلاحيات — يجريه المالك.
- فحص حي: قاعدة مؤقتة `sis_e2e_speed` (migrate + `sis:e2e-seed`) + `php -S 127.0.0.1:8124` (SAPI `cli-server` ⇒ الاتصال الدائم فعّال فعلاً) + Chrome بلا رأس عبر CDP بجلسة مصنوعة: 15 صفحة (`/dashboard`، `/students`، `/teachers`، `/teachers/cards`، `/students/cards`، `/enrollments`، `/id-codes`، `/attendance`، `/leave`، `/exams/gradebook`، `/exams/results`، `/exams/schemes`، `/timetable`، `/curriculum`، `/results`) — كلها حُمّلت، 0 أخطاء JavaScript، بلا تحويل للدخول. لقطتا شاشة رُوجعتا (البطاقات: الأعمدة ثابتة وشريط الصفحات أسفل؛ سجل الدرجات فارغ لأن بيانات الاختبار بلا مخططات). القاعدة حُذفت والخادم أُوقف وملفات الجلسة حُذفت.
- PP-015: قياس A/B (انظر PROJECT-DECISIONS) — لم يُنفَّذ، التوصية لا.

## 2026-12-17 (جلسة `7dcd85cf`) — PP-014 اتصالات دائمة، PP-016 ربط المدرسة، قياس PP-015 (بلا commit)

- PP-014: `app/Infrastructure/Database/ResettingPostgresConnector.php` + `config/database.php` (`persistent` = `DB_PERSISTENT`، الافتراضي `web`) + ربط `db.connector.pgsql` في `AppServiceProvider`. القياس (اتصال جديد لكل طلب كما في الخادم): الطلاب 141–460 → 46–49 ms، الدرجات 160–173 → 62–83، الجدول 183–188 → 84.
- PP-016: `app/Infrastructure/Database/SisPostgresConnection.php` (`Connection::resolverFor('pgsql')`): الجدول 79 → 55 استعلاماً.
- PP-015: قياس في Chrome بلا رأس (انظر PROJECT-DECISIONS) — لم يُغيَّر CSS.
- الاختبارات: جديدة `PersistentConnectionIsolationPostgreSqlTest` (2) و`SchoolBindingDedupePostgreSqlTest` (6) — 8/8، واختبار العزل يفشل فعلاً عند تعطيل المسح؛ المجموعة الكاملة 930: 872 نجاح، الفشل نفسه (58 سابقة)؛ `architecture:validate --fitness`: FAIL في SEC-DEP-001 فقط (سابق) بعد استبدال `exec()` بـ `query()` (SEC-STATIC-002)؛ pint نظيف.

## 2026-12-17 (جلسة `7dcd85cf`) — سرعة الصفحات: البنود 1–4 من بقية PP-013 (بلا commit)

- (1) `/leave`: الاستعلامات الخمسة ليست تكراراً بل قراءات مختلفة؛ كلفتها في **التخطيط** (ربطا `users` مرتين: 1.7 ms مقابل 0.45 ms). `EloquentLeaveReadRepository::base/joined($withActors)`: اللوحة والأيام القادمة والتقويم والعدّادات والتقرير بلا ربطي المنشئ/المقرِّر (الاسمان null — لا تعرضهما هذه الواجهات؛ التفاصيل والقائمة كما كانت). `/leave` ~105 → ~60 ms.
- (2) `PermissionCatalogGradingAuthority`: يعيد استعمال المستخدم المسجَّل بدل قراءة `users` 3–4 مرات (الدرجات 51→48 استعلاماً). ذاكرة السنة الدراسية صارت لطلبات HTTP الموجَّهة فقط (طلب العامل الوهمي يعيش عبر المهام). `set_config` المتكرر (~40 مستودعاً) → PP-016.
- (3) الترجمة: مقيس — تحميل الحزمة في V8 22–39 ms **مرة واحدة** عند فتح النظام (لا عند التنقل)؛ `JSON.parse` يوفّر 6–8 ms؛ التقسيم يغيّر 202 ملفاً لمكسب ≤ 25 ms مرة واحدة → لم يُنفَّذ (القاعدة: لا تحسين لرقم بلا أثر مقيس).
- (4) `app.css`: مقيس في Chrome بلا رأس (صفحة 300 صف): الحجم ليس المشكلة بل 234 `:has()` — تضاعف كلفة إضافة عنصر (6.7–12.5 → 3.2–6.8 ms بدونها) → PP-015 (يحتاج تحقق بصري). اكتشاف أكبر: الاتصال الجديد لكل طلب 80–250 ms → PP-014.
- الاختبارات: المجموعة الكاملة 922: 864 والفشل نفسه (58 سابقة، لا جديد)؛ pint نظيف.

## 2026-12-17 (جلسة `7dcd85cf`) — سرعة الصفحات: قياس، ذاكرة الصلاحيات، القاعدة `18-page-speed.mdc` (بلا commit)

- القياس (`scripts/perf-probe.php`، قراءة فقط في معاملة تُلغى، على `sis`، زيارة Inertia دافئة): كل طلب يدفع ~17 استعلاماً ثابتاً (الجلسة والكاش في PostgreSQL، السنة الدراسية 3–5 مرات)؛ الصفحات الثقيلة كانت تقرأ صلاحيات المستخدم من الكاش 26–35 مرة/طلب (استعلام لكل `can()`). الحزمة الأولى: JS 318 KB مضغوط (الترجمة 111 KB منها)، CSS 89 KB.
- ذاكرة الصلاحيات لكل طلب (`DatabaseAuthorizationService`، مسح عبر أحداث `KeyWritten`/`KeyForgotten`/`CacheFlushed`/`JobProcessing` في `SecurityServiceProvider`): الدرجات 105→68 ms (87→53 استعلاماً)، الحضور 75→51 (66→38)، الإجازات 126→85 (74→42)، المخططات 112→80 (96→71)، الجدول 94→79 (94→81)، الطلاب 53→44؛ حجم الردود لم يتغير. PP-009 ينتظر موافقة المالك.
- القاعدة المرجعية `.cursor/rules/18-page-speed.mdc` (ميزانيات بالمللي ثانية + قواعد الخادم والتنقل والنوافذ والكتابة والملفات) مع إشارات في `AGENTS.md` و`CLAUDE.md`.
- الاختبارات: المجموعة الكاملة 922: 864 نجاح، 58 فشل/خطأ سابقة (مطابقة لتشغيل الفئات نفسها على كود HEAD)؛ pint نظيف. build: غير لازم (لا تغيير واجهة).
- **بعد موافقة المالك على PP-009..PP-013:** السنة الدراسية تُحسم مرة لكل طلب (`AcademicYearContextResolver`، ذاكرة على الطلب؛ منطق الحسم بلا تغيير)؛ `/leave`: قراءة واحدة للإجازات المعتمدة في الأيام السبعة القادمة (`awayBetween`) بدل قراءة لكل يوم؛ التحميل المسبق عند المرور في `SystemRail` و«الإجازات» و«الحضور» (`railPrefetch`) — وسجل التدقيق يسجّله موسوماً `prefetch: true`؛ `phpunit*.xml` تثبّت مسارات كاش غير موجودة كي لا تقرأ الاختبارات كاش الإعدادات الحي. الاستعلامات بعدها: الرئيسية 17→13، التسجيل 33→23، الطلاب 33→22، الحضور 66→35، الإجازات 74→35، الدرجات 87→51، المخططات 96→69، الجدول 94→79.
- `.env` (PP-010/011): ممنوع على Claude — ينتظر المالك؛ التجربة الجافة لـ config/route/event cache نجحت في `storage/framework/` وحُذفت.
- الاختبارات: المجموعة الكاملة ثانيةً 922: 864 نجاح والفشل نفسه (58 سابقة، لا جديد ولا مُصلَح)؛ `LeaveDashboardUncoveredUpcomingTest` 2/2؛ `AttendanceAuthorizationTest` على PostgreSQL 7/7؛ pint نظيف؛ tsc بلا أخطاء في الملفات المعدّلة؛ build PASS.

## 2026-12-17 (جلسة `7dcd85cf`) — «الأرقام التعريفية»: «لمن لا يملك رقماً» بلا الأرقام القديمة؛ نافذة «السجل»؛ تمرير البطاقات وحدها

- **commit `f4a7c7a8`** مرفوع إلى `origin/V2` بطلب المالك (8 ملفات؛ خارجه: `page-error-context.tsx`، `.cursor/image.png`، `docs/feasibility/`، ملف xlsx).
- «لمن لا يملك رقماً» (طلب المالك): لمن ليس له أي رقم فقط — لا رقم صادر من السجل يوماً ولا رقم قديم في `student_code`/`employee_code`؛ الأرقام القديمة تبقى كما هي (يطابق PD-028؛ كان الكود يستبدلها). الاستبدال عبر «للمحددين». أثر: كل طالب له `student_code` (NOT NULL)، فالزر لا يولّد للطلاب شيئاً. `PostgresIdCodeRepository::holderIds` + نص التوضيح.
- نافذة «سجل الأرقام التعريفية»: عرض `min(92vw, 44rem)`، ارتفاع حسب المحتوى ≤ 75vh، في الوسط؛ الجدول يتمرّر داخلها (`data-allow-x-scroll` يمنع توسيع النافذة).
- عمود «القاعدة» (مطابق / قديم) حُذف من قائمة `/id-codes` بطلب المالك.
- `/teachers/cards` و`/students/cards`: العمود الأيمن والشريط الأيسر ثابتان؛ عمود البطاقات وحده يتمرّر بتنعيم «نظام الدرجات» (`useSmoothWindowScroll`)؛ شريط الصفحات ملتصق بأسفله؛ صفحة جديدة تبدأ من الأعلى. CSS فقط على الشاشات > 900px.
- الاختبارات: `IdCodesPostgreSqlTest` 10/10 (قاعدة معزولة `sis_test_idc7dcd` حُذفت؛ حالة جديدة للمدرسين؛ حالة الطابور صارت «للجميع» لأن طلابها كلهم لهم أرقام)؛ pint نظيف؛ tsc بلا أخطاء في الملفات المعدّلة؛ build: PASS (آخره 2026-12-17 ~00:15) بطلب المالك؛ المتصفح الحي: NOT RUN.

## 2026-12-15/16 (جلسة `000ba450`) — «البطاقات التعريفية» للمعلمين والطلاب، و«إلغاء التصفية» في العمود الأيمن

- **commit `0e962770`** مرفوع إلى `origin/V2` بطلب المالك (24 ملفاً؛ خارجه: `page-error-context.tsx`، `.cursor/image.png`، `docs/feasibility/`، ملفا xlsx).
- «ملف» في «المعلمون» و«الطلاب» و«التسجيل»: «طباعة البيانات» + «البطاقات التعريفية للمعلمين/للطلاب» بمسافة واضحة بينهما؛ تفتح `/teachers/cards` و`/students/cards` داخل التطبيق (من «التسجيل» مع `from=enrollments` والصف/الشعبة المختارة).
- بطاقة المعلم (على نموذج cyber_security `/admin/teachers/print`، قراءة فقط منه): الاسم واللقب، الشهادة، الاختصاص (تخصص الشهادة)، المنصب، ولكل مادة: نوعها من صفحة المادة (أساسي/اختصاص/نظري/عملي (تطبيقي) — الجزء المسند إن وُجد وإلا أنواع المادة)، الصف، الشعب، الساعات؛ ثم «رابط المدرسين» (`exams.transcript.sheet`) والرقم التعريفي في إطار متقطع للقص. بطاقة الطالب: الاسم، الصف، الشعبة، الفرع، الاختصاص، «رابط الطلاب» (`/login`)، الرقم التعريفي.
- الصفحة: `PageSystemShell` (التصفية يميناً، العروض يساراً، التمرير الناعم). المعلمون: 13 فلتراً مع الأعداد (الفرع، الاختصاص، الصف، الشعبة، المادة، نوع المادة، التخصص، الشهادة، اللقب، المنصب، نوع التعيين، الحالة، الرقم) — في المتصفح (≤500). الطلاب: الفرع، الاختصاص، الصف، الشعبة + عروض (الكل/ذكور/إناث/له رقم/بلا رقم) مع الأعداد — على الخادم. «حقول البطاقة» (الترويسة، الشعار، اسم المدرسة، العنوان، العدد، ترويسة البطاقة وشعارها وسنتها وعنوانها، وكل سطر) محفوظة في المتصفح. ترقيم صفحات دائم، «تلقائي (حسب الشاشة)» افتراضياً أو 8/12/24/48/96.
- الطباعة من «ملف» › «طباعة البطاقات» فقط: الصفحة المعروضة، A4 طولي، هامش 10 مم، عمودان، أكبر عدد يتسع، بلا شريط تمرير (`printSheet` يقبل `pageCss`/`bodyClass` اختيارياً).
- الخادم: `TeacherPageController::cards` (يقرأ `GetTeacherRosterHandler`؛ الإسنادات صارت تحمل `subject_types` من `curriculum.subject_types`)؛ `StudentPageController::cards` + `GetStudentCardsQuery/Handler` + `StudentCardReadInterface` + `EloquentStudentCardReadRepository` (RLS، أعمدة صريحة، استعلامان، حد 120/صفحة). تسجيل `TeacherDataAccess`/`StudentDataAccess` عند الفتح.
- «إلغاء التصفية»: `SystemSidePanel`/`PageSystemShell` يقبلان `clear` (زر بالاسم دائم، باهت بلا تصفية) — مفعّل في قوائم «المعلمون» و«الطلاب» و«التسجيل» وصفحتي البطاقات؛ بقية الصفحات بلا تغيير.
- الاختبارات: `IdCardsPagesPostgreSqlTest` 5/5 + `TeachersCodeLockDegree|PhaseUiTeachTeachersPage|StudentPage` = 18/18 (قاعدة معزولة `sis_test_idcards` حُذفت)؛ `types:check` 0؛ pint نظيف للملفات الجديدة؛ `architecture:validate --fitness` FAIL في SEC-DEP-001 فقط (سابق، `setasign/fpdi`)؛ build: PASS (آخره 2026-12-16 ~00:30)؛ المتصفح الحي والطباعة الفعلية: NOT RUN.

## 2026-12-15 — «الأرقام التعريفية»: ترقيم الصفحات، «أخرى»، «إضافة منصب»

- `IdCodesPageController`: يقبل `per_page` (5–100، الافتراضي 25 بدل 50 الثابتة). `id-codes/index.tsx`: الصفوف تملأ ارتفاع الشاشة وترقيم الصفحات ظاهر دائمًا (نفس آلية «القاعات» و«الطلاب»: `useFitTablePageSize` + `useDebouncedFitPageSync`).
- `id-code-dialogs.tsx`، `ar-id-codes.ts`: «إضافة فئة» › «الفئة لـ» فيها «أخرى» — فئة تسمّيها المدرسة وتُحفظ كنوع المناصب (3)، بلا تغيير في الخادم (اختيار المالك «مثل المناصب»). «اختيار منصب شائع» فيه «أخرى» (يُفرغ الاسم لكتابته). «إضافة واجب» صار «إضافة منصب»، وفي قائمة المنصب «أخرى — منصب جديد…» يفتح نافذة منصب جديد ثم يعود باختياره مع حفظ ما كُتب.
- الاختبارات: `IdCodesPostgreSqlTest` 9/9 (قاعدة معزولة `sis_test_idc` حُذفت بعدها)؛ `types:check` 0؛ pint نظيف للمتحكم؛ build: PASS بطلب المالك 2026-12-15 22:40 (نسخة السابق `build-before-id-codes-paging` في مجلد الجلسة)؛ المتصفح: NOT RUN.

## 2026-12-15 (جلسة `22f33e90`) — «المعلمون»: «التصفية» لكل الفئات

- `teachers/index.tsx`: عمود «التصفية» (الأيمن) بطاقة لكل فئة من الجدول، اختيار متعدد وبجانب كل خيار عدد المعلمين: السنة، الحالة، نوع التعيين، الشهادة، التخصص، اللقب العلمي، الصف / المنصب، الفرع، الاختصاص، المادة، الرقم التعريفي (له / بلا). «بلا قيمة» يظهر حين يوجد معلم بلا قيمة. الشريط «الرئيسية» يبقى على السنة والتخصص والفرع والاختصاص والمادة؛ «مسح التصفية» يمسح الكل. العمود الداكن (الكل / نشط / أنواع التعيين) بلا تغيير.
- `grading-chrome.tsx` (`SPEC_LOOK`): أيقونة ولون للبطاقات الجديدة. `ar.ts`: أربع تسميات. اختيار المالك «تصفية لكل الفئات».
- الاختبارات: `types:check` 0؛ build: PASS (نسخة السابق `build-before-teacher-filters`)؛ واجهة فقط بلا اختبار خادم؛ المتصفح: NOT RUN.

## 2026-12-15 (جلسة `22f33e90`) — «المعلمون» من ملف «معلومات المدرسين.xlsx» (PD-032)

- migration `2026_12_15_100000_teacher_personal_details_and_school_roles` (مطبّقة على `sis` بـ`--path` بعد النسخة `D:\Projects\sis-db-backups\sis-before-teachers-sheet-2026-12-15.dump`): `teachers.teachers` + `birth_date`، `home_address`، `phone`، `notes`؛ `employee_code` اختياري؛ `degree` 1–8 (7 ابتدائية، 8 متوسطة)؛ `teacher_schools` + `position_title`، `assigned_subjects_text`، `employment_type` 1–6 (6 أجر يومي). blueprint محدّث.
- الكود: `TeacherDegree`، `TeacherEmploymentType`، قواعد التحقق، `EloquentTeacherRosterReadRepository`، `teachers/index.tsx` (أعمدة المواليد، عنوان السكن، رقم الهاتف، تاريخ المباشرة، الملاحظات؛ «الصف الذي يدرس به / المنصب الموكل اليه»؛ العدد من المواد المرتبطة وإلا المكتوبة، فارغ للمنصب الإداري)، `ar.ts`.
- البيانات (سكربت مؤقت `import_teachers.php` في scratchpad، تمرين على `sis_rehearsal_teachers` أولاً): 110 صفاً ← 87 موجوداً (مطابقة الاسم والأب والجد، و5 بتهجئة مختلفة أكّدها المالك) أُكملت حقولهم الفارغة فقط، و23 جديداً **بلا رقم تعريفي**. أسماء وأرقام الـ91 السابقين لم تتغير (مقارنة قبل/بعد). الهاتف: أُضيف 0 أوله للأرقام العشرية التي تبدأ بـ7؛ تاريخان مكتوبان شهر/يوم قُرئا كذلك (الصفان 7 و65).
- الاختبارات: `--filter "Teacher|IdCodes"` 114/118 — الأربعة الفاشلة من `GradeEntrySheetPostgreSqlTest` في الخط الأساسي؛ الجديد `a_teacher_from_the_staff_sheet_shows_without_a_code_with_his_details_and_post` PASS؛ `types:check` 0؛ pint نظيف. `architecture:validate --fitness`: **FAIL** في SEC-DEP-001 فقط (تنبيه أمني جديد على `setasign/fpdi` ≤2.6.10 منشور 2026-12-08، لا علاقة له بهذا التغيير). build: PASS. المتصفح: NOT RUN.

## 2026-12-15 — دراسة الجدوى، الإصدار الثاني (وثيقة فقط)

- `docs/feasibility/SIS-Feasibility-Study-v2.docx` (جديد، غير متتبَّع): إعادة كتابة دراسة الجدوى (12 صفحة سابقًا) بـ24 فصلًا وملاحق، مبنية على مراجعة المستودع (33 سياقًا، كتالوج الصلاحيات و9 أدوار، 201 migration، 507 ملف اختبار، 26 ADR، نموذج السعة 45K) ومصفوفة إنجاز فعلية (منفذ / خلفي فقط / مخطط).
- لا تغيير في الكود ولا في قاعدة البيانات. فحص الملف: XML سليم وترتيب العناصر 0 مخالفات؛ العرض في Word وفحص XSD `NOT RUN` (أداتا Word COM وتثبيت الحزم رُفضتا من نظام الصلاحيات). المولّد في scratchpad الجلسة، غير محفوظ في المستودع.

## 2026-12-14 (جلسة `22f33e90`) — مدير النظام يرسل كشف الدرجات ويعتمده بنفسه (PD-031)

- الاستثناء من «العينين الاثنتين» لدور `system_admin` وحده، معلَّم في الكشف ومحمي بقيد قاعدة البيانات؛ migration مطبّقة على `sis` بعد نسخة. التفاصيل: `docs/examis/EXAMIS-CHANGELOG.md` 112، T-0248.

## 2026-12-14 (جلسة `22f33e90`) — درجات «الشهر الاول» من نسخة cyber_security إلى سجل الدرجات (EXAMIS 111)

- 1325 درجة عبر `GradebookService` إلى المخطط 1 / البند 12 «الشهر الاول»، بعد النسخة `sis-before-month1-marks-2026-12-14.dump` وتمرين على قاعدة معزولة (حُذفت): 0 أخطاء، 0 فروق. لا تغيير في الكود. التفاصيل: `docs/examis/EXAMIS-CHANGELOG.md` 111، T-0247.

## 2026-12-14 (جلسة `22f33e90`) — استيراد المدرسين والطلاب والمناهج من cyber_security إلى `sis` (PD-030)

- **المصدر:** قاعدة cyber_security **المحلية** (لا الموقع `admin.mahani-iq.com` — لم يُفتح ولم يُستعلم)، بقراءة فقط (`SET TRANSACTION READ ONLY`) عبر تطبيقه نفسه بـ PHP 8.5 لفك تشفير الأرقام التعريفية؛ النسخة المحلية تطابق أعداد نسخة الموقع ليوم 2026-12-13 (128 طالبًا، 91 مدرسًا، 32 مادة، 34 ربطًا) لكنها **بلا درجات** (الموقع: 1,325).
- **إلى `sis` (بطلب المالك):** نسخة قبلها `D:\Projects\sis-db-backups\sis-before-cs-import-2026-12-14.dump` (1.50MB، 205 جدول بيانات)؛ تمرين كامل أولًا على نسخة مؤقتة `sis_import_rehearsal` (حُذفت). الاستيراد عبر معالجات SIS نفسها (`RegisterTeacher`، `CreateStudent`، `EnrollStudent`، `CreateCurriculumWithTeachers`)، بمفاتيح idempotency ثابتة وتخطي الموجود.
- **النتيجة:** 91 مدرسًا بأرقامهم التعريفية (T…) واختصاصهم؛ 128 طالبًا بأرقامهم، ذكور، تاريخ ميلاد مؤقت 2008-01-01 مع ملاحظة «غير متوفر من المصدر» (اختيار المالك)، والطالبان «external» بملاحظة؛ التسجيل: الأول 55 (شعبة واحدة)، الثاني A 36 و B 37، فرع الحاسوب وتقنيات المعلومات / الأمن السبراني؛ منهجان (12 و11 مادة، مطابقة الـ23 مادة بالاسم المطبَّع مع المواد الموجودة، بلا ساعات على المنهج — اختيار المالك؛ ساعات المواد أدخلها المالك سابقًا)؛ 38 إسنادًا (18 مدرسًا، 4 مساعدين، المادة كاملة حيث «both»). التحقق: 0 اختلاف في الأسماء والأرقام والاختصاص والشعب.
- **لم يُنفَّذ:** درجات «الشهر الأول» — موجودة فقط في نسخ الموقع الاحتياطية المشفّرة (age)، والبحث عن المفتاح رُفض بصلاحيات الأداة؛ ينتظر المالك. مدرسو المرحلة الثالثة: النسخة المحلية بلا روابط للمرحلة الثالثة فلا يمكن تمييزهم منها — استُورد الـ91 كلهم.

## 2026-12-14 (جلسة `22f33e90`) — «الشعبة الواحدة بلا حرف» في كل الصفحات (PP-008 → DONE، لا commit)

- الخادم يشارك `soleSections` (شعب المدرسة الوحيدة في صفوفها لسنة السياق، مع `name_unique`) — `ListSoleSectionsHandler`، استعلام واحد كسول؛ الواجهة `useClassSectionText` في `sis-class-section-options.ts` (بالمعرّف، وإلا بالاسمين حين لا يتكرر اسم الصف في السنة؛ عند الشك يبقى الحرف)؛ الخادم `ClassSectionLabel` (تصدير الجدول، منتقي طلاب النتائج).
- 14 ملف واجهة: الحضور (لوحة السجلات، التنبيهات، الأعذار، يومي، الموظفون)، الإجازات (اللوحة، الطلبات)، المناهج، الجدول، وصفحات EXAMIS (القرارات، النتائج، النشر، كشف النتائج، الإضافات) — تفاصيلها في `EXAMIS-CHANGELOG.md` 110.
- الاختبارات: T-0246 (42/43، الفاشل من الخط الأساسي)، `ClassSectionLabelTest` 1/1، اختبار `soleSections` جديد؛ `types:check` 0؛ المعمارية PASS. build: نُفّذ بطلب المالك 2026-12-14 00:47 (نسخة السابق `build-before-sole-sections` في مجلد الجلسة)؛ المتصفح: NOT RUN.

## 2026-12-14 (جلسة `22f33e90`) — «الصفوف والشعب»: الفرع والاختصاص، السعة والحد الأقصى، أخرى (PD-029، لا commit)

- **قاعدة البيانات:** migration `2026_12_14_100000` (إضافية): `enrollment.classes` + `branch_id`/`department_id`/`description`؛ `enrollment.sections` + `max_capacity`/`description` مع CHECKs. الـblueprint محدّث.
- **التطبيق:** `StructureDetails` (الفرع والاختصاص، الوصف، الرمز المكتوب، الحد الأقصى) في معالجات الصف والشعبة دون تغيير سلوك المستدعين القدامى؛ اسم الصف فريد داخل اختصاصه؛ الشعبة A/B/C أو اسم آخر حتى 50 حرفًا؛ التسجيل: يُرفض عند الحد الأقصى، ويُقبل مع تنبيه `enrollment.section_over_allowed_capacity` بعد السعة المسموح بها.
- **الواجهة:** `/organization/classes-sections`: الشريط الأيمن = كل الاختصاصات/كل اختصاص/بلا اختصاص بأعدادها، العمود الأيسر = السنة/الفرع/الاختصاص/الحالة/الصف؛ «إضافة صف» لا يعمل إلا بعد اختيار الاختصاص؛ نموذج الصف: الفرع، الاختصاص، الصف (الأول/الثاني/الثالث/أخرى)، المرحلة، الرمز، السعة، الحالة، الوصف؛ الشعب A/B/C/أخرى وبلا اختيار = شعبة واحدة لا يظهر حرفها؛ نافذة الشعبة: الاسم، الرمز، الحد الأقصى، الوصف، السعة المسموح بها. أداة مشتركة `classSectionLabel`. بقية الصفحات: PP-008.
- **الاختبارات:** `ClassStructureDetailsPostgreSqlTest` 2/2 جديد، `ClassSectionPagePostgreSqlTest` 8/8 (اختبار «D مرفوضة» عُدّل للقاعدة الجديدة)، اختبارات التسجيل 60/62 (الفشلان: `GraduationWritePath` السابق، والاختبار المعدّل قبل تعديله)؛ المعمارية PASS؛ `types:check` 0؛ lint نظيف. المتصفح: NOT RUN.
- **على `sis` (بطلب المالك، 2026-12-14 ~00:15):** نسخة `D:\Projects\sis-db-backups\sis-before-class-departments-2026-12-14.dump` (1.50MB، 205 جدول بيانات)؛ الـmigration وحدها بـ `--path`؛ `npm run build` نُفّذ 00:16 (نسخة البناء السابق `build-before-classes` في مجلد الجلسة). على `sis`: فرع واحد واختصاص واحد فعالان، 0 صفوف.
- **تعديلات المالك (2026-12-14):** نموذج «إضافة صف جديد» على عمودين (معدِّل `sis-class-form-two` على شبكة `sis-rooms-three`)؛ حُذف حقل «المرحلة»: الصف يأخذ المرحلة التي باسمه، وتُنشأ عند غيابها (الأول/الثاني/الثالث = G1/G2/G3 كالبذرة المرجعية، وأي اسم آخر بعد آخر مرحلة) — كانت `sis` بلا مراحل إطلاقًا فلم يكن ممكنًا إضافة صف؛ الشعب تُختار من قائمة A/B/C أو «أخرى» بالكتابة، وتظهر المختارة أسفلها لإزالتها؛ زر «إضافة صف» فعال مع اختيار الاختصاص من العمود الجانبي أو بدونه (الفرع والاختصاص مطلوبان في النموذج). اختبارات الصفوف 11/11، المعمارية PASS، `types:check` 0. build: نُفّذ بطلب المالك 2026-12-14 00:32 (نسخة البناء السابق `build-before-class-form` في مجلد الجلسة).
- **الحزمة الكاملة (قاعدة مؤقتة، بدأت قبل تعديلات النموذج الأخيرة):** 911 اختبارًا، 853 ناجحًا، 46 فشلًا + 12 خطأ — لا فشل جديد مقارنة بالجولة السابقة (849/908)، وأُصلح اختبار قفل السنة. الفاشلة كلها سابقة.

## 2026-12-13 (مساءً، جلسة `22f33e90`) — «الأرقام التعريفية» للطلاب والمدرسين والمناصب (PD-028، لا commit)

- **المصدر:** آلية cyber_security (`StudentCodes`/`TeacherCodes`/`IssueStudentCodes`، قراءة فقط): XXXX-XXXX من أبجدية بلا متشابهات، الحرف الأول يميّز الفئة. صفحة `admin.mahani-iq.com` لم تُفحص (تحتاج دخولًا).
- **قاعدة البيانات:** migration `2026_12_13_200000_create_security_id_codes_tables` — `security.id_code_categories` (الحرف A–Z، مدة الصلاحية، التجديد عند الانتقال)، `security.staff_duties` (واجب لمدرس/موظف/حساب، بتاريخ بدء وانتهاء)، `security.id_codes` (كل رقم صدر، سجل لا يُحذف ولا يُعاد استعماله). FORCE RLS + منع الحذف + منع إعادة كتابة الرقم. بذر S/T للمدارس الموجودة. الـblueprint محدّث. **غير مطبّقة على `sis`.**
- **التطبيق:** سياق `IdCodes` (Domain/Application/Infrastructure): توليد لمن لا يملك رقمًا / للمنتهية / للمحددين / للجميع (أكثر من 100 → الطابور `IssueIdCodesJob`)، إلغاء، إضافة وإنهاء واجب (ينتهي رقمه معه)، إعدادات الفئات، `ExpireIdCodesJob` يوميًا 00:30. الرقم الجديد يُكتب في `student_code`/`employee_code` (و`staff_code` لحساب المدرس إن كان يحمل القديم؛ اسم المستخدم لا يتغير). الأرقام القديمة تبقى وتظهر «رقم قديم».
- **الصلاحيات:** وحدة `idcodes` (`idcodes.view`/`manage` + `issue`/`duties`/`settings`)، حزمتا `idcodes_viewer`/`idcodes_manager`. لم تُمنح لأي دور وظيفي. تحتاج بذر الكتالوج على `sis`.
- **الواجهة:** `/id-codes` (زر «الأرقام التعريفية» في «الشؤون الإدارية»، لا بطاقة في لوحة التحكم): الشريط الجانبي = الطلاب/المدرسون/المناصب والواجبات/الإعدادات، العمود الجانبي = حالة الرقم، شريط «تحرير» = التوليد والإدارة، نوافذ الفئة والواجب والسجل — مكونات وأصناف موجودة فقط، بلا CSS جديد.
- **الاختبارات:** `IdCodesPostgreSqlTest` 8/8 (187 تأكيدًا) على قاعدة مؤقتة `sis_test_idcodes`؛ `architecture:validate --fitness` PASS (كل البوابات)؛ `architecture:feature-check IdCodes` PASS؛ `types:check` 0 أخطاء؛ Pint نظيف على الملفات الجديدة (ملفات مشتركة: الفشل نفسه موجود في HEAD)؛ migration rollback/re-apply نجحا على القاعدة المؤقتة. الحزمة الكاملة: انظر السطر التالي. المتصفح الحي: NOT RUN.
- **على `sis` (بطلب المالك، 23:15–23:20):** نسخة `D:\Projects\sis-db-backups\sis-before-id-codes-2026-12-13.dump` (`pg_dump -Fc`، 1.4MB، 202 جدول بيانات؛ الاسترجاع `pg_restore --clean -d sis <الملف>`)؛ migration `2026_12_13_200000` وحدها بـ `--path` (migration بنك الأسئلة `2026_10_27_100000` باقية Pending عمدًا)؛ المدرسة 1 أخذت فئتي S وT؛ `SecurityPermissionSeeder` أضاف 5 صلاحيات `idcodes.*` فقط (تحقّق قبله: لا ناقص غيرها) ومنحها `system_admin`؛ المستخدم 1: view/manage/issue = true (بعد حذف مفتاح ذاكرته المؤقتة). `npm run build` نُفّذ 23:18 (نسخة البناء السابق في مجلد الجلسة المؤقت `build-before-id-codes`)، والصفحة في الـmanifest.
- **المعاون الإداري (بطلب المالك):** `idcodes.*` أُضيفت إلى `administrative_assistant` في `PermissionCatalog::JOB_ROLES`، وعلى `sis` أُدرجت الصلاحيات الخمس للدور 50 مباشرة (البذر لا يمنح دورًا قائمًا صلاحيات موجودة سلفًا)؛ لا مستخدم يحمل الدور بعد. اختبار جديد: 9/9 (199 تأكيدًا).
- **الحزمة الكاملة (قاعدة مؤقتة):** 908 اختبارًا، 849 ناجحًا، 47 فشلًا + 12 خطأ. الخط الأساسي السابق 842/900 (58 فاشلًا، كلها سابقة: صفحات الدرجات/النتائج المحذوفة في `92b15e91` وغيرها). **فشل واحد جديد سببه هذه الوحدة:** `AcademicYearLockTriggersPostgreSqlTest::every_table_with_an_academic_year_has_the_lock_trigger` — `security.staff_duties` و`security.id_codes` فيهما `academic_year_id` بلا trigger القفل (PD-026). حُلّ بقرار المالك (PP-007): migration `2026_12_13_210000` تعيد تسمية العمودين إلى `issued_year_id` / `assigned_year_id` (القفل باقٍ كما هو لكل الجداول الأكاديمية)؛ اختُبرت على قاعدة مؤقتة (IdCodes + قفل السنة 12/12، rollback/re-apply، المعمارية PASS، Pint) ثم طُبّقت على `sis` وحدها بعد نسخة `D:\Projects\sis-db-backups\sis-before-id-codes-rename-2026-12-13.dump` (1.49MB، 205 جدول بيانات).

## 2026-12-13 — السنوات: تمرير القائمة، جداول بلا حقول، الحذف في «تحرير»، ألوان الحقول (لا commit)

- **قائمة السنوات:** صنف `sis-academic-years-list`: البطاقة تملأ ارتفاع الصفحة والصفوف تتمرر داخلها (كانت قواعد `!important` تجعلها `flex: 0 0 auto` و`overflow: hidden` فلا تمرير)، شريط التمرير مخفي، والانزلاق انزلاق «نظام الدرجات». فُحص: 1090px قابلة للتمرير، عجلة 300px تنزلق 26→90→153→228→295.
- **صفحة السنة:** جداول الفصول/العطل/الإضافات للعرض فقط كجداول بقية الصفحات (`AttendanceTable`: عمود تحديد، #، الاسم، الرمز/النوع، من، إلى، الأيام — بلا خانات ولا عمود «إزالة»). شريط «تحرير»: كل السنوات، حفظ، إضافة فصل/عطلة/إضافة، **تعديل** (صف واحد محدد)، **حذف** (الصفوف المحددة في الجدول الذي نُقر فيه آخرًا) — نافذة إضافة/تعديل بنمط نوافذ الصفحات (`RegistrySheetDialog`)، النقر المزدوج يفتحها؛ التغييرات تُحفظ مع «حفظ السنة».
- **الألوان:** جداول وأجسام الأقسام بيضاء، ظل خفيف للبطاقات؛ ألوان حقول البيانات الأساسية بالمعنى من اللوحة المعتمدة مخلوطة بالأبيض (الاسم Mist 9%، الرمز Pearl 55%، الحالة Steel 8%، التواريخ Mist 15%، الحد Steel 38%، التركيز Steel) — متغيرات `--sis-year-field-*` في `.sis-academic-years-page`.
- **فُحص حيًا** على `sis_ui_probe` (حُذفت): لا خانات في الجداول (0)، عرض الجداول 935/935، النقر المزدوج يفتح «تعديل — العطل» بقيم الصف. `types:check` 0، `npm run build` نُفّذ.

## 2026-12-13 — صفحة السنة: تمرير عمودي مخفي وناعم (لا commit)

- منطقة الصفحة (`article.sis-academic-year-sheet`) صارت `sis-scroll-hidden` + قاعدة أخص في `app.css` (قواعد `sis-admission-sheet` كانت تجعل `overflow-y: hidden` فلا تتحرك بالعجلة إطلاقًا). التمرير الناعم = انزلاق «نظام الدرجات» الموجود (`useSmoothWindowScroll`، `GLIDE` 0.085) عبر `PageSystemShell` — لا كود تمرير جديد.
- **فُحص حيًا** (`sis_ui_probe`، حُذفت): عرض شريط التمرير 0px؛ عجلة 300px فوق جدول وفوق البيانات تنزلق تدريجيًا خلال ~0.5 ثانية (0→18→76→117→…→206). `types:check` 0، `npm run build` نُفّذ.

## 2026-12-13 — صفحة السنة: حقول أعلى وجداول النظام (لا commit)

- بطلب المالك («ارتفاع أعلى وتنظيم يطابق الصفحات الأخرى»): جداول الفصول/العطل/الإضافات صارت `AttendanceTable` (جدول «نظام الدرجات» نفسه — عمود # والأعمدة القابلة للإظهار/الإخفاء وارتفاع الصفوف) بخانات `ResultsCellInput` كما في «الفصول الدراسية» في نظام الدرجات (الرمز 6rem، النوع 8.5rem، التاريخ 8.5rem)، وزر الإزالة بنمطه. الحقول الأساسية 2.35rem والخط 0.875rem، عناوين الأقسام أعلى (0.4rem/0.85rem)، مسافات الأقسام أوسع. صف المفتاح للصفوف الجديدة (`key` محلي).
- خلل وُجد بالقياس وأُصلح: `column-gap` على شبكة الـ120 عمودًا كان يتكرر 119 مرة (عرض 1428px) — أُعيد لقيمة الورقة.
- **فُحص حيًا** على `sis_ui_probe` (حُذفت) بصور قبل/بعد وقياس (الصفحة 961/960، الجداول 935–936/935). `types:check` 0، `npm run build` نُفّذ.

## 2026-12-13 — صفحة السنة: أحجام الحقول (لا commit)

- `academic-year.tsx`: المحتوى داخل `article.sis-admission-sheet.sis-academic-year-sheet` (متغيرات الألوان وشبكة 120 عمودًا — عناوين الأقسام كانت غير مرئية)؛ البيانات الأساسية في صف واحد (الاسم 40، الرمز 14، التاريخان 22+22، الحالة 22؛ في عرض ضيق الاسم صف كامل)؛ جداول الفصول/العطل/الإضافات `table-layout: fixed` بأعمدة ثابتة (# 2.75rem، الرمز/النوع 11rem، التاريخ 10.5rem، الأيام 4.75rem، الإزالة 3.5rem، الاسم الباقي). CSS في آخر `app.css` بأصناف `sis-academic-year-*` فقط.
- **فُحص حيًا** على قاعدة مؤقتة `sis_ui_probe` (حُذفت) وخادم `php -S 127.0.0.1:8123` (أُوقف) بـ Chrome بلا واجهة: قبل/بعد بالصور والقياس (الاسم 311px، التواريخ 168px؛ كانت كلها 931px). `types:check` 0، `npm run build` نُفّذ.

## 2026-12-13 — قفل السنة المغلقة/المؤرشفة في كل الوحدات + زر الشريط الجانبي + شريط «تحرير» على سطر واحد (لا commit)

- **القفل (PD-026):** migration `2026_12_13_150000_lock_writes_of_closed_academic_years`: الدالة `academic.reject_locked_year_write()` و trigger `academic_year_lock` (BEFORE INSERT/UPDATE/DELETE، السنة القديمة والجديدة) على كل جدول فيه `academic_year_id` (62 أبًا؛ 82 trigger مع الأقسام على `sis`). `bootstrap/app.php`: `QueryException` بـ `academic.year_locked` → رسالة الصفحة (flash error) أو 409 للـ API. صفحة السنة: حفظ سنة مقفلة يُرفض إلا إن أعاد فتحها (الحالة تُكتب قبل التقويم عند الفتح وبعده عند الإغلاق؛ سنة تُنشأ مغلقة تُكتب فصولها أولًا)؛ الصفحة للقراءة مع تنبيه. «إغلاق»/«أرشفة» بتأكيد. `AcademicYearStatus::locked()`. `database-blueprint.md` محدّث (كل جدول جديد بـ `academic_year_id` يحتاج الـ trigger).
- **الشريط الجانبي (PD-027):** `academicYears` أول عنصر في «إدارة الطلاب» (`sis-module-nav.ts`)، علامة جديدة `noDashboardTile` تُبقي بطاقات لوحة التحكم كما هي (`dashboard.tsx`). ملاحظة: `sidebarOnly` الموجودة تُخفي العنصر من الشريط ولوحة التحكم معًا.
- **شريط «تحرير»:** صنف `sis-ribbon--one-line` (+ الطي accordion) لمسارات `/organization/academic-years*`؛ صفحة القائمة: «الإجراءات» (فتح، إضافة سنة، تعديل، تلوين، نسخ كسنة جديدة، تعيين كسنة حالية، حذف) و«الحالة» (تفعيل، قيد الإعداد، إيقاف، إغلاق، أرشفة)، ألوان بالمعنى؛ صفحة السنة: «الإجراءات» (كل السنوات، حفظ، إضافة فصل، إضافة عطلة، إضافة).
- **الاختبارات:** جديد `AcademicYearLockTriggersPostgreSqlTest` (3: تغطية كل جدول، رفض الإضافة/التعديل/الحذف للحالتين وإعادة الفتح، رسالة صفحة «العطل» وصفحة السنة) + صفحة السنوات + بلا سنة = 10/10. **الحزمة الكاملة على قاعدة مؤقتة `sis_test_lock`: 842/900** — كل الفاشلة سابقة: صفحات أُزيلت مساراتها في HEAD (`GradeEntrySheet`، `GradeReviewWeb`، `ResultPublicationWeb`، `TermResultSheetWeb`، `YearResultSheetWeb`، `PhaseUiResTermResults::academic_reports`)، `PhasePtPromotionSchema` (قديم معروف)، `GradesResultsPickersWeb` (يفشل على HEAD أيضًا، worktree مؤقت)، و`LeaveDemoSeeder`/`ResultsSheetMarks`/`PhaseUiResTermResults::teacher_permissions` تنجح منفردة على HEAD وعلى هذا الكود (أثر الترتيب). القواعد المؤقتة والـworktree حُذفت. `architecture:validate --fitness` PASS، `types:check` 0، pint نظيف على الجديد. **`sis`:** نسخة `sis-before-year-lock-2026-12-13.dump` ثم الـmigration وحدها بـ `--path` (bank questions باقية Pending). `npm run build` نُفّذ. المتصفح الحي NOT RUN.

## 2026-12-13 — «السنوات الدراسية» v2: صفحة لكل سنة، فصول/عطل/إضافات، حالات، تلوين، حذف آمن (لا commit)

- **بطلب المالك (PD-022..PD-025):** صفحة القائمة `/organization/academic-years` بأعمدة «نظام الدرجات» (`PageSystemShell`: الشريط الأيمن = الحالات بأعدادها، الأيسر = مرشّح الحالة)، عمود تحديد (تحديد الكل)، شريط «تحرير»: فتح، إضافة سنة، تعديل، حذف، تلوين، نسخ كسنة جديدة، تعيين كسنة حالية + مجموعة «تغيير الحالة» (تفعيل، قيد الإعداد، إيقاف، إغلاق، أرشفة)، والقائمة السياقية نفسها. صفحة لكل سنة `/organization/academic-years/{id}` و`/create` (و`?from=` للنسخ): البيانات، الفصول (يحددها المالك، فصل أو أكثر، القالب فصلان)، العطل (ربيعية، نصف السنة، نهاية السنة، رسمية — عامة لكل المدارس)، إضافات السنة (امتحانات، تسجيل وقبول، مناسبة، أخرى)؛ الشريط الأيمن = أقسام الصفحة، الأيسر = ملخص السنة. حفظ واحد للسنة وتقويمها.
- **قاعدة البيانات:** migration `2026_12_13_120000_academic_year_appearance_status_and_events` (إضافية): `academic_years.abbreviation/color_hue` + CHECK الحالة 1..5 + CHECK «الحالية فعالة» + جدول `academic.year_events`. `database-blueprint.md` محدّث. **طُبّقت على `sis` وحدها بـ `--path`** بعد `pg_dump` (`D:\Projects\sis-db-backups\sis-before-academic-year-migration-2026-12-13.dump`)؛ `2026_10_27_100000_create_bank_questions_and_versions` باقية Pending كما كانت.
- **الطبقات:** Domain: `AcademicYearStatus`، `AcademicYearCalendarRules`، `AcademicYearGuard` (حالة/تلوين/حالية)، `AcademicYearCopy`، `DefaultTermPlan::template`، `YearEventRepositoryInterface`، `HolidayRepositoryInterface::listGlobal/createGlobal/deleteGlobal`. Application: `SaveAcademicYear*` (السنة + تقويمها في معاملة، عبر `AcademicYearCalendarWriter`؛ `AcademicTermsWriter::sync` مستخرج)، `ChangeAcademicYearStatus*`، `UpdateAcademicYearAppearance*`، `MakeAcademicYearCurrent*` (فعالة فقط)، استعلامات `GetAcademicYearOverview/Calendar/Copy` على `AcademicYearReadRepositoryInterface`. الحذف: مواصفة `academic_year` في `PostgresSafeDeleter` (+ سبب «السنة الدراسية الحالية»). HTTP: 9 مسارات، `ManageAcademicYearRequest` (`year_status` لأن `status` محظور). UI: `pages/organization/academic-years.tsx` (أُعيدت كتابتها) و`academic-year.tsx` (جديدة)، نصوص `academicYears` في `ar.ts`، أنواع العطل 4/5 في «العطل».
- **الاختبارات:** `AcademicYearsPagePostgreSqlTest` (6، أُعيدت كتابتها) + `NoAcademicYearPagesPostgreSqlTest` = **7/7**. المجموعات `Permission|Route|Academic|Holiday|Term|Organization|Directorate|Admission|Grading|Foundation|Schema|SafeDelete|Delete`: 243/260؛ كل الفاشلة سابقة — تُثبت بتشغيلها على HEAD في worktree مؤقت وقاعدة مؤقتة `sis_test_baseline` (حُذفا): `TermResultSheetWeb`/`YearResultSheetWeb`/`PhasePtPromotionSchema`/`PhaseUiResTermResults::academic_reports` تفشل على HEAD أيضًا (أكثر)، و`GradeEntrySheet`/`GradeReviewWeb`/`ResultPublicationWeb` مسجلة سابقًا؛ `PhaseUiResTermResults::teacher_permissions` نجح منفردًا (تأثر ترتيب في التشغيل المشترك). `architecture:validate --fitness` PASS، `feature-check Academic` PASS، `types:check` 0، pint نظيف على الملفات الجديدة (الملفات المعدلة `GradingController`/`AcademicTermsWriter`/`ArchitectureServiceProvider` لم تكن نظيفة في HEAD). `npm run build` نُفّذ. المتصفح الحي: NOT RUN.

## 2026-12-13 — صفحة «السنوات الدراسية» v1 (لا commit، لا migration)

- **بطلب المالك:** صفحة `/organization/academic-years` (رابطها في شريط «إضافة» › «المرافق والبيانات» أول عنصر — مجموعة «الهيكل التنظيمي» بجانبها ممتلئة بثلاثة، والحد ثلاثة لكل مجموعة). إضافة سنة (رمز ثابت بعد الإنشاء، اسم، تواريخ، «اجعلها السنة الحالية»)، تعديل الاسم والتواريخ، «تعيين كسنة حالية» (واحدة فقط). لا حذف.
- **الفصول تلقائيًا:** `DefaultTermPlan::halves` — T1 «الفصل الأول» وT2 «الفصل الثاني» يقسمان أيام السنة مناصفة، في المعاملة نفسها مع السنة. أول سنة في نظام فارغ تصير حالية تلقائيًا. تعديل تواريخ سنة يُرفض إن خرجت فصولها الفعالة عنها (`academic.year_terms_outside`).
- **الطبقات:** Domain: `AcademicYearGuard`، `DefaultTermPlan`، `AcademicYearChanged`، `AcademicYearRepositoryInterface::update/makeCurrent`. Application: `SaveAcademicYear*`، `MakeAcademicYearCurrent*` (نتيجة لكل أمر، outbox، idempotency، قسم `student_grades_ay_{id}` بعد الإنشاء). HTTP: `AcademicYearPageController`، `ManageAcademicYearRequest` (الكتابة = `manageDirectorates`؛ العرض = `manageSchools` أو `manageDirectorates`)؛ `PermissionCatalog::ROUTES`: العرض `organization.directorates.view`، الباقي `organization.directorates.manage`. UI: `pages/organization/academic-years.tsx` (مكونات `registry-sheet` و`sisListPageClass`)، نصوص `academicYears` + رسائل الأخطاء/النجاح في `ar.ts`؛ `wayfinder:generate --with-form`.
- **بيانات `sis`:** فصلا 2026-2027 أُنشئا عبر `SaveAcademicTermsHandler` (T1 2026-09-01→2027-01-30، T2 2027-01-31→2027-06-30).
- **الاختبارات:** `AcademicYearsPagePostgreSqlTest` (4) + `NoAcademicYearPagesPostgreSqlTest` = 5/5؛ `--filter "Permission|Route|Academic|Holiday|Organization|Directorate|Admission|Grading"`: 129/134 — الخمسة سابقة: `GradeEntrySheetPostgreSqlTest` ×2، `GradeReviewWebPostgreSqlTest`، `ResultPublicationWebPostgreSqlTest` (مسجلة في EXAMIS-TEST-REGISTER، مسارات غائبة)، `PhaseUiResTermResultsPagePostgreSqlTest::the_academic_reports_page…` (`/results/reports` للضيف 200 بدل التحويل للدخول — لا علاقة له بهذا التغيير، لم يُفحص). `architecture:validate --fitness` PASS كاملة؛ `architecture:feature-check Academic` PASS؛ `types:check` 0؛ pint نظيف على كل الملفات الجديدة/المعدلة؛ `npm run build` نُفّذ. المتصفح الحي: NOT RUN.

## 2026-12-13 (بعد التصفير) — صفحتا القبول ونظام الدرجات بلا سنة دراسية + إنشاء سنة 2026-2027 (لا commit)

- **الخلل:** بعد التصفير لا توجد سنة دراسية: `/admission` = 500 (`GetAdmissionWorkspaceQuery::$academicYearId` من نوع `int` وجاءه `null`)؛ `/exams/*` = 404 صفحة فارغة (`GradingController::yearId` كان `abort_if(null, 404)`).
- **الإصلاح:** `GetAdmissionWorkspaceQuery::$academicYearId` صار `?int`، و`GetAdmissionWorkspaceHandler` يعيد مساحة فارغة (مع خيارات المدارس) عند `null`. `GradingController::yearId` يعرض صفحة جديدة `errors/academic-year-required` (409) بدل 404 الفارغة؛ نصّان جديدان `context.yearRequiredTitle/yearRequiredLead` في `ar.ts`.
- **اختبار جديد:** `tests/Feature/Database/PostgreSql/NoAcademicYearPagesPostgreSqlTest.php` — ناجح مع `OpsWorkflowPagesSmokePostgreSqlTest` (2/2، 93 تأكيدًا)؛ `--filter "Admission|Grading"` على `phpunit.database-pgsql.xml`: **56/56**. `types:check` 0. pint: الملفات الجديدة/المعدّلة لم تُضف مخالفات سوى ما كان في `GradingController.php` في HEAD.
- **بيانات `sis` (بموافقة المالك):** أُنشئت سنة «السنة الدراسية 2026-2027» (`code` 2026-2027، 2026-09-01 → 2027-06-30، حالية، id 1) عبر `CreateAcademicYearHandler` (outbox + idempotency `owner-setup-academic-year-2026-2027`)، والقسم `exams.student_grades_ay_1` موجود. أقسام `student_grades_ay_2..21` الفارغة من السنوات المحذوفة باقية (لا ضرر، لم تُحذف).
- **`npm run build`** نُفّذ بموافقة المالك (`public/build` يحوي الصفحة الجديدة).
- **TECHNICAL DEBT:** لا توجد صفحة ويب لإدارة السنوات الدراسية (الإنشاء عبر API فقط) — طلبها المالك، وحدة لاحقة. صفحات أخرى قد تفترض وجود سنة (`CommitteeController`، `QuestionBankController` يحوّل `null` إلى 0) — لم تُفحص.

## 2026-12-13 — تصفير قاعدة البيانات الحية `sis` بطلب المالك (لا commit، لا تغيير كود)

- **نسخة احتياطية قبل الحذف:** `D:\Projects\sis-db-backups\sis-before-wipe-2026-12-13.dump` (`pg_dump -Fc`، 3.5MB، 201 جدول بيانات). الاسترجاع: `pg_restore --clean -d sis <الملف>`.
- **حُذف (TRUNCATE … RESTART IDENTITY، معاملة واحدة، بعد تشغيل تجريبي مُلغى):** 169 جدولًا — كل البيانات الحقيقية والتجريبية (طلاب، معلمون، قبول، تسجيل، مناهج، امتحانات، درجات، نتائج، جداول، حضور، إجازات، أعوام دراسية، فروع، أقسام، سجلات التدقيق، الطوابير، الجلسات، الذاكرة المؤقتة…)، و95 مستخدمًا، ومدرستان (2، 3)، ومديرية (1).
- **أُبقي:** المستخدم 1 (المالك) بأدواره على المدرسة 1 + `system_admin`؛ الأدوار والصلاحيات؛ `migrations`؛ الوزارة 1 والمديرية 2 والمدرسة 1 «اعدادية التحرير» (لازمة: كل صفحات الوحدات، ومنها إنشاء مدرسة، خلف `require.school.context`)؛ كتالوجات تُدرجها migrations: `room_types` (10)، `academic_titles` (9)، `intelligence.optimization_validation_target` (500).
- `php artisan cache:clear` نُفّذ. ملفات الوثائق المرفوعة على القرص (`storage`) لم تُحذف. الاختبارات: NOT RUN (لا تغيير كود).

## 2026-12-11 (بعد commit `52e687b`) — ترقية الحزم الأمنية (جلسة `881db771`، لا commit)

- **PHP:** `composer update laravel/framework "symfony/*" "guzzlehttp/*" league/commonmark nesbot/carbon spomky-labs/* web-auth/* laravel/fortify laravel/sanctum inertiajs/inertia-laravel -W`: Laravel 13.30.1 → **13.46.0**، Symfony 8.1 → 8.2، Guzzle 8.1 → 8.7، Fortify 1.39 → 1.45، Sanctum 4.3 → 4.5، inertia-laravel 3.3 → 3.8، **passkeys 0.2.1 → 0.3.0**، brick/math 0.18 → 1.0. ثم `laravel/wayfinder` 0.1.21 → 0.1.23 (Laravel 13.46 أضاف طريقة HTTP `QUERY` لمسارات `Route::redirect`، والمولّد القديم كتبها في نوع لا يقبلها: 3 أخطاء TS في ملف مولَّد). **`composer audit`: لا تنبيهات** (كانت 108 في 15 حزمة).
- **passkeys:** حزمة المتصفح `@laravel/passkeys` باقية 0.2.0؛ المسارات التي تستدعيها (`/passkeys/login[/options]`، `/user/passkeys[/options]`) والحقول (`credential`، `name`) كما هي في 0.3.0؛ migration الحزمة مطابقة (فرق كتابة المفتاح الأجنبي فقط). **لم يُجرَّب الدخول بمفتاح مرور حقيقي.**
- **npm:** `npm audit fix` يتعطل (خطأ npm 10.9.2 `edgesOut`)؛ بدلًا منه `npm update vite concurrently ws shell-quote source-map-js @babel/core --legacy-peer-deps` + `@babel/core@^8.1.5` صريحًا في devDependencies (كان يأتي ضمنًا كـ peer لـ `@rolldown/plugin-babel`؛ بدونه أسقط `--legacy-peer-deps` سلسلة Babel كلها). 47 تغيير نسخة داخل النطاقات (vite 8.2→8.4، rolldown 1.2→1.4، babel 8.0.0-rc.4→8.1.5 …). المتبقي 7 تنبيهات كلها من `vite-plus` المثبّت 0.3.0 (tinypool/oxfmt/vitest — أدوات تطوير لا تُشحن)؛ إصلاحه `vite-plus` 1.x (ترقية كبرى، لم تُنفّذ).
- **`npm ci` تعثّر** (EPERM: ملف `tailwindcss-oxide….node` مفتوح لدى عمليات Cursor للمالك — لم تُغلق)؛ أُعيد البناء بـ `npm install --legacy-peer-deps`، والقفل مطابق بايت ببايت للقفل المتحقَّق منه.
- **التحقق:** الحزمة الكاملة **905/60 = القائمة السابقة نفسها**؛ `architecture:validate --fitness` **exit 0، كل البوابات PASS** (أول مرة)؛ `types:check` 0؛ `npm run build` ناجح. Auth/Security/Settings (خارج حزمة pg): 3 فشل — **كلها تفشل بالرسالة نفسها على `9cff900` بالحزم القديمة** (worktree مؤقت، حُذف): صُحح `SchoolContextRequiredTest` (يفترض أن الحساب ذا المدرسة الواحدة يُرفض، والإعداد `allow_implicit_single_school` يختارها له — ليس ثغرة)، والاثنان الآخران PP-003/PP-004 لقرار المالك. اختبارات المتصفح (`vp test`): كلها «no tests» بخطأ `reading 'config'` — **سابق** (الخطأ نفسه بالحزم القديمة).

## 2026-12-11 (بعد commit `56841ad`) — تبسيط 13 معالجًا: بوابة التعقيد PASS (جلسة `881db771`، لا commit)

- **Users (6):** `UsersWriter` مشترك (المفتاح، الإعادة، المعاملة، حدث `UserAccessChanged`، تخزين الجواب — توأم `CommitteeWriter`) + `RoleAssignments` (الأدوار الفعالة، حارس المدير، تطبيق الإعطاء/الإنهاء)، `PasswordResets`، `RoleEdits`، `AccountEdits`، `TeacherAccounts`. SetUserRoles 20→6، SaveUserAccount 19→3، SaveRole 15→3، ResetUserPassword 14→6، CreateTeacherAccounts 13→7، SetUsersStatus 11→7.
- **Admission (3):** `ConvertedStudentSetup` (الرقم الوطني، بيانات الطالب، نسخ الوثائق) — Convert 26→7 (247→125 سطرًا)؛ `FollowUpRowPreparer` — FollowUp 22→7؛ `AdmissionWorkflowView` — Workspace 11→1.
- **Student:** `StudentListRowMerge` (الدمج نُقل كما هو) — UpdateStudentListRow 15→6 (216→78). **Teachers:** سلسلة `??` واحدة — UpdateTeacher 11→8.
- **EXAMIS (بالبروتوكول، 106 / T-0242):** GetStudentResult 25→7، DecideGradeReview 12→5، ReopenExamEnrollment 11→9.
- **ترتيب الفحوص ورموز الأخطاء كما كانت** (سلاسل `??` تقف عند أول خطأ). فرق واحد مقصود: `RoleAssignments::apply` يقارن الأدوار المملوكة بـ `array_diff` (لا تُعطى مرتين حتى لو جاء الرقم نصًا).
- **الاختبارات:** Users/Committee/Scope 24/24 (689 تأكيدًا)؛ Admission/Student/Teacher/Users/Workflow 239/251 والفشل من الخط الأساسي؛ `GradeReviewDecisionCheckTest` 2/2؛ الحزمة الكاملة **905/60 = القائمة السابقة نفسها**؛ `complexity_gate` **PASS** — لم يبق في `architecture:validate` إلا SEC-DEP-001 (ترقية الحزم)؛ pint: الجديد نظيف والمعدّل كما في HEAD.

## 2026-12-11 (بعد commit `9ab7dc9`) — تنفيذ قائمة المراجعة بموافقة المالك (جلسة `881db771`، لا commit، لا migration، لا كتابة على `sis`)

- **التسجيل العام مُغلق (PD-019):** `Features::registration()` معطّلة، وحُذفت صفحة `auth/register` ورابطا «إنشاء حساب» (الدخول والترحيب) و`registerView`. اختبار جديد `RegistrationClosedTest` (GET/POST `/register` = 404، لا حساب).
- **CSP (PD-020):** `SecurityHeadersMiddleware` يرسل `Content-Security-Policy` بـ nonce جديد لكل طلب (`Vite::useCspNonce`؛ سكربت السمة في `app.blade.php` يحمله)، ionicons من jsdelivr مسموح، لا CSP مع خادم Vite. فحص حي (Chrome بلا واجهة على قاعدة مؤقتة `sis_ui_csp`، حُذفت): 14 صفحة (الدخول، الرئيسية، المستخدمون، الحضور، الامتحانات، الجدول، الطلاب، التسجيلات، الإجازات، اللجنة، النتائج، الاستيراد، القاعات، المناهج) تُحمَّل، 0 مخالفة، 0 خطأ في الطرفية، `ion-icon` مُعرَّف.
- **استرجاع دفعة ملغاة:** يُرفض إن تجاوز المبلغ المتبقي (`finance.payment_exceeds_remaining`) تحت قفل الرسم. اختبار جديد في `PhaseFinRestorePaymentHttpApiPostgreSqlTest`.
- **المعمارية:** ARCH-202 صار PASS — نتيجة لكل أمر في Users (10) وCommittee (11) على نمط Grading (`UsersResult`/`CommitteeResult` مجردتان، و`CommitteeWriter` يختار صنف الأمر من اسمه). `EnrollmentPageController` بلا Eloquent: `guardEnrollment` (وجود عبر `EnrollmentRepositoryInterface::findById` ثم السياسة بالرقم، 404/403+تدقيق كما كان، ثلاث نسخ صارت واحدة). `CurriculumPageController` بلا FQCN. ما بقي: ARCH-101/103 في 13 معالجًا (منها 3 في EXAMIS) — وحدة مستقلة.
- **لم يُنفّذ:**
  - ترقية الحزم: الشبكة متقطعة (DNS لـ github.com وpackagist لا يعمل)؛ محاولتان، أُعيد `composer.lock` والـvendor متطابق (`composer install --dry-run`: Nothing to install).
  - Redis: امتداد phpredis موجود لكن لا خادم Redis على المنفذ 6379؛ التحويل الآن يعطّل الكاش والجلسات والطوابير.
  - حقل الاختصاص في نموذج التسجيل: العمود حُذف عمدًا من `enrollment.enrollments` (migration `2026_09_29_003500`)؛ يحتاج قرار مخطط.
  - تقسيم ملف الترجمة: مؤجَّل لوحدة مستقلة.
- **الاختبارات:** المجموعات المعنية (Enrollment/Committee/Users/Curriculum/PhaseFin/DepartmentScope/Permission) 157/162 والخمسة من الخط الأساسي؛ Auth 24 + 2 متجاوزة؛ SecurityHeaders 3/3؛ `types:check` 0؛ البناء ناجح؛ Pint: الملفات الجديدة نظيفة والمعدّلة كما في HEAD. الحزمة الكاملة: 905/60 على قاعدة معزولة — قائمة الفشل مطابقة تمامًا للتشغيل السابق (الخط الأساسي)، لا فشل جديد.

## 2026-12-11 (بعد commit `9cff900`) — مراجعة شاملة: أمان، تزامن، تحمّل أخطاء، أنواع الواجهة (جلسة `881db771`، لا commit، لا migration، لا كتابة على `sis`)

- **أمان:** رؤوس الحماية (`X-Frame-Options`، `nosniff`، `Referrer-Policy`، `Permissions-Policy`) كانت على API فقط؛ صارت على صفحات الويب أيضًا (`bootstrap/app.php`) — كان التطبيق كله قابلًا للتأطير (clickjacking). نوافذ `window-frame` من الأصل نفسه فلا تتأثر؛ Web NFC غير محكوم بهذه الرؤوس.
- **أمان:** تسجيل الدخول باسم غير موجود كان يعود بلا تجزئة كلمة مرور، فزمن الرد يكشف الحسابات الموجودة؛ صار يجزّئ قيمة وهمية (`FortifyServiceProvider::timingDummyHash`).
- **تزامن (مالية):** تسجيل دفعة كان يحسب المدفوع خارج المعاملة: دفعتان متزامنتان على رسم واحد تريان المتبقي كاملًا فتتجاوزانه. صار يقفل صف الرسم (`lockForPayment`، `FOR UPDATE`) ويعيد التحقق داخل المعاملة؛ الإلغاء والاسترجاع يقفلان الصف نفسه.
- **تزامن (الاستيراد):** «تأكيد الاستيراد» مرتين متزامنتين كان يرسل مهمتين فتُنشأ السجلات مرتين. صار الانتقال ذريًا (`transitionStatus`: `UPDATE … WHERE status IN …`) في التأكيد والإلغاء.
- **تحمّل أخطاء (outbox):** رسالة تفشل دائمًا كانت تُعاد كل دقيقة بلا حد، و50 منها تسد الطابور كله. صار حد 10 محاولات (`MAX_ATTEMPTS`)، ثم تبقى في الجدول للمشغّل (لا حذف) بسجل `critical`. `ProcessOutboxJob` صار `ShouldBeUnique` فلا يتداخل تشغيلان.
- **أداء:** `schoolContext` و`academicYears` في الخصائص المشتركة صارت كسولة: إعادة التحميل الجزئي (`only`) لا تستعلم عنها.
- **الواجهة:** `types:check` من 20 خطأ (سابقة) إلى 0: سمة `dir` مكررة على حقول الأرقام (أُبقي `ltr` الفعلي)، تعريف `ion-icon` داخل `React.JSX`، `onBefore` كخاصية `<Form>`، `grade_levels` اختياري، خانة اختبار ناقصة، و`specialization_id` محذوف من القيم الأولية لنموذج التسجيل (النموذج بلا حقل اختصاص — `TECHNICAL DEBT`).
- **الحوكمة:** `composer lint` نُقل من «مسموح» إلى «يسأل» في `.claude/settings.json` (يعيد تنسيق ~240 ملفًا)، وسطر في `CLAUDE.md` يوجّه إلى `vendor/bin/pint --test <files>`. لا مراجع مكسورة في `CLAUDE.md` و`AGENTS.md` و`.cursor/**` و`.claude/**`.
- **لم يُنفّذ (بيئة):** ترقية الحزم الأمنية (`composer audit`: 108 تنبيهًا في 15 حزمة، منها عالية في `laravel/framework` و`symfony/*`) فشلت داخل الـsandbox (لا وصول إلى github.com)؛ أُعيد `composer.lock` كما كان والـvendor متطابق.
- **الاختبارات:** `TimetableWorkbenchPostgreSqlTest` (الاستيراد + السباق) ناجح، `SecurityHeadersTest` 2/2، `PhaseFin*` 26/26، `OutboxPoisonMessagePostgreSqlTest` + `StudentEnrollmentSyncPostgreSqlTest` 8/8، `types:check` 0، البناء ناجح، Pint نظيف على الملفات التي كانت نظيفة. السباق الحقيقي بين اتصالين (القفل) غير مختبر آليًا: الاختبارات داخل معاملة ملفوفة. الحزمة الكاملة: تشغيلان على قاعدة معزولة: الأول 902/61 (الإضافي `LeaveModulePostgreSqlTest::the_pages_render_with_live_data`: إجازة «اليوم» والتشغيل يوم جمعة ← `duration_zero`؛ عيب اختبار مرتبط بالتاريخ، صُحح بيوم عمل)، والثاني على الكود النهائي 904/60 = الخط الأساسي نفسه، لا فشل جديد.

## 2026-12-11 (بعد commit `6c4bd04`) — جدول «المستخدمون» كجدول «المعلمون» (جلسة `35e7b9a5`، لا commit)

- بطلب المالك («كما هو الحال في صفحة المعلمين مع التصفح يمين ويسار»): عاد `/users/list` إلى الجدول الملائم للارتفاع (صفوف بقدر الشاشة، الترقيم تحته، أعمدة تنزلق يمينًا ويسارًا بـ Shift + العجلة واللمس، بلا شريط ظاهر)، وأُزيل نمط الصفحات الثابتة والتمرير الداخلي (`sis-users-table`). إصلاح التمرير المزدوج (`defaultPrevented`) باقٍ.
- تحقّق آلي: 15 صفًا، ترقيم 1–5، Shift + العجلة: −89، −165 … −290 px انزلاقًا. `types:check` 20 (سابقة)، البناء ناجح.
- **الجزء الأسفل المخفي (ملاحظة المالك):** صفّ مستخدم بأدوار كثيرة كان يلتف فيطول، وعدد صفوف الصفحة يُحسب على ارتفاع واحد فيُقطع أسفل الجدول. صارت الأدوار سطرًا واحدًا: حتى 4 فقاعات، وما زاد فقاعة «+N أخرى» تسمّي الباقي في تلميحها (`RoleList`، `MAX_BUBBLES`). تحقّق آلي بثلاثة حسابات بسبعة أدوار: كل الصفوف 42px، الترقيم داخل الشاشة (753 من 804).

## 2026-12-11 (بعد commit `e4db193`) — جدول «المستخدمون»: صفحات ثابتة وتمرير ناعم داخل الجدول (جلسة `35e7b9a5`، لا commit)

- `/users/list`: 25 حسابًا في الصفحة (`fit={false} paged`، `pageSize = perPage` من الخادم)، الجدول يتمرر أعلى/أسفل داخله بارتفاع الصفحة (`calc(100dvh - 10.5rem)`)، شريطا التمرير مخفيان (العجلة وShift + العجلة يعملان)، رأس الجدول ثابت، الترقيم تحته.
- **إصلاح عام:** التمرير الناعم على مستوى الصفحة (`useSmoothWindowScroll`) كان يحرّك جدولًا له تمريره الناعم الخاص (`useSmoothVerticalScroll`) مرة ثانية فيتجاوز ويرتد؛ صار يترك الحدث الذي عالجه الجدول (`defaultPrevented`). تحقّق آلي: 413، 453، 455… بلا ارتداد.
- **الاختبارات:** `UsersPagesPostgreSqlTest` ناجح، `types:check` 20 (سابقة)، البناء ناجح، فحص بصري على قاعدة مؤقتة (حُذفت).

## 2026-12-11 (بعد commit `4747e98`) — نطاق «رئيس القسم» المرحلة 2 (جلسة `35e7b9a5`؛ commit ومرفوع بطلب المالك)

- **الحزمة الكاملة لـ `4747e98`:** 902 اختبارًا، 60 فشلًا = الأعطال السابقة نفسها (مقارنة junit بالخط الأساسي)، لا جديد.
- **صارت مضيّقة بالقسم للحساب المربوط (كانت مرفوضة):** «المراجعة والاعتماد» (سجلات شعب فيها طلاب قسمه)، «لوحة الدرجات»، «التقارير الأكاديمية»، «تكليفات المعلمين» (تكليفات قسمه وتكليفات الفرع كله)، «الإعفاءات» (بلا قائمة طلاب المدرسة لنموذج الاقتراح)، «تقارير الطلاب» `/results/reports` (دخول الطلاب وأرقام الإدخال لشعب طلابه فقط، وأرقام المواد والمدرسين تُخفى). `exams.transcript` (تحويل) و`results.index` (لوحة بلا بيانات) مفتوحتان.
- **مجاميع الشريط الجانبي في «نظام الدرجات»:** صارت لأقسامه (`dashboard` بـ `department_id`). شارات الشريط الأيسر ما زالت مخفية له.
- **ما زال مرفوضًا للمربوط (المرحلة 3):** بقية وحدة «النتائج» (`/results/entry-progress`، `show`، `term`، `transcript`، `sheet`، النشر، الوصول…)، وتصدير ورقة شعبة `exams.gradebook.export`؛ ثم الطلاب والحضور والإجازات.
- **رئيس القسم يرى سجلات قسمه (قرار المالك 2026-12-11):** `GradingQueries::picker` — الحساب المربوط بلا «إدخال أي درجة» ولا «اعتماد» يرى كل شعبة فيها طالب من أقسامه، ومواد مناهج أقسامه (مع ما يدرّسه هو)، قراءةً فقط (الإدخال يُفحص عند الحفظ كما كان، وورقة إدخال الشعبة لا تُفتح له). منفذ جديد `DepartmentViewPort` ← `Infrastructure/Grading/DbDepartmentView`.
- **فقاعات الأدوار:** نقطة سوداء صغيرة بدل الأيقونة؛ كل الفقاعات بعرض واحد (7.75rem، الاسم الطويل بـ«…» وكاملًا في التلميح)؛ عدد الأعمدة بعدد الأدوار حتى 4، فتصطف الأعمدة بين الصفوف.
- **التمرير الأفقي الناعم في الجداول RTL:** Shift + العجلة كان يُهمل حين يسلّمه المتصفح كـ`deltaX` (Chrome)؛ صار يُقرأ في الحالتين واتجاهه نحو نهاية الصف (اليسار). تحقّق آلي: دوران واحد ينزلق تدريجيًا (−107، −165 … −288 px).
- **الاختبارات:** `DepartmentScopePostgreSqlTest` 2/2 (موسّع، ويتحقق أن رئيس القسم بلا اعتماد يرى سجل طلاب قسمه فقط)، ومجموعة النطاق/اللجنة/المستخدمين/الصلاحيات/الدرجات/النتائج 58/58. Pint و PHPStan نظيفان على الملفات الجديدة، `types:check` 20 (سابقة)، البناء ناجح. فحص بصري على قاعدة مؤقتة (حُذفت).

## 2026-12-11 — نطاق «رئيس القسم» (PD-018، المرحلة 1)، الأدوار فقاعات، فترات كـ«مدير النظام»، فاصل الأزرار، تمرير ناعم (جلسة `35e7b9a5`، لا commit)

- **نطاق رئيس القسم (PD-018 ACCEPTED):**
  - **الربط:** في «المستخدمون» أمر «الأقسام» (مجموعة «الأدوار») ونافذة تختار أقسام المدرسة مجمّعة بالفرع؛ عمود «الأقسام» في الجدول («كل المدرسة» إن لم يُربط). `POST /users/accounts/departments` ← `SetUserDepartmentsHandler` (idempotent، outbox `UserAccessChanged`، تدقيق `users.web.account.departments`) يكتب `security.scopes` (`scope_type = 'department'`). بلا migration.
  - **الفرض:** `EnforceDepartmentScope` في مجموعة web بعد `EnforceRoutePermission`. الحساب المربوط (عدا «مدير النظام»): «سجل الدرجات» و«النتائج النهائية» وتصديرها يُضيَّق `department_id` إلى أقسامه (طلب قسم آخر يُرد إلى أقسامه)؛ في «النتائج» تُحذف قراءة النتيجة بالرقم والمعاينة، ويُرفض «القرارات» وقائمة الطلاب الكاملة، ويُفتح الطالب من قسمه فقط؛ «سجل الدرجات» لا يفتح ورقة إدخال شعبة كاملة له؛ صفحة الطالب `/exams/transcript/{id}` لطالب قسمه فقط؛ صفحات «اللجنة» تعرض سجلات شعب فيها طلاب قسمه (والأرقام كذلك)؛ الشريط الجانبي لا يعرض إلا أقسامه وفروعها ومناهجها؛ شارات الشريط الأيسر في «نظام الدرجات» تُخفى له. **كل صفحة أخرى في `exams.*` و`results.*` و`committee.*` تُرفض له (403 برسالة) حتى تتعلم النطاق.** الحساب غير المربوط كما كان.
  - **لم يُغطَّ بعد (المراحل التالية):** صفحات «المراجعة والاعتماد» و«لوحة الدرجات» و«التقارير» و«الإعفاءات/التعديلات» ووحدة «النتائج» (`/results/*`) مرفوضة للمربوط؛ الطلاب والحضور والإجازات غير مقيّدة بعد. مجاميع رئيسية «نظام الدرجات» (عدد الطلاب والسجلات) ما زالت للمدرسة كلها. رئيس القسم بلا إسناد تدريس ولا اعتماد لا يرى سجل درجات أصلًا (قاعدة `picker` القائمة).
- **الأدوار في `/users/list`:** فقاعات في 4 أعمدة، أيقونة الدور الملونة كنقطة.
- **الفترات كـ«مدير النظام»:** في كل صفحات «نظام الدرجات» العنوان («الفصل الاول») شريط كامل وفتراته تحته؛ شريط المخطط فقط عند أكثر من مخطط (`grading-chrome.tsx`)؛ «النتائج النهائية» و«نتيجة الطالب»: الفترة التي تحتها فترات تصير شريطًا (`periodTree`).
- **فاصل بين الزرين:** كل زرّي أيقونة متجاورين (`تحديد الكل` / `إلغاء التحديد` وغيرهما) بينهما مسافة وخط رفيع — في كل البطاقات والنوافذ.
- **التمرير الناعم:** أعلى/أسفل ويمين/يسار في كل صفحة `data-grading-page` (الدرجات، النتائج، اللجنة، المستخدمون) — الجداول والشريط الجانبي والصفحة؛ «النتائج» صارت تستدعي `useSmoothWindowScroll`.
- **الترقيم:** تحقّق بصري: `/users/list` بصفحات (1–4)، الأدوار بصفحتين.
- **الاختبارات:** `DepartmentScopePostgreSqlTest` 2/2 (جديد: الربط، تضييق اللجنة وسجل الدرجات، رفض المراجعة وطالب قسم آخر، الفك، قسم مدرسة أخرى مرفوض، المدير لا يُقيّد، غير المخوّل يُرفض). الحزمة الكاملة: انظر سطر النتيجة أدناه. Pint نظيف على الملفات المعدّلة (عدا `bootstrap/app.php` و`routes/web.php`: أنماط سابقة)، PHPStan نظيف على الملفات الجديدة، `types:check` 20 (سابقة)، البناء ناجح. فحص بصري على قاعدة مؤقتة (`sis_e2e_ui`، حُذفت).

## 2026-12-10 (مساءً) — ترقيم الجداول، الأدوار كقائمة، الشجرة في الشريط الجانبي، «محضر اللجنة»، النص داخل حدوده (جلسة `35e7b9a5`، لا commit)

- **الترقيم (المالك: «اريد باجينيشن للجداول»):** السبب أن `fit={false}` يعرض كل الصفوف بلا صفحات. صفحات الجدول الواحد (المستخدمون، الأدوار، دليل الصلاحيات، حسابات المعلمين، سجل النشاط، التبليغات، تقارير اللجنة، المتابعة والتدقيق) صارت `fit` كـ«نظام الدرجات» (صفحات بقدر ارتفاع الشاشة). الصفحات ذات الجداول المتراصة (اللجان والأعضاء، المواعيد، لوحة اللجنة، تبليغاتي) تأخذ الخيار الجديد `paged` في `AttendanceTable` (صفحات بحجم `pageSize`).
- **عمود «الأدوار»:** قائمة مرتبة (مدير النظام، الأدوار الوظيفية، المخصصة، الحزم) سطرًا لكل دور مع أيقونته الملونة؛ الدور الموقوف معلَّم؛ الدور المكرر (مدرستان) يظهر مرة (`RoleList` في `role-chooser.tsx`).
- **تنظيم الشجرة (صورة المالك):** في الشريط الجانبي لـ«نظام الدرجات» كل فرع عنوان وتحته اختصاصاته، وكل صف عنوان وتحته شعبه عند اختيار أكثر من صف (`nest` في `usePlaceFilters`)؛ العنوان يختار أو يلغي كل ما تحته. «المخطط الدراسي» في النتيجة المفتوحة: الفترات تحت شريط المخطط بمستوى أعمق.
- **«محضر اللجنة» (`/committee/minutes`، صلاحية `committee.reports`):** ورقة رسمية بشكل نتيجة الطالب: الترويسة والشعار، بيانات اللجنة والأمر الإداري، أعضاء في الخدمة (الرئيس أولًا)، موقف السجلات، موقف المدرسين، السجلات المعادة للتصحيح، المواعيد، قرارات اللجنة (تُكتب في الصفحة قبل الطباعة ولا تُحفظ)، وخانة توقيع وتاريخ لكل عضو. الطباعة وحدها من إطار مخفي (`printSheet` نُقلت إلى `resources/js/lib/print-sheet.ts` ويستعملها «نتيجة الطالب» أيضًا).
- **النص داخل حدوده (المالك):** في الصفحات ذات `data-grading-page` (الدرجات، النتائج، اللجنة، المستخدمون) عناوين بطاقات الشريط الجانبي تلتف بخط أصغر، و«إظهار الأعمدة — …» سطران: العنوان ثم اسم الجدول بخط أصغر؛ أزرار الأدوار في النوافذ تلتف.
- **الاختبارات:** `CommitteePostgreSqlTest` + `UsersPagesPostgreSqlTest` + `PermissionCatalogEnforcementPostgreSqlTest` 12/12 (أُضيف فحص المحضر ورفضه للمدرس)، `PermissionCatalogTest` 5/5، Pint و PHPStan نظيفان، `types:check` 20 خطأ كلها سابقة في ملفات أخرى، `npm run build` ناجح. فحص بصري بـ Chrome على قاعدة مؤقتة (`sis_e2e_ui`، حُذفت): المحضر، الأدوار مع الترقيم، شجرة الاختصاص، لوحة اللجنة — بلا أخطاء JS. `architecture:validate --fitness`: التحذيرات السابقة نفسها (نتائج أوامر Users، composer audit). الحزمة الكاملة: NOT RUN.
- **لم يُنفّذ:** نطاق «رئيس القسم» على قسمه (PD-018 مقترح، ينتظر المالك).

## 2026-12-10 — تصحيحات «المستخدمون» والوحدة 3 «اللجنة الامتحانية» (جلسة `35e7b9a5`)

- **تصحيح «المستخدمون» (ملاحظات المالك):**
  - **الصفحات التي لا تُفتح:** «الأدوار» و«دليل الصلاحيات» سقطتا بخطأ React #185 (حلقة تحديث): صفوف مصفّاة تُبنى من جديد كل رسم ← يتغير التحديد ← يُعاد تسجيل الشريط. الإصلاح `useMemo`، وكذلك `edit: []` ثابت في الرئيسية.
  - **التبويبات:** قائمة واحدة `GRADING_LAYOUT_PREFIXES` (`/exams`، `/users`، `/committee`) في `titlebar-ssot.ts` تعطي شكل «نظام الدرجات» نفسه: مجموعات مفصولة، تبويبات Word، نوافذ في الوسط. استُعملت في `title-bar-ribbon.tsx` و`app-sidebar-header.tsx` بدل `/exams` المكتوب يدويًا.
  - **التمرير:** `SystemModulePage` يستدعي `useSmoothWindowScroll` (تمرير ناعم يمين/يسار وأعلى/أسفل).
  - **الترقيم:** يظهر حين تزيد الصفحات على واحدة، كبقية الصفحات.
  - **تلوين الحقول:** أصناف `sis-col-tint--*` (هوية، دخول، تواصل، صلاحيات، ارتباط، وقت، عدد) بنسبة 7–9% من رموز الحالة المعتمدة.
  - **الأدوار:** `RoleChooser` يجمعها حسب النوع (مدير النظام، وظيفية، مخصصة، حزم) بأيقونة ولون لكل دور، مع «الكل» و«لا شيء» للمجموعة وللكل. فلتر الأدوار في الشريط الجانبي بعناوين أنواع و«تحديد الكل». الأدوار مرتبة: المدير، الوظيفية، المخصصة، الحزم.
  - `--chip` معرّف للنوافذ.
- **الوحدة 3:** التفاصيل في `docs/examis/EXAMIS-CHANGELOG.md` (102) وDEC-081، T-0241.
  - 9 صفحات `/committee/*`، وفرض مواعيد الإدخال على المدرسين (PD-016).
  - عنصران في الشريط الجانبي: «اللجنة الامتحانية» و«تبليغات اللجنة».
- **الاختبارات:**
  - الحزمة الكاملة: **900 اختبار، 60 فشلًا**، وهي المجموعة السابقة نفسها.
  - `CommitteePostgreSqlTest` 3/3، `UsersPagesPostgreSqlTest` 5/5.
  - **فحص Chrome headless** على قاعدة مؤقتة (حُذفت): صفحات المستخدمين الست واللجنة التسع تُفتح بلا أخطاء JS. لقطات للشريط والنوافذ (الأدوار، مصفوفة الصلاحيات).
- **`sis`:** migration اللجنة مطبّقة بعد نسخة `sis-before-committee-20261210.dump`.

## 2026-12-09 — الوحدة 2: صفحة «المستخدمون والصلاحيات» (`/users`) وحسابات المعلمين (جلسة `35e7b9a5`)

- **قاعدة البيانات:** migration `2026_12_09_120000_add_account_fields_to_users_and_roles`.
  - `users`: username (فريد بلا حالة أحرف)، phone، staff_code (فريد)، status (1/2)، must_change_password، last_login_at، updated_by. صار email اختياريًا.
  - `security.roles`: is_active، updated_at.
  - `security.user_roles`: assigned_by، ended_by.
  - blueprint محدّث.
- **الخادم (Domain/Application/Infrastructure/Users):**
  - `AccountRules` (قواعد الحقول) و`AdministratorGuard`: لا يوقف المدير نفسه، ولا يُنهى آخر مدير، ودور مدير النظام ثابت.
  - 9 أوامر بمعالجاتها: حفظ حساب، تفعيل/إيقاف، كلمة مرور (مؤقتة تُعرض مرة واحدة أو مكتوبة)، إضافة/إنهاء أدوار (الدور المُنهى يبقى بتاريخه)، إنهاء الجلسات، حفظ دور، إيقاف دور، صلاحيات دور، إنشاء حسابات المعلمين.
  - منفذ قراءة واحد، ولا N+1: أدوار الصفحة في استعلام واحد.
- **الصلاحيات:**
  - 18 مسارًا جديدًا مربوطة بالكتالوج.
  - `DatabaseAuthorizationService`: الحساب الموقوف لا يملك شيئًا، والدور الموقوف لا يمنح شيئًا.
  - تُمسح ذاكرة صلاحيات المستخدمين المتأثرين بعد كل تغيير.
- **الدخول:**
  - بالبريد أو اسم المستخدم (`Fortify::authenticateUsing`)، والحساب الموقوف يُرفض بسببه.
  - `EnsureAccountUsable`: الموقوف يُخرَج عند طلبه التالي، ومن يجب أن يغيّر كلمة المرور لا يصل إلا لصفحتها.
  - آخر دخول يُسجَّل.
  - في صفحة الدخول تغيّرت التسمية ونوع الحقل فقط.
- **الواجهة:**
  - `SystemModulePage` + `useSystemModuleRibbon` (`components/sis/system-module-page.tsx`): هيكل «نظام الدرجات» نفسه، مصدرًا واحدًا للوحدات الجديدة دون تعديل ملفات الدرجات والنتائج.
  - ست صفحات: الرئيسية (بطاقات ملونة وشريط نسب)، المستخدمون (جدول بصفحات من الخادم، نوافذ الإضافة والتعديل وكلمة المرور والأدوار وكلمات المرور المؤقتة)، الأدوار (مصفوفة صلاحيات لكل وحدة ومجموعة، تحديد الكل لكل وحدة، بحث)، دليل الصلاحيات، حسابات المعلمين، سجل النشاط.
  - عنصر في الشريط الجانبي ضمن «الشؤون الإدارية».
  - أُضيف نوع `password` إلى `RegistryTextField` (إضافة فقط).
- **الاختبارات:**
  - `UsersPagesPostgreSqlTest` **5/5**.
  - الحزمة الكاملة على قاعدة معزولة (حُذفت): **897 اختبارًا، 60 فشلًا**، وهي المجموعة نفسها تمامًا كخط أساس الوحدة 1، فلا تراجع.
  - phpstan 0 على كل الملفات الجديدة. pint نظيف.
  - `types:check`: 20، وهي السابقة نفسها، ولا جديد.
  - `npm run build` نجح.
  - المتصفح: `NOT RUN`.
- **قاعدة `sis`:**
  - نسخة احتياطية `storage/app/backups/sis-before-users-accounts-20261209.dump`.
  - الـ migration طُبّقت بـ `--path`. بنك الأسئلة باقٍ معلّقًا.
  - أُنشئ **91 حساب معلم** (PD-015): موقوفة، إلزام تغيير كلمة المرور، مرتبطة بسجلاتها، دور «مدرس» في المدرسة 1. صار عدد المستخدمين 96.

## 2026-12-09 — الوحدة 1 من «المستخدمون والصلاحيات» و«اللجنة الامتحانية»: كتالوج الصلاحيات (جلسة `35e7b9a5`)

- **الطلب:** صفحتا «اللجنة الامتحانية» و«المستخدمون» (PD-013..PD-017). هذه الوحدة الأولى: الخادم فقط، بلا واجهة وبلا migration.
- **`PermissionCatalog`** (`app/Security/Authorization/`): 227 صلاحية في 27 وحدة ومجموعاتها، بأسماء عربية.
  - 103 صلاحية وحدة موجودة سابقًا، و124 صلاحية دقيقة جديدة (إجراء لكل صفحة، استُخرجت من قراءة 655 مسارًا).
  - 297 مسارًا صار يتطلب صلاحية دقيقة (`ROUTES`). علامة «حساسة» لـ41 صلاحية.
  - 9 أدوار وظيفية: مدير النظام، المعاون العلمي، المعاون الإداري، معاون شؤون الطلبة، رئيس القسم، مدرس، الكاتب، رئيس اللجنة الامتحانية، عضو اللجنة. ولأدوار الوحدات الـ47 القديمة أسماء عربية.
- **`EnforceRoutePermission`** (مجموعتا web وapi):
  - يفرض الصلاحية الدقيقة **فوق** الفحوص الموجودة، فلا يُضعف أي فحص.
  - الرفض: JSON (`security.permission_denied`) أو رجوع بخطأ في Inertia أو صفحة 403، ويُسجَّل في سجل الأمن.
  - يتجاوز الصلاحية التي لم تُبذر بعد في القاعدة، فقاعدة قديمة تعمل كما كانت.
  - مفتاح الإيقاف: `SECURITY_FINE_PERMISSIONS=false`.
- **`SecurityPermissionSeeder::run()`** أعيدت كتابته بقراءة وإدراج جماعيين:
  - الدور يأخذ صلاحيات وحداته الدقيقة **عند ظهورها فقط**، فلا يعيد البذر ما نزعه المدير.
  - `EXTRA_PARENTS` للحالات التي يفحصها اليوم إذن وحدة أخرى، وكشفتها الاختبارات: العطل (organization/enrollment)، تطبيق المنهج على التسجيلات (enrollment)، ورقة النتائج (grades).
  - مسارات النشر تُركت لمعالجاتها، فهي تفحص `results.publish` بنفسها وتعطي أسبابها.
- **`sis:grant-role {user} {role=system_admin}`**: أمر لمنح دور من سطر الأوامر، بهِ يُصنع أول مدير نظام.
- **اكتُشف:** `admission.view`/`manage` و`organization.schools/directorates.manage` غير موجودة في `Permission::all()`. عولج ذلك في `PermissionCatalog::modulePermissions()` دون تعديل `Permission::all()`.
- **الاختبارات:**
  - Unit `PermissionCatalogTest` **5/5**.
  - `PermissionCatalogEnforcementPostgreSqlTest` **4/4**: البذر، النزع يبقى نزعًا بعد إعادة البذر، الصلاحية غير المبذورة لا تحجب، المفتاح.
  - الحزمة الكاملة pgsql على قاعدة معزولة `sis_test_u1` (حُذفت): **891 اختبارًا، 60 فشلًا**، وهي المجموعة نفسها تمامًا مع المفتاح مطفأً، فلا تراجع من هذه الوحدة.
  - الـ60: مجموعة G1 السابقة (GradeEntrySheet، GradeReviewWeb، GradesResultsPickers، ResultPublicationWeb، TermResultSheet، YearResultSheet، GradeIdempotencyPayload)، وGraduation وPhasePt المعروفان، وLeaveDemoSeeder (اسم القاعدة المعزولة)، وPhaseUiResTermResultsPage ×2 (`NOT VERIFIED` كسابق، لا علاقة لها بالصلاحيات).
  - التشغيل الأول كشف 14 تراجعًا وأُصلحت كلها، ثم 56/56 بعد الإصلاح.
  - phpstan على الملفات الجديدة: 0. pint نظيف. `architecture:validate --fitness`: لا بند من هذه الوحدة (البنود السابقة فقط).
- **قاعدة `sis`:**
  - نسخة احتياطية `storage/app/backups/sis-before-permission-catalog-20261209.dump`.
  - رفض مصنّف الأمان أن تمنح الجلسة `system_admin` على القاعدة الحية، **فشغّل المالك** `php artisan sis:grant-role 1 system_admin` بنفسه (يبذر الكتالوج أولًا). تحقّق قراءةً: 227 صلاحية، 56 دورًا (9 وظيفية)، المستخدم 1 = 227، المستخدم 4 = 10.
- **انجراف Git:** جلسة EXAMIS `0bfff212` عملت commit `f2176f7` ورفعته إلى `origin/V2`، **وضمّ نسخة مبكرة من `PermissionCatalog.php`** (كان غير متتبع وقتها). النسخة لا تُستعمل في ذلك الـ commit، والنسخة الحالية معدّلة بعده. لم يُعَد كتابة الـ commit.

## 2026-11-28 — صفحة المنهج (`/curriculum/curricula/{id}`): شريط تمرير أفقي رفيع (جلسة `5e7bb484`)

- `app.css`: صنف جديد `sis-scroll-x-thin` — شريط أفقي 4px (Mist، ويصير Steel عند المرور عليه) يظهر فقط حين يزيد عرض المحتوى، مع تمرير سلس (`scroll-behavior: smooth`، يتوقف مع `prefers-reduced-motion`) و`overscroll-behavior-x: contain`. الشريط العمودي يبقى مخفيًا. في Firefox يُستعمل `scrollbar-width: thin`.
- طُبّق على جدول مواد المنهج (`curriculum-sheet.tsx`، فيظهر أيضًا في صفحة «كل المناهج») وعلى جداول `DataTable` داخل صفحة المنهج فقط (الصنف `sis-curriculum-detail` على الغلاف).
- **إصلاح بعد ملاحظة المالك:** صفحة المنهج لم تكن تتمرر عموديًا أصلًا (المحتوى مقصوص)، لأن `.sis-page-surface:has(.sis-admission-page) > .sis-admission-page { overflow: hidden }` (0,3,0) كانت تغلب `sis-scroll-hidden`. الحل: صنف جديد `sis-scroll-y-thin` (شريط عمودي 6px ظاهر على اليسار في RTL، تمرير سلس) بدل `hiddenScroll` على غلاف `curriculum-detail.tsx`. صار وزن الصنفين أربعة أصناف (0,4,0)، لأن `.sis-students-page .sis-admission-drafts-table__scroller { scrollbar-width: none }` كانت تُخفي الشريط الأفقي.
- `npm run build` نجح. `tsc`: لا أخطاء جديدة (20 قديمة).
- فحص Chrome headless على صفحة ثابتة بالـ CSS المبني والأصناف نفسها: `overflow-y: auto`، شريط عمودي 6px، `scroll-behavior: smooth`؛ الأفقي 4px عند المحتوى الأعرض. الصفحة الحية ببياناتها: `NOT RUN`.
- **تنقّل سلس (طلب المالك):** غلاف صفحة المنهج يستعمل `useDragScroll` الموجود (كما في نافذة «إنشاء منهج»): سحب المحتوى بالفأرة/اللمس مع انزلاق يتباطأ بعد الإفلات، عجلة تنزلق إلى موضعها، ولا يُختار شيء بعد سحب. الحقول والأزرار والروابط والتسميات لا تبدأ سحبًا. الغلاف `tabIndex=-1` ويأخذ التركيز عند الفتح (إن لم يكن شيء آخر مركّزًا) فتعمل الأسهم وPage Up/Down وHome/End مباشرة. أثر جانبي: تحديد نص الجدول بالسحب لم يعد ممكنًا في هذه الصفحة. `tsc` لا جديد، `npm run build` نجح، السلوك في المتصفح `NOT RUN`.

## 2026-11-28 — «المعلمون»: الرقم التعريفي، القفل، الشهادة، أعمدة التدريس؛ تصفير واستيراد 91 معلمًا من cyber_security (جلسة `5e7bb484`)

- **cyber_security: قراءة فقط.** سكربت في مجلد الجلسة المؤقت قرأ `grade_teachers` (+ فك تشفير الرمز بمفتاح ذلك التطبيق) و`grade_subject_teachers` بـ SELECT فقط، عبر PHP 8.5. لم يُعدَّل فيه شيء.
- **قاعدة البيانات:** migration `2026_11_28_110000_add_degree_and_access_lock_to_teachers`: `teachers.teachers.degree` (1–6) و`access_locked` (false). **طُبّقت على `sis` بـ `--path`** (بنك الأسئلة باقٍ معلّقًا). blueprint محدّث.
- **الخادم:**
  - `TeacherCodeGenerator`: رمز بالشكل XXXX-XXXX يبدأ بـ T، بأبجدية cyber_security.
  - `AssignTeacherNewCode*`: «تعيين رقم جديد» عبر `ChangeTeacherEmployeeCodeHandler`.
  - `SetTeachersAccessLock*`: «قفل» / «فتح القفل» لعدة معلمين.
  - `TeacherDegree` + `degree` في `UpdateTeacher`.
  - قراءة الجدول تضيف لكل إسناد: `role`، `subject_type`، `hours`، `assistant_names` (`TeachingAssistantMatcher`)، ولكل معلم `total_hours`.
  - مساران جديدان: `teachers.new-code` و`teachers.access-lock`.
- **الواجهة (`teachers/index.tsx`، `ar.ts`):**
  - أعمدة جديدة: الشهادة، اللقب العلمي، نوع التعيين، الصف، الشعبة، الحصص الإجمالية.
  - «المواد المسندة» تعرض نوع المادة، ومع التوسيع المدرس المساعد.
  - «الرقم الوظيفي» صار «الرقم التعريفي»، وتظهر علامة قفل بجانبه.
  - «تحرير»: «تعيين رقم جديد» (مع تأكيد) و«قفل» بدل «الجدول الدراسي».
  - حقل الشهادة في نافذة التعديل. وُسم نوع التعيين في عمود الحالة أُزيل لأنه صار عمودًا مستقلًا.
- **البيانات في `sis`:**
  - حُذف الـ 21 معلمًا التجريبيون عبر `PostgresSafeDeleter::deleteMany('teacher', 1, …)` (لم يكن لهم ما يمنع الحذف).
  - العدادات أُعيدت إلى 1.
  - استُورد 91 معلمًا عبر `RegisterTeacherHandler` (المدرسة 1، السنة 1)، بالاسم مقسّمًا (عبد/أبو مع الكلمة التالية) والرقم التعريفي والتخصص والحالة «نشط».
  - التحقق: 91/91 مطابقة للمصدر، 0 فروق. الإسنادات الـ 34 لم تُستورد بقرار المالك.
- **الاختبارات:**
  - `TeachersCodeLockDegreePostgreSqlTest` جديد: 5/5.
  - `--filter "Teacher|Curriculum"` على قاعدة مؤقتة `sis_test_tch`: 124/128. الفاشلة الثلاث `GradeEntrySheetPostgreSqlTest` سابقة (PR-07).
  - `tsc`: لا جديد (20). `npm run build` نجح.
  - `architecture:validate`: لا مخالفة جديدة. `UpdateTeacherHandler` 11 كما في HEAD.
  - المتصفح: `NOT RUN`.

## 2026-11-28 — عنوان المنهج سطر نصي واحد؛ حدود لكل خلايا جدول المواد (جلسة `f3e0d7ae`)

- **واجهة فقط.** `curriculum-sheet.tsx`: صفحة المنهج وصفحة «كل المناهج».
- **العنوان:**
  - صار نصًا بلا كارت ولا خلفية ولا إطار، على سطر واحد بهامش علوي وسفلي قليل: «الفرع : … الاختصاص : … الصف : … الشعبة : …».
  - مربع «تحديد المنهج» في بداية السطر.
- **جدول المواد: حدود داخلية لكل الخلايا:**
  - قواعد محلية للجدول (`sis-curriculum-sheet-grid`، `<style>` في المكوّن، دون `app.css`): `border-collapse: collapse` وحد 1px لكل `th` / `td`.
  - رأس الجدول بحدود فاتحة على خلفيته الداكنة. القاعدة مكررة الصنف لتتغلب على قاعدة الصفحة `:is(…):not(.sis-curriculum-page)` ذات `!important`.
- **التحقق:**
  - `tsc`: لا جديد (20).
  - `npm run build` نجح.
  - فحص حي (عرض فقط): العنوان سطر واحد، وحدود رأس الجدول `rgba(255,255,255,.35)`، والجسم بحدوده.
  - اختبارات PHP: `NOT RUN` (لم يتغير الخادم).

## 2026-11-28 — «عدد المواد» سقف، فتح المنهج الجديد، ألوان فريدة، «تحرير» الأصلي و تصفح سلس في «كل المناهج» (جلسة `f3e0d7ae`)

- **«عدد المواد» سقف (بلا قاعدة بيانات جديدة):** مواد المنهج لا تتجاوز العدد إلا بتغيير العدد. يُرفض التجاوز بـ`curriculum.subjects_exceed_planned` في:
  - الإنشاء: `CreateCurriculumGuard` بالمعامل `subjectCount`.
  - «تعديل منهج»: `UpdateCurriculumWithTeachersHandler`.
  - ربط مادة منفردة: `LinkCurriculumSubjectGuard`.
  - إعادة تفعيل سطر: `ReactivateCurriculumSubjectHandler`.
  - إنقاص العدد تحت المواد الموجودة: `UpdateCurriculumGuard`.
  - النافذة: لا تضيف أكثر من المتبقي (مع رسالة)، ولا تسمح بالحفظ إذا تجاوزت.
- **بيانات قائمة:** منهج «السياحة والفندقة — الاسكان الفندقي — الاول» (id 4) فيه 12 مادة و«عدد المواد» 10، من قبل القاعدة. لم يُعدَّل، ويحتاج قرار المالك: رفع العدد أو إزالة مادتين.
- **الإنشاء:** بعد الحفظ يفتح المنهج الجديد في صفحته `/curriculum/curricula/{id}` (`storeCurriculum` يحوّل إلى `curriculum.show`).
- **ألوان فريدة:**
  - لكل منهج لون خاص من معرّفه (`curriculumColor`: درجات اللون بالزاوية الذهبية)، في كارته وجزئه من الشريط ونقطة المفتاح وكارته في «كل المناهج».
  - `ModuleOverview` / `OverviewCard`: `color` اختياري يغذي `--card-hue` / `--card-fill`.
- **«كل المناهج»:**
  - مسافة 2.5rem بين المناهج.
  - العنوان عاد داكنًا، تراجعًا عن العنوان الفاتح.
  - تبويب «تحرير» الأصلي:
    - إجراءات: الاختصار واللون (معطل للمنهج)، عرض، تعديل، إلغاء التحديد، حذف بتأكيد.
    - حالة: تصفية بالعدد.
    - توزيعات: نشط/غير نشط يغيران حالة المنهج المحدد، والأنواع معطلة.
    - توزيع سابق.
  - التصفح: سحب بالفأرة أو اللمس مع انزلاق، وعجلة سلسة (`useDragScroll`).
  - شريط تمرير رأسي رفيع جدًا (4px) على اليسار، عبر `<style>` محلي للصفحة دون `app.css`.
- **التحقق:**
  - pg `Curriculum|TeachersTeaching|SafeDelete`: 52/52، منها اختبار جديد `a_curriculum_never_has_more_subjects_than_its_stated_number`.
  - ثلاثة اختبارات قديمة رُفع فيها «عدد المواد» إلى 2، لأنها كانت تربط مادتين بعدد 1.
  - `architecture:validate`: لا جديد.
  - `tsc`: لا جديد (20).
  - `npm run build` نجح.
  - فحص حي (عرض فقط):
    - 5 ألوان كارتات مختلفة، والفاصل بين المناهج 40px.
    - السحب حرّك 672–766px.
    - عرض الشريط 4px و`clientLeft` 4، أي على اليسار. في Chromium بلا الخيار `--hide-scrollbars`.
    - نافذة الإنشاء بعدد 1 ومادتين: أُضيفت مادة واحدة «1 من 1».
  - الإنشاء الفعلي والتحويل: في الاختبار فقط، لم يُنشأ شيء في `sis`.

## 2026-11-28 — «كل المناهج»: سكرول مخفي، ألوان الكارتات، تحديد منهج وتعديله (جلسة `f3e0d7ae`)

- **السكرول:** الصفحة تمرّر أعلى وأسفل بلا شريط ظاهر (`sis-scroll-hidden`، مع `flex: 1 1 0; min-height: 0; overflow-y: auto`).
- **الألوان:**
  - كل منهج بلون كارته في النظرة العامة. اللون ثابت بالمعرّف (`curriculumTone`)، واستُعمل في النظرة العامة أيضًا.
  - الخلفية `--card-hue` بنسبة `--card-mix` من نطاق ألوان الكارتات (`sis-leave-cards`) دون تعديل `app.css`.
  - العنوان (الفرع، الاختصاص، الصف، الشعبة) صار فاتحًا من لون المنهج: 22%، بإطار 40%.
  - مجموع الساعات بخلفية فاتحة من لون المنهج (12%).
  - صفحة المنهج المفردة بقيت بعنوانها الداكن.
- **التحديد والتعديل:**
  - مربع «تحديد المنهج» في عنوان كل منهج، منهج واحد في كل مرة، والمحدد بإطار Oxford.
  - «تحرير»: عرض، تعديل، إلغاء التحديد.
  - «تعديل» يفتح نافذة «تعديل منهج» نفسها على الصفحة.
  - الخادم يرسل `subjectOptions` و`filterOptionsByYear` و`teacherOptionsByYear` و`authorization.canManage`.
- **التحقق:**
  - `--filter Curriculum` على قاعدة pg مؤقتة: 42/42.
  - `architecture:validate`: لا جديد.
  - `tsc`: لا جديد (20).
  - `npm run build` نجح.
  - فحص حي (عرض فقط):
    - التمرير: scrollHeight 1378 مقابل 910، والعجلة حرّكت 468، وعرض الشريط 0.
    - ألوان المناهج ظاهرة.
    - تحديد منهج الزراعي → «تحرير ← تعديل» فتح النافذة معبأة → «إلغاء». لم يُحفظ شيء.

## 2026-11-28 — النظرة العامة تفتح على كل المناهج؛ صفحة «كل المناهج» بشكل صفحة المنهج (جلسة `f3e0d7ae`)

- **النظرة العامة `/curriculum/curricula/overview`:**
  - تفتح على كل المناهج (كل السنوات)، كل منهج بكارت، والشريط ظاهر في الأعلى بتخطيط «الحضور».
  - `index`: مسار النظرة العامة بلا `academic_year_id` ولا `all_curricula` يعني `all_curricula`.
  - الفلاتر المخزنة من القائمة لا تضيّقها عند الفتح (`readStoredFilters`).
  - اختيار فلتر يعود إلى سنة محددة كما كان.
- **«كل المناهج» (أيقونة النظرة العامة، وزر «الصفحة الرئيسية» في صفحة المنهج):**
  - صفحة جديدة `GET /curriculum/curricula/all` (`curriculum.curricula.all`، `CurriculumPageController::allCurricula`، صفحة `curriculum/curricula-all`).
  - تعرض كل منهج كما في صفحته: العنوان، الجدول، الاكتمال والمواد والحالة، مجموع الساعات.
  - الترتيب: السنة (الأحدث أولًا)، ثم الصف، ثم الاسم. عشرة مناهج في الصفحة مع ترقيم، وقراءتان لكل منهج.
  - سجل `security_audit` بنوع `curriculum.web.curricula.all`.
- **إعادة استخدام:**
  - `CurriculumSheet` / `CurriculumPlaceHeading` / `CurriculumPlaceStatus` (`curriculum-sheet.tsx`) يستعملها صفحة المنهج وصفحة «كل المناهج».
  - في الخادم: `subjectRowsById` و`linkedSubjectRows`، و`show` يستعملهما.
  - حُذفت `visitCurriculaListUnfiltered` وصفحة الكارتات بلا شريط.
- **التحقق:**
  - `--filter Curriculum` على قاعدة pg مؤقتة: 42/42.
  - `architecture:validate`: لا جديد.
  - `tsc`: لا جديد (20).
  - `npm run build` نجح.
  - `pint --test` على المتحكم يفشل بالقواعد نفسها في نسخة HEAD (قديم، لم يُصلح هنا).
  - فحص حي (عرض فقط):
    - مع فلتر مخزن «الزراعي» فتحت النظرة العامة على 3 كارتات و3 أجزاء في الشريط.
    - «كل المناهج» → `/curriculum/curricula/all` بثلاثة مناهج كاملة.
- **TECHNICAL DEBT:** صفحة «كل المناهج» تقرأ سطور كل منهج ومدرسيه منفردة. محدودة بعشرة في الصفحة؛ استعلام مجمّع لاحقًا إن كثرت المناهج.

## 2026-11-28 — شريط لكل منهج، صفحة «كل المناهج»، «تحرير» على الكارتات، فلاتر صفحة المنهج في مكانها (جلسة `f3e0d7ae`)

- **شريط النظرة العامة (كما في «الحضور»):**
  - جزء لكل منهج بلون كارته، طوله بنسبة اكتماله.
  - المفتاح يعرض كل منهج («الاختصاص — الصف») ونسبة اكتماله.
  - `ModuleOverview`: للجزء `share` اختياري، يُعرض بدل حصته من المجموع.
  - الألوان والترتيب من `orderedCurricula`.
- **«كل المناهج»:** صفحة مستقلة (`/curriculum/curricula/overview?all_curricula=1`) تعرض كل المناهج (كل السنوات)، كل منهج بكارت، بلا شريط.
- **«تحرير» على الكارتات:**
  - عاد تبويب صفحة المناهج الأصلي.
  - «حالة» و«توزيع سابق» تصفّي الكارتات، وتعدّ المناهج: الحالة بحالة المنهج، والنوع إذا كان في المنهج مادة من ذلك النوع (`curriculumFilterRow`).
  - أوامر الإجراءات والتوزيعات تحتاج مواد محددة، فهي معطلة في الكارتات.
- **صفحة المنهج — «الصفحة الرئيسية»:**
  - الفلاتر تعمل على الصفحة نفسها: كل اختيار يعرض المنهج الذي له تلك القيمة، ويحافظ على بقية مكان المنهج المعروض قدر الإمكان (`curriculumForFilter`).
  - إن لم يوجد منهج يظهر تنبيه «لا يوجد منهج بهذه الفلترة».
  - الخادم يرسل `curriculumPlaces`: مكان كل منهج في كل السنوات، حتى 100.
  - «كل المناهج» تفتح صفحة الكارتات.
  - حُذفت `visitCurriculaList`.
- **صفحة المنهج — سطور الحالة:** الاكتمال والمواد والحالة صارت ثلاثة أسطر.
- **التحقق:**
  - `--filter Curriculum` على قاعدة pg مؤقتة: 42/42.
  - `architecture:validate`: لا جديد.
  - `tsc`: لا جديد (20).
  - `npm run build` نجح.
  - فحص حي (عرض فقط):
    - جزءان في الشريط (25% و50%)، وصفحة «كل المناهج» بكارتين بلا شريط.
    - «تحرير»: الكل 2، نشط 2، عملي 1.
    - الفرع «الزراعي» في صفحة المنهج 1 → `/curriculum/curricula/2`.
    - الصف «الأول» → تنبيه، وبقيت الصفحة.
    - عرض كارت المنهج 166 مقابل 182 في الحضور، لأن المفتاح أعرض.

## 2026-11-28 — نظرة المناهج بتنسيق «الحضور»؛ إلغاء تحديد المنهج و«تحرير» الكارتات (جلسة `f3e0d7ae`)

- **واجهة فقط.** يلغي «تحديد منهج» من الوحدة السابقة بطلب المالك.
- **التنسيق والتخطيط:**
  - كارتات «المناهج» بتنسيق `/attendance/overview` وترتيبه: الكارت الافتراضي، أربعة في الصف، متساوية الحجم. أُزيل `wideCards`.
  - الشريط والمفتاح و«كل المناهج» على الجانب.
- **أُزيل:**
  - مربع التحديد وإطاره، وخيارات `selectedKeys` / `onToggleSelect` / `selectLabel` من `ModuleOverview`.
  - مجموعة «تحرير» للنظرة العامة؛ التبويب صار فارغًا في الكارتات.
  - فتح نافذة التعديل بـ`?edit=1&back=…`.
  - مفتاحا الترجمة `selectCurriculum` و`selectCurriculumFirst`.
- **«كل المناهج»:** يعرض كل منهج بكارت (`?all_curricula=1`).
- **التحقق:**
  - `tsc`: لا جديد (20).
  - `npm run build` نجح.
  - فحص حي (عرض فقط):
    - كارتات الحضور 182×115.
    - كارتات المناهج متساوية 180×172 (أعلى لأن فيها خمسة أسطر).
    - لا مربعات تحديد.
    - «كل المناهج» → كارتان.
    - «تحرير» بلا أوامر.
  - اختبارات PHP: `NOT RUN` (لم يتغير الخادم).

## 2026-11-28 — نظرة المناهج: الفلاتر على الكارتات، «كل المناهج» كارتات، تحديد منهج وتعديله من «تحرير» (جلسة `f3e0d7ae`)

- **واجهة فقط.**
- **صفحة المنهج:** سطور الاكتمال والمواد والحالة صارت تحت الجدول وفوق مجموع الساعات.
- **الفلترة:**
  - فلاتر «الصفحة الرئيسية» (السنة، الصف، الفرع، الاختصاص) تعمل على الكارتات.
  - في نظرة المناهج تبقى على `/curriculum/curricula/overview` (`basePath` للنظرة العامة)، والكارتات والشريط تُصفّى بها (`overviewCurricula`).
  - من صفحة المنهج تفتح الكارتات مفلترة.
- **«كل المناهج»:** الزر والرابط يعرضان كارتات كل المناهج على النظرة العامة (`?all_curricula=1`).
- **تحديد منهج:**
  - مربع تحديد في زاوية كل كارت، والكارت المحدد بإطار Oxford. النقر على الكارت ما زال يفتحه (`ModuleOverview`: `selectedKeys` / `onToggleSelect` / `selectLabel`).
  - «تحرير» في النظرة العامة: عرض، تعديل، إلغاء التحديد.
  - «تعديل» يفتح صفحة المنهج بنافذة «تعديل منهج» مفتوحة (`?edit=1&back=…`)، والإغلاق أو الحفظ يعيد إلى الكارتات.
- **التحقق:**
  - `tsc`: لا جديد (20).
  - `npm run build` نجح.
  - فحص حي (عرض فقط، بلا حفظ):
    - كارتان في النظرة.
    - «كل المناهج» → `?all_curricula=1`.
    - الفرع «الزراعي» → كارت واحد، والرابط بقي على النظرة العامة.
    - تحديد الكارت → «تحرير ← تعديل» → النافذة → «إلغاء» عاد إلى النظرة العامة.
    - صفحة المنهج بالترتيب الجديد.
  - اختبارات PHP: `NOT RUN` (لم يتغير الخادم بعد تشغيلها السابق: 42/42).

## 2026-11-28 — صفحة المنهج: تفتح بلا شريط، «الصفحة الرئيسية» الأصلية، كارت واحد؛ إصلاح تنشيط المادة (جلسة `f3e0d7ae`)

- **إصلاح «نشط» لمادة معطلة:**
  - السبب: `CurriculumPageController::show` كان يحمّل المواد النشطة فقط. المادة المعطلة كانت تختفي من بيانات الصفحة، فلا يجد أمر «توزيعات ← نشط» ما ينشطه.
  - الإصلاح: تُحمَّل كل المواد (`includeInactive: true`)، ويُضاف `subject_status` لكل سطر.
  - تُعرض «(معطّلة)» إذا كان السطر أو المادة غير نشط.
  - المتطلبات ونافذة «تعديل منهج» تعرض المواد النشطة فقط، ونافذة التعديل تعرض معها أيضًا مواد المنهج نفسه.
  - أوامر «توزيعات» على عدة مواد تُرسل الآن واحدًا بعد الآخر، لأن طلب Inertia الجديد كان يلغي السابق.
- **التبويبات:**
  - الصفحة تفتح بلا شريط مفتوح.
  - «الصفحة الرئيسية» و«قوائم» تبقيان على الصفحة نفسها.
  - «الصفحة الرئيسية» هو تبويب صفحة المناهج الأصلي: «تصفية المناهج» (السنة، الصف، الفرع، الاختصاص، «إلغاء الفلترة»، «كل المناهج»)، يبدأ بمكان المنهج، ويفتح «المناهج» مفلترة (`useCurriculumDetailHomeRibbon` في `curriculum-detail-home-ribbon.tsx`، و`visitCurriculaList` / `visitCurriculaListUnfiltered`). تتبعه مجموعات الحافظة والخط والمحاذاة والنمط الخاصة بالشريط.
  - حُذف أمر «تعديل منهج» من «الصفحة الرئيسية»، فهو في «تحرير ← تعديل» بلا تحديد.
- **الكارت الواحد:**
  - حُذف عنوان «مواد البرنامج».
  - الفرع والاختصاص والصف والشعبة صارت عنوانًا مميزًا: شريط Oxford، والقيمة عريضة كبيرة.
  - تحته الاكتمال والمواد والحالة، ثم الجدول، ثم مجموع الساعات، كلها في كارت واحد.
- **التحقق:**
  - `--filter Curriculum` على قاعدة pg مؤقتة: 42/42.
  - `architecture:validate`: لا جديد.
  - `tsc`: لا جديد (20).
  - `npm run build` نجح.
  - فحص حي:
    - الصفحة تفتح بلا شريط.
    - «الصفحة الرئيسية» تبقي الرابط `/curriculum/curricula/1`.
    - «تحرير ← توزيعات ← نشط» نشّط «اساسيات الامن السبراني» (id 14) في `sis`. هذا ما كان المالك يحاوله؛ القيمة 2→1.

## 2026-11-28 — صفحة المنهج: تبويب «تحرير» الأصلي؛ نظرة المناهج: شريط الاكتمال، بطاقة من خمسة أسطر، أيقونة الاختصاص (جلسة `f3e0d7ae`)

- **واجهة فقط.**
- **صفحة المنهج (`curriculum-detail.tsx`):**
  - حُذف شريط «تحرير» الخاص بالصفحة نهائيًا، ومعه نوافذه: الساعات، إسناد مدرس، إلغاء الإسناد، إضافة مادة. اعتمدت الصفحة تبويب «تحرير» الأصلي لصفحة المناهج، يعمل على مواد المنهج المحددة في جدولها:
    - إجراءات: الاختصار واللون، عرض، تعديل، إلغاء التحديد، حذف. «تعديل» يفتح المواد المحددة، وبلا تحديد يفتح «تعديل منهج». «حذف» يخرج المواد المحددة من المنهج، والمواد نفسها تبقى.
    - حالة: الكل، نشط، غير نشط، أساسي، اختصاص، عملي، نظري. تُصفّي الجدول مع العدد.
    - توزيعات: تغيّر حالة المادة أو نوعها كما في صفحة المناهج.
    - توزيع سابق.
- **نظرة المناهج العامة:**
  - الشريط يعرض نسبة الاكتمال (مثل 12% مكتمل و88% غير مكتمل؛ للمناهج كلها معًا: المنهج المكتمل 100%، وغيره نسبة مواده).
  - البطاقة من خمسة أسطر: الفرع، الاختصاص، الصف، الشعبة (أو «كل الشعب»)، الاكتمال. أُزيل الرقم منها.
  - أيقونة SVG معبّرة عن الاختصاص بلا خلفية (`resources/js/lib/specialization-icon.ts`).
  - `OverviewCard` حصل على `lines` و`bareIcon` الاختياريتين.
- **التحقق:**
  - `tsc`: لا جديد (20 خطأ قديمًا).
  - `npm run build` نجح.
  - فحص حي (Playwright، عرض فقط): الشريط 12%/88%؛ البطاقة بالأسطر الخمسة وأيقونة الدرع؛ شريط «تحرير» الأصلي؛ «عملي» صفّى الجدول (0 صف)، و«الكل» أعاده (1)؛ «عرض» فتح نافذة المادة؛ «تعديل» بلا تحديد فتح «تعديل منهج». لم يُحفظ شيء.
  - اختبارات PHP: `NOT RUN` (لم يتغير الخادم).

## 2026-11-28 — «تعديل منهج» في نافذة الإنشاء نفسها؛ صفحة المنهج بلا رأس؛ بطاقات نظرة عامة أوسع (جلسة `f3e0d7ae`)

- **بلا قاعدة بيانات جديدة.**
- **النظرة العامة للمناهج:**
  - البطاقات أكبر وأوسع (خاصية `wideCards` في `module-overview.tsx`).
  - حُذفت منها مجاميع الساعات، وأُزيل `OverviewCard.detail` و`typeHourTotalsLine`.
- **صفحة المنهج (`curriculum-detail.tsx`):**
  - حُذف الرأس: العنوان والوصف و«العودة إلى القائمة».
  - جدول «مواد البرنامج» صار داخل كارت.
  - حُذف «إضافة مادة للبرنامج» من تبويب «قوائم».
  - تبويب «تحرير» باقٍ بكل أوامره، و«تعديل البرنامج» صار «تعديل منهج».
- **«تعديل منهج»:**
  - يفتح نافذة «انشاء منهج دراسي» (`CurriculumCreateSheetDialog` بخاصية `editing`) معبأة بالبيانات: السنة، الفرع، الاختصاص، الصف، عدد المواد، مواد المنهج، والإسنادات لكل جزء وشعبة.
  - كل الحقول قابلة للتعديل.
  - صار خيار «المادة كاملة» متاحًا أيضًا في جزء المادة متعددة الأنواع.
  - الحفظ: `PUT /curriculum/curricula/{id}/full` (`curricula.sync`) → `UpdateCurriculumWithTeachersHandler`، في معاملة واحدة.
  - المكان: يُتحقق منه، وإذا تغيّر تُنهى إسنادات المنهج كلها.
  - المواد: `CurriculumLineSync` — المادة المُزالة تُحذف حذفًا آمنًا، وإن كانت مستخدمة يُرفض الحفظ (`curriculum.subject_line_in_use`)؛ المادة المُرجعة يُعاد تفعيل سطرها؛ والجديدة تُربط.
  - الإسنادات: `CurriculumTeacherSync` — السطر الذي تغيّرت إسناداته تُنهى إسناداته ويُعاد إسنادها، والأساسيون أولًا.
- **الاختبارات:**
  - `--filter Curriculum` على قاعدة pg مؤقتة: 42/42، 556 تأكيدًا. يشمل اختبارًا جديدًا يستبدل مواد المنهج ومدرسيه بخطوة واحدة.
  - `architecture:validate --fitness`: لا جديد؛ ARCH-002 القديم في المتحكم باقٍ.
  - `tsc`: لا جديد؛ خطأ `JSX` القديم باقٍ.
  - `npm run build` نجح.
  - فحص حي (Playwright، عرض فقط): البطاقة بلا مجاميع، الصفحة بلا رأس، الجدول في كارت، «قوائم» بلا أمر إضافة، شريط «تحرير» كاملًا، والنافذة معبأة (المادة والمدرس الأساسي). لم يُحفظ شيء، ومنهج المالك (id 1) لم يُمس. الحفظ من الواجهة على `sis`: `NOT RUN`.

## 2026-11-28 — صفحة المنهج: جدول المواد، الإحصائيات، تبويب «تحرير»؛ النظرة العامة لا تنتقل للقائمة (جلسة `48479b3a`)

- **النظرة العامة للمناهج:** كانت فلاتر القائمة المحفوظة في المتصفح (sessionStorage) تنقل `/curriculum/curricula/overview` إلى القائمة المفلترة. الإصلاح: أثرا الاستعادة وتثبيت السنة في `curriculum-workspace.tsx` لا يعملان في النظرة العامة.
- **صفحة المنهج (`curriculum-detail.tsx`):** أعلى الجدول الفرع · الاختصاص · الصف · الشعبة؛ الجدول: تحديد، اسم المادة، الاسم بالإنجليزية، نوع المادة مع الساعات، الدرجة العظمى، درجة النجاح، المدرس الأساسي، المدرس المساعد؛ أسفله مجموع ساعات الأساسي/الاختصاص/النظري/العملي/الكلي (`TypeHourTotalsBar`، من ساعات المادة نفسها). تبويب «تحرير»: تعديل/حذف المنهج، إضافة مادة، الساعات، إسناد مدرس، إلغاء الإسناد (نافذة جديدة)، تعطيل/تفعيل، حذف المادة (عدة مواد بالتتابع، يتوقف عند أول رفض). الصفحة بغلاف `sisListPageClass`.
- **الخادم:** `CurriculumPageController::show` يضيف لكل سطر `subject_name_en`، `subject_type`، `subject_type_hours`، `credit_hours`، `max_grade`، `pass_grade` (عرض فقط، بلا قاعدة بيانات).
- **الاختبارات:** pg `--filter Curriculum` على قاعدة مؤقتة 41/41 (540 تأكيدًا)؛ `tsc` لا جديد في الملفات المعدلة (خطأ `JSX` القديم في workspace باقٍ)؛ `npm run build` نجح. فحص حي (Playwright على قاعدة مؤقتة `sis_test_ui_cur` بالبيانات التجريبية، حُذفت بعده): النظرة العامة بقيت مع فلاتر مخزنة (63 بطاقة)، الجدول والأعمدة والإحصائيات ظاهرة، حذف مادتين محددتين 8→6. لم يُكتب شيء في `sis`.
- **سؤال مفتوح للمالك:** عمود «نوع المادة مع الساعات» والإحصائيات تقرأ ساعات المادة نفسها، أما «الساعات» في التحرير فتعدّل ساعات السطر في المنهج (نظري/عملي) — لا تظهر في العمود.

## 2026-11-28 — «عدد المواد» للمنهج: أقل = مقبول «غير مكتمل» مع النسبة (جلسة `f3e0d7ae`)

- **قاعدة بيانات:** migration `2026_11_28_100000_add_planned_subject_count_to_curricula` — `curriculum.curricula.planned_subject_count` SMALLINT NULL (CHECK 1–200؛ NULL = غير محدد: المناهج السابقة وAPI v1). up/down/up نجحت؛ طُبّقت على `sis` وحدها.
- **القاعدة:** إلزامي في صفحة «المناهج» (`CreateCurriculumPageRequest`)، قابل للتعديل (`UpdateCurriculum`). «مكتمل» = بلغ عدد المواد المحدد + كل مادة لها أساسيون؛ `subjects_percent` = المواد ÷ العدد (حتى 100).
- **الواجهة:** حقل «عدد المواد *» في نافذة الإنشاء مع سطر «المواد: 2 من 8 (25%) — غير مكتمل» (الحفظ مقبول)؛ البطاقة «غير مكتمل (25%)»؛ صفحة المنهج «المواد: n من m (%)»؛ ورقة تعديل المنهج.
- **الاختبارات:** `CurriculumScopeTeachersPostgreSqlTest` + اختبار العدد (مطلوب، 1 من 3 = 33% غير مكتمل، التعديل إلى 1 = مكتمل)؛ Curriculum|TeachersTeaching|SafeDelete 50/50؛ Unit/Domain؛ `tsc` لا جديد؛ build نجح. فحص حي (Playwright): منهج اختبار «عدد المواد 8» بمادتين حُفظ «غير مكتمل (25%)» ثم حُذف وحده عبر «حذف المنهج» مع آثاره؛ **منهج المالك (id 1) لم يُمس**.

## 2026-11-28 — صفحة المواد: الساعات داخل «نوع المادة» (جلسة `f3e0d7ae`)

- **واجهة فقط.** حُذف عمود «الساعات» من جدول صفحة المواد؛ عمود «نوع المادة» يعرض كل نوع مع ساعاته بترتيب العرض (نظري قبل عملي — أكده المالك): «نظري (2 ساعة) + عملي (4 ساعة)»؛ المادة بلا ساعات أنواع: «نظري + عملي (1 ساعة)» (`subjectTypesWithHoursLabel`).
- **التحقق:** `tsc` لا جديد؛ build نجح؛ لقطة جدول المواد الحي (15 مادة).

## 2026-11-28 — مجاميع الساعات حسب النوع + ساعات «2 + 4» تقرأ من اليسار (جلسة `f3e0d7ae`)

- **واجهة فقط.** `typeHourTotals` (`resources/js/lib/subject-type-order.ts`) + `TypeHourTotalsBar` (`components/curriculum/type-hour-totals.tsx`): مجموع ساعات الدروس الأساسية / الاختصاص / النظرية / العملية / الكلي — ساعات كل نوع من أنواع المادة، والمادة بلا ساعات أنواع تُحسب ساعاتها لنوعها الأساسي.
- **أين:** صفحة المناهج (تحت الجدول)، بطاقات «المناهج» في نظرة عامة (أسطر تحت الاسم؛ `OverviewCard.detail` اختياري جديد في `module-overview.tsx`)، نافذة «انشاء منهج دراسي» (تحت «المنهج الدراسي»).
- **الساعات «2 + 4»:** خلية الساعات تُرسم يسارًا-لليمين (`span` بـ`direction: ltr; unicode-bidi: isolate`) فتُقرأ «2 + 4» والنظري أولًا؛ جدول صفحة المناهج صار يعرض كل الأنواع وساعاتها أيضًا.
- **التحقق:** `tsc` لا جديد؛ build نجح؛ Playwright على `sis`: الخلية «2 + 4» (2 يسارًا، لقطة مكبّرة)؛ النافذة 3/0/2/4/9؛ منهج فحص حُفظ من الواجهة: البطاقة والصفحة 3/0/0/1/4، ثم حُذف عبر «حذف المنهج» وحُذفت آثاره فقط (3 outbox + 4 مفاتيح؛ أُبقيت أحداث/مفاتيح المواد الثلاث التي أنشأها المالك) وأُعيدت العدادات.

## 2026-11-28 — ترتيب أنواع المادة: أساسي، اختصاص، نظري، عملي (جلسة `f3e0d7ae`)

- **واجهة فقط (لا تغيير في البيانات المخزنة).** ترتيب عرض واحد للأنواع `resources/js/lib/subject-type-order.ts` (`SUBJECT_TYPE_ORDER = [1, 2, 4, 3]`) في: عمودي «نوع المادة» و«الساعات» في صفحة المواد (فتتطابق الساعات مع الأنواع: «نظري + عملي» ↔ «2 + 4»)، خانات الأنواع في ورقة المادة، أجزاء المادة في نافذة الإنشاء وصفحة المنهج.
- **التحقق:** `tsc` لا جديد؛ build نجح؛ قراءة جدول المواد الحي (Playwright): «امن الشبكات والحوسبة السحابية» و«حماية انظمة التشغيل» = «نظري + عملي» / «2 + 4».

## 2026-11-28 — نافذة الإنشاء: لون لكل مادة، أسماء المدرسين كاملة، عجلة ناعمة (جلسة `f3e0d7ae`)

- **واجهة فقط.** حقلا «المدرسون الأساسيون / المساعدون» يعرضان كل الأسماء (اسم في كل سطر) بلا تمرير داخلي، ويكبران معها.
- **لون لكل مادة:** صف المادة المفتوحة ولوحة «اسناد مدرس للمادة» بلون المادة (درجة «الاختصار واللون» للمادة، وإلا `id × 47 mod 360` كقاعدة الجدول الدراسي).
- **العجلة ناعمة:** `use-drag-scroll` — كل نقرة عجلة تحرك الهدف والقائمة تنزلق نحوه وتتباطأ (قائمة المدرسين، لائحة «المنهج الدراسي»)؛ عند الحافة تمرّ العجلة للصفحة.
- **التحقق:** `tsc` لا جديد؛ build نجح؛ Playwright (لا حفظ): 4 أساسيين ظاهرون كاملين، العجلة 205 ثم 308 (انزلاق)، لونان مختلفان للمادتين.

## 2026-11-28 — نافذة الإنشاء: تمرير بالسحب، أسماء المدرسين سطرًا سطرًا (جلسة `f3e0d7ae`)

- **واجهة فقط، لا قاعدة بيانات.** جديد: `resources/js/hooks/use-drag-scroll.ts` — تمرير بسحب المحتوى (فأرة/لمس) مع انزلاق ناعم وتباطؤ، تمرير ناعم بالعجلة؛ الضغطة القصيرة تبقى نقرة، وبعد السحب لا يُختار شيء؛ لا تحديد للنص أثناء السحب؛ المنطقة الداخلية تأخذ السحب.
- **النافذة:** لائحة «المنهج الدراسي» تتمرر عموديًا وحدها (شريط تمرير ظاهر + سحب) لأن ارتفاع اللوائح ثابت؛ النموذج كله يتمرر أفقيًا حين تضيق النافذة عن 62rem.
- **الإسناد:** كل إسناد صفّان (الجزء/الشعبة/حذف، ثم الأساسيون/المساعدون بنصف العرض لكل منهما). `SisMultiSelect` (`wrapChosen`): كل اسم كامل في سطر بلا فواصل، يظهر اسمان ثم تمرير؛ (`scrollableMenu`): القائمة تُتصفح بالسحب والاختيار بالنقر.
- **التحقق:** `tsc` لا جديد؛ build نجح؛ Playwright (لا حفظ) بعرضين 1500/1000: سحب اللائحة 277→0 بلا تحديد نص، سحب قائمة المدرسين 0→317 دون اختيار أحد.

## 2026-11-27 — نافذة الإنشاء: عنوان عمود الإسناد، التمرير، حقول المدرسين، الإسناد للمواد المحددة (جلسة `f3e0d7ae`)

- **واجهة فقط، لا قاعدة بيانات.** عمود السهم في «المنهج الدراسي» صار بعنوان ظاهر «اسناد مدرس للمادة»؛ النافذة تتمرر عموديًا؛ حقلا «المدرسون الأساسيون / المساعدون» (والشعبة) يكبران ليعرضا كل الأسماء، وقائمة المدرسين قابلة للتصفح بشريط تمرير (`SisMultiSelect`: خيارا `wrapChosen` / `scrollableMenu` الاختياريان، الافتراضي كما كان).
- **الإسناد للمواد المحددة:** عند تحديد أكثر من مادة في «المنهج الدراسي»، ما يُعيَّن في إسناد إحداها يُطبَّق على كل المحددة (الجزء غير الموجود في مادة يصير «المادة كاملة»)؛ تنبيه «يُطبَّق على المواد المحددة (n)». فتح اللوحة لا يكتب شيئًا (الإسناد الابتدائي للعرض فقط).
- **التحقق:** `tsc` لا جديد؛ build نجح؛ لقطة شاشة (Playwright، لا حفظ): العربية والكردية محددتان → كلتاهما «أساسي: 2 · مساعد: 1».

## 2026-11-27 — الشعبة لكل إسناد مدرس، وأكثر من مدرس أساسي (جلسة `f3e0d7ae`)

- **التغيير بطلب المالك:** المنهج للفرع + الاختصاص + الصف؛ الشعبة تُختار في «اسناد مدرس للمادة» (شعبة أو أكثر، أو «كل الشعب»)؛ لكل جزء/شعبة مدرس أساسي **أو أكثر** ومساعد أو أكثر. (يحلّ محل «منهج لكل شعبة» و«أساسي واحد لكل جزء».)
- **قاعدة بيانات:** migration `2026_11_27_170000_curriculum_teachers_by_section` — حذف `teaching_assignments_line_main_unique`؛ UNIQUE جزئي منهج فعّال واحد على مستوى الصف `curricula_active_class_scope_unique`؛ trigger السطر: شعبة الإسناد = شعبة المنهج إن حدّدها، وإلا NULL (كل الشعب) أو شعبة من صفّه. up/down/up نجحت.
- **القواعد (`CurriculumTeacherGuard`):** المساعد يحتاج أساسيًا يغطي جزءه وشعبته (أساسي «كل الشعب» يغطي كل شعبة)؛ لا يُكرر المدرس حيث تتداخل شعبه؛ يغادر الأساسي ما دام مساعدو جزئه/شعبته مغطَّين بغيره. «مكتمل» = لكل جزء ولكل شعبة من الصف أساسي يغطيها. أُزيل «تغيير المدرس الرئيسي» (لم يعد له معنى).
- **الواجهة:** نافذة الإنشاء: «الشعبة» انتقلت من أعلى النافذة إلى «اسناد مدرس للمادة»؛ إسنادات متعددة لكل مادة (الجزء، الشعب، الأساسيون، المساعدون، حذف، «إضافة إسناد»)؛ القوائم تعرض كل المدرسين؛ الملخص «أساسي: n · مساعد: m». صفحة المنهج: اختيار الشعبة (أو كل الشعب) والدور بحرية، والشعبة بجانب اسم المدرس. **إصلاح:** `filterOptions` في الصفحة كان يُسقط الشعب.
- **`sis` الحية:** طُبّقت الـ migration وحدها. فحص حي من الواجهة (Playwright): حفظ منهج «الحاسوب — شبكات الحاسوب — الثاني» مع العربية: A → TCH-001، B → TCH-020 + مساعد TCH-014 — صُحّحت الصفوف المخزنة، ثم حُذف المنهج عبر «حذف المنهج» وحُذفت آثاره (3 outbox، 4 idempotency) وأُعيدت العدادات؛ بقي المعلمون الـ20.
- **الاختبارات:** `CurriculumScopeTeachersPostgreSqlTest` 7/7 (أعيدت كتابة اختبارين لقواعد الشعبة + اختبار «كل الشعب»)؛ `CurriculumTeacherGuardTest` أعيد كتابته؛ مجموعة Curriculum|Teachers|GradeEntryTeacherScope|QuestionBankWeb|SafeDelete 83/83 (و113/113 مع Timetable قبل إزالة «التغيير»)؛ Unit/Domain 143/143؛ `tsc` لا جديد؛ `architecture:validate` لا جديد؛ build نجح.

## 2026-11-27 — «إنشاء منهج دراسي» بالشعبة والمدرسين لكل جزء من المادة + 20 معلمًا (جلسة `f3e0d7ae`)

- **إصلاح:** نافذة «إنشاء منهج دراسي» (`curriculum-create-sheet.tsx`) لم تكن ترسل الفرع/الصف/الشعبة بعد أن صارت إلزامية (commit `54cea74`) فكان الإنشاء منها مرفوضًا — صارت ترسلها.
- **قاعدة بيانات:** migration `2026_11_27_160000_add_subject_type_to_teaching_assignments` — `teaching_assignments.subject_type` (الجزء: نظري/عملي…، NULL = المادة كاملة، CHECK 1–4)؛ الفهرس الفريد النشط يشمل الجزء؛ مدرس أساسي فعّال واحد لكل (سطر، جزء)؛ trigger: الجزء من أنواع المادة. up/down/up نجحت.
- **القواعد (`CurriculumTeacherGuard`):** لكل جزء مدرس أساسي ثم مساعدون؛ لا يُجمع أساسي «المادة كاملة» مع أساسيي الأجزاء؛ المساعد يحتاج أساسي جزئه أو أساسي المادة كاملة. «مكتمل» = للسطر أساسي للمادة كاملة أو لكل نوع من أنواعها أساسي.
- **الإنشاء في خطوة واحدة:** `CreateCurriculumWithTeachersHandler` — المنهج ومواده ثم المدرسون (الأساسيون أولًا) في معاملة واحدة؛ أي رفض يلغي الكل ويُعاد سببه.
- **الواجهة:** النافذة: حقل «الشعبة»، تضييق «السنة» و«الصف»، وبجانب كل مادة في «المنهج الدراسي» سهم طيّ يفتح لكل جزء «المدرس الأساسي» و«المدرسون المساعدون». صفحة المنهج: اختيار الجزء عند «إسناد مدرس» وعرضه بجانب اسم المدرس.
- **`sis` الحية:** طُبّقت الـ migration وحدها؛ سُجّل **20 معلمًا** (TCH-001…TCH-020، المدرسة 1، السنة 2026-2027) عبر مسار «المعلمون» نفسه — بيانات دائمة بطلب المالك.
- **الاختبارات:** `CurriculumScopeTeachersPostgreSqlTest` (+ اختبار الأجزاء والإنشاء مع المدرسين والتراجع)، `CurriculumTeacherGuardTest` محدّث؛ مجموعة Curriculum|Teachers|GradeEntryTeacherScope|QuestionBankWeb 49/49؛ Unit/Domain 143/143؛ `tsc` لا جديد؛ `architecture:validate` لا جديد؛ `npm run build` نجح؛ لقطة شاشة للنافذة (Playwright، جلسة مؤقتة حُذفت).

## 2026-11-27 — «نوع المادة»: خانات اختيار مع ساعات لكل نوع (جلسة `f3e0d7ae`، بعد commit `10a8689`)

- **قاعدة بيانات:** migration `2026_11_27_150000_add_hours_to_curriculum_subject_types` — `curriculum.subject_types.hours` SMALLINT NULL (CHECK 0–40)؛ backfill: المادة ذات النوع الواحد تأخذ ساعاتها على نوعها. up/down/up نجحت.
- **القاعدة:** `SubjectTypeSet` (Domain): الأنواع تصاعديًا، الأول أساسي، و«الساعات» (`credit_hours`) = مجموع ساعات الأنواع متى أُدخلت. الطلب `subject_type_hours` {نوع: ساعات} مع `subject_types`.
- **الواجهة:** «نوع المادة» صار خانات اختيار (اختيار متعدد) وبجانب كل نوع حقل ساعاته؛ حقل «الساعات» يعرض المجموع للقراءة فقط عند إدخال ساعات الأنواع. القائمة تعرض «عملي 2 + نظري 3». نافذة ربط المادة بالمنهج تملأ «عملي» من ساعات النوع العملي والباقي «نظري».
- **تنسيق ورقة المادة (طلب المالك):** حُذف حقل «الساعات» المستقل (الساعات = مجموع ساعات الأنواع)؛ الأنواع عمود واحد عمودي وحقول ساعاتها أعرض؛ «الاسم بالإنجليزية» في سطر خاص بعرض «اسم المادة» ومحاذاته، والحالة بجانب الاسم. جدول المواد: «نوع المادة» الأسماء فقط و«الساعات» ساعات كل نوع بترتيبه («2 + 2»)؛ حقول الساعات في الورقة عمود محاذٍ (شبكة عمودين). تحقُّق بلقطة شاشة (Playwright، خادم محلي على `sis`، جلسة مؤقتة حُذفت بعدها).
- **`sis` الحية:** طُبّقت الـ migration وحدها (الكود يقرأ العمود). فحص قراءة لصفحة المواد: نجح (12 مادة؛ المواد «عملي + نظري» الحالية ساعات أنواعها فارغة — تُدخل من الورقة).
- **الاختبارات:** `CurriculumSubjectTypesPostgreSqlTest` موسّع، `SubjectTypeSetTest` 2/2؛ مجموعة Curriculum|SafeDelete|Timetable 50/50؛ Unit/Domain 142/142؛ `tsc` لا جديد؛ `architecture:validate` لا جديد؛ `npm run build` نجح. المتصفح: NOT RUN.

## 2026-11-27 — «نوع المادة» اختيار متعدد (جلسة `f3e0d7ae`، بعد commit `73e3387`)

- **قاعدة بيانات:** migration `2026_11_27_140000_create_curriculum_subject_types` — جدول `curriculum.subject_types` (PK subject_id + subject_type، FK restrict، CHECK 1–4) + trigger يضع النوع الأساسي في المجموعة لكل كاتب؛ backfill. `subjects.subject_type` = النوع الأساسي (الأول تصاعديًا) يبقى للحضور والجدول. up/down/up نجحت على قاعدة مؤقتة.
- **الواجهة:** حقل «نوع المادة» في ورقة المادة صار اختيارًا متعددًا (`SisMultiSelect` الموجود)؛ القائمة تعرض «عملي + نظري»، والفلتر يطابق أي نوع. الطلب `subject_types[]`؛ `subject_type` وحده ما زال مقبولًا (API).
- **الجدول الدراسي:** «المواد العملية» = كل مادة بين أنواعها «عملي».
- **`sis` الحية:** طُبّقت الـ migration وحدها (`--path`) — ضرورية وإلا تتعطل صفحة المواد بالكود الجديد؛ 4 مواد موجودة أخذت نوعها. فحص قراءة فقط لصفحة المواد: نجح.
- **الاختبارات:** `CurriculumSubjectTypesPostgreSqlTest` 1/1 (29 تأكيدًا)؛ المجموعة الأوسع 204/211 — الفاشلة كلها EXAMIS سابقة لا علاقة لها (GradeEntrySheet، ExamSeating، GradeReviewWeb، ResultPublicationWeb)؛ Unit/Domain 140/140؛ `tsc` لا جديد؛ `architecture:validate` لا جديد؛ `npm run build` نجح. المتصفح: NOT RUN.

## 2026-11-27 — المواد والمناهج: صفحتان، مكان المنهج، مدرسو المواد، الحذف المتسلسل (جلسة `f3e0d7ae`)

- **قاعدة بيانات:** migration `2026_11_27_130000_curriculum_scope_and_subject_teachers` (إضافية، قابلة للتراجع — up/down/up نجحت على قاعدة مؤقتة):
  `curriculum.curricula` + `branch_id` / `class_id` / `section_id` (FK restrict)، CHECK الشعبة ⇒ الصف والفرع، trigger اتساق المكان، UNIQUE جزئي منهج فعّال واحد لكل (فرع، اختصاص، شعبة)؛
  `teachers.teaching_assignments` + `curriculum_subject_id` (FK restrict) + `role` (1 رئيسي، 2 مساعد)، UNIQUE جزئي مدرس رئيسي فعّال واحد لكل مادة منهج، trigger اتساق سطر المنهج. الـ blueprint و indexing-matrix محدّثان.
- **صفحتان مستقلتان:** «المواد» `/curriculum` و«المناهج» `/curriculum/curricula` (+ overview بطاقة لكل منهج مع «مكتمل / غير مكتمل») — عمل جلسة سابقة غير محفوظ، أُكمل هنا.
- **المنهج:** نموذج الإنشاء يطلب الفرع والاختصاص والصف والشعبة (`CreateCurriculumPageRequest`؛ API v1 بلا تغيير). صفحة المنهج: عمود «المدرسون» + «إسناد مدرس» (رئيسي / مساعد / تغيير الرئيسي) + «إلغاء الإسناد».
- **الحذف:** حذف المنهج = حذف مواده (الأسطر) وإسناد مدرسيها و«المواد المسندة» التي أعطاها وحده؛ حذف المادة المربوطة = تُحذف من المناهج أولًا (مع مدرسيها) بعد التنبيه. المواد نفسها تبقى عند حذف المنهج (انظر PD-006).
- **قاعدة `sis` الحية (بطلب المالك):** صُفّرت جداول المواد/المناهج (15 مادة، 2 منهج، 23 سطرًا) وأُعيدت العدادات إلى 1؛ طُبّقت الـ migration أعلاه وحدها (`--path`؛ `2026_10_27_100000_create_bank_questions_and_versions` تُركت معلّقة). فحص حي عبر مسارات الويب: 30 مادة، 5 مناهج، 31 سطرًا، 8 معلمين فحص، 31 رئيسيًا + 11 مساعدًا، كل المناهج «مكتمل»، ثم حُذف كل شيء بإجراءات الحذف نفسها. النتيجة: الجداول فارغة، حُذفت آثار الفحص (116 idempotency key `qa-*`، 74 رسالة outbox غير معالجة)، وبقي سجل التدقيق الأمني (186 صفًا).
- **الاختبارات:** `CurriculumScopeTeachersPostgreSqlTest` 5/5 جديدة، `CurriculumTeacherGuardTest` 3/3 جديدة؛ مجموعة Curriculum|Teacher|SafeDelete|… 205/211 (الفاشلة سابقة: GradeEntrySheet/ExamSeating مسارات غير موجودة في HEAD، GraduationWritePath معروف)؛ `architecture:validate --fitness` بلا مخالفة جديدة؛ `tsc` لا أخطاء في الملفات المعدّلة؛ `npm run build` نجح. المتصفح: NOT RUN.

## 2026-11-27 — سحب وإفلات أيقونات الوحدات في الشريط الجانبي

- **واجهة فقط. لا قاعدة بيانات ولا خادم.** الترتيب تفضيل عرض يُحفظ في المتصفح (`localStorage`: `sis.nav-order.sidebar`). لوحة التحكم بلا تغيير (أُلغي تطبيقه عليها بطلب المالك).
- إفلات أيقونة على أخرى ينقلها إلى مكانها وتتزحزح الباقية خطوة (لا تبديل)؛ خط يبيّن موضع الإفلات؛ Alt + الأسهم ينقل الأيقونة خطوة (لوحة المفاتيح).
- جديد: `resources/js/hooks/use-nav-order.ts`. معدّل: `components/nav-main.tsx`، `resources/css/app.css` (مؤشر السحب فقط).
- الاختبار: `tsc --noEmit` — لا أخطاء في الملفات المعدّلة (أخطاء TS17001 سابقة في صفحات أخرى). المتصفح: NOT RUN.

## 2026-10-25 — نظام الذاكرة الدائمة والاستئناف

- **وثائق فقط. لا تغيير في كود التطبيق ولا قاعدة بيانات ولا `docs/examis/`.**
- أُنشئ `docs/project/`: MASTER-CONTEXT، STATE، DECISIONS، NEXT-SESSION، CHANGELOG.
- أُضيف قسم `SESSION MEMORY PROTOCOL` إلى `CLAUDE.md` (إضافة فقط).
- أُضيف `scripts/session-resume-check.ps1` (قراءة فقط: Git + الجلسات النشطة + رؤوس ملفات الاستئناف).
- الذاكرة التلقائية: ملاحظة «متجاوَز» في رأس `sis-examis-program.md`؛ ذاكرة جديدة `sis-session-memory-system.md`.
- `D:\Projects\sis-examis-lab\README.md`: فقرة «الحالة» (المختبر بلا حالة خاصة).
- سُجّل انحراف Git (52 → 55) وجلسة U-01 النشطة في PROJECT-STATE §3، وموافقات 2026-10-25 في PROJECT-DECISIONS §3.
- الاختبار: تشغيل السكربت + محاكاة استئناف موثقة (PROJECT-NEXT-SESSION §6). لا اختبارات PHP/JS (لا كود تغيّر).

## قبل 2026-10-25 (من Git، للمرجع)

| الفترة | الأبرز | commits |
|---|---|---|
| 2026-10-22 → 24 | EXAMIS U1–U15، النشر، المراجعات، أوزان الأنواع | `bc4de38` … `4472454` |
| 2026-10-19 → 21 | وحدة الإجازات والعطل، ثيم الجداول | `43d6edb` … `25c93b7` |
| 2026-10-16 → 17 | متابعة القبول، e2e، load-test | `59f992a` … `920b167` |
| 2026-10-08 → 09 | Timetable Workbench | `docs/SIS-CHANGE-REPORT-2026-10-09.md` |
