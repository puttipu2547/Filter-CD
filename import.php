<?php
// import.php - นำเข้าไฟล์ Excel (.xlsx) และ CSV แบบ High Performance Batch Insert & Low RAM Streaming
ini_set('memory_limit', '512M');
set_time_limit(300);

require_once 'auth.php';
requireLogin();
$currentUser = getCurrentUser();
$currentUserId = (int)$currentUser['id'];

require_once 'SimpleXLSX.php';

function formatCellValue($rawVal, $columnLabel = '') {
    $str = trim((string)$rawVal);
    if ($str === '') return '';

    $isDateCol = (bool)preg_match('/(วัน|date|time|เวลา)/iu', $columnLabel);
    
    if (is_numeric($str) && $isDateCol) {
        $num = (float)$str;
        if ($num >= 20000 && $num <= 400000) {
            try {
                $days = (int)$num;
                $base = new DateTime('1899-12-30', new DateTimeZone('UTC'));
                $base->modify("+{$days} days");

                $y = (int)$base->format('Y');
                $m = (int)$base->format('n');
                $d = (int)$base->format('j');

                if ($y >= 2400 && $y <= 2700) {
                    return "$d/$m/$y";
                }

                if ($y >= 1970 && $y < 2400) {
                    $yThai = $y + 543;
                    return "$d/$m/$yThai";
                }
            } catch (Exception $e) {}
        }
    }

    return $str;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['excel_file'])) {
    $file = $_FILES['excel_file'];
    $importMode = $_POST['import_mode'] ?? 'append';

    $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

    $respondError = function($msg) use ($isAjax) {
        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'msg' => $msg], JSON_UNESCAPED_UNICODE);
            exit;
        }
        header('Location: index.php?status=error&msg=' . urlencode($msg));
        exit;
    };

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $respondError('Error uploading file (Code: ' . $file['error'] . ')');
    }

    $allowedExtensions = ['xlsx', 'xls', 'csv'];
    $fileExtension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

    if (!in_array($fileExtension, $allowedExtensions)) {
        $respondError('Only .xlsx, .xls, or .csv files are supported.');
    }

    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS excel_schema (
            id INT AUTO_INCREMENT PRIMARY KEY,
            column_key VARCHAR(100) NOT NULL UNIQUE,
            column_label VARCHAR(255) NOT NULL,
            col_order INT DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

        $pdo->exec("CREATE TABLE IF NOT EXISTS excel_records (
            id INT AUTO_INCREMENT PRIMARY KEY,
            record_data LONGTEXT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

        if ($importMode === 'overwrite') {
            $delRecords = $pdo->prepare("DELETE FROM excel_records WHERE user_id = :uid");
            $delRecords->execute([':uid' => $currentUserId]);

            $delSchema = $pdo->prepare("DELETE FROM excel_schema WHERE user_id = :uid");
            $delSchema->execute([':uid' => $currentUserId]);
        }

        $pdo->beginTransaction();

        $headerMap = [];
        $batchValues = [];
        $batchParams = [];
        $batchSize = 250;
        $insertedCount = 0;
        $counter = 0;

        $schemaStmt = $pdo->prepare("INSERT INTO excel_schema (user_id, column_key, column_label, col_order) VALUES (:uid, :key, :label, :order) ON DUPLICATE KEY UPDATE column_label = VALUES(column_label), col_order = VALUES(col_order)");

        if ($fileExtension === 'csv') {
            $handle = fopen($file['tmp_name'], 'r');
            if ($handle === false) {
                $respondError('Cannot open uploaded CSV file.');
            }

            // สุ่มอ่านตัวอย่าง 8192 ไบต์ เพื่อตรวจสอบ Encoding และ Delimiter
            $sample = fread($handle, 8192);
            rewind($handle);

            // ตรวจสอบว่าเป็นไฟล์ภาษาไทยแบบ Windows-874 / TIS-620 หรือไม่
            // โดยดูว่ามีไบต์ช่วง 0xA1-0xFB และไม่มี UTF-8 Thai (0xE0 0xB8)
            $isWindows874 = false;
            $len = strlen($sample);
            $hasThaiByte = false;
            $hasUtf8Thai = false;
            for ($i = 0; $i < $len; $i++) {
                $b = ord($sample[$i]);
                if ($b >= 161 && $b <= 251) {
                    $hasThaiByte = true;
                }
                if ($i < $len - 2 && $b === 224 && ord($sample[$i + 1]) === 184) {
                    $hasUtf8Thai = true;
                    break;
                }
            }
            if ($hasThaiByte && !$hasUtf8Thai) {
                $isWindows874 = true;
            }

            // ข้าม UTF-8 BOM ถ้ามี
            $bom = fread($handle, 3);
            if ($bom !== "\xEF\xBB\xBF") {
                rewind($handle);
            }

            // ตรวจหาตัวคั่นระหว่าง Comma, Semicolon, Tab
            $countComma = substr_count($sample, ',');
            $countSemi  = substr_count($sample, ';');
            $countTab   = substr_count($sample, "\t");

            $delimiter = ',';
            if ($countSemi > $countComma && $countSemi > $countTab) {
                $delimiter = ';';
            } elseif ($countTab > $countComma && $countTab > $countSemi) {
                $delimiter = "\t";
            }

            // อ่านหัวตาราง
            $firstLine = fgets($handle);
            if ($firstLine === false || trim($firstLine) === '') {
                fclose($handle);
                $respondError('No data or headers found in CSV file.');
            }

            $firstLine = preg_replace('/^\xEF\xBB\xBF/', '', $firstLine);
            if ($isWindows874) {
                $firstLine = mb_convert_encoding($firstLine, 'UTF-8', 'Windows-874');
            } elseif (!mb_check_encoding($firstLine, 'UTF-8')) {
                $firstLine = mb_convert_encoding($firstLine, 'UTF-8', 'Windows-874, TIS-620, ISO-8859-11');
            }

            $rawHeaders = str_getcsv($firstLine, $delimiter);
            if (!$rawHeaders || empty($rawHeaders)) {
                fclose($handle);
                $respondError('Failed to parse CSV headers.');
            }

            foreach ($rawHeaders as $idx => $label) {
                $trimmedLabel = trim((string)$label);
                if ($trimmedLabel === '') {
                    $trimmedLabel = 'Column_' . ($idx + 1);
                }
                $key = 'col_' . md5($trimmedLabel);
                $headerMap[$idx] = [
                    'key' => $key,
                    'label' => $trimmedLabel
                ];

                $schemaStmt->execute([
                    ':uid' => $currentUserId,
                    ':key' => $key,
                    ':label' => $trimmedLabel,
                    ':order' => $idx + 1
                ]);
            }

            // อ่านทีละแถว และตัดจบเมื่อเจอแถวว่างติดกัน 50 แถว
            $emptyCount = 0;
            while (($line = fgets($handle)) !== false) {
                $trimmedLine = trim($line);
                if ($trimmedLine === '' || trim(str_replace([$delimiter, '"', "'", "\r", "\n"], '', $trimmedLine)) === '') {
                    $emptyCount++;
                    if ($emptyCount >= 50) {
                        break;
                    }
                    continue;
                }

                $emptyCount = 0;

                if ($isWindows874) {
                    $line = mb_convert_encoding($line, 'UTF-8', 'Windows-874');
                } elseif (!mb_check_encoding($line, 'UTF-8')) {
                    $line = mb_convert_encoding($line, 'UTF-8', 'Windows-874, TIS-620, ISO-8859-11');
                }

                $row = str_getcsv($line, $delimiter);
                if (empty($row)) continue;

                $hasData = false;
                $rowData = [];
                foreach ($row as $colIdx => $val) {
                    if (isset($headerMap[$colIdx])) {
                        $key = $headerMap[$colIdx]['key'];
                        $label = $headerMap[$colIdx]['label'];
                        $str = trim((string)$val);
                        $textVal = formatCellValue($str, $label);
                        $rowData[$key] = $textVal;
                        if ($textVal !== '') {
                            $hasData = true;
                        }
                    }
                }

                if ($hasData) {
                    $jsonStr = json_encode($rowData, JSON_UNESCAPED_UNICODE);
                    $batchValues[] = "(?, ?)";
                    $batchParams[] = $currentUserId;
                    $batchParams[] = $jsonStr;
                    $insertedCount++;
                    $counter++;

                    if ($counter >= $batchSize) {
                        $sql = "INSERT INTO excel_records (user_id, record_data) VALUES " . implode(',', $batchValues);
                        $stmt = $pdo->prepare($sql);
                        $stmt->execute($batchParams);

                        $batchValues = [];
                        $batchParams = [];
                        $counter = 0;
                    }
                }
            }
            fclose($handle);

        } else {
            if ($xlsx = SimpleXLSX::parse($file['tmp_name'])) {
                $rows = $xlsx->rows();
            } else {
                $respondError('Unable to parse Excel file. Please ensure it is a valid .xlsx or .csv file.');
            }

            if (empty($rows) || count($rows) <= 1) {
                $respondError('No data found in file (or file contains header row only).');
            }

            $rawHeaders = $rows[0];
            foreach ($rawHeaders as $idx => $label) {
                $trimmedLabel = trim((string)$label);
                if ($trimmedLabel === '') {
                    $trimmedLabel = 'Column_' . ($idx + 1);
                }
                $key = 'col_' . md5($trimmedLabel);
                $headerMap[$idx] = [
                    'key' => $key,
                    'label' => $trimmedLabel
                ];

                $schemaStmt->execute([
                    ':uid' => $currentUserId,
                    ':key' => $key,
                    ':label' => $trimmedLabel,
                    ':order' => $idx + 1
                ]);
            }

            for ($i = 1; $i < count($rows); $i++) {
                $row = $rows[$i];
                if (empty($row)) continue;

                $hasData = false;
                $rowData = [];
                foreach ($row as $colIdx => $val) {
                    if (isset($headerMap[$colIdx])) {
                        $key = $headerMap[$colIdx]['key'];
                        $label = $headerMap[$colIdx]['label'];
                        $textVal = formatCellValue($val, $label);
                        $rowData[$key] = $textVal;
                        if ($textVal !== '') {
                            $hasData = true;
                        }
                    }
                }

                if ($hasData) {
                    $jsonStr = json_encode($rowData, JSON_UNESCAPED_UNICODE);
                    $batchValues[] = "(?, ?)";
                    $batchParams[] = $currentUserId;
                    $batchParams[] = $jsonStr;
                    $insertedCount++;
                    $counter++;

                    if ($counter >= $batchSize) {
                        $sql = "INSERT INTO excel_records (user_id, record_data) VALUES " . implode(',', $batchValues);
                        $stmt = $pdo->prepare($sql);
                        $stmt->execute($batchParams);

                        $batchValues = [];
                        $batchParams = [];
                        $counter = 0;
                    }
                }
            }
            unset($rows);
            unset($xlsx);
        }

        if (!empty($batchValues)) {
            $sql = "INSERT INTO excel_records (user_id, record_data) VALUES " . implode(',', $batchValues);
            $stmt = $pdo->prepare($sql);
            $stmt->execute($batchParams);
        }

        if ($pdo->inTransaction()) {
            $pdo->commit();
        }

        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => true,
                'count' => $insertedCount,
                'mode' => $importMode,
                'msg' => "Successfully imported $insertedCount rows."
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        header("Location: index.php?status=success&count=$insertedCount&mode=" . urlencode($importMode));
        exit;

    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $respondError('Error during import: ' . $e->getMessage());
    }
} else {
    header('Location: index.php');
    exit;
}
