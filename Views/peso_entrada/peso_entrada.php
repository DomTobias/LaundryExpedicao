<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Peso de Entrada</title>
  <link rel="stylesheet" href="/Views/pesagem/pesagem.css"/>
  <link href="/Views/vendor/fonts/fonts.css" rel="stylesheet" />
  <style>
    /* ── Accent stripe âmbar para esta página ── */
    .header-card::before {
      background: linear-gradient(90deg, #f59e0b, #fbbf24, #f59e0b);
    }

    /* ── Botão Adicionar Entrada (âmbar) ── */
    .btn-entrada {
      background: #f59e0b;
      color: #fff;
      box-shadow: 0 2px 8px rgba(245,158,11,.30);
    }
    .btn-entrada:hover {
      background: #d97706;
      box-shadow: 0 4px 14px rgba(245,158,11,.40);
      transform: translateY(-1px);
    }

    /* ── Stat icon âmbar ── */
    .stat-icon.amber { background: #fef3c7; }

    /* ── Badge de observação ── */
    .obs-text {
      font-size: .8rem;
      color: var(--text-secondary);
      font-style: italic;
      max-width: 180px;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .obs-empty { color: var(--text-muted); font-size: .8rem; }
  </style>
</head>
<body>

  <!-- ══ HEADER ══ -->
  <div class="header-card">
    <div class="header-left">
      <a href="pesagem">
        <button class="back-btn" aria-label="Voltar">
          <img src="/Views/img/ic_back.svg" width="16" height="16" alt="Voltar"/>
        </button>
      </a>
      <div class="header-title">
        <h1>Peso de Entrada</h1>
        <p>Registros de peso de entrada por cliente.</p>
      </div>
    </div>
    <div class="header-actions">
      <a href="clientes">
        <button class="btn btn-outline">
          <img src="/Views/img/ic_calendar.svg" width="15" height="15" alt=""/> Clientes
        </button>
      </a>
    </div>
  </div>

  <!-- ══ ACTION BAR ══ -->
  <div class="action-bar">
    <a href="adicionarpesoentrada">
      <button class="btn btn-entrada btn-lg">
        <img src="/Views/img/ic_plus.svg" width="16" height="16" alt=""/> Adicionar Entrada
      </button>
    </a>
  </div>

  <!-- ══ STATS ══ -->
  <div class="stats-grid">
    <div class="stat-card">
      <div class="stat-icon green">
        <img src="/Views/img/ic_scale_green.svg" width="22" height="22" alt=""/>
      </div>
      <div class="stat-info">
        <label>Total Entrada Hoje</label>
        <div class="value" id="statTotal">— kg</div>
      </div>
    </div>
    <div class="stat-card">
      <div class="stat-icon blue">
        <img src="/Views/img/ic_doc_blue.svg" width="22" height="22" alt=""/>
      </div>
      <div class="stat-info">
        <label>Registros Hoje</label>
        <div class="value" id="statCount">—</div>
      </div>
    </div>
    <div class="stat-card">
      <div class="stat-icon amber">
        <img src="/Views/img/ic_scale_yellow.svg" width="22" height="22" alt=""/>
      </div>
      <div class="stat-info">
        <label>Média por Entrada</label>
        <div class="value" id="statMedia">— kg</div>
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
          <th>Cliente</th>
          <th>Peso (kg)</th>
          <th>Observação</th>
          <th>Ações</th>
        </tr>
      </thead>
      <tbody id="tableBody">
        <tr><td colspan="7" class="td-loading">Carregando…</td></tr>
      </tbody>
    </table>
  </div>

  <!-- ══ MODAL — CONFIRMAR EXCLUSÃO ══ -->
  <div class="overlay" id="deleteOverlay">
    <div class="confirm-modal">
      <div class="confirm-icon">
        <svg width="28" height="28" fill="none" stroke="#dc2626" stroke-width="2"
             stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24">
          <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/>
          <line x1="12" y1="9"  x2="12"    y2="13"/>
          <line x1="12" y1="17" x2="12.01" y2="17"/>
        </svg>
      </div>
      <h3 class="confirm-title">Excluir Entrada?</h3>
      <p class="confirm-msg">
        Esta ação não pode ser desfeita.<br>
        Deseja excluir o registro <strong id="deleteIdLabel"></strong>?
      </p>
      <div class="confirm-actions">
        <button class="btn-confirm-stay"  id="deleteCancelBtn">Cancelar</button>
        <button class="btn-confirm-leave" id="deleteConfirmBtn">
          <img src="/Views/img/ic_trash_white.svg" width="14" height="14" alt=""/>
          Sim, excluir
        </button>
      </div>
    </div>
  </div>

  <script>
  'use strict';

  const IC_EDIT   = `<img src="/Views/img/ic_edit_white.svg"  width="17" height="17" alt="Editar"/>`;
  const IC_DELETE = `<img src="/Views/img/ic_trash_white.svg" width="17" height="17" alt="Excluir"/>`;

  const tbody            = document.getElementById('tableBody');
  const deleteOverlay    = document.getElementById('deleteOverlay');
  const deleteIdLabel    = document.getElementById('deleteIdLabel');
  const deleteCancelBtn  = document.getElementById('deleteCancelBtn');
  const deleteConfirmBtn = document.getElementById('deleteConfirmBtn');
  let pendingDeleteId    = null;

  // Data local (evita bug UTC)
  function localDateStr(date = new Date()) {
    const y = date.getFullYear();
    const m = String(date.getMonth() + 1).padStart(2, '0');
    const d = String(date.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
  }

  // ── Renderiza tabela ────────────────────────────────
  function renderRows(rows) {
    if (!rows.length) {
      tbody.innerHTML = `<tr><td colspan="7" class="td-empty">Nenhum registro encontrado para hoje.</td></tr>`;
      return;
    }

    tbody.innerHTML = rows.map(r => {
      const obs = r.observacao
        ? `<span class="obs-text" title="${r.observacao}">${r.observacao}</span>`
        : `<span class="obs-empty">—</span>`;

      const kg = Number(r.peso_kg).toLocaleString('pt-BR', {
        minimumFractionDigits: 2, maximumFractionDigits: 2
      });

      return `
        <tr data-id="${r.id}">
          <td class="col-id">${r.id}</td>
          <td class="col-date">${r.data}</td>
          <td class="col-time">${r.hora}</td>
          <td class="col-client">${r.cliente}</td>
          <td class="col-kg">${kg}</td>
          <td>${obs}</td>
          <td>
            <div class="actions">
              <button class="action-btn edit"   title="Editar"  data-id="${r.id}">${IC_EDIT}</button>
              <button class="action-btn delete" title="Excluir" data-id="${r.id}">${IC_DELETE}</button>
            </div>
          </td>
        </tr>`;
    }).join('');

    tbody.querySelectorAll('.action-btn.edit').forEach(btn =>
      btn.addEventListener('click', () =>
        window.location.href = `/editarpesoentrada?id=${btn.dataset.id}`
      )
    );
    tbody.querySelectorAll('.action-btn.delete').forEach(btn =>
      btn.addEventListener('click', () => openDeleteModal(+btn.dataset.id))
    );
  }

  // ── Carrega registros do dia ────────────────────────
  async function loadRows() {
    try {
      const today = localDateStr();
      const res   = await fetch(`/api/peso-entrada?from=${today}&to=${today}`);
      const json  = await res.json();
      json.success
        ? renderRows(json.data)
        : (tbody.innerHTML = `<tr><td colspan="7" class="td-error">${json.message}</td></tr>`);
    } catch {
      tbody.innerHTML = `<tr><td colspan="7" class="td-error">Erro ao carregar dados.</td></tr>`;
    }
  }

  // ── Carrega stats do dia ────────────────────────────
  async function loadStats() {
    try {
      const today = localDateStr();
      const res   = await fetch(`/api/peso-entrada?from=${today}&to=${today}`);
      const json  = await res.json();
      if (json.success && json.data.length) {
        const total = json.data.reduce((s, r) => s + parseFloat(r.peso_kg), 0);
        const count = json.data.length;
        const fmt   = v => v.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        document.getElementById('statTotal').textContent = fmt(total) + ' kg';
        document.getElementById('statCount').textContent = count;
        document.getElementById('statMedia').textContent = fmt(total / count) + ' kg';
      } else {
        document.getElementById('statTotal').textContent = '0,00 kg';
        document.getElementById('statCount').textContent = '0';
        document.getElementById('statMedia').textContent = '0,00 kg';
      }
    } catch { /* silencioso */ }
  }

  // ── Modal delete ────────────────────────────────────
  function openDeleteModal(id) {
    pendingDeleteId = id;
    deleteIdLabel.textContent = `#${id}`;
    deleteOverlay.classList.add('open');
  }

  deleteCancelBtn.addEventListener('click', () => {
    deleteOverlay.classList.remove('open');
    pendingDeleteId = null;
  });
  deleteOverlay.addEventListener('click', e => {
    if (e.target === deleteOverlay) deleteCancelBtn.click();
  });
  deleteConfirmBtn.addEventListener('click', async () => {
    if (!pendingDeleteId) return;
    deleteConfirmBtn.disabled = true;
    try {
      const res  = await fetch(`/api/peso-entrada/${pendingDeleteId}`, { method: 'DELETE' });
      const json = await res.json();
      if (json.success) {
        deleteOverlay.classList.remove('open');
        pendingDeleteId = null;
        loadRows();
        loadStats();
      } else {
        alert('Erro: ' + json.message);
      }
    } catch {
      alert('Erro de comunicação com o servidor.');
    } finally {
      deleteConfirmBtn.disabled = false;
    }
  });

  // ── Init ────────────────────────────────────────────
  loadRows();
  loadStats();
  </script>

  <script src="/Views/auto_home.js"></script>
  <script src="/Views/desktop/desktop.js" defer></script>
</body>
</html>
