<?php
// doctors.php - จัดการรายชื่อแพทย์
require_once 'config/database.php';
requireLogin();
if ((currentUser()['role'] ?? '') !== 'admin') { header('Location: dashboard.php'); exit; }
$pageTitle = 'จัดการรายชื่อแพทย์';

$db = getMySQLConn();
$success = $error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'add') {
            $code = trim($_POST['doctor_code']);
            $name = trim($_POST['doctor_name']);
            if (!$code || !$name) throw new Exception('กรุณากรอกข้อมูลให้ครบ');
            $db->prepare("INSERT INTO doctors (doctor_code, doctor_name) VALUES(?,?)")->execute([$code, $name]);
            $success = "เพิ่มแพทย์ {$name} สำเร็จ";
        } elseif ($action === 'toggle') {
            $id = (int)$_POST['id'];
            $db->prepare("UPDATE doctors SET is_active = NOT is_active WHERE id=?")->execute([$id]);
            $success = 'อัปเดตสถานะสำเร็จ';
        } elseif ($action === 'edit') {
            $id = (int)$_POST['id'];
            $name = trim($_POST['doctor_name']);
            $db->prepare("UPDATE doctors SET doctor_name=? WHERE id=?")->execute([$name, $id]);
            $success = "แก้ไขชื่อแพทย์สำเร็จ";
        }
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

$doctors = $db->query("SELECT d.*, 
    (SELECT COUNT(*) FROM chart_tracking c WHERE c.doctor_id = d.id) AS chart_count
    FROM doctors d ORDER BY d.is_active DESC, d.doctor_name")->fetchAll();

ob_start();
?>
<?php if ($success): ?><div class="alert alert-success"><i class="bi bi-check-circle me-2"></i><?= htmlspecialchars($success) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger"><i class="bi bi-exclamation-circle me-2"></i><?= htmlspecialchars($error) ?></div><?php endif; ?>

<div class="row g-4">
  <!-- Add Form -->
  <div class="col-md-4">
    <div class="card">
      <div class="card-header bg-white fw-bold py-3">
        <i class="bi bi-person-plus text-primary me-2"></i>เพิ่มแพทย์ใหม่
      </div>
      <div class="card-body">
        <form method="POST">
          <input type="hidden" name="action" value="add">
          <div class="mb-3">
            <label class="form-label fw-semibold">รหัสแพทย์</label>
            <input type="text" name="doctor_code" class="form-control" placeholder="เช่น DOC006" required>
          </div>
          <div class="mb-3">
            <label class="form-label fw-semibold">ชื่อ-นามสกุล (ระบุคำนำหน้า)</label>
            <input type="text" name="doctor_name" class="form-control" placeholder="เช่น พญ.ชื่อ นามสกุล" required>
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
        <i class="bi bi-person-badge text-primary me-2"></i>รายชื่อแพทย์ทั้งหมด (<?= count($doctors) ?> คน)
      </div>
      <div class="card-body p-0">
        <table class="table table-hover mb-0">
          <thead><tr>
            <th>รหัส</th><th>ชื่อแพทย์</th><th class="text-center">ชาร์ท</th>
            <th class="text-center">สถานะ</th><th class="text-center">จัดการ</th>
          </tr></thead>
          <tbody>
          <?php foreach ($doctors as $d): ?>
          <tr class="<?= !$d['is_active'] ? 'text-muted' : '' ?>">
            <td><code><?= htmlspecialchars($d['doctor_code']) ?></code></td>
            <td class="fw-semibold" id="dname_<?= $d['id'] ?>"><?= htmlspecialchars($d['doctor_name']) ?></td>
            <td class="text-center"><span class="badge bg-primary"><?= $d['chart_count'] ?></span></td>
            <td class="text-center">
              <form method="POST" class="d-inline">
                <input type="hidden" name="action" value="toggle">
                <input type="hidden" name="id" value="<?= $d['id'] ?>">
                <button type="submit" class="btn btn-sm <?= $d['is_active'] ? 'btn-success' : 'btn-outline-secondary' ?>">
                  <?= $d['is_active'] ? '<i class="bi bi-check-circle"></i> ใช้งาน' : '<i class="bi bi-x-circle"></i> ปิดใช้' ?>
                </button>
              </form>
            </td>
            <td class="text-center">
              <button class="btn btn-sm btn-outline-primary" onclick="editDoctor(<?= $d['id'] ?>, '<?= addslashes($d['doctor_name']) ?>')">
                <i class="bi bi-pencil"></i>
              </button>
            </td>
          </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<!-- Edit Modal -->
<div class="modal fade" id="editModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <form method="POST">
        <input type="hidden" name="action" value="edit">
        <input type="hidden" name="id" id="editId">
        <div class="modal-header">
          <h5 class="modal-title fw-bold"><i class="bi bi-pencil me-2"></i>แก้ไขชื่อแพทย์</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <label class="form-label fw-semibold">ชื่อ-นามสกุลแพทย์</label>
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
function editDoctor(id, name) {
  document.getElementById('editId').value = id;
  document.getElementById('editName').value = name;
  new bootstrap.Modal(document.getElementById('editModal')).show();
}
</script>
JS;
include 'includes/header.php';
echo $content;
include 'includes/footer.php';
