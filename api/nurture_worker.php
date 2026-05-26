<?php
/**
 * WhatsApp Nurture Worker
 * This script should be run via Cron Job every 5-10 minutes.
 * Command: php wa-nurture-worker.php
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/whatsapp_service_api.php';

// 1. Fetch pending items due for transmission
$stmt = $pdo->prepare("SELECT q.*, l.name, l.phone, l.client_id, s.message_template, s.step_order, c.wa_api_key, c.wa_tenant_id 
                        FROM wa_nurture_queue q
                        JOIN leads l ON q.lead_id = l.id
                        JOIN wa_steps s ON q.current_step_id = s.id
                        JOIN clients c ON q.client_id = c.id
                        WHERE q.status = 'PENDING' AND q.next_run_at <= CURRENT_TIMESTAMP AND l.is_paused = 0
                        LIMIT 10");
$stmt->execute();
$queue = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($queue as $item) {
    echo "Processing Lead: {$item['name']} (Queue ID: {$item['id']})\n";

    // 2. Prepare Message
    $message = str_replace('{{name}}', $item['name'], $item['message_template']);
    // You can add more placeholders here like {{score}}, {{tier}}, etc.

    // 3. Send via Standalone API
    if (empty($item['wa_api_key']) || empty($item['wa_tenant_id'])) {
        echo " - FAILED: Missing API Key or Tenant ID for Client {$item['client_id']}\n";
        continue;
    }
    
    $waApi = new WhatsAppServiceAPI($item['wa_api_key']);
    $result = $waApi->sendMessage($item['wa_tenant_id'], $item['phone'], $message);

    if ($result['success']) {
        echo " - Message sent successfully.\n";
        
        // 4. Find Next Step
        $nextStmt = $pdo->prepare("SELECT id, delay_minutes FROM wa_steps 
                                    WHERE sequence_id = ? AND step_order > ? 
                                    ORDER BY step_order ASC LIMIT 1");
        $nextStmt->execute([$item['sequence_id'], $item['step_order']]);
        $nextStep = $nextStmt->fetch();

        if ($nextStep) {
            // Schedule next step
            $nextRun = date('Y-m-d H:i:s', strtotime("+{$nextStep['delay_minutes']} minutes"));
            $upd = $pdo->prepare("UPDATE wa_nurture_queue SET current_step_id = ?, next_run_at = ? WHERE id = ?");
            $upd->execute([$nextStep['id'], $nextRun, $item['id']]);
            echo " - Scheduled next step (#{$nextStep['id']}) for {$nextRun}.\n";
        } else {
            // Task completed
            $upd = $pdo->prepare("UPDATE wa_nurture_queue SET status = 'COMPLETED' WHERE id = ?");
            $upd->execute([$item['id']]);
            echo " - Sequence fully completed.\n";
        }
    } else {
        echo " - FAILED to send: " . $result['error'] . "\n";
        // Optionally implement a retry logic here
    }
}

echo "Worker cycle finished at " . date('H:i:s') . "\n";
