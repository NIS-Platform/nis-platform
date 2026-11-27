<?php
/**
 * ============================================================================
 * منصة نظم المعلومات — Hardened Authenticated Attachment & Quiz Image Server
 * Enforces strict IDOR checks (students can ONLY access attachments from
 * published subjects & unlocked lectures) + Sandbox CSP headers.
 * ============================================================================
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/geo_vpn_guard.php';

nis_start_session();
nis_send_security_headers(false);
nis_enforce_portal_seal('download', false);
$pdo = nis_db();

$ceo     = nis_current_ceo($pdo);
$teacher = nis_current_teacher($pdo);
$leader  = nis_current_leader($pdo);
$student = nis_current_student($pdo);
nis_enforce_egypt_only($pdo, false, false, $ceo ? 'ceo' : 'download');

$isCeo   = (bool)$ceo;
$isStaff = (bool)($ceo || $teacher || $leader);
nis_session_readonly_release();
if (!$isStaff && !$student) {
    http_response_code(403);
    echo 'Forbidden';
    exit;
}

$uploadsReal = realpath(NIS_UPLOADS_DIR);
if (!$uploadsReal) {
    http_response_code(404);
    exit;
}

// Helper: verify staff (Teacher/Leader) is assigned to this subject; CEO always allowed
function nis_download_staff_allowed(PDO $pdo, ?array $ceo, ?array $teacher, ?array $leader, int $subjectId): bool {
    if ($ceo) return true;
    if ($teacher && nis_can_access_subject($pdo, $teacher, $subjectId)) return true;
    if ($leader && nis_can_access_subject($pdo, $leader, $subjectId)) return true;
    return false;
}

// Quiz question image mode (Strict IDOR verification for Students, Teachers & Leaders)
if (!empty($_GET['qimg'])) {
    $rel = ltrim(str_replace(['..', '\\'], ['', '/'], nis_str($_GET['qimg'])), '/');
    if (strpos($rel, 'quiz_images/') !== 0) {
        http_response_code(403);
        exit;
    }

    if (!$isCeo) {
        $chk = $pdo->prepare(
            "SELECT q.subject_id, q.lecture_id, q.is_published AS quiz_pub, sub.is_published AS sub_pub
             FROM edu_quiz_questions qq
             JOIN edu_quizzes q ON q.id = qq.quiz_id
             JOIN edu_subjects sub ON sub.id = q.subject_id
             WHERE qq.question_image = ?
             LIMIT 1"
        );
        $chk->execute([$rel]);
        $row = $chk->fetch();
        if (!$row) {
            http_response_code(403);
            exit('Forbidden');
        }
        $allowed = false;
        if ($isStaff && nis_download_staff_allowed($pdo, $ceo, $teacher, $leader, (int)$row['subject_id'])) {
            $allowed = true;
        }
        if (!$allowed && $student && !empty($row['quiz_pub']) && !empty($row['sub_pub'])) {
            if (empty($row['lecture_id']) || nis_student_can_access_lecture($pdo, (int)$student['id'], (int)$row['lecture_id'])) {
                $allowed = true;
            }
        }
        if (!$allowed) {
            http_response_code(403);
            exit('Forbidden');
        }
    }

    $full = realpath($uploadsReal . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel));
    if (!$full || strpos($full, $uploadsReal . DIRECTORY_SEPARATOR) !== 0 || !is_file($full)) {
        http_response_code(404);
        exit;
    }
    $ext = strtolower(pathinfo($full, PATHINFO_EXTENSION));
    $mimeMap = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif'];
    header('Content-Type: ' . ($mimeMap[$ext] ?? 'application/octet-stream'));
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: no-referrer');
    header('Cross-Origin-Resource-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
    if ($isHttps) header('Strict-Transport-Security: max-age=31536000; includeSubDomains; preload');
    header("Content-Security-Policy: default-src 'none'; sandbox; frame-ancestors 'none'");
    header('Cache-Control: private, max-age=3600');
    readfile($full);
    exit;
}

// Lecture attachment mode (Strict IDOR check for students!)
$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    http_response_code(404);
    exit;
}

$st = $pdo->prepare(
    "SELECT a.*, sec.subject_id
     FROM edu_attachments a
     JOIN edu_lectures l ON l.id = a.lecture_id
     JOIN edu_sections sec ON sec.id = l.section_id
     WHERE a.id = ? LIMIT 1"
);
$st->execute([$id]);
$att = $st->fetch();
if (!$att) {
    http_response_code(404);
    exit;
}

if (!$isCeo) {
    $allowed = false;
    if ($isStaff && nis_download_staff_allowed($pdo, $ceo, $teacher, $leader, (int)$att['subject_id'])) {
        $allowed = true;
    }
    if (!$allowed && $student && nis_student_can_access_lecture($pdo, (int)$student['id'], (int)$att['lecture_id'])) {
        $allowed = true;
    }
    if (!$allowed) {
        http_response_code(403);
        echo 'Forbidden — Lecture is locked or outside your assigned subjects.';
        exit;
    }
}

$rel = ltrim(str_replace(['..', '\\'], ['', '/'], (string)$att['stored_path']), '/');
$full = realpath($uploadsReal . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel));
if (!$full || strpos($full, $uploadsReal . DIRECTORY_SEPARATOR) !== 0 || !is_file($full)) {
    http_response_code(404);
    exit;
}

$ext = strtolower((string)$att['file_ext']);
$mimeMap = [
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png'  => 'image/png',
    'webp' => 'image/webp',
    'gif'  => 'image/gif',
    'txt'  => 'text/plain; charset=utf-8',
    'pdf'  => 'application/pdf',
];
$mime = $mimeMap[$ext] ?? 'application/octet-stream';
$inline = !empty($_GET['inline']);
$safeDownloadName = preg_replace('/[^\p{Arabic}A-Za-z0-9._ -]+/u', '_', str_replace(["\r", "\n", '"', ';', '\\'], '', (string)$att['original_name'])) ?: ('attachment.' . $ext);

header('Content-Type: ' . $mime);
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('Cross-Origin-Resource-Policy: same-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
if ($isHttps) header('Strict-Transport-Security: max-age=31536000; includeSubDomains; preload');
header("Content-Security-Policy: default-src 'none'; sandbox; frame-ancestors 'none'");
$fSize = (int)filesize($full);
$fMtime = (int)filemtime($full);
$etag = '"' . sha1($full . '|' . $fMtime . '|' . $fSize) . '"';
header('ETag: ' . $etag);
header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $fMtime) . ' GMT');
header('Cache-Control: private, max-age=1800');
header('Content-Length: ' . $fSize);
$ifNoneMatch = trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? ''));
if ($ifNoneMatch === $etag) {
    http_response_code(304);
    exit;
}
if ($inline && in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'txt', 'pdf'], true)) {
    header('Content-Disposition: inline; filename="' . rawurlencode($safeDownloadName) . '"');
} else {
    header('Content-Disposition: attachment; filename="' . rawurlencode($safeDownloadName) . '"');
}
readfile($full);
exit;
