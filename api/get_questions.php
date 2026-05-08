<?php
// api/get_questions.php
require_once 'db.php';

header('Content-Type: application/json');

// Ensure client_id is passed
if (!isset($_GET['client_id'])) {
    echo json_encode(['success' => false, 'error' => 'client_id is required']);
    exit;
}

$client_id = intval($_GET['client_id']);

try {
    // Fetch active questions for this specific funnel, ordered correctly
    $funnel_id = $funnelData->id;
    $stmt = $pdo->prepare("SELECT id, question_text as text, options_json as options, question_type as type FROM questions WHERE funnel_id = ? AND is_deleted = 0 ORDER BY order_index ASC");
    $stmt->execute([$funnel_id]);
    $questionsRaw = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Format for the JS Engine
    $formattedQuestions = [];
    foreach ($questionsRaw as $q) {
        $formattedQuestions[] = [
            'id' => 'q_' . $q['id'],
            'text' => $q['text'],
            'type' => $q['type'] ?? 'choice',
            'options' => json_decode($q['options'], true) // Decode JSON string from DB back to Array
        ];
    }

    echo json_encode([
        'success' => true,
        'questions' => $formattedQuestions
    ]);

} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>