## รายงานผลคะแนน N-NET ของครู

เมนู `/n-net/report` เริ่มด้วยทุกปีการศึกษาและทุกครั้งที่สอบ ตารางและ Excel ระบุปีและครั้งที่สอบของแต่ละรายการ ยอดสรุปนับรายการสอบ ผู้ที่สอบหลายครั้งจึงปรากฏได้มากกว่าหนึ่งครั้ง

ครูอ่านผลสอบย้อนหลังได้เมื่อระบุตัวนักศึกษา ระดับ และกลุ่มที่รับผิดชอบได้จากทะเบียน STUDENT ในชุด ITW ล่าสุดที่นำเข้าสำเร็จของอำเภอ แม้นักศึกษาไม่ได้ลงทะเบียนเรียนในภาคเรียนล่าสุด การดูย้อนหลังไม่เพิ่มสิทธิ์แก้ไขหรือนำเข้าคะแนน รายการที่อยู่นอกทะเบียนภาคเรียนปัจจุบันแสดงเลขประจำตัวประชาชนแบบปิดบางส่วนสำหรับครู

ครูที่ไม่ได้รับมอบหมายกลุ่มจะไม่เห็นคะแนน ชื่อกลุ่มเก่าที่บันทึกกับผลสอบไม่ให้สิทธิ์เข้าถึง ผู้ดูแลอำเภอยังเห็นผลสอบในอำเภอที่จับคู่กับทะเบียนไม่ได้ และผู้ดูแลสูงสุดดูตามอำเภอที่เลือก

## รายงานสถิติ บัญชีผู้ใช้ และการนำเข้า

- เมื่อเปลี่ยนตัวกรองรายงานสถิติ ผู้ใช้ต้องประมวลผลใหม่ ตาราง ตัวอย่างก่อนพิมพ์ และ Excel ใช้ผลจากคำขอเดียวกัน ทั้งภาคเรียน กลุ่ม และอำเภอ ระบบปิดปุ่มพิมพ์และส่งออกระหว่างรอข้อมูลหรือเมื่อคำขอล้มเหลว
- ผู้ดูแลค้นหาบัญชีได้จากทั้งอำเภอที่มีสิทธิ์ รวมถึงชื่อกลุ่มจากชุดนำเข้าล่าสุด ตัวเลขสรุปนับทั้งขอบเขต ส่วนจำนวนในตารางนับตามตัวกรอง บัญชีที่มี `disabled_at` แสดงว่าปิดใช้งาน ครูที่ไม่มีกลุ่มจะแสดงว่า “ยังไม่ได้มอบหมายกลุ่ม”
- หน้าอัปโหลดติดตามงานล่าสุดของผู้ส่งในอำเภอที่เลือกเมื่อเปิดหน้าใหม่ การรับไฟล์ด้วย HTTP 202 หมายถึงระบบรับงานแล้ว ผลสำเร็จหรือข้อผิดพลาดให้ดูจากสถานะงาน หากแจ้งความคืบหน้าไม่ได้หลังลงทะเบียนชุดข้อมูล ระบบจะเก็บชุดใหม่ไว้
- ฟอร์มแก้ไขประกาศส่ง multipart ด้วย POST และ `_method=PATCH` เพื่อให้ PHP 8.3 อ่านข้อความและไฟล์ได้ครบ โดยยังใช้เส้นทางแก้ไขและตรวจสิทธิ์เดิม

## ฟอนต์ของไฟล์ Excel

ตัวสร้างไฟล์ XLSX ของหน้า React กำหนดหัวตารางและข้อมูลในทุกชีตเป็น TH Sarabun New ขนาด 16 พอยต์ เครื่องที่เปิดไฟล์ต้องมีฟอนต์นี้เพื่อแสดงตามที่กำหนด

## คะแนนปลายภาคเฉลี่ยรายวิชา (8 ธันวาคม 2569)

รายงานในเมนูคะแนนสรุปคะแนนปลายภาคจาก GRADE ของชุด ITW ที่นำเข้าสำเร็จล่าสุด โดยจับกับ STUDENT ในชุดเดียวกันตามอำเภอและกลุ่มที่ได้รับสิทธิ์ ใช้ภาคเรียนที่ปรับรูปแบบแล้ว ระดับ และรหัสวิชาแยกแต่ละผลลัพธ์ นักศึกษาคนเดียวมีน้ำหนักหนึ่งครั้งต่อวิชาและภาคเรียน

ใช้คะแนนตัวเลขตั้งแต่ 0 ถึง 100 รวมคะแนนที่บันทึกแล้วแต่ยังรอ ITW คำนวณเกรด ตัดรายการเทียบโอน (`TYP_CODE = 1`) สอบซ่อม (`TYP_CODE = 7`) และสถานะ `ข`/`ขาดสอบ`/`ม`/`มส` ก่อนเลือกรายการซ้ำ ข้อมูลประเภทวิชาอ้างจาก SUBJECT และรายการที่ไม่ทราบประเภทแสดงเมื่อเลือกทุกประเภท หน้าต่างรายงานรองรับการกรองระดับชั้น ประเภทวิชา การคลิกหัวคอลัมน์เพื่อเรียงลำดับ (รวมถึงจำนวนผู้สอบและค่าเฉลี่ยของแต่ละภาคเรียน) และโหมดเปรียบเทียบผลการเรียนระหว่าง 2 ภาคเรียน (สูงกว่า ต่ำกว่า เท่ากัน หรือมีเฉพาะภาคเรียนเดียว) โดยดึงจาก endpoint เดิมตามสิทธิ์และตัวกรองชุดเดียวกัน

## GPA รายภาคเรียนและรายงานวิชาลงทะเบียน (25 พฤศจิกายน 2569)

เมนู **ข้อมูลพื้นฐาน → ผลการเรียนเฉลี่ยรายภาคเรียน** (`/semester-gpa`) สำหรับครูและผู้ดูแลเลือกภาคเรียนจากชุดนำเข้า ITW ล่าสุดของอำเภอได้ ค่าเริ่มต้นคือภาคเรียนล่าสุด ตารางแสดง GPA ของภาคเรียนที่เลือกคู่กับ GPAX สะสมถึงภาคเรียนนั้น และรายละเอียดรายคนเลือกภาคเรียนอื่นหรือดูทุกภาคเรียนได้ ระบบคำนวณ GPA ถ่วงน้ำหนักตามหน่วยกิตด้วยสูตรเดียวกับรายละเอียดเดิม และแสดง `-` เมื่อไม่มีหน่วยกิตที่ใช้คำนวณ API รายชื่อรองรับ `include_term_gpa=1` เพื่อคืน `academic.term_gpa` ส่วนเมนู **ผลการเรียน** (`/grades`) กลับมาแสดง GPAX และหน่วยกิตสะสมตามรูปแบบเดิม

หน้า **วิชาลงทะเบียน** ใช้ตัวเลือกเฉพาะลงทะเบียนปกติ รวมลงทะเบียนปกติและเทียบโอน หรือเฉพาะเทียบโอน ค่าเริ่มต้นบนหน้ารายงานและในโหมด **สั่งข้อสอบ** คือรายการปกติ สรุป รายชื่อ รายวิชา และ Excel ใช้ประเภทเดียวกัน ระบบอ่านรหัส `TYP_CODE = 1` จากระเบียน ITW ที่ผ่านการเลือกรายการซ้ำเดิม ส่วน API รายงานและรายวิชารายคนรองรับ `registration_type=regular|all|transfer` และคืนทุกประเภทเมื่อไม่ได้ระบุตัวเลือก ใช้ขอบเขตอำเภอและกลุ่มเรียนของผู้ใช้ตามเส้นทางเดิม

## Compact online classroom (2026-11-14)

The classroom uses a compact course/chapter/content flow. Courses show eight per display page without an inner scrolling area; chapters use expandable rows. Separate URL-backed tabs hold lessons, assigned tasks, documents/media and the additional library. Student home previews one pending task from the latest loaded task page, with an explicit all-tasks action. Activity types use contrasting icons, labels and action colors. Teacher add/import/template controls appear only when requested.

Opening online content or a file worksheet renders its focused detail without the parent course/chapter gallery. The original activity, answers, scores, attempts, file submissions and task acknowledgement endpoints remain authoritative. Activity/type/file-mode selection is derived directly from the URL to avoid partial transitions that previously could lose course/task context when opening assigned work. Browser history restores file selection and content type. Guarded navigation retains unsaved-work confirmation; successful authorized chapter mutations use a separate completion callback so a pending mutation cannot block its own return navigation.

Content displays ten rows per page over the existing fifty-record server pages; selected activities remain independently resolvable beyond the visible list. District changes remount the classroom through the shared district selector. No schema, import, authorization or production-data changes are required. Deploy the committed build and clear Laravel caches.

## Registered-subject Excel and report reductions (2026-11-13)

Reduction controls, subject checkboxes and adjusted-count columns are hidden by default. Staff explicitly open the exam-order mode using the "สั่งข้อสอบ" button beside the subject/student view buttons. Closing the mode or switching to student view clears its selections and rates. Ordinary Excel exports contain only actual registration counts; exam-order exports explicitly include reductions and use an exam-order filename. Both export modes keep their group sheet.

The registered-subject report exports all filtered rows across pagination, in either subject or student view, plus a second group sheet. Subject groups are aggregated from the same authorized, deduplicated historical registrations as the report, keyed by education level, subject and exact group code. Student exports retain actual names, codes, education level, group and registered-subject counts, sorted by group in the second sheet without removing learners.

In subject view, staff tick specific subjects (or all filtered subjects), enter 0-100%, and apply a report-only reduction. Each subject's removed count is rounded to the nearest whole person from its original count; repeated application replaces rather than compounds the rate. Group reductions use largest remainders with exact group-code tie breaking so their sum matches each subject. Both sheets retain original count, rate, removed count and remaining count. No actual registration or person is deleted. Restore resets all rates; changes of term, education level, group, district or role clear selections/rates. Student view remains the actual roster. Existing teacher/district authorization and integration API contracts remain; only additive report fields are supplied. No migration or import replay is required.

## Learning login capacity preparation (2026-11-08)

The learning auth endpoint uses an optional minimal SQL lookup capability, avoiding district-wide academic/contact hydration. A dedicated configurable login budget replaces the two shared60/minute limits for this route only. Existing APIs retain their limit. Identity eligibility and disabled-account controls remain. Production-equivalent concurrent load capacity remains unverified until measured.

## SENA Learning authentication integration (2026-11-08)

POST `/api/v1/integrations/student-data/learning-student-authenticate` verifies a citizen ID against the token district and returns minimum learner identity without the ID or profile. Dedicated tokens must opt into `sena-learning:authenticate` using `--sena-learning`. Ambiguous identities, duplicate codes, non-studying records and disabled student accounts fail closed. No session or local student account is created. Existing integration endpoints are unchanged.

# SDL School Context

## Personal-profile integration API (2026-11-07)

At the user's explicit request, `GET /api/v1/integrations/student-data/students/{student}/profile` exposes personal/contact, family and prior-education details with existing district-scoped `student-data:read` credentials. Following the revised user request, it also returns the canonical student's full citizen ID at `data.demographics.citizen_id` (string or null). Explicit projections still exclude relatives' IDs, masked/source fields and arbitrary nested data; internal detail serialization is never reused. Optional `level` disambiguates student codes. The controller disables cross-district super-admin lookup fallback and checks the token district before loading profile details; serialization checks district/access again. Existing endpoints retain their minimal contract. Email already read by imported-data hydration is retained in a nullable domain-model property and preserved through social enrichment; no new SQL source column or schema migration is needed. Meta marks this response `personal_data_sensitive`, `sensitive_identifiers_included: true` and `citizen_id_included: true`. See `laravel-app/docs/student-data-api.md`.

Verification: nine profile feature tests cover canonical student citizen-ID output, exclusion of injected source/relative citizen-ID fields, null/zero values, email preservation through social enrichment, existing endpoint isolation, level ambiguity, token checks, district isolation for admins and super admins, origin/rate-limit/proxy transport and read-only routes. Full PHP suite: 574 tests, 573 passed and one existing opt-in skip. TypeScript, production build, PHP syntax, changed-file Pint and whitespace checks pass; eight unchanged files retain pre-existing repository-wide Pint findings. No real student data or deployment schema was modified; production endpoint behavior and live MySQL performance remain Not verified.

## Graduate integration API (2026-11-07)

`GET /api/v1/integrations/student-data/graduates` exposes historical graduates to existing district-scoped `student-data:read` clients. Optional `term` defaults to the latest actual graduation term; level, exact group, name/code search and bounded pagination are supported. Imported data comes directly from the latest successful district batch, requires graduation cause `1`, normalizes `fin_sem`/`fin_sem2`/`finsem`, and does not depend on the current active roster. The allowlisted response includes only code, full name, level, group and graduation term; no citizen-ID search or private profile export. Existing auth, owner/district validation, origin rejection, throttling and no-store headers apply. No schema change or production-data operation is required. See `laravel-app/docs/student-data-api.md`.

Verification: all 10 graduate API feature tests pass, including real SQL over synthetic SQLite imports, historical terms, three levels, column aliases, missing status, filtering, SQL pagination, token scope/revocation/expiry/ability, origin rejection, proxy header and throttling. Full PHP suite: 565 tests, 564 passed and one existing skip. TypeScript, production build, PHP syntax, changed-file Pint and whitespace checks pass; repository-wide Pint still reports formatting in eight unchanged files. No real student/import data or deployment database was modified. Live MySQL query plans and production endpoint deployment remain Not verified.

## ZAP response-header fixes (2026-11-06)

HTML now uses a fresh request nonce for Vite, Emotion/MUI, print templates and student N-NET print styles. Script event attributes are blocked; registration printing binds its click from a nonced script. SweetAlert uses its CSS-free module with the already bundled stylesheet. Inline style attributes remain explicitly permitted for Material UI positioning and dynamic CSS properties, while inline style blocks require a nonce. Security headers run before early middleware and on rendered exceptions; HTML uses private/no-store caching. App-local Apache rules cover static nosniff/HTTPS HSTS without adding CORS or a second CSP. Existing HSTS remains host-wide and includes subdomains; no parent/vhost policy is changed. Integration API authentication, district scope, routes and JSON contracts remain unchanged. Hosting follow-up on the same day created the previously absent `/httpdocs/robots.txt`, containing the existing application's two-line public robots policy. The domain-root URL now returns HTTP 200 text/plain instead of falling into the old failing root rewrite. This file is outside this repository; no shared rewrite, API or database was changed. SDL School and two neighboring login pages retained HTTP 200; unauthenticated integration calls retained 401. Nginx static headers and a fresh production ZAP scan remain unverified.

## Course activity containers (2026-10-30)

The online classroom now navigates course → named activity container → video / knowledge / worksheet / quiz. Teachers create, edit and delete empty containers in their own current course groups; published units are visible to registered students while drafts block direct content, image, file and submission access. Existing unbound content is presented as a virtual “บทเรียนและงานเดิม” container, retaining original IDs and evidence. Content editors and task options use an exact unit filter; task links carry parent IDs. Nonempty units cannot be deleted or retargeted, and issued work blocks parent publication changes. Migration `2026_10_30_000043_create_classroom_units.php` is required; no production DB changes were made.

## Teacher group isolation (2026-10-30)

Teachers must name an assigned group when issuing tasks, authoring activities/file worksheets, or publishing library/calendar content; blank/all targets are rejected on the server and hidden in teacher forms. Student/report filters aggregate only the current assigned roster. Group access matches exact codes or exact names without automatically stripping leading zeros; teachers without groups have no implicit access. N-NET reads, summaries, metadata and writes now resolve current authoritative student identity and level rather than trusting saved result groups. Media/download/review paths recheck current group access; original creator status alone is insufficient after reassignment. District-wide N-NET schedule writes require admin/super_admin. Existing district admin scope remains intact. This change requires no new migration and does not rewrite user assignments, import data, or existing work.

## Classroom tasks and separate course navigation (2026-10-29)

The classroom starts with a course chooser, then opens activities at a course-specific URL with a return action. The retired learning-home menu is removed from system/student catalogs and `/learning` redirects to the classroom. Teachers issue named tasks with deadlines to their registered course/group audience, snapshot all currently eligible activities or select specific online/file activities. Students see assigned tasks globally and per course; staff see paginated pending/in-progress/completed rosters. Existing submissions supply assessment completion; knowledge/video use explicit self acknowledgement, not watch-time proof. Assigned sources are frozen while grading remains available. Migration `2026_10_29_000042_create_classroom_tasks.php` is required. No production DB changes were made during development. See `laravel-app/docs/online-classroom.md` for deadline and retention rules.

## One-click lesson-plan reading and cover recovery (2026-10-29)

Cover, primary read action and details now share the same opening decision: an attached private PDF opens immediately in the in-app reader, a supported provider embed opens its viewer, and link-only OneDrive/general documents use a native external anchor directly without an intermediate dialog. Cloud originals remain available from PDF readers. Visible cards use their stored private cover first; a missing cover can be rendered from the authorized PDF in the browser. No arbitrary external fetch, cloud permission change or schema change is introduced. The reported 222-page OneDrive plan was updated through its existing authorized editor with a PDF companion and generated first-page cover, retaining its original link and metadata.

## Lesson-plan writes on adopted tables (2026-10-29)

Production logs confirmed MySQL error 1364: the adopted lesson-plan table requires `subject`, while the document service wrote only `subject_code`. Saves now populate existing `subject`, `level`, `semester`, `created_by` and `file_url` aliases alongside canonical fields in the same transaction. Combined plans use an empty subject, and admin edits preserve the original creator. Authorization, district scope and private storage remain unchanged. The failure was reproduced before the fix using the inspected schema in isolated SQLite; all 17 lesson-plan tests now pass.

## Combined lesson plans by education level (2026-10-29)

Lesson plans support explicit `plan_scope=subject|all_subjects`. An all-subject plan belongs to one education level (primary, lower secondary or upper secondary) and term, without requiring a course code. The same private PDF/link/cover workflow is retained. Scope and level buttons filter server-side before the 250-record cap; existing plans remain subject plans. Creating from a filtered shelf preselects its scope and level. Migration `2026_10_29_000039_add_scope_to_lesson_plans.php` is required for writes; teacher/district permissions remain unchanged.

## Lesson-plan document shelf (2026-10-29)

The staff lesson-plan page is a responsive book-card shelf with generic HTTP(S), Google Drive and OneDrive/SharePoint links or private PDF uploads. PDF.js renders the actual first page and page count locally; generated covers and PDF copies remain private behind district/teacher-authorized endpoints. Link entries can attach a PDF companion for a reliable cover and fallback reading. Provider embeds require the original sharing permissions; arbitrary links open at their source, and no cloud URL is fetched by Laravel or connected through OAuth. Existing metadata-only plans remain readable/editable. The new document columns require migration `2026_10_29_000038_add_lesson_plan_documents.php`. See `laravel-app/docs/lesson-plans.md`.

## Unified classroom (2026-10-29)

Assignments and resources no longer appear as independent sidebar, navigation-editor or student-home modules. Their React/legacy PHP entry links open the online classroom; assignment IDs resolve the authorized course once, including legacy NULL levels. Classroom knowledge/video categories show existing library documents/clips; worksheets offer online answers or file/link submission. File work retains its original submissions, attachments, reviews and scores, including late submissions while still open. No data is copied or deleted and no migration is added. Additional media remain accessible inside the classroom even without a current registered course. Saved retired menu keys are ignored by the existing catalog allowlist. See `laravel-app/docs/online-classroom.md` for the consolidated workflow and limits.

## Subdirectory asset fix (2026-10-29)

Vite uses a relative build base so lazy classroom JS/CSS and fonts resolve inside the application deployment directory, including `/SDL_school/`. Previously the lazy stylesheet requested domain-root `/build/` and triggered the root error boundary. The committed production build includes this fix; no schema or permission changes. After updating server files, clear Laravel caches and refresh the page.

## Online classroom (2026-10-28)

Classroom UI now uses education-level buttons and registered-course cards, followed by four activity categories: separate video clips, knowledge, worksheets and quizzes. Category counts and type filters are scoped server-side before pagination. All classroom selectors, including authoring choices, are buttons. Teacher quiz authoring supports JSON/XLSX templates and a validated preview/replacement step before saving; files are parsed locally, never auto-published, and API validation remains authoritative. Existing stored knowledge links remain intact. No additional schema migration is needed for the video string type or importer.

`/learning/classroom` adds knowledge, online worksheets and quizzes per current-term registered subject and education level, merging ITW and selected web registrations. Teachers author within assigned groups; student access requires actual registration and published group eligibility. Five question types, private prompt images, YouTube embeds and shared Google Drive/OneDrive links are supported. Submissions allow one final attempt, automatic grading plus manual essay review; answer keys never enter student responses. Content is frozen after submissions. Classroom scores are separate from ITW marks. See `laravel-app/docs/online-classroom.md` for limits, API, deployment and retention.

## Purpose and architecture

SDL School is a Laravel 13 + React 19 application for multi-district student administration and learning services. The deployment owns one database selected by `DB_*`; users, districts, settings, audit, queue, learning data, import registry and imported DBF tables all live in that database. There is no connection to the former Sena Care School database.

## User types and roles

| Role | Scope |
| --- | --- |
| `super_admin` | cross-district administration where the route supports it |
| `admin` | manage users, imports, branding and exam rooms in selected district |
| `teacher` | read assigned student groups and manage own learning content |
| `student` | access own profile, academic records and targeted learning content |

District scope is resolved by `ResolveDistrictContext`; role checks are enforced by `EnsureRole` and route middleware. Never infer district scope from an unvalidated request parameter.

## Main modules

- Authentication/profile/appearance and district branding
- Student directory and current-student academic endpoints
- Student statistics: aggregate information, registration statistics, new students, graduates, expected graduates and transfers
- Result reports: registrations, grade threshold, exam attendance, exam eligibility and exam attendance check
- Learning: assignments, resources, calendar activities with private images, schedules, lesson plans, scores and content writes
- Admin: users, student announcements, public-relations news, import status/safety, ZIP/DBF imports, exam rooms and branding
- Super admin: district registry for adding a new active district before assigning its administrators and importing its first ZIP/DBF batch
- Legacy compatibility redirects for old `.php` paths

## Business rules

### ZIP transfer of ITW data, web registrations and scores (2026-10-15)

- Admin/super-admin can download a transfer ZIP at `GET /api/v1/admin/imports/{batch}/export`, restricted to the middleware-selected district and a successful registered batch. Teachers/students cannot export. Export remains available when import writes are disabled; demo mode cannot download real archives.
- The endpoint accepts `format=sdl` (API default) or `format=itw`. **สำรอง SDL** preserves original DBF/FPT entries and adds versioned `sdl-transfer/manifest.json` plus five JSONL datasets: all web registrations, scorebooks, components, entries and score notes for every term in that district. Scores, zero/NULL values, component names/order/categories, weights, subject selections, transfer flags, student snapshots and notes are preserved. Existing transfer files are replaced on re-export with current web values; restoring the supplemental data requires the updated SDL importer.
- **ส่งออก ZIP (ITW)** additionally overwrites GRADE.DBF and updates/adds SUBJECT.DBF entries inside the exported ZIP. Stored source archives, extracted originals and live SQL data remain unchanged. Matching uses level + student-code suffix + normalized term + subject code; new grade records use full source STD_CODE and ITW `YY/semester`. Only selected registered/transferred courses are added/updated; deselection does not delete old ITW results. Scorebook scope/group must match the source student; duplicates, conflicting scorebooks, missing identities, unsupported fields/encodings and field overflow fail closed with actionable HTTP 422 messages.
- ITW coursework components map in web order to MIDTERM1–9, with 1–9 coursework components and one final component required. MIDTERM is set only when all configured coursework components have values; FINAL receives the final score and TOTAL is set only when both parts are complete. Ratios update SUBJECT.MIDTERM/FINAL and disable DEFMIDFIN when present; conflicting ratios for the same subject cannot be represented and are rejected. Fractional values that exceed the original field precision are rejected without rounding. Changed score rows have blank GRADE so ITW calculates grades; transfer/special-grade score overwrites are rejected. FINAL1/FINAL2, memo companions, binary timestamps, unrelated rows/fields, descriptors and original record positions remain unchanged. CDX files retain their definitions and must be REINDEXed in ITW/FoxPro after replacement; then run ITW grade calculation. `SDL_ITW_README.txt` in the ZIP explains these steps. Actual native ITW execution remains Not verified on this macOS host.
- Every score save now leaves a `learning_score_notes` row with nullable note as a save marker, including fully cleared score rows. This lets ITW export clear all score fields without treating an untouched learner as edited. Previously cleared rows with no remaining entry/note require a fresh save before export; their old edit intent cannot be reconstructed from existing data. No migration is required.
- The destination administrator selects an authorized district and the ITW batch's academic term. The importer checks fixed filenames, version, checksums, row counts, types and relationships before creating DBF tables. Restoring learning records and registering the new batch share one transaction; IDs are remapped and actor references use the importing user. Existing registration/scorebook scope collisions reject the entire import without overwriting records or replacing the old batch. Plain ITW ZIPs continue to work without restoring web data. No new schema is required; existing migrations must be current.
- The endpoint validates batch/history ownership, ZIP paths and symlinks, uses private/no-store headers and records `admin.import.exported` without student data in the audit payload. Temporary exports are removed after streaming with shutdown cleanup as fallback. Missing originals return an actionable 404. ZIPs remain limited to 90 MB/2,000 entries. Accounts/settings, manually configured exam rooms, assignments/submissions and score templates are outside this transfer format.

### Student homepage menus and report defaults (2026-10-15)

- Academic reports with subject/person toggles open in person view. Users can switch to subject view; API filters and permissions are unchanged.
- Admin/super-admin can manage student homepage menu buttons at `/admin/student-menu`: visibility, order, labels and descriptions are stored per district. The eight original buttons remain the default, with additional student modules available to enable. The student homepage reads visible buttons from the scoped system catalog; sidebar and top/bottom navigation remain independent.
- Built-in menu destinations/icons and allowed roles come only from the application catalog. Admins may also add up to 50 custom links: internal links select a student-accessible catalog page, while external links use validated absolute HTTP/HTTPS URLs and open in a new tab with `noopener noreferrer`. Custom links share ordering/visibility/text settings with built-in buttons and may be deleted. Unsafe or malformed saved links are ignored on read. A hidden homepage button does not revoke access to its feature. Teachers/students cannot edit settings and administrators cannot edit other districts. Existing deployments read default menus before migration; saving requires `districts.student_menu_preferences`; custom links need no additional migration.
- Student grade tables show course code, subject, credits, grade and term directly, without a details column/button/dialog. Staff grade-detail views remain available through their existing role-scoped routes.

### Registration workspace ITW status (2026-10-15)

- Registered/saved status appends `/ นว. ครบ` when earned credits plus actual selected-term ITW/web registrations cover both compulsory and elective requirements (`registration.is_credit_complete_after_registration`). The workspace credit projection merges both sources by subject code, excludes already-earned courses from additional credits, and classifies compulsory courses by the curriculum catalog. Potential graduation from an unselected future course plan alone does not trigger this suffix; it is a credit projection conditional on passing registered courses, not a confirmation of all graduation requirements.
- The staff registration list marks `ลงทะเบียนแล้ว` when scoped imported Grade records contain a nonempty subject code in the selected normalized academic term, including registrations awaiting grades. It counts distinct subject codes and exposes additive `registration.is_imported` and `registration.imported_count`; `is_saved` retains its web-save meaning. Imported registration status takes display precedence over saved web forms, and summary counts include either source.
- The status cell also shows `หน่วยกิตครบ` independently when the existing credit policy confirms both compulsory and elective earned-credit requirements. Current-term registrations alone do not award earned credits. No schema or imported-data writes are needed; district and teacher-group scope remain unchanged.

### Remedial grade labels (2026-10-09)

- Academic grade responses and imported-score rows expose additive `is_remedial`, sourced from `TYP_CODE = 7` on the selected ITW grade record. The staff grade-detail dialog and imported-score grade cell show a small `ซ่อม` label beside the original grade. Grade 1 or a mismatch between total and grade alone does not trigger the label; regular, transferred and unknown registration types are not inferred as remedial.
- Existing per-student/subject/normalized-term row selection remains unchanged; the label belongs to the chosen row, not another duplicate or another term. Scores, numeric grade, GPA, district/group permissions and source records remain unchanged. No schema migration or additional per-student query is introduced.
- The code-7 mapping is supported by a local historical DBF sample (grade 1 with high totals). The latest records shown in the user's screenshot were not available locally for direct verification; confirm the source registration type if they do not show a label after deployment.

### ITW imported-score audit (2026-10-09)

- Audit uses the actual imported final-exam value, never the grade label, to determine whether the final score is missing. NULL means missing; a real zero remains a recorded score.
- Missing final score skips numeric calculation/grade comparison. Grade `ข` is valid for that condition even if a stale total remains (for example total 86). It is reported as `correct` with one absence-rule check and displayed as `คำนวณตรงกัน`; this validates the absence rule rather than certifying other stored totals. Missing final scores with other non-exempt grades remain `not_checkable`. Valid absence is excluded from `calculation_status=incorrect`.
- A recorded final score with grade `ข` must be checked normally: assessments 14 + 14 + 8 + 8 + 8 = coursework 52, final 34, total 86 means expected numeric grade 4, so ITW grade `ข` is flagged for review. The audit does not change the source grade or infer actual exam attendance.
- Transfers and special grades `ม`, `มส`, `ผ`, `มผ`, `ร` remain exempt. Responses include an additive `reason` (`transferred`, `special_grade`, `missing_final_exam`, `incomplete_data`, or NULL), and the table/export use the same status formatter so a special grade is not mislabeled as a missing final score.
- For eligible rows, compare the sum of non-NULL assessment slots 1–9 with coursework when present; compare coursework + final with the stored total when present; compare grade using the stored total, falling back to coursework + final only when total is NULL. Missing inputs skip only the comparisons that require them. Existing score comparison tolerance is 0.01 after rounding to two decimal places.
- Numeric thresholds remain 80 → 4, 75 → 3.5, 70 → 3, 65 → 2.5, 60 → 2, 55 → 1.5, 50 → 1, below 50 → 0. The separate coursework-below-40 filter is a follow-up flag, not a numeric grading threshold.
- Scope remains teacher assigned groups / admin selected district / super admin authorized district context; no schema, import-table writes, or additional database queries were introduced. Existing imports made before the FoxPro NULL-reader correction still need reimport from the original ZIP to recover actual NULL values; the audit cannot reconstruct them from a stale numeric value alone.
- Imported-score audit messages use orange text (`text-orange-700`) only for grade mismatches (`grade`). Assessment-sum and coursework-plus-final total mismatches (`assessment_total`, `total_score`) remain red (`text-rose-800`). Color is applied per issue so a row with both kinds displays both colors. Valid absence uses the same green `คำนวณตรงกัน` display as other correct rows.

1. A non-super-admin user is limited to the active selected district and their role/group scope.
2. Student code is not assumed globally unique across district/level; ambiguous lookups fail closed.
3. Imported student reads use the latest successful batch belonging to the same district; no cross-district fallback.
4. Dynamic import-table identifiers must be resolved from a validated batch and identifier whitelist; bound parameters are required for values.
5. Student PII is masked by default and unmasked only for an allowed scope/resource.
6. Import creates and validates a new batch before replacing old district batches; writes are disabled by default.
7. Only `super_admin` can register a district. A new district becomes an explicit selectable scope, and its users/imports remain isolated by `district_id`.
8. Learning writes require teacher/admin/super-admin role and teacher ownership/district checks ยกเว้นสมุดคะแนนซึ่งครูผู้สอนร่วม/ครูผู้รับช่วงแก้ไขร่วมกันได้เมื่อรายวิชาและกลุ่มอยู่ในขอบเขตที่ครูได้รับมอบหมาย.
9. คะแนนใช้รายวิชาลงทะเบียนจากชุด import ล่าสุดใน district และจำกัดนักศึกษาตามกลุ่มที่ครูรับผิดชอบ; สมุดคะแนนเป็นของขอบเขตอำเภอ/ภาคเรียน/รายวิชา/ระดับ/กลุ่ม ครูที่เข้าถึงกลุ่มเดียวกันจึงบันทึกคะแนนร่วมกันได้โดยไม่ยึดบัญชีผู้สร้าง; การบันทึกของนักศึกษาแต่ละคนเป็นการแทนค่าทั้งชุด ช่องคะแนนที่เว้นว่างหรือถูกตัดออกจะลบ record คะแนนเดิมเพื่อไม่ให้คะแนนค้าง ส่วนหมายเหตุว่างเป็น NULL ในแถว marker การบันทึก เพื่อให้ส่งออกการล้างคะแนนทั้งแถวกลับ DBF ได้; ครูสร้างต้นแบบโครงสร้างคะแนนที่ใช้ร่วมกันภายในอำเภอได้ โดยกำหนดให้ใช้ได้กับทุกรายวิชาหรือเฉพาะรหัสวิชาที่อยู่ในขอบเขตของตน ครูทุกคนในอำเภอเลือกใช้ต้นแบบที่ตรงกับรายวิชาปัจจุบันได้ และต้นแบบแบบทุกรายวิชาสามารถสร้างสมุดคะแนนของทุกวิชาที่ครูเข้าถึงได้ในภาคเรียนเดียวด้วยคำสั่งครั้งเดียว โดยข้ามทุกวิชาที่มีสมุดคะแนนอยู่แล้วเพื่อไม่ทับคะแนนเดิม; ครูลบได้เฉพาะต้นแบบที่ตนสร้าง ส่วน admin/super_admin ลบได้ทุกต้นแบบใน district; ครูเลือกโครงสร้างคะแนนเก็บต่อสอบปลายภาคได้เฉพาะ 60:40, 70:30 หรือ 80:20 และนักศึกษาอ่านได้เฉพาะคะแนนของตนเอง สมุดคะแนนเดิมที่ยังไม่มีสัดส่วนยังอ่านได้โดยไม่เดาหรือเปลี่ยนคะแนนย้อนหลัง
   ตารางข้อมูลทั่วไปส่งออก XLSX เฉพาะแถวตามลำดับและหน้าที่แสดงอยู่ โดยคอลัมน์นักศึกษาที่ UI รวมชื่อกับรหัสหรือระดับกับกลุ่มจะกำหนด `ColumnMeta.exportFields` ให้รหัสนักศึกษา ชื่อ-สกุล ระดับชั้น ชื่อกลุ่ม และรหัสกลุ่มเป็นคนละคอลัมน์ ข้อมูลอื่นรวมถึงเลขประชาชนยังใช้ค่าที่แสดง/ปิดบังบนหน้าจอตามสิทธิ์เดิม ไม่เพิ่มการเรียก API หรือส่งข้อมูลนอกหน้า (ปรับ 2026-10-14) ส่วนสมุดคะแนนส่งออกนักศึกษาทั้งชุดที่ workspace โหลดตามรายวิชา/กลุ่ม พร้อมแผ่นโครงสร้างคะแนน ข้อความทุกค่าเขียนเป็น text เพื่อไม่ให้สูตรจากข้อมูลผู้ใช้ทำงาน
10. คลังสื่อแบบไฟล์เก็บใน private storage และต้องดาวน์โหลดผ่าน endpoint ที่ตรวจ district, กลุ่ม และระดับการศึกษา
11. Student login derives district scope from one unique citizen-ID match across current-term rosters in active districts; client-supplied district values are ignored and ambiguous matches fail closed. The login page presents student login first and selects it by default so first-time visitors can enter their citizen ID immediately.
12. Calendar activities, per-day schedules, external links and private images are visible only within the event district and `all`/assigned-group target; only teacher/admin/super-admin roles can create or change them, teacher writes remain creator/group scoped, and only admin/super-admin may choose the single district activity featured on the student dashboard.
13. Authenticated learning routes run an idempotent additive readiness check so a Git-only shared-hosting deploy can repair missing learning/audit tables or columns before the first read/write; normal deployments still run migrations.
14. งานที่มอบหมายเลือกได้เฉพาะรายวิชาลงทะเบียนในภาคเรียนปัจจุบันและขอบเขตกลุ่มของครู; ครูแนบลิงก์ PDF หรือรูปภาพ private storage เป็นเอกสารประกอบงานได้ นักศึกษาในกลุ่มจึงเห็นชื่อ คำชี้แจง และเอกสารก่อนส่งงาน; การส่งงานใช้ `student_code` จากชุดข้อมูลผู้เรียนปัจจุบัน รองรับลิงก์ PDF หรือรูปภาพหลายไฟล์ และครูเห็น/ตรวจได้เฉพาะงานที่ตนสร้างภายในอำเภอ
15. หน้าจัดการห้องสอบอ่านและเขียนได้เฉพาะภาคเรียนปัจจุบันที่ได้จากชุดข้อมูลนักศึกษาล่าสุดของอำเภอ; รายการย้อนหลังแก้ไขหรือลบผ่าน endpoint นี้ไม่ได้ และ UI จำแนกช่วงห้องสอบตามตำบล/ระดับชั้นจากนักศึกษาที่ช่วงนั้นครอบคลุม หากภาคเรียนปัจจุบันยังว่าง ผู้ดูแลนำค่าห้องจากตารางสอบของชุดนำเข้าปัจจุบันมาใช้ได้ โดยใช้ลำดับเดียวกับหน้าตารางสอบ (`GRADE.roomno` → ห้องใน `SCHEDULE` → `ห้อง 1`) และระบบป้องกันการนำเข้าซ้ำ
16. หน้าตารางสอบบนมือถือและ LINE in-app browser เปิดเอกสาร HTML แบบ standalone ผ่าน signed URL ในแท็บเดิม เพื่อไม่พึ่ง PDF blob, iframe หรือ popup ที่ browser ภายในแอปอาจบล็อก; สำหรับ role `student` ส่วนควบคุมซ่อนตัวกรองและตัวเลือกนักศึกษาทั้งหมด เหลือปุ่มเปิดตารางสอบ แต่ยังแสดงตารางสอบจากฐานข้อมูลด้านล่าง และบังคับใช้รหัสนักศึกษาจากบัญชีตนเองแม้ URL ระบุรหัสอื่น; URL ของหน้าเอกสารและ PDF ต้องรักษา deployment base path เช่น `/SDL_school` จาก `ApplicationBasePath`; การพิมพ์และดาวน์โหลด PDF ยังใช้ลิงก์ signed แยกกันและรักษา user/district/role scope เดิม
17. ผู้ดูแลสูงสุดแก้ชื่ออำเภอและรหัสสถานศึกษาที่แสดงบนเอกสารได้โดยไม่เปลี่ยน `districts.code` ซึ่งเป็นรหัสระบบ; หัวตารางสอบแสดงรหัสสถานศึกษาจากทะเบียนอำเภอ และ fallback ไปยังรหัสตัวเลขในชื่อตาราง GROUP ของชุด import ปัจจุบัน พร้อมชื่อครูประจำกลุ่มจาก `grp_advis` ที่ตรงกับกลุ่มนักศึกษา หากข้อมูลกลุ่มกำกวมระบบไม่เดาค่า
18. การสร้างตารางสอบแบบทั้งกลุ่มเรียนหรือทั้งระดับชั้นรวมผู้เรียนทุกสถานะที่อยู่ใน roster และขอบเขตสิทธิ์ปัจจุบัน ไม่จำกัดเฉพาะสถานะกำลังศึกษา; การส่งออกรายบุคคลและขอบเขต district/กลุ่มของผู้ใช้ยังตรวจตามเดิม
19. Student Data Integration API เป็น read-only namespace แยกสำหรับ backend ของเว็บไซต์อื่น ใช้ credential ที่เก็บเฉพาะ token hash และผูกอำเภอถาวร ไม่ใช้ session/Sanctum token ของผู้ดูแล; resource เป็น explicit allowlist และไม่ส่ง source payload ส่วนเลขบัตรประชาชนของนักศึกษา (แบบเต็มตามคำขอล่าสุด) วันเกิด ที่อยู่ โทรศัพท์ อีเมล ครอบครัว และ social profile ส่งเฉพาะ `/students/{student}/profile` endpoint อื่นยังคงข้อมูลขั้นต่ำและไม่เพิ่มเลขบัตรประชาชน การค้นหาไม่ใช้เลขบัตรประชาชน และ credential นี้ใช้กับ route ภายใน/admin อื่นไม่ได้
20. สถิตินักศึกษาลงทะเบียนนับนักศึกษาไม่ซ้ำที่มีรายการเกรด/ลงทะเบียนในภาคเรียนที่เลือกจาก batch ล่าสุดของอำเภอ แยกและกรองร่วมกันได้ตาม `grp_code`/ชื่อกลุ่ม (กลุ่มเรียน), `occtyp` (กลุ่มเป้าหมาย), `gender`, ระดับตาราง 1–3, `occp` (อาชีพ), `nation` (สัญชาติ) และ `age` (อายุ) พร้อมยอดรวมท้ายตาราง; กลุ่มเรียนที่ชื่อเดียวกันต้องรวมเป็นรายการเดียวข้ามระดับชั้น โดยใช้ชื่อกลุ่มเป็นค่ากรองหลัก; ครูเห็นเฉพาะกลุ่มที่ได้รับมอบหมาย และนักศึกษาไม่มีสิทธิ์เข้ารายงานนี้; การส่งออก Excel ใช้ข้อมูลตามภาคเรียนและตัวกรองเดียวกับหน้าจอ โดย endpoint สำหรับส่งออกอนุญาตเฉพาะ `teacher` และ `admin`
21. ผู้ดูแลอำเภอ (`admin`) สร้างและแก้ไขประกาศป๊อปอัปในขอบเขตอำเภอของบัญชีได้ โดยเปิดใช้งานได้ครั้งละหนึ่งรายการต่ออำเภอ; API อ่านประกาศถูกจำกัดไว้ที่ role `student` และคืนเฉพาะประกาศที่เปิดของอำเภอนักศึกษา ครู ผู้ดูแลอำเภอ และผู้ดูแลสูงสุดจะไม่เห็นป๊อปอัปบนหน้าเว็บของตน ลิงก์ปุ่มยอมรับเฉพาะ `http`/`https` และข้อความแสดงแบบ plain text
22. รายชื่อนักศึกษามีสิทธิ์สอบนับนักศึกษาไม่ซ้ำตามระดับและรหัสจากรายการลงทะเบียนของภาคเรียนที่เลือกใน batch สำเร็จล่าสุด โดยตัดสิทธิ์เฉพาะผู้ที่มีสถานะ `ม` หรือ `มส` อย่างน้อยหนึ่งรายการในภาคเรียนนั้น; คะแนนตัวเลขไม่ใช้ตัดสินสิทธิ์ สถิติรายกลุ่มรวมชื่อกลุ่มเดียวกันข้ามระดับและแสดงจำนวนประถมศึกษา มัธยมศึกษาตอนต้น มัธยมศึกษาตอนปลาย และยอดรวม; ครูเห็นเฉพาะกลุ่มที่ได้รับมอบหมาย ผู้ดูแลเห็นเฉพาะอำเภอที่เลือก และนักศึกษาไม่มีสิทธิ์เข้ารายงานนี้
23. เมนู `สถิติ` รวมเป็นหน้า `รายงานสถิติ` ที่ `/reports/overview` โดยรายงานเดิม 5 แบบที่มี API และวิธีนับยืนยันแล้ว ได้แก่ นักศึกษาเข้าใหม่ ลงทะเบียน จบการศึกษา คาดว่าจะจบ และนักศึกษาที่มีรายการเทียบโอน; รายงานลงทะเบียนจำแนกได้ 7 มิติจากข้อมูลต้นทาง (`level`, `group`, `gender`, `age`, `occupation`, `target_group`, `nationality`) ส่วนรายงานรายชื่อนักศึกษาใช้ระดับชั้น/กลุ่มเรียน/เพศ และเลือกกรองกลุ่มเรียนก่อนประมวลผลได้; เฉพาะรายงานคาดว่าจะจบเพิ่มมิติและคอลัมน์สถานะ N-Net/E-Exam สองค่า คือ `สอบแล้ว` เมื่อพบภาคเรียนสอบที่ normalize ได้ คะแนนสาระ/วิชาสอบมากกว่า 0 หรือสถานะสอบสำเร็จจากต้นทาง และ `มีสิทธิ์สอบ` เมื่อยังไม่พบประวัติดังกล่าว รายงานอื่นต้องไม่แสดงหรือส่งออกสถานะนี้; รูปแบบแกนตั้งและแกนนอนจัดเก็บแยกตามผู้ใช้ อำเภอ และรายงานใน `statistics_report_preferences` จึงคงค่าเมื่อเปิดใช้ครั้งถัดไป และการเพิ่ม/ลบด้านหนึ่งไม่กระทบอีกด้าน; ตาราง/ไฟล์ส่งออกสรุปยอดผู้เรียนไม่ซ้ำ โดยรายการเทียบโอนหลายวิชาของคนเดียวกันนับเป็นนักศึกษาหนึ่งคนต่อจุดตัด; ทุก query เลือก batch สำเร็จล่าสุดด้วย `district_id` และค้นหาชุดตารางจากชื่อ batch ที่ตรวจสอบแล้ว จึงใช้รูปแบบเดียวกันกับเสนา ไพศาลี และทะเบียนอำเภอที่เพิ่มภายหลัง; หน้านี้ประมวลผลเฉพาะระดับสถานศึกษา/อำเภอและครั้งละหนึ่งภาคเรียนจนกว่าจะมี API รวมข้ามอำเภอ/ช่วงเวลา ห้ามนำข้อมูลรายงานอื่นมาสวมแทนสถานะที่ต้นทางยังแยกไม่ได้
24. การเช็คชื่อเข้าสอบบันทึกแยกตามอำเภอ ภาคเรียน ระดับ และรหัสนักศึกษา โดย roster ใช้นักศึกษาที่มีสิทธิ์สอบจากรายการลงทะเบียนล่าสุด; มุมมองรายวิชาบันทึกแยกวิชา ส่วนมุมมองรายคนแสดงรายชื่อนักศึกษาทั้งหมดและบันทึกสถานะมา/ไม่มาแบบภาพรวมโดยไม่แสดงรายวิชา ครูบันทึกได้เฉพาะกลุ่มที่ได้รับมอบหมาย และผู้ดูแลบันทึกได้เฉพาะอำเภอที่เลือก; นักศึกษาเปิดดูได้เฉพาะรายการรายวิชาและสถานะเข้าสอบของรหัสนักศึกษาที่ผูกกับบัญชีตนเอง โดยไม่มีสิทธิ์แก้ไขหรือติ๊กสถานะ; checkbox ที่ผู้มีสิทธิ์แก้ไขเลือกหมายถึงมาสอบ รายการที่ไม่เลือกหมายถึงขาดสอบ ระบบแสดงจำนวนมาสอบ ขาดสอบ และร้อยละ พร้อมบันทึก audit log ทุกครั้งที่มีการแก้ไข
25. Portal ของ role `student` ใช้ navigation เฉพาะนักศึกษาโดยไม่แสดง sidebar ถาวรบน desktop และมี bottom navigation บนโทรศัพท์ 5 รายการ ได้แก่ หน้าแรก ข้อมูลส่วนตัว ผลการเรียน กพช. และตารางสอบ; หน้าแรกแสดงข่าวประชาสัมพันธ์ล่าสุดเป็นเนื้อหาแรกแทนอัปเดตกิจกรรมปฏิทิน และไม่แสดงการ์ด hero ภาคเรียน เมนูบนโทรศัพท์ใช้ไอคอนวงกลมแยกสีตามประเภทงาน ส่วนเมนูอื่นยังเข้าถึงได้จาก drawer เมนูทั้งหมด เส้นทางทุกหน้าคงใช้ session, district scope และ student self-scope เดิมโดยไม่มีการขยายสิทธิ์หรือเปลี่ยน API contract
26. เวลาเริ่มและเวลาสิ้นสุดของกิจกรรมปฏิทินเป็นข้อความบังคับที่พิมพ์ระบุได้อิสระไม่เกิน 80 ตัวอักษรในแต่ละวัน; เมื่อทั้งสองค่าเป็นเวลา `HH:mm` ระบบยังตรวจว่าเวลาสิ้นสุดอยู่หลังเวลาเริ่มและใช้เวลาจริงสำหรับเรียงรายการ แต่เมื่อเป็นคำอธิบาย เช่น `ช่วงเช้า` หรือ `หลังเลิกเรียน` ระบบเก็บข้อความไว้ใน `daily_schedule` และใช้ต้นวัน/ท้ายวันเป็น timestamp ภายในเพื่อคงการเรียงตามวันที่โดยไม่เปลี่ยน schema
27. ข่าวประชาสัมพันธ์เป็นข้อมูลแยกจากประกาศป๊อปอัป ผู้ดูแลอำเภอและผู้ดูแลสูงสุดที่เลือกอำเภอแล้วสร้าง แก้ไข เผยแพร่ หยุดเผยแพร่ และลบได้ภายใน district scope; ข่าวหนึ่งรายการมีหัวข้อ คำอธิบาย plain text รูป private แบบ optional และสถานะเผยแพร่ได้หลายรายการพร้อมกัน นักศึกษาอ่านได้เฉพาะข่าวที่เผยแพร่ของอำเภอตนเองและรูปต้องผ่าน endpoint ที่ตรวจ role/district ทุกครั้ง
28. รายงานสถิติเกรด 2 ขึ้นไปรองรับตัวกรองประเภทวิชา `compulsory`/`elective` ทั้งมุมมองรายวิชาและรายคน โดยคำนวณจำนวนผู้เรียน รายการผลการเรียน และอัตราผ่านใหม่จากรายการที่ผ่านตัวกรอง พร้อมคงภาคเรียน ระดับ กลุ่มเรียน สิทธิ์ครู และ district scope เดิม ในตารางมุมมองรายวิชาให้แสดงจำนวนผู้ลงทะเบียน จำนวนผู้ได้เกรด 2 ขึ้นไป และร้อยละเป็นคนละคอลัมน์ เมื่อเปิดรายชื่อนักศึกษาของรายวิชาให้แสดงเกรดจริงและสถานะว่าเกรดถึงเกณฑ์ 2 หรือไม่เพื่อให้ตรวจสอบยอดรวมย้อนกลับได้
29. การลงทะเบียนเรียนจำกัดหน่วยกิตภาคเรียนปกติ/ภาคเรียนสุดท้ายตามระดับเป็น 14/17 หน่วยกิตสำหรับประถมศึกษา, 17/20 สำหรับมัธยมศึกษาตอนต้น และ 23/26 สำหรับมัธยมศึกษาตอนปลาย โดยให้สิทธิ์เพดานภาคเรียนสุดท้ายเฉพาะนักศึกษาสถานะกำลังศึกษาที่หน่วยกิตคาดการณ์ของทั้งวิชาบังคับและวิชาเลือกครบเกณฑ์แยกกัน ระบบแสดง `*` หลังชื่อผู้มีโอกาสจบ แจ้งเตือนและปิดการบันทึกเมื่อเกินเพดาน และ API ต้องตรวจซ้ำด้วยข้อมูลหลักสูตรฝั่ง server; วิชาเทียบโอนใช้คาดการณ์จบแต่ไม่นับเป็นภาระหน่วยกิตของภาคเรียนนั้น หน้าลงทะเบียนแสดงยอดที่เลือกแบบทันทีโดยแยกวิชาบังคับ วิชาเลือก และยอดรวมจากรหัสวิชาที่สมบูรณ์แบบไม่ซ้ำ พร้อมตรึงแถบสรุป/บันทึกไว้ด้านล่างของหน้าจอขณะแก้ไข ส่วนประวัติวิชาเลือกที่ผ่าน/เทียบโอนอยู่ถัดจากรายการวิชาที่เลือกเพื่อไม่ปะปนกับภาระหน่วยกิตเทอมปัจจุบัน ผู้ดูแลและครูใช้หน้าสมุดคะแนนเดียวกันเพื่อดูคะแนนเก็บ/ปลายภาคตาม district และกลุ่มที่ได้รับสิทธิ์
30. รายละเอียดผู้จบหลักสูตรส่งระดับการศึกษาร่วมกับรหัสนักศึกษาเพื่อค้นประวัติจากตารางนักศึกษาของ batch ล่าสุด แม้ผู้จบไม่อยู่ใน roster ภาคเรียนปัจจุบัน และเปิดดูรายวิชาพร้อมผลการเรียนทุกภาคเรียนโดยคง district/กลุ่มของผู้ใช้; เมนูคะแนนมีตัวตรวจแบบ read-only สำหรับเทียบผลรวมคะแนนย่อย 1-9 กับคะแนนกลางภาค เทียบกลางภาคบวกปลายภาคกับคะแนนรวม และเทียบคะแนนรวมกับเกรดตัวเลข โดยข้ามข้อมูลไม่ครบ เกรดพิเศษ และวิชาเทียบโอน ระบบรายงานสิ่งที่ควรตรวจใน ITW แต่ไม่แก้ข้อมูลนำเข้า ตัวกรองคะแนนนำเข้าคงค่าทุกเงื่อนไขไว้เมื่อเปลี่ยนตัวกรองรายการอื่น และล้างทั้งหมดเป็นทุกภาคเรียน/ทุกระดับ/ทุกกลุ่ม/ทุกรายวิชาได้ด้วยคำสั่งเดียว
31. ตัวเลือกกลุ่มเรียนในเมนูลงทะเบียนเรียนและคะแนนใช้ชื่อกลุ่มเป็นค่าหลัก ตัดชื่อซ้ำที่เกิดจากรหัส ITW แยกตามระดับ และจำกัดตัวเลือกตามระดับการศึกษาที่เลือก โดย API ยังคงรับทั้งชื่อและรหัสกลุ่มเพื่อรองรับ client เดิม
32. ตัวกรองของหน้ารายการและรายงานต้องคงค่าของเงื่อนไขอิสระอื่นไว้เมื่อผู้ใช้เปลี่ยนตัวกรองหนึ่งรายการ รวมถึงคงตัวเลือกที่เลือกไว้ให้แสดงได้ระหว่างโหลดชุดตัวเลือกใหม่ และมีคำสั่งล้างตัวกรองที่เกี่ยวข้องในครั้งเดียว; หน้าที่ใช้ตัวเลือกแบบขึ้นต่อกันเพื่อบันทึกข้อมูลจริง เช่น สมุดคะแนนและเช็คชื่อเข้าสอบ ยังคงล้างวิชา/กลุ่มที่อาจไม่อยู่ในภาคเรียนหรือระดับใหม่เพื่อป้องกันการบันทึกผิดชุดข้อมูล
33. การนำเข้า Visual FoxPro DBF ต้องอ่าน flag ของคอลัมน์และ `_NullFlags` ก่อนอ่านค่าจริง เพราะช่องที่เป็น `.NULL.` อาจยังมีตัวเลขเก่าค้างอยู่ใน byte ของระเบียน ช่องที่ถูกทำเครื่องหมาย NULL ต้องนำเข้าเป็น SQL NULL โดยคงคะแนนศูนย์จริงและค่าที่ไม่เป็น NULL ตามต้นทาง ไม่คำนวณหรือแก้คะแนนรวม/เกรดเอง; สรุปนำเข้าใหม่ระบุ `dbf_null_handling = foxpro_bitmap_v1` และชุดที่นำเข้าด้วยตัวอ่านเดิมต้องนำเข้า ZIP ใหม่หลัง deploy เพื่อแก้ค่าค้าง
34. ตารางคะแนนนำเข้าแสดงคะแนนกลางภาคตัวเลขที่ต่ำกว่า 40 เป็นสีแดง รวมคะแนนศูนย์จริง แต่ไม่เตือนช่องว่าง/NULL และคะแนนตั้งแต่ 40 ขึ้นไป; เป็นการแสดงผลเท่านั้น ไม่เปลี่ยนคะแนน เกรด การตรวจคำนวณ สิทธิ์ หรือค่าที่ส่งออก และใช้สีเตือนที่รองรับธีมสว่าง/มืดพร้อมข้อความสำหรับโปรแกรมอ่านหน้าจอ

## Request/data flow

```text
Request → route → Sanctum/auth + active + district/role middleware
        → controller → validation → domain service/repository
        → Eloquent/query builder on the system default database
        → resource/JSON/PDF → response
```

## Authentication and authorization

- Login is handled by `Auth\LoginController`; API access uses Sanctum.
- `EnsureActiveUser`, `EnsureRole`, `ResolveDistrictContext` and `SecurityHeaders` are registered in `bootstrap/app.php`.
- Protected routes are defined in `routes/api.php`; admin writes are restricted to `admin,super_admin`, learning writes to `teacher,admin,super_admin`, and super-admin branding routes to `super_admin`.
- POST/PATCH/PUT/DELETE paths use Laravel validation/authentication and audit where applicable. Upload/import paths must retain size/type/path validation.
- Staff login checks the local `users` table. Student login verifies a citizen ID against current-term rows in the latest imported tables across active districts, derives the matching district, then provisions/refreshes an internal session account without persisting the citizen ID in `users`. Student code remains an internal link to academic data and is not a login input.
- User administration reads and writes `users` in the default database and records audit events there; it has no shadow-user or external-database sync.

## Important routes/controllers/services

- `/api/v1/portal` → `Api\PortalController`
- `/api/v1/students*` and `/api/v1/reports/*` → `Api\Students\*`
- `/api/v1/integrations/student-data/students*` → `Api\Integrations\StudentDataController` ผ่าน district-scoped Student API client
- `/api/v1/learning/*` → `Api\Learning\*`
- `/api/v1/admin/*` → `Api\Admin\*`
- Student source → `StudentRepository`, `DemoStudentRepository` or imported-DBF repository
- Learning/import → services under `App\Services\Legacy`; the namespace is historical and does not represent a separate database connection
- PDF → `ExamScheduleExportService`/mPDF

## Data and external services

- DBF-derived tables are created in the default database. `config/system_data.php` contains feature flags and import paths only; it cannot select another database connection.
- ZIP extraction uses `ZipArchive`; DBF parsing uses `VisualFoxProDbfReader`.
- Staff users, districts, student records, learning data, imports and reports are read from databases/files owned by this deployment. Browser calls under `/api/v1` are same-application endpoints, not third-party APIs.
- Thai administrative names are resolved from the bundled `resources/data/thai_administrative_areas.csv` snapshot. `ThaiAdministrativeAreaLookup` performs no network request.
- `AppServiceProvider` blocks unreviewed outbound calls made through Laravel's HTTP client. No third-party production data API is used.

## Current status

- Laravel application, routes, migrations, models/services and tests were audited.
- Performance fixes are recorded in [`PERFORMANCE.md`](PERFORMANCE.md).
- Real MySQL EXPLAIN and production response time are `Not verified`.

## Known issues and next tasks

- Student directory performs filtering/sorting/pagination after loading the active roster and aggregates; measure realistic data before redesigning its API.
- Imported DBF reporting needs additional fixture-backed integration tests.
- Review Pint findings in the existing files and run live query plans before adding indexes.

## Do not change without checking

- Import batch selection, district scope, PII masking, role middleware and API response fields
- `2026_08_07_000014_fix_import_and_exam_room_schema.php` and any dynamic import table naming
- Default database connection and import write flags
- Student academic-term normalization and grade selection rules
- Frontend response shapes and compatibility redirect routes

### Imported-score filters and district navigation (2026-10-10)

- Imported-score filters use three columns/two rows on desktop, two columns on tablets, and one column on phones. Group and subject selectors search existing labels/codes and submit only selected values; current server filtering, pagination, audit rules, and teacher/district scope remain unchanged.
- The score table has an independently scrolling, height-limited region, sticky column headings, one sticky student-name column (160px on phones / 240px on tablets and desktop), alternating row backgrounds, and buttons to jump to student details, assessment scores, or audit results. XLSX output keeps its existing values and scope.
- Admin/super-admin can manage district navigation at `/admin/navigation`: add/rename/remove empty categories, reorder categories/items, and move existing menu items between categories. Sidebar categories expand/collapse. Original server-defined roles/routes stay authoritative; customization never grants access. A nullable `districts.navigation_preferences` JSON column stores the layout; deployment requires the additive migration before saving.
- Verification used synthetic score responses and an isolated temporary SQLite database, with browser viewport checks at 390px, 820px and 1440px; physical iPad/iOS Safari and production MySQL timings remain Not verified.

### Learner registration view and reusable electives (2026-10-12)

- The registration menu now includes students. Students use a read-only `/api/v1/learning/registration/me` projection bound to their authenticated student code and district. It returns selected/ transferred course metadata, term options and identity labels only; staff notes/contact information are omitted. Staff workspace and write routes retain their existing roles and scopes.
- The learner defaults to the latest of their saved registration terms and current imported term; learners can select another term. Compulsory subjects remain above elective subjects; only the elective course list uses two columns, stacked on small screens. Imported compulsory catalog codes are excluded from the elective list to avoid showing the same course in both columns when source type labels conflict.
- After saving a registration, entered elective codes, names and credits are offered for reuse for other learners/terms in the same district and education level. Metadata is derived from existing saved registrations, with the most recently updated definition winning by code. Student selection flags and notes are never copied. Unsaved edits are not remembered; removing a course from every saved registration removes that custom suggestion.
- Staff compulsory subjects retain the original full-width table. Electives appear below it as a two-column grid of course fields (one column on small screens).

- The saved/recommended elective quick-add selector also uses two equal-width columns on desktop, with a wrapped course title and its status on a separate line; mobile uses one column.

### Pending registration results (2026-10-12)

- Course-registration status identifies absence only from an explicit source grade `ข`/`ขาดสอบ`. A blank, NULL or `-` result with `examAttended=false` means pending, not absence; the imported attendance flag also represents missing grades. It is not evidence that an exam already happened.
- Selected-term blank imported grades and saved selected courses without an imported result display pending for that term, ahead of older failed/absent attempts and other-term pending records. Existing prior-pass/transfer warnings retain their precedence. Explicit selected-term `ข` and `0` results remain absent/failed; another term's pending registration cannot replace them. No source scores, grades, registration selections or district/group permissions are rewritten.

- Choosing a saved/recommended elective fills its name, code and credits and shows them as text in the selected-course card. Existing registration courses behave the same. Only new custom courses open input fields by default; an explicit edit action enables changes to known metadata. Registration/transfer checkboxes and remarks remain available. Selected suggestions show a checkmark and “อยู่ในรายการแล้ว”.

### Unified elective selection table (2026-10-12)

- Staff elective selection now uses one table below compulsory subjects, with course name, code, credits, registration/transfer checkboxes and remarks. Saved rows and district/level recommendations merge by trimmed code; saved selections win and new recommendations start unchecked. The earlier quick-add chips and selected-course cards are replaced by this table. Known metadata stays text unless explicitly edited; custom courses can still be added.
- Save excludes untouched, unchecked recommendations so they do not appear in the registration PDF. Previously saved rows and custom courses retain their original save semantics; selected, transferred or annotated recommendations are saved. Editing a course code refreshes/clears its status. Existing role/district access and credit rules are unchanged.

### Export file icons (2026-10-14)

- Excel export/import file controls use `ExcelFileIcon` (green); PDF generate/download controls use `PdfFileIcon` (red), with fixed document colors independent of district theme. Standalone print pages use the matching Blade PDF icon. Generic browser print controls remain printer icons.
- Resource responses add only allowlisted `raw.file_extension` (`pdf`, `xls`, `xlsx`, or empty) from the already-selected stored path so file download buttons can identify the file type without exposing storage paths or filenames.

### Minimal portal appearance (2026-10-14)

- Staff navigation uses a white surface in light mode, a teal active menu, readable section labels and 44px controls. Its 280px desktop width matches the content offset; mobile and student drawers retain their existing visibility, inert state and role-filtered catalog. Dark mode uses dark surface tokens. Selected accent colors continue to apply to content controls; appearance settings explain that the main menu keeps the teal brand color.
- Shared page headers, panels, summary cards and tables use lighter borders and smaller shadows. Summary cards retain actual API values, with a circular icon beside their label, and no decorative stripes, orbs or hover movement. Student navigation routes and district/group permissions are unchanged.
- Enabled table checkboxes show a light green check on mouse hover and a solid green check when selected. The same feedback applies to the exam-order select-all control. Disabled table checkboxes use the default cursor.
- The student directory displays student code, name, education level and learning group in separate columns. Group code, masked citizen ID and birth date remain available, and XLSX export retains seven separate data fields in the displayed row order. Small screens use cards; table action controls wrap and remain at least 44px tall. Filters, sorting, pagination, profile links and exam-schedule actions keep their existing behavior.
- Theme button selectors follow MUI 9's separate variant/color classes so outlined and text buttons stay readable in dark mode. Avatar initials use the selected primary palette's contrast text. Excel/PDF document icons retain their fixed green/red colors and the prominent registration back button retains its handler and confirmation behavior. No API, schema or source-data changes are introduced.
- The compact refinement adds a decorative SVG school illustration to student headers, pastel summary icons with units and a subtle icon watermark, mint table headers, tinted status pills, and expandable filter controls with an active-condition count. Collapsing filters preserves their values and query scope. Student-directory GPAX uses the existing aggregate, not a new query or a fabricated metric.
- Outlined MUI fields include their padding within the control height (44px at normal/comfortable settings); compact density and larger text remain supported. Desktop table headers/rows are approximately 45/53px. Summary cards use one column on narrow phones, two on tablets, and their configured three/four columns from 1280px. Grid breakpoints live in CSS to avoid MUI's reordering of mixed custom/responsive media rules.
- Staff grade, activity and moral directories use the same separate code/name/level/group columns and mobile cards. Education labels use short forms on screen with full labels in tooltips and XLSX fields. Detail buttons retain their existing dialogs and permissions. No unsupported assessment averages or completion percentages are introduced.
- Directory and report filters use `FilterGrid` container queries based on their available panel width: three fields share one row from 600px, four from 760px. Narrow layouts stack or form balanced pairs. Container containment applies only to the filter wrapper, so unrelated fixed dialogs retain their positioning; toggling filters preserves their state.
- Sidebar typography uses self-hosted Prompt Thai/Latin weights 400–700 via `@fontsource/prompt`, with its OFL notice in `public/fonts/prompt-OFL.txt`. The rest of the portal retains Noto Sans Thai. Duotone navigation icons use subtle semantic-color tiles with white active-state icons and lighter dark-mode colors.
- Staff home summaries reuse the shared `StatTile`, with the full education-level breakdown in a separate compact row so it cannot stretch all summary cards. The district overview hero uses a compact introduction and district/term/viewed-date chips; a configured branding image remains as a thumbnail, with the school illustration as fallback. Student-home content, scope queries, totals, level counts and role permissions are unchanged.


### Current score workflow (2026-10-15; supersedes read-only score-grid and separate scorebook UI notes)

The scores page now edits the imported ITW grade rows directly: assessment 1–9, midterm and final; total is computed and grade is left for ITW recalculation. The separate internal scorebook tab/editor has been removed; historical book data is retained as backup. Teachers are limited to assigned groups, admins to their selected district, and students read their own latest imported marks. Writes validate source DBF precision/width and identity, enforce stale-state checks, and record audit plus durable export edits atomically. Both SDL and ITW ZIPs contain the edited GRADE.DBF. Original server ZIPs remain untouched; users must copy exported files to ITW, rebuild indexes and calculate grades there. Migration 000034 is required before writes; no live migration was run during development.


### Score entry autosave and completion (2026-10-15)

Staff open the score-entry button to edit every eligible unfinished row on the current filtered page. Changes autosave after 650 ms or cell blur; finishing flushes all saves before recording completion. Completion persists per district/batch/level/student/subject/normalized term/remedial identity and excludes those rows from future bulk entry after reload. Completed rows can still be reopened individually. Transfers/special grades and role/group boundaries remain protected. Keyboard navigation, row save/error indicators, compact column views and a sticky finish action support rapid entry. Untouched scores and grades remain unchanged when finishing. A new import starts its own completion state; completion metadata is not an ITW grade or portable dataset.


### Compact score controls (2026-10-15)

The entry action uses an explicit filled primary style and remains visible with an explanation when permissions/schema readiness or completed rows prevent bulk entry. The three horizontal-scroll shortcut buttons have been removed. Completion status and finish action now use a compact fixed toolbar below the app header, following the viewport on desktop/mobile rather than occupying a full-width footer. Individual edit controls use a compact icon/text action alongside a shorter completion badge. Existing completion locks, autosave, keyboard navigation and access scope remain unchanged; no migration or score-data writes are introduced. Verified with frontend tests, TypeScript/build and isolated demo browser mocks including toolbar position after scrolling and compact edit sizes.

### Student directory academic-term selection (2026-10-19)

- Staff `/students` selects the latest normalized academic term from the selected district's active successful import by default. Users can select older terms found in that same batch; terms sort by year then semester (newest first). Clearing filters returns to the current term.
- The directory API returns additive `meta.current_term` and `meta.selected_term`; term options remain available when a search or selected term returns no rows. Search, group/level filters, pagination, summaries and current-page Excel export use the selected roster. Teacher group and selected district permissions remain enforced. Integration API and other roster consumers retain their existing defaults.
- Historical membership requires a Grade registration in that term. The existing two-most-recent-students inclusion applies only to the current term. Personal details, groups and cumulative GPAX remain values from the active import, not historical snapshots; no old batch is activated and no source rows/schema are changed.

Verification: PHP suite passed 446/447 tests (one existing skip); frontend suite passed 57/57. TypeScript and production build passed. Browser checks with synthetic API data confirmed current-term default, historical selection, reset, historical XLSX contents and 390px layout without horizontal overflow. Changed PHP files pass Pint; repository-wide Pint reports seven pre-existing unrelated formatting failures. No production database changes or live MySQL benchmark performed.

### Student profile navigation (2026-10-19)

- The staff student-detail page has four keyboard-accessible tabs: personal information (default), addresses/contact, family, and prior education. Tabs scroll within their own navigation on mobile, retain the existing social-profile editor and use shared theme colors. Missing values are explicitly empty; zero income/counts remain zero. Current address no longer silently falls back to registered address.
- The authorized single-student detail API receives additive `data.profile.personal`, `family` and `prior_education` fields. `StudentProfileRepository` is an optional capability; roster loading, pagination and standard external integration resources do not hydrate or expose this profile. As of 2026-11-07, the dedicated external `/students/{student}/profile` endpoint also projects these details and the canonical student citizen ID according to the revised user request, as documented above. District and teacher-group access are checked before reading and again during resource serialization. Responses remain private/no-store.
- Field mapping was verified from local STUDENT.DBF descriptors only, without reading student records: FA_*/MO_*/PA_* identify family, BROTHER/STUDYBRO counts, S_GRAD/S_YEAR/S_SCHOOL/S_PROVINCE prior education. Existing RegistrationStatistics dictionaries label nationality, occupation and target-group codes. Profile dictionaries and the manual-verified labels described below now replace the original code-only display; unresolved meanings are not guessed. Missing source columns yield null. No migration or source-data write is required.

Verification: PHP suite 450 tests, 449 passed and one existing skip; frontend 57/57 passed; TypeScript, production build and changed-file Pint passed. Browser checks used synthetic API responses on an isolated server for all tabs, keyboard selection, default reset, literal HTML text escaping, zero/missing values, 390px layout and light/dark appearances. Local source DBF descriptors were inspected without reading student records. No production rows, imports or schema were modified; live data population and MySQL query timings remain Not verified.

### ITW profile reference labels (2026-10-19)

- Student profile code categories display descriptive labels only. New additive labels include religion, parents marital status, father/mother status and prior qualification. Raw code fields remain internal API compatibility values. Empty values remain missing; unresolved codes display a neutral unresolved-description message without showing the code.
- MARRYSTAT is the marital status of the parents (not the student); move its presentation to Family. The ITW51 2.0 manual figure 5.4 confirms value 1 and individual parent status 01 as living together. Other unverified status codes remain unresolved. Religion defaults come from manual figure 3.27, not another agency's code system.
- Actual dictionary DBFs in the authorized active batch override defaults: religion, nation, occupat, occtyp and level-specific s_grade. No new imports/migrations required. Reference files are resolved beside a unique source STUDENT.DBF under the configured memo root; shared dictionaries may use the same school's root or 0/ folder. s_grade never falls back to a different level. Missing/ambiguous/corrupt dictionaries do not cause guessed qualification names.
- Evidence, source pages and limitations: `laravel-app/docs/itw-profile-codebooks.md`.

Verification: PHP 456 tests (455 passed, one existing skip), frontend 57/57, TypeScript, production build and changed-file Pint passed. Tests cover manual mappings, leading-zero normalization, supplied dictionary overrides, different qualification meanings by level, ambiguous sources, conflicting rows, corrupt files, symlink boundaries and unknown-code text. Browser checks with synthetic API responses confirmed religion/family/qualification descriptions and removal of code-only category labels. Existing local reference DBFs were read without touching student records. Production SQL data and schema were not changed.

### Descriptive student data follow-up (2026-10-19)

The directory and student-detail frontend now use the direct API helper and remove their unused embedded student examples (the old helper already forwarded to the API, so no server data-source setting changes). Profile categories continue to render descriptions rather than raw category codes. Prior-school province adds `province_label`: a two-digit code resolves through the bundled administrative reference, human-readable source names are preserved, and unknown numeric values use the unresolved-description message. Source dictionary NAME values containing only digits are rejected as non-descriptions. Student and group identifiers remain identifiers. No migration or production-data change.

Follow-up verification: PHP 457 tests (456 passed, one existing skip), frontend 57/57, TypeScript, production build and changed-file Pint passed. Province tests cover valid codes, invalid codes, source text preservation and API output; codebook tests reject numeric-only descriptions. No live student data or schema was modified.

### Student profile navigation and Thai dates (2026-10-19)

Profile navigation uses four visible action cards: active category has the district/user accent fill and check indicator; inactive categories have a border and directional icon. Desktop shows four columns, narrower screens show two columns so all categories remain visible. Existing MUI tab semantics, keyboard navigation, selected state and linked panels remain in place. No data-source, role or district behavior changes.

Birth date in the directory (including current-page Excel export), profile birth date, application date and last-updated date now use Thai abbreviated month names and Buddhist years. The frontend formatter handles existing Buddhist-year slash dates, Gregorian ISO/calendar dates and Thai numerals without timezone shifts or double year conversion. Empty/impossible dates stay missing. Source API dates and age calculations are unchanged.

UI/date verification: frontend 60/60 tests passed, TypeScript and production build passed; PHP suite unchanged at 457 tests (456 passed, one existing skip). Browser checks used synthetic API responses for desktop and 390px mobile, four visible categories, keyboard selection, active/focus states, light/dark themes and the requested Thai birth-date display. Source data, permissions and schema were not modified.

### SENA Care teacher integration (2026-10-19)

Dedicated Student Data API clients may opt in with `--sena-care` to `sena-care:teachers` and `sena-care:authenticate`; ordinary student-data tokens cannot read staff or verify staff credentials. The existing fixed-district server-to-server boundary exposes active teacher identities, latest successful imported group catalog (including empty groups), and password verification via Laravel Hash. Only role `teacher` in the token district can authenticate, and disabled users are rejected. No source session is created and no password/hash is exported. Generic failed authentication, per-identifier/district and per-IP throttling, and private/no-store responses protect this boundary. Receiving apps must check source credentials on every external teacher login and fail closed on source errors.

### Explicit non-expiring integration credentials (2026-10-19)

Student Data API clients may now have NULL `expires_at` when explicitly issued with `--no-expiry`. Authentication accepts a NULL expiry or a future timestamp, and always rejects revoked clients. An expiry at the current instant is expired. Default issuance remains 90 days (bounded option 1–365 days); combining a non-expiring flag with an explicit duration is rejected. Permanent SENA Care clients retain both teacher listing and original-password verification abilities, district/owner checks, and rate limits. Existing credentials and password storage are unchanged; making a previously issued credential permanent remains an explicit deployment operation.

## Reusable classroom lessons and content order (2026-11-15)

Staff can drag online content by its handle, or use accessible up/down/first controls. Saved order is shared with students and retained across pagination. Ordering does not change questions, issued work, attempts or grades. Writes retain district, teacher ownership and current registration checks; legacy groups/audience snapshots have independent ordering.

The staff-only lesson library stores independent chapter snapshots including online content/questions/images, file worksheets and resources. Historical sources remain available even when their course is absent from current registrations. Restoring requires an authorized current destination course/level/group and creates a draft chapter with fresh media copies and image IDs. Student submissions, answers, grades, issued tasks and deadlines are not copied. Teachers see their own templates; administrators remain within the selected district.

The gallery requests catalog-only data; chapter lists request summaries, with full activity content/answers loaded on explicit selection. Existing API clients retain the previous default response behavior.

## Classroom ordering confirmation (2026-11-15)

Drag/up/down/first actions now preview local pending moves without writes. Finish ordering submits one bounded batch to POST /api/v1/learning/classroom/activities/order. All moves retain the existing access checks and run in one transaction; an invalid move rolls back the entire batch. Failure preserves the preview for retry. Cancel discards it; navigation/unload guards protect unsaved moves. Existing single-move endpoint remains compatible. No new migration is required.

## Legacy classroom content deletion (2026-11-15)

The virtual legacy chapter now exposes a staff delete action with explicit confirmation. POST /api/v1/learning/classroom/units/legacy/delete accepts the current subject_code/education_level and rechecks district, current registrations, teacher ownership and groups. Only eligible unbound course content is deleted; shared generic media, other teachers/groups/terms/courses and real chapters remain intact. Any issued-work reference or student submission blocks the entire transaction. Library snapshots and student evidence are preserved. No production deletion or schema migration was performed during development.

## ITW historical registration preservation (2026-11-15)

ZIP import retains every non-deleted STUDENT.DBF record, including multiple codes sharing a citizen ID. Selecting only the greatest code per citizen removed historical identities and caused GRADE-to-STUDENT joins to undercount. Reports count distinct level + student code for the selected term from the latest successful district batch. Current roster eligibility, ambiguous-identity authentication rejection and district/teacher-group restrictions remain enforced.

Read-only verification of the supplied Sena ZIP with the application's DBF reader found 1/2569 counts 104/258/432 (794 total) and 2/2568 counts 57/235/384 (676 total). Existing imports require reimport after deployment because the missing STUDENT rows are absent from SQL. No real import/database was modified during development.

Verification: full PHP suite 610 passed with one existing skip (611 total); TypeScript, production build, changed-file Pint, PHP syntax and whitespace checks passed. Regression tests execute import-to-report SQL with synthetic DBFs, reject inaccessible teacher groups/districts, and confirm that a historical code sharing a citizen ID does not replace the current login identity while current ambiguity remains rejected. Production MySQL and post-reimport UI totals remain Not verified.

## Statistics footer removal (2026-11-15)

The statistics workspace no longer displays the separate information-summary card below its cross-tab tables, including print previews that reuse the table component. Table row/column totals, report data, filters and Excel exports retain their existing behavior. No backend, schema or import changes are required; deploy the included production assets.

## Additional student statistics (2026-11-15)

The workspace now offers ten reports, adding gender, custom age ranges, exam disqualification, N-NET taken/not-taken and completed earned credits with pending KPCH/N-NET requirements. Unsaved defaults use group rows and level columns; the format dialog can restore those defaults. New reports add their classification within columns and reuse cell rosters, printing and Excel. Existing saved configurations remain user/district/report scoped.

All new reports use actual selected-term registrations from the latest successful district batch, including historical codes. Disqualification uses selected-term `ม`/`มส`; N-NET includes imported E-Exam evidence. Credit completion requires both compulsory/elective thresholds, passed/transfer subjects counted once, and excludes future/pending grades. The user explicitly requested inclusion when either KPCH or N-NET is missing, with three mutually exclusive statuses. KPCH requires 200 hours; a missing activity table is reported rather than assumed to be zero. Age ranges are inclusive, editable, nonoverlapping and bounded to 0–120; uncovered/unknown ages remain separate. See `laravel-app/docs/statistics-reports.md` for source limitations, including undated imported N-NET evidence. No real data/schema was changed.

Verification: PHP suite 618 passed, one existing skip (619 total); frontend suite 112 passed; TypeScript, production build, changed-service/test Pint, syntax and whitespace checks passed. SQL fixtures cover all levels, boundaries/overlap errors, current versus past disqualification, future exam/grade/activity exclusion, repeated subjects, incomplete elective/pending credits, all three missing-requirement statuses, preference defaults/persistence, exact teacher groups, other districts and student-role rejection. A localhost browser fixture confirmed all ten choices, group/level defaults, custom age input, visible validation errors, nested breakdown columns and modal rosters; desktop and 390px screenshots were inspected and document width matched the mobile viewport. Live production totals and MySQL performance remain Not verified.

## Subject and learning-method dimensions (2026-11-15)

All statistics reports add subject and learning-method axis choices. The user confirmed that พบกลุ่ม means ITW study mode (พบกลุ่ม/ทางไกล), not session attendance. Opt-in registration enrichment reads selected-term subject/method pairs under the existing district and exact teacher-group scope; ordinary responses/queries remain unchanged. Each cell/row/column/grand total and roster deduplicates student identities, even when several subjects match. Transfer rows keep their own subject. Missing method/source registrations remain explicit. Excel records the counting rule; group/level defaults remain. See `laravel-app/docs/statistics-reports.md`.

Verification: PHP suite 621 passed with one existing skip (622 total), frontend 114 passed, TypeScript/build and changed-file formatting passed. Synthetic SQL tests cover METHOD precedence/LEARNING fallback, absent columns, duplicate registrations, selected terms, level identity collisions, transfer-subject restriction, exact teacher groups and all report preference keys. Frontend tests verify correlated subject/method pairs, unique totals/rosters and Excel notes. Native browser interaction selected and saved both dimensions, processed the table and opened a six-student grand-total roster without duplicates despite twelve subject memberships; desktop and 390px screenshots were inspected and mobile document width remained 390px. Production/MySQL behavior remains Not verified; no real student data was modified.

## Student history and SQL directory paging (2026-11-16)

The directory now has an isolated SQL pagination capability rather than hydrating the entire district before PHP filtering/slicing. Role/district/exact group and selected-term membership are applied in SQL; visible-page academic reads are batched and profile/memo data is deferred until a single profile opens. As-of metrics exclude future grades/activities, deduplicate earned subject credits and retain the established passing-numeric GPA weighting. Group/personal/status fields are explicitly labeled as latest-import values rather than invented historical snapshots. Existing current-term recent-code eligibility remains current-only.

URLs retain term/filters/page and profile links include term+level; returning restores the previous list. Profile grades/KPCH honor the selected term and level. Integration API/roster consumers retain their existing default paths; only directory controllers opt into bounded lookups. Scoped aggregate caches include batch, filters, role/group scope and score-edit revision, and search is debounced. No migration, real-data rewrite or import replay was performed. See `laravel-app/docs/student-directory-history.md` and its synthetic benchmark evidence; production MySQL latency/totals remain Not verified.

Verification: PHP suite 628 passed (630 total, two skips: existing opt-in test plus the new optional benchmark); frontend 114 passed; TypeScript/build and changed-file Pint passed. The separately enabled synthetic benchmark passed and records repository/API cold/warm timings plus SQLite EXPLAIN. SQL tests cover paging, summaries, term cutoff, repeated/pending credits, GPA weighting, KPCH sorting/filtering, level collisions, current-identity guarding, teacher/district isolation, score-revision invalidation and unchanged integration empty-term behavior. A native localhost browser fixture restored historical page 2, opened the term/level profile and its grade dialog, returned to page 2, switched another term back to page 1 and retained 390px document width. Desktop/mobile screenshots were inspected. No real database or import was changed.

## Missing data-loading feedback (2026-11-16)

Added a single minimal centered query-loading fallback for active observed reads, including directory term/filter/page changes and dependent options. Existing Spinner, custom skeleton and mutation feedback take precedence through reference-counted activity registration; import-job polling retains its existing progress UI. Manual export, attachment and document preparation waits opt in without additional API calls. The overlay respects theme/reduced motion and does not intercept input. Frontend tests: 117 passed, TypeScript and production build passed; synthetic browser checks cover initial deduplication, desktop/mobile centering, reduced motion and success/error/navigation cleanup. No backend, schema, permissions or real data changed. See `laravel-app/docs/data-loading.md`.

The user subsequently requested a larger, faster spinner and faded surroundings.
The shared overlay now uses a 72–96 px rounded-head ring with a fading trail,
480 ms rotation and a translucent, softly blurred light/dark backdrop, without
the old card. Loading selection, deduplication and request behavior are unchanged.
Verification: TypeScript/build, 117 frontend tests and 628 PHP tests passed (2
skipped). Synthetic browser checks confirmed dimensions, speed, faded backdrops,
reduced motion and existing-loader suppression. Repository-wide Pint reports 9
pre-existing violations in untouched PHP files; none were changed in this task.

## ITW G-code display (2026-11-16)

Fixed `LegacyStudentRepository` identifier hydration: ITW CARDID values of G plus
12 digits were being stripped to 12 numeric digits and rejected, leaving paginated
ID cells blank and full profile identifiers unavailable. Valid G codes preserve their prefix and
leading zeros, with uppercase normalization. Existing authorized full-ID and
masked-resource contracts, group/district scoping and numeric login validation
remain intact. No query/schema/import changes are needed. The supplied ZIP was
read only to confirm G-code shape; tests use synthetic identifiers. See
`laravel-app/docs/student-directory-history.md` for evidence and deployment notes.
The registration print payload also keeps G in the first ID box; numeric IDs
keep their existing boxes. No PDF layout or other printed fields are changed.
Verification: PHP 632 passed (634 total, 2 existing skips), frontend 117 passed,
TypeScript/build and changed-file syntax checks passed. Repository/test Pint
checks passed; the full-project check reports the same pre-existing formatting
issues in 9 files, including old formatting elsewhere in the export service.
Synthetic browser checks confirmed visible G codes in current/historical lists,
profiles and mobile cards. Production data was not changed or queried.

## Moral report and target-group statistics (2026-11-19)

Staff can open **สถิติ → รายงานคุณธรรม** to see four ITW51 assessment outcomes by education level and term, filter by group and export to Excel with the existing teacher/admin export policy. The report uses the recorded `VIRTUE.SUMLEVEL`: 0 ปรับปรุง, 1 พอใช้, 2 ดี, 3 ดีมาก. It counts one result per student code and level using the last valid imported row for duplicate results in the same normalized semester. Blank and unrecognized results are excluded. ปวช. is displayed as unavailable because the import supports only levels 1–3.

All existing reports in **รายงานสถิติ** can select **กลุ่มเป้าหมาย** as a row or column dimension. The dimension uses the latest authorized import's `STUDENT.OCCTYP` and the same codebook as registration statistics, including in historical views and alongside subject/learning-method axes.

The moral report's **เฉพาะผู้สำเร็จการศึกษา** filter (`graduated_only=1`) uses the selected graduation term and the imported graduation status (`FIN_CAUSE = 1`, with `FINCAUSE` supported). For each member of that cohort it uses the latest valid assessment at or before the graduation term. The newest imported row breaks ties within the same normalized assessment term. If all valid results are dated after graduation or the learner has no valid result, that learner is omitted from the assessment totals. Excel uses the displayed count totals and states the term and fallback rule. Levels without the required source columns are shown as unavailable. The all-status view uses the recorded assessment term and excludes assessments after a confirmed graduation term. A source term is still selectable when every one of its assessments was excluded.

## Re-editable bulk score entry (2026-12-08)

The bulk **กรอกคะแนน** button now opens every eligible row on the current filtered page, including rows previously saved and marked completed (`entry_completed = true`). `PUT /api/v1/learning/scores/imported` with `entry_mode=bulk` no longer rejects completed rows with HTTP 409, while retaining optimistic `edit_token` conflict checks, transfer/special-grade protections, role/district/teacher-group scoping, and idempotent `imported_score_completions` upserts. No migration or stored score modification is required.

## กศน.4 PDF export (2026-12-09)

Added **พิมพ์ กศน.4** on the imported scores toolbar (`Ksn4PrintAction.tsx`, `Ksn4DocumentController`, `Ksn4ExportService`, `resources/views/pdf/ksn4.blade.php`, bundled monochrome Garuda at `resources/images/garuda-ksn4.png`). Staff (`teacher`, `admin`, `super_admin`) can select term and education level (`1–3`) to export กศน. 4-ถ PDF either per subject (`mode=subject`, for a specific group or all accessible groups) or for all regularly registered subjects of a learning group (`mode=group_all`), excluding transferred and remedial rows. Full layout renders Portrait A4 cover (`กศน. 4-ถ`), Landscape A4 score table with rotated Thai headers (18 students/page, `XXXX-XXXXX-X` codes, red ink for `0`/`ข`/`ขส`/`มส`/`มผ`), Portrait A4 assessment criteria, and Portrait A4 moral rubric; compact layout renders cover + score table only, with an option for blank handwriting forms. Enforces staff-only role, district context, exact teacher assigned-group isolation, HMAC-signed URLs (`ksn4:v1`), and bounded booklet/row limits. No migration or stored-data modification is required.
