<?php
// column_action.php - จัดการเพิ่ม/แก้ไข/ลบคอลัมน์ (Column Schema CRUD)
require_once 'auth.php';
requireLogin();
$currentUser = getCurrentUser();
$currentUserId = (int)$currentUser['id'];

header('Content-Type: application/json; charset=utf-8');

$action = $_POST['action'] ?? $_GET['action'] ?? '';

try {
    if ($action === 'list_cols') {
        $stmt = $pdo->prepare("SELECT id, column_key, column_label, col_order FROM excel_schema WHERE user_id = :uid ORDER BY col_order ASC, id ASC");
        $stmt->execute([':uid' => $currentUserId]);
        $cols = $stmt->fetchAll();
        echo json_encode(['success' => true, 'columns' => $cols]);
        exit;
    }

    if ($action === 'add_col') {
        $label = trim($_POST['label'] ?? '');
        if ($label === '') {
            echo json_encode(['success' => false, 'msg' => 'กรุณาระบุชื่อหัวข้อคอลัมน์']);
            exit;
        }

        // หา col_order สูงสุดเฉพาะของ User คนนี้
        $orderStmt = $pdo->prepare("SELECT MAX(col_order) FROM excel_schema WHERE user_id = :uid");
        $orderStmt->execute([':uid' => $currentUserId]);
        $maxOrder = (int)$orderStmt->fetchColumn();
        $newOrder = $maxOrder + 1;

        // สุ่ม key ไม่ให้ซ้ำ
        $uniqueKey = 'col_' . substr(md5(uniqid((string)mt_rand(), true)), 0, 8);

        $stmt = $pdo->prepare("INSERT INTO excel_schema (user_id, column_key, column_label, col_order) VALUES (:uid, :key, :label, :order)");
        $stmt->execute([
            ':uid' => $currentUserId,
            ':key' => $uniqueKey,
            ':label' => $label,
            ':order' => $newOrder
        ]);

        echo json_encode([
            'success' => true,
            'msg' => 'เพิ่มคอลัมน์ "' . $label . '" เรียบร้อยแล้ว',
            'key' => $uniqueKey
        ]);
        exit;
    }

    if ($action === 'edit_col') {
        $key = trim($_POST['column_key'] ?? '');
        $newLabel = trim($_POST['new_label'] ?? '');

        if ($key === '' || $newLabel === '') {
            echo json_encode(['success' => false, 'msg' => 'กรุณาระบุข้อมูลคอลัมน์ให้ครบถ้วน']);
            exit;
        }

        $stmt = $pdo->prepare("UPDATE excel_schema SET column_label = :label WHERE column_key = :key AND user_id = :uid");
        $stmt->execute([
            ':label' => $newLabel,
            ':key' => $key,
            ':uid' => $currentUserId
        ]);

        echo json_encode([
            'success' => true,
            'msg' => 'เปลี่ยนชื่อคอลัมน์เป็น "' . $newLabel . '" เรียบร้อยแล้ว'
        ]);
        exit;
    }

    if ($action === 'delete_col') {
        $key = trim($_POST['column_key'] ?? '');
        if ($key === '') {
            echo json_encode(['success' => false, 'msg' => 'ไม่พบคีย์ของคอลัมน์']);
            exit;
        }

        $stmt = $pdo->prepare("DELETE FROM excel_schema WHERE column_key = :key AND user_id = :uid");
        $stmt->execute([':key' => $key, ':uid' => $currentUserId]);

        echo json_encode([
            'success' => true,
            'msg' => 'ลบคอลัมน์ออกจากระบบเรียบร้อยแล้ว'
        ]);
        exit;
    }

    echo json_encode(['success' => false, 'msg' => 'ไม่พบคำสั่งที่ระบุ']);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'msg' => 'เกิดข้อผิดพลาด: ' . $e->getMessage()]);
}
