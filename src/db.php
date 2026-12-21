<?php
require_once __DIR__ . '/config.php';

function get_db(): PDO {
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $dir = dirname(DB_PATH);
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }

    $pdo = new PDO('sqlite:' . DB_PATH);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON;');

    // Schema anlegen
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT UNIQUE NOT NULL,
            password_hash TEXT NOT NULL,
            role TEXT NOT NULL DEFAULT 'user',
            share_slug TEXT UNIQUE NOT NULL,
            is_public INTEGER NOT NULL DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );

        CREATE TABLE IF NOT EXISTS games (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            title TEXT NOT NULL,
            description TEXT,
            ean TEXT,
            asin TEXT,
            min_players INTEGER,
            max_players INTEGER,
            playtime INTEGER,
            width_mm INTEGER,
            height_mm INTEGER,
            depth_mm INTEGER,
            cover_url TEXT,
            model_glb_path TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );

        CREATE TABLE IF NOT EXISTS user_games (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            game_id INTEGER NOT NULL,
            personal_note TEXT,
            added_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE(user_id, game_id),
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (game_id) REFERENCES games(id) ON DELETE CASCADE
        );
    ");

    // Initialen Admin aus .env anlegen, falls noch kein Admin existiert
    $adminCount = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
    if ($adminCount === 0) {
        $initUser = getenv('INIT_ADMIN_USER') ?: 'admin';
        $initPass = getenv('INIT_ADMIN_PASS') ?: 'admin123';
        $slug = bin2hex(random_bytes(4));

        $stmt = $pdo->prepare("
            INSERT INTO users (username, password_hash, role, share_slug, is_public)
            VALUES (:u, :p, 'admin', :s, 1)
        ");
        $stmt->execute([
            ':u' => $initUser,
            ':p' => password_hash($initPass, PASSWORD_DEFAULT),
            ':s' => $slug,
        ]);
    }

    // Auto-Migration: 3D-Box-Texturen
    $cols = $pdo->query("PRAGMA table_info(games)")->fetchAll(PDO::FETCH_COLUMN, 1);
    if (!in_array('box_images_json', $cols, true)) {
        $pdo->exec("ALTER TABLE games ADD COLUMN box_images_json TEXT");
    }

    // Auto-Migration: Tabelle für optionale 2D-Galerie-Bilder mit Titel
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS game_images (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            game_id INTEGER NOT NULL,
            title TEXT NOT NULL,
            file_path TEXT NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (game_id) REFERENCES games(id) ON DELETE CASCADE
        );
    ");

    return $pdo;
}