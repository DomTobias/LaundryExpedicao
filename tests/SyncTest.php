<?php
/**
 * Testes de sincronização SQLite ⇄ MySQL com DUAS estações simuladas (A e B)
 * e alterações feitas diretamente no MySQL por "sistemas legados".
 *
 * ATENÇÃO: este teste APAGA e recria as tabelas do banco indicado.
 * Por segurança, só executa se o nome do banco contiver "test".
 *
 *   set LP_TEST_MYSQL_HOST=127.0.0.1
 *   set LP_TEST_MYSQL_PORT=3407
 *   set LP_TEST_MYSQL_DB=laundry_sync_test
 *   set LP_TEST_MYSQL_USER=root
 *   set LP_TEST_MYSQL_PASS=...
 *   php tests/SyncTest.php
 */
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../Services/Sync/SyncEngine.php';

$m = [
    'host' => getenv('LP_TEST_MYSQL_HOST') ?: '127.0.0.1', 'port' => (int) (getenv('LP_TEST_MYSQL_PORT') ?: 3306),
    'database' => getenv('LP_TEST_MYSQL_DB') ?: '', 'user' => getenv('LP_TEST_MYSQL_USER') ?: '',
    'connect_timeout' => 3, 'read_timeout' => 10,
];
if (!preg_match('/test/i', $m['database'])) {
    fwrite(STDERR, "Recusado: LP_TEST_MYSQL_DB deve ser um banco de TESTE (nome contendo 'test').\n");
    exit(2);
}
$pass = getenv('LP_TEST_MYSQL_PASS') ?: '';
$my = CentralDb::connect($m, $pass);

// ── Banco central de teste do zero (estrutura igual à produção, com colunas extras) ──
foreach (['lp_sync_map', 'lp_sync_tombstone', 'lp_sync_applied_ops', 'limpeza_felpas', 'peso_entrada', 'secagem', 'pesagem',
          'processo', 'operador', 'tara', 'item', 'cliente'] as $t) {
    $my->exec("DROP TABLE IF EXISTS `$t`");
}
CentralDb::ensureSchema($my);
$my->exec("ALTER TABLE cliente ADD COLUMN contrato_id VARCHAR(10) NULL");   // coluna que só o central tem

function station(string $name): array {
    $db = freshDb("station_$name");
    $cfg = AppConfig::DEFAULTS;
    $cfg['device_id'] = "device-$name";
    return ['db' => $db, 'cfg' => $cfg];
}
function engine(array $s, PDO $my): SyncEngine { return new SyncEngine($s['db'], $my, $s['cfg']); }
function q(PDO $db, string $sql, array $p = []) { $st = $db->prepare($sql); $st->execute($p); return $st; }
function pendingCount(PDO $db): int { return (int) $db->query("SELECT COUNT(*) FROM sync_queue WHERE status='pending'")->fetchColumn(); }
function flush(array $s, PDO $my): array {        // envia tudo (ignorando backoff)
    $s['db']->exec("UPDATE sync_queue SET next_attempt_at = '2000-01-01' WHERE status='pending'");
    $tot = [0, 0, 0];
    for ($i = 0; $i < 20 && pendingCount($s['db']); $i++) {
        $r = engine($s, $my)->push();
        foreach ($r as $k => $v) $tot[$k] += $v;
        $s['db']->exec("UPDATE sync_queue SET next_attempt_at = '2000-01-01' WHERE status='pending'");
        if (array_sum($r) === 0) break;
    }
    return $tot;
}

$A = station('A');
$B = station('B');
$a = $A['db']; $b = $B['db'];

echo "1. Criação offline e envio (estação A)\n";
$a->exec("INSERT INTO cliente (nome) VALUES ('Hospital Central')");
$a->exec("INSERT INTO item (nome) VALUES ('Dobra')");
$a->exec("INSERT INTO tara (valor) VALUES (2.5)");
$a->exec("INSERT INTO operador (nome) VALUES ('Ana')");
$a->exec("INSERT INTO processo (nome) VALUES ('Toalha')");
$a->exec("INSERT INTO pesagem (data, valor_bruto, valor_liquido, id_tara, id_cliente, id_item) VALUES ('2026-11-08 08:00:00', 100, 97.5, 1, 1, 1)");
$a->exec("INSERT INTO secagem (secadora, id_operador, id_processo) VALUES ('3', 1, 1)");
$a->exec("INSERT INTO peso_entrada (data_hora, id_cliente, peso_kg, observacao) VALUES ('2026-11-08 07:00:00', 1, 120, 'manhã')");
$a->exec("INSERT INTO limpeza_felpas (data_hora, id_operador, secadora) VALUES ('2026-11-08 07:30:00', 1, '3')");
check('registros pendentes antes da conexão', pendingCount($a) === 9);
[$sent] = flush($A, $my);
check('9 operações confirmadas pelo MySQL', $sent === 9 && pendingCount($a) === 0, "enviadas=$sent");
check('pesagem no central com FKs centrais corretas', (int) $my->query("SELECT COUNT(*) FROM pesagem p JOIN cliente c ON c.id=p.id_cliente WHERE c.nome='Hospital Central' AND p.valor_liquido=97.50")->fetchColumn() === 1);
check('data de negócio preservada', $my->query("SELECT data FROM pesagem")->fetchColumn() === '2026-11-08 08:00:00');
check('mapa UUID criado para todos', (int) $my->query("SELECT COUNT(*) FROM lp_sync_map")->fetchColumn() === 9);
check('remote_id e remote_updated_at gravados localmente', (int) $a->query("SELECT COUNT(*) FROM pesagem WHERE remote_id IS NOT NULL AND remote_updated_at IS NOT NULL")->fetchColumn() === 1);
check('fila marcada como done com confirmed_at', (int) $a->query("SELECT COUNT(*) FROM sync_queue WHERE status='done' AND confirmed_at IS NOT NULL")->fetchColumn() === 9);

echo "2. Idempotência\n";
$a->exec("UPDATE sync_queue SET status='pending', confirmed_at=NULL WHERE tabela='pesagem'");
flush($A, $my);
check('reenvio de operação já aplicada não duplica', (int) $my->query("SELECT COUNT(*) FROM pesagem")->fetchColumn() === 1);
// Simula queda após COMMIT no MySQL e antes da confirmação local
$a->exec("INSERT INTO cliente (nome) VALUES ('Clínica X')");
$op = $a->query("SELECT * FROM sync_queue WHERE status='pending'")->fetch();
$e = engine($A, $my); $e->push();
$a->exec("UPDATE sync_queue SET status='pending', confirmed_at=NULL, remote_id=NULL WHERE id={$op['id']}");
$a->exec("INSERT INTO sync_runtime(k) VALUES('suppress'); UPDATE cliente SET remote_id=NULL, remote_updated_at=NULL WHERE nome='Clínica X'; DELETE FROM sync_runtime;");
flush($A, $my);
check('reenvio após "queda" não duplica e reconfirma', (int) $my->query("SELECT COUNT(*) FROM cliente WHERE nome='Clínica X'")->fetchColumn() === 1
    && $a->query("SELECT remote_id FROM cliente WHERE nome='Clínica X'")->fetchColumn() !== null);

echo "3. Pull na estação B\n";
$n = engine($B, $my)->pull();
check('B recebeu todos os registros', $n >= 10, "aplicados=$n");
$row = $b->query("SELECT p.valor_liquido, c.nome, c.uuid FROM pesagem p JOIN cliente c ON c.id = p.id_cliente")->fetch();
check('relacionamento resolvido no SQLite de B', ($row['nome'] ?? '') === 'Hospital Central', json_encode($row));
check('mesmo UUID nas duas estações', $row['uuid'] === $a->query("SELECT uuid FROM cliente WHERE nome='Hospital Central'")->fetchColumn());
check('pull não gera operações na fila de B', (int) $b->query("SELECT COUNT(*) FROM sync_queue")->fetchColumn() === 0);
check('pull repetido não aplica nada', engine($B, $my)->pull() === 0);

echo "4. Atualização propagada\n";
$a->exec("UPDATE cliente SET nome = 'Hospital Central SA' WHERE nome = 'Hospital Central'");
flush($A, $my);
engine($B, $my)->pull();
check('B recebeu a atualização de A', $b->query("SELECT COUNT(*) FROM cliente WHERE nome='Hospital Central SA'")->fetchColumn() == 1);
check('coluna exclusiva do central preservada', $my->exec("UPDATE cliente SET contrato_id='S001' WHERE nome='Hospital Central SA'") === 1);
$a->exec("UPDATE cliente SET nome = 'Hospital Central S.A.' WHERE nome = 'Hospital Central SA'");
// a alteração de contrato_id não muda o hash (coluna não sincronizada) → sem conflito
flush($A, $my);
check('UPDATE não sobrescreve contrato_id', $my->query("SELECT contrato_id FROM cliente WHERE nome='Hospital Central S.A.'")->fetchColumn() === 'S001');
engine($B, $my)->pull();

echo "5. Conflito (dois computadores alteram o mesmo registro)\n";
$a->exec("UPDATE item SET nome = 'Dobra (A)' WHERE id = 1");
$b->exec("UPDATE item SET nome = 'Dobra (B)' WHERE id = 1");
flush($A, $my);                              // A envia primeiro
[$s2, $f2, $c2] = flush($B, $my);            // B detecta conflito
check('conflito detectado em B', $c2 === 1, "sent=$s2 failed=$f2 conflicts=$c2");
check('central mantém a versão de A (não sobrescreve silenciosamente)', $my->query("SELECT nome FROM item")->fetchColumn() === 'Dobra (A)');
check('B passou a ter a versão central', $b->query("SELECT nome FROM item WHERE id=1")->fetchColumn() === 'Dobra (A)');
$cf = $b->query("SELECT * FROM sync_conflict")->fetch();
check('conflito registrado com a versão local descartada', $cf && str_contains((string) $cf['local_payload'], 'Dobra (B)') && $cf['resolution'] === 'central_wins', json_encode($cf));
check('operação marcada como conflict (não fica pendente)', (int) $b->query("SELECT COUNT(*) FROM sync_queue WHERE status='conflict'")->fetchColumn() === 1);

echo "6. Exclusão propagada\n";
$a->exec("INSERT INTO pesagem (valor_bruto, valor_liquido, id_tara, id_cliente, id_item) VALUES (50, 47.5, 1, 1, 1)");
flush($A, $my);
engine($B, $my)->pull();
check('B tem 2 pesagens', (int) $b->query("SELECT COUNT(*) FROM pesagem")->fetchColumn() === 2);
$a->exec("DELETE FROM pesagem WHERE valor_bruto = 50");
flush($A, $my);
check('excluída no central + tombstone', (int) $my->query("SELECT COUNT(*) FROM pesagem")->fetchColumn() === 1 && (int) $my->query("SELECT COUNT(*) FROM lp_sync_tombstone")->fetchColumn() === 1);
engine($B, $my)->pull();
check('B excluiu localmente', (int) $b->query("SELECT COUNT(*) FROM pesagem")->fetchColumn() === 1);
$a->exec("INSERT INTO pesagem (valor_bruto, valor_liquido, id_tara, id_cliente, id_item) VALUES (60, 57.5, 1, 1, 1)");
$a->exec("DELETE FROM pesagem WHERE valor_bruto = 60");       // criada e excluída antes de enviar
[$s, $f, $c] = flush($A, $my);
check('criar+excluir antes do envio: sem conflito falso, nada sobra no central', $c === 0 && $f === 0 && (int) $my->query("SELECT COUNT(*) FROM pesagem WHERE valor_bruto=60")->fetchColumn() === 0, "s=$s f=$f c=$c");

echo "7. Alterações feitas diretamente no MySQL (sistemas legados)\n";
$my->exec("INSERT INTO cliente (nome, contrato_id) VALUES ('Cliente do sistema web', 'S999')");
$cid = (int) $my->lastInsertId();
$my->exec("INSERT INTO peso_entrada (data_hora, id_cliente, peso_kg) VALUES ('2026-11-08 06:00:00', $cid, 33.3)");   // importação de planilha
$stats = engine($A, $my)->scan();
check('varredura mapeou registros novos', $stats['mapped'] === 2, json_encode($stats));
engine($A, $my)->pull();
check('A recebeu cliente e peso de entrada legados', (float) $a->query("SELECT pe.peso_kg FROM peso_entrada pe JOIN cliente c ON c.id = pe.id_cliente WHERE c.nome='Cliente do sistema web'")->fetchColumn() === 33.3);
$my->exec("UPDATE cliente SET nome = 'Cliente web (editado)' WHERE id = $cid");
$stats = engine($A, $my)->scan();
check('varredura detectou edição legada', $stats['changed'] === 1, json_encode($stats));
engine($A, $my)->pull();
check('A recebeu a edição legada', (bool) $a->query("SELECT 1 FROM cliente WHERE nome='Cliente web (editado)'")->fetchColumn());
// Edição legada concorrente com edição local não varrida ainda → conflito, central vence
$a->exec("UPDATE operador SET nome = 'Ana Local' WHERE id = 1");
$my->exec("UPDATE operador SET nome = 'Ana Web' WHERE nome = 'Ana'");
[, , $c] = flush($A, $my);
check('edição legada não varrida ainda gera conflito (central vence)', $c === 1 && $a->query("SELECT nome FROM operador WHERE id=1")->fetchColumn() === 'Ana Web');
$my->exec("DELETE FROM peso_entrada WHERE id_cliente = $cid");
$stats = engine($A, $my)->scan();
check('varredura detectou exclusão legada', $stats['deleted'] === 1, json_encode($stats));
engine($A, $my)->pull();
check('A excluiu o peso de entrada removido no central', !$a->query("SELECT 1 FROM peso_entrada WHERE peso_kg = 33.3")->fetchColumn());

echo "8. Integridade no central\n";
engine($B, $my)->pull();
$bClienteSemUso = $b->query("SELECT id FROM cliente WHERE nome='Hospital Central S.A.'")->fetchColumn();
$b->exec("DELETE FROM peso_entrada WHERE id_cliente = $bClienteSemUso");
$b->exec("DELETE FROM pesagem WHERE id_cliente = $bClienteSemUso");
flush($B, $my);
$b->exec("INSERT INTO sync_runtime(k) VALUES('suppress')");   // simula B desatualizado: pesagem de A ainda existe no central
$b->exec("DELETE FROM sync_runtime");
$a->exec("INSERT INTO pesagem (valor_bruto, valor_liquido, id_tara, id_cliente, id_item) VALUES (70, 67.5, 1, 1, 1)");
flush($A, $my);
$b->exec("DELETE FROM cliente WHERE id = $bClienteSemUso");     // localmente sem uso; no central está em uso
[, , $c] = flush($B, $my);
check('exclusão de cliente em uso no central vira conflito', $c === 1);
check('cliente restaurado em B', (bool) $b->query("SELECT 1 FROM cliente WHERE nome='Hospital Central S.A.'")->fetchColumn());
check('cliente continua no central', (bool) $my->query("SELECT 1 FROM cliente WHERE nome='Hospital Central S.A.'")->fetchColumn());

echo "9. Falhas de conexão e dependências\n";
try { CentralDb::connect(array_replace($m, ['port' => 1, 'connect_timeout' => 2]), $pass); $ok = false; }
catch (PDOException $ex) { $ok = CentralDb::isConnectionError($ex); }
check('servidor inacessível é classificado como erro de conexão', $ok);
$a->exec("INSERT INTO cliente (nome) VALUES ('Durante queda')");
$dead = CentralDb::connect($m, $pass);
$id = $dead->query('SELECT CONNECTION_ID()')->fetchColumn();
$my->exec("KILL $id");
usleep(200000);
try { (new SyncEngine($a, $dead, $A['cfg']))->push(); $thrown = false; }
catch (Throwable $ex) { $thrown = CentralDb::isConnectionError($ex); }
check('queda durante envio interrompe o lote como erro de conexão', $thrown);
$op = $a->query("SELECT status, attempts FROM sync_queue WHERE status <> 'done' AND tabela='cliente' ORDER BY id DESC")->fetch();
check('operação continua pendente e sem penalidade', $op['status'] === 'pending' && (int) $op['attempts'] === 0, json_encode($op));
flush($A, $my);
check('enviada quando a conexão volta', (bool) $my->query("SELECT 1 FROM cliente WHERE nome='Durante queda'")->fetchColumn());
// Filho enviado antes do pai (pai com falha) → aguarda o pai
$a->exec("INSERT INTO tara (valor) VALUES (9.9)");
$taraOp = $a->query("SELECT id FROM sync_queue WHERE tabela='tara' AND status='pending'")->fetchColumn();
$a->exec("UPDATE sync_queue SET next_attempt_at = '2999-01-01' WHERE id = $taraOp");     // pai "travado"
$a->exec("INSERT INTO pesagem (valor_bruto, valor_liquido, id_tara, id_cliente, id_item) VALUES (20, 10.1, (SELECT id FROM tara WHERE valor=9.9), 1, 1)");
$a->exec("UPDATE sync_queue SET next_attempt_at = '2000-01-01' WHERE tabela='pesagem' AND status='pending'");
[, $f] = engine($A, $my)->push();
check('filho aguarda o pai (dependência pendente, sem gravar órfão)', $f === 1 && !$my->query("SELECT 1 FROM pesagem WHERE valor_liquido=10.10")->fetchColumn());
$a->exec("UPDATE sync_queue SET next_attempt_at = '2000-01-01' WHERE status='pending'");
flush($A, $my);
check('após o pai, o filho é enviado', (bool) $my->query("SELECT 1 FROM pesagem WHERE valor_liquido=10.10")->fetchColumn());

echo "10. Reinicialização com pendências\n";
$a->exec("INSERT INTO processo (nome) VALUES ('Antes de reiniciar')");
$path = $a->query("PRAGMA database_list")->fetch()['file'];
$A['db'] = null; $a = null; Database::reset();
$A['db'] = $a = Database::open($path);
check('pendência sobreviveu ao fechamento', pendingCount($a) === 1);
flush($A, $my);
check('pendência enviada após reabrir', (bool) $my->query("SELECT 1 FROM processo WHERE nome='Antes de reiniciar'")->fetchColumn());

echo "11. Consistência final A ⇄ B ⇄ central\n";
engine($A, $my)->scan(); engine($A, $my)->pull(); engine($B, $my)->pull();
foreach (SyncTables::names() as $t) {
    $central = (int) $my->query("SELECT COUNT(*) FROM `$t`")->fetchColumn();
    $ca = (int) $a->query("SELECT COUNT(*) FROM $t")->fetchColumn();
    $cb = (int) $b->query("SELECT COUNT(*) FROM $t")->fetchColumn();
    check("$t: central=$central A=$ca B=$cb", $central === $ca && $ca === $cb);
}
check('sem duplicidade de UUID no central', (int) $my->query("SELECT COUNT(*) - COUNT(DISTINCT uuid) FROM lp_sync_map")->fetchColumn() === 0);
check('integridade referencial em A', !$a->query('PRAGMA foreign_key_check')->fetchAll());
check('integridade referencial em B', !$b->query('PRAGMA foreign_key_check')->fetchAll());

done();
