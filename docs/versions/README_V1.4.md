# คลังยาตรงกันไหม — INVC × JHCIS

เวอร์ชัน: **V.1.4**

เอกสารนี้บันทึกเฉพาะการเปลี่ยนแปลงที่พร้อมใช้งานต่อจาก V.1.3

## การเปลี่ยนแปลงหลัก

ปรับระบบให้ใช้ UTF-8 อย่างชัดเจนตลอดเส้นทาง ตั้งแต่ไฟล์ซอร์ส การประมวลผลใน PHP การเชื่อมต่อฐานข้อมูล หน้า HTML, API JSON และไฟล์ CSV

## PHP และหน้าเว็บ

- กำหนด `default_charset` เป็น `UTF-8`
- กำหนด `mb_internal_encoding` และ `mb_http_output` เป็น `UTF-8`
- หน้าหลักและหน้า Settings ส่ง `Content-Type: text/html; charset=UTF-8`
- หน้า HTML ยังคงใช้ `<meta charset="utf-8">`
- ข้อความภาษาไทยที่แสดงใน HTML ยังคงผ่านการ Escape ด้วย UTF-8

## ฐานข้อมูลโปรเจกต์

- การเชื่อมต่อฐานข้อมูลโปรเจกต์ใช้ `utf8mb4`
- บังคับ Session ของ MySQL ด้วย `SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci`
- ตารางใน Schema ใช้ `utf8mb4` และ `utf8mb4_unicode_ci`

## ฐานข้อมูล JHCISDB

- การเชื่อมต่อ JHCISDB ส่งผลลัพธ์ชื่อยาเป็น UTF-8
- รองรับฐาน JHCIS รุ่นเก่าที่ใช้คอลัมน์ `utf8` โดยกำหนด Character Set หลังเชื่อมต่อ
- ค่า `utf8mb4` ใน Settings ใช้ Client Character Set `utf8` กับ JHCISDB รุ่นเก่า เพื่ออ่านภาษาไทยจาก `cdrug` ได้ถูกต้อง

## API และไฟล์ส่งออก

- API Preview และ API ยืนยันข้อมูลส่ง `application/json; charset=UTF-8`
- JSON ใช้ `JSON_UNESCAPED_UNICODE` เพื่อคงข้อความภาษาไทย
- CSV ส่ง `text/csv; charset=UTF-8`
- CSV มี UTF-8 BOM เพื่อให้ Microsoft Excel เปิดภาษาไทยได้ถูกต้อง

## การตรวจสอบความพร้อม

- ไฟล์ PHP, JavaScript, CSS, Markdown และ SQL ของโปรเจกต์เป็น UTF-8 ที่ถูกต้อง
- ฐานข้อมูลโปรเจกต์ตอบกลับด้วย `utf8mb4`
- JHCISDB ตอบกลับด้วย `utf8`
- ไม่มีการเปลี่ยนแปลง Schema หรือแก้ไขข้อมูลจริงในฐาน JHCISDB
