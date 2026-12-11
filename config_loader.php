<?php
function loadAppConfig(): array {
    $defaults = [
        'app_title' => 'ExamKit – Příprava na zkoušku',
        'app_subtitle' => 'Interaktivní studijní portál a AI simulátor',
        'institution' => '',
        'exam_context' => 'ústní zkoušky z daného předmětu',
        'language' => 'cs-CZ',
        'default_style' => 'editorial',
        'accent_color' => '',
        'footer_text' => 'ExamKit',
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

    if (!in_array($defaults['default_style'], ['academic', 'editorial', 'retro2005'], true)) {
        $defaults['default_style'] = 'editorial';
    }

    // Automatické vyhledání podsložek s data.json, pokud v config.json nejsou žádné skupiny
    if (empty($defaults['groups'])) {
        $autoSubjects = [];
        $entries = array_diff(scandir(__DIR__), ['.', '..', 'themes']);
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

function renderThemeInitScript(array $config): string {
    $defStyle = json_encode($config['default_style'] ?? 'editorial');
    $defAccent = json_encode($config['accent_color'] ?? '');
    return <<<HTML
    <script>
        window.EXAMKIT_DEFAULT_STYLE = {$defStyle};
        window.EXAMKIT_DEFAULT_ACCENT = {$defAccent};
        (function() {
            if (localStorage.getItem('theme') === 'dark' || (!('theme' in localStorage) && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
                document.documentElement.classList.add('dark');
            }
            var s = localStorage.getItem('ui_style') || window.EXAMKIT_DEFAULT_STYLE;
            if (['academic', 'editorial', 'retro2005'].indexOf(s) === -1) s = window.EXAMKIT_DEFAULT_STYLE;
            document.write('<link id="theme-css" rel="stylesheet" href="themes/' + s + '.css?v=2">');
            var a = localStorage.getItem('ui_accent') || window.EXAMKIT_DEFAULT_ACCENT;
            if (a && /^#[0-9a-fA-F]{6}$/.test(a)) {
                document.documentElement.style.setProperty('--accent', a);
            }
        })();
    </script>
HTML;
}

function renderSettingsGearWidget(): string {
    return <<<HTML
                <div class="settings-wrap ms-auto flex-shrink-0">
                    <button type="button" class="btn-settings-gear" onclick="toggleSettingsMenu(event)" aria-label="Nastavení vzhledu" aria-expanded="false" aria-haspopup="true" title="Nastavení vzhledu">
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
                    </button>
                    <div class="settings-menu" id="settings-menu" role="dialog" aria-label="Nastavení vzhledu">
                        <div>
                            <label for="style-select" class="settings-label">Styl webu</label>
                            <select id="style-select" class="settings-select js-style-select" onchange="setUiStyle(this.value)">
                                <option value="academic">Akademický</option>
                                <option value="editorial">Editoriální</option>
                                <option value="retro2005">Rok 2005</option>
                            </select>
                        </div>
                        <div class="settings-divider"></div>
                        <div class="settings-row">
                            <label for="dark-mode-switch" class="settings-label mb-0" style="cursor: pointer;">Tmavý režim</label>
                            <label class="theme-switch" title="Přepnout tmavý / světlý režim">
                                <input type="checkbox" id="dark-mode-switch" class="js-dark-switch" onchange="setDarkMode(this.checked)">
                                <span class="theme-switch-slider"></span>
                            </label>
                        </div>
                        <div class="settings-divider"></div>
                        <div>
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label for="accent-picker" class="settings-label mb-0">Barva akcentu</label>
                                <button type="button" class="btn-reset-color" onclick="resetAccentColor()">Výchozí</button>
                            </div>
                            <div class="color-swatches">
                                <button type="button" class="color-swatch js-accent-swatch" data-color="#cc2936" style="background:#cc2936;" onclick="setAccentColor('#cc2936')" title="Červená"></button>
                                <button type="button" class="color-swatch js-accent-swatch" data-color="#1d4ed8" style="background:#1d4ed8;" onclick="setAccentColor('#1d4ed8')" title="Modrá"></button>
                                <button type="button" class="color-swatch js-accent-swatch" data-color="#15803d" style="background:#15803d;" onclick="setAccentColor('#15803d')" title="Zelená"></button>
                                <button type="button" class="color-swatch js-accent-swatch" data-color="#7e22ce" style="background:#7e22ce;" onclick="setAccentColor('#7e22ce')" title="Fialová"></button>
                                <button type="button" class="color-swatch js-accent-swatch" data-color="#c2410c" style="background:#c2410c;" onclick="setAccentColor('#c2410c')" title="Oranžová"></button>
                                <input type="color" id="accent-picker" class="color-picker-native js-accent-picker" value="#cc2936" oninput="setAccentColor(this.value)" title="Vlastní barva">
                            </div>
                        </div>
                    </div>
                </div>
HTML;
}
