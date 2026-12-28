<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Adicionar Secagem</title>
  <link rel="stylesheet" href="/Views/secagem/add_secagem.css">
  <link href="/Views/vendor/fonts/fonts.css" rel="stylesheet" />
  <style>

  </style>
</head>
<body>

  <div class="outer-card">
    <div class="page-header">
      <button class="back-btn" id="backBtn">
        <img src="/Views/img/ic_back.svg" width="16" height="16" alt="Voltar" />
      </button>
      <div class="page-title-wrap">
        <h1 id="pageTitle">Adicionar Secagem</h1>
        <p>Preencha os detalhes da secagem abaixo.</p>
      </div>
      <div class="header-spacer"></div>
    </div>

    <div class="form-card">

      <!-- Secadora -->
      <div class="field-row">
        <div class="field-icon green">
          <img src="/Views/img/ic_scale_white.svg" width="20" height="20" alt="" />
        </div>
        <div class="field-wrap">
          <label>Secadora</label>
          <div class="pos-rel pr-input">
            <input type="text" id="secadora" placeholder="Digite o número da secadora" readonly />
            <span class="arrow-icon"><img src="/Views/img/ic_chevron_down.svg" width="16" height="16" alt="" /></span>
          </div>
        </div>
      </div>

      <!-- Processo -->
      <div class="field-row">
        <div class="field-icon green">
          <img src="/Views/img/ic_process_white.svg" width="20" height="20" alt="" />
        </div>
        <div class="field-wrap">
          <label>Processo</label>
          <div class="pos-rel pr-input">
            <input type="text" id="processoLabel" placeholder="Selecione o Processo" readonly />
            <input type="hidden" id="processoId" />
            <span class="arrow-icon"><img src="/Views/img/ic_chevron_down.svg" width="16" height="16" alt="" /></span>
          </div>
        </div>
      </div>

      <!-- Operador -->
      <div class="field-row">
        <div class="field-icon yellow">
          <img src="/Views/img/ic_user_white.svg" width="20" height="20" alt="" />
        </div>
        <div class="field-wrap">
          <label>Operador</label>
          <div class="pos-rel pr-input">
            <input type="text" id="operadorLabel" placeholder="Selecione o Operador" readonly />
            <input type="hidden" id="operadorId" />
            <span class="arrow-icon"><img src="/Views/img/ic_chevron_down.svg" width="16" height="16" alt="" /></span>
          </div>
        </div>
      </div>

      <!-- Botões -->
      <div class="form-actions">
        <button class="btn btn-save" id="btnSalvar">
          <img src="/Views/img/ic_send.svg" width="15" height="15" alt="" /> Salvar
        </button>
        <button class="btn btn-cancel" id="btnCancelar">
          <img src="/Views/img/ic_close_white.svg" width="15" height="15" alt="" /> Cancelar
        </button>
      </div>
    </div>
  </div>

  <!-- ══ PICKER OVERLAY ══ -->
  <div class="overlay" id="pickerOverlay">
    <div class="picker-modal">
      <div class="picker-top">
        <div class="picker-search-box">
          <img src="/Views/img/ic_search.svg" width="17" height="17" alt="" />
          <input type="text" id="pickerSearch" placeholder="Buscar..." />
        </div>
        <button class="btn-picker-close" id="pickerClose">
          <img src="/Views/img/ic_close_white.svg" width="18" height="18" alt="Fechar" />
        </button>
      </div>
      <div class="picker-grid" id="pickerGrid"></div>
    </div>
  </div>

  <!-- ══ NUMPAD OVERLAY (secadora) ══ -->
  <div class="overlay" id="numpadOverlay">
    <div class="numpad-modal">
      <div class="np-header">
        <h3>Número da Secadora</h3>
        <button class="np-close-btn" id="numpadClose">
          <img src="/Views/img/ic_close_red.svg" width="15" height="15" alt="Fechar" />
        </button>
      </div>
      <div class="np-display">
        <span class="np-val" id="npVal">0</span>
      </div>
      <div class="np-grid">
        <button class="nk" data-k="7">7</button>
        <button class="nk" data-k="8">8</button>
        <button class="nk" data-k="9">9</button>
        <button class="nk" data-k="4">4</button>
        <button class="nk" data-k="5">5</button>
        <button class="nk" data-k="6">6</button>
        <button class="nk" data-k="1">1</button>
        <button class="nk" data-k="2">2</button>
        <button class="nk" data-k="3">3</button>
        <button class="nk nk-c" data-k="C">C</button>
        <button class="nk" data-k="0">0</button>
        <button class="nk" data-k="back" style="grid-column:span 1;">
          <img src="/Views/img/ic_backspace.svg" width="20" height="20" alt="Apagar" />
        </button>
        <button class="nk nk-ok" id="numpadOk">OK</button>
      </div>
    </div>
  </div>

  <!-- ══ MODAL CANCELAR ══ -->
  <div class="overlay" id="confirmOverlay">
    <div class="confirm-modal">
      <div class="confirm-icon">
        <svg width="28" height="28" fill="none" stroke="#dc2626" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24">
          <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/>
          <line x1="12" y1="9"  x2="12"    y2="13"/>
          <line x1="12" y1="17" x2="12.01" y2="17"/>
        </svg>
      </div>
      <h3 class="confirm-title">Cancelar Secagem?</h3>
      <p class="confirm-msg">Todos os dados preenchidos serão perdidos.<br>Tem certeza que deseja cancelar?</p>
      <div class="confirm-actions">
        <button class="btn-confirm-stay"  id="confirmStay">Continuar editando</button>
        <button class="btn-confirm-leave" id="confirmLeave">
          <img src="/Views/img/ic_close_white.svg" width="14" height="14" alt="" /> Sim, cancelar
        </button>
      </div>
    </div>
  </div>

  <script src="/Views/secagem/add_secagem.js"></script>
  <script src="/Views/desktop/desktop.js" defer></script>
</body>
</html>