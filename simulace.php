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
        .chat-container { scroll-behavior: smooth; }
        .bubble-ai { background-color: var(--card-bg); border-left: 4px solid var(--accent); color: var(--text-main); }
        .bubble-user { background-color: var(--accent-light); border-right: 4px solid var(--accent); color: var(--text-main); }
        .mic-active {
            animation: pulse-mic 1.5s infinite;
            background-color: #ef4444 !important;
            color: white !important;
            border-color: #ef4444 !important;
        }
        @keyframes pulse-mic {
            0% { transform: scale(1); box-shadow: 0 0 0 0 rgba(239, 68, 68, 0.7); }
            70% { transform: scale(1.05); box-shadow: 0 0 0 10px rgba(239, 68, 68, 0); }
            100% { transform: scale(1); box-shadow: 0 0 0 0 rgba(239, 68, 68, 0); }
        }
    </style>
</head>
<body class="font-sans min-h-screen flex flex-col">
    <nav class="app-header shadow-lg sticky top-0 z-50 px-4 py-3 shrink-0">
        <div class="max-w-7xl mx-auto flex justify-between items-center">
            <a href="index.php" class="font-bold text-lg md:text-xl hover:underline text-white flex items-center gap-2">
                <span>← Zpět na rozcestník</span>
            </a>
            <button onclick="toggleDarkMode()" class="px-3 py-1.5 rounded-lg bg-white/10 hover:bg-white/20 text-white font-bold text-sm border border-white/20 transition-colors" title="Přepnout tmavý (D) / světlý (L) režim">
                <span id="theme-label">L</span>
            </button>
        </div>
    </nav>
    
    <main id="main-wrapper" class="max-w-4xl w-full mx-auto p-4 flex-grow flex flex-col transition-all duration-300">
        <?php if (empty($availableData)): ?>
            <div class="app-card p-8 rounded-xl shadow-xl text-rose-500 font-bold mt-8 text-center">
                Nebyla nalezena žádná témata (oral_exam ani overview) v souborech data.json.
            </div>
        <?php else: ?>
        
            <!-- NASTAVENÍ ZKOUŠKY -->
            <div id="setup-container" class="app-card p-6 md:p-8 rounded-xl shadow-xl my-4">
                <h2 class="text-2xl md:text-3xl font-black mb-6 text-center section-title">Nastavení AI simulace</h2>
                
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5 mb-6">
                    <div>
                        <label class="block font-bold mb-2 text-sm uppercase tracking-wider opacity-80">Osobnost zkoušejícího:</label>
                        <select id="sel-osobnost" class="w-full p-3 rounded-lg app-input">
                            <option value="Přátelský, podporující, hledá, co student ví, a pomáhá navést na správnou cestu.">Přátelský pedagog</option>
                            <option value="Neutrální, věcný, profesionální, stručný." selected>Neutrální zkoušející</option>
                            <option value="Velmi přísný detailista, chytá za slovo, nekompromisní, upozorňuje na každou chybu.">Přísný drtič</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold mb-2 text-sm uppercase tracking-wider opacity-80">Obtížnost hodnocení:</label>
                        <select id="sel-obtiznost" class="w-full p-3 rounded-lg app-input">
                            <option value="Mírná (stačí obecné pochopení problematiky)">Mírná (Základ)</option>
                            <option value="Standardní (vyžaduje dobré pochopení a základní pojmy)" selected>Standardní</option>
                            <option value="Vysoká (vyžaduje absolutní expertízu, přesné názvosloví a praktické detaily)">Vysoká (Expertní úroveň)</option>
                        </select>
                    </div>
                </div>

                <!-- Volitelná nápověda + Časomíra -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6 p-4 rounded-lg app-card-alt">
                    <label class="flex items-center gap-3 cursor-pointer">
                        <input type="checkbox" id="opt-help" class="w-4 h-4 accent-[color:var(--accent)]">
                        <span class="text-sm font-medium">
                            <strong>Povolit nápovědu</strong>
                            <span class="block text-xs opacity-70">Boční panel s materiály předmětu</span>
                        </span>
                    </label>
                    <div class="flex items-center justify-between gap-3">
                        <label class="flex items-center gap-3 cursor-pointer">
                            <input type="checkbox" id="opt-timer" onchange="document.getElementById('opt-timer-mins').disabled = !this.checked" class="w-4 h-4 accent-[color:var(--accent)]">
                            <span class="text-sm font-medium">
                                <strong>Časomíra</strong>
                                <span class="block text-xs opacity-70">Odpočet na každé téma</span>
                            </span>
                        </label>
                        <select id="opt-timer-mins" disabled class="p-2 rounded-lg app-input text-sm disabled:opacity-40">
                            <option value="5">5 min</option>
                            <option value="10" selected>10 min</option>
                            <option value="15">15 min</option>
                        </select>
                    </div>
                </div>

                <!-- Výběr předmětů -->
                <div class="mb-8">
                    <div class="flex justify-between items-center mb-3">
                        <label class="font-bold text-sm uppercase tracking-wider opacity-80">
                            Předměty pro vlastní výběr (<span id="selected-count" class="text-[color:var(--accent)]">0</span> / <?= $maxTopics ?>):
                        </label>
                        <button type="button" onclick="clearSubjects()" class="text-xs font-bold text-[color:var(--accent)] hover:underline">Zrušit výběr</button>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-<?= min(3, max(1, count($config['groups']))) ?> gap-4">
                        <?php foreach ($config['groups'] as $group): ?>
                            <div class="p-4 rounded-lg app-card-alt">
                                <h3 class="font-bold text-sm mb-3 text-[color:var(--accent)]"><?= htmlspecialchars($group['name'] ?? 'Předměty') ?></h3>
                                <div class="space-y-2">
                                    <?php foreach (($group['subjects'] ?? []) as $subj): ?>
                                        <?php $kod = $subj['id'] ?? ''; $isAvail = isset($availableData[$kod]); ?>
                                        <label class="flex items-start gap-2 text-sm <?= $isAvail ? 'cursor-pointer' : 'opacity-40 cursor-not-allowed' ?>">
                                            <input type="checkbox" name="subject_cb" value="<?= htmlspecialchars($kod) ?>" onchange="updateSubjectLimit()" class="mt-1 accent-[color:var(--accent)]" <?= $isAvail ? '' : 'disabled data-unavailable="1"' ?>>
                                            <span>
                                                <strong><?= htmlspecialchars($subj['name'] ?? $kod) ?></strong>
                                                <?php if ($isAvail && $availableData[$kod]['has_rubric']): ?>
                                                    <span class="inline-block ml-1 text-[10px] px-1.5 py-0.5 rounded bg-emerald-500/20 text-emerald-600 dark:text-emerald-400 font-bold">AI+</span>
                                                <?php endif; ?>
                                            </span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <button onclick="startExam('random')" class="w-full btn-primary font-bold py-4 px-6 rounded-lg shadow-lg text-lg flex flex-col items-center justify-center">
                        <span>Náhodná simulace</span>
                        <span class="text-xs font-normal opacity-90 mt-1">Vylosuje až <?= $maxTopics ?> témata napříč dostupnými okruhy</span>
                    </button>
                    <button onclick="startExam('custom')" class="w-full btn-secondary font-bold py-4 px-6 rounded-lg shadow-lg text-lg flex flex-col items-center justify-center border border-slate-600">
                        <span>Procvičit vybrané</span>
                        <span class="text-xs font-normal opacity-80 mt-1">1 téma z každého zaškrtnutého předmětu</span>
                    </button>
                </div>
            </div>

            <!-- CHAT + BOČNÍ NÁPOVĚDA -->
            <div id="exam-layout" class="hidden flex-col lg:flex-row gap-4 h-[calc(100vh-105px)]">
                <div id="exam-container" class="flex flex-col flex-1 h-full app-card rounded-xl shadow-xl overflow-hidden">
                    <div class="app-card-alt border-b border-[color:var(--border-col)] p-4 flex flex-wrap justify-between items-center gap-2 shrink-0">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 bg-[color:var(--accent)] rounded-full flex items-center justify-center text-white font-bold shrink-0">AI</div>
                            <div>
                                <div class="font-bold leading-tight">Zkoušející</div>
                                <div class="text-xs opacity-70" id="progress-indicator">Téma 1</div>
                            </div>
                        </div>
                        <div class="flex items-center gap-2">
                            <span id="timer-display" class="hidden text-sm font-mono font-bold px-3 py-1 rounded-full border border-[color:var(--border-col)]">10:00</span>
                            <button id="help-toggle-btn" onclick="toggleHelpAside()" class="hidden text-xs font-bold px-3 py-1.5 rounded-lg btn-outline">Nápověda</button>
                            <span class="text-xs font-bold text-white bg-[color:var(--accent)] px-3 py-1 rounded-full" id="subject-badge">...</span>
                        </div>
                    </div>

                    <div id="chat-history" class="chat-container flex-grow overflow-y-auto p-4 flex flex-col gap-4 custom-scrollbar" style="background-color: var(--page-bg);"></div>

                    <div id="chat-input-area" class="border-t border-[color:var(--border-col)] p-4 shrink-0" style="background-color: var(--card-bg);">
                        <div class="flex gap-2">
                            <button id="mic-btn" onclick="toggleDictation()" class="p-3 rounded-lg app-input hover:opacity-80 flex items-center justify-center shrink-0" title="Diktovat hlasem">
                                <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2a3 3 0 0 0-3 3v7a3 3 0 0 0 6 0V5a3 3 0 0 0-3-3Z"/><path d="M19 10v2a7 7 0 0 1-14 0v-2"/><line x1="12" x2="12" y1="19" y2="22"/></svg>
                            </button>
                            <textarea id="student-answer" rows="2" class="flex-grow p-3 rounded-lg app-input resize-none" placeholder="Napiš nebo nadiktuj svou odpověď... (Enter odešle)"></textarea>
                            <button id="submit-btn" onclick="submitAnswer()" class="px-5 md:px-6 btn-primary font-bold rounded-lg shadow-md shrink-0">Odeslat</button>
                        </div>
                    </div>
                </div>

                <aside id="help-aside" class="hidden flex-col w-full lg:w-[45%] h-full app-card rounded-xl shadow-xl overflow-hidden shrink-0">
                    <div class="app-card-alt border-b border-[color:var(--border-col)] px-4 py-3 flex justify-between items-center shrink-0">
                        <span class="font-bold text-sm">Nápověda – <span id="help-subject-title">...</span></span>
                        <button onclick="toggleHelpAside()" class="text-xs font-bold px-2.5 py-1 rounded bg-rose-500/15 text-rose-500 hover:bg-rose-500/25">Zavřít</button>
                    </div>
                    <iframe id="help-iframe" src="about:blank" class="w-full flex-grow border-0 bg-white"></iframe>
                </aside>
            </div>
        <?php endif; ?>
    </main>

    <script>
        function updateThemeLabel() {
            const isDark = document.documentElement.classList.contains('dark');
            document.getElementById('theme-label').innerText = isDark ? 'D' : 'L';
        }
        function toggleDarkMode() {
            document.documentElement.classList.toggle('dark');
            localStorage.setItem('theme', document.documentElement.classList.contains('dark') ? 'dark' : 'light');
            updateThemeLabel();
        }
        updateThemeLabel();

        const MAX_SUBJECTS = <?= $maxTopics ?>;
        const SPEECH_LANG = <?= json_encode($speechLang) ?>;
        const allSubjectsData = <?= json_encode($availableData, JSON_UNESCAPED_UNICODE) ?>;
        const groupNames = <?= json_encode($groupNames, JSON_UNESCAPED_UNICODE) ?>;

        function updateSubjectLimit() {
            const allCbs = Array.from(document.querySelectorAll('input[name="subject_cb"]:not([data-unavailable="1"])'));
            const checkedCount = allCbs.filter(cb => cb.checked).length;
            document.getElementById('selected-count').innerText = checkedCount;
            allCbs.forEach(cb => {
                if (!cb.checked) {
                    cb.disabled = checkedCount >= MAX_SUBJECTS;
                    cb.closest('label').classList.toggle('opacity-40', checkedCount >= MAX_SUBJECTS);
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
                    // Režim jednoho předmětu: vybere až MAX_SUBJECTS různých témat z tohoto jednoho předmětu
                    const subj = allList[0];
                    shuffle(subj.topics).slice(0, MAX_SUBJECTS).forEach(t => {
                        examQueue.push({ ...t, predmet: subj.kod, nazev: subj.nazev, okruh: subj.okruh });
                    });
                } else {
                    // Více skupin / předmětů: zkusí 1 z každé skupiny, zbytek doplní náhodně do MAX_SUBJECTS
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

            document.getElementById('setup-container').classList.add('hidden');
            const layout = document.getElementById('exam-layout');
            layout.classList.remove('hidden');
            layout.classList.add('flex');

            if (helpEnabled) document.getElementById('help-toggle-btn').classList.remove('hidden');
            if (timerEnabled) document.getElementById('timer-display').classList.remove('hidden');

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
                    appendMessage('ai', `<span class="text-rose-500 font-bold">Čas na toto téma vypršel!</span> Dokonči prosím svou poslední odpověď.`);
                }
            }, 1000);
        }
        function stopTopicTimer() { clearInterval(timerInterval); }
        function updateTimerUI() {
            const el = document.getElementById('timer-display');
            const m = Math.floor(Math.max(0, secondsLeft) / 60);
            const s = Math.max(0, secondsLeft) % 60;
            el.innerText = `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
            el.classList.toggle('text-rose-500', secondsLeft <= 60);
            el.classList.toggle('border-rose-500', secondsLeft <= 60);
            el.classList.toggle('animate-pulse', secondsLeft <= 60);
        }

        function toggleHelpAside() {
            const aside = document.getElementById('help-aside');
            const mainWrapper = document.getElementById('main-wrapper');
            const isHidden = aside.classList.contains('hidden');
            aside.classList.toggle('hidden', !isHidden);
            aside.classList.toggle('flex', isHidden);
            mainWrapper.classList.toggle('max-w-4xl', !isHidden);
            mainWrapper.classList.toggle('max-w-7xl', isHidden);
            if (isHidden) loadHelpIframe();
        }
        function loadHelpIframe() {
            if (!helpEnabled || currentIndex >= examQueue.length) return;
            const item = examQueue[currentIndex];
            const iframe = document.getElementById('help-iframe');
            const targetUrl = `predmet.php?id=${encodeURIComponent(item.predmet)}`;
            document.getElementById('help-subject-title').innerText = item.nazev;
            if (!iframe.src.endsWith(targetUrl)) iframe.src = targetUrl;
        }

        function startTopic() {
            const item = examQueue[currentIndex];
            currentTurn = 0;
            topicHistory = [];
            document.getElementById('progress-indicator').innerText = `Téma ${currentIndex + 1} z ${examQueue.length} (${item.okruh})`;
            document.getElementById('subject-badge').innerText = item.nazev;

            if (helpEnabled && !document.getElementById('help-aside').classList.contains('hidden')) loadHelpIframe();

            const intro = `Vylosoval/a jste si téma z předmětu ${item.nazev}: "${item.topic}". Prosím, představte toto téma vlastními slovy a uveďte hlavní principy.`;
            topicHistory.push({ role: 'ai', text: intro });
            appendMessage('ai', `<strong>Téma ${currentIndex + 1} (${item.nazev}):</strong><br>${item.topic}<br><br>Prosím, představte toto téma vlastními slovy a uveďte hlavní principy.`);

            answerInput.disabled = false;
            document.getElementById('submit-btn').disabled = false;
            answerInput.focus();
            startTopicTimer();
        }

        function appendMessage(sender, htmlText) {
            const wrapper = document.createElement('div');
            wrapper.className = `flex w-full ${sender === 'user' ? 'justify-end' : 'justify-start'}`;
            const bubble = document.createElement('div');
            bubble.className = `p-4 shadow-sm max-w-[85%] text-sm md:text-base leading-relaxed ${sender === 'user' ? 'bubble-user rounded-bl-2xl rounded-tr-2xl rounded-tl-2xl' : 'bubble-ai rounded-br-2xl rounded-tr-2xl rounded-tl-2xl'}`;
            bubble.innerHTML = htmlText.replace(/\n/g, '<br>');
            wrapper.appendChild(bubble);
            chatHistory.appendChild(wrapper);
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
            const wrapper = document.createElement('div');
            wrapper.id = loadingId;
            wrapper.className = 'flex w-full justify-start';
            wrapper.innerHTML = `<div class="p-4 shadow-sm bubble-ai rounded-br-2xl rounded-tr-2xl rounded-tl-2xl italic opacity-70 flex gap-2 items-center"><div class="w-2 h-2 bg-current rounded-full animate-bounce"></div><div class="w-2 h-2 bg-current rounded-full animate-bounce" style="animation-delay:0.2s"></div><div class="w-2 h-2 bg-current rounded-full animate-bounce" style="animation-delay:0.4s"></div></div>`;
            chatHistory.appendChild(wrapper);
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
                    appendMessage('ai', `<span class="text-rose-500 font-bold">Chyba:</span> ${data.error}`);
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
                            document.getElementById('chat-input-area').innerHTML = `<div class="text-center w-full py-2"><a href="simulace.php?start=1" class="btn-primary font-bold py-3 px-8 rounded-lg shadow inline-block">Začít novou zkoušku</a></div>`;
                        }, 900);
                    } else {
                        setTimeout(() => {
                            appendMessage('ai', "<hr class='my-2 opacity-30'><em>Přecházíme k dalšímu tématu...</em>");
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
            if (!recognition) return alert("Tvůj prohlížeč nepodporuje diktování. Použij Chrome nebo Edge.");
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
