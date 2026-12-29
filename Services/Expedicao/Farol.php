<?php
/**
 * Farol — painel do dia, alertas e histórico da expedição (regras do LaundryControl, ExpedicaoModel).
 * Lê só o SQLite local: funciona sem internet e nunca espera pela rede.
 *
 * De onde vem cada dia:
 *   hoje      programação atual; cliente já expedido mantém os dados da agenda (congelados no central)
 *   passado   farol_agenda (cópia do central); dia que o central nunca gerou = programação, como o garantirAgenda faria
 *   futuro    prévia da programação
 * Expedição: situacao_dia / farol_agenda (central) e, por cima, o que este computador ainda não enviou.
 *
 * Alertas (farol_alerta): um por cliente, dia e tipo. "anunciado_em" impede repetir sirene e voz,
 * mesmo com o aplicativo reaberto ou com duas telas abertas (anunciar() é atômico).
 */
require_once __DIR__ . '/FarolStatus.php';
require_once __DIR__ . '/Regras.php';

final class Farol
{
    public const TIPOS_ALERTA = [
        'proximo'      => 'Próximo do limite',
        'atrasado'     => 'Atrasado',
        'pendente_fim' => 'Pendente no fim do expediente',
    ];

    /** Situação iniciada há mais tempo que isto aparece no painel, mas não toca (ex.: aplicativo aberto à tarde). */
    public const ANUNCIO_MAX_MIN = 30;

    /** Clientes falados por rota; o resto vira "e mais N clientes". */
    public const CLIENTES_FALADOS = 8;

    private int $agora;
    private ?array $operadores = null;

    public function __construct(private PDO $db, ?int $agora = null)
    {
        $this->agora = $agora ?? time();
    }

    public function hoje(): string { return date('Y-m-d', $this->agora); }

    private function dia(string $data, int $dias): string { return date('Y-m-d', strtotime("$data $dias day")); }

    /** @return array<int,array> plantas ativas (todas, ou só a pedida) */
    public function plantas(?int $id = null): array
    {
        $out = [];
        foreach ($this->db->query('SELECT * FROM planta WHERE ativo = 1 ORDER BY nome') as $p) {
            if ($id === null || (int) $p['id'] === $id) $out[(int) $p['id']] = $p;
        }
        return $out;
    }

    // ══════════════════════════════════════════════════════════════
    //  LINHAS DE UM DIA
    // ══════════════════════════════════════════════════════════════

    public function linhas(string $data, ?int $plantaId): array
    {
        $hoje  = $this->hoje();
        $sit   = $this->porItem('SELECT programacao_id, expedicao_id, data_hora, peso_kg, id_operador, observacao FROM situacao_dia WHERE data_agenda = ?', [$data]);
        $local = $this->porItem("SELECT programacao_id, NULL AS expedicao_id, data_hora, peso_kg, id_operador, NULL AS observacao, status_envio
                                   FROM expedicao WHERE data_agenda = ? AND status_envio IN ('aguardando','erro')", [$data]);
        $out = [];
        foreach ($this->plantas($plantaId) as $pid => $p) {
            $iniciada = $p['agenda_inicio'] !== null && $data >= $p['agenda_inicio'];
            if ($data <= $hoje && !$iniciada) continue;    // nada é inventado antes da primeira importação

            $copia = $data > $hoje ? [] : $this->porItem('SELECT * FROM farol_agenda WHERE data = ? AND planta_id = ?', [$data, $pid]);
            if ($data < $hoje && $copia) {
                $itens = $copia;
            } else {
                $itens = $this->programacao($data, $pid);
                foreach ($copia as $id => $c) {
                    if ($c['data_hora'] !== null && isset($sit[$id])) $itens[$id] = $c;
                }
            }
            foreach ($itens as $id => $i) {
                // Hoje e ontem valem pela situação do dia (mais nova que a cópia); antes disso, pela cópia.
                $e = $sit[$id] ?? ($data < $this->dia($hoje, -1) && ($i['data_hora'] ?? null) !== null ? $i : null) ?? $local[$id] ?? null;
                $l = [
                    'data'           => $data,
                    'programacao_id' => (int) $id,
                    'planta_id'      => $pid,
                    'planta'         => $p['codigo'],
                    'id_cliente'     => $i['id_cliente'] === null ? null : (int) $i['id_cliente'],
                    'contrato'       => $i['contrato'],
                    'cliente'        => $i['cliente_nome'],
                    'rota_codigo'    => $i['rota_codigo'],
                    'rota_nome'      => $i['rota_nome'],
                    'sequencia'      => $i['sequencia'] === null ? null : (int) $i['sequencia'],
                    'saida_em'       => $i['saida_em'],
                    'janela_de'      => $i['janela_de'] === null ? null : substr($i['janela_de'], 0, 5),
                    'janela_ate'     => $i['janela_ate'] === null ? null : substr($i['janela_ate'], 0, 5),
                    'limite_em'      => $i['limite_em'],
                    'expedido_em'    => $e['data_hora'] ?? null,
                    'peso_kg'        => isset($e['peso_kg']) ? (float) $e['peso_kg'] : null,
                    'id_operador'    => isset($e['id_operador']) ? (int) $e['id_operador'] : null,
                    'operador'       => isset($e['id_operador']) ? $this->operador((int) $e['id_operador']) : null,
                    'observacao'     => $e['observacao'] ?? null,
                    'envio'          => $e['status_envio'] ?? null,     // aguardando | erro | null (já no central)
                ];
                $out[] = $l + FarolStatus::calcular(
                    $l['limite_em'] ? strtotime($l['limite_em']) : null,
                    $l['expedido_em'] ? strtotime($l['expedido_em']) : null,
                    $this->agora, (int) $p['minutos_alerta']);
            }
        }
        return $out;
    }

    private function porItem(string $sql, array $params): array
    {
        $st = $this->db->prepare($sql);
        $st->execute($params);
        $out = [];
        foreach ($st->fetchAll() as $r) $out[(int) $r['programacao_id']] = $r;
        return $out;
    }

    private function programacao(string $data, int $plantaId): array
    {
        $itens = $this->porItem('SELECT id AS programacao_id, id_cliente, contrato, cliente_nome, rota_codigo, rota_nome, sequencia,
                                        horario_rota, janela_de, janela_ate
                                   FROM rota_programada WHERE planta_id = ? AND dia_semana = ?', [$plantaId, Regras::diaSemana($data)]);
        foreach ($itens as &$i) {
            $i['saida_em']  = FarolStatus::saida($data, $i['horario_rota']);
            $i['limite_em'] = FarolStatus::limite($data, $i['janela_de'], $i['janela_ate'], $i['horario_rota']);
        }
        return $itens;
    }

    private function operador(int $id): string
    {
        $this->operadores ??= $this->db->query('SELECT id, nome FROM operador')->fetchAll(PDO::FETCH_KEY_PAIR);
        return $this->operadores[$id] ?? "nº $id";
    }

    // ══════════════════════════════════════════════════════════════
    //  PAINEL DO DIA
    // ══════════════════════════════════════════════════════════════

    public function painel(string $data, ?int $plantaId): array
    {
        $hoje    = $this->hoje();
        $plantas = $this->plantas($plantaId);
        $linhas  = $this->linhas($data, $plantaId);
        if ($data === $hoje || $data === $this->dia($hoje, -1)) $this->gerarAlertas($linhas, $data);

        // Ordem operacional: o que exige ação primeiro.
        $peso = ['atrasado' => 0, 'proximo' => 1, 'pendente' => 2, 'sem_horario' => 3, 'expedido_atraso' => 4, 'expedido' => 5];
        $k = fn(array $l) => [$peso[$l['status']], $l['limite_em'] ?? '9', $l['rota_codigo'], $l['sequencia'] ?? 99999, $l['cliente']];
        usort($linhas, fn($a, $b) => $k($a) <=> $k($b));

        $comInicio = array_filter($plantas, fn($p) => $p['agenda_inicio'] !== null);
        return [
            'data'            => $data,
            'hoje'            => $hoje,
            'futuro'          => $data > $hoje,
            'agora'           => date('Y-m-d H:i:s', $this->agora),
            'kpis'            => $this->kpis($linhas),
            'linhas'          => $linhas,
            'alertas'         => $data > $hoje ? [] : $this->alertas($data, $linhas),
            'sem_programacao' => !$comInicio,
            'antes_inicio'    => $data <= $hoje && $comInicio && !array_filter($comInicio, fn($p) => $data >= $p['agenda_inicio']),
        ];
    }

    public function kpis(array $linhas): array
    {
        $c = array_fill_keys(array_keys(FarolStatus::ROTULOS), 0);
        $kg = 0.0;
        foreach ($linhas as $l) { $c[$l['status']]++; $kg += $l['peso_kg'] ?? 0; }
        $total = count($linhas);
        $exped = $c['expedido'] + $c['expedido_atraso'];
        return [
            'programados'         => $total,
            'expedidos'           => $exped,
            'expedidos_prazo'     => $c['expedido'],
            'expedidos_atraso'    => $c['expedido_atraso'],
            'pendentes'           => $total - $exped,
            'proximos'            => $c['proximo'],
            'atrasados_pendentes' => $c['atrasado'],
            'atrasados'           => $c['atrasado'] + $c['expedido_atraso'],
            'sem_horario'         => $c['sem_horario'],
            'percentual'          => $total > 0 ? round($exped / $total * 100, 1) : null,
            'kg_expedido'         => round($kg, 2),
        ];
    }

    // ══════════════════════════════════════════════════════════════
    //  ALERTAS
    // ══════════════════════════════════════════════════════════════

    private function gerarAlertas(array $linhas, string $data): void
    {
        $plantas = $this->plantas();
        $st = $this->db->prepare("SELECT programacao_id || '|' || tipo FROM farol_alerta WHERE data_agenda = ?");
        $st->execute([$data]);
        $tem = array_flip($st->fetchAll(PDO::FETCH_COLUMN));

        $novos = [];
        foreach ($linhas as $l) {
            if ($l['expedido_em'] !== null) continue;
            $p = $plantas[$l['planta_id']];
            $lim = $l['limite_em'] ? strtotime($l['limite_em']) : null;
            $tipos = [];
            if ($l['status'] === 'proximo')  $tipos['proximo']  = $lim - (int) $p['minutos_alerta'] * 60;
            if ($l['status'] === 'atrasado') $tipos['atrasado'] = $lim;
            $fim = strtotime($data . ' ' . $p['fim_expediente']);
            if ($this->agora >= $fim) $tipos['pendente_fim'] = $fim;
            foreach ($tipos as $t => $momento) {
                if (!isset($tem["{$l['programacao_id']}|$t"])) {
                    $novos[] = [$data, $l['programacao_id'], $l['planta_id'], $t, $this->mensagem($t, $l),
                                date('Y-m-d H:i:s', $momento), date('Y-m-d H:i:s', $this->agora)];
                }
            }
        }
        if (!$novos) return;    // quase sempre: nenhuma escrita no banco
        $this->db->exec('BEGIN IMMEDIATE');
        try {
            $ins = $this->db->prepare('INSERT OR IGNORE INTO farol_alerta (data_agenda, programacao_id, planta_id, tipo, mensagem, momento, criado_em)
                                       VALUES (?, ?, ?, ?, ?, ?, ?)');
            foreach ($novos as $n) $ins->execute($n);
            $this->db->prepare('DELETE FROM farol_alerta WHERE data_agenda < ?')->execute([$this->dia($this->hoje(), -60)]);
            $this->db->exec('COMMIT');
        } catch (Throwable $e) {
            $this->db->exec('ROLLBACK');
            throw $e;
        }
    }

    private function mensagem(string $tipo, array $l): string
    {
        $quem = "{$l['cliente']} (rota {$l['rota_codigo']}" . ($l['sequencia'] !== null ? ", seq. {$l['sequencia']}" : '') . ')';
        $lim  = $l['limite_em'] ? substr($l['limite_em'], 11, 5) : '';
        return Regras::corta(match ($tipo) {
            'proximo'      => "$quem — faltam {$l['minutos']} min para o limite das $lim",
            'atrasado'     => "$quem — limite das $lim ultrapassado sem expedição",
            'pendente_fim' => "$quem — ainda pendente no fim do expediente",
        }, 255);
    }

    private function alertas(string $data, array $linhas): array
    {
        $porId = array_column($linhas, null, 'programacao_id');
        $st = $this->db->prepare('SELECT id, programacao_id, tipo, mensagem, momento, criado_em FROM farol_alerta WHERE data_agenda = ? ORDER BY momento DESC, id DESC');
        $st->execute([$data]);
        $out = [];
        foreach ($st->fetchAll() as $a) {
            $l = $porId[$a['programacao_id']] ?? null;
            if (!$l) continue;      // outra planta, ou saiu da programação
            $out[] = ['id' => (int) $a['id'], 'tipo' => $a['tipo'], 'tipo_rotulo' => self::TIPOS_ALERTA[$a['tipo']], 'mensagem' => $a['mensagem'],
                      'momento' => $a['momento'], 'criado_em' => $a['criado_em'], 'resolvido' => $l['expedido_em'] !== null];
        }
        return $out;
    }

    // ══════════════════════════════════════════════════════════════
    //  AVISOS SONOROS — um por rota e tipo, com os clientes ainda pendentes
    // ══════════════════════════════════════════════════════════════

    /** Avisos à espera de sirene e voz. Avalia hoje e ontem (rotas noturnas vencem de madrugada). */
    public function avisos(int $plantaId): array
    {
        $out = [];
        $atrasados = 0;
        foreach ([$this->dia($this->hoje(), -1), $this->hoje()] as $data) {
            $linhas = $this->linhas($data, $plantaId);
            $this->gerarAlertas($linhas, $data);
            if ($data === $this->hoje()) $atrasados = $this->kpis($linhas)['atrasados_pendentes'];
            array_push($out, ...$this->agruparAvisos($data, $linhas, 'anunciado_em IS NULL', []));
        }
        $ordem = ['atrasado' => 0, 'proximo' => 1, 'pendente_fim' => 2];
        usort($out, fn($a, $b) => [$ordem[$a['tipo']], $a['momento'], $a['rota_codigo']] <=> [$ordem[$b['tipo']], $b['momento'], $b['rota_codigo']]);
        return ['avisos' => $out, 'atrasados' => $atrasados];
    }

    /**
     * Reserva os alertas para anunciar agora. Quem chega depois (outra tela, outro toque) não recebe nada.
     * Devolve os avisos com a situação deste instante: cliente expedido enquanto esperava na fila não é falado.
     */
    public function anunciar(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($i) => $i > 0)));
        if (!$ids) return [];
        $in = implode(',', array_fill(0, count($ids), '?'));
        $this->db->exec('BEGIN IMMEDIATE');
        try {
            $st = $this->db->prepare("SELECT id, data_agenda, planta_id FROM farol_alerta WHERE anunciado_em IS NULL AND id IN ($in)");
            $st->execute($ids);
            $livres = $st->fetchAll();
            $this->db->prepare("UPDATE farol_alerta SET anunciado_em = ? WHERE anunciado_em IS NULL AND id IN ($in)")
                     ->execute([date('Y-m-d H:i:s', $this->agora), ...$ids]);
            $this->db->exec('COMMIT');
        } catch (Throwable $e) {
            $this->db->exec('ROLLBACK');
            throw $e;
        }
        $dias = [];
        foreach ($livres as $l) $dias["{$l['data_agenda']}|{$l['planta_id']}"][] = (int) $l['id'];
        $out = [];
        foreach ($dias as $k => $doDia) {
            [$data, $pid] = explode('|', $k);
            array_push($out, ...$this->agruparAvisos($data, $this->linhas($data, (int) $pid),
                'id IN (' . implode(',', $doDia) . ')', []));
        }
        return $out;
    }

    private function agruparAvisos(string $data, array $linhas, string $where, array $params): array
    {
        $porId = array_column($linhas, null, 'programacao_id');
        $st = $this->db->prepare("SELECT id, programacao_id, tipo, momento FROM farol_alerta WHERE data_agenda = ? AND momento >= ? AND $where");
        $st->execute([$data, date('Y-m-d H:i:s', $this->agora - self::ANUNCIO_MAX_MIN * 60), ...$params]);
        $g = [];
        foreach ($st->fetchAll() as $a) {
            $l = $porId[$a['programacao_id']] ?? null;
            if (!$l || $l['expedido_em'] !== null) continue;
            if ($a['tipo'] !== 'pendente_fim' && $l['status'] !== $a['tipo']) continue;    // "próximo" que já virou "atrasado"
            $k = "$data|{$l['rota_codigo']}|{$a['tipo']}";
            $g[$k] ??= ['chave' => $k, 'tipo' => $a['tipo'], 'tipo_rotulo' => self::TIPOS_ALERTA[$a['tipo']], 'data' => $data,
                        'rota_codigo' => $l['rota_codigo'], 'rota_nome' => $l['rota_nome'], 'momento' => $a['momento'], 'ids' => [], 'linhas' => []];
            $g[$k]['ids'][] = (int) $a['id'];
            $g[$k]['momento'] = min($g[$k]['momento'], $a['momento']);
            $g[$k]['linhas'][] = $l;
        }
        return array_values(array_map(function ($a) {
            usort($a['linhas'], fn($x, $y) => [$x['sequencia'] ?? 99999, $x['cliente']] <=> [$y['sequencia'] ?? 99999, $y['cliente']]);
            $a['clientes'] = array_column($a['linhas'], 'cliente');
            $lim = array_filter($a['linhas'], fn($l) => $l['limite_em'] !== null);
            usort($lim, fn($x, $y) => $x['limite_em'] <=> $y['limite_em']);
            $a['limite']  = $lim ? substr($lim[0]['limite_em'], 11, 5) : null;
            $a['minutos'] = $lim ? $lim[0]['minutos'] : null;
            unset($a['linhas']);
            $a['texto'] = self::texto($a);
            $a['fala']  = self::fala($a);
            return $a;
        }, $g));
    }

    /** Texto mostrado na tela enquanto a voz fala. */
    public static function texto(array $a): string
    {
        $rota = $a['rota_codigo'] . ($a['rota_nome'] !== '' && $a['rota_nome'] !== $a['rota_codigo'] ? ' - ' . $a['rota_nome'] : '');
        return "ATENÇÃO! ROTA $rota. " . (count($a['clientes']) > 1 ? 'CLIENTES: ' : 'CLIENTE: ') . self::lista($a['clientes'], ' E ') . '.';
    }

    /** Frases da voz, na ordem: chamada, rota, clientes, situação. */
    public static function fala(array $a): array
    {
        $nomes = array_map([self::class, 'pronuncia'], array_slice($a['clientes'], 0, self::CLIENTES_FALADOS));
        $resto = count($a['clientes']) - count($nomes);
        if ($resto > 0) $nomes[] = "mais $resto " . ($resto > 1 ? 'clientes' : 'cliente');
        $rota = self::pronunciaCodigo($a['rota_codigo']);
        if ($a['rota_nome'] !== '' && $a['rota_nome'] !== $a['rota_codigo']) $rota .= ', ' . self::pronuncia($a['rota_nome']);
        $min = (int) ($a['minutos'] ?? 0);
        return [
            'Atenção!',
            "Rota $rota.",
            (count($a['clientes']) > 1 ? 'Clientes: ' : 'Cliente: ') . self::lista($nomes, ' e ') . '.',
            match ($a['tipo']) {
                'atrasado' => 'Limite das ' . self::pronunciaHora($a['limite']) . ' ultrapassado.',
                'proximo'  => ($min === 1 ? 'Falta 1 minuto' : "Faltam $min minutos") . ' para o limite das ' . self::pronunciaHora($a['limite']) . '.',
                default    => 'Pendente no fim do expediente.',
            },
        ];
    }

    private static function lista(array $n, string $e): string
    {
        $ultimo = array_pop($n);
        return $n ? implode(', ', $n) . $e . $ultimo : (string) $ultimo;
    }

    /** Código comprido é falado de dois em dois, como telefone (1961022 → "19 61 0 22"); curto, como está ("05"). */
    public static function pronunciaCodigo(string $c): string
    {
        if (!preg_match('/^\d{4,}$/', $c)) return $c;
        $p = str_split($c, 2);
        if (strlen(end($p)) === 1) { $u = array_pop($p); $p[] = array_pop($p) . $u; }
        return implode(' ', array_map(fn($x) => preg_replace('/0(?=\d)/A', '0 ', $x), $p));
    }

    /** Ajuda a voz com as abreviações da planilha: HP = hospital, CL = clínica; sigla que não se lê como palavra é soletrada (HMC, CBA). */
    public static function pronuncia(string $nome): string
    {
        $out = [];
        foreach (preg_split('/\s+/u', trim($nome)) as $p) {
            $sem = rtrim(mb_strtoupper($p), '.');
            $out[] = match (true) {
                $sem === 'HP' => 'hospital',
                $sem === 'CL' => 'clínica',
                (bool) preg_match('/^([B-DF-HJ-NP-TV-XZ]{2,5}|[B-DF-HJ-NP-TV-XZ][B-DFGJKMNP-TV-XZ][A-Z])$/', $sem) => implode(' ', str_split($sem)),
                (bool) preg_match('/^[A-Z]?\d+$|^[IVX]+$/', $sem) => $sem,
                $p === '-' => ',',
                default => mb_convert_case($p, MB_CASE_TITLE),      // tudo em maiúsculas algumas vozes soletram
            };
        }
        return str_replace(' ,', ',', implode(' ', $out));
    }

    private static function pronunciaHora(?string $h): string
    {
        if (!$h) return '';
        [$hh, $mm] = array_map('intval', explode(':', $h));
        return $mm === 0 ? "$hh " . ($hh === 1 ? 'hora' : 'horas') : "$hh e $mm";
    }

    // ══════════════════════════════════════════════════════════════
    //  HISTÓRICO
    // ══════════════════════════════════════════════════════════════

    /** @param array $f planta, cliente ('c<id>' ou 'k<contrato>'), rota, status */
    public function historico(string $de, string $ate, array $f): array
    {
        $linhas = [];
        for ($d = $de; $d <= min($ate, $this->hoje()); $d = $this->dia($d, 1)) {
            array_push($linhas, ...$this->linhas($d, !empty($f['planta']) ? (int) $f['planta'] : null));
        }
        $cli = (string) ($f['cliente'] ?? '');
        $grupo = match ($f['status'] ?? '') {
            'no_prazo'   => ['expedido'],
            'com_atraso' => ['expedido_atraso'],
            'atrasado'   => ['atrasado'],
            'pendente'   => ['pendente', 'proximo', 'sem_horario'],
            'expedido'   => ['expedido', 'expedido_atraso'],
            default      => array_keys(FarolStatus::ROTULOS),
        };
        $linhas = array_values(array_filter($linhas, fn($l) => in_array($l['status'], $grupo, true)
            && (empty($f['rota']) || $l['rota_codigo'] === $f['rota'])
            && ($cli === '' || $cli === self::chaveCliente($l))));
        usort($linhas, fn($a, $b) => [$b['data'], $b['limite_em'] ?? '', $a['cliente']] <=> [$a['data'], $a['limite_em'] ?? '', $b['cliente']]);

        return [
            'de' => $de, 'ate' => $ate,
            'kpis'         => $this->kpis($linhas) + ['pontualidade' => $this->pontualidade($linhas)['percentual']],
            'linhas'       => $linhas,
            'por_cliente'  => $this->agrupar($linhas, fn($l) => self::chaveCliente($l), fn($l) => $l['cliente']),
            'por_rota'     => $this->agrupar($linhas, fn($l) => $l['planta'] . '|' . $l['rota_codigo'], fn($l) => $l['rota_codigo'] . ($l['rota_nome'] !== '' ? ' — ' . $l['rota_nome'] : '')),
            'por_operador' => $this->agrupar(array_filter($linhas, fn($l) => $l['operador'] !== null), fn($l) => 'o' . $l['id_operador'], fn($l) => $l['operador']),
            'por_dia'      => $this->porDia($linhas),
        ];
    }

    private static function chaveCliente(array $l): string
    {
        return $l['id_cliente'] !== null ? 'c' . $l['id_cliente'] : 'k' . $l['contrato'];
    }

    /** Expedidos no prazo ÷ itens com resultado definido (dentro do prazo e sem limite não entram). */
    public function pontualidade(array $linhas): array
    {
        $prazo = 0; $base = 0;
        foreach ($linhas as $l) {
            if ($l['limite_em'] === null || !in_array($l['status'], ['expedido', 'expedido_atraso', 'atrasado'], true)) continue;
            $base++;
            if ($l['status'] === 'expedido') $prazo++;
        }
        return ['no_prazo' => $prazo, 'base' => $base, 'percentual' => $base > 0 ? round($prazo / $base * 100, 1) : null];
    }

    private function agrupar(array $linhas, callable $chave, callable $rotulo): array
    {
        $g = [];
        foreach ($linhas as $l) {
            $k = $chave($l);
            $g[$k]['nome'] ??= $rotulo($l);
            $g[$k]['linhas'][] = $l;
        }
        $out = [];
        foreach ($g as $x) {
            $k = $this->kpis($x['linhas']);
            $out[] = ['nome' => $x['nome'], 'programados' => $k['programados'], 'expedidos' => $k['expedidos'], 'no_prazo' => $k['expedidos_prazo'],
                      'com_atraso' => $k['expedidos_atraso'], 'atrasados' => $k['atrasados_pendentes'], 'kg' => $k['kg_expedido'],
                      'pontualidade' => $this->pontualidade($x['linhas'])['percentual']];
        }
        usort($out, fn($a, $b) => [$a['pontualidade'] ?? 101, -$a['programados']] <=> [$b['pontualidade'] ?? 101, -$b['programados']]);
        return $out;
    }

    private function porDia(array $linhas): array
    {
        $d = [];
        foreach ($linhas as $l) $d[$l['data']][] = $l;
        ksort($d);
        $out = [];
        foreach ($d as $data => $ls) {
            $k = $this->kpis($ls);
            $out[] = ['data' => $data, 'programados' => $k['programados'], 'expedidos' => $k['expedidos'], 'atrasados' => $k['atrasados'],
                      'pontualidade' => $this->pontualidade($ls)['percentual']];
        }
        return $out;
    }

    public function filtros(): array
    {
        return [
            'plantas'  => array_values(array_map(fn($p) => ['id' => (int) $p['id'], 'codigo' => $p['codigo'], 'nome' => $p['nome']], $this->plantas())),
            'rotas'    => $this->db->query('SELECT rota_codigo AS codigo, MAX(rota_nome) AS nome
                                              FROM (SELECT rota_codigo, rota_nome FROM rota_programada UNION SELECT rota_codigo, rota_nome FROM farol_agenda)
                                          GROUP BY rota_codigo ORDER BY rota_codigo')->fetchAll(),
            'clientes' => $this->db->query("SELECT CASE WHEN id_cliente IS NULL THEN 'k' || contrato ELSE 'c' || id_cliente END AS chave, MAX(cliente_nome) AS nome
                                              FROM (SELECT id_cliente, contrato, cliente_nome FROM rota_programada UNION SELECT id_cliente, contrato, cliente_nome FROM farol_agenda)
                                          GROUP BY 1 ORDER BY 2")->fetchAll(),
        ];
    }
}
