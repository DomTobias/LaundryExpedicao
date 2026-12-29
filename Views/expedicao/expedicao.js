// ════════════════════════════════════════════════════════════════
//  LaundryExpedição — tela do operador
//  Peso → OK → rota → cliente (tocar no cliente já salva).
//  Uma única página; os passos trocam sem recarregar.
//  Datas e horas vêm sempre do PHP local (nunca de toISOString, que é UTC).
// ════════════════════════════════════════════════════════════════
(function () {
  'use strict';

  // ── Constantes ────────────────────────────────────────────────
  const LIMITE_KG        = 50000;   // limite do LaundryControl (validarDados)
  const OCIOSO_SEG       = 60;      // passos 2 e 3: volta ao passo 1 sem interação
  const CONTAGEM_SEG     = 10;      // contagem visível nos últimos N segundos
  const SALVO_SEG        = 6;       // passo 4 volta sozinho
  const ENGRENAGEM_MS    = 3000;    // segurar para abrir as configurações
  const ESTADO_MS        = 5000;    // atualização da lista de rotas e lançamentos
  const STATUS_MS        = 5000;    // atualização do indicador de conexão
  const MAX_INTEIROS     = 5;
  const MAX_DECIMAIS     = 2;

  const $  = id => document.getElementById(id);
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const fmtKg = n => new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 2 }).format(n);
  const DIAS = ['DOMINGO', 'SEGUNDA', 'TERÇA', 'QUARTA', 'QUINTA', 'SEXTA', 'SÁBADO'];
  const diaSemana = d => DIAS[new Date(d + 'T12:00:00').getDay()];   // 'YYYY-MM-DD' → 'SEGUNDA'
  const hora = s => (s || '').slice(11, 16);          // 'YYYY-MM-DD HH:MM:SS' → 'HH:MM'

  // ── Estado ────────────────────────────────────────────────────
  let passo = 1;
  let digitado = '';            // peso como o operador digitou, ex.: "1234,5"
  let estado = null;            // última resposta VÁLIDA de /api/expedicao/estado (mantida se uma atualização falhar)
  let estadoFalhou = false;     // a última tentativa falhou (só importa enquanto não houve resposta válida)
  let ultimoStatus = undefined; // última resposta de /api/sync/status (undefined = ainda não verificou)
  let rotaSel = null;           // chave da rota escolhida
  let gravando = false;         // bloqueia toque duplo no cliente
  let lancamento = null;        // último salvo (passo 4)
  let modalAberto = false;
  let modalOpcoes = {};         // { teclaNao: true } → Enter e Esc escolhem o primeiro botão ("Não")
  let saindo = false;

  // ── API ───────────────────────────────────────────────────────
  async function api(path, body) {
    const opt = body === undefined ? { cache: 'no-store' }
      : { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) };
    const r = await fetch(path, opt);
    let j = null;
    try { j = await r.json(); } catch { /* resposta não JSON */ }
    if (!j) throw new Error('resposta inválida');
    return j;
  }

  // ═════════════════════════════════════════════════════════════
  //  PASSO 1 — peso
  // ═════════════════════════════════════════════════════════════
  const pesoNum = () => digitado === '' ? 0 : parseFloat(digitado.replace(',', '.'));

  function mostrarPeso() {
    const el = $('pesoVal');
    if (digitado === '') { el.textContent = '0'; el.classList.add('vazio'); }
    else {
      const [i, d] = digitado.split(',');
      const int = new Intl.NumberFormat('pt-BR').format(parseInt(i || '0', 10));
      el.textContent = d === undefined ? int : `${int},${d}`;
      el.classList.remove('vazio');
    }
    el.classList.toggle('comprido', el.textContent.length > 7);   // ex.: 1.234,56: letra menor para não cortar o número
    $('btnOk').disabled = bloqueado() || !(pesoNum() > 0);
  }

  function tecla(k) {
    if (bloqueado()) return;
    if (k === 'back') digitado = digitado.slice(0, -1);
    else if (k === ',' || k === '.') {
      if (!digitado.includes(',')) digitado = (digitado === '' ? '0' : digitado) + ',';
    } else if (/^[0-9]$/.test(k)) {
      const [i, d] = digitado.split(',');
      if (d !== undefined) { if (d.length < MAX_DECIMAIS) digitado += k; }
      else if (i === '0') digitado = k;
      else if (i.length < MAX_INTEIROS) digitado += k;
    }
    mostrarPeso();
  }

  function ok() {
    const kg = pesoNum();
    if (!(kg > 0) || bloqueado()) return;
    if (kg > LIMITE_KG) {
      return aviso('Peso muito alto', `${fmtKg(kg)} kg passa do limite de ${fmtKg(LIMITE_KG)} kg. Confira o peso.`, 'Corrigir');
    }
    const maxSemPergunta = estado?.peso_max_pergunta ?? 2000;
    if (kg > maxSemPergunta) {
      return pergunta(`${fmtKg(kg)} kg. Está certo?`, 'Confira o peso líquido.',
        [{ t: 'Não, corrigir', c: 'btn-confirm-stay' }, { t: 'Sim', c: 'btn-confirm-ok', f: () => irPara(2) }]);
    }
    irPara(2);
  }

  function bloqueado() { return !!motivoBloqueio(); }

  // Motivo de não haver rotas (vem do servidor) → frase curta + código para o TI.
  // quem: 'ti' (Chame o TI), 'lider' (Chame o líder) ou 'carregando'.
  const FALTA_TI = { t: 'Falta configurar.', s: 'Chame o TI.', quem: 'ti' };
  const NAO_IMPORTADAS = { t: 'As rotas ainda não foram importadas.', s: 'Chame o líder.', quem: 'lider' };
  const MOTIVOS = {
    mysql:                     { ...FALTA_TI, c: 'MYSQL' },
    sem_tabelas:               { ...FALTA_TI, c: 'SEM-TABELAS' },
    erro_banco:                { ...FALTA_TI, c: 'ERRO-BANCO' },
    escolher_planta:           { ...FALTA_TI, c: 'ESCOLHER-PLANTA' },
    operador:                  { ...FALTA_TI, c: 'OPERADOR' },
    aguardando_primeira_carga: { t: 'Carregando as rotas…', s: '', quem: 'carregando', c: '' },
    sem_planta:                { ...NAO_IMPORTADAS, c: 'SEM-PLANTA' },
    sem_programacao:           { ...NAO_IMPORTADAS, c: 'SEM-PROGRAMACAO' },
    sem_rota_hoje:             { t: 'Nenhuma rota para hoje.', s: 'Chame o líder.', quem: 'lider', c: 'SEM-ROTA-HOJE' },
  };

  function motivoBloqueio() {
    // Sem nenhuma resposta válida o OK fica desligado: carregando, ou falhou.
    if (!estado) return estadoFalhou
      ? { t: 'Não consegui abrir as rotas.', s: 'Chame o TI.', quem: 'ti', c: 'ESTADO-FALHOU' }
      : MOTIVOS.aguardando_primeira_carga;
    const m = estado.motivo_sem_rotas;
    if (m) return MOTIVOS[m] || { ...FALTA_TI, c: String(m).toUpperCase() };
    if (estado.falta && estado.falta.length) return { ...FALTA_TI, c: 'FALTA' };
    if (!estado.rotas || !estado.rotas.length) return MOTIVOS.sem_rota_hoje;
    return null;
  }

  function mostrarBloqueio() {
    const m = motivoBloqueio();
    $('bloqueio').hidden = !m;
    $('teclado').hidden = !!m;
    if (m) {
      $('bloqueio').classList.toggle('carregando', m.quem === 'carregando');
      $('bloqueioTitulo').textContent = m.t;
      $('bloqueioTexto').textContent = m.s;
      $('bloqueioTexto').hidden = !m.s;
      $('bloqueioCodigo').textContent = m.c ? `Código: ${m.c}` : '';
      $('bloqueioCodigo').hidden = !m.c;
    }
    mostrarPeso();
    mostrarStatus();
  }

  function mostrarRecentes() {
    const lista = (estado?.recentes || []).slice(0, 3);
    $('recentes').innerHTML = lista.length ? lista.map((r, i) => {
      const aviso = AVISO_ENVIO[r.status_envio];
      return `
      <li class="rec${aviso ? ' alerta' : ''}">
        <span class="rec-ic" aria-hidden="true">${aviso ? '!' : '✓'}</span>
        <span class="rec-nome">${esc(r.cliente)}</span>
        <span class="rec-peso">${esc(fmtKg(r.peso_kg))} kg</span>
        <span class="rec-hora">${esc(hora(r.data_hora))}${aviso ? ` · <strong>${esc(aviso)}</strong>` : ''}</span>
        ${i === 0 && podeDesfazer(r) ? `<button class="btn-desfazer-rec" data-uuid="${esc(r.uuid)}">Desfazer</button>` : ''}
      </li>`; }).join('') : '<li class="rec-vazio">Nenhum lançamento ainda.</li>';
  }
  // aguardando e enviado ficam com ✓; os outros não valeram (ou ainda não) e dizem por quê.
  const AVISO_ENVIO = { conflito: 'Já lançado por outro. Não valeu.', erro: 'Chame o TI.' };

  // O servidor informa quantos segundos ainda restam para desfazer; contamos a partir da resposta.
  function podeDesfazer(r) {
    return r.pode_desfazer && r._expira && Date.now() < r._expira;
  }

  // ═════════════════════════════════════════════════════════════
  //  PASSO 2 — rota
  // ═════════════════════════════════════════════════════════════
  function rotaAtual() { return (estado?.rotas || []).find(r => r.chave === rotaSel) || null; }

  function mostrarRotas() {
    $('p2Peso').textContent = `${fmtKg(pesoNum())} kg`;
    const rotas = estado?.rotas || [];
    if (!rotas.length) {
      $('rotas').innerHTML = `<div class="vazio-grande"><strong>Nenhuma rota para hoje.</strong><span>Chame o líder.</span></div>`;
      return;
    }
    $('rotas').innerHTML = rotas.map(r => {
      const completa = r.total > 0 && r.prontos >= r.total;
      const pct = r.total ? Math.round(r.prontos / r.total * 100) : 0;
      return `
        <button class="pi-card rota${completa ? ' pronto' : ''}${r.chave === estado.ultima_rota ? ' ultima' : ''}" data-rota="${esc(r.chave)}">
          <div class="pi-text">
            ${r.ontem ? '<span class="etiqueta">Saída de ontem</span>' : ''}
            ${r.amanha ? '<span class="etiqueta">Saída de amanhã</span>' : ''}
            <div class="rota-topo"><span class="rota-cod">${esc(r.codigo)}</span>${r.saida ? `<span class="rota-saida">Saída ${esc(r.saida)}</span>` : ''}</div>
            ${r.nome ? `<strong>${esc(r.nome)}</strong>` : ''}
            <span class="linha">
              ${completa ? '<span class="pronto-palavra">✓ Tudo pronto</span>' : `<span>${r.prontos} de ${r.total} prontos</span>`}
            </span>
            <div class="progresso"><i style="width:${pct}%"></i></div>
          </div>
        </button>`;
    }).join('');
  }

  // ═════════════════════════════════════════════════════════════
  //  PASSO 3 — cliente
  // ═════════════════════════════════════════════════════════════
  function ordenarClientes(lista) {
    const k = c => [c.pronto ? 1 : 0, c.sequencia == null ? 1 : 0, c.sequencia ?? 0, c.nome];
    return lista.slice().sort((a, b) => {
      const x = k(a), y = k(b);
      for (let i = 0; i < x.length; i++) {
        if (x[i] < y[i]) return -1;
        if (x[i] > y[i]) return 1;
      }
      return 0;
    });
  }

  // Só visual: nome comprido ganha um cartão de duas colunas.
  const longo = c => c.nome.length > 40 ? ' longo' : '';

  function mostrarClientes() {
    const r = rotaAtual();
    if (!r) { irPara(2); return; }
    $('p3Peso').textContent = `${fmtKg(pesoNum())} kg`;
    // Mesma linha do cabeçalho do SCANOUT: código, dia, hora de saída e nome.
    $('p3Rota').textContent = `ROTA: ${[r.codigo, diaSemana(r.data_agenda), r.saida].filter(Boolean).join(' ')}${r.nome ? ` - ${r.nome}` : ''}`;
    $('clientes').innerHTML = ordenarClientes(r.clientes).map(c => c.pronto ? `
        <button class="pi-card cliente pronto${longo(c)}" data-prog="${c.programacao_id}">
          <div class="seq" aria-hidden="true">✓</div>
          <div class="pi-text">
            <strong>${esc(c.nome)}</strong>
            <span class="linha"><span class="pronto-palavra">Pronto</span>
              ${c.peso_kg != null ? `<span>${esc(fmtKg(c.peso_kg))} kg</span>` : ''}
              ${c.hora ? `<span>${esc(c.hora)}</span>` : ''}</span>
          </div>
        </button>` : `
        <button class="pi-card cliente${longo(c)}" data-prog="${c.programacao_id}">
          <div class="seq" aria-hidden="true">${c.sequencia != null ? esc(c.sequencia) : '•'}</div>
          <div class="pi-text"><strong>${esc(c.nome)}</strong></div>
        </button>`).join('');
  }

  async function tocarCliente(progId) {
    const r = rotaAtual();
    const c = r && r.clientes.find(x => x.programacao_id === progId);
    if (!c) return;
    if (c.pronto) {
      const quando = r.ontem ? 'na rota de ontem' : r.amanha ? 'na rota de amanhã' : 'hoje';
      const det = [c.peso_kg != null ? `${fmtKg(c.peso_kg)} kg` : null, c.hora ? `às ${c.hora}` : null].filter(Boolean).join(' ');
      return pergunta(`${c.nome} já foi lançado ${quando}${det ? ':' : '.'}`, det ? `${det}.` : '',
        [{ t: 'Entendi', c: 'btn-confirm-ok' }], 'info');
    }
    if (gravando) return;
    gravando = true;
    $('faixaErro').hidden = true;
    const card = document.querySelector(`.pi-card.cliente[data-prog="${progId}"]`);
    if (card) card.classList.add('gravando');
    document.querySelectorAll('#clientes .pi-card').forEach(b => { b.disabled = true; });
    try {
      const j = await api('/api/expedicao/lancar', {
        programacao_id: progId, data_agenda: r.data_agenda, peso_kg: digitado.replace(',', '.'),
      });
      if (j.success) {
        lancamento = j.lancamento;
        await atualizarEstado();
        irPara(4);
      } else if (j.motivo === 'ja_lancado') {
        await atualizarEstado();
        mostrarClientes();
        tocarCliente(progId);
      } else if (j.motivo === 'bloqueado') {
        await atualizarEstado();
        irPara(1);
      } else {
        $('faixaErro').hidden = false;
      }
    } catch {
      $('faixaErro').hidden = false;
    } finally {
      gravando = false;
      document.querySelectorAll('#clientes .pi-card').forEach(b => { b.disabled = false; b.classList.remove('gravando'); });
    }
  }

  // ═════════════════════════════════════════════════════════════
  //  PASSO 4 — salvo
  // ═════════════════════════════════════════════════════════════
  let salvoTimer = null, salvoInicio = 0, salvoRestante = 0;

  function mostrarSalvo() {
    const l = lancamento;
    $('p4Peso').textContent = `${fmtKg(l.peso_kg)} kg`;
    $('p4Cliente').textContent = l.cliente;
    $('p4Rota').textContent = `ROTA: ${l.rota_codigo}${l.rota !== l.rota_codigo ? ` - ${l.rota}` : ''}`;
    iniciarSalvoTimer(SALVO_SEG * 1000);
  }

  function iniciarSalvoTimer(ms) {
    clearTimeout(salvoTimer);
    salvoRestante = ms; salvoInicio = Date.now();
    const barra = $('p4Barra');
    barra.style.transition = 'none';
    barra.style.transform = `scaleX(${ms / (SALVO_SEG * 1000)})`;
    void barra.offsetWidth;
    barra.style.transition = `transform ${ms}ms linear`;
    barra.style.transform = 'scaleX(0)';
    salvoTimer = setTimeout(proximoPeso, ms);
  }

  function pausarSalvoTimer() {
    if (passo !== 4) return;
    clearTimeout(salvoTimer);
    salvoRestante = Math.max(0, salvoRestante - (Date.now() - salvoInicio));
    const barra = $('p4Barra');
    const t = getComputedStyle(barra).transform;
    barra.style.transition = 'none';
    barra.style.transform = t === 'none' ? '' : t;
  }

  function proximoPeso() {
    clearTimeout(salvoTimer);
    digitado = '';
    lancamento = null;
    irPara(1);
  }

  // ── Desfazer (60 s, com confirmação simples) ─────────────────
  function desfazer(uuid, nome, kg) {
    pausarSalvoTimer();
    pergunta('Desfazer este lançamento?', `${nome}, ${fmtKg(kg)} kg.`, [
      { t: 'Não', c: 'btn-confirm-stay', f: () => { if (passo === 4) iniciarSalvoTimer(Math.max(1500, salvoRestante)); } },
      { t: 'Sim, desfazer', c: 'btn-confirm-leave', f: async () => {
        try {
          const j = await api('/api/expedicao/desfazer', { uuid });
          await atualizarEstado();
          if (j.success) {
            // Volta ao passo 1 com o peso na tela, para corrigir e lançar de novo.
            digitado = String(kg).replace('.', ',');
            lancamento = null;
            irPara(1);
          } else {
            pergunta('Não deu para desfazer.', j.message || 'O lançamento já foi enviado. Chame o líder.',
              [{ t: 'Entendi', c: 'btn-confirm-ok', f: () => { if (passo === 4) proximoPeso(); } }]);
          }
        } catch {
          pergunta('Não deu para desfazer.', 'Toque de novo.', [{ t: 'Entendi', c: 'btn-confirm-ok' }]);
        }
      } },
    ], 'perigo');
  }

  // ── Setas de rolagem: teal quando há mais naquele sentido, cinza no fim ──
  function atualizarSetas() {
    document.querySelectorAll('.setas button').forEach(b => {
      const g = $(b.dataset.lista);
      const resto = b.dataset.sentido === '1' ? g.scrollHeight - g.scrollTop - g.clientHeight : g.scrollTop;
      b.disabled = !(resto > 4);
    });
  }
  /** Redesenha uma lista sem mudar a posição da rolagem (atualização a cada 5 s). */
  function redesenhar(grade, fn) {
    const g = $(grade), topo = g.scrollTop;
    fn();
    g.scrollTop = topo;
    atualizarSetas();
  }

  // ═════════════════════════════════════════════════════════════
  //  Navegação
  // ═════════════════════════════════════════════════════════════
  function irPara(n) {
    passo = n;
    document.querySelectorAll('.passo').forEach(s => s.classList.toggle('ativo', s.id === `passo${n}`));
    if (n !== 4) clearTimeout(salvoTimer);
    // Indicador: no passo 1 vai para a coluna dos últimos lançamentos; nos outros, canto inferior esquerdo.
    const st = $('status');
    const alvo = n === 1 ? document.querySelector('#passo1 .recentes') : document.querySelector('.app');
    if (st.parentElement !== alvo) alvo.appendChild(st);
    if (n === 1) { rotaSel = null; mostrarBloqueio(); mostrarRecentes(); }
    if (n === 2) { mostrarRotas(); $('rotas').scrollTop = 0; }
    if (n === 3) { $('faixaErro').hidden = true; mostrarClientes(); $('clientes').scrollTop = 0; }
    atualizarSetas();
    if (n === 4) mostrarSalvo();
    reiniciarOcioso();
  }

  // ── Tela parada (passos 2 e 3) ───────────────────────────────
  let ociosoFim = 0;
  function reiniciarOcioso() { ociosoFim = Date.now() + OCIOSO_SEG * 1000; $('contagem').hidden = true; }
  setInterval(() => {
    if ((passo !== 2 && passo !== 3) || modalAberto) { $('contagem').hidden = true; return; }
    const resta = Math.ceil((ociosoFim - Date.now()) / 1000);
    if (resta <= 0) { digitado = ''; irPara(1); return; }
    const c = $('contagem');
    c.hidden = resta > CONTAGEM_SEG;
    if (!c.hidden) c.textContent = `Voltando ao início em ${resta}`;
  }, 250);
  ['pointerdown', 'keydown', 'wheel', 'touchstart'].forEach(e =>
    document.addEventListener(e, reiniciarOcioso, { passive: true, capture: true }));

  // ═════════════════════════════════════════════════════════════
  //  Modal (sem alert/confirm/prompt)
  // ═════════════════════════════════════════════════════════════
  const ICONES = {
    alerta: '<svg viewBox="0 0 24 24" fill="none" stroke="#f59e0b" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>',
    info:   '<svg viewBox="0 0 24 24" fill="none" stroke="#16a34a" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>',
    perigo: '<svg viewBox="0 0 24 24" fill="none" stroke="#dc2626" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/></svg>',
    sair:   '<svg viewBox="0 0 24 24" fill="none" stroke="#4B5563" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>',
  };

  // Botão com manter: true não fecha o modal ao tocar (a função recebe o botão, ex.: "Saindo…").
  function pergunta(titulo, texto, botoes, icone = 'alerta', opcoes = {}) {
    modalOpcoes = opcoes;
    const ov = $('modal');
    $('modalIcone').className = 'confirm-icon ' + icone;
    $('modalIcone').innerHTML = ICONES[icone] || ICONES.alerta;
    $('modalTitulo').textContent = titulo;
    $('modalTexto').textContent = texto;
    $('modalTexto').hidden = !texto;
    const acoes = $('modalAcoes');
    acoes.innerHTML = '';
    botoes.forEach((b, i) => {
      const el = document.createElement('button');
      el.className = b.c; el.textContent = b.t; el.dataset.principal = i === botoes.length - 1 ? '1' : '';
      el.addEventListener('click', () => {
        if (el.disabled) return;
        acoes.querySelectorAll('button').forEach(x => { x.disabled = true; });
        if (b.manter) { if (b.f) b.f(el); return; }
        fecharModal();
        if (b.f) b.f();
      });
      acoes.appendChild(el);
    });
    ov.classList.add('open');
    modalAberto = true;
    const principal = opcoes.teclaNao ? acoes.querySelector('button') : acoes.querySelector('[data-principal="1"]');
    if (principal) principal.focus();
  }
  function aviso(titulo, texto, botao) { pergunta(titulo, texto, [{ t: botao, c: 'btn-confirm-ok' }]); }
  function fecharModal() { $('modal').classList.remove('open'); modalAberto = false; modalOpcoes = {}; reiniciarOcioso(); }

  // ═════════════════════════════════════════════════════════════
  //  Atualização periódica
  // ═════════════════════════════════════════════════════════════
  async function atualizarEstado() {
    try {
      const j = await api('/api/expedicao/estado');
      if (!j.success || !Array.isArray(j.rotas)) throw new Error('estado inválido');
      const agora = Date.now();
      (j.recentes || []).forEach(r => { r._expira = agora + (r.segundos_desfazer || 0) * 1000; });
      estado = j;
      estadoFalhou = false;
      if (passo === 1) { mostrarBloqueio(); mostrarRecentes(); }
      else if (passo === 2 && !modalAberto) redesenhar('rotas', mostrarRotas);
      else if (passo === 3 && !modalAberto && !gravando) redesenhar('clientes', mostrarClientes);
    } catch {
      // Tenta de novo no próximo ciclo. Se já havia rotas na tela, elas ficam.
      estadoFalhou = true;
      if (!estado && passo === 1) mostrarBloqueio();
    }
  }

  // Indicador de conexão: três frases, sem termo técnico. Com tudo certo, não aparece nada.
  const FRASES = {
    enviando: 'Enviando…',
    offline:  'Sem internet. Pode continuar trabalhando.',
    ti:       'Chame o TI',
  };
  function estadoConexao(s) {
    if (!s || !s.success) return 'ti';
    if (['not_configured', 'worker_down', 'schema_missing', 'error'].includes(s.state) || (s.errors || 0) > 0) return 'ti';
    if (s.state === 'disconnected') return 'offline';
    if (s.state === 'syncing' || (s.due || 0) > 0) return 'enviando';
    if (s.state === 'connected') return 'ok';
    return 'enviando';
  }
  async function atualizarStatus() {
    let s = null;
    try { s = await api('/api/sync/status'); } catch { s = null; }
    ultimoStatus = s;
    mostrarStatus();
  }
  // Só aparece depois da primeira verificação, e só quando há algo a dizer.
  function mostrarStatus() {
    const st = $('status');
    if (ultimoStatus === undefined) { st.hidden = true; return; }
    let e = estadoConexao(ultimoStatus);
    const b = motivoBloqueio();
    if (e === 'ok') {
      if (!b || b.quem !== 'ti') { st.hidden = true; return; }   // tudo certo, carregando ou "chame o líder"
      e = 'ti';
    }
    st.hidden = false;
    st.dataset.estado = e;
    $('statusTexto').textContent = FRASES[e];
  }

  // ═════════════════════════════════════════════════════════════
  //  Eventos
  // ═════════════════════════════════════════════════════════════
  document.querySelectorAll('.nk[data-k]').forEach(b => b.addEventListener('click', () => tecla(b.dataset.k)));
  $('btnOk').addEventListener('click', ok);

  document.addEventListener('keydown', e => {
    if (modalAberto) {
      if (e.key === 'Enter' || e.key === 'Escape') {
        e.preventDefault();
        const btns = $('modalAcoes').querySelectorAll('button');
        const alvo = e.key === 'Enter' && !modalOpcoes.teclaNao ? btns[btns.length - 1] : btns[0];
        if (alvo) alvo.click();
      }
      return;
    }
    if (passo === 1) {
      if (/^[0-9]$/.test(e.key) || e.key === ',' || e.key === '.') { e.preventDefault(); tecla(e.key); }
      else if (e.key === 'Backspace') { e.preventDefault(); tecla('back'); }
      else if (e.key === 'Enter') { e.preventDefault(); ok(); }
    } else if (passo === 4 && e.key === 'Enter') { e.preventDefault(); proximoPeso(); }
  });

  document.querySelectorAll('[data-voltar]').forEach(b => b.addEventListener('click', () => irPara(+b.dataset.voltar)));

  ['rotas', 'clientes'].forEach(g => $(g).addEventListener('scroll', atualizarSetas, { passive: true }));
  window.addEventListener('resize', atualizarSetas);
  document.querySelectorAll('.setas button').forEach(b => b.addEventListener('click', () => {
    const g = $(b.dataset.lista);
    g.scrollBy({ top: +b.dataset.sentido * g.clientHeight * 0.8, behavior: 'smooth' });
  }));

  $('rotas').addEventListener('click', e => {
    const b = e.target.closest('[data-rota]');
    if (!b) return;
    rotaSel = b.dataset.rota;
    irPara(3);
  });
  $('clientes').addEventListener('click', e => {
    const b = e.target.closest('[data-prog]');
    if (b && !b.disabled) tocarCliente(+b.dataset.prog);
  });

  $('recentes').addEventListener('click', e => {
    const b = e.target.closest('[data-uuid]');
    if (!b) return;
    const r = (estado?.recentes || []).find(x => x.uuid === b.dataset.uuid);
    if (r && podeDesfazer(r)) desfazer(r.uuid, r.cliente, r.peso_kg);
    else mostrarRecentes();
  });
  $('btnProximo').addEventListener('click', proximoPeso);
  $('btnDesfazerSalvo').addEventListener('click', () => {
    if (lancamento) desfazer(lancamento.uuid, lancamento.cliente, lancamento.peso_kg);
  });

  // ── Sair (só no passo 1) ─────────────────────────────────────
  async function sair() {
    if (modalAberto || saindo) return;
    await atualizarEstado();   // contagem de não enviados o mais atual possível
    if (modalAberto || passo !== 1) return;
    const n = estado?.nao_enviados || 0;
    const texto = !n ? ''
      : n === 1 ? '1 lançamento ainda não foi enviado. Ele está salvo e será enviado quando o aplicativo abrir de novo.'
      : `${n} lançamentos ainda não foram enviados. Eles estão salvos e serão enviados quando o aplicativo abrir de novo.`;
    pergunta('Sair do aplicativo?', texto, [
      { t: 'Não', c: 'btn-confirm-stay' },
      { t: 'Sim, sair', c: 'btn-confirm-ok', manter: true, f: async el => {
        const tauri = window.__TAURI__ && window.__TAURI__.core;
        if (!tauri) {
          fecharModal();
          return aviso('Aqui é o navegador.', 'Para sair, feche esta janela do navegador.', 'Entendi');
        }
        saindo = true;
        el.textContent = 'Saindo…';
        try {
          await tauri.invoke('exit_app');
        } catch {
          saindo = false;
          fecharModal();
          aviso('Não consegui fechar.', 'Toque em Sair de novo. Se continuar, chame o TI.', 'Entendi');
        }
      } },
    ], 'sair', { teclaNao: true });
  }
  $('btnSair').addEventListener('click', sair);

  // ── Farol da Expedição ───────────────────────────────────────
  // Os avisos (sirene e voz) tocam também aqui, sem nada por cima da pesagem:
  // só o botão Farol muda (quantos atrasados; durante um aviso, "Parar som").
  let avisoTocando = false;
  $('btnFarol').addEventListener('click', () => { if (avisoTocando) window.LEAlarme.parar(); else abrirFarol(); });
  // Com duas telas, o Farol já está na televisão e a pesagem não sai daqui; com uma só, abre nesta.
  let naTv = 0;
  async function abrirFarol() {
    let tv = false;
    try { tv = await window.__TAURI__?.core?.invoke('abrir_farol'); } catch { /* fora do aplicativo */ }
    if (!tv) { location.href = '/farol'; return; }
    clearTimeout(naTv);
    $('btnFarolTexto').textContent = 'Está na TV';
    naTv = setTimeout(() => { naTv = 0; if (!avisoTocando) $('btnFarolTexto').textContent = 'Farol'; }, 2500);
  }
  window.LEAlarme?.iniciar('pesagem', a => {
    avisoTocando = !!a.tocando;
    $('btnFarol').classList.toggle('tocando', avisoTocando);
    $('btnFarolTexto').textContent = avisoTocando ? 'Parar som' : naTv ? 'Está na TV' : 'Farol';
    $('btnFarolN').textContent = a.atrasados;
    $('btnFarolN').hidden = avisoTocando || !a.atrasados;
  });

  // Engrenagem: só abre segurando 3 segundos (acesso do TI).
  (function () {
    const g = $('engrenagem');
    let t = null;
    const soltar = () => { clearTimeout(t); g.classList.remove('segurando'); };
    g.addEventListener('pointerdown', e => {
      e.preventDefault();
      g.setPointerCapture?.(e.pointerId);
      g.classList.add('segurando');
      t = setTimeout(() => { location.href = '/configuracoes'; }, ENGRENAGEM_MS);
    });
    ['pointerup', 'pointercancel', 'pointerleave', 'lostpointercapture'].forEach(ev => g.addEventListener(ev, soltar));
    g.addEventListener('contextmenu', e => e.preventDefault());
  })();
  document.addEventListener('contextmenu', e => e.preventDefault());

  // Recentes: o botão Desfazer some sozinho quando o prazo acaba.
  setInterval(() => { if (passo === 1 && !modalAberto) mostrarRecentes(); }, 1000);
  setInterval(() => { if (!document.hidden) atualizarEstado(); }, ESTADO_MS);
  setInterval(() => { if (!document.hidden) atualizarStatus(); }, STATUS_MS);

  // Ganchos usados só pelos dados de exemplo (demo.js) para abrir um passo direto.
  window.LE = {
    pronto: (irPara(1), atualizarEstado()).then(() => atualizarStatus()),
    digitar: s => { digitado = s; mostrarPeso(); },
    rota: chave => { rotaSel = chave; },
    salvo: l => { lancamento = l; },
    irPara,
    pergunta,
  };
  mostrarPeso();
  mostrarRecentes();
})();
