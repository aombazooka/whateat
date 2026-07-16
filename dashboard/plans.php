<?php
/**
 * dashboard/plans.php – จัดการแพ็กเกจ/สิทธิ์ (plans)
 * ดู/แก้/เพิ่ม แพ็กเกจ + โควต้าแต่ละฟีเจอร์ · ป้องกันด้วย login · PRG pattern
 */
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/PlanService.php';
app_config();
require_login();

$pdo   = Database::pdo();
$flash = '';

// ฟีเจอร์ที่มีโควต้า (key ใน limits JSON) + ป้ายกำกับ  (เว้นว่าง = ไม่จำกัด)
$FEATURES = [
    'chef'       => 'ขอสูตร AI (ครั้ง/วัน)',
    'image'      => 'แกะเมนูจากรูป (ครั้ง/วัน)',
    'places'     => 'แนะนำร้าน (ครั้ง/วัน)',
    'history'    => 'ประวัติย้อนหลัง (จำนวนรายการ)',
    'stats_days' => 'สถิติย้อนหลัง (วัน)',
];

/** สร้าง limits JSON จากฟอร์ม (ช่องว่าง = ไม่จำกัด = ไม่ใส่ key) */
function buildLimits(array $features): string
{
    $limits = [];
    foreach (array_keys($features) as $f) {
        $v = trim($_POST['lim_' . $f] ?? '');
        if ($v !== '' && is_numeric($v) && (int) $v >= 0) {
            $limits[$f] = (int) $v;
        }
    }
    return json_encode($limits, JSON_UNESCAPED_UNICODE);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $_SESSION['flash'] = ['ok' => false, 'msg' => 'เซสชันหมดอายุ กรุณารีโหลดหน้าแล้วลองใหม่'];
        header('Location: plans.php'); exit;
    }
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'add') {
            $code = strtolower(trim($_POST['code'] ?? ''));
            $name = trim($_POST['name'] ?? '');
            if (!preg_match('/^[a-z0-9_]{2,20}$/', $code)) throw new RuntimeException('รหัสแพ็กเกจต้องเป็น a-z, 0-9, _ ความยาว 2–20');
            if ($name === '') throw new RuntimeException('กรุณากรอกชื่อแพ็กเกจ');
            $stmt = $pdo->prepare('INSERT INTO plans (code, name, price_month, limits, sort_order) VALUES (?, ?, ?, ?, ?)');
            $stmt->execute([$code, $name, (int) ($_POST['price'] ?? 0), buildLimits($FEATURES), (int) ($_POST['sort'] ?? 9)]);
            $msg = "เพิ่มแพ็กเกจ \"$name\" แล้ว";
        } elseif ($action === 'update') {
            $code = strtolower(trim($_POST['code'] ?? ''));
            $name = trim($_POST['name'] ?? '');
            if ($name === '') throw new RuntimeException('ชื่อแพ็กเกจว่างไม่ได้');
            $stmt = $pdo->prepare('UPDATE plans SET name=?, price_month=?, limits=? WHERE code=?');
            $stmt->execute([$name, (int) ($_POST['price'] ?? 0), buildLimits($FEATURES), $code]);
            $msg = 'บันทึกแพ็กเกจแล้ว';
        } elseif ($action === 'toggle') {
            $pdo->prepare('UPDATE plans SET is_active = 1 - is_active WHERE code=?')->execute([$_POST['code'] ?? '']);
            $msg = 'ปรับสถานะแพ็กเกจแล้ว';
        } elseif ($action === 'delete') {
            $code = $_POST['code'] ?? '';
            if ($code === 'free') throw new RuntimeException('ลบแพ็กเกจ free ไม่ได้ (เป็นแพ็กเกจพื้นฐาน)');
            $used = $pdo->prepare('SELECT COUNT(*) FROM users WHERE plan_code=?'); $used->execute([$code]);
            if ($used->fetchColumn() > 0) throw new RuntimeException('ลบไม่ได้ — ยังมีผู้ใช้อยู่ในแพ็กเกจนี้ (ย้ายผู้ใช้ออกก่อน)');
            $pdo->prepare('DELETE FROM plans WHERE code=?')->execute([$code]);
            $msg = 'ลบแพ็กเกจแล้ว';
        }
        $_SESSION['flash'] = ['ok' => true, 'msg' => $msg ?? 'สำเร็จ'];
    } catch (Throwable $e) {
        $m = str_contains($e->getMessage(), 'Duplicate') ? 'มีรหัสแพ็กเกจนี้อยู่แล้ว' : $e->getMessage();
        $_SESSION['flash'] = ['ok' => false, 'msg' => $m];
    }
    header('Location: plans.php'); exit;
}

if (!empty($_SESSION['flash'])) { $flash = $_SESSION['flash']; unset($_SESSION['flash']); }

$plans = $pdo->query('SELECT * FROM plans ORDER BY sort_order, code')->fetchAll();
$counts = [];
foreach ($pdo->query("SELECT plan_code, COUNT(*) c FROM users WHERE plan_code IS NOT NULL GROUP BY plan_code") as $r) {
    $counts[$r['plan_code']] = (int) $r['c'];
}
$e = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
$limOf = fn($plan, $f) => (function () use ($plan, $f) {
    $l = json_decode($plan['limits'] ?: '{}', true) ?: [];
    return array_key_exists($f, $l) ? (int) $l[$f] : null;
})();
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>จัดการแพ็กเกจ · WhatEat</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Prompt:wght@300;400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/theme.css">
<script src="../assets/theme.js"></script>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Prompt',sans-serif;color:var(--text);min-height:100vh;
  background:radial-gradient(1200px 600px at 80% -10%,rgba(217,177,90,.10),transparent 60%),
    radial-gradient(900px 500px at -10% 110%,rgba(168,132,47,.10),transparent 60%),linear-gradient(160deg,var(--bg),var(--bg2));background-attachment:fixed}
.wrap{max-width:1080px;margin:0 auto;padding:38px 22px 60px}
.head{display:flex;justify-content:space-between;align-items:flex-end;flex-wrap:wrap;gap:18px;padding-bottom:22px;border-bottom:1px solid var(--line)}
.brand .eyebrow{letter-spacing:.42em;text-transform:uppercase;font-size:11px;color:var(--gold);font-weight:500}
.brand h1{font-family:'Playfair Display',serif;font-size:34px;font-weight:700;margin-top:6px;
  background:linear-gradient(120deg,var(--title-hi,#fff),var(--gold-soft) 45%,var(--gold-deep));-webkit-background-clip:text;background-clip:text;color:transparent}
.controls{display:flex;gap:10px;flex-wrap:wrap}
.card{background:var(--panel);border:1px solid var(--line);border-radius:18px;padding:24px;backdrop-filter:blur(12px);
  box-shadow:0 18px 40px -24px rgba(0,0,0,.8);margin-top:22px;position:relative;overflow:hidden}
.card::before{content:'';position:absolute;inset:0 0 auto 0;height:1px;background:linear-gradient(90deg,transparent,var(--gold),transparent);opacity:.5}
.panel-title{font-family:'Playfair Display',serif;font-size:19px;font-weight:600;display:flex;align-items:center;gap:9px;margin-bottom:16px}
.panel-title .dot{width:7px;height:7px;border-radius:50%;background:var(--gold);box-shadow:0 0 12px var(--gold)}
.flash{border-radius:12px;padding:13px 17px;margin-top:18px;font-size:14px}
.flash.ok{background:rgba(127,176,105,.12);border:1px solid rgba(127,176,105,.4);color:var(--ok-tx,#a8d196)}
.flash.no{background:rgba(217,133,85,.12);border:1px solid rgba(217,133,85,.4);color:var(--warn-tx,#e8a583)}
input{font-family:'Prompt';font-size:14px;color:var(--text);background:rgba(217,177,90,.06);border:1px solid var(--line);
  border-radius:10px;padding:10px 12px;outline:none;transition:.2s;width:100%}
input:focus{border-color:var(--gold);background:rgba(217,177,90,.10)}
label{display:block;font-size:11.5px;color:var(--muted);margin:0 0 5px}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:12px}
.btn{font-family:'Prompt';font-weight:500;font-size:14px;color:#1a140a;cursor:pointer;
  background:linear-gradient(120deg,#e8cd8f,#d9b15a);border:none;border-radius:11px;padding:11px 20px;transition:.2s;white-space:nowrap}
.btn:hover{transform:translateY(-1px)}
.btn.sm{padding:8px 13px;font-size:12.5px}
.btn.ghost{background:transparent;color:var(--muted);border:1px solid var(--line)}
.btn.ghost:hover{border-color:var(--gold);color:var(--text)}
.btn.danger{background:transparent;color:var(--red);border:1px solid rgba(217,133,85,.4)}
.btn.danger:hover{background:rgba(217,133,85,.12)}
.navbtn{font-size:13px;text-decoration:none;color:var(--text);background:var(--panel);border:1px solid var(--line);
  border-radius:12px;padding:11px 15px;backdrop-filter:blur(8px);transition:.2s}
.navbtn:hover{border-color:var(--gold)}
.plan{border:1px solid var(--line);border-radius:16px;padding:20px;margin-bottom:16px;background:rgba(217,177,90,.03)}
.plan.off{opacity:.55}
.plan-h{display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:16px}
.plan-h .pname{font-family:'Playfair Display',serif;font-size:20px;font-weight:600}
.plan-h .pcode{font-size:11px;color:var(--muted);background:rgba(255,255,255,.05);padding:2px 9px;border-radius:20px}
.plan-h .pprice{color:var(--gold-soft);font-weight:500}
.plan-h .pusers{font-size:12px;color:var(--muted)}
.plan-h .spacer{flex:1}
.st{font-size:11px;padding:3px 10px;border-radius:20px;cursor:pointer;border:none;font-family:'Prompt'}
.st.on{background:rgba(127,176,105,.15);color:var(--ok-tx,#a8d196);border:1px solid rgba(127,176,105,.4)}
.st.off{background:rgba(169,155,128,.12);color:var(--muted);border:1px solid var(--line)}
.limrow{display:flex;justify-content:space-between;padding:7px 0;border-bottom:1px solid rgba(217,177,90,.08);font-size:13.5px}
.limrow:last-of-type{border:none}
.limrow .v{color:var(--gold-soft);font-weight:500}
.limrow .v.unl{color:var(--green)}
.editform{margin-top:14px;padding-top:14px;border-top:1px dashed var(--line);display:none}
.editform.show{display:block}
.row-actions{display:flex;gap:8px;margin-top:14px}
.hint{color:var(--muted);font-size:12px;font-weight:300;margin-bottom:12px}
@media(max-width:640px){.brand h1{font-size:26px}}
</style>
</head>
<body>
<div class="wrap">
  <header class="head">
    <div class="brand"><div class="eyebrow">Plans & Permissions</div><h1>💳 จัดการแพ็กเกจ/สิทธิ์</h1></div>
    <div class="controls"><?php $current = ''; require __DIR__ . '/_nav.php'; ?></div>
  </header>

  <?php if ($flash): ?><div class="flash <?= $flash['ok'] ? 'ok' : 'no' ?>"><?= $flash['ok'] ? '✅' : '⚠️' ?> <?= $e($flash['msg']) ?></div><?php endif; ?>

  <!-- แพ็กเกจที่มี -->
  <div class="card">
    <div class="panel-title"><span class="dot"></span>📦 แพ็กเกจทั้งหมด (<?= count($plans) ?>)</div>
    <div class="hint">ช่องโควต้าที่เว้นว่าง = <b style="color:var(--green)">ไม่จำกัด</b> · แก้แล้วมีผลกับผู้ใช้ในแพ็กเกจนั้นทันที</div>

    <?php foreach ($plans as $p): ?>
      <div class="plan <?= $p['is_active'] ? '' : 'off' ?>">
        <div class="plan-h">
          <span class="pname"><?= $e($p['name']) ?></span>
          <span class="pcode"><?= $e($p['code']) ?></span>
          <span class="pprice"><?= (int) $p['price_month'] ? number_format($p['price_month']).' ฿/เดือน' : 'ฟรี' ?></span>
          <span class="pusers">· <?= $counts[$p['code']] ?? 0 ?> ผู้ใช้</span>
          <span class="spacer"></span>
          <form method="post" style="margin:0"><input type="hidden" name="action" value="toggle"><?= csrf_field() ?>
            <input type="hidden" name="code" value="<?= $e($p['code']) ?>">
            <button class="st <?= $p['is_active'] ? 'on' : 'off' ?>" type="submit"><?= $p['is_active'] ? '● เปิดขาย' : '○ ปิด' ?></button>
          </form>
        </div>

        <!-- สรุปสิทธิ์ -->
        <?php foreach ($FEATURES as $f => $lbl): $v = $limOf($p, $f); ?>
          <div class="limrow"><span><?= $e($lbl) ?></span>
            <span class="v <?= $v === null ? 'unl' : '' ?>"><?= $v === null ? '♾️ ไม่จำกัด' : number_format($v) ?></span></div>
        <?php endforeach; ?>

        <div class="row-actions">
          <button class="btn sm ghost" type="button" onclick="ed('<?= $e($p['code']) ?>')">✏️ แก้ไข</button>
          <?php if ($p['code'] !== 'free'): ?>
          <form method="post" style="margin:0" onsubmit="return confirm('ลบแพ็กเกจ <?= $e($p['name']) ?>?')">
            <input type="hidden" name="action" value="delete"><?= csrf_field() ?><input type="hidden" name="code" value="<?= $e($p['code']) ?>">
            <button class="btn sm danger" type="submit">ลบ</button>
          </form>
          <?php endif; ?>
        </div>

        <!-- ฟอร์มแก้ไข -->
        <form method="post" class="editform" id="ed-<?= $e($p['code']) ?>">
          <input type="hidden" name="action" value="update"><?= csrf_field() ?><input type="hidden" name="code" value="<?= $e($p['code']) ?>">
          <div class="grid">
            <div><label>ชื่อแพ็กเกจ</label><input type="text" name="name" value="<?= $e($p['name']) ?>" required></div>
            <div><label>ราคา (บาท/เดือน)</label><input type="number" name="price" min="0" value="<?= (int) $p['price_month'] ?>"></div>
            <?php foreach ($FEATURES as $f => $lbl): $v = $limOf($p, $f); ?>
              <div><label><?= $e($lbl) ?></label><input type="number" name="lim_<?= $f ?>" min="0" value="<?= $v === null ? '' : $v ?>" placeholder="ไม่จำกัด"></div>
            <?php endforeach; ?>
          </div>
          <div class="row-actions"><button class="btn sm" type="submit">บันทึก</button>
            <button class="btn sm ghost" type="button" onclick="ed('<?= $e($p['code']) ?>')">ยกเลิก</button></div>
        </form>
      </div>
    <?php endforeach; ?>
  </div>

  <!-- เพิ่มแพ็กเกจใหม่ -->
  <div class="card">
    <div class="panel-title"><span class="dot"></span>➕ เพิ่มแพ็กเกจใหม่</div>
    <form method="post">
      <input type="hidden" name="action" value="add"><?= csrf_field() ?>
      <div class="grid">
        <div><label>รหัส (a-z,0-9,_)</label><input type="text" name="code" placeholder="เช่น pro_plus" required></div>
        <div><label>ชื่อแพ็กเกจ</label><input type="text" name="name" placeholder="เช่น โปรพลัส" required></div>
        <div><label>ราคา (บาท/เดือน)</label><input type="number" name="price" min="0" value="0"></div>
        <?php foreach ($FEATURES as $f => $lbl): ?>
          <div><label><?= $e($lbl) ?></label><input type="number" name="lim_<?= $f ?>" min="0" placeholder="ไม่จำกัด"></div>
        <?php endforeach; ?>
      </div>
      <div class="row-actions"><button class="btn" type="submit">เพิ่มแพ็กเกจ</button></div>
    </form>
  </div>
</div>
<script>
function ed(code){ document.getElementById('ed-'+code).classList.toggle('show'); }
</script>
</body>
</html>
