<?php

require_once __DIR__ . '/../Config/database.php';

class PesagemModel {

    private PDO $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    // ─────────────────────────────────────────────
    //  SELECT
    // ─────────────────────────────────────────────

    /**
     * Lista todos os registros com JOIN em cliente, item e tara.
     */
    public function getAll(): array {
        $d = Sql::dateFormat($this->db, 'p.data', '%d/%m/%Y');
        $h = Sql::dateFormat($this->db, 'p.data', '%H:%i:%s');
        $hoje = Sql::isToday($this->db, 'p.data');
        $stmt = $this->db->query("
            SELECT
                p.id,
                {$d} AS data,
                {$h} AS hora,
                i.nome                           AS item,
                c.nome                           AS cliente,
                p.valor_liquido                  AS kg
            FROM pesagem p
            INNER JOIN cliente c ON c.id = p.id_cliente
            INNER JOIN item    i ON i.id = p.id_item
            INNER JOIN tara    t ON t.id = p.id_tara
            WHERE $hoje
            ORDER BY p.data DESC, p.id DESC
        ");
        return $this->formatKg($stmt->fetchAll());
    }

    /**
     * Busca um registro pelo ID (retorna campos completos para edição).
     */
    public function getById(int $id): array|false {
        $d = Sql::dateFormat($this->db, 'p.data', '%d/%m/%Y');
        $h = Sql::dateFormat($this->db, 'p.data', '%H:%i:%s');
        $stmt = $this->db->prepare("
            SELECT
                p.id,
                p.valor_bruto,
                p.valor_liquido,
                p.id_tara,
                p.id_cliente,
                p.id_item,
                t.valor      AS tara_valor,
                c.nome       AS cliente_nome,
                i.nome       AS item_nome,
                {$d} AS data,
                {$h} AS hora
            FROM pesagem p
            INNER JOIN cliente c ON c.id = p.id_cliente
            INNER JOIN item    i ON i.id = p.id_item
            INNER JOIN tara    t ON t.id = p.id_tara
            WHERE p.id = :id
        ");
        $stmt->execute([':id' => $id]);
        return $stmt->fetch();
    }

    /**
     * Stats (soma, contagem, média) filtradas por período.
     */
    public function getStats(?string $from = null, ?string $to = null): array {
        $where  = '1=1';
        $params = [];

        if ($from) { $where .= ' AND DATE(p.data) >= :from'; $params[':from'] = $from; }
        if ($to)   { $where .= ' AND DATE(p.data) <= :to';   $params[':to']   = $to;   }

        $stmt = $this->db->prepare("
            SELECT
                COALESCE(SUM(p.valor_liquido), 0) AS total_kg,
                COUNT(*)                          AS total_registros,
                COALESCE(AVG(p.valor_liquido), 0) AS media_kg
            FROM pesagem p
            WHERE $where
        ");
        $stmt->execute($params);
        return $stmt->fetch();
    }

    /**
     * Histórico filtrado por intervalo de datas.
     */
    public function getByDateRange(string $from, ?string $to = null): array {
        $params = [':from' => $from];
        $where  = 'DATE(p.data) >= :from';

        if ($to) {
            $where   .= ' AND DATE(p.data) <= :to';
            $params[':to'] = $to;
        }
        $d = Sql::dateFormat($this->db, 'p.data', '%d/%m/%Y');
        $h = Sql::dateFormat($this->db, 'p.data', '%H:%i:%s');

        $stmt = $this->db->prepare("
            SELECT
                p.id,
                {$d} AS data,
                {$h} AS hora,
                i.nome                           AS item,
                c.nome                           AS cliente,
                p.valor_liquido                  AS kg
            FROM pesagem p
            INNER JOIN cliente c ON c.id = p.id_cliente
            INNER JOIN item    i ON i.id = p.id_item
            INNER JOIN tara    t ON t.id = p.id_tara
            WHERE $where
            ORDER BY p.data DESC, p.id DESC
        ");
        $stmt->execute($params);
        return $this->formatKg($stmt->fetchAll());
    }

    /** Peso líquido no formato pt-BR (antes: REPLACE(FORMAT(...)) do MySQL). */
    private function formatKg(array $rows): array {
        foreach ($rows as &$r) $r['kg'] = Fmt::kg($r['kg']);
        return $rows;
    }

    // ─────────────────────────────────────────────
    //  INSERT
    // ─────────────────────────────────────────────

    /**
     * Insere uma nova pesagem.
     * $data: ['valor_bruto', 'valor_liquido', 'id_tara', 'id_cliente', 'id_item']
     */
    public function insert(array $data): int {
        $stmt = $this->db->prepare("
            INSERT INTO pesagem (valor_bruto, valor_liquido, id_tara, id_cliente, id_item)
            VALUES (:valor_bruto, :valor_liquido, :id_tara, :id_cliente, :id_item)
        ");
        $stmt->execute([
            ':valor_bruto'   => $data['valor_bruto'],
            ':valor_liquido' => $data['valor_liquido'],
            ':id_tara'       => $data['id_tara'],
            ':id_cliente'    => $data['id_cliente'],
            ':id_item'       => $data['id_item'],
        ]);
        return (int) $this->db->lastInsertId();
    }

    // ─────────────────────────────────────────────
    //  UPDATE
    // ─────────────────────────────────────────────

    /**
     * Atualiza uma pesagem existente.
     * $data: ['valor_bruto', 'valor_liquido', 'id_tara', 'id_cliente', 'id_item']
     */
    public function update(int $id, array $data): int {
        $stmt = $this->db->prepare("
            UPDATE pesagem
            SET
                valor_bruto   = :valor_bruto,
                valor_liquido = :valor_liquido,
                id_tara       = :id_tara,
                id_cliente    = :id_cliente,
                id_item       = :id_item
            WHERE id = :id
        ");
        $stmt->execute([
            ':valor_bruto'   => $data['valor_bruto'],
            ':valor_liquido' => $data['valor_liquido'],
            ':id_tara'       => $data['id_tara'],
            ':id_cliente'    => $data['id_cliente'],
            ':id_item'       => $data['id_item'],
            ':id'            => $id,
        ]);
        return $stmt->rowCount();
    }

    // ─────────────────────────────────────────────
    //  DELETE
    // ─────────────────────────────────────────────

    public function delete(int $id): int {
        $stmt = $this->db->prepare("DELETE FROM pesagem WHERE id = :id");
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount();
    }

    // ─────────────────────────────────────────────
    //  AUXILIARES — listas para os pickers do form
    // ─────────────────────────────────────────────

    public function getClientes(): array {
        return $this->db->query("SELECT id, nome FROM cliente ORDER BY nome")->fetchAll();
    }

    public function getItens(): array {
        return $this->db->query("SELECT id, nome FROM item ORDER BY nome")->fetchAll();
    }

    public function getTaras(): array {
        return $this->db->query("SELECT id, valor FROM tara ORDER BY valor")->fetchAll();
    }
}