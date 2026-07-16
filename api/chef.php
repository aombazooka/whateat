<?php
/**
 * POST /api/chef.php
 * โหมดเชฟส่วนตัว (ฟีเจอร์ 3: Private Chef AI)
 *
 * Body: { "menu_name": "ต้มยำกุ้ง" }
 * (รับมาจากคำสั่ง "#ขอสูตร [ชื่อเมนู]" ที่ n8n แกะแล้ว)
 */

require_once __DIR__ . '/../src/GeminiService.php';
require_once __DIR__ . '/../src/PlanService.php';

app_config();
require_method('POST');
require_api_key();

$in = read_input();

// platform / user_id เป็น optional (n8n ส่งมาเพื่อให้ log + เก็บโควต้าได้)
$plat = $in['platform'] ?? null;
$puid = isset($in['user_id']) ? (string) $in['user_id'] : null;

guard_feature('chef',
    'ขออภัย ตอนนี้ปิดโหมดเชฟส่วนตัวไว้ชั่วคราวครับ 🙏',
    $plat, $puid, 'chef');

// ผูกกับ user เพื่อเก็บโควต้า (ถ้าระบุตัวตนได้)
$uid  = ($plat && $puid) ? get_or_create_user($plat, $puid, $in['display_name'] ?? null) : null;
$plan = $uid ? new PlanService() : null;

// ไม่ได้ระบุชื่อเมนู (เช่น กดปุ่ม Rich Menu "#ขอสูตร" เฉย ๆ) -> ส่งวิธีใช้กลับไป
if (empty(trim($in['menu_name'] ?? ''))) {
    $reply = "👨‍🍳 อยากได้สูตรเมนูไหน?\nพิมพ์: #ขอสูตร ตามด้วยชื่อเมนู\n\nตัวอย่าง: #ขอสูตร ต้มยำกุ้ง";
    log_message(null, $plat, $puid, 'chef', '#ขอสูตร', $reply);
    json_response(['ok' => true, 'data' => ['menu_name' => null], 'reply' => $reply]);
}

try {
    if ($plan) {
        $c = $plan->check($uid, 'chef');
        if (!$c['ok']) {
            $reply = "วันนี้ขอสูตรครบโควต้าแล้ว ({$c['limit']} ครั้ง/วัน) 🙏\nสมัคร Pro ที่เว็บแอปเพื่อใช้ไม่จำกัด";
            log_message($uid, $plat, $puid, 'chef', '#ขอสูตร ' . $in['menu_name'], $reply);
            json_response(['ok' => true, 'data' => null, 'reply' => $reply, 'quota_exceeded' => true]);
        }
    }
    $chef   = new GeminiService();
    $recipe = $chef->chef(trim($in['menu_name']));
    if ($plan) { $plan->consume($uid, 'chef'); }

    log_message($uid, $plat, $puid, 'chef', '#ขอสูตร ' . $in['menu_name'], $recipe);
    json_response(['ok' => true, 'data' => ['menu_name' => $in['menu_name'], 'recipe' => $recipe], 'reply' => $recipe]);
} catch (Throwable $e) {
    json_error('ขอสูตรจากเชฟ AI ไม่สำเร็จ', 500, $e->getMessage());
}
