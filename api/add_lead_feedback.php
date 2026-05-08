<?php
// ==========================================
// SAAS ADD LEAD FEEDBACK API
// ==========================================

require_once 'db.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);

if (!isset($data['leadId']) || !isset($data['content'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Missing Lead ID or Content']);
    exit;
}

$leadId = intval($data['leadId']);
$content = trim($data['content']);

if (empty($content)) {
    http_response_code(400);
    echo json_encode(['error' => 'Feedback content cannot be empty']);
    exit;
}

try {
    $stmt = $pdo->prepare("INSERT INTO lead_feedback (lead_id, content) VALUES (?, ?)");
    $stmt->execute([$leadId, $content]);

    echo json_encode(['success' => true]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
