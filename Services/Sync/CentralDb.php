<?php
/**
 * CentralDb — conexão com o MySQL central e preparação do esquema de sincronização.
 *
 * IMPORTANTE: o banco central é compartilhado com outros sistemas. Esta classe
 * NUNCA altera tabelas existentes; cria apenas tabelas próprias com prefixo lp_:
 *   lp_sync_map         uuid ↔ id do MySQL, hash do último estado sincronizado, updated_at (cursor)
 *   lp_sync_tombstone   exclusões (para propagar às outras estações)
 *   lp_sync_applied_ops operações já aplicadas (idempotência de reenvios)
 * As tabelas de negócio só são criadas se ainda não existirem (banco central novo).
 */
require_once __DIR__ . '/../../Config/AppConfig.php';
require_once __DIR__ . '/SyncTables.php';

final class CentralDb
{
    public static function isConfigured(?array $cfg = null): bool
    {
        $m = ($cfg ?? AppConfig::get())['mysql'];
        return !empty($m['enabled']) && !empty($m['host']) && !empty($m['database']) && !empty($m['user']);
    }

    /** Abre conexão com timeouts curtos (conexão e leitura). Lança PDOException. */
    public static function connect(?array $mysqlCfg = null, ?string $password = null): PDO
    {
        $m = $mysqlCfg ?? AppConfig::get()['mysql'];
        $password ??= AppConfig::mysqlPassword();

        // Sem isso, um servidor que aceita TCP mas não responde trava o processo por 60 s.
        ini_set('default_socket_timeout', (string) max(2, (int) ($m['read_timeout'] ?? 10)));
        @ini_set('mysqlnd.net_read_timeout', (string) max(2, (int) ($m['read_timeout'] ?? 10)));

        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $m['host'], (int) ($m['port'] ?: 3306), $m['database']);

        $pdo = new PDO($dsn, $m['user'], $password, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_TIMEOUT            => max(1, (int) ($m['connect_timeout'] ?? 3)),
            PDO::ATTR_STRINGIFY_FETCHES  => true,
        ]);
        $pdo->exec("SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED");
        $pdo->exec("SET SESSION innodb_lock_wait_timeout = 10");
        return $pdo;
    }

    /** Erros de rede/conexão (não penalizam a operação da fila). */
    public static function isConnectionError(Throwable $e): bool
    {
        if (!$e instanceof PDOException) return false;
        $info = $e->errorInfo ?? [];
        $code = (int) ($info[1] ?? 0);
        if (in_array($code, [2002, 2003, 2005, 2006, 2013, 2055, 1040, 1053, 1205], true)) return true;
        $msg = strtolower($e->getMessage());
        foreach (['gone away', 'lost connection', 'connection refused', 'timed out', 'timeout', 'no connection',
                  'actively refused', 'network', 'error while reading', 'error while sending'] as $s) {
            if (str_contains($msg, $s)) return true;
        }
        return false;
    }

    /** Cria as tabelas de controle (idempotente, somente CREATE TABLE IF NOT EXISTS). */
    public static function ensureSchema(PDO $my): void
    {
        $my->exec("CREATE TABLE IF NOT EXISTS lp_sync_map (
            tabela        VARCHAR(40) NOT NULL,
            remote_id     INT         NOT NULL,
            uuid          CHAR(36)    NOT NULL,
            row_hash      CHAR(32)    NOT NULL,
            updated_at    DATETIME(3) NOT NULL,
            origin_device VARCHAR(64) NULL,
            PRIMARY KEY (tabela, remote_id),
            UNIQUE KEY uq_lp_sync_map_uuid (uuid),
            KEY idx_lp_sync_map_cursor (tabela, updated_at, remote_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Laundry Production desktop: mapa UUID <-> ID'");

        $my->exec("CREATE TABLE IF NOT EXISTS lp_sync_tombstone (
            id            BIGINT      NOT NULL AUTO_INCREMENT PRIMARY KEY,
            tabela        VARCHAR(40) NOT NULL,
            uuid          CHAR(36)    NOT NULL,
            remote_id     INT         NULL,
            deleted_at    DATETIME(3) NOT NULL,
            origin_device VARCHAR(64) NULL,
            KEY idx_lp_tomb_uuid (uuid)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Laundry Production desktop: exclusões'");

        $my->exec("CREATE TABLE IF NOT EXISTS lp_sync_applied_ops (
            op_uuid       CHAR(36)    NOT NULL PRIMARY KEY,
            tabela        VARCHAR(40) NOT NULL,
            record_uuid   CHAR(36)    NOT NULL,
            operacao      VARCHAR(10) NOT NULL,
            applied_at    DATETIME(3) NOT NULL,
            origin_device VARCHAR(64) NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Laundry Production desktop: idempotência'");

        // Tabelas de negócio: só para banco central novo (no existente, são no-op).
        $ddl = [
            'cliente'  => "id INT AUTO_INCREMENT PRIMARY KEY, data DATETIME DEFAULT CURRENT_TIMESTAMP, nome VARCHAR(150) NOT NULL",
            'item'     => "id INT AUTO_INCREMENT PRIMARY KEY, data DATETIME DEFAULT CURRENT_TIMESTAMP, nome VARCHAR(150) NOT NULL",
            'tara'     => "id INT AUTO_INCREMENT PRIMARY KEY, data DATETIME DEFAULT CURRENT_TIMESTAMP, valor DECIMAL(10,2) NOT NULL",
            'operador' => "id INT AUTO_INCREMENT PRIMARY KEY, data DATETIME DEFAULT CURRENT_TIMESTAMP, nome VARCHAR(150) NOT NULL",
            'processo' => "id INT AUTO_INCREMENT PRIMARY KEY, data DATETIME DEFAULT CURRENT_TIMESTAMP, nome VARCHAR(150) NOT NULL",
            'pesagem'  => "id INT AUTO_INCREMENT PRIMARY KEY, data DATETIME DEFAULT CURRENT_TIMESTAMP,
                           valor_bruto DECIMAL(10,2) NOT NULL, valor_liquido DECIMAL(10,2) NOT NULL,
                           id_tara INT NOT NULL, id_cliente INT NOT NULL, id_item INT NOT NULL,
                           FOREIGN KEY (id_tara) REFERENCES tara(id), FOREIGN KEY (id_cliente) REFERENCES cliente(id),
                           FOREIGN KEY (id_item) REFERENCES item(id)",
            'secagem'  => "id INT AUTO_INCREMENT PRIMARY KEY, data DATETIME DEFAULT CURRENT_TIMESTAMP, secadora VARCHAR(100),
                           id_operador INT NOT NULL, id_processo INT NOT NULL,
                           FOREIGN KEY (id_operador) REFERENCES operador(id), FOREIGN KEY (id_processo) REFERENCES processo(id)",
            'peso_entrada' => "id INT AUTO_INCREMENT PRIMARY KEY, data_hora DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                           id_cliente INT NOT NULL, peso_kg DECIMAL(10,2) NOT NULL, observacao VARCHAR(255) NULL,
                           KEY idx_pe_cliente_data (id_cliente, data_hora), FOREIGN KEY (id_cliente) REFERENCES cliente(id)",
            'limpeza_felpas' => "id INT AUTO_INCREMENT PRIMARY KEY, data_hora DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                           id_operador INT NOT NULL, secadora VARCHAR(10) NOT NULL, KEY idx_lf_data (data_hora),
                           FOREIGN KEY (id_operador) REFERENCES operador(id)",
        ];
        foreach (SyncTables::names() as $t) {
            $my->exec("CREATE TABLE IF NOT EXISTS `$t` ({$ddl[$t]}) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        }
    }

    /** Expressão SQL (MySQL) do hash das colunas de negócio de uma linha. */
    public static function hashExpr(string $table, string $alias = 't'): string
    {
        $parts = array_map(fn($c) => "COALESCE(CAST($alias.`$c` AS CHAR), '\\\\N')", SyncTables::def($table)['cols']);
        return 'MD5(CONCAT_WS(\'|\', ' . implode(', ', $parts) . '))';
    }
}
