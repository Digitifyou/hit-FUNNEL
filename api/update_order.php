<?php
require_once '../admin/auth.php';
checkAuth(); // Allow both admin and client
require_once 'db.php';

header('Content-Type: application/json');

$data = json_decode(file_get_contents('php://input'), true);

if (isset($data['order']) && is_array($data['order'])) {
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

            // Verify ALL question IDs in the order belong to this client
            $placeholders = implode(',', array_fill(0, count($data['order']), '?'));
            $vStmt = $pdo->prepare("SELECT COUNT(*) as cnt FROM questions WHERE id IN ($placeholders) AND client_id = ?");
            $vStmt->execute(array_merge($data['order'], [$clientId]));
            $count = $vStmt->fetch()->cnt;
            
            if ($count != count($data['order'])) {
                echo json_encode(['success' => false, 'error' => 'Permission denied: Ownership mismatch']);
                exit;
            }
        }

        $pdo->beginTransaction();
        $stmt = $pdo->prepare("UPDATE questions SET order_index = ? WHERE id = ?");

        foreach ($data['order'] as $index => $id) {
            $stmt->execute([$index + 1, $id]);
        }

        $pdo->commit();
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'error' => 'Invalid data']);
}
?>