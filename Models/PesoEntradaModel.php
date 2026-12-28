<?php

require_once __DIR__ . '/../Config/database.php';

class PesoEntradaModel
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    // ── SELECT ────────────────────────────────────────────────────

    public function getAll(): array
    {
        $d = Sql::dateFormat($this->db, 'pe.data_hora', '%d/%m/%Y');
        $h = Sql::dateFormat($this->db, 'pe.data_hora', '%H:%i');
        $stmt = $this->db->query("
            SELECT
                pe.id,
                {$d} AS data,
                {$h} AS hora,
                c.nome                                AS cliente,
                pe.peso_kg,
                pe.observacao
            FROM peso_entrada pe
            INNER JOIN cliente c ON c.id = pe.id_cliente
            ORDER BY pe.data_hora DESC, pe.id DESC
        ");
        return $stmt->fetchAll();
    }

    public function getById(int $id): array|false
    {
        $stmt = $this->db->prepare("
            SELECT pe.id, pe.data_hora, pe.id_cliente,
                   pe.peso_kg, pe.observacao, c.nome AS cliente_nome
            FROM peso_entrada pe
            INNER JOIN cliente c ON c.id = pe.id_cliente
            WHERE pe.id = :id
        ");
        $stmt->execute([':id' => $id]);
        return $stmt->fetch();
    }

    public function getByDateRange(string $from, ?string $to = null): array
    {
        $where  = 'DATE(pe.data_hora) >= :from';
        $params = [':from' => $from];
        if ($to) { $where .= ' AND DATE(pe.data_hora) <= :to'; $params[':to'] = $to; }
        $d = Sql::dateFormat($this->db, 'pe.data_hora', '%d/%m/%Y');
        $h = Sql::dateFormat($this->db, 'pe.data_hora', '%H:%i');

        $stmt = $this->db->prepare("
            SELECT
                pe.id,
                {$d} AS data,
                {$h} AS hora,
                c.nome                                AS cliente,
                pe.peso_kg, pe.observacao
            FROM peso_entrada pe
            INNER JOIN cliente c ON c.id = pe.id_cliente
            WHERE {$where}
            ORDER BY pe.data_hora DESC, pe.id DESC
        ");
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function getClientes(): array
    {
        return $this->db->query(
            "SELECT id, nome FROM cliente ORDER BY nome"
        )->fetchAll();
    }

    // ── INSERT ────────────────────────────────────────────────────

    public function insert(array $d): int
    {
        $stmt = $this->db->prepare("
            INSERT INTO peso_entrada (data_hora, id_cliente, peso_kg, observacao)
            VALUES (:data_hora, :id_cliente, :peso_kg, :observacao)
        ");
        $stmt->execute([
            ':data_hora'  => $d['data_hora'],
            ':id_cliente' => $d['id_cliente'],
            ':peso_kg'    => $d['peso_kg'],
            ':observacao' => $d['observacao'] ?? null,
        ]);
        return (int) $this->db->lastInsertId();
    }

    // ── UPDATE ────────────────────────────────────────────────────

    public function update(int $id, array $d): int
    {
        $stmt = $this->db->prepare("
            UPDATE peso_entrada
               SET data_hora  = :data_hora,
                   id_cliente = :id_cliente,
                   peso_kg    = :peso_kg,
                   observacao = :observacao
             WHERE id = :id
        ");
        $stmt->execute([
            ':data_hora'  => $d['data_hora'],
            ':id_cliente' => $d['id_cliente'],
            ':peso_kg'    => $d['peso_kg'],
            ':observacao' => $d['observacao'] ?? null,
            ':id'         => $id,
        ]);
        return $stmt->rowCount();
    }

    // ── DELETE ────────────────────────────────────────────────────

    public function delete(int $id): int
    {
        $stmt = $this->db->prepare("DELETE FROM peso_entrada WHERE id = :id");
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount();
    }
}
