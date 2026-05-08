<?php
require_once 'db.php';

// CORS & JSON Headers
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}
header('Content-Type: application/json');

// Get raw POST data
$rawData = file_get_contents('php://input');
$data = json_decode($rawData, true);

if (!$data) {
    file_put_contents('track_log.txt', date('[Y-m-d H:i:s] ') . "INVALID JSON: " . $rawData . "\n", FILE_APPEND);
    echo json_encode(['success' => false, 'message' => 'Invalid JSON']);
    exit;
}

// DEBUG: Log incoming request
file_put_contents('track_log.txt', date('[Y-m-d H:i:s] ') . "TRACK: " . $data['eventName'] . " | Session: " . ($data['sessionKey'] ?? 'N/A') . " | Client: " . ($data['clientId'] ?? 'N/A') . "\n", FILE_APPEND);

$sessionKey = $data['sessionKey'] ?? null;
$eventName = $data['eventName'] ?? null;
$eventData = $data['eventData'] ?? [];
$clientId = $data['clientId'] ?? null;

if (!$sessionKey || !$eventName) {
    echo json_encode(['success' => false, 'message' => 'Missing required fields']);
    exit;
}

try {
    // 1. Ensure session exists or create it
    if ($eventName === 'page_view') {
        $stmt = $pdo->prepare("INSERT INTO user_sessions 
            (session_key, client_id, funnel_id, ip_address, user_agent, referrer, utm_source, utm_medium, utm_campaign) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE funnel_id = VALUES(funnel_id)");
        
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
        $ref = $eventData['referrer'] ?? '';
        $utm_s = $eventData['utm_source'] ?? '';
        $utm_m = $eventData['utm_medium'] ?? '';
        $utm_c = $eventData['utm_campaign'] ?? '';
        $funnel_id = $funnelData->id ?? 0;

        $stmt->execute([$sessionKey, $clientId, $funnel_id, $ip, $ua, $ref, $utm_s, $utm_m, $utm_c]);
    }

    // 2. Log the activity
    $stmt = $pdo->prepare("INSERT INTO user_activities (session_key, event_name, event_data) VALUES (?, ?, ?)");
    $stmt->execute([$sessionKey, $eventName, json_encode($eventData)]);

    echo json_encode(['success' => true]);

} catch (PDOException $e) {
    file_put_contents('track_log.txt', date('[Y-m-d H:i:s] ') . "DB ERROR: " . $e->getMessage() . "\n", FILE_APPEND);
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
}
?>
