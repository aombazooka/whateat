<?php
require_once __DIR__ . '/auth.php';
app_config();
require_web_login();
$me = web_user();
$e = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>WhatEat · ผู้ช่วยอาหารส่วนตัว</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Prompt:wght@300;400;500;600&display=swap" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.js"></script>
<link rel="manifest" href="manifest.webmanifest">
<meta name="theme-color" content="#0d0b07">
<link rel="apple-touch-icon" href="icons/icon.svg">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="WhatEat">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<link rel="stylesheet" href="../assets/theme.css">
<script src="../assets/theme.js"></script>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Prompt',sans-serif;color:var(--text);min-height:100vh;
  background:radial-gradient(1200px 600px at 80% -10%,rgba(217,177,90,.10),transparent 60%),
    radial-gradient(900px 500px at -10% 110%,rgba(168,132,47,.10),transparent 60%),
    linear-gradient(160deg,var(--bg),var(--bg2));background-attachment:fixed}
.wrap{max-width:680px;margin:0 auto;padding:30px 18px 110px}
/* แท็บ */
.tab{display:none;animation:fade .25s ease}
.tab.active{display:block}
/* แถบเมนูล่าง (bottom nav) */
.bottomnav{position:fixed;left:0;right:0;bottom:0;z-index:40;display:flex;
  background:rgba(20,16,10,.92);backdrop-filter:blur(14px);border-top:1px solid var(--line);
  padding:6px 6px calc(6px + env(safe-area-inset-bottom)) 6px}
.navitem{flex:1;display:flex;flex-direction:column;align-items:center;gap:3px;cursor:pointer;
  font-family:'Prompt';font-size:11px;font-weight:400;color:var(--muted);background:none;border:none;
  text-decoration:none;padding:9px 4px;border-radius:12px;transition:.18s}
.navitem .ni{font-size:21px;line-height:1;filter:grayscale(.4);opacity:.75;transition:.18s}
.navitem.active{color:var(--gold-soft)}
.navitem.active .ni{filter:none;opacity:1;transform:translateY(-1px)}
.navitem:active{background:rgba(217,177,90,.08)}
.head{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:14px;
  padding-bottom:22px;border-bottom:1px solid var(--line)}
.brand .e{letter-spacing:.4em;text-transform:uppercase;font-size:10px;color:var(--gold);font-weight:500}
.brand h1{font-family:'Playfair Display',serif;font-size:30px;font-weight:700;margin-top:3px;
  background:linear-gradient(120deg,var(--title-hi,#fff),var(--gold-soft) 45%,var(--gold-deep));
  -webkit-background-clip:text;background-clip:text;color:transparent}
.user{display:flex;align-items:center;gap:12px}
.user .hi{font-size:13px;color:var(--muted);font-weight:300;text-align:right}
.user .hi b{color:var(--text);font-weight:500;display:block;font-size:14px}
.out{font-size:12px;text-decoration:none;color:var(--muted);border:1px solid var(--line);
  border-radius:11px;padding:9px 13px;background:var(--panel);transition:.2s;white-space:nowrap}
.out:hover{border-color:var(--gold);color:var(--text)}
.card{background:var(--panel);border:1px solid var(--line);border-radius:20px;padding:24px;
  backdrop-filter:blur(12px);box-shadow:0 18px 40px -24px rgba(0,0,0,.8);position:relative;overflow:hidden;margin-top:16px}
.card::before{content:'';position:absolute;inset:0 0 auto 0;height:1px;
  background:linear-gradient(90deg,transparent,var(--gold),transparent);opacity:.5}
.ct{font-family:'Playfair Display',serif;font-size:19px;font-weight:600;display:flex;align-items:center;gap:10px;margin-bottom:4px}
.cs{color:var(--muted);font-size:12.5px;font-weight:300;margin-bottom:16px}
.grid2{display:grid;grid-template-columns:1fr 1fr;gap:16px}
input,select{width:100%;font-family:'Prompt';font-size:14.5px;color:var(--text);background:rgba(217,177,90,.06);
  border:1px solid var(--line);border-radius:12px;padding:13px 15px;outline:none;transition:.2s}
input:focus,select:focus{border-color:var(--gold);background:rgba(217,177,90,.10)}
select option{background:var(--opt-bg,#1a150d)}
.row{display:flex;gap:10px}
.row .grow{flex:1}
.btn{font-family:'Prompt';font-weight:500;font-size:14.5px;color:#1a140a;cursor:pointer;
  background:linear-gradient(120deg,#e8cd8f,#d9b15a);border:none;border-radius:12px;padding:13px 22px;
  transition:.2s;white-space:nowrap;box-shadow:0 10px 22px -10px rgba(217,177,90,.6)}
.btn:hover{transform:translateY(-1px)}
.btn:disabled{opacity:.55;cursor:wait;transform:none}
.btn.block{width:100%}
.btn.ghost{background:transparent;color:var(--text);border:1px solid var(--line);box-shadow:none}
.btn.ghost:hover{border-color:var(--gold)}
.mt{margin-top:12px}
.hintline{color:var(--muted);font-size:11.5px;font-weight:300;margin-top:10px;opacity:.85}
.hero{background:linear-gradient(150deg,rgba(217,177,90,.14),rgba(168,132,47,.05));border-color:rgba(217,177,90,.3)}
.hero .big{font-family:'Playfair Display',serif;font-size:23px;margin-bottom:14px}
.result{margin-top:16px;padding:16px 18px;border-radius:14px;background:rgba(217,177,90,.07);
  border:1px solid var(--line);display:none}
.result.show{display:block;animation:fade .3s ease}
@keyframes fade{from{opacity:0;transform:translateY(6px)}to{opacity:1;transform:none}}
/* โมดัลชำระเงิน */
.modal{position:fixed;inset:0;z-index:60;display:none;align-items:center;justify-content:center;
  background:rgba(0,0,0,.6);backdrop-filter:blur(4px);padding:20px}
.modal.show{display:flex;animation:fade .2s ease}
.modalbox{width:100%;max-width:340px;background:linear-gradient(160deg,#1a140c,#15110a);
  border:1px solid var(--line);border-radius:22px;padding:26px 24px;text-align:center;
  box-shadow:0 30px 70px -20px rgba(0,0,0,.9)}
.pay-h{font-family:'Playfair Display',serif;font-size:19px;color:var(--gold-soft)}
.pay-amt{font-family:'Playfair Display',serif;font-size:40px;color:var(--text);margin:6px 0 16px}
.pay-amt::after{content:' บาท';font-family:'Prompt';font-size:15px;color:var(--muted)}
.pay-qr{background:#fff;border-radius:14px;padding:12px;display:inline-block;line-height:0}
.pay-qr img{width:200px;height:200px;image-rendering:pixelated}
.pay-note{color:var(--muted);font-size:12px;font-weight:300;margin:10px 0;line-height:1.6}
.pay-ref{font-size:13px;color:var(--text);margin-top:6px}
.pay-contact{margin-top:14px;padding-top:14px;border-top:1px solid var(--line);
  color:var(--gold-soft);font-size:12.5px;line-height:1.6}
.ob-ico{font-size:46px}
.ob-h{font-family:'Playfair Display',serif;font-size:22px;color:var(--gold-soft);margin-top:6px}
.ob-sub{color:var(--muted);font-size:13px;font-weight:300;margin:8px 0 16px}
.ob-list{text-align:left;display:flex;flex-direction:column;gap:11px}
.ob-item{display:flex;gap:11px;align-items:flex-start;font-size:13px;line-height:1.5}
.ob-item span{font-size:20px;flex-shrink:0}
.ob-item b{color:var(--text);font-weight:500}
.pick{font-family:'Playfair Display',serif;font-size:26px;color:var(--gold-soft);text-align:center;padding:8px 0}
.pick small{display:block;font-family:'Prompt';font-size:13px;color:var(--muted);margin-top:4px}
.nearme{display:flex;align-items:center;gap:8px;justify-content:center;margin-top:12px;
  color:var(--muted);font-size:13px;font-weight:300;cursor:pointer}
.nearme input{width:16px;height:16px;accent-color:var(--gold)}
/* เลือกประเภทที่จะสุ่ม (อาหารหลัก/ของหวาน/น้ำ/ของว่าง) */
.ftpills{display:grid;grid-template-columns:repeat(4,1fr);gap:9px;margin:18px 0 16px}
.ftpill{font-family:'Prompt';font-size:12.5px;font-weight:400;color:var(--muted);cursor:pointer;
  background:rgba(255,255,255,.04);border:1px solid var(--line);border-radius:12px;padding:12px 6px;transition:.15s;white-space:nowrap}
.ftpill:hover{border-color:var(--gold)}
.ftpill.on{background:linear-gradient(120deg,#e8cd8f,#d9b15a);color:#1a140a;border-color:transparent;font-weight:500}
/* เลือกหมวดก่อนสุ่ม */
.catpick{margin:0 0 16px}
.cattoggle{width:100%;text-align:left;background:rgba(217,177,90,.06);border:1px solid var(--line);border-radius:12px;
  padding:11px 14px;color:var(--text);font-family:'Prompt';font-size:13.5px;cursor:pointer;display:flex;align-items:center;gap:6px}
.cattoggle #catSum{color:var(--gold-soft);font-weight:500}
.cattoggle .arw{margin-left:auto;transition:.25s;color:var(--muted)}
.cattoggle.open .arw{transform:rotate(180deg)}
.catwrap{display:none;margin-top:10px;padding:12px;background:rgba(0,0,0,.15);border:1px solid var(--line);border-radius:12px}
.catwrap.open{display:block}
.chips{display:flex;flex-wrap:wrap;gap:8px}
.chips .chip{font-family:'Prompt';font-size:12.5px;color:var(--muted);background:rgba(255,255,255,.04);
  border:1px solid var(--line);border-radius:20px;padding:7px 13px;cursor:pointer;transition:.15s;white-space:nowrap}
.chips .chip small{opacity:.6}
.chips .chip.on{background:linear-gradient(120deg,#e8cd8f,#d9b15a);color:#1a140a;border-color:transparent;font-weight:500}
.chips .chip.on small{opacity:.75}
.reset{margin-top:12px;background:none;border:none;color:var(--muted);font-family:'Prompt';font-size:12.5px;cursor:pointer;text-decoration:underline}
.reset:hover{color:var(--gold-soft)}
.restos{margin-top:14px;padding-top:14px;border-top:1px solid var(--line)}
.rtitle{font-family:'Playfair Display',serif;color:var(--gold-soft);font-size:15px;margin-bottom:8px}
.resto{display:flex;align-items:center;gap:11px;padding:11px 12px;margin-bottom:8px;text-decoration:none;
  background:rgba(217,177,90,.06);border:1px solid var(--line);border-radius:12px;transition:.2s}
.resto:hover{border-color:var(--gold)}
.resto .rmedal{font-size:18px;width:24px;text-align:center}
.resto .rinfo{flex:1;min-width:0}
.resto .rinfo b{color:var(--text);font-weight:500;font-size:14.5px;display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.resto .rinfo small{color:var(--muted);font-size:12px}
.resto .rgo{font-size:16px;opacity:.7;text-decoration:none}
.resto .rlog{font-family:'Prompt';font-size:11.5px;font-weight:500;color:#1a140a;cursor:pointer;white-space:nowrap;
  background:linear-gradient(120deg,#e8cd8f,#d9b15a);border:none;border-radius:9px;padding:7px 10px;transition:.2s}
.resto .rlog:hover{transform:translateY(-1px)}
.resto .rlog:disabled{background:rgba(127,176,105,.2);color:var(--ok-tx,#a8d196);cursor:default;transform:none}
.recipe{white-space:pre-wrap;line-height:1.75;font-size:14.5px}
.statgrid{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-bottom:6px}
.stat{background:rgba(217,177,90,.06);border:1px solid var(--line);border-radius:14px;padding:16px;text-align:center}
.stat .n{font-family:'Playfair Display',serif;font-size:30px;color:var(--gold-soft)}
.stat .l{color:var(--muted);font-size:12px;font-weight:300;margin-top:2px}
.rank{display:flex;align-items:center;gap:12px;padding:11px 0;border-bottom:1px solid rgba(217,177,90,.09)}
.rank:last-child{border-bottom:none}
.rank .m{font-size:18px;width:26px;text-align:center}
.rank .nm{flex:1}.rank .bar{height:7px;border-radius:6px;background:linear-gradient(90deg,var(--gold-deep),var(--gold-soft));min-width:8px}
.rank .c{color:var(--muted);font-size:12.5px;width:52px;text-align:right}
.muted{color:var(--muted);font-size:13px;font-weight:300;text-align:center;padding:14px}
.file{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.filelbl{flex:1;min-width:160px;cursor:pointer;border:1px dashed var(--line);border-radius:12px;padding:13px 15px;
  color:var(--muted);font-size:14px;text-align:center;transition:.2s}
.filelbl:hover{border-color:var(--gold);color:var(--text)}
.check{display:flex;align-items:center;gap:8px;color:var(--muted);font-size:13px;margin-top:10px;cursor:pointer}
.toast{position:fixed;left:50%;bottom:26px;transform:translateX(-50%) translateY(20px);opacity:0;
  background:linear-gradient(120deg,#1f1810,#2a2013);border:1px solid var(--gold);color:var(--text);
  padding:13px 22px;border-radius:14px;font-size:14px;box-shadow:0 16px 40px -16px rgba(0,0,0,.9);
  transition:.3s;z-index:50;pointer-events:none;max-width:90%}
.toast.show{opacity:1;transform:translateX(-50%) translateY(0)}
.spin{display:inline-block;width:15px;height:15px;border:2px solid rgba(26,20,10,.3);border-top-color:#1a140a;
  border-radius:50%;animation:sp .7s linear infinite;vertical-align:-2px;margin-right:6px}
@keyframes sp{to{transform:rotate(360deg)}}
/* บัญชี & แพ็กเกจ */
.acct-head{display:flex;align-items:center;gap:13px;padding-bottom:14px;border-bottom:1px solid var(--line)}
.acct-av{width:48px;height:48px;border-radius:14px;display:grid;place-items:center;font-size:22px;font-weight:600;color:#1a140a;
  background:linear-gradient(135deg,#e8cd8f,#d9b15a);text-transform:uppercase}
.planbadge2{font-size:12px;padding:5px 12px;border-radius:20px;font-weight:600;white-space:nowrap}
.planbadge2.pro{background:linear-gradient(120deg,#e8cd8f,#d9b15a);color:#1a140a}
.planbadge2.free{background:rgba(169,155,128,.15);color:var(--muted);border:1px solid var(--line)}
.acct-exp{color:var(--gold-soft);font-size:12.5px;margin-top:12px;background:rgba(217,177,90,.08);
  border:1px solid var(--line);border-radius:10px;padding:9px 13px}
.acct-exp.warn{color:var(--warn-tx,#e8a583);background:rgba(217,133,85,.12);border-color:rgba(217,133,85,.4);
  display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap}
.renewbtn{font-family:'Prompt';font-size:12px;font-weight:500;color:#1a140a;cursor:pointer;
  background:linear-gradient(120deg,#e8cd8f,#d9b15a);border:none;border-radius:8px;padding:6px 12px}
.acct-sec{font-family:'Playfair Display',serif;font-size:15px;color:var(--gold-soft);margin:18px 0 12px}
.urow{margin-bottom:13px}
.ul{display:flex;justify-content:space-between;font-size:13.5px;margin-bottom:6px}
.ul span:last-child{color:var(--muted)}
.ubar{height:7px;border-radius:6px;background:rgba(217,177,90,.12);overflow:hidden}
.ubar div{height:100%;border-radius:6px;background:linear-gradient(90deg,var(--gold-deep),var(--gold-soft))}
.uunl{font-size:12px;color:var(--green)}
/* ธีมสว่าง: พื้นผิวที่ hardcode สีเข้ม ต้องปรับให้ตัวอักษร (ที่เป็น var) อ่านออก */
:root[data-theme="light"] .bottomnav{background:rgba(255,255,255,.9)}
:root[data-theme="light"] .modalbox{background:linear-gradient(160deg,#ffffff,#f4ecdc)}
:root[data-theme="light"] .toast{background:linear-gradient(120deg,#fffdf7,#f1e7d2);color:var(--text)}
:root[data-theme="light"] .navitem:active{background:rgba(168,132,47,.12)}
@media(max-width:680px){.grid2{grid-template-columns:1fr}.statgrid{grid-template-columns:1fr 1fr 1fr}.brand h1{font-size:25px}}
</style>
</head>
<body>
<div class="wrap">

  <header class="head">
    <div class="brand">
      <div class="e">Personal Food Assistant</div>
      <h1>WhatEat</h1>
    </div>
    <div class="user">
      <button type="button" data-theme-toggle aria-label="สลับธีม" title="สลับธีม" style="cursor:pointer;font-family:inherit;font-size:15px;line-height:1;color:var(--text);background:var(--panel);border:1px solid var(--line);border-radius:12px;padding:9px 12px;backdrop-filter:blur(8px);transition:.2s">☀️</button>
      <div class="hi">สวัสดี<br><b><?= $e($me['name']) ?></b></div>
    </div>
  </header>

  <!-- ============ TAB: หน้าหลัก ============ -->
  <div class="tab active" id="tab-home">

  <!-- HERO: สุ่มเมนู -->
  <section class="card hero">
    <div class="ct">🎲 มื้อนี้กินอะไรดี?</div>
    <div class="cs">ให้ระบบช่วยคิด — เลี่ยงเมนูที่เพิ่งกิน ผสมเมนูโปรดให้อัตโนมัติ</div>

    <div class="ftpills" id="ftPills">
      <button class="ftpill on" type="button" data-ft="main">🍚 อาหารหลัก</button>
      <button class="ftpill" type="button" data-ft="dessert">🍰 ของหวาน</button>
      <button class="ftpill" type="button" data-ft="drink">🥤 เครื่องดื่ม</button>
      <button class="ftpill" type="button" data-ft="snack">🍢 ของว่าง</button>
    </div>

    <div class="catpick" id="catpick">
      <button class="cattoggle" id="catToggle" type="button">🎯 สุ่มจากหมวด: <span id="catSum">ทุกหมวด</span><span class="arw">▾</span></button>
      <div class="catwrap" id="catWrap">
        <div class="chips" id="catChips"><span class="muted" style="font-size:12px">กำลังโหลด...</span></div>
        <button class="reset" id="catReset" type="button">↺ รีเซ็ต — สุ่มทุกหมวด</button>
      </div>
    </div>

    <button class="btn block" id="bRandom" style="font-size:16px;padding:15px">🎲 สุ่มเมนูให้หน่อย</button>
    <label class="nearme"><input type="checkbox" id="nearMe"> 📍 แนะนำร้านใกล้ฉันด้วย</label>
    <div class="result" id="rRandom"></div>
  </section>

  <div class="grid2">
    <!-- บันทึกการกิน -->
    <?php if (feature_on('meal_log')): ?>
    <section class="card">
      <div class="ct">📝 บันทึกการกิน</div>
      <div class="cs">วันนี้กินอะไรไป? พิมพ์ชื่อเมนูได้เลย</div>
      <input type="text" id="logName" placeholder="เช่น ข้าวกะเพราไก่ไข่ดาว">
      <div class="row mt">
        <select id="logType" class="grow" title="ประเภทของเมนู">
          <option value="main">🍚 อาหารหลัก</option>
          <option value="drink">🥤 น้ำ/เครื่องดื่ม</option>
          <option value="dessert">🍰 ของหวาน</option>
          <option value="snack">🍪 ของว่าง</option>
          <option value="other">🍽️ อื่นๆ</option>
        </select>
        <select id="logMeal" class="grow">
          <option value="">⏱️ เดาจากเวลาให้</option>
          <option value="breakfast">🌅 มื้อเช้า</option>
          <option value="lunch">☀️ มื้อกลางวัน</option>
          <option value="dinner">🌙 มื้อเย็น</option>
          <option value="snack">🍪 มื้อว่าง</option>
        </select>
        <button class="btn" id="bLog">บันทึก</button>
      </div>
      <div class="hintline">💡 เลือก "อาหารหลัก" เฉพาะมื้อที่อยากให้ระบบนำไปสุ่มแนะนำ</div>
    </section>
    <?php endif; ?>

    <!-- ส่งรูป -->
    <?php if (feature_on('image')): ?>
    <section class="card">
      <div class="ct">📸 ส่งรูปอาหาร</div>
      <div class="cs">ถ่าย/เลือกรูป ให้ AI แกะชื่อเมนูให้</div>
      <div class="file">
        <label class="filelbl" id="fileLbl">📷 เลือกรูปภาพ...
          <input type="file" id="photo" accept="image/*" hidden>
        </label>
        <button class="btn" id="bImage">วิเคราะห์</button>
      </div>
      <label class="check"><input type="checkbox" id="imgAutoLog" checked style="width:auto"> บันทึกลงประวัติให้เลยถ้าแกะชื่อได้</label>
      <div class="result" id="rImage"></div>
    </section>
    <?php endif; ?>
  </div>

  <!-- ขอสูตร -->
  <?php if (feature_on('chef')): ?>
  <section class="card">
    <div class="ct">👨‍🍳 เชฟส่วนตัว — ขอสูตรอาหาร</div>
    <div class="cs">อยากทำเมนูไหน? เชฟ AI จะบอกวัตถุดิบ วิธีทำ และเคล็ดลับให้</div>
    <div class="row">
      <input class="grow" type="text" id="chefName" placeholder="เช่น ต้มยำกุ้งน้ำข้น">
      <button class="btn" id="bChef">ขอสูตร</button>
    </div>
    <div class="result" id="rChef"></div>
  </section>
  <?php endif; ?>

  </div><!-- /tab-home -->

  <!-- ============ TAB: สถิติ ============ -->
  <div class="tab" id="tab-stats">
  <section class="card">
    <div class="ct" style="justify-content:space-between">
      <span style="display:flex;align-items:center;gap:10px">📊 สถิติการกินของฉัน</span>
      <select id="statDays" style="width:auto;font-size:13px;padding:8px 12px">
        <option value="7">7 วัน</option>
        <option value="30" selected>30 วัน</option>
        <option value="90">90 วัน</option>
      </select>
    </div>
    <div class="cs">สรุปพฤติกรรมการกินของคุณ</div>
    <div id="statBody"><div class="muted">กำลังโหลด...</div></div>
  </section>
  </div><!-- /tab-stats -->

  <!-- ============ TAB: บัญชี & แพ็กเกจ ============ -->
  <div class="tab" id="tab-account">
    <section class="card" id="accountCard"><div class="muted">กำลังโหลด...</div></section>
  </div>

</div><!-- /wrap -->

<!-- แถบเมนูล่าง -->
<nav class="bottomnav">
  <button class="navitem active" data-tab="home"><span class="ni">🍽️</span>หน้าหลัก</button>
  <a class="navitem" href="history.php"><span class="ni">📜</span>ประวัติ</a>
  <button class="navitem" data-tab="stats"><span class="ni">📊</span>สถิติ</button>
  <button class="navitem" data-tab="account"><span class="ni">👤</span>บัญชี</button>
</nav>

<!-- โมดัลชำระเงิน -->
<div class="modal" id="payModal"><div class="modalbox" id="payBox"></div></div>

<!-- ต้อนรับครั้งแรก -->
<div class="modal" id="obModal"><div class="modalbox">
  <div class="ob-ico">🍽️</div>
  <div class="ob-h">ยินดีต้อนรับสู่ WhatEat!</div>
  <div class="ob-sub">ผู้ช่วยอาหารส่วนตัวของคุณ — แตะแถบล่างเพื่อสลับ:</div>
  <div class="ob-list">
    <div class="ob-item"><span>🍽️</span><div><b>หน้าหลัก</b> — สุ่มเมนู · บันทึกการกิน · ส่งรูป · ขอสูตร</div></div>
    <div class="ob-item"><span>📜</span><div><b>ประวัติ</b> — ดู/แก้/ลบ มื้อที่บันทึก</div></div>
    <div class="ob-item"><span>📊</span><div><b>สถิติ</b> — เมนูฮิต พฤติกรรมการกิน</div></div>
    <div class="ob-item"><span>👤</span><div><b>บัญชี</b> — แพ็กเกจ โควต้า อัปเกรด Pro</div></div>
  </div>
  <button class="btn block" id="obStart" style="margin-top:18px">เริ่มใช้งานเลย 🚀</button>
</div></div>

<div class="toast" id="toast"></div>

<script>
const $ = s => document.querySelector(s);
const toast = (msg) => { const t=$('#toast'); t.textContent=msg; t.classList.add('show'); clearTimeout(t._t); t._t=setTimeout(()=>t.classList.remove('show'),2600); };
const esc = s => String(s).replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));

const CSRF = <?= json_encode(csrf_token()) ?>;
const FEAT = <?= json_encode(['meal_log'=>feature_on('meal_log'),'image'=>feature_on('image'),'chef'=>feature_on('chef')]) ?>;
async function call(doName, body, isForm=false){
  const opt = { method:'POST', headers:{'X-CSRF-Token':CSRF} };
  if (isForm) opt.body = body;
  else { opt.headers['Content-Type']='application/json'; opt.body=JSON.stringify(body||{}); }
  const r = await fetch('actions.php?do='+doName, opt);
  const j = await r.json();
  if (!j.ok) throw new Error(j.error || 'ผิดพลาด');
  return j;
}
function busy(btn, on, label){ btn.disabled=on; if(on){btn.dataset.t=btn.innerHTML;btn.innerHTML='<span class="spin"></span>'+(label||'');}else if(btn.dataset.t){btn.innerHTML=btn.dataset.t;} }

// ขอตำแหน่งจากเบราว์เซอร์ (คืน null ถ้าไม่ยอม/ไม่รองรับ)
function getLocation(){
  return new Promise(resolve=>{
    // เบราว์เซอร์อนุญาต geolocation เฉพาะ HTTPS หรือ localhost เท่านั้น
    if(!window.isSecureContext){
      toast('📍 การระบุตำแหน่งต้องเปิดผ่าน HTTPS — ตอนนี้ใช้ตำแหน่งล่าสุดที่เคยบันทึกแทน (ดู HANDOFF.md วิธีเปิด HTTPS)');
      resolve(null); return;
    }
    if(!navigator.geolocation){ toast('เบราว์เซอร์นี้ไม่รองรับการระบุตำแหน่ง'); resolve(null); return; }
    navigator.geolocation.getCurrentPosition(
      p=>resolve({lat:p.coords.latitude, lng:p.coords.longitude}),
      err=>{ toast(err.code===1?'📍 คุณปฏิเสธการเข้าถึงตำแหน่ง — เปิดสิทธิ์ในตั้งค่าเบราว์เซอร์':'📍 หาตำแหน่งไม่ได้ ลองใหม่อีกครั้ง'); resolve(null); },
      {enableHighAccuracy:true, timeout:8000, maximumAge:60000}
    );
  });
}

// ---- สุ่มเมนู (+ ร้านใกล้ฉัน) ----
// ---- เลือกหมวดก่อนสุ่ม (คงค่าไว้จนกด รีเซ็ต) ----
let selectedCats = new Set();
// จำค่าที่ผู้ใช้เลือกไว้ ข้ามการรีเฟรช (Phase 4)
const LS_FT='whateat_ft', LS_CATS='whateat_cats';
const saveCats=()=>localStorage.setItem(LS_CATS, JSON.stringify([...selectedCats]));
async function loadCats(){
  try{
    const j = await call('categories', {});
    const box = $('#catChips');
    box.innerHTML = j.data.map(c=>`<button class="chip" type="button" data-cat="${esc(c.category)}">${esc(c.category)} <small>${c.c}</small></button>`).join('');
    box.querySelectorAll('.chip').forEach(ch=> ch.addEventListener('click', ()=>{
      const c = ch.dataset.cat;
      if(selectedCats.has(c)){ selectedCats.delete(c); ch.classList.remove('on'); }
      else { selectedCats.add(c); ch.classList.add('on'); }
      updateCatSum(); saveCats();
    }));
    // คืนค่าหมวดที่เคยเลือกไว้ (เฉพาะตอนสุ่มจาก "อาหารหลัก")
    if(selectedFoodType==='main'){
      (JSON.parse(localStorage.getItem(LS_CATS)||'[]')).forEach(c=>{
        const sel='.chip[data-cat="'+((window.CSS&&CSS.escape)?CSS.escape(c):c)+'"]';
        const ch=box.querySelector(sel);
        if(ch){ selectedCats.add(c); ch.classList.add('on'); }
      });
      updateCatSum();
    }
  }catch(e){ $('#catChips').innerHTML='<span class="muted" style="font-size:12px">โหลดหมวดไม่ได้</span>'; }
}
function updateCatSum(){
  const n=selectedCats.size;
  $('#catSum').textContent = n===0 ? 'ทุกหมวด' : (n<=2 ? [...selectedCats].join(', ') : n+' หมวด');
}
$('#catToggle').addEventListener('click', ()=>{ $('#catToggle').classList.toggle('open'); $('#catWrap').classList.toggle('open'); });
$('#catReset').addEventListener('click', ()=>{
  selectedCats.clear(); $('#catChips').querySelectorAll('.chip').forEach(c=>c.classList.remove('on'));
  updateCatSum(); saveCats(); toast('↺ รีเซ็ต — สุ่มจากทุกหมวดแล้ว');
});
loadCats();

// ---- เลือกประเภทที่จะสุ่ม (แยกจากอาหารหลัก) ----
let selectedFoodType = 'main';
document.querySelectorAll('.ftpill').forEach(p=> p.addEventListener('click', ()=>{
  document.querySelectorAll('.ftpill').forEach(x=>x.classList.remove('on'));
  p.classList.add('on'); selectedFoodType = p.dataset.ft;
  localStorage.setItem(LS_FT, selectedFoodType);
  // ตัวเลือกหมวดใช้เฉพาะ "อาหารหลัก" — ประเภทอื่นซ่อนไว้
  const cp=$('#catpick');
  if(selectedFoodType==='main'){ cp.style.display='block'; }
  else {
    cp.style.display='none'; selectedCats.clear(); saveCats();
    $('#catChips').querySelectorAll('.chip').forEach(c=>c.classList.remove('on')); updateCatSum();
    $('#catToggle').classList.remove('open'); $('#catWrap').classList.remove('open');
  }
}));
// คืนค่าประเภทที่เคยเลือกไว้ ข้ามการรีเฟรช
const _savedFt=localStorage.getItem(LS_FT);
if(_savedFt && _savedFt!=='main'){ const _el=document.querySelector('.ftpill[data-ft="'+_savedFt+'"]'); if(_el) _el.click(); }

$('#bRandom').addEventListener('click', async () => {
  const b=$('#bRandom'); busy(b,true,'กำลังสุ่ม');
  try{
    const payload={count:1, food_type:selectedFoodType};
    if(selectedFoodType==='main' && selectedCats.size) payload.categories=[...selectedCats];
    if($('#nearMe').checked){ const loc=await getLocation(); if(loc){ payload.lat=loc.lat; payload.lng=loc.lng; } }
    const j = await call('random', payload);
    const r=$('#rRandom');
    if(!j.data.length){ r.innerHTML='<div class="muted">ยังไม่มีเมนูในคลังให้สุ่ม ลองบันทึกเมนูที่กินสัก 2–3 อย่างก่อนนะ</div>'; r.classList.add('show'); return; }
    const m=j.data[0];
    const medals=['🥇','🥈','🥉'];
    let resto='';
    if(j.restaurants && j.restaurants.length){
      resto='<div class="restos"><div class="rtitle">🏆 ร้านแนะนำใกล้คุณ</div>'+
        j.restaurants.map((x,i)=>`<div class="resto">
          <span class="rmedal">${medals[i]||'•'}</span>
          <span class="rinfo"><b>${esc(x.name)}</b><small>⭐${Number(x.rating).toFixed(1)} · ${Number(x.reviews).toLocaleString()} รีวิว · ${x.distance_km} กม.</small></span>
          <a class="rgo" href="${esc(x.maps_url)}" target="_blank" rel="noopener" title="ดูแผนที่" aria-label="ดูแผนที่ร้าน ${esc(x.name)}">🗺️</a>
          <button class="rlog" data-menu="${esc(m.name)}" data-resto="${esc(x.name)}" onclick="logAt(this)" title="บันทึกว่ากินที่ร้านนี้">✓ กินที่นี่</button>
        </div>`).join('')+
        (j.grab_url?`<a class="btn ghost block" href="${esc(j.grab_url)}" target="_blank" rel="noopener" style="margin-top:8px">🛵 สั่งผ่าน GrabFood</a>`:'')+'</div>';
    } else if(j.grab_url){
      resto=`<a class="btn ghost block" href="${esc(j.grab_url)}" target="_blank" rel="noopener" style="margin-top:10px">🛵 หา “${esc(m.name)}” บน GrabFood</a>`;
    }
    if(j.places_quota && j.places_quota.ok===false){
      resto='<div class="muted" style="margin-top:8px;font-size:12px">📍 เกินโควต้าแนะนำร้านวันนี้ ('+j.places_quota.limit+'/วัน) — อัปเกรด Pro เพื่อไม่จำกัด</div>'+resto;
    }
    r.innerHTML=`<div class="pick">🍽️ ${esc(m.name)}<small>${m.category?esc(m.category)+' · ':''}เคยกิน ${m.eaten} ครั้ง</small></div>
      ${FEAT.chef?`<button class="btn ghost block" onclick="document.getElementById('chefName').value='${esc(m.name)}';document.getElementById('bChef').click();window.scrollTo({top:document.getElementById('bChef').getBoundingClientRect().top+scrollY-200,behavior:'smooth'})">👨‍🍳 ขอสูตรเมนูนี้</button>`:''}
      <button class="btn ghost block" style="margin-top:8px" onclick="getCalorie('${esc(m.name)}',this)">🔥 แคลอรี่โดยประมาณ</button>
      <button class="btn ghost block" style="margin-top:8px" onclick="shareText('WhatEat','🍽️ มื้อนี้ลอง “${esc(m.name)}” ดูไหม — สุ่มโดย WhatEat')">🔗 แชร์เมนูนี้</button>${resto}`;
    r.classList.add('show');
  }catch(e){ toast('⚠️ '+e.message); } finally{ busy(b,false); }
});

// บันทึกว่า "กินที่ร้านนี้" จากการ์ดร้านแนะนำ
async function logAt(el){
  try{
    await call('log', {menu_name:el.dataset.menu, restaurant_name:el.dataset.resto});
    toast(`✅ บันทึกแล้ว: ${el.dataset.menu} @ ${el.dataset.resto}`);
    el.textContent='✓ บันทึกแล้ว'; el.disabled=true;
    loadStats();
  }catch(e){ toast('⚠️ '+e.message); }
}

// ---- บันทึกการกิน ----
$('#bLog').addEventListener('click', async () => {
  const name=$('#logName').value.trim(); if(!name){ toast('กรอกชื่อเมนูก่อนนะ'); return; }
  const b=$('#bLog'); busy(b,true);
  try{
    const j = await call('log', {menu_name:name, meal_type:$('#logMeal').value||null, food_type:$('#logType').value});
    toast('✅ '+j.reply); $('#logName').value=''; loadStats();
  }catch(e){ toast('⚠️ '+e.message); } finally{ busy(b,false); }
});
$('#logName').addEventListener('keydown', e=>{ if(e.key==='Enter') $('#bLog').click(); });

// ---- ส่งรูป ----
$('#photo').addEventListener('change', e=>{ const f=e.target.files[0]; $('#fileLbl').firstChild.textContent = f?('📷 '+f.name):'📷 เลือกรูปภาพ...'; });
$('#bImage').addEventListener('click', async () => {
  const f=$('#photo').files[0]; if(!f){ toast('เลือกรูปก่อนนะ'); return; }
  const b=$('#bImage'); busy(b,true,'วิเคราะห์');
  try{
    const fd=new FormData(); fd.append('photo',f); fd.append('auto_log', $('#imgAutoLog').checked?'1':'');
    const j = await call('image', fd, true);
    const r=$('#rImage'); const m=j.data.menu_name;
    if(m==='ไม่ทราบเมนู'){ r.innerHTML='<div class="muted">🤔 ยังไม่แน่ใจว่าเป็นเมนูอะไร ลองพิมพ์ชื่อเองได้</div>'; }
    else{ r.innerHTML=`<div class="pick">📸 ${esc(m)}<small>${j.data.logged?'✅ บันทึกลงประวัติแล้ว':'กดบันทึกเองได้ที่ช่องบันทึกการกิน'}</small></div>`; if(j.data.logged) loadStats(); }
    r.classList.add('show');
  }catch(e){ toast('⚠️ '+e.message); } finally{ busy(b,false); }
});

// ---- ขอสูตร ----
$('#bChef').addEventListener('click', async () => {
  const name=$('#chefName').value.trim(); if(!name){ toast('กรอกชื่อเมนูก่อนนะ'); return; }
  const b=$('#bChef'); busy(b,true,'เชฟกำลังคิด');
  const r=$('#rChef'); r.classList.add('show'); r.innerHTML='<div class="muted">👨‍🍳 เชฟกำลังเตรียมสูตร...</div>';
  try{
    const j = await call('chef', {menu_name:name});
    r.innerHTML='<div class="recipe">'+esc(j.data.recipe)+'</div>'+
      `<button class="btn ghost block" style="margin-top:10px" onclick="shareText('สูตร${esc(name)}', document.querySelector('#rChef .recipe').textContent)">🔗 แชร์สูตรนี้</button>`;
  }catch(e){ r.innerHTML='<div class="muted">⚠️ '+esc(e.message)+'<br>(โหมดเชฟต้องตั้งค่า Gemini API key ในหน้าตั้งค่าแอดมินก่อน)</div>'; } finally{ busy(b,false); }
});
$('#chefName').addEventListener('keydown', e=>{ if(e.key==='Enter') $('#bChef').click(); });

// ประเมินแคลอรี่ของเมนู (AI)
async function getCalorie(name, btn){
  busy(btn,true,'กำลังคำนวณ');
  try{
    const j=await call('calorie',{menu_name:name});
    const d=document.createElement('div'); d.className='recipe'; d.style.marginTop='8px';
    d.textContent='🔥 '+j.data.calorie; btn.after(d); btn.remove();
  }catch(e){ toast('⚠️ '+e.message); if(btn) busy(btn,false); }
}

// แชร์ (Web Share API → คัดลอก secure → execCommand HTTP → กดค้างเอง)
async function shareText(title, text){
  // 1) Web Share API (ต้อง HTTPS)
  if(navigator.share){ try{ await navigator.share({title, text}); return; }catch(e){ if(e.name==='AbortError') return; } }
  // 2) Clipboard API (ต้อง secure context)
  if(navigator.clipboard && window.isSecureContext){
    try{ await navigator.clipboard.writeText(text); toast('📋 คัดลอกแล้ว — วางแชร์ได้เลย'); return; }catch(_){}
  }
  // 3) fallback ที่ใช้ได้บน HTTP: textarea + execCommand
  try{
    const ta=document.createElement('textarea'); ta.value=text;
    ta.style.cssText='position:fixed;top:0;left:0;opacity:0'; document.body.appendChild(ta);
    ta.focus(); ta.select(); ta.setSelectionRange(0, text.length);
    const ok=document.execCommand('copy'); document.body.removeChild(ta);
    toast(ok ? '📋 คัดลอกแล้ว — วางแชร์ได้เลย' : 'กดค้างที่ข้อความเพื่อคัดลอกเอง (อุปกรณ์นี้คัดลอกอัตโนมัติไม่ได้บน HTTP)');
  }catch(_){ toast('แชร์อัตโนมัติไม่ได้บน HTTP — เปิดผ่าน HTTPS หรือกดค้างที่ข้อความเพื่อคัดลอก'); }
}

// ---- สถิติ ----
async function loadStats(){
  const body=$('#statBody');
  try{
    const j = await call('stats', {days: parseInt($('#statDays').value)});
    const s=j.data;
    let html=`<div class="statgrid">
      <div class="stat"><div class="n">${s.total_meals}</div><div class="l">มื้อที่บันทึก</div></div>
      <div class="stat"><div class="n">${s.unique_menus}</div><div class="l">เมนูไม่ซ้ำ</div></div>
      <div class="stat"><div class="n">${s.top_menus[0]?s.top_menus[0].cnt:0}</div><div class="l">เมนูฮิตสุด</div></div>
    </div>`;
    if(s.top_menus.length){
      const max=Number(s.top_menus[0].cnt)||1; const md=['🥇','🥈','🥉','4️⃣','5️⃣'];
      html+='<div style="margin-top:14px">'+s.top_menus.map((m,i)=>`<div class="rank"><div class="m">${md[i]||''}</div>
        <div class="nm">${esc(m.menu_name)}</div><div class="bar" style="width:${Math.max(8,m.cnt/max*110)}px"></div>
        <div class="c">${m.cnt} ครั้ง</div></div>`).join('')+'</div>';
    } else { html+='<div class="muted">ยังไม่มีข้อมูล เริ่มบันทึกมื้อแรกของคุณสิ 🍳</div>'; }
    body.innerHTML=html;
  }catch(e){ body.innerHTML='<div class="muted">⚠️ '+esc(e.message)+'</div>'; }
}
// ---- แท็บล่าง (bottom nav) ----
let accountLoaded=false;
function switchTab(name){
  document.querySelectorAll('.tab').forEach(t=>t.classList.remove('active'));
  document.getElementById('tab-'+name)?.classList.add('active');
  document.querySelectorAll('.navitem[data-tab]').forEach(b=>b.classList.toggle('active', b.dataset.tab===name));
  window.scrollTo({top:0,behavior:'smooth'});
  if(name==='account' && !accountLoaded) loadAccount();
}
document.querySelectorAll('.navitem[data-tab]').forEach(b=> b.addEventListener('click',()=>switchTab(b.dataset.tab)));

// ---- บัญชี & แพ็กเกจ ----
async function loadAccount(){
  accountLoaded=true;
  const c=$('#accountCard');
  try{
    const j=await call('account',{}); const d=j.data;
    const isPro=d.plan.code!=='free';
    const exp=d.expires_at? new Date(d.expires_at.replace(' ','T')).toLocaleDateString('th-TH',{day:'numeric',month:'short',year:'numeric'}):null;
    const usage=d.usage.map(u=>{
      const pct=u.limit?Math.min(100,Math.round(u.used/u.limit*100)):0;
      return `<div class="urow"><div class="ul"><span>${esc(u.label)}</span><span>${u.used}${u.limit!==null?' / '+u.limit:''}</span></div>
        ${u.limit!==null?`<div class="ubar"><div style="width:${pct}%"></div></div>`:'<div class="uunl">♾️ ไม่จำกัด</div>'}</div>`;
    }).join('');
    let upg='';
    if(!isPro){ const pro=d.plans.find(p=>p.code==='pro'); if(pro) upg=`<button class="btn block" id="bUpgrade" style="margin-top:16px">⭐ อัปเกรดเป็น Pro · ${pro.price_month} บาท/เดือน</button>`; }
    // เตือนใกล้หมดอายุ (<= 7 วัน) + ปุ่มต่ออายุ
    let expHtml='';
    if(isPro && d.expires_at){
      const days=Math.ceil((new Date(d.expires_at.replace(' ','T'))-new Date())/86400000);
      expHtml = days<=7
        ? `<div class="acct-exp warn">⚠️ Pro เหลืออีก ${days} วัน (หมด ${exp}) <button class="renewbtn" id="bRenew">ต่ออายุ</button></div>`
        : `<div class="acct-exp">⏳ Pro หมดอายุ ${exp}</div>`;
    }
    c.innerHTML=`
      <div class="acct-head">
        <div class="acct-av">${esc((d.user.name||'U').slice(0,1))}</div>
        <div style="flex:1"><b>${esc(d.user.name)}</b><br><span class="sub">@${esc(d.user.username)}</span></div>
        <span class="planbadge2 ${isPro?'pro':'free'}">${isPro?'⭐ '+esc(d.plan.name):'FREE'}</span>
      </div>
      ${expHtml}
      <div class="acct-sec">การใช้งานวันนี้</div>${usage}${upg}
      <a class="btn ghost block" href="logout.php" style="margin-top:10px">ออกจากระบบ</a>`;
    const startUpgrade=async(btn)=>{ if(btn)btn.disabled=true;
      try{ const r=await call('upgrade',{plan:'pro'}); showPayment(r.data); }
      catch(e){ toast('⚠️ '+e.message); } finally{ if(btn)btn.disabled=false; } };
    const up=$('#bUpgrade'); if(up) up.addEventListener('click',()=>startUpgrade(up));
    const rn=$('#bRenew'); if(rn) rn.addEventListener('click',()=>startUpgrade(rn));
  }catch(e){ c.innerHTML='<div class="muted">⚠️ '+esc(e.message)+'</div>'; }
}

// แสดง QR PromptPay (fallback เป็นข้อความ payload ถ้าโหลด lib ไม่ได้)
function renderQR(text, el){
  el.innerHTML='';
  if(typeof qrcode==='undefined'){ el.innerHTML='<div style="font-size:10px;word-break:break-all;color:#333">'+esc(text)+'</div>'; return; }
  const qr=qrcode(0,'M'); qr.addData(text); qr.make();
  el.innerHTML=qr.createImgTag(5,8);
}
function showPayment(data){
  const pay=data.payment, sid=data.subscription_id, box=$('#payBox');
  box.innerHTML=`
    <div class="pay-h">⭐ อัปเกรดเป็น Pro</div>
    <div class="pay-amt">${pay.amount}</div>
    ${pay.promptpay?`<div class="pay-qr" id="payQR"></div><div class="pay-note">สแกนด้วยแอปธนาคารเพื่อจ่าย PromptPay<br>(${esc(pay.payee_name)})</div>`
      :`<div class="pay-note">💳 ติดต่อแอดมินด้านล่างเพื่อชำระเงิน</div>`}
    <div class="pay-ref">อ้างอิง: <b>${esc(pay.ref)}</b></div>
    <button class="btn block" id="payNotify" style="margin-top:16px">✓ แจ้งว่าชำระแล้ว</button>
    ${pay.admin_contact?`<div class="pay-contact">💬 ชำระช่องทางอื่น?<br>${esc(pay.admin_contact)}</div>`:''}
    <button class="btn ghost block" id="payClose" style="margin-top:8px">ปิด</button>`;
  if(pay.promptpay) renderQR(pay.promptpay, $('#payQR'));
  $('#payModal').classList.add('show');
  $('#payClose').onclick=()=>$('#payModal').classList.remove('show');
  $('#payNotify').onclick=async()=>{
    try{ const r=await call('payment_notify',{subscription_id:sid}); toast('✅ '+r.reply);
      $('#payModal').classList.remove('show'); accountLoaded=false; loadAccount(); }
    catch(e){ toast('⚠️ '+e.message); }
  };
}

$('#statDays').addEventListener('change', loadStats);
// เปิดแท็บตาม ?tab= (มาจากหน้าประวัติ)
const _it=new URLSearchParams(location.search).get('tab');
if(_it && document.getElementById('tab-'+_it)) switchTab(_it);
loadStats();
// ต้อนรับครั้งแรก (แสดงครั้งเดียว)
if(!localStorage.getItem('whateat_onboarded')){
  $('#obModal').classList.add('show');
  $('#obStart').onclick=()=>{ $('#obModal').classList.remove('show'); localStorage.setItem('whateat_onboarded','1'); };
}
// ลงทะเบียน Service Worker (PWA — ติดตั้งเป็นแอป + ใช้ออฟไลน์ได้)
if('serviceWorker' in navigator){ window.addEventListener('load',()=>navigator.serviceWorker.register('sw.js').catch(()=>{})); }
</script>
</body>
</html>
