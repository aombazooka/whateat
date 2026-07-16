<?php
/**
 * dashboard/messages.php – ดูบทสนทนา (message_logs)
 * กรองตามผู้ใช้ / ประเภท / ค้นหาข้อความ + แบ่งหน้า · ป้องกันด้วย login
 */
require_once __DIR__ . '/../src/auth.php';
app_config();
require_login();

$pdo   = Database::pdo();
$flash = '';

// ลบ log (ทั้งหมด หรือเก่ากว่า N วัน)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $_SESSION['flash'] = ['ok' => false, 'msg' => 'เซสชันหมดอายุ กรุณารีโหลดหน้าแล้วลองใหม่'];
        header('Location: messages.php'); exit;
    }
    try {
        if (($_POST['action'] ?? '') === 'clear') {
            $days = (int) ($_POST['days'] ?? 0);
            if ($days > 0) {
                $st = $pdo->prepare('DELETE FROM message_logs WHERE created_at < (NOW() - INTERVAL ? DAY)');
                $st->execute([$days]);
                $n = $st->rowCount();
                $msg = "ลบบทสนทนาที่เก่ากว่า $days วันแล้ว ($n รายการ)";
            } else {
                $pdo->exec('TRUNCATE TABLE message_logs');
                $msg = 'ลบบทสนทนาทั้งหมดแล้ว';
            }
            $_SESSION['flash'] = ['ok' => true, 'msg' => $msg];
        }
    } catch (Throwable $e) {
        $_SESSION['flash'] = ['ok' => false, 'msg' => $e->getMessage()];
    }
    header('Location: messages.php');
    exit;
}
if (!empty($_SESSION['flash'])) { $flash = $_SESSION['flash']; unset($_SESSION['flash']); }

// ---------- ตัวกรอง ----------
$intent = $_GET['intent'] ?? '';
$uid    = isset($_GET['user_id']) && $_GET['user_id'] !== '' ? (int) $_GET['user_id'] : null;
$q      = trim($_GET['q'] ?? '');
$page   = max(1, (int) ($_GET['page'] ?? 1));
$per    = 25;
$off    = ($page - 1) * $per;

$where = []; $params = [];
if ($intent !== '') { $where[] = 'm.intent = ?';   $params[] = $intent; }
if ($uid !== null)  { $where[] = 'm.user_id = ?';  $params[] = $uid; }
if ($q !== '')      { $where[] = '(m.text_in LIKE ? OR m.text_out LIKE ?)'; $params[] = "%$q%"; $params[] = "%$q%"; }
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// นับทั้งหมด (สำหรับ pagination)
$cnt = $pdo->prepare("SELECT COUNT(*) FROM message_logs m $whereSql");
$cnt->execute($params);
$total = (int) $cnt->fetchColumn();
$pages = max(1, (int) ceil($total / $per));

// ดึงข้อมูล
$sql = "SELECT m.*, u.display_name
        FROM message_logs m
        LEFT JOIN users u ON u.id = m.user_id
        $whereSql
        ORDER BY m.created_at DESC
        LIMIT $per OFFSET $off";
$st = $pdo->prepare($sql);
$st->execute($params);
$rows = $st->fetchAll();

// users สำหรับ dropdown
$users = $pdo->query("SELECT id, display_name, platform FROM users ORDER BY display_name")->fetchAll();

$e = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
$intents = [
    'log'    => ['🍴', 'บันทึกเมนู'],
    'random' => ['🎲', 'สุ่มเมนู'],
    'stats'  => ['📊', 'ดูสถิติ'],
    'chef'   => ['👨‍🍳', 'ขอสูตร'],
    'image'  => ['📸', 'ส่งรูป'],
    'help'   => ['❓', 'วิธีใช้'],
];
$qs = fn(array $o) => http_build_query(array_merge($_GET, $o));
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>บทสนทนา · WhatEat</title>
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
.wrap{max-width:1000px;margin:0 auto;padding:38px 22px 60px}
.head{display:flex;justify-content:space-between;align-items:flex-end;flex-wrap:wrap;gap:18px;
  padding-bottom:22px;border-bottom:1px solid var(--line)}
.brand .eyebrow{letter-spacing:.42em;text-transform:uppercase;font-size:11px;color:var(--gold);font-weight:500}
.brand h1{font-family:'Playfair Display',serif;font-size:34px;font-weight:700;margin-top:6px;
  background:linear-gradient(120deg,var(--title-hi,#fff),var(--gold-soft) 45%,var(--gold-deep));
  -webkit-background-clip:text;background-clip:text;color:transparent}
.controls{display:flex;gap:10px;align-items:center;flex-wrap:wrap}
.navbtn{font-size:13px;text-decoration:none;color:var(--text);font-weight:400;
  background:var(--panel);border:1px solid var(--line);border-radius:12px;padding:11px 15px;
  backdrop-filter:blur(8px);transition:.2s;white-space:nowrap}
.navbtn:hover{border-color:var(--gold)}
.card{background:var(--panel);border:1px solid var(--line);border-radius:18px;padding:22px;
  backdrop-filter:blur(12px);box-shadow:0 18px 40px -24px rgba(0,0,0,.8);margin-top:22px;position:relative;overflow:hidden}
.card::before{content:'';position:absolute;inset:0 0 auto 0;height:1px;
  background:linear-gradient(90deg,transparent,var(--gold),transparent);opacity:.5}
.flash{border-radius:12px;padding:13px 17px;margin-top:18px;font-size:14px}
.flash.ok{background:rgba(127,176,105,.12);border:1px solid rgba(127,176,105,.4);color:var(--ok-tx,#a8d196)}
.flash.no{background:rgba(217,133,85,.12);border:1px solid rgba(217,133,85,.4);color:var(--warn-tx,#e8a583)}
.filters{display:flex;gap:10px;align-items:center;flex-wrap:wrap}
select,input{font-family:'Prompt';font-size:13px;color:var(--text);background:rgba(217,177,90,.06);
  border:1px solid var(--line);border-radius:11px;padding:10px 13px;outline:none;transition:.2s}
select:hover{border-color:var(--gold)} input:focus,select:focus{border-color:var(--gold)}
select option{background:var(--opt-bg,#1a150d)}
input[type=text]{flex:1;min-width:160px}
.btn{font-family:'Prompt';font-weight:500;font-size:13px;color:#1a140a;cursor:pointer;
  background:linear-gradient(120deg,#e8cd8f,#d9b15a);border:none;border-radius:11px;padding:10px 17px;transition:.2s}
.btn:hover{transform:translateY(-1px)}
.btn.ghost{background:transparent;color:var(--muted);border:1px solid var(--line)}
.btn.danger{background:transparent;color:var(--red);border:1px solid rgba(217,133,85,.4)}
.btn.danger:hover{background:rgba(217,133,85,.12)}
.count{color:var(--muted);font-size:13px;font-weight:300;margin:6px 2px}
.msg{padding:16px 0;border-bottom:1px solid rgba(217,177,90,.09)}
.msg:last-child{border-bottom:none}
.mhead{display:flex;align-items:center;gap:10px;margin-bottom:10px;flex-wrap:wrap}
.who{font-weight:500;font-size:13.5px}
.badge{font-size:11px;padding:3px 10px;border-radius:20px;border:1px solid var(--line);color:var(--gold-soft)}
.time{color:var(--muted);font-size:11.5px;margin-left:auto}
.bubbles{display:flex;flex-direction:column;gap:8px}
.bin,.bout{max-width:78%;padding:11px 15px;border-radius:16px;font-size:14px;line-height:1.6;white-space:pre-wrap;word-break:break-word}
.bin{align-self:flex-start;background:rgba(255,255,255,.05);border:1px solid var(--line);border-bottom-left-radius:5px}
.bout{align-self:flex-end;background:linear-gradient(135deg,rgba(217,177,90,.16),rgba(168,132,47,.08));
  border:1px solid rgba(217,177,90,.3);border-bottom-right-radius:5px;color:var(--text)}
.empty{text-align:center;color:var(--muted);padding:40px;font-weight:300}
.pager{display:flex;justify-content:center;align-items:center;gap:8px;margin-top:24px}
.pager a,.pager span{font-size:13px;text-decoration:none;color:var(--text);
  border:1px solid var(--line);border-radius:10px;padding:8px 14px;background:var(--panel)}
.pager a:hover{border-color:var(--gold)}
.pager .cur{background:linear-gradient(120deg,#e8cd8f,#d9b15a);color:#1a140a;border-color:transparent;font-weight:500}
.pager .disabled{opacity:.35}
@media(max-width:680px){.brand h1{font-size:26px}.bin,.bout{max-width:90%}}
</style>
</head>
<body>
<div class="wrap">

  <header class="head">
    <div class="brand">
      <div class="eyebrow">Conversation Log</div>
      <h1>💬 บทสนทนากับบอท</h1>
    </div>
    <div class="controls">
      <a class="navbtn" href="export.php?type=messages<?= $uid ? '&user_id='.$uid : '' ?>">⬇️ CSV</a>
      <?php $current = 'messages'; require __DIR__ . '/_nav.php'; ?>
    </div>
  </header>

  <?php if ($flash): ?>
    <div class="flash <?= $flash['ok'] ? 'ok' : 'no' ?>"><?= $flash['ok'] ? '✅' : '⚠️' ?> <?= $e($flash['msg']) ?></div>
  <?php endif; ?>

  <!-- ตัวกรอง -->
  <div class="card">
    <form method="get" class="filters">
      <select name="intent" onchange="this.form.submit()">
        <option value="">📋 ทุกประเภท</option>
        <?php foreach ($intents as $k => $v): ?>
          <option value="<?= $k ?>" <?= $intent === $k ? 'selected' : '' ?>><?= $v[0] ?> <?= $v[1] ?></option>
        <?php endforeach; ?>
      </select>
      <select name="user_id" onchange="this.form.submit()">
        <option value="">👥 ทุกคน</option>
        <?php foreach ($users as $u): ?>
          <option value="<?= $u['id'] ?>" <?= $uid === (int) $u['id'] ? 'selected' : '' ?>>
            <?= ['line' => '🟢', 'telegram' => '🔵', 'web' => '🌐'][$u['platform']] ?? '⚪' ?> <?= $e($u['display_name'] ?: 'ผู้ใช้ #'.$u['id']) ?>
          </option>
        <?php endforeach; ?>
      </select>
      <input type="text" name="q" value="<?= $e($q) ?>" placeholder="🔍 ค้นหาในข้อความ...">
      <button class="btn" type="submit">กรอง</button>
      <?php if ($intent || $uid || $q): ?><a class="btn ghost" href="messages.php">ล้าง</a><?php endif; ?>
    </form>
  </div>

  <div class="card">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px">
      <div class="count">พบ <?= number_format($total) ?> บทสนทนา · หน้า <?= $page ?>/<?= $pages ?></div>
      <form method="post" onsubmit="return confirm('ลบบทสนทนาทั้งหมด? ย้อนกลับไม่ได้')" style="margin:0">
        <input type="hidden" name="action" value="clear"><?= csrf_field() ?>
        <input type="hidden" name="days" value="0">
        <button class="btn danger" type="submit">🗑️ ล้าง log ทั้งหมด</button>
      </form>
    </div>

    <?php if (!$rows): ?>
      <div class="empty">ยังไม่มีบทสนทนา<?= ($intent||$uid||$q) ? 'ที่ตรงกับตัวกรอง' : '' ?><br>
        <span style="font-size:12px">บทสนทนาจะถูกบันทึกอัตโนมัติเมื่อมีคนคุยกับบอทผ่าน LINE/Telegram</span></div>
    <?php else: foreach ($rows as $m):
        $ic = $intents[$m['intent']] ?? ['💬', $m['intent']];
        $who = $m['display_name'] ?: ($m['platform_user_id'] ? 'ID:'.$m['platform_user_id'] : 'ไม่ทราบผู้ใช้');
    ?>
      <div class="msg">
        <div class="mhead">
          <span class="who"><?= ['line' => '🟢', 'telegram' => '🔵', 'web' => '🌐'][$m['platform']] ?? '⚪' ?> <?= $e($who) ?></span>
          <span class="badge"><?= $ic[0] ?> <?= $e($ic[1]) ?></span>
          <span class="time"><?= date('j M Y · H:i', strtotime($m['created_at'])) ?></span>
        </div>
        <div class="bubbles">
          <?php if ($m['text_in'] !== null && $m['text_in'] !== ''): ?>
            <div class="bin"><?= $e($m['text_in']) ?></div>
          <?php endif; ?>
          <?php if ($m['text_out'] !== null && $m['text_out'] !== ''): ?>
            <div class="bout"><?= $e($m['text_out']) ?></div>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; endif; ?>

    <?php if ($pages > 1): ?>
    <div class="pager">
      <?php if ($page > 1): ?><a href="?<?= $e($qs(['page' => $page - 1])) ?>">← ก่อนหน้า</a>
      <?php else: ?><span class="disabled">← ก่อนหน้า</span><?php endif; ?>
      <span class="cur"><?= $page ?> / <?= $pages ?></span>
      <?php if ($page < $pages): ?><a href="?<?= $e($qs(['page' => $page + 1])) ?>">ถัดไป →</a>
      <?php else: ?><span class="disabled">ถัดไป →</span><?php endif; ?>
    </div>
    <?php endif; ?>
  </div>
</div>
</body>
</html>
