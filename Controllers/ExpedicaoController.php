<?php
/**
 * ExpedicaoController — API local da tela do operador e das configurações do TI.
 * Só SQLite: nenhuma destas rotas espera pela rede.
 *
 *   GET  /api/expedicao/estado       rotas do dia, últimos lançamentos, bloqueios
 *   POST /api/expedicao/lancar       {programacao_id, data_agenda, peso_kg}
 *   POST /api/expedicao/desfazer     {uuid}
 *   GET  /api/expedicao/config       planta, operador, computador, peso máximo + listas
 *   POST /api/expedicao/config
 *   GET  /api/expedicao/diagnostico  pendências, erros, conflitos, relógio, última atualização das rotas, motivo sem rotas
 *   POST /api/expedicao/atualizar    pede ao serviço de sincronização um recebimento imediato (force_sync)
 */
require_once __DIR__ . '/../Config/database.php';
require_once __DIR__ . '/../Services/Expedicao/Lancamentos.php';
require_once __DIR__ . '/../Services/Sync/SyncState.php';

class ExpedicaoController
{
    private PDO $db;

    public function __construct() { $this->db = Database::getConnection(); }

    private function json(mixed $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }

    private function body(): array
    {
        $b = json_decode((string) file_get_contents('php://input'), true);
        return is_array($b) ? $b : [];
    }

    public function notFound(): void { $this->json(['success' => false, 'message' => 'Rota não encontrada.'], 404); }

    public function estado(): void { $this->json((new Lancamentos($this->db))->estado()); }

    public function lancar(): void
    {
        $b = $this->body();
        $prog = filter_var($b['programacao_id'] ?? null, FILTER_VALIDATE_INT);
        $data = (string) ($b['data_agenda'] ?? '');
        if (!$prog || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $data)) {
            $this->json(['success' => false, 'message' => 'Dados inválidos.'], 422);
        }
        $r = (new Lancamentos($this->db))->lancar((int) $prog, $data, $b['peso_kg'] ?? '');
        $this->json($r, $r['success'] || in_array($r['motivo'] ?? '', ['ja_lancado', 'bloqueado'], true) ? 200 : 422);
    }

    public function desfazer(): void
    {
        $uuid = (string) ($this->body()['uuid'] ?? '');
        if (!preg_match('/^[0-9a-f-]{36}$/', $uuid)) $this->json(['success' => false, 'message' => 'Dados inválidos.'], 422);
        $this->json((new Lancamentos($this->db))->desfazer($uuid));
    }

    public function getConfig(): void
    {
        $cfg = AppConfig::get();
        $l = new Lancamentos($this->db);
        $this->json(['success' => true, 'data' => [
            'planta_id'         => $cfg['expedicao']['planta_id'],
            'planta_efetiva'    => $l->plantaId($cfg),
            'operador_id'       => $cfg['expedicao']['operador_id'],
            'computador_nome'   => $cfg['expedicao']['computador_nome'],
            'peso_max_pergunta' => (float) $cfg['expedicao']['peso_max_pergunta'],
            'falta'             => $l->falta($cfg),
            'plantas'           => $this->db->query('SELECT id, codigo, nome FROM planta WHERE ativo = 1 ORDER BY nome')->fetchAll(),
            'operadores'        => $this->db->query('SELECT id, nome FROM operador ORDER BY nome')->fetchAll(),
            'ja_recebeu'        => (new SyncState($this->db))->get('last_pull_at') !== null,
            'mysql_ativo'       => CentralDb::isConfigured($cfg),
        ]]);
    }

    public function saveConfig(): void
    {
        $b = $this->body();
        $planta = ($b['planta_id'] ?? '') === '' || $b['planta_id'] === null ? null : filter_var($b['planta_id'], FILTER_VALIDATE_INT);
        $op     = ($b['operador_id'] ?? '') === '' || $b['operador_id'] === null ? null : filter_var($b['operador_id'], FILTER_VALIDATE_INT);
        $nome   = trim(strip_tags((string) ($b['computador_nome'] ?? '')));
        $peso   = filter_var($b['peso_max_pergunta'] ?? 2000, FILTER_VALIDATE_FLOAT);
        if ($planta === false || $op === false) $this->json(['success' => false, 'message' => 'Planta ou operador inválido.'], 422);
        if ($nome === '' || mb_strlen($nome) > 60) $this->json(['success' => false, 'message' => 'Informe o nome deste computador (até 60 letras).'], 422);
        if ($peso === false || $peso <= 0 || $peso > Regras::PESO_MAX_KG) $this->json(['success' => false, 'message' => 'Peso máximo sem pergunta deve ficar entre 0 e 50.000 kg.'], 422);
        if ($planta) {
            $st = $this->db->prepare('SELECT 1 FROM planta WHERE id = ? AND ativo = 1');
            $st->execute([$planta]);
            if (!$st->fetchColumn()) $this->json(['success' => false, 'message' => 'Planta não encontrada.'], 422);
        }
        if ($op) {
            $st = $this->db->prepare('SELECT 1 FROM operador WHERE id = ?');
            $st->execute([$op]);
            if (!$st->fetchColumn()) $this->json(['success' => false, 'message' => 'Operador não encontrado.'], 422);
        }
        AppConfig::update(['expedicao' => ['planta_id' => $planta ?: null, 'operador_id' => $op ?: null,
                                            'computador_nome' => $nome, 'peso_max_pergunta' => round((float) $peso, 2)]]);
        AppConfig::log('app.log', "Configuração da expedição: planta=" . ($planta ?: 'auto') . " operador=" . ($op ?: '-') . " computador=$nome peso_max=$peso");
        $this->json(['success' => true, 'message' => 'Configuração salva.']);
    }

    public function diagnostico(): void
    {
        $s = (new SyncState($this->db))->all();
        $dif = isset($s['relogio_diferenca_seg']) ? (int) $s['relogio_diferenca_seg'] : null;
        $lista = fn(string $where) => $this->db->query("SELECT e.uuid, e.cliente_nome, e.rota_codigo, e.rota_nome, e.data_agenda, e.data_hora,
                                                               e.peso_kg, e.status_envio, e.mensagem, q.attempts, q.last_error
                                                          FROM expedicao e LEFT JOIN sync_queue q ON q.record_uuid = e.uuid
                                                         WHERE $where ORDER BY e.id DESC LIMIT 50")->fetchAll();
        $this->json(['success' => true, 'data' => [
            'rotas_atualizadas_em'  => $s['rotas_atualizadas_em'] ?? null,
            'ultimo_recebimento'    => $s['last_pull_at'] ?? null,
            'ultimo_envio'          => $s['last_push_at'] ?? null,
            'relogio_diferenca_seg' => $dif,
            'relogio_alerta'        => $dif !== null && abs($dif) > Regras::RELOGIO_ALERTA_SEG,
            'mysql_status'          => $s['mysql_status'] ?? null,
            'ultimo_erro'           => $s['last_error'] ?? null,
            'ultimo_erro_em'        => $s['last_error_at'] ?? null,
            'pendentes'             => $lista("e.status_envio = 'aguardando'"),
            'erros'                 => $lista("e.status_envio = 'erro'"),
            'conflitos'             => $this->db->query("SELECT id, record_uuid, message, datetime(created_at, 'localtime') AS created_at, acknowledged FROM sync_conflict ORDER BY id DESC LIMIT 50")->fetchAll(),
            'rotas_locais'          => (int) $this->db->query('SELECT COUNT(*) FROM rota_programada')->fetchColumn(),
            'situacao'              => (new Lancamentos($this->db))->situacao(),
        ]]);
    }

    /** "Atualizar rotas agora": o worker faz o recebimento no próximo ciclo (cerca de 1 s). */
    public function atualizar(): void
    {
        (new SyncState($this->db))->set('force_sync', '1');
        $this->json(['success' => true, 'message' => 'Pedido enviado. As rotas chegam em alguns segundos se o banco central estiver conectado.']);
    }
}
