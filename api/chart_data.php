<?php
// api/chart_data.php - ส่งข้อมูลชาร์ทให้ DataTable (Server-Side Processing)
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/app_helpers.php';

requireApiLogin();
header('Content-Type: application/json; charset=utf-8');

$isServerSide = isset($_GET['draw']);
$draw         = (int)($_GET['draw'] ?? 1);
$start        = max(0, (int)($_GET['start'] ?? 0));
$lengthRaw    = (int)($_GET['length'] ?? ($isServerSide ? 25 : 200));
$length       = $lengthRaw === -1 ? 1000 : max(1, min(500, $lengthRaw));
$searchVal    = trim((string)($_GET['search']['value'] ?? ''));

$month    = (int)($_GET['month'] ?? 0);
$yearRaw  = (int)($_GET['year'] ?? 0);
$doctorId = (int)($_GET['doctor_id'] ?? 0);
$doctor   = trim((string)($_GET['doctor'] ?? ''));
$status   = trim((string)($_GET['status'] ?? ''));
$overdue  = trim((string)($_GET['overdue'] ?? ''));

// Whitelisted ORDER BY columns matching chart_list.php DataTables column indices
$orderableColumns = [
    0  => 'c.id',
    1  => 'c.an',
    2  => 'c.hn',
    3  => 'c.patient_name',
    4  => 'c.admit_date',
    5  => 'c.discharge_date',
    6  => 'c.doctor_name_text',
    7  => 'c.chart_received_date',
    8  => 'c.sent_to_doctor_date',
    9  => 'doctor_due_date',
    10 => 'c.doctor_received_date',
    11 => 'doctor_overdue_days',
    12 => 'c.sent_to_audit_date',
    13 => 'audit_due_date',
    14 => 'c.audit_received_date',
    15 => 'audit_overdue_days',
    16 => 'c.chart_status',
];

$orderColIdx = isset($_GET['order'][0]['column']) ? (int)$_GET['order'][0]['column'] : -1;
$orderDirRaw = strtoupper(trim((string)($_GET['order'][0]['dir'] ?? 'DESC')));
$orderDir    = $orderDirRaw === 'ASC' ? 'ASC' : 'DESC';

if (isset($orderableColumns[$orderColIdx])) {
    $orderSQL = $orderableColumns[$orderColIdx] . ' ' . $orderDir . ', c.id DESC';
} else {
    $orderSQL = 'c.discharge_date DESC, c.created_at DESC';
}

try {
    $db = getMySQLConn();

    $where  = [];
    $params = [];

    if ($month >= 1 && $month <= 12) {
        $where[]  = 'c.discharge_month = ?';
        $params[] = $month;
    }
    if ($yearRaw > 0) {
        $where[]  = 'c.discharge_year = ?';
        $params[] = beToCeYear($yearRaw);
    }
    if ($doctorId > 0) {
        $where[]  = 'c.doctor_id = ?';
        $params[] = $doctorId;
    } elseif ($doctor !== '') {
        $where[]  = 'c.doctor_name_text LIKE ?';
        $params[] = "%{$doctor}%";
    }
    if ($status !== '') {
        $where[]  = 'c.chart_status = ?';
        $params[] = $status;
    }
    if ($overdue !== '') {
        if ($overdue === 'audit') {
            $where[] = '(c.sent_to_audit_date IS NOT NULL AND DATEDIFF(IFNULL(c.audit_received_date, CURDATE()), DATE_ADD(c.sent_to_audit_date, INTERVAL 5 DAY)) > 0)';
        } elseif ($overdue === 'any') {
            $where[] = '((c.sent_to_doctor_date IS NOT NULL AND DATEDIFF(IFNULL(c.doctor_received_date, CURDATE()), DATE_ADD(c.sent_to_doctor_date, INTERVAL 7 DAY)) > 0) OR (c.sent_to_audit_date IS NOT NULL AND DATEDIFF(IFNULL(c.audit_received_date, CURDATE()), DATE_ADD(c.sent_to_audit_date, INTERVAL 5 DAY)) > 0))';
        } elseif ($overdue === '1' || $overdue === 'doctor' || $overdue === 'true') {
            $where[] = '(c.sent_to_doctor_date IS NOT NULL AND DATEDIFF(IFNULL(c.doctor_received_date, CURDATE()), DATE_ADD(c.sent_to_doctor_date, INTERVAL 7 DAY)) > 0)';
        }
    }

    if ($searchVal !== '') {
        $where[] = '(c.an LIKE ? OR c.hn LIKE ? OR c.patient_name LIKE ? OR c.doctor_name_text LIKE ? OR c.chart_status LIKE ?)';
        $like = "%{$searchVal}%";
        array_push($params, $like, $like, $like, $like, $like);
    }

    $whereSQL = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    // 1. Total count (unfiltered)
    $recordsTotal = (int)$db->query('SELECT COUNT(*) FROM chart_tracking')->fetchColumn();

    // 2. Filtered count
    if ($whereSQL === '') {
        $recordsFiltered = $recordsTotal;
    } else {
        $cntStmt = $db->prepare("SELECT COUNT(*) FROM chart_tracking c {$whereSQL}");
        $cntStmt->execute($params);
        $recordsFiltered = (int)$cntStmt->fetchColumn();
    }

    // 3. Page data (standardized SLA: sent_to_doctor_date + 7d, sent_to_audit_date + 5d)
    $sql = "SELECT
                c.id,
                c.an,
                c.hn,
                c.patient_name,
                c.admit_date,
                c.discharge_date,
                c.ward,
                c.doctor_id,
                c.doctor_name_text,
                c.chart_received_date,
                c.sent_to_doctor_date,
                DATE_ADD(c.sent_to_doctor_date, INTERVAL 7 DAY) AS doctor_due_date,
                c.doctor_received_date,
                CASE
                    WHEN c.sent_to_doctor_date IS NOT NULL
                    THEN DATEDIFF(
                        IFNULL(c.doctor_received_date, CURDATE()),
                        DATE_ADD(c.sent_to_doctor_date, INTERVAL 7 DAY)
                    )
                    ELSE NULL
                END AS doctor_overdue_days,
                c.sent_to_audit_date,
                DATE_ADD(c.sent_to_audit_date, INTERVAL 5 DAY) AS audit_due_date,
                c.audit_received_date,
                CASE
                    WHEN c.sent_to_audit_date IS NOT NULL
                    THEN DATEDIFF(
                        IFNULL(c.audit_received_date, CURDATE()),
                        DATE_ADD(c.sent_to_audit_date, INTERVAL 5 DAY)
                    )
                    ELSE NULL
                END AS audit_overdue_days,
                c.chart_status,
                c.action_type,
                c.note
            FROM chart_tracking c
            {$whereSQL}
            ORDER BY {$orderSQL}
            LIMIT ? OFFSET ?";

    $stmt = $db->prepare($sql);
    $bindIdx = 1;
    foreach ($params as $p) {
        $stmt->bindValue($bindIdx++, $p);
    }
    $stmt->bindValue($bindIdx++, $length, PDO::PARAM_INT);
    $stmt->bindValue($bindIdx++, $start, PDO::PARAM_INT);
    $stmt->execute();

    $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $dateCols = [
        'admit_date',
        'discharge_date',
        'chart_received_date',
        'sent_to_doctor_date',
        'doctor_due_date',
        'doctor_received_date',
        'sent_to_audit_date',
        'audit_due_date',
        'audit_received_date',
    ];

    foreach ($data as &$row) {
        $row['id']        = (int)$row['id'];
        $row['doctor_id'] = isset($row['doctor_id']) ? (int)$row['doctor_id'] : null;

        foreach ($dateCols as $col) {
            $row[$col] = !empty($row[$col]) ? formatThaiDate((string)$row[$col], '') : '';
        }

        $row['doctor_overdue_days'] = $row['doctor_overdue_days'] !== null ? (int)$row['doctor_overdue_days'] : '';
        $row['audit_overdue_days']  = $row['audit_overdue_days']  !== null ? (int)$row['audit_overdue_days']  : '';
    }
    unset($row);

    echo json_encode([
        'draw'            => $draw,
        'recordsTotal'    => $recordsTotal,
        'recordsFiltered' => $recordsFiltered,
        'data'            => $data,
    ], JSON_UNESCAPED_UNICODE);

} catch (\Throwable $e) {
    error_log('[chart_data] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'draw'            => $draw,
        'recordsTotal'    => 0,
        'recordsFiltered' => 0,
        'data'            => [],
        'error'           => 'ไม่สามารถโหลดข้อมูลชาร์ทได้',
    ], JSON_UNESCAPED_UNICODE);
}
