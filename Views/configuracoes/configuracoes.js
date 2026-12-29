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
  const DIAS = ['', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado', 'domingo'];
  const IMPORTAR = 'Importe a planilha em LaundryControl → Expedição → Rotas.';
  // Mesmos códigos da tela do operador ("Código: …"), com a causa e o que fazer.
  const CAUSAS = {
    mysql:           ['MYSQL', 'O banco central não está configurado ou está desligado.', 'Preencha o quadro "Banco central", marque "Enviar e receber dados do banco central" e salve.'],
    sem_tabelas:     ['SEM-TABELAS', 'Faltam tabelas do LaundryControl no banco central, ou o usuário do MySQL não pode criar lp_sync_applied_ops.', 'Veja "Último erro". Abra a tela Expedição no LaundryControl uma vez, ou dê ao usuário as permissões do README.'],
    erro_banco:      ['ERRO-BANCO', 'O banco central não respondeu ou recusou a consulta, e as rotas nunca foram recebidas.', 'Veja "Último erro" e use "Testar conexão" no quadro "Banco central".'],
    aguardando_primeira_carga: ['', 'Conectando ao banco central para receber as rotas pela primeira vez.', 'Aguarde alguns segundos ou use "Atualizar rotas agora".'],
    sem_planta:      ['SEM-PLANTA', 'Nenhuma planta ativa no banco central.', IMPORTAR],
    escolher_planta: ['ESCOLHER-PLANTA', 'Há mais de uma planta ativa, ou a planta escolhida foi desativada.', 'Escolha a planta em "Este computador" e salve.'],
    operador:        ['OPERADOR', 'O operador padrão não foi escolhido ou não existe mais.', 'Escolha o operador em "Este computador" e salve.'],
    sem_programacao: ['SEM-PROGRAMACAO', 'A planta não tem programação de rotas ativa.', IMPORTAR],
    sem_rota_hoje:   ['SEM-ROTA-HOJE', 'A programação da planta não tem rota para hoje ({dia}).', 'Confira a planilha em LaundryControl → Expedição → Rotas.'],
  };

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
    // Por que as listas estão vazias: ainda não recebeu, ou o banco central não tem o dado.
    let vazio = '';
    if (!plantas.length || !ops.length) {
      if (!d.mysql_ativo) vazio = 'As listas de planta e operador vêm do banco central. Configure o quadro "Banco central" e marque "Enviar e receber dados do banco central".';
      else if (!d.ja_recebeu) vazio = 'As listas de planta e operador aparecem depois do primeiro recebimento do banco central. Veja o quadro "Situação".';
      else vazio = [!plantas.length ? 'Nenhuma planta ativa no banco central. ' + IMPORTAR : '',
                    !ops.length ? 'Nenhum operador cadastrado no banco central.' : ''].filter(Boolean).join(' ');
    }
    $('listasVazias').textContent = vazio;
    $('listasVazias').hidden = !vazio;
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
    const si = x.situacao || {};
    const causa = si.motivo_sem_rotas ? CAUSAS[si.motivo_sem_rotas] : null;
    const planta = si.planta ? `${si.planta.nome || 'Planta nº ' + si.planta.id}${si.planta.codigo ? ' (' + si.planta.codigo + ')' : ''}` : '—';
    const linhas = [
      ['Conexão', ESTADOS[s.state] || s.state],
      ['Planta em uso', planta],
      ['Itens de programação da planta', si.planta ? si.itens_programacao : '—', si.planta && !si.itens_programacao],
      ['Rotas de hoje', si.planta ? `${si.rotas_hoje} (${DIAS[si.dia_semana] || ''})` : '—', si.planta && !si.rotas_hoje],
      ['Tela do operador', causa ? `Bloqueada${causa[0] ? ' · código ' + causa[0] : ''}` : 'Liberada', !!causa],
      ...(causa ? [['Causa', causa[1].replace('{dia}', DIAS[si.dia_semana] || ''), true], ['Solução', causa[2], true]] : []),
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
  $('btnAtualizar').addEventListener('click', async () => {
    const b = $('btnAtualizar'); b.disabled = true;
    try { const j = await post('/api/expedicao/atualizar'); msg('msgSit', j.message, j.success ? 'ok' : 'erro'); }
    catch { msg('msgSit', 'Erro de comunicação com o aplicativo.', 'erro'); }
    b.disabled = false;
    setTimeout(() => { carregarSituacao(); carregarPc(); }, 3000);
  });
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

  // ── Televisão do Farol ─────────────────────────────────────
  $('btnTrocarTelas').addEventListener('click', async () => {
    let ok = false;
    try { ok = await window.__TAURI__?.core?.invoke('trocar_telas'); } catch { /* fora do aplicativo */ }
    msg('msgTelas', ok ? 'Trocando as telas…' : 'Só encontrei uma tela. Ligue a TV e, no Windows, aperte Win + P e escolha Estender.', ok ? 'ok' : 'alerta');
  });

  // ── Avisos sonoros do Farol ────────────────────────────────
  let testeFala = [], silenciado = false;
  const formAv = () => ({ som: $('avSom').checked, voz: $('avVoz').checked, na_pesagem: $('avPesagem').checked,
                          volume: +$('avVolume').value, velocidade: +$('avVelocidade').value, voz_nome: $('avVozNome').value });
  function rotulosAv() {
    $('avVolTxt').textContent = $('avVolume').value + '%';
    $('avVelTxt').textContent = String((+$('avVelocidade').value).toFixed(2)).replace('.', ',') + '×';
  }
  // Só vozes pt-BR instaladas no Windows: as vozes "online" precisam de internet.
  function listarVozes(sel = $('avVozNome').value) {
    const v = LEAlarme.vozes(), auto = LEAlarme.vozEscolhida('');
    $('avVozNome').innerHTML = `<option value="">Automática${auto ? ': ' + esc(auto.name) : ''}</option>` + v.map(x => `<option value="${esc(x.name)}">${esc(x.name)}</option>`).join('');
    if (sel && !v.some(x => x.name === sel)) $('avVozNome').insertAdjacentHTML('beforeend', `<option value="${esc(sel)}">${esc(sel)} (não instalada)</option>`);
    $('avVozNome').value = sel;
    $('avVozDica').textContent = v.length ? `${v.length} ${v.length > 1 ? 'vozes instaladas' : 'voz instalada'} em português do Brasil. Funciona sem internet.`
      : 'Nenhuma voz em português do Brasil neste Windows: só o alerta vai tocar. Instale em Configurações do Windows → Hora e idioma → Fala → Adicionar vozes → Português (Brasil) e abra o aplicativo de novo.';
  }
  function mostrarSilencio(a) {
    silenciado = a.silenciado_seg > 0;
    $('btnSilenciar').textContent = silenciado ? `Silenciado até ${a.silenciado_ate}: ligar de novo` : 'Silenciar por 1 hora';
  }
  async function carregarAvisos() {
    const j = await get('/api/farol/audio'), a = j.data;
    testeFala = j.teste;
    $('avSom').checked = a.som; $('avVoz').checked = a.voz; $('avPesagem').checked = a.na_pesagem;
    $('avVolume').value = a.volume; $('avVelocidade').value = a.velocidade;
    rotulosAv(); listarVozes(a.voz_nome); mostrarSilencio(a);
  }
  ['avVolume', 'avVelocidade'].forEach(i => $(i).addEventListener('input', rotulosAv));
  if ('speechSynthesis' in window) speechSynthesis.addEventListener('voiceschanged', () => listarVozes());
  $('btnSalvarAv').addEventListener('click', async () => {
    const j = await post('/api/farol/audio', formAv());
    msg('msgAv', j.message, j.success ? 'ok' : 'erro');
    if (j.success) LEAlarme.mudou();
  });
  $('btnTesteSirene').addEventListener('click', async () => {
    msg('msgAv', 'Tocando o alerta…', 'ok');
    const ok = await LEAlarme.testarAlerta(formAv());
    msg('msgAv', ok ? 'Alerta tocado. Se não ouviu, confira o volume do Windows e a caixa de som.' : 'O Windows não liberou o som. Toque no botão de novo.', ok ? 'ok' : 'erro');
  });
  $('btnTesteVoz').addEventListener('click', async () => {
    msg('msgAv', testeFala.join(' '), 'ok');
    const ok = await LEAlarme.testarVoz(testeFala, formAv());
    if (!ok) msg('msgAv', LEAlarme.vozes().length ? 'A voz não terminou de falar. Tente outra voz da lista.' : $('avVozDica').textContent, 'erro');
  });
  $('btnPararTeste').addEventListener('click', () => LEAlarme.calar());
  $('btnSilenciar').addEventListener('click', async () => {
    const j = await post('/api/farol/silenciar', { minutos: silenciado ? 0 : 60 });
    if (j.success) mostrarSilencio(j.audio);
  });

  // ── Sair ───────────────────────────────────────────────────
  $('btnSair').addEventListener('click', async () => {
    const b = $('btnSair');
    const t = window.__TAURI__ && window.__TAURI__.core;
    if (!t) { msg('msgSit', 'Fora do aplicativo (modo de desenvolvimento): feche a janela do navegador.', 'alerta'); return; }
    b.disabled = true; b.textContent = 'Saindo…';
    try {
      await t.invoke('exit_app');
    } catch (e) {
      b.disabled = false; b.textContent = 'Sair do aplicativo';
      msg('msgSit', 'Não consegui fechar o aplicativo (' + (e && e.message ? e.message : e) + '). Feche pela janela.', 'erro');
    }
  });

  carregarPc(); carregarDb(); carregarSituacao(); carregarBackups(); carregarAvisos();
  setInterval(() => { if (!document.hidden) carregarSituacao(); }, 5000);
})();
