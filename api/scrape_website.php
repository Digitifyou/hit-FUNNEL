<?php
// api/scrape_website.php
// Fetches a website and extracts clean readable text — no AI involved.
header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { exit(0); }

$data = json_decode(file_get_contents('php://input'), true);
$url  = trim($data['url'] ?? '');

if (empty($url)) {
    echo json_encode(['success' => false, 'error' => 'No URL provided.']);
    exit;
}

if (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('/^https?:\/\//i', $url)) {
    echo json_encode(['success' => false, 'error' => 'Invalid URL. Must start with http:// or https://']);
    exit;
}

// Fetch website HTML
$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_MAXREDIRS      => 5,
    CURLOPT_TIMEOUT        => 10,
    CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; QuizFunnelBot/1.0)',
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_HTTPHEADER     => ['Accept-Language: en-US,en;q=0.9'],
]);
$html     = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if (!$html || $httpCode < 200 || $httpCode >= 400) {
    echo json_encode(['success' => false, 'error' => "Could not fetch the website (HTTP {$httpCode}). Make sure the URL is publicly accessible."]);
    exit;
}

// Remove noisy tags (scripts, styles, nav, footer, etc.)
$html = preg_replace('/<(script|style|nav|footer|header|noscript|iframe|svg)[^>]*>.*?<\/\1>/si', ' ', $html);

// Convert block-level tags to newlines for readability
$html = preg_replace('/<\/(p|div|li|h[1-6]|section|article|tr)>/i', "\n", $html);
$html = preg_replace('/<br\s*\/?>/i', "\n", $html);

// Strip all remaining tags
$text = strip_tags($html);

// Decode HTML entities
$text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

// Collapse multiple blank lines into one, trim each line
$lines = array_map('trim', explode("\n", $text));
$lines = array_filter($lines, fn($l) => strlen($l) > 2);
$text  = implode("\n", $lines);

// Collapse runs of spaces
$text = preg_replace('/ {2,}/', ' ', $text);
$text = trim($text);

if (strlen($text) < 50) {
    echo json_encode(['success' => false, 'error' => 'Could not extract meaningful text. Try a different page (e.g. /about).']);
    exit;
}

// Limit to 3000 chars so the textarea stays manageable
if (strlen($text) > 3000) {
    $text = substr($text, 0, 3000) . '...';
}

echo json_encode(['success' => true, 'context' => $text]);
?>
