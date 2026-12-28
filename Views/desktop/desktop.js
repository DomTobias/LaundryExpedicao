// ─────────────────────────────────────────────────────────
//  Laundry Production — recursos da versão desktop
//
//  1. Indicador de conexão com o MySQL (canto inferior esquerdo; no
//     dashboard, integrado ao rodapé). Consulta /api/sync/status, que lê
//     apenas o SQLite local — o estado real do MySQL é verificado pelo
//     serviço de sincronização. Nenhuma requisição ao MySQL parte daqui.
//  2. Links target="_blank" (ex.: Dashboard) abrem uma janela do aplicativo.
//
//  Uso: <script src="/Views/desktop/desktop.js" defer></script>
// ─────────────────────────────────────────────────────────
(function () {
  'use strict';

  const POLL_MS = 5000;
  const LABELS = {
    connected:      'MySQL conectado',
    syncing:        'Sincronizando…',
    disconnected:   'Trabalhando localmente',
    worker_down:    'Sincronização parada',
    not_configured: 'MySQL não configurado',
    unknown:        'Verificando…',
  };
  const TIPS = {
    connected:      'MySQL conectado. Os registros são enviados automaticamente.',
    syncing:        'Sincronizando registros com o MySQL…',
    disconnected:   'MySQL desconectado — a aplicação está trabalhando localmente. Os registros serão enviados quando a conexão voltar.',
    worker_down:    'O serviço de sincronização não está respondendo. Os registros continuam salvos localmente.',
    not_configured: 'Conexão com o MySQL não configurada. Os registros estão salvos apenas localmente.',
    unknown:        'Verificando conexão…',
  };

  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const fmtDate = s => {
    if (!s) return '—';
    const [d, t] = s.split(' ');
    const [y, m, dd] = d.split('-');
    return `${dd}/${m} ${t ? t.slice(0, 5) : ''}`;
  };

  function ensureCss() {
    if (document.querySelector('link[data-lp-desktop]')) return;
    const l = document.createElement('link');
    l.rel = 'stylesheet'; l.href = '/Views/desktop/desktop.css'; l.dataset.lpDesktop = '1';
    document.head.appendChild(l);
  }

  // ── Indicador ───────────────────────────────────────────
  function buildIndicator() {
    const root = document.createElement('div');
    root.className = 'lp-sync';
    root.dataset.state = 'unknown';
    root.innerHTML = `
      <div class="lp-sync-panel" role="dialog" aria-label="Sincronização">
        <h4><span class="lp-sync-dot"></span><span class="lp-p-title">Sincronização</span></h4>
        <dl>
          <dt>Estado</dt><dd class="lp-p-state">—</dd>
          <dt>Última sincronização</dt><dd class="lp-p-last">—</dd>
          <dt>Última verificação</dt><dd class="lp-p-check">—</dd>
          <dt>Pendentes</dt><dd class="lp-p-pending">—</dd>
          <dt>Com erro</dt><dd class="lp-p-errors">—</dd>
          <dt>Conflitos</dt><dd class="lp-p-conflicts">—</dd>
        </dl>
        <div class="lp-sync-err"></div>
        <div class="lp-sync-actions">
          <button type="button" class="lp-sync-btn primary lp-p-retry">Tentar sincronizar novamente</button>
          <div class="lp-sync-links">
            <a class="lp-sync-btn" href="/configuracoes/sincronizacao">Conexão MySQL</a>
            <a class="lp-sync-btn" href="/configuracoes/impressao">Impressora</a>
          </div>
        </div>
      </div>
      <div class="lp-sync-pill" tabindex="0" role="button" aria-haspopup="dialog">
        <span class="lp-sync-dot"></span>
        <span class="lp-sync-label">${LABELS.unknown}</span>
        <span class="lp-sync-badge"></span>
      </div>`;

    // Dashboard (tema escuro, tela cheia): integra ao rodapé em vez de flutuar.
    const footer = document.querySelector('.shell .footer');
    if (footer) {
      root.classList.add('inline', 'dark');
      const sep = document.createElement('span');
      sep.className = 'sep'; sep.textContent = '|';
      footer.appendChild(sep);
      footer.appendChild(root);
    } else {
      document.body.appendChild(root);
    }

    const pill = root.querySelector('.lp-sync-pill');
    const toggle = () => { root.classList.toggle('open'); if (root.classList.contains('open')) refresh(); };
    pill.addEventListener('click', toggle);
    pill.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); toggle(); } });
    document.addEventListener('click', e => { if (!root.contains(e.target)) root.classList.remove('open'); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape') root.classList.remove('open'); });

    const retry = root.querySelector('.lp-p-retry');
    retry.addEventListener('click', async () => {
      retry.disabled = true; retry.textContent = 'Solicitando…';
      try {
        const r = await fetch('/api/sync/retry', { method: 'POST' });
        const j = await r.json();
        retry.textContent = j.success ? 'Sincronização solicitada' : 'Não foi possível solicitar';
      } catch { retry.textContent = 'Erro ao solicitar'; }
      setTimeout(() => { retry.disabled = false; retry.textContent = 'Tentar sincronizar novamente'; refresh(); }, 2500);
    });
    return root;
  }

  let root = null, timer = null;

  function render(s) {
    const state = s.state in LABELS ? s.state : 'unknown';
    root.dataset.state = state;
    root.title = TIPS[state];
    const pill = root.querySelector('.lp-sync-pill');
    pill.setAttribute('aria-label', TIPS[state]);
    root.querySelector('.lp-sync-label').textContent = LABELS[state];

    const badge = root.querySelector('.lp-sync-badge');
    const pend = (s.pending || 0) + (s.errors || 0);
    badge.textContent = pend > 99 ? '99+' : String(pend);
    badge.classList.toggle('show', pend > 0);
    badge.classList.toggle('err', (s.errors || 0) > 0);
    badge.title = pend ? `${s.pending} pendente(s), ${s.errors} com erro` : '';

    root.querySelector('.lp-p-title').textContent = LABELS[state];
    root.querySelector('.lp-p-state').textContent = s.connected ? 'Conectado' : (state === 'not_configured' ? 'Não configurado' : 'Desconectado');
    root.querySelector('.lp-p-last').textContent = fmtDate(s.last_sync);
    root.querySelector('.lp-p-check').textContent = fmtDate(s.last_check);
    root.querySelector('.lp-p-pending').textContent = s.pending ?? 0;
    root.querySelector('.lp-p-errors').textContent = s.errors ?? 0;
    root.querySelector('.lp-p-conflicts').textContent = s.conflicts ?? 0;

    const err = root.querySelector('.lp-sync-err');
    let msg = '';
    if (state === 'worker_down') msg = 'O serviço de sincronização não está respondendo. Reinicie o aplicativo.';
    else if (s.queue_errors && s.queue_errors.length) msg = `${s.queue_errors[0].tabela}: ${s.queue_errors[0].last_error || 'erro'}`;
    else if (!s.connected && s.last_error) msg = s.last_error;
    if (s.conflicts) msg += (msg ? '\n' : '') + `${s.conflicts} conflito(s) resolvido(s) mantendo a versão do banco central — detalhes em Conexão MySQL.`;
    err.textContent = msg;
    err.classList.toggle('show', !!msg);
  }

  async function refresh() {
    try {
      const r = await fetch('/api/sync/status', { cache: 'no-store' });
      const s = await r.json();
      if (s.success) render(s);
    } catch {
      render({ state: 'worker_down', pending: 0, errors: 0 });
    }
  }

  function schedule() {
    clearInterval(timer);
    timer = setInterval(() => { if (!document.hidden) refresh(); }, POLL_MS);
  }

  // ── Novas janelas (target=_blank) ───────────────────────
  function handleNewWindows() {
    const tauri = window.__TAURI__ && window.__TAURI__.core;
    if (!tauri) return;
    document.addEventListener('click', e => {
      const a = e.target.closest && e.target.closest('a[target="_blank"]');
      if (!a) return;
      const url = new URL(a.getAttribute('href'), location.href);
      if (url.origin !== location.origin) return;
      e.preventDefault();
      tauri.invoke('open_window', { path: url.pathname }).catch(() => { location.href = url.href; });
    }, true);
  }

  function init() {
    ensureCss();
    root = buildIndicator();
    refresh();
    schedule();
    document.addEventListener('visibilitychange', () => { if (!document.hidden) refresh(); });
    handleNewWindows();
  }

  document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', init) : init();
})();
