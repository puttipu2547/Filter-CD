<?php
// preset_action.php - จัดการ Filter Presets ในฐานข้อมูล MySQL (แชร์ได้ทุกเครื่อง 100%)
require_once 'db.php';

header('Content-Type: application/json; charset=utf-8');

// ตรวจสอบและสร้างตาราง filter_presets
$pdo->exec("CREATE TABLE IF NOT EXISTS filter_presets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    preset_name VARCHAR(255) NOT NULL,
    search_val TEXT NULL,
    cols_json TEXT NULL,
    filters_json TEXT NULL,
    schema_json TEXT NULL,
    is_default TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

// Auto-migration: เพิ่มคอลัมน์ schema_json ถ้ายังไม่มี
try {
    $colCheck = $pdo->query("SHOW COLUMNS FROM filter_presets LIKE 'schema_json'")->fetch();
    if (!$colCheck) {
        $pdo->exec("ALTER TABLE filter_presets ADD COLUMN schema_json TEXT NULL AFTER filters_json");
    }
} catch (Exception $e) {}

$action = $_POST['action'] ?? $_GET['action'] ?? '';

try {
    if ($action === 'get_presets') {
        $stmt = $pdo->query("SELECT * FROM filter_presets ORDER BY is_default DESC, id DESC");
        $list = $stmt->fetchAll();

        // ดึง schema เพื่อ mapping ชื่อคอลัมน์ให้อ่านเข้าใจง่าย
        $schemaStmt = $pdo->query("SELECT column_key, column_label FROM excel_schema");
        $schemaMap = [];
        while ($row = $schemaStmt->fetch()) {
            $schemaMap[$row['column_key']] = $row['column_label'];
        }

        $formatted = [];
        foreach ($list as $p) {
            $cols = json_decode($p['cols_json'], true) ?: [];
            $filters = json_decode($p['filters_json'], true) ?: [];
            $schema = json_decode($p['schema_json'] ?? '', true) ?: [];

            // ผสาน schema จาก preset กรณี excel_schema ว่างเปล่า
            if (is_array($schema)) {
                foreach ($schema as $sk => $slbl) {
                    if (!isset($schemaMap[$sk])) {
                        $schemaMap[$sk] = $slbl;
                    }
                }
            }

            $filterDetails = [];
            foreach ($filters as $k => $v) {
                $vStr = trim((string)$v);
                if ($vStr !== '') {
                    $lbl = $schemaMap[$k] ?? $k;
                    $filterDetails[] = [
                        'key' => $k,
                        'label' => $lbl,
                        'val' => $vStr
                    ];
                }
            }

            $formatted[] = [
                'id' => (int)$p['id'],
                'name' => $p['preset_name'],
                'search' => trim((string)$p['search_val']),
                'col_count' => count($cols),
                'filters' => $filterDetails,
                'filter_count' => count($filterDetails),
                'is_default' => (int)$p['is_default'],
                'created_at' => date('d/m/Y H:i', strtotime($p['created_at']))
            ];
        }

        echo json_encode([
            'success' => true,
            'presets' => $formatted,
            'total' => count($formatted)
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'save_preset') {
        $name = trim($_POST['name'] ?? '');
        $search = trim($_POST['search'] ?? '');
        $cols = $_POST['cols'] ?? [];
        $filters = $_POST['filters'] ?? [];
        $schema = $_POST['schema'] ?? '';
        $isDefault = (int)($_POST['is_default'] ?? 0);

        if ($name === '') {
            $name = 'Preset ' . date('d/m/Y H:i');
        }

        if (!is_array($cols)) $cols = [];
        if (!is_array($filters)) $filters = [];

        // กรองค่า filter ที่ว่างเปล่าออก
        $cleanFilters = [];
        foreach ($filters as $k => $v) {
            $tv = trim((string)$v);
            if ($tv !== '') {
                $cleanFilters[$k] = $tv;
            }
        }

        $colsJson = json_encode(array_values($cols), JSON_UNESCAPED_UNICODE);
        $filtersJson = json_encode($cleanFilters, JSON_UNESCAPED_UNICODE);
        $schemaJson = is_string($schema) && $schema !== '' ? $schema : json_encode($schema, JSON_UNESCAPED_UNICODE);

        if ($isDefault === 1) {
            // ปลด default อื่นออกก่อน
            $pdo->exec("UPDATE filter_presets SET is_default = 0");
        }

        $stmt = $pdo->prepare("INSERT INTO filter_presets (preset_name, search_val, cols_json, filters_json, schema_json, is_default) VALUES (:name, :search, :cols, :filters, :schema, :is_default)");
        $stmt->execute([
            ':name' => $name,
            ':search' => $search,
            ':cols' => $colsJson,
            ':filters' => $filtersJson,
            ':schema' => $schemaJson,
            ':is_default' => $isDefault
        ]);

        $newId = (int)$pdo->lastInsertId();

        echo json_encode([
            'success' => true,
            'msg' => 'บันทึก Preset "' . $name . '" ลงฐานข้อมูลสำเร็จเรียบร้อยแล้ว (แชร์ได้ทุกเครื่อง)',
            'id' => $newId
        ]);
        exit;
    }

    if ($action === 'set_default') {
        $id = (int)($_POST['id'] ?? 0);
        $state = (int)($_POST['state'] ?? 1); // 1 = set default, 0 = unset default

        $pdo->exec("UPDATE filter_presets SET is_default = 0");

        if ($state === 1 && $id > 0) {
            $stmt = $pdo->prepare("UPDATE filter_presets SET is_default = 1 WHERE id = :id");
            $stmt->execute([':id' => $id]);
            $msg = 'ตั้งเป็น Preset ค่าเริ่มต้นของระบบเรียบร้อยแล้ว (ทุกเครื่องที่เปิดจะโหลดรูปแบบนี้อัตโนมัติ)';
        } else {
            $msg = 'ยกเลิก Preset ค่าเริ่มต้นเรียบร้อยแล้ว';
        }

        echo json_encode([
            'success' => true,
            'msg' => $msg
        ]);
        exit;
    }

    if ($action === 'delete_preset') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['success' => false, 'msg' => 'ไม่พบรหัส Preset ที่ต้องการลบ']);
            exit;
        }

        $stmt = $pdo->prepare("DELETE FROM filter_presets WHERE id = :id");
        $stmt->execute([':id' => $id]);

        echo json_encode([
            'success' => true,
            'msg' => 'ลบ Preset ออกจากระบบเรียบร้อยแล้ว'
        ]);
        exit;
    }

    if ($action === 'clear_all') {
        $pdo->exec("TRUNCATE TABLE filter_presets");
        echo json_encode([
            'success' => true,
            'msg' => 'ลบ Preset ทั้งหมดออกจากระบบเรียบร้อยแล้ว'
        ]);
        exit;
    }

    echo json_encode(['success' => false, 'msg' => 'ไม่พบคำสั่งที่ระบุ']);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'msg' => 'เกิดข้อผิดพลาด: ' . $e->getMessage()]);
}
