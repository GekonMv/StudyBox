<?php
session_start();
require_once __DIR__ . '/config_loader.php';
$config = loadAppConfig();

if (isset($_GET['start'])) {
    $_SESSION['ai_pokusy'] = 0;
    header("Location: simulace.php");
    exit;
}

$maxTopics = (int)($config['simulation']['max_topics'] ?? 3);
$speechLang = $config['language'] ?? 'cs-CZ';

$availableData = [];
$groupNames = [];

foreach ($config['groups'] as $group) {
    $gName = $group['name'] ?? 'Předměty';
    $groupNames[] = $gName;

    foreach (($group['subjects'] ?? []) as $subj) {
        $kod = $subj['id'] ?? '';
        $nazev = $subj['name'] ?? $kod;
        $decoded = loadSubjectJson($kod);
        if (!$decoded) continue;

        $topics = [];
        if (!empty($decoded['oral_exam']) && is_array($decoded['oral_exam'])) {
            foreach ($decoded['oral_exam'] as $item) {
                $topics[] = [
                    'topic' => $item['topic'] ?? 'Téma',
                    'rubric' => $item['context_and_rubric'] ?? '',
                    'concepts' => $item['key_concepts'] ?? [],
                    'examples' => $item['practical_examples'] ?? [],
                    'typical_questions' => $item['typical_questions'] ?? []
                ];
            }
        } elseif (!empty($decoded['overview']) && is_array($decoded['overview'])) {
            foreach ($decoded['overview'] as $item) {
                $topics[] = [
                    'topic' => $item['topic'] ?? 'Téma',
                    'rubric' => $item['summary'] ?? '',
                    'concepts' => [],
                    'examples' => [],
                    'typical_questions' => []
                ];
            }
        }

        if (count($topics) > 0) {
            $availableData[$kod] = [
                'kod' => $kod,
                'nazev' => $nazev,
                'okruh' => $gName,
                'has_rubric' => !empty($decoded['oral_exam']),
                'topics' => $topics
            ];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AI Simulace – <?= htmlspecialchars($config['app_title']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <?= renderThemeInitScript($config) ?>
</head>
<body class="d-flex flex-column min-vh-100">

    <header class="site-header sticky-top py-3">
        <div class="container" style="max-width: 1140px;">
            <div class="d-flex justify-content-between align-items-center gap-3">
                <div class="min-w-0">
                    <a href="index.php" class="small opacity-75 d-block">&larr; Zpět na rozcestník</a>
                    <div class="site-title fs-5 text-truncate">AI Simulace zkoušky</div>
                </div>
                <?= renderSettingsGearWidget() ?>
            </div>
        </div>
    </header>

    <main id="main-wrapper" class="container py-4 flex-grow-1" style="max-width: 960px;">
        <?php if (empty($availableData)): ?>
            <div class="note-box accent-text fw-bold text-center">
                Nebyla nalezena žádná témata (oral_exam ani overview) v souborech data.json.
            </div>
        <?php else: ?>

            <!-- NASTAVENÍ ZKOUŠKY -->
            <section id="setup-container" class="panel-box">
                <div class="section-kicker">Konfigurace</div>
                <h1 class="section-heading">Nastavení AI zkoušejícího</h1>

                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <label for="sel-osobnost" class="small fw-bold d-block mb-1">Osobnost zkoušejícího</label>
                        <select id="sel-osobnost" class="form-select app-select">
                            <option value="Přátelský, podporující, hledá, co student ví, a pomáhá navést na správnou cestu.">Přátelský pedagog</option>
                            <option value="Neutrální, věcný, profesionální, stručný." selected>Neutrální zkoušející</option>
                            <option value="Velmi přísný detailista, chytá za slovo, nekompromisní, upozorňuje na každou chybu.">Přísný drtič</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label for="sel-obtiznost" class="small fw-bold d-block mb-1">Obtížnost hodnocení</label>
                        <select id="sel-obtiznost" class="form-select app-select">
                            <option value="Mírná (stačí obecné pochopení problematiky)">Mírná (Základ)</option>
                            <option value="Standardní (vyžaduje dobré pochopení a základní pojmy)" selected>Standardní</option>
                            <option value="Vysoká (vyžaduje absolutní expertízu, přesné názvosloví a praktické detaily)">Vysoká (Expertní úroveň)</option>
                        </select>
                    </div>
                </div>

                <!-- Doplňkové volby: Nápověda + Časomíra -->
                <div class="note-box mb-4">
                    <div class="row g-3 align-items-center">
                        <div class="col-md-6">
                            <label class="d-flex align-items-start gap-2 small" style="cursor: pointer;">
                                <input type="checkbox" id="opt-help" class="mt-1">
                                <span>
                                    <strong>Povolit nápovědu</strong><br>
                                    <span class="muted-text">Boční panel s materiály aktuálního předmětu</span>
                                </span>
                            </label>
                        </div>
                        <div class="col-md-6 d-flex align-items-center justify-content-between gap-2">
                            <label class="d-flex align-items-start gap-2 small" style="cursor: pointer;">
                                <input type="checkbox" id="opt-timer" onchange="document.getElementById('opt-timer-mins').disabled = !this.checked" class="mt-1">
                                <span>
                                    <strong>Časomíra</strong><br>
                                    <span class="muted-text">Odpočet na každé téma</span>
                                </span>
                            </label>
                            <select id="opt-timer-mins" disabled class="form-select form-select-sm app-select" style="width: auto;">
                                <option value="5">5 min</option>
                                <option value="10" selected>10 min</option>
                                <option value="15">15 min</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Výběr předmětů -->
                <div class="mb-4">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="small fw-bold">Předměty pro vlastní výběr (<span id="selected-count" class="accent-text">0</span> / <?= $maxTopics ?>)</span>
                        <button type="button" onclick="clearSubjects()" class="btn-subtle btn-sm py-0">Zrušit výběr</button>
                    </div>
                    <?php
                        $gCol = count($config['groups']) === 1 ? 'col-12' : (count($config['groups']) === 2 ? 'col-md-6' : 'col-md-4');
                    ?>
                    <div class="row g-3">
                        <?php foreach ($config['groups'] as $group): ?>
                            <div class="<?= $gCol ?>">
                                <div class="note-box h-100">
                                    <div class="section-kicker mb-2"><?= htmlspecialchars($group['name'] ?? 'Předměty') ?></div>
                                    <div class="d-flex flex-column gap-2">
                                        <?php foreach (($group['subjects'] ?? []) as $subj): ?>
                                            <?php $kod = $subj['id'] ?? ''; $isAvail = isset($availableData[$kod]); ?>
                                            <label class="d-flex align-items-start gap-2 small <?= $isAvail ? '' : 'opacity-50' ?>" style="<?= $isAvail ? 'cursor:pointer;' : 'cursor:not-allowed;' ?>">
                                                <input type="checkbox" name="subject_cb" value="<?= htmlspecialchars($kod) ?>" onchange="updateSubjectLimit()" class="mt-1" <?= $isAvail ? '' : 'disabled data-unavailable="1"' ?>>
                                                <span>
                                                    <strong><?= htmlspecialchars($subj['name'] ?? $kod) ?></strong>
                                                    <?php if ($isAvail && $availableData[$kod]['has_rubric']): ?>
                                                        <span class="badge-ai-plus ms-1" title="Obsahuje rozšířenou osnovu oral_exam">AI+</span>
                                                    <?php endif; ?>
                                                </span>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-md-6">
                        <button onclick="startExam('random')" class="btn-accent w-100 py-3">
                            Náhodná simulace<br>
                            <small class="fw-normal opacity-75">Vylosuje až <?= $maxTopics ?> témata napříč dostupnými okruhy</small>
                        </button>
                    </div>
                    <div class="col-md-6">
                        <button onclick="startExam('custom')" class="btn-subtle w-100 py-3">
                            Procvičit vybrané předměty<br>
                            <small class="fw-normal muted-text">1 téma z každého zaškrtnutého předmětu</small>
                        </button>
                    </div>
                </div>
            </section>

            <!-- CHAT + BOČNÍ NÁPOVĚDA -->
            <div id="exam-layout" class="row g-4 d-none">
                <div id="chat-col" class="col-12">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                        <div>
                            <div class="section-kicker mb-0" id="progress-indicator">Téma 1</div>
                            <div class="fw-bold">Zkoušející &middot; <span id="subject-badge" class="accent-text">...</span></div>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <span id="timer-display" class="timer-badge d-none">10:00</span>
                            <button id="help-toggle-btn" onclick="toggleHelpAside()" class="btn-subtle btn-sm d-none">Nápověda</button>
                        </div>
                    </div>

                    <div id="chat-history" class="chat-log"></div>

                    <div id="chat-input-area" class="pt-3">
                        <div class="d-flex gap-2">
                            <button id="mic-btn" onclick="toggleDictation()" class="btn-subtle btn-mic" title="Diktovat hlasem (Chrome/Edge)">Mic</button>
                            <textarea id="student-answer" rows="2" class="form-control app-input" placeholder="Napiš nebo nadiktuj svou odpověď... (Enter odešle)"></textarea>
                            <button id="submit-btn" onclick="submitAnswer()" class="btn-accent">Odeslat</button>
                        </div>
                    </div>
                </div>

                <aside id="help-aside" class="col-lg-5 d-none">
                    <div class="d-flex justify-content-between align-items-center pb-2 mb-2 border-bottom">
                        <span class="small fw-bold">Nápověda – <span id="help-subject-title">...</span></span>
                        <button onclick="toggleHelpAside()" class="btn-subtle btn-sm py-0">Zavřít</button>
                    </div>
                    <iframe id="help-iframe" src="about:blank" class="w-100 border-0 bg-white" style="height: 520px;"></iframe>
                </aside>
            </div>

        <?php endif; ?>
    </main>

    <footer class="site-footer py-3 text-center">
        <div class="container"><?= htmlspecialchars($config['footer_text'] ?: $config['app_title']) ?></div>
    </footer>

    <script src="theme.js?v=2"></script>
    <script>
        const MAX_SUBJECTS = <?= $maxTopics ?>;
        const SPEECH_LANG = <?= json_encode($speechLang) ?>;
        const allSubjectsData = <?= json_encode($availableData, JSON_UNESCAPED_UNICODE) ?>;
        const groupNames = <?= json_encode($groupNames, JSON_UNESCAPED_UNICODE) ?>;

        function updateSubjectLimit() {
            const allCbs = Array.from(document.querySelectorAll('input[name="subject_cb"]:not([data-unavailable="1"])'));
            const checkedCount = allCbs.filter(cb => cb.checked).length;
            document.getElementById('selected-count').textContent = checkedCount;
            allCbs.forEach(cb => {
                if (!cb.checked) {
                    cb.disabled = checkedCount >= MAX_SUBJECTS;
                    cb.closest('label').classList.toggle('opacity-50', checkedCount >= MAX_SUBJECTS);
                }
            });
        }
        function clearSubjects() {
            document.querySelectorAll('input[name="subject_cb"]').forEach(cb => cb.checked = false);
            updateSubjectLimit();
        }

        let examQueue = [], currentIndex = 0, currentTurn = 0, topicHistory = [];
        let zvolenaOsobnost = '', zvolenaObtiznost = '';
        let helpEnabled = false, timerEnabled = false, timerMinutes = 10, timerInterval = null, secondsLeft = 0;

        const chatHistory = document.getElementById('chat-history');
        const answerInput = document.getElementById('student-answer');

        function shuffle(arr) { return [...arr].sort(() => Math.random() - 0.5); }

        function startExam(mode) {
            zvolenaOsobnost = document.getElementById('sel-osobnost').value;
            zvolenaObtiznost = document.getElementById('sel-obtiznost').value;
            helpEnabled = document.getElementById('opt-help').checked;
            timerEnabled = document.getElementById('opt-timer').checked;
            timerMinutes = parseInt(document.getElementById('opt-timer-mins').value, 10) || 10;
            examQueue = [];

            const allList = Object.values(allSubjectsData);

            if (mode === 'random') {
                if (allList.length === 1) {
                    const subj = allList[0];
                    shuffle(subj.topics).slice(0, MAX_SUBJECTS).forEach(t => {
                        examQueue.push({ ...t, predmet: subj.kod, nazev: subj.nazev, okruh: subj.okruh });
                    });
                } else {
                    const usedKods = new Set();
                    groupNames.forEach(g => {
                        if (examQueue.length >= MAX_SUBJECTS) return;
                        const inGroup = allList.filter(s => s.okruh === g);
                        if (inGroup.length > 0) {
                            const subj = inGroup[Math.floor(Math.random() * inGroup.length)];
                            usedKods.add(subj.kod);
                            const t = subj.topics[Math.floor(Math.random() * subj.topics.length)];
                            examQueue.push({ ...t, predmet: subj.kod, nazev: subj.nazev, okruh: subj.okruh });
                        }
                    });
                    if (examQueue.length < MAX_SUBJECTS) {
                        shuffle(allList.filter(s => !usedKods.has(s.kod))).slice(0, MAX_SUBJECTS - examQueue.length).forEach(subj => {
                            const t = subj.topics[Math.floor(Math.random() * subj.topics.length)];
                            examQueue.push({ ...t, predmet: subj.kod, nazev: subj.nazev, okruh: subj.okruh });
                        });
                    }
                }
                if (examQueue.length === 0) return alert("Žádné předměty nejsou k dispozici.");
            } else {
                const checked = Array.from(document.querySelectorAll('input[name="subject_cb"]:checked')).map(cb => cb.value);
                if (checked.length === 0) return alert("Vyber alespoň jeden předmět!");
                checked.slice(0, MAX_SUBJECTS).forEach(kod => {
                    const subj = allSubjectsData[kod];
                    if (subj) {
                        const t = subj.topics[Math.floor(Math.random() * subj.topics.length)];
                        examQueue.push({ ...t, predmet: subj.kod, nazev: subj.nazev, okruh: subj.okruh });
                    }
                });
            }

            document.getElementById('setup-container').classList.add('d-none');
            document.getElementById('exam-layout').classList.remove('d-none');
            if (helpEnabled) document.getElementById('help-toggle-btn').classList.remove('d-none');
            if (timerEnabled) document.getElementById('timer-display').classList.remove('d-none');

            currentIndex = 0;
            startTopic();
        }

        function startTopicTimer() {
            if (!timerEnabled) return;
            clearInterval(timerInterval);
            secondsLeft = timerMinutes * 60;
            updateTimerUI();
            timerInterval = setInterval(() => {
                secondsLeft--;
                updateTimerUI();
                if (secondsLeft <= 0) {
                    clearInterval(timerInterval);
                    appendMessage('ai', `<strong class="accent-text">Čas na toto téma vypršel!</strong> Dokonči prosím svou poslední odpověď.`);
                }
            }, 1000);
        }
        function stopTopicTimer() { clearInterval(timerInterval); }
        function updateTimerUI() {
            const el = document.getElementById('timer-display');
            const m = Math.floor(Math.max(0, secondsLeft) / 60);
            const s = Math.max(0, secondsLeft) % 60;
            el.textContent = `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
            el.classList.toggle('is-urgent', secondsLeft <= 60);
        }

        function toggleHelpAside() {
            const aside = document.getElementById('help-aside');
            const chatCol = document.getElementById('chat-col');
            const mainWrap = document.getElementById('main-wrapper');
            const open = aside.classList.contains('d-none');
            aside.classList.toggle('d-none', !open);
            chatCol.className = open ? 'col-lg-7' : 'col-12';
            mainWrap.style.maxWidth = open ? '1140px' : '960px';
            if (open) loadHelpIframe();
        }
        function loadHelpIframe() {
            if (!helpEnabled || currentIndex >= examQueue.length) return;
            const item = examQueue[currentIndex];
            const iframe = document.getElementById('help-iframe');
            const targetUrl = `predmet.php?id=${encodeURIComponent(item.predmet)}`;
            document.getElementById('help-subject-title').textContent = item.nazev;
            if (!iframe.src.endsWith(targetUrl)) iframe.src = targetUrl;
        }

        function startTopic() {
            const item = examQueue[currentIndex];
            currentTurn = 0;
            topicHistory = [];

            document.getElementById('progress-indicator').textContent = `Téma ${currentIndex + 1} z ${examQueue.length} (${item.okruh})`;
            document.getElementById('subject-badge').textContent = item.nazev;
            if (helpEnabled && !document.getElementById('help-aside').classList.contains('d-none')) loadHelpIframe();

            const intro = `Vylosoval/a jste si téma z předmětu ${item.nazev}: "${item.topic}". Prosím, představte toto téma vlastními slovy a uveďte hlavní principy.`;
            topicHistory.push({ role: 'ai', text: intro });
            appendMessage('ai', `<strong>Téma ${currentIndex + 1} (${item.nazev}): ${item.topic}</strong><br>Prosím, představte toto téma vlastními slovy a uveďte hlavní principy.`);

            answerInput.disabled = false;
            document.getElementById('submit-btn').disabled = false;
            answerInput.focus();
            startTopicTimer();
        }

        function appendMessage(sender, htmlText) {
            const box = document.createElement('div');
            box.className = 'chat-msg ' + (sender === 'user' ? 'chat-msg-user' : 'chat-msg-ai');
            const roleLabel = sender === 'user' ? 'Student' : 'Zkoušející';
            box.innerHTML = `<div class="chat-role">${roleLabel}</div><div>${htmlText.replace(/\n/g, '<br>')}</div>`;
            chatHistory.appendChild(box);
            chatHistory.scrollTop = chatHistory.scrollHeight;
        }

        async function submitAnswer() {
            const answer = answerInput.value.trim();
            if (!answer) return alert("Musíš něco odpovědět!");
            if (isRecording) stopDictation();

            currentTurn++;
            topicHistory.push({ role: 'user', text: answer });
            appendMessage('user', answer.replace(/</g, "&lt;").replace(/>/g, "&gt;"));
            answerInput.value = '';
            answerInput.disabled = true;
            document.getElementById('submit-btn').disabled = true;

            const loadingId = 'loading-' + Date.now();
            const loadingEl = document.createElement('div');
            loadingEl.id = loadingId;
            loadingEl.className = 'chat-msg chat-msg-ai muted-text fst-italic';
            loadingEl.innerHTML = `<div class="chat-role">Zkoušející</div><div>Hodnotím odpověď...</div>`;
            chatHistory.appendChild(loadingEl);
            chatHistory.scrollTop = chatHistory.scrollHeight;

            const item = examQueue[currentIndex];
            try {
                const response = await fetch('hodnoceni.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        topic: item.topic,
                        subject_name: item.nazev,
                        rubric: item.rubric,
                        concepts: item.concepts,
                        examples: item.examples,
                        typical_questions: item.typical_questions,
                        history: topicHistory,
                        turn: currentTurn,
                        osobnost: zvolenaOsobnost,
                        obtiznost: zvolenaObtiznost
                    })
                });
                const data = await response.json();
                document.getElementById(loadingId)?.remove();

                if (data.error) {
                    appendMessage('ai', `<strong class="accent-text">Chyba:</strong> ${data.error}`);
                    currentTurn--; topicHistory.pop();
                    answerInput.disabled = false; document.getElementById('submit-btn').disabled = false;
                    return;
                }

                topicHistory.push({ role: 'ai', text: data.hodnoceni });
                appendMessage('ai', data.hodnoceni);

                if (data.hotovo) {
                    stopTopicTimer();
                    currentIndex++;
                    if (currentIndex >= examQueue.length) {
                        setTimeout(() => {
                            appendMessage('ai', "<strong>Zkouška je u konce! Děkujeme za vaše odpovědi.</strong>");
                            document.getElementById('chat-input-area').innerHTML = `<div class="text-center py-2"><a href="simulace.php?start=1" class="btn-accent">Začít novou zkoušku</a></div>`;
                        }, 900);
                    } else {
                        setTimeout(() => {
                            appendMessage('ai', "<em>Přecházíme k dalšímu tématu...</em>");
                            setTimeout(startTopic, 900);
                        }, 1100);
                    }
                } else {
                    answerInput.disabled = false; document.getElementById('submit-btn').disabled = false; answerInput.focus();
                }
            } catch (err) {
                document.getElementById(loadingId)?.remove();
                alert("Nastala chyba při spojení se serverem.");
                currentTurn--; topicHistory.pop();
                answerInput.disabled = false; document.getElementById('submit-btn').disabled = false;
            }
        }

        // Web Speech API diktování
        let recognition = null, isRecording = false;
        if ('webkitSpeechRecognition' in window || 'SpeechRecognition' in window) {
            const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;
            recognition = new SpeechRecognition();
            recognition.lang = SPEECH_LANG;
            recognition.interimResults = true;
            recognition.continuous = true;
            recognition.onresult = (event) => {
                let finalTranscript = '';
                for (let i = event.resultIndex; i < event.results.length; ++i) {
                    if (event.results[i].isFinal) finalTranscript += event.results[i][0].transcript;
                }
                if (finalTranscript) {
                    const cur = answerInput.value;
                    answerInput.value = (cur + (cur.endsWith(' ') ? '' : ' ') + finalTranscript).trim() + ' ';
                }
            };
            recognition.onerror = () => stopDictation();
            recognition.onend = () => { if (isRecording) recognition.start(); };
        }
        function toggleDictation() {
            if (!recognition) return alert("Tvůj prohlížeč nepodporuje diktování. Použij Google Chrome nebo Microsoft Edge.");
            isRecording ? stopDictation() : startDictation();
        }
        function startDictation() {
            isRecording = true; document.getElementById('mic-btn').classList.add('mic-active');
            answerInput.focus(); try { recognition.start(); } catch(e){}
        }
        function stopDictation() {
            isRecording = false; document.getElementById('mic-btn').classList.remove('mic-active');
            try { recognition.stop(); } catch(e){}
        }
        answerInput.addEventListener("keydown", (e) => {
            if (e.key === "Enter" && !e.shiftKey) {
                e.preventDefault();
                if (!document.getElementById('submit-btn').disabled) submitAnswer();
            }
        });
    </script>
</body>
</html>
