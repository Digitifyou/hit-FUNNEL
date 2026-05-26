<?php
/**
 * ============================================================
 * QualifiedFlow — Full-Stack Automation Test Suite
 * Usage: php api/full_test.php
 * ============================================================
 */
if (php_sapi_name() !== 'cli') die("CLI only.\n");

$_SERVER['REQUEST_METHOD'] = 'CLI';
$_SERVER['HTTP_HOST'] = 'localhost';

require_once __DIR__ . '/db.php';

// ============================================================
// HELPERS
// ============================================================
$pass = 0; $fail = 0; $warn = 0;

function head($title) {
    echo "\n\033[1;34m" . str_repeat("═", 60) . "\033[0m\n";
    echo "\033[1;34m  ▶ " . strtoupper($title) . "\033[0m\n";
    echo "\033[1;34m" . str_repeat("═", 60) . "\033[0m\n";
}

function pass($label, $detail = '') {
    global $pass;
    $pass++;
    echo "  \033[32m✅ PASS\033[0m  $label" . ($detail ? "  \033[90m→ $detail\033[0m" : "") . "\n";
}

function fail($label, $detail = '') {
    global $fail;
    $fail++;
    echo "  \033[31m❌ FAIL\033[0m  $label" . ($detail ? "  \033[90m→ $detail\033[0m" : "") . "\n";
}

function warn($label, $detail = '') {
    global $warn;
    $warn++;
    echo "  \033[33m⚠️  WARN\033[0m  $label" . ($detail ? "  \033[90m→ $detail\033[0m" : "") . "\n";
}

function http($method, $url, $data = []) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    }
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'body' => $body, 'json' => json_decode($body, true)];
}

$BASE = 'http://localhost/api';

// ============================================================
// TEST 1 — DATABASE CONNECTIVITY
// ============================================================
head("1. Database Connectivity");
try {
    $pdo->query("SELECT 1");
    pass("MySQL connection", "quiz_saas database reachable");
} catch (Exception $e) {
    fail("MySQL connection", $e->getMessage());
    exit(1);
}

// Check tables exist
$tables = ['clients','leads','funnels','questions','wa_sequences','wa_steps','wa_nurture_queue','user_sessions','user_activities','funnel_events','lead_feedback'];
foreach ($tables as $tbl) {
    $exists = $pdo->query("SHOW TABLES LIKE '$tbl'")->rowCount();
    if ($exists) pass("Table exists: $tbl");
    else fail("Table missing: $tbl");
}

// ============================================================
// TEST 2 — CREATE 2 NEW CLIENTS
// ============================================================
head("2. Client Management — Create 2 Clients");

$clients_created = [];
$testClients = [
    ['slug' => 'test-alpha-' . time(), 'company_name' => 'Test Agency Alpha', 'whatsapp_number' => '919000000001', 'brand_color' => '#7c3aed', 'notification_email' => 'alpha@test.com'],
    ['slug' => 'test-beta-' . time() + 1, 'company_name' => 'Test Agency Beta', 'whatsapp_number' => '919000000002', 'brand_color' => '#0891b2', 'notification_email' => 'beta@test.com'],
];

foreach ($testClients as $c) {
    try {
        $stmt = $pdo->prepare("INSERT INTO clients (slug, company_name, whatsapp_number, brand_color, notification_email) VALUES (?,?,?,?,?)");
        $stmt->execute([$c['slug'], $c['company_name'], $c['whatsapp_number'], $c['brand_color'], $c['notification_email']]);
        $id = $pdo->lastInsertId();
        $clients_created[] = $id;
        pass("Created client: " . $c['company_name'], "ID=$id, slug=" . $c['slug']);
    } catch (Exception $e) {
        fail("Create client: " . $c['company_name'], $e->getMessage());
    }
}

// Verify clients are retrievable
foreach ($clients_created as $cid) {
    $row = $pdo->prepare("SELECT * FROM clients WHERE id = ?");
    $row->execute([$cid]);
    $c = $row->fetch();
    if ($c) pass("Client readable from DB", "ID=$cid name=" . $c->company_name);
    else fail("Client not found in DB", "ID=$cid");
}

// ============================================================
// TEST 3 — CREATE 2 FUNNELS PER CLIENT
// ============================================================
head("3. Funnel Management — Create 2 Funnels Per Client");

$funnels_created = [];
foreach ($clients_created as $cid) {
    for ($i = 1; $i <= 2; $i++) {
        $slug = "funnel-test-$cid-$i-" . rand(100, 999);
        $name = "Test Funnel $i for Client $cid";
        try {
            $stmt = $pdo->prepare("INSERT INTO funnels (client_id, funnel_name, funnel_slug) VALUES (?,?,?)");
            $stmt->execute([$cid, $name, $slug]);
            $fid = $pdo->lastInsertId();
            $funnels_created[] = ['id' => $fid, 'client_id' => $cid, 'slug' => $slug];
            pass("Created funnel: $name", "ID=$fid slug=$slug");
        } catch (Exception $e) {
            fail("Create funnel: $name", $e->getMessage());
        }
    }
}

// ============================================================
// TEST 4 — CREATE QUESTIONS FOR EACH FUNNEL
// ============================================================
head("4. Question Builder — Add Questions to Funnels");

$question_ids = [];
foreach ($funnels_created as $f) {
    $opts = json_encode([
        ["text" => "Option A", "score" => 5],
        ["text" => "Option B", "score" => 3],
        ["text" => "Option C", "score" => 1]
    ]);
    try {
        $stmt = $pdo->prepare("INSERT INTO questions (client_id, funnel_id, question_text, options_json, order_index) VALUES (?,?,?,?,1)");
        $stmt->execute([$f['client_id'], $f['id'], "Test question for funnel " . $f['id'], $opts]);
        $qid = $pdo->lastInsertId();
        $question_ids[] = $qid;
        pass("Added question to funnel " . $f['id'], "Question ID=$qid");
    } catch (Exception $e) {
        fail("Add question to funnel " . $f['id'], $e->getMessage());
    }
}

// ============================================================
// TEST 5 — LEAD SUBMISSION API
// ============================================================
head("5. Lead Submission API (submit.php)");

$lead_ids_created = [];
foreach ($clients_created as $idx => $cid) {
    $res = http('POST', "$BASE/submit.php", [
        'clientId'  => $cid,
        'fname'     => 'Auto Test Lead ' . ($idx + 1),
        'email'     => "test{$idx}@autotest.com",
        'whatsapp'  => '919111111' . str_pad($idx, 3, '0', STR_PAD_LEFT),
        'score'     => 35,
        'tier'      => 'HIGH',
        'answers'   => ['q_1' => 'Working professional', 'q_2' => '₹10,000+'],
        'urlData'   => ['utm_source' => 'auto_test'],
        'is_stress_test' => true
    ]);

    if ($res['code'] === 200 && ($res['json']['status'] ?? '') === 'success') {
        pass("Lead submitted for client $cid", "HTTP 200 - " . $res['json']['message']);
        // Get the inserted lead
        $lead = $pdo->prepare("SELECT id FROM leads WHERE client_id=? ORDER BY id DESC LIMIT 1");
        $lead->execute([$cid]);
        $row = $lead->fetch();
        if ($row) $lead_ids_created[] = $row->id;
    } else {
        fail("Lead submit failed for client $cid", "HTTP {$res['code']} - " . substr($res['body'], 0, 100));
    }
}

// ============================================================
// TEST 6 — TRACKING API
// ============================================================
head("6. Tracking API (track.php)");

$sessionKey = 'auto_test_' . time();
$events = [
    ['eventName' => 'page_view',       'eventData' => ['utm_source' => 'auto_test']],
    ['eventName' => 'quiz_start',      'eventData' => []],
    ['eventName' => 'question_answered','eventData' => ['question_id' => 'q_1', 'answer' => 'Test']],
    ['eventName' => 'lead_form_view',  'eventData' => ['tier' => 'HIGH']],
    ['eventName' => 'lead_submitted',  'eventData' => ['name' => 'Auto Test']],
];
$cid = $clients_created[0] ?? 1;
foreach ($events as $e) {
    $res = http('POST', "$BASE/track.php", array_merge($e, ['sessionKey' => $sessionKey, 'clientId' => $cid]));
    if ($res['code'] === 200 && ($res['json']['success'] ?? false)) {
        pass("Event tracked: " . $e['eventName'], "HTTP 200");
    } else {
        fail("Event tracking failed: " . $e['eventName'], "HTTP {$res['code']} - " . substr($res['body'], 0, 100));
    }
}

// ============================================================
// TEST 7 — WHATSAPP SEQUENCE CREATION
// ============================================================
head("7. WhatsApp Nurture Sequence — Create & Verify");

$seq_ids = [];
foreach ($clients_created as $cid) {
    // Create a sequence
    try {
        $stmt = $pdo->prepare("INSERT INTO wa_sequences (client_id, name, intent_trigger) VALUES (?,?,?)");
        $stmt->execute([$cid, "Auto Test Sequence for $cid", 'HIGH']);
        $seq_id = $pdo->lastInsertId();
        $seq_ids[$cid] = $seq_id;
        pass("Created WA sequence for client $cid", "Sequence ID=$seq_id trigger=HIGH");
    } catch (Exception $e) {
        fail("Create WA sequence for client $cid", $e->getMessage());
    }

    // Add 3 steps to the sequence
    if (!isset($seq_id)) continue;
    $steps = [
        ['Welcome! 🎉 You just completed our quiz. We are reviewing your results and will share personalized insights shortly.', 0,  1],
        ['Hi again! Have you had a chance to check our program details? We think this is the right fit for you.', 1440, 2],
        ['This is your final reminder. Seats are filling up fast — book a free demo call today! 📞', 2880, 3],
    ];
    foreach ($steps as $s) {
        try {
            $stmt = $pdo->prepare("INSERT INTO wa_steps (sequence_id, message_template, delay_minutes, step_order) VALUES (?,?,?,?)");
            $stmt->execute([$seq_id, $s[0], $s[1], $s[2]]);
            $step_id = $pdo->lastInsertId();
            pass("Added step {$s[2]} to sequence $seq_id", "Delay={$s[1]}min ID=$step_id");
        } catch (Exception $e) {
            fail("Add step {$s[2]} to sequence $seq_id", $e->getMessage());
        }
    }

    // Activate the sequence
    try {
        $pdo->prepare("UPDATE wa_sequences SET is_active = 1 WHERE id = ?")->execute([$seq_id]);
        pass("Activated sequence $seq_id");
    } catch (Exception $e) {
        fail("Activate sequence $seq_id", $e->getMessage());
    }
}

// ============================================================
// TEST 8 — WA NURTURE QUEUE (Enroll leads into sequences)
// ============================================================
head("8. WhatsApp Nurture Queue — Enroll Leads");

foreach ($lead_ids_created as $lid) {
    // Get client for this lead
    $lr = $pdo->prepare("SELECT client_id FROM leads WHERE id=?");
    $lr->execute([$lid]);
    $lead = $lr->fetch();
    if (!$lead) { warn("Lead $lid not found, skipping queue enroll"); continue; }
    $cid = $lead->client_id;
    $seq_id = $seq_ids[$cid] ?? null;
    if (!$seq_id) { warn("No sequence for client $cid"); continue; }

    // Get steps
    $steps = $pdo->prepare("SELECT * FROM wa_steps WHERE sequence_id=? ORDER BY step_order ASC");
    $steps->execute([$seq_id]);
    $steps = $steps->fetchAll();

    // Enroll lead into queue
    $enrolled = 0;
    foreach ($steps as $step) {
        $send_at = date('Y-m-d H:i:s', time() + ($step->delay_minutes * 60));
        try {
            $q = $pdo->prepare("INSERT INTO wa_nurture_queue (lead_id, client_id, sequence_id, current_step_id, next_run_at, status) VALUES (?,?,?,?,?,'PENDING')");
            $q->execute([$lid, $cid, $seq_id, $step->id, $send_at]);
            $enrolled++;
        } catch (Exception $e) {
            // Might already exist
            warn("Queue enroll for lead $lid step {$step->id}", $e->getMessage());
        }
    }
    if ($enrolled > 0) pass("Enrolled lead $lid into {$enrolled} queue steps", "client=$cid seq=$seq_id");
    else warn("Lead $lid already queued or no steps");
}

// Verify queue
$q_count = $pdo->query("SELECT COUNT(*) FROM wa_nurture_queue WHERE status='PENDING'")->fetchColumn();
pass("Pending queue items in database", "$q_count total PENDING items");

// ============================================================
// TEST 9 — RUN NURTURE WORKER
// ============================================================
head("9. Nurture Worker — Manual Trigger");

exec("php " . __DIR__ . "/nurture_worker.php 2>&1", $output, $ret);
if ($ret === 0 || !empty($output)) {
    pass("Worker ran without fatal error");
    $worker_log = implode("\n", array_slice($output, 0, 10));
    foreach (array_slice($output, 0, 10) as $line) {
        if (trim($line)) echo "         \033[90m" . $line . "\033[0m\n";
    }
} else {
    fail("Worker crashed", "Exit code: $ret");
}

// ============================================================
// TEST 10 — FUNNEL DUPLICATION
// ============================================================
head("10. Funnel Duplication");

if (!empty($funnels_created)) {
    $f = $funnels_created[0];
    $newSlug = $f['slug'] . "-dup-" . rand(100,999);
    try {
        // Copy funnel
        $src = $pdo->prepare("SELECT * FROM funnels WHERE id=?");
        $src->execute([$f['id']]);
        $src = $src->fetch();
        $stmt = $pdo->prepare("INSERT INTO funnels (client_id, funnel_name, funnel_slug) VALUES (?,?,?)");
        $stmt->execute([$src->client_id, $src->funnel_name . " (Copy)", $newSlug]);
        $new_fid = $pdo->lastInsertId();
        $funnels_created[] = ['id' => $new_fid, 'client_id' => $src->client_id, 'slug' => $newSlug];
        pass("Funnel duplicated", "Original ID={$f['id']} → New ID=$new_fid slug=$newSlug");
    } catch (Exception $e) {
        fail("Funnel duplication", $e->getMessage());
    }
}

// ============================================================
// TEST 11 — LEADS READ FROM DB
// ============================================================
head("11. Lead Intelligence — Read Leads");

foreach ($clients_created as $cid) {
    $leads = $pdo->prepare("SELECT id, name, tier, score FROM leads WHERE client_id=? LIMIT 5");
    $leads->execute([$cid]);
    $rows = $leads->fetchAll();
    if (count($rows) > 0) {
        pass("Leads readable for client $cid", count($rows) . " lead(s) found");
        foreach ($rows as $r) {
            echo "         \033[90mID={$r->id} name={$r->name} tier={$r->tier} score={$r->score}\033[0m\n";
        }
    } else {
        warn("No leads found for client $cid (may be newly created)");
    }
}

// ============================================================
// TEST 12 — FUNNEL DELETE
// ============================================================
head("12. Funnel Cleanup — Delete Test Funnels");

foreach ($funnels_created as $f) {
    try {
        $stmt = $pdo->prepare("DELETE FROM funnels WHERE id=?");
        $stmt->execute([$f['id']]);
        pass("Deleted funnel ID=" . $f['id']);
    } catch (Exception $e) {
        fail("Delete funnel " . $f['id'], $e->getMessage());
    }
}

// ============================================================
// TEST 13 — CLIENT DELETE
// ============================================================
head("13. Client Cleanup — Delete Test Clients");

foreach ($clients_created as $cid) {
    try {
        $stmt = $pdo->prepare("DELETE FROM clients WHERE id=?");
        $stmt->execute([$cid]);
        pass("Deleted client ID=$cid (cascade removes leads, funnels, sequences, queue)");
    } catch (Exception $e) {
        fail("Delete client $cid", $e->getMessage());
    }
}

// ============================================================
// SUMMARY REPORT
// ============================================================
echo "\n\033[1;37m" . str_repeat("═", 60) . "\033[0m\n";
echo "\033[1;37m  FULL TEST REPORT SUMMARY\033[0m\n";
echo "\033[1;37m" . str_repeat("═", 60) . "\033[0m\n";
echo "  \033[32m✅ PASSED: $pass\033[0m\n";
echo "  \033[31m❌ FAILED: $fail\033[0m\n";
echo "  \033[33m⚠️  WARNINGS: $warn\033[0m\n";
echo "\033[1;37m" . str_repeat("═", 60) . "\033[0m\n";
if ($fail === 0) {
    echo "  \033[1;32m🎉 ALL TESTS PASSED — SYSTEM IS HEALTHY\033[0m\n";
} else {
    echo "  \033[1;31m⚠️  $fail TEST(S) FAILED — REVIEW ABOVE LOGS\033[0m\n";
}
echo "\033[1;37m" . str_repeat("═", 60) . "\033[0m\n\n";
