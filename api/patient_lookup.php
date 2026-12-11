<?php
// ปิด error reporting แบบแสดงผลหน้าจอถ้ามันยัง 500 อยู่ เพื่อดู log แทน
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once '../config/database.php';
// ตรวจสอบว่าฟังก์ชัน requireLogin() มีอยู่จริงในไฟล์ database.php หรือไฟล์ที่ถูก include มาหรือไม่
if (function_exists('requireLogin')) {
    requireLogin();
}

header('Content-Type: application/json; charset=utf-8');

$code = trim($_GET['code'] ?? '');
if (!$code) {
    echo json_encode(['success' => false, 'message' => 'กรุณาระบุรหัส AN หรือ HN']);
    exit;
}

try {
    // ตรวจสอบการเชื่อมต่อ
    if (!function_exists('getPGConn') || !function_exists('getMySQLConn')) {
        throw new Exception("Database connection functions missing.");
    }

    $pg = getPGConn();
    $mysql = getMySQLConn();

    // ค้นหาจาก AN ก่อน
    $sql = "
SELECT
                a.an, a.hn, a.regdate as admit_date, a.dchdate as discharge_date,
                w.name as ward_name,
                d.name as doctor_name,
                p.pname as title, p.fname as first_name, p.lname as last_name,
                p.pname || p.fname || ' ' || p.lname as patient_name,
                p.birthday as dob, p.mobile_phone_number as phone
            FROM ovst v 
	        left join ipt on ipt.an = v.an
			 left join an_stat a on v.an = a.an
            LEFT JOIN ward w ON a.ward = w.ward
            LEFT JOIN ipt_doctor_list ON ipt_doctor_list.an = ipt.an  AND ipt_doctor_list.ipt_doctor_type_id = 1 
            LEFT JOIN doctor d ON ipt_doctor_list.doctor = d.code
            LEFT JOIN patient p ON a.hn = p.hn
            WHERE a.an = ? 
            LIMIT 1";
            
    $stmt = $pg->prepare($sql);
    $stmt->execute([$code]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    // ถ้าไม่พบ AN ให้ลองค้นจาก HN (เอาครั้งล่าสุด)
    if (!$row) {
        $sql_hn = "SELECT
                a.an, a.hn, a.regdate as admit_date, a.dchdate as discharge_date,
                w.name as ward_name,
                d.name as doctor_name,
                p.pname as title, p.fname as first_name, p.lname as last_name,
                p.pname || p.fname || ' ' || p.lname as patient_name,
                p.birthday as dob, p.mobile_phone_number as phone
            FROM ovst v 
	        left join ipt on ipt.an = v.an
			 left join an_stat a on v.an = a.an
            LEFT JOIN ward w ON a.ward = w.ward
            LEFT JOIN ipt_doctor_list ON ipt_doctor_list.an = ipt.an  AND ipt_doctor_list.ipt_doctor_type_id = 1 
            LEFT JOIN doctor d ON ipt_doctor_list.doctor = d.code
            LEFT JOIN patient p ON a.hn = p.hn
            WHERE a.hn = ? 
            ORDER BY a.regdate DESC 
            LIMIT 1";
        $stmt2 = $pg->prepare($sql_hn);
        $stmt2->execute([$code]);
        $row = $stmt2->fetch(PDO::FETCH_ASSOC);
    }

    if (!$row) {
        echo json_encode(['success' => false, 'message' => "ไม่พบข้อมูลในระบบ HIS (AN/HN: $code)"]);
        exit;
    }

    // ค้นข้อมูลจาก MySQL
    $existing = null;
    try {
        $existingStmt = $mysql->prepare("SELECT id, chart_status FROM chart_tracking WHERE an = ? LIMIT 1");
        $existingStmt->execute([$row['an']]);
        $existing = $existingStmt->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $ex) {
        // ถ้า MySQL พัง ให้ทำงานต่อได้แต่ไม่มีข้อมูลเดิม
    }

    echo json_encode([
        'success' => true,
        'patient' => [
            'an'             => $row['an'],
            'hn'             => $row['hn'],
            'patient_name'   => $row['patient_name'] ?? 'ไม่ระบุชื่อ',
            'admit_date'     => $row['admit_date'],
            'discharge_date' => $row['discharge_date'],
            'ward'           => $row['ward_name'],
            'doctor_name'    => $row['doctor_name'],
            'existing_chart' => $existing ?: null
        ]
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    http_response_code(500); // บอก browser ว่าพังนะ
    echo json_encode([
        'success' => false,
        'message' => 'Error: ' . $e->getMessage()
    ]);
}
