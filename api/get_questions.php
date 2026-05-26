<?php
// api/get_questions.php
require_once 'db.php';

header('Content-Type: application/json');

if (!isset($_GET['client_id'])) {
    echo json_encode(['success' => false, 'error' => 'client_id is required']);
    exit;
}

$client_id = intval($_GET['client_id']);
$funnel_id = isset($funnelData->id) ? intval($funnelData->id) : 0;

try {
    $questionsRaw = [];

    // 1. Try by funnel_id first
    if ($funnel_id > 0) {
        $stmt = $pdo->prepare("SELECT id, question_text as text, options_json as options, question_type as type FROM questions WHERE funnel_id = ? AND is_deleted = 0 ORDER BY order_index ASC");
        $stmt->execute([$funnel_id]);
        $questionsRaw = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // 2. Fallback: search by client_id (handles questions with funnel_id = NULL)
    if (empty($questionsRaw) && $client_id > 0) {
        $stmt = $pdo->prepare("SELECT id, question_text as text, options_json as options, question_type as type FROM questions WHERE client_id = ? AND is_deleted = 0 ORDER BY order_index ASC");
        $stmt->execute([$client_id]);
        $questionsRaw = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Format for the JS engine
    $formattedQuestions = [];
    foreach ($questionsRaw as $q) {
        $formattedQuestions[] = [
            'id'      => 'q_' . $q['id'],
            'text'    => $q['text'],
            'type'    => $q['type'] ?? 'choice',
            'options' => json_decode($q['options'], true)
        ];
    }

    echo json_encode(['success' => true, 'questions' => $formattedQuestions]);

} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>
