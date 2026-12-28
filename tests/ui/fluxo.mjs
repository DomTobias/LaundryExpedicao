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
