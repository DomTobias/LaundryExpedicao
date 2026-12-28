<?php
// Models/DashboardModel.php
//
// Consultas do dashboard. As expressões dependentes de banco (data de hoje,
// faixas de 20 min, formatação) vêm de Sql::*, então o mesmo Model funciona
// no SQLite local e no MySQL. Os nomes de colunas retornados são os mesmos
// da versão original — o DashboardController não precisou mudar.

require_once __DIR__ . '/../Config/database.php';

class DashboardModel {

    private PDO $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    // ────────────────────────────────────────────────────
    // GRÁFICO 1 — Total de peso líquido nos últimos 7 dias
    // ────────────────────────────────────────────────────
    public function totalUltimos7Dias(): array {
        $dia     = Sql::date($this->db, 'data');
        $diaFmt  = Sql::dateFormat($this->db, 'dia', '%d/%m');
        $inicio  = Sql::daysAgo($this->db, 6);
        $hoje    = Sql::today($this->db);

        $sql = "
            SELECT
                dia,
                {$diaFmt}                    AS dia_fmt,
                COUNT(id)                    AS total_registros,
                ROUND(SUM(valor_liquido), 1) AS total_kg,
                ROUND(AVG(valor_liquido), 1) AS media_kg
            FROM (
                SELECT id, {$dia} AS dia, valor_liquido
                FROM pesagem
                WHERE {$dia} BETWEEN {$inicio} AND {$hoje}
            ) AS sub
            GROUP BY dia
            ORDER BY dia ASC
        ";

        $rows = $this->db->query($sql)->fetchAll();
        // DAYNAME() do MySQL: calculado no PHP (independente do banco)
        foreach ($rows as &$r) {
            $r['dia_semana_en'] = date('l', strtotime($r['dia']));
        }
        return $rows;
    }

    // ────────────────────────────────────────────────────
    // GRÁFICO 2 — Pico a cada 20 min: 1º Turno (06:00–14:20)
    // ────────────────────────────────────────────────────
    public function picoPor20min1Turno(): array {
        return $this->picoPor20min('06:00:00', '14:20:59');
    }

    // ────────────────────────────────────────────────────
    // GRÁFICO 3 — Pico a cada 20 min: 2º Turno (14:20–23:00)
    // ────────────────────────────────────────────────────
    public function picoPor20min2Turno(): array {
        return $this->picoPor20min('14:20:00', '23:00:59');
    }

    private function picoPor20min(string $de, string $ate): array {
        $slot = Sql::slot20($this->db, 'data');
        $hoje = Sql::isToday($this->db, 'data');
        $time = Sql::time($this->db, 'data');

        $stmt = $this->db->prepare("
            SELECT
                slot,
                COUNT(id)                    AS total_registros,
                ROUND(SUM(valor_liquido), 1) AS total_kg,
                ROUND(AVG(valor_liquido), 1) AS media_kg
            FROM (
                SELECT id, valor_liquido, {$slot} AS slot
                FROM pesagem
                WHERE {$hoje}
                  AND {$time} BETWEEN :de AND :ate
            ) AS sub
            GROUP BY slot
            ORDER BY slot ASC
        ");
        $stmt->execute([':de' => $de, ':ate' => $ate]);
        return $stmt->fetchAll();
    }

    // ────────────────────────────────────────────────────
    // GRÁFICO 4 — Peso por item (Dobra vs Lençol): 1º Turno
    // ────────────────────────────────────────────────────
    public function pesoPorItem1Turno(): array {
        return $this->pesoPorItem('06:00:00', '14:20:59');
    }

    // ────────────────────────────────────────────────────
    // GRÁFICO 5 — Peso por item (Dobra vs Lençol): 2º Turno
    // ────────────────────────────────────────────────────
    public function pesoPorItem2Turno(): array {
        return $this->pesoPorItem('14:20:00', '23:00:59');
    }

    private function pesoPorItem(string $de, string $ate): array {
        $slot = Sql::slot20($this->db, 'p.data');
        $hoje = Sql::isToday($this->db, 'p.data');
        $time = Sql::time($this->db, 'p.data');

        // LOWER() do SQLite só converte ASCII; 'LENÇOL' é comparado também em
        // maiúsculas para manter o comportamento do MySQL (collation case-insensitive).
        $stmt = $this->db->prepare("
            SELECT
                slot,
                item_nome,
                ROUND(SUM(valor_liquido), 2) AS total_kg
            FROM (
                SELECT p.id, p.valor_liquido, i.nome AS item_nome, {$slot} AS slot
                FROM pesagem p
                INNER JOIN item i ON i.id = p.id_item
                WHERE {$hoje}
                  AND {$time} BETWEEN :de AND :ate
                  AND (LOWER(i.nome) IN ('dobra', 'lençol', 'lencol') OR UPPER(i.nome) IN ('LENÇOL', 'LENçOL'))
            ) AS sub
            GROUP BY slot, item_nome
            ORDER BY slot ASC, item_nome ASC
        ");
        $stmt->execute([':de' => $de, ':ate' => $ate]);
        return $stmt->fetchAll();
    }

    // ────────────────────────────────────────────────────
    // GRÁFICO 6 — Peso de Entrada vs Pesado por cliente (hoje)
    // ────────────────────────────────────────────────────
    public function entradaVsPesadoPorCliente(): array {
        $hojeE = Sql::isToday($this->db, 'data_hora');
        $hojeP = Sql::isToday($this->db, 'data');
        $sql = "
            SELECT
                c.nome                              AS cliente,
                COALESCE(e.entrada_kg, 0)           AS entrada_kg,
                COALESCE(ps.pesado_kg, 0)           AS pesado_kg
            FROM cliente c

            LEFT JOIN (
                SELECT id_cliente, ROUND(SUM(peso_kg), 1) AS entrada_kg
                FROM peso_entrada
                WHERE {$hojeE}
                GROUP BY id_cliente
            ) e ON e.id_cliente = c.id

            LEFT JOIN (
                SELECT id_cliente, ROUND(SUM(valor_liquido), 1) AS pesado_kg
                FROM pesagem
                WHERE {$hojeP}
                GROUP BY id_cliente
            ) ps ON ps.id_cliente = c.id

            WHERE e.id_cliente IS NOT NULL OR ps.id_cliente IS NOT NULL
            ORDER BY entrada_kg DESC
        ";
        return $this->db->query($sql)->fetchAll();
    }

}
