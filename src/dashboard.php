<?php
require_once __DIR__ . '/db.php';
require_login();

$db = get_db();
$userId = (int)$_SESSION['user_id'];
$msg = '';

// Aktionen verarbeiten
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'toggle_public') {
        $db->prepare("UPDATE users SET is_public = CASE WHEN is_public = 1 THEN 0 ELSE 1 END WHERE id = :id")
           ->execute([':id' => $userId]);
        $msg = 'Sichtbarkeit des Share-Links aktualisiert.';
    }

    if ($action === 'regenerate_slug') {
        $newSlug = bin2hex(random_bytes(4));
        $db->prepare("UPDATE users SET share_slug = :s WHERE id = :id")
           ->execute([':s' => $newSlug, ':id' => $userId]);
        $msg = 'Neuer Share-Link generiert.';
    }

    if ($action === 'add_game') {
        $title = trim($_POST['title'] ?? '');
        $ean = trim($_POST['ean'] ?? '') ?: null;
        $asin = trim($_POST['asin'] ?? '') ?: null;
        $desc = trim($_POST['description'] ?? '') ?: null;
        $note = trim($_POST['personal_note'] ?? '') ?: null;
        $minP = ($_POST['min_players'] ?? '') !== '' ? (int)$_POST['min_players'] : null;
        $maxP = ($_POST['max_players'] ?? '') !== '' ? (int)$_POST['max_players'] : null;
        $time = ($_POST['playtime'] ?? '') !== '' ? (int)$_POST['playtime'] : null;

        if ($title !== '') {
            // Prüfen ob EAN schon im globalen Katalog existiert
            $gameId = null;
            if ($ean) {
                $chk = $db->prepare("SELECT id FROM games WHERE ean = :ean LIMIT 1");
                $chk->execute([':ean' => $ean]);
                $gameId = $chk->fetchColumn() ?: null;
            }
            if (!$gameId) {
                $ins = $db->prepare("
                    INSERT INTO games (title, description, ean, asin, min_players, max_players, playtime)
                    VALUES (:t, :d, :e, :a, :minp, :maxp, :pt)
                ");
                $ins->execute([
                    ':t' => $title, ':d' => $desc, ':e' => $ean, ':a' => $asin,
                    ':minp' => $minP, ':maxp' => $maxP, ':pt' => $time
                ]);
                $gameId = (int)$db->lastInsertId();
            }

            $link = $db->prepare("
                INSERT OR REPLACE INTO user_games (user_id, game_id, personal_note)
                VALUES (:u, :g, :n)
            ");
            $link->execute([':u' => $userId, ':g' => $gameId, ':n' => $note]);
            $msg = 'Spiel zur Sammlung hinzugefügt.';
        }
    }

    if ($action === 'remove_game') {
        $ugId = (int)($_POST['ug_id'] ?? 0);
        $db->prepare("DELETE FROM user_games WHERE id = :id AND user_id = :u")
           ->execute([':id' => $ugId, ':u' => $userId]);
        $msg = 'Spiel aus deiner Sammlung entfernt.';
    }
}

// User-Infos laden
$uStmt = $db->prepare("SELECT username, share_slug, is_public FROM users WHERE id = :id");
$uStmt->execute([':id' => $userId]);
$me = $uStmt->fetch();

$shareUrl = (isset($_SERVER['HTTPS']) ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . '/share.php?u=' . $me['share_slug'];

// Eigene Sammlung laden
$gStmt = $db->prepare("
    SELECT ug.id AS ug_id, ug.personal_note, g.*
    FROM user_games ug
    JOIN games g ON g.id = ug.game_id
    WHERE ug.user_id = :u
    ORDER BY g.title ASC
");
$gStmt->execute([':u' => $userId]);
$games = $gStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Meine Sammlung – Boardgame Vault</title>
    <link rel="stylesheet" href="/style.css">
</head>
<body>
<nav>
    <div class="inner">
        <strong>Boardgame Vault</strong>
        <div>
            <span class="muted">Hallo, <?= e($me['username']) ?></span>
            <?php if (is_admin()): ?><a href="/admin.php">Admin</a><?php endif; ?>
            <a href="/logout.php">Logout</a>
        </div>
    </div>
</nav>

<div class="container">
    <?php if ($msg): ?><div class="msg"><?= e($msg) ?></div><?php endif; ?>

    <div class="card">
        <h3 style="margin-top:0;">Sammlung teilen (Read-Only)</h3>
        <p class="muted" style="margin-top:0;">
            Status: <strong><?= $me['is_public'] ? 'Öffentlich sichtbar' : 'Privat (deaktiviert)' ?></strong>
        </p>
        <p><code><a href="<?= e($shareUrl) ?>" target="_blank" style="color:var(--accent);"><?= e($shareUrl) ?></a></code></p>
        <div class="row" style="max-width: 420px;">
            <form method="POST">
                <input type="hidden" name="action" value="toggle_public">
                <button type="submit" class="secondary" style="width:100%;">
                    <?= $me['is_public'] ? 'Link deaktivieren' : 'Link aktivieren' ?>
                </button>
            </form>
            <form method="POST">
                <input type="hidden" name="action" value="regenerate_slug">
                <button type="submit" class="secondary" style="width:100%;">Neuer Link</button>
            </form>
        </div>
    </div>

    <div class="card">
        <h3 style="margin-top:0;">Spiel hinzufügen</h3>
        <form method="POST">
            <input type="hidden" name="action" value="add_game">
            <div class="row">
                <div>
                    <label>Titel *</label>
                    <input type="text" name="title" required placeholder="z. B. Catan">
                </div>
                <div>
                    <label>EAN (optional)</label>
                    <input type="text" name="ean" placeholder="4002051691301">
                </div>
                <div>
                    <label>Amazon ASIN (optional)</label>
                    <input type="text" name="asin" placeholder="B0002CYR5O">
                </div>
            </div>
            <div class="row">
                <div><label>Min. Spieler</label><input type="number" name="min_players" min="1"></div>
                <div><label>Max. Spieler</label><input type="number" name="max_players" min="1"></div>
                <div><label>Spielzeit (Min.)</label><input type="number" name="playtime" min="1"></div>
            </div>
            <label>Beschreibung</label>
            <textarea name="description" rows="2"></textarea>
            <label>Persönliche Notiz (z. B. "inkl. Erweiterung")</label>
            <input type="text" name="personal_note">
            <button type="submit">Speichern</button>
        </form>
    </div>

    <h3>Deine Spiele (<?= count($games) ?>)</h3>
    <?php if (!$games): ?>
        <p class="muted">Noch keine Spiele in deiner Sammlung.</p>
    <?php else: ?>
        <div class="grid">
            <?php foreach ($games as $g): ?>
                <div class="card" style="margin-bottom:0;">
                    <h4 style="margin-top:0; margin-bottom:6px;"><?= e($g['title']) ?></h4>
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
                    <div class="row" style="margin-top:12px;">
                        <?php if ($g['asin']): ?>
                            <a class="btn secondary" target="_blank" href="https://www.amazon.de/dp/<?= urlencode($g['asin']) ?>">Amazon</a>
                        <?php endif; ?>
                        <form method="POST" style="flex:0;">
                            <input type="hidden" name="action" value="remove_game">
                            <input type="hidden" name="ug_id" value="<?= (int)$g['ug_id'] ?>">
                            <button type="submit" class="danger">Entfernen</button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
</body>
</html>