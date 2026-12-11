<?php
// monthly_report.php - รายงานรายเดือน
require_once 'config/database.php';
require_once 'includes/app_helpers.php';
requireLogin();

$pageTitle = 'รายงานรายเดือน';

$db = getMySQLConn();

$rawMonth = (int)($_GET['month'] ?? date('n'));
$selMonth = ($rawMonth >= 1 && $rawMonth <= 12) ? $rawMonth : (int)date('n');

$defaultYearBe = ceToBeYear((int)date('Y'));
$rawYear       = isset($_GET['year']) ? (int)$_GET['year'] : $defaultYearBe;
$selYearCe     = beToCeYear($rawYear);
if ($selYearCe < 2000 || $selYearCe > 2100) {
    $selYearCe = (int)date('Y');
}
$selYearBe = ceToBeYear($selYearCe);

/**
 * วันที่กำหนดส่งแพทย์ (มาตรฐาน SLA: sent_to_doctor_date + 7 วัน)
 */
function getDoctorDeadline(array $row): ?string {
    if (!empty($row['sent_to_doctor_date'])) {
        return calcDoctorDeadline(substr((string)$row['sent_to_doctor_date'], 0, 10));
    }
    if (!empty($row['doctor_deadline'])) {
        $part = substr((string)$row['doctor_deadline'], 0, 10);
        return isValidIsoDate($part) ? $part : null;
    }
    return null;
}

/**
 * คำนวณจำนวนวันเกินกำหนดเทียบกับวันรับคืน (หรือวันนี้หากยังไม่รับคืน)
 */
function getDoctorOverdueDays(array $row, ?string $deadline): ?int {
    if (empty($deadline)) {
        return null;
    }
    if (!empty($row['doctor_received_date'])) {
        return calcOverdueDays($deadline, substr((string)$row['doctor_received_date'], 0, 10));
    }
    return calcOverdueDays($deadline, date('Y-m-d'));
}

/* =========================================================
   ดึงข้อมูลรายละเอียดชาร์ท
========================================================= */
$rowsStmt = $db->prepare("
    SELECT c.*
    FROM chart_tracking c
    WHERE c.discharge_month = ?
      AND c.discharge_year = ?
    ORDER BY c.discharge_date, c.patient_name
");
$rowsStmt->execute([$selMonth, $selYearCe]);
$rows = $rowsStmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($rows as &$row) {
    $row['display_doctor_deadline']     = getDoctorDeadline($row);
    $row['display_doctor_overdue_days'] = getDoctorOverdueDays($row, $row['display_doctor_deadline']);
}
unset($row);

/* =========================================================
   สรุปรายแพทย์ประจำเดือน
========================================================= */
$doctorSummaryStmt = $db->prepare("
    SELECT
        doctor_name_text AS doctor,
        COUNT(*) AS total,
        SUM(
            CASE
                WHEN sent_to_doctor_date IS NOT NULL
                 AND DATEDIFF(IFNULL(doctor_received_date, CURDATE()), sent_to_doctor_date) > 7
                THEN 1 ELSE 0
            END
        ) AS overdue,
        SUM(
            CASE
                WHEN sent_to_doctor_date IS NOT NULL
                 AND doctor_received_date IS NOT NULL
                 AND DATEDIFF(doctor_received_date, sent_to_doctor_date) <= 7
                THEN 1 ELSE 0
            END
        ) AS ontime,
        ROUND(
            AVG(
                CASE
                    WHEN sent_to_doctor_date IS NOT NULL
                     AND doctor_received_date IS NOT NULL
                    THEN DATEDIFF(doctor_received_date, sent_to_doctor_date)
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
$doctorSummaryStmt->execute([$selMonth, $selYearCe]);
$doctorSummary = $doctorSummaryStmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================================================
   ค่าภาพรวม
========================================================= */
$months_th = [
    '',
    'มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน',
    'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม',
];

$total = count($rows);
$overdue = count(array_filter($rows, function ($row) {
    return isset($row['display_doctor_overdue_days']) && $row['display_doctor_overdue_days'] > 0;
}));
$completed = count(array_filter($rows, function ($row) {
    return ($row['chart_status'] ?? '') === 'เสร็จสิ้นกระบวนการ';
}));
$pct    = $total > 0 ? round(($completed / $total) * 100, 1) : 0;
$target = 95;

ob_start();
?>

<!-- FILTER -->
<div class="card mb-4 no-print">
  <div class="card-body py-3">
    <form method="GET" class="row g-2 align-items-end">
      <div class="col-md-3">
        <label for="selMonth" class="form-label fw-semibold mb-1">เดือน</label>
        <select id="selMonth" name="month" class="form-select select2">
          <?php foreach ($months_th as $i => $monthName): ?>
            <?php if ($i === 0) continue; ?>
            <option value="<?= $i ?>" <?= $i === $selMonth ? 'selected' : '' ?>>
              <?= e($monthName) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="col-md-2">
        <label for="selYear" class="form-label fw-semibold mb-1">ปี (พ.ศ.)</label>
        <input
          type="number"
          id="selYear"
          name="year"
          class="form-control"
          value="<?= e((string)$selYearBe) ?>"
          min="2560"
          max="2580"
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
    รายงานเดือน<?= e($months_th[$selMonth] ?? '') ?> พ.ศ. <?= e((string)$selYearBe) ?>
  </h5>

  <button type="button" onclick="window.print()" class="btn btn-outline-secondary btn-sm no-print">
    <i class="bi bi-printer me-1"></i>พิมพ์
  </button>
</div>

<!-- SUMMARY CARDS -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3">
    <div class="card stat-card text-center" style="border-top:3px solid #1a5276">
      <div class="card-body py-3">
        <div class="fs-2 fw-bold text-primary"><?= number_format($total) ?></div>
        <small class="text-muted">ชาร์ทรวม (จำหน่ายในเดือน)</small>
      </div>
    </div>
  </div>

  <div class="col-6 col-md-3">
    <div class="card stat-card text-center" style="border-top:3px solid #27ae60">
      <div class="card-body py-3">
        <div class="fs-2 fw-bold text-success"><?= number_format($completed) ?></div>
        <small class="text-muted">เสร็จสิ้นกระบวนการ</small>
      </div>
    </div>
  </div>

  <div class="col-6 col-md-3">
    <div class="card stat-card text-center" style="border-top:3px solid #c0392b">
      <div class="card-body py-3">
        <div class="fs-2 fw-bold text-danger"><?= number_format($overdue) ?></div>
        <small class="text-muted">เกินกำหนด</small>
      </div>
    </div>
  </div>

  <div class="col-6 col-md-3">
    <div class="card stat-card text-center" style="border-top:3px solid <?= $pct >= $target ? '#27ae60' : '#e67e22' ?>">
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
    สรุปรายแพทย์ เดือน<?= e($months_th[$selMonth] ?? '') ?> พ.ศ. <?= e((string)$selYearBe) ?>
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

          <?php foreach ($doctorSummary as $ds):
              $doctorTotal   = (int)($ds['total'] ?? 0);
              $doctorOntime  = (int)($ds['ontime'] ?? 0);
              $doctorOverdue = (int)($ds['overdue'] ?? 0);
              $p = $doctorTotal > 0 ? round(($doctorOntime / $doctorTotal) * 100, 1) : 0;
              $c = $p >= 95 ? 'success' : ($p >= 80 ? 'warning text-dark' : 'danger');
          ?>
            <tr>
              <td class="fw-semibold text-primary"><?= e($ds['doctor'] ?? '-') ?></td>
              <td class="text-center"><?= number_format($doctorTotal) ?></td>
              <td class="text-center"><span class="text-success fw-bold"><?= number_format($doctorOntime) ?></span></td>
              <td class="text-center"><span class="text-danger fw-bold"><?= number_format($doctorOverdue) ?></span></td>
              <td class="text-center">
                <span class="badge bg-<?= $c ?>"><?= $p ?>%</span>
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
          <?php foreach ($rows as $i => $r):
              $deadline      = $r['display_doctor_deadline'] ?? null;
              $od            = $r['display_doctor_overdue_days'] ?? null;
              $chartStatus   = $r['chart_status'] ?? '';
              $rowClass      = ($od !== null && $od > 0)
                  ? 'overdue-row'
                  : ($chartStatus === 'เสร็จสิ้นกระบวนการ' ? 'ontime-row' : '');
              $deadlineClass = ($od !== null && $od > 0) ? 'text-danger fw-semibold' : '';
          ?>
            <tr class="<?= e($rowClass) ?>">
              <td><?= $i + 1 ?></td>
              <td><code style="font-size:.8rem"><?= e($r['an'] ?? '') ?></code></td>
              <td><small><?= e($r['hn'] ?? '') ?></small></td>
              <td><?= e($r['patient_name'] ?? '-') ?></td>
              <td style="white-space:nowrap"><?= e(formatThaiDate($r['admit_date'] ?? null)) ?></td>
              <td style="white-space:nowrap"><?= e(formatThaiDate($r['discharge_date'] ?? null)) ?></td>
              <td style="font-size:.8rem" class="text-primary"><?= e($r['doctor_name_text'] ?? '-') ?></td>
              <td style="white-space:nowrap"><?= e(formatThaiDate($r['chart_received_date'] ?? null)) ?></td>
              <td style="white-space:nowrap"><?= e(formatThaiDate($r['sent_to_doctor_date'] ?? null)) ?></td>
              <td style="white-space:nowrap" class="<?= e($deadlineClass) ?>"><?= e(formatThaiDate($deadline)) ?></td>
              <td style="white-space:nowrap"><?= e(formatThaiDate($r['doctor_received_date'] ?? null)) ?></td>
              <td class="text-center">
                <?php if ($od !== null): ?>
                  <?php if ($od > 0): ?>
                    <span class="overdue-pill overdue-late">+<?= $od ?> วัน</span>
                  <?php elseif ($od === 0): ?>
                    <span class="overdue-pill overdue-today">0 วัน</span>
                  <?php else: ?>
                    <span class="overdue-pill overdue-ontime"><?= $od ?> วัน</span>
                  <?php endif; ?>
                <?php else: ?>
                  -
                <?php endif; ?>
              </td>
              <td style="white-space:nowrap"><?= e(formatThaiDate($r['sent_to_audit_date'] ?? null)) ?></td>
              <td style="white-space:nowrap"><?= e(formatThaiDate($r['audit_received_date'] ?? null)) ?></td>
              <td><?= statusBadgeHtml($chartStatus) ?></td>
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
$(document).ready(function () {
  $("#monthlyTable").DataTable({
    pageLength: 50,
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
