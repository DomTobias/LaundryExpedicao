<?php
/**
 * Migrator — migrações versionadas do SQLite local (PRAGMA user_version + schema_migrations).
 *
 * - Cada migração fica em database/migrations/NNNN_nome.php e retorna
 *   ['version' => int, 'name' => string, 'up' => callable(PDO): void].
 * - Antes de migrar um banco que já tem dados, um backup é criado.
 * - Cada migração roda em transação; falha = rollback, banco intacto.
 * - Um lock de arquivo impede que dois processos migrem ao mesmo tempo.
 */
require_once __DIR__ . '/../../Config/AppConfig.php';
require_once __DIR__ . '/Backup.php';

final class Migrator
{
    private static array $checked = [];

    public static function migrations(): array
    {
        $list = [];
        foreach (glob(AppConfig::projectDir() . '/database/migrations/*.php') ?: [] as $file) {
            $m = require $file;
            $list[$m['version']] = $m;
        }
        ksort($list);
        return $list;
    }

    /** Versão mais recente pelo nome dos arquivos (NNNN_nome.php), sem carregá-los. */
    public static function latestVersion(): int
    {
        $max = 0;
        foreach (glob(AppConfig::projectDir() . '/database/migrations/*.php') ?: [] as $file) {
            $max = max($max, (int) basename($file));
        }
        return $max;
    }

    /** Verificação barata; migra só se necessário. */
    public static function ensure(PDO $db): void
    {
        $key = spl_object_id($db);
        if (isset(self::$checked[$key])) return;
        $current = (int) $db->query('PRAGMA user_version')->fetchColumn();
        if ($current < self::latestVersion()) {
            self::migrate($db);
        }
        self::$checked[$key] = true;
    }

    /** Executa as migrações pendentes. Retorna a lista de versões aplicadas. */
    public static function migrate(PDO $db, bool $backup = true): array
    {
        $lockFile = AppConfig::path('migrate.lock');
        $lock = fopen($lockFile, 'c');
        flock($lock, LOCK_EX);
        try {
            $applied = [];
            $current = (int) $db->query('PRAGMA user_version')->fetchColumn();
            $pending = array_filter(self::migrations(), fn($m) => $m['version'] > $current);
            if (!$pending) return [];

            if ($backup && self::hasUserData($db)) {
                Backup::create($db, 'pre-migration-v' . $current);
            }

            foreach ($pending as $m) {
                $db->exec('PRAGMA foreign_keys = OFF');   // necessário para reconstruir tabelas
                $db->beginTransaction();
                try {
                    ($m['up'])($db);
                    $db->exec("CREATE TABLE IF NOT EXISTS schema_migrations (
                        version INTEGER PRIMARY KEY, name TEXT NOT NULL, applied_at TEXT NOT NULL)");
                    $st = $db->prepare('INSERT OR REPLACE INTO schema_migrations (version, name, applied_at) VALUES (?, ?, ?)');
                    $st->execute([$m['version'], $m['name'], date('Y-m-d H:i:s')]);

                    $violations = $db->query('PRAGMA foreign_key_check')->fetchAll();
                    if ($violations) {
                        throw new RuntimeException('Migração geraria violações de chave estrangeira: ' . json_encode(array_slice($violations, 0, 5)));
                    }
                    $db->exec('PRAGMA user_version = ' . (int) $m['version']);
                    $db->commit();
                } catch (Throwable $e) {
                    $db->rollBack();
                    $db->exec('PRAGMA foreign_keys = ON');
                    AppConfig::log('app.log', "Falha na migração {$m['version']}: " . $e->getMessage());
                    throw $e;
                }
                $db->exec('PRAGMA foreign_keys = ON');
                $applied[] = $m['version'];
                AppConfig::log('app.log', "Migração aplicada: {$m['version']} {$m['name']}");
            }
            return $applied;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private static function hasUserData(PDO $db): bool
    {
        $tables = $db->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($tables as $t) {
            if ((int) $db->query('SELECT COUNT(*) FROM "' . str_replace('"', '""', $t) . '"')->fetchColumn() > 0) return true;
        }
        return false;
    }
}
