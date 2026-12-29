// Farol da Expedição — painel do dia, histórico e avisos. Tudo vem de /api/farol (SQLite local).
(function () {
  'use strict';
  const PAINEL_MS = 15000, STATUS_MS = 5000, HIST_MAX = 500;
  const $ = id => document.getElementById(id);
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const n2 = new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 2 }), n1 = new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 1 });
  const kg = v => v == null ? '—' : n2.format(v), pct = v => v == null ? '—' : n1.format(v) + '%';
  const p2 = n => String(n).padStart(2, '0');
  const iso = d => `${d.getFullYear()}-${p2(d.getMonth() + 1)}-${p2(d.getDate())}`;
  const mais = (s, n) => { const d = new Date(s + 'T12:00:00'); d.setDate(d.getDate() + n); return iso(d); };
  const br = s => `${s.slice(8, 10)}/${s.slice(5, 7)}`;
  // Hora; com o dia quando cai fora do dia programado (rota que vira a meia-noite).
  const hora = (s, dia) => !s ? '—' : s.slice(11, 16) + (dia && s.slice(0, 10) !== dia ? ` (${br(s)})` : '');
  const tempo = m => { const a = Math.abs(m); return a < 60 ? `${a} min` : `${Math.floor(a / 60)}h${p2(a % 60)}`; };
  async function get(url) {
    const j = await (await fetch(url, { cache: 'no-store' })).json();
    if (!j.success) throw new Error(j.message || 'Erro ao ler os dados.');
    return j;
  }

  // ── Relógio ──────────────────────────────────────────────────
  setInterval(function relogio() {
    const d = new Date();
    $('relData').textContent = d.toLocaleDateString('pt-BR', { weekday: 'long', day: '2-digit', month: '2-digit', year: 'numeric' });
    $('relHora').textContent = d.toLocaleTimeString('pt-BR');
    return relogio;
  }(), 1000);

  // ═════════════════════════════════════════════════════════════
  //  HOJE
  // ═════════════════════════════════════════════════════════════
  let dia = null, dados = null, filtro = '', pedido = 0;      // dia null = sempre o dia atual (vira sozinho à meia-noite)

  async function carregarDia() {
    const este = ++pedido;
    try {
      const j = await get(`/api/farol/painel?data=${dia || ''}&planta=${encodeURIComponent($('dPlanta').value)}`);
      if (este !== pedido) return;                            // chegou depois de outra escolha
      dados = j;
      $('dData').value = j.data;
      mostrarDia();
    } catch (e) {
      if (este !== pedido) return;
      if (!dados) $('dLinhas').innerHTML = `<tr><td colspan="9" class="vazio">${esc(e.message)}</td></tr>`;
      $('dAviso').hidden = false; $('dAviso').textContent = 'Não consegui atualizar o Farol. Tentando de novo…';
    }
  }

  function visiveis() {
    const q = document.body.classList.contains('tv') ? '' : $('dBusca').value.trim().toLowerCase();
    const f = { atrasado: ['atrasado'], proximo: ['proximo'], pendente: ['pendente', 'proximo', 'atrasado', 'sem_horario'], expedido: ['expedido', 'expedido_atraso'] }[filtro];
    return dados.linhas.filter(l => (!f || f.includes(l.status)) && (!q || [l.cliente, l.contrato, l.rota_codigo, l.rota_nome].some(x => String(x).toLowerCase().includes(q))));
  }
  const tempoLinha = l => l.minutos == null ? '—' : l.expedido_em ? (l.minutos < 0 ? `${tempo(l.minutos)} de atraso` : 'no prazo')
    : l.minutos < 0 ? `${tempo(l.minutos)} de atraso` : `faltam ${tempo(l.minutos)}`;
  const situacao = l => `<span class="bdg ${l.farol}">${esc(l.rotulo)}</span>`;

  function mostrarDia() {
    const j = dados, k = j.kpis;
    $('kProg').textContent = k.programados;
    $('kProgSub').textContent = `${new Set(j.linhas.map(l => l.planta + l.rota_codigo)).size} rotas`;
    $('kExp').textContent = k.expedidos; $('kExpSub').textContent = `${kg(k.kg_expedido)} kg`;
    $('kPend').textContent = k.pendentes; $('kPendSub').textContent = `${k.proximos} perto do limite`;
    $('kAtr').textContent = k.atrasados; $('kAtrSub').textContent = `${k.atrasados_pendentes} pendentes, ${k.expedidos_atraso} já saíram`;
    $('cAtr').classList.toggle('ativo', k.atrasados_pendentes > 0);
    $('kPct').textContent = pct(k.percentual); $('kPctBarra').style.width = (k.percentual || 0) + '%';
    $('nTodos').textContent = k.programados; $('nAtrasado').textContent = k.atrasados_pendentes; $('nProximo').textContent = k.proximos;
    $('nPendente').textContent = k.pendentes; $('nExpedido').textContent = k.expedidos;

    const velho = j.recebido_em && (new Date(j.agora.replace(' ', 'T')) - new Date(j.recebido_em.replace(' ', 'T'))) / 60000;
    const aviso = !j.recebido_em ? 'Ainda não recebi os dados do LaundryControl. Chame o TI.'
      : j.sem_programacao ? 'As rotas ainda não foram importadas no LaundryControl. Chame o líder.'
      : j.antes_inicio ? 'Este dia é anterior à primeira importação das rotas.'
      : j.futuro ? 'Prévia: este dia ainda não começou.'
      : velho > 10 ? `Sem contato com o banco central desde ${hora(j.recebido_em, j.hoje)}. Pesos lançados em outros computadores podem faltar aqui.` : '';
    $('dAviso').hidden = !aviso; $('dAviso').textContent = aviso;

    const l = visiveis();
    $('dLinhas').innerHTML = l.map(x => `<tr class="${x.status}">
      <td>${situacao(x)}<span class="tempo">${esc(tempoLinha(x))}</span></td>
      <td class="nome">${esc(x.cliente)}</td><td class="rota">${esc(x.rota_codigo)}<small>${esc(x.rota_nome)}</small></td>
      <td class="num col-seq">${x.sequencia ?? '—'}</td><td class="col-saida">${esc(hora(x.saida_em, x.data))}</td>
      <td>${x.janela_ate ? esc(`${x.janela_de || ''}–${x.janela_ate}`) : '—'}</td>
      <td>${esc(hora(x.expedido_em, x.data))}${x.envio === 'aguardando' ? '<small>aguardando envio</small>' : x.envio === 'erro' ? '<small class="alerta">não enviado</small>' : ''}</td>
      <td class="num">${kg(x.peso_kg)}</td><td class="op">${esc(x.operador || '—')}</td></tr>`).join('')
      || `<tr><td colspan="9" class="vazio">${j.linhas.length ? 'Nenhum cliente com este filtro.' : 'Nenhum cliente programado neste dia.'}</td></tr>`;

    const ab = j.alertas.filter(a => !a.resolvido), res = j.alertas.filter(a => a.resolvido);
    $('aResumo').textContent = j.alertas.length ? `${ab.length} em aberto, ${res.length} ${res.length === 1 ? 'resolvido' : 'resolvidos'}` : '';
    $('aLista').innerHTML = [...ab, ...res].map(a => `<li class="${a.tipo}${a.resolvido ? ' resolvido' : ''}"><b>${a.resolvido ? 'Resolvido' : esc(a.tipo_rotulo)}<span>${esc(hora(a.momento, j.data))}</span></b>${esc(a.mensagem)}</li>`).join('')
      || '<li class="nada">Nenhum alerta.</li>';
    $('rodapeDados').textContent = j.recebido_em ? `Dados recebidos às ${hora(j.recebido_em, j.hoje)}` : 'Nenhum dado recebido';
  }

  const irDia = d => { dia = d === iso(new Date()) ? null : d; document.querySelector('.tabela-rola').scrollTop = 0; carregarDia(); };
  $('diaAnt').addEventListener('click', () => irDia(mais($('dData').value || iso(new Date()), -1)));
  $('diaProx').addEventListener('click', () => irDia(mais($('dData').value || iso(new Date()), 1)));
  $('diaHoje').addEventListener('click', () => irDia(iso(new Date())));
  $('dData').addEventListener('change', e => { if (e.target.value) irDia(e.target.value); });
  $('dPlanta').addEventListener('change', carregarDia);
  $('dBusca').addEventListener('input', () => dados && mostrarDia());
  document.querySelectorAll('[data-f]').forEach(b => b.addEventListener('click', () => {
    filtro = b.dataset.f;
    document.querySelectorAll('[data-f]').forEach(x => x.classList.toggle('ativo', x === b));
    if (dados) mostrarDia();
  }));

  // ── Exportar (CSV que o Excel em português abre direto) ──────
  function exportar(nome, cab, linhas) {
    const c = v => { let s = v == null ? '' : typeof v === 'number' ? String(v).replace('.', ',') : String(v); if (/^[=+\-@]/.test(s) && typeof v !== 'number') s = "'" + s; return `"${s.replace(/"/g, '""')}"`; };
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob(['\ufeff' + [cab, ...linhas].map(l => l.map(c).join(';')).join('\r\n')], { type: 'text/csv;charset=utf-8' }));
    a.download = nome; a.click();
    setTimeout(() => URL.revokeObjectURL(a.href), 60000);
  }
  const CAB = ['Data', 'Situação', 'Cliente', 'Contrato', 'Rota', 'Nome da rota', 'Sequência', 'Saída', 'Limite', 'Expedido em', 'Minutos até o limite', 'Peso (kg)', 'Operador', 'Planta'];
  const linhaCsv = l => [l.data, l.rotulo, l.cliente, l.contrato, l.rota_codigo, l.rota_nome, l.sequencia, l.saida_em, l.limite_em, l.expedido_em, l.minutos, l.peso_kg, l.operador, l.planta];
  $('dExportar').addEventListener('click', () => dados && exportar(`Farol da Expedicao ${dados.data}.csv`, CAB, visiveis().map(linhaCsv)));

  // ═════════════════════════════════════════════════════════════
  //  HISTÓRICO
  // ═════════════════════════════════════════════════════════════
  let hist = null, gDia = null, gPont = null, pedidoH = 0;
  const cor = v => getComputedStyle(document.documentElement).getPropertyValue(v).trim();
  const vazio = (c, t = 'Sem dados no período.') => `<tr><td colspan="${c}" class="vazio">${t}</td></tr>`;

  function periodo(p) {
    const h = new Date();
    if (p === 'mes') return [iso(new Date(h.getFullYear(), h.getMonth(), 1)), iso(h)];
    if (p === 'mes_ant') return [iso(new Date(h.getFullYear(), h.getMonth() - 1, 1)), iso(new Date(h.getFullYear(), h.getMonth(), 0))];
    return [mais(iso(h), -29), iso(h)];
  }
  async function carregarHist() {
    const este = ++pedidoH;
    const q = new URLSearchParams({ de: $('hDe').value, ate: $('hAte').value, planta: $('hPlanta').value, cliente: $('hCliente').value, rota: $('hRota').value, status: $('hStatus').value });
    $('tReg').innerHTML = vazio(9, 'Carregando…');
    let j;
    try { j = await get('/api/farol/historico?' + q); }
    catch (e) { if (este === pedidoH) { $('hAviso').hidden = false; $('hAviso').textContent = e.message; $('tReg').innerHTML = vazio(9, esc(e.message)); } return; }
    if (este !== pedidoH) return;
    hist = j;
    const k = j.kpis;
    $('hAviso').hidden = !!j.historico_em && !j.farol_erro;
    $('hAviso').textContent = j.farol_erro ? 'O histórico do LaundryControl não foi recebido. Chame o TI.' : 'O histórico do LaundryControl ainda não foi recebido.';
    $('hProg').textContent = k.programados; $('hPrazo').textContent = k.expedidos_prazo; $('hKg').textContent = `${kg(k.kg_expedido)} kg expedidos`;
    $('hTarde').textContent = k.expedidos_atraso; $('hNao').textContent = k.atrasados_pendentes;
    $('hPont').textContent = pct(k.pontualidade); $('hPontBarra').style.width = (k.pontualidade || 0) + '%';
    $('tCli').innerHTML = j.por_cliente.map(c => `<tr><td class="nome">${esc(c.nome)}</td><td class="num">${c.programados}</td><td class="num">${c.no_prazo}</td><td class="num">${c.com_atraso + c.atrasados}</td><td class="num">${pct(c.pontualidade)}</td></tr>`).join('') || vazio(5);
    $('tRota').innerHTML = j.por_rota.map(c => `<tr><td class="nome">${esc(c.nome)}</td><td class="num">${c.programados}</td><td class="num">${c.expedidos}</td><td class="num">${kg(c.kg)}</td><td class="num">${pct(c.pontualidade)}</td></tr>`).join('') || vazio(5);
    $('tOp').innerHTML = j.por_operador.sort((a, b) => b.expedidos - a.expedidos).map(c => `<tr><td class="nome">${esc(c.nome)}</td><td class="num">${c.expedidos}</td><td class="num">${kg(c.kg)}</td><td class="num">${pct(c.expedidos ? c.no_prazo / c.expedidos * 100 : null)}</td></tr>`).join('') || vazio(4, 'Nenhuma expedição no período.');
    $('hTotal').textContent = j.linhas.length > HIST_MAX ? `mostrando ${HIST_MAX} de ${j.linhas.length}; o Excel leva todos` : `${j.linhas.length} registros`;
    $('tReg').innerHTML = j.linhas.slice(0, HIST_MAX).map(l => `<tr><td>${br(l.data)}</td><td>${situacao(l)}</td><td class="nome">${esc(l.cliente)}</td><td class="rota">${esc(l.rota_codigo)}<small>${esc(l.rota_nome)}</small></td><td class="num">${l.sequencia ?? '—'}</td><td>${esc(hora(l.limite_em, l.data))}</td><td>${esc(hora(l.expedido_em, l.data))}</td><td class="num">${kg(l.peso_kg)}</td><td class="op">${esc(l.operador || '—')}</td></tr>`).join('') || vazio(9, 'Nenhum cliente programado no período.');
    graficos(j.por_dia);
  }

  function graficos(d) {
    const u = parseFloat(getComputedStyle(document.body).fontSize) / 14;
    const fonte = { family: 'JetBrains Mono', size: 12 * u }, tick = { color: cor('--muted2'), font: fonte }, grade = { color: 'rgba(255,255,255,.05)' };
    const base = y => ({ responsive: true, maintainAspectRatio: false, animation: false, interaction: { mode: 'index', intersect: false },
      plugins: { legend: { display: false }, tooltip: { titleFont: fonte, bodyFont: fonte } },
      scales: { x: { ticks: { ...tick, maxRotation: 0, autoSkip: true }, grid: { display: false } }, y } });
    const labels = d.map(x => br(x.data)), sup = cor('--surface');
    const serie = (label, k, c) => ({ label, data: d.map(x => x[k]), backgroundColor: cor(c), borderColor: sup, borderWidth: { left: 1, right: 1 }, borderRadius: 4, maxBarThickness: 22 });
    gDia?.destroy(); gPont?.destroy();
    gDia = new Chart($('gDia'), { type: 'bar', data: { labels, datasets: [serie('Expedidos', 'expedidos', '--green'), serie('Atrasos', 'atrasados', '--red')] },
      options: base({ beginAtZero: true, ticks: { ...tick, precision: 0 }, grid: grade }) });
    gPont = new Chart($('gPont'), { type: 'line', data: { labels, datasets: [{ label: 'Pontualidade (%)', data: d.map(x => x.pontualidade), borderColor: cor('--teal'), backgroundColor: cor('--teal'), borderWidth: 2, pointRadius: 4, pointBorderColor: sup, pointBorderWidth: 2, spanGaps: true }] },
      options: base({ min: 0, max: 100, ticks: tick, grid: grade }) });
  }
  document.querySelectorAll('[data-p]').forEach(b => b.addEventListener('click', () => {
    document.querySelectorAll('[data-p]').forEach(x => x.classList.toggle('ativo', x === b));
    [$('hDe').value, $('hAte').value] = periodo(b.dataset.p);
    carregarHist();
  }));
  ['hDe', 'hAte'].forEach(i => $(i).addEventListener('change', () => { document.querySelectorAll('[data-p]').forEach(x => x.classList.remove('ativo')); if ($('hDe').value && $('hAte').value) carregarHist(); }));
  ['hPlanta', 'hCliente', 'hRota', 'hStatus'].forEach(i => $(i).addEventListener('change', carregarHist));
  $('hExportar').addEventListener('click', () => hist && exportar(`Historico Expedicao ${hist.de} a ${hist.ate}.csv`, CAB, hist.linhas.map(linhaCsv)));

  // ═════════════════════════════════════════════════════════════
  //  Abas, Modo TV, conexão e som
  // ═════════════════════════════════════════════════════════════
  function aba(qual) {
    document.querySelectorAll('.aba').forEach(b => b.classList.toggle('ativa', b.dataset.aba === qual));
    $('aba-dia').hidden = qual !== 'dia'; $('aba-hist').hidden = qual !== 'hist';
    if (qual === 'hist') { if (!$('hDe').value) [$('hDe').value, $('hAte').value] = periodo('mes'); carregarHist(); }
    else carregarDia();
  }
  document.querySelectorAll('.aba').forEach(b => b.addEventListener('click', () => aba(b.dataset.aba)));

  // Modo TV: só hoje, letras maiores, sem filtros. Fica lembrado neste computador.
  // Na janela da televisão (?tv=1, aberta pelo aplicativo na segunda tela) ele já começa ligado.
  const janelaTv = new URLSearchParams(location.search).has('tv');
  document.body.classList.toggle('janela-tv', janelaTv);
  function tv(liga, tela = true) {
    document.body.classList.toggle('tv', liga);
    $('btnTv').setAttribute('aria-pressed', liga); $('tvTexto').textContent = liga ? 'Sair do Modo TV' : 'Modo TV';
    if (!janelaTv) localStorage.setItem('farol-tv', liga ? '1' : '');
    if (liga) { filtro = ''; dia = null; document.querySelectorAll('[data-f]').forEach(x => x.classList.toggle('ativo', !x.dataset.f)); aba('dia'); }
    if (janelaTv) return;                                   // a janela já ocupa a TV inteira
    if (tela && liga) document.documentElement.requestFullscreen?.().catch(() => {});
    if (tela && !liga && document.fullscreenElement) document.exitFullscreen();
  }
  // Ninguém mexe na TV: a lista passa sozinha, página por página, e volta aos atrasados no topo.
  let mexeu = 0;
  ['pointerdown', 'wheel', 'keydown'].forEach(e => document.addEventListener(e, () => { mexeu = Date.now(); }, { passive: true }));
  setInterval(() => {
    const t = document.querySelector('#aba-dia .tabela-rola');
    if (!document.body.classList.contains('tv') || Date.now() - mexeu < 30000 || t.scrollHeight <= t.clientHeight + 4) return;
    const fim = t.scrollTop + t.clientHeight >= t.scrollHeight - 4;
    t.scrollTo({ top: tocava || fim ? 0 : t.scrollTop + t.clientHeight * .75, behavior: 'smooth' });
  }, 8000);
  $('btnTv').addEventListener('click', () => tv(!document.body.classList.contains('tv')));

  const CONEXAO = { connected: ['ok', 'MySQL conectado'], syncing: ['syncing', 'Sincronizando…'], disconnected: ['error', 'Trabalhando localmente'], worker_down: ['error', 'Sincronização parada'],
                    not_configured: ['', 'MySQL não configurado'], schema_missing: ['error', 'Faltam tabelas no MySQL'], error: ['error', 'Erro no MySQL'] };
  async function status() {
    let s = null; try { s = await get('/api/sync/status'); } catch { /* servidor local fora */ }
    const [c, t] = s ? CONEXAO[s.state] || ['', 'Verificando…'] : ['error', 'Sem resposta do aplicativo'];
    $('syncDot').className = 'sync-dot ' + c; $('syncTexto').textContent = t + (s?.pending ? `, ${s.pending} para enviar` : '');
  }

  const menu = abre => { $('somMenu').hidden = !abre; $('btnSom').setAttribute('aria-expanded', abre); };
  $('btnSom').addEventListener('click', e => { e.stopPropagation(); menu($('somMenu').hidden); });
  document.addEventListener('click', () => menu(false));
  document.addEventListener('keydown', e => { if (e.key === 'Escape') menu(false); });
  document.querySelectorAll('[data-min]').forEach(b => b.addEventListener('click', () => LEAlarme.silenciar(+b.dataset.min).catch(() => {})));
  $('btnParar').addEventListener('click', () => LEAlarme.parar());

  const situacaoAviso = a => a.tipo === 'atrasado' ? `LIMITE DAS ${a.limite} ULTRAPASSADO.` : a.tipo === 'proximo' ? `FALTAM ${a.minutos} MIN PARA O LIMITE DAS ${a.limite}.` : 'SEM EXPEDIÇÃO NO FIM DO EXPEDIENTE.';
  let tocava = null, sumir = 0;
  LEAlarme.iniciar('farol', a => {
    const f = $('faixa');
    f.hidden = !a.tocando;
    if (a.tocando) { f.classList.toggle('proximo', a.tocando.tipo === 'proximo'); $('faixaTexto').textContent = `${a.tocando.texto} ${situacaoAviso(a.tocando)}`; }
    if (tocava && !a.tocando && !$('aba-dia').hidden) carregarDia();
    tocava = a.tocando;
    const desligado = !a.audio.som && !a.audio.voz, mudo = desligado || a.audio.silenciado_seg > 0;
    $('btnSom').classList.toggle('mudo', mudo);
    $('somTexto').textContent = desligado ? 'Som desligado' : mudo ? `Mudo até ${a.audio.silenciado_ate}` : 'Som ligado';
    $('somVoltar').hidden = desligado || !mudo;
    // Some só depois do toque: se sumisse entre apertar e soltar, a tela subiria e o toque no botão se perderia.
    const pedir = a.bloqueado && !mudo;
    clearTimeout(sumir);
    if (pedir) $('faixaToque').hidden = false; else sumir = setTimeout(() => { $('faixaToque').hidden = true; }, 500);
  });

  // ── Início ───────────────────────────────────────────────────
  (async () => {
    try {
      const f = await get('/api/farol/filtros');
      const pl = f.plantas.map(p => `<option value="${p.id}">${esc(p.nome)}</option>`).join('');
      for (const id of ['dPlanta', 'hPlanta']) {
        $(id).innerHTML = '<option value="0">Todas as plantas</option>' + pl; $(id).value = f.planta || 0;
        $(id).hidden = f.plantas.length < 2;
      }
      $('hCliente').innerHTML = '<option value="">Todos os clientes</option>' + f.clientes.map(c => `<option value="${esc(c.chave)}">${esc(c.nome)}</option>`).join('');
      $('hRota').innerHTML = '<option value="">Todas as rotas</option>' + f.rotas.map(r => `<option value="${esc(r.codigo)}">${esc(r.codigo)}${r.nome ? ' — ' + esc(r.nome) : ''}</option>`).join('');
    } catch { /* o painel mostra o erro */ }
    if (janelaTv || localStorage.getItem('farol-tv')) tv(true, false); else if (location.hash === '#historico') aba('hist'); else await carregarDia();
    window.FAROL_PRONTO = true;
  })();
  status();
  setInterval(() => { if (!$('aba-dia').hidden) carregarDia(); }, PAINEL_MS);
  setInterval(status, STATUS_MS);
})();
