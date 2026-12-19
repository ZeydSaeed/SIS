# Database Blueprint — Reference Only

> **Status:** Architecture reference. Migrations are created from approved phases — not blindly from this file.  
> **Target:** **109** blueprint objects (tables + reporting MVs) across **25** PostgreSQL schemas.  
> **Not counted here:** `intelligence.*` platform tables (see section at end).  
> **PK convention:** `id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY` (ADR-003, ADR-020 D1)  
> **Timestamps:** All transactional tables include `created_at TIMESTAMPTZ`, `updated_at TIMESTAMPTZ`  
> **SSOT note:** Prior 87 reconciled 2026-09-10; +1 `gpa_results` (7.5-U01); +2 ranking snapshot tables (7.5-U05) → **90**; +1 `vocational.workshops` (TV-U12) → **91**; +3 `hr.*` (HR-U01) → **94**; +1 `vocational.workshop_equipment` (TV-U13) → **95**; +1 `admission.application_transfers` (2026-10-06) → **96**; +1 `teachers.teaching_assignments` (2026-10-06) → **97**; timetable workbench (2026-10-08/09): +1 `teachers.academic_titles`, +1 `organization.room_types`, +1 `timetable.test_marks`, +2 `documents.import_batches` / `documents.import_rows` → **102**; attendance & absence management (2026-10-11, migration `2026_10_11_100000`): +6 `attendance.policies`, `attendance.sheet_events`, `attendance.excuses`, `attendance.staff_records`, `attendance.checkin_codes`, `attendance.alerts` → **108**; attendance evidence & exports (2026-10-12, migration `2026_10_12_100000`): +1 `attendance.report_exports`; `attendance.policies` + `qr_enabled` / `nfc_enabled`; `attendance.checkin_codes` + `kind` / `label` → **109**. `results.transcripts` physicalized in 7.5-U07 (was sketch; count unchanged). · «الأرقام التعريفية» (2026-12-13, migration `2026_12_13_200000`): +3 `security.id_code_categories`, `security.staff_duties`, `security.id_codes` (see the `security` schema). · «البوابات الأكاديمية» (2026-12-18, migration `2026_12_18_200000`, PD-038): +1 `security.portal_devices`.

---

## Schema: `organization` (6 tables)

### `organization.ministries`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| code | VARCHAR(20) | UNIQUE NOT NULL |
| name | VARCHAR(255) | NOT NULL |
| name_en | VARCHAR(255) | |
| status | SMALLINT | NOT NULL DEFAULT 1 |
| created_at | TIMESTAMPTZ | NOT NULL |
| updated_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `UNIQUE(code)`, `BTREE(status)`

### `organization.directorates`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| ministry_id | BIGINT | FK → ministries |
| code | VARCHAR(20) | UNIQUE NOT NULL |
| name | VARCHAR(255) | NOT NULL |
| region | VARCHAR(100) | |
| status | SMALLINT | NOT NULL DEFAULT 1 |
| created_at | TIMESTAMPTZ | NOT NULL |
| updated_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(ministry_id)`, `UNIQUE(code)`

### `organization.schools`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| directorate_id | BIGINT | FK → directorates |
| code | VARCHAR(20) | UNIQUE NOT NULL |
| name | VARCHAR(255) | NOT NULL |
| school_type | SMALLINT | NOT NULL |
| address | TEXT | |
| phone | VARCHAR(30) | |
| email | VARCHAR(255) | |
| status | SMALLINT | NOT NULL DEFAULT 1 |
| created_at | TIMESTAMPTZ | NOT NULL |
| updated_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(directorate_id)`, `BTREE(status)`, `UNIQUE(code)`

**Schools / directorates status (2026-10-06):** 1 = نشط, 2 = غير نشط, 3 = مؤرشف (`SchoolStatus` / `DirectorateStatus::Archived`, routes `…/archive`); set on add (create handlers apply it in the same transaction) and edit (status routes). A directorate leaves «نشط» only without active schools.

### `organization.branches`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| school_id | BIGINT | FK → schools |
| code | VARCHAR(20) | NOT NULL |
| name | VARCHAR(255) | NOT NULL |
| description | TEXT | nullable — الوصف (2026-10-06, «الفروع والاختصاصات») |
| address | TEXT | |
| status | SMALLINT | NOT NULL DEFAULT 1 |
| created_at | TIMESTAMPTZ | NOT NULL |
| updated_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(school_id)`, `UNIQUE(school_id, code)`

**Status (2026-10-06):** 1 = نشط, 2 = غير نشط, 3 = مؤرشف — set on add / edit; «حذف» archives (never hard-deleted — referenced by applications / students / enrollments). Legacy 0 → 2 (migration `2026_10_06_140000`). New codes `BR-0001…` (`OrganizationCodeSequence`). A branch leaves «نشط» only without active departments or active enrollments; names are unique among non-archived branches of the school. Operational lists (admission, students, enrollment) use status 1 only.

### `organization.departments`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| school_id | BIGINT | FK → schools |
| branch_id | BIGINT | FK → branches, nullable |
| code | VARCHAR(20) | NOT NULL |
| name | VARCHAR(255) | NOT NULL |
| description | TEXT | nullable — الوصف (2026-10-06) |
| department_type | SMALLINT | NOT NULL |
| status | SMALLINT | NOT NULL DEFAULT 1 |
| created_at | TIMESTAMPTZ | NOT NULL |
| updated_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(school_id)`, `BTREE(branch_id)`

**Status (2026-10-06):** 1 = نشط, 2 = غير نشط, 3 = مؤرشف — set on add / edit; «حذف» archives. New codes `DEP-0001…`. A department used by active enrollments or active curricula neither leaves «نشط» nor moves to another branch; an active department needs an active branch; names unique among non-archived departments of the branch.

### `organization.rooms`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| branch_id | BIGINT | FK → branches |
| code | VARCHAR(20) | NOT NULL |
| name | VARCHAR(100) | NOT NULL |
| capacity | SMALLINT | |
| room_type | SMALLINT | NOT NULL — solver class: 1 any room · 2 practical-capable (follows `supports_practical`) |
| status | SMALLINT | NOT NULL DEFAULT 1 |
| abbreviation | VARCHAR(20) | nullable — «الاختصار» (2026-10-08) |
| color_hue | SMALLINT | nullable, CHECK 0–359 — card hue (2026-10-08) |
| room_number | VARCHAR(20) | nullable — رقم الغرفة |
| building | VARCHAR(100) | nullable — المبنى |
| floor | SMALLINT | nullable, CHECK −5…100 — الطابق |
| location | VARCHAR(150) | nullable — الموقع |
| department_id | BIGINT | FK → departments, nullable, restrict — القسم (of the room's branch) |
| room_type_id | BIGINT | FK → room_types, nullable, restrict — managed type |
| supports_practical | BOOLEAN | NOT NULL DEFAULT false — تدعم العملي |
| equipment | TEXT | nullable — التجهيزات |
| suitable_for | TEXT | nullable — المواد / الأنشطة المناسبة |
| notes | TEXT | nullable |
| created_at | TIMESTAMPTZ | NOT NULL |
| updated_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(branch_id)`, `UNIQUE(branch_id, code)`, `BTREE(room_type_id)` (type usage / filter)

**«الغرف الدراسية» (2026-10-08, migration `2026_10_08_150000`):** page `/organization/rooms` (RoomCataloguePageController → SaveRoom / ChangeRoomStatus / SaveRoomType / ChangeRoomTypeStatus / UpdateOrganizationAppearance; guard `RoomCatalogueGuard`). Existing rooms backfilled to the system types (room_type 2 → «مختبر», else «صف دراسي»). The timetable's legacy room endpoint keeps `supports_practical` / `room_type_id` in step. No school_id column: a room is the school's through its branch (every query joins branches.school_id).

### `organization.room_types` (2026-10-08)

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| school_id | BIGINT | FK → schools, nullable — NULL = system default type (shared, read-only) |
| code | VARCHAR(30) | NOT NULL, UNIQUE (COALESCE(school_id,0), code) |
| name | VARCHAR(100) | NOT NULL |
| abbreviation | VARCHAR(20) | nullable |
| kind | SMALLINT | NOT NULL CHECK IN (1 صف, 2 مختبر, 3 ورشة, 4 قاعة, 9 أخرى) |
| supports_practical | BOOLEAN | NOT NULL DEFAULT false |
| color_hue | SMALLINT | nullable, CHECK 0–359 |
| sort_order | SMALLINT | NOT NULL DEFAULT 0 |
| status | SMALLINT | NOT NULL DEFAULT 1 CHECK IN (1, 2) |
| created_at / updated_at | TIMESTAMPTZ | NOT NULL |

Seeded system types: صف دراسي، مختبر، مختبر حاسوب، مختبر كهرباء، مختبر كيمياء، ورشة، ورشة صناعية، قاعة، غرفة أخرى. Hard DELETE rejected (`organization.reject_room_types_delete`). A type in use by active rooms cannot be retired.

### `organization.page_settings` (2026-12-18, migration `2026_12_18_120000_create_organization_page_settings`)

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK (identity) |
| school_id | BIGINT | NOT NULL, FK → schools (RESTRICT) |
| key | VARCHAR(40) | NOT NULL — `page_heading`; `portals` («البوابات الأكاديمية», PD-038) |
| settings | JSONB | NOT NULL DEFAULT '{}', CHECK object |
| version | INT | NOT NULL DEFAULT 1, CHECK ≥ 1 — +1 on every save |
| updated_by | BIGINT | nullable (users.id, no FK — as `grading.page_settings`) |
| created_at / updated_at | TIMESTAMPTZ | NOT NULL DEFAULT NOW() |

**Indexes:** `UNIQUE(school_id, key)` (the only read: one row by school + key). ENABLE + FORCE RLS on `school_id` (`org_page_settings_school_isolation`); DELETE rejected (`organization.reject_page_settings_delete`, ENABLE ALWAYS) — rows are replaced (upsert, version + 1).

«ترويسة الصفحات» (owner's request, 2026-12-18; PD-036): the school's ONE heading shown on every page (single source). Rules: `App\Application\Organization\Support\PageHeadingTemplate`; written by `SavePageHeadingHandler` (`organization.heading.manage`); read once per request by `EloquentPageHeadingStore` (scoped) into the shared Inertia prop `pageHeading` (once-prop keyed by school + version; skipped on partial reloads). The migration copied each school's latest `grading.page_settings.register_heading` (any year); those grading rows are no longer read.

Key `portals` (PD-038, 2026-12-18): `{students_open, teachers_open, remember_days (0–730, default 365), attempts_per_minute (1–100, default 5), attempts_per_hour (1–1000, default 20)}` — `App\Domain\Portal\ValueObjects\PortalSettings` clamps on read; written by `SavePortalSettingsHandler` (`idcodes.portals`); read by `PagePortalSettingsStore` (scoped); defaults while no row exists.

**Display attributes (2026-10-08, same migration):** `abbreviation VARCHAR(20)` + `color_hue SMALLINT CHECK 0–359` (both nullable; NULL = default) also on `organization.branches`, `organization.departments`, `curriculum.subjects`, `teachers.teachers`, `enrollment.classes`, `enrollment.sections`. Written only by the owning page (UpdateSubject fields, UpdateTeacherAppearance, UpdateOrganizationAppearance, UpdateStructureAppearance); the timetable reads them (`displayCatalog`) and never copies them.

---

## Schema: `academic` (6 tables)

### `academic.academic_years`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| code | VARCHAR(20) | UNIQUE NOT NULL |
| name | VARCHAR(100) | NOT NULL |
| start_date | DATE | NOT NULL |
| end_date | DATE | NOT NULL |
| is_current | BOOLEAN | NOT NULL DEFAULT false |
| status | SMALLINT | NOT NULL DEFAULT 1 (1 فعالة, 2 غير فعالة, 3 قيد الإعداد, 4 مغلقة, 5 مؤرشفة) |
| abbreviation | VARCHAR(20) | NULL — «تلوين» |
| color_hue | SMALLINT | NULL, 0–359 — «تلوين» |
| created_at | TIMESTAMPTZ | NOT NULL |
| updated_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `UNIQUE(code)`, `PARTIAL(is_current) WHERE is_current = true`

**Constraints:** `CHECK (status IN (1..5))`, `CHECK (NOT is_current OR status = 1)`, colour/abbreviation checks (migration `2026_12_13_120000_academic_year_appearance_status_and_events`). Never deleted while used — «حذف آمن» only (no reference anywhere, not current).

**Year lock (2026-12-13, migration `2026_12_13_150000_lock_writes_of_closed_academic_years`):** a closed (4) or archived (5) year is read-only in every module — trigger `academic_year_lock` (function `academic.reject_locked_year_write()`, BEFORE INSERT/UPDATE/DELETE, old and new year) on **every** table with `academic_year_id` raises `academic.year_locked` (SQLSTATE `SY001`); `bootstrap/app.php` turns it into the page message / HTTP 409. `academic_years` itself is not guarded (reopen, colour). **A new table with `academic_year_id` must get the trigger** — `AcademicYearLockTriggersPostgreSqlTest` checks every one.

### `academic.year_events`

The year's dated items besides terms and holidays (owner's request, 2026-12-13). Shared by every school (no school_id).

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| academic_year_id | BIGINT | FK → academic_years (restrict) |
| event_type | SMALLINT | NOT NULL, 1 exam period, 2 registration/admission, 3 occasion/activity, 4 other |
| name | VARCHAR(150) | NOT NULL, not blank |
| start_date | DATE | NOT NULL |
| end_date | DATE | NOT NULL, `>= start_date` |
| created_at | TIMESTAMP | NOT NULL |
| updated_at | TIMESTAMP | NULL |

**Indexes:** `BTREE(academic_year_id, start_date)` — every read is «events of one year in date order».

### `academic.terms`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| academic_year_id | BIGINT | FK → academic_years |
| code | VARCHAR(20) | NOT NULL |
| name | VARCHAR(100) | NOT NULL |
| start_date | DATE | NOT NULL |
| end_date | DATE | NOT NULL |
| term_order | SMALLINT | NOT NULL |
| status | SMALLINT | NOT NULL DEFAULT 1 |
| created_at | TIMESTAMPTZ | NOT NULL |
| updated_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(academic_year_id)`, `UNIQUE(academic_year_id, code)`

### `academic.grade_levels`

| Column | Type | Constraints |
|--------|------|-------------|
| id | SMALLINT | PK |
| code | VARCHAR(10) | UNIQUE NOT NULL |
| name | VARCHAR(100) | NOT NULL |
| level_order | SMALLINT | NOT NULL |
| education_stage | SMALLINT | NOT NULL |
| status | SMALLINT | NOT NULL DEFAULT 1 |

**Indexes:** `UNIQUE(code)`, `BTREE(level_order)`

### `academic.holidays`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| academic_year_id | BIGINT | FK → academic_years |
| school_id | BIGINT | FK → schools, nullable |
| name | VARCHAR(255) | NOT NULL |
| start_date | DATE | NOT NULL |
| end_date | DATE | NOT NULL |
| holiday_type | SMALLINT | NOT NULL (1 official, 2 school, 3 break between terms / mid-year, 4 spring break, 5 end-of-year break — 4/5 app-level, 2026-12-13) |
| status | SMALLINT | NOT NULL DEFAULT 1 (1 in the calendar, 2 taken out — never deleted) |
| created_at | TIMESTAMPTZ | NOT NULL |
| updated_at | TIMESTAMPTZ | NULL |

**Constraints:** `CHECK (status IN (1,2))`, `CHECK (end_date >= start_date)` (PostgreSQL; migration `2026_10_18_100000_add_status_to_academic_holidays`)

**Indexes:** `BTREE(academic_year_id)`, `BTREE(school_id, start_date)`

### `academic.system_settings`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| school_id | BIGINT | FK → schools, nullable |
| setting_key | VARCHAR(100) | NOT NULL |
| setting_value | JSONB | NOT NULL |
| description | TEXT | |
| updated_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `UNIQUE(school_id, setting_key)`

---

## Schema: `vocational` (4 tables)

> **Phase TV-U05:** FORCE RLS on specializations/tracks/specialization_subjects.  
> **Phase TV-U12:** `workshops` catalog with safety capacity CHECK + FORCE RLS.

### `vocational.specializations`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| school_id | BIGINT | FK → schools |
| department_id | BIGINT | FK → organization.departments, nullable — القسم الأب (فرع ← قسم ← اختصاص) |
| code | VARCHAR(20) | NOT NULL |
| name | VARCHAR(255) | NOT NULL |
| description | TEXT | |
| status | SMALLINT | NOT NULL DEFAULT 1 |
| created_at | TIMESTAMPTZ | NOT NULL |
| updated_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(school_id)`, `BTREE(department_id)`, `UNIQUE(school_id, code)`  
**RLS:** ENABLE + FORCE  
**Triggers:** reject hard DELETE

### `vocational.tracks`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| specialization_id | BIGINT | FK → specializations |
| code | VARCHAR(20) | NOT NULL |
| name | VARCHAR(255) | NOT NULL |
| status | SMALLINT | NOT NULL DEFAULT 1 |
| created_at | TIMESTAMPTZ | NOT NULL |
| updated_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(specialization_id)`  
**RLS:** ENABLE + FORCE (via specialization.school_id)  
**Triggers:** reject hard DELETE

### `vocational.specialization_subjects`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| specialization_id | BIGINT | FK → specializations |
| subject_id | BIGINT | FK → curriculum.subjects |
| is_required | BOOLEAN | NOT NULL DEFAULT true |
| credit_hours | SMALLINT | |
| status | SMALLINT | 1=Active, 2=Inactive (TV-U06) |

**Indexes:** `UNIQUE(specialization_id, subject_id)`  
**RLS:** ENABLE + FORCE (via specialization.school_id)  
**Triggers:** reject hard DELETE

### `vocational.workshops` — Phase TV-U12 LIVE

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| school_id | BIGINT | FK → schools |
| code | VARCHAR(20) | NOT NULL |
| name | VARCHAR(255) | NOT NULL |
| capacity | SMALLINT | NOT NULL CHECK > 0 |
| safety_capacity | SMALLINT | NOT NULL CHECK > 0 AND ≤ capacity |
| room_id | BIGINT | FK → organization.rooms, nullable ON DELETE SET NULL |
| status | SMALLINT | NOT NULL DEFAULT 1 — 1=Active, 2=Inactive |
| created_at | TIMESTAMPTZ | NOT NULL |
| updated_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(school_id)`, `BTREE(school_id, status)`, `UNIQUE(school_id, code)`  
**Security (Phase TV-U12):** FORCE RLS school isolation. Hard DELETE rejected.  
**v1 HTTP:** Create/List catalog + soft deactivate/reactivate (`POST …/workshops/{id}/deactivate|reactivate`). section_batches / assignment enforce HOLD.

### `vocational.workshop_equipment` — Phase TV-U13 LIVE

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| school_id | BIGINT | FK → schools (**TV delta** for RLS) |
| workshop_id | BIGINT | FK → workshops |
| code | VARCHAR(40) | NOT NULL |
| name | VARCHAR(255) | NOT NULL |
| quantity | SMALLINT | NOT NULL CHECK > 0 |
| status | SMALLINT | NOT NULL DEFAULT 1 — 1=Active, 2=Inactive |
| created_at / updated_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(school_id)`, `BTREE(workshop_id, status)`, `UNIQUE(workshop_id, code)`  
**Security:** FORCE RLS. Hard DELETE rejected. Soft deactivate via status (**TV-U14**).  
**v1 HTTP:** `POST/GET …/vocational/workshops/{id}/equipment`; `POST …/workshop-equipment/{id}/deactivate|reactivate`

---

## Schema: `students` (4 tables)

### `students.students`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| school_id | BIGINT | FK → organization.schools, nullable |
| branch_id | BIGINT | FK → organization.branches, nullable — الفرع |
| department_id | BIGINT | FK → organization.departments, nullable, restrict — القسم / الاختصاص (المصدر الوحيد؛ الاسم يُقرأ من الجدول) |
| public_id | UUID | UNIQUE NOT NULL DEFAULT gen_random_uuid() (enforced by migration `2026_10_08_100000`; it was nullable without default and empty for every student) |
| student_code | VARCHAR(50) | UNIQUE NOT NULL |
| national_id | VARCHAR(20) | UNIQUE |
| first_name | VARCHAR(100) | NOT NULL — اسم الطالب |
| middle_name | VARCHAR(100) | legacy middle; prefer father_name |
| father_name | VARCHAR(100) | اسم الأب |
| grandfather_name | VARCHAR(100) | اسم الجد |
| great_grandfather_name | VARCHAR(100) | اسم أب الجد |
| last_name | VARCHAR(100) | NOT NULL — اللقب |
| mother_name | VARCHAR(100) | اسم الأم |
| maternal_father_name | VARCHAR(100) | اسم أب الأم |
| maternal_grandfather_name | VARCHAR(100) | اسم جد الأم |
| full_name | VARCHAR(255) | NOT NULL — computed display |
| guardian_triple_name | VARCHAR(255) | اسم ولي أمره الثلاثي |
| gender | SMALLINT | NOT NULL — 1=ذكر, 2=أنثى |
| birth_date | DATE | NOT NULL — التولد |
| mawalid_date | DATE | المواليد |
| birth_place | VARCHAR(255) | |
| nationality | VARCHAR(50) | الجنسية |
| governorate | VARCHAR(100) | المحافظة |
| neighborhood | VARCHAR(100) | الحي |
| locality | VARCHAR(100) | المحلة |
| house_number | VARCHAR(50) | رقم الدار |
| registration_place | VARCHAR(255) | محل التسجيل |
| religion | SMALLINT | NOT NULL DEFAULT 1 — 1=مسلم, 2=مسيحي, 3=أخرى; CHECK IN (1,2,3) |
| previous_school_name | VARCHAR(255) | اسم المدرسة المنقول منها |
| transfer_document_number | BIGINT | رقم وثيقة النقل |
| transfer_document_date | DATE | تاريخ وثيقة النقل |
| school_start_date | DATE | تاريخ ابتداء الدوام |
| grade_level_id | SMALLINT | FK → academic.grade_levels, nullable, restrict — صف القبول (المصدر الوحيد؛ الاسم يُقرأ من grade_levels.name) |
| admitted_academic_year_id | BIGINT | FK → academic.academic_years, nullable — سنة القبول المحفوظة بعد التحويل |
| notes | TEXT | الملاحظات |
| mobile | VARCHAR(30) | رقم موبايل الطالب (PII) |
| guardian_mobile | VARCHAR(30) | رقم موبايل ولي الأمر (PII) |
| email | VARCHAR(255) | البريد الإلكتروني (PII) |
| school_name | VARCHAR(255) | المدرسة (تسمية سجل؛ school_id يبقى سياق المستأجر) |
| father_occupation | VARCHAR(100) | وظيفة الأب — nullable |
| mother_occupation | VARCHAR(100) | وظيفة الأم — nullable |
| administrative_unit | SMALLINT | الوحدة الإدارية — nullable; CHECK IN (1,2,3) |
| graduation_year | SMALLINT | سنة التخرج — nullable; CHECK 1950–2100 |
| previous_gpa | DECIMAL(5,2) | المعدل — nullable; CHECK 0–100 |
| previous_study_track | SMALLINT | مرحلة الدراسة السابقة — nullable; CHECK IN (1–6) — same set as admission (6 = متوسطة), migration `2026_10_08_130000` |
| mathematics_grade | DECIMAL(5,2) | درجة الرياضيات — nullable; CHECK 0–100 |
| physics_grade | DECIMAL(5,2) | درجة الطبيعيات — nullable; CHECK 0–100 |
| request_kind | SMALLINT | قناة القبول المحفوظة من الاستمارة — nullable; CHECK IN (1,2); 1=تحويل أكاديمي→مهني، 2=قبول مهني |
| photo_storage_key | VARCHAR(500) | |
| status | SMALLINT | NOT NULL DEFAULT 1 |
| created_at | TIMESTAMPTZ | NOT NULL |
| updated_at | TIMESTAMPTZ | NOT NULL |

**Indexes:**
- `BTREE(school_id)`
- `BTREE(branch_id)`
- `BTREE(admitted_academic_year_id)` — student list year filter
- (no index on `department_id` / `grade_level_id` — reads join out to the catalogs' primary keys; the enrollments department filter uses it only as the fallback for enrollments without a department; add per indexing governance when a query needs it)

**Workflow A1 (2026-10-04):** `department_id` / `grade_level_id` are kept in sync by the student repository on every create/update (exact names within the school; `branch_id` filled from the department when missing). Backfill existing rows per school: `php artisan sis:backfill-student-placement-ids [--school=] [--dry-run]` (RLS-safe, fills NULLs only; a no-op once the names are dropped).

**Placement ids only (2026-10-05, user-approved):** `department_name` / `admitted_class_name` dropped (migration `2026_10_05_130000`, refuses while any name lacks its id; `down()` re-adds and refills from the ids). Writes still accept the names from forms/admission and store ids (`StudentPlacementIdResolver`; an unchanged name keeps its id; an unknown name or a department outside the chosen branch is rejected — `student.placement.*`). Reads expose the same keys (`department_name`, `admitted_class_name`) joined from `organization.departments` / `academic.grade_levels`.

**Student ↔ enrollment sync (2026-10-05):** identity fields are read live by the enrollments page. A branch/department change on the student page moves the active enrollment through `ApplyEnrollmentPlacementChange` (same class/section; history; curriculum re-applied from the outbox via `ApplyCurriculumOnEnrollmentPlacementUpdated`) — port `StudentEnrollmentPlacementPort`. A placement change on the enrollments page writes `branch_id` / `department_id` back to the student. The grade of an enrolled student is changed on the enrollments page only (`student.placement.grade_locked`).
- `UNIQUE(student_code)`
- `UNIQUE(national_id)` (partial: WHERE national_id IS NOT NULL)
- `PARTIAL(status) WHERE status = 1` — active students
- `INCLUDE(student_code, full_name) ON (status)` — covering for lists


**Integrity (2026-10-06, migration `2026_10_06_150000`):** hard DELETE is forbidden (trigger `students_students_reject_hard_delete`) — change status instead. `student_code` (`STU-%06d`) is generated inside the creating transaction under `pg_advisory_xact_lock`. **RLS: not enabled** — tenant isolation is by `school_id` filters in repositories (see TECHNICAL DEBT in the change report).
### `students.student_contacts`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| student_id | BIGINT | FK → students |
| contact_type | SMALLINT | NOT NULL |
| value | VARCHAR(255) | NOT NULL |
| is_primary | BOOLEAN | NOT NULL DEFAULT false |
| created_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(student_id)`, `BTREE(student_id, contact_type)`

### `students.student_addresses`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| student_id | BIGINT | FK → students |
| address_type | SMALLINT | NOT NULL |
| address_line | TEXT | NOT NULL |
| city | VARCHAR(100) | |
| region | VARCHAR(100) | |
| postal_code | VARCHAR(20) | |
| is_current | BOOLEAN | NOT NULL DEFAULT true |
| created_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(student_id)`, `PARTIAL(is_current) WHERE is_current = true`

### `students.student_documents`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| school_id | BIGINT | FK → schools (**STU-DOC-U01** RLS denorm) |
| student_id | BIGINT | FK → students |
| document_type | SMALLINT | NOT NULL — 1=Identity, 2=Certificate, 3=Qualification, 4=Medical, 9=Other; **admission ID pack:** 11=Student national ID front, 12=Student national ID back, 13=Father national ID front, 14=Father national ID back, 15=Mother national ID front, 16=Mother national ID back, 17=Residence card front, 18=Residence card back, 19=Graduation certificate, 20=Personal photo (صورة شخصية) |
| storage_key | VARCHAR(500) | NOT NULL |
| file_name | VARCHAR(255) | NOT NULL |
| mime_type | VARCHAR(100) | NOT NULL |
| file_size | BIGINT | NOT NULL ≥ 0 |
| file_hash | VARCHAR(64) | NOT NULL (sha256 hex) |
| uploaded_by | BIGINT | FK → users, nullable |
| status | SMALLINT | NOT NULL DEFAULT 1 — 1=Active, 2=Voided (**STU-DOC-U01**) |
| created_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(student_id)`, `BTREE(student_id, document_type)`, `BTREE(school_id, created_at)`  
**Security (STU-DOC-U01):** FORCE RLS on `school_id`; hard DELETE rejected; soft void via `status`.  
**v1 HTTP:** `POST/GET …/students/{id}/documents`; `POST …/student-documents/{id}/void` (metadata).  
**Binary (STU-DOC-U02):** `POST …/students/{id}/documents/upload`; `GET …/student-documents/{id}/content` via `DocumentObjectStoragePort` / local `sis_documents`. S3/AV/PDF HOLD.  
**Note:** Coexists with `documents.files` (generic entity store).

---

## Schema: `guardians` (3 tables)

### `guardians.guardians`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| national_id | VARCHAR(20) | UNIQUE |
| first_name | VARCHAR(100) | NOT NULL |
| last_name | VARCHAR(100) | NOT NULL |
| full_name | VARCHAR(255) | NOT NULL |
| phone | VARCHAR(30) | |
| email | VARCHAR(255) | |
| occupation | VARCHAR(100) | |
| created_at | TIMESTAMPTZ | NOT NULL |
| updated_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `UNIQUE(national_id)`, `BTREE(phone)`

### `guardians.student_guardians`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| student_id | BIGINT | FK → students.students |
| guardian_id | BIGINT | FK → guardians |
| relationship_type | SMALLINT | NOT NULL |
| is_primary | BOOLEAN | NOT NULL DEFAULT false |
| is_emergency_contact | BOOLEAN | NOT NULL DEFAULT false |
| created_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(student_id)`, `BTREE(guardian_id)`, `UNIQUE(student_id, guardian_id)`

### `guardians.guardian_addresses`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| guardian_id | BIGINT | FK → guardians |
| address_line | TEXT | NOT NULL |
| city | VARCHAR(100) | |
| is_current | BOOLEAN | NOT NULL DEFAULT true |
| created_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(guardian_id)`

---

## Schema: `admission` (3 tables)

### `admission.application_periods`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| academic_year_id | BIGINT | FK → academic_years |
| school_id | BIGINT | FK → schools, **nullable — legacy; NULL for all periods since 2026-10-06** (periods are shared by every school in the academic year) |
| directorate_id | BIGINT | FK → organization.directorates, nullable, restrict — **المديرية** (2026-10-06): only the directorate's schools file applications in the period; required for new periods, fixed after creation; NULL = legacy period shared by every school |
| name | VARCHAR(255) | NOT NULL |
| start_date | TIMESTAMPTZ | NOT NULL |
| end_date | TIMESTAMPTZ | NULL — open-ended period when NULL (2026-10-05) |
| max_applications | INTEGER | nullable; CHECK NULL OR > 0 — capacity **per school** in the shared period (2026-10-06) |
| status | SMALLINT | NOT NULL DEFAULT 1; CHECK IN (0,1,2) |
| created_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(academic_year_id, school_id)`, `BTREE(school_id, academic_year_id, status)` (legacy), `BTREE(academic_year_id, status)` — shared period list per year

**RLS (2026-10-06):** `admission_periods_context` — readable/writable inside **any** school context; fail-closed without one. Periods belong to the academic year, not a school.

**Directorate (2026-10-06, migration `2026_10_06_120000`):** backfilled from the single directorate of a period's applications' schools (or the only active directorate for a period without applications). Enforced in `CreateApplicationDraftGuard` / `TransferApplicationGuard` (`admission.period_directorate_mismatch`); a period's directorate must be one of the user's schools' active directorates (`ValidatesApplicationDirectorate`). No index — periods are listed per year (`academic_year_id, status`) and filtered by the user's directorates in memory. Applications: the branch must belong to the chosen school and the department to that branch (`ValidatesApplicationPlacement`).

**CHECK:** `end_date >= start_date` (passes when end_date IS NULL)

**Integrity (2026-10-06, migration `2026_10_06_150000`):** `academic_year_id` is fixed after insert (trigger `admission_application_periods_lock_academic_year`) — applications inherit their year from the period. Edit / status / archive require the period's directorate to be one of the user's directorates (`ApplicationPeriodManagementGuard`; legacy periods without a directorate stay editable). Error codes `admission.period_academic_year_locked`, `admission.period_out_of_scope`.

### `admission.applications`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| application_period_id | BIGINT | FK → application_periods |
| school_id | BIGINT | FK → organization.schools, **NOT NULL** (2026-10-06) — tenant: the school chosen on the application |
| application_number | VARCHAR(50) | UNIQUE NOT NULL |
| first_name | VARCHAR(100) | NOT NULL — اسم الطالب |
| father_name | VARCHAR(100) | nullable — اسم الأب (مطلوب عند الإنشاء) |
| grandfather_name | VARCHAR(100) | nullable — اسم الجد |
| great_grandfather_name | VARCHAR(100) | nullable — اسم أب الجد |
| last_name | VARCHAR(100) | NOT NULL — اللقب |
| mother_name | VARCHAR(100) | nullable — اسم الأم |
| maternal_father_name | VARCHAR(100) | nullable — اسم أب الأم |
| maternal_grandfather_name | VARCHAR(100) | nullable — اسم جد الأم |
| national_id | VARCHAR(20) | nullable — رقم هوية الأحوال المدنية — **not** globally unique |
| birth_date | DATE | NOT NULL — التولد |
| birth_place | VARCHAR(255) | nullable — محل الولادة |
| gender | SMALLINT | NOT NULL; CHECK IN (1, 2) |
| target_school_id | BIGINT | FK → organization.schools, nullable — mirror of `school_id` (kept for existing readers) |
| branch_id | BIGINT | FK → organization.branches, nullable — الفرع (عند الربط بالمؤسسة) |
| branch_name | VARCHAR(100) | nullable — اسم الفرع من قائمة القبول الثابتة |
| grade_level_id | SMALLINT | FK → grade_levels, **nullable** (قائمة المراحل لاحقاً) |
| intended_grade_name | VARCHAR(100) | nullable — نص المرحلة المطلوبة حتى ضبط القائمة |
| request_kind | SMALLINT | NOT NULL DEFAULT 2; CHECK IN (1, 2) — قناة القبول: 1=تحويل أكاديمي→مهني، 2=قبول مهني |
| department_name | VARCHAR(100) | nullable — القسم (قائمة لاحقاً) |
| department_id | BIGINT | FK → organization.departments, nullable, restrict — الاختصاص (المصدر الوحيد؛ resolved at write time; names are read back from the table, `department_name` stays as the "as applied" snapshot) — migration `2026_10_08_120000` |
| specialization_id | BIGINT | FK → specializations, nullable |
| specialization_name | VARCHAR(100) | nullable — الاختصاص (نص حتى ضبط القائمة) |
| governorate | VARCHAR(100) | nullable — المحافظة |
| administrative_unit | SMALLINT | nullable; CHECK IN (1, 2, 3) — 1=المركز، 2=قضاء، 3=ناحية |
| neighborhood | VARCHAR(100) | nullable — الحي |
| student_mobile | VARCHAR(20) | nullable — رقم موبايل الطالب |
| guardian_mobile | VARCHAR(20) | nullable — رقم موبايل ولي أمر الطالب |
| father_occupation | VARCHAR(100) | nullable — وظيفة الأب |
| mother_occupation | VARCHAR(100) | nullable — وظيفة الأم |
| previous_school_name | VARCHAR(255) | nullable — اسم المتوسطة المتخرج منها |
| graduation_year | SMALLINT | nullable; CHECK 1950–2100 — سنة التخرج |
| previous_gpa | NUMERIC(5,2) | nullable; CHECK 0–100 — المعدل |
| mathematics_grade | NUMERIC(5,2) | nullable; CHECK 0–100 — درجة الرياضيات (قسم الامن السبراني) |
| physics_grade | NUMERIC(5,2) | nullable; CHECK 0–100 — درجة الطبيعيات (قسم الأجهزة الطبية) |
| previous_study_track | SMALLINT | nullable; CHECK IN (1–6) — 1=علمي، 2=أدبي، 3=صناعي، 4=تجاري، 5=مهني، 6=متوسطة |
| status | SMALLINT | NOT NULL DEFAULT 1; CHECK 1–9 (see ApplicationStatus) |
| submitted_at | TIMESTAMPTZ | |
| reviewed_by | BIGINT | FK → public.users, nullable |
| reviewed_at | TIMESTAMPTZ | |
| notes | TEXT | |
| rejection_reason | TEXT | nullable — سبب الرفض (عند status=مرفوض) |
| withdrawal_reason | TEXT | nullable — سبب الانسحاب (عند status=منسحب) |
| student_id | BIGINT | FK → students.students, nullable — **conversion link only** (Phase 2) |
| created_at | TIMESTAMPTZ | NOT NULL |
| updated_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `UNIQUE(application_number)`, `BTREE(application_period_id)`, `BTREE(status)`, `BTREE(application_period_id, status, created_at, id)` — stage paginated lists, `PARTIAL BTREE(student_id) WHERE student_id IS NOT NULL`, `BTREE(target_school_id)` (JOIN/filter by intended school)

**Identity rule:** Applicant PII lives on the application until conversion. Do **not** create `admission.students`. Waitlist = status 5; interviews/status_history tables deferred (not in 87 SSOT).

**Indexes (2026-10-06):** `BTREE(school_id, application_period_id, status)` — per-school stage lists in shared periods.

**RLS (2026-10-06):** `admission_applications_school_isolation` — `school_id = app.current_school_id` (fail-closed). `admission_applications_transfer` (FOR UPDATE) — row visible in the source school; the new row must equal transaction-local `app.transfer_target_school_id` (set only by the transfer handler after authorization). School, request kind and period (academic year) change **only** through the transfers page (`/transfers`).

**Integrity (2026-10-06, migration `2026_10_06_150000`):** a row with `student_id` set cannot be deleted (trigger `admission_applications_reject_converted_delete`). Accept → student conversion is one transaction (single + bulk): a failed conversion rolls back the status change. `application_number` is generated under `pg_advisory_xact_lock` per `APP-{school}-{year}-` prefix.

### `admission.application_transfers` (2026-10-06)

History of moves made on the transfers page (append-only — UPDATE/DELETE rejected by trigger).

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| application_id | BIGINT | FK → applications |
| from_school_id | BIGINT | FK → organization.schools |
| to_school_id | BIGINT | FK → organization.schools |
| from_request_kind | SMALLINT | NOT NULL; CHECK IN (1, 2) |
| to_request_kind | SMALLINT | NOT NULL; CHECK IN (1, 2) |
| from_period_id | BIGINT | FK → application_periods |
| to_period_id | BIGINT | FK → application_periods |
| reason | TEXT | nullable |
| transferred_by | BIGINT | FK → public.users, nullable (SET NULL) |
| created_at | TIMESTAMPTZ | NOT NULL DEFAULT NOW() |

**Indexes:** `BTREE(application_id)`
**Checks:** at least one of school / request kind / period changes.
**RLS:** FORCE — `app.current_school_id IN (from_school_id, to_school_id)`.

### `admission.application_documents`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| application_id | BIGINT | FK → applications |
| document_type | SMALLINT | NOT NULL; CHECK > 0 |
| storage_key | VARCHAR(500) | NOT NULL |
| file_name | VARCHAR(255) | NOT NULL |
| file_hash | VARCHAR(64) | NOT NULL |
| created_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(application_id)`

**RLS (2026-10-06):** Fail-closed via parent `applications.school_id`.

---

## Schema: `enrollment` (4 tables)

### `enrollment.classes`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| school_id | BIGINT | FK → schools |
| academic_year_id | BIGINT | FK → academic_years |
| grade_level_id | SMALLINT | FK → grade_levels |
| code | VARCHAR(20) | NOT NULL |
| name | VARCHAR(100) | NOT NULL |
| capacity | SMALLINT | |
| status | SMALLINT | NOT NULL DEFAULT 1 |
| created_at | TIMESTAMPTZ | NOT NULL |
| updated_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(school_id, academic_year_id)`, `UNIQUE(school_id, academic_year_id, code)`  
**Security (ENR-U02):** FORCE RLS school isolation on `school_id`. Hard DELETE rejected by trigger.
**Branch / department (2026-12-13, migration `2026_12_14_100000`, PD-029):** `branch_id BIGINT` FK → organization.branches (RESTRICT, nullable), `department_id BIGINT` FK → organization.departments (RESTRICT, nullable; CHECK needs `branch_id`), `description TEXT` (≤ 1000). Older classes keep NULL («بلا اختصاص») until edited. The class name is unique within its department in the year (app-level); a code may be typed (`[letters digits _ -]{1,20}`, unique per school/year as before) — blank keeps `CLS-n`. No index on the new FKs: the page reads a school/year's classes at once (already indexed).

**Writes (2026-10-06, «الصفوف والشعب» `/organization/classes-sections`):** create / edit via `CreateClassHandler` / `UpdateClassHandler` (`EnrollmentStructureGuard`); codes `CLS-n` generated per school/year under `pg_advisory_xact_lock`. Name unique per school/year (app-level), capacity 1…500 and ≥ active enrollments, `grade_level_id` changes only while the class has no active enrollments (curriculum matches by grade). Delete = deactivate (status 2). No schema change. «الحالة» (نشط 1 / غير نشط 2) can also be set on the add / edit form (2026-10-09): applied in the save transaction with the same transition + outbox event as deactivate / reactivate (`ApplyStructureStatusChange`).

### `enrollment.sections`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| class_id | BIGINT | FK → classes |
| code | VARCHAR(20) | NOT NULL — `SEC-<letter>` (follows the name; numbered `SEC-n` only for legacy names) |
| name | VARCHAR(100) | NOT NULL — the section letter **A / B / C** (single source of truth with the UI pick-lists, 2026-10-13) |
| capacity | SMALLINT | |
| homeroom_teacher_id | BIGINT | FK → teachers.teachers, nullable |
| status | SMALLINT | NOT NULL DEFAULT 1 |
| created_at | TIMESTAMPTZ | NOT NULL |
| updated_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(class_id)`, `UNIQUE(class_id, code)`

**Section letters (2026-10-13, migration `2026_10_13_100000_normalize_section_letters`, data only — no schema change):** names spelled in Arabic (أ / ب / ج, «شعبة أ») were normalised to A / B / C and the code to `SEC-<letter>` when free in the class (ids, links and history unchanged; reversible). The rule is enforced in the application (`SectionLetter`, `EnrollmentStructureGuard::sectionNameError` → `enrollment.section_letter_invalid`), not by a CHECK constraint, so legacy / imported rows never block a migration.  
**Security (ENR-U02):** FORCE RLS via parent `classes.school_id`. Hard DELETE rejected by trigger.

**Max capacity (2026-12-13, migration `2026_12_14_100000`, PD-029):** `max_capacity SMALLINT` (nullable, CHECK 1–500 and ≥ `capacity`) and `description TEXT` (≤ 1000). `capacity` = «السعة المسموح بها», `max_capacity` = «الحد الأقصى»: enrollment is refused at the maximum (`placementIsFull` uses `COALESCE(max_capacity, capacity)`) and made with the warning `enrollment.section_over_allowed_capacity` past the allowed capacity. Names: A / B / C or another name up to 50 characters («أخرى»); a code may be typed. A class with a single section shows without its letter (`classSectionLabel`).
**Writes (2026-10-06):** `CreateSectionHandler` / `UpdateSectionHandler`; codes `SEC-n` per class under advisory lock; name unique per class; capacity ≥ active enrollments. `homeroom_teacher_id` (رائد الصف) must be an active teacher of the school in the class's year (`HomeroomTeacherPort` → Teachers repository); an unchanged homeroom stays valid. No schema change. «الحالة» settable from the section form like classes (2026-10-09).

### `enrollment.enrollments`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| student_id | BIGINT | FK → students.students |
| academic_year_id | BIGINT | FK → academic_years |
| school_id | BIGINT | FK → schools |
| branch_id | BIGINT | FK → organization.branches, nullable — الفرع |
| department_id | BIGINT | FK → organization.departments, nullable — القسم |
| class_id | BIGINT | FK → classes |
| section_id | BIGINT | FK → sections |
| specialization_id | ~~removed 2026-09-29~~ | Dropped — الاختصاص في الواجهة = `department_id` |
| enrollment_number | ~~removed 2026-09-29~~ | Dropped — لم يعد يُعرض أو يُخزَّن |
| status | SMALLINT | NOT NULL DEFAULT 1 — 0=Inactive, 1=Active, 2=Cancelled, 4=Dismissed, 3=Transferred, 5=Superseded (prior mid-year placement) |
| effective_from | DATE | NOT NULL |
| effective_to | DATE | |
| enrolled_by | BIGINT | FK → security.users |
| created_at | TIMESTAMPTZ | NOT NULL |
| updated_at | TIMESTAMPTZ | NOT NULL |

**Indexes:**
- `BTREE(student_id)`
- `BTREE(branch_id)`
- `BTREE(department_id)`
- `COMPOSITE(school_id, academic_year_id)`
- `COMPOSITE(student_id, academic_year_id)`
- `PARTIAL UNIQUE(student_id, academic_year_id) WHERE status = 1 AND effective_to IS NULL`

**Placement history:** Mid-year class/section/branch/department change closes the current active row (`status=5` + `effective_to`) and inserts a new active row — does not overwrite placement columns in place.

**Security (ENR-U01):** FORCE RLS school isolation on `school_id` (fail-closed GUC). Hard DELETE rejected by trigger — cancel via `status` + `effective_to`.  
**Note:** Legacy ENABLE-only fail-open policy replaced.

**UI binding note (2026-09-29):** `EnrollmentRecordForm` edits `status`, `effective_from`, `effective_to`, `branch_id`, `department_id` (Arabic **الاختصاص**), `class_id`, `section_id`. Display-only: student name/id/gender/birth, academic year. Removed from UI and DB: `specialization_id`, `enrollment_number`. Stage/grade remain join-only via `classes.grade_level_id` → `academic.grade_levels` (not enrollment columns; not shown on this sheet). Save path: `PUT /enrollments/{id}` → `UpdateEnrollmentPlacementHandler` with Inertia `only` reload so list/dialog reflect DB.

### `enrollment.enrollment_subjects`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| enrollment_id | BIGINT | FK → enrollments |
| subject_id | BIGINT | FK → curriculum.subjects |
| is_elective | BOOLEAN | NOT NULL DEFAULT false |
| status | SMALLINT | NOT NULL DEFAULT 1 — 1=Active, 2=Inactive (**CUR-U05**) |
| created_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(enrollment_id)`, `UNIQUE(enrollment_id, subject_id)`  
**Constraints (CUR-U05):** `status IN (1,2)`; hard DELETE rejected by trigger.  
**Security (CUR-U05):** FORCE RLS via parent enrollment `school_id` + `app.current_school_id`.  
**v1 HTTP:** `POST/GET …/enrollments/{id}/subjects`; `POST …/enrollment-subjects/{link}/deactivate|reactivate`.  
**Prereq gate (CUR-U05/U06):** assign rejects unless every active `curriculum.prerequisites` edge is satisfied by **OR** of: (1) prior enrollment-subject history same student+school (U05); (2) current finalized non-absent `exams.student_grades` with `score >= curriculum.subjects.pass_grade` (U06).

---

## Schema: `teachers` (4 tables)

### `teachers.teachers`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| user_id | BIGINT | FK → security.users, nullable |
| employee_code | VARCHAR(50) | UNIQUE, nullable since `2026_12_15_100000` — a teacher may be added without «الرقم التعريفي» and get it later from «الأرقام التعريفية» |
| national_id | VARCHAR(20) | UNIQUE |
| first_name | VARCHAR(100) | NOT NULL |
| father_name | VARCHAR(100) | nullable — اسم الأب (2026-10-06) |
| grandfather_name | VARCHAR(100) | nullable — اسم الجد (2026-10-06) |
| last_name | VARCHAR(100) | NOT NULL — اللقب |
| full_name | VARCHAR(255) | NOT NULL — first · father · grandfather · last |
| specialization_field | VARCHAR(255) | تخصص الشهادة (certificate), not the branch department |
| degree | SMALLINT | nullable, CHECK 1–8 — «الشهادة الحاصل عليها» (TeacherDegree: 1 إعدادية · 2 دبلوم · 3 بكالوريوس · 4 دبلوم عالي · 5 ماجستير · 6 دكتوراه · 7 ابتدائية · 8 متوسطة — 7/8 added `2026_12_15_100000`); NULL = not stated (2026-11-28, `2026_11_28_110000`) |
| birth_date | DATE | nullable, CHECK > 1900-01-01 — «المواليد» (`2026_12_15_100000`) |
| home_address | VARCHAR(500) | nullable — «عنوان السكن» |
| phone | VARCHAR(30) | nullable — «رقم الهاتف» |
| notes | VARCHAR(1000) | nullable — «الملاحظات» |
| hire_date | DATE | |
| status | SMALLINT | NOT NULL DEFAULT 1 |
| access_locked | BOOLEAN | NOT NULL DEFAULT false — «قفل»: no sign-in through the teacher link (stored; read by the link sign-in when it exists) (2026-11-28, `2026_11_28_110000`) |
| created_at | TIMESTAMPTZ | NOT NULL |
| updated_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `UNIQUE(employee_code)`, `BTREE(status)`  
**Security (Phase 8-U04):** FORCE RLS via `EXISTS teacher_schools` for current school (SELECT/UPDATE). INSERT `WITH CHECK` requires `app.current_school_id` only (register before membership). Hard DELETE rejected by trigger.  
**v1 HTTP:** Register + Update profile; `POST …/change-employee-code` for code value change (8.4-U01).
**Web (2026-11-28):** `employee_code` is shown as «الرقم التعريفي»; `POST /teachers/{id}/new-code` makes one (`TeacherCodeGenerator`: XXXX-XXXX starting with T, alphabet without look-alikes — the cyber_security teachers' shape) through ChangeTeacherEmployeeCode; `POST /teachers/access-lock` sets `access_locked` for a selection; `PATCH /teachers/{id}` takes `degree`.

### `teachers.teacher_schools`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| teacher_id | BIGINT | FK → teachers |
| school_id | BIGINT | FK → schools |
| academic_year_id | BIGINT | FK → academic_years |
| is_primary | BOOLEAN | NOT NULL DEFAULT true |
| employment_type | SMALLINT | nullable, CHECK 1–6 — نوع التعيين in this school/year: 1 ملاك · 2 مكلف · 3 تنسيب · 4 محاضر · 5 عقد (2026-10-06) · 6 أجر يومي (`2026_12_15_100000`) |
| position_title | VARCHAR(255) | nullable — «المنصب الموكل اليه» in this school/year (المدير، معاون، رئيس قسم، إداري …) (`2026_12_15_100000`) |
| assigned_subjects_text | VARCHAR(500) | nullable — the assigned subjects as the school wrote them, while not linked to the curriculum (teaching_assignments stay the source when present) |
| weekly_lessons_min | SMALLINT | nullable, CHECK 0–60 — personal weekly minimum (timetable; migration `2026_10_08_110000`) |
| weekly_lessons_max | SMALLINT | nullable, CHECK 1–60, min ≤ max — personal weekly quota |
| daily_lessons_max | SMALLINT | nullable, CHECK 1–12 — personal daily limit (overrides the school-wide one for this teacher) |
| left_at | TIMESTAMPTZ | nullable — set on soft leave (**8.6-U01**); active = `NULL` |
| created_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(teacher_id)`, `BTREE(school_id, academic_year_id)`  
**Security (Phase 8-U01 / 8.3-U01 / 8.6-U01):** FORCE RLS school isolation on `school_id`. Body RLS on `teachers` / `teacher_qualifications` requires active membership (`left_at IS NULL`). Hard DELETE rejected by trigger.  
**v1 HTTP:** Register creates primary membership; `POST …/assign-school` adds secondary or rejoins left row; `POST …/set-primary-school` moves primary (8.5-U01); `POST …/leave-school` soft-leaves non-primary (8.6-U01).

### `teachers.teacher_subjects`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| teacher_id | BIGINT | FK → teachers |
| subject_id | BIGINT | FK → curriculum.subjects |
| academic_year_id | BIGINT | FK → academic_years |
| school_id | BIGINT | FK → schools |
| created_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(teacher_id, academic_year_id)`, `UNIQUE(teacher_id, subject_id, academic_year_id, school_id)`  
**Security (Phase 8-U01/U02):** FORCE RLS school isolation on `school_id`. Assignment DELETE allowed for unlink (U02); teacher identity DELETE remains forbidden.

### `teachers.teaching_assignments` (2026-10-06, migration `2026_10_06_160000`)

Where a teacher teaches a subject: branch (الفرع) → optional department (الاختصاص), optional class (الصف) → section (الشعبة), per school and academic year. A teacher may hold many rows (several subjects, departments, branches, classes, schools).

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| teacher_id | BIGINT | FK → teachers (restrict) |
| school_id | BIGINT | FK → schools (restrict) |
| academic_year_id | BIGINT | FK → academic_years (restrict) |
| subject_id | BIGINT | FK → curriculum.subjects (restrict) |
| branch_id | BIGINT | FK → organization.branches (restrict) |
| department_id | BIGINT | FK → organization.departments, nullable — NULL = كل اختصاصات الفرع |
| class_id | BIGINT | FK → enrollment.classes, nullable — NULL = كل الصفوف |
| section_id | BIGINT | FK → enrollment.sections, nullable; CHECK section ⇒ class |
| curriculum_subject_id | BIGINT | FK → curriculum.curriculum_subjects (restrict), nullable — the curriculum line it was assigned on («المناهج»); NULL = set on «المعلمون» (2026-11-27) |
| role | SMALLINT | NOT NULL DEFAULT 1, CHECK IN (1, 2) — 1 مدرس المادة / الرئيسي, 2 مدرس مساعد (2026-11-27) |
| subject_type | SMALLINT | nullable, CHECK 1–4 — the part taught (نظري، عملي …; one of the subject's `curriculum.subject_types`, trigger-checked); NULL = the whole subject (2026-11-27, `2026_11_27_160000`) |
| status | SMALLINT | NOT NULL DEFAULT 1, CHECK (1 active, 2 ended) |
| effective_from | DATE | NOT NULL |
| effective_to | DATE | nullable, CHECK ≥ effective_from — set when ended |
| created_at / updated_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(school_id, academic_year_id)` (roster read), partial `UNIQUE(teacher_id, academic_year_id, subject_id, branch_id, COALESCE(department_id,0), COALESCE(class_id,0), COALESCE(section_id,0)) WHERE status = 1`; (2026-11-27, migration `2026_11_27_130000`) partial `BTREE(curriculum_subject_id) WHERE curriculum_subject_id IS NOT NULL` (a curriculum's teachers by line; «حذف المنهج / المادة» by line), (the active unique index above gains `COALESCE(subject_type,0)` — `2026_11_27_160000`). Several main teachers per line / part / section are allowed (`2026_11_27_170000` dropped the one-main index). **Section per teacher (`2026_11_27_170000`):** a line-bound row's `section_id` is the curriculum's section when it names one, else NULL (all sections of the class) or a section of the curriculum's class (trigger).
**Curriculum lines (2026-11-27):** trigger `teaching_assignments_line_check` — a line-bound row has the line's subject and the curriculum's school / year / branch / department / class / section. Rules (`CurriculumTeacherGuard`): the main teacher first, then any number of assistants; the main teacher is replaced («تغيير المدرس الرئيسي» ends the old row) and cannot be ended while assistants remain. «حذف المنهج» / «حذف المادة من المنهج» / «حذف من المناهج وحذف المادة» delete the line-bound rows with the line (safe delete).
**Security:** FORCE RLS school isolation on `school_id`; hard DELETE rejected by trigger (end = status 2 + effective_to).
**Rules (`TeachingAssignmentGuard`):** branch of the school, department of the branch, class of the school/year, section of the class (all active); the subject is in an active curriculum of the school/year for the department (or of any department of the branch when branch-wide, or a general curriculum). Adding an assignment also inserts `teacher_subjects` (المواد المسندة) in the same transaction; unlinking a subject ends its active assignments.

### `teachers.academic_titles` (2026-10-08)

«اللقب العلمي» reference data — global (no school_id, no RLS; same posture as `curriculum.subjects`).

| Column | Type | Constraints |
|--------|------|-------------|
| id | SMALLINT | PK (identity) |
| code | VARCHAR(20) | UNIQUE NOT NULL |
| name | VARCHAR(60) | NOT NULL |
| abbreviation | VARCHAR(20) | nullable |
| sort_order | SMALLINT | NOT NULL DEFAULT 0 |
| status | SMALLINT | NOT NULL DEFAULT 1 CHECK IN (1, 2) |
| created_at / updated_at | TIMESTAMPTZ | NOT NULL |

Seeded: مدرس، مدرس أول، مدرس مساعد، أستاذ، أستاذ مساعد، دكتور، مهندس، معلم، مدرب فني. `teachers.teachers.academic_title_id SMALLINT` FK → academic_titles (nullable, restrict). Hard DELETE rejected.

### `teachers.teacher_qualifications`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| teacher_id | BIGINT | FK → teachers |
| qualification_type | SMALLINT | NOT NULL |
| title | VARCHAR(255) | NOT NULL |
| institution | VARCHAR(255) | |
| year_obtained | SMALLINT | |
| document_storage_key | VARCHAR(500) | |
| status | SMALLINT | NOT NULL DEFAULT 1 — 1=Active, 2=Voided (**8.1-U03**) |
| effective_from | TIMESTAMPTZ | NOT NULL |
| effective_to | TIMESTAMPTZ | nullable (set on void) |
| created_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(teacher_id)`, `BTREE(teacher_id, status)`  
**Security (Phase 8-U01 / 8.1 / 8.1-U03 / 8-U04 / 8.2-U01):** Hard DELETE rejected by trigger. HTTP Add/List/Void + AttachDocument (`document_id` → `document_storage_key`) via school membership. FORCE RLS via `EXISTS teacher_schools` for current school (USING + WITH CHECK).

---

## Schema: `curriculum` (4 tables)

### `curriculum.subjects`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| code | VARCHAR(20) | UNIQUE NOT NULL |
| name | VARCHAR(255) | NOT NULL |
| name_en | VARCHAR(255) | |
| subject_type | SMALLINT | NOT NULL |
| credit_hours | SMALLINT | |
| max_grade | SMALLINT | NOT NULL DEFAULT 100 |
| pass_grade | SMALLINT | NOT NULL DEFAULT 50 |
| prerequisites_text | VARCHAR(500) | nullable — optional free-text prerequisites note (display); formal edges remain in `curriculum.prerequisites` |
| status | SMALLINT | NOT NULL DEFAULT 1 |
| created_at | TIMESTAMPTZ | NOT NULL |
| updated_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `UNIQUE(code)`, `BTREE(status)`  
**Constraints (CUR-U02):** `subject_type IN (1,2,3)`, `status IN (1,2)`, `pass_grade <= max_grade`; hard DELETE rejected by trigger.  
**v1 HTTP:** `POST/GET …/curriculum/subjects`; `PATCH …/subjects/{id}`; `POST …/subjects/{id}/deactivate|reactivate`.
**«نوع المادة» — several types (2026-11-27, migration `2026_11_27_140000`):** `subject_type` is now the subject's **primary** type (the first of its set, ascending 1 أساسي · 2 اختصاص · 3 عملي · 4 نظري) — attendance and the timetable read it; the full set is `curriculum.subject_types`. Trigger `subjects_primary_type_in_set` (AFTER INSERT / UPDATE OF subject_type) puts the primary type into the set for every writer.

### `curriculum.subject_types` (2026-11-27, migration `2026_11_27_140000`)

Every type of a subject (عملي + نظري, أساسي + عملي …). Global like `curriculum.subjects` (no school_id, no RLS).

| Column | Type | Constraints |
|--------|------|-------------|
| subject_id | BIGINT | FK → curriculum.subjects (restrict) |
| subject_type | SMALLINT | NOT NULL, CHECK BETWEEN 1 AND 4 |
| hours | SMALLINT | nullable, CHECK 0–40 — weekly hours of this type (2026-11-27, `2026_11_27_150000`); when any are set, `subjects.credit_hours` = their total |
| created_at | TIMESTAMPTZ | NOT NULL DEFAULT now() |

**Keys:** `PRIMARY KEY (subject_id, subject_type)` — the subject's set by PK (list reads use a correlated `string_agg` on it); no other index (the timetable's practical-subject list scans this small catalogue table).
**Writes:** `CreateSubject` / `UpdateSubject` (`subject_types`, or one `subject_type` from older callers) replace the set in the same transaction; «حذف المادة» deletes the set with the subject (safe delete). The «المواد» type filter matches any type of the set.


### `curriculum.curricula`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| school_id | BIGINT | FK → schools |
| academic_year_id | BIGINT | FK → academic_years |
| grade_level_id | SMALLINT | FK → grade_levels |
| specialization_id | BIGINT | FK → specializations, nullable — legacy, no longer set by the UI |
| department_id | BIGINT | FK → organization.departments, nullable, restrict — الاختصاص (department of the branch); 2026-10-05 |
| branch_id | BIGINT | FK → organization.branches, nullable, restrict — الفرع (backfilled from the department); 2026-11-27 |
| class_id | BIGINT | FK → enrollment.classes, nullable, restrict — الصف; 2026-11-27 |
| section_id | BIGINT | FK → enrollment.sections, nullable, restrict — الشعبة; CHECK section ⇒ class + branch; 2026-11-27 |
| name | VARCHAR(255) | NOT NULL |
| status | SMALLINT | NOT NULL DEFAULT 1 |
| created_at | TIMESTAMPTZ | NOT NULL |
| updated_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(school_id, academic_year_id, grade_level_id)` (no index on `department_id` — matching already narrows by this index); partial `UNIQUE(school_id, academic_year_id, branch_id, COALESCE(department_id,0), section_id) WHERE status = 1 AND section_id IS NOT NULL` (`curricula_active_scope_unique`, 2026-11-27 — one active curriculum per branch / department / section)
**Place (2026-11-27, migrations `2026_11_27_130000` / `_170000`):** the «المناهج» page requires الفرع، الاختصاص، الصف (`CreateCurriculumPageRequest`); the section is chosen per teacher assignment (a curriculum may still name one); partial `UNIQUE(school_id, academic_year_id, branch_id, COALESCE(department_id,0), class_id) WHERE status = 1 AND section_id IS NULL AND class_id IS NOT NULL` (`curricula_active_class_scope_unique`); the v1 API keeps the place optional. Trigger `curricula_scope_check`: branch of the school, department of the branch, class of the school / year / grade level, section of the class. (2026-12-19) `CreateCurriculumGuard` also refuses a class that names another branch / department (`curriculum.class_not_in_department`): each specialization has its own «الأول / الثاني …». The department of a curriculum whose lines have teachers cannot change (`curriculum.scope_locked_by_teachers`). «مكتمل» = it has active lines and each has an active main teacher (`teachers.teaching_assignments.role = 1`).  
**Governance (2026-10-05):** a curriculum belongs to a branch's الاختصاص via `department_id` and governs the enrollments of that department (NULL = all departments) for its year + class level. The separate vocational specialization is no longer used by the UI; columns kept (reversible).  
**Security (CUR-U03):** FORCE RLS on `school_id`; hard DELETE rejected by trigger; soft `status`.  
**v1 HTTP:** `POST/GET …/curriculum/curricula`; `POST …/curricula/{id}/deactivate|reactivate`.  
**CUR-U07/U08/U09:** optional `specialization_id` on create; `PATCH …/curricula/{id}` updates `name` and/or assigns/clears specialization on active curricula. `academic_year_id` / `grade_level_id` immutable via PATCH.

### `curriculum.curriculum_subjects`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| curriculum_id | BIGINT | FK → curricula |
| subject_id | BIGINT | FK → subjects |
| weekly_hours | SMALLINT | |
| is_required | BOOLEAN | NOT NULL DEFAULT true |
| subject_order | SMALLINT | NOT NULL DEFAULT 0 |
| status | SMALLINT | NOT NULL DEFAULT 1 — 1=Active, 2=Inactive (**CUR-U03**) |
| created_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(curriculum_id)`, `UNIQUE(curriculum_id, subject_id)`, `BTREE(curriculum_id, status)`  
**Security (CUR-U03):** FORCE RLS via parent curriculum school; hard DELETE rejected; soft deactivate.  
**v1 HTTP:** `POST/GET …/curricula/{id}/subjects`; `POST …/curriculum-subjects/{link}/deactivate|reactivate`.

### `curriculum.prerequisites`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| subject_id | BIGINT | FK → subjects |
| prerequisite_subject_id | BIGINT | FK → subjects |
| status | SMALLINT | NOT NULL DEFAULT 1 — 1=Active, 2=Inactive (**CUR-U01**) |
| created_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `UNIQUE(subject_id, prerequisite_subject_id)`, `BTREE(subject_id)`  
**Constraints:** `CHECK (subject_id <> prerequisite_subject_id)`, `CHECK (status IN (1,2))`  
**Security (CUR-U01):** Global catalog (no school_id / no RLS) — same posture as `subjects`. Hard DELETE forbidden by trigger; soft deactivate via `status`.  
**v1 HTTP:** `POST/GET …/curriculum/subjects/{id}/prerequisites`; `POST …/curriculum/prerequisites/{id}/deactivate|reactivate`.

---

## Schema: `timetable` (14 tables — engine 2026-10-07: ADR-021 / ADR-022)

### `timetable.periods`

> **Phase TV-U01:** FORCE RLS + reject hard DELETE. PK remains SMALLINT (attendance contract; HD-TV-004 debt).

| Column | Type | Constraints |
|--------|------|-------------|
| id | SMALLINT | PK |
| school_id | BIGINT | FK → schools |
| period_number | SMALLINT | NOT NULL |
| start_time | TIME | NOT NULL |
| end_time | TIME | NOT NULL |
| period_type | SMALLINT | NOT NULL DEFAULT 1 |

**Indexes:** `UNIQUE(school_id, period_number) WHERE status = 1` (`periods_school_number_active_uidx`, 2026-10-08 — was a full UNIQUE)  
**RLS:** ENABLE + FORCE (`periods_school_isolation`)  
**Triggers:** `periods_reject_delete`

**Presentation & retirement (2026-10-08, migration `2026_10_08_150100`):** `name VARCHAR(60)`, `abbreviation VARCHAR(20)`, `color_hue SMALLINT` (0–359), `show_in` / `print_in SMALLINT DEFAULT 31` (bitmask 1 general · 2 teachers · 4 sections · 8 students · 16 rooms), `status SMALLINT DEFAULT 1` (2 = a removed break, retired — never deleted). Readers use active rows only. «الاستراحات» `POST /timetable/periods/reshape` (ReshapeSchoolDay → Domain `BellScheduleCalculator`): insert / move / resize / remove a break, re-time one period (with or without moving the following ones), fixed pattern — the whole day is written in one transaction, lesson ids kept.

**«توقيت الحصص» writes (2026-10-06, no schema change):** web `POST/PATCH /timetable/periods` (CreatePeriod / UpdatePeriod, policy `managePeriods` = `timetable.schedule.update`). `period_type`: 1 = lesson, 2 = break. Domain `PeriodTimeGuard`: start < end, unique number (1–20), no overlapping minutes. A break holds no schedules (`timetable.period_not_lesson`); a period with active schedules cannot become a break (`timetable.period_has_lessons`). Periods are re-timed, never deleted.

### `timetable.schedules`

> **Phase TV-U02:** Operational capacity schedule rows — **not** grade/result SSOT.  
> Enrichment vs sketch: `school_id`, soft lifecycle (`lifecycle_status` + `cancelled_at`), conflict partial uniques, FORCE RLS.

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK IDENTITY |
| school_id | BIGINT | FK → schools NOT NULL |
| section_id | BIGINT | FK → enrollment.sections |
| academic_year_id | BIGINT | FK → academic_years |
| day_of_week | SMALLINT | CHECK 1–7 |
| period_id | SMALLINT | FK → periods (composite with school_id) |
| subject_id | BIGINT | FK → curriculum.subjects |
| teacher_id | BIGINT | FK → teachers.teachers |
| room_id | BIGINT | FK → rooms, nullable |
| lifecycle_status | SMALLINT | 1=Active, 2=Cancelled |
| cancelled_at | TIMESTAMPTZ | NULL iff Active |
| correlation_id / created_by | | |
| created_at / updated_at | TIMESTAMPTZ | |

**Indexes:** partial UNIQUE active section/teacher/room slots; BTREE school/year, section/year  
**RLS:** ENABLE + FORCE  
**Triggers:** reject hard DELETE

**Builder writes (2026-10-06, no schema change):** web `POST /timetable/schedules/{id}/swap` («استبدال», same section), `POST …/{id}/shift` («زحف» ±1 period, the adjacent block slides to the first free period), `POST /timetable/schedules/auto-place` («توزيع تلقائي», Domain `TimetableAutoPlacer`). Multi-row moves use `relocate()`: inside one transaction the moved rows step aside (lifecycle 2 + `cancelled_at`, so the active-slot partial uniques never collide), then land one by one with the section/teacher conflict checks and return to lifecycle 1 — the final state is all-active. «تدقيق الجدول» (Domain `TimetableAuditor`) is computed on read; nothing is stored. Rules: teacher ≤ 6 lessons a day, subject ≤ 2 a day per section, practical (`subject_type` 3) as doubles — two consecutive lessons with a changeover ≤ 10 minutes (the main 15-minute break splits a double). `POST /timetable/periods/arrange` («توزيع الاستراحات تلقائياً», Domain `SchoolDayPlanner`) re-times the day with the same lesson periods (ids kept, so placed lessons stay): breaks 5 · 5 · 15 (middle) · 5 · 10 · 5 …; renumbering parks numbers at +100 inside the transaction. Section ↔ branch / department for the builder's filters and «عرض الكل» split = students' placement (active `enrollment.enrollments`); a mixed section appears under each department it serves.

**Teacher binding (2026-10-06, G5):** create / update require `teachers.teacher_subjects` (teacher, subject, school, year) — error `timetable.teacher_not_assigned_subject`. Subject ∈ section curriculum is **not** enforced yet (sections may mix departments; department-bound curricula).

**Readiness / workload / quality (2026-10-07, no schema change):** «الجاهزية والجودة» on `GET /timetable` — Domain `TimetableAdvisor` (ready / blocked before placing), `TeacherWorkloadAnalyzer`, `TimetableQualityScorer`, computed on read from the same board as the audit; nothing stored.

**Engine columns (2026-10-07, migration `2026_10_07_100200`, additive):** `activity_id` (FK activities), `group_id` (FK division_groups, NULL = whole section), `week_no` (1–4, NULL = every week), `co_teacher_id` (FK teachers, CHECK ≠ teacher_id), `joined_to_schedule_id` (FK self — joined classes: other sections' rows point at the lead row), `locked_at` / `locked_by`. Partial uniques re-keyed (same names): section `(section, year, day, period, COALESCE(group,0), COALESCE(week,0))`; teacher / room per week on lead rows only (`joined_to_schedule_id IS NULL`); new `schedules_co_teacher_slot_active_uidx`. Division compatibility and week overlap enforced in Domain (`TimetableBoard::sectionLessonsClash`). Locked lessons refuse manual move / cancel (`timetable.schedule_locked`).

**Clash rules (2026-10-09, no schema change):** single writes (place / edit / move / swap / reactivate) check the slot for the section (group lanes), teacher and co-teacher (lead or co anywhere), room and **workshop** — a lesson whose activity is held in a workshop occupies the workshop and the workshop's room, and a lesson booked straight in that room clashes with it (`timetable.workshop_slot_conflict` / `timetable.room_slot_conflict`). Reactivation checks the lesson with its co-teacher, group, week and activity. Bulk writes (`replaceGrid`: apply a generation run, restore a version) re-check the inserted lead lessons against the whole school-year grid (teacher ∪ co-teacher, room ∪ workshop room, workshop, section lanes) before commit — the partial uniques cover one column each. Branches and departments of a school share one grid, so a teacher / room clash is caught across sections, classes, branches and departments. **Cross-school / availability / substitutes (2026-10-10, no schema change; approved by the user — «حل كل احتمالات التضارب»):** a teacher shared with another school is refused when one of their active lessons there (lead or co, same year, weeks that meet) overlaps the period's clock time — `timetable.teacher_busy_other_school`, single and bulk writes. Read through `TeacherElsewhereRepositoryInterface` (Infrastructure `EloquentTeacherElsewhereRepository`): each other active school is read under its own transaction-local `app.current_school_id`, only teacher id · day · start/end · week leave it, and the caller's context is restored in `finally`. The board loader adds those times as external «غير متاح» teacher marks (engine never places there; audit / test report `teacher_busy_other_school`; not shown in the availability window). Slots marked «غير متاح» (`availability.kind` 1) are a hard stop for placed lessons too (`timetable.{teacher|room|workshop|section}_unavailable_slot`). A substitute teacher / room (`schedule_exceptions`) must be free in that slot on that date — own lesson (unless replaced that day), another substitution of the date, or (teacher) a lesson in another school — `timetable.substitute_teacher_busy` / `substitute_room_busy`; week-specific lessons count as meeting (conservative).

### `timetable.schedule_exceptions`

> **Phase TV-U03:** Per-date substitute teacher/room for a schedule. FORCE RLS; reject hard DELETE.

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK IDENTITY |
| school_id | BIGINT | FK → schools |
| schedule_id | BIGINT | FK → schedules (composite with school_id) |
| exception_date | DATE | NOT NULL |
| substitute_teacher_id | BIGINT | FK → teachers, nullable |
| substitute_room_id | BIGINT | FK → rooms, nullable |
| reason | TEXT | |
| correlation_id / created_by | | |
| created_at / updated_at | TIMESTAMPTZ | |

**Indexes:** `UNIQUE(schedule_id, exception_date)`, `BTREE(exception_date)`, `BTREE(school_id)`  
**RLS:** ENABLE + FORCE  
**Triggers:** reject hard DELETE

### Timetable engine tables (2026-10-07 — migrations `2026_10_07_100000`, `2026_10_07_100100`)

All: `school_id NOT NULL` FK schools, **FORCE RLS** `{table}_school_isolation` on `app.current_school_id`, trigger `{table}_reject_delete` (function `timetable.reject_engine_delete()` — rows end by status), FKs `ON DELETE RESTRICT`. Design: `docs/timetable/TIMETABLE-DOMAIN-SPECIFICATION.md`.

| Table | Columns (beyond id, school_id, timestamps) | Constraints / indexes |
|-------|--------------------------------------------|-----------------------|
| `timetable.configs` | academic_year_id, working_days JSONB, cycle_weeks, max_teacher_per_day, max_subject_per_day, double_changeover_minutes, weights JSONB, updated_by, **display JSONB** (2026-10-08 — «تنسيق الجدول», normalised by `TimetableDisplaySettings`) | UNIQUE(school_id, academic_year_id); CHECKs on ranges, working_days array 1–7; display is an object |
| `timetable.divisions` | academic_year_id, section_id, name, status | BTREE(school_id, academic_year_id), BTREE(section_id) |
| `timetable.division_groups` | division_id, name, student_count, status | BTREE(division_id) |
| `timetable.group_members` | group_id, enrollment_id, status, effective_from/to | partial UNIQUE(group_id, enrollment_id) WHERE status=1; BTREE(enrollment_id) |
| `timetable.activities` | academic_year_id, subject_id, activity_type 1–17, weekly_count 1–40, block_length 1–6, distribution ('2+2+1', regex), distribution_fixed, room_id, room_type, workshop_id, week_pattern 0–4, term_id, note, status, effective_from/to, created_by | CHECK ended ⇒ effective_to; BTREE(school_id, academic_year_id, status) |
| `timetable.activity_sections` | activity_id, section_id, group_id | UNIQUE(activity_id, section_id, COALESCE(group_id,0)); BTREE(section_id) |
| `timetable.activity_teachers` | activity_id, teacher_id, role (1 lead · 2 co · 3 assistant), sessions | UNIQUE(activity_id, teacher_id); partial UNIQUE(activity_id) WHERE role=1; BTREE(teacher_id) |
| `timetable.availability` | academic_year_id, teacher_id / room_id / section_id / workshop_id (exactly one — `num_nonnulls = 1`), day_of_week, period_id (FK periods with school), week_no, kind (1 unavailable · 2 avoid · 3 preferred), reason, status, created_by | partial UNIQUE per target-slot WHERE status=1; BTREE(school_id, academic_year_id, status) |
| `timetable.constraint_rules` | academic_year_id, rule_type, priority 1–6, explicit scope FKs (branch, department, grade_level, class, section, teacher, subject, room, activity, other_activity), params JSONB object, source, reason, status, effective_from/to, created_by | BTREE(school_id, academic_year_id, status) — rule semantics in `ConstraintRuleCatalogue` |
| `timetable.generation_runs` | academic_year_id, mode 1–5, status 1–7, is_what_if, scope / options / progress / input_snapshot / result / quality JSONB, solver, cancel_requested, input_fingerprint, hard_violations, soft_penalty, activities_total, placed, unplaced, error, requested_by, applied_by, started/finished/applied_at | **partial UNIQUE(school_id, academic_year_id) WHERE status IN (1,2)** — one active run; BTREE(school_id, academic_year_id, created_at DESC) |
| `timetable.test_marks` (2026-10-08) | academic_year_id, issue_key VARCHAR(200), mark 1 ignore · 2 review later, note, status 1 active · 2 cleared, marked_by | partial UNIQUE(school_id, academic_year_id, issue_key) WHERE status = 1; FORCE RLS; reject-delete (`timetable.reject_engine_delete`). «اختبار الجدول» marks; a critical issue still blocks generation when ignored |
| `timetable.versions` | academic_year_id, version_no, parent_version_id, name, reason, status 1–7, source_fingerprint, entries_count, quality JSONB, generation_run_id, approval_request_id (FK workflow.approval_requests), created_by, decided_by/at, published_by/at, effective_from/to | UNIQUE(school_id, academic_year_id, version_no); UNIQUE(id, school_id); CHECK published ⇒ dates; BTREE(school_id, academic_year_id, status) |
| `timetable.version_entries` | version_id (FK with school), section_id, group_id, day_of_week, period_id (FK with school), week_no, subject_id, teacher_id, co_teacher_id, room_id, activity_id, source_schedule_id | **immutable** (reject UPDATE + DELETE); BTREE(version_id, section_id), BTREE(version_id, teacher_id) |

**Writes:** web `/timetable/{settings, activities, divisions, availability, rules, runs, versions, schedules/lock, schedules/{id}/substitute}` (TimetableEngineController / TimetablePageController), policies `manageConstraints` · `generate` · `publish` · `approve` · `lockSchedules` (`timetable.constraints.manage`, `timetable.generate`, `timetable.publish`, `timetable.approve`). Reads: `GET /api/v1/timetable/effective`, `GET /api/v1/timetable/students/{id}`, `GET /timetable/export`.

---

## Schema: `attendance` (10 tables — review lifecycle, policies, excuses, staff attendance, alerts 2026-10-11; report exports 2026-10-12)

### `attendance.sessions`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| school_id | BIGINT | FK → organization.schools — **denormalized historical ownership (R1.7 Strategy A)**; stamped at create; authoritative for session RLS |
| section_id | BIGINT | FK → enrollment.sections |
| subject_id | BIGINT | FK → curriculum.subjects |
| academic_year_id | BIGINT | FK → academic_years |
| session_date | DATE | NOT NULL |
| period_id | SMALLINT | FK → timetable.periods, nullable |
| teacher_id | BIGINT | FK → teachers.teachers |
| status | SMALLINT | NOT NULL DEFAULT 1; **CHECK status IN (1,2,3)** (R1.8A vocabulary) — 1 open (marking possible) · 2 closed · 3 cancelled |
| sheet_status | SMALLINT | NOT NULL DEFAULT 1; CHECK 1..6 — 1 draft · 2 submitted · 3 under review · 4 approved · 5 returned for correction · 6 rejected (transitions only via Domain `AttendanceSheetWorkflow`) |
| version | INTEGER | NOT NULL DEFAULT 1 — optimistic concurrency; bumped by every sheet write, legacy mark, official correction and excuse application |
| origin | SMALLINT | NOT NULL DEFAULT 1; CHECK IN (1,2,3) — 1 manual · 2 timetable lesson · 3 exceptional |
| schedule_id | BIGINT | FK → timetable.schedules, nullable — the lesson the sheet was opened from |
| group_id | BIGINT | FK → timetable.division_groups, nullable — group lesson (roster = active group members) |
| lesson_type | SMALLINT | nullable; CHECK IN (1,2) — 1 theory · 2 practical (practical subject or lab / workshop room) |
| lesson_snapshot | JSONB | nullable — lesson frozen at open (times, room, teacher, names); later timetable edits never rewrite it |
| policy_id | BIGINT | FK → attendance.policies, nullable (null = defaults) — governing policy version |
| submission_count | SMALLINT | NOT NULL DEFAULT 0 (> 1 = resubmitted after correction) |
| submitted_at / submitted_by / submitted_late | TIMESTAMPTZ / BIGINT FK users / BOOLEAN | submission stamps |
| reviewed_at / reviewed_by / review_note | TIMESTAMPTZ / BIGINT FK users / TEXT | last review step (return / reject reason is mandatory) |
| opened_by | BIGINT | FK → users, nullable |
| created_at | TIMESTAMPTZ | NOT NULL |
| updated_at | TIMESTAMPTZ | NOT NULL DEFAULT NOW() |

**Indexes:** `BTREE(section_id, session_date)`, `BTREE(academic_year_id, session_date)`, `BTREE(school_id)` (RLS), `BTREE(school_id, sheet_status, session_date)` (review board), `BTREE(teacher_id, session_date)` (teacher day), partial UNIQUE `(school_id, schedule_id, session_date) WHERE schedule_id IS NOT NULL AND status <> 3` (one live sheet per lesson and date)

**Integrity (R1.8A):** Partial UNIQUE `attendance_sessions_open_natural_key_uidx` ON `(school_id, academic_year_id, section_id, subject_id, session_date, period_id) NULLS NOT DISTINCT WHERE status = 1` — at most one OPEN session per natural key; CLOSED recreation allowed; NULL period is its own bucket. **2026-10-11:** key extended with `COALESCE(schedule_id, 0)` so two timetable lessons (practical groups) of one section, subject and period can both be open; legacy rows (schedule_id NULL) keep the original semantics.

**RLS (R1.7):** ENABLE + FORCE; fail-closed `school_id = app.current_school_id`; SELECT/INSERT/UPDATE only (DELETE denied under RLS).

### `attendance.records` ⚡ PARTITIONED (P0 for 45K scenario)

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK (with academic_year_id) |
| session_id | BIGINT | FK → sessions |
| student_id | BIGINT | FK → students.students |
| enrollment_id | BIGINT | FK → enrollment.enrollments |
| academic_year_id | BIGINT | FK → academic_years, **PARTITION KEY** |
| school_id | BIGINT | FK → organization.schools (denormalized for RLS) |
| attendance_date | DATE | NOT NULL |
| status | SMALLINT | NOT NULL; **CHECK 0..5** (2026-10-11) — 0 unmarked (draft only) · 1 present · 2 absent · 3 late · 4 excused absence · 5 left early |
| minutes_late | SMALLINT | nullable; CHECK 0..600 |
| marked_via | SMALLINT | NOT NULL DEFAULT 1; CHECK 1..9 — evidence method (1 teacher · 2 administrative · 3 excuse application · 4 check-in code; 5–7 reserved kiosk / QR / NFC) |
| excuse_id | BIGINT | FK → attendance.excuses, nullable — the approved excuse that made this absence excused |
| notes | TEXT | |
| recorded_by | BIGINT | FK → users |
| created_at | TIMESTAMPTZ | NOT NULL |
| updated_at | TIMESTAMPTZ | NOT NULL |

**Partition:** LIST by `academic_year_id` — **P0 from year 1** (45M rows/year at 45K students)

**RLS (R1.7):** ENABLE + FORCE; fail-closed school_id; SELECT/INSERT/UPDATE only (DELETE denied under RLS).

**Indexes:**
- `COMPOSITE(student_id, attendance_date)`
- `UNIQUE(session_id, student_id)`
- `BTREE(academic_year_id, attendance_date)`
- `BTREE(school_id, attendance_date)` — RLS + school reports

### `attendance.daily_section_summary` ⚡ NEW (P0 for 45K scenario)

| Column | Type | Constraints |
|--------|------|-------------|
| section_id | BIGINT | FK → enrollment.sections |
| school_id | BIGINT | FK → organization.schools |
| academic_year_id | BIGINT | FK → academic_years |
| attendance_date | DATE | NOT NULL |
| total_students | SMALLINT | NOT NULL DEFAULT 0 |
| present_count | SMALLINT | NOT NULL DEFAULT 0 |
| absent_count | SMALLINT | NOT NULL DEFAULT 0 |
| late_count | SMALLINT | NOT NULL DEFAULT 0 |
| updated_at | TIMESTAMPTZ | NOT NULL |

**PK:** `(section_id, attendance_date)`

**Purpose:** Dashboard reads 900 rows instead of scanning 45,000 attendance records.

**RLS (R1.7):** ENABLE + FORCE; fail-closed school_id; SELECT/INSERT/UPDATE only (DELETE denied under RLS).

**Indexes:**
- `BTREE(school_id, attendance_date)` — school daily report
- `BTREE(academic_year_id, attendance_date)` — directorate report

**Refresh:** After each batch attendance write — see batch-write-patterns.md. **2026-10-11:** totals count decided rows only (status > 0) and exclude cancelled sessions and rejected sheets.

### `attendance.policies` (2026-10-11)

Versioned attendance rules per school and academic year. A save closes the current row (`effective_to`) and inserts the next `version_no`; sessions keep the `policy_id` of the version that governed them.

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK IDENTITY |
| school_id / academic_year_id | BIGINT | FK → schools / academic_years, NOT NULL |
| version_no | INTEGER | NOT NULL ≥ 1; UNIQUE (school_id, academic_year_id, version_no) |
| timezone | VARCHAR(64) | NOT NULL — school-local time for lesson windows (the application clock stays UTC) |
| qr_enabled | BOOLEAN | NOT NULL DEFAULT TRUE (2026-10-12) — the rotating check-in code is also shown as a QR (same-site URL) |
| nfc_enabled | BOOLEAN | NOT NULL DEFAULT FALSE (2026-10-12) — NFC station tokens accepted; no location is collected |
| open_before_minutes / submit_deadline_minutes / edit_window_days | SMALLINT | NOT NULL; CHECK 0..240 / 0..1440 / 0..30 |
| late_grace_minutes / late_as_absent_minutes | SMALLINT | NOT NULL 0..120 / nullable 1..240 |
| require_complete / teacher_can_mark_excused | BOOLEAN | NOT NULL |
| default_mark | SMALLINT | NOT NULL; CHECK IN (0,1) |
| absence_alert_count / absence_alert_window_days / absence_rate_alert_percent / late_alert_count / returned_alert_count | SMALLINT | NOT NULL, bounded CHECKs |
| staff_day_start / staff_late_grace_minutes / checkin_code_ttl_minutes | TIME / SMALLINT / SMALLINT | NOT NULL |
| effective_from / effective_to | TIMESTAMPTZ | NOT NULL / nullable; partial UNIQUE (school_id, academic_year_id) WHERE effective_to IS NULL |
| created_by / created_at | BIGINT FK users / TIMESTAMPTZ | |

### `attendance.sheet_events` (2026-10-11)

Append-only review history (UPDATE and DELETE rejected by trigger).

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK IDENTITY |
| school_id / academic_year_id / session_id | BIGINT | FK, NOT NULL |
| event_type | SMALLINT | NOT NULL 1..9 — opened · draft saved · submitted · review started · approved · returned · rejected · corrected · resubmitted |
| from_status / to_status | SMALLINT | sheet status before / after |
| version | INTEGER | NOT NULL — sheet version after the event |
| actor_user_id | BIGINT | FK → users |
| note | TEXT | reason / `on_behalf` / excuse reference |
| counts | JSONB | status counts at the event |
| created_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `(session_id, id)`, `(school_id, created_at DESC)`

### `attendance.excuses` (2026-10-11)

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK IDENTITY |
| school_id / academic_year_id / student_id / enrollment_id | BIGINT | FK, NOT NULL |
| date_from / date_to | DATE | NOT NULL; CHECK date_to ≥ date_from AND ≤ 90 days |
| session_id | BIGINT | FK → sessions, nullable (single-lesson excuse) |
| excuse_type | SMALLINT | NOT NULL 1..9 |
| reason | TEXT | NOT NULL, 1..2000 chars |
| document_file_id | BIGINT | FK → documents.files, nullable (metadata only — no blobs) |
| status | SMALLINT | NOT NULL DEFAULT 1 — 1 pending · 2 approved · 3 rejected (decision_note required) · 4 withdrawn |
| submitted_by / submitted_at / reviewed_by / reviewed_at / decision_note | | review stamps |
| applied_records | INTEGER | absences converted on approval |
| version / created_at / updated_at | INTEGER / TIMESTAMPTZ | |

**Indexes:** `(school_id, status, date_from)`, `(student_id, date_from)`

### `attendance.staff_records` (2026-10-11)

Teacher work attendance (separate from lesson attendance).

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK IDENTITY |
| school_id / academic_year_id / teacher_id | BIGINT | FK, NOT NULL |
| work_date | DATE | NOT NULL; UNIQUE (school_id, teacher_id, work_date) |
| status | SMALLINT | NOT NULL 1..7 — present · absent · late · left early · approved leave · official mission · excused absence |
| check_in_at / check_out_at | TIMESTAMPTZ | CHECK out ≥ in |
| minutes_late | SMALLINT | nullable 0..1440 |
| method | SMALLINT | NOT NULL 1..9 — evidence (2 administrative · 4 check-in code · …) |
| notes / recorded_by / version / created_at / updated_at | | corrections require version + reason (audited) |

**Indexes:** UNIQUE `(school_id, teacher_id, work_date)`, `(school_id, work_date)`

### `attendance.checkin_codes` (2026-10-11)

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK IDENTITY |
| school_id | BIGINT | FK, NOT NULL |
| code_hash | VARCHAR(128) | NOT NULL — HMAC-SHA256(app key, school:code); the plain code is never stored |
| kind | SMALLINT | NOT NULL DEFAULT 1, CHECK IN (1, 2) — 1 rotating code (typed / QR) · 2 NFC station token (2026-10-12) |
| label | VARCHAR(100) | nullable — station name for NFC tokens (no personal data) |
| valid_from / valid_until / revoked_at | TIMESTAMPTZ | CHECK valid_until > valid_from |
| created_by / created_at | | |

**Indexes:** `(school_id, valid_until)`

### `attendance.alerts` (2026-10-11)

Rule hits for human review (never automatic decisions).

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK IDENTITY |
| school_id / academic_year_id | BIGINT | FK, NOT NULL |
| rule_code | VARCHAR(50) | NOT NULL — see `AttendanceAlertRules` |
| severity | SMALLINT | 1..3 |
| subject_type / subject_id | VARCHAR(20) / BIGINT | student · teacher · session · section · subject |
| period_start / period_end | DATE | detection window |
| metric / threshold | NUMERIC(8,2) | measured value vs configured threshold |
| details | JSONB | |
| status | SMALLINT | 1 open · 2 acknowledged · 3 resolved · 4 dismissed (note required) |
| resolved_by / resolved_at / resolution_note / created_at / updated_at | | |

**Indexes:** UNIQUE `(school_id, rule_code, subject_type, subject_id, period_end)` (dedupe), `(school_id, status, created_at DESC)`

**Security (all six new tables):** ENABLE + FORCE RLS fail-closed on `school_id = app.current_school_id` (SELECT / INSERT / UPDATE policies, no DELETE policy) plus a `BEFORE DELETE` reject trigger.

### `attendance.report_exports` (2026-10-12)

Queued report files (CSV / PDF) built by `GenerateAttendanceReportExportJob`; the file lives on the private `local` disk, downloadable only by its requester in the same school.

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK IDENTITY |
| school_id / academic_year_id | BIGINT | FK, NOT NULL |
| requested_by | BIGINT | FK → users, ON DELETE SET NULL |
| report_type | VARCHAR(30) | NOT NULL — `AttendanceReportReadInterface::TYPES` |
| format | SMALLINT | 1 CSV · 2 PDF |
| filters | JSONB | NOT NULL — the exact criteria used (reproducible) |
| status | SMALLINT | 1 queued · 2 running · 3 ready · 4 failed |
| row_count / truncated / storage_key / error / created_at / finished_at | | |

**Indexes:** `(school_id, requested_by, created_at DESC)`  
**Security:** ENABLE + FORCE RLS (SELECT / INSERT / UPDATE, fail-closed). Operational (not an academic record): no delete trigger; files are not removed automatically.

---

## Schema: `exams` (10 tables — +3 assessment plans 2026-12-01)

### `exams.exam_types`

| Column | Type | Constraints |
|--------|------|-------------|
| id | SMALLINT | PK |
| school_id | BIGINT | FK → schools, NOT NULL (EXAMIS U10, 2026-10-23) |
| code | VARCHAR(20) | NOT NULL; UNIQUE (school_id, code) |
| name | VARCHAR(100) | NOT NULL |
| weight_percentage | SMALLINT | CHECK (weight_percentage BETWEEN 0 AND 100) |

**Constraints:** UNIQUE (id, school_id) backs the composite FK `exams (exam_type_id, school_id) → exam_types (id, school_id)` — an exam can only use a type of its own school.  
**RLS:** ENABLE + FORCE, fail-closed on `app.current_school_id` (policy `exam_types_school_isolation`). Until U10 this was a global catalog with no RLS.  
**Rules:** managed per school on «أنواع الامتحانات» (`exam.type.manage`). The weight is the type's share of a term result (the weights used in a term must total 100). Once any exam uses a type, its code and weight are frozen (only the name may change), so stored results never shift silently.

### `exams.exams`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| academic_year_id | BIGINT | FK → academic_years |
| school_id | BIGINT | FK → schools — direct ownership for fail-closed RLS |
| term_id | BIGINT | FK → academic.terms |
| exam_type_id | SMALLINT | FK → exam_types |
| name | VARCHAR(255) | NOT NULL |
| start_date | DATE | NOT NULL |
| end_date | DATE | NOT NULL |
| status | SMALLINT | NOT NULL DEFAULT 1 |
| created_at | TIMESTAMPTZ | NOT NULL |
| updated_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(academic_year_id, school_id)`, `BTREE(status)`  
**Also:** `UNIQUE(id, school_id)` — enables composite FKs from sessions (school_id consistency).

**RLS:** ENABLE + FORCE; policy on `school_id` = GUC `app.current_school_id` (fail-closed).

### `exams.exam_sessions`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| exam_id | BIGINT | FK → exams |
| school_id | BIGINT | FK → schools; composite FK `(exam_id, school_id)` → `exams(id, school_id)` — denorm for fail-closed RLS |
| subject_id | BIGINT | FK → curriculum.subjects |
| session_date | DATE | NOT NULL |
| start_time | TIME | NOT NULL |
| end_time | TIME | NOT NULL |
| room_id | BIGINT | FK → organization.rooms, nullable |
| max_grade | SMALLINT | NOT NULL DEFAULT 100 |
| pass_grade | SMALLINT | NOT NULL DEFAULT 50 |
| status | SMALLINT | NOT NULL DEFAULT 1 |
| created_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(exam_id)`, `BTREE(subject_id, session_date)`, `BTREE(school_id)` (RLS / school schedule)

**RLS:** ENABLE + FORCE; policy on `school_id` = GUC `app.current_school_id` (fail-closed).

### `exams.exam_enrollments`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| exam_session_id | BIGINT | FK → exam_sessions |
| school_id | BIGINT | FK → schools; composite FK `(exam_session_id, school_id)` → `exam_sessions(id, school_id)`; composite FK `(enrollment_id, school_id)` → `enrollment.enrollments(id, school_id)` — denorm for RLS + prevent cross-school seating |
| enrollment_id | BIGINT | FK → enrollment.enrollments |
| seat_number | VARCHAR(10) | |
| status | SMALLINT | NOT NULL DEFAULT 1 |
| created_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(exam_session_id)`, `UNIQUE(exam_session_id, enrollment_id)`, `BTREE(enrollment_id)`, `BTREE(school_id)`

**RLS:** ENABLE + FORCE; policy on `school_id` = GUC (fail-closed).

> **Phase 3A enrichment (approved):** `school_id` denorm on sessions/enrollments for FORCE RLS without multi-join policies. Does not change blueprint object count (still 87).

### `exams.student_grades` ⚡ PARTITIONED (Phase 3B)

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | IDENTITY; composite PK `(id, academic_year_id)` |
| academic_year_id | BIGINT | FK → academic_years; **LIST partition key** |
| school_id | BIGINT | FK → schools — direct RLS ownership |
| exam_enrollment_id | BIGINT | FK → exam_enrollments; composite `(exam_enrollment_id, school_id)` |
| exam_session_id | BIGINT | FK → exam_sessions; composite `(exam_session_id, school_id)` — denorm |
| enrollment_id | BIGINT | FK → enrollments; composite `(enrollment_id, school_id)` — denorm |
| student_id | BIGINT | FK → students.students — denorm |
| subject_id | BIGINT | FK → curriculum.subjects — denorm |
| score | NUMERIC(5,2) | nullable when `is_absent`; CHECK with max/absent rules |
| max_score | NUMERIC(5,2) | NOT NULL; snapshot of session max at grading time; `> 0` |
| is_absent | BOOLEAN | NOT NULL DEFAULT false |
| status | SMALLINT | NOT NULL DEFAULT 1 — Draft/Entered/Submitted/Finalized/Voided |
| is_current | BOOLEAN | NOT NULL DEFAULT true — at most one current per enrollment/year |
| correction_of_grade_id | BIGINT | nullable; self-FK `(correction_of_grade_id, academic_year_id)` → `(id, academic_year_id)` |
| entered_by | BIGINT | FK → users, nullable |
| entered_at | TIMESTAMPTZ | NOT NULL |
| finalized_at | TIMESTAMPTZ | nullable |
| created_at | TIMESTAMPTZ | NOT NULL |
| updated_at | TIMESTAMPTZ | NOT NULL |

**Partition:** `PARTITION BY LIST (academic_year_id)` — **no DEFAULT partition**. Explicit partition per academic year required before inserts.

**Uniqueness (active SSOT):** partial UNIQUE `(exam_enrollment_id, academic_year_id) WHERE is_current`

**Indexes:**
- `BTREE(student_id, academic_year_id)` — transcript / student year
- `BTREE(enrollment_id, academic_year_id)` — enrollment profile
- `BTREE(school_id, academic_year_id, subject_id)` — teacher entry grids
- `BTREE(exam_session_id, academic_year_id)` — session markbook
- `BTREE(correction_of_grade_id, academic_year_id)` — correction chain (partial WHERE NOT NULL)

**RLS:** ENABLE + FORCE; fail-closed on `school_id` = GUC `app.current_school_id`

**Correction model:** VOID + INSERT replacement (`is_current`, `correction_of_grade_id`). **No hard DELETE.**

**Triggers (row-level on the partitioned parent — PostgreSQL clones them onto every year partition, existing and future):**
- `student_grades_reject_delete` — `BEFORE DELETE`: hard delete is forbidden (Phase 3B).
- `student_grades_reject_in_place_update` — `BEFORE UPDATE`, `ENABLE ALWAYS` (EXAMIS U5, 2026-10-22; DL-019 applied to grades):
  official grades are immutable in place.
  - Never change: `id`, `academic_year_id`, `school_id`, `exam_enrollment_id`, `exam_session_id`, `enrollment_id`,
    `student_id`, `subject_id`, `score`, `max_score`, `is_absent`, `correction_of_grade_id`, `entered_by`, `entered_at`,
    `created_at`.
  - Allowed transitions only: finalize `1|2|3 → 4` on a current grade (`finalized_at` NULL → set, stays current);
    void `1|2|3|4 → 5` (`is_current` true → false, `finalized_at` unchanged); same status with only `updated_at` changed.
  - Rejected: anything from Voided (terminal, never current again), every other status change (e.g. `1→2`, `2→3`,
    `4→1`), changing `finalized_at` once set. SQLSTATE `23514`.
  - `ENABLE ALWAYS`: also fires under `session_replication_role = replica`. Supported replication / restore paths are
    physical (streaming replica, `pg_basebackup` + WAL PITR — no triggers during replay) or `pg_dump`/`pg_restore`
    (COPY, triggers created after the data); logical replication is not configured (`wal_level = replica`).
  - **Residual risk (accepted, D3):** a trigger does not stop `TRUNCATE` (used by the guarded disposable-database reset
    commands) or a privileged `ALTER TABLE … DISABLE TRIGGER` / `DROP TRIGGER`; those remain controlled by database
    privileges and operations.

**SSOT:** Authoritative scores live only here — not on `exam_enrollments`. `results.term_results` is a **derived versioned projection** (Phase 7.4-U01); never a second grade ledger. GPA/ranking/transcript remain Phase 7.5.

> **Phase 3B enrichment (approved):** replaces earlier blueprint sketch (`grade` → `score`; adds `exam_enrollment_id`, `school_id`, lifecycle, partition PK). Object count remains **87**.
---

### `exams.grade_reviews` — EXAMIS (2026-10-24, migration `2026_10_24_110000_create_exams_grade_reviews`)

> A review (objection) of an official grade: a request plus a lifecycle. The grade itself only changes through the official correction (VOID + INSERT); accepting records the resulting grade. FORCE RLS on `school_id`; guard trigger (ENABLE ALWAYS): no DELETE, a decided review is final, the request is immutable.

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK IDENTITY |
| review_number | VARCHAR(32) | GENERATED `'GR-' || lpad(id, 6)` STORED; UNIQUE (school_id, review_number) |
| school_id | BIGINT | FK → schools NOT NULL |
| academic_year_id | BIGINT | NOT NULL |
| grade_id | BIGINT | FK → exams.student_grades (with academic_year_id) NOT NULL |
| score_at_request / absent_at_request | NUMERIC(8,2) / BOOLEAN | the grade when the review was filed |
| reason | TEXT | NOT NULL, CHECK not blank |
| requested_by / requested_at | BIGINT / TIMESTAMPTZ | FK users |
| status | VARCHAR(16) | `submitted` · `under_review` · `accepted` · `rejected` · `withdrawn` |
| assigned_to / started_at | BIGINT / TIMESTAMPTZ | required when `under_review` |
| decided_by / decided_at / decision_note | | required when accepted/rejected (see TECHNICAL DEBT below) |
| resulting_grade_id | BIGINT | set iff `accepted` |
| correlation_id / created_at / updated_at | | |

**Indexes:** UNIQUE partial one open review per grade (`submitted`, `under_review`); `(school_id, academic_year_id, status)`

> TECHNICAL DEBT (EXAMIS L-F, 2026-10-27): the decision CHECK uses `length(btrim(decision_note)) > 0` without COALESCE — a NULL note makes the CHECK unknown, which PostgreSQL accepts. The handler requires the note; tightening the CHECK needs its own migration.

### `exams.exam_type_weight_versions` — EXAMIS (2026-10-24, migration `2026_10_24_130000_create_exams_exam_type_weight_versions`)

> Versioned weight of an exam type per academic year (effective from creation); the term result calculator reads the version in force. Insert-only (trigger), FORCE RLS on `school_id`.

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK IDENTITY |
| school_id | BIGINT | FK → schools NOT NULL |
| exam_type_id | BIGINT | FK → exams.exam_types NOT NULL |
| academic_year_id | BIGINT | FK → academic_years NOT NULL |
| version_no | INT | NOT NULL ≥ 1; UNIQUE (exam_type_id, academic_year_id, version_no) |
| weight_percentage | SMALLINT | NOT NULL 0–100 |
| reason | TEXT | NOT NULL, CHECK not blank |
| created_by / created_at | | |

**Indexes:** `(school_id, academic_year_id)`

#### `exams.student_grades` — **«نظام الدرجات» — manual grade entry without exams (2026-12-01, migration `2026_12_01_200000_create_grading_system`, ADR-026, DEC-067):**
- `exam_enrollment_id`, `exam_session_id` are now **nullable**; new columns `assessment_plan_id BIGINT`, `assessment_item_id BIGINT` (composite FKs with `school_id` → `exams.assessment_plans` / `exams.assessment_plan_items`), `is_excused BOOLEAN NOT NULL DEFAULT false`, `entry_note VARCHAR(500)` (correction reason).
- `CHECK student_grades_source_check`: exam path (seat + session, no item) **xor** assessment path (plan + item, no seat / session) — the old NOT NULL guarantee holds for the exam path. `CHECK (NOT is_excused OR is_absent)`.
- Partial `UNIQUE (enrollment_id, subject_id, assessment_item_id, academic_year_id) WHERE is_current AND assessment_item_id IS NOT NULL`; `BTREE (school_id, academic_year_id, assessment_item_id, subject_id) WHERE assessment_item_id IS NOT NULL`.
- The in-place-update trigger (`reject_student_grades_in_place_update`) also freezes the four new columns; corrections stay VOID + INSERT.
- Readers that INNER JOIN the seat (results calculators, results sheet, exam roster) ignore assessment rows. Rollback refuses while any assessment-path row exists.

### `exams.assessment_plans` — EXAMIS assessment plans (2026-12-01, migration `2026_12_01_100000_create_exams_assessment_plans`, DEC-062..065)

> «خطة تقويم»: how a subject is assessed in one academic year (a tree in `assessment_plan_items`) and where it applies (`assessment_plan_scopes`). Lifecycle draft(1) → active(2, frozen) → retired(3); a change after activation is a new `version_no` of the same `code`. Never deleted (trigger). Holds no marks — `exams.student_grades` stays the only official source (DEC-001). FORCE RLS on `school_id`.

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK IDENTITY |
| school_id | BIGINT | FK → schools NOT NULL |
| academic_year_id | BIGINT | FK → academic_years NOT NULL |
| code | VARCHAR(30) | NOT NULL, not blank |
| name | VARCHAR(150) | NOT NULL, not blank |
| status | SMALLINT | NOT NULL DEFAULT 1, CHECK IN (1,2,3) |
| version_no | INT | NOT NULL DEFAULT 1 ≥ 1 |
| based_on_plan_id | BIGINT | FK → exams.assessment_plans NULL |
| effective_from / effective_to | DATE | NULL; to ≥ from; active/retired need effective_from |
| created_by | BIGINT | FK → users NULL (SET NULL) |
| created_at / updated_at | TIMESTAMPTZ | |

**Constraints:** UNIQUE (school_id, academic_year_id, code, version_no); UNIQUE (id, school_id) for composite child FKs; partial UNIQUE (school_id, academic_year_id, code) WHERE status = 2 (one active version per code). **Trigger** `assessment_plans_guard`: no DELETE; a non-draft row keeps code/name/year/version/effective_from; retired never comes back; active never returns to draft.
**Indexes:** `(school_id, academic_year_id, status)` — list page and activation checks.

**Grading settings (2026-12-01, migration `2026_12_01_200000_create_grading_system`, ADR-026):** `pass_score NUMERIC(6,2)` (NULL = the subject's `pass_grade` scaled to the maximum), `decimals SMALLINT NOT NULL DEFAULT 2` (0–4, half-up), `max_failed_subjects SMALLINT` and `decision_cap NUMERIC(6,2)` (HOLD — unset until the regulation is confirmed). Frozen with the plan (guard updated); a new version copies them.

### `exams.assessment_plan_scopes` — EXAMIS (2026-12-01, same migration)

> Where a plan applies. A NULL field = any; all NULL = the whole school. When several active plans match a place, the most specific wins (subject > section > class > department/اختصاص > branch > school, DEC-064); two active plans of a year may not hold the same scope (checked at activation under an advisory lock). Changeable only while the plan is a draft (trigger). FORCE RLS.

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK IDENTITY |
| plan_id, school_id | BIGINT | FK (plan_id, school_id) → assessment_plans (id, school_id) NOT NULL |
| branch_id | BIGINT | FK → organization.branches NULL |
| department_id | BIGINT | FK → organization.departments NULL |
| class_id | BIGINT | FK → enrollment.classes NULL |
| section_id | BIGINT | FK → enrollment.sections NULL |
| subject_id | BIGINT | FK → curriculum.subjects NULL |
| created_at | TIMESTAMPTZ | |

**Indexes:** UNIQUE `(plan_id, COALESCE(branch_id,0), COALESCE(department_id,0), COALESCE(class_id,0), COALESCE(section_id,0), COALESCE(subject_id,0))`.

### `exams.assessment_plan_items` — EXAMIS (2026-12-01, same migration)

> The plan tree: kind 1 group (aggregation 1 mean / 2 sum / 3 weighted, optional term) → 2 exam (mark type = `exams.exam_types`, delivery mode 1 theory … 6 other, max score, optional term — else the nearest group's) → 3 exercise (max) → 4 part (max). Exercises must add up to their exam, parts to their exercise, weights of a weighted group's children to 100 — checked by the domain before activation. Changeable only while the plan is a draft (trigger); a draft subtree may be removed. FORCE RLS.

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK IDENTITY |
| plan_id, school_id | BIGINT | FK (plan_id, school_id) → assessment_plans NOT NULL |
| parent_id | BIGINT | FK → assessment_plan_items NULL (NO ACTION, so a subtree goes in one statement) |
| kind | SMALLINT | NOT NULL IN (1,2,3,4); root only 1/2 |
| title | VARCHAR(150) | NOT NULL, not blank |
| term_id | BIGINT | FK → academic.terms NULL (not on exercise/part) |
| exam_type_id | BIGINT | FK (exam_type_id, school_id) → exam_types NULL (exam only) |
| delivery_mode | SMALLINT | NULL or 1–6; required for exam |
| aggregation | SMALLINT | NULL or 1–3; required for group |
| max_score | NUMERIC(6,2) | NULL or 0 < x ≤ 1000; required for exam/exercise/part |
| weight | NUMERIC(5,2) | NULL or 0–100 |
| sort_order | INT | NOT NULL DEFAULT 0 |
| created_at / updated_at | TIMESTAMPTZ | |

**Indexes:** `(plan_id, parent_id, sort_order)` — the builder reads one plan's tree in order.

**Grading fields (2026-12-01, same migration as the grading system, ADR-026):** `title_en VARCHAR(150)`, `pass_score NUMERIC(6,2)` (independent pass of a component, ≤ `max_score`), `is_required BOOLEAN NOT NULL DEFAULT true`, `component_type SMALLINT` (1 نظري … 13 تقويم مستمر, 99 مخصص); `UNIQUE (id, school_id)` for the composite FKs. Activation no longer needs a mark type or a term on an assessment item (no exam types are created by the template).

**Functions and school types (2026-12-04, migration `2026_12_05_100000_grading_item_functions_and_types`):** `aggregation` may be 4 («دالة»); `function_code VARCHAR(30)` (PlanFunction: sum, average, round_up_average, max, min, median, best_of, drop_lowest, pass_ratio, average_if_all_pass) and `function_arg NUMERIC(8,2)` (n or a pass percentage) — CHECK a function is stored exactly when aggregation = 4. `component_type` may also be ≥ 100 (a school type, category 1); `evaluation_type SMALLINT` NULL or ≥ 100 on an assessment period only (a school type, category 2; the delivery mode stays).

**Conditions (2026-12-04, migration `2026_12_05_110000_grading_item_function_params`):** `function_params JSONB` on `exams.assessment_plan_items` (op, value %, then / else, then_value / else_value) — CHECK only with a function and an object. `grading.item_types.code` ≥ 1: a row with code < 100 overrides a built-in type for the school (renamed, or hidden when status 2).

**Headings, sources, final (2026-12-04, migration `2026_12_05_130000_grading_item_headings_and_sources`):** a kind-1 item may have no aggregation («عنوان», a heading); `sources JSONB` (array of item ids of the same plan, only on a computed kind-1 item) — the items it combines instead of its children; `is_final BOOLEAN NOT NULL DEFAULT false` (kind 2 or computed kind 1) with UNIQUE (plan_id) WHERE is_final — the subject's final mark.

**Abbreviation (2026-12-05, migration `2026_12_05_140000_grading_item_abbreviation`):** `abbreviation VARCHAR(20)` NULL (not blank) on `exams.assessment_plan_items` — the item's short column heading (e.g. «ش 1»).

### `grading.page_settings` (2026-12-04, migration `2026_12_05_120000_create_grading_page_settings`)

> Settings of the «نظام الدرجات» pages: `school_id`, `academic_year_id`, `key` (`format` = the marks' colour rules), `settings JSONB` (object), `version`, `updated_by`, timestamps; UNIQUE (school, year, key); FORCE RLS; DELETE rejected. Key `register_heading` (the gradebook's heading per year) is superseded on 2026-12-18 by `organization.page_settings.page_heading` (one per school, every page); its rows stay (no delete) and are not read.

### `grading.item_types` (2026-12-04, migration `2026_12_05_100000_grading_item_functions_and_types`)

> The school's own «نوع المكوّن» (category 1) and «نوع التقويم» (category 2). `code SMALLINT ≥ 100` (UNIQUE per school + category), `name VARCHAR(100)` (unique among active per school + category, case-insensitive), `status` 1 active / 2 archived; `created_by`, `updated_by`, timestamps. ENABLE + FORCE RLS on `school_id`; DELETE rejected (`grading.reject_delete`). Codes are taken under `pg_advisory_xact_lock`.

## Schema: `grading` (6 tables — «نظام الدرجات», 2026-12-01, migration `2026_12_01_200000_create_grading_system`, ADR-026)

Grades themselves stay in `exams.student_grades` (assessment path). Every table: `school_id` + ENABLE + FORCE RLS (`app.current_school_id`), hard DELETE rejected by trigger (ENABLE ALWAYS). Schema listed in `SchemaHelper::schemas()`.

| Table | Purpose | Key rules |
|---|---|---|
| `grading.gradebook_sheets` | one sheet = entry period (`item_id`) × subject × section, with its plan | `status` 1 draft · 2 submitted · 3 under review · 4 approved · 5 locked; `lock_version` (optimistic concurrency); `submitted_*`, `reviewed_*`, `approved_*`, `locked_*`, `last_note`; CHECK approved ⇒ approver; CHECK four eyes (`approved_by <> submitted_by` OR `self_approved`); `self_approved` BOOLEAN (migration 2026_12_14_200000, PD-031: «مدير النظام» approves his own submission; CHECK self_approved ⇒ approved_by = submitted_by); `UNIQUE (school_id, academic_year_id, item_id, subject_id, section_id)`; BTREE (school, year, status), (school, year, section, subject) |
| `grading.gradebook_sheet_events` | append-only log of a sheet | `action` 1 created · 2 saved · 3 submitted · 4 taken · 5 approved · 6 returned · 7 reopened · 8 locked · 9 corrected; from / to status, note, affected rows, actor; UPDATE rejected |
| `grading.adjustments` | decision marks and authorised additions (never written over a grade) | enrollment, student, subject, year; `adjustment_type` 1 decision · 2 authorised · 3 administrative · 9 other; `amount` ≠ 0 within ±100; reason (required), reference, authority; `status` 1 proposed · 2 approved · 3 rejected · 4 cancelled; four eyes CHECK; only the decision columns may change (`decision_guard`) |
| `grading.exemptions` | individual (enrollment) or general (specialization / class / section / whole school) exemption of a subject | `method` 1 exclude · 2 fixed score (score required); same status / four eyes / decision guard as adjustments |
| `grading.calculation_runs` | one committed calculation (plan, subject, section, counts, initiator) | append-only |
| `grading.subject_results` | calculated subject result per enrollment | raw / adjustments / final / max / pass, `status` 1 passed · 2 failed · 3 exempt · 4 incomplete · 5 absent, `input_fingerprint` (sha256), `trace JSONB`; partial `UNIQUE (school_id, academic_year_id, enrollment_id, subject_id) WHERE is_current`; an update may only clear `is_current` |

## Schema: `results` (7 tables)

### `results.term_results`

> **Phase 7.4-U01 (LOCKED):** Versioned **derived** subject-term snapshots — **NOT** grade SSOT.  
> Supersedes earlier blueprint sketch (`total_grade` / `grade_letter` / `rank_*`).  
> Letter / GPA / ranking deferred to Phase 7.5. Object count remains **87** (physicalizes existing object).

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK IDENTITY |
| school_id | BIGINT | FK → schools NOT NULL |
| enrollment_id | BIGINT | FK → enrollments (composite school/year) |
| student_id | BIGINT | FK → students |
| academic_year_id | BIGINT | FK → academic_years NOT NULL |
| term_id | BIGINT | FK → terms (composite year) |
| subject_id | BIGINT | FK → subjects |
| result_version | INT | ≥ 1; UNIQUE with identity |
| lifecycle_status | SMALLINT | 1=Calculated 2=Finalized 3=Superseded |
| is_official | BOOLEAN | NOT NULL |
| is_current_operational | BOOLEAN | partial UNIQUE per identity |
| is_current_official | BOOLEAN | partial UNIQUE per identity |
| weighted_total | NUMERIC(8,2) | nullable |
| pass_fail | SMALLINT | NULL/0/1 |
| incomplete | BOOLEAN | NOT NULL DEFAULT false |
| source_fingerprint | VARCHAR(128) | NOT NULL |
| calculation_version | INT | NOT NULL |
| policy_pin | JSONB | NOT NULL |
| calculated_at | TIMESTAMPTZ | NOT NULL |
| finalized_at | TIMESTAMPTZ | |
| superseded_at | TIMESTAMPTZ | |
| correlation_id | VARCHAR(64) | |
| created_by | BIGINT | FK → users SET NULL |
| created_at / updated_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** UNIQUE identity+version; partial UNIQUE current ops/official; BTREE student/year/term; school/year/subject; enrollment/year  
**RLS:** ENABLE + FORCE school isolation  
**Triggers:** reject hard DELETE  
**SSOT:** Scores remain on `exams.student_grades` only.

### `results.annual_results`

> **Phase 7.4-U05 (LOCKED):** Versioned **derived** year rollup — **NOT** grade SSOT.  
> Supersedes earlier blueprint sketch (`gpa` / `rank_*`). GPA/ranking deferred to Phase 7.5. Object count remains **87**.

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK IDENTITY |
| school_id | BIGINT | FK → schools NOT NULL |
| enrollment_id | BIGINT | FK → enrollments (composite school/year) |
| student_id | BIGINT | FK → students |
| academic_year_id | BIGINT | FK → academic_years NOT NULL |
| result_version | INT | ≥ 1 |
| lifecycle_status | SMALLINT | 1=Calculated 2=Finalized 3=Superseded |
| is_official | BOOLEAN | NOT NULL |
| is_current_operational / is_current_official | BOOLEAN | partial UNIQUE |
| subjects_counted / subjects_passed / subjects_incomplete | INT | ≥ 0 |
| average_weighted_total | NUMERIC(8,2) | nullable |
| incomplete | BOOLEAN | NOT NULL |
| source_fingerprint | VARCHAR(128) | NOT NULL |
| calculation_version | INT | NOT NULL |
| policy_pin | JSONB | NOT NULL |
| calculated_at / finalized_at / superseded_at | TIMESTAMPTZ | |
| correlation_id / created_by | | |
| created_at / updated_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** UNIQUE identity+version; partial UNIQUE current ops/official; BTREE student/year; school/year  
**RLS:** ENABLE + FORCE school isolation  
**Triggers:** reject hard DELETE  
**SSOT:** Inputs from official/operational `results.term_results` + grades foundation — never a second mark ledger.

### `results.gpa_results`

> **Phase 7.5-U01 (LOCKED):** Versioned **derived** year-scope GPA — **NOT** grade SSOT.  
> v1 scale = `PERCENT_100` (= official annual `average_weighted_total`). 4.0 conversion deferred.  
> Blueprint object count **88** (+1).

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK IDENTITY |
| school_id | BIGINT | FK → schools NOT NULL |
| enrollment_id | BIGINT | FK → enrollments (composite) |
| student_id | BIGINT | FK → students |
| academic_year_id | BIGINT | FK → academic_years |
| gpa_scope | SMALLINT | 1=academic_year (v1 only) |
| result_version | INT | ≥ 1 |
| lifecycle_status | SMALLINT | 1/2/3 |
| is_official / is_current_operational / is_current_official | BOOLEAN | |
| gpa_value | NUMERIC(8,2) | nullable |
| scale_code | VARCHAR(32) | `PERCENT_100` |
| source_annual_result_id | BIGINT | FK → annual_results |
| incomplete | BOOLEAN | NOT NULL |
| source_fingerprint / policy_pin / calculation_version | | |
| calculated_at / finalized_at / superseded_at | TIMESTAMPTZ | |
| correlation_id / created_by | | |
| created_at / updated_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** UNIQUE identity+scope+version; partial UNIQUE current ops/official; BTREE student/year; school/year  
**RLS:** ENABLE + FORCE  
**Triggers:** reject hard DELETE

### `results.ranking_snapshots`

> **Phase 7.5-U05:** Comparative projection — **NOT** academic truth (DL-005).  
> Cohort: school + academic_year + `enrollment.classes`. Metric v1: official year GPA PERCENT_100.

| Column | Type | Notes |
|--------|------|-------|
| id | BIGINT PK | |
| school_id / academic_year_id / class_id | BIGINT | FKs |
| snapshot_version | INT | |
| lifecycle_status / is_current | | supersede pattern |
| metric_code | VARCHAR | `YEAR_GPA_PERCENT_100` |
| participant_count | INT | |
| source_fingerprint / policy_pin | | |
| calculated_at / superseded_at | TIMESTAMPTZ | |

### `results.ranking_snapshot_entries`

| Column | Type | Notes |
|--------|------|-------|
| ranking_snapshot_id | BIGINT FK | |
| school_id / enrollment_id / student_id | BIGINT | |
| gpa_result_id | BIGINT FK | official GPA source |
| metric_value | NUMERIC(8,2) | |
| rank_position | INT | dense rank |

**RLS:** FORCE on both tables. Hard-delete rejected.

### `results.transcripts`

> **Phase 7.5-U07:** Issued transcript **metadata** only (PDF/render deferred). Immutable issued rows; supersede via new version. FORCE RLS.

| Column | Type | Notes |
|--------|------|-------|
| id | BIGINT PK | |
| school_id / student_id / enrollment_id / academic_year_id | BIGINT | FKs + composite enrollment guards |
| transcript_version | INT | |
| transcript_number | VARCHAR(50) | UNIQUE |
| lifecycle_status / is_current | | Finalized issued; Superseded not current |
| storage_key | VARCHAR(500) | nullable until PDF engine |
| payload_hash | VARCHAR(64) | content/hash commitment |
| source_fingerprint / policy_pin | | official GPA provenance |
| issued_at / issued_by / superseded_at | | |
| correlation_id | VARCHAR(64) | |

**Indexes:** UNIQUE number; UNIQUE identity+version; partial UNIQUE current; BTREE student/year  
**RLS:** ENABLE + FORCE  
**Triggers:** reject hard DELETE

---

### `results.result_publications` — EXAMIS (2026-10-24, migrations `2026_10_24_100000_create_results_result_publications` + `2026_10_24_120000_extend_result_publications_for_term_and_transcript` + `2026_12_06_100000_extend_result_publications_for_grading`)

> What the portal shows: a frozen snapshot of the official results of a class (or section) at publication time. One active publication per scope; withdrawing needs a reason and is final (publish again = a new row). Guard trigger: no DELETE, withdrawn is final, the snapshot is immutable. FORCE RLS on `school_id`.

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK IDENTITY |
| school_id | BIGINT | FK → schools NOT NULL |
| academic_year_id / class_id / section_id | BIGINT | FKs; section nullable (whole class) |
| term_id / subject_id | BIGINT | FKs; set iff `kind = 'term'` |
| assessment_item_id | BIGINT | FK → `exams.assessment_plan_items` RESTRICT; only for `kind = 'grading'` (an entry period of the scheme; NULL = the final result) — DEC-077 |
| kind | VARCHAR(16) | `annual` · `gpa` · `term` · `transcript` · `grading` (a section's «نظام الدرجات» results, `section_id` required) |
| status | VARCHAR(16) | `published` · `withdrawn` |
| participant_count | INT | NOT NULL ≥ 1 |
| source_fingerprint | VARCHAR(128) | NOT NULL — drift check against the official rows |
| published_snapshot | JSONB | NOT NULL, immutable |
| published_by / published_at | | |
| withdrawn_by / withdrawn_at / withdraw_reason | | required when withdrawn (see TECHNICAL DEBT below) |
| correlation_id / created_at / updated_at | | |

**Indexes:** UNIQUE partial active scope (published) — `(school_id, academic_year_id, class_id, COALESCE(section_id,0), kind, COALESCE(term_id,0), COALESCE(subject_id,0), COALESCE(assessment_item_id,0))` since 2026-12-06; `(school_id, academic_year_id)`

> DEC-077 (2026-12-06): `kind = 'grading'` snapshots `[{enrollment_id, subject_id, result_id, version, value, max, status}]` of current `grading.subject_results`; the portal shows an entry only while its `result_id` is still current. CHECK `result_publications_grading_scope_check`; the guard also freezes `assessment_item_id`. `down()` refuses while grading rows exist.

> TECHNICAL DEBT (EXAMIS L-F, 2026-10-27): the withdrawn CHECK uses `length(btrim(withdraw_reason)) > 0` without COALESCE — a NULL reason is accepted by the CHECK. The handler requires the reason.

## Schema: `promotion` (2 tables — Phase PT-U01 LIVE)

### `promotion.rules`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| school_id | BIGINT | FK → schools |
| from_grade_level_id | SMALLINT | FK → grade_levels |
| to_grade_level_id | SMALLINT | FK → grade_levels |
| min_gpa | NUMERIC(4,2) | nullable — stored threshold; **not** auto-enforced in v1 |
| min_pass_subjects | SMALLINT | |
| max_failed_subjects | SMALLINT | |
| is_active | BOOLEAN | NOT NULL DEFAULT true |
| created_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(school_id, from_grade_level_id)`  
**Security (Phase PT-U01):** FORCE RLS school isolation. Hard DELETE rejected by trigger. Soft deactivate via `is_active` (**PT-U03**).  
**Checks:** `from_grade_level_id <> to_grade_level_id`  
**v1 HTTP:** Create/List + soft deactivate/reactivate (`POST …/promotion/rules/{id}/deactivate|reactivate`).

### `promotion.records`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| school_id | BIGINT | FK → schools (**Phase PT delta** — required for RLS) |
| enrollment_id | BIGINT | FK → enrollment.enrollments (composite with school_id + academic_year_id) |
| academic_year_id | BIGINT | FK → academic_years |
| from_grade_level_id | SMALLINT | FK → grade_levels |
| to_grade_level_id | SMALLINT | FK → grade_levels |
| promotion_status | SMALLINT | NOT NULL — 1=Promoted, 2=Retained, 3=Conditional |
| gpa_at_promotion | NUMERIC(4,2) | nullable snapshot only |
| decided_by | BIGINT | FK → users, nullable |
| decided_at | TIMESTAMPTZ | NOT NULL |
| notes | TEXT | |
| created_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(enrollment_id)`, `BTREE(academic_year_id, promotion_status)`, `BTREE(school_id, academic_year_id)`, `UNIQUE(enrollment_id, academic_year_id)`  
**Security (Phase PT-U01):** FORCE RLS school isolation. Hard DELETE rejected by trigger.  
**v1:** Decision record only — does **not** mutate enrollment / create next-year enrollment.

---

## Schema: `transfers` (2 tables — Phase TR-U01 LIVE)

### `transfers.transfer_requests`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| student_id | BIGINT | FK → students.students |
| from_school_id | BIGINT | FK → schools |
| to_school_id | BIGINT | FK → schools |
| from_enrollment_id | BIGINT | FK → enrollment.enrollments (composite with from_school_id + academic_year_id) |
| academic_year_id | BIGINT | FK → academic_years |
| reason | TEXT | |
| status | SMALLINT | NOT NULL DEFAULT 1 — 1=Pending, 2=Approved, 3=Rejected, 4=Completed, 5=Cancelled |
| requested_by | BIGINT | FK → users, nullable |
| requested_at | TIMESTAMPTZ | NOT NULL |
| approved_by | BIGINT | FK → users, nullable |
| approved_at | TIMESTAMPTZ | |
| created_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(student_id)`, `BTREE(status)`, `BTREE(academic_year_id)`, `BTREE(from_school_id, status)`, `BTREE(to_school_id, status)`, partial `UNIQUE(from_enrollment_id) WHERE status=1`  
**Security (Phase TR-U01):** FORCE RLS — `current_school_id IN (from_school_id, to_school_id)`. Hard DELETE rejected.  
**Checks:** `from_school_id <> to_school_id`; status 1–5

### `transfers.transfer_records`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| transfer_request_id | BIGINT | FK → transfer_requests, UNIQUE |
| student_id | BIGINT | FK → students.students |
| from_school_id | BIGINT | FK → schools (**TR delta** for RLS) |
| to_school_id | BIGINT | FK → schools (**TR delta** for RLS) |
| from_enrollment_id | BIGINT | FK → enrollments |
| to_enrollment_id | BIGINT | FK → enrollments |
| effective_date | DATE | NOT NULL |
| completed_at | TIMESTAMPTZ | NOT NULL |
| created_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(student_id)`, `BTREE(transfer_request_id)`  
**Security (Phase TR-U01):** FORCE RLS dual-school. Hard DELETE rejected.  
**v1 writers:** CompleteTransfer (TR-U03) inserts row after destination enrollment create.

---

## Schema: `graduation` (Phase 3C.12 LIVE — 14 tables)

> **STALE / NON-AUTHORITATIVE (do not implement):** former sketches `graduation.eligibility_rules`, `graduation.records` (min_gpa / credits / etc.). Authority: Phase 3C.10A + 3C.12 migrations `2026_09_10_170100`–`170900`.

### LIVE tables (Option A RLS on each)

`eligibility_policies`, `eligibility_policy_versions`, `requirement_definitions`, `requirement_definition_versions`, `completion_outcomes`, `completion_outcome_versions`, `evidence_sets`, `evidence_items`, `requirement_evaluations`, `graduation_approvals`, `graduation_awards`, `graduation_award_versions`, `outcome_supersessions`, `revocation_records`

Identity grain: `(school_id, enrollment_id)`. Completion ≠ Approval ≠ Award ≠ StudentStatus projection. No launch partitioning. Details: `.cursor/database/phase-3c-10/` + `.cursor/database/phase-3c-12/`.

---

## Schema: `certificates` (6 tables) — Phase 4.1 LIVE

> **Authoritative:** Phase 4.0B / 4.1A Design Locks + migrations `2026_09_11_180100`–`180300`.  
> **STALE (do not implement):** prior sketch `templates` / `issued_certificates.graduation_id` → `graduation.records`.

### `certificates.certificate_templates`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT IDENTITY | PK |
| school_id | BIGINT | NOT NULL, FK → schools RESTRICT |
| certificate_type | SMALLINT | NOT NULL, CHECK ≥ 1 |
| name | VARCHAR(255) | NOT NULL |
| status | SMALLINT | NOT NULL, CHECK 1–3 |
| created_at | TIMESTAMPTZ | NOT NULL |
| created_by | BIGINT | nullable |

**UNIQUE:** `(school_id, certificate_type, name)`, `(id, school_id)`  
**RLS:** ENABLE + FORCE

### `certificates.certificate_template_versions`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT IDENTITY | PK |
| school_id | BIGINT | NOT NULL |
| template_id | BIGINT | NOT NULL, composite FK `(template_id, school_id)` RESTRICT |
| version_no | INTEGER | NOT NULL, CHECK ≥ 1 |
| locale | VARCHAR(16) | nullable (no locale uniqueness) |
| content_hash | VARCHAR(128) | NOT NULL (immutable) |
| template_storage_key | VARCHAR(500) | NOT NULL (immutable) |
| effective_from / effective_to | TIMESTAMPTZ | nullable |
| created_at | TIMESTAMPTZ | NOT NULL |
| created_by | BIGINT | nullable |

**UNIQUE:** `(template_id, version_no)`, `(id, school_id)`  
**Immutability:** UPDATE of content/identity columns rejected by trigger

### `certificates.certificates`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT IDENTITY | PK |
| school_id | BIGINT | NOT NULL |
| enrollment_id | BIGINT | NOT NULL, composite FK `(enrollment_id, school_id)` RESTRICT |
| student_id | BIGINT | NOT NULL, FK → students RESTRICT (denorm) |
| certificate_type | SMALLINT | NOT NULL, CHECK ≥ 1 |
| created_at | TIMESTAMPTZ | NOT NULL |
| created_by | BIGINT | nullable |

**UNIQUE:** `(school_id, enrollment_id, certificate_type)`, `(id, school_id)`

### `certificates.certificate_issuances`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT IDENTITY | PK |
| school_id | BIGINT | NOT NULL |
| certificate_id | BIGINT | composite FK with school RESTRICT |
| issuance_no | INTEGER | NOT NULL, CHECK ≥ 1 |
| graduation_award_version_id | BIGINT | composite FK `(id, school_id)` → award_versions RESTRICT |
| graduation_award_id | BIGINT | FK → graduation_awards RESTRICT |
| enrollment_id | BIGINT | denorm; composite FK with school RESTRICT |
| template_version_id | BIGINT | composite FK with school RESTRICT |
| lifecycle_status | SMALLINT | NOT NULL, CHECK 1–5 |
| certificate_number | VARCHAR(50) | NOT NULL |
| verification_code | VARCHAR(128) | NOT NULL |
| supersedes_issuance_id | BIGINT | nullable; composite self-FK with school RESTRICT |
| issued_at / issued_by / revoked_* / correlation_id | | nullable as designed |
| created_at | TIMESTAMPTZ | NOT NULL |
| created_by | BIGINT | nullable |

**UNIQUE:** `(certificate_id, issuance_no)`, `(school_id, certificate_number)`, `(verification_code)` global, `(id, school_id)`

### `certificates.certificate_artifacts`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT IDENTITY | PK |
| school_id | BIGINT | NOT NULL |
| issuance_id | BIGINT | composite FK with school RESTRICT |
| attempt_no | INTEGER | NOT NULL, CHECK ≥ 1 |
| storage_key | VARCHAR(500) | NOT NULL |
| content_type | VARCHAR(100) | NOT NULL |
| file_hash | VARCHAR(64) | NOT NULL |
| byte_size | BIGINT | NOT NULL, CHECK ≥ 0 |
| generated_at | TIMESTAMPTZ | NOT NULL |
| generator_version | VARCHAR(64) | NOT NULL |
| is_current | BOOLEAN | NOT NULL DEFAULT false |
| created_at | TIMESTAMPTZ | NOT NULL |

**UNIQUE:** `(issuance_id, attempt_no)`; partial UNIQUE `(issuance_id) WHERE is_current`

### `certificates.certificate_generation_jobs`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT IDENTITY | PK |
| school_id | BIGINT | NOT NULL |
| issuance_id | BIGINT | UNIQUE; composite FK with school RESTRICT |
| job_status | SMALLINT | NOT NULL, CHECK 1–4 |
| attempt_count | INTEGER | NOT NULL DEFAULT 0, CHECK ≥ 0 |
| last_error_ref | VARCHAR(255) | nullable |
| correlation_id | VARCHAR(64) | nullable |
| queued_at / started_at / finished_at | TIMESTAMPTZ | nullable |
| created_at | TIMESTAMPTZ | NOT NULL |

**Reject-delete:** all six tables. **No** `(school_id, job_status)` operational index in Phase 4.1 (deferred).

---

## Schema: `documents` (3 tables — Phase DOC-U01 LIVE; import batches 2026-10-09)

### `documents.files`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| school_id | BIGINT | FK → schools (**DOC delta** for RLS) |
| entity_type | VARCHAR(50) | NOT NULL |
| entity_id | BIGINT | NOT NULL |
| document_type | SMALLINT | NOT NULL — 1=Identity, 2=Certificate, 3=Qualification, 4=Medical, 9=Other |
| storage_key | VARCHAR(500) | NOT NULL |
| file_name | VARCHAR(255) | NOT NULL |
| mime_type | VARCHAR(100) | NOT NULL |
| file_size | BIGINT | NOT NULL ≥ 0 |
| file_hash | VARCHAR(64) | NOT NULL (sha256 hex) |
| uploaded_by | BIGINT | FK → users, nullable |
| created_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(entity_type, entity_id)`, `BTREE(file_hash)`, `BTREE(school_id, created_at)`  
**Security (Phase DOC-U01):** FORCE RLS school isolation. Hard DELETE rejected.  
**v1 HTTP:** Metadata Register/List + binary Upload/Download (DOC-U04 local object storage). S3/AV/PDF engine HOLD. No BYTEA.  
**Module-owned entity types (2026-10-18, no schema change):** `leave_request` attachments are written and read only through «الإجازات والغياب» (its own access + sensitive-leave masking); the generic documents API refuses that entity type (register / upload / list → 422, show / download → 404). See `DocumentEntityTypes::MODULE_OWNED`.

### `documents.import_batches` (2026-10-09, migration `2026_10_09_100000`)

«استيراد Excel»: one uploaded spreadsheet (the file in object storage, `storage_key`).

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| school_id | BIGINT | FK → schools, NOT NULL |
| academic_year_id | BIGINT | FK → academic_years, nullable (kinds bound to a year) |
| kind | VARCHAR(20) | NOT NULL CHECK IN (teachers, structure, students, subjects) |
| status | SMALLINT | NOT NULL — 1 parsing · 2 previewed · 3 committing · 4 committed · 5 failed · 6 cancelled |
| file_name / storage_key | VARCHAR | NOT NULL |
| total_rows / valid_rows / error_rows / duplicate_rows | INTEGER | NOT NULL DEFAULT 0 |
| result | JSONB | nullable — {created, updated, skipped, failed, errors} |
| error | TEXT | nullable — batch-level error code |
| created_by / committed_by | BIGINT | FK → users, nullable |
| committed_at | TIMESTAMPTZ | nullable |
| created_at / updated_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(school_id, created_at DESC)` (history list).

### `documents.import_rows` (2026-10-09)

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| school_id | BIGINT | FK → schools, NOT NULL |
| batch_id | BIGINT | FK → import_batches, restrict |
| row_number | INTEGER | NOT NULL ≥ 1, UNIQUE (batch_id, row_number) |
| data | JSONB | NOT NULL — planned values + `_source` (original cells) |
| action | SMALLINT | 1 create · 2 update · 3 skip |
| status | SMALLINT | 1 valid · 2 error · 3 duplicate · 4 committed · 5 failed |
| errors | JSONB | nullable — error codes |
| entity_id | BIGINT | nullable — the created / updated entity |
| created_at / updated_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(batch_id, status)` (preview filter, commit, error report). Both tables: FORCE RLS on `app.current_school_id`, hard DELETE rejected. Writes into the owning data happen only on «اعتماد» and only through the owning context's handlers (ImportProfile per context).

---

## Schema: `finance` (4 tables — Phase FIN-U01 LIVE for fee_types only)

### `finance.fee_types`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| school_id | BIGINT | FK → schools |
| code | VARCHAR(20) | NOT NULL |
| name | VARCHAR(255) | NOT NULL |
| amount | NUMERIC(12,2) | NOT NULL CHECK ≥ 0 |
| is_recurring | BOOLEAN | NOT NULL DEFAULT false |
| status | SMALLINT | NOT NULL DEFAULT 1 — 1=Active, 2=Inactive |
| created_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(school_id)`, `BTREE(school_id, status)`, `UNIQUE(school_id, code)`  
**Security (Phase FIN-U01):** FORCE RLS school isolation. Hard DELETE rejected.  
**v1 HTTP:** Create/List catalog + soft deactivate/reactivate (`POST …/fee-types/{id}/deactivate|reactivate`) — student_fees / payments / transactions HOLD (money ballot).

### `finance.student_fees` — Phase FIN-U03 LIVE

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| school_id | BIGINT | FK → schools (**FIN delta** for RLS) |
| enrollment_id | BIGINT | FK → enrollment.enrollments |
| fee_type_id | BIGINT | FK → fee_types |
| academic_year_id | BIGINT | FK → academic_years |
| amount | NUMERIC(12,2) | NOT NULL CHECK ≥ 0 (snapshot at assign) |
| due_date | DATE | |
| status | SMALLINT | NOT NULL DEFAULT 1 — 1=Unpaid, 2=Partial, 3=Paid, 4=Cancelled |
| created_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(school_id)`, `BTREE(enrollment_id)`, `BTREE(academic_year_id, status)`, `BTREE(school_id, academic_year_id)`, `UNIQUE(school_id, enrollment_id, fee_type_id, academic_year_id)`  
**Security (Phase FIN-U03):** FORCE RLS school isolation. Hard DELETE rejected.  
**v1 HTTP:** Assign/List obligations + cancel unpaid / reopen cancelled (`POST …/student-fees/{id}/cancel|reopen`) — payments / transactions still HOLD.

### `finance.payments` — Phase FIN-U05 LIVE

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| school_id | BIGINT | FK → schools (**FIN delta** for RLS) |
| student_fee_id | BIGINT | FK → student_fees |
| amount | NUMERIC(12,2) | NOT NULL CHECK (amount > 0) |
| payment_method | SMALLINT | NOT NULL — 1=Cash, 2=BankTransfer, 3=Card, 9=Other |
| payment_reference | VARCHAR(100) | |
| idempotency_key | VARCHAR(100) | UNIQUE NOT NULL |
| paid_at | TIMESTAMPTZ | NOT NULL |
| received_by | BIGINT | FK → users, nullable |
| status | SMALLINT | NOT NULL DEFAULT 1 — 1=Posted, 2=Voided (**FIN-U10**) |
| voided_at | TIMESTAMPTZ | nullable |
| voided_by | BIGINT | FK → users, nullable |
| created_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(school_id)`, `BTREE(student_fee_id)`, `BTREE(school_id, paid_at)`, `BTREE(student_fee_id, status)`, `UNIQUE(idempotency_key)`  
**Security (Phase FIN-U05 / FIN-U10):** FORCE RLS school isolation. Hard DELETE rejected.  
**v1 HTTP:** Record/List + Void (Posted→Voided); overpayment rejected; rollup excludes voided. Partial refund / gateway HOLD.

### `finance.transactions` — Phase FIN-U08 LIVE (unpartitioned)

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| school_id | BIGINT | FK → schools (**FIN delta** for RLS) |
| student_id | BIGINT | FK → students.students |
| academic_year_id | BIGINT | FK → academic_years |
| transaction_type | SMALLINT | NOT NULL — 1=FeeAssigned, 2=PaymentReceived, 3=PaymentRefunded (**FIN-U10**) |
| amount | NUMERIC(12,2) | NOT NULL CHECK > 0 |
| balance_after | NUMERIC(12,2) | running outstanding (charges − payments) |
| reference_type | VARCHAR(50) | student_fee \| payment |
| reference_id | BIGINT | |
| notes | TEXT | |
| created_by | BIGINT | FK → users, nullable |
| created_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(school_id)`, `BTREE(student_id, academic_year_id)`, `BTREE(school_id, created_at)`, `BTREE(reference_type, reference_id)`  
**Security (Phase FIN-U08 / FIN-U10):** FORCE RLS. Hard DELETE rejected. Append-only via AssignStudentFee + RecordPayment + VoidPayment (refund line).  
**Partition:** DEFERRED (adaptive — no year-1 partition without measured evidence).  
**v1 HTTP:** List only `GET /api/v1/finance/transactions`. No manual create. Partial refund / gateway HOLD.

---

## Schema: `communication` (3 tables — Phase COM-U01 LIVE for templates only)

### `communication.notification_templates`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| school_id | BIGINT | FK → schools (**COM delta** for RLS) |
| code | VARCHAR(50) | NOT NULL |
| name | VARCHAR(255) | NOT NULL |
| channel | SMALLINT | NOT NULL — 1=Email, 2=SMS, 3=InApp, 9=Other |
| subject_template | TEXT | |
| body_template | TEXT | NOT NULL |
| is_active | BOOLEAN | NOT NULL DEFAULT true |
| created_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(school_id)`, `BTREE(school_id, is_active)`, `UNIQUE(school_id, code)`
**Security (Phase COM-U01):** FORCE RLS school isolation. Hard DELETE rejected. Soft deactivate/reactivate via `is_active` (**COM-U09** / **COM-U10**).
**v1 HTTP:** Create/List + soft deactivate/reactivate (`POST …/templates/{id}/deactivate|reactivate`). No send.

### `communication.messages` — Phase COM-U04 LIVE (queue only, unpartitioned)

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| school_id | BIGINT | FK → schools (**COM delta** for RLS) |
| template_id | BIGINT | FK → notification_templates, nullable |
| recipient_type | VARCHAR(50) | NOT NULL — student\|teacher\|user\|guardian |
| recipient_id | BIGINT | NOT NULL |
| channel | SMALLINT | NOT NULL — 1=Email, 2=SMS, 3=InApp, 9=Other |
| subject | TEXT | |
| body | TEXT | NOT NULL |
| status | SMALLINT | NOT NULL DEFAULT 1 — 1=Queued, 2=Sent, 3=Failed |
| sent_at | TIMESTAMPTZ | |
| idempotency_key | VARCHAR(100) | UNIQUE NOT NULL |
| created_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(school_id)`, `BTREE(recipient_type, recipient_id)`, `BTREE(school_id, status)`, `BTREE(school_id, created_at)`, `UNIQUE(idempotency_key)`  
**Security (Phase COM-U04):** FORCE RLS. Hard DELETE rejected.  
**v1 HTTP:** Queue/List + Mark-sent (COM-U06 LocalOutbound — no SMTP/SMS). Partition + jobs HOLD.

### `communication.notification_jobs` — Phase COM-U07 LIVE (catalog only)

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| school_id | BIGINT | FK → schools (**COM delta** for RLS) |
| job_id | UUID | UNIQUE NOT NULL DEFAULT gen_random_uuid() |
| template_id | BIGINT | FK → notification_templates |
| target_filter | JSONB | NOT NULL |
| total_count | INTEGER | NOT NULL DEFAULT 0 |
| sent_count | INTEGER | NOT NULL DEFAULT 0 |
| status | SMALLINT | NOT NULL DEFAULT 1 — 1=Open, 2=Completed, 3=Cancelled |
| idempotency_key | VARCHAR(100) | UNIQUE |
| created_by | BIGINT | FK → public.users, nullable |
| created_at | TIMESTAMPTZ | NOT NULL |
| completed_at | TIMESTAMPTZ | |

**Indexes:** `BTREE(school_id)`, `BTREE(school_id, status)`  
**Security (COM-U07 / COM-U08):** FORCE RLS. Hard DELETE rejected. Soft complete/cancel via status.  
**v1 HTTP:** Create/List + Complete/Cancel — bulk fan-out / SMTP HOLD.

---

## Schema: `workflow` (2 tables — Phase WF-U01 LIVE for approval_flows only)

### `workflow.approval_flows`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| school_id | BIGINT | FK → schools (**WF delta** for RLS) |
| entity_type | VARCHAR(50) | NOT NULL |
| name | VARCHAR(255) | NOT NULL |
| steps | JSONB | NOT NULL — non-empty array `{step, role}` definition only |
| is_active | BOOLEAN | NOT NULL DEFAULT true |
| created_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(school_id)`, `BTREE(school_id, entity_type)`, `BTREE(school_id, is_active)`  
**Security (Phase WF-U01):** FORCE RLS school isolation. Hard DELETE rejected.  
**v1 HTTP:** Create/List catalog + soft deactivate/reactivate (`POST …/approval-flows/{id}/deactivate|reactivate`) — approval_requests HOLD extras unchanged.

### `workflow.approval_requests` — Phase WF-U04 LIVE

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| school_id | BIGINT | FK → schools (**WF delta** for RLS) |
| flow_id | BIGINT | FK → approval_flows |
| entity_type | VARCHAR(50) | NOT NULL |
| entity_id | BIGINT | NOT NULL |
| current_step | SMALLINT | NOT NULL DEFAULT 1 |
| status | SMALLINT | NOT NULL DEFAULT 1 — 1=Pending, 2=Approved, 3=Rejected, 4=Cancelled |
| requested_by | BIGINT | FK → users, nullable |
| created_at | TIMESTAMPTZ | NOT NULL |
| completed_at | TIMESTAMPTZ | |

**Indexes:** `BTREE(school_id)`, `BTREE(entity_type, entity_id)`, `BTREE(school_id, status)`, `BTREE(flow_id)`, `UNIQUE partial (school_id, entity_type, entity_id) WHERE status=1`  
**Security (Phase WF-U04):** FORCE RLS. Hard DELETE rejected.  
**v1 HTTP:** Create/List + Decide (role match) + Cancel. Hooks: CreateTransfer→open approval; final Decide Approved/Rejected→transfer status. CompleteTransfer + other-entity hooks HOLD.

---

## Schema: `hr` (3 tables — Phase HR-U01 LIVE Slice-1 employees foundation)

> **Phase HR-U01:** Generalized staff roster parallel to teachers. Optional `teacher_id` link. **Payroll NOT in Slice-1.**

### `hr.job_positions`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK IDENTITY |
| school_id | BIGINT | FK → schools NOT NULL |
| code | VARCHAR(20) | NOT NULL |
| name | VARCHAR(255) | NOT NULL |
| category | SMALLINT | NOT NULL — 1=Admin, 2=Teaching, 3=Technical, 4=Support, 9=Other |
| status | SMALLINT | NOT NULL DEFAULT 1 — 1=Active, 2=Inactive |
| created_at | TIMESTAMPTZ | NOT NULL |
| updated_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(school_id)`, `BTREE(school_id, status)`, `UNIQUE(school_id, code)`  
**Security:** FORCE RLS school isolation. Hard DELETE rejected.  
**v1 HTTP:** Create/List.

### `hr.employees`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK IDENTITY |
| employee_number | VARCHAR(50) | UNIQUE NOT NULL |
| user_id | BIGINT | FK → users, nullable |
| teacher_id | BIGINT | FK → teachers.teachers, UNIQUE nullable |
| national_id | VARCHAR(20) | |
| first_name | VARCHAR(100) | NOT NULL |
| last_name | VARCHAR(100) | NOT NULL |
| full_name | VARCHAR(255) | NOT NULL |
| hire_date | DATE | |
| status | SMALLINT | NOT NULL DEFAULT 1 — 1=Active, 2=Inactive |
| effective_from | TIMESTAMPTZ | NOT NULL |
| effective_to | TIMESTAMPTZ | |
| created_at | TIMESTAMPTZ | NOT NULL |
| updated_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(status)`, `BTREE(user_id)`  
**Security:** FORCE RLS body isolation via `employee_schools` membership (teachers pattern). Hard DELETE rejected.  
**v1 HTTP:** RegisterEmployee + ListEmployees (school-scoped).

### `hr.employee_schools`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK IDENTITY |
| employee_id | BIGINT | FK → employees |
| school_id | BIGINT | FK → schools |
| academic_year_id | BIGINT | FK → academic_years |
| job_position_id | BIGINT | FK → job_positions, nullable |
| is_primary | BOOLEAN | NOT NULL DEFAULT true |
| created_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(school_id)`, `BTREE(employee_id)`, `BTREE(school_id, academic_year_id)`, `UNIQUE(employee_id, school_id, academic_year_id)`  
**Security:** FORCE RLS on `school_id`. Hard DELETE rejected.

---

## Schema: `leave` (6 tables — «الإجازات والغياب», 2026-10-18, migration `2026_10_18_120000_create_leave_schema`)

> Staff leave (teachers `teachers.teachers` + administrative employees `hr.employees` not linked to a teacher). **Reused, not duplicated:** student leave = `attendance.excuses` (approval already turns absences into excused ones), holidays = `academic.holidays`, attachments = `documents.files` (`entity_type = 'leave_request'`, module-owned — the generic documents API refuses it), lesson cover = `timetable.schedule_exceptions` through the timetable's own substitution command. Approval is the module's own lifecycle + append-only history (workflow-engine hooks for other entities are **HOLD**).  
> **All five tables:** `school_id NOT NULL` FK schools, ENABLE + **FORCE RLS** fail-closed on `app.current_school_id` (SELECT / INSERT / UPDATE policies, no DELETE policy) and a `BEFORE DELETE` reject trigger. `request_events` and `balance_entries` also reject UPDATE (append-only). PostgreSQL only (skipped on SQLite).

### `leave.types`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK IDENTITY |
| school_id | BIGINT | FK → schools NOT NULL |
| code | VARCHAR(30) | NOT NULL, CHECK `^[A-Z0-9_]{2,30}$`; UNIQUE (school_id, code) |
| name_ar / name_en | VARCHAR(100) | name_ar NOT NULL |
| description | TEXT | ≤ 2000 |
| applies_to | SMALLINT | NOT NULL 1 teachers · 2 employees · 3 all |
| unit | SMALLINT | NOT NULL DEFAULT 1 — 1 days · 2 hours (fixed once a request exists) |
| is_sensitive | BOOLEAN | NOT NULL DEFAULT false — medical: type name, reason, attachments masked server-side without `leave.sensitive.view` |
| color_hue | SMALLINT | nullable 0–359 (calendar colour) |
| status | SMALLINT | NOT NULL DEFAULT 1 — 1 in use · 2 out of use |
| created_by / created_at / updated_at | | |

**Indexes:** UNIQUE `(school_id, code)`, `(school_id, status)`

### `leave.policies` (versioned — never edited)

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK IDENTITY |
| school_id / leave_type_id | BIGINT | FK NOT NULL |
| version_no | INTEGER | NOT NULL ≥ 1; UNIQUE (leave_type_id, version_no) |
| day_basis | SMALLINT | 1 working days (timetable week − holidays) · 2 calendar days |
| requires_document / deducts_balance | BOOLEAN | NOT NULL |
| approval_levels | SMALLINT | NOT NULL 1–3 |
| max_per_request / annual_entitlement | NUMERIC(6,2) | nullable (no legal entitlement is assumed) |
| effective_from / effective_to | DATE | CHECK to ≥ from; current = `effective_to IS NULL` (partial UNIQUE per type) |
| created_by / created_at | | |

A change publishes the next version (previous one closed at that day). Requests keep the `policy_id` they were submitted under — past decisions are never recomputed.

### `leave.requests`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK IDENTITY |
| school_id / academic_year_id | BIGINT | FK NOT NULL |
| request_no | INTEGER | NOT NULL; UNIQUE (school_id, request_no) — advisory-locked sequence per school |
| requester_kind | SMALLINT | 1 teacher · 2 employee; CHECK exactly one of teacher_id / employee_id matching the kind |
| teacher_id / employee_id | BIGINT | FK → teachers.teachers / hr.employees |
| leave_type_id / policy_id | BIGINT | FK NOT NULL |
| date_from / date_to | DATE | CHECK to ≥ from, ≤ 366 days; hours unit = one day, quantity ≤ 24 |
| quantity / unit | NUMERIC(6,2) / SMALLINT | quantity > 0, counted on the server |
| reason | TEXT | NOT NULL 1–2000 (never written to the security audit or the outbox) |
| status | SMALLINT | 1 draft · 2 pending · 3 info required · 4 approved · 5 rejected · 6 cancelled · 7 withdrawn; CHECK note required for 5 / 6 |
| approval_levels / approved_levels | SMALLINT | approved ≤ levels |
| created_by / submitted_at / decided_by / decided_at / decision_note | | |
| version / created_at / updated_at | | optimistic concurrency (every write checks the version) |

**Indexes:** UNIQUE `(school_id, request_no)`, `(school_id, status, date_from)`, `(school_id, date_from, date_to)`, partial `(teacher_id, date_from)`, partial `(employee_id, date_from)`

### `leave.request_events` (append-only)

`id`, `school_id`, `request_id` FK, `event_type` 1–12 (created · updated · submitted · level approved · approved · rejected · info requested · resubmitted · withdrawn · cancelled · document attached), `from_status`, `to_status`, `level`, `actor_user_id`, `note`, `payload` JSONB (ids / quantities only), `created_at`. **Indexes:** `(request_id, id)`, `(school_id, created_at DESC)`.

### `leave.balance_entries` (append-only ledger)

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK IDENTITY |
| school_id / academic_year_id / leave_type_id | BIGINT | FK NOT NULL |
| requester_kind / teacher_id / employee_id | | same person CHECK as requests |
| entry_type | SMALLINT | 1 entitlement (≥ 0, no request) · 2 adjustment (≠ 0, reason required) · 3 deduction (< 0, request) · 4 restoration (> 0, request) |
| quantity | NUMERIC(7,2) | signed |
| request_id | BIGINT | FK → requests, nullable |
| reason / created_by / created_at | | |

**Indexes:** UNIQUE partial `(request_id, entry_type) WHERE request_id IS NOT NULL` (**one deduction, one restoration per request — never deducted twice**), UNIQUE partial entitlement per `(school, year, type, teacher)` / `(…, employee)`, `(school_id, academic_year_id, leave_type_id)`, partial person indexes. Balance writes are serialised per person · type · year by a transaction-scoped advisory lock.

### `leave.notifications` (2026-10-19, migration `2026_10_19_100000_create_leave_notifications`)

In-app notifications, one row per recipient. Ids and a kind only — never the reason, type name or file (text is composed in the UI; the request is re-read through the module's own access rules).

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK IDENTITY |
| school_id | BIGINT | FK → schools NOT NULL |
| user_id | BIGINT | FK → public.users NOT NULL (the recipient) |
| request_id | BIGINT | FK → leave.requests NOT NULL |
| kind | SMALLINT | 1 awaiting approval · 2 approved · 3 rejected · 4 info requested · 5 cancelled · 6 level approved · 7 holiday changed under an open request · 8 reminder (waiting too long) · 9 escalation to managers (kinds 7–9 added by `2026_10_20_100000_leave_delegations_and_reminder_notifications`) |
| actor_user_id | BIGINT | FK → users, nullable |
| created_at / read_at | TIMESTAMPTZ | read_at nullable — the only column that may change |

**Indexes:** `(user_id, read_at, id DESC)`, `(request_id)`. **Security:** FORCE RLS fail-closed on `school_id`; trigger rejects DELETE and any UPDATE other than `read_at`.

### `leave.delegations` (2026-10-20, migration `2026_10_20_100000_leave_delegations_and_reminder_notifications`)

An approver lets another user decide leave in the school between two dates. The delegate never holds more than the delegator (re-checked each time the delegation is used) and never decides their own leave; only the revocation may change.

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK IDENTITY |
| school_id | BIGINT | FK → schools NOT NULL |
| delegator_user_id / delegate_user_id | BIGINT | FK → public.users NOT NULL, different users |
| date_from / date_to | DATE | NOT NULL, `date_to >= date_from`, at most 366 days |
| status | SMALLINT | 1 active · 2 revoked |
| created_by / created_at | | NOT NULL |
| revoked_by / revoked_at | | set together with status 2 (CHECK) |

**Indexes:** partial `(school_id, delegate_user_id, date_from, date_to) WHERE status = 1` (is this user a delegate today), `(school_id, delegator_user_id, id DESC)`. **Security:** FORCE RLS fail-closed on `school_id`; trigger rejects DELETE, any change other than the revocation, and any change to a revoked row.

---

## Schema: `bank` (2 tables — EXAMIS 7.3a question bank, 2026-10-27, migration `2026_10_27_100000_create_bank_questions_and_versions`)

> A question of one subject of one school (`bank.questions`, stable identity) with its content in versions (`bank.question_versions`). **Not year-scoped** (DEC-055, documented exception to the `academic_year_id` rule: a question is curriculum material reused across years; authoring scope = the teacher's subjects in the current year). A draft changes; its content freezes once submitted (DEC-057); approval needs a second person (four eyes in the handler AND a CHECK, DEC-056); approving supersedes the previous approved version. Never deleted: a question retires (DEC-052). Plain text only (DEC-049). Both tables: ENABLE + **FORCE RLS** on `app.current_school_id` (fail-closed), guard triggers `ENABLE ALWAYS`.

### `bank.questions`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK IDENTITY; UNIQUE (id, school_id) for the version FK |
| school_id | BIGINT | FK → organization.schools NOT NULL |
| subject_id | BIGINT | FK → curriculum.subjects NOT NULL |
| status | VARCHAR(16) | `active` · `retired` (retired is final) |
| created_by | BIGINT | FK users |
| retired_by / retired_at / retire_reason | | all set iff retired (reason not blank, COALESCE-safe CHECK) |
| created_at / updated_at | TIMESTAMPTZ | |

**Indexes:** `(school_id, subject_id, status)`
**Guard:** no DELETE; a retired question is final; school, subject, author and created_at immutable.

### `bank.question_versions`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK IDENTITY |
| question_id + school_id | BIGINT | composite FK → bank.questions (id, school_id) — a version lives in its question's school |
| version_no | INT | ≥ 1; UNIQUE (question_id, version_no) |
| type | VARCHAR(24) | `single_choice` · `multiple_choice` · `true_false` · `long_answer` |
| stem | TEXT | not blank, ≤ 5000 |
| payload | JSONB | object: `{options:[{key,text}], correct:[keys]}` · `{answer: bool}` · `{guidance}` — the answer key is served only to authors/approvers |
| max_mark | NUMERIC(6,2) | > 0 and ≤ 1000 |
| status | VARCHAR(16) | `draft` · `in_review` · `approved` · `rejected` · `superseded` |
| created_by | BIGINT | FK users NOT NULL |
| submitted_by / submitted_at | | required unless draft |
| decided_by / decided_at / decision_note | | required when approved/rejected/superseded; note required when rejected |
| created_at / updated_at | TIMESTAMPTZ | |

**CHECK four eyes:** `status NOT IN ('approved','superseded') OR decided_by <> created_by`
**Indexes:** UNIQUE partial one open version per question (`draft`, `in_review`); UNIQUE partial one approved version per question; `(school_id, status)`
**Guard:** no DELETE; rejected/superseded final; identity immutable; content immutable unless draft; transitions only draft→in_review, in_review→approved|rejected, approved→superseded.

## Schema: `security` (8 tables + 3 «الأرقام التعريفية», 2026-12-13)

### `security.users`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| public_id | UUID | UNIQUE DEFAULT gen_random_uuid() |
| email | VARCHAR(255) | UNIQUE NOT NULL |
| password | VARCHAR(255) | |
| first_name | VARCHAR(100) | NOT NULL |
| last_name | VARCHAR(100) | NOT NULL |
| status | SMALLINT | NOT NULL DEFAULT 1 |
| last_login_at | TIMESTAMPTZ | |
| created_at | TIMESTAMPTZ | NOT NULL |
| updated_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `UNIQUE(email)`, `PARTIAL(status) WHERE status = 1`

> **Physical table (2026-12-09, migration `2026_12_09_120000_add_account_fields_to_users_and_roles`, PD-013..PD-015):** the
> accounts live in Laravel's `public.users` (`name`, `email`, `password`, 2FA columns). Added: `username VARCHAR(50)`
> (UNIQUE on `LOWER(username)` where not null — sign-in by username), `phone VARCHAR(20)`, `staff_code VARCHAR(30)`
> (الرقم التعريفي, UNIQUE on `UPPER(staff_code)`), `status SMALLINT NOT NULL DEFAULT 1` (CHECK 1 active / 2 inactive,
> BTREE — the users page filters by it), `must_change_password BOOLEAN NOT NULL DEFAULT false`, `last_login_at TIMESTAMP`,
> `updated_by BIGINT FK → users (SET NULL)`. `email` became nullable (a teacher's account has none). An account is never
> deleted: it is stopped (`status = 2`). A teacher's account is linked by the existing `teachers.teachers.user_id`.

### `security.roles`

| Column | Type | Constraints |
|--------|------|-------------|
| id | SMALLINT | PK |
| code | VARCHAR(50) | UNIQUE NOT NULL |
| name | VARCHAR(100) | NOT NULL |
| description | TEXT | |
| is_system | BOOLEAN | NOT NULL DEFAULT false |
| created_at | TIMESTAMPTZ | NOT NULL |
| is_active | BOOLEAN | NOT NULL DEFAULT true (2026-12-09 — a stopped role gives nothing; never deleted) |
| updated_at | TIMESTAMP | nullable (2026-12-09) |

**Indexes:** `UNIQUE(code)`

**Catalog (2026-12-09):** the permissions and the job roles are seeded from `App\Security\Authorization\PermissionCatalog`
(227 permissions, 9 job roles); roles made on «المستخدمون» are `is_system = false` with code `custom_<hex>`.

### `security.permissions`

| Column | Type | Constraints |
|--------|------|-------------|
| id | SMALLINT | PK |
| code | VARCHAR(100) | UNIQUE NOT NULL |
| name | VARCHAR(255) | NOT NULL |
| module | VARCHAR(50) | NOT NULL |
| created_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `UNIQUE(code)`, `BTREE(module)`

### `security.role_permissions`

| Column | Type | Constraints |
|--------|------|-------------|
| role_id | SMALLINT | FK → roles |
| permission_id | SMALLINT | FK → permissions |

**PK:** `(role_id, permission_id)`

### `security.user_roles`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| user_id | BIGINT | FK → users |
| role_id | SMALLINT | FK → roles |
| school_id | BIGINT | FK → schools, nullable |
| directorate_id | BIGINT | FK → directorates, nullable |
| effective_from | DATE | NOT NULL |
| effective_to | DATE | |
| created_at | TIMESTAMPTZ | NOT NULL |
| assigned_by | BIGINT | FK → users (SET NULL), nullable (2026-12-09) |
| ended_by | BIGINT | FK → users (SET NULL), nullable (2026-12-09) |

**Indexes:** `BTREE(user_id)`, `BTREE(school_id)`, `BTREE(user_id, role_id)`

**History (2026-12-09):** ending a role sets `effective_to` (yesterday, so it stops at once) and `ended_by`; the row is kept.

### `security.scopes`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| user_id | BIGINT | FK → users |
| scope_type | VARCHAR(50) | NOT NULL |
| scope_id | BIGINT | NOT NULL |
| created_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(user_id)`, `UNIQUE(user_id, scope_type, scope_id)`

**`scope_type = 'department'` (2026-12-10, PD-018, no schema change):** `scope_id` = `organization.departments.id`. An account with such rows is bound to those departments of the school («رئيس القسم»): `EnforceDepartmentScope` (web group) narrows «نظام الدرجات» («سجل الدرجات» register, «النتائج النهائية») by `department_id`, the committee reads (`DbCommitteeReadAdapter`: a sheet whose section holds an active enrollment of the department), the grading panel's lookups, and refuses the other pages of `exams.*` / `results.*` / `committee.*`. «مدير النظام» is never narrowed. Written by `SetUserDepartmentsHandler` (`POST /users/accounts/departments`, `security.users.roles`): the school's other department rows of the account are deleted, other schools' kept. Read by `DbDepartmentScopeReader` (`d.school_id`).

### `security.sessions`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| user_id | BIGINT | FK → users |
| token_hash | VARCHAR(64) | UNIQUE NOT NULL |
| ip_address | INET | |
| user_agent | TEXT | |
| expires_at | TIMESTAMPTZ | NOT NULL |
| created_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(user_id)`, `UNIQUE(token_hash)`, `BTREE(expires_at)`

### `security.security_audit_logs`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| event_id | VARCHAR(64) | NOT NULL |
| occurred_at | TIMESTAMPTZ | NOT NULL |
| actor_id | BIGINT | nullable |
| actor_type | VARCHAR(50) | NOT NULL DEFAULT 'user' |
| action | VARCHAR(100) | NOT NULL |
| target_type | VARCHAR(50) | nullable |
| target_id | VARCHAR(100) | nullable |
| school_id | BIGINT | nullable |
| result | VARCHAR(50) | NOT NULL |
| correlation_id | VARCHAR(100) | nullable |
| metadata | JSONB | nullable |
| created_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(event_id)`, `BTREE(occurred_at)`, `BTREE(actor_id)`, `BTREE(school_id)`, `BTREE(correlation_id)`

### «الأرقام التعريفية» (2026-12-13, migration `2026_12_13_200000_create_security_id_codes_tables`)

> Owner's request: identification codes for students, teachers and staff duties, the cyber_security mechanism
> (XXXX-XXXX, alphabet without look-alikes `ABCDEFGHJKMNPQRSTUVWXYZ23456789`), the first character being the category's
> letter (any of A–Z, chosen per category). **All three tables:** `school_id NOT NULL`, ENABLE + **FORCE RLS** on
> `app.current_school_id` (one policy for USING / WITH CHECK), `BEFORE DELETE` reject trigger (history). PostgreSQL only.
> The active student / teacher code is also written to `students.students.student_code` / `teachers.teachers.employee_code`
> (and to `public.users.staff_code` of the teacher's account when it held the old code; `username` is never changed).
> Codes made before this registry are **not** backfilled: they stay on the record as they are until a new code is issued.

#### `security.id_code_categories`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK IDENTITY |
| school_id | BIGINT | FK → organization.schools NOT NULL |
| kind | SMALLINT | NOT NULL — 1 students, 2 teachers, 3 duty (رئيس القسم، عضو اللجنة…) |
| name | VARCHAR(100) | NOT NULL, not blank |
| prefix | CHAR(1) | NOT NULL, CHECK `^[A-Z]$` — the first letter of new codes |
| role_code | VARCHAR(50) | nullable — informational link to a `security.roles.code` |
| validity_mode | SMALLINT | NOT NULL DEFAULT 1 — 1 until revoked, 2 N months, 3 N academic years (1 = the year of issue), 4 until the holder leaves |
| validity_value | SMALLINT | 1–120 for modes 2/3, NULL otherwise (CHECK) |
| renew_on_promotion | BOOLEAN | NOT NULL DEFAULT false — students only (CHECK): the code ends when the student is enrolled in a later year |
| status | SMALLINT | NOT NULL DEFAULT 1 — 1 active, 2 stopped |
| created_by / updated_by | BIGINT | FK → users (SET NULL) |
| created_at / updated_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `UNIQUE(id, school_id)` (composite FK target), partial `UNIQUE(school_id, prefix) WHERE status = 1`, partial `UNIQUE(school_id, kind) WHERE status = 1 AND kind IN (1, 2)`.
**Seed:** every school existing at migration time gets «الطلاب» (S) and «المدرسون» (T), both «until revoked».

#### `security.staff_duties`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK IDENTITY |
| school_id | BIGINT | NOT NULL |
| category_id | BIGINT | FK (category_id, school_id) → id_code_categories(id, school_id) |
| assigned_year_id | BIGINT | FK → academic.academic_years NOT NULL — the year the duty was given (renamed from `academic_year_id`, migration `2026_12_13_210000`, PP-007: not data of that year, so not under the closed-year lock) |
| teacher_id / user_id / employee_id | BIGINT | FK → teachers.teachers / users / hr.employees — exactly one (CHECK `num_nonnulls = 1`) |
| title | VARCHAR(150) | nullable — e.g. «رئيس قسم الحاسوب» |
| effective_from | DATE | NOT NULL DEFAULT CURRENT_DATE |
| effective_to | DATE | nullable — ending a duty sets it (CHECK ≥ effective_from) |
| created_by / ended_by | BIGINT | FK → users (SET NULL) |
| created_at / updated_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(school_id, effective_to)`, partial `UNIQUE(category_id, COALESCE(teacher_id,0), COALESCE(user_id,0), COALESCE(employee_id,0)) WHERE effective_to IS NULL`.

#### `security.id_codes`

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK IDENTITY |
| school_id | BIGINT | NOT NULL |
| category_id | BIGINT | FK (category_id, school_id) → id_code_categories |
| holder_type | SMALLINT | NOT NULL — 1 student (`students.students.id`), 2 teacher (`teachers.teachers.id`), 3 duty (`staff_duties.id`); polymorphic, checked by the application |
| holder_id | BIGINT | NOT NULL |
| code | VARCHAR(30) | NOT NULL, CHECK `^[A-Z][A-Z0-9]{3}-[A-Z0-9]{4}$` |
| previous_code | VARCHAR(50) | nullable — the code it replaced (an older record code included) |
| issued_year_id | BIGINT | FK → academic.academic_years, nullable — the year of issue (renamed from `academic_year_id`, migration `2026_12_13_210000`, PP-007) |
| status | SMALLINT | NOT NULL DEFAULT 1 — 1 active, 2 replaced, 3 revoked, 4 expired |
| valid_from / valid_until | DATE | valid_until nullable (no end) |
| issued_by / ended_by | BIGINT | FK → users (SET NULL) |
| issued_at / ended_at | TIMESTAMPTZ | ended_at NULL ⇔ status 1 (CHECK) |
| portal_first_at / portal_last_at | TIMESTAMPTZ | nullable — first / last time this code opened its portal (code or remembered device); CHECK first ≤ last (PD-040, migration `2026_12_18_210000`) |
| end_reason | SMALLINT | 1 replaced, 2 revoked, 3 expired, 4 promotion, 5 holder left |

**Indexes:** `UNIQUE(code)` (a code is never given twice, even after it ended), partial `UNIQUE(holder_type, holder_id) WHERE status = 1`, `BTREE(school_id, holder_type, status)`.
**Integrity:** trigger `id_codes_reject_rewrite` refuses changing `code` / holder, or the status of an ended code.
**Expiry:** `ExpireIdCodesJob` daily 00:30 (scheduler) ends codes past `valid_until`, holders who left (mode 4), ended duties, and promoted students (`renew_on_promotion`).

#### `security.portal_devices` (2026-12-18, migration `2026_12_18_200000_create_security_portal_devices`)

> «البوابات الأكاديمية» (PD-038): «تذكّر هذا الجهاز» for the portals opened by the ID code alone (`/p/{school code}/student|teacher`).
> The browser keeps `selector.validator` in an HttpOnly encrypted cookie scoped to the portal's path; only SHA-256 of the
> validator is stored, rotated on every use (a copied cookie works at most once — a wrong validator revokes the row).
> A row opens the portal only while unrevoked, unexpired, the school allows remembering, and `id_code_id` is still the
> holder's active code. FORCE RLS on `school_id`; `BEFORE DELETE` reject trigger (history) — rows are revoked, never deleted.

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK IDENTITY |
| school_id | BIGINT | FK → organization.schools NOT NULL (RESTRICT) |
| holder_type | SMALLINT | NOT NULL, CHECK 1–3 — as `security.id_codes` (1 student, 2 teacher, 3 duty) |
| holder_id | BIGINT | NOT NULL — students.students.id / teachers.teachers.id |
| id_code_id | BIGINT | FK → security.id_codes NOT NULL (RESTRICT) — the code that opened it |
| selector | CHAR(24) | NOT NULL, CHECK `^[a-f0-9]{24}$` |
| validator_hash | CHAR(64) | NOT NULL, CHECK `^[a-f0-9]{64}$` — SHA-256 hex |
| user_agent | VARCHAR(255) | nullable |
| expires_at | TIMESTAMPTZ | NOT NULL — sign-in + the school's `remember_days` |
| last_used_at | TIMESTAMPTZ | nullable |
| revoked_at | TIMESTAMPTZ | nullable |
| revoke_reason | SMALLINT | nullable, 1 signed out, 2 code changed, 3 expired / option off, 4 token mismatch, 5 forgotten by staff; CHECK (revoked_at IS NULL) = (revoke_reason IS NULL) |
| created_at | TIMESTAMPTZ | NOT NULL DEFAULT NOW() |

**Indexes:** `UNIQUE(selector)` (one lookup per visit), partial `BTREE(school_id, holder_type, holder_id) WHERE revoked_at IS NULL` (a holder's open devices; the links page's counts).

---

## Schema: `audit` (2 tables)

### `audit.audit_logs` — Phase AUDIT-U01 LIVE (unpartitioned) ⚡ PARTITION CANDIDATE

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| school_id | BIGINT | FK → schools (**AUDIT delta** for RLS) |
| user_id | BIGINT | FK → public.users, nullable |
| action | VARCHAR(50) | NOT NULL |
| entity_type | VARCHAR(50) | NOT NULL |
| entity_id | BIGINT | |
| old_values | JSONB | |
| new_values | JSONB | |
| ip_address | INET | |
| user_agent | TEXT | |
| correlation_id | VARCHAR(100) | |
| created_at | TIMESTAMPTZ | NOT NULL |

**Partition key:** `created_at` (range monthly) — **HOLD until measured** (v1 unpartitioned)

**Indexes:**
- `BTREE(school_id, created_at DESC)`
- `BTREE(entity_type, entity_id)`
- `BTREE(user_id, created_at DESC)`
- `BTREE(correlation_id)`

**Security (AUDIT-U01):** FORCE RLS school isolation. Hard DELETE **and** UPDATE rejected (append-only).  
**v1 HTTP:** `POST/GET /api/v1/audit/logs` — manual register only; auto domain writers HOLD. Distinct from `security.security_audit_logs`.  
**Note:** `login_history` — Phase AUDIT-U02 LIVE.

### `audit.login_history` — Phase AUDIT-U02 LIVE

| Column | Type | Constraints |
|--------|------|-------------|
| id | BIGINT | PK |
| school_id | BIGINT | FK → schools (**AUDIT delta** for RLS) |
| user_id | BIGINT | FK → public.users NOT NULL |
| ip_address | INET | |
| user_agent | TEXT | |
| login_status | SMALLINT | NOT NULL — 1=Success, 2=Failed |
| created_at | TIMESTAMPTZ | NOT NULL |

**Indexes:** `BTREE(school_id, created_at DESC)`, `BTREE(user_id, created_at DESC)`  
**Security (AUDIT-U02):** FORCE RLS. Append-only (reject DELETE/UPDATE).  
**v1 HTTP:** `POST/GET /api/v1/audit/login-history` (auth login auto-hook HOLD).

---

## Schema: `reports` (8 materialized views)

These are **not** transactional OLTP tables. Populated by background jobs.

### `reports.mv_school_student_statistics`

| Column | Type |
|--------|------|
| school_id | BIGINT |
| academic_year_id | BIGINT |
| total_students | INTEGER |
| active_students | INTEGER |
| male_count | INTEGER |
| female_count | INTEGER |
| graduated_count | INTEGER |
| refreshed_at | TIMESTAMPTZ |

**Refresh:** Nightly or on-demand via queue job.

### `reports.mv_daily_attendance`

| Column | Type |
|--------|------|
| school_id | BIGINT |
| section_id | BIGINT |
| academic_year_id | BIGINT |
| attendance_date | DATE |
| total_students | INTEGER |
| present_count | INTEGER |
| absent_count | INTEGER |
| attendance_percentage | NUMERIC(5,2) |
| refreshed_at | TIMESTAMPTZ |

### `reports.mv_subject_results`

| Column | Type |
|--------|------|
| school_id | BIGINT |
| subject_id | BIGINT |
| academic_year_id | BIGINT |
| exam_type_id | SMALLINT |
| total_students | INTEGER |
| pass_count | INTEGER |
| fail_count | INTEGER |
| average_grade | NUMERIC(5,2) |
| pass_rate | NUMERIC(5,2) |
| refreshed_at | TIMESTAMPTZ |

### `reports.mv_academic_performance`

| Column | Type |
|--------|------|
| enrollment_id | BIGINT |
| student_id | BIGINT |
| academic_year_id | BIGINT |
| gpa | NUMERIC(4,2) |
| attendance_percentage | NUMERIC(5,2) |
| rank_in_section | SMALLINT |
| final_status | SMALLINT |
| refreshed_at | TIMESTAMPTZ |

### `reports.mv_graduation_statistics`

| Column | Type |
|--------|------|
| school_id | BIGINT |
| academic_year_id | BIGINT |
| specialization_id | BIGINT |
| eligible_count | INTEGER |
| graduated_count | INTEGER |
| graduation_rate | NUMERIC(5,2) |
| refreshed_at | TIMESTAMPTZ |

### `reports.mv_directorate_school_comparison` ⚡ NEW (45K scenario)

| Column | Type |
|--------|------|
| directorate_id | BIGINT |
| school_id | BIGINT |
| academic_year_id | BIGINT |
| total_students | INTEGER |
| attendance_percentage | NUMERIC(5,2) |
| average_gpa | NUMERIC(4,2) |
| pass_rate | NUMERIC(5,2) |
| rank_in_directorate | SMALLINT |
| refreshed_at | TIMESTAMPTZ |

**Refresh:** Nightly. **Read by:** Directorate dashboard (20 schools).

### `reports.mv_section_attendance_weekly` ⚡ NEW (45K scenario)

| Column | Type |
|--------|------|
| section_id | BIGINT |
| school_id | BIGINT |
| academic_year_id | BIGINT |
| week_start_date | DATE |
| attendance_percentage | NUMERIC(5,2) |
| refreshed_at | TIMESTAMPTZ |

### `reports.mv_vocational_department_stats` ⚡ NEW (45K scenario)

| Column | Type |
|--------|------|
| school_id | BIGINT |
| specialization_id | BIGINT |
| academic_year_id | BIGINT |
| total_students | INTEGER |
| pass_rate | NUMERIC(5,2) |
| average_gpa | NUMERIC(4,2) |
| refreshed_at | TIMESTAMPTZ |

---

## Relationship Summary

```
organization.schools
    ├── enrollment.classes → enrollment.sections → enrollment.enrollments
    ├── teachers.teacher_schools
    └── curriculum.curricula

students.students
    ├── guardians.student_guardians
    ├── enrollment.enrollments (1:N per year)
    ├── attendance.records
    ├── exams.student_grades
    └── graduation.records

enrollment.enrollments
    ├── enrollment.enrollment_subjects
    ├── attendance.records
    ├── exams.student_grades
    ├── results.term_results
    ├── results.annual_results
    └── finance.student_fees

curriculum.subjects
    ├── curriculum.curriculum_subjects
    ├── teachers.teacher_subjects
    ├── timetable.schedules
    ├── attendance.sessions
    └── exams.exam_sessions
```

## Table Count Summary

| Schema | Tables |
|--------|--------|
| organization | 6 |
| academic | 5 |
| vocational | 4 |
| students | 4 |
| guardians | 3 |
| admission | 3 |
| enrollment | 4 |
| teachers | 4 |
| curriculum | 4 |
| timetable | 14 |
| attendance | 10 |
| exams | 7 |
| results | 7 |
| promotion | 2 |
| transfers | 2 |
| graduation | 2 |
| certificates | 6 |
| documents | 1 |
| finance | 4 |
| communication | 3 |
| workflow | 2 |
| hr | 3 |
| bank | 2 |
| security | 8 |
| audit | 2 |
| reports | 8 |
| **Total** | **117** |

> 2026-10-27 (EXAMIS 7.3a): +2 exams, +1 results, +2 bank. TECHNICAL DEBT: the `leave` (6) and `intelligence` (9) schemas documented above are not in this count — left as they were.

## Partition Strategy (⚡)

| Table | Partition Key | Strategy | Priority (45K) |
|-------|--------------|----------|----------------|
| attendance.records | academic_year_id | LIST | **P0 — Year 1** (45M rows/year) |
| exams.student_grades | academic_year_id | LIST | **P0 — Year 1** (2.7M rows/year) |
| audit.audit_logs | created_at | RANGE (monthly) | P1 |
| communication.messages | created_at | RANGE (monthly) | P1 |
| finance.transactions | academic_year_id | LIST | P1 |

**45K scenario:** attendance.records and student_grades **must** be partitioned from first migration — not deferred.

See: [capacity-planning.md](./capacity-planning.md) (authoritative), [capacity-planning-45k.md](./capacity-planning-45k.md) (baseline snapshot), [phases/PHASE-C-OPERATIONS.md](./phases/PHASE-C-OPERATIONS.md)

---

## Schema: `intelligence` (9 tables — Runtime Platform)

> **Not counted in the 87 blueprint objects.** Operational intelligence layer — see `DATABASE-INTELLIGENCE-LAYER.md`.

| Table | Purpose |
|-------|---------|
| `monitoring_snapshots` | Health metrics (size, connections, cache hit, replica lag) |
| `table_metrics` | Per-table size, growth, seq_scan ratio |
| `query_metrics` | P50/P95/P99, degradation vs baseline |
| `detections` | Threshold + expert detections |
| `recommendations` | Explainability package pending approval |
| `optimization_events` | Before/after logged optimizations (Tier 2+) |
| `baseline_snapshots` | Adaptive threshold baselines |
| `human_feedback_events` | Approved/rejected/modified learning signal |
| `self_healing_actions` | Tier 1 auto-healing audit trail |

**Migration:** `2026_09_06_100000_create_intelligence_tables.php`  
**Runtime:** `app/Intelligence/` + `config/intelligence.php` + `php artisan intelligence:guardian`
