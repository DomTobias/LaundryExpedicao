<?php
// Views/dashboard/dashboard.php
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Dashboard · Monitoramento</title>
<link href="/Views/vendor/fonts/fonts.css" rel="stylesheet" />
<style>
  *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
  :root{
    --bg:#0d0f12;--surface:#13161b;--surface2:#1a1e25;
    --border:rgba(255,255,255,.07);--border2:rgba(255,255,255,.12);
    --text:#f0ede8;--muted:#6b7280;--muted2:#9ca3af;
    --blue:#3b82f6;--coral:#f97316;--green:#10b981;
    --purple:#8b5cf6;--amber:#f59e0b;--teal:#06b6d4;
    --blue-d:rgba(59,130,246,.14);--coral-d:rgba(249,115,22,.14);
    --green-d:rgba(16,185,129,.14);--purple-d:rgba(139,92,246,.14);
    --amber-d:rgba(245,158,11,.14);--teal-d:rgba(6,182,212,.14);
  }
  html,body{width:100%;height:100%;background:var(--bg);color:var(--text);font-family:'Syne',sans-serif;overflow:hidden}
  .shell{width:100vw;height:100vh;display:flex;flex-direction:column}

  /* ── HEADER ── */
  .header{display:flex;align-items:center;justify-content:space-between;padding:12px 26px;border-bottom:1px solid var(--border);background:var(--surface);flex-shrink:0;gap:16px}
  .header-left{display:flex;align-items:center;gap:10px}
  .logo-dot{width:9px;height:9px;border-radius:50%;background:var(--blue);box-shadow:0 0 9px var(--blue);animation:pulse 2s ease-in-out infinite}
  @keyframes pulse{0%,100%{opacity:1}50%{opacity:.3}}
  .header-brand{font-size:13px;font-weight:600;letter-spacing:.14em;text-transform:uppercase;color:var(--muted2)}
  .datetime{font-family:'JetBrains Mono',monospace;font-weight:500;color:var(--text);letter-spacing:.04em;text-align:center}
  .datetime .dp{color:var(--muted2);font-size:12px;margin-bottom:2px}
  .datetime .tp{font-size:17px}
  .header-right{display:flex;align-items:center;gap:7px}
  .ctrl-btn{display:flex;align-items:center;justify-content:center;width:36px;height:36px;background:var(--surface2);border:1px solid var(--border2);border-radius:8px;cursor:pointer;color:var(--muted2);transition:all .15s;flex-shrink:0}
  .ctrl-btn:hover{background:var(--border2);color:var(--text)}
  .ctrl-btn svg{width:16px;height:16px}
  .ctrl-btn.pbtn{width:44px}
  .ctrl-btn.pbtn.paused{border-color:var(--blue);color:var(--blue)}
  .indicators{display:flex;align-items:center;gap:5px;padding:0 6px}
  .ind{width:7px;height:7px;border-radius:50%;background:var(--border2);cursor:pointer;transition:all .2s}
  .ind.active{width:22px;border-radius:3px;background:var(--blue)}
  .sync-dot{width:8px;height:8px;border-radius:50%;background:var(--green);flex-shrink:0;transition:background .3s}
  .sync-dot.syncing{background:var(--amber);animation:pulse 1s infinite}
  .sync-dot.error{background:#ef4444}

  /* ── SLIDES ── */
  .slides-viewport{flex:1;overflow:hidden;position:relative}
  .slides-track{display:flex;width:600%;height:100%;transition:transform .5s cubic-bezier(.4,0,.2,1)}
  .slide{width:16.6667%;height:100%;display:flex;flex-direction:column;padding:18px 28px 14px;flex-shrink:0}

  /* ── SLIDE META ── */
  .slide-meta{display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:12px;flex-shrink:0}
  .slide-tag{font-size:11px;font-weight:600;letter-spacing:.14em;text-transform:uppercase;color:var(--muted);margin-bottom:4px}
  .slide-title{font-size:22px;font-weight:700;color:var(--text);line-height:1.2}
  .slide-sub{font-size:13px;color:var(--muted2);margin-top:3px}
  .slide-badge{font-family:'JetBrains Mono',monospace;font-size:12px;padding:4px 10px;border-radius:7px;border:1px solid;white-space:nowrap;font-weight:500;align-self:flex-start}

  /* ── CARDS ── */
  .cards{display:flex;gap:12px;margin-bottom:12px;flex-shrink:0}
  .card{flex:1;background:var(--surface2);border:1px solid var(--border2);border-radius:12px;padding:12px 16px;min-width:0}
  .card-label{font-size:11px;font-weight:500;letter-spacing:.08em;text-transform:uppercase;color:var(--muted);margin-bottom:6px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
  /* ↑ FONTE DOS CARDS AUMENTADA */
  .card-val{font-family:'JetBrains Mono',monospace;font-size:28px;font-weight:500;color:var(--text);white-space:nowrap;line-height:1}
  .card-unit{font-size:14px;color:var(--muted2);margin-left:3px}

  .card.accent-blue  {border-color:rgba(59,130,246,.35); background:rgba(59,130,246,.07)}  .card.accent-blue  .card-val{color:var(--blue)}
  .card.accent-coral {border-color:rgba(249,115,22,.35); background:rgba(249,115,22,.07)}  .card.accent-coral .card-val{color:var(--coral)}
  .card.accent-green {border-color:rgba(16,185,129,.35); background:rgba(16,185,129,.07)}  .card.accent-green .card-val{color:var(--green)}
  .card.accent-amber {border-color:rgba(245,158,11,.35); background:rgba(245,158,11,.07)}  .card.accent-amber .card-val{color:var(--amber)}
  .card.accent-purple{border-color:rgba(139,92,246,.35); background:rgba(139,92,246,.07)}  .card.accent-purple .card-val{color:var(--purple)}
  .card.accent-teal  {border-color:rgba(6,182,212,.35);  background:rgba(6,182,212,.07)}   .card.accent-teal  .card-val{color:var(--teal)}
  .card.accent-red   {border-color:rgba(239,68,68,.35);  background:rgba(239,68,68,.07)}   .card.accent-red   .card-val{color:#ef4444}

  /* ── LEGEND ── */
  .legend{display:flex;gap:18px;margin-bottom:10px;font-size:13px;color:var(--muted2);flex-shrink:0}
  .legend span{display:flex;align-items:center;gap:6px}
  .ldot{width:11px;height:11px;border-radius:2px;flex-shrink:0}

  /* ── CHART ── */
  .chart-wrap{position:relative;flex:1;min-height:0}
  .chart-wrap canvas{position:absolute;inset:0;width:100%!important;height:100%!important}

  /* ── PROGRESS ── */
  .progress-bar{height:2px;background:var(--border);flex-shrink:0;margin-top:10px;border-radius:2px;overflow:hidden}
  .progress-fill{height:100%;background:var(--blue);border-radius:2px;transition:width .1s linear}

  /* ── FOOTER ── */
  .footer{display:flex;align-items:center;justify-content:center;padding:8px 24px;border-top:1px solid var(--border);background:var(--surface);flex-shrink:0;gap:10px}
  .footer-txt{font-family:'JetBrains Mono',monospace;font-size:12px;color:var(--muted)}
  .footer-txt b{color:var(--muted2)}
  .sep{color:var(--border2);font-size:12px;font-family:'JetBrains Mono',monospace}
  /* ── SLIDE 6 — Tabela saldo ── */
  .s6-table-wrap{flex:1;overflow-y:auto;min-height:0;border-radius:10px;border:1px solid var(--border2);margin-bottom:10px;}
  .s6-table-wrap::-webkit-scrollbar{width:4px}.s6-table-wrap::-webkit-scrollbar-thumb{background:#2a2e38;border-radius:4px}
  .s6-table{width:100%;border-collapse:collapse;}
  .s6-table thead th{position:sticky;top:0;z-index:1;background:#1a1e25;padding:10px 14px;text-align:left;font-size:11px;font-weight:600;letter-spacing:.1em;text-transform:uppercase;color:var(--muted);border-bottom:1px solid var(--border2);white-space:nowrap;}
  .s6-table thead th:not(:first-child){text-align:right;}
  .s6-table tbody tr{border-bottom:1px solid rgba(255,255,255,.04);transition:background .1s;}
  .s6-table tbody tr:last-child{border-bottom:none;}
  .s6-table tbody tr:hover{background:rgba(255,255,255,.03);}
  .s6-table tbody td{padding:11px 14px;font-family:'JetBrains Mono',monospace;font-size:13px;white-space:nowrap;}
  .s6-table tbody td:not(:first-child){text-align:right;}
  .s6-cli{font-family:'Syne',sans-serif;font-size:13px;color:var(--muted2);}
  .s6-ent{color:#06b6d4;}
  .s6-pes{color:#3b82f6;}
  .s6-pos{color:#10b981;font-weight:600;}
  .s6-neg{color:#ef4444;font-weight:600;}
  .s6-zer{color:var(--muted);}
  .s6-bdg{display:inline-flex;align-items:center;font-size:10px;font-weight:600;font-family:'Syne',sans-serif;letter-spacing:.06em;padding:3px 10px;border-radius:20px;text-transform:uppercase;}
  .s6-bdg.ok  {background:rgba(16,185,129,.12); color:#10b981;border:1px solid rgba(16,185,129,.3);}
  .s6-bdg.dev {background:rgba(239,68,68,.12);  color:#ef4444;border:1px solid rgba(239,68,68,.3);}
  .s6-bdg.zer {background:rgba(107,114,128,.12);color:var(--muted);border:1px solid rgba(107,114,128,.3);}
  .s6-empty{text-align:center;padding:32px;color:var(--muted);font-family:'Syne',sans-serif;font-size:13px;letter-spacing:.04em;}
</style>
</head>
<body>
<div class="shell">

  <div class="header">
    <div class="header-left">
      <div class="logo-dot"></div>
      <span class="header-brand">Monitoramento</span>
    </div>
    <div class="datetime">
      <div class="dp" id="dt-date">—</div>
      <div class="tp" id="dt-time">--:--:--</div>
    </div>
    <div class="header-right">
      <div class="sync-dot" id="sync-dot" title="Sincronização"></div>
      <div class="indicators" id="indicators"></div>
      <button class="ctrl-btn" title="Anterior" onclick="manual(-1)">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"/></svg>
      </button>
      <button class="ctrl-btn pbtn" id="pauseBtn" title="Pausar/Retomar" onclick="togglePause()">
        <svg id="pause-icon" viewBox="0 0 24 24" fill="currentColor"><rect x="6" y="4" width="4" height="16"/><rect x="14" y="4" width="4" height="16"/></svg>
      </button>
      <button class="ctrl-btn" title="Próximo" onclick="manual(1)">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
      </button>
    </div>
  </div>

  <div class="slides-viewport">
    <div class="slides-track" id="track">

      <!-- SLIDE 1 — Últimos 7 dias -->
      <div class="slide">
        <div class="slide-meta">
          <div>
            <div class="slide-tag">Visão geral · 01/06</div>
            <div class="slide-title">Últimos 7 dias</div>
            <div class="slide-sub">Volume realizado · data e dia da semana</div>
          </div>
          <div class="slide-badge" style="background:var(--blue-d);border-color:var(--blue);color:var(--blue)">Barras</div>
        </div>
        <div class="cards">
          <div class="card accent-blue"><div class="card-label">Total kg</div><div class="card-val" id="s1-total">—<span class="card-unit">kg</span></div></div>
          <div class="card"><div class="card-label">Registros</div><div class="card-val" id="s1-reg">—</div></div>
          <div class="card"><div class="card-label">Média / dia</div><div class="card-val" id="s1-med">—<span class="card-unit">kg</span></div></div>
        </div>
        <div class="legend"><span><span class="ldot" style="background:#3b82f6"></span>Realizado (kg)</span></div>
        <div class="chart-wrap"><canvas id="c1"></canvas></div>
        <div class="progress-bar"><div class="progress-fill" id="prog0"></div></div>
      </div>

      <!-- SLIDE 2 — 1º Turno pico -->
      <div class="slide">
        <div class="slide-meta">
          <div>
            <div class="slide-tag">Pico · 1º Turno · 02/06</div>
            <div class="slide-title">06:00 → 14:20</div>
            <div class="slide-sub">Demanda de pico — período matutino</div>
          </div>
          <div class="slide-badge" style="background:var(--coral-d);border-color:var(--coral);color:var(--coral)">1º Turno</div>
        </div>
        <div class="cards">
          <div class="card accent-coral"><div class="card-label">Total kg</div><div class="card-val" id="s2-total">—<span class="card-unit">kg</span></div></div>
          <div class="card"><div class="card-label">Registros</div><div class="card-val" id="s2-reg">—</div></div>
          <div class="card"><div class="card-label">Média</div><div class="card-val" id="s2-med">—<span class="card-unit">kg</span></div></div>
        </div>
        <div class="legend"><span><span class="ldot" style="background:#f97316"></span>Pico máximo (kg)</span></div>
        <div class="chart-wrap"><canvas id="c2"></canvas></div>
        <div class="progress-bar"><div class="progress-fill" id="prog1"></div></div>
      </div>

      <!-- SLIDE 3 — 2º Turno pico -->
      <div class="slide">
        <div class="slide-meta">
          <div>
            <div class="slide-tag">Pico · 2º Turno · 03/06</div>
            <div class="slide-title">14:20 → 23:00</div>
            <div class="slide-sub">Demanda de pico — período noturno</div>
          </div>
          <div class="slide-badge" style="background:var(--green-d);border-color:var(--green);color:var(--green)">2º Turno</div>
        </div>
        <div class="cards">
          <div class="card accent-green"><div class="card-label">Total kg</div><div class="card-val" id="s3-total">—<span class="card-unit">kg</span></div></div>
          <div class="card"><div class="card-label">Registros</div><div class="card-val" id="s3-reg">—</div></div>
          <div class="card"><div class="card-label">Média</div><div class="card-val" id="s3-med">—<span class="card-unit">kg</span></div></div>
        </div>
        <div class="legend"><span><span class="ldot" style="background:#10b981"></span>Pico máximo (kg)</span></div>
        <div class="chart-wrap"><canvas id="c3"></canvas></div>
        <div class="progress-bar"><div class="progress-fill" id="prog2"></div></div>
      </div>

      <!-- SLIDE 4 — Dobra vs Lençol 1º Turno -->
      <div class="slide">
        <div class="slide-meta">
          <div>
            <div class="slide-tag">Peso por Item · 1º Turno · 04/06</div>
            <div class="slide-title">Dobra vs Lençol — 06:00→14:20</div>
            <div class="slide-sub">Comparação de peso por item · período matutino</div>
          </div>
          <div class="slide-badge" style="background:var(--amber-d);border-color:var(--amber);color:var(--amber)">Peso kg</div>
        </div>
        <div class="cards">
          <div class="card accent-amber"><div class="card-label">Total Dobra</div><div class="card-val" id="s4-dobra">—<span class="card-unit">kg</span></div></div>
          <div class="card accent-blue"><div class="card-label">Total Lençol</div><div class="card-val" id="s4-lencol">—<span class="card-unit">kg</span></div></div>
        </div>
        <div class="legend">
          <span><span class="ldot" style="background:#f59e0b"></span>Dobra</span>
          <span><span class="ldot" style="background:#3b82f6"></span>Lençol</span>
        </div>
        <div class="chart-wrap"><canvas id="c4"></canvas></div>
        <div class="progress-bar"><div class="progress-fill" id="prog3"></div></div>
      </div>

      <!-- SLIDE 5 — Dobra vs Lençol 2º Turno -->
      <div class="slide">
        <div class="slide-meta">
          <div>
            <div class="slide-tag">Peso por Item · 2º Turno · 05/06</div>
            <div class="slide-title">Dobra vs Lençol — 14:20→23:00</div>
            <div class="slide-sub">Comparação de peso por item · período noturno</div>
          </div>
          <div class="slide-badge" style="background:var(--purple-d);border-color:var(--purple);color:var(--purple)">Peso kg</div>
        </div>
        <div class="cards">
          <div class="card accent-amber"><div class="card-label">Total Dobra</div><div class="card-val" id="s5-dobra">—<span class="card-unit">kg</span></div></div>
          <div class="card accent-purple"><div class="card-label">Total Lençol</div><div class="card-val" id="s5-lencol">—<span class="card-unit">kg</span></div></div>
        </div>
        <div class="legend">
          <span><span class="ldot" style="background:#f59e0b"></span>Dobra</span>
          <span><span class="ldot" style="background:#8b5cf6"></span>Lençol</span>
        </div>
        <div class="chart-wrap"><canvas id="c5"></canvas></div>
        <div class="progress-bar"><div class="progress-fill" id="prog4"></div></div>
      </div>

      <!-- SLIDE 6 — Saldo por Cliente: tabela -->
      <div class="slide">
        <div class="slide-meta">
          <div>
            <div class="slide-tag">Entrada vs Pesado · 06/06</div>
            <div class="slide-title">Saldo por Cliente — Hoje</div>
            <div class="slide-sub">Peso de entrada registrado vs peso pesado do dia</div>
          </div>
          <div class="slide-badge" style="background:var(--teal-d);border-color:var(--teal);color:var(--teal)">Entrada</div>
        </div>
        <div class="cards">
          <div class="card accent-teal"><div class="card-label">Total Entrada</div><div class="card-val" id="s6-entrada">—<span class="card-unit">kg</span></div></div>
          <div class="card accent-blue"><div class="card-label">Total Pesado</div><div class="card-val" id="s6-pesado">—<span class="card-unit">kg</span></div></div>
          <div class="card" id="s6-saldo-card"><div class="card-label">Saldo</div><div class="card-val" id="s6-saldo">—<span class="card-unit">kg</span></div></div>
        </div>
        <div class="s6-table-wrap">
          <table class="s6-table">
            <thead>
              <tr>
                <th>Cliente</th>
                <th>Entrada (kg)</th>
                <th>Pesado (kg)</th>
                <th>Saldo (kg)</th>
                <th>Situação</th>
              </tr>
            </thead>
            <tbody id="s6-tbody">
              <tr><td colspan="5" class="s6-empty">Carregando...</td></tr>
            </tbody>
          </table>
        </div>
        <div class="progress-bar"><div class="progress-fill" id="prog5"></div></div>
      </div>

    </div>
  </div>

  <div class="footer">
    <span class="footer-txt">Rotação <b>15s</b> · direita</span>
    <span class="sep">|</span>
    <span class="footer-txt" id="footer-slide">Slide <b>1</b> de <b>6</b></span>
    <span class="sep">|</span>
    <span class="footer-txt" id="footer-sync">Aguardando dados...</span>
  </div>
</div>

<script src="/Views/vendor/js/chart.umd.js"></script>
<script src="/Views/vendor/js/chartjs-plugin-datalabels.min.js"></script>
<script>
const DATA_URL       = '/sistema/dashboard/data';
const REFRESH_MS     = 60_000;
const SLIDE_DURATION = 15_000;
const TICK_MS        = 100;
const TOTAL          = 6;

// ── Relógio ───────────────────────────────────────────────────
function updateClock() {
  const n = new Date();
  document.getElementById('dt-date').textContent =
    n.toLocaleDateString('pt-BR', {weekday:'long', day:'2-digit', month:'2-digit', year:'numeric'});
  document.getElementById('dt-time').textContent = n.toLocaleTimeString('pt-BR');
}
updateClock();
setInterval(updateClock, 1000);

// ── Slide machine ─────────────────────────────────────────────
let current = 0, paused = false, elapsed = 0, slideTicker = null;
const track        = document.getElementById('track');
const indContainer = document.getElementById('indicators');
const pauseBtn     = document.getElementById('pauseBtn');
const pauseIcon    = document.getElementById('pause-icon');
const footerSlide  = document.getElementById('footer-slide');

for (let i = 0; i < TOTAL; i++) {
  const d = document.createElement('div');
  d.className = 'ind' + (i === 0 ? ' active' : '');
  d.onclick = () => goTo(i);
  indContainer.appendChild(d);
}

function goTo(idx) {
  current = ((idx % TOTAL) + TOTAL) % TOTAL;
  track.style.transform = `translateX(-${current * (100 / TOTAL)}%)`;
  document.querySelectorAll('.ind').forEach((d, i) => d.classList.toggle('active', i === current));
  document.querySelectorAll('.progress-fill').forEach(p => p.style.width = '0%');
  footerSlide.innerHTML = `Slide <b>${current + 1}</b> de <b>${TOTAL}</b>`;
  elapsed = 0;
}

function manual(dir) { goTo(current + dir); if (!paused) resetSlideTicker(); }

function togglePause() {
  paused = !paused;
  pauseBtn.classList.toggle('paused', paused);
  pauseIcon.innerHTML = paused
    ? '<polygon points="5,3 19,12 5,21"/>'
    : '<rect x="6" y="4" width="4" height="16"/><rect x="14" y="4" width="4" height="16"/>';
  if (!paused) resetSlideTicker(); else clearInterval(slideTicker);
}

function resetSlideTicker() {
  clearInterval(slideTicker);
  slideTicker = setInterval(() => {
    elapsed += TICK_MS;
    const pct  = Math.min((elapsed / SLIDE_DURATION) * 100, 100);
    const prog = document.getElementById('prog' + current);
    if (prog) prog.style.width = pct + '%';
    if (elapsed >= SLIDE_DURATION) { elapsed = 0; goTo(current + 1); }
  }, TICK_MS);
}

goTo(0);
resetSlideTicker();

// ── Chart.js defaults ─────────────────────────────────────────
Chart.register(ChartDataLabels);

const GRID = { color: 'rgba(255,255,255,0.05)', lineWidth: .5 };
// ↑ FONTE DOS EIXOS AUMENTADA
const TS   = { color: '#9ca3af', font: { size: 12, family: 'JetBrains Mono,monospace' } };
const DL   = {
  display: true, anchor: 'end', align: 'top', offset: 4, clamp: true,
  font: { family: 'JetBrains Mono,monospace', size: 13, weight: '600' },
  borderRadius: 3, padding: { top: 3, bottom: 3, left: 5, right: 5 },
  formatter: v => v > 0 ? v + ' kg' : ''
};
const SCALES = {
  x: { grid: GRID, ticks: { ...TS, autoSkip: true, maxTicksLimit: 10, maxRotation: 45 }, border: { color: 'rgba(255,255,255,.07)' } },
  y: { grid: GRID, ticks: { ...TS, callback: v => v + ' kg' }, border: { dash: [4, 4], color: 'transparent' } }
};
const TT = (extraCb) => ({
  backgroundColor: '#1a1e25', borderColor: 'rgba(255,255,255,.12)', borderWidth: 1,
  titleFont: { family: 'Syne,sans-serif', size: 13 },
  bodyFont:  { family: 'JetBrains Mono,monospace', size: 12 },
  callbacks: { label: ctx => ' ' + ctx.dataset.label + ': ' + ctx.parsed.y + ' kg', ...(extraCb || {}) }
});

// ── Charts (criados uma vez, atualizados sem recriar) ─────────

const C1 = new Chart(document.getElementById('c1'), {
  type: 'bar',
  data: { labels: [], datasets: [{ label: 'Realizado', data: [], backgroundColor: [], borderColor: '#3b82f6', borderWidth: 1, borderRadius: 6, barPercentage: .58 }] },
  options: {
    responsive: true, maintainAspectRatio: false, animation: { duration: 400 },
    layout: { padding: { top: 28 } },
    plugins: {
      legend: { display: false }, tooltip: TT(),
      datalabels: { ...DL, color: '#f0ede8', backgroundColor: 'rgba(59,130,246,.22)' }
    },
    scales: {
      x: { grid: GRID, ticks: { ...TS, maxRotation: 10, autoSkip: false }, border: { color: 'rgba(255,255,255,.07)' } },
      y: { grid: GRID, ticks: { ...TS, callback: v => v + ' kg' }, border: { dash: [4,4], color: 'transparent' } }
    }
  }
});

const C2 = new Chart(document.getElementById('c2'), {
  type: 'line',
  data: { labels: [], datasets: [{ label: 'Pico máximo', data: [], borderColor: '#f97316', backgroundColor: 'rgba(249,115,22,.12)', fill: true, tension: .42, pointRadius: 5, pointHoverRadius: 8, pointBackgroundColor: '#f97316', borderWidth: 2.5 }] },
  options: { responsive: true, maintainAspectRatio: false, animation: { duration: 400 }, layout: { padding: { top: 24 } }, plugins: { legend: { display: false }, tooltip: TT({ label: ctx => ' Pico: ' + ctx.parsed.y + ' kg' }), datalabels: { ...DL, color: '#fde3cc', backgroundColor: 'rgba(249,115,22,.22)' } }, scales: SCALES }
});

const C3 = new Chart(document.getElementById('c3'), {
  type: 'line',
  data: { labels: [], datasets: [{ label: 'Pico máximo', data: [], borderColor: '#10b981', backgroundColor: 'rgba(16,185,129,.12)', fill: true, tension: .42, pointRadius: 5, pointHoverRadius: 8, pointBackgroundColor: '#10b981', borderWidth: 2.5 }] },
  options: { responsive: true, maintainAspectRatio: false, animation: { duration: 400 }, layout: { padding: { top: 24 } }, plugins: { legend: { display: false }, tooltip: TT({ label: ctx => ' Pico: ' + ctx.parsed.y + ' kg' }), datalabels: { ...DL, color: '#bbf7e0', backgroundColor: 'rgba(16,185,129,.22)' } }, scales: SCALES }
});

const C4 = new Chart(document.getElementById('c4'), {
  type: 'line',
  data: { labels: [], datasets: [
    { label: 'Dobra',  data: [], borderColor: '#f59e0b', backgroundColor: 'rgba(245,158,11,.1)',  fill: true, tension: .42, pointRadius: 5, pointHoverRadius: 8, pointBackgroundColor: '#f59e0b', borderWidth: 2.5, datalabels: { ...DL, color: '#fde68a', backgroundColor: 'rgba(245,158,11,.25)', formatter: v => v > 0 ? v + ' kg' : '' } },
    { label: 'Lençol', data: [], borderColor: '#3b82f6', backgroundColor: 'rgba(59,130,246,.08)', fill: true, tension: .42, pointRadius: 5, pointHoverRadius: 8, pointBackgroundColor: '#3b82f6', borderWidth: 2.5, datalabels: { ...DL, color: '#bfdbfe', backgroundColor: 'rgba(59,130,246,.25)', formatter: v => v > 0 ? v + ' kg' : '' } }
  ]},
  options: { responsive: true, maintainAspectRatio: false, animation: { duration: 400 }, layout: { padding: { top: 24 } }, plugins: { legend: { display: false }, tooltip: TT() }, scales: SCALES }
});

const C5 = new Chart(document.getElementById('c5'), {
  type: 'line',
  data: { labels: [], datasets: [
    { label: 'Dobra',  data: [], borderColor: '#f59e0b', backgroundColor: 'rgba(245,158,11,.1)',   fill: true, tension: .42, pointRadius: 5, pointHoverRadius: 8, pointBackgroundColor: '#f59e0b', borderWidth: 2.5, datalabels: { ...DL, color: '#fde68a', backgroundColor: 'rgba(245,158,11,.25)',  formatter: v => v > 0 ? v + ' kg' : '' } },
    { label: 'Lençol', data: [], borderColor: '#8b5cf6', backgroundColor: 'rgba(139,92,246,.08)', fill: true, tension: .42, pointRadius: 5, pointHoverRadius: 8, pointBackgroundColor: '#8b5cf6', borderWidth: 2.5, datalabels: { ...DL, color: '#e9d5ff', backgroundColor: 'rgba(139,92,246,.25)', formatter: v => v > 0 ? v + ' kg' : '' } }
  ]},
  options: { responsive: true, maintainAspectRatio: false, animation: { duration: 400 }, layout: { padding: { top: 24 } }, plugins: { legend: { display: false }, tooltip: TT() }, scales: SCALES }
});

// ── G6 — Tabela Saldo por Cliente ────────────────────────────
function applyG6(g) {
  setCard('s6-entrada', g.total_entrada, 'kg');
  setCard('s6-pesado',  g.total_pesado,  'kg');

  const saldo     = g.saldo;
  const saldoEl   = document.getElementById('s6-saldo');
  const saldoCard = document.getElementById('s6-saldo-card');
  saldoEl.innerHTML = (saldo >= 0 ? '+' : '') + saldo + '<span class="card-unit">kg</span>';
  saldoCard.className = 'card ' + (saldo > 0 ? 'accent-green' : saldo < 0 ? 'accent-red' : '');

  const tbody = document.getElementById('s6-tbody');
  if (!g.rows || !g.rows.length) {
    tbody.innerHTML = '<tr><td colspan="5" class="s6-empty">Nenhum dado para hoje.</td></tr>';
    return;
  }

  const fmt = v => Number(v).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

  tbody.innerHTML = g.rows.map(r => {
    const s    = parseFloat(r.saldo);
    const sCls = s > 0 ? 's6-pos' : s < 0 ? 's6-neg' : 's6-zer';
    const sign = s > 0 ? '+' : '';
    const badge = s > 0
      ? '<span class="s6-bdg ok">Quitado</span>'
      : s < 0
        ? '<span class="s6-bdg dev">Devendo</span>'
        : '<span class="s6-bdg zer">Zerado</span>';

    return `<tr>
      <td class="s6-cli">${r.cliente}</td>
      <td class="s6-ent">${fmt(r.entrada_kg)}</td>
      <td class="s6-pes">${fmt(r.pesado_kg)}</td>
      <td class="${sCls}">${sign}${fmt(s)}</td>
      <td>${badge}</td>
    </tr>`;
  }).join('');
}

function setCard(id, val, unit) {
  const el = document.getElementById(id);
  if (!el) return;
  el.innerHTML = val + (unit ? `<span class="card-unit">${unit}</span>` : '');
}

function applyG1(g) {
  setCard('s1-total', g.total_kg,        'kg');
  setCard('s1-reg',   g.total_registros       );
  setCard('s1-med',   g.media_kg,        'kg');
  C1.data.labels = g.labels;
  C1.data.datasets[0].data = g.data;
  C1.data.datasets[0].backgroundColor = g.data.map((_, i) =>
    i === g.data.length - 1 ? '#3b82f6' : 'rgba(59,130,246,.42)'
  );
  C1.update('active');
}

function applyG2(g) {
  setCard('s2-total', g.total_kg, 'kg');
  setCard('s2-reg',   g.total_registros);
  setCard('s2-med',   g.media_kg, 'kg');
  C2.data.labels = g.labels; C2.data.datasets[0].data = g.data; C2.update('active');
}

function applyG3(g) {
  setCard('s3-total', g.total_kg, 'kg');
  setCard('s3-reg',   g.total_registros);
  setCard('s3-med',   g.media_kg, 'kg');
  C3.data.labels = g.labels; C3.data.datasets[0].data = g.data; C3.update('active');
}

function applyG4(g) {
  setCard('s4-dobra',  g.total_dobra,  'kg');
  setCard('s4-lencol', g.total_lencol, 'kg');
  C4.data.labels = g.labels;
  C4.data.datasets[0].data = g.dobra;
  C4.data.datasets[1].data = g.lencol;
  C4.update('active');
}

function applyG5(g) {
  setCard('s5-dobra',  g.total_dobra,  'kg');
  setCard('s5-lencol', g.total_lencol, 'kg');
  C5.data.labels = g.labels;
  C5.data.datasets[0].data = g.dobra;
  C5.data.datasets[1].data = g.lencol;
  C5.update('active');
}



// ── Fetch silencioso ──────────────────────────────────────────
const syncDot    = document.getElementById('sync-dot');
const footerSync = document.getElementById('footer-sync');

async function fetchData() {
  syncDot.className = 'sync-dot syncing';
  try {
    const res  = await fetch(DATA_URL + '?t=' + Date.now());
    if (!res.ok) throw new Error('HTTP ' + res.status);
    const json = await res.json();
    if (json.status !== 'ok') throw new Error(json.message || 'Erro desconhecido');
    const d = json.data;
    if (d.g1) applyG1(d.g1);
    if (d.g2) applyG2(d.g2);
    if (d.g3) applyG3(d.g3);
    if (d.g4) applyG4(d.g4);
    if (d.g5) applyG5(d.g5);
    if (d.g6) applyG6(d.g6);
    syncDot.className = 'sync-dot';
    footerSync.innerHTML = 'Atualizado às <b>' + new Date().toLocaleTimeString('pt-BR') + '</b>';
  } catch (err) {
    syncDot.className = 'sync-dot error';
    footerSync.innerHTML = '<span style="color:#ef4444">Erro ao buscar dados</span>';
    console.error('[Dashboard]', err);
  }
}

fetchData();
setInterval(fetchData, REFRESH_MS);
</script>
  <script src="/Views/desktop/desktop.js" defer></script>
</body>
</html>