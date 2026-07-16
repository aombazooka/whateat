<?php
/**
 * หน้าแรก – ทางเข้า 2 ฝั่ง: เว็บแอปผู้ใช้ (app/) และหลังบ้านแอดมิน (dashboard/)
 * ถ้า login เว็บอยู่แล้วให้เข้าแอปเลย
 */
require_once __DIR__ . '/app/auth.php';
if (web_user()) { header('Location: app/'); exit; }
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>WhatEat · ผู้ช่วยจัดการอาหารส่วนตัว</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Prompt:wght@300;400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/theme.css">
<script src="assets/theme.js"></script>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Prompt',sans-serif;min-height:100vh;display:grid;place-items:center;color:var(--text);padding:24px;
  background:radial-gradient(1000px 500px at 80% -10%,rgba(217,177,90,.12),transparent 60%),
    radial-gradient(800px 400px at -10% 110%,rgba(168,132,47,.10),transparent 60%),
    linear-gradient(160deg,var(--bg),var(--bg2))}
.hero{text-align:center;max-width:760px;width:100%}
.e{letter-spacing:.45em;text-transform:uppercase;font-size:11px;color:var(--gold);font-weight:500}
h1{font-family:'Playfair Display',serif;font-size:62px;font-weight:700;margin-top:8px;line-height:1;
  background:linear-gradient(120deg,var(--title-hi,#fff),var(--gold-soft) 45%,var(--gold-deep));-webkit-background-clip:text;background-clip:text;color:transparent}
.tag{color:var(--muted);font-weight:300;margin-top:14px;font-size:16px}
.cards{display:grid;grid-template-columns:1fr 1fr;gap:18px;margin-top:42px}
a.card{display:block;text-decoration:none;color:var(--text);background:var(--panel);
  border:1px solid var(--line);border-radius:20px;padding:30px 26px;backdrop-filter:blur(12px);
  transition:.25s;position:relative;overflow:hidden;box-shadow:0 18px 40px -24px rgba(0,0,0,.8)}
a.card::before{content:'';position:absolute;inset:0 0 auto 0;height:1px;background:linear-gradient(90deg,transparent,var(--gold),transparent);opacity:.5}
a.card:hover{transform:translateY(-4px);border-color:var(--gold);box-shadow:0 26px 50px -24px rgba(217,177,90,.4)}
.ico{font-size:42px}
a.card h2{font-family:'Playfair Display',serif;font-size:22px;margin-top:14px;font-weight:600}
a.card p{color:var(--muted);font-size:13.5px;font-weight:300;margin-top:7px;line-height:1.6}
.go{display:inline-block;margin-top:16px;font-size:13px;color:var(--gold-soft);font-weight:500}
.foot{color:var(--hint);font-size:12px;margin-top:36px;font-weight:300}
.themetoggle{position:fixed;top:16px;right:16px;z-index:10;cursor:pointer;font-family:inherit;font-size:16px;line-height:1;
  color:var(--text);background:var(--panel);border:1px solid var(--line);border-radius:12px;padding:9px 12px;backdrop-filter:blur(8px)}
.themetoggle:hover{border-color:var(--gold)}
@media(max-width:620px){.cards{grid-template-columns:1fr}h1{font-size:46px}}
</style>
</head>
<body>
  <button type="button" class="themetoggle" data-theme-toggle aria-label="สลับธีม" title="สลับธีม">☀️</button>
  <div class="hero">
    <div class="e">Personal Food Assistant</div>
    <h1>WhatEat</h1>
    <p class="tag">มื้อนี้กินอะไรดี? — บันทึก ช่วยคิด และเป็นเชฟส่วนตัวให้คุณ 🍽️</p>

    <div class="cards">
      <a class="card" href="app/">
        <div class="ico">🍽️</div>
        <h2>เข้าใช้งาน</h2>
        <p>สำหรับผู้ใช้ทั่วไป — บันทึกการกิน สุ่มเมนู ดูสถิติ ขอสูตรอาหาร และส่งรูป</p>
        <span class="go">เข้าสู่เว็บแอป →</span>
      </a>
      <a class="card" href="dashboard/">
        <div class="ico">📊</div>
        <h2>หลังบ้าน (แอดมิน)</h2>
        <p>แดชบอร์ดสถิติรวม จัดการเมนู ผู้ใช้ บทสนทนา และตั้งค่าระบบ</p>
        <span class="go">เข้าสู่ระบบแอดมิน →</span>
      </a>
    </div>

    <div class="foot">LINE & Telegram × Web × n8n × Gemini</div>
  </div>
</body>
</html>
