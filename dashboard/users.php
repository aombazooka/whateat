<?php
/**
 * dashboard/users.php – จัดการผู้ใช้ (users)
 * ผู้ใช้ถูกสร้างอัตโนมัติเมื่อทักผ่าน LINE/Telegram — หน้านี้ใช้ดู/แก้ชื่อ/ลบ
 * ป้องกันด้วย login · ใช้ PRG pattern
 */
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/PlanService.php';
app_config();
require_login();

$pdo   = Database::pdo();
$plan  = new PlanService();
$flash = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $_SESSION['flash'] = ['ok' => false, 'msg' => 'เซสชันหมดอายุ กรุณารีโหลดหน้าแล้วลองใหม่'];
        header('Location: users.php'); exit;
    }
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'rename') {
            $id   = (int) ($_POST['id'] ?? 0);
            $name = trim($_POST['display_name'] ?? '');
            $pdo->prepare('UPDATE users SET display_name=? WHERE id=?')
                ->execute([$name !== '' ? $name : null, $id]);
            $msg = 'บันทึกชื่อเรียกแล้ว';
        } elseif ($action === 'delete') {
            $id = (int) ($_POST['id'] ?? 0);
            // FK ON DELETE CASCADE จะลบ meal_logs ของผู้ใช้นี้ให้อัตโนมัติ
            $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$id]);
            $msg = 'ลบผู้ใช้และประวัติการกินทั้งหมดแล้ว';
        } elseif ($action === 'setplan') {
            $id     = (int) ($_POST['id'] ?? 0);
            $code   = $_POST['plan_code'] ?? 'free';
            $months = max(1, (int) ($_POST['months'] ?? 1));
            $plan->setPlan($id, $code, $code === 'free' ? null : $months, 'admin', 0);
            // อนุมัติคำขอ pending ที่ค้างอยู่ของผู้ใช้นี้
            $pdo->prepare("UPDATE subscriptions SET status='active' WHERE user_id=? AND status='pending'")->execute([$id]);
            $msg = $code === 'free' ? 'ปรับเป็นแพ็กเกจฟรีแล้ว' : "ตั้งเป็น Pro ($months เดือน) แล้ว";
        }
        $_SESSION['flash'] = ['ok' => true, 'msg' => $msg ?? 'สำเร็จ'];
    } catch (Throwable $e) {
        $_SESSION['flash'] = ['ok' => false, 'msg' => $e->getMessage()];
    }
    header('Location: users.php');
    exit;
}

if (!empty($_SESSION['flash'])) { $flash = $_SESSION['flash']; unset($_SESSION['flash']); }

$q = trim($_GET['q'] ?? '');
$where = ''; $params = [];
if ($q !== '') {
    $where  = " WHERE u.display_name LIKE ? OR u.platform_user_id LIKE ?";
    $params = ["%$q%", "%$q%"];
}

// ---------- แบ่งหน้า (20 รายการต่อหน้า) ----------
$per  = 20;
$page = max(1, (int) ($_GET['page'] ?? 1));
$cntStmt = $pdo->prepare("SELECT COUNT(*) FROM users u$where");
$cntStmt->execute($params);
$totalRows = (int) $cntStmt->fetchColumn();
$pages = max(1, (int) ceil($totalRows / $per));
if ($page > $pages) { $page = $pages; }
$off = ($page - 1) * $per;

$sql = "SELECT u.*,
               COUNT(l.id)        AS meals,
               COUNT(DISTINCT l.menu_name) AS uniq,
               MAX(l.logged_at)   AS last_eaten,
               (SELECT l2.menu_name FROM meal_logs l2
                  WHERE l2.user_id = u.id ORDER BY l2.logged_at DESC LIMIT 1) AS last_menu
        FROM users u
        LEFT JOIN meal_logs l ON l.user_id = u.id"
        . $where
        . " GROUP BY u.id ORDER BY meals DESC, u.created_at DESC
            LIMIT $per OFFSET $off";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();

// คำขออัปเกรดที่รออนุมัติ (รอชำระ + แจ้งชำระแล้ว)
$pending = $pdo->query(
    "SELECT s.id, s.plan_code, s.status, s.amount, s.created_at, u.id uid, u.display_name, u.platform_user_id
     FROM subscriptions s JOIN users u ON u.id = s.user_id
     WHERE s.status IN ('pending','awaiting')
     ORDER BY (s.status='awaiting') DESC, s.created_at DESC"
)->fetchAll();

$e = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
$qs = fn(array $o) => htmlspecialchars(http_build_query(array_merge(['q' => $q], $o)), ENT_QUOTES);
$ago = function (?string $dt): string {
    if (!$dt) return 'ยังไม่เคยกิน';
    $diff = time() - strtotime($dt);
    if ($diff < 3600)  return floor($diff / 60) . ' นาทีที่แล้ว';
    if ($diff < 86400) return floor($diff / 3600) . ' ชม.ที่แล้ว';
    if ($diff < 2592000) return floor($diff / 86400) . ' วันที่แล้ว';
    return date('j M Y', strtotime($dt));
};
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>จัดการผู้ใช้ · WhatEat</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Prompt:wght@300;400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/theme.css">
<script src="../assets/theme.js"></script>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Prompt',sans-serif;color:var(--text);min-height:100vh;
  background:radial-gradient(1200px 600px at 80% -10%,rgba(217,177,90,.10),transparent 60%),
    radial-gradient(900px 500px at -10% 110%,rgba(168,132,47,.10),transparent 60%),
    linear-gradient(160deg,var(--bg),var(--bg2));background-attachment:fixed}
.wrap{max-width:1080px;margin:0 auto;padding:38px 22px 60px}
.head{display:flex;justify-content:space-between;align-items:flex-end;flex-wrap:wrap;gap:18px;
  padding-bottom:22px;border-bottom:1px solid var(--line)}
.brand .eyebrow{letter-spacing:.42em;text-transform:uppercase;font-size:11px;color:var(--gold);font-weight:500}
.brand h1{font-family:'Playfair Display',serif;font-size:34px;font-weight:700;margin-top:6px;
  background:linear-gradient(120deg,var(--title-hi,#fff),var(--gold-soft) 45%,var(--gold-deep));
  -webkit-background-clip:text;background-clip:text;color:transparent}
.controls{display:flex;gap:10px;align-items:center}
.navbtn{font-size:13px;text-decoration:none;color:var(--text);font-weight:400;
  background:var(--panel);border:1px solid var(--line);border-radius:12px;padding:11px 15px;
  backdrop-filter:blur(8px);transition:.2s;white-space:nowrap}
.navbtn:hover{border-color:var(--gold)}
.card{background:var(--panel);border:1px solid var(--line);border-radius:18px;padding:24px;
  backdrop-filter:blur(12px);box-shadow:0 18px 40px -24px rgba(0,0,0,.8);margin-top:22px;position:relative;overflow:hidden}
.card::before{content:'';position:absolute;inset:0 0 auto 0;height:1px;
  background:linear-gradient(90deg,transparent,var(--gold),transparent);opacity:.5}
.panel-title{font-family:'Playfair Display',serif;font-size:19px;font-weight:600;
  display:flex;align-items:center;gap:9px;margin-bottom:18px}
.panel-title .dot{width:7px;height:7px;border-radius:50%;background:var(--gold);box-shadow:0 0 12px var(--gold)}
.count{color:var(--muted);font-size:13px;font-weight:300}
.flash{border-radius:12px;padding:13px 17px;margin-top:18px;font-size:14px}
.flash.ok{background:rgba(127,176,105,.12);border:1px solid rgba(127,176,105,.4);color:var(--ok-tx,#a8d196)}
.flash.no{background:rgba(217,133,85,.12);border:1px solid rgba(217,133,85,.4);color:var(--warn-tx,#e8a583)}
input{font-family:'Prompt';font-size:14px;color:var(--text);background:rgba(217,177,90,.06);
  border:1px solid var(--line);border-radius:11px;padding:11px 13px;outline:none;transition:.2s;width:100%}
input:focus{border-color:var(--gold);background:rgba(217,177,90,.10)}
.search{max-width:280px}
.btn{font-family:'Prompt';font-weight:500;font-size:14px;color:#1a140a;cursor:pointer;
  background:linear-gradient(120deg,#e8cd8f,#d9b15a);border:none;border-radius:11px;padding:11px 20px;transition:.2s;white-space:nowrap}
.btn:hover{transform:translateY(-1px);box-shadow:0 10px 22px -10px rgba(217,177,90,.7)}
.btn.sm{padding:8px 13px;font-size:12.5px}
.btn.ghost{background:transparent;color:var(--muted);border:1px solid var(--line)}
.btn.ghost:hover{border-color:var(--gold);color:var(--text);box-shadow:none}
.btn.danger{background:transparent;color:var(--red);border:1px solid rgba(217,133,85,.4)}
.btn.danger:hover{background:rgba(217,133,85,.12);box-shadow:none}
.table-wrap{overflow-x:auto;-webkit-overflow-scrolling:touch;margin-top:6px}
table{width:100%;border-collapse:collapse;min-width:560px}
th{text-align:left;color:var(--muted);font-weight:400;font-size:12px;padding:10px 12px;
  border-bottom:1px solid var(--line);text-transform:uppercase;letter-spacing:.05em}
td{padding:13px 12px;border-bottom:1px solid rgba(217,177,90,.08);font-size:14px;vertical-align:middle}
tr:hover td{background:rgba(217,177,90,.03)}
.who{display:flex;align-items:center;gap:12px}
.av{width:42px;height:42px;border-radius:12px;display:grid;place-items:center;font-size:20px;flex-shrink:0;
  background:linear-gradient(135deg,rgba(217,177,90,.22),rgba(168,132,47,.10));border:1px solid var(--line)}
.who b{font-weight:500;display:block}
.who span{color:var(--muted);font-size:11.5px;font-weight:300}
.plat{font-size:11px;padding:3px 11px;border-radius:20px;white-space:nowrap}
.plat.line{background:rgba(127,176,105,.13);color:var(--ok-tx,#a8d196);border:1px solid rgba(127,176,105,.35)}
.plat.telegram{background:rgba(111,168,217,.13);color:var(--info-tx,#9cc5e8);border:1px solid rgba(111,168,217,.35)}
.plat.web{background:rgba(217,177,90,.13);color:#e8cd8f;border:1px solid rgba(217,177,90,.35)}
.meals{font-family:'Playfair Display',serif;color:var(--gold-soft);font-size:17px}
.sub{color:var(--muted);font-size:12px}
.row-actions{display:flex;gap:7px;justify-content:flex-end}
.empty{text-align:center;color:var(--muted);padding:34px;font-weight:300}
.editrow td{background:rgba(217,177,90,.05)}
.editgrid{display:flex;gap:10px;align-items:center;flex-wrap:wrap}
.editgrid input{flex:1;min-width:160px;width:auto}
.planbadge{font-size:10px;padding:2px 8px;border-radius:20px;margin-left:6px;font-weight:500;vertical-align:middle}
.planbadge.pro{background:linear-gradient(120deg,#e8cd8f,#d9b15a);color:#1a140a}
.planbadge.free{background:rgba(169,155,128,.15);color:var(--muted);border:1px solid var(--line)}
.pager{display:flex;justify-content:center;align-items:center;gap:8px;margin-top:24px;flex-wrap:wrap}
.pager a,.pager span{font-size:13px;text-decoration:none;color:var(--text);
  border:1px solid var(--line);border-radius:10px;padding:8px 14px;background:var(--panel)}
.pager a:hover{border-color:var(--gold)}
.pager .cur{background:linear-gradient(120deg,#e8cd8f,#d9b15a);color:#1a140a;border-color:transparent;font-weight:500}
.pager .disabled{opacity:.35}
@media(max-width:760px){.hide-sm{display:none}.brand h1{font-size:26px}}
</style>
</head>
<body>
<div class="wrap">

  <header class="head">
    <div class="brand">
      <div class="eyebrow">User Management</div>
      <h1>👥 จัดการผู้ใช้</h1>
    </div>
    <div class="controls">
      <a class="navbtn" href="export.php?type=users">⬇️ CSV</a>
      <?php $current = 'users'; require __DIR__ . '/_nav.php'; ?>
    </div>
  </header>

  <?php if ($flash): ?>
    <div class="flash <?= $flash['ok'] ? 'ok' : 'no' ?>"><?= $flash['ok'] ? '✅' : '⚠️' ?> <?= $e($flash['msg']) ?></div>
  <?php endif; ?>

  <?php if ($pending): ?>
    <div class="card" style="border-color:rgba(217,177,90,.4)">
      <div class="panel-title"><span class="dot"></span>⭐ คำขออัปเกรดที่รออนุมัติ (<?= count($pending) ?>)</div>
      <?php foreach ($pending as $ps): $paid = $ps['status'] === 'awaiting'; ?>
        <div style="display:flex;align-items:center;gap:12px;padding:9px 0;border-bottom:1px solid rgba(217,177,90,.08)">
          <span style="flex:1"><b><?= $e($ps['display_name'] ?: $ps['platform_user_id']) ?></b>
            <span class="planbadge <?= $paid ? 'pro' : 'free' ?>" style="margin-left:6px"><?= $paid ? '💸 แจ้งชำระแล้ว' : '⏳ รอชำระ' ?></span>
            <span class="sub"> · <?= strtoupper($e($ps['plan_code'])) ?> <?= (int) $ps['amount'] ?>฿ · <?= date('j M H:i', strtotime($ps['created_at'])) ?></span></span>
          <form method="post" style="margin:0">
            <input type="hidden" name="action" value="setplan"><?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= $ps['uid'] ?>">
            <input type="hidden" name="plan_code" value="<?= $e($ps['plan_code']) ?>">
            <input type="hidden" name="months" value="1">
            <button class="btn sm" type="submit">✓ อนุมัติ 1 เดือน</button>
          </form>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <div class="card">
    <div class="panel-title" style="justify-content:space-between">
      <span style="display:flex;align-items:center;gap:9px"><span class="dot"></span>รายชื่อผู้ใช้
        <span class="count">(<?= number_format($totalRows) ?> คน<?= $pages > 1 ? ' · หน้า '.$page.'/'.$pages : '' ?>)</span></span>
      <form method="get" style="margin:0"><input class="search" type="text" name="q" value="<?= $e($q) ?>" placeholder="🔍 ค้นหาชื่อ / ID..."></form>
    </div>

    <?php if (!$users): ?>
      <div class="empty">
        ยังไม่มีผู้ใช้<?= $q ? 'ที่ตรงกับ "'.$e($q).'"' : '' ?><br>
        <span class="sub">ผู้ใช้จะถูกเพิ่มอัตโนมัติเมื่อมีคนทักผ่าน LINE หรือ Telegram</span>
      </div>
    <?php else: ?>
    <div class="table-wrap">
    <table>
      <thead><tr>
        <th>ผู้ใช้</th><th>แพลตฟอร์ม</th><th>มื้อที่บันทึก</th>
        <th class="hide-sm">กินล่าสุด</th><th style="text-align:right">จัดการ</th>
      </tr></thead>
      <tbody>
      <?php foreach ($users as $u): ?>
        <tr id="uview-<?= $u['id'] ?>">
          <td>
            <?php $pIcon = ['line' => '🟢', 'telegram' => '🔵', 'web' => '🌐'][$u['platform']] ?? '⚪'; ?>
            <div class="who">
              <div class="av"><?= $pIcon ?></div>
              <div>
                <b><?= $e($u['display_name'] ?: 'ผู้ใช้ #'.$u['id']) ?>
                  <?php $isPro = ($u['plan_code'] ?? 'free') !== 'free'; ?>
                  <span class="planbadge <?= $isPro ? 'pro' : 'free' ?>"><?= $isPro ? '⭐ '.strtoupper($e($u['plan_code'])) : 'FREE' ?></span>
                </b>
                <span>ID: <?= $e($u['platform_user_id']) ?> · เข้าร่วม <?= date('j M Y', strtotime($u['created_at'])) ?><?= $isPro && $u['plan_expires_at'] ? ' · หมด '.date('j M Y', strtotime($u['plan_expires_at'])) : '' ?></span>
              </div>
            </div>
          </td>
          <td><span class="plat <?= $e($u['platform']) ?>"><?= ['line' => 'LINE', 'telegram' => 'Telegram', 'web' => 'Web'][$u['platform']] ?? $e($u['platform']) ?></span></td>
          <td><span class="meals"><?= (int) $u['meals'] ?></span> <span class="sub">มื้อ · <?= (int) $u['uniq'] ?> เมนู</span></td>
          <td class="hide-sm">
            <?php if ($u['last_menu']): ?>
              <b style="font-weight:500"><?= $e($u['last_menu']) ?></b><br><span class="sub"><?= $ago($u['last_eaten']) ?></span>
            <?php else: ?><span class="sub">—</span><?php endif; ?>
          </td>
          <td>
            <div class="row-actions">
              <?php if (($u['plan_code'] ?? 'free') === 'free'): ?>
                <form method="post" style="margin:0" title="ให้ Pro 1 เดือน">
                  <input type="hidden" name="action" value="setplan"><?= csrf_field() ?>
                  <input type="hidden" name="id" value="<?= $u['id'] ?>">
                  <input type="hidden" name="plan_code" value="pro"><input type="hidden" name="months" value="1">
                  <button class="btn sm" type="submit">⭐ ให้ Pro</button>
                </form>
              <?php else: ?>
                <form method="post" style="margin:0" onsubmit="return confirm('ปรับผู้ใช้นี้กลับเป็นฟรี?')">
                  <input type="hidden" name="action" value="setplan"><?= csrf_field() ?>
                  <input type="hidden" name="id" value="<?= $u['id'] ?>">
                  <input type="hidden" name="plan_code" value="free">
                  <button class="btn sm ghost" type="submit">↓ Free</button>
                </form>
              <?php endif; ?>
              <a class="btn sm ghost" href="index.php?user_id=<?= $u['id'] ?>" title="ดูสถิติผู้ใช้" aria-label="ดูสถิติผู้ใช้">📊</a>
              <button class="btn sm ghost" type="button" onclick="ue(<?= $u['id'] ?>)">แก้ชื่อ</button>
              <form method="post" style="margin:0" onsubmit="return confirm('ลบผู้ใช้ &quot;<?= $e($u['display_name'] ?: 'ผู้ใช้ #'.$u['id']) ?>&quot; พร้อมประวัติการกินทั้งหมด?\nการกระทำนี้ย้อนกลับไม่ได้')">
                <input type="hidden" name="action" value="delete"><?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= $u['id'] ?>">
                <button class="btn sm danger" type="submit">ลบ</button>
              </form>
            </div>
          </td>
        </tr>
        <tr class="editrow" id="uedit-<?= $u['id'] ?>" style="display:none">
          <td colspan="5">
            <form method="post" class="editgrid">
              <input type="hidden" name="action" value="rename"><?= csrf_field() ?>
              <input type="hidden" name="id" value="<?= $u['id'] ?>">
              <input type="text" name="display_name" value="<?= $e($u['display_name']) ?>" placeholder="ชื่อเรียกผู้ใช้ (เว้นว่างได้)">
              <button class="btn sm" type="submit">บันทึก</button>
              <button class="btn sm ghost" type="button" onclick="uc(<?= $u['id'] ?>)">ยกเลิก</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
      <?php if ($pages > 1): ?>
      <div class="pager">
        <?php if ($page > 1): ?><a href="?<?= $qs(['page' => $page - 1]) ?>">← ก่อนหน้า</a>
        <?php else: ?><span class="disabled">← ก่อนหน้า</span><?php endif; ?>
        <span class="cur"><?= $page ?> / <?= $pages ?></span>
        <?php if ($page < $pages): ?><a href="?<?= $qs(['page' => $page + 1]) ?>">ถัดไป →</a>
        <?php else: ?><span class="disabled">ถัดไป →</span><?php endif; ?>
      </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>

  <div class="empty" style="font-size:12px">WhatEat · User Management — ลบผู้ใช้จะลบประวัติการกินของคนนั้นทั้งหมด (CASCADE)</div>
</div>

<script>
function ue(id){document.getElementById('uview-'+id).style.display='none';document.getElementById('uedit-'+id).style.display='';}
function uc(id){document.getElementById('uedit-'+id).style.display='none';document.getElementById('uview-'+id).style.display='';}
</script>
</body>
</html>
