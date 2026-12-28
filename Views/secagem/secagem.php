<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Registro de Secagem</title>
  <link rel="stylesheet" href="/Views/secagem/secagem.css">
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
        <h1>Registro de Secagem</h1>
        <p>Acompanhe e gerencie todas as secagens realizadas.</p>
      </div>
    </div>
    <div class="header-actions">
      <a href="operadores"><button class="btn btn-outline"><img src="/Views/img/ic_operators.svg" width="15" height="15" alt="" /> Operadores</button></a>
      <a href="processos"> <button class="btn btn-outline"><img src="/Views/img/ic_process.svg"   width="15" height="15" alt="" /> Processos</button></a>
    </div>
  </div>

  <!-- ══ ACTION BAR ══ -->
  <div class="action-bar">
    <a href="AdicionarSecagem">
      <button class="btn btn-primary btn-lg">
        <img src="/Views/img/ic_plus.svg" width="16" height="16" alt="" /> Adicionar Secagem
      </button>
    </a>
    <a href="historicosecagem">
      <button class="btn btn-ghost btn-lg">
        <img src="/Views/img/ic_clock.svg" width="16" height="16" alt="" /> Histórico
      </button>
    </a>
    <a href="limpezafelpas">
      <button class="btn btn-felpas btn-lg">
        <img src="/Views/img/ic_drop_white.svg" width="16" height="16" alt="" /> Limpeza de Felpas
      </button>
    </a>
  </div>

  <!-- ══ TABLE ══ -->
  <div class="table-card">
    <table>
      <thead>
        <tr>
          <th>ID</th>
          <th>Data</th>
          <th>Hora</th>
          <th>Secadora</th>
          <th>Processo</th>
          <th>Operador</th>
          <th>Ações</th>
        </tr>
      </thead>
      <tbody id="tableBody">
        <tr><td colspan="7" class="td-state">Carregando...</td></tr>
      </tbody>
    </table>
  </div>


  <!-- ══ MODAL DELETE ══ -->
  <div class="overlay" id="deleteOverlay">
    <div class="confirm-modal">
      <div class="confirm-icon">
        <svg width="28" height="28" fill="none" stroke="#dc2626" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24">
          <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/>
          <line x1="12" y1="9"  x2="12"    y2="13"/>
          <line x1="12" y1="17" x2="12.01" y2="17"/>
        </svg>
      </div>
      <h3 class="confirm-title">Excluir Secagem?</h3>
      <p class="confirm-msg">Esta ação não pode ser desfeita.<br>Deseja excluir o registro <strong id="deleteIdLabel"></strong>?</p>
      <div class="confirm-actions">
        <button class="btn-confirm-stay"  id="deleteCancelBtn">Cancelar</button>
        <button class="btn-confirm-leave" id="deleteConfirmBtn">
          <img src="/Views/img/ic_trash_white.svg" width="14" height="14" alt="" /> Sim, excluir
        </button>
      </div>
    </div>
  </div>

  <style>
  .btn-felpas {
    background: linear-gradient(135deg, #7c3aed, #6d28d9);
    color: #fff;
    box-shadow: 0 2px 8px rgba(124,58,237,.30);
  }
  .btn-felpas:hover {
    background: linear-gradient(135deg, #6d28d9, #5b21b6);
    box-shadow: 0 4px 14px rgba(124,58,237,.40);
    transform: translateY(-1px);
  }
  </style>
  <script src="/Views/secagem/secagem.js"></script>
  <script src="/Views/auto_home.js"></script>

  <script src="/Views/desktop/desktop.js" defer></script>
</body>
</html>