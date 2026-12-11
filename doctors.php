<?php
// doctors.php - จัดการรายชื่อแพทย์
require_once 'config/database.php';
require_once 'includes/app_helpers.php';
requireLogin();
if ((currentUser()['role'] ?? '') !== 'admin') {
    header('Location: dashboard.php');
    exit;
}
$pageTitle = 'จัดการรายชื่อแพทย์';

$db = getMySQLConn();
$success = $error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'add') {
            $code = trim($_POST['doctor_code'] ?? '');
            $name = trim($_POST['doctor_name'] ?? '');
            if (!$code || !$name) {
                throw new InvalidArgumentException('กรุณากรอกรหัสแพทย์และชื่อ-นามสกุลให้ครบถ้วน');
            }
            $db->prepare("INSERT INTO doctors (doctor_code, doctor_name) VALUES (?, ?)")->execute([$code, $name]);
            $success = "เพิ่มแพทย์ {$name} สำเร็จ";
        } elseif ($action === 'toggle') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id <= 0) {
                throw new InvalidArgumentException('ไม่พบรหัสแพทย์');
            }
            $db->prepare("UPDATE doctors SET is_active = NOT is_active WHERE id = ?")->execute([$id]);
            $success = 'อัปเดตสถานะสำเร็จ';
        } elseif ($action === 'edit') {
            $id   = (int)($_POST['id'] ?? 0);
            $name = trim($_POST['doctor_name'] ?? '');
            if ($id <= 0 || $name === '') {
                throw new InvalidArgumentException('กรุณากรอกชื่อ-นามสกุลแพทย์');
            }
            $db->prepare("UPDATE doctors SET doctor_name = ? WHERE id = ?")->execute([$name, $id]);
            $success = 'แก้ไขชื่อแพทย์สำเร็จ';
        }
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    } catch (Throwable $e) {
        error_log('[doctors] ' . $e->getMessage());
        $error = 'ไม่สามารถบันทึกข้อมูลได้ (รหัสแพทย์อาจซ้ำหรือเกิดข้อผิดพลาดในระบบ)';
    }
}

$doctors = $db->query("
    SELECT d.*,
        (SELECT COUNT(*) FROM chart_tracking c WHERE c.doctor_id = d.id) AS chart_count
    FROM doctors d
    ORDER BY d.is_active DESC, d.doctor_name
")->fetchAll();

ob_start();
?>
<?php if ($success): ?>
<div class="alert alert-success alert-dismissible fade show" role="alert">
  <i class="bi bi-check-circle me-2"></i><?= e($success) ?>
  <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="ปิด"></button>
</div>
<?php endif; ?>
<?php if ($error): ?>
<div class="alert alert-danger alert-dismissible fade show" role="alert">
  <i class="bi bi-exclamation-circle me-2"></i><?= e($error) ?>
  <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="ปิด"></button>
</div>
<?php endif; ?>

<div class="row g-4">
  <!-- Add Form -->
  <div class="col-md-4">
    <div class="card">
      <div class="card-header bg-white fw-bold py-3">
        <i class="bi bi-person-plus text-primary me-2"></i>เพิ่มแพทย์ใหม่
      </div>
      <div class="card-body">
        <form method="POST">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="add">
          <div class="mb-3">
            <label for="doctorCode" class="form-label fw-semibold">รหัสแพทย์</label>
            <input type="text" id="doctorCode" name="doctor_code" class="form-control" placeholder="เช่น DOC006" required>
          </div>
          <div class="mb-3">
            <label for="doctorName" class="form-label fw-semibold">ชื่อ-นามสกุล (ระบุคำนำหน้า)</label>
            <input type="text" id="doctorName" name="doctor_name" class="form-control" placeholder="เช่น พญ.ชื่อ นามสกุล" required>
          </div>
          <button type="submit" class="btn btn-primary w-100">
            <i class="bi bi-plus-circle me-2"></i>เพิ่มแพทย์
          </button>
        </form>
      </div>
    </div>
  </div>

  <!-- Doctor List -->
  <div class="col-md-8">
    <div class="card">
      <div class="card-header bg-white fw-bold py-3">
        <i class="bi bi-person-badge text-primary me-2"></i>รายชื่อแพทย์ทั้งหมด (<?= number_format(count($doctors)) ?> คน)
      </div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-hover mb-0">
            <thead>
              <tr>
                <th>รหัส</th>
                <th>ชื่อแพทย์</th>
                <th class="text-center">ชาร์ท</th>
                <th class="text-center">สถานะ</th>
                <th class="text-center">จัดการ</th>
              </tr>
            </thead>
            <tbody>
            <?php if (empty($doctors)): ?>
              <tr>
                <td colspan="5" class="text-center text-muted py-4">
                  <i class="bi bi-person-x d-block fs-3 mb-2 opacity-50"></i>
                  ยังไม่มีรายชื่อแพทย์ในระบบ
                </td>
              </tr>
            <?php else: ?>
              <?php foreach ($doctors as $d): ?>
              <tr class="<?= !$d['is_active'] ? 'text-muted' : '' ?>">
                <td><code><?= e($d['doctor_code']) ?></code></td>
                <td class="fw-semibold" id="dname_<?= (int)$d['id'] ?>"><?= e($d['doctor_name']) ?></td>
                <td class="text-center"><span class="badge bg-primary"><?= number_format((int)$d['chart_count']) ?></span></td>
                <td class="text-center">
                  <form method="POST" class="d-inline">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="toggle">
                    <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                    <button type="submit" class="btn btn-sm <?= $d['is_active'] ? 'btn-success' : 'btn-outline-secondary' ?>">
                      <?= $d['is_active'] ? '<i class="bi bi-check-circle"></i> ใช้งาน' : '<i class="bi bi-x-circle"></i> ปิดใช้' ?>
                    </button>
                  </form>
                </td>
                <td class="text-center">
                  <button
                    type="button"
                    class="btn btn-sm btn-outline-primary btn-edit-doctor"
                    data-id="<?= (int)$d['id'] ?>"
                    data-name="<?= e($d['doctor_name']) ?>"
                    title="แก้ไขชื่อแพทย์"
                  >
                    <i class="bi bi-pencil"></i>
                  </button>
                </td>
              </tr>
              <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Edit Modal -->
<div class="modal fade" id="editModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <form method="POST">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="edit">
        <input type="hidden" name="id" id="editId">
        <div class="modal-header">
          <h5 class="modal-title fw-bold"><i class="bi bi-pencil me-2"></i>แก้ไขชื่อแพทย์</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="ปิด"></button>
        </div>
        <div class="modal-body">
          <label for="editName" class="form-label fw-semibold">ชื่อ-นามสกุลแพทย์</label>
          <input type="text" name="doctor_name" id="editName" class="form-control" required>
        </div>
        <div class="modal-footer">
          <button type="submit" class="btn btn-primary"><i class="bi bi-save2 me-2"></i>บันทึก</button>
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">ยกเลิก</button>
        </div>
      </form>
    </div>
  </div>
</div>
<?php
$content = ob_get_clean();

$extraScripts = <<<'JS'
<script>
document.addEventListener('DOMContentLoaded', function () {
  const modalEl = document.getElementById('editModal');
  const editIdEl = document.getElementById('editId');
  const editNameEl = document.getElementById('editName');

  document.querySelectorAll('.btn-edit-doctor').forEach(function (btn) {
    btn.addEventListener('click', function () {
      editIdEl.value = this.dataset.id || '';
      editNameEl.value = this.dataset.name || '';
      new bootstrap.Modal(modalEl).show();
    });
  });
});
</script>
JS;

include 'includes/header.php';
echo $content;
include 'includes/footer.php';
