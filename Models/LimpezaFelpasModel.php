<?php

require_once __DIR__ . '/../Config/database.php';

class LimpezaFelpasModel
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    public function getToday(): array
    {
        $d = Sql::dateFormat($this->db, 'lf.data_hora', '%d/%m/%Y');
        $h = Sql::dateFormat($this->db, 'lf.data_hora', '%H:%i');
        $hoje = Sql::isToday($this->db, 'lf.data_hora');
        $stmt = $this->db->query("
            SELECT
                lf.id,
                {$d} AS data,
                {$h} AS hora,
                lf.secadora,
                o.nome                                 AS operador,
                lf.id_operador
            FROM limpeza_felpas lf
            INNER JOIN operador o ON o.id = lf.id_operador
            WHERE $hoje
            ORDER BY lf.data_hora DESC, lf.id DESC
        ");
        return $stmt->fetchAll();
    }

    public function getById(int $id): array|false
    {
        $stmt = $this->db->prepare("
            SELECT lf.id, lf.data_hora, lf.secadora, lf.id_operador, o.nome AS operador_nome
            FROM limpeza_felpas lf
            INNER JOIN operador o ON o.id = lf.id_operador
            WHERE lf.id = :id
        ");
        $stmt->execute([':id' => $id]);
        return $stmt->fetch();
    }

    public function getOperadores(): array
    {
        return $this->db->query("SELECT id, nome FROM operador ORDER BY nome")->fetchAll();
    }

    public function insert(array $d): int
    {
        $stmt = $this->db->prepare("
            INSERT INTO limpeza_felpas (data_hora, id_operador, secadora)
            VALUES (:data_hora, :id_operador, :secadora)
        ");
        $stmt->execute([
            ':data_hora'  => $d['data_hora'],
            ':id_operador'=> $d['id_operador'],
            ':secadora'   => $d['secadora'],
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function delete(int $id): int
    {
        $stmt = $this->db->prepare("DELETE FROM limpeza_felpas WHERE id = :id");
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount();
    }
}