<?php
// api/dashboard_data.php - ส่งข้อมูล JSON สำหรับ Dashboard ทุก widget (3 queries max)
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/app_helpers.php';

requireApiLogin();
header('Content-Type: application/json; charset=utf-8');

$type     = trim((string)($_GET['type'] ?? 'all'));
$month    = (int)($_GET['month'] ?? 0);   // 0 = ทุกเดือน
$yearRaw  = (int)($_GET['year'] ?? date('Y'));
$year     = $yearRaw > 0 ? beToCeYear($yearRaw) : (int)date('Y');
$dateFrom = trim((string)($_GET['date_from'] ?? ''));
$dateTo   = trim((string)($_GET['date_to'] ?? ''));

if (($dateFrom !== '' && !isValidIsoDate($dateFrom)) || ($dateTo !== '' && !isValidIsoDate($dateTo))) {
    jsonError('รูปแบบวันที่ไม่ถูกต้อง ต้องเป็น YYYY-MM-DD', 400);
}
if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
    jsonError('วันที่เริ่มต้นต้องไม่มากกว่าวันที่สิ้นสุด', 400);
}

try {
    $db = getMySQLConn();

    // ── WHERE helpers ────────────────────────────────────────────────────────
    $filterParts  = [];
    $filterParams = [];

    if ($dateFrom !== '' || $dateTo !== '') {
        if ($dateFrom !== '') {
            $filterParts[] = 'c.discharge_date >= :date_from';
            $filterParams[':date_from'] = $dateFrom;
        }
        if ($dateTo !== '') {
            $filterParts[] = 'c.discharge_date < DATE_ADD(:date_to, INTERVAL 1 DAY)';
            $filterParams[':date_to'] = $dateTo;
        }
    } else {
        if ($month >= 1 && $month <= 12) {
            $filterParts[] = 'c.discharge_month = :month';
            $filterParams[':month'] = $month;
        }
        $filterParts[] = 'c.discharge_year = :year';
        $filterParams[':year'] = $year;
    }

    $whereFiltered = $filterParts ? 'WHERE ' . implode(' AND ', $filterParts) : '';

    $months_th = [
        '', 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.',
        'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.',
    ];

    // ── 1. DOCTOR SUMMARY (derives metrics + doctor_table + avg_overdue in 1 scan) ──
    $doctorRows = [];
    $metrics    = [];
    $avgData    = [];

    if (in_array($type, ['all', 'metrics', 'doctor_table', 'bar_chart', 'avg_overdue'], true)) {
        $dStmt = $db->prepare("
            SELECT
                TRIM(COALESCE(c.doctor_name_text, '')) AS doctor,
                COUNT(*) AS total,

                -- doctor: <= 7 วัน = ทันเวลา
                SUM(
                    CASE
                        WHEN c.sent_to_doctor_date IS NOT NULL
                         AND DATEDIFF(IFNULL(c.doctor_received_date, CURDATE()), c.sent_to_doctor_date) <= 7
                        THEN 1 ELSE 0
                    END
                ) AS ontime_doc,

                SUM(
                    CASE
                        WHEN c.sent_to_doctor_date IS NOT NULL
                         AND DATEDIFF(IFNULL(c.doctor_received_date, CURDATE()), c.sent_to_doctor_date) > 7
                        THEN 1 ELSE 0
                    END
                ) AS overdue_doc,

                -- audit: <= 5 วัน = ทันเวลา
                SUM(
                    CASE
                        WHEN c.sent_to_audit_date IS NOT NULL
                         AND DATEDIFF(IFNULL(c.audit_received_date, CURDATE()), c.sent_to_audit_date) <= 5
                        THEN 1 ELSE 0
                    END
                ) AS ontime_audit,

                SUM(
                    CASE
                        WHEN c.sent_to_audit_date IS NOT NULL
                         AND DATEDIFF(IFNULL(c.audit_received_date, CURDATE()), c.sent_to_audit_date) > 5
                        THEN 1 ELSE 0
                    END
                ) AS overdue_audit,

                SUM(
                    CASE
                        WHEN c.sent_to_doctor_date IS NOT NULL AND c.doctor_received_date IS NULL
                        THEN 1 ELSE 0
                    END
                ) AS waiting_doc,

                SUM(
                    CASE
                        WHEN c.sent_to_audit_date IS NOT NULL AND c.audit_received_date IS NULL
                        THEN 1 ELSE 0
                    END
                ) AS waiting_audit,

                SUM(CASE WHEN c.chart_status = 'เสร็จสิ้นกระบวนการ' THEN 1 ELSE 0 END) AS completed,
                SUM(CASE WHEN c.chart_status = 'รอดำเนินการ' THEN 1 ELSE 0 END) AS pending,
                SUM(CASE WHEN c.chart_status = 'ส่งเคลมแล้ว' THEN 1 ELSE 0 END) AS claimed,
                SUM(CASE WHEN c.chart_status = 'รอส่งเคลม' THEN 1 ELSE 0 END) AS wait_claim,

                SUM(
                    CASE
                        WHEN c.sent_to_doctor_date IS NOT NULL
                        THEN DATEDIFF(IFNULL(c.doctor_received_date, CURDATE()), c.sent_to_doctor_date)
                        ELSE 0
                    END
                ) AS sum_doc_days,

                SUM(CASE WHEN c.sent_to_doctor_date IS NOT NULL THEN 1 ELSE 0 END) AS cnt_doc_days,

                SUM(
                    CASE
                        WHEN c.sent_to_audit_date IS NOT NULL
                        THEN DATEDIFF(IFNULL(c.audit_received_date, CURDATE()), c.sent_to_audit_date)
                        ELSE 0
                    END
                ) AS sum_audit_days,

                SUM(CASE WHEN c.sent_to_audit_date IS NOT NULL THEN 1 ELSE 0 END) AS cnt_audit_days,

                MAX(
                    CASE
                        WHEN c.sent_to_doctor_date IS NOT NULL
                        THEN DATEDIFF(IFNULL(c.doctor_received_date, CURDATE()), c.sent_to_doctor_date)
                    END
                ) AS worst_doc_days

            FROM chart_tracking c
            {$whereFiltered}
            GROUP BY TRIM(COALESCE(c.doctor_name_text, ''))
            ORDER BY total DESC
        ");
        $dStmt->execute($filterParams);
        $rawDoctorRows = $dStmt->fetchAll(PDO::FETCH_ASSOC);

        // Accumulators for overall metrics (mathematically identical to separate metrics query)
        $mTotal        = 0;
        $mOntimeDoc    = 0;
        $mOverdueDoc   = 0;
        $mOntimeAudit  = 0;
        $mOverdueAudit = 0;
        $mWaitingDoc   = 0;
        $mWaitingAudit = 0;
        $mCompleted    = 0;
        $mPending      = 0;
        $mClaimed      = 0;
        $mWaitClaim    = 0;
        $mSumDocDays   = 0.0;
        $mCntDocDays   = 0;
        $mSumAuditDays = 0.0;
        $mCntAuditDays = 0;

        foreach ($rawDoctorRows as $r) {
            $t            = (int)$r['total'];
            $ontimeDoc    = (int)($r['ontime_doc']    ?? 0);
            $overdueDoc   = (int)($r['overdue_doc']   ?? 0);
            $ontimeAudit  = (int)($r['ontime_audit']  ?? 0);
            $overdueAudit = (int)($r['overdue_audit'] ?? 0);
            $waitingDoc   = (int)($r['waiting_doc']   ?? 0);
            $waitingAudit = (int)($r['waiting_audit'] ?? 0);
            $completed    = (int)($r['completed']     ?? 0);
            $pending      = (int)($r['pending']       ?? 0);
            $claimed      = (int)($r['claimed']       ?? 0);
            $waitClaim    = (int)($r['wait_claim']    ?? 0);
            $sumDocDays   = (float)($r['sum_doc_days']   ?? 0);
            $cntDocDays   = (int)($r['cnt_doc_days']     ?? 0);
            $sumAuditDays = (float)($r['sum_audit_days'] ?? 0);
            $cntAuditDays = (int)($r['cnt_audit_days']   ?? 0);

            $avgDocDays   = $cntDocDays   > 0 ? round($sumDocDays   / $cntDocDays, 1)   : 0.0;
            $avgAuditDays = $cntAuditDays > 0 ? round($sumAuditDays / $cntAuditDays, 1) : 0.0;

            $mTotal        += $t;
            $mOntimeDoc    += $ontimeDoc;
            $mOverdueDoc   += $overdueDoc;
            $mOntimeAudit  += $ontimeAudit;
            $mOverdueAudit += $overdueAudit;
            $mWaitingDoc   += $waitingDoc;
            $mWaitingAudit += $waitingAudit;
            $mCompleted    += $completed;
            $mPending      += $pending;
            $mClaimed      += $claimed;
            $mWaitClaim    += $waitClaim;
            $mSumDocDays   += $sumDocDays;
            $mCntDocDays   += $cntDocDays;
            $mSumAuditDays += $sumAuditDays;
            $mCntAuditDays += $cntAuditDays;

            $docName = trim((string)($r['doctor'] ?? ''));
            if ($docName === '') {
                continue;
            }

            $doctorRows[] = [
                'doctor'         => $docName,
                'total'          => $t,
                'ontime_doc'     => $ontimeDoc,
                'overdue_doc'    => $overdueDoc,
                'ontime_audit'   => $ontimeAudit,
                'overdue_audit'  => $overdueAudit,
                'completed'      => $completed,
                'pending'        => $pending,
                'claimed'        => $claimed,
                'wait_claim'     => $waitClaim,
                'avg_doc_days'   => $avgDocDays,
                'avg_audit_days' => $avgAuditDays,
                'worst_doc_days' => (int)($r['worst_doc_days'] ?? 0),
                'pct_ontime'     => $t > 0 ? round($ontimeDoc / $t * 100, 1) : 0,
                'pct_done'       => $t > 0 ? round($completed / $t * 100, 1) : 0,
            ];

            $avgData[] = [
                'doctor'        => $docName,
                'avg_doc'       => $avgDocDays,
                'avg_audit'     => $avgAuditDays,
                'overdue_count' => $overdueDoc,
                'total'         => $t,
            ];
        }

        usort($avgData, static function (array $a, array $b): int {
            return $b['avg_doc'] <=> $a['avg_doc'];
        });

        $pctOntime = $mTotal > 0 ? round($mOntimeDoc / $mTotal * 100, 1) : 0;
        $metrics = [
            'total'          => $mTotal,
            'ontime_doc'     => $mOntimeDoc,
            'overdue_doc'    => $mOverdueDoc,
            'ontime_audit'   => $mOntimeAudit,
            'overdue_audit'  => $mOverdueAudit,
            'waiting_doc'    => $mWaitingDoc,
            'waiting_audit'  => $mWaitingAudit,
            'completed'      => $mCompleted,
            'pending'        => $mPending,
            'claimed'        => $mClaimed,
            'wait_claim'     => $mWaitClaim,
            'avg_doc_days'   => $mCntDocDays   > 0 ? round($mSumDocDays   / $mCntDocDays, 1)   : 0.0,
            'avg_audit_days' => $mCntAuditDays > 0 ? round($mSumAuditDays / $mCntAuditDays, 1) : 0.0,
            'pct_ontime'     => $pctOntime,
            'pct_done'       => $mTotal > 0 ? round($mCompleted / $mTotal * 100, 1) : 0,
            'reach_target'   => $pctOntime >= 95,
        ];

        if ($type === 'metrics') {
            echo json_encode(['success' => true, 'data' => $metrics], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($type === 'doctor_table' || $type === 'bar_chart') {
            echo json_encode(['success' => true, 'data' => $doctorRows], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($type === 'avg_overdue') {
            echo json_encode(['success' => true, 'data' => $avgData], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    // ── 2. STATUS PIE ────────────────────────────────────────────────────────
    $pieRows = [];
    if ($type === 'all' || $type === 'status_pie') {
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
            echo json_encode(['success' => true, 'data' => $pieRows], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    // ── 3. MONTHLY TREND ─────────────────────────────────────────────────────
    $trendRows = [];
    if ($type === 'all' || $type === 'monthly_trend') {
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
            $moIdx = (int)($r['mo'] ?? 0);
            $r['label']         = $months_th[$moIdx] ?? '-';
            $r['total']         = (int)$r['total'];
            $r['overdue_doc']   = (int)$r['overdue_doc'];
            $r['overdue_audit'] = (int)$r['overdue_audit'];
            $r['ontime_doc']    = (int)$r['ontime_doc'];
            $r['completed']     = (int)$r['completed'];
            $r['pct_done']      = (float)$r['pct_done'];
        }
        unset($r);

        if ($type === 'monthly_trend') {
            echo json_encode(['success' => true, 'data' => $trendRows], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    // ── ALL: bundle ──────────────────────────────────────────────────────────
    echo json_encode([
        'success'       => true,
        'filter'        => ['month' => $month, 'year' => $year, 'date_from' => $dateFrom, 'date_to' => $dateTo],
        'metrics'       => $metrics,
        'doctor_table'  => $doctorRows,
        'status_pie'    => $pieRows,
        'monthly_trend' => $trendRows,
        'avg_overdue'   => $avgData,
    ], JSON_UNESCAPED_UNICODE);

} catch (\Throwable $e) {
    error_log('[dashboard_data] ' . $e->getMessage());
    jsonError('ไม่สามารถโหลดข้อมูลแดชบอร์ดได้ กรุณาลองใหม่อีกครั้ง', 500);
}
