<?php

require_once __DIR__ . '/../Models/SecagemModel.php';

class SecagemController {

    private SecagemModel $model;

    public function __construct() { $this->model = new SecagemModel(); }

    private function json(mixed $data, int $status = 200): void {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }

    private function jsonBody(): array {
        return json_decode(file_get_contents('php://input'), true) ?? [];
    }

    private function validate(array $body): ?string {
        if (empty($body['secadora']))    return 'Campo obrigatório: secadora.';
        if (empty($body['id_operador'])) return 'Campo obrigatório: id_operador.';
        if (empty($body['id_processo'])) return 'Campo obrigatório: id_processo.';
        return null;
    }

    // GET /api/secagem
    public function index(): void {
        $this->json(['success' => true, 'data' => $this->model->getAll()]);
    }

    // GET /api/secagem/stats[?from=YYYY-MM-DD&to=YYYY-MM-DD]
    public function stats(): void {
        $stats = $this->model->getStats($_GET['from'] ?? null, $_GET['to'] ?? null);
        $this->json([
            'success' => true,
            'data'    => [
                'total_registros'  => (int) $stats['total_registros'],
                'total_secadoras'  => (int) $stats['total_secadoras'],
                'total_operadores' => (int) $stats['total_operadores'],
            ],
        ]);
    }

    // GET /api/secagem/historico?from=YYYY-MM-DD[&to=YYYY-MM-DD]
    public function historico(): void {
        $from = $_GET['from'] ?? date('Y-m-d');
        $to   = $_GET['to']   ?? null;
        $rows = $this->model->getByDateRange($from, $to);
        $this->json(['success' => true, 'data' => $rows, 'total' => count($rows)]);
    }

    // GET /api/secagem/options
    public function options(): void {
        $this->json([
            'success'   => true,
            'operadores' => $this->model->getOperadores(),
            'processos'  => $this->model->getProcessos(),
        ]);
    }

    // GET /api/secagem/{id}
    public function show(int $id): void {
        $row = $this->model->getById($id);
        if (!$row) $this->json(['success' => false, 'message' => 'Registro não encontrado.'], 404);
        $this->json(['success' => true, 'data' => $row]);
    }

    // POST /api/secagem
    public function store(): void {
        $body = $this->jsonBody();
        $err  = $this->validate($body);
        if ($err) $this->json(['success' => false, 'message' => $err], 422);

        $id = $this->model->insert([
            'secadora'    => trim($body['secadora']),
            'id_operador' => (int) $body['id_operador'],
            'id_processo' => (int) $body['id_processo'],
        ]);
        $this->json(['success' => true, 'message' => 'Secagem registrada.', 'id' => $id], 201);
    }

    // PUT /api/secagem/{id}
    public function update(int $id): void {
        if (!$this->model->getById($id)) $this->json(['success' => false, 'message' => 'Registro não encontrado.'], 404);
        $body = $this->jsonBody();
        $err  = $this->validate($body);
        if ($err) $this->json(['success' => false, 'message' => $err], 422);

        $this->model->update($id, [
            'secadora'    => trim($body['secadora']),
            'id_operador' => (int) $body['id_operador'],
            'id_processo' => (int) $body['id_processo'],
        ]);
        $this->json(['success' => true, 'message' => 'Secagem atualizada.']);
    }

    // DELETE /api/secagem/{id}
    public function destroy(int $id): void {
        if (!$this->model->getById($id)) $this->json(['success' => false, 'message' => 'Registro não encontrado.'], 404);
        $this->model->delete($id);
        $this->json(['success' => true, 'message' => 'Secagem excluída.']);
    }
}