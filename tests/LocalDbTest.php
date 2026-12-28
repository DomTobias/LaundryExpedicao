<?php
/**
 * Testes do banco local (sem MySQL):
 *   migração do .db legado, esquema, fila de sincronização por triggers,
 *   integridade referencial, transações, persistência e backup/restauração.
 *
 *   php tests/LocalDbTest.php
 */
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../Services/Database/Backup.php';

echo "Migração do banco legado (database/laundry_db_sqlite3.db)\n";
$legacyCopy = getenv('LP_DATA_DIR') . DIRECTORY_SEPARATOR . 'legacy.db';
copy(__DIR__ . '/../database/laundry_db_sqlite3.db', $legacyCopy);
$leg = new PDO('sqlite:' . $legacyCopy);
$leg->exec("INSERT INTO cliente (id, data, nome, synced) VALUES (7, '2026-01-02 08:00:00', 'Cliente legado', 1), (8, NULL, 'Cliente novo local', 0)");
$leg->exec("INSERT INTO item (id, data, nome) VALUES (3, '2026-01-02 08:00:00', 'Dobra')");
$leg->exec("INSERT INTO tara (id, data, valor) VALUES (4, '2026-01-02 08:00:00', 2.5)");
$leg->exec("INSERT INTO operador (id, data, nome) VALUES (2, '2026-01-02', 'Ana')");
$leg->exec("INSERT INTO processo (id, data, nome) VALUES (2, '2026-01-02', 'Toalha')");
$leg->exec("INSERT INTO pesagem (data, valor_bruto, valor_liquido, id_tara, id_cliente, id_item, synced) VALUES ('2026-01-02 09:00:00', 10, 7.5, 4, 7, 3, 0)");
$leg->exec("INSERT INTO secagem (data, secadora, id_operador, id_processo, synced) VALUES ('2026-01-02 09:30:00', '5', 2, 2, 1)");
$leg = null;

$db = Database::open($legacyCopy);
$applied = Migrator::migrate($db);
check('migração aplicada (v1)', $applied === [1] && (int) $db->query('PRAGMA user_version')->fetchColumn() === 1);
check('registros legados preservados com os mesmos IDs', $db->query("SELECT nome FROM cliente WHERE id = 7")->fetchColumn() === 'Cliente legado');
check('cadastro legado sincronizado vinculado ao ID central', (int) $db->query("SELECT remote_id FROM cliente WHERE id = 7")->fetchColumn() === 7);
check('cadastro legado não sincronizado sem vínculo', $db->query("SELECT remote_id FROM cliente WHERE id = 8")->fetchColumn() === null);
check('data nula do legado preenchida', $db->query("SELECT data FROM cliente WHERE id = 8")->fetchColumn() !== null);
check('todos os registros têm UUID', (int) $db->query("SELECT COUNT(*) FROM cliente WHERE uuid IS NULL OR length(uuid) <> 36")->fetchColumn() === 0);
$q = $db->query("SELECT tabela, operacao FROM sync_queue ORDER BY id")->fetchAll(PDO::FETCH_NUM);
check('pendentes legados enfileirados (cliente novo + pesagem)', $q === [['cliente', 'INSERT'], ['pesagem', 'INSERT']], json_encode($q));
$payload = json_decode($db->query("SELECT payload FROM sync_queue WHERE tabela='pesagem'")->fetchColumn(), true);
check('payload da pesagem referencia pais por UUID', $payload['id_cliente'] === $db->query("SELECT uuid FROM cliente WHERE id=7")->fetchColumn(), json_encode($payload));
check('secagem legada já sincronizada não foi reenfileirada', (int) $db->query("SELECT COUNT(*) FROM sync_queue WHERE tabela='secagem'")->fetchColumn() === 0);
check('sync_log legado preservado', (bool) $db->query("SELECT 1 FROM sqlite_master WHERE name='legacy_sync_log'")->fetchColumn());
check('tabelas peso_entrada e limpeza_felpas criadas', (int) $db->query("SELECT COUNT(*) FROM sqlite_master WHERE name IN ('peso_entrada','limpeza_felpas')")->fetchColumn() === 2);
check('integridade ok', $db->query('PRAGMA integrity_check')->fetchColumn() === 'ok' && !$db->query('PRAGMA foreign_key_check')->fetchAll());
check('backup pré-migração criado', (bool) glob(Backup::dir() . DIRECTORY_SEPARATOR . '*pre-migration-v0*.db'));
check('migrar de novo não altera nada', Migrator::migrate($db) === []);

echo "Fila de sincronização (triggers)\n";
$db = freshDb();
$db->exec("INSERT INTO cliente (nome) VALUES ('A')");
$db->exec("INSERT INTO item (nome) VALUES ('Dobra')");
$db->exec("INSERT INTO tara (valor) VALUES (1.5)");
$db->exec("INSERT INTO pesagem (valor_bruto, valor_liquido, id_tara, id_cliente, id_item) VALUES (10, 8.5, 1, 1, 1)");
$db->exec("UPDATE pesagem SET valor_bruto = 11 WHERE id = 1");
$db->exec("DELETE FROM pesagem WHERE id = 1");
$ops = $db->query("SELECT tabela, operacao FROM sync_queue ORDER BY id")->fetchAll(PDO::FETCH_NUM);
check('INSERT/UPDATE/DELETE enfileirados em ordem', $ops === [['cliente','INSERT'],['item','INSERT'],['tara','INSERT'],['pesagem','INSERT'],['pesagem','UPDATE'],['pesagem','DELETE']], json_encode($ops));
check('cada operação tem op_uuid único', (int) $db->query("SELECT COUNT(DISTINCT op_uuid) FROM sync_queue")->fetchColumn() === 6);
check('data padrão = horário local', substr((string) $db->query("SELECT data FROM cliente WHERE id=1")->fetchColumn(), 0, 13) === date('Y-m-d H'));
$db->exec("UPDATE cliente SET remote_id = 99 WHERE id = 1");
check('alteração só de metadados não gera operação', (int) $db->query("SELECT COUNT(*) FROM sync_queue")->fetchColumn() === 6);
$db->exec("INSERT INTO sync_runtime (k) VALUES ('suppress')");
$db->exec("INSERT INTO cliente (nome) VALUES ('Vindo do MySQL')");
$db->exec("DELETE FROM sync_runtime WHERE k='suppress'");
check('escritas do sincronizador não voltam para a fila', (int) $db->query("SELECT COUNT(*) FROM sync_queue")->fetchColumn() === 6);
try { $db->exec("UPDATE cliente SET uuid = 'x' WHERE id = 1"); $ro = false; } catch (PDOException) { $ro = true; }
check('UUID imutável', $ro);

echo "Integridade e transações\n";
try { $db->exec("INSERT INTO pesagem (valor_bruto, valor_liquido, id_tara, id_cliente, id_item) VALUES (1,1,999,1,1)"); $fk = false; } catch (PDOException) { $fk = true; }
check('chave estrangeira inválida rejeitada', $fk);
$before = (int) $db->query("SELECT COUNT(*) FROM sync_queue")->fetchColumn();
$db->exec("INSERT INTO pesagem (valor_bruto, valor_liquido, id_tara, id_cliente, id_item) VALUES (1,1,1,1,1)");
try { $db->exec("DELETE FROM cliente WHERE id = 1"); $del = false; } catch (PDOException) { $del = true; }
check('cliente com pesagem não pode ser excluído', $del);
check('falha não deixou operação órfã na fila', (int) $db->query("SELECT COUNT(*) FROM sync_queue")->fetchColumn() === $before + 1);
$db->beginTransaction();
$db->exec("INSERT INTO cliente (nome) VALUES ('rollback')");
$db->rollBack();
check('rollback desfaz registro e operação da fila', !$db->query("SELECT 1 FROM cliente WHERE nome='rollback'")->fetchColumn()
    && (int) $db->query("SELECT COUNT(*) FROM sync_queue")->fetchColumn() === $before + 1);
try { $db->exec("INSERT INTO cliente (nome) VALUES (NULL)"); $nn = false; } catch (PDOException) { $nn = true; }
check('NOT NULL aplicado', $nn);

echo "Persistência e backup\n";
$path = $db->query("PRAGMA database_list")->fetch()['file'];
$db = null; Database::reset();
$db2 = Database::open($path);
check('dados persistem após fechar/abrir', (int) $db2->query("SELECT COUNT(*) FROM cliente")->fetchColumn() === 2);
check('fila persiste após fechar/abrir', (int) $db2->query("SELECT COUNT(*) FROM sync_queue WHERE status='pending'")->fetchColumn() === $before + 1);
$bk = Backup::create($db2, 'teste');
$db2->exec("DELETE FROM pesagem");
$db2 = null;
Backup::restore($bk, $path);
$db3 = Database::open($path);
check('restauração recupera os dados', (int) $db3->query("SELECT COUNT(*) FROM pesagem")->fetchColumn() === 1);
check('backup pre-restore criado', (bool) glob(Backup::dir() . DIRECTORY_SEPARATOR . '*pre-restore*.db'));

done();
