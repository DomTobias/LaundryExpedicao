<?php

require_once __DIR__ . '/../Models/LimpezaFelpasModel.php';

class LimpezaFelpasController
{
    private LimpezaFelpasModel $model;

    public function __construct()
    {
        $this->model = new LimpezaFelpasModel();
    }

    private function json(mixed $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }

    private function body(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?? [];
    }

    // GET /api/limpeza-felpas          → registros de hoje
    public function index(): void
    {
        $this->json(['success' => true, 'data' => $this->model->getToday()]);
    }

    // GET /api/limpeza-felpas/options  → lista de operadores
    public function options(): void
    {
        $this->json(['success' => true, 'operadores' => $this->model->getOperadores()]);
    }

    // POST /api/limpeza-felpas
    public function store(): void
    {
        $b = $this->body();

        if (empty($b['id_operador']))
            $this->json(['success' => false, 'message' => 'Selecione o operador.'], 422);
        if (empty($b['secadora']))
            $this->json(['success' => false, 'message' => 'Informe a secadora.'], 422);
        if (empty($b['data_hora']))
            $this->json(['success' => false, 'message' => 'Data e hora são obrigatórios.'], 422);

        $id = $this->model->insert([
            'data_hora'   => $b['data_hora'],
            'id_operador' => (int) $b['id_operador'],
            'secadora'    => trim($b['secadora']),
        ]);

        $this->json(['success' => true, 'message' => 'Limpeza registrada.', 'id' => $id], 201);
    }

    // DELETE /api/limpeza-felpas/{id}
    public function destroy(int $id): void
    {
        if (!$this->model->getById($id))
            $this->json(['success' => false, 'message' => 'Não encontrado.'], 404);

        $this->model->delete($id);
        $this->json(['success' => true, 'message' => 'Excluído.']);
    }
}