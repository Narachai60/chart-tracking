<?php
// overdue.php - รายงานชาร์ทเกินกำหนด
require_once 'config/database.php';
requireLogin();
$pageTitle = 'ชาร์ทเกินกำหนด';

$db = getMySQLConn();
$overdue = $db->query("

SELECT
    c.*,
    d.doctor_name,

    -- 🔵 Doctor deadline
    DATE_ADD(c.sent_to_doctor_date, INTERVAL 7 DAY) AS doctor_deadline,

    -- 🔴 วันเกินกำหนด (แพทย์)
    DATEDIFF(
        IFNULL(c.doctor_received_date, CURDATE()),
        DATE_ADD(c.sent_to_doctor_date, INTERVAL 7 DAY)
    ) AS doctor_overdue_days,

    -- 🟣 Audit deadline
    DATE_ADD(c.sent_to_audit_date, INTERVAL 5 DAY) AS audit_deadline,

    -- 🟠 วันเกินกำหนด (audit)
    DATEDIFF(
        IFNULL(c.audit_received_date, CURDATE()),
        DATE_ADD(c.sent_to_audit_date, INTERVAL 5 DAY)
    ) AS audit_overdue_days

FROM chart_tracking c
LEFT JOIN doctors d ON c.doctor_id = d.id
WHERE
(
    c.doctor_received_date IS NULL
    AND DATE_ADD(c.sent_to_doctor_date, INTERVAL 7 DAY) < CURDATE()
)
")->fetchAll();

ob_start();
?>
<div class="alert alert-danger d-flex align-items-center gap-3 mb-4">
  <i class="bi bi-exclamation-triangle-fill fs-4"></i>
  <div>
    <strong>พบ <?= count($overdue) ?> รายการ</strong>ที่เกินกำหนดหรือยังไม่ได้รับชาร์ทคืนภายในกำหนด
  </div>
</div>

<div class="card">
  <div class="card-header bg-white py-3">
    <h6 class="mb-0 fw-bold"><i class="bi bi-alarm text-danger me-2"></i>ชาร์ทที่เกินกำหนดส่ง</h6>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table id="overdueTable" class="table table-hover mb-0">
        <thead>
          <tr>
            <th>#</th><th>AN</th><th>ชื่อผู้ป่วย</th>
            <th>แพทย์</th><th>วันจำหน่าย</th>
            <th>วันรับชาร์ท</th><th>กำหนดส่ง</th>
            <th>วันรับคืน</th><th>เกินกำหนด (วัน)</th>
            <th>สถานะ</th><th>จัดการ</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($overdue as $i => $r):
            $overdayNum = $r['doctor_overdue_days'] ?? $r['days_past_deadline'] ?? 0;
            $urgency = $overdayNum > 14 ? 'danger' : ($overdayNum > 7 ? 'warning' : 'secondary');
        ?>
        <tr class="overdue-row">
          <td><?= $i + 1 ?></td>
          <td><code><?= htmlspecialchars($r['an']) ?></code></td>
          <td class="fw-semibold"><?= htmlspecialchars($r['patient_name']) ?></td>
          <td class="text-primary" style="font-size:.85rem"><?= htmlspecialchars($r['doctor_name_text'] ?: '-') ?></td>
          <td><?= $r['discharge_date'] ? date('d/m/Y', strtotime($r['discharge_date'])) : '-' ?></td>
          <td><?= $r['chart_received_date'] ? date('d/m/Y', strtotime($r['chart_received_date'])) : '-' ?></td>
          <td class="text-danger fw-semibold"><?= $r['doctor_deadline'] ? date('d/m/Y', strtotime($r['doctor_deadline'])) : '-' ?></td>
          <td><?= $r['doctor_received_date'] ? date('d/m/Y', strtotime($r['doctor_received_date'])) : '<span class="text-danger">ยังไม่รับ</span>' ?></td>
<td class="text-center" data-order="<?= (int)$overdayNum ?>">
    <span class="badge bg-<?= $urgency ?> fs-6">
        <?= abs((int)$overdayNum) ?> วัน
    </span>
</td>
          <td><span class="badge bg-warning text-dark"><?= htmlspecialchars($r['chart_status']) ?></span></td>
          <td>
            <a href="chart_edit.php?id=<?= $r['id'] ?>" class="btn btn-sm btn-outline-primary">
              <i class="bi bi-pencil"></i>
            </a>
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
  $("#overdueTable").DataTable({
    order: [[8, 'desc']],
    pageLength: 25,
    language: { url: "https://cdn.datatables.net/plug-ins/2.0.8/i18n/th.json" },
    dom: "<'row mb-2'<'col-sm-6'B><'col-sm-6'f>><'row'<'col-12'tr>><'row mt-2'<'col-sm-5'i><'col-sm-7'p>>",
    buttons: [
      { extend: 'excel', text: '<i class="bi bi-file-earmark-excel me-1"></i>Excel', className: 'btn-sm btn-success' }
    ]
  });
});
</script>
JS;
include 'includes/header.php';
echo $content;
include 'includes/footer.php';
