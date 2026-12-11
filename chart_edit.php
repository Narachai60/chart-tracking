<?php
// chart_edit.php - แก้ไขข้อมูลชาร์ท
require_once 'config/database.php';
requireLogin();

$id = (int)($_GET['id'] ?? 0);
if (!$id) { header('Location: chart_list.php'); exit; }

$db = getMySQLConn();
$chart = $db->prepare("SELECT c.*, d.doctor_name FROM chart_tracking c LEFT JOIN doctors d ON c.doctor_id=d.id WHERE c.id=?");
$chart->execute([$id]);
$chart = $chart->fetch();
if (!$chart) { header('Location: chart_list.php'); exit; }

$pageTitle = 'แก้ไขชาร์ท - ' . $chart['patient_name'];
$doctors = $db->query("SELECT id, doctor_name FROM doctors WHERE is_active=1 ORDER BY doctor_name")->fetchAll();

// Handle POST
$success = $error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $sql = "UPDATE chart_tracking SET
            patient_name=?, admit_date=?, discharge_date=?,
            doctor_id=?, doctor_name_text=?,
            chart_received_date=?,
            sent_to_doctor_date=?, doctor_deadline=?, doctor_received_date=?, doctor_overdue_days=?,
            sent_to_audit_date=?, audit_deadline=?, audit_received_date=?, audit_overdue_days=?,
            chart_status=?, updated_at=NOW()
            WHERE id=?";

        // คำนวณ overdue
        $doctorDeadline = $_POST['chart_received_date']
            ? date('Y-m-d', strtotime($_POST['chart_received_date'] . ' +7 days')) : null;
        $doctorOverdue = null;
        if (!empty($_POST['doctor_deadline']) && !empty($_POST['doctor_received_date'])) {
            $dl = new DateTime($_POST['doctor_deadline']);
            $rd = new DateTime($_POST['doctor_received_date']);
            $diff = $dl->diff($rd);
            $doctorOverdue = $rd > $dl ? $diff->days : -$diff->days;
        }
        $auditDeadline = $_POST['sent_to_audit_date']
            ? date('Y-m-d', strtotime($_POST['sent_to_audit_date'] . ' +5 days')) : null;
        $auditOverdue = null;
        if (!empty($auditDeadline) && !empty($_POST['audit_received_date'])) {
            $dl = new DateTime($auditDeadline);
            $rd = new DateTime($_POST['audit_received_date']);
            $diff = $dl->diff($rd);
            $auditOverdue = $rd > $dl ? $diff->days : -$diff->days;
        }

        $db->prepare($sql)->execute([
            $_POST['patient_name'], $_POST['admit_date'] ?: null, $_POST['discharge_date'] ?: null,
            $_POST['doctor_id'] ?: null, $_POST['doctor_name_text'],
            $_POST['chart_received_date'] ?: null,
            $_POST['sent_to_doctor_date'] ?: null, $doctorDeadline, $_POST['doctor_received_date'] ?: null, $doctorOverdue,
            $_POST['sent_to_audit_date'] ?: null, $auditDeadline, $_POST['audit_received_date'] ?: null, $auditOverdue,
            $_POST['chart_status'], $id
        ]);

        // Log
        $db->prepare("INSERT INTO scan_logs (an, action_type, scanned_by, chart_id, notes) VALUES(?,?,?,?,?)")
           ->execute([$chart['an'], $_POST['chart_status'], currentUser()['full_name'], $id, 'อัปเดตข้อมูล']);

        $success = 'บันทึกข้อมูลสำเร็จ';
        // Refresh
        $chart = $db->prepare("SELECT c.*, d.doctor_name FROM chart_tracking c LEFT JOIN doctors d ON c.doctor_id=d.id WHERE c.id=?");
        $chart->execute([$id]);
        $chart = $chart->fetch();
    } catch (PDOException $e) {
        $error = 'ผิดพลาด: ' . $e->getMessage();
    }
}

function fmtDate($d) { return $d ? date('Y-m-d', strtotime($d)) : ''; }

ob_start();
?>
<div class="row">
  <div class="col-lg-10 mx-auto">

    <?php if ($success): ?>
    <div class="alert alert-success"><i class="bi bi-check-circle me-2"></i><?= htmlspecialchars($success) ?></div>
    <?php elseif ($error): ?>
    <div class="alert alert-danger"><i class="bi bi-exclamation-circle me-2"></i><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <div class="card">
      <div class="card-header bg-white py-3 d-flex justify-content-between">
        <div>
          <h5 class="mb-0 fw-bold"><i class="bi bi-pencil-square text-primary me-2"></i>แก้ไขข้อมูลชาร์ท</h5>
          <small class="text-muted">AN: <?= htmlspecialchars($chart['an']) ?> | HN: <?= htmlspecialchars($chart['hn']) ?></small>
        </div>
        <a href="chart_list.php" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>กลับ</a>
      </div>
      <div class="card-body">
        <form method="POST">
          <!-- ข้อมูลผู้ป่วย -->
          <div class="row g-3 mb-4">
            <div class="col-12"><h6 class="text-primary border-bottom pb-2"><i class="bi bi-person me-2"></i>ข้อมูลผู้ป่วย</h6></div>
            <div class="col-md-6">
              <label class="form-label fw-semibold">ชื่อ-นามสกุล</label>
              <input type="text" name="patient_name" class="form-control" value="<?= htmlspecialchars($chart['patient_name']) ?>" required>
            </div>
            <div class="col-md-3">
              <label class="form-label fw-semibold">AN</label>
              <input type="text" class="form-control" value="<?= htmlspecialchars($chart['an']) ?>" readonly>
            </div>
            <div class="col-md-3">
              <label class="form-label fw-semibold">HN</label>
              <input type="text" class="form-control" value="<?= htmlspecialchars($chart['hn']) ?>" readonly>
            </div>
            <div class="col-md-4">
              <label class="form-label fw-semibold">วันที่รับตัว</label>
              <input type="date" name="admit_date" class="form-control" value="<?= fmtDate($chart['admit_date']) ?>">
            </div>
            <div class="col-md-4">
              <label class="form-label fw-semibold">วันที่จำหน่าย</label>
              <input type="date" name="discharge_date" class="form-control" value="<?= fmtDate($chart['discharge_date']) ?>">
            </div>
            <div class="col-md-4">
              <label class="form-label fw-semibold">แพทย์ผู้ดูแล</label>
              <select name="doctor_id" class="form-select select2" onchange="updateDoctorName(this)">
                <option value="">-- เลือกแพทย์ --</option>
                <?php foreach ($doctors as $d): ?>
                <option value="<?= $d['id'] ?>" data-name="<?= htmlspecialchars($d['doctor_name']) ?>"
                  <?= $d['id'] == $chart['doctor_id'] ? 'selected' : '' ?>>
                  <?= htmlspecialchars($d['doctor_name']) ?>
                </option>
                <?php endforeach; ?>
              </select>
              <input type="hidden" name="doctor_name_text" id="doctorNameText" value="<?= htmlspecialchars($chart['doctor_name_text']) ?>">
            </div>
          </div>

          <!-- ส่วนติดตามชาร์ท -->
          <div class="row g-3 mb-4">
            <div class="col-12"><h6 class="text-success border-bottom pb-2"><i class="bi bi-calendar-check me-2"></i>การติดตามชาร์ท (ส่งแพทย์ ≤7 วัน)</h6></div>
            <div class="col-md-3">
              <label class="form-label fw-semibold">วันที่รับชาร์ท</label>
              <input type="date" name="chart_received_date" class="form-control" value="<?= fmtDate($chart['chart_received_date']) ?>">
            </div>
            <div class="col-md-3">
              <label class="form-label fw-semibold">วันที่ส่งแพทย์เจ้าของไข้</label>
              <input type="date" name="sent_to_doctor_date" class="form-control" value="<?= fmtDate($chart['sent_to_doctor_date']) ?>">
            </div>
            <div class="col-md-3">
              <label class="form-label fw-semibold">กำหนดส่ง (Auto)</label>
              <input type="date" name="doctor_deadline" class="form-control" value="<?= fmtDate($chart['doctor_deadline']) ?>" readonly style="background:#f8f9fa">
            </div>
            <div class="col-md-3">
              <label class="form-label fw-semibold">วันที่รับชาร์ทคืน</label>
              <input type="date" name="doctor_received_date" class="form-control" value="<?= fmtDate($chart['doctor_received_date']) ?>">
            </div>
          </div>

          <!-- Audit -->
          <div class="row g-3 mb-4">
            <div class="col-12"><h6 class="text-warning border-bottom pb-2"><i class="bi bi-search me-2"></i>ส่งแพทย์ Audit (≤5 วัน)</h6></div>
            <div class="col-md-3">
              <label class="form-label fw-semibold">วันที่ส่งแพทย์ Audit</label>
              <input type="date" name="sent_to_audit_date" class="form-control" value="<?= fmtDate($chart['sent_to_audit_date']) ?>">
            </div>
            <div class="col-md-3">
              <label class="form-label fw-semibold">กำหนดส่ง Audit (Auto)</label>
              <input type="date" name="audit_deadline" class="form-control" value="<?= fmtDate($chart['audit_deadline']) ?>" readonly style="background:#f8f9fa">
            </div>
            <div class="col-md-3">
              <label class="form-label fw-semibold">วันที่รับชาร์ทจาก Audit</label>
              <input type="date" name="audit_received_date" class="form-control" value="<?= fmtDate($chart['audit_received_date']) ?>">
            </div>
            <div class="col-md-3">
              <label class="form-label fw-semibold">สถานะชาร์ท</label>
              <select name="chart_status" class="form-select select2">
                <?php
                $statuses = ['รอดำเนินการ','ส่งแพทย์แล้ว','รับชาร์ทคืน','ส่ง Audit แล้ว','รอส่งเคลม','ส่งเคลมแล้ว','เสร็จสิ้นกระบวนการ'];
                foreach ($statuses as $s): ?>
                <option value="<?= $s ?>" <?= $chart['chart_status'] === $s ? 'selected' : '' ?>><?= $s ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

          <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary px-4">
              <i class="bi bi-save2 me-2"></i>บันทึกการแก้ไข
            </button>
            <a href="chart_list.php" class="btn btn-outline-secondary px-4">ยกเลิก</a>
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
function updateDoctorName(sel) {
  const opt = sel.options[sel.selectedIndex];
  document.getElementById('doctorNameText').value = opt.dataset.name || '';
}

// ✅ แก้: รอ DOM โหลดก่อน + กัน null + auto trigger ตอนโหลด
document.addEventListener('DOMContentLoaded', function () {

  const chartInput = document.querySelector('[name="chart_received_date"]');
  const doctorDeadline = document.querySelector('[name="doctor_deadline"]');

  if (chartInput && doctorDeadline) {
    chartInput.addEventListener('change', function() {
      if (this.value) {
        const d = new Date(this.value);
        d.setDate(d.getDate() + 7);
        doctorDeadline.value = d.toISOString().split('T')[0];
      } else {
        doctorDeadline.value = '';
      }
    });

    // 🔥 auto ตอนเปิดหน้า (มีค่าอยู่แล้ว)
    if (chartInput.value) {
      chartInput.dispatchEvent(new Event('change'));
    }
  }

  const auditInput = document.querySelector('[name="sent_to_audit_date"]');
  const auditDeadline = document.querySelector('[name="audit_deadline"]');

  if (auditInput && auditDeadline) {
    auditInput.addEventListener('change', function() {
      if (this.value) {
        const d = new Date(this.value);
        d.setDate(d.getDate() + 5);
        auditDeadline.value = d.toISOString().split('T')[0];
      } else {
        auditDeadline.value = '';
      }
    });

    if (auditInput.value) {
      auditInput.dispatchEvent(new Event('change'));
    }
  }

});
</script>
JS;

include 'includes/header.php';
echo $content;
include 'includes/footer.php';
