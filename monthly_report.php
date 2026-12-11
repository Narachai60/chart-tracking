<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

// monthly_report.php - รายงานรายเดือน
require_once 'config/database.php';

requireLogin();

$pageTitle = 'รายงานรายเดือน';

$db = getMySQLConn();

$selMonth = (int)($_GET['month'] ?? date('n'));
$selYear  = (int)($_GET['year'] ?? date('Y'));

/**
 * แสดงวันที่เป็นรูปแบบ dd/mm/yyyy
 */
function fd($date): string
{
    if (empty($date)) {
        return '-';
    }

    $timestamp = strtotime($date);

    return $timestamp ? date('d/m/Y', $timestamp) : '-';
}

/**
 * วันที่กำหนดส่งแพทย์
 *
 * ลำดับการใช้งาน:
 * 1. ใช้ doctor_deadline จากฐานข้อมูลก่อน
 * 2. หากยังไม่มี ให้คำนวณจาก sent_to_doctor_date + 7 วัน
 */
function getDoctorDeadline(array $row): ?string
{
    if (!empty($row['doctor_deadline'])) {
        return $row['doctor_deadline'];
    }

    if (!empty($row['sent_to_doctor_date'])) {
        $sentTimestamp = strtotime($row['sent_to_doctor_date']);

        if ($sentTimestamp !== false) {
            return date('Y-m-d', strtotime('+7 days', $sentTimestamp));
        }
    }

    return null;
}

/**
 * คำนวณจำนวนวันเกินกำหนด เฉพาะกรณีไม่มีค่าในฐานข้อมูล
 *
 * ผลลัพธ์:
 * - ค่าติดลบ = คืนก่อนกำหนด
 * - 0 = คืนตรงกำหนด
 * - ค่าบวก = เกินกำหนด
 */
function getDoctorOverdueDays(array $row, ?string $deadline): ?int
{
    if (array_key_exists('doctor_overdue_days', $row) && $row['doctor_overdue_days'] !== null) {
        return (int)$row['doctor_overdue_days'];
    }

    if (empty($deadline)) {
        return null;
    }

    $deadlineTimestamp = strtotime($deadline);

    if ($deadlineTimestamp === false) {
        return null;
    }

    if (!empty($row['doctor_received_date'])) {
        $receivedTimestamp = strtotime($row['doctor_received_date']);

        if ($receivedTimestamp === false) {
            return null;
        }

        return (int)floor(($receivedTimestamp - $deadlineTimestamp) / 86400);
    }

    /*
     * หากยังไม่ได้รับคืนและยังไม่ถึงกำหนด
     * ให้แสดงจำนวนวันติดลบ เพื่อบอกว่ายังเหลือเวลา
     */
    $todayTimestamp = strtotime(date('Y-m-d'));

    return (int)floor(($todayTimestamp - $deadlineTimestamp) / 86400);
}

/* =========================================================
   ดึงข้อมูลรายละเอียดชาร์ท
========================================================= */
$rowsStmt = $db->prepare("
    SELECT
        c.*,
        d.doctor_name
    FROM chart_tracking c
    LEFT JOIN doctors d
        ON c.doctor_id = d.id
    WHERE c.discharge_month = ?
      AND c.discharge_year = ?
    ORDER BY c.discharge_date, c.patient_name
");

$rowsStmt->execute([$selMonth, $selYear]);

$rows = $rowsStmt->fetchAll(PDO::FETCH_ASSOC);

/*
 * เพิ่มวันที่กำหนดส่งสำหรับแสดงผล
 * โดยไม่แก้ไขข้อมูลจริงในฐานข้อมูล
 */
foreach ($rows as &$row) {
    $row['display_doctor_deadline'] = getDoctorDeadline($row);

    $row['display_doctor_overdue_days'] = getDoctorOverdueDays(
        $row,
        $row['display_doctor_deadline']
    );
}
unset($row);

/* =========================================================
   สรุปรายแพทย์ประจำเดือน
========================================================= */
$doctorSummaryStmt = $db->prepare("
    SELECT
        doctor_name_text AS doctor,
        COUNT(*) AS total,

        /* เกินกำหนดมากกว่า 7 วัน */
        SUM(
            CASE
                WHEN sent_to_doctor_date IS NOT NULL
                 AND DATEDIFF(
                    IFNULL(doctor_received_date, CURDATE()),
                    sent_to_doctor_date
                 ) > 7
                THEN 1
                ELSE 0
            END
        ) AS overdue,

        /* รับคืนภายใน 7 วัน */
        SUM(
            CASE
                WHEN sent_to_doctor_date IS NOT NULL
                 AND doctor_received_date IS NOT NULL
                 AND DATEDIFF(
                    doctor_received_date,
                    sent_to_doctor_date
                 ) <= 7
                THEN 1
                ELSE 0
            END
        ) AS ontime,

        /* ค่าเฉลี่ยระยะเวลาที่แพทย์รับคืน */
        ROUND(
            AVG(
                CASE
                    WHEN sent_to_doctor_date IS NOT NULL
                     AND doctor_received_date IS NOT NULL
                    THEN DATEDIFF(
                        doctor_received_date,
                        sent_to_doctor_date
                    )
                END
            ),
            1
        ) AS avg_overdue

    FROM chart_tracking
    WHERE discharge_month = ?
      AND discharge_year = ?
      AND doctor_name_text IS NOT NULL
      AND doctor_name_text <> ''
    GROUP BY doctor_name_text
    ORDER BY doctor_name_text
");

$doctorSummaryStmt->execute([$selMonth, $selYear]);

$doctorSummary = $doctorSummaryStmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================================================
   ค่าภาพรวม
========================================================= */
$months_th = [
    '',
    'มกราคม',
    'กุมภาพันธ์',
    'มีนาคม',
    'เมษายน',
    'พฤษภาคม',
    'มิถุนายน',
    'กรกฎาคม',
    'สิงหาคม',
    'กันยายน',
    'ตุลาคม',
    'พฤศจิกายน',
    'ธันวาคม'
];

$total = count($rows);

$overdue = count(array_filter($rows, function ($row) {
    return isset($row['display_doctor_overdue_days'])
        && $row['display_doctor_overdue_days'] > 0;
}));

$completed = count(array_filter($rows, function ($row) {
    return ($row['chart_status'] ?? '') === 'เสร็จสิ้นกระบวนการ';
}));

$pct = $total > 0
    ? round(($completed / $total) * 100, 1)
    : 0;

$target = 95;

ob_start();
?>

<!-- FILTER -->
<div class="card mb-4">
    <div class="card-body py-3">
        <form method="GET" class="row g-2 align-items-end">

            <div class="col-md-3">
                <label class="form-label fw-semibold mb-1">เดือน</label>

                <select name="month" class="form-select select2">
                    <?php foreach ($months_th as $i => $monthName): ?>
                        <?php if ($i === 0) continue; ?>

                        <option
                            value="<?= $i ?>"
                            <?= $i === $selMonth ? 'selected' : '' ?>
                        >
                            <?= htmlspecialchars($monthName) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-2">
                <label class="form-label fw-semibold mb-1">ปี (พ.ศ.)</label>

                <input
                    type="number"
                    name="year"
                    class="form-control"
                    value="<?= htmlspecialchars((string)$selYear) ?>"
                    min="2024"
                    max="2030"
                >
            </div>

            <div class="col-md-2">
                <button type="submit" class="btn btn-primary w-100">
                    <i class="bi bi-search me-1"></i>ดูรายงาน
                </button>
            </div>

        </form>
    </div>
</div>

<!-- HEADLINE -->
<div class="d-flex justify-content-between align-items-center mb-3">
    <h5 class="fw-bold mb-0">
        <i class="bi bi-calendar3 text-primary me-2"></i>
        รายงานเดือน<?= htmlspecialchars($months_th[$selMonth] ?? '') ?>
        <?= htmlspecialchars((string)$selYear) ?>
    </h5>

    <button onclick="window.print()" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-printer me-1"></i>พิมพ์
    </button>
</div>

<!-- SUMMARY CARDS -->
<div class="row g-3 mb-4">

    <div class="col-6 col-md-3">
        <div class="card text-center" style="border-top:3px solid #1a5276">
            <div class="card-body py-3">
                <div class="fs-2 fw-bold text-primary"><?= $total ?></div>
                <small class="text-muted">ชาร์ทรวม (admit ในเดือน)</small>
            </div>
        </div>
    </div>

    <div class="col-6 col-md-3">
        <div class="card text-center" style="border-top:3px solid #27ae60">
            <div class="card-body py-3">
                <div class="fs-2 fw-bold text-success"><?= $completed ?></div>
                <small class="text-muted">เสร็จสิ้นกระบวนการ</small>
            </div>
        </div>
    </div>

    <div class="col-6 col-md-3">
        <div class="card text-center" style="border-top:3px solid #c0392b">
            <div class="card-body py-3">
                <div class="fs-2 fw-bold text-danger"><?= $overdue ?></div>
                <small class="text-muted">เกินกำหนด</small>
            </div>
        </div>
    </div>

    <div class="col-6 col-md-3">
        <div
            class="card text-center"
            style="border-top:3px solid <?= $pct >= $target ? '#27ae60' : '#e67e22' ?>"
        >
            <div class="card-body py-3">
                <div class="fs-2 fw-bold <?= $pct >= $target ? 'text-success' : 'text-warning' ?>">
                    <?= $pct ?>%
                </div>

                <small class="text-muted">% เสร็จ (เป้าหมาย <?= $target ?>%)</small>

                <div class="progress mt-2" style="height:6px">
                    <div
                        class="progress-bar bg-<?= $pct >= $target ? 'success' : 'warning' ?>"
                        style="width:<?= min($pct, 100) ?>%"
                    ></div>
                </div>
            </div>
        </div>
    </div>

</div>

<!-- DOCTOR SUMMARY -->
<div class="card mb-4">
    <div class="card-header bg-white fw-bold py-3">
        <i class="bi bi-person-badge text-success me-2"></i>
        สรุปรายแพทย์ เดือน<?= htmlspecialchars($months_th[$selMonth] ?? '') ?>
    </div>

    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-sm table-hover mb-0">
                <thead>
                    <tr>
                        <th>แพทย์</th>
                        <th class="text-center">ทั้งหมด</th>
                        <th class="text-center">ทันกำหนด</th>
                        <th class="text-center">เกินกำหนด</th>
                        <th class="text-center">%ทันกำหนด</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if (empty($doctorSummary)): ?>
                        <tr>
                            <td colspan="5" class="text-center text-muted py-3">
                                ไม่พบข้อมูลแพทย์ในเดือนที่เลือก
                            </td>
                        </tr>
                    <?php endif; ?>

                    <?php foreach ($doctorSummary as $ds): ?>
                        <?php
                        $doctorTotal = (int)($ds['total'] ?? 0);
                        $doctorOntime = (int)($ds['ontime'] ?? 0);
                        $doctorOverdue = (int)($ds['overdue'] ?? 0);

                        $p = $doctorTotal > 0
                            ? round(($doctorOntime / $doctorTotal) * 100, 1)
                            : 0;

                        $c = $p >= 95
                            ? 'success'
                            : ($p >= 80 ? 'warning' : 'danger');
                        ?>

                        <tr>
                            <td class="fw-semibold text-primary">
                                <?= htmlspecialchars($ds['doctor'] ?? '-') ?>
                            </td>

                            <td class="text-center"><?= $doctorTotal ?></td>

                            <td class="text-center">
                                <span class="text-success fw-bold">
                                    <?= $doctorOntime ?>
                                </span>
                            </td>

                            <td class="text-center">
                                <span class="text-danger fw-bold">
                                    <?= $doctorOverdue ?>
                                </span>
                            </td>

                            <td class="text-center">
                                <span class="badge bg-<?= $c ?>">
                                    <?= $p ?>%
                                </span>

                                <?php if ($p >= 95): ?>
                                    <i class="bi bi-star-fill text-warning ms-1"></i>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- DETAIL TABLE -->
<div class="card">
    <div class="card-header bg-white fw-bold py-3">
        <i class="bi bi-table text-primary me-2"></i>
        รายละเอียดชาร์ทผู้ป่วย
    </div>

    <div class="card-body p-0">
        <div class="table-responsive">
            <table id="monthlyTable" class="table table-sm table-hover mb-0">
                <thead>
                    <tr>
                        <th>ลำดับ</th>
                        <th>AN</th>
                        <th>HN</th>
                        <th>ชื่อผู้ป่วย</th>
                        <th>วันรับตัว</th>
                        <th>วันจำหน่าย</th>
                        <th>แพทย์</th>
                        <th>วันรับชาร์ท</th>
                        <th>ส่งแพทย์</th>
                        <th>กำหนดส่ง</th>
                        <th>รับคืน</th>
                        <th>เกินกำหนด</th>
                        <th>ส่ง Audit</th>
                        <th>รับจาก Audit</th>
                        <th>สถานะ</th>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach ($rows as $i => $r): ?>
                        <?php
                        $deadline = $r['display_doctor_deadline'] ?? null;
                        $od = $r['display_doctor_overdue_days'] ?? null;

                        $chartStatus = $r['chart_status'] ?? '';

                        $rowClass = $od !== null && $od > 0
                            ? 'overdue-row'
                            : ($chartStatus === 'เสร็จสิ้นกระบวนการ' ? 'ontime-row' : '');

                        $statusColors = [
                            'เสร็จสิ้นกระบวนการ' => 'success',
                            'ส่งเคลมแล้ว' => 'info',
                            'รอส่งเคลม' => 'warning',
                            'รอดำเนินการ' => 'secondary',
                            'ส่งแพทย์แล้ว' => 'primary'
                        ];

                        $sc = $statusColors[$chartStatus] ?? 'secondary';

                        $deadlineClass = $od !== null && $od > 0
                            ? 'text-danger fw-semibold'
                            : '';
                        ?>

                        <tr class="<?= $rowClass ?>">
                            <td><?= $i + 1 ?></td>

                            <td>
                                <code style="font-size:.8rem">
                                    <?= htmlspecialchars($r['an'] ?? '') ?>
                                </code>
                            </td>

                            <td>
                                <small><?= htmlspecialchars($r['hn'] ?? '') ?></small>
                            </td>

                            <td><?= htmlspecialchars($r['patient_name'] ?? '-') ?></td>

                            <td style="white-space:nowrap">
                                <?= fd($r['admit_date'] ?? null) ?>
                            </td>

                            <td style="white-space:nowrap">
                                <?= fd($r['discharge_date'] ?? null) ?>
                            </td>

                            <td
                                style="font-size:.8rem"
                                class="text-primary"
                            >
                                <?= htmlspecialchars($r['doctor_name_text'] ?? '-') ?>
                            </td>

                            <td style="white-space:nowrap">
                                <?= fd($r['chart_received_date'] ?? null) ?>
                            </td>

                            <td style="white-space:nowrap">
                                <?= fd($r['sent_to_doctor_date'] ?? null) ?>
                            </td>

                            <td
                                style="white-space:nowrap"
                                class="<?= $deadlineClass ?>"
                            >
                                <?= fd($deadline) ?>
                            </td>

                            <td style="white-space:nowrap">
                                <?= fd($r['doctor_received_date'] ?? null) ?>
                            </td>

                            <td class="text-center">
                                <?php if ($od !== null): ?>
                                    <span class="badge bg-<?= $od > 0 ? 'danger' : 'success' ?>">
                                        <?= $od > 0 ? '+' . $od : $od ?> วัน
                                    </span>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>

                            <td style="white-space:nowrap">
                                <?= fd($r['sent_to_audit_date'] ?? null) ?>
                            </td>

                            <td style="white-space:nowrap">
                                <?= fd($r['audit_received_date'] ?? null) ?>
                            </td>

                            <td>
                                <span class="badge bg-<?= $sc ?>" style="font-size:.75rem">
                                    <?= htmlspecialchars($chartStatus ?: '-') ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();

$extraScripts = <<<'JS'
<script>
$(document).ready(function() {
    $("#monthlyTable").DataTable({
        pageLength: 50,
        language: {
            url: "https://cdn.datatables.net/plug-ins/2.0.8/i18n/th.json"
        },
        dom: "<'row mb-2'<'col-sm-6'B><'col-sm-6'f>><'row'<'col-12'tr>><'row mt-2'<'col-sm-5'i><'col-sm-7'p>>",
        buttons: [
            {
                extend: 'excel',
                text: '<i class="bi bi-file-earmark-excel me-1"></i>Export Excel',
                className: 'btn-sm btn-success',
                title: 'รายงานติดตามชาร์ท',
                messageTop: 'ข้อมูล ณ ' + new Date().toLocaleDateString('th-TH')
            },
            {
                extend: 'print',
                text: '<i class="bi bi-printer me-1"></i>พิมพ์',
                className: 'btn-sm btn-secondary'
            }
        ]
    });
});
</script>
JS;

include 'includes/header.php';

echo $content;

include 'includes/footer.php';