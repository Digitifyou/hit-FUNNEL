<?php
// api/ai_results.php
// Generates a context-aware personalized assessment audit and action steps using Gemini.
require_once 'db.php';

header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { exit(0); }

$data = json_decode(file_get_contents('php://input'), true);

if (!$data || empty($data['conversationHistory']) || empty($data['userName'])) {
    echo json_encode(['success' => false, 'error' => 'Missing conversation history or lead name.']);
    exit;
}

$apiKey = getenv('GEMINI_API_KEY') ?: ($_ENV['GEMINI_API_KEY'] ?? '');
if (empty($apiKey)) {
    echo json_encode(['success' => false, 'reason' => 'no_key']);
    exit;
}

$companyName  = $clientData->company_name ?? ($data['companyName'] ?? 'us');
$aiContext    = trim($clientData->ai_context ?? '');
$aiQuizGoal   = trim($clientData->ai_quiz_goal ?? '');
$aiBackendProduct = trim($clientData->ai_backend_product ?? '');
$userName     = $data['userName'];
$history      = $data['conversationHistory'];

// Build prior conversation context
$historyText = '';
foreach ($history as $h) {
    if (!empty($h['question']) && !empty($h['answer'])) {
        $historyText .= "Q: {$h['question']}\nA: {$h['answer']}\n";
    }
}

$businessContext = $aiContext
    ? "Business context:\n{$aiContext}\n\n"
    : '';

$goalContext = $aiQuizGoal
    ? "Goal of this assessment quiz:\n{$aiQuizGoal}\n\n"
    : '';

$productContext = $aiBackendProduct
    ? "Backend product/service we are qualifying them for:\n{$aiBackendProduct}\n\n"
    : '';

$systemPrompt = "You are a warm, highly diagnostic assessment specialist for {$companyName}.\n\n"
    . "{$businessContext}"
    . "{$goalContext}"
    . "{$productContext}"
    . "Your goal is to analyze the user's conversation history and draft a 100% personalized Diagnostic Audit & Action Steps Report.\n\n"
    . "Use the provided backend product/service context to make the 'custom_pitch' highly aligned, naturally positioning it as the perfect solution to their primary bottleneck.\n\n"
    . "You MUST respond with a structured JSON object matching the following fields:\n"
    . "1. \"cohort\": A customized 2-4 word cohort title representing their situation (e.g. \"Motivated Career Transitioner\", \"High Caliber Aspiring Freelancer\", \"Stuck Technical Specialist\").\n"
    . "2. \"bottleneck\": A concise 1-2 sentence description of their primary obstacle or challenge based on their responses.\n"
    . "3. \"action_steps\": An array of precisely 3 highly actionable, specific recommendations tailored specifically to their bottleneck and background.\n"
    . "4. \"custom_pitch\": A 2-sentence warm pitch explaining why {$companyName}'s offering is the perfect next step for them.\n"
    . "5. \"wa_message\": A custom WhatsApp redirect text written specifically for {$userName}. Use their background and bottleneck to make booking a counselling session or demo highly personalized (e.g. \"Hi! I'm {$userName}. I just completed the AI Career Assessment and scored in the high tier. My bottleneck is lack of structured guidance, and I want to book my counselor call!\"). Ensure the message is under 150 characters and sounds warm.";

$userPrompt = "Lead Name: {$userName}\n\n"
    . "Conversation Transcript:\n{$historyText}\n\n"
    . "Analyze this diagnostic transcript and output the structured JSON.";

$payload = [
    'system_instruction' => [
        'parts' => [['text' => $systemPrompt]]
    ],
    'contents' => [
        ['role' => 'user', 'parts' => [['text' => $userPrompt]]]
    ],
    'generationConfig' => [
        'maxOutputTokens'  => 1024,
        'temperature'      => 0.4,
        'responseMimeType' => 'application/json'
    ]
];

$model    = 'gemini-2.5-flash';
$endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";

$ch = curl_init($endpoint);
curl_setopt_array($ch, [
    CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => json_encode($payload),
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 12,
    CURLOPT_SSL_VERIFYPEER => false,
]);

$response = curl_exec($ch);
$httpCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($httpCode !== 200 || !$response) {
    echo json_encode(['success' => false, 'error' => "Gemini API HTTP Error {$httpCode}"]);
    exit;
}

$result = json_decode($response, true);
$text   = trim($result['candidates'][0]['content']['parts'][0]['text'] ?? '');

$parsedData = null;
if (!empty($text)) {
    // Robust cleanup: Remove any markdown JSON blocks
    $cleanText = $text;
    if (strpos($cleanText, '```') !== false) {
        if (preg_match('/```(?:json)?\s*(\{.*?\})\s*```/s', $cleanText, $matches)) {
            $cleanText = trim($matches[1]);
        }
    }
    $parsedData = json_decode($cleanText, true);
}

if (!$parsedData || empty($parsedData['cohort'])) {
    echo json_encode(['success' => false, 'error' => 'Invalid JSON structure returned by AI engine', 'debug_raw' => $text]);
    exit;
}

$parsedData['success'] = true;
echo json_encode($parsedData);
?>
