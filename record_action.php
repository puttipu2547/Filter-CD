<?php
// record_action.php - จัดการเพิ่ม/แก้ไข/ลบแถวข้อมูล (Row CRUD) และ Inline Cell Edit
require_once 'auth.php';
requireLogin();
$currentUser = getCurrentUser();
$currentUserId = (int)$currentUser['id'];

header('Content-Type: application/json; charset=utf-8');

$action = $_POST['action'] ?? $_GET['action'] ?? '';

try {
    if ($action === 'update_cell') {
        $id = (int)($_POST['id'] ?? 0);
        $col = trim($_POST['col'] ?? '');
        $value = trim((string)($_POST['value'] ?? ''));

        if ($id <= 0 || $col === '') {
            echo json_encode(['success' => false, 'msg' => 'ข้อมูลไม่ถูกต้อง']);
            exit;
        }

        $stmt = $pdo->prepare("SELECT id, record_data FROM excel_records WHERE id = :id AND user_id = :uid LIMIT 1");
        $stmt->execute([':id' => $id, ':uid' => $currentUserId]);
        $row = $stmt->fetch();

        if (!$row) {
            echo json_encode(['success' => false, 'msg' => 'ไม่พบแถวข้อมูล']);
            exit;
        }

        $data = json_decode($row['record_data'], true) ?: [];
        $prevValue = $data[$col] ?? '';
        $data[$col] = $value;
        $jsonData = json_encode($data, JSON_UNESCAPED_UNICODE);

        $updateStmt = $pdo->prepare("UPDATE excel_records SET record_data = :record_data WHERE id = :id");
        $updateStmt->execute([
            ':record_data' => $jsonData,
            ':id' => $id
        ]);

        echo json_encode([
            'success' => true,
            'msg' => 'บันทึกสำเร็จ',
            'value' => $value,
            'previous_value' => $prevValue
        ]);
        exit;
    }

    if ($action === 'undo_cell') {
        $id = (int)($_POST['id'] ?? 0);
        $col = trim($_POST['col'] ?? '');
        $restoreValue = trim((string)($_POST['value'] ?? ''));

        if ($id <= 0 || $col === '') {
            echo json_encode(['success' => false, 'msg' => 'ข้อมูลไม่ถูกต้อง']);
            exit;
        }

        $stmt = $pdo->prepare("SELECT id, record_data FROM excel_records WHERE id = :id AND user_id = :uid LIMIT 1");
        $stmt->execute([':id' => $id, ':uid' => $currentUserId]);
        $row = $stmt->fetch();

        if (!$row) {
            echo json_encode(['success' => false, 'msg' => 'ไม่พบแถวข้อมูล']);
            exit;
        }

        $data = json_decode($row['record_data'], true) ?: [];
        $currentVal = $data[$col] ?? '';
        $data[$col] = $restoreValue;
        $jsonData = json_encode($data, JSON_UNESCAPED_UNICODE);

        $updateStmt = $pdo->prepare("UPDATE excel_records SET record_data = :record_data WHERE id = :id AND user_id = :uid");
        $updateStmt->execute([
            ':record_data' => $jsonData,
            ':id' => $id,
            ':uid' => $currentUserId
        ]);

        echo json_encode([
            'success' => true,
            'msg' => 'ยกเลิกการแก้ไข (Undo) สำเร็จ',
            'restored_value' => $restoreValue,
            'previous_value' => $currentVal
        ]);
        exit;
    }

    if ($action === 'get_row') {
        $id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['success' => false, 'msg' => 'ไม่พบรหัสแถวข้อมูล']);
            exit;
        }

        $stmt = $pdo->prepare("SELECT id, record_data FROM excel_records WHERE id = :id AND user_id = :uid LIMIT 1");
        $stmt->execute([':id' => $id, ':uid' => $currentUserId]);
        $row = $stmt->fetch();

        if (!$row) {
            echo json_encode(['success' => false, 'msg' => 'ไม่พบข้อมูลในระบบ']);
            exit;
        }

        $data = json_decode($row['record_data'], true) ?: [];
        echo json_encode([
            'success' => true,
            'id' => $row['id'],
            'data' => $data
        ]);
        exit;
    }

    if ($action === 'save_row') {
        $id = (int)($_POST['id'] ?? 0);
        $fields = $_POST['fields'] ?? [];

        if (!is_array($fields)) {
            $fields = [];
        }

        // ดึง Schema ทั้งหมดเฉพาะของ User คนนี้
        $schemaStmt = $pdo->prepare("SELECT column_key FROM excel_schema WHERE user_id = :uid ORDER BY col_order ASC, id ASC");
        $schemaStmt->execute([':uid' => $currentUserId]);
        $schemas = $schemaStmt->fetchAll(PDO::FETCH_COLUMN);
        
        // กรองเฉพาะ key ที่มีในระบบ
        $cleanData = [];
        foreach ($schemas as $key) {
            $val = isset($fields[$key]) ? trim((string)$fields[$key]) : '';
            $cleanData[$key] = $val;
        }

        $jsonData = json_encode($cleanData, JSON_UNESCAPED_UNICODE);

        if ($id > 0) {
            // อัปเดตแถวเดิม
            $stmt = $pdo->prepare("UPDATE excel_records SET record_data = :record_data WHERE id = :id AND user_id = :uid");
            $stmt->execute([
                ':record_data' => $jsonData,
                ':id' => $id,
                ':uid' => $currentUserId
            ]);
            $msg = 'แก้ไขข้อมูลแถวสำเร็จเรียบร้อยแล้ว';
        } else {
            // เพิ่มแถวใหม่
            $stmt = $pdo->prepare("INSERT INTO excel_records (user_id, record_data) VALUES (:uid, :record_data)");
            $stmt->execute([
                ':uid' => $currentUserId,
                ':record_data' => $jsonData
            ]);
            $id = (int)$pdo->lastInsertId();
            $msg = 'เพิ่มข้อมูลแถวใหม่สำเร็จเรียบร้อยแล้ว';
        }

        echo json_encode([
            'success' => true,
            'msg' => $msg,
            'id' => $id
        ]);
        exit;
    }

    if ($action === 'delete_row') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['success' => false, 'msg' => 'ไม่พบรหัสแถวข้อมูลที่ต้องการลบ']);
            exit;
        }

        // ดึงข้อมูลแถวก่อนลบ
        $stmtSelect = $pdo->prepare("SELECT id, record_data FROM excel_records WHERE id = :id AND user_id = :uid LIMIT 1");
        $stmtSelect->execute([':id' => $id, ':uid' => $currentUserId]);
        $row = $stmtSelect->fetch();

        if (!$row) {
            echo json_encode(['success' => false, 'msg' => 'ไม่พบแถวข้อมูลที่ต้องการลบ']);
            exit;
        }

        // Soft Delete: ตั้งค่า is_deleted = 1 และบันทึกเวลา deleted_at
        $stmt = $pdo->prepare("UPDATE excel_records SET is_deleted = 1, deleted_at = NOW() WHERE id = :id AND user_id = :uid");
        $stmt->execute([':id' => $id, ':uid' => $currentUserId]);

        echo json_encode([
            'success' => true,
            'msg' => 'ย้ายแถวข้อมูลไปยังถังขยะเรียบร้อยแล้ว',
            'id' => $id,
            'record_data' => $row['record_data']
        ]);
        exit;
    }

    if ($action === 'restore_row') {
        $id = (int)($_POST['id'] ?? 0);

        if ($id <= 0) {
            echo json_encode(['success' => false, 'msg' => 'รหัสแถวข้อมูลไม่ถูกต้อง']);
            exit;
        }

        // Soft Restore: คืนค่า is_deleted = 0
        $stmt = $pdo->prepare("UPDATE excel_records SET is_deleted = 0, deleted_at = NULL WHERE id = :id AND user_id = :uid");
        $stmt->execute([':id' => $id, ':uid' => $currentUserId]);

        echo json_encode([
            'success' => true,
            'msg' => 'กู้คืนแถวข้อมูลสำเร็จ (Restore Row)',
            'id' => $id
        ]);
        exit;
    }

    if ($action === 'permanent_delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['success' => false, 'msg' => 'รหัสแถวไม่ถูกต้อง']);
            exit;
        }

        $stmt = $pdo->prepare("DELETE FROM excel_records WHERE id = :id AND user_id = :uid");
        $stmt->execute([':id' => $id, ':uid' => $currentUserId]);

        echo json_encode([
            'success' => true,
            'msg' => 'ลบข้อมูลออกจากระบบถาวรเรียบร้อยแล้ว',
            'id' => $id
        ]);
        exit;
    }

    if ($action === 'empty_trash') {
        $delTrash = $pdo->prepare("DELETE FROM excel_records WHERE is_deleted = 1 AND user_id = :uid");
        $delTrash->execute([':uid' => $currentUserId]);
        echo json_encode([
            'success' => true,
            'msg' => 'ล้างข้อมูลในถังขยะทั้งหมดเรียบร้อยแล้ว'
        ]);
        exit;
    }

    echo json_encode(['success' => false, 'msg' => 'ไม่พบคำสั่งที่ระบุ']);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'msg' => 'เกิดข้อผิดพลาด: ' . $e->getMessage()]);
}
