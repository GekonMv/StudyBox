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
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <?= renderThemeInitScript($config) ?>
</head>
<body class="d-flex flex-column min-vh-100">

    <header class="site-header sticky-top py-3">
        <div class="container" style="max-width: 1000px;">
            <div class="d-flex justify-content-between align-items-center gap-3">
                <div>
                    <div class="site-title fs-5"><?= htmlspecialchars($config['app_title']) ?></div>
                    <?php if (!empty($config['institution'])): ?>
                        <div class="small muted-text opacity-75"><?= htmlspecialchars($config['institution']) ?></div>
                    <?php endif; ?>
                </div>
                <?= renderSettingsGearWidget() ?>
            </div>
        </div>
    </header>

    <section class="hero-band py-4">
        <div class="container" style="max-width: 1000px;">
            <div class="row align-items-center g-3">
                <div class="col-md-8">
                    <?php if (!empty($config['institution'])): ?>
                        <div class="section-kicker"><?= htmlspecialchars($config['institution']) ?></div>
                    <?php endif; ?>
                    <h1 class="h3 fw-bold mb-1"><?= htmlspecialchars($config['app_subtitle']) ?></h1>
                    <p class="small muted-text mb-0">
                        Vyber si předmět ke studiu (kartičky, kvíz, přehled s PDF, slovník, multimédia a materiály) nebo spusť AI simulaci ústní zkoušky.
                    </p>
                </div>
                <div class="col-md-4 text-md-end">
                    <a href="simulace.php?start=1" class="btn-accent w-100 w-md-auto text-center">Spustit AI simulaci</a>
                </div>
            </div>
        </div>
    </section>

    <main class="flex-grow-1">
        <section class="alt-band py-5">
            <div class="container" style="max-width: 1000px;">
                <?php if (empty($config['groups'])): ?>
                    <div class="note-box text-center">
                        <p class="fw-bold mb-1">Zatím nejsou přidány žádné předměty.</p>
                        <p class="small muted-text mb-0">Vytvoř podsložku se souborem <code>data.json</code> a zaregistruj ji v <code>config.json</code> (nebo nech <code>"groups": []</code> pro automatickou detekci).</p>
                    </div>
                <?php else: ?>
                    <h2 class="section-heading">Studijní předměty</h2>
                    <div class="row g-4">
                        <?php
                            $colClass = count($config['groups']) === 1 ? 'col-12' : (count($config['groups']) === 2 ? 'col-md-6' : 'col-md-4');
                        ?>
                        <?php foreach ($config['groups'] as $idx => $group): ?>
                            <div class="<?= $colClass ?>">
                                <div class="section-kicker"><?= sprintf('%02d', $idx + 1) ?> / KATEGORIE</div>
                                <h3 class="h6 fw-bold mb-3"><?= htmlspecialchars($group['name'] ?? 'Předměty') ?></h3>
                                <?php foreach (($group['subjects'] ?? []) as $subj): ?>
                                    <?php
                                        $kod = $subj['id'] ?? '';
                                        $data = loadSubjectJson($kod);
                                        $exists = ($data !== null);
                                        $fcCount = $exists && isset($data['flashcards']) ? count($data['flashcards']) : 0;
                                        $hasOral = $exists && !empty($data['oral_exam']);
                                    ?>
                                    <?php if ($exists): ?>
                                        <a href="predmet.php?id=<?= urlencode($kod) ?>" class="subject-link">
                                            <span>
                                                <?= htmlspecialchars($subj['name'] ?? $kod) ?>
                                                <?php if (!empty($subj['description']) && count($config['groups']) === 1): ?>
                                                    <span class="d-block small muted-text fw-normal"><?= htmlspecialchars($subj['description']) ?></span>
                                                <?php endif; ?>
                                            </span>
                                            <span class="mono-tag">
                                                <?= $fcCount > 0 ? $fcCount . ' fc' : htmlspecialchars($kod) ?>
                                                <?= $hasOral ? ' · AI+' : '' ?>
                                            </span>
                                        </a>
                                    <?php else: ?>
                                        <div class="subject-link opacity-50" style="pointer-events: none;">
                                            <span><?= htmlspecialchars($subj['name'] ?? $kod) ?></span>
                                            <span class="mono-tag">chybí data.json</span>
                                        </div>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <?php if (!empty($config['disclaimer'])): ?>
            <section class="py-4">
                <div class="container" style="max-width: 1000px;">
                    <div class="note-box small">
                        <div class="section-kicker">Upozornění</div>
                        <p class="mb-0 muted-text"><?= htmlspecialchars($config['disclaimer']) ?></p>
                    </div>
                </div>
            </section>
        <?php endif; ?>
    </main>

    <footer class="site-footer py-3 text-center">
        <div class="container">
            <?= htmlspecialchars($config['footer_text'] ?: $config['app_title']) ?>
        </div>
    </footer>

    <script src="theme.js?v=2"></script>
</body>
</html>
