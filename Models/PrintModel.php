<?php

require_once __DIR__ . '/../config/database.php';

class PrintModel {

    private PDO $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    public function getPesagemById(int $id): ?array {

        $sql = "
        SELECT 
            p.id,
            p.data as data_pesagem,
            p.valor_bruto,
            p.valor_liquido,
            c.nome AS cliente,
            i.nome AS item,
            t.valor AS tara
        FROM pesagem p
        JOIN cliente c ON c.id = p.id_cliente
        JOIN item i ON i.id = p.id_item
        JOIN tara t ON t.id = p.id_tara
        WHERE p.id = :id
        LIMIT 1
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute(['id' => $id]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }
}