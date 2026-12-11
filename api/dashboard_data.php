<?php
// api/dashboard_data.php - ส่งข้อมูล JSON สำหรับ Detailed Hospital Analytics Dashboard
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

// New optional multi-dimensional filters
$doctorId = (int)($_GET['doctor_id'] ?? 0);
$ward     = trim((string)($_GET['ward'] ?? ''));
$status   = trim((string)($_GET['status'] ?? ''));

if (($dateFrom !== '' && !isValidIsoDate($dateFrom)) || ($dateTo !== '' && !isValidIsoDate($dateTo))) {
    jsonError('รูปแบบวันที่ไม่ถูกต้อง ต้องเป็น YYYY-MM-DD', 400);
}
if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
    jsonError('วันที่เริ่มต้นต้องไม่มากกว่าวันที่สิ้นสุด', 400);
}

try {
    $db = getMySQLConn();

    // ── WHERE helpers (split time vs dimension filters for prev_period reuse) ─
    $timeParts  = [];
    $timeParams = [];

    if ($dateFrom !== '' || $dateTo !== '') {
        if ($dateFrom !== '') {
            $timeParts[]               = 'c.discharge_date >= :date_from';
            $timeParams[':date_from']  = $dateFrom;
        }
        if ($dateTo !== '') {
            $timeParts[]               = 'c.discharge_date < DATE_ADD(:date_to, INTERVAL 1 DAY)';
            $timeParams[':date_to']    = $dateTo;
        }
    } else {
        if ($month >= 1 && $month <= 12) {
            $timeParts[]           = 'c.discharge_month = :month';
            $timeParams[':month']  = $month;
        }
        $timeParts[]          = 'c.discharge_year = :year';
        $timeParams[':year']  = $year;
    }

    $dimParts  = [];
    $dimParams = [];

    if ($doctorId > 0) {
        $dimParts[]               = 'c.doctor_id = :doctor_id';
        $dimParams[':doctor_id']  = $doctorId;
    }
    if ($ward !== '') {
        $dimParts[]          = "TRIM(COALESCE(c.ward, '')) = :ward";
        $dimParams[':ward']  = $ward;
    }
    if ($status !== '') {
        $dimParts[]            = 'c.chart_status = :status';
        $dimParams[':status']  = $status;
    }

    $filterParts   = array_merge($timeParts, $dimParts);
    $filterParams  = array_merge($timeParams, $dimParams);
    $whereFiltered = $filterParts ? 'WHERE ' . implode(' AND ', $filterParts) : '';

    $months_th = [
        '', 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.',
        'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.',
    ];

    // ── 0. FILTER OPTIONS ────────────────────────────────────────────────────
    $filterOptions = null;
    if ($type === 'all' || $type === 'filter_options') {
        $docOptRows = $db->query(
            'SELECT id, doctor_name FROM doctors WHERE is_active = 1 ORDER BY doctor_name ASC'
        )->fetchAll(PDO::FETCH_ASSOC);

        $doctorsOpt = [];
        foreach ($docOptRows as $d) {
            $doctorsOpt[] = [
                'id'   => (int)$d['id'],
                'name' => (string)$d['doctor_name'],
            ];
        }

        $wardOptRows = $db->query(
            "SELECT DISTINCT TRIM(ward) AS ward
             FROM chart_tracking
             WHERE ward IS NOT NULL AND TRIM(ward) != ''
             ORDER BY ward ASC"
        )->fetchAll(PDO::FETCH_COLUMN);

        $filterOptions = [
            'doctors'  => $doctorsOpt,
            'wards'    => array_values(array_map('strval', $wardOptRows)),
            'statuses' => [
                'รอดำเนินการ',
                'ส่งแพทย์แล้ว',
                'รับชาร์ทคืน',
                'ส่ง Audit แล้ว',
                'รอส่งเคลม',
                'ส่งเคลมแล้ว',
                'เสร็จสิ้นกระบวนการ',
            ],
        ];

        if ($type === 'filter_options') {
            echo json_encode(['success' => true, 'data' => $filterOptions], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    // ── 1. PRIMARY AGGREGATION (derives metrics, doctor_table, avg_overdue, bottleneck, aging_buckets) ─
    $doctorRows   = [];
    $metrics      = [];
    $avgData      = [];
    $bottleneck   = [];
    $agingBuckets = [];

    if (in_array($type, ['all', 'metrics', 'doctor_table', 'bar_chart', 'avg_overdue', 'bottleneck', 'aging_buckets'], true)) {
        $dStmt = $db->prepare("
            SELECT
                TRIM(COALESCE(c.doctor_name_text, '')) AS doctor,
                MAX(c.doctor_id) AS doctor_id,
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

                -- Doctor & Audit turnaround sums/counts (for exact weighted averages)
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
                ) AS worst_doc_days,

                -- Bottleneck 4-stage + end-to-end turnaround sums/counts (clamped >= 0)
                SUM(
                    CASE
                        WHEN c.discharge_date IS NOT NULL AND c.chart_received_date IS NOT NULL
                        THEN GREATEST(0, DATEDIFF(c.chart_received_date, c.discharge_date))
                        ELSE 0
                    END
                ) AS sum_dch_to_recv,
                SUM(CASE WHEN c.discharge_date IS NOT NULL AND c.chart_received_date IS NOT NULL THEN 1 ELSE 0 END) AS cnt_dch_to_recv,

                SUM(
                    CASE
                        WHEN c.chart_received_date IS NOT NULL AND c.sent_to_doctor_date IS NOT NULL
                        THEN GREATEST(0, DATEDIFF(c.sent_to_doctor_date, c.chart_received_date))
                        ELSE 0
                    END
                ) AS sum_recv_to_doc,
                SUM(CASE WHEN c.chart_received_date IS NOT NULL AND c.sent_to_doctor_date IS NOT NULL THEN 1 ELSE 0 END) AS cnt_recv_to_doc,

                SUM(
                    CASE
                        WHEN c.sent_to_doctor_date IS NOT NULL
                        THEN GREATEST(0, DATEDIFF(IFNULL(c.doctor_received_date, CURDATE()), c.sent_to_doctor_date))
                        ELSE 0
                    END
                ) AS sum_doc_turnaround,

                SUM(
                    CASE
                        WHEN c.sent_to_audit_date IS NOT NULL
                        THEN GREATEST(0, DATEDIFF(IFNULL(c.audit_received_date, CURDATE()), c.sent_to_audit_date))
                        ELSE 0
                    END
                ) AS sum_audit_turnaround,

                SUM(
                    CASE
                        WHEN c.discharge_date IS NOT NULL AND COALESCE(c.audit_received_date, c.doctor_received_date) IS NOT NULL
                        THEN GREATEST(0, DATEDIFF(COALESCE(c.audit_received_date, c.doctor_received_date), c.discharge_date))
                        ELSE 0
                    END
                ) AS sum_total_cycle,
                SUM(CASE WHEN c.discharge_date IS NOT NULL AND COALESCE(c.audit_received_date, c.doctor_received_date) IS NOT NULL THEN 1 ELSE 0 END) AS cnt_total_cycle,

                -- Aging buckets (charts sent to doctor)
                SUM(
                    CASE
                        WHEN c.sent_to_doctor_date IS NOT NULL
                         AND DATEDIFF(IFNULL(c.doctor_received_date, CURDATE()), c.sent_to_doctor_date) <= 7
                        THEN 1 ELSE 0
                    END
                ) AS bucket_ontime,
                SUM(
                    CASE
                        WHEN c.sent_to_doctor_date IS NOT NULL
                         AND DATEDIFF(IFNULL(c.doctor_received_date, CURDATE()), c.sent_to_doctor_date) BETWEEN 8 AND 14
                        THEN 1 ELSE 0
                    END
                ) AS bucket_late_1_7,
                SUM(
                    CASE
                        WHEN c.sent_to_doctor_date IS NOT NULL
                         AND DATEDIFF(IFNULL(c.doctor_received_date, CURDATE()), c.sent_to_doctor_date) BETWEEN 15 AND 21
                        THEN 1 ELSE 0
                    END
                ) AS bucket_late_8_14,
                SUM(
                    CASE
                        WHEN c.sent_to_doctor_date IS NOT NULL
                         AND DATEDIFF(IFNULL(c.doctor_received_date, CURDATE()), c.sent_to_doctor_date) BETWEEN 22 AND 37
                        THEN 1 ELSE 0
                    END
                ) AS bucket_late_15_30,
                SUM(
                    CASE
                        WHEN c.sent_to_doctor_date IS NOT NULL
                         AND DATEDIFF(IFNULL(c.doctor_received_date, CURDATE()), c.sent_to_doctor_date) > 37
                        THEN 1 ELSE 0
                    END
                ) AS bucket_late_over_30

            FROM chart_tracking c
            {$whereFiltered}
            GROUP BY TRIM(COALESCE(c.doctor_name_text, ''))
            ORDER BY total DESC
        ");
        $dStmt->execute($filterParams);
        $rawDoctorRows = $dStmt->fetchAll(PDO::FETCH_ASSOC);

        // Accumulators across ALL filtered rows (including blank doctor_name_text)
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

        // Bottleneck accumulators
        $bSumDchToRecv      = 0.0;
        $bCntDchToRecv      = 0;
        $bSumRecvToDoc      = 0.0;
        $bCntRecvToDoc      = 0;
        $bSumDocTurnaround  = 0.0;
        $bSumAuditTurnaround = 0.0;
        $bSumTotalCycle     = 0.0;
        $bCntTotalCycle     = 0;

        // Aging bucket accumulators
        $aOntime     = 0;
        $aLate1_7    = 0;
        $aLate8_14   = 0;
        $aLate15_30  = 0;
        $aLateOver30 = 0;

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

            $bSumDchToRecv       += (float)($r['sum_dch_to_recv']      ?? 0);
            $bCntDchToRecv       += (int)($r['cnt_dch_to_recv']        ?? 0);
            $bSumRecvToDoc       += (float)($r['sum_recv_to_doc']      ?? 0);
            $bCntRecvToDoc       += (int)($r['cnt_recv_to_doc']        ?? 0);
            $bSumDocTurnaround   += (float)($r['sum_doc_turnaround']   ?? 0);
            $bSumAuditTurnaround += (float)($r['sum_audit_turnaround'] ?? 0);
            $bSumTotalCycle      += (float)($r['sum_total_cycle']      ?? 0);
            $bCntTotalCycle      += (int)($r['cnt_total_cycle']        ?? 0);

            $aOntime     += (int)($r['bucket_ontime']       ?? 0);
            $aLate1_7    += (int)($r['bucket_late_1_7']     ?? 0);
            $aLate8_14   += (int)($r['bucket_late_8_14']    ?? 0);
            $aLate15_30  += (int)($r['bucket_late_15_30']   ?? 0);
            $aLateOver30 += (int)($r['bucket_late_over_30'] ?? 0);

            $docName = trim((string)($r['doctor'] ?? ''));
            if ($docName === '') {
                continue;
            }

            $auditTotal     = $ontimeAudit + $overdueAudit;
            $pctAuditOntime = $auditTotal > 0 ? round($ontimeAudit / $auditTotal * 100, 1) : 0.0;

            $doctorRows[] = [
                'doctor_id'        => isset($r['doctor_id']) && $r['doctor_id'] !== null ? (int)$r['doctor_id'] : null,
                'doctor'           => $docName,
                'total'            => $t,
                'ontime_doc'       => $ontimeDoc,
                'overdue_doc'      => $overdueDoc,
                'ontime_audit'     => $ontimeAudit,
                'overdue_audit'    => $overdueAudit,
                'waiting_doc'      => $waitingDoc,
                'waiting_audit'    => $waitingAudit,
                'completed'        => $completed,
                'pending'          => $pending,
                'claimed'          => $claimed,
                'wait_claim'       => $waitClaim,
                'avg_doc_days'     => $avgDocDays,
                'avg_audit_days'   => $avgAuditDays,
                'worst_doc_days'   => (int)($r['worst_doc_days'] ?? 0),
                'pct_ontime'       => $t > 0 ? round($ontimeDoc / $t * 100, 1) : 0.0,
                'pct_audit_ontime' => $pctAuditOntime,
                'pct_done'         => $t > 0 ? round($completed / $t * 100, 1) : 0.0,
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

        $bottleneck = [
            'avg_dch_to_recv'      => $bCntDchToRecv > 0 ? round($bSumDchToRecv / $bCntDchToRecv, 1) : 0.0,
            'avg_recv_to_doc'      => $bCntRecvToDoc > 0 ? round($bSumRecvToDoc / $bCntRecvToDoc, 1) : 0.0,
            'avg_doc_turnaround'   => $mCntDocDays   > 0 ? round($bSumDocTurnaround / $mCntDocDays, 1) : 0.0,
            'avg_audit_turnaround' => $mCntAuditDays > 0 ? round($bSumAuditTurnaround / $mCntAuditDays, 1) : 0.0,
            'avg_total_cycle'      => $bCntTotalCycle > 0 ? round($bSumTotalCycle / $bCntTotalCycle, 1) : 0.0,
        ];

        $agingBuckets = [
            ['key' => 'ontime',       'label' => 'ปกติ (≤7 วัน)',   'count' => $aOntime],
            ['key' => 'late_1_7',     'label' => 'เกิน 1–7 วัน',   'count' => $aLate1_7],
            ['key' => 'late_8_14',    'label' => 'เกิน 8–14 วัน',  'count' => $aLate8_14],
            ['key' => 'late_15_30',   'label' => 'เกิน 15–30 วัน', 'count' => $aLate15_30],
            ['key' => 'late_over_30', 'label' => 'เกิน >30 วัน',   'count' => $aLateOver30],
        ];

        // Previous period comparison (only when metrics or all requested)
        $prevPeriod = [
            'total'       => 0,
            'pct_ontime'  => 0.0,
            'overdue_doc' => 0,
            'pct_done'    => 0.0,
        ];
        if ($type === 'all' || $type === 'metrics') {
            $prevTimeParts  = [];
            $prevTimeParams = [];

            if ($dateFrom !== '' && $dateTo !== '') {
                $dtFrom = DateTime::createFromFormat('!Y-m-d', $dateFrom);
                $dtTo   = DateTime::createFromFormat('!Y-m-d', $dateTo);
                if ($dtFrom !== false && $dtTo !== false) {
                    $spanDays = (int)$dtFrom->diff($dtTo)->days + 1;
                    $prevTo   = (clone $dtFrom)->modify('-1 day')->format('Y-m-d');
                    $prevFrom = (clone $dtFrom)->modify("-{$spanDays} days")->format('Y-m-d');
                    $prevTimeParts[]              = 'c.discharge_date >= :prev_from';
                    $prevTimeParams[':prev_from'] = $prevFrom;
                    $prevTimeParts[]              = 'c.discharge_date < DATE_ADD(:prev_to, INTERVAL 1 DAY)';
                    $prevTimeParams[':prev_to']   = $prevTo;
                }
            } elseif ($dateFrom === '' && $dateTo === '') {
                if ($month >= 1 && $month <= 12) {
                    $prevMonth = $month === 1 ? 12 : $month - 1;
                    $prevYear  = $month === 1 ? $year - 1 : $year;
                    $prevTimeParts[]               = 'c.discharge_month = :prev_month';
                    $prevTimeParams[':prev_month'] = $prevMonth;
                    $prevTimeParts[]               = 'c.discharge_year = :prev_year';
                    $prevTimeParams[':prev_year']  = $prevYear;
                } else {
                    $prevTimeParts[]              = 'c.discharge_year = :prev_year';
                    $prevTimeParams[':prev_year'] = $year - 1;
                }
            }

            if ($prevTimeParts) {
                $prevAllParts  = array_merge($prevTimeParts, $dimParts);
                $prevAllParams = array_merge($prevTimeParams, $dimParams);
                $wherePrev     = 'WHERE ' . implode(' AND ', $prevAllParts);

                $prevStmt = $db->prepare("
                    SELECT
                        COUNT(*) AS total,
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
                        SUM(CASE WHEN c.chart_status = 'เสร็จสิ้นกระบวนการ' THEN 1 ELSE 0 END) AS completed
                    FROM chart_tracking c
                    {$wherePrev}
                ");
                $prevStmt->execute($prevAllParams);
                $pRow = $prevStmt->fetch(PDO::FETCH_ASSOC);

                if ($pRow) {
                    $pTotal     = (int)($pRow['total']       ?? 0);
                    $pOntime    = (int)($pRow['ontime_doc']  ?? 0);
                    $pOverdue   = (int)($pRow['overdue_doc'] ?? 0);
                    $pCompleted = (int)($pRow['completed']   ?? 0);

                    $prevPeriod = [
                        'total'       => $pTotal,
                        'pct_ontime'  => $pTotal > 0 ? round($pOntime / $pTotal * 100, 1) : 0.0,
                        'overdue_doc' => $pOverdue,
                        'pct_done'    => $pTotal > 0 ? round($pCompleted / $pTotal * 100, 1) : 0.0,
                    ];
                }
            }
        }

        $pctOntime      = $mTotal > 0 ? round($mOntimeDoc / $mTotal * 100, 1) : 0.0;
        $mAuditTotal    = $mOntimeAudit + $mOverdueAudit;
        $pctAuditOntime = $mAuditTotal > 0 ? round($mOntimeAudit / $mAuditTotal * 100, 1) : 0.0;

        $metrics = [
            'total'            => $mTotal,
            'ontime_doc'       => $mOntimeDoc,
            'overdue_doc'      => $mOverdueDoc,
            'ontime_audit'     => $mOntimeAudit,
            'overdue_audit'    => $mOverdueAudit,
            'waiting_doc'      => $mWaitingDoc,
            'waiting_audit'    => $mWaitingAudit,
            'completed'        => $mCompleted,
            'pending'          => $mPending,
            'claimed'          => $mClaimed,
            'wait_claim'       => $mWaitClaim,
            'avg_doc_days'     => $mCntDocDays   > 0 ? round($mSumDocDays   / $mCntDocDays, 1)   : 0.0,
            'avg_audit_days'   => $mCntAuditDays > 0 ? round($mSumAuditDays / $mCntAuditDays, 1) : 0.0,
            'pct_ontime'       => $pctOntime,
            'pct_audit_ontime' => $pctAuditOntime,
            'pct_done'         => $mTotal > 0 ? round($mCompleted / $mTotal * 100, 1) : 0.0,
            'reach_target'     => $pctOntime >= 95,
            'prev_period'      => $prevPeriod,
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
        if ($type === 'bottleneck') {
            echo json_encode(['success' => true, 'data' => $bottleneck], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($type === 'aging_buckets') {
            echo json_encode(['success' => true, 'data' => $agingBuckets], JSON_UNESCAPED_UNICODE);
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
            $moIdx      = (int)($r['mo'] ?? 0);
            $ontimeDoc  = (int)($r['ontime_doc']  ?? 0);
            $overdueDoc = (int)($r['overdue_doc'] ?? 0);
            $docDenom   = $ontimeDoc + $overdueDoc;

            $r['label']         = $months_th[$moIdx] ?? '-';
            $r['total']         = (int)$r['total'];
            $r['overdue_doc']   = $overdueDoc;
            $r['overdue_audit'] = (int)($r['overdue_audit'] ?? 0);
            $r['ontime_doc']    = $ontimeDoc;
            $r['completed']     = (int)($r['completed'] ?? 0);
            $r['pct_ontime']    = $docDenom > 0 ? round($ontimeDoc / $docDenom * 100, 1) : 0.0;
            $r['pct_done']      = (float)($r['pct_done'] ?? 0);
        }
        unset($r);

        if ($type === 'monthly_trend') {
            echo json_encode(['success' => true, 'data' => $trendRows], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    // ── 4. WARD TABLE ────────────────────────────────────────────────────────
    $wardRows = [];
    if ($type === 'all' || $type === 'ward_table') {
        $wardStmt = $db->prepare("
            SELECT
                COALESCE(NULLIF(TRIM(c.ward), ''), 'ไม่ระบุวอร์ด') AS ward,
                COUNT(*) AS total,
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
                SUM(
                    CASE
                        WHEN c.sent_to_audit_date IS NOT NULL
                         AND DATEDIFF(IFNULL(c.audit_received_date, CURDATE()), c.sent_to_audit_date) > 5
                        THEN 1 ELSE 0
                    END
                ) AS overdue_audit,
                SUM(CASE WHEN c.chart_status = 'เสร็จสิ้นกระบวนการ' THEN 1 ELSE 0 END) AS completed,
                ROUND(
                    AVG(
                        CASE
                            WHEN c.discharge_date IS NOT NULL AND c.chart_received_date IS NOT NULL
                            THEN GREATEST(0, DATEDIFF(c.chart_received_date, c.discharge_date))
                        END
                    ),
                    1
                ) AS avg_dch_to_recv,
                ROUND(
                    AVG(
                        CASE
                            WHEN c.sent_to_doctor_date IS NOT NULL
                            THEN GREATEST(0, DATEDIFF(IFNULL(c.doctor_received_date, CURDATE()), c.sent_to_doctor_date))
                        END
                    ),
                    1
                ) AS avg_doc_days
            FROM chart_tracking c
            {$whereFiltered}
            GROUP BY COALESCE(NULLIF(TRIM(c.ward), ''), 'ไม่ระบุวอร์ด')
            ORDER BY total DESC
        ");
        $wardStmt->execute($filterParams);
        $rawWards = $wardStmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rawWards as $w) {
            $t          = (int)$w['total'];
            $ontimeDoc  = (int)($w['ontime_doc'] ?? 0);
            $completed  = (int)($w['completed']  ?? 0);

            $wardRows[] = [
                'ward'            => (string)$w['ward'],
                'total'           => $t,
                'ontime_doc'      => $ontimeDoc,
                'overdue_doc'     => (int)($w['overdue_doc']   ?? 0),
                'overdue_audit'   => (int)($w['overdue_audit'] ?? 0),
                'completed'       => $completed,
                'pct_ontime'      => $t > 0 ? round($ontimeDoc / $t * 100, 1) : 0.0,
                'pct_done'        => $t > 0 ? round($completed / $t * 100, 1) : 0.0,
                'avg_dch_to_recv' => round((float)($w['avg_dch_to_recv'] ?? 0), 1),
                'avg_doc_days'    => round((float)($w['avg_doc_days']    ?? 0), 1),
            ];
        }

        if ($type === 'ward_table') {
            echo json_encode(['success' => true, 'data' => $wardRows], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    // ── 5. TOP 20 UNRETURNED OVERDUE CHARTS ──────────────────────────────────
    $topOverdue = [];
    if ($type === 'all' || $type === 'top_overdue') {
        $overdueCondition = "(
            (c.sent_to_doctor_date IS NOT NULL AND c.doctor_received_date IS NULL AND DATEDIFF(CURDATE(), c.sent_to_doctor_date) > 7)
            OR
            (c.sent_to_audit_date IS NOT NULL AND c.audit_received_date IS NULL AND DATEDIFF(CURDATE(), c.sent_to_audit_date) > 5)
        )";
        $whereOverdue = $whereFiltered
            ? $whereFiltered . ' AND ' . $overdueCondition
            : 'WHERE ' . $overdueCondition;

        $topStmt = $db->prepare("
            SELECT
                c.id,
                c.an,
                c.hn,
                c.patient_name,
                COALESCE(NULLIF(TRIM(c.ward), ''), 'ไม่ระบุวอร์ด') AS ward,
                COALESCE(NULLIF(TRIM(c.doctor_name_text), ''), '-') AS doctor_name,
                c.discharge_date,
                c.chart_status,
                CASE
                    WHEN c.sent_to_doctor_date IS NOT NULL
                     AND c.doctor_received_date IS NULL
                     AND DATEDIFF(CURDATE(), c.sent_to_doctor_date) > 7
                     AND (
                         c.sent_to_audit_date IS NULL
                         OR c.audit_received_date IS NOT NULL
                         OR (DATEDIFF(CURDATE(), c.sent_to_doctor_date) - 7) >= (DATEDIFF(CURDATE(), c.sent_to_audit_date) - 5)
                     )
                    THEN 'แพทย์'
                    ELSE 'Audit'
                END AS overdue_stage,
                CASE
                    WHEN c.sent_to_doctor_date IS NOT NULL
                     AND c.doctor_received_date IS NULL
                     AND DATEDIFF(CURDATE(), c.sent_to_doctor_date) > 7
                     AND (
                         c.sent_to_audit_date IS NULL
                         OR c.audit_received_date IS NOT NULL
                         OR (DATEDIFF(CURDATE(), c.sent_to_doctor_date) - 7) >= (DATEDIFF(CURDATE(), c.sent_to_audit_date) - 5)
                     )
                    THEN c.sent_to_doctor_date
                    ELSE c.sent_to_audit_date
                END AS sent_date,
                CASE
                    WHEN c.sent_to_doctor_date IS NOT NULL
                     AND c.doctor_received_date IS NULL
                     AND DATEDIFF(CURDATE(), c.sent_to_doctor_date) > 7
                     AND (
                         c.sent_to_audit_date IS NULL
                         OR c.audit_received_date IS NOT NULL
                         OR (DATEDIFF(CURDATE(), c.sent_to_doctor_date) - 7) >= (DATEDIFF(CURDATE(), c.sent_to_audit_date) - 5)
                     )
                    THEN DATEDIFF(CURDATE(), c.sent_to_doctor_date) - 7
                    ELSE DATEDIFF(CURDATE(), c.sent_to_audit_date) - 5
                END AS overdue_days
            FROM chart_tracking c
            {$whereOverdue}
            ORDER BY overdue_days DESC, c.discharge_date ASC
            LIMIT 20
        ");
        $topStmt->execute($filterParams);
        $rawTop = $topStmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rawTop as $t) {
            $topOverdue[] = [
                'id'             => (int)$t['id'],
                'an'             => (string)($t['an'] ?? ''),
                'hn'             => (string)($t['hn'] ?? ''),
                'patient_name'   => (string)($t['patient_name'] ?? '-'),
                'ward'           => (string)($t['ward'] ?? 'ไม่ระบุวอร์ด'),
                'doctor_name'    => (string)($t['doctor_name'] ?? '-'),
                'discharge_date' => formatThaiDate($t['discharge_date'] ?? null, '-'),
                'sent_date'      => formatThaiDate($t['sent_date'] ?? null, '-'),
                'overdue_stage'  => (string)$t['overdue_stage'],
                'overdue_days'   => (int)$t['overdue_days'],
                'chart_status'   => (string)($t['chart_status'] ?? '-'),
            ];
        }

        if ($type === 'top_overdue') {
            echo json_encode(['success' => true, 'data' => $topOverdue], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    // ── ALL: bundle ──────────────────────────────────────────────────────────
    echo json_encode([
        'success'        => true,
        'filter'         => [
            'month'     => $month,
            'year'      => $year,
            'date_from' => $dateFrom,
            'date_to'   => $dateTo,
            'doctor_id' => $doctorId,
            'ward'      => $ward,
            'status'    => $status,
        ],
        'filter_options' => $filterOptions,
        'metrics'        => $metrics,
        'bottleneck'     => $bottleneck,
        'aging_buckets'  => $agingBuckets,
        'doctor_table'   => $doctorRows,
        'ward_table'     => $wardRows,
        'status_pie'     => $pieRows,
        'monthly_trend'  => $trendRows,
        'avg_overdue'    => $avgData,
        'top_overdue'    => $topOverdue,
    ], JSON_UNESCAPED_UNICODE);

} catch (\Throwable $e) {
    error_log('[dashboard_data] ' . $e->getMessage());
    jsonError('ไม่สามารถโหลดข้อมูลแดชบอร์ดได้ กรุณาลองใหม่อีกครั้ง', 500);
}
