<?php
/**
 * dashboard/export.php – ส่งออกข้อมูลเป็น CSV (เปิดด้วย Excel ได้ ภาษาไทยไม่เพี้ยน)
 *   ?type=users    รายชื่อผู้ใช้ + สถิติย่อ
 *   ?type=meals    ประวัติการกินทั้งหมด (ดิบ)
 *   ?type=messages บทสนทนาทั้งหมด
 *   ?type=stats    สรุปความถี่เมนู (ใส่ &days=30 จำกัดช่วงได้)
 *   เพิ่ม &user_id=N เพื่อกรองเฉพาะผู้ใช้คนเดียว (สำหรับ users ไม่ใช้)
 * ป้องกันด้วย login
 */
require_once __DIR__ . '/../src/auth.php';
app_config();
require_login();

$pdo  = Database::pdo();
$type = $_GET['type'] ?? 'meals';
$uid  = isset($_GET['user_id']) && $_GET['user_id'] !== '' ? (int) $_GET['user_id'] : null;
$days = isset($_GET['days']) ? max(1, (int) $_GET['days']) : null;

/** สร้างเงื่อนไข user/วัน แบบ reusable */
function filterClause(?int $uid, ?int $days, string $col = 'logged_at', string $alias = ''): array
{
    $w = []; $p = [];
    if ($uid !== null)  { $w[] = ($alias ? "$alias." : '') . "user_id = ?"; $p[] = $uid; }
    if ($days !== null) { $w[] = ($alias ? "$alias." : '') . "$col >= (NOW() - INTERVAL ? DAY)"; $p[] = $days; }
    return [$w ? 'WHERE ' . implode(' AND ', $w) : '', $p];
}

// เตรียมหัวตาราง + query ตามชนิด
switch ($type) {
    case 'users':
        $headers = ['id', 'platform', 'platform_user_id', 'display_name', 'total_meals', 'unique_menus', 'last_eaten', 'joined'];
        $sql = "SELECT u.id, u.platform, u.platform_user_id, u.display_name,
                       COUNT(l.id) total_meals, COUNT(DISTINCT l.menu_name) unique_menus,
                       MAX(l.logged_at) last_eaten, u.created_at joined
                FROM users u LEFT JOIN meal_logs l ON l.user_id = u.id
                GROUP BY u.id ORDER BY total_meals DESC";
        $stmt = $pdo->query($sql);
        break;

    case 'messages':
        [$wsql, $wp] = filterClause($uid, $days, 'created_at', 'm');
        $headers = ['id', 'datetime', 'platform', 'user', 'intent', 'text_in', 'text_out'];
        $sql = "SELECT m.id, m.created_at, m.platform,
                       COALESCE(u.display_name, m.platform_user_id) user,
                       m.intent, m.text_in, m.text_out
                FROM message_logs m LEFT JOIN users u ON u.id = m.user_id
                $wsql ORDER BY m.created_at DESC";
        $stmt = $pdo->prepare($sql); $stmt->execute($wp);
        break;

    case 'stats':
        [$wsql, $wp] = filterClause($uid, $days, 'logged_at');
        $headers = ['menu_name', 'times_eaten', 'last_eaten'];
        $sql = "SELECT menu_name, COUNT(*) times_eaten, MAX(logged_at) last_eaten
                FROM meal_logs $wsql
                GROUP BY menu_name ORDER BY times_eaten DESC, last_eaten DESC";
        $stmt = $pdo->prepare($sql); $stmt->execute($wp);
        break;

    case 'meals':
    default:
        $type = 'meals';
        [$wsql, $wp] = filterClause($uid, $days, 'l.logged_at', 'l');
        $headers = ['id', 'logged_at', 'platform', 'user', 'menu_name', 'meal_type', 'source'];
        $sql = "SELECT l.id, l.logged_at, u.platform,
                       COALESCE(u.display_name, u.platform_user_id) user,
                       l.menu_name, l.meal_type, l.source
                FROM meal_logs l JOIN users u ON u.id = l.user_id
                $wsql ORDER BY l.logged_at DESC";
        $stmt = $pdo->prepare($sql); $stmt->execute($wp);
        break;
}

// ส่ง header ให้ดาวน์โหลด
$filename = 'whateat_' . $type . '_' . date('Ymd_His') . '.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");          // UTF-8 BOM -> Excel อ่านไทยถูก
fputcsv($out, $headers);
while ($row = $stmt->fetch(PDO::FETCH_NUM)) {
    fputcsv($out, $row);
}
fclose($out);
exit;
