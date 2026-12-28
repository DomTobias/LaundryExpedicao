<?php
/**
 * PrinterController — tela de configuração de impressão.
 *   GET  /api/printer/printers   impressoras instaladas no Windows (via serviço de impressão)
 *   GET  /api/printer/settings   configurações salvas + modelos disponíveis
 *   POST /api/printer/settings   salva (validado)
 *   POST /api/printer/preview    prévia do comprovante com as configurações enviadas
 *   POST /api/printer/test       imprime página de teste ou comprovante de exemplo
 */
require_once __DIR__ . '/../Config/database.php';
require_once __DIR__ . '/../Services/Printer/PrinterSettings.php';
require_once __DIR__ . '/../Services/Printer/ReceiptBuilder.php';
require_once __DIR__ . '/../Services/Printer/BridgeClient.php';

class PrinterController
{
    private function json(mixed $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }

    private function body(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?? [];
    }

    public function notFound(): void
    {
        $this->json(['success' => false, 'message' => 'Rota não encontrada.'], 404);
    }

    public function printers(): void
    {
        try {
            $res = BridgeClient::printers();
        } catch (BridgeException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage(), 'printers' => []], 502);
        }
        $res['selected'] = PrinterSettings::load()['printer_name'];
        $this->json($res);
    }

    public function getSettings(): void
    {
        $this->json(['success' => true, 'data' => PrinterSettings::load(), 'templates' => PrinterSettings::TEMPLATES]);
    }

    public function saveSettings(): void
    {
        $s = PrinterSettings::save($this->body());
        AppConfig::log('print.log', 'Configurações de impressão salvas (impressora: ' . ($s['printer_name'] ?: '—') . ", modelo: {$s['template']})");
        $this->json(['success' => true, 'message' => 'Configurações salvas.', 'data' => $s]);
    }

    /** Dados de exemplo: última pesagem real, se houver; senão um exemplo identificado como tal. */
    private function sampleData(): array
    {
        $db = Database::getConnection();
        $id = $db->query('SELECT id FROM pesagem ORDER BY id DESC LIMIT 1')->fetchColumn();
        if ($id) {
            require_once __DIR__ . '/../Models/PesagemModel.php';
            $row = (new PesagemModel())->getById((int) $id);
            if ($row) return $row;
        }
        return ['id' => 0, 'data' => date('d/m/Y'), 'hora' => date('H:i:s'),
                'cliente_nome' => 'CLIENTE EXEMPLO', 'item_nome' => 'ITEM EXEMPLO',
                'tara_valor' => 0, 'valor_bruto' => 0, 'valor_liquido' => 0];
    }

    public function preview(): void
    {
        $b = $this->body();
        $s = PrinterSettings::sanitize(array_replace(PrinterSettings::load(), $b['settings'] ?? []));
        $builder = new ReceiptBuilder($s);
        ($b['kind'] ?? 'pesagem') === 'teste'
            ? $builder->teste($s['printer_name'] ?: '(nenhuma)')
            : $builder->pesagem($this->sampleData());
        $this->json(['success' => true, 'columns' => $s['columns'], 'paper_width_mm' => $s['paper_width_mm'],
                     'lines' => $builder->preview()]);
    }

    public function test(): void
    {
        $b = $this->body();
        $s = PrinterSettings::sanitize(array_replace(PrinterSettings::load(), $b['settings'] ?? []));
        if ($s['printer_name'] === '') {
            $this->json(['success' => false, 'message' => 'Selecione uma impressora.'], 422);
        }
        $builder = new ReceiptBuilder($s);
        ($b['kind'] ?? 'teste') === 'pesagem'
            ? $builder->pesagem($this->sampleData())
            : $builder->teste($s['printer_name']);
        try {
            $res = BridgeClient::printRaw($s['printer_name'], $builder->escpos(), 'Teste Laundry Production');
        } catch (BridgeException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 502);
        }
        AppConfig::log('print.log', "Teste → {$s['printer_name']}: " . ($res['status'] ?? '?') . ' ' . ($res['message'] ?? ''));
        $this->json($res, ($res['success'] ?? false) ? 200 : 502);
    }
}
