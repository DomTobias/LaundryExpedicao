<?php
/**
 * Regras — constantes e validações da expedição, iguais às do LaundryControl
 * (ExpedicaoModel::validarDados). Usadas no PHP local, ao lançar, e de novo antes do envio.
 */
final class DadosInvalidos extends InvalidArgumentException {}

final class Regras
{
    /** Limite do LaundryControl (validarDados). */
    public const PESO_MAX_KG = 50000;

    /** Virada da meia-noite: entre 00:00 e MADRUGADA_ATE, as rotas de ontem com saída
     *  a partir de ONTEM_SAIDA_DESDE que ainda têm cliente pendente aparecem primeiro. */
    public const MADRUGADA_ATE    = '06:00:00';
    public const ONTEM_SAIDA_DESDE = '18:00:00';

    /** Tolerância de relógio do LaundryControl para "no futuro" (10 min). */
    public const FUTURO_TOLERANCIA_SEG = 600;

    /** Diferença de relógio que gera alerta nas configurações. */
    public const RELOGIO_ALERTA_SEG = 300;

    /** Dia da semana ISO: 1 = segunda … 7 = domingo. */
    public static function diaSemana(string $data): int
    {
        return (int) date('N', strtotime($data));
    }

    /** 00:00 local do dia, em UTC, no formato dos horários da fila (sync_queue.next_attempt_at). */
    public static function inicioDoDiaUtc(string $data): string
    {
        return gmdate('Y-m-d H:i:s', strtotime($data . ' 00:00:00')) . '.000';
    }

    public static function madrugada(?int $agora = null): bool
    {
        return date('H:i:s', $agora ?? time()) < self::MADRUGADA_ATE;
    }

    /**
     * Lê o peso como o operador ou a interface mandou: "1234.5", "1234,5" ou "1.234,5".
     * Devolve float com no máximo 2 casas, ou lança DadosInvalidos.
     */
    public static function peso(mixed $v): float
    {
        $s = trim((string) $v);
        if (str_contains($s, ',')) $s = str_replace(['.', ','], ['', '.'], $s);   // pt-BR
        if (!preg_match('/^\d{1,5}(\.\d{1,2})?$/', $s)) {
            throw new DadosInvalidos('Peso inválido.');
        }
        $kg = round((float) $s, 2);
        if (!is_finite($kg) || $kg <= 0) throw new DadosInvalidos('Informe o peso expedido (kg) maior que zero.');
        if ($kg > self::PESO_MAX_KG) throw new DadosInvalidos('Peso acima do limite (50.000 kg).');
        return $kg;
    }

    /**
     * Mesmas verificações de ExpedicaoModel::validarDados para data/hora e peso.
     * (A existência do operador é conferida no central, antes do envio.)
     *
     * @return array{data_hora:string, peso_kg:float}
     */
    public static function validar(string $dataAgenda, string $dataHora, float $pesoKg, ?int $agora = null): array
    {
        $agora ??= time();
        $dt = DateTime::createFromFormat('!Y-m-d H:i:s', $dataHora);
        if (!$dt || $dt->format('Y-m-d H:i:s') !== $dataHora) throw new DadosInvalidos('Data/hora da expedição inválida.');
        $ts = $dt->getTimestamp();
        if ($ts > $agora + self::FUTURO_TOLERANCIA_SEG) {
            throw new DadosInvalidos('A expedição não pode ser registrada no futuro.');
        }
        $min = strtotime($dataAgenda . ' -1 day');
        $max = strtotime($dataAgenda . ' +2 days');
        if ($ts < $min || $ts >= $max) {
            throw new DadosInvalidos('Data/hora fora do dia programado (' . date('d/m/Y', strtotime($dataAgenda)) . ').');
        }
        if (!is_finite($pesoKg) || $pesoKg <= 0) throw new DadosInvalidos('Informe o peso expedido (kg) maior que zero.');
        if ($pesoKg > self::PESO_MAX_KG) throw new DadosInvalidos('Peso acima do limite (50.000 kg).');
        return ['data_hora' => $dt->format('Y-m-d H:i:s'), 'peso_kg' => round($pesoKg, 2)];
    }

    /** Corta em N caracteres (igual a Auditoria::corta do LaundryControl). */
    public static function corta(string $s, int $max): string
    {
        return function_exists('mb_substr') ? mb_substr($s, 0, $max) : (preg_match('/^.{0,' . $max . '}/us', $s, $m) ? $m[0] : substr($s, 0, $max));
    }

    /** Texto gravado em exp_expedicao.registrado_por e exp_auditoria.usuario_nome. */
    public static function registradoPor(string $computador): string
    {
        $nome = trim($computador) !== '' ? trim($computador) : 'sem nome';
        return self::corta('Desktop: ' . $nome, 100);
    }
}
