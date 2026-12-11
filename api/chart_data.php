<?php
// api/chart_data.php - ส่งข้อมูลชาร์ทให้ DataTable
require_once '../config/database.php';
requireLogin();
header('Content-Type: application/json; charset=utf-8');

$month  = $_GET['month']  ?? '';
$doctor = $_GET['doctor'] ?? '';
$status = $_GET['status'] ?? '';

try {
    $db = getMySQLConn();
    $where = [];
    $params = [];

    if ($month)  { $where[] = 'c.discharge_month = ?';     $params[] = $month; }
    if ($doctor) { $where[] = 'c.doctor_name_text LIKE ?'; $params[] = "%{$doctor}%"; }
    if ($status) { $where[] = 'c.chart_status = ?';        $params[] = $status; }

    $whereSQL = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    $sql = "SELECT
                c.*,
                d.doctor_name,

                -- กำหนดส่งแพทย์เจ้าของไข้ (chart_received_date + 7 วัน)
                DATE_ADD(c.chart_received_date, INTERVAL 7 DAY) AS doctor_due_date,

                -- วันเกินกำหนดแพทย์เจ้าของไข้
                CASE
                    WHEN c.doctor_received_date IS NOT NULL
                    THEN DATEDIFF(c.doctor_received_date, DATE_ADD(c.chart_received_date, INTERVAL 7 DAY))
                    WHEN c.chart_received_date IS NOT NULL
                    THEN DATEDIFF(CURDATE(), DATE_ADD(c.chart_received_date, INTERVAL 7 DAY))
                    ELSE NULL
                END AS doctor_overdue_days,

                -- กำหนดส่ง Audit (sent_to_audit_date + 5 วัน)
                DATE_ADD(c.sent_to_audit_date, INTERVAL 5 DAY) AS audit_due_date,

                -- วันเกินกำหนด Audit
                CASE
                    WHEN c.audit_received_date IS NOT NULL
                    THEN DATEDIFF(c.audit_received_date, DATE_ADD(c.sent_to_audit_date, INTERVAL 5 DAY))
                    WHEN c.sent_to_audit_date IS NOT NULL
                    THEN DATEDIFF(CURDATE(), DATE_ADD(c.sent_to_audit_date, INTERVAL 5 DAY))
                    ELSE NULL
                END AS audit_overdue_days

            FROM chart_tracking c
            LEFT JOIN doctors d ON c.doctor_id = d.id
            {$whereSQL}
            ORDER BY c.discharge_date DESC, c.created_at DESC";

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $data = $stmt->fetchAll();

    // Format dates
    foreach ($data as &$row) {
        foreach ([
            'admit_date',
            'discharge_date',
            'chart_received_date',
            'sent_to_doctor_date',
            'doctor_due_date',        // คำนวณจาก SQL
            'doctor_received_date',
            'sent_to_audit_date',
            'audit_due_date',         // คำนวณจาก SQL
            'audit_received_date',
        ] as $col) {
            if (!empty($row[$col])) {
                $row[$col] = date('d/m/Y', strtotime($row[$col]));
            }
        }

        // doctor_overdue_days และ audit_overdue_days เป็นตัวเลข ไม่ต้อง format
        // แต่ถ้า null ให้เป็น empty string เพื่อให้ JS แสดง '-'
        $row['doctor_overdue_days'] = $row['doctor_overdue_days'] ?? '';
        $row['audit_overdue_days']  = $row['audit_overdue_days']  ?? '';
    }

    echo json_encode(['data' => $data], JSON_UNESCAPED_UNICODE);

} catch (PDOException $e) {
    echo json_encode(['data' => [], 'error' => $e->getMessage()]);
}
