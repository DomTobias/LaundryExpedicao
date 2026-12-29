<?php
/**
 * AppConfig — caminhos, configuração local e bootstrap comum (servidor web, worker e CLI).
 *
 * Diretório de dados (persistente, fora da pasta de instalação):
 *   - LE_DATA_DIR (definido pelo aplicativo desktop: %LOCALAPPDATA%\LaundryExpedicao)
 *   - fallback de desenvolvimento: <projeto>/data
 *
 * Arquivos em <dados>:
 *   expedicao.db        banco SQLite operacional
 *   config.json         configuração (MySQL, planta, operador, computador) — NÃO versionado
 *   backups/            cópias do banco
 *   logs/               logs (sem senhas)
 */

require_once __DIR__ . '/Secret.php';

final class AppConfig
{
    private static ?array $config = null;
    private static ?int $configMtime = null;

    public const DEFAULTS = [
        'device_id' => null,
        'timezone'  => null,
        'mysql' => [
            'enabled'         => false,
            'host'            => '',
            'port'            => 3306,
            'database'        => 'laundry',
            'user'            => '',
            'password'        => '',      // texto puro só é aceito se não houver password_protected
            'password_protected' => '',   // senha protegida com DPAPI (usuário Windows atual)
            'connect_timeout' => 3,
            'read_timeout'    => 10,
        ],
        'sync' => [
            'heartbeat_seconds'   => 15,
            'pull_seconds'        => 30,   // recebe plantas, operadores, programação e situação do dia
            'undo_seconds'        => 60,   // prazo do Desfazer; o envio só começa depois dele
            'max_attempts'        => 10,   // erros de dados seguidos até o lançamento virar "erro"
        ],
        // Escolhidos pelo TI nas configurações (o operador da expedição não escolhe nada).
        'expedicao' => [
            'planta_id'          => null,     // planta.id do central
            'operador_id'        => null,     // operador.id do central (exp_expedicao.id_operador)
            'computador_nome'    => '',       // ex.: "Expedição 1" (vai em registrado_por)
            'peso_max_pergunta'  => 2000,     // acima disso, pergunta "Está certo?"
        ],
        // Avisos do Farol da Expedição (sirene e voz) neste computador.
        'farol' => [
            'som'            => true,
            'voz'            => true,
            'na_pesagem'     => true,     // também avisa com a tela de pesagem aberta
            'volume'         => 80,       // 0 a 100
            'velocidade'     => 1.0,      // 0,7 a 1,4
            'voz_nome'       => '',       // vazio = melhor voz pt-BR instalada no Windows
            'silenciado_ate' => '',       // 'AAAA-MM-DD HH:MM:SS' (horário local)
        ],
        'backup' => [
            'keep'        => 30,
            'daily'       => true,
        ],
    ];

    public static function projectDir(): string
    {
        return dirname(__DIR__);
    }

    public static function dataDir(): string
    {
        $dir = getenv('LE_DATA_DIR') ?: (self::projectDir() . DIRECTORY_SEPARATOR . 'data');
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        return rtrim($dir, '\\/');
    }

    public static function path(string ...$parts): string
    {
        $p = self::dataDir() . DIRECTORY_SEPARATOR . implode(DIRECTORY_SEPARATOR, $parts);
        $d = dirname($p);
        if (!is_dir($d)) @mkdir($d, 0700, true);
        return $p;
    }

    public static function dbPath(): string    { return getenv('LE_DB_PATH') ?: self::path('expedicao.db'); }
    public static function configPath(): string { return self::path('config.json'); }
    public static function logPath(string $name): string { return self::path('logs', $name); }

    /** Configuração mesclada com os padrões; recarrega se o arquivo mudou. */
    public static function get(): array
    {
        $file = self::configPath();
        clearstatcache(true, $file);
        $mtime = is_file($file) ? filemtime($file) : 0;
        if (self::$config !== null && self::$configMtime === $mtime) {
            return self::$config;
        }

        $data = [];
        if ($mtime) {
            $raw  = file_get_contents($file);
            $data = json_decode((string) $raw, true);
            if (!is_array($data)) {
                self::log('app.log', 'config.json inválido; usando padrões.');
                $data = [];
            }
        }
        $cfg = array_replace_recursive(self::DEFAULTS, $data);

        // device_id estável por instalação
        if (empty($cfg['device_id'])) {
            $cfg['device_id'] = self::uuid();
            $data['device_id'] = $cfg['device_id'];
            self::writeJson($file, $data);
            $mtime = filemtime($file);
        }

        self::$config = $cfg;
        self::$configMtime = $mtime;
        return $cfg;
    }

    /** Atualiza chaves da configuração (mescla) e grava de forma atômica. */
    public static function update(array $changes): array
    {
        $file = self::configPath();
        $data = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
        $data = array_replace_recursive($data, $changes);
        self::writeJson($file, $data);
        self::$config = null;
        return self::get();
    }

    /** Senha do MySQL em texto puro (descriptografada em memória). Nunca registrar em log. */
    public static function mysqlPassword(): string
    {
        $m = self::get()['mysql'];
        if (!empty($m['password_protected'])) {
            $plain = Secret::unprotect($m['password_protected']);
            if ($plain !== null) return $plain;
        }
        return (string) ($m['password'] ?? '');
    }

    public static function writeJson(string $file, array $data): void
    {
        $tmp = $file . '.tmp';
        file_put_contents($tmp, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
        if (!@rename($tmp, $file)) {
            // Windows: rename sobre arquivo existente pode falhar se estiver aberto
            @copy($tmp, $file);
            @unlink($tmp);
        }
    }

    /** Define o fuso horário do PHP igual ao do Windows (o SQLite usa 'localtime' do SO). */
    public static function bootTimezone(): void
    {
        $tz = getenv('LE_TZ') ?: null;
        if (!$tz) {
            try { $tz = self::get()['timezone'] ?? null; } catch (Throwable) { $tz = null; }
        }
        if ($tz && @date_default_timezone_set($tz)) return;

        // Fallback: deriva o deslocamento atual do SO via SQLite ('localtime').
        try {
            $pdo = new PDO('sqlite::memory:');
            $off = (int) $pdo->query("SELECT CAST(strftime('%s','now','localtime') AS INTEGER) - CAST(strftime('%s','now') AS INTEGER)")->fetchColumn();
            $hours = intdiv($off, 3600);
            if ($off % 3600 === 0 && $hours >= -12 && $hours <= 14) {
                // Etc/GMT tem sinal invertido
                $name = $hours === 0 ? 'UTC' : ('Etc/GMT' . ($hours > 0 ? '-' : '+') . abs($hours));
                if (@date_default_timezone_set($name)) return;
            }
        } catch (Throwable) { /* ignora */ }
        if (!ini_get('date.timezone')) date_default_timezone_set('America/Sao_Paulo');
    }

    public static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }

    /** Log simples com rotação (1 MB). Mensagens nunca devem conter senhas. */
    public static function log(string $file, string $msg): void
    {
        try {
            $path = self::logPath($file);
            if (is_file($path) && filesize($path) > 1_048_576) {
                @rename($path, $path . '.1');
            }
            $line = '[' . date('Y-m-d H:i:s') . '] ' . self::redact($msg) . PHP_EOL;
            @file_put_contents($path, $line, FILE_APPEND | LOCK_EX);
        } catch (Throwable) { /* log nunca derruba a aplicação */ }
    }

    /** Remove credenciais conhecidas de mensagens de erro. */
    public static function redact(string $msg): string
    {
        try {
            $m = self::$config['mysql'] ?? null;
            if ($m) {
                foreach ([$m['password'] ?? '', $m['password_protected'] ?? ''] as $s) {
                    if ($s !== '' && strlen($s) >= 3) $msg = str_replace($s, '***', $msg);
                }
            }
        } catch (Throwable) {}
        return preg_replace('/(password|pwd|senha)\s*[=:]\s*\S+/i', '$1=***', $msg);
    }
}
