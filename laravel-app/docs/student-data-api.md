# Student Data Integration API

backend ของระบบปลายทางใช้ Bearer token เฉพาะระบบเพื่ออ่านข้อมูลนักศึกษาจากชุด ZIP/DBF ที่นำเข้าสำเร็จล่าสุดของอำเภอหนึ่งแห่ง ชุดอ่านข้อมูลนี้เป็น read-only ส่วน SENA Learning และ SENA Care มี endpoint ยืนยันตัวตนด้วย `POST` แยกต่างหากและต้องได้รับสิทธิ์เพิ่มเติม

เลขบัตรประชาชนของนักศึกษา วันเกิด ที่อยู่ เบอร์โทร อีเมล ครอบครัวและ social profile ส่งเฉพาะ endpoint รายบุคคล `/students/{student_code}/profile` ตามคำขอผู้ใช้ endpoint อื่นยังคงข้อมูลขั้นต่ำแบบเดิมและไม่ส่งเลขบัตรประชาชน ทุก endpoint ไม่ส่ง raw/source payload

ชื่อ รหัสนักศึกษา และผลการเรียนยังเป็นข้อมูลส่วนบุคคลทางการศึกษา ผู้ใช้งาน API ต้องเก็บ token ใน secret manager และเรียกจาก backend เท่านั้น ห้ามฝัง token ใน JavaScript, mobile app หรือ repository สาธารณะ Request ที่มี browser `Origin` header จะถูกปฏิเสธด้วย `403`

## ติดตั้งและออก token

หลัง deploy ให้สร้างตารางที่จำเป็นก่อน:

```bash
php artisan migrate --force
php artisan optimize:clear
```

ออก token สำหรับบัญชี `admin` ประจำอำเภอ:

```bash
php artisan system:create-student-api-token api.admin \
  --name=partner-website \
  --expires-in-days=90
```

หากผู้ออกเป็น `super_admin` ต้องเลือกอำเภอที่ token นี้จะเข้าถึงแบบถาวร:

```bash
php artisan system:create-student-api-token system.admin \
  --name=partner-website \
  --district-code=sena \
  --expires-in-days=90
```

คำสั่งจะแสดง token ครั้งเดียวและแสดงหมายเลข client สำหรับใช้เพิกถอน หากต้องการหมุน token ชื่อเดิม ให้รันคำสั่งเดิมพร้อม `--replace` ซึ่งจะเพิกถอน token เดิมก่อนสร้างค่าใหม่

เพิกถอน token โดยใช้หมายเลข client:

```bash
php artisan system:revoke-student-api-token 12
```

ฐานข้อมูลเก็บเฉพาะ SHA-256 hash ของ token โดยผูกกับอำเภอตั้งแต่สร้าง ใช้ยืนยันตัวตนกับ route ภายในหรือ admin อื่นไม่ได้

- ค่าเริ่มต้นมีอายุ 90 วัน เปลี่ยนได้ด้วย `--expires-in-days` ตั้งแต่ 1–365 วัน เมื่อถึงเวลาหมดอายุจะได้รับ `401`
- หากเลือก `--no-expiry` โดยชัดแจ้ง ระบบเก็บ `expires_at` เป็น `NULL` และไม่จำกัดอายุ 365 วัน ใช้ร่วมกับ `--expires-in-days` ไม่ได้ สิทธิ์เดิมที่ออกไปแล้วคงอายุเดิม
- เมื่อต้องการยุติการเชื่อมต่อ ให้เพิกถอน token โดยตรง ทั้งสองแบบจะได้รับ `401` หลังเพิกถอน และยังต้องผ่านการตรวจเจ้าของบัญชี อำเภอ และสิทธิ์ของแต่ละบริการทุกครั้ง

## การเรียก API

Base path:

```text
/api/v1/integrations/student-data
```

ส่ง header ทุก request:

```http
Accept: application/json
Authorization: Bearer sdl_student_...
```

ตัวอย่าง:

```bash
curl --fail-with-body \
  -H 'Accept: application/json' \
  -H 'Authorization: Bearer sdl_student_...' \
  'https://example.com/SDL_school/api/v1/integrations/student-data/students?per_page=50&page=1'
```

ห้ามส่ง `X-District-Id` หรือ `district_id` เพราะอำเภอถูกกำหนดจาก token ระบบจะตอบ `422` หากพยายามเปลี่ยน scope

## Endpoints สำหรับอ่านข้อมูลนักศึกษา

| Method | Endpoint | ข้อมูล |
| --- | --- | --- |
| `GET` | `/students` | รายชื่อนักศึกษาปัจจุบันแบบแบ่งหน้า |
| `GET` | `/graduates` | ผู้สำเร็จการศึกษาแยกตามภาคเรียน แบบแบ่งหน้า |
| `GET` | `/students/{student_code}` | ข้อมูลนักศึกษาหนึ่งคน |
| `GET` | `/students/{student_code}/profile` | ข้อมูลส่วนบุคคล ติดต่อ ครอบครัว และการศึกษาเดิม พร้อมเลขบัตรประชาชนของนักศึกษา |
| `GET` | `/students/{student_code}/grades` | เกรดและสรุปหน่วยกิต |
| `GET` | `/students/{student_code}/kpch` | กิจกรรม กพช. และชั่วโมงสะสม |
| `GET` | `/students/{student_code}/moral` | ผลประเมินคุณธรรม |
| `GET` | `/students/{student_code}/subjects` | รายวิชาที่ลงทะเบียน |

รายการในตารางนี้รองรับ `GET`/`HEAD` และเมื่อสำเร็จจะคืน `Cache-Control: private, no-store` กับ `Vary: Authorization`

### ข้อมูลส่วนบุคคล พร้อมเลขบัตรประชาชนของนักศึกษา

```bash
curl --fail-with-body \
  -H 'Accept: application/json' \
  -H 'Authorization: Bearer sdl_student_...' \
  'https://example.com/SDL_school/api/v1/integrations/student-data/students/6650100001/profile?level=3'
```

ใช้ token เดิมที่มี `student-data:read` ได้ ไม่ต้องเพิ่ม migration หรือออก token ใหม่ `level` ไม่บังคับ มีค่า `1`, `2`, `3` ใช้เมื่อรหัสนักศึกษาซ้ำข้ามระดับ หากไม่ระบุแล้วพบมากกว่าหนึ่งคนจะตอบ `404` ข้อมูลผู้จบย้อนหลังเรียกได้ตามที่ยังมีอยู่ในชุดนำเข้าล่าสุด ข้อมูลทั้งหมดเป็นค่าปัจจุบันจากชุดนำเข้านั้น ไม่ใช่ snapshot ย้อนหลัง

`data` ประกอบด้วยข้อมูลเดิมของ `/students/{student_code}` และฟิลด์ต่อไปนี้ โดยระบุรายการฟิลด์ที่ส่งได้ทุกระดับ ไม่คัดลอก raw object หรือ internal detail response:

| กลุ่ม | ฟิลด์ |
| --- | --- |
| `demographics` | `citizen_id`, `birth_date`, `gender`, `age`, `application_date`, `last_updated` |
| `contact` | `phone`, `phone_masked`, `email`, `email_masked`, `registered_address`, `current_address` |
| `social` | `facebook_url`, `line_id`, `line_url` |
| `guardian` | `name`, `phone`, `phone_masked`, `relationship` ตามข้อมูลสรุปที่มี |
| `profile.personal` | `nationality_code/label`, `religion_code/label`, `occupation_code/label`, `target_group_code/label`, `height_cm`, `weight_kg` |
| `profile.family` | `father`, `mother`, `guardian` แต่ละคนมี `name`, `occupation_code/label`, `income`, `status_code/label`; รวม `siblings`, `studying_siblings`, `marital_status_label` (สถานะสมรสบิดามารดา) |
| `profile.prior_education` | `qualification_code/label`, `graduation_year`, `school`, `province`, `province_label` |

ฟิลด์ที่ไม่มีข้อมูลคืน `null` ค่า `0` ยังคงเป็นศูนย์ ไม่แทนที่ที่อยู่ปัจจุบันด้วยที่อยู่ทะเบียน และคำนวณอายุจากวันเกิดตามกติกาเดิม ระบบอ่านอีเมลจริงจากแหล่งข้อมูลเดิมเมื่อมี ส่วน `email_masked` เป็นค่าแสดงแบบปิดบางส่วน ฟิลด์วันใช้รูปแบบเดียวกับข้อมูลภายใน เช่น `01/01/2550` ชื่อ/รหัสกลุ่มและข้อมูลติดต่อเป็นข้อมูลส่วนบุคคล ต้องเก็บ response ตามขอบเขตระบบปลายทางที่ได้รับอนุญาต

metadata ของ endpoint นี้กำหนด:

```json
{
  "data_classification": "personal_data_sensitive",
  "sensitive_identifiers_included": true,
  "citizen_id_included": true,
  "profile_included": true,
  "read_only": true
}
```

`data.demographics.citizen_id` คืนเลขบัตรประชาชนของนักศึกษาแบบเต็มจากข้อมูลหลัก `Student.citizenId` เป็น string (คงเลขศูนย์นำหน้า) หรือ `null` หากแหล่งข้อมูลไม่มีค่าที่ใช้ได้ ตามคำขอล่าสุด ไม่ต้องส่ง query parameter เพิ่ม `meta.citizen_id_included: true` ระบุว่า endpoint นี้เปิดฟิลด์เลขบัตรแล้ว ส่วน `sensitive_identifiers_included: true` ครอบคลุมทั้งเลขบัตรและข้อมูลติดต่อ เลขบัตรของญาติ/ผู้ปกครอง, `citizen_id_masked`, `cardid` และ raw/source fields ยังไม่ถูกส่งออก และ endpoint อื่นไม่เพิ่มเลขบัตรประชาชน

อำเภอถูกกำหนดจาก token เสมอ รวมถึงเจ้าของ role `super_admin`; นักศึกษานอกอำเภอหรือไม่พบข้อมูลตอบ `404` ไม่รับ `district_id`/`X-District-Id` และปฏิเสธ browser `Origin` ตามเดิม รองรับ header สำรอง `X-Student-Data-Token` พร้อม expiry/revocation/owner/district checks, rate limit และ `Cache-Control: private, no-store` เช่นเดียวกับ endpoint เดิม

### ผู้สำเร็จการศึกษาแยกตามภาคเรียน

```bash
curl --fail-with-body \
  -H 'Accept: application/json' \
  -H 'Authorization: Bearer sdl_student_...' \
  'https://example.com/SDL_school/api/v1/integrations/student-data/graduates?term=1%2F2569&page=1&per_page=100'
```

ใช้ token เดิมที่มี `student-data:read` ได้ ไม่ต้องออก token ใหม่หรือเพิ่ม migration สำหรับ endpoint นี้ อำเภอถูกกำหนดจาก token รวมถึง token ของ `super_admin` และใช้ rate limit/การเพิกถอน/การตรวจสถานะเจ้าของและอำเภอแบบเดียวกับ `/students` รองรับ `X-Student-Data-Token` เป็น header สำรองตามระบบเดิม

| Parameter | ค่า |
| --- | --- |
| `term` | ภาคเรียนที่จบ เช่น `1/2569` หรือ `2/2568`; ไม่ส่งจะใช้ภาคเรียนที่จบล่าสุดที่พบในชุดนำเข้าของอำเภอ |
| `level` | `1` ประถมศึกษา, `2` มัธยมศึกษาตอนต้น, `3` มัธยมศึกษาตอนปลาย |
| `group` | รหัสหรือชื่อกลุ่มตรงตัว; หากไม่มีตารางกลุ่มจะค้นได้เฉพาะรหัส |
| `search` | ค้นบางส่วนจากรหัสนักศึกษา ชื่อ นามสกุล หรือรหัสกลุ่ม ไม่ค้นเลขบัตรประชาชน |
| `page` | ตั้งแต่ `1` ขึ้นไป; เกินหน้าสุดท้ายคืน `data: []` |
| `per_page` | `1-100`, ค่าเริ่มต้น `25` |

ข้อมูลนำเข้าอ่านจาก batch ล่าสุดที่เชื่อมกับประวัตินำเข้าสำเร็จของอำเภอโดยตรง จึงรวมผู้จบย้อนหลังที่ไม่อยู่ในรายชื่อนักศึกษาปัจจุบัน คัดเฉพาะ `fin_cause` (หรือ `fincause`) เท่ากับ `1` และเทียบภาคเรียนจาก `fin_sem`, `fin_sem2` หรือ `finsem` ตามคอลัมน์ที่มี รองรับรูปแบบภาคเรียนต้นทาง เช่น `69/1` โดยคืนรูปแบบมาตรฐาน `1/2569` รายการที่ไม่มีคอลัมน์ยืนยันสถานะจบหรือภาคเรียนจะไม่ถูกนับเป็นผู้จบ

ตัวอย่าง response (ย่อ metadata ทั่วไป):

```json
{
  "data": [
    {
      "code": "6650100001",
      "name": { "full_name": "นายผู้เรียน ตัวอย่าง" },
      "level": { "id": 3, "label": "มัธยมศึกษาตอนปลาย" },
      "group": { "code": "G-01", "name": "กลุ่มตัวอย่าง" },
      "graduation_term": "1/2569",
      "transcript_series": "นก",
      "transcript_number": "223012",
      "transcript_group": "00001",
      "certificate_number": "53120000212",
      "transcript_date": "2012-03-30",
      "graduation_date": "2012-03-30"
    }
  ],
  "meta": {
    "api_contract": "student-data-v1",
    "read_only": true,
    "sensitive_identifiers_included": false,
    "terms": ["1/2569", "2/2568"],
    "selected_term": "1/2569",
    "pagination": {
      "current_page": 1,
      "per_page": 100,
      "total": 1,
      "last_page": 1,
      "from": 1,
      "to": 1
    }
  }
}
```

ฟิลด์เอกสารอ่านจากตาราง STUDENT ของ batch ล่าสุด: `transcript_series` = `trnseries`, `transcript_number` = `trnrun`, `transcript_group` = `trngrp`, `certificate_number` = `certnum`, `transcript_date` = `trscp_date` และ `graduation_date` = `fin_date` เลขเอกสารเป็น string เพื่อคงเลขศูนย์นำหน้า วันที่เป็น ค.ศ. รูปแบบ `YYYY-MM-DD` เมื่อไม่มีคอลัมน์ ไม่มีค่า หรือวันที่ไม่ถูกต้องจะคืน `null` โหมด demo คืน `null` ทั้งหกฟิลด์ ไม่อ่านตารางสำรอง `fnshstd.dbf` และไม่สร้างหรือเดาข้อมูลที่ขาด

เรียงตามชื่อ นามสกุล รหัสนักศึกษา และระดับ รวมทั้งสามระดับก่อนแบ่งหน้าที่ฐานข้อมูล `meta.terms` เป็นภาคเรียนที่จบที่พบจริงทั้งหมดในชุดนำเข้าของอำเภอ ไม่เปลี่ยนตามตัวกรองระดับ/กลุ่ม/คำค้น หากไม่มีข้อมูลในภาคเรียนที่ขอจะได้ HTTP `200`, `data: []` และ `total: 0` หากไม่มีข้อมูลผู้จบเลยและไม่ส่ง `term` จะได้ `terms: []` และ `selected_term: null`

ข้อมูลย้อนหลังมีได้เท่าที่ชุดนำเข้าล่าสุดยังเก็บไว้ ชื่อและกลุ่มเป็นค่าจากชุดนำเข้าปัจจุบัน ไม่ใช่ snapshot ของภาคเรียนที่จบ โหมด demo ใช้ข้อมูลจำลองของรายงานเดิม โดยใช้ `currentTerm` แทนภาคเรียนที่จบ; ตัวเลือกภาคเรียนอาจรวมช่วงย้อนหลังของ demo

### ตัวกรองรายชื่อนักศึกษา

| Parameter | ค่า |
| --- | --- |
| `search` | รหัสนักศึกษา ชื่อ หรือตัวระบุกลุ่ม ไม่ค้นจากเลขบัตรประชาชน |
| `level` | `1`, `2`, `3` |
| `group` | รหัสหรือชื่อกลุ่ม |
| `term` | รูปแบบ `1/2569` หรือ `2/2569` |
| `sort` | `name`, `code`, `gpax`, `credits`, `kpch_hours` |
| `direction` | `asc`, `desc` |
| `page` | ตั้งแต่ `1` ขึ้นไป |
| `per_page` | `1-100`, ค่าเริ่มต้น `25` |

หน้าที่เกิน `last_page` จะคืน `data: []` โดยคง `current_page` ตามที่ร้องขอ เพื่อให้ตัวดึงข้อมูลหยุดได้โดยไม่วนซ้ำหน้าสุดท้าย

Endpoint เกรด กพช. คุณธรรม และรายวิชารองรับ `term` รูปแบบเดียวกัน และแบ่งหน้าด้วย `page`/`per_page` ค่าเริ่มต้น `100` สูงสุด `500` หากไม่ส่ง `term` จะอ่านข้อมูลทุกภาคเรียนที่มีในชุดนำเข้าปัจจุบันแล้วแบ่งหน้า

### ตัวอย่างรายวิชาที่ลงทะเบียน

```bash
curl --fail-with-body \
  -H 'Accept: application/json' \
  -H 'Authorization: Bearer sdl_student_...' \
  'https://example.com/SDL_school/api/v1/integrations/student-data/students/6650100001/subjects?term=1%2F2569&page=1&per_page=100'
```

Response แต่ละรายวิชามี `code` เป็นรหัสวิชาและ `name` เป็นชื่อรายวิชา:

```json
{
  "data": {
    "student": {
      "code": "6650100001",
      "name": { "full_name": "นายสมชาย ตัวอย่าง" }
    },
    "items": [
      {
        "student_code": "6650100001",
        "code": "ทช11001",
        "name": "เศรษฐกิจพอเพียง",
        "credits": 1,
        "type": "compulsory",
        "term": "1/2569",
        "registration_status": "registered",
        "is_transferred": false,
        "grade": null,
        "exam_attended": false
      }
    ],
    "summary": {
      "subject_count": 1,
      "total_credits": 1,
      "transferred_subjects": 0,
      "passed_subjects": 0
    }
  },
  "meta": {
    "api_contract": "student-data-v1",
    "term": "1/2569",
    "pagination": {
      "current_page": 1,
      "per_page": 100,
      "total": 1,
      "last_page": 1,
      "from": 1,
      "to": 1
    }
  }
}
```

`registration_status` อาจเป็น `registered`, `passed`, `needs_improvement` หรือ `transferred` ตามข้อมูลในชุดนำเข้า

## รูปแบบ response

ตัวอย่างข้อมูลนักศึกษา:

```json
{
  "data": {
    "code": "6650100001",
    "name": {
      "prefix": "นาย",
      "first_name": "สมชาย",
      "last_name": "ตัวอย่าง",
      "full_name": "นายสมชาย ตัวอย่าง"
    },
    "district": { "id": 1, "name": "อำเภอเสนา" },
    "level": { "id": 2, "label": "มัธยมศึกษาตอนต้น" },
    "group": { "code": "SENA-M2-A", "name": "กลุ่ม ม.ต้น A" },
    "enrollment_term": "1/2568",
    "current_term": "1/2569",
    "status": { "code": "studying", "label": "กำลังศึกษา" },
    "academic": {
      "gpax": 3.25,
      "credits_earned": 32,
      "credits_current": 38,
      "credits_required": 56,
      "compulsory_credits_earned": 24,
      "compulsory_credits_required": 40,
      "elective_credits_earned": 8,
      "elective_credits_required": 16,
      "kpch_hours": 120,
      "moral_result": "ดี"
    }
  },
  "meta": {
    "api_contract": "student-data-v1",
    "data_classification": "personal_educational_data",
    "sensitive_identifiers_included": false,
    "authentication": "bearer_token"
  }
}
```

Endpoint ข้อมูลการเรียนคืน envelope เดียวกัน โดย `data.student` ใช้ student allowlist ข้างต้น, `data.items` เป็นรายการ และ `data.summary` เป็นค่าสรุปของหมวดนั้น

ค่า `status.code` ที่มาจากข้อมูล production คือ `studying`, `graduated`, `transferred` หรือ `inactive`

## Status codes และ rate limit

ทุก endpoint ตรวจ `student-data:read` เจ้าของบัญชีและอำเภอของ client ก่อนตรวจสิทธิ์เฉพาะงาน ใช้ตารางนี้แยกสาเหตุจากขั้นตอนที่ทำอยู่

| ขอบเขต | `401` | `403` | `429` และค่าเริ่มต้นต่อนาที |
| --- | --- | --- | --- |
| ก่อนเข้าถึงทุกบริการ | ไม่มี token, token ผิด หมดอายุ หรือถูกเพิกถอน ขาด `student-data:read` เจ้าของบัญชีไม่ผ่านเงื่อนไข หรืออำเภอปิด | คำขอมี browser `Origin` | ยืนยัน client ไม่ผ่าน 20 ครั้งต่อ IP แล้วจำกัดคำขอถัดไป |
| อ่านข้อมูลนักศึกษาและทะเบียนรายวิชา | ตามเงื่อนไขร่วม | ตามเงื่อนไขร่วม | ใช้งบร่วม 60 คำขอต่อ client |
| SENA Learning · `POST /learning-student-authenticate` | ตามเงื่อนไขร่วม | ขาด `sena-learning:authenticate` | งบแยก 6,000 คำขอต่อ client |
| SENA Care · `GET /teachers`, `GET /groups` | ตามเงื่อนไขร่วม | ขาด `sena-care:teachers` | ใช้งบร่วม 60 คำขอต่อ client |
| SENA Care · `POST /teacher-authenticate` | รวมถึงกรณียืนยันบัญชีครูไม่ผ่าน | ขาด `sena-care:authenticate` | ใช้งบร่วม 60 คำขอต่อ client และจำกัดการยืนยันครูที่ผิดพลาด 5 ครั้งต่อบัญชีในอำเภอ และ 60 ครั้งต่อ IP |

เมื่อได้รับ `429` ให้รอตาม `Retry-After` ก่อนลองอีกครั้ง ค่าเริ่มต้นข้างต้นอ้างอิง [การตั้งค่า](../config/system_data.php) และ [ตัวจำกัดอัตรา](../app/Providers/AppServiceProvider.php) แต่ละเครื่องอาจกำหนดต่างกัน จึงควรตรวจค่าที่ผู้ดูแลระบบอนุมัติไว้

| การตั้งค่า | คำขอที่ใช้ |
| --- | --- |
| `STUDENT_DATA_API_AUTH_RATE_LIMIT_PER_MINUTE` | การยืนยัน client ไม่ผ่านต่อ IP |
| `STUDENT_DATA_API_RATE_LIMIT_PER_MINUTE` | งบร่วมต่อ client ของทุกบริการยกเว้นการยืนยันผู้เรียนผ่าน SENA Learning |
| `LEARNING_AUTH_RATE_LIMIT_PER_MINUTE` | งบต่อ client สำหรับการยืนยันผู้เรียนผ่าน SENA Learning เท่านั้น |

สถานะอื่นที่ใช้ในสัญญา

- `200` สำเร็จ รวมถึงกรณีมีนักศึกษาแต่ไม่มีรายการในภาคเรียนที่เลือก
- `404` ไม่พบนักศึกษาในอำเภอของ token หรือรหัสกำกวม สำหรับ SENA Learning รวมถึงผู้ที่ไม่ได้กำลังศึกษาและบัญชีนักศึกษาที่ถูกปิด
- `422` รูปแบบข้อมูลไม่ถูกต้อง หรือพยายามเปลี่ยนอำเภอผ่าน header หรือ query

## ขอบเขตข้อมูล

- รายชื่อนักศึกษาเป็น roster ปัจจุบันของชุดนำเข้าสำเร็จล่าสุด ไม่ใช่ทะเบียนย้อนหลังทั้งหมด
- เกรด กพช. คุณธรรม และรายวิชาถูกอ่านจากชุดนำเข้าเดียวกันภายในอำเภอของ token
- ไม่มี fallback ไปชุดเก่า อำเภออื่น หรือฐานข้อมูลภายนอก
- หากรหัสนักศึกษากำกวม ระบบจะไม่เดาข้อมูลและตอบ `404`
- Live MySQL response time และ query plan บนปริมาณข้อมูล production ยัง `Not verified`

## เข้าสู่ระบบ SENA Learning

`POST /api/v1/integrations/student-data/learning-student-authenticate` รับ JSON `{"citizen_id":"<13 digits>"}` ผ่าน HTTPS จาก backend เท่านั้น ใช้ Bearer token ที่ออกโดย `php artisan system:create-student-api-token <admin> --name=sena-learning --sena-learning` (super admin ระบุ `--district-code` เพิ่ม) token ต้องมี `student-data:read` และ `sena-learning:authenticate` จำกัดนักศึกษาเฉพาะอำเภอของ token เมื่อสำเร็จระบบคืน `data` เฉพาะรหัสนักศึกษา ชื่อ กลุ่ม อำเภอ และระดับ โดยไม่ส่งเลขบัตรคืนหรือสร้าง session และส่ง `Cache-Control: private, no-store` ตั้ง token ที่ฝั่ง SENA Learning ใน `config/student_api.php` เป็น `sdl_auth_token` โดยไม่เปิดเผย token

### ขอบเขตการทดสอบ SENA Learning

การยืนยันผู้เรียนตรวจชุดนำเข้าล่าสุด รุ่นนักศึกษา ความซ้ำ อำเภอ และสถานะบัญชี การค้นหาแบบ `REGEXP` เพื่อรองรับรูปแบบเลขประจำตัวเดิมอาจต้องอ่านทั้งตาราง [ชุดทดสอบ API](../tests/Feature/Students/StudentDataIntegrationApiTest.php) มีกรณีเรียก 1,000 ครั้งตามลำดับ ส่วนความจุเมื่อใช้งานพร้อมกันยังต้องวัดในสภาพแวดล้อมปลายทาง ให้ระบบคู่เชื่อมต่อจัดคิวและเว้นช่วงซ้ำตามหัวข้อ Status codes และ rate limit
