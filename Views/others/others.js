/**
 * others.js — shared logic for Clientes, Operadores, Tara, Processos, Item
 *
 * Each page calls: initPage(config)
 *
 * config = {
 *   pageKey   : string   — unique key for localStorage
 *   seedData  : Array    — initial rows [{name}]
 *   modalTitle: string   — title shown when adding
 *   editTitle : string   — title shown when editing
 *   fieldLabel: string   — label for the name field
 *   fieldPlaceholder: string
 * }
 */
function initPage(config) {
  const STORAGE_KEY = `others_${config.pageKey}`;

  // ── State ──
  let rows   = loadRows();
  let editId = null; // null = adding, number = editing

  // ── DOM refs ──
  const tbody      = document.getElementById('tableBody');
  const emptyState = document.getElementById('emptyState');
  const overlay    = document.getElementById('modalOverlay');
  const modalTitle = document.getElementById('modalTitle');
  const modalSub   = document.getElementById('modalSub');
  const nameInput  = document.getElementById('fieldName');
  const formLabel  = document.getElementById('fieldLabel');

  // ── Load / Save ──
  function loadRows() {
    try {
      const stored = localStorage.getItem(STORAGE_KEY);
      if (stored) return JSON.parse(stored);
    } catch (_) {}
    // Seed with initial data
    let nextId = 1;
    return config.seedData.map(item => ({
      id: nextId++,
      name: item.name,
      createdAt: formatDate(new Date())
    }));
  }

  function saveRows() {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(rows));
  }

  function nextId() {
    return rows.length > 0 ? Math.max(...rows.map(r => r.id)) + 1 : 1;
  }

  // ── Render ──
  function render() {
    tbody.innerHTML = '';

    if (rows.length === 0) {
      emptyState.style.display = 'block';
      return;
    }
    emptyState.style.display = 'none';

    rows.forEach(row => {
      const tr = document.createElement('tr');
      tr.innerHTML = `
        <td class="col-id">#${String(row.id).padStart(4, '0')}</td>
        <td class="col-name">${escHtml(row.name)}</td>
        <td class="col-date">${row.createdAt}</td>
        <td>
          <div class="actions">
            <button class="action-btn edit"   data-id="${row.id}" title="Editar">
              <img src="/Views/img/ic_edit_white.svg" width="16" height="16" alt="Editar" />
            </button>
            <button class="action-btn delete" data-id="${row.id}" title="Excluir">
              <img src="/Views/img/ic_trash_white.svg" width="16" height="16" alt="Excluir" />
            </button>
          </div>
        </td>
      `;
      tbody.appendChild(tr);
    });

    // Row action listeners
    tbody.querySelectorAll('.action-btn.edit').forEach(btn => {
      btn.addEventListener('click', () => openEdit(Number(btn.dataset.id)));
    });
    tbody.querySelectorAll('.action-btn.delete').forEach(btn => {
      btn.addEventListener('click', () => deleteRow(Number(btn.dataset.id)));
    });
  }

  // ── Modal ──
  function openAdd() {
    editId = null;
    nameInput.value = '';
    modalTitle.textContent = config.modalTitle;
    modalSub.textContent   = `Preencha os dados para adicionar um novo ${config.fieldLabel.toLowerCase()}.`;
    formLabel.textContent  = config.fieldLabel;
    nameInput.placeholder  = config.fieldPlaceholder;
    overlay.classList.add('open');
    setTimeout(() => nameInput.focus(), 200);
  }

  function openEdit(id) {
    const row = rows.find(r => r.id === id);
    if (!row) return;
    editId = id;
    nameInput.value = row.name;
    modalTitle.textContent = config.editTitle;
    modalSub.textContent   = `Edite os dados do ${config.fieldLabel.toLowerCase()}.`;
    formLabel.textContent  = config.fieldLabel;
    nameInput.placeholder  = config.fieldPlaceholder;
    overlay.classList.add('open');
    setTimeout(() => nameInput.focus(), 200);
  }

  function closeModal() {
    overlay.classList.remove('open');
    editId = null;
  }

  function saveModal() {
    const name = nameInput.value.trim();
    if (!name) {
      nameInput.focus();
      nameInput.style.borderColor = '#dc2626';
      setTimeout(() => nameInput.style.borderColor = '', 1200);
      return;
    }

    if (editId === null) {
      rows.push({ id: nextId(), name, createdAt: formatDate(new Date()) });
    } else {
      const row = rows.find(r => r.id === editId);
      if (row) row.name = name;
    }

    saveRows();
    render();
    closeModal();
  }

  function deleteRow(id) {
    if (!confirm('Deseja excluir este registro?')) return;
    rows = rows.filter(r => r.id !== id);
    saveRows();
    render();
  }

  // ── Events ──
  document.getElementById('btnAdd').addEventListener('click', openAdd);
  document.getElementById('btnModalClose').addEventListener('click', closeModal);
  document.getElementById('btnModalCancel').addEventListener('click', closeModal);
  document.getElementById('btnModalSave').addEventListener('click', saveModal);

  overlay.addEventListener('click', e => { if (e.target === overlay) closeModal(); });

  nameInput.addEventListener('keydown', e => { if (e.key === 'Enter') saveModal(); });

  // ── Helpers ──
  function formatDate(d) {
    const dd   = String(d.getDate()).padStart(2, '0');
    const mm   = String(d.getMonth() + 1).padStart(2, '0');
    const yyyy = d.getFullYear();
    const hh   = String(d.getHours()).padStart(2, '0');
    const min  = String(d.getMinutes()).padStart(2, '0');
    return `${dd}/${mm}/${yyyy} ${hh}:${min}`;
  }

  function escHtml(str) {
    return str.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
  }

  // ── Init ──
  render();
}