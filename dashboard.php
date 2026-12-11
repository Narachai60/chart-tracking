<?php
// dashboard.php - แดชบอร์ดวิเคราะห์ข้อมูลเชิงลึกและรายงานแพทย์ (Light Medical Theme)
require_once 'config/database.php';
require_once 'includes/app_helpers.php';
requireLogin();

$pageTitle = 'แดชบอร์ดภาพรวมและรายงานแพทย์';
$extraHead = '<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>';
$isViewerJs = isViewer() ? 'true' : 'false';

ob_start();
?>

<!-- ── Header Action Bar ── -->
<div class="dash-header">
  <div>
    <h5 class="fw-bold mb-1 text-dark">
      <i class="bi bi-bar-chart-line text-primary me-2"></i>แดชบอร์ดวิเคราะห์การติดตามชาร์ทผู้ป่วยใน
    </h5>
    <small class="text-muted">วิเคราะห์ตัวชี้วัด SLA แพทย์ (≤ 7 วัน), Audit (≤ 5 วัน), คอขวดกระบวนการ, หอผู้ป่วย และชาร์ทค้างวิกฤต</small>
  </div>
  <div class="d-flex align-items-center gap-2 flex-wrap">
    <span id="target-badge" class="dash-target-badge">
      <span class="dot"></span>
      <span id="target-text"></span>
    </span>
    <div class="dropdown no-print">
      <button type="button" class="btn btn-sm btn-outline-success dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
        <i class="bi bi-file-earmark-spreadsheet me-1"></i>Export CSV
      </button>
      <ul class="dropdown-menu dropdown-menu-end shadow-sm">
        <li><button type="button" class="dropdown-item" onclick="exportDashboardCsv('doctor')"><i class="bi bi-person-badge me-2 text-primary"></i>สรุปรายแพทย์ (.csv)</button></li>
        <li><button type="button" class="dropdown-item" onclick="exportDashboardCsv('ward')"><i class="bi bi-hospital me-2 text-info"></i>สรุปรายหอผู้ป่วย (.csv)</button></li>
        <li><button type="button" class="dropdown-item" onclick="exportDashboardCsv('overdue')"><i class="bi bi-exclamation-octagon me-2 text-danger"></i>ชาร์ทค้างวิกฤต Top 20 (.csv)</button></li>
      </ul>
    </div>
    <button type="button" class="btn btn-sm btn-outline-secondary no-print" onclick="window.print()">
      <i class="bi bi-printer me-1"></i>พิมพ์รายงาน
    </button>
  </div>
</div>

<!-- ── Multi-Dimensional Filter Bar ── -->
<div class="dash-filter-bar no-print">
  <!-- Row 1: Time Range Mode -->
  <div class="dash-filter-group">
    <div class="dash-filter-label">ช่วงเวลา</div>
    <div class="dash-mode-tabs">
      <button type="button" class="dash-mode-tab active" data-mode="month" onclick="switchMode('month')">รายเดือน</button>
      <button type="button" class="dash-mode-tab" data-mode="quarter" onclick="switchMode('quarter')">ไตรมาส</button>
      <button type="button" class="dash-mode-tab" data-mode="range" onclick="switchMode('range')">ช่วงวันที่</button>
    </div>
  </div>

  <!-- Month mode -->
  <div class="dash-filter-sub" id="mode-month">
    <div class="dash-filter-group">
      <label class="dash-filter-label" for="sel-month">เดือน</label>
      <select id="sel-month" class="form-select form-select-sm" style="min-width:130px">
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
    <div class="dash-filter-group">
      <label class="dash-filter-label" for="sel-year">ปี พ.ศ.</label>
      <select id="sel-year" class="form-select form-select-sm" style="min-width:110px"></select>
    </div>
  </div>

  <!-- Quarter mode -->
  <div class="dash-filter-sub hidden" id="mode-quarter">
    <div class="dash-filter-group">
      <label class="dash-filter-label" for="sel-fy">ปีงบประมาณ</label>
      <select id="sel-fy" class="form-select form-select-sm" style="min-width:190px"></select>
    </div>
    <div class="dash-filter-group">
      <label class="dash-filter-label" for="sel-quarter">ไตรมาส</label>
      <select id="sel-quarter" class="form-select form-select-sm" style="min-width:155px">
        <option value="0">ทุกไตรมาส</option>
        <option value="1">Q1 — ต.ค. – ธ.ค.</option>
        <option value="2">Q2 — ม.ค. – มี.ค.</option>
        <option value="3">Q3 — เม.ย. – มิ.ย.</option>
        <option value="4">Q4 — ก.ค. – ก.ย.</option>
      </select>
    </div>
    <div class="dash-filter-group">
      <span class="dash-filter-label" style="visibility:hidden">ช่วงเวลา</span>
      <div id="quarter-preview" class="text-muted small py-1 text-nowrap"></div>
    </div>
  </div>

  <!-- Date range mode -->
  <div class="dash-filter-sub hidden" id="mode-range">
    <div class="dash-filter-group">
      <label class="dash-filter-label" for="date-from">วันที่เริ่มต้น</label>
      <input type="date" id="date-from" class="form-control form-control-sm" style="min-width:148px">
    </div>
    <div class="dash-date-sep">—</div>
    <div class="dash-filter-group">
      <label class="dash-filter-label" for="date-to">วันที่สิ้นสุด</label>
      <input type="date" id="date-to" class="form-control form-control-sm" style="min-width:148px">
    </div>
    <div class="dash-filter-group">
      <span class="dash-filter-label" style="visibility:hidden">ทางลัด</span>
      <div class="d-flex gap-1 flex-wrap">
        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="setRangePreset('this-month')">เดือนนี้</button>
        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="setRangePreset('last-month')">เดือนก่อน</button>
        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="setRangePreset('this-fy')">ปีงบฯ นี้</button>
      </div>
    </div>
  </div>

  <div class="dash-filter-divider"></div>

  <!-- Row 2: Analytical Dimension Filters -->
  <div class="dash-filter-group" style="min-width:200px">
    <label class="dash-filter-label" for="sel-doctor">แพทย์ผู้ดูแล</label>
    <select id="sel-doctor" class="form-select form-select-sm">
      <option value="">-- แพทย์ทุกคน --</option>
    </select>
  </div>

  <div class="dash-filter-group" style="min-width:170px">
    <label class="dash-filter-label" for="sel-ward">หอผู้ป่วย / วอร์ด</label>
    <select id="sel-ward" class="form-select form-select-sm">
      <option value="">-- ทุกหอผู้ป่วย --</option>
    </select>
  </div>

  <div class="dash-filter-group" style="min-width:170px">
    <label class="dash-filter-label" for="sel-status">สถานะชาร์ท</label>
    <select id="sel-status" class="form-select form-select-sm">
      <option value="">-- ทุกสถานะ --</option>
    </select>
  </div>

  <!-- Actions -->
  <div class="d-flex gap-2 align-items-end ms-auto">
    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="resetFilter()">
      <i class="bi bi-arrow-counterclockwise me-1"></i>รีเซ็ต
    </button>
    <button type="button" class="btn btn-sm btn-primary" id="btn-apply" onclick="fetchAll()">
      <i class="bi bi-search me-1"></i>แสดงผล
    </button>
  </div>
</div>

<!-- Active filter chips -->
<div id="filter-chips" class="dash-chip-row"></div>

<!-- Error -->
<div id="error-box" class="dash-error-box">
  <i class="bi bi-exclamation-circle-fill fs-5"></i>
  <span id="error-msg"></span>
</div>

<!-- ── KPI Cards with Period-over-Period Delta ── -->
<div id="metrics-grid" class="dash-kpi-grid"></div>

<!-- ── Bottleneck / Cycle Time Pipeline Card ── -->
<div class="dash-pipeline-card">
  <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
    <div>
      <div class="fw-bold text-dark" style="font-size:.96rem;">
        <i class="bi bi-diagram-3 text-primary me-2"></i>วิเคราะห์คอขวดและระยะเวลาแต่ละขั้นตอน (Cycle Time Pipeline)
      </div>
      <small class="text-muted">ค่าเฉลี่ยจำนวนวันในแต่ละช่วงกระบวนการ เพื่อระบุขั้นตอนที่ใช้เวลานานที่สุด</small>
    </div>
    <span id="total-cycle-pill" class="dash-cycle-pill">
      <i class="bi bi-stopwatch"></i> รอบเวลารวมเฉลี่ย (End-to-End): — วัน
    </span>
  </div>
  <div id="pipeline-grid" class="dash-pipeline-grid"></div>
</div>

<!-- ── 2x2 Analytics Charts Grid ── -->
<div class="dash-section-heading">
  <span class="sh-icon"><i class="bi bi-graph-up-arrow"></i></span>
  <h2>กราฟวิเคราะห์เชิงลึก</h2>
</div>

<!-- Row 1: Trend + SLA Combo & Aging Buckets -->
<div class="dash-charts-row">
  <div class="dash-chart-card">
    <div class="dash-chart-header">
      <div>
        <div class="dash-chart-title">แนวโน้มรายเดือน &amp; % ทันเวลา (SLA)</div>
        <div class="dash-chart-subtitle">ปริมาณชาร์ทเปรียบเทียบกับเส้น % ทันเวลา (เป้าหมาย 95%)</div>
      </div>
    </div>
    <div class="dash-legend">
      <span><span class="dash-leg-dot" style="background:rgba(26,82,118,0.8)"></span>ทั้งหมด</span>
      <span><span class="dash-leg-dot" style="background:rgba(22,163,74,0.8)"></span>เสร็จสิ้น</span>
      <span><span class="dash-leg-dot" style="background:rgba(220,38,38,0.8)"></span>เกินกำหนด</span>
      <span><span class="dash-leg-dot" style="background:#0d9488"></span>% ทันเวลา</span>
      <span><span class="dash-leg-dot" style="background:#f59e0b"></span>เป้า 95%</span>
    </div>
    <div id="trend-wrap" style="position:relative;height:240px">
      <canvas id="trendChart"></canvas>
    </div>
    <div id="trend-empty" class="dash-empty-state d-none">
      <i class="bi bi-graph-up"></i>
      <div>ไม่มีข้อมูลแนวโน้มในช่วงเวลาที่เลือก</div>
    </div>
  </div>

  <div class="dash-chart-card">
    <div class="dash-chart-header">
      <div>
        <div class="dash-chart-title">ช่วงอายุชาร์ทค้าง / เกินกำหนด (Aging)</div>
        <div class="dash-chart-subtitle">การกระจายตัวของชาร์ทที่ส่งแพทย์ตามระดับความล่าช้า</div>
      </div>
      <span class="dash-chart-badge" id="aging-total-badge">—</span>
    </div>
    <div id="aging-wrap" style="position:relative;height:265px">
      <canvas id="agingChart"></canvas>
    </div>
    <div id="aging-empty" class="dash-empty-state d-none">
      <i class="bi bi-bar-chart-steps"></i>
      <div>ไม่มีข้อมูลช่วงอายุชาร์ทในช่วงเวลาที่เลือก</div>
    </div>
  </div>
</div>

<!-- Row 2: Status Pie & Avg Overdue per Doctor -->
<div class="dash-charts-row">
  <div class="dash-chart-card">
    <div class="dash-chart-header">
      <div>
        <div class="dash-chart-title">สัดส่วนสถานะชาร์ท</div>
        <div class="dash-chart-subtitle">แยกตามประเภทสถานะพร้อมสัดส่วนร้อยละ</div>
      </div>
      <span class="dash-chart-badge" id="pie-total-badge">—</span>
    </div>
    <div id="pie-legend" class="dash-legend"></div>
    <div id="pie-wrap" style="position:relative;height:220px">
      <canvas id="pieChart"></canvas>
    </div>
    <div id="pie-empty" class="dash-empty-state d-none">
      <i class="bi bi-pie-chart"></i>
      <div>ไม่มีข้อมูลสถานะในช่วงเวลาที่เลือก</div>
    </div>
  </div>

  <div class="dash-chart-card">
    <div class="dash-chart-header">
      <div>
        <div class="dash-chart-title">เปรียบเทียบวันเฉลี่ยรายแพทย์</div>
        <div class="dash-chart-subtitle">แพทย์ส่งชาร์ท (SLA ≤7 วัน) vs ตรวจสอบ Audit (SLA ≤5 วัน)</div>
      </div>
    </div>
    <div class="dash-legend">
      <span><span class="dash-leg-dot" style="background:#2980b9"></span>แพทย์ส่งชาร์ท (≤7 วัน)</span>
      <span><span class="dash-leg-dot" style="background:#d97706"></span>ตรวจสอบ Audit (≤5 วัน)</span>
    </div>
    <div id="avg-chart-wrap" style="position:relative;height:245px">
      <canvas id="avgChart"></canvas>
    </div>
    <div id="avg-empty" class="dash-empty-state d-none">
      <i class="bi bi-bar-chart"></i>
      <div>ไม่มีข้อมูลเฉลี่ยรายแพทย์ในช่วงเวลาที่เลือก</div>
    </div>
  </div>
</div>

<!-- ── Tabbed Analytical Tables Card ── -->
<div class="dash-section-heading">
  <span class="sh-icon"><i class="bi bi-table"></i></span>
  <h2>ตารางวิเคราะห์รายละเอียด</h2>
</div>

<div class="dash-table-card">
  <div class="dash-table-header">
    <div class="dash-table-tabs" role="tablist">
      <button type="button" class="dash-table-tab active" data-tab="doctor" onclick="switchTableTab('doctor')">
        <i class="bi bi-person-badge"></i> รายละเอียดรายแพทย์
        <span id="tab-count-doctor" class="badge bg-light text-secondary border">0</span>
      </button>
      <button type="button" class="dash-table-tab" data-tab="ward" onclick="switchTableTab('ward')">
        <i class="bi bi-hospital"></i> วิเคราะห์รายหอผู้ป่วย
        <span id="tab-count-ward" class="badge bg-light text-secondary border">0</span>
      </button>
      <button type="button" class="dash-table-tab" data-tab="overdue" onclick="switchTableTab('overdue')">
        <i class="bi bi-exclamation-octagon text-danger"></i> ชาร์ทค้างวิกฤต Top 20
        <span id="tab-count-overdue" class="badge bg-danger-subtle text-danger border border-danger-subtle">0</span>
      </button>
    </div>
    <div class="d-flex align-items-center gap-2 no-print">
      <div class="dash-table-search">
        <i class="bi bi-search"></i>
        <input type="text" id="table-search-input" class="form-control form-control-sm" placeholder="ค้นหาในตาราง..." oninput="renderActiveTable()">
      </div>
      <button type="button" class="btn btn-sm btn-outline-success" title="Export ตารางนี้เป็น CSV" onclick="exportDashboardCsv()">
        <i class="bi bi-download"></i>
      </button>
    </div>
  </div>
  <div class="dash-table-scroll">
    <div id="analytics-table-container">
      <div class="p-4 text-center text-muted">กำลังโหลด...</div>
    </div>
  </div>
</div>

<?php
$content = ob_get_clean();

$extraScripts = <<<JS
<script>
const IS_VIEWER = {$isViewerJs};
JS . <<<'JS'
(function () {
  'use strict';

  const esc = window.escapeHtml || (s => String(s ?? ''));

  const PIE_COLORS   = ['#1a5276', '#16a34a', '#d97706', '#7c3aed', '#dc2626', '#0d9488', '#0284c7', '#db2777'];
  const AGING_COLORS = ['#16a34a', '#f59e0b', '#f97316', '#dc2626', '#7f1d1d'];

  Chart.defaults.color = '#475569';
  Chart.defaults.borderColor = 'rgba(15, 23, 42, 0.08)';
  Chart.defaults.font.family = "'Sarabun', sans-serif";

  // Custom inline plugin to draw SLA vertical reference lines on Horizontal Avg Bar Chart
  const slaRefLinesPlugin = {
    id: 'slaRefLines',
    afterDatasetsDraw(chart) {
      if (chart.canvas.id !== 'avgChart') return;
      const { ctx, chartArea: { top, bottom }, scales: { x } } = chart;
      if (!x) return;
      const drawLine = (val, color, label) => {
        if (val > x.max) return;
        const px = x.getPixelForValue(val);
        ctx.save();
        ctx.strokeStyle = color;
        ctx.lineWidth = 1.5;
        ctx.setLineDash([4, 4]);
        ctx.beginPath();
        ctx.moveTo(px, top);
        ctx.lineTo(px, bottom);
        ctx.stroke();
        ctx.fillStyle = color;
        ctx.font = '600 10px Sarabun, sans-serif';
        ctx.fillText(label, px + 3, top + 11);
        ctx.restore();
      };
      drawLine(5, '#d97706', 'Audit 5d');
      drawLine(7, '#dc2626', 'แพทย์ 7d');
    }
  };

  let pieInst = null, trendInst = null, agingInst = null, avgInst = null;
  let currentMode = 'month';
  let activeTableTab = 'doctor';
  let filtersInitialized = false;

  let stateData = {
    doctor: [],
    ward: [],
    overdue: []
  };

  let sortStates = {
    doctor:  { key: 'pct_ontime',   dir: 'desc' },
    ward:    { key: 'total',        dir: 'desc' },
    overdue: { key: 'overdue_days', dir: 'desc' }
  };

  /* ─── Helpers ─── */
  const n       = (v, d = 0) => { const f = parseFloat(v ?? 0); return isNaN(f) ? 0 : d ? f.toFixed(d) : Math.round(f); };
  const pct     = v => parseFloat(v ?? 0);
  const pillCls = p => p >= 95 ? 'pill-ok' : p >= 80 ? 'pill-warn' : 'pill-danger';
  const barCls  = p => p >= 95 ? 'bar-fill-ok' : p >= 80 ? 'bar-fill-warn' : 'bar-fill-danger';
  const metCls  = p => p >= 95 ? 'ok' : p >= 80 ? 'warn' : 'danger';
  const toBE    = y => { const yr = parseInt(y, 10); return yr < 2400 ? yr + 543 : yr; };
  const toLocalISO = d => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
  const initials = name => {
    const clean = (name || '?').replace(/^(นพ\.|พญ\.|ทพ\.|ทพญ\.|ดร\.)\s*/i, '').trim();
    return clean.split(/\s+/).map(w => w.charAt(0)).join('').slice(0, 2).toUpperCase() || '?';
  };

  const STATUS_PILL_MAP = {
    'รอดำเนินการ':        'status-pill status-pending',
    'ส่งแพทย์แล้ว':       'status-pill status-sent-doc',
    'รับชาร์ทคืน':        'status-pill status-returned-doc',
    'ส่ง Audit แล้ว':     'status-pill status-sent-audit',
    'รอส่งเคลม':          'status-pill status-wait-claim',
    'ส่งเคลมแล้ว':        'status-pill status-claimed',
    'เสร็จสิ้นกระบวนการ': 'status-pill status-done'
  };

  const MONTH_TH   = ['', 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
  const MONTH_FULL = ['', 'มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน', 'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'];

  const QUARTERS = {
    1: { months: [10, 11, 12], label: 'Q1 (ต.ค. – ธ.ค.)' },
    2: { months: [1, 2, 3],    label: 'Q2 (ม.ค. – มี.ค.)' },
    3: { months: [4, 5, 6],    label: 'Q3 (เม.ย. – มิ.ย.)' },
    4: { months: [7, 8, 9],    label: 'Q4 (ก.ค. – ก.ย.)' },
  };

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
      const fy = parseInt(document.getElementById('sel-fy').value, 10);
      const q  = parseInt(document.getElementById('sel-quarter').value, 10);
      if (q === 0) {
        params.set('date_from', `${fy - 1}-10-01`);
        params.set('date_to',   `${fy}-09-30`);
      } else {
        const { months } = QUARTERS[q];
        const calYear = (q === 1) ? fy - 1 : fy;
        const lastDay = new Date(calYear, months[2], 0).getDate();
        params.set('date_from', `${calYear}-${String(months[0]).padStart(2, '0')}-01`);
        params.set('date_to',   `${calYear}-${String(months[2]).padStart(2, '0')}-${lastDay}`);
      }
    } else if (currentMode === 'range') {
      const f = document.getElementById('date-from').value;
      const t = document.getElementById('date-to').value;
      if (f) params.set('date_from', f);
      if (t) params.set('date_to',   t);
    }

    const docId  = document.getElementById('sel-doctor').value;
    const ward   = document.getElementById('sel-ward').value;
    const status = document.getElementById('sel-status').value;
    if (docId)  params.set('doctor_id', docId);
    if (ward)   params.set('ward', ward);
    if (status) params.set('status', status);

    return `${API_BASE}?${params.toString()}`;
  }

  /* ─── Populate Dimension Filters Once ─── */
  function populateFilterOptions(opts) {
    if (!opts || filtersInitialized) return;
    filtersInitialized = true;

    const selDoc = document.getElementById('sel-doctor');
    const curDoc = selDoc.value;
    (opts.doctors || []).forEach(d => {
      const o = document.createElement('option');
      o.value = String(d.id);
      o.textContent = d.name;
      selDoc.appendChild(o);
    });
    if (curDoc) selDoc.value = curDoc;

    const selWard = document.getElementById('sel-ward');
    const curWard = selWard.value;
    (opts.wards || []).forEach(w => {
      const o = document.createElement('option');
      o.value = w;
      o.textContent = w;
      selWard.appendChild(o);
    });
    if (curWard) selWard.value = curWard;

    const selStatus = document.getElementById('sel-status');
    const curStatus = selStatus.value;
    (opts.statuses || []).forEach(s => {
      const o = document.createElement('option');
      o.value = s;
      o.textContent = s;
      selStatus.appendChild(o);
    });
    if (curStatus) selStatus.value = curStatus;
  }

  /* ─── Skeleton Loading ─── */
  function showLoading() {
    document.getElementById('metrics-grid').innerHTML = Array(8).fill(
      '<div class="skeleton skeleton-kpi"></div>'
    ).join('');
    document.getElementById('pipeline-grid').innerHTML = Array(4).fill(
      '<div class="skeleton" style="height:92px;border-radius:10px"></div>'
    ).join('');
    document.getElementById('analytics-table-container').innerHTML = `
      <div class="p-3 d-flex flex-column gap-2">
        <div class="skeleton" style="height:34px;width:100%"></div>
        <div class="skeleton" style="height:34px;width:100%"></div>
        <div class="skeleton" style="height:34px;width:100%"></div>
        <div class="skeleton" style="height:34px;width:85%"></div>
      </div>`;
  }

  /* ─── Fetch All ─── */
  async function fetchAll() {
    showLoading();
    renderFilterChips();
    try {
      const res = await fetch(buildApiUrl(), {
        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
      });
      if (res.status === 401) {
        window.location.href = 'login.php';
        return;
      }
      if (!res.ok) throw new Error('HTTP ' + res.status);
      const json = await res.json();
      if (!json.success) throw new Error(json.message || 'API error');

      document.getElementById('error-box').style.display = 'none';
      populateFilterOptions(json.filter_options);
      renderFilterChips();

      renderMetrics(json.metrics);
      renderBottleneck(json.bottleneck);
      renderTrend(json.monthly_trend || []);
      renderAging(json.aging_buckets || []);
      renderPie(json.status_pie || []);
      renderAvg(json.avg_overdue || []);

      stateData.doctor  = json.doctor_table || [];
      stateData.ward    = json.ward_table   || [];
      stateData.overdue = json.top_overdue  || [];

      document.getElementById('tab-count-doctor').textContent  = stateData.doctor.length;
      document.getElementById('tab-count-ward').textContent    = stateData.ward.length;
      document.getElementById('tab-count-overdue').textContent = stateData.overdue.length;

      renderActiveTable();
    } catch (e) {
      const eb = document.getElementById('error-box');
      document.getElementById('error-msg').textContent = 'ไม่สามารถโหลดข้อมูลได้: ' + e.message;
      eb.style.display = 'flex';
      document.getElementById('metrics-grid').innerHTML = '';
      document.getElementById('pipeline-grid').innerHTML = '';
      document.getElementById('analytics-table-container').innerHTML =
        '<div class="dash-empty-state"><i class="bi bi-wifi-off"></i><div>เกิดข้อผิดพลาดในการดึงข้อมูล</div></div>';
    }
  }
  window.fetchAll = fetchAll;

  /* ─── Active Filter Chips (พ.ศ. + Dimensions) ─── */
  function renderFilterChips() {
    const el = document.getElementById('filter-chips');
    const chips = [];

    if (currentMode === 'month') {
      const m = parseInt(document.getElementById('sel-month').value, 10);
      const y = toBE(document.getElementById('sel-year').value);
      chips.push({ label: 'ช่วงเวลา', value: `${m === 0 ? 'ทุกเดือน' : MONTH_FULL[m]} พ.ศ. ${y}` });
    } else if (currentMode === 'quarter') {
      const fy = toBE(document.getElementById('sel-fy').value);
      const q  = parseInt(document.getElementById('sel-quarter').value, 10);
      chips.push({ label: 'ปีงบประมาณ', value: `พ.ศ. ${fy}` });
      chips.push({ label: 'ไตรมาส', value: q === 0 ? 'ทุกไตรมาส' : QUARTERS[q].label });
    } else if (currentMode === 'range') {
      const f = document.getElementById('date-from').value;
      const t = document.getElementById('date-to').value;
      const fmtBE = v => (window.ThaiDatePicker ? window.ThaiDatePicker.formatBE(v) : v);
      if (f || t) chips.push({ label: 'ช่วงวันที่', value: `${f ? fmtBE(f) : '?'} ถึง ${t ? fmtBE(t) : '?'}` });
    }

    const selDoc = document.getElementById('sel-doctor');
    if (selDoc.value) chips.push({ label: 'แพทย์', value: selDoc.options[selDoc.selectedIndex]?.text || selDoc.value });

    const selWard = document.getElementById('sel-ward');
    if (selWard.value) chips.push({ label: 'หอผู้ป่วย', value: selWard.value });

    const selStatus = document.getElementById('sel-status');
    if (selStatus.value) chips.push({ label: 'สถานะ', value: selStatus.value });

    el.innerHTML = chips.map(c =>
      `<span class="dash-chip"><span class="chip-label">${esc(c.label)}:</span> ${esc(c.value)}</span>`
    ).join('');
  }

  /* ─── Mode Switch & Presets ─── */
  function switchMode(mode) {
    currentMode = mode;
    document.querySelectorAll('.dash-mode-tab').forEach(t => {
      t.classList.toggle('active', t.dataset.mode === mode);
    });
    document.getElementById('mode-month').classList.toggle('hidden',   mode !== 'month');
    document.getElementById('mode-quarter').classList.toggle('hidden', mode !== 'quarter');
    document.getElementById('mode-range').classList.toggle('hidden',   mode !== 'range');
    if (mode === 'quarter') updateQuarterPreview();
  }
  window.switchMode = switchMode;

  function updateQuarterPreview() {
    const q  = parseInt(document.getElementById('sel-quarter').value, 10);
    const fy = parseInt(document.getElementById('sel-fy').value, 10);
    const el = document.getElementById('quarter-preview');
    if (q === 0) {
      el.textContent = `ต.ค. ${toBE(fy - 1)} – ก.ย. ${toBE(fy)}`;
    } else {
      const { months } = QUARTERS[q];
      const calYear = q === 1 ? fy - 1 : fy;
      el.textContent = `${MONTH_TH[months[0]]} – ${MONTH_TH[months[2]]} ${toBE(calYear)}`;
    }
  }

  function setRangePreset(preset) {
    const now = new Date();
    let from, to;
    if (preset === 'this-month') {
      from = new Date(now.getFullYear(), now.getMonth(), 1);
      to   = new Date(now.getFullYear(), now.getMonth() + 1, 0);
    } else if (preset === 'last-month') {
      from = new Date(now.getFullYear(), now.getMonth() - 1, 1);
      to   = new Date(now.getFullYear(), now.getMonth(), 0);
    } else if (preset === 'this-fy') {
      const mo = now.getMonth() + 1;
      const fy = mo >= 10 ? now.getFullYear() + 1 : now.getFullYear();
      from = new Date(fy - 1, 9, 1);
      to   = new Date(fy, 8, 30);
    }
    document.getElementById('date-from').value = toLocalISO(from);
    document.getElementById('date-to').value   = toLocalISO(to);
  }
  window.setRangePreset = setRangePreset;

  function calcCurrentQuarter(d) {
    const m = d.getMonth() + 1;
    if (m >= 10) return 1;
    if (m <= 3)  return 2;
    if (m <= 6)  return 3;
    return 4;
  }

  function resetFilter() {
    const now = new Date();
    document.getElementById('sel-month').value   = now.getMonth() + 1;
    document.getElementById('sel-year').value    = now.getFullYear();
    document.getElementById('sel-quarter').value = String(calcCurrentQuarter(now));
    document.getElementById('date-from').value   = '';
    document.getElementById('date-to').value     = '';
    document.getElementById('sel-doctor').value  = '';
    document.getElementById('sel-ward').value    = '';
    document.getElementById('sel-status').value  = '';
    document.getElementById('table-search-input').value = '';
    switchMode('month');
    fetchAll();
  }
  window.resetFilter = resetFilter;

  function filterByDoctorId(doctorId) {
    if (!doctorId) return;
    const sel = document.getElementById('sel-doctor');
    sel.value = String(doctorId);
    fetchAll();
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }
  window.filterByDoctorId = filterByDoctorId;

  /* ─── KPI Cards with Smart Period-over-Period Delta ─── */
  function buildDeltaBadge(curVal, prevVal, unit, polarity) {
    if (prevVal === null || prevVal === undefined) return '';
    const diff = parseFloat((curVal - prevVal).toFixed(1));
    if (diff === 0) {
      return '<div class="dash-kpi-delta delta-neutral"><i class="bi bi-dash"></i> เท่าช่วงก่อน</div>';
    }
    const sign = diff > 0 ? '+' : '';
    const icon = diff > 0 ? 'bi-arrow-up-short' : 'bi-arrow-down-short';
    let cls = 'delta-neutral';
    if (polarity === 'higher') cls = diff > 0 ? 'delta-up-good' : 'delta-down-bad';
    if (polarity === 'lower')  cls = diff < 0 ? 'delta-up-good' : 'delta-down-bad';
    return `<div class="dash-kpi-delta ${cls}"><i class="bi ${icon}"></i> ${sign}${diff}${unit} vs ช่วงก่อน</div>`;
  }

  function renderMetrics(m) {
    if (!m) return;
    const p      = pct(m.pct_ontime);
    const pAudit = pct(m.pct_audit_ontime);
    const pDone  = pct(m.pct_done);
    const prev   = m.prev_period || null;

    const badge = document.getElementById('target-badge');
    badge.style.display = 'inline-flex';
    badge.className = 'dash-target-badge ' + (m.reach_target ? 'badge-ok' : 'badge-fail');
    document.getElementById('target-text').textContent = m.reach_target
      ? `บรรลุเป้าหมาย ≥ 95% (${p}%)`
      : `ยังไม่บรรลุเป้า (${p}% / 95%)`;

    document.getElementById('pie-total-badge').textContent = n(m.total).toLocaleString('th-TH') + ' ชาร์ต';

    const cards = [
      {
        label: 'ชาร์ททั้งหมด', value: n(m.total).toLocaleString('th-TH'),
        sub: 'ทั้งหมดในช่วงเวลา', accent: '', icon: 'bi-journal-medical',
        delta: prev ? buildDeltaBadge(n(m.total), n(prev.total), '', 'neutral') : ''
      },
      {
        label: 'ทันเวลา (แพทย์ ≤7 วัน)', value: `${p}%`,
        sub: `${n(m.ontime_doc).toLocaleString('th-TH')} ชาร์ต`, accent: metCls(p), icon: 'bi-clock-history', cls: metCls(p),
        delta: prev ? buildDeltaBadge(p, pct(prev.pct_ontime), '%', 'higher') : ''
      },
      {
        label: 'เกินกำหนด (แพทย์)', value: n(m.overdue_doc).toLocaleString('th-TH'),
        sub: 'เกิน SLA 7 วัน', accent: n(m.overdue_doc) > 0 ? 'danger' : 'ok', icon: 'bi-exclamation-triangle', cls: n(m.overdue_doc) > 0 ? 'danger' : '',
        delta: prev ? buildDeltaBadge(n(m.overdue_doc), n(prev.overdue_doc), '', 'lower') : ''
      },
      {
        label: 'ทันเวลา Audit (≤5 วัน)', value: `${pAudit}%`,
        sub: `ทัน ${n(m.ontime_audit)} / เกิน ${n(m.overdue_audit)}`, accent: metCls(pAudit), icon: 'bi-check2-circle', cls: metCls(pAudit),
        delta: ''
      },
      {
        label: 'เสร็จสิ้นกระบวนการ', value: `${pDone}%`,
        sub: `${n(m.completed).toLocaleString('th-TH')} ชาร์ต`, accent: 'ok', icon: 'bi-patch-check', cls: 'ok',
        delta: prev ? buildDeltaBadge(pDone, pct(prev.pct_done), '%', 'higher') : ''
      },
      {
        label: 'รอดำเนินการ', value: n(m.pending).toLocaleString('th-TH'),
        sub: 'อยู่ระหว่างติดตาม', accent: n(m.pending) > 0 ? 'warn' : '', icon: 'bi-hourglass-split', cls: n(m.pending) > 0 ? 'warn' : '',
        delta: ''
      },
      {
        label: 'เฉลี่ยวันแพทย์', value: parseFloat(m.avg_doc_days ?? 0).toFixed(1),
        sub: 'วัน (เกณฑ์ ≤ 7 วัน)', accent: 'accent', icon: 'bi-calendar2-week',
        delta: ''
      },
      {
        label: 'เฉลี่ยวัน Audit', value: parseFloat(m.avg_audit_days ?? 0).toFixed(1),
        sub: 'วัน (เกณฑ์ ≤ 5 วัน)', accent: 'purple', icon: 'bi-search',
        delta: ''
      }
    ];

    document.getElementById('metrics-grid').innerHTML = cards.map(c => `
      <div class="dash-kpi-card">
        <div class="accent-bar ${c.accent}"></div>
        <div class="dash-kpi-top">
          <div class="dash-kpi-label">${esc(c.label)}</div>
          <div class="dash-kpi-icon ${c.accent}"><i class="bi ${c.icon}"></i></div>
        </div>
        <div class="dash-kpi-value ${c.cls || ''}">${esc(c.value)}</div>
        <div class="dash-kpi-sub">${esc(c.sub)}</div>
        ${c.delta}
      </div>`).join('');
  }

  /* ─── Bottleneck / Cycle Time Pipeline ─── */
  function renderBottleneck(b) {
    const pill = document.getElementById('total-cycle-pill');
    const grid = document.getElementById('pipeline-grid');
    if (!b) {
      pill.innerHTML = '<i class="bi bi-stopwatch"></i> รอบเวลารวมเฉลี่ย (End-to-End): — วัน';
      grid.innerHTML = '';
      return;
    }

    const totalCycle = parseFloat(b.avg_total_cycle ?? 0).toFixed(1);
    pill.innerHTML = `<i class="bi bi-stopwatch"></i> รอบเวลารวมเฉลี่ย (End-to-End): <strong>${totalCycle}</strong> วัน`;

    const stages = [
      { num: 1, title: 'จำหน่าย → รับชาร์ท',     val: parseFloat(b.avg_dch_to_recv ?? 0),      sla: 'หอผู้ป่วยส่งเวชระเบียน' },
      { num: 2, title: 'รับชาร์ท → ส่งแพทย์',    val: parseFloat(b.avg_recv_to_doc ?? 0),      sla: 'เวชระเบียนจัดส่งแพทย์' },
      { num: 3, title: 'แพทย์สรุป (SLA ≤ 7 วัน)', val: parseFloat(b.avg_doc_turnaround ?? 0),   sla: 'แพทย์เจ้าของไข้สรุปชาร์ท' },
      { num: 4, title: 'Audit ตรวจ (SLA ≤ 5 วัน)',val: parseFloat(b.avg_audit_turnaround ?? 0), sla: 'แพทย์ Audit ตรวจสอบ' },
    ];

    const maxVal = Math.max(...stages.map(s => s.val));

    grid.innerHTML = stages.map(s => {
      const isBottleneck = maxVal > 0 && s.val === maxVal;
      return `
        <div class="dash-stage-box ${isBottleneck ? 'is-bottleneck' : ''}">
          <div class="d-flex align-items-center justify-content-between">
            <span class="dash-stage-num">${s.num}</span>
            ${isBottleneck ? '<span class="bottleneck-badge"><i class="bi bi-exclamation-triangle-fill"></i> คอขวดหลัก</span>' : ''}
          </div>
          <div class="dash-stage-title">${esc(s.title)}</div>
          <div class="dash-stage-value">${s.val.toFixed(1)} <span style="font-size:.82rem;font-weight:500">วัน</span></div>
          <div class="dash-stage-sla">${esc(s.sla)}</div>
        </div>`;
    }).join('');
  }

  /* ─── Chart 1: Monthly Trend & % SLA Combo ─── */
  function renderTrend(rows) {
    if (trendInst) { trendInst.destroy(); trendInst = null; }
    const wrap  = document.getElementById('trend-wrap');
    const empty = document.getElementById('trend-empty');

    if (!rows || !rows.length) {
      wrap.classList.add('d-none');
      empty.classList.remove('d-none');
      return;
    }
    wrap.classList.remove('d-none');
    empty.classList.add('d-none');

    const labels = rows.map(r => {
      const yrBE = r.yr ? String(toBE(r.yr)).slice(-2) : '';
      return `${r.label}${yrBE ? ' ' + yrBE : ''}`;
    });

    trendInst = new Chart(document.getElementById('trendChart'), {
      data: {
        labels,
        datasets: [
          { type: 'bar',  label: 'ทั้งหมด',    data: rows.map(r => r.total),          backgroundColor: 'rgba(26, 82, 118, 0.78)', borderRadius: 4, yAxisID: 'y',  order: 3 },
          { type: 'bar',  label: 'เสร็จสิ้น',  data: rows.map(r => r.completed),      backgroundColor: 'rgba(22, 163, 74, 0.78)', borderRadius: 4, yAxisID: 'y',  order: 3 },
          { type: 'bar',  label: 'เกินกำหนด',  data: rows.map(r => r.overdue_doc),    backgroundColor: 'rgba(220, 38, 38, 0.80)', borderRadius: 4, yAxisID: 'y',  order: 3 },
          { type: 'line', label: '% ทันเวลา',  data: rows.map(r => pct(r.pct_ontime)),borderColor: '#0d9488', backgroundColor: '#0d9488', borderWidth: 2.5, pointRadius: 3.5, tension: 0.3, yAxisID: 'y1', order: 1 },
          { type: 'line', label: 'เป้าหมาย 95%', data: rows.map(() => 95),            borderColor: '#f59e0b', borderWidth: 1.5, borderDash: [6, 4], pointRadius: 0, fill: false, yAxisID: 'y1', order: 2 }
        ]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: {
          legend: { display: false },
          tooltip: {
            callbacks: {
              label: ctx => ctx.dataset.yAxisID === 'y1'
                ? ` ${ctx.dataset.label}: ${ctx.parsed.y}%`
                : ` ${ctx.dataset.label}: ${ctx.parsed.y} ชาร์ต`
            }
          }
        },
        scales: {
          x:  { grid: { display: false }, ticks: { font: { size: 11 } } },
          y:  { beginAtZero: true, position: 'left',  title: { display: true, text: 'จำนวนชาร์ท', font: { size: 11 } } },
          y1: { beginAtZero: true, max: 100, position: 'right', grid: { drawOnChartArea: false }, ticks: { callback: v => v + '%' } }
        },
        animation: { duration: 450 }
      }
    });
  }

  /* ─── Chart 2: Aging Buckets ─── */
  function renderAging(rows) {
    if (agingInst) { agingInst.destroy(); agingInst = null; }
    const wrap  = document.getElementById('aging-wrap');
    const empty = document.getElementById('aging-empty');
    const badge = document.getElementById('aging-total-badge');

    const total = (rows || []).reduce((acc, r) => acc + (parseInt(r.count, 10) || 0), 0);
    badge.textContent = total.toLocaleString('th-TH') + ' ชาร์ต';

    if (!rows || !rows.length || total === 0) {
      wrap.classList.add('d-none');
      empty.classList.remove('d-none');
      return;
    }
    wrap.classList.remove('d-none');
    empty.classList.add('d-none');

    agingInst = new Chart(document.getElementById('agingChart'), {
      type: 'bar',
      data: {
        labels: rows.map(r => r.label),
        datasets: [{
          label: 'จำนวนชาร์ท',
          data: rows.map(r => parseInt(r.count, 10) || 0),
          backgroundColor: rows.map((_, i) => AGING_COLORS[i % AGING_COLORS.length]),
          borderRadius: 6,
          maxBarThickness: 46
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { display: false },
          tooltip: {
            callbacks: {
              label: ctx => {
                const v = ctx.parsed.y;
                const p = total > 0 ? ((v / total) * 100).toFixed(1) : '0.0';
                return ` ${v.toLocaleString('th-TH')} ชาร์ต (${p}%)`;
              }
            }
          }
        },
        scales: {
          x: { grid: { display: false }, ticks: { font: { size: 11 } } },
          y: { beginAtZero: true, ticks: { precision: 0, font: { size: 11 } } }
        },
        animation: { duration: 450 }
      }
    });
  }

  /* ─── Chart 3: Status Pie ─── */
  function renderPie(rows) {
    if (pieInst) { pieInst.destroy(); pieInst = null; }
    const wrap  = document.getElementById('pie-wrap');
    const empty = document.getElementById('pie-empty');
    const leg   = document.getElementById('pie-legend');

    const total = (rows || []).reduce((acc, r) => acc + (parseInt(r.value, 10) || 0), 0);
    if (!rows || !rows.length || total === 0) {
      leg.innerHTML = '';
      wrap.classList.add('d-none');
      empty.classList.remove('d-none');
      return;
    }
    wrap.classList.remove('d-none');
    empty.classList.add('d-none');

    leg.innerHTML = rows.map((r, i) => {
      const val = n(r.value);
      const p   = total > 0 ? ((val / total) * 100).toFixed(1) : '0.0';
      return `<span><span class="dash-leg-dot" style="background:${PIE_COLORS[i % PIE_COLORS.length]}"></span>${esc(r.label)} <strong class="ms-1">${val}</strong> <span class="text-muted ms-1">(${p}%)</span></span>`;
    }).join('');

    pieInst = new Chart(document.getElementById('pieChart'), {
      type: 'doughnut',
      data: {
        labels: rows.map(r => r.label),
        datasets: [{
          data: rows.map(r => r.value),
          backgroundColor: PIE_COLORS.slice(0, rows.length),
          borderWidth: 2,
          borderColor: '#ffffff',
          hoverOffset: 6
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '64%',
        plugins: {
          legend: { display: false },
          tooltip: {
            callbacks: {
              label: ctx => {
                const p = total > 0 ? ((ctx.parsed / total) * 100).toFixed(1) : '0.0';
                return ` ${ctx.label}: ${ctx.parsed} ชาร์ต (${p}%)`;
              }
            }
          }
        },
        animation: { animateRotate: true, duration: 500 }
      }
    });
  }

  /* ─── Chart 4: Avg Overdue per Doctor ─── */
  function renderAvg(rows) {
    if (avgInst) { avgInst.destroy(); avgInst = null; }
    const wrap  = document.getElementById('avg-chart-wrap');
    const empty = document.getElementById('avg-empty');

    if (!rows || !rows.length) {
      wrap.classList.add('d-none');
      empty.classList.remove('d-none');
      return;
    }
    wrap.classList.remove('d-none');
    empty.classList.add('d-none');

    const topRows = rows.slice(0, 12);
    wrap.style.height = Math.max(245, topRows.length * 36 + 50) + 'px';

    avgInst = new Chart(document.getElementById('avgChart'), {
      type: 'bar',
      data: {
        labels: topRows.map(r => r.doctor),
        datasets: [
          { label: 'แพทย์ (เฉลี่ยวัน)', data: topRows.map(r => r.avg_doc),   backgroundColor: 'rgba(41, 128, 185, 0.85)', borderRadius: 4, barPercentage: 0.75 },
          { label: 'Audit (เฉลี่ยวัน)', data: topRows.map(r => r.avg_audit), backgroundColor: 'rgba(217, 119, 6, 0.82)',  borderRadius: 4, barPercentage: 0.75 }
        ]
      },
      options: {
        indexAxis: 'y',
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
          x: { beginAtZero: true, ticks: { font: { size: 11 } }, title: { display: true, text: 'วันเฉลี่ย', font: { size: 11 } } },
          y: { ticks: { font: { size: 11.5 } }, grid: { display: false } }
        },
        animation: { duration: 450 }
      },
      plugins: [slaRefLinesPlugin]
    });
  }

  /* ─── Tabbed Analytical Tables ─── */
  function switchTableTab(tab) {
    activeTableTab = tab;
    document.querySelectorAll('.dash-table-tab').forEach(b => {
      b.classList.toggle('active', b.dataset.tab === tab);
    });
    document.getElementById('table-search-input').value = '';
    renderActiveTable();
  }
  window.switchTableTab = switchTableTab;

  function sortData(rows, key, dir, type) {
    if (!key) return rows;
    const mul = dir === 'asc' ? 1 : -1;
    return [...rows].sort((a, b) => {
      if (type === 'str') {
        return String(a[key] || '').localeCompare(String(b[key] || ''), 'th') * mul;
      }
      return ((parseFloat(a[key]) || 0) - (parseFloat(b[key]) || 0)) * mul;
    });
  }

  function toggleTabSort(tab, key, defaultDir) {
    const st = sortStates[tab];
    if (st.key === key) {
      st.dir = st.dir === 'desc' ? 'asc' : 'desc';
    } else {
      st.key = key;
      st.dir = defaultDir || 'desc';
    }
    renderActiveTable();
  }
  window.toggleTabSort = toggleTabSort;

  function renderTableHeader(tab, cols) {
    const st = sortStates[tab];
    return cols.map(c => {
      const align = c.align === 'center' ? 'text-center' : '';
      if (!c.key) return `<th class="${align}">${esc(c.label)}</th>`;
      const isSorted = st.key === c.key;
      const iconCls  = isSorted ? (st.dir === 'asc' ? 'bi-caret-up-fill' : 'bi-caret-down-fill') : 'bi-arrow-down-up';
      const defDir   = c.type === 'str' ? 'asc' : 'desc';
      return `<th class="sort-th ${align} ${isSorted ? 'sorted' : ''}" onclick="toggleTabSort('${tab}','${c.key}','${defDir}')">
        ${esc(c.label)} <i class="bi ${iconCls} sort-icon"></i>
      </th>`;
    }).join('');
  }

  function renderActiveTable() {
    const q = (document.getElementById('table-search-input').value || '').trim().toLowerCase();
    const container = document.getElementById('analytics-table-container');

    if (activeTableTab === 'doctor') {
      const cols = [
        { key: null,               label: '#',                align: 'center' },
        { key: 'doctor',           label: 'แพทย์',            align: 'left',   type: 'str' },
        { key: 'total',            label: 'ทั้งหมด',          align: 'center', type: 'num' },
        { key: 'waiting_doc',      label: 'รอแพทย์คืน',       align: 'center', type: 'num' },
        { key: 'ontime_doc',       label: 'ทันเวลาแพทย์',     align: 'center', type: 'num' },
        { key: 'overdue_doc',      label: 'เกินกำหนดแพทย์',   align: 'center', type: 'num' },
        { key: 'pct_ontime',       label: '% ทันเวลาแพทย์',   align: 'left',   type: 'num' },
        { key: 'avg_doc_days',     label: 'เฉลี่ย (วัน)',     align: 'center', type: 'num' },
        { key: 'worst_doc_days',   label: 'สูงสุด (วัน)',     align: 'center', type: 'num' },
        { key: 'overdue_audit',    label: 'Audit เกินกำหนด',  align: 'center', type: 'num' },
        { key: 'pct_audit_ontime', label: '% ทันเวลา Audit',  align: 'center', type: 'num' },
        { key: 'pct_done',         label: '% เสร็จสิ้น',      align: 'center', type: 'num' }
      ];
      let rows = q ? stateData.doctor.filter(r => (r.doctor || '').toLowerCase().includes(q)) : stateData.doctor;
      const col = cols.find(c => c.key === sortStates.doctor.key);
      rows = sortData(rows, sortStates.doctor.key, sortStates.doctor.dir, col?.type || 'num');

      if (!rows.length) {
        container.innerHTML = '<div class="dash-empty-state"><i class="bi bi-person-x"></i><div>ไม่พบข้อมูลรายแพทย์ที่ตรงกัน</div></div>';
        return;
      }

      const tbody = rows.map((r, idx) => {
        const total     = parseInt(r.total, 10) || 0;
        const waiting   = parseInt(r.waiting_doc, 10) || 0;
        const ontime    = parseInt(r.ontime_doc, 10) || 0;
        const overdue   = parseInt(r.overdue_doc, 10) || 0;
        const p         = pct(r.pct_ontime);
        const oa        = parseInt(r.overdue_audit, 10) || 0;
        const pAudit    = pct(r.pct_audit_ontime);
        const pDone     = pct(r.pct_done);
        const worst     = parseInt(r.worst_doc_days, 10) || 0;
        const docId     = parseInt(r.doctor_id, 10) || 0;
        const rank      = idx + 1;

        return `<tr>
          <td class="rank-cell ${rank <= 3 ? 'top' : ''}">${rank <= 3 ? '<i class="bi bi-star-fill"></i>' : rank}</td>
          <td>
            <button type="button" class="dr-filter-link" title="คลิกเพื่อกรองเฉพาะแพทย์ท่านนี้" onclick="filterByDoctorId(${docId})">
              <div class="dr-name">
                <div class="dr-avatar">${esc(initials(r.doctor))}</div>
                <div>
                  <div class="dr-avatar-name">${esc(r.doctor)}</div>
                  ${r.dept ? `<div class="dr-dept">${esc(r.dept)}</div>` : ''}
                </div>
              </div>
            </button>
          </td>
          <td class="text-center"><strong>${total}</strong></td>
          <td class="text-center">${waiting > 0 ? `<span class="pill pill-warn">${waiting}</span>` : '<span class="text-muted">—</span>'}</td>
          <td class="text-center text-success fw-semibold">${ontime}</td>
          <td class="text-center">${overdue > 0 ? `<span class="pill pill-danger">${overdue}</span>` : '<span class="text-muted">—</span>'}</td>
          <td>
            <div class="bar-inline">
              <div class="bar-track"><div class="bar-fill ${barCls(p)}" style="width:${Math.min(p, 100)}%"></div></div>
              <span class="pill ${pillCls(p)}">${p}%</span>
            </div>
          </td>
          <td class="text-center">${parseFloat(r.avg_doc_days || 0).toFixed(1)}</td>
          <td class="text-center">${worst > 0 ? `<span class="pill pill-danger">${worst}</span>` : '<span class="text-muted">0</span>'}</td>
          <td class="text-center">${oa > 0 ? `<span class="pill pill-warn">${oa}</span>` : '<span class="text-muted">—</span>'}</td>
          <td class="text-center"><span class="pill ${pillCls(pAudit)}">${pAudit}%</span></td>
          <td class="text-center"><span class="pill ${pDone >= 90 ? 'pill-ok' : pDone >= 70 ? 'pill-warn' : 'pill-danger'}">${pDone}%</span></td>
        </tr>`;
      }).join('');

      container.innerHTML = `<table class="table table-hover mb-0" style="min-width:1040px">
        <thead><tr>${renderTableHeader('doctor', cols)}</tr></thead>
        <tbody>${tbody}</tbody>
      </table>`;

    } else if (activeTableTab === 'ward') {
      const cols = [
        { key: null,              label: '#',                  align: 'center' },
        { key: 'ward',            label: 'หอผู้ป่วย / วอร์ด',  align: 'left',   type: 'str' },
        { key: 'total',           label: 'ทั้งหมด',            align: 'center', type: 'num' },
        { key: 'avg_dch_to_recv', label: 'เฉลี่ยรับชาร์ท(วัน)', align: 'center', type: 'num' },
        { key: 'ontime_doc',      label: 'ทันเวลาแพทย์',       align: 'center', type: 'num' },
        { key: 'overdue_doc',     label: 'เกินกำหนดแพทย์',     align: 'center', type: 'num' },
        { key: 'overdue_audit',   label: 'เกินกำหนด Audit',    align: 'center', type: 'num' },
        { key: 'pct_ontime',      label: '% ทันเวลา',          align: 'left',   type: 'num' },
        { key: 'avg_doc_days',    label: 'เฉลี่ยวันแพทย์',     align: 'center', type: 'num' },
        { key: 'pct_done',        label: '% เสร็จสิ้น',        align: 'center', type: 'num' }
      ];
      let rows = q ? stateData.ward.filter(r => (r.ward || '').toLowerCase().includes(q)) : stateData.ward;
      const col = cols.find(c => c.key === sortStates.ward.key);
      rows = sortData(rows, sortStates.ward.key, sortStates.ward.dir, col?.type || 'num');

      if (!rows.length) {
        container.innerHTML = '<div class="dash-empty-state"><i class="bi bi-hospital"></i><div>ไม่พบข้อมูลรายหอผู้ป่วย</div></div>';
        return;
      }

      const tbody = rows.map((r, idx) => {
        const p     = pct(r.pct_ontime);
        const pDone = pct(r.pct_done);
        const od    = parseInt(r.overdue_doc, 10) || 0;
        const oa    = parseInt(r.overdue_audit, 10) || 0;
        return `<tr>
          <td class="text-center text-muted">${idx + 1}</td>
          <td class="fw-semibold"><i class="bi bi-building text-primary me-2"></i>${esc(r.ward)}</td>
          <td class="text-center"><strong>${parseInt(r.total, 10) || 0}</strong></td>
          <td class="text-center">${parseFloat(r.avg_dch_to_recv || 0).toFixed(1)}</td>
          <td class="text-center text-success fw-semibold">${parseInt(r.ontime_doc, 10) || 0}</td>
          <td class="text-center">${od > 0 ? `<span class="pill pill-danger">${od}</span>` : '<span class="text-muted">—</span>'}</td>
          <td class="text-center">${oa > 0 ? `<span class="pill pill-warn">${oa}</span>` : '<span class="text-muted">—</span>'}</td>
          <td>
            <div class="bar-inline">
              <div class="bar-track"><div class="bar-fill ${barCls(p)}" style="width:${Math.min(p, 100)}%"></div></div>
              <span class="pill ${pillCls(p)}">${p}%</span>
            </div>
          </td>
          <td class="text-center">${parseFloat(r.avg_doc_days || 0).toFixed(1)}</td>
          <td class="text-center"><span class="pill ${pDone >= 90 ? 'pill-ok' : pDone >= 70 ? 'pill-warn' : 'pill-danger'}">${pDone}%</span></td>
        </tr>`;
      }).join('');

      container.innerHTML = `<table class="table table-hover mb-0" style="min-width:920px">
        <thead><tr>${renderTableHeader('ward', cols)}</tr></thead>
        <tbody>${tbody}</tbody>
      </table>`;

    } else if (activeTableTab === 'overdue') {
      const cols = [
        { key: null,             label: '#',               align: 'center' },
        { key: 'an',             label: 'AN',              align: 'left',   type: 'str' },
        { key: 'hn',             label: 'HN',              align: 'left',   type: 'str' },
        { key: 'patient_name',   label: 'ชื่อผู้ป่วย',      align: 'left',   type: 'str' },
        { key: 'ward',           label: 'วอร์ด',           align: 'left',   type: 'str' },
        { key: 'doctor_name',    label: 'แพทย์',           align: 'left',   type: 'str' },
        { key: 'discharge_date', label: 'วันจำหน่าย (พ.ศ.)', align: 'center', type: 'str' },
        { key: 'sent_date',      label: 'วันส่ง (พ.ศ.)',    align: 'center', type: 'str' },
        { key: 'overdue_stage',  label: 'ขั้นตอนที่ค้าง',    align: 'center', type: 'str' },
        { key: 'overdue_days',   label: 'เกินกำหนด (วัน)', align: 'center', type: 'num' },
        { key: 'chart_status',   label: 'สถานะ',           align: 'center', type: 'str' },
        { key: null,             label: 'จัดการ',          align: 'center' }
      ];
      let rows = q
        ? stateData.overdue.filter(r =>
            (r.an || '').toLowerCase().includes(q) ||
            (r.hn || '').toLowerCase().includes(q) ||
            (r.patient_name || '').toLowerCase().includes(q) ||
            (r.doctor_name || '').toLowerCase().includes(q) ||
            (r.ward || '').toLowerCase().includes(q)
          )
        : stateData.overdue;
      const col = cols.find(c => c.key === sortStates.overdue.key);
      rows = sortData(rows, sortStates.overdue.key, sortStates.overdue.dir, col?.type || 'num');

      if (!rows.length) {
        container.innerHTML = '<div class="dash-empty-state"><i class="bi bi-check-circle text-success"></i><div class="text-success fw-semibold">ไม่พบชาร์ทค้างวิกฤตในช่วงเวลาที่เลือก</div></div>';
        return;
      }

      const tbody = rows.map((r, idx) => {
        const days = parseInt(r.overdue_days, 10) || 0;
        const stageCls = r.overdue_stage === 'Audit' ? 'pill-warn' : 'pill-danger';
        const statusCls = STATUS_PILL_MAP[r.chart_status] || 'status-pill status-default';
        const actionBtn = IS_VIEWER
          ? '<span class="text-muted small">—</span>'
          : `<a href="chart_edit.php?id=${encodeURIComponent(r.id)}" class="btn btn-sm btn-outline-primary py-0 px-2" title="ดู/แก้ไข"><i class="bi bi-pencil-square"></i></a>`;

        return `<tr class="overdue-row">
          <td class="text-center text-muted">${idx + 1}</td>
          <td><code>${esc(r.an)}</code></td>
          <td><small>${esc(r.hn)}</small></td>
          <td class="fw-semibold">${esc(r.patient_name)}</td>
          <td><small>${esc(r.ward || '-')}</small></td>
          <td><small class="text-primary">${esc(r.doctor_name || '-')}</small></td>
          <td class="text-center text-nowrap">${esc(r.discharge_date || '-')}</td>
          <td class="text-center text-nowrap">${esc(r.sent_date || '-')}</td>
          <td class="text-center"><span class="pill ${stageCls}">${esc(r.overdue_stage || '-')}</span></td>
          <td class="text-center"><span class="overdue-pill overdue-late">เกิน ${days} วัน</span></td>
          <td class="text-center"><span class="${statusCls}">${esc(r.chart_status || '-')}</span></td>
          <td class="text-center no-print">${actionBtn}</td>
        </tr>`;
      }).join('');

      container.innerHTML = `<table class="table table-hover mb-0" style="min-width:1120px">
        <thead><tr>${renderTableHeader('overdue', cols)}</tr></thead>
        <tbody>${tbody}</tbody>
      </table>`;
    }
  }
  window.renderActiveTable = renderActiveTable;

  /* ─── UTF-8 BOM CSV Export ─── */
  function csvCell(val) {
    const s = String(val ?? '');
    return /[",\r\n]/.test(s) ? `"${s.replace(/"/g, '""')}"` : s;
  }

  function exportDashboardCsv(type) {
    type = type || activeTableTab;
    let headers = [], rows = [], filename = '';
    const stamp = toLocalISO(new Date());

    if (type === 'doctor') {
      headers = ['แพทย์', 'ทั้งหมด', 'รอแพทย์คืน', 'ทันเวลาแพทย์', 'เกินกำหนดแพทย์', '% ทันเวลาแพทย์', 'เฉลี่ย(วัน)', 'สูงสุด(วัน)', 'Audit เกินกำหนด', '% ทันเวลา Audit', '% เสร็จสิ้น'];
      rows = stateData.doctor.map(r => [
        r.doctor, r.total, r.waiting_doc, r.ontime_doc, r.overdue_doc,
        r.pct_ontime, r.avg_doc_days, r.worst_doc_days, r.overdue_audit, r.pct_audit_ontime, r.pct_done
      ]);
      filename = `chart_summary_doctors_${stamp}.csv`;
    } else if (type === 'ward') {
      headers = ['หอผู้ป่วย/วอร์ด', 'ทั้งหมด', 'เฉลี่ยรับชาร์ท(วัน)', 'ทันเวลาแพทย์', 'เกินกำหนดแพทย์', 'เกินกำหนด Audit', '% ทันเวลา', 'เฉลี่ยวันแพทย์', '% เสร็จสิ้น'];
      rows = stateData.ward.map(r => [
        r.ward, r.total, r.avg_dch_to_recv, r.ontime_doc, r.overdue_doc,
        r.overdue_audit, r.pct_ontime, r.avg_doc_days, r.pct_done
      ]);
      filename = `chart_summary_wards_${stamp}.csv`;
    } else {
      headers = ['AN', 'HN', 'ชื่อผู้ป่วย', 'วอร์ด', 'แพทย์', 'วันจำหน่าย(พ.ศ.)', 'วันส่ง(พ.ศ.)', 'ขั้นตอนที่ค้าง', 'เกินกำหนด(วัน)', 'สถานะ'];
      rows = stateData.overdue.map(r => [
        r.an, r.hn, r.patient_name, r.ward, r.doctor_name,
        r.discharge_date, r.sent_date, r.overdue_stage, r.overdue_days, r.chart_status
      ]);
      filename = `chart_top_overdue_${stamp}.csv`;
    }

    if (!rows.length) {
      if (window.Swal) Swal.fire('ไม่มีข้อมูล', 'ไม่พบข้อมูลสำหรับส่งออกในตารางนี้', 'info');
      return;
    }

    const csv = '\uFEFF' + [headers, ...rows].map(r => r.map(csvCell).join(',')).join('\r\n');
    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const url  = URL.createObjectURL(blob);
    const a    = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
  }
  window.exportDashboardCsv = exportDashboardCsv;

  /* ─── Init Dropdowns (Display พ.ศ., Values CE) ─── */
  const selYear = document.getElementById('sel-year');
  const selFY   = document.getElementById('sel-fy');
  const now     = new Date();
  const curYear = now.getFullYear();

  for (let y = curYear; y >= curYear - 3; y--) {
    const o = document.createElement('option');
    o.value = y;
    o.textContent = `พ.ศ. ${toBE(y)}`;
    selYear.appendChild(o);
  }
  selYear.value = curYear;

  const curFY = (now.getMonth() + 1 >= 10) ? curYear + 1 : curYear;
  for (let y = curFY; y >= curFY - 4; y--) {
    const o = document.createElement('option');
    o.value = y;
    const prevShort = String(toBE(y - 1)).slice(-2);
    const curShort  = String(toBE(y)).slice(-2);
    o.textContent = `ปีงบฯ ${toBE(y)} (ต.ค.${prevShort} – ก.ย.${curShort})`;
    selFY.appendChild(o);
  }
  selFY.value = curFY;

  document.getElementById('sel-month').value   = now.getMonth() + 1;
  document.getElementById('sel-quarter').value = String(calcCurrentQuarter(now));

  const fromDefault = new Date(now.getFullYear(), now.getMonth(), 1);
  const toDefault   = new Date(now.getFullYear(), now.getMonth() + 1, 0);
  document.getElementById('date-from').value = toLocalISO(fromDefault);
  document.getElementById('date-to').value   = toLocalISO(toDefault);

  document.getElementById('sel-quarter').addEventListener('change', () => {
    updateQuarterPreview();
    fetchAll();
  });
  document.getElementById('sel-fy').addEventListener('change', () => {
    updateQuarterPreview();
    fetchAll();
  });
  ['sel-doctor', 'sel-ward', 'sel-status'].forEach(id => {
    document.getElementById(id).addEventListener('change', fetchAll);
  });

  fetchAll();
})();
</script>
JS;

include 'includes/header.php';
echo $content;
include 'includes/footer.php';
