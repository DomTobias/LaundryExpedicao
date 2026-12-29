<?php
// Dados de exemplo (?demo=…): só existem no desenvolvimento; o build remove demo.js do pacote.
$demoFile = __DIR__ . '/demo.js';
$demo = isset($_GET['demo']) && is_file($demoFile);
$v   = (string) @filemtime(__DIR__ . '/expedicao.js');
$vCss = (string) @filemtime(__DIR__ . '/expedicao.css');   // o CSS tem a própria versão: uma correção visual aparece logo após atualizar
?><!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <link rel="icon" href="/Views/img/logo.png" />
  <title>LaundryExpedição</title>
  <link href="/Views/vendor/fonts/fonts.css" rel="stylesheet"/>
  <link href="/Views/expedicao/expedicao.css?v=<?= htmlspecialchars($vCss) ?>" rel="stylesheet"/>
</head>
<body>
<main class="app">

  <!-- ═══════════ PASSO 1 — PESO ═══════════ -->
  <section class="passo ativo" id="passo1" aria-labelledby="t1">
    <header class="topo">
      <img class="logo" src="/Views/img/logo.png" alt="LaundryExpedição"/>
      <h1 class="titulo" id="t1">Qual é o peso líquido?</h1>
      <div class="topo-acoes">
      <button class="btn-farol" id="btnFarol" type="button">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 18v-5a5 5 0 0 1 10 0v5"/><path d="M5 21h14v-3H5z"/><path d="M12 2v2M4.2 5.2l1.4 1.4M19.8 5.2l-1.4 1.4"/></svg><span id="btnFarolTexto">Farol</span><span class="n" id="btnFarolN" hidden></span>
      </button>
      <button class="btn-sair" id="btnSair" type="button">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>Sair
      </button>
      </div>
    </header>
    <div class="p1-grid">
      <div class="outer-card teclado-card" id="teclado" hidden>
        <div class="np-display" aria-live="polite">
          <span class="np-val vazio" id="pesoVal">0</span>
          <span class="np-unit">kg</span>
        </div>
        <div class="np-grid">
          <button class="nk" data-k="7">7</button><button class="nk" data-k="8">8</button><button class="nk" data-k="9">9</button>
          <button class="nk" data-k="4">4</button><button class="nk" data-k="5">5</button><button class="nk" data-k="6">6</button>
          <button class="nk" data-k="1">1</button><button class="nk" data-k="2">2</button><button class="nk" data-k="3">3</button>
          <button class="nk nk-apagar" data-k="back" aria-label="Apagar">
            <img src="/Views/img/ic_backspace.svg" alt=""/>Apagar
          </button>
          <button class="nk" data-k="0">0</button>
          <button class="nk nk-virgula" data-k="," aria-label="Vírgula">,</button>
        </div>
        <button class="nk nk-ok" id="btnOk" disabled>OK</button>
      </div>

      <div class="outer-card bloqueio carregando" id="bloqueio">
        <div class="bl-icone">
          <svg viewBox="0 0 24 24" fill="none" stroke="#f59e0b" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/>
            <line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>
          </svg>
        </div>
        <strong id="bloqueioTitulo">Carregando as rotas…</strong>
        <span id="bloqueioTexto"></span>
        <small class="bl-codigo" id="bloqueioCodigo" hidden></small>
      </div>

      <aside class="recentes">
        <h2>Últimos lançamentos</h2>
        <ul id="recentes"></ul>
      </aside>
    </div>
  </section>

  <!-- ═══════════ PASSO 2 — ROTA ═══════════ -->
  <section class="passo" id="passo2" aria-labelledby="t2">
    <div class="topo">
      <div class="escolhas"><span class="chip peso" id="p2Peso"></span></div>
      <div class="meio"><div class="titulo-linha"><img class="logo" src="/Views/img/logo.png" alt="LaundryExpedição"/><h1 class="titulo" id="t2">Qual é a rota?</h1></div></div>
      <button class="btn-voltar" data-voltar="1"><img src="/Views/img/ic_back.svg" alt=""/>Voltar</button>
    </div>
    <div class="lista">
      <div class="grade" id="rotas"></div>
      <div class="setas">
        <button type="button" data-lista="rotas" data-sentido="-1" aria-label="Subir a lista" disabled><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 15 12 9 18 15"/></svg></button>
        <button type="button" data-lista="rotas" data-sentido="1" aria-label="Descer a lista" disabled><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg></button>
      </div>
    </div>
  </section>

  <!-- ═══════════ PASSO 3 — CLIENTE ═══════════ -->
  <section class="passo" id="passo3" aria-labelledby="t3">
    <div class="topo">
      <div class="escolhas"><span class="chip peso" id="p3Peso"></span></div>
      <div class="meio"><div class="titulo-linha"><img class="logo" src="/Views/img/logo.png" alt="LaundryExpedição"/><h1 class="titulo" id="t3">Qual é o cliente?</h1></div><div class="rota-linha" id="p3Rota"></div></div>
      <button class="btn-voltar" data-voltar="2"><img src="/Views/img/ic_back.svg" alt=""/>Voltar</button>
    </div>
    <div class="faixa-erro" id="faixaErro" role="alert" hidden>Não salvou. Toque de novo.</div>
    <div class="lista">
      <div class="grade" id="clientes"></div>
      <div class="setas">
        <button type="button" data-lista="clientes" data-sentido="-1" aria-label="Subir a lista" disabled><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 15 12 9 18 15"/></svg></button>
        <button type="button" data-lista="clientes" data-sentido="1" aria-label="Descer a lista" disabled><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg></button>
      </div>
    </div>
    <p class="rodape-dica">Não achou o cliente? Volte e veja outra rota, ou chame o líder.</p>
  </section>

  <!-- ═══════════ PASSO 4 — SALVO ═══════════ -->
  <section class="passo" id="passo4" aria-live="assertive">
    <img class="logo" src="/Views/img/logo.png" alt="LaundryExpedição"/>
    <div class="salvo-cartao">
      <div class="salvo-topo">
        <div class="salvo-ic">
          <svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
        </div>
        <div class="salvo-titulo">Salvo!</div>
      </div>
      <div class="salvo-peso" id="p4Peso"></div>
      <div class="salvo-cliente" id="p4Cliente"></div>
      <div class="salvo-rota" id="p4Rota"></div>
      <div class="salvo-acoes">
        <button class="btn-proximo" id="btnProximo">Próximo peso</button>
        <button class="btn-desfazer" id="btnDesfazerSalvo">Desfazer</button>
      </div>
      <div class="salvo-barra"><i id="p4Barra"></i></div>
    </div>
  </section>

  <div class="status" id="status" data-estado="" aria-live="polite" hidden><span class="dot"></span><span id="statusTexto"></span></div>

  <button class="engrenagem" id="engrenagem" aria-label="Configurações (segure 3 segundos)">
    <svg class="anel" viewBox="0 0 60 60"><circle cx="30" cy="30" r="26"/></svg>
    <svg class="eng" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
      <circle cx="12" cy="12" r="3"/>
      <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>
    </svg>
  </button>

  <div class="contagem" id="contagem" hidden></div>
</main>

<!-- Modal único (pergunta, aviso ou confirmação) -->
<div class="overlay" id="modal" role="dialog" aria-modal="true" aria-labelledby="modalTitulo">
  <div class="confirm-modal">
    <div class="confirm-icon" id="modalIcone"></div>
    <h3 class="confirm-title" id="modalTitulo"></h3>
    <p class="confirm-msg" id="modalTexto"></p>
    <div class="confirm-actions" id="modalAcoes"></div>
  </div>
</div>

<?php if ($demo): ?><script src="/Views/expedicao/demo.js?v=<?= htmlspecialchars($v) ?>"></script><?php endif; ?>
<script src="/Views/farol/alarme.js?v=<?= htmlspecialchars((string) @filemtime(__DIR__ . '/../farol/alarme.js')) ?>"></script>
<script src="/Views/expedicao/expedicao.js?v=<?= htmlspecialchars($v) ?>"></script>
</body>
</html>
