# Database Knowledge Base

## Course activity containers (2026-10-30, migration 000043)

Additive migration `2026_10_30_000043_create_classroom_units.php` creates `learning_classroom_units` with district, creator, term, course+level, explicit group/audience snapshot, title, description and draft/published status. Composite index `(district_id, academic_term, subject_code, education_level)` supports course lists. Nullable indexed `classroom_unit_id` is added to `learning_classroom_activities`, `learning_assignments`, `learning_resources` and `learning_classroom_tasks`, without foreign keys to adopted tables. NULL records remain in the virtual legacy container without data rewriting. Parent locks serialize child writes and empty-container deletion; nonempty units cannot change audience/course, and issued tasks prevent publication changes. Migration checks table/column existence; rollback intentionally retains evidence and links. Only isolated synthetic SQLite was migrated during development.

## Adopted lesson-plan compatibility (2026-10-29)

Read-only production inspection found legacy `subject` VARCHAR(150) NOT NULL without a default, `level` VARCHAR(80), `semester` VARCHAR(60), `file_url` VARCHAR(500), nullable `created_by`, and title VARCHAR(180). No schema change is needed: write only aliases that exist, validate title length against the actual column (up to canonical 220), and retain complete long cloud URLs in canonical `external_url`; an oversized legacy URL alias is empty rather than truncated. Private PDF paths are never copied to `file_url`. Diagnosis did not modify production data or schema.

## Combined lesson-plan scope (2026-10-29)

Migration `2026_10_29_000039_add_scope_to_lesson_plans.php` adds `learning_lesson_plans.plan_scope` VARCHAR(16), default `subject`. Existing rows remain subject plans. `all_subjects` records retain a required education level and academic term, storing an empty `subject_code` to satisfy adopted NOT NULL schemas without inventing a course. Scope changes/metadata edits preserve existing PDF and cover paths; reads before migration default to subject plans, while writes return an actionable 503. The migration checks column existence and its rollback retains scope/data to avoid relabelling combined records. No index or imported/student-table change and no production migration was run.

## Lesson-plan attachments and covers (2026-10-29)

Additive migration `2026_10_29_000038_add_lesson_plan_documents.php` adds nullable `external_url` TEXT, `pdf_path`, `pdf_original_name`, `pdf_size`, `cover_path` and `page_count` to `learning_lesson_plans`, checking each column before adding. Existing metadata, teacher/district IDs and documents remain intact. Rollback intentionally retains attachments/columns. PDF and cover paths point to private local storage under `learning/lesson-plans/{district}/{plan}/`; responses expose authorized file/cover endpoints, never physical paths. Save locks the latest row before resolving omitted metadata/source, rolls back new files on failure, and removes replaced files after commit. Deletes and source changes clean only paths owned by that district/plan. No migration ran against real student/deployment data during development.

## Unified classroom (2026-10-29)

No schema change or data migration. The classroom presents existing `learning_assignments`/`learning_submissions`/`learning_submission_attachments` and `learning_resources` alongside `learning_classroom_*` records, without copying IDs, files or grades. Assignment authoring/audiences now share the classroom's merged current-term ITW + selected, non-transferred web registrations. Optional course/level/resource-kind filters run before the legacy 250-row cap; explicit authorized assignment IDs receive bound priority ordering to keep older deep links reachable. Shared resource subject codes may remain empty. Retired navigation keys are resolved out in memory rather than rewriting district preferences.

## Online classroom (2026-10-28)

The classroom redesign adds `video` to the existing string `type` contract, with at least one validated external link and no questions/submission. No schema change or rewrite of existing knowledge records is performed. JSON/XLSX imports become ordinary validated question JSON on explicit save; imported files, cloud image URLs and foreign private-image IDs are not stored.

Migration `2026_10_28_000037_create_online_classroom_tables.php` adds three tables without changing imported/student data: `learning_classroom_activities` (district, actor, term, subject+level, group/audience scope, knowledge/worksheet/quiz, links/questions JSON, publish status and deadline), `learning_classroom_submissions` (answers, automatic/final scores, review metadata, unique activity+student attempt), and `learning_classroom_images` (district/creator/activity and private path/MIME). The course composite index supports district+term+subject+level reads. Parent IDs are stored as unsigned bigint without foreign keys to adopted district/user tables with varying ID types. Submission writes lock the parent activity; the unique attempt index is a second concurrency guard. Normal deployment must run migrations; missing classroom tables return an actionable 503. No migration was run on the real deployment database during development.

เอกสารนี้สร้างจาก `laravel-app/database/migrations/`, `app/Models/` และ query ใน `app/` เท่านั้น Migration และ source ปัจจุบันเป็น source of truth

## Connections

| Connection | ใช้สำหรับ | สิทธิ์/สถานะ |
| --- | --- | --- |
| default (`DB_*`) | users, districts, students, learning, import/DBF tables, queue และ audit | เป็น connection เดียวของระบบ |

ไม่มี connection ชื่อ `legacy` หรือ `legacy_write` ใน `config/database.php` และห้ามเพิ่มค่าดังกล่าวกลับมา

## Control-plane tables

### `districts`

`id` BIGINT PK, `name` string NOT NULL, `code` string(40) UNIQUE NOT NULL, `school_code` string(20) nullable สำหรับรหัสสถานศึกษาบนเอกสาร, login/branding fields nullable, `is_active` boolean DEFAULT true indexed, NNET schedule fields nullable, timestamps. มี `District::users()` → `users.district_id`. `code` เป็นรหัสระบบที่คงที่ ส่วนผู้ดูแลสูงสุดแก้ `name` และ `school_code` ได้พร้อม audit โดยไม่เปลี่ยน district/import scope.

`student_menu_preferences` JSON nullable เก็บลำดับ ชื่อ คำอธิบาย และการแสดงปุ่มเมนูหน้าแรกนักศึกษาแยกตามอำเภอ เพิ่มแบบ additive ด้วย `2026_10_15_000033_add_student_menu_preferences_to_districts.php`. Route/icon/สิทธิ์มาจาก module catalog เท่านั้น ผู้ดูแลส่งค่าเหล่านี้เองไม่ได้; การบันทึกตั้งค่าและ audit อยู่ใน transaction เดียวกัน ไม่เปลี่ยน `navigation_preferences` ของ sidebar หรือตารางนักศึกษา/นำเข้า. ก่อน migration ยังอ่านค่าปุ่มเริ่มต้นได้ แต่บันทึกจะตอบ 503 ให้รัน migration.

JSON เดิมรองรับเมนูลิงก์เพิ่มเองไม่เกิน 50 ปุ่ม โดยใช้ key `custom-*` และเก็บ `link_type`/`url` เพิ่มจากข้อมูลข้อความ/การแสดงผล สลับลำดับร่วมกับเมนูระบบได้และลบ custom ได้ด้วยการไม่ส่งรายการนั้นเมื่อบันทึก ปลายทางภายในต้องตรง route ที่เปิดให้นักศึกษาใน catalog เท่านั้น ปลายทางภายนอกต้องเป็น URL HTTP/HTTPS สมบูรณ์ ไม่รับ userinfo, backslash หรือช่องว่าง/อักขระควบคุม และไม่เรียก URL จากเซิร์ฟเวอร์ ระบบตรวจลิงก์ที่เก็บไว้อีกครั้งก่อนส่งให้นักศึกษาและละทิ้งค่าที่ไม่ปลอดภัย ไม่มี migration เพิ่มเติมสำหรับเมนูลิงก์.

### `users`

Laravel users table มี `username`, `first_name`, `last_name`, `student_code`, `auth_source` (`local` สำหรับบัญชีที่ผู้ดูแลสร้าง และ `system_import` สำหรับ session account นักศึกษา), role/district/group, display/contact/appearance fields, avatar fields และ timestamps. การเข้าสู่ระบบนักศึกษาตรวจเลขบัตรประชาชนเพียงอย่างเดียวจากตาราง import ในฐานเดียวกัน โดยต้องตรงกับนักศึกษาปัจจุบันเพียงหนึ่งรายการ และไม่เก็บเลขบัตรซ้ำใน `users`; `student_code` ยังคงใช้ภายในเพื่อเชื่อมข้อมูลการเรียน. คอลัมน์ compatibility จาก migration เก่าอาจยังอยู่แต่ไม่ได้ใช้เชื่อมฐานภายนอก. `password`, `remember_token` ถูกซ่อนจาก model output; `contact_email` ถูก encrypt/cast ใน `User` model.

### `announcements`

ประกาศป๊อปอัปสำหรับนักศึกษา เก็บ `district_id`, ผู้สร้าง `created_by`, หัวข้อ, ข้อความ plain text, ชื่อ/URL ปุ่มแบบ optional, สถานะ `is_active` และ timestamps. มี index (`district_id`, `is_active`, `updated_at`) สำหรับอ่านประกาศล่าสุดของนักศึกษาและรายการจัดการ ผู้ดูแลอำเภอเปิดใช้งานได้ครั้งละหนึ่งรายการโดย transaction ล็อกแถวอำเภอก่อนปิดรายการเดิมและเปิดรายการใหม่; ทุกการสร้าง แก้ไข และเปลี่ยนสถานะมี audit. คอลัมน์อ้างอิงใช้ index โดยไม่เพิ่ม foreign key เพื่อรองรับ deployment ที่รับช่วงตาราง `districts`/`users` ซึ่งชนิด primary key อาจเป็น `INT` หรือ `BIGINT` ต่างกัน.

### `public_relations_posts`

ข่าวประชาสัมพันธ์รายอำเภอ เก็บ `district_id`, ผู้สร้าง `created_by`, หัวข้อ, คำอธิบาย plain text, `image_path` แบบ nullable, สถานะ `is_published`, เวลา `published_at` และ timestamps. มี index (`district_id`, `is_published`, `published_at`) สำหรับรายการนักศึกษาที่เรียงข่าวเผยแพร่ล่าสุด และ index แยกบนสถานะ/เวลาเพื่อรองรับหน้าจัดการ. รูปเก็บใน private local storage ใต้ `public-relations/districts/{district_id}` และอ่านผ่าน endpoint ที่ตรวจ role กับ district scope. ข่าวหลายรายการเผยแพร่พร้อมกันได้ และฉบับร่างไม่ถูกส่งใน Student API.

### `statistics_report_preferences`

เก็บรูปแบบรายงานสถิติแยกตาม `user_id`, `district_id` และ `report_key` โดยมี JSON `vertical_categories`/`horizontal_categories`, ด้านที่กำลังตั้งค่า `active_orientation` และ timestamps; unique (`user_id`, `district_id`, `report_key`) ป้องกันค่าซ้ำและไม่ให้ค่าของผู้ใช้ อำเภอ หรือรายงานหนึ่งไหลไปอีกรายงานหนึ่ง. API รับ user จาก session และ district จาก middleware เท่านั้น ไม่รับ scope เหล่านี้จาก request body.

### Student canonical domain

- `students`: district/import batch, student code, hashed/encrypted citizen ID, name, education level, group, enrollment/latest term, status และ source payload; UNIQUE (`district_id`, `student_code`) และ scope index (`district_id`, `education_level`, `group_code`, `status`)
- `subjects`: district, subject code/name, education level, credits; UNIQUE (`district_id`, `education_level`, `subject_code`)
- `registrations`: student/subject, academic term, status, transfer flag; UNIQUE (`student_id`, `subject_id`, `academic_term`)
- `grades`: student/subject, academic term, raw/numeric grade, credits, type code, source totals; UNIQUE (`student_id`, `subject_id`, `academic_term`) และ index (`student_id`, `academic_term`, `numeric_grade`)
- `student_activities`: student, term, activity, name, hours/date; index (`student_id`, `academic_term`)
- `moral_assessments`: student, term, JSON scores, average/rating; UNIQUE (`student_id`, `academic_term`)

Domain classes under `app/Domain/Students/Models/` (`Student`, `Grade`, `RegisteredSubject`, `KpchActivity`, `MoralAssessment`) เป็น immutable DTOs ไม่ใช่ Eloquent models. Production student reads use dynamic tables produced by ZIP/DBF import in the default database; canonical tables รองรับข้อมูลที่สร้าง/แปลงภายในระบบ.

### Learning domain

- `learning_assignments`: district, creator, academic term, subject code/name, education level, title/instructions, target type/value, score, open/due timestamps, status, optional teacher material URL and private PDF/image metadata; index (`district_id`, `status`, `due_at`)
- `learning_submissions`: assignment, imported `student_code` snapshot, optional canonical `student_id`, link/PDF/image metadata, private attachment compatibility columns, submission/review status, score/feedback; UNIQUE (`assignment_id`, `student_code`)
- `learning_submission_attachments`: private PDF/image files belonging to one submission, with server-owned path, MIME, size and display order; UNIQUE (`submission_id`, `position`). Student image submission supports up to 10 files while the original single-file columns remain for backward compatibility.
- `learning_resources`: district, uploader, title/description, subject, education level, target group, resource/storage fields, visibility; external URL รองรับได้สูงสุด 2,000 ตัวอักษร ส่วนไฟล์ PDF/เอกสาร/สเปรดชีต/ZIP เก็บใน local private storage และดาวน์โหลดผ่าน authenticated endpoint ที่ตรวจ district, กลุ่ม และระดับการศึกษาของนักศึกษา
- `learning_lesson_plans`: district, teacher, subject, education level, academic term, content fields และ status
- `learning_calendar_events`: district, creator, title/content, event type, outer start/end, JSON `daily_schedule` สำหรับเวลาเริ่ม/สิ้นสุดรายวัน, location, `external_url`, targeting, `featured_on_dashboard`, private `image_path` and `image_updated_at`; index (`district_id`, `starts_at`). รูปกิจกรรมเก็บใน local private storage และส่งผ่าน authenticated endpoint ที่ตรวจ district/group scope โดยผู้ดูแลเลือกกิจกรรมหน้าแรกได้หนึ่งรายการต่ออำเภอ
- `learning_schedules`: district, term, subject, group, teacher, type, start/end and room; indexed term/subject/group/type/start
- `learning_course_registrations`: รายการลงทะเบียนที่บันทึกต่อ district/term/student snapshot พร้อมระดับ กลุ่ม JSON ข้อมูลนักศึกษา JSON วิชาบังคับ/วิชาเลือก หมายเหตุ และผู้บันทึก; UNIQUE (`district_id`, `academic_term`, `student_code`). เพดานหน่วยกิตและสถานะมีโอกาสจบคำนวณจาก catalog/ผลการเรียนปัจจุบันขณะอ่านและเขียน จึงไม่เพิ่มคอลัมน์สรุปที่อาจค้างเก่า
- `learning_scorebooks`: สมุดคะแนนหนึ่งชุดต่อ district/term/subject/level/group พร้อมผู้สร้างและน้ำหนัก `coursework_weight`/`final_exam_weight` สำหรับ 60:40, 70:30 หรือ 80:20; ค่า nullable รักษาสมุดคะแนนเดิมโดยไม่เดาสัดส่วน; UNIQUE (`district_id`, `academic_term`, `subject_code`, `education_level`, `group_code`)
- `learning_score_components`: ช่องคะแนนและคะแนนเต็มเรียงตามลำดับ พร้อม `category` (`coursework` หรือ `final_exam`); UNIQUE (`scorebook_id`, `position`)
- `learning_score_entries`: คะแนนรายนักศึกษาและช่องคะแนน โดยใช้ `student_code` snapshot แทน foreign key ไปตาราง DBF แบบ dynamic; UNIQUE (`scorebook_id`, `component_id`, `student_code`); เก็บเฉพาะช่องที่มีคะแนน การบันทึกใหม่ของนักศึกษาแทนค่าทั้งชุดและลบแถวของช่องว่าง/ช่องที่ไม่ส่งมาเพื่อไม่ให้คะแนนเก่าค้าง
- `learning_score_notes`: หมายเหตุรายนักศึกษาในสมุดคะแนน; UNIQUE (`scorebook_id`, `student_code`); การบันทึกคะแนนเก็บแถวนี้ไว้เสมอ โดยหมายเหตุว่างเป็น NULL เพื่อเป็นตัวระบุว่าเคยบันทึก/ล้างคะแนนทั้งแถวแล้ว ไม่เปลี่ยนข้อความหมายเหตุที่ API แสดง และไม่ต้องเพิ่ม migration เนื่องจาก note nullable อยู่แล้ว ตัวส่งออก DBF ใช้ marker นี้เพื่อแยกการล้างคะแนนจากนักศึกษาที่ยังไม่เคยกรอกคะแนน
- `learning_score_templates`: ต้นแบบโครงสร้างคะแนนใช้ร่วมกันภายใน district เก็บชื่อ ผู้สร้าง สัดส่วน `score_ratio`, flag `applies_to_all`, JSON `subject_codes` และ JSON `components`; UNIQUE (`district_id`, `name`) ป้องกันชื่อซ้ำในอำเภอ โดยครูลบได้เฉพาะต้นแบบของตนและผู้ดูแลลบได้ทุกต้นแบบใน district
- `exam_rooms`: latest repair migration uses `term`, `subject_code`, `assignment_type`, `start_val`, `end_val`, `room_name`, district/import batch and timestamps; index (`district_id`, `term`, `subject_code`)

Column names from older migration definitions (`academic_term`, `room_code`, `student_code`, `seat_number`) are migrated by `2026_08_07_000014_fix_import_and_exam_room_schema.php`; do not write new code against the old shape.

### Import, audit and infrastructure

- `import_batches`: district, unique `batch_key`, status, source metadata, importer, activation, validation JSON and timestamps; index (`district_id`, `status`, `created_at`)
- `import_history`: file/batch metadata, district, status and indexes (`batch_key`, `district_id`, `batch_key`)
- `raw_import_tables`: import batch, education level, data type, physical table, row count/schema hash/status; UNIQUE physical table and batch/type identity
- `active_import_batches`: district PK → active import batch, activation metadata
- `audit_logs`: optional user/district, event, auditable identity, request/IP, before/after/context JSON and time indexes
- `student_api_clients`: credential แบบ read-only สำหรับ Student Data Integration API เก็บ owner `user_id`, ขอบเขต `district_id`, ชื่อ client, SHA-256 `token_hash`, JSON abilities, วันหมดอายุ/เพิกถอน/ใช้ล่าสุด; token plaintext แสดงเฉพาะครั้งสร้างและไม่เก็บในฐาน
- `personal_access_tokens`: ตารางมาตรฐานของ Sanctum เพื่อให้ Bearer token ที่ส่งผิด namespace ถูกตรวจและปฏิเสธเป็น 401 แทน database error; Student Data Integration API ไม่ใช้ตารางนี้และไม่ออก Sanctum PAT ให้บัญชีผู้ดูแล
- `jobs`, `job_batches`, `failed_jobs`, `cache`, `cache_locks`, `sessions`, `password_reset_tokens`: Laravel infrastructure tables

## Dynamic import tables

ตัวส่งออก `format=itw` แก้เฉพาะสำเนา GRADE.DBF/SUBJECT.DBF ใน ZIP ไม่เขียนกลับ dynamic SQL tables หรือไฟล์ต้นฉบับ ใช้ header/descriptor เดิมเพื่อคงชนิด ขนาด ทศนิยม code page, VFP NULL bitmap และตำแหน่งระเบียน เพิ่มจำนวน record ใน header เมื่อเพิ่มทะเบียน/วิชา ไม่สร้าง schema ใหม่และไม่ใช้ SQL จากไฟล์ คะแนนรายช่องตามลำดับเว็บ → MIDTERM1–9, คะแนนเก็บรวม → MIDTERM, ปลายภาค → FINAL, รวมครบ → TOTAL; GRADE ของคะแนนที่เปลี่ยนเป็นว่างให้ ITW คำนวณเอง ไม่แตะ FINAL1/FINAL2 หรือ binary/memo fields ที่ไม่ได้จับคู่ การบีบอัด ZIP คง CDX เดิมไว้เพื่อรักษา tag definitions แต่ต้อง REINDEX ที่ปลายทางก่อนอ่านผ่านดัชนี ไม่ปัดหรือตัดข้อมูลที่ขนาดไม่พอ.

การย้ายข้อมูลผ่าน ZIP รองรับส่วน `sdl-transfer/` แบบ version 1 โดยไม่มี migration ใหม่: ส่งออก `learning_course_registrations`, `learning_scorebooks`, `learning_score_components`, `learning_score_entries` และ `learning_score_notes` ของอำเภอที่ตรวจสิทธิ์แล้วทุกภาคเรียน นำเข้าด้วย fixed schema/allowlist หลังตรวจ checksum และความสัมพันธ์ แปลง source ID เป็น ID ใหม่ภายในปลายทาง และใช้ `district_id` จาก middleware กับ actor จากผู้ดูแลที่นำเข้าเท่านั้น ไม่รับ district/user ID จากไฟล์ การกู้คืนทั้งหมดอยู่ใน transaction เดียวกับการสร้างทะเบียน batch; unique scope เดิมป้องกันการทับทะเบียนหรือสมุดคะแนน หากชน scope จะ rollback และคง batch เดิมไว้ ทะเบียน/คะแนนต้นทางไม่ถูกแก้ไข การกู้คืนกำหนด timestamps ใหม่ตามเวลานำเข้า คะแนนศูนย์/NULL, JSON วิชา, โครงสร้างคะแนนและหมายเหตุคงค่าต้นทาง.

Successful ZIP/DBF imports create physical names such as `db_import_{timestamp}_{hash}_{level}_{type}` inside the default database. Supported types are `student`, `grade`, `subject`, `activity`, `virtue`, `group`, and optional `schedule`/`field`. Identifiers must come from the validated batch registry and pass the repository identifier whitelist; values use bindings.

Visual FoxPro nullable columns use descriptor flag `0x02` and a hidden `_NullFlags` bitmap. The reader imports a flagged field as SQL NULL even when stale numeric/text bytes remain in the DBF record. Null bits are allocated in descriptor order only to nullable fields, with a preceding length bit for Varchar/Varbinary; missing/undersized bitmaps are rejected. Type `0` system bitmap values are stored losslessly as hexadecimal in a VARCHAR of twice the source byte length. No migration changes existing imported tables: reimport the source ZIP to replace batches produced by the old reader. Import validation/audit summaries mark the fixed reader with `dbf_null_handling = foxpro_bitmap_v1`.

## Important relationships and query patterns

- District scope is mandatory for admin/teacher reads and writes.
- Latest student data is resolved from the latest successful registered batch for the same district; cross-district fallback is not allowed.
- Student repository batches grade/activity/moral aggregates by table set and student codes; it does not query one grade/activity record per student.
- Registration statistics read only the latest imported table set for the selected district, join grade registrations to students by `_perf_std10 = _perf_id10`, and group/filter unique registered students using student fields `occtyp`, `gender`, `occp`, `nation`, `age` or the import table level. No schema change or derived statistics table is introduced.
- `exam_rooms` lookup uses district + term and matches exact/wildcard subject plus group/student ranges. หน้า admin จำกัดรายการและการเขียนไว้ที่ภาคเรียนปัจจุบันจาก roster ล่าสุด พร้อมคำนวณขอบเขตตำบล/ระดับชั้นจากช่วงเดิมโดยไม่เพิ่มคอลัมน์ซ้ำในตาราง เมื่อภาคเรียนปัจจุบันว่าง ระบบสร้างรายการแบบ exact student assignment จาก `roomno` ใน grade ของ active batch เฉพาะนักศึกษา/วิชา/ตารางสอบภาคเรียนเดียวกัน แล้ว fallback ไปห้องใน schedule หรือ `ห้อง 1`; การ sync ทำใน transaction ที่ล็อก district, ไม่อ่านข้อมูลห้องย้อนหลัง และไม่ระบุ `import_batch_id` เพื่อรองรับฐาน production รุ่นเดิม
- `import_batches.import_history_id` must remain aligned with both district and batch key.

## Index notes

Existing indexes cover the main district/status/date filters and exam-room district/term/subject lookup. Additional index proposals are recorded in [`PERFORMANCE.md`](PERFORMANCE.md); none are added based on column names alone. Live `SHOW INDEX` and `EXPLAIN` are `Not verified`.

## Migration history

Migration `2026_09_27_000037_create_public_relations_posts_table.php` เพิ่มตารางข่าวประชาสัมพันธ์รายอำเภอแบบ additive พร้อมสถานะเผยแพร่ เวลาเผยแพร่ และ path รูป private โดยไม่แตะประกาศป๊อปอัป ข้อมูลนักศึกษา หรือตาราง import เดิม.

Migration `2026_09_21_000033_create_statistics_report_preferences_table.php` เพิ่มตารางเก็บรูปแบบรายงานสถิติแบบ additive โดยไม่แตะข้อมูลนำเข้าหรือตารางนักศึกษาเดิม.

Migration `2026_09_19_000032_create_learning_exam_attendances_table.php` เพิ่มตารางเช็คชื่อเข้าสอบแบบ additive ผูกอำเภอ ภาคเรียน รายวิชา ระดับ และรหัสนักศึกษา พร้อม unique scope, summary index, ผู้บันทึก และเวลาตรวจ โดยไม่แก้ข้อมูลนำเข้าหรือผลการเรียนเดิม; การเช็คแบบรายคนภาพรวมใช้ค่า `subject_code = __overall__` เพื่อแยกจากการเช็คแบบรายวิชาอย่างชัดเจน

Migration `2026_09_15_000031_create_announcements_table.php` เพิ่มตารางประกาศรายอำเภอแบบ additive โดยไม่แตะข้อมูลนักศึกษา ตาราง import หรือ learning เดิม

Migrations `2026_09_01_000029_create_student_api_clients_table.php` และ `2026_09_01_000030_create_personal_access_tokens_table.php` เพิ่ม credential store แบบ hash สำหรับ Student Data Integration API และเติมตาราง Sanctum มาตรฐานแบบ additive โดยไม่แตะข้อมูลนำเข้าหรือตารางนักศึกษาเดิม

Migration `2026_08_24_000028_add_school_code_to_districts.php` เพิ่ม `districts.school_code` แบบ nullable/additive สำหรับหัวเอกสารตารางสอบ โดยไม่เปลี่ยน `districts.code` หรือข้อมูลนำเข้าเดิม

Migration `2026_08_21_000026_add_score_structure_to_learning_scorebooks.php` เพิ่มน้ำหนักและประเภทช่องคะแนนแบบ additive โดยไม่แก้หรือลบคะแนนเดิม

The schema was introduced in the dated migrations from `2026_07_17` onward. `2026_08_07_000014_fix_import_and_exam_room_schema.php` repairs import history/exam rooms, `2026_08_10_000015_prepare_system_owned_data.php` completes local user and learning fields without overwriting an existing `auth_source`, `2026_08_10_000016_repair_incomplete_system_schema.php` safely restores user/runtime tables, `2026_08_10_000017_repair_calendar_events_and_add_media.php` restores a missing calendar table when necessary and adds private activity-image fields, `2026_08_11_000018_add_calendar_presentation_fields.php` adds per-day schedules, activity links and dashboard selection, `2026_08_11_000019_create_learning_scorebooks.php` adds registered-subject scorebooks and score entries, `2026_08_11_000020_expand_learning_resource_external_url.php` widens resource URLs without shrinking or deleting existing values, `2026_08_12_000021_normalize_learning_resource_type.php` converts an adopted legacy `resource_type` enum to the current string contract without deleting rows, `2026_08_12_000022_expand_assignment_workflow.php` links assignments to current-term registered subjects and supports private PDF or external-link submissions keyed by imported student code, `2026_08_12_000023_add_assignment_materials.php` adds optional teacher links and private PDF/image materials shown only within assignment scope, and `2026_08_12_000024_create_learning_submission_attachments.php` adds ordered private files for multi-image submissions. These repair migrations do not delete tables or user data. Authenticated learning routes also use `LearningSchemaReadiness` as an additive, database-locked safety net for Git-only shared-hosting deployments; migrations remain the source of truth. Run `php artisan migrate:status` against the intended system database before deployment.

The canonical student and learning migrations inspect the actual parent-key types before creating foreign-key columns, including student, assignment, district and user references. This supports adopted local tables whose primary keys are `INT`, repairs child tables left behind by a failed MySQL foreign-key statement, and never deletes orphaned rows to force a constraint. A reference is left unconstrained when an adopted parent table has no `id` column.

## District navigation (2026-10-10)

`districts.navigation_preferences` is nullable JSON added by `2026_10_10_000001_add_district_navigation_preferences.php`. It stores ordered category keys/labels and existing module keys only. Routes, icons and role permissions always come from `config/sena.php`; clients cannot submit arbitrary routes or roles. Admin writes use validated district middleware and an audit event in the same transaction. Missing preferences retain the default catalog; newly deployed modules are appended automatically. No import tables or student records are changed.


## Direct imported score edits (2026-10-15)

Migration `2026_10_15_000034_create_imported_score_edits_table.php` adds `imported_score_edits`: unique `(district_id, batch_key, education_level, grade_row_id)`, physical DBF record index/entry, immutable source identity JSON, latest score values JSON, monotonic version and actor/timestamps. Editing uses the deployment default connection to update the latest successful batch grade row, the durable edit and `audit_logs` atomically. MySQL district advisory lock is shared with imports; batch and grade rows are locked, and a score-state token rejects stale/ambiguous writes. Grade is cleared for native ITW recalculation. Deleted DBF records are excluded from SQL ordinal mapping but physical indices are retained for export. Binary NULL flags are updated alongside nullable marks.

Original source ZIPs remain unchanged. Both export formats snapshot scoped edits in the same read transaction as portable datasets and patch only private output copies; direct edits win over explicitly requested legacy book export and mismatching identities abort export. On reimport the edited DBF becomes the new source; old batch cleanup deletes only that batch/district edit records. Old learning scorebook tables/APIs remain for historical backup compatibility; their UI is removed and their scores no longer override imported marks by default. No real database was migrated or modified for development tests.


## Score entry completion (migration 000035, 2026-10-15)

Migration `2026_10_15_000035_create_imported_score_completions_table.php` creates `imported_score_completions`: unique `(district_id, batch_key, score_key)`, actor `completed_by`, timestamp `completed_at`. The key hashes level/student/subject/normalized term/remedial identity. Completion never writes marks or creates DBF edits for untouched rows. Scoped GET adds `entry_completed` and `can_bulk_edit`. PUT accepts optional `entry_mode=bulk|individual` (default individual for compatibility) and returns the next `edit_token`; as of 2026-12-08, completed rows remain editable in both bulk and individual modes (optimistic `edit_token` conflict checks still apply). POST `/api/v1/learning/scores/imported/complete` accepts at most 1,000 explicit identities/tokens, validates all student access before any write, verifies current scores and latest batch under the district import lock/transaction, and upserts completion plus audit atomically. Stale rows return their request index for isolated reload. Batch cleanup removes only scoped completion records. No production migration or marks were changed during development.

### Read-only student profile projection (2026-10-19)

No schema change. Single-student profile reads use the active district/level table set and a fixed allowlist of STUDENT.DBF character/numeric fields: NATION, RELIGION, OCCP, OCCTYP, TALL, WEIGHT, MARRYSTAT, BROTHER, STUDYBRO, FA_PRENAME/NAME/SURNAME/OCCP/SALARY/STATUS, MO_PRENAME/NAME/SURNAME/OCCP/SALARY/STATUS, PA_PRENAME/NAME/SURNAME/OCCP/SALARY, S_GRAD, S_YEAR, S_SCHOOL, S_PROVINCE. Descriptors were inspected read-only in the local extracted archive. Column lookup is case-insensitive; absent columns project SQL NULL. Names combine prefix/first/last, code strings retain leading zeros, and numeric zero remains present. Memo/binary columns are excluded. More than one identity match fails closed. The private API adds `data.profile` after authorization; list/external integration resources remain unchanged.

### ITW reference dictionaries for profiles (2026-10-19)

No database writes or new tables. The existing extracted archive supplies ID/NAME character fields from religion.dbf, nation.dbf, occupat.dbf, occtyp.dbf, and s_grade.dbf. Resolution is constrained to the registered active batch and source school/level; qualification codes are level-specific and customizable. The original MARRYSTAT field represents parents marital status and is displayed in Family. The private profile adds *_label values; raw code fields remain backward compatible, while list and external integration resources remain unchanged. The codebook reader never reads source STUDENT.DBF record data.

Prior-school province display follow-up (2026-10-19): the read-only private profile adds `prior_education.province_label`, preserving the original `province` value for compatibility. Two-digit province references use the existing local administrative CSV. No SQL, table, index or schema change.

### Nullable Student Data API expiry (2026-10-19)

Migration `2026_10_19_000036_allow_non_expiring_student_api_clients.php` changes only `student_api_clients.expires_at` to nullable, retaining its index and existing values. NULL means a deliberately non-expiring credential; non-NULL timestamps retain strict future-only validation. `revoked_at` remains authoritative for all tokens. The rollback is non-destructive and leaves the nullable column in place so issued permanent credentials are not silently invalidated or deleted. No user, student, import or learning records are changed by this migration.

## Classroom task assignments (2026-10-29, migration 000042)

Migration `2026_10_29_000042_create_classroom_tasks.php` adds `learning_classroom_tasks` (district/creator/current term/course/level/group audience, title/instructions, immutable item display snapshots, selection mode and due_at), `learning_classroom_task_items` (unique task/kind/content_id and reverse content lookup index) and `learning_classroom_completions` (unique task/activity/student_code acknowledgement with completion time). Course scope uses index `(district_id, academic_term, subject_code, education_level)`. References use snapshot student codes and application authorization; no foreign keys to adopted/dynamic tables are assumed. Existing online and file submission tables remain authoritative for assessments. Schema creation is idempotent; rollback retains issued work/evidence. Tests use isolated SQLite only; production MySQL deployment remains Not verified.

## N-NET report history

The latest successful district batch supplies the student identities for N-NET report reads. The read roster includes earlier cohorts still present in STUDENT. Match the education level and citizen identifier, or a unique student code when the roster lacks a citizen identifier. Check ambiguity across the district before filtering to the teacher's assigned groups. Records outside the current cohort are read-only for teachers. This changes no stored groups, scores or tables.

## Teacher group authorization (2026-10-30)

No schema or stored-data changes. `users.assigned_groups` is the authorization source, resolved against current district student/group data with exact code/name matching; empty assignments deny access. Explicit group targeting is required for new teacher learning writes. Existing cross-group file worksheets remain gradeable only for the current authorized roster, with source mutation disabled. N-NET identity matching uses district + education level + authoritative citizen identity, falling back to a unique current student code only when the roster has no citizen identity. Saved N-NET group snapshots never grant access; unresolved or ambiguous teacher identities fail closed. Admins retain district-wide access to unmatched results.

## Classroom ordering and reusable library (2026-11-15)

Additive repeatable migration 000044 adds nullable unsigned learning_classroom_activities.sort_order and index (district_id, classroom_unit_id, sort_order). Null retains newest-first ordering until a teacher saves an order; saved positions precede null records. Reordering locks the scoped content set and writes bound CASE batches of at most 500 without changing student evidence.

Migration 000045 creates learning_classroom_templates with district/creator, source course/term/level, title, content count, JSON snapshot and timestamps. Index (district_id, created_by, id) supports owner lists. Snapshots exclude student records and are never returned by list APIs. Private media is copied into classroom-library/{district}/{template}; restored files use existing ID-owned assignment/resource paths and fresh image records. Rollback retains order and templates. No production migration was run during development.

## Preserve ITW registration identities (2026-11-15)

Imported STUDENT tables retain all non-deleted source records, including older student codes sharing `cardid`. Grade joins use level + `_perf_id10`/`_perf_std10`. Existing performance columns and nonunique indexes are unchanged; no migration is needed. Existing imported tables are not automatically backfilled: reimport the authoritative ZIP after deploying the importer. Current-cohort authentication continues to reject ambiguous matches.

## Extended statistics sources (2026-11-15)

Five additional report keys use existing `statistics_report_preferences` JSON rows; no migration is needed. Read-only sources are latest-batch STUDENT, GRADE, SUBJECT and (for pending KPCH) ACTIVITY tables. The historical report table resolver now retains the optional level activity table. Selected-term registration EXISTS queries constrain membership; existing district/batch and exact teacher-group scope apply. Projections exclude citizen IDs/contact fields. Missing ACTIVITY prevents pending-KPCH classification instead of inventing zero hours. See `laravel-app/docs/statistics-reports.md`.

Statistics preferences also accept `learning_method` and `subject` in their existing axis JSON arrays. Optional report-row enrichment reads GRADE.METHOD with LEARNING fallback and joins the same selected-term SUBJECT catalog. No schema/index or real import-data changes are required.

## Directory history read path (2026-11-16)

`PaginatedStudentRepository`/`QueriesStudentDirectory` use the existing latest-successful district batch and nonunique imported performance indexes. Exact role/group predicates, registration EXISTS membership and ambiguous-identity rejection precede SQL paging. Summary and options cache only aggregate/filter metadata under scope/batch/term/revision keys. Single-profile reads hydrate contact/memo fields only for a bounded identity. No schema/index migration or source-table mutation is introduced. Historical names/groups/status remain latest-source values; no old batch is activated. See `laravel-app/docs/student-directory-history.md`.

ITW `CARDID` / `_perf_cardid` remains a string: valid imported identifiers include
13-digit numeric values and `G` followed by 12 digits. Repository hydration now
preserves the G prefix and leading zeros for authorized display; masking and
access rules remain in place. This needs no column/index change or reimport.
