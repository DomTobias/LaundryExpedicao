// ════════════════════════════════════════════════════════════════
//  Dados de EXEMPLO para revisar as telas sem banco e sem MySQL.
//  Só existe no desenvolvimento: build.ps1 remove demo*.js do pacote.
//
//  /home?demo=1                normal (rota completa, cliente já lançado, nome longo, rota com 20 clientes)
//  /home?demo=offline          sem internet
//  /home?demo=ti               erro / "Chame o TI"
//  /home?demo=config           falta configurar
//  /home?demo=semrota          nenhuma rota para hoje
//  /home?demo=madrugada        00:00–05:59: rotas de ontem primeiro ("Saída de ontem")
//  /home?demo=falha            o lançamento não salva ("Não salvou. Toque de novo.")
//  /home?demo=17               17 rotas no dia (a primeira com 25 clientes): rolagem e cartões inteiros
//  /home?demo=carregando       /estado nunca responde ("Carregando as rotas…")
//  /home?demo=falhou           /estado responde erro 500 ("Não consegui abrir as rotas. Chame o TI.")
//  /home?demo=m-<motivo>       motivo_sem_rotas do servidor: m-mysql, m-sem_tabelas, m-erro_banco,
//                              m-aguardando_primeira_carga, m-sem_planta, m-escolher_planta, m-operador,
//                              m-sem_programacao, m-sem_rota_hoje
//  /home?demo=conflito         últimos lançamentos com conflito e erro
//  /home?demo=amanha           rotas de amanhã depois das de hoje ("Saída de amanhã")
//  Abrir direto num passo: &passo=2|3|4 &peso=120,5 &rota=<chave> &modal=pergunta|ja|desfazer|sair
// ════════════════════════════════════════════════════════════════
(function () {
  'use strict';
  const q = new URLSearchParams(location.search);
  const cenario = q.get('demo') || '1';
  const pad = n => String(n).padStart(2, '0');
  const agora = new Date();
  const dia = d => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
  const hoje = dia(agora);
  const ontem = dia(new Date(agora.getTime() - 86400000));
  const hh = (h, m) => `${hoje} ${pad(h)}:${pad(m)}:00`;

  let prog = 1000;
  const cli = (nome, seq, pronto, peso, hora) => ({ programacao_id: ++prog, nome, sequencia: seq, pronto: !!pronto, peso_kg: peso ?? null, hora: hora ?? null });

  const vinte = [
    'HOSPITAL E MATERNIDADE SANTA CASA DE MISERICÓRDIA DE CUIABÁ - UNIDADE II', 'HEMOCENTRO', 'HP. FEMINA', 'HP. SÃO MATEUS',
    'CL. OLHARES', 'HP. JARDIM CUIABÁ', 'POLICLÍNICA DO PLANALTO', 'UPA MORADA DO OURO', 'HP. GERAL', 'CL. SORRISO',
    'LABORATÓRIO CENTRAL', 'HP. DA VISÃO', 'CL. RENASCER', 'HP. AMECOR', 'HP. SANTA ROSA', 'CL. VIVA BEM',
    'HP. DO CÂNCER', 'CL. INFANTIL', 'HP. MUNICIPAL', 'CL. BEM ESTAR',
  ].map((n, i) => i < 5 ? cli(n, i + 1, true, [120.5, 45, 88, 230.25, 15][i], ['14:32', '14:20', '14:11', '13:58', '13:40'][i]) : cli(n, i + 1));

  const rotas = [
    { chave: `${hoje}|1961011`, data_agenda: hoje, ontem: false, codigo: '1961011', nome: 'CL CBA T1', saida: '07:30',
      clientes: [cli('CL. ODONTO SUL', 1, true, 32, '07:05'), cli('CL. MAIS SAÚDE', 2, true, 18.5, '07:08'), cli('CL. DERMA', 3, true, 12, '07:10'),
                 cli('CL. ORTOPÉDICA', 4), cli('CL. CORAÇÃO', 5), cli('CL. PEDIÁTRICA', 6), cli('CL. VISÃO', null), cli('CL. AURORA', null)] },
    { chave: `${hoje}|1961022`, data_agenda: hoje, ontem: false, codigo: '1961022', nome: 'HP CENTRO T1', saida: '09:00', clientes: vinte },
    { chave: `${hoje}|1961033`, data_agenda: hoje, ontem: false, codigo: '1961033', nome: 'HP BRF T1', saida: '13:30',
      clientes: [cli('HP. BRF', 1, true, 310, '12:40'), cli('CL. BRF NORTE', 2, true, 42.75, '12:45'), cli('CL. BRF SUL', 3, true, 38, '12:50'), cli('UPA BRF', 4, true, 95, '13:05')] },
    { chave: `${hoje}|1961044`, data_agenda: hoje, ontem: false, codigo: '1961044', nome: 'CL NORTE T2', saida: '15:00',
      clientes: [cli('CL. NORTE I', 1), cli('CL. NORTE II', 2), cli('CL. NORTE III', 3), cli('HP. NORTE', 4), cli('UPA NORTE', 5), cli('CL. NORTE IV', 6)] },
    { chave: `${hoje}|1961055`, data_agenda: hoje, ontem: false, codigo: '1961055', nome: 'HP VGM N1', saida: '23:00',
      clientes: [cli('HP. VÁRZEA GRANDE', 1), cli('PRONTO-SOCORRO VG', 2), cli('CL. VG CENTRO', 3)] },
    { chave: `${hoje}|1961066`, data_agenda: hoje, ontem: false, codigo: '1961066', nome: 'HP VGM N1', saida: '23:30',
      clientes: [cli('HP. CRISTO REI', 1), cli('CL. VG SUL', 2)] },
  ];
  if (cenario === '17') {
    // 11 rotas a mais (17 no total) e 25 clientes na primeira, como num dia cheio de verdade.
    const nomes = ['CL SUL T1', 'HP OESTE T1', 'CL LESTE T2', 'HP CPA T1', 'CL COXIPÓ T1', 'HP PORTO T2', 'CL BOA ESPERANÇA T1',
                   'HP JARDIM ITÁLIA T1', 'CL TIJUCAL T2', 'HP RODOVIÁRIA N1', 'CL CENTRO-NORTE T3'];
    nomes.forEach((n, i) => rotas.push({ chave: `${hoje}|19620${pad(i)}`, data_agenda: hoje, ontem: false, codigo: `19620${pad(i)}`, nome: n,
      saida: `${pad(16 + Math.floor(i / 2))}:${i % 2 ? '30' : '00'}`,
      clientes: Array.from({ length: 3 + (i % 5) }, (_, k) => cli(`CLIENTE ${n} ${k + 1}`, k + 1, k === 0)) }));
    for (let k = 9; k <= 25; k++) rotas[0].clientes.push(cli(`CL. EXTRA ${k} - UNIDADE DE ATENDIMENTO`, k));
    rotas.sort((a, b) => a.saida.localeCompare(b.saida));   // o servidor real também ordena pela saída
  }
  if (cenario === 'madrugada') {
    rotas.unshift({ chave: `${ontem}|1967055`, data_agenda: ontem, ontem: true, codigo: '1967055', nome: 'HP VGM N1', saida: '23:00',
      clientes: [cli('HP. VÁRZEA GRANDE', 1, true, 140, '23:20'), cli('PRONTO-SOCORRO VG', 2), cli('CL. VG CENTRO', 3)] });
  }
  if (cenario === 'amanha') {
    const amanha = dia(new Date(agora.getTime() + 86400000));
    [['1962501', 'HP CBA M1', '02:00'], ['1962502', 'HP CBA M2', '03:30'], ['1962503', 'CL CBA T1', '07:30'], ['1962504', 'HP CENTRO T1', '09:00']]
      .forEach(([codigo, nome, saida], i) => rotas.push({ chave: `${amanha}|${codigo}`, data_agenda: amanha, ontem: false, amanha: true, codigo, nome,
        saida, clientes: [cli(`CLIENTE ${nome} A`, 1, i === 0, 52, '19:10'), cli(`CLIENTE ${nome} B`, 2)] }));
  }
  const conta = () => rotas.forEach(r => { r.total = r.clientes.length; r.prontos = r.clientes.filter(c => c.pronto).length; });
  conta();

  let recentes = [
    { uuid: 'demo-1', status_envio: 'aguardando', cliente: 'HOSPITAL E MATERNIDADE SANTA CASA DE MISERICÓRDIA DE CUIABÁ - UNIDADE II', peso_kg: 120.5, data_hora: hh(14, 32), pode_desfazer: true, segundos_desfazer: 45 },
    { uuid: 'demo-2', status_envio: 'enviado', cliente: 'HEMOCENTRO', peso_kg: 45, data_hora: hh(14, 20), pode_desfazer: false, segundos_desfazer: 0 },
    { uuid: 'demo-3', status_envio: 'enviado', cliente: 'HP. FEMINA', peso_kg: 88, data_hora: hh(14, 11), pode_desfazer: false, segundos_desfazer: 0 },
  ];
  let ultima = `${hoje}|1961022`;

  const motivo = cenario.startsWith('m-') ? cenario.slice(2) : ({ config: 'operador', semrota: 'sem_rota_hoje' })[cenario] || null;
  const FALTA = { mysql: ['mysql'], escolher_planta: ['planta'], sem_planta: ['planta'], operador: ['operador'] };
  if (cenario === 'conflito') {
    recentes[1].status_envio = 'conflito';
    recentes[2].status_envio = 'erro';
  }
  const estado = () => ({
    success: true, agora: `${hoje} ${pad(agora.getHours())}:${pad(agora.getMinutes())}:00`,
    falta: FALTA[motivo] || [],
    motivo_sem_rotas: motivo,
    nao_enviados: cenario === 'conflito' ? 0 : 2,
    peso_max_pergunta: 2000,
    recentes: recentes.slice(0, 3),
    rotas: motivo ? [] : rotas,
    ultima_rota: ultima,
  });
  const status = () => ({
    success: true,
    state: { offline: 'disconnected', ti: 'worker_down', config: 'not_configured' }[cenario] || 'connected',
    pending: 0, errors: 0, conflicts: 0, due: 0,
  });

  const json = (o, ms = 60, status = 200) => new Promise(r => setTimeout(() => r(new Response(JSON.stringify(o), { status, headers: { 'Content-Type': 'application/json' } })), ms));
  const fetchReal = window.fetch.bind(window);
  window.fetch = function (url, opt = {}) {
    const path = new URL(url, location.href).pathname;
    const body = opt.body ? JSON.parse(opt.body) : {};
    if (path === '/api/expedicao/estado') {
      if (cenario === 'carregando') return new Promise(() => {});
      if (cenario === 'falhou') return json({ success: false, status: 'error', message: 'Erro ao ler o banco de dados local.' }, 60, 500);
      return json(estado());
    }
    if (path === '/api/sync/status') return json(status());
    if (path === '/api/farol/avisos') return json({ success: true, avisos: [], atrasados: cenario === '1' ? 3 : 0, audio: { som: false, voz: false } });
    if (path === '/api/expedicao/lancar') {
      if (cenario === 'falha') return json({ success: false, message: 'Não salvou.' }, 400);
      for (const r of rotas) {
        const c = r.clientes.find(x => x.programacao_id === body.programacao_id);
        if (!c) continue;
        if (c.pronto) return json({ success: false, motivo: 'ja_lancado' });
        const t = new Date();
        c.pronto = true; c.peso_kg = parseFloat(body.peso_kg); c.hora = `${pad(t.getHours())}:${pad(t.getMinutes())}`;
        conta(); ultima = r.chave;
        const l = { uuid: 'demo-' + Date.now(), status_envio: 'aguardando', cliente: c.nome, rota: r.nome, rota_codigo: r.codigo, peso_kg: c.peso_kg, data_hora: `${hoje} ${c.hora}:00`, pode_desfazer: true, segundos_desfazer: 60, _prog: c.programacao_id };
        recentes.forEach(x => { x.pode_desfazer = false; });
        recentes.unshift(l);
        return json({ success: true, lancamento: l }, 350);
      }
      return json({ success: false, message: 'Cliente não encontrado.' });
    }
    if (path === '/api/expedicao/desfazer') {
      const l = recentes.find(x => x.uuid === body.uuid);
      if (!l || !l.pode_desfazer) return json({ success: false, message: 'O prazo para desfazer acabou. Chame o líder.' });
      recentes = recentes.filter(x => x !== l);
      for (const r of rotas) for (const c of r.clientes) if (c.programacao_id === l._prog) { c.pronto = false; c.peso_kg = null; c.hora = null; }
      conta();
      return json({ success: true });
    }
    return fetchReal(url, opt);
  };

  // Abre direto num passo, para as capturas de tela.
  window.addEventListener('load', async () => {
    if (!window.LE) return;
    await window.LE.pronto;
    if (q.get('peso')) window.LE.digitar(q.get('peso'));
    const passo = +(q.get('passo') || 1);
    if (q.get('rota')) window.LE.rota(q.get('rota'));
    else if (passo === 3) window.LE.rota(`${hoje}|1961022`);
    if (passo === 4) window.LE.salvo({ uuid: 'demo-1', cliente: 'HP. SÃO MATEUS', rota: 'HP CENTRO T1', rota_codigo: '1961022', peso_kg: 120.5 });
    if (passo > 1) window.LE.irPara(passo);
    if (q.get('erro')) document.getElementById('faixaErro').hidden = false;
    const m = q.get('modal');
    if (m === 'pergunta') window.LE.pergunta('2.500 kg. Está certo?', 'Confira o peso líquido.', [{ t: 'Não, corrigir', c: 'btn-confirm-stay' }, { t: 'Sim', c: 'btn-confirm-ok' }]);
    if (m === 'ja') window.LE.pergunta('HEMOCENTRO já foi lançado hoje:', '45 kg às 14:20.', [{ t: 'Entendi', c: 'btn-confirm-ok' }], 'info');
    if (m === 'sair') document.getElementById('btnSair').click();
    if (m === 'desfazer') window.LE.pergunta('Desfazer este lançamento?', 'HP. SÃO MATEUS, 120,5 kg.', [{ t: 'Não', c: 'btn-confirm-stay' }, { t: 'Sim, desfazer', c: 'btn-confirm-leave' }], 'perigo');
  });
})();
