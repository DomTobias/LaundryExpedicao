<?php

require_once __DIR__ . '/../Config/database.php';

class ProcessoModel {

    private PDO $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    public function getAll(): array {
        $df = Sql::dateFormat($this->db, 'data', '%d/%m/%Y %H:%i');
        $stmt = $this->db->query("
            SELECT id, nome, {$df} AS data
            FROM processo 
        ");
        return $stmt->fetchAll();
    }

    public function getById(int $id): array|false {
        $stmt = $this->db->prepare("SELECT id, nome, data FROM processo WHERE id = :id");
        $stmt->execute([':id' => $id]);
        return $stmt->fetch();
    }

    public function insert(string $nome): int {
        $stmt = $this->db->prepare("INSERT INTO processo (nome) VALUES (:nome)");
        $stmt->execute([':nome' => trim($nome)]);
        return (int) $this->db->lastInsertId();
    }

    public function update(int $id, string $nome): int {
        $stmt = $this->db->prepare("UPDATE processo SET nome = :nome WHERE id = :id");
        $stmt->execute([':nome' => trim($nome), ':id' => $id]);
        return $stmt->rowCount();
    }

    public function delete(int $id): int {
        $stmt = $this->db->prepare("DELETE FROM processo WHERE id = :id");
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount();
    }
}