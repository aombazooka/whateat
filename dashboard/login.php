<?php
require_once __DIR__ . '/../src/auth.php';
app_config();

// login แล้วไม่ต้องเข้าหน้านี้อีก
if (is_logged_in()) {
    header('Location: index.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $error = 'เซสชันหมดอายุ กรุณาลองใหม่อีกครั้ง';
    } elseif (login_blocked('admin')) {
        $error = 'พยายามเข้าสู่ระบบบ่อยเกินไป กรุณารอสักครู่แล้วลองใหม่';
    } else {
        $u = $_POST['user'] ?? '';
        $p = $_POST['pass'] ?? '';
        if (attempt_login($u, $p)) {
            login_record('admin', true, $u);
            header('Location: index.php');
            exit;
        }
        login_record('admin', false, $u);
        $error = 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง';
    }
}

// เหลือเวลาอีกกี่วินาทีถึงจะลองได้อีก (สำหรับ countdown)
$retryAfter = login_retry_after('admin');
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>เข้าสู่ระบบ · WhatEat</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700&family=Prompt:wght@300;400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/theme.css">
<script src="../assets/theme.js"></script>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Prompt',sans-serif;min-height:100vh;display:grid;place-items:center;
  color:var(--text);padding:20px;
  background:
    radial-gradient(1000px 500px at 80% -10%,rgba(217,177,90,.12),transparent 60%),
    radial-gradient(800px 400px at -10% 110%,rgba(168,132,47,.10),transparent 60%),
    linear-gradient(160deg,var(--bg),var(--bg2))}
.themetoggle{position:fixed;top:16px;right:16px;z-index:10;cursor:pointer;font-family:inherit;font-size:16px;line-height:1;
  color:var(--text);background:var(--panel);border:1px solid var(--line);border-radius:12px;padding:9px 12px;backdrop-filter:blur(8px)}
.themetoggle:hover{border-color:var(--gold)}
.box{width:100%;max-width:380px;background:var(--panel);
  border:1px solid var(--line);border-radius:22px;padding:40px 34px;
  backdrop-filter:blur(14px);box-shadow:0 30px 60px -30px rgba(0,0,0,.9);position:relative;overflow:hidden}
.box::before{content:'';position:absolute;inset:0 0 auto 0;height:1px;
  background:linear-gradient(90deg,transparent,var(--gold),transparent);opacity:.6}
.logo{text-align:center;margin-bottom:26px}
.logo .e{letter-spacing:.4em;text-transform:uppercase;font-size:10px;color:var(--gold)}
.logo h1{font-family:'Playfair Display',serif;font-size:38px;margin-top:6px;
  background:linear-gradient(120deg,var(--title-hi,#fff),var(--gold-soft) 45%,var(--gold-deep));
  -webkit-background-clip:text;background-clip:text;color:transparent}
.logo p{color:var(--muted);font-size:13px;font-weight:300;margin-top:4px}
label{display:block;font-size:12px;color:var(--muted);margin:16px 0 7px}
input{width:100%;font-family:'Prompt';font-size:14px;color:var(--text);
  background:rgba(217,177,90,.06);border:1px solid var(--line);
  border-radius:12px;padding:13px 15px;outline:none;transition:.2s}
input:focus{border-color:var(--gold);background:rgba(217,177,90,.10)}
button{width:100%;margin-top:26px;font-family:'Prompt';font-weight:500;font-size:15px;
  color:#1a140a;background:linear-gradient(120deg,#e8cd8f,#d9b15a);border:none;
  border-radius:12px;padding:14px;cursor:pointer;transition:.2s;
  box-shadow:0 10px 24px -10px rgba(217,177,90,.7)}
button:hover{transform:translateY(-1px);box-shadow:0 14px 30px -10px rgba(217,177,90,.9)}
.err{background:rgba(217,133,85,.12);border:1px solid rgba(217,133,85,.4);
  color:var(--warn-tx,#e8a583);border-radius:10px;padding:11px 14px;font-size:13px;margin-top:18px;text-align:center}
.lock{background:rgba(217,133,85,.12);border:1px solid rgba(217,133,85,.4);color:var(--warn-tx,#e8a583);
  border-radius:10px;padding:13px 14px;font-size:13px;margin-top:18px;text-align:center;line-height:1.7}
.lock b{font-family:'Playfair Display',serif;font-size:22px;color:var(--text);letter-spacing:1px}
button:disabled{opacity:.45;cursor:not-allowed;transform:none;box-shadow:none}
input:disabled{opacity:.5;cursor:not-allowed}
.hint{text-align:center;color:var(--hint);font-size:11px;margin-top:20px;font-weight:300}
.back{text-align:center;margin-top:18px;padding-top:16px;border-top:1px solid var(--line)}
.back a{color:var(--muted);text-decoration:none;font-size:13px;font-weight:300;transition:.2s}
.back a:hover{color:var(--gold-soft)}
</style>
</head>
<body>
  <button type="button" class="themetoggle" data-theme-toggle aria-label="สลับธีม" title="สลับธีม">☀️</button>
  <form class="box" method="post" autocomplete="off">
    <?= csrf_field() ?>
    <div class="logo">
      <div class="e">Personal Food Assistant</div>
      <h1>WhatEat</h1>
      <p>เข้าสู่ระบบเพื่อดูแดชบอร์ด</p>
    </div>
    <?php if ($retryAfter > 0): ?>
      <div class="lock" id="lock">🔒 ถูกล็อกชั่วคราว (ใส่รหัสผิดหลายครั้ง)<br>ลองใหม่ได้ใน <b id="cd">--:--</b></div>
    <?php elseif ($error): ?>
      <div class="err">⚠️ <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <label>ชื่อผู้ใช้</label>
    <input type="text" name="user" required <?= $retryAfter > 0 ? 'disabled' : 'autofocus' ?>>
    <label>รหัสผ่าน</label>
    <input type="password" name="pass" required <?= $retryAfter > 0 ? 'disabled' : '' ?>>
    <button type="submit" id="loginBtn"<?= $retryAfter > 0 ? ' disabled' : '' ?>>เข้าสู่ระบบ</button>
    <div class="hint">🔒 สำหรับผู้ดูแลระบบเท่านั้น</div>
    <div class="back"><a href="../">← กลับหน้าหลัก</a></div>
  </form>
<?php if ($retryAfter > 0): ?>
<script>
(function(){
  let s = <?= (int) $retryAfter ?>;
  const cd=document.getElementById('cd'), btn=document.getElementById('loginBtn'), lock=document.getElementById('lock');
  const inputs=document.querySelectorAll('input[name=user],input[name=pass]');
  const fmt=n=>{const m=Math.floor(n/60),x=n%60;return (m<10?'0':'')+m+':'+(x<10?'0':'')+x;};
  (function tick(){
    if(s<=0){ lock.innerHTML='✅ ลองใหม่ได้แล้ว — กรอกรหัสได้เลย'; lock.style.color='#a8d196'; lock.style.borderColor='rgba(127,176,105,.4)';
      btn.disabled=false; inputs.forEach(i=>i.disabled=false); const u=document.querySelector('input[name=user]'); if(u) u.focus(); return; }
    cd.textContent=fmt(s); s--; setTimeout(tick,1000);
  })();
})();
</script>
<?php endif; ?>
</body>
</html>
