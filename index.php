<?php
/**
 * ============================================================================
 * منصة نظم المعلومات — Student Portal Entry Point (Public + Maintenance Gate)
 * Zero links or hints to staff/admin portals.
 * ============================================================================
 */
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/geo_vpn_guard.php';

nis_enable_gzip();
nis_start_session();
nis_send_security_headers(true);
nis_enforce_portal_seal('student', false);

$pdo = nis_db();
nis_enforce_egypt_only($pdo, false, false, 'student');
$settings = nis_get_settings($pdo);
$csrf = nis_csrf_token('student');
$initialStudent = nis_current_student($pdo);
nis_session_readonly_release();

// Emergency Maintenance Mode Gate (blocks students cleanly while CEO/Staff work normally)
if (($settings['maintenance_mode'] ?? '0') === '1') {
    $nameAr   = $settings['platform_name_ar'] ?? 'منصة نظم المعلومات';
    $msg      = $settings['maintenance_message'] ?? 'المنصة قيد التحديث والصيانة المؤقتة. سنعود قريباً.';
    $defTheme = $settings['default_theme'] ?? 'bright-classroom';
    $v        = NIS_ASSET_VER;
    http_response_code(503);
    header('Retry-After: 600');
    echo '<!DOCTYPE html><html lang="en" dir="ltr" data-theme="' . nis_e($defTheme) . '"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="description" content="Maintenance — ' . nis_e($nameAr) . '"><meta name="theme-color" content="#1D63ED">'
        . '<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' viewBox=\'0 0 64 64\'%3E%3Crect width=\'64\' height=\'64\' rx=\'16\' fill=\'%231D63ED\'/%3E%3Ctext x=\'32\' y=\'41\' text-anchor=\'middle\' font-family=\'sans-serif\' font-weight=\'800\' font-size=\'24\' fill=\'%23fff\'%3ENIS%3C/text%3E%3C/svg%3E">'
        . '<title>Maintenance — ' . nis_e($nameAr) . '</title>'
        . '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>'
        . '<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@600;700;800&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">'
        . '<script src="assets/js/theme_preload.js?v=' . $v . '"></script>'
        . '<link rel="stylesheet" href="assets/css/themes.css?v=' . $v . '"><link rel="stylesheet" href="assets/css/base.css?v=' . $v . '"></head>'
        . '<body style="display:grid;place-items:center;min-height:100vh;padding:20px;">'
        . '<main class="card card-pad" style="max-width:520px;width:100%;text-align:center;padding:34px 26px;">'
        . '<div class="brand-badge" style="width:56px;height:56px;margin:0 auto 14px;font-size:1.15rem;">NIS</div>'
        . '<span class="badge badge-warning" style="margin-bottom:10px;">Maintenance Mode</span>'
        . '<h1 class="bidi-auto" dir="auto" style="margin:0 0 10px;font-size:1.45rem;">' . nis_e($nameAr) . '</h1>'
        . '<p class="bidi-auto" dir="auto" style="color:var(--text-muted);margin:0 0 22px;line-height:1.7;">' . nis_e($msg) . '</p>'
        . '<a href="contact.php" class="btn btn-primary btn-sm">Contact Support</a>'
        . '</main></body></html>';
    exit;
}

require __DIR__ . '/views/student_app.php';
