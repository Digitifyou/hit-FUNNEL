<?php
// ==========================================
// SAAS LEAD SUBMISSION API
// ==========================================

// Capture PHP errors to log file instead of triggering a 500
ini_set('display_errors', 0);
ini_set('log_errors', 1);
set_error_handler(function($errno, $errstr, $errfile, $errline) {
    file_put_contents(__DIR__ . '/mail_log.txt', date('[Y-m-d H:i:s] ') . "PHP ERROR [$errno]: $errstr in $errfile on line $errline\n", FILE_APPEND);
    return true;
});
register_shutdown_function(function() {
    $error = error_get_last();
    if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR])) {
        file_put_contents(__DIR__ . '/mail_log.txt', date('[Y-m-d H:i:s] ') . "FATAL: {$error['message']} in {$error['file']} on line {$error['line']}\n", FILE_APPEND);
        if (!headers_sent()) {
            http_response_code(500);
            echo json_encode(['error' => 'Fatal Server Error', 'details' => $error['message']]);
        }
    }
});

require_once 'db.php';

// Enable CORS for testing
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}
header('Content-Type: application/json');

// Read JSON Input
$data = json_decode(file_get_contents('php://input'), true);

// Validation
if (!$data || !isset($data['email'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid lead payload.']);
    exit;
}

// 1. Get incoming Client ID from the frontend JS
// (Assuming you updated the frontend payload in app.js to send config.clientId)
$client_id = isset($data['clientId']) ? intval($data['clientId']) : 1;
$funnel_id = (isset($funnelData) && is_object($funnelData)) ? $funnelData->id : 0;

// Failsafe: If funnel_id is still 0 but we have a slug, try to resolve it again
if ($funnel_id === 0 && !empty($data['funnelSlug'])) {
    $fStmt = $pdo->prepare("SELECT id FROM funnels WHERE funnel_slug = ? AND client_id = ? LIMIT 1");
    $fStmt->execute([$data['funnelSlug'], $client_id]);
    $fRow = $fStmt->fetch();
    if ($fRow) $funnel_id = $fRow->id;
}

try {
    // 2. Fetch the specific tenant's tracking tokens securely from DB
    $stmt = $pdo->prepare("SELECT meta_pixel_id, meta_capi_token, notification_email, company_name, brand_color FROM clients WHERE id = ?");
    $stmt->execute([$client_id]);
    $clientDetails = $stmt->fetch(PDO::FETCH_ASSOC);

    // If client ID is invalid or deleted, fallback to the first active client to prevent foreign key constraint fails
    if (!$clientDetails) {
        error_log("Invalid client ID ($client_id) received in submit.php. Falling back to first available client.");
        $fallbackStmt = $pdo->query("SELECT id, meta_pixel_id, meta_capi_token, notification_email, company_name, brand_color FROM clients WHERE status = 'active' ORDER BY id ASC LIMIT 1");
        $clientDetails = $fallbackStmt->fetch(PDO::FETCH_ASSOC);
        if ($clientDetails) {
            $client_id = $clientDetails['id'];
        } else {
            throw new Exception("No active clients found in database.");
        }
    }

    $META_PIXEL_ID = $clientDetails['meta_pixel_id'] ?? '';
    $META_ACCESS_TOKEN = $clientDetails['meta_capi_token'] ?? '';
    $NOTIFY_EMAIL = $clientDetails['notification_email'] ?? '';
    $COMPANY_NAME = $clientDetails['company_name'] ?? 'Your Funnel';

    // Assign Intent
    $leadIntent = assignIntent($data);

    // 3. Save Lead to MySQL Database
    $insertStmt = $pdo->prepare("INSERT INTO leads (client_id, funnel_id, name, email, phone, score, tier, intent, answers_json, utm_source, utm_medium, utm_campaign, landing_url, referrer) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

    $insertStmt->execute([
        $client_id,
        $funnel_id,
        $data['fname'] ?? '',
        $data['email'],
        $data['whatsapp'] ?? '',
        intval($data['score'] ?? 0),
        $data['tier'] ?? 'UNKNOWN',
        $leadIntent,
        json_encode($data['answers'] ?? []),
        $data['urlData']['utm_source'] ?? '',
        $data['urlData']['utm_medium'] ?? '',
        $data['urlData']['utm_campaign'] ?? '',
        $data['urlData']['landing_url'] ?? '',
        $data['urlData']['referrer'] ?? ''
    ]);

    // 4. Send Email Notification if configured
    if (!empty($NOTIFY_EMAIL)) {
        $subject = "🔥 New Lead Captured: " . ($data['fname'] ?? 'Someone') . " - " . $COMPANY_NAME;

        $brandColor = $clientDetails['brand_color'] ?? '#2563eb';
        $answers_html = "";
        if (isset($data['answers']) && is_array($data['answers'])) {
            $qStmt = $pdo->prepare("SELECT id, question_text FROM questions WHERE client_id = ?");
            $qStmt->execute([$client_id]);
            $questions = $qStmt->fetchAll(PDO::FETCH_KEY_PAIR);

            foreach ($data['answers'] as $qId => $answer) {
                $dbId = str_replace('q_', '', $qId);
                $questionText = $questions[$dbId] ?? "Question $qId";
                $answers_html .= "
                    <div style='margin-bottom: 20px; padding: 15px; background-color: #f8fafc; border-radius: 12px; border: 1px solid #e2e8f0;'>
                        <p style='margin: 0 0 8px 0; font-size: 12px; font-weight: 800; color: $brandColor; text-transform: uppercase; letter-spacing: 0.05em;'>Question</p>
                        <p style='margin: 0 0 12px 0; font-size: 15px; font-weight: 700; color: #1e293b; line-height: 1.4;'>$questionText</p>
                        <p style='margin: 0; font-size: 14px; color: #475569;'><span style='display: inline-block; padding: 4px 12px; background-color: #fff; border: 1px solid #cbd5e1; border-radius: 8px; font-weight: 600;'>$answer</span></p>
                    </div>";
            }
        }

        $body = "
        <!DOCTYPE html>
        <html>
        <head>
            <style>
                body { font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif; line-height: 1.6; color: #334155; margin: 0; padding: 0; }
                .container { max-width: 600px; margin: 0 auto; padding: 40px 20px; }
                .header { background-color: $brandColor; padding: 40px; border-radius: 24px 24px 0 0; text-align: center; }
                .content { background: #ffffff; padding: 40px; border: 1px solid #e2e8f0; border-top: none; border-radius: 0 0 24px 24px; }
                .badge { display: inline-block; padding: 6px 16px; border-radius: 100px; font-size: 12px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.05em; }
                .badge-success { background-color: #dcfce7; color: #166534; }
                .btn { display: inline-block; padding: 16px 32px; background-color: $brandColor; color: #ffffff !important; text-decoration: none; border-radius: 16px; font-weight: 700; margin-top: 20px; }
            </style>
        </head>
        <body style='background-color: #f1f5f9;'>
            <div class='container'>
                <div class='header'>
                    <h1 style='color: #ffffff; margin: 0; font-size: 24px; font-weight: 800;'>🔥 New High-Intent Lead</h1>
                    <p style='color: rgba(255,255,255,0.8); margin: 10px 0 0 0; font-weight: 500;'>Captured via $COMPANY_NAME</p>
                </div>
                <div class='content'>
                    <h2 style='margin: 0 0 24px 0; font-size: 18px; font-weight: 800; color: #0f172a;'>Lead Identity Information</h2>
                    <table style='width: 100%; border-collapse: collapse; margin-bottom: 30px;'>
                        <tr>
                            <td style='padding: 12px 0; border-bottom: 1px solid #f1f5f9; color: #64748b; font-size: 14px; font-weight: 600;'>Full Name</td>
                            <td style='padding: 12px 0; border-bottom: 1px solid #f1f5f9; color: #0f172a; font-weight: 700; text-align: right;'>" . ($data['fname'] ?? 'Not provided') . "</td>
                        </tr>
                        <tr>
                            <td style='padding: 12px 0; border-bottom: 1px solid #f1f5f9; color: #64748b; font-size: 14px; font-weight: 600;'>Email Address</td>
                            <td style='padding: 12px 0; border-bottom: 1px solid #f1f5f9; color: #0f172a; font-weight: 700; text-align: right;'>" . ($data['email'] ?? 'Not provided') . "</td>
                        </tr>
                        <tr>
                            <td style='padding: 12px 0; border-bottom: 1px solid #f1f5f9; color: #64748b; font-size: 14px; font-weight: 600;'>Phone / WhatsApp</td>
                            <td style='padding: 12px 0; border-bottom: 1px solid #f1f5f9; color: #0f172a; font-weight: 700; text-align: right;'>" . ($data['whatsapp'] ?? 'Not provided') . "</td>
                        </tr>
                        <tr>
                            <td style='padding: 12px 0; border-bottom: 1px solid #f1f5f9; color: #64748b; font-size: 14px; font-weight: 600;'>Qualification Tier</td>
                            <td style='padding: 12px 0; border-bottom: 1px solid #f1f5f9; text-align: right;'><span class='badge badge-success'>" . ($data['tier'] ?? 'UNKNOWN') . "</span></td>
                        </tr>
                        <tr>
                            <td style='padding: 12px 0; color: #64748b; font-size: 14px; font-weight: 600;'>Quiz Score</td>
                            <td style='padding: 12px 0; color: $brandColor; font-weight: 800; text-align: right;'>" . ($data['score'] ?? 0) . " pts</td>
                        </tr>
                    </table>

                    <h2 style='margin: 40px 0 20px 0; font-size: 18px; font-weight: 800; color: #0f172a;'>Quiz Insight Transcript</h2>
                    $answers_html

                    <div style='text-align: center; margin-top: 40px; padding-top: 30px; border-top: 1px solid #e2e8f0;'>
                        <a href='http://" . $_SERVER['HTTP_HOST'] . "/admin/' class='btn'>Access Full CRM Analytics</a>
                        <p style='margin-top: 20px; font-size: 12px; color: #94a3b8;'>This notification was sent automatically by QualifiedFlow. Reach out to your account manager for support.</p>
                    </div>
                </div>
            </div>
        </body>
        </html>";

        $headers = "From: AgencyOS Notifications <noreply@" . $_SERVER['HTTP_HOST'] . ">\r\n";
        $headers .= "Reply-To: " . ($data['email'] ?? 'noreply@agencyos.com') . "\r\n";
        $headers .= "X-Mailer: PHP/" . phpversion();

        require_once 'mailer.php';
        $mailSent = send_smtp_email($NOTIFY_EMAIL, $subject, $body);

        // Debug Log (Development)
        file_put_contents(__DIR__ . '/mail_log.txt', date('[Y-m-d H:i:s] ') . "Mail to $NOTIFY_EMAIL: " . ($mailSent ? "SUCCESS" : "FAILED") . "\n", FILE_APPEND);
    }

    // 5. (Optional) Fire Meta CAPI Event if Token Exists
    if (!empty($META_ACCESS_TOKEN) && !empty($META_PIXEL_ID)) {
        fireMetaCAPIEvent($data, $META_PIXEL_ID, $META_ACCESS_TOKEN);
    }

    // 5. Success
    $lead_id = $pdo->lastInsertId();
    enrollLeadInWhatsAppSequence($pdo, $lead_id, $client_id, $leadIntent);

    echo json_encode([
        'status' => 'success',
        'message' => 'Lead captured in SaaS database.'
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    $errMsg = $e->getMessage();
    file_put_contents(__DIR__ . '/mail_log.txt', date('[Y-m-d H:i:s] ') . "SUBMIT ERROR: $errMsg\n", FILE_APPEND);
    echo json_encode(['error' => 'Server Error', 'details' => $errMsg]);
}

/**
 * Intent Engine Assignment
 */
function assignIntent($data) {
    if ((isset($data['tier']) && $data['tier'] === 'HIGH') || (isset($data['score']) && intval($data['score']) > 20)) {
        return 'HOT';
    }
    if (isset($data['tier']) && $data['tier'] === 'LOW') {
        return 'RESEARCH';
    }
    return 'WARM';
}

/**
 * Automate WhatsApp Nurture Enrollment
 */
function enrollLeadInWhatsAppSequence($pdo, $leadId, $clientId, $intent = 'ALL') {
    try {
        // Find the sequence that matches intent, fallback to ALL
        $stmt = $pdo->prepare("SELECT id FROM wa_sequences WHERE client_id = ? AND is_active = 1 AND (intent_trigger = ? OR intent_trigger = 'ALL') ORDER BY (intent_trigger = ?) DESC LIMIT 1");
        $stmt->execute([$clientId, $intent, $intent]);
        $sequence = $stmt->fetch();

        if ($sequence) {
            // Find the first step of this sequence
            $stepStmt = $pdo->prepare("SELECT id, delay_minutes FROM wa_steps WHERE sequence_id = ? ORDER BY step_order ASC LIMIT 1");
            $stepStmt->execute([$sequence->id]);
            $step = $stepStmt->fetch();

            if ($step) {
                // Add to queue
                $nextRun = date('Y-m-d H:i:s', strtotime("+{$step->delay_minutes} minutes"));
                $ins = $pdo->prepare("INSERT INTO wa_nurture_queue (lead_id, sequence_id, current_step_id, next_run_at) VALUES (?, ?, ?, ?)");
                $ins->execute([$leadId, $sequence->id, $step->id, $nextRun]);
            }
        }
    } catch (Exception $e) {
        error_log("Enrollment failed: " . $e->getMessage());
    }
}


// ==========================================
// UTILITY: META CONVERSIONS API FIRE
// ==========================================
function fireMetaCAPIEvent($data, $pixelId, $accessToken)
{
    $email = strtolower(trim($data['email']));
    $phone = preg_replace('/[^0-9]/', '', $data['whatsapp'] ?? '');
    $fname = strtolower(trim($data['fname'] ?? ''));

    // Hash PII for privacy
    $hashed_email = hash('sha256', $email);
    $hashed_phone = hash('sha256', $phone);
    $hashed_fname = hash('sha256', $fname);

    $urlData = $data['urlData'] ?? [];

    $eventData = [
        "data" => [
            [
                "event_name" => "Lead",
                "event_time" => time(),
                "action_source" => "website",
                "event_source_url" => $urlData['landing_url'] ?? ("https://" . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI']),
                "user_data" => [
                    "em" => [$hashed_email],
                    "ph" => [$hashed_phone],
                    "fn" => [$hashed_fname],
                    "client_ip_address" => $_SERVER['REMOTE_ADDR'] ?? '',
                    "client_user_agent" => $_SERVER['HTTP_USER_AGENT'] ?? '',
                    "fbc" => $urlData['fbc'] ?? '',
                    "fbp" => $urlData['fbp'] ?? ''
                ],
                "custom_data" => [
                    "lead_tier" => $data['tier'] ?? 'UNKNOWN',
                    "quiz_score" => $data['score'] ?? 0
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
    curl_setopt($ch, CURLOPT_TIMEOUT, 5); // Don't block user flow
    $response = curl_exec($ch);
    curl_close($ch);
}
?>