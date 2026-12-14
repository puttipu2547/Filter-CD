<?php
// clear_data.php - ล้างข้อมูลทั้งหมดทั้ง schema และ records
require_once 'auth.php';
requireLogin();
$currentUser = getCurrentUser();
$currentUserId = (int)$currentUser['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_clear'])) {
    try {
        $delRecords = $pdo->prepare("DELETE FROM excel_records WHERE user_id = :uid");
        $delRecords->execute([':uid' => $currentUserId]);

        $delSchema = $pdo->prepare("DELETE FROM excel_schema WHERE user_id = :uid");
        $delSchema->execute([':uid' => $currentUserId]);

        header('Location: index.php?status=success_clear');
        exit;
    } catch (Exception $e) {
        header('Location: index.php?status=error&msg=' . urlencode('ไม่สามารถล้างข้อมูลได้: ' . $e->getMessage()));
        exit;
    }
} else {
    header('Location: index.php');
    exit;
}
