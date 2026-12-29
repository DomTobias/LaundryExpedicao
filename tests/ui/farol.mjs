// Teste do Farol da Expedição num navegador de verdade (Edge headless), com dados de exemplo.
//   node tests/ui/farol.mjs [pasta para capturas]
// Sobe o próprio servidor local numa pasta temporária. O navegador fica mudo e a voz é trocada por um
// gravador, para medir ordem, duração e fila sem barulho; no fim, a voz do Windows fala uma vez, com volume 0.
import { spawn, execFileSync } from 'node:child_process';
import { mkdtempSync, rmSync, writeFileSync, mkdirSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const CAP = process.argv[2] || '';
const raiz = mkdtempSync(join(tmpdir(), 'le-farol-')), dados = join(raiz, 'dados');
// Fuso em que agora é perto de 13 h: o teste não depende da hora em que roda.
const h = new Date().getUTCHours(), off = ((13 - h + 36) % 24) - 12, tz = `Etc/GMT${off > 0 ? '-' : '+'}${Math.abs(off)}`;
const env = { ...process.env, LE_DATA_DIR: dados, LE_TZ: tz };
console.log(execFileSync('php', ['tests/ui/semear-farol.php', dados], { env }).toString().trim(), tz);
const pw = 8300 + Math.floor(Math.random() * 300), pd = pw + 1000, BASE = `http://127.0.0.1:${pw}`;
const srv = spawn('php', ['-S', `127.0.0.1:${pw}`, '-t', '.', 'router.php'], { env, stdio: 'ignore' });
const nav = spawn('C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', ['--headless=new', '--disable-gpu', '--mute-audio', `--remote-debugging-port=${pd}`, `--user-data-dir=${join(raiz, 'edge')}`, 'about:blank'], { stdio: 'ignore' });
let ok = 0, falha = 0;
const check = (n, c, d = '') => { c ? ok++ : falha++; console.log(`  [${c ? 'OK' : 'FALHA'}] ${n}${!c && d ? '\n         ' + d : ''}`); };
const espera = ms => new Promise(r => setTimeout(r, ms));
const erros = [];
let ws, seq = 0; const pend = new Map();
const cdp = (method, params = {}) => new Promise(r => { pend.set(++seq, r); ws.send(JSON.stringify({ id: seq, method, params })); });
async function js(e, gesto = false) { const r = await cdp('Runtime.evaluate', { expression: e, awaitPromise: true, returnByValue: true, userGesture: gesto }); if (r.exceptionDetails) throw new Error(r.exceptionDetails.exception?.description || 'erro na página'); return r.result?.value; }
async function ate(e, ms = 8000) { const f = Date.now() + ms; while (Date.now() < f) { if (await js(e)) return true; await espera(60); } return false; }
async function toque(sel) { const b = await js(`(() => { const r = document.querySelector(${JSON.stringify(sel)}).getBoundingClientRect(); return [r.x + r.width / 2, r.y + r.height / 2]; })()`); for (const type of ['mousePressed', 'mouseReleased']) await cdp('Input.dispatchMouseEvent', { type, x: b[0], y: b[1], button: 'left', clickCount: 1 }); }
const tam = (width, height) => cdp('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile: false });
async function foto(nome, w, ht) { if (!CAP) return; const d = join(CAP, `${w}x${ht}`); mkdirSync(d, { recursive: true }); writeFileSync(join(d, nome + '.png'), Buffer.from((await cdp('Page.captureScreenshot', { format: 'png' })).data, 'base64')); }
async function abrir(url, pronto = 'window.FAROL_PRONTO') { await cdp('Page.navigate', { url: BASE + url }); await cdp('Page.bringToFront'); await espera(250); await ate(`document.readyState === 'complete' && !!(${pronto})`); await espera(350); }
const post = (url, b) => js(`fetch('${url}', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: ${JSON.stringify(JSON.stringify(b))} }).then(r => r.json())`);

// Grava o que seria falado e quando; mede também quando a sirene (osciladores) começa e termina.
const GRAVADOR = `(() => {
  window.__log = JSON.parse(sessionStorage.getItem('log') || '[]'); const anota = (q, x) => { __log.push([Date.now(), q, x]); sessionStorage.setItem('log', JSON.stringify(__log)); };
  let falando = 0; window.__juntas = 0; const voz = { name: 'Microsoft Maria', lang: 'pt-BR', localService: true };
  class U extends EventTarget { constructor(t) { super(); this.text = t; } }
  const s = new EventTarget(); let atual = null;
  s.getVoices = () => window.__semVoz ? [] : [voz, { name: 'Google português', lang: 'pt-BR', localService: false }];
  s.speak = u => { if (falando) __juntas++; falando++; atual = u; anota('fala', u.text); u.__t = setTimeout(() => { falando--; anota('fim', u.text); u.onend && u.onend(); }, 250); };
  s.cancel = () => { if (atual && falando) { clearTimeout(atual.__t); falando--; const u = atual; atual = null; anota('cancelada', u.text); u.onerror && u.onerror(); } };
  Object.defineProperty(window, 'speechSynthesis', { value: s }); window.SpeechSynthesisUtterance = U;
  const st = OscillatorNode.prototype.start, sp = OscillatorNode.prototype.stop;
  OscillatorNode.prototype.start = function (t) { anota('sirene', t - this.context.currentTime); return st.call(this, t); };
  OscillatorNode.prototype.stop = function (t) { if (t) anota('sireneFim', (t - this.context.currentTime) * 1000 + Date.now()); return sp.call(this, t); };
})()`;
const log = () => js('JSON.parse(sessionStorage.getItem("log") || "[]")');

try {
  let p; for (let i = 0; i < 80 && !p; i++) { try { p = (await (await fetch(`http://127.0.0.1:${pd}/json/list`)).json()).find(t => t.type === 'page'); } catch {} await espera(150); }
  ws = new WebSocket(p.webSocketDebuggerUrl); await new Promise(r => ws.addEventListener('open', r));
  ws.addEventListener('message', e => { const m = JSON.parse(e.data); if (m.method === 'Runtime.exceptionThrown') erros.push(m.params.exceptionDetails.exception?.description || m.params.exceptionDetails.text); if (m.method === 'Runtime.consoleAPICalled' && m.params.type === 'error') erros.push(JSON.stringify(m.params.args)); if (m.method === 'Log.entryAdded' && m.params.entry.level === 'error') erros.push(m.params.entry.text + ' ' + (m.params.entry.url || '')); pend.get(m.id)?.(m.result || {}); pend.delete(m.id); });
  for (const d of ['Page', 'Runtime', 'Log']) await cdp(d + '.enable');
  await cdp('Emulation.setTimezoneOverride', { timezoneId: tz });
  await cdp('Browser.setDownloadBehavior', { behavior: 'deny' });
  const { identifier } = await cdp('Page.addScriptToEvaluateOnNewDocument', { source: GRAVADOR });
  await tam(1366, 768);

  console.log('\nSom antes e depois do primeiro toque');
  await abrir('/farol');
  check('sem toque: pede para ligar o som e não gasta nenhum aviso', await ate(`!document.querySelector('#faixaToque').hidden`) && (await log()).length === 0 && await js(`fetch('/api/farol/avisos').then(r => r.json()).then(j => j.avisos.length)`) === 2);
  const antes = await js(`fetch('/api/farol/avisos').then(r => r.json()).then(j => j.avisos.map(a => a.rota_codigo + ':' + a.tipo))`);
  await toque('[data-f="proximo"]'); check('primeiro toque num botão não se perde', await js(`document.querySelector('[data-f="proximo"]').classList.contains('ativo')`)); await js(`document.querySelector('[data-f=""]').click()`);
  check('fila: atrasado primeiro, depois o próximo do limite', JSON.stringify(antes) === '["05:atrasado","1961022:proximo"]', JSON.stringify(antes));
  await toque('#faixaToque');
  check('toque libera: faixa vermelha com o aviso', await ate(`!document.querySelector('#faixa').hidden && document.querySelector('#faixaTexto').textContent.match(/^ATENÇÃO! ROTA 05\\. CLIENTES: HMC, SÃO BENEDITO E HOSPITAL REGIONAL\\. LIMITE DAS \\d\\d:\\d\\d ULTRAPASSADO\\.$/)`), await js(`document.querySelector('#faixaTexto').textContent`));
  await espera(400); await foto('24-farol-aviso', 1366, 768);

  console.log('\nFila: sirene, espera, voz, próximo');
  check('os dois avisos tocam e a faixa some', await ate(`JSON.parse(sessionStorage.getItem('log')||'[]').filter(x => x[1] === 'fim').length === 8 && document.querySelector('#faixa').hidden`, 25000));
  let l = await log();
  const falas = l.filter(x => x[1] === 'fala').map(x => x[2]);
  check('ordem falada: Atenção, código da rota, clientes, situação', falas[0] === 'Atenção!' && falas[1] === 'Rota 05.' && falas[2] === 'Clientes: H M C, São Benedito e Hospital Regional.' && /^Limite das .+ ultrapassado\.$/.test(falas[3]) && falas[5] === 'Rota 1 9 6 1 0 2 2, hospital Centro T1.' && /^Clientes: Hemocentro, hospital Femina e hospital São Mateus\.$/.test(falas[6]) && /^Faltam \d+ minutos/.test(falas[7]), JSON.stringify(falas));
  const f1 = l.find(x => x[1] === 'fala')[0], fimSir = Math.max(...l.filter(x => x[1] === 'sireneFim' && x[0] < f1).map(x => x[2]));
  const dur = (fimSir - l[0][0]) / 1000;
  check(`sirene dura ${dur.toFixed(1)} s e a voz só começa depois`, dur > 2 && dur < 6 && f1 >= fimSir - 30, `voz ${f1 - fimSir} ms`);
  const fimA = l.filter(x => x[1] === 'fim')[3][0], sir2 = l.find(x => x[1] === 'sirene' && x[0] > fimA);
  check('o segundo aviso espera o primeiro acabar', !!sir2 && sir2[0] - fimA >= 1000, String(sir2 && sir2[0] - fimA));
  check('nunca duas vozes juntas', await js('window.__juntas') === 0);
  await espera(11000);
  check('nova consulta não repete', (await log()).length === l.length);
  await abrir('/farol'); await toque('.header-brand'); await espera(1500);
  check('recarregar a tela não repete', (await log()).length === l.length);

  console.log('\nParar, silenciar e avisos com a pesagem aberta');
  const sql = c => execFileSync('php', ['-r', `$p=new PDO('sqlite:'.$argv[1]);$p->exec('PRAGMA busy_timeout=5000');$p->exec($argv[2]);`, join(dados, 'expedicao.db'), c]);
  sql(`UPDATE farol_alerta SET anunciado_em = NULL`);
  await js('LEAlarme.consultar()'); await ate(`!document.querySelector('#faixa').hidden`);
  await espera(600); const n0 = (await log()).length;
  await toque('#btnParar');
  check('Parar som: cala, esvazia a fila e não volta', await ate(`document.querySelector('#faixa').hidden`, 2000) && (await espera(11000), (await log()).length === n0) && await js(`fetch('/api/farol/avisos').then(r => r.json()).then(j => j.avisos.length)`) === 0);
  await toque('#btnSom'); await espera(150); await toque('[data-min="15"]');
  check('silenciar 15 min mostra até quando', await ate(`/^Mudo até \\d\\d:\\d\\d$/.test(document.querySelector('#somTexto').textContent)`));
  sql(`UPDATE farol_alerta SET anunciado_em = NULL`);
  await js('LEAlarme.consultar()'); await espera(1500);
  check('silenciado: não toca e o aviso continua guardado', (await log()).length === n0 && await js(`fetch('/api/farol/avisos').then(r => r.json()).then(j => j.avisos.length)`) === 2);
  await abrir('/home', 'window.LE'); await js('window.LE.pronto'); await toque('.logo'); await espera(500);
  check('pesagem: botão Farol mostra os atrasados', await js(`document.querySelector('#btnFarolN').textContent`) === '4', await js(`document.querySelector('#btnFarolN').textContent`));
  await post('/api/farol/silenciar', { minutos: 0 }); await js('LEAlarme.consultar()');
  check('pesagem: aviso toca e o botão vira "Parar som"', await ate(`document.querySelector('#btnFarolTexto').textContent === 'Parar som'`));
  for (const k of '125') await cdp('Input.dispatchKeyEvent', { type: 'keyDown', key: k, text: k });
  await cdp('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Enter', windowsVirtualKeyCode: 13 });
  check('pesagem funciona normalmente durante o aviso', await ate(`document.querySelector('#passo2').classList.contains('ativo') && document.querySelector('#p2Peso').textContent === '125 kg'`, 1500));
  await toque(`#rotas [data-rota$="|05"]`); await ate(`document.querySelector('#passo3').classList.contains('ativo')`);
  await espera(350); await toque('#clientes .pi-card.cliente:not(.pronto)');
  check('lançamento salvo durante o aviso', await ate(`document.querySelector('#passo4').classList.contains('ativo') && document.querySelector('#p4Cliente').textContent === 'HMC'`));
  await js(`document.querySelector('#btnProximo').click()`); await espera(300);
  if (await js(`document.querySelector('#btnFarolTexto').textContent === 'Parar som'`)) await toque('#btnFarol');
  await ate(`document.querySelector('#btnFarolTexto').textContent === 'Farol'`, 3000); await espera(200); await toque('#btnFarol');
  check('botão Farol abre o painel', await ate(`location.pathname === '/farol' && window.FAROL_PRONTO`));
  check('o peso lançado já aparece no Farol', await ate(`[...document.querySelectorAll('#dLinhas tr')].some(r => r.textContent.includes('HMC') && r.textContent.includes('125') && r.textContent.includes('aguardando envio'))`));

  console.log('\nDuas telas: pesagem numa, Farol na televisão');
  await abrir('/home', 'window.LE'); await js('window.LE.pronto'); await toque('.logo');
  await js(`(() => { const f = document.createElement('iframe'); f.id = 'tv'; f.src = '/farol?tv=1'; f.style.cssText = 'position:fixed;left:0;bottom:0;width:1000px;height:560px;z-index:-1'; document.body.append(f); window.__TAURI__ = { core: { invoke: async c => (window.__cmd = c, true) } }; })()`);
  check('janela da TV já abre em Modo TV, sem o botão Pesagem', await ate(`(w => w.FAROL_PRONTO && w.document.body.classList.contains('tv') && w.getComputedStyle(w.document.querySelector('.principal')).display === 'none')(document.querySelector('#tv').contentWindow)`));
  await espera(1800); sql(`UPDATE farol_alerta SET anunciado_em = NULL`);
  const sons = q => js(`(${q} === 'tv' ? document.querySelector('#tv').contentWindow : window).__log.filter(x => x[1] === 'fala' || x[1] === 'sirene').length`);
  const p0 = await sons(`'pesagem'`), t0 = await sons(`'tv'`);
  await js(`LEAlarme.consultar(); document.querySelector('#tv').contentWindow.LEAlarme.consultar()`);
  check('aviso: a TV toca e a pesagem mostra "Parar som"', await ate(`document.querySelector('#btnFarolTexto').textContent === 'Parar som' && !document.querySelector('#tv').contentDocument.querySelector('#faixa').hidden`));
  await espera(2500);
  check('só a TV faz som', await sons(`'pesagem'`) === p0 && await sons(`'tv'`) > t0, `${p0} ${t0}`);
  await toque('#btnFarol');
  check('"Parar som" na pesagem cala a TV', await ate(`document.querySelector('#tv').contentDocument.querySelector('#faixa').hidden && document.querySelector('#btnFarolTexto').textContent === 'Farol'`, 3000));
  await toque('#btnFarol');
  check('botão Farol com a TV ligada: a pesagem continua na tela', await ate(`window.__cmd === 'abrir_farol' && document.querySelector('#btnFarolTexto').textContent === 'Está na TV'`, 2000) && await js(`location.pathname`) === '/home');
  await js(`document.querySelector('#tv').contentWindow.LEAlarme.silenciar(15)`);
  check('lista da TV passa sozinha', await ate(`document.querySelector('#tv').contentDocument.querySelector('.tabela-rola').scrollTop > 50`, 12000));
  await js(`document.querySelector('#tv').remove()`); await espera(5200);
  await post('/api/farol/silenciar', { minutos: 0 }); sql(`UPDATE farol_alerta SET anunciado_em = NULL`); await js('LEAlarme.consultar()');
  check('TV desligada: a pesagem volta a tocar', await ate(`__log.filter(x => x[1] === 'sirene').length > 0`, 6000));
  await js('LEAlarme.parar()'); await espera(1500); await abrir('/farol');

  console.log('\nPainel');
  const num = i => js(`document.querySelector('#${i}').textContent`);
  const api = await js(`fetch('/api/farol/painel').then(r => r.json())`);
  check('cartões iguais aos dados', await num('kProg') === '47' && await num('kExp') === String(api.kpis.expedidos) && await num('kPend') === String(api.kpis.pendentes) && await num('kAtr') === String(api.kpis.atrasados), JSON.stringify(api.kpis));
  check('atrasados no alto da lista', await js(`document.querySelector('#dLinhas tr').className`) === 'atrasado');
  await toque('[data-f="proximo"]');
  check('filtro Próximos', await js(`document.querySelectorAll('#dLinhas tr').length`) === api.kpis.proximos);
  await toque('[data-f=""]'); await js(`(() => { const b = document.querySelector('#dBusca'); b.value = 'hemo'; b.dispatchEvent(new Event('input')); })()`);
  check('busca', await js(`document.querySelectorAll('#dLinhas tr').length`) === 1);
  await js(`(() => { const b = document.querySelector('#dBusca'); b.value = ''; b.dispatchEvent(new Event('input')); window.__a = null; const c = HTMLAnchorElement.prototype.click; HTMLAnchorElement.prototype.click = function () { if (this.download) window.__a = [this.download, this.href]; else c.call(this); }; })()`);
  await toque('#dExportar');
  const csv = await js(`fetch(window.__a[1]).then(r => r.arrayBuffer()).then(b => [window.__a[0], [...new Uint8Array(b.slice(0, 3))].join(), new TextDecoder().decode(b).trim().split('\\r\\n').length])`);
  check('Excel: arquivo com cabeçalho e 47 linhas', /^Farol da Expedicao \d{4}-\d\d-\d\d\.csv$/.test(csv[0]) && csv[1] === '239,187,191' && csv[2] === 48, JSON.stringify(csv));
  await toque('#diaProx'); check('amanhã: prévia', await ate(`document.querySelector('#dAviso').textContent.startsWith('Prévia')`));
  await toque('#diaHoje'); await ate(`document.querySelector('#kExp').textContent !== '0'`);
  sql(`UPDATE sync_state SET v = datetime('${api.agora}','-3 hours') WHERE k = 'last_pull_at'`);
  await abrir('/farol'); check('sem contato com o banco central há horas: avisa', await ate(`document.querySelector('#dAviso').textContent.startsWith('Sem contato com o banco central desde')`));
  // Medidas: nada cortado, nada sobreposto, página sem rolagem.
  const MEDE = `(() => { const out = [], R = e => e.getBoundingClientRect(); const vis = [...document.querySelectorAll('body *')].filter(e => { const r = R(e); return r.width && r.height; });
    if (document.documentElement.scrollWidth > innerWidth || document.documentElement.scrollHeight > innerHeight) out.push('página rola');
    vis.filter(e => !e.closest('.tabela-rola, .alertas ul, .rola') && (R(e).right > innerWidth + 1 || R(e).bottom > innerHeight + 1 || R(e).left < -1)).forEach(e => out.push('fora: ' + (e.id || e.className)));
    vis.filter(e => /card-val|header-brand|ctrl-btn|filtro|aba|card-sub|card-label/.test(e.className) && e.scrollWidth > e.clientWidth + 1).forEach(e => out.push('cortado: ' + e.textContent.trim().slice(0, 40)));
    const h = [...document.querySelectorAll('.header > *')].map(R); for (let i = 1; i < h.length; i++) if (h[i].left < h[i-1].right - 1) out.push('cabeçalho sobreposto'); const hl = [...document.querySelector('.header-left').children].map(R).filter(r => r.width); if (hl.at(-1).right > R(document.querySelector('.datetime')).left) out.push('título sobre o relógio'); if (R(document.querySelector('.header-right').firstElementChild).left < R(document.querySelector('.datetime')).right) out.push('botões sobre o relógio');
    document.querySelectorAll('.tabela-rola').forEach(t => { if (R(t).width && t.scrollWidth > t.clientWidth + 1) out.push('tabela rola para o lado: ' + (t.scrollWidth - t.clientWidth) + ' ' + [...t.querySelectorAll('th')].map(x => x.textContent + R(x).width.toFixed()).join(' ')); });
    const t = document.querySelector('#aba-dia:not([hidden]) .tabela-rola'); if (t && t.clientHeight < innerHeight * .25) out.push('tabela baixa: ' + t.clientHeight);
    return out; })()`;
  for (const [w, ht] of [[1024, 680], [1366, 768], [1920, 1080]]) {
    await tam(w, ht); await abrir('/farol'); let m = await js(MEDE); check(`${w}x${ht}: painel inteiro na tela`, !m.length, m.join(' | ')); await foto('25-farol', w, ht);
    await toque('#btnTv'); await espera(700); m = await js(MEDE); check(`${w}x${ht}: Modo TV sem filtros e com letra maior`, !m.length && await js(`getComputedStyle(document.querySelector('.barra')).display === 'none'`), m.join(' | ')); await foto('26-farol-tv', w, ht);
    await toque('#btnTv'); await espera(400);
    await toque('[data-aba="hist"]'); await ate(`document.querySelectorAll('#tReg tr').length > 5`); await espera(300); m = await js(MEDE); check(`${w}x${ht}: histórico`, !m.length, m.join(' | ')); await foto('27-farol-historico', w, ht);
  }

  console.log('\nHistórico e configurações');
  await js(`document.querySelector('[data-p="30d"]').click()`); await ate(`document.querySelector('#hProg').textContent === '${47 * 30}'`);
  check('30 dias × 47 clientes, gráficos e tabelas preenchidos', await num('hProg') === String(47 * 30) && await js(`document.querySelectorAll('#tCli tr').length === 47 && document.querySelectorAll('#tRota tr').length === 12 && document.querySelectorAll('#tOp tr').length === 3 && Chart.getChart('gDia').data.labels.length === 30 && Chart.getChart('gPont').data.labels.length === 30`), await num('hProg'));
  check('lista mostra 500 e avisa', await js(`document.querySelectorAll('#tReg tr').length === 500 && document.querySelector('#hTotal').textContent.includes('de 1410')`));
  await js(`(() => { const s = document.querySelector('#hStatus'); s.value = 'com_atraso'; s.dispatchEvent(new Event('change')); })()`);
  check('filtro de situação', await ate(`document.querySelector('#hPrazo').textContent === '0' && +document.querySelector('#hTarde').textContent > 0`));
  await tam(1366, 768); await abrir('/configuracoes', `document.querySelector('#avVozNome').options.length`);
  check('configurações: só vozes instaladas (sem internet)', await js(`[...document.querySelector('#avVozNome').options].map(o => o.value).join()`) === ',Microsoft Maria');
  await js(`(() => { document.querySelector('#avVolume').value = 35; document.querySelector('#avVelocidade').value = 1.2; document.querySelector('#avPesagem').checked = false; document.querySelector('#btnSalvarAv').click(); })()`);
  check('salva volume, velocidade e tela de pesagem', await ate(`document.querySelector('#msgAv').textContent === 'Avisos sonoros salvos.'`) && await js(`fetch('/api/farol/audio').then(r => r.json()).then(j => j.data.volume === 35 && j.data.velocidade === 1.2 && j.data.na_pesagem === false && j.data.som && j.data.voz)`));
  await js(`document.querySelector('#avisos').scrollIntoView()`); await espera(100);
  await toque('#btnTesteSirene'); check('testar sirene', await ate(`document.querySelector('#msgAv').textContent.startsWith('Sirene tocada')`));
  const a0 = (await log()).length; await toque('#btnTesteVoz'); await espera(1200);
  check('testar voz usa uma rota real', (await log()).slice(a0).some(x => x[1] === 'fala' && x[2].startsWith('Rota 05')), JSON.stringify((await log()).slice(a0)));
  await js(`window.__semVoz = true; speechSynthesis.dispatchEvent(new Event('voiceschanged'))`);
  check('sem voz pt-BR: explica como instalar', await js(`document.querySelector('#avVozDica').textContent.includes('Adicionar vozes')`));
  check('valores inválidos recusados', (await js(`fetch('/api/farol/audio', { method: 'POST', body: '{"volume":300,"velocidade":1}' }).then(r => r.status)`)) === 422 && (await js(`fetch('/api/farol/painel?data=2026-13-40').then(r => r.status)`)) === 422);
  erros.splice(0, erros.length, ...erros.filter(e => !/422/.test(e)));
  await js('scrollTo(0, 0)'); await foto('28-configuracoes', 1366, 768);

  console.log('\nVoz do Windows (volume 0)');
  await cdp('Page.removeScriptToEvaluateOnNewDocument', { identifier });
  await abrir('/configuracoes', `document.querySelector('#avVozNome').options.length`);
  await ate(`LEAlarme.vozes().length > 0`, 5000); await js('1', true); await toque('.topo h1');
  const v = await js(`(async () => { const t = Date.now(); const ok = await LEAlarme.testarVoz(['Atenção!', 'Rota 05.'], { volume: 0, velocidade: 1, voz_nome: '' }); return { ok, ms: Date.now() - t, voz: LEAlarme.vozEscolhida('')?.name, todas: LEAlarme.vozes().map(x => x.name) }; })()`);
  check('fala local em português até o fim', v.ok && v.ms > 500, JSON.stringify(v)); console.log('         ' + JSON.stringify(v));
  check('nenhum erro no console', erros.length === 0, erros.join('\n         '));
} catch (e) { falha++; console.log('  [FALHA] ' + e.stack); }
finally {
  try { ws?.close(); } catch {} nav.kill(); srv.kill(); await espera(700);
  try { rmSync(raiz, { recursive: true, force: true }); } catch {}
  console.log(`\n  ${ok} aprovado(s), ${falha} falha(s)`); process.exit(falha ? 1 : 0);
}
