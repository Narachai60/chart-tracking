<?php
// api/recent_scans.php — ดึงรายการสแกนล่าสุดวันนี้ (สร้างใหม่หรืออัปเดตวันนี้)
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/app_helpers.php';

requireApiLogin();
header('Content-Type: application/json; charset=utf-8');

try {
    $db    = getMySQLConn();
    $limit = max(1, min(200, (int)($_GET['limit'] ?? 50)));

    $stmt = $db->prepare(
        "SELECT
             ct.id,
             ct.an,
             ct.hn,
             ct.patient_name,
             ct.chart_status,
             ct.action_type,
             ct.doctor_name_text,
             TIME_FORMAT(COALESCE(ct.updated_at, ct.created_at), '%H:%i') AS created_at
         FROM chart_tracking ct
         WHERE (ct.updated_at >= CURDATE() AND ct.updated_at < CURDATE() + INTERVAL 1 DAY)
            OR (ct.created_at >= CURDATE() AND ct.created_at < CURDATE() + INTERVAL 1 DAY)
         ORDER BY COALESCE(ct.updated_at, ct.created_at) DESC
         LIMIT :limit"
    );
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(['success' => true, 'data' => $rows], JSON_UNESCAPED_UNICODE);

} catch (\Throwable $e) {
    error_log('[recent_scans] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'data'    => [],
        'message' => 'ดึงข้อมูลไม่สำเร็จ',
    ], JSON_UNESCAPED_UNICODE);
}
