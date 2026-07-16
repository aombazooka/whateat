<?php
/**
 * POST /api/log_meal.php
 * บันทึกมื้ออาหาร (ฟีเจอร์ 1: Meal Tracking)
 *
 * Body (JSON):
 * {
 *   "platform": "line",            // line | telegram
 *   "user_id":  "Uxxxxxxxx",       // platform user id
 *   "display_name": "ต้น",         // optional
 *   "menu_name": "ข้าวกะเพราไก่",   // required (ถ้า source=image อาจให้ extract ก่อน)
 *   "meal_type": "lunch",          // optional (เดาจากเวลาให้ถ้าไม่ส่ง)
 *   "source": "text",              // text | image
 *   "image_url": "https://...",    // optional
 *   "logged_at": "2026-06-07 12:30" // optional
 * }
 */

require_once __DIR__ . '/../src/MealService.php';

app_config();
require_method('POST');
require_api_key();

$in = read_input();

guard_feature('meal_log',
    'ขออภัย ตอนนี้ปิดการบันทึกมื้ออาหารไว้ชั่วคราวครับ 🙏',
    $in['platform'] ?? null,
    isset($in['user_id']) ? (string) $in['user_id'] : null,
    'log');

foreach (['platform', 'user_id', 'menu_name'] as $f) {
    if (empty($in[$f])) {
        json_error("ต้องส่งฟิลด์ '$f'", 422);
    }
}

// กันคำสั่ง/คำที่กดจาก Rich Menu ไม่ให้ถูกบันทึกเป็นชื่อเมนูโดยไม่ตั้งใจ
$reserved = ['สุ่มเมนู', 'สุ่ม', 'สถิติ', 'สรุป', 'บันทึกเมนู', 'วิธีใช้', 'help', '#ขอสูตร', 'แดชบอร์ด'];
if (in_array(trim($in['menu_name']), $reserved, true)) {
    $reply = "📝 พิมพ์ \"ชื่อเมนู\" ที่กินได้เลย เดี๋ยวบันทึกให้อัตโนมัติ\nหรือส่งรูปอาหารมาก็ได้ 📸\n\nเมนูลัด: สุ่มเมนู · สถิติ · #ขอสูตร [ชื่อเมนู]";
    log_message(null, $in['platform'], (string) $in['user_id'], 'help', $in['menu_name'], $reply);
    json_response(['ok' => true, 'data' => null, 'reply' => $reply]);
}

try {
    $userId = get_or_create_user($in['platform'], (string) $in['user_id'], $in['display_name'] ?? null);
    $service = new MealService();
    $saved = $service->logMeal($userId, $in['menu_name'], $in);

    // ข้อความสำเร็จพร้อมส่งให้ผู้ใช้ตอบกลับผ่าน n8n
    $reply = sprintf('✅ บันทึกแล้ว: %s (%s) เรียบร้อย!',
        $saved['menu_name'], $saved['meal_type_th']);

    log_message($userId, $in['platform'], (string) $in['user_id'], 'log', $in['menu_name'], $reply);
    json_response(['ok' => true, 'data' => $saved, 'reply' => $reply]);
} catch (Throwable $e) {
    json_error('เกิดข้อผิดพลาดในการบันทึก', 500, $e->getMessage());
}
