# Phase 00/01 — الاكتشاف وخط الأساس (2026-12-11)

## البيئة
- الفرع `V2`، HEAD `52e687b`. شجرة العمل عند البدء: ترقية حزم غير محفوظة من جلسة `881db771` (`composer.lock`، `package*.json`، `docs/project/*`، اختبار واحد) — لم تُلمس.
- PostgreSQL 18.2 محلي، PHP + Laravel 13.46.0. Redis غير مثبت (cache/session/queue = database في `.env` حسب `PROJECT-NEXT-SESSION.md`).

## الجرد
| البند | العدد |
|---|---:|
| Migrations | 195 |
| ملفات PHP في `app/` | 3,651 (Domain 815، Application 1,804، Infrastructure 217، Http 566) |
| Bounded contexts في Domain | 29 |
| المسارات | 734 (714 بمصادقة؛ 679 تتطلب سياق مدرسة) |
| صفحات React (`resources/js/pages`) | 122 |
| مكوّنات | 172 |
| ملفات اختبار | 497 |
| جداول | 205 (RLS على 132، و FORCE RLS على 132) |

## خط الأساس
| القياس | النتيجة | الأمر |
|---|---|---|
| حزمة PostgreSQL الكاملة | **905 اختبارًا: 845 نجح، 48 فشل، 12 خطأ** (60 = نفس رقم الجلسة السابقة «905/60»)، 18.3 دقيقة | `DB_DATABASE=sis_test_qa … phpunit -c phpunit.database-pgsql.xml` |
| تصنيف الـ60 | 11 `Response::getSession`، 25 رمز حالة (404/302 لمسارات أُزيلت)، 15 مفاتيح flash/خصائص Inertia، 3 قديمة معروفة، 6 متفرقة — كلها G1 في `EXAMIS-TEST-REGISTER.md` T-0090 | `scripts/quality/phpunit_summary.py` |
| `architecture:validate --fitness` | **PASS** — 11/11 بوابة | |
| `npm run types:check` | **PASS — 0 أخطاء** | |
| البناء (`public/build`) | 4.3MB، 281 ملفًا؛ الأكبر: `i18n` 424KB، `dist` 305KB، `app` 275KB، `timetable` 225KB | البناء الموجود (لم يُعَد) |

## لم يُقَس بعد (معلّق)
p50/p95/p99 للـ API، FCP/LCP/INP، CPU/RAM تحت الحمل، Redis (غير مثبت)، تغطية الكود (لا أداة تغطية مفعّلة: لا xdebug/pcov — لم يُتحقق).
