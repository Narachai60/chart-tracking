<?php
// api/recent_scans.php — ดึงรายการสแกนล่าสุดวันนี้
require_once '../config/database.php';
requireLogin();

header('Content-Type: application/json; charset=utf-8');

try {
    $db    = getMySQLConn();
    $limit = intval($_GET['limit'] ?? 50);

    $stmt = $db->prepare(
        "SELECT
             ct.id,
             ct.an,
             ct.hn,
             ct.patient_name,
             ct.chart_status,
             ct.action_type,
             ct.doctor_name_text,
             TIME_FORMAT(ct.created_at, '%H:%i') AS created_at
         FROM chart_tracking ct
         WHERE DATE(ct.created_at) = CURDATE()
         ORDER BY ct.created_at DESC
         LIMIT :limit"
    );
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(['success' => true, 'data' => $rows]);

} catch (PDOException $e) {
    error_log('[recent_scans] ' . $e->getMessage());
    echo json_encode(['success' => false, 'data' => [], 'message' => 'ดึงข้อมูลไม่สำเร็จ']);
}
