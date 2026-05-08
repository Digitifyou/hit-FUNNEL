<?php
// ==========================================
// SAAS LEAD STATUS UPDATE & CAPI API
// ==========================================

require_once 'db.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);

if (!isset($data['leadId']) || !isset($data['status'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Missing ID or Status']);
    exit;
}

$leadId = intval($data['leadId']);
$newStatus = trim($data['status']);

try {
    // 1. Fetch Lead & Client Details for CAPI
    $stmt = $pdo->prepare("
        SELECT l.*, c.meta_pixel_id, c.meta_capi_token 
        FROM leads l 
        JOIN clients c ON l.client_id = c.id 
        WHERE l.id = ?
    ");
    $stmt->execute([$leadId]);
    $lead = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$lead) {
        http_response_code(404);
        echo json_encode(['error' => 'Lead not found']);
        exit;
    }

    // 2. Update Status in Database
    $updateStmt = $pdo->prepare("UPDATE leads SET status = ? WHERE id = ?");
    $updateStmt->execute([$newStatus, $leadId]);

    // 3. Fire Meta CAPI Event if Token Exists & Status is "Qualified" or "Sale"
    if (!empty($lead['meta_capi_token']) && !empty($lead['meta_pixel_id'])) {
        $eventName = null;
        if ($newStatus === 'Qualified') $eventName = 'Contact';
        if ($newStatus === 'Sale') $eventName = 'Purchase';
        
        if ($eventName) {
            fireMetaCAPIStatusEvent($lead, $eventName);
        }
    }

    echo json_encode(['success' => true, 'newStatus' => $newStatus]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}

// ==========================================
// UTILITY: META CONVERSIONS API FIRE (Post-Lead)
// ==========================================
function fireMetaCAPIStatusEvent($lead, $eventName)
{
    $pixelId = $lead['meta_pixel_id'];
    $accessToken = $lead['meta_capi_token'];

    $email = strtolower(trim($lead['email']));
    $phone = preg_replace('/[^0-9]/', '', $lead['phone'] ?? '');
    $fname = strtolower(trim($lead['name'] ?? ''));

    $hashed_email = hash('sha256', $email);
    $hashed_phone = hash('sha256', $phone);
    $hashed_fname = hash('sha256', $fname);

    $eventData = [
        "data" => [
            [
                "event_name" => $eventName,
                "event_time" => time(),
                "action_source" => "physical_store", // Offline event or manual CRM update
                "user_data" => [
                    "em" => [$hashed_email],
                    "ph" => [$hashed_phone],
                    "fn" => [$hashed_fname],
                ],
                "custom_data" => [
                    "lead_id" => $lead['id'],
                    "source" => "AgencyOS CRM"
                ]
            ]
        ]
    ];

    $apiUrl = "https://graph.facebook.com/v19.0/{$pixelId}/events?access_token={$accessToken}";

    $ch = curl_init($apiUrl);
    curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type: application/json'));
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($eventData));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 5);
    curl_exec($ch);
    curl_close($ch);
}
