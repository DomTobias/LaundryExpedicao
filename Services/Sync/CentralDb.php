<?php
/**
 * CentralDb — conexão com o MySQL central (o banco do LaundryControl).
 *
 * IMPORTANTE: o banco central é compartilhado. Este aplicativo NUNCA cria nem altera tabelas
 * de negócio. As tabelas da expedição (planta, exp_rota_programacao, exp_agenda, exp_expedicao,
 * exp_auditoria) são do LaundryControl. A única tabela que pode ser criada aqui é
 * lp_sync_applied_ops (idempotência dos envios), a mesma usada pelo LaundryProduction.
 */
require_once __DIR__ . '/../../Config/AppConfig.php';

final class CentralDb
{
    /** Tabelas do LaundryControl que precisam existir. */
    public const TABELAS_EXP = ['planta', 'operador', 'cliente', 'exp_rota_programacao', 'exp_agenda', 'exp_expedicao', 'exp_auditoria'];

    public const MSG_SEM_TABELAS = 'Abra a tela Expedição no LaundryControl uma vez para criar as tabelas';

    public const MSG_SEM_APPLIED_OPS = 'O usuário do MySQL não consegue criar a tabela lp_sync_applied_ops (falta a permissão CREATE, veja o README)';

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

    /** Erros de rede/conexão (não penalizam o lançamento da fila). */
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

    /** Tabelas do LaundryControl que faltam no banco central (lista vazia = tudo certo). */
    public static function missingTables(PDO $my): array
    {
        $st = $my->query("SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE()");
        $have = array_map('strtolower', $st->fetchAll(PDO::FETCH_COLUMN));
        return array_values(array_diff(self::TABELAS_EXP, $have));
    }

    /** Cria a única tabela própria (idempotente). Mesma estrutura da criada pelo LaundryProduction. */
    public static function ensureSchema(PDO $my): void
    {
        $my->exec("CREATE TABLE IF NOT EXISTS lp_sync_applied_ops (
            op_uuid       CHAR(36)    NOT NULL PRIMARY KEY,
            tabela        VARCHAR(40) NOT NULL,
            record_uuid   CHAR(36)    NOT NULL,
            operacao      VARCHAR(10) NOT NULL,
            applied_at    DATETIME(3) NOT NULL,
            origin_device VARCHAR(64) NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Laundry desktop: idempotência'");
    }
}
