<?php

require_once __DIR__ . '/../Models/PesagemModel.php';

class PesagemController {

    private PesagemModel $model;

    public function __construct() {
        $this->model = new PesagemModel();
    }

    // ─────────────────────────────────────────────
    //  Helpers
    // ─────────────────────────────────────────────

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

    /**
     * Valida os campos obrigatórios do body.
     * Retorna string com mensagem de erro ou null se tudo OK.
     */
    private function validate(array $body): ?string {
        $required = ['valor_bruto', 'valor_liquido', 'id_tara', 'id_cliente', 'id_item'];
        foreach ($required as $field) {
            if (!isset($body[$field]) || $body[$field] === '') {
                return "Campo obrigatório ausente: $field";
            }
        }
        if ($this->toFloat($body['valor_bruto']) <= 0) {
            return 'Peso bruto deve ser maior que zero.';
        }
        if ($this->toFloat($body['valor_liquido']) < 0) {
            return 'Peso líquido não pode ser negativo.';
        }
        return null;
    }

    // ─────────────────────────────────────────────
    //  GET /api/pesagem
    // ─────────────────────────────────────────────

    public function index(): void {
        $rows = $this->model->getAll();
        $this->json(['success' => true, 'data' => $rows]);
    }

    // ─────────────────────────────────────────────
    //  GET /api/pesagem/stats[?from=YYYY-MM-DD&to=YYYY-MM-DD]
    // ─────────────────────────────────────────────

    public function stats(): void {
        $from  = $_GET['from'] ?? null;
        $to    = $_GET['to']   ?? null;
        $stats = $this->model->getStats($from, $to);

        $this->json([
            'success' => true,
            'data'    => [
                'total_kg'        => number_format((float) $stats['total_kg'],        2, ',', '.'),
                'total_registros' => (int) $stats['total_registros'],
                'media_kg'        => number_format((float) $stats['media_kg'],        2, ',', '.'),
            ],
        ]);
    }

    // ─────────────────────────────────────────────
    //  GET /api/pesagem/historico?from=YYYY-MM-DD&to=YYYY-MM-DD
    // ─────────────────────────────────────────────

    public function historico(): void {
        $from = $_GET['from'] ?? null;
        $to   = $_GET['to']   ?? null;  // opcional — se omitido, sem limite superior
        if (!$from) $from = date('Y-m-d');
        $rows = $this->model->getByDateRange($from, $to);
        $this->json(['success' => true, 'data' => $rows, 'total' => count($rows)]);
    }

    // ─────────────────────────────────────────────
    //  GET /api/pesagem/{id}
    // ─────────────────────────────────────────────

    public function show(int $id): void {
        $row = $this->model->getById($id);
        if (!$row) {
            $this->json(['success' => false, 'message' => 'Registro não encontrado.'], 404);
        }
        $this->json(['success' => true, 'data' => $row]);
    }

    // ─────────────────────────────────────────────
    //  GET /api/pesagem/options
    //  Retorna clientes, itens e taras para popular os pickers
    // ─────────────────────────────────────────────

    public function options(): void {
        $this->json([
            'success'  => true,
            'clientes' => $this->model->getClientes(),
            'itens'    => $this->model->getItens(),
            'taras'    => $this->model->getTaras(),
        ]);
    }

    // ─────────────────────────────────────────────
    //  POST /api/pesagem
    // ─────────────────────────────────────────────

    public function store(): void {
        $body = $this->jsonBody();
        $err  = $this->validate($body);
        if ($err) {
            $this->json(['success' => false, 'message' => $err], 422);
        }

        $data = [
            'valor_bruto'   => $this->toFloat($body['valor_bruto']),
            'valor_liquido' => $this->toFloat($body['valor_liquido']),
            'id_tara'       => (int) $body['id_tara'],
            'id_cliente'    => (int) $body['id_cliente'],
            'id_item'       => (int) $body['id_item'],
        ];

        $id = $this->model->insert($data);
        $this->json([
            'success' => true,
            'message' => 'Pesagem registrada com sucesso.',
            'id'      => $id,
        ], 201);
    }

    // ─────────────────────────────────────────────
    //  PUT /api/pesagem/{id}
    // ─────────────────────────────────────────────

    public function update(int $id): void {
        if (!$this->model->getById($id)) {
            $this->json(['success' => false, 'message' => 'Registro não encontrado.'], 404);
        }

        $body = $this->jsonBody();
        $err  = $this->validate($body);
        if ($err) {
            $this->json(['success' => false, 'message' => $err], 422);
        }

        $data = [
            'valor_bruto'   => $this->toFloat($body['valor_bruto']),
            'valor_liquido' => $this->toFloat($body['valor_liquido']),
            'id_tara'       => (int) $body['id_tara'],
            'id_cliente'    => (int) $body['id_cliente'],
            'id_item'       => (int) $body['id_item'],
        ];

        $affected = $this->model->update($id, $data);
        $this->json([
            'success'  => true,
            'message'  => 'Pesagem atualizada com sucesso.',
            'affected' => $affected,
        ]);
    }

    // ─────────────────────────────────────────────
    //  DELETE /api/pesagem/{id}
    // ─────────────────────────────────────────────

    public function destroy(int $id): void {
        if (!$this->model->getById($id)) {
            $this->json(['success' => false, 'message' => 'Registro não encontrado.'], 404);
        }

        $affected = $this->model->delete($id);
        $this->json([
            'success'  => true,
            'message'  => 'Pesagem excluída com sucesso.',
            'affected' => $affected,
        ]);
    }
    
}


