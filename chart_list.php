<?php
// chart_list.php - รายการชาร์ททั้งหมด
require_once 'config/database.php';
require_once 'includes/app_helpers.php';
requireLogin();

$pageTitle = 'รายการชาร์ทผู้ป่วยใน';

$db = getMySQLConn();
$doctors = $db->query("SELECT id, doctor_name FROM doctors WHERE is_active=1 ORDER BY doctor_name")->fetchAll();

// สถิติสรุป (ใช้ SLA มาตรฐาน: sent_to_doctor_date + 7 วัน)
$stats = $db->query("
    SELECT
        COUNT(*) AS total,
        SUM(chart_status = 'เสร็จสิ้นกระบวนการ') AS completed,
        SUM(chart_status = 'รอดำเนินการ') AS pending,
        SUM(
            CASE
                WHEN sent_to_doctor_date IS NOT NULL
                 AND DATE_ADD(sent_to_doctor_date, INTERVAL 7 DAY) < IFNULL(doctor_received_date, CURDATE())
                THEN 1 ELSE 0
            END
        ) AS overdue,
        SUM(discharge_month = MONTH(NOW()) AND discharge_year = YEAR(NOW())) AS this_month
    FROM chart_tracking
")->fetch();

$viewerMode = isViewer();
$curYearCe  = (int)date('Y');
$curYearBe  = ceToBeYear($curYearCe);

ob_start();
?>
<!-- STAT CARDS -->
<div class="row g-3 mb-4">
  <?php
  $cards = [
    ['label' => 'ทั้งหมด',      'value' => (int)($stats['total'] ?? 0),      'icon' => 'journal-text',         'color' => 'primary', 'iconCls' => 'stat-icon-primary'],
    ['label' => 'เสร็จสิ้น',    'value' => (int)($stats['completed'] ?? 0),  'icon' => 'check-circle',         'color' => 'success', 'iconCls' => 'stat-icon-success'],
    ['label' => 'รอดำเนินการ',  'value' => (int)($stats['pending'] ?? 0),    'icon' => 'hourglass-split',      'color' => 'warning', 'iconCls' => 'stat-icon-warning'],
    ['label' => 'เกินกำหนด',    'value' => (int)($stats['overdue'] ?? 0),    'icon' => 'exclamation-triangle', 'color' => 'danger',  'iconCls' => 'stat-icon-danger'],
    ['label' => 'เดือนนี้',     'value' => (int)($stats['this_month'] ?? 0), 'icon' => 'calendar-check',       'color' => 'info',    'iconCls' => 'stat-icon-info'],
  ];
  foreach ($cards as $c): ?>
  <div class="col-6 col-md-4 col-xl">
    <div class="card stat-card">
      <div class="card-body d-flex align-items-center gap-3 py-3">
        <div class="stat-icon <?= e($c['iconCls']) ?>">
          <i class="bi bi-<?= e($c['icon']) ?>"></i>
        </div>
        <div>
          <div class="fs-4 fw-bold text-<?= e($c['color']) ?>"><?= number_format($c['value']) ?></div>
          <div class="text-muted" style="font-size:.82rem"><?= e($c['label']) ?></div>
        </div>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<!-- FILTER ROW -->
<div class="card mb-3 no-print">
  <div class="card-body py-3">
    <div class="row g-2 align-items-end">
      <div class="col-md-2">
        <label for="filterMonth" class="form-label mb-1 fw-semibold" style="font-size:.85rem">เดือนจำหน่าย</label>
        <select id="filterMonth" class="form-select form-select-sm select2">
          <option value="">-- ทุกเดือน --</option>
          <?php
          $months = ['มกราคม','กุมภาพันธ์','มีนาคม','เมษายน','พฤษภาคม','มิถุนายน',
                     'กรกฎาคม','สิงหาคม','กันยายน','ตุลาคม','พฤศจิกายน','ธันวาคม'];
          foreach ($months as $i => $m): ?>
          <option value="<?= $i + 1 ?>"><?= e($m) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-2">
        <label for="filterYear" class="form-label mb-1 fw-semibold" style="font-size:.85rem">ปี (พ.ศ.)</label>
        <select id="filterYear" class="form-select form-select-sm select2">
          <option value="">-- ทุกปี --</option>
          <?php for ($yCe = $curYearCe; $yCe >= $curYearCe - 4; $yCe--): ?>
          <option value="<?= $yCe ?>">พ.ศ. <?= ceToBeYear($yCe) ?></option>
          <?php endfor; ?>
        </select>
      </div>
      <div class="col-md-3">
        <label for="filterDoctor" class="form-label mb-1 fw-semibold" style="font-size:.85rem">แพทย์</label>
        <select id="filterDoctor" class="form-select form-select-sm select2">
          <option value="">-- ทุกคน --</option>
          <?php foreach ($doctors as $d): ?>
          <option value="<?= (int)$d['id'] ?>"><?= e($d['doctor_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-3">
        <label for="filterStatus" class="form-label mb-1 fw-semibold" style="font-size:.85rem">สถานะ</label>
        <select id="filterStatus" class="form-select form-select-sm select2">
          <option value="">-- ทุกสถานะ --</option>
          <option value="รอดำเนินการ">รอดำเนินการ</option>
          <option value="ส่งแพทย์แล้ว">ส่งแพทย์แล้ว</option>
          <option value="รับชาร์ทคืน">รับชาร์ทคืน</option>
          <option value="ส่ง Audit แล้ว">ส่ง Audit แล้ว</option>
          <option value="รอส่งเคลม">รอส่งเคลม</option>
          <option value="ส่งเคลมแล้ว">ส่งเคลมแล้ว</option>
          <option value="เสร็จสิ้นกระบวนการ">เสร็จสิ้นกระบวนการ</option>
        </select>
      </div>
      <div class="col-md-2 d-flex gap-1">
        <button type="button" class="btn btn-primary btn-sm flex-fill" onclick="applyFilters()">
          <i class="bi bi-funnel me-1"></i>กรอง
        </button>
        <button type="button" class="btn btn-outline-secondary btn-sm" onclick="resetFilters()" title="ล้างตัวกรอง">
          <i class="bi bi-arrow-counterclockwise"></i>
        </button>
      </div>
    </div>
  </div>
</div>

<!-- MAIN TABLE -->
<div class="card">
  <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
    <span class="fw-bold"><i class="bi bi-table text-primary me-2"></i>รายการชาร์ทผู้ป่วยใน</span>
    <?php if (!$viewerMode): ?>
    <a href="chart_add.php" class="btn btn-sm btn-primary no-print"><i class="bi bi-plus-circle me-1"></i>เพิ่มรายการ</a>
    <?php endif; ?>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table id="chartTable" class="table table-hover table-sm table-bordered mb-0" style="width:100%">
        <thead>
          <tr>
            <th rowspan="3" class="align-middle text-center">#</th>
            <th rowspan="3" class="align-middle text-center">AN</th>
            <th rowspan="3" class="align-middle text-center">HN</th>
            <th rowspan="3" class="align-middle text-center">ชื่อผู้ป่วย</th>
            <th rowspan="3" class="align-middle text-center">วันที่รับตัว</th>
            <th rowspan="3" class="align-middle text-center">วันที่จำหน่าย</th>
            <th rowspan="3" class="align-middle text-center">แพทย์ผู้ดูแลผู้ป่วย</th>
            <th rowspan="3" class="align-middle text-center th-group-receive">วันที่รับชาร์ท</th>
            <th colspan="4" class="text-center th-group-doctor">วันที่ส่งแพทย์เจ้าของไข้</th>
            <th colspan="4" class="text-center th-group-audit">วันที่ส่งแพทย์ Audit</th>
            <th rowspan="3" class="align-middle text-center th-group-status">สถานะสรุป Chart</th>
            <th rowspan="3" class="align-middle text-center no-print">จัดการ</th>
          </tr>
          <tr>
            <th colspan="4" class="text-center th-group-doctor" style="font-size:.75rem">(สรุปชาร์จไม่เกิน 7 วัน)</th>
            <th colspan="4" class="text-center th-group-audit" style="font-size:.75rem">(สรุปชาร์จไม่เกิน 5 วัน)</th>
          </tr>
          <tr>
            <th class="text-center th-group-doctor" style="font-size:.75rem">วันที่ส่งชาร์ท</th>
            <th class="text-center th-group-doctor" style="font-size:.75rem">กำหนดส่ง</th>
            <th class="text-center th-group-doctor" style="font-size:.75rem">วันที่รับชาร์ท</th>
            <th class="text-center th-group-doctor" style="font-size:.75rem">เกินกำหนด</th>
            <th class="text-center th-group-audit" style="font-size:.75rem">วันที่ส่งชาร์ท</th>
            <th class="text-center th-group-audit" style="font-size:.75rem">กำหนดส่ง</th>
            <th class="text-center th-group-audit" style="font-size:.75rem">วันที่รับชาร์ท</th>
            <th class="text-center th-group-audit" style="font-size:.75rem">เกินกำหนด</th>
          </tr>
        </thead>
        <tbody></tbody>
      </table>
    </div>
  </div>
</div>
<?php
$content = ob_get_clean();

$isViewerJs = $viewerMode ? 'true' : 'false';
$extraScripts = <<<JS
<script>
const IS_VIEWER = {$isViewerJs};
const esc = v => (window.escapeHtml
  ? window.escapeHtml(v)
  : String(v ?? '').replace(/[&<>"']/g, s => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[s])));

const STATUS_PILL_MAP = {
  'รอดำเนินการ'       : 'status-pill status-pending',
  'ส่งแพทย์แล้ว'      : 'status-pill status-sent-doc',
  'รับชาร์ทคืน'       : 'status-pill status-returned-doc',
  'ส่ง Audit แล้ว'    : 'status-pill status-sent-audit',
  'รอส่งเคลม'         : 'status-pill status-wait-claim',
  'ส่งเคลมแล้ว'       : 'status-pill status-claimed',
  'เสร็จสิ้นกระบวนการ' : 'status-pill status-done'
};

let table;

function renderOverdue(d) {
  if (d === null || d === undefined || d === '') return '-';
  const n = parseInt(d, 10);
  if (isNaN(n)) return '-';
  if (n > 0)   return `<span class="overdue-pill overdue-late">เกิน \${n} วัน</span>`;
  if (n === 0) return `<span class="overdue-pill overdue-today">ครบกำหนดวันนี้</span>`;
  return `<span class="overdue-pill overdue-ontime">ทันเวลา (เหลือ \${Math.abs(n)} วัน)</span>`;
}

$(document).ready(function () {
  table = $('#chartTable').DataTable({
    processing: true,
    serverSide: true,
    ajax: {
      url: 'api/chart_data.php',
      type: 'GET',
      data: function (d) {
        d.month     = $('#filterMonth').val()  || '';
        d.year      = $('#filterYear').val()   || '';
        d.doctor_id = $('#filterDoctor').val() || '';
        d.status    = $('#filterStatus').val() || '';
      }
    },
    columns: [
      { data: null, render: (d, t, r, m) => m.settings._iDisplayStart + m.row + 1, orderable: false, searchable: false },
      { data: 'an', render: d => `<code>\${esc(d || '-')}</code>` },
      { data: 'hn', render: d => `<small>\${esc(d || '-')}</small>` },
      { data: 'patient_name', render: d => esc(d || '-') },
      { data: 'admit_date', render: d => esc(d || '-') },
      { data: 'discharge_date', render: d => esc(d || '-') },
      { data: 'doctor_name_text', render: d => `<small class="text-primary">\${esc(d || '-')}</small>` },
      { data: 'chart_received_date', render: d => esc(d || '-') },
      { data: 'sent_to_doctor_date', render: d => esc(d || '-') },
      { data: 'doctor_due_date', render: d => esc(d || '-') },
      { data: 'doctor_received_date', render: d => esc(d || '-') },
      { data: 'doctor_overdue_days', render: d => renderOverdue(d) },
      { data: 'sent_to_audit_date', render: d => esc(d || '-') },
      { data: 'audit_due_date', render: d => esc(d || '-') },
      { data: 'audit_received_date', render: d => esc(d || '-') },
      { data: 'audit_overdue_days', render: d => renderOverdue(d) },
      {
        data: 'chart_status',
        render: d => {
          const cls = STATUS_PILL_MAP[d] || 'status-pill status-default';
          return `<span class="\${cls}">\${esc(d || '-')}</span>`;
        }
      },
      {
        data: 'id',
        orderable: false,
        searchable: false,
        className: 'no-print text-center',
        render: function (d, t, r) {
          if (IS_VIEWER) {
            return '<span class="text-muted small">-</span>';
          }
          const safeId = parseInt(d, 10) || 0;
          return `<div class="d-flex gap-1 justify-content-center">
            <a href="chart_edit.php?id=\${safeId}" class="btn btn-xs btn-outline-primary" style="font-size:.75rem;padding:.2rem .45rem" title="แก้ไข"><i class="bi bi-pencil"></i></a>
            <button type="button" class="btn btn-xs btn-outline-danger btn-delete-chart" data-id="\${safeId}" data-name="\${esc(r.patient_name || '')}" style="font-size:.75rem;padding:.2rem .45rem" title="ลบ"><i class="bi bi-trash"></i></button>
          </div>`;
        }
      }
    ],
    orderCellsTop: true,
    order: [[5, 'desc']]
  });

  $('#chartTable').on('click', '.btn-delete-chart', function () {
    const id = parseInt($(this).data('id'), 10) || 0;
    const name = String($(this).data('name') || '');
    if (id) deleteChart(id, name);
  });
});

function applyFilters() {
  if (table) table.ajax.reload();
}

function resetFilters() {
  $('#filterMonth').val('').trigger('change');
  $('#filterYear').val('').trigger('change');
  $('#filterDoctor').val('').trigger('change');
  $('#filterStatus').val('').trigger('change');
  if (table) table.ajax.reload();
}

function deleteChart(id, name) {
  const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
  Swal.fire({
    title: 'ยืนยันการลบ?',
    html: `ลบชาร์ท <b>\${esc(name)}</b>?`,
    icon: 'warning',
    showCancelButton: true,
    confirmButtonColor: '#c0392b',
    confirmButtonText: 'ลบ',
    cancelButtonText: 'ยกเลิก'
  }).then(r => {
    if (!r.isConfirmed) return;
    $.ajax({
      url: 'api/chart_delete.php',
      method: 'POST',
      data: { id: id, _csrf: csrfToken },
      dataType: 'json',
      success: function (res) {
        if (res && res.success) {
          Swal.fire('ลบสำเร็จ', '', 'success');
          table.ajax.reload(null, false);
        } else {
          Swal.fire('ผิดพลาด', (res && res.message) ? res.message : 'ลบข้อมูลไม่สำเร็จ', 'error');
        }
      },
      error: function (xhr) {
        const msg = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : 'ติดต่อ Server ไม่ได้';
        Swal.fire('ผิดพลาด', msg, 'error');
      }
    });
  });
}
</script>
JS;

include 'includes/header.php';
echo $content;
include 'includes/footer.php';
