# คู่มือ Deploy ระบบ SSP_UP บน IIS + PHP + MariaDB

ชุดไฟล์ในโฟลเดอร์ `ssp_up_php/` เป็นเวอร์ชันที่แปลง Backend จาก ASP.NET Core (.NET 10) เป็น **PHP ล้วน** เพื่อรันบน **IIS + PHP + MariaDB** โดยใช้หน้าเว็บ `index.html` และ `db-shim.js` เดิมทั้งหมด

---

## 1. ความต้องการของระบบ (Prerequisites)
- **Windows Server + IIS**
- **IIS URL Rewrite Module 2.1** (ใช้ส่งคำขอ `api/*` ไปยัง `api/index.php`)
- **PHP 7.4 หรือ 8.x** (ผ่าน IIS FastCGI) โดยเปิด extension:
  - `pdo_mysql`
  - `mbstring`
  - `json` (มีในตัวสำหรับ PHP 8+)
- **MariaDB 10.2.1+** (แนะนำ 10.6 / 11.4)

---

## 2. นำเข้าฐานข้อมูล MariaDB

1. นำเข้าไฟล์ `mariadb/mariadb/ssp_up_mariadb.sql` (มีทั้ง Schema 20 ตาราง และข้อมูลล่าสุด 2 ปีภาค) เข้า MariaDB:
   ```powershell
   mysql -u root -p < "D:\Dev\Lab_Physio\mariadb\mariadb\ssp_up_mariadb.sql"
   ```
   > หมายเหตุ: หากต้องการเริ่มจากฐานข้อมูลว่าง ให้รัน `ssp_up/ssp_up/Sql/mariadb/01_schema.sql` และ `02_appdoc.sql` แทน

2. สร้าง User MariaDB แยกเฉพาะแอปนี้ (ห้ามใช้ `root` และควรตั้งรหัสผ่านใหม่):
   ```sql
   CREATE USER IF NOT EXISTS 'ssp_up'@'127.0.0.1' IDENTIFIED BY 'ใส่รหัสผ่านที่แข็งแรงที่นี่';
   GRANT SELECT, INSERT, UPDATE, DELETE ON `ssp_up`.* TO 'ssp_up'@'127.0.0.1';
   FLUSH PRIVILEGES;
   ```

---

## 3. ตั้งค่าไฟล์ `config.php`

1. คัดลอกโฟลเดอร์ `ssp_up_php` ทั้งหมดไปไว้บน IIS เช่น `C:\inetpub\wwwroot\ssp_up` (จะวางที่ Root ของ Site หรือวางเป็น Subfolder/Application ก็ได้ เพราะ routing และ frontend ใช้ relative path ทั้งหมด)
2. สร้าง `cookie_secret` แบบสุ่ม 64 ตัวอักษรด้วย PowerShell:
   ```powershell
   -join ((1..32) | ForEach-Object { '{0:x2}' -f (Get-Random -Max 256) })
   ```
3. แก้ไขไฟล์ `config.php`:
   - `db.host`, `db.port`, `db.database`, `db.username`, `db.password` ให้ตรงกับ MariaDB ที่ตั้งไว้
   - `auth.cookie_secret` ใส่ค่าที่สุ่มได้จากข้อ 2
   - `auth.cookie_secure` แนะนำตั้งเป็น `'auto'` (หรือ `true` ถ้าใช้ HTTPS เสมอ)
   - `enable_projection` ตั้ง `true` เพื่อให้สร้างตารางรายงาน 18 ตารางอัตโนมัติหลังบันทึกทุกครั้ง

---

## 4. ตั้งค่าบน IIS

1. **เพิ่ม Site หรือ Convert Folder เป็น Application** บน IIS Manager ชี้ไปที่โฟลเดอร์ `ssp_up_php`
2. **ตรวจสอบ Handler Mapping ของ PHP (`PHP_via_FastCGI`)**:
   - เปิด **Handler Mappings** → ดับเบิลคลิก PHP FastCGI → **Request Restrictions** → แท็บ **Verbs**
   - ตรวจสอบว่าอนุญาต **`All verbs`** หรือระบุ **`GET,HEAD,POST,PUT,DELETE`** (จำเป็นมาก เพราะระบบบันทึกข้อมูลด้วย `PUT` และลบด้วย `DELETE`)
3. **ตรวจสอบ WebDAV**:
   - ไฟล์ `web.config` ได้ใส่ `<remove name="WebDAVModule" />` และ `<remove name="WebDAV" />` ไว้ให้แล้ว เพื่อไม่ให้ WebDAV ดักจับ `PUT`/`DELETE`
4. **ตั้งสิทธิ์โฟลเดอร์ (NTFS Permissions)**:
   - ให้สิทธิ์ `Read & Execute` แก่ `IIS_IUSRS` บนโฟลเดอร์ `ssp_up_php` (แอปนี้ไม่จำเป็นต้องเขียนไฟล์ลงดิสก์ ยิ่งปลอดภัยขึ้น)

---

## 5. ทดสอบหลัง Deploy

1. **เช็กการเชื่อมต่อฐานข้อมูล**:
   เปิด `https://<server>/ssp_up/api/health`
   ควรได้ JSON:
   ```json
   {"ok":true,"provider":"MariaDB","version":...}
   ```
2. **เช็กการบล็อกไฟล์ลับ (Security Check)**:
   ลองเปิด `https://<server>/ssp_up/config.php` และ `https://<server>/ssp_up/src/Db.php`
   **ต้องได้ HTTP 404.8 (Hidden Segment)** ห้ามเปิดอ่านได้เด็ดขาด
3. **เช็กหน้าเว็บและเข้าสู่ระบบ**:
   - เปิด `https://<server>/ssp_up/`
   - ล็อกอินด้วยบัญชีผู้ดูแลระบบที่มีอยู่ในฐานข้อมูล (`tichanon.pr`)
   - ทดลองแก้ไขข้อมูลเล็กน้อย ตรวจสอบว่าสถานะขึ้น `ฐานข้อมูล: บันทึกแล้ว` แล้วรีเฟรชหน้าเพื่อยืนยันว่าข้อมูลถูกบันทึกจริง

---

## 6. คำแนะนำด้านความปลอดภัยเพิ่มเติม (Hardening)
- **บังคับใช้ HTTPS** บน IIS เพื่อป้องกันการดักฟังรหัสผ่านและ Cookie (`ssp_up_auth`)
- **ตั้งค่า `php.ini` บน Production**:
  - `display_errors = Off`
  - `expose_php = Off`
  - `log_errors = On`
- **เปลี่ยนรหัสผ่านฐานข้อมูล**: อย่าใช้รหัสผ่านเก่าจาก `appsettings.json` เดิม ให้ตั้งรหัสผ่านใหม่บน MariaDB และใส่ใน `config.php`
- **สำรองข้อมูล MariaDB** เป็นประจำด้วย `mariadb-dump --single-transaction ssp_up`
