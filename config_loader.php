<?php
function loadAppConfig(): array {
    $defaults = [
        'app_title' => 'Příprava na zkoušku',
        'app_subtitle' => 'Interaktivní studijní portál a AI simulátor',
        'institution' => '',
        'exam_context' => 'ústní zkoušky z daného předmětu',
        'language' => 'cs-CZ',
        'accent_color' => '#e83c46',
        'accent_color_hover' => '#c92f38',
        'simulation' => [
            'max_topics' => 3,
            'max_turns_per_topic' => 3,
            'session_api_limit' => 20,
            'gemini_model' => 'gemini-flash-latest'
        ],
        'disclaimer' => '',
        'groups' => []
    ];

    $configPath = __DIR__ . '/config.json';
    if (file_exists($configPath)) {
        $raw = file_get_contents($configPath);
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            $defaults = array_replace_recursive($defaults, $decoded);
        }
    }

    // Automatické vyhledání složek s data.json, pokud v config.json nejsou žádné skupiny
    if (empty($defaults['groups'])) {
        $autoSubjects = [];
        $entries = array_diff(scandir(__DIR__), ['.', '..']);
        foreach ($entries as $entry) {
            if (is_dir(__DIR__ . '/' . $entry) && file_exists(__DIR__ . '/' . $entry . '/data.json')) {
                $autoSubjects[] = [
                    'id' => $entry,
                    'name' => str_replace('_', ' ', $entry),
                    'description' => ''
                ];
            }
        }
        if (!empty($autoSubjects)) {
            $defaults['groups'][] = [
                'name' => 'Dostupné předměty',
                'subjects' => $autoSubjects
            ];
        }
    }

    return $defaults;
}

function loadSubjectJson(string $subjectId): ?array {
    $safeId = preg_replace('/[^a-zA-Z0-9_-]/', '', $subjectId);
    $path = __DIR__ . '/' . $safeId . '/data.json';
    if (!$safeId || !file_exists($path)) return null;

    $raw = file_get_contents($path);
    if (trim($raw) === '') return null;

    $cleaned = preg_replace('/:\s*,/', ': [],', $raw);
    $decoded = json_decode($cleaned, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        $cleaned = preg_replace('/,\s*([\]}])/m', '$1', $cleaned);
        $decoded = json_decode($cleaned, true);
    }
    return is_array($decoded) ? $decoded : null;
}

function getAccentStyleTag(array $config): string {
    $accent = preg_replace('/[^#a-zA-Z0-9(),.% -]/', '', $config['accent_color'] ?? '#e83c46');
    $hover = preg_replace('/[^#a-zA-Z0-9(),.% -]/', '', $config['accent_color_hover'] ?? '#c92f38');
    return "<style>:root, html.dark { --accent: {$accent}; --accent-hover: {$hover}; }</style>";
}
