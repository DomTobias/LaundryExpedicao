<?php
/**
 * ExpedicaoTest — lançamento local, envio e recebimento contra um MySQL DE TESTE.
 *
 * Nunca usa o banco de produção: o nome do banco precisa conter "test", senão o teste nem começa.
 * O banco de teste é criado com sql/expedicao.sql do LaundryControl (+ cliente e operador mínimos).
 *
 *   set LE_TEST_MYSQL=127.0.0.1:3407/laundry_test     (servidor:porta/banco)
 *   set LE_TEST_MYSQL_USER=le_test                     (usuário com as permissões do README)
 *   set LE_TEST_MYSQL_PASS=...
 *   set LE_TEST_MYSQL_ADMIN=root                       (só para preparar os dados de teste)
 *   set LE_TEST_MYSQL_ADMIN_PASS=
 *   php tests\ExpedicaoTest.php
 */
putenv('LE_TZ=America/Cuiaba');   // o fuso real da operação (vira o dia às 20:00 UTC)
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../Services/Expedicao/Lancamentos.php';
require_once __DIR__ . '/../Services/Sync/ExpedicaoSync.php';

// ── Banco de teste ────────────────────────────────────────────────
$alvo = (string) getenv('LE_TEST_MYSQL');
if (!preg_match('#^([^:/]+):(\d+)/(\w+)$#', $alvo, $m)) {
    echo "LE_TEST_MYSQL não definido (servidor:porta/banco). Sincronização NÃO testada.\n";
    exit(2);
}
[, $host, $port, $dbName] = $m;
if (!str_contains(strtolower($dbName), 'test')) {
    echo "Recusado: o banco \"$dbName\" não tem \"test\" no nome. Nunca use o banco de produção.\n";
    exit(2);
}
$mysqlCfg = ['enabled' => true, 'host' => $host, 'port' => (int) $port, 'database' => $dbName,
             'user' => (string) getenv('LE_TEST_MYSQL_USER'), 'password' => (string) getenv('LE_TEST_MYSQL_PASS'),
             'connect_timeout' => 3, 'read_timeout' => 10];
$admin = CentralDb::connect(array_merge($mysqlCfg, ['user' => (string) getenv('LE_TEST_MYSQL_ADMIN')]), (string) getenv('LE_TEST_MYSQL_ADMIN_PASS'));
$my = fn() => CentralDb::connect($mysqlCfg, $mysqlCfg['password']);

AppConfig::update(['mysql' => $mysqlCfg, 'expedicao' => ['planta_id' => null, 'operador_id' => 1, 'computador_nome' => 'Expedição 1', 'peso_max_pergunta' => 2000]]);

// ── Dados de exemplo no central ───────────────────────────────────
function limparCentral(PDO $a): void
{
    $a->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach (['exp_auditoria', 'exp_alerta', 'exp_expedicao', 'exp_agenda', 'exp_rota_programacao', 'exp_importacao', 'planta', 'operador', 'cliente'] as $t) $a->exec("DELETE FROM $t");
    $a->exec('DROP TABLE IF EXISTS lp_sync_applied_ops');
    $a->exec('SET FOREIGN_KEY_CHECKS = 1');
}
function semear(PDO $a): void
{
    $a->exec("INSERT INTO planta (id, codigo, nome, agenda_inicio, ativo) VALUES (1, 'CBA', 'Cuiabá', '2026-01-01', 1)");
    $a->exec("INSERT INTO operador (id, nome) VALUES (1, 'JOÃO'), (2, 'MARIA')");
    $a->exec("INSERT INTO cliente (id, nome, contrato_id) VALUES (10, 'SANTA CASA', 'C10'), (11, 'HEMOCENTRO', 'C11'), (12, 'HP. FEMINA', 'C12'),
                                                              (20, 'HP. VÁRZEA GRANDE', 'C20'), (21, 'PRONTO-SOCORRO VG', 'C21')");
    $id = 1;
    $ins = $a->prepare('INSERT INTO exp_rota_programacao (id, planta_id, contrato, id_cliente, cliente_nome, rota_codigo, rota_nome, dia_semana,
                                                         horario_rota, janela_de, janela_ate, sequencia, ativo, hash_linha)
                        VALUES (?, 1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)');
    for ($d = 1; $d <= 7; $d++) {
        foreach ([[10, 'SANTA CASA (planilha)', '1961011', 'CL CBA T1', '07:30:00', '07:30:00', '10:00:00', 1],
                  [11, 'HEMOCENTRO', '1961011', 'CL CBA T1', '07:30:00', '07:30:00', '10:00:00', 2],
                  [12, 'HP. FEMINA', '1961011', 'CL CBA T1', '07:30:00', '07:30:00', '10:00:00', null],
                  [20, 'HP. VÁRZEA GRANDE', '1961055', 'HP VGM N1', '23:00:00', '23:00:00', '01:00:00', 1],
                  [21, 'PRONTO-SOCORRO VG', '1961055', 'HP VGM N1', '23:00:00', '23:00:00', '01:00:00', 2]] as [$cli, $nome, $rc, $rn, $hr, $de, $ate, $seq]) {
            $ins->execute([$id++, "C$cli", $cli, $nome, $rc, $rn, $d, $hr, $de, $ate, $seq, md5("$cli$rc$d")]);
        }
    }
}
function resetCentral(PDO $a): void { limparCentral($a); semear($a); }

/** Um "computador": banco local novo, com a cópia do central já recebida. */
function computador(callable $my, int $agora, string $nome = 'Expedição 1'): PDO
{
    AppConfig::update(['expedicao' => ['computador_nome' => $nome]]);
    $db = freshDb('pc');
    $central = $my();
    CentralDb::ensureSchema($central);   // como o worker faz ao conectar
    (new ExpedicaoSync($db, $central, $agora))->pull();
    return $db;
}
/** Simula o fim do prazo do Desfazer (a fila só libera o envio depois de 60 s). */
function vencerPrazo(PDO $db): void
{
    $db->exec("UPDATE sync_queue SET next_attempt_at = strftime('%Y-%m-%d %H:%M:%f','now','-1 second'),
                                     created_at = strftime('%Y-%m-%d %H:%M:%f','now','-61 seconds') WHERE status = 'pending'");
}
function rota(array $estado, string $codigo, ?string $data = null): ?array
{
    foreach ($estado['rotas'] as $r) if ($r['codigo'] === $codigo && ($data === null || $r['data_agenda'] === $data)) return $r;
    return null;
}
function cliente(array $rota, string $nome): ?array
{
    foreach ($rota['clientes'] as $c) if ($c['nome'] === $nome) return $c;
    return null;
}
function q(PDO $db, string $sql, array $p = []): array { $st = $db->prepare($sql); $st->execute($p); return $st->fetchAll(PDO::FETCH_ASSOC); }
function v(PDO $db, string $sql, array $p = []): mixed { $st = $db->prepare($sql); $st->execute($p); return $st->fetchColumn(); }

// Datas: um dia passado fixo (segunda-feira), para não depender do relógio real.
$D     = '2026-12-21';
$t     = fn(string $dh) => strtotime($dh);
$agora = $t("$D 14:32:00");

// ════════════════════════════════════════════════════════════════
echo "\n1. Lançamento normal aparece no LaundryControl com o farol certo\n";
resetCentral($admin);
$db  = computador($my, $agora);
$est = (new Lancamentos($db, $agora))->estado();
check('sem pendência de configuração (planta única é escolhida sozinha)', $est['falta'] === [], json_encode($est['falta']));
$r1  = rota($est, '1961011');
check('rota do dia com 3 clientes', $r1 && $r1['total'] === 3 && $r1['saida'] === '07:30');
check('nome do cliente vem do cadastro (COALESCE)', $r1 && cliente($r1, 'SANTA CASA') !== null);
$l = (new Lancamentos($db, $agora))->lancar(cliente($r1, 'SANTA CASA')['programacao_id'], $D, '120,5');
check('lançar salva no SQLite', $l['success'] === true, json_encode($l, JSON_UNESCAPED_UNICODE));
check('lançamento e item da fila juntos', (int) v($db, "SELECT COUNT(*) FROM sync_queue WHERE record_uuid = ?", [$l['lancamento']['uuid']]) === 1);
$sync = new ExpedicaoSync($db, $my(), $agora);
check('dentro dos 60 s nada é enviado', $sync->push() === 0);
vencerPrazo($db);
check('depois do prazo envia 1', $sync->push() === 1);
$c = q($admin, "SELECT e.*, a.saida_em, a.limite_em, a.data FROM exp_expedicao e JOIN exp_agenda a ON a.id = e.agenda_id");
check('uma expedição no central', count($c) === 1);
check('data_hora = hora do toque', ($c[0]['data_hora'] ?? '') === "$D 14:32:00");
check('peso gravado com ponto (120.50)', ($c[0]['peso_kg'] ?? '') === '120.50');
check('registrado_por = "Desktop: Expedição 1", registrado_por_id NULL',
      ($c[0]['registrado_por'] ?? '') === 'Desktop: Expedição 1' && $c[0]['registrado_por_id'] === null);
check('saida_em / limite_em iguais ao FarolStatus', ($c[0]['saida_em'] ?? '') === FarolStatus::saida($D, '07:30:00') && ($c[0]['limite_em'] ?? '') === FarolStatus::limite($D, '07:30:00', '10:00:00', '07:30:00'));
check('agenda do dia inteira gerada (5 itens)', (int) v($admin, 'SELECT COUNT(*) FROM exp_agenda WHERE data = ?', [$D]) === 5);
$aud = q($admin, "SELECT * FROM exp_auditoria");
$dep = json_decode($aud[0]['depois_json'] ?? '{}', true);
check('auditoria "registrar" com as chaves do LaundryControl',
      count($aud) === 1 && $aud[0]['acao'] === 'registrar' && $aud[0]['entidade'] === 'expedicao' && $aud[0]['usuario_id'] === null
      && array_keys($dep) === ['data_hora', 'id_operador', 'peso_kg', 'observacao', 'agenda_id', 'cliente'], $aud[0]['depois_json'] ?? '');
check('lp_sync_applied_ops registrado', (int) v($admin, 'SELECT COUNT(*) FROM lp_sync_applied_ops') === 1);
check('local: enviado + situação do dia', v($db, "SELECT status_envio FROM expedicao") === 'enviado' && (int) v($db, 'SELECT COUNT(*) FROM situacao_dia') === 1);
$farol = FarolStatus::calcular(strtotime($c[0]['limite_em']), strtotime($c[0]['data_hora']), $agora, 60);
check('farol no LaundryControl: expedido_atraso (14:32 > limite 10:00)', $farol['status'] === 'expedido_atraso', json_encode($farol));
$est = (new Lancamentos($db, $agora))->estado();
check('cliente continua pronto depois do envio', cliente(rota($est, '1961011'), 'SANTA CASA')['pronto'] === true);

// ════════════════════════════════════════════════════════════════
echo "\n2. Sem internet: lança, fecha, abre, conecta — envia uma vez\n";
resetCentral($admin);
$db = computador($my, $agora);
$path = $db->query('PRAGMA database_list')->fetch()['file'];
$cfgOk = AppConfig::get()['mysql'];
AppConfig::update(['mysql' => ['host' => '127.0.0.1', 'port' => 1]]);   // central inacessível
$r1 = rota((new Lancamentos($db, $agora))->estado(), '1961011');
$l = (new Lancamentos($db, $agora))->lancar(cliente($r1, 'HEMOCENTRO')['programacao_id'], $D, '45');
check('lança sem conexão', $l['success'] === true);
$db = null; Database::reset(null);
$db = Database::open($path);   // "reabre o aplicativo"
check('lançamento continua após reabrir', (int) v($db, "SELECT COUNT(*) FROM expedicao WHERE status_envio = 'aguardando'") === 1);
$falhou = false;
try { CentralDb::connect(AppConfig::get()['mysql'], ''); } catch (Throwable $e) { $falhou = CentralDb::isConnectionError($e); }
check('sem conexão é erro de rede (não penaliza o lançamento)', $falhou);
AppConfig::update(['mysql' => $cfgOk]);
vencerPrazo($db);
$sync = new ExpedicaoSync($db, $my(), $agora);
check('conectou: envia 1', $sync->push() === 1);
check('de novo: nada a enviar', $sync->push() === 0);
check('central com exatamente 1', (int) v($admin, 'SELECT COUNT(*) FROM exp_expedicao') === 1);

// ════════════════════════════════════════════════════════════════
echo "\n3. Queda entre o COMMIT no MySQL e a confirmação local não duplica\n";
resetCentral($admin);
$db = computador($my, $agora);
$path = $db->query('PRAGMA database_list')->fetch()['file'];
$r1 = rota((new Lancamentos($db, $agora))->estado(), '1961011');
(new Lancamentos($db, $agora))->lancar(cliente($r1, 'HP. FEMINA')['programacao_id'], $D, '88');
vencerPrazo($db);
$db = null; Database::reset(null);
// Processo separado que "cai" (exit) logo depois do COMMIT no central.
$script = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'le_queda_' . getmypid() . '.php';
file_put_contents($script, '<?php
putenv("LE_TZ=America/Cuiaba");
require ' . var_export(realpath(__DIR__ . '/bootstrap.php'), true) . ';
require_once ' . var_export(realpath(__DIR__ . '/../Services/Sync/ExpedicaoSync.php'), true) . ';
$db = Database::open($argv[1]);
$s = new ExpedicaoSync($db, CentralDb::connect(), (int) $argv[2]);
$s->aposCommitCentral = function () { exit(9); };
$s->push();');
$env = getenv(); $env['LE_DATA_DIR'] = getenv('LE_DATA_DIR');
$p = proc_open([PHP_BINARY, $script, $path, (string) $agora], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
$out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
$code = proc_close($p);
@unlink($script);
$db = Database::open($path);
check('processo caiu depois do COMMIT (saída 9)', $code === 9, "saída $code $out");
check('central tem a expedição', (int) v($admin, 'SELECT COUNT(*) FROM exp_expedicao') === 1);
check('local ficou "enviando"', v($db, 'SELECT status FROM sync_queue') === 'sending');
check('ao reiniciar volta para a fila', ExpedicaoSync::recuperarEnviando($db) === 1);
(new ExpedicaoSync($db, $my(), $agora))->push();
check('reenvio reconhece o op_uuid: continua 1 no central', (int) v($admin, 'SELECT COUNT(*) FROM exp_expedicao') === 1);
check('reenvio: 1 auditoria só', (int) v($admin, 'SELECT COUNT(*) FROM exp_auditoria') === 1);
check('local marcado enviado com id remoto', v($db, 'SELECT status_envio FROM expedicao') === 'enviado' && v($db, 'SELECT remote_id FROM expedicao') !== null);

// ════════════════════════════════════════════════════════════════
echo "\n4. Dia offline enviado no dia seguinte gera a agenda inteira\n";
resetCentral($admin);
$ontem = '2026-12-20';   // domingo
$db = computador($my, $t("$ontem 09:00:00"));
$r1 = rota((new Lancamentos($db, $t("$ontem 09:00:00")))->estado(), '1961011', $ontem);
(new Lancamentos($db, $t("$ontem 09:00:00")))->lancar(cliente($r1, 'SANTA CASA')['programacao_id'], $ontem, '10');
vencerPrazo($db);
check('central sem agenda de ontem antes do envio', (int) v($admin, 'SELECT COUNT(*) FROM exp_agenda') === 0);
(new ExpedicaoSync($db, $my(), $t("$D 08:00:00")))->push();   // enviado no dia seguinte
check('agenda de ontem inteira (5 itens)', (int) v($admin, 'SELECT COUNT(*) FROM exp_agenda WHERE data = ?', [$ontem]) === 5);
check('expedição no dia de ontem', v($admin, 'SELECT a.data FROM exp_expedicao e JOIN exp_agenda a ON a.id = e.agenda_id') === $ontem);
// Dia passado já gerado sem este cliente (ex.: cliente incluído depois): inclui só o item.
$admin->exec("DELETE FROM exp_agenda WHERE data = '$ontem' AND programacao_id = (SELECT id FROM exp_rota_programacao WHERE id_cliente = 11 AND dia_semana = 7)");
$r1 = rota((new Lancamentos($db, $t("$ontem 09:10:00")))->estado(), '1961011', $ontem);
(new Lancamentos($db, $t("$ontem 09:10:00")))->lancar(cliente($r1, 'HEMOCENTRO')['programacao_id'], $ontem, '11');
vencerPrazo($db);
(new ExpedicaoSync($db, $my(), $t("$D 08:00:00")))->push();
check('dia congelado sem o item: inclui só ele', (int) v($admin, 'SELECT COUNT(*) FROM exp_agenda WHERE data = ?', [$ontem]) === 5
      && v($db, "SELECT status_envio FROM expedicao WHERE cliente_nome = 'HEMOCENTRO'") === 'enviado');
// Dia antes de agenda_inicio: o central não gera nada → erro para o TI, sem criar só a linha.
$admin->exec("UPDATE planta SET agenda_inicio = '$D'");
$r1 = rota((new Lancamentos($db, $t("$ontem 09:20:00")))->estado(), '1961011', $ontem);
(new Lancamentos($db, $t("$ontem 09:20:00")))->lancar(cliente($r1, 'HP. FEMINA')['programacao_id'], $ontem, '12');
$admin->exec("DELETE e FROM exp_expedicao e JOIN exp_agenda a ON a.id = e.agenda_id WHERE a.data = '$ontem'");
$admin->exec("DELETE FROM exp_agenda WHERE data = '$ontem'");
vencerPrazo($db);
(new ExpedicaoSync($db, $my(), $t("$D 08:00:00")))->push();
check('dia sem agenda no central: vira erro, não cria a linha', v($db, "SELECT status_envio FROM expedicao WHERE cliente_nome = 'HP. FEMINA'") === 'erro'
      && (int) v($admin, 'SELECT COUNT(*) FROM exp_agenda') === 0, (string) v($db, "SELECT mensagem FROM expedicao WHERE cliente_nome = 'HP. FEMINA'"));
check('erro aparece para o indicador (fila com erro)', (int) v($db, "SELECT COUNT(*) FROM sync_queue WHERE status = 'error'") === 1);

// ════════════════════════════════════════════════════════════════
echo "\n5. Dois computadores no mesmo cliente: um vale, o outro vira conflito\n";
resetCentral($admin);
$pcA = computador($my, $agora, 'Expedição 1');
$pcB = computador($my, $agora, 'Expedição 2');
foreach ([[$pcA, 'Expedição 1', '100'], [$pcB, 'Expedição 2', '101']] as [$pc, $nome, $kg]) {
    AppConfig::update(['expedicao' => ['computador_nome' => $nome]]);
    $r1 = rota((new Lancamentos($pc, $agora))->estado(), '1961011');
    (new Lancamentos($pc, $agora))->lancar(cliente($r1, 'SANTA CASA')['programacao_id'], $D, $kg);
    vencerPrazo($pc);
}
(new ExpedicaoSync($pcA, $my(), $agora))->push();
(new ExpedicaoSync($pcB, $my(), $agora))->push();
check('central: só 1 válida', (int) v($admin, 'SELECT COUNT(*) FROM exp_expedicao WHERE cancelado_em IS NULL') === 1);
check('vale a primeira (Expedição 1, 100 kg)', v($admin, 'SELECT peso_kg FROM exp_expedicao') === '100.00');
check('B: conflito registrado', v($pcB, 'SELECT status_envio FROM expedicao') === 'conflito' && (int) v($pcB, 'SELECT COUNT(*) FROM sync_conflict') === 1);
check('B: mensagem cita quem lançou', str_contains((string) v($pcB, 'SELECT message FROM sync_conflict'), 'Desktop: Expedição 1'), (string) v($pcB, 'SELECT message FROM sync_conflict'));
check('B: conflito não é reenviado', (new ExpedicaoSync($pcB, $my(), $agora))->push() === 0 && v($pcB, 'SELECT status FROM sync_queue') === 'conflict');
$est = (new Lancamentos($pcB, $agora))->estado();
check('B: cliente aparece pronto com o peso do central', cliente(rota($est, '1961011'), 'SANTA CASA')['peso_kg'] === 100.0);

// ════════════════════════════════════════════════════════════════
echo "\n6. Cancelamento pelo admin devolve o cliente para pendente\n";
$admin->exec("UPDATE exp_expedicao SET cancelado_em = NOW(), cancelado_por = 'admin', motivo_cancelamento = 'teste'");
(new ExpedicaoSync($pcA, $my(), $agora))->pull();
$est = (new Lancamentos($pcA, $agora))->estado();
check('cliente volta a pendente', cliente(rota($est, '1961011'), 'SANTA CASA')['pronto'] === false);
AppConfig::update(['expedicao' => ['computador_nome' => 'Expedição 1']]);
$l = (new Lancamentos($pcA, $agora + 60))->lancar(cliente(rota($est, '1961011'), 'SANTA CASA')['programacao_id'], $D, '99');
check('pode lançar de novo', $l['success'] === true, json_encode($l, JSON_UNESCAPED_UNICODE));
vencerPrazo($pcA);
(new ExpedicaoSync($pcA, $my(), $agora + 60))->push();
check('central: 1 cancelada + 1 válida', (int) v($admin, 'SELECT COUNT(*) FROM exp_expedicao') === 2 && (int) v($admin, 'SELECT COUNT(*) FROM exp_expedicao WHERE cancelado_em IS NULL') === 1);

// ════════════════════════════════════════════════════════════════
echo "\n7. Desfazer dentro e depois de 60 s\n";
resetCentral($admin);
$db = computador($my, $agora);
$r1 = rota((new Lancamentos($db, $agora))->estado(), '1961011');
$l = (new Lancamentos($db, $agora))->lancar(cliente($r1, 'SANTA CASA')['programacao_id'], $D, '50');
$rec = (new Lancamentos($db, $agora))->recentes();
check('recentes oferece desfazer', $rec[0]['pode_desfazer'] === true && $rec[0]['segundos_desfazer'] > 50);
check('desfazer dentro do prazo', (new Lancamentos($db, $agora))->desfazer($l['lancamento']['uuid'])['success'] === true);
check('apagou lançamento e fila', (int) v($db, 'SELECT COUNT(*) FROM expedicao') === 0 && (int) v($db, 'SELECT COUNT(*) FROM sync_queue') === 0);
$l = (new Lancamentos($db, $agora))->lancar(cliente($r1, 'SANTA CASA')['programacao_id'], $D, '51');
vencerPrazo($db);
check('depois de 60 s não desfaz', (new Lancamentos($db, $agora))->desfazer($l['lancamento']['uuid'])['success'] === false);
check('recentes sem desfazer depois do prazo', (new Lancamentos($db, $agora))->recentes()[0]['pode_desfazer'] === false);
$l2 = (new Lancamentos($db, $agora))->lancar(cliente($r1, 'HEMOCENTRO')['programacao_id'], $D, '52');
$db->exec("UPDATE sync_queue SET status = 'sending' WHERE record_uuid = " . $db->quote($l2['lancamento']['uuid']));
check('envio já começou: não desfaz', (new Lancamentos($db, $agora))->desfazer($l2['lancamento']['uuid'])['success'] === false
      && (int) v($db, 'SELECT COUNT(*) FROM expedicao WHERE uuid = ?', [$l2['lancamento']['uuid']]) === 1);

echo "\n7b. \"Tentar sincronizar novamente\" não adianta quem está no prazo\n";
$db2 = computador($my, $agora);
$r1 = rota((new Lancamentos($db2, $agora))->estado(), '1961011');
(new Lancamentos($db2, $agora))->lancar(cliente($r1, 'SANTA CASA')['programacao_id'], $D, '5');
ExpedicaoSync::reativar($db2, 60);
check('item recém-lançado continua esperando o prazo', (new ExpedicaoSync($db2, $my(), $agora))->push() === 0);
$db2->exec("UPDATE sync_queue SET status = 'error', attempts = 10, created_at = strftime('%Y-%m-%d %H:%M:%f','now','-120 seconds'), next_attempt_at = strftime('%Y-%m-%d %H:%M:%f','now','+1 day')");
$db2->exec("UPDATE expedicao SET status_envio = 'erro'");
check('erro antigo volta para a fila', ExpedicaoSync::reativar($db2, 60) === 1 && v($db2, 'SELECT status_envio FROM expedicao') === 'aguardando');
check('e é enviado na hora', (new ExpedicaoSync($db2, $my(), $agora))->push() === 1 && v($db2, 'SELECT status_envio FROM expedicao') === 'enviado');

// ════════════════════════════════════════════════════════════════
echo "\n8. Toque duplo gera um lançamento só\n";
$r1 = rota((new Lancamentos($db, $agora))->estado(), '1961011');
$a = (new Lancamentos($db, $agora))->lancar(cliente($r1, 'HP. FEMINA')['programacao_id'], $D, '30');
$b = (new Lancamentos($db, $agora))->lancar(cliente($r1, 'HP. FEMINA')['programacao_id'], $D, '30');
check('primeiro salva, segundo responde "já lançado"', $a['success'] === true && $b['success'] === false && $b['motivo'] === 'ja_lancado');
$db->exec("DELETE FROM situacao_dia");   // mesmo sem a checagem prévia, o índice único segura
try {
    $db->exec("INSERT INTO expedicao (programacao_id, planta_id, data_agenda, data_hora, peso_kg, id_operador, rota_codigo, cliente_nome, status_envio, criado_em)
               SELECT programacao_id, planta_id, data_agenda, data_hora, peso_kg, id_operador, rota_codigo, cliente_nome, 'aguardando', criado_em
                 FROM expedicao WHERE cliente_nome = 'HP. FEMINA'");
    $dup = true;
} catch (PDOException) { $dup = false; }
check('índice único parcial bloqueia o segundo aguardando', $dup === false);
check('um só HP. FEMINA', (int) v($db, "SELECT COUNT(*) FROM expedicao WHERE cliente_nome = 'HP. FEMINA'") === 1);

// ════════════════════════════════════════════════════════════════
echo "\n9. 20:30 em Cuiabá cai no dia certo; 00:30 lança a rota das 23:00 no dia anterior\n";
resetCentral($admin);
$noite = $t("$D 20:30:00");
$db = computador($my, $noite);
$est = (new Lancamentos($db, $noite))->estado();
check('20:30: rotas são do dia ' . $D, rota($est, '1961011')['data_agenda'] === $D && !array_filter($est['rotas'], fn($r) => $r['ontem']));
$l = (new Lancamentos($db, $noite))->lancar(cliente(rota($est, '1961011'), 'SANTA CASA')['programacao_id'], $D, '20');
check('20:30: lançado com data_agenda de hoje', $l['success'] && v($db, 'SELECT data_agenda FROM expedicao') === $D);
$madr = $t('2026-12-22 00:30:00');
$est = (new Lancamentos($db, $madr))->estado();
check('00:30: primeiro a rota das 23:00 de ontem, marcada "ontem"', ($est['rotas'][0]['codigo'] ?? '') === '1961055' && $est['rotas'][0]['ontem'] === true && $est['rotas'][0]['data_agenda'] === $D);
check('00:30: rota da manhã de ontem não aparece', rota($est, '1961011', $D) === null);
check('00:30: rotas de hoje continuam', rota($est, '1961011', '2026-12-22') !== null);
$l = (new Lancamentos($db, $madr))->lancar(cliente($est['rotas'][0], 'HP. VÁRZEA GRANDE')['programacao_id'], $D, '140');
check('00:30: salvo no dia da rota', $l['success'] && v($db, "SELECT data_agenda FROM expedicao WHERE cliente_nome = 'HP. VÁRZEA GRANDE'") === $D);
vencerPrazo($db);
(new ExpedicaoSync($db, $my(), $madr))->push();
$c = q($admin, "SELECT a.data, e.data_hora, a.limite_em FROM exp_expedicao e JOIN exp_agenda a ON a.id = e.agenda_id WHERE e.peso_kg = 140");
check('central: agenda de ' . $D . ', hora 00:30 do dia seguinte', ($c[0]['data'] ?? '') === $D && ($c[0]['data_hora'] ?? '') === '2026-12-22 00:30:00');
check('limite da janela que vira a meia-noite: 01:00 do dia seguinte', ($c[0]['limite_em'] ?? '') === '2026-12-22 01:00:00');
$est = (new Lancamentos($db, $t('2026-12-22 06:00:00')))->estado();
check('06:00: rotas de ontem somem', !array_filter($est['rotas'], fn($r) => $r['ontem']));

// ════════════════════════════════════════════════════════════════
echo "\n10. Peso: vírgula, zero, acima de 50.000\n";
check('"1.234,5" = 1234.5', Regras::peso('1.234,5') === 1234.5);
check('"1234.5" = 1234.5', Regras::peso('1234.5') === 1234.5);
check('"0,5" = 0.5', Regras::peso('0,5') === 0.5);
foreach (['0', '0,00', '', 'abc', '50000,01', '60000', '1,234', '-3'] as $ruim) {
    $ok = false; try { Regras::peso($ruim); } catch (DadosInvalidos) { $ok = true; }
    check("recusa \"$ruim\"", $ok);
}
check('50.000 aceito (limite)', Regras::peso('50000') === 50000.0);
$r1 = rota((new Lancamentos($db, $noite))->estado(), '1961011');
$x = (new Lancamentos($db, $noite))->lancar(cliente($r1, 'HEMOCENTRO')['programacao_id'], $D, '0');
check('lançar com zero é recusado', $x['success'] === false && $x['motivo'] === 'peso');
$x = (new Lancamentos($db, $noite))->lancar(cliente($r1, 'HEMOCENTRO')['programacao_id'], $D, '50000,5');
check('lançar acima de 50.000 é recusado', $x['success'] === false);
$x = (new Lancamentos($db, $noite))->lancar(cliente($r1, 'HEMOCENTRO')['programacao_id'], $D, '2500');
check('acima do "peso máximo sem pergunta" o servidor aceita (quem pergunta é a tela)', $x['success'] === true);
check('estado informa o peso máximo sem pergunta', (new Lancamentos($db, $noite))->estado()['peso_max_pergunta'] === 2000.0);

// ════════════════════════════════════════════════════════════════
echo "\n11. Recebimento: programação vazia mantém a cópia; configuração faltando bloqueia\n";
$antes = (int) v($db, 'SELECT COUNT(*) FROM rota_programada');
$admin->exec('UPDATE exp_rota_programacao SET ativo = 0');
$res = (new ExpedicaoSync($db, $my(), $noite))->pull();
check('programação vazia: cópia local mantida', $res['programacao_mantida'] === true && (int) v($db, 'SELECT COUNT(*) FROM rota_programada') === $antes);
$admin->exec('UPDATE exp_rota_programacao SET ativo = 1');
$admin->exec("INSERT INTO planta (id, codigo, nome, agenda_inicio, ativo) VALUES (2, 'VG', 'Várzea Grande', '2026-01-01', 1)");
(new ExpedicaoSync($db, $my(), $noite))->pull();
check('duas plantas e nenhuma escolhida: falta planta', in_array('planta', (new Lancamentos($db, $noite))->falta(), true));
AppConfig::update(['expedicao' => ['planta_id' => 1]]);
check('planta escolhida: liberado', (new Lancamentos($db, $noite))->falta() === []);
AppConfig::update(['expedicao' => ['operador_id' => 99]]);
check('operador que não existe: falta operador', in_array('operador', (new Lancamentos($db, $noite))->falta(), true));
$x = (new Lancamentos($db, $noite))->lancar(1, $D, '10');
check('com configuração faltando o lançamento é recusado', $x['success'] === false && $x['motivo'] === 'bloqueado');
AppConfig::update(['expedicao' => ['operador_id' => 1]]);
check('situação inclui lançamentos do LaundryControl', (function () use ($admin, $my, $noite, $D) {
    $db = computador($my, $noite);
    $prog = (int) v($admin, "SELECT id FROM exp_rota_programacao WHERE id_cliente = 12 AND dia_semana = 1");
    (new AgendaCentral($admin, $noite))->garantirAgenda($D, 1);
    $ag = (int) v($admin, 'SELECT id FROM exp_agenda WHERE data = ? AND programacao_id = ?', [$D, $prog]);
    $admin->exec("INSERT INTO exp_expedicao (agenda_id, data_hora, id_operador, peso_kg, registrado_por) VALUES ($ag, '$D 15:00:00', 2, 77, 'Maria (web)')");
    (new ExpedicaoSync($db, $my(), $noite))->pull();
    $c = cliente(rota((new Lancamentos($db, $noite))->estado(), '1961011'), 'HP. FEMINA');
    return $c['pronto'] === true && $c['peso_kg'] === 77.0 && $c['hora'] === '15:00';
})());

// ════════════════════════════════════════════════════════════════
echo "\n12. Tabelas do LaundryControl ausentes: não cria, avisa\n";
$tmp = 'laundry_test_vazio';
$admin->exec("DROP DATABASE IF EXISTS $tmp");
$admin->exec("CREATE DATABASE $tmp");
$vazio = CentralDb::connect(array_merge($mysqlCfg, ['user' => (string) getenv('LE_TEST_MYSQL_ADMIN'), 'database' => $tmp]), (string) getenv('LE_TEST_MYSQL_ADMIN_PASS'));
$falt = CentralDb::missingTables($vazio);
check('detecta as tabelas que faltam', count($falt) === count(CentralDb::TABELAS_EXP), implode(',', $falt));
check('mensagem para o TI', CentralDb::MSG_SEM_TABELAS === 'Abra a tela Expedição no LaundryControl uma vez para criar as tabelas');
check('nenhuma tabela exp_ criada', (int) v($vazio, "SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = '$tmp'") === 0);
$admin->exec("DROP DATABASE $tmp");

// ════════════════════════════════════════════════════════════════
echo "\n13. motivo_sem_rotas: uma causa só, com o número certo\n";
$motivo = fn(PDO $db, int $quando) => (new Lancamentos($db, $quando))->estado()['motivo_sem_rotas'];
AppConfig::update(['expedicao' => ['planta_id' => null, 'operador_id' => 1]]);   // o cenário 11 deixou a planta 1 escolhida
resetCentral($admin);
$db = computador($my, $agora);
check('normal: null', $motivo($db, $agora) === null);

AppConfig::update(['mysql' => ['enabled' => false]]);
check('MySQL desligado: mysql', $motivo($db, $agora) === 'mysql');
AppConfig::update(['mysql' => ['enabled' => true]]);

// Antes do primeiro recebimento o motivo vem do estado do worker.
$novo = freshDb('pc');
$st = new SyncState($novo);
check('sem recebimento e worker ainda não conectou: aguardando_primeira_carga', $motivo($novo, $agora) === 'aguardando_primeira_carga');
$st->set('mysql_status', 'connected');
check('conectado, recebendo pela primeira vez: aguardando_primeira_carga', $motivo($novo, $agora) === 'aguardando_primeira_carga');
$st->set('mysql_status', 'error');
check('erro no central sem nunca ter recebido: erro_banco', $motivo($novo, $agora) === 'erro_banco');
$st->set('mysql_status', 'disconnected');
check('sem conexão sem nunca ter recebido: erro_banco', $motivo($novo, $agora) === 'erro_banco');
$st->set('mysql_status', 'schema_missing');
check('faltam tabelas: sem_tabelas', $motivo($novo, $agora) === 'sem_tabelas');

// Usuário do MySQL sem CREATE: o worker de verdade (--once) marca schema_missing.
$pwNoCreate = bin2hex(random_bytes(12));
$admin->exec("DROP USER IF EXISTS 'le_nocreate'@'127.0.0.1'");
$admin->exec("CREATE USER 'le_nocreate'@'127.0.0.1' IDENTIFIED BY '$pwNoCreate'");
foreach (['GRANT SELECT ON %s.planta', 'GRANT SELECT ON %s.operador', 'GRANT SELECT ON %s.cliente', 'GRANT SELECT ON %s.exp_rota_programacao',
          'GRANT SELECT, INSERT, UPDATE, DELETE ON %s.exp_agenda', 'GRANT SELECT, INSERT ON %s.exp_expedicao', 'GRANT INSERT ON %s.exp_auditoria',
          'GRANT SELECT, INSERT ON %s.lp_sync_applied_ops'] as $g) {
    $admin->exec(sprintf($g, $dbName) . " TO 'le_nocreate'@'127.0.0.1'");
}
limparCentral($admin); semear($admin);   // sem lp_sync_applied_ops
$semCreate = freshDb('pc');
$pathSC = $semCreate->query('PRAGMA database_list')->fetch()['file'];
$semCreate = null; Database::reset(null);
AppConfig::update(['mysql' => ['user' => 'le_nocreate', 'password' => $pwNoCreate]]);
$env = getenv(); $env['LE_DB_PATH'] = $pathSC;
$p = proc_open([PHP_BINARY, realpath(__DIR__ . '/../Services/Sync/worker.php'), '--once'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
$out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
proc_close($p);
AppConfig::update(['mysql' => ['user' => $mysqlCfg['user'], 'password' => $mysqlCfg['password']]]);
$admin->exec("DROP USER 'le_nocreate'@'127.0.0.1'");
$semCreate = Database::open($pathSC);
$stSC = new SyncState($semCreate);
check('worker sem CREATE: mysql_status = schema_missing', $stSC->get('mysql_status') === 'schema_missing', ($stSC->get('mysql_status') ?? 'null') . ' ' . $out);
check('último erro explica a permissão CREATE', str_contains((string) $stSC->get('last_error'), 'lp_sync_applied_ops'), (string) $stSC->get('last_error'));
check('worker sem CREATE: motivo sem_tabelas', $motivo($semCreate, $agora) === 'sem_tabelas');
check('senha do usuário de teste fora do sync.log', !str_contains((string) @file_get_contents(AppConfig::logPath('sync.log')), $pwNoCreate));
Database::reset(null);

// Depois do primeiro recebimento: dados do central.
limparCentral($admin);
$admin->exec("INSERT INTO operador (id, nome) VALUES (1, 'JOÃO')");
check('nenhuma planta no central: sem_planta', $motivo(computador($my, $agora), $agora) === 'sem_planta');

resetCentral($admin);
$admin->exec("INSERT INTO planta (id, codigo, nome, agenda_inicio, ativo) VALUES (2, 'VGD', 'Várzea Grande', '2026-01-01', 1)");
$db = computador($my, $agora);
check('duas plantas ativas, nenhuma escolhida: escolher_planta', $motivo($db, $agora) === 'escolher_planta');
AppConfig::update(['expedicao' => ['planta_id' => 2]]);
check('planta escolhida sem programação: sem_programacao', $motivo($db, $agora) === 'sem_programacao');
$admin->exec('UPDATE planta SET ativo = 0 WHERE id = 2');
(new ExpedicaoSync($db, $my(), $agora))->pull();
check('planta escolhida foi desativada: escolher_planta (a escolha não vira automática)',
      $motivo($db, $agora) === 'escolher_planta');
AppConfig::update(['expedicao' => ['planta_id' => null]]);
check('voltou a uma planta ativa: null', $motivo($db, $agora) === null);

AppConfig::update(['expedicao' => ['operador_id' => null]]);
check('operador não escolhido: operador', $motivo($db, $agora) === 'operador');
AppConfig::update(['expedicao' => ['operador_id' => 1]]);

resetCentral($admin);
$admin->exec('UPDATE exp_rota_programacao SET ativo = 0');
check('programação toda inativa: sem_programacao', $motivo(computador($my, $agora), $agora) === 'sem_programacao');

resetCentral($admin);
$admin->exec('DELETE FROM exp_rota_programacao WHERE dia_semana = 1');   // $D é segunda-feira
check('sem rota hoje, mas com rota amanhã: não bloqueia', $motivo(computador($my, $agora), $agora) === null);
$admin->exec('DELETE FROM exp_rota_programacao WHERE dia_semana = 2');
$db = computador($my, $agora);
check('há programação, mas não para segunda nem terça: sem_rota_hoje', $motivo($db, $agora) === 'sem_rota_hoje');
$si = (new Lancamentos($db, $agora))->situacao();
check('situação para o TI: planta, itens e rotas de hoje', ($si['planta']['id'] ?? null) === 1 && $si['itens_programacao'] === 25 && $si['rotas_hoje'] === 0 && $si['dia_semana'] === 1,
      json_encode($si, JSON_UNESCAPED_UNICODE));

// Últimos lançamentos com a situação verdadeira.
resetCentral($admin);
$db = computador($my, $agora);
$r1 = rota((new Lancamentos($db, $agora))->estado(), '1961011');
(new Lancamentos($db, $agora))->lancar(cliente($r1, 'HEMOCENTRO')['programacao_id'], $D, '45');
$db->exec("UPDATE expedicao SET status_envio = 'conflito'");
$rec = (new Lancamentos($db, $agora))->estado()['recentes'];
check('recentes devolve status_envio (conflito)', ($rec[0]['status_envio'] ?? null) === 'conflito', json_encode($rec));
check('nao_enviados conta só aguardando', (new Lancamentos($db, $agora))->estado()['nao_enviados'] === 0);

// ════════════════════════════════════════════════════════════════
echo "\n14. Rota de amanhã: lança na véspera, envia só no dia dela\n";
$fila = fn(PDO $db) => (int) v($db, "SELECT COUNT(*) FROM sync_queue WHERE status = 'pending'");
resetCentral($admin);
$A   = '2026-12-22';
$db  = computador($my, $agora);
$est = (new Lancamentos($db, $agora))->estado();
$datas = array_column($est['rotas'], 'data_agenda');
check('rotas de hoje primeiro, depois as de amanhã', $datas === [$D, $D, $A, $A], json_encode($datas));
check('depois de amanhã não aparece', max($datas) === $A);
$ra = rota($est, '1961011', $A);
check('marcada "amanha", a de hoje não', $ra['amanha'] === true && rota($est, '1961011', $D)['amanha'] === false);
$l = (new Lancamentos($db, $agora))->lancar(cliente($ra, 'SANTA CASA')['programacao_id'], $A, '64,2');
check('lança na véspera', $l['success'] === true && $l['lancamento']['rota_codigo'] === '1961011', json_encode($l, JSON_UNESCAPED_UNICODE));
$est = (new Lancamentos($db, $agora))->estado();
check('pronto só na rota de amanhã', cliente(rota($est, '1961011', $A), 'SANTA CASA')['pronto'] === true && cliente(rota($est, '1961011', $D), 'SANTA CASA')['pronto'] === false);
$x = (new Lancamentos($db, $agora))->lancar(cliente($ra, 'SANTA CASA')['programacao_id'], '2026-12-29', '1');
check('dia fora de hoje/amanhã é recusado', $x['success'] === false && $x['motivo'] === 'sumiu');
vencerPrazo($db);
check('na véspera não envia, mesmo com o prazo vencido', (new ExpedicaoSync($db, $my(), $agora))->push() === 0 && $fila($db) === 1);
check('às 23:59 ainda não envia', (new ExpedicaoSync($db, $my(), $t("$D 23:59:59")))->push() === 0);
check('nada no central, nenhum erro', (int) v($admin, 'SELECT COUNT(*) FROM exp_expedicao') === 0 && (int) v($admin, 'SELECT COUNT(*) FROM exp_agenda') === 0 && v($db, 'SELECT status_envio FROM expedicao') === 'aguardando');
// Um lançamento de hoje não fica preso atrás do de amanhã.
(new Lancamentos($db, $agora))->lancar(cliente(rota($est, '1961011', $D), 'HEMOCENTRO')['programacao_id'], $D, '45');
vencerPrazo($db);
check('lançamento de hoje passa na frente', (new ExpedicaoSync($db, $my(), $agora))->push() === 1 && v($db, "SELECT status_envio FROM expedicao WHERE cliente_nome = 'HEMOCENTRO'") === 'enviado');
check('00:00:05 do dia da rota: envia', (new ExpedicaoSync($db, $my(), $t("$A 00:00:05")))->push() === 1);
$c = q($admin, "SELECT a.data, e.data_hora, e.peso_kg FROM exp_expedicao e JOIN exp_agenda a ON a.id = e.agenda_id WHERE a.data = '$A'");
check('central: dia da rota, com a hora real da véspera', count($c) === 1 && $c[0]['data_hora'] === "$D 14:32:00" && $c[0]['peso_kg'] === '64.20', json_encode($c));
check('agenda do dia da rota inteira (5 itens)', (int) v($admin, 'SELECT COUNT(*) FROM exp_agenda WHERE data = ?', [$A]) === 5);
(new ExpedicaoSync($db, $my(), $t("$A 08:00:00")))->pull();
check('no dia, o cliente continua pronto', cliente(rota((new Lancamentos($db, $t("$A 08:00:00")))->estado(), '1961011', $A), 'SANTA CASA')['pronto'] === true);

// Horário da fila e "Tentar sincronizar novamente", com o relógio real.
$real = time(); $am = date('Y-m-d', strtotime(date('Y-m-d', $real) . ' +1 day'));
$db = computador($my, $real);
$l = (new Lancamentos($db, $real))->lancar(cliente(rota((new Lancamentos($db, $real))->estado(), '1961011', $am), 'SANTA CASA')['programacao_id'], $am, '7');
$meia = Regras::inicioDoDiaUtc($am);
check('fila marcada para 00:00 do dia da rota', v($db, 'SELECT next_attempt_at FROM sync_queue') >= $meia, (string) v($db, 'SELECT next_attempt_at FROM sync_queue'));
check('Desfazer vale por 60 s também na rota de amanhã', (new Lancamentos($db, $real))->recentes()[0]['pode_desfazer'] === true);
ExpedicaoSync::reativar($db, 60);
check('"Tentar sincronizar novamente" não adianta a rota de amanhã', v($db, 'SELECT next_attempt_at FROM sync_queue') >= $meia);
check('desfazer apaga', (new Lancamentos($db, $real))->desfazer($l['lancamento']['uuid'])['success'] === true && (int) v($db, 'SELECT COUNT(*) FROM sync_queue') === 0);

echo "\nFarol: cópia da agenda e das expedições do central\n";
require_once __DIR__ . '/../Services/Expedicao/Farol.php';
limparCentral($admin); semear($admin);
$admin->exec("UPDATE planta SET minutos_alerta = 45, fim_expediente = '17:30:00'");
$ag = strtotime("$D 09:30:00"); $velho = date('Y-m-d', strtotime("$D -20 days")); $antigo = date('Y-m-d', strtotime("$D -400 days"));
$dia = $admin->prepare("INSERT INTO exp_agenda (data, programacao_id, planta_id, id_cliente, contrato, cliente_nome, rota_codigo, rota_nome, sequencia, horario_rota, janela_de, janela_ate, saida_em, limite_em)
                        SELECT ?, id, planta_id, id_cliente, contrato, cliente_nome, rota_codigo, rota_nome, sequencia, horario_rota, janela_de, janela_ate, CONCAT(?, ' 07:30:00'), CONCAT(?, ' 10:00:00') FROM exp_rota_programacao WHERE id = 1");
foreach ([$velho, $antigo, $D] as $x) $dia->execute([$x, $x, $x]);
$aid = (int) v($admin, 'SELECT id FROM exp_agenda WHERE data = ?', [$velho]); $aHoje = (int) v($admin, 'SELECT id FROM exp_agenda WHERE data = ?', [$D]);
$exp = $admin->prepare('INSERT INTO exp_expedicao (agenda_id, data_hora, id_operador, peso_kg, registrado_por) VALUES (?, ?, 2, 33.25, ?)');
$exp->execute([$aid, "$velho 09:00:00", 'web']); $exp->execute([$aHoje, "$D 09:10:00", 'web']);
$antes = v($admin, "SELECT CONCAT((SELECT COUNT(*) FROM exp_agenda), '/', (SELECT COUNT(*) FROM exp_alerta), '/', (SELECT COUNT(*) FROM exp_expedicao))");
$db = computador($my, $ag);
$f = new Farol($db, $ag);
check('configuração da planta recebida', v($db, "SELECT minutos_alerta || ' ' || fim_expediente FROM planta") === '45 17:30:00');
check('histórico: 366 dias, sem o de 400', v($db, 'SELECT MIN(data) FROM farol_agenda') === $velho);
$p = array_values(array_filter($f->painel($D, null)['linhas'], fn($x) => $x['expedido_em'] !== null));
check('expedição feita no LaundryControl aparece com operador', count($p) === 1 && $p[0]['operador'] === 'MARIA' && $p[0]['peso_kg'] === 33.25, json_encode($p));
check('o Farol não grava nada no central', $antes === v($admin, "SELECT CONCAT((SELECT COUNT(*) FROM exp_agenda), '/', (SELECT COUNT(*) FROM exp_alerta), '/', (SELECT COUNT(*) FROM exp_expedicao))"));
$admin->exec("UPDATE exp_expedicao SET cancelado_em = NOW(), cancelado_por = 'x' WHERE agenda_id = $aHoje");
$admin->exec("UPDATE exp_expedicao SET peso_kg = 40 WHERE agenda_id = $aid");
(new ExpedicaoSync($db, $my(), $ag + 60))->pull();
check('cancelamento no central: cliente volta a pendente', (new Farol($db, $ag + 60))->painel($D, null)['kpis']['expedidos'] === 0);
check('dia antigo só é relido de hora em hora', (float) v($db, 'SELECT peso_kg FROM farol_agenda WHERE data = ?', [$velho]) === 33.25);
(new ExpedicaoSync($db, $my(), $ag + 3700))->pull();
check('uma hora depois, a correção chega', (float) v($db, 'SELECT peso_kg FROM farol_agenda WHERE data = ?', [$velho]) === 40.0);
$db->exec('ALTER TABLE farol_agenda RENAME TO fora');
$r = (new ExpedicaoSync($db, $my(), $ag + 3800))->pull();
check('falha no Farol não impede receber as rotas nem lançar', ($r['programacao'] ?? 0) === 35 && v($db, "SELECT v FROM sync_state WHERE k = 'farol_erro'") !== ''
    && (new Lancamentos($db, $ag + 3800))->lancar(1 + 5 * ((int) date('N', $ag) - 1), $D, '9')['success'] === true, json_encode($r));

limparCentral($admin);
done();
