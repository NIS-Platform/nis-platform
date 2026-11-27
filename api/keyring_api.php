<?php
/**
 * ============================================================================
 * منصة نظم المعلومات — Isolated Root Keyring Gate API
 * Exclusively controls Sovereign Overwatch credentials, 6-digit PIN, slug,
 * fallback policies, timeout & active session epoch. Zero references from
 * regular portals or from Overwatch itself.
 * ============================================================================
 */

define('NIS_SOVEREIGN_DB_BYPASS', true);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/geo_vpn_guard.php';

nis_start_session();
$pdo = nis_db();
nis_enforce_egypt_only($pdo, true, false, 'keyring');

$action = nis_str($_GET['action'] ?? ($_POST['action'] ?? ''));
nis_register_sync_auto_bump($pdo, $action, ['login', 'logout', 'me', 'sync_check', 'status']);

if ($action === 'me') {
    $kr = nis_current_sovereign_keyring($pdo);
    $csrf = nis_csrf_token('keyring');
    $net = nis_resolve_network_identity();
    nis_session_readonly_release();
    nis_json_ok([
        'csrf'        => $csrf,
        'sync_rev'    => nis_sync_rev_get($pdo),
        'keyring'     => $kr,
        'visitor_net' => $net,
    ]);
}

if ($action === 'sync_check') {
    $kr = nis_current_sovereign_keyring($pdo);
    $s = $kr ? nis_get_settings($pdo, true) : [];
    nis_session_readonly_release();
    nis_json_ok([
        'rev'            => nis_sync_rev_get($pdo),
        'authenticated'  => $kr !== null,
        'epoch_recovery' => $s['epoch_recovery'] ?? '1',
    ]);
}

if ($action === 'login') {
    nis_require_csrf('keyring');
    $rlKey = 'keyring_login_' . nis_client_ip();
    $rl = nis_rate_limit_check($pdo, $rlKey, 4, 1800);
    if (!empty($rl['blocked'])) {
        $mins = max(1, (int)ceil($rl['retry_after'] / 60));
        nis_json_err("تم قفل بوابة المفاتيح مؤقتاً بعد 4 محاولات خاطئة. انتظر {$mins} دقيقة.", 429);
    }

    $in = nis_read_input();
    $user      = mb_substr(trim(nis_str($in['username'] ?? '')), 0, 80, 'UTF-8');
    $masterKey = substr(nis_str($in['master_key'] ?? ''), 0, 120);
    $passcode  = substr(nis_str($in['passcode'] ?? ''), 0, 120);
    $pin       = trim(substr(nis_str($in['pin'] ?? ''), 0, 32));
    $hwId      = nis_str($in['hw_id'] ?? '');

    global $CEO_RECOVERY_MASTER_KEY, $CEO_RECOVERY_DEFAULT_PIN, $SOVEREIGN_KEYRING_PASSCODE;
    $settings = nis_get_settings($pdo, true);

    $expUser = !empty($settings['keyring_username']) ? (string)$settings['keyring_username'] : 'sovereign';
    $expMasterHash = (string)($settings['keyring_master_hash'] ?? '');
    $expPassHash = (string)($settings['keyring_passcode_hash'] ?? '');
    $expPinHash = (string)($settings['ceo_recovery_pin_hash'] ?? '');

    $userOk = $user !== '' && hash_equals(strtolower($expUser), strtolower($user));
    $masterOk = ($expMasterHash !== '')
        ? password_verify($masterKey, $expMasterHash)
        : (!empty($CEO_RECOVERY_MASTER_KEY) && hash_equals((string)$CEO_RECOVERY_MASTER_KEY, $masterKey));
    $passOk = ($expPassHash !== '')
        ? password_verify($passcode, $expPassHash)
        : (!empty($SOVEREIGN_KEYRING_PASSCODE) && hash_equals((string)$SOVEREIGN_KEYRING_PASSCODE, $passcode));
    $pinOk = ($expPinHash !== '')
        ? password_verify($pin, $expPinHash)
        : (!empty($CEO_RECOVERY_DEFAULT_PIN) && hash_equals((string)$CEO_RECOVERY_DEFAULT_PIN, $pin));

    if (!$userOk || !$masterOk || !$passOk || !$pinOk) {
        nis_rate_limit_hit($pdo, $rlKey, 1800);
        nis_log_security_event($pdo, 'keyring_login_failed', 'keyring', 'critical', $user ?: 'Unknown', [
            'user_ok'   => $userOk,
            'master_ok' => $masterOk,
            'pass_ok'   => $passOk,
            'pin_ok'    => $pinOk,
        ], $hwId);
        nis_audit($pdo, 'keyring', 0, $user ?: 'Unknown', 'keyring_login_failed', 'security', 0);
        nis_json_err('فشلت المصادقة الرباعية لبوابة المفاتيح المستقلة.', 401);
    }

    nis_rate_limit_clear($pdo, $rlKey);
    $newCsrf = nis_rotate_session('keyring');
    $_SESSION['nis_sovereign_keyring'] = [
        'authenticated' => true,
        'login_at'      => date('Y-m-d H:i:s'),
        'last_active'   => time(),
        'epoch'         => (string)($settings['epoch_keyring'] ?? '1'),
    ];
    nis_log_security_event($pdo, 'keyring_login_success', 'keyring', 'warn', $expUser, ['verified' => '4FA'], $hwId);
    nis_audit($pdo, 'keyring', 0, $expUser, 'keyring_login_success', 'security', 0);

    nis_json_ok([
        'csrf'    => $newCsrf,
        'keyring' => nis_current_sovereign_keyring($pdo),
    ]);
}

if ($action === 'logout') {
    nis_require_csrf('keyring');
    nis_log_security_event($pdo, 'keyring_logout', 'keyring', 'info', 'Root Keyring', []);
    unset($_SESSION['nis_sovereign_keyring']);
    nis_json_ok(['csrf' => nis_invalidate_csrf('keyring')]);
}

$kr = nis_require_sovereign_keyring($pdo);

if ($action === 'status') {
    nis_session_readonly_release();
    $s = nis_get_settings($pdo, true);
    global $CEO_RECOVERY_SLUG, $SOVEREIGN_KEYRING_SLUG;

    $slugRec = !empty($s['slug_recovery']) ? (string)$s['slug_recovery'] : (string)($CEO_RECOVERY_SLUG ?? 'ceo-recovery-nis-9921');
    $slugKey = !empty($s['slug_keyring']) ? (string)$s['slug_keyring'] : (string)($SOVEREIGN_KEYRING_SLUG ?? 'sovereign-key-nis-7740');

    $events = array_map('nis_decrypt_event_row', $pdo->query(
        "SELECT * FROM edu_security_events
         WHERE portal IN ('sovereign','keyring','ceo_recovery') OR event_type LIKE 'recovery_%' OR event_type LIKE 'keyring_%'
         ORDER BY id DESC LIMIT 100"
    )->fetchAll());

    nis_json_ok([
        'recovery' => [
            'recovery_username'         => !empty($s['recovery_username']) ? (string)$s['recovery_username'] : ($s['ceo_username'] ?? 'ceo'),
            'slug_recovery'             => $slugRec,
            'recovery_token'            => nis_encrypt_portal_token($slugRec),
            'has_dedicated_pass'        => !empty($s['recovery_password_hash']),
            'recovery_allow_master_key' => ($s['recovery_allow_master_key'] ?? '1') === '1',
            'recovery_allow_ceo_pass'   => ($s['recovery_allow_ceo_pass'] ?? '1') === '1',
            'recovery_timeout_sec'      => max(300, min(7200, (int)($s['recovery_timeout_sec'] ?? 1200))),
            'vpn_block_recovery_portal' => ($s['vpn_block_recovery_portal'] ?? '0') === '1',
            'epoch_recovery'            => (string)($s['epoch_recovery'] ?? '1'),
        ],
        'keyring' => [
            'keyring_username' => !empty($s['keyring_username']) ? (string)$s['keyring_username'] : 'sovereign',
            'slug_keyring'     => $slugKey,
            'keyring_token'    => nis_encrypt_portal_token($slugKey),
            'epoch_keyring'    => (string)($s['epoch_keyring'] ?? '1'),
        ],
        'visitor_net' => nis_resolve_network_identity(),
        'events'      => $events,
    ]);
}

if ($action === 'save_recovery_credentials') {
    nis_require_csrf('keyring');
    $in = nis_read_input();
    $s = nis_get_settings($pdo, true);
    global $CEO_RECOVERY_SLUG, $SOVEREIGN_KEYRING_SLUG;

    $curSlugRec = !empty($s['slug_recovery']) ? (string)$s['slug_recovery'] : (string)($CEO_RECOVERY_SLUG ?? 'ceo-recovery-nis-9921');
    $curSlugKey = !empty($s['slug_keyring']) ? (string)$s['slug_keyring'] : (string)($SOVEREIGN_KEYRING_SLUG ?? 'sovereign-key-nis-7740');

    $newSlugRec = nis_sanitize_slug(nis_str($in['slug_recovery'] ?? ''));
    if ($newSlugRec === '') {
        nis_json_err('الرابط السري لبوابة الإشراف الأعلى يجب أن يكون بين 3 و60 حرفاً/رقماً إنجليزياً.');
    }

    $takenSlugs = [
        strtolower((string)($s['slug_ceo'] ?? '')),
        strtolower((string)($s['slug_teacher'] ?? '')),
        strtolower((string)($s['slug_leader'] ?? '')),
        strtolower($curSlugKey),
    ];
    if (in_array(strtolower($newSlugRec), $takenSlugs, true)) {
        nis_json_err('الرابط المحدد مستخدم لبوابة أخرى، اختر رابطاً مختلفاً.');
    }

    $recUser = mb_substr(trim(nis_str($in['recovery_username'] ?? '')), 0, 60, 'UTF-8');
    if ($recUser === '') {
        nis_json_err('اسم مستخدم بوابة الإشراف مطلوب.');
    }

    $newRecPass = substr(nis_str($in['new_recovery_password'] ?? ''), 0, 72);
    if ($newRecPass !== '' && strlen($newRecPass) < 6) {
        nis_json_err('كلمة المرور المخصصة لبوابة الإشراف يجب ألا تقل عن 6 أحرف.');
    }

    $newPin = trim(substr(nis_str($in['new_recovery_pin'] ?? ''), 0, 16));
    if ($newPin !== '' && strlen($newPin) < 6) {
        nis_json_err('رمز الـ PIN الجديد يجب ألا يقل عن 6 أرقام/أحرف.');
    }

    $timeoutSec = max(300, min(7200, (int)($in['recovery_timeout_sec'] ?? 1200)));
    $allowMaster = !empty($in['recovery_allow_master_key']) ? '1' : '0';
    $allowCeoPass = !empty($in['recovery_allow_ceo_pass']) ? '1' : '0';
    $vpnBlockRec = !empty($in['vpn_block_recovery_portal']) ? '1' : '0';

    $slugChanged = !hash_equals($curSlugRec, $newSlugRec);
    nis_set_setting($pdo, 'slug_recovery', $newSlugRec);
    nis_set_setting($pdo, 'recovery_username', $recUser);
    nis_set_setting($pdo, 'recovery_allow_master_key', $allowMaster);
    nis_set_setting($pdo, 'recovery_allow_ceo_pass', $allowCeoPass);
    nis_set_setting($pdo, 'recovery_timeout_sec', (string)$timeoutSec);
    nis_set_setting($pdo, 'vpn_block_recovery_portal', $vpnBlockRec);

    if ($newRecPass !== '') {
        nis_set_setting($pdo, 'recovery_password_hash', password_hash($newRecPass, PASSWORD_DEFAULT));
    }
    if ($newPin !== '') {
        nis_set_setting($pdo, 'ceo_recovery_pin_hash', password_hash($newPin, PASSWORD_DEFAULT));
    }

    // Force active Sovereign sessions to re-authenticate whenever credentials/PIN/slug rotate
    $newEpoch = (string)($s['epoch_recovery'] ?? '1');
    if ($newRecPass !== '' || $newPin !== '' || $slugChanged) {
        $newEpoch = (string)round(microtime(true) * 100);
        nis_set_setting($pdo, 'epoch_recovery', $newEpoch);
        unset($_SESSION['nis_ceo_recovery']);
    }

    if (is_file(nis_db_seal_path())) {
        nis_db_seal_write(nis_db_seal_read(), $pdo);
    }

    nis_log_security_event($pdo, 'keyring_recovery_rotated', 'keyring', 'critical', $kr['username'], [
        'slug_changed'  => $slugChanged,
        'pass_changed'  => $newRecPass !== '',
        'pin_changed'   => $newPin !== '',
        'epoch_bumped'  => $newEpoch,
    ]);
    nis_audit($pdo, 'keyring', 0, $kr['username'], 'keyring_save_recovery', 'security', 0, [
        'slug_changed' => $slugChanged,
        'pass_changed' => $newRecPass !== '',
        'pin_changed'  => $newPin !== '',
    ]);

    nis_json_ok([
        'message'        => 'تم تحديث مفاتيح وإعدادات بوابة الإشراف الأعلى بنجاح.',
        'slug_recovery'  => $newSlugRec,
        'recovery_token' => nis_encrypt_portal_token($newSlugRec),
        'epoch_recovery' => $newEpoch,
    ]);
}

if ($action === 'kill_recovery_sessions') {
    nis_require_csrf('keyring');
    $newEpoch = (string)round(microtime(true) * 100);
    nis_set_setting($pdo, 'epoch_recovery', $newEpoch);
    unset($_SESSION['nis_ceo_recovery']);
    nis_log_security_event($pdo, 'keyring_recovery_killed', 'keyring', 'critical', $kr['username'], ['new_epoch' => $newEpoch]);
    nis_audit($pdo, 'keyring', 0, $kr['username'], 'keyring_kill_recovery', 'security', 0, ['epoch' => $newEpoch]);
    nis_json_ok(['message' => 'تم إنهاء جميع جلسات بوابة الإشراف النشطة فوراً.', 'epoch_recovery' => $newEpoch]);
}

if ($action === 'save_keyring_self') {
    nis_require_csrf('keyring');
    $in = nis_read_input();
    $s = nis_get_settings($pdo, true);
    global $CEO_RECOVERY_SLUG;

    $curSlugRec = !empty($s['slug_recovery']) ? (string)$s['slug_recovery'] : (string)($CEO_RECOVERY_SLUG ?? 'ceo-recovery-nis-9921');
    $newSlugKey = nis_sanitize_slug(nis_str($in['slug_keyring'] ?? ''));
    if ($newSlugKey === '') {
        nis_json_err('الرابط السري لبوابة المفاتيح يجب أن يكون بين 3 و60 حرفاً/رقماً إنجليزياً.');
    }

    $taken = [
        strtolower((string)($s['slug_ceo'] ?? '')),
        strtolower((string)($s['slug_teacher'] ?? '')),
        strtolower((string)($s['slug_leader'] ?? '')),
        strtolower($curSlugRec),
    ];
    if (in_array(strtolower($newSlugKey), $taken, true)) {
        nis_json_err('الرابط المحدد مستخدم لبوابة أخرى.');
    }

    $keyUser = mb_substr(trim(nis_str($in['keyring_username'] ?? '')), 0, 60, 'UTF-8');
    if ($keyUser === '') {
        nis_json_err('اسم مستخدم بوابة المفاتيح مطلوب.');
    }

    $newPasscode = substr(nis_str($in['new_passcode'] ?? ''), 0, 120);
    if ($newPasscode !== '' && strlen($newPasscode) < 8) {
        nis_json_err('رمز المرور السري (Passcode) يجب ألا يقل عن 8 أحرف.');
    }
    $newMaster = substr(nis_str($in['new_master_key'] ?? ''), 0, 120);
    if ($newMaster !== '' && strlen($newMaster) < 8) {
        nis_json_err('المفتاح الرئيسي (Master Key) يجب ألا يقل عن 8 أحرف.');
    }

    nis_set_setting($pdo, 'slug_keyring', $newSlugKey);
    nis_set_setting($pdo, 'keyring_username', $keyUser);
    if ($newPasscode !== '') {
        nis_set_setting($pdo, 'keyring_passcode_hash', password_hash($newPasscode, PASSWORD_DEFAULT));
    }
    if ($newMaster !== '') {
        nis_set_setting($pdo, 'keyring_master_hash', password_hash($newMaster, PASSWORD_DEFAULT));
    }

    if (is_file(nis_db_seal_path())) {
        nis_db_seal_write(nis_db_seal_read(), $pdo);
    }

    nis_log_security_event($pdo, 'keyring_self_rotated', 'keyring', 'critical', $keyUser, [
        'passcode_changed' => $newPasscode !== '',
        'master_changed'   => $newMaster !== '',
    ]);
    nis_audit($pdo, 'keyring', 0, $keyUser, 'keyring_self_rotated', 'security', 0);

    nis_json_ok([
        'message'       => 'تم تحديث مفاتيح بوابة المفاتيح المستقلة بنجاح.',
        'slug_keyring'  => $newSlugKey,
        'keyring_token' => nis_encrypt_portal_token($newSlugKey),
    ]);
}

nis_json_err('إجراء غير معروف في بوابة المفاتيح.', 404);
