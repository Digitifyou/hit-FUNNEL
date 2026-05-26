<?php
header('Content-Type: application/json');
require_once 'db.php';
require_once '../admin/auth.php';
checkAuth();

$data = json_decode(file_get_contents('php://input'), true);
$leadId = $data['leadId'] ?? 0;
$isPaused = $data['isPaused'] ? 1 : 0;

if (!$leadId) {
    echo json_encode(['success' => false, 'error' => 'Missing lead ID']);
    exit;
}

try {
    $stmt = $pdo->prepare("UPDATE leads SET is_paused = ? WHERE id = ?");
    $stmt->execute([$isPaused, $leadId]);
    echo json_encode(['success' => true]);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
