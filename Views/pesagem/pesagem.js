// ── Ícones ───────────────────────────────────────────
const IC_EDIT   = `<img src="/Views/img/ic_edit_white.svg"  width="17" height="17" alt="Editar"   />`;
const IC_DELETE = `<img src="/Views/img/ic_trash_white.svg" width="17" height="17" alt="Excluir"  />`;
const IC_PRINT  = `<img src="/Views/img/ic_print_white.svg" width="17" height="17" alt="Imprimir" />`;

// ── Refs ─────────────────────────────────────────────
const tbody           = document.getElementById('tableBody');
const deleteOverlay   = document.getElementById('deleteOverlay');
const deleteIdLabel   = document.getElementById('deleteIdLabel');
const deleteCancelBtn = document.getElementById('deleteCancelBtn');
const deleteConfirmBtn= document.getElementById('deleteConfirmBtn');

let pendingDeleteId = null;

// ── Data local (sem conversão UTC) ───────────────────
// toISOString() usa UTC e pode retornar o dia seguinte em fusos negativos.
// Usamos getFullYear/getMonth/getDate para pegar a data do fuso local.
function localDateStr(date = new Date()) {
  const y = date.getFullYear();
  const m = String(date.getMonth() + 1).padStart(2, '0');
  const d = String(date.getDate()).padStart(2, '0');
  return `${y}-${m}-${d}`;
}

// ── Renderiza linhas ─────────────────────────────────
function renderRows(rows) {
  if (!rows.length) {
    tbody.innerHTML = `<tr><td colspan="7" class="td-empty">Nenhum registro encontrado.</td></tr>`;
    return;
  }

  tbody.innerHTML = rows.map(r => `
    <tr data-id="${r.id}">
      <td class="col-id">${r.id}</td>
      <td class="col-date">${r.data}</td>
      <td class="col-time">${r.hora}</td>
      <td><span class="tag">${r.item}</span></td>
      <td class="col-client">${r.cliente}</td>
      <td class="col-kg">${r.kg}</td>
      <td>
        <div class="actions">
          <button class="action-btn edit"   title="Editar"   data-id="${r.id}">${IC_EDIT}</button>
          <button class="action-btn delete" title="Excluir"  data-id="${r.id}">${IC_DELETE}</button>
          <button class="action-btn print"  title="Imprimir" data-id="${r.id}">${IC_PRINT}</button>
        </div>
      </td>
    </tr>
  `).join('');

  tbody.querySelectorAll('.action-btn.edit').forEach(btn =>
    btn.addEventListener('click', () =>
      window.location.href = `/editarpesagem?id=${btn.dataset.id}`
    )
  );
  tbody.querySelectorAll('.action-btn.delete').forEach(btn =>
    btn.addEventListener('click', () => openDeleteModal(+btn.dataset.id))
  );
  tbody.querySelectorAll('.action-btn.print').forEach(btn =>
    btn.addEventListener('click', () => printPesagem(+btn.dataset.id))
  );
}

// ── Imprimir ─────────────────────────────────────────
async function printPesagem(id) {
  const btn      = document.querySelector(`.action-btn.print[data-id="${id}"]`);
  const original = btn.innerHTML;

  btn.disabled = true;
  btn.innerHTML = '…';

  try {
    const res  = await fetch('/api/print/pesagem', {
      method:  'POST',
      headers: { 'Content-Type': 'application/json' },
      body:    JSON.stringify({ id }),
    });
    const json = await res.json();

    if (json.success) {
      // Enviado à fila do Windows, mas a impressora ainda não confirmou
      if (json.warning) showToast(json.warning, 'warning');
      btn.innerHTML            = '✓';
      btn.style.background     = '#16a34a';
      btn.style.transition     = 'background 0.3s';
      setTimeout(() => {
        btn.innerHTML        = original;
        btn.style.background = '';
        btn.disabled         = false;
      }, 2000);
    } else {
      showToast('Erro ao imprimir: ' + json.message, 'error');
      btn.innerHTML = original;
      btn.disabled  = false;
    }
  } catch (err) {
    showToast('Erro de rede ao imprimir. Tente novamente.', 'error');
    btn.innerHTML = original;
    btn.disabled  = false;
  }
}

// ── Toast de feedback ────────────────────────────────
function showToast(msg, type = 'success') {
  const existing = document.getElementById('print-toast');
  if (existing) existing.remove();

  const toast = document.createElement('div');
  toast.id    = 'print-toast';
  toast.textContent = msg;
  Object.assign(toast.style, {
    position:     'fixed',
    bottom:       '24px',
    right:        '24px',
    padding:      '12px 20px',
    borderRadius: '8px',
    fontSize:     '14px',
    fontWeight:   '500',
    color:        '#fff',
    background:   type === 'error' ? '#dc2626' : type === 'warning' ? '#d97706' : '#16a34a',
    boxShadow:    '0 4px 12px rgba(0,0,0,0.15)',
    zIndex:       '9999',
    transition:   'opacity 0.4s',
    opacity:      '1',
  });

  document.body.appendChild(toast);
  setTimeout(() => { toast.style.opacity = '0'; }, 2800);
  setTimeout(() => toast.remove(), 3200);
}

// ── Carrega tabela ───────────────────────────────────
async function loadRows() {
  try {
    const res  = await fetch('/api/pesagem');
    const json = await res.json();
    json.success
      ? renderRows(json.data)
      : (tbody.innerHTML = `<tr><td colspan="7" class="td-error">${json.message}</td></tr>`);
  } catch {
    tbody.innerHTML = `<tr><td colspan="7" class="td-error">Erro ao carregar dados.</td></tr>`;
  }
}

// ── Carrega stats do dia ─────────────────────────────
// CORREÇÃO: usar localDateStr() em vez de toISOString().slice(0,10)
// toISOString() retorna UTC e em fusos negativos (ex: UTC-4) às 23h locais
// já é o dia seguinte em UTC — causando from= errado e stats zeradas.
async function loadStats() {
  try {
    const today = localDateStr();   // ← data no fuso local do browser
    const res   = await fetch(`/api/pesagem/stats?from=${today}&to=${today}`);
    const json  = await res.json();
    if (json.success) {
      document.getElementById('statTotal').textContent = json.data.total_kg + ' kg';
      document.getElementById('statCount').textContent = json.data.total_registros;
      document.getElementById('statMedia').textContent = json.data.media_kg + ' kg';
    }
  } catch { /* silencioso */ }
}

// ── Modal delete ─────────────────────────────────────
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
    const res  = await fetch(`/api/pesagem/${pendingDeleteId}`, { method: 'DELETE' });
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

// ── Init ─────────────────────────────────────────────
loadRows();
loadStats();