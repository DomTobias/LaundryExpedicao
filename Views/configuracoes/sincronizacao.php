<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Conexão e Sincronização</title>
  <link rel="stylesheet" href="/Views/pesagem/pesagem.css">
  <link rel="stylesheet" href="/Views/configuracoes/config.css">
  <link href="/Views/vendor/fonts/fonts.css" rel="stylesheet" />
</head>
<body>

  <div class="header-card">
    <div class="header-left">
      <a href="/home">
        <button class="back-btn" aria-label="Voltar">
          <img src="/Views/img/ic_back.svg" width="16" height="16" alt="Voltar" />
        </button>
      </a>
      <div class="header-title">
        <h1>Conexão e Sincronização</h1>
        <p>Os registros são salvos neste computador e enviados automaticamente ao MySQL central.</p>
      </div>
    </div>
  </div>

  <div class="cfg-grid">
    <div>
      <div class="cfg-card">
        <h2>Banco central (MySQL)</h2>
        <p class="cfg-sub">A senha é protegida com a criptografia do Windows (DPAPI) e nunca é exibida.</p>
        <div class="cfg-fields">
          <div class="cfg-field wide">
            <label class="cfg-check" style="align-self:flex-start"><input type="checkbox" id="enabled"> Sincronização com o MySQL ativada</label>
          </div>
          <div class="cfg-field"><label for="host">Servidor</label><input type="text" id="host" placeholder="ex.: 192.168.0.10"></div>
          <div class="cfg-field"><label for="port">Porta</label><input type="number" id="port" min="1" max="65535"></div>
          <div class="cfg-field"><label for="database">Banco de dados</label><input type="text" id="database"></div>
          <div class="cfg-field"><label for="user">Usuário</label><input type="text" id="user" autocomplete="off"></div>
          <div class="cfg-field"><label for="password">Senha</label><input type="password" id="password" autocomplete="new-password"><small id="pwdHint"></small></div>
        </div>
        <div class="action-bar" style="margin:18px 0 0">
          <button class="btn btn-primary btn-lg" id="btnSave" type="button">Salvar</button>
          <button class="btn btn-ghost btn-lg" id="btnTest" type="button">Testar conexão</button>
        </div>
        <div class="cfg-msg" id="msg"></div>
      </div>

      <div class="cfg-card">
        <h2>Conflitos de sincronização</h2>
        <p class="cfg-sub">Quando um registro é alterado em outro computador antes de esta estação enviar a sua alteração, a versão do banco central é mantida e a versão local fica registrada aqui.</p>
        <div class="table-card" style="margin:0;box-shadow:none">
          <table class="conflict-table">
            <thead><tr><th>Data (UTC)</th><th>Tabela</th><th>Operação</th><th>Resolução</th><th>Versão local descartada</th></tr></thead>
            <tbody id="conflicts"><tr><td colspan="5" class="cfg-empty">Carregando…</td></tr></tbody>
          </table>
        </div>
        <div class="action-bar" style="margin:14px 0 0"><button class="btn btn-ghost" id="btnAck" type="button">Marcar todos como vistos</button></div>
      </div>
    </div>

    <div class="preview-wrap">
      <div class="cfg-card">
        <h2>Estado</h2>
        <dl class="kv" id="status"></dl>
        <div class="cfg-buttons">
          <button class="btn btn-primary btn-lg" id="btnRetry" type="button">Tentar sincronizar novamente</button>
        </div>
      </div>
      <div class="cfg-card">
        <h2>Backups do banco local</h2>
        <p class="cfg-sub" id="bkDir"></p>
        <div id="backups" style="font-family:'JetBrains Mono',monospace;font-size:.78rem;max-height:200px;overflow:auto"></div>
        <div class="cfg-buttons"><button class="btn btn-ghost" id="btnBackup" type="button">Criar backup agora</button></div>
      </div>
    </div>
  </div>

  <script>
  (function () {
    const $ = s => document.querySelector(s);
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const msg = (t, type) => { const m = $('#msg'); m.textContent = t; m.className = 'cfg-msg show ' + type; };
    const STATES = { connected: 'Conectado', syncing: 'Sincronizando', disconnected: 'Desconectado (trabalhando localmente)',
      not_configured: 'Não configurado', worker_down: 'Serviço de sincronização parado', unknown: 'Verificando' };

    function form() {
      return { enabled: $('#enabled').checked, host: $('#host').value.trim(), port: +$('#port').value,
               database: $('#database').value.trim(), user: $('#user').value.trim(), password: $('#password').value };
    }

    async function loadConfig() {
      const j = await (await fetch('/api/sync/config')).json();
      const d = j.data;
      $('#enabled').checked = d.enabled; $('#host').value = d.host; $('#port').value = d.port || 3306;
      $('#database').value = d.database; $('#user').value = d.user;
      $('#pwdHint').textContent = d.has_password ? 'Senha salva' + (d.protected ? ' (protegida). ' : '. ') + 'Deixe em branco para manter.' : 'Nenhuma senha salva.';
    }

    async function loadStatus() {
      const s = await (await fetch('/api/sync/status', { cache: 'no-store' })).json();
      const rows = [
        ['Estado', STATES[s.state] || s.state],
        ['Última sincronização', s.last_sync || '—'],
        ['Último envio', s.last_push || '—'],
        ['Último recebimento', s.last_pull || '—'],
        ['Última verificação', s.last_check || '—'],
        ['Pendentes', s.pending], ['Com erro', s.errors], ['Conflitos novos', s.conflicts],
        ['Último erro', s.last_error ? `${s.last_error} (${s.last_error_at || ''})` : '—'],
      ];
      (s.queue_errors || []).forEach(e => rows.push([`Erro: ${e.operacao} ${e.tabela}`, `${e.last_error} (${e.attempts} tentativas)`]));
      $('#status').innerHTML = rows.map(([k, v]) => `<dt>${esc(k)}</dt><dd>${esc(v)}</dd>`).join('');
    }

    async function loadConflicts() {
      const j = await (await fetch('/api/sync/conflicts')).json();
      $('#conflicts').innerHTML = j.data.length ? j.data.map(c => `
        <tr style="${c.acknowledged == 1 ? 'opacity:.6' : ''}">
          <td>${esc(c.created_at.slice(0, 19))}</td><td>${esc(c.tabela)}</td><td>${esc(c.operacao)}</td>
          <td>${esc(c.message)}</td><td><pre>${esc(c.local_payload || '—')}</pre></td>
        </tr>`).join('') : '<tr><td colspan="5" class="cfg-empty">Nenhum conflito registrado.</td></tr>';
    }

    async function loadBackups() {
      const j = await (await fetch('/api/sync/backups')).json();
      $('#bkDir').textContent = 'Pasta: ' + j.dir;
      $('#backups').innerHTML = j.data.map(b => `<div>${esc(b.mtime)} · ${esc(b.file)} · ${(b.size / 1024).toFixed(0)} KB</div>`).join('') || 'Nenhum backup.';
    }

    async function post(url, body) {
      return (await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body || {}) })).json();
    }

    $('#btnTest').addEventListener('click', async () => {
      const b = $('#btnTest'); b.disabled = true; msg('Testando conexão…', 'warn');
      try { const j = await post('/api/sync/test', form()); msg(j.message, j.success ? 'ok' : 'err'); }
      catch { msg('Erro de comunicação.', 'err'); }
      b.disabled = false;
    });
    $('#btnSave').addEventListener('click', async () => {
      const j = await post('/api/sync/config', form());
      msg(j.message, j.success ? 'ok' : 'err');
      if (j.success) { $('#password').value = ''; loadConfig(); setTimeout(loadStatus, 1500); }
    });
    $('#btnRetry').addEventListener('click', async () => { await post('/api/sync/retry'); setTimeout(loadStatus, 1500); });
    $('#btnAck').addEventListener('click', async () => { await post('/api/sync/conflicts'); loadConflicts(); loadStatus(); });
    $('#btnBackup').addEventListener('click', async () => { const j = await post('/api/sync/backups'); alert(j.message); loadBackups(); });

    loadConfig(); loadStatus(); loadConflicts(); loadBackups();
    setInterval(() => { if (!document.hidden) loadStatus(); }, 5000);
  })();
  </script>
  <script src="/Views/desktop/desktop.js" defer></script>
</body>
</html>
