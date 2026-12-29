<?php
// Configurações do TI — abre segurando a engrenagem por 3 segundos na tela da expedição.
$v = fn(string $f) => @filemtime(__DIR__ . '/' . $f) ?: 0;
?><!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <link rel="icon" href="/Views/img/logo.png" />
  <title>LaundryExpedição — Configurações</title>
  <link rel="stylesheet" href="/Views/vendor/fonts/fonts.css" />
  <link rel="stylesheet" href="/Views/configuracoes/configuracoes.css?v=<?= $v('configuracoes.css') ?>" />
</head>
<body>
  <header class="topo">
    <div class="topo-esq">
      <a class="voltar" href="/home" aria-label="Voltar para a expedição"><img src="/Views/img/ic_back.svg" width="16" height="16" alt="" /></a>
      <div>
        <h1>Configurações</h1>
        <p>Somente para o TI. O operador da expedição não precisa mexer aqui.</p>
      </div>
    </div>
    <div class="topo-acoes">
      <a class="btn btn-claro" href="/farol">Farol da Expedição</a>
      <a class="btn btn-claro" href="/home">Voltar para a expedição</a>
      <button class="btn btn-escuro" id="btnSair" type="button">Sair do aplicativo</button>
    </div>
  </header>

  <main class="grade">
    <section class="cartao">
      <h2>Este computador</h2>
      <p class="sub">A planta e o operador valem para todos os lançamentos feitos aqui.</p>
      <div class="campos">
        <label class="campo largo">Nome do computador
          <input type="text" id="computador" maxlength="60" placeholder="ex.: Expedição 1" />
          <small>Aparece no LaundryControl como "Desktop: &lt;nome&gt;".</small>
        </label>
        <label class="campo">Planta
          <select id="planta"></select>
        </label>
        <label class="campo">Operador padrão
          <select id="operador"></select>
        </label>
        <label class="campo">Peso máximo sem pergunta (kg)
          <input type="number" id="pesoMax" min="1" max="50000" step="0.01" />
          <small>Acima disso a tela pergunta "Está certo?".</small>
        </label>
      </div>
      <p class="aviso" id="listasVazias" hidden></p>
      <div class="acoes"><button class="btn btn-primario" id="btnSalvarPc" type="button">Salvar</button></div>
      <div class="msg" id="msgPc"></div>
    </section>

    <section class="cartao">
      <h2>Banco central (MySQL do LaundryControl)</h2>
      <p class="sub">A senha é protegida com a criptografia do Windows (DPAPI) e nunca é exibida.</p>
      <div class="campos">
        <label class="campo largo check"><input type="checkbox" id="enabled" /> Enviar e receber dados do banco central</label>
        <label class="campo">Servidor<input type="text" id="host" placeholder="ex.: 192.168.0.10" /></label>
        <label class="campo">Porta<input type="number" id="port" min="1" max="65535" /></label>
        <label class="campo">Banco de dados<input type="text" id="database" /></label>
        <label class="campo">Usuário<input type="text" id="user" autocomplete="off" /></label>
        <label class="campo largo">Senha<input type="password" id="password" autocomplete="new-password" /><small id="pwdDica"></small></label>
      </div>
      <div class="acoes">
        <button class="btn btn-primario" id="btnSalvarDb" type="button">Salvar</button>
        <button class="btn btn-claro" id="btnTestar" type="button">Testar conexão</button>
      </div>
      <div class="msg" id="msgDb"></div>
    </section>

    <section class="cartao">
      <h2>Televisão do Farol</h2>
      <p class="sub">Com duas telas ligadas em modo Estender, a pesagem fica na principal e o Farol abre sozinho na outra. Se a TV for desligada, ele volta quando ela ligar.</p>
      <div class="acoes"><button class="btn btn-claro" id="btnTrocarTelas" type="button">Trocar as telas</button></div>
      <div class="msg" id="msgTelas"></div>
    </section>

    <section class="cartao" id="avisos">
      <h2>Avisos sonoros do Farol</h2>
      <p class="sub">Um alerta suave e a voz tocam quando uma rota está perto do limite, atrasada ou pendente no fim do expediente. Cada aviso toca uma vez.</p>
      <div class="campos">
        <label class="campo largo check"><input type="checkbox" id="avSom" /> Tocar o alerta</label>
        <label class="campo largo check"><input type="checkbox" id="avVoz" /> Falar a rota e os clientes</label>
        <label class="campo largo check"><input type="checkbox" id="avPesagem" /> Avisar também com a tela de pesagem aberta</label>
        <label class="campo"><span>Volume: <output id="avVolTxt"></output></span><input type="range" id="avVolume" min="0" max="100" step="5" /></label>
        <label class="campo"><span>Velocidade da fala: <output id="avVelTxt"></output></span><input type="range" id="avVelocidade" min="0.7" max="1.4" step="0.05" /></label>
        <label class="campo largo">Voz<select id="avVozNome"></select><small id="avVozDica"></small></label>
      </div>
      <div class="acoes">
        <button class="btn btn-primario" id="btnSalvarAv" type="button">Salvar</button>
        <button class="btn btn-claro" id="btnTesteSirene" type="button">Testar alerta</button>
        <button class="btn btn-claro" id="btnTesteVoz" type="button">Testar voz</button>
        <button class="btn btn-claro" id="btnPararTeste" type="button">Parar</button>
      </div>
      <div class="acoes">
        <button class="btn btn-claro" id="btnSilenciar" type="button">Silenciar por 1 hora</button>
      </div>
      <div class="msg" id="msgAv"></div>
    </section>

    <section class="cartao">
      <h2>Situação</h2>
      <dl class="kv" id="situacao"><dt>Carregando…</dt><dd></dd></dl>
      <div class="acoes">
        <button class="btn btn-primario" id="btnAtualizar" type="button">Atualizar rotas agora</button>
        <button class="btn btn-claro" id="btnRetry" type="button">Tentar sincronizar novamente</button>
      </div>
      <div class="msg" id="msgSit"></div>
    </section>

    <section class="cartao">
      <h2>Lançamentos com erro</h2>
      <p class="sub">Não foram aceitos pelo banco central. Depois de corrigir a causa, use "Tentar sincronizar novamente".</p>
      <ul class="lista" id="erros"></ul>
    </section>

    <section class="cartao">
      <h2>Conflitos</h2>
      <p class="sub">Outro computador ou o LaundryControl lançou o mesmo cliente antes. Vale o do banco central; o lançamento daqui fica só registrado.</p>
      <ul class="lista" id="conflitos"></ul>
      <div class="acoes"><button class="btn btn-claro" id="btnVistos" type="button">Marcar todos como vistos</button></div>
    </section>

    <section class="cartao">
      <h2>Aguardando envio</h2>
      <ul class="lista" id="pendentes"></ul>
    </section>

    <section class="cartao">
      <h2>Backups do banco local</h2>
      <p class="sub" id="bkDir"></p>
      <ul class="lista mono" id="backups"></ul>
      <div class="acoes"><button class="btn btn-claro" id="btnBackup" type="button">Criar backup agora</button></div>
      <div class="msg" id="msgBk"></div>
    </section>
  </main>

  <script src="/Views/farol/alarme.js?v=<?= $v('../farol/alarme.js') ?>"></script>
  <script src="/Views/configuracoes/configuracoes.js?v=<?= $v('configuracoes.js') ?>"></script>
</body>
</html>
