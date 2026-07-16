<?php
/**
 * dashboard/settings.php – ตั้งค่าระบบผ่านเว็บ
 *   เปลี่ยนรหัสผ่าน · API key (n8n) · Gemini key/model · LINE token · เงื่อนไข Smart Random
 * บันทึกลง config/settings.local.php (merge ทับ config.php) · ป้องกันด้วย login
 */
require_once __DIR__ . '/../src/auth.php';
app_config();
require_login();

$file  = __DIR__ . '/../config/settings.local.php';
$flash = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $_SESSION['flash'] = ['ok' => false, 'msg' => 'เซสชันหมดอายุ กรุณารีโหลดหน้าแล้วลองใหม่'];
        header('Location: settings.php'); exit;
    }
    $cur = is_file($file) ? (include $file) : [];
    if (!is_array($cur)) $cur = [];
    $errors = [];

    // --- ค่าทั่วไป ---
    $cur['api_key'] = trim($_POST['api_key'] ?? '');
    $cur['line']['channel_access_token'] = trim($_POST['line_token'] ?? '');
    $cur['gemini']['api_key'] = trim($_POST['gemini_key'] ?? '');
    $cur['gemini']['model']   = trim($_POST['gemini_model'] ?? 'gemini-2.5-flash');

    // --- สวิตช์เปิด/ปิดฟีเจอร์ (checkbox ที่ไม่ติ๊ก = ไม่ถูกส่งมา = ปิด) ---
    $cur['features'] = [
        'meal_log' => isset($_POST['feat_meal_log']),
        'image'    => isset($_POST['feat_image']),
        'chef'     => isset($_POST['feat_chef']),
    ];

    // --- Smart Random ---
    $days  = (int) ($_POST['exclude_days'] ?? 3);
    $boost = (float) ($_POST['favorite_boost'] ?? 2.0);
    if ($days < 0 || $days > 60)      $errors[] = 'จำนวนวันที่ตัดเมนูซ้ำ ต้องอยู่ระหว่าง 0–60';
    if ($boost < 0 || $boost > 20)    $errors[] = 'น้ำหนักเมนูโปรด ต้องอยู่ระหว่าง 0–20';
    $cur['recommender']['exclude_recent_days'] = $days;
    $cur['recommender']['favorite_boost']      = $boost;

    // --- เปลี่ยนรหัสผ่าน (ทำเฉพาะเมื่อกรอกรหัสใหม่) ---
    $new = $_POST['new_pass'] ?? '';
    if ($new !== '') {
        $cfg = app_config();
        if (!password_verify($_POST['cur_pass'] ?? '', $cfg['admin']['pass_hash'])) {
            $errors[] = 'รหัสผ่านปัจจุบันไม่ถูกต้อง';
        } elseif (strlen($new) < 6) {
            $errors[] = 'รหัสผ่านใหม่ต้องยาวอย่างน้อย 6 ตัวอักษร';
        } elseif ($new !== ($_POST['confirm_pass'] ?? '')) {
            $errors[] = 'ยืนยันรหัสผ่านใหม่ไม่ตรงกัน';
        } else {
            $cur['admin']['pass_hash'] = password_hash($new, PASSWORD_DEFAULT);
        }
    }

    if ($errors) {
        $_SESSION['flash'] = ['ok' => false, 'msg' => implode(' · ', $errors)];
        header('Location: settings.php'); exit;
    }

    // เขียนไฟล์ override
    $php = "<?php\n// ไฟล์นี้ถูกสร้าง/แก้โดย dashboard/settings.php เมื่อ "
         . date('Y-m-d H:i:s') . "\n// แก้มือได้ แต่ระวังรูปแบบ array ให้ถูกต้อง\nreturn "
         . var_export($cur, true) . ";\n";

    if (@file_put_contents($file, $php) === false) {
        $_SESSION['flash'] = ['ok' => false, 'msg' => 'เขียนไฟล์ config/settings.local.php ไม่ได้ — ตรวจสิทธิ์โฟลเดอร์ config'];
    } else {
        $_SESSION['flash'] = ['ok' => true, 'msg' => 'บันทึกการตั้งค่าแล้ว' . ($new !== '' ? ' (เปลี่ยนรหัสผ่านเรียบร้อย)' : '')];
    }
    header('Location: settings.php'); exit;
}

if (!empty($_SESSION['flash'])) { $flash = $_SESSION['flash']; unset($_SESSION['flash']); }

$cfg = app_config();
$e = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
$writable = is_writable(dirname($file)) || is_writable($file);
// ค่าที่เป็น placeholder ให้แสดงเป็นช่องว่างเพื่อไม่ชวนสับสน
$ph = fn($v, $placeholder) => ($v === $placeholder ? '' : $v);
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>ตั้งค่าระบบ · WhatEat</title>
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
.wrap{max-width:760px;margin:0 auto;padding:38px 22px 60px}
.head{display:flex;justify-content:space-between;align-items:flex-end;flex-wrap:wrap;gap:18px;
  padding-bottom:22px;border-bottom:1px solid var(--line)}
.brand .eyebrow{letter-spacing:.42em;text-transform:uppercase;font-size:11px;color:var(--gold);font-weight:500}
.brand h1{font-family:'Playfair Display',serif;font-size:34px;font-weight:700;margin-top:6px;
  background:linear-gradient(120deg,var(--title-hi,#fff),var(--gold-soft) 45%,var(--gold-deep));
  -webkit-background-clip:text;background-clip:text;color:transparent}
.controls{display:flex;gap:10px}
.navbtn{font-size:13px;text-decoration:none;color:var(--text);font-weight:400;
  background:var(--panel);border:1px solid var(--line);border-radius:12px;padding:11px 15px;
  backdrop-filter:blur(8px);transition:.2s;white-space:nowrap}
.navbtn:hover{border-color:var(--gold)}
.card{background:var(--panel);border:1px solid var(--line);border-radius:18px;padding:24px 26px;
  backdrop-filter:blur(12px);box-shadow:0 18px 40px -24px rgba(0,0,0,.8);margin-top:18px;position:relative;overflow:hidden}
.card::before{content:'';position:absolute;inset:0 0 auto 0;height:1px;
  background:linear-gradient(90deg,transparent,var(--gold),transparent);opacity:.5}
.sec{font-family:'Playfair Display',serif;font-size:18px;font-weight:600;
  display:flex;align-items:center;gap:9px;margin-bottom:4px}
.sec .dot{width:7px;height:7px;border-radius:50%;background:var(--gold);box-shadow:0 0 12px var(--gold)}
.sec-sub{color:var(--muted);font-size:12.5px;font-weight:300;margin-bottom:18px}
label{display:block;font-size:12.5px;color:var(--muted);margin:15px 0 7px}
label .hint{color:#8a7d61;font-size:11px}
input{width:100%;font-family:'Prompt';font-size:14px;color:var(--text);background:rgba(217,177,90,.06);
  border:1px solid var(--line);border-radius:11px;padding:12px 14px;outline:none;transition:.2s}
input:focus{border-color:var(--gold);background:rgba(217,177,90,.10)}
.two{display:grid;grid-template-columns:1fr 1fr;gap:14px}
.flash{border-radius:12px;padding:13px 17px;margin-top:18px;font-size:14px}
.flash.ok{background:rgba(127,176,105,.12);border:1px solid rgba(127,176,105,.4);color:var(--ok-tx,#a8d196)}
.flash.no{background:rgba(217,133,85,.12);border:1px solid rgba(217,133,85,.4);color:var(--warn-tx,#e8a583)}
.warn{background:rgba(217,133,85,.1);border:1px solid rgba(217,133,85,.35);color:var(--warn-tx,#e8a583);
  border-radius:12px;padding:12px 16px;font-size:13px;margin-top:18px}
.save{position:sticky;bottom:14px;margin-top:24px}
.btn{width:100%;font-family:'Prompt';font-weight:500;font-size:15px;color:#1a140a;cursor:pointer;
  background:linear-gradient(120deg,#e8cd8f,#d9b15a);border:none;border-radius:13px;padding:15px;
  transition:.2s;box-shadow:0 12px 28px -10px rgba(217,177,90,.7)}
.btn:hover{transform:translateY(-1px)}
.mono{font-family:ui-monospace,'Cascadia Code',monospace;font-size:13px}
.feat{display:flex;align-items:center;justify-content:space-between;gap:14px;
  padding:14px 4px;border-bottom:1px solid var(--line)}
.feat:last-child{border-bottom:none}
.feat .info b{font-size:14.5px;font-weight:500;color:var(--text)}
.feat .info span{display:block;color:var(--muted);font-size:12px;font-weight:300;margin-top:3px}
.switch{position:relative;flex:none;width:50px;height:28px;cursor:pointer}
.switch input{position:absolute;opacity:0;width:0;height:0}
.switch .track{position:absolute;inset:0;border-radius:999px;background:rgba(217,177,90,.12);
  border:1px solid var(--line);transition:.22s}
.switch .track::before{content:'';position:absolute;top:3px;left:3px;width:20px;height:20px;
  border-radius:50%;background:var(--muted);transition:.22s}
.switch input:checked+.track{background:linear-gradient(120deg,#e8cd8f,#d9b15a);border-color:var(--gold)}
.switch input:checked+.track::before{transform:translateX(22px);background:#1a140a}
@media(max-width:560px){.two{grid-template-columns:1fr}.brand h1{font-size:26px}}
</style>
</head>
<body>
<div class="wrap">

  <header class="head">
    <div class="brand">
      <div class="eyebrow">System Settings</div>
      <h1>⚙️ ตั้งค่าระบบ</h1>
    </div>
    <div class="controls">
      <?php $current = 'settings'; require __DIR__ . '/_nav.php'; ?>
    </div>
  </header>

  <?php if ($flash): ?>
    <div class="flash <?= $flash['ok'] ? 'ok' : 'no' ?>"><?= $flash['ok'] ? '✅' : '⚠️' ?> <?= $e($flash['msg']) ?></div>
  <?php endif; ?>
  <?php if (!$writable): ?>
    <div class="warn">⚠️ โฟลเดอร์ <span class="mono">config/</span> เขียนไฟล์ไม่ได้ — การบันทึกจะล้มเหลว ตรวจสิทธิ์การเขียนก่อน</div>
  <?php endif; ?>

  <form method="post">
    <?= csrf_field() ?>
    <!-- การเชื่อมต่อ -->
    <div class="card">
      <div class="sec"><span class="dot"></span>🔗 การเชื่อมต่อ & กุญแจ</div>
      <div class="sec-sub">ค่าเหล่านี้ใช้เชื่อม n8n และ AI — เก็บเป็นความลับ</div>

      <label>API Key สำหรับ n8n <span class="hint">(header X-API-Key ต้องตรงค่านี้)</span></label>
      <input class="mono" type="text" name="api_key" value="<?= $e($cfg['api_key']) ?>" placeholder="เช่น สุ่มยาว ๆ ด้วย bin2hex(random_bytes(24))">

      <label>Gemini API Key <span class="hint">(จาก aistudio.google.com/apikey)</span></label>
      <input class="mono" type="text" name="gemini_key" value="<?= $e($ph($cfg['gemini']['api_key'], 'YOUR_GEMINI_API_KEY_HERE')) ?>" placeholder="AIza...">

      <div class="two">
        <div>
          <label>Gemini Model</label>
          <input class="mono" type="text" name="gemini_model" value="<?= $e($cfg['gemini']['model']) ?>" placeholder="gemini-2.5-flash">
        </div>
        <div>
          <label>LINE Channel Access Token</label>
          <input class="mono" type="text" name="line_token" value="<?= $e($ph($cfg['line']['channel_access_token'], 'YOUR_LINE_CHANNEL_ACCESS_TOKEN')) ?>" placeholder="ใช้ตอนสร้าง Rich Menu">
        </div>
      </div>
    </div>

    <!-- สวิตช์ฟีเจอร์ -->
    <?php $feat = fn($k) => ($cfg['features'][$k] ?? true) ? 'checked' : ''; ?>
    <div class="card">
      <div class="sec"><span class="dot"></span>🧩 เปิด/ปิดฟีเจอร์</div>
      <div class="sec-sub">ปิดฟีเจอร์ไหน API ตัวนั้นจะตอบข้อความสุภาพกลับแทน — ไม่ต้องแก้ flow ใน n8n</div>

      <div class="feat">
        <div class="info"><b>📝 บันทึกการกิน</b><span>พิมพ์/ส่งชื่อเมนูเพื่อบันทึกมื้ออาหาร</span></div>
        <label class="switch"><input type="checkbox" name="feat_meal_log" <?= $feat('meal_log') ?>><span class="track"></span></label>
      </div>
      <div class="feat">
        <div class="info"><b>📸 ส่งรูปอาหาร</b><span>แกะชื่อเมนูจากรูปด้วย AI</span></div>
        <label class="switch"><input type="checkbox" name="feat_image" <?= $feat('image') ?>><span class="track"></span></label>
      </div>
      <div class="feat">
        <div class="info"><b>👨‍🍳 เชฟส่วนตัว</b><span>คำสั่ง #ขอสูตร — ขอสูตรอาหารจาก AI</span></div>
        <label class="switch"><input type="checkbox" name="feat_chef" <?= $feat('chef') ?>><span class="track"></span></label>
      </div>
    </div>

    <!-- Smart Random -->
    <div class="card">
      <div class="sec"><span class="dot"></span>🎲 เงื่อนไข Smart Random</div>
      <div class="sec-sub">ปรับความฉลาดของการสุ่มเมนู</div>
      <div class="two">
        <div>
          <label>ตัดเมนูที่เพิ่งกินใน (วัน) <span class="hint">กันจำเจ</span></label>
          <input type="number" name="exclude_days" min="0" max="60" value="<?= $e($cfg['recommender']['exclude_recent_days']) ?>">
        </div>
        <div>
          <label>น้ำหนักเมนูโปรด <span class="hint">ยิ่งสูงยิ่งออกเมนูที่กินบ่อย</span></label>
          <input type="number" step="0.1" name="favorite_boost" min="0" max="20" value="<?= $e($cfg['recommender']['favorite_boost']) ?>">
        </div>
      </div>
    </div>

    <!-- รหัสผ่าน -->
    <div class="card">
      <div class="sec"><span class="dot"></span>🔐 เปลี่ยนรหัสผ่านผู้ดูแล</div>
      <div class="sec-sub">เว้นว่างทั้งหมดถ้าไม่ต้องการเปลี่ยน · ผู้ใช้: <b><?= $e($cfg['admin']['user']) ?></b></div>
      <label>รหัสผ่านปัจจุบัน</label>
      <input type="password" name="cur_pass" autocomplete="current-password" placeholder="••••••••">
      <div class="two">
        <div>
          <label>รหัสผ่านใหม่ <span class="hint">(≥ 6 ตัว)</span></label>
          <input type="password" name="new_pass" autocomplete="new-password" placeholder="••••••••">
        </div>
        <div>
          <label>ยืนยันรหัสผ่านใหม่</label>
          <input type="password" name="confirm_pass" autocomplete="new-password" placeholder="••••••••">
        </div>
      </div>
    </div>

    <div class="save"><button class="btn" type="submit">💾 บันทึกการตั้งค่า</button></div>
  </form>
</div>
</body>
</html>
