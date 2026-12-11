<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
// api/dashboard_data.php
// ส่งข้อมูล JSON สำหรับ Dashboard ทุก widget
require_once '../config/database.php';
requireLogin();
header('Content-Type: application/json; charset=utf-8');

$type     = $_GET['type'] ?? 'all';
$month    = (int)($_GET['month'] ?? 0);   // 0 = ทุกเดือน
$year     = (int)($_GET['year'] ?? date('Y'));
$dateFrom = trim((string)($_GET['date_from'] ?? ''));
$dateTo   = trim((string)($_GET['date_to'] ?? ''));

$db = getMySQLConn();

try {

// ── WHERE helpers ────────────────────────────────────────────────────────────
// โหมดไตรมาส/ช่วงวันที่จากหน้า Dashboard จะส่ง date_from และ date_to มา
// ถ้าไม่มีช่วงวันที่ จึงค่อยย้อนกลับไปใช้ month/year แบบรายเดือนเดิม
$isValidDate = static function (string $value): bool {
    if ($value === '') return true;
    $dt = DateTime::createFromFormat('!Y-m-d', $value);
    return $dt !== false && $dt->format('Y-m-d') === $value;
};

if (!$isValidDate($dateFrom) || !$isValidDate($dateTo)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'รูปแบบวันที่ไม่ถูกต้อง ต้องเป็น YYYY-MM-DD'], JSON_UNESCAPED_UNICODE);
    exit;
}
if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'วันที่เริ่มต้นต้องไม่มากกว่าวันที่สิ้นสุด'], JSON_UNESCAPED_UNICODE);
    exit;
}

$filterParts  = [];
$filterParams = [];

if ($dateFrom !== '' || $dateTo !== '') {
    if ($dateFrom !== '') {
        $filterParts[] = 'c.discharge_date >= :date_from';
        $filterParams[':date_from'] = $dateFrom;
    }
    if ($dateTo !== '') {
        // รองรับทั้งคอลัมน์ชนิด DATE และ DATETIME โดยรวมวันสิ้นสุดทั้งวัน
        $filterParts[] = 'c.discharge_date < DATE_ADD(:date_to, INTERVAL 1 DAY)';
        $filterParams[':date_to'] = $dateTo;
    }
} else {
    if ($month > 0) {
        $filterParts[] = 'c.discharge_month = :month';
        $filterParams[':month'] = $month;
    }
    $filterParts[] = 'c.discharge_year = :year';
    $filterParams[':year'] = $year;
}

$whereFiltered = $filterParts ? 'WHERE ' . implode(' AND ', $filterParts) : '';
$whereDoctor   = $whereFiltered
    . ($whereFiltered ? ' AND ' : 'WHERE ')
    . "c.doctor_name_text IS NOT NULL AND c.doctor_name_text != ''";

$months_th = ['','ม.ค.','ก.พ.','มี.ค.','เม.ย.','พ.ค.','มิ.ย.',
              'ก.ค.','ส.ค.','ก.ย.','ต.ค.','พ.ย.','ธ.ค.'];

// ── 1. METRIC CARDS ──────────────────────────────────────────────────────────
$mStmt = $db->prepare("
SELECT
    COUNT(*) AS total,

    -- doctor: <= 7 วัน = ทันเวลา
    SUM(
        CASE 
            WHEN c.sent_to_doctor_date IS NOT NULL
             AND DATEDIFF(
                    IFNULL(c.doctor_received_date, CURDATE()),
                    c.sent_to_doctor_date
                 ) <= 7
            THEN 1 ELSE 0
        END
    ) AS ontime_doc,

    SUM(
        CASE 
            WHEN c.sent_to_doctor_date IS NOT NULL
             AND DATEDIFF(
                    IFNULL(c.doctor_received_date, CURDATE()),
                    c.sent_to_doctor_date
                 ) > 7
            THEN 1 ELSE 0
        END
    ) AS overdue_doc,

    -- audit: <= 5 วัน = ทันเวลา
    SUM(
        CASE 
            WHEN c.sent_to_audit_date IS NOT NULL
             AND DATEDIFF(
                    IFNULL(c.audit_received_date, CURDATE()),
                    c.sent_to_audit_date
                 ) <= 5
            THEN 1 ELSE 0
        END
    ) AS ontime_audit,

    SUM(
        CASE 
            WHEN c.sent_to_audit_date IS NOT NULL
             AND DATEDIFF(
                    IFNULL(c.audit_received_date, CURDATE()),
                    c.sent_to_audit_date
                 ) > 5
            THEN 1 ELSE 0
        END
    ) AS overdue_audit,

    SUM(
        CASE 
            WHEN c.sent_to_doctor_date IS NOT NULL 
             AND c.doctor_received_date IS NULL
            THEN 1 ELSE 0
        END
    ) AS waiting_doc,

    SUM(
        CASE 
            WHEN c.sent_to_audit_date IS NOT NULL 
             AND c.audit_received_date IS NULL
            THEN 1 ELSE 0
        END
    ) AS waiting_audit,

    SUM(CASE WHEN c.chart_status = 'เสร็จสิ้นกระบวนการ' THEN 1 ELSE 0 END) AS completed,
    SUM(CASE WHEN c.chart_status = 'รอดำเนินการ' THEN 1 ELSE 0 END) AS pending,
    SUM(CASE WHEN c.chart_status = 'ส่งเคลมแล้ว' THEN 1 ELSE 0 END) AS claimed,
    SUM(CASE WHEN c.chart_status = 'รอส่งเคลม' THEN 1 ELSE 0 END) AS wait_claim,

    ROUND(AVG(
        CASE 
            WHEN c.sent_to_doctor_date IS NOT NULL
            THEN DATEDIFF(
                IFNULL(c.doctor_received_date, CURDATE()),
                c.sent_to_doctor_date
            )
        END
    ),1) AS avg_doc_days,

    ROUND(AVG(
        CASE 
            WHEN c.sent_to_audit_date IS NOT NULL
            THEN DATEDIFF(
                IFNULL(c.audit_received_date, CURDATE()),
                c.sent_to_audit_date
            )
        END
    ),1) AS avg_audit_days

FROM chart_tracking c
{$whereDoctor}
");
$mStmt->execute($filterParams);
$metrics = $mStmt->fetch(PDO::FETCH_ASSOC);

$total      = (int)($metrics['total']       ?? 0);
$ontimeDoc  = (int)($metrics['ontime_doc']  ?? 0);
$overdueDoc = (int)($metrics['overdue_doc'] ?? 0);
$completed  = (int)($metrics['completed']   ?? 0);

$metrics['total']         = $total;
$metrics['ontime_doc']    = $ontimeDoc;
$metrics['overdue_doc']   = $overdueDoc;
$metrics['ontime_audit']  = (int)($metrics['ontime_audit']  ?? 0);
$metrics['overdue_audit'] = (int)($metrics['overdue_audit'] ?? 0);
$metrics['waiting_doc']   = (int)($metrics['waiting_doc']   ?? 0);
$metrics['waiting_audit'] = (int)($metrics['waiting_audit'] ?? 0);
$metrics['completed']     = $completed;
$metrics['pending']       = (int)($metrics['pending']    ?? 0);
$metrics['claimed']       = (int)($metrics['claimed']    ?? 0);
$metrics['wait_claim']    = (int)($metrics['wait_claim'] ?? 0);
$metrics['avg_doc_days']  = round((float)($metrics['avg_doc_days']   ?? 0), 1);
$metrics['avg_audit_days']= round((float)($metrics['avg_audit_days'] ?? 0), 1);
$metrics['pct_ontime']    = $total > 0 ? round($ontimeDoc / $total * 100, 1) : 0;
$metrics['pct_done']      = $total > 0 ? round($completed / $total * 100, 1) : 0;
$metrics['reach_target']  = $metrics['pct_ontime'] >= 95;

if ($type === 'metrics') {
    echo json_encode(['success'=>true,'data'=>$metrics], JSON_UNESCAPED_UNICODE);
    exit;
}

// ── 2. DOCTOR SUMMARY (table + bar) ─────────────────────────────────────────
$dStmt = $db->prepare("
    SELECT
        c.doctor_name_text AS doctor,
        COUNT(*) AS total,

        -- doctor: <= 7 วัน = ทันเวลา
        SUM(
            CASE 
                WHEN c.sent_to_doctor_date IS NOT NULL
                 AND DATEDIFF(
                        IFNULL(c.doctor_received_date, CURDATE()),
                        c.sent_to_doctor_date
                     ) <= 7
                THEN 1 ELSE 0
            END
        ) AS ontime_doc,

        SUM(
            CASE 
                WHEN c.sent_to_doctor_date IS NOT NULL
                 AND DATEDIFF(
                        IFNULL(c.doctor_received_date, CURDATE()),
                        c.sent_to_doctor_date
                     ) > 7
                THEN 1 ELSE 0
            END
        ) AS overdue_doc,

        -- audit: <= 5 วัน = ทันเวลา
        SUM(
            CASE 
                WHEN c.sent_to_audit_date IS NOT NULL
                 AND DATEDIFF(
                        IFNULL(c.audit_received_date, CURDATE()),
                        c.sent_to_audit_date
                     ) <= 5
                THEN 1 ELSE 0
            END
        ) AS ontime_audit,

        SUM(
            CASE 
                WHEN c.sent_to_audit_date IS NOT NULL
                 AND DATEDIFF(
                        IFNULL(c.audit_received_date, CURDATE()),
                        c.sent_to_audit_date
                     ) > 5
                THEN 1 ELSE 0
            END
        ) AS overdue_audit,

        SUM(CASE WHEN c.chart_status = 'เสร็จสิ้นกระบวนการ' THEN 1 ELSE 0 END) AS completed,
        SUM(CASE WHEN c.chart_status = 'รอดำเนินการ' THEN 1 ELSE 0 END) AS pending,
        SUM(CASE WHEN c.chart_status = 'ส่งเคลมแล้ว' THEN 1 ELSE 0 END) AS claimed,
        SUM(CASE WHEN c.chart_status = 'รอส่งเคลม' THEN 1 ELSE 0 END) AS wait_claim,

        ROUND(AVG(
            CASE 
                WHEN c.sent_to_doctor_date IS NOT NULL
                THEN DATEDIFF(
                    IFNULL(c.doctor_received_date, CURDATE()),
                    c.sent_to_doctor_date
                )
            END
        ),1) AS avg_doc_days,

        ROUND(AVG(
            CASE 
                WHEN c.sent_to_audit_date IS NOT NULL
                THEN DATEDIFF(
                    IFNULL(c.audit_received_date, CURDATE()),
                    c.sent_to_audit_date
                )
            END
        ),1) AS avg_audit_days,

        MAX(
            CASE 
                WHEN c.sent_to_doctor_date IS NOT NULL
                THEN DATEDIFF(
                    IFNULL(c.doctor_received_date, CURDATE()),
                    c.sent_to_doctor_date
                )
            END
        ) AS worst_doc_days

    FROM chart_tracking c
    {$whereDoctor}
    GROUP BY c.doctor_name_text
    ORDER BY total DESC
");
$dStmt->execute($filterParams);
$doctorRows = $dStmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($doctorRows as &$r) {
    $t = (int)$r['total'];
    $r['total']          = $t;
    $r['ontime_doc']     = (int)($r['ontime_doc']    ?? 0);
    $r['overdue_doc']    = (int)($r['overdue_doc']   ?? 0);
    $r['ontime_audit']   = (int)($r['ontime_audit']  ?? 0);
    $r['overdue_audit']  = (int)($r['overdue_audit'] ?? 0);
    $r['completed']      = (int)($r['completed']     ?? 0);
    $r['pending']        = (int)($r['pending']       ?? 0);
    $r['claimed']        = (int)($r['claimed']       ?? 0);
    $r['wait_claim']     = (int)($r['wait_claim']    ?? 0);
    $r['avg_doc_days']   = round((float)($r['avg_doc_days']   ?? 0), 1);
    $r['avg_audit_days'] = round((float)($r['avg_audit_days'] ?? 0), 1);
    $r['worst_doc_days'] = (int)($r['worst_doc_days'] ?? 0);
    $r['pct_ontime']     = $t > 0 ? round($r['ontime_doc'] / $t * 100, 1) : 0;
    $r['pct_done']       = $t > 0 ? round($r['completed']  / $t * 100, 1) : 0;
}
unset($r);

if ($type === 'doctor_table' || $type === 'bar_chart') {
    echo json_encode(['success'=>true,'data'=>$doctorRows], JSON_UNESCAPED_UNICODE);
    exit;
}

// ── 3. STATUS PIE ────────────────────────────────────────────────────────────
$pieStmt = $db->prepare("
    SELECT c.chart_status AS label, COUNT(*) AS value
    FROM chart_tracking c
    {$whereFiltered}
    GROUP BY c.chart_status
    ORDER BY value DESC
");
$pieStmt->execute($filterParams);
$pieRows = $pieStmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($pieRows as &$r) {
    $r['value'] = (int)$r['value'];
}
unset($r);

if ($type === 'status_pie') {
    echo json_encode(['success'=>true,'data'=>$pieRows], JSON_UNESCAPED_UNICODE);
    exit;
}

// ── 4. MONTHLY TREND ─────────────────────────────────────────────────────────
$trendStmt = $db->prepare("
    SELECT
        c.discharge_year  AS yr,
        c.discharge_month AS mo,
        COUNT(*)          AS total,

        SUM(
            CASE
                WHEN c.sent_to_doctor_date IS NOT NULL
                 AND DATEDIFF(IFNULL(c.doctor_received_date, CURDATE()), c.sent_to_doctor_date) > 7
                THEN 1 ELSE 0
            END
        ) AS overdue_doc,

        SUM(
            CASE
                WHEN c.sent_to_audit_date IS NOT NULL
                 AND DATEDIFF(IFNULL(c.audit_received_date, CURDATE()), c.sent_to_audit_date) > 5
                THEN 1 ELSE 0
            END
        ) AS overdue_audit,

        SUM(
            CASE
                WHEN c.sent_to_doctor_date IS NOT NULL
                 AND DATEDIFF(IFNULL(c.doctor_received_date, CURDATE()), c.sent_to_doctor_date) <= 7
                THEN 1 ELSE 0
            END
        ) AS ontime_doc,

        SUM(CASE WHEN c.chart_status = 'เสร็จสิ้นกระบวนการ' THEN 1 ELSE 0 END) AS completed,
        ROUND(
            SUM(CASE WHEN c.chart_status = 'เสร็จสิ้นกระบวนการ' THEN 1 ELSE 0 END) * 100 / COUNT(*),
            1
        ) AS pct_done

    FROM chart_tracking c
    {$whereFiltered}
    GROUP BY c.discharge_year, c.discharge_month
    ORDER BY c.discharge_year, c.discharge_month
");
$trendStmt->execute($filterParams);
$trendRows = $trendStmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($trendRows as &$r) {
    $r['label']         = $months_th[(int)$r['mo']];
    $r['total']         = (int)$r['total'];
    $r['overdue_doc']   = (int)$r['overdue_doc'];
    $r['overdue_audit'] = (int)$r['overdue_audit'];
    $r['ontime_doc']    = (int)$r['ontime_doc'];
    $r['completed']     = (int)$r['completed'];
    $r['pct_done']      = (float)$r['pct_done'];
}
unset($r);

if ($type === 'monthly_trend') {
    echo json_encode(['success'=>true,'data'=>$trendRows], JSON_UNESCAPED_UNICODE);
    exit;
}

// ── 5. AVG OVERDUE PER DOCTOR (horizontal bar) ───────────────────────────────
$avgStmt = $db->prepare("
    SELECT
        c.doctor_name_text AS doctor,

        ROUND(AVG(
            CASE 
                WHEN c.sent_to_doctor_date IS NOT NULL
                THEN DATEDIFF(
                    IFNULL(c.doctor_received_date, CURDATE()),
                    c.sent_to_doctor_date
                )
            END
        ),1) AS avg_doc,

        ROUND(AVG(
            CASE 
                WHEN c.sent_to_audit_date IS NOT NULL
                THEN DATEDIFF(
                    IFNULL(c.audit_received_date, CURDATE()),
                    c.sent_to_audit_date
                )
            END
        ),1) AS avg_audit,

        SUM(
            CASE 
                WHEN c.sent_to_doctor_date IS NOT NULL
                 AND DATEDIFF(
                        IFNULL(c.doctor_received_date, CURDATE()),
                        c.sent_to_doctor_date
                     ) > 7
                THEN 1 ELSE 0
            END
        ) AS overdue_count,

        COUNT(*) AS total

    FROM chart_tracking c
    {$whereDoctor}
    GROUP BY c.doctor_name_text
    ORDER BY avg_doc DESC
");
$avgStmt->execute($filterParams);
$avgData = $avgStmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($avgData as &$r) {
    $r['avg_doc']       = round((float)($r['avg_doc']   ?? 0), 1);
    $r['avg_audit']     = round((float)($r['avg_audit'] ?? 0), 1);
    $r['overdue_count'] = (int)$r['overdue_count'];
    $r['total']         = (int)$r['total'];
}
unset($r);

if ($type === 'avg_overdue') {
    echo json_encode(['success'=>true,'data'=>$avgData], JSON_UNESCAPED_UNICODE);
    exit;
}

// ── ALL: bundle ───────────────────────────────────────────────────────────────
echo json_encode([
    'success'       => true,
    'filter'        => ['month'=>$month, 'year'=>$year, 'date_from'=>$dateFrom, 'date_to'=>$dateTo],
    'metrics'       => $metrics,
    'doctor_table'  => $doctorRows,
    'status_pie'    => $pieRows,
    'monthly_trend' => $trendRows,
    'avg_overdue'   => $avgData,
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success'=>false,'message'=>$e->getMessage()]);
}