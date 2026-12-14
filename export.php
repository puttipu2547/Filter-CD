<?php
/**
 * Export Search/Filter Results to Excel (.csv) with UTF-8 BOM
 * Zero Server Disk Usage (Stream Direct to Browser)
 */
error_reporting(0);
ini_set('display_errors', '0');
ini_set('memory_limit', '512M');
set_time_limit(300); // รองรับการ Export ข้อมูลขนาดใหญ่ได้ถึง 5 นาที
require_once 'auth.php';
requireLogin();
$currentUser = getCurrentUser();
$currentUserId = (int)$currentUser['id'];

// ดึงรายการหัวข้อทั้งหมดเฉพาะของ User คนนี้
$schemaStmt = $pdo->prepare("SELECT column_key, column_label FROM excel_schema WHERE user_id = :uid ORDER BY col_order ASC, id ASC");
$schemaStmt->execute([':uid' => $currentUserId]);
$schemaList = $schemaStmt->fetchAll();
$allColumns = [];
foreach ($schemaList as $col) {
    $allColumns[$col['column_key']] = $col['column_label'];
}

$allKeys = array_keys($allColumns);
$defaultActive = array_slice($allKeys, 0, min(8, count($allKeys)));

$activeCols = isset($_GET['cols']) && is_array($_GET['cols']) ? $_GET['cols'] : $defaultActive;
$activeCols = array_values(array_intersect($activeCols, $allKeys));
if (empty($activeCols)) {
    $activeCols = $defaultActive;
}

// รับค่าค้นหาและฟิลเตอร์
$search = trim($_GET['search'] ?? '');
$filters = $_GET['f'] ?? [];

// สร้าง SQL WHERE Condition
$whereClauses = [
    "user_id = :current_user_id",
    "(is_deleted = 0 OR is_deleted IS NULL)"
];
$params = [':current_user_id' => $currentUserId];
$paramCounter = 0;

if ($search !== '') {
    $whereClauses[] = "record_data LIKE :search_all";
    $params[':search_all'] = "%$search%";
}

foreach ($filters as $k => $rawFilterVal) {
    $rawFilterVal = trim((string)$rawFilterVal);
    if ($rawFilterVal !== '' && isset($allColumns[$k])) {
        $jsonField = "JSON_UNQUOTE(JSON_EXTRACT(record_data, '$.\"$k\"'))";
        
        $orParts = preg_split('/\s+OR\s+/i', $rawFilterVal);
        $orGroupConditions = [];

        foreach ($orParts as $orPart) {
            $orPart = trim($orPart);
            if ($orPart === '') continue;

            $andParts = preg_split('/\s+AND\s+/i', $orPart);
            $andGroupConditions = [];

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
                    $paramCounter++;
                    $pName = ":p_val_" . $paramCounter;

                    if ($isStart) {
                        $params[$pName] = "$keyword%";
                    } else {
                        $params[$pName] = "%$keyword%";
                    }

                    if ($isNot) {
                        $andGroupConditions[] = "($jsonField NOT LIKE $pName OR $jsonField IS NULL)";
                    } else {
                        $andGroupConditions[] = "($jsonField LIKE $pName)";
                    }
                }
            }

            if (!empty($andGroupConditions)) {
                $orGroupConditions[] = "(" . implode(" AND ", $andGroupConditions) . ")";
            }
        }

        if (!empty($orGroupConditions)) {
            $whereClauses[] = "(" . implode(" OR ", $orGroupConditions) . ")";
        }
    }
}

// คำนวณจำนวนแถวทั้งหมดที่ตรงกับเงื่อนไข
$countSql = "SELECT COUNT(*) FROM excel_records";
if (!empty($whereClauses)) {
    $countSql .= " WHERE " . implode(" AND ", $whereClauses);
}
$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);
$totalRowsCount = (int)$countStmt->fetchColumn();

// สร้างชื่อไฟล์
$filename = "Export_Data_" . date('Ymd_His') . ".csv";

// ตั้งค่า HTTP Header ให้ Download เป็น Excel CSV พร้อมระบุจำนวนแถวรวมสำหรับคำนวณ Progress %
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('X-Total-Rows: ' . $totalRowsCount);
header('Access-Control-Expose-Headers: X-Total-Rows');
header('Pragma: no-cache');
header('Expires: 0');

// เปิด Output Stream ตรงสู่ Browser (ไม่บันทึกลง Harddisk ของ Server)
$output = fopen('php://output', 'w');

// ใส่ UTF-8 BOM เพื่อให้ Excel เปิดภาษาไทยได้สมบูรณ์ ไม่เป็นภาษาต่างดาว
fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

// เขียนแถวหัวตาราง (Header)
$headerRow = array_merge(['#'], array_map(function($k) use ($allColumns) {
    return $allColumns[$k] ?? $k;
}, $activeCols));
fputcsv($output, $headerRow, ",", '"', "\\");

// Query ดึงข้อมูลแบบเรียงลำดับ
$querySql = "SELECT id, record_data FROM excel_records";
if (!empty($whereClauses)) {
    $querySql .= " WHERE " . implode(" AND ", $whereClauses);
}
$querySql .= " ORDER BY id ASC";

$stmt = $pdo->prepare($querySql);
$stmt->execute($params);

$rowNum = 1;
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $data = json_decode($row['record_data'], true);
    if (!is_array($data)) continue;

    $csvRow = [$rowNum++];
    foreach ($activeCols as $key) {
        $val = (string)($data[$key] ?? '');
        $colLabel = $allColumns[$key] ?? '';
        $isDateCol = (bool)preg_match('/(วัน|date|time|เวลา)/iu', $colLabel);

        // หากเป็น Excel Date Serial Number ในฐานข้อมูล ให้แปลงเป็น d/m/Y (พ.ศ.)
        if (is_numeric($val)) {
            $num = (float)$val;
            if ($num >= 20000 && $num <= 400000 && ($isDateCol || $num == (int)$num)) {
                try {
                    $days = (int)$num;
                    $base = new DateTime('1899-12-30', new DateTimeZone('UTC'));
                    $base->modify("+{$days} days");

                    $y = (int)$base->format('Y');
                    $m = (int)$base->format('n');
                    $d = (int)$base->format('j');

                    if ($y >= 2400 && $y <= 2700) {
                        $val = "$d/$m/$y";
                    } elseif ($y >= 1970 && $y < 2400) {
                        $yThai = $y + 543;
                        $val = "$d/$m/$yThai";
                    }
                } catch (Exception $e) {}
            } elseif (preg_match('/^\d{9,}$/', $val)) {
                // หากเป็นตัวเลขยาว (เช่น รหัสนักศึกษา/เบอร์โทร) ให้เติม \t ป้องกัน Excel แสดงผลเป็น 6.91E+08
                $val = "\t" . $val;
            }
        }
        $csvRow[] = $val;
    }
    fputcsv($output, $csvRow, ",", '"', "\\");
    
    // ทุกๆ 1,000 แถว ให้ระบายข้อมูล (Flush) ส่งตรงสู่เครื่องผู้ใช้ทันที เพื่อไม่ให้กิน RAM
    if ($rowNum % 1000 === 0) {
        fflush($output);
    }
}

fclose($output);
exit;
