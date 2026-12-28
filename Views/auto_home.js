// ─────────────────────────────────────────────────────────
// auto-home.js
// Redireciona para /home após 15 segundos sem interação.
// Contador visual e redirecionamento usam o MESMO intervalo
// — garantia de sincronismo perfeito.
//
// Uso: <script src="/Views/js/auto-home.js"></script>
// ─────────────────────────────────────────────────────────

(function () {

  const TOTAL_SECONDS = 15;
  const REDIRECT_TO   = '/home';
  const SHOW_AT       = 5;     // mostra o indicador nos últimos N segundos

  let secondsLeft      = TOTAL_SECONDS;
  let tickInterval     = null;
  let indicator        = null;
  let fillEl           = null;
  let labelEl          = null;

  // ── Cria o indicador visual ───────────────────────────
  function createIndicator() {
    indicator = document.createElement('div');
    Object.assign(indicator.style, {
      position:      'fixed',
      bottom:        '20px',
      right:         '20px',
      background:    'rgba(0,0,0,0.75)',
      color:         '#fff',
      fontSize:      '13px',
      fontFamily:    'JetBrains Mono, monospace',
      fontWeight:    '500',
      padding:       '8px 14px',
      borderRadius:  '8px',
      display:       'flex',
      alignItems:    'center',
      gap:           '8px',
      opacity:       '0',
      transition:    'opacity 0.3s',
      pointerEvents: 'none',
      zIndex:        '99999',
      userSelect:    'none',
    });

    const bar = document.createElement('div');
    Object.assign(bar.style, {
      width:        '80px',
      height:       '4px',
      background:   'rgba(255,255,255,0.2)',
      borderRadius: '2px',
      overflow:     'hidden',
    });

    fillEl = document.createElement('div');
    Object.assign(fillEl.style, {
      height:       '100%',
      width:        '100%',
      background:   '#f97316',
      borderRadius: '2px',
      // SEM transition — atualiza instantaneamente a cada tick
    });

    labelEl = document.createElement('span');

    bar.appendChild(fillEl);
    indicator.appendChild(bar);
    indicator.appendChild(labelEl);
    document.body.appendChild(indicator);
  }

  // ── Atualiza o visual com base em secondsLeft ─────────
  function updateUI() {
    if (!indicator) return;

    if (secondsLeft <= SHOW_AT) {
      indicator.style.opacity = '1';
      labelEl.textContent     = `Voltando em ${secondsLeft}s`;
      fillEl.style.width      = ((secondsLeft / SHOW_AT) * 100) + '%';
    } else {
      indicator.style.opacity = '0';
    }
  }

  // ── Um único setInterval controla tudo ───────────────
  // Dispara a cada 1000ms, decrementa secondsLeft e:
  //   • atualiza o visual
  //   • redireciona quando chega a 0
  function startTick() {
    clearInterval(tickInterval);

    tickInterval = setInterval(() => {
      secondsLeft--;
      updateUI();

      if (secondsLeft <= 0) {
        clearInterval(tickInterval);
        window.location.href = REDIRECT_TO;
      }
    }, 1000);
  }

  // ── Reseta tudo ao detectar interação ────────────────
  function resetTimer() {
    secondsLeft = TOTAL_SECONDS;
    if (indicator) indicator.style.opacity = '0';
    startTick();
  }

  // ── Eventos que contam como interação ────────────────
  const EVENTS = [
    'mousemove', 'mousedown', 'mouseup', 'click',
    'keydown', 'keyup',
    'touchstart', 'touchmove', 'touchend',
    'scroll', 'wheel',
  ];

  EVENTS.forEach(evt =>
    document.addEventListener(evt, resetTimer, { passive: true })
  );

  // ── Init ──────────────────────────────────────────────
  function init() {
    createIndicator();
    startTick();
  }

  document.readyState === 'loading'
    ? document.addEventListener('DOMContentLoaded', init)
    : init();

})();