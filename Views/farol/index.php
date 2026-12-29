<?php
// Farol da Expedição — painel do dia, alertas e histórico (dados: /api/farol/*, só SQLite local).
$v = fn(string $f) => htmlspecialchars((string) (@filemtime(__DIR__ . '/' . $f) ?: 0));
$ic = fn(string $d, string $w = '2') => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="' . $w . '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
?><!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <link rel="icon" href="/Views/img/logo.png"/>
  <title>Farol da Expedição</title>
  <link href="/Views/vendor/fonts/fonts.css" rel="stylesheet"/>
  <link href="/Views/farol/farol.css?v=<?= $v('farol.css') ?>" rel="stylesheet"/>
</head>
<body>
<div class="shell">

  <header class="header">
    <div class="header-left">
      <img class="logo" src="/Views/img/logo.png" alt=""/>
      <span class="logo-dot" aria-hidden="true"></span>
      <h1 class="header-brand">Farol da Expedição</h1>
      <nav class="abas sem-tv" aria-label="Farol">
        <button type="button" class="aba ativa" data-aba="dia">Hoje</button>
        <button type="button" class="aba" data-aba="hist">Histórico</button>
      </nav>
    </div>
    <div class="datetime"><div class="dp" id="relData">—</div><div class="tp" id="relHora">--:--:--</div></div>
    <div class="header-right">
      <div class="som">
        <button type="button" class="ctrl-btn" id="btnSom" aria-haspopup="menu" aria-expanded="false">
          <?= $ic('<path d="M11 5 6 9H2v6h4l5 4z"/><path class="ondas" d="M15.5 8.5a5 5 0 0 1 0 7M18.5 5.5a9 9 0 0 1 0 13"/><path class="mudo" d="m22 9-6 6M16 9l6 6"/>') ?><span id="somTexto">Som</span>
        </button>
        <div class="menu" id="somMenu" role="menu" hidden>
          <strong>Silenciar os avisos</strong>
          <button type="button" role="menuitem" data-min="15">Por 15 minutos</button>
          <button type="button" role="menuitem" data-min="30">Por 30 minutos</button>
          <button type="button" role="menuitem" data-min="60">Por 1 hora</button>
          <button type="button" role="menuitem" data-min="0" id="somVoltar">Ligar de novo agora</button>
          <a role="menuitem" href="/configuracoes#avisos">Configurar os avisos</a>
        </div>
      </div>
      <button type="button" class="ctrl-btn" id="btnTv" aria-pressed="false"><?= $ic('<rect x="2" y="4" width="20" height="13" rx="2"/><path d="M8 21h8M12 17v4"/>') ?><span id="tvTexto">Modo TV</span></button>
      <a class="ctrl-btn principal" href="/home"><?= $ic('<path d="M15 18l-6-6 6-6"/>', '2.5') ?><span>Pesagem</span></a>
    </div>
  </header>

  <div class="faixa" id="faixa" role="alert" hidden>
    <span class="faixa-ic"><?= $ic('<path d="M7 18v-5a5 5 0 0 1 10 0v5"/><path d="M5 21h14v-3H5z"/><path d="M12 2v2M4.2 5.2l1.4 1.4M19.8 5.2l-1.4 1.4"/>') ?></span>
    <span class="faixa-txt" id="faixaTexto"></span>
    <button type="button" id="btnParar">Parar som</button>
  </div>
  <button type="button" class="faixa toque" id="faixaToque" hidden>Toque aqui para ligar o som dos avisos</button>

  <!-- ═════════ HOJE ═════════ -->
  <main class="aba-corpo" id="aba-dia">
    <div class="barra sem-tv">
      <button type="button" class="ctrl-btn so-icone" id="diaAnt" aria-label="Dia anterior"><?= $ic('<path d="M15 18l-6-6 6-6"/>', '2.5') ?></button>
      <input type="date" class="ctrl" id="dData" aria-label="Data"/>
      <button type="button" class="ctrl-btn so-icone" id="diaProx" aria-label="Próximo dia"><?= $ic('<path d="M9 18l6-6-6-6"/>', '2.5') ?></button>
      <button type="button" class="ctrl-btn" id="diaHoje">Hoje</button>
      <select class="ctrl" id="dPlanta" aria-label="Planta"></select>
      <input type="search" class="ctrl cresce" id="dBusca" placeholder="Buscar cliente, contrato ou rota" aria-label="Buscar"/>
      <button type="button" class="ctrl-btn" id="dExportar"><?= $ic('<path d="M12 3v12M7 10l5 5 5-5M5 21h14"/>') ?>Excel</button>
    </div>
    <div class="aviso" id="dAviso" hidden></div>

    <section class="cards" aria-label="Indicadores do dia">
      <div class="card accent-blue"><div class="card-label">Programados</div><div class="card-val" id="kProg">—</div><div class="card-sub" id="kProgSub">&nbsp;</div></div>
      <div class="card accent-green"><div class="card-label">Expedidos</div><div class="card-val" id="kExp">—</div><div class="card-sub" id="kExpSub">&nbsp;</div></div>
      <div class="card accent-amber"><div class="card-label">Pendentes</div><div class="card-val" id="kPend">—</div><div class="card-sub" id="kPendSub">&nbsp;</div></div>
      <div class="card accent-red" id="cAtr"><div class="card-label">Atrasados</div><div class="card-val" id="kAtr">—</div><div class="card-sub" id="kAtrSub">&nbsp;</div></div>
      <div class="card accent-teal"><div class="card-label">Concluído</div><div class="card-val" id="kPct">—</div><div class="medidor"><i id="kPctBarra"></i></div></div>
    </section>

    <div class="dia-grade">
      <section class="painel">
        <div class="painel-topo">
          <h2>Programação do dia</h2>
          <div class="filtros sem-tv" role="group" aria-label="Filtrar por situação">
            <button type="button" class="filtro ativo" data-f="">Todos <b id="nTodos"></b></button>
            <button type="button" class="filtro" data-f="atrasado">Atrasados <b id="nAtrasado"></b></button>
            <button type="button" class="filtro" data-f="proximo">Próximos <b id="nProximo"></b></button>
            <button type="button" class="filtro" data-f="pendente">Pendentes <b id="nPendente"></b></button>
            <button type="button" class="filtro" data-f="expedido">Expedidos <b id="nExpedido"></b></button>
          </div>
        </div>
        <div class="tabela-rola" tabindex="0" aria-label="Programação do dia">
          <table class="tabela">
            <thead><tr><th>Situação</th><th>Cliente</th><th>Rota</th><th class="num col-seq">Seq.</th><th class="col-saida">Saída</th><th>Janela</th><th>Expedido</th><th class="num">Peso (kg)</th><th class="col-op">Operador</th></tr></thead>
            <tbody id="dLinhas"><tr><td colspan="9" class="vazio">Carregando…</td></tr></tbody>
          </table>
        </div>
      </section>
      <aside class="painel alertas">
        <div class="painel-topo"><h2>Alertas do dia</h2><span class="hint" id="aResumo"></span></div>
        <ul id="aLista"></ul>
      </aside>
    </div>
  </main>

  <!-- ═════════ HISTÓRICO ═════════ -->
  <main class="aba-corpo rola" id="aba-hist" hidden>
    <div class="barra">
      <div class="filtros" role="group" aria-label="Período">
        <button type="button" class="filtro ativo" data-p="mes">Este mês</button>
        <button type="button" class="filtro" data-p="mes_ant">Mês anterior</button>
        <button type="button" class="filtro" data-p="30d">30 dias</button>
      </div>
      <label class="ctrl-rot">De <input type="date" class="ctrl" id="hDe"/></label>
      <label class="ctrl-rot">até <input type="date" class="ctrl" id="hAte"/></label>
      <select class="ctrl" id="hPlanta" aria-label="Planta"></select>
      <select class="ctrl cresce" id="hCliente" aria-label="Cliente"></select>
      <select class="ctrl cresce" id="hRota" aria-label="Rota"></select>
      <select class="ctrl" id="hStatus" aria-label="Situação">
        <option value="">Todas as situações</option><option value="no_prazo">Expedido no prazo</option><option value="com_atraso">Expedido com atraso</option>
        <option value="atrasado">Atrasado (sem expedição)</option><option value="pendente">Pendente</option><option value="expedido">Todos os expedidos</option>
      </select>
    </div>
    <div class="aviso" id="hAviso" hidden></div>
    <section class="cards" aria-label="Indicadores do período">
      <div class="card accent-blue"><div class="card-label">Programados</div><div class="card-val" id="hProg">—</div><div class="card-sub">clientes por dia</div></div>
      <div class="card accent-green"><div class="card-label">Expedidos no prazo</div><div class="card-val" id="hPrazo">—</div><div class="card-sub" id="hKg">&nbsp;</div></div>
      <div class="card accent-amber"><div class="card-label">Com atraso</div><div class="card-val" id="hTarde">—</div><div class="card-sub">expedidos depois do limite</div></div>
      <div class="card accent-red"><div class="card-label">Não expedidos</div><div class="card-val" id="hNao">—</div><div class="card-sub">limite passou sem registro</div></div>
      <div class="card accent-teal"><div class="card-label">Pontualidade</div><div class="card-val" id="hPont">—</div><div class="medidor"><i id="hPontBarra"></i></div></div>
    </section>
    <div class="hist-grade">
      <section class="painel"><div class="painel-topo"><h2>Expedidos e atrasos por dia</h2><div class="legend"><span><i class="ldot verde"></i>Expedidos</span><span><i class="ldot vermelho"></i>Atrasos</span></div></div><div class="grafico"><canvas id="gDia" role="img" aria-label="Expedidos e atrasos por dia"></canvas></div></section>
      <section class="painel"><div class="painel-topo"><h2>Pontualidade por dia (%)</h2></div><div class="grafico"><canvas id="gPont" role="img" aria-label="Pontualidade por dia"></canvas></div></section>
      <section class="painel"><div class="painel-topo"><h2>Pontualidade por cliente</h2><span class="hint">menor primeiro</span></div><div class="tabela-rola baixa"><table class="tabela"><thead><tr><th>Cliente</th><th class="num">Prog.</th><th class="num">No prazo</th><th class="num">Atrasos</th><th class="num">Pontual.</th></tr></thead><tbody id="tCli"></tbody></table></div></section>
      <section class="painel"><div class="painel-topo"><h2>Expedições por rota</h2></div><div class="tabela-rola baixa"><table class="tabela"><thead><tr><th>Rota</th><th class="num">Prog.</th><th class="num">Expedidos</th><th class="num">Kg</th><th class="num">Pontual.</th></tr></thead><tbody id="tRota"></tbody></table></div></section>
      <section class="painel"><div class="painel-topo"><h2>Desempenho por operador</h2></div><div class="tabela-rola baixa"><table class="tabela"><thead><tr><th>Operador</th><th class="num">Expedições</th><th class="num">Kg</th><th class="num">No prazo</th></tr></thead><tbody id="tOp"></tbody></table></div></section>
      <section class="painel larga"><div class="painel-topo"><h2>Registros</h2><span class="hint" id="hTotal"></span><button type="button" class="ctrl-btn" id="hExportar"><?= $ic('<path d="M12 3v12M7 10l5 5 5-5M5 21h14"/>') ?>Excel</button></div><div class="tabela-rola media"><table class="tabela registros"><thead><tr><th>Data</th><th>Situação</th><th>Cliente</th><th>Rota</th><th class="num">Seq.</th><th>Limite</th><th>Expedido</th><th class="num">Peso (kg)</th><th>Operador</th></tr></thead><tbody id="tReg"></tbody></table></div></section>
    </div>
  </main>

  <footer class="footer">
    <span class="sync"><i class="sync-dot" id="syncDot"></i><span id="syncTexto">Verificando…</span></span>
    <span class="sep">|</span><span class="footer-txt" id="rodapeDados">—</span>
  </footer>
</div>
<script src="/Views/vendor/js/chart.umd.js"></script>
<script src="/Views/farol/alarme.js?v=<?= $v('alarme.js') ?>"></script>
<script src="/Views/farol/farol.js?v=<?= $v('farol.js') ?>"></script>
</body>
</html>
