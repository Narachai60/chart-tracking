<?php
// scan.php - สแกน Barcode รับชาร์ท (POS Style)
require_once 'config/database.php';
requireLogin();
$pageTitle = 'สแกน Barcode รับชาร์ท';

$db = getMySQLConn();
$stmt = $db->query("SELECT id, doctor_name FROM doctors WHERE is_active=1 ORDER BY doctor_name");
$doctors = $stmt->fetchAll(PDO::FETCH_ASSOC);

include 'includes/header.php';
?>

<style>
/* ========== POS Scan UI ========== */
.scan-layout {
    display: grid;
    grid-template-columns: 380px 1fr;
    gap: 20px;
    align-items: start;
}
@media (max-width: 900px) {
    .scan-layout { grid-template-columns: 1fr; }
}

/* --- Barcode Input Box --- */
.barcode-zone {
    border: 2px dashed #dee2e6;
    border-radius: 12px;
    padding: 18px;
    text-align: center;
    cursor: text;
    transition: border-color .2s, background .2s;
    margin-bottom: 14px;
    background: #fafafa;
}
.barcode-zone:focus-within {
    border-color: #0d6efd;
    background: #fff;
}
.barcode-zone .bc-icon {
    display: flex;
    align-items: flex-end;
    justify-content: center;
    gap: 3px;
    height: 36px;
    margin-bottom: 8px;
}
.barcode-zone .bc-icon span {
    display: block;
    width: 4px;
    background: #6c757d;
    border-radius: 2px;
}
#barcodeInput {
    width: 100%;
    border: 1.5px solid #ced4da;
    border-radius: 8px;
    padding: 10px 14px;
    font-size: 1.05rem;
    font-weight: 600;
    letter-spacing: 2px;
    text-align: center;
    background: #fff;
    outline: none;
    transition: border-color .2s, box-shadow .2s;
}
#barcodeInput:focus {
    border-color: #0d6efd;
    box-shadow: 0 0 0 3px rgba(13,110,253,.12);
}

/* --- Action Buttons (POS Style) --- */
.action-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 10px;
    margin-bottom: 4px;
}
.action-btn {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 8px;
    padding: 14px 10px;
    border: 1.5px solid #dee2e6;
    border-radius: 12px;
    background: #fff;
    cursor: pointer;
    transition: all .15s;
    text-align: center;
    color: #495057;
}
.action-btn:hover {
    border-color: #adb5bd;
    background: #f8f9fa;
}
.action-btn.active {
    border-color: #0d6efd;
    background: #e7f1ff;
    color: #0a58ca;
}
.action-btn .ab-icon {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: #f1f3f5;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
    transition: background .15s;
}
.action-btn.active .ab-icon {
    background: #cfe2ff;
}
/* icon colors per action */
.action-btn[data-action="รับชาร์ท"] .ab-icon        { color: #198754; }
.action-btn[data-action="ส่งแพทย์"] .ab-icon         { color: #0d6efd; }
.action-btn[data-action="รับคืนแพทย์"] .ab-icon      { color: #fd7e14; }
.action-btn[data-action="ส่ง Audit"] .ab-icon         { color: #6f42c1; }
.action-btn[data-action="รับคืน Audit"] .ab-icon      { color: #20c997; }

.action-btn .ab-label {
    font-size: .82rem;
    font-weight: 600;
    line-height: 1.3;
}
.action-btn .ab-sub {
    font-size: .72rem;
    color: #6c757d;
    line-height: 1.2;
}
.action-btn.active .ab-sub { color: #4d7dc7; }

.action-btn.span-2 { grid-column: 1 / -1; flex-direction: row; justify-content: center; padding: 12px 16px; }
.action-btn.span-2 .ab-icon { flex-shrink: 0; }
.action-btn.span-2 .ab-label { font-size: .88rem; }

/* --- Patient Card --- */
#patientCard { display: none; }
.patient-summary {
    background: #f8f9fa;
    border-radius: 10px;
    padding: 14px 16px;
    margin-bottom: 14px;
}
.patient-summary .pname { font-size: 1.05rem; font-weight: 700; margin-bottom: 4px; }
.patient-summary .pmeta { font-size: .82rem; color: #6c757d; line-height: 1.7; }

/* --- Status Badges in Recent Table --- */
.badge-รับชาร์ท      { background: #d1e7dd; color: #0f5132; }
.badge-ส่งแพทย์      { background: #cfe2ff; color: #084298; }
.badge-รับคืนแพทย์   { background: #ffe5d0; color: #7a2e0b; }
.badge-ส่ง-Audit      { background: #e8d5ff; color: #3b1173; }
.badge-รับคืน-Audit   { background: #d2f4ea; color: #0b5345; }

/* --- Save Button --- */
#btnSave {
    width: 100%;
    padding: 13px;
    font-size: 1rem;
    font-weight: 600;
    border-radius: 10px;
    border: none;
    background: #0d6efd;
    color: #fff;
    cursor: pointer;
    transition: background .15s, opacity .15s;
    margin-top: 8px;
}
#btnSave:hover:not(:disabled) { background: #0b5ed7; }
#btnSave:disabled { opacity: .4; cursor: not-allowed; }

/* --- Recent Table --- */
.recent-wrap { overflow-x: auto; }
.recent-wrap table { font-size: .83rem; min-width: 400px; }
</style>

<div class="scan-layout">

    <!-- ===== LEFT COLUMN ===== -->
    <div>

        <!-- Barcode Input -->
        <div class="card mb-3">
            <div class="card-header bg-white fw-bold py-3">
                <i class="bi bi-upc-scan text-primary me-2"></i>สแกน Barcode ผู้ป่วย
            </div>
            <div class="card-body">
                <div class="barcode-zone" onclick="document.getElementById('barcodeInput').focus()">
                    <div class="bc-icon">
                        <span style="height:60%"></span><span style="height:100%"></span>
                        <span style="height:40%"></span><span style="height:80%"></span>
                        <span style="height:100%"></span><span style="height:50%"></span>
                        <span style="height:70%"></span><span style="height:100%"></span>
                        <span style="height:45%"></span><span style="height:90%"></span>
                        <span style="height:60%"></span>
                    </div>
                    <div class="text-muted small mb-2">แตะเพื่อโฟกัส แล้วสแกน Barcode</div>
                    <input type="text" id="barcodeInput"
                           placeholder="สแกน AN / HN"
                           autocomplete="off" autofocus>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold mb-1" style="font-size:.88rem;">
                        วันที่ดำเนินการ <span class="text-danger">*</span>
                    </label>
                    <input type="date" id="actionDate" class="form-control"
                           value="<?php echo date('Y-m-d'); ?>">
                </div>

                <!-- Action Buttons -->
                <div class="fw-semibold mb-2" style="font-size:.88rem; color:#495057;">
                    เลือกการดำเนินการ <span class="text-danger">*</span>
                </div>
                <div class="action-grid">
                    <button class="action-btn active" data-action="รับชาร์ท" onclick="selectAction(this)">
                        <div class="ab-icon">⬇️</div>
                        <div class="ab-label">รับชาร์ท</div>
                        <div class="ab-sub">รับเข้าระบบ</div>
                    </button>
                    <button class="action-btn" data-action="ส่งแพทย์" onclick="selectAction(this)">
                        <div class="ab-icon">📤</div>
                        <div class="ab-label">ส่งชาร์ทให้แพทย์</div>
                        <div class="ab-sub">เพื่อลงนาม</div>
                    </button>
                    <button class="action-btn" data-action="รับคืนแพทย์" onclick="selectAction(this)">
                        <div class="ab-icon">📥</div>
                        <div class="ab-label">รับคืนจากแพทย์</div>
                        <div class="ab-sub">รับชาร์ทกลับ</div>
                    </button>
                    <button class="action-btn" data-action="ส่ง Audit" onclick="selectAction(this)">
                        <div class="ab-icon">🔍</div>
                        <div class="ab-label">ส่งชาร์ทให้ Audit</div>
                        <div class="ab-sub">เพื่อตรวจสอบ</div>
                    </button>
                    <button class="action-btn span-2" data-action="รับคืน Audit" onclick="selectAction(this)">
                        <div class="ab-icon">✅</div>
                        <div class="ab-label">รับชาร์ทคืนจาก Audit</div>
                        <div class="ab-sub">รับกลับจากแผนก Audit</div>
                    </button>
                </div>

                <button id="btnSave" disabled onclick="saveRecord()">
                    <i class="bi bi-save2 me-2"></i>บันทึกข้อมูล
                </button>
            </div>
        </div>

    </div>

    <!-- ===== RIGHT COLUMN ===== -->
    <div>

        <!-- Placeholder -->
        <div id="placeholderCard" class="card mb-3">
            <div class="card-body text-center py-5 text-muted">
                <i class="bi bi-person-circle" style="font-size:3.5rem;opacity:.2"></i>
                <p class="mt-3 mb-0">สแกน Barcode เพื่อดึงข้อมูลผู้ป่วย</p>
            </div>
        </div>

        <!-- Loading -->
        <div id="loadingCard" class="card mb-3" style="display:none;">
            <div class="card-body text-center py-5">
                <div class="spinner-border text-primary mb-3"></div>
                <p class="mb-0">กำลังค้นหาข้อมูล...</p>
            </div>
        </div>

        <!-- Patient Info -->
        <div id="patientCard" class="card mb-3">
            <div class="card-header bg-white fw-bold py-3 d-flex justify-content-between align-items-center">
                <span><i class="bi bi-person-badge text-success me-2"></i>ข้อมูลผู้ป่วย</span>
                <button class="btn btn-sm btn-outline-secondary" onclick="clearPatient()">
                    <i class="bi bi-x-lg me-1"></i>ล้าง
                </button>
            </div>
            <div class="card-body">
                <div class="patient-summary">
                    <div class="pname" id="pName"></div>
                    <div class="pmeta">
                        HN: <strong id="pHN"></strong> &nbsp;|&nbsp; AN: <strong id="pAN"></strong><br>
                        วอร์ด: <strong id="pWard"></strong> &nbsp;|&nbsp; วันจำหน่าย: <strong id="pDischarge"></strong><br>
                        สถานะปัจจุบัน: <span id="pCurrentStatus" class="badge bg-secondary"></span>
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label fw-semibold mb-1" style="font-size:.88rem;">แพทย์ผู้รับผิดชอบ</label>
                        <select id="doctorSelect" class="form-select form-select-sm">
                            <option value="">-- เลือกแพทย์ --</option>
                            <?php foreach ($doctors as $d): ?>
                            <option value="<?= $d['id'] ?>" data-name="<?= htmlspecialchars($d['doctor_name']) ?>">
                                <?= htmlspecialchars($d['doctor_name']) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold mb-1" style="font-size:.88rem;">หมายเหตุ</label>
                        <textarea id="chartNote" class="form-control form-control-sm" rows="2"
                                  placeholder="หมายเหตุเพิ่มเติม (ถ้ามี)"></textarea>
                    </div>
                </div>

                <!-- Action preview badge -->
                <div class="mt-3 p-3 rounded" style="background:#f0f4ff; border: 1px solid #c9d8ff;">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-info-circle text-primary"></i>
                        <span style="font-size:.85rem;">
                            จะบันทึกการดำเนินการ: <strong id="actionPreview" class="text-primary">รับชาร์ท</strong>
                            &nbsp;|&nbsp; วันที่: <strong id="datePreview"><?php echo date('d/m/') . (date('Y') + 543); ?></strong>
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Recent Scans -->
        <div class="card">
            <div class="card-header bg-white fw-bold py-3 d-flex justify-content-between align-items-center">
                <span><i class="bi bi-clock-history me-2 text-secondary"></i>ดำเนินการล่าสุดวันนี้</span>
                <span id="recentCount" class="badge bg-secondary">0</span>
            </div>
            <div class="card-body p-0">
                <div class="recent-wrap">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>AN</th>
                                <th>ชื่อผู้ป่วย</th>
                                <th>การดำเนินการ</th>
                                <th>เวลา</th>
                            </tr>
                        </thead>
                        <tbody id="recentBody">
                            <tr>
                                <td colspan="4" class="text-center text-muted py-4" id="recentEmpty">
                                    ยังไม่มีการดำเนินการวันนี้
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    </div>
</div>

<script>
// ============================================================
//  CONFIG & STATE
// ============================================================
const doctorsList = <?php echo json_encode($doctors, JSON_UNESCAPED_UNICODE); ?>;

/** Map action key -> status value ที่บันทึกใน DB */
const ACTION_STATUS_MAP = {
    'รับชาร์ท'      : 'รอดำเนินการ',
    'ส่งแพทย์'      : 'ส่งแพทย์แล้ว',
    'รับคืนแพทย์'   : 'รับชาร์ทคืน',
    'ส่ง Audit'     : 'ส่ง Audit แล้ว',
    'รับคืน Audit'  : 'เสร็จสิ้นกระบวนการ'   // ✅ แก้ให้ตรงกับ chart_save.php
};

/** Badge CSS class สำหรับตาราง recent */
const ACTION_BADGE_CLASS = {
    'รับชาร์ท'      : 'badge-รับชาร์ท',
    'ส่งแพทย์'      : 'badge-ส่งแพทย์',
    'รับคืนแพทย์'   : 'badge-รับคืนแพทย์',
    'ส่ง Audit'     : 'badge-ส่ง-Audit',
    'รับคืน Audit'  : 'badge-รับคืน-Audit'
};

let currentAction  = 'รับชาร์ท';
let currentPatient = null;

// ============================================================
//  INIT
// ============================================================
$(document).ready(function () {
    loadRecentScans();
    $('#barcodeInput').focus();
    updateActionPreview();
    updateDatePreview();

    $('#actionDate').on('change', updateDatePreview);
});

// ============================================================
//  ACTION BUTTON SELECTION
// ============================================================
function selectAction(btn) {
    document.querySelectorAll('.action-btn').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
    currentAction = btn.dataset.action;
    updateActionPreview();
}

function updateActionPreview() {
    $('#actionPreview').text(currentAction);
}

function updateDatePreview() {
    const d = $('#actionDate').val();
    if (d) {
        const [y, m, day] = d.split('-');
        $('#datePreview').text(`${day}/${m}/${parseInt(y, 10) + 543}`);
    }
}

// ============================================================
//  BARCODE INPUT — ดักการสแกน
// ============================================================
$('#barcodeInput').on('keypress', function (e) {
    if (e.which === 13) {   // Enter
        e.preventDefault();

        let code = $(this).val().trim(); // ✅ ใช้ค่าเต็มเป็น AN

        if (!code) return;

        doSearch(code);
    }
});
// ============================================================
//  PATIENT LOOKUP
// ============================================================
function doSearch(code) {
    if (!code) return;

    $('#placeholderCard').hide();
    $('#patientCard').hide();
    $('#loadingCard').show();

    $.ajax({
        url      : 'api/patient_lookup.php',
        data     : { code: code },
        dataType : 'json',
        success  : function (res) {
            $('#loadingCard').hide();
            if (res.success) {
                currentPatient = res.patient;
                showPatientInfo(res.patient);
                $('#btnSave').prop('disabled', false);
                // Auto-select แพทย์จาก HIS ถ้ามี
                if (res.patient.doctor_name) {
                    $('#doctorSelect option').filter(function () {
                        return $(this).data('name') &&
                               $(this).data('name').trim() === res.patient.doctor_name.trim();
                    }).prop('selected', true);
                }
            } else {
                $('#placeholderCard').show();
                Swal.fire({
                    icon : 'warning',
                    title: 'ไม่พบข้อมูล',
                    text : res.message,
                    confirmButtonText: 'ตกลง'
                });
                $('#barcodeInput').val('').focus();
            }
        },
        error: function () {
            $('#loadingCard').hide();
            $('#placeholderCard').show();
            Swal.fire('ผิดพลาด', 'ติดต่อ Server ไม่ได้ กรุณาลองใหม่', 'error');
        }
    });
}

function showPatientInfo(p) {
    $('#pName').text(p.patient_name);
    $('#pHN').text(p.hn);
    $('#pAN').text(p.an);
    $('#pWard').text(p.ward || '-');
    $('#pDischarge').text(p.discharge_date || '-');
    $('#pCurrentStatus').text(p.existing_chart ? p.existing_chart.chart_status : 'ยังไม่มีในระบบ');

    // ถ้ามีชาร์ทเดิม → ให้แนะนำ action ต่อเนื่อง
    if (p.existing_chart) {
        autoSuggestAction(p.existing_chart.chart_status);
    }

    $('#patientCard').show();
    updateActionPreview();
}

/** แนะนำปุ่มที่ควรกดต่อจาก status ปัจจุบัน */
function autoSuggestAction(status) {
    const suggest = {
        'รอดำเนินการ'         : 'ส่งแพทย์',
        'ส่งแพทย์แล้ว'        : 'รับคืนแพทย์',
        'รับชาร์ทคืน'         : 'ส่ง Audit',
        'ส่ง Audit แล้ว'      : 'รับคืน Audit'
    };
    const nextAction = suggest[status];
    if (nextAction) {
        const btn = document.querySelector(`.action-btn[data-action="${nextAction}"]`);
        if (btn) selectAction(btn);
    }
}

// ============================================================
//  SAVE RECORD
// ============================================================
function saveRecord() {
    if (!currentPatient) return;

    const doctorId   = $('#doctorSelect').val();
    // ✅ FIX: ดึง doctor_name จาก option ที่ถูก select อย่างถูกต้อง
    const doctorName = $('#doctorSelect option:selected').data('name') || $('#doctorSelect option:selected').text() || '';

    if (!doctorId) {
        return Swal.fire('เตือน', 'กรุณาเลือกแพทย์', 'warning');
    }
    if (!currentAction) {
        return Swal.fire('เตือน', 'กรุณาเลือกประเภทการดำเนินการ', 'warning');
    }

    // ✅ FIX: ส่งเฉพาะ field ที่มีอยู่จริงใน HTML — ลบ field วันที่ที่ไม่มี element ออก
    //         และเพิ่ม action_date ที่ผูกกับ #actionDate ที่มีอยู่จริง
    const sendData = {
        an            : currentPatient.an,
        hn            : currentPatient.hn,
        patient_name  : currentPatient.patient_name,
        admit_date    : currentPatient.admit_date     || '',
        discharge_date: currentPatient.discharge_date || '',
        ward          : currentPatient.ward           || '',
        doctor_id     : doctorId,
        doctor_name_text: doctorName,
        chart_status  : ACTION_STATUS_MAP[currentAction] || 'รอดำเนินการ',
        action_type   : currentAction,
        action_date   : $('#actionDate').val() || '',   // ✅ ส่งวันที่ที่เลือกไป
        note          : $('#chartNote').val()  || '',
        existing_id   : currentPatient.existing_chart
                            ? currentPatient.existing_chart.id : 0
    };

    // ✅ Disable ปุ่มระหว่าง save เพื่อกันกด 2 ครั้ง
    $('#btnSave').prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-2"></span>กำลังบันทึก...');

    $.ajax({
        url     : 'api/chart_save.php',
        method  : 'POST',
        data    : sendData,
        dataType: 'json',
        success : function (res) {
            $('#btnSave').prop('disabled', false).html('<i class="bi bi-save2 me-2"></i>บันทึกข้อมูล');
            if (res.success) {
                // ✅ เพิ่มแถวใน recent table ทันทีโดยไม่ต้อง reload
                addRecentRow(currentPatient.an, currentPatient.patient_name, currentAction);
                Swal.fire({
                    icon             : 'success',
                    title            : 'บันทึกสำเร็จ',
                    text             : res.message,
                    timer            : 1500,
                    showConfirmButton: false
                });
                clearPatient();
            } else {
                Swal.fire('บันทึกไม่สำเร็จ', res.message+"\n"+res.debug || 'เกิดข้อผิดพลาด', 'error');
            }
        },
        error: function (xhr) {
            $('#btnSave').prop('disabled', false).html('<i class="bi bi-save2 me-2"></i>บันทึกข้อมูล');
            console.error('Response:', xhr.responseText);
            Swal.fire('ผิดพลาด', 'ติดต่อ Server ไม่ได้ กรุณาลองใหม่', 'error');
        }
    });
}

function clearPatient() {
    currentPatient = null;
    $('#barcodeInput').val('').focus();
    $('#patientCard').hide();
    $('#placeholderCard').show();
    $('#btnSave').prop('disabled', true);
    $('#doctorSelect').val('');
    $('#chartNote').val('');
}

// ============================================================
//  RECENT SCANS
// ============================================================
function loadRecentScans() {
    $.get('api/recent_scans.php', function (res) {
        if (!res.data || res.data.length === 0) {
            $('#recentBody').html('<tr><td colspan="4" class="text-center text-muted py-4" id="recentEmpty">ยังไม่มีการดำเนินการวันนี้</td></tr>');
            $('#recentCount').text(0);
            return;
        }
        let html = '';
        res.data.forEach(function (r) {
            const badgeClass = ACTION_BADGE_CLASS[r.action_type] || 'bg-secondary';
            html += `<tr>
                <td><code>${r.an}</code></td>
                <td>${r.patient_name}</td>
                <td><span class="badge ${badgeClass}">${r.action_type || r.chart_status}</span></td>
                <td class="text-muted">${r.created_at}</td>
            </tr>`;
        });
        $('#recentBody').html(html);
        $('#recentCount').text(res.data.length);
    });
}

/** เพิ่มแถวใหม่ใน recent table โดยไม่ต้อง reload */
function addRecentRow(an, name, action) {
    const badgeClass = ACTION_BADGE_CLASS[action] || 'bg-secondary';
    const now     = new Date();
    const timeStr = now.toLocaleTimeString('th-TH', { hour: '2-digit', minute: '2-digit' });

    $('#recentEmpty').closest('tr').remove();

    const tr = `<tr>
        <td><code>${an}</code></td>
        <td>${name}</td>
        <td><span class="badge ${badgeClass}">${action}</span></td>
        <td class="text-muted">${timeStr}</td>
    </tr>`;
    $('#recentBody').prepend(tr);

    const count = parseInt($('#recentCount').text()) || 0;
    $('#recentCount').text(count + 1);
}
</script>

<?php include 'includes/footer.php'; ?>
