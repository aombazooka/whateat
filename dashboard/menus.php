<?php
/**
 * dashboard/menus.php – จัดการคลังเมนู (menu_master CRUD)
 * ป้องกันด้วย login · ใช้ PRG pattern (redirect หลัง POST)
 */
require_once __DIR__ . '/../src/auth.php';
app_config();
require_login();

$pdo  = Database::pdo();
$flash = '';

// ---------- จัดการ action (POST) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $_SESSION['flash'] = ['ok' => false, 'msg' => 'เซสชันหมดอายุ กรุณารีโหลดหน้าแล้วลองใหม่'];
        header('Location: menus.php'); exit;
    }
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'add') {
            $name = trim($_POST['name'] ?? '');
            if ($name === '') throw new RuntimeException('กรุณากรอกชื่อเมนู');
            $stmt = $pdo->prepare('INSERT INTO menu_master (name, food_type, category, tags) VALUES (?, ?, ?, ?)');
            $stmt->execute([$name, normalize_food_type($_POST['food_type'] ?? null),
                            trim($_POST['category'] ?? '') ?: null, trim($_POST['tags'] ?? '') ?: null]);
            $msg = "เพิ่มเมนู \"$name\" แล้ว";
        } elseif ($action === 'update') {
            $id = (int) ($_POST['id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            if ($name === '') throw new RuntimeException('ชื่อเมนูว่างไม่ได้');
            $stmt = $pdo->prepare('UPDATE menu_master SET name=?, food_type=?, category=?, tags=? WHERE id=?');
            $stmt->execute([$name, normalize_food_type($_POST['food_type'] ?? null),
                            trim($_POST['category'] ?? '') ?: null, trim($_POST['tags'] ?? '') ?: null, $id]);
            $msg = "บันทึกการแก้ไขแล้ว";
        } elseif ($action === 'toggle') {
            $id = (int) ($_POST['id'] ?? 0);
            $pdo->prepare('UPDATE menu_master SET is_active = 1 - is_active WHERE id=?')->execute([$id]);
            $msg = "ปรับสถานะเมนูแล้ว";
        } elseif ($action === 'delete') {
            $id = (int) ($_POST['id'] ?? 0);
            $pdo->prepare('DELETE FROM menu_master WHERE id=?')->execute([$id]);
            $msg = "ลบเมนูแล้ว";
        }
        $_SESSION['flash'] = ['ok' => true, 'msg' => $msg ?? 'สำเร็จ'];
    } catch (Throwable $e) {
        // ชื่อซ้ำ = duplicate key
        $m = str_contains($e->getMessage(), 'Duplicate') ? 'มีเมนูชื่อนี้อยู่แล้ว' : $e->getMessage();
        $_SESSION['flash'] = ['ok' => false, 'msg' => $m];
    }
    header('Location: menus.php');
    exit;
}

if (!empty($_SESSION['flash'])) { $flash = $_SESSION['flash']; unset($_SESSION['flash']); }

// ---------- ตัวกรอง + ดึงข้อมูลเมนู ----------
$q   = trim($_GET['q'] ?? '');
$ft  = $_GET['ft'] ?? '';     // ประเภท (food_type)
$cat = $_GET['cat'] ?? '';    // หมวด

$where = []; $params = [];
if ($q !== '')   { $where[] = 'm.name LIKE ?';   $params[] = "%$q%"; }
if ($ft !== '')  { $where[] = 'm.food_type = ?'; $params[] = $ft; }
if ($cat !== '') { $where[] = 'm.category = ?';  $params[] = $cat; }
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// ---------- แบ่งหน้า (20 รายการต่อหน้า) ----------
$per  = 20;
$page = max(1, (int) ($_GET['page'] ?? 1));
$cntStmt = $pdo->prepare("SELECT COUNT(*) FROM menu_master m $whereSql");
$cntStmt->execute($params);
$totalRows = (int) $cntStmt->fetchColumn();
$pages = max(1, (int) ceil($totalRows / $per));
if ($page > $pages) { $page = $pages; }
$off = ($page - 1) * $per;

$sql = "SELECT m.*, COUNT(l.id) AS eaten
        FROM menu_master m
        LEFT JOIN meal_logs l ON l.menu_id = m.id
        $whereSql
        GROUP BY m.id ORDER BY m.is_active DESC, eaten DESC, m.name ASC
        LIMIT $per OFFSET $off";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$menus = $stmt->fetchAll();

// สรุปจำนวนตามประเภท (สำหรับการ์ดสรุป + ปุ่มกรอง)
$ftLabels = food_types();  // ['main'=>'อาหารหลัก', ...]
$ftCounts = [];
foreach ($pdo->query("SELECT food_type, COUNT(*) c FROM menu_master GROUP BY food_type") as $r) {
    $ftCounts[$r['food_type']] = (int) $r['c'];
}
$totalMenus = array_sum($ftCounts);

// รายการหมวด (ใช้ทั้ง datalist ตอนเพิ่ม และ dropdown ตอนกรอง)
$categories = $pdo->query(
    "SELECT DISTINCT category FROM menu_master WHERE category IS NOT NULL AND category <> '' ORDER BY category"
)->fetchAll(PDO::FETCH_COLUMN);

$e  = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
$qs = fn(array $o) => htmlspecialchars(http_build_query(array_merge(['q' => $q, 'ft' => $ft, 'cat' => $cat], $o)), ENT_QUOTES);

// สร้าง <option> หมวดแบบจัดกลุ่ม (ค่าที่ไม่อยู่ในลิสต์มาตรฐานจะโชว์ไว้ไม่ให้หาย)
$catOptions = function (string $sel = '') use ($e) {
    $html = '<option value="">— เลือกหมวด —</option>';
    if ($sel !== '' && !in_array($sel, menu_categories_flat(), true)) {
        $html .= '<option value="' . $e($sel) . '" selected>' . $e($sel) . ' (เดิม)</option>';
    }
    foreach (menu_categories() as $group => $cats) {
        $html .= '<optgroup label="' . $e($group) . '">';
        foreach ($cats as $c) {
            $html .= '<option value="' . $e($c) . '"' . ($sel === $c ? ' selected' : '') . '>' . $e($c) . '</option>';
        }
        $html .= '</optgroup>';
    }
    return $html;
};
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>จัดการคลังเมนู · WhatEat</title>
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
.flash{border-radius:12px;padding:13px 17px;margin-top:18px;font-size:14px}
.flash.ok{background:rgba(127,176,105,.12);border:1px solid rgba(127,176,105,.4);color:var(--ok-tx,#a8d196)}
.flash.no{background:rgba(217,133,85,.12);border:1px solid rgba(217,133,85,.4);color:var(--warn-tx,#e8a583)}
input,select{font-family:'Prompt';font-size:14px;color:var(--text);background:rgba(217,177,90,.06);
  border:1px solid var(--line);border-radius:11px;padding:11px 13px;outline:none;transition:.2s;width:100%}
input:focus{border-color:var(--gold);background:rgba(217,177,90,.10)}
.addgrid{display:grid;grid-template-columns:1.7fr 1fr 1fr 1.2fr auto;gap:11px;align-items:center}
select option{background:var(--opt-bg,#1a150d)}
/* สรุปตามประเภท (การ์ดคลิกกรองได้) */
.summary{display:grid;grid-template-columns:repeat(auto-fit,minmax(110px,1fr));gap:12px;margin-top:22px}
.scard{display:block;text-decoration:none;text-align:center;background:var(--panel);border:1px solid var(--line);
  border-radius:14px;padding:16px 10px;backdrop-filter:blur(10px);transition:.18s}
.scard:hover{border-color:var(--gold);transform:translateY(-2px)}
.scard.active{border-color:var(--gold);background:rgba(217,177,90,.12);box-shadow:0 0 0 1px var(--gold) inset}
.scard .n{font-family:'Playfair Display',serif;font-size:26px;font-weight:700;color:var(--gold-soft)}
.scard .l{font-size:12px;color:var(--muted);margin-top:3px}
.scard.ft-drink .n{color:var(--info-tx,#9cc5e8)}.scard.ft-dessert .n{color:var(--pink-tx,#e0a3d4)}.scard.ft-snack .n{color:var(--gold-soft)}
/* ฟอร์มเพิ่มเมนู (มีป้ายกำกับ) */
.addform{display:grid;grid-template-columns:1.6fr 1fr 1fr 1fr auto;gap:14px;align-items:end}
.addform .fld{display:flex;flex-direction:column;gap:6px}
.addform .fld.wide{grid-column:span 1}
.addform label{font-size:12px;color:var(--muted);font-weight:400}
.addform label .req{color:var(--red)}.addform label .opt{color:#8a7d61;font-size:11px}
.addform .fh{font-size:10.5px;color:#8a7d61;font-weight:300}
.addform .fld.submit{align-self:end}
.addform .btn.block{width:100%}
/* แถบกรอง */
.filterbar{display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-bottom:6px}
.filterbar select{width:auto;min-width:130px;flex:0 0 auto}
.filterbar .search{flex:1;min-width:160px;max-width:none}
.ftype{font-size:11px;padding:3px 11px;border-radius:20px;white-space:nowrap;border:1px solid var(--line)}
.ftype.ft-main{background:rgba(127,176,105,.14);color:var(--ok-tx,#a8d196);border-color:rgba(127,176,105,.4)}
.ftype.ft-drink{background:rgba(111,168,217,.14);color:var(--info-tx,#9cc5e8);border-color:rgba(111,168,217,.4)}
.ftype.ft-dessert{background:rgba(217,133,200,.13);color:var(--pink-tx,#e0a3d4);border-color:rgba(217,133,200,.38)}
.ftype.ft-snack{background:rgba(217,177,90,.14);color:var(--gold-soft);border-color:var(--line)}
.ftype.ft-other{background:rgba(169,155,128,.12);color:var(--muted)}
.btn{font-family:'Prompt';font-weight:500;font-size:14px;color:#1a140a;cursor:pointer;
  background:linear-gradient(120deg,#e8cd8f,#d9b15a);border:none;border-radius:11px;padding:11px 20px;
  transition:.2s;white-space:nowrap}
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
td{padding:12px;border-bottom:1px solid rgba(217,177,90,.08);font-size:14px;vertical-align:middle}
tr:hover td{background:rgba(217,177,90,.03)}
.cat{font-size:11px;color:var(--gold-soft);border:1px solid var(--line);padding:3px 10px;border-radius:20px}
.tags{color:var(--muted);font-size:12px}
.eaten{font-family:'Playfair Display',serif;color:var(--gold-soft);font-size:17px}
.badge{font-size:11px;padding:3px 10px;border-radius:20px;cursor:pointer;border:none;font-family:'Prompt'}
.badge.on{background:rgba(127,176,105,.15);color:var(--ok-tx,#a8d196);border:1px solid rgba(127,176,105,.4)}
.badge.off{background:rgba(169,155,128,.12);color:var(--muted);border:1px solid var(--line)}
.row-actions{display:flex;gap:7px;justify-content:flex-end}
.search{max-width:280px}
.empty{text-align:center;color:var(--muted);padding:30px;font-weight:300}
.count{color:var(--muted);font-size:13px;font-weight:300}
.editrow td{background:rgba(217,177,90,.05)}
.editgrid{display:flex;gap:10px;align-items:center;flex-wrap:wrap}
.editgrid input{flex:1;min-width:120px;width:auto}
.pager{display:flex;justify-content:center;align-items:center;gap:8px;margin-top:24px;flex-wrap:wrap}
.pager a,.pager span{font-size:13px;text-decoration:none;color:var(--text);
  border:1px solid var(--line);border-radius:10px;padding:8px 14px;background:var(--panel)}
.pager a:hover{border-color:var(--gold)}
.pager .cur{background:linear-gradient(120deg,#e8cd8f,#d9b15a);color:#1a140a;border-color:transparent;font-weight:500}
.pager .disabled{opacity:.35}
dialog{border:none;background:transparent;padding:0}
@media(max-width:760px){.addgrid{grid-template-columns:1fr 1fr}.addform{grid-template-columns:1fr 1fr}.addform .fld.wide,.addform .fld.submit{grid-column:1/-1}.hide-sm{display:none}.brand h1{font-size:26px}}
</style>
</head>
<body>
<div class="wrap">

  <header class="head">
    <div class="brand">
      <div class="eyebrow">Menu Library</div>
      <h1>🍱 จัดการคลังเมนู</h1>
    </div>
    <div class="controls">
      <?php $current = 'menus'; require __DIR__ . '/_nav.php'; ?>
    </div>
  </header>

  <?php if ($flash): ?>
    <div class="flash <?= $flash['ok'] ? 'ok' : 'no' ?>"><?= $flash['ok'] ? '✅' : '⚠️' ?> <?= $e($flash['msg']) ?></div>
  <?php endif; ?>

  <!-- สรุปตามประเภท (คลิกเพื่อกรอง) -->
  <div class="summary">
    <a class="scard <?= $ft === '' ? 'active' : '' ?>" href="menus.php">
      <div class="n"><?= number_format($totalMenus) ?></div><div class="l">ทั้งหมด</div>
    </a>
    <?php foreach ($ftLabels as $k => $lbl): $c = $ftCounts[$k] ?? 0; if (!$c && $k !== 'main') continue; ?>
      <a class="scard ft-<?= $k ?> <?= $ft === $k ? 'active' : '' ?>" href="?<?= $qs(['ft' => $k, 'cat' => '']) ?>">
        <div class="n"><?= number_format($c) ?></div><div class="l"><?= $e($lbl) ?></div>
      </a>
    <?php endforeach; ?>
  </div>

  <!-- เพิ่มเมนูใหม่ -->
  <div class="card">
    <div class="panel-title"><span class="dot"></span>➕ เพิ่มเมนูใหม่</div>
    <form method="post" class="addform">
      <input type="hidden" name="action" value="add"><?= csrf_field() ?>
      <div class="fld wide"><label>ชื่อเมนู <span class="req">*</span></label>
        <input type="text" name="name" placeholder="เช่น ข้าวซอยไก่" required></div>
      <div class="fld"><label>ประเภทอาหาร</label>
        <select name="food_type">
          <?php foreach ($ftLabels as $k => $label): ?><option value="<?= $k ?>"<?= $k === 'main' ? ' selected' : '' ?>><?= $label ?></option><?php endforeach; ?>
        </select>
        <span class="fh">🎲 สุ่มมื้อได้เฉพาะ "อาหารหลัก"</span></div>
      <div class="fld"><label>หมวดอาหาร</label>
        <select name="category"><?= $catOptions('') ?></select>
        <span class="fh">เลือกจากลิสต์มาตรฐาน</span></div>
      <div class="fld"><label>แท็ก <span class="opt">(ไม่บังคับ)</span></label>
        <input type="text" name="tags" placeholder="เผ็ด,ไก่"></div>
      <div class="fld submit"><button class="btn block" type="submit">➕ เพิ่มเมนู</button></div>
    </form>
  </div>

  <!-- รายการเมนู + ตัวกรอง -->
  <div class="card">
    <div class="panel-title"><span class="dot"></span>📚 รายการเมนู <span class="count">(<?= number_format($totalRows) ?> รายการ<?= $pages > 1 ? ' · หน้า '.$page.'/'.$pages : '' ?>)</span></div>
    <form method="get" class="filterbar">
      <select name="ft" onchange="this.form.submit()">
        <option value="">🍽️ ทุกประเภท</option>
        <?php foreach ($ftLabels as $k => $lbl): ?><option value="<?= $k ?>"<?= $ft === $k ? ' selected' : '' ?>><?= $lbl ?></option><?php endforeach; ?>
      </select>
      <select name="cat" onchange="this.form.submit()">
        <option value="">📂 ทุกหมวด</option>
        <?php foreach ($categories as $c): ?><option value="<?= $e($c) ?>"<?= $cat === $c ? ' selected' : '' ?>><?= $e($c) ?></option><?php endforeach; ?>
      </select>
      <input class="search" type="text" name="q" value="<?= $e($q) ?>" placeholder="🔍 ค้นหาชื่อเมนู...">
      <button class="btn sm" type="submit">กรอง</button>
      <?php if ($q || $ft || $cat): ?><a class="btn sm ghost" href="menus.php">✕ ล้าง</a><?php endif; ?>
    </form>

    <?php if (!$menus): ?>
      <div class="empty"><?= ($q || $ft || $cat) ? 'ไม่พบเมนูที่ตรงกับตัวกรอง — ลอง <a href="menus.php" style="color:var(--gold-soft)">ล้างตัวกรอง</a>' : 'ยังไม่มีเมนู — เพิ่มเมนูแรกด้านบนได้เลย 🍳' ?></div>
    <?php else: ?>
    <div class="table-wrap">
    <table>
      <thead><tr>
        <th>ชื่อเมนู</th><th>ประเภท</th><th class="hide-sm">หมวด</th><th class="hide-sm">แท็ก</th>
        <th>ถูกกิน</th><th>สถานะ</th><th style="text-align:right">จัดการ</th>
      </tr></thead>
      <tbody>
      <?php foreach ($menus as $m): ?>
        <tr id="view-<?= $m['id'] ?>">
          <td><b><?= $e($m['name']) ?></b></td>
          <td><span class="ftype ft-<?= $e($m['food_type']) ?>"><?= $e(food_type_th($m['food_type'])) ?></span></td>
          <td class="hide-sm"><?= $m['category'] ? '<span class="cat">'.$e($m['category']).'</span>' : '<span class="tags">–</span>' ?></td>
          <td class="hide-sm tags"><?= $e($m['tags']) ?: '–' ?></td>
          <td><span class="eaten"><?= (int) $m['eaten'] ?></span></td>
          <td>
            <form method="post" style="margin:0">
              <input type="hidden" name="action" value="toggle"><?= csrf_field() ?>
              <input type="hidden" name="id" value="<?= $m['id'] ?>">
              <button class="badge <?= $m['is_active'] ? 'on' : 'off' ?>" type="submit">
                <?= $m['is_active'] ? '● ใช้งาน' : '○ ปิดอยู่' ?>
              </button>
            </form>
          </td>
          <td>
            <div class="row-actions">
              <button class="btn sm ghost" type="button" onclick="edit(<?= $m['id'] ?>)">แก้ไข</button>
              <form method="post" style="margin:0" onsubmit="return confirm('ลบเมนู &quot;<?= $e($m['name']) ?>&quot;?')">
                <input type="hidden" name="action" value="delete"><?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= $m['id'] ?>">
                <button class="btn sm danger" type="submit">ลบ</button>
              </form>
            </div>
          </td>
        </tr>
        <!-- แถวแก้ไข (ซ่อนไว้) -->
        <tr class="editrow" id="edit-<?= $m['id'] ?>" style="display:none">
          <td colspan="7">
            <form method="post" class="editgrid">
              <input type="hidden" name="action" value="update"><?= csrf_field() ?>
              <input type="hidden" name="id" value="<?= $m['id'] ?>">
              <input type="text" name="name" value="<?= $e($m['name']) ?>" placeholder="ชื่อเมนู" required>
              <select name="food_type" title="ประเภท">
                <?php foreach (food_types() as $k => $label): ?>
                  <option value="<?= $k ?>"<?= $m['food_type'] === $k ? ' selected' : '' ?>><?= $label ?></option>
                <?php endforeach; ?>
              </select>
              <select name="category" title="หมวด"><?= $catOptions($m['category'] ?? '') ?></select>
              <input type="text" name="tags" value="<?= $e($m['tags']) ?>" placeholder="แท็ก">
              <button class="btn sm" type="submit">บันทึก</button>
              <button class="btn sm ghost" type="button" onclick="cancel(<?= $m['id'] ?>)">ยกเลิก</button>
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

  <div class="empty" style="font-size:12px">WhatEat · Menu Library — เมนูที่ถูกบันทึกผ่านแชทจะถูกเพิ่มเข้าคลังนี้อัตโนมัติ</div>
</div>

<script>
function edit(id){document.getElementById('view-'+id).style.display='none';document.getElementById('edit-'+id).style.display='';}
function cancel(id){document.getElementById('edit-'+id).style.display='none';document.getElementById('view-'+id).style.display='';}
</script>
</body>
</html>
