<?php
// chart_edit.php - แก้ไขข้อมูลชาร์ท
require_once 'config/database.php';
require_once 'includes/app_helpers.php';
requireLogin();
requireWriteRole();

$id = (int)($_GET['id'] ?? 0);
if (!$id) {
    header('Location: chart_list.php');
    exit;
}

$db = getMySQLConn();
$stmt = $db->prepare("SELECT c.*, d.doctor_name FROM chart_tracking c LEFT JOIN doctors d ON c.doctor_id=d.id WHERE c.id=?");
$stmt->execute([$id]);
$chart = $stmt->fetch();
if (!$chart) {
    header('Location: chart_list.php');
    exit;
}

$pageTitle = 'แก้ไขชาร์ท - ' . $chart['patient_name'];
$doctors = $db->query("SELECT id, doctor_name FROM doctors WHERE is_active=1 ORDER BY doctor_name")->fetchAll();

$statuses = [
    'รอดำเนินการ',
    'ส่งแพทย์แล้ว',
    'รับชาร์ทคืน',
    'ส่ง Audit แล้ว',
    'รอส่งเคลม',
    'ส่งเคลมแล้ว',
    'เสร็จสิ้นกระบวนการ',
];

$success = $error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    try {
        $patient_name   = trim($_POST['patient_name'] ?? '');
        $admit_date     = trim($_POST['admit_date'] ?? '') ?: null;
        $discharge_date = trim($_POST['discharge_date'] ?? '') ?: null;
        $doctor_id      = (int)($_POST['doctor_id'] ?? 0);
        $chart_received = trim($_POST['chart_received_date'] ?? '') ?: null;
        $sent_to_doc    = trim($_POST['sent_to_doctor_date'] ?? '') ?: null;
        $doc_received   = trim($_POST['doctor_received_date'] ?? '') ?: null;
        $sent_to_audit  = trim($_POST['sent_to_audit_date'] ?? '') ?: null;
        $audit_received = trim($_POST['audit_received_date'] ?? '') ?: null;
        $chart_status   = trim($_POST['chart_status'] ?? 'รอดำเนินการ');
        $note           = trim($_POST['note'] ?? '');

        if ($patient_name === '') {
            throw new InvalidArgumentException('กรุณากรอกชื่อ-นามสกุลผู้ป่วย');
        }
        if (!in_array($chart_status, $statuses, true)) {
            $chart_status = 'รอดำเนินการ';
        }

        foreach ([
            'วันที่รับตัว'            => $admit_date,
            'วันที่จำหน่าย'           => $discharge_date,
            'วันที่รับชาร์ท'          => $chart_received,
            'วันที่ส่งแพทย์'          => $sent_to_doc,
            'วันที่รับชาร์ทคืน'       => $doc_received,
            'วันที่ส่งแพทย์ Audit'    => $sent_to_audit,
            'วันที่รับชาร์ทจาก Audit' => $audit_received,
        ] as $label => $dateVal) {
            if ($dateVal !== null && !isValidIsoDate($dateVal)) {
                throw new InvalidArgumentException("รูปแบบ{$label}ไม่ถูกต้อง");
            }
        }

        // Lookup doctor_name server-side
        $doctor_name = '';
        if ($doctor_id > 0) {
            $docStmt = $db->prepare("SELECT doctor_name FROM doctors WHERE id = ? LIMIT 1");
            $docStmt->execute([$doctor_id]);
            $docRow = $docStmt->fetch();
            if ($docRow) {
                $doctor_name = $docRow['doctor_name'];
            } else {
                $doctor_id = 0;
            }
        }

        // Keep discharge_month & discharge_year in sync with discharge_date
        $dis_month = null;
        $dis_year  = null;
        if ($discharge_date !== null) {
            $disDt     = DateTime::createFromFormat('!Y-m-d', $discharge_date);
            $dis_month = (int)$disDt->format('n');
            $dis_year  = (int)$disDt->format('Y');
        }

        // Standardized SLA: sent_to_doctor_date + 7 days, sent_to_audit_date + 5 days
        $doctorDeadline = calcDoctorDeadline($sent_to_doc);
        $doctorOverdue  = calcOverdueDays($doctorDeadline, $doc_received);
        $auditDeadline  = calcAuditDeadline($sent_to_audit);
        $auditOverdue   = calcOverdueDays($auditDeadline, $audit_received);

        $sql = "UPDATE chart_tracking SET
            patient_name=?, admit_date=?, discharge_date=?, discharge_month=?, discharge_year=?,
            doctor_id=?, doctor_name_text=?,
            chart_received_date=?,
            sent_to_doctor_date=?, doctor_deadline=?, doctor_received_date=?, doctor_overdue_days=?,
            sent_to_audit_date=?, audit_deadline=?, audit_received_date=?, audit_overdue_days=?,
            chart_status=?, note=?, updated_at=NOW()
            WHERE id=?";

        $db->prepare($sql)->execute([
            $patient_name, $admit_date, $discharge_date, $dis_month, $dis_year,
            $doctor_id ?: null, $doctor_name,
            $chart_received,
            $sent_to_doc, $doctorDeadline, $doc_received, $doctorOverdue,
            $sent_to_audit, $auditDeadline, $audit_received, $auditOverdue,
            $chart_status, $note, $id
        ]);

        // Safe audit log insert
        try {
            $db->prepare("INSERT INTO scan_logs (an, action_type, scanned_by, chart_id, notes) VALUES (?,?,?,?,?)")
               ->execute([$chart['an'], $chart_status, currentUser()['full_name'] ?? 'system', $id, 'อัปเดตข้อมูล']);
        } catch (Throwable $logEx) {
            error_log('[chart_edit log] ' . $logEx->getMessage());
        }

        $success = 'บันทึกข้อมูลสำเร็จ';

        // Refresh record
        $stmt = $db->prepare("SELECT c.*, d.doctor_name FROM chart_tracking c LEFT JOIN doctors d ON c.doctor_id=d.id WHERE c.id=?");
        $stmt->execute([$id]);
        $chart = $stmt->fetch();
        $pageTitle = 'แก้ไขชาร์ท - ' . $chart['patient_name'];
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    } catch (Throwable $e) {
        error_log('[chart_edit] ' . $e->getMessage());
        $error = 'เกิดข้อผิดพลาดในการบันทึกข้อมูล กรุณาลองใหม่อีกครั้ง';
    }
}

function fmtIsoDate($d): string {
    if (empty($d)) return '';
    $part = substr((string)$d, 0, 10);
    return isValidIsoDate($part) ? $part : '';
}

ob_start();
?>
<div class="row">
  <div class="col-lg-10 mx-auto">
    <?php if ($success): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
      <i class="bi bi-check-circle me-2"></i><?= e($success) ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="ปิด"></button>
    </div>
    <?php elseif ($error): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
      <i class="bi bi-exclamation-circle me-2"></i><?= e($error) ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="ปิด"></button>
    </div>
    <?php endif; ?>

    <div class="card">
      <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <div>
          <h5 class="mb-0 fw-bold"><i class="bi bi-pencil-square text-primary me-2"></i>แก้ไขข้อมูลชาร์ท</h5>
          <small class="text-muted">AN: <?= e($chart['an']) ?> | HN: <?= e($chart['hn']) ?></small>
        </div>
        <a href="chart_list.php" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>กลับ</a>
      </div>
      <div class="card-body">
        <form method="POST">
          <?= csrfField() ?>

          <!-- ข้อมูลผู้ป่วย (aligned order with chart_add.php) -->
          <h6 class="form-section-title text-primary border-bottom pb-2 mb-3"><i class="bi bi-person me-2"></i>ข้อมูลผู้ป่วย</h6>
          <div class="row g-3 mb-4">
            <div class="col-md-2">
              <label class="form-label fw-semibold">AN</label>
              <input type="text" class="form-control bg-light" value="<?= e($chart['an']) ?>" readonly>
            </div>
            <div class="col-md-2">
              <label class="form-label fw-semibold">HN</label>
              <input type="text" class="form-control bg-light" value="<?= e($chart['hn']) ?>" readonly>
            </div>
            <div class="col-md-4">
              <label class="form-label fw-semibold">ชื่อ-นามสกุล <span class="text-danger">*</span></label>
              <input type="text" name="patient_name" class="form-control" value="<?= e($chart['patient_name']) ?>" required>
            </div>
            <div class="col-md-4">
              <label class="form-label fw-semibold">แพทย์ผู้ดูแล</label>
              <select name="doctor_id" class="form-select select2" id="doctorSel">
                <option value="">-- เลือกแพทย์ --</option>
                <?php foreach ($doctors as $d): ?>
                <option value="<?= (int)$d['id'] ?>" <?= (int)$d['id'] === (int)$chart['doctor_id'] ? 'selected' : '' ?>>
                  <?= e($d['doctor_name']) ?>
                </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-3">
              <label class="form-label fw-semibold">วันที่รับตัว</label>
              <input type="date" name="admit_date" class="form-control" value="<?= e(fmtIsoDate($chart['admit_date'])) ?>">
            </div>
            <div class="col-md-3">
              <label class="form-label fw-semibold">วันที่จำหน่าย</label>
              <input type="date" name="discharge_date" class="form-control" value="<?= e(fmtIsoDate($chart['discharge_date'])) ?>">
            </div>
          </div>

          <!-- ส่งแพทย์เจ้าของไข้ -->
          <h6 class="form-section-title text-success border-bottom pb-2 mb-3"><i class="bi bi-calendar-check me-2"></i>ส่งแพทย์เจ้าของไข้ (≤7 วัน นับจากวันที่ส่งแพทย์)</h6>
          <div class="row g-3 mb-4">
            <div class="col-md-3">
              <label class="form-label fw-semibold">วันที่รับชาร์ท</label>
              <input type="date" name="chart_received_date" class="form-control" value="<?= e(fmtIsoDate($chart['chart_received_date'])) ?>">
            </div>
            <div class="col-md-3">
              <label class="form-label fw-semibold">วันที่ส่งแพทย์เจ้าของไข้</label>
              <input type="date" name="sent_to_doctor_date" class="form-control" id="sentToDoctor" value="<?= e(fmtIsoDate($chart['sent_to_doctor_date'])) ?>">
            </div>
            <div class="col-md-3">
              <label class="form-label fw-semibold">กำหนดส่งแพทย์ (Auto)</label>
              <input type="date" name="doctor_deadline_display" class="form-control" id="docDeadline" value="<?= e(fmtIsoDate(calcDoctorDeadline(fmtIsoDate($chart['sent_to_doctor_date'])) ?: $chart['doctor_deadline'])) ?>" readonly style="background:#f8f9fa">
              <div class="form-hint small text-muted mt-1">คำนวณอัตโนมัติ: วันที่ส่งแพทย์ + 7 วัน</div>
            </div>
            <div class="col-md-3">
              <label class="form-label fw-semibold">วันที่รับชาร์ทคืน</label>
              <input type="date" name="doctor_received_date" class="form-control" value="<?= e(fmtIsoDate($chart['doctor_received_date'])) ?>">
            </div>
          </div>

          <!-- Audit -->
          <h6 class="form-section-title text-warning border-bottom pb-2 mb-3"><i class="bi bi-search me-2"></i>ส่งแพทย์ Audit (≤5 วัน นับจากวันที่ส่ง Audit)</h6>
          <div class="row g-3 mb-4">
            <div class="col-md-3">
              <label class="form-label fw-semibold">วันที่ส่งแพทย์ Audit</label>
              <input type="date" name="sent_to_audit_date" class="form-control" id="auditSent" value="<?= e(fmtIsoDate($chart['sent_to_audit_date'])) ?>">
            </div>
            <div class="col-md-3">
              <label class="form-label fw-semibold">กำหนดส่ง Audit (Auto)</label>
              <input type="date" name="audit_deadline_display" class="form-control" id="auditDeadline" value="<?= e(fmtIsoDate(calcAuditDeadline(fmtIsoDate($chart['sent_to_audit_date'])) ?: $chart['audit_deadline'])) ?>" readonly style="background:#f8f9fa">
              <div class="form-hint small text-muted mt-1">คำนวณอัตโนมัติ: วันที่ส่ง Audit + 5 วัน</div>
            </div>
            <div class="col-md-3">
              <label class="form-label fw-semibold">วันที่รับชาร์ทจาก Audit</label>
              <input type="date" name="audit_received_date" class="form-control" value="<?= e(fmtIsoDate($chart['audit_received_date'])) ?>">
            </div>
            <div class="col-md-3">
              <label class="form-label fw-semibold">สถานะชาร์ท</label>
              <select name="chart_status" class="form-select select2">
                <?php foreach ($statuses as $s): ?>
                <option value="<?= e($s) ?>" <?= ($chart['chart_status'] ?? '') === $s ? 'selected' : '' ?>><?= e($s) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-12">
              <label class="form-label fw-semibold">หมายเหตุ</label>
              <textarea name="note" class="form-control" rows="2" placeholder="หมายเหตุเพิ่มเติม (ถ้ามี)"><?= e($chart['note'] ?? '') ?></textarea>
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
function addDaysLocalIso(isoStr, days) {
  const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(isoStr || '').trim());
  if (!m) return '';
  const d = new Date(parseInt(m[1], 10), parseInt(m[2], 10) - 1, parseInt(m[3], 10) + days);
  const y = d.getFullYear();
  const mo = String(d.getMonth() + 1).padStart(2, '0');
  const da = String(d.getDate()).padStart(2, '0');
  return `${y}-${mo}-${da}`;
}

$(document).ready(function () {
  const sentToDocEl = document.getElementById('sentToDoctor');
  const docDeadlineEl = document.getElementById('docDeadline');
  const auditSentEl = document.getElementById('auditSent');
  const auditDeadlineEl = document.getElementById('auditDeadline');

  function syncDocDeadline() {
    docDeadlineEl.value = sentToDocEl.value ? addDaysLocalIso(sentToDocEl.value, 7) : '';
  }
  function syncAuditDeadline() {
    auditDeadlineEl.value = auditSentEl.value ? addDaysLocalIso(auditSentEl.value, 5) : '';
  }

  if (sentToDocEl && docDeadlineEl) {
    sentToDocEl.addEventListener('change', syncDocDeadline);
    syncDocDeadline();
  }
  if (auditSentEl && auditDeadlineEl) {
    auditSentEl.addEventListener('change', syncAuditDeadline);
    syncAuditDeadline();
  }
});
</script>
JS;

include 'includes/header.php';
echo $content;
include 'includes/footer.php';
