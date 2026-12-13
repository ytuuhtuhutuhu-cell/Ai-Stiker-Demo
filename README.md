# AI StickerHub (GitHub Ready)

โปรเจกต์ระบบจัดการคลังสติกเกอร์ AI พัฒนาด้วย **PHP + MySQL** ที่ปรับโครงสร้างและไฟล์เชื่อมต่อฐานข้อมูลให้พร้อมนำขึ้น GitHub และนำไปรันต่อบน XAMPP หรือโฮสต์ PHP + MySQL

## วิธีใช้งานในเครื่อง (XAMPP)
1. โคลนหรือดาวน์โหลด Repository นี้ไปไว้ในโฟลเดอร์ `htdocs` ของ XAMPP (เช่น `htdocs/ai-stickerhub`)
2. เปิด phpMyAdmin และนำเข้าไฟล์ `database.sql` (หรือปล่อยให้ `api/db.php` สร้างตารางและหมวดหมู่เริ่มต้นเมื่อเชื่อมต่อฐานข้อมูล `ai_stickerhub`)
3. เปิดใช้งาน Apache และ MySQL ใน XAMPP แล้วเข้าใช้งานผ่านเบราว์เซอร์

## วิธีตั้งค่าเมื่อย้ายขึ้นเซิร์ฟเวอร์ออนไลน์ (PHP + MySQL)
- สร้างฐานข้อมูล MySQL บนโฮสต์และนำเข้า `database.sql`
- ตั้งค่า Environment Variables: `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS` และ `APP_DEBUG` ให้ตรงกับข้อมูลจริงของโฮสต์
- ตรวจสอบสิทธิ์การเขียนไฟล์ของโฟลเดอร์ `uploads/avatars/` และ `uploads/stickers/`

## หมายเหตุเกี่ยวกับ GitHub Pages
- GitHub Pages รองรับเฉพาะเว็บแบบ Static (HTML/CSS/JS) จึงรันไฟล์ `.php` และฐานข้อมูล MySQL โดยตรงบน GitHub Pages ไม่ได้
