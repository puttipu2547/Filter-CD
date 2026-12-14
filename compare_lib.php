<?php
// compare_lib.php - ฟังก์ชันของหน้า Compare: ตรวจคอลัมน์ / สร้างเงื่อนไขกรอง / สรุปไขว้ (Pivot)
// ทุกฟังก์ชันที่ต่อชื่อคอลัมน์ลง SQL ต้องผ่าน fc_valid_col() ก่อนเสมอ (กัน SQL Injection)

// รายชื่อคอลัมน์ของผู้ใช้ [column_key => column_label] เรียงตามลำดับคอลัมน์
function fc_user_columns(PDO $pdo, int $uid): array {
    $stmt = $pdo->prepare("SELECT column_key, column_label FROM excel_schema WHERE user_id = :uid ORDER BY col_order ASC, id ASC");
    $stmt->execute([':uid' => $uid]);
    $cols = [];
    foreach ($stmt->fetchAll() as $r) {
        $cols[$r['column_key']] = $r['column_label'];
    }
    return $cols;
}

// คอลัมน์ต้องเป็นของผู้ใช้จริง และมีแค่ตัวอักษร/ตัวเลข/_ (ปลอดภัยต่อการต่อลง SQL)
function fc_valid_col(array $cols, string $key): bool {
    return $key !== '' && isset($cols[$key]) && preg_match('/^[A-Za-z0-9_]+$/', $key) === 1;
}

function fc_json_field(string $key): string {
    return "JSON_UNQUOTE(JSON_EXTRACT(record_data, '$.\"$key\"'))";
}

// แปลง syntax ตัวกรอง (คำ, OR, AND, NOT/!, START/^) เป็น SQL — คืน '' ถ้าไม่มีเงื่อนไข
function fc_condition_sql(string $key, string $raw, array &$params, int &$counter): string {
    $raw = trim($raw);
    if ($raw === '') return '';
    $field = fc_json_field($key);
    $orClauses = [];
    foreach (preg_split('/\s+OR\s+/i', $raw) as $orPart) {
        $andClauses = [];
        foreach (preg_split('/\s+AND\s+/i', trim($orPart)) as $part) {
            $part = trim($part);
            if ($part === '') continue;
            $isNot = (bool)preg_match('/^(NOT\s+|!\s*)/i', $part);
            if ($isNot) $part = trim(preg_replace('/^(NOT\s+|!\s*)/i', '', $part));
            $isStart = (bool)preg_match('/^(START\s+|\^\s*)/i', $part);
            if ($isStart) $part = trim(preg_replace('/^(START\s+|\^\s*)/i', '', $part));
            if ($part === '') continue;

            $p = ':fc_' . (++$counter);
            $params[$p] = $isStart ? "$part%" : "%$part%";
            $andClauses[] = $isNot ? "($field NOT LIKE $p OR $field IS NULL)" : "($field LIKE $p)";
        }
        if ($andClauses) $orClauses[] = '(' . implode(' AND ', $andClauses) . ')';
    }
    return $orClauses ? '(' . implode(' OR ', $orClauses) . ')' : '';
}

// WHERE พื้นฐาน + ตัวกรองแบบเดียวกับตารางหลัก (search และ f[col])
function fc_base_where(int $uid, array $cols, string $search, array $filters, array &$params): array {
    $where = ['user_id = :fc_uid', '(is_deleted = 0 OR is_deleted IS NULL)'];
    $params[':fc_uid'] = $uid;
    $counter = 0;
    if (trim($search) !== '') {
        $where[] = 'record_data LIKE :fc_search';
        $params[':fc_search'] = '%' . trim($search) . '%';
    }
    foreach ($filters as $k => $raw) {
        if (!is_string($raw) || !fc_valid_col($cols, (string)$k)) continue;
        $sql = fc_condition_sql((string)$k, $raw, $params, $counter);
        if ($sql !== '') $where[] = $sql;
    }
    return $where;
}

function fc_is_numeric_label($v): bool {
    return $v !== null && $v !== '' && is_numeric(str_replace(',', '', (string)$v));
}

/**
 * สรุปไขว้: นับ (และรวม/เฉลี่ยคอลัมน์ตัวเลข) แยกตามค่าของ rowCol และ seriesCol
 * คืนโครงสร้างที่หน้าเว็บนำไปแสดงเป็น ตาราง + กราฟ ได้ทันที
 */
function fc_pivot(PDO $pdo, array $where, array $params, string $rowCol, string $seriesCol = '', string $measureCol = '', int $topRows = 20, int $topSeries = 8): array {
    $rowF = "TRIM(" . fc_json_field($rowCol) . ")";
    $serF = $seriesCol !== '' ? "TRIM(" . fc_json_field($seriesCol) . ")" : "''";
    $numF = $measureCol !== ''
        ? "CASE WHEN REPLACE(TRIM(" . fc_json_field($measureCol) . "), ',', '') REGEXP '^-?[0-9]+(\\\\.[0-9]+)?$' THEN CAST(REPLACE(TRIM(" . fc_json_field($measureCol) . "), ',', '') AS DECIMAL(20,4)) END"
        : "NULL";

    $sql = "SELECT r, s, COUNT(*) AS cnt, SUM(num) AS sm, COUNT(num) AS ncnt
            FROM (SELECT $rowF AS r, $serF AS s, $numF AS num FROM excel_records WHERE " . implode(' AND ', $where) . ") t
            GROUP BY r, s";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $empty = '(ว่าง)';
    $cells = [];      // [row][series] => [count, sum, n]
    $rowTot = [];
    $serTot = [];
    foreach ($stmt->fetchAll() as $r) {
        $rk = ($r['r'] === null || $r['r'] === '' || $r['r'] === 'null') ? $empty : $r['r'];
        $sk = ($r['s'] === null || $r['s'] === '' || $r['s'] === 'null') ? $empty : $r['s'];
        $c = [(int)$r['cnt'], (float)$r['sm'], (int)$r['ncnt']];
        $cells[$rk][$sk] = fc_add($cells[$rk][$sk] ?? null, $c);
        $rowTot[$rk] = fc_add($rowTot[$rk] ?? null, $c);
        $serTot[$sk] = fc_add($serTot[$sk] ?? null, $c);
    }

    // ถ้าค่าในแถวเป็นตัวเลขทั้งหมด (เช่น ปี) ให้เรียงจากน้อยไปมากและคำนวณการเปลี่ยนแปลงเทียบแถวก่อนหน้า
    $realRows = array_filter(array_keys($rowTot), fn($k) => $k !== $empty);
    $ordered = count($realRows) > 1 && count(array_filter($realRows, 'fc_is_numeric_label')) === count($realRows);
    $rowKeys = fc_rank_keys($rowTot, $ordered, $empty);
    $serKeys = fc_rank_keys($serTot, count(array_filter(array_keys($serTot), fn($k) => $k !== $empty && !fc_is_numeric_label($k))) === 0, $empty);

    [$rowKeys, $rowOther] = fc_split_top($rowKeys, $ordered ? 60 : $topRows);
    [$serKeys, $serOther] = fc_split_top($serKeys, $topSeries);

    $series = [];
    // kind: value = ค่าจริง, empty = ค่าว่าง, other = รวมค่าที่เหลือ (n = จำนวนค่าที่ถูกรวม) — หน้าเว็บใช้แปลภาษา
    foreach ($serKeys as $sk) $series[] = ['label' => $sk, 'value' => $sk === $empty ? null : $sk, 'kind' => $sk === $empty ? 'empty' : 'value'];
    if ($serOther) $series[] = ['label' => 'อื่นๆ (' . count($serOther) . ' ค่า)', 'value' => null, 'kind' => 'other', 'n' => count($serOther)];

    $buildRow = function (array $rks, string $label, $value, string $kind = 'value', int $n = 0) use ($cells, $serKeys, $serOther) {
        $out = [];
        foreach ($serKeys as $sk) {
            $acc = null;
            foreach ($rks as $rk) $acc = fc_add($acc, $cells[$rk][$sk] ?? null);
            $out[] = $acc ?? [0, 0, 0];
        }
        if ($serOther) {
            $acc = null;
            foreach ($rks as $rk) foreach ($serOther as $sk) $acc = fc_add($acc, $cells[$rk][$sk] ?? null);
            $out[] = $acc ?? [0, 0, 0];
        }
        $tot = null;
        foreach ($out as $c) $tot = fc_add($tot, $c);
        return ['label' => $label, 'value' => $value, 'kind' => $kind, 'n' => $n, 'cells' => $out, 'total' => $tot ?? [0, 0, 0]];
    };

    $rows = [];
    foreach ($rowKeys as $rk) $rows[] = $buildRow([$rk], $rk, $rk === $empty ? null : $rk, $rk === $empty ? 'empty' : 'value');
    if ($rowOther) $rows[] = $buildRow($rowOther, 'อื่นๆ (' . count($rowOther) . ' ค่า)', null, 'other', count($rowOther));

    $grand = $buildRow(array_merge($rowKeys, $rowOther), 'รวม', null);

    return [
        'ordered' => $ordered,
        'series' => $series,
        'rows' => $rows,
        'grand' => $grand,
    ];
}

function fc_add($a, $b) {
    if ($b === null) return $a;
    if ($a === null) return $b;
    return [$a[0] + $b[0], $a[1] + $b[1], $a[2] + $b[2]];
}

// เรียงคีย์: แบบตัวเลขน้อยไปมาก หรือ ตามจำนวนมากไปน้อย; ค่าว่างไว้ท้ายสุด
function fc_rank_keys(array $totals, bool $numericAsc, string $empty): array {
    $keys = array_filter(array_keys($totals), fn($k) => $k !== $empty);
    usort($keys, $numericAsc
        ? fn($a, $b) => (float)str_replace(',', '', $a) <=> (float)str_replace(',', '', $b)
        : fn($a, $b) => [$totals[$b][0], (string)$a] <=> [$totals[$a][0], (string)$b]);
    if (isset($totals[$empty])) $keys[] = $empty;
    return array_values(array_map('strval', $keys));
}

function fc_split_top(array $keys, int $n): array {
    if (count($keys) <= $n) return [$keys, []];
    return [array_slice($keys, 0, $n), array_slice($keys, $n)];
}
