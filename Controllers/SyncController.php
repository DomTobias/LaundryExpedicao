<?php
/**
 * SyncController — API do indicador de conexão e da tela de sincronização.
 * Lê somente o SQLite (estado gravado pelo serviço de sincronização), exceto
 * em testConnection(), acionado explicitamente pelo usuário.
 */
require_once __DIR__ . '/../Config/database.php';
require_once __DIR__ . '/../Services/Sync/SyncState.php';
require_once __DIR__ . '/../Services/Sync/CentralDb.php';

class SyncController
{
    private PDO $db;

    public function __construct() { $this->db = Database::getConnection(); }

    private function json(mixed $data, int $status = 200): void {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }

    private function body(): array {
        return json_decode(file_get_contents('php://input'), true) ?? [];
    }

    public function notFound(): void {
        $this->json(['success' => false, 'message' => 'Rota não encontrada.'], 404);
    }

    // GET /api/sync/status
    public function status(): void {
        $s = (new SyncState($this->db))->all();
        $counts = $this->db->query("SELECT status, COUNT(*) n FROM sync_queue WHERE status <> 'done' GROUP BY status")
                           ->fetchAll(PDO::FETCH_KEY_PAIR);
        $conflicts = (int) $this->db->query('SELECT COUNT(*) FROM sync_conflict WHERE acknowledged = 0')->fetchColumn();

        $configured = CentralDb::isConfigured();
        $hb = isset($s['worker_heartbeat']) ? strtotime($s['worker_heartbeat']) : 0;
        $workerAlive = $hb && (time() - $hb) <= 20;

        $state = match (true) {
            !$configured  => 'not_configured',
            !$workerAlive => 'worker_down',
            default       => $s['mysql_status'] ?? 'unknown',
        };
        if ($state === 'connected' && ($s['syncing'] ?? '0') === '1') $state = 'syncing';
        // Vencidos = já passaram do prazo do Desfazer e esperam envio (ou estão sendo enviados).
        $due = (int) $this->db->query("SELECT COUNT(*) FROM sync_queue WHERE status = 'sending'
                                        OR (status = 'pending' AND next_attempt_at <= strftime('%Y-%m-%d %H:%M:%f','now'))")->fetchColumn();

        $this->json([
            'success'      => true,
            'state'        => $state,                  // connected | syncing | disconnected | error | schema_missing | not_configured | worker_down | unknown
            'connected'    => in_array($state, ['connected', 'syncing'], true),
            'pending'      => (int) ($counts['pending'] ?? 0) + (int) ($counts['sending'] ?? 0),
            'due'          => $due,
            'errors'       => (int) ($counts['error'] ?? 0),
            'conflicts'    => $conflicts,
            'last_sync'    => $s['last_sync_at'] ?? null,
            'last_push'    => $s['last_push_at'] ?? null,
            'last_pull'    => $s['last_pull_at'] ?? null,
            'last_check'   => $s['mysql_checked_at'] ?? null,
            'last_error'   => $s['last_error'] ?? null,
            'last_error_at'=> $s['last_error_at'] ?? null,
        ]);
    }

    // POST /api/sync/retry — reativa itens com erro e pede ciclo imediato ao serviço.
    // Nunca adianta um lançamento que ainda está no prazo do Desfazer (created_at + undo_seconds).
    public function retry(): void {
        require_once __DIR__ . '/../Services/Sync/ExpedicaoSync.php';
        $n = ExpedicaoSync::reativar($this->db, (int) AppConfig::get()['sync']['undo_seconds']);
        (new SyncState($this->db))->set('force_sync', '1');
        $this->json(['success' => true, 'message' => 'Sincronização solicitada.', 'reactivated' => $n]);
    }

    // GET /api/sync/conflicts
    public function conflicts(): void {
        $rows = $this->db->query("SELECT id, tabela, record_uuid, operacao, resolution, message, local_payload, remote_payload,
                                         created_at, acknowledged FROM sync_conflict ORDER BY id DESC LIMIT 100")->fetchAll();
        $this->json(['success' => true, 'data' => $rows]);
    }

    // POST /api/sync/conflicts — marca como vistos
    public function acknowledgeConflicts(): void {
        $this->db->exec('UPDATE sync_conflict SET acknowledged = 1 WHERE acknowledged = 0');
        $this->json(['success' => true]);
    }

    // GET /api/sync/config — nunca devolve a senha
    public function getConfig(): void {
        $m = AppConfig::get()['mysql'];
        $this->json(['success' => true, 'data' => [
            'enabled'      => (bool) $m['enabled'],
            'host'         => $m['host'],
            'port'         => (int) $m['port'],
            'database'     => $m['database'],
            'user'         => $m['user'],
            'has_password' => ($m['password_protected'] ?? '') !== '' || ($m['password'] ?? '') !== '',
            'protected'    => ($m['password_protected'] ?? '') !== '',
            'device_id'    => AppConfig::get()['device_id'],
        ]]);
    }

    private function validated(array $b): array {
        $host = trim((string) ($b['host'] ?? ''));
        $db   = trim((string) ($b['database'] ?? ''));
        $user = trim((string) ($b['user'] ?? ''));
        $port = (int) ($b['port'] ?? 3306);
        if ($host === '' || !preg_match('/^[A-Za-z0-9.\-:\[\]]{1,253}$/', $host)) $this->json(['success' => false, 'message' => 'Servidor inválido.'], 422);
        if ($port < 1 || $port > 65535) $this->json(['success' => false, 'message' => 'Porta inválida.'], 422);
        if ($db === '' || !preg_match('/^[A-Za-z0-9_$]{1,64}$/', $db)) $this->json(['success' => false, 'message' => 'Nome do banco inválido.'], 422);
        if ($user === '' || mb_strlen($user) > 80) $this->json(['success' => false, 'message' => 'Usuário inválido.'], 422);
        return ['host' => $host, 'port' => $port, 'database' => $db, 'user' => $user,
                'connect_timeout' => 3, 'read_timeout' => 10];
    }

    /**
     * A senha salva só pode ser reutilizada para o MESMO servidor/porta/usuário já gravados.
     * Caso contrário, uma requisição poderia enviar a credencial do MySQL central a outro host.
     */
    private function savedPasswordAllowed(array $m): bool {
        $saved = AppConfig::get()['mysql'];
        $hasSaved = ($saved['password_protected'] ?? '') !== '' || ($saved['password'] ?? '') !== '';
        if (!$hasSaved) return true;
        return strcasecmp((string) $saved['host'], $m['host']) === 0
            && (int) $saved['port'] === $m['port']
            && (string) $saved['user'] === $m['user'];
    }

    private function requirePasswordForNewTarget(array $b, array $m): void {
        $newPassword = array_key_exists('password', $b) && $b['password'] !== '';
        if (!$newPassword && !$this->savedPasswordAllowed($m)) {
            $this->json(['success' => false, 'message' => 'Informe a senha ao alterar servidor, porta ou usuário.'], 422);
        }
    }

    // POST /api/sync/test — testa as credenciais informadas (ou as salvas)
    public function testConnection(): void {
        $b   = $this->body();
        $m   = $this->validated($b);
        $this->requirePasswordForNewTarget($b, $m);
        $pwd = array_key_exists('password', $b) && $b['password'] !== '' ? (string) $b['password'] : AppConfig::mysqlPassword();
        try {
            $pdo = CentralDb::connect($m, $pwd);
            $v = $pdo->query('SELECT VERSION()')->fetchColumn();
            $this->json(['success' => true, 'message' => "Conectado (MySQL $v)."]);
        } catch (Throwable $e) {
            AppConfig::log('sync.log', 'Teste de conexão falhou: ' . $e->getMessage());
            $this->json(['success' => false, 'message' => 'Falha ao conectar: ' . AppConfig::redact($this->friendly($e))], 200);
        }
    }

    // POST /api/sync/config
    public function saveConfig(): void {
        $b = $this->body();
        $m = $this->validated($b);
        $this->requirePasswordForNewTarget($b, $m);
        $m['enabled'] = !empty($b['enabled']);

        if (array_key_exists('password', $b) && $b['password'] !== '') {
            $protected = Secret::protect((string) $b['password']);
            if ($protected !== null) {
                $m['password_protected'] = $protected;
                $m['password'] = '';
            } else {
                // Sem DPAPI disponível: grava no config.json do perfil do usuário (acesso restrito ao usuário).
                $m['password'] = (string) $b['password'];
                $m['password_protected'] = '';
            }
        }
        AppConfig::update(['mysql' => $m]);
        (new SyncState($this->db))->set('force_sync', '1');
        AppConfig::log('sync.log', "Configuração do MySQL atualizada ({$m['user']}@{$m['host']}:{$m['port']}/{$m['database']}, ativo=" . ($m['enabled'] ? 'sim' : 'não') . ')');
        $this->json(['success' => true, 'message' => 'Configuração salva.']);
    }

    // GET /api/sync/backups
    public function backups(): void {
        require_once __DIR__ . '/../Services/Database/Backup.php';
        $this->json(['success' => true, 'dir' => Backup::dir(), 'data' => array_slice(Backup::list(), 0, 30)]);
    }

    // POST /api/sync/backups — backup imediato
    public function createBackup(): void {
        require_once __DIR__ . '/../Services/Database/Backup.php';
        $file = Backup::create($this->db, 'manual');
        $this->json(['success' => true, 'message' => 'Backup criado: ' . basename($file)]);
    }

    private function friendly(Throwable $e): string {
        $msg = $e->getMessage();
        return match (true) {
            str_contains($msg, '1045')                                        => 'usuário ou senha inválidos.',
            str_contains($msg, '1049')                                        => 'banco de dados não encontrado.',
            str_contains($msg, '2002') || stripos($msg, 'refused') !== false  => 'servidor indisponível ou porta bloqueada.',
            stripos($msg, 'timed out') !== false                              => 'tempo de conexão esgotado.',
            default                                                           => preg_replace('/^SQLSTATE\[\w+\]\s*(\[\d+\])?\s*/', '', $msg),
        };
    }
}
