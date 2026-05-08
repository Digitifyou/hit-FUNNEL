<?php
require_once 'db.php';

header('Content-Type: application/json');

$clientId = isset($_GET['client_id']) ? intval($_GET['client_id']) : 0;
$funnelId = isset($_GET['funnel_id']) ? intval($_GET['funnel_id']) : 0;

$whereSession = "WHERE client_id = $clientId AND funnel_id = $funnelId";
$whereActivity = "WHERE session_key IN (SELECT session_key FROM user_sessions WHERE client_id = $clientId AND funnel_id = $funnelId)";

try {
    // 1. Total Unique Sessions (Views)
    $stmt = $pdo->query("SELECT COUNT(DISTINCT session_key) as count FROM user_sessions $whereSession");
    $totalViews = $stmt->fetch()->count;

    // 2. Quiz Starts
    $stmt = $pdo->query("SELECT COUNT(DISTINCT session_key) as count FROM user_activities $whereActivity AND event_name = 'quiz_start'");
    $quizStarts = $stmt->fetch()->count;

    // 3. Question-wise Progress
    $questionsStmt = $pdo->query("
        SELECT 
            q.question_text as q_text,
            q.id as q_id,
            COUNT(DISTINCT a.session_key) as count
        FROM questions q
        LEFT JOIN user_activities a ON CONCAT('q_', q.id) = JSON_UNQUOTE(JSON_EXTRACT(a.event_data, '$.question_id'))
            AND a.event_name = 'question_answered'
            AND a.session_key IN (SELECT session_key FROM user_sessions WHERE funnel_id = $funnelId)
        WHERE q.funnel_id = $funnelId AND q.is_deleted = 0
        GROUP BY q.id
        ORDER BY q.order_index ASC
    ");
    $questionStats = $questionsStmt->fetchAll();

    // 4. Lead Form Views
    $stmt = $pdo->query("SELECT COUNT(DISTINCT session_key) as count FROM user_activities $whereActivity AND event_name = 'lead_form_view'");
    $leadFormViews = $stmt->fetch()->count;

    // 5. Conversions
    $stmt = $pdo->query("SELECT COUNT(DISTINCT session_key) as count FROM user_activities $whereActivity AND event_name = 'lead_submitted'");
    $leadSubmissions = $stmt->fetch()->count;

    // Format Response
    $funnel = [
        ['label' => 'Total Page Views', 'count' => (int)$totalViews],
        ['label' => 'Quiz Started', 'count' => (int)$quizStarts]
    ];

    foreach ($questionStats as $q) {
        $funnel[] = [
            'label' => 'Ans: ' . (strlen($q->q_text) > 25 ? substr($q->q_text, 0, 22) . '...' : $q->q_text),
            'count' => (int)$q->count
        ];
    }

    $funnel[] = ['label' => 'Reached Lead Form', 'count' => (int)$leadFormViews];
    $funnel[] = ['label' => 'Conversions', 'count' => (int)$leadSubmissions];

    echo json_encode(['success' => true, 'funnel' => $funnel]);

} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>
