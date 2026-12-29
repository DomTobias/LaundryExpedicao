<?php
/**
 * ExpedicaoSync — envio dos lançamentos e recebimento da programação (MySQL central ↔ SQLite).
 * Roda só dentro do worker (processo separado); a interface nunca espera por isto.
 *
 * RECEBER (pull, a cada sync.pull_seconds):
 *   plantas, operadores, programação ativa (todos os dias da semana) e situação de hoje e de ontem
 *   (expedições válidas de qualquer origem). Troca as cópias locais numa única transação.
 *   Depois, em transação separada, a cópia da agenda para o Farol (pullFarol).
 *   Se a programação vier vazia e já houver cópia local, mantém a cópia e registra no log.
 *
 * ENVIAR (push, um lançamento por vez, só depois do prazo do Desfazer):
 *   1. garante a agenda do dia INTEIRA para a planta (AgendaCentral, porte do garantirAgenda)
 *   2. abre transação; se o op_uuid já está em lp_sync_applied_ops → já foi: marca enviado e para
 *   3. acha exp_agenda (data, programacao_id); se o dia tem agenda mas falta este item, inclui só ele
 *      (dia sem agenda nenhuma → erro para o TI; nunca cria só a linha do cliente)
 *   4. insere exp_expedicao (data_hora = hora do toque; registrado_por = "Desktop: <computador>")
 *   5. insere exp_auditoria 'registrar' com as mesmas chaves do ExpedicaoModel::registrar
 *   6. registra o op_uuid e faz COMMIT; depois, numa transação local, marca enviado e atualiza situacao_dia
 *
 *   Conflito (uk_exp_expedicao_ativa): vale o central; o local vai para sync_conflict e fica 'conflito'.
 *   Falha de rede: o item volta para 'pending' sem contar tentativa.
 *   Queda entre o COMMIT no MySQL e a confirmação local: o item fica 'sending'; ao reiniciar o worker
 *   volta para 'pending' e o passo 2 reconhece o op_uuid — não duplica.
 */
require_once __DIR__ . '/../../Config/database.php';
require_once __DIR__ . '/SyncState.php';
require_once __DIR__ . '/CentralDb.php';
require_once __DIR__ . '/../Expedicao/Regras.php';
require_once __DIR__ . '/../Expedicao/AgendaCentral.php';

/** Erro de dados: não adianta tentar de novo sem alguém mexer (vira 'erro' na hora). */
final class EnvioRecusado extends RuntimeException {}

final class ExpedicaoSync
{
    /** Farol: dias de histórico (o mesmo limite do LaundryControl) e intervalo do recebimento completo. */
    public const FAROL_DIAS = 366;
    private const FAROL_HISTORICO_SEG = 3600;

    private SyncState $state;
    /** @var callable|null  usado nos testes para simular queda logo após o COMMIT no MySQL */
    public $aposCommitCentral = null;

    public function __construct(private PDO $local, private PDO $my, private ?int $agoraFixo = null)
    {
        $this->state = new SyncState($local);
    }

    private function agora(): int { return $this->agoraFixo ?? time(); }

    private function utc(int $segundos = 0): string
    {
        return gmdate('Y-m-d H:i:s', time() + $segundos) . '.000';
    }

    // ══════════════════════════════════════════════════════════════
    //  RECEBER
    // ══════════════════════════════════════════════════════════════

    public function pull(): array
    {
        $cfg   = AppConfig::get();
        $hoje  = date('Y-m-d', $this->agora());
        $ontem = date('Y-m-d', strtotime($hoje . ' -1 day'));

        $plantas    = $this->my->query('SELECT id, codigo, nome, ativo, agenda_inicio, minutos_alerta, fim_expediente FROM planta')->fetchAll();
        $operadores = $this->my->query('SELECT id, nome FROM operador')->fetchAll();
        $prog       = $this->my->query('
            SELECT p.id, p.planta_id, p.rota_codigo, p.rota_nome, p.id_cliente,
                   COALESCE(c.nome, p.cliente_nome) AS cliente_nome, p.dia_semana, p.horario_rota, p.sequencia,
                   p.contrato, p.janela_de, p.janela_ate
              FROM exp_rota_programacao p
         LEFT JOIN cliente c ON c.id = p.id_cliente
             WHERE p.ativo = 1')->fetchAll();
        $sit = $this->my->prepare('
            SELECT a.data, a.programacao_id, e.id, e.data_hora, e.peso_kg, e.registrado_por, e.id_operador, e.observacao
              FROM exp_agenda a
              JOIN exp_expedicao e ON e.agenda_id = a.id AND e.cancelado_em IS NULL
             WHERE a.data IN (:hoje, :ontem)');
        $sit->execute([':hoje' => $hoje, ':ontem' => $ontem]);
        $sit = $sit->fetchAll();
        $relogio = $this->my->query('SELECT NOW()')->fetchColumn();

        $manterProg = !$prog && (int) $this->local->query('SELECT COUNT(*) FROM rota_programada')->fetchColumn() > 0;
        if ($manterProg) {
            AppConfig::log('sync.log', 'A programação de rotas veio vazia do central; mantida a cópia local.');
        }

        $this->local->exec('BEGIN IMMEDIATE');
        try {
            $this->local->exec('DELETE FROM planta');
            $ins = $this->local->prepare('INSERT INTO planta (id, codigo, nome, ativo, agenda_inicio, minutos_alerta, fim_expediente) VALUES (?, ?, ?, ?, ?, ?, ?)');
            foreach ($plantas as $p) $ins->execute([(int) $p['id'], $p['codigo'], $p['nome'], (int) $p['ativo'], $p['agenda_inicio'],
                                                       (int) $p['minutos_alerta'], $p['fim_expediente']]);

            $this->local->exec('DELETE FROM operador');
            $ins = $this->local->prepare('INSERT INTO operador (id, nome) VALUES (?, ?)');
            foreach ($operadores as $o) $ins->execute([(int) $o['id'], $o['nome']]);

            if (!$manterProg) {
                $this->local->exec('DELETE FROM rota_programada');
                $ins = $this->local->prepare('INSERT INTO rota_programada (id, planta_id, rota_codigo, rota_nome, id_cliente, cliente_nome,
                                              dia_semana, horario_rota, sequencia, contrato, janela_de, janela_ate) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                foreach ($prog as $r) {
                    $ins->execute([(int) $r['id'], (int) $r['planta_id'], $r['rota_codigo'], $r['rota_nome'],
                                   $r['id_cliente'] === null ? null : (int) $r['id_cliente'], $r['cliente_nome'],
                                   (int) $r['dia_semana'], $r['horario_rota'], $r['sequencia'] === null ? null : (int) $r['sequencia'],
                                   $r['contrato'], $r['janela_de'], $r['janela_ate']]);
                }
            }

            $this->local->exec('DELETE FROM situacao_dia');
            $ins = $this->local->prepare('INSERT OR REPLACE INTO situacao_dia (data_agenda, programacao_id, expedicao_id, data_hora, peso_kg, registrado_por, id_operador, observacao)
                                          VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            foreach ($sit as $s) $ins->execute([$s['data'], (int) $s['programacao_id'], (int) $s['id'], $s['data_hora'], (float) $s['peso_kg'], $s['registrado_por'],
                                                  (int) $s['id_operador'], $s['observacao']]);

            $kv = ['last_pull_at' => date('Y-m-d H:i:s'), 'servidor_agora' => $relogio, 'local_agora' => date('Y-m-d H:i:s'),
                   'relogio_diferenca_seg' => (string) (strtotime((string) $relogio) - time())];
            if (!$manterProg) $kv['rotas_atualizadas_em'] = date('Y-m-d H:i:s');
            foreach ($kv as $k => $v) $this->state->set($k, $v);
            $this->local->exec('COMMIT');
        } catch (Throwable $e) {
            $this->local->exec('ROLLBACK');
            throw $e;
        }
        // O Farol nunca derruba o recebimento das rotas nem o envio dos lançamentos.
        try {
            $this->pullFarol($hoje, $ontem);
            $this->state->set('farol_erro', '');
        } catch (Throwable $e) {
            if (CentralDb::isConnectionError($e)) throw $e;
            $msg = Regras::corta(AppConfig::redact($e->getMessage()), 300);
            if ($this->state->get('farol_erro') !== $msg) AppConfig::log('sync.log', 'Farol: histórico não recebido: ' . $msg);
            $this->state->set('farol_erro', $msg);
        }
        return ['plantas' => count($plantas), 'operadores' => count($operadores), 'programacao' => count($prog),
                'situacao' => count($sit), 'programacao_mantida' => $manterProg];
    }

    /**
     * Cópia da agenda (exp_agenda + expedição válida) para o Farol. Só SELECT no central.
     * Hoje e ontem a cada recebimento; o histórico (até 366 dias) na primeira vez, na virada do dia e a cada hora,
     * porque o administrador pode corrigir ou cancelar expedições antigas no LaundryControl.
     */
    private function pullFarol(string $hoje, string $ontem): void
    {
        $ultima  = $this->state->get('farol_historico_em');
        $tudo    = !$ultima || substr($ultima, 0, 10) !== $hoje || $this->agora() - strtotime($ultima) >= self::FAROL_HISTORICO_SEG;
        $de      = $tudo ? date('Y-m-d', strtotime($hoje . ' -' . self::FAROL_DIAS . ' days')) : $ontem;
        $st = $this->my->prepare('
            SELECT a.data, a.programacao_id, a.planta_id, a.id_cliente, a.contrato, COALESCE(c.nome, a.cliente_nome) AS cliente_nome,
                   a.rota_codigo, a.rota_nome, a.sequencia, a.horario_rota, a.janela_de, a.janela_ate, a.saida_em, a.limite_em,
                   e.id AS expedicao_id, e.data_hora, e.peso_kg, e.id_operador, e.observacao
              FROM exp_agenda a
         LEFT JOIN cliente c       ON c.id = a.id_cliente
         LEFT JOIN exp_expedicao e ON e.agenda_id = a.id AND e.cancelado_em IS NULL
             WHERE a.data BETWEEN ? AND ?');
        $st->execute([$de, $hoje]);
        $linhas = $st->fetchAll(PDO::FETCH_NUM);

        $this->local->exec('BEGIN IMMEDIATE');
        try {
            // No recebimento completo saem também os dias que passaram do limite.
            $this->local->prepare($tudo ? 'DELETE FROM farol_agenda WHERE ? = ?' : 'DELETE FROM farol_agenda WHERE data BETWEEN ? AND ?')
                        ->execute($tudo ? [1, 1] : [$de, $hoje]);
            $ins = $this->local->prepare('INSERT INTO farol_agenda (data, programacao_id, planta_id, id_cliente, contrato, cliente_nome,
                                              rota_codigo, rota_nome, sequencia, horario_rota, janela_de, janela_ate, saida_em, limite_em,
                                              expedicao_id, data_hora, peso_kg, id_operador, observacao)
                                          VALUES (' . implode(', ', array_fill(0, 19, '?')) . ')');
            foreach ($linhas as $l) $ins->execute($l);
            if ($tudo) $this->state->set('farol_historico_em', date('Y-m-d H:i:s', $this->agora()));
            $this->local->exec('COMMIT');
        } catch (Throwable $e) {
            $this->local->exec('ROLLBACK');
            throw $e;
        }
    }

    // ══════════════════════════════════════════════════════════════
    //  ENVIAR
    // ══════════════════════════════════════════════════════════════

    /** Volta para a fila o que ficou "enviando" quando o processo caiu. Chamar ao iniciar o worker. */
    public static function recuperarEnviando(PDO $local): int
    {
        return $local->exec("UPDATE sync_queue SET status = 'pending' WHERE status = 'sending'");
    }

    /**
     * "Tentar sincronizar novamente": erros voltam para a fila e esperas são encurtadas,
     * mas nunca antes do fim do prazo do Desfazer (created_at + undo_seconds) nem do dia da rota. Devolve quantos erros voltaram.
     */
    public static function reativar(PDO $local, int $undo): int
    {
        $undo = max(1, $undo);
        $libera = "MAX(strftime('%Y-%m-%d %H:%M:%f','now'), strftime('%Y-%m-%d %H:%M:%f', created_at, '+$undo seconds'))";
        $local->exec('BEGIN IMMEDIATE');
        try {
            $local->exec("UPDATE expedicao SET status_envio = 'aguardando', mensagem = NULL
                           WHERE status_envio = 'erro' AND uuid IN (SELECT record_uuid FROM sync_queue WHERE status = 'error')");
            $n = $local->exec("UPDATE sync_queue SET status = 'pending', attempts = 0, next_attempt_at = $libera WHERE status = 'error'");
            $local->exec("UPDATE sync_queue SET next_attempt_at = $libera WHERE status = 'pending' AND next_attempt_at > $libera");
            // Rota de amanhã continua esperando o dia dela.
            $fut = $local->prepare('SELECT DISTINCT data_agenda FROM expedicao WHERE status_envio = \'aguardando\' AND data_agenda > ?');
            $fut->execute([date('Y-m-d')]);
            $upd = $local->prepare("UPDATE sync_queue SET next_attempt_at = MAX(next_attempt_at, ?)
                                     WHERE status = 'pending' AND record_uuid IN (SELECT uuid FROM expedicao WHERE data_agenda = ?)");
            foreach ($fut->fetchAll(PDO::FETCH_COLUMN) as $d) $upd->execute([Regras::inicioDoDiaUtc($d), $d]);
            $local->exec('COMMIT');
        } catch (Throwable $e) {
            $local->exec('ROLLBACK');
            throw $e;
        }
        return $n;
    }

    /** Envia os lançamentos vencidos, um por vez. Devolve quantos foram processados. */
    public function push(int $limite = 50): int
    {
        $n = 0;
        while ($n < $limite && $this->pushUm()) $n++;
        return $n;
    }

    /** Envia UM lançamento. false = nada a enviar agora. */
    public function pushUm(): bool
    {
        // Rota de amanhã espera o dia dela: o LaundryControl só tem agenda até hoje e recusaria.
        $sel = $this->local->prepare("SELECT * FROM sync_queue
                                       WHERE status = 'pending' AND tabela = 'exp_expedicao'
                                         AND next_attempt_at <= strftime('%Y-%m-%d %H:%M:%f','now')
                                         AND NOT EXISTS (SELECT 1 FROM expedicao e WHERE e.uuid = record_uuid AND e.data_agenda > ?)
                                    ORDER BY id LIMIT 1");
        $sel->execute([date('Y-m-d', $this->agora())]);
        $item = $sel->fetch();
        if (!$item) return false;

        // Marca "enviando" de forma condicional: a partir daqui o Desfazer não apaga mais.
        $claim = $this->local->prepare("UPDATE sync_queue SET status = 'sending' WHERE id = ? AND status = 'pending'");
        $claim->execute([$item['id']]);
        if ($claim->rowCount() !== 1) return true;

        $st = $this->local->prepare('SELECT * FROM expedicao WHERE uuid = ?');
        $st->execute([$item['record_uuid']]);
        $exp = $st->fetch();
        if (!$exp) {   // não deveria acontecer (o Desfazer apaga os dois juntos)
            $this->local->prepare("UPDATE sync_queue SET status = 'done', confirmed_at = ?, last_error = 'lançamento local não encontrado' WHERE id = ?")
                        ->execute([$this->utc(), $item['id']]);
            return true;
        }

        try {
            $r = $this->enviar($item, $exp);
            $this->confirmar($item, $exp, $r);
        } catch (EnvioRecusado $e) {
            $this->marcarErro($item, $exp, $e->getMessage(), true);
        } catch (Throwable $e) {
            if ($this->my->inTransaction()) { try { $this->my->rollBack(); } catch (Throwable) {} }
            if (CentralDb::isConnectionError($e)) {
                // Rede: volta para a fila sem contar tentativa; o worker reconecta.
                $this->local->prepare("UPDATE sync_queue SET status = 'pending', next_attempt_at = ? WHERE id = ? AND status = 'sending'")
                            ->execute([$this->utc(5), $item['id']]);
                throw $e;
            }
            $this->marcarErro($item, $exp, $e->getMessage(), false);
        }
        return true;
    }

    /** @return array{tipo:'enviado'|'ja_enviado'|'conflito', remote_id:?int, central?:array} */
    private function enviar(array $item, array $exp): array
    {
        $cfg = AppConfig::get();

        // Mesmas validações do LaundryControl, de novo, antes de enviar.
        try {
            $dados = Regras::validar($exp['data_agenda'], $exp['data_hora'], (float) $exp['peso_kg'], $this->agora());
        } catch (DadosInvalidos $e) {
            throw new EnvioRecusado($e->getMessage());
        }
        $op = $this->my->prepare('SELECT 1 FROM operador WHERE id = ?');
        $op->execute([(int) $exp['id_operador']]);
        if (!$op->fetchColumn()) throw new EnvioRecusado('Operador não existe mais no LaundryControl. Escolha outro nas configurações.');

        // 1. agenda do dia inteira (faz as próprias transações e o lock).
        $agenda = new AgendaCentral($this->my, $this->agora());
        $agenda->garantirAgenda($exp['data_agenda'], (int) $exp['planta_id']);

        $this->my->beginTransaction();

        // 2. já aplicado? (queda depois do COMMIT anterior)
        $ja = $this->my->prepare('SELECT 1 FROM lp_sync_applied_ops WHERE op_uuid = ?');
        $ja->execute([$item['op_uuid']]);
        if ($ja->fetchColumn()) {
            $this->my->commit();
            return ['tipo' => 'ja_enviado', 'remote_id' => $this->acharRemoto($exp)];
        }

        // 3. item da agenda
        $ag = $this->itemAgenda($exp);
        if (!$ag) {
            if (!$agenda->diaTemAgenda($exp['data_agenda'], (int) $exp['planta_id'])) {
                $this->my->rollBack();
                throw new EnvioRecusado('O LaundryControl não tem agenda para ' . date('d/m/Y', strtotime($exp['data_agenda']))
                    . ' (planta inativa ou dia antes do início da programação). Chame o TI.');
            }
            if (!$agenda->incluirItem($exp['data_agenda'], (int) $exp['programacao_id'])) {
                $this->my->rollBack();
                throw new EnvioRecusado('Cliente não existe mais na programação do LaundryControl.');
            }
            $ag = $this->itemAgenda($exp);
            if (!$ag) { $this->my->rollBack(); throw new EnvioRecusado('Não foi possível incluir o cliente na agenda do dia.'); }
        }

        // 4. expedição
        $registradoPor = Regras::registradoPor((string) ($exp['computador_nome'] !== '' ? $exp['computador_nome'] : ($cfg['expedicao']['computador_nome'] ?? '')));
        try {
            $this->my->prepare('INSERT INTO exp_expedicao (agenda_id, data_hora, id_operador, peso_kg, observacao, registrado_por_id, registrado_por)
                                VALUES (:a, :dh, :op, :kg, NULL, NULL, :un)')
                     ->execute([':a' => $ag['id'], ':dh' => $dados['data_hora'], ':op' => (int) $exp['id_operador'],
                                ':kg' => $dados['peso_kg'], ':un' => $registradoPor]);
        } catch (PDOException $e) {
            $this->my->rollBack();
            if ($e->getCode() === '23000' && str_contains($e->getMessage(), 'uk_exp_expedicao_ativa')) {
                return ['tipo' => 'conflito', 'remote_id' => null, 'central' => $this->expedicaoValida((int) $ag['id']), 'cliente' => $ag['cliente_nome']];
            }
            throw $e;
        }
        $id = (int) $this->my->lastInsertId();

        // 5. auditoria — mesmas chaves de ExpedicaoModel::registrar ($dados + agenda_id + cliente)
        $depois = [
            'data_hora'   => $dados['data_hora'],
            'id_operador' => (int) $exp['id_operador'],
            'peso_kg'     => $dados['peso_kg'],
            'observacao'  => null,
            'agenda_id'   => (int) $ag['id'],
            'cliente'     => $ag['cliente_nome'],
        ];
        $this->my->prepare('INSERT INTO exp_auditoria (entidade, entidade_id, acao, usuario_id, usuario_nome, antes_json, depois_json)
                            VALUES (\'expedicao\', :eid, \'registrar\', NULL, :un, NULL, :depois)')
                 ->execute([':eid' => $id, ':un' => $registradoPor, ':depois' => json_encode($depois, JSON_UNESCAPED_UNICODE)]);

        // 6. idempotência + COMMIT
        $this->my->prepare('INSERT INTO lp_sync_applied_ops (op_uuid, tabela, record_uuid, operacao, applied_at, origin_device)
                            VALUES (?, \'exp_expedicao\', ?, \'INSERT\', NOW(3), ?)')
                 ->execute([$item['op_uuid'], $exp['uuid'], substr((string) $cfg['device_id'], 0, 64)]);
        $this->my->commit();

        if ($this->aposCommitCentral) ($this->aposCommitCentral)();
        return ['tipo' => 'enviado', 'remote_id' => $id];
    }

    private function itemAgenda(array $exp): ?array
    {
        $st = $this->my->prepare('SELECT id, cliente_nome FROM exp_agenda WHERE data = ? AND programacao_id = ? FOR UPDATE');
        $st->execute([$exp['data_agenda'], (int) $exp['programacao_id']]);
        return $st->fetch() ?: null;
    }

    private function expedicaoValida(int $agendaId): ?array
    {
        $st = $this->my->prepare('SELECT id, data_hora, peso_kg, registrado_por, id_operador FROM exp_expedicao WHERE agenda_id = ? AND cancelado_em IS NULL');
        $st->execute([$agendaId]);
        return $st->fetch() ?: null;
    }

    /** Depois de uma queda: acha a expedição gravada por este envio (para guardar o id remoto). */
    private function acharRemoto(array $exp): ?int
    {
        $st = $this->my->prepare('SELECT e.id FROM exp_expedicao e JOIN exp_agenda a ON a.id = e.agenda_id
                                   WHERE a.data = ? AND a.programacao_id = ? AND e.data_hora = ? ORDER BY e.id DESC LIMIT 1');
        $st->execute([$exp['data_agenda'], (int) $exp['programacao_id'], $exp['data_hora']]);
        $id = $st->fetchColumn();
        return $id === false ? null : (int) $id;
    }

    private function confirmar(array $item, array $exp, array $r): void
    {
        $this->local->exec('BEGIN IMMEDIATE');
        try {
            if ($r['tipo'] === 'conflito') {
                $c = $r['central'];
                $msg = sprintf('%s já tinha sido lançado%s%s%s. Vale o do LaundryControl.',
                    $exp['cliente_nome'],
                    $c && $c['registrado_por'] ? ' por ' . $c['registrado_por'] : '',
                    $c ? ' às ' . substr($c['data_hora'], 11, 5) : '',
                    $c ? ' (' . number_format((float) $c['peso_kg'], 2, ',', '.') . ' kg)' : '');
                $this->local->prepare('INSERT INTO sync_conflict (tabela, record_uuid, operacao, local_payload, remote_payload, resolution, message)
                                       VALUES (\'exp_expedicao\', ?, \'INSERT\', ?, ?, \'central\', ?)')
                            ->execute([$exp['uuid'], json_encode($exp, JSON_UNESCAPED_UNICODE), $c ? json_encode($c, JSON_UNESCAPED_UNICODE) : null, $msg]);
                $this->local->prepare("UPDATE expedicao SET status_envio = 'conflito', mensagem = ? WHERE id = ?")->execute([$msg, $exp['id']]);
                $this->local->prepare("UPDATE sync_queue SET status = 'conflict', last_error = ?, confirmed_at = ? WHERE id = ?")
                            ->execute([$msg, $this->utc(), $item['id']]);
                if ($c) $this->situacao($exp, (int) $c['id'], $c['data_hora'], (float) $c['peso_kg'], $c['registrado_por'], (int) $c['id_operador']);
                AppConfig::log('sync.log', "Conflito: $msg [{$exp['uuid']}]");
            } else {
                $this->local->prepare("UPDATE expedicao SET status_envio = 'enviado', remote_id = ?, enviado_em = ?, mensagem = NULL WHERE id = ?")
                            ->execute([$r['remote_id'], date('Y-m-d H:i:s'), $exp['id']]);
                $this->local->prepare("UPDATE sync_queue SET status = 'done', confirmed_at = ?, last_error = NULL WHERE id = ?")
                            ->execute([$this->utc(), $item['id']]);
                $this->situacao($exp, $r['remote_id'], $exp['data_hora'], (float) $exp['peso_kg'],
                                Regras::registradoPor((string) $exp['computador_nome']), (int) $exp['id_operador']);
                $this->state->set('last_push_at', date('Y-m-d H:i:s'));
                AppConfig::log('sync.log', ($r['tipo'] === 'ja_enviado' ? 'Já estava no central: ' : 'Enviado: ')
                    . "{$exp['cliente_nome']} {$exp['peso_kg']} kg → exp_expedicao " . ($r['remote_id'] ?? '?') . " [{$exp['uuid']}]");
            }
            $this->local->exec('COMMIT');
        } catch (Throwable $e) {
            $this->local->exec('ROLLBACK');
            throw $e;
        }
    }

    private function situacao(array $exp, ?int $remoteId, string $dataHora, float $peso, ?string $por, ?int $operador): void
    {
        $this->local->prepare('INSERT OR REPLACE INTO situacao_dia (data_agenda, programacao_id, expedicao_id, data_hora, peso_kg, registrado_por, id_operador)
                               VALUES (?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$exp['data_agenda'], (int) $exp['programacao_id'], $remoteId, $dataHora, $peso, $por, $operador]);
    }

    /**
     * Erro: $definitivo = dado recusado (vira 'erro' já). Senão conta tentativa, com espera crescente,
     * e só vira 'erro' ao passar de sync.max_attempts.
     */
    private function marcarErro(array $item, array $exp, string $msg, bool $definitivo): void
    {
        $msg = Regras::corta(AppConfig::redact($msg), 500);
        $tentativas = (int) $item['attempts'] + 1;
        $max = (int) (AppConfig::get()['sync']['max_attempts'] ?? 10);
        if ($definitivo || $tentativas >= $max) {
            $this->local->exec('BEGIN IMMEDIATE');
            try {
                $this->local->prepare("UPDATE sync_queue SET status = 'error', attempts = ?, last_error = ? WHERE id = ?")->execute([$tentativas, $msg, $item['id']]);
                $this->local->prepare("UPDATE expedicao SET status_envio = 'erro', mensagem = ? WHERE id = ?")->execute([$msg, $exp['id']]);
                $this->local->exec('COMMIT');
            } catch (Throwable $e) {
                $this->local->exec('ROLLBACK');
                throw $e;
            }
        } else {
            $espera = min(600, 15 * (2 ** ($tentativas - 1)));
            $this->local->prepare("UPDATE sync_queue SET status = 'pending', attempts = ?, last_error = ?, next_attempt_at = ? WHERE id = ?")
                        ->execute([$tentativas, $msg, $this->utc($espera), $item['id']]);
        }
        $this->state->setMany(['last_error' => $msg, 'last_error_at' => date('Y-m-d H:i:s')]);
        AppConfig::log('sync.log', "Erro ao enviar {$exp['cliente_nome']} (tentativa $tentativas): $msg [{$exp['uuid']}]");
    }
}
