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
<title>ประวัติการกิน · WhatEat</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Prompt:wght@300;400;500&display=swap" rel="stylesheet">
<link rel="manifest" href="manifest.webmanifest">
<meta name="theme-color" content="#0d0b07">
<link rel="apple-touch-icon" href="icons/icon.svg">
<meta name="apple-mobile-web-app-capable" content="yes">
<link rel="stylesheet" href="../assets/theme.css">
<script src="../assets/theme.js"></script>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Prompt',sans-serif;color:var(--text);min-height:100vh;
  background:radial-gradient(1200px 600px at 80% -10%,rgba(217,177,90,.10),transparent 60%),
    radial-gradient(900px 500px at -10% 110%,rgba(168,132,47,.10),transparent 60%),
    linear-gradient(160deg,var(--bg),var(--bg2));background-attachment:fixed}
.wrap{max-width:680px;margin:0 auto;padding:30px 18px 110px}
.bottomnav{position:fixed;left:0;right:0;bottom:0;z-index:40;display:flex;
  background:rgba(20,16,10,.92);backdrop-filter:blur(14px);border-top:1px solid var(--line);
  padding:6px 6px calc(6px + env(safe-area-inset-bottom)) 6px}
.navitem{flex:1;display:flex;flex-direction:column;align-items:center;gap:3px;cursor:pointer;
  font-family:'Prompt';font-size:11px;font-weight:400;color:var(--muted);background:none;border:none;
  text-decoration:none;padding:9px 4px;border-radius:12px;transition:.18s}
.navitem .ni{font-size:21px;line-height:1;filter:grayscale(.4);opacity:.75}
.navitem.active{color:var(--gold-soft)}
.navitem.active .ni{filter:none;opacity:1}
.head{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:14px;
  padding-bottom:22px;border-bottom:1px solid var(--line)}
.brand .e{letter-spacing:.4em;text-transform:uppercase;font-size:10px;color:var(--gold);font-weight:500}
.brand h1{font-family:'Playfair Display',serif;font-size:30px;font-weight:700;margin-top:3px;
  background:linear-gradient(120deg,var(--title-hi,#fff),var(--gold-soft) 45%,var(--gold-deep));
  -webkit-background-clip:text;background-clip:text;color:transparent}
.nav{display:flex;gap:8px}
.nav a{font-size:13px;text-decoration:none;color:var(--text);background:var(--panel);
  border:1px solid var(--line);border-radius:11px;padding:10px 14px;backdrop-filter:blur(8px);transition:.2s;white-space:nowrap}
.nav a:hover{border-color:var(--gold)}
.nav a.out{color:var(--muted)}
.summary{color:var(--muted);font-size:13.5px;font-weight:300;margin:20px 2px 8px}
.day{font-family:'Playfair Display',serif;font-size:15px;color:var(--gold-soft);
  margin:22px 2px 10px;display:flex;align-items:center;gap:10px}
.day::after{content:'';flex:1;height:1px;background:var(--line)}
.item{display:flex;align-items:center;gap:14px;background:var(--panel);border:1px solid var(--line);
  border-radius:15px;padding:14px 16px;margin-bottom:10px;backdrop-filter:blur(10px)}
.item .ic{width:42px;height:42px;border-radius:11px;display:grid;place-items:center;font-size:19px;flex-shrink:0;
  background:linear-gradient(135deg,rgba(217,177,90,.2),rgba(168,132,47,.08));border:1px solid var(--line)}
.item .info{flex:1;min-width:0}
.item .info b{font-weight:500;font-size:15px;display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.item .info span{color:var(--muted);font-size:12px;font-weight:300}
.tag{font-size:11px;color:var(--gold-soft);border:1px solid var(--line);padding:3px 10px;border-radius:20px;white-space:nowrap}
.ftag{font-size:10.5px;padding:3px 9px;border-radius:20px;white-space:nowrap;border:1px solid var(--line)}
.ftag.ft-drink{background:rgba(111,168,217,.14);color:var(--info-tx,#9cc5e8);border-color:rgba(111,168,217,.4)}
.ftag.ft-dessert{background:rgba(217,133,200,.13);color:var(--pink-tx,#e0a3d4);border-color:rgba(217,133,200,.38)}
.ftag.ft-snack{background:rgba(217,177,90,.14);color:var(--gold-soft)}
.ftag.ft-other{background:rgba(169,155,128,.12);color:var(--muted)}
.acts{display:flex;gap:6px}
.ib{width:34px;height:34px;border-radius:9px;display:grid;place-items:center;cursor:pointer;
  background:transparent;border:1px solid var(--line);color:var(--muted);font-size:14px;transition:.2s}
.ib:hover{border-color:var(--gold);color:var(--text)}
.ib.del:hover{border-color:var(--red);color:var(--warn-tx,#e8a583)}
/* edit form */
.edit{background:var(--panel);border:1px solid rgba(217,177,90,.3);border-radius:15px;padding:16px;margin-bottom:10px}
.edit .grid{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.edit input,.edit select{width:100%;font-family:'Prompt';font-size:14px;color:var(--text);background:rgba(217,177,90,.06);
  border:1px solid var(--line);border-radius:10px;padding:11px 13px;outline:none}
.edit input:focus,.edit select:focus{border-color:var(--gold)}
.edit select option{background:var(--opt-bg,#1a150d)}
.edit .full{grid-column:1/-1}
.edit .row{display:flex;gap:8px;margin-top:10px;justify-content:flex-end}
.btn{font-family:'Prompt';font-weight:500;font-size:13.5px;color:#1a140a;cursor:pointer;
  background:linear-gradient(120deg,#e8cd8f,#d9b15a);border:none;border-radius:10px;padding:10px 18px;transition:.2s}
.btn:hover{transform:translateY(-1px)}
.btn.ghost{background:transparent;color:var(--muted);border:1px solid var(--line)}
.btn.ghost:hover{border-color:var(--gold);color:var(--text)}
.more{display:block;width:100%;margin-top:16px;text-align:center}
.empty{text-align:center;color:var(--muted);padding:50px 20px;font-weight:300}
.empty .big{font-size:40px;margin-bottom:12px}
.empty a{color:var(--gold-soft);text-decoration:none;font-weight:500}
.toast{position:fixed;left:50%;bottom:26px;transform:translateX(-50%) translateY(20px);opacity:0;
  background:linear-gradient(120deg,#1f1810,#2a2013);border:1px solid var(--gold);color:var(--text);
  padding:13px 22px;border-radius:14px;font-size:14px;transition:.3s;z-index:50;pointer-events:none;max-width:90%}
.toast.show{opacity:1;transform:translateX(-50%) translateY(0)}
/* ธีมสว่าง: พื้นผิวที่ hardcode สีเข้ม ต้องปรับให้ตัวอักษร (ที่เป็น var) อ่านออก */
:root[data-theme="light"] .bottomnav{background:rgba(255,255,255,.9)}
:root[data-theme="light"] .toast{background:linear-gradient(120deg,#fffdf7,#f1e7d2);color:var(--text)}
@media(max-width:560px){.edit .grid{grid-template-columns:1fr}.brand h1{font-size:25px}}
</style>
</head>
<body>
<div class="wrap">

  <header class="head">
    <div class="brand">
      <div class="e">Meal History</div>
      <h1>📜 ประวัติการกิน</h1>
    </div>
    <div class="nav">
      <button type="button" data-theme-toggle aria-label="สลับธีม" title="สลับธีม" style="cursor:pointer;font-family:inherit;font-size:15px;line-height:1;color:var(--text);background:var(--panel);border:1px solid var(--line);border-radius:11px;padding:9px 12px;transition:.2s">☀️</button>
      <a href="index.php">← กลับหน้าหลัก</a>
      <a class="out" href="logout.php">ออก</a>
    </div>
  </header>

  <div class="summary" id="summary">กำลังโหลด...</div>
  <div id="list"></div>
  <button class="btn ghost more" id="moreBtn" style="display:none">โหลดเพิ่ม</button>
</div>

<nav class="bottomnav">
  <a class="navitem" href="index.php?tab=home"><span class="ni">🍽️</span>หน้าหลัก</a>
  <a class="navitem active" href="history.php"><span class="ni">📜</span>ประวัติ</a>
  <a class="navitem" href="index.php?tab=stats"><span class="ni">📊</span>สถิติ</a>
  <a class="navitem" href="index.php?tab=account"><span class="ni">👤</span>บัญชี</a>
</nav>

<div class="toast" id="toast"></div>

<script>
const $=s=>document.querySelector(s);
const esc=s=>String(s).replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
const toast=m=>{const t=$('#toast');t.textContent=m;t.classList.add('show');clearTimeout(t._t);t._t=setTimeout(()=>t.classList.remove('show'),2600);};
const mealIco={breakfast:'🌅',lunch:'☀️',dinner:'🌙',snack:'🍪'};
const mealTh={breakfast:'มื้อเช้า',lunch:'มื้อกลางวัน',dinner:'มื้อเย็น',snack:'มื้อว่าง'};
const ftIco={main:'🍚',drink:'🥤',dessert:'🍰',snack:'🍪',other:'🍽️'};
// แสดงป้ายประเภทเฉพาะที่ไม่ใช่ "อาหารหลัก" (กันรก เพราะส่วนใหญ่เป็นหลัก)
function ftBadge(ft, th){ if(!ft||ft==='main') return ''; return `<span class="ftag ft-${esc(ft)}">${ftIco[ft]||''} ${esc(th||ft)}</span>`; }
let offset=0, total=0, items=[];

const CSRF = <?= json_encode(csrf_token()) ?>;
async function api(doName, body){
  const r=await fetch('actions.php?do='+doName,{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':CSRF},body:JSON.stringify(body||{})});
  const j=await r.json(); if(!j.ok) throw new Error(j.error||'ผิดพลาด'); return j;
}

async function load(reset){
  if(reset){offset=0;items=[];}
  const j=await api('history',{limit:30,offset});
  total=j.total; items=items.concat(j.data); offset=items.length;
  render();
}

function fmtDay(ts){const d=new Date(ts.replace(' ','T'));return d.toLocaleDateString('th-TH',{weekday:'long',day:'numeric',month:'long'});}
function fmtTime(ts){const d=new Date(ts.replace(' ','T'));return d.toLocaleTimeString('th-TH',{hour:'2-digit',minute:'2-digit'});}
function toLocalInput(ts){const d=new Date(ts.replace(' ','T'));const p=n=>String(n).padStart(2,'0');
  return `${d.getFullYear()}-${p(d.getMonth()+1)}-${p(d.getDate())}T${p(d.getHours())}:${p(d.getMinutes())}`;}

function render(){
  $('#summary').textContent = total>0 ? `บันทึกไว้ทั้งหมด ${total} มื้อ` : '';
  const list=$('#list');
  if(!items.length){
    list.innerHTML=`<div class="empty"><div class="big">🍽️</div>ยังไม่มีประวัติการกิน<br><a href="index.php">เริ่มบันทึกมื้อแรกของคุณ →</a></div>`;
    $('#moreBtn').style.display='none'; return;
  }
  let html='', lastDay='';
  for(const m of items){
    const day=fmtDay(m.logged_at);
    if(day!==lastDay){ html+=`<div class="day">${esc(day)}</div>`; lastDay=day; }
    html+=`<div class="item" id="it-${m.id}">
      <div class="ic">${m.source==='image'?'📸':(mealIco[m.meal_type]||'🍽️')}</div>
      <div class="info"><b>${esc(m.menu_name)}</b><span>${m.restaurant_name?'📍 '+esc(m.restaurant_name)+' · ':''}${esc(fmtTime(m.logged_at))} น.</span></div>
      ${ftBadge(m.food_type, m.food_type_th)}
      <span class="tag">${esc(m.meal_type_th||mealTh[m.meal_type]||m.meal_type)}</span>
      <div class="acts">
        <button class="ib" title="แก้ไข" onclick="edit(${m.id})">✏️</button>
        <button class="ib del" title="ลบ" onclick="del(${m.id})">🗑️</button>
      </div>
    </div>`;
  }
  list.innerHTML=html;
  $('#moreBtn').style.display = items.length<total ? 'block' : 'none';
}

function edit(id){
  const m=items.find(x=>x.id===id); if(!m) return;
  const row=$('#it-'+id);
  const div=document.createElement('div'); div.className='edit'; div.id='it-'+id;
  div.innerHTML=`
    <input class="full" type="text" id="en-${id}" value="${esc(m.menu_name)}" placeholder="ชื่อเมนู">
    <div class="grid" style="margin-top:10px">
      <select id="em-${id}">
        ${['breakfast','lunch','dinner','snack'].map(t=>`<option value="${t}" ${m.meal_type===t?'selected':''}>${mealIco[t]} ${mealTh[t]}</option>`).join('')}
      </select>
      <input type="datetime-local" id="ed-${id}" value="${toLocalInput(m.logged_at)}">
    </div>
    <div class="row">
      <button class="btn ghost" onclick="load(true)">ยกเลิก</button>
      <button class="btn" onclick="save(${id})">บันทึก</button>
    </div>`;
  row.replaceWith(div);
  $('#en-'+id).focus();
}

async function save(id){
  const name=$('#en-'+id).value.trim(); if(!name){toast('กรอกชื่อเมนูก่อนนะ');return;}
  const meal=$('#em-'+id).value;
  const dt=$('#ed-'+id).value.replace('T',' ')+':00';
  try{
    await api('meal_update',{id,menu_name:name,meal_type:meal,logged_at:dt});
    toast('✅ บันทึกการแก้ไขแล้ว');
    await load(true);
  }catch(e){ toast('⚠️ '+e.message); }
}

async function del(id){
  if(!confirm('ลบรายการนี้?')) return;
  try{
    await api('meal_delete',{id});
    toast('🗑️ ลบแล้ว');
    await load(true);
  }catch(e){ toast('⚠️ '+e.message); }
}

$('#moreBtn').addEventListener('click', ()=>load(false));
load(true).catch(e=>{ $('#summary').textContent=''; $('#list').innerHTML='<div class="empty">⚠️ '+esc(e.message)+'</div>'; });
if('serviceWorker' in navigator){ window.addEventListener('load',()=>navigator.serviceWorker.register('sw.js').catch(()=>{})); }
</script>
</body>
</html>
