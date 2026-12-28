<?php
/**
 * Database — conexão operacional da aplicação.
 *
 * Desde a versão desktop (local-first) os Models trabalham SEMPRE com o SQLite local.
 * O MySQL central é acessado somente pelo serviço de sincronização
 * (Services/Sync), em processo separado, para que a interface nunca dependa da rede.
 *
 * A assinatura pública (Database::getConnection(): PDO) foi preservada.
 */

require_once __DIR__ . '/AppConfig.php';
require_once __DIR__ . '/../Services/Database/Sql.php';
require_once __DIR__ . '/../Services/Database/Migrator.php';

class Database {

    private static ?PDO $instance = null;

    public static function getConnection(): PDO {
        if (self::$instance === null) {
            self::$instance = self::open(AppConfig::dbPath());
            // Garante o esquema atualizado (barato: compara PRAGMA user_version).
            Migrator::ensure(self::$instance);
        }
        return self::$instance;
    }

    /** Abre um PDO SQLite configurado (usado também pelo worker e pelos testes). */
    public static function open(string $path): PDO {
        $dir = dirname($path);
        if (!is_dir($dir)) @mkdir($dir, 0700, true);

        $pdo = new PDO('sqlite:' . $path, null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT            => 10,   // espera por lock (segundos)
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA journal_mode = WAL');
        $pdo->exec('PRAGMA synchronous = NORMAL');
        $pdo->exec('PRAGMA busy_timeout = 10000');
        return $pdo;
    }

    /** Usado pelos testes para trocar o banco. */
    public static function reset(?PDO $pdo = null): void {
        self::$instance = $pdo;
    }

    private function __construct() {}
    private function __clone()     {}
}
