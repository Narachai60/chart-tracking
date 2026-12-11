<?php
require_once '../config/database.php';
requireLogin();

header('Content-Type: application/json; charset=utf-8');

// ================= INPUT =================
$an            = trim($_POST['an'] ?? '');
$hn            = trim($_POST['hn'] ?? '');
$patientName   = trim($_POST['patient_name'] ?? '');
$admitDate     = trim($_POST['admit_date'] ?? '');
$dischargeDate = trim($_POST['discharge_date'] ?? '');
$ward          = trim($_POST['ward'] ?? '');

$doctorId       = intval($_POST['doctor_id'] ?? 0);
$doctorNameText = trim($_POST['doctor_name_text'] ?? '');

$chartStatus = trim($_POST['chart_status'] ?? '');
$actionType  = trim($_POST['action_type'] ?? '');
$actionDate  = trim($_POST['action_date'] ?? date('Y-m-d'));

$note       = trim($_POST['note'] ?? '');
$existingId = intval($_POST['existing_id'] ?? 0);

// dates จาก form
$chartReceivedDate  = trim($_POST['chart_received_date'] ?? '');
$sentToDoctorDate   = trim($_POST['sent_to_doctor_date'] ?? '');
$doctorReceivedDate = trim($_POST['doctor_received_date'] ?? '');
$sentToAuditDate    = trim($_POST['sent_to_audit_date'] ?? '');
$auditReceivedDate  = trim($_POST['audit_received_date'] ?? '');

// ================= USER =================
$userId   = $_SESSION['user_id'] ?? 0;
$userName = $_SESSION['user_name'] ?? 'system';

try {
    $db = getMySQLConn();
    $db->beginTransaction();

    // ================= AUTO FIX DATE (สำคัญมาก) =================

    // ===== ดึงค่าเดิมก่อน (เฉพาะตอน update) =====
    if ($existingId > 0) {
        $stmtOld = $db->prepare("SELECT chart_received_date FROM chart_tracking WHERE id = ?");
        $stmtOld->execute([$existingId]);
        $oldData = $stmtOld->fetch(PDO::FETCH_ASSOC);

        if (!$chartReceivedDate) {
            $chartReceivedDate = $oldData['chart_received_date'] ?? null;
        }
    }

    // ===== AUTO SET DATE ตาม action =====
    if ($actionType === 'รับชาร์ท') {
        $chartReceivedDate = $chartReceivedDate ?: $actionDate;
    }

if ($actionType === 'ส่งแพทย์') {

    if (empty($chartReceivedDate)) {
        $chartReceivedDate = $actionDate;
    }

    if (empty($sentToDoctorDate)) {
        $sentToDoctorDate = $chartReceivedDate;
    }
}

    if ($actionType === 'รับคืนแพทย์') {
        $doctorReceivedDate = $doctorReceivedDate ?: $actionDate;
    }

    if ($actionType === 'ส่ง Audit') {
       if(!$sentToAuditDate){
 	   $sentToAuditDate = $doctorReceivedDate ?: $actionDate;
	}
    }

    if ($actionType === 'รับคืน Audit') {
        $auditReceivedDate = $auditReceivedDate ?: $actionDate;
    }
if (!$chartReceivedDate) {
    $chartReceivedDate = $actionDate;
}
if (empty($chartReceivedDate)) {
    $chartReceivedDate = $actionDate;
}
    // ================= VALIDATE =================
    if (!$an || !$hn || !$patientName) {
        echo json_encode(['success' => false, 'message' => 'ข้อมูลไม่ครบ']);
        exit;
    }
    if (!$doctorId) {
        echo json_encode(['success' => false, 'message' => 'เลือกแพทย์']);
        exit;
    }

    // ================= AUTO CALC =================
    $dischargeMonth = null;
    $dischargeYear  = null;
    $doctorDeadline = null;
    $doctorOverdue  = null;
    $auditDeadline  = null;
    $auditOverdue   = null;

    // discharge
    if ($dischargeDate) {
        $dt = new DateTime($dischargeDate);
        $dischargeMonth = (int)$dt->format('m');
        $dischargeYear  = (int)$dt->format('Y');
    }

    // doctor
    if ($sentToDoctorDate) {
        $dt = new DateTime($sentToDoctorDate);
        $dt->modify('+7 days');
        $doctorDeadline = $dt->format('Y-m-d');

        if ($doctorReceivedDate) {
            $d1 = new DateTime($doctorDeadline);
            $d2 = new DateTime($doctorReceivedDate);
            $doctorOverdue = ($d2 > $d1) ? $d1->diff($d2)->days : 0;
        }
    }
if (empty($sentToDoctorDate)) {
    $sentToDoctorDate = $chartReceivedDate;
}
    // audit
    if ($sentToAuditDate) {
        $dt = new DateTime($sentToAuditDate);
        $dt->modify('+5 days');
        $auditDeadline = $dt->format('Y-m-d');

        if ($auditReceivedDate) {
            $d1 = new DateTime($auditDeadline);
            $d2 = new DateTime($auditReceivedDate);
            $auditOverdue = ($d2 > $d1) ? $d1->diff($d2)->days : 0;
        }
    }

    if ($existingId > 0) {

        // ===== UPDATE =====
        $sql = "UPDATE chart_tracking SET
            doctor_id = :doctor_id,
            doctor_name_text = :doctor_name_text,
            chart_status = :chart_status,
            action_type = :action_type,
            note = :note,

            chart_received_date = COALESCE(:chart_received_date, chart_received_date),
	    sent_to_doctor_date = COALESCE(:sent_to_doctor_date, sent_to_doctor_date),
	    doctor_received_date = COALESCE(:doctor_received_date, doctor_received_date),
	    sent_to_audit_date = COALESCE(:sent_to_audit_date, doctor_received_date, sent_to_audit_date),
            audit_received_date = COALESCE(:audit_received_date, audit_received_date),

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
            ':doctor_id' => $doctorId,
            ':doctor_name_text' => $doctorNameText,
            ':chart_status' => $chartStatus,
            ':action_type' => $actionType,
            ':note' => $note,

            ':chart_received_date' => $chartReceivedDate ?: null,
            ':sent_to_doctor_date' => $sentToDoctorDate ?: null,
            ':doctor_received_date' => $doctorReceivedDate ?: null,
            ':sent_to_audit_date' => $sentToAuditDate ?: null,
            ':audit_received_date' => $auditReceivedDate ?: null,

            ':discharge_month' => $dischargeMonth,
            ':discharge_year' => $dischargeYear,
            ':doctor_deadline' => $doctorDeadline,
            ':doctor_overdue_days' => $doctorOverdue,
            ':audit_deadline' => $auditDeadline,
            ':audit_overdue_days' => $auditOverdue,

            ':updated_by' => $userId,
            ':id' => $existingId
        ]);

        $chartId = $existingId;

    } else {

        // ===== INSERT =====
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
            ':an' => $an,
            ':hn' => $hn,
            ':patient_name' => $patientName,
            ':admit_date' => $admitDate ?: null,
            ':discharge_date' => $dischargeDate ?: null,
            ':ward' => $ward,

            ':doctor_id' => $doctorId,
            ':doctor_name_text' => $doctorNameText,
            ':chart_status' => $chartStatus,
            ':action_type' => $actionType,
            ':note' => $note,

            ':chart_received_date' => $chartReceivedDate ?: null,
	    ':sent_to_doctor_date' => $sentToDoctorDate ?: $chartReceivedDate ?: null,
            ':doctor_received_date' => $doctorReceivedDate ?: null,
            ':sent_to_audit_date' => $sentToAuditDate ?: $doctorReceivedDate ?: null,
            ':audit_received_date' => $auditReceivedDate ?: null,

            ':discharge_month' => $dischargeMonth,
            ':discharge_year' => $dischargeYear,
            ':doctor_deadline' => $doctorDeadline,
            ':doctor_overdue_days' => $doctorOverdue,
            ':audit_deadline' => $auditDeadline,
            ':audit_overdue_days' => $auditOverdue,

            ':created_by' => $userId
        ]);

        $chartId = $db->lastInsertId();
    }

    // ===== LOG =====
    $log = $db->prepare("
        INSERT INTO chart_tracking_log
        (chart_id, an, action_type, chart_status, action_by, action_by_name, action_at)
        VALUES
        (:chart_id, :an, :action_type, :chart_status, :action_by, :action_by_name, NOW())
    ");

    $log->execute([
        ':chart_id' => $chartId,
        ':an' => $an,
        ':action_type' => $actionType,
        ':chart_status' => $chartStatus,
        ':action_by' => $userId,
        ':action_by_name' => $userName
    ]);

    $db->commit();
    echo json_encode(['success' => true]);

} catch (PDOException $e) {
    if (isset($db)) $db->rollBack();
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
