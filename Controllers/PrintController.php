<?php
/**
 * PrintController — impressão do comprovante de pesagem.
 *
 * Mudanças na versão desktop:
 *  - o comprovante é montado em PHP (Services/Printer/ReceiptBuilder) a partir das
 *    configurações salvas (impressora, papel, modelo…), sem nome de impressora fixo;
 *  - o serviço de impressão é iniciado e supervisionado pelo aplicativo desktop
 *    (não é mais disparado via wscript/popen);
 *  - o resultado só é "sucesso" quando o spooler do Windows confirma o trabalho.
 */
require_once __DIR__ . '/../Models/PesagemModel.php';
require_once __DIR__ . '/../Services/Printer/PrinterSettings.php';
require_once __DIR__ . '/../Services/Printer/ReceiptBuilder.php';
require_once __DIR__ . '/../Services/Printer/BridgeClient.php';

class PrintController
{
    private function json(mixed $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }

    // ── GET /api/print/health ────────────────────────────────────
    public function health(): void
    {
        $online = BridgeClient::online();
        $this->json(['success' => $online, 'bridge' => $online ? 'online' : 'offline']);
    }

    // ── POST /api/print/pesagem ──────────────────────────────────
    public function pesagem(): void
    {
        $body = json_decode(file_get_contents('php://input'), true) ?? [];
        $id   = isset($body['id']) ? (int) $body['id'] : 0;
        if ($id <= 0) $this->json(['success' => false, 'message' => 'ID inválido.'], 422);

        $row = (new PesagemModel())->getById($id);
        if (!$row) $this->json(['success' => false, 'message' => 'Pesagem não encontrada.'], 404);

        $settings = PrinterSettings::load();
        if ($settings['printer_name'] === '') {
            $this->json(['success' => false, 'code' => 'no_printer',
                         'message' => 'Nenhuma impressora configurada. Acesse Configurações de impressão na tela inicial.'], 409);
        }

        $bytes = (new ReceiptBuilder($settings))->pesagem($row)->escpos();
        try {
            $res = BridgeClient::printRaw($settings['printer_name'], $bytes, "Pesagem #$id");
        } catch (BridgeException $e) {
            AppConfig::log('print.log', "Pesagem #$id: " . $e->getMessage());
            $this->json(['success' => false, 'message' => $e->getMessage()], 502);
        }
        AppConfig::log('print.log', "Pesagem #$id → {$settings['printer_name']}: " . ($res['status'] ?? '?') . ' ' . ($res['message'] ?? ''));
        $this->json($res, ($res['success'] ?? false) ? 200 : 502);
    }
}
