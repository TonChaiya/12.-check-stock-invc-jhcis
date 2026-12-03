# คลังยาตรงกันไหม — INVC × JHCIS

เวอร์ชันปัจจุบัน: **V.1.0**

เว็บ PHP สำหรับนำเข้า Excel คงคลังจาก INVC และ JHCIS แล้วเปรียบเทียบผลรวม `sum-qty` ผ่านตารางแมปรหัสยา

## เริ่มใช้งานบน Laragon

1. เปิด Laragon และ Start All
2. เปิดโฟลเดอร์โปรเจกต์ผ่านเมนู Web หรือเข้า URL ที่ Laragon สร้างให้
3. ระบบจะสร้างฐานข้อมูล `drug_stock_check` และนำเข้า `code-map/drugs_code_map.xlsx` ให้อัตโนมัติในครั้งแรก

ค่าเริ่มต้นเชื่อม MySQL ที่ `127.0.0.1:3306` ด้วยผู้ใช้ `root` และรหัสผ่านว่าง หากเครื่องใช้ค่าอื่นให้กำหนด environment variables: `DRUGCHECK_DB_HOST`, `DRUGCHECK_DB_PORT`, `DRUGCHECK_DB_NAME`, `DRUGCHECK_DB_USER`, `DRUGCHECK_DB_PASS`

## รูปแบบไฟล์

- INVC: `working_code`, `QTY_ON_HAND`, `packing`, `sum-qty`
- JHCIS: `drugcode`, `qty1`, `packing`, `sum-qty`
- Code map: `working_code`, `drugcode`, `name`

ไฟล์ตัวอย่างสำหรับดาวน์โหลดจากหน้าเว็บ:

- `downloads/INVC_Inventory_Remain_template.xlsx`
- `downloads/JHCIS_rdrugrepository_list_template.xlsx`

ดาวน์โหลดไฟล์ตัวอย่างได้จากปุ่ม **ดาวน์โหลดไฟล์ตัวอย่าง** ในส่วนตารางเชื่อมรหัสยา ไฟล์ `.xlsx` รองรับข้อความภาษาไทยและ Unicode โดยตรง นอกจากนี้ยังสามารถเพิ่ม แก้ไข และลบคู่รหัสทีละรายการจากหน้าเว็บได้

ระบบเก็บข้อมูลแต่ละรอบแยกกัน ไม่แก้ทับข้อมูลดิบ และรวม `sum-qty` ของรหัสซ้ำก่อนเปรียบเทียบ

หากต้องการสร้างฐานข้อมูลผ่าน phpMyAdmin ด้วยตนเอง ให้นำเข้าไฟล์ `database/schema.sql` หลังจากสร้างฐานข้อมูลชื่อ `drug_stock_check`
