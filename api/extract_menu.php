<?php
/**
 * POST /api/extract_menu.php
 * แกะชื่อเมนูจากรูปอาหาร (ฟีเจอร์ 1: ส่งรูป -> ได้ชื่อเมนู)
 *
 * Body (เลือกอย่างใดอย่างหนึ่ง):
 *   { "image_base64": "....", "mime": "image/jpeg" }
 *   { "image_url": "https://..." }   // ระบบจะดาวน์โหลดให้
 *
 * ตัวเลือก: ส่ง platform + user_id + auto_log=true มาด้วย
 *           เพื่อให้บันทึกลง meal_logs ทันทีหลังแกะชื่อได้
 */

require_once __DIR__ . '/../src/GeminiService.php';
require_once __DIR__ . '/../src/MealService.php';
require_once __DIR__ . '/../src/PlanService.php';

app_config();
require_method('POST');
require_api_key();

$in = read_input();

guard_feature('image',
    'ขออภัย ตอนนี้ปิดการแกะเมนูจากรูปไว้ชั่วคราวครับ 🙏 ลองพิมพ์ชื่อเมนูมาแทนได้นะ',
    $in['platform'] ?? null,
    isset($in['user_id']) ? (string) $in['user_id'] : null,
    'image');

// เตรียมข้อมูลรูปเป็น base64
$base64 = $in['image_base64'] ?? null;
$mime   = $in['mime'] ?? 'image/jpeg';

if (!$base64 && !empty($in['image_url'])) {
    $raw = @file_get_contents($in['image_url']);
    if ($raw === false) {
        json_error('ดาวน์โหลดรูปจาก image_url ไม่สำเร็จ', 422);
    }
    $base64 = base64_encode($raw);
    // เดา mime จาก content ถ้าทำได้
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $detected = $finfo->buffer($raw);
    if ($detected) {
        $mime = $detected;
    }
}

if (!$base64) {
    json_error("ต้องส่ง 'image_base64' หรือ 'image_url'", 422);
}

// ตัด prefix data:image/...;base64, ถ้าติดมา
if (str_contains($base64, ',')) {
    $base64 = substr($base64, strpos($base64, ',') + 1);
}

try {
    // เก็บโควต้าแกะรูป (ถ้าระบุตัวตนได้)
    $imgUid = (!empty($in['platform']) && !empty($in['user_id']))
        ? get_or_create_user($in['platform'], (string) $in['user_id'], $in['display_name'] ?? null) : null;
    if ($imgUid) {
        $planChk = new PlanService();
        $c = $planChk->check($imgUid, 'image');
        if (!$c['ok']) {
            $reply = "วันนี้แกะเมนูจากรูปครบโควต้าแล้ว ({$c['limit']} ครั้ง/วัน) 🙏\nสมัคร Pro เพื่อใช้ไม่จำกัด";
            log_message($imgUid, $in['platform'], (string) $in['user_id'], 'image', '📸 [ส่งรูปอาหาร]', $reply);
            json_response(['ok' => true, 'data' => ['menu_name' => null], 'reply' => $reply, 'quota_exceeded' => true]);
        }
    }

    $chef = new GeminiService();
    $menuName = $chef->extractMenu($base64, $mime);
    if ($imgUid) { (new PlanService())->consume($imgUid, 'image'); }

    $result   = ['menu_name' => $menuName];
    $logUserId = null;   // ไว้ผูกกับ message log

    // บันทึกอัตโนมัติถ้าขอมา และแกะชื่อได้จริง
    $autoLog = !empty($in['auto_log']) && $menuName !== 'ไม่ทราบเมนู'
        && !empty($in['platform']) && !empty($in['user_id']);

    if ($autoLog) {
        $userId  = get_or_create_user($in['platform'], (string) $in['user_id'], $in['display_name'] ?? null);
        $logUserId = $userId;
        $service = new MealService();
        $saved = $service->logMeal($userId, $menuName, [
            'source'    => 'image',
            'image_url' => $in['image_url'] ?? null,
            'meal_type' => $in['meal_type'] ?? null,
        ]);
        $result['logged'] = $saved;
    }

    $reply = $menuName === 'ไม่ทราบเมนู'
        ? '🤔 ขอโทษด้วย ดูรูปแล้วยังไม่แน่ใจว่าเป็นเมนูอะไร ลองพิมพ์ชื่อเมนูมาแทนได้ไหม?'
        : ($autoLog
            ? "📸 ดูออกว่าเป็น \"{$menuName}\" — บันทึกให้แล้วนะ ✅"
            : "📸 น่าจะเป็นเมนู \"{$menuName}\" ใช่ไหม?");

    log_message(
        $logUserId,
        $in['platform'] ?? null,
        isset($in['user_id']) ? (string) $in['user_id'] : null,
        'image', '📸 [ส่งรูปอาหาร]', $reply
    );
    json_response(['ok' => true, 'data' => $result, 'reply' => $reply]);
} catch (Throwable $e) {
    json_error('วิเคราะห์รูปไม่สำเร็จ', 500, $e->getMessage());
}
