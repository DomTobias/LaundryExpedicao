// ════════════════════════════════════════════════════════
//  Peso de Entrada — add_peso_entrada.js
// ════════════════════════════════════════════════════════
'use strict';

const params = new URLSearchParams(location.search);
const editId = params.get('id') ? +params.get('id') : null;
if (editId) document.getElementById('pageTitle').textContent = 'Editar Peso de Entrada';

// ── Refs ─────────────────────────────────────────────────────────
const $cliLbl  = document.getElementById('clienteLabel');
const $cliId   = document.getElementById('clienteId');
const $peso    = document.getElementById('pesoEntrada');
const $data    = document.getElementById('dataEntrada');
const $hora    = document.getElementById('horaEntrada');
const $obs     = document.getElementById('observacao');

const pOverlay       = document.getElementById('pickerOverlay');
const nOverlay       = document.getElementById('numpadOverlay');
const confirmOverlay = document.getElementById('confirmOverlay');

// ── Data/hora automática (editável pelo usuário) ──────────────────
(function setNow() {
  const now = new Date();
  $data.value = now.toISOString().slice(0, 10);
  $hora.value = now.toTimeString().slice(0, 5);
})();

// ── Picker de clientes ────────────────────────────────────────────
let pickerData = [];
const COLORS   = ['ic-green','ic-yellow','ic-purple','ic-blue','ic-teal'];
const COLOR_MAP = { 'ic-green':'green','ic-yellow':'yellow','ic-purple':'purple',
                    'ic-blue':'blue','ic-teal':'teal' };

async function openPicker() {
  document.getElementById('pickerSearch').value = '';
  document.getElementById('pickerGrid').innerHTML = '<p class="pi-empty">Carregando...</p>';
  pOverlay.classList.add('open');
  try {
    const res  = await fetch('/api/peso-entrada/options');
    const json = await res.json();
    pickerData = json.success ? json.clientes : [];
  } catch { pickerData = []; }
  renderPicker('');
}

function closePicker() { pOverlay.classList.remove('open'); }

function renderPicker(search) {
  const grid = document.getElementById('pickerGrid');
  const list = pickerData.filter(c => c.nome.toLowerCase().includes(search.toLowerCase()));

  if (!list.length) {
    grid.innerHTML = '<p class="pi-empty">Nenhum cliente encontrado.</p>';
    return;
  }

  grid.innerHTML = list.map((c, i) => {
    const cls   = COLORS[i % COLORS.length];
    const color = COLOR_MAP[cls];
    return `
      <div class="pi-card" data-id="${c.id}" data-label="${c.nome}">
        <div class="pi-icon ${cls}">
          <img src="/Views/img/ic_user_${color}.svg" width="22" height="22" alt=""/>
        </div>
        <div class="pi-text">
          <strong>${c.nome}</strong>
          <span>Cliente</span>
        </div>
      </div>`;
  }).join('');

  grid.querySelectorAll('.pi-card').forEach(card => {
    card.addEventListener('click', () => {
      $cliLbl.value = card.dataset.label;
      $cliId.value  = card.dataset.id;
      closePicker();
    });
  });
}

document.getElementById('pickerClose').addEventListener('click', closePicker);
pOverlay.addEventListener('click', e => { if (e.target === pOverlay) closePicker(); });
document.getElementById('pickerSearch').addEventListener('input', e => renderPicker(e.target.value));
$cliLbl.addEventListener('click', openPicker);

// ── Numpad ────────────────────────────────────────────────────────
let npVal = '';

function openNumpad()  { npVal = $peso.value || ''; refreshNp(); nOverlay.classList.add('open'); }
function closeNumpad() { nOverlay.classList.remove('open'); }
function refreshNp()   { document.getElementById('npVal').textContent = npVal || '0'; }

function npInput(k) {
  if (k === 'C' || k === 'Delete')            npVal = '';
  else if (k === 'Backspace' || k === 'back') npVal = npVal.slice(0, -1);
  else if (k === '.' || k === ',')            { if (!npVal.includes('.')) npVal += npVal === '' ? '0.' : '.'; }
  else if (/^[0-9]$/.test(k))                npVal = npVal === '0' ? k : npVal + k;
  refreshNp();
}

$peso.addEventListener('click', openNumpad);
document.getElementById('numpadClose').addEventListener('click', closeNumpad);
nOverlay.addEventListener('click', e => { if (e.target === nOverlay) closeNumpad(); });
document.querySelectorAll('.nk[data-k]').forEach(btn => {
  btn.addEventListener('click', () => npInput(btn.dataset.k));
});
document.addEventListener('keydown', e => {
  if (!nOverlay.classList.contains('open')) return;
  if (e.key === 'Escape') { closeNumpad(); return; }
  if (e.key === 'Enter')  { e.preventDefault(); document.getElementById('numpadOk').click(); return; }
  const allowed = ['0','1','2','3','4','5','6','7','8','9','.', ',', 'Backspace', 'Delete'];
  if (!allowed.includes(e.key)) { e.preventDefault(); return; }
  e.preventDefault(); npInput(e.key);
});
document.getElementById('numpadOk').addEventListener('click', () => {
  $peso.value = npVal; closeNumpad();
});

// ── Cancelar ─────────────────────────────────────────────────────
document.getElementById('btnCancelar').addEventListener('click', () => confirmOverlay.classList.add('open'));
document.getElementById('confirmStay').addEventListener('click',  () => confirmOverlay.classList.remove('open'));
confirmOverlay.addEventListener('click', e => { if (e.target === confirmOverlay) confirmOverlay.classList.remove('open'); });
document.getElementById('confirmLeave').addEventListener('click', () => window.location.href = '/pesagem');
document.getElementById('backBtn').addEventListener('click',      () => window.location.href = '/pesagem');

// ── Salvar ────────────────────────────────────────────────────────
document.getElementById('btnSalvar').addEventListener('click', async () => {
  if (!$cliId.value)                    return alert('Selecione o cliente.');
  if (!$peso.value || +$peso.value <= 0) return alert('Informe o peso de entrada.');
  if (!$data.value)                     return alert('Informe a data.');
  if (!$hora.value)                     return alert('Informe a hora.');

  const payload = {
    id_cliente:  +$cliId.value,
    peso_kg:     parseFloat($peso.value),
    data_hora:   `${$data.value} ${$hora.value}:00`,
    observacao:  $obs.value.trim() || null,
  };

  const url    = editId ? `/api/peso-entrada/${editId}` : '/api/peso-entrada';
  const method = editId ? 'PUT' : 'POST';

  try {
    const res  = await fetch(url, { method, headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) });
    const json = await res.json();
    json.success ? window.location.href = '/pesagem' : alert('Erro: ' + json.message);
  } catch { alert('Erro de comunicação com o servidor.'); }
});

// ── Modo edição — pré-carrega dados ──────────────────────────────
async function loadEditData() {
  if (!editId) return;
  try {
    const res  = await fetch(`/api/peso-entrada/${editId}`);
    const json = await res.json();
    if (!json.success) return alert('Registro não encontrado.');
    const d = json.data;
    $cliLbl.value = d.cliente_nome;
    $cliId.value  = d.id_cliente;
    $peso.value   = d.peso_kg;
    $obs.value    = d.observacao ?? '';
    const dt = d.data_hora.split(' ');
    $data.value = dt[0];
    $hora.value = dt[1]?.slice(0, 5) ?? '';
  } catch { alert('Erro ao carregar dados do registro.'); }
}

loadEditData();
