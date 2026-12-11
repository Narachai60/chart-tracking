<?php
// api/chart_delete.php
require_once '../config/database.php';
requireLogin();
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed'], 405);
}

if ((currentUser()['role'] ?? '') === 'viewer') {
    jsonResponse(['success' => false, 'message' => 'ไม่มีสิทธิ์ลบข้อมูล'], 403);
}

$id = (int)($_POST['id'] ?? 0);
if (!$id) jsonResponse(['success' => false, 'message' => 'ไม่พบรหัสรายการ']);

try {
    $db = getMySQLConn();
    $db->prepare("DELETE FROM scan_logs WHERE chart_id = ?")->execute([$id]);
    $db->prepare("DELETE FROM chart_tracking WHERE id = ?")->execute([$id]);
    jsonResponse(['success' => true, 'message' => 'ลบข้อมูลสำเร็จ']);
} catch (PDOException $e) {
    jsonResponse(['success' => false, 'message' => $e->getMessage()], 500);
}
