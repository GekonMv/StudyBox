<?php
session_start();
header('Content-Type: application/json');

require_once __DIR__ . '/config_loader.php';
$config = loadAppConfig();

if (!file_exists(__DIR__ . '/api_config.php')) {
    echo json_encode(['error' => 'Chybí konfigurační soubor api_config.php s Gemini API klíčem.']);
    exit;
}
require_once __DIR__ . '/api_config.php';

$apiKey = defined('GEMINI_API_KEY') ? GEMINI_API_KEY : '';
if (!$apiKey || $apiKey === 'TVUJ_GEMINI_API_KLIC_ZDE') {
    echo json_encode(['error' => 'Není nastaven platný GEMINI_API_KEY v souboru api_config.php.']);
    exit;
}

$sessionLimit = (int)($config['simulation']['session_api_limit'] ?? 20);
$maxTurns = (int)($config['simulation']['max_turns_per_topic'] ?? 3);
$model = preg_replace('/[^a-zA-Z0-9._-]/', '', $config['simulation']['gemini_model'] ?? 'gemini-flash-latest');
$examContext = $config['exam_context'] ?? 'ústní zkoušky z daného předmětu';

if (!isset($_SESSION['ai_pokusy'])) {
    $_SESSION['ai_pokusy'] = 0;
}
if ($_SESSION['ai_pokusy'] >= $sessionLimit) {
    echo json_encode(['error' => "Vyčerpal jsi limit API dotazů ({$sessionLimit}) pro toto sezení. Pro reset začni novou simulaci."]);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$topic = $data['topic'] ?? '';
$subjectName = $data['subject_name'] ?? '';
$rubric = $data['rubric'] ?? '';
$concepts = $data['concepts'] ?? [];
$examples = $data['examples'] ?? [];
$typicalQuestions = $data['typical_questions'] ?? [];
$history = $data['history'] ?? [];
$turn = (int)($data['turn'] ?? 1);
$osobnost = $data['osobnost'] ?? 'Neutrální zkoušející';
$obtiznost = $data['obtiznost'] ?? 'Standardní';

if (!$topic || empty($history)) {
    echo json_encode(['error' => 'Chybí vstupní data pro hodnocení.']);
    exit;
}

$conceptsStr = is_array($concepts) && count($concepts) > 0 ? implode(', ', $concepts) : 'Obecné znalosti tématu';
$examplesStr = is_array($examples) && count($examples) > 0 ? implode('; ', $examples) : 'Libovolný správný příklad z praxe';
$questionsStr = is_array($typicalQuestions) && count($typicalQuestions) > 0 ? implode(' | ', $typicalQuestions) : 'Žádné předdefinované, doptávej se k jádru věci.';

$prompt = "Hraješ roli zkoušejícího v rámci {$examContext}.\n";
if ($subjectName) $prompt .= "Předmět: {$subjectName}\n";
$prompt .= "Osobnost: {$osobnost}\n";
$prompt .= "Obtížnost/Přísnost: {$obtiznost}\n\n";

$prompt .= "--- PODKLADY PRO ZKOUŠEJÍCÍHO (NEPROZRAZUJ PŘÍMO) ---\n";
$prompt .= "Téma: {$topic}\n";
$prompt .= "Osnova/Cíl: {$rubric}\n";
$prompt .= "Klíčové pojmy: {$conceptsStr}\n";
$prompt .= "Příklady z praxe: {$examplesStr}\n";
$prompt .= "Doporučené naváděcí otázky: {$questionsStr}\n\n";

$prompt .= "--- DOSAVADNÍ PRŮBĚH ZKOUŠENÍ ---\n";
foreach ($history as $msg) {
    $roleLabel = ($msg['role'] === 'user') ? 'STUDENT' : 'ZKOUŠEJÍCÍ';
    $prompt .= "{$roleLabel}: " . $msg['text'] . "\n";
}
$prompt .= "\n";

$prompt .= "--- TVŮJ ÚKOL (Kolo {$turn} z max. {$maxTurns}) ---\n";
if ($turn >= $maxTurns) {
    $prompt .= "Toto je POSLEDNÍ kolo u tohoto tématu. Už NEPOKLÁDEJ žádné další otázky.\n";
    $prompt .= "Stručně (max 3 věty) zhodnoť celkový výkon studenta podle zvolené obtížnosti, vyřkni verdikt (Prošel / S odřenýma ušima / Neprošel) a doplň, co zásadního chybělo.\n";
    $prompt .= "Na úplný konec zprávy napiš přesně tag: [HOTOVO]";
} else {
    $prompt .= "Zhodnoť poslední odpověď studenta VELMI STRUČNĚ (max 2-3 věty, šetři tokeny).\n";
    $prompt .= "- Pokud student pokryl téma dostatečně pro zvolenou obtížnost, pochval ho, uzavři téma verdiktem (Prošel) a na úplný konec napiš přesně tag: [HOTOVO]\n";
    $prompt .= "- Pokud odpověď nebyla úplná nebo chybí klíčové pojmy/příklad, NEPROZRAZUJ hned řešení. Polož 1 dobře mířenou sokratovskou naváděcí otázku, aby se k odpovědi dostal sám. Tag [HOTOVO] NEPIŠ.\n";
}
$prompt .= "Piš prostý text bez Markdownu (žádné hvězdičky ani odrážky).";

$payload = [
    "contents" => [ ["parts" => [["text" => $prompt]]] ],
    "generationConfig" => [ "temperature" => 0.35 ]
];

$url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent";

$ch = curl_init($url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Content-Type: application/json',
    'X-goog-api-key: ' . $apiKey
]);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

$responseData = json_decode($response, true);

if ($httpCode !== 200) {
    $errorMsg = $responseData['error']['message'] ?? 'Neznámá chyba API';
    echo json_encode(['error' => 'Chyba API: ' . $errorMsg]);
    exit;
}

$aiText = $responseData['candidates'][0]['content']['parts'][0]['text'] ?? 'Chyba AI.';
$_SESSION['ai_pokusy']++;

$isDone = (strpos($aiText, '[HOTOVO]') !== false) || ($turn >= $maxTurns);
$cleanText = trim(str_replace('[HOTOVO]', '', $aiText));

echo json_encode([
    'hodnoceni' => $cleanText,
    'hotovo' => $isDone,
    'zbyva_pokusu' => max(0, $sessionLimit - $_SESSION['ai_pokusy'])
]);
