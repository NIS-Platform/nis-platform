<?php
/**
 * ============================================================================
 * منصة نظم المعلومات — Stealth Hidden Portal Router (V3 Hardened + No-Referrer)
 * ============================================================================
 */
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/crypto_vault.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/geo_vpn_guard.php';

nis_enable_gzip();
nis_start_session();
nis_send_security_headers(true);

// Canonicalize gate.php/?portal=... -> gate.php?portal=... so relative asset paths resolve cleanly!
if (!empty($_SERVER['PATH_INFO']) || preg_match('#/gate\.php/#i', (string)($_SERVER['REQUEST_URI'] ?? ''))) {
    $scriptUrl = preg_replace('#/gate\.php.*$#i', '/gate.php', (string)($_SERVER['SCRIPT_NAME'] ?? '/gate.php'));
    $qs = (string)($_SERVER['QUERY_STRING'] ?? '');
    header('Location: ' . $scriptUrl . ($qs !== '' ? ('?' . $qs) : ''), true, 302);
    exit;
}

$slug = trim(nis_str($_GET['portal'] ?? ($_GET['p'] ?? '')));
$portalToken = trim(nis_str($_GET['token'] ?? ''));
$usedEncryptedToken = false;
if ($slug === '' && $portalToken !== '' && function_exists('nis_decrypt_portal_token')) {
    $slug = nis_decrypt_portal_token($portalToken);
    $usedEncryptedToken = true;
}

// Allow Sovereign Overwatch & Root Keyring through even when Database Seal is set to Closed
if ($slug !== '' && function_exists('nis_seal_matches_sovereign_slug') && nis_seal_matches_sovereign_slug($slug)) {
    if (!defined('NIS_SOVEREIGN_DB_BYPASS')) {
        define('NIS_SOVEREIGN_DB_BYPASS', true);
    }
}

$pdo = nis_db();
$portal = nis_resolve_portal_slug($pdo, $slug);

if ($portal !== null && !in_array($portal, ['sovereign', 'keyring'], true)) {
    nis_enforce_portal_seal($portal, false);
}

// Enforce Global IP Firewall, WAF Shield & Egypt-Only Anti-VPN across EVERY portal
nis_enforce_egypt_only($pdo, false, false, $portal ?? 'unknown');

// Record access forensics cleanly with zero role/portal disclosure
if ($portal === 'ceo') {
    $actor = !empty($_SESSION['nis_ceo']) ? 'Authenticated CEO Session' : 'CEO Gate Visitor';
    nis_log_security_event($pdo, 'ceo_portal_visit', 'ceo', 'warn', $actor, [
        'slug_used' => $usedEncryptedToken ? 'TOKEN' : $slug,
        'uri'       => substr((string)($_SERVER['REQUEST_URI'] ?? ''), 0, 180),
    ]);
} elseif ($portal === 'sovereign') {
    $actor = !empty($_SESSION['nis_ceo_recovery']) ? 'Authenticated Sovereign Session' : 'Sovereign Gate Visitor';
    nis_log_security_event($pdo, 'recovery_vault_visit', 'sovereign', 'critical', $actor, [
        'slug_used' => $usedEncryptedToken ? 'TOKEN' : $slug,
    ]);
} elseif ($portal === 'keyring') {
    $actor = !empty($_SESSION['nis_sovereign_keyring']) ? 'Authenticated Keyring Session' : 'Keyring Gate Visitor';
    nis_log_security_event($pdo, 'keyring_gate_visit', 'keyring', 'critical', $actor, [
        'slug_used' => $usedEncryptedToken ? 'TOKEN' : $slug,
    ]);
} elseif ($portal === null && ($slug !== '' || $portalToken !== '')) {
    nis_log_security_event($pdo, 'unknown_portal_probe', 'unknown', 'info', 'Unknown Slug Probe', [
        'slug_tried' => substr($slug !== '' ? $slug : $portalToken, 0, 80),
    ]);
}

if ($portal === null) {
    nis_session_readonly_release();
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="icon" href="data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' viewBox=\'0 0 64 64\'%3E%3Crect width=\'64\' height=\'64\' rx=\'16\' fill=\'%2364748B\'/%3E%3Ctext x=\'32\' y=\'41\' text-anchor=\'middle\' font-family=\'sans-serif\' font-weight=\'800\' font-size=\'22\' fill=\'%23fff\'%3E404%3C/text%3E%3C/svg%3E"><title>404 Not Found</title><style>body{font-family:system-ui,-apple-system,sans-serif;background:#f8fafc;color:#0f172a;display:grid;place-items:center;min-height:100vh;margin:0}main{text-align:center;padding:32px}h1{font-size:4rem;margin:0;line-height:1}p{color:#64748b;margin:12px 0 24px}a{color:#1d63ed;text-decoration:none;font-weight:600}</style></head><body><main><h1>404</h1><p>The page you requested could not be found.</p><a href="index.php">Return Home</a></main></body></html>';
    exit;
}

$settings = nis_get_settings($pdo);
$csrf = nis_csrf_token($portal);

if ($portal === 'ceo') {
    $initialCeo = nis_current_ceo($pdo);
    nis_session_readonly_release();
    require __DIR__ . '/views/ceo_app.php';
} elseif ($portal === 'sovereign') {
    $initialVault = nis_current_ceo_recovery($pdo);
    nis_session_readonly_release();
    require __DIR__ . '/views/ceo_recovery_app.php';
} elseif ($portal === 'keyring') {
    $initialKeyring = nis_current_sovereign_keyring($pdo);
    nis_session_readonly_release();
    require __DIR__ . '/views/sovereign_keyring_app.php';
} elseif ($portal === 'teacher') {
    $initialTeacher = nis_current_teacher($pdo);
    nis_session_readonly_release();
    require __DIR__ . '/views/teacher_app.php';
} elseif ($portal === 'leader') {
    $initialLeader = nis_current_leader($pdo);
    nis_session_readonly_release();
    require __DIR__ . '/views/leader_app.php';
}
