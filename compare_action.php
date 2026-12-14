<?php
// compare_action.php - Backend สำหรับประมวลผลการเปรียบเทียบข้อมูล (Comparison Engine)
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

if ($action === 'compare') {
    $mode = $_POST['mode'] ?? 'ab'; // 'ab' (Segment A vs B) or 'distribution' (Group breakdown)
    $targetCol = trim($_POST['target_col'] ?? '');

    // กัน SQL Injection: คอลัมน์ที่ส่งมาต้องเป็นคอลัมน์ของผู้ใช้จริงเท่านั้น
    foreach ([$targetCol, trim($_POST['col_x'] ?? ''), trim($_POST['col_y'] ?? '')] as $c) {
        if ($c !== '' && !fc_valid_col($userCols, $c)) {
            echo json_encode(['success' => false, 'error' => 'ไม่พบคอลัมน์ที่เลือก']);
            exit;
        }
    }
    $filterA = trim($_POST['filter_a'] ?? '');
    $filterB = trim($_POST['filter_b'] ?? '');

    // ฟังก์ชันย่อยสำหรับสร้าง SQL WHERE Clause จากฟิลเตอร์ (AND, OR, NOT, START)
    function buildConditionSql($col, $rawFilterVal, &$params, &$counter, $userId) {
        if ($rawFilterVal === '' || $col === '') return "1=1";
        
        $jsonField = "JSON_UNQUOTE(JSON_EXTRACT(record_data, '$.\"$col\"'))";
        $orParts = preg_split('/\s+OR\s+/i', $rawFilterVal);
        $orClauses = [];

        foreach ($orParts as $orPart) {
            $orPart = trim($orPart);
            if ($orPart === '') continue;

            $andParts = preg_split('/\s+AND\s+/i', $orPart);
            $andClauses = [];

            foreach ($andParts as $andPart) {
                $andPart = trim($andPart);
                if ($andPart === '') continue;

                $isNot = false;
                if (preg_match('/^(NOT\s+|!\s*)/i', $andPart)) {
                    $isNot = true;
                    $andPart = trim(preg_replace('/^(NOT\s+|!\s*)/i', '', $andPart));
                }

                $isStart = false;
                if (preg_match('/^(START\s+|\^\s*)/i', $andPart)) {
                    $isStart = true;
                    $keyword = trim(preg_replace('/^(START\s+|\^\s*)/i', '', $andPart));
                } else {
                    $keyword = $andPart;
                }

                if ($keyword !== '') {
                    $counter++;
                    $paramName = ":cp_{$counter}";
                    
                    if ($isStart) {
                        $params[$paramName] = "$keyword%";
                        $andClauses[] = $isNot ? "($jsonField NOT LIKE $paramName OR $jsonField IS NULL)" : "$jsonField LIKE $paramName";
                    } else {
                        $params[$paramName] = "%$keyword%";
                        $andClauses[] = $isNot ? "($jsonField NOT LIKE $paramName OR $jsonField IS NULL)" : "$jsonField LIKE $paramName";
                    }
                }
            }
            if (!empty($andClauses)) {
                $orClauses[] = "(" . implode(" AND ", $andClauses) . ")";
            }
        }
        return !empty($orClauses) ? "(" . implode(" OR ", $orClauses) . ")" : "1=1";
    }

    try {
        // นับจำนวนทั้งหมดของ User คนนี้
        $totStmt = $pdo->prepare("SELECT COUNT(*) FROM excel_records WHERE user_id = :uid AND (is_deleted = 0 OR is_deleted IS NULL)");
        $totStmt->execute([':uid' => $currentUserId]);
        $totalUserRecords = (int)$totStmt->fetchColumn();

        if ($mode === 'distribution') {
            // โหมดแจกแจงค่าในคอลัมน์ (Distribution Breakdown)
            if ($targetCol === '') {
                echo json_encode(['success' => false, 'error' => 'กรุณาเลือกคอลัมน์ที่ต้องการวิเคราะห์']);
                exit;
            }

            $params = [':uid' => $currentUserId];
            $counter = 0;
            $condA = buildConditionSql($targetCol, $filterA, $params, $counter, $currentUserId);

            $jsonField = "JSON_UNQUOTE(JSON_EXTRACT(record_data, '$.\"$targetCol\"'))";
            $sql = "SELECT $jsonField AS item_val, COUNT(*) AS count_val 
                    FROM excel_records 
                    WHERE user_id = :uid AND (is_deleted = 0 OR is_deleted IS NULL) AND $condA 
                    GROUP BY $jsonField 
                    ORDER BY count_val DESC 
                    LIMIT 20";

            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            echo json_encode([
                'success' => true,
                'mode' => 'distribution',
                'total_records' => $totalUserRecords,
                'data' => $rows
            ]);
            exit;
        } elseif ($mode === 'crosstab') {
            // โหมดวิเคราะห์ 2 มิติ: ตัวแปรต้น (X) vs ตัวแปรตาม (Series/Sub-groups)
            $colX = trim($_POST['col_x'] ?? '');
            $colY = trim($_POST['col_y'] ?? '');
            $itemsX = json_decode($_POST['items_x'] ?? '[]', true) ?: [];
            $itemsY = json_decode($_POST['items_y'] ?? '[]', true) ?: [];

            if (empty($itemsX) || empty($itemsY)) {
                echo json_encode(['success' => false, 'error' => 'กรุณาระบุเงื่อนไขตัวแปรต้น (X) และตัวแปรตามอย่างน้อยฝั่งละ 1 เงื่อนไข']);
                exit;
            }

            // คำนวณตารางเมทริกซ์ Matrix[X][Y]
            $matrix = [];
            foreach ($itemsX as $x) {
                $filterX = trim($x['filter'] ?? '');
                $labelX = trim($x['label'] ?? $filterX);
                $row = ['label' => $labelX, 'filter' => $filterX, 'values' => []];

                foreach ($itemsY as $y) {
                    $filterY = trim($y['filter'] ?? '');
                    $labelY = trim($y['label'] ?? $filterY);

                    $paramsCross = [':uid' => $currentUserId];
                    $cntCross = 0;
                    $wX = buildConditionSql($colX, $filterX, $paramsCross, $cntCross, $currentUserId);
                    $wY = buildConditionSql($colY, $filterY, $paramsCross, $cntCross, $currentUserId);

                    $sql = "SELECT COUNT(*) FROM excel_records WHERE user_id = :uid AND (is_deleted = 0 OR is_deleted IS NULL) AND $wX AND $wY";
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute($paramsCross);
                    $cnt = (int)$stmt->fetchColumn();

                    $row['values'][] = [
                        'series_label' => $labelY,
                        'series_filter' => $filterY,
                        'count' => $cnt
                    ];
                }
                $matrix[] = $row;
            }

            echo json_encode([
                'success' => true,
                'mode' => 'crosstab',
                'total_records' => $totalUserRecords,
                'col_x' => $colX,
                'col_y' => $colY,
                'series_headers' => array_map(function($y) { return trim($y['label'] ?? $y['filter']); }, $itemsY),
                'matrix' => $matrix
            ]);
            exit;
        } else {
            // โหมดเปรียบเทียบหลายกลุ่ม (Multiple Segments Comparison)
            $rawSegments = $_POST['segments'] ?? null;
            $segments = [];

            if ($rawSegments) {
                if (is_string($rawSegments)) {
                    $decoded = json_decode($rawSegments, true);
                    if (is_array($decoded)) {
                        $segments = $decoded;
                    }
                } elseif (is_array($rawSegments)) {
                    $segments = $rawSegments;
                }
            }

            // ถ้าไม่มี segments ส่งมา ให้ fallback ไปใช้ filter_a และ filter_b
            if (empty($segments)) {
                if ($filterA !== '') {
                    $segments[] = ['label' => 'กลุ่ม 1', 'filter' => $filterA];
                }
                if ($filterB !== '') {
                    $segments[] = ['label' => 'กลุ่ม 2', 'filter' => $filterB];
                }
            }

            if (empty($segments)) {
                echo json_encode(['success' => false, 'error' => 'กรุณาระบุเงื่อนไขอย่างน้อย 1 กลุ่ม']);
                exit;
            }

            $results = [];
            foreach ($segments as $idx => $seg) {
                $segFilter = trim($seg['filter'] ?? '');
                $segLabel = trim($seg['label'] ?? ('กลุ่ม ' . ($idx + 1)));

                $paramsSeg = [':uid' => $currentUserId];
                $cntSeg = 0;
                $whereSeg = buildConditionSql($targetCol, $segFilter, $paramsSeg, $cntSeg, $currentUserId);

                $stmt = $pdo->prepare("SELECT COUNT(*) FROM excel_records WHERE user_id = :uid AND (is_deleted = 0 OR is_deleted IS NULL) AND $whereSeg");
                $stmt->execute($paramsSeg);
                $count = (int)$stmt->fetchColumn();
                $pct = $totalUserRecords > 0 ? round(($count / $totalUserRecords) * 100, 1) : 0;

                $results[] = [
                    'label' => $segLabel,
                    'filter' => $segFilter,
                    'count' => $count,
                    'pct' => $pct
                ];
            }

            echo json_encode([
                'success' => true,
                'mode' => 'multiple',
                'total_records' => $totalUserRecords,
                'data' => $results
            ]);
            exit;
        }
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        exit;
    }
}

echo json_encode(['success' => false, 'error' => 'Invalid action']);
