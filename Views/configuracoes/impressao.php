<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Configurações de Impressão</title>
  <link rel="stylesheet" href="/Views/pesagem/pesagem.css">
  <link rel="stylesheet" href="/Views/configuracoes/config.css">
  <link href="/Views/vendor/fonts/fonts.css" rel="stylesheet" />
</head>
<body>

  <!-- ══ HEADER ══ -->
  <div class="header-card">
    <div class="header-left">
      <a href="/home">
        <button class="back-btn" aria-label="Voltar">
          <img src="/Views/img/ic_back.svg" width="16" height="16" alt="Voltar" />
        </button>
      </a>
      <div class="header-title">
        <h1>Configurações de Impressão</h1>
        <p>Impressora, papel e layout dos comprovantes.</p>
      </div>
    </div>
    <div class="header-actions">
      <button class="btn btn-outline" id="btnRefresh" type="button">
        <img src="/Views/img/ic_print_white.svg" width="15" height="15" alt="" style="filter:invert(45%) sepia(80%) saturate(500%) hue-rotate(140deg)" />
        Atualizar impressoras
      </button>
    </div>
  </div>

  <div class="cfg-grid">
    <div>
      <!-- Impressoras -->
      <div class="cfg-card">
        <h2>Impressora do Laundry Production</h2>
        <p class="cfg-sub">Impressoras instaladas no Windows. A selecionada será usada para os comprovantes.</p>
        <div class="printer-list" id="printerList"><div class="cfg-empty">Carregando impressoras…</div></div>
        <div class="cfg-msg" id="printerMsg"></div>
      </div>

      <!-- Papel e layout -->
      <div class="cfg-card">
        <h2>Papel e layout</h2>
        <p class="cfg-sub">O modelo padrão reproduz o comprovante de pesagem original.</p>
        <div class="cfg-fields">
          <div class="cfg-field">
            <label for="template">Modelo</label>
            <select id="template" name="template"></select>
          </div>
          <div class="cfg-field">
            <label for="paper_width_mm">Tamanho do papel</label>
            <select id="paper_width_mm" name="paper_width_mm">
              <option value="80">80 mm</option>
              <option value="58">58 mm</option>
            </select>
          </div>
          <div class="cfg-field">
            <label for="columns">Largura de impressão (colunas)</label>
            <input type="number" id="columns" name="columns" min="20" max="64" />
            <small>Original: 32 · 80 mm suporta até 48 · 58 mm até 32</small>
          </div>
          <div class="cfg-field">
            <label for="body_align">Alinhamento das informações</label>
            <select id="body_align" name="body_align">
              <option value="left">Esquerda</option>
              <option value="center">Centralizado</option>
            </select>
          </div>
          <div class="cfg-field">
            <label for="text_size">Tamanho do texto</label>
            <select id="text_size" name="text_size">
              <option value="normal">Normal</option>
              <option value="grande">Grande (altura dupla)</option>
            </select>
          </div>
          <div class="cfg-field">
            <label for="liquido_size">Destaque do peso líquido</label>
            <select id="liquido_size" name="liquido_size">
              <option value="duplo">Grande (altura e largura duplas)</option>
              <option value="alto">Médio (altura dupla)</option>
              <option value="normal">Normal em negrito</option>
            </select>
          </div>
          <div class="cfg-field">
            <label for="margin_left">Margem esquerda (pontos)</label>
            <input type="number" id="margin_left" name="margin_left" min="0" max="200" />
            <small>0 = padrão da impressora (8 pontos ≈ 1 mm)</small>
          </div>
          <div class="cfg-field">
            <label for="line_spacing">Espaçamento entre linhas (pontos)</label>
            <input type="number" id="line_spacing" name="line_spacing" min="0" max="120" />
            <small>0 = padrão da impressora</small>
          </div>
          <div class="cfg-field">
            <label for="feed_lines">Linhas antes do corte</label>
            <input type="number" id="feed_lines" name="feed_lines" min="0" max="10" />
          </div>
          <div class="cfg-field">
            <label for="cut">Corte do papel</label>
            <select id="cut" name="cut">
              <option value="total">Corte total</option>
              <option value="parcial">Corte parcial</option>
              <option value="nenhum">Sem corte</option>
            </select>
          </div>
          <div class="cfg-field">
            <label for="codepage">Acentuação</label>
            <select id="codepage" name="codepage">
              <option value="none">Padrão da impressora</option>
              <option value="cp858">Forçar página de código 858</option>
            </select>
            <small>Use 858 se acentos saírem incorretos</small>
          </div>
        </div>
      </div>

      <!-- Conteúdo -->
      <div class="cfg-card">
        <h2>Conteúdo do comprovante</h2>
        <p class="cfg-sub">Cabeçalho, informações do registro e rodapé.</p>
        <div class="cfg-fields">
          <div class="cfg-field wide">
            <label for="header_text">Cabeçalho (nome da operação)</label>
            <input type="text" id="header_text" name="header_text" maxlength="64" />
          </div>
          <div class="cfg-field wide">
            <label>Informações do registro</label>
            <div class="cfg-checks">
              <label class="cfg-check"><input type="checkbox" name="header_bold"> Cabeçalho em negrito</label>
              <label class="cfg-check"><input type="checkbox" name="show_id"> ID</label>
              <label class="cfg-check"><input type="checkbox" name="show_data"> Data</label>
              <label class="cfg-check"><input type="checkbox" name="show_hora"> Hora</label>
              <label class="cfg-check"><input type="checkbox" name="show_cliente"> Cliente</label>
              <label class="cfg-check"><input type="checkbox" name="show_item"> Item</label>
              <label class="cfg-check"><input type="checkbox" name="show_bruto"> Peso bruto</label>
              <label class="cfg-check"><input type="checkbox" name="show_tara"> Tara</label>
            </div>
          </div>
          <div class="cfg-field wide">
            <label for="footer_text">Rodapé</label>
            <textarea id="footer_text" name="footer_text" maxlength="300" placeholder="(vazio)"></textarea>
          </div>
        </div>
      </div>
    </div>

    <!-- Prévia -->
    <div class="preview-wrap">
      <div class="cfg-card">
        <h2>Prévia</h2>
        <p class="cfg-sub" id="previewSub">Comprovante com a última pesagem registrada.</p>
        <div class="preview-tabs">
          <button type="button" data-kind="pesagem" class="active">Comprovante</button>
          <button type="button" data-kind="teste">Página de teste</button>
        </div>
        <div class="receipt-bg"><div class="receipt" id="receipt"></div></div>
        <div class="cfg-buttons">
          <button class="btn btn-primary btn-lg" id="btnSave" type="button">Salvar configurações</button>
          <button class="btn btn-ghost btn-lg" id="btnTest" type="button">Imprimir teste</button>
        </div>
        <div class="cfg-msg" id="msg"></div>
      </div>
    </div>
  </div>

  <script>
  (function () {
    const $ = s => document.querySelector(s);
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    let settings = {}, kind = 'pesagem', previewTimer = null, dirty = false;

    function msg(el, text, type) { el.textContent = text; el.className = 'cfg-msg show ' + type; }
    function clearMsg(el) { el.className = 'cfg-msg'; }

    function collect() {
      const s = Object.assign({}, settings);
      document.querySelectorAll('[name]').forEach(el => {
        if (el.name === 'printer') return;
        s[el.name] = el.type === 'checkbox' ? el.checked : (el.type === 'number' ? +el.value : el.value);
      });
      const sel = document.querySelector('input[name=printer]:checked');
      s.printer_name = sel ? sel.value : (settings.printer_name || '');
      return s;
    }

    function fill(s) {
      document.querySelectorAll('[name]').forEach(el => {
        if (!(el.name in s)) return;
        if (el.type === 'checkbox') el.checked = !!s[el.name];
        else el.value = s[el.name];
      });
    }

    async function loadSettings() {
      const j = await (await fetch('/api/printer/settings')).json();
      settings = j.data;
      $('#template').innerHTML = Object.entries(j.templates).map(([k, v]) => `<option value="${esc(k)}">${esc(v)}</option>`).join('');
      fill(settings);
    }

    async function loadPrinters() {
      const list = $('#printerList');
      list.innerHTML = '<div class="cfg-empty">Carregando impressoras…</div>';
      clearMsg($('#printerMsg'));
      let j;
      try { j = await (await fetch('/api/printer/printers')).json(); }
      catch { j = { success: false, message: 'Falha de comunicação.' }; }
      if (!j.success) {
        list.innerHTML = '';
        msg($('#printerMsg'), j.message || 'Não foi possível listar as impressoras.', 'err');
        return;
      }
      const current = collect().printer_name;
      const printers = j.printers || [];
      const names = printers.map(p => p.name);
      let html = printers.map(p => `
        <label class="printer-item ${p.name === current ? 'selected' : ''}">
          <input type="radio" name="printer" value="${esc(p.name)}" ${p.name === current ? 'checked' : ''}>
          <div class="printer-info">
            <strong>${esc(p.name)}</strong>
            <span>${esc(p.driver)} · ${esc(p.port)}${p.jobs ? ' · ' + p.jobs + ' na fila' : ''}</span>
          </div>
          ${p.default ? '<span class="chip info">Padrão do Windows</span>' : ''}
          <span class="chip ${p.ready ? 'ok' : 'bad'}">${p.ready ? 'Pronta' : esc(p.status)}</span>
        </label>`).join('');
      if (current && !names.includes(current)) {
        html = `<label class="printer-item selected"><input type="radio" name="printer" value="${esc(current)}" checked>
          <div class="printer-info"><strong>${esc(current)}</strong><span>Configurada anteriormente</span></div>
          <span class="chip bad">Não encontrada</span></label>` + html;
      }
      list.innerHTML = html || '<div class="cfg-empty">Nenhuma impressora instalada no Windows.</div>';
      if (!current) msg($('#printerMsg'), 'Selecione a impressora que será usada pelo Laundry Production e salve.', 'warn');
      list.querySelectorAll('input[name=printer]').forEach(r => r.addEventListener('change', () => {
        list.querySelectorAll('.printer-item').forEach(i => i.classList.toggle('selected', i.contains(r) && r.checked));
        dirty = true; schedulePreview();
      }));
    }

    async function preview() {
      const s = collect();
      const j = await (await fetch('/api/printer/preview', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ kind, settings: s }),
      })).json();
      if (!j.success) return;
      const r = $('#receipt');
      r.style.width = `calc(${j.columns}ch + 20px)`;
      r.innerHTML = j.lines.map(l => {
        if (l.cut) return '<div class="cut"></div>';
        const cls = ['ln', l.bold ? 'b' : '', l.dh ? 'dh' : '', l.dw ? 'dw' : '', l.align === 'center' ? 'c' : (l.align === 'right' ? 'r' : '')].join(' ');
        return `<div class="${cls}"><span>${esc(l.text) || '&nbsp;'}</span></div>`;
      }).join('');
    }
    function schedulePreview() { clearTimeout(previewTimer); previewTimer = setTimeout(preview, 200); }

    document.querySelectorAll('[name]').forEach(el => {
      el.addEventListener('input', () => { dirty = true; schedulePreview(); });
      el.addEventListener('change', () => { dirty = true; schedulePreview(); });
    });
    document.querySelectorAll('.preview-tabs button').forEach(b => b.addEventListener('click', () => {
      document.querySelectorAll('.preview-tabs button').forEach(x => x.classList.toggle('active', x === b));
      kind = b.dataset.kind;
      $('#previewSub').textContent = kind === 'teste' ? 'Página de teste da impressora.' : 'Comprovante com a última pesagem registrada.';
      preview();
    }));
    $('#paper_width_mm').addEventListener('change', e => {
      const max = +e.target.value === 58 ? 32 : 48;
      if (+$('#columns').value > max) $('#columns').value = max;
    });

    $('#btnRefresh').addEventListener('click', loadPrinters);

    $('#btnSave').addEventListener('click', async () => {
      const btn = $('#btnSave'); btn.disabled = true;
      try {
        const j = await (await fetch('/api/printer/settings', {
          method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(collect()),
        })).json();
        if (j.success) { settings = j.data; fill(settings); dirty = false; msg($('#msg'), 'Configurações salvas.', 'ok'); }
        else msg($('#msg'), j.message || 'Erro ao salvar.', 'err');
      } catch { msg($('#msg'), 'Erro de comunicação.', 'err'); }
      btn.disabled = false;
    });

    $('#btnTest').addEventListener('click', async () => {
      const btn = $('#btnTest'); btn.disabled = true; btn.textContent = 'Imprimindo…';
      try {
        const j = await (await fetch('/api/printer/test', {
          method: 'POST', headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ kind, settings: collect() }),
        })).json();
        if (j.success && j.warning) msg($('#msg'), j.warning, 'warn');
        else if (j.success) msg($('#msg'), j.message || 'Impresso com sucesso.', 'ok');
        else msg($('#msg'), j.message || 'Falha na impressão.', 'err');
      } catch { msg($('#msg'), 'Erro de comunicação com o serviço de impressão.', 'err'); }
      btn.disabled = false; btn.textContent = 'Imprimir teste';
    });

    window.addEventListener('beforeunload', e => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });

    loadSettings().then(() => { loadPrinters(); preview(); });
  })();
  </script>
  <script src="/Views/desktop/desktop.js" defer></script>
</body>
</html>
