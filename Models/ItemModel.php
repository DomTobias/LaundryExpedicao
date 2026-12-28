<?php

require_once __DIR__ . '/../Config/database.php';

class ItemModel {

    private PDO $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    // ── SELECT ────────────────────────────────────────────

    public function getAll(): array {
        $df = Sql::dateFormat($this->db, 'data', '%d/%m/%Y %H:%i');
        $stmt = $this->db->query("
            SELECT
                id,
                {$df} AS data,
                nome
            FROM item
            ORDER BY nome ASC
        ");
        return $stmt->fetchAll();
    }

    public function getById(int $id): array|false {
        $stmt = $this->db->prepare("SELECT id, nome, data FROM item WHERE id = :id");
        $stmt->execute([':id' => $id]);
        return $stmt->fetch();
    }

    // ── INSERT ────────────────────────────────────────────

    public function insert(string $nome): int {
        $stmt = $this->db->prepare("INSERT INTO item (nome) VALUES (:nome)");
        $stmt->execute([':nome' => trim($nome)]);
        return (int) $this->db->lastInsertId();
    }

    // ── UPDATE ────────────────────────────────────────────

    public function update(int $id, string $nome): int {
        $stmt = $this->db->prepare("UPDATE item SET nome = :nome WHERE id = :id");
        $stmt->execute([':nome' => trim($nome), ':id' => $id]);
        return $stmt->rowCount();
    }

    // ── DELETE ────────────────────────────────────────────

    public function delete(int $id): int {
        $stmt = $this->db->prepare("DELETE FROM item WHERE id = :id");
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount();
    }
}