<?php

// ─────────────────────────────────────────────────────────
//  Configuração
// ─────────────────────────────────────────────────────────
$basePath = '';

$request = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

if ($basePath && str_starts_with($request, $basePath)) {
    $request = substr($request, strlen($basePath));
}

$request = rtrim(strtolower($request), '/');
if ($request === '') $request = '/home';

// ─────────────────────────────────────────────────────────
//  Bootstrap desktop: fuso horário do Windows, segurança local
// ─────────────────────────────────────────────────────────
require_once __DIR__ . '/Config/AppConfig.php';
AppConfig::bootTimezone();
ini_set('display_errors', '0');

// Aceita somente acesso local (impede DNS rebinding: Host precisa ser loopback).
$hostOnly = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
if (!in_array($hostOnly, ['127.0.0.1', 'localhost', '[::1]'], true)) {
    http_response_code(403);
    exit('Acesso negado.');
}
// Token de sessão da interface (definido pelo aplicativo desktop em LE_UI_TOKEN).
// Impede que outros processos ou outros usuários do mesmo computador usem a API local.
// A WebView recebe o token uma única vez (?le_token=) e passa a enviá-lo em cookie HttpOnly;
// o launcher usa o cabeçalho X-LE-Token. Sem LE_UI_TOKEN (desenvolvimento/testes) não há checagem.
$uiToken = (string) getenv('LE_UI_TOKEN');
if ($uiToken !== '') {
    $given = $_GET['le_token'] ?? null;
    if (is_string($given) && hash_equals($uiToken, $given)) {
        setcookie('le_session', $uiToken, ['path' => '/', 'httponly' => true, 'samesite' => 'Strict']);
        $query = $_GET;
        unset($query['le_token']);
        $target = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) . ($query ? '?' . http_build_query($query) : '');
        header('Location: ' . $target, true, 302);
        exit;
    }
    $sent = (string) ($_COOKIE['le_session'] ?? $_SERVER['HTTP_X_LE_TOKEN'] ?? '');
    if (!hash_equals($uiToken, $sent)) {
        http_response_code(403);
        exit('Acesso negado.');
    }
}

// Requisições de escrita só da própria aplicação (Origin, quando enviado, deve ser o mesmo host).
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD', 'OPTIONS'], true) && !empty($_SERVER['HTTP_ORIGIN'])) {
    $originHost = strtolower((string) parse_url($_SERVER['HTTP_ORIGIN'], PHP_URL_HOST)) . ':' . (parse_url($_SERVER['HTTP_ORIGIN'], PHP_URL_PORT) ?? '');
    $selfHost   = strtolower($_SERVER['HTTP_HOST'] ?? '');
    if (rtrim($originHost, ':') !== $selfHost && $originHost !== $selfHost) {
        http_response_code(403);
        header('Content-Type: application/json');
        exit(json_encode(['success' => false, 'message' => 'Origem não permitida.']));
    }
}

// Servir arquivos estáticos — somente dentro de /Views e com extensões conhecidas.
// (Antes qualquer arquivo do projeto era servido/executado, inclusive .php e .db.)
if (str_starts_with($request, '/views/')) {
    $file = realpath(__DIR__ . $request);
    $ext  = strtolower(pathinfo($request, PATHINFO_EXTENSION));
    $allowed = ['css','js','svg','png','jpg','jpeg','gif','ico','woff','woff2','ttf','map'];
    if ($file && is_file($file) && in_array($ext, $allowed, true)
        && str_starts_with($file, realpath(__DIR__ . '/Views') . DIRECTORY_SEPARATOR)) {
        return false;
    }
    http_response_code(404);
    exit('404 - Arquivo não encontrado');
}

// Erros não tratados nas APIs → JSON padronizado, sem expor detalhes internos.
if (str_starts_with($request, '/api/')) {
    set_exception_handler(function (Throwable $e) use ($request) {
        AppConfig::log('app.log', "Erro em {$_SERVER['REQUEST_METHOD']} $request: " . get_class($e) . ': ' . $e->getMessage());
        $msg  = 'Erro interno ao processar a solicitação.';
        $code = 500;
        if ($e instanceof PDOException) {
            $m = $e->getMessage();
            if (stripos($m, 'FOREIGN KEY') !== false) {
                $code = 409;
                $msg  = 'Este registro está vinculado a outros lançamentos e não pode ser excluído ou alterado.';
            } elseif (stripos($m, 'locked') !== false || stripos($m, 'busy') !== false) {
                $code = 503;
                $msg  = 'Banco de dados ocupado. Tente novamente em instantes.';
            } else {
                $msg = 'Erro ao gravar no banco de dados local.';
            }
        }
        if (!headers_sent()) {
            http_response_code($code);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(['success' => false, 'status' => 'error', 'message' => $msg], JSON_UNESCAPED_UNICODE);
    });
}

// ─────────────────────────────────────────────────────────
//  API desktop — saúde e sincronização
// ─────────────────────────────────────────────────────────
$method = strtoupper($_SERVER['REQUEST_METHOD']);

if ($request === '/api/app/health') {
    require_once __DIR__ . '/Config/database.php';
    Database::getConnection()->query('SELECT 1');
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'app' => 'laundry-expedicao']);
    exit;
}

if (str_starts_with($request, '/api/expedicao/')) {
    require_once __DIR__ . '/Controllers/ExpedicaoController.php';
    $ctrl = new ExpedicaoController();
    $action = explode('/', trim($request, '/'))[2] ?? '';
    match (true) {
        $method === 'GET'  && $action === 'estado'      => $ctrl->estado(),
        $method === 'POST' && $action === 'lancar'      => $ctrl->lancar(),
        $method === 'POST' && $action === 'desfazer'    => $ctrl->desfazer(),
        $method === 'GET'  && $action === 'config'      => $ctrl->getConfig(),
        $method === 'POST' && $action === 'config'      => $ctrl->saveConfig(),
        $method === 'GET'  && $action === 'diagnostico' => $ctrl->diagnostico(),
        $method === 'POST' && $action === 'atualizar'   => $ctrl->atualizar(),
        default => $ctrl->notFound(),
    };
    exit;
}

if (str_starts_with($request, '/api/farol/')) {
    require_once __DIR__ . '/Controllers/FarolController.php';
    $ctrl = new FarolController();
    $action = explode('/', trim($request, '/'))[2] ?? '';
    match (true) {
        $method === 'GET'  && $action === 'painel'    => $ctrl->painel(),
        $method === 'GET'  && $action === 'historico' => $ctrl->historico(),
        $method === 'GET'  && $action === 'filtros'   => $ctrl->filtros(),
        $method === 'GET'  && $action === 'avisos'    => $ctrl->avisos(),
        $method === 'POST' && $action === 'anunciar'  => $ctrl->anunciar(),
        $method === 'POST' && $action === 'silenciar' => $ctrl->silenciar(),
        $method === 'GET'  && $action === 'audio'     => $ctrl->getAudio(),
        $method === 'POST' && $action === 'audio'     => $ctrl->saveAudio(),
        default => $ctrl->notFound(),
    };
    exit;
}

if (str_starts_with($request, '/api/sync')) {
    require_once __DIR__ . '/Controllers/SyncController.php';
    $ctrl = new SyncController();
    $action = explode('/', trim($request, '/'))[2] ?? 'status';
    match (true) {
        $method === 'GET'  && $action === 'status'    => $ctrl->status(),
        $method === 'POST' && $action === 'retry'     => $ctrl->retry(),
        $method === 'GET'  && $action === 'conflicts' => $ctrl->conflicts(),
        $method === 'POST' && $action === 'conflicts' => $ctrl->acknowledgeConflicts(),
        $method === 'GET'  && $action === 'config'    => $ctrl->getConfig(),
        $method === 'POST' && $action === 'config'    => $ctrl->saveConfig(),
        $method === 'POST' && $action === 'test'      => $ctrl->testConnection(),
        $method === 'GET'  && $action === 'backups'   => $ctrl->backups(),
        $method === 'POST' && $action === 'backups'   => $ctrl->createBackup(),
        default => $ctrl->notFound(),
    };
    exit;
}

// ─────────────────────────────────────────────────────────
//  Telas
// ─────────────────────────────────────────────────────────
switch ($request) {
    case '/home':          require __DIR__ . '/Views/expedicao/index.php';      break;
    case '/farol':         require __DIR__ . '/Views/farol/index.php';          break;
    case '/configuracoes': require __DIR__ . '/Views/configuracoes/index.php';  break;
    default:
        http_response_code(404);
        echo '404 - Página não encontrada';
        break;
}
