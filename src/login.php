<?php
require_once __DIR__ . '/db.php';

if (is_logged_in()) {
    header('Location: /dashboard.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    $db = get_db();
    $stmt = $db->prepare("SELECT * FROM users WHERE username = :u");
    $stmt->execute([':u' => $username]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['role'] = $user['role'];
        header('Location: /dashboard.php');
        exit;
    } else {
        $error = 'Benutzername oder Passwort falsch.';
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Login – Boardgame Vault</title>
    <link rel="stylesheet" href="/style.css">
</head>
<body>
<div class="container" style="max-width: 400px; margin-top: 80px;">
    <div class="card">
        <h2 style="margin-top:0;">Boardgame Vault</h2>
        <?php if ($error): ?><div class="err"><?= e($error) ?></div><?php endif; ?>
        <form method="POST">
            <label>Benutzername</label>
            <input type="text" name="username" required autofocus>
            <label>Passwort</label>
            <input type="password" name="password" required>
            <button type="submit" style="width:100%;">Anmelden</button>
        </form>
        <p class="muted" style="margin-bottom:0; margin-top:12px;">
            Zugang nur auf Einladung durch einen Administrator.
        </p>
    </div>
</div>
</body>
</html>