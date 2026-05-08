<?php
require_once '../admin/auth.php';
checkAuth(); // Allow both admin and client
require_once 'db.php';

header('Content-Type: application/json');

$data = json_decode(file_get_contents('php://input'), true);

if (isset($data['id']) && isset($data['question_text']) && isset($data['options_json'])) {
    try {
        // Security Check: If client, verify ownership and permissions
        if ($_SESSION['role'] === 'client') {
            $clientId = $_SESSION['client_id'];
            
            // Check if designer is allowed
            $cStmt = $pdo->prepare("SELECT allow_designer FROM clients WHERE id = ?");
            $cStmt->execute([$clientId]);
            $client = $cStmt->fetch();
            if (!$client || !$client->allow_designer) {
                echo json_encode(['success' => false, 'error' => 'Designer access disabled']);
                exit;
            }

            // Verify question ownership
            $qStmt = $pdo->prepare("SELECT id FROM questions WHERE id = ? AND client_id = ?");
            $qStmt->execute([$data['id'], $clientId]);
            if (!$qStmt->fetch()) {
                echo json_encode(['success' => false, 'error' => 'Permission denied']);
                exit;
            }
        }

        $stmt = $pdo->prepare("UPDATE questions SET question_text = ?, options_json = ?, question_type = ? WHERE id = ?");
        $stmt->execute([
            $data['question_text'],
            json_encode($data['options_json']),
            $data['question_type'] ?? 'choice',
            intval($data['id'])
        ]);

        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'error' => 'Invalid data. Required: id, question_text, options_json']);
}
?>