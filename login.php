<?php
// login.php
require_once 'config/database.php';

if (!empty($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username && $password) {
        $db = getMySQLConn();
        $stmt = $db->prepare("SELECT * FROM users WHERE username = ? AND is_active = 1");
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user'] = [
                'id'        => $user['id'],
                'username'  => $user['username'],
                'full_name' => $user['full_name'],
                'role'      => $user['role'],
            ];
            $db->prepare("UPDATE users SET last_login = NOW() WHERE id = ?")->execute([$user['id']]);
            header('Location: index.php');
            exit;
        } else {
            $error = 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง';
        }
    } else {
        $error = 'กรุณากรอกชื่อผู้ใช้และรหัสผ่าน';
    }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>เข้าสู่ระบบ - <?= APP_NAME ?></title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
<style>
  :root { --primary: #1a5276; --accent: #2980b9; }
  body { background: linear-gradient(135deg, #1a5276 0%, #2980b9 100%); min-height: 100vh; display: flex; align-items: center; font-family: 'Sarabun', sans-serif; }
  .login-card { border-radius: 16px; box-shadow: 0 20px 60px rgba(0,0,0,0.3); }
  .login-header { background: linear-gradient(135deg, #1a5276, #2980b9); border-radius: 16px 16px 0 0; }
  .logo-icon { font-size: 3rem; }
  .btn-login { background: linear-gradient(135deg, #1a5276, #2980b9); border: none; }
  .btn-login:hover { filter: brightness(1.1); }
</style>
</head>
<body>
<div class="container">
  <div class="row justify-content-center">
    <div class="col-md-5 col-lg-4">
      <div class="card login-card border-0">
        <div class="login-header text-white text-center py-4">
          <div class="logo-icon"><i class="bi bi-journal-medical"></i></div>
          <h5 class="mt-2 fw-bold"><?= APP_NAME ?></h5>
          <small class="opacity-75">Medical Record Tracking System</small>
        </div>
        <div class="card-body p-4">
          <?php if ($error): ?>
          <div class="alert alert-danger py-2"><i class="bi bi-exclamation-circle me-2"></i><?= htmlspecialchars($error) ?></div>
          <?php endif; ?>
          <form method="POST">
            <div class="mb-3">
              <label class="form-label fw-semibold">ชื่อผู้ใช้</label>
              <div class="input-group">
                <span class="input-group-text"><i class="bi bi-person"></i></span>
                <input type="text" name="username" class="form-control" placeholder="Username" value="<?= htmlspecialchars($_POST['username'] ?? '') ?>" required autofocus>
              </div>
            </div>
            <div class="mb-4">
              <label class="form-label fw-semibold">รหัสผ่าน</label>
              <div class="input-group">
                <span class="input-group-text"><i class="bi bi-lock"></i></span>
                <input type="password" name="password" class="form-control" placeholder="Password" required>
              </div>
            </div>
            <button type="submit" class="btn btn-login btn-primary w-100 py-2 fw-bold">
              <i class="bi bi-box-arrow-in-right me-2"></i>เข้าสู่ระบบ
            </button>
          </form>
          <div class="text-center mt-3">
            <small class="text-muted">Default: admin / password</small>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>
</body>
</html>
