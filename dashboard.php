<?php
// dashboard.php - แดชบอร์ดภาพรวมและรายงานแพทย์ (Light Medical Theme)
require_once 'config/database.php';
require_once 'includes/app_helpers.php';
requireLogin();

$pageTitle = 'แดชบอร์ดภาพรวมและรายงานแพทย์';
$extraHead = '<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>';

ob_start();
?>

<!-- ── Dashboard Header & Target Badge ── -->
<div class="dash-header">
  <div>
    <h5 class="fw-bold mb-1 text-dark">
      <i class="bi bi-bar-chart-line text-primary me-2"></i>ภาพรวมการติดตามชาร์ทผู้ป่วยใน
    </h5>
    <small class="text-muted">ติดตามตัวชี้วัด SLA แพทย์ (≤ 7 วัน) และ Audit (≤ 5 วัน)</small>
  </div>
  <span id="target-badge" class="dash-target-badge">
    <span class="dot"></span>
    <span id="target-text"></span>
  </span>
</div>

<!-- ── Filter Bar ── -->
<div class="dash-filter-bar no-print">
  <div class="dash-filter-group">
    <div class="dash-filter-label">โหมดกรอง</div>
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

<!-- ── Metric KPI Cards ── -->
<div id="metrics-grid" class="dash-kpi-grid"></div>

<!-- ── Charts Row ── -->
<div class="dash-section-heading">
  <span class="sh-icon"><i class="bi bi-pie-chart-fill"></i></span>
  <h2>ภาพรวมสถิติ</h2>
</div>

<div class="dash-charts-row">
  <div class="dash-chart-card">
    <div class="dash-chart-header">
      <div>
        <div class="dash-chart-title">สถานะชาร์ท</div>
        <div class="dash-chart-subtitle">แยกตามประเภทสถานะ</div>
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
        <div class="dash-chart-title">แนวโน้มรายเดือน</div>
        <div class="dash-chart-subtitle">จำนวนชาร์ทตามช่วงเวลาที่เลือก</div>
      </div>
    </div>
    <div class="dash-legend">
      <span><span class="dash-leg-dot" style="background:#1a5276"></span>ทั้งหมด</span>
      <span><span class="dash-leg-dot" style="background:#dc2626"></span>เกินกำหนด</span>
      <span><span class="dash-leg-dot" style="background:#16a34a"></span>เสร็จสิ้น</span>
    </div>
    <div id="trend-wrap" style="position:relative;height:220px">
      <canvas id="trendChart"></canvas>
    </div>
    <div id="trend-empty" class="dash-empty-state d-none">
      <i class="bi bi-graph-up"></i>
      <div>ไม่มีข้อมูลแนวโน้มในช่วงเวลาที่เลือก</div>
    </div>
  </div>
</div>

<!-- ── Avg Overdue per Doctor ── -->
<div class="dash-chart-card-full">
  <div class="dash-chart-header">
    <div>
      <div class="dash-chart-title">เฉลี่ยวันดำเนินการต่อแพทย์</div>
      <div class="dash-chart-subtitle">เปรียบเทียบระยะเวลาส่งแพทย์ vs ตรวจสอบ (Audit)</div>
    </div>
  </div>
  <div class="dash-legend">
    <span><span class="dash-leg-dot" style="background:#2980b9"></span>แพทย์ส่งชาร์ท</span>
    <span><span class="dash-leg-dot" style="background:#d97706"></span>ตรวจสอบ (Audit)</span>
  </div>
  <div id="avg-chart-wrap" style="position:relative;height:240px">
    <canvas id="avgChart"></canvas>
  </div>
  <div id="avg-empty" class="dash-empty-state d-none">
    <i class="bi bi-bar-chart"></i>
    <div>ไม่มีข้อมูลเฉลี่ยรายแพทย์ในช่วงเวลาที่เลือก</div>
  </div>
</div>

<!-- ── Doctor Table ── -->
<div class="dash-section-heading">
  <span class="sh-icon"><i class="bi bi-person-badge-fill"></i></span>
  <h2>รายละเอียดรายแพทย์</h2>
</div>

<div class="dash-table-card">
  <div class="dash-table-header">
    <div class="d-flex align-items-center gap-2">
      <span class="fw-bold text-dark" style="font-size:.95rem;">สรุปผลการดำเนินการรายแพทย์</span>
      <span id="table-count" class="badge bg-light text-secondary border">—</span>
    </div>
    <div class="dash-table-search no-print">
      <i class="bi bi-search"></i>
      <input type="text" id="table-search-input" class="form-control form-control-sm" placeholder="ค้นหาแพทย์..." oninput="filterTable()">
    </div>
  </div>
  <div class="dash-table-scroll">
    <div id="doctor-table-container">
      <div class="p-4 text-center text-muted">กำลังโหลด...</div>
    </div>
  </div>
</div>

<?php
$content = ob_get_clean();

$extraScripts = <<<'JS'
<script>
(function () {
  'use strict';

  const esc = window.escapeHtml || (s => String(s ?? ''));

  // Light Medical Chart.js Palette & Defaults
  const PIE_COLORS = ['#1a5276', '#16a34a', '#d97706', '#7c3aed', '#dc2626', '#0d9488', '#0284c7', '#db2777'];
  Chart.defaults.color = '#475569';
  Chart.defaults.borderColor = 'rgba(15, 23, 42, 0.08)';
  Chart.defaults.font.family = "'Sarabun', sans-serif";

  let pieInst = null, trendInst = null, avgInst = null;
  let currentMode = 'month';
  let allDoctorRows = [];
  let sortState = { key: 'pct_ontime', dir: 'desc' };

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
    return `${API_BASE}?${params.toString()}`;
  }

  /* ─── Skeleton Loading ─── */
  function showLoading() {
    document.getElementById('metrics-grid').innerHTML = Array(9).fill(
      '<div class="skeleton skeleton-kpi"></div>'
    ).join('');
    document.getElementById('doctor-table-container').innerHTML = `
      <div class="p-3 d-flex flex-column gap-2">
        <div class="skeleton" style="height:32px;width:100%"></div>
        <div class="skeleton" style="height:32px;width:100%"></div>
        <div class="skeleton" style="height:32px;width:100%"></div>
        <div class="skeleton" style="height:32px;width:85%"></div>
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
      renderMetrics(json.metrics);
      renderPie(json.status_pie || []);
      renderTrend(json.monthly_trend || []);
      renderAvg(json.avg_overdue || []);
      allDoctorRows = json.doctor_table || [];
      filterTable();
    } catch (e) {
      const eb = document.getElementById('error-box');
      document.getElementById('error-msg').textContent = 'ไม่สามารถโหลดข้อมูลได้: ' + e.message;
      eb.style.display = 'flex';
      document.getElementById('metrics-grid').innerHTML = '';
      document.getElementById('doctor-table-container').innerHTML =
        '<div class="dash-empty-state"><i class="bi bi-wifi-off"></i><div>เกิดข้อผิดพลาดในการดึงข้อมูล</div></div>';
    }
  }
  window.fetchAll = fetchAll;

  /* ─── Active Filter Chips (พ.ศ.) ─── */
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
      if (f || t) {
        chips.push({ label: 'ช่วงวันที่', value: `${f ? fmtBE(f) : '?'} ถึง ${t ? fmtBE(t) : '?'}` });
      }
    }
    el.innerHTML = chips.map(c =>
      `<span class="dash-chip"><span class="chip-label">${esc(c.label)}:</span> ${esc(c.value)}</span>`
    ).join('');
  }

  /* ─── Mode Switch ─── */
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

  /* ─── Date Range Presets ─── */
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
    document.getElementById('table-search-input').value = '';
    switchMode('month');
    fetchAll();
  }
  window.resetFilter = resetFilter;

  /* ─── Render KPI Cards ─── */
  function renderMetrics(m) {
    if (!m) return;
    const p = pct(m.pct_ontime);
    const badge = document.getElementById('target-badge');
    badge.style.display = 'inline-flex';
    badge.className = 'dash-target-badge ' + (m.reach_target ? 'badge-ok' : 'badge-fail');
    document.getElementById('target-text').textContent = m.reach_target
      ? `บรรลุเป้าหมาย ≥ 95% (${p}%)`
      : `ยังไม่บรรลุเป้า (${p}% / 95%)`;

    document.getElementById('pie-total-badge').textContent = n(m.total).toLocaleString('th-TH') + ' ชาร์ต';

    const cards = [
      { label: 'ชาร์ททั้งหมด',       value: n(m.total).toLocaleString('th-TH'),        sub: 'ทั้งหมดในช่วงเวลา',   accent: '',                                    icon: 'bi-journal-medical' },
      { label: 'ทันเวลา (แพทย์)',     value: n(m.ontime_doc).toLocaleString('th-TH'),   sub: `${p}% ของทั้งหมด`,    accent: metCls(p),                              icon: 'bi-clock-history',     cls: metCls(p) },
      { label: 'เกินกำหนด (แพทย์)',  value: n(m.overdue_doc).toLocaleString('th-TH'),  sub: 'เกิน 7 วัน',           accent: n(m.overdue_doc) > 0 ? 'danger' : 'ok', icon: 'bi-exclamation-triangle', cls: n(m.overdue_doc) > 0 ? 'danger' : '' },
      { label: 'ทันเวลา (Audit)',      value: n(m.ontime_audit).toLocaleString('th-TH'), sub: 'ภายใน 5 วัน',          accent: 'ok',                                   icon: 'bi-check2-circle' },
      { label: 'เกินกำหนด (Audit)',   value: n(m.overdue_audit).toLocaleString('th-TH'),sub: 'เกิน 5 วัน',           accent: n(m.overdue_audit) > 0 ? 'warn' : 'ok', icon: 'bi-clipboard-x',       cls: n(m.overdue_audit) > 0 ? 'warn' : '' },
      { label: 'เสร็จสิ้นกระบวนการ', value: n(m.completed).toLocaleString('th-TH'),    sub: `${m.pct_done ?? 0}%`,  accent: 'ok',                                   icon: 'bi-patch-check',       cls: 'ok' },
      { label: 'รอดำเนินการ',         value: n(m.pending).toLocaleString('th-TH'),      sub: 'อยู่ระหว่างดำเนินการ', accent: n(m.pending) > 0 ? 'warn' : '',         icon: 'bi-hourglass-split',   cls: n(m.pending) > 0 ? 'warn' : '' },
      { label: 'เฉลี่ยวัน (แพทย์)',   value: parseFloat(m.avg_doc_days ?? 0).toFixed(1),   sub: 'วัน',              accent: 'accent',                               icon: 'bi-calendar2-week' },
      { label: 'เฉลี่ยวัน (Audit)',    value: parseFloat(m.avg_audit_days ?? 0).toFixed(1), sub: 'วัน',             accent: 'purple',                               icon: 'bi-search' },
    ];

    document.getElementById('metrics-grid').innerHTML = cards.map(c => `
      <div class="dash-kpi-card">
        <div class="accent-bar ${c.accent}"></div>
        <div class="dash-kpi-top">
          <div class="dash-kpi-label">${esc(c.label)}</div>
          <div class="dash-kpi-icon ${c.accent}"><i class="bi ${c.icon}"></i></div>
        </div>
        <div class="dash-kpi-value ${c.cls || ''}">${esc(c.value)}</div>
        ${c.sub ? `<div class="dash-kpi-sub">${esc(c.sub)}</div>` : ''}
      </div>`).join('');
  }

  /* ─── Pie Chart (with empty state & destroy) ─── */
  function renderPie(rows) {
    if (pieInst) { pieInst.destroy(); pieInst = null; }
    const wrap  = document.getElementById('pie-wrap');
    const empty = document.getElementById('pie-empty');
    const leg   = document.getElementById('pie-legend');

    if (!rows || !rows.length) {
      leg.innerHTML = '';
      wrap.classList.add('d-none');
      empty.classList.remove('d-none');
      return;
    }
    wrap.classList.remove('d-none');
    empty.classList.add('d-none');

    leg.innerHTML = rows.map((r, i) =>
      `<span><span class="dash-leg-dot" style="background:${PIE_COLORS[i % PIE_COLORS.length]}"></span>${esc(r.label)} <strong class="ms-1">(${n(r.value)})</strong></span>`
    ).join('');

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
          tooltip: { callbacks: { label: ctx => ` ${ctx.label}: ${ctx.parsed} ชาร์ต` } }
        },
        animation: { animateRotate: true, duration: 550 }
      }
    });
  }

  /* ─── Trend Chart (with empty state & destroy) ─── */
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
      type: 'line',
      data: {
        labels,
        datasets: [
          { label: 'ทั้งหมด',   data: rows.map(r => r.total),       borderColor: '#1a5276', backgroundColor: 'rgba(26, 82, 118, 0.08)', fill: true, tension: 0.35, pointRadius: 3, borderWidth: 2 },
          { label: 'เกินกำหนด', data: rows.map(r => r.overdue_doc), borderColor: '#dc2626', backgroundColor: 'transparent', tension: 0.35, pointRadius: 3, borderWidth: 2, borderDash: [5, 3] },
          { label: 'เสร็จสิ้น', data: rows.map(r => r.completed),   borderColor: '#16a34a', backgroundColor: 'transparent', tension: 0.35, pointRadius: 3, borderWidth: 2 }
        ]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
          x: { ticks: { font: { size: 11 }, maxRotation: 40, autoSkip: false }, grid: { display: false } },
          y: { beginAtZero: true, ticks: { font: { size: 11 } } }
        },
        animation: { duration: 450 }
      }
    });
  }

  /* ─── Avg Overdue Chart (with empty state & destroy) ─── */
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

    const wrapH = Math.max(210, rows.length * 42 + 60);
    wrap.style.height = wrapH + 'px';

    avgInst = new Chart(document.getElementById('avgChart'), {
      type: 'bar',
      data: {
        labels: rows.map(r => r.doctor),
        datasets: [
          { label: 'แพทย์ (เฉลี่ยวัน)', data: rows.map(r => r.avg_doc),   backgroundColor: 'rgba(41, 128, 185, 0.85)', borderRadius: 4, barPercentage: 0.72 },
          { label: 'Audit (เฉลี่ยวัน)', data: rows.map(r => r.avg_audit), backgroundColor: 'rgba(217, 119, 6, 0.82)',  borderRadius: 4, barPercentage: 0.72 }
        ]
      },
      options: {
        indexAxis: 'y',
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
          x: { beginAtZero: true, ticks: { font: { size: 11 } } },
          y: { ticks: { font: { size: 12 } }, grid: { display: false } }
        },
        animation: { duration: 450 }
      }
    });
  }

  /* ─── Sortable Doctor Table ─── */
  const TABLE_COLS = [
    { key: null,             label: '#',                 align: 'center' },
    { key: 'doctor',         label: 'แพทย์',             align: 'left',   type: 'str' },
    { key: 'total',          label: 'ทั้งหมด',           align: 'center', type: 'num' },
    { key: 'pct_ontime',     label: 'ทันเวลา (แพทย์)',   align: 'left',   type: 'num' },
    { key: 'overdue_doc',    label: 'เกินกำหนด',         align: 'center', type: 'num' },
    { key: 'ontime_audit',   label: 'Audit ทัน',         align: 'center', type: 'num' },
    { key: 'overdue_audit',  label: 'Audit เกิน',        align: 'center', type: 'num' },
    { key: 'pct_done',       label: 'เสร็จสิ้น',         align: 'center', type: 'num' },
    { key: 'pending',        label: 'รอดำเนินการ',       align: 'center', type: 'num' },
    { key: 'claimed',        label: 'ส่งเคลม',           align: 'center', type: 'num' },
    { key: 'wait_claim',     label: 'รอเคลม',            align: 'center', type: 'num' },
    { key: 'avg_doc_days',   label: 'เฉลี่ยวัน',         align: 'center', type: 'num' },
    { key: 'avg_audit_days', label: 'เฉลี่ยวัน (Audit)', align: 'center', type: 'num' },
    { key: 'worst_doc_days', label: 'สูงสุด',            align: 'center', type: 'num' },
  ];

  function sortRows(rows) {
    const col = TABLE_COLS.find(c => c.key === sortState.key);
    if (!col) return rows;
    const mul = sortState.dir === 'asc' ? 1 : -1;
    return [...rows].sort((a, b) => {
      if (col.type === 'str') {
        return String(a[col.key] || '').localeCompare(String(b[col.key] || ''), 'th') * mul;
      }
      return ((parseFloat(a[col.key]) || 0) - (parseFloat(b[col.key]) || 0)) * mul;
    });
  }

  function toggleSort(key) {
    if (!key) return;
    if (sortState.key === key) {
      sortState.dir = sortState.dir === 'desc' ? 'asc' : 'desc';
    } else {
      sortState.key = key;
      sortState.dir = key === 'doctor' ? 'asc' : 'desc';
    }
    filterTable();
  }
  window.toggleSort = toggleSort;

  function filterTable() {
    const q = (document.getElementById('table-search-input').value || '').trim().toLowerCase();
    const filtered = q
      ? allDoctorRows.filter(r => (r.doctor || '').toLowerCase().includes(q))
      : allDoctorRows;
    renderDoctorTable(sortRows(filtered));
  }
  window.filterTable = filterTable;

  function renderDoctorTable(rows) {
    const container = document.getElementById('doctor-table-container');
    const countEl   = document.getElementById('table-count');

    if (!rows || !rows.length) {
      container.innerHTML = '<div class="dash-empty-state"><i class="bi bi-search"></i><div>ไม่พบข้อมูลแพทย์ที่ตรงกัน</div></div>';
      countEl.textContent = '0 ท่าน';
      return;
    }
    countEl.textContent = rows.length + ' ท่าน';

    const theadHtml = TABLE_COLS.map(c => {
      const clsAlign = c.align === 'center' ? 'text-center' : '';
      if (!c.key) return `<th class="${clsAlign}">${esc(c.label)}</th>`;
      const isSorted = sortState.key === c.key;
      const iconCls  = isSorted
        ? (sortState.dir === 'asc' ? 'bi-caret-up-fill' : 'bi-caret-down-fill')
        : 'bi-arrow-down-up';
      return `<th class="sort-th ${clsAlign} ${isSorted ? 'sorted' : ''}" onclick="toggleSort('${c.key}')">
        ${esc(c.label)} <i class="bi ${iconCls} sort-icon"></i>
      </th>`;
    }).join('');

    const rowsHtml = rows.map((r, idx) => {
      const total   = parseInt(r.total, 10)          || 0;
      const ontime  = parseInt(r.ontime_doc, 10)     || 0;
      const overdue = parseInt(r.overdue_doc, 10)    || 0;
      const p       = pct(r.pct_ontime);
      const pDone   = pct(r.pct_done);
      const oa      = parseInt(r.overdue_audit, 10)  || 0;
      const pending = parseInt(r.pending, 10)        || 0;
      const waitClm = parseInt(r.wait_claim, 10)     || 0;
      const worst   = parseInt(r.worst_doc_days, 10) || 0;
      const rank    = idx + 1;

      return `<tr>
        <td class="rank-cell ${rank <= 3 ? 'top' : ''}">${rank <= 3 ? '<i class="bi bi-star-fill"></i>' : rank}</td>
        <td>
          <div class="dr-name">
            <div class="dr-avatar">${esc(initials(r.doctor))}</div>
            <div>
              <div class="dr-avatar-name">${esc(r.doctor)}</div>
              ${r.dept ? `<div class="dr-dept">${esc(r.dept)}</div>` : ''}
            </div>
          </div>
        </td>
        <td class="text-center"><strong>${total}</strong></td>
        <td>
          <div class="bar-inline">
            <div class="bar-track">
              <div class="bar-fill ${barCls(p)}" style="width:${Math.min(p, 100)}%"></div>
            </div>
            <span class="pill ${pillCls(p)}">${ontime}/${total} (${p}%)</span>
          </div>
        </td>
        <td class="text-center">${overdue > 0 ? `<span class="pill pill-danger">${overdue}</span>` : '<span class="text-muted">—</span>'}</td>
        <td class="text-center">${parseInt(r.ontime_audit, 10) || 0}</td>
        <td class="text-center">${oa > 0 ? `<span class="pill pill-warn">${oa}</span>` : '<span class="text-muted">—</span>'}</td>
        <td class="text-center">
          <span class="pill ${pDone >= 90 ? 'pill-ok' : pDone >= 70 ? 'pill-warn' : 'pill-danger'}">${parseInt(r.completed, 10) || 0} (${pDone}%)</span>
        </td>
        <td class="text-center">${pending > 0 ? `<span class="pill pill-warn">${pending}</span>` : '<span class="text-muted">—</span>'}</td>
        <td class="text-center">${parseInt(r.claimed, 10) || 0}</td>
        <td class="text-center">${waitClm > 0 ? `<span class="pill pill-info">${waitClm}</span>` : '<span class="text-muted">—</span>'}</td>
        <td class="text-center">${parseFloat(r.avg_doc_days || 0).toFixed(1)}</td>
        <td class="text-center">${parseFloat(r.avg_audit_days || 0).toFixed(1)}</td>
        <td class="text-center">${worst > 0 ? `<span class="pill pill-danger">${worst}</span>` : `<span class="text-muted">${worst}</span>`}</td>
      </tr>`;
    }).join('');

    container.innerHTML = `<table class="table table-hover mb-0" style="min-width:980px">
      <thead><tr>${theadHtml}</tr></thead>
      <tbody>${rowsHtml}</tbody>
    </table>`;
  }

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

  /* Default date range to current month using local date (no UTC shift) */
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

  fetchAll();
})();
</script>
JS;

include 'includes/header.php';
echo $content;
include 'includes/footer.php';
