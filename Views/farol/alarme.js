// ════════════════════════════════════════════════════════════════
//  Avisos do Farol da Expedição: sirene, voz e fila (tudo local, sem internet).
//
//  Fila, um aviso por vez:
//    1. /api/farol/avisos diz o que espera (um aviso por rota e situação)
//    2. antes de tocar, /api/farol/anunciar RESERVA o aviso no banco local: outra tela não repete,
//       e o texto vem com a situação daquele instante (cliente já expedido não é falado)
//    3. sirene → espera acabar → "Atenção!" → rota → clientes → situação → próximo aviso
//
//  Sirene: gerada com WebAudio (nenhum arquivo). Voz: SpeechSynthesis com as vozes do Windows;
//  só vozes instaladas (localService), para funcionar sem internet.
//  Duas telas (pesagem + Farol na TV): só o Farol toca. As janelas conversam por BroadcastChannel;
//  a pesagem mostra o que está tocando e o "Parar som" dela para o som da TV.
//  Som bloqueado antes do primeiro toque (regra do WebView2): nada é reservado, espera o toque.
// ════════════════════════════════════════════════════════════════
(function () {
  'use strict';
  const CONSULTA_MS = 10000;
  const PAUSA_MS = 1200;               // silêncio entre dois avisos

  let ctx = null, mestre = null;       // saída de áudio
  let audio = { som: false, voz: false, na_pesagem: true, volume: 80, velocidade: 1, voz_nome: '', silenciado_seg: 0 };
  let tela = '', aoMudar = () => {}, atrasados = 0;
  let fila = [], tocando = null, rodando = false, ordem = 0;   // ordem: muda a cada "parar"
  const canal = 'BroadcastChannel' in window ? new BroadcastChannel('le-farol') : null;
  let tv = null, tvVista = 0;          // último recado da janela do Farol
  const outraToca = () => tela === 'pesagem' && Date.now() - tvVista < 5000;
  const dormir = ms => new Promise(r => setTimeout(r, ms));

  async function api(url, corpo) {
    const r = await fetch(url, corpo === undefined ? { cache: 'no-store' }
      : { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(corpo) });
    const j = await r.json();
    if (!j.success) throw new Error(j.message || 'falhou');
    return j;
  }
  const recado = m => { try { canal?.postMessage(m); } catch { /* janela fechando */ } };
  const presenca = () => { if (tela === 'farol') recado({ farol: true, tocando }); };
  function avisar() {
    aoMudar({ tocando: outraToca() ? tv : tocando, fila: fila.length, atrasados, audio, bloqueado: bloqueado(), vozes: vozes().length });
    presenca();
  }

  // ── Saída de áudio ───────────────────────────────────────────
  function preparar() {
    if (!ctx) {
      ctx = new AudioContext();
      const limite = ctx.createDynamicsCompressor();
      mestre = ctx.createGain();
      mestre.connect(limite); limite.connect(ctx.destination);
      ctx.addEventListener('statechange', () => { avisar(); seguir(); });
    }
    if (ctx.state === 'suspended') ctx.resume().catch(() => {});
    return ctx;
  }
  const bloqueado = () => (audio.som || audio.voz) && (!ctx || ctx.state !== 'running');

  // ── Sirene ───────────────────────────────────────────────────
  // A mesma assinatura (três notas) abre todo aviso do Farol; o que vem depois diz a gravidade.
  const ASSINATURA = [659, 880, 1175];
  const SIRENES = { atrasado: { ciclos: 3, de: 620, ate: 1320, ciclo: 1.1 }, proximo: { ciclos: 2, de: 700, ate: 990, ciclo: .8 }, pendente_fim: { ciclos: 2, de: 990, ate: 560, ciclo: .9 } };

  async function sirene(tipo, volume = audio.volume) {
    const c = preparar(), s = SIRENES[tipo] || SIRENES.atrasado, t0 = c.currentTime + .05;
    if (c.state !== 'running') return false;
    mestre.gain.cancelScheduledValues(0);
    mestre.gain.value = Math.pow(volume / 100, 1.5);
    const fonte = (onda, ganho, ini, fim) => {
      const o = c.createOscillator(), g = c.createGain();
      o.type = onda; o.connect(g); g.connect(mestre);
      g.gain.setValueAtTime(0, ini); g.gain.linearRampToValueAtTime(ganho, ini + .02);
      g.gain.setValueAtTime(ganho, fim - .05); g.gain.linearRampToValueAtTime(0, fim);
      o.start(ini); o.stop(fim);
      return o;
    };
    ASSINATURA.forEach((f, i) => { fonte('triangle', .9, t0 + i * .16, t0 + i * .16 + .15).frequency.value = f; });
    const ini = t0 + .6, fim = ini + s.ciclos * s.ciclo;
    for (const [onda, ganho, mult] of [['sawtooth', .35, 1], ['square', .18, 1.005]]) {   // duas vozes: fura o ruído da lavanderia
      const f = fonte(onda, ganho, ini, fim).frequency;
      f.setValueAtTime(s.de * mult, ini);
      for (let i = 0; i < s.ciclos; i++) {
        f.linearRampToValueAtTime(s.ate * mult, ini + (i + .5) * s.ciclo);
        f.linearRampToValueAtTime(s.de * mult, ini + (i + 1) * s.ciclo);
      }
    }
    const minha = ordem, ate = Date.now() + (fim - c.currentTime) * 1000 + 150;
    while (Date.now() < ate && minha === ordem) await dormir(60);
    return true;
  }

  // ── Voz ──────────────────────────────────────────────────────
  const vozes = () => ('speechSynthesis' in window ? speechSynthesis.getVoices() : []).filter(v => /^pt[-_]br/i.test(v.lang) && v.localService);
  function vozEscolhida(nome = audio.voz_nome) {
    const l = vozes();
    return l.find(v => v.name === nome) || l.find(v => /natural/i.test(v.name)) || l.find(v => /maria/i.test(v.name)) || l[0] || null;
  }
  function frase(texto, o) {
    return new Promise(res => {
      const u = new SpeechSynthesisUtterance(texto);
      u.voice = vozEscolhida(o.voz_nome); u.lang = 'pt-BR'; u.rate = o.velocidade; u.volume = o.volume / 100;
      // Se o Windows não avisar que terminou, a fila não pode ficar presa.
      const t = setTimeout(() => { speechSynthesis.cancel(); res(false); }, 6000 + texto.length * 220);
      const fim = ok => () => { clearTimeout(t); res(ok); };
      u.onend = fim(true); u.onerror = fim(false);
      frase.atual = u;     // referência viva: sem ela o navegador pode descartar a fala no meio
      speechSynthesis.speak(u);
    });
  }
  async function falar(frases, o = audio) {
    if (!vozEscolhida(o.voz_nome)) return false;
    const minha = ordem;
    let ok = true;
    for (const f of frases) { if (minha !== ordem) return ok; ok = await frase(f, o) && ok; }
    return ok;
  }

  // ── Fila ─────────────────────────────────────────────────────
  const podeTocar = () => (audio.som || audio.voz) && !audio.silenciado_seg && !bloqueado() && (tela === 'farol' || (audio.na_pesagem && !outraToca()));

  // O bloqueio vale para todas as janelas do aplicativo: nunca duas vozes, nem na troca de quem toca.
  const sozinho = fn => navigator.locks ? navigator.locks.request('le-farol-som', fn) : fn();

  async function seguir() {
    if (rodando) return;
    rodando = true;
    try { await sozinho(tocarFila); } finally { rodando = false; tocando = null; avisar(); }
  }
  async function tocarFila() {
    while (fila.length && podeTocar()) {
      const espera = fila.shift();
      let lista = [];
      try { lista = (await api('/api/farol/anunciar', { ids: espera.ids })).avisos; } catch { break; }
      for (const a of lista) {
        const minha = ordem;
        tocando = a; avisar();
        if (audio.som) await sirene(a.tipo);
        if (audio.voz && minha === ordem) await falar(a.fala);
        tocando = null; avisar();
        if (minha === ordem) await dormir(PAUSA_MS);
      }
    }
  }

  async function consultar() {
    try {
      const j = await api('/api/farol/avisos');
      audio = j.audio; atrasados = j.atrasados;
      fila = j.avisos;                 // a lista do servidor já vem sem o que foi anunciado
    } catch { /* tenta de novo no próximo ciclo */ }
    avisar();
    if (podeTocar()) seguir();
  }

  function calar() {
    ordem++;
    if ('speechSynthesis' in window) speechSynthesis.cancel();
    if (mestre) { mestre.gain.cancelScheduledValues(0); mestre.gain.value = 0; }
  }

  if (canal) canal.onmessage = ({ data: m }) => {
    if (m.farol && tela === 'pesagem') {
      const antes = JSON.stringify([outraToca(), tv]); tvVista = Date.now(); tv = m.tocando;
      if (antes !== JSON.stringify([true, tv])) avisar();
    }
    if (m.parar && tela === 'farol') window.LEAlarme.parar();
    if (m.mudou && tela) { if (m.calar) calar(); consultar(); }
  };

  window.LEAlarme = {
    iniciar(qual, fn) {
      tela = qual; if (fn) aoMudar = fn;
      preparar();
      ['pointerdown', 'keydown'].forEach(e => document.addEventListener(e, preparar, { capture: true, passive: true }));
      if ('speechSynthesis' in window) speechSynthesis.addEventListener('voiceschanged', avisar);
      window.addEventListener('pagehide', calar);
      consultar();
      setInterval(consultar, CONSULTA_MS);
      if (qual === 'farol') setInterval(presenca, 1500);
    },
    /** Para o som agora e dispensa os avisos que estavam na fila (continuam visíveis no Farol). */
    async parar() {
      if (outraToca()) { recado({ parar: true }); return; }
      const ids = fila.flatMap(a => a.ids);
      fila = []; calar();
      if (ids.length) { try { await api('/api/farol/anunciar', { ids }); } catch { /* voltam no próximo ciclo */ } }
      avisar();
    },
    async silenciar(minutos) {
      if (minutos) calar();
      audio = (await api('/api/farol/silenciar', { minutos })).audio;
      recado({ mudou: true, calar: !!minutos });
      avisar(); seguir();
    },
    /** As configurações mudaram: a outra janela lê de novo. */
    mudou() { recado({ mudou: true }); },
    consultar, vozes, vozEscolhida,
    async testarSirene(o) { preparar(); await dormir(80); calar(); return sirene('atrasado', o.volume); },
    async testarVoz(frases, o) { preparar(); calar(); return falar(frases, o); },
    calar,
  };
})();
