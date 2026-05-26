<?php
// api/ai_followup.php
// Generates a contextual AI follow-up question using Google Gemini API.
require_once 'db.php';

header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { exit(0); }

$data = json_decode(file_get_contents('php://input'), true);

if (!$data || empty($data['questionText']) || empty($data['userAnswer'])) {
    echo json_encode(['success' => false]);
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
$questionText = $data['questionText'];
$userAnswer   = $data['userAnswer'];
$history      = $data['conversationHistory'] ?? [];

// Retrieve active predefined questions to guide the AI
$questionsRaw = [];
$clientIdVal = intval($clientData->id ?? 1);
$funnelIdVal = isset($funnelData->id) ? intval($funnelData->id) : 0;

if ($funnelIdVal > 0) {
    $qStmt = $pdo->prepare("SELECT question_text FROM questions WHERE funnel_id = ? AND is_deleted = 0 ORDER BY order_index ASC");
    $qStmt->execute([$funnelIdVal]);
    $questionsRaw = $qStmt->fetchAll(PDO::FETCH_COLUMN);
}
if (empty($questionsRaw) && $clientIdVal > 0) {
    $qStmt = $pdo->prepare("SELECT question_text FROM questions WHERE client_id = ? AND is_deleted = 0 ORDER BY order_index ASC");
    $qStmt->execute([$clientIdVal]);
    $questionsRaw = $qStmt->fetchAll(PDO::FETCH_COLUMN);
}

$topicsText = '';
if (!empty($questionsRaw)) {
    $topicsText = "Core assessment topics we want to cover in our chat:\n";
    foreach ($questionsRaw as $idx => $qText) {
        $topicsText .= ($idx + 1) . ". " . $qText . "\n";
    }
}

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

$systemPrompt = "You are a warm, intelligent lead assessment assistant for {$companyName}.\n\n"
    . "{$businessContext}"
    . "{$goalContext}"
    . "{$productContext}"
    . "{$topicsText}\n"
    . "Your goal is to conduct a natural, continuous conversation with the user to cover these core topics.\n"
    . "Instead of asking rigid questions, chat conversationally. React with empathy and transition smoothly.\n"
    . "Use the provided quiz goal and backend product/service to ask highly relevant, custom qualification questions that guide the user towards our backend offer.\n"
    . "CRITICAL BUDGET RULE: If you ask about their financial budget, investment capacity, or spending threshold, you MUST scale the 'dynamic_choices' options directly to the total price/value of the configured backend product/service (e.g., if the backend product is 'Master ai course(80000rs)', the budget choice options should reflect the total investment, scaling up to the actual product price like 'Under ₹30k', '₹30k-50k', '₹50k-80k', or '₹80k+'). Never ask for tiny monthly budgets (like ₹5k or ₹10k) when qualifying for a high-value full program price!\n\n"
    . "You MUST respond with a structured JSON object matching the following fields:\n"
    . "1. \"followup\": A short assessment question (conversational, single sentence, under 25 words). Never repeat questions verbatim. Do not use generic praise words like 'great' or 'awesome'.\n"
    . "2. \"dynamic_choices\": An array of 3-4 context-relevant multiple choice options (under 4 words each) that the user can click to answer. Tailor them perfectly to the question you are asking.\n"
    . "3. \"analysis\": A 1-sentence analysis of the user's situation, motivation, or qualifications based on their responses so far.\n"
    . "4. \"score_delta\": An integer (1 to 5) evaluating their qualification level (high commitment/intent gets 4-5, low commitment/just browsing gets 1-2).\n"
    . "5. \"is_disqualified\": Boolean (true if they explicitly state disqualifying factors like under 18, zero budget, zero time, or no interest).\n"
    . "6. \"complete\": Boolean (true if all core topics are covered and it is time to wrap up the conversation).";

$userPrompt = $historyText
    ? "Conversation History:\n{$historyText}\nUser answered: \"{$userAnswer}\"\n\nGenerate your next conversational response in JSON."
    : "User started the assessment with: \"{$userAnswer}\"\n\nGenerate your next conversational response in JSON.";

$payload = [
    'system_instruction' => [
        'parts' => [['text' => $systemPrompt]]
    ],
    'contents' => [
        ['role' => 'user', 'parts' => [['text' => $userPrompt]]]
    ],
    'generationConfig' => [
        'maxOutputTokens'  => 1024,
        'temperature'      => 0.7,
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
    CURLOPT_TIMEOUT        => 8,
    CURLOPT_SSL_VERIFYPEER => false,
]);

$response = curl_exec($ch);
$httpCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($httpCode !== 200 || !$response) {
    echo json_encode(['success' => false]);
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

if (!$parsedData || empty($parsedData['followup'])) {
    // Log the error and the raw response for debugging
    file_put_contents(__DIR__ . '/mail_log.txt', date('[Y-m-d H:i:s] ') . "GEMINI PARSE FAIL. Raw text: " . $text . "\n", FILE_APPEND);
    echo json_encode(['success' => false, 'debug_raw' => $text]);
    exit;
}

$parsedData['success'] = true;
echo json_encode($parsedData);
?>
