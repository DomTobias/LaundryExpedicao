    // ════════════════════════════════════════════════════════
    //  Estado / Refs
    // ════════════════════════════════════════════════════════
    const params = new URLSearchParams(location.search);
    const editId = params.get('id') ? +params.get('id') : null;
    if (editId) document.getElementById('pageTitle').textContent = 'Editar Pesagem';

    const $bruto    = document.getElementById('pesoBruto');
    const $taraLbl  = document.getElementById('taraLabel');
    const $taraId   = document.getElementById('taraId');
    const $itemLbl  = document.getElementById('itemLabel');
    const $itemId   = document.getElementById('itemId');
    const $cliLbl   = document.getElementById('clienteLabel');
    const $cliId    = document.getElementById('clienteId');
    const $liq      = document.getElementById('pesoLiquido');

    const pOverlay      = document.getElementById('pickerOverlay');
    const nOverlay      = document.getElementById('numpadOverlay');
    const confirmOverlay= document.getElementById('confirmOverlay');

    // ════════════════════════════════════════════════════════
    //  Cálculo peso líquido
    // ════════════════════════════════════════════════════════
    function calcLiq() {
      const b = parseFloat($bruto.value)             || 0;
      const t = parseFloat($taraId.dataset.valor)    || 0;
      const l = b - t;
      $liq.value = l > 0 ? l.toFixed(2) : '';
    }

    // ════════════════════════════════════════════════════════
    //  PICKER — carrega dados da API correspondente
    // ════════════════════════════════════════════════════════
    let pickerTarget  = null;   // 'tara' | 'item' | 'cliente'
    let pickerData    = [];     // cache dos itens carregados

    const PICKER_CFG = {
      tara:    { api: '/api/tara',    icon: 'scale', labelFn: o => `${o.valor} kg`, subFn: () => 'Tara'    },
      item:    { api: '/api/item',    icon: 'tag',   labelFn: o => o.nome,          subFn: () => 'Item'    },
      cliente: { api: '/api/cliente', icon: 'user',  labelFn: o => o.nome,          subFn: () => 'Cliente' },
    };

    const COLORS = ['ic-green','ic-yellow','ic-purple','ic-blue','ic-teal'];

    function colorOf(cls) {
      return { 'ic-green':'green','ic-yellow':'yellow','ic-purple':'purple',
               'ic-blue':'blue','ic-teal':'teal' }[cls];
    }

    async function openPicker(target) {
      pickerTarget = target;
      document.getElementById('pickerSearch').value = '';
      document.getElementById('pickerGrid').innerHTML =
        '<p class="pi-empty">Carregando...</p>';
      pOverlay.classList.add('open');

      // Busca dados na API
      try {
        const res  = await fetch(PICKER_CFG[target].api);
        const json = await res.json();
        pickerData = json.success ? json.data : [];
      } catch {
        pickerData = [];
      }
      renderPicker('');
    }

    function closePicker() { pOverlay.classList.remove('open'); }

    function renderPicker(search) {
      const grid = document.getElementById('pickerGrid');
      const cfg  = PICKER_CFG[pickerTarget];
      const list = pickerData.filter(o =>
        cfg.labelFn(o).toLowerCase().includes(search.toLowerCase())
      );

      if (!list.length) {
        grid.innerHTML = '<p class="pi-empty">Nenhum resultado encontrado.</p>';
        return;
      }

      grid.innerHTML = list.map((o, i) => {
        const cls   = COLORS[i % COLORS.length];
        const color = colorOf(cls);
        const label = cfg.labelFn(o);
        const sub   = cfg.subFn(o);
        const valor = pickerTarget === 'tara' ? o.valor : '';
        return `
          <div class="pi-card"
               data-id="${o.id}"
               data-label="${label}"
               data-valor="${valor}">
            <div class="pi-icon ${cls}">
              <img src="/Views/img/ic_${cfg.icon}_${color}.svg" width="22" height="22" alt="" />
            </div>
            <div class="pi-text">
              <strong>${label}</strong>
              <span>${sub}</span>
            </div>
          </div>`;
      }).join('');

      grid.querySelectorAll('.pi-card').forEach(card => {
        card.addEventListener('click', () => {
          const id    = +card.dataset.id;
          const label = card.dataset.label;
          const valor = card.dataset.valor;

          if (pickerTarget === 'tara') {
            $taraLbl.value          = label;
            $taraId.value           = id;
            $taraId.dataset.valor   = valor;
          } else if (pickerTarget === 'item') {
            $itemLbl.value = label;
            $itemId.value  = id;
          } else {
            $cliLbl.value = label;
            $cliId.value  = id;
          }
          calcLiq();
          closePicker();
        });
      });
    }

    // Eventos picker
    document.getElementById('pickerClose').addEventListener('click', closePicker);
    pOverlay.addEventListener('click', e => { if (e.target === pOverlay) closePicker(); });
    document.getElementById('pickerSearch').addEventListener('input', e => renderPicker(e.target.value));

    $taraLbl.addEventListener('click', () => openPicker('tara'));
    $itemLbl.addEventListener('click', () => openPicker('item'));
    $cliLbl.addEventListener('click',  () => openPicker('cliente'));

    // ════════════════════════════════════════════════════════
    //  NUMPAD
    // ════════════════════════════════════════════════════════
    let npVal = '';

    function openNumpad()  { npVal = $bruto.value || ''; refreshNp(); nOverlay.classList.add('open'); }
    function closeNumpad() { nOverlay.classList.remove('open'); }
    function refreshNp()   { document.getElementById('npVal').textContent = npVal || '0'; }

    // ── Lógica central de entrada (botões + teclado) ──────
    function npInput(k) {
      if (k === 'C' || k === 'Delete') {
        npVal = '';
      } else if (k === 'Backspace' || k === 'back') {
        npVal = npVal.slice(0, -1);
      } else if (k === '.' || k === ',') {
        // vírgula e ponto são equivalentes — separador decimal
        if (!npVal.includes('.')) npVal += (npVal === '' ? '0.' : '.');
      } else if (/^[0-9]$/.test(k)) {
        if (npVal === '0') npVal = k;
        else npVal += k;
      }
      refreshNp();
    }

    $bruto.addEventListener('click', openNumpad);
    document.getElementById('numpadClose').addEventListener('click', closeNumpad);
    nOverlay.addEventListener('click', e => { if (e.target === nOverlay) closeNumpad(); });

    // ── Botões do numpad ──────────────────────────────────
    document.querySelectorAll('.nk[data-k]').forEach(btn => {
      btn.addEventListener('click', () => npInput(btn.dataset.k));
    });

    // ── Teclado físico (ativo só com o numpad aberto) ─────
    document.addEventListener('keydown', e => {
      if (!nOverlay.classList.contains('open')) return;

      // Fecha com Escape
      if (e.key === 'Escape') { closeNumpad(); return; }

      // Confirma com Enter
      if (e.key === 'Enter') {
        e.preventDefault();
        document.getElementById('numpadOk').click();
        return;
      }

      // Teclas aceitas: 0-9, ponto, vírgula, Backspace, Delete
      const allowed = ['0','1','2','3','4','5','6','7','8','9',
                       '.', ',', 'Backspace', 'Delete'];
      if (!allowed.includes(e.key)) {
        e.preventDefault(); // bloqueia qualquer outra tecla
        return;
      }

      e.preventDefault();
      npInput(e.key);
    });

    document.getElementById('numpadOk').addEventListener('click', () => {
      $bruto.value = npVal;
      calcLiq();
      closeNumpad();
    });

    // ════════════════════════════════════════════════════════
    //  Modal cancelar
    // ════════════════════════════════════════════════════════
    document.getElementById('btnCancelar').addEventListener('click', () =>
      confirmOverlay.classList.add('open')
    );
    document.getElementById('confirmStay').addEventListener('click', () =>
      confirmOverlay.classList.remove('open')
    );
    confirmOverlay.addEventListener('click', e => {
      if (e.target === confirmOverlay) confirmOverlay.classList.remove('open');
    });
    document.getElementById('confirmLeave').addEventListener('click', () =>
      window.location.href = '/pesagem'
    );
    document.getElementById('backBtn').addEventListener('click', () =>
      window.location.href = '/pesagem'
    );

    // ════════════════════════════════════════════════════════
    //  Salvar — POST (insert) ou PUT (update)
    // ════════════════════════════════════════════════════════
    document.getElementById('btnSalvar').addEventListener('click', async () => {
      if (!$bruto.value)  return alert('Informe o Peso Bruto.');
      if (!$taraId.value) return alert('Selecione a Tara.');
      if (!$itemId.value) return alert('Selecione o Item.');
      if (!$cliId.value)  return alert('Selecione o Cliente.');

      const payload = {
        valor_bruto:   parseFloat($bruto.value),
        valor_liquido: parseFloat($liq.value) || 0,
        id_tara:       +$taraId.value,
        id_item:       +$itemId.value,
        id_cliente:    +$cliId.value,
      };

      const url    = editId ? `/api/pesagem/${editId}` : '/api/pesagem';
      const method = editId ? 'PUT' : 'POST';

      try {
        const res  = await fetch(url, {
          method,
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(payload),
        });
        const json = await res.json();
        json.success
          ? window.location.href = '/pesagem'
          : alert('Erro: ' + json.message);
      } catch {
        alert('Erro de comunicação com o servidor.');
      }
    });

    // ════════════════════════════════════════════════════════
    //  Modo edição — pré-carrega dados do registro
    // ════════════════════════════════════════════════════════
    async function loadEditData() {
      if (!editId) return;
      try {
        const res  = await fetch(`/api/pesagem/${editId}`);
        const json = await res.json();
        if (!json.success) return alert('Registro não encontrado.');
        const d = json.data;

        $bruto.value          = d.valor_bruto;
        $taraLbl.value        = `${d.tara_valor} kg`;
        $taraId.value         = d.id_tara;
        $taraId.dataset.valor = d.tara_valor;
        $itemLbl.value        = d.item_nome;
        $itemId.value         = d.id_item;
        $cliLbl.value         = d.cliente_nome;
        $cliId.value          = d.id_cliente;
        calcLiq();
      } catch {
        alert('Erro ao carregar dados do registro.');
      }
    }

    // ════════════════════════════════════════════════════════
    //  Init
    // ════════════════════════════════════════════════════════
    loadEditData();