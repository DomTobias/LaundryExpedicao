<?php
/**
 * Serviço de sincronização (processo separado, iniciado pelo aplicativo desktop).
 *
 *   php Services/Sync/worker.php            (loop contínuo)
 *   php Services/Sync/worker.php --once     (um ciclo; usado em testes/diagnóstico)
 *
 * - Verifica a fila local a cada 1 s (consulta barata no SQLite) → envio imediato.
 * - Testa a conexão com o MySQL periodicamente (heartbeat) com timeout curto;
 *   quando cai, tenta reconectar com backoff (5 s → 60 s) sem consultar em excesso.
 * - Pull incremental a cada sync.pull_seconds; varredura de alterações legadas a cada sync.scan_seconds.
 * - Grava estado em sync_state (lido pela interface).
 * - Lock exclusivo impede duas instâncias.
 */
require_once __DIR__ . '/../../Config/database.php';
require_once __DIR__ . '/SyncEngine.php';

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
$schemaReady = false;
$nextConnectAt = 0.0; $connectBackoff = 5;
$lastHeartbeatWrite = 0.0; $lastPing = 0.0; $lastPull = 0.0; $lastScan = 0.0;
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
        $my = null; $schemaReady = false;
        if ($once) break;
        sleep(2);
        continue;
    }

    $force = $state->get('force_sync') === '1';
    if ($force) { $state->delete('force_sync'); $nextConnectAt = 0; $lastPull = 0; $lastScan = 0; }

    $pending = (int) $local->query("SELECT COUNT(*) FROM sync_queue WHERE status = 'pending'
                                    AND next_attempt_at <= strftime('%Y-%m-%d %H:%M:%f','now')")->fetchColumn();

    try {
        // ── Conexão / heartbeat ─────────────────────────────────────────
        if ($my === null) {
            if ($now >= $nextConnectAt) {
                try {
                    $my = CentralDb::connect($cfg['mysql']);
                    CentralDb::ensureSchema($my);
                    $schemaReady = true;
                    $connectBackoff = 5; $lastPing = $now;
                    $setStatus('connected');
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

        // ── Sincronização ───────────────────────────────────────────────
        if ($my !== null && $schemaReady) {
            $doPull = $force || $now - $lastPull >= (int) $cfg['sync']['pull_seconds'];
            $doScan = $force || $now - $lastScan >= (int) $cfg['sync']['scan_seconds'];

            if ($pending > 0 || $doPull || $doScan) {
                $state->set('syncing', '1');
                $engine = new SyncEngine($local, $my, $cfg);
                try {
                    while ($pending > 0) {
                        [$sent, $failed, $conf] = $engine->push();
                        if ($sent + $conf > 0) $state->set('last_push_at', date('Y-m-d H:i:s'));
                        if ($sent + $failed + $conf === 0) break;
                        $pending = (int) $local->query("SELECT COUNT(*) FROM sync_queue WHERE status = 'pending'
                                    AND next_attempt_at <= strftime('%Y-%m-%d %H:%M:%f','now')")->fetchColumn();
                        if ($failed > 0) break;
                    }
                    if ($doScan) {
                        $s = $engine->scan();
                        $lastScan = microtime(true);
                        if (array_sum($s)) AppConfig::log('sync.log', 'Varredura central: ' . json_encode($s));
                    }
                    if ($doPull || $doScan) {
                        $n = $engine->pull();
                        $lastPull = microtime(true);
                        $state->set('last_pull_at', date('Y-m-d H:i:s'));
                        if ($n) AppConfig::log('sync.log', "Pull: $n registro(s) atualizados do central");
                    }
                    $state->setMany(['last_sync_at' => date('Y-m-d H:i:s'), 'syncing' => '0']);
                } finally {
                    $state->set('syncing', '0');
                }
            }
        }
    } catch (Throwable $e) {
        if (CentralDb::isConnectionError($e)) {
            $my = null; $schemaReady = false;
            $nextConnectAt = microtime(true) + $connectBackoff;
            $setStatus('disconnected', $e->getMessage());
        } else {
            $state->setMany(['last_error' => mb_substr(AppConfig::redact($e->getMessage()), 0, 500), 'last_error_at' => date('Y-m-d H:i:s')]);
            AppConfig::log('sync.log', 'Erro na sincronização: ' . get_class($e) . ': ' . $e->getMessage());
            $my = null; $schemaReady = false;      // reconecta no próximo ciclo
            $nextConnectAt = microtime(true) + 5;
        }
    }

    if ($once) break;
    usleep(1_000_000);
}
