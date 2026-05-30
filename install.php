<?php

/**
 * Bale Bot Installation Script
 * Run this file once to create database tables
 */

require_once __DIR__ . '/config/database.php';

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST,
        DB_USER,
        DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    // Create database if not exists
    $pdo->exec("CREATE DATABASE IF NOT EXISTS " . DB_NAME . " CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE " . DB_NAME);

    // Users table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            chat_id BIGINT UNIQUE NOT NULL,
            username VARCHAR(255),
            first_name VARCHAR(255),
            last_name VARCHAR(255),
            phone VARCHAR(20),
            full_name VARCHAR(255),
            current_step VARCHAR(50),
            selected_service VARCHAR(50),
            employment_status VARCHAR(50),
            monthly_income VARCHAR(50),
            is_blocked TINYINT(1) DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_chat_id (chat_id),
            INDEX idx_service (selected_service),
            INDEX idx_created (created_at),
            INDEX idx_blocked (is_blocked)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Interactions log table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS interactions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            chat_id BIGINT NOT NULL,
            action VARCHAR(100),
            data TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_chat_id (chat_id),
            INDEX idx_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // User services table (multi-service registrations)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS user_services (
            id INT AUTO_INCREMENT PRIMARY KEY,
            chat_id BIGINT NOT NULL,
            service_name ENUM('webinar','gift','coaching') NOT NULL,

            full_name VARCHAR(255) DEFAULT NULL,
            phone VARCHAR(30) DEFAULT NULL,

            employment_status ENUM('employee','business','jobseeker') DEFAULT NULL,
            monthly_income VARCHAR(64) DEFAULT NULL,

            status ENUM('in_progress','completed') NOT NULL DEFAULT 'in_progress',

            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

            UNIQUE KEY uniq_chat_service (chat_id, service_name),
            INDEX idx_chat (chat_id),
            INDEX idx_service (service_name),
            INDEX idx_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Single admin table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS admin (
            id INT PRIMARY KEY DEFAULT 1,
            username VARCHAR(100) UNIQUE NOT NULL,
            password VARCHAR(255) NOT NULL,
            full_name VARCHAR(255),
            last_login TIMESTAMP NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Broadcast messages table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS broadcasts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            message TEXT NOT NULL,
            media_type VARCHAR(20) NOT NULL DEFAULT 'text',
            media_path VARCHAR(500) NULL,
            target_filter VARCHAR(50) DEFAULT 'all',
            target_chat_ids TEXT NULL,
            total_users INT DEFAULT 0,
            sent_count INT DEFAULT 0,
            failed_count INT DEFAULT 0,
            status ENUM('pending', 'processing', 'completed', 'failed') DEFAULT 'pending',
            started_at TIMESTAMP NULL,
            completed_at TIMESTAMP NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_status (status),
            INDEX idx_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Admin activity log
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS admin_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            action VARCHAR(100),
            details TEXT,
            ip_address VARCHAR(45),
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Create default admin
    $defaultPassword = password_hash('Admin@123', PASSWORD_BCRYPT);
    $pdo->exec("
        INSERT INTO admin (id, username, password, full_name) 
        VALUES (1, 'admin', '$defaultPassword', 'مدیر سیستم')
        ON DUPLICATE KEY UPDATE username=username
    ");

    echo "✅ نصب با موفقیت انجام شد!\n\n";
    echo "📊 جداول ایجاد شده:\n";
    echo "   - users\n";
    echo "   - user_services\n";
    echo "   - interactions\n";
    echo "   - admin\n";
    echo "   - broadcasts\n";
    echo "   - admin_logs\n\n";
    echo "👤 اطلاعات ورود:\n";
    echo "   نام کاربری: admin\n";
    echo "   رمز عبور: Admin@123\n\n";
    echo "⚠️  حتماً رمز عبور را تغییر دهید!\n";
} catch (PDOException $e) {
    die("❌ خطا در نصب: " . $e->getMessage() . "\n");
}
