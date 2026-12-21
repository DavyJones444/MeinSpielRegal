<?php
// Sichere Session-Einstellungen
session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

define('DB_PATH', '/var/www/data/app.sqlite');
define('BGDB_API_KEY', getenv('BGDB_API_KEY') ?: '');

function e(?string $str): string {
    return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
}

function is_logged_in(): bool {
    return isset($_SESSION['user_id']);
}

function is_admin(): bool {
    return ($_SESSION['role'] ?? '') === 'admin';
}

function require_login(): void {
    if (!is_logged_in()) {
        header('Location: /login.php');
        exit;
    }
}

function require_admin(): void {
    require_login();
    if (!is_admin()) {
        http_response_code(403);
        die('Zugriff verweigert: Nur für Administratoren.');
    }
}