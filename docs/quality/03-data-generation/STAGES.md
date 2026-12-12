# Phase 04 — مراحل البيانات A / B / C

| المرحلة | القاعدة | كيف بُنيت | الطلاب | تسجيلات فعّالة | مواد مسجّلة | مدرسون | غرف |
|---|---|---|---:|---:|---:|---:|---:|
| A | `sis_e2e_qa` | `sis:e2e-seed` | 200 | 151 | 1,294 | 100 | 21 |
| B | `sis_e2e_qa_b` | نسخة A + `sis:qa-scale --students=400 --teachers=100 --rooms=20 --section-capacity=50` | 400 | 339 | 2,754 | 100 | 21 |
| C | `sis_e2e_qa_c` | نسخة A + `sis:qa-scale --students=600 --teachers=150 --rooms=30 --section-capacity=70` | 600 | 516 | 4,128 | 150 | 30 |

- **`sis:qa-scale`** (`app/Console/Commands/QaScaleCommand.php`): يرفض كل قاعدة ليست `sis_e2e*` PostgreSQL مسموحًا بها في الحارس، وخارج الإنتاج. يضيف الفرق فقط (إعادة التشغيل بلا أثر — متحقق على C). حتمي: الأسماء والأرقام الوطنية والأماكن تتبع رقم التسلسل.
- كل شيء عبر المعالجات الحقيقية: تسجيل مباشر من القبول ← تسجيل جماعي في أماكن فيها طلاب (لها مناهج) ← صندوق الأحداث (outbox) يُسند مواد المنهج، كما في الإنتاج؛ المدرسون: تسجيل + 1–3 مواد.
- **قواعد اصطدم بها التوسيع (وكلها صحيحة، لم تُتجاوز):**
  - حد طلبات فترة القبول (`admission.period_capacity_reached`) ← يفتح فترة قبول جديدة للمرحلة عبر `OpenApplicationPeriodHandler` بتواريخ السنة.
  - تواريخ الفترة داخل السنة ← أظهر **QA-F-007** (فترة الباذرة الأصلية خارج السنة).
  - سعة الشعبة **و**سعة الصف (`placementIsFull`): البنية المبذورة 3 صفوف × 3 شعب × 40 = 322 مقعدًا ← خيار اختياري صريح `--section-capacity` يرفع السعتين عبر `UpdateSectionHandler`/`UpdateClassHandler`. **تنازل مُسجَّل:** المرحلة C تعني شعبًا حتى 70 طالبًا (غير واقعي تربويًا، لكنه حجم البيانات المطلوب للحمل). البديل الواقعي (شعب لكل اختصاص أو حروف بعد A/B/C) قرار نموذج بيانات للمالك.
  - من بقي بلا شعبة (B: 12، C: 35) لأن صفه امتلأ يبقى «مسجّلًا بانتظار التوزيع» — حالة واقعية.
- `sis:audit-data-quality` على B وC: **All integrity checks passed**.
- اختبار: `tests/Unit/Console/QaScaleCommandTest.php` (الرفض خارج `sis_e2e*`، والخيار اختياري).
- الدرجات على B وC: `sis:grading-demo --reset --force --entry-user=1 --approve-user=3 --subjects-from=enrollments` بعد `sis:grant-role 3 grades_manager --school=1`.
