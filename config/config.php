<?php
/**
 * WhatEat – Personal Food Assistant
 * ค่าตั้งค่ากลางของระบบ (Central Configuration)
 *
 * แนะนำ: ในงานจริงให้ย้ายค่า secret ไปไว้ใน Environment Variable
 * หรือไฟล์ .env ที่ไม่ commit ขึ้น git
 */

$config = [
    // ---------- ฐานข้อมูล (MariaDB / MySQL ใน XAMPP) ----------
    'db' => [
        'host'    => '127.0.0.1',
        'port'    => 3306,
        'name'    => 'whateat',
        'user'    => 'root',
        'pass'    => '',            // XAMPP default = ว่าง
        'charset' => 'utf8mb4',
    ],

    // ---------- กุญแจป้องกัน API (n8n ต้องส่ง header X-API-Key ให้ตรงค่านี้) ----------
    // เปลี่ยนเป็นค่าสุ่มยาว ๆ ก่อนใช้งานจริง เช่น bin2hex(random_bytes(24))
    'api_key' => 'CHANGE_ME_super_secret_key_2026',

    // ---------- บัญชีผู้ดูแล Dashboard (login) ----------
    // สร้าง hash ใหม่ด้วย: php -r "echo password_hash('รหัสใหม่', PASSWORD_DEFAULT);"
    'admin' => [
        'user'      => 'admin',
        // รหัสเริ่มต้น = whateat2026  (เปลี่ยนทันทีก่อนใช้จริง)
        'pass_hash' => '$2y$10$f28S/M3FAcnTKw760dM6pu15ft4u2Ijy/pIIXY9dpDiMXik.zXGfK',
    ],

    // ---------- LINE Messaging API ----------
    'line' => [
        'channel_access_token' => 'YOUR_LINE_CHANNEL_ACCESS_TOKEN',
        // ใช้ตรวจ signature ของ webhook ใน n8n (กัน webhook ปลอม) — ดู README หัวข้อ "ความปลอดภัยของ Webhook"
        'channel_secret'       => 'YOUR_LINE_CHANNEL_SECRET',
    ],

    // ---------- Telegram (secret token สำหรับตรวจ webhook) ----------
    'telegram' => [
        // ตั้งค่าเดียวกันนี้ตอน setWebhook (secret_token) แล้วให้ n8n ตรวจ header
        'webhook_secret' => 'YOUR_TELEGRAM_WEBHOOK_SECRET',
    ],

    // ---------- Gemini AI ----------
    'gemini' => [
        // วาง API key ที่ได้จาก https://aistudio.google.com/apikey
        'api_key' => 'YOUR_GEMINI_API_KEY_HERE',
        // โมเดลข้อความ + วิเคราะห์รูป (flash = เร็ว/ถูก เหมาะกับงานแชท)
        'model'   => 'gemini-2.5-flash',
        'base'    => 'https://generativelanguage.googleapis.com/v1beta',
        'timeout' => 30,
    ],

    // ---------- สวิตช์เปิด/ปิดฟีเจอร์ (แก้ผ่าน dashboard/settings.php ได้) ----------
    // ปิดตัวไหน = API ตัวนั้นจะตอบข้อความสุภาพกลับไปแทนการทำงาน (n8n ไม่ต้องแก้ flow)
    'features' => [
        'meal_log' => true,   // บันทึกมื้ออาหาร (log_meal.php)
        'image'    => true,   // ส่งรูปอาหาร -> แกะเมนู (extract_menu.php)
        'chef'     => true,   // เชฟส่วนตัว #ขอสูตร (chef.php)
    ],

    // ---------- ตรรกะ Smart Random ----------
    'recommender' => [
        // ตัดเมนูที่กินไปแล้วในรอบกี่วันล่าสุด (กันจำเจ)
        'exclude_recent_days' => 3,
        // ถ่วงน้ำหนักเมนูที่กินบ่อย (favorite) ให้ออกบ่อยขึ้นแค่ไหน
        'favorite_boost'      => 2.0,
    ],

    // ---------- Google Places API (New) — แนะนำร้านอาหารใกล้เคียง ----------
    // วิธีขอ key + เรื่องค่าใช้จ่าย ดูไฟล์ SETUP_GOOGLE_PLACES.md
    'google' => [
        'places_api_key'       => 'YOUR_GOOGLE_PLACES_KEY',
        'places_endpoint'      => 'https://places.googleapis.com/v1/places:searchText',
        'search_radius_m'      => 3000,     // รัศมีค้นหา (เมตร)
        'min_rating'           => 4.0,      // กรองเฉพาะร้านคะแนน >= ค่านี้
        'top_n'                => 3,        // เอากี่ร้าน
        'cache_minutes'        => 45,       // แคชผล Places นานกี่นาที (ลดค่า API)
        'location_cache_hours' => 3,        // ใช้พิกัดเดิมได้ภายในกี่ชั่วโมง
        'language'             => 'th',
        'region'               => 'th',
        // น้ำหนักจัดอันดับแบบผสม (รวม = 1.0)
        'rank_weights'         => ['rating' => 0.4, 'reviews' => 0.3, 'distance' => 0.3],
    ],

    // ลิงก์ค้นหา GrabFood (ต่อท้ายด้วยชื่อเมนูที่ urlencode แล้ว)
    'grab_search_url' => 'https://food.grab.com/th/th/restaurants?search=',

    // ---------- การชำระเงิน (PromptPay + ช่องทางอื่น) ----------
    'payment' => [
        // เบอร์พร้อมเพย์ (08xxxxxxxx) หรือเลขบัตรประชาชน/นิติบุคคล 13 หลัก
        'promptpay_id'  => 'YOUR_PROMPTPAY_ID',
        // ชื่อบัญชี/ร้านที่แสดงคู่กับ QR
        'payee_name'    => 'WhatEat',
        // ช่องทางติดต่อแอดมินกรณีต้องการชำระวิธีอื่น (โอนธนาคาร ฯลฯ)
        'admin_contact' => 'LINE: @whateat (เปลี่ยนเป็นช่องทางจริงของคุณ)',
    ],

    // ---------- ทั่วไป ----------
    'timezone' => 'Asia/Bangkok',
];

/*
 * ค่าที่แก้ผ่านหน้าเว็บ (dashboard/settings.php) จะถูกเก็บใน settings.local.php
 * แล้ว merge ทับค่า default ด้านบน — ทำให้เปลี่ยน secret/เงื่อนไขได้โดยไม่ต้องแก้โค้ด
 * (ไฟล์ .local.php ถ้าโดนเรียกตรง ๆ ผ่านเว็บจะรันเป็น PHP แล้วไม่แสดงอะไร = ปลอดภัยกว่า .json)
 */
$override = __DIR__ . '/settings.local.php';
if (is_file($override)) {
    $data = include $override;
    if (is_array($data)) {
        $config = array_replace_recursive($config, $data);
    }
}

return $config;
