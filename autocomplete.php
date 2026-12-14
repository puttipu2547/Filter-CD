<?php
// autocomplete.php - ดึงตัวเลือก Autocomplete จากฐานข้อมูลตามคอลัมน์และคำค้นหาแบบประหยัด RAM
require_once 'auth.php';
requireLogin();
$currentUser = getCurrentUser();
$currentUserId = (int)$currentUser['id'];

header('Content-Type: application/json; charset=utf-8');

$col = trim($_GET['col'] ?? '');
$query = trim($_GET['q'] ?? '');

if ($col === '') {
    echo json_encode([]);
    exit;
}

// ตรวจสอบความปลอดภัยของชื่อคอลัมน์เฉพาะของ User คนนี้
$checkStmt = $pdo->prepare("SELECT column_key FROM excel_schema WHERE column_key = :col AND user_id = :uid LIMIT 1");
$checkStmt->execute([':col' => $col, ':uid' => $currentUserId]);
if (!$checkStmt->fetch()) {
    echo json_encode([]);
    exit;
}

try {
    $jsonField = "JSON_UNQUOTE(JSON_EXTRACT(record_data, '$.\"$col\"'))";
    
    if ($query !== '') {
        $sql = "SELECT DISTINCT $jsonField AS val 
                FROM excel_records 
                WHERE user_id = :uid AND (is_deleted = 0 OR is_deleted IS NULL) AND $jsonField IS NOT NULL AND $jsonField != '' AND $jsonField LIKE :q 
                ORDER BY val ASC 
                LIMIT 15";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':uid' => $currentUserId, ':q' => "%$query%"]);
    } else {
        $sql = "SELECT DISTINCT $jsonField AS val 
                FROM excel_records 
                WHERE user_id = :uid AND (is_deleted = 0 OR is_deleted IS NULL) AND $jsonField IS NOT NULL AND $jsonField != '' 
                ORDER BY val ASC 
                LIMIT 15";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':uid' => $currentUserId]);
    }
    
    $results = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        if (!empty($row['val'])) {
            $results[] = (string)$row['val'];
        }
    }
    
    echo json_encode($results, JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    echo json_encode([]);
}
