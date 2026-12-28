<?php
/**
 * Serviço de sincronização (processo separado, iniciado pelo aplicativo desktop).
 *
 *   php Services/Sync/worker.php            (loop contínuo)
 *   php Services/Sync/worker.php --once     (um ciclo; usado em testes/diagnóstico)
 *
 * - Testa a conexão com o MySQL periodicamente (heartbeat) com timeout curto;
 *   quando cai, tenta reconectar com backoff (5 s → 60 s) sem consultar em excesso.
 * - Confere se as tabelas do LaundryControl existem (nunca as cria).
 * - Grava estado em sync_state (lido pela interface).
 * - Lock exclusivo impede duas instâncias.
 *
 * - Recebe plantas, operadores, programação e situação do dia a cada sync.pull_seconds
 *   e envia os lançamentos vencidos, um por vez (Services/Sync/ExpedicaoSync.php).
 */
require_once __DIR__ . '/../../Config/database.php';
require_once __DIR__ . '/SyncState.php';
require_once __DIR__ . '/CentralDb.php';
require_once __DIR__ . '/ExpedicaoSync.php';

AppConfig::bootTimezone();
ini_set('display_errors', 'stderr');
set_time_limit(0);

$once = in_array('--once', $argv ?? [], true);

$lock = fopen(AppConfig::path('sync-worker.lock'), 'c');
if (!flock($lock, LOCK_EX | LOCK_NB)) {
    fwrite(STDERR, "Outro processo de sincronização já está em execução.\n");
    exit(2);
}

$local = Database::getConnection();
$state = new SyncState($local);
$state->setMany(['worker_pid' => getmypid(), 'worker_started_at' => date('Y-m-d H:i:s'), 'syncing' => '0']);
// O que ficou "enviando" numa queda volta para a fila (o op_uuid no central evita duplicar).
$recuperados = ExpedicaoSync::recuperarEnviando($local);
if ($recuperados) AppConfig::log('sync.log', "$recuperados lançamento(s) interrompido(s) voltaram para a fila.");
AppConfig::log('sync.log', 'Serviço de sincronização iniciado (pid ' . getmypid() . ')');

$my = null;
$nextConnectAt = 0.0; $connectBackoff = 5;
$lastHeartbeatWrite = 0.0; $lastPing = 0.0; $lastPull = 0.0;
$lastStatus = null;

$setStatus = function (string $status, ?string $error = null) use ($state, &$lastStatus) {
    $kv = ['mysql_status' => $status, 'mysql_checked_at' => date('Y-m-d H:i:s')];
    if ($error !== null) {
        $kv['last_error'] = mb_substr(AppConfig::redact($error), 0, 500);
        $kv['last_error_at'] = date('Y-m-d H:i:s');
    }
    $state->setMany($kv);
    if ($status !== $lastStatus) {
        AppConfig::log('sync.log', "MySQL: $status" . ($error ? " — " . AppConfig::redact($error) : ''));
        $lastStatus = $status;
    }
};

// Backup diário do banco local (uma vez por dia).
try { Backup::daily($local); } catch (Throwable $e) { AppConfig::log('backup.log', 'Falha no backup diário: ' . $e->getMessage()); }

while (true) {
    $now = microtime(true);
    $cfg = AppConfig::get();

    if ($now - $lastHeartbeatWrite >= 5) {
        $state->set('worker_heartbeat', date('Y-m-d H:i:s'));
        $lastHeartbeatWrite = $now;
    }

    if (!CentralDb::isConfigured($cfg)) {
        if ($lastStatus !== 'not_configured') $setStatus('not_configured');
        $my = null;
        if ($once) break;
        sleep(2);
        continue;
    }

    try {
        if ($my === null) {
            if ($now >= $nextConnectAt) {
                try {
                    $my = CentralDb::connect($cfg['mysql']);
                    $missing = CentralDb::missingTables($my);
                    if ($missing) {
                        $my = null;
                        $nextConnectAt = $now + 60;
                        $setStatus('schema_missing', CentralDb::MSG_SEM_TABELAS . ' (faltam: ' . implode(', ', $missing) . ').');
                    } else {
                        try {
                            CentralDb::ensureSchema($my);
                        } catch (PDOException $e) {
                            if (CentralDb::isConnectionError($e)) throw $e;
                            // Sem CREATE em lp_sync_applied_ops nada pode ser enviado com segurança: "faltam tabelas".
                            $my = null;
                            $nextConnectAt = $now + 60;
                            $setStatus('schema_missing', CentralDb::MSG_SEM_APPLIED_OPS . ' — ' . $e->getMessage());
                        }
                        if ($my !== null) {
                            $connectBackoff = 5; $lastPing = $now; $lastPull = 0.0;
                            $setStatus('connected');
                        }
                    }
                } catch (Throwable $e) {
                    $my = null;
                    $nextConnectAt = $now + $connectBackoff;
                    $connectBackoff = min(60, $connectBackoff * 2);
                    $setStatus(CentralDb::isConnectionError($e) ? 'disconnected' : 'error', $e->getMessage());
                }
            }
        } elseif ($now - $lastPing >= (int) $cfg['sync']['heartbeat_seconds']) {
            $my->query('SELECT 1');
            $lastPing = $now;
            $state->set('mysql_checked_at', date('Y-m-d H:i:s'));
        }

        if ($my !== null) {
            $sync  = new ExpedicaoSync($local, $my);
            $force = $state->get('force_sync') === '1';
            if ($force) $state->set('force_sync', '0');
            if ($force || $lastPull === 0.0 || $now - $lastPull >= (int) $cfg['sync']['pull_seconds']) {
                $sync->pull();
                $lastPull = $now;
            }
            $due = (int) $local->query("SELECT COUNT(*) FROM sync_queue WHERE status = 'pending'
                                          AND next_attempt_at <= strftime('%Y-%m-%d %H:%M:%f','now')")->fetchColumn();
            if ($due > 0) {
                $state->set('syncing', '1');
                try { $sync->push(); } finally { $state->set('syncing', '0'); }
                $state->set('last_sync_at', date('Y-m-d H:i:s'));
            }
            if ($lastStatus !== 'connected') $setStatus('connected');
        }
    } catch (Throwable $e) {
        $my = null;
        $nextConnectAt = microtime(true) + $connectBackoff;
        if (CentralDb::isConnectionError($e)) {
            $setStatus('disconnected', $e->getMessage());
        } else {
            // Ex.: permissão faltando no MySQL. Tenta de novo com espera crescente; a tela mostra "Chame o TI".
            $connectBackoff = min(60, $connectBackoff * 2);
            $setStatus('error', get_class($e) . ': ' . $e->getMessage());
        }
    }

    if ($once) break;
    usleep(1_000_000);
}
