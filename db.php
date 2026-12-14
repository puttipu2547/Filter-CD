<?php
// db.php - ไฟล์เชื่อมต่อฐานข้อมูล MySQL ด้วย PDO
date_default_timezone_set('Asia/Bangkok');

$host = 'localhost';
$dbname = 'avs';
$username = 'avs';
$password = 'avsDeep2547$'; // ปรับตามรหัสผ่าน MySQL ของคุณ (เช่น ใน XAMPP ค่าเริ่มต้นมักว่างเปล่า)

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    // กำหนด Timezone ของ MySQL ให้เป็นเวลาประเทศไทย (+07:00) เสมอ
    $pdo->exec("SET time_zone = '+07:00';");
} catch (PDOException $e) {
    // ใน prototype แสดง error เพื่อให้ debug ง่าย
    die("เชื่อมต่อฐานข้อมูลไม่สำเร็จ: " . $e->getMessage());
}
