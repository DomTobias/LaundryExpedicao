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
 * Envio e recebimento: Services/Sync/ExpedicaoSync.php (etapa 4).
 */
require_once __DIR__ . '/../../Config/database.php';
require_once __DIR__ . '/SyncState.php';
require_once __DIR__ . '/CentralDb.php';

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
AppConfig::log('sync.log', 'Serviço de sincronização iniciado (pid ' . getmypid() . ')');

$my = null;
$nextConnectAt = 0.0; $connectBackoff = 5;
$lastHeartbeatWrite = 0.0; $lastPing = 0.0;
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
                        CentralDb::ensureSchema($my);
                        $connectBackoff = 5; $lastPing = $now;
                        $setStatus('connected');
                    }
                } catch (Throwable $e) {
                    $my = null;
                    $nextConnectAt = $now + $connectBackoff;
                    $connectBackoff = min(60, $connectBackoff * 2);
                    $setStatus('disconnected', $e->getMessage());
                }
            }
        } elseif ($now - $lastPing >= (int) $cfg['sync']['heartbeat_seconds']) {
            $my->query('SELECT 1');
            $lastPing = $now;
            $state->set('mysql_checked_at', date('Y-m-d H:i:s'));
        }
    } catch (Throwable $e) {
        $my = null;
        $nextConnectAt = microtime(true) + $connectBackoff;
        if (CentralDb::isConnectionError($e)) {
            $setStatus('disconnected', $e->getMessage());
        } else {
            $state->setMany(['last_error' => mb_substr(AppConfig::redact($e->getMessage()), 0, 500), 'last_error_at' => date('Y-m-d H:i:s')]);
            AppConfig::log('sync.log', 'Erro na sincronização: ' . get_class($e) . ': ' . $e->getMessage());
        }
    }

    if ($once) break;
    usleep(1_000_000);
}
