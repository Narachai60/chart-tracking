<?php
// chart_add.php - เพิ่มรายการชาร์ทแบบ Manual
require_once 'config/database.php';
requireLogin();
$pageTitle = 'เพิ่มรายการชาร์ท (Manual)';

$db = getMySQLConn();
$doctors = $db->query("SELECT id, doctor_name FROM doctors WHERE is_active=1 ORDER BY doctor_name")->fetchAll();

$success = $error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $an             = trim($_POST['an'] ?? '');
        $hn             = trim($_POST['hn'] ?? '');
        $patient_name   = trim($_POST['patient_name'] ?? '');
        $admit_date     = $_POST['admit_date'] ?: null;
        $discharge_date = $_POST['discharge_date'] ?: null;
        $doctor_id      = (int)($_POST['doctor_id'] ?? 0);
        $doctor_name    = trim($_POST['doctor_name_text'] ?? '');
        $chart_received = $_POST['chart_received_date'] ?: null;
        $sent_to_doc    = $_POST['sent_to_doctor_date'] ?: null;
        $doc_received   = $_POST['doctor_received_date'] ?: null;
        $sent_to_audit  = $_POST['sent_to_audit_date'] ?: null;
        $audit_received = $_POST['audit_received_date'] ?: null;
        $chart_status   = $_POST['chart_status'] ?? 'รอดำเนินการ';

        if (!$an || !$hn || !$patient_name) throw new Exception('กรุณากรอก AN, HN และชื่อผู้ป่วย');

        $dis_month = $discharge_date ? (int)date('n', strtotime($discharge_date)) : null;
        $dis_year  = $discharge_date ? (int)date('Y', strtotime($discharge_date)) : null;
        $doc_deadline   = $chart_received ? date('Y-m-d', strtotime($chart_received . ' +7 days')) : null;
        $audit_deadline = $sent_to_audit  ? date('Y-m-d', strtotime($sent_to_audit  . ' +5 days')) : null;

        $doc_overdue = null;
        if ($doc_deadline && $doc_received) {
            $diff = (new DateTime($doc_deadline))->diff(new DateTime($doc_received));
            $doc_overdue = (new DateTime($doc_received)) > (new DateTime($doc_deadline)) ? $diff->days : -$diff->days;
        }
        $audit_overdue = null;
        if ($audit_deadline && $audit_received) {
            $diff = (new DateTime($audit_deadline))->diff(new DateTime($audit_received));
            $audit_overdue = (new DateTime($audit_received)) > (new DateTime($audit_deadline)) ? $diff->days : -$diff->days;
        }

        $db->prepare("INSERT INTO chart_tracking
            (an,hn,patient_name,admit_date,discharge_date,discharge_month,discharge_year,
             doctor_id,doctor_name_text,chart_received_date,sent_to_doctor_date,
             doctor_deadline,doctor_received_date,doctor_overdue_days,
             sent_to_audit_date,audit_deadline,audit_received_date,audit_overdue_days,
             chart_status,created_by)
            VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
        ->execute([
            $an,$hn,$patient_name,$admit_date,$discharge_date,$dis_month,$dis_year,
            $doctor_id ?: null,$doctor_name,$chart_received,$sent_to_doc,
            $doc_deadline,$doc_received,$doc_overdue,
            $sent_to_audit,$audit_deadline,$audit_received,$audit_overdue,
            $chart_status,$_SESSION['user_id']
        ]);
        $success = "เพิ่มชาร์ท AN: {$an} สำเร็จ";
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

ob_start();
?>
<div class="row">
  <div class="col-lg-10 mx-auto">
    <?php if ($success): ?><div class="alert alert-success"><i class="bi bi-check-circle me-2"></i><?= htmlspecialchars($success) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-danger"><i class="bi bi-exclamation-circle me-2"></i><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <div class="card">
      <div class="card-header bg-white py-3 d-flex justify-content-between">
        <h5 class="mb-0 fw-bold"><i class="bi bi-plus-circle text-primary me-2"></i>เพิ่มรายการชาร์ทผู้ป่วยใน</h5>
        <a href="chart_list.php" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>กลับ</a>
      </div>
      <div class="card-body">
        <form method="POST">
          <!-- ข้อมูลผู้ป่วย -->
          <h6 class="text-primary border-bottom pb-2 mb-3"><i class="bi bi-person me-2"></i>ข้อมูลผู้ป่วย</h6>
          <div class="row g-3 mb-4">
            <div class="col-md-2">
              <label class="form-label fw-semibold">AN <span class="text-danger">*</span></label>
              <input type="text" name="an" class="form-control" placeholder="AN Number" required value="<?= htmlspecialchars($_POST['an'] ?? '') ?>">
            </div>
            <div class="col-md-2">
              <label class="form-label fw-semibold">HN <span class="text-danger">*</span></label>
              <input type="text" name="hn" class="form-control" placeholder="HN Number" required value="<?= htmlspecialchars($_POST['hn'] ?? '') ?>">
            </div>
            <div class="col-md-4">
              <label class="form-label fw-semibold">ชื่อ-นามสกุล <span class="text-danger">*</span></label>
              <input type="text" name="patient_name" class="form-control" placeholder="ชื่อ นามสกุล" required value="<?= htmlspecialchars($_POST['patient_name'] ?? '') ?>">
            </div>
            <div class="col-md-4">
              <label class="form-label fw-semibold">แพทย์ผู้ดูแล</label>
              <select name="doctor_id" class="form-select select2" id="doctorSel">
                <option value="">-- เลือกแพทย์ --</option>
                <?php foreach ($doctors as $d): ?>
                <option value="<?= $d['id'] ?>" data-name="<?= htmlspecialchars($d['doctor_name']) ?>"><?= htmlspecialchars($d['doctor_name']) ?></option>
                <?php endforeach; ?>
              </select>
              <input type="hidden" name="doctor_name_text" id="doctorNameText">
            </div>
            <div class="col-md-3">
              <label class="form-label fw-semibold">วันที่รับตัว</label>
              <input type="date" name="admit_date" class="form-control" value="<?= htmlspecialchars($_POST['admit_date'] ?? '') ?>">
            </div>
            <div class="col-md-3">
              <label class="form-label fw-semibold">วันที่จำหน่าย</label>
              <input type="date" name="discharge_date" class="form-control" value="<?= htmlspecialchars($_POST['discharge_date'] ?? '') ?>">
            </div>
          </div>

          <!-- ติดตามชาร์ท -->
          <h6 class="text-success border-bottom pb-2 mb-3"><i class="bi bi-calendar-check me-2"></i>ส่งแพทย์เจ้าของไข้ (≤7 วัน)</h6>
          <div class="row g-3 mb-4">
            <div class="col-md-3">
              <label class="form-label fw-semibold">วันที่รับชาร์ท</label>
              <input type="date" name="chart_received_date" class="form-control" id="chartReceived" value="<?= htmlspecialchars($_POST['chart_received_date'] ?? '') ?>">
            </div>
            <div class="col-md-3">
              <label class="form-label fw-semibold">วันที่ส่งแพทย์เจ้าของไข้</label>
              <input type="date" name="sent_to_doctor_date" class="form-control" value="<?= htmlspecialchars($_POST['sent_to_doctor_date'] ?? '') ?>">
            </div>
            <div class="col-md-3">
              <label class="form-label fw-semibold">กำหนดส่ง (Auto)</label>
              <input type="date" name="doctor_deadline_display" class="form-control" id="docDeadline" readonly style="background:#f8f9fa">
            </div>
            <div class="col-md-3">
              <label class="form-label fw-semibold">วันที่รับชาร์ทคืน</label>
              <input type="date" name="doctor_received_date" class="form-control" value="<?= htmlspecialchars($_POST['doctor_received_date'] ?? '') ?>">
            </div>
          </div>

          <!-- Audit -->
          <h6 class="text-warning border-bottom pb-2 mb-3"><i class="bi bi-search me-2"></i>ส่งแพทย์ Audit (≤5 วัน)</h6>
          <div class="row g-3 mb-4">
            <div class="col-md-3">
              <label class="form-label fw-semibold">วันที่ส่งแพทย์ Audit</label>
              <input type="date" name="sent_to_audit_date" class="form-control" id="auditSent" value="<?= htmlspecialchars($_POST['sent_to_audit_date'] ?? '') ?>">
            </div>
            <div class="col-md-3">
              <label class="form-label fw-semibold">กำหนดส่ง Audit (Auto)</label>
              <input type="date" name="audit_deadline_display" class="form-control" id="auditDeadline" readonly style="background:#f8f9fa">
            </div>
            <div class="col-md-3">
              <label class="form-label fw-semibold">วันที่รับชาร์ทจาก Audit</label>
              <input type="date" name="audit_received_date" class="form-control" value="<?= htmlspecialchars($_POST['audit_received_date'] ?? '') ?>">
            </div>
            <div class="col-md-3">
              <label class="form-label fw-semibold">สถานะชาร์ท</label>
              <select name="chart_status" class="form-select select2">
                <?php foreach (['รอดำเนินการ','ส่งแพทย์แล้ว','รับชาร์ทคืน','ส่ง Audit แล้ว','รอส่งเคลม','ส่งเคลมแล้ว','เสร็จสิ้นกระบวนการ'] as $s): ?>
                <option value="<?= $s ?>" <?= ($_POST['chart_status'] ?? '') === $s ? 'selected' : '' ?>><?= $s ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

          <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary px-4">
              <i class="bi bi-plus-circle me-2"></i>เพิ่มรายการ
            </button>
            <button type="reset" class="btn btn-outline-secondary px-4">ล้างข้อมูล</button>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>
<?php
$content = ob_get_clean();
$extraScripts = <<<'JS'
<script>
document.getElementById('doctorSel').addEventListener('change', function() {
  const opt = this.options[this.selectedIndex];
  document.getElementById('doctorNameText').value = opt.dataset.name || '';
});
document.getElementById('chartReceived').addEventListener('change', function() {
  if (this.value) {
    const d = new Date(this.value);
    d.setDate(d.getDate() + 7);
    document.getElementById('docDeadline').value = d.toISOString().split('T')[0];
  }
});
document.getElementById('auditSent').addEventListener('change', function() {
  if (this.value) {
    const d = new Date(this.value);
    d.setDate(d.getDate() + 5);
    document.getElementById('auditDeadline').value = d.toISOString().split('T')[0];
  }
});
</script>
JS;
include 'includes/header.php';
echo $content;
include 'includes/footer.php';
