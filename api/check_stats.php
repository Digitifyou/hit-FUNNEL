<?php
require_once 'db.php';
header('Content-Type: text/plain');

$clientId = isset($_GET['client_id']) ? intval($_GET['client_id']) : 0;

echo "Diagnostic: Question Stats Query\n";
echo "===============================\n";
echo "Client ID: $clientId\n\n";

try {
    $sql = "
        SELECT 
            q.question_text as q_text,
            q.id as q_id,
            a.session_key,
            a.event_name,
            a.event_data,
            CONCAT('q_', q.id) as expected_id,
            JSON_UNQUOTE(JSON_EXTRACT(a.event_data, '$.question_id')) as actual_id
        FROM questions q
        LEFT JOIN user_activities a ON CONCAT('q_', q.id) = JSON_UNQUOTE(JSON_EXTRACT(a.event_data, '$.question_id'))
            AND a.event_name = 'question_answered'
        WHERE q.client_id = $clientId OR ($clientId = 0 AND 1=1)
    ";
    
    echo "SQL Query:\n$sql\n\n";

    $stmt = $pdo->query($sql);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo "Results Count: " . count($results) . "\n\n";
    foreach ($results as $row) {
        print_r($row);
        echo "-------------------\n";
    }

    echo "\nAll 'question_answered' activities in user_activities:\n";
    $stmt2 = $pdo->query("SELECT * FROM user_activities WHERE event_name = 'question_answered' LIMIT 10");
    while ($row = $stmt2->fetch(PDO::FETCH_ASSOC)) {
        print_r($row);
        echo "-------------------\n";
    }

} catch (PDOException $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
}
?>
