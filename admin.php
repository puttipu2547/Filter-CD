<?php
// admin.php - หน้าจัดการผู้ใช้สำหรับสิทธิ์ Admin เท่านั้น
define('APP_VERSION', '4.2.3');
require_once __DIR__ . '/auth.php';
requireLogin();

$currentUser = getCurrentUser();
if ($currentUser['role'] !== 'admin') {
    header('Location: index.php');
    exit;
}

$msg = '';
$err = '';

// จัดการ Action: รีเซ็ตรหัสผ่าน, เปลี่ยนบทบาท, หรือลบผู้ใช้
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $targetId = (int)($_POST['user_id'] ?? 0);

    if ($targetId === $currentUser['id'] && in_array($action, ['delete', 'change_role'])) {
        $err = 'ไม่สามารถลบหรือเปลี่ยนบทบาทของตัวเองได้';
    } elseif ($action === 'delete') {
        // ลบข้อมูลของผู้ใช้คนนี้ทั้งหมดเพื่อเคลียร์พื้นที่
        $pdo->prepare("DELETE FROM excel_records WHERE user_id = :uid")->execute([':uid' => $targetId]);
        $pdo->prepare("DELETE FROM excel_schema WHERE user_id = :uid")->execute([':uid' => $targetId]);
        $pdo->prepare("DELETE FROM saved_datasets WHERE user_id = :uid")->execute([':uid' => $targetId]);
        $pdo->prepare("DELETE FROM filter_presets WHERE user_id = :uid")->execute([':uid' => $targetId]);
        $pdo->prepare("DELETE FROM users WHERE id = :uid")->execute([':uid' => $targetId]);
        $msg = 'ลบผู้ใช้และข้อมูลทั้งหมดของผู้ใช้สำเร็จ';
    } elseif ($action === 'reset_pwd') {
        $newPwd = trim($_POST['new_password'] ?? '');
        if (strlen($newPwd) >= 4) {
            $hash = password_hash($newPwd, PASSWORD_DEFAULT);
            $pdo->prepare("UPDATE users SET password_hash = :p WHERE id = :uid")->execute([':p' => $hash, ':uid' => $targetId]);
            $msg = 'รีเซ็ตรหัสผ่านเรียบร้อย';
        } else {
            $err = 'รหัสผ่านต้องมีอย่างน้อย 4 ตัวอักษร';
        }
    }
}

// ดึงรายชื่อผู้ใช้พร้อมสถิติจำนวนข้อมูลของแต่ละคน
$usersStmt = $pdo->query("
    SELECT u.id, u.username, u.role, u.created_at,
           COUNT(DISTINCT r.id) AS record_count,
           COUNT(DISTINCT d.id) AS dataset_count
    FROM users u
    LEFT JOIN excel_records r ON u.id = r.user_id
    LEFT JOIN saved_datasets d ON u.id = d.user_id
    GROUP BY u.id
    ORDER BY u.id ASC
");
$users = $usersStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - จัดการผู้ใช้</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700&family=Prompt:wght@300;400;500;600&display=swap" rel="stylesheet">
    <style>
        body { background: #0f172a; color: #f8fafc; font-family: 'Plus Jakarta Sans', 'Prompt', sans-serif; font-size: 0.88rem; min-height: 100vh; }
        .admin-nav { background: #1e293b; border-bottom: 1px solid #334155; }
        .card-dark { background: #1e293b; border: 1px solid #334155; border-radius: 12px; }
        .table-dark-custom { color: #f8fafc; border-color: #334155; vertical-align: middle; }
        .table-dark-custom th { background: #111827; color: #94a3b8; font-weight: 600; font-size: 0.8rem; text-transform: uppercase; padding: 12px; }
        .table-dark-custom td { padding: 12px; background: transparent; border-color: #334155; }
        .form-control-dark { background: #0f172a; border: 1px solid #334155; color: #fff; }
        .form-control-dark:focus { background: #0f172a; border-color: #6366f1; color: #fff; box-shadow: none; }
    </style>
</head>
<body>

<nav class="navbar admin-nav py-2 px-3 mb-4 sticky-top">
    <div class="container-fluid d-flex justify-content-between align-items-center">
        <div class="d-flex align-items-center gap-2">
            <i class="bi bi-shield-lock-fill text-primary fs-4" style="color: #818cf8 !important;"></i>
            <span class="fw-bold fs-6 text-white">Admin Control Panel</span>
            <span class="badge bg-danger ms-2" style="font-size: 0.7rem;">Admin Mode Only</span>
        </div>
        <div class="d-flex align-items-center gap-3">
            <span class="text-slate-300 small"><i class="bi bi-person-circle me-1"></i> <?= htmlspecialchars($currentUser['username']) ?></span>
            <a href="logout.php" class="btn btn-outline-danger btn-sm py-1 px-3 fw-semibold">
                <i class="bi bi-box-arrow-right me-1"></i> ออกจากระบบ
            </a>
            <span class="badge" style="background:#334155; color:#94a3b8;">v<?= APP_VERSION ?></span>
        </div>
    </div>
</nav>

<div class="container pb-5">
    <?php if ($msg): ?>
        <div class="alert alert-success py-2 small shadow-sm mb-3"><i class="bi bi-check-circle-fill me-1"></i> <?= htmlspecialchars($msg) ?></div>
    <?php endif; ?>
    <?php if ($err): ?>
        <div class="alert alert-danger py-2 small shadow-sm mb-3"><i class="bi bi-exclamation-circle-fill me-1"></i> <?= htmlspecialchars($err) ?></div>
    <?php endif; ?>

    <div class="card card-dark shadow-lg">
        <div class="card-header bg-transparent border-bottom border-secondary d-flex justify-content-between align-items-center py-3">
            <div>
                <h5 class="fw-bold text-white mb-0"><i class="bi bi-people-fill me-2 text-indigo" style="color:#818cf8;"></i> จัดการรายชื่อผู้ใช้งานในระบบ</h5>
                <small class="text-muted">ข้อมูลของผู้ใช้แต่ละคนจะแยกฐานข้อมูลอิสระขาดจากกันโดยสิ้นเชิง</small>
            </div>
            <span class="badge bg-primary px-3 py-2 fs-6">รวม <?= count($users) ?> ผู้ใช้</span>
        </div>
        <div class="table-responsive">
            <table class="table table-dark-custom m-0">
                <thead>
                    <tr>
                        <th style="width: 60px;">ID</th>
                        <th>ชื่อผู้ใช้ (Username)</th>
                        <th>สถานะ (Role)</th>
                        <th>ข้อมูลที่บันทึก (Records)</th>
                        <th>ชุด Snapshot</th>
                        <th>วันที่สร้างบัญชี</th>
                        <th class="text-end" style="width: 220px;">การจัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $u): ?>
                    <tr>
                        <td class="text-muted">#<?= $u['id'] ?></td>
                        <td>
                            <strong class="text-white"><?= htmlspecialchars($u['username']) ?></strong>
                            <?php if ($u['id'] === $currentUser['id']): ?>
                                <span class="badge bg-secondary ms-1" style="font-size:0.68rem;">(บัญชีคุณ)</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($u['role'] === 'admin'): ?>
                                <span class="badge bg-danger">ADMIN</span>
                            <?php else: ?>
                                <span class="badge bg-info text-dark">USER</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="badge bg-dark border border-secondary text-light px-2 py-1">
                                <i class="bi bi-database me-1 text-primary"></i> <?= number_format($u['record_count']) ?> แถว
                            </span>
                        </td>
                        <td>
                            <span class="badge bg-dark border border-secondary text-light px-2 py-1">
                                <i class="bi bi-folder2-open me-1 text-warning"></i> <?= $u['dataset_count'] ?> ชุด
                            </span>
                        </td>
                        <td class="text-muted small"><?= date('d/m/Y H:i', strtotime($u['created_at'])) ?></td>
                        <td class="text-end">
                            <button type="button" class="btn btn-sm btn-outline-warning py-1 px-2" onclick="openResetModal(<?= $u['id'] ?>, '<?= htmlspecialchars($u['username']) ?>')">
                                <i class="bi bi-key-fill"></i> รีเซ็ตรหัส
                            </button>
                            <?php if ($u['id'] !== $currentUser['id']): ?>
                                <button type="button" class="btn btn-sm btn-outline-danger py-1 px-2 ms-1" onclick="confirmDelete(<?= $u['id'] ?>, '<?= htmlspecialchars($u['username']) ?>')">
                                    <i class="bi bi-trash3-fill"></i> ลบ
                                </button>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal Reset Password -->
<div class="modal fade" id="resetModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <form method="POST" action="admin.php" class="modal-content card-dark">
            <input type="hidden" name="action" value="reset_pwd">
            <input type="hidden" name="user_id" id="resetUserId">
            <div class="modal-header border-secondary">
                <h6 class="modal-title text-white"><i class="bi bi-key-fill text-warning me-1"></i> ตั้งรหัสผ่านใหม่: <span id="resetUsername" class="text-info"></span></h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <label class="form-label small text-muted">รหัสผ่านใหม่</label>
                <input type="password" name="new_password" class="form-control form-control-dark form-control-sm" required minlength="4" placeholder="ขั้นต่ำ 4 ตัวอักษร">
            </div>
            <div class="modal-footer border-secondary py-1">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">ยกเลิก</button>
                <button type="submit" class="btn btn-warning btn-sm">บันทึกรหัสผ่าน</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Confirm Delete -->
<div class="modal fade" id="deleteModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <form method="POST" action="admin.php" class="modal-content card-dark">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="user_id" id="deleteUserId">
            <div class="modal-header border-secondary">
                <h6 class="modal-title text-danger"><i class="bi bi-trash3-fill me-1"></i> ยืนยันการลบผู้ใช้</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body small text-slate-300">
                คุณแน่ใจหรือไม่ว่าต้องการลบผู้ใช้ <strong id="deleteUsername" class="text-danger"></strong> ?<br>
                <span class="text-danger-emphasis">ข้อมูลทั้งหมดของผู้ใช้รายนี้จะถูกลบทิ้งอย่างถาวร</span>
            </div>
            <div class="modal-footer border-secondary py-1">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">ยกเลิก</button>
                <button type="submit" class="btn btn-danger btn-sm">ยืนยันลบ</button>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function openResetModal(id, username) {
    document.getElementById('resetUserId').value = id;
    document.getElementById('resetUsername').textContent = username;
    new bootstrap.Modal(document.getElementById('resetModal')).show();
}
function confirmDelete(id, username) {
    document.getElementById('deleteUserId').value = id;
    document.getElementById('deleteUsername').textContent = username;
    new bootstrap.Modal(document.getElementById('deleteModal')).show();
}
</script>
</body>
</html>
