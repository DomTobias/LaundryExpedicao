<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Histórico de Pesagem</title>
  <link rel="stylesheet" href="/Views/pesagem/pesagem.css">
  <link href="/Views/vendor/fonts/fonts.css" rel="stylesheet" />
  <style>
    /* ── Filter bar ── */
    .filter-bar {
      background: var(--surface);
      border: 1px solid var(--border);
      border-radius: var(--radius);
      padding: 16px 24px;
      display: flex;
      align-items: center;
      gap: 14px;
      margin-bottom: 20px;
      box-shadow: var(--shadow-card);
      animation: fadeUp .3s ease .06s both;
    }
    .filter-bar label {
      font-size: .85rem;
      font-weight: 600;
      color: var(--text-secondary);
      white-space: nowrap;
    }
    .filter-bar input[type="date"] {
      padding: 9px 14px;
      border-radius: var(--radius-sm);
      border: 1.5px solid var(--border);
      background: var(--primary-xl);
      font-family: 'DM Sans', sans-serif;
      font-size: .875rem;
      color: var(--text-primary);
      outline: none;
      cursor: pointer;
      transition: border-color .15s, box-shadow .15s;
    }
    .filter-bar input[type="date"]:focus {
      border-color: var(--primary);
      box-shadow: 0 0 0 3px rgba(0,164,167,.13);
      background: #fff;
    }
    .filter-divider {
      font-size: .82rem;
      color: var(--text-muted);
      font-weight: 500;
    }
    /* "até" opcional — destaque visual suave */
    #dateTo:placeholder-shown,
    #dateTo:not([value]),
    #dateTo[value=""] {
      border-style: dashed;
      opacity: .7;
    }
    .optional-label {
      font-size: .75rem;
      color: var(--text-muted);
      font-style: italic;
    }
    .btn-filter-clear {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 8px 16px;
      border-radius: var(--radius-sm);
      border: 1.5px solid var(--border);
      background: transparent;
      font-family: 'DM Sans', sans-serif;
      font-size: .845rem;
      font-weight: 600;
      color: var(--text-secondary);
      cursor: pointer;
      transition: all .15s;
      margin-left: auto;
    }
    .btn-filter-clear:hover {
      background: var(--primary-xl);
      border-color: var(--primary);
      color: var(--primary-dd);
    }
    .result-count {
      font-size: .8rem;
      color: var(--text-muted);
    }
    .result-count span {
      font-weight: 700;
      color: var(--primary);
      font-family: 'JetBrains Mono', monospace;
    }

    /* ── Stats bar ── */
    .stats-bar {
      display: flex;
      gap: 12px;
      margin-bottom: 20px;
      animation: fadeUp .3s ease .1s both;
    }
    .stat-pill {
      background: var(--surface);
      border: 1px solid var(--border);
      border-radius: var(--radius);
      padding: 12px 20px;
      display: flex;
      align-items: center;
      gap: 10px;
      flex: 1;
      box-shadow: var(--shadow-card);
    }
    .stat-pill-icon {
      width: 36px; height: 36px;
      border-radius: 9px;
      display: flex; align-items: center; justify-content: center;
      flex-shrink: 0;
    }
    .stat-pill-icon.green  { background: #d1fae5; }
    .stat-pill-icon.blue   { background: #dbeafe; }
    .stat-pill-icon.purple { background: #ede9fe; }
    .stat-pill-info label { display: block; font-size: .75rem; font-weight: 600; color: var(--text-secondary); text-transform: uppercase; letter-spacing: .04em; }
    .stat-pill-info .val  { font-size: 1.05rem; font-weight: 700; color: var(--text-primary); font-family: 'JetBrains Mono', monospace; }

    /* ── Table states ── */
    .td-state {
      text-align: center;
      padding: 52px 20px;
      font-size: .875rem;
      color: var(--text-muted);
    }
    .td-state.error { color: #dc2626; }
  </style>
</head>
<body>

  <!-- ══ HEADER ══ -->
  <div class="header-card">
    <div class="header-left">
      <a href="/pesagem" class="back-btn" aria-label="Voltar">
        <img src="/Views/img/ic_back.svg" width="16" height="16" alt="Voltar" />
      </a>
      <div class="header-title">
        <h1>Histórico de Pesagem</h1>
        <p>Consulte os registros de pesagem por período.</p>
      </div>
    </div>
  </div>

  <!-- ══ FILTER BAR ══ -->
  <div class="filter-bar">
    <img src="/Views/img/ic_calendar.svg" width="18" height="18" alt="" />

    <label for="dateFrom">De</label>
    <input type="date" id="dateFrom" />

    <span class="filter-divider">até</span>
    <input type="date" id="dateTo" />
    <span class="optional-label">(opcional)</span>

    <p class="result-count">Exibindo <span id="countLabel">—</span> registro(s)</p>

    <button class="btn-filter-clear" id="btnClear">
      <img src="/Views/img/ic_close_red.svg" width="13" height="13" alt="" />
      Limpar
    </button>
  </div>

  <!-- ══ STATS BAR ══ -->
  <div class="stats-bar">
    <div class="stat-pill">
      <div class="stat-pill-icon green">
        <img src="/Views/img/ic_weight_green.svg" width="20" height="20" alt="" />
      </div>
      <div class="stat-pill-info">
        <label>Peso Total</label>
        <div class="val" id="statTotal">— kg</div>
      </div>
    </div>
    <div class="stat-pill">
      <div class="stat-pill-icon blue">
        <img src="/Views/img/ic_doc_blue.svg" width="20" height="20" alt="" />
      </div>
      <div class="stat-pill-info">
        <label>Registros</label>
        <div class="val" id="statCount">—</div>
      </div>
    </div>
    <div class="stat-pill">
      <div class="stat-pill-icon purple">
        <img src="/Views/img/ic_clock_purple.svg" width="20" height="20" alt="" />
      </div>
      <div class="stat-pill-info">
        <label>Média de Peso</label>
        <div class="val" id="statMedia">— kg</div>
      </div>
    </div>
  </div>

  <!-- ══ TABLE ══ -->
  <div class="table-card">
    <table>
      <thead>
        <tr>
          <th>ID</th>
          <th>Data</th>
          <th>Hora</th>
          <th>Item</th>
          <th>Cliente</th>
          <th>Kg</th>
        </tr>
      </thead>
      <tbody id="tableBody">
        <tr><td colspan="6" class="td-state">Selecione uma data inicial para começar.</td></tr>
      </tbody>
    </table>
  </div>

  <script>
    // ── Refs ─────────────────────────────────────────────
    const tbody      = document.getElementById('tableBody');
    const inputFrom  = document.getElementById('dateFrom');
    const inputTo    = document.getElementById('dateTo');
    const countLabel = document.getElementById('countLabel');
    const btnClear   = document.getElementById('btnClear');

    // ── Debounce — evita disparar a cada tecla ────────────
    let debounceTimer = null;
    function debounce(fn, ms = 350) {
      clearTimeout(debounceTimer);
      debounceTimer = setTimeout(fn, ms);
    }

    // ── Renderiza tabela ──────────────────────────────────
    function renderRows(rows) {
      countLabel.textContent = rows.length;
      if (!rows.length) {
        tbody.innerHTML = `<tr><td colspan="6" class="td-state">Nenhum registro encontrado para o período selecionado.</td></tr>`;
        return;
      }
      tbody.innerHTML = rows.map(r => `
        <tr>
          <td class="col-id">${r.id}</td>
          <td class="col-date">${r.data}</td>
          <td class="col-time">${r.hora}</td>
          <td><span class="tag">${r.item}</span></td>
          <td class="col-client">${r.cliente}</td>
          <td class="col-kg">${r.kg}</td>
        </tr>
      `).join('');
    }

    // ── Stats ─────────────────────────────────────────────
    async function loadStats(from, to) {
      try {
        const q   = to ? `from=${from}&to=${to}` : `from=${from}`;
        const res = await fetch(`/api/pesagem/stats?${q}`);
        const json = await res.json();
        if (json.success) {
          document.getElementById('statTotal').textContent = json.data.total_kg + ' kg';
          document.getElementById('statCount').textContent = json.data.total_registros;
          document.getElementById('statMedia').textContent = json.data.media_kg + ' kg';
        }
      } catch { /* silencioso */ }
    }

    function resetStats() {
      document.getElementById('statTotal').textContent = '— kg';
      document.getElementById('statCount').textContent = '—';
      document.getElementById('statMedia').textContent = '— kg';
    }

    // ── Busca principal ───────────────────────────────────
    async function buscar() {
      const from = inputFrom.value;
      const to   = inputTo.value;   // pode estar vazio

      // Só "de" é obrigatório
      if (!from) {
        tbody.innerHTML = `<tr><td colspan="6" class="td-state">Selecione uma data inicial para começar.</td></tr>`;
        countLabel.textContent = '—';
        resetStats();
        return;
      }

      tbody.innerHTML = `<tr><td colspan="6" class="td-state">Carregando...</td></tr>`;

      try {
        const q   = to ? `from=${from}&to=${to}` : `from=${from}`;
        const res = await fetch(`/api/pesagem/historico?${q}`);
        const json = await res.json();

        if (json.success) {
          renderRows(json.data);
          loadStats(from, to || null);
        } else {
          tbody.innerHTML = `<tr><td colspan="6" class="td-state error">${json.message}</td></tr>`;
          countLabel.textContent = '0';
          resetStats();
        }
      } catch {
        tbody.innerHTML = `<tr><td colspan="6" class="td-state error">Erro ao comunicar com o servidor.</td></tr>`;
        resetStats();
      }
    }

    // ── Limpar ────────────────────────────────────────────
    function limpar() {
      inputFrom.value        = '';
      inputTo.value          = '';
      countLabel.textContent = '—';
      tbody.innerHTML = `<tr><td colspan="6" class="td-state">Selecione uma data inicial para começar.</td></tr>`;
      resetStats();
    }

    // ── Eventos — disparo automático com debounce ─────────
    inputFrom.addEventListener('change', () => debounce(buscar, 0));
    inputTo.addEventListener('change',   () => debounce(buscar, 0));
    btnClear.addEventListener('click', limpar);

    // ── Init — carrega com hoje como "de" ─────────────────
    inputFrom.value = new Date().toISOString().slice(0, 10);
    buscar();
  </script>
  <script src="/Views/desktop/desktop.js" defer></script>
</body>
</html>