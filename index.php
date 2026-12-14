<?php
define('APP_VERSION', '4.4.1');
ini_set('memory_limit', '128M');
require_once 'auth.php';
requireLogin();

$currentUser = getCurrentUser();
$currentUserId = (int)$currentUser['id'];

// ถ้ารหัสที่เข้าสู่ระบบเป็น Admin ให้เปิดเฉพาะหน้าจัดการผู้ใช้ (admin.php) เท่านั้น
if ($currentUser['role'] === 'admin') {
    header('Location: admin.php');
    exit;
}

// ดึงรายการหัวข้อทั้งหมดเฉพาะของ User คนนี้ (คงชื่อหัวข้อเดิมตามไฟล์ Excel 100% ไม่แปล)
$schemaStmt = $pdo->prepare("SELECT column_key, column_label FROM excel_schema WHERE user_id = :uid ORDER BY col_order ASC, id ASC");
$schemaStmt->execute([':uid' => $currentUserId]);
$schemaList = $schemaStmt->fetchAll();
$allColumns = [];
foreach ($schemaList as $col) {
    $allColumns[$col['column_key']] = $col['column_label'];
}

// ==========================================
// ถ้าเปิดเว็บมาโดยไม่มีการระบุ Parameter (Fresh Visit / Reopen Browser)
// ตรวจสอบว่ามี Dataset ที่ตั้งเป็น "Default" ในฐานข้อมูลหรือไม่ ถ้ามีให้โหลดอัตโนมัติ 100%
// ==========================================
if (empty($_GET)) {
    try {
        $defaultDsStmt = $pdo->prepare("SELECT id, dataset_name, cols_json, filters_json, search_val FROM saved_datasets WHERE user_id = :uid AND is_default = 1 LIMIT 1");
        $defaultDsStmt->execute([':uid' => $currentUserId]);
        $defaultDs = $defaultDsStmt->fetch();
        if ($defaultDs) {
            // ดึงเฉพาะค่า search, cols, f จาก default dataset มา Redirect เปิดหน้าจอ (ใช้ RAM เพียง 2-5MB)
            $pCols = json_decode($defaultDs['cols_json'], true);
            $pFilters = json_decode($defaultDs['filters_json'], true);
            $pSearch = trim((string)$defaultDs['search_val']);

            $redirectParams = [];
            if (!empty($pSearch)) $redirectParams['search'] = $pSearch;
            if (!empty($pCols) && is_array($pCols)) $redirectParams['cols'] = $pCols;
            if (!empty($pFilters) && is_array($pFilters)) $redirectParams['f'] = $pFilters;
            $redirectParams['default_loaded'] = '1';

            if (!empty($redirectParams)) {
                header('Location: index.php?' . http_build_query($redirectParams));
                exit;
            }
        }
    } catch (Exception $e) {}
}

// ฟังก์ชันแสดงผลข้อมูลให้สวยงาม (แปลง Excel Serial Date ทั้ง ค.ศ. และ พ.ศ.)
function renderCellValue($val, $label = '') {
    $str = trim((string)$val);
    if ($str === '') return '-';

    // เช็คกรณีเป็นสถานะ PASS / FAIL
    $u = strtoupper($str);
    if ($u === 'PASS') return '<span class="badge bg-success">PASS</span>';
    if ($u === 'FAIL') return '<span class="badge bg-danger">FAIL</span>';

    $isDateCol = (bool)preg_match('/(วัน|date|time|เวลา)/iu', $label);

    if (is_numeric($str) && $isDateCol) {
        $num = (float)$str;

        // ตรวจสอบว่าเป็นตัวเลขวันที่ใน Excel เฉพาะคอลัมน์ที่เป็นวันที่/เวลาเท่านั้น
        // 1. วันที่แบบปี พ.ศ. ใน Excel (เช่น 244532 -> 3/2/2555)
        // 2. วันที่แบบปี ค.ศ. ใน Excel (เช่น 40942 -> 3/2/2555)
        if ($num >= 20000 && $num <= 400000) {
            // คำนวณแบบ DateTime จาก Excel Epoch
            try {
                $days = (int)$num;
                // Excel 1900 leap year bug: วันที่หลัง 28 Feb 1900 ต้องลบ 2 วันจาก base 1899-12-30
                $base = new DateTime('1899-12-30', new DateTimeZone('UTC'));
                $base->modify("+{$days} days");

                $y = (int)$base->format('Y');
                $m = (int)$base->format('n');
                $d = (int)$base->format('j');

                // ถ้าปีที่คำนวณได้เกินปี 2400 แสดงว่าใน Excel คีย์เป็น พ.ศ. โดยตรง
                // ให้คงปี พ.ศ. นั้นไว้ได้เลย
                if ($y >= 2400 && $y <= 2700) {
                    return htmlspecialchars("$d/$m/$y");
                }

                // ถ้าปีที่คำนวณได้เป็น ค.ศ. ปกติ (เช่น 1970 - 2100) ให้บวก 543 เพื่อแสดงเป็น พ.ศ.
                if ($y >= 1970 && $y < 2400) {
                    $yThai = $y + 543;
                    return htmlspecialchars("$d/$m/$yThai");
                }
            } catch (Exception $e) {}
        }
    }

    return htmlspecialchars($str);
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

// สร้าง SQL WHERE Condition รองรับ OR, AND, NOT, START
$whereClauses = [];
$params = [':current_user_id' => $currentUserId];
$paramCounter = 0;

$whereClauses[] = "user_id = :current_user_id";
$whereClauses[] = "(is_deleted = 0 OR is_deleted IS NULL)";

if ($search !== '') {
    $whereClauses[] = "record_data LIKE :search_all";
    $params[':search_all'] = "%$search%";
}

$activeFilterCount = 0;
foreach ($filters as $k => $rawFilterVal) {
    $rawFilterVal = trim((string)$rawFilterVal);
    if ($rawFilterVal !== '' && isset($allColumns[$k])) {
        $activeFilterCount++;
        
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
$totalRecords = (int)$countStmt->fetchColumn();

// ระบบแบ่งหน้า (Pagination)
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 200;
$totalPages = max(1, ceil($totalRecords / $perPage));
if ($page > $totalPages) $page = $totalPages;
$offset = ($page - 1) * $perPage;

// ดึงข้อมูลเฉพาะหน้านั้นๆ
$querySql = "SELECT id, record_data FROM excel_records";
if (!empty($whereClauses)) {
    $querySql .= " WHERE " . implode(" AND ", $whereClauses);
}
$querySql .= " ORDER BY id ASC LIMIT $perPage OFFSET $offset";

$stmt = $pdo->prepare($querySql);
$stmt->execute($params);
$pageRows = $stmt->fetchAll();

$displayRecords = [];
foreach ($pageRows as $r) {
    $decoded = json_decode($r['record_data'], true);
    if (is_array($decoded)) {
        $decoded['_id'] = $r['id'];
        $displayRecords[] = $decoded;
    }
}

// สร้าง Query String สำหรับ Pagination และ Export
$queryParams = $_GET;
unset($queryParams['page']);
$baseQueryString = http_build_query($queryParams);
$paginationUrl = 'index.php?' . ($baseQueryString ? $baseQueryString . '&' : '') . 'page=';
$exportExcelUrl = 'export.php?' . $baseQueryString;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Search & Filter System</title>
    <!-- Google Fonts: Plus Jakarta Sans, Inter & Sarabun (Modern Clean Typography) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&family=Sarabun:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Bootstrap 5 CDN -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        body, input, button, select, textarea, .form-control, .form-select, .btn, .modal, .card, table { 
            font-family: 'Plus Jakarta Sans', 'Sarabun', 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif !important; 
        }
        body { background-color: #f8fafc; font-size: 0.88rem; color: #1e293b; }
        
        /* Modern App Header & Navigation Bar (Slate & Indigo Palette) */
        .app-navbar {
            background: #1e293b;
            border-bottom: 1px solid #334155;
            box-shadow: 0 1px 3px 0 rgba(0, 0, 0, 0.1), 0 1px 2px -1px rgba(0, 0, 0, 0.1);
        }
        .nav-brand-text {
            font-size: 0.90rem;
            font-weight: 600;
            color: #f8fafc;
            letter-spacing: 0.2px;
        }
        .nav-search-group {
            background: #0f172a;
            border: 1px solid #334155;
            border-radius: 6px;
            overflow: hidden;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }
        .nav-search-group:focus-within {
            border-color: #6366f1;
            box-shadow: 0 0 0 2px rgba(99, 102, 241, 0.2);
            background: #0f172a;
        }
        .nav-search-input {
            font-size: 0.82rem;
            background: transparent !important;
            color: #f8fafc !important;
            border: none !important;
            box-shadow: none !important;
        }
        .nav-search-input::placeholder {
            color: #64748b;
        }
        .nav-btn {
            font-size: 0.80rem;
            font-weight: 500;
            border-radius: 6px;
            padding: 5px 10px;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            transition: all 0.15s ease;
            text-decoration: none;
            line-height: 1.4;
            border: 1px solid transparent;
        }
        .nav-btn-secondary {
            background-color: #334155;
            color: #f1f5f9;
            border-color: #475569;
        }
        .nav-btn-secondary:hover {
            background-color: #475569;
            color: #ffffff;
            border-color: #64748b;
        }
        .nav-btn-primary {
            background-color: #4f46e5;
            color: #ffffff;
            border-color: #4338ca;
        }
        .nav-btn-primary:hover {
            background-color: #4338ca;
            color: #ffffff;
        }
        .nav-btn-success {
            background-color: #059669;
            color: #ffffff;
            border-color: #047857;
        }
        .nav-btn-success:hover {
            background-color: #047857;
            color: #ffffff;
        }
        .nav-btn-teal {
            background-color: #0d9488;
            color: #ffffff;
            border-color: #0f766e;
        }
        .nav-btn-teal:hover {
            background-color: #0f766e;
            color: #ffffff;
        }
        .nav-btn-clear {
            background-color: transparent;
            color: #f87171;
            border-color: rgba(248, 113, 113, 0.3);
        }
        .nav-btn-clear:hover {
            background-color: rgba(239, 68, 68, 0.15);
            color: #ef4444;
            border-color: #ef4444;
        }
        /* Visual Grouping & Dividers for Top Bar */
        .nav-divider {
            width: 1px;
            height: 22px;
            background-color: #334155;
            margin: 0 4px;
            flex-shrink: 0;
        }
        .nav-button-group {
            display: inline-flex;
            align-items: center;
            background: rgba(15, 23, 42, 0.6);
            padding: 2px;
            border-radius: 8px;
            border: 1px solid #334155;
            gap: 2px;
        }
        .nav-button-group .nav-btn {
            border-radius: 6px;
        }
        .card { border-radius: 8px; border: 1px solid #e2e8f0; }
        .table-container { max-height: calc(100vh - 220px); min-height: 380px; overflow: auto; border-radius: 6px; }
        .table th { position: sticky; top: 0; background: #f8fafc; z-index: 10; font-size: 0.82rem; white-space: nowrap; border-bottom: 2px solid #cbd5e1; }
        
        /* Inline Editable Cell Styles (Excel-like) */
        .editable-cell {
            cursor: cell;
            position: relative;
            user-select: text;
            transition: background-color 0.15s ease, box-shadow 0.15s ease;
        }
        .editable-cell:hover {
            background-color: #f1f5f9 !important;
            box-shadow: inset 0 0 0 1px #93c5fd;
        }
        .editable-cell.is-editing {
            padding: 0 !important;
            background-color: #ffffff !important;
            box-shadow: inset 0 0 0 2px #2563eb !important;
            z-index: 15;
        }
        .editable-cell.is-editing input {
            font-size: inherit;
            font-family: inherit;
            border-radius: 0;
            padding: 4px 6px;
            box-shadow: none;
        }
        .editable-cell.save-success {
            animation: flashSuccess 0.8s ease;
        }
        @keyframes flashSuccess {
            0% { background-color: #bbf7d0 !important; }
            100% { background-color: transparent; }
        }
        .editable-cell.save-undo {
            animation: flashUndo 1s ease;
        }
        @keyframes flashUndo {
            0% { background-color: #fef08a !important; }
            100% { background-color: transparent; }
        }
        .editable-cell.save-error {
            animation: flashError 1.2s ease;
        }
        @keyframes flashError {
            0% { background-color: #fecaca !important; }
            100% { background-color: transparent; }
        }

        /* Hover Delete Button on Row Number (#) Cell */
        .row-num-col {
            position: relative;
            user-select: none;
            width: 55px;
            min-width: 55px;
            text-align: center;
        }
        .row-num-col .row-del-btn {
            display: none;
            font-size: 0.85rem;
            padding: 1px 5px !important;
            line-height: 1;
            box-shadow: none;
        }
        tr:hover .row-num-col .row-num-text {
            display: none;
        }
        tr:hover .row-num-col .row-del-btn {
            display: inline-block;
        }
        .dropdown-menu-custom { 
            width: 340px; 
            max-height: 420px; 
            padding: 0; 
            flex-direction: column; 
            overflow: hidden; 
        }
        .dropdown-menu-custom.show {
            display: flex !important;
        }
        .col-dropdown-header {
            padding: 8px 10px 4px 10px;
            background: #ffffff;
            border-top-left-radius: 6px;
            border-top-right-radius: 6px;
        }
        .col-dropdown-list {
            max-height: 250px; 
            overflow-y: auto; 
            padding: 2px 8px;
            flex: 1 1 auto;
        }
        .col-dropdown-footer {
            padding: 8px 10px;
            background: #ffffff;
            border-top: 1px solid #e2e8f0;
            border-bottom-left-radius: 6px;
            border-bottom-right-radius: 6px;
        }
        .col-item-check { cursor: pointer; padding: 4px 8px; border-radius: 4px; font-size: 0.83rem; }
        .col-item-check:hover { background-color: #f1f5f9; }

        /* การจัดแถว Filter แบบบล็อกเดี่ยว */
        .filter-field-box {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            padding: 3px 6px;
            transition: all 0.2s ease;
            height: 100%;
            display: flex;
            flex-direction: column;
            justify-content: center;
            position: relative;
        }
        .filter-field-box:focus-within {
            border-color: #3b82f6;
            box-shadow: 0 0 0 2px rgba(59, 130, 246, 0.15);
        }
        .filter-field-label {
            font-size: 0.72rem;
            font-weight: 600;
            color: #64748b;
            margin-bottom: 2px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        /* Tag Container สไตล์กล่องเดียวต่อเนื่อง แนวนอนเลื่อนได้ไม่แตก */
        .smart-tag-container {
            display: flex;
            align-items: center;
            gap: 3px;
            background: transparent;
            padding: 1px 0;
            min-height: 24px;
            overflow-x: auto;
            white-space: nowrap;
            scrollbar-width: thin;
        }
        .smart-tag-container::-webkit-scrollbar {
            height: 3px;
        }
        .smart-tag-container::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 3px;
        }
        .smart-tag-input {
            border: none;
            outline: none;
            flex-grow: 1;
            min-width: 65px;
            font-size: 0.78rem;
            padding: 1px 2px;
            background: transparent;
        }

        /* กล่อง Dropdown แสดงผล Autocomplete */
        .autocomplete-dropdown {
            position: absolute;
            top: 100%;
            left: 0;
            right: 0;
            z-index: 1050;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
            max-height: 200px;
            overflow-y: auto;
            display: none;
            margin-top: 2px;
        }
        .autocomplete-item {
            padding: 5px 10px;
            font-size: 0.78rem;
            cursor: pointer;
            border-bottom: 1px solid #f1f5f9;
            color: #334155;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .autocomplete-item:hover, .autocomplete-item.active {
            background-color: #eff6ff;
            color: #2563eb;
            font-weight: 600;
        }

        /* กรอบตัวอักษรพิเศษ NOT */
        .token-badge-not {
            display: inline-flex;
            align-items: center;
            font-size: 0.68rem;
            font-weight: 800;
            letter-spacing: 0.5px;
            padding: 1px 4px;
            border-radius: 3px;
            background: #fef2f2;
            color: #dc2626;
            border: 1px solid #f87171;
            flex-shrink: 0;
        }
        /* กรอบตัวอักษรพิเศษ START */
        .token-badge-start {
            display: inline-flex;
            align-items: center;
            font-size: 0.68rem;
            font-weight: 800;
            letter-spacing: 0.5px;
            padding: 1px 4px;
            border-radius: 3px;
            background: #fff7ed;
            color: #ea580c;
            border: 1px solid #fdba74;
            flex-shrink: 0;
        }
        /* กรอบตัวอักษรพิเศษ OR */
        .token-badge-or {
            display: inline-flex;
            align-items: center;
            font-size: 0.68rem;
            font-weight: 800;
            letter-spacing: 0.5px;
            padding: 1px 4px;
            border-radius: 3px;
            background: #f0fdf4;
            color: #16a34a;
            border: 1px solid #86efac;
            flex-shrink: 0;
        }
        /* กรอบตัวอักษรพิเศษ AND */
        .token-badge-and {
            display: inline-flex;
            align-items: center;
            font-size: 0.68rem;
            font-weight: 800;
            letter-spacing: 0.5px;
            padding: 1px 4px;
            border-radius: 3px;
            background: #eff6ff;
            color: #2563eb;
            border: 1px solid #60a5fa;
            flex-shrink: 0;
        }
        /* ชิปคำค้นหาทั่วไป */
        .token-badge-word {
            display: inline-flex;
            align-items: center;
            font-size: 0.74rem;
            padding: 1px 5px;
            border-radius: 3px;
            background: #f1f5f9;
            color: #1e293b;
            border: 1px solid #cbd5e1;
            flex-shrink: 0;
        }
        .token-remove-btn {
            margin-left: 3px;
            cursor: pointer;
            color: #94a3b8;
            font-size: 0.70rem;
            line-height: 1;
        }
        .token-remove-btn:hover { color: #dc2626; }

        /* Print CSS for Clean PDF Export (A4 Landscape, Perfect Thai Fonts) */
        @media print {
            @page {
                size: A4 landscape;
                margin: 10mm;
            }
            body {
                background: #ffffff !important;
                font-family: 'Sarabun', 'Leelawadee UI', 'Segoe UI', Tahoma, sans-serif !important;
                font-size: 9pt !important;
                color: #000000 !important;
            }
            .navbar, 
            #mainFilterForm, 
            .pagination, 
            .modal, 
            .btn, 
            .alert, 
            .dropdown {
                display: none !important;
            }
            .card {
                border: none !important;
                box-shadow: none !important;
                padding: 0 !important;
            }
            .table-container {
                max-height: none !important;
                overflow: visible !important;
            }
            .table {
                width: 100% !important;
                font-size: 8.5pt !important;
                border: 1px solid #000000 !important;
                border-collapse: collapse !important;
            }
            .table th {
                background-color: #f1f5f9 !important;
                color: #000000 !important;
                border: 1px solid #000000 !important;
                position: static !important;
                font-weight: bold !important;
            }
            .table td {
                border: 1px solid #cbd5e1 !important;
                padding: 4px 6px !important;
            }
            .badge {
                border: 1px solid #000000 !important;
                color: #000000 !important;
                background: transparent !important;
                padding: 1px 4px !important;
            }
            .print-header {
                display: block !important;
                margin-bottom: 12px;
                border-bottom: 2px solid #000000;
                padding-bottom: 6px;
            }
        }
        .print-header { display: none; }
    </style>
</head>
<body>

<!-- Global Slim Top Progress Bar -->
<div id="globalTopProgressBar" style="position: fixed; top: 0; left: 0; width: 0%; height: 3px; background: linear-gradient(90deg, #3b82f6, #6366f1, #10b981); z-index: 99999; transition: width 0.25s ease, opacity 0.3s ease; opacity: 0; pointer-events: none;"></div>

<nav class="navbar navbar-expand-xl navbar-dark app-navbar py-2 mb-2 sticky-top">
    <div class="container-fluid px-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
        
        <!-- Left: System Brand & Search/View Controls -->
        <div class="d-flex flex-wrap align-items-center gap-2">
            <!-- System Brand -->
            <a class="navbar-brand d-flex align-items-center text-white text-decoration-none py-0 me-1" href="index.php">
                <i class="bi bi-file-earmark-spreadsheet-fill text-primary-subtle me-2 fs-5" style="color: #818cf8 !important;"></i>
                <span class="nav-brand-text">Data Search & Filter System</span>
            </a>

            <?php if (!empty($allColumns)): ?>
                <!-- Vertical Divider -->
                <div class="nav-divider d-none d-md-block"></div>

                <!-- Center/Controls: Search & Filter Toolbar inside Navbar -->
                <form id="mainFilterForm" method="GET" action="index.php" class="d-flex flex-wrap align-items-center gap-2 m-0">
                    
                    <!-- Compare & Dashboard Trigger Button (Replaces bulky search bar) -->
                    <button type="button" class="nav-btn nav-btn-primary shadow-sm" onclick="openCompareModal()" title="Dashboard เปรียบเทียบข้อมูล (รองรับ AND, OR, NOT, Autocomplete)">
                        <i class="bi bi-bar-chart-line-fill text-warning me-1"></i>
                        <span>Compare / Dashboard</span>
                    </button>

                    <!-- Group 1: Columns Visibility & Filter Toggle -->
                    <div class="d-inline-flex align-items-center gap-1">
                        <!-- Columns Visibility Dropdown -->
                        <div class="dropdown">
                            <button class="nav-btn nav-btn-secondary dropdown-toggle" type="button" id="colDropdown" data-bs-toggle="dropdown" data-bs-auto-close="outside" title="Toggle visible columns">
                                <i class="bi bi-columns-gap text-primary-subtle" style="color: #a5b4fc !important;"></i>
                                <span>Columns</span>
                                <span class="badge bg-indigo ms-1" style="background-color: #4f46e5; font-size: 0.70rem; padding: 2px 5px;"><?= count($activeCols) ?>/<?= count($allColumns) ?></span>
                            </button>
                            <div class="dropdown-menu dropdown-menu-custom shadow-lg border-0" aria-labelledby="colDropdown">
                                <div class="col-dropdown-header border-bottom">
                                    <div class="d-flex justify-content-between align-items-center pb-2 mb-2">
                                        <span class="small fw-bold text-dark"><i class="bi bi-check2-square text-primary me-1"></i>Select Columns</span>
                                        <div class="btn-group btn-group-sm">
                                            <button type="button" class="btn btn-link p-0 text-decoration-none small me-2" onclick="selectAll(true)">Select All</button>
                                            <button type="button" class="btn btn-link p-0 text-decoration-none small text-danger" onclick="selectAll(false)">Clear All</button>
                                        </div>
                                    </div>
                                    <div>
                                        <input type="text" class="form-control form-control-sm" id="searchColInput" placeholder="Search column name..." onkeyup="filterColumnList()">
                                    </div>
                                </div>
                                <div id="columnCheckboxes" class="col-dropdown-list py-1">
                                    <?php foreach ($allColumns as $key => $label): ?>
                                        <?php $isActive = in_array($key, $activeCols); ?>
                                        <label class="d-flex align-items-center col-item-check" data-label="<?= htmlspecialchars(mb_strtolower($label)) ?>">
                                            <input type="checkbox" name="cols[]" value="<?= $key ?>" class="form-check-input me-2 col-cb" <?= $isActive ? 'checked' : '' ?>>
                                            <span class="text-truncate"><?= htmlspecialchars($label) ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                                <div class="col-dropdown-footer d-flex flex-column gap-1 bg-light">
                                    <button type="submit" class="btn btn-primary btn-sm w-100 fw-semibold">Apply Columns</button>
                                    <button type="button" class="btn btn-outline-secondary btn-sm w-100 fw-semibold" onclick="openManageColumnsModal()">
                                        <i class="bi bi-gear-fill me-1"></i> Manage Columns
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Advanced Filters Toggle Button -->
                        <button class="nav-btn nav-btn-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#filterPanel" aria-expanded="<?= $activeFilterCount > 0 ? 'true' : 'false' ?>" title="Toggle advanced column filters">
                            <i class="bi bi-funnel-fill text-primary-subtle" style="color: #a5b4fc !important;"></i>
                            <span>Filters</span>
                            <?php if ($activeFilterCount > 0): ?>
                                <span class="badge bg-danger ms-1" style="font-size: 0.70rem; padding: 2px 5px;"><?= $activeFilterCount ?></span>
                            <?php endif; ?>
                        </button>
                    </div>

                    <!-- Group 2: Datasets Dropdown Menu (Unified Datasets & Save Snapshot) -->
                    <div class="dropdown ms-1">
                        <button class="nav-btn nav-btn-secondary dropdown-toggle" type="button" id="datasetDropdownMenu" data-bs-toggle="dropdown" aria-expanded="false" title="Dataset Views & Snapshots">
                            <i class="bi bi-box-seam-fill text-indigo" style="color: #818cf8 !important;"></i>
                            <span>Datasets</span>
                        </button>
                        <ul class="dropdown-menu shadow-lg border-0" aria-labelledby="datasetDropdownMenu" style="min-width: 210px;">
                            <li>
                                <a class="dropdown-item d-flex align-items-center py-2 small" href="javascript:void(0)" onclick="openDatasetsListModal()">
                                    <i class="bi bi-folder2-open text-primary fs-5 me-2"></i>
                                    <div>
                                        <div class="fw-semibold text-dark">View Saved Datasets</div>
                                        <small class="text-muted" style="font-size: 0.72rem;">Browse and restore snapshots</small>
                                    </div>
                                </a>
                            </li>
                            <li><hr class="dropdown-divider my-1"></li>
                            <li>
                                <a class="dropdown-item d-flex align-items-center py-2 small" href="javascript:void(0)" onclick="openSaveDatasetModal()">
                                    <i class="bi bi-floppy-fill text-success fs-5 me-2"></i>
                                    <div>
                                        <div class="fw-semibold text-dark">Save Current View</div>
                                        <small class="text-muted" style="font-size: 0.72rem;">Save snapshot with filters</small>
                                    </div>
                                </a>
                            </li>
                        </ul>
                    </div>

                    <?php if ($search !== '' || $activeFilterCount > 0): ?>
                        <a href="index.php" class="nav-btn nav-btn-clear ms-1" title="Clear all search keywords and column filters">
                            <i class="bi bi-x-circle-fill"></i>
                            <span>Clear</span>
                        </a>
                    <?php endif; ?>

                </form>
            <?php endif; ?>
        </div>

        <!-- Right Side: Undo, Add Data Button & Consolidated Actions Dropdown -->
        <div class="d-flex align-items-center gap-2 ms-auto">
            <?php if (!empty($allColumns)): ?>
                <!-- Undo Button (Icon + Tooltip for compact layout) -->
                <button type="button" class="nav-btn nav-btn-secondary" id="undoBtn" onclick="performUndo()" disabled title="Undo Last Edit / Delete" style="opacity: 0.5;">
                    <i class="bi bi-arrow-counterclockwise"></i>
                    <span class="d-none d-sm-inline">Undo</span>
                </button>

                <!-- Vertical Divider -->
                <div class="nav-divider"></div>

                <!-- Primary Action: Add Data Button -->
                <button type="button" class="nav-btn nav-btn-success shadow-sm" onclick="openAddRowModal()" title="Insert new data row">
                    <i class="bi bi-plus-circle-fill"></i>
                    <span>Add Data</span>
                </button>

                <!-- Consolidated Actions Dropdown (Export, Import, Clear Data) -->
                <div class="dropdown">
                    <button class="nav-btn nav-btn-primary dropdown-toggle shadow-sm" type="button" id="dataActionsDropdown" data-bs-toggle="dropdown" aria-expanded="false" title="Data & File Actions">
                        <i class="bi bi-gear-fill me-1"></i>
                        <span>Actions</span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow-lg border-0" aria-labelledby="dataActionsDropdown" style="min-width: 220px;">
                        <li class="dropdown-header text-uppercase fw-bold text-muted small" style="font-size: 0.68rem; letter-spacing: 0.5px;">File Operations</li>
                        <li>
                            <a class="dropdown-item d-flex align-items-center py-2 small" href="javascript:void(0)" data-bs-toggle="modal" data-bs-target="#uploadModal">
                                <i class="bi bi-cloud-arrow-down-fill text-primary fs-5 me-2"></i>
                                <div>
                                    <div class="fw-semibold text-dark">Import File</div>
                                    <small class="text-muted" style="font-size: 0.72rem;">Upload Excel or CSV file</small>
                                </div>
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item d-flex align-items-center py-2 small" href="javascript:void(0)" onclick="startExcelExportWithProgress('<?= htmlspecialchars($exportExcelUrl) ?>')">
                                <i class="bi bi-file-earmark-excel-fill text-success fs-5 me-2"></i>
                                <div>
                                    <div class="fw-semibold text-dark">Export to Excel</div>
                                    <small class="text-muted" style="font-size: 0.72rem;">Download CSV with live %</small>
                                </div>
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item d-flex align-items-center py-2 small" href="javascript:void(0)" onclick="window.print()">
                                <i class="bi bi-file-earmark-pdf-fill text-danger fs-5 me-2"></i>
                                <div>
                                    <div class="fw-semibold text-dark">Save as PDF</div>
                                    <small class="text-muted" style="font-size: 0.72rem;">Clean print layout A4</small>
                                </div>
                            </a>
                        </li>
                        <li><hr class="dropdown-divider my-1"></li>
                        <li class="dropdown-header text-uppercase fw-bold text-danger small" style="font-size: 0.68rem; letter-spacing: 0.5px;">Danger Zone</li>
                        <li>
                            <a class="dropdown-item d-flex align-items-center py-2 small text-danger" href="javascript:void(0)" data-bs-toggle="modal" data-bs-target="#clearModal">
                                <i class="bi bi-trash3-fill text-danger fs-5 me-2"></i>
                                <div>
                                    <div class="fw-semibold">Clear All Data</div>
                                    <small class="text-danger-emphasis" style="font-size: 0.72rem;">Empty entire database table</small>
                                </div>
                            </a>
                        </li>
                    </ul>
                </div>
            <?php endif; ?>

            <!-- User Profile & Logout Dropdown -->
            <div class="dropdown">
                <button class="nav-btn nav-btn-secondary dropdown-toggle" type="button" id="userMenuBtn" data-bs-toggle="dropdown" aria-expanded="false" title="Logged in as <?= htmlspecialchars($currentUser['username']) ?>">
                    <i class="bi bi-person-circle text-primary-subtle" style="color: #818cf8 !important;"></i>
                    <span class="fw-semibold"><?= htmlspecialchars($currentUser['username']) ?></span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow-lg border-0" aria-labelledby="userMenuBtn" style="min-width: 170px;">
                    <li class="px-3 py-2 border-bottom">
                        <div class="small fw-bold text-dark"><?= htmlspecialchars($currentUser['username']) ?></div>
                        <div class="text-muted" style="font-size: 0.70rem;">Role: <?= htmlspecialchars($currentUser['role']) ?></div>
                    </li>
                    <li>
                        <a class="dropdown-item d-flex align-items-center py-2 text-danger small" href="logout.php">
                            <i class="bi bi-box-arrow-right me-2"></i> ออกจากระบบ
                        </a>
                    </li>
                </ul>
            </div>

            <span class="badge text-slate fw-semibold px-2 py-1" style="background-color: #334155; color: #94a3b8; font-size: 0.72rem;" title="App Version">v<?= APP_VERSION ?></span>
        </div>
    </div>
</nav>

<div class="container-fluid px-3 mb-3">

    <!-- Status Alert Messages -->
    <?php if (isset($_GET['status'])): ?>
        <?php if ($_GET['status'] === 'success'): ?>
            <div class="alert alert-success alert-dismissible fade show py-1 px-3 small mb-2 shadow-sm" role="alert">
                <i class="bi bi-check-circle-fill me-1"></i> Data imported successfully! (Total <?= htmlspecialchars($_GET['count'] ?? 0) ?> rows)
                <button type="button" class="btn-close py-2" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php elseif ($_GET['status'] === 'success_clear'): ?>
            <div class="alert alert-warning alert-dismissible fade show py-1 px-3 small mb-2 shadow-sm" role="alert">
                <i class="bi bi-trash3-fill me-1"></i> Table data cleared successfully.
                <button type="button" class="btn-close py-2" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php elseif ($_GET['status'] === 'error'): ?>
            <div class="alert alert-danger alert-dismissible fade show py-1 px-3 small mb-2 shadow-sm" role="alert">
                <i class="bi bi-exclamation-triangle-fill me-1"></i> <?= htmlspecialchars($_GET['msg'] ?? 'Error occurred') ?>
                <button type="button" class="btn-close py-2" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <?php if (empty($allColumns)): ?>
        <?php 
            $savedDatasetsCount = 0;
            try {
                $savedDatasetsCountStmt = $pdo->prepare("SELECT COUNT(*) FROM saved_datasets WHERE user_id = :uid");
                $savedDatasetsCountStmt->execute([':uid' => $currentUserId]);
                $savedDatasetsCount = (int)$savedDatasetsCountStmt->fetchColumn();
            } catch (Exception $e) {}
        ?>
        <div class="card text-center py-5 shadow-sm">
            <div class="card-body">
                <i class="bi bi-file-earmark-arrow-up text-primary" style="font-size: 3rem;"></i>
                <h5 class="fw-bold mt-2 text-dark">No Data Available</h5>
                <p class="text-muted small mb-3">Supports any Excel or CSV format, or restore from a saved dataset snapshot.</p>
                <div class="d-flex justify-content-center align-items-center gap-2 flex-wrap">
                    <button type="button" class="btn btn-primary btn-sm px-3 py-1 fw-semibold" data-bs-toggle="modal" data-bs-target="#uploadModal">
                        <i class="bi bi-cloud-arrow-down-fill me-1"></i> Import Excel / CSV Now
                    </button>
                    <?php if ($savedDatasetsCount > 0): ?>
                        <button type="button" onclick="openDatasetsListModal()" class="btn btn-indigo btn-sm px-3 py-1 fw-semibold text-white shadow-sm" style="background-color: #4f46e5; border-color: #4338ca;">
                            <i class="bi bi-box-seam-fill me-1"></i> Saved Datasets
                            <span class="badge bg-white text-dark ms-1"><?= $savedDatasetsCount ?></span>
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php else: ?>

        <!-- Detailed Filter Panel (Collapse Section under Navbar) -->
        <div class="collapse <?= $activeFilterCount > 0 ? 'show' : '' ?> mb-2" id="filterPanel">
            <div class="card p-2 shadow-sm bg-light border">
                <div class="d-flex justify-content-between align-items-center mb-2 pb-1 border-bottom">
                    <span class="small fw-bold text-primary"><i class="bi bi-funnel-fill me-1"></i> Advanced Column Filters</span>
                    <button type="button" class="btn-close btn-sm" data-bs-toggle="collapse" data-bs-target="#filterPanel" aria-label="Close"></button>
                </div>
                <div class="row g-2 align-items-stretch">
                    <?php foreach ($activeCols as $key): ?>
                        <?php 
                            $label = $allColumns[$key] ?? $key;
                            $currentVal = $filters[$key] ?? '';
                        ?>
                        <div class="col-xxl-3 col-xl-3 col-lg-4 col-md-6 col-sm-12">
                            <div class="filter-field-box" onclick="focusTagInput('<?= $key ?>')">
                                <div class="filter-field-label" title="<?= htmlspecialchars($label) ?>">
                                    <span><?= htmlspecialchars($label) ?></span>
                                </div>
                                
                                <input type="hidden" form="mainFilterForm" id="raw_<?= $key ?>" name="f[<?= $key ?>]" value="<?= htmlspecialchars($currentVal) ?>">
                                
                                <div class="smart-tag-container" id="box_<?= $key ?>">
                                    <input type="text" 
                                           id="tag_inp_<?= $key ?>" 
                                           class="smart-tag-input" 
                                           placeholder="" 
                                           autocomplete="off"
                                           oninput="handleTagInput('<?= $key ?>')"
                                           onkeydown="handleTagKeyDown(event, '<?= $key ?>')" 
                                           onblur="handleTagBlur('<?= $key ?>')">
                                </div>

                                <!-- กล่อง Dropdown Autocomplete -->
                                <div class="autocomplete-dropdown" id="ac_drop_<?= $key ?>"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="d-flex justify-content-between align-items-center px-1 mb-1 small text-muted">
            <div>
                Total Records: <strong class="text-primary"><?= number_format($totalRecords) ?></strong> rows
                <?php if ($activeFilterCount > 0): ?>
                    <span class="badge bg-danger ms-1"><?= $activeFilterCount ?> active filter<?= $activeFilterCount > 1 ? 's' : '' ?></span>
                <?php endif; ?>
            </div>
            <div>
                Page <strong><?= $page ?></strong> / <?= $totalPages ?>
            </div>
        </div>

        <!-- Table View -->
        <div class="card p-1 shadow-sm mb-2">
            <!-- Print Header for PDF Export -->
            <div class="print-header">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h4 class="mb-1 fw-bold text-dark">Filtered Data Report</h4>
                        <div class="small text-muted">
                            Total Records: <strong><?= number_format($totalRecords) ?></strong> rows | 
                            Active Columns: <?= count($activeCols) ?> columns
                        </div>
                    </div>
                    <div class="text-end small text-muted">
                        <div>Exported on: <?= date('d/m/Y H:i') ?></div>
                        <div>Page: <?= $page ?> / <?= $totalPages ?></div>
                    </div>
                </div>
            </div>

            <div class="table-container">
                <table class="table table-hover table-bordered table-striped align-middle text-nowrap mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="text-center" style="width: 55px;" title="Row Number (Hover to delete)">
                                #
                            </th>
                            <?php foreach ($activeCols as $key): ?>
                                <th><?= htmlspecialchars($allColumns[$key] ?? $key) ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($displayRecords)): ?>
                            <tr>
                                <td colspan="<?= count($activeCols) + 1 ?>" class="text-center py-5 text-muted">
                                    <i class="bi bi-inbox fs-2 d-block mb-2 text-secondary"></i>
                                    No records found matching the criteria
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php $rowNum = $offset + 1; foreach ($displayRecords as $row): ?>
                                <tr id="record_row_<?= (int)$row['_id'] ?>">
                                    <td class="row-num-col text-muted small" title="Click to delete this record">
                                        <span class="row-num-text"><?= $rowNum++ ?></span>
                                        <button type="button" class="btn btn-outline-danger btn-xs row-del-btn border-0" 
                                                onclick="confirmDeleteRow(<?= (int)$row['_id'] ?>)" 
                                                title="Delete this record">
                                            <i class="bi bi-trash3-fill"></i>
                                        </button>
                                    </td>
                                    <?php foreach ($activeCols as $key): ?>
                                        <?php 
                                            $val = $row[$key] ?? ''; 
                                            $colLabel = $allColumns[$key] ?? '';
                                        ?>
                                        <td class="editable-cell" 
                                            data-id="<?= (int)$row['_id'] ?>" 
                                            data-col="<?= htmlspecialchars($key) ?>" 
                                            data-raw="<?= htmlspecialchars($val) ?>" 
                                            title="Click to edit cell"><?= renderCellValue($val, $colLabel) ?></td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Pagination Bar -->
        <?php if ($totalPages > 1): ?>
            <div class="d-flex justify-content-between align-items-center px-1">
                <small class="text-muted">
                    Showing rows <?= number_format($offset + 1) ?> to <?= number_format(min($totalRecords, $offset + $perPage)) ?> of <?= number_format($totalRecords) ?> total records
                </small>
                <nav>
                    <ul class="pagination pagination-sm mb-0">
                        <!-- First Page -->
                        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= $paginationUrl . 1 ?>" title="First Page (หน้าแรก)" aria-label="First">
                                <i class="bi bi-chevron-double-left"></i>
                            </a>
                        </li>
                        <!-- Previous Page -->
                        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= $paginationUrl . ($page - 1) ?>" title="Previous Page (ก่อนหน้า)" aria-label="Previous">
                                <i class="bi bi-chevron-left"></i>
                            </a>
                        </li>
                        <?php 
                            $startP = max(1, $page - 2);
                            $endP = min($totalPages, $page + 2);
                            for ($p = $startP; $p <= $endP; $p++): 
                        ?>
                            <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                                <a class="page-link" href="<?= $paginationUrl . $p ?>"><?= $p ?></a>
                            </li>
                        <?php endfor; ?>
                        <!-- Next Page -->
                        <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= $paginationUrl . ($page + 1) ?>" title="Next Page (ถัดไป)" aria-label="Next">
                                <i class="bi bi-chevron-right"></i>
                            </a>
                        </li>
                        <!-- Last Page -->
                        <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= $paginationUrl . $totalPages ?>" title="Last Page (หน้าสุดท้าย)" aria-label="Last">
                                <i class="bi bi-chevron-double-right"></i>
                            </a>
                        </li>
                    </ul>
                </nav>
            </div>
        <?php endif; ?>

    <?php endif; ?>

</div>

<!-- Modal Upload -->
<div class="modal fade" id="uploadModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow border-0">
            <div class="modal-header bg-primary text-white py-2">
                <h6 class="modal-title fw-bold"><i class="bi bi-file-earmark-excel-fill me-2"></i>Import Excel / CSV File</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="importForm" action="import.php" method="POST" enctype="multipart/form-data">
                <input type="hidden" name="import_mode" id="importMode" value="append">
                <div class="modal-body py-3">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Select File (.xlsx, .xls, .csv)</label>
                        <input class="form-control form-control-sm" type="file" id="excelFileInput" name="excel_file" accept=".xlsx, .xls, .csv" required>
                    </div>
                    <label class="form-label small fw-semibold">Choose Import Mode:</label>
                    <div class="d-grid gap-2">
                        <button type="button" class="btn btn-outline-primary text-start p-2" onclick="submitImport('append')">
                            <div class="fw-bold small"><i class="bi bi-plus-circle me-1"></i> Append Data</div>
                            <small class="text-muted" style="font-size: 0.75rem;">Keep existing data and add rows from this new file.</small>
                        </button>
                        <button type="button" class="btn btn-outline-danger text-start p-2" onclick="submitImport('overwrite')">
                            <div class="fw-bold small"><i class="bi bi-arrow-repeat me-1"></i> Overwrite All Data</div>
                            <small class="text-muted" style="font-size: 0.75rem;">Clear all existing data and initialize new schema from this file.</small>
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Import Progress with Real-time % and Status -->
<div class="modal fade" id="importProgressModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow border-0">
            <div class="modal-header bg-primary text-white py-2">
                <h6 class="modal-title fw-bold">
                    <i class="bi bi-cloud-arrow-down-fill me-2"></i>Importing Data...
                </h6>
            </div>
            <div class="modal-body py-4 px-4 text-center">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <span class="small fw-semibold text-muted" id="importStatusText">Uploading file to server...</span>
                    <span class="badge bg-primary fs-6" id="importPercentBadge">0%</span>
                </div>
                
                <div class="progress mb-2" style="height: 14px; border-radius: 7px; background-color: #e2e8f0;">
                    <div id="importProgressBar" 
                         class="progress-bar progress-bar-striped progress-bar-animated bg-primary" 
                         role="progressbar" 
                         style="width: 0%;"></div>
                </div>

                <div class="small text-muted d-flex justify-content-between" id="importFileDetails">
                    <span id="importFileName" class="text-truncate" style="max-width: 200px;">File: -</span>
                    <span id="importModeLabel">Mode: Append</span>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Confirm Clear -->
<div class="modal fade" id="clearModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white py-2">
                <h6 class="modal-title fw-bold"><i class="bi bi-exclamation-triangle-fill me-2"></i>Confirm Clear Data</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body py-3 text-center">
                <p class="small fw-semibold mb-1">Are you sure you want to clear all data?</p>
                <p class="text-muted mb-0" style="font-size: 0.75rem;">All records and column structures will be removed completely.</p>
            </div>
            <div class="modal-footer py-1 justify-content-center">
                <button type="button" class="btn btn-secondary btn-sm px-3" data-bs-dismiss="modal">Cancel</button>
                <form action="clear_data.php" method="POST" class="m-0">
                    <button type="submit" name="confirm_clear" class="btn btn-danger btn-sm px-3">
                        <i class="bi bi-trash3-fill me-1"></i> Clear Data
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Modal Export Loading Bar with Real-time % -->
<div class="modal fade" id="exportProgressModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow border-0">
            <div class="modal-header bg-success text-white py-2">
                <h6 class="modal-title fw-bold">
                    <i class="bi bi-file-earmark-arrow-down-fill me-2"></i>Exporting Data to Excel...
                </h6>
            </div>
            <div class="modal-body py-4 px-4 text-center">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <span class="small fw-semibold text-muted" id="exportStatusText">Preparing data stream...</span>
                    <span class="badge bg-success fs-6" id="exportPercentBadge">0%</span>
                </div>
                
                <div class="progress mb-2" style="height: 14px; border-radius: 7px; background-color: #e2e8f0;">
                    <div id="exportProgressBar" 
                         class="progress-bar progress-bar-striped progress-bar-animated bg-success" 
                         role="progressbar" 
                         style="width: 0%;"></div>
                </div>

                <div class="small text-muted d-flex justify-content-between" id="exportRowCounter">
                    <span>Exported rows: <strong id="exportedRowCount">0</strong></span>
                    <span>Total rows: <strong><?= number_format($totalRecords) ?></strong></span>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Save Dataset (All-in-One Snapshot: Table Data + Active Filters) -->
<div class="modal fade" id="saveDatasetModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 460px;">
        <div class="modal-content shadow border-0" style="border-radius: 12px; overflow: hidden;">
            <div class="modal-header py-2 text-white" style="background: #4f46e5;">
                <h6 class="modal-title fw-bold">
                    <i class="bi bi-box-seam-fill me-2"></i>Save Dataset Snapshot
                </h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body py-3 px-4">
                <div id="datasetQuotaAlert" class="alert alert-warning py-2 px-3 small mb-2 d-none">
                    <i class="bi bi-exclamation-triangle-fill me-1"></i>
                    <strong>Quota Full (5/5):</strong> Please choose a dataset to overwrite below.
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-semibold text-dark mb-1">Dataset Name:</label>
                    <input type="text" id="datasetNameInput" class="form-control form-control-sm" placeholder="e.g. Semester 1/2024 or MOU Group Filter" required>
                </div>

                <div id="overwriteSelectDiv" class="mb-3 d-none">
                    <label class="form-label small fw-semibold text-danger mb-1">Overwrite Existing Dataset (Optional):</label>
                    <select id="datasetOverwriteSelect" class="form-select form-select-sm">
                        <option value="0">-- Create New Dataset --</option>
                    </select>
                </div>

                <div class="d-flex justify-content-between align-items-center bg-light p-2 rounded small text-muted border">
                    <span><i class="bi bi-hdd-network me-1"></i> Quota: <strong id="datasetQuotaText">Checking...</strong></span>
                    <span><i class="bi bi-table me-1"></i> Rows: <strong><?= number_format($totalRecords) ?></strong></span>
                </div>
            </div>
            <div class="modal-footer py-2 px-3 justify-content-between bg-light">
                <button type="button" class="btn btn-outline-secondary btn-sm" onclick="openDatasetsListModal()">
                    <i class="bi bi-collection-fill me-1"></i> View Datasets
                </button>
                <div>
                    <button type="button" class="btn btn-secondary btn-sm px-3 me-1" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary btn-sm px-3 fw-semibold" id="saveDatasetConfirmBtn" style="background-color: #4f46e5; border-color: #4338ca;" onclick="confirmSaveDataset()">
                        <i class="bi bi-check-circle me-1"></i> Save Dataset
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Quick View & Load Datasets (In-page Pop-up) -->
<div class="modal fade" id="datasetsListModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable" style="max-width: 520px;">
        <div class="modal-content shadow-lg border-0" style="border-radius: 12px; overflow: hidden;">
            <div class="modal-header py-2 px-3 text-white" style="background: #1e293b; border-bottom: 1px solid #334155;">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-box-seam-fill fs-5" style="color: #818cf8;"></i>
                    <h6 class="modal-title fw-bold mb-0 text-white">Saved Datasets</h6>
                    <span class="badge rounded-pill" id="datasetListCountBadge" style="background: #334155; color: #cbd5e1; font-size: 0.72rem;">0</span>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3" id="datasetsListContainer" style="background: #f8fafc; min-height: 140px; max-height: 65vh; overflow-y: auto;">
                <div class="text-center py-4 text-muted">
                    <span class="spinner-border spinner-border-sm me-2 text-primary"></span> Loading datasets...
                </div>
            </div>
            <div class="modal-footer py-2 px-3 justify-content-between bg-white border-top">
                <a href="datasets.php?return_url=<?= urlencode($_SERVER['REQUEST_URI'] ?? 'index.php') ?>" class="btn btn-link btn-sm text-decoration-none text-muted p-0">
                    <i class="bi bi-gear-fill me-1"></i> Manage Quota & Storage
                </a>
                <button type="button" class="btn btn-secondary btn-sm px-3" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Save Dataset Progress with Real-time % and Status -->
<div class="modal fade" id="saveDatasetProgressModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow border-0" style="border-radius: 12px; overflow: hidden;">
            <div class="modal-header py-2 text-white" style="background: #4f46e5;">
                <h6 class="modal-title fw-bold">
                    <i class="bi bi-box-seam-fill me-2"></i>Saving Dataset Snapshot...
                </h6>
            </div>
            <div class="modal-body py-4 px-4 text-center">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <span class="small fw-semibold text-muted" id="saveDatasetStatusText">Collecting rows from table...</span>
                    <span class="badge fs-6 text-white" id="saveDatasetPercentBadge" style="background: #4f46e5;">0%</span>
                </div>
                
                <div class="progress mb-2" style="height: 14px; border-radius: 7px; background-color: #e2e8f0;">
                    <div id="saveDatasetProgressBar" 
                         class="progress-bar progress-bar-striped progress-bar-animated" 
                         role="progressbar" 
                         style="width: 0%; background: #4f46e5; transition: width 0.3s ease;"></div>
                </div>

                <div class="small text-muted d-flex justify-content-between" id="saveDatasetDetails">
                    <span id="saveDatasetTargetName" class="text-truncate" style="max-width: 240px;">Name: -</span>
                    <span><strong><?= number_format($totalRecords) ?></strong> rows</span>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Load Dataset Progress with Real-time % and Status -->
<div class="modal fade" id="loadDatasetProgressModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow border-0" style="border-radius: 12px; overflow: hidden;">
            <div class="modal-header py-2 text-white" style="background: #4f46e5;">
                <h6 class="modal-title fw-bold">
                    <i class="bi bi-box-seam-fill me-2"></i>Loading Dataset into Table...
                </h6>
            </div>
            <div class="modal-body py-4 px-4 text-center">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <span class="small fw-semibold text-muted" id="loadStatusText">Preparing dataset...</span>
                    <span class="badge fs-6 text-white" id="loadPercentBadge" style="background: #4f46e5;">0%</span>
                </div>
                
                <div class="progress mb-2" style="height: 14px; border-radius: 7px; background-color: #e2e8f0;">
                    <div id="loadProgressBar" 
                         class="progress-bar progress-bar-striped progress-bar-animated" 
                         role="progressbar" 
                         style="width: 0%; background: #4f46e5; transition: width 0.3s ease;"></div>
                </div>

                <div class="small text-muted d-flex justify-content-between" id="loadDatasetDetails">
                    <span id="loadDatasetName" class="text-truncate" style="max-width: 260px;">Dataset: -</span>
                    <span id="loadRowCountLabel">0 rows</span>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Add / Edit Row -->
<div class="modal fade" id="rowModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content shadow border-0" style="max-height: 90vh; display: flex; flex-direction: column;">
            <div class="modal-header bg-primary text-white py-2 flex-shrink-0">
                <h6 class="modal-title fw-bold" id="rowModalTitle">
                    <i class="bi bi-plus-circle-fill me-2"></i>Add New Data
                </h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="rowForm" onsubmit="handleSaveRow(event)" class="d-flex flex-column flex-grow-1" style="min-height: 0; overflow: hidden; margin: 0;">
                <input type="hidden" id="editRowId" name="id" value="0">
                <div class="modal-body py-3 px-3" style="overflow-y: auto; max-height: calc(90vh - 120px);">
                    <div class="row g-2" id="rowModalFields">
                        <?php foreach ($allColumns as $k => $lbl): ?>
                            <div class="col-md-6 col-sm-12 position-relative">
                                <label class="form-label small fw-semibold text-truncate d-block mb-1" title="<?= htmlspecialchars($lbl) ?>">
                                    <?= htmlspecialchars($lbl) ?>
                                </label>
                                <input type="text" 
                                       class="form-control form-control-sm row-field-input" 
                                       id="row_field_<?= htmlspecialchars($k) ?>" 
                                       name="fields[<?= htmlspecialchars($k) ?>]" 
                                       autocomplete="off"
                                       oninput="handleModalFieldInput('<?= htmlspecialchars($k) ?>')"
                                       onkeydown="handleModalFieldKeyDown(event, '<?= htmlspecialchars($k) ?>')"
                                       onblur="handleModalFieldBlur('<?= htmlspecialchars($k) ?>')">
                                <div class="autocomplete-dropdown" id="modal_ac_drop_<?= htmlspecialchars($k) ?>"></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="modal-footer py-2 bg-light flex-shrink-0">
                    <button type="button" class="btn btn-secondary btn-sm px-3" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm px-4 fw-semibold" id="saveRowBtn">
                        <i class="bi bi-save me-1"></i> Save Data
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Confirm Delete Row -->
<div class="modal fade" id="deleteRowModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow border-0">
            <div class="modal-header bg-danger text-white py-2">
                <h6 class="modal-title fw-bold"><i class="bi bi-trash3-fill me-2"></i>Confirm Delete Record</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body py-3 text-center">
                <input type="hidden" id="deleteTargetRowId" value="0">
                <p class="small fw-semibold mb-1">Are you sure you want to delete this record?</p>
                <p class="text-muted mb-0" style="font-size: 0.75rem;">This record will be permanently deleted from the database.</p>
            </div>
            <div class="modal-footer py-1 justify-content-center">
                <button type="button" class="btn btn-secondary btn-sm px-3" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger btn-sm px-3" id="executeDeleteRowBtn" onclick="executeDeleteRow()">
                    <i class="bi bi-trash3-fill me-1"></i> Delete Record
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Manage Columns (Add, Rename, Delete) -->
<div class="modal fade" id="manageColumnsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content shadow border-0">
            <div class="modal-header bg-dark text-white py-2">
                <h6 class="modal-title fw-bold">
                    <i class="bi bi-columns me-2 text-warning"></i>Manage Columns
                </h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body py-3">
                <!-- Add New Column Card -->
                <div class="card p-3 mb-3 bg-light border">
                    <h6 class="fw-bold mb-2 small text-primary"><i class="bi bi-plus-circle-fill me-1"></i> Add New Column</h6>
                    <div class="row g-2">
                        <div class="col-sm-9">
                            <input type="text" id="newColLabelInput" class="form-control form-control-sm" placeholder="Enter new column name (e.g. Phone Number, Department, Notes)...">
                        </div>
                        <div class="col-sm-3">
                            <button type="button" class="btn btn-success btn-sm w-100 fw-semibold" onclick="addNewColumn()">
                                <i class="bi bi-plus-lg me-1"></i> Add Column
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Existing Columns List -->
                <h6 class="fw-bold small text-muted mb-2"><i class="bi bi-list-check me-1"></i> Existing Columns in System (Rename / Delete)</h6>
                <div class="table-responsive border rounded" style="max-height: 320px; overflow-y: auto;">
                    <table class="table table-sm table-hover table-bordered align-middle mb-0">
                        <thead class="table-light sticky-top">
                            <tr>
                                <th style="width: 45px;" class="text-center">#</th>
                                <th>Column Name</th>
                                <th style="width: 150px;" class="text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="manageColsTableBody">
                            <?php $cNum = 1; foreach ($allColumns as $k => $lbl): ?>
                                <tr id="col_row_<?= htmlspecialchars($k) ?>">
                                    <td class="text-center text-muted small"><?= $cNum++ ?></td>
                                    <td>
                                        <input type="text" class="form-control form-control-sm col-rename-input" id="rename_inp_<?= htmlspecialchars($k) ?>" value="<?= htmlspecialchars($lbl) ?>">
                                    </td>
                                    <td class="text-center">
                                        <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2 me-1" title="Save Rename" onclick="saveRenameColumn('<?= htmlspecialchars($k) ?>')">
                                            <i class="bi bi-check-lg"></i> Save
                                        </button>
                                        <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2" title="Delete Column" onclick="confirmDeleteColumn('<?= htmlspecialchars($k) ?>', '<?= htmlspecialchars(addslashes($lbl)) ?>')">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer py-2 bg-light justify-content-between">
                <small class="text-muted"><i class="bi bi-info-circle me-1"></i>Modifying or adding columns directly updates table views and exports.</small>
                <button type="button" class="btn btn-secondary btn-sm px-3" data-bs-dismiss="modal" onclick="window.location.reload()">Close / Refresh</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Compare Dashboard (Modern Clean White UI) -->
<div class="modal fade" id="compareModal" tabindex="-1" aria-hidden="true" style="z-index: 1060;">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content shadow-lg border-0" style="background: #ffffff; color: #1e293b; border-radius: 16px; overflow: hidden;">
            <div class="modal-header py-3 px-4" style="background: #ffffff; border-bottom: 1px solid #e2e8f0;">
                <div class="d-flex align-items-center">
                    <div class="rounded-circle d-flex align-items-center justify-content-center me-3" style="width: 40px; height: 40px; background: #eff6ff; color: #2563eb;">
                        <i class="bi bi-bar-chart-fill fs-5"></i>
                    </div>
                    <div>
                        <h6 class="modal-title fw-bold text-slate-800 m-0" style="font-size: 1.05rem;" data-pv-i18n="title"></h6>
                        <small class="text-muted" style="font-size: 0.78rem;" data-pv-i18n="subtitle"></small>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2 ms-3 flex-shrink-0">
                    <!-- สลับภาษา ไทย / English (จำค่าไว้ในเบราว์เซอร์) -->
                    <div class="btn-group btn-group-sm" role="group" aria-label="Language">
                        <button type="button" class="btn btn-outline-secondary" id="pvLangTh" onclick="pvSetLang('th')">ไทย</button>
                        <button type="button" class="btn btn-outline-secondary" id="pvLangEn" onclick="pvSetLang('en')">EN</button>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
            </div>
            <div class="modal-body p-4" style="background: #f8fafc;">
                <div id="cmpPivotPane">
                    <!-- วิธีใช้แบบสั้น -->
                    <div class="small text-slate-700 mb-3 p-2 rounded-3" style="background:#eff6ff;">
                        <i class="bi bi-lightbulb-fill text-warning me-1"></i><span data-pv-i18n="howto"></span>
                    </div>

                    <!-- คำถามด่วน (สร้างจากชื่อคอลัมน์ที่มีอยู่จริง) -->
                    <div id="pvQuick" class="d-flex flex-wrap gap-2 mb-3"></div>

                    <div class="row g-3 mb-2">
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-slate-700 mb-1" data-pv-i18n="rowLabel"></label>
                            <select class="form-select form-select-sm bg-white shadow-sm rounded-3 py-2" id="pvRowCol" onchange="runPivot()">
                                <?php foreach ($allColumns as $ck => $cl): ?>
                                    <option value="<?= htmlspecialchars($ck) ?>"><?= htmlspecialchars($cl) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text" style="font-size:0.72rem;" data-pv-i18n="rowHint"></div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-slate-700 mb-1" data-pv-i18n="seriesLabel"></label>
                            <select class="form-select form-select-sm bg-white shadow-sm rounded-3 py-2" id="pvSeriesCol" onchange="runPivot()">
                                <option value="" data-pv-i18n="seriesNone"></option>
                                <?php foreach ($allColumns as $ck => $cl): ?>
                                    <option value="<?= htmlspecialchars($ck) ?>"><?= htmlspecialchars($cl) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text" style="font-size:0.72rem;" data-pv-i18n="seriesHint"></div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-slate-700 mb-1" data-pv-i18n="measureLabel"></label>
                            <div class="d-flex gap-1">
                                <select class="form-select form-select-sm bg-white shadow-sm rounded-3 py-2" id="pvMeasure" onchange="onPvMeasureChange()">
                                    <option value="count" data-pv-i18n="mCount"></option>
                                    <option value="rowpct" data-pv-i18n="mRowPct"></option>
                                    <option value="avg" data-pv-i18n="mAvg"></option>
                                    <option value="sum" data-pv-i18n="mSum"></option>
                                </select>
                                <select class="form-select form-select-sm bg-white shadow-sm rounded-3 py-2" id="pvMeasureCol" style="display:none;" onchange="runPivot()">
                                    <?php foreach ($allColumns as $ck => $cl): ?>
                                        <option value="<?= htmlspecialchars($ck) ?>"><?= htmlspecialchars($cl) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-text" style="font-size:0.72rem;" id="pvMeasureHint"></div>
                        </div>
                    </div>

                    <div class="form-check small mb-3">
                        <input class="form-check-input" type="checkbox" id="pvUseFilters" onchange="runPivot()" <?= ($activeFilterCount > 0 || $search !== '') ? 'checked' : '' ?>>
                        <label class="form-check-label text-slate-700" for="pvUseFilters">
                            <span data-pv-i18n="useFilters"></span>
                            <span class="text-muted" id="pvFilterInfo" data-filters="<?= (int)$activeFilterCount ?>" data-search="<?= $search !== '' ? '1' : '0' ?>" data-rows="<?= (int)$totalRecords ?>"></span>
                        </label>
                    </div>

                    <div id="pvLoading" class="text-muted small mb-2" style="display:none;"><span class="spinner-border spinner-border-sm me-1"></span><span data-pv-i18n="loading"></span></div>

                    <div id="pvResult" style="display:none;">
                        <div class="small fw-bold text-slate-700 mb-1"><i class="bi bi-chat-square-text me-1 text-primary"></i><span data-pv-i18n="summaryTitle"></span></div>
                        <div id="pvSummary" class="p-3 mb-3 bg-white rounded-3 border small text-slate-800"></div>

                        <div class="card border-0 bg-white shadow-sm rounded-4 mb-3">
                            <div class="table-responsive" style="max-height: 360px;">
                                <table class="table table-sm table-hover align-middle mb-0 small" id="pvTable"></table>
                            </div>
                            <div class="px-3 py-2 text-muted" style="font-size:0.75rem;"><i class="bi bi-hand-index me-1"></i><span data-pv-i18n="tableHint"></span></div>
                        </div>

                        <div class="card p-3 mb-2 border-0 bg-white shadow-sm rounded-4">
                            <div style="position: relative; height: 300px; width: 100%;">
                                <canvas id="pvChartCanvas"></canvas>
                            </div>
                        </div>
                        <div class="d-flex justify-content-end gap-2">
                            <button type="button" class="btn btn-outline-success btn-sm rounded-pill" onclick="exportPivotCsv()"><i class="bi bi-filetype-csv me-1"></i><span data-pv-i18n="exportCsv"></span></button>
                            <button type="button" class="btn btn-success btn-sm rounded-pill" onclick="exportPivotPng()"><i class="bi bi-download me-1"></i><span data-pv-i18n="exportPng"></span></button>
                        </div>
                    </div>
                </div><!-- /cmpPivotPane -->
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
function openCompareModal() {
    new bootstrap.Modal(document.getElementById('compareModal')).show();
    if (!pvInited) {
        pvInited = true;
        initPivot();
    }
}

// ==========================================
// Compare: สรุปอัตโนมัติ (Pivot) + ภาษาไทย/อังกฤษ
// ==========================================
let pvInited = false;
let pvChartInstance = null;
let pvTimer = null;
window.pvLast = null;
window.pvActiveCols = <?= json_encode(array_values($activeCols)) ?>;

const PV_I18N = {
    th: {
        title: 'สรุปและเปรียบเทียบข้อมูล',
        subtitle: 'นับจำนวนแยกตามกลุ่มให้อัตโนมัติ พร้อมเปอร์เซ็นต์และการเพิ่ม/ลด',
        howto: 'วิธีใช้: กดปุ่ม "คำถามด่วน" ด้านล่าง หรือเลือกเองในช่อง 1–3 แล้วผลลัพธ์จะแสดงทันที',
        quickTitle: 'คำถามด่วน:',
        rowLabel: '1. นับแยกตาม',
        rowHint: 'แต่ละค่าในคอลัมน์นี้จะกลายเป็น 1 แถว เช่น เลือก "ปีที่เข้า" จะได้จำนวนคนของแต่ละปี',
        seriesLabel: '2. แบ่งย่อยด้วย (ไม่บังคับ)',
        seriesNone: '— ไม่แบ่งย่อย —',
        seriesHint: 'แยกแต่ละแถวออกเป็นหลายคอลัมน์ เช่น เลือก "สถานะการชำระ" จะเห็นว่าแต่ละปีมีคนจ่ายแล้ว/ค้างจ่ายกี่คน',
        measureLabel: '3. แสดงตัวเลขเป็น',
        mCount: 'จำนวน (คน/รายการ)',
        mRowPct: 'เปอร์เซ็นต์ในแต่ละแถว',
        mAvg: 'ค่าเฉลี่ยของคอลัมน์…',
        mSum: 'ผลรวมของคอลัมน์…',
        hint_count: 'นับว่าแต่ละกลุ่มมีกี่รายการ',
        hint_rowpct: 'แต่ละแถวรวมกันได้ 100% ใช้ดูสัดส่วน เช่น ปีนี้ค้างจ่ายกี่ %',
        hint_avg: 'เลือกคอลัมน์ที่เป็นตัวเลข เช่น GPAX (ช่องว่างหรือไม่ใช่ตัวเลขจะถูกข้าม)',
        hint_sum: 'เลือกคอลัมน์ที่เป็นตัวเลข เช่น ยอดที่ชำระ (ช่องว่างหรือไม่ใช่ตัวเลขจะถูกข้าม)',
        useFilters: 'นับเฉพาะข้อมูลที่กรองไว้ในตารางหลัก',
        filterInfo: '(ตอนนี้กรองไว้ {f} เงื่อนไข{s} · เหลือ {n} รายการ)',
        filterSearch: ' และมีคำค้นหา',
        loading: 'กำลังนับ...',
        summaryTitle: 'สรุปผล',
        tableHint: 'คลิกตัวเลขสีน้ำเงิน เพื่อเปิดรายชื่อของกลุ่มนั้นในตารางหลัก',
        exportCsv: 'ดาวน์โหลดตาราง (CSV)',
        exportPng: 'ดาวน์โหลดกราฟ (PNG)',
        thTotal: 'รวม', thTotalAvg: 'ค่าเฉลี่ยรวม', thTotalCount: 'จำนวนรวม',
        thShare: '% ของทั้งหมด',
        thChange: 'เพิ่ม/ลด จากแถวก่อน',
        footTotal: 'รวมทั้งหมด',
        empty: '(ว่าง)',
        other: 'อื่นๆ ({n} ค่า)',
        noData: 'ไม่พบข้อมูลตามเงื่อนไขที่เลือก',
        s_total: 'มีข้อมูลทั้งหมด <b>{n}</b> รายการ แบ่งตาม "{col}" ได้ <b>{g}</b> กลุ่ม',
        s_top: 'มากที่สุดคือ <b>{top}</b> มี {tn} รายการ ({tp}% ของทั้งหมด)',
        s_low: 'น้อยที่สุดคือ <b>{low}</b> มี {ln} รายการ',
        s_up: '<b>{last}</b> มากกว่า {prev} อยู่ <span class="text-success fw-bold">{d} รายการ</span> (เพิ่มขึ้น {p}%)',
        s_down: '<b>{last}</b> น้อยกว่า {prev} อยู่ <span class="text-danger fw-bold">{d} รายการ</span> (ลดลง {p}%)',
        s_same: '<b>{last}</b> มีจำนวนเท่ากับ {prev}',
        s_best: 'ช่วงที่เพิ่มขึ้นมากที่สุด: จาก {prev} ไป <b>{label}</b> (+{d} รายการ)',
        s_series: 'เมื่อแบ่งตาม "{col}": {list}',
        s_avg: 'ค่าเฉลี่ยของ "{col}" ทั้งหมด = <b>{v}</b>',
        s_sum: 'ผลรวมของ "{col}" ทั้งหมด = <b>{v}</b>',
        s_skipped: '({n} รายการว่างหรือไม่ใช่ตัวเลข จึงไม่นำมาคิด)',
        drillTitle: 'เปิดรายชื่อ',
        chartCount: 'จำนวน',
        q_newPerYear: 'นักศึกษาใหม่แต่ละปี',
        q_payPerYear: 'การชำระเงินแต่ละปี',
        q_unpaid: 'ดูรายชื่อคนที่ยังไม่จ่าย / จ่ายไม่ครบ',
        q_payByFac: 'สัดส่วนการชำระเงินแยกตามคณะ',
        q_statusPerYear: 'สถานะนักศึกษาแต่ละรุ่น',
        q_byNat: 'แยกตามสัญชาติ',
        q_facLevel: 'คณะ × ระดับ',
        q_gpaByFac: 'GPAX เฉลี่ยแต่ละคณะ',
        errFetch: 'สรุปข้อมูลไม่สำเร็จ',
        errConn: 'เชื่อมต่อเซิร์ฟเวอร์ไม่สำเร็จ: ',
        fileTable: 'สรุป', fileChart: 'กราฟ'
    },
    en: {
        title: 'Summary & Comparison',
        subtitle: 'Counts records by group automatically, with percentages and changes',
        howto: 'How to use: click a "Quick question" below, or choose options 1–3 yourself. Results update instantly.',
        quickTitle: 'Quick questions:',
        rowLabel: '1. Count by',
        rowHint: 'Each value in this column becomes one row, e.g. pick the intake year column to count people per year',
        seriesLabel: '2. Break down by (optional)',
        seriesNone: '— No breakdown —',
        seriesHint: 'Splits each row into several columns, e.g. pick the payment status column to see paid / unpaid per year',
        measureLabel: '3. Show numbers as',
        mCount: 'Count (people/records)',
        mRowPct: 'Percent within each row',
        mAvg: 'Average of column…',
        mSum: 'Sum of column…',
        hint_count: 'How many records are in each group',
        hint_rowpct: 'Each row adds up to 100% — shows the share, e.g. what % of a year is unpaid',
        hint_avg: 'Pick a numeric column such as GPAX (blank or non-numeric cells are skipped)',
        hint_sum: 'Pick a numeric column such as amount paid (blank or non-numeric cells are skipped)',
        useFilters: 'Only count rows currently filtered in the main table',
        filterInfo: '(now: {f} filter(s){s} · {n} rows)',
        filterSearch: ' plus a search',
        loading: 'Counting...',
        summaryTitle: 'Summary',
        tableHint: 'Click a blue number to open that group\'s list in the main table',
        exportCsv: 'Download table (CSV)',
        exportPng: 'Download chart (PNG)',
        thTotal: 'Total', thTotalAvg: 'Overall average', thTotalCount: 'Total count',
        thShare: '% of all',
        thChange: 'Change from previous row',
        footTotal: 'Grand total',
        empty: '(blank)',
        other: 'Others ({n} values)',
        noData: 'No data matches the selected options.',
        s_total: 'There are <b>{n}</b> records in total, split into <b>{g}</b> group(s) by "{col}".',
        s_top: 'The largest group is <b>{top}</b> with {tn} records ({tp}% of all).',
        s_low: 'The smallest is <b>{low}</b> with {ln} records.',
        s_up: '<b>{last}</b> has <span class="text-success fw-bold">{d} more</span> than {prev} (up {p}%).',
        s_down: '<b>{last}</b> has <span class="text-danger fw-bold">{d} fewer</span> than {prev} (down {p}%).',
        s_same: '<b>{last}</b> has the same number as {prev}.',
        s_best: 'Biggest increase: from {prev} to <b>{label}</b> (+{d}).',
        s_series: 'By "{col}": {list}',
        s_avg: 'Overall average of "{col}" = <b>{v}</b>',
        s_sum: 'Overall sum of "{col}" = <b>{v}</b>',
        s_skipped: '({n} records were blank or non-numeric and were skipped)',
        drillTitle: 'Open list',
        chartCount: 'Count',
        q_newPerYear: 'New students per year',
        q_payPerYear: 'Payments per year',
        q_unpaid: 'List unpaid / partly paid',
        q_payByFac: 'Payment share by faculty',
        q_statusPerYear: 'Student status per intake year',
        q_byNat: 'By nationality',
        q_facLevel: 'Faculty × level',
        q_gpaByFac: 'Average GPAX per faculty',
        errFetch: 'Could not summarize the data',
        errConn: 'Could not reach the server: ',
        fileTable: 'summary', fileChart: 'chart'
    }
};
let pvLang = (localStorage.getItem('pvLang') === 'en') ? 'en' : 'th';

// แปลข้อความ + แทนค่า {ชื่อ}
function pvT(key, vars) {
    let s = (PV_I18N[pvLang] && PV_I18N[pvLang][key]) || PV_I18N.th[key] || key;
    if (vars) Object.keys(vars).forEach(k => { s = s.split('{' + k + '}').join(vars[k]); });
    return s;
}

function pvSetLang(lang) {
    pvLang = lang === 'en' ? 'en' : 'th';
    localStorage.setItem('pvLang', pvLang);
    pvApplyLang();
    renderPvQuick();
    if (window.pvLast) renderPivot();
}

function pvApplyLang() {
    document.querySelectorAll('#compareModal [data-pv-i18n]').forEach(el => { el.textContent = pvT(el.getAttribute('data-pv-i18n')); });
    document.getElementById('pvLangTh').className = 'btn ' + (pvLang === 'th' ? 'btn-secondary' : 'btn-outline-secondary');
    document.getElementById('pvLangEn').className = 'btn ' + (pvLang === 'en' ? 'btn-secondary' : 'btn-outline-secondary');
    const fi = document.getElementById('pvFilterInfo');
    fi.textContent = pvT('filterInfo', {
        f: fi.dataset.filters,
        s: fi.dataset.search === '1' ? pvT('filterSearch') : '',
        n: Number(fi.dataset.rows).toLocaleString()
    });
    document.getElementById('pvMeasureHint').textContent = pvT('hint_' + document.getElementById('pvMeasure').value);
}

// ชื่อกลุ่มที่แสดง (แปล "ค่าว่าง" และ "อื่นๆ")
function pvLabel(item) {
    if (item.kind === 'empty') return pvT('empty');
    if (item.kind === 'other') return pvT('other', { n: item.n });
    return item.label;
}

// หาคอลัมน์จากชื่อหัวข้อ (ใช้สร้างปุ่มคำถามด่วน)
function pvFindCol(regex, exclude) {
    const map = window.allColumnsMap || {};
    return Object.keys(map).find(k => regex.test(map[k]) && !(exclude && exclude.test(map[k]))) || '';
}

function pvColumnsGuess() {
    return {
        year: pvFindCol(/ปีที่เข้า|ปีการศึกษา|ปีเข้า|รุ่น|year/i),
        pay: pvFindCol(/สถานะ.*(ชำระ|จ่าย)|(ชำระ|จ่าย).*สถานะ|payment/i) || pvFindCol(/การชำระ|การจ่าย/i, /วันที่|ยอด|จำนวน/),
        nat: pvFindCol(/สัญชาติ|nationality|ประเทศ/i),
        fac: pvFindCol(/^คณะ|faculty/i),
        level: pvFindCol(/^ระดับ|level|degree/i),
        status: pvFindCol(/^สถานะ$|^status$/i),
        gpa: pvFindCol(/gpa|เกรดเฉลี่ย/i)
    };
}

function initPivot() {
    const g = pvColumnsGuess();
    const quick = [];
    if (g.year) quick.push({ icon: 'bi-people-fill', key: 'q_newPerYear', row: g.year });
    if (g.year && g.pay) quick.push({ icon: 'bi-cash-coin', key: 'q_payPerYear', row: g.year, series: g.pay });
    if (g.pay) quick.push({ icon: 'bi-exclamation-triangle-fill', key: 'q_unpaid', drill: { [g.pay]: 'ค้าง OR ยังไม่ OR ไม่ได้ชำระ OR บางส่วน' }, cls: 'btn-outline-danger' });
    if (g.pay && g.fac) quick.push({ icon: 'bi-building', key: 'q_payByFac', row: g.fac, series: g.pay, measure: 'rowpct' });
    if (g.year && g.status) quick.push({ icon: 'bi-mortarboard-fill', key: 'q_statusPerYear', row: g.year, series: g.status });
    if (g.nat) quick.push({ icon: 'bi-globe2', key: 'q_byNat', row: g.nat, series: g.year || '' });
    if (g.fac && g.level) quick.push({ icon: 'bi-diagram-3', key: 'q_facLevel', row: g.fac, series: g.level });
    if (g.fac && g.gpa) quick.push({ icon: 'bi-graph-up', key: 'q_gpaByFac', row: g.fac, measure: 'avg', measureCol: g.gpa });
    window.pvQuickList = quick;

    pvApplyLang();
    renderPvQuick();

    // ค่าเริ่มต้น: นับแยกตามปี (ถ้ามี) — เห็นผลทันทีโดยไม่ต้องตั้งค่า
    if (g.year) document.getElementById('pvRowCol').value = g.year;
    if (g.gpa) document.getElementById('pvMeasureCol').value = g.gpa;
    runPivot();
}

function renderPvQuick() {
    const quick = window.pvQuickList || [];
    document.getElementById('pvQuick').innerHTML = quick.length
        ? `<span class="small fw-bold text-slate-700 align-self-center me-1"><i class="bi bi-lightning-charge-fill text-warning"></i> ${escapeHtml(pvT('quickTitle'))}</span>` +
          quick.map((q, i) => `<button type="button" class="btn btn-sm ${q.cls || 'btn-outline-primary'} rounded-pill" onclick="applyPvQuick(${i})"><i class="bi ${q.icon} me-1"></i>${escapeHtml(pvT(q.key))}</button>`).join('')
        : '';
}

function applyPvQuick(i) {
    const q = window.pvQuickList[i];
    if (q.drill) {
        window.location.href = pvDrillUrl(q.drill);
        return;
    }
    document.getElementById('pvRowCol').value = q.row;
    document.getElementById('pvSeriesCol').value = q.series || '';
    document.getElementById('pvMeasure').value = q.measure || 'count';
    if (q.measureCol) document.getElementById('pvMeasureCol').value = q.measureCol;
    onPvMeasureChange();
}

function onPvMeasureChange() {
    const m = document.getElementById('pvMeasure').value;
    document.getElementById('pvMeasureCol').style.display = (m === 'avg' || m === 'sum') ? '' : 'none';
    document.getElementById('pvMeasureHint').textContent = pvT('hint_' + m);
    runPivot();
}

function runPivot() {
    clearTimeout(pvTimer);
    pvTimer = setTimeout(doRunPivot, 80);
}

function doRunPivot() {
    const m = document.getElementById('pvMeasure').value;
    const fd = new FormData();
    fd.append('action', 'pivot');
    fd.append('row_col', document.getElementById('pvRowCol').value);
    fd.append('series_col', document.getElementById('pvSeriesCol').value);
    if (m === 'avg' || m === 'sum') fd.append('measure_col', document.getElementById('pvMeasureCol').value);
    fd.append('use_filters', document.getElementById('pvUseFilters').checked ? '1' : '0');
    fd.append('qs', window.location.search.replace(/^\?/, ''));

    document.getElementById('pvLoading').style.display = '';
    fetch('compare_action.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            document.getElementById('pvLoading').style.display = 'none';
            if (!res.success) { alert(res.error || pvT('errFetch')); return; }
            window.pvLast = res;
            renderPivot();
        })
        .catch(err => {
            document.getElementById('pvLoading').style.display = 'none';
            alert(pvT('errConn') + (err.message || err));
        });
}

function pvFmt(n, digits) {
    if (n === null || n === undefined || isNaN(n)) return '-';
    return Number(n).toLocaleString(pvLang === 'en' ? 'en-US' : 'th-TH', { maximumFractionDigits: digits === undefined ? 2 : digits });
}

// cell = [จำนวน, ผลรวมตัวเลข, จำนวนช่องที่เป็นตัวเลข]
function pvValue(cell, rowTotal, measure) {
    if (measure === 'rowpct') return rowTotal[0] ? cell[0] / rowTotal[0] * 100 : 0;
    if (measure === 'avg') return cell[2] ? cell[1] / cell[2] : null;
    if (measure === 'sum') return cell[1];
    return cell[0];
}
function pvTotalValue(cell, measure) {
    if (measure === 'avg') return cell[2] ? cell[1] / cell[2] : null;
    if (measure === 'sum') return cell[1];
    return cell[0];
}

function pvSelText(id) {
    const el = document.getElementById(id);
    return el.value ? el.options[el.selectedIndex].text : '';
}

function renderPivot() {
    const res = window.pvLast;
    const measure = document.getElementById('pvMeasure').value;
    const rowName = pvSelText('pvRowCol');
    const hasSeries = !!document.getElementById('pvSeriesCol').value && res.series.length > 0;
    const unit = measure === 'rowpct' ? '%' : '';
    const totalHead = measure === 'avg' ? pvT('thTotalAvg') : (measure === 'rowpct' ? pvT('thTotalCount') : pvT('thTotal'));
    const totalMeasure = measure === 'rowpct' ? 'count' : measure;
    const grandTotal = res.grand.total[0];

    document.getElementById('pvResult').style.display = '';
    if (!res.rows.length) {
        document.getElementById('pvSummary').innerHTML = escapeHtml(pvT('noData'));
        document.getElementById('pvTable').innerHTML = '';
        if (pvChartInstance) { pvChartInstance.destroy(); pvChartInstance = null; }
        return;
    }

    // ---------- ตาราง ----------
    let head = `<thead class="table-light" style="position:sticky; top:0; z-index:1;"><tr><th>${escapeHtml(rowName)}</th>`;
    if (hasSeries) head += res.series.map(s => `<th class="text-end">${escapeHtml(pvLabel(s))}</th>`).join('');
    head += `<th class="text-end">${escapeHtml(totalHead)}</th>`;
    if (!hasSeries && measure === 'count') head += `<th class="text-end">${escapeHtml(pvT('thShare'))}</th>`;
    if (res.ordered) head += `<th class="text-end">${escapeHtml(pvT('thChange'))}</th>`;
    head += '</tr></thead>';

    const drillAttr = (i, j) => `style="cursor:pointer;" onclick="pvDrill(${i}, ${j})" title="${escapeHtml(pvT('drillTitle'))}"`;
    let prev = null;
    const body = res.rows.map((r, i) => {
        let tr = `<tr><td class="fw-semibold">${escapeHtml(pvLabel(r))}</td>`;
        if (hasSeries) {
            tr += r.cells.map((c, j) => {
                const v = pvValue(c, r.total, measure);
                const can = r.value !== null && res.series[j].value !== null && c[0] > 0;
                return `<td class="text-end${can ? ' text-primary' : ''}" ${can ? drillAttr(i, j) : ''}>${pvFmt(v, measure === 'rowpct' ? 1 : 2)}${v !== null ? unit : ''}</td>`;
            }).join('');
        }
        const tv = pvTotalValue(r.total, totalMeasure);
        const canRow = r.value !== null;
        tr += `<td class="text-end fw-bold${canRow ? ' text-primary' : ''}" ${canRow ? drillAttr(i, -1) : ''}>${pvFmt(tv)}</td>`;
        if (!hasSeries && measure === 'count') tr += `<td class="text-end text-muted">${pvFmt(grandTotal ? r.total[0] / grandTotal * 100 : 0, 1)}%</td>`;
        if (res.ordered) {
            if (prev === null || r.value === null || tv === null) tr += '<td class="text-end text-muted">-</td>';
            else {
                const d = tv - prev;
                const pct = prev ? d / prev * 100 : null;
                const color = d > 0 ? 'text-success' : (d < 0 ? 'text-danger' : 'text-muted');
                const arrow = d > 0 ? 'bi-arrow-up-short' : (d < 0 ? 'bi-arrow-down-short' : 'bi-dash');
                tr += `<td class="text-end ${color}"><i class="bi ${arrow}"></i>${d > 0 ? '+' : ''}${pvFmt(d)}${pct !== null ? ` (${d > 0 ? '+' : ''}${pvFmt(pct, 1)}%)` : ''}</td>`;
            }
            if (r.value !== null) prev = tv;
        }
        return tr + '</tr>';
    }).join('');

    const g = res.grand;
    let foot = `<tfoot class="table-light fw-bold"><tr><td>${escapeHtml(pvT('footTotal'))}</td>`;
    if (hasSeries) foot += g.cells.map(c => `<td class="text-end">${pvFmt(pvValue(c, g.total, measure), measure === 'rowpct' ? 1 : 2)}${unit}</td>`).join('');
    foot += `<td class="text-end">${pvFmt(pvTotalValue(g.total, totalMeasure))}</td>`;
    if (!hasSeries && measure === 'count') foot += '<td class="text-end">100%</td>';
    if (res.ordered) foot += '<td></td>';
    foot += '</tr></tfoot>';
    document.getElementById('pvTable').innerHTML = head + '<tbody>' + body + '</tbody>' + foot;

    // ---------- สรุปเป็นประโยคสั้นๆ ทีละข้อ ----------
    const realRows = res.rows.filter(r => r.value !== null);
    const e = s => escapeHtml(String(s));
    const lines = [pvT('s_total', { n: pvFmt(grandTotal, 0), col: e(rowName), g: realRows.length })];
    if (realRows.length) {
        const byCount = [...realRows].sort((a, b) => b.total[0] - a.total[0]);
        const top = byCount[0], low = byCount[byCount.length - 1];
        lines.push(pvT('s_top', { top: e(top.label), tn: pvFmt(top.total[0], 0), tp: pvFmt(top.total[0] / grandTotal * 100, 1) }) +
            (byCount.length > 1 ? ' · ' + pvT('s_low', { low: e(low.label), ln: pvFmt(low.total[0], 0) }) : ''));
        if (res.ordered && realRows.length > 1) {
            const last = realRows[realRows.length - 1], before = realRows[realRows.length - 2];
            const d = last.total[0] - before.total[0];
            const p = before.total[0] ? pvFmt(Math.abs(d) / before.total[0] * 100, 1) : '-';
            const v = { last: e(last.label), prev: e(before.label), d: pvFmt(Math.abs(d), 0), p };
            lines.push(pvT(d > 0 ? 's_up' : (d < 0 ? 's_down' : 's_same'), v));
            let best = null;
            for (let k = 1; k < realRows.length; k++) {
                const dd = realRows[k].total[0] - realRows[k - 1].total[0];
                if (best === null || dd > best.d) best = { d: dd, label: realRows[k].label, prev: realRows[k - 1].label };
            }
            if (best && best.d > 0 && realRows.length > 2) lines.push(pvT('s_best', { prev: e(best.prev), label: e(best.label), d: pvFmt(best.d, 0) }));
        }
    }
    if (hasSeries) {
        lines.push(pvT('s_series', {
            col: e(pvSelText('pvSeriesCol')),
            list: res.series.map((s, j) => `${e(pvLabel(s))} <b>${pvFmt(g.cells[j][0], 0)}</b> (${pvFmt(grandTotal ? g.cells[j][0] / grandTotal * 100 : 0, 1)}%)`).join(' · ')
        }));
    }
    if (measure === 'avg' || measure === 'sum') {
        lines.push(pvT(measure === 'avg' ? 's_avg' : 's_sum', { col: e(pvSelText('pvMeasureCol')), v: pvFmt(pvTotalValue(g.total, measure)) }) +
            (g.total[2] < g.total[0] ? ' <span class="text-muted">' + pvT('s_skipped', { n: pvFmt(g.total[0] - g.total[2], 0) }) + '</span>' : ''));
    }
    document.getElementById('pvSummary').innerHTML = '<ul class="mb-0 ps-3">' + lines.map(l => `<li class="mb-1">${l}</li>`).join('') + '</ul>';

    // ---------- กราฟ ----------
    const palette = ['#2563eb', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6', '#06b6d4', '#ec4899', '#f97316', '#64748b', '#14b8a6'];
    const datasets = hasSeries
        ? res.series.map((s, j) => ({
            label: pvLabel(s),
            data: res.rows.map(r => pvValue(r.cells[j], r.total, measure)),
            backgroundColor: palette[j % palette.length] + 'dd', borderColor: palette[j % palette.length], borderWidth: 1.5, borderRadius: 4
        }))
        : [{
            label: (measure === 'count' || measure === 'rowpct') ? pvT('chartCount') : pvSelText('pvMeasureCol'),
            data: res.rows.map(r => pvTotalValue(r.total, measure === 'rowpct' ? 'count' : measure)),
            backgroundColor: res.rows.map((_, i) => palette[i % palette.length] + 'dd'),
            borderColor: res.rows.map((_, i) => palette[i % palette.length]), borderWidth: 1.5, borderRadius: 6, barPercentage: 0.6
        }];
    const chartUnit = (hasSeries && measure === 'rowpct') ? '%' : '';
    const stacked = hasSeries && measure !== 'avg';
    if (pvChartInstance) pvChartInstance.destroy();
    Chart.defaults.font.family = "'Plus Jakarta Sans', 'Sarabun', 'Inter', sans-serif";
    pvChartInstance = new Chart(document.getElementById('pvChartCanvas'), {
        type: 'bar',
        data: { labels: res.rows.map(r => pvLabel(r)), datasets },
        options: {
            responsive: true, maintainAspectRatio: false,
            plugins: {
                legend: { display: hasSeries, position: 'top' },
                tooltip: { callbacks: { label: c => `${c.dataset.label}: ${pvFmt(c.parsed.y, 2)}${chartUnit}` } }
            },
            scales: {
                x: { stacked, title: { display: true, text: rowName } },
                y: { stacked, beginAtZero: true, max: (measure === 'rowpct' && stacked) ? 100 : undefined }
            }
        }
    });
}

// ลิงก์ไปตารางหลักพร้อมตัวกรอง: คงคอลัมน์ที่แสดงอยู่ และเพิ่มคอลัมน์ที่ถูกกรองให้มองเห็นด้วยเสมอ
function pvDrillUrl(extraFilters) {
    const keep = document.getElementById('pvUseFilters').checked;
    const params = keep ? new URLSearchParams(window.location.search) : new URLSearchParams();
    [...params.keys()].forEach(k => {
        if (k === 'default_loaded' || k === 'page' || /^cols\[\d*\]$/.test(k)) params.delete(k);
    });
    const cols = [...(window.pvActiveCols || [])];
    Object.keys(extraFilters).forEach(k => {
        params.set(`f[${k}]`, extraFilters[k]);
        if (!cols.includes(k)) cols.push(k);
    });
    cols.forEach(c => params.append('cols[]', c));
    return 'index.php?' + params.toString();
}

function pvDrill(i, j) {
    const res = window.pvLast;
    const r = res.rows[i];
    if (!r || r.value === null) return;
    const f = { [document.getElementById('pvRowCol').value]: r.value };
    if (j >= 0) {
        const s = res.series[j];
        if (!s || s.value === null) return;
        f[document.getElementById('pvSeriesCol').value] = s.value;
    }
    window.location.href = pvDrillUrl(f);
}

function pvFileName(prefixKey) {
    return pvT(prefixKey) + '_' + pvSelText('pvRowCol').replace(/[^a-zA-Z0-9ก-๙_-]/g, '_');
}

function exportPivotCsv() {
    const rows = [...document.querySelectorAll('#pvTable tr')].map(tr =>
        [...tr.children].map(td => '"' + td.innerText.trim().replace(/"/g, '""') + '"').join(','));
    const blob = new Blob(['﻿' + rows.join('\r\n')], { type: 'text/csv;charset=utf-8' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = pvFileName('fileTable') + '.csv';
    a.click();
    URL.revokeObjectURL(a.href);
}

function exportPivotPng() {
    if (!pvChartInstance) return;
    const a = document.createElement('a');
    a.href = document.getElementById('pvChartCanvas').toDataURL('image/png');
    a.download = pvFileName('fileChart') + '.png';
    a.click();
}

window.allColumnsMap = <?= json_encode($allColumns, JSON_UNESCAPED_UNICODE) ?> || {};
const tokenData = {};
let acTimer = null;
let currentAcIndex = -1;

function initTokens() {
    <?php foreach ($activeCols as $key): ?>
        tokenData['<?= $key ?>'] = parseTokensFromRaw('<?= addslashes($filters[$key] ?? '') ?>');
        renderTokens('<?= $key ?>');
    <?php endforeach; ?>
}

function parseTokensFromRaw(rawStr) {
    if (!rawStr || rawStr.trim() === '') return [];
    const tokens = [];
    
    // แยกตามตัวดำเนินการ OR ก่อน (ไม่คำนึงถึงพิมพ์เล็ก/ใหญ่)
    const orParts = rawStr.split(/\s+OR\s+/i);
    
    orParts.forEach((orPart, orIdx) => {
        if (orIdx > 0) {
            tokens.push({ type: 'OR', text: 'OR' });
        }
        
        // แยกตามตัวดำเนินการ AND
        const andParts = orPart.split(/\s+AND\s+/i);
        andParts.forEach((andPart, andIdx) => {
            if (andIdx > 0) {
                tokens.push({ type: 'AND', text: 'AND' });
            }
            
            let part = andPart.trim();
            if (!part) return;

            // ตรวจสอบ NOT / ! นำหน้า
            if (/^(NOT\s+|!\s*)/i.test(part)) {
                tokens.push({ type: 'NOT', text: 'NOT' });
                part = part.replace(/^(NOT\s+|!\s*)/i, '').trim();
            }

            // ตรวจสอบ START / ^ นำหน้า
            if (/^(START\s+|\^\s*)/i.test(part)) {
                tokens.push({ type: 'START', text: 'START' });
                part = part.replace(/^(START\s+|\^\s*)/i, '').trim();
            }

            // ตรวจสอบอีกรอบกรณีมีทั้ง NOT และ START
            if (/^(NOT\s+|!\s*)/i.test(part)) {
                tokens.push({ type: 'NOT', text: 'NOT' });
                part = part.replace(/^(NOT\s+|!\s*)/i, '').trim();
            }

            if (part !== '') {
                const u = part.toUpperCase();
                if (u === 'NOT' || u === '!NOT') {
                    tokens.push({ type: 'NOT', text: 'NOT' });
                } else if (u === 'START' || u === '^') {
                    tokens.push({ type: 'START', text: 'START' });
                } else if (u === 'OR' || u === '||') {
                    tokens.push({ type: 'OR', text: 'OR' });
                } else if (u === 'AND' || u === '&&') {
                    tokens.push({ type: 'AND', text: 'AND' });
                } else {
                    tokens.push({ type: 'WORD', text: part });
                }
            }
        });
    });
    
    return tokens;
}

function renderTokens(key) {
    const box = document.getElementById('box_' + key);
    const inp = document.getElementById('tag_inp_' + key);
    if (!box || !inp) return;

    box.querySelectorAll('.token-item').forEach(el => el.remove());

    const tokens = tokenData[key] || [];
    tokens.forEach((t, idx) => {
        const badge = document.createElement('span');
        badge.className = 'token-item ';
        if (t.type === 'NOT') {
            badge.className += 'token-badge-not';
            badge.innerHTML = 'NOT <span class="token-remove-btn" onclick="removeToken(\'' + key + '\', ' + idx + ')">&times;</span>';
        } else if (t.type === 'START') {
            badge.className += 'token-badge-start';
            badge.innerHTML = 'START <span class="token-remove-btn" onclick="removeToken(\'' + key + '\', ' + idx + ')">&times;</span>';
        } else if (t.type === 'OR') {
            badge.className += 'token-badge-or';
            badge.innerHTML = 'OR <span class="token-remove-btn" onclick="removeToken(\'' + key + '\', ' + idx + ')">&times;</span>';
        } else if (t.type === 'AND') {
            badge.className += 'token-badge-and';
            badge.innerHTML = 'AND <span class="token-remove-btn" onclick="removeToken(\'' + key + '\', ' + idx + ')">&times;</span>';
        } else {
            badge.className += 'token-badge-word';
            badge.innerHTML = escapeHtml(t.text) + ' <span class="token-remove-btn" onclick="removeToken(\'' + key + '\', ' + idx + ')">&times;</span>';
        }
        box.insertBefore(badge, inp);
    });

    updateRawInput(key);
}

function updateRawInput(key) {
    const tokens = tokenData[key] || [];
    const parts = [];
    tokens.forEach(t => {
        parts.push(t.text);
    });
    document.getElementById('raw_' + key).value = parts.join(' ').trim();
}

// ระบบค้นหา Autocomplete แบบ Real-time
function handleTagInput(key) {
    const inp = document.getElementById('tag_inp_' + key);
    const val = inp.value.trim();
    const dropdown = document.getElementById('ac_drop_' + key);

    if (acTimer) clearTimeout(acTimer);

    if (val === '' || ['NOT', 'START', 'OR', 'AND'].includes(val.toUpperCase())) {
        dropdown.style.display = 'none';
        return;
    }

    acTimer = setTimeout(() => {
        fetch('autocomplete.php?col=' + encodeURIComponent(key) + '&q=' + encodeURIComponent(val))
            .then(res => res.json())
            .then(data => {
                if (data && data.length > 0) {
                    dropdown.innerHTML = '';
                    currentAcIndex = -1;
                    data.forEach(item => {
                        const div = document.createElement('div');
                        div.className = 'autocomplete-item';
                        div.textContent = item;
                        div.onmousedown = function(e) {
                            e.preventDefault(); // ป้องกัน blur
                            addToken(key, item);
                            inp.value = '';
                            dropdown.style.display = 'none';
                        };
                        dropdown.appendChild(div);
                    });
                    dropdown.style.display = 'block';
                } else {
                    dropdown.style.display = 'none';
                }
            })
            .catch(() => {
                dropdown.style.display = 'none';
            });
    }, 150);
}

function handleTagKeyDown(e, key) {
    const inp = document.getElementById('tag_inp_' + key);
    const val = inp.value.trim();
    const dropdown = document.getElementById('ac_drop_' + key);
    const items = dropdown ? dropdown.querySelectorAll('.autocomplete-item') : [];

    // เลื่อนลูกศรขึ้น-ลงเลือกใน Autocomplete Dropdown
    if (dropdown && dropdown.style.display === 'block' && items.length > 0) {
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            currentAcIndex = (currentAcIndex + 1) % items.length;
            highlightAcItem(items);
            return;
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            currentAcIndex = (currentAcIndex - 1 + items.length) % items.length;
            highlightAcItem(items);
            return;
        } else if (e.key === 'Enter' && currentAcIndex >= 0 && items[currentAcIndex]) {
            e.preventDefault();
            addToken(key, items[currentAcIndex].textContent);
            inp.value = '';
            dropdown.style.display = 'none';
            return;
        }
    }

    if (e.key === 'Enter' || (e.key === ' ' && ['NOT', 'START', 'OR', 'AND'].includes(val.toUpperCase()))) {
        e.preventDefault();
        if (dropdown) dropdown.style.display = 'none';
        if (val !== '') {
            addToken(key, val);
            inp.value = '';
        } else if (e.key === 'Enter') {
            document.getElementById('mainFilterForm').submit();
        }
    } else if (e.key === 'Backspace' && inp.value === '') {
        if (tokenData[key] && tokenData[key].length > 0) {
            tokenData[key].pop();
            renderTokens(key);
        }
    } else if (e.key === 'Escape') {
        if (dropdown) dropdown.style.display = 'none';
    }
}

function highlightAcItem(items) {
    items.forEach((it, idx) => {
        if (idx === currentAcIndex) {
            it.classList.add('active');
            it.scrollIntoView({ block: 'nearest' });
        } else {
            it.classList.remove('active');
        }
    });
}

function handleTagBlur(key) {
    const dropdown = document.getElementById('ac_drop_' + key);
    if (dropdown) {
        setTimeout(() => { dropdown.style.display = 'none'; }, 200);
    }
    const inp = document.getElementById('tag_inp_' + key);
    const val = inp.value.trim();
    if (val !== '') {
        addToken(key, val);
        inp.value = '';
    }
}

function addToken(key, text) {
    if (!tokenData[key]) tokenData[key] = [];
    let str = text.trim();
    if (!str) return;

    let upper = str.toUpperCase();
    let hasNot = false;
    let hasStart = false;

    if (upper.startsWith('NOT ') || upper.startsWith('!')) {
        hasNot = true;
        str = str.replace(/^(NOT\s+|!\s*)/i, '').trim();
        upper = str.toUpperCase();
    }
    if (upper.startsWith('START ') || upper.startsWith('^')) {
        hasStart = true;
        str = str.replace(/^(START\s+|\^\s*)/i, '').trim();
        upper = str.toUpperCase();
    }
    if (upper.startsWith('NOT ') || upper.startsWith('!')) {
        hasNot = true;
        str = str.replace(/^(NOT\s+|!\s*)/i, '').trim();
        upper = str.toUpperCase();
    }

    if (hasNot) tokenData[key].push({ type: 'NOT', text: 'NOT' });
    if (hasStart) tokenData[key].push({ type: 'START', text: 'START' });

    if (str !== '') {
        const u = str.toUpperCase();
        if (u === 'NOT' || u === '!NOT') {
            tokenData[key].push({ type: 'NOT', text: 'NOT' });
        } else if (u === 'START' || u === '^') {
            tokenData[key].push({ type: 'START', text: 'START' });
        } else if (u === 'OR' || u === '||') {
            tokenData[key].push({ type: 'OR', text: 'OR' });
        } else if (u === 'AND' || u === '&&') {
            tokenData[key].push({ type: 'AND', text: 'AND' });
        } else {
            const lastToken = tokenData[key][tokenData[key].length - 1];
            if (lastToken && lastToken.type === 'WORD') {
                tokenData[key].push({ type: 'OR', text: 'OR' });
            }
            tokenData[key].push({ type: 'WORD', text: str });
        }
    }
    renderTokens(key);
}

function removeToken(key, index) {
    if (tokenData[key]) {
        tokenData[key].splice(index, 1);
        renderTokens(key);
    }
}

function focusTagInput(key) {
    const inp = document.getElementById('tag_inp_' + key);
    if (inp) inp.focus();
}

function escapeHtml(text) {
    const map = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' };
    return text.replace(/[&<>"']/g, m => map[m]);
}

function selectAll(check) {
    document.querySelectorAll('.col-cb').forEach(cb => cb.checked = check);
}

function filterColumnList() {
    const query = document.getElementById('searchColInput').value.toLowerCase();
    document.querySelectorAll('.col-item-check').forEach(item => {
        const text = item.getAttribute('data-label') || '';
        item.style.display = text.includes(query) ? 'flex' : 'none';
    });
}

function submitImport(mode) {
    const fileInput = document.getElementById('excelFileInput');
    if (!fileInput.files || fileInput.files.length === 0) {
        alert('Please select a file first.');
        return;
    }

    const file = fileInput.files[0];
    const uploadModalEl = document.getElementById('uploadModal');
    const uploadModal = bootstrap.Modal.getInstance(uploadModalEl);
    if (uploadModal) uploadModal.hide();

    // แสดง Modal Progress Bar
    const progressModalEl = document.getElementById('importProgressModal');
    const progressModal = new bootstrap.Modal(progressModalEl);
    const pBar = document.getElementById('importProgressBar');
    const pBadge = document.getElementById('importPercentBadge');
    const pStatus = document.getElementById('importStatusText');
    const pFileName = document.getElementById('importFileName');
    const pModeLabel = document.getElementById('importModeLabel');

    pBar.style.width = '0%';
    pBadge.innerText = '0%';
    pStatus.innerText = 'Uploading file to server...';
    pFileName.innerText = 'File: ' + file.name;
    pModeLabel.innerText = 'Mode: ' + (mode === 'overwrite' ? 'Overwrite' : 'Append');
    progressModal.show();

    const formData = new FormData();
    formData.append('excel_file', file);
    formData.append('import_mode', mode);

    const xhr = new XMLHttpRequest();
    xhr.open('POST', 'import.php', true);
    xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');

    // ติดตาม Upload Progress
    xhr.upload.onprogress = function(e) {
        if (e.lengthComputable) {
            const uploadPercent = Math.min(75, Math.round((e.loaded / e.total) * 75));
            pBar.style.width = uploadPercent + '%';
            pBadge.innerText = uploadPercent + '%';
            if (uploadPercent >= 70) {
                pStatus.innerText = 'Processing and batch saving rows to database...';
            }
        }
    };

    xhr.onload = function() {
        if (xhr.status >= 200 && xhr.status < 300) {
            pBar.style.width = '100%';
            pBadge.innerText = '100%';
            pStatus.innerText = 'Completed successfully!';

            try {
                const res = JSON.parse(xhr.responseText);
                if (res.success) {
                    setTimeout(() => {
                        window.location.href = `index.php?status=success&count=${res.count || 0}&mode=${encodeURIComponent(mode)}`;
                    }, 500);
                } else {
                    progressModal.hide();
                    alert('Import Error: ' + (res.msg || 'Unknown error'));
                }
            } catch (err) {
                // กรณี Backend ตอบกลับเป็น HTML หรือ Redirect
                setTimeout(() => {
                    window.location.href = `index.php?status=success&mode=${encodeURIComponent(mode)}`;
                }, 600);
            }
        } else {
            progressModal.hide();
            if (xhr.status === 413) {
                alert('ข้อผิดพลาด 413: ขนาดไฟล์ใหญ่เกินขีดจำกัดของเว็บเซิร์ฟเวอร์ (Payload Too Large)\n\nกรุณาเพิ่ม upload_max_filesize, post_max_size ใน PHP หรือ client_max_body_size ใน Nginx/Web Server');
            } else {
                alert('Upload failed with status ' + xhr.status);
            }
        }
    };

    xhr.onerror = function() {
        progressModal.hide();
        alert('An error occurred during file upload.');
    };

    xhr.send(formData);
}

function closeColDropdown() {
    const btn = document.getElementById('colDropdown');
    if (btn) {
        const instance = bootstrap.Dropdown.getInstance(btn) || new bootstrap.Dropdown(btn);
        if (instance) instance.hide();
    }
}

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeColDropdown();
    }
});

// ฟังก์ชัน Export Excel พร้อมแสดง Loading Progress Bar เป็น %
async function startExcelExportWithProgress(url) {
    const modalEl = document.getElementById('exportProgressModal');
    const modal = new bootstrap.Modal(modalEl);
    const pBar = document.getElementById('exportProgressBar');
    const pBadge = document.getElementById('exportPercentBadge');
    const pStatus = document.getElementById('exportStatusText');
    const pCount = document.getElementById('exportedRowCount');

    // รีเซ็ตสถานะเริ่มต้น
    pBar.style.width = '0%';
    pBadge.innerText = '0%';
    pStatus.innerText = 'Connecting to stream...';
    pCount.innerText = '0';
    modal.show();

    try {
        const response = await fetch(url);
        if (!response.ok) throw new Error('Network response was not ok');

        // ดึงจำนวนแถวทั้งหมดจาก Custom Header
        const totalRows = parseInt(response.headers.get('X-Total-Rows')) || <?= max(1, $totalRecords) ?>;
        const reader = response.body.getReader();
        const decoder = new TextDecoder('utf-8');
        let receivedBytes = 0;
        let receivedRows = 0;
        let chunks = [];
        let leftoverText = '';

        pStatus.innerText = 'Streaming rows to your browser...';

        while (true) {
            const { done, value } = await reader.read();
            if (done) break;

            chunks.push(value);
            receivedBytes += value.length;

            // นับจำนวนบรรทัดที่ได้รับแบบเรียลไทม์
            const chunkText = leftoverText + decoder.decode(value, { stream: true });
            const lines = chunkText.split(/\r\n|\r|\n/);
            leftoverText = lines.pop(); // เก็บเศษบรรทัดสุดท้ายที่ยังไม่สมบูรณ์
            
            receivedRows += lines.length;
            const approxRows = Math.min(totalRows, Math.max(0, receivedRows - 1)); // หัก header 1 แถว
            const percent = totalRows > 0 ? Math.min(100, Math.round((approxRows / totalRows) * 100)) : 100;

            pBar.style.width = percent + '%';
            pBadge.innerText = percent + '%';
            pCount.innerText = approxRows.toLocaleString();
        }

        pBar.style.width = '100%';
        pBadge.innerText = '100%';
        pStatus.innerText = 'Finalizing file download...';
        pCount.innerText = totalRows.toLocaleString();

        // รวม Chunks ทั้งหมดเป็น Blob และสั่ง Trigger Save ไฟล์ลงเครื่อง
        const blob = new Blob(chunks, { type: 'text/csv;charset=utf-8;' });
        const downloadUrl = window.URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.style.display = 'none';
        a.href = downloadUrl;
        
        // ดึงชื่อไฟล์จาก Header หรือตั้งตามเวลาปัจจุบัน
        let downloadName = 'Export_Data_' + new Date().toISOString().replace(/[-:T.]/g, '').slice(0, 14) + '.csv';
        const disposition = response.headers.get('Content-Disposition');
        if (disposition && disposition.includes('filename=')) {
            const match = disposition.match(/filename="?([^"]+)"?/);
            if (match && match[1]) downloadName = match[1];
        }
        a.download = downloadName;
        document.body.appendChild(a);
        a.click();
        
        setTimeout(() => {
            document.body.removeChild(a);
            window.URL.revokeObjectURL(downloadUrl);
            modal.hide();
        }, 800);

    } catch (err) {
        console.error('Export error:', err);
        pStatus.innerText = 'Direct downloading...';
        // Fallback: ถ้า Fetch Stream มีปัญหา ให้เปิด URL ตรงทันที
        window.location.href = url;
        setTimeout(() => modal.hide(), 1200);
    }
}

// ========================
function hideModalSafely(el) {
    if (!el) return;
    try {
        const inst = bootstrap.Modal.getInstance(el);
        if (inst) inst.hide();
    } catch (e) {}
    el.classList.remove('show');
    el.style.display = 'none';
    document.querySelectorAll('.modal-backdrop').forEach(b => b.remove());
    document.body.classList.remove('modal-open');
    document.body.style.removeProperty('padding-right');
    document.body.style.removeProperty('overflow');
}

// ========================
// DATASET SNAPSHOT MANAGEMENT (ALL-IN-ONE: DATA + FILTERS)
// ========================
window.currentDatasetQuota = null;

async function openSaveDatasetModal() {
    const nameInput = document.getElementById('datasetNameInput');
    const quotaText = document.getElementById('datasetQuotaText');
    const quotaAlert = document.getElementById('datasetQuotaAlert');
    const overwriteDiv = document.getElementById('overwriteSelectDiv');
    const overwriteSelect = document.getElementById('datasetOverwriteSelect');

    if (nameInput) nameInput.value = '';
    if (quotaAlert) quotaAlert.classList.add('d-none');
    if (overwriteDiv) overwriteDiv.classList.add('d-none');
    if (overwriteSelect) overwriteSelect.innerHTML = '<option value="0">-- Create New Dataset --</option>';

    const modalEl = document.getElementById('saveDatasetModal');
    const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
    modal.show();
    setTimeout(() => { if (nameInput) nameInput.focus(); }, 400);

    // ตรวจสอบโควตาและรายการชุดข้อมูลปัจจุบัน
    try {
        const res = await fetch('dataset_action.php?action=get_datasets');
        const text = await res.text();
        let data;
        try {
            data = JSON.parse(text);
        } catch (e) {
            console.error('Server response:', text);
            throw new Error(text.replace(/<[^>]*>?/gm, '').trim().substring(0, 200));
        }

        if (data.success) {
            window.currentDatasetQuota = data;
            if (quotaText) {
                quotaText.innerHTML = `<span class="${data.quota_used >= data.quota_max ? 'text-danger fw-bold' : 'text-primary'}">${data.quota_used} / ${data.quota_max}</span> (${data.total_compressed_kb} KB)`;
            }
            
            if (data.datasets && data.datasets.length > 0 && overwriteSelect && overwriteDiv) {
                overwriteDiv.classList.remove('d-none');
                data.datasets.forEach(ds => {
                    const opt = document.createElement('option');
                    opt.value = ds.id;
                    const dsName = ds.dataset_name || ds.name || 'Dataset';
                    opt.textContent = `Overwrite: ${dsName} (${Number(ds.record_count).toLocaleString()} rows)`;
                    overwriteSelect.appendChild(opt);
                });
            }

            if (data.quota_used >= data.quota_max) {
                if (quotaAlert) quotaAlert.classList.remove('d-none');
                if (overwriteDiv) overwriteDiv.classList.remove('d-none');
                if (overwriteSelect) {
                    overwriteSelect.options[0].textContent = '-- Select Dataset to Overwrite --';
                    overwriteSelect.selectedIndex = 0; // Require explicit selection, NEVER auto-overwrite
                }
            } else {
                if (overwriteSelect) {
                    overwriteSelect.options[0].textContent = '-- Create New Dataset --';
                }
            }
        }
    } catch (err) {
        if (quotaText) quotaText.innerText = 'Unable to check quota: ' + err.message;
    }
}

async function confirmSaveDataset() {
    // Flush any pending text in tag inputs into tokens
    document.querySelectorAll('[id^="tag_inp_"]').forEach(inp => {
        const key = inp.id.replace('tag_inp_', '');
        const pendingVal = inp.value.trim();
        if (pendingVal !== '') {
            addToken(key, pendingVal);
            inp.value = '';
        }
    });

    const nameInput = document.getElementById('datasetNameInput');
    const overwriteSelect = document.getElementById('datasetOverwriteSelect');
    const overwriteId = overwriteSelect ? parseInt(overwriteSelect.value) || 0 : 0;
    const name = (nameInput ? nameInput.value.trim() : '') || 'Dataset ' + new Date().toLocaleDateString('en-GB');

    // ตรวจสอบก่อนว่าโควตาเต็มหรือไม่ ถ้าเต็มและยังไม่ได้เลือกเขียนทับ ให้แจ้งเตือนทันที
    if (window.currentDatasetQuota && window.currentDatasetQuota.quota_used >= window.currentDatasetQuota.quota_max && overwriteId <= 0) {
        const quotaAlert = document.getElementById('datasetQuotaAlert');
        const overwriteDiv = document.getElementById('overwriteSelectDiv');
        if (quotaAlert) quotaAlert.classList.remove('d-none');
        if (overwriteDiv) overwriteDiv.classList.remove('d-none');
        if (overwriteSelect) {
            overwriteSelect.classList.add('is-invalid');
            overwriteSelect.focus();
        }
        alert('⚠️ Storage Quota is Full (5/5). Please select an existing dataset to overwrite from the dropdown.');
        return;
    }

    if (overwriteSelect) overwriteSelect.classList.remove('is-invalid');

    // ถ้าผู้ใช้เลือกเขียนทับชุดเดิม ให้ถามยืนยันก่อนเพื่อป้องกันความผิดพลาด
    if (overwriteId > 0 && overwriteSelect && overwriteSelect.selectedOptions[0]) {
        const targetLabel = overwriteSelect.selectedOptions[0].textContent.replace(/^Overwrite:\s*/, '');
        if (!confirm(`⚠️ Are you sure you want to overwrite dataset:\n"${targetLabel}"?\n\n(Previous data of this snapshot will be replaced)`)) {
            return;
        }
    }

    // เก็บค่า Active Columns
    const activeCols = [];
    document.querySelectorAll('.col-cb:checked').forEach(cb => activeCols.push(cb.value));

    // เก็บค่า Search & Filters
    const searchVal = document.querySelector('input[name="search"]')?.value || '';
    const filtersObj = {};

    document.querySelectorAll('input[id^="raw_"]').forEach(rawInp => {
        const key = rawInp.id.replace('raw_', '');
        const rawVal = rawInp.value.trim();
        if (rawVal !== '') {
            filtersObj[key] = rawVal;
        }
    });

    for (const [key, tokens] of Object.entries(tokenData || {})) {
        const rawVal = document.getElementById('raw_' + key)?.value || '';
        if (rawVal.trim() !== '') {
            filtersObj[key] = rawVal.trim();
        }
    }

    // Close save modal and show Progress Modal
    const saveModalEl = document.getElementById('saveDatasetModal');
    if (saveModalEl) {
        const smInstance = bootstrap.Modal.getInstance(saveModalEl);
        if (smInstance) smInstance.hide();
    }

    const progModalEl = document.getElementById('saveDatasetProgressModal');
    const progModal = bootstrap.Modal.getOrCreateInstance(progModalEl);
    const pBar = document.getElementById('saveDatasetProgressBar');
    const pBadge = document.getElementById('saveDatasetPercentBadge');
    const pStatus = document.getElementById('saveDatasetStatusText');
    const pName = document.getElementById('saveDatasetTargetName');

    if (pName) pName.textContent = 'Name: ' + name;
    if (pBar) pBar.style.width = '20%';
    if (pBadge) pBadge.textContent = '20%';
    if (pStatus) pStatus.textContent = 'Collecting table rows...';

    progModal.show();

    // Simulated progress steps
    let saveProgressTimer = setInterval(() => {
        let currentW = parseInt(pBar.style.width) || 20;
        if (currentW < 85) {
            currentW += Math.floor(Math.random() * 14) + 6;
            if (currentW > 85) currentW = 85;
            pBar.style.width = currentW + '%';
            pBadge.textContent = currentW + '%';
            if (currentW > 35 && currentW <= 65) {
                pStatus.textContent = 'Compressing records with Gzip...';
            } else if (currentW > 65) {
                pStatus.textContent = 'Writing compressed snapshot to database...';
            }
        }
    }, 200);

    const formData = new FormData();
    formData.append('action', 'save_dataset');
    formData.append('name', name);
    formData.append('overwrite_id', overwriteId);
    formData.append('search', searchVal);
    formData.append('filtered_count', '<?= (int)$totalRecords ?>');
    activeCols.forEach(c => formData.append('cols[]', c));
    for (const [k, v] of Object.entries(filtersObj)) {
        formData.append(`filters[${k}]`, v);
    }

    try {
        const res = await fetch('dataset_action.php', {
            method: 'POST',
            body: formData
        });
        const text = await res.text();
        clearInterval(saveProgressTimer);

        let result;
        try {
            result = JSON.parse(text);
        } catch (jsonErr) {
            console.error('Server response:', text);
            throw new Error(text.replace(/<[^>]*>?/gm, '').trim().substring(0, 200));
        }

        if (result.success) {
            pBar.style.width = '100%';
            pBadge.textContent = '100%';
            pStatus.textContent = 'Snapshot saved successfully!';
            setTimeout(() => {
                hideModalSafely(progModalEl);
                openDatasetsListModal();
            }, 600);
        } else {
            hideModalSafely(progModalEl);
            if (result.quota_full) {
                alert(`⚠️ ${result.msg}`);
                openSaveDatasetModal();
            } else {
                alert('Failed to save dataset: ' + (result.msg || ''));
            }
        }
    } catch (e) {
        clearInterval(saveProgressTimer);
        hideModalSafely(progModalEl);
        alert('Error saving dataset: ' + e.message);
    }
}

// ========================
// DATASETS POPUP MODAL (MINIMALIST & FAST)
// ========================
function openDatasetsListModal() {
    const saveModalEl = document.getElementById('saveDatasetModal');
    if (saveModalEl) {
        const smInstance = bootstrap.Modal.getInstance(saveModalEl);
        if (smInstance) smInstance.hide();
    }

    const modalEl = document.getElementById('datasetsListModal');
    const modal = new bootstrap.Modal(modalEl);
    modal.show();
    loadDatasetsList();
}

async function loadDatasetsList() {
    const container = document.getElementById('datasetsListContainer');
    const countBadge = document.getElementById('datasetListCountBadge');
    if (!container) return;

    container.innerHTML = `
        <div class="text-center py-4 text-muted">
            <span class="spinner-border spinner-border-sm me-2 text-primary"></span> Loading datasets...
        </div>
    `;

    try {
        const res = await fetch('dataset_action.php?action=get_datasets');
        const text = await res.text();
        let data;
        try {
            data = JSON.parse(text);
        } catch (e) {
            console.error('Server response:', text);
            throw new Error(text.replace(/<[^>]*>?/gm, '').trim().substring(0, 200));
        }

        if (!data.success || !data.datasets || data.datasets.length === 0) {
            if (countBadge) countBadge.textContent = '0';
            container.innerHTML = `
                <div class="text-center py-4 text-muted">
                    <i class="bi bi-box-seam text-secondary fs-3 d-block mb-1"></i>
                    <div class="fw-semibold small text-dark">No Saved Datasets Yet</div>
                </div>
            `;
            return;
        }

        if (countBadge) countBadge.textContent = data.datasets.length;

        let html = '';
        data.datasets.forEach(ds => {
            const isDefault = ds.is_default === 1;
            const filterTags = [];

            if (ds.search_val) {
                filterTags.push(`<span class="badge bg-white text-dark border me-1 mb-1 shadow-sm"><i class="bi bi-search text-muted me-1"></i>"${ds.search_val}"</span>`);
            }

            if (ds.filters && ds.filters.length > 0) {
                ds.filters.forEach(f => {
                    filterTags.push(`<span class="badge bg-white text-dark border me-1 mb-1 shadow-sm"><strong class="text-primary">${f.label}:</strong> ${f.val}</span>`);
                });
            }

            const dsDisplayName = ds.dataset_name || ds.name || 'Dataset';
            const safeName = dsDisplayName.replace(/'/g, "\\'");
            const rowCount = Number(ds.record_count || 0);

            html += `
                <div class="card mb-2 shadow-sm border ${isDefault ? 'border-indigo-subtle' : ''}" style="border-radius: 8px; ${isDefault ? 'background-color: #f8fafc; border-left: 3px solid #4f46e5 !important;' : 'background: #ffffff;'}">
                    <div class="card-body p-2 px-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <div class="d-flex align-items-center gap-1 flex-wrap">
                                <span class="fw-bold text-dark" style="font-size: 0.90rem;">${dsDisplayName}</span>
                                <span class="badge bg-light text-muted border" style="font-size: 0.70rem;">${rowCount.toLocaleString()} rows</span>
                                ${isDefault ? '<span class="badge bg-warning text-dark ms-1" style="font-size: 0.65rem;"><i class="bi bi-star-fill me-1"></i>Default</span>' : ''}
                            </div>
                            <button type="button" class="btn btn-link text-danger p-0 text-decoration-none" title="Delete" onclick="deleteDatasetFromModal(${ds.id}, '${safeName}')">
                                <i class="bi bi-trash3"></i>
                            </button>
                        </div>

                        ${filterTags.length > 0 ? `
                            <div class="d-flex flex-wrap align-items-center my-1" style="font-size: 0.76rem;">
                                ${filterTags.join('')}
                            </div>
                        ` : ''}

                        <div class="d-flex justify-content-between align-items-center pt-2 mt-1 border-top">
                            <div>
                                ${isDefault ? `
                                    <button type="button" class="btn btn-sm btn-outline-warning py-0 px-2 small" style="font-size: 0.70rem;" onclick="toggleDefaultDatasetFromModal(${ds.id}, 0)">
                                        <i class="bi bi-star-fill me-1"></i> Active Default
                                    </button>
                                ` : `
                                    <button type="button" class="btn btn-sm btn-light py-0 px-2 text-muted border small" style="font-size: 0.70rem;" onclick="toggleDefaultDatasetFromModal(${ds.id}, 1)">
                                        <i class="bi bi-star me-1"></i> Set Default
                                    </button>
                                `}
                            </div>
                            <button type="button" class="btn btn-primary btn-sm py-0 px-3 fw-semibold text-white shadow-sm" style="font-size: 0.78rem; height: 26px; background-color: #4f46e5; border-color: #4338ca;" onclick="loadDatasetFromModal(${ds.id}, '${safeName}', ${rowCount})">
                                <i class="bi bi-play-circle-fill me-1"></i> Load
                            </button>
                        </div>
                    </div>
                </div>
            `;
        });

        container.innerHTML = html;
    } catch (err) {
        container.innerHTML = `
            <div class="alert alert-danger py-2 small mb-0">
                <i class="bi bi-exclamation-triangle-fill me-1"></i> Error loading datasets: ${err.message}
            </div>
        `;
    }
}

async function loadDatasetFromModal(id, name, rowCount) {
    if (!confirm(`🚀 Load dataset "${name}" (${rowCount.toLocaleString()} rows) into table?\n\n(Current table data will be replaced by this dataset snapshot)`)) {
        return;
    }

    // Close list modal
    const listModalEl = document.getElementById('datasetsListModal');
    const listModal = bootstrap.Modal.getInstance(listModalEl);
    if (listModal) listModal.hide();

    // Show Progress Modal
    const modalEl = document.getElementById('loadDatasetProgressModal');
    const modal = new bootstrap.Modal(modalEl);
    const pBar = document.getElementById('loadProgressBar');
    const pBadge = document.getElementById('loadPercentBadge');
    const pStatus = document.getElementById('loadStatusText');
    const pName = document.getElementById('loadDatasetName');
    const pRows = document.getElementById('loadRowCountLabel');

    if (pName) pName.textContent = 'Dataset: ' + name;
    if (pRows) pRows.textContent = rowCount.toLocaleString() + ' rows';
    if (pBar) pBar.style.width = '15%';
    if (pBadge) pBadge.textContent = '15%';
    if (pStatus) pStatus.textContent = 'Fetching compressed snapshot...';

    modal.show();

    // Simulated progress steps
    let progressTimer = setInterval(() => {
        let currentW = parseInt(pBar.style.width) || 15;
        if (currentW < 85) {
            currentW += Math.floor(Math.random() * 12) + 5;
            if (currentW > 85) currentW = 85;
            pBar.style.width = currentW + '%';
            pBadge.textContent = currentW + '%';
            if (currentW > 35 && currentW <= 60) {
                pStatus.textContent = 'Decompressing snapshot data...';
            } else if (currentW > 60) {
                pStatus.textContent = 'Batch inserting ' + rowCount.toLocaleString() + ' rows into database...';
            }
        }
    }, 200);

    const formData = new FormData();
    formData.append('action', 'load_dataset');
    formData.append('id', id);

    try {
        const res = await fetch('dataset_action.php', { method: 'POST', body: formData });
        const text = await res.text();
        clearInterval(progressTimer);

        let result;
        try {
            result = JSON.parse(text);
        } catch (e) {
            console.error('Server response:', text);
            throw new Error(text.replace(/<[^>]*>?/gm, '').trim().substring(0, 200));
        }

        if (result.success) {
            pBar.style.width = '100%';
            pBadge.textContent = '100%';
            pStatus.textContent = 'Completed successfully!';
            setTimeout(() => {
                modal.hide();
                window.location.href = result.target_url || 'index.php';
            }, 600);
        } else {
            modal.hide();
            alert('Failed to load dataset: ' + (result.msg || ''));
        }
    } catch (e) {
        clearInterval(progressTimer);
        modal.hide();
        alert('Error loading dataset: ' + e.message);
    }
}

async function toggleDefaultDatasetFromModal(id, state) {
    const formData = new FormData();
    formData.append('action', 'set_default');
    formData.append('id', id);
    formData.append('state', state);

    try {
        const res = await fetch('dataset_action.php', {
            method: 'POST',
            body: formData
        });
        const text = await res.text();
        let result;
        try {
            result = JSON.parse(text);
        } catch (e) {
            throw new Error(text.replace(/<[^>]*>?/gm, '').trim().substring(0, 200));
        }

        if (result.success) {
            loadDatasetsList();
        } else {
            alert('Failed to update default dataset: ' + (result.msg || ''));
        }
    } catch (e) {
        alert('Error: ' + e.message);
    }
}

async function deleteDatasetFromModal(id, name) {
    if (!confirm(`Delete dataset "${name}"?`)) return;

    const formData = new FormData();
    formData.append('action', 'delete_dataset');
    formData.append('id', id);

    try {
        const res = await fetch('dataset_action.php', {
            method: 'POST',
            body: formData
        });
        const text = await res.text();
        let result;
        try {
            result = JSON.parse(text);
        } catch (e) {
            throw new Error(text.replace(/<[^>]*>?/gm, '').trim().substring(0, 200));
        }

        if (result.success) {
            loadDatasetsList();
        } else {
            alert('Failed to delete dataset: ' + (result.msg || ''));
        }
    } catch (e) {
        alert('Error: ' + e.message);
    }
}

// ========================
// ROW CRUD & MODAL AUTOCOMPLETE FUNCTIONS
// ========================
let modalAcTimer = null;
let currentModalAcIndex = -1;

function handleModalFieldInput(key) {
    const inp = document.getElementById('row_field_' + key);
    if (!inp) return;
    const val = inp.value.trim();
    const dropdown = document.getElementById('modal_ac_drop_' + key);
    if (!dropdown) return;

    if (modalAcTimer) clearTimeout(modalAcTimer);

    if (val === '') {
        dropdown.style.display = 'none';
        return;
    }

    modalAcTimer = setTimeout(() => {
        fetch('autocomplete.php?col=' + encodeURIComponent(key) + '&q=' + encodeURIComponent(val))
            .then(res => res.json())
            .then(data => {
                if (data && data.length > 0) {
                    dropdown.innerHTML = '';
                    currentModalAcIndex = -1;
                    data.forEach(item => {
                        const div = document.createElement('div');
                        div.className = 'autocomplete-item';
                        div.textContent = item;
                        div.onmousedown = function(e) {
                            e.preventDefault();
                            inp.value = item;
                            dropdown.style.display = 'none';
                        };
                        dropdown.appendChild(div);
                    });
                    dropdown.style.display = 'block';
                } else {
                    dropdown.style.display = 'none';
                }
            })
            .catch(() => {
                dropdown.style.display = 'none';
            });
    }, 150);
}

function handleModalFieldKeyDown(e, key) {
    const inp = document.getElementById('row_field_' + key);
    const dropdown = document.getElementById('modal_ac_drop_' + key);
    const items = dropdown ? dropdown.querySelectorAll('.autocomplete-item') : [];

    if (dropdown && dropdown.style.display === 'block' && items.length > 0) {
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            currentModalAcIndex = (currentModalAcIndex + 1) % items.length;
            highlightModalAcItem(items);
            return;
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            currentModalAcIndex = (currentModalAcIndex - 1 + items.length) % items.length;
            highlightModalAcItem(items);
            return;
        } else if (e.key === 'Enter' && currentModalAcIndex >= 0 && items[currentModalAcIndex]) {
            e.preventDefault();
            inp.value = items[currentModalAcIndex].textContent;
            dropdown.style.display = 'none';
            return;
        }
    }

    if (e.key === 'Escape') {
        if (dropdown) dropdown.style.display = 'none';
    }
}

function highlightModalAcItem(items) {
    items.forEach((it, idx) => {
        if (idx === currentModalAcIndex) {
            it.classList.add('active');
            it.scrollIntoView({ block: 'nearest' });
        } else {
            it.classList.remove('active');
        }
    });
}

function handleModalFieldBlur(key) {
    const dropdown = document.getElementById('modal_ac_drop_' + key);
    if (dropdown) {
        setTimeout(() => { dropdown.style.display = 'none'; }, 200);
    }
}

function openAddRowModal() {
    document.getElementById('rowModalTitle').innerHTML = '<i class="bi bi-plus-circle-fill me-2"></i>Add New Data';
    document.getElementById('editRowId').value = '0';
    document.getElementById('rowForm').reset();
    document.querySelectorAll('.row-field-input').forEach(inp => inp.value = '');
    document.querySelectorAll('[id^="modal_ac_drop_"]').forEach(drop => drop.style.display = 'none');
    
    const modalEl = document.getElementById('rowModal');
    const modal = new bootstrap.Modal(modalEl);
    modal.show();
}

async function openEditRowModal(rowId) {
    document.getElementById('rowModalTitle').innerHTML = `<i class="bi bi-pencil-square me-2"></i>Edit Data #${rowId}`;
    document.getElementById('editRowId').value = rowId;
    document.getElementById('rowForm').reset();
    document.querySelectorAll('.row-field-input').forEach(inp => inp.value = '');

    try {
        const res = await fetch(`record_action.php?action=get_row&id=${rowId}`);
        const result = await res.json();
        if (!result.success) {
            alert('Failed to retrieve data: ' + (result.msg || ''));
            return;
        }

        const data = result.data || {};
        for (const [key, val] of Object.entries(data)) {
            const inp = document.getElementById('row_field_' + key);
            if (inp) {
                inp.value = val;
            }
        }

        const modalEl = document.getElementById('rowModal');
        const modal = new bootstrap.Modal(modalEl);
        modal.show();
    } catch (err) {
        alert('Server connection error: ' + err.message);
    }
}

async function handleSaveRow(e) {
    e.preventDefault();
    const form = document.getElementById('rowForm');
    const btn = document.getElementById('saveRowBtn');
    const rowId = document.getElementById('editRowId').value;
    const origBtnText = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving...';

    const formData = new FormData(form);
    formData.append('action', 'save_row');

    try {
        const res = await fetch('record_action.php', {
            method: 'POST',
            body: formData
        });
        const result = await res.json();
        if (result.success) {
            const modalEl = document.getElementById('rowModal');
            const modal = bootstrap.Modal.getInstance(modalEl);
            if (modal) modal.hide();
            
            // If adding new data (Add Data), navigate to the last page to view appended record
            if (rowId === '0') {
                const lastPage = Math.max(1, Math.ceil((<?= $totalRecords ?> + 1) / <?= $perPage ?>));
                window.location.href = '<?= $paginationUrl ?>' + lastPage;
            } else {
                window.location.reload();
            }
        } else {
            alert('Failed to save data: ' + (result.msg || ''));
            btn.disabled = false;
            btn.innerHTML = origBtnText;
        }
    } catch (err) {
        alert('Error saving data: ' + err.message);
        btn.disabled = false;
        btn.innerHTML = origBtnText;
    }
}

function confirmDeleteRow(rowId) {
    document.getElementById('deleteTargetRowId').value = rowId;
    const modalEl = document.getElementById('deleteRowModal');
    const modal = new bootstrap.Modal(modalEl);
    modal.show();
}

async function executeDeleteRow() {
    const rowId = document.getElementById('deleteTargetRowId').value;
    const btn = document.getElementById('executeDeleteRowBtn');
    const origBtnHtml = btn ? btn.innerHTML : '';
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Deleting...';
    }

    const formData = new FormData();
    formData.append('action', 'delete_row');
    formData.append('id', rowId);

    try {
        const res = await fetch('record_action.php', {
            method: 'POST',
            body: formData
        });
        const result = await res.json();
        if (result.success) {
            // Close delete modal
            const modalEl = document.getElementById('deleteRowModal');
            const modal = bootstrap.Modal.getInstance(modalEl);
            if (modal) modal.hide();

            // Animate remove/hide row from table
            const rowElem = document.getElementById('record_row_' + rowId);
            let rowHtml = '';
            let nextSibling = null;
            let parentBody = null;

            if (rowElem) {
                rowHtml = rowElem.outerHTML;
                nextSibling = rowElem.nextElementSibling;
                parentBody = rowElem.parentElement;
                
                rowElem.style.transition = 'all 0.3s ease';
                rowElem.style.opacity = '0';
                rowElem.style.transform = 'translateX(20px)';
                setTimeout(() => {
                    if (rowElem.parentElement) rowElem.remove();
                }, 300);
            }

            // Push delete row action to undo stack
            undoStack.push({
                type: 'delete_row',
                rowId: rowId,
                recordData: result.record_data || '',
                rowHtml: rowHtml,
                nextSibling: nextSibling,
                parentBody: parentBody
            });
            if (undoStack.length > MAX_UNDO_STACK) {
                undoStack.shift(); // นำประวัติเก่าสุดออกถ้าเกินโควตา
            }
            updateUndoBtnState();

        } else {
            alert('Failed to delete row: ' + (result.msg || ''));
        }
    } catch (err) {
        alert('Error deleting row: ' + err.message);
    } finally {
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = origBtnHtml || '<i class="bi bi-trash3-fill me-1"></i> Delete Row';
        }
    }
}

// ========================
// COLUMN CRUD FUNCTIONS
// ========================
function openManageColumnsModal() {
    const modalEl = document.getElementById('manageColumnsModal');
    const modal = new bootstrap.Modal(modalEl);
    modal.show();
}

async function addNewColumn() {
    const input = document.getElementById('newColLabelInput');
    const label = input.value.trim();
    if (!label) {
        alert('Please enter a new column label.');
        input.focus();
        return;
    }

    const formData = new FormData();
    formData.append('action', 'add_col');
    formData.append('label', label);

    try {
        const res = await fetch('column_action.php', {
            method: 'POST',
            body: formData
        });
        const result = await res.json();
        if (result.success) {
            alert(`✅ ${result.msg}`);
            window.location.reload();
        } else {
            alert('Failed to add column: ' + (result.msg || ''));
        }
    } catch (err) {
        alert('Error adding column: ' + err.message);
    }
}

async function saveRenameColumn(colKey) {
    const input = document.getElementById('rename_inp_' + colKey);
    const newLabel = input ? input.value.trim() : '';
    if (!newLabel) {
        alert('Please specify a column label.');
        return;
    }

    const formData = new FormData();
    formData.append('action', 'edit_col');
    formData.append('column_key', colKey);
    formData.append('new_label', newLabel);

    try {
        const res = await fetch('column_action.php', {
            method: 'POST',
            body: formData
        });
        const result = await res.json();
        if (result.success) {
            alert(`✅ ${result.msg}`);
        } else {
            alert('Failed to rename column: ' + (result.msg || ''));
        }
    } catch (err) {
        alert('Error renaming column: ' + err.message);
    }
}

async function confirmDeleteColumn(colKey, colLabel) {
    if (!confirm(`⚠️ Are you sure you want to delete column "${colLabel}"?\n(This column will no longer appear in the table)`)) {
        return;
    }

    const formData = new FormData();
    formData.append('action', 'delete_col');
    formData.append('column_key', colKey);

    try {
        const res = await fetch('column_action.php', {
            method: 'POST',
            body: formData
        });
        const result = await res.json();
        if (result.success) {
            alert(`✅ ${result.msg}`);
            const row = document.getElementById('col_row_' + colKey);
            if (row) row.remove();
        } else {
            alert('Failed to delete column: ' + (result.msg || ''));
        }
    } catch (err) {
        alert('Error deleting column: ' + err.message);
    }
}

// ========================
// UNDO SYSTEM (CELL EDIT & ROW DELETE HISTORY)
// ========================
const undoStack = [];
const MAX_UNDO_STACK = 30; // เก็บประวัติย้อนกลับได้สูงสุด 30 Actions

function updateUndoBtnState() {
    const btn = document.getElementById('undoBtn');
    if (!btn) return;
    if (undoStack.length > 0) {
        btn.disabled = false;
        btn.style.opacity = '1';
        btn.style.cursor = 'pointer';
        const lastAction = undoStack[undoStack.length - 1];
        const actionName = lastAction.type === 'delete_row' ? 'Row Deletion' : 'Cell Edit';
        btn.title = `Undo: ${actionName} (${undoStack.length} action(s) available)`;
    } else {
        btn.disabled = true;
        btn.style.opacity = '0.5';
        btn.style.cursor = 'not-allowed';
        btn.title = 'Undo Last Action';
    }
}

async function performUndo() {
    if (undoStack.length === 0) return;
    const action = undoStack.pop();
    updateUndoBtnState();

    const btn = document.getElementById('undoBtn');
    const origHtml = btn ? btn.innerHTML : '';
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Undoing...';
    }

    try {
        if (action.type === 'delete_row') {
            // Restore deleted row to database
            const formData = new FormData();
            formData.append('action', 'restore_row');
            formData.append('id', action.rowId);
            formData.append('record_data', action.recordData);

            const res = await fetch('record_action.php', {
                method: 'POST',
                body: formData
            });
            const result = await res.json();

            if (result.success) {
                // Restore row in DOM
                if (action.rowHtml && action.parentBody) {
                    const temp = document.createElement('tbody');
                    temp.innerHTML = action.rowHtml;
                    const restoredRow = temp.firstElementChild;
                    if (restoredRow) {
                        if (action.nextSibling && action.nextSibling.parentNode === action.parentBody) {
                            action.parentBody.insertBefore(restoredRow, action.nextSibling);
                        } else {
                            action.parentBody.appendChild(restoredRow);
                        }
                        restoredRow.style.transition = 'all 0.4s ease';
                        restoredRow.style.backgroundColor = '#fef08a';
                        setTimeout(() => restoredRow.style.backgroundColor = '', 1200);
                    }
                } else {
                    window.location.reload();
                }
            } else {
                alert('Undo row delete failed: ' + (result.msg || ''));
                undoStack.push(action);
                updateUndoBtnState();
            }
        } else {
            // Cell edit undo
            const formData = new FormData();
            formData.append('action', 'undo_cell');
            formData.append('id', action.rowId);
            formData.append('col', action.colKey);
            formData.append('value', action.prevVal);

            const res = await fetch('record_action.php', {
                method: 'POST',
                body: formData
            });
            const result = await res.json();

            if (result.success) {
                // Find cell on current DOM if present
                const cell = document.querySelector(`.editable-cell[data-id="${action.rowId}"][data-col="${action.colKey}"]`);
                if (cell) {
                    cell.innerHTML = action.prevHtml !== undefined ? action.prevHtml : (action.prevVal === '' ? '-' : action.prevVal);
                    cell.dataset.raw = action.prevVal;
                    cell.classList.add('save-undo');
                    setTimeout(() => cell.classList.remove('save-undo'), 1000);
                }
            } else {
                alert('Undo failed: ' + (result.msg || ''));
                // push back if failed
                undoStack.push(action);
                updateUndoBtnState();
            }
        }
    } catch (err) {
        alert('Undo error: ' + err.message);
        undoStack.push(action);
        updateUndoBtnState();
    } finally {
        if (btn) {
            btn.innerHTML = origHtml;
            updateUndoBtnState();
        }
    }
}

function initInlineEditing() {
    const tableContainer = document.querySelector('.table-container');
    if (!tableContainer) return;

    tableContainer.addEventListener('click', function(e) {
        const cell = e.target.closest('.editable-cell');
        if (!cell || cell.classList.contains('is-editing')) return;
        startInlineCellEdit(cell);
    });
}

function startInlineCellEdit(cell) {
    const rowId = cell.dataset.id;
    const colKey = cell.dataset.col;
    const origHtml = cell.innerHTML;
    const rawVal = cell.dataset.raw !== undefined ? cell.dataset.raw : cell.innerText.trim();
    const currentVal = rawVal === '-' ? '' : rawVal;

    cell.classList.add('is-editing');
    
    const input = document.createElement('input');
    input.type = 'text';
    input.value = currentVal;
    input.className = 'form-control form-control-sm border-0 bg-white shadow-none';
    input.style.width = '100%';
    input.style.height = '100%';
    input.style.fontSize = 'inherit';
    input.style.fontWeight = 'normal';
    input.style.color = '#1e293b';

    cell.innerHTML = '';
    cell.appendChild(input);
    input.focus();
    input.select();

    let isDone = false;

    const commitChange = async () => {
        if (isDone) return;
        isDone = true;
        const newVal = input.value.trim();
        cell.classList.remove('is-editing');

        if (newVal === currentVal) {
            cell.innerHTML = origHtml;
            return;
        }

        cell.innerText = newVal === '' ? '-' : newVal;
        cell.dataset.raw = newVal;

        try {
            const formData = new FormData();
            formData.append('action', 'update_cell');
            formData.append('id', rowId);
            formData.append('col', colKey);
            formData.append('value', newVal);

            const res = await fetch('record_action.php', {
                method: 'POST',
                body: formData
            });
            const result = await res.json();

            if (result.success) {
                // Record undo history
                undoStack.push({
                    rowId: rowId,
                    colKey: colKey,
                    prevVal: result.previous_value !== undefined ? result.previous_value : currentVal,
                    newVal: newVal,
                    prevHtml: origHtml
                });
                if (undoStack.length > MAX_UNDO_STACK) {
                    undoStack.shift(); // นำประวัติเก่าสุดออกถ้าเกินโควตา
                }
                updateUndoBtnState();

                cell.classList.add('save-success');
                setTimeout(() => cell.classList.remove('save-success'), 800);
            } else {
                cell.classList.add('save-error');
                cell.innerHTML = origHtml;
                cell.dataset.raw = currentVal;
                alert('Failed to save cell: ' + (result.msg || ''));
                setTimeout(() => cell.classList.remove('save-error'), 1200);
            }
        } catch (err) {
            cell.classList.add('save-error');
            cell.innerHTML = origHtml;
            cell.dataset.raw = currentVal;
            alert('Error updating cell: ' + err.message);
            setTimeout(() => cell.classList.remove('save-error'), 1200);
        }
    };

    const cancelChange = () => {
        if (isDone) return;
        isDone = true;
        cell.classList.remove('is-editing');
        cell.innerHTML = origHtml;
    };

    input.addEventListener('blur', commitChange);
    input.addEventListener('keydown', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            input.blur();
        } else if (e.key === 'Escape') {
            e.preventDefault();
            cancelChange();
        }
    });
}

// ========================
// TRASH MANAGEMENT FUNCTIONS (RESTORE & PERMANENT DELETE)
// ========================
async function restoreRowFromTrash(rowId) {
    const formData = new FormData();
    formData.append('action', 'restore_row');
    formData.append('id', rowId);

    try {
        const res = await fetch('record_action.php', {
            method: 'POST',
            body: formData
        });
        const result = await res.json();
        if (result.success) {
            const rowElem = document.getElementById('record_row_' + rowId);
            if (rowElem) {
                rowElem.style.transition = 'all 0.3s ease';
                rowElem.style.opacity = '0';
                rowElem.style.transform = 'scale(0.95)';
                setTimeout(() => rowElem.remove(), 300);
            }
        } else {
            alert('Failed to restore record: ' + (result.msg || ''));
        }
    } catch (err) {
        alert('Error restoring record: ' + err.message);
    }
}

async function permanentDeleteRow(rowId) {
    if (!confirm('⚠️ Are you sure you want to permanently delete this record from the database?\nThis action cannot be undone.')) {
        return;
    }

    const formData = new FormData();
    formData.append('action', 'permanent_delete');
    formData.append('id', rowId);

    try {
        const res = await fetch('record_action.php', {
            method: 'POST',
            body: formData
        });
        const result = await res.json();
        if (result.success) {
            const rowElem = document.getElementById('record_row_' + rowId);
            if (rowElem) {
                rowElem.style.transition = 'all 0.3s ease';
                rowElem.style.opacity = '0';
                setTimeout(() => rowElem.remove(), 300);
            }
        } else {
            alert('Failed to delete record: ' + (result.msg || ''));
        }
    } catch (err) {
        alert('Error deleting record: ' + err.message);
    }
}

async function emptyTrashConfirm() {
    if (!confirm('⚠️ Are you sure you want to PERMANENTLY EMPTY THE TRASH?\nAll soft-deleted records will be removed from the database permanently.')) {
        return;
    }

    const formData = new FormData();
    formData.append('action', 'empty_trash');

    try {
        const res = await fetch('record_action.php', {
            method: 'POST',
            body: formData
        });
        const result = await res.json();
        if (result.success) {
            window.location.reload();
        } else {
            alert('Failed to empty trash: ' + (result.msg || ''));
        }
    } catch (err) {
        alert('Error emptying trash: ' + err.message);
    }
}

function startTopProgress() {
    const bar = document.getElementById('globalTopProgressBar');
    if (!bar) return;
    bar.style.opacity = '1';
    bar.style.width = '35%';
    setTimeout(() => {
        let w = parseInt(bar.style.width) || 35;
        if (w < 85) bar.style.width = '75%';
    }, 250);
}

function completeTopProgress() {
    const bar = document.getElementById('globalTopProgressBar');
    if (!bar) return;
    bar.style.width = '100%';
    setTimeout(() => {
        bar.style.opacity = '0';
        setTimeout(() => { bar.style.width = '0%'; }, 300);
    }, 250);
}

document.addEventListener('DOMContentLoaded', function() {
    initTokens();
    initInlineEditing();
    updateUndoBtnState();

    // Hook top progress bar on filter submit
    const mainForm = document.getElementById('mainFilterForm');
    if (mainForm) {
        mainForm.addEventListener('submit', function() {
            startTopProgress();
        });
    }

    // Hook top progress bar on pagination clicks
    document.querySelectorAll('.pagination .page-link, .nav-btn-clear').forEach(el => {
        el.addEventListener('click', function() {
            startTopProgress();
        });
    });
});
</script>
</body>
</html>
