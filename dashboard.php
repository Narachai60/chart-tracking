<?php
// dashboard.php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

$possiblePaths = [
    __DIR__ . '/../config/database.php',
    __DIR__ . '/config/database.php',
    dirname(__DIR__) . '/config/database.php',
];
$configLoaded = false;
foreach ($possiblePaths as $path) {
    if (file_exists($path)) { require_once $path; $configLoaded = true; break; }
}
if (!$configLoaded) {
    http_response_code(500);
    die('<pre style="color:red">ERROR: ไม่พบ config/database.php<br>' . implode('<br>', $possiblePaths) . '</pre>');
}
if (function_exists('requireLogin')) requireLogin();
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>ติดตามชาร์ต — แดชบอร์ด</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Sarabun:ital,wght@0,300;0,400;0,500;0,600;0,700;1,400&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/thai-datepicker.css?v=1">
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.js"></script>
<style>
/* ── Reset ── */
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

/* ── Design tokens ── */
:root {
  --sidebar-bg:      #0d2137;
  --sidebar-accent:  #2c7be5;

  --page-bg:         #eef2f8;
  --surface:         #ffffff;
  --surface-alt:     #f7f9fd;
  --surface-dark:    #152c44;
  --surface-dark-2:  #1a3554;
  --surface-dark-hover: #1f3e61;

  --text-primary:    #111827;
  --text-secondary:  #374151;
  --text-muted:      #6b7280;
  --text-faint:      #9ca3af;
  --text-on-dark:    #e2eaf6;
  --text-on-dark-2:  #7fa8cc;
  --text-on-dark-3:  #4d7a9e;

  --blue:            #2563eb;
  --blue-light:      #dbeafe;
  --blue-mid:        #3b82f6;
  --green:           #16a34a;
  --green-light:     #dcfce7;
  --green-mid:       #22c55e;
  --orange:          #ea580c;
  --orange-light:    #ffedd5;
  --orange-mid:      #f97316;
  --red:             #dc2626;
  --red-light:       #fee2e2;
  --red-mid:         #ef4444;
  --yellow:          #ca8a04;
  --yellow-light:    #fef9c3;
  --yellow-mid:      #eab308;
  --purple:          #7c3aed;
  --purple-light:    #ede9fe;

  --ok-text:         #15803d;
  --ok-bg:           #dcfce7;
  --ok-border:       #bbf7d0;
  --warn-text:       #92400e;
  --warn-bg:         #fef3c7;
  --warn-border:     #fde68a;
  --danger-text:     #991b1b;
  --danger-bg:       #fee2e2;
  --danger-border:   #fecaca;
  --info-text:       #1e40af;
  --info-bg:         #dbeafe;
  --info-border:     #bfdbfe;

  --r-xs:   4px;
  --r-sm:   6px;
  --r-md:   10px;
  --r-lg:   14px;
  --r-xl:   20px;

  --shadow-xs:  0 1px 2px rgba(0,0,0,.06);
  --shadow-sm:  0 1px 4px rgba(0,0,0,.08), 0 1px 2px rgba(0,0,0,.04);
  --shadow-md:  0 4px 16px rgba(0,0,0,.10), 0 2px 6px rgba(0,0,0,.06);
  --shadow-dark: 0 4px 20px rgba(0,0,0,.30);

  --transition: .15s ease;
}

body {
  font-family: 'Sarabun', 'Noto Sans Thai', sans-serif;
  background: var(--page-bg);
  color: var(--text-primary);
  font-size: 14px;
  line-height: 1.6;
  min-height: 100vh;
}

/* ── Page wrapper ── */
.page-wrap {
  max-width: 100%;
  padding: 1.5rem 1.75rem 3rem;
}

/* ══════════════════════════════════════
   TOP BAR
══════════════════════════════════════ */
.top-bar {
  display: flex;
  align-items: flex-start;
  gap: 16px;
  flex-wrap: wrap;
  margin-bottom: 1.5rem;
}
.top-bar-left {
  display: flex;
  flex-direction: column;
  gap: 6px;
}
.breadcrumb {
  display: flex;
  align-items: center;
  gap: 6px;
  font-size: 12px;
  color: var(--text-muted);
}
.breadcrumb svg { width: 12px; height: 12px; opacity: .5; }
.page-title {
  font-size: 20px;
  font-weight: 700;
  color: var(--text-primary);
  letter-spacing: -.02em;
  line-height: 1.2;
}
.page-title span {
  font-weight: 400;
  color: var(--text-muted);
  font-size: 13px;
  margin-left: 6px;
  letter-spacing: 0;
}
.target-badge {
  display: none;
  align-items: center;
  gap: 6px;
  padding: 4px 12px;
  border-radius: 20px;
  font-size: 12px;
  font-weight: 600;
  letter-spacing: .02em;
  margin-top: 2px;
  width: fit-content;
}
.target-badge .dot {
  width: 6px; height: 6px;
  border-radius: 50%;
  background: currentColor;
  flex-shrink: 0;
}
.badge-ok     { background: var(--ok-bg);     color: var(--ok-text);     border: 1px solid var(--ok-border); }
.badge-fail   { background: var(--danger-bg); color: var(--danger-text); border: 1px solid var(--danger-border); }

/* ─── FILTER PANEL ─── */
.filter-panel {
  background: var(--surface);
  border: 1px solid #e2e8f0;
  border-radius: var(--r-lg);
  padding: 14px 16px;
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
  align-items: flex-end;
  margin-bottom: 1.5rem;
  box-shadow: var(--shadow-xs);
}

.filter-group-label {
  font-size: 11px;
  font-weight: 600;
  color: var(--text-muted);
  letter-spacing: .06em;
  text-transform: uppercase;
  margin-bottom: 5px;
}
.filter-col { display: flex; flex-direction: column; }

.filter-mode-tabs {
  display: flex;
  background: var(--page-bg);
  border-radius: var(--r-sm);
  padding: 2px;
  gap: 2px;
}
.mode-tab {
  padding: 5px 12px;
  border-radius: 5px;
  font-size: 12px;
  font-weight: 600;
  color: var(--text-muted);
  cursor: pointer;
  border: none;
  background: transparent;
  transition: var(--transition);
  font-family: inherit;
  white-space: nowrap;
}
.mode-tab.active {
  background: var(--surface);
  color: var(--blue);
  box-shadow: var(--shadow-xs);
}
.mode-tab:hover:not(.active) {
  color: var(--text-secondary);
  background: rgba(255,255,255,.6);
}

/* Sub-filter groups */
.filter-sub { display: flex; gap: 8px; align-items: flex-end; flex-wrap: wrap; }
.filter-sub.hidden { display: none; }

.field-group { display: flex; flex-direction: column; }
.field-label {
  font-size: 11px;
  color: var(--text-muted);
  margin-bottom: 4px;
  font-weight: 500;
}

.fld {
  height: 34px;
  padding: 0 10px;
  border: 1px solid #d1d9e6;
  border-radius: var(--r-sm);
  font-family: inherit;
  font-size: 13px;
  color: var(--text-primary);
  background: var(--surface);
  outline: none;
  transition: border-color var(--transition), box-shadow var(--transition);
  cursor: pointer;
  -webkit-appearance: none;
  appearance: none;
}
.fld:hover  { border-color: #a0aec0; }
.fld:focus  { border-color: var(--blue); box-shadow: 0 0 0 3px rgba(37,99,235,.12); }
.fld[type="date"] { padding: 0 8px; min-width: 128px; }
select.fld  { padding-right: 28px; background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%236b7280' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'%3E%3C/polyline%3E%3C/svg%3E"); background-repeat: no-repeat; background-position: right 8px center; }

.date-sep {
  color: var(--text-muted);
  font-size: 13px;
  margin-bottom: 6px;
  align-self: flex-end;
}

.btn-apply {
  height: 34px;
  padding: 0 18px;
  background: var(--blue);
  color: #fff;
  border: none;
  border-radius: var(--r-sm);
  font-family: inherit;
  font-size: 13px;
  font-weight: 600;
  cursor: pointer;
  transition: background var(--transition), transform var(--transition);
  display: flex;
  align-items: center;
  gap: 6px;
  white-space: nowrap;
}
.btn-apply:hover  { background: #1d4ed8; }
.btn-apply:active { transform: scale(.98); }
.btn-apply svg { width: 14px; height: 14px; }

.btn-reset {
  height: 34px;
  padding: 0 12px;
  background: transparent;
  color: var(--text-muted);
  border: 1px solid #d1d9e6;
  border-radius: var(--r-sm);
  font-family: inherit;
  font-size: 13px;
  cursor: pointer;
  transition: var(--transition);
  white-space: nowrap;
}
.btn-reset:hover { border-color: #a0aec0; color: var(--text-secondary); background: var(--surface-alt); }

/* Active filter chips */
.filter-chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-bottom: 1.25rem;
  min-height: 0;
}
.filter-chip {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 3px 10px;
  background: var(--blue-light);
  color: var(--info-text);
  border: 1px solid var(--info-border);
  border-radius: 20px;
  font-size: 12px;
  font-weight: 500;
}
.filter-chip .chip-label { opacity: .7; }

/* ── Error ── */
.error-box {
  background: var(--danger-bg);
  color: var(--danger-text);
  border: 1px solid var(--danger-border);
  border-radius: var(--r-md);
  padding: 12px 16px;
  font-size: 13px;
  margin-bottom: 1.5rem;
  display: none;
  align-items: center;
  gap: 10px;
}
.error-box svg { width: 18px; height: 18px; flex-shrink: 0; }

/* ══════════════════════════════════════
   METRIC CARDS
══════════════════════════════════════ */
.metrics-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(148px, 1fr));
  gap: 10px;
  margin-bottom: 1.5rem;
}
.metric-card {
  background: var(--surface-dark);
  border-radius: var(--r-lg);
  padding: 16px 16px 14px;
  position: relative;
  overflow: hidden;
  cursor: default;
  transition: transform var(--transition), box-shadow var(--transition);
  border: 1px solid rgba(255,255,255,.05);
}
.metric-card:hover {
  transform: translateY(-2px);
  box-shadow: var(--shadow-dark);
}
.metric-card .accent-bar {
  position: absolute;
  top: 0; left: 0; right: 0;
  height: 3px;
  border-radius: var(--r-lg) var(--r-lg) 0 0;
  background: var(--blue-mid);
}
.metric-card .accent-bar.ok     { background: var(--green-mid); }
.metric-card .accent-bar.warn   { background: var(--yellow-mid); }
.metric-card .accent-bar.danger { background: var(--red-mid); }
.metric-card .accent-bar.purple { background: #a78bfa; }

.metric-icon {
  position: absolute;
  top: 14px; right: 14px;
  width: 28px; height: 28px;
  border-radius: var(--r-sm);
  background: rgba(255,255,255,.06);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 14px;
  opacity: .6;
}
.metric-label {
  font-size: 11px;
  color: var(--text-on-dark-2);
  margin-bottom: 10px;
  line-height: 1.4;
  font-weight: 400;
  max-width: calc(100% - 40px);
}
.metric-value {
  font-size: 28px;
  font-weight: 700;
  color: var(--text-on-dark);
  letter-spacing: -.03em;
  line-height: 1;
  font-variant-numeric: tabular-nums;
}
.metric-value.ok     { color: #4ade80; }
.metric-value.warn   { color: #fbbf24; }
.metric-value.danger { color: #f87171; }
.metric-value.purple { color: #c4b5fd; }
.metric-sub {
  font-size: 11px;
  color: var(--text-on-dark-3);
  margin-top: 6px;
  display: flex;
  align-items: center;
  gap: 4px;
}
.metric-sub .sub-badge {
  display: inline-flex;
  align-items: center;
  padding: 1px 7px;
  border-radius: 10px;
  font-size: 10.5px;
  font-weight: 600;
  background: rgba(255,255,255,.1);
  color: var(--text-on-dark);
}

/* Skeleton */
.skeleton {
  background: linear-gradient(90deg, rgba(255,255,255,.05) 25%, rgba(255,255,255,.12) 50%, rgba(255,255,255,.05) 75%);
  background-size: 200% 100%;
  animation: shimmer 1.5s infinite;
  border-radius: 6px;
}
@keyframes shimmer { 0% { background-position: 200% 0; } 100% { background-position: -200% 0; } }

.loading-msg {
  color: var(--text-muted);
  font-size: 13px;
  padding: 3rem;
  text-align: center;
}

/* ══════════════════════════════════════
   SECTION HEADING
══════════════════════════════════════ */
.section-heading {
  display: flex;
  align-items: center;
  gap: 10px;
  margin: 2rem 0 1rem;
}
.section-heading-left {
  display: flex;
  align-items: center;
  gap: 8px;
}
.section-heading h2 {
  font-size: 11px;
  font-weight: 700;
  color: var(--text-muted);
  letter-spacing: .1em;
  text-transform: uppercase;
}
.section-heading .sh-icon {
  width: 22px; height: 22px;
  border-radius: var(--r-xs);
  background: var(--blue-light);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 11px;
}
.section-heading::after {
  content: '';
  flex: 1;
  height: 1px;
  background: linear-gradient(90deg, #dde4ef 0%, transparent 100%);
}

/* ══════════════════════════════════════
   CHART CARDS
══════════════════════════════════════ */
.charts-row {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 14px;
  margin-bottom: 14px;
}
.chart-card,
.chart-card-full {
  background: var(--surface-dark);
  border-radius: var(--r-lg);
  padding: 1.2rem 1.35rem 1.35rem;
  position: relative;
  overflow: hidden;
  border: 1px solid rgba(255,255,255,.05);
}
.chart-card-full { margin-bottom: 14px; }

.chart-card-header {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  margin-bottom: 12px;
}
.chart-title {
  font-size: 13px;
  font-weight: 600;
  color: var(--text-on-dark);
  margin-bottom: 2px;
  letter-spacing: -.01em;
}
.chart-subtitle {
  font-size: 11px;
  color: var(--text-on-dark-2);
  line-height: 1.4;
}
.chart-badge {
  padding: 3px 9px;
  border-radius: 12px;
  font-size: 11px;
  font-weight: 600;
  background: rgba(255,255,255,.08);
  color: var(--text-on-dark-2);
  flex-shrink: 0;
}

/* Legend */
.legend {
  display: flex;
  flex-wrap: wrap;
  gap: 10px 16px;
  margin-bottom: 14px;
  font-size: 11.5px;
  color: var(--text-on-dark-2);
  align-items: center;
}
.leg-dot {
  width: 9px; height: 9px;
  border-radius: 2px;
  display: inline-block;
  margin-right: 5px;
  vertical-align: middle;
  flex-shrink: 0;
}
.legend span { display: flex; align-items: center; }

/* ══════════════════════════════════════
   DOCTOR TABLE
══════════════════════════════════════ */
.table-card {
  background: var(--surface);
  border-radius: var(--r-lg);
  border: 1px solid #e2e8f0;
  overflow: hidden;
  box-shadow: var(--shadow-sm);
  margin-bottom: 2rem;
}
.table-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 14px 18px 13px;
  border-bottom: 1px solid #eef2f9;
  background: var(--surface-alt);
  gap: 12px;
}
.table-header-left { display: flex; align-items: center; gap: 10px; }
.table-header-title {
  font-size: 13px;
  font-weight: 600;
  color: var(--text-primary);
}
.table-count {
  font-size: 11px;
  color: var(--text-muted);
  background: var(--surface);
  padding: 2px 10px;
  border-radius: 20px;
  border: 1px solid #dde4ef;
  font-weight: 500;
}
.table-search {
  position: relative;
  margin-left: auto;
}
.table-search input {
  height: 32px;
  padding: 0 10px 0 30px;
  border: 1px solid #d1d9e6;
  border-radius: var(--r-sm);
  font-family: inherit;
  font-size: 12.5px;
  outline: none;
  background: var(--surface);
  color: var(--text-primary);
  width: 180px;
  transition: border-color var(--transition), box-shadow var(--transition);
}
.table-search input:focus { border-color: var(--blue); box-shadow: 0 0 0 3px rgba(37,99,235,.1); }
.table-search svg {
  position: absolute;
  left: 9px; top: 50%;
  transform: translateY(-50%);
  width: 13px; height: 13px;
  color: var(--text-muted);
  pointer-events: none;
}
.table-scroll { overflow-x: auto; }

table {
  width: 100%;
  border-collapse: collapse;
  font-size: 13px;
  min-width: 980px;
}
thead th {
  background: #f8fafd;
  padding: 10px 14px;
  text-align: left;
  font-weight: 700;
  font-size: 10.5px;
  color: var(--text-muted);
  border-bottom: 1.5px solid #eef2f9;
  white-space: nowrap;
  letter-spacing: .06em;
  text-transform: uppercase;
  cursor: pointer;
  user-select: none;
  transition: background var(--transition);
}
thead th:hover { background: #f1f5fb; color: var(--text-secondary); }
thead th .sort-icon { opacity: .3; margin-left: 4px; font-size: 10px; }
thead th.sorted .sort-icon { opacity: 1; color: var(--blue); }
thead th.center { text-align: center; }
thead th.right  { text-align: right; }

tbody tr {
  border-bottom: 1px solid #f1f5fb;
  transition: background var(--transition);
}
tbody tr:last-child { border-bottom: none; }
tbody tr:hover { background: #f5f8ff; }
tbody td {
  padding: 11px 14px;
  vertical-align: middle;
  color: var(--text-secondary);
}
tbody td.center { text-align: center; }
tbody td.right  { text-align: right; }

/* Doctor name */
.dr-name { display: flex; align-items: center; gap: 10px; }
.dr-avatar {
  width: 30px; height: 30px;
  border-radius: 50%;
  background: linear-gradient(135deg, #1e40af, #3b82f6);
  color: #fff;
  font-size: 11px;
  font-weight: 700;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  letter-spacing: .05em;
}
.dr-avatar-wrap {
  display: flex;
  flex-direction: column;
}
.dr-avatar-name {
  font-size: 13px;
  font-weight: 600;
  color: var(--text-primary);
}
.dr-dept {
  font-size: 11px;
  color: var(--text-muted);
}

/* Pills */
.pill {
  display: inline-flex;
  align-items: center;
  padding: 2px 9px;
  border-radius: 20px;
  font-size: 11.5px;
  font-weight: 600;
  white-space: nowrap;
  letter-spacing: .01em;
}
.pill-ok     { background: var(--ok-bg);     color: var(--ok-text);     border: 1px solid var(--ok-border); }
.pill-warn   { background: var(--warn-bg);   color: var(--warn-text);   border: 1px solid var(--warn-border); }
.pill-danger { background: var(--danger-bg); color: var(--danger-text); border: 1px solid var(--danger-border); }
.pill-info   { background: var(--info-bg);   color: var(--info-text);   border: 1px solid var(--info-border); }

/* Inline progress bar */
.bar-inline {
  display: flex;
  align-items: center;
  gap: 9px;
  min-width: 170px;
}
.bar-track {
  flex: 1;
  background: #e9eef8;
  border-radius: 4px;
  height: 6px;
  overflow: hidden;
  min-width: 60px;
}
.bar-fill {
  height: 6px;
  border-radius: 4px;
  transition: width .5s cubic-bezier(.4,0,.2,1);
}
.bar-fill-ok     { background: linear-gradient(90deg, #16a34a, #4ade80); }
.bar-fill-warn   { background: linear-gradient(90deg, #ca8a04, #fbbf24); }
.bar-fill-danger { background: linear-gradient(90deg, #dc2626, #f87171); }

.num-neutral { color: var(--text-muted); font-size: 12px; }

/* Rank column */
.rank-cell {
  font-size: 11px;
  font-weight: 700;
  color: var(--text-muted);
  min-width: 30px;
  text-align: center;
}
.rank-cell.top { color: #d97706; }

/* ══════════════════════════════════════
   EMPTY STATE
══════════════════════════════════════ */
.empty-state {
  text-align: center;
  padding: 3rem 1rem;
  color: var(--text-muted);
}
.empty-state .empty-icon { font-size: 32px; margin-bottom: 10px; opacity: .4; }
.empty-state p { font-size: 14px; }

/* ══════════════════════════════════════
   RESPONSIVE
══════════════════════════════════════ */
@media (max-width: 900px) {
  .charts-row { grid-template-columns: 1fr; }
}
@media (max-width: 768px) {
  .page-wrap { padding: 1rem; }
  .metrics-grid { grid-template-columns: repeat(2, 1fr); }
  .filter-panel { flex-direction: column; }
}
</style>
</head>
<?php include 'includes/header.php'; ?>
<body>
<div class="page-wrap">

  <!-- ── Top bar ── -->
  <div class="top-bar">
    <div class="top-bar-left">
      <div class="breadcrumb">
        <span>ระบบติดตามชาร์ต</span>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 18 15 12 9 6"></polyline></svg>
        <span>แดชบอร์ด</span>
      </div>
      <div class="page-title">รายงานแพทย์ <span>Medical Record Tracking</span></div>
      <span id="target-badge" class="target-badge"><span class="dot"></span><span id="target-text"></span></span>
    </div>
  </div>

  <!-- ── Filter Panel ── -->
  <div class="filter-panel">
    <!-- Mode selector -->
    <div class="filter-col">
      <div class="filter-group-label">โหมดกรอง</div>
      <div class="filter-mode-tabs">
        <button class="mode-tab active" data-mode="month" onclick="switchMode('month')">รายเดือน</button>
        <button class="mode-tab" data-mode="quarter" onclick="switchMode('quarter')">ไตรมาส</button>
        <button class="mode-tab" data-mode="range" onclick="switchMode('range')">ช่วงวันที่</button>
      </div>
    </div>

    <!-- Month mode -->
    <div class="filter-sub" id="mode-month">
      <div class="field-group">
        <div class="field-label">เดือน</div>
        <select id="sel-month" class="fld">
          <option value="0">ทุกเดือน</option>
          <option value="1">มกราคม</option>
          <option value="2">กุมภาพันธ์</option>
          <option value="3">มีนาคม</option>
          <option value="4">เมษายน</option>
          <option value="5">พฤษภาคม</option>
          <option value="6">มิถุนายน</option>
          <option value="7">กรกฎาคม</option>
          <option value="8">สิงหาคม</option>
          <option value="9">กันยายน</option>
          <option value="10">ตุลาคม</option>
          <option value="11">พฤศจิกายน</option>
          <option value="12">ธันวาคม</option>
        </select>
      </div>
      <div class="field-group">
        <div class="field-label">ปี</div>
        <select id="sel-year" class="fld" style="min-width:90px"></select>
      </div>
    </div>

    <!-- Quarter mode -->
    <div class="filter-sub hidden" id="mode-quarter">
      <div class="field-group">
        <div class="field-label">ปีงบประมาณ</div>
        <select id="sel-fy" class="fld" style="min-width:90px"></select>
      </div>
      <div class="field-group">
        <div class="field-label">ไตรมาส</div>
        <select id="sel-quarter" class="fld">
          <option value="0">ทุกไตรมาส</option>
          <option value="1">Q1 — ต.ค. – ธ.ค.</option>
          <option value="2">Q2 — ม.ค. – มี.ค.</option>
          <option value="3">Q3 — เม.ย. – มิ.ย.</option>
          <option value="4">Q4 — ก.ค. – ก.ย.</option>
        </select>
      </div>
      <!-- Quarter preview chips -->
      <div class="field-group" style="justify-content: flex-end;">
        <div class="field-label" style="visibility:hidden">ช่วงเวลา</div>
        <div id="quarter-preview" style="font-size:12px;color:var(--text-muted);padding:7px 0;white-space:nowrap"></div>
      </div>
    </div>

    <!-- Date range mode -->
    <div class="filter-sub hidden" id="mode-range">
      <div class="field-group">
        <div class="field-label">วันที่เริ่มต้น</div>
        <input type="date" id="date-from" class="fld">
      </div>
      <div class="date-sep">—</div>
      <div class="field-group">
        <div class="field-label">วันที่สิ้นสุด</div>
        <input type="date" id="date-to" class="fld">
      </div>
      <div class="field-group" style="justify-content: flex-end;">
        <div class="field-label" style="visibility:hidden">ทางลัด</div>
        <div style="display:flex;gap:4px;flex-wrap:wrap">
          <button class="btn-reset" onclick="setRangePreset('this-month')" title="เดือนนี้" style="height:34px;font-size:12px;padding:0 10px">เดือนนี้</button>
          <button class="btn-reset" onclick="setRangePreset('last-month')" title="เดือนที่แล้ว" style="height:34px;font-size:12px;padding:0 10px">เดือนก่อน</button>
          <button class="btn-reset" onclick="setRangePreset('this-fy')" title="ปีงบปัจจุบัน" style="height:34px;font-size:12px;padding:0 10px">ปีงบฯ นี้</button>
        </div>
      </div>
    </div>

    <!-- Actions -->
    <div style="display:flex;gap:6px;align-items:flex-end;margin-left:auto">
      <button class="btn-reset" onclick="resetFilter()">รีเซ็ต</button>
      <button class="btn-apply" id="btn-apply" onclick="fetchAll()">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
        แสดงผล
      </button>
    </div>
  </div>

  <!-- Active filter chips -->
  <div id="filter-chips" class="filter-chips"></div>

  <!-- ── Error ── -->
  <div id="error-box" class="error-box">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
    <span id="error-msg"></span>
  </div>

  <!-- ── Metric cards ── -->
  <div id="metrics-grid" class="metrics-grid">
    <div class="loading-msg" style="grid-column:1/-1">กำลังโหลดข้อมูล...</div>
  </div>

  <!-- ── Charts row ── -->
  <div class="section-heading">
    <div class="section-heading-left">
      <span class="sh-icon">📊</span>
      <h2>ภาพรวม</h2>
    </div>
  </div>
  <div class="charts-row">
    <div class="chart-card">
      <div class="chart-card-header">
        <div>
          <div class="chart-title">สถานะชาร์ต</div>
          <div class="chart-subtitle">แยกตามประเภทสถานะ</div>
        </div>
        <span class="chart-badge" id="pie-total-badge">—</span>
      </div>
      <div id="pie-legend" class="legend"></div>
      <div style="position:relative;height:210px">
        <canvas id="pieChart"></canvas>
      </div>
    </div>
    <div class="chart-card">
      <div class="chart-card-header">
        <div>
          <div class="chart-title">แนวโน้มรายเดือน</div>
          <div class="chart-subtitle">จำนวนชาร์ตตามช่วงเวลาที่เลือก</div>
        </div>
      </div>
      <div class="legend">
        <span><span class="leg-dot" style="background:#60a5fa"></span>ทั้งหมด</span>
        <span><span class="leg-dot" style="background:#f87171"></span>เกินกำหนด</span>
        <span><span class="leg-dot" style="background:#4ade80"></span>เสร็จสิ้น</span>
      </div>
      <div style="position:relative;height:210px">
        <canvas id="trendChart"></canvas>
      </div>
    </div>
  </div>

  <!-- ── Avg overdue per doctor ── -->
  <div class="chart-card-full">
    <div class="chart-card-header">
      <div>
        <div class="chart-title">เฉลี่ยวันเกินกำหนดต่อแพทย์</div>
        <div class="chart-subtitle">เปรียบเทียบแพทย์ส่งชาร์ต vs ตรวจสอบ (audit)</div>
      </div>
    </div>
    <div class="legend">
      <span><span class="leg-dot" style="background:#60a5fa"></span>แพทย์ส่งชาร์ต</span>
      <span><span class="leg-dot" style="background:#fb923c"></span>ตรวจสอบ (audit)</span>
    </div>
    <div style="position:relative" id="avg-chart-wrap">
      <canvas id="avgChart"></canvas>
    </div>
  </div>

  <!-- ── Doctor table ── -->
  <div class="section-heading">
    <div class="section-heading-left">
      <span class="sh-icon">👨‍⚕️</span>
      <h2>รายละเอียดแพทย์</h2>
    </div>
  </div>
  <div class="table-card">
    <div class="table-header">
      <div class="table-header-left">
        <div class="table-header-title">สรุปผลการดำเนินการรายแพทย์</div>
        <span id="table-count" class="table-count">—</span>
      </div>
      <div class="table-search">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
        <input type="text" id="table-search-input" placeholder="ค้นหาแพทย์..." oninput="filterTable()">
      </div>
    </div>
    <div class="table-scroll">
      <div id="doctor-table-container">
        <div class="loading-msg">กำลังโหลด...</div>
      </div>
    </div>
  </div>

</div><!-- /page-wrap -->

<script src="assets/thai-datepicker.js?v=1"></script>
<script>
(function () {
  'use strict';

  const PIE_COLORS = ['#60a5fa','#4ade80','#fb923c','#a78bfa','#f87171','#34d399','#fbbf24','#f472b6'];

  Chart.defaults.color = '#7fa8cc';
  Chart.defaults.borderColor = 'rgba(255,255,255,0.06)';

  let pieInst, trendInst, avgInst;
  let currentMode = 'month';
  let allDoctorRows = [];

  /* ─── Helpers ─── */
  const n       = (v, d = 0) => { const f = parseFloat(v ?? 0); return isNaN(f) ? 0 : d ? f.toFixed(d) : Math.round(f); };
  const pct     = v => parseFloat(v ?? 0);
  const pillCls = p => p >= 95 ? 'pill-ok' : p >= 80 ? 'pill-warn' : 'pill-danger';
  const barCls  = p => p >= 95 ? 'bar-fill-ok' : p >= 80 ? 'bar-fill-warn' : 'bar-fill-danger';
  const metCls  = p => p >= 95 ? 'ok' : p >= 80 ? 'warn' : 'danger';
  const initials= name => (name||'?').split(' ').map(w=>w[0]).join('').slice(0,2).toUpperCase();

  const MONTH_TH = ['','ม.ค.','ก.พ.','มี.ค.','เม.ย.','พ.ค.','มิ.ย.','ก.ค.','ส.ค.','ก.ย.','ต.ค.','พ.ย.','ธ.ค.'];
  const MONTH_FULL = ['','มกราคม','กุมภาพันธ์','มีนาคม','เมษายน','พฤษภาคม','มิถุนายน','กรกฎาคม','สิงหาคม','กันยายน','ตุลาคม','พฤศจิกายน','ธันวาคม'];

  /* Quarter definitions (fiscal year starts Oct) */
  const QUARTERS = {
    1: { months: [10, 11, 12], label: 'Q1 (ต.ค. – ธ.ค.)' },
    2: { months: [1,  2,  3],  label: 'Q2 (ม.ค. – มี.ค.)' },
    3: { months: [4,  5,  6],  label: 'Q3 (เม.ย. – มิ.ย.)' },
    4: { months: [7,  8,  9],  label: 'Q4 (ก.ค. – ก.ย.)' },
  };

  /* ─── API URL ─── */
  const API_BASE = (() => {
    const parts = window.location.pathname.split('/');
    parts.pop();
    return parts.join('/') + '/api/dashboard_data.php';
  })();

  function buildApiUrl() {
    const params = new URLSearchParams({ type: 'all' });

    if (currentMode === 'month') {
      params.set('month', document.getElementById('sel-month').value);
      params.set('year',  document.getElementById('sel-year').value);

    } else if (currentMode === 'quarter') {
      const fy = parseInt(document.getElementById('sel-fy').value);
      const q  = parseInt(document.getElementById('sel-quarter').value);
      if (q === 0) {
        /* Whole fiscal year: Oct (fy-1) – Sep (fy) */
        params.set('date_from', `${fy - 1}-10-01`);
        params.set('date_to',   `${fy}-09-30`);
      } else {
        const { months } = QUARTERS[q];
        const calYear = (q === 1) ? fy - 1 : fy;
        const lastDay = new Date(calYear, months[2], 0).getDate();
        params.set('date_from', `${calYear}-${String(months[0]).padStart(2,'0')}-01`);
        params.set('date_to',   `${calYear}-${String(months[2]).padStart(2,'0')}-${lastDay}`);
      }

    } else if (currentMode === 'range') {
      const f = document.getElementById('date-from').value;
      const t = document.getElementById('date-to').value;
      if (f) params.set('date_from', f);
      if (t) params.set('date_to',   t);
    }

    return `${API_BASE}?${params.toString()}`;
  }

  /* ─── Fetch all ─── */
  async function fetchAll() {
    showLoading();
    renderFilterChips();
    try {
      const res  = await fetch(buildApiUrl());
      if (!res.ok) throw new Error('HTTP ' + res.status);
      const json = await res.json();
      if (!json.success) throw new Error(json.message || 'API error');
      document.getElementById('error-box').style.display = 'none';
      renderMetrics(json.metrics);
      renderPie(json.status_pie);
      renderTrend(json.monthly_trend);
      renderAvg(json.avg_overdue);
      allDoctorRows = json.doctor_table || [];
      renderDoctorTable(allDoctorRows);
    } catch (e) {
      const eb = document.getElementById('error-box');
      document.getElementById('error-msg').textContent = 'ไม่สามารถเชื่อมต่อ API ได้: ' + e.message;
      eb.style.display = 'flex';
      document.getElementById('metrics-grid').innerHTML = '';
    }
  }
  window.fetchAll = fetchAll;

  function showLoading() {
    document.getElementById('metrics-grid').innerHTML = '<div class="loading-msg" style="grid-column:1/-1">กำลังโหลด...</div>';
    document.getElementById('doctor-table-container').innerHTML = '<div class="loading-msg">กำลังโหลด...</div>';
  }

  /* ─── Active filter chips ─── */
  function renderFilterChips() {
    const el = document.getElementById('filter-chips');
    let chips = [];

    if (currentMode === 'month') {
      const m = parseInt(document.getElementById('sel-month').value);
      const y = document.getElementById('sel-year').value;
      chips.push({ label: 'เดือน', value: (m === 0 ? 'ทุกเดือน' : MONTH_FULL[m]) + ' ' + y });

    } else if (currentMode === 'quarter') {
      const fy = document.getElementById('sel-fy').value;
      const q  = parseInt(document.getElementById('sel-quarter').value);
      chips.push({ label: 'ปีงบ', value: `FY${fy}` });
      chips.push({ label: 'ไตรมาส', value: q === 0 ? 'ทุกไตรมาส' : QUARTERS[q].label });

    } else if (currentMode === 'range') {
      const f = document.getElementById('date-from').value;
      const t = document.getElementById('date-to').value;
      const fmtBE = v => (window.ThaiDatePicker ? window.ThaiDatePicker.formatBE(v) : v);
      if (f || t) chips.push({ label: 'ช่วงวันที่', value: (f ? fmtBE(f) : '?') + ' ถึง ' + (t ? fmtBE(t) : '?') });
    }

    el.innerHTML = chips.map(c =>
      `<span class="filter-chip"><span class="chip-label">${c.label}:</span> ${c.value}</span>`
    ).join('');
  }

  /* ─── Mode switch ─── */
  function switchMode(mode) {
    currentMode = mode;
    document.querySelectorAll('.mode-tab').forEach(t => {
      t.classList.toggle('active', t.dataset.mode === mode);
    });
    document.getElementById('mode-month').classList.toggle('hidden',   mode !== 'month');
    document.getElementById('mode-quarter').classList.toggle('hidden', mode !== 'quarter');
    document.getElementById('mode-range').classList.toggle('hidden',   mode !== 'range');
    if (mode === 'quarter') updateQuarterPreview();
  }
  window.switchMode = switchMode;

  function updateQuarterPreview() {
    const q  = parseInt(document.getElementById('sel-quarter').value);
    const fy = parseInt(document.getElementById('sel-fy').value);
    const el = document.getElementById('quarter-preview');
    if (q === 0) {
      el.textContent = `ต.ค. ${fy-1} – ก.ย. ${fy}`;
    } else {
      const { months } = QUARTERS[q];
      const calYear = q === 1 ? fy - 1 : fy;
      el.textContent = `${MONTH_TH[months[0]]} – ${MONTH_TH[months[2]]} ${calYear}`;
    }
  }

  /* ─── Date range presets ─── */
  function setRangePreset(preset) {
    const now    = new Date();
    const toISO  = d => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
    let from, to;
    if (preset === 'this-month') {
      from = new Date(now.getFullYear(), now.getMonth(), 1);
      to   = new Date(now.getFullYear(), now.getMonth() + 1, 0);
    } else if (preset === 'last-month') {
      from = new Date(now.getFullYear(), now.getMonth() - 1, 1);
      to   = new Date(now.getFullYear(), now.getMonth(), 0);
    } else if (preset === 'this-fy') {
      /* Fiscal year starts Oct */
      const mo = now.getMonth() + 1;
      const fy = mo >= 10 ? now.getFullYear() + 1 : now.getFullYear();
      from = new Date(fy - 1, 9, 1);   /* Oct 1 */
      to   = new Date(fy, 8, 30);      /* Sep 30 */
    }
    document.getElementById('date-from').value = toISO(from);
    document.getElementById('date-to').value   = toISO(to);
  }
  window.setRangePreset = setRangePreset;

  function resetFilter() {
    const now = new Date();
    document.getElementById('sel-month').value = now.getMonth() + 1;
    document.getElementById('sel-year').value  = now.getFullYear();
    document.getElementById('sel-quarter').value = String(calcCurrentQuarter(now));
    document.getElementById('date-from').value = '';
    document.getElementById('date-to').value   = '';
    switchMode('month');
    fetchAll();
  }
  window.resetFilter = resetFilter;

  function calcCurrentQuarter(d) {
    const m = d.getMonth() + 1;
    if (m >= 10) return 1;
    if (m <= 3)  return 2;
    if (m <= 6)  return 3;
    return 4;
  }

  /* ─── Table search ─── */
  function filterTable() {
    const q = document.getElementById('table-search-input').value.trim().toLowerCase();
    const filtered = q ? allDoctorRows.filter(r => (r.doctor||'').toLowerCase().includes(q)) : allDoctorRows;
    renderDoctorTable(filtered);
  }
  window.filterTable = filterTable;

  /* ─── Metric cards ─── */
  const METRIC_ICONS = ['📋','⏰','⚠️','✅','📝','🏁','⏳','📅','🔍'];
  function renderMetrics(m) {
    if (!m) return;
    const p = pct(m.pct_ontime);
    const badge = document.getElementById('target-badge');
    badge.style.display = 'inline-flex';
    badge.className = 'target-badge ' + (m.reach_target ? 'badge-ok' : 'badge-fail');
    document.getElementById('target-text').textContent = m.reach_target
      ? 'บรรลุเป้าหมาย ≥ 95%'
      : `ยังไม่บรรลุเป้า (${p}%)`;

    document.getElementById('pie-total-badge').textContent = n(m.total) + ' ชาร์ต';

    const cards = [
      { label:'ชาร์ตทั้งหมด',       value:n(m.total),        sub:'ทั้งหมดในช่วงเวลา',    accent:'',        icon:'📋' },
      { label:'ทันเวลา (แพทย์)',     value:n(m.ontime_doc),   sub:`${p}% ของทั้งหมด`,      accent:metCls(p), icon:'⏰', cls:metCls(p) },
      { label:'เกินกำหนด (แพทย์)',  value:n(m.overdue_doc),  sub:'',                       accent:n(m.overdue_doc)>0?'danger':'ok', icon:'⚠️', cls:n(m.overdue_doc)>0?'danger':'' },
      { label:'ทันเวลา (Audit)',      value:n(m.ontime_audit), sub:'',                       accent:'ok',      icon:'✅' },
      { label:'เกินกำหนด (Audit)',   value:n(m.overdue_audit),sub:'',                       accent:n(m.overdue_audit)>0?'warn':'ok', icon:'📝', cls:n(m.overdue_audit)>0?'warn':'' },
      { label:'เสร็จสิ้นกระบวนการ', value:n(m.completed),    sub:`${m.pct_done}%`,         accent:'ok',      icon:'🏁', cls:'ok' },
      { label:'รอดำเนินการ',         value:n(m.pending),      sub:'',                       accent:n(m.pending)>0?'warn':'', icon:'⏳', cls:n(m.pending)>0?'warn':'' },
      { label:'เฉลี่ยวัน (แพทย์)',   value:parseFloat(m.avg_doc_days??0).toFixed(1), sub:'วัน',  accent:'', icon:'📅' },
      { label:'เฉลี่ยวัน (Audit)',    value:parseFloat(m.avg_audit_days??0).toFixed(1), sub:'วัน', accent:'', icon:'🔍' },
    ];

    document.getElementById('metrics-grid').innerHTML = cards.map(c => `
      <div class="metric-card">
        <div class="accent-bar ${c.accent||''}"></div>
        <div class="metric-icon">${c.icon}</div>
        <div class="metric-label">${c.label}</div>
        <div class="metric-value ${c.cls||''}">${c.value}</div>
        ${c.sub ? `<div class="metric-sub">${c.sub}</div>` : ''}
      </div>`).join('');
  }

  /* ─── Pie ─── */
  function renderPie(rows) {
    if (!rows || !rows.length) return;
    if (pieInst) pieInst.destroy();
    document.getElementById('pie-legend').innerHTML = rows.map((r, i) =>
      `<span><span class="leg-dot" style="background:${PIE_COLORS[i%PIE_COLORS.length]}"></span>${r.label} <strong style="color:#e8eef8">(${r.value})</strong></span>`
    ).join('');
    pieInst = new Chart(document.getElementById('pieChart'), {
      type: 'doughnut',
      data: {
        labels:   rows.map(r => r.label),
        datasets: [{
          data:            rows.map(r => r.value),
          backgroundColor: PIE_COLORS.slice(0, rows.length),
          borderWidth: 2,
          borderColor: '#152c44',
          hoverOffset: 8
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '65%',
        plugins: {
          legend: { display: false },
          tooltip: { callbacks: { label: ctx => ` ${ctx.label}: ${ctx.parsed}` } }
        },
        animation: { animateRotate: true, duration: 700 }
      }
    });
  }

  /* ─── Trend ─── */
  function renderTrend(rows) {
    if (!rows || !rows.length) return;
    if (trendInst) trendInst.destroy();
    const labels = rows.map(r => r.label + (r.yr ? String(r.yr).slice(2) : ''));
    trendInst = new Chart(document.getElementById('trendChart'), {
      type: 'line',
      data: {
        labels,
        datasets: [
          { label:'ทั้งหมด',   data:rows.map(r=>r.total),       borderColor:'#60a5fa', backgroundColor:'rgba(96,165,250,0.10)', fill:true, tension:.4, pointRadius:3, borderWidth:2 },
          { label:'เกินกำหนด', data:rows.map(r=>r.overdue_doc), borderColor:'#f87171', backgroundColor:'transparent', tension:.4, pointRadius:3, borderWidth:2, borderDash:[5,3] },
          { label:'เสร็จสิ้น', data:rows.map(r=>r.completed),   borderColor:'#4ade80', backgroundColor:'transparent', tension:.4, pointRadius:3, borderWidth:2 }
        ]
      },
      options: {
        responsive: true, maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
          x: { ticks: { font:{size:10}, maxRotation:45, autoSkip:false } },
          y: { beginAtZero:true, ticks: { font:{size:10} } }
        },
        animation: { duration: 500 }
      }
    });
  }

  /* ─── Avg overdue ─── */
  function renderAvg(rows) {
    if (!rows || !rows.length) return;
    if (avgInst) avgInst.destroy();
    const wrapH = Math.max(200, rows.length * 48 + 80);
    document.getElementById('avg-chart-wrap').style.height = wrapH + 'px';
    avgInst = new Chart(document.getElementById('avgChart'), {
      type: 'bar',
      data: {
        labels: rows.map(r => r.doctor),
        datasets: [
          { label:'แพทย์ (เฉลี่ยวัน)', data:rows.map(r=>r.avg_doc),   backgroundColor:'rgba(96,165,250,0.75)', borderWidth:0, borderRadius:4 },
          { label:'Audit (เฉลี่ยวัน)', data:rows.map(r=>r.avg_audit), backgroundColor:'rgba(251,146,60,0.75)',  borderWidth:0, borderRadius:4 }
        ]
      },
      options: {
        indexAxis: 'y',
        responsive: true, maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
          x: { beginAtZero:true, ticks:{ font:{size:10} } },
          y: { ticks:{ font:{size:11} } }
        },
        animation: { duration: 500 }
      }
    });
  }

  /* ─── Doctor table ─── */
  function renderDoctorTable(rows) {
    const container = document.getElementById('doctor-table-container');
    const countEl   = document.getElementById('table-count');
    if (!rows || !rows.length) {
      container.innerHTML = `<div class="empty-state"><div class="empty-icon">🔍</div><p>ไม่พบข้อมูลที่ตรงกัน</p></div>`;
      countEl.textContent = '0 ท่าน';
      return;
    }
    countEl.textContent = rows.length + ' ท่าน';

    const rowsHtml = rows.map((r, idx) => {
      const total    = parseInt(r.total)          || 0;
      const ontime   = parseInt(r.ontime_doc)     || 0;
      const overdue  = parseInt(r.overdue_doc)    || 0;
      const p        = pct(r.pct_ontime);
      const pDone    = pct(r.pct_done);
      const oa       = parseInt(r.overdue_audit)  || 0;
      const pending  = parseInt(r.pending)        || 0;
      const waitClm  = parseInt(r.wait_claim)     || 0;
      const worst    = parseInt(r.worst_doc_days) || 0;
      const rank     = idx + 1;

      return `<tr data-name="${(r.doctor||'').toLowerCase()}">
        <td class="rank-cell ${rank<=3?'top':''}">${rank<=3?'★':rank}</td>
        <td>
          <div class="dr-name">
            <div class="dr-avatar">${initials(r.doctor)}</div>
            <div class="dr-avatar-wrap">
              <span class="dr-avatar-name">${r.doctor}</span>
              ${r.dept ? `<span class="dr-dept">${r.dept}</span>` : ''}
            </div>
          </div>
        </td>
        <td class="center"><strong>${total}</strong></td>
        <td>
          <div class="bar-inline">
            <div class="bar-track">
              <div class="bar-fill ${barCls(p)}" style="width:${Math.min(p,100)}%"></div>
            </div>
            <span class="pill ${pillCls(p)}">${ontime}/${total} (${p}%)</span>
          </div>
        </td>
        <td class="center">${overdue>0?`<span class="pill pill-danger">${overdue}</span>`:`<span class="num-neutral">—</span>`}</td>
        <td class="center">${parseInt(r.ontime_audit)||0}</td>
        <td class="center">${oa>0?`<span class="pill pill-warn">${oa}</span>`:`<span class="num-neutral">—</span>`}</td>
        <td class="center">
          <span class="pill ${pDone>=90?'pill-ok':pDone>=70?'pill-warn':'pill-danger'}">${parseInt(r.completed)||0} (${pDone}%)</span>
        </td>
        <td class="center">${pending>0?`<span class="pill pill-warn">${pending}</span>`:`<span class="num-neutral">—</span>`}</td>
        <td class="center">${parseInt(r.claimed)||0}</td>
        <td class="center">${waitClm>0?`<span class="pill pill-info">${waitClm}</span>`:`<span class="num-neutral">—</span>`}</td>
        <td class="center">${parseFloat(r.avg_doc_days||0).toFixed(1)}</td>
        <td class="center">${parseFloat(r.avg_audit_days||0).toFixed(1)}</td>
        <td class="center">${worst>0?`<span class="pill pill-danger">${worst}</span>`:`<span class="num-neutral">${worst}</span>`}</td>
      </tr>`;
    }).join('');

    container.innerHTML = `<table>
      <thead>
        <tr>
          <th class="center">#</th>
          <th>แพทย์</th>
          <th class="center">ทั้งหมด</th>
          <th>ทันเวลา (แพทย์)</th>
          <th class="center">เกินกำหนด</th>
          <th class="center">Audit ทัน</th>
          <th class="center">Audit เกิน</th>
          <th class="center">เสร็จสิ้น</th>
          <th class="center">รอดำเนินการ</th>
          <th class="center">ส่งเคลม</th>
          <th class="center">รอเคลม</th>
          <th class="center">เฉลี่ยวัน</th>
          <th class="center">เฉลี่ยวัน (Audit)</th>
          <th class="center">สูงสุด</th>
        </tr>
      </thead>
      <tbody>${rowsHtml}</tbody>
    </table>`;
  }

  /* ─── Init dropdowns ─── */
  const selYear = document.getElementById('sel-year');
  const selFY   = document.getElementById('sel-fy');
  const curYear = new Date().getFullYear();
  for (let y = curYear; y >= curYear - 3; y--) {
    const o = document.createElement('option');
    o.value = y; o.textContent = y;
    selYear.appendChild(o);
  }
  selYear.value = curYear;

  /* Fiscal year dropdown: FY = year of Sep end */
  const now = new Date();
  const curFY = (now.getMonth() + 1 >= 10) ? now.getFullYear() + 1 : now.getFullYear();
  for (let y = curFY; y >= curFY - 4; y--) {
    const o = document.createElement('option');
    o.value = y; o.textContent = `FY${y} (ต.ค.${y-1} – ก.ย.${y})`;
    selFY.appendChild(o);
  }
  selFY.value = curFY;

  document.getElementById('sel-month').value   = now.getMonth() + 1;
  document.getElementById('sel-quarter').value = String(calcCurrentQuarter(now));

  /* Default date range to current month */
  const fromDefault = new Date(now.getFullYear(), now.getMonth(), 1);
  const toDefault   = new Date(now.getFullYear(), now.getMonth() + 1, 0);
  document.getElementById('date-from').value = fromDefault.toISOString().slice(0,10);
  document.getElementById('date-to').value   = toDefault.toISOString().slice(0,10);

  /* Live quarter preview + โหลดข้อมูลใหม่ทันทีเมื่อเปลี่ยนไตรมาส/ปีงบ */
  document.getElementById('sel-quarter').addEventListener('change', () => {
    updateQuarterPreview();
    fetchAll();
  });
  document.getElementById('sel-fy').addEventListener('change', () => {
    updateQuarterPreview();
    fetchAll();
  });

  /* Boot */
  fetchAll();
})();
</script>
</body>
</html>
<?php include 'includes/footer.php'; ?>