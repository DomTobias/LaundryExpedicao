<?php

require_once __DIR__ . '/../Config/database.php';

class OperadorModel {

    private PDO $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    public function getAll(): array {
        $df = Sql::dateFormat($this->db, 'data', '%d/%m/%Y %H:%i');
        $stmt = $this->db->query("
            SELECT id, nome, {$df} AS data
            FROM operador ORDER BY nome ASC
        ");
        return $stmt->fetchAll();
    }

    public function getById(int $id): array|false {
        $stmt = $this->db->prepare("SELECT id, nome, data FROM operador WHERE id = :id");
        $stmt->execute([':id' => $id]);
        return $stmt->fetch();
    }

    public function insert(string $nome): int {
        $stmt = $this->db->prepare("INSERT INTO operador (nome) VALUES (:nome)");
        $stmt->execute([':nome' => trim($nome)]);
        return (int) $this->db->lastInsertId();
    }

    public function update(int $id, string $nome): int {
        $stmt = $this->db->prepare("UPDATE operador SET nome = :nome WHERE id = :id");
        $stmt->execute([':nome' => trim($nome), ':id' => $id]);
        return $stmt->rowCount();
    }

    public function delete(int $id): int {
        $stmt = $this->db->prepare("DELETE FROM operador WHERE id = :id");
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount();
    }
}