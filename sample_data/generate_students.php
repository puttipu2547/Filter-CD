<?php
// สร้างชุดข้อมูลนักศึกษาจำลองสำหรับทดสอบ (ข้อมูลปลอมทั้งหมด, สุ่มแบบกำหนด seed ให้ได้ผลเหมือนเดิมทุกครั้ง)
// ใช้: php sample_data/generate_students.php > sample_data/students_test.csv
mt_srand(2547);

$pick = function (array $weighted) {
    $total = array_sum($weighted);
    $r = mt_rand(1, $total);
    foreach ($weighted as $k => $w) {
        if (($r -= $w) <= 0) return $k;
    }
    return array_key_first($weighted);
};

// จำนวนนักศึกษาใหม่ต่อปี (ตั้งใจให้มีขึ้นมีลง เพื่อทดสอบ "ปีไหนเพิ่ม/ลด")
$perYear = [2564 => 70, 2565 => 95, 2566 => 88, 2567 => 130, 2568 => 165];

$nationalities = ['จีน' => 45, 'เมียนมา' => 15, 'ลาว' => 12, 'กัมพูชา' => 8, 'เวียดนาม' => 10, 'อินโดนีเซีย' => 5, 'ภูฏาน' => 3, 'เนปาล' => 2];
$levels = ['ปริญญาตรี' => 55, 'ปริญญาโท' => 30, 'ปริญญาเอก' => 15];
$faculties = [
    'บริหารธุรกิจ' => ['สาขาวิชาการจัดการ', 'สาขาวิชาการตลาด', 'สาขาวิชาการบัญชี'],
    'วิศวกรรมศาสตร์' => ['สาขาวิชาวิศวกรรมคอมพิวเตอร์', 'สาขาวิชาวิศวกรรมโยธา'],
    'ศิลปศาสตร์' => ['สาขาวิชาภาษาไทย', 'สาขาวิชาภาษาอังกฤษ'],
    'ครุศาสตร์' => ['สาขาวิชาการบริหารการศึกษา', 'สาขาวิชาหลักสูตรและการสอน'],
];
$facultyWeights = ['บริหารธุรกิจ' => 40, 'วิศวกรรมศาสตร์' => 20, 'ศิลปศาสตร์' => 25, 'ครุศาสตร์' => 15];
$fees = ['ปริญญาตรี' => 35000, 'ปริญญาโท' => 60000, 'ปริญญาเอก' => 90000];
$first = ['WEI', 'LI', 'MIN', 'AUNG', 'SOK', 'MAI', 'TRAN', 'DORJI', 'SITA', 'HUA', 'JING', 'KYAW', 'NGUYEN', 'PHONE', 'DEWI', 'YAN', 'BO', 'LAN', 'CHEN', 'THU'];
$last = ['WANG', 'ZHANG', 'LIU', 'HTET', 'CHAN', 'PHAM', 'VONG', 'SHARMA', 'TSHERING', 'ZHAO', 'SUN', 'NAING', 'LE', 'SARI', 'XU', 'HE', 'MA', 'KHAM', 'LIN', 'HO'];

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM ให้ Excel เปิดภาษาไทยได้
fputcsv($out, ['รหัสนักศึกษา', 'คำนำหน้า', 'ชื่อ', 'นามสกุล', 'สัญชาติ', 'ปีที่เข้า', 'ภาคที่เข้า', 'ระดับ', 'คณะ', 'สาขา', 'GPAX', 'ค่าเทอม (บาท)', 'ยอดที่ชำระ (บาท)', 'สถานะการชำระ', 'วันที่ชำระ', 'สถานะ']);

foreach ($perYear as $year => $n) {
    $age = 2568 - $year; // ปีที่อยู่มาแล้ว: ยิ่งเก่ายิ่งจ่ายครบ/จบมากขึ้น
    for ($i = 1; $i <= $n; $i++) {
        $level = $pick($levels);
        $fac = $pick($facultyWeights);
        $major = $faculties[$fac][mt_rand(0, count($faculties[$fac]) - 1)];
        $fee = $fees[$level];

        $payStatus = $pick([
            'ชำระแล้ว' => 60 + $age * 8,
            'ค้างชำระ' => max(4, 25 - $age * 5),
            'ชำระบางส่วน' => max(3, 15 - $age * 3),
        ]);
        $paid = $payStatus === 'ชำระแล้ว' ? $fee : ($payStatus === 'ค้างชำระ' ? 0 : (int)(round($fee * mt_rand(20, 70) / 100 / 1000) * 1000));
        $payDate = $paid > 0 ? mt_rand(1, 28) . '/' . mt_rand(6, 9) . '/2568' : '';

        $status = $age >= 3 ? $pick(['กำลังศึกษา' => 30, 'สำเร็จการศึกษา' => 55, 'พักการศึกษา' => 8, 'พ้นสภาพ' => 7])
                            : $pick(['กำลังศึกษา' => 90, 'พักการศึกษา' => 6, 'พ้นสภาพ' => 4]);

        $isMale = mt_rand(0, 1) === 1;
        fputcsv($out, [
            substr((string)$year, 2, 2) . '258' . sprintf('%04d', $i),
            $isMale ? 'MR.' : 'MS.',
            $first[mt_rand(0, count($first) - 1)],
            $last[mt_rand(0, count($last) - 1)],
            $pick($nationalities),
            $year,
            $pick(['1' => 70, '2' => 30]),
            $level,
            $fac,
            $major,
            number_format(mt_rand(200, 400) / 100, 2),
            $fee,
            $paid,
            $payStatus,
            $payDate,
            $status,
        ]);
    }
}
