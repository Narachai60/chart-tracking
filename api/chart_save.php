<?php
// api/chart_save.php - บันทึก / อัปเดตข้อมูลชาร์ทผู้ป่วยใน
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/app_helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonError('Method not allowed', 405);
}

requireApiLogin();
requireWriteRole(true);
requireCsrf(true);

header('Content-Type: application/json; charset=utf-8');

// ================= INPUT =================
$an            = trim((string)($_POST['an'] ?? ''));
$hn            = trim((string)($_POST['hn'] ?? ''));
$patientName   = trim((string)($_POST['patient_name'] ?? ''));
$admitDate     = trim((string)($_POST['admit_date'] ?? ''));
$dischargeDate = trim((string)($_POST['discharge_date'] ?? ''));
$ward          = trim((string)($_POST['ward'] ?? ''));

$doctorId       = (int)($_POST['doctor_id'] ?? 0);
$doctorNameText = trim((string)($_POST['doctor_name_text'] ?? ''));

$chartStatus = trim((string)($_POST['chart_status'] ?? ''));
$actionType  = trim((string)($_POST['action_type'] ?? ''));
$actionDate  = trim((string)($_POST['action_date'] ?? ''));
if ($actionDate === '') {
    $actionDate = date('Y-m-d');
}

$note       = trim((string)($_POST['note'] ?? ''));
$existingId = (int)($_POST['existing_id'] ?? 0);

// วันที่จากฟอร์ม
$chartReceivedDate  = trim((string)($_POST['chart_received_date'] ?? ''));
$sentToDoctorDate   = trim((string)($_POST['sent_to_doctor_date'] ?? ''));
$doctorReceivedDate = trim((string)($_POST['doctor_received_date'] ?? ''));
$sentToAuditDate    = trim((string)($_POST['sent_to_audit_date'] ?? ''));
$auditReceivedDate  = trim((string)($_POST['audit_received_date'] ?? ''));

// ================= VALIDATE BEFORE TRANSACTION =================
if ($an === '' || $hn === '' || $patientName === '') {
    jsonError('ข้อมูลผู้ป่วยไม่ครบถ้วน (กรุณาระบุ AN, HN และชื่อผู้ป่วย)', 400);
}
if ($doctorId <= 0) {
    jsonError('กรุณาเลือกแพทย์ผู้ดูแลผู้ป่วย', 400);
}

$dateFieldsToValidate = [
    'action_date'          => $actionDate,
    'admit_date'           => $admitDate,
    'discharge_date'       => $dischargeDate,
    'chart_received_date'  => $chartReceivedDate,
    'sent_to_doctor_date'  => $sentToDoctorDate,
    'doctor_received_date' => $doctorReceivedDate,
    'sent_to_audit_date'   => $sentToAuditDate,
    'audit_received_date'  => $auditReceivedDate,
];
foreach ($dateFieldsToValidate as $val) {
    if ($val !== '' && !isValidIsoDate($val)) {
        jsonError('รูปแบบวันที่ไม่ถูกต้อง ต้องเป็น YYYY-MM-DD', 400);
    }
}

// ================= USER =================
$userId   = (int)($_SESSION['user_id'] ?? 0);
$userName = (string)(currentUser()['full_name'] ?? 'system');

$db = null;

try {
    $db = getMySQLConn();

    // ดึงชื่อแพทย์จากฐานข้อมูลฝั่งเซิร์ฟเวอร์เสมอเมื่อระบุ doctor_id
    $docStmt = $db->prepare('SELECT doctor_name FROM doctors WHERE id = ? LIMIT 1');
    $docStmt->execute([$doctorId]);
    $docRow = $docStmt->fetch(PDO::FETCH_ASSOC);
    if ($docRow && !empty($docRow['doctor_name'])) {
        $doctorNameText = (string)$docRow['doctor_name'];
    }

    // ดึงข้อมูลวันที่เดิมทั้งหมดเมื่อเป็นการอัปเดต เพื่อไม่ให้เขียนทับด้วย NULL
    $oldData = [];
    if ($existingId > 0) {
        $stmtOld = $db->prepare(
            'SELECT
                admit_date,
                discharge_date,
                discharge_month,
                discharge_year,
                chart_received_date,
                sent_to_doctor_date,
                doctor_received_date,
                sent_to_audit_date,
                audit_received_date,
                doctor_deadline,
                audit_deadline
             FROM chart_tracking
             WHERE id = ?
             LIMIT 1'
        );
        $stmtOld->execute([$existingId]);
        $fetched = $stmtOld->fetch(PDO::FETCH_ASSOC);
        if (!$fetched) {
            jsonError('ไม่พบรายการชาร์ทที่ต้องการอัปเดต', 404);
        }
        $oldData = $fetched;
    } else {
        // ป้องกันการสร้าง AN ซ้ำ
        $dupStmt = $db->prepare('SELECT id FROM chart_tracking WHERE an = ? LIMIT 1');
        $dupStmt->execute([$an]);
        if ($dupStmt->fetch(PDO::FETCH_ASSOC)) {
            jsonError('พบเลข AN นี้ในระบบแล้ว กรุณาค้นหาและอัปเดตรายการเดิม', 409);
        }
    }

    // ผสานวันที่จากฟอร์มกับค่าเดิม (รักษาค่าเดิมหากไม่ได้ส่งมาใหม่)
    if ($admitDate === '' && !empty($oldData['admit_date'])) {
        $admitDate = substr((string)$oldData['admit_date'], 0, 10);
    }
    if ($dischargeDate === '' && !empty($oldData['discharge_date'])) {
        $dischargeDate = substr((string)$oldData['discharge_date'], 0, 10);
    }
    if ($chartReceivedDate === '' && !empty($oldData['chart_received_date'])) {
        $chartReceivedDate = substr((string)$oldData['chart_received_date'], 0, 10);
    }
    if ($sentToDoctorDate === '' && !empty($oldData['sent_to_doctor_date'])) {
        $sentToDoctorDate = substr((string)$oldData['sent_to_doctor_date'], 0, 10);
    }
    if ($doctorReceivedDate === '' && !empty($oldData['doctor_received_date'])) {
        $doctorReceivedDate = substr((string)$oldData['doctor_received_date'], 0, 10);
    }
    if ($sentToAuditDate === '' && !empty($oldData['sent_to_audit_date'])) {
        $sentToAuditDate = substr((string)$oldData['sent_to_audit_date'], 0, 10);
    }
    if ($auditReceivedDate === '' && !empty($oldData['audit_received_date'])) {
        $auditReceivedDate = substr((string)$oldData['audit_received_date'], 0, 10);
    }

    // ================= AUTO SET DATE ตาม action =================
    if ($actionType === 'รับชาร์ท') {
        if ($chartReceivedDate === '') {
            $chartReceivedDate = $actionDate;
        }
    } elseif ($actionType === 'ส่งแพทย์') {
        if ($chartReceivedDate === '') {
            $chartReceivedDate = $actionDate;
        }
        if ($sentToDoctorDate === '') {
            $sentToDoctorDate = $actionDate;
        }
    } elseif ($actionType === 'รับคืนแพทย์') {
        if ($doctorReceivedDate === '') {
            $doctorReceivedDate = $actionDate;
        }
    } elseif ($actionType === 'ส่ง Audit') {
        if ($sentToAuditDate === '') {
            $sentToAuditDate = $actionDate;
        }
    } elseif ($actionType === 'รับคืน Audit') {
        if ($auditReceivedDate === '') {
            $auditReceivedDate = $actionDate;
        }
    }

    if ($chartReceivedDate === '') {
        $chartReceivedDate = $actionDate;
    }

    // ================= AUTO CALC SLA =================
    $dischargeMonth = isset($oldData['discharge_month']) ? (int)$oldData['discharge_month'] : null;
    $dischargeYear  = isset($oldData['discharge_year'])  ? (int)$oldData['discharge_year']  : null;

    if ($dischargeDate !== '' && isValidIsoDate($dischargeDate)) {
        $dt = DateTime::createFromFormat('!Y-m-d', $dischargeDate);
        if ($dt !== false) {
            $dischargeMonth = (int)$dt->format('m');
            $dischargeYear  = (int)$dt->format('Y');
        }
    }

    $doctorDeadline = calcDoctorDeadline($sentToDoctorDate !== '' ? $sentToDoctorDate : null);
    if ($doctorDeadline === null && !empty($oldData['doctor_deadline'])) {
        $doctorDeadline = substr((string)$oldData['doctor_deadline'], 0, 10);
    }
    $doctorOverdue = calcOverdueDays(
        $doctorDeadline,
        $doctorReceivedDate !== '' ? $doctorReceivedDate : null
    );

    $auditDeadline = calcAuditDeadline($sentToAuditDate !== '' ? $sentToAuditDate : null);
    if ($auditDeadline === null && !empty($oldData['audit_deadline'])) {
        $auditDeadline = substr((string)$oldData['audit_deadline'], 0, 10);
    }
    $auditOverdue = calcOverdueDays(
        $auditDeadline,
        $auditReceivedDate !== '' ? $auditReceivedDate : null
    );

    // ================= PERSIST =================
    $db->beginTransaction();

    if ($existingId > 0) {
        $sql = "UPDATE chart_tracking SET
            doctor_id = :doctor_id,
            doctor_name_text = :doctor_name_text,
            chart_status = :chart_status,
            action_type = :action_type,
            note = :note,

            chart_received_date = :chart_received_date,
            sent_to_doctor_date = :sent_to_doctor_date,
            doctor_received_date = :doctor_received_date,
            sent_to_audit_date = :sent_to_audit_date,
            audit_received_date = :audit_received_date,

            discharge_month = :discharge_month,
            discharge_year  = :discharge_year,
            doctor_deadline = :doctor_deadline,
            doctor_overdue_days = :doctor_overdue_days,
            audit_deadline = :audit_deadline,
            audit_overdue_days = :audit_overdue_days,

            updated_by = :updated_by,
            updated_at = NOW()
        WHERE id = :id";

        $stmt = $db->prepare($sql);
        $stmt->execute([
            ':doctor_id'            => $doctorId,
            ':doctor_name_text'     => $doctorNameText,
            ':chart_status'         => $chartStatus,
            ':action_type'          => $actionType,
            ':note'                 => $note,

            ':chart_received_date'  => $chartReceivedDate !== '' ? $chartReceivedDate : null,
            ':sent_to_doctor_date'  => $sentToDoctorDate !== '' ? $sentToDoctorDate : null,
            ':doctor_received_date' => $doctorReceivedDate !== '' ? $doctorReceivedDate : null,
            ':sent_to_audit_date'   => $sentToAuditDate !== '' ? $sentToAuditDate : null,
            ':audit_received_date'  => $auditReceivedDate !== '' ? $auditReceivedDate : null,

            ':discharge_month'      => $dischargeMonth,
            ':discharge_year'       => $dischargeYear,
            ':doctor_deadline'      => $doctorDeadline,
            ':doctor_overdue_days'  => $doctorOverdue,
            ':audit_deadline'       => $auditDeadline,
            ':audit_overdue_days'   => $auditOverdue,

            ':updated_by'           => $userId,
            ':id'                   => $existingId,
        ]);

        $chartId = $existingId;
    } else {
        $sql = "INSERT INTO chart_tracking
        (an, hn, patient_name, admit_date, discharge_date, ward,
         doctor_id, doctor_name_text, chart_status, action_type, note,

         chart_received_date,
         sent_to_doctor_date,
         doctor_received_date,
         sent_to_audit_date,
         audit_received_date,

         discharge_month, discharge_year,
         doctor_deadline, doctor_overdue_days,
         audit_deadline, audit_overdue_days,

         created_by, created_at)
        VALUES
        (:an, :hn, :patient_name, :admit_date, :discharge_date, :ward,
         :doctor_id, :doctor_name_text, :chart_status, :action_type, :note,

         :chart_received_date,
         :sent_to_doctor_date,
         :doctor_received_date,
         :sent_to_audit_date,
         :audit_received_date,

         :discharge_month, :discharge_year,
         :doctor_deadline, :doctor_overdue_days,
         :audit_deadline, :audit_overdue_days,

         :created_by, NOW())";

        $stmt = $db->prepare($sql);
        $stmt->execute([
            ':an'                   => $an,
            ':hn'                   => $hn,
            ':patient_name'         => $patientName,
            ':admit_date'           => $admitDate !== '' ? $admitDate : null,
            ':discharge_date'       => $dischargeDate !== '' ? $dischargeDate : null,
            ':ward'                 => $ward,

            ':doctor_id'            => $doctorId,
            ':doctor_name_text'     => $doctorNameText,
            ':chart_status'         => $chartStatus,
            ':action_type'          => $actionType,
            ':note'                 => $note,

            ':chart_received_date'  => $chartReceivedDate !== '' ? $chartReceivedDate : null,
            ':sent_to_doctor_date'  => $sentToDoctorDate !== '' ? $sentToDoctorDate : null,
            ':doctor_received_date' => $doctorReceivedDate !== '' ? $doctorReceivedDate : null,
            ':sent_to_audit_date'   => $sentToAuditDate !== '' ? $sentToAuditDate : null,
            ':audit_received_date'  => $auditReceivedDate !== '' ? $auditReceivedDate : null,

            ':discharge_month'      => $dischargeMonth,
            ':discharge_year'       => $dischargeYear,
            ':doctor_deadline'      => $doctorDeadline,
            ':doctor_overdue_days'  => $doctorOverdue,
            ':audit_deadline'       => $auditDeadline,
            ':audit_overdue_days'   => $auditOverdue,

            ':created_by'           => $userId,
        ]);

        $chartId = (int)$db->lastInsertId();
    }

    // บันทึก Log แบบปลอดภัย (ไม่ให้ชื่อตาราง log ที่ต่างกันทำให้การบันทึกหลักล้มเหลว)
    try {
        $log = $db->prepare(
            "INSERT INTO chart_tracking_log
             (chart_id, an, action_type, chart_status, action_by, action_by_name, action_at)
             VALUES
             (:chart_id, :an, :action_type, :chart_status, :action_by, :action_by_name, NOW())"
        );
        $log->execute([
            ':chart_id'       => $chartId,
            ':an'             => $an,
            ':action_type'    => $actionType,
            ':chart_status'   => $chartStatus,
            ':action_by'      => $userId,
            ':action_by_name' => $userName,
        ]);
    } catch (\Throwable $logEx) {
        error_log('[chart_save:log] ' . $logEx->getMessage());
    }

    $db->commit();

    echo json_encode([
        'success'  => true,
        'chart_id' => $chartId,
        'message'  => 'บันทึกข้อมูลสำเร็จ',
    ], JSON_UNESCAPED_UNICODE);

} catch (\Throwable $e) {
    if ($db instanceof PDO && $db->inTransaction()) {
        $db->rollBack();
    }
    error_log('[chart_save] ' . $e->getMessage());
    jsonError('ไม่สามารถบันทึกข้อมูลได้ กรุณาลองใหม่อีกครั้ง', 500);
}
