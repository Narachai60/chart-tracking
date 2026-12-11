<?php
// includes/layout.php - Shared layout components
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= $pageTitle ?? APP_NAME ?></title>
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
<link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<!-- Thai Buddhist Date Picker -->
<link rel="stylesheet" href="assets/thai-datepicker.css?v=1">
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<style>
:root {
  --primary:   #1a5276;
  --secondary: #2980b9;
  --accent:    #17a589;
  --warning:   #e67e22;
  --danger:    #c0392b;
  --success:   #27ae60;
  --light-bg:  #f0f4f8;
  --sidebar-w: 260px;
}
* { font-family: 'Sarabun', sans-serif; }
body { background: var(--light-bg); }

/* ===== SIDEBAR ===== */
.sidebar {
  position: fixed; top: 0; left: 0;
  width: var(--sidebar-w); height: 100vh;
  background: linear-gradient(180deg, #1a5276 0%, #154360 100%);
  z-index: 1000; overflow-y: auto;
  transition: transform .3s ease;
}
.sidebar-brand {
  padding: 1.5rem 1.25rem;
  border-bottom: 1px solid rgba(255,255,255,.15);
}
.sidebar-brand .brand-icon { font-size: 2rem; color: #5dade2; }
.sidebar-brand h6 { color: #fff; margin: 0; font-weight: 700; font-size: .95rem; line-height: 1.3; }
.sidebar-brand small { color: rgba(255,255,255,.6); font-size: .75rem; }
.sidebar-nav { padding: .75rem 0; }
.nav-section-title {
  padding: .5rem 1.25rem;
  font-size: .7rem; font-weight: 700;
  color: rgba(255,255,255,.4);
  text-transform: uppercase; letter-spacing: .08em;
  margin-top: .5rem;
}
.sidebar-nav .nav-link {
  color: rgba(255,255,255,.75);
  padding: .6rem 1.25rem;
  border-radius: 0;
  display: flex; align-items: center; gap: .75rem;
  font-size: .9rem; transition: all .2s;
}
.sidebar-nav .nav-link:hover,
.sidebar-nav .nav-link.active {
  color: #fff;
  background: rgba(255,255,255,.12);
  border-left: 3px solid #5dade2;
  padding-left: calc(1.25rem - 3px);
}
.sidebar-nav .nav-link i { font-size: 1.1rem; width: 1.25rem; text-align: center; }

/* ===== MAIN CONTENT ===== */
.main-content {
  margin-left: var(--sidebar-w);
  min-height: 100vh;
  display: flex; flex-direction: column;
}
.topbar {
  background: #fff;
  padding: .75rem 1.5rem;
  border-bottom: 1px solid #dee2e6;
  display: flex; align-items: center; justify-content: space-between;
  position: sticky; top: 0; z-index: 100;
  box-shadow: 0 2px 8px rgba(0,0,0,.06);
}
.page-content { padding: 1.5rem; flex: 1; }

/* ===== STAT CARDS ===== */
.stat-card {
  border-radius: 12px; border: none;
  box-shadow: 0 2px 12px rgba(0,0,0,.08);
  transition: transform .2s, box-shadow .2s;
  overflow: hidden;
}
.stat-card:hover { transform: translateY(-2px); box-shadow: 0 6px 20px rgba(0,0,0,.12); }
.stat-card .stat-icon {
  width: 54px; height: 54px; border-radius: 12px;
  display: flex; align-items: center; justify-content: center;
  font-size: 1.5rem;
}

/* ===== BADGES ===== */
.badge-status {
  font-size: .75rem; padding: .35em .65em; border-radius: 20px; font-weight: 500;
}

/* ===== TABLES ===== */
.card { border-radius: 12px; border: none; box-shadow: 0 2px 12px rgba(0,0,0,.08); }
.table th { background: #f8f9fa; font-weight: 600; font-size: .85rem; white-space: nowrap; }
.table td { vertical-align: middle; font-size: .875rem; }

/* ===== SCANNER AREA ===== */
.scanner-box {
  border: 2px dashed var(--secondary);
  border-radius: 12px; padding: 2rem;
  text-align: center; background: #f0f8ff;
  position: relative;
}
.scanner-box .scan-icon { font-size: 3rem; color: var(--secondary); animation: pulse 2s infinite; }
@keyframes pulse { 0%,100%{opacity:1;transform:scale(1)} 50%{opacity:.7;transform:scale(1.05)} }

/* ===== OVERDUE HIGHLIGHT ===== */
.overdue-row { background: #fff5f5 !important; }
.ontime-row  { background: #f0fff4 !important; }

/* ===== RESPONSIVE ===== */
@media (max-width: 768px) {
  .sidebar { transform: translateX(-100%); }
  .sidebar.show { transform: translateX(0); }
  .main-content { margin-left: 0; }
}

/* ===== SCROLLBAR ===== */
::-webkit-scrollbar { width: 6px; }
::-webkit-scrollbar-track { background: #f1f1f1; }
::-webkit-scrollbar-thumb { background: #b0bec5; border-radius: 3px; }

/* DataTables search align */
div.dataTables_wrapper div.dataTables_filter { text-align: left; }
</style>
</head>
<body>

<!-- SIDEBAR -->
<nav class="sidebar" id="sidebar">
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
    <li class="nav-section-title">หลัก</li>
    <li><a href="index.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'index.php' ? 'active' : '' ?>">
      <i class="bi bi-speedometer2"></i> แดชบอร์ด
    </a></li>

    <li class="nav-section-title">บันทึกข้อมูล</li>
    <li><a href="scan.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'scan.php' ? 'active' : '' ?>">
      <i class="bi bi-upc-scan"></i> สแกน Barcode รับชาร์ท
    </a></li>
    <li><a href="chart_list.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'chart_list.php' ? 'active' : '' ?>">
      <i class="bi bi-table"></i> รายการชาร์ททั้งหมด
    </a></li>
    <li><a href="chart_add.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'chart_add.php' ? 'active' : '' ?>">
      <i class="bi bi-plus-circle"></i> เพิ่มรายการ (Manual)
    </a></li>

    <li class="nav-section-title">รายงาน</li>
    <li><a href="dashboard.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'dashboard.php' ? 'active' : '' ?>">
      <i class="bi bi-bar-chart-line"></i> รายงานแพทย์
    </a></li>
    <li><a href="overdue.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'overdue.php' ? 'active' : '' ?>">
      <i class="bi bi-exclamation-triangle"></i> ชาร์ทเกินกำหนด
    </a></li>
    <li><a href="monthly_report.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'monthly_report.php' ? 'active' : '' ?>">
      <i class="bi bi-calendar3"></i> รายงานรายเดือน
    </a></li>

    <?php if ((currentUser()['role'] ?? '') === 'admin'): ?>
    <li class="nav-section-title">ตั้งค่า</li>
    <li><a href="doctors.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'doctors.php' ? 'active' : '' ?>">
      <i class="bi bi-person-badge"></i> จัดการแพทย์
    </a></li>
    <li><a href="users.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'users.php' ? 'active' : '' ?>">
      <i class="bi bi-people"></i> จัดการผู้ใช้
    </a></li>
    <?php endif; ?>
  </ul>
</nav>

<!-- MAIN CONTENT -->
<div class="main-content">
  <!-- TOPBAR -->
  <div class="topbar">
    <div class="d-flex align-items-center gap-3">
      <button class="btn btn-sm btn-outline-secondary d-md-none" onclick="document.getElementById('sidebar').classList.toggle('show')">
        <i class="bi bi-list"></i>
      </button>
      <div>
        <small class="text-muted d-block" style="font-size:.75rem;">
          <i class="bi bi-calendar3 me-1"></i><?= date('l, d F Y') ?>
        </small>
        <strong style="font-size:.95rem;"><?= $pageTitle ?? '' ?></strong>
      </div>
    </div>
    <div class="d-flex align-items-center gap-3">
      <div class="d-none d-md-flex align-items-center gap-2">
        <div class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center" style="width:36px;height:36px;font-size:.9rem;">
          <?= mb_substr(currentUser()['full_name'] ?? 'A', 0, 1) ?>
        </div>
        <div>
          <div style="font-size:.85rem;font-weight:600;"><?= htmlspecialchars(currentUser()['full_name'] ?? '') ?></div>
          <div style="font-size:.75rem;color:#888;"><?= currentUser()['role'] ?? '' ?></div>
        </div>
      </div>
      <a href="logout.php" class="btn btn-sm btn-outline-danger"><i class="bi bi-box-arrow-right"></i></a>
    </div>
  </div>

  <!-- PAGE CONTENT -->
  <div class="page-content">
