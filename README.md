# 🍽️ WhatEat — ระบบผู้ช่วยจัดการอาหารส่วนตัว (Personal Food Assistant)

แก้ปัญหา *"ลืมว่ากินอะไรไป"* และ *"มื้อนี้กินอะไรดี"* ผ่าน **LINE OA** และ **Telegram**
โดยมี **n8n** เป็นตัวกลาง, **PHP API** จัดการตรรกะ/ฐานข้อมูล และ **Gemini AI** เป็นเชฟส่วนตัว

```
┌──────────┐   webhook   ┌─────────┐   REST + X-API-Key   ┌───────────────┐
│ LINE / TG │ ─────────▶ │   n8n   │ ───────────────────▶ │  PHP API (นี่) │
└──────────┘             └─────────┘                      │  + MariaDB     │
      ▲                       │                           │  + Gemini      │
      └───── ตอบกลับผู้ใช้ ◀────┘                           └───────┬───────┘
                                                                  ▼
                                                        🖥️  Dashboard (สวยหรู)
```

n8n รู้เรื่อง "แพลตฟอร์ม" (รูปแบบ webhook/การตอบ) ส่วน PHP เป็น **API กลางที่ไม่ผูกแพลตฟอร์ม** —
ทำให้ LINE และ Telegram ใช้ backend ตัวเดียวกันได้ทันที

---

## 📂 โครงสร้างไฟล์

```
whateat/
├─ config/
│  ├─ config.php              # ค่า default ของระบบ  ← แก้ก่อนใช้
│  ├─ settings.local.php      # ค่าที่แก้ผ่านหน้าเว็บ (สร้างอัตโนมัติ, merge ทับ config.php)
│  └─ .htaccess               # ปิดการเข้าถึงโฟลเดอร์ config ผ่านเว็บ
├─ db/schema.sql              # ตาราง users / menu_master / meal_logs / message_logs (+ seed)
├─ src/
│  ├─ Database.php            # PDO singleton
│  ├─ helpers.php             # auth, อ่าน input, get_or_create_user ฯลฯ
│  ├─ MealService.php         # logMeal / smartRandom / stats
│  └─ GeminiService.php       # chef() + extractMenu() (vision)
├─ api/
│  ├─ log_meal.php            # ฟีเจอร์ 1 — บันทึกการกิน
│  ├─ extract_menu.php        # ฟีเจอร์ 1 — ส่งรูป → ชื่อเมนู (+ auto log)
│  ├─ random.php              # ฟีเจอร์ 2 — Smart Random
│  ├─ stats.php               # ฟีเจอร์ 2 — สถิติ (ข้อความสำหรับแชท)
│  └─ chef.php                # ฟีเจอร์ 3 — เชฟส่วนตัว AI
├─ index.php                  # หน้าแรก — เลือกเข้า "เว็บแอป" หรือ "หลังบ้านแอดมิน"
├─ app/                        # 🍽️ เว็บแอปสำหรับผู้ใช้ทั่วไป (สมาชิกหลายคน)
│  ├─ index.php               # หน้าใช้งานแบบการ์ด (บันทึก/สุ่ม/สถิติ/ขอสูตร/ส่งรูป)
│  ├─ actions.php             # ตัวกลางฝั่งเซิร์ฟเวอร์ (เรียก Service ตรง ไม่เปิด API key)
│  ├─ auth.php                # ระบบสมาชิกผู้ใช้เว็บ (platform='web')
│  ├─ login.php / register.php / logout.php
│  └─ _auth_form.php          # ฟอร์ม login/สมัคร (ใช้ร่วม)
├─ dashboard/                 # หลังบ้านแอดมิน (ต้อง login)
│  ├─ index.php               # แดชบอร์ดสถิติ (ธีมดำ-ทอง หรูหรา)
│  ├─ data.php                # JSON ป้อนแดชบอร์ด
│  ├─ login.php / logout.php  # ระบบเข้าสู่ระบบ (session)
│  ├─ menus.php               # จัดการคลังเมนู (เพิ่ม/แก้/ลบ/เปิด-ปิด)
│  ├─ users.php               # จัดการผู้ใช้
│  ├─ messages.php            # ดูบทสนทนา (ผู้ใช้คุยอะไรกับบอท)
│  ├─ settings.php            # ตั้งค่าระบบผ่านเว็บ (รหัส/key/เปิด-ปิดฟีเจอร์/Smart Random)
│  └─ export.php              # ส่งออก CSV (users/meals/messages/stats)
└─ n8n/
   ├─ WhatEat-LINE.json       # workflow พร้อม import
   ├─ WhatEat-Telegram.json
   └─ richmenu/
      ├─ richmenu.json        # นิยามปุ่ม Rich Menu (6 ปุ่ม)
      ├─ richmenu-image.html  # เปิดในเบราว์เซอร์ → ดาวน์โหลดรูป 2500×1686
      └─ setup.php            # CLI อัปโหลด Rich Menu ขึ้น LINE
```

---

## 🚀 ติดตั้ง (5 ขั้น)

1. **วางโปรเจกต์** ไว้ที่ `C:\xampp\htdocs\whateat` (วางแล้ว) แล้วเปิด Apache + MySQL ใน XAMPP

2. **สร้างฐานข้อมูล** — เปิด phpMyAdmin → Import → เลือก `db/schema.sql` (แนะนำ)
   หรือรันผ่าน CLI โดย**ระบุ charset เป็น utf8mb4** เพื่อกันชื่อไทยเพี้ยน:
   `mysql -u root --default-character-set=utf8mb4 < db/schema.sql`
   (ไฟล์ schema มี `SET NAMES utf8mb4;` กำกับไว้แล้ว แต่ระบุ flag ด้วยจะชัวร์ที่สุด)

3. **แก้ `config/config.php`**
   - `api_key` → เปลี่ยนเป็นค่าสุ่มยาว ๆ (และใส่ให้ตรงในทุก node ของ n8n)
   - `gemini.api_key` → วาง key จาก https://aistudio.google.com/apikey

4. **เปิดแดชบอร์ด** → http://localhost/whateat/dashboard/

5. **Import workflow เข้า n8n** (`n8n/*.json`) แล้วตั้งค่า credential + token:
   - LINE: ใส่ `Channel access token` ใน node *Download Image* และ *LINE Reply*
     แล้วเอา Production URL ของ webhook ไปวางใน LINE Developers Console
   - Telegram: สร้าง bot กับ @BotFather → ใส่ token ใน credential *WhatEat Bot*

> ถ้า n8n รันคนละเครื่อง/ใน Docker ให้เปลี่ยน `http://localhost/whateat/...`
> เป็น IP หรือ `http://host.docker.internal/whateat/...`

---

## 🔌 API Reference

ทุก endpoint ต้องส่ง header **`X-API-Key: <ค่าใน config>`**

| Endpoint | Method | Body หลัก | ใช้ทำอะไร |
|---|---|---|---|
| `/api/log_meal.php`     | POST | `platform, user_id, menu_name` | บันทึกมื้ออาหาร |
| `/api/extract_menu.php` | POST | `image_base64` หรือ `image_url` (+`auto_log`) | แกะชื่อเมนูจากรูป |
| `/api/random.php`       | POST | `platform, user_id, count?` | สุ่มเมนูฉลาด |
| `/api/stats.php`        | POST | `platform, user_id, days?` | สถิติการกิน |
| `/api/chef.php`         | POST | `menu_name` | ขอสูตรจากเชฟ AI |

ทุก response มีรูปแบบ:
```json
{ "ok": true, "data": { ... }, "reply": "ข้อความพร้อมส่งให้ผู้ใช้" }
```
ฟิลด์ **`reply`** คือข้อความสำเร็จรูป — n8n หยิบไปตอบผู้ใช้ได้เลยโดยไม่ต้องจัดรูปแบบเอง

### ทดสอบเร็ว ๆ ด้วย curl
```bash
curl -X POST http://localhost/whateat/api/log_meal.php \
  -H "X-API-Key: CHANGE_ME_super_secret_key_2026" \
  -H "Content-Type: application/json" \
  -d '{"platform":"telegram","user_id":"123","display_name":"ต้น","menu_name":"ข้าวกะเพราไก่"}'
```

---

## 💬 คำสั่งสำหรับผู้ใช้ (ตั้งใน n8n แล้ว)

| ผู้ใช้พิมพ์/ส่ง | ระบบทำ |
|---|---|
| ชื่อเมนู เช่น `ข้าวมันไก่` | บันทึกลงประวัติ |
| 📸 ส่งรูปอาหาร | AI แกะชื่อเมนู + บันทึกอัตโนมัติ |
| `สุ่มเมนู` / `🎲` / `มื้อนี้กินอะไรดี` | สุ่มเมนู (เลี่ยงของที่เพิ่งกิน) |
| `สถิติ` / `📊` | สรุป Top 5 + จำนวนมื้อ |
| `#ขอสูตร ต้มยำกุ้ง` (TG: `/recipe ต้มยำกุ้ง`) | เชฟ AI บอกสูตรละเอียด |

> แนะนำตั้งปุ่มเหล่านี้เป็น **LINE Rich Menu** เพื่อกดง่าย ไม่ต้องพิมพ์

---

## 🧠 ตรรกะ Smart Random
1. **สุ่มเฉพาะเมนูประเภท "อาหารหลัก" (`food_type = 'main'`)** — ไม่สุ่มน้ำ/ของหวาน/ของว่าง
2. ตัดเมนูที่ผู้ใช้กินไปแล้วใน **3 วันล่าสุด** (กันจำเจ — ปรับใน config)
3. ถ่วงน้ำหนักด้วยความถี่ที่เคยกิน → เมนูโปรดมีโอกาสออกบ่อยขึ้น (`favorite_boost`)
4. ถ้าทุกเมนูโดนตัดหมด จะ fallback มาใช้คลัง (อาหารหลัก) เต็ม

> **ประเภทอาหาร (`food_type`)** ตั้งได้ในหน้าจัดการเมนู: อาหารหลัก / น้ำ-เครื่องดื่ม / ของหวาน / ของว่าง / อื่นๆ
> เมนูที่ระบบสร้างอัตโนมัติตอนผู้ใช้บันทึก จะเป็น "อาหารหลัก" ก่อน แล้วแอดมินค่อยปรับประเภทภายหลังได้

## 🗺️ แนะนำร้านอาหารใกล้เคียง (Google Places)

สุ่มเมนูแล้ว **แนะนำร้านใกล้ๆ ที่รีวิวดี** ให้ด้วย — ทำงานทั้ง LINE / Telegram / เว็บแอป

- **ส่งตำแหน่ง** (LINE/Telegram location message หรือกด "📍 แนะนำร้านใกล้ฉัน" บนเว็บ)
- ระบบสุ่มเมนู → ค้นร้านด้วยชื่อเมนู (รัศมี 3 กม.) → กรอง rating ≥ 4.0 → จัดอันดับ **แบบผสม** (คะแนน + จำนวนรีวิว + ความใกล้) → **Top 3**
- แต่ละร้าน: ชื่อ · ⭐ คะแนน · จำนวนรีวิว · ระยะทาง · ลิงก์ Google Maps · ปุ่มสั่ง **GrabFood**
- **พิกัดถูกแคช 3 ชม.** (อยู่ที่เดิมทั้งวันไม่ต้องส่งซ้ำ) · **ผล Places แคช 45 นาที** (ประหยัดค่า API)
- LINE ตอบเป็น **Flex Carousel** (ดูตัวอย่าง [n8n/flex-restaurant-carousel.sample.json](n8n/flex-restaurant-carousel.sample.json))

> ⚙️ ต้องมี Google Places API key ก่อน — วิธีขอ + เรื่องค่าใช้จ่าย (มีโควต้าฟรี) ดู **[SETUP_GOOGLE_PLACES.md](SETUP_GOOGLE_PLACES.md)**
> ถ้ายังไม่ใส่ key ระบบยังทำงานปกติ แค่แสดงเมนู + ปุ่ม GrabFood โดยไม่มีร้าน (degrade graceful)

---

## 🍽️ เว็บแอปสำหรับผู้ใช้ (ใช้งานบนเบราว์เซอร์)

นอกจาก LINE/Telegram ผู้ใช้ยังใช้ฟีเจอร์ทั้งหมดผ่านเว็บได้ที่ **http://localhost/whateat/app/**

- **สมาชิกหลายคน** — สมัคร/ล็อกอินแยกบัญชี (เก็บเป็น `platform='web'` ในตาราง `users` เดียวกัน
  ดังนั้นประวัติ/สถิติ/บทสนทนาของผู้ใช้เว็บโผล่ในหน้าแอดมินด้วย)
- **UI แบบการ์ด/ปุ่ม** ครบ 5 ฟีเจอร์: 📝 บันทึกการกิน · 🎲 สุ่มเมนู · 📊 สถิติ · 👨‍🍳 ขอสูตร AI · 📸 ส่งรูป
- ปลอดภัย: หน้าเว็บเรียก `app/actions.php` (ฝั่งเซิร์ฟเวอร์) ซึ่งเรียก Service โดยตรง
  **ไม่มีการเปิด API key ให้เบราว์เซอร์** และทุกอย่างผูกกับ session ของผู้ใช้ที่ล็อกอิน

> หน้าแรก `index.php` เป็นทางแยกให้เลือกเข้า "เว็บแอป (ผู้ใช้)" หรือ "หลังบ้าน (แอดมิน)"

## 🔐 ระบบ Login & จัดการเมนู (หน้าหลังบ้านแอดมิน)

- เปิด http://localhost/whateat/dashboard/ จะถูกพาไปหน้า **login**
- บัญชีเริ่มต้น: **`admin` / `whateat2026`** → เปลี่ยนได้ใน `config/config.php`
  สร้าง hash ใหม่ด้วย `php -r "echo password_hash('รหัสใหม่', PASSWORD_DEFAULT);"`
- ในแดชบอร์ดมีปุ่ม **🍱 จัดการเมนู** → หน้า `menus.php` สำหรับ
  เพิ่ม / แก้ไข / ลบ / เปิด-ปิดการใช้งานเมนู และค้นหา
  (เมนูที่ผู้ใช้บันทึกผ่านแชทจะถูกเติมเข้าคลังนี้อัตโนมัติ)
- ปุ่ม **👥 ผู้ใช้** → หน้า `users.php` สำหรับดูรายชื่อผู้ใช้ทุกแพลตฟอร์ม
  จำนวนมื้อ/เมนูล่าสุด แก้ชื่อเรียก ลบผู้ใช้ (ลบประวัติการกินตามไปด้วยแบบ CASCADE)
  และกด **📊 สถิติ** เพื่อเจาะดูแดชบอร์ดของผู้ใช้รายคน (`index.php?user_id=`)

## 💬 ดูบทสนทนา (Message Log)

- หน้า `messages.php` เก็บทุกการคุยระหว่างผู้ใช้กับบอท (พิมพ์อะไรมา / บอทตอบอะไร)
  แสดงแบบ chat bubble กรองตาม **ประเภท** (บันทึก/สุ่ม/สถิติ/ขอสูตร/ส่งรูป/วิธีใช้)
  และตาม **ผู้ใช้** ค้นหาในข้อความได้ + แบ่งหน้า
- บันทึกอัตโนมัติจากทุก API endpoint (ตาราง `message_logs`) — ล้าง log ได้จากปุ่มในหน้า

## 📤 ส่งออกข้อมูล CSV

ปุ่ม **⬇️ CSV** มีในหน้าแดชบอร์ด/ผู้ใช้/บทสนทนา หรือเรียก `export.php` ตรง ๆ:

| URL | ได้ไฟล์ |
|---|---|
| `export.php?type=meals&days=30` | ประวัติการกินทั้งหมด (กรอง `user_id`/`days` ได้) |
| `export.php?type=stats` | สรุปความถี่เมนู |
| `export.php?type=users` | รายชื่อผู้ใช้ + สถิติย่อ |
| `export.php?type=messages` | บทสนทนาทั้งหมด |

> ไฟล์มี UTF-8 BOM → เปิดด้วย Excel แล้วภาษาไทยไม่เพี้ยน

## ⚙️ ตั้งค่าระบบผ่านเว็บ

หน้า `settings.php` แก้ได้โดยไม่ต้องแตะโค้ด (บันทึกลง `config/settings.local.php` ซึ่ง merge ทับ `config.php`):
- 🔐 เปลี่ยนรหัสผ่านผู้ดูแล (ต้องยืนยันรหัสปัจจุบัน)
- 🔗 API Key ของ n8n · Gemini API key + model · LINE Channel Access Token
- 🧩 **เปิด/ปิดฟีเจอร์** (toggle): 📝 บันทึกการกิน · 📸 ส่งรูปอาหาร · 👨‍🍳 เชฟส่วนตัว
- 🎲 เงื่อนไข Smart Random (จำนวนวันตัดเมนูซ้ำ + น้ำหนักเมนูโปรด)

> **สวิตช์ฟีเจอร์** เก็บใน `config['features']` (ค่าเริ่มต้น = เปิดทั้งหมด) มีผลครบทั้ง 3 เส้นทาง:
> เว็บแอปจะซ่อนการ์ด + กันเรียก `actions.php` ตรง ๆ, ส่วน `api/*.php` (n8n) จะตอบข้อความสุภาพกลับแทน
> โดยไม่ต้องแก้ flow ใน n8n — เปิด/ปิดมีผลทันที ไม่ต้อง redeploy

> `settings.local.php` เก็บ secret — โฟลเดอร์ `config/` มี `.htaccess` ปิดการเข้าถึงผ่านเว็บแล้ว
> และไฟล์เป็น `.php` (ถ้าโดนเรียกตรง ๆ จะรันแล้วไม่แสดงอะไร)

## 🎛️ ติดตั้ง LINE Rich Menu (6 ปุ่ม)

1. เปิดไฟล์ `n8n/richmenu/richmenu-image.html` ในเบราว์เซอร์ → กด **ดาวน์โหลด JPG**
   (แนะนำ JPG เพราะ PNG อาจเกิน 1 MB ที่ LINE จำกัด) ได้ไฟล์ `rich-menu.jpg`
2. ใส่ `line.channel_access_token` ใน `config/config.php`
3. รัน: `php n8n/richmenu/setup.php rich-menu.jpg`
   สคริปต์จะ (1) สร้าง Rich Menu (2) อัปโหลดรูป (3) ตั้งเป็นเมนูเริ่มต้นให้อัตโนมัติ

ปุ่มทั้ง 6 (ตรงกับ `richmenu.json`): 🎲 สุ่มเมนู · 📊 สถิติ · 👨‍🍳 ขอสูตร · 📸 ส่งรูป · 📝 บันทึกเมนู · 🖥️ แดชบอร์ด

## 🔒 ความปลอดภัยที่ทำไว้แล้ว
- ✅ **CSRF protection** — ทุกฟอร์มแอดมิน/เว็บแอป + fetch (header `X-CSRF-Token`) ตรวจ token จาก session
- ✅ **กัน brute-force login** — จำกัด 8 ครั้ง/IP ใน 15 นาที (ตาราง `login_attempts`) ทั้งแอดมินและเว็บแอป
- ✅ **Session แข็งแรง** — cookie `HttpOnly` + `SameSite=Lax` + `Secure` (อัตโนมัติเมื่อเป็น HTTPS) + `use_strict_mode`
- ✅ **Error log ฝั่งเซิร์ฟเวอร์** — เขียนลง `logs/app-YYYY-MM-DD.log` (โฟลเดอร์มี `.htaccess` ปิดการเข้าถึง)
- ✅ **Ownership check** — ผู้ใช้แก้/ลบได้เฉพาะข้อมูลตัวเอง
- ✅ **API key** (n8n↔PHP) + `.htaccess` ปิดโฟลเดอร์ `config/` และ `logs/`

## 🛡️ ความปลอดภัยของ Webhook (ตั้งใน n8n — ต้องทำเองพร้อม secret ของคุณ)

กัน webhook ปลอม โดยตรวจลายเซ็นก่อนประมวลผล:

**LINE** — เพิ่ม Code node ต่อจาก *LINE Webhook* (เปิด option **Raw Body** ที่ node webhook ก่อน):
```js
const crypto = require('crypto');
const secret = 'YOUR_LINE_CHANNEL_SECRET';           // จาก config.line.channel_secret
const raw = $input.first().binary ? Buffer.from($input.first().binary.data.data,'base64').toString()
                                  : JSON.stringify($json.body);
const expected = crypto.createHmac('sha256', secret).update(raw).digest('base64');
if (expected !== $json.headers['x-line-signature']) throw new Error('Invalid LINE signature');
return $input.all();
```

**Telegram** — ตอน `setWebhook` ใส่ `secret_token` แล้วเพิ่ม Code node ตรวจ header:
```js
if ($json.headers['x-telegram-bot-api-secret-token'] !== 'YOUR_TELEGRAM_WEBHOOK_SECRET')
  throw new Error('Invalid Telegram secret');
return $input.all();
```
> ค่า secret เก็บอ้างอิงไว้ใน `config.php` (`line.channel_secret`, `telegram.webhook_secret`)

## 🔒 เช็กลิสต์ก่อนขึ้น production
- เปลี่ยน `api_key`, รหัสแอดมิน และอย่า commit `config/settings.local.php`
- ใช้ **HTTPS** (เพื่อให้ cookie `Secure` ทำงาน) และจำกัดสิทธิ์ DB user (ไม่ใช้ root)
- ตั้ง webhook signature ตามหัวข้อด้านบน
