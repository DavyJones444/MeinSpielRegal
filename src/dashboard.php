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
        $cover = trim($_POST['cover_url'] ?? '') ?: null;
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
                    INSERT INTO games (title, description, ean, asin, min_players, max_players, playtime, cover_url)
                    VALUES (:t, :d, :e, :a, :minp, :maxp, :pt, :cov)
                ");
                $ins->execute([
                    ':t' => $title, ':d' => $desc, ':e' => $ean, ':a' => $asin,
                    ':minp' => $minP, ':maxp' => $maxP, ':pt' => $time, ':cov' => $cover
                ]);
                $gameId = (int)$db->lastInsertId();
            }

            $link = $db->prepare("
                INSERT OR REPLACE INTO user_games (user_id, game_id, personal_note)
                VALUES (:u, :g, :n)
            ");
            $link->execute([':u' => $userId, ':g' => $gameId, ':n' => $note]);
            $msg = 'Spiel zur Sammlung hinzugefügt! Über "Details / Bilder" kannst du 2D-Fotos (mit Titel) und optional die 3D-Box ergänzen.';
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

// Eigene Sammlung laden (inkl. Anzahl der 2D-Bilder & erstem Bild als Vorschau)
$gStmt = $db->prepare("
    SELECT ug.id AS ug_id, ug.personal_note, g.*,
           (SELECT COUNT(*) FROM game_images gi WHERE gi.game_id = g.id) AS img_count,
           (SELECT file_path FROM game_images gi WHERE gi.game_id = g.id ORDER BY gi.id ASC LIMIT 1) AS first_img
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

        <!-- Automatische API-Suche -->
        <div class="row" style="margin-bottom:14px; padding-bottom:14px; border-bottom:1px solid var(--border);">
            <div style="flex:2;">
                <input type="text" id="api-query" placeholder="Titel oder EAN eingeben (z. B. Catan oder 4002051691301)" style="margin:0;">
            </div>
            <div style="flex:0 0 130px;">
                <select id="api-type" style="margin:0;">
                    <option value="title">Titel (BGG)</option>
                    <option value="ean">EAN (BGDB)</option>
                </select>
            </div>
            <div style="flex:0;">
                <button type="button" id="api-btn" class="secondary">Daten laden</button>
            </div>
        </div>
        <div id="api-status" class="muted" style="margin-bottom:10px;"></div>

        <form method="POST">
            <input type="hidden" name="action" value="add_game">
            <input type="hidden" name="cover_url" id="f-cover">
            <div class="row">
                <div>
                    <label>Titel *</label>
                    <input type="text" name="title" id="f-title" required placeholder="z. B. Catan">
                </div>
                <div>
                    <label>EAN (optional)</label>
                    <input type="text" name="ean" id="f-ean" placeholder="4002051691301">
                </div>
                <div>
                    <label>Amazon ASIN (optional)</label>
                    <input type="text" name="asin" id="f-asin" placeholder="B0002CYR5O">
                </div>
            </div>
            <div class="row">
                <div><label>Min. Spieler</label><input type="number" name="min_players" id="f-minp" min="1"></div>
                <div><label>Max. Spieler</label><input type="number" name="max_players" id="f-maxp" min="1"></div>
                <div><label>Spielzeit (Min.)</label><input type="number" name="playtime" id="f-pt" min="1"></div>
            </div>
            <label>Beschreibung</label>
            <textarea name="description" id="f-desc" rows="2"></textarea>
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
            <?php foreach ($games as $g):
                $boxImgs = json_decode($g['box_images_json'] ?? '{}', true) ?: [];
                $thumb = $g['cover_url'] ?: ($boxImgs['front'] ?? ($g['first_img'] ?? ''));
            ?>
                <div class="card" style="margin-bottom:0; display:flex; flex-direction:column;">
                    <?php if ($thumb): ?>
                        <img src="<?= e($thumb) ?>" alt="<?= e($g['title']) ?>"
                             style="width:100%; height:160px; object-fit:cover; border-radius:6px; margin-bottom:10px; background:#14171b;">
                    <?php endif; ?>
                    <h4 style="margin-top:0; margin-bottom:6px;"><?= e($g['title']) ?></h4>
                    <?php if ($g['min_players'] || $g['playtime']): ?>
                        <div class="muted">
                            <?= ($g['min_players'] && $g['max_players']) ? e($g['min_players'] . '–' . $g['max_players'] . ' Spieler') : '' ?>
                            <?= $g['playtime'] ? ' · ' . e($g['playtime']) . ' Min.' : '' ?>
                        </div>
                    <?php endif; ?>
                    <?php if ($g['description']): ?>
                        <p style="font-size:0.9rem; flex-grow:1;"><?= nl2br(e(mb_strimwidth($g['description'], 0, 140, '...'))) ?></p>
                    <?php endif; ?>
                    <?php if ($g['personal_note']): ?>
                        <p class="muted"><em>Notiz: <?= e($g['personal_note']) ?></em></p>
                    <?php endif; ?>
                    <div class="muted" style="font-size:0.8rem;">
                        <?= (int)$g['img_count'] ?> 2D-Bild(er)
                        <?= (!empty($boxImgs) ? ' · 3D-Box aktiv' : '') ?>
                    </div>
                    <div class="row" style="margin-top:12px;">
                        <a class="btn" href="/game.php?id=<?= (int)$g['id'] ?>">Details / Bilder</a>
                        <?php if ($g['asin']): ?>
                            <a class="btn secondary" target="_blank" href="https://www.amazon.de/dp/<?= urlencode($g['asin']) ?>">Amazon</a>
                        <?php endif; ?>
                        <form method="POST" style="flex:0;">
                            <input type="hidden" name="action" value="remove_game">
                            <input type="hidden" name="ug_id" value="<?= (int)$g['ug_id'] ?>">
                            <button type="submit" class="danger">×</button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<script>
document.getElementById('api-btn').addEventListener('click', async () => {
    const q = document.getElementById('api-query').value.trim();
    const type = document.getElementById('api-type').value;
    const status = document.getElementById('api-status');
    if (!q) return;

    status.textContent = 'Suche läuft...';
    try {
        const res = await fetch(`/api_lookup.php?type=${encodeURIComponent(type)}&q=${encodeURIComponent(q)}`);
        const data = await res.json();
        if (data.error) {
            status.textContent = '❌ ' + data.error;
            return;
        }
        if (data.title) document.getElementById('f-title').value = data.title;
        if (data.ean) document.getElementById('f-ean').value = data.ean;
        if (data.min_players) document.getElementById('f-minp').value = data.min_players;
        if (data.max_players) document.getElementById('f-maxp').value = data.max_players;
        if (data.playtime) document.getElementById('f-pt').value = data.playtime;
        if (data.description) document.getElementById('f-desc').value = data.description;
        if (data.cover_url) document.getElementById('f-cover').value = data.cover_url;
        status.textContent = `✅ Gefunden über ${data.source}! Bitte kurz prüfen und speichern.`;
    } catch (err) {
        status.textContent = '❌ Fehler bei der API-Abfrage.';
    }
});
</script>
</body>
</html>