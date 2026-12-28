<?php
// Views/dashboard/dashboard_data.php

require_once __DIR__ . '/../../Config/database.php';
require_once __DIR__ . '/../../Models/DashboardModel.php';
require_once __DIR__ . '/../../Controllers/DashboardController.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

try {
    $ctrl = new DashboardController();

    echo json_encode([
        'status' => 'ok',
        'data'   => [
            'g1' => $ctrl->grafico1(),
            'g2' => $ctrl->grafico2(),
            'g3' => $ctrl->grafico3(),
            'g4' => $ctrl->grafico4(),
            'g5' => $ctrl->grafico5(),
            'g6' => $ctrl->grafico6(),
        ]
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'status'  => 'error',
        'message' => $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
}