<?php
require_once '../admin/auth.php';
checkAuth();
require_once 'db.php';

header('Content-Type: application/json');

$data = json_decode(file_get_contents('php://input'), true);

if (isset($data['feedbackId'])) {
    try {
        $id = intval($data['feedbackId']);
        
        // Security Check: Ensure the feedback belongs to a lead that belongs to the user
        $stmt = $pdo->prepare("SELECT l.client_id FROM lead_feedback f JOIN leads l ON f.lead_id = l.id WHERE f.id = ?");
        $stmt->execute([$id]);
        $feedback = $stmt->fetch();

        if ($feedback && ($_SESSION['role'] === 'admin' || $feedback->client_id == $_SESSION['client_id'])) {
            $del = $pdo->prepare("DELETE FROM lead_feedback WHERE id = ?");
            $del->execute([$id]);
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Permission denied or feedback not found']);
        }
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'error' => 'Missing feedbackId']);
}
?>
