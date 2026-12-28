<?php

require_once __DIR__ . '/../Config/database.php';

class TaraModel {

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
                valor
            FROM tara
            ORDER BY valor ASC
        ");
        return $stmt->fetchAll();
    }

    public function getById(int $id): array|false {
        $stmt = $this->db->prepare("SELECT id, valor, data FROM tara WHERE id = :id");
        $stmt->execute([':id' => $id]);
        return $stmt->fetch();
    }

    // ── INSERT ────────────────────────────────────────────

    public function insert(float $valor): int {
        $stmt = $this->db->prepare("INSERT INTO tara (valor) VALUES (:valor)");
        $stmt->execute([':valor' => $valor]);
        return (int) $this->db->lastInsertId();
    }

    // ── UPDATE ────────────────────────────────────────────

    public function update(int $id, float $valor): int {
        $stmt = $this->db->prepare("UPDATE tara SET valor = :valor WHERE id = :id");
        $stmt->execute([':valor' => $valor, ':id' => $id]);
        return $stmt->rowCount();
    }

    // ── DELETE ────────────────────────────────────────────

    public function delete(int $id): int {
        $stmt = $this->db->prepare("DELETE FROM tara WHERE id = :id");
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount();
    }
}