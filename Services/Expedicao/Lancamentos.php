<?php
/**
 * Lancamentos — tudo que a tela do operador faz, só no SQLite local (nunca espera a rede).
 *
 *   estado()   rotas do dia com clientes prontos/pendentes, últimos lançamentos, bloqueios
 *   lancar()   grava o lançamento e o item da fila NA MESMA TRANSAÇÃO
 *   desfazer() apaga os dois numa transação, só se o envio ainda não começou e dentro do prazo
 *
 * "Pronto" = está em situacao_dia (qualquer origem, inclusive o LaundryControl)
 *            OU há lançamento local 'aguardando'/'erro' (índice único parcial uq_expedicao_pronto).
 */
require_once __DIR__ . '/../../Config/database.php';
require_once __DIR__ . '/../Sync/CentralDb.php';
require_once __DIR__ . '/Regras.php';

final class Lancamentos
{
    private int $agora;

    public function __construct(private PDO $db, ?int $agora = null)
    {
        $this->agora = $agora ?? time();
    }

    // ══════════════════════════════════════════════════════════════
    //  Configuração efetiva deste computador
    // ══════════════════════════════════════════════════════════════

    /** Planta escolhida pelo TI; se não escolheu e só há uma ativa, ela. */
    public function plantaId(?array $cfg = null): ?int
    {
        $cfg ??= AppConfig::get();
        $id = $cfg['expedicao']['planta_id'] ?? null;
        if ($id) return (int) $id;
        $ativas = $this->db->query('SELECT id FROM planta WHERE ativo = 1')->fetchAll(PDO::FETCH_COLUMN);
        return count($ativas) === 1 ? (int) $ativas[0] : null;
    }

    /** O que falta configurar (lista vazia = pode lançar). */
    public function falta(?array $cfg = null): array
    {
        $cfg ??= AppConfig::get();
        $f = [];
        if (!CentralDb::isConfigured($cfg)) $f[] = 'mysql';
        if (!$this->plantaId($cfg)) $f[] = 'planta';
        $op = $cfg['expedicao']['operador_id'] ?? null;
        if (!$op) {
            $f[] = 'operador';
        } else {
            $temLista = (int) $this->db->query('SELECT COUNT(*) FROM operador')->fetchColumn() > 0;
            if ($temLista) {
                $st = $this->db->prepare('SELECT 1 FROM operador WHERE id = ?');
                $st->execute([(int) $op]);
                if (!$st->fetchColumn()) $f[] = 'operador';
            }
        }
        return $f;
    }

    // ══════════════════════════════════════════════════════════════
    //  Estado da tela
    // ══════════════════════════════════════════════════════════════

    public function estado(): array
    {
        $cfg   = AppConfig::get();
        $falta = $this->falta($cfg);
        $rotas = $falta ? [] : $this->rotas($this->plantaId($cfg));
        return [
            'success'           => true,
            'agora'             => date('Y-m-d H:i:s', $this->agora),
            'falta'             => $falta,
            'peso_max_pergunta' => (float) ($cfg['expedicao']['peso_max_pergunta'] ?? 2000),
            'recentes'          => $this->recentes(),
            'rotas'             => $rotas,
            'ultima_rota'       => $this->ultimaRota(),
        ];
    }

    /** Rotas disponíveis agora: na madrugada, primeiro as de ontem (noturnas) que ainda têm pendente. */
    public function rotas(?int $plantaId): array
    {
        if (!$plantaId) return [];
        $hoje  = date('Y-m-d', $this->agora);
        $out   = [];
        if (Regras::madrugada($this->agora)) {
            $ontem = date('Y-m-d', strtotime($hoje . ' -1 day'));
            foreach ($this->rotasDoDia($plantaId, $ontem, true) as $r) {
                if ($r['prontos'] < $r['total']) $out[] = $r;
            }
        }
        $out = array_merge($out, $this->rotasDoDia($plantaId, $hoje, false));

        // Código da rota só aparece quando dois nomes se repetem.
        $nomes = array_count_values(array_map(fn($r) => mb_strtoupper($r['nome']), array_filter($out, fn($r) => $r['nome'] !== '')));
        foreach ($out as &$r) $r['mostrar_codigo'] = $r['nome'] === '' || ($nomes[mb_strtoupper($r['nome'])] ?? 0) > 1;
        unset($r);
        return $out;
    }

    private function rotasDoDia(int $plantaId, string $data, bool $ontem): array
    {
        $sql = 'SELECT p.id, p.rota_codigo, p.rota_nome, p.cliente_nome, p.horario_rota, p.sequencia,
                       e.peso_kg AS l_peso, e.data_hora AS l_hora,
                       s.peso_kg AS s_peso, s.data_hora AS s_hora, s.programacao_id AS s_ok
                  FROM rota_programada p
             LEFT JOIN expedicao e ON e.programacao_id = p.id AND e.data_agenda = :d AND e.status_envio IN (\'aguardando\',\'erro\')
             LEFT JOIN situacao_dia s ON s.programacao_id = p.id AND s.data_agenda = :d2
                 WHERE p.planta_id = :p AND p.dia_semana = :dia';
        $params = [':d' => $data, ':d2' => $data, ':p' => $plantaId, ':dia' => Regras::diaSemana($data)];
        if ($ontem) { $sql .= ' AND p.horario_rota >= :desde'; $params[':desde'] = Regras::ONTEM_SAIDA_DESDE; }
        $st = $this->db->prepare($sql);
        $st->execute($params);

        $rotas = [];
        foreach ($st->fetchAll() as $c) {
            $k = $c['rota_codigo'];
            $rotas[$k] ??= ['chave' => "$data|$k", 'data_agenda' => $data, 'ontem' => $ontem, 'codigo' => $k,
                            'nome' => trim((string) $c['rota_nome']), 'saida' => null, 'total' => 0, 'prontos' => 0, 'clientes' => []];
            $r = &$rotas[$k];
            if ($c['horario_rota'] !== null && ($r['saida'] === null || $c['horario_rota'] < $r['saida'])) $r['saida'] = $c['horario_rota'];
            $pronto = $c['l_hora'] !== null || $c['s_ok'] !== null;
            $peso = $c['l_hora'] !== null ? $c['l_peso'] : $c['s_peso'];
            $hora = $c['l_hora'] ?? $c['s_hora'];
            $r['clientes'][] = [
                'programacao_id' => (int) $c['id'],
                'nome'           => $c['cliente_nome'],
                'sequencia'      => $c['sequencia'] === null ? null : (int) $c['sequencia'],
                'pronto'         => $pronto,
                'peso_kg'        => $pronto && $peso !== null ? (float) $peso : null,
                'hora'           => $pronto && $hora ? substr($hora, 11, 5) : null,
            ];
            $r['total']++;
            if ($pronto) $r['prontos']++;
            unset($r);
        }
        foreach ($rotas as &$r) $r['saida'] = $r['saida'] !== null ? substr($r['saida'], 0, 5) : null;
        unset($r);
        $rotas = array_values($rotas);
        // Ordem fixa: horário de saída (sem horário no fim), depois nome e código.
        usort($rotas, fn($a, $b) => [$a['saida'] === null, $a['saida'], $a['nome'], $a['codigo']]
                                <=> [$b['saida'] === null, $b['saida'], $b['nome'], $b['codigo']]);
        return $rotas;
    }

    /** Três lançamentos mais recentes deste computador. */
    public function recentes(): array
    {
        $prazo = $this->prazoDesfazer();
        $st = $this->db->prepare("SELECT e.uuid, e.cliente_nome, e.rota_nome, e.rota_codigo, e.peso_kg, e.data_hora, e.status_envio,
                                         q.status AS q_status,
                                         CAST(CAST(:prazo AS INTEGER) - (julianday('now') - julianday(q.created_at)) * 86400 AS INTEGER) AS resta
                                    FROM expedicao e
                               LEFT JOIN sync_queue q ON q.record_uuid = e.uuid AND q.tabela = 'exp_expedicao'
                                ORDER BY e.id DESC LIMIT 3");
        $st->execute([':prazo' => $prazo]);
        return array_map(function ($r) {
            $pode = $r['status_envio'] === 'aguardando' && $r['q_status'] === 'pending' && (int) $r['resta'] > 0;
            return [
                'uuid'              => $r['uuid'],
                'cliente'           => $r['cliente_nome'],
                'rota'              => $r['rota_nome'] !== '' ? $r['rota_nome'] : $r['rota_codigo'],
                'peso_kg'           => (float) $r['peso_kg'],
                'data_hora'         => $r['data_hora'],
                'pode_desfazer'     => $pode,
                'segundos_desfazer' => $pode ? (int) $r['resta'] : 0,
            ];
        }, $st->fetchAll());
    }

    private function ultimaRota(): ?string
    {
        $r = $this->db->query('SELECT data_agenda, rota_codigo FROM expedicao ORDER BY id DESC LIMIT 1')->fetch();
        return $r ? $r['data_agenda'] . '|' . $r['rota_codigo'] : null;
    }

    private function prazoDesfazer(): int
    {
        return max(1, (int) (AppConfig::get()['sync']['undo_seconds'] ?? 60));
    }

    // ══════════════════════════════════════════════════════════════
    //  Lançar
    // ══════════════════════════════════════════════════════════════

    /**
     * @return array{success:bool, motivo?:string, message?:string, lancamento?:array, cliente?:array}
     */
    public function lancar(int $programacaoId, string $dataAgenda, mixed $peso): array
    {
        $cfg = AppConfig::get();
        if ($this->falta($cfg)) return ['success' => false, 'motivo' => 'bloqueado', 'message' => 'Falta configurar. Chame o TI.'];
        try {
            $kg = Regras::peso($peso);
        } catch (DadosInvalidos $e) {
            return ['success' => false, 'motivo' => 'peso', 'message' => $e->getMessage()];
        }
        $plantaId = $this->plantaId($cfg);
        $opId     = (int) $cfg['expedicao']['operador_id'];

        // A rota precisa estar entre as que a tela pode mostrar agora (hoje, ou ontem na madrugada).
        $rota = null; $cli = null;
        foreach ($this->rotas($plantaId) as $r) {
            if ($r['data_agenda'] !== $dataAgenda) continue;
            foreach ($r['clientes'] as $c) {
                if ($c['programacao_id'] === $programacaoId) { $rota = $r; $cli = $c; break 2; }
            }
        }
        if (!$cli) return ['success' => false, 'motivo' => 'sumiu', 'message' => 'Cliente fora da programação de hoje.'];
        if ($cli['pronto']) return ['success' => false, 'motivo' => 'ja_lancado', 'cliente' => $cli];

        $dataHora = date('Y-m-d H:i:s', $this->agora);
        try {
            $dados = Regras::validar($dataAgenda, $dataHora, $kg, $this->agora);
        } catch (DadosInvalidos $e) {
            return ['success' => false, 'motivo' => 'dados', 'message' => $e->getMessage()];
        }

        $prog = $this->db->prepare('SELECT rota_codigo, rota_nome, cliente_nome FROM rota_programada WHERE id = ?');
        $prog->execute([$programacaoId]);
        $p = $prog->fetch();
        $computador = (string) ($cfg['expedicao']['computador_nome'] ?? '');

        $this->db->exec('BEGIN IMMEDIATE');
        try {
            $uuid = AppConfig::uuid();
            $this->db->prepare('INSERT INTO expedicao (uuid, programacao_id, planta_id, data_agenda, data_hora, peso_kg, id_operador,
                                                       rota_codigo, rota_nome, cliente_nome, computador_nome, status_envio, criado_em)
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'aguardando\', ?)')
                     ->execute([$uuid, $programacaoId, $plantaId, $dataAgenda, $dados['data_hora'], $dados['peso_kg'], $opId,
                                $p['rota_codigo'], $p['rota_nome'], $p['cliente_nome'], $computador, $dataHora]);
            $localId = (int) $this->db->lastInsertId();
            // O envio só começa depois do prazo do Desfazer.
            $this->db->prepare("INSERT INTO sync_queue (tabela, record_uuid, local_id, operacao, payload, next_attempt_at)
                                VALUES ('exp_expedicao', ?, ?, 'INSERT', NULL,
                                        strftime('%Y-%m-%d %H:%M:%f','now', '+' || ? || ' seconds'))")
                     ->execute([$uuid, $localId, $this->prazoDesfazer()]);
            $this->db->exec('COMMIT');
        } catch (PDOException $e) {
            $this->db->exec('ROLLBACK');
            if (str_contains($e->getMessage(), 'UNIQUE') && str_contains($e->getMessage(), 'expedicao.data_agenda')) {
                return ['success' => false, 'motivo' => 'ja_lancado', 'cliente' => $cli];   // toque duplo / outra aba
            }
            throw $e;
        }
        AppConfig::log('expedicao.log', "Lançado: {$p['cliente_nome']} ({$p['rota_codigo']}, $dataAgenda) {$dados['peso_kg']} kg [$uuid]");

        return ['success' => true, 'lancamento' => [
            'uuid'              => $uuid,
            'cliente'           => $p['cliente_nome'],
            'rota'              => $rota['nome'] !== '' ? $rota['nome'] : $rota['codigo'],
            'peso_kg'           => $dados['peso_kg'],
            'data_hora'         => $dados['data_hora'],
            'pode_desfazer'     => true,
            'segundos_desfazer' => $this->prazoDesfazer(),
        ]];
    }

    // ══════════════════════════════════════════════════════════════
    //  Desfazer
    // ══════════════════════════════════════════════════════════════

    public function desfazer(string $uuid): array
    {
        $this->db->exec('BEGIN IMMEDIATE');
        $aberta = true;
        try {
            $st = $this->db->prepare("SELECT e.id, e.cliente_nome, q.id AS q_id
                                        FROM expedicao e
                                        JOIN sync_queue q ON q.record_uuid = e.uuid AND q.tabela = 'exp_expedicao'
                                       WHERE e.uuid = ? AND e.status_envio = 'aguardando' AND q.status = 'pending'
                                         AND (julianday('now') - julianday(q.created_at)) * 86400 <= CAST(? AS INTEGER)");
            $st->execute([$uuid, $this->prazoDesfazer()]);
            $r = $st->fetch();
            if (!$r) {
                $this->db->exec('ROLLBACK'); $aberta = false;
                return ['success' => false, 'message' => 'O prazo para desfazer acabou. Chame o líder.'];
            }
            // Condicional no status: se o envio começou entre a leitura e aqui, nada é apagado.
            $del = $this->db->prepare("DELETE FROM sync_queue WHERE id = ? AND status = 'pending'");
            $del->execute([$r['q_id']]);
            if ($del->rowCount() !== 1) {
                $this->db->exec('ROLLBACK'); $aberta = false;
                return ['success' => false, 'message' => 'O lançamento já está sendo enviado. Chame o líder.'];
            }
            $this->db->prepare('DELETE FROM expedicao WHERE id = ?')->execute([$r['id']]);
            $this->db->exec('COMMIT'); $aberta = false;
        } catch (Throwable $e) {
            if ($aberta) $this->db->exec('ROLLBACK');
            throw $e;
        }
        AppConfig::log('expedicao.log', "Desfeito: {$r['cliente_nome']} [$uuid]");
        return ['success' => true];
    }
}
