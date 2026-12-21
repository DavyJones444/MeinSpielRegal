<?php
require_once __DIR__ . '/db.php';

$slug = trim($_GET['u'] ?? '');
$db = get_db();

$stmt = $db->prepare("SELECT id, username, is_public FROM users WHERE share_slug = :s LIMIT 1");
$stmt->execute([':s' => $slug]);
$owner = $stmt->fetch();

if (!$owner || !$owner['is_public']) {
    http_response_code(404);
    die('<!DOCTYPE html><html lang="de"><head><meta charset="UTF-8"><link rel="stylesheet" href="/style.css"></head><body><div class="container"><div class="card"><h2>Sammlung nicht gefunden</h2><p class="muted">Dieser Link ist ungültig oder wurde vom Besitzer deaktiviert.</p></div></div></body></html>');
}

$gStmt = $db->prepare("
    SELECT ug.personal_note, g.*
    FROM user_games ug
    JOIN games g ON g.id = ug.game_id
    WHERE ug.user_id = :u
    ORDER BY g.title ASC
");
$gStmt->execute([':u' => $owner['id']]);
$games = $gStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Sammlung von <?= e($owner['username']) ?></title>
    <link rel="stylesheet" href="/style.css">
</head>
<body>
<nav>
    <div class="inner">
        <strong>Sammlung von <?= e($owner['username']) ?></strong>
        <span class="muted">Nur Ansicht (Read-Only)</span>
    </div>
</nav>

<div class="container">
    <p class="muted"><?= count($games) ?> Spiel(e) in dieser Sammlung.</p>
    <div class="grid">
        <?php foreach ($games as $g): ?>
            <div class="card" style="margin-bottom:0;">
                <h3 style="margin-top:0; margin-bottom:6px;"><?= e($g['title']) ?></h3>
                <?php if ($g['min_players'] || $g['playtime']): ?>
                    <div class="muted">
                        <?= ($g['min_players'] && $g['max_players']) ? e($g['min_players'] . '–' . $g['max_players'] . ' Spieler') : '' ?>
                        <?= $g['playtime'] ? ' · ' . e($g['playtime']) . ' Min.' : '' ?>
                    </div>
                <?php endif; ?>
                <?php if ($g['description']): ?>
                    <p style="font-size:0.9rem;"><?= nl2br(e($g['description'])) ?></p>
                <?php endif; ?>
                <?php if ($g['personal_note']): ?>
                    <p class="muted"><em>Notiz: <?= e($g['personal_note']) ?></em></p>
                <?php endif; ?>
                <?php if ($g['ean']): ?>
                    <div class="muted">EAN: <code><?= e($g['ean']) ?></code></div>
                <?php endif; ?>
                <?php if ($g['asin']): ?>
                    <div style="margin-top:12px;">
                        <a class="btn secondary" target="_blank" href="https://www.amazon.de/dp/<?= urlencode($g['asin']) ?>">Auf Amazon ansehen</a>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
</div>
</body>
</html>