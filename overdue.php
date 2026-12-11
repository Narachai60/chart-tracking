<?php
// overdue.php - รายงานชาร์ทเกินกำหนด
require_once 'config/database.php';
require_once 'includes/app_helpers.php';
requireLogin();

$pageTitle = 'ชาร์ทเกินกำหนด';

$db = getMySQLConn();

// Sargable WHERE: ครอบคลุมทั้งชาร์ทเกินกำหนดแพทย์ (>7 วัน) และเกินกำหนด Audit (>5 วัน) ที่ยังไม่ได้รับคืน
$overdue = $db->query("
    SELECT
        c.id,
        c.an,
        c.patient_name,
        c.doctor_name_text,
        c.discharge_date,
        c.chart_received_date,
        c.sent_to_doctor_date,
        c.doctor_received_date,
        c.sent_to_audit_date,
        c.audit_received_date,
        c.chart_status,

        DATE_ADD(c.sent_to_doctor_date, INTERVAL 7 DAY) AS doctor_deadline,
        CASE
            WHEN c.sent_to_doctor_date IS NOT NULL
            THEN DATEDIFF(IFNULL(c.doctor_received_date, CURDATE()), DATE_ADD(c.sent_to_doctor_date, INTERVAL 7 DAY))
            ELSE NULL
        END AS doctor_overdue_days,

        DATE_ADD(c.sent_to_audit_date, INTERVAL 5 DAY) AS audit_deadline,
        CASE
            WHEN c.sent_to_audit_date IS NOT NULL
            THEN DATEDIFF(IFNULL(c.audit_received_date, CURDATE()), DATE_ADD(c.sent_to_audit_date, INTERVAL 5 DAY))
            ELSE NULL
        END AS audit_overdue_days

    FROM chart_tracking c
    WHERE
        (
            c.doctor_received_date IS NULL
            AND c.sent_to_doctor_date IS NOT NULL
            AND c.sent_to_doctor_date < DATE_SUB(CURDATE(), INTERVAL 7 DAY)
        )
        OR
        (
            c.audit_received_date IS NULL
            AND c.sent_to_audit_date IS NOT NULL
            AND c.sent_to_audit_date < DATE_SUB(CURDATE(), INTERVAL 5 DAY)
        )
    ORDER BY
        GREATEST(
            IFNULL(
                CASE WHEN c.doctor_received_date IS NULL AND c.sent_to_doctor_date IS NOT NULL
                     THEN DATEDIFF(CURDATE(), DATE_ADD(c.sent_to_doctor_date, INTERVAL 7 DAY))
                     ELSE 0 END,
                0
            ),
            IFNULL(
                CASE WHEN c.audit_received_date IS NULL AND c.sent_to_audit_date IS NOT NULL
                     THEN DATEDIFF(CURDATE(), DATE_ADD(c.sent_to_audit_date, INTERVAL 5 DAY))
                     ELSE 0 END,
                0
            )
        ) DESC
")->fetchAll();

$viewerMode = isViewer();

ob_start();
?>

<?php if (count($overdue) === 0): ?>
<div class="card border-success mb-4">
  <div class="card-body d-flex align-items-center gap-3 text-success py-4">
    <i class="bi bi-check-circle-fill fs-2"></i>
    <div>
      <h6 class="fw-bold mb-1">ไม่มีชาร์ทเกินกำหนดในขณะนี้</h6>
      <div class="small text-muted">ชาร์ททั้งหมดที่ส่งแพทย์และส่ง Audit ยังอยู่ภายในระยะเวลาที่กำหนด (≤7 วัน / ≤5 วัน)</div>
    </div>
  </div>
</div>
<?php else: ?>
<div class="alert alert-danger d-flex align-items-center gap-3 mb-4">
  <i class="bi bi-exclamation-triangle-fill fs-4"></i>
  <div>
    <strong>พบ <?= number_format(count($overdue)) ?> รายการ</strong> ที่เกินกำหนดและยังไม่ได้รับชาร์ทคืน (แพทย์ &gt; 7 วัน หรือ Audit &gt; 5 วัน)
  </div>
</div>
<?php endif; ?>

<div class="card">
  <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
    <h6 class="mb-0 fw-bold"><i class="bi bi-alarm text-danger me-2"></i>ชาร์ทที่เกินกำหนดส่ง</h6>
    <span class="badge bg-danger"><?= number_format(count($overdue)) ?> รายการ</span>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table id="overdueTable" class="table table-hover mb-0">
        <thead>
          <tr>
            <th>#</th>
            <th>AN</th>
            <th>ชื่อผู้ป่วย</th>
            <th>แพทย์</th>
            <th>วันจำหน่าย</th>
            <th>ประเภทเกินกำหนด</th>
            <th>วันที่ส่ง</th>
            <th>กำหนดส่ง</th>
            <th class="text-center">เกินกำหนด (วัน)</th>
            <th>สถานะ</th>
            <?php if (!$viewerMode): ?>
            <th class="text-center no-print">จัดการ</th>
            <?php endif; ?>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($overdue as $i => $r):
            $docLate   = ($r['doctor_received_date'] === null && $r['doctor_overdue_days'] !== null && (int)$r['doctor_overdue_days'] > 0);
            $auditLate = ($r['audit_received_date'] === null && $r['audit_overdue_days'] !== null && (int)$r['audit_overdue_days'] > 0);

            if ($docLate && $auditLate) {
                $lateType   = 'แพทย์ + Audit';
                $lateBadge  = 'overdue-pill overdue-late';
                $sentDate   = $r['sent_to_doctor_date'];
                $deadlineDt = $r['doctor_deadline'];
                $overdayNum = max((int)$r['doctor_overdue_days'], (int)$r['audit_overdue_days']);
            } elseif ($docLate) {
                $lateType   = 'แพทย์ (≤7 วัน)';
                $lateBadge  = 'overdue-pill overdue-late';
                $sentDate   = $r['sent_to_doctor_date'];
                $deadlineDt = $r['doctor_deadline'];
                $overdayNum = (int)$r['doctor_overdue_days'];
            } else {
                $lateType   = 'Audit (≤5 วัน)';
                $lateBadge  = 'overdue-pill overdue-today';
                $sentDate   = $r['sent_to_audit_date'];
                $deadlineDt = $r['audit_deadline'];
                $overdayNum = (int)$r['audit_overdue_days'];
            }

            $urgency = $overdayNum > 14 ? 'danger' : ($overdayNum > 7 ? 'warning text-dark' : 'secondary');
        ?>
        <tr class="overdue-row">
          <td><?= $i + 1 ?></td>
          <td><code><?= e($r['an']) ?></code></td>
          <td class="fw-semibold"><?= e($r['patient_name']) ?></td>
          <td class="text-primary" style="font-size:.85rem"><?= e($r['doctor_name_text'] ?: '-') ?></td>
          <td style="white-space:nowrap"><?= e(formatThaiDate($r['discharge_date'])) ?></td>
          <td><span class="<?= e($lateBadge) ?>"><?= e($lateType) ?></span></td>
          <td style="white-space:nowrap"><?= e(formatThaiDate($sentDate)) ?></td>
          <td class="text-danger fw-semibold" style="white-space:nowrap"><?= e(formatThaiDate($deadlineDt)) ?></td>
          <td class="text-center" data-order="<?= $overdayNum ?>">
            <span class="badge bg-<?= $urgency ?>">เกิน <?= $overdayNum ?> วัน</span>
          </td>
          <td><?= statusBadgeHtml($r['chart_status']) ?></td>
          <?php if (!$viewerMode): ?>
          <td class="text-center no-print">
            <a href="chart_edit.php?id=<?= (int)$r['id'] ?>" class="btn btn-sm btn-outline-primary" title="แก้ไข">
              <i class="bi bi-pencil"></i>
            </a>
          </td>
          <?php endif; ?>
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
  if ($("#overdueTable tbody tr").length > 0) {
    $("#overdueTable").DataTable({
      order: [[8, 'desc']],
      pageLength: 25,
      buttons: [
        { extend: 'excel', text: '<i class="bi bi-file-earmark-excel me-1"></i>Excel', className: 'btn-sm btn-success' },
        { extend: 'print', text: '<i class="bi bi-printer me-1"></i>พิมพ์', className: 'btn-sm btn-secondary' }
      ]
    });
  }
});
</script>
JS;

include 'includes/header.php';
echo $content;
include 'includes/footer.php';
