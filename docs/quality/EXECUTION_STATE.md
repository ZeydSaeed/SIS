# QA — حالة التنفيذ ونقطة الاستئناف

**آخر تحديث:** 2026-12-12 (الجولة 5 — الإغلاق)، جلسة `9e7b67cb` · **الفرع:** `V2` · **HEAD:** `52e687b` · لا commit من هذه الجلسة.

> **تنبيه المالك (2026-12-11):** المشروع على **خادم محلي** — `sis.test` (Herd) وقاعدة `sis` بيئة العمل الحقيقية. لا كتابة على `sis`، لا `sis.test` في الاختبارات، لا ملفات في `bootstrap/cache/`، لا شيء يستمع خارج `127.0.0.1`.

## الحالة
- **الجولات:** 1 اكتشاف/أساس/عزل/مرجع/مسح GET/نسخ · 2 مسح الكتابة/المطابقة/DEC-001/التزامن/D-002 · 3 دورة الحياة/D-003/المراحل B-C/الحمل · **4 الواجهة والوصول: مجموعة Playwright القائمة (316)، D-004، D-005، مسح 109 صفحة × جهازين، فحوص RTL/ألوان ثابتة**.
- **البوابات:** G0 PASS · G1 PASS · G3/G4 PASS WITH CONDITIONS · G2/G5/G6/G7 PARTIAL · **G8 PASS** · **FINAL: PASS WITH CONDITIONS** (`19-final-certification/FINAL-REPORT.md`).
- **الحزمة الكاملة النظيفة (2026-12-12، `sis_test_qa_final`):** 906 / 846 / 60 — 0 فشل جديد.
- **العيوب المُصلحة والمتحقق منها:** D-001 (P1 أمن)، **D-005 (P1)**، D-003، **D-004** (P2)، D-002. لا P0/P1 مفتوحة.
- **بانتظار المالك:** F-001، 002، 006، 007، 009، 010، 011، 012، 013، 014، 015، **016 (تركيز لوحة المفاتيح)**، **017 (التباين)**.

## بناء الواجهة (بموافقة المالك 2026-12-12)
- `npm run build` نُفّذ؛ `sis.test` يعرض البناء الجديد (إصلاح D-004 + `vite` 8.4.2 من ترقية الجلسة الأخرى؛ مكتبات التشغيل React/Inertia لم تتغير).
- **نسخة احتياطية من البناء السابق:** `C:\Users\TWENTY~1\AppData\Local\Temp\claude\57c0f448b44393ed\9e7b67cb-6e73-4dab-9d5e-90b885a7b200\scratchpad\public-build-backup` (280 ملفًا) — للاسترجاع: احذف `public/build` وانسخها مكانه. (مجلد مؤقت — قد يُمسح بإعادة التشغيل.)

## القواعد (محلية، خارج Git)
| القاعدة | المحتوى |
|---|---|
| `sis_e2e_qa` | المرحلة A (200) — أساس كل النسخ |
| `sis_e2e_qa_b` / `_c` | المرحلتان B (400) / C (600) + درجات |
| `sis_e2e_qa_grading` / `_base` | دورة حياة الدرجات / لقطتها |
| `sis_e2e_qa_ui` / `_ui2` | مجموعة Playwright (الأولى مستعملة مرارًا؛ الثانية نظيفة للتحقق) |
| `sis_test_qa` | حزمة PHPUnit |
ملفات `storage/app/e2e/*.json` أُعيدت لنسخها السابقة (`seed-report.json` كان قد كُتب ببذر المرحلة A في بداية الجلسة).

## ما غيّرته الجلسة في المستودع (إضافة إلى الجولات السابقة)
| الملف | النوع |
|---|---|
| `resources/js/lib/sis-ribbon-layout.ts` | D-004 |
| `app/Application/Grading/Contracts/GradingReadPort.php`، `app/Application/Grading/Queries/GradingQueries.php`، `app/Infrastructure/Persistence/Grading/EloquentGradingReadRepository.php` | D-005 |
| `e2e/curriculum/curriculum.spec.ts`، `e2e/students/students.spec.ts`، `e2e/teachers/teachers.spec.ts` | اختبارات قديمة حُدّثت (بدليل) |
| `scripts/quality/e2e/*`، `scripts/quality/run-e2e.mjs`، `with-e2e-password.mjs`، `FinalResultsFingerprintTest.php`، `load/probe-page.mjs`، `load/probe-limits.sh` | أدوات |

## الخطوة التالية بالضبط
1. `session-resume-check.ps1`.
2. ~~الحزمة الكاملة~~ — **تمت**: 906/846/60، 0 فشل جديد.
3. ~~GATE 4~~ — **تمت** (PASS WITH CONDITIONS). المتبقي: §9 من التقرير النهائي (Soak/Spike، حقن الأعطال، RLS بدور غير مالك، الإعفاءات واللجان…).
4. قرارات المالك المعلّقة؛ والـ commit عند الطلب.

## لا تفعل
- لا كتابة على `sis`، لا `sis.test` في الاختبارات، لا `config:cache`/`route:cache` في المسار الافتراضي.
- لا تعِد البناء دون موافقة المالك (`public/build` = واجهة `sis.test`).
- لا تغيّر مظهرًا أو قاعدة عمل دون قرار (F-001…F-017).
- لا تحذف/تعدّل اختبارات G1 ولا اختبارات الواجهة التي أزالها DEC-066.
