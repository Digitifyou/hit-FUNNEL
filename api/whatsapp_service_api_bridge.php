<?php
/**
 * WhatsApp Service API Bridge (Proxy)
 * Connects the Frontend JS to the Standalone Node.js Service
 */

require_once 'db.php';
require_once 'whatsapp_service_api.php';
require_once '../admin/auth.php'; // Ensure user is logged in

$client_id = $_GET['client_id'] ?? ($_SESSION['client_id'] ?? 1);
$action = $_GET['action'] ?? 'status';
$waApi = new WhatsAppServiceAPI();

header('Content-Type: application/json');

if ($action === 'status') {
    $result = $waApi->getStatus($client_id);
    echo json_encode($result['data'] ?? $result);
}

if ($action === 'send') {
    $data = json_decode(file_get_contents('php://input'), true);
    if (!$data || !isset($data['number']) || !isset($data['message'])) {
        echo json_encode(['success' => false, 'error' => 'Missing data']);
        exit;
    }
    $result = $waApi->sendMessage($client_id, $data['number'], $data['message']);
    echo json_encode($result);
}

if ($action === 'logout') {
    $result = $waApi->logout($client_id);
    echo json_encode($result);
}
