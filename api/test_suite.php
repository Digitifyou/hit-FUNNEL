<?php
/**
 * QualifiedFlow Full-Stack Testing Suite
 * Usage:
 *   php api/test_suite.php pipeline
 *   php api/test_suite.php stress <count>
 */

if (php_sapi_name() !== 'cli') {
    die("This script can only be run from the command line.");
}

$mode = $argv[1] ?? 'help';
$count = intval($argv[2] ?? 500);

$BASE_URL = "http://localhost/api"; // Inside docker or accessible externally?
// Actually, since we run this inside the app container, localhost/api works via Apache or we can just hit the PHP files directly?
// Since we want to test Apache + PHP concurrently, we need the HTTP URL.
// The container runs on port 80 internally.
$BASE_URL = "http://localhost/api";

function logMsg($msg, $color = "0") {
    echo "\033[{$color}m[".date('H:i:s')."] $msg\033[0m\n";
}

$_SERVER['REQUEST_METHOD'] = 'CLI';

if ($mode === 'pipeline') {
    logMsg("Starting Full Pipeline Automation Test...", "36");
    
    // 1. Get a valid client ID from DB
    require_once __DIR__ . '/db.php';
    $client = $pdo->query("SELECT id FROM clients LIMIT 1")->fetch();
    if (!$client) die("No clients found in DB.\n");
    $clientId = $client->id;
    
    $sessionKey = 'test_pipe_' . time();
    logMsg("Session Key: $sessionKey");

    // 1. Page View
    logMsg("1. Simulating Page View...", "33");
    $res = file_get_contents($BASE_URL . '/track.php', false, stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => 'Content-Type: application/json',
            'content' => json_encode(['sessionKey' => $sessionKey, 'clientId' => $clientId, 'eventName' => 'page_view', 'eventData' => ['utm_source' => 'pipeline_test']])
        ]
    ]));
    logMsg("Response: $res");

    // 2. Answer Question
    logMsg("2. Simulating Question Answered...", "33");
    $res = file_get_contents($BASE_URL . '/track.php', false, stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => 'Content-Type: application/json',
            'content' => json_encode(['sessionKey' => $sessionKey, 'clientId' => $clientId, 'eventName' => 'question_answered', 'eventData' => ['question_id' => 1, 'answer' => 'Test Answer', 'score' => 10]])
        ]
    ]));
    logMsg("Response: $res");

    // 3. Submit Lead
    logMsg("3. Simulating Lead Submission...", "33");
    $res = file_get_contents($BASE_URL . '/submit.php', false, stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => 'Content-Type: application/json',
            'content' => json_encode([
                'clientId' => $clientId,
                'fname' => 'Pipeline Tester',
                'email' => 'pipeline@example.com',
                'whatsapp' => '910000000000',
                'score' => 35,
                'tier' => 'HIGH',
                'answers' => ['1' => 'Test Answer'],
                'urlData' => ['utm_source' => 'pipeline']
            ])
        ]
    ]));
    logMsg("Response: $res");

    // 4. Run Worker
    logMsg("4. Executing Background Nurture Worker...", "33");
    exec("php " . __DIR__ . "/nurture_worker.php", $output, $return_var);
    foreach ($output as $line) {
        logMsg("   WORKER: $line", "32");
    }

    logMsg("Pipeline test complete. Check database for lead and WA sequence.", "32");

} elseif ($mode === 'stress') {
    logMsg("Starting Full-Stack Stress Test with $count simultaneous connections...", "35");
    
    require_once __DIR__ . '/db.php';
    $client = $pdo->query("SELECT id FROM clients LIMIT 1")->fetch();
    if (!$client) die("No clients found in DB.\n");
    $clientId = $client->id;

    $mh = curl_multi_init();
    $handles = [];

    $start_time = microtime(true);

    for ($i = 0; $i < $count; $i++) {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $BASE_URL . '/submit.php');
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
            'clientId' => $clientId,
            'fname' => "Stress Lead $i",
            'email' => "stress{$i}@example.com",
            'whatsapp' => '9100' . str_pad($i, 6, "0", STR_PAD_LEFT),
            'score' => rand(10, 50),
            'tier' => 'TEST',
            'answers' => ['1' => 'Stress'],
            'urlData' => ['utm_source' => 'stress_test'],
            'is_stress_test' => true // Custom flag if we want to bypass external APIs
        ]));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_multi_add_handle($mh, $ch);
        $handles[] = $ch;
    }

    logMsg("All $count connections initiated. Waiting for Apache/MySQL to process...", "33");

    $active = null;
    do {
        $mrc = curl_multi_exec($mh, $active);
    } while ($mrc == CURLM_CALL_MULTI_PERFORM);

    while ($active && $mrc == CURLM_OK) {
        if (curl_multi_select($mh) != -1) {
            do {
                $mrc = curl_multi_exec($mh, $active);
            } while ($mrc == CURLM_CALL_MULTI_PERFORM);
        }
    }

    $successCount = 0;
    $errorCount = 0;

    foreach ($handles as $ch) {
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($http_code == 200) {
            $successCount++;
        } else {
            $errorCount++;
        }
        curl_multi_remove_handle($mh, $ch);
        curl_close($ch);
    }
    curl_multi_close($mh);

    $end_time = microtime(true);
    $duration = round($end_time - $start_time, 2);

    logMsg("Stress Test Complete in $duration seconds.", "32");
    logMsg("Successful requests (HTTP 200): $successCount", "32");
    logMsg("Failed requests: $errorCount", "31");
    logMsg("Throughput: " . round($count / $duration, 2) . " req/sec", "36");

} else {
    echo "Usage:\n";
    echo "  php test_suite.php pipeline\n";
    echo "  php test_suite.php stress <count>\n";
}
