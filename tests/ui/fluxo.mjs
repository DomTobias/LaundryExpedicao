// Teste da tela do operador num navegador de verdade (Edge/Chrome headless), sem dependências:
// usa o protocolo de depuração (CDP) pelo WebSocket nativo do Node 22.
//
//   node tests/ui/fluxo.mjs http://127.0.0.1:8098
//
// Precisa do servidor local rodando com o MySQL de teste já configurado (planta, operador).
// Mede o tempo de um lançamento completo e confere toque duplo, tela "Salvo!" e Desfazer.
import { spawn } from 'node:child_process';
import { mkdtempSync, rmSync, existsSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const BASE = process.argv[2] || 'http://127.0.0.1:8098';
const BROWSERS = ['C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', 'C:/Program Files/Google/Chrome/Application/chrome.exe'];
const exe = BROWSERS.find(existsSync);
const perfil = mkdtempSync(join(tmpdir(), 'le-ui-'));
const porta = 9300 + Math.floor(Math.random() * 500);
const nav = spawn(exe, ['--headless=new', '--disable-gpu', `--remote-debugging-port=${porta}`, `--user-data-dir=${perfil}`,
  '--window-size=1024,680', 'about:blank'], { stdio: 'ignore' });

let ok = 0, falha = 0;
const check = (nome, cond, det = '') => { cond ? ok++ : falha++; console.log(`  [${cond ? 'OK' : 'FALHA'}] ${nome}${!cond && det ? '\n         ' + det : ''}`); };
const espera = ms => new Promise(r => setTimeout(r, ms));

async function alvo() {
  for (let i = 0; i < 50; i++) {
    try { const l = await (await fetch(`http://127.0.0.1:${porta}/json/list`)).json(); const p = l.find(t => t.type === 'page'); if (p) return p; } catch {}
    await espera(200);
  }
  throw new Error('navegador não respondeu');
}

let ws, seq = 0; const pend = new Map();
function cdp(method, params = {}) {
  return new Promise((res, rej) => { const id = ++seq; pend.set(id, { res, rej }); ws.send(JSON.stringify({ id, method, params })); });
}
async function js(expr) {
  const r = await cdp('Runtime.evaluate', { expression: expr, awaitPromise: true, returnByValue: true });
  if (r.exceptionDetails) throw new Error(r.exceptionDetails.text + ' ' + (r.exceptionDetails.exception?.description || ''));
  return r.result.value;
}
async function tecla(key) {
  const code = key.length === 1 ? key.charCodeAt(0) : ({ Enter: 13, Backspace: 8 })[key];
  await cdp('Input.dispatchKeyEvent', { type: 'keyDown', key, windowsVirtualKeyCode: code, text: key.length === 1 ? key : undefined });
  await cdp('Input.dispatchKeyEvent', { type: 'keyUp', key, windowsVirtualKeyCode: code });
}
async function toque(sel) {
  const box = await js(`(() => { const el = document.querySelector(${JSON.stringify(sel)}); el?.scrollIntoView({ block: 'center' }); const r = el?.getBoundingClientRect(); return r ? [r.x + r.width / 2, r.y + r.height / 2] : null; })()`);
  if (!box) throw new Error('não achei ' + sel);
  for (const type of ['mousePressed', 'mouseReleased']) await cdp('Input.dispatchMouseEvent', { type, x: box[0], y: box[1], button: 'left', clickCount: 1 });
}
async function ate(expr, ms = 5000) {
  const fim = Date.now() + ms;
  while (Date.now() < fim) { if (await js(expr)) return true; await espera(50); }
  return false;
}

try {
  const p = await alvo();
  ws = new WebSocket(p.webSocketDebuggerUrl);
  await new Promise(r => ws.addEventListener('open', r));
  ws.addEventListener('message', e => { const m = JSON.parse(e.data); if (m.id && pend.has(m.id)) { pend.get(m.id).res(m.result || {}); pend.delete(m.id); } });
  await cdp('Page.enable'); await cdp('Runtime.enable');
  await cdp('Page.navigate', { url: BASE + '/home' });
  await ate(`document.readyState === 'complete' && !!window.LE`);
  await js('window.LE.pronto');

  console.log('\nTela do operador (navegador headless 1024x680)');
  check('abre no passo 1', await js(`document.querySelector('#passo1').classList.contains('ativo')`));
  check('OK desabilitado com zero', await js(`document.querySelector('#btnOk').disabled`));
  await cdp('Emulation.setDeviceMetricsOverride', { width: 1024, height: 680, deviceScaleFactor: 1, mobile: false });
  await espera(400);   // a animação de entrada do passo (translateY 6px) dura 180 ms
  const dims = await js(`[innerWidth, innerHeight, document.documentElement.scrollWidth, document.documentElement.scrollHeight]`);
  check('passo 1 sem rolagem em 1024x680', dims[2] <= dims[0] && dims[3] <= dims[1], JSON.stringify(dims) + ' ' + await js(`[...document.querySelectorAll('body *')].filter(e => e.getBoundingClientRect().bottom > innerHeight && getComputedStyle(e).display !== 'none').map(e => (e.id || e.className) + ':' + Math.round(e.getBoundingClientRect().bottom)).slice(0, 8).join(' ')`));

  await cdp('Emulation.setDeviceMetricsOverride', { width: 1366, height: 768, deviceScaleFactor: 1, mobile: false });
  await espera(300);
  const d2 = await js(`[innerWidth, innerHeight, document.documentElement.scrollWidth, document.documentElement.scrollHeight]`);
  check('passo 1 sem rolagem em 1366x768', d2[2] <= d2[0] && d2[3] <= d2[1], JSON.stringify(d2));
  await cdp('Emulation.setDeviceMetricsOverride', { width: 1024, height: 680, deviceScaleFactor: 1, mobile: false });

  // ── um lançamento completo, medindo o tempo das ações ──
  const t0 = Date.now();
  for (const k of ['3', '5', ',', '7', '5']) await tecla(k);
  check('peso digitado aparece com vírgula', await js(`document.querySelector('#pesoVal').textContent`) === '35,75');
  await tecla('9');   // terceira casa decimal é ignorada
  check('no máximo 2 casas decimais', await js(`document.querySelector('#pesoVal').textContent`) === '35,75');
  await tecla('Enter');
  check('Enter vai para a rota', await ate(`document.querySelector('#passo2').classList.contains('ativo')`));
  const rota = await js(`[...document.querySelectorAll('#rotas [data-rota]')].find(b => !b.classList.contains('pronto'))?.dataset.rota`);
  await toque(`#rotas [data-rota="${rota}"]`);
  check('toque na rota vai para o cliente', await ate(`document.querySelector('#passo3').classList.contains('ativo')`));
  await js(`fetch('/api/expedicao/estado').then(r => r.json()).then(e => { window.__antes = e.recentes.map(x => x.uuid); })`);
  const sel = `#clientes .pi-card.cliente:not(.pronto)`;
  // toque duplo rápido no mesmo cliente
  await js(`(() => { const b = document.querySelector(${JSON.stringify(sel)}); window.__nome = b.querySelector('strong').textContent; b.click(); b.click(); })()`);
  check('tela "Salvo!" aparece', await ate(`document.querySelector('#passo4').classList.contains('ativo')`));
  const seg = (Date.now() - t0) / 1000;
  // O script só confere que o fluxo cabe em 4 ações (peso, OK, rota, cliente); o tempo de uma pessoa nova não se mede assim.
  check(`lançamento em 4 ações (peso, OK, rota, cliente), ${seg.toFixed(1)} s sem espera da tela`, seg < 10);
  check('Salvo! mostra o código da rota (servidor real)', await js(`/^ROTA: \\d{7} - .+/.test(document.querySelector('#p4Rota').textContent)`));
  check('Salvo! mostra peso e cliente', await js(`document.querySelector('#p4Peso').textContent === '35,75 kg' && document.querySelector('#p4Cliente').textContent === window.__nome`));
  const novos = await js(`fetch('/api/expedicao/estado').then(r => r.json()).then(e => { const n = e.recentes.filter(x => !window.__antes.includes(x.uuid)); window.__novo = n[0]?.uuid; return n.map(x => x.cliente); })`);
  check('toque duplo gerou um lançamento só', novos.length === 1 && novos[0] === await js('window.__nome'), JSON.stringify(novos));

  // ── Desfazer pela tela ──
  await toque('#btnDesfazerSalvo');
  check('Desfazer pede confirmação', await ate(`document.querySelector('#modal').classList.contains('open')`));
  await js(`[...document.querySelectorAll('#modalAcoes button')].find(b => b.textContent.includes('Sim')).click()`);
  check('desfeito: volta ao peso com o valor para corrigir', await ate(`document.querySelector('#passo1').classList.contains('ativo') && document.querySelector('#pesoVal').textContent === '35,75'`));
  const sumiu = await js(`fetch('/api/expedicao/estado').then(r => r.json()).then(e => !e.recentes.some(x => x.uuid === window.__novo))`);
  check('lançamento desfeito sumiu dos últimos', sumiu);

  // ── Peso acima do limite de pergunta e acima de 50.000 ──
  for (let i = 0; i < 6; i++) await tecla('Backspace');
  for (const k of '2500') await tecla(k);
  await tecla('Enter');
  check('2.500 kg pergunta "Está certo?"', await ate(`document.querySelector('#modal').classList.contains('open') && document.querySelector('#modalTitulo').textContent === '2.500 kg. Está certo?'`));
  await js(`[...document.querySelectorAll('#modalAcoes button')].find(b => b.textContent.includes('corrigir')).click()`);
  check('"Não, corrigir" fica no peso', await ate(`!document.querySelector('#modal').classList.contains('open') && document.querySelector('#passo1').classList.contains('ativo')`));
  for (let i = 0; i < 6; i++) await tecla('Backspace');
  for (const k of '60000') await tecla(k);
  await tecla('Enter');
  check('60.000 kg é recusado', await ate(`document.querySelector('#modalTitulo').textContent === 'Peso muito alto'`));
  await tecla('Enter');

  // ── cliente já lançado ──
  for (let i = 0; i < 6; i++) await tecla('Backspace');
  for (const k of '10') await tecla(k);
  await tecla('Enter');
  await ate(`document.querySelector('#passo2').classList.contains('ativo')`);
  // garante um cliente pronto (lançado pela API, como se fosse outro toque)
  let r2 = await js(`fetch('/api/expedicao/estado').then(r => r.json()).then(e => e.rotas.find(r => r.clientes.some(c => c.pronto))?.chave)`);
  if (!r2) r2 = await js(`fetch('/api/expedicao/estado').then(r => r.json()).then(async e => { const r = e.rotas[0], c = r.clientes.find(c => !c.pronto); await fetch('/api/expedicao/lancar', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ programacao_id: c.programacao_id, data_agenda: r.data_agenda, peso_kg: '7' }) }); await window.LE.pronto; return r.chave; })`);
  await js(`fetch('/api/expedicao/estado').then(() => new Promise(r => setTimeout(r, 5500)))`);   // a tela atualiza o estado a cada 5 s
  if (r2) {
    await toque(`#rotas [data-rota="${r2}"]`);
    await ate(`document.querySelector('#passo3').classList.contains('ativo')`);
    await toque('#clientes .pi-card.cliente.pronto');
    check('cliente já lançado mostra aviso com "Entendi"', await ate(`document.querySelector('#modal').classList.contains('open') && document.querySelector('#modalTitulo').textContent.includes('já foi lançado') && document.querySelector('#modalAcoes').textContent === 'Entendi'`));
    await js(`document.querySelector('#modalAcoes button').click()`);
    check('cliente pronto não gerou lançamento novo', await js(`document.querySelector('#passo3').classList.contains('ativo')`));
  } else check('há rota com cliente pronto para testar o aviso', false);

  check('nenhum alert/confirm/prompt no código da tela', await js(`fetch('/Views/expedicao/expedicao.js').then(r => r.text()).then(t => !/\\b(alert|confirm|prompt)\\s*\\(/.test(t))`));

  // ════════════════════════════════════════════════════════════════
  //  Com dados de exemplo (?demo=, só no servidor de desenvolvimento)
  // ════════════════════════════════════════════════════════════════
  const abrir = async (q, w = 1024, h = 680) => {
    await cdp('Emulation.setDeviceMetricsOverride', { width: w, height: h, deviceScaleFactor: 1, mobile: false });
    await cdp('Page.navigate', { url: `${BASE}/home?${q}` });
    await cdp('Page.bringToFront');   // sem isso a aba headless pode ficar sem quadros (animação e evento de rolagem parados)
    await espera(300);
    await ate(`document.readyState === 'complete' && !!window.LE`);
    // ?demo=carregando nunca responde: espera no máximo 1,5 s.
    await js(`Promise.race([window.LE.pronto, new Promise(r => setTimeout(r, 1500))])`);
    await espera(400);
    // Mede só depois da animação de entrada (num computador lento, ela ainda estaria correndo).
    await js(`Promise.all((document.querySelector('.passo.ativo')?.getAnimations() || []).map(a => a.finished.catch(() => 0))).then(() => 1)`);
  };
  const temDemo = await js(`fetch('/Views/expedicao/demo.js').then(r => r.ok)`);
  if (!temDemo) check('demo.js disponível (servidor de desenvolvimento)', false, 'rode com php -S na pasta do projeto');
  else {
    // Cartão cortado = algum conteúdo passa da borda do cartão.
    const CORTADOS = grade => `[...document.querySelectorAll('#${grade} .pi-card')].filter(c => {
        const r = c.getBoundingClientRect();
        return c.scrollHeight > c.clientHeight + 1 || [...c.querySelectorAll('*')].some(e => { const q = e.getBoundingClientRect(); return q.height > 0 && (q.bottom > r.bottom + 0.5 || q.top < r.top - 0.5); });
      }).length`;
    const hoje = await js(`(() => { const d = new Date(), p = n => String(n).padStart(2, '0'); return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()); })()`);
    console.log('\nCom 17 rotas e 25 clientes (dados de exemplo)');
    for (const [w, h] of [[1024, 680], [1366, 768], [1920, 1080]]) {
      await abrir('demo=17&peso=120,5&passo=2', w, h);
      const n = await js(`document.querySelectorAll('#rotas .pi-card').length`);
      check(`${w}x${h}: 17 rotas, nenhum cartão cortado`, n === 17 && await js(CORTADOS('rotas')) === 0, `cartões ${n}, cortados ${await js(CORTADOS('rotas'))}`);
      const sobre = await js(`(() => { const g = document.querySelector('#rotas').getBoundingClientRect(); return ['status', 'engrenagem'].map(id => document.getElementById(id)).filter(e => e && !e.hidden && e.getBoundingClientRect().top < g.bottom - 1).map(e => e.id + ' topo ' + Math.round(e.getBoundingClientRect().top) + ' < lista ' + Math.round(g.bottom) + ' (janela ' + innerHeight + ')'); })()`);
      check(`${w}x${h}: indicador e engrenagem fora da lista`, sobre.length === 0, JSON.stringify(sobre));
      await abrir(`demo=17&peso=120,5&passo=3&rota=${encodeURIComponent(hoje + '|1961011')}`, w, h);
      const nc = await js(`document.querySelectorAll('#clientes .pi-card').length`);
      check(`${w}x${h}: 25 clientes, nenhum cartão cortado`, nc === 25 && await js(CORTADOS('clientes')) === 0, `cartões ${nc}, cortados ${await js(CORTADOS('clientes'))}`);
    }
    await abrir('demo=17&peso=120,5&passo=2');
    await js(`document.querySelector('#rotas').style.gridAutoRows = 'auto'`);
    check('o teste de corte acusa o defeito antigo (sem max-content)', await js(CORTADOS('rotas')) > 0);
    await js(`document.querySelector('#rotas').style.gridAutoRows = ''`);
    const setas = `[...document.querySelectorAll('#passo2 .setas button')].map(b => b.disabled)`;
    check('no começo da lista: seta de subir cinza, de descer ligada', JSON.stringify(await js(setas)) === '[true,false]');
    await toque('#passo2 .setas button[data-sentido="1"]');
    check('toque na seta desce a lista', await ate(`document.querySelector('#rotas').scrollTop > 100`));
    await js(`(() => { const g = document.querySelector('#rotas'); g.scrollTop = g.scrollHeight; })()`);
    check('no fim da lista: seta de descer cinza, de subir ligada', await ate(`JSON.stringify(${setas}) === '[false,true]'`));
    await js(`document.querySelector('#rotas').scrollTop = 150`);
    const antesTopo = await js(`document.querySelector('#rotas').scrollTop`);
    await espera(5600);   // passa uma atualização (5 s)
    check('rolagem mantida após a atualização de 5 s', await js(`document.querySelector('#rotas').scrollTop`) === antesTopo && antesTopo > 0, `antes ${antesTopo}, depois ${await js(`document.querySelector('#rotas').scrollTop`)}`);

    console.log('\nPeso inteiro no visor');
    for (const [w, h] of [[1024, 680], [1366, 768], [1920, 1080]]) {
      for (const [peso, texto] of [['999,99', '999,99'], ['1234,56', '1.234,56'], ['12345,67', '12.345,67'], ['50000,25', '50.000,25']]) {
        await abrir(`demo=1&peso=${peso}`, w, h);
        const v = await js(`(() => { const e = document.querySelector('#pesoVal'); return [e.textContent, e.scrollWidth, e.clientWidth]; })()`);
        check(`${w}x${h}: ${texto} aparece inteiro`, v[0] === texto && v[2] > 0 && v[1] <= v[2], JSON.stringify(v));
      }
    }

    console.log('\nMesma forma do SCANOUT');
    await abrir('demo=17&peso=120,5&passo=2');
    check('todo cartão de rota tem código, saída e nome', await js(`[...document.querySelectorAll('#rotas .pi-card')].every(c => /^\\d{7}$/.test(c.querySelector('.rota-cod').textContent) && /^Saída \\d\\d:\\d\\d$/.test(c.querySelector('.rota-saida').textContent) && c.querySelector('strong').textContent)`));
    check('Voltar no canto direito', await js(`document.querySelector('#passo2 .btn-voltar').getBoundingClientRect().right > innerWidth - 60`));
    for (const [q, passo] of [['peso=12', 1], ['peso=12&passo=2', 2], ['peso=12&passo=3', 3], ['passo=4', 4]]) {
      await abrir('demo=17&' + q);
      check(`passo ${passo}: só o logo, sem nome nem aviso do SCANOUT, botões de 64 px ou mais e sem rolagem da página`, await js(`(() => { const a = document.querySelector('.passo.ativo'); return a.id === 'passo${passo}' && a.querySelector('.logo').naturalWidth > 0 && a.querySelector('.logo').getBoundingClientRect().height >= 40 && !/LaundryExpedi|SCANOUT/.test(document.querySelector('.app').textContent) && document.querySelector('#status').hidden && [...a.querySelectorAll('button')].every(b => { const r = b.getBoundingClientRect(); return !r.height || (r.height >= 64 && r.width >= 64); }) && document.documentElement.scrollHeight <= innerHeight; })()`));
      if (passo === 1) check('pergunta o peso líquido', await js(`document.querySelector('#t1').textContent === 'Qual é o peso líquido?'`));
      if (passo === 3) check('linha da rota igual à do SCANOUT', await js(`/^ROTA: 1961022 (DOMINGO|SEGUNDA|TERÇA|QUARTA|QUINTA|SEXTA|SÁBADO) 09:00 - HP CENTRO T1$/.test(document.querySelector('#p3Rota').textContent)`));
      if (passo === 4) check('Salvo! mostra código e nome da rota', await js(`document.querySelector('#p4Rota').textContent === 'ROTA: 1961022 - HP CENTRO T1'`));
    }
    for (const [d, frase] of [['offline', 'Sem internet. Pode continuar trabalhando.'], ['ti', 'Chame o TI']]) {
      await abrir(`demo=${d}`);
      check(`${d}: o rodapé continua avisando`, await js(`!document.querySelector('#status').hidden && document.querySelector('#statusTexto').textContent === '${frase}'`));
    }
    await abrir('demo=amanha&peso=12&passo=2');
    check('rotas de amanhã no fim, com etiqueta', await js(`(() => { const e = [...document.querySelectorAll('#rotas .pi-card')].map(c => c.querySelector('.etiqueta')?.textContent || ''); return e.length === 10 && e.slice(0, 6).every(x => !x) && e.slice(6).every(x => x === 'Saída de amanhã'); })()`));

    console.log('\nSem rotas: a tela diz o motivo');
    await abrir('demo=falhou');
    for (const k of '120') await tecla(k);
    await tecla('Enter');
    check('/estado com erro 500: OK desligado e não sai do passo 1', await js(`document.querySelector('#btnOk').disabled && document.querySelector('#passo1').classList.contains('ativo') && document.querySelector('#teclado').hidden`));
    check('/estado com erro 500: "Não consegui abrir as rotas. Chame o TI."', await js(`document.querySelector('#bloqueioTitulo').textContent === 'Não consegui abrir as rotas.' && document.querySelector('#bloqueioTexto').textContent === 'Chame o TI.' && document.querySelector('#bloqueioCodigo').textContent === 'Código: ESTADO-FALHOU'`));
    check('/estado com erro 500: rodapé não diz "Tudo certo"', await js(`document.querySelector('#status').hidden || document.querySelector('#statusTexto').textContent !== 'Tudo certo'`));
    await abrir('demo=carregando');
    check('sem resposta ainda: "Carregando as rotas…" e OK desligado', await js(`document.querySelector('#bloqueioTitulo').textContent === 'Carregando as rotas…' && document.querySelector('#btnOk').disabled`));
    check('sem resposta ainda: rodapé não diz "Tudo certo"', await js(`document.querySelector('#status').hidden`));
    const esperado = {
      mysql: ['Falta configurar.', 'Chame o TI.', 'MYSQL'], sem_tabelas: ['Falta configurar.', 'Chame o TI.', 'SEM-TABELAS'],
      erro_banco: ['Falta configurar.', 'Chame o TI.', 'ERRO-BANCO'], aguardando_primeira_carga: ['Carregando as rotas…', '', ''],
      sem_planta: ['As rotas ainda não foram importadas.', 'Chame o líder.', 'SEM-PLANTA'],
      escolher_planta: ['Falta configurar.', 'Chame o TI.', 'ESCOLHER-PLANTA'], operador: ['Falta configurar.', 'Chame o TI.', 'OPERADOR'],
      sem_programacao: ['As rotas ainda não foram importadas.', 'Chame o líder.', 'SEM-PROGRAMACAO'],
      sem_rota_hoje: ['Nenhuma rota para hoje.', 'Chame o líder.', 'SEM-ROTA-HOJE'],
    };
    for (const [m, [t, s, c]] of Object.entries(esperado)) {
      await abrir(`demo=m-${m}`);
      const v = await js(`[document.querySelector('#bloqueioTitulo').textContent, document.querySelector('#bloqueioTexto').hidden ? '' : document.querySelector('#bloqueioTexto').textContent, document.querySelector('#bloqueioCodigo').hidden ? '' : document.querySelector('#bloqueioCodigo').textContent.replace('Código: ', ''), document.querySelector('#btnOk').disabled, document.querySelector('#status').hidden ? '' : document.querySelector('#statusTexto').textContent]`);
      check(`${m}: "${t} ${s}"${c ? ' Código: ' + c : ''}, OK desligado, sem "Tudo certo"`, v[0] === t && v[1] === s && v[2] === c && v[3] === true && v[4] !== 'Tudo certo', JSON.stringify(v));
    }

    console.log('\nBotão Sair');
    await abrir('demo=m-sem_rota_hoje');
    check('Sair aparece com a tela bloqueada', await js(`(() => { const b = document.querySelector('#btnSair'); const r = b.getBoundingClientRect(); return r.width >= 64 && r.height >= 64 && r.right > innerWidth - 120 && r.top < 80; })()`));
    await abrir('demo=1&peso=12');
    const modalSair = `document.querySelector('#modal').classList.contains('open') && document.querySelector('#modalTitulo').textContent === 'Sair do aplicativo?'`;
    for (const k of ['Enter', 'Escape']) {
      await toque('#btnSair');
      await ate(modalSair);
      check(`Sair: confirmação mostra os 2 não enviados`, await js(`document.querySelector('#modalTexto').textContent.startsWith('2 lançamentos ainda não foram enviados.')`));
      await cdp('Input.dispatchKeyEvent', { type: 'keyDown', key: k, code: k, windowsVirtualKeyCode: k === 'Enter' ? 13 : 27 });
      await cdp('Input.dispatchKeyEvent', { type: 'keyUp', key: k, code: k, windowsVirtualKeyCode: k === 'Enter' ? 13 : 27 });
      check(`Sair: ${k} = "Não" (fecha e fica no passo 1 com o peso)`, await ate(`!document.querySelector('#modal').classList.contains('open')`) && await js(`document.querySelector('#passo1').classList.contains('ativo') && document.querySelector('#pesoVal').textContent === '12'`));
    }
    await toque('#btnSair'); await ate(modalSair);
    await js(`[...document.querySelectorAll('#modalAcoes button')].find(b => b.textContent === 'Não').click()`);
    check('Sair: "Não" fecha', await ate(`!document.querySelector('#modal').classList.contains('open')`));
    await toque('#btnSair'); await ate(modalSair);
    await js(`[...document.querySelectorAll('#modalAcoes button')].find(b => b.textContent === 'Sim, sair').click()`);
    check('Sair: "Sim, sair" no navegador mostra aviso em vez de falhar', await ate(`document.querySelector('#modalTitulo').textContent === 'Aqui é o navegador.'`));
    await tecla('Enter');
    check('Enter nos outros modais continua no botão principal (aviso fecha)', await ate(`!document.querySelector('#modal').classList.contains('open')`));
    await abrir('demo=1&peso=2500');
    await tecla('Enter'); await ate(`document.querySelector('#modal').classList.contains('open')`);
    await tecla('Enter');
    check('"Está certo?": Enter continua sendo "Sim" (vai para a rota)', await ate(`document.querySelector('#passo2').classList.contains('ativo')`));
    await abrir('demo=1&peso=10&passo=2');
    check('Sair não aparece no passo 2', await js(`document.querySelector('#btnSair').getBoundingClientRect().width === 0`));

    console.log('\nÚltimos lançamentos');
    await abrir('demo=conflito');
    const recs = await js(`[...document.querySelectorAll('#recentes .rec')].map(li => [li.classList.contains('alerta'), li.querySelector('.rec-ic').textContent, li.querySelector('.rec-hora').textContent])`);
    check('aguardando com ✓', recs[0] && !recs[0][0] && recs[0][1] === '✓', JSON.stringify(recs[0]));
    check('conflito em âmbar com "Já lançado por outro. Não valeu."', recs[1] && recs[1][0] && recs[1][1] === '!' && recs[1][2].includes('Já lançado por outro. Não valeu.'), JSON.stringify(recs[1]));
    check('erro em âmbar com "Chame o TI."', recs[2] && recs[2][0] && recs[2][1] === '!' && recs[2][2].includes('Chame o TI.'), JSON.stringify(recs[2]));
  }
  check('HTML inicial não traz "Tudo certo" escrito', await js(`fetch('/home').then(r => r.text()).then(t => !t.includes('Tudo certo') && /id="status"[^>]*hidden/.test(t))`));
} catch (e) {
  falha++; console.log('  [FALHA] ' + e.message);
} finally {
  try { ws?.close(); } catch {}
  nav.kill();
  await espera(500);
  try { rmSync(perfil, { recursive: true, force: true }); } catch {}
  console.log(`\n  ${ok} aprovado(s), ${falha} falha(s)`);
  process.exit(falha ? 1 : 0);
}
