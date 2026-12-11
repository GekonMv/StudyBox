<?php
require_once __DIR__ . '/config_loader.php';
$config = loadAppConfig();
?>
<!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($config['app_title']) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = { darkMode: 'class' };
        if (localStorage.getItem('theme') === 'dark' || (!('theme' in localStorage) && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>
    <link rel="stylesheet" href="style.css?v=1">
    <?= getAccentStyleTag($config) ?>
</head>
<body class="font-sans min-h-screen flex flex-col">

    <header class="app-header shadow-lg sticky top-0 z-50 px-4 py-4">
        <div class="max-w-5xl mx-auto flex justify-between items-center gap-4">
            <div>
                <h1 class="text-xl md:text-2xl font-black tracking-tight text-white"><?= htmlspecialchars($config['app_title']) ?></h1>
                <?php if (!empty($config['institution'])): ?>
                    <p class="text-xs text-slate-300"><?= htmlspecialchars($config['institution']) ?></p>
                <?php endif; ?>
            </div>
            <button onclick="toggleDarkMode()" class="px-3 py-1.5 rounded-lg bg-white/10 hover:bg-white/20 text-white font-bold text-sm border border-white/20 transition-colors shrink-0" title="Přepnout tmavý (D) / světlý (L) režim">
                <span id="theme-label">L</span>
            </button>
        </div>
    </header>

    <main class="max-w-5xl w-full mx-auto px-4 py-8 flex-grow">
        <!-- Úvodní banner + CTA na AI simulaci -->
        <section class="app-card rounded-2xl p-6 md:p-8 shadow-md mb-8 flex flex-col md:flex-row items-start md:items-center justify-between gap-6">
            <div>
                <h2 class="text-2xl md:text-3xl font-black mb-2"><?= htmlspecialchars($config['app_subtitle']) ?></h2>
                <p class="text-sm md:text-base opacity-80">Vyber si předmět ke studiu (kartičky, kvíz, přehled, slovník, materiály) nebo spusť interaktivní ústní zkoušení s AI komisí.</p>
            </div>
            <a href="simulace.php?start=1" class="btn-primary font-bold py-3.5 px-6 rounded-xl shadow-lg whitespace-nowrap text-center w-full md:w-auto">
                Spustit AI simulaci zkoušky
            </a>
        </section>

        <!-- Rozcestník předmětů -->
        <?php if (empty($config['groups'])): ?>
            <div class="app-card p-8 rounded-xl text-center">
                <p class="font-bold text-lg mb-2">Zatím nejsou přidány žádné předměty.</p>
                <p class="text-sm opacity-75">Vytvoř podsložku se souborem <code>data.json</code> a zaregistruj ji v <code>config.json</code> (podrobnosti najdeš v <code>README.md</code>).</p>
            </div>
        <?php else: ?>
            <div class="space-y-8">
                <?php foreach ($config['groups'] as $group): ?>
                    <section>
                        <h3 class="text-xl font-bold section-title"><?= htmlspecialchars($group['name'] ?? 'Předměty') ?></h3>
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
                            <?php foreach (($group['subjects'] ?? []) as $subj): ?>
                                <?php
                                    $kod = $subj['id'] ?? '';
                                    $data = loadSubjectJson($kod);
                                    $exists = ($data !== null);
                                    $fcCount = $exists && isset($data['flashcards']) ? count($data['flashcards']) : 0;
                                    $hasOral = $exists && !empty($data['oral_exam']);
                                ?>
                                <div class="app-card rounded-xl p-5 shadow-sm flex flex-col justify-between transition-transform hover:-translate-y-0.5 <?= $exists ? '' : 'opacity-60' ?>">
                                    <div>
                                        <div class="flex items-center justify-between gap-2 mb-2">
                                            <span class="text-xs font-mono font-bold px-2.5 py-0.5 rounded bg-black/10 dark:bg-white/10"><?= htmlspecialchars($kod) ?></span>
                                            <div class="flex gap-1.5">
                                                <?php if ($fcCount > 0): ?>
                                                    <span class="text-[11px] font-bold px-2 py-0.5 rounded bg-slate-500/15"><?= $fcCount ?> kartiček</span>
                                                <?php endif; ?>
                                                <?php if ($hasOral): ?>
                                                    <span class="text-[11px] font-bold px-2 py-0.5 rounded bg-emerald-500/20 text-emerald-600 dark:text-emerald-400">AI+</span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <h4 class="text-lg font-bold mb-1"><?= htmlspecialchars($subj['name'] ?? $kod) ?></h4>
                                        <?php if (!empty($subj['description'])): ?>
                                            <p class="text-sm opacity-75 mb-4"><?= htmlspecialchars($subj['description']) ?></p>
                                        <?php endif; ?>
                                    </div>
                                    <div class="pt-3 border-t border-[color:var(--border-col)] flex justify-between items-center mt-2">
                                        <?php if ($exists): ?>
                                            <a href="predmet.php?id=<?= urlencode($kod) ?>" class="text-sm font-bold text-[color:var(--accent)] hover:underline">Otevřít studium -></a>
                                        <?php else: ?>
                                            <span class="text-xs opacity-60 italic">Chybí <?= htmlspecialchars($kod) ?>/data.json</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($config['disclaimer'])): ?>
            <section class="app-card-alt p-5 rounded-xl border-l-4 mt-10" style="border-left-color: var(--accent) !important;">
                <h3 class="text-sm font-bold uppercase tracking-wider mb-1 text-[color:var(--accent)]">Upozornění</h3>
                <p class="text-sm opacity-80 leading-relaxed"><?= htmlspecialchars($config['disclaimer']) ?></p>
            </section>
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
    </script>
</body>
</html>
