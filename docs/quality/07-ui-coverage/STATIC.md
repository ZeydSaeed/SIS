# Phase 08/20 — فحوص الواجهة الثابتة (RTL، الألوان، الخطوط)

مرجع القواعد: `CLAUDE.md` (UI rules)، `.cursor/rules/17-color-typography-governance.mdc`. لم يُغيَّر أي نمط — تفضيل المالك المسجّل: لا تغيير للألوان أو الأحجام أو التخطيط دون طلب.

## RTL — اتجاه فيزيائي بدل منطقي (`resources/js/**/*.tsx`)
| | العدد |
|---|---:|
| أصناف فيزيائية (`ml-/mr-/pl-/pr-/left-/right-/text-left/rounded-l/border-r…`) | 89 (63 سطرًا) |
| أصناف منطقية (`ms-/me-/ps-/pe-/start-/end-/text-start…`) | 17 |
| أسطر فيزيائية معالجة بـ `rtl:`/`ltr:` | **0** |
| منها في `components/ui` (shadcn المشترك) | 34 سطرًا |

أبرز ما خارج `components/ui` (من قالب البداية): `app-header.tsx`، `nav-user.tsx`، `user-menu-content.tsx`، `user-info.tsx`، `two-factor-setup-modal.tsx`، `layouts/auth/auth-split-layout.tsx`، و**`password-input.tsx`**: زر إظهار كلمة المرور `right-0` مع `pr-10` — في RTL يبدأ النص من اليمين فقد يغطي الزرُّ الحروفَ المكتوبة في صفحة الدخول (يُتحقق بصريًا في مسح المتصفح). ← **QA-F-012**.

## الخطوط
- لا استيراد خطوط خارجي (`fonts.googleapis`/`bunny`/`@import url`): **0**.
- لا `font-family` خارج الأربعة المعتمدة؛ لا `Instrument Sans`: **PASS**.

## الألوان — HEX مباشر في TSX
| الملف | خارج اللوحة |
|---|---:|
| `pages/welcome.tsx` | 55 — **ميت: لا مسار يعرضه** (`/` ← `HomeController`) |
| `pages/dashboard.tsx` | 5 |
| `components/attendance/day-board.tsx` | 5 |
| `components/curriculum/curriculum-sheet.tsx` | 2 |
| `pages/exams/reports.tsx`، `components/curriculum/curriculum-workspace.tsx`، `app.tsx` | 1 لكل منها |
| `components/grading/register-heading.tsx` | 0 (قيم اللوحة نفسها مكتوبة مباشرة) |

القاعدة 3 («no scattered HEX») و5. ← **QA-F-013**.
