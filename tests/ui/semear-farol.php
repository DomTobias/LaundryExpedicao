<?php
/**
 * Monta uma pasta de dados TEMPORÁRIA com rotas de exemplo em volta do horário atual, para tests/ui/farol.mjs.
 * Nunca usa os dados do usuário: exige uma pasta nova.   php tests/ui/semear-farol.php <pasta nova>
 * Com "som" no fim: só a ROTA 99, a 3 minutos do limite, para ouvir a sirene e a voz (primeiro "faltam", depois "ultrapassado").
 */
$dir = $argv[1] ?? '';
if ($dir === '' || is_dir($dir)) { fwrite(STDERR, "Informe uma pasta que ainda não existe.\n"); exit(1); }
mkdir($dir, 0700, true);
putenv("LE_DATA_DIR=$dir");
require __DIR__ . '/../../Config/database.php';
require __DIR__ . '/../../Services/Sync/SyncState.php';
AppConfig::bootTimezone();
AppConfig::update(['mysql' => ['enabled' => true, 'host' => '127.0.0.1', 'port' => 1, 'user' => 'teste', 'database' => 'laundry_test'], 'expedicao' => ['operador_id' => 1, 'computador_nome' => 'Teste']]);
$db = Database::getConnection();
mt_srand(5);
$agora = time(); $hoje = date('Y-m-d', $agora); $dia = fn(int $n) => date('Y-m-d', strtotime("$hoje $n day"));
$db->exec("INSERT INTO planta (id, codigo, nome, ativo, agenda_inicio, minutos_alerta, fim_expediente) VALUES (1,'196','Planta 196',1,'{$dia(-45)}',60,'23:59:00')");
foreach (['JOÃO', 'MARIA', 'ANDRÉ'] as $i => $n) $db->prepare('INSERT INTO operador VALUES (?,?)')->execute([$i + 1, $n]);
// rota => minutos até o limite (negativo = já passou), clientes, quantos expedidos
$rotas = [['05', '', -10, ['HMC', 'SÃO BENEDITO', 'HOSPITAL REGIONAL'], 0], ['1961011', 'CL CBA T1', -240, ['CL. OLHARES', 'CL. SORRISO', 'CL. DERMA', 'CL. VISÃO', 'CL. AURORA'], 5],
          ['1961022', 'HP CENTRO T1', 45, ['HOSPITAL E MATERNIDADE SANTA CASA DE MISERICÓRDIA DE CUIABÁ - UNIDADE II', 'HEMOCENTRO', 'HP. FEMINA', 'HP. SÃO MATEUS'], 1],
          ['1961033', 'HP BRF T1', -120, ['HP. BRF', 'CL. BRF NORTE', 'UPA BRF'], 2]];
foreach (['HP VGM N1', 'CL NORTE T2', 'HP CPA T1', 'CL COXIPÓ T1', 'HP PORTO T2', 'CL TIJUCAL T2', 'HP OESTE T1', 'CL SUL T1'] as $i => $n)
    $rotas[] = ['19620' . sprintf('%02d', $i), $n, 90 + $i * 35, array_map(fn($k) => "CLIENTE $n $k", range(1, 4)), $i === 0 ? 1 : 0];
$som = ($argv[2] ?? '') === 'som';
if ($som) $rotas = [['99', 'TESTE DE SOM', 3, ['CLIENTE TESTE UM', 'CLIENTE TESTE DOIS', 'CLIENTE TESTE TRÊS'], 0]];
if ($som) $db->exec("UPDATE planta SET minutos_alerta = 3, agenda_inicio = '$hoje'");   // avisa assim que abrir e de novo quando atrasar
$rp = $db->prepare('INSERT INTO rota_programada (id, planta_id, contrato, id_cliente, cliente_nome, rota_codigo, rota_nome, dia_semana, horario_rota, janela_de, janela_ate, sequencia) VALUES (?,1,?,?,?,?,?,?,?,?,?,?)');
$fa = $db->prepare('INSERT INTO farol_agenda (data, programacao_id, planta_id, id_cliente, contrato, cliente_nome, rota_codigo, rota_nome, sequencia, saida_em, limite_em, expedicao_id, data_hora, peso_kg, id_operador) VALUES (?,?,1,?,?,?,?,?,?,?,?,?,?,?,?)');
$si = $db->prepare('INSERT INTO situacao_dia (data_agenda, programacao_id, expedicao_id, data_hora, peso_kg, id_operador) VALUES (?,?,?,?,?,?)');
$db->exec('BEGIN');
$cli = 0;
foreach ($rotas as [$cod, $nome, $min, $clientes, $feitos]) foreach ($clientes as $k => $c) {
    $cli++; $lim = $agora + $min * 60;
    for ($d = 1; $d <= 7; $d++) $rp->execute([$d * 1000 + $cli, "K$cli", $cli, $c, $cod, $nome, $d, date('H:i:00', $lim - 9000), date('H:i:00', $lim - 7200), date('H:i:00', $lim), $k + 1]);
    if ($k < $feitos) $si->execute([$hoje, (int) date('N') * 1000 + $cli, $cli, date('Y-m-d H:i:s', min($agora - 600, $lim - 1500 + ($k === 1 ? 2400 : 0))), 40 + $k * 12.5, $k % 3 + 1]);
    for ($n = 1; $n <= ($som ? 0 : 45); $n++) {
        $data = $dia(-$n); $l = strtotime($data . date(' H:i:00', $lim)); $x = mt_rand(1, 100); $ex = $x <= 96;
        $pid = (int) date('N', strtotime($data)) * 1000 + $cli;
        $fa->execute([$data, $pid, $cli, "K$cli", $c, $cod, $nome, $k + 1, date('Y-m-d H:i:s', $l - 9000), date('Y-m-d H:i:s', $l), $ex ? $n * 100 + $cli : null,
                      $ex ? date('Y-m-d H:i:s', $l + ($x <= 86 ? -1800 : 1500)) : null, $ex ? mt_rand(2000, 20000) / 100 : null, $ex ? mt_rand(1, 3) : null]);
        if ($n === 1 && $ex) $si->execute([$data, $pid, $n * 100 + $cli, date('Y-m-d H:i:s', $l - 1800), 50, 1]);
    }
}
$db->exec('COMMIT');
(new SyncState($db))->setMany(['last_pull_at' => date('Y-m-d H:i:s'), 'farol_historico_em' => date('Y-m-d H:i:s'), 'farol_erro' => '', 'rotas_atualizadas_em' => date('Y-m-d H:i:s')]);
echo "$cli clientes por dia em $dir\n";
