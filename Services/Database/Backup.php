<?php
/**
 * Backup — cópias consistentes do banco SQLite (VACUUM INTO, seguro com WAL e
 * com a aplicação em uso) e restauração.
 */
require_once __DIR__ . '/../../Config/AppConfig.php';

final class Backup
{
    public static function dir(): string
    {
        $d = AppConfig::dataDir() . DIRECTORY_SEPARATOR . 'backups';
        if (!is_dir($d)) @mkdir($d, 0700, true);
        return $d;
    }

    /** Cria um backup e retorna o caminho. $reason entra no nome do arquivo. */
    public static function create(PDO $db, string $reason = 'manual'): string
    {
        $reason = preg_replace('/[^a-z0-9_-]+/i', '-', $reason);
        $file = self::dir() . DIRECTORY_SEPARATOR . 'expedicao_' . date('Ymd_His') . "_{$reason}.db";
        $i = 1;
        while (file_exists($file)) {
            $file = preg_replace('/(\.db)$/', "_$i.db", $file); $i++;
        }
        $db->exec('VACUUM INTO ' . $db->quote($file));
        AppConfig::log('backup.log', "Backup criado: " . basename($file));
        self::rotate();
        return $file;
    }

    /** Backup diário automático (uma vez por dia, no primeiro uso). */
    public static function daily(PDO $db): ?string
    {
        $cfg = AppConfig::get()['backup'];
        if (empty($cfg['daily'])) return null;
        $today = date('Ymd');
        foreach (glob(self::dir() . DIRECTORY_SEPARATOR . "expedicao_{$today}_*_daily*.db") ?: [] as $_) {
            return null;
        }
        return self::create($db, 'daily');
    }

    public static function list(): array
    {
        $files = glob(self::dir() . DIRECTORY_SEPARATOR . 'expedicao_*.db') ?: [];
        rsort($files);
        return array_map(fn($f) => ['file' => basename($f), 'size' => filesize($f), 'mtime' => date('Y-m-d H:i:s', filemtime($f))], $files);
    }

    private static function rotate(): void
    {
        $keep  = max(3, (int) (AppConfig::get()['backup']['keep'] ?? 30));
        $files = glob(self::dir() . DIRECTORY_SEPARATOR . 'expedicao_*.db') ?: [];
        // Backups de migração nunca são removidos automaticamente.
        $files = array_values(array_filter($files, fn($f) => !str_contains($f, 'pre-migration')));
        rsort($files);
        foreach (array_slice($files, $keep) as $old) @unlink($old);
    }

    /**
     * Restaura um backup (somente com o aplicativo fechado — usado pelo CLI).
     * Antes de substituir, salva o banco atual como "pre-restore".
     */
    public static function restore(string $backupFile, string $dbPath): void
    {
        if (!is_file($backupFile)) throw new RuntimeException("Backup não encontrado: $backupFile");
        $check = new PDO('sqlite:' . $backupFile);
        $ok = $check->query('PRAGMA integrity_check')->fetchColumn();
        $check = null;
        if ($ok !== 'ok') throw new RuntimeException("Backup corrompido: $ok");

        if (is_file($dbPath)) {
            $cur = new PDO('sqlite:' . $dbPath);
            self::create($cur, 'pre-restore');
            $cur = null;
        }
        foreach (['', '-wal', '-shm'] as $suf) {
            if (is_file($dbPath . $suf)) @unlink($dbPath . $suf);
        }
        if (!copy($backupFile, $dbPath)) throw new RuntimeException('Falha ao copiar o backup.');
        AppConfig::log('backup.log', 'Banco restaurado de ' . basename($backupFile));
    }
}
