<?php
// Controllers/DashboardController.php
// Camada de controle — chama o Model, transforma os dados
// no formato que o frontend (View) espera e devolve JSON.
// Não contém SQL. Não imprime HTML.

require_once __DIR__ . '/../Models/DashboardModel.php';

class DashboardController {

    private DashboardModel $model;

    // Dias da semana em português
    private array $semana = [
        'Monday'    => 'Segunda-feira',
        'Tuesday'   => 'Terça-feira',
        'Wednesday' => 'Quarta-feira',
        'Thursday'  => 'Quinta-feira',
        'Friday'    => 'Sexta-feira',
        'Saturday'  => 'Sábado',
        'Sunday'    => 'Domingo',
    ];

    public function __construct() {
        $this->model = new DashboardModel();
    }

    // ─────────────────────────────────────────────
    // Gráfico 1 — formata os 7 dias garantindo que
    // todos os dias apareçam mesmo sem registros
    // ─────────────────────────────────────────────
    public function grafico1(): array {
        $rows = $this->model->totalUltimos7Dias();

        // Indexa por data
        $mapa = [];
        foreach ($rows as $r) {
            $mapa[$r['dia']] = $r;
        }

        // Garante os 7 dias, preenchendo dias vazios com zero
        $lista = [];
        for ($i = 6; $i >= 0; $i--) {
            $data = date('Y-m-d', strtotime("-{$i} days"));
            if (isset($mapa[$data])) {
                $r = $mapa[$data];
                $lista[] = [
                    'dia_semana'      => $this->semana[$r['dia_semana_en']] ?? $r['dia_semana_en'],
                    'dia_fmt'         => $r['dia_fmt'],
                    'total_kg'        => (float)$r['total_kg'],
                    'total_registros' => (int)$r['total_registros'],
                    'media_kg'        => (float)$r['media_kg'],
                ];
            } else {
                $lista[] = [
                    'dia_semana'      => $this->semana[date('l', strtotime($data))] ?? '',
                    'dia_fmt'         => date('d/m', strtotime($data)),
                    'total_kg'        => 0.0,
                    'total_registros' => 0,
                    'media_kg'        => 0.0,
                ];
            }
        }

        $totalKg  = array_sum(array_column($lista, 'total_kg'));
        $diasComDados = count(array_filter($lista, fn($r) => $r['total_kg'] > 0));

        return [
            'labels'          => array_map(fn($r) => [$r['dia_semana'], $r['dia_fmt']], $lista),
            'data'            => array_column($lista, 'total_kg'),
            'total_kg'        => round($totalKg, 1),
            'total_registros' => array_sum(array_column($lista, 'total_registros')),
            'media_kg'        => round($diasComDados > 0 ? $totalKg / $diasComDados : 0, 1),
        ];
    }

    // ─────────────────────────────────────────────
    // Gráfico 2 — pico 1º turno
    // ─────────────────────────────────────────────
    public function grafico2(): array {
        $rows = $this->model->picoPor20min1Turno();
        return $this->formatarPico($rows, '06:00', '14:20');
    }

    // ─────────────────────────────────────────────
    // Gráfico 3 — pico 2º turno
    // ─────────────────────────────────────────────
    public function grafico3(): array {
        $rows = $this->model->picoPor20min2Turno();
        return $this->formatarPico($rows, '14:20', '23:00');
    }

    // ─────────────────────────────────────────────
    // Gráfico 4 — peso por item 1º turno
    // ─────────────────────────────────────────────
    public function grafico4(): array {
        $rows = $this->model->pesoPorItem1Turno();
        return $this->formatarDuplaLinha($rows, '06:00', '14:20');
    }

    // ─────────────────────────────────────────────
    // Gráfico 5 — peso por item 2º turno
    // ─────────────────────────────────────────────
    public function grafico5(): array {
        $rows = $this->model->pesoPorItem2Turno();
        return $this->formatarDuplaLinha($rows, '14:20', '23:00');
    }

    // ═════════════════════════════════════════════
    // HELPERS PRIVADOS DE FORMATAÇÃO
    // ═════════════════════════════════════════════

    /** Formata dados de pico (linha simples) preenchendo todos os slots */
    private function formatarPico(array $rows, string $inicio, string $fim): array {
        $slots = $this->gerarSlots($inicio, $fim);

        $mapa = [];
        foreach ($rows as $r) {
            $mapa[$r['slot']] = $r;
        }

        $labels   = [];
        $data     = [];
        $totalKg  = 0.0;
        $totalReg = 0;

        foreach ($slots as $slot) {
            $labels[] = $slot;
            $kg  = isset($mapa[$slot]) ? (float)$mapa[$slot]['total_kg']        : 0.0;
            $reg = isset($mapa[$slot]) ? (int)$mapa[$slot]['total_registros']   : 0;
            $data[]   = $kg;
            $totalKg  += $kg;
            $totalReg += $reg;
        }

        $slotsComDados = count(array_filter($data, fn($v) => $v > 0));

        return [
            'labels'          => $labels,
            'data'            => $data,
            'total_kg'        => round($totalKg, 1),
            'total_registros' => $totalReg,
            'media_kg'        => round($slotsComDados > 0 ? $totalKg / $slotsComDados : 0, 1),
        ];
    }

    /** Formata dados de linha dupla (dobra / lençol) por slot */
    private function formatarDuplaLinha(array $rows, string $inicio, string $fim): array {
        $slots = $this->gerarSlots($inicio, $fim);

        // Normaliza nome do item para chave uniforme
        $normNome = fn($n) => match (mb_strtolower(trim($n))) {
            'lençol', 'lencol' => 'lencol',
            default             => mb_strtolower(trim($n)),
        };

        // slot → item → kg
        $mapa = [];
        foreach ($rows as $r) {
            // Soma (no SQLite, 'Lençol' e 'LENÇOL' podem vir em grupos separados)
            $k = $normNome($r['item_nome']);
            $mapa[$r['slot']][$k] = ($mapa[$r['slot']][$k] ?? 0.0) + (float)$r['total_kg'];
        }

        $labels      = [];
        $dobra       = [];
        $lencol      = [];
        $totalDobra  = 0.0;
        $totalLencol = 0.0;

        foreach ($slots as $slot) {
            $labels[] = $slot;
            $vd = $mapa[$slot]['dobra']  ?? 0.0;
            $vl = $mapa[$slot]['lencol'] ?? 0.0;
            $dobra[]     = round($vd, 2);
            $lencol[]    = round($vl, 2);
            $totalDobra  += $vd;
            $totalLencol += $vl;
        }

        return [
            'labels'       => $labels,
            'dobra'        => $dobra,
            'lencol'       => $lencol,
            'total_dobra'  => round($totalDobra, 1),
            'total_lencol' => round($totalLencol, 1),
        ];
    }

    /** Gera array de slots "HH:MM" de 20 em 20 minutos */
    private function gerarSlots(string $inicio, string $fim): array {
        $slots = [];
        [$hI, $mI] = array_map('intval', explode(':', $inicio));
        [$hF, $mF] = array_map('intval', explode(':', $fim));
        $h = $hI; $m = $mI;
        while ($h < $hF || ($h === $hF && $m <= $mF)) {
            $slots[] = sprintf('%02d:%02d', $h, $m);
            $m += 20;
            if ($m >= 60) { $m = 0; $h++; }
        }
        return $slots;
    }

    // ─────────────────────────────────────────────
    // Gráfico 6 — Peso de Entrada vs Pesado (hoje)
    // ─────────────────────────────────────────────
    public function grafico6(): array {
        $rows = $this->model->entradaVsPesadoPorCliente();

        $labels    = [];
        $entrada   = [];
        $pesado    = [];
        $totalEnt  = 0.0;
        $totalPes  = 0.0;

        foreach ($rows as $r) {
            // Trunca nomes longos para caber no gráfico
            $labels[]  = mb_strlen($r['cliente']) > 18
                ? mb_substr($r['cliente'], 0, 16) . '…'
                : $r['cliente'];
            $entrada[] = (float) $r['entrada_kg'];
            $pesado[]  = (float) $r['pesado_kg'];
            $totalEnt += (float) $r['entrada_kg'];
            $totalPes += (float) $r['pesado_kg'];
        }

        return [
            'labels'       => $labels,
            'entrada'      => $entrada,
            'pesado'       => $pesado,
            'total_entrada'=> round($totalEnt, 1),
            'total_pesado' => round($totalPes, 1),
            'saldo'        => round($totalPes - $totalEnt, 1),
            'rows'         => array_map(fn($r) => [
                'cliente'    => $r['cliente'],
                'entrada_kg' => round((float)$r['entrada_kg'], 2),
                'pesado_kg'  => round((float)$r['pesado_kg'],  2),
                'saldo'      => round((float)$r['pesado_kg'] - (float)$r['entrada_kg'], 2),
            ], $rows),
        ];
    }

}