<?php
// includes/header.php - Shared layout header, sidebar & topbar
require_once __DIR__ . '/app_helpers.php';

$currentScript = basename($_SERVER['PHP_SELF'] ?? '');
$user          = currentUser();
$userName      = $user['full_name'] ?? '';
$userRole      = $user['role'] ?? '';
$userInitial   = mb_substr($userName !== '' ? $userName : 'U', 0, 1, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="csrf-token" content="<?= e(csrfToken()) ?>">
<title><?= e($pageTitle ?? APP_NAME) ?></title>
<!-- Bootstrap 5 -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<!-- Bootstrap Icons -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
<!-- DataTables -->
<link rel="stylesheet" href="https://cdn.datatables.net/2.0.8/css/dataTables.bootstrap5.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/buttons/3.0.2/css/buttons.bootstrap5.min.css">
<!-- Select2 -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css">
<!-- Google Font Sarabun -->
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<!-- Unified Light Medical Theme & Thai Buddhist Date Picker -->
<link rel="stylesheet" href="assets/app.css?v=1">
<link rel="stylesheet" href="assets/thai-datepicker.css?v=2">
<?php if (!empty($extraHead)) echo $extraHead; ?>
</head>
<body>

<!-- MOBILE SIDEBAR BACKDROP -->
<div class="sidebar-backdrop" id="sidebarBackdrop" onclick="toggleSidebar(false)"></div>

<!-- SIDEBAR -->
<nav class="sidebar" id="sidebar" aria-label="เมนูหลัก">
  <div class="sidebar-brand">
    <div class="d-flex align-items-center gap-2">
      <div class="brand-icon"><i class="bi bi-journal-medical"></i></div>
      <div>
        <h6>ติดตามชาร์ทผู้ป่วยใน</h6>
        <small>Medical Record Tracking</small>
      </div>
    </div>
  </div>

  <ul class="sidebar-nav nav flex-column">
    <li class="nav-section-title">ภาพรวม</li>
    <li>
      <a href="dashboard.php" class="nav-link <?= in_array($currentScript, ['index.php', 'dashboard.php'], true) ? 'active' : '' ?>">
        <i class="bi bi-speedometer2"></i> แดชบอร์ด &amp; รายงานแพทย์
      </a>
    </li>

    <li class="nav-section-title">บันทึกข้อมูล</li>
    <?php if (!isViewer()): ?>
    <li>
      <a href="scan.php" class="nav-link <?= $currentScript === 'scan.php' ? 'active' : '' ?>">
        <i class="bi bi-upc-scan"></i> สแกน Barcode รับชาร์ท
      </a>
    </li>
    <?php endif; ?>
    <li>
      <a href="chart_list.php" class="nav-link <?= in_array($currentScript, ['chart_list.php', 'chart_edit.php'], true) ? 'active' : '' ?>">
        <i class="bi bi-table"></i> รายการชาร์ททั้งหมด
      </a>
    </li>
    <?php if (!isViewer()): ?>
    <li>
      <a href="chart_add.php" class="nav-link <?= $currentScript === 'chart_add.php' ? 'active' : '' ?>">
        <i class="bi bi-plus-circle"></i> เพิ่มรายการ (Manual)
      </a>
    </li>
    <?php endif; ?>

    <li class="nav-section-title">รายงาน</li>
    <li>
      <a href="overdue.php" class="nav-link <?= $currentScript === 'overdue.php' ? 'active' : '' ?>">
        <i class="bi bi-exclamation-triangle"></i> ชาร์ทเกินกำหนด
      </a>
    </li>
    <li>
      <a href="monthly_report.php" class="nav-link <?= $currentScript === 'monthly_report.php' ? 'active' : '' ?>">
        <i class="bi bi-calendar3"></i> รายงานรายเดือน
      </a>
    </li>

    <?php if ($userRole === 'admin'): ?>
    <li class="nav-section-title">ตั้งค่า</li>
    <li>
      <a href="doctors.php" class="nav-link <?= $currentScript === 'doctors.php' ? 'active' : '' ?>">
        <i class="bi bi-person-badge"></i> จัดการแพทย์
      </a>
    </li>
    <?php endif; ?>
  </ul>
</nav>

<!-- MAIN CONTENT -->
<div class="main-content">
  <!-- TOPBAR -->
  <header class="topbar">
    <div class="d-flex align-items-center gap-3">
      <button type="button" class="btn btn-sm btn-outline-secondary d-md-none" onclick="toggleSidebar()" aria-label="เปิดเมนู">
        <i class="bi bi-list"></i>
      </button>
      <div>
        <small class="topbar-date">
          <i class="bi bi-calendar3 me-1"></i><?= e(formatThaiFullDate()) ?>
        </small>
        <div class="topbar-title"><?= e($pageTitle ?? APP_NAME) ?></div>
      </div>
    </div>
    <div class="d-flex align-items-center gap-3">
      <div class="d-none d-md-flex align-items-center gap-2">
        <div class="topbar-user-avatar" aria-hidden="true">
          <?= e($userInitial) ?>
        </div>
        <div>
          <div style="font-size:.86rem;font-weight:600;line-height:1.25;"><?= e($userName) ?></div>
          <span class="topbar-role-badge"><?= e(roleLabelTh($userRole)) ?></span>
        </div>
      </div>
      <a href="logout.php" class="btn btn-sm btn-outline-danger" title="ออกจากระบบ" aria-label="ออกจากระบบ">
        <i class="bi bi-box-arrow-right"></i>
      </a>
    </div>
  </header>

  <!-- PAGE CONTENT -->
  <main class="page-content">
