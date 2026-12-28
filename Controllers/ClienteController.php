<?php

require_once __DIR__ . '/../Models/ClienteModel.php';

class ClienteController {

    private ClienteModel $model;

    public function __construct() {
        $this->model = new ClienteModel();
    }

    private function json(mixed $data, int $status = 200): void {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }

    private function jsonBody(): array {
        return json_decode(file_get_contents('php://input'), true) ?? [];
    }

    // GET /api/cliente
    public function index(): void {
        $this->json(['success' => true, 'data' => $this->model->getAll()]);
    }

    // GET /api/cliente/{id}
    public function show(int $id): void {
        $row = $this->model->getById($id);
        if (!$row) $this->json(['success' => false, 'message' => 'Cliente não encontrado.'], 404);
        $this->json(['success' => true, 'data' => $row]);
    }

    // POST /api/cliente
    public function store(): void {
        $body = $this->jsonBody();
        $nome = trim($body['nome'] ?? '');

        if (empty($nome)) {
            $this->json(['success' => false, 'message' => 'Nome é obrigatório.'], 422);
        }

        $id = $this->model->insert($nome);
        $this->json(['success' => true, 'message' => 'Cliente cadastrado.', 'id' => $id], 201);
    }

    // PUT /api/cliente/{id}
    public function update(int $id): void {
        if (!$this->model->getById($id)) {
            $this->json(['success' => false, 'message' => 'Cliente não encontrado.'], 404);
        }

        $body = $this->jsonBody();
        $nome = trim($body['nome'] ?? '');

        if (empty($nome)) {
            $this->json(['success' => false, 'message' => 'Nome é obrigatório.'], 422);
        }

        $this->model->update($id, $nome);
        $this->json(['success' => true, 'message' => 'Cliente atualizado.']);
    }

    // DELETE /api/cliente/{id}
    public function destroy(int $id): void {
        if (!$this->model->getById($id)) {
            $this->json(['success' => false, 'message' => 'Cliente não encontrado.'], 404);
        }
        $this->model->delete($id);
        $this->json(['success' => true, 'message' => 'Cliente excluído.']);
    }
}