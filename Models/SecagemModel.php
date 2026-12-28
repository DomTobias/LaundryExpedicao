<?php

require_once __DIR__ . '/../Config/database.php';

class SecagemModel {

    private PDO $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    // ─────────────────────────────────────────────
    //  SELECT
    // ─────────────────────────────────────────────

    public function getAll(): array {
        $d = Sql::dateFormat($this->db, 's.data', '%d/%m/%Y');
        $h = Sql::dateFormat($this->db, 's.data', '%H:%i:%s');
        $hoje = Sql::isToday($this->db, 's.data');
        $stmt = $this->db->query("
            SELECT
                s.id,
                {$d} AS data,
                {$h} AS hora,
                s.secadora,
                o.nome AS operador,
                p.nome AS processo
            FROM secagem s
            INNER JOIN operador o ON o.id = s.id_operador
            INNER JOIN processo p ON p.id = s.id_processo
            WHERE $hoje
            ORDER BY s.data DESC, s.id DESC
        ");
        return $stmt->fetchAll();
    }

    public function getById(int $id): array|false {
        $d = Sql::dateFormat($this->db, 's.data', '%d/%m/%Y');
        $h = Sql::dateFormat($this->db, 's.data', '%H:%i:%s');
        $stmt = $this->db->prepare("
            SELECT
                s.id,
                s.secadora,
                s.id_operador,
                s.id_processo,
                o.nome AS operador_nome,
                p.nome AS processo_nome,
                {$d} AS data,
                {$h} AS hora
            FROM secagem s
            INNER JOIN operador o ON o.id = s.id_operador
            INNER JOIN processo p ON p.id = s.id_processo
            WHERE s.id = :id
        ");
        $stmt->execute([':id' => $id]);
        return $stmt->fetch();
    }

    /**
     * Stats: total e contagem por período.
     */
    public function getStats(?string $from = null, ?string $to = null): array {
        $where  = '1=1';
        $params = [];
        if ($from) { $where .= ' AND DATE(s.data) >= :from'; $params[':from'] = $from; }
        if ($to)   { $where .= ' AND DATE(s.data) <= :to';   $params[':to']   = $to;   }

        $stmt = $this->db->prepare("
            SELECT
                COUNT(*)                                          AS total_registros,
                COUNT(DISTINCT s.secadora)                        AS total_secadoras,
                COUNT(DISTINCT s.id_operador)                     AS total_operadores
            FROM secagem s
            WHERE $where
        ");
        $stmt->execute($params);
        return $stmt->fetch();
    }

    public function getByDateRange(string $from, ?string $to = null): array {
        $params = [':from' => $from];
        $where  = 'DATE(s.data) >= :from';
        if ($to) { $where .= ' AND DATE(s.data) <= :to'; $params[':to'] = $to; }
        $d = Sql::dateFormat($this->db, 's.data', '%d/%m/%Y');
        $h = Sql::dateFormat($this->db, 's.data', '%H:%i:%s');

        $stmt = $this->db->prepare("
            SELECT
                s.id,
                {$d} AS data,
                {$h} AS hora,
                s.secadora,
                o.nome AS operador,
                p.nome AS processo
            FROM secagem s
            INNER JOIN operador o ON o.id = s.id_operador
            INNER JOIN processo p ON p.id = s.id_processo
            WHERE $where
            ORDER BY s.data DESC, s.id DESC
        ");
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    // ─────────────────────────────────────────────
    //  INSERT
    // ─────────────────────────────────────────────

    /** $data: ['secadora', 'id_operador', 'id_processo'] */
    public function insert(array $data): int {
        $stmt = $this->db->prepare("
            INSERT INTO secagem (secadora, id_operador, id_processo)
            VALUES (:secadora, :id_operador, :id_processo)
        ");
        $stmt->execute([
            ':secadora'    => $data['secadora'],
            ':id_operador' => $data['id_operador'],
            ':id_processo' => $data['id_processo'],
        ]);
        return (int) $this->db->lastInsertId();
    }

    // ─────────────────────────────────────────────
    //  UPDATE
    // ─────────────────────────────────────────────

    public function update(int $id, array $data): int {
        $stmt = $this->db->prepare("
            UPDATE secagem
            SET secadora    = :secadora,
                id_operador = :id_operador,
                id_processo = :id_processo
            WHERE id = :id
        ");
        $stmt->execute([
            ':secadora'    => $data['secadora'],
            ':id_operador' => $data['id_operador'],
            ':id_processo' => $data['id_processo'],
            ':id'          => $id,
        ]);
        return $stmt->rowCount();
    }

    // ─────────────────────────────────────────────
    //  DELETE
    // ─────────────────────────────────────────────

    public function delete(int $id): int {
        $stmt = $this->db->prepare("DELETE FROM secagem WHERE id = :id");
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount();
    }

    // ─────────────────────────────────────────────
    //  AUXILIARES — listas para os pickers
    // ─────────────────────────────────────────────

    public function getOperadores(): array {
        return $this->db->query("SELECT id, nome FROM operador ORDER BY nome")->fetchAll();
    }

    public function getProcessos(): array {
        return $this->db->query("SELECT id, nome FROM processo ORDER BY nome")->fetchAll();
    }
}