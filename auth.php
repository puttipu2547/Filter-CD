<?php
// auth.php - เซสชันและฟังก์ชันความปลอดภัยระบบ Login
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/db.php';

// Auto-migration: ตรวจสอบและสร้างตาราง users
$pdo->exec("CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(100) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role VARCHAR(50) DEFAULT 'user',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

// Auto-migration: ตรวจสอบและเพิ่มบัญชี admin เริ่มต้น (admin / admin123)
try {
    $adminCheck = $pdo->prepare("SELECT id FROM users WHERE username = 'admin' LIMIT 1");
    $adminCheck->execute();
    $adminUser = $adminCheck->fetch();
    if (!$adminUser) {
        $hash = password_hash('admin123', PASSWORD_DEFAULT);
        $insAdmin = $pdo->prepare("INSERT INTO users (id, username, password_hash, role) VALUES (1, 'admin', :pwd, 'admin')");
        $insAdmin->execute([':pwd' => $hash]);
    }
} catch (Exception $e) {}

// Auto-migration: ผูก user_id ให้ตารางข้อมูลหลักทั้งหมด
try {
    // 1. excel_records
    $colCheck = $pdo->query("SHOW COLUMNS FROM excel_records LIKE 'user_id'")->fetch();
    if (!$colCheck) {
        $pdo->exec("ALTER TABLE excel_records ADD COLUMN user_id INT DEFAULT 1 AFTER id, ADD INDEX idx_user_id (user_id)");
        $pdo->exec("UPDATE excel_records SET user_id = 1 WHERE user_id IS NULL OR user_id = 0");
    }

    // 2. excel_schema
    $colCheck = $pdo->query("SHOW COLUMNS FROM excel_schema LIKE 'user_id'")->fetch();
    if (!$colCheck) {
        $pdo->exec("ALTER TABLE excel_schema ADD COLUMN user_id INT DEFAULT 1 AFTER id, ADD INDEX idx_schema_user (user_id)");
        $pdo->exec("UPDATE excel_schema SET user_id = 1 WHERE user_id IS NULL OR user_id = 0");
        // ปรับ UNIQUE column_key ให้เป็น UNIQUE(user_id, column_key)
        try {
            $pdo->exec("ALTER TABLE excel_schema DROP INDEX column_key");
        } catch (Exception $ex) {}
        try {
            $pdo->exec("ALTER TABLE excel_schema ADD UNIQUE KEY uq_user_col (user_id, column_key)");
        } catch (Exception $ex) {}
    }

    // 3. saved_datasets
    $tblExists = $pdo->query("SHOW TABLES LIKE 'saved_datasets'")->fetch();
    if ($tblExists) {
        $colCheck = $pdo->query("SHOW COLUMNS FROM saved_datasets LIKE 'user_id'")->fetch();
        if (!$colCheck) {
            $pdo->exec("ALTER TABLE saved_datasets ADD COLUMN user_id INT DEFAULT 1 AFTER id, ADD INDEX idx_ds_user (user_id)");
            $pdo->exec("UPDATE saved_datasets SET user_id = 1 WHERE user_id IS NULL OR user_id = 0");
        }
    }

    // 4. filter_presets
    $tblExists = $pdo->query("SHOW TABLES LIKE 'filter_presets'")->fetch();
    if ($tblExists) {
        $colCheck = $pdo->query("SHOW COLUMNS FROM filter_presets LIKE 'user_id'")->fetch();
        if (!$colCheck) {
            $pdo->exec("ALTER TABLE filter_presets ADD COLUMN user_id INT DEFAULT 1 AFTER id, ADD INDEX idx_fp_user (user_id)");
            $pdo->exec("UPDATE filter_presets SET user_id = 1 WHERE user_id IS NULL OR user_id = 0");
        }
    }
} catch (Exception $e) {}

// ฟังก์ชันตรวจสอบสิทธิ์การเข้าใช้งาน
function requireLogin() {
    if (empty($_SESSION['user_id'])) {
        header('Location: login.php');
        exit;
    }
}

// ข้อมูล User ที่กำลังล็อกอิน
function getCurrentUser() {
    return [
        'id' => (int)($_SESSION['user_id'] ?? 0),
        'username' => $_SESSION['username'] ?? '',
        'role' => $_SESSION['role'] ?? 'user'
    ];
}
