<?php
/**
 * SecurityTest — controles de acesso do servidor local (router.php).
 *
 * Sobe um servidor PHP próprio, numa porta livre, com LE_UI_TOKEN definido (como o
 * aplicativo desktop faz) e uma pasta de dados temporária. Não usa o banco real nem a rede.
 *
 *   php tests\SecurityTest.php
 */
require __DIR__ . '/bootstrap.php';

$root  = realpath(__DIR__ . '/..');
$data  = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'le_sec_' . getmypid();
@mkdir($data, 0700, true);
$token = bin2hex(random_bytes(24));

// Configuração salva com senha, apontando para uma porta fechada (falha imediata, sem rede externa).
file_put_contents($data . DIRECTORY_SEPARATOR . 'config.json', json_encode([
    'mysql' => ['enabled' => false, 'host' => '127.0.0.1', 'port' => 1, 'database' => 'laundry_test',
                'user' => 'lp_user', 'password' => 'senha-salva-123'],
]));

$sock = stream_socket_server('tcp://127.0.0.1:0');
$port = (int) substr(strrchr(stream_socket_get_name($sock, false), ':'), 1);
fclose($sock);

$env = getenv();
$env['LE_DATA_DIR'] = $data;
$env['LE_UI_TOKEN'] = $token;
$cmd = [PHP_BINARY, '-S', "127.0.0.1:$port", '-t', $root, $root . DIRECTORY_SEPARATOR . 'router.php'];
$null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
$proc = proc_open($cmd, [0 => ['file', $null, 'r'], 1 => ['file', $null, 'w'], 2 => ['file', $null, 'w']], $pipes, $root, $env);
register_shutdown_function(function () use ($proc) { if (is_resource($proc)) proc_terminate($proc); });

/** Requisição HTTP crua (sem seguir redirecionamentos). */
function req(int $port, string $method, string $path, array $headers = [], ?string $body = null): array
{
    $h = array_merge(['Host' => "127.0.0.1:$port", 'Connection' => 'close'], $headers);
    if ($body !== null) { $h['Content-Type'] = 'application/json'; $h['Content-Length'] = (string) strlen($body); }
    $raw = "$method $path HTTP/1.1\r\n";
    foreach ($h as $k => $v) $raw .= "$k: $v\r\n";
    $raw .= "\r\n" . ($body ?? '');
    $s = @stream_socket_client("tcp://127.0.0.1:$port", $en, $es, 3);
    if (!$s) return ['code' => 0, 'headers' => '', 'body' => ''];
    stream_set_timeout($s, 15);
    fwrite($s, $raw);
    $resp = stream_get_contents($s);
    fclose($s);
    [$head, $b] = array_pad(explode("\r\n\r\n", (string) $resp, 2), 2, '');
    preg_match('#^HTTP/\S+ (\d+)#', $head, $m);
    return ['code' => (int) ($m[1] ?? 0), 'headers' => $head, 'body' => $b];
}

$ready = false;
for ($i = 0; $i < 60 && !$ready; $i++) {
    usleep(150_000);
    $ready = req($port, 'GET', '/api/app/health', ['X-LE-Token' => $token])['code'] === 200;
}
echo "Servidor de teste em 127.0.0.1:$port\n";
check('servidor iniciou', $ready);
if (!$ready) done();

echo "Token de sessão da interface\n";
check('sem token: tela recusada (403)', req($port, 'GET', '/home')['code'] === 403);
check('sem token: API recusada (403)', req($port, 'GET', '/api/expedicao/estado')['code'] === 403);
check('sem token: lançar recusado (403)', req($port, 'POST', '/api/expedicao/lancar', [], '{"programacao_id":1,"data_agenda":"2026-01-01","peso_kg":"1"}')['code'] === 403);
check('sem token: configurações recusadas (403)', req($port, 'GET', '/configuracoes')['code'] === 403);
check('sem token: estáticos recusados (403)', req($port, 'GET', '/Views/img/ic_back.svg')['code'] === 403);
check('token errado recusado', req($port, 'GET', '/api/app/health', ['X-LE-Token' => str_repeat('0', 48)])['code'] === 403);
check('cookie errado recusado', req($port, 'GET', '/home', ['Cookie' => 'le_session=abc'])['code'] === 403);
check('cabeçalho X-LE-Token aceito', req($port, 'GET', '/api/app/health', ['X-LE-Token' => $token])['code'] === 200);

$r = req($port, 'GET', "/home?le_token=$token");
check('?le_token= redireciona (302)', $r['code'] === 302);
check('redirecionamento remove o token da URL', (bool) preg_match('#^Location: /home\r?$#mi', $r['headers']), $r['headers']);
check('cookie HttpOnly e SameSite=Strict', (bool) preg_match('#^Set-Cookie: le_session=' . $token . '.*HttpOnly.*SameSite=Strict#mi', $r['headers']));
check('?le_token= errado não cria sessão', req($port, 'GET', '/home?le_token=errado')['code'] === 403);
$cookie = ['Cookie' => "le_session=$token"];
check('cookie de sessão: tela /home', req($port, 'GET', '/home', $cookie)['code'] === 200);
check('cookie de sessão: API', req($port, 'GET', '/api/expedicao/estado', $cookie)['code'] === 200);
check('cookie de sessão: configurações', req($port, 'GET', '/configuracoes', $cookie)['code'] === 200);
check('cookie de sessão: estáticos', req($port, 'GET', '/Views/img/ic_back.svg', $cookie)['code'] === 200);

echo "Origem e host\n";
check('Host externo recusado (DNS rebinding)', req($port, 'GET', '/home', $cookie + ['Host' => 'evil.example'])['code'] === 403);
$cfgPc = '{"planta_id":null,"operador_id":null,"computador_nome":"Teste segurança","peso_max_pergunta":2000}';
check('escrita com Origin externo recusada', req($port, 'POST', '/api/expedicao/config', $cookie + ['Origin' => 'http://evil.example'], $cfgPc)['code'] === 403);
check('desfazer com Origin externo recusado', req($port, 'POST', '/api/expedicao/desfazer', $cookie + ['Origin' => 'http://evil.example'], '{"uuid":"00000000-0000-4000-8000-000000000000"}')['code'] === 403);
check('atualizar rotas sem token recusado (403)', req($port, 'POST', '/api/expedicao/atualizar')['code'] === 403);
check('atualizar rotas com Origin externo recusado', req($port, 'POST', '/api/expedicao/atualizar', $cookie + ['Origin' => 'http://evil.example'])['code'] === 403);
check('atualizar rotas com Origin próprio aceito', req($port, 'POST', '/api/expedicao/atualizar', $cookie + ['Origin' => "http://127.0.0.1:$port"])['code'] === 200);
$e = json_decode(req($port, 'GET', '/api/expedicao/estado', $cookie)['body'], true);
check('estado traz motivo_sem_rotas (sem MySQL: mysql)', ($e['motivo_sem_rotas'] ?? null) === 'mysql', json_encode($e['motivo_sem_rotas'] ?? null));
check('escrita com Origin próprio aceita', req($port, 'POST', '/api/expedicao/config', $cookie + ['Origin' => "http://127.0.0.1:$port"], $cfgPc)['code'] === 200);

echo "Arquivos internos não são servidos\n";
foreach (['/Config/config.json', '/Config/database.php', '/router.php', '/data/expedicao.db', '/data/config.json',
          '/Views/../Config/AppConfig.php', '/Views/%2e%2e/Config/AppConfig.php', '/tests/bootstrap.php',
          '/Views/expedicao/index.php', '/Views/configuracoes/index.php', '/Services/Sync/worker.php'] as $p) {
    $c = req($port, 'GET', $p, $cookie)['code'];
    check("$p não é servido ($c)", $c === 404 || $c === 403);
}
$r = req($port, 'POST', '/api/expedicao/inexistente', $cookie);
check('404 da API sem detalhes internos', $r['code'] === 404 && !str_contains($r['body'], '_debug') && !str_contains($r['body'], 'Stack'));
$r = req($port, 'POST', '/api/expedicao/lancar', $cookie, '{"programacao_id":"1 OR 1=1","data_agenda":"x","peso_kg":"1"}');
check('lançar com dados estranhos → 422', $r['code'] === 422, $r['body']);
foreach (['/api/print/x', '/api/cliente', '/dashboard', '/pesagem'] as $p) {
    $c = req($port, 'GET', $p, $cookie)['code'];
    check("rota antiga $p não existe ($c)", $c === 404);
}

echo "Senha do MySQL\n";
$cfg = json_decode(req($port, 'GET', '/api/sync/config', $cookie)['body'], true);
check('config não devolve a senha', isset($cfg['data']) && !str_contains(json_encode($cfg), 'senha-salva-123') && $cfg['data']['has_password'] === true);
$other = json_encode(['host' => '203.0.113.9', 'port' => 3306, 'database' => 'laundry_test', 'user' => 'lp_user']);
$r = req($port, 'POST', '/api/sync/test', $cookie, $other);
check('teste em outro servidor sem senha → 422 (senha salva não é reutilizada)', $r['code'] === 422, $r['body']);
$r = req($port, 'POST', '/api/sync/config', $cookie, $other);
check('salvar outro servidor sem senha → 422', $r['code'] === 422, $r['body']);
$otherUser = json_encode(['host' => '127.0.0.1', 'port' => 1, 'database' => 'laundry_test', 'user' => 'outro']);
check('outro usuário sem senha → 422', req($port, 'POST', '/api/sync/test', $cookie, $otherUser)['code'] === 422);
$same = json_encode(['host' => '127.0.0.1', 'port' => 1, 'database' => 'laundry_test', 'user' => 'lp_user']);
$r = req($port, 'POST', '/api/sync/test', $cookie, $same);
$j = json_decode($r['body'], true);
check('mesmo servidor/usuário: senha salva reutilizada (tenta conectar)', $r['code'] === 200 && ($j['success'] ?? null) === false, $r['body']);
check('mensagem de erro não contém a senha', !str_contains($r['body'], 'senha-salva-123'));
$withPwd = json_encode(['host' => '127.0.0.1', 'port' => 2, 'database' => 'laundry_test', 'user' => 'lp_user', 'password' => 'nova']);
check('outro servidor COM senha informada é permitido', req($port, 'POST', '/api/sync/test', $cookie, $withPwd)['code'] === 200);
$log = @file_get_contents($data . DIRECTORY_SEPARATOR . 'logs' . DIRECTORY_SEPARATOR . 'sync.log') ?: '';
check('logs não contêm senhas', !str_contains($log, 'senha-salva-123') && !str_contains($log, 'nova'));

proc_terminate($proc);
done();
