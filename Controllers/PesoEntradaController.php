<?php

require_once __DIR__ . '/../Models/PesoEntradaModel.php';

class PesoEntradaController
{
    private PesoEntradaModel $model;

    public function __construct()
    {
        $this->model = new PesoEntradaModel();
    }

    // ── helpers ──────────────────────────────────────────────────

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

    private function validate(array $b): ?string
    {
        if (empty($b['id_cliente']))                   return 'Selecione um cliente.';
        if (empty($b['peso_kg']) || (float)$b['peso_kg'] <= 0) return 'Peso deve ser maior que zero.';
        if (empty($b['data_hora']))                    return 'Data e hora são obrigatórios.';
        return null;
    }

    // ── GET /api/peso-entrada  (lista ou filtra por from/to) ─────

    public function index(): void
    {
        $from = $_GET['from'] ?? null;
        $to   = $_GET['to']   ?? null;
        $rows = $from ? $this->model->getByDateRange($from, $to) : $this->model->getAll();
        $this->json(['success' => true, 'data' => $rows, 'total' => count($rows)]);
    }

    // ── GET /api/peso-entrada/{id} ───────────────────────────────

    public function show(int $id): void
    {
        $row = $this->model->getById($id);
        if (!$row) $this->json(['success' => false, 'message' => 'Não encontrado.'], 404);
        $this->json(['success' => true, 'data' => $row]);
    }

    // ── GET /api/peso-entrada/options ────────────────────────────

    public function options(): void
    {
        $this->json(['success' => true, 'clientes' => $this->model->getClientes()]);
    }

    // ── POST /api/peso-entrada ───────────────────────────────────

    public function store(): void
    {
        $b   = $this->body();
        $err = $this->validate($b);
        if ($err) $this->json(['success' => false, 'message' => $err], 422);

        $id = $this->model->insert([
            'data_hora'  => $b['data_hora'],
            'id_cliente' => (int) $b['id_cliente'],
            'peso_kg'    => (float) $b['peso_kg'],
            'observacao' => $b['observacao'] ?? null,
        ]);
        $this->json(['success' => true, 'message' => 'Peso de entrada registrado.', 'id' => $id], 201);
    }

    // ── PUT /api/peso-entrada/{id} ───────────────────────────────

    public function update(int $id): void
    {
        if (!$this->model->getById($id))
            $this->json(['success' => false, 'message' => 'Não encontrado.'], 404);
        $b   = $this->body();
        $err = $this->validate($b);
        if ($err) $this->json(['success' => false, 'message' => $err], 422);
        $this->model->update($id, [
            'data_hora'  => $b['data_hora'],
            'id_cliente' => (int) $b['id_cliente'],
            'peso_kg'    => (float) $b['peso_kg'],
            'observacao' => $b['observacao'] ?? null,
        ]);
        $this->json(['success' => true, 'message' => 'Atualizado.']);
    }

    // ── DELETE /api/peso-entrada/{id} ────────────────────────────

    public function destroy(int $id): void
    {
        if (!$this->model->getById($id))
            $this->json(['success' => false, 'message' => 'Não encontrado.'], 404);
        $this->model->delete($id);
        $this->json(['success' => true, 'message' => 'Excluído.']);
    }
}
