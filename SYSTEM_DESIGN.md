# 🏛️ WhatEat SaaS — System Design

ยกระดับจาก "multi-user app" → **SaaS แบบสมัครสมาชิก** (Free/Pro) พร้อมสิทธิ์การใช้งาน + ปรับ UI/UX

---

## 1. Requirements

**Functional**
- สมาชิกมีแพ็กเกจ **Free / Pro** (ต่ออายุได้, หมดอายุ→ลดเป็น Free อัตโนมัติ)
- **สิทธิ์/โควต้า** ต่อฟีเจอร์ (เช่น เชฟ AI, แกะรูป, แนะนำร้าน) + feature gating
- **สวิตช์เปิด/ปิดฟีเจอร์** (feature flags) จากหลังบ้าน — แยกจาก quota gating: gating = จำกัดจำนวนครั้ง/แผน, flags = เปิด-ปิดทั้งฟีเจอร์สำหรับทุกคน (`meal_log` / `image` / `chef`)
- หน้า **บัญชี & แพ็กเกจ** — ดูแผนปัจจุบัน, การใช้งานคงเหลือ, อัปเกรด
- แอดมินกำหนด/ต่อแผนให้ผู้ใช้ได้ (manual activation)
- UI ใช้ง่าย แบ่งเมนูชัด สัดส่วนดี (mobile-first, bottom nav)

**Non-functional**
- คงสถาปัตยกรรมเดิม (PHP 8/PDO/MariaDB, vanilla) — ไม่เพิ่ม dependency หนัก
- โควต้า reset รายวัน, enforce ฝั่ง server (เชื่อถือได้)
- เปลี่ยนนิยามแผน/ลิมิตได้โดยไม่แตะโค้ด (เก็บใน DB `plans.limits` JSON)

---

## 2. High-Level Design

```
                 ┌────────────── Web App (mobile-first, tabbed) ──────────────┐
                 │  หน้าหลัก   │  ประวัติ   │  สถิติ   │  บัญชี/แพ็กเกจ          │
                 └─────┬───────────┬──────────┬───────────┬────────────────────┘
                       │ fetch (X-CSRF-Token)                                   
                 ┌─────▼──────────────────────────────────────────────────────┐
                 │ app/actions.php  ──►  PlanService.gate(feature)             │
                 │   (เช็คสิทธิ์/โควต้า ก่อนเรียก Meal/Gemini/Places)          │
                 └─────┬───────────────────────────────────────────────────────┘
       LINE/TG ─► n8n ─┤                                                        
                 ┌─────▼─────┐  ┌──────────────┐  ┌──────────────┐
                 │  users    │  │ usage_counters│  │ subscriptions│
                 │ (plan_code)│ │ (รายวัน/ฟีเจอร์)│ │ (ประวัติชำระ) │
                 └───────────┘  └──────────────┘  └──────────────┘
                 ┌───────────┐
                 │   plans   │  free / pro (+ limits JSON)
                 └───────────┘
```

---

## 3. Data Model

```sql
plans(code PK, name, price_month, limits JSON, is_active)
  -- limits: {"chef":3,"image":3,"places":5,"history":30,"stats_days":7}  (null = ไม่จำกัด)

users  + plan_code VARCHAR(20) DEFAULT 'free'
       + plan_expires_at DATETIME NULL     -- null = ไม่หมด (free/lifetime)

usage_counters(user_id, feature, yday DATE, cnt)   PK(user_id,feature,yday)
subscriptions(id, user_id, plan_code, status, started_at, expires_at, amount, method, ref)
```

**แผนที่เสนอ (ปรับได้ใน `plans.limits`):**

| ฟีเจอร์ | Free | Pro |
|---|---|---|
| บันทึกการกิน / สุ่มเมนู | ไม่จำกัด | ไม่จำกัด |
| เชฟ AI (#ขอสูตร) | 3/วัน | ไม่จำกัด |
| แกะเมนูจากรูป | 3/วัน | ไม่จำกัด |
| แนะนำร้าน (Places) | 5/วัน | ไม่จำกัด |
| ประวัติย้อนหลัง | 30 รายการ | ไม่จำกัด |
| สถิติย้อนหลัง | 7 วัน | เต็ม |
| ราคา | 0 | 99 บาท/เดือน |

---

## 4. Permission / Quota Enforcement

**PlanService** (หัวใจของการ gate):
- `planOf(uid)` → คืน plan ที่ใช้ได้จริง (ถ้า `plan_expires_at` < now → downgrade เป็น free)
- `limit(uid, feature)` → ตัวเลขลิมิต (null = ไม่จำกัด)
- `usageToday(uid, feature)` → ใช้ไปแล้วกี่ครั้งวันนี้
- `check(uid, feature)` → `['ok'=>bool, 'remaining'=>int|null, 'limit'=>...]`
- `consume(uid, feature)` → +1 (เรียกหลังทำสำเร็จ)
- `gate(uid, feature)` → ถ้าเกิน → `json_error(402, 'เกินโควต้า อัปเกรด Pro')`

**จุด enforce** (`app/actions.php`):
- `chef` → gate('chef') ก่อนเรียก Gemini → consume เมื่อสำเร็จ
- `extract` (รูป) → gate('image')
- `random` (ตอนจะค้น Places) → gate('places') เฉพาะเมื่อมีพิกัด
- `history` → จำกัด `limit` ตามแผน
- `stats` → จำกัด `days` ตามแผน

> LINE/TG (ผ่าน n8n/API) ใช้ PlanService เดียวกันได้ (ผูกกับ user เดียวกัน)

### 4b. Feature Flags (เปิด/ปิดฟีเจอร์ทั้งระบบ)

ต่างจาก quota gating: **flags = เปิด/ปิดทั้งฟีเจอร์สำหรับทุกคน** (ไม่เกี่ยวกับแผน/โควต้า) แก้จาก `dashboard/settings.php`

- เก็บใน `config['features']` = `{ meal_log, image, chef }` (default = เปิดทั้งหมด, `?? true` → เข้ากันได้กับ config เดิม)
- helper กลาง (`src/helpers.php`): `feature_on($key)` และ `guard_feature($key, $reply, …)` (ตอบข้อความสุภาพแล้วจบ request)
- **enforce 3 เส้นทาง** (เว็บแอปกับ n8n เป็นคนละ code path — ต้องกันทั้งคู่):

| เส้นทาง | จุด enforce | เมื่อปิด |
|---|---|---|
| เว็บแอป — UI | `app/index.php` (`<?php if feature_on() ?>` + JS `FEAT`) | ซ่อนการ์ด/ปุ่ม |
| เว็บแอป — backend | `app/actions.php` `case log/image/chef` | HTTP 403 |
| n8n | `api/{log_meal,extract_menu,chef}.php` (`guard_feature`) | reply + `feature_disabled:true` |

> หลักการ: UI ซ่อนเพื่อ UX, backend/API กันจริงเพื่อ security (กัน bypass เรียกตรง)

---

## 5. UI/UX Restructure (mobile-first)

เดิม: หน้าเดียวเลื่อนยาว → ใหม่: **แท็บล่าง (bottom nav) 4 ส่วน**
1. **🍽️ หน้าหลัก** — สุ่มเมนู (+ร้าน) · บันทึกการกิน · ส่งรูป
2. **📜 ประวัติ** — รายการกิน (ดู/แก้/ลบ)
3. **📊 สถิติ** — Top เมนู · กราฟ
4. **👤 บัญชี** — แผนปัจจุบัน · โควต้าคงเหลือ · อัปเกรด · ออกจากระบบ

ข้อดี: สัดส่วนจอชัด, นิ้วเอื้อมถึง (bottom), แต่ละงานแยกหน้าจอไม่รก, โหลดเฉพาะส่วนที่ใช้

**Feature gating UI:** ปุ่ม Pro มีป้าย 🔒 + เหลือโควต้าเท่าไร, เกินแล้วเด้ง modal ชวนอัปเกรด

---

## 6. Migration (จากระบบเดิม)
1. สร้างตาราง `plans` + seed free/pro
2. `users` เพิ่ม `plan_code` (default 'free') + `plan_expires_at` → **ผู้ใช้เดิมเป็น Free ทันที**
3. สร้าง `usage_counters`, `subscriptions`
4. เพิ่ม PlanService + enforce — ของเดิมทำงานต่อได้ (free quota)
5. แอดมินเลือก grant Pro ให้บัญชีที่ต้องการ

**Backward compatible:** ไม่มี breaking change — ผู้ใช้/ข้อมูลเดิมอยู่ครบ

---

## 7. Trade-offs & ของที่จะ revisit
- **Payment**: เริ่มที่ manual activation (แอดมิน) + โครงสร้าง `subscriptions` พร้อมต่อ PromptPay/Stripe ภายหลัง — *trade-off: ไม่ auto แต่เริ่มเก็บเงินได้เลย*
- **โควต้าเก็บใน DB รายวัน** — ง่าย/เชื่อถือได้ vs. Redis (เร็วกว่าแต่เพิ่ม infra) → เลือก DB เพราะ scale ปัจจุบันพอ
- **limits เก็บเป็น JSON ใน DB** — ยืดหยุ่นเปลี่ยนแผนได้ไม่ต้อง deploy
- โตขึ้นค่อยเพิ่ม: team/family plan, annual billing, webhook ชำระเงิน, audit log การใช้สิทธิ์
