<?php
/**
 * dashboard/business.php – แดชบอร์ดธุรกิจ (SaaS metrics)
 * MRR, สมาชิก Pro, รายได้, อัตราแปลง free->pro · ป้องกันด้วย login
 */
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/PlanService.php';
app_config();
require_login();

$pdo  = Database::pdo();
$plan = new PlanService();
$e    = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
$money = fn($n) => number_format((int) $n);

$proPrice = (int) ($pdo->query("SELECT price_month FROM plans WHERE code='pro'")->fetchColumn() ?: 0);

$webUsers  = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE platform='web'")->fetchColumn();
$proActive = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE platform='web' AND plan_code<>'free' AND (plan_expires_at IS NULL OR plan_expires_at>=NOW())")->fetchColumn();
$freeUsers = max(0, $webUsers - $proActive);
$mrr       = $proActive * $proPrice;
$revMonth  = (int) $pdo->query("SELECT COALESCE(SUM(amount),0) FROM subscriptions WHERE status='active' AND started_at>=DATE_FORMAT(NOW(),'%Y-%m-01')")->fetchColumn();
$revTotal  = (int) $pdo->query("SELECT COALESCE(SUM(amount),0) FROM subscriptions WHERE status='active'")->fetchColumn();
$pendingN  = (int) $pdo->query("SELECT COUNT(*) FROM subscriptions WHERE status IN ('pending','awaiting')")->fetchColumn();
$awaitingN = (int) $pdo->query("SELECT COUNT(*) FROM subscriptions WHERE status='awaiting'")->fetchColumn();
$conv      = $webUsers > 0 ? round($proActive / $webUsers * 100, 1) : 0;

$recent = $pdo->query(
    "SELECT s.plan_code, s.status, s.amount, s.started_at, s.created_at, u.display_name, u.platform_user_id
     FROM subscriptions s JOIN users u ON u.id=s.user_id
     ORDER BY s.created_at DESC LIMIT 10"
)->fetchAll();

$byMonth = $pdo->query(
    "SELECT DATE_FORMAT(started_at,'%Y-%m') m, COALESCE(SUM(amount),0) rev, COUNT(*) c
     FROM subscriptions WHERE status='active' AND started_at>=(NOW()-INTERVAL 6 MONTH)
     GROUP BY m ORDER BY m ASC"
)->fetchAll();
$maxRev = max(array_map(fn($r) => (int) $r['rev'], $byMonth ?: [['rev' => 1]])) ?: 1;
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>แดชบอร์ดธุรกิจ · WhatEat</title>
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
.head{display:flex;justify-content:space-between;align-items:flex-end;flex-wrap:wrap;gap:18px;padding-bottom:22px;border-bottom:1px solid var(--line)}
.brand .eyebrow{letter-spacing:.42em;text-transform:uppercase;font-size:11px;color:var(--gold);font-weight:500}
.brand h1{font-family:'Playfair Display',serif;font-size:34px;font-weight:700;margin-top:6px;
  background:linear-gradient(120deg,var(--title-hi,#fff),var(--gold-soft) 45%,var(--gold-deep));-webkit-background-clip:text;background-clip:text;color:transparent}
.controls{display:flex;gap:10px;flex-wrap:wrap}
.kpis{display:grid;grid-template-columns:repeat(4,1fr);gap:16px;margin-top:26px}
.card{background:var(--panel);border:1px solid var(--line);border-radius:18px;padding:22px;backdrop-filter:blur(12px);
  box-shadow:0 18px 40px -24px rgba(0,0,0,.8);position:relative;overflow:hidden}
.card::before{content:'';position:absolute;inset:0 0 auto 0;height:1px;background:linear-gradient(90deg,transparent,var(--gold),transparent);opacity:.5}
.kpi .ico{font-size:20px;opacity:.9}.kpi .num{font-family:'Playfair Display',serif;font-size:34px;font-weight:700;margin-top:8px;color:var(--gold-soft)}
.kpi .num small{font-size:15px;color:var(--muted)}
.kpi .lbl{color:var(--muted);font-size:12.5px;margin-top:2px;font-weight:300}
.kpi.hot .num{color:var(--ok-tx,#a8d196)}
.grid{display:grid;grid-template-columns:1.3fr 1fr;gap:16px;margin-top:16px}
.panel-title{font-family:'Playfair Display',serif;font-size:18px;font-weight:600;display:flex;align-items:center;gap:9px;margin-bottom:16px}
.panel-title .dot{width:7px;height:7px;border-radius:50%;background:var(--gold);box-shadow:0 0 12px var(--gold)}
table{width:100%;border-collapse:collapse}
th{text-align:left;color:var(--muted);font-weight:400;font-size:11.5px;padding:8px 10px;border-bottom:1px solid var(--line);text-transform:uppercase}
td{padding:10px;border-bottom:1px solid rgba(217,177,90,.08);font-size:13.5px}
.st{font-size:11px;padding:2px 9px;border-radius:20px}
.st.active{background:rgba(127,176,105,.15);color:var(--ok-tx,#a8d196)}.st.awaiting{background:rgba(217,177,90,.16);color:var(--gold-soft)}
.st.pending{background:rgba(169,155,128,.13);color:var(--muted)}.st.expired,.st.cancelled{background:rgba(217,133,85,.12);color:var(--warn-tx,#e8a583)}
.mrow{display:flex;align-items:center;gap:12px;padding:9px 0}
.mrow .ml{width:64px;color:var(--muted);font-size:12.5px}
.mrow .mbar{flex:1;height:9px;border-radius:6px;background:rgba(217,177,90,.1);overflow:hidden}
.mrow .mbar div{height:100%;background:linear-gradient(90deg,var(--gold-deep),var(--gold-soft));border-radius:6px}
.mrow .mv{width:80px;text-align:right;color:var(--gold-soft);font-size:13px}
.navbtn{font-size:13px;text-decoration:none;color:var(--text);background:var(--panel);border:1px solid var(--line);
  border-radius:12px;padding:11px 15px;backdrop-filter:blur(8px);transition:.2s;white-space:nowrap}
.navbtn:hover{border-color:var(--gold)}
.alert{background:rgba(217,177,90,.1);border:1px solid rgba(217,177,90,.4);border-radius:12px;padding:12px 16px;margin-top:18px;font-size:14px}
.alert a{color:var(--gold-soft)}
.empty{color:var(--muted);text-align:center;padding:24px;font-weight:300;font-size:13px}
@media(max-width:820px){.kpis{grid-template-columns:1fr 1fr}.grid{grid-template-columns:1fr}.brand h1{font-size:26px}}
</style>
</head>
<body>
<div class="wrap">
  <header class="head">
    <div class="brand"><div class="eyebrow">Business Analytics</div><h1>📈 แดชบอร์ดธุรกิจ</h1></div>
    <div class="controls"><?php $current = ''; require __DIR__ . '/_nav.php'; ?></div>
  </header>

  <?php if ($awaitingN > 0): ?>
    <div class="alert">💸 มี <b><?= $awaitingN ?></b> รายการแจ้งชำระเงินรอตรวจสอบ — <a href="users.php">ไปอนุมัติ →</a></div>
  <?php endif; ?>

  <section class="kpis">
    <div class="card kpi hot"><div class="ico">💰</div><div class="num">฿<?= $money($mrr) ?></div><div class="lbl">MRR (รายได้ประจำ/เดือน)</div></div>
    <div class="card kpi"><div class="ico">⭐</div><div class="num"><?= $money($proActive) ?></div><div class="lbl">สมาชิก Pro</div></div>
    <div class="card kpi"><div class="ico">📊</div><div class="num"><?= $conv ?><small>%</small></div><div class="lbl">อัตราแปลง free→pro</div></div>
    <div class="card kpi"><div class="ico">🧾</div><div class="num">฿<?= $money($revMonth) ?></div><div class="lbl">รายได้เดือนนี้</div></div>
  </section>

  <section class="kpis" style="margin-top:16px">
    <div class="card kpi"><div class="ico">👥</div><div class="num"><?= $money($webUsers) ?></div><div class="lbl">ผู้ใช้เว็บทั้งหมด</div></div>
    <div class="card kpi"><div class="ico">🆓</div><div class="num"><?= $money($freeUsers) ?></div><div class="lbl">สมาชิก Free</div></div>
    <div class="card kpi"><div class="ico">⏳</div><div class="num"><?= $money($pendingN) ?></div><div class="lbl">คำขอค้าง (รวมแจ้งชำระ)</div></div>
    <div class="card kpi"><div class="ico">💵</div><div class="num">฿<?= $money($revTotal) ?></div><div class="lbl">รายได้สะสม</div></div>
  </section>

  <section class="grid">
    <div class="card">
      <div class="panel-title"><span class="dot"></span>🧾 รายการสมัครล่าสุด</div>
      <?php if (!$recent): ?><div class="empty">ยังไม่มีการสมัคร</div>
      <?php else: ?>
      <table>
        <thead><tr><th>ผู้ใช้</th><th>แผน</th><th>ยอด</th><th>สถานะ</th><th>วันที่</th></tr></thead>
        <tbody>
        <?php foreach ($recent as $r): ?>
          <tr>
            <td><?= $e($r['display_name'] ?: $r['platform_user_id']) ?></td>
            <td><?= strtoupper($e($r['plan_code'])) ?></td>
            <td>฿<?= $money($r['amount']) ?></td>
            <td><span class="st <?= $e($r['status']) ?>"><?= $e($r['status']) ?></span></td>
            <td><?= date('j M', strtotime($r['created_at'])) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <?php endif; ?>
    </div>
    <div class="card">
      <div class="panel-title"><span class="dot"></span>📅 รายได้ย้อนหลัง 6 เดือน</div>
      <?php if (!$byMonth): ?><div class="empty">ยังไม่มีรายได้</div>
      <?php else: foreach ($byMonth as $b): ?>
        <div class="mrow">
          <div class="ml"><?= date('M Y', strtotime($b['m'].'-01')) ?></div>
          <div class="mbar"><div style="width:<?= max(4, round($b['rev'] / $maxRev * 100)) ?>%"></div></div>
          <div class="mv">฿<?= $money($b['rev']) ?></div>
        </div>
      <?php endforeach; endif; ?>
    </div>
  </section>
</div>
</body>
</html>
