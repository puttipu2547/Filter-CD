<?php
// register.php - หน้าลงทะเบียนผู้ใช้งานใหม่ พร้อมระบบแยกข้อมูลอิสระ (Multi-Tenant Data Isolation)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/auth.php';

// ถ้าล็อกอินอยู่แล้วให้ไปหน้าหลัก
if (!empty($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = (string)($_POST['password'] ?? '');
    $confirm_password = (string)($_POST['confirm_password'] ?? '');

    if ($username === '' || $password === '') {
        $error = 'กรุณากรอกชื่อผู้ใช้และรหัสผ่านให้ครบถ้วน';
    } elseif (mb_strlen($username) < 3 || mb_strlen($username) > 30) {
        $error = 'ชื่อผู้ใช้ต้องมีความยาวระหว่าง 3 - 30 ตัวอักษร';
    } elseif (!preg_match('/^[a-zA-Z0-9_.-]+$/', $username)) {
        $error = 'ชื่อผู้ใช้ต้องเป็นตัวอักษรภาษาอังกฤษ ตัวเลข หรือขีดกลาง/ขีดล่างเท่านั้น';
    } elseif (strlen($password) < 4) {
        $error = 'รหัสผ่านต้องมีความยาวอย่างน้อย 4 ตัวอักษร';
    } elseif ($password !== $confirm_password) {
        $error = 'รหัสผ่านยืนยันไม่ตรงกัน';
    } else {
        // เช็คว่าชื่อผู้ใช้ซ้ำหรือไม่
        $checkStmt = $pdo->prepare("SELECT id FROM users WHERE username = :u LIMIT 1");
        $checkStmt->execute([':u' => $username]);
        if ($checkStmt->fetch()) {
            $error = 'ชื่อผู้ใช้นี้ถูกใช้งานแล้ว กรุณาเลือกชื่ออื่น';
        } else {
            // สร้างผู้ใช้ใหม่
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
            $insertStmt = $pdo->prepare("INSERT INTO users (username, password_hash, role) VALUES (:u, :p, 'user')");
            $insertStmt->execute([
                ':u' => $username,
                ':p' => $passwordHash
            ]);

            $newUserId = (int)$pdo->lastInsertId();

            // ล็อกอินให้อัตโนมัติและนำเข้าสู่ระบบทันที
            session_regenerate_id(true);
            $_SESSION['user_id'] = $newUserId;
            $_SESSION['username'] = $username;
            $_SESSION['role'] = 'user';

            header('Location: index.php');
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ลงทะเบียนผู้ใช้ใหม่ - Data Search & Filter System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Sarabun', 'Leelawadee UI', Tahoma, sans-serif;
            background-color: #0f172a;
            color: #f8fafc;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
        }
        .register-card {
            background-color: #1e293b;
            border: 1px solid #334155;
            border-radius: 14px;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.4), 0 8px 10px -6px rgba(0, 0, 0, 0.3);
            width: 100%;
            max-width: 420px;
            overflow: hidden;
        }
        .register-header {
            background: linear-gradient(135deg, #059669, #0d9488);
            padding: 24px 20px;
            text-align: center;
        }
        .form-control {
            background-color: #0f172a;
            border-color: #334155;
            color: #f8fafc;
        }
        .form-control:focus {
            background-color: #0f172a;
            border-color: #10b981;
            color: #f8fafc;
            box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.25);
        }
        .btn-register {
            background-color: #059669;
            border-color: #047857;
            padding: 9px;
            font-weight: 600;
            color: #ffffff;
        }
        .btn-register:hover {
            background-color: #047857;
            border-color: #065f46;
            color: #ffffff;
        }
    </style>
</head>
<body>

<div class="register-card">
    <div class="register-header">
        <i class="bi bi-person-plus-fill fs-1 text-white opacity-75 mb-2 d-inline-block"></i>
        <h5 class="fw-bold text-white mb-0">สร้างบัญชีผู้ใช้ใหม่</h5>
        <small class="text-white-50">พื้นที่จัดเก็บและฐานข้อมูลแยกอิสระส่วนตัว 100%</small>
    </div>

    <div class="p-4">
        <?php if ($error !== ''): ?>
            <div class="alert alert-danger py-2 px-3 small d-flex align-items-center mb-3" role="alert">
                <i class="bi bi-exclamation-circle-fill me-2 fs-5"></i>
                <div><?= htmlspecialchars($error) ?></div>
            </div>
        <?php endif; ?>

        <form method="POST" action="register.php">
            <div class="mb-3">
                <label class="form-label small text-light fw-semibold">ชื่อผู้ใช้ (Username)</label>
                <div class="input-group">
                    <span class="input-group-text bg-dark border-secondary text-secondary"><i class="bi bi-person-fill"></i></span>
                    <input type="text" name="username" class="form-control" placeholder="ภาษาอังกฤษหรือตัวเลข (เช่น user1)" required autofocus value="<?= htmlspecialchars($_POST['username'] ?? '') ?>">
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label small text-light fw-semibold">รหัสผ่าน (Password)</label>
                <div class="input-group">
                    <span class="input-group-text bg-dark border-secondary text-secondary"><i class="bi bi-lock-fill"></i></span>
                    <input type="password" name="password" class="form-control" placeholder="ความยาวอย่างน้อย 4 ตัวอักษร" required>
                </div>
            </div>

            <div class="mb-4">
                <label class="form-label small text-light fw-semibold">ยืนยันรหัสผ่าน (Confirm Password)</label>
                <div class="input-group">
                    <span class="input-group-text bg-dark border-secondary text-secondary"><i class="bi bi-shield-lock-fill"></i></span>
                    <input type="password" name="confirm_password" class="form-control" placeholder="พิมพ์รหัสผ่านอีกครั้ง" required>
                </div>
            </div>

            <button type="submit" class="btn btn-register w-100 mb-2">
                <i class="bi bi-check-circle-fill me-1"></i> สมัครสมาชิก
            </button>
        </form>

        <div class="text-center mt-3 pt-3 border-top border-secondary">
            <span class="small text-muted">มีบัญชีอยู่แล้ว?</span>
            <a href="login.php" class="small text-decoration-none fw-semibold ms-1" style="color: #38bdf8;">
                <i class="bi bi-box-arrow-in-right me-1"></i>เข้าสู่ระบบ
            </a>
        </div>
    </div>
</div>

</body>
</html>
