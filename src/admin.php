<?php
require_once __DIR__ . '/db.php';
require_admin();

$db = get_db();
$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create_user') {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $role = ($_POST['role'] ?? 'user') === 'admin' ? 'admin' : 'user';

        if ($username === '' || strlen($password) < 6) {
            $err = 'Username erforderlich und Passwort mindestens 6 Zeichen.';
        } else {
            try {
                $stmt = $db->prepare("
                    INSERT INTO users (username, password_hash, role, share_slug, is_public)
                    VALUES (:u, :p, :r, :s, 1)
                ");
                $stmt->execute([
                    ':u' => $username,
                    ':p' => password_hash($password, PASSWORD_DEFAULT),
                    ':r' => $role,
                    ':s' => bin2hex(random_bytes(4)),
                ]);
                $msg = "User '{$username}' wurde angelegt.";
            } catch (PDOException $ex) {
                $err = 'Benutzername existiert bereits.';
            }
        }
    }

    if ($action === 'delete_user') {
        $delId = (int)($_POST['user_id'] ?? 0);
        if ($delId === (int)$_SESSION['user_id']) {
            $err = 'Du kannst dich nicht selbst löschen.';
        } else {
            $db->prepare("DELETE FROM users WHERE id = :id")->execute([':id' => $delId]);
            $msg = 'User gelöscht.';
        }
    }
}

$users = $db->query("
    SELECT u.*, (SELECT COUNT(*) FROM user_games ug WHERE ug.user_id = u.id) AS game_count
    FROM users u
    ORDER BY u.id ASC
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Admin – Boardgame Vault</title>
    <link rel="stylesheet" href="/style.css">
</head>
<body>
<nav>
    <div class="inner">
        <strong>Admin Panel</strong>
        <div>
            <a href="/dashboard.php">Meine Sammlung</a>
            <a href="/logout.php">Logout</a>
        </div>
    </div>
</nav>

<div class="container">
    <?php if ($msg): ?><div class="msg"><?= e($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="err"><?= e($err) ?></div><?php endif; ?>

    <div class="card">
        <h3 style="margin-top:0;">Neuen User anlegen</h3>
        <form method="POST">
            <input type="hidden" name="action" value="create_user">
            <div class="row">
                <div>
                    <label>Benutzername</label>
                    <input type="text" name="username" required>
                </div>
                <div>
                    <label>Passwort (min. 6 Zeichen)</label>
                    <input type="password" name="password" required>
                </div>
                <div>
                    <label>Rolle</label>
                    <select name="role">
                        <option value="user">User</option>
                        <option value="admin">Admin</option>
                    </select>
                </div>
            </div>
            <button type="submit">User erstellen</button>
        </form>
    </div>

    <div class="card">
        <h3 style="margin-top:0;">Alle User (<?= count($users) ?>)</h3>
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Username</th>
                    <th>Rolle</th>
                    <th>Spiele</th>
                    <th>Share-Slug</th>
                    <th>Aktion</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $u): ?>
                <tr>
                    <td><?= (int)$u['id'] ?></td>
                    <td><?= e($u['username']) ?></td>
                    <td><?= e($u['role']) ?></td>
                    <td><?= (int)$u['game_count'] ?></td>
                    <td><a href="/share.php?u=<?= e($u['share_slug']) ?>" target="_blank" style="color:var(--accent);"><code><?= e($u['share_slug']) ?></code></a></td>
                    <td>
                        <?php if ((int)$u['id'] !== (int)$_SESSION['user_id']): ?>
                        <form method="POST" onsubmit="return confirm('User wirklich löschen?');">
                            <input type="hidden" name="action" value="delete_user">
                            <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                            <button type="submit" class="danger">Löschen</button>
                        </form>
                        <?php else: ?>
                        <span class="muted">Du</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
</body>
</html>