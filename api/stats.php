<?php
/**
 * GET/POST /api/stats.php
 * สรุปสถิติการกิน (ฟีเจอร์ 2: Analytics)
 *
 * Params: platform, user_id, days (optional, default 30)
 * รองรับ ?format=text เพื่อให้ n8n ได้ข้อความพร้อมส่งกลับผู้ใช้
 */

require_once __DIR__ . '/../src/MealService.php';

app_config();
require_api_key();

$in = read_input();

foreach (['platform', 'user_id'] as $f) {
    if (empty($in[$f])) {
        json_error("ต้องส่งฟิลด์ '$f'", 422);
    }
}

$days = max(1, min(365, (int) ($in['days'] ?? 30)));

try {
    $userId  = get_or_create_user($in['platform'], (string) $in['user_id'], $in['display_name'] ?? null);
    $service = new MealService();
    $stats   = $service->stats($userId, $days);

    // สร้างข้อความสรุปสำหรับแชท
    $lines = ["📊 สรุปการกินรอบ {$days} วันล่าสุด", ''];
    $lines[] = "🍴 กินทั้งหมด {$stats['total_meals']} มื้อ ({$stats['unique_menus']} เมนูไม่ซ้ำ)";

    if (!empty($stats['top_menus'])) {
        $lines[] = '';
        $lines[] = '🏆 Top เมนูโปรด:';
        $rank = 1;
        $medals = ['🥇', '🥈', '🥉', '4️⃣', '5️⃣'];
        foreach ($stats['top_menus'] as $m) {
            $medal = $medals[$rank - 1] ?? "{$rank}.";
            $lines[] = "{$medal} {$m['menu_name']} ({$m['cnt']} ครั้ง)";
            $rank++;
        }
    } else {
        $lines[] = '';
        $lines[] = 'ยังไม่มีข้อมูลการกินในช่วงนี้เลย ลองบันทึกดูนะ 😊';
    }

    $reply = implode("\n", $lines);

    log_message($userId, $in['platform'], (string) $in['user_id'], 'stats', '[ดูสถิติ]', $reply);
    json_response(['ok' => true, 'data' => $stats, 'reply' => $reply]);
} catch (Throwable $e) {
    json_error('ดึงสถิติไม่สำเร็จ', 500, $e->getMessage());
}
