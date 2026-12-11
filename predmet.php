<?php
require_once __DIR__ . '/config_loader.php';
$config = loadAppConfig();

$id = isset($_GET['id']) ? preg_replace('/[^a-zA-Z0-9_-]/', '', $_GET['id']) : '';

if (!$id || !is_dir(__DIR__ . '/' . $id)) {
    die("<!DOCTYPE html><html lang='cs'><head><meta charset='UTF-8'><title>Chyba</title><link href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css' rel='stylesheet'></head><body class='d-flex align-items-center justify-content-center min-vh-100'><div class='text-center'><h1 class='h3 fw-bold mb-3'>Předmět nenalezen</h1><a href='index.php' class='btn btn-danger'>Zpět na přehled</a></div></body></html>");
}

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
$contentDir = $subjectDir . '/content';

// Hromadné stažení ZIP ze složky materialy/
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

// Načtení multimédií ze složky <predmet>/content/
$videoFiles = [];
$audioFiles = [];
$imageFiles = [];
$otherContentFiles = [];

if (is_dir($contentDir)) {
    $entries = array_diff(scandir($contentDir), ['.', '..']);
    sort($entries, SORT_NATURAL | SORT_FLAG_CASE);
    foreach ($entries as $f) {
        if ($f === '.gitkeep' || $f === 'README.txt') continue;
        if (!is_file($contentDir . '/' . $f)) continue;
        $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
        if (in_array($ext, ['mp4', 'webm', 'ogv', 'mov'])) {
            $videoFiles[] = $f;
        } elseif (in_array($ext, ['mp3', 'm4a', 'wav', 'ogg', 'flac'])) {
            $audioFiles[] = $f;
        } elseif (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'])) {
            $imageFiles[] = $f;
        } else {
            $otherContentFiles[] = $f;
        }
    }
}
$mediaTotal = count($videoFiles) + count($audioFiles) + count($imageFiles) + count($otherContentFiles);

$decodedSubject = loadSubjectJson($id);
$jsonContent = $decodedSubject
    ? json_encode($decodedSubject, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)
    : '{"flashcards": [], "quiz": [], "glossary": [], "overview": []}';
?>
<!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($subjectDisplayName) ?> – <?= htmlspecialchars($config['app_title']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <?= renderThemeInitScript($config) ?>
</head>
<body class="d-flex flex-column min-vh-100">

    <header class="site-header sticky-top py-3">
        <div class="container" style="max-width: 1000px;">
            <div class="d-flex justify-content-between align-items-center gap-3">
                <div class="min-w-0">
                    <a href="index.php" class="small opacity-75 d-block">&larr; Zpět na rozcestník</a>
                    <div class="site-title fs-5 text-truncate"><?= htmlspecialchars($subjectDisplayName) ?></div>
                </div>
                <?= renderSettingsGearWidget() ?>
            </div>
        </div>
    </header>

    <main class="container py-4 flex-grow-1" style="max-width: 1000px;">

        <nav class="study-tabs" role="tablist">
            <button onclick="switchTab('flashcards')" id="tab-btn-flashcards" class="study-tab-btn active">Kartičky (<span id="count-fc">0</span>)</button>
            <button onclick="switchTab('quiz')" id="tab-btn-quiz" class="study-tab-btn">Kvíz</button>
            <button onclick="switchTab('questions')" id="tab-btn-questions" class="study-tab-btn">Přehled</button>
            <button onclick="switchTab('glossary')" id="tab-btn-glossary" class="study-tab-btn">Slovník</button>
            <button onclick="switchTab('media')" id="tab-btn-media" class="study-tab-btn">Média (<?= $mediaTotal ?>)</button>
            <button onclick="switchTab('materials')" id="tab-btn-materials" class="study-tab-btn">Materiály</button>
        </nav>

        <!-- KARTIČKY -->
        <section id="flashcards" class="tab-pane-box active">
            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                <h1 class="section-heading mb-0 border-0 pb-0">Studijní kartičky</h1>
                <button onclick="shuffleAndResetCards()" class="btn-subtle btn-sm">Zamíchat kartičky</button>
            </div>

            <div class="fc-stage mb-4" onclick="flipCard()">
                <div id="flashcard-inner" class="fc-card">
                    <div class="fc-face fc-front">
                        <div class="mono-tag mb-2">OTÁZKA</div>
                        <div id="card-question" class="fs-5 fw-semibold">Žádné kartičky v data.json</div>
                        <div class="mono-tag mt-4 opacity-75">KLIKNI PRO OTOČENÍ</div>
                    </div>
                    <div class="fc-face fc-back">
                        <div class="mono-tag accent-text fw-bold mb-2">ODPOVĚĎ</div>
                        <div id="card-answer" class="fs-6">-</div>
                    </div>
                </div>
            </div>

            <div class="d-flex justify-content-center align-items-center gap-3">
                <button onclick="prevCard()" class="btn-subtle">&larr; Předchozí</button>
                <span id="card-counter" class="mono-tag fw-bold">0 / 0</span>
                <button onclick="nextCard()" class="btn-subtle">Další &rarr;</button>
            </div>
        </section>

        <!-- KVÍZ -->
        <section id="quiz" class="tab-pane-box">
            <div class="panel-box" style="max-width: 780px; margin: 0 auto;">
                <div id="quiz-question-container">
                    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                        <div>
                            <span class="mono-tag d-block" id="quiz-progress">Otázka 0 z 0</span>
                            <span class="small muted-text" id="quiz-topic">Téma</span>
                        </div>
                        <span class="mono-tag fw-bold" id="quiz-score">Skóre: 0</span>
                    </div>

                    <h2 id="quiz-question" class="h5 fw-bold mb-4">Kvíz neobsahuje žádná data.</h2>

                    <div id="quiz-type-answer-container" class="note-box mb-4 d-none">
                        <label for="quiz-typed-answer" class="small fw-bold d-block mb-2">Tvá odpověď (vlastními slovy):</label>
                        <textarea id="quiz-typed-answer" rows="3" class="form-control app-input mb-3" placeholder="Nejprve zkus zformulovat odpověď bez nápovědy..."></textarea>
                        <button id="quiz-reveal-btn" onclick="revealOptions()" class="btn-accent btn-sm">Zkontrolovat a zobrazit možnosti</button>
                    </div>

                    <div id="quiz-options" class="d-none"></div>
                    <div id="quiz-feedback" class="quiz-feedback-box d-none"></div>
                    <button id="quiz-next-btn" onclick="nextQuizQuestion()" class="btn-accent mt-3 w-100 d-none">Další</button>
                </div>

                <div id="quiz-result-container" class="d-none text-center py-4">
                    <h2 class="h3 fw-bold mb-3">Kvíz dokončen!</h2>
                    <div class="note-box d-inline-block px-5 py-3 mb-4">
                        <div class="small muted-text">Tvé konečné skóre</div>
                        <div class="fs-2 fw-bold accent-text"><span id="final-score">0</span> / <span id="total-questions">0</span></div>
                    </div>
                    <div>
                        <button onclick="restartQuiz()" class="btn-accent">Zkusit znovu</button>
                    </div>
                </div>
            </div>
        </section>

        <!-- PŘEHLED OTÁZEK -->
        <section id="questions" class="tab-pane-box">
            <h2 class="section-heading">Přehled témat</h2>
            <div id="overview-container"></div>
        </section>

        <!-- SLOVNÍK -->
        <section id="glossary" class="tab-pane-box">
            <h2 class="section-heading">Slovník pojmů</h2>
            <div class="table-responsive">
                <table class="table app-table small">
                    <thead>
                        <tr>
                            <th>Termín / Zkratka</th>
                            <th>Význam / Definice</th>
                            <th>Kontext</th>
                            <th>Původ</th>
                        </tr>
                    </thead>
                    <tbody id="glossary-tbody"></tbody>
                </table>
            </div>
        </section>

        <!-- MULTIMÉDIA (ze složky <predmet>/content/) -->
        <section id="media" class="tab-pane-box">
            <h2 class="section-heading">Multimediální materiály (content/)</h2>

            <?php if ($mediaTotal === 0): ?>
                <div class="note-box small">
                    <strong>Složka <code><?= htmlspecialchars($id) ?>/content/</code> zatím neobsahuje žádná média.</strong><br>
                    <span class="muted-text">Stačí do ní nahrát video (<code>.mp4</code>, <code>.webm</code>), audio (<code>.mp3</code>, <code>.m4a</code>, <code>.wav</code>) nebo obrázky/schémata (<code>.png</code>, <code>.jpg</code>, <code>.webp</code>, <code>.svg</code>) a zobrazí se zde automaticky.</span>
                </div>
            <?php else: ?>
                <div class="d-flex flex-column gap-4">
                    <?php if (!empty($videoFiles)): ?>
                        <div>
                            <div class="section-kicker">Video záznamy</div>
                            <div class="row g-4">
                                <?php foreach ($videoFiles as $vf): ?>
                                    <div class="col-lg-6">
                                        <div class="small fw-bold mb-1"><?= htmlspecialchars($vf) ?></div>
                                        <div class="ratio ratio-16x9 bg-black">
                                            <video controls preload="metadata">
                                                <source src="<?= htmlspecialchars($id . '/content/' . rawurlencode($vf)) ?>">
                                            </video>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($audioFiles)): ?>
                        <div>
                            <div class="section-kicker">Audio nahrávky</div>
                            <div class="row g-3">
                                <?php foreach ($audioFiles as $af): ?>
                                    <div class="col-md-6">
                                        <div class="note-box">
                                            <div class="small fw-bold mb-2"><?= htmlspecialchars($af) ?></div>
                                            <audio controls preload="metadata" class="w-100">
                                                <source src="<?= htmlspecialchars($id . '/content/' . rawurlencode($af)) ?>">
                                            </audio>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($imageFiles)): ?>
                        <div>
                            <div class="section-kicker">Obrázky a schémata</div>
                            <div class="row g-3">
                                <?php foreach ($imageFiles as $img): ?>
                                    <?php $imgUrl = htmlspecialchars($id . '/content/' . rawurlencode($img)); ?>
                                    <div class="col-sm-6 col-lg-4">
                                        <div class="note-box h-100 d-flex flex-column justify-content-between">
                                            <a href="<?= $imgUrl ?>" target="_blank" title="Otevřít v plném rozlišení">
                                                <img src="<?= $imgUrl ?>" alt="<?= htmlspecialchars($img) ?>" class="img-fluid mb-2" style="max-height: 220px; width: 100%; object-fit: contain;" loading="lazy">
                                            </a>
                                            <div class="small muted-text text-truncate"><?= htmlspecialchars($img) ?></div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($otherContentFiles)): ?>
                        <div>
                            <div class="section-kicker">Ostatní soubory v content/</div>
                            <div class="panel-box">
                                <?php foreach ($otherContentFiles as $of): ?>
                                    <a href="<?= htmlspecialchars($id . '/content/' . rawurlencode($of)) ?>" target="_blank" class="subject-link">
                                        <span><?= htmlspecialchars($of) ?></span>
                                        <span class="mono-tag">Otevřít &rarr;</span>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </section>

        <!-- MATERIÁLY (ze složky <predmet>/materialy/) -->
        <section id="materials" class="tab-pane-box">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                <h2 class="section-heading mb-0 border-0 pb-0">Studijní materiály (materialy/)</h2>
                <form method="POST" action="">
                    <input type="hidden" name="download_zip" value="1">
                    <button type="submit" class="btn-accent btn-sm">Stáhnout vše (ZIP)</button>
                </form>
            </div>
            <div class="panel-box">
                <?php
                if (is_dir($materialyDir)) {
                    $files = array_diff(scandir($materialyDir), ['.', '..', '.gitkeep']);
                    $hasFiles = false;
                    foreach ($files as $file) {
                        if (is_file($materialyDir . '/' . $file)) {
                            $hasFiles = true;
                            echo '<a href="' . htmlspecialchars($id . '/materialy/' . rawurlencode($file)) . '" target="_blank" class="subject-link">';
                            echo '<span>' . htmlspecialchars($file) . '</span>';
                            echo '<span class="mono-tag">Otevřít &rarr;</span>';
                            echo '</a>';
                        }
                    }
                    if (!$hasFiles) {
                        echo '<p class="small muted-text mb-0">Složka materialy/ je prázdná.</p>';
                    }
                } else {
                    echo '<p class="small muted-text mb-0">Složka materialy/ pro tento předmět neexistuje.</p>';
                }
                ?>
            </div>
        </section>

    </main>

    <footer class="site-footer py-3 text-center">
        <div class="container"><?= htmlspecialchars($config['footer_text'] ?: $config['app_title']) ?></div>
    </footer>

    <script src="theme.js?v=2"></script>
    <script>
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
                tbody.innerHTML = '<tr><td colspan="4" class="text-center muted-text py-3">Slovník neobsahuje žádná data.</td></tr>';
                return;
            }
            tbody.innerHTML = glossaryData.map(item => `
                <tr>
                    <td><strong>${item.term || ''}</strong></td>
                    <td>${item.definition || ''}</td>
                    <td class="muted-text">${item.context || ''}</td>
                    <td class="mono-tag">${item.origin || ''}</td>
                </tr>`).join('');
        }

        function renderOverview() {
            const container = document.getElementById('overview-container');
            const overviewData = subjectData.overview || [];
            if (overviewData.length === 0) {
                container.innerHTML = '<div class="note-box small muted-text">Přehled témat neobsahuje žádná data.</div>';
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
                            <div class="mt-3">
                                <iframe src="${path}" class="w-100 bg-white border" style="height: 580px;" loading="lazy"></iframe>
                                <div class="text-end mt-1">
                                    <a href="${path}" target="_blank" class="small accent-text fw-bold">Otevřít PDF na nové kartě (${item.reference_file})</a>
                                </div>
                            </div>`;
                    } else if (baseFile.match(/\.(jpeg|jpg|png|gif|webp|svg)$/i)) {
                        mediaHtml = `<div class="mt-3 text-center"><img src="${path}" alt="Náhled výňatku" class="img-fluid border"></div>`;
                    } else {
                        mediaHtml = `<div class="mt-3 note-box"><a href="${path}" target="_blank" class="accent-text fw-bold">Otevřít soubor: ${item.reference_file}</a></div>`;
                    }
                }
                return `
                    <details class="overview-item">
                        <summary>
                            <span>${item.topic || 'Téma'}</span>
                            <span class="mono-tag">[+/-]</span>
                        </summary>
                        <div class="pt-3 small" style="white-space: pre-wrap;">${item.summary || ''}</div>
                        ${mediaHtml}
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
            document.querySelectorAll('.tab-pane-box').forEach(el => el.classList.remove('active'));
            document.querySelectorAll('.study-tab-btn').forEach(el => el.classList.remove('active'));
            document.getElementById(tabId).classList.add('active');
            document.getElementById('tab-btn-' + tabId).classList.add('active');
        }

        function shuffleAndResetCards() {
            if (flashcardsDataPool.length === 0) return;
            currentFlashcards = shuffleArray(flashcardsDataPool);
            currentCardIndex = 0;
            isCardFlipped = false;
            document.getElementById('count-fc').textContent = currentFlashcards.length;
            renderCard();
        }
        function renderCard() {
            if (currentFlashcards.length === 0) return;
            const card = currentFlashcards[currentCardIndex];
            document.getElementById('card-question').textContent = card.q;
            document.getElementById('card-answer').textContent = card.a;
            document.getElementById('card-counter').textContent = `${currentCardIndex + 1} / ${currentFlashcards.length}`;
            const inner = document.getElementById('flashcard-inner');
            if (isCardFlipped) { inner.classList.remove('flipped'); isCardFlipped = false; }
        }
        function flipCard() {
            if (currentFlashcards.length === 0) return;
            document.getElementById('flashcard-inner').classList.toggle('flipped');
            isCardFlipped = !isCardFlipped;
        }
        function nextCard() { if (currentFlashcards.length) { currentCardIndex = (currentCardIndex + 1) % currentFlashcards.length; renderCard(); } }
        function prevCard() { if (currentFlashcards.length) { currentCardIndex = (currentCardIndex - 1 + currentFlashcards.length) % currentFlashcards.length; renderCard(); } }

        function restartQuiz() {
            if (allQuizSuites.length === 0) return;
            currentSuiteIndex = 0; currentStepIndex = 0; quizScore = 0; currentSuiteCorrect = true;
            currentQuizData = shuffleArray(allQuizSuites).slice(0, Math.min(5, allQuizSuites.length));
            document.getElementById('quiz-result-container').classList.add('d-none');
            document.getElementById('quiz-question-container').classList.remove('d-none');
            renderQuiz();
        }
        function revealOptions() {
            if (!document.getElementById('quiz-typed-answer').value.trim()) {
                return alert("Zkus nejprve zformulovat vlastní odpověď.");
            }
            document.getElementById('quiz-typed-answer').disabled = true;
            document.getElementById('quiz-reveal-btn').classList.add('d-none');
            document.getElementById('quiz-options').classList.remove('d-none');
        }
        function renderQuiz() {
            if (currentQuizData.length === 0) return;
            const suite = currentQuizData[currentSuiteIndex];
            const step = suite.steps[currentStepIndex];

            document.getElementById('quiz-type-answer-container').classList.remove('d-none');
            document.getElementById('quiz-typed-answer').value = '';
            document.getElementById('quiz-typed-answer').disabled = false;
            document.getElementById('quiz-reveal-btn').classList.remove('d-none');
            document.getElementById('quiz-options').classList.add('d-none');

            document.getElementById('quiz-question').textContent = step.question;
            document.getElementById('quiz-progress').textContent = `Otázka ${currentSuiteIndex + 1} z ${currentQuizData.length}`;
            document.getElementById('quiz-topic').textContent = `${suite.displayTopic} (${step.type})`;
            document.getElementById('quiz-score').textContent = `Skóre: ${quizScore}`;

            const optionsContainer = document.getElementById('quiz-options');
            optionsContainer.innerHTML = '';
            const shuffledOptions = shuffleArray(step.options.map((opt, i) => ({ text: opt, originalIndex: i })));
            shuffledOptions.forEach(optObj => {
                const btn = document.createElement('button');
                btn.className = 'quiz-opt-btn';
                btn.textContent = optObj.text;
                btn.onclick = () => selectQuizAnswer(optObj.originalIndex, step.correct, shuffledOptions);
                optionsContainer.appendChild(btn);
            });

            const fb = document.getElementById('quiz-feedback');
            fb.className = 'quiz-feedback-box d-none';
            document.getElementById('quiz-next-btn').classList.add('d-none');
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
                if (opts[i].originalIndex === corIdx) buttons[i].classList.add('is-correct');
                else if (opts[i].originalIndex === selIdx && !isCorrect) buttons[i].classList.add('is-wrong');
                else buttons[i].style.opacity = '0.55';
            }

            const suite = currentQuizData[currentSuiteIndex];
            const isLast = currentStepIndex === suite.steps.length - 1;
            const fb = document.getElementById('quiz-feedback');
            fb.classList.remove('d-none');
            fb.classList.add(isCorrect ? 'is-correct' : 'is-wrong');

            let extra = `<div class="small mt-2 pt-2 border-top"><strong>Zdroj:</strong> ${suite.steps[currentStepIndex].zdroj}</div>`;
            if (isLast && (suite.navazujici_otazky || suite.navaznost_predmety)) {
                extra += `<div class="small mt-1">${suite.navazujici_otazky ? `<strong>Další dotazy:</strong> ${suite.navazujici_otazky}<br>` : ''}${suite.navaznost_predmety ? `<strong>Souvislosti:</strong> ${suite.navaznost_predmety}` : ''}</div>`;
            }
            fb.innerHTML = (isCorrect ? (isLast ? '<strong>Výborně!</strong> Okruh zvládnut.' : '<strong>Správně!</strong> Pokračujeme doplňující otázkou.') : '<strong>Špatně.</strong> Správná odpověď je zvýrazněna zeleně.') + extra;

            const nextBtn = document.getElementById('quiz-next-btn');
            nextBtn.textContent = !isLast ? 'Další doplňující otázka ->' : (currentSuiteIndex === currentQuizData.length - 1 ? 'Zobrazit výsledky' : 'Další okruh ->');
            nextBtn.classList.remove('d-none');
        }
        function nextQuizQuestion() {
            const suite = currentQuizData[currentSuiteIndex];
            if (currentStepIndex < suite.steps.length - 1) {
                currentStepIndex++;
                renderQuiz();
            } else {
                if (currentSuiteCorrect) quizScore++;
                currentSuiteIndex++;
                currentStepIndex = 0;
                currentSuiteCorrect = true;
                if (currentSuiteIndex >= currentQuizData.length) {
                    document.getElementById('quiz-question-container').classList.add('d-none');
                    document.getElementById('quiz-result-container').classList.remove('d-none');
                    document.getElementById('final-score').textContent = quizScore;
                    document.getElementById('total-questions').textContent = currentQuizData.length;
                } else {
                    renderQuiz();
                }
            }
        }

        window.addEventListener('load', function() {
            prepareQuizData();
            renderGlossary();
            renderOverview();
            if (flashcardsDataPool.length > 0) shuffleAndResetCards();
            if (allQuizSuites.length > 0) restartQuiz();
        });
    </script>
</body>
</html>
