<?php

require_once __DIR__ . '/../Models/OperadorModel.php';

class OperadorController {

    private OperadorModel $model;

    public function __construct() { $this->model = new OperadorModel(); }

    private function json(mixed $data, int $status = 200): void {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }

    private function jsonBody(): array {
        return json_decode(file_get_contents('php://input'), true) ?? [];
    }

    public function index(): void {
        $this->json(['success' => true, 'data' => $this->model->getAll()]);
    }

    public function show(int $id): void {
        $row = $this->model->getById($id);
        if (!$row) $this->json(['success' => false, 'message' => 'Operador não encontrado.'], 404);
        $this->json(['success' => true, 'data' => $row]);
    }

    public function store(): void {
        $nome = trim($this->jsonBody()['nome'] ?? '');
        if (!$nome) $this->json(['success' => false, 'message' => 'Nome é obrigatório.'], 422);
        $id = $this->model->insert($nome);
        $this->json(['success' => true, 'message' => 'Operador cadastrado.', 'id' => $id], 201);
    }

    public function update(int $id): void {
        if (!$this->model->getById($id)) $this->json(['success' => false, 'message' => 'Operador não encontrado.'], 404);
        $nome = trim($this->jsonBody()['nome'] ?? '');
        if (!$nome) $this->json(['success' => false, 'message' => 'Nome é obrigatório.'], 422);
        $this->model->update($id, $nome);
        $this->json(['success' => true, 'message' => 'Operador atualizado.']);
    }

    public function destroy(int $id): void {
        if (!$this->model->getById($id)) $this->json(['success' => false, 'message' => 'Operador não encontrado.'], 404);
        $this->model->delete($id);
        $this->json(['success' => true, 'message' => 'Operador excluído.']);
    }
}