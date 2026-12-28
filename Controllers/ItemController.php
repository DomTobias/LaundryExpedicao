<?php

require_once __DIR__ . '/../Models/ItemModel.php';

class ItemController {

    private ItemModel $model;

    public function __construct() {
        $this->model = new ItemModel();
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

    // GET /api/item
    public function index(): void {
        $this->json(['success' => true, 'data' => $this->model->getAll()]);
    }

    // GET /api/item/{id}
    public function show(int $id): void {
        $row = $this->model->getById($id);
        if (!$row) $this->json(['success' => false, 'message' => 'Item não encontrado.'], 404);
        $this->json(['success' => true, 'data' => $row]);
    }

    // POST /api/item
    public function store(): void {
        $body = $this->jsonBody();
        $nome = trim($body['nome'] ?? '');

        if (empty($nome)) {
            $this->json(['success' => false, 'message' => 'Nome é obrigatório.'], 422);
        }

        $id = $this->model->insert($nome);
        $this->json(['success' => true, 'message' => 'Item cadastrado.', 'id' => $id], 201);
    }

    // PUT /api/item/{id}
    public function update(int $id): void {
        if (!$this->model->getById($id)) {
            $this->json(['success' => false, 'message' => 'Item não encontrado.'], 404);
        }

        $body = $this->jsonBody();
        $nome = trim($body['nome'] ?? '');

        if (empty($nome)) {
            $this->json(['success' => false, 'message' => 'Nome é obrigatório.'], 422);
        }

        $this->model->update($id, $nome);
        $this->json(['success' => true, 'message' => 'Item atualizado.']);
    }

    // DELETE /api/item/{id}
    public function destroy(int $id): void {
        if (!$this->model->getById($id)) {
            $this->json(['success' => false, 'message' => 'Item não encontrado.'], 404);
        }
        $this->model->delete($id);
        $this->json(['success' => true, 'message' => 'Item excluído.']);
    }
}