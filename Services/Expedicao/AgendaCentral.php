<?php
/**
 * AgendaCentral — geração da agenda do dia no MySQL central (exp_agenda).
 *
 * Porte de LaundryControl/Models/ExpedicaoModel::garantirAgenda (commit 2ca33f4), com o MESMO
 * comportamento, o MESMO lock ('laundry_exp_agenda') e o MESMO cálculo de saida_em/limite_em
 * (FarolStatus copiado sem alteração). Se a regra mudar lá, tem de mudar aqui.
 *
 *   - Nada para dias futuros nem para planta inativa / dia anterior a planta.agenda_inicio.
 *   - Dia passado que já tem agenda fica congelado (não mexe).
 *   - Hoje: inclui o que falta, atualiza o retrato dos itens ainda sem expedição e retira
 *     clientes que saíram da programação e nunca tiveram expedição.
 *
 * "Hoje" é o relógio deste computador ($agora). A diferença para o servidor aparece nas configurações.
 */
require_once __DIR__ . '/FarolStatus.php';

final class AgendaCentral
{
    public function __construct(private PDO $db, private int $agora) {}

    private function hoje(): string
    {
        return date('Y-m-d', $this->agora);
    }

    /** Gera/sincroniza a agenda de um dia (≤ hoje) para as plantas ativas. */
    public function garantirAgenda(string $data, ?int $plantaId = null): void
    {
        if ($data > $this->hoje()) return;

        $plantas = $this->plantasAtivas($plantaId);
        $plantas = array_filter($plantas, fn($p) => $p['agenda_inicio'] !== null && $data >= $p['agenda_inicio']);
        if (!$plantas) return;

        $hoje = $data === $this->hoje();
        $dia  = (int) date('N', strtotime($data));

        $lock = (int) $this->db->query("SELECT GET_LOCK('laundry_exp_agenda', 5)")->fetchColumn() === 1;
        try {
            foreach ($plantas as $p) {
                $pid = (int) $p['id'];
                $existentes = $this->agendaExistente($data, $pid);
                if (!$hoje && $existentes) continue;    // passado já gerado: congelado

                $prog = $this->db->prepare('
                    SELECT id, id_cliente, contrato, cliente_nome, rota_codigo, rota_nome, sequencia, horario_rota, janela_de, janela_ate
                      FROM exp_rota_programacao
                     WHERE planta_id = :p AND dia_semana = :d AND ativo = 1');
                $prog->execute([':p' => $pid, ':d' => $dia]);
                $prog = $prog->fetchAll(PDO::FETCH_ASSOC);

                $this->db->beginTransaction();
                try {
                    $ins = $this->db->prepare('
                        INSERT IGNORE INTO exp_agenda
                            (data, programacao_id, planta_id, id_cliente, contrato, cliente_nome, rota_codigo, rota_nome,
                             sequencia, horario_rota, janela_de, janela_ate, saida_em, limite_em)
                        VALUES (:data, :prog, :planta, :cli, :contrato, :nome, :rota, :rota_nome, :seq, :hr, :de, :ate, :saida, :limite)');
                    $upd = $this->db->prepare('
                        UPDATE exp_agenda
                           SET id_cliente = :cli, contrato = :contrato, cliente_nome = :nome, rota_codigo = :rota, rota_nome = :rota_nome,
                               sequencia = :seq, horario_rota = :hr, janela_de = :de, janela_ate = :ate, saida_em = :saida, limite_em = :limite
                         WHERE id = :id');

                    $vistos = [];
                    foreach ($prog as $r) {
                        $vistos[(int) $r['id']] = true;
                        $v = self::valores($data, $r);
                        $atual = $existentes[(int) $r['id']] ?? null;
                        if ($atual === null) {
                            $ins->execute($v + [':data' => $data, ':prog' => $r['id'], ':planta' => $pid]);
                        } elseif ($hoje && !$atual['tem_expedicao'] && $this->snapshotMudou($atual, $v)) {
                            $upd->execute($v + [':id' => $atual['id']]);
                        }
                    }

                    // Hoje: cliente que saiu da programação e ainda não tem nenhuma expedição sai da agenda
                    if ($hoje) {
                        $del = $this->db->prepare('DELETE FROM exp_agenda WHERE id = :id');
                        foreach ($existentes as $progId => $a) {
                            if (!isset($vistos[$progId]) && !$a['tem_qualquer_expedicao']) $del->execute([':id' => $a['id']]);
                        }
                    }
                    $this->db->commit();
                } catch (Throwable $e) {
                    $this->db->rollBack();
                    throw $e;
                }
            }
        } finally {
            if ($lock) $this->db->query("SELECT RELEASE_LOCK('laundry_exp_agenda')");
        }
    }

    /** O dia já tem agenda para a planta? (nunca criamos só a linha do cliente num dia sem agenda) */
    public function diaTemAgenda(string $data, int $plantaId): bool
    {
        $st = $this->db->prepare('SELECT 1 FROM exp_agenda WHERE data = :d AND planta_id = :p LIMIT 1');
        $st->execute([':d' => $data, ':p' => $plantaId]);
        return (bool) $st->fetchColumn();
    }

    /**
     * Inclui SÓ este item numa agenda que já existe (dia congelado ou cliente incluído depois).
     * Usa a linha da programação mesmo se ela tiver sido desativada (ativo = 0 nunca é apagada).
     * Deve ser chamado dentro da transação do envio.
     */
    public function incluirItem(string $data, int $programacaoId): bool
    {
        $st = $this->db->prepare('
            SELECT id, planta_id, id_cliente, contrato, cliente_nome, rota_codigo, rota_nome, sequencia, horario_rota, janela_de, janela_ate
              FROM exp_rota_programacao WHERE id = :id');
        $st->execute([':id' => $programacaoId]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if (!$r) return false;
        $this->db->prepare('
            INSERT IGNORE INTO exp_agenda
                (data, programacao_id, planta_id, id_cliente, contrato, cliente_nome, rota_codigo, rota_nome,
                 sequencia, horario_rota, janela_de, janela_ate, saida_em, limite_em)
            VALUES (:data, :prog, :planta, :cli, :contrato, :nome, :rota, :rota_nome, :seq, :hr, :de, :ate, :saida, :limite)')
            ->execute(self::valores($data, $r) + [':data' => $data, ':prog' => $r['id'], ':planta' => $r['planta_id']]);
        return true;
    }

    private static function valores(string $data, array $r): array
    {
        return [
            ':cli' => $r['id_cliente'], ':contrato' => $r['contrato'], ':nome' => $r['cliente_nome'],
            ':rota' => $r['rota_codigo'], ':rota_nome' => $r['rota_nome'], ':seq' => $r['sequencia'],
            ':hr' => $r['horario_rota'], ':de' => $r['janela_de'], ':ate' => $r['janela_ate'],
            ':saida'  => FarolStatus::saida($data, $r['horario_rota']),
            ':limite' => FarolStatus::limite($data, $r['janela_de'], $r['janela_ate'], $r['horario_rota']),
        ];
    }

    private function agendaExistente(string $data, int $plantaId): array
    {
        $st = $this->db->prepare('
            SELECT a.id, a.programacao_id, a.id_cliente, a.contrato, a.cliente_nome, a.rota_codigo, a.rota_nome, a.sequencia,
                   a.horario_rota, a.janela_de, a.janela_ate, a.saida_em, a.limite_em,
                   EXISTS(SELECT 1 FROM exp_expedicao e WHERE e.agenda_id = a.id AND e.cancelado_em IS NULL) AS tem_expedicao,
                   EXISTS(SELECT 1 FROM exp_expedicao e WHERE e.agenda_id = a.id) AS tem_qualquer_expedicao
              FROM exp_agenda a WHERE a.data = :d AND a.planta_id = :p');
        $st->execute([':d' => $data, ':p' => $plantaId]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $r['tem_expedicao'] = (int) $r['tem_expedicao'] === 1;
            $r['tem_qualquer_expedicao'] = (int) $r['tem_qualquer_expedicao'] === 1;
            $out[(int) $r['programacao_id']] = $r;
        }
        return $out;
    }

    private function snapshotMudou(array $a, array $v): bool
    {
        $par = [
            'id_cliente' => ':cli', 'contrato' => ':contrato', 'cliente_nome' => ':nome', 'rota_codigo' => ':rota',
            'rota_nome' => ':rota_nome', 'sequencia' => ':seq', 'horario_rota' => ':hr', 'janela_de' => ':de',
            'janela_ate' => ':ate', 'saida_em' => ':saida', 'limite_em' => ':limite',
        ];
        foreach ($par as $col => $k) {
            if ((string) ($a[$col] ?? '') !== (string) ($v[$k] ?? '')) return true;
        }
        return false;
    }

    private function plantasAtivas(?int $plantaId): array
    {
        $sql = 'SELECT id, codigo, nome, minutos_alerta, fim_expediente, agenda_inicio FROM planta WHERE ativo = 1';
        if ($plantaId) {
            $st = $this->db->prepare($sql . ' AND id = :id');
            $st->execute([':id' => $plantaId]);
            return $st->fetchAll(PDO::FETCH_ASSOC);
        }
        return $this->db->query($sql . ' ORDER BY nome')->fetchAll(PDO::FETCH_ASSOC);
    }
}
