<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Tara</title>
  <link rel="stylesheet" href="/Views/others/others.css">
  <link href="/Views/vendor/fonts/fonts.css" rel="stylesheet" />
  <style>
    .overlay { display:none; position:fixed; inset:0; z-index:999; background:rgba(0,0,0,.45); backdrop-filter:blur(3px); align-items:center; justify-content:center; }
    .overlay.open { display:flex; }
    .modal { background:#fff; border-radius:16px; width:100%; max-width:440px; padding:28px 24px 22px; box-shadow:0 20px 60px rgba(0,0,0,.18); animation:modalIn .2s ease; }
    @keyframes modalIn { from{opacity:0;transform:scale(.93) translateY(10px)} to{opacity:1;transform:scale(1) translateY(0)} }
    .modal-header { display:flex; align-items:flex-start; justify-content:space-between; margin-bottom:20px; }
    .modal-header-left { display:flex; align-items:center; gap:12px; }
    .modal-icon { width:40px; height:40px; border-radius:10px; background:#d1fae5; display:flex; align-items:center; justify-content:center; }
    .modal-header h2 { margin:0; font-size:1rem; font-weight:700; color:#111; }
    .modal-header p  { margin:0; font-size:.8rem; color:#6b7280; }
    .modal-close { width:32px; height:32px; border-radius:8px; border:1.5px solid #fecaca; background:#fff5f5; cursor:pointer; display:flex; align-items:center; justify-content:center; }
    .form-group { margin-bottom:18px; }
    .form-group label { display:block; font-size:.82rem; font-weight:600; color:#374151; margin-bottom:6px; }
    .input-suffix-wrap { position:relative; display:flex; align-items:center; }
    .input-suffix-wrap input { width:100%; padding:10px 46px 10px 14px; border-radius:8px; border:1.5px solid #e5e7eb; font-family:'JetBrains Mono',monospace; font-size:.95rem; color:#111; outline:none; transition:border-color .15s,box-shadow .15s; box-sizing:border-box; }
    .input-suffix-wrap input:focus { border-color:#0d9488; box-shadow:0 0 0 3px rgba(13,148,136,.12); }
    .input-suffix-wrap input.error { border-color:#ef4444; }
    .input-suffix-wrap .suffix { position:absolute; right:14px; font-size:.8rem; font-weight:700; color:#6b7280; pointer-events:none; }
    .hint { font-size:.75rem; color:#9ca3af; margin-top:4px; }
    .modal-actions { display:flex; gap:10px; margin-top:6px; }
    .btn-modal-cancel { flex:1; padding:10px; border-radius:8px; border:1.5px solid #e5e7eb; background:transparent; font-family:'DM Sans',sans-serif; font-size:.875rem; font-weight:600; color:#374151; cursor:pointer; }
    .btn-modal-cancel:hover { background:#f3f4f6; }
    .btn-modal-save { flex:1; padding:10px; border-radius:8px; border:none; background:#0d9488; font-family:'DM Sans',sans-serif; font-size:.875rem; font-weight:600; color:#fff; cursor:pointer; display:flex; align-items:center; justify-content:center; gap:6px; transition:background .15s; }
    .btn-modal-save:hover    { background:#0f766e; }
    .btn-modal-save:disabled { opacity:.6; cursor:not-allowed; }
    .confirm-modal { background:#fff; border-radius:16px; padding:32px 28px 24px; width:100%; max-width:400px; box-shadow:0 20px 60px rgba(0,0,0,.18); display:flex; flex-direction:column; align-items:center; gap:12px; animation:modalIn .2s ease; }
    .confirm-icon { width:56px; height:56px; border-radius:50%; background:#fef2f2; display:flex; align-items:center; justify-content:center; }
    .confirm-title { margin:0; font-size:1.1rem; font-weight:700; color:#111; }
    .confirm-msg   { margin:0; font-size:.875rem; color:#6b7280; text-align:center; line-height:1.6; }
    .confirm-actions { display:flex; gap:10px; margin-top:8px; width:100%; }
    .btn-confirm-stay  { flex:1; padding:10px 0; border-radius:8px; border:1.5px solid #e5e7eb; background:transparent; font-family:'DM Sans',sans-serif; font-size:.875rem; font-weight:600; color:#374151; cursor:pointer; }
    .btn-confirm-stay:hover { background:#f3f4f6; }
    .btn-confirm-leave { flex:1; padding:10px 0; border-radius:8px; border:none; background:#dc2626; font-family:'DM Sans',sans-serif; font-size:.875rem; font-weight:600; color:#fff; cursor:pointer; display:flex; align-items:center; justify-content:center; gap:6px; }
    .btn-confirm-leave:hover    { background:#b91c1c; }
    .btn-confirm-leave:disabled { opacity:.6; cursor:not-allowed; }
    .td-state { text-align:center; padding:48px 20px; font-size:.875rem; color:var(--text-muted); }
    .td-state.error { color:#dc2626; }
    /* badge kg na tabela */
    .badge-kg {
      display:inline-block; padding:3px 10px; border-radius:6px;
      background:#f0fafa; border:1px solid #99f6e4;
      font-family:'JetBrains Mono',monospace; font-size:.82rem;
      font-weight:700; color:#0d9488;
    }
  </style>
</head>
<body>

  <!-- ══ HEADER ══ -->
  <div class="header-card">
    <div class="header-left">
      <button class="back-btn" onclick="history.back()" aria-label="Voltar">
        <img src="/Views/img/ic_back.svg" width="16" height="16" alt="Voltar" />
      </button>
      <div class="page-icon green">
        <img src="/Views/img/ic_tara.svg" width="22" height="22" alt="" />
      </div>
      <div class="header-title">
        <h1>Tara</h1>
        <p>Gerencie os valores de tara cadastrados.</p>
      </div>
    </div>
    <button class="btn-add" id="btnAdd">
      <img src="/Views/img/ic_plus.svg" width="15" height="15" alt="" />
      Adicionar
    </button>
  </div>

  <!-- ══ TABLE ══ -->
  <div class="table-card">
    <table>
      <thead>
        <tr>
          <th>ID</th>
          <th>Valor</th>
          <th>Data de Criação</th>
          <th>Ações</th>
        </tr>
      </thead>
      <tbody id="tableBody">
        <tr><td colspan="4" class="td-state">Carregando...</td></tr>
      </tbody>
    </table>
    <div class="empty-state" id="emptyState" style="display:none;">
      <img src="/Views/img/ic_tara.svg" width="40" height="40" alt="" style="opacity:.25;margin:0 auto 10px;" />
      <p>Nenhum valor de tara encontrado. Clique em <strong>Adicionar</strong> para começar.</p>
    </div>
  </div>

  <!-- ══ MODAL ADD / EDIT ══ -->
  <div class="overlay" id="modalOverlay">
    <div class="modal">
      <div class="modal-header">
        <div class="modal-header-left">
          <div class="modal-icon">
            <img src="/Views/img/ic_tara.svg" width="20" height="20" alt="" />
          </div>
          <div>
            <h2 id="modalTitle">Adicionar Tara</h2>
            <p>Preencha os dados abaixo.</p>
          </div>
        </div>
        <button class="modal-close" id="btnModalClose">
          <img src="/Views/img/ic_close_red.svg" width="15" height="15" alt="Fechar" />
        </button>
      </div>
      <div class="form-group">
        <label>Valor da Tara</label>
        <div class="input-suffix-wrap">
          <input type="number" id="fieldValor" placeholder="0.00" min="0" step="0.01" />
          <span class="suffix">kg</span>
        </div>
        <p class="hint">Use ponto ou vírgula como separador decimal. Ex: 10.5</p>
      </div>
      <div class="modal-actions">
        <button class="btn-modal-cancel" id="btnModalCancel">Cancelar</button>
        <button class="btn-modal-save"   id="btnModalSave">
          <img src="/Views/img/ic_send.svg" width="14" height="14" alt="" />
          Salvar
        </button>
      </div>
    </div>
  </div>

  <!-- ══ MODAL CONFIRMAR DELETE ══ -->
  <div class="overlay" id="deleteOverlay">
    <div class="confirm-modal">
      <div class="confirm-icon">
        <svg width="28" height="28" fill="none" stroke="#dc2626" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24">
          <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/>
          <line x1="12" y1="9"  x2="12"    y2="13"/>
          <line x1="12" y1="17" x2="12.01" y2="17"/>
        </svg>
      </div>
      <h3 class="confirm-title">Excluir Tara?</h3>
      <p class="confirm-msg">Esta ação não pode ser desfeita.<br>Deseja excluir o valor <strong id="deleteNameLabel"></strong>?</p>
      <div class="confirm-actions">
        <button class="btn-confirm-stay"  id="deleteCancelBtn">Cancelar</button>
        <button class="btn-confirm-leave" id="deleteConfirmBtn">
          <img src="/Views/img/ic_trash_white.svg" width="14" height="14" alt="" />
          Sim, excluir
        </button>
      </div>
    </div>
  </div>

  <script>
    const API       = '/api/tara';
    const IC_EDIT   = `<img src="/Views/img/ic_edit_white.svg"  width="16" height="16" alt="Editar"  />`;
    const IC_DELETE = `<img src="/Views/img/ic_trash_white.svg" width="16" height="16" alt="Excluir" />`;

    const tbody           = document.getElementById('tableBody');
    const emptyState      = document.getElementById('emptyState');
    const modalOverlay    = document.getElementById('modalOverlay');
    const deleteOverlay   = document.getElementById('deleteOverlay');
    const fieldValor      = document.getElementById('fieldValor');
    const modalTitle      = document.getElementById('modalTitle');
    const btnModalSave    = document.getElementById('btnModalSave');
    const deleteNameLabel = document.getElementById('deleteNameLabel');

    let editingId       = null;
    let pendingDeleteId = null;

    // Aceita vírgula como separador decimal
    fieldValor.addEventListener('input', () => {
      fieldValor.value = fieldValor.value.replace(',', '.');
    });

    async function loadRows() {
      try {
        const res  = await fetch(API);
        const json = await res.json();
        if (!json.success) throw new Error(json.message);
        renderRows(json.data);
      } catch (e) {
        tbody.innerHTML = `<tr><td colspan="4" class="td-state error">${e.message}</td></tr>`;
      }
    }

    function fmtValor(v) {
      return parseFloat(v).toFixed(2).replace('.', ',');
    }

    function renderRows(rows) {
      if (!rows.length) {
        tbody.innerHTML = '';
        emptyState.style.display = 'block';
        return;
      }
      emptyState.style.display = 'none';
      tbody.innerHTML = rows.map(r => `
        <tr data-id="${r.id}">
          <td class="col-id">${r.id}</td>
          <td><span class="badge-kg">${fmtValor(r.valor)} kg</span></td>
          <td class="col-date">${r.data}</td>
          <td>
            <div class="actions">
              <button class="action-btn edit"   data-id="${r.id}" data-valor="${r.valor}" title="Editar">${IC_EDIT}</button>
              <button class="action-btn delete" data-id="${r.id}" data-valor="${r.valor}" title="Excluir">${IC_DELETE}</button>
            </div>
          </td>
        </tr>
      `).join('');

      tbody.querySelectorAll('.action-btn.edit').forEach(btn =>
        btn.addEventListener('click', () => openEdit(+btn.dataset.id, btn.dataset.valor))
      );
      tbody.querySelectorAll('.action-btn.delete').forEach(btn =>
        btn.addEventListener('click', () => openDelete(+btn.dataset.id, btn.dataset.valor))
      );
    }

    function openAdd() {
      editingId = null;
      modalTitle.textContent = 'Adicionar Tara';
      fieldValor.value = '';
      fieldValor.classList.remove('error');
      modalOverlay.classList.add('open');
      setTimeout(() => fieldValor.focus(), 100);
    }

    function openEdit(id, valor) {
      editingId = id;
      modalTitle.textContent = 'Editar Tara';
      fieldValor.value = valor;
      fieldValor.classList.remove('error');
      modalOverlay.classList.add('open');
      setTimeout(() => fieldValor.focus(), 100);
    }

    function closeModal() { modalOverlay.classList.remove('open'); editingId = null; }

    document.getElementById('btnAdd').addEventListener('click', openAdd);
    document.getElementById('btnModalClose').addEventListener('click', closeModal);
    document.getElementById('btnModalCancel').addEventListener('click', closeModal);
    modalOverlay.addEventListener('click', e => { if (e.target === modalOverlay) closeModal(); });
    fieldValor.addEventListener('keydown', e => { if (e.key === 'Enter') btnModalSave.click(); });

    btnModalSave.addEventListener('click', async () => {
      const valor = parseFloat(fieldValor.value);
      if (isNaN(valor) || valor < 0) {
        fieldValor.classList.add('error');
        fieldValor.focus();
        return;
      }
      fieldValor.classList.remove('error');
      btnModalSave.disabled = true;

      try {
        const res  = await fetch(editingId ? `${API}/${editingId}` : API, {
          method:  editingId ? 'PUT' : 'POST',
          headers: { 'Content-Type': 'application/json' },
          body:    JSON.stringify({ valor }),
        });
        const json = await res.json();
        if (json.success) { closeModal(); loadRows(); }
        else alert('Erro: ' + json.message);
      } catch { alert('Erro de comunicação.'); }
      finally { btnModalSave.disabled = false; }
    });

    function openDelete(id, valor) {
      pendingDeleteId = id;
      deleteNameLabel.textContent = fmtValor(valor) + ' kg';
      deleteOverlay.classList.add('open');
    }

    function closeDelete() { deleteOverlay.classList.remove('open'); pendingDeleteId = null; }

    document.getElementById('deleteCancelBtn').addEventListener('click', closeDelete);
    deleteOverlay.addEventListener('click', e => { if (e.target === deleteOverlay) closeDelete(); });

    document.getElementById('deleteConfirmBtn').addEventListener('click', async () => {
      if (!pendingDeleteId) return;
      const btn = document.getElementById('deleteConfirmBtn');
      btn.disabled = true;
      try {
        const res  = await fetch(`${API}/${pendingDeleteId}`, { method: 'DELETE' });
        const json = await res.json();
        if (json.success) { closeDelete(); loadRows(); }
        else alert('Erro: ' + json.message);
      } catch { alert('Erro de comunicação.'); }
      finally { btn.disabled = false; }
    });

    loadRows();
  </script>
  <script src="/Views/desktop/desktop.js" defer></script>
</body>
</html>