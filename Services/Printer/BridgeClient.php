<?php
/**
 * BridgeClient — cliente HTTP do serviço local de impressão (print-bridge/server.py).
 *
 * O serviço escuta apenas em 127.0.0.1 e exige o token compartilhado (cabeçalho X-LP-Token).
 * Porta e token vêm do aplicativo desktop (LP_BRIDGE_PORT / LP_BRIDGE_TOKEN); em
 * desenvolvimento, o token é lido/gerado em <dados>/bridge.token e a porta padrão é 3131.
 */
require_once __DIR__ . '/../../Config/AppConfig.php';

final class BridgeException extends RuntimeException {}

final class BridgeClient
{
    public static function port(): int
    {
        return (int) (getenv('LP_BRIDGE_PORT') ?: 3131);
    }

    public static function token(): string
    {
        $t = getenv('LP_BRIDGE_TOKEN');
        if ($t) return $t;
        $file = AppConfig::path('bridge.token');
        if (!is_file($file)) file_put_contents($file, bin2hex(random_bytes(24)), LOCK_EX);
        return trim((string) file_get_contents($file));
    }

    /** @throws BridgeException quando o serviço não responde */
    public static function request(string $method, string $path, ?array $body = null, int $timeout = 10): array
    {
        $headers = "X-LP-Token: " . self::token() . "\r\nConnection: close\r\n";
        $content = '';
        if ($body !== null) {
            $content  = json_encode($body, JSON_UNESCAPED_UNICODE);
            $headers .= "Content-Type: application/json\r\nContent-Length: " . strlen($content) . "\r\n";
        }
        $ctx = stream_context_create(['http' => [
            'method'        => $method,
            'header'        => $headers,
            'content'       => $content,
            'timeout'       => $timeout,
            'ignore_errors' => true,
        ]]);
        $url = 'http://127.0.0.1:' . self::port() . $path;
        $res = @file_get_contents($url, false, $ctx);
        if ($res === false) {
            throw new BridgeException('O serviço de impressão não está respondendo. Reinicie o aplicativo; se persistir, verifique os logs.');
        }
        $json = json_decode($res, true);
        if (!is_array($json)) throw new BridgeException('Resposta inválida do serviço de impressão.');
        return $json;
    }

    public static function online(): bool
    {
        try { return (self::request('GET', '/health', null, 2)['ok'] ?? false) === true; }
        catch (Throwable) { return false; }
    }

    public static function printers(): array
    {
        return self::request('GET', '/printers', null, 8);
    }

    /** Envia bytes RAW e aguarda a confirmação do spooler. */
    public static function printRaw(string $printer, string $bytes, string $docName): array
    {
        return self::request('POST', '/print', [
            'printer'  => $printer,
            'data_b64' => base64_encode($bytes),
            'doc_name' => mb_substr($docName, 0, 60),
            'wait'     => 8,
        ], 25);
    }
}
