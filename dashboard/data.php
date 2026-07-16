<?php
/**
 * GET /dashboard/data.php
 * ป้อนข้อมูลให้หน้า Dashboard (รวมทุกผู้ใช้ หรือเจาะราย user_id)
 *
 * Params: user_id (internal id, optional = รวมทุกคน), days (default 30)
 *
 * หมายเหตุ: หน้านี้เป็นหน้าภายใน (อ่านอย่างเดียว) จึงไม่บังคับ API key
 *           ถ้าจะ deploy ขึ้นเน็ตจริง ควรมีระบบ login มาครอบ
 */

require_once __DIR__ . '/../src/helpers.php';
require_once __DIR__ . '/../src/auth.php';

app_config();

// ต้อง login ก่อน (ตอบ 401 JSON แทนการ redirect เพราะเป็น endpoint ข้อมูล)
if (!is_logged_in()) {
    json_error('กรุณาเข้าสู่ระบบ', 401);
}

header('Content-Type: application/json; charset=utf-8');

$pdo    = Database::pdo();
$days   = max(1, min(365, (int) ($_GET['days'] ?? 30)));
$userId = isset($_GET['user_id']) && $_GET['user_id'] !== '' ? (int) $_GET['user_id'] : null;

// เงื่อนไข user (รวมทุกคน หรือเจาะคน)
$where  = 'WHERE logged_at >= (NOW() - INTERVAL :days DAY)';
$params = [':days' => $days];
if ($userId !== null) {
    $where .= ' AND user_id = :uid';
    $params[':uid'] = $userId;
}

function q(PDO $pdo, string $sql, array $p): array {
    $s = $pdo->prepare($sql);
    $s->execute($p);
    return $s->fetchAll();
}

// การ์ดสรุป
$totals = q($pdo,
    "SELECT COUNT(*) total, COUNT(DISTINCT menu_name) uniq, COUNT(DISTINCT user_id) users
     FROM meal_logs $where", $params)[0] ?? ['total' => 0, 'uniq' => 0, 'users' => 0];

// Top 5 เมนูโปรด
$top = q($pdo,
    "SELECT menu_name, COUNT(*) cnt FROM meal_logs $where
     GROUP BY menu_name ORDER BY cnt DESC, MAX(logged_at) DESC LIMIT 5", $params);

// สัดส่วนตามมื้อ
$byMeal = q($pdo,
    "SELECT meal_type, COUNT(*) cnt FROM meal_logs $where GROUP BY meal_type", $params);

// แนวโน้มรายวัน 14 วัน
$dailyWhere  = $userId !== null ? 'WHERE user_id = :uid AND' : 'WHERE';
$dailyParams = $userId !== null ? [':uid' => $userId] : [];
$daily = q($pdo,
    "SELECT DATE(logged_at) d, COUNT(*) cnt FROM meal_logs
     $dailyWhere logged_at >= (NOW() - INTERVAL 14 DAY)
     GROUP BY DATE(logged_at) ORDER BY d ASC", $dailyParams);

// บันทึกล่าสุด
$recent = q($pdo,
    "SELECT l.menu_name, l.meal_type, l.source, l.logged_at, u.display_name, u.platform
     FROM meal_logs l JOIN users u ON u.id = l.user_id
     " . ($userId !== null ? 'WHERE l.user_id = :uid' : '') . "
     ORDER BY l.logged_at DESC LIMIT 12",
    $userId !== null ? [':uid' => $userId] : []);

// รายชื่อผู้ใช้ (สำหรับ dropdown)
$users = q($pdo,
    "SELECT u.id, u.display_name, u.platform, COUNT(l.id) cnt
     FROM users u LEFT JOIN meal_logs l ON l.user_id = u.id
     GROUP BY u.id, u.display_name, u.platform ORDER BY cnt DESC", []);

$mealTh = ['breakfast' => 'มื้อเช้า', 'lunch' => 'มื้อกลางวัน', 'dinner' => 'มื้อเย็น', 'snack' => 'มื้อว่าง'];
foreach ($byMeal as &$b) { $b['label'] = $mealTh[$b['meal_type']] ?? $b['meal_type']; }
unset($b);
foreach ($recent as &$r) { $r['meal_type_th'] = $mealTh[$r['meal_type']] ?? $r['meal_type']; }
unset($r);

echo json_encode([
    'range_days' => $days,
    'totals'     => $totals,
    'top_menus'  => $top,
    'by_meal'    => $byMeal,
    'daily'      => $daily,
    'recent'     => $recent,
    'users'      => $users,
], JSON_UNESCAPED_UNICODE);
