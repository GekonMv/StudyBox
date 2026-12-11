<?php
require_once __DIR__ . '/config_loader.php';
$config = loadAppConfig();

$id = isset($_GET['id']) ? preg_replace('/[^a-zA-Z0-9_-]/', '', $_GET['id']) : '';

if (!$id || !is_dir(__DIR__ . '/' . $id)) {
    die("<!DOCTYPE html><html lang='cs'><head><meta charset='UTF-8'><title>Chyba</title><script src='https://cdn.tailwindcss.com'></script><link rel='stylesheet' href='style.css?v=1'></head><body class='flex items-center justify-center min-h-screen'><div class='text-center'><h1 class='text-3xl font-bold mb-4'>Předmět nenalezen</h1><a href='index.php' class='text-[color:var(--accent)] font-bold hover:underline'>Zpět na přehled</a></div></body></html>");
}

// Najdeme hezký název předmětu z configu, pokud existuje
$subjectDisplayName = $id;
foreach ($config['groups'] as $g) {
    foreach (($g['subjects'] ?? []) as $s) {
        if (($s['id'] ?? '') === $id && !empty($s['name'])) {
            $subjectDisplayName = $s['name'];
            break 2;
        }
    }
}

$subjectDir = __DIR__ . '/' . $id;
$materialyDir = $subjectDir . '/materialy';
$dataJsonPath = $subjectDir . '/data.json';

// Hromadné stažení ZIP
if (isset($_POST['download_zip'])) {
    $zipFile = tempnam(sys_get_temp_dir(), $id . '_materialy_zip');
    $zip = new ZipArchive();
    if ($zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) === TRUE) {
        if (is_dir($materialyDir)) {
            $files = array_diff(scandir($materialyDir), ['.', '..']);
            foreach ($files as $file) {
                $filePath = $materialyDir . '/' . $file;
                if (is_file($filePath)) {
                    $zip->addFile($filePath, $file);
                }
            }
        }
        $zip->close();
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $id . '_materialy.zip"');
        header('Content-Length: ' . filesize($zipFile));
        readfile($zipFile);
        unlink($zipFile);
        exit;
    }
}

// Automatická detekce médií ve složce předmětu (video a audio)
$videoFiles = [];
$audioFiles = [];
$allRootFiles = array_diff(scandir($subjectDir), ['.', '..']);
foreach ($allRootFiles as $f) {
    if (!is_file($subjectDir . '/' . $f)) continue;
    $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
    if (in_array($ext, ['mp4', 'webm', 'ogv'])) $videoFiles[] = $f;
    if (in_array($ext, ['mp3', 'm4a', 'wav', 'ogg'])) $audioFiles[] = $f;
}
$hasMedia = !empty($videoFiles) || !empty($audioFiles);
?>
<!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($subjectDisplayName) ?> - Studium</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = { darkMode: 'class' };
        if (localStorage.getItem('theme') === 'dark' || (!('theme' in localStorage) && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>
    <link rel="stylesheet" href="style.css?v=1">
    <?= getAccentStyleTag($config) ?>
    <style>
        details > summary::-webkit-details-marker { display: none; }
        /* Oprava 3D otáčení kartiček napříč prohlížeči (Firefox/Chrome/Safari) */
        #flashcard-inner {
            transform-style: preserve-3d;
            -webkit-transform-style: preserve-3d;
        }
        .flashcard-front,
        .flashcard-back {
            backface-visibility: hidden !important;
            -webkit-backface-visibility: hidden !important;
        }
        .flashcard-front {
            transform: rotateY(0deg);
            -webkit-transform: rotateY(0deg);
        }
        .flashcard-back {
            transform: rotateY(180deg);
            -webkit-transform: rotateY(180deg);
            background: linear-gradient(var(--accent-light), var(--accent-light)), var(--card-bg) !important;
        }
    </style>
</head>
<body class="font-sans min-h-screen">

    <nav class="app-header shadow-lg sticky top-0 z-50">
        <div class="max-w-5xl mx-auto px-4">
            <div class="flex flex-col md:flex-row md:items-center justify-between py-3 gap-3">
                <div class="flex items-center justify-between w-full md:w-auto gap-3">
                    <div class="font-bold text-lg md:text-xl tracking-tight flex items-center gap-2 min-w-0">
                        <a href="index.php" class="truncate" title="Zpět na rozcestník">← <?= htmlspecialchars($subjectDisplayName) ?></a>
                    </div>
                    <button onclick="toggleDarkMode()" class="md:hidden px-3 py-1 rounded-lg bg-white/10 hover:bg-white/20 text-white font-bold text-sm border border-white/20 transition-colors shrink-0">
                        <span class="theme-label">L</span>
                    </button>
                </div>
                <div class="flex items-center gap-2 w-full md:w-auto">
                    <div class="flex overflow-x-auto gap-2 pb-1 md:pb-0 md:flex-wrap custom-scrollbar flex-grow md:flex-grow-0">
                        <button onclick="switchTab('flashcards')" id="tab-btn-flashcards" class="nav-tab-btn active-tab whitespace-nowrap">Kartičky (<span id="count-fc">0</span>)</button>
                        <button onclick="switchTab('quiz')" id="tab-btn-quiz" class="nav-tab-btn whitespace-nowrap">Kvíz</button>
                        <button onclick="switchTab('questions')" id="tab-btn-questions" class="nav-tab-btn whitespace-nowrap">Přehled</button>
                        <button onclick="switchTab('glossary')" id="tab-btn-glossary" class="nav-tab-btn whitespace-nowrap">Slovník</button>
                        <?php if ($hasMedia): ?>
                            <button onclick="switchTab('media')" id="tab-btn-media" class="nav-tab-btn whitespace-nowrap">Média</button>
                        <?php endif; ?>
                        <button onclick="switchTab('materials')" id="tab-btn-materials" class="nav-tab-btn whitespace-nowrap">Materiály</button>
                    </div>
                    <button onclick="toggleDarkMode()" class="hidden md:inline-flex px-3 py-1.5 rounded-lg bg-white/10 hover:bg-white/20 text-white font-bold text-sm border border-white/20 transition-colors shrink-0" title="Přepnout tmavý (D) / světlý (L) režim">
                        <span class="theme-label">L</span>
                    </button>
                </div>
            </div>
        </div>
    </nav>

    <main class="max-w-5xl mx-auto px-4 py-8">

        <!-- KARTIČKY -->
        <section id="flashcards" class="tab-content active">
            <div class="text-center mb-8">
                <h2 class="text-3xl font-bold section-title inline-block">Studijní kartičky</h2>
                <br>
                <button onclick="shuffleAndResetCards()" class="mt-3 px-5 py-2 btn-outline rounded-lg text-sm font-bold shadow-sm">
                    Zamíchat kartičky
                </button>
            </div>
            <div class="flex flex-col items-center">
                <div class="relative w-full max-w-2xl h-80 cursor-pointer perspective-1000 group" onclick="flipCard()">
                    <div id="flashcard-inner" class="w-full h-full relative transform-style-3d transition-transform rounded-xl shadow-xl">
                        <div class="absolute w-full h-full backface-hidden flashcard-front rounded-xl flex flex-col items-center justify-center p-8 text-center custom-scrollbar">
                            <h3 id="card-question" class="text-xl md:text-2xl font-semibold leading-snug">Žádné kartičky v data.json</h3>
                            <div class="absolute bottom-4 text-xs opacity-60 font-bold tracking-widest uppercase">Klikni pro otočení</div>
                        </div>
                        <div class="absolute w-full h-full backface-hidden rotate-y-180 flashcard-back rounded-xl flex flex-col items-center p-6 text-center overflow-y-auto custom-scrollbar">
                            <div class="flex-grow flex flex-col justify-center w-full">
                                <p class="text-xs font-black text-[color:var(--accent)] mb-4 uppercase tracking-widest border-b border-[color:var(--accent)] pb-2 w-full">Odpověď</p>
                                <p id="card-answer" class="text-base md:text-lg leading-relaxed font-medium">-</p>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="flex items-center gap-8 mt-8">
                    <button onclick="prevCard()" class="p-4 rounded-full app-card shadow-md hover:text-[color:var(--accent)] hover:scale-110 transition-all" aria-label="Předchozí">←</button>
                    <span id="card-counter" class="font-bold text-xl app-card px-5 py-2 rounded-full shadow-sm min-w-[100px] text-center">0 / 0</span>
                    <button onclick="nextCard()" class="p-4 rounded-full app-card shadow-md hover:text-[color:var(--accent)] hover:scale-110 transition-all" aria-label="Další">→</button>
                </div>
            </div>
        </section>

        <!-- KVÍZ -->
        <section id="quiz" class="tab-content">
            <div class="text-center mb-8">
                <h2 class="text-3xl font-bold section-title inline-block">Zkušební kvíz</h2>
                <p class="opacity-75 mt-1">Nejprve zformuluj odpověď vlastními slovy, poté vyber správnou možnost.</p>
            </div>
            <div class="max-w-3xl mx-auto app-card p-6 md:p-8 rounded-xl shadow-xl" id="quiz-container">
                <div id="quiz-question-container">
                    <div class="flex justify-between items-center mb-6 border-b border-[color:var(--border-col)] pb-4">
                        <div class="flex flex-col gap-1">
                            <span class="text-sm font-bold opacity-70 uppercase tracking-wider" id="quiz-progress">Otázka 0 z 0</span>
                            <span class="text-xs font-bold opacity-60" id="quiz-topic">Téma</span>
                        </div>
                        <span class="text-sm font-bold app-card-alt px-4 py-1 rounded-full" id="quiz-score">Skóre: 0</span>
                    </div>
                    <h3 id="quiz-question" class="text-xl md:text-2xl font-bold mb-6 leading-snug">Kvíz neobsahuje žádná data.</h3>
                    <div id="quiz-type-answer-container" class="mb-8 p-5 app-card-alt rounded-xl hidden">
                        <label for="quiz-typed-answer" class="block text-sm font-bold mb-2">Tvá odpověď (vlastními slovy):</label>
                        <textarea id="quiz-typed-answer" rows="3" class="w-full p-3 rounded-lg app-input shadow-inner" placeholder="Nejprve zkus odpovědět bez nápovědy..."></textarea>
                        <button id="quiz-reveal-btn" onclick="revealOptions()" class="mt-4 w-full btn-secondary font-bold py-3 rounded-lg shadow-md">
                            Zkontrolovat a zobrazit možnosti
                        </button>
                    </div>
                    <div id="quiz-options" class="space-y-4 hidden"></div>
                    <div id="quiz-feedback" class="mt-6 p-4 rounded-lg hidden text-center shadow-inner"></div>
                    <button id="quiz-next-btn" onclick="nextQuizQuestion()" class="mt-8 w-full btn-primary font-bold py-4 rounded-lg hidden shadow-lg text-lg">Další</button>
                </div>
                <div id="quiz-result-container" class="hidden text-center py-10">
                    <h3 class="text-3xl font-black mb-4">Kvíz dokončen!</h3>
                    <div class="app-card-alt rounded-xl p-8 mb-8 inline-block shadow-inner">
                        <p class="text-lg opacity-75 mb-2">Tvé konečné skóre:</p>
                        <p class="text-5xl font-black text-[color:var(--accent)]"><span id="final-score">0</span> <span class="text-3xl opacity-50 mx-2">/</span> <span id="total-questions" class="text-4xl">0</span></p>
                    </div><br>
                    <button onclick="restartQuiz()" class="btn-primary font-bold py-3.5 px-10 rounded-lg shadow-lg text-lg">Zkusit znovu</button>
                </div>
            </div>
        </section>

        <!-- PŘEHLED OTÁZEK -->
        <section id="questions" class="tab-content">
            <div class="text-center mb-8">
                <h2 class="text-3xl font-bold section-title inline-block">Přehled témat</h2>
                <p class="opacity-75 mt-1">Sumarizace okruhů včetně odkazů do materiálů.</p>
            </div>
            <div class="max-w-4xl mx-auto" id="overview-container"></div>
        </section>

        <!-- SLOVNÍK -->
        <section id="glossary" class="tab-content">
            <div class="text-center mb-8">
                <h2 class="text-3xl font-bold section-title inline-block">Slovník pojmů</h2>
            </div>
            <div class="app-card rounded-xl shadow-md overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm text-left">
                        <thead class="app-card-alt font-bold border-b border-[color:var(--border-col)]">
                            <tr>
                                <th class="px-4 py-3">Termín / Zkratka</th>
                                <th class="px-4 py-3">Význam / Definice</th>
                                <th class="px-4 py-3">Kontext</th>
                                <th class="px-4 py-3">Původ</th>
                            </tr>
                        </thead>
                        <tbody id="glossary-tbody" class="divide-y divide-[color:var(--border-col)]"></tbody>
                    </table>
                </div>
            </div>
        </section>

        <!-- MÉDIA (zobrazí se jen pokud existují soubory) -->
        <?php if ($hasMedia): ?>
        <section id="media" class="tab-content">
            <div class="text-center mb-8">
                <h2 class="text-3xl font-bold section-title inline-block">Multimediální materiály</h2>
            </div>
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 max-w-5xl mx-auto">
                <?php if (!empty($videoFiles)): ?>
                <div class="app-card p-6 rounded-xl shadow-md flex flex-col gap-4">
                    <h3 class="text-xl font-bold">Video záznamy</h3>
                    <?php foreach ($videoFiles as $vf): ?>
                        <div>
                            <p class="text-xs opacity-70 mb-1"><?= htmlspecialchars($vf) ?></p>
                            <div class="aspect-video bg-black rounded-lg overflow-hidden border border-[color:var(--border-col)]">
                                <video controls class="w-full h-full"><source src="<?= htmlspecialchars($id . '/' . $vf) ?>"></video>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
                <?php if (!empty($audioFiles)): ?>
                <div class="app-card p-6 rounded-xl shadow-md flex flex-col gap-4">
                    <h3 class="text-xl font-bold">Audio nahrávky</h3>
                    <?php foreach ($audioFiles as $af): ?>
                        <div class="app-card-alt p-4 rounded-lg">
                            <p class="text-xs opacity-75 mb-2 font-medium"><?= htmlspecialchars($af) ?></p>
                            <audio controls class="w-full"><source src="<?= htmlspecialchars($id . '/' . $af) ?>"></audio>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </section>
        <?php endif; ?>

        <!-- MATERIÁLY KE STAŽENÍ -->
        <section id="materials" class="tab-content">
            <div class="text-center mb-8">
                <h2 class="text-3xl font-bold section-title inline-block">Studijní materiály</h2>
            </div>
            <div class="max-w-4xl mx-auto app-card p-6 rounded-xl shadow-md">
                <div class="flex flex-wrap justify-between items-center gap-3 mb-6 pb-4 border-b border-[color:var(--border-col)]">
                    <h3 class="text-xl font-bold">Seznam souborů (materialy/)</h3>
                    <form method="POST" action="">
                        <input type="hidden" name="download_zip" value="1">
                        <button type="submit" class="btn-primary font-bold py-2 px-4 rounded-lg shadow-md text-sm">
                            Stáhnout vše (ZIP)
                        </button>
                    </form>
                </div>
                <ul class="divide-y divide-[color:var(--border-col)]">
                    <?php
                    if (is_dir($materialyDir)) {
                        $files = array_diff(scandir($materialyDir), ['.', '..']);
                        $hasFiles = false;
                        foreach ($files as $file) {
                            if (is_file($materialyDir . '/' . $file)) {
                                $hasFiles = true;
                                echo '<li class="py-3.5 flex justify-between items-center gap-3 hover:bg-black/5 dark:hover:bg-white/5 px-2 rounded-lg transition-colors">';
                                echo '<span class="font-medium truncate">' . htmlspecialchars($file) . '</span>';
                                echo '<a href="' . htmlspecialchars($id . '/materialy/' . $file) . '" target="_blank" class="text-[color:var(--accent)] font-bold text-sm px-3 py-1 btn-outline rounded-md whitespace-nowrap">Otevřít</a>';
                                echo '</li>';
                            }
                        }
                        if (!$hasFiles) {
                            echo '<li class="py-4 text-center opacity-60 italic">Složka materialy/ je prázdná.</li>';
                        }
                    } else {
                        echo '<li class="py-4 text-center opacity-60 italic">Složka materialy/ neexistuje.</li>';
                    }
                    ?>
                </ul>
            </div>
        </section>

    </main>

    <script>
        function updateThemeLabel() {
            const isDark = document.documentElement.classList.contains('dark');
            document.querySelectorAll('.theme-label').forEach(el => el.innerText = isDark ? 'D' : 'L');
        }
        function toggleDarkMode() {
            document.documentElement.classList.toggle('dark');
            localStorage.setItem('theme', document.documentElement.classList.contains('dark') ? 'dark' : 'light');
            updateThemeLabel();
        }
        window.addEventListener('storage', (e) => {
            if (e.key === 'theme') {
                document.documentElement.classList.toggle('dark', e.newValue === 'dark');
                updateThemeLabel();
            }
        });
        updateThemeLabel();

        <?php
            $decodedSubject = loadSubjectJson($id);
            $jsonContent = $decodedSubject
                ? json_encode($decodedSubject, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)
                : '{"flashcards": [], "quiz": [], "glossary": [], "overview": []}';
        ?>
        const subjectData = <?= $jsonContent ?>;
        const flashcardsDataPool = subjectData.flashcards || [];
        const rawJsonData = subjectData.quiz || [];
        let allQuizSuites = [];

        function prepareQuizData() {
            if (!Array.isArray(rawJsonData)) return;
            rawJsonData.forEach(item => {
                let steps = [];
                let spravne = Array.isArray(item.spravne_odpovedi) ? item.spravne_odpovedi : [1, 1, 1];
                if (item.qvestion) {
                    steps.push({
                        type: 'Hlavní otázka', question: item.qvestion,
                        options: [item.moznost1, item.moznost2, item.moznost3, item.moznost4].filter(Boolean),
                        correct: (spravne[0] || 1) - 1,
                        zdroj: item.zdroj_hlavni || "Neuvedeno"
                    });
                }
                if (item.subq1) {
                    steps.push({
                        type: 'Doplňující otázka 1', question: item.subq1,
                        options: [item.odpoved1sub1, item.odpoved2sub1, item.odpoved3sub1, item.odpoved4sub1].filter(Boolean),
                        correct: (spravne[1] || 1) - 1,
                        zdroj: item.zdroj_sub1 || "Neuvedeno"
                    });
                }
                if (item.subq2) {
                    steps.push({
                        type: 'Doplňující otázka 2', question: item.subq2,
                        options: [item.odpoved1sub2, item.odpoved2sub2, item.odpoved3sub2, item.odpoved4sub2].filter(Boolean),
                        correct: (spravne[2] || 1) - 1,
                        zdroj: item.zdroj_sub2 || "Neuvedeno"
                    });
                }
                if (steps.length > 0) {
                    allQuizSuites.push({
                        displayTopic: "Okruh",
                        steps: steps,
                        navazujici_otazky: item.navazujici_otazky || "",
                        navaznost_predmety: item.navaznost_predmety || ""
                    });
                }
            });
        }

        function renderGlossary() {
            const tbody = document.getElementById('glossary-tbody');
            const glossaryData = subjectData.glossary || [];
            if (glossaryData.length === 0) {
                tbody.innerHTML = '<tr><td colspan="4" class="text-center py-4 opacity-60">Slovník neobsahuje žádná data.</td></tr>';
                return;
            }
            tbody.innerHTML = glossaryData.map(item => `
                <tr class="hover:bg-black/5 dark:hover:bg-white/5 transition-colors">
                    <td class="px-4 py-4 font-bold">${item.term || ''}</td>
                    <td class="px-4 py-4 opacity-90">${item.definition || ''}</td>
                    <td class="px-4 py-4 opacity-70 text-sm">${item.context || ''}</td>
                    <td class="px-4 py-4 opacity-60 text-sm font-mono">${item.origin || ''}</td>
                </tr>`).join('');
        }

        function renderOverview() {
            const container = document.getElementById('overview-container');
            const overviewData = subjectData.overview || [];
            if (overviewData.length === 0) {
                container.innerHTML = '<div class="text-center p-8 app-card rounded-xl"><p class="opacity-60">Přehled témat neobsahuje žádná data.</p></div>';
                return;
            }
            container.innerHTML = overviewData.map(item => {
                let mediaHtml = '';
                if (item.reference_file) {
                    const file = item.reference_file.toLowerCase();
                    const baseFile = file.split('#')[0];
                    const path = `<?= htmlspecialchars($id) ?>/materialy/${item.reference_file}`;
                    if (baseFile.endsWith('.pdf')) {
                        mediaHtml = `
                            <div class="mt-5">
                                <iframe src="${path}" class="w-full h-[600px] border border-[color:var(--border-col)] rounded-lg shadow-inner bg-white" loading="lazy"></iframe>
                                <div class="mt-2 text-right">
                                    <a href="${path}" target="_blank" class="text-xs text-[color:var(--accent)] font-bold hover:underline">Otevřít PDF na nové kartě (${item.reference_file})</a>
                                </div>
                            </div>`;
                    } else if (baseFile.match(/\.(jpeg|jpg|png|gif|webp)$/i)) {
                        mediaHtml = `<div class="mt-5"><img src="${path}" alt="Náhled výňatku" class="max-w-full h-auto rounded-lg border border-[color:var(--border-col)] mx-auto"></div>`;
                    } else {
                        mediaHtml = `<div class="mt-5 p-4 app-card-alt rounded"><a href="${path}" target="_blank" class="text-[color:var(--accent)] font-bold hover:underline">Otevřít soubor: ${item.reference_file}</a></div>`;
                    }
                }
                return `
                    <details class="app-card rounded-xl shadow-sm mb-4 overflow-hidden group">
                        <summary class="font-bold text-lg p-5 cursor-pointer app-card-alt hover:opacity-90 list-none flex justify-between items-center">
                            <span>${item.topic || 'Téma'}</span>
                            <svg class="w-5 h-5 opacity-60 group-open:rotate-180 transition-transform shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                        </summary>
                        <div class="p-6 border-t border-[color:var(--border-col)] opacity-90 leading-relaxed text-base">
                            <p class="whitespace-pre-wrap">${item.summary || ''}</p>
                            ${mediaHtml}
                        </div>
                    </details>`;
            }).join('');
        }

        let currentFlashcards = [], currentCardIndex = 0, isCardFlipped = false;
        let currentQuizData = [], currentSuiteIndex = 0, currentStepIndex = 0, quizScore = 0, currentSuiteCorrect = true, hasAnsweredCurrent = false;

        function shuffleArray(arr) {
            let s = [...arr];
            for (let i = s.length - 1; i > 0; i--) {
                const j = Math.floor(Math.random() * (i + 1));
                [s[i], s[j]] = [s[j], s[i]];
            }
            return s;
        }

        function switchTab(tabId) {
            document.querySelectorAll('.tab-content').forEach(el => el.classList.remove('active'));
            document.querySelectorAll('.nav-tab-btn').forEach(el => el.classList.remove('active-tab'));
            document.getElementById(tabId).classList.add('active');
            document.getElementById(`tab-btn-${tabId}`).classList.add('active-tab');
        }

        function shuffleAndResetCards() {
            if (flashcardsDataPool.length === 0) return;
            currentFlashcards = shuffleArray(flashcardsDataPool);
            currentCardIndex = 0;
            isCardFlipped = false;
            document.getElementById('count-fc').innerText = currentFlashcards.length;
            renderCard();
        }
        function renderCard() {
            if (currentFlashcards.length === 0) return;
            const card = currentFlashcards[currentCardIndex];
            document.getElementById('card-question').innerText = card.q;
            document.getElementById('card-answer').innerText = card.a;
            document.getElementById('card-counter').innerText = `${currentCardIndex + 1} / ${currentFlashcards.length}`;
            const inner = document.getElementById('flashcard-inner');
            if (isCardFlipped) { inner.classList.remove('rotate-y-180'); isCardFlipped = false; }
        }
        function flipCard() {
            if (currentFlashcards.length === 0) return;
            const inner = document.getElementById('flashcard-inner');
            inner.classList.toggle('rotate-y-180');
            isCardFlipped = !isCardFlipped;
        }
        function nextCard() { if (currentFlashcards.length) { currentCardIndex = (currentCardIndex + 1) % currentFlashcards.length; renderCard(); } }
        function prevCard() { if (currentFlashcards.length) { currentCardIndex = (currentCardIndex - 1 + currentFlashcards.length) % currentFlashcards.length; renderCard(); } }

        function restartQuiz() {
            if (allQuizSuites.length === 0) return;
            currentSuiteIndex = 0; currentStepIndex = 0; quizScore = 0; currentSuiteCorrect = true;
            currentQuizData = shuffleArray(allQuizSuites).slice(0, Math.min(5, allQuizSuites.length));
            document.getElementById('quiz-result-container').classList.add('hidden');
            document.getElementById('quiz-question-container').classList.remove('hidden');
            renderQuiz();
        }
        function revealOptions() {
            if (!document.getElementById('quiz-typed-answer').value.trim()) return alert("Zkus nejprve zformulovat vlastní odpověď.");
            document.getElementById('quiz-typed-answer').disabled = true;
            document.getElementById('quiz-reveal-btn').classList.add('hidden');
            document.getElementById('quiz-options').classList.remove('hidden');
        }
        function renderQuiz() {
            if (currentQuizData.length === 0) return;
            const suite = currentQuizData[currentSuiteIndex];
            const step = suite.steps[currentStepIndex];
            document.getElementById('quiz-type-answer-container').classList.remove('hidden');
            document.getElementById('quiz-typed-answer').value = '';
            document.getElementById('quiz-typed-answer').disabled = false;
            document.getElementById('quiz-reveal-btn').classList.remove('hidden');
            document.getElementById('quiz-options').classList.add('hidden');
            document.getElementById('quiz-question').innerText = step.question;
            document.getElementById('quiz-progress').innerText = `Otázka ${currentSuiteIndex + 1} z ${currentQuizData.length}`;
            document.getElementById('quiz-topic').innerText = `${suite.displayTopic} (${step.type})`;
            document.getElementById('quiz-score').innerText = `Skóre: ${quizScore}`;

            const optionsContainer = document.getElementById('quiz-options');
            optionsContainer.innerHTML = '';
            const shuffledOptions = shuffleArray(step.options.map((opt, i) => ({ text: opt, originalIndex: i })));
            shuffledOptions.forEach(optObj => {
                const btn = document.createElement('button');
                btn.className = 'w-full text-left p-4 rounded-lg quiz-option font-medium';
                btn.innerText = optObj.text;
                btn.onclick = () => selectQuizAnswer(optObj.originalIndex, step.correct, shuffledOptions);
                optionsContainer.appendChild(btn);
            });
            const feedback = document.getElementById('quiz-feedback');
            feedback.className = 'mt-6 p-4 rounded-lg hidden text-center font-bold';
            document.getElementById('quiz-next-btn').classList.add('hidden');
            hasAnsweredCurrent = false;
        }
        function selectQuizAnswer(selIdx, corIdx, opts) {
            if (hasAnsweredCurrent) return;
            hasAnsweredCurrent = true;
            const isCorrect = selIdx === corIdx;
            if (!isCorrect) currentSuiteCorrect = false;
            const buttons = document.getElementById('quiz-options').children;
            for (let i = 0; i < buttons.length; i++) {
                buttons[i].disabled = true;
                buttons[i].classList.remove('quiz-option');
                if (opts[i].originalIndex === corIdx) buttons[i].classList.add('quiz-correct');
                else if (opts[i].originalIndex === selIdx && !isCorrect) buttons[i].classList.add('quiz-incorrect');
                else buttons[i].classList.add('opacity-50', 'app-card-alt');
            }
            const suite = currentQuizData[currentSuiteIndex];
            const isLast = currentStepIndex === suite.steps.length - 1;
            const feedback = document.getElementById('quiz-feedback');
            feedback.classList.remove('hidden');
            let extra = `<div class="mt-3 text-sm text-left font-normal border-t border-current/20 pt-2"><strong>Zdroj:</strong> ${suite.steps[currentStepIndex].zdroj}</div>`;
            if (isLast && (suite.navazujici_otazky || suite.navaznost_predmety)) {
                extra += `<div class="mt-2 text-sm text-left font-normal">${suite.navazujici_otazky ? `<strong>Další dotazy:</strong> ${suite.navazujici_otazky}<br>` : ''}${suite.navaznost_predmety ? `<strong>Souvislosti:</strong> ${suite.navaznost_predmety}` : ''}</div>`;
            }
            feedback.classList.add(isCorrect ? 'quiz-feedback-correct' : 'quiz-feedback-incorrect');
            feedback.innerHTML = (isCorrect ? (isLast ? 'Správně! Okruh zvládnut.' : 'Správně! Pokračujeme doplňující otázkou.') : 'Špatně. Správná odpověď je zvýrazněna zeleně.') + extra;
            const nextBtn = document.getElementById('quiz-next-btn');
            nextBtn.innerText = !isLast ? 'Další doplňující otázka ->' : (currentSuiteIndex === currentQuizData.length - 1 ? 'Zobrazit výsledky' : 'Další okruh ->');
            nextBtn.classList.remove('hidden');
        }
        function nextQuizQuestion() {
            const suite = currentQuizData[currentSuiteIndex];
            if (currentStepIndex < suite.steps.length - 1) {
                currentStepIndex++; renderQuiz();
            } else {
                if (currentSuiteCorrect) quizScore++;
                currentSuiteIndex++; currentStepIndex = 0; currentSuiteCorrect = true;
                if (currentSuiteIndex >= currentQuizData.length) {
                    document.getElementById('quiz-question-container').classList.add('hidden');
                    document.getElementById('quiz-result-container').classList.remove('hidden');
                    document.getElementById('final-score').innerText = quizScore;
                    document.getElementById('total-questions').innerText = currentQuizData.length;
                } else renderQuiz();
            }
        }

        window.onload = function() {
            prepareQuizData();
            renderGlossary();
            renderOverview();
            if (flashcardsDataPool.length > 0) shuffleAndResetCards();
            if (allQuizSuites.length > 0) restartQuiz();
        };
    </script>
</body>
</html>
