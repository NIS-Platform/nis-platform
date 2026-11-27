<?php
/**
 * ============================================================================
 * منصة نظم المعلومات — Session Security, CSRF, 4-Role Guards & Multi-Device Tracker
 * ============================================================================
 */

if (!defined('NIS_APP')) { http_response_code(403); exit('Forbidden'); }

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/permissions.php';

function nis_start_session(): void {
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        @ini_set('session.use_strict_mode', '1');
        @ini_set('session.use_only_cookies', '1');
        @ini_set('session.use_trans_sid', '0');
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
    if (!isset($_SESSION['nis_csrf_scopes']) || !is_array($_SESSION['nis_csrf_scopes'])) {
        $_SESSION['nis_csrf_scopes'] = [];
    }
    if (function_exists('nis_session_wire_key')) {
        nis_session_wire_key();
    }
}

/**
 * Release the PHP session file lock early for read-only GET requests so parallel tabs/requests never queue up.
 */
function nis_session_readonly_release(): void {
    if (session_status() === PHP_SESSION_ACTIVE) {
        @session_write_close();
    }
}

function nis_csrf_token(string $scope = 'global'): string {
    nis_start_session();
    if (empty($_SESSION['nis_csrf_scopes'][$scope]['current'])) {
        $_SESSION['nis_csrf_scopes'][$scope] = [
            'current' => bin2hex(random_bytes(24)),
            'prev'    => '',
        ];
    }
    return (string)$_SESSION['nis_csrf_scopes'][$scope]['current'];
}

function nis_rotate_session(string $scope = 'global'): string {
    nis_start_session();
    // Only regenerate PHP session ID when NO other portal is currently authenticated in another tab,
    // and never delete the old session file immediately (false) so simultaneous 4-tab use never drops!
    $activePortals = 0;
    foreach (['nis_student', 'nis_leader', 'nis_teacher', 'nis_ceo', 'nis_ceo_recovery', 'nis_sovereign_keyring'] as $bk) {
        if (!empty($_SESSION[$bk])) $activePortals++;
    }
    if ($activePortals === 0 && !headers_sent()) {
        session_regenerate_id(false);
    }

    // Rotate ONLY this portal's CSRF token while keeping previous token valid for in-flight same-portal tabs!
    $old = (string)($_SESSION['nis_csrf_scopes'][$scope]['current'] ?? '');
    $new = bin2hex(random_bytes(24));
    $_SESSION['nis_csrf_scopes'][$scope] = [
        'current' => $new,
        'prev'    => $old,
    ];
    return $new;
}

function nis_invalidate_csrf(string $scope = 'global'): string {
    nis_start_session();
    $fresh = bin2hex(random_bytes(24));
    $_SESSION['nis_csrf_scopes'][$scope] = [
        'current' => $fresh,
        'prev'    => '',
    ];
    return $fresh;
}

function nis_require_csrf(string $scope = 'global'): void {
    if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
        nis_json_err('طريقة الطلب غير مسموح بها (POST فقط).', 405);
    }
    nis_start_session();
    $hdr = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? '');
    $cur = (string)($_SESSION['nis_csrf_scopes'][$scope]['current'] ?? '');
    $prv = (string)($_SESSION['nis_csrf_scopes'][$scope]['prev'] ?? '');

    $valid = is_string($hdr) && $hdr !== '' && (
        ($cur !== '' && hash_equals($cur, $hdr)) ||
        ($prv !== '' && hash_equals($prv, $hdr))
    );
    if (!$valid) {
        nis_json_err('انتهت صلاحية الجلسة الأمنية (CSRF). أعد تحميل الصفحة وحاول مجدداً.', 403);
    }
}

// ----------------------------------------------------------------------------
// Student Session & Multi-Device Tracker
// ----------------------------------------------------------------------------
function nis_current_student(PDO $pdo): ?array {
    nis_start_session();
    $sid = (int)($_SESSION['nis_student']['id'] ?? 0);
    if ($sid <= 0) return null;

    // Session Epoch Kill-Switch check (allows instant global sign-out from Recovery Vault)
    $settings = nis_get_settings($pdo);
    $curEpoch = (string)($settings['epoch_student'] ?? '1');
    $sessEpoch = (string)($_SESSION['nis_student']['epoch'] ?? '1');
    if (!hash_equals($curEpoch, $sessEpoch)) {
        unset($_SESSION['nis_student']);
        return null;
    }

    $stmt = $pdo->prepare(
        "SELECT s.*, g.group_code, g.group_name, COALESCE(g.is_default, 1) AS group_is_default
         FROM edu_students s
         LEFT JOIN edu_groups g ON g.id = s.group_id
         WHERE s.id = :id LIMIT 1"
    );
    $stmt->execute([':id' => $sid]);
    $row = $stmt->fetch();
    if (!$row || $row['status'] === 'banned') {
        unset($_SESSION['nis_student']);
        return null;
    }
    $row['role'] = 'student';
    return $row;
}

function nis_require_student(PDO $pdo): array {
    $st = nis_current_student($pdo);
    if (!$st) {
        nis_json_err('يرجى تسجيل الدخول كطالب أولاً.', 401);
    }
    return $st;
}

function nis_track_student_device(PDO $pdo, int $studentId, string $clientFp = '', string $clientHw = '', string $hwSummary = ''): void {
    $net = nis_resolve_network_identity($clientHw);
    $ua = $net['user_agent'];
    $ip = $net['socket_ip'];
    $realIp = $net['real_ip'];
    $hwId = $net['hardware_id'];

    // Combine persistent browser cookie/fingerprint + UA family to identify unique devices accurately
    $cookieTok = $_COOKIE['nis_dev_id'] ?? '';
    if (!preg_match('/^[a-f0-9]{24,64}$/', (string)$cookieTok)) {
        $cookieTok = ($clientFp !== '' && preg_match('/^[a-zA-Z0-9_-]{12,64}$/', $clientFp))
            ? hash('sha256', $clientFp)
            : bin2hex(random_bytes(16));
        if (!headers_sent()) {
            $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
            setcookie('nis_dev_id', $cookieTok, [
                'expires'  => time() + 86400 * 365,
                'path'     => '/',
                'secure'   => $isHttps,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
    }

    $deviceHash = substr(hash('sha256', $cookieTok . '|' . ($clientFp ?: $ua)), 0, 64);
    $cleanSummary = preg_replace('/[^\w\s•x.\-]/u', '', mb_substr($hwSummary, 0, 60, 'UTF-8'));
    $label = mb_substr($net['device_label'] . ($cleanSummary !== '' ? (' • ' . $cleanSummary) : ''), 0, 155, 'UTF-8');
    $now = date('Y-m-d H:i:s');

    $stmt = $pdo->prepare(
        "INSERT INTO edu_student_devices (student_id, device_hash, device_label, user_agent, ip_address, real_ip, hardware_id, login_count, first_seen_at, last_seen_at)
         VALUES (:sid, :dh, :dl, :ua, :ip, :rip, :hw, 1, :t1, :t2)
         ON DUPLICATE KEY UPDATE
           device_label = VALUES(device_label),
           user_agent   = VALUES(user_agent),
           ip_address   = VALUES(ip_address),
           real_ip      = VALUES(real_ip),
           hardware_id  = VALUES(hardware_id),
           login_count  = login_count + 1,
           last_seen_at = VALUES(last_seen_at)"
    );
    $stmt->execute([
        ':sid' => $studentId,
        ':dh'  => $deviceHash,
        ':dl'  => $label,
        ':ua'  => $ua,
        ':ip'  => $ip,
        ':rip' => $realIp,
        ':hw'  => $hwId,
        ':t1'  => $now,
        ':t2'  => $now,
    ]);
}

// ----------------------------------------------------------------------------
// Leader Session
// ----------------------------------------------------------------------------
function nis_current_leader(PDO $pdo): ?array {
    nis_start_session();
    $lid = (int)($_SESSION['nis_leader']['id'] ?? 0);
    if ($lid <= 0) return null;

    $settings = nis_get_settings($pdo);
    if (!hash_equals((string)($settings['epoch_staff'] ?? '1'), (string)($_SESSION['nis_leader']['epoch'] ?? '1'))) {
        unset($_SESSION['nis_leader']);
        return null;
    }

    $stmt = $pdo->prepare("SELECT * FROM edu_leaders WHERE id = :id AND is_active = 1 LIMIT 1");
    $stmt->execute([':id' => $lid]);
    $row = $stmt->fetch();
    if (!$row) {
        unset($_SESSION['nis_leader']);
        return null;
    }

    $groups = $pdo->prepare(
        "SELECT g.id, g.group_code, g.group_name
         FROM edu_leader_groups lg
         JOIN edu_groups g ON g.id = lg.group_id
         WHERE lg.leader_id = :lid ORDER BY g.id"
    );
    $groups->execute([':lid' => $lid]);
    $row['groups'] = $groups->fetchAll();
    $row['group_ids'] = array_map(fn($g) => (int)$g['id'], $row['groups']);
    $row['permissions'] = nis_decode_permissions($row['permissions_json'] ?? '', 'leader');
    $row['subject_ids'] = nis_get_assigned_subject_ids($pdo, 'leader', $lid, !empty($row['all_subjects']));
    $row['role'] = 'leader';
    unset($row['password_hash']);
    return $row;
}

function nis_require_leader(PDO $pdo): array {
    $l = nis_current_leader($pdo);
    if (!$l) {
        nis_json_err('يرجى تسجيل الدخول كقائد مجموعة أولاً.', 401);
    }
    return $l;
}

// ----------------------------------------------------------------------------
// Teacher Session
// ----------------------------------------------------------------------------
function nis_current_teacher(PDO $pdo): ?array {
    nis_start_session();
    $tid = (int)($_SESSION['nis_teacher']['id'] ?? 0);
    if ($tid <= 0) return null;

    $settings = nis_get_settings($pdo);
    if (!hash_equals((string)($settings['epoch_staff'] ?? '1'), (string)($_SESSION['nis_teacher']['epoch'] ?? '1'))) {
        unset($_SESSION['nis_teacher']);
        return null;
    }

    $stmt = $pdo->prepare("SELECT * FROM edu_teachers WHERE id = :id AND is_active = 1 LIMIT 1");
    $stmt->execute([':id' => $tid]);
    $row = $stmt->fetch();
    if (!$row) {
        unset($_SESSION['nis_teacher']);
        return null;
    }
    $row['permissions'] = nis_decode_permissions($row['permissions_json'] ?? '', 'teacher');
    $row['subject_ids'] = nis_get_assigned_subject_ids($pdo, 'teacher', $tid, !empty($row['all_subjects']));
    $row['role'] = 'teacher';
    unset($row['password_hash']);
    return $row;
}

function nis_require_teacher(PDO $pdo): array {
    $t = nis_current_teacher($pdo);
    if (!$t) {
        nis_json_err('يرجى تسجيل الدخول كمدرس أولاً.', 401);
    }
    return $t;
}

// ----------------------------------------------------------------------------
// CEO Session
// ----------------------------------------------------------------------------
function nis_current_ceo(PDO $pdo): ?array {
    nis_start_session();
    if (empty($_SESSION['nis_ceo']['authenticated'])) return null;
    $settings = nis_get_settings($pdo);
    if (!hash_equals((string)($settings['epoch_ceo'] ?? '1'), (string)($_SESSION['nis_ceo']['epoch'] ?? '1'))) {
        unset($_SESSION['nis_ceo']);
        return null;
    }
    return [
        'id'          => 0,
        'role'        => 'ceo',
        'username'    => $settings['ceo_username'] ?? 'ceo',
        'full_name'   => $settings['ceo_name'] ?? 'المشرف العام (CEO)',
        'permissions' => nis_default_permissions('ceo'),
        'all_subjects'=> 1,
    ];
}

function nis_require_ceo(PDO $pdo): array {
    $c = nis_current_ceo($pdo);
    if (!$c) {
        nis_json_err('غير مصرح — يرجى تسجيل الدخول كمشرف عام (CEO).', 401);
    }
    return $c;
}

// ----------------------------------------------------------------------------
// Dedicated Sovereign Overwatch Session (Configurable Idle Timeout + Epoch)
// ----------------------------------------------------------------------------
function nis_current_ceo_recovery(PDO $pdo): ?array {
    nis_start_session();
    $sess = $_SESSION['nis_ceo_recovery'] ?? null;
    if (empty($sess['authenticated'])) return null;
    $settings = nis_get_settings($pdo);
    $curEpoch = (string)($settings['epoch_recovery'] ?? '1');
    $sessEpoch = (string)($sess['epoch'] ?? '1');
    if (!hash_equals($curEpoch, $sessEpoch)) {
        unset($_SESSION['nis_ceo_recovery']);
        return null;
    }
    $timeout = max(300, min(7200, (int)($settings['recovery_timeout_sec'] ?? 1200)));
    $last = (int)($sess['last_active'] ?? 0);
    if ($last > 0 && (time() - $last) > $timeout) {
        unset($_SESSION['nis_ceo_recovery']);
        return null;
    }
    $_SESSION['nis_ceo_recovery']['last_active'] = time();
    return [
        'id'        => 0,
        'role'      => 'sovereign',
        'username'  => !empty($settings['recovery_username']) ? (string)$settings['recovery_username'] : ($settings['ceo_username'] ?? 'sovereign'),
        'full_name' => 'Sovereign Overwatch (' . ($settings['ceo_name'] ?? 'Admin') . ')',
    ];
}

function nis_require_ceo_recovery(PDO $pdo): array {
    $v = nis_current_ceo_recovery($pdo);
    if (!$v) {
        nis_json_err('يرجى إتمام التحقق الثلاثي للدخول إلى بوابة الإشراف الأعلى.', 401);
    }
    return $v;
}

// ----------------------------------------------------------------------------
// Isolated Root Keyring Gate Session (10-min Idle Timeout + Dedicated Epoch)
// ----------------------------------------------------------------------------
function nis_current_sovereign_keyring(PDO $pdo): ?array {
    nis_start_session();
    $sess = $_SESSION['nis_sovereign_keyring'] ?? null;
    if (empty($sess['authenticated'])) return null;
    $settings = nis_get_settings($pdo);
    $curEpoch = (string)($settings['epoch_keyring'] ?? '1');
    $sessEpoch = (string)($sess['epoch'] ?? '1');
    if (!hash_equals($curEpoch, $sessEpoch)) {
        unset($_SESSION['nis_sovereign_keyring']);
        return null;
    }
    $last = (int)($sess['last_active'] ?? 0);
    if ($last > 0 && (time() - $last) > 600) {
        unset($_SESSION['nis_sovereign_keyring']);
        return null;
    }
    $_SESSION['nis_sovereign_keyring']['last_active'] = time();
    return [
        'id'        => 0,
        'role'      => 'keyring',
        'username'  => !empty($settings['keyring_username']) ? (string)$settings['keyring_username'] : 'sovereign',
        'full_name' => 'Sovereign Root Keyring',
    ];
}

function nis_require_sovereign_keyring(PDO $pdo): array {
    $k = nis_current_sovereign_keyring($pdo);
    if (!$k) {
        nis_json_err('يرجى إتمام المصادقة الرباعية للدخول إلى بوابة المفاتيح المستقلة.', 401);
    }
    return $k;
}

// ----------------------------------------------------------------------------
// Stealth Hidden Portal Slug Resolver
// ----------------------------------------------------------------------------
function nis_resolve_portal_slug(PDO $pdo, string $slug): ?string {
    global $CEO_RECOVERY_SLUG, $SOVEREIGN_KEYRING_SLUG, $DEFAULT_CEO_SLUG, $DEFAULT_TEACHER_SLUG, $DEFAULT_LEADER_SLUG;
    $s = trim($slug);
    if ($s === '') return null;

    $settings     = nis_get_settings($pdo);
    $keyringSlug  = !empty($settings['slug_keyring']) ? (string)$settings['slug_keyring'] : (string)($SOVEREIGN_KEYRING_SLUG ?? 'sovereign-key-nis-7740');
    $recoverySlug = !empty($settings['slug_recovery']) ? (string)$settings['slug_recovery'] : (string)($CEO_RECOVERY_SLUG ?? 'ceo-recovery-nis-9921');
    $ceoSlug      = !empty($settings['slug_ceo']) ? (string)$settings['slug_ceo'] : (string)($DEFAULT_CEO_SLUG ?? '');
    $teacherSlug  = !empty($settings['slug_teacher']) ? (string)$settings['slug_teacher'] : (string)($DEFAULT_TEACHER_SLUG ?? '');
    $leaderSlug   = !empty($settings['slug_leader']) ? (string)$settings['slug_leader'] : (string)($DEFAULT_LEADER_SLUG ?? '');

    if ($keyringSlug !== '' && hash_equals($keyringSlug, $s)) {
        return 'keyring';
    }
    if ($recoverySlug !== '' && hash_equals($recoverySlug, $s)) {
        return 'sovereign';
    }
    if ($ceoSlug !== '' && hash_equals($ceoSlug, $s)) {
        return 'ceo';
    }
    if ($teacherSlug !== '' && hash_equals($teacherSlug, $s)) {
        return 'teacher';
    }
    if ($leaderSlug !== '' && hash_equals($leaderSlug, $s)) {
        return 'leader';
    }
    return null;
}
