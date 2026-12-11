<?php
// login.php
require_once 'config/database.php';
require_once 'includes/app_helpers.php';

if (!empty($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf()) {
        $error = 'เซสชันหมดอายุหรือไม่ถูกต้อง กรุณารีเฟรชหน้าแล้วลองใหม่';
    } else {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($username && $password) {
            $db = getMySQLConn();
            $stmt = $db->prepare("SELECT * FROM users WHERE username = ? AND is_active = 1");
            $stmt->execute([$username]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['user'] = [
                    'id'        => $user['id'],
                    'username'  => $user['username'],
                    'full_name' => $user['full_name'],
                    'role'      => $user['role'],
                ];
                // Rotate CSRF token on privilege change
                $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));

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
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>เข้าสู่ระบบ - <?= e(APP_NAME) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
<style>
  :root {
    --primary: #1a5276;
    --primary-dark: #154360;
    --primary-light: #2980b9;
    --accent: #0d9488;
  }
  * { font-family: 'Sarabun', sans-serif; }
  body {
    background: linear-gradient(135deg, #0f2c44 0%, #1a5276 55%, #2471a3 100%);
    min-height: 100vh;
    display: flex;
    align-items: center;
    padding: 1.5rem 0;
  }
  .login-card {
    border-radius: 16px;
    border: 1px solid rgba(255, 255, 255, 0.12);
    box-shadow: 0 24px 60px rgba(10, 30, 50, 0.35);
    overflow: hidden;
  }
  .login-header {
    background: linear-gradient(135deg, var(--primary-dark), var(--primary));
    padding: 2rem 1.5rem 1.75rem;
  }
  .logo-badge {
    width: 64px;
    height: 64px;
    border-radius: 16px;
    background: rgba(255, 255, 255, 0.14);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 2rem;
    color: #fff;
    margin-bottom: 0.75rem;
  }
  .form-control:focus {
    border-color: var(--primary-light);
    box-shadow: 0 0 0 0.2rem rgba(41, 128, 185, 0.18);
  }
  .input-group-text {
    background: #f8fafc;
    color: #475569;
  }
  .btn-login {
    background: linear-gradient(135deg, var(--primary), var(--primary-light));
    border: none;
    border-radius: 10px;
    transition: transform 0.15s ease, filter 0.15s ease;
  }
  .btn-login:hover {
    filter: brightness(1.06);
    transform: translateY(-1px);
  }
  .btn-toggle-pw {
    border-color: #dee2e6;
    background: #f8fafc;
    color: #475569;
  }
  .btn-toggle-pw:hover {
    background: #e2e8f0;
    color: #1e293b;
  }
</style>
</head>
<body>
<div class="container">
  <div class="row justify-content-center">
    <div class="col-md-5 col-lg-4">
      <div class="card login-card border-0">
        <div class="login-header text-white text-center">
          <div class="logo-badge"><i class="bi bi-journal-medical"></i></div>
          <h5 class="mb-1 fw-bold"><?= e(APP_NAME) ?></h5>
          <small class="opacity-75">Medical Record Tracking System</small>
        </div>
        <div class="card-body p-4 bg-white">
          <?php if ($error): ?>
          <div class="alert alert-danger py-2 d-flex align-items-center" role="alert">
            <i class="bi bi-exclamation-circle me-2"></i>
            <span><?= e($error) ?></span>
          </div>
          <?php endif; ?>
          <form method="POST" autocomplete="on">
            <?= csrfField() ?>
            <div class="mb-3">
              <label for="username" class="form-label fw-semibold text-secondary">ชื่อผู้ใช้</label>
              <div class="input-group">
                <span class="input-group-text"><i class="bi bi-person"></i></span>
                <input type="text" id="username" name="username" class="form-control" placeholder="Username" value="<?= e($_POST['username'] ?? '') ?>" autocomplete="username" required autofocus>
              </div>
            </div>
            <div class="mb-4">
              <label for="password" class="form-label fw-semibold text-secondary">รหัสผ่าน</label>
              <div class="input-group">
                <span class="input-group-text"><i class="bi bi-lock"></i></span>
                <input type="password" id="password" name="password" class="form-control" placeholder="Password" autocomplete="current-password" required>
                <button type="button" class="btn btn-toggle-pw" id="togglePassword" aria-label="แสดงหรือซ่อนรหัสผ่าน" title="แสดง/ซ่อนรหัสผ่าน">
                  <i class="bi bi-eye" id="togglePasswordIcon"></i>
                </button>
              </div>
            </div>
            <button type="submit" class="btn btn-login btn-primary w-100 py-2 fw-bold">
              <i class="bi bi-box-arrow-in-right me-2"></i>เข้าสู่ระบบ
            </button>
          </form>
        </div>
      </div>
    </div>
  </div>
</div>
<script>
(function () {
  const btn = document.getElementById('togglePassword');
  const input = document.getElementById('password');
  const icon = document.getElementById('togglePasswordIcon');
  if (btn && input && icon) {
    btn.addEventListener('click', function () {
      const isPassword = input.type === 'password';
      input.type = isPassword ? 'text' : 'password';
      icon.classList.toggle('bi-eye', !isPassword);
      icon.classList.toggle('bi-eye-slash', isPassword);
    });
  }
})();
</script>
</body>
</html>
