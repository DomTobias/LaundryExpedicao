<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Registro de Pesagem</title>
  <link rel="stylesheet" href="/Views/pesagem/pesagem.css">
  <link href="/Views/vendor/fonts/fonts.css" rel="stylesheet" />
</head>
<body>

  <!-- ══ HEADER ══ -->
  <div class="header-card">
    <div class="header-left">
      <a href="home">
        <button class="back-btn" aria-label="Voltar">
          <img src="/Views/img/ic_back.svg" width="16" height="16" alt="Voltar" />
        </button>
      </a>
      <div class="header-title">
        <h1>Registro de Pesagem</h1>
        <p>Acompanhe e gerencie todas as pesagens realizadas.</p>
      </div>
    </div>
    <div class="header-actions">
      <a href="clientes"><button class="btn btn-outline"><img src="/Views/img/ic_calendar.svg"  width="15" height="15" alt="" /> Clientes</button></a>
      <a href="tara">    <button class="btn btn-outline"><img src="/Views/img/ic_tara.svg"       width="15" height="15" alt="" /> Tara</button></a>
      <a href="item">    <button class="btn btn-outline"><img src="/Views/img/ic_item.svg"       width="15" height="15" alt="" /> Item</button></a>
    </div>
  </div>

  <!-- ══ ACTION BAR ══ -->
  <div class="action-bar">
    <a href="AdicionarPesagem">
      <button class="btn btn-primary btn-lg">
        <img src="/Views/img/ic_plus.svg" width="16" height="16" alt="" /> Adicionar Pesagem
      </button>
    </a>
    <a href="pesoentrada">
      <button class="btn btn-entrada btn-lg">
        <img src="/Views/img/ic_scale_white.svg" width="16" height="16" alt="" /> Peso de Entrada
      </button>
    </a>
    <a href="historicopesagem">
      <button class="btn btn-ghost btn-lg">
        <img src="/Views/img/ic_clock.svg" width="16" height="16" alt="" /> Histórico
      </button>
    </a>
  </div>

  <!-- ══ STATS ══ -->
  <div class="stats-grid">
    <div class="stat-card">
      <div class="stat-icon green">
        <img src="/Views/img/ic_weight_green.svg" width="22" height="22" alt="" />
      </div>
      <div class="stat-info">
        <label>Peso Total</label>
        <div class="value" id="statTotal">— kg</div>
      </div>
    </div>
    <div class="stat-card">
      <div class="stat-icon blue">
        <img src="/Views/img/ic_doc_blue.svg" width="22" height="22" alt="" />
      </div>
      <div class="stat-info">
        <label>Total de Registros</label>
        <div class="value" id="statCount">—</div>
      </div>
    </div>
    <div class="stat-card">
      <div class="stat-icon purple">
        <img src="/Views/img/ic_clock_purple.svg" width="22" height="22" alt="" />
      </div>
      <div class="stat-info">
        <label>Média de Peso</label>
        <div class="value" id="statMedia">— kg</div>
      </div>
    </div>
  </div>

  <!-- ══ TABLE ══ -->
  <div class="table-card">
    <table>
      <thead>
        <tr>
          <th>ID</th>
          <th>Data</th>
          <th>Hora</th>
          <th>Item</th>
          <th>Cliente</th>
          <th>Kg</th>
          <th>Ações</th>
        </tr>
      </thead>
      <tbody id="tableBody">
        <tr><td colspan="7" class="td-loading">Carregando…</td></tr>
      </tbody>
    </table>
  </div>

  <!-- ══ MODAL — CONFIRMAR EXCLUSÃO ══ -->
  <div class="overlay" id="deleteOverlay">
    <div class="confirm-modal">
      <div class="confirm-icon">
        <svg width="28" height="28" fill="none" stroke="#dc2626" stroke-width="2"
             stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24">
          <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0
                   1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/>
          <line x1="12" y1="9"  x2="12"    y2="13"/>
          <line x1="12" y1="17" x2="12.01" y2="17"/>
        </svg>
      </div>
      <h3 class="confirm-title">Excluir Pesagem?</h3>
      <p class="confirm-msg">
        Esta ação não pode ser desfeita.<br>
        Deseja excluir o registro <strong id="deleteIdLabel"></strong>?
      </p>
      <div class="confirm-actions">
        <button class="btn-confirm-stay"  id="deleteCancelBtn">Cancelar</button>
        <button class="btn-confirm-leave" id="deleteConfirmBtn">
          <img src="/Views/img/ic_trash_white.svg" width="14" height="14" alt="" />
          Sim, excluir
        </button>
      </div>
    </div>
  </div>

  <script src="/Views/pesagem/pesagem.js"></script>
  <script src="/Views/auto_home.js"></script>

  <script src="/Views/desktop/desktop.js" defer></script>
</body>
</html>