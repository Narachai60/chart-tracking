<?php
// api/chart_delete.php - ลบรายการชาร์ทผู้ป่วยใน
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/app_helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonError('Method not allowed', 405);
}

requireApiLogin();
requireWriteRole(true);
requireCsrf(true);

header('Content-Type: application/json; charset=utf-8');

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) {
    jsonError('ไม่พบรหัสรายการ', 400);
}

$db = null;

try {
    $db = getMySQLConn();
    $db->beginTransaction();

    // ลบประวัติ log ที่เกี่ยวข้องอย่างปลอดภัย (รองรับทั้ง scan_logs และ chart_tracking_log)
    foreach (['scan_logs', 'chart_tracking_log'] as $logTable) {
        try {
            $db->prepare("DELETE FROM {$logTable} WHERE chart_id = ?")->execute([$id]);
        } catch (\Throwable $logEx) {
            error_log("[chart_delete:{$logTable}] " . $logEx->getMessage());
        }
    }

    $delStmt = $db->prepare('DELETE FROM chart_tracking WHERE id = ?');
    $delStmt->execute([$id]);

    if ($delStmt->rowCount() === 0) {
        $db->rollBack();
        jsonError('ไม่พบรายการชาร์ทที่ต้องการลบ', 404);
    }

    $db->commit();

    echo json_encode([
        'success' => true,
        'message' => 'ลบข้อมูลสำเร็จ',
    ], JSON_UNESCAPED_UNICODE);

} catch (\Throwable $e) {
    if ($db instanceof PDO && $db->inTransaction()) {
        $db->rollBack();
    }
    error_log('[chart_delete] ' . $e->getMessage());
    jsonError('ไม่สามารถลบข้อมูลได้ กรุณาลองใหม่อีกครั้ง', 500);
}
