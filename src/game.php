<?php
require_once __DIR__ . '/db.php';

$gameId = (int)($_GET['id'] ?? 0);
$shareSlug = trim($_GET['u'] ?? '');
$db = get_db();

$stmt = $db->prepare("SELECT * FROM games WHERE id = :id LIMIT 1");
$stmt->execute([':id' => $gameId]);
$game = $stmt->fetch();

if (!$game) {
    http_response_code(404);
    die('Spiel nicht gefunden.');
}

// Bearbeitungsrecht prüfen
$canEdit = false;
if (is_logged_in()) {
    if (is_admin()) {
        $canEdit = true;
    } else {
        $chk = $db->prepare("SELECT 1 FROM user_games WHERE user_id = :u AND game_id = :g LIMIT 1");
        $chk->execute([':u' => $_SESSION['user_id'], ':g' => $gameId]);
        $canEdit = (bool)$chk->fetchColumn();
    }
}

$msg = '';
$err = '';
$allowedExt = ['jpg', 'jpeg', 'png', 'webp'];
$sides = [
    'front'  => 'Vorderseite (Cover)',
    'back'   => 'Rückseite',
    'right'  => 'Rechte Seite',
    'left'   => 'Linke Seite',
    'top'    => 'Oben',
    'bottom' => 'Unten',
];

$boxImages = json_decode($game['box_images_json'] ?? '{}', true) ?: [];
$uploadDir = '/var/www/html/uploads/games/' . $gameId;

if ($canEdit && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // 1. 2D-Bild mit Titel hochladen
    if ($action === 'upload_2d') {
        $imgTitle = trim($_POST['img_title'] ?? '');
        if ($imgTitle === '') {
            $err = 'Bitte einen Titel für das Bild angeben.';
        } elseif (!empty($_FILES['image_file']['name']) && $_FILES['image_file']['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES['image_file']['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, $allowedExt, true)) {
                $err = 'Ungültiges Bildformat. Erlaubt: jpg, png, webp.';
            } else {
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0775, true);
                }
                $fileName = '2d_' . time() . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
                if (move_uploaded_file($_FILES['image_file']['tmp_name'], $uploadDir . '/' . $fileName)) {
                    $filePath = '/uploads/games/' . $gameId . '/' . $fileName;
                    $db->prepare("INSERT INTO game_images (game_id, title, file_path) VALUES (:g, :t, :p)")
                       ->execute([':g' => $gameId, ':t' => $imgTitle, ':p' => $filePath]);
                    $msg = '2D-Bild gespeichert!';
                } else {
                    $err = 'Fehler beim Speichern der Datei (Rechte auf /uploads prüfen).';
                }
            }
        } else {
            $err = 'Bitte eine Bilddatei auswählen.';
        }
    }

    // 2. 2D-Bild löschen
    if ($action === 'delete_2d') {
        $imgId = (int)($_POST['img_id'] ?? 0);
        $iStmt = $db->prepare("SELECT file_path FROM game_images WHERE id = :id AND game_id = :g");
        $iStmt->execute([':id' => $imgId, ':g' => $gameId]);
        $file = $iStmt->fetchColumn();
        if ($file) {
            $abs = '/var/www/html' . $file;
            if (is_file($abs)) @unlink($abs);
            $db->prepare("DELETE FROM game_images WHERE id = :id")->execute([':id' => $imgId]);
            $msg = 'Bild gelöscht.';
        }
    }

    // 3. Optionale 3D-Box speichern
    if ($action === 'save_3d') {
        $w = max(10, (int)($_POST['width_mm'] ?? 200));
        $h = max(10, (int)($_POST['height_mm'] ?? 295));
        $d = max(10, (int)($_POST['depth_mm'] ?? 70));
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0775, true);
        }

        foreach (array_keys($sides) as $side) {
            if (!empty($_FILES[$side]['name']) && $_FILES[$side]['error'] === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($_FILES[$side]['name'], PATHINFO_EXTENSION));
                if (!in_array($ext, $allowedExt, true)) {
                    $err = "Ungültiges Bildformat bei '{$side}'.";
                    continue;
                }
                $fileName = $side . '_' . time() . '.' . $ext;
                if (move_uploaded_file($_FILES[$side]['tmp_name'], $uploadDir . '/' . $fileName)) {
                    $boxImages[$side] = '/uploads/games/' . $gameId . '/' . $fileName;
                }
            }
        }

        $db->prepare("UPDATE games SET width_mm = :w, height_mm = :h, depth_mm = :d, box_images_json = :img WHERE id = :id")
           ->execute([':w' => $w, ':h' => $h, ':d' => $d, ':img' => json_encode($boxImages), ':id' => $gameId]);

        $stmt->execute([':id' => $gameId]);
        $game = $stmt->fetch();
        $msg = '3D-Box gespeichert!';
    }
}

// Alle 2D-Bilder laden
$giStmt = $db->prepare("SELECT * FROM game_images WHERE game_id = :g ORDER BY id DESC");
$giStmt->execute([':g' => $gameId]);
$gallery = $giStmt->fetchAll();

$backUrl = $shareSlug ? '/share.php?u=' . urlencode($shareSlug) : '/dashboard.php';
$wMm = (int)($game['width_mm'] ?: 200);
$hMm = (int)($game['height_mm'] ?: 295);
$dMm = (int)($game['depth_mm'] ?: 70);

$has3D = !empty($boxImages) || !empty($game['cover_url']);
$texturesForJs = [
    'right'  => $boxImages['right']  ?? '',
    'left'   => $boxImages['left']   ?? '',
    'top'    => $boxImages['top']    ?? '',
    'bottom' => $boxImages['bottom'] ?? '',
    'front'  => $boxImages['front']  ?? ($game['cover_url'] ?? ''),
    'back'   => $boxImages['back']   ?? '',
];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title><?= e($game['title']) ?> – Details</title>
    <link rel="stylesheet" href="/style.css">
    <style>
        #box-canvas-wrap {
            width: 100%;
            height: 360px;
            background: radial-gradient(circle at center, #252a33 0%, #121417 75%);
            border-radius: 10px;
            border: 1px solid var(--border);
            overflow: hidden;
            position: relative;
        }
        .hint-badge {
            position: absolute;
            bottom: 10px;
            right: 12px;
            font-size: 0.78rem;
            color: var(--muted);
            background: rgba(18,20,23,0.75);
            padding: 4px 9px;
            border-radius: 20px;
            pointer-events: none;
        }
    </style>
</head>
<body>
<nav>
    <div class="inner">
        <strong><?= e($game['title']) ?></strong>
        <a href="<?= e($backUrl) ?>">← Zurück</a>
    </div>
</nav>

<div class="container">
    <?php if ($msg): ?><div class="msg"><?= e($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="err"><?= e($err) ?></div><?php endif; ?>

    <!-- Basis-Infos -->
    <div class="card">
        <h2 style="margin: 0 0 6px 0;"><?= e($game['title']) ?></h2>
        <p class="muted" style="margin: 0 0 10px 0;">
            <?= ($game['min_players'] && $game['max_players']) ? e($game['min_players'] . '–' . $game['max_players'] . ' Spieler') : '' ?>
            <?= $game['playtime'] ? ' · ' . e($game['playtime']) . ' Min.' : '' ?>
            <?= $game['ean'] ? ' · EAN: ' . e($game['ean']) : '' ?>
        </p>
        <?php if ($game['description']): ?>
            <p><?= nl2br(e($game['description'])) ?></p>
        <?php endif; ?>
        <?php if ($game['asin']): ?>
            <a class="btn" target="_blank" href="https://www.amazon.de/dp/<?= urlencode($game['asin']) ?>">Auf Amazon ansehen</a>
        <?php endif; ?>
    </div>

    <!-- 2D-Bildergalerie (mit Titel) -->
    <div class="card">
        <h3 style="margin-top:0;">2D-Bilder (<?= count($gallery) ?>)</h3>

        <?php if ($canEdit): ?>
        <form method="POST" enctype="multipart/form-data" style="margin-bottom:18px; padding-bottom:14px; border-bottom:1px solid var(--border);">
            <input type="hidden" name="action" value="upload_2d">
            <div class="row">
                <div>
                    <label>Bild-Titel *</label>
                    <input type="text" name="img_title" required placeholder="z. B. Spielbrett aufgebaut">
                </div>
                <div>
                    <label>Bilddatei (jpg, png, webp) *</label>
                    <input type="file" name="image_file" accept="image/jpeg,image/png,image/webp" required>
                </div>
            </div>
            <button type="submit">2D-Bild hochladen</button>
        </form>
        <?php endif; ?>

        <?php if (!$gallery): ?>
            <p class="muted">Noch keine 2D-Bilder hochgeladen.</p>
        <?php else: ?>
            <div class="grid">
                <?php foreach ($gallery as $img): ?>
                    <div style="background:#14171b; border:1px solid var(--border); border-radius:8px; padding:10px;">
                        <a href="<?= e($img['file_path']) ?>" target="_blank">
                            <img src="<?= e($img['file_path']) ?>" alt="<?= e($img['title']) ?>"
                                 style="width:100%; height:180px; object-fit:cover; border-radius:6px;">
                        </a>
                        <div style="display:flex; justify-content:space-between; align-items:center; margin-top:8px; gap:8px;">
                            <strong style="font-size:0.9rem;"><?= e($img['title']) ?></strong>
                            <?php if ($canEdit): ?>
                            <form method="POST" onsubmit="return confirm('Bild wirklich löschen?');">
                                <input type="hidden" name="action" value="delete_2d">
                                <input type="hidden" name="img_id" value="<?= (int)$img['id'] ?>">
                                <button type="submit" class="danger" style="padding:4px 9px;">×</button>
                            </form>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Optionale 3D-Box -->
    <?php if ($has3D || $canEdit): ?>
    <div class="card">
        <h3 style="margin-top:0;">3D-Box (Optional)</h3>
        <?php if ($has3D): ?>
            <div id="box-canvas-wrap" style="margin-bottom:14px;">
                <div class="hint-badge">Ziehen zum Drehen · Scrollen zum Zoomen</div>
            </div>
        <?php else: ?>
            <p class="muted">Noch keine 3D-Box hinterlegt.</p>
        <?php endif; ?>

        <?php if ($canEdit): ?>
        <details>
            <summary style="cursor:pointer; color:var(--accent);">3D-Box konfigurieren (Maße & Seitenfotos)</summary>
            <form method="POST" enctype="multipart/form-data" style="margin-top:14px;">
                <input type="hidden" name="action" value="save_3d">
                <div class="row">
                    <div><label>Breite (mm)</label><input type="number" name="width_mm" value="<?= $wMm ?>" min="10"></div>
                    <div><label>Höhe (mm)</label><input type="number" name="height_mm" value="<?= $hMm ?>" min="10"></div>
                    <div><label>Tiefe (mm)</label><input type="number" name="depth_mm" value="<?= $dMm ?>" min="10"></div>
                </div>
                <div class="grid" style="margin-bottom:14px;">
                    <?php foreach ($sides as $key => $label): ?>
                        <div>
                            <label><?= e($label) ?></label>
                            <input type="file" name="<?= $key ?>" accept="image/jpeg,image/png,image/webp">
                            <?php if (!empty($boxImages[$key])): ?>
                                <div class="muted" style="font-size:0.75rem; margin-top:-8px;">Vorhanden ✓</div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                <button type="submit">3D-Box speichern</button>
            </form>
        </details>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<?php if ($has3D): ?>
<script type="importmap">
{
  "imports": {
    "three": "https://unpkg.com/three@0.170.0/build/three.module.js",
    "three/addons/": "https://unpkg.com/three@0.170.0/examples/jsm/"
  }
}
</script>
<script type="module">
import * as THREE from 'three';
import { OrbitControls } from 'three/addons/controls/OrbitControls.js';

const wrap = document.getElementById('box-canvas-wrap');
const scene = new THREE.Scene();

const camera = new THREE.PerspectiveCamera(40, wrap.clientWidth / wrap.clientHeight, 0.1, 100);
camera.position.set(2.2, 1.4, 3.8);

const renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true });
renderer.setSize(wrap.clientWidth, wrap.clientHeight);
renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));
wrap.appendChild(renderer.domElement);

const controls = new OrbitControls(camera, renderer.domElement);
controls.enableDamping = true;
controls.minDistance = 1.5;
controls.maxDistance = 8;

scene.add(new THREE.AmbientLight(0xffffff, 1.1));
const dirLight = new THREE.DirectionalLight(0xffffff, 0.9);
dirLight.position.set(4, 6, 5);
scene.add(dirLight);
const backLight = new THREE.DirectionalLight(0x88aaff, 0.4);
backLight.position.set(-4, -2, -4);
scene.add(backLight);

const wMm = <?= $wMm ?>;
const hMm = <?= $hMm ?>;
const dMm = <?= $dMm ?>;
const maxDim = Math.max(wMm, hMm, dMm);
const scale = 2.2 / maxDim;

const geometry = new THREE.BoxGeometry(wMm * scale, hMm * scale, dMm * scale);
const loader = new THREE.TextureLoader();
loader.setCrossOrigin('anonymous');

const texUrls = <?= json_encode(array_values($texturesForJs)) ?>;
const materials = texUrls.map((url) => {
    if (!url) {
        return new THREE.MeshStandardMaterial({ color: 0x262b33, roughness: 0.7 });
    }
    const tex = loader.load(url, undefined, undefined, () => {});
    tex.colorSpace = THREE.SRGBColorSpace;
    return new THREE.MeshStandardMaterial({ map: tex, roughness: 0.6 });
});

const boxMesh = new THREE.Mesh(geometry, materials);
boxMesh.rotation.y = -0.35;
scene.add(boxMesh);

function animate() {
    requestAnimationFrame(animate);
    controls.update();
    renderer.render(scene, camera);
}
animate();

window.addEventListener('resize', () => {
    camera.aspect = wrap.clientWidth / wrap.clientHeight;
    camera.updateProjectionMatrix();
    renderer.setSize(wrap.clientWidth, wrap.clientHeight);
});
</script>
<?php endif; ?>
</body>
</html>