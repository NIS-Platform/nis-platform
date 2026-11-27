<?php
/**
 * ============================================================================
 * منصة نظم المعلومات — InfinityFree-Safe PDO Database Layer & Zero-Overhead Bootstrapper
 * Uses a lock marker (config/.bootstrapped) once installed so normal traffic
 * runs ZERO redundant SHOW TABLES / COUNT(*) queries per request!
 * ============================================================================
 */

require_once __DIR__ . '/config.php';

// ----------------------------------------------------------------------------
// Sovereign HMAC-Signed Database Seal Layer (Instant DB Close / ReadOnly / Lock)
// Checked BEFORE opening MySQL for all non-sovereign traffic.
// ----------------------------------------------------------------------------
function nis_db_seal_path(): string {
    return __DIR__ . DIRECTORY_SEPARATOR . '.nis_db_seal.json';
}

function nis_db_seal_hmac_key(): string {
    global $NIS_CRYPTO_SECRET, $DB_PASS;
    return hash('sha256', 'nis-db-seal-v9|' . (string)($NIS_CRYPTO_SECRET ?? ($DB_PASS ?? 'nis')), true);
}

function nis_db_seal_read(): array {
    $default = [
        'mode'             => 'open',
        'locked_portals'   => [],
        'message'          => 'المنصة متوقفة مؤقتاً للصيانة والتحديث الإداري. سنعود قريباً.',
        'sovereign_hashes' => [],
        'updated_at'       => '',
    ];
    $path = nis_db_seal_path();
    if (!is_file($path)) {
        return $default;
    }
    $raw = @file_get_contents($path);
    if (!is_string($raw) || $raw === '') {
        return $default;
    }
    $doc = json_decode($raw, true);
    if (!is_array($doc) || empty($doc['sig']) || !isset($doc['payload']) || !is_array($doc['payload'])) {
        return $default;
    }
    $payloadJson = json_encode($doc['payload'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $expected = hash_hmac('sha256', (string)$payloadJson, nis_db_seal_hmac_key());
    if (!hash_equals($expected, (string)$doc['sig'])) {
        return $default;
    }
    $p = $doc['payload'];
    $mode = in_array(($p['mode'] ?? 'open'), ['open', 'readonly', 'closed'], true) ? (string)$p['mode'] : 'open';
    $allowedPortals = ['student', 'teacher', 'leader', 'ceo', 'download'];
    $locked = array_values(array_intersect($allowedPortals, array_map('strval', is_array($p['locked_portals'] ?? null) ? $p['locked_portals'] : [])));
    return [
        'mode'             => $mode,
        'locked_portals'   => $locked,
        'message'          => trim((string)($p['message'] ?? $default['message'])) ?: $default['message'],
        'sovereign_hashes' => array_values(array_filter(array_map('strval', is_array($p['sovereign_hashes'] ?? null) ? $p['sovereign_hashes'] : []))),
        'updated_at'       => (string)($p['updated_at'] ?? ''),
    ];
}

function nis_db_seal_write(array $state, ?PDO $pdo = null): array {
    global $CEO_RECOVERY_SLUG, $SOVEREIGN_KEYRING_SLUG;
    $mode = in_array(($state['mode'] ?? 'open'), ['open', 'readonly', 'closed'], true) ? (string)$state['mode'] : 'open';
    $allowedPortals = ['student', 'teacher', 'leader', 'ceo', 'download'];
    $locked = array_values(array_unique(array_intersect($allowedPortals, array_map('strval', is_array($state['locked_portals'] ?? null) ? $state['locked_portals'] : []))));
    $msg = mb_substr(trim((string)($state['message'] ?? '')), 0, 320, 'UTF-8');
    if ($msg === '') {
        $msg = 'المنصة متوقفة مؤقتاً للصيانة والتحديث الإداري. سنعود قريباً.';
    }

    $path = nis_db_seal_path();
    if ($mode === 'open' && empty($locked)) {
        @unlink($path);
        return [
            'mode'             => 'open',
            'locked_portals'   => [],
            'message'          => $msg,
            'sovereign_hashes' => [],
            'updated_at'       => date('Y-m-d H:i:s'),
        ];
    }

    $hashes = [];
    foreach ([$CEO_RECOVERY_SLUG ?? '', $SOVEREIGN_KEYRING_SLUG ?? ''] as $sl) {
        $sl = trim((string)$sl);
        if ($sl !== '') $hashes[] = hash('sha256', $sl);
    }
    if ($pdo instanceof PDO && function_exists('nis_get_settings')) {
        try {
            $st = nis_get_settings($pdo, true);
            foreach (['slug_recovery', 'slug_keyring'] as $k) {
                $sv = trim((string)($st[$k] ?? ''));
                if ($sv !== '') $hashes[] = hash('sha256', $sv);
            }
        } catch (Throwable $e) {}
    }
    $hashes = array_values(array_unique(array_merge(
        $hashes,
        array_values(array_filter(array_map('strval', is_array($state['sovereign_hashes'] ?? null) ? $state['sovereign_hashes'] : [])))
    )));

    $payload = [
        'mode'             => $mode,
        'locked_portals'   => $locked,
        'message'          => $msg,
        'sovereign_hashes' => $hashes,
        'updated_at'       => date('Y-m-d H:i:s'),
    ];
    $payloadJson = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $doc = [
        'payload' => $payload,
        'sig'     => hash_hmac('sha256', (string)$payloadJson, nis_db_seal_hmac_key()),
    ];
    @file_put_contents($path, json_encode($doc, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    return $payload;
}

function nis_seal_matches_sovereign_slug(string $slug): bool {
    global $CEO_RECOVERY_SLUG, $SOVEREIGN_KEYRING_SLUG;
    $s = trim($slug);
    if ($s === '') return false;
    if (!empty($CEO_RECOVERY_SLUG) && hash_equals((string)$CEO_RECOVERY_SLUG, $s)) return true;
    if (!empty($SOVEREIGN_KEYRING_SLUG) && hash_equals((string)$SOVEREIGN_KEYRING_SLUG, $s)) return true;
    $seal = nis_db_seal_read();
    $h = hash('sha256', $s);
    foreach (($seal['sovereign_hashes'] ?? []) as $knownHash) {
        if ($knownHash !== '' && hash_equals((string)$knownHash, $h)) return true;
    }
    return false;
}

function nis_render_seal_503(string $message, bool $isJson = false): void {
    if (!headers_sent()) {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: no-referrer');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Retry-After: 300');
    }
    http_response_code(503);
    if ($isJson) {
        if (!headers_sent()) {
            header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode([
            'ok'             => false,
            'error'          => $message,
            'maintenance'    => true,
            'service_paused' => true,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $safeMsg = htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $v = defined('NIS_ASSET_VER') ? NIS_ASSET_VER : '9.0';
    if (!headers_sent()) {
        header('Content-Type: text/html; charset=utf-8');
    }
    echo '<!DOCTYPE html><html lang="en" dir="ltr" data-theme="bright-classroom"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>Service Temporarily Unavailable</title>'
        . '<link rel="stylesheet" href="assets/css/themes.css?v=' . $v . '"><link rel="stylesheet" href="assets/css/base.css?v=' . $v . '"></head>'
        . '<body style="display:grid;place-items:center;min-height:100vh;padding:20px;">'
        . '<main class="card card-pad" style="max-width:520px;width:100%;text-align:center;padding:34px 26px;">'
        . '<div class="brand-badge" style="width:56px;height:56px;margin:0 auto 14px;font-size:1.15rem;">NIS</div>'
        . '<span class="badge badge-warning" style="margin-bottom:10px;">HTTP 503 • Service Paused</span>'
        . '<h1 style="margin:0 0 10px;font-size:1.38rem;">Temporarily Unavailable</h1>'
        . '<p class="bidi-auto" dir="auto" style="color:var(--text-muted);margin:0 0 20px;line-height:1.7;">' . $safeMsg . '</p>'
        . '<a href="index.php" class="btn btn-outline btn-sm">↻ Try Again</a>'
        . '</main></body></html>';
    exit;
}

function nis_enforce_portal_seal(string $portal, bool $isApi = false): void {
    if (PHP_SAPI === 'cli' || defined('NIS_SOVEREIGN_DB_BYPASS')) {
        return;
    }
    $seal = nis_db_seal_read();
    $mode = (string)($seal['mode'] ?? 'open');
    $locked = is_array($seal['locked_portals'] ?? null) ? $seal['locked_portals'] : [];
    if ($mode === 'closed' || in_array($portal, $locked, true)) {
        nis_render_seal_503((string)$seal['message'], $isApi);
    }
    if ($mode === 'readonly' && strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
        $act = (string)($_GET['action'] ?? ($_POST['action'] ?? ''));
        if ($act !== 'logout') {
            nis_render_seal_503('المنصة في وضع القراءة فقط مؤقتاً أثناء المراجعة. لا يمكن حفظ تعديلات حالياً.', $isApi);
        }
    }
}

function nis_db(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    if (PHP_SAPI !== 'cli' && !defined('NIS_SOVEREIGN_DB_BYPASS')) {
        $seal = nis_db_seal_read();
        if (($seal['mode'] ?? 'open') === 'closed') {
            $isJson = stripos((string)($_SERVER['SCRIPT_NAME'] ?? ''), '/api/') !== false
                   || stripos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false
                   || stripos((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') !== false;
            nis_render_seal_503((string)$seal['message'], $isJson);
        }
    }

    global $DB_HOST, $DB_PORT, $DB_NAME, $DB_USER, $DB_PASS;

    // InfinityFree quirk: NEVER include ;charset=utf8mb4 inside the PDO DSN
    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s', $DB_HOST, $DB_PORT, $DB_NAME);
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $pdo = new PDO($dsn, $DB_USER, $DB_PASS, $options);
        $pdo->exec("SET NAMES utf8mb4");
    } catch (Throwable $e) {
        if (!headers_sent()) {
            header('X-Content-Type-Options: nosniff');
            header('X-Frame-Options: DENY');
            header('Referrer-Policy: no-referrer');
            header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        }
        http_response_code(503);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok'    => false,
            'error' => 'تعذر الاتصال بقاعدة البيانات. تأكد من إعدادات config/config.php واستيراد sql/schema.sql.',
            'hint'  => 'Database connection failed',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    nis_bootstrap_if_needed($pdo);
    return $pdo;
}

function nis_bootstrap_if_needed(PDO $pdo): void {
    static $checked = false;
    if ($checked) return;
    $checked = true;

    global $DB_NAME;
    $markerFile = __DIR__ . DIRECTORY_SEPARATOR . '.bootstrapped';
    $expectedSig = hash('sha256', $DB_NAME . '|v9.0');

    // Fast path: skip all 6 bootstrap checks on every normal request!
    if (is_file($markerFile) && trim((string)@file_get_contents($markerFile)) === $expectedSig) {
        return;
    }

    require_once NIS_ROOT . '/includes/crypto_vault.php';

    $needsSchema = false;
    try {
        $existsSettings = (bool)$pdo->query("SHOW TABLES LIKE 'edu_settings'")->fetchColumn();
        $existsRate     = (bool)$pdo->query("SHOW TABLES LIKE 'edu_rate_limits'")->fetchColumn();
        if (!$existsSettings || !$existsRate) {
            $needsSchema = true;
        }
    } catch (Throwable $e) {
        $needsSchema = true;
    }

    if ($needsSchema) {
        $schemaFile = NIS_ROOT . DIRECTORY_SEPARATOR . 'sql' . DIRECTORY_SEPARATOR . 'schema.sql';
        if (is_file($schemaFile)) {
            $sql = file_get_contents($schemaFile);
            // Never use /\R/ without /u since 0x85 splits Arabic 'م'!
            $lines = preg_split('/\r\n|\n|\r/', (string)$sql);
            $clean = [];
            foreach ($lines as $line) {
                $t = trim($line);
                if ($t === '' || strpos($t, '--') === 0) continue;
                $clean[] = $line;
            }
            $statements = array_filter(array_map('trim', explode(';', implode("\n", $clean))));
            foreach ($statements as $st) {
                if ($st !== '') {
                    $pdo->exec($st);
                }
            }
        }
    }

    // Idempotent V7.0 schema upgrade for existing live databases (adds IP ban firewall, forensics log & real_ip/hardware_id columns)
    try {
        if (!$pdo->query("SHOW COLUMNS FROM `edu_student_devices` LIKE 'real_ip'")->fetchColumn()) {
            $pdo->exec("ALTER TABLE `edu_student_devices` ADD COLUMN `real_ip` VARCHAR(64) NOT NULL DEFAULT '' AFTER `ip_address`");
        }
        if (!$pdo->query("SHOW COLUMNS FROM `edu_student_devices` LIKE 'hardware_id'")->fetchColumn()) {
            $pdo->exec("ALTER TABLE `edu_student_devices` ADD COLUMN `hardware_id` VARCHAR(80) NOT NULL DEFAULT '' AFTER `real_ip`");
        }
        // V8.0 upgrade: widen youtube_video_id so AES-256-GCM ciphertext (`ENCv1$...`) fits cleanly
        $pdo->exec("ALTER TABLE `edu_lectures` MODIFY COLUMN `youtube_video_id` VARCHAR(255) NOT NULL DEFAULT ''");
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS `edu_ip_bans` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `ip_address` VARCHAR(64) NOT NULL,
                `ban_reason` VARCHAR(255) NOT NULL DEFAULT '',
                `source_portal` VARCHAR(32) NOT NULL DEFAULT 'manual',
                `hardware_id` VARCHAR(80) NOT NULL DEFAULT '',
                `banned_by` VARCHAR(120) NOT NULL DEFAULT 'CEO',
                `hit_count` INT UNSIGNED NOT NULL DEFAULT 0,
                `expires_at` DATETIME NULL,
                `created_at` DATETIME NOT NULL,
                UNIQUE KEY `uk_ban_ip` (`ip_address`),
                KEY `idx_ban_expires` (`expires_at`)
            ) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS `edu_security_events` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `event_type` VARCHAR(50) NOT NULL,
                `portal` VARCHAR(32) NOT NULL DEFAULT '',
                `severity` VARCHAR(16) NOT NULL DEFAULT 'info',
                `actor_label` VARCHAR(160) NOT NULL DEFAULT '',
                `real_ip` VARCHAR(64) NOT NULL DEFAULT '',
                `socket_ip` VARCHAR(64) NOT NULL DEFAULT '',
                `country_code` VARCHAR(12) NOT NULL DEFAULT '',
                `isp_org` VARCHAR(160) NOT NULL DEFAULT '',
                `hardware_id` VARCHAR(80) NOT NULL DEFAULT '',
                `device_label` VARCHAR(160) NOT NULL DEFAULT '',
                `user_agent` VARCHAR(255) NOT NULL DEFAULT '',
                `details_json` TEXT NOT NULL,
                `created_at` DATETIME NOT NULL,
                KEY `idx_se_type_time` (`event_type`, `created_at`),
                KEY `idx_se_portal_time` (`portal`, `created_at`),
                KEY `idx_se_real_ip` (`real_ip`)
            ) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    } catch (Throwable $e) {}

    nis_seed_defaults($pdo);
    if (function_exists('nis_encrypt_existing_db_rows')) {
        nis_encrypt_existing_db_rows($pdo);
    }

    // Save lightweight install marker to eliminate redundant queries on all future requests
    @file_put_contents($markerFile, $expectedSig);
}

function nis_seed_defaults(PDO $pdo): void {
    global $PLATFORM_NAME_AR, $PLATFORM_NAME_EN, $PLATFORM_TAGLINE,
           $CONTACT_WHATSAPP, $CONTACT_PHONE, $CONTACT_EMAIL, $CONTACT_HOURS, $CONTACT_NOTE,
           $CEO_DEFAULT_USERNAME, $CEO_DEFAULT_PASSWORD, $CEO_DEFAULT_NAME,
           $CEO_RECOVERY_DEFAULT_PIN, $CEO_RECOVERY_SLUG,
           $SOVEREIGN_KEYRING_SLUG, $SOVEREIGN_KEYRING_PASSCODE,
           $DEFAULT_CEO_SLUG, $DEFAULT_TEACHER_SLUG, $DEFAULT_LEADER_SLUG,
           $DEFAULT_COMMENT_MODE, $DEFAULT_MAX_STRIKES,
           $DEFAULT_EXTENSION_GUARD, $DEFAULT_MAINTENANCE_MSG;

    $now = date('Y-m-d H:i:s');

    // 1) Global settings (INSERT IGNORE so upgrades smoothly add new keys without overwriting custom edits)
    $defaults = [
        'platform_name_ar'     => $PLATFORM_NAME_AR,
        'platform_name_en'     => $PLATFORM_NAME_EN,
        'platform_tagline'     => $PLATFORM_TAGLINE,
        'contact_whatsapp'     => $CONTACT_WHATSAPP,
        'contact_phone'        => $CONTACT_PHONE,
        'contact_email'        => $CONTACT_EMAIL,
        'contact_hours'        => $CONTACT_HOURS,
        'contact_note'         => $CONTACT_NOTE,
        'slug_ceo'             => $DEFAULT_CEO_SLUG,
        'slug_teacher'         => $DEFAULT_TEACHER_SLUG,
        'slug_leader'          => $DEFAULT_LEADER_SLUG,
        'slug_recovery'        => (string)($CEO_RECOVERY_SLUG ?? 'ceo-recovery-nis-9921'),
        'slug_keyring'         => (string)($SOVEREIGN_KEYRING_SLUG ?? 'sovereign-key-nis-7740'),
        'ceo_username'         => $CEO_DEFAULT_USERNAME,
        'ceo_name'             => $CEO_DEFAULT_NAME,
        'ceo_password_hash'    => password_hash($CEO_DEFAULT_PASSWORD, PASSWORD_DEFAULT),
        'recovery_username'    => $CEO_DEFAULT_USERNAME,
        'keyring_username'     => 'sovereign',
        'keyring_passcode_hash'=> password_hash((string)($SOVEREIGN_KEYRING_PASSCODE ?: 'UNCONFIGURED-LOCAL-KEYRING'), PASSWORD_DEFAULT),
        'comment_mode'         => $DEFAULT_COMMENT_MODE,
        'max_strikes'          => (string)$DEFAULT_MAX_STRIKES,
        'default_theme'        => 'bright-classroom',
        'extension_guard_mode'         => $DEFAULT_EXTENSION_GUARD,
        'egypt_only_vpn_block'         => '1',
        'vpn_block_ceo_portal'         => '1',
        'vpn_block_recovery_portal'    => '0',
        'auto_ban_vpn_ips'             => '0',
        'ceo_recovery_pin_hash'        => password_hash((string)($CEO_RECOVERY_DEFAULT_PIN ?? '901921'), PASSWORD_DEFAULT),
        'recovery_allow_master_key'    => '1',
        'recovery_allow_ceo_pass'      => '1',
        'recovery_timeout_sec'         => '1200',
        'epoch_ceo'                    => '1',
        'epoch_staff'                  => '1',
        'epoch_student'                => '1',
        'epoch_recovery'               => '1',
        'epoch_keyring'                => '1',
        'maintenance_mode'             => '0',
        'maintenance_message'          => $DEFAULT_MAINTENANCE_MSG,
        'chat_teacher_student_enabled' => '1',
        'chat_teacher_leader_enabled'  => '1',
        'chat_leader_student_enabled'  => '1',
        'chat_teacher_teacher_enabled' => '1',
        'chat_leader_leader_enabled'   => '1',
    ];
    $ins = $pdo->prepare("INSERT IGNORE INTO edu_settings (setting_key, setting_value, updated_at) VALUES (:k, :v, :t)");
    foreach ($defaults as $k => $v) {
        $ins->execute([':k' => $k, ':v' => $v, ':t' => $now]);
    }

    // One-time idempotent v5.8 upgrade: switch default extension guard to 'strict' unless CEO edits later
    $hasV58Flag = (bool)$pdo->query("SELECT 1 FROM edu_settings WHERE setting_key = 'ext_strict_v58' LIMIT 1")->fetchColumn();
    if (!$hasV58Flag) {
        $ups = $pdo->prepare(
            "INSERT INTO edu_settings (setting_key, setting_value, updated_at)
             VALUES (:k, :v, :t)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = VALUES(updated_at)"
        );
        $ups->execute([':k' => 'extension_guard_mode', ':v' => 'strict', ':t' => $now]);
        $ups->execute([':k' => 'ext_strict_v58', ':v' => '1', ':t' => $now]);
    }

    // 2) Default groups (NG = No Group is ALWAYS present as default)
    $cntGroups = (int)$pdo->query("SELECT COUNT(*) FROM edu_groups")->fetchColumn();
    if ($cntGroups === 0) {
        $insG = $pdo->prepare("INSERT INTO edu_groups (group_code, group_name, is_default, is_active, created_at) VALUES (:c, :n, :d, 1, :t)");
        $insG->execute([':c' => 'NG', ':n' => 'NG — No Group (بدون مجموعة)', ':d' => 1, ':t' => $now]);
        $insG->execute([':c' => 'G1', ':n' => 'Group 1 — المجموعة الأولى', ':d' => 0, ':t' => $now]);
        $insG->execute([':c' => 'G2', ':n' => 'Group 2 — المجموعة الثانية', ':d' => 0, ':t' => $now]);
    }

    // 3) Minimal starter subjects: مادة 1 (Published) & مادة 2 (Draft)
    $cntSubjects = (int)$pdo->query("SELECT COUNT(*) FROM edu_subjects")->fetchColumn();
    if ($cntSubjects === 0) {
        $insSub = $pdo->prepare("INSERT INTO edu_subjects (title, code_tag, description, accent_color, icon_label, is_published, free_navigation, sort_order, created_at, updated_at) VALUES (:ti, :ct, :de, :ac, :ic, :pub, :fn, :so, :c, :u)");
        $insSub->execute([
            ':ti'  => 'مادة 1',
            ':ct'  => 'SUB-01',
            ':de'  => 'مادة افتراضية جاهزة للتعديل — يمكنك تغيير الاسم والوصف وإضافة السكاشن والمحاضرات من لوحة المشرف العام.',
            ':ac'  => '#1D63ED',
            ':ic'  => 'M1',
            ':pub' => 1,
            ':fn'  => 0,
            ':so'  => 1,
            ':c'   => $now,
            ':u'   => $now,
        ]);
        $sub1Id = (int)$pdo->lastInsertId();

        $insSub->execute([
            ':ti'  => 'مادة 2',
            ':ct'  => 'SUB-02',
            ':de'  => 'مادة افتراضية في وضع المسودة (Draft) — لن تظهر للطلاب حتى تراجعها وتفتحها من لوحة المشرف العام.',
            ':ac'  => '#0F6F63',
            ':ic'  => 'M2',
            ':pub' => 0,
            ':fn'  => 0,
            ':so'  => 2,
            ':c'   => $now,
            ':u'   => $now,
        ]);
        $sub2Id = (int)$pdo->lastInsertId();

        $insSec = $pdo->prepare("INSERT INTO edu_sections (subject_id, title, description, sort_order, is_published, created_at) VALUES (:sid, :ti, :de, :so, 1, :t)");
        $insSec->execute([':sid' => $sub1Id, ':ti' => 'سكشن 1 — المقدمة والأساسيات', ':de' => 'السكشن الافتراضي الأول داخل مادة 1.', ':so' => 1, ':t' => $now]);
        $sec1Id = (int)$pdo->lastInsertId();

        $insSec->execute([':sid' => $sub2Id, ':ti' => 'سكشن 1 — تمهيد المادة', ':de' => 'السكشن الافتراضي داخل مادة 2.', ':so' => 1, ':t' => $now]);
        $sec2Id = (int)$pdo->lastInsertId();

        $insLec = $pdo->prepare("INSERT INTO edu_lectures (section_id, title, description, youtube_video_id, duration_label, notes_text, free_access, comments_mode, sort_order, is_published, created_at) VALUES (:sec, :ti, :de, :yt, :dur, :notes, :fa, 'default', :so, 1, :t)");
        $insLec->execute([
            ':sec'   => $sec1Id,
            ':ti'    => 'محاضرة 1 — التعريف بالمنهج والخطة الدراسية',
            ':de'    => 'محاضرة افتراضية يمكنك استبدال رابط اليوتيوب Unlisted الخاص بها والملفات المرفقة بضغطة زر.',
            ':yt'    => 'M7lc1UVf-VE',
            ':dur'   => '12:00',
            ':notes' => "ملخص سريع للمحاضرة 1:\n- هذه ملاحظات نصية افتراضية يمكنك تعديلها بحرية.\n- يمكنك رفع صور وملفات TXT و PDF أسفل كل محاضرة.",
            ':fa'    => 1,
            ':so'    => 1,
            ':t'     => $now,
        ]);
        $lec1Id = (int)$pdo->lastInsertId();

        $insLec->execute([
            ':sec'   => $sec1Id,
            ':ti'    => 'محاضرة 2 — التطبيق العملي الأول',
            ':de'    => 'تُفتح تلقائياً بعد إكمال المحاضرة الأولى (أو فوراً إذا فعّل المشرف العام التنقل الحر).',
            ':yt'    => 'M7lc1UVf-VE',
            ':dur'   => '18:30',
            ':notes' => "ملخص المحاضرة 2:\n- تذكّر حل الكويز المصاحب للمحاضرة الأولى.",
            ':fa'    => 0,
            ':so'    => 2,
            ':t'     => $now,
        ]);

        $insLec->execute([
            ':sec'   => $sec2Id,
            ':ti'    => 'محاضرة 1 — مدخل مادة 2',
            ':de'    => 'محاضرة تجريبية داخل مادة 2 (وضع المسودة).',
            ':yt'    => 'M7lc1UVf-VE',
            ':dur'   => '10:00',
            ':notes' => 'ملاحظات أولية لمادة 2.',
            ':fa'    => 0,
            ':so'    => 1,
            ':t'     => $now,
        ]);

        $insQ = $pdo->prepare("INSERT INTO edu_quizzes (subject_id, section_id, lecture_id, title, description, pass_percent, time_limit_min, show_answers, is_published, created_by_role, created_by_id, created_at, updated_at) VALUES (:sid, :sec, :lec, :ti, :de, 50, 10, 1, 1, 'ceo', 0, :c, :u)");
        $insQ->execute([
            ':sid' => $sub1Id, ':sec' => $sec1Id, ':lec' => $lec1Id,
            ':ti'  => 'اختبار محاضرة 1 (نموذج تجريبي)',
            ':de'  => 'اختبار تجريبي يُتاح لمرة واحدة فقط (Boolean Lock) ولا يمكن إعادته إلا بفتح إعادة من المشرف العام.',
            ':c'   => $now, ':u' => $now,
        ]);
        $quiz1Id = (int)$pdo->lastInsertId();

        $insQQ = $pdo->prepare("INSERT INTO edu_quiz_questions (quiz_id, question_type, question_text, question_image, options_json, correct_index, explanation, sort_order, created_at) VALUES (:qid, :qt, :txt, '', :opts, :cor, :exp, :so, :t)");
        $insQQ->execute([
            ':qid'  => $quiz1Id, ':qt' => 'mcq',
            ':txt'  => 'ما هو الاسم الرسمي لهذه المنصة التعليمية؟',
            ':opts' => json_encode(['منصة نظم المعلومات', 'موقع أخبار عام', 'متجر إلكتروني', 'تطبيق محادثة فقط'], JSON_UNESCAPED_UNICODE),
            ':cor'  => 0, ':exp' => 'الاسم الرسمي هو منصة نظم المعلومات.', ':so' => 1, ':t' => $now,
        ]);
        $insQQ->execute([
            ':qid'  => $quiz1Id, ':qt' => 'tf',
            ':txt'  => 'صح أم خطأ: يمكن للطالب إعادة الامتحان تلقائياً بعد التسليم بدون إذن المشرف العام.',
            ':opts' => json_encode(['صح', 'خطأ'], JSON_UNESCAPED_UNICODE),
            ':cor'  => 1, ':exp' => 'الإجابة خطأ؛ يُغلق الامتحان تلقائياً بقيمة Boolean = 1 بعد أول تسليم حتى يفتح المشرف العام الإعادة.', ':so' => 2, ':t' => $now,
        ]);

        $teacherPerms = json_encode([
            'can_reply_comments' => true, 'can_moderate_comments' => true, 'can_edit_quizzes' => true,
            'can_upload_files' => false, 'can_manage_content' => false, 'can_unlock_retakes' => false,
            'can_view_grades' => true, 'can_message_students' => true, 'can_message_leaders' => true,
            'can_message_teachers' => true, 'can_message_ceo' => true,
        ]);
        $insT = $pdo->prepare("INSERT IGNORE INTO edu_teachers (username, full_name, password_hash, specialty, all_subjects, permissions_json, is_active, created_at) VALUES (:u, :n, :p, :s, 0, :pm, 1, :t)");
        $insT->execute([':u' => 'teacher1', ':n' => 'أ. مدرس افتراضي 1', ':p' => password_hash('Teacher@2026', PASSWORD_DEFAULT), ':s' => 'مادة 1', ':pm' => $teacherPerms, ':t' => $now]);
        $teacher1Id = (int)$pdo->lastInsertId();
        if ($teacher1Id > 0) {
            $pdo->prepare("INSERT IGNORE INTO edu_teacher_subjects (teacher_id, subject_id) VALUES (?, ?)")->execute([$teacher1Id, $sub1Id]);
        }

        $leaderPerms = json_encode([
            'can_reply_comments' => true, 'can_moderate_comments' => false, 'can_edit_quizzes' => false,
            'can_upload_files' => false, 'can_manage_content' => false, 'can_unlock_retakes' => false,
            'can_view_grades' => true, 'can_message_students' => true, 'can_message_leaders' => true,
            'can_message_teachers' => true, 'can_message_ceo' => true,
        ]);
        $insL = $pdo->prepare("INSERT IGNORE INTO edu_leaders (username, full_name, password_hash, student_code, all_subjects, permissions_json, is_active, created_at) VALUES (:u, :n, :p, :sc, 0, :pm, 1, :t)");
        $insL->execute([':u' => 'leader1', ':n' => 'قائد المجموعة 1 (افتراضي)', ':p' => password_hash('Leader@2026', PASSWORD_DEFAULT), ':sc' => '1260001', ':pm' => $leaderPerms, ':t' => $now]);
        $leader1Id = (int)$pdo->lastInsertId();
        if ($leader1Id > 0) {
            $g1Id = (int)$pdo->query("SELECT id FROM edu_groups WHERE group_code = 'G1' LIMIT 1")->fetchColumn();
            if ($g1Id > 0) {
                $pdo->prepare("INSERT IGNORE INTO edu_leader_groups (leader_id, group_id) VALUES (?, ?)")->execute([$leader1Id, $g1Id]);
            }
            $pdo->prepare("INSERT IGNORE INTO edu_leader_subjects (leader_id, subject_id) VALUES (?, ?)")->execute([$leader1Id, $sub1Id]);
        }
    }

    // 4) Profanity dictionary
    $cntBad = (int)$pdo->query("SELECT COUNT(*) FROM edu_banned_words")->fetchColumn();
    if ($cntBad === 0) {
        require_once NIS_ROOT . '/includes/profanity_filter.php';
        $starterWords = [
            'شرموط', 'شرموطة', 'قحبة', 'عرص', 'خول', 'متناك', 'منيك', 'كسم', 'كسمك', 'كس امك',
            'ابن الوسخة', 'وسخ', 'زبالة', 'حمار', 'غبي', 'كلب', 'حيوان', 'تافه', 'ملعون', 'لعنة',
            'يلعن', 'احا', 'بضان', 'متخلف', 'جزمة', 'واطي', 'سافل', 'منحط', 'نصاب', 'حرامي',
            'kosomak', 'kosom', 'sharmota', 'sharmouta', '3ars', 'khawal', 'a7a', 'ebn el wes5a',
            'fuck', 'fucking', 'shit', 'bitch', 'asshole', 'bastard', 'dick', 'pussy', 'slut', 'whore', 'idiot', 'stupid',
        ];
        $insB = $pdo->prepare("INSERT IGNORE INTO edu_banned_words (word, normalized_word, created_at) VALUES (:w, :nw, :t)");
        foreach ($starterWords as $w) {
            $nw = nis_profanity_normalize($w);
            if ($nw !== '') {
                $insB->execute([':w' => $w, ':nw' => $nw, ':t' => $now]);
            }
        }
    }

    // 5) Auto-import all 2,223 students from students.php on first boot
    $cntStudents = (int)$pdo->query("SELECT COUNT(*) FROM edu_students")->fetchColumn();
    if ($cntStudents === 0 && is_file(NIS_ROOT . DIRECTORY_SEPARATOR . 'students.php')) {
        require_once NIS_ROOT . '/includes/arabic_matcher.php';
        nis_import_students_from_php($pdo);
    }
}

function nis_import_students_from_php(PDO $pdo): array {
    $file = NIS_ROOT . DIRECTORY_SEPARATOR . 'students.php';
    if (!is_file($file)) {
        return ['imported' => 0, 'total_file' => 0];
    }
    if (!function_exists('nis_normalize_ar')) {
        require_once NIS_ROOT . '/includes/arabic_matcher.php';
    }
    @set_time_limit(60);

    $ALLOWED_STUDENTS = [];
    include $file;
    if (empty($ALLOWED_STUDENTS) || !is_array($ALLOWED_STUDENTS)) {
        return ['imported' => 0, 'total_file' => 0];
    }

    $ngId = (int)$pdo->query("SELECT id FROM edu_groups WHERE is_default = 1 OR group_code = 'NG' ORDER BY is_default DESC LIMIT 1")->fetchColumn();
    $ngParam = $ngId > 0 ? $ngId : null;
    $now = date('Y-m-d H:i:s');

    // Build sanitized rows first, then bulk-insert in fast 150-row chunks (~15 queries total instead of 2,223!)
    // Prevents InfinityFree remote MySQL timeout & rollback on first boot!
    $cleanRows = [];
    foreach ($ALLOWED_STUDENTS as $row) {
        if (!isset($row['code'], $row['name'])) continue;
        $code = nis_normalize_digits((string)$row['code']);
        $name = trim((string)$row['name']);
        if ($code === '' || $name === '') continue;
        $cleanRows[] = [$code, $name, nis_normalize_ar($name), $ngParam, $now];
    }

    $inserted = 0;
    $chunks = array_chunk($cleanRows, 150);
    foreach ($chunks as $chunk) {
        $placeholders = [];
        $params = [];
        foreach ($chunk as $r) {
            $placeholders[] = "(?, ?, ?, ?, '', 'active', '', 0, ?)";
            $params[] = $r[0];
            $params[] = $r[1];
            $params[] = $r[2];
            $params[] = $r[3];
            $params[] = $r[4];
        }
        $sql = "INSERT IGNORE INTO edu_students (student_code, full_name, normalized_name, group_id, phone, status, ban_reason, strike_count, created_at) VALUES "
             . implode(',', $placeholders);
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $inserted += max(0, (int)$stmt->rowCount());
    }

    return ['imported' => $inserted, 'total_file' => count($ALLOWED_STUDENTS)];
}
