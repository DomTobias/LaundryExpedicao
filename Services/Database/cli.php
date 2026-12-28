<?php
/**
 * Ferramenta de manutenção do banco local.
 *
 *   php Services/Database/cli.php migrate             aplica migrações pendentes (com backup)
 *   php Services/Database/cli.php backup              cria backup manual
 *   php Services/Database/cli.php list-backups        lista backups
 *   php Services/Database/cli.php restore <arquivo>   restaura (feche o aplicativo antes!)
 *   php Services/Database/cli.php check               integridade + chaves estrangeiras + fila
 *
 * Usa LP_DATA_DIR (padrão do aplicativo: %LOCALAPPDATA%\LaundryProduction).
 */
require_once __DIR__ . '/../../Config/database.php';
require_once __DIR__ . '/../Sync/SyncTables.php';
AppConfig::bootTimezone();

$cmd = $argv[1] ?? 'help';
$out = fn(string $s) => fwrite(STDOUT, $s . PHP_EOL);

try {
    switch ($cmd) {
        case 'migrate':
            $db = Database::open(AppConfig::dbPath());
            $applied = Migrator::migrate($db);
            $out('Banco: ' . AppConfig::dbPath());
            $out($applied ? 'Migrações aplicadas: ' . implode(', ', $applied) : 'Esquema já atualizado (versão ' . $db->query('PRAGMA user_version')->fetchColumn() . ').');
            break;

        case 'backup':
            $db = Database::getConnection();
            $out('Backup criado: ' . Backup::create($db, 'manual'));
            break;

        case 'list-backups':
            foreach (Backup::list() as $b) $out("{$b['mtime']}  {$b['file']}  " . round($b['size'] / 1024) . ' KB');
            $out('Pasta: ' . Backup::dir());
            break;

        case 'restore':
            $file = $argv[2] ?? '';
            if ($file === '') throw new InvalidArgumentException('Informe o arquivo de backup.');
            if (!is_file($file)) $file = Backup::dir() . DIRECTORY_SEPARATOR . basename($file);
            $lock = fopen(AppConfig::path('sync-worker.lock'), 'c');
            if (!flock($lock, LOCK_EX | LOCK_NB)) throw new RuntimeException('Feche o Laundry Production antes de restaurar.');
            Backup::restore($file, AppConfig::dbPath());
            $db = Database::open(AppConfig::dbPath());
            Migrator::migrate($db);
            $out('Restaurado de ' . basename($file) . '. Backup do estado anterior salvo como "pre-restore".');
            break;

        case 'check':
            $db = Database::getConnection();
            $out('Banco: ' . AppConfig::dbPath());
            $out('Versão do esquema: ' . $db->query('PRAGMA user_version')->fetchColumn());
            $out('integrity_check: ' . $db->query('PRAGMA integrity_check')->fetchColumn());
            $fk = $db->query('PRAGMA foreign_key_check')->fetchAll();
            $out('foreign_key_check: ' . ($fk ? count($fk) . ' violação(ões)' : 'ok'));
            foreach ($db->query("SELECT status, COUNT(*) n FROM sync_queue GROUP BY status") as $r) $out("fila {$r['status']}: {$r['n']}");
            foreach (SyncTables::names() as $t) $out(str_pad($t, 16) . (int) $db->query("SELECT COUNT(*) FROM $t")->fetchColumn());
            break;

        default:
            $out("Uso: php Services/Database/cli.php migrate|backup|list-backups|restore <arquivo>|check");
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Erro: ' . $e->getMessage() . PHP_EOL);
    AppConfig::log('app.log', "CLI $cmd falhou: " . $e->getMessage());
    exit(1);
}
