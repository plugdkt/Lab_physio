# SSP_UP — Staff schedule-Physiology-UP (PHP + MariaDB / IIS)

ระบบจัดตารางสอนและสุ่มผู้คุมแล็บ สาขาสรีรวิทยา มหาวิทยาลัยพะเยา (พอร์ต Backend จาก ASP.NET Core เป็น PHP ล้วนสำหรับ Deploy บน **IIS + PHP + MariaDB** และรองรับการรันทดสอบบน **Docker**)

## โครงสร้างโปรเจกต์
- `ssp_up_php/` — ชุดไฟล์พร้อม Deploy ขึ้น IIS + PHP + MariaDB
  - `index.html`, `db-shim.js` — หน้าเว็บ Single-page application
  - `api/index.php` — REST API Front Controller (`/api/auth.js`, `/api/login`, `/api/logout`, `/api/verify-admin`, `/api/users/{id}/password`, `/api/docs`, `/api/health`, `/api/projection`)
  - `src/Db.php` — PDO MariaDB (`AppDoc` + `AppMeta`)
  - `src/Auth.php` — HMAC-SHA256 Signed HttpOnly Cookie Auth
  - `src/Projector.php` — Project ข้อมูลจาก `AppDoc` ลงตารางรายงาน Relational 18 ตารางอัตโนมัติ
  - `sql/01_schema.sql`, `sql/02_appdoc.sql` — Schema ตาราง MariaDB ทั้งหมด (20 ตาราง)
  - `web.config` — IIS URL Rewrite + ปิด WebDAV + บล็อกไฟล์ลับ + Security Headers
  - `config.example.php` — เทมเพลตตั้งค่า (คัดลอกเป็น `config.php` ก่อนใช้งาน)
  - `DEPLOY_IIS.md` — คู่มือ Deploy บน IIS อย่างละเอียด
- `docker-compose.yml` & `docker/` — ชุดรันทดสอบในเครื่องด้วย Docker (`php:8.3-apache` + `mariadb:11.4`)

## การ Deploy บน IIS + PHP + MariaDB
ดูขั้นตอนเต็มใน [`ssp_up_php/DEPLOY_IIS.md`](ssp_up_php/DEPLOY_IIS.md)

## การรันทดสอบบน Docker (Local)
```bash
docker compose up -d --build
```
เปิดใช้งานได้ที่ `http://localhost:8090` (ตรวจสอบสถานะที่ `http://localhost:8090/api/health`)
