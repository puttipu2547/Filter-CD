<?php
// compare_action.php - Backend ของหน้า Compare: สรุปอัตโนมัติ (Pivot)
require_once 'auth.php';
requireLogin();

header('Content-Type: application/json; charset=utf-8');

$currentUser = getCurrentUser();
$currentUserId = (int)$currentUser['id'];

$action = $_POST['action'] ?? '';

require_once __DIR__ . '/compare_lib.php';
$userCols = fc_user_columns($pdo, $currentUserId);

// ==========================================
// โหมดสรุปอัตโนมัติ (Pivot): เลือกแค่คอลัมน์ ระบบจัดกลุ่มตามค่าที่มีจริงให้เอง
// ==========================================
if ($action === 'pivot') {
    $rowCol = trim($_POST['row_col'] ?? '');
    $seriesCol = trim($_POST['series_col'] ?? '');
    $measureCol = trim($_POST['measure_col'] ?? '');

    if (!fc_valid_col($userCols, $rowCol)) {
        echo json_encode(['success' => false, 'error' => 'กรุณาเลือกคอลัมน์ที่ต้องการแบ่งกลุ่ม']);
        exit;
    }
    if ($seriesCol !== '' && (!fc_valid_col($userCols, $seriesCol) || $seriesCol === $rowCol)) $seriesCol = '';
    if ($measureCol !== '' && !fc_valid_col($userCols, $measureCol)) $measureCol = '';

    // ใช้ตัวกรองเดียวกับตารางหลัก (ส่งมาเป็น query string ของหน้า index.php)
    $search = '';
    $filters = [];
    if (($_POST['use_filters'] ?? '0') === '1') {
        parse_str((string)($_POST['qs'] ?? ''), $qs);
        $search = is_string($qs['search'] ?? null) ? $qs['search'] : '';
        $filters = is_array($qs['f'] ?? null) ? $qs['f'] : [];
    }

    try {
        $params = [];
        $where = fc_base_where($currentUserId, $userCols, $search, $filters, $params);
        $result = fc_pivot($pdo, $where, $params, $rowCol, $seriesCol, $measureCol);
        echo json_encode(['success' => true] + $result, JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

echo json_encode(['success' => false, 'error' => 'Invalid action']);
