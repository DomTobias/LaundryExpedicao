<?php
/**
 * Sql — fragmentos SQL dependentes do banco (SQLite / MySQL).
 *
 * Os Models montam suas consultas com estes helpers em vez de usar funções
 * exclusivas de um banco (DATE_FORMAT, CURDATE, MINUTE, LPAD…).
 * Todas as datas são armazenadas como 'YYYY-MM-DD HH:MM:SS' (horário local).
 */
final class Sql
{
    public static function driver(PDO $db): string
    {
        return $db->getAttribute(PDO::ATTR_DRIVER_NAME);   // 'sqlite' | 'mysql'
    }

    /**
     * Formata data/hora. $fmt usa a sintaxe do MySQL (%d %m %Y %H %i %s),
     * convertida para strftime no SQLite.
     */
    public static function dateFormat(PDO $db, string $col, string $fmt): string
    {
        if (self::driver($db) === 'mysql') {
            return "DATE_FORMAT($col, " . $db->quote($fmt) . ")";
        }
        $sqliteFmt = strtr($fmt, ['%i' => '%M', '%s' => '%S']);
        return "strftime(" . $db->quote($sqliteFmt) . ", $col)";
    }

    /** Data atual (horário local). */
    public static function today(PDO $db): string
    {
        return self::driver($db) === 'mysql' ? 'CURDATE()' : "date('now','localtime')";
    }

    /** Data de N dias atrás (horário local). */
    public static function daysAgo(PDO $db, int $days): string
    {
        return self::driver($db) === 'mysql'
            ? "(CURDATE() - INTERVAL $days DAY)"
            : "date('now','localtime','-$days days')";
    }

    /** Condição "coluna é de hoje", usando faixa para aproveitar índices. */
    public static function isToday(PDO $db, string $col): string
    {
        if (self::driver($db) === 'mysql') {
            return "($col >= CURDATE() AND $col < CURDATE() + INTERVAL 1 DAY)";
        }
        return "($col >= date('now','localtime') AND $col < date('now','localtime','+1 day'))";
    }

    /** Parte de data (YYYY-MM-DD) de uma coluna datetime. Igual nos dois bancos. */
    public static function date(PDO $db, string $col): string
    {
        return "DATE($col)";
    }

    /** Parte de hora (HH:MM:SS). Igual nos dois bancos. */
    public static function time(PDO $db, string $col): string
    {
        return "TIME($col)";
    }

    /** Faixa de 20 minutos "HH:MM" (00, 20, 40) usada no dashboard. */
    public static function slot20(PDO $db, string $col): string
    {
        if (self::driver($db) === 'mysql') {
            return "CONCAT(DATE_FORMAT($col, '%H'), ':', LPAD(FLOOR(MINUTE($col) / 20) * 20, 2, '0'))";
        }
        return "(strftime('%H', $col) || ':' || printf('%02d', (CAST(strftime('%M', $col) AS INTEGER) / 20) * 20))";
    }

    /** Agora (horário local) no formato de armazenamento. */
    public static function now(PDO $db): string
    {
        return self::driver($db) === 'mysql' ? 'NOW()' : "strftime('%Y-%m-%d %H:%M:%S','now','localtime')";
    }
}

/** Formatação numérica pt-BR feita no PHP (independente do banco). */
final class Fmt
{
    /** 1234.5 → "1.234,50" */
    public static function kg(mixed $v): string
    {
        return number_format((float) $v, 2, ',', '.');
    }
}
