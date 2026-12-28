    const params  = new URLSearchParams(location.search);
    const editId  = params.get('id') ? +params.get('id') : null;
    if (editId) document.getElementById('pageTitle').textContent = 'Editar Secagem';

    const $secadora    = document.getElementById('secadora');
    const $processoLbl = document.getElementById('processoLabel');
    const $processoId  = document.getElementById('processoId');
    const $operadorLbl = document.getElementById('operadorLabel');
    const $operadorId  = document.getElementById('operadorId');

    const pOverlay       = document.getElementById('pickerOverlay');
    const nOverlay       = document.getElementById('numpadOverlay');
    const confirmOverlay = document.getElementById('confirmOverlay');

    // ── Picker ────────────────────────────────────────────
    let pickerTarget = null;
    let pickerData   = [];

    const PICKER_CFG = {
      processo: { api: '/api/processo', icon: 'process', labelFn: o => o.nome, sub: 'Processo' },
      operador: { api: '/api/operador', icon: 'user',    labelFn: o => o.nome, sub: 'Operador' },
    };

    const COLORS = ['ic-green','ic-yellow','ic-purple','ic-blue','ic-teal'];
    const COLOR_MAP = { 'ic-green':'green','ic-yellow':'yellow','ic-purple':'purple','ic-blue':'blue','ic-teal':'teal' };

    async function openPicker(target) {
      pickerTarget = target;
      document.getElementById('pickerSearch').value = '';
      document.getElementById('pickerGrid').innerHTML = '<p class="pi-empty">Carregando...</p>';
      pOverlay.classList.add('open');
      try {
        const res  = await fetch(PICKER_CFG[target].api);
        const json = await res.json();
        pickerData = json.success ? json.data : [];
      } catch { pickerData = []; }
      renderPicker('');
    }

    function closePicker() { pOverlay.classList.remove('open'); }

    function renderPicker(search) {
      const grid = document.getElementById('pickerGrid');
      const cfg  = PICKER_CFG[pickerTarget];
      const list = pickerData.filter(o => cfg.labelFn(o).toLowerCase().includes(search.toLowerCase()));

      if (!list.length) { grid.innerHTML = '<p class="pi-empty">Nenhum resultado.</p>'; return; }

      grid.innerHTML = list.map((o, i) => {
        const cls   = COLORS[i % COLORS.length];
        const color = COLOR_MAP[cls];
        return `
          <div class="pi-card" data-id="${o.id}" data-label="${cfg.labelFn(o)}">
            <div class="pi-icon ${cls}">
              <img src="/Views/img/ic_${cfg.icon}_${color}.svg" width="22" height="22" alt="" />
            </div>
            <div class="pi-text">
              <strong>${cfg.labelFn(o)}</strong>
              <span>${cfg.sub}</span>
            </div>
          </div>`;
      }).join('');

      grid.querySelectorAll('.pi-card').forEach(card => {
        card.addEventListener('click', () => {
          if (pickerTarget === 'processo') {
            $processoLbl.value = card.dataset.label;
            $processoId.value  = +card.dataset.id;
          } else {
            $operadorLbl.value = card.dataset.label;
            $operadorId.value  = +card.dataset.id;
          }
          closePicker();
        });
      });
    }

    document.getElementById('pickerClose').addEventListener('click', closePicker);
    pOverlay.addEventListener('click', e => { if (e.target === pOverlay) closePicker(); });
    document.getElementById('pickerSearch').addEventListener('input', e => renderPicker(e.target.value));

    $processoLbl.addEventListener('click', () => openPicker('processo'));
    $operadorLbl.addEventListener('click', () => openPicker('operador'));

    // ── Numpad (secadora — apenas inteiros) ───────────────
    let npVal = '';

    function openNumpad()  { npVal = $secadora.value || ''; refreshNp(); nOverlay.classList.add('open'); }
    function closeNumpad() { nOverlay.classList.remove('open'); }
    function refreshNp()   { document.getElementById('npVal').textContent = npVal || '0'; }

    function npInput(k) {
      if (k === 'C' || k === 'Delete')          npVal = '';
      else if (k === 'Backspace' || k === 'back') npVal = npVal.slice(0, -1);
      else if (/^[0-9]$/.test(k))               { if (npVal === '0') npVal = k; else npVal += k; }
      refreshNp();
    }

    $secadora.addEventListener('click', openNumpad);
    document.getElementById('numpadClose').addEventListener('click', closeNumpad);
    nOverlay.addEventListener('click', e => { if (e.target === nOverlay) closeNumpad(); });
    document.querySelectorAll('.nk[data-k]').forEach(btn =>
      btn.addEventListener('click', () => npInput(btn.dataset.k))
    );
    document.addEventListener('keydown', e => {
      if (!nOverlay.classList.contains('open')) return;
      if (e.key === 'Escape') { closeNumpad(); return; }
      if (e.key === 'Enter')  { e.preventDefault(); document.getElementById('numpadOk').click(); return; }
      const allowed = ['0','1','2','3','4','5','6','7','8','9','Backspace','Delete'];
      e.preventDefault();
      if (allowed.includes(e.key)) npInput(e.key);
    });
    document.getElementById('numpadOk').addEventListener('click', () => {
      $secadora.value = npVal;
      closeNumpad();
    });

    // ── Modal cancelar ────────────────────────────────────
    document.getElementById('btnCancelar').addEventListener('click', () => confirmOverlay.classList.add('open'));
    document.getElementById('confirmStay').addEventListener('click', () => confirmOverlay.classList.remove('open'));
    confirmOverlay.addEventListener('click', e => { if (e.target === confirmOverlay) confirmOverlay.classList.remove('open'); });
    document.getElementById('confirmLeave').addEventListener('click', () => window.location.href = '/secagem');
    document.getElementById('backBtn').addEventListener('click', () => window.location.href = '/secagem');

    // ── Salvar ────────────────────────────────────────────
    document.getElementById('btnSalvar').addEventListener('click', async () => {
      if (!$secadora.value)    return alert('Informe o número da Secadora.');
      if (!$processoId.value)  return alert('Selecione o Processo.');
      if (!$operadorId.value)  return alert('Selecione o Operador.');

      const payload = {
        secadora:    $secadora.value,
        id_processo: +$processoId.value,
        id_operador: +$operadorId.value,
      };

      const url    = editId ? `/api/secagem/${editId}` : '/api/secagem';
      const method = editId ? 'PUT' : 'POST';

      try {
        const res  = await fetch(url, { method, headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) });
        const json = await res.json();
        json.success ? window.location.href = '/secagem' : alert('Erro: ' + json.message);
      } catch { alert('Erro de comunicação.'); }
    });

    // ── Modo edição ───────────────────────────────────────
    async function loadEditData() {
      if (!editId) return;
      try {
        const res  = await fetch(`/api/secagem/${editId}`);
        const json = await res.json();
        if (!json.success) return alert('Registro não encontrado.');
        const d = json.data;
        $secadora.value    = d.secadora;
        $processoLbl.value = d.processo_nome;
        $processoId.value  = d.id_processo;
        $operadorLbl.value = d.operador_nome;
        $operadorId.value  = d.id_operador;
      } catch { alert('Erro ao carregar dados.'); }
    }

    loadEditData();
