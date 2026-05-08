<?php
// ==========================================
// WHATSAPP RESPONSE MONITOR & ROUTING ENGINE
// ==========================================
require_once __DIR__ . '/db.php';

// Capture JSON from Node.js service
$data = json_decode(file_get_contents('php://input'), true);

if (!$data || !isset($data['from']) || !isset($data['body'])) {
    http_response_code(400);
    exit("Invalid payload");
}

$tenantId = intval($data['tenantId']);
$from = $data['from']; // usually e.g. "917305947980@c.us"
$body = strtolower(trim($data['body']));

// Extract clean phone number
$phone = preg_replace('/[^0-9]/', '', explode('@', $from)[0]);

// Find the corresponding lead for this tenant
$stmt = $pdo->prepare("SELECT id, is_paused, intent FROM leads WHERE client_id = ? AND phone = ? ORDER BY id DESC LIMIT 1");
$stmt->execute([$tenantId, $phone]);
$lead = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$lead) {
    // Message from an unknown number. We could create a basic lead or ignore it.
    echo json_encode(['status' => 'ignored', 'reason' => 'unknown lead']);
    exit;
}

$leadId = $lead['id'];

// If human handoff already happened, do not auto-reply or route.
if ($lead['is_paused']) {
    echo json_encode(['status' => 'ignored', 'reason' => 'lead is paused (human handoff)']);
    exit;
}

// === INTENT & ROUTING KEYWORDS ===
$isPricingIntent = preg_match('/\b(price|cost|how much|fee|charges|pricing)\b/i', $body);
$isHandoffIntent = preg_match('/\b(call me|human|support|talk to someone|help|agent)\b/i', $body);

if ($isHandoffIntent) {
    // 1. Human Handoff Layer: Pause automation
    $pdo->prepare("UPDATE leads SET is_paused = 1 WHERE id = ?")->execute([$leadId]);
    
    // You'd typically dispatch an email or Slack alert to the sales team here
    // send_sales_alert($leadId, "Requested human contact: $body");

    echo json_encode(['status' => 'success', 'action' => 'human_handoff']);
    exit;
}

if ($isPricingIntent) {
    // 2. Re-routing Engine: Move to Pricing sequence
    $seqStmt = $pdo->prepare("SELECT id FROM wa_sequences WHERE client_id = ? AND intent_trigger = 'PRICE' AND is_active = 1 LIMIT 1");
    $seqStmt->execute([$tenantId]);
    $priceSeq = $seqStmt->fetch();

    if ($priceSeq) {
        $stepStmt = $pdo->prepare("SELECT id, delay_minutes FROM wa_steps WHERE sequence_id = ? ORDER BY step_order ASC LIMIT 1");
        $stepStmt->execute([$priceSeq['id']]);
        $firstStep = $stepStmt->fetch();
        
        if ($firstStep) {
            // Delete old queue entries to stop previous sequence
            $pdo->prepare("DELETE FROM wa_nurture_queue WHERE lead_id = ?")->execute([$leadId]);
            
            // Enroll in new sequence immediately
            $nextRun = date('Y-m-d H:i:s', strtotime("+{$firstStep['delay_minutes']} minutes"));
            $ins = $pdo->prepare("INSERT INTO wa_nurture_queue (lead_id, sequence_id, current_step_id, next_run_at) VALUES (?, ?, ?, ?)");
            $ins->execute([$leadId, $priceSeq['id'], $firstStep['id'], $nextRun]);
            
            echo json_encode(['status' => 'success', 'action' => 'rerouted_to_pricing']);
            exit;
        }
    }
}

// 3. General Response Monitor
// If no specific branch is triggered, we maintain the current journey but might want to log behavior.
// E.g., updating a `last_action_at` timestamp.
echo json_encode(['status' => 'success', 'action' => 'logged_response']);
?>
