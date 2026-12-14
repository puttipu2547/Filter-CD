<?php
// dataset_action.php - จัดการบันทึก/โหลด Snapshot ชุดข้อมูลตาราง (Memory & Speed Optimized for 20,000+ Rows)
ini_set('memory_limit', '512M');
set_time_limit(300);

// เปิด output buffering เพื่อป้องกัน PHP notices หรือ whitespace แปลกปลอมปนใน JSON
ob_start();

require_once 'auth.php';
requireLogin();
$currentUser = getCurrentUser();
$currentUserId = (int)$currentUser['id'];

header('Content-Type: application/json; charset=utf-8');

define('MAX_DATASET_QUOTA', 5); // จำกัดสูงสุด 5 ชุดข้อมูลเพื่อประหยัดพื้นที่ Server

// ตรวจสอบและสร้างตาราง saved_datasets ถ้ายังไม่มี
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS saved_datasets (
        id INT AUTO_INCREMENT PRIMARY KEY,
        dataset_name VARCHAR(255) NOT NULL DEFAULT '',
        record_count INT DEFAULT 0,
        schema_json MEDIUMTEXT NOT NULL,
        cols_json TEXT NULL,
        filters_json TEXT NULL,
        search_val TEXT NULL,
        records_compressed LONGBLOB NOT NULL,
        raw_size_kb FLOAT DEFAULT 0,
        compressed_size_kb FLOAT DEFAULT 0,
        is_default TINYINT(1) DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    // Auto-Migration ตรวจสอบและเพิ่มคอลัมน์ทีละคอลัมน์อย่างปลอดภัย
    $columnsToEnsure = [
        'cols_json' => 'TEXT NULL',
        'filters_json' => 'TEXT NULL',
        'search_val' => 'TEXT NULL',
        'raw_size_kb' => 'FLOAT DEFAULT 0',
        'compressed_size_kb' => 'FLOAT DEFAULT 0',
        'is_default' => 'TINYINT(1) DEFAULT 0'
    ];

    foreach ($columnsToEnsure as $col => $def) {
        try {
            $colCheck = $pdo->query("SHOW COLUMNS FROM saved_datasets LIKE '$col'")->fetch();
            if (!$colCheck) {
                $pdo->exec("ALTER TABLE saved_datasets ADD COLUMN `$col` $def");
            }
        } catch (Throwable $e) {}
    }
} catch (Throwable $e) {}

$action = $_POST['action'] ?? $_GET['action'] ?? '';

try {
    // ==========================================
    // 1. ดึงรายการชุดข้อมูลและสถานะโควตา (All-in-One Format)
    // ==========================================
    if ($action === 'get_datasets') {
        $stmt = $pdo->prepare("SELECT id, dataset_name, record_count, schema_json, cols_json, filters_json, search_val, is_default, raw_size_kb, compressed_size_kb, created_at, updated_at FROM saved_datasets WHERE user_id = :uid ORDER BY is_default DESC, id DESC");
        $stmt->execute([':uid' => $currentUserId]);
        $list = $stmt->fetchAll();
        
        $totalCompressedKb = 0;
        $totalRawKb = 0;
        $formatted = [];
        foreach ($list as $item) {
            $totalCompressedKb += (float)($item['compressed_size_kb'] ?? 0);
            $totalRawKb += (float)($item['raw_size_kb'] ?? 0);

            $schema = json_decode($item['schema_json'] ?? '[]', true) ?: [];
            $schemaMap = [];
            foreach ($schema as $col) {
                if (isset($col['column_key'])) {
                    $schemaMap[$col['column_key']] = $col['column_label'] ?? $col['column_key'];
                }
            }

            $cols = json_decode($item['cols_json'] ?? '[]', true) ?: [];
            $filters = json_decode($item['filters_json'] ?? '[]', true) ?: [];
            
            $filterDetails = [];
            foreach ($filters as $k => $v) {
                $vStr = trim((string)$v);
                if ($vStr !== '') {
                    $filterDetails[] = [
                        'key' => $k,
                        'label' => $schemaMap[$k] ?? $k,
                        'val' => $vStr
                    ];
                }
            }

            $formatted[] = [
                'id' => (int)$item['id'],
                'dataset_name' => (string)($item['dataset_name'] ?? ''),
                'name' => (string)($item['dataset_name'] ?? ''),
                'record_count' => (int)($item['record_count'] ?? 0),
                'col_count' => count($cols) > 0 ? count($cols) : count($schema),
                'search' => trim((string)($item['search_val'] ?? '')),
                'search_val' => trim((string)($item['search_val'] ?? '')),
                'filters' => $filterDetails,
                'is_default' => (int)($item['is_default'] ?? 0),
                'raw_size_kb' => (float)($item['raw_size_kb'] ?? 0),
                'compressed_size_kb' => (float)($item['compressed_size_kb'] ?? 0),
                'created_at' => date('d/m/Y H:i', strtotime($item['created_at'] ?? 'now'))
            ];
        }

        if (ob_get_length()) ob_clean();
        echo json_encode([
            'success' => true,
            'quota_max' => MAX_DATASET_QUOTA,
            'quota_used' => count($list),
            'quota_available' => max(0, MAX_DATASET_QUOTA - count($list)),
            'total_compressed_kb' => round($totalCompressedKb, 2),
            'total_raw_kb' => round($totalRawKb, 2),
            'datasets' => $formatted
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // ==========================================
    // 2. บันทึกชุดข้อมูลปัจจุบันเป็น All-in-One Snapshot (Data + Filters)
    // ==========================================
    if ($action === 'save_dataset') {
        $name = trim($_POST['name'] ?? '');
        $overwriteId = (int)($_POST['overwrite_id'] ?? 0);
        $search = trim($_POST['search'] ?? '');
        $cols = $_POST['cols'] ?? [];
        $filters = $_POST['filters'] ?? [];
        $isDefault = (int)($_POST['is_default'] ?? 0);

        if ($name === '') {
            $name = 'Dataset ' . date('d/m/Y H:i');
        }

        if (!is_array($cols)) $cols = [];
        if (!is_array($filters)) $filters = [];

        // กรองค่า filter ว่างเปล่าออก
        $cleanFilters = [];
        foreach ($filters as $k => $v) {
            $tv = trim((string)$v);
            if ($tv !== '') {
                $cleanFilters[$k] = $tv;
            }
        }

        $colsJson = json_encode(array_values($cols), JSON_UNESCAPED_UNICODE);
        $filtersJson = json_encode($cleanFilters, JSON_UNESCAPED_UNICODE);

        // ตรวจสอบโควตา ถ้าไม่ได้ระบุเขียนทับ ID เดิม
        if ($overwriteId <= 0) {
            $countStmt = $pdo->prepare("SELECT COUNT(*) FROM saved_datasets WHERE user_id = :uid");
            $countStmt->execute([':uid' => $currentUserId]);
            $currentCount = (int)$countStmt->fetchColumn();
            if ($currentCount >= MAX_DATASET_QUOTA) {
                if (ob_get_length()) ob_clean();
                echo json_encode([
                    'success' => false,
                    'quota_full' => true,
                    'quota_max' => MAX_DATASET_QUOTA,
                    'quota_used' => $currentCount,
                    'msg' => 'Storage Quota is Full (5/5 Datasets). Please select an existing dataset to overwrite, or delete old datasets.'
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }
        }

        // ดึงข้อมูล Schema ปัจจุบันเฉพาะของ User คนนี้
        $schemaStmt = $pdo->prepare("SELECT column_key, column_label, col_order FROM excel_schema WHERE user_id = :uid ORDER BY col_order ASC, id ASC");
        $schemaStmt->execute([':uid' => $currentUserId]);
        $schemaList = $schemaStmt->fetchAll();
        if (empty($schemaList)) {
            if (ob_get_length()) ob_clean();
            echo json_encode(['success' => false, 'msg' => 'Schema not found.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // ดึงข้อมูลแถวทั้งหมดเฉพาะของ User คนนี้ (Direct JSON String Stream)
        $rawStmt = $pdo->prepare("SELECT record_data FROM excel_records WHERE user_id = :uid AND (is_deleted = 0 OR is_deleted IS NULL) ORDER BY id ASC");
        $rawStmt->execute([':uid' => $currentUserId]);
        $rawJsonList = $rawStmt->fetchAll(PDO::FETCH_COLUMN);
        $recordCount = count($rawJsonList);

        if ($recordCount === 0) {
            if (ob_get_length()) ob_clean();
            echo json_encode(['success' => false, 'msg' => 'No records found in table.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $schemaJson = json_encode($schemaList, JSON_UNESCAPED_UNICODE);
        $recordsJson = '[' . implode(',', $rawJsonList) . ']';
        unset($rawJsonList); // คืน Memory ทันที

        $rawSizeBytes = strlen($recordsJson);
        $rawSizeKb = round($rawSizeBytes / 1024, 2);

        // บีบอัดข้อมูลด้วย Gzip Level 6
        $compressedData = gzcompress($recordsJson, 6);
        unset($recordsJson); // คืน Memory ทันที

        if ($compressedData === false) {
            if (ob_get_length()) ob_clean();
            echo json_encode(['success' => false, 'msg' => 'Gzip compression failed.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $compressedSizeBytes = strlen($compressedData);
        $compressedSizeKb = round($compressedSizeBytes / 1024, 2);
        $savingPercent = $rawSizeBytes > 0 ? round((1 - ($compressedSizeBytes / $rawSizeBytes)) * 100, 1) : 0;

        $filteredCount = isset($_POST['filtered_count']) ? (int)$_POST['filtered_count'] : 0;
        if ($filteredCount <= 0 && empty($cleanFilters) && $search === '') {
            $filteredCount = $recordCount;
        } elseif ($filteredCount <= 0) {
            $filteredCount = $recordCount;
        }
        $storeCount = ($filteredCount > 0) ? $filteredCount : $recordCount;

        if ($isDefault === 1) {
            $updDef = $pdo->prepare("UPDATE saved_datasets SET is_default = 0 WHERE user_id = :uid");
            $updDef->execute([':uid' => $currentUserId]);
        }

        if ($overwriteId > 0) {
            $stmt = $pdo->prepare("UPDATE saved_datasets SET dataset_name = :name, record_count = :rc, schema_json = :schema, cols_json = :cols, filters_json = :filters, search_val = :search, records_compressed = :comp, raw_size_kb = :raw_kb, compressed_size_kb = :comp_kb, is_default = :def, updated_at = NOW() WHERE id = :id AND user_id = :uid");
            $stmt->bindParam(':name', $name);
            $stmt->bindParam(':rc', $storeCount, PDO::PARAM_INT);
            $stmt->bindParam(':schema', $schemaJson);
            $stmt->bindParam(':cols', $colsJson);
            $stmt->bindParam(':filters', $filtersJson);
            $stmt->bindParam(':search', $search);
            $stmt->bindParam(':comp', $compressedData, PDO::PARAM_LOB);
            $stmt->bindParam(':raw_kb', $rawSizeKb);
            $stmt->bindParam(':comp_kb', $compressedSizeKb);
            $stmt->bindParam(':def', $isDefault, PDO::PARAM_INT);
            $stmt->bindParam(':id', $overwriteId, PDO::PARAM_INT);
            $stmt->bindParam(':uid', $currentUserId, PDO::PARAM_INT);
            $stmt->execute();

            $msg = 'Updated dataset "' . $name . '" successfully (' . number_format($storeCount) . ' rows)';
        } else {
            $stmt = $pdo->prepare("INSERT INTO saved_datasets (user_id, dataset_name, record_count, schema_json, cols_json, filters_json, search_val, records_compressed, raw_size_kb, compressed_size_kb, is_default) VALUES (:uid, :name, :rc, :schema, :cols, :filters, :search, :comp, :raw_kb, :comp_kb, :def)");
            $stmt->bindParam(':uid', $currentUserId, PDO::PARAM_INT);
            $stmt->bindParam(':name', $name);
            $stmt->bindParam(':rc', $storeCount, PDO::PARAM_INT);
            $stmt->bindParam(':schema', $schemaJson);
            $stmt->bindParam(':cols', $colsJson);
            $stmt->bindParam(':filters', $filtersJson);
            $stmt->bindParam(':search', $search);
            $stmt->bindParam(':comp', $compressedData, PDO::PARAM_LOB);
            $stmt->bindParam(':raw_kb', $rawSizeKb);
            $stmt->bindParam(':comp_kb', $compressedSizeKb);
            $stmt->bindParam(':def', $isDefault, PDO::PARAM_INT);
            $stmt->execute();

            $msg = 'Saved dataset "' . $name . '" successfully (' . number_format($storeCount) . ' rows)';
        }

        if (ob_get_length()) ob_clean();
        echo json_encode([
            'success' => true,
            'msg' => $msg,
            'record_count' => $storeCount,
            'compressed_size_kb' => $compressedSizeKb,
            'saving_percent' => $savingPercent
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // ==========================================
    // 3. โหลดชุดข้อมูล Snapshot เข้าสู่ตารางหลัก (Batch Inserts Fast Execution)
    // ==========================================
    if ($action === 'load_dataset') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['success' => false, 'msg' => 'ไม่พบรหัสชุดข้อมูลที่ต้องการโหลด'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $stmt = $pdo->prepare("SELECT * FROM saved_datasets WHERE id = ? AND user_id = ?");
        $stmt->execute([$id, $currentUserId]);
        $dataset = $stmt->fetch();
        if (!$dataset) {
            echo json_encode(['success' => false, 'msg' => 'ไม่พบชุดข้อมูลในฐานข้อมูล'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $schemaList = json_decode($dataset['schema_json'], true);
        if (!is_array($schemaList)) {
            echo json_encode(['success' => false, 'msg' => 'โครงสร้างชุดข้อมูลเสียหาย'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // คลายการบีบอัด Gzip
        $uncompressedJson = @gzuncompress($dataset['records_compressed']);
        if ($uncompressedJson === false) {
            echo json_encode(['success' => false, 'msg' => 'ไม่สามารถคลายการบีบอัดข้อมูลได้'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $recordsList = json_decode($uncompressedJson, true);
        unset($uncompressedJson);
        if (!is_array($recordsList)) {
            echo json_encode(['success' => false, 'msg' => 'ข้อมูลแถวในชุดข้อมูลเสียหาย'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // ดำเนินการเขียนลงตารางหลักผ่าน Transaction + Batch Inserts เฉพาะของ User คนนี้
        $pdo->beginTransaction();
        try {
            $delSch = $pdo->prepare("DELETE FROM excel_schema WHERE user_id = :uid");
            $delSch->execute([':uid' => $currentUserId]);

            $delRec = $pdo->prepare("DELETE FROM excel_records WHERE user_id = :uid");
            $delRec->execute([':uid' => $currentUserId]);

            $insSchema = $pdo->prepare("INSERT INTO excel_schema (user_id, column_key, column_label, col_order) VALUES (:uid, :ck, :cl, :ord)");
            foreach ($schemaList as $col) {
                $insSchema->execute([
                    ':uid' => $currentUserId,
                    ':ck' => $col['column_key'],
                    ':cl' => $col['column_label'],
                    ':ord' => (int)($col['col_order'] ?? 0)
                ]);
            }

            // Batch insert ครั้งละ 500 แถวเพื่อความรวดเร็วระดับ < 1 วินาที
            $chunkSize = 500;
            $chunks = array_chunk($recordsList, $chunkSize);
            unset($recordsList);

            foreach ($chunks as $chunk) {
                $placeholders = [];
                $values = [];
                foreach ($chunk as $rowObj) {
                    $placeholders[] = "(?, ?, 0)";
                    $values[] = $currentUserId;
                    $values[] = json_encode($rowObj, JSON_UNESCAPED_UNICODE);
                }
                $sql = "INSERT INTO excel_records (user_id, record_data, is_deleted) VALUES " . implode(',', $placeholders);
                $bStmt = $pdo->prepare($sql);
                $bStmt->execute($values);
            }

            if ($pdo->inTransaction()) {
                $pdo->commit();
            }

            // สร้าง Redirect URL พร้อมทุกตัวกรอง
            $redirectParams = [];
            $pSearch = trim((string)$dataset['search_val']);
            $pCols = json_decode($dataset['cols_json'], true);
            $pFilters = json_decode($dataset['filters_json'], true);

            if (!empty($pSearch)) $redirectParams['search'] = $pSearch;
            if (!empty($pCols) && is_array($pCols)) $redirectParams['cols'] = $pCols;
            if (!empty($pFilters) && is_array($pFilters)) $redirectParams['f'] = $pFilters;

            $targetUrl = 'index.php' . (!empty($redirectParams) ? '?' . http_build_query($redirectParams) : '');

            echo json_encode([
                'success' => true,
                'msg' => 'โหลดชุดข้อมูล "' . $dataset['dataset_name'] . '" สำเร็จ',
                'record_count' => (int)$dataset['record_count'],
                'target_url' => $targetUrl
            ], JSON_UNESCAPED_UNICODE);
            exit;
        } catch (Exception $txErr) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            echo json_encode(['success' => false, 'msg' => 'เกิดข้อผิดพลาดในการโหลดข้อมูล: ' . $txErr->getMessage()], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    // ==========================================
    // 4. ลบชุดข้อมูลเพื่อคืนพื้นที่โควตา
    // ==========================================
    if ($action === 'delete_dataset') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            if (ob_get_length()) ob_clean();
            echo json_encode(['success' => false, 'msg' => 'ไม่พบรหัสชุดข้อมูลที่ต้องการลบ'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $stmt = $pdo->prepare("DELETE FROM saved_datasets WHERE id = ? AND user_id = ?");
        $stmt->execute([$id, $currentUserId]);

        if (ob_get_length()) ob_clean();
        echo json_encode([
            'success' => true,
            'msg' => 'ลบชุดข้อมูลเรียบร้อยแล้ว'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // ==========================================
    // 5. ตั้งค่าชุดข้อมูลเริ่มต้น (Set Default Dataset)
    // ==========================================
    if ($action === 'set_default') {
        $id = (int)($_POST['id'] ?? 0);
        $state = (int)($_POST['state'] ?? 0);

        $updAll = $pdo->prepare("UPDATE saved_datasets SET is_default = 0 WHERE user_id = ?");
        $updAll->execute([$currentUserId]);
        if ($state === 1 && $id > 0) {
            $stmt = $pdo->prepare("UPDATE saved_datasets SET is_default = 1 WHERE id = ? AND user_id = ?");
            $stmt->execute([$id, $currentUserId]);
        }

        if (ob_get_length()) ob_clean();
        echo json_encode([
            'success' => true,
            'msg' => $state === 1 ? 'Set as default dataset' : 'Removed default dataset'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (ob_get_length()) ob_clean();
    echo json_encode(['success' => false, 'msg' => 'Invalid action'], JSON_UNESCAPED_UNICODE);
    exit;

} catch (Throwable $e) {
    if (ob_get_length()) ob_clean();
    echo json_encode(['success' => false, 'msg' => 'System error: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
    exit;
}
