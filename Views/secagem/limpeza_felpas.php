<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Limpeza de Felpas</title>
  <link rel="stylesheet" href="/Views/secagem/secagem.css"/>
  <link href="/Views/vendor/fonts/fonts.css" rel="stylesheet" />
  <style>
    .btn-felpas {
      background: linear-gradient(135deg, #7c3aed, #6d28d9);
      color: #fff;
      box-shadow: 0 2px 8px rgba(124,58,237,.30);
    }
    .btn-felpas:hover {
      background: linear-gradient(135deg, #6d28d9, #5b21b6);
      box-shadow: 0 4px 14px rgba(124,58,237,.40);
      transform: translateY(-1px);
    }
    .header-card::before {
      background: linear-gradient(90deg, #7c3aed, #a78bfa, #7c3aed);
    }
    .stat-icon.purple { background: #ede9fe; }
    .stat-icon.purple img { filter: none; }
  </style>
</head>
<body>

  <!-- ══ HEADER ══ -->
  <div class="header-card">
    <div class="header-left">
      <a href="secagem">
        <button class="back-btn" aria-label="Voltar">
          <img src="/Views/img/ic_back.svg" width="16" height="16" alt="Voltar"/>
        </button>
      </a>
      <div class="header-title">
        <h1>Limpeza de Felpas</h1>
        <p>Registros de limpeza realizados pelos operadores.</p>
      </div>
    </div>
    <div class="header-actions">
      <a href="operadores">
        <button class="btn btn-outline">
          <img src="/Views/img/ic_operators.svg" width="15" height="15" alt=""/> Operadores
        </button>
      </a>
    </div>
  </div>

  <!-- ══ ACTION BAR ══ -->
  <div class="action-bar">
    <a href="cadastrarlimpezafelpas">
      <button class="btn btn-felpas btn-lg">
        <img src="/Views/img/ic_plus.svg" width="16" height="16" alt=""/> Adicionar Limpeza
      </button>
    </a>
  </div>

  <!-- ══ STATS ══ -->
  <div class="stats-grid">
    <div class="stat-card">
      <div class="stat-icon purple">
        <img src="/Views/img/ic_drop_white.svg" width="22" height="22" alt=""/>
      </div>
      <div class="stat-info">
        <label>Limpezas Hoje</label>
        <div class="value" id="statCount">—</div>
      </div>
    </div>
    <div class="stat-card">
      <div class="stat-icon blue">
        <img src="/Views/img/ic_operators.svg" width="22" height="22" alt=""/>
      </div>
      <div class="stat-info">
        <label>Operadores Envolvidos</label>
        <div class="value" id="statOperadores">—</div>
      </div>
    </div>
    <div class="stat-card">
      <div class="stat-icon green">
        <img src="/Views/img/ic_clock.svg" width="22" height="22" alt=""/>
      </div>
      <div class="stat-info">
        <label>Última Limpeza</label>
        <div class="value" id="statUltima" style="font-size:1.1rem;">—</div>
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
          <th>Secadora</th>
          <th>Operador</th>
          <th>Ações</th>
        </tr>
      </thead>
      <tbody id="tableBody">
        <tr><td colspan="5" class="td-state">Carregando...</td></tr>
      </tbody>
    </table>
  </div>

  <!-- ══ MODAL DELETE ══ -->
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
      <h3 class="confirm-title">Excluir Limpeza?</h3>
      <p class="confirm-msg">Esta ação não pode ser desfeita.<br>Deseja excluir o registro <strong id="deleteIdLabel"></strong>?</p>
      <div class="confirm-actions">
        <button class="btn-confirm-stay"  id="deleteCancelBtn">Cancelar</button>
        <button class="btn-confirm-leave" id="deleteConfirmBtn">
          <img src="/Views/img/ic_trash_white.svg" width="14" height="14" alt=""/> Sim, excluir
        </button>
      </div>
    </div>
  </div>

  <script>
  'use strict';

  const IC_DELETE = `<img src="/Views/img/ic_trash_white.svg" width="17" height="17" alt="Excluir"/>`;
  const tbody          = document.getElementById('tableBody');
  const deleteOverlay  = document.getElementById('deleteOverlay');
  const deleteIdLabel  = document.getElementById('deleteIdLabel');
  const deleteCancelBtn  = document.getElementById('deleteCancelBtn');
  const deleteConfirmBtn = document.getElementById('deleteConfirmBtn');
  let pendingId = null;

  // ── Carrega registros ────────────────────────────────────────
  async function loadRows() {
    try {
      const res  = await fetch('/api/limpeza-felpas');
      const json = await res.json();

      if (!json.success || !json.data.length) {
        tbody.innerHTML = '<tr><td colspan="6" class="td-empty">Nenhum registro para hoje.</td></tr>';
        updateStats([]);
        return;
      }

      tbody.innerHTML = json.data.map(r => `
        <tr data-id="${r.id}">
          <td class="col-id">${r.id}</td>
          <td class="col-date">${r.data}</td>
          <td class="col-time">${r.hora}</td>
          <td style="font-family:'JetBrains Mono',monospace;font-size:12px;color:#4a6499;text-align:center;">${r.secadora ?? '—'}</td>
          <td class="col-client">${r.operador}</td>
          <td>
            <div class="actions">
              <button class="action-btn delete" title="Excluir" data-id="${r.id}">${IC_DELETE}</button>
            </div>
          </td>
        </tr>`).join('');

      tbody.querySelectorAll('.action-btn.delete').forEach(btn =>
        btn.addEventListener('click', () => openDelete(+btn.dataset.id))
      );

      updateStats(json.data);
    } catch {
      tbody.innerHTML = '<tr><td colspan="6" class="td-error">Erro ao carregar dados.</td></tr>';
    }
  }

  // ── Stats ────────────────────────────────────────────────────
  function updateStats(rows) {
    document.getElementById('statCount').textContent = rows.length || '0';

    const unicos = new Set(rows.map(r => r.operador)).size;
    document.getElementById('statOperadores').textContent = unicos || '0';

    const ultima = rows.length ? rows[0].hora : '—';
    document.getElementById('statUltima').textContent = ultima;
  }

  // ── Delete ───────────────────────────────────────────────────
  function openDelete(id) {
    pendingId = id;
    deleteIdLabel.textContent = '#' + id;
    deleteOverlay.classList.add('open');
  }

  deleteCancelBtn.addEventListener('click', () => {
    deleteOverlay.classList.remove('open');
    pendingId = null;
  });
  deleteOverlay.addEventListener('click', e => {
    if (e.target === deleteOverlay) deleteCancelBtn.click();
  });
  deleteConfirmBtn.addEventListener('click', async () => {
    if (!pendingId) return;
    deleteConfirmBtn.disabled = true;
    try {
      const res  = await fetch('/api/limpeza-felpas/' + pendingId, { method: 'DELETE' });
      const json = await res.json();
      if (json.success) {
        deleteOverlay.classList.remove('open');
        pendingId = null;
        loadRows();
      } else { alert('Erro: ' + json.message); }
    } catch { alert('Erro de comunicação.'); }
    finally  { deleteConfirmBtn.disabled = false; }
  });

  loadRows();
  </script>

  <script src="/Views/auto_home.js"></script>
  <script src="/Views/desktop/desktop.js" defer></script>
</body>
</html>