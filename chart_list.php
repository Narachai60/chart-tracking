<?php
// chart_list.php - รายการชาร์ททั้งหมด
require_once 'config/database.php';
requireLogin();
$pageTitle = 'รายการชาร์ทผู้ป่วยใน';

$db = getMySQLConn();
$doctors = $db->query("SELECT id, doctor_name FROM doctors WHERE is_active=1 ORDER BY doctor_name")->fetchAll();

// สถิติสรุป
$stats = $db->query("
    SELECT
        COUNT(*) as total,
        SUM(chart_status='เสร็จสิ้นกระบวนการ') as completed,
        SUM(chart_status='รอดำเนินการ') as pending,
        SUM(doctor_overdue_days > 0) as overdue,
        SUM(discharge_month = MONTH(NOW()) AND discharge_year = YEAR(NOW())) as this_month
    FROM chart_tracking
")->fetch();

ob_start();
?>
<!-- STAT CARDS -->
<div class="row g-3 mb-4">
  <?php
  $cards = [
    ['label'=>'ทั้งหมด','value'=>$stats['total'],'icon'=>'journal-text','color'=>'primary','bg'=>'#1a5276'],
    ['label'=>'เสร็จสิ้น','value'=>$stats['completed'],'icon'=>'check-circle','color'=>'success','bg'=>'#27ae60'],
    ['label'=>'รอดำเนินการ','value'=>$stats['pending'],'icon'=>'hourglass-split','color'=>'warning','bg'=>'#e67e22'],
    ['label'=>'เกินกำหนด','value'=>$stats['overdue'],'icon'=>'exclamation-triangle','color'=>'danger','bg'=>'#c0392b'],
    ['label'=>'เดือนนี้','value'=>$stats['this_month'],'icon'=>'calendar-check','color'=>'info','bg'=>'#2980b9'],
  ];
  foreach ($cards as $c): ?>
  <div class="col-6 col-md-4 col-xl">
    <div class="card stat-card">
      <div class="card-body d-flex align-items-center gap-3 py-3">
        <div class="stat-icon text-white" style="background:<?= $c['bg'] ?>">
          <i class="bi bi-<?= $c['icon'] ?>"></i>
        </div>
        <div>
          <div class="fs-4 fw-bold text-<?= $c['color'] ?>"><?= number_format($c['value']) ?></div>
          <div class="text-muted" style="font-size:.8rem"><?= $c['label'] ?></div>
        </div>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<!-- FILTER ROW -->
<div class="card mb-3">
  <div class="card-body py-3">
    <div class="row g-2 align-items-end">
      <div class="col-md-3">
        <label class="form-label mb-1 fw-semibold" style="font-size:.85rem">เดือนจำหน่าย</label>
        <select id="filterMonth" class="form-select form-select-sm select2">
          <option value="">-- ทุกเดือน --</option>
          <?php
          $months = ['มกราคม','กุมภาพันธ์','มีนาคม','เมษายน','พฤษภาคม','มิถุนายน',
                     'กรกฎาคม','สิงหาคม','กันยายน','ตุลาคม','พฤศจิกายน','ธันวาคม'];
          foreach ($months as $i => $m): ?>
          <option value="<?= $i+1 ?>"><?= $m ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-3">
        <label class="form-label mb-1 fw-semibold" style="font-size:.85rem">แพทย์</label>
        <select id="filterDoctor" class="form-select form-select-sm select2">
          <option value="">-- ทุกคน --</option>
          <?php foreach ($doctors as $d): ?>
          <option value="<?= htmlspecialchars($d['doctor_name']) ?>"><?= htmlspecialchars($d['doctor_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-3">
        <label class="form-label mb-1 fw-semibold" style="font-size:.85rem">สถานะ</label>
        <select id="filterStatus" class="form-select form-select-sm select2">
          <option value="">-- ทุกสถานะ --</option>
          <option>รอดำเนินการ</option><option>ส่งแพทย์แล้ว</option><option>รับชาร์ทคืน</option>
          <option>ส่ง Audit แล้ว</option><option>รอส่งเคลม</option><option>ส่งเคลมแล้ว</option>
          <option>เสร็จสิ้นกระบวนการ</option>
        </select>
      </div>
      <div class="col-md-3">
        <button class="btn btn-primary btn-sm w-100" onclick="applyFilters()">
          <i class="bi bi-funnel me-1"></i>กรอง
        </button>
      </div>
    </div>
  </div>
</div>

<!-- MAIN TABLE -->
<div class="card">
  <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
    <span class="fw-bold"><i class="bi bi-table text-primary me-2"></i>รายการชาร์ทผู้ป่วยใน</span>
    <a href="chart_add.php" class="btn btn-sm btn-primary"><i class="bi bi-plus-circle me-1"></i>เพิ่มรายการ</a>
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
            <th rowspan="3" class="align-middle text-center" style="background:#f8d7da">วันที่รับชาร์ท</th>
            <th colspan="4" class="text-center" style="background:#d4edda">วันที่ส่งแพทย์เจ้าของไข้</th>
            <th colspan="4" class="text-center" style="background:#d1ecf1">วันที่ส่งแพทย์ Audit</th>
            <th rowspan="3" class="align-middle text-center" style="background:#fff3cd">สถานะสรุป Chart</th>
            <th rowspan="3" class="align-middle text-center">จัดการ</th>
          </tr>
          <tr>
            <th colspan="4" class="text-center" style="background:#d4edda;font-size:.75rem">(สรุปชาร์จไม่เกิน 7 วัน)</th>
            <th colspan="4" class="text-center" style="background:#d1ecf1;font-size:.75rem">(สรุปชาร์จไม่เกิน 5 วัน)</th>
          </tr>
          <tr>
            <th class="text-center" style="background:#d4edda;font-size:.75rem">วันที่ส่งชาร์ท</th>
            <th class="text-center" style="background:#d4edda;font-size:.75rem">กำหนดส่ง</th>
            <th class="text-center" style="background:#d4edda;font-size:.75rem">วันที่รับชาร์ท</th>
            <th class="text-center" style="background:#d4edda;font-size:.75rem">เกินกำหนด</th>
            <th class="text-center" style="background:#d1ecf1;font-size:.75rem">วันที่ส่งชาร์ท</th>
            <th class="text-center" style="background:#d1ecf1;font-size:.75rem">กำหนดส่ง</th>
            <th class="text-center" style="background:#d1ecf1;font-size:.75rem">วันที่รับชาร์ท</th>
            <th class="text-center" style="background:#d1ecf1;font-size:.75rem">เกินกำหนด</th>
          </tr>
        </thead>
        <tbody></tbody>
      </table>
    </div>
  </div>
</div>
<?php
$content = ob_get_clean();
$extraScripts = <<<'JS'
<script>
let table;

const statusColors = {
  'เสร็จสิ้นกระบวนการ':'success','ส่งเคลมแล้ว':'info',
  'รอส่งเคลม':'warning','รอดำเนินการ':'secondary',
  'ส่งแพทย์แล้ว':'primary','รับชาร์ทคืน':'info',
  'ส่ง Audit แล้ว':'dark'
};

$(document).ready(function() {


function renderOverdue(d) {
    if (d === null || d === '') return '-';
    const n = parseInt(d);
    if (n > 0)  return `<span class="badge bg-danger">เกิน ${n} วัน</span>`;
    if (n === 0) return `<span class="badge bg-warning text-dark">ครบกำหนดวันนี้</span>`;
    // n < 0 = ยังอยู่ในช่วงเวลา
    return `<span class="badge bg-success">ทันเวลา (เหลือ ${Math.abs(n)} วัน)</span>`;
}
table = $('#chartTable').DataTable({
  processing: true,
  serverSide: false,
  ajax: { url: 'api/chart_data.php', type: 'GET' },
  columns: [
    { data: null, render: (d,t,r,m) => m.row + 1, orderable: false },
    { data: 'an', render: d => `<code>${d}</code>` },
    { data: 'hn', render: d => `<small>${d}</small>` },
    { data: 'patient_name' },
    { data: 'admit_date' },
    { data: 'discharge_date' },
    { data: 'doctor_name_text', render: d => `<small class="text-primary">${d||'-'}</small>` },
    // วันที่รับชาร์ท
    { data: 'chart_received_date', render: d => `<span class="badge bg-danger">${d||'-'}</span>` },
    // กลุ่มแพทย์เจ้าของไข้ (7 วัน)
    { data: 'sent_to_doctor_date',    render: d => d || '-' },
    { data: 'doctor_due_date',        render: d => d || '-' },
    { data: 'doctor_received_date',   render: d => d || '-' },
{ data: 'doctor_overdue_days', render: d => renderOverdue(d) },
    // กลุ่มแพทย์ Audit (5 วัน)
    { data: 'sent_to_audit_date',     render: d => d || '-' },
    { data: 'audit_due_date',         render: d => d || '-' },
    { data: 'audit_received_date',    render: d => d || '-' },
{ data: 'audit_overdue_days',  render: d => renderOverdue(d) },
    // สถานะ
    {
      data: 'chart_status',
      render: d => `<span class="badge bg-${statusColors[d]||'secondary'}">${d}</span>`
    },
    // จัดการ
    {
      data: 'id',
      orderable: false,
      render: function(d, t, r) {
        return `<div class="d-flex gap-1">
          <a href="chart_edit.php?id=${d}" class="btn btn-xs btn-outline-primary" style="font-size:.75rem;padding:.2rem .4rem"><i class="bi bi-pencil"></i></a>
          <button onclick="deleteChart(${d},'${r.patient_name}')" class="btn btn-xs btn-outline-danger" style="font-size:.75rem;padding:.2rem .4rem"><i class="bi bi-trash"></i></button>
        </div>`;
      }
    }
  ],
  // ต้องบอก DataTable ว่า header มี 3 แถว
  orderCellsTop: true,
  fixedHeader: true,
  order: [[5, 'desc']]
});
});

function applyFilters() {
  const month  = $('#filterMonth').val();
  const doctor = $('#filterDoctor').val();
  const status = $('#filterStatus').val();
  table.ajax.url(`api/chart_data.php?month=${encodeURIComponent(month)}&doctor=${encodeURIComponent(doctor)}&status=${encodeURIComponent(status)}`).load();
}

function deleteChart(id, name) {
  Swal.fire({
    title: 'ยืนยันการลบ?',
    html: `ลบชาร์ท <b>${name}</b>?`,
    icon: 'warning',
    showCancelButton: true,
    confirmButtonColor: '#d33',
    confirmButtonText: 'ลบ',
    cancelButtonText: 'ยกเลิก'
  }).then(r => {
    if (!r.isConfirmed) return;
    $.post('api/chart_delete.php', {id}, function(res) {
      if (res.success) {
        Swal.fire('ลบสำเร็จ','','success');
        table.ajax.reload();
      } else Swal.fire('ผิดพลาด', res.message, 'error');
    });
  });
}
</script>
JS;

include 'includes/header.php';
echo $content;
include 'includes/footer.php';
