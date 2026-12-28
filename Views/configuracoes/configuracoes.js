// Configurações do TI (sem alert/confirm/prompt: mensagens na própria página).
(function () {
  'use strict';
  const $ = id => document.getElementById(id);
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const kg = n => new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 2 }).format(n);
  const dt = s => { if (!s) return '—'; const [d, t] = String(s).split(' '); const [y, m, dd] = d.split('-'); return `${dd}/${m}/${y} ${(t || '').slice(0, 5)}`; };
  const msg = (id, t, tipo) => { const m = $(id); m.textContent = t; m.className = 'msg mostrar ' + tipo; };

  const ESTADOS = {
    connected: 'Conectado', syncing: 'Enviando', disconnected: 'Sem conexão com o banco central (trabalhando neste computador)',
    error: 'Erro no banco central', schema_missing: 'Faltam tabelas do LaundryControl', not_configured: 'Banco central não configurado',
    worker_down: 'Serviço de envio parado', unknown: 'Verificando',
  };
  const FALTA = { mysql: 'banco central', planta: 'planta', operador: 'operador' };

  async function get(url) { return (await fetch(url, { cache: 'no-store' })).json(); }
  async function post(url, body) {
    return (await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body || {}) })).json();
  }

  // ── Este computador ────────────────────────────────────────
  async function carregarPc() {
    const d = (await get('/api/expedicao/config')).data;
    const plantas = d.plantas || [], ops = d.operadores || [];
    $('planta').innerHTML = `<option value="">${plantas.length === 1 ? 'Automática: ' + esc(plantas[0].nome) : 'Escolha…'}</option>`
      + plantas.map(p => `<option value="${p.id}">${esc(p.nome)} (${esc(p.codigo)})</option>`).join('');
    $('planta').value = d.planta_id ?? '';
    $('operador').innerHTML = '<option value="">Escolha…</option>' + ops.map(o => `<option value="${o.id}">${esc(o.nome)}</option>`).join('');
    $('operador').value = d.operador_id ?? '';
    if (d.operador_id && $('operador').value === '') {   // salvo, mas a lista ainda não chegou
      $('operador').insertAdjacentHTML('beforeend', `<option value="${d.operador_id}">Operador nº ${esc(d.operador_id)}</option>`);
      $('operador').value = String(d.operador_id);
    }
    if (d.planta_id && $('planta').value === '') {
      $('planta').insertAdjacentHTML('beforeend', `<option value="${d.planta_id}">Planta nº ${esc(d.planta_id)}</option>`);
      $('planta').value = String(d.planta_id);
    }
    $('computador').value = d.computador_nome || '';
    $('pesoMax').value = d.peso_max_pergunta;
    $('listasVazias').hidden = plantas.length > 0 && ops.length > 0;
    if (d.falta.length) msg('msgPc', 'Falta configurar: ' + d.falta.map(f => FALTA[f] || f).join(', ') + '. A expedição fica bloqueada até completar.', 'alerta');
  }
  $('btnSalvarPc').addEventListener('click', async () => {
    const j = await post('/api/expedicao/config', {
      planta_id: $('planta').value || null, operador_id: $('operador').value || null,
      computador_nome: $('computador').value.trim(), peso_max_pergunta: $('pesoMax').value,
    });
    msg('msgPc', j.message, j.success ? 'ok' : 'erro');
    if (j.success) carregarPc();
  });

  // ── Banco central ──────────────────────────────────────────
  function formDb() {
    return { enabled: $('enabled').checked, host: $('host').value.trim(), port: +$('port').value,
             database: $('database').value.trim(), user: $('user').value.trim(), password: $('password').value };
  }
  async function carregarDb() {
    const d = (await get('/api/sync/config')).data;
    $('enabled').checked = d.enabled; $('host').value = d.host; $('port').value = d.port || 3306;
    $('database').value = d.database; $('user').value = d.user;
    $('pwdDica').textContent = d.has_password ? 'Senha salva' + (d.protected ? ' (protegida)' : '') + '. Deixe em branco para manter.' : 'Nenhuma senha salva.';
  }
  $('btnTestar').addEventListener('click', async () => {
    const b = $('btnTestar'); b.disabled = true; msg('msgDb', 'Testando…', 'alerta');
    try { const j = await post('/api/sync/test', formDb()); msg('msgDb', j.message, j.success ? 'ok' : 'erro'); }
    catch { msg('msgDb', 'Erro de comunicação com o aplicativo.', 'erro'); }
    b.disabled = false;
  });
  $('btnSalvarDb').addEventListener('click', async () => {
    const j = await post('/api/sync/config', formDb());
    msg('msgDb', j.message, j.success ? 'ok' : 'erro');
    if (j.success) { $('password').value = ''; carregarDb(); setTimeout(carregarSituacao, 2500); setTimeout(carregarPc, 4000); }
  });

  // ── Situação, erros, conflitos, pendentes ──────────────────
  function item(e) {
    return `<li><strong>${esc(e.cliente_nome)}</strong> · ${esc(kg(e.peso_kg))} kg · rota ${esc(e.rota_nome || e.rota_codigo)}
            · ${esc(dt(e.data_hora))}${e.mensagem || e.last_error ? `<br><span class="det">${esc(e.mensagem || e.last_error)}</span>` : ''}</li>`;
  }
  async function carregarSituacao() {
    const [s, d] = await Promise.all([get('/api/sync/status'), get('/api/expedicao/diagnostico')]);
    const x = d.data;
    const dif = x.relogio_diferenca_seg;
    const relogio = dif === null ? '—' : (Math.abs(dif) < 60 ? 'Igual ao servidor' : `${dif > 0 ? 'Atrasado' : 'Adiantado'} ${Math.round(Math.abs(dif) / 60)} min em relação ao servidor`);
    const linhas = [
      ['Conexão', ESTADOS[s.state] || s.state],
      ['Rotas atualizadas em', dt(x.rotas_atualizadas_em) + (x.rotas_locais ? ` (${x.rotas_locais} itens de programação)` : '')],
      ['Último recebimento', dt(x.ultimo_recebimento)],
      ['Último envio', dt(x.ultimo_envio)],
      ['Relógio deste computador', relogio, x.relogio_alerta],
      ['Aguardando envio', s.pending],
      ['Com erro', s.errors, s.errors > 0],
      ['Conflitos novos', s.conflicts, s.conflicts > 0],
      ['Último erro', s.last_error ? `${s.last_error} (${dt(s.last_error_at)})` : '—'],
    ];
    $('situacao').innerHTML = linhas.map(([k, v, alerta]) => `<dt>${esc(k)}</dt><dd class="${alerta ? 'alerta' : ''}">${esc(v)}</dd>`).join('');
    if (x.relogio_alerta) msg('msgSit', 'O relógio deste computador está mais de 5 minutos diferente do servidor. Acerte a data e hora do Windows.', 'alerta');
    $('erros').innerHTML = x.erros.length ? x.erros.map(item).join('') : '<li class="vazio">Nenhum.</li>';
    $('pendentes').innerHTML = x.pendentes.length ? x.pendentes.map(item).join('') : '<li class="vazio">Nenhum.</li>';
    $('conflitos').innerHTML = x.conflitos.length ? x.conflitos.map(c =>
      `<li class="${c.acknowledged == 1 ? 'visto' : ''}">${esc(dt(c.created_at))} · ${esc(c.message)}</li>`).join('') : '<li class="vazio">Nenhum.</li>';
  }
  $('btnRetry').addEventListener('click', async () => {
    const j = await post('/api/sync/retry');
    msg('msgSit', j.success ? 'Pedido enviado. Lançamentos dentro do prazo de 60 s esperam o prazo acabar.' : (j.message || 'Falhou.'), j.success ? 'ok' : 'erro');
    setTimeout(carregarSituacao, 2000);
  });
  $('btnVistos').addEventListener('click', async () => { await post('/api/sync/conflicts'); carregarSituacao(); });

  // ── Backups ────────────────────────────────────────────────
  async function carregarBackups() {
    const j = await get('/api/sync/backups');
    $('bkDir').textContent = 'Pasta: ' + j.dir;
    $('backups').innerHTML = j.data.slice(0, 10).map(b => `<li>${esc(b.mtime)} · ${esc(b.file)} · ${(b.size / 1024).toFixed(0)} KB</li>`).join('') || '<li class="vazio">Nenhum backup.</li>';
  }
  $('btnBackup').addEventListener('click', async () => {
    const j = await post('/api/sync/backups');
    msg('msgBk', j.message, j.success ? 'ok' : 'erro');
    carregarBackups();
  });

  // ── Sair ───────────────────────────────────────────────────
  $('btnSair').addEventListener('click', () => {
    const t = window.__TAURI__ && window.__TAURI__.core;
    if (t) t.invoke('exit_app');
    else msg('msgSit', 'Fora do aplicativo (modo de desenvolvimento): feche a janela do navegador.', 'alerta');
  });

  carregarPc(); carregarDb(); carregarSituacao(); carregarBackups();
  setInterval(() => { if (!document.hidden) carregarSituacao(); }, 5000);
})();
