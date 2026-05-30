<?php

/**
 * Add media columns to broadcasts table (run once on existing installs).
 */

require_once __DIR__ . '/config/database.php';

try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET,
        DB_USER,
        DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $columns = $pdo->query('SHOW COLUMNS FROM broadcasts')->fetchAll(PDO::FETCH_COLUMN);

    if (!in_array('media_type', $columns, true)) {
        $pdo->exec("ALTER TABLE broadcasts ADD COLUMN media_type VARCHAR(20) NOT NULL DEFAULT 'text' AFTER message");
    }

    if (!in_array('media_path', $columns, true)) {
        $pdo->exec('ALTER TABLE broadcasts ADD COLUMN media_path VARCHAR(500) NULL AFTER media_type');
    }

    if (!in_array('target_chat_ids', $columns, true)) {
        $pdo->exec('ALTER TABLE broadcasts ADD COLUMN target_chat_ids TEXT NULL AFTER target_filter');
    }

    echo "✅ جدول broadcasts به‌روزرسانی شد.\n";
} catch (PDOException $e) {
    die('❌ خطا: ' . $e->getMessage() . "\n");
}
