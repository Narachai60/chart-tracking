<?php
// ====================================================
// includes/app_helpers.php - Shared Security, SLA, Date & UI Helpers
// ====================================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * HTML-escape output safely in UTF-8.
 *
 * @param mixed $str
 * @return string
 */
function e($str): string {
    return htmlspecialchars((string)($str ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// =================== Request / API Helpers ===================

/**
 * Detect whether the current request expects a JSON/API response.
 */
function isApiRequest(): bool {
    if (function_exists('isAjax') && isAjax()) {
        return true;
    }
    $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
    if (stripos($accept, 'application/json') !== false) {
        return true;
    }
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    return strpos($script, '/api/') !== false;
}

/**
 * Send a clean JSON error response and terminate execution.
 */
function jsonError(string $message, int $status = 400): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    echo json_encode([
        'success' => false,
        'message' => $message,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// =================== CSRF Protection ===================

/**
 * Get or generate the per-session CSRF token.
 */
function csrfToken(): string {
    if (empty($_SESSION['_csrf_token']) || !is_string($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf_token'];
}

/**
 * Render a hidden HTML input containing the CSRF token.
 */
function csrfField(): string {
    return '<input type="hidden" name="_csrf" value="' . e(csrfToken()) . '">';
}

/**
 * Verify a CSRF token from argument, POST `_csrf`, or `X-CSRF-Token` header.
 */
function verifyCsrf(?string $token = null): bool {
    $expected = $_SESSION['_csrf_token'] ?? '';
    if (!is_string($expected) || $expected === '') {
        return false;
    }
    if ($token === null) {
        if (isset($_POST['_csrf']) && is_string($_POST['_csrf'])) {
            $token = $_POST['_csrf'];
        } elseif (isset($_SERVER['HTTP_X_CSRF_TOKEN']) && is_string($_SERVER['HTTP_X_CSRF_TOKEN'])) {
            $token = $_SERVER['HTTP_X_CSRF_TOKEN'];
        }
    }
    if (!is_string($token) || $token === '') {
        return false;
    }
    return hash_equals($expected, $token);
}

/**
 * Enforce valid CSRF token; returns 403 JSON on API/AJAX or 403 message on HTML.
 */
function requireCsrf(bool $isApi = false): void {
    if (!verifyCsrf()) {
        if ($isApi || isApiRequest()) {
            jsonError('Invalid CSRF token', 403);
        }
        http_response_code(403);
        header('Content-Type: text/html; charset=utf-8');
        die('403 Forbidden: เซสชันหมดอายุหรือไม่ถูกต้อง กรุณารีเฟรชหน้าแล้วลองใหม่');
    }
}

// =================== Auth & Role Guards ===================

/**
 * Require an authenticated session for API endpoints.
 * Always responds with HTTP 401 JSON (never redirects to HTML login) and disables caching.
 */
function requireApiLogin(): void {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    if (empty($_SESSION['user_id'])) {
        jsonError('Unauthorized: กรุณาเข้าสู่ระบบใหม่อีกครั้ง', 401);
    }
}

/**
 * Check if the current user has the read-only viewer role.
 */
function isViewer(): bool {
    $role = $_SESSION['user']['role'] ?? '';
    return $role === 'viewer';
}

/**
 * Require write permissions (`admin` or `staff`). Blocks `viewer` and unknown roles with 403.
 */
function requireWriteRole(bool $isApi = false): void {
    $role = $_SESSION['user']['role'] ?? '';
    if (!in_array($role, ['admin', 'staff'], true)) {
        if ($isApi || isApiRequest()) {
            jsonError('ไม่มีสิทธิ์ดำเนินการนี้', 403);
        }
        http_response_code(403);
        header('Content-Type: text/html; charset=utf-8');
        die('403 Forbidden: บัญชีของคุณไม่มีสิทธิ์แก้ไขหรือบันทึกข้อมูล');
    }
}

// =================== Date Validation & SLA Calculations ===================

/**
 * Strict ISO date (`YYYY-MM-DD`) validation.
 */
function isValidIsoDate(?string $date): bool {
    if ($date === null) {
        return false;
    }
    $trimmed = trim($date);
    if ($trimmed === '') {
        return false;
    }
    $dt = DateTime::createFromFormat('!Y-m-d', $trimmed);
    return $dt !== false && $dt->format('Y-m-d') === $trimmed;
}

/**
 * Doctor SLA deadline: `sent_to_doctor_date + 7 days`.
 */
function calcDoctorDeadline(?string $sentToDoctorDate): ?string {
    if (!isValidIsoDate($sentToDoctorDate)) {
        return null;
    }
    $dt = DateTime::createFromFormat('!Y-m-d', trim((string)$sentToDoctorDate));
    if ($dt === false) {
        return null;
    }
    $dt->modify('+7 days');
    return $dt->format('Y-m-d');
}

/**
 * Audit SLA deadline: `sent_to_audit_date + 5 days`.
 */
function calcAuditDeadline(?string $sentToAuditDate): ?string {
    if (!isValidIsoDate($sentToAuditDate)) {
        return null;
    }
    $dt = DateTime::createFromFormat('!Y-m-d', trim((string)$sentToAuditDate));
    if ($dt === false) {
        return null;
    }
    $dt->modify('+5 days');
    return $dt->format('Y-m-d');
}

/**
 * Calculate overdue days between deadline and received date.
 * Positive = overdue days, 0 = on deadline, negative = early days.
 * Returns null if either date is empty or invalid.
 */
function calcOverdueDays(?string $deadline, ?string $receivedDate): ?int {
    if (!isValidIsoDate($deadline) || !isValidIsoDate($receivedDate)) {
        return null;
    }
    $dl = DateTime::createFromFormat('!Y-m-d', trim((string)$deadline));
    $rd = DateTime::createFromFormat('!Y-m-d', trim((string)$receivedDate));
    if ($dl === false || $rd === false) {
        return null;
    }
    return (int)$dl->diff($rd)->format('%r%a');
}

// =================== Thai Buddhist Era (BE) Date Helpers ===================

/**
 * Convert a Thai BE year (>= 2400) to CE; leave CE years unchanged.
 */
function beToCeYear(int $year): int {
    return $year >= 2400 ? $year - 543 : $year;
}

/**
 * Convert a CE year (< 2400) to Thai BE; leave BE years unchanged.
 */
function ceToBeYear(int $year): int {
    return $year < 2400 ? $year + 543 : $year;
}

/**
 * Format an ISO date (`YYYY-MM-DD` or `YYYY-MM-DD HH:MM:SS`) as Thai BE `dd/mm/YYYY`.
 */
function formatThaiDate(?string $isoDate, string $empty = '-'): string {
    if ($isoDate === null) {
        return $empty;
    }
    $trimmed = trim($isoDate);
    if ($trimmed === '') {
        return $empty;
    }
    $datePart = substr($trimmed, 0, 10);
    if (!isValidIsoDate($datePart)) {
        $ts = strtotime($trimmed);
        if ($ts === false) {
            return $empty;
        }
        $day   = date('d', $ts);
        $month = date('m', $ts);
        $year  = ceToBeYear((int)date('Y', $ts));
        return "{$day}/{$month}/{$year}";
    }
    $parts = explode('-', $datePart);
    $yearBe = ceToBeYear((int)$parts[0]);
    return "{$parts[2]}/{$parts[1]}/{$yearBe}";
}

/**
 * Format a Unix timestamp (default: now) as full Thai date, e.g. `วันศุกร์ที่ 11 ธันวาคม พ.ศ. 2569`.
 */
function formatThaiFullDate(?int $ts = null): string {
    $ts = $ts ?? time();
    $days = ['อาทิตย์', 'จันทร์', 'อังคาร', 'พุธ', 'พฤหัสบดี', 'ศุกร์', 'เสาร์'];
    $months = [
        1  => 'มกราคม',
        2  => 'กุมภาพันธ์',
        3  => 'มีนาคม',
        4  => 'เมษายน',
        5  => 'พฤษภาคม',
        6  => 'มิถุนายน',
        7  => 'กรกฎาคม',
        8  => 'สิงหาคม',
        9  => 'กันยายน',
        10 => 'ตุลาคม',
        11 => 'พฤศจิกายน',
        12 => 'ธันวาคม',
    ];
    $dayName   = $days[(int)date('w', $ts)] ?? '';
    $dayNum    = (int)date('j', $ts);
    $monthName = $months[(int)date('n', $ts)] ?? '';
    $yearBe    = ceToBeYear((int)date('Y', $ts));
    return "วัน{$dayName}ที่ {$dayNum} {$monthName} พ.ศ. {$yearBe}";
}

// =================== UI Helpers ===================

/**
 * Map internal role identifier to Thai display label.
 */
function roleLabelTh(?string $role): string {
    $map = [
        'admin'  => 'ผู้ดูแลระบบ',
        'staff'  => 'เจ้าหน้าที่',
        'viewer' => 'ผู้ดูรายงาน',
    ];
    $key = strtolower(trim((string)($role ?? '')));
    if (isset($map[$key])) {
        return $map[$key];
    }
    return $role !== null && trim($role) !== '' ? trim($role) : '-';
}

/**
 * Return unified soft-tinted `.status-pill` CSS classes for a chart status.
 */
function statusBadgeClass(?string $status): string {
    $map = [
        'รอดำเนินการ'       => 'status-pill status-pending',
        'ส่งแพทย์แล้ว'      => 'status-pill status-sent-doc',
        'รับชาร์ทคืน'       => 'status-pill status-returned-doc',
        'ส่ง Audit แล้ว'    => 'status-pill status-sent-audit',
        'รอส่งเคลม'         => 'status-pill status-wait-claim',
        'ส่งเคลมแล้ว'       => 'status-pill status-claimed',
        'เสร็จสิ้นกระบวนการ' => 'status-pill status-done',
    ];
    $key = trim((string)($status ?? ''));
    return $map[$key] ?? 'status-pill status-default';
}

/**
 * Render an escaped HTML status pill badge.
 */
function statusBadgeHtml(?string $status): string {
    $label = trim((string)($status ?? ''));
    $cls = statusBadgeClass($label);
    return '<span class="' . e($cls) . '">' . e($label !== '' ? $label : '-') . '</span>';
}
