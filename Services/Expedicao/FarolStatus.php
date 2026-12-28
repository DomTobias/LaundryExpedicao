<?php

// Cópia fiel de LaundryControl/Services/FarolStatus.php (commit 2ca33f4).
// Não altere aqui sem alterar lá: saida_em e limite_em gravados em exp_agenda precisam ser idênticos.

declare(strict_types=1);

/**
 * FarolStatus — regra do Farol da Expedição (função pura, sem banco).
 *
 * Limite = entrega_horario_ate do dia (exp_agenda.limite_em).
 * O horário de saída da rota (route_laundry_time) NÃO é usado como limite.
 *
 *   status            farol     quando
 *   ───────────────── ───────── ─────────────────────────────────────────────
 *   expedido          verde     expedição registrada até o limite (ou sem limite)
 *   expedido_atraso   vermelho  expedição registrada depois do limite
 *   pendente          verde     sem expedição, faltam mais de N min para o limite
 *   proximo           amarelo   sem expedição, faltam N min ou menos
 *   atrasado          vermelho  sem expedição e o limite já passou
 *   sem_horario       neutro    sem expedição e a planilha não informa o limite
 *
 * N = planta.minutos_alerta (configurável por planta).
 * Uma rota NUNCA é dada como concluída pelo horário: só pela expedição registrada.
 */
final class FarolStatus
{
    public const ROTULOS = [
        'expedido'        => 'Expedido no prazo',
        'expedido_atraso' => 'Expedido com atraso',
        'pendente'        => 'No prazo',
        'proximo'         => 'Próximo do limite',
        'atrasado'        => 'Atrasado',
        'sem_horario'     => 'Sem horário limite',
    ];

    public const FAROL = [
        'expedido'        => 'verde',
        'expedido_atraso' => 'vermelho',
        'pendente'        => 'verde',
        'proximo'         => 'amarelo',
        'atrasado'        => 'vermelho',
        'sem_horario'     => 'neutro',
    ];

    /**
     * @param int|null $limite      timestamp do limite (null = sem limite na planilha)
     * @param int|null $expedidoEm  timestamp da expedição válida (null = não expedido)
     * @param int      $agora       timestamp atual
     * @param int      $minutosAlerta janela do amarelo
     * @return array{status:string, farol:string, rotulo:string, minutos:?int}
     *         minutos: > 0 = faltam N min para o limite | < 0 = N min de atraso | null = não se aplica
     */
    public static function calcular(?int $limite, ?int $expedidoEm, int $agora, int $minutosAlerta): array
    {
        $minutosAlerta = max(0, $minutosAlerta);

        if ($expedidoEm !== null) {
            if ($limite === null || $expedidoEm <= $limite) {
                return self::r('expedido', $limite === null ? null : self::min($limite - $expedidoEm));
            }
            return self::r('expedido_atraso', -self::min($expedidoEm - $limite));
        }

        if ($limite === null) {
            return self::r('sem_horario', null);
        }

        $restante = $limite - $agora;
        if ($restante < 0) {
            return self::r('atrasado', -self::min(-$restante));
        }
        if ($restante <= $minutosAlerta * 60) {
            return self::r('proximo', self::min($restante));
        }
        return self::r('pendente', self::min($restante));
    }

    /**
     * Data/hora limite de um dia programado (o dia da planilha é o dia da saída).
     * A janela "vira" para o dia seguinte quando o fim fica antes do início
     * da janela (22:00–02:00) ou antes do horário de saída da rota
     * (saída 22:00, entrega 06:00–10:00).
     */
    public static function limite(string $data, ?string $janelaDe, ?string $janelaAte, ?string $horarioRota): ?string
    {
        if ($janelaAte === null || $janelaAte === '') return null;

        $ate  = self::hms($janelaAte);
        $vira = ($janelaDe !== null && $janelaDe !== '' && strcmp($ate, self::hms($janelaDe)) < 0)
             || ($horarioRota !== null && $horarioRota !== '' && strcmp($ate, self::hms($horarioRota)) < 0);

        $dia = new DateTimeImmutable($data . ' ' . $ate);
        return ($vira ? $dia->modify('+1 day') : $dia)->format('Y-m-d H:i:s');
    }

    /** Data/hora de saída da rota no dia programado. */
    public static function saida(string $data, ?string $horarioRota): ?string
    {
        if ($horarioRota === null || $horarioRota === '') return null;
        return (new DateTimeImmutable($data . ' ' . self::hms($horarioRota)))->format('Y-m-d H:i:s');
    }

    /** Arredonda segundos para minutos inteiros (mínimo 0). */
    private static function min(int $seg): int
    {
        return intdiv(max(0, $seg) + 59, 60);
    }

    private static function hms(string $t): string
    {
        return strlen($t) === 5 ? $t . ':00' : $t;
    }

    private static function r(string $status, ?int $minutos): array
    {
        return [
            'status'  => $status,
            'farol'   => self::FAROL[$status],
            'rotulo'  => self::ROTULOS[$status],
            'minutos' => $minutos,
        ];
    }
}
