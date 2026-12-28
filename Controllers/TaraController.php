<?php

require_once __DIR__ . '/../Models/TaraModel.php';

class TaraController {

    private TaraModel $model;

    public function __construct() {
        $this->model = new TaraModel();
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

    private function toFloat(mixed $val): float {
        return (float) str_replace(',', '.', (string) $val);
    }

    // GET /api/tara
    public function index(): void {
        $this->json(['success' => true, 'data' => $this->model->getAll()]);
    }

    // GET /api/tara/{id}
    public function show(int $id): void {
        $row = $this->model->getById($id);
        if (!$row) $this->json(['success' => false, 'message' => 'Tara não encontrada.'], 404);
        $this->json(['success' => true, 'data' => $row]);
    }

    // POST /api/tara
    public function store(): void {
        $body  = $this->jsonBody();
        $valor = $this->toFloat($body['valor'] ?? 0);

        if ($valor <= 0) {
            $this->json(['success' => false, 'message' => 'Valor deve ser maior que zero.'], 422);
        }

        $id = $this->model->insert($valor);
        $this->json(['success' => true, 'message' => 'Tara cadastrada.', 'id' => $id], 201);
    }

    // PUT /api/tara/{id}
    public function update(int $id): void {
        if (!$this->model->getById($id)) {
            $this->json(['success' => false, 'message' => 'Tara não encontrada.'], 404);
        }

        $body  = $this->jsonBody();
        $valor = $this->toFloat($body['valor'] ?? 0);

        if ($valor <= 0) {
            $this->json(['success' => false, 'message' => 'Valor deve ser maior que zero.'], 422);
        }

        $this->model->update($id, $valor);
        $this->json(['success' => true, 'message' => 'Tara atualizada.']);
    }

    // DELETE /api/tara/{id}
    public function destroy(int $id): void {
        if (!$this->model->getById($id)) {
            $this->json(['success' => false, 'message' => 'Tara não encontrada.'], 404);
        }
        $this->model->delete($id);
        $this->json(['success' => true, 'message' => 'Tara excluída.']);
    }
}