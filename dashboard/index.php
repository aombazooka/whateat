<?php
require_once __DIR__ . '/../src/auth.php';
app_config();
require_login();            // ต้อง login ก่อนถึงจะเห็นแดชบอร์ด
$adminName = $_SESSION['whateat_admin'] ?? 'admin';
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>WhatEat · แดชบอร์ดผู้ช่วยอาหารส่วนตัว</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Prompt:wght@300;400;500;600&display=swap" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<link rel="stylesheet" href="../assets/theme.css">
<script src="../assets/theme.js"></script>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{
  font-family:'Prompt',sans-serif;color:var(--text);min-height:100vh;
  background:
    radial-gradient(1200px 600px at 80% -10%,rgba(217,177,90,.10),transparent 60%),
    radial-gradient(900px 500px at -10% 110%,rgba(168,132,47,.10),transparent 60%),
    linear-gradient(160deg,var(--bg),var(--bg2));
  background-attachment:fixed;
}
.wrap{max-width:1180px;margin:0 auto;padding:38px 22px 60px}

/* Header */
.head{display:flex;justify-content:space-between;align-items:flex-end;
  flex-wrap:wrap;gap:18px;padding-bottom:24px;border-bottom:1px solid var(--line)}
.brand .eyebrow{letter-spacing:.42em;text-transform:uppercase;font-size:11px;
  color:var(--gold);font-weight:500}
.brand h1{font-family:'Playfair Display',serif;font-size:40px;font-weight:700;
  line-height:1.05;margin-top:6px;
  background:linear-gradient(120deg,var(--title-hi,#fff),var(--gold-soft) 45%,var(--gold-deep));
  -webkit-background-clip:text;background-clip:text;color:transparent}
.brand p{color:var(--muted);margin-top:8px;font-weight:300;font-size:14px}
.controls{display:flex;gap:10px;align-items:center}
select{
  font-family:'Prompt';font-size:13px;color:var(--text);background:var(--panel);
  border:1px solid var(--line);border-radius:12px;padding:11px 14px;cursor:pointer;
  backdrop-filter:blur(8px);outline:none;transition:.2s}
select:hover{border-color:var(--gold)}
select option{background:var(--opt-bg,#1a150d)}
.navbtn{font-size:13px;text-decoration:none;color:#1a140a;font-weight:500;cursor:pointer;
  font-family:'Prompt',sans-serif;background:linear-gradient(120deg,#e8cd8f,#d9b15a);
  border:1px solid transparent;border-radius:12px;padding:11px 15px;transition:.2s;white-space:nowrap}
.navbtn:hover{transform:translateY(-1px);box-shadow:0 10px 22px -10px rgba(217,177,90,.7)}
.navbtn.ghost{background:var(--panel);color:var(--text);border-color:var(--line);backdrop-filter:blur(8px)}
.navbtn.ghost:hover{border-color:var(--gold);box-shadow:none}

/* KPI cards */
.kpis{display:grid;grid-template-columns:repeat(4,1fr);gap:16px;margin-top:28px}
.card{background:var(--panel);border:1px solid var(--line);border-radius:18px;
  padding:22px;backdrop-filter:blur(12px);position:relative;overflow:hidden;
  box-shadow:0 18px 40px -24px rgba(0,0,0,.8)}
.card::before{content:'';position:absolute;inset:0 0 auto 0;height:1px;
  background:linear-gradient(90deg,transparent,var(--gold),transparent);opacity:.5}
.kpi .ico{font-size:22px;opacity:.9}
.kpi .num{font-family:'Playfair Display',serif;font-size:38px;font-weight:700;
  margin-top:10px;color:var(--gold-soft)}
.kpi .lbl{color:var(--muted);font-size:13px;margin-top:2px;font-weight:300}

/* Grid */
.grid{display:grid;grid-template-columns:1.4fr 1fr;gap:16px;margin-top:16px}
.panel-title{font-family:'Playfair Display',serif;font-size:19px;font-weight:600;
  display:flex;align-items:center;gap:9px;margin-bottom:16px}
.panel-title .dot{width:7px;height:7px;border-radius:50%;background:var(--gold);
  box-shadow:0 0 12px var(--gold)}

/* Top menu list */
.rank{display:flex;align-items:center;gap:14px;padding:13px 0;
  border-bottom:1px solid rgba(217,177,90,.10)}
.rank:last-child{border-bottom:none}
.rank .medal{font-size:20px;width:30px;text-align:center}
.rank .name{flex:1;font-weight:400}
.rank .bar{height:7px;border-radius:6px;
  background:linear-gradient(90deg,var(--gold-deep),var(--gold-soft));
  min-width:8px;box-shadow:0 0 10px rgba(217,177,90,.4)}
.rank .cnt{color:var(--muted);font-size:13px;width:54px;text-align:right}

canvas{max-height:240px}

/* Recent feed */
.feed{display:grid;grid-template-columns:repeat(2,1fr);gap:10px;margin-top:4px}
.meal{display:flex;align-items:center;gap:12px;padding:12px 14px;
  background:rgba(217,177,90,.05);border:1px solid var(--line);border-radius:13px}
.meal .pic{width:40px;height:40px;border-radius:10px;display:grid;place-items:center;
  font-size:18px;background:linear-gradient(135deg,rgba(217,177,90,.22),rgba(168,132,47,.10));
  border:1px solid var(--line)}
.meal .info{flex:1;min-width:0}
.meal .info b{font-weight:500;font-size:14px;display:block;white-space:nowrap;
  overflow:hidden;text-overflow:ellipsis}
.meal .info span{color:var(--muted);font-size:11.5px;font-weight:300}
.tag{font-size:10px;color:var(--gold-soft);border:1px solid var(--line);
  padding:2px 8px;border-radius:20px;white-space:nowrap}

.empty{color:var(--muted);text-align:center;padding:30px;font-weight:300}
.foot{text-align:center;color:var(--muted);font-size:12px;margin-top:40px;
  font-weight:300;letter-spacing:.03em}
.foot b{color:var(--gold)}

@media(max-width:880px){
  .kpis{grid-template-columns:repeat(2,1fr)}
  .grid{grid-template-columns:1fr}
  .feed{grid-template-columns:1fr}
  .brand h1{font-size:32px}
}
</style>
</head>
<body>
<div class="wrap">

  <header class="head">
    <div class="brand">
      <div class="eyebrow">Personal Food Assistant</div>
      <h1>WhatEat</h1>
      <p>มื้อนี้กินอะไรดี? — สรุปพฤติกรรมการกินของคุณอย่างหรูหรา</p>
    </div>
    <div class="controls">
      <select id="userSel"><option value="">👥 ทุกคน</option></select>
      <select id="daysSel">
        <option value="7">7 วัน</option>
        <option value="30" selected>30 วัน</option>
        <option value="90">90 วัน</option>
        <option value="365">1 ปี</option>
      </select>
      <button class="navbtn" type="button" id="exportBtn" title="ดาวน์โหลดประวัติการกินตามตัวกรองเป็น CSV">⬇️ CSV</button>
      <?php $current = 'index'; require __DIR__ . '/_nav.php'; ?>
    </div>
  </header>

  <section class="kpis">
    <div class="card kpi"><div class="ico">🍴</div><div class="num" id="k-total">–</div><div class="lbl">มื้อที่บันทึก</div></div>
    <div class="card kpi"><div class="ico">📖</div><div class="num" id="k-uniq">–</div><div class="lbl">เมนูไม่ซ้ำ</div></div>
    <div class="card kpi"><div class="ico">🔥</div><div class="num" id="k-fav">–</div><div class="lbl">เมนูยอดฮิต</div></div>
    <div class="card kpi"><div class="ico">👤</div><div class="num" id="k-users">–</div><div class="lbl">ผู้ใช้งาน</div></div>
  </section>

  <section class="grid">
    <div class="card">
      <div class="panel-title"><span class="dot"></span>🏆 Top 5 เมนูโปรด</div>
      <div id="topList"></div>
    </div>
    <div class="card">
      <div class="panel-title"><span class="dot"></span>🍽️ สัดส่วนตามมื้อ</div>
      <canvas id="mealChart"></canvas>
    </div>
  </section>

  <section class="grid" style="grid-template-columns:1fr">
    <div class="card">
      <div class="panel-title"><span class="dot"></span>📈 แนวโน้มการกิน 14 วันล่าสุด</div>
      <canvas id="trendChart"></canvas>
    </div>
  </section>

  <section class="card" style="margin-top:16px">
    <div class="panel-title"><span class="dot"></span>🕐 บันทึกล่าสุด</div>
    <div class="feed" id="feed"></div>
  </section>

  <div class="foot">ออกแบบด้วย ❤️ · <b>WhatEat</b> Personal Food Assistant · LINE & Telegram × n8n × Gemini</div>
</div>

<script>
const PRESELECT = "<?= isset($_GET['user_id']) ? (int) $_GET['user_id'] : '' ?>"; // เจาะดูผู้ใช้รายคน (จากหน้า users.php)
const GOLD='#d9b15a', GOLD_SOFT='#e8cd8f', GOLD_DEEP='#a8842f', MUTED='#a99b80';
const mealIco={breakfast:'🌅',lunch:'☀️',dinner:'🌙',snack:'🍪'};
let mealChart, trendChart;

async function load(){
  const u=document.getElementById('userSel').value;
  const d=document.getElementById('daysSel').value;
  const res=await fetch(`data.php?days=${d}${u?`&user_id=${u}`:''}`);
  const j=await res.json();
  render(j);
}

function render(j){
  // KPI
  document.getElementById('k-total').textContent=Number(j.totals.total||0).toLocaleString();
  document.getElementById('k-uniq').textContent=Number(j.totals.uniq||0).toLocaleString();
  document.getElementById('k-fav').textContent=j.top_menus[0]? j.top_menus[0].menu_name : '–';
  document.getElementById('k-fav').style.fontSize=j.top_menus[0]?'20px':'';
  document.getElementById('k-users').textContent=Number(j.totals.users||0).toLocaleString();

  // user dropdown (เติมครั้งเดียว)
  const sel=document.getElementById('userSel');
  if(sel.options.length<=1 && j.users.length){
    j.users.forEach(u=>{
      const o=document.createElement('option');
      o.value=u.id;
      o.textContent=`${({line:'🟢',telegram:'🔵',web:'🌐'}[u.platform]||'⚪')} ${u.display_name||'ผู้ใช้ #'+u.id} (${u.cnt})`;
      sel.appendChild(o);
    });
    // ถ้ามาจากหน้า users.php พร้อม ?user_id= ให้เลือกคนนั้นแล้วโหลดซ้ำ
    if(PRESELECT && !window.__preset){ window.__preset=true; sel.value=PRESELECT; load(); return; }
  }

  // Top list
  const max=j.top_menus[0]?Number(j.top_menus[0].cnt):1;
  const medals=['🥇','🥈','🥉','4️⃣','5️⃣'];
  const list=document.getElementById('topList');
  list.innerHTML = j.top_menus.length? j.top_menus.map((m,i)=>`
    <div class="rank">
      <div class="medal">${medals[i]||''}</div>
      <div class="name">${esc(m.menu_name)}</div>
      <div class="bar" style="width:${Math.max(8,Number(m.cnt)/max*120)}px"></div>
      <div class="cnt">${m.cnt} ครั้ง</div>
    </div>`).join('') : `<div class="empty">ยังไม่มีข้อมูล — เริ่มบันทึกเมนูแรกของคุณสิ 🍳</div>`;

  // Meal doughnut
  const ml=j.by_meal||[];
  drawDoughnut(ml.map(x=>x.label),ml.map(x=>Number(x.cnt)));

  // Trend line
  drawTrend((j.daily||[]).map(x=>x.d),(j.daily||[]).map(x=>Number(x.cnt)));

  // Feed
  const feed=document.getElementById('feed');
  feed.innerHTML = j.recent.length? j.recent.map(r=>`
    <div class="meal">
      <div class="pic">${r.source==='image'?'📸':mealIco[r.meal_type]||'🍽️'}</div>
      <div class="info">
        <b>${esc(r.menu_name)}</b>
        <span>${esc(r.display_name||'ผู้ใช้')} · ${fmt(r.logged_at)}</span>
      </div>
      <span class="tag">${esc(r.meal_type_th)}</span>
    </div>`).join('') : `<div class="empty">ยังไม่มีบันทึกการกิน</div>`;
}

function drawDoughnut(labels,data){
  const ctx=document.getElementById('mealChart');
  if(mealChart) mealChart.destroy();
  if(!data.length){ctx.style.display='none';return;} ctx.style.display='';
  mealChart=new Chart(ctx,{type:'doughnut',
    data:{labels,datasets:[{data,
      backgroundColor:['#e8cd8f','#d9b15a','#a8842f','#7a5e22'],
      borderColor:'rgba(13,11,7,.6)',borderWidth:3,hoverOffset:8}]},
    options:{cutout:'62%',plugins:{legend:{position:'bottom',
      labels:{color:MUTED,font:{family:'Prompt',size:12},padding:14,usePointStyle:true}}}}});
}

function drawTrend(labels,data){
  const ctx=document.getElementById('trendChart');
  if(trendChart) trendChart.destroy();
  const g=ctx.getContext('2d').createLinearGradient(0,0,0,240);
  g.addColorStop(0,'rgba(217,177,90,.42)'); g.addColorStop(1,'rgba(217,177,90,0)');
  trendChart=new Chart(ctx,{type:'line',
    data:{labels:labels.map(fmtDay),datasets:[{data,fill:true,backgroundColor:g,
      borderColor:GOLD,borderWidth:2.5,tension:.4,pointBackgroundColor:GOLD_SOFT,
      pointBorderColor:'#0d0b07',pointRadius:4,pointHoverRadius:6}]},
    options:{plugins:{legend:{display:false}},
      scales:{
        x:{grid:{color:'rgba(217,177,90,.07)'},ticks:{color:MUTED,font:{family:'Prompt'}}},
        y:{beginAtZero:true,grid:{color:'rgba(217,177,90,.07)'},
           ticks:{color:MUTED,precision:0,font:{family:'Prompt'}}}}}});
}

const esc=s=>String(s).replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
function fmt(ts){const d=new Date(ts.replace(' ','T'));return d.toLocaleDateString('th-TH',{day:'numeric',month:'short'})+' '+d.toLocaleTimeString('th-TH',{hour:'2-digit',minute:'2-digit'});}
function fmtDay(ts){const d=new Date(ts);return d.toLocaleDateString('th-TH',{day:'numeric',month:'short'});}

document.getElementById('userSel').addEventListener('change',load);
document.getElementById('daysSel').addEventListener('change',load);
// ดาวน์โหลด CSV ประวัติการกินตามตัวกรองปัจจุบัน
document.getElementById('exportBtn').addEventListener('click',()=>{
  const u=document.getElementById('userSel').value, d=document.getElementById('daysSel').value;
  window.location.href=`export.php?type=meals&days=${d}${u?`&user_id=${u}`:''}`;
});
load();
</script>
</body>
</html>
