<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Limpeza de Felpas</title>
  <link rel="stylesheet" href="/Views/secagem/add_secagem.css"/>
  <link href="/Views/vendor/fonts/fonts.css" rel="stylesheet" />
  <style>input[type="date"],input[type="time"]{cursor:text;}</style>
</head>
<body>

  <div class="outer-card">
    <div class="page-header">
      <button class="back-btn" id="backBtn">
        <img src="/Views/img/ic_back.svg" width="16" height="16" alt="Voltar"/>
      </button>
      <div class="page-title-wrap">
        <h1>Limpeza de Felpas</h1>
        <p>Registre a limpeza de felpas realizada pelo operador.</p>
      </div>
      <div class="header-spacer"></div>
    </div>

    <div class="form-card">

      <!-- Operador -->
      <div class="field-row">
        <div class="field-icon yellow">
          <img src="/Views/img/ic_user_white.svg" width="20" height="20" alt=""/>
        </div>
        <div class="field-wrap">
          <label>Operador</label>
          <div class="pos-rel pr-input">
            <input type="text" id="operadorLabel" placeholder="Selecione o Operador" readonly/>
            <input type="hidden" id="operadorId"/>
            <span class="arrow-icon">
              <img src="/Views/img/ic_chevron_down.svg" width="16" height="16" alt=""/>
            </span>
          </div>
        </div>
      </div>


      <!-- Secadora -->
      <div class="field-row">
        <div class="field-icon green">
          <img src="/Views/img/ic_tara.svg" width="20" height="20" alt=""/>
        </div>
        <div class="field-wrap">
          <label>Secadora</label>
          <input type="text" id="secadora" placeholder="Toque para selecionar a secadora" readonly/>
        </div>
      </div>

      <!-- Data -->
      <div class="field-row">
        <div class="field-icon green">
          <img src="/Views/img/ic_calendar.svg" width="20" height="20" alt=""/>
        </div>
        <div class="field-wrap">
          <label>Data</label>
          <input type="date" id="dataLimpeza"/>
        </div>
      </div>

      <!-- Hora -->
      <div class="field-row">
        <div class="field-icon yellow">
          <img src="/Views/img/ic_clock.svg" width="20" height="20" alt=""/>
        </div>
        <div class="field-wrap">
          <label>Hora</label>
          <input type="time" id="horaLimpeza" step="60"/>
        </div>
      </div>

      <!-- Botões -->
      <div class="form-actions">
        <button class="btn btn-save" id="btnSalvar">
          <img src="/Views/img/ic_send.svg" width="15" height="15" alt=""/>
          Salvar
        </button>
        <button class="btn btn-cancel" id="btnCancelar">
          <img src="/Views/img/ic_close_white.svg" width="15" height="15" alt=""/>
          Cancelar
        </button>
      </div>
    </div>
  </div>

  <!-- PICKER OVERLAY -->
  <div class="overlay" id="pickerOverlay">
    <div class="picker-modal">
      <div class="picker-top">
        <div class="picker-search-box">
          <img src="/Views/img/ic_search.svg" width="17" height="17" alt=""/>
          <input type="text" id="pickerSearch" placeholder="Buscar operador..."/>
        </div>
        <button class="btn-picker-close" id="pickerClose">
          <img src="/Views/img/ic_close_white.svg" width="18" height="18" alt="Fechar"/>
        </button>
      </div>
      <div class="picker-grid" id="pickerGrid"></div>
    </div>
  </div>

  <!-- NUMPAD OVERLAY (secadora) -->
  <div class="overlay" id="numpadOverlay">
    <div class="numpad-modal">
      <div class="np-header">
        <h3>Número da Secadora</h3>
        <button class="np-close-btn" id="numpadClose">
          <img src="/Views/img/ic_close_red.svg" width="15" height="15" alt="Fechar"/>
        </button>
      </div>
      <div class="np-display">
        <span class="np-val" id="npVal">—</span>
      </div>
      <div class="np-grid">
        <button class="nk" data-k="1">1</button>
        <button class="nk" data-k="2">2</button>
        <button class="nk" data-k="3">3</button>
        <button class="nk" data-k="4">4</button>
        <button class="nk" data-k="5">5</button>
        <button class="nk" data-k="6">6</button>
        <button class="nk" data-k="7">7</button>
        <button class="nk" data-k="8">8</button>
        <button class="nk" data-k="9">9</button>
        <button class="nk nk-c" data-k="C">C</button>
        <button class="nk" data-k="0">0</button>
        <button class="nk" data-k="back">
          <img src="/Views/img/ic_backspace.svg" width="20" height="20" alt="Apagar"/>
        </button>
        <button class="nk nk-ok" id="numpadOk">OK</button>
      </div>
    </div>
  </div>

  <!-- CONFIRM CANCEL -->
  <div class="overlay" id="confirmOverlay">
    <div class="confirm-modal">
      <div class="confirm-icon">
        <svg width="28" height="28" fill="none" stroke="#dc2626" stroke-width="2"
             stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24">
          <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/>
          <line x1="12" y1="9" x2="12" y2="13"/>
          <line x1="12" y1="17" x2="12.01" y2="17"/>
        </svg>
      </div>
      <h3 class="confirm-title">Cancelar registro?</h3>
      <p class="confirm-msg">Os dados preenchidos serão perdidos.<br>Tem certeza?</p>
      <div class="confirm-actions">
        <button class="btn-confirm-stay" id="confirmStay">Continuar editando</button>
        <button class="btn-confirm-leave" id="confirmLeave">
          <img src="/Views/img/ic_close_white.svg" width="14" height="14" alt=""/>
          Sim, cancelar
        </button>
      </div>
    </div>
  </div>

  <script>
  'use strict';

  const $opLbl  = document.getElementById('operadorLabel');
  const $opId   = document.getElementById('operadorId');
  const $data   = document.getElementById('dataLimpeza');
  const $hora   = document.getElementById('horaLimpeza');

  const pOverlay       = document.getElementById('pickerOverlay');
  const confirmOverlay = document.getElementById('confirmOverlay');

  // Data/hora automática, editável
  (function setNow() {
    const now = new Date();
    $data.value = now.toISOString().slice(0, 10);
    $hora.value = now.toTimeString().slice(0, 5);
  })();


  // ── Numpad (secadora) ─────────────────────────────────────────
  const $sec     = document.getElementById('secadora');
  const nOverlay = document.getElementById('numpadOverlay');
  let npVal = '';

  function openNumpad()  { npVal = $sec.value || ''; refreshNp(); nOverlay.classList.add('open'); }
  function closeNumpad() { nOverlay.classList.remove('open'); }
  function refreshNp()   { document.getElementById('npVal').textContent = npVal || '—'; }

  function npInput(k) {
    if (k === 'C')    { npVal = ''; }
    else if (k === 'back') { npVal = npVal.slice(0, -1); }
    else if (/^[0-9]$/.test(k)) { npVal = npVal.length < 3 ? npVal + k : npVal; }
    refreshNp();
  }

  $sec.addEventListener('click', openNumpad);
  document.getElementById('numpadClose').addEventListener('click', closeNumpad);
  nOverlay.addEventListener('click', e => { if (e.target === nOverlay) closeNumpad(); });
  document.querySelectorAll('.nk[data-k]').forEach(btn =>
    btn.addEventListener('click', () => npInput(btn.dataset.k))
  );
  document.addEventListener('keydown', e => {
    if (!nOverlay.classList.contains('open')) return;
    if (e.key === 'Escape') { closeNumpad(); return; }
    if (e.key === 'Enter')  { e.preventDefault(); document.getElementById('numpadOk').click(); return; }
    if (/^[0-9]$/.test(e.key)) { e.preventDefault(); npInput(e.key); }
    if (e.key === 'Backspace')  { e.preventDefault(); npInput('back'); }
  });
  document.getElementById('numpadOk').addEventListener('click', () => {
    $sec.value = npVal;
    closeNumpad();
  });

  // ── Picker de operadores ──────────────────────────────────────
  let pickerData = [];
  const COLORS   = ['ic-green','ic-yellow','ic-purple','ic-blue','ic-teal'];
  const COLOR_MAP = { 'ic-green':'green','ic-yellow':'yellow','ic-purple':'purple','ic-blue':'blue','ic-teal':'teal' };

  async function openPicker() {
    document.getElementById('pickerSearch').value = '';
    document.getElementById('pickerGrid').innerHTML = '<p class="pi-empty">Carregando...</p>';
    pOverlay.classList.add('open');
    try {
      const res  = await fetch('/api/limpeza-felpas/options');
      const json = await res.json();
      pickerData = json.success ? json.operadores : [];
    } catch { pickerData = []; }
    renderPicker('');
  }

  function closePicker() { pOverlay.classList.remove('open'); }

  function renderPicker(search) {
    const grid = document.getElementById('pickerGrid');
    const list = pickerData.filter(o => o.nome.toLowerCase().includes(search.toLowerCase()));
    if (!list.length) { grid.innerHTML = '<p class="pi-empty">Nenhum operador encontrado.</p>'; return; }
    grid.innerHTML = list.map((o, i) => {
      const cls   = COLORS[i % COLORS.length];
      const color = COLOR_MAP[cls];
      return `<div class="pi-card" data-id="${o.id}" data-label="${o.nome}">
        <div class="pi-icon ${cls}"><img src="/Views/img/ic_user_${color}.svg" width="22" height="22" alt=""/></div>
        <div class="pi-text"><strong>${o.nome}</strong><span>Operador</span></div>
      </div>`;
    }).join('');
    grid.querySelectorAll('.pi-card').forEach(card => {
      card.addEventListener('click', () => {
        $opLbl.value = card.dataset.label;
        $opId.value  = card.dataset.id;
        closePicker();
      });
    });
  }

  document.getElementById('pickerClose').addEventListener('click', closePicker);
  pOverlay.addEventListener('click', e => { if (e.target === pOverlay) closePicker(); });
  document.getElementById('pickerSearch').addEventListener('input', e => renderPicker(e.target.value));
  $opLbl.addEventListener('click', openPicker);

  // ── Cancelar ─────────────────────────────────────────────────
  document.getElementById('btnCancelar').addEventListener('click', () => confirmOverlay.classList.add('open'));
  document.getElementById('confirmStay').addEventListener('click',  () => confirmOverlay.classList.remove('open'));
  confirmOverlay.addEventListener('click', e => { if (e.target === confirmOverlay) confirmOverlay.classList.remove('open'); });
  document.getElementById('confirmLeave').addEventListener('click', () => window.location.href = '/limpezafelpas');
  document.getElementById('backBtn').addEventListener('click',      () => window.location.href = '/limpezafelpas');

  // ── Salvar ────────────────────────────────────────────────────
  document.getElementById('btnSalvar').addEventListener('click', async () => {
    if (!$opId.value)    return alert('Selecione o operador.');
    if (!$sec.value)     return alert('Informe o número da secadora.');
    if (!$data.value)    return alert('Informe a data.');
    if (!$hora.value)    return alert('Informe a hora.');

    const payload = {
      id_operador: +$opId.value,
      secadora:    $sec.value,
      data_hora:   `${$data.value} ${$hora.value}:00`,
    };

    try {
      const res  = await fetch('/api/limpeza-felpas', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
      });
      const json = await res.json();
      json.success
        ? window.location.href = '/limpezafelpas'
        : alert('Erro: ' + json.message);
    } catch { alert('Erro de comunicação com o servidor.'); }
  });
  </script>

  <script src="/Views/auto_home.js"></script>
  <script src="/Views/desktop/desktop.js" defer></script>
</body>
</html>