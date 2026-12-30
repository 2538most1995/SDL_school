# Sena Care School Laravel

## ค้นหาบัญชีและติดตามงานนำเข้า

`GET /api/v1/admin/users` รองรับ `search`, `role`, `page` และ `per_page` (1–1,000 ค่าเริ่มต้น 25) ใช้ `meta.pagination` สำหรับจำนวนที่ตรงตัวกรองและหน้าถัดไป ส่วน `meta.summary` รวมทุกบัญชีที่ผู้ดูแลมีสิทธิ์เห็นในพื้นที่ที่เลือก

เมื่อกลับมาที่หน้านำเข้า ระบบเรียก `GET /api/v1/admin/imports/jobs/latest` ของผู้ส่งและอำเภอปัจจุบัน แล้วติดตาม `GET /api/v1/admin/imports/jobs/{job}` จนเสร็จ หากสถานะหมดอายุ ให้ตรวจชุดข้อมูลปัจจุบันก่อนส่ง ZIP ซ้ำ

ใช้โค้ดฝั่งเว็บ ไฟล์ `public/build` และ queue worker รุ่นเดียวกัน ให้เว็บและ worker อ่านแคชชุดเดียวกัน งานที่ส่งก่อนปรับรุ่นอาจไม่มีข้อมูลผู้ส่งในแคช จึงควรรอให้งานเดิมเสร็จก่อนสลับรุ่น การเปลี่ยนแปลงนี้ไม่มีการเพิ่มตารางหรือคอลัมน์

## คะแนนปลายภาคเฉลี่ยรายวิชา (8 ธันวาคม 2569)

เข้าเมนู **คะแนน → คะแนนปลายภาคเฉลี่ยรายวิชา** แล้วเลือกภาคเรียนเดียวหรือทุกภาคเรียน กรองระดับชั้น (ประถมศึกษา ม.ต้น ม.ปลาย หรือทุกระดับ) และเลือกดูวิชาบังคับ วิชาเลือก หรือทุกประเภท ตารางแสดงจำนวนผู้มีคะแนนสอบและค่าเฉลี่ยแยกตามภาคเรียน ระดับ และรหัสวิชา สามารถคลิกหัวคอลัมน์เพื่อเรียงลำดับจากมากไปน้อยหรือน้อยไปมากได้ และกดปุ่ม **เปรียบเทียบผลการเรียน** เพื่อเทียบ 2 ภาคเรียน (เช่น `2/2568` เทียบ `1/2569`) พร้อมคอลัมน์จำนวนผู้สอบและค่าเฉลี่ยของทั้ง 2 ภาคเรียนที่กดเรียงลำดับได้ รวมถึงแถบสรุปและกรองรายวิชาที่สูงกว่า ต่ำกว่า เท่ากัน หรือมีเฉพาะภาคเรียนเดียว รายงานใช้ค่าเริ่มต้นตามระดับและกลุ่มเรียนที่เลือกบนหน้าคะแนน และใช้สิทธิ์อำเภอและกลุ่มเรียนของบัญชีที่เปิดรายงาน

รายงานอ่านคะแนนปลายภาคจากชุด ITW ที่นำเข้าสำเร็จล่าสุด คิดค่าเฉลี่ยจากรายการลงทะเบียนปกติที่มีคะแนนตัวเลข รวมคะแนนศูนย์ที่บันทึกไว้ และตัดรายการเทียบโอน สอบซ่อม ขาดสอบ และไม่มีสิทธิ์สอบ ใช้ข้อมูลคะแนน ITW เป็นหลักฐานสำหรับรายงานนี้ หลังดึง Git ให้ใช้ build ที่แนบและรัน `php artisan optimize:clear` ใน `laravel-app` โดยไม่ต้องนำเข้าข้อมูลซ้ำ

## API ข้อมูลส่วนบุคคลพร้อมเลขบัตรประชาชน (7 พฤศจิกายน 2569)

เพิ่ม `GET /api/v1/integrations/student-data/students/{รหัสนักศึกษา}/profile` สำหรับ backend ภายนอก ใช้ token เดิมที่มี `student-data:read` และรับ `level=1|2|3` เพื่อแยกรหัสซ้ำ ส่งข้อมูลส่วนบุคคล ที่อยู่ โทรศัพท์ อีเมล social ครอบครัว และการศึกษาเดิมตามที่แหล่งข้อมูลมี พร้อมเลขบัตรประชาชนของนักศึกษาแบบเต็มที่ `data.demographics.citizen_id` ตามคำขอล่าสุด คืน `null` หากไม่มีข้อมูล จำกัดอำเภอตาม token แม้เป็น super admin ไม่เพิ่ม migration และไม่ต้องออก token ใหม่ หลังดึง Git รัน `php artisan optimize:clear` ดูรายละเอียดฟิลด์/ตัวอย่างที่ [docs/student-data-api.md](docs/student-data-api.md)

## API ผู้สำเร็จการศึกษาแยกภาคเรียน (7 พฤศจิกายน 2569)

เพิ่ม `GET /api/v1/integrations/student-data/graduates?term=1%2F2569&page=1&per_page=100` สำหรับ backend ภายนอก ใช้ token เดิมที่มี `student-data:read` และอำเภอเดิม กรอง `level`, `group`, `search` ได้; ไม่ระบุ `term` จะใช้ภาคเรียนที่จบล่าสุดจากชุดนำเข้าสำเร็จของอำเภอ คืนรายชื่อพร้อม `graduation_term`, ตัวเลือกภาคเรียน และข้อมูลแบ่งหน้า โดยไม่ส่งเลขบัตรประชาชนหรือข้อมูลติดต่อ ไม่เพิ่ม migration และไม่ต้องออก token ใหม่ หลังอัปเดตโค้ดให้รัน `php artisan optimize:clear` ดูตัวอย่าง request/response ที่ [docs/student-data-api.md](docs/student-data-api.md)

## แก้ header ตามรายงาน ZAP (6 พฤศจิกายน 2569)

ใช้ CSP nonce แยกทุก response สำหรับ Vite, Material UI และหน้าพิมพ์ แทน `unsafe-inline` ใน `script-src`/`style-src` พร้อมป้องกัน inline event handler และไม่ cache หน้า HTML ที่มี nonce/CSRF ส่วน `style-src-attr 'unsafe-inline'` ยังจำเป็นสำหรับตำแหน่ง/ขนาดของ Material UI การปรับนี้ไม่เปลี่ยน Bearer token, `X-Student-Data-Token`, CORS, endpoint, query, JSON หรือสิทธิ์อำเภอของ API เชื่อมต่อเว็บไซต์อื่น ไม่เพิ่ม migration และไม่ต้องออก token ใหม่

หลังดึง Git ให้ใช้ build ที่แนบใน Git แล้วรัน `php artisan optimize:clear` หาก build เองให้ใช้ `npm ci`, `npm run typecheck`, `npm run build` ตั้ง production เป็น `APP_DEBUG=false` และรักษา session cookie แบบ HttpOnly ส่วน `XSRF-TOKEN` อ่านจาก JavaScript ได้ตามกลไก CSRF ของ Laravel จึงไม่ควรเปลี่ยนเพื่อปิดคำเตือนเพียงอย่างเดียว

`.htaccess` ในโครงการและ `public` เพิ่ม `X-Content-Type-Options: nosniff` และ HSTS เมื่อ HTTPS สำหรับ Apache ถ้า Plesk/nginx ส่ง static โดยไม่ผ่าน Apache ต้องตั้งสอง header นี้ใน **location ของ `/SDL_school/build/` บน HTTPS vhost** โดยรักษา alias/root และชนิด MIME เดิม ห้ามเพิ่ม CSP ทับ HTML ที่มี nonce หรือเพิ่ม CORS wildcard และห้ามคัดลอกกฎไปยัง parent ของทุกเว็บไซต์ ตรวจ `nginx -t` ก่อน reload ตามกระบวนการโฮสติ้ง HSTS เป็นนโยบายทั้ง hostname แม้ส่งจาก path ย่อย ค่า `max-age=31536000; includeSubDomains` รอบนี้คงเท่าที่แอปส่งอยู่เดิม ไม่ใช่นโยบายที่จำกัดผลได้ด้วย path

รายงานเดิมพบ `https://krumost.com/robots.txt` ตอบ Apache 500 และ ErrorDocument ล้มซ้ำที่รากโดเมน ซึ่งอยู่นอก `/SDL_school` แก้บนโฮสติ้งวันที่ 6 พฤศจิกายน 2569 โดยเพิ่มไฟล์ `/httpdocs/robots.txt` จริงเป็นข้อความสองบรรทัด `User-agent: *` และ `Disallow:` เช่นเดียวกับไฟล์ public ของแอป คำขอจึงไม่ตกเข้า fallback เก่าของโดเมนหลัก และตรวจได้ HTTP 200, `text/plain` แล้ว ไม่แก้ `.htaccess` รวม, vhost, API หรือฐานข้อมูล หน้าเข้าสู่ระบบ SDL School และเว็บข้างเคียงสองระบบยังตอบ 200 ส่วน API ที่ไม่มี token ยังคง 401 ไฟล์นี้อยู่นอก repository ของ SDL School จึงต้องรักษาไว้ที่ document root ของโฮสติ้ง กฎ fallback สำหรับ URL อื่นและ header ของ nginx ยังไม่ได้เปลี่ยน และยังต้องสแกนยืนยันหลัง deploy โค้ด security รอบก่อน

## กิจกรรมรายวิชาและเนื้อหาภายใน (30 ตุลาคม 2569)

ห้องเรียนออนไลน์ใช้ลำดับ **เลือกวิชา → เลือกกิจกรรม → คลิปวิดีโอ / ใบความรู้ / ใบงาน / แบบทดสอบ** ครูเพิ่ม แก้ไข และลบกิจกรรมที่ยังว่างได้เฉพาะกลุ่มตนเอง เก็บฉบับร่างก่อนเผยแพร่ได้ เนื้อหาและคะแนนเดิมอยู่ในการ์ด **บทเรียนและงานเดิม** หลังดึง Git ให้รัน `php artisan migrate --force` สำหรับ migration `2026_10_30_000043_create_classroom_units.php` และ `php artisan optimize:clear` ภายใน `laravel-app` ใช้ production build ที่แนบใน Git สำรองฐานข้อมูลตามขั้นตอน deploy ปกติก่อน migration รอบพัฒนาไม่ได้รันกับฐานข้อมูลจริง ดู [คู่มือห้องเรียนออนไลน์](docs/online-classroom.md)

## เปิดอ่านครั้งเดียวและกู้ปกหน้าแรก (29 ตุลาคม 2569)

แผนที่แนบ PDF เปิดอ่านในระบบได้ทันที แม้มีลิงก์ OneDrive/Google Drive อยู่ด้วย ส่วนรายการที่มีเฉพาะลิงก์และไม่มี viewer ที่รองรับจะเปิดต้นทางโดยตรง ไม่ผ่านหน้าคั่น กรณีปกเดิมสูญหายแต่ยังมี PDF ระบบสร้างปกหน้าแรกในเบราว์เซอร์สำรองได้ รอบนี้ให้นำ production build ที่แนบใน Git ขึ้นพร้อม source ไม่มี migration เพิ่ม ลิงก์คลาวด์ที่ไม่เปิดเผยปกยังแนบ PDF สำเนาในแผนเดิมเพื่อสร้างปกและอ่านในระบบได้ โดยคงลิงก์เดิม ดู [docs/lesson-plans.md](docs/lesson-plans.md)

## แก้บันทึกแผนการสอน HTTP 500 บนฐานเดิม (29 ตุลาคม 2569)

แก้กรณีฐานเดิมบังคับคอลัมน์ `subject` แต่โค้ดใหม่ส่ง `subject_code` โดยบันทึกฟิลด์เดิมและฟิลด์ปัจจุบันใน transaction เดียวกัน รองรับแผนรวมทุกระดับและลิงก์ OneDrive พร้อมตรวจชื่อแผนตามความยาวที่ฐานรองรับ หลังอัปเดต Git ให้ deploy โค้ดใหม่ รอบแก้นี้ไม่มี migration เพิ่มและไม่ต้อง build frontend ใหม่ หากยังไม่เคยอัปเดตเอกสาร/แผนรวม ให้รัน migrations ตามหัวข้อด้านล่างก่อนใช้งาน ดู [docs/lesson-plans.md](docs/lesson-plans.md)

## แผนรวมทุกวิชาแยกตามระดับ (29 ตุลาคม 2569)

เพิ่มตัวเลือก **แผนรวมทุกวิชา** สำหรับประถม ม.ต้น และ ม.ปลาย แยกจาก **แผนรายวิชา** โดยไม่ต้องกรอกรหัสวิชา เลือกระดับ/ภาคเรียนแล้วแนบลิงก์หรือ PDF ได้ตามเดิม พร้อมปกจากหน้าแรกและตัวกรองประเภท/ระดับ หลังดึง Git ให้รัน `php artisan migrate --force` เพื่อเพิ่ม `plan_scope` จาก migration `2026_10_29_000039_add_scope_to_lesson_plans.php` แล้ว `php artisan optimize:clear` และใช้ build ที่แนบใน Git แผนเดิมคงเป็นแผนรายวิชา ดู [docs/lesson-plans.md](docs/lesson-plans.md)

## ชั้นเอกสารแผนการสอน (29 ตุลาคม 2569)

หน้าแผนการสอนรองรับลิงก์ HTTP/HTTPS รวม Google Drive, OneDrive/SharePoint หรืออัปโหลด PDF ไม่เกิน 20 MB แสดงเป็นการ์ดพร้อมปกจากหน้าแรกของ PDF และจำนวนหน้าจริง ลิงก์คลาวด์ที่ไม่เปิดเผยปกแนบ PDF สำเนาเพิ่มเพื่อสร้างปกและอ่านสำรองได้ โดยยังเปิดลิงก์เดิม ไม่มีการเชื่อมบัญชีคลาวด์หรือเปลี่ยนสิทธิ์แชร์ หลังดึง Git **ต้องรัน `php artisan migrate --force` และ `php artisan optimize:clear`** ภายใน `laravel-app` แล้วใช้ build ที่แนบไว้ การ build เองใช้ Node.js 22.13+ พร้อม `npm ci` และ `npm run build` เอกสารเดิมยังอยู่ครบ ดู [docs/lesson-plans.md](docs/lesson-plans.md)

## รวมงานและสื่อเข้าห้องเรียนออนไลน์ (29 ตุลาคม 2569)

นำเมนู **งานและการส่งงาน** และ **คลังสื่อ** ออกจาก sidebar/เมนูหน้าแรกนักศึกษาแล้ว ใช้ห้องเรียนออนไลน์เป็นทางเข้าร่วม: คลิปและเอกสารเดิมอยู่ในหมวดคลิป/ใบความรู้ ส่วนใบงานมีปุ่ม **ตอบออนไลน์** และ **ส่งไฟล์ / ลิงก์** พร้อมประวัติส่งงาน ตรวจงาน คะแนน และความเห็นเดิม ลิงก์เก่าเปลี่ยนเข้าห้องเรียนโดยอัตโนมัติ สื่อที่ไม่มีวิชาในภาคเรียนปัจจุบันเปิดได้ใน **สื่อเพิ่มเติม** ภายในห้องเรียน ไม่คัดลอกหรือลบข้อมูล และไม่เพิ่ม migration หลังดึง Git ใช้ production build ที่แนบแล้วรัน `php artisan optimize:clear` ดูรายละเอียดที่ [docs/online-classroom.md](docs/online-classroom.md)

## แก้หน้าห้องเรียนเปิดไม่สำเร็จ (29 ตุลาคม 2569)

แก้พาธไฟล์ CSS/JS ที่โหลดภายหลังและฟอนต์ให้สัมพันธ์กับตำแหน่งติดตั้ง รองรับ `/SDL_school/` โดยไม่เรียกผิดไปยัง `/build/` ที่รากโดเมน ไฟล์ production build ที่แก้แล้วแนบใน Git หลังอัปเดตเซิร์ฟเวอร์ให้รัน `php artisan optimize:clear` ภายใน `laravel-app` แล้วรีเฟรชหน้า การแก้ครั้งนี้ไม่เพิ่ม migration และไม่เปลี่ยนข้อมูลหรือสิทธิ์

## ห้องเรียนออนไลน์ (28 ตุลาคม 2569)

หน้าห้องเรียนปรับเป็นปุ่มเลือกระดับ **ประถม / ม.ต้น / ม.ปลาย** และการ์ดรายวิชา/กิจกรรม แยกหมวดคลิปวิดีโอออกจากใบความรู้ ครูนำเข้าข้อสอบจาก JSON หรือ Excel `.xlsx` ได้ พร้อมดาวน์โหลดเทมเพลต 5 ประเภทและตรวจตัวอย่างก่อนบันทึก รอบปรับ UI นี้ไม่เพิ่ม migration และไม่แก้ข้อมูลเดิม หลังดึง Git ใช้ build ที่แนบและรัน `php artisan optimize:clear` หากยังไม่เคยติดตั้งโมดูลห้องเรียน ให้รัน migration ด้านล่างด้วย

เพิ่มเมนู **ห้องเรียนออนไลน์** สำหรับใบความรู้ ใบงาน และแบบทดสอบ 5 ประเภท พร้อมภาพโจทย์ วิดีโอ YouTube และลิงก์ Google Drive/OneDrive แยกตามวิชาที่ลงทะเบียนและกลุ่มที่มีสิทธิ์ ครูตรวจอัตนัยพร้อมให้คะแนนและความเห็นได้ คะแนนส่วนนี้ไม่เขียนทับ ITW

หลัง deploy ให้รัน `php artisan migrate --force`, `php artisan optimize:clear` และ `npm run build` เปิด `SYSTEM_WRITES_ENABLED=true` เพื่อสร้างกิจกรรมและส่งคำตอบ การพัฒนาไม่ได้รัน migration กับฐานข้อมูลจริง ดูวิธีใช้ ข้อจำกัดการส่งหนึ่งครั้ง และการจัดการไฟล์ที่ [docs/online-classroom.md](docs/online-classroom.md)

ส่วน **จัดการระบบ → เมนูนักศึกษา → เพิ่มลิงก์** รองรับปุ่มที่ลิงก์ไปหน้าภายในระบบสำหรับนักศึกษา หรือ URL เว็บไซต์ภายนอกแบบ HTTP/HTTPS ซึ่งเปิดในแท็บใหม่ ลิงก์ที่เพิ่มแก้ชื่อ คำอธิบาย ลำดับ เปิด–ซ่อน และลบได้ แล้วกด **บันทึกเมนูนักศึกษา** ไม่ต้องเพิ่ม migration หากมี `districts.student_menu_preferences` แล้ว หน้า **ผลการเรียนของฉัน** ของนักศึกษาแสดงข้อมูลในตารางโดยไม่มีคอลัมน์เปิดรายละเอียด ส่วนหน้าของครู/ผู้ดูแลใช้งานตามเดิม หลัง deploy ใช้ไฟล์ build ใน Git และรัน `php artisan optimize:clear`.

การปรับวันที่ 15 ตุลาคม 2569: หน้ารายงานที่เลือกดูรายวิชา/รายคนจะเริ่มต้นที่ **ดูเป็นรายคน** และมีหน้า **จัดการระบบ → เมนูนักศึกษา** ให้ admin/super admin เปิด–ซ่อน เรียงลำดับ แก้ชื่อและคำอธิบายปุ่มในส่วน **เมนูการใช้งาน** บนหน้าแรกนักศึกษา แยกตามอำเภอ หลัง deploy ให้รัน `php artisan migrate --force` เพื่อเพิ่ม JSON `districts.student_menu_preferences` แล้วรัน `php artisan optimize:clear` และ `npm run build` (หรือใช้ไฟล์ build ที่แนบใน Git) ก่อน migration หน้าแรกยังแสดงเมนูเริ่มต้นได้ แต่ยังบันทึกการจัดเมนูไม่ได้ การซ่อนปุ่มไม่เปลี่ยนสิทธิ์เข้าใช้งานฟีเจอร์

ระบบใช้ Laravel 13 + React 19 + TypeScript และเก็บข้อมูลทั้งหมดในฐานข้อมูลของ deployment นี้ผ่านค่า `DB_*` เท่านั้น ไม่มีการเรียก API หรือเปิด connection ไปยังเว็บไซต์/ฐานข้อมูล Sena Care School เดิม

## แหล่งข้อมูล

- ครู/ผู้ดูแลล็อกอินและจัดการบัญชีผ่านตาราง `users` ภายในระบบ
- นักศึกษาล็อกอินด้วยเลขบัตรประชาชน 13 หลักเพียงอย่างเดียว โดยตรวจว่าตรงกับนักศึกษาปัจจุบันเพียงหนึ่งรายการใน dynamic tables ของ ZIP/DBF ภายในฐาน `DB_*` เดียวกัน แล้วสร้างบัญชี session ภายในโดยไม่บันทึกเลขบัตรซ้ำใน `users`; รหัสนักศึกษายังคงใช้เชื่อมข้อมูลการเรียนภายในระบบ
- อำเภอ สิทธิ์ โปรไฟล์ theme branding audit และ queue อยู่ในฐานเดียวกัน
- งาน สื่อ แผนการสอน ปฏิทิน ตารางสอน และคะแนนใช้ตาราง `learning_*` ภายในระบบ
- นักศึกษา ผลการเรียน วิชา กพช. และคุณธรรมมาจาก ZIP/DBF ที่ผู้ดูแลนำเข้าผ่านระบบ แล้วสร้าง dynamic tables ในฐาน `DB_*`
- ชื่อจังหวัด อำเภอ และตำบลอ่านจาก `resources/data/thai_administrative_areas.csv` ที่ติดมากับ deployment
- หน้า React เรียกเฉพาะ `/api/v1/*` ของ Laravel แอปเดียวกัน และ Laravel HTTP client ปิดกั้น outbound request ที่ไม่ได้อนุมัติ

ชื่อ class/namespace บางส่วนยังมีคำว่า `Legacy` เพื่อรองรับรูปแบบไฟล์ DBF เดิม แต่ไม่มี database connection ชื่อ `legacy` หรือ `legacy_write`

## ติดตั้ง

ห้ามตั้ง `DB_*` ไปยังฐานข้อมูลเดิม และห้ามใช้ `migrate --seed` กับฐาน production เพราะ seeder เป็นข้อมูล demo

```bash
composer install --no-dev --optimize-autoloader
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate --force
npm run build
```

สร้างบัญชีผู้ดูแลแรก:

```bash
php artisan system:create-admin \
  --username=system.admin \
  --name="ผู้ดูแล ระบบ" \
  --district-code=sena \
  --district-name="อำเภอเสนา"
```

คำสั่งจะถามรหัสผ่านแบบซ่อนค่า หากต้องการผู้ดูแลทุกอำเภอให้ใช้ `--super-admin` และไม่ต้องระบุอำเภอ

สำหรับ Plesk Scheduled Task ซึ่งรับคำถามแบบโต้ตอบไม่ได้ ให้ส่ง `--no-interaction` โดยไม่ต้องส่งรหัสผ่าน ระบบจะสร้างรหัสผ่านชั่วคราวและแสดงใน output ครั้งเดียว:

```bash
php artisan system:create-admin \
  --username=system.admin \
  --name="ผู้ดูแล ระบบ" \
  --super-admin \
  --no-interaction
```

งาน `migrate` และ `system:create-admin` เป็นงานครั้งเดียว ให้ปิดหรือลบ Scheduled Task หลังทำสำเร็จ

## Environment production

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://example.com/SDL_school
ASSET_URL=https://example.com/SDL_school

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=sdl_school
DB_USERNAME=...
DB_PASSWORD=...

SENA_DATA_SOURCE=system
SENA_DEMO_MODE=false
SYSTEM_STUDENT_DATA_ENABLED=true
SYSTEM_WRITES_ENABLED=true
SYSTEM_IMPORT_QUEUE_CONNECTION=database
SYSTEM_DATABASE_SESSIONS=true
STUDENT_DATA_API_AUTH_RATE_LIMIT_PER_MINUTE=20
STUDENT_DATA_API_RATE_LIMIT_PER_MINUTE=60
```

หลังแก้ `.env` ให้รัน:

```bash
php artisan optimize:clear
php artisan migrate --force
npm run build
```

การอัปเดตลงทะเบียนเรียนรอบวันที่ 2 ตุลาคม 2569 เพิ่มการตรวจเพดานหน่วยกิตฝั่งหน้าเว็บและ API: ประถมศึกษา 14 หน่วยกิต หรือ 17 ในภาคเรียนสุดท้าย, มัธยมศึกษาตอนต้น 17/20 และมัธยมศึกษาตอนปลาย 23/26 รายชื่อแสดง `**` เมื่อหน่วยกิตที่ผ่านแล้วครบทั้งวิชาบังคับและวิชาเลือก; แสดง `*` เมื่อนักศึกษาสามารถลงทะเบียนวิชาใหม่และผ่านจนหน่วยกิตครบภายในเพดานภาคเรียนสุดท้าย แม้ยังไม่บันทึกวิชาใหม่ และไม่อนุญาตให้บันทึกเมื่อเกินเพดาน วิชาเทียบโอนไม่นับเป็นภาระหน่วยกิตของภาคเรียนนั้น หน้าผลการเรียนแสดง GPA แยกตามภาคเรียนและ GPAX สะสม ผู้ดูแล/ครูเลือกดู GPA แต่ละภาคเรียนในรายละเอียดนักศึกษาได้ เมนู **คะแนน** อ่านคะแนนย่อย 1–9, กลางภาค, ปลายภาค, รวม และเกรดจาก `GRADE.DBF` โดยตรง พร้อมแบ่งหน้าสำหรับชุดข้อมูลขนาดใหญ่ สิทธิ์ยังจำกัดตาม district/กลุ่มเดิม การอัปเดตนี้ไม่เปลี่ยน schema; หลัง deploy ให้รัน `php artisan optimize:clear` และ `npm run build`

หน้ารายงานผู้จบหลักสูตรเปิดดูรายวิชาและผลการเรียนย้อนหลังได้แม้ผู้จบไม่อยู่ใน roster ภาคเรียนปัจจุบัน โดยใช้รหัสนักศึกษาคู่กับระดับการศึกษาและคงสิทธิ์ district/กลุ่มเดิม เมนู **คะแนน** เพิ่มปุ่ม **เช็คการคำนวณจาก ITW** เพื่อตรวจผลรวมคะแนนย่อย คะแนนกลางภาค/ปลายภาค/รวม และเกรดตัวเลขแบบ read-only พร้อมแสดงเฉพาะรายการที่ควรกลับไปตรวจใน ITW ระบบไม่แก้ข้อมูลนำเข้า ตัวกรองคะแนนจะคงค่าที่เลือกไว้เมื่อปรับเงื่อนไขอื่น และมีปุ่ม **ล้างตัวกรอง** สำหรับกลับไปดูทุกภาคเรียน/ทุกระดับ/ทุกกลุ่ม/ทุกรายวิชา การอัปเดตนี้ไม่เปลี่ยน schema; หลัง deploy ให้รัน `php artisan optimize:clear` และ `npm run build`

เมนู **ผู้ใช้งาน** อนุญาตให้ `admin` และ `super_admin` ลบได้เฉพาะบัญชีบทบาทครูในอำเภอที่กำลังจัดการ พร้อมยกเลิก session/token และบันทึก audit โดยไม่ลบผลงานการเรียนเดิม ส่วนข้อมูล **N-NET** อนุญาตให้เพิ่ม นำเข้า และแก้ไขเท่านั้น ไม่มี API สำหรับลบรายรายการหรือล้างข้อมูลทั้งชุด การอัปเดตนี้ไม่เปลี่ยน schema; หลัง deploy ให้รัน `php artisan optimize:clear` และ `npm run build`

การตรวจทานลงทะเบียนเรียนเพิ่มเติมแสดงรายวิชาเลือกที่ผ่านและเทียบโอนทุกภาคเรียนไว้ด้านล่างของรายการเลือกลงทะเบียนและแยกจากภาระหน่วยกิตเทอมนี้ ยอดที่เลือกลงทะเบียนอัปเดตทันทีเมื่อเลือก/ยกเลิกวิชา โดยสรุปวิชาบังคับ วิชาเลือก และยอดรวมจากรหัสวิชาที่สมบูรณ์แบบไม่ซ้ำ แถบสรุป ปุ่มพิมพ์ และปุ่มบันทึกจะติดอยู่ด้านล่างของหน้าจอระหว่างเลื่อน พร้อมเว้นพื้นที่ท้ายหน้าไม่ให้ทับข้อมูล ยอดหน่วยกิตที่ใช้ตรวจจบรวมจากรหัสวิชาที่ผ่านจริงแบบไม่ซ้ำ หากยอดรวมระเบียน ITW ต่างกันจะแสดงให้เทียบกัน `*` ประเมินได้ตั้งแต่ก่อนบันทึกการลงทะเบียนใหม่ โดยหาชุดวิชาบังคับที่ยังขาดและสำรองหน่วยกิตวิชาเลือกภายในเพดานภาคเรียนสุดท้าย ผู้ดูแล/ครูกรองรายชื่อเฉพาะผู้มีโอกาสจบได้; ผลประเมินเป็นโอกาสด้านหน่วยกิตและต้องตรวจวิชาที่เปิดสอนก่อนลงทะเบียนจริง

ตัวกรองในหน้ารายชื่อนักศึกษา รายงาน ลงทะเบียนเรียน คะแนน N-NET สถิติลงทะเบียน ผู้ใช้งาน และห้องสอบ คงเงื่อนไขอิสระเดิมเมื่อเปลี่ยนตัวกรองอื่น พร้อมคงชื่อรายการที่เลือกไว้ระหว่างโหลดตัวเลือกใหม่และมีปุ่ม **ล้างตัวกรอง** ในหน้าที่มีหลายเงื่อนไข หน้าที่บันทึกข้อมูลตามชุดภาคเรียน/รายวิชา เช่น สมุดคะแนนและเช็คชื่อเข้าสอบ ยังคงล้างตัวเลือกที่ขึ้นต่อกันเมื่อเปลี่ยนชุดข้อมูลเพื่อป้องกันการบันทึกผิดรายการ การอัปเดตนี้ไม่เปลี่ยน schema; หลัง deploy ให้รัน `npm run build`

เมนู **คะแนนจากข้อมูลนำเข้า** แสดงคะแนนกลางภาคที่ต่ำกว่า 40 เป็นตัวแดง รวมคะแนน 0 จริง โดยคะแนน 40 ขึ้นไปและช่องว่าง/NULL ใช้สีเดิม รองรับธีมสว่าง/มืดและข้อความแจ้งสำหรับโปรแกรมอ่านหน้าจอ การเปลี่ยนนี้ไม่แก้คะแนน เกรด ข้อมูล ITW หรือค่าที่ส่งออก Excel ไม่ต้องนำเข้าใหม่หรือรัน migration; หลัง deploy ให้รัน `npm run build`

เมนู **คะแนนจากข้อมูลนำเข้า** เพิ่มปุ่มและตัวกรอง **ตรวจคะแนนกลางภาค < 40** สำหรับตรวจสอบคะแนนกลางภาค (คะแนนเก็บ) ที่ต่ำกว่า 40 คะแนนโดยเฉพาะ (รวมคะแนน 0 จริง) พร้อมแสดงแถบแจ้งเตือนสรุปจำนวนรายการที่พบ รองรับการกรองร่วมกับตัวกรองภาคเรียน/ระดับ/กลุ่ม/รายวิชา/ค้นหา และส่งออก Excel ได้ตามรายการที่กรอง โดยไม่เปลี่ยน schema; หลัง deploy ให้รัน `npm run build`

การอัปเดตข่าวประชาสัมพันธ์รอบวันที่ 27 กันยายน 2569 เพิ่มตาราง `public_relations_posts` และเมนู **จัดการระบบ → ข่าวประชาสัมพันธ์** สำหรับ `admin`/`super_admin` หลัง deploy ให้รัน `php artisan migrate --force`, `php artisan optimize:clear` และ `npm run build` ผู้ดูแลจึงอัปโหลดรูป เขียนคำอธิบาย และเผยแพร่ข่าวภายในอำเภอได้ นักศึกษาจะเห็นข่าวล่าสุดบนหน้าแรกและเปิดรายการทั้งหมดจากเมนู **ข่าวประชาสัมพันธ์** รูปถูกเก็บใน private storage และไม่ต้องสร้าง public storage symlink.

การอัปเดตเมนู **สถิติ** รอบวันที่ 21 กันยายน 2569 เพิ่มตาราง `statistics_report_preferences` สำหรับจำรูปแบบแกนตั้ง/แกนนอนแยกตามผู้ใช้ อำเภอ และรายงาน พร้อมปรับรายการรายงาน/ประเภทข้อมูลให้เหลือเฉพาะแหล่งข้อมูลที่รองรับจริง หลัง deploy ให้รัน `php artisan migrate --force`, `php artisan optimize:clear` และ `npm run build`.

การอัปเดตรายงาน **สถิติเกรด 2 ขึ้นไป** รอบวันที่ 29 กันยายน 2569 เพิ่มตัวกรองประเภทวิชาเป็นทุกประเภท วิชาบังคับ และวิชาเลือก ทั้งมุมมองรายวิชาและรายคน พร้อมแยกคอลัมน์จำนวนผู้ลงทะเบียน จำนวนผู้ได้เกรด 2 ขึ้นไป และร้อยละในมุมมองรายวิชา และแสดงเกรดจริงพร้อมสถานะถึงเกณฑ์ในหน้าต่างรายชื่อนักศึกษา โดยไม่เปลี่ยน schema หลัง deploy ให้รัน `npm run build`.

การอัปเดตประกาศนักศึกษารอบวันที่ 15 กันยายน 2569 เพิ่มตาราง `announcements` และเมนู **จัดการระบบ → ประกาศนักศึกษา** สำหรับ `admin` ประจำอำเภอ หลัง deploy ให้รัน `php artisan migrate --force`, `php artisan optimize:clear` และ `npm run build` ผู้ดูแลอำเภอจึงสร้าง แก้ไข และสลับเปิด/ปิดประกาศได้ครั้งละหนึ่งรายการ นักศึกษาของอำเภอจะเห็นป๊อปอัปหลังเข้าสู่ระบบ ส่วนครูและผู้ดูแลจะไม่เห็นป๊อปอัปนี้

การอัปเดตทะเบียนอำเภอและหัวตารางสอบรอบวันที่ 24 สิงหาคม 2569 เพิ่มคอลัมน์ `districts.school_code` แบบ nullable หลัง deploy ให้รัน `php artisan migrate --force`, `php artisan optimize:clear` และ `npm run build` ผู้ดูแลสูงสุดจึงแก้ชื่ออำเภอ/รหัสสถานศึกษาได้ โดยรหัสระบบเดิมไม่เปลี่ยน หัวตารางสอบจะแสดงชื่อครูประจำกลุ่มจาก GROUP.DBF ของชุดนำเข้าปัจจุบันด้วย

การอัปเดตเมนูคะแนนรอบวันที่ 21 สิงหาคม 2569 เพิ่มโครงสร้าง 60:40, 70:30 และ 80:20 แบบ additive หลัง deploy ต้องรัน `php artisan migrate --force` แล้ว `npm run build` ข้อมูลสมุดคะแนนเดิมจะไม่ถูกปรับสัดส่วนหรือเปลี่ยนคะแนนย้อนหลัง

สมุดคะแนนใช้ร่วมกันตามอำเภอ ภาคเรียน รายวิชา ระดับ และกลุ่ม ครูผู้สอนร่วม/ครูผู้รับช่วงที่ได้รับมอบหมายกลุ่มเดียวกันจึงกรอกคะแนนและแก้โครงสร้างได้ แม้สมุดคะแนนถูกสร้างโดยบัญชีครูหรือผู้ดูแลคนอื่น โดย API ยังตรวจ district และกลุ่มจากข้อมูลลงทะเบียนทุกครั้งก่อนเขียน

หน้าโครงสร้างคะแนนรองรับการบันทึกเป็นต้นแบบร่วมภายในอำเภอ โดยเลือกใช้ได้กับทุกรายวิชาหรือเฉพาะบางรหัสวิชา การอัปเดตนี้เพิ่มตาราง `learning_score_templates` หลัง deploy ให้รัน `php artisan migrate --force` และ `php artisan optimize:clear` ก่อนใช้งาน

ต้นแบบที่กำหนดเป็น **ทุกรายวิชา** มีคำสั่ง “ใช้กับทุกรายวิชา” บนหน้าคะแนน ครูเลือกครั้งเดียวเพื่อสร้างสมุดคะแนนของทุกวิชาที่ตนเข้าถึงได้ในภาคเรียนปัจจุบัน ระบบใช้ขอบเขต district/กลุ่มจากข้อมูลลงทะเบียน และข้ามวิชาที่มีสมุดคะแนนอยู่แล้วโดยไม่แก้โครงสร้างหรือคะแนนเดิม

การอัปเดตคลังสื่อรอบวันที่ 12 สิงหาคม 2569 มี migration ที่ปรับ `learning_resources.resource_type` จาก enum เก่าของตารางที่ระบบรับช่วงมาเป็น string ของ schema ปัจจุบันโดยไม่ลบข้อมูล หลัง deploy ต้องรัน `php artisan migrate --force` ก่อนทดสอบบันทึกลิงก์ วิดีโอ หรือไฟล์สื่อ

ตัวสร้าง URL ของ Vite ตรวจ base path จาก request ด้วย จึงยังสร้าง URL ใต้ `/SDL_school/build/assets/*` ได้แม้ cache เคยเก็บ `ASSET_URL` ที่รากโดเมน แต่ production ควรกำหนด `APP_URL` และ `ASSET_URL` ให้มี `/SDL_school` ถูกต้องตามตัวอย่าง

Migration รองรับฐานที่มีตารางเดิมอยู่แล้วแต่ migration ledger ว่าง โดยจะตรวจ table/column ก่อนสร้างและไม่ลบข้อมูลหรือ password hash เดิม

หากตาราง `students` ภายในฐานของระบบมี `id` แบบ `INT` จาก schema เดิม migration จะสร้างและซ่อม `student_id` ให้ใช้ชนิดเดียวกันก่อนเพิ่ม foreign key จึงสามารถรันซ้ำหลัง MySQL ทิ้งตารางที่สร้างค้างไว้ได้ โดยไม่ลบแถวข้อมูลที่อ้างอิงไม่ครบ

ระบบยังมี repair migration สำหรับ production ที่ migration ledger เคยบันทึกสำเร็จไม่ตรงกับ schema จริง โดยจะเติมคอลัมน์ผู้ใช้และตาราง `sessions`, `cache`, `jobs`, `audit_logs` ที่ขาดแบบไม่ลบข้อมูลเดิม หลัง deploy ต้องรัน `php artisan migrate --force` และ `php artisan optimize:clear`

เพื่อรองรับ shared hosting ที่ deploy ด้วย Git แต่ยังไม่ได้รันคำสั่งข้างต้น request แรกของโมดูล learning หลังล็อกอินจะตรวจและเติมเฉพาะตาราง/คอลัมน์ learning และ audit ที่จำเป็นแบบ additive ภายใต้ database lock โดยไม่ลบข้อมูลเดิม หาก database user ไม่มีสิทธิ์ `CREATE`/`ALTER` ระบบจะตอบ HTTP 503 พร้อมแจ้งให้รัน migration แทน กลไกนี้เป็น safety net เท่านั้นและไม่แทนที่การรัน migration ตามขั้นตอน deploy

จากนั้นนำเข้า ZIP/DBF ผ่านเมนู Admin เพื่อให้ข้อมูลนักศึกษาอยู่ในฐานใหม่ของระบบ ไม่ควร copy หรือ query ข้อมูลจากฐานเก่าโดยตรง

## เพิ่มอำเภอและนำเข้าข้อมูลหลายพื้นที่

เข้าสู่ระบบด้วยบัญชี `super_admin` แล้วทำตามลำดับนี้:

1. เปิดเมนู **จัดการระบบ → ทะเบียนอำเภอ** และเพิ่มชื่อกับรหัสอำเภอ เช่น `bang-pa-in`
2. เลือกอำเภอใหม่จากตัวเลือกด้านบนของหน้าระบบ
3. เปิดเมนู **ผู้ใช้งาน** เพื่อสร้างบัญชี `admin` ประจำอำเภอ
4. เปิดเมนู **นำเข้าข้อมูล** แล้วอัปโหลด ZIP/DBF ของอำเภอที่เลือก

ระบบผูก queue, batch, dynamic DBF tables, ประวัตินำเข้า และการลบชุดเก่ากับ `district_id` ที่ middleware ตรวจแล้ว ผู้ดูแลอำเภอเข้าถึงได้เฉพาะพื้นที่ของบัญชี ส่วน `super_admin` ต้องเลือกอำเภอเป้าหมายทุกครั้งก่อนนำเข้า ห้ามรวมไฟล์ของหลายอำเภอไว้ใน ZIP เดียวกัน

การแก้ตัวนำเข้า ITW รอบวันที่ 9 ตุลาคม 2569 รองรับสถานะ `.NULL.` ของ Visual FoxPro จาก `_NullFlags` แล้ว ช่องคะแนนอาจมีตัวเลขเก่าค้างอยู่ในไฟล์แต่ ITW กำกับว่าไม่มีค่า ตัวอ่านจะนำเข้าเป็น NULL และหน้าเว็บแสดง `–` โดยไม่เปลี่ยนคะแนนรวม เกรด หรือคะแนนศูนย์จริง สรุปการนำเข้าใหม่มี `dbf_null_handling = foxpro_bitmap_v1` หลังอัปเดตโค้ดให้รัน `php artisan optimize:clear` แล้วนำเข้า ZIP ต้นฉบับล่าสุดอีกครั้งผ่านเมนูผู้ดูแลของอำเภอนั้น เพื่อแทนที่ชุดที่อ่านด้วยตัวนำเข้าเดิม ไม่ต้องรัน migration สำหรับการแก้ครั้งนี้

หากต้องการตารางสอบแบบเดิม ZIP ต้องมี `SCHEDULE.DBF` ของแต่ละระดับที่ใช้งานและ `FIELD.DBF` สำหรับชื่อสนามสอบ ระบบจะนำไฟล์เหล่านี้เข้าเป็นตาราง `db_import_*_schedule` และ `db_import_*_field` ในฐาน `DB_*` ของระบบเอง ส่วนการจัดห้องสอบอ่านจาก `exam_rooms` ในฐานเดียวกัน เมื่อเริ่มภาคเรียนใหม่และยังไม่มีรายการ หน้า **ห้องสอบ** จะแสดงปุ่ม **ใช้ค่าจากตารางสอบ** ระบบจะสร้างรายการจาก `roomno` ของข้อมูลผลการเรียนปัจจุบัน และใช้ห้องในตารางสอบหรือ `ห้อง 1` เมื่อไม่มีเลขห้อง เพื่อให้ค่าทั้งสองเมนูตรงกันก่อนแก้ไขเพิ่มเติม

## ส่งออก ZIP เพื่อย้ายข้อมูล ITW ทะเบียน และคะแนนไปเครื่องใหม่

1. เข้าระบบด้วยผู้ดูแลอำเภอหรือผู้ดูแลสูงสุด เลือกอำเภอ แล้วเปิด **นำเข้าข้อมูล**
2. หากย้ายไป SDL School กด **สำรอง SDL** เหนือตารางชุดข้อมูลปัจจุบัน ระบบรวม DBF/FPT ที่ปรับคะแนนนำเข้าล่าสุด พร้อมวิชาลงทะเบียน/เทียบโอนและข้อมูลสมุดคะแนนเดิมทุกภาคเรียนเป็นข้อมูลสำรอง
3. บนเครื่องใหม่ อัปเดตโค้ด SDL School ให้รองรับชุดข้อมูลเว็บและรัน migration เดิมให้ครบ สร้าง/เลือกอำเภอปลายทาง แล้วเปิด **นำเข้าข้อมูล** อัปโหลด ZIP และระบุภาคเรียนเดียวกับชุด ITW ต้นทาง ระบบกู้คืนทะเบียนและคะแนนให้อัตโนมัติ พร้อมแสดงจำนวนที่กู้คืน

ทะเบียนและคะแนนจากเว็บอยู่ใน `sdl-transfer/` ภายใน ZIP สำหรับนำกลับเข้า SDL School ส่วนคะแนนที่แก้จากตารางนำเข้าจะเขียนลง GRADE.DBF ของ ZIP ทั้งแบบ SDL และ ITW ค่าคะแนนศูนย์และ NULL ยังคงเดิม ระบบ remap รหัสสมุดคะแนน/ช่องคะแนนและผูกผู้บันทึกกับผู้ดูแลที่นำเข้า หากทะเบียนหรือสมุดคะแนนซ้ำกับขอบเขตที่มีอยู่ปลายทาง ระบบยกเลิกการนำเข้าทั้งชุดโดยไม่ทับข้อมูลเดิม ควรย้ายเข้าพื้นที่ที่ยังไม่มีข้อมูลชุดนั้น

### ส่งกลับไปใช้กับ ITW หรือระบบเก่าที่อ่าน DBF

กด **ส่งออก ZIP (ITW)** ระบบนำทะเบียนและคะแนนเว็บเขียนทับ **GRADE.DBF ภายใน ZIP ที่ส่งออก** และเพิ่ม/ปรับ **SUBJECT.DBF** ตามรายการที่เลือกลงทะเบียนหรือเทียบโอน ไฟล์ต้นฉบับบนเซิร์ฟเวอร์และฐานข้อมูลปัจจุบันไม่ถูกแก้ไข ใช้ `?format=itw` สำหรับ API; หากไม่ระบุ format จะเป็น `sdl` เพื่อคง compatibility เดิม

1. ปิด ITW ทุกเครื่องและสำรองโฟลเดอร์ปลายทางก่อนแทนที่ DBF/FPT/CDX ตามโครงสร้างเดิม
2. **สร้างดัชนีใหม่ (REINDEX) ใน ITW/FoxPro ก่อนใช้งาน** เพราะไฟล์ CDX เดิมถูกเก็บไว้เพื่อรักษานิยามดัชนี แต่ดัชนีต้องคำนวณใหม่หลังปรับ DBF
3. สั่งคำนวณเกรดใน ITW อีกครั้ง ตัวส่งออกไม่คำนวณเกรดเอง และเว้น GRADE ของแถวที่คะแนนเปลี่ยนเพื่อไม่ให้เกรดเดิมค้าง

คะแนนจากตารางนำเข้าที่แก้ล่าสุดเขียนลง MIDTERM1–9, MIDTERM (กลางภาค), FINAL (ปลายภาค) และ TOTAL (รวมเมื่อกลางภาคและปลายภาคมีค่าทั้งคู่) ศูนย์จริงยังเป็นศูนย์ ค่า NULL ใช้ bitmap เดิมเมื่อช่องรองรับ ช่อง FINAL1/FINAL2, สัดส่วนใน SUBJECT และข้อมูล binary/memo อื่นคงเดิม สมุดคะแนนเดิมไม่ถูกนำมาทับคะแนนนำเข้าในการส่งออกตามปกติ API เดิมยังเลือก `scores=scorebooks` ได้สำหรับการกู้ข้อมูลเก่าแบบเจาะจง แต่คะแนนที่แก้ตรงจะมีลำดับเหนือกว่าและการจับคู่ที่ขัดกันจะถูกปฏิเสธ

ตามที่กำหนด ระบบ **ไม่ปัดคะแนน** หากค่าเช่น 17.5 อยู่ในช่อง DBF จำนวนเต็มจะแจ้งรหัสนักศึกษา วิชา ภาคเรียน และช่องที่ต้องแก้ เช่นเดียวกับกรณีข้อมูลยาวเกินช่อง คะแนนเก็บเกิน 9 ช่อง รายการซ้ำ/ซ่อมที่กำกวม หรือข้อมูลกลุ่มไม่ตรง ไม่เขียนทับคะแนนของรายการเทียบโอนหรือเกรดพิเศษ และไม่ลบผลเดิมจากการไม่เลือกวิชาในทะเบียนเว็บโดยอัตโนมัติ

### กรอก/แก้คะแนนจาก ITW โดยตรง

หน้า **คะแนน** ใช้ตารางข้อมูลนำเข้าเพียงหน้าเดียว เอาแท็บสมุดคะแนนในระบบและส่วนสร้างโครงสร้างคะแนนออกแล้ว แต่เก็บตารางสมุดคะแนนเก่าไว้เป็นประวัติและข้อมูลสำรอง ไม่ลบคะแนนจริงทิ้ง

ก่อนเปิดใช้ให้สำรองฐานข้อมูลและรัน migrations `2026_10_15_000034_create_imported_score_edits_table.php` และ `2026_10_15_000035_create_imported_score_completions_table.php` ด้วย `php artisan migrate --force` บนฐานข้อมูลระบบที่ต้องการ และเปิด `SYSTEM_STUDENT_DATA_ENABLED=true` กับ `SYSTEM_WRITES_ENABLED=true` หาก migration ยังไม่ครบจะดูตารางได้ แต่บันทึกไม่ได้ (503) การพัฒนารอบนี้ไม่ได้รัน migration กับข้อมูลจริง

ครูแก้ได้เฉพาะกลุ่มที่รับผิดชอบ ผู้ดูแลแก้ได้ในอำเภอที่เลือก: กด **แก้ไขคะแนน** ในแถว กรอกคะแนนย่อย 1–9/กลางภาค/ปลายภาค ระบบบันทึกอัตโนมัติ แล้วกด **บันทึกเสร็จ** เมื่อแก้คะแนนย่อย กลางภาคจะรวมช่องที่กรอกให้ และสามารถกรอกกลางภาคเองได้ ช่องว่างคือยังไม่มีคะแนน ค่า 0 เป็นคะแนนศูนย์จริง คะแนนรวมคำนวณอัตโนมัติและต้องไม่เกิน 100 เกรดถูกเว้นให้ ITW คำนวณใหม่ แถวเทียบโอน/เกรดพิเศษไม่เปิดให้เขียนทับ

บันทึกจะปรับตาราง `db_import_*_grade` และเก็บ `imported_score_edits` พร้อม audit ใน transaction เดียว ตรวจตำแหน่งระเบียน/เอกลักษณ์กับ ZIP ต้นฉบับ รวมทั้งความกว้างและทศนิยมของ DBF ก่อนเขียน SQL ป้องกันคะแนนที่มีคนแก้พร้อมกัน/การนำเข้าชุดใหม่ด้วย token และ district import lock รายงานใช้คะแนนที่บันทึกล่าสุดโดยเปลี่ยนรุ่น academic cache ตาม version ของการแก้ไข

การกดบันทึกยังไม่เขียนไฟล์ในเครื่อง ITW โดยตรง ต้อง **ส่งออก ZIP (ITW)** แล้วนำ DBF ไปแทนที่ในเครื่อง ITW ตามขั้นตอนด้านบน ระบบเขียนทับ DBF ใน ZIP ที่ส่งออก ส่วน ZIP ต้นฉบับบนเซิร์ฟเวอร์เก็บไว้ตรวจสอบและย้อนอ้างอิง เมื่อย้ายไป SDL เครื่องใหม่ คะแนนเหล่านี้ถูกนำกลับเข้าจาก DBF จึงไม่ต้องพึ่งสมุดคะแนนเดิม

โครงสร้างไฟล์อิง [Visual FoxPro table-file specification ของ Microsoft](https://learn.microsoft.com/en-us/previous-versions/visualstudio/foxpro/st4a0s68(v=vs.80)) และตรวจการอ่าน DBF ด้วย parser อิสระแล้ว แต่ยังไม่ได้เปิดทดสอบด้วยโปรแกรม ITW ตัวจริงบน Windows จากเครื่องพัฒนานี้

ไฟล์นี้ไม่ใช่การสำรองทั้งระบบ: ไม่รวมบัญชีผู้ใช้ การตั้งค่า ห้องสอบที่จัดบนเว็บ งาน/การส่งงาน หรือต้นแบบสมุดคะแนน ZIP รวมต้องไม่เกิน 90 MB และ 2,000 ไฟล์ หาก ZIP ITW ต้นฉบับหายจะส่งออกไม่ได้ การส่งออกยังใช้ได้เมื่อปิดการเขียน/นำเข้า แต่ต้องเปิดโหมดข้อมูลจริงและมีสิทธิ์ผู้ดูแลของอำเภอนั้น ZIP ITW ปกติยังนำเข้าได้ตามเดิม

การอัปเดตคะแนนนี้มี migrations 000034 และ 000035 ต้องรันให้ครบก่อนเปิดใช้การกรอกคะแนน หลัง deploy ให้รัน `php artisan optimize:clear` และ `npm run build`

## MAMP

ตั้ง Apache document root ไปที่ `laravel-app/public`:

```apache
LoadModule rewrite_module modules/mod_rewrite.so
DocumentRoot "/Applications/MAMP/htdocs/SDL_school/laravel-app/public"

<Directory "/Applications/MAMP/htdocs/SDL_school/laravel-app/public">
    Options -Indexes +FollowSymLinks
    AllowOverride All
    Require all granted
</Directory>
```

กำหนด `APP_URL=http://localhost:8888` และ `SANCTUM_STATEFUL_DOMAINS=localhost:8888,127.0.0.1:8888` แล้ว restart MAMP

ระบบเริ่มประมวลผล import หลังส่ง HTTP response ด้วย `deferred` driver จึงไม่ต้องเปิด background process และใช้งานได้บน shared hosting ที่ปิด `proc_open` หากต้องการ worker สำรอง ให้ตั้ง Scheduled Task รัน `--once` ทุก 1 นาที:

```bash
php artisan system:work-import-queue --once
```

## Demo

```bash
touch database/demo.sqlite
# ตั้ง DB_CONNECTION=sqlite, DB_DATABASE เป็น path ของไฟล์
# ตั้ง SENA_DATA_SOURCE=demo และ SENA_DEMO_MODE=true
php artisan migrate --seed
php artisan serve
```

## ตรวจสอบ

```bash
php artisan test
npm run typecheck
vendor/bin/pint --test app routes config database/migrations database/seeders tests bootstrap/app.php
npm run build
```

## Student Data Integration API

ระบบมี API แบบ read-only สำหรับให้ backend ของเว็บไซต์อื่นอ่านข้อมูลนักศึกษา เกรด กพช. คุณธรรม และรายวิชาที่ลงทะเบียน โดยใช้ Bearer token แยกเฉพาะอำเภอ Response ไม่ส่งเลขบัตรประชาชนทั้งแบบเต็ม/ปิดบางส่วน วันเกิด ที่อยู่ เบอร์โทร อีเมล ผู้ปกครอง หรือ social profile

หลัง deploy ให้รัน `php artisan migrate --force` ก่อนออก token ด้วย `php artisan system:create-student-api-token` รายละเอียด endpoint, การหมุน/เพิกถอน token และตัวอย่าง `curl` อยู่ที่ [`docs/student-data-api.md`](docs/student-data-api.md)

## Production safety

- Document root ต้องชี้ `public` เท่านั้น
- ใช้ database user ที่จำกัดเฉพาะฐาน `DB_DATABASE` ของระบบ
- เปิด HTTPS และตั้ง `SESSION_SECURE_COOKIE=true`
- สำรองฐานข้อมูลและไฟล์ import ก่อน deploy/migrate
- ทดสอบ migration ในฐาน staging ก่อน production
- รักษา district scope, role middleware, validation ZIP/DBF และ audit log

การอัปเดตหมวดหมู่และเมนูวันที่ 10 ตุลาคม 2569 เพิ่มเมนู **จัดการระบบ → หมวดหมู่และเมนู** สำหรับ `admin`/`super_admin` สามารถเพิ่มหรือแก้ชื่อหมวดหมู่ ย้ายเมนูไปอีกหมวดหมู่ และเลื่อนหมวดหมู่/เมนูขึ้นลงได้ ลบได้เฉพาะหมวดหมู่ที่ไม่มีเมนูอยู่แล้ว Sidebar เปิด/ปิดเมนูย่อยได้และเปิดหมวดหมู่ของหน้าปัจจุบันให้อัตโนมัติ การตั้งค่าแยกตามอำเภอและยังใช้สิทธิ์เดิมของแต่ละเมนู หลัง deploy ให้รัน `php artisan migrate --force`, `php artisan optimize:clear` และ `npm run build` เพื่อเพิ่ม JSON `districts.navigation_preferences` โดยไม่เปลี่ยนข้อมูลนักศึกษาหรือตารางนำเข้า หากยังไม่รัน migration ระบบแสดงเมนูปกติได้แต่จะไม่ให้บันทึกการจัดเมนู

การปรับลงทะเบียนเรียนวันที่ 12 ตุลาคม 2569 เปิดเมนู **ลงทะเบียนเรียน** ให้ผู้เรียนดูรายวิชาของตนเองตามภาคเรียน แสดงวิชาบังคับด้านบนและวิชาเลือกด้านล่าง โดยแบ่งเฉพาะรายการวิชาเลือกเป็น 2 คอลัมน์และเรียงแนวตั้งบนมือถือ ผู้ดูแลเพิ่มวิชาเลือกแล้วกด **บันทึกการลงทะเบียน** ระบบนำรหัส ชื่อ และหน่วยกิตกลับมาให้เลือกซ้ำสำหรับนักศึกษาระดับเดียวกันในอำเภอเดียวกัน โดยอ่านจากรายการลงทะเบียนที่บันทึกไว้ ไม่คัดลอกข้อมูลส่วนตัวหรือช่องเลือกของนักศึกษาคนก่อน ไม่มี migration ใหม่ หลัง deploy ให้รัน `php artisan optimize:clear` และ `npm run build`.

การแก้สถานะลงทะเบียนวันที่ 12 ตุลาคม 2569 ไม่ตีความผลการเรียนว่างหรือ NULL ที่ยังไม่มีการเข้าสอบว่าเป็นเกรด “ข” อีกต่อไป รายวิชาที่เพิ่งลงทะเบียนและยังไม่มีผลของภาคเรียนนั้นจะแสดง **รอผลการเรียน** โดยยังคงแสดงขาดสอบเมื่อข้อมูลต้นทางระบุ “ข” จริง ไม่มี migration และไม่ต้องนำเข้าข้อมูลซ้ำ หลัง deploy ให้รัน `php artisan optimize:clear`.

เมื่อเลือกวิชาเลือกที่เคยบันทึกไว้ ระบบแสดงชื่อ รหัส และหน่วยกิตให้ทันทีโดยไม่ต้องกรอกซ้ำ เลือกลงทะเบียน/เทียบโอนและเพิ่มหมายเหตุได้ หากต้องการเปลี่ยนรายละเอียดให้กด **แก้ไขรายละเอียดวิชา** ส่วนปุ่ม **เพิ่มวิชาเลือก** ใช้กรอกวิชาใหม่ หลังแก้ข้อมูลให้กด **บันทึกการลงทะเบียน** ตามเดิม.

หน้าลงทะเบียนเรียนแสดงวิชาเลือกเป็นตารางติ๊กแบบเดียวกับวิชาบังคับแล้ว วิชาที่เคยบันทึกและวิชาแนะนำรวมอยู่ในตารางเดียว เลือกลงทะเบียน/เทียบโอนและใส่หมายเหตุได้ทันที วิชาแนะนำที่ยังไม่ได้เลือกจะไม่ถูกเพิ่มในใบลงทะเบียนเมื่อบันทึก ส่วนข้อมูลชื่อ รหัส และหน่วยกิตยังไม่ต้องกรอกซ้ำ หลัง deploy ให้รัน `npm run build` ไม่มี migration ใหม่.


## กรอกคะแนนทั้งตารางและบันทึกอัตโนมัติ

ฟังก์ชันนี้ต้องมี migrations `000034_create_imported_score_edits_table` และ `000035_create_imported_score_completions_table` ก่อนเปิดใช้ พร้อมสิทธิ์เขียนข้อมูลตามเดิม ยังไม่ได้รันกับฐานข้อมูลจริงระหว่างพัฒนา

1. เลือกภาคเรียน กลุ่ม หรือรายวิชา แล้วกด **กรอกคะแนน** เพื่อเปิดทุกแถวที่ยังไม่เสร็จในหน้าปัจจุบัน
2. ระบบบันทึกหลังหยุดพิมพ์ครู่หนึ่งหรือออกจากช่อง โดยแสดงสถานะรายคน ช่องว่างคือยังไม่มีคะแนน ค่า 0 คือศูนย์จริง
3. ใช้ Enter / ขึ้น / ลง เปลี่ยนคน, Shift+Enter ย้อนคนก่อนหน้า, Tab / ซ้าย / ขวา เปลี่ยนช่อง เลือกมุมมองทุกช่อง คะแนนย่อย หรือกลางภาค/ปลายภาคเพื่อลดการเลื่อน
4. กด **บันทึกเสร็จ** ระบบรอคะแนนทุกแถวบันทึกครบก่อนปิดการกรอก หากผิดพลาดจะเก็บค่าที่กรอกไว้และไม่ปิด แถวที่ไม่เปลี่ยนคะแนนจะไม่ถูกล้างคะแนนหรือเกรด
5. ระบบจำรายการที่เสร็จไว้หลังรีเฟรช ปุ่มกรอกทั้งตารางจะไม่เปิดแถวเหล่านั้นซ้ำ ต้องกด **แก้ไขคะแนน** ทีละคนเพื่อเปิดแก้และบันทึกอัตโนมัติอีกครั้ง

หากมีหลายหน้า ให้กดเสร็จในหน้าปัจจุบันก่อนเปลี่ยนหน้า (ปรับขนาดหน้าได้ตามตัวเลือกเดิม สูงสุด 1,000 รายการ) หากมีผู้ใช้อื่นเปลี่ยนคะแนน ให้ใช้ปุ่ม **ใช้คะแนนล่าสุด** ของแถวนั้นก่อนแก้ต่อ สถานะเสร็จเป็นของ batch นั้นและเริ่มใหม่เมื่อนำเข้าชุดใหม่ การส่งออกคะแนนลง GRADE.DBF ใน ZIP และขั้นตอนนำไฟล์ไปแทนใน ITW ยังใช้ตามเดิม


Verification for autosave/completion (2026-10-15): PHP suite 445 tests, 444 passed and 1 existing skip; frontend 57 tests passed; TypeScript and production build passed. Browser checks used synthetic API responses on an isolated demo SQLite server for bulk entry, Enter/Tab navigation, mobile width, failure/retry, persistent completion and individual reopening. Changed PHP files pass Pint. Repository-wide Pint still reports pre-existing formatting in `DistrictBranding`, `AnnouncementController`, `StudentAnnouncementController`, `CurriculumCatalog`, `CourseRegistrationExportService`, `routes/web.php` and `CourseRegistrationPdfTest`; these unrelated files were not modified.


Score-control UI refinement (2026-10-15): entry is a filled primary button; if all visible rows are complete it stays disabled and explains individual correction. The old student/scores/audit scroll shortcut buttons are removed. A compact status/finish toolbar stays fixed below the app header while entering, and individual edit buttons are smaller. This refinement adds no migrations and does not modify stored scores.

## เลือกภาคเรียนในหน้าข้อมูลนักศึกษา (19 ตุลาคม 2569)

หน้า **ข้อมูลนักศึกษา** มีตัวเลือกภาคเรียน เริ่มต้นที่เทอมล่าสุดจากชุดนำเข้าปัจจุบันของอำเภอเสมอ เช่น 1/2569 และเลือกดูรายชื่อที่ลงทะเบียนในเทอมเก่า เช่น 2/2568 ได้ ปุ่มล้างตัวกรองจะกลับสู่เทอมปัจจุบัน การค้นหา สถิติ การแบ่งหน้า และส่งออก Excel ของหน้าปัจจุบันอิงรายชื่อในเทอมที่เลือก สิทธิ์อำเภอและกลุ่มครูยังคงเดิม

เลือกได้เฉพาะเทอมที่มีในชุดนำเข้าล่าสุด ข้อมูลส่วนตัว กลุ่มเรียน และ GPAX สะสมยังเป็นค่าจากชุดนำเข้าปัจจุบัน ไม่ใช่ snapshot ย้อนหลัง ไม่มี migration ใหม่และไม่ต้องนำเข้าซ้ำ หลังดึง Git ให้รัน `php artisan optimize:clear`; production assets ที่ build แล้วรวมอยู่ใน Git

## Student detail tabs (2026-10-19)

Open a student's details from the student directory to view Personal, Addresses/contact, Family, and Prior education tabs. Personal is selected initially. Keyboard arrows/Home/End navigate the tabs, and mobile tabs scroll within their own strip. Family includes father, mother, guardian and sibling information; prior education shows the qualification code, graduation year, school and province available in ITW data. Facebook/LINE editing remains under Addresses/contact.

Missing source values display an empty-data label while zero remains zero. Current address is not silently replaced with the registered address. Nationality, occupation and target-group labels reuse existing system dictionaries. Religion, family status and prior qualifications now display text labels; unverified meanings display an unresolved-description message without a raw code. District/teacher-group permissions remain enforced. No migration, import replay or source-data change is required. After pulling Git, run `php artisan optimize:clear`; the production build is included.

## ITW profile labels (2026-10-19)

Religion and status categories now show descriptions, including Buddhism for religion 01. Parents marital status is correctly located in Family. Level-specific prior-education descriptions are read from the active batch's original s_grade.dbf; other supplied reference dictionaries override standard defaults. Keep extracted archives available at SYSTEM_IMPORT_MEMO_ROOT (the existing memo-root setting). Some transfer ZIPs omit reference tables; in that case manual-verified religion defaults are available, while unresolved/custom values display an unresolved-description message. No migration or reimport is needed. Pull the included production assets and run `php artisan optimize:clear`. See docs/itw-profile-codebooks.md for evidence.

Student description follow-up (2026-10-19): directory/detail screens call the API directly and no longer carry unused embedded student examples. Prior-school province codes are displayed as province names using the bundled administrative reference. Numeric-only dictionary descriptions are not presented as meaningful names. Existing category descriptions, access scope and server data-source configuration remain unchanged. Production assets are included; no migration is required. After pulling Git, run `php artisan optimize:clear`.

## Student profile navigation and dates (2026-10-19)

Student profile tabs are now explicit theme-colored buttons with an active check and icons. All four categories are visible in a two-column mobile grid; desktop uses four columns. Keyboard navigation and light/dark themes remain supported. Student directory/profile dates display Thai abbreviated month names and Buddhist years, e.g. 20 May 2006 is displayed as 20 May 2549 using the Thai month abbreviation. This affects display/export formatting only; original dates, age, district and role scope remain unchanged. No migration is required. Production assets are included; pull Git and run `php artisan optimize:clear`.

## SENA Care integration: teacher accounts and groups

Issue a dedicated district-scoped token with `php artisan system:create-student-api-token ADMIN_USERNAME --name=sena-care --sena-care` (super admins must also specify `--district-code`). Existing tokens keep their original read-only student ability; rotate explicitly with `--replace` when enabling this integration. Store the generated token only in the SENA Care backend configuration.

The existing server-to-server `/api/v1/integrations/student-data` boundary now also provides:

- `GET /teachers?page=1&per_page=100`: active teachers only, fixed to the token district. Returns `data` with `id`, `username`, `email`, `name`, `display_name`, `assigned_groups`, `district_id`, plus `meta.pagination`. Requires `sena-care:teachers` in addition to `student-data:read`.
- `GET /groups`: latest successful imported district group catalog, including groups without active students. Returns `data` containing `code`, `name`, `label`, `level` (Thai education-level label or null). Requires `sena-care:teachers`. Match teacher assignments by exact group code or group name to support older assignments.
- `POST /teacher-authenticate`: JSON `{ "identifier": "teacher username or email", "password": "original password" }`. Requires `sena-care:authenticate`. Successful response returns the same teacher identity as `/teachers`, without creating a source session. Invalid password, disabled account, non-teacher or another district returns the same HTTP 401 message. Failed attempts are limited to 5 per identifier/district and 60 per IP per minute; HTTP 429 includes `Retry-After`.

No endpoint exports password hashes or plaintext passwords. The receiving application must verify each teacher login through this backend API, protect the submitted password from logs, use HTTPS outside localhost, and fail closed if source verification is unavailable. District selection, token expiry/revocation, browser-origin rejection and existing API rate limits remain enforced. Authentication/teacher responses use private/no-store headers. No schema migration is needed.

### API token without an expiry date

Deploy the updated middleware/command and run `php artisan migrate --force` before issuing non-expiring credentials. Migration `2026_10_19_000036_allow_non_expiring_student_api_clients.php` makes `student_api_clients.expires_at` nullable; it preserves existing expiry dates and revocation history.

For a persistent SENA Care integration, explicitly issue:

```bash
php artisan system:create-student-api-token ADMIN_USERNAME --name=sena-care --sena-care --no-expiry
```

Add `--district-code=CODE` for a super-admin owner and `--replace` only when rotating an existing named client. `--no-expiry` stores NULL in `expires_at`; it cannot be combined with `--expires-in-days`. Omitting this flag retains the default 90-day expiry, with `--expires-in-days` accepting 1–365 days. Existing tokens do not become permanent automatically. A permanent token remains subject to revocation, active owner/district checks, fixed district scope, abilities and rate limits. `system:revoke-student-api-token CLIENT_ID` revokes it immediately, including teacher-password verification. No password or teacher login changes are needed.

The migration is intentionally forward-only on rollback: restoring a NOT NULL constraint would require changing or deleting already issued permanent credentials. Source/data migrations and token issuance must run on the intended deployment database; tests use isolated in-memory SQLite.

## Classroom task deployment (2026-10-29)

Courses and activities now open in separate views. Teachers issue tasks with deadlines for all currently available activities or selected items; students see assigned work in the classroom, and staff filter pending/in-progress/completed rosters. The retired `/learning` page redirects to the classroom and its menu is removed.

Before using task writes, apply migration `2026_10_29_000042_create_classroom_tasks.php` through the project's normal staging/backup procedure: run `php artisan migrate --force` and `php artisan optimize:clear` inside `laravel-app`. Use the included production build. Development did not migrate the real database. See [docs/online-classroom.md](docs/online-classroom.md) for authorization, deadline and completion details.

## Teacher group isolation update (2026-10-30)

Teachers can target only one explicitly selected assigned group when creating tasks, activities, file worksheets, resources or calendar events. Teacher report filters read only their current assigned roster; N-NET and private file/media endpoints enforce the same boundary. Empty group assignments grant no student access. Matching requires the exact group code or exact group name; numeric codes are no longer silently equated by removing leading zeros. District-wide N-NET schedule changes require an administrator.

No new migration is required for this update. Deploy the included production assets and run `php artisan optimize:clear`. Existing classroom task migration 000042 must already be installed to use tasks. No real account assignment or production database was changed during development. See [docs/online-classroom.md](docs/online-classroom.md) for retained historical work and group targeting.
## ส่งออกวิชาลงทะเบียนและตัดเปอร์เซ็นต์ (13 พฤศจิกายน 2569)

กด **สั่งข้อสอบ** ข้างปุ่มรายวิชา/รายคนก่อน จึงจะแสดงช่องเลือกวิชา เครื่องมือตัดเปอร์เซ็นต์ และคอลัมน์ยอดหลังตัด หน้ารายงานปกติและ Excel ปกติแสดงเฉพาะยอดจริง กด **ปิดสั่งข้อสอบ** หรือกลับไปดูรายคนเพื่อออกจากโหมดและล้างยอดตัด ไฟล์จากโหมดนี้ขึ้นต้นด้วย **สั่งข้อสอบ** และยังมีชีตแยกกลุ่มเรียนเหมือนเดิม

หน้า **วิชาลงทะเบียน** ส่งออก Excel ได้ครบทุกหน้าตามตัวกรอง ทั้ง **ดูเป็นรายวิชา** และ **ดูเป็นรายคน** โดยเพิ่มชีต **แยกกลุ่มเรียน** ในไฟล์เดียวกัน รายวิชาจะแยกยอดตามรหัสกลุ่มและระดับ ส่วนรายคนจะจัดรายชื่อจริงตามกลุ่ม พร้อมรหัสนักศึกษา ชื่อ ระดับ และจำนวนวิชาที่ลงทะเบียน

ในมุมมองรายวิชา ติ๊กเลือกวิชาที่ต้องการ ใส่เปอร์เซ็นต์ 0–100 แล้วกด **ตัดเปอร์เซ็นต์** เช่น 119 คน ตัด 5% จะปัดจำนวนที่ตัดเป็น 6 คน เหลือ 113 คน ตารางและ Excel แสดงยอดจริง เปอร์เซ็นต์ จำนวนที่ตัด และยอดหลังตัด แบ่งยอดตัดให้กลุ่มโดยยอดรวมตรงกับรายวิชา กดซ้ำจะคำนวณจากยอดจริงเสมอ กด **คืนยอดเดิม** เพื่อยกเลิก การเปลี่ยนภาคเรียน ระดับ กลุ่ม อำเภอ หรือบทบาทจะล้างการตัดเดิม การตัดเป็นค่าชั่วคราวเฉพาะรายงาน/Excel ไม่ลบทะเบียนหรือเปลี่ยนรายชื่อนักศึกษาจริง และไม่บันทึกข้ามการรีเฟรชหน้า

ไม่ต้องรัน migration หรือนำเข้าใหม่ Production assets รวมใน Git แล้ว หลังดึง Git ให้รัน `php artisan optimize:clear` และรีเฟรชหน้าเว็บ สิทธิ์อำเภอและกลุ่มครูยังใช้ขอบเขตเดิม
## หน้าห้องเรียนออนไลน์แบบกระชับ (14 พฤศจิกายน 2569)

ห้องเรียนแยกเป็นรายวิชา บทเรียน และหน้าเรียนเฉพาะรายการ พร้อมแท็บงานและเอกสาร ปุ่มหลักสีเขียวเข้ม และไอคอน/สีแยกชนิดเนื้อหา รายวิชาแสดงครั้งละ 8 วิชา เนื้อหาแสดงครั้งละ 10 รายการ เครื่องมือนำเข้าข้อสอบ/เทมเพลตอยู่ในปุ่ม **เพิ่มเนื้อหา** ของครู ลิงก์งานเดิม งานส่งไฟล์ คำตอบ คะแนน และสิทธิ์อำเภอ/กลุ่มยังใช้ระบบเดิม

หลังดึง Git ให้รัน `php artisan optimize:clear` ภายใน `laravel-app` แล้วรีเฟรชหน้าเว็บ Production assets รวมแล้ว ไม่ต้องรัน migration หรือนำเข้าข้อมูลใหม่

## Classroom library deployment (2026-11-15)

Deploy the included production assets, then run `php artisan migrate --force` and `php artisan optimize:clear` inside `laravel-app` to enable content ordering (000044) and reusable lesson snapshots (000045). Back up private storage with the database, including classroom-library snapshots and existing assignment/resource/image files. Staff can restore historical lessons into current registered courses/groups as drafts; student evidence and old deadlines are not copied. See `docs/online-classroom.md`. Development did not migrate the deployment database.

## ITW registration count correction (2026-11-15)

Deploy the importer and run `php artisan optimize:clear`, then reimport the authoritative ITW ZIP through the admin import screen with the intended district selected. No migration is required. Code deployment alone cannot restore student records discarded from existing imported SQL tables. Follow the normal database/private-storage backup procedure first. If web scores or registrations changed since the ZIP was created, preserve those changes through the existing SDL backup/transfer process before choosing a reimport source.

For the supplied `ITW51DATA_อำเภอเสนา11.ZIP`, read-only source verification gives all-group registration counts of 794 for 1/2569 (primary 104, lower secondary 258, upper secondary 432) and 676 for 2/2568 (57, 235, 384). Verify both totals after reimport. Development has not reimported or changed the production database.

## Additional statistics reports (2026-11-15)

The statistics menu adds gender, editable age ranges, exam-disqualified, N-NET taken/not-taken and credits-complete with pending KPCH/N-NET reports. New defaults are group rows and education-level columns; saved formats can be reset with the default button in the format dialog. Age ranges accept text such as `0-15, 16-24`. Pending requirements include missing either KPCH or N-NET and display three separate statuses.

Deploy backend and included production build, then run `php artisan optimize:clear`. These report additions need no migration or reimport if a complete ITW batch is already available. See [report rules and limitations](docs/statistics-reports.md). Source scores/statuses without dates remain latest-import evidence rather than exact historical snapshots.

Statistics report formats now also offer **พบกลุ่ม / วิธีเรียน** and **รายวิชา** for either axis. Learning methods use ITW METHOD/LEARNING (พบกลุ่ม/ทางไกล); subjects use registrations in the selected semester. A student registered in multiple subjects counts once in each cell and once in independent row/column/grand totals. Both screen and Excel explain why individual subject counts may exceed the unique-student total. Deploy backend/build together and clear Laravel caches; no migration or reimport is needed for these axis additions.

## ข้อมูลนักศึกษาย้อนหลังและการแบ่งหน้าด้วย SQL (16 พฤศจิกายน 2569)

เลือกภาคเรียนในหน้าข้อมูลนักศึกษาเพื่อดูผู้ลงทะเบียนของเทอมนั้น กดเปิดรายคนจะคงเทอมและระดับชั้นไว้ พร้อมปุ่มดูผลการเรียน/กพช. เมื่อกลับหน้ารายชื่อจะคงตัวกรองและหน้าเดิม คะแนน หน่วยกิต และ กพช. สะสมตัดข้อมูลหลังเทอมที่เลือกออก ส่วนชื่อ ที่อยู่ กลุ่มเรียน และสถานะทะเบียนอ้างอิงชุด ITW ล่าสุด โดยมีข้อความแจ้งบนหน้าจอ

ระบบกรองสิทธิ์และแบ่งหน้าที่ฐานข้อมูล โหลดรายละเอียดเฉพาะหน้าที่เปิด และแคชเฉพาะยอดสรุป/ตัวเลือกตามขอบเขตผู้ใช้ หลังอัปเดตโค้ดพร้อมไฟล์ build ให้รัน `php artisan optimize:clear` แล้วรีเฟรช ไม่ต้องรัน migration หรือนำเข้าใหม่เฉพาะงานนี้ หากชุดนำเข้าเดิมยังขาดทะเบียนรหัสเก่า ให้ใช้ขั้นตอนนำเข้า ITW ที่แก้ไขแล้วตามหัวข้อก่อนหน้า ดู [กติกาและหลักฐานวัดประสิทธิภาพ](docs/student-directory-history.md) โดยเวลาบนเซิร์ฟเวอร์จริงยังต้องตรวจเพิ่มเติม

## สถานะรอข้อมูล (16 พฤศจิกายน 2569)

เพิ่มวงแหวนไล่จางขนาด 72–96 พิกเซลกลางหน้าจอ หมุนเร็ว 0.48 วินาทีต่อรอบ พร้อมฉากโปร่งแสงให้ส่วนอื่นจางลง ใช้เฉพาะช่วงที่ยังไม่มี loading เดิม เช่น เปลี่ยนเทอม/ตัวกรอง/หน้าตาราง รวมหลายคำขอให้เหลือตัวเดียว และหลีกทางให้ spinner, skeleton หรือสถานะบันทึกเดิมโดยอัตโนมัติ รองรับธีมและลดการเคลื่อนไหว โดยไม่เพิ่มการเรียก API ไม่ต้องปรับฐานข้อมูล ดู [แนวทางเพิ่มและทดสอบ loading](docs/data-loading.md) อัปเดตพร้อมไฟล์ production build แล้วรีเฟรชหน้าเว็บ

รหัสประจำตัวในข้อมูล ITW ที่ขึ้นต้นด้วย `G` ตามด้วยตัวเลข 12 หลัก แสดงได้ในหน้ารายชื่อและรายละเอียดนักศึกษาแล้ว ทั้งภาคเรียนปัจจุบันและย้อนหลัง ตามสิทธิ์เดิม ใบลงทะเบียนคงตัว `G` ในช่องแรกด้วย อัปเดต backend แล้วรีเฟรชหน้าเว็บ ไม่ต้องนำเข้า ITW ใหม่หรือปรับฐานข้อมูล ดู [รายละเอียดรหัส ITW](docs/student-directory-history.md)

## กรอกคะแนนทั้งตารางซ้ำหลังบันทึกเสร็จ (8 ธันวาคม 2569)

ปุ่ม **กรอกคะแนน** บนหน้าคะแนนจากข้อมูลนำเข้าเปิดกรอกและแก้ไขได้ทุกแถวที่รองรับในหน้าปัจจุบัน แม้รายการเหล่านั้นจะเคยกด **บันทึกเสร็จ** ไปแล้วก็ตาม และยังคงปุ่ม **แก้ไข** รายคนไว้ใช้งานตามเดิม ระบบยังตรวจ `edit_token` ป้องกันการเขียนทับชนกัน ป้องกันรายการเทียบโอน/เกรดพิเศษ และจำกัดสิทธิ์ตามอำเภอและกลุ่มครูเช่นเดิม ไม่ต้องรัน migration ใหม่ หลังดึง Git พร้อมไฟล์ build ให้รัน `php artisan optimize:clear` แล้วรีเฟรชหน้าเว็บ

## พิมพ์เอกสาร กศน.4 เป็น PDF (9 ธันวาคม 2569)

เพิ่มปุ่ม **พิมพ์ กศน.4** ในหน้าคะแนนจากข้อมูลนำเข้า เลือกภาคเรียนและระดับการศึกษา (ประถม / ม.ต้น / ม.ปลาย) แล้วเลือกพิมพ์ **แยกเป็นรายวิชา** หรือ **รายวิชาที่ลงทะเบียนทั้งหมดของกลุ่มเรียน** ในไฟล์ PDF เดียว รองรับแบบครบชุด กศน. 4-ถ (ปกหน้าแนวตั้ง + ตารางคะแนนแนวนอน + เกณฑ์การวัดและประเมินผล + เกณฑ์คุณธรรม) หรือแบบเฉพาะปกและตารางคะแนน รวมถึงตัวเลือกพิมพ์พร้อมคะแนนที่บันทึกแล้วหรือเว้นว่างสำหรับกรอกมือ จำกัดสิทธิ์เฉพาะครูและผู้ดูแลตามอำเภอและกลุ่มที่รับผิดชอบ ไม่ต้องรัน migration ใหม่ หลังดึง Git พร้อมไฟล์ build ให้รัน `php artisan optimize:clear` แล้วรีเฟรชหน้าเว็บ
