<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Peso de Entrada</title>
  <link rel="stylesheet" href="/Views/pesagem/add_pesagem.css"/>
  <link href="/Views/vendor/fonts/fonts.css" rel="stylesheet" />
  <style>
    /* ajuste pontual: cursor text nos campos editáveis */
    input[type="date"],input[type="time"],#observacao{cursor:text;}
  </style>
</head>
<body>

  <div class="outer-card">
    <div class="page-header">
      <button class="back-btn" id="backBtn">
        <img src="/Views/img/ic_back.svg" width="16" height="16" alt="Voltar"/>
      </button>
      <div class="page-title-wrap">
        <h1 id="pageTitle">Peso de Entrada</h1>
        <p>Registre o peso de entrada do cliente.</p>
      </div>
      <div class="header-spacer"></div>
    </div>

    <div class="form-card">

      <!-- Cliente -->
      <div class="field-row">
        <div class="field-icon yellow">
          <img src="/Views/img/ic_user_white.svg" width="20" height="20" alt=""/>
        </div>
        <div class="field-wrap">
          <label>Cliente</label>
          <div class="pos-rel pr-input">
            <input type="text" id="clienteLabel" placeholder="Selecione o Cliente" readonly/>
            <input type="hidden" id="clienteId"/>
            <span class="arrow-icon">
              <img src="/Views/img/ic_chevron_down.svg" width="16" height="16" alt=""/>
            </span>
          </div>
        </div>
      </div>

      <!-- Peso de Entrada -->
      <div class="field-row">
        <div class="field-icon green">
          <img src="/Views/img/ic_scale_white.svg" width="20" height="20" alt=""/>
        </div>
        <div class="field-wrap">
          <label>Peso de Entrada</label>
          <div class="input-suffix">
            <input type="text" id="pesoEntrada" placeholder="Toque para digitar o peso" readonly style="padding-right:44px;"/>
            <span class="suffix">kg</span>
          </div>
        </div>
      </div>

      <!-- Data -->
      <div class="field-row">
        <div class="field-icon green">
          <img src="/Views/img/ic_calendar.svg" width="20" height="20" alt=""/>
        </div>
        <div class="field-wrap">
          <label>Data</label>
          <input type="date" id="dataEntrada"/>
        </div>
      </div>

      <!-- Hora -->
      <div class="field-row">
        <div class="field-icon yellow">
          <img src="/Views/img/ic_clock.svg" width="20" height="20" alt=""/>
        </div>
        <div class="field-wrap">
          <label>Hora</label>
          <input type="time" id="horaEntrada" step="60"/>
        </div>
      </div>

      <!-- Observação -->
      <div class="field-row">
        <div class="field-icon" style="background:#6b7280;">
          <img src="/Views/img/ic_doc_white.svg" width="20" height="20" alt=""/>
        </div>
        <div class="field-wrap">
          <label>Observação <span style="font-weight:400;color:#9ca3af;">(opcional)</span></label>
          <input type="text" id="observacao" placeholder="Ex: Carga da manhã"/>
        </div>
      </div>

      <!-- Botões -->
      <div class="form-actions">
        <button class="btn btn-save" id="btnSalvar">
          <img src="/Views/img/ic_send.svg" width="15" height="15" alt=""/>
          Salvar
        </button>
        <button class="btn btn-cancel" id="btnCancelar">
          <img src="/Views/img/ic_close_white.svg" width="15" height="15" alt=""/>
          Cancelar
        </button>
      </div>
    </div>
  </div>

  <!-- PICKER OVERLAY -->
  <div class="overlay" id="pickerOverlay">
    <div class="picker-modal">
      <div class="picker-top">
        <div class="picker-search-box">
          <img src="/Views/img/ic_search.svg" width="17" height="17" alt=""/>
          <input type="text" id="pickerSearch" placeholder="Buscar cliente..."/>
        </div>
        <button class="btn-picker-close" id="pickerClose">
          <img src="/Views/img/ic_close_white.svg" width="18" height="18" alt="Fechar"/>
        </button>
      </div>
      <div class="picker-grid" id="pickerGrid"></div>
    </div>
  </div>

  <!-- NUMPAD OVERLAY -->
  <div class="overlay" id="numpadOverlay">
    <div class="numpad-modal">
      <div class="np-header">
        <h3>Peso de Entrada</h3>
        <button class="np-close-btn" id="numpadClose">
          <img src="/Views/img/ic_close_red.svg" width="15" height="15" alt="Fechar"/>
        </button>
      </div>
      <div class="np-display">
        <span class="np-val" id="npVal">0</span>
        <span class="np-unit">kg</span>
      </div>
      <div class="np-grid">
        <button class="nk" data-k="7">7</button><button class="nk" data-k="8">8</button><button class="nk" data-k="9">9</button>
        <button class="nk" data-k="4">4</button><button class="nk" data-k="5">5</button><button class="nk" data-k="6">6</button>
        <button class="nk" data-k="1">1</button><button class="nk" data-k="2">2</button><button class="nk" data-k="3">3</button>
        <button class="nk nk-c" data-k="C">C</button>
        <button class="nk" data-k="0">0</button>
        <button class="nk" data-k=".">.</button>
        <button class="nk" data-k="back" style="grid-column:span 3;">
          <img src="/Views/img/ic_backspace.svg" width="20" height="20" alt="Apagar"/>
        </button>
        <button class="nk nk-ok" id="numpadOk">OK</button>
      </div>
    </div>
  </div>

  <!-- CONFIRM CANCEL -->
  <div class="overlay" id="confirmOverlay">
    <div class="confirm-modal">
      <div class="confirm-icon">
        <svg width="28" height="28" fill="none" stroke="#dc2626" stroke-width="2"
             stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24">
          <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/>
          <line x1="12" y1="9" x2="12" y2="13"/>
          <line x1="12" y1="17" x2="12.01" y2="17"/>
        </svg>
      </div>
      <h3 class="confirm-title">Cancelar registro?</h3>
      <p class="confirm-msg">Os dados preenchidos serão perdidos.<br>Tem certeza?</p>
      <div class="confirm-actions">
        <button class="btn-confirm-stay" id="confirmStay">Continuar editando</button>
        <button class="btn-confirm-leave" id="confirmLeave">
          <img src="/Views/img/ic_close_white.svg" width="14" height="14" alt=""/>
          Sim, cancelar
        </button>
      </div>
    </div>
  </div>

  <script src="/Views/peso_entrada/add_peso_entrada.js"></script>
  <script src="/Views/desktop/desktop.js" defer></script>
</body>
</html>
