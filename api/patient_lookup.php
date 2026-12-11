<?php
// api/patient_lookup.php - ค้นหาข้อมูลผู้ป่วยในจาก HIS (PostgreSQL) และสถานะเดิมใน MySQL
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/app_helpers.php';

requireApiLogin();
header('Content-Type: application/json; charset=utf-8');

$code = trim((string)($_GET['code'] ?? ''));
if ($code === '') {
    jsonError('กรุณาระบุรหัส AN หรือ HN', 400);
}

try {
    if (!function_exists('getPGConn') || !function_exists('getMySQLConn')) {
        throw new RuntimeException('Database connection functions missing.');
    }

    $pg    = getPGConn();
    $mysql = getMySQLConn();

    // ค้นหาจาก AN โดยตรงจาก an_stat (ไม่ต้อง join ovst)
    $sqlAn = "
        SELECT
            a.an,
            a.hn,
            a.regdate AS admit_date,
            a.dchdate AS discharge_date,
            w.name AS ward_name,
            d.name AS doctor_name,
            p.pname AS title,
            p.fname AS first_name,
            p.lname AS last_name,
            p.pname || p.fname || ' ' || p.lname AS patient_name,
            p.birthday AS dob,
            p.mobile_phone_number AS phone
        FROM an_stat a
        LEFT JOIN ipt ON ipt.an = a.an
        LEFT JOIN ward w ON a.ward = w.ward
        LEFT JOIN ipt_doctor_list ON ipt_doctor_list.an = a.an AND ipt_doctor_list.ipt_doctor_type_id = 1
        LEFT JOIN doctor d ON ipt_doctor_list.doctor = d.code
        LEFT JOIN patient p ON a.hn = p.hn
        WHERE a.an = ?
        LIMIT 1
    ";

    $stmt = $pg->prepare($sqlAn);
    $stmt->execute([$code]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    // ถ้าไม่พบ AN ให้ลองค้นจาก HN (เอาครั้งล่าสุด)
    if (!$row) {
        $sqlHn = "
            SELECT
                a.an,
                a.hn,
                a.regdate AS admit_date,
                a.dchdate AS discharge_date,
                w.name AS ward_name,
                d.name AS doctor_name,
                p.pname AS title,
                p.fname AS first_name,
                p.lname AS last_name,
                p.pname || p.fname || ' ' || p.lname AS patient_name,
                p.birthday AS dob,
                p.mobile_phone_number AS phone
            FROM an_stat a
            LEFT JOIN ipt ON ipt.an = a.an
            LEFT JOIN ward w ON a.ward = w.ward
            LEFT JOIN ipt_doctor_list ON ipt_doctor_list.an = a.an AND ipt_doctor_list.ipt_doctor_type_id = 1
            LEFT JOIN doctor d ON ipt_doctor_list.doctor = d.code
            LEFT JOIN patient p ON a.hn = p.hn
            WHERE a.hn = ?
            ORDER BY a.regdate DESC
            LIMIT 1
        ";
        $stmt2 = $pg->prepare($sqlHn);
        $stmt2->execute([$code]);
        $row = $stmt2->fetch(PDO::FETCH_ASSOC);
    }

    if (!$row) {
        jsonError("ไม่พบข้อมูลในระบบ HIS (AN/HN: {$code})", 404);
    }

    // ค้นข้อมูลชาร์ทเดิมจาก MySQL
    $existing = null;
    try {
        $existingStmt = $mysql->prepare('SELECT id, chart_status FROM chart_tracking WHERE an = ? LIMIT 1');
        $existingStmt->execute([$row['an']]);
        $existing = $existingStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (\Throwable $ex) {
        error_log('[patient_lookup:mysql] ' . $ex->getMessage());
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
            'existing_chart' => $existing,
        ],
    ], JSON_UNESCAPED_UNICODE);

} catch (\Throwable $e) {
    error_log('[patient_lookup] ' . $e->getMessage());
    jsonError('ไม่สามารถค้นหาข้อมูลผู้ป่วยได้ กรุณาลองใหม่อีกครั้ง', 500);
}
