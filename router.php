<?php

// ─────────────────────────────────────────────────────────
//  Configuração
// ─────────────────────────────────────────────────────────
$basePath = '/sistema'; // raiz → deixe ''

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
// Token de sessão da interface (definido pelo aplicativo desktop em LP_UI_TOKEN).
// Impede que outros processos ou outros usuários do mesmo computador usem a API local.
// A WebView recebe o token uma única vez (?lp_token=) e passa a enviá-lo em cookie HttpOnly;
// o launcher usa o cabeçalho X-LP-Token. Sem LP_UI_TOKEN (desenvolvimento/testes) não há checagem.
$uiToken = (string) getenv('LP_UI_TOKEN');
if ($uiToken !== '') {
    $given = $_GET['lp_token'] ?? null;
    if (is_string($given) && hash_equals($uiToken, $given)) {
        setcookie('lp_session', $uiToken, ['path' => '/', 'httponly' => true, 'samesite' => 'Strict']);
        $query = $_GET;
        unset($query['lp_token']);
        $target = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) . ($query ? '?' . http_build_query($query) : '');
        header('Location: ' . $target, true, 302);
        exit;
    }
    $sent = (string) ($_COOKIE['lp_session'] ?? $_SERVER['HTTP_X_LP_TOKEN'] ?? '');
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
if (str_starts_with($request, '/api/') || $request === '/dashboard/data') {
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
//  API desktop — saúde, sincronização e impressora
// ─────────────────────────────────────────────────────────
if ($request === '/api/app/health') {
    require_once __DIR__ . '/Config/database.php';
    Database::getConnection()->query('SELECT 1');
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'app' => 'laundry-production']);
    exit;
}

if (str_starts_with($request, '/api/sync')) {
    require_once __DIR__ . '/Controllers/SyncController.php';
    $ctrl = new SyncController();
    $action = explode('/', trim($request, '/'))[2] ?? 'status';
    match (true) {
        $_SERVER['REQUEST_METHOD'] === 'GET'  && $action === 'status'    => $ctrl->status(),
        $_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'retry'     => $ctrl->retry(),
        $_SERVER['REQUEST_METHOD'] === 'GET'  && $action === 'conflicts' => $ctrl->conflicts(),
        $_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'conflicts' => $ctrl->acknowledgeConflicts(),
        $_SERVER['REQUEST_METHOD'] === 'GET'  && $action === 'config'    => $ctrl->getConfig(),
        $_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'config'    => $ctrl->saveConfig(),
        $_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'test'      => $ctrl->testConnection(),
        $_SERVER['REQUEST_METHOD'] === 'GET'  && $action === 'backups'   => $ctrl->backups(),
        $_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'backups'   => $ctrl->createBackup(),
        default => $ctrl->notFound(),
    };
    exit;
}

if (str_starts_with($request, '/api/printer')) {
    require_once __DIR__ . '/Controllers/PrinterController.php';
    $ctrl = new PrinterController();
    $action = explode('/', trim($request, '/'))[2] ?? '';
    $m = $_SERVER['REQUEST_METHOD'];
    match (true) {
        $m === 'GET'  && $action === 'printers' => $ctrl->printers(),
        $m === 'GET'  && $action === 'settings' => $ctrl->getSettings(),
        $m === 'POST' && $action === 'settings' => $ctrl->saveSettings(),
        $m === 'POST' && $action === 'preview'  => $ctrl->preview(),
        $m === 'POST' && $action === 'test'     => $ctrl->test(),
        default => $ctrl->notFound(),
    };
    exit;
}

// ─────────────────────────────────────────────────────────
//  Helper: despacha CRUD genérico
// ─────────────────────────────────────────────────────────
function dispatchCrud(object $ctrl, string $method, ?int $id): void {
    match (true) {
        $method === 'GET'    && $id !== null => $ctrl->show($id),
        $method === 'GET'                   => $ctrl->index(),
        $method === 'POST'                  => $ctrl->store(),
        $method === 'PUT'    && $id !== null => $ctrl->update($id),
        $method === 'DELETE' && $id !== null => $ctrl->destroy($id),
        default => (function () {
            http_response_code(405);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Método não permitido.']);
            exit;
        })()
    };
    exit;
}

// ─────────────────────────────────────────────────────────
//  Helper: rotas com sub-recursos (stats, historico, options)
// ─────────────────────────────────────────────────────────
function dispatchWithSubs(object $ctrl, string $method, string $request, int $baseDepth): void {
    $segments = explode('/', trim($request, '/'));
    $third    = $segments[$baseDepth] ?? null;
    $id       = ($third !== null && ctype_digit($third)) ? (int)$third : null;
    $sub      = ($third !== null && $id === null)         ? $third      : null;

    match (true) {
        $method === 'GET'    && $sub === 'stats'     => $ctrl->stats(),
        $method === 'GET'    && $sub === 'historico' => $ctrl->historico(),
        $method === 'GET'    && $sub === 'options'   => $ctrl->options(),
        $method === 'GET'    && $id  !== null        => $ctrl->show($id),
        $method === 'GET'                            => $ctrl->index(),
        $method === 'POST'                           => $ctrl->store(),
        $method === 'PUT'    && $id  !== null        => $ctrl->update($id),
        $method === 'DELETE' && $id  !== null        => $ctrl->destroy($id),
        default => (function () {
            http_response_code(405);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Método não permitido.']);
            exit;
        })()
    };
    exit;
}

$method = strtoupper($_SERVER['REQUEST_METHOD']);

// ─────────────────────────────────────────────────────────
//  API — /api/print  →  PrintController
// ─────────────────────────────────────────────────────────
if (str_starts_with($request, '/api/print')) {
    require_once __DIR__ . '/Controllers/PrintController.php';
    $ctrl = new PrintController();

    // $request ex: /api/print/pesagem ou /api/print/health
    $seg    = explode('/', ltrim($request, '/'));
    // seg[0]=api, seg[1]=print, seg[2]=pesagem|health
    $action = strtolower(trim($seg[2] ?? ''));

    if ($method === 'GET' && $action === 'health') {
        $ctrl->health();
    } elseif ($method === 'POST' && $action === 'pesagem') {
        $ctrl->pesagem();
    } else {
        http_response_code(404);
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false,
            'message' => 'Rota de impressão não encontrada.',
        ]);
    }
    exit;
}

// ─────────────────────────────────────────────────────────
//  API — /api/pesagem  →  PesagemController
// ─────────────────────────────────────────────────────────
if (str_starts_with($request, '/api/pesagem')) {
    require_once __DIR__ . '/Controllers/PesagemController.php';
    dispatchWithSubs(new PesagemController(), $method, $request, 2);
}

// ─────────────────────────────────────────────────────────
//  API — /api/tara  →  TaraController
// ─────────────────────────────────────────────────────────
if (str_starts_with($request, '/api/tara')) {
    require_once __DIR__ . '/Controllers/TaraController.php';
    $seg = explode('/', trim($request, '/'));
    $id  = isset($seg[2]) && ctype_digit($seg[2]) ? (int)$seg[2] : null;
    dispatchCrud(new TaraController(), $method, $id);
}

// ─────────────────────────────────────────────────────────
//  API — /api/cliente  →  ClienteController
// ─────────────────────────────────────────────────────────
if (str_starts_with($request, '/api/cliente')) {
    require_once __DIR__ . '/Controllers/ClienteController.php';
    $seg = explode('/', trim($request, '/'));
    $id  = isset($seg[2]) && ctype_digit($seg[2]) ? (int)$seg[2] : null;
    dispatchCrud(new ClienteController(), $method, $id);
}

// ─────────────────────────────────────────────────────────
//  API — /api/item  →  ItemController
// ─────────────────────────────────────────────────────────
if (str_starts_with($request, '/api/item')) {
    require_once __DIR__ . '/Controllers/ItemController.php';
    $seg = explode('/', trim($request, '/'));
    $id  = isset($seg[2]) && ctype_digit($seg[2]) ? (int)$seg[2] : null;
    dispatchCrud(new ItemController(), $method, $id);
}

// ─────────────────────────────────────────────────────────
//  API — /api/limpeza-felpas  →  LimpezaFelpasController
// ─────────────────────────────────────────────────────────
if (str_starts_with($request, '/api/limpeza-felpas')) {
    require_once __DIR__ . '/Controllers/LimpezaFelpasController.php';
    $ctrl   = new LimpezaFelpasController();
    $seg    = explode('/', ltrim($request, '/'));
    $sub    = strtolower(trim($seg[2] ?? ''));
    $id     = ctype_digit($sub) ? (int)$sub : null;

    if ($method === 'GET'  && $sub === 'options')  { $ctrl->options();       }
    elseif ($method === 'GET'  && $id === null)    { $ctrl->index();         }
    elseif ($method === 'POST' && $id === null)    { $ctrl->store();         }
    elseif ($method === 'DELETE' && $id !== null)  { $ctrl->destroy($id);    }
    else {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Rota não encontrada.']);
    }
    exit;
}

// ─────────────────────────────────────────────────────────
//  API — /api/secagem  →  SecagemController
// ─────────────────────────────────────────────────────────
if (str_starts_with($request, '/api/secagem')) {
    require_once __DIR__ . '/Controllers/SecagemController.php';
    dispatchWithSubs(new SecagemController(), $method, $request, 2);
}

// ─────────────────────────────────────────────────────────
//  API — /api/operador  →  OperadorController
// ─────────────────────────────────────────────────────────
if (str_starts_with($request, '/api/operador')) {
    require_once __DIR__ . '/Controllers/OperadorController.php';
    $seg = explode('/', trim($request, '/'));
    $id  = isset($seg[2]) && ctype_digit($seg[2]) ? (int)$seg[2] : null;
    dispatchCrud(new OperadorController(), $method, $id);
}

// ─────────────────────────────────────────────────────────
//  API — /api/processo  →  ProcessoController
// ─────────────────────────────────────────────────────────
if (str_starts_with($request, '/api/processo')) {
    require_once __DIR__ . '/Controllers/ProcessoController.php';
    $seg = explode('/', trim($request, '/'));
    $id  = isset($seg[2]) && ctype_digit($seg[2]) ? (int)$seg[2] : null;
    dispatchCrud(new ProcessoController(), $method, $id);
}




// ─────────────────────────────────────────────────────────
//  API — /api/peso-entrada  →  PesoEntradaController
// ─────────────────────────────────────────────────────────
if (str_starts_with($request, '/api/peso-entrada')) {
    require_once __DIR__ . '/Controllers/PesoEntradaController.php';
    dispatchWithSubs(new PesoEntradaController(), $method, $request, 2);
}

// ─────────────────────────────────────────────────────────
//  Views
// ─────────────────────────────────────────────────────────
switch ($request) {
    case '/home':               require __DIR__ . '/Views/index.html';                        break;
    case '/pesagem':            require __DIR__ . '/Views/pesagem/pesagem.php';               break;
    case '/adicionarpesagem':   require __DIR__ . '/Views/pesagem/add_pesagem.php';           break;
    case '/editarpesagem':      require __DIR__ . '/Views/pesagem/add_pesagem.php';           break;
    case '/historicopesagem':   require __DIR__ . '/Views/pesagem/his_pesagem.php';           break;
    case '/pesoentrada':         require __DIR__ . '/Views/peso_entrada/peso_entrada.php';     break;
    case '/adicionarpesoentrada':require __DIR__ . '/Views/peso_entrada/add_peso_entrada.php'; break;
    case '/editarpesoentrada':   require __DIR__ . '/Views/peso_entrada/add_peso_entrada.php'; break;
    case '/secagem':            require __DIR__ . '/Views/secagem/secagem.php';               break;
    case '/adicionarsecagem':   require __DIR__ . '/Views/secagem/add_secagem.php';           break;
    case '/editarsecagem':      require __DIR__ . '/Views/secagem/add_secagem.php';           break;
    case '/historicosecagem':   require __DIR__ . '/Views/secagem/his_secagem.php';           break;
    case '/limpezafelpas':          require __DIR__ . '/Views/secagem/limpeza_felpas.php';          break;
    case '/cadastrarlimpezafelpas': require __DIR__ . '/Views/secagem/cadastrar_limpeza_felpas.php'; break;
    case '/item':               require __DIR__ . '/Views/others/item.php';                   break;
    case '/processos':          require __DIR__ . '/Views/others/processos.php';              break;
    case '/clientes':           require __DIR__ . '/Views/others/clientes.php';               break;
    case '/operadores':         require __DIR__ . '/Views/others/operadores.php';             break;
    case '/tara':               require __DIR__ . '/Views/others/tara.php';                   break;

    // ── Configurações (versão desktop) ─────────────────────
    case '/configuracoes/impressao':     require __DIR__ . '/Views/configuracoes/impressao.php';     break;
    case '/configuracoes/sincronizacao': require __DIR__ . '/Views/configuracoes/sincronizacao.php'; break;

    // ── Dashboard ──────────────────────────────────────────
    case '/dashboard':
        require_once __DIR__ . DIRECTORY_SEPARATOR . 'Config'      . DIRECTORY_SEPARATOR . 'database.php';
        require_once __DIR__ . DIRECTORY_SEPARATOR . 'Models'      . DIRECTORY_SEPARATOR . 'DashboardModel.php';
        require_once __DIR__ . DIRECTORY_SEPARATOR . 'Controllers' . DIRECTORY_SEPARATOR . 'DashboardController.php';
        require       __DIR__ . DIRECTORY_SEPARATOR . 'Views'       . DIRECTORY_SEPARATOR . 'dashboard' . DIRECTORY_SEPARATOR . 'dashboard.php';
        break;

    case '/dashboard/data':
        require_once __DIR__ . DIRECTORY_SEPARATOR . 'Config'      . DIRECTORY_SEPARATOR . 'database.php';
        require_once __DIR__ . DIRECTORY_SEPARATOR . 'Models'      . DIRECTORY_SEPARATOR . 'DashboardModel.php';
        require_once __DIR__ . DIRECTORY_SEPARATOR . 'Controllers' . DIRECTORY_SEPARATOR . 'DashboardController.php';
        require       __DIR__ . DIRECTORY_SEPARATOR . 'Views'       . DIRECTORY_SEPARATOR . 'dashboard' . DIRECTORY_SEPARATOR . 'dashboard_data.php';
        break;
    // ───────────────────────────────────────────────────────

    default:
        http_response_code(404);
        echo '404 - Página não encontrada';
        break;
}