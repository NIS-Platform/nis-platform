<?php
/**
 * ============================================================================
 * منصة نظم المعلومات — Shared Helpers (JSON, Settings, YouTube, Hardened Uploads,
 * IDOR Lecture Access Checker, Audit)
 * ============================================================================
 */

if (!defined('NIS_APP')) { http_response_code(403); exit('Forbidden'); }

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/crypto_vault.php';
require_once __DIR__ . '/waf_shield.php';

function nis_emit_json_response(array $payload, int $status): void {
    $wireKey = (string)($GLOBALS['NIS_ACTIVE_WIRE_KEY'] ?? '');
    $wantCipher = strtoupper(trim((string)($_SERVER['HTTP_X_NIS_CIPHER'] ?? ''))) === 'V1';
    if ($wantCipher && $wireKey !== '' && function_exists('nis_wire_encrypt_payload')) {
        $payload = nis_wire_encrypt_payload($payload, $wireKey);
        if (!headers_sent()) {
            header('X-NIS-Cipher: v1');
        }
    }
    nis_enable_gzip();
    nis_send_security_headers(false);
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function nis_json_ok(array $data = [], int $status = 200): void {
    if (!empty($GLOBALS['NIS_SYNC_AUTO_BUMP_PDO']) && $GLOBALS['NIS_SYNC_AUTO_BUMP_PDO'] instanceof PDO) {
        $pdoSync = $GLOBALS['NIS_SYNC_AUTO_BUMP_PDO'];
        $GLOBALS['NIS_SYNC_AUTO_BUMP_PDO'] = null;
        $data['sync_rev'] = nis_sync_rev_bump($pdoSync);
    }
    nis_emit_json_response(array_merge(['ok' => true], $data), $status);
}

function nis_sync_rev_get(PDO $pdo): string {
    try {
        $v = $pdo->query("SELECT setting_value FROM edu_settings WHERE setting_key = 'sync_version' LIMIT 1")->fetchColumn();
        return ($v !== false && $v !== '') ? (string)$v : '1';
    } catch (Throwable $e) {
        return '1';
    }
}

function nis_sync_rev_bump(PDO $pdo): string {
    $rev = sprintf('%.4f', microtime(true));
    try {
        nis_set_setting($pdo, 'sync_version', $rev);
    } catch (Throwable $e) {}
    return $rev;
}

function nis_register_sync_auto_bump(PDO $pdo, string $action, array $exclude = ['login', 'logout'], ?array $onlyActions = null): void {
    if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') return;
    if (in_array($action, $exclude, true)) return;
    if ($onlyActions !== null && !in_array($action, $onlyActions, true)) return;
    $GLOBALS['NIS_SYNC_AUTO_BUMP_PDO'] = $pdo;
}

function nis_json_err(string $message, int $status = 400, array $extra = []): void {
    nis_emit_json_response(array_merge(['ok' => false, 'error' => $message], $extra), $status);
}

function nis_str($val): string {
    return is_scalar($val) ? (string)$val : '';
}

function nis_int($val, int $min = 0, int $max = 2147483647): int {
    if (!is_scalar($val) || $val === '' || $val === false) return $min;
    $n = (int)$val;
    if ($n < $min) return $min;
    if ($n > $max) return $max;
    return $n;
}

function nis_like_escape(string $q): string {
    return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q);
}

function nis_read_input(): array {
    $ct = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($ct, 'application/json') !== false) {
        $len = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
        if ($len > 1048576) {
            nis_json_err('حجم الطلب كبير جداً (الحد الأقصى 1MB).', 413);
        }
        if (array_key_exists('NIS_DECODED_INPUT_CACHE', $GLOBALS) && is_array($GLOBALS['NIS_DECODED_INPUT_CACHE'])) {
            return $GLOBALS['NIS_DECODED_INPUT_CACHE'];
        }
        $raw = array_key_exists('NIS_RAW_INPUT_CACHE', $GLOBALS)
            ? (string)$GLOBALS['NIS_RAW_INPUT_CACHE']
            : (string)file_get_contents('php://input', false, null, 0, 1048577);
        $GLOBALS['NIS_RAW_INPUT_CACHE'] = $raw;
        if (strlen($raw) > 1048576) {
            nis_json_err('حجم الطلب كبير جداً (الحد الأقصى 1MB).', 413);
        }
        $decoded = json_decode($raw, true);
        if (is_array($decoded) && isset($decoded['_nis_cipher'])) {
            $wireKey = function_exists('nis_session_wire_key') ? nis_session_wire_key() : '';
            $plainArr = ($wireKey !== '' && function_exists('nis_wire_decrypt_payload'))
                ? nis_wire_decrypt_payload($decoded, $wireKey)
                : null;
            if ($plainArr === null) {
                nis_json_err('فشل التحقق من التشفير الأمني للطلب (Invalid Cipher Envelope).', 400, ['cipher_error' => true]);
            }
            if (function_exists('nis_waf_scan_fields') && function_exists('nis_db')) {
                $hit = nis_waf_scan_fields($plainArr, false);
                if ($hit !== null && function_exists('nis_waf_drop')) {
                    nis_waf_drop(nis_db(), 'api', true, $hit['rule'], $hit['sample'], false);
                }
            }
            $GLOBALS['NIS_DECODED_INPUT_CACHE'] = $plainArr;
            return $plainArr;
        }
        $out = is_array($decoded) ? $decoded : [];
        $GLOBALS['NIS_DECODED_INPUT_CACHE'] = $out;
        return $out;
    }
    return $_POST ?: [];
}

function nis_client_ip(): string {
    // Strictly use authoritative REMOTE_ADDR (unspoofable socket peer IP) to defeat X-Forwarded-For / CF-Connecting-IP rate-limit bypasses!
    $remote = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
    if ($remote !== '' && filter_var($remote, FILTER_VALIDATE_IP)) {
        return $remote;
    }
    return '0.0.0.0';
}

function nis_parse_device_label(string $ua): string {
    $os = 'Unknown OS';
    if (stripos($ua, 'iPhone') !== false) $os = 'iPhone (iOS)';
    elseif (stripos($ua, 'iPad') !== false) $os = 'iPad (iPadOS)';
    elseif (stripos($ua, 'Android') !== false) $os = 'Android';
    elseif (stripos($ua, 'Windows NT') !== false) $os = 'Windows';
    elseif (stripos($ua, 'Macintosh') !== false || stripos($ua, 'Mac OS') !== false) $os = 'macOS';
    elseif (stripos($ua, 'Linux') !== false) $os = 'Linux';

    $browser = 'Browser';
    $secUa = (string)($_SERVER['HTTP_SEC_CH_UA'] ?? '');
    if (stripos($secUa, 'Brave') !== false) $browser = 'Brave';
    elseif (stripos($ua, 'Edg/') !== false) $browser = 'Edge';
    elseif (stripos($ua, 'OPR/') !== false || stripos($ua, 'Opera') !== false) $browser = 'Opera';
    elseif (stripos($ua, 'Firefox/') !== false) $browser = 'Firefox';
    elseif (stripos($ua, 'Chrome/') !== false && stripos($ua, 'Chromium') === false) $browser = 'Chrome';
    elseif (stripos($ua, 'Safari/') !== false) $browser = 'Safari';

    return $os . ' • ' . $browser;
}

/**
 * Resolve hardware MAC via server LAN ARP table ONLY when visitor IP is on the same private LAN subnet.
 * Over public Internet/WAN, browsers block raw NIC MAC access, so WAN connections pair Real IP + HW signature.
 */
function nis_try_lan_arp_mac(string $ip): string {
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) return '';
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false) return '';
    if ($ip === '127.0.0.1' || !function_exists('shell_exec')) return '';
    $disabled = array_map('trim', explode(',', (string)ini_get('disable_functions')));
    if (in_array('shell_exec', $disabled, true)) return '';
    try {
        $arp = @shell_exec('arp -a 2>&1');
        if (!is_string($arp) || $arp === '') return '';
        $quotedIp = preg_quote($ip, '/');
        foreach (preg_split('/\r\n|\n|\r/', $arp) as $line) {
            if (preg_match('/^\s*' . $quotedIp . '\s+((?:[0-9a-fA-F]{2}[:-]){5}[0-9a-fA-F]{2})\b/', $line, $m)) {
                return strtoupper(str_replace('-', ':', $m[1]));
            }
        }
    } catch (Throwable $e) {}
    return '';
}

function nis_sanitize_hw_id(string $raw): string {
    $s = trim($raw);
    return preg_match('/^[A-Za-z0-9:_-]{6,72}$/', $s) ? $s : '';
}

function nis_resolve_network_identity(string $clientHw = ''): array {
    $socketIp = nis_client_ip();
    $realIp = function_exists('nis_geo_visitor_ip') ? nis_geo_visitor_ip() : $socketIp;
    $ua = mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown'), 0, 250, 'UTF-8');
    $lanMac = nis_try_lan_arp_mac($socketIp);
    $cleanHw = nis_sanitize_hw_id($clientHw);
    $hardwareId = $lanMac !== ''
        ? ('MAC:' . $lanMac)
        : ($cleanHw !== '' ? $cleanHw : ('FP:' . strtoupper(substr(hash('sha256', $realIp . '|' . $ua), 0, 17))));

    $proxyHeaders = [];
    foreach (['HTTP_VIA', 'HTTP_FORWARDED', 'HTTP_X_PROXY_ID', 'HTTP_PROXY_CONNECTION', 'HTTP_CF_IPCOUNTRY', 'HTTP_X_FORWARDED_FOR'] as $hk) {
        if (!empty($_SERVER[$hk])) {
            $proxyHeaders[] = $hk;
        }
    }

    return [
        'real_ip'       => $realIp,
        'socket_ip'     => $socketIp,
        'lan_mac'       => $lanMac,
        'hardware_id'   => $hardwareId,
        'device_label'  => nis_parse_device_label($ua),
        'user_agent'    => $ua,
        'proxy_headers' => $proxyHeaders,
    ];
}

function nis_log_security_event(PDO $pdo, string $eventType, string $portal, string $severity = 'info', string $actor = '', array $details = [], string $clientHw = ''): void {
    try {
        $net = nis_resolve_network_identity($clientHw);
        $country = trim((string)($details['country'] ?? ''));
        if ($country === '' && function_exists('nis_is_private_ip') && function_exists('nis_ip_in_egypt_ranges')) {
            if (nis_is_private_ip($net['real_ip'])) $country = 'LOCAL';
            else $country = nis_ip_in_egypt_ranges($net['real_ip']) ? 'EG' : 'FOREIGN';
        }
        $isp = mb_substr(trim((string)($details['isp'] ?? '')), 0, 155, 'UTF-8');

        $pdo->prepare(
            "INSERT INTO edu_security_events
                (event_type, portal, severity, actor_label, real_ip, socket_ip, country_code, isp_org, hardware_id, device_label, user_agent, details_json, created_at)
             VALUES
                (:et, :pt, :sv, :al, :rip, :sip, :cc, :isp, :hw, :dl, :ua, :det, :t)"
        )->execute([
            ':et'  => mb_substr($eventType, 0, 48, 'UTF-8'),
            ':pt'  => mb_substr($portal, 0, 30, 'UTF-8'),
            ':sv'  => mb_substr($severity, 0, 14, 'UTF-8'),
            ':al'  => mb_substr($actor, 0, 155, 'UTF-8'),
            ':rip' => $net['real_ip'],
            ':sip' => $net['socket_ip'],
            ':cc'  => mb_substr($country, 0, 10, 'UTF-8'),
            ':isp' => $isp,
            ':hw'  => mb_substr($net['hardware_id'], 0, 76, 'UTF-8'),
            ':dl'  => mb_substr($net['device_label'], 0, 155, 'UTF-8'),
            ':ua'  => $net['user_agent'],
            ':det' => nis_encrypt_field((string)json_encode($details, JSON_UNESCAPED_UNICODE), 'forensics'),
            ':t'   => date('Y-m-d H:i:s'),
        ]);
    } catch (Throwable $e) {}
}

function nis_get_settings(PDO $pdo, bool $fresh = false): array {
    static $healed = false;
    if (isset($GLOBALS['NIS_SETTINGS_CACHE']) && is_array($GLOBALS['NIS_SETTINGS_CACHE']) && !$fresh) {
        return $GLOBALS['NIS_SETTINGS_CACHE'];
    }
    $encKeys = ['slug_ceo', 'slug_teacher', 'slug_leader', 'slug_recovery', 'slug_keyring', 'recovery_username', 'keyring_username'];
    $rows = $pdo->query("SELECT setting_key, setting_value FROM edu_settings")->fetchAll();
    $out = [];
    foreach ($rows as $r) {
        $k = (string)$r['setting_key'];
        $v = (string)$r['setting_value'];
        if (in_array($k, $encKeys, true) && function_exists('nis_decrypt_field')) {
            $v = nis_decrypt_field($v, 'setting:' . $k);
        }
        $out[$k] = $v;
    }
    // Self-heal once if edu_settings was wiped/unseeded while a stale .bootstrapped marker remained on disk
    if (!$healed && empty($out['slug_ceo']) && function_exists('nis_seed_defaults')) {
        $healed = true;
        try {
            @unlink(NIS_ROOT . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . '.bootstrapped');
            nis_seed_defaults($pdo);
            if (function_exists('nis_encrypt_existing_db_rows')) {
                nis_encrypt_existing_db_rows($pdo);
            }
            $rows = $pdo->query("SELECT setting_key, setting_value FROM edu_settings")->fetchAll();
            $out = [];
            foreach ($rows as $r) {
                $k = (string)$r['setting_key'];
                $v = (string)$r['setting_value'];
                if (in_array($k, $encKeys, true) && function_exists('nis_decrypt_field')) {
                    $v = nis_decrypt_field($v, 'setting:' . $k);
                }
                $out[$k] = $v;
            }
        } catch (Throwable $e) {}
    }
    $GLOBALS['NIS_SETTINGS_CACHE'] = $out;
    return $out;
}

function nis_set_setting(PDO $pdo, string $key, string $value): void {
    $now = date('Y-m-d H:i:s');
    $storeVal = $value;
    if (in_array($key, ['slug_ceo', 'slug_teacher', 'slug_leader', 'slug_recovery', 'slug_keyring', 'recovery_username', 'keyring_username'], true) && function_exists('nis_encrypt_field')) {
        $storeVal = nis_encrypt_field($value, 'setting:' . $key);
    }
    $stmt = $pdo->prepare(
        "INSERT INTO edu_settings (setting_key, setting_value, updated_at)
         VALUES (:k, :v, :t)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = VALUES(updated_at)"
    );
    $stmt->execute([':k' => $key, ':v' => $storeVal, ':t' => $now]);
    unset($GLOBALS['NIS_SETTINGS_CACHE']);
}

function nis_extract_youtube_id(string $raw): string {
    $s = trim($raw);
    if ($s === '') return '';
    if (preg_match('/^[A-Za-z0-9_-]{11}$/', $s)) {
        return $s;
    }
    $patterns = [
        '/(?:youtube\.com\/watch\?[^#]*v=)([A-Za-z0-9_-]{11})/i',
        '/(?:youtu\.be\/)([A-Za-z0-9_-]{11})/i',
        '/(?:youtube(?:-nocookie)?\.com\/embed\/)([A-Za-z0-9_-]{11})/i',
        '/(?:youtube\.com\/shorts\/)([A-Za-z0-9_-]{11})/i',
        '/(?:youtube\.com\/live\/)([A-Za-z0-9_-]{11})/i',
    ];
    foreach ($patterns as $p) {
        if (preg_match($p, $s, $m)) {
            return $m[1];
        }
    }
    return '';
}

function nis_format_duration_sec(int $seconds): string {
    if ($seconds <= 0) return '';
    $h = intdiv($seconds, 3600);
    $m = intdiv($seconds % 3600, 60);
    $s = $seconds % 60;
    return $h > 0
        ? sprintf('%d:%02d:%02d', $h, $m, $s)
        : sprintf('%02d:%02d', $m, $s);
}

function nis_fetch_youtube_duration_label(string $videoId): string {
    if (!preg_match('/^[A-Za-z0-9_-]{11}$/', $videoId)) return '';
    $url = 'https://www.youtube.com/watch?v=' . rawurlencode($videoId);
    $html = '';
    if (function_exists('curl_init')) {
        foreach ([true, false] as $verifySsl) {
            $ch = @curl_init($url);
            if (!$ch) break;
            @curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 2,
                CURLOPT_CONNECTTIMEOUT => 2,
                CURLOPT_TIMEOUT        => 3,
                CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
                CURLOPT_SSL_VERIFYPEER => $verifySsl,
                CURLOPT_SSL_VERIFYHOST => $verifySsl ? 2 : 0,
            ]);
            $res = @curl_exec($ch);
            $errNo = (int)@curl_errno($ch);
            @curl_close($ch);
            if (is_string($res) && $res !== '') {
                $html = $res;
                break;
            }
            if ($errNo !== 60 && $errNo !== 77 && $errNo !== 51) break;
        }
    }
    if ($html !== '' && preg_match('/"lengthSeconds":"(\d{1,6})"/', $html, $m)) {
        $sec = (int)$m[1];
        if ($sec > 0 && $sec < 86400) {
            return nis_format_duration_sec($sec);
        }
    }
    return '';
}

function nis_sanitize_slug(string $raw): string {
    $s = trim($raw);
    $s = preg_replace('/[^A-Za-z0-9_-]/', '', $s);
    $reserved = [
        'index', 'contact', 'privacy', 'gate', 'download', 'students',
        'api', 'assets', 'uploads', 'config', 'includes', 'sql', 'views',
        'admin', 'login', 'logout',
    ];
    if (strlen((string)$s) < 3 || strlen((string)$s) > 60) {
        return '';
    }
    if (in_array(strtolower((string)$s), $reserved, true)) {
        return '';
    }
    return (string)$s;
}

// ----------------------------------------------------------------------------
// Authoritative Server-Side Sequential & Published Lecture Access Checker
// Used by student_api.php (lecture_detail, save_progress, start_quiz) AND download.php
// Prevents ALL IDOR / sequence-bypass attacks!
// ----------------------------------------------------------------------------
function nis_student_can_access_lecture(PDO $pdo, int $studentId, int $lectureId): bool {
    $st = $pdo->prepare(
        "SELECT l.id, l.section_id, l.free_access, sec.subject_id, sub.free_navigation
         FROM edu_lectures l
         JOIN edu_sections sec ON sec.id = l.section_id
         JOIN edu_subjects sub ON sub.id = sec.subject_id
         WHERE l.id = ? AND l.is_published = 1 AND sec.is_published = 1 AND sub.is_published = 1
         LIMIT 1"
    );
    $st->execute([$lectureId]);
    $target = $st->fetch();
    if (!$target) return false;

    if (!empty($target['free_navigation']) || !empty($target['free_access'])) {
        return true;
    }

    // Fetch ordered published lectures inside this subject
    $stAll = $pdo->prepare(
        "SELECT l.id
         FROM edu_lectures l
         JOIN edu_sections sec ON sec.id = l.section_id
         WHERE sec.subject_id = ? AND sec.is_published = 1 AND l.is_published = 1
         ORDER BY sec.sort_order ASC, sec.id ASC, l.sort_order ASC, l.id ASC"
    );
    $stAll->execute([(int)$target['subject_id']]);
    $orderedIds = array_map('intval', $stAll->fetchAll(PDO::FETCH_COLUMN));

    $pos = array_search($lectureId, $orderedIds, true);
    if ($pos === false) return false;
    if ($pos === 0) return true; // First lecture always unlocked

    // Either this lecture itself is already completed OR the immediate previous lecture is completed
    $prevId = $orderedIds[$pos - 1];
    $stWp = $pdo->prepare(
        "SELECT COUNT(*) FROM edu_watch_progress
         WHERE student_id = ? AND lecture_id IN (?, ?) AND is_completed = 1"
    );
    $stWp->execute([$studentId, $prevId, $lectureId]);
    return ((int)$stWp->fetchColumn()) > 0;
}

// ----------------------------------------------------------------------------
// Hardened File Uploader (Double-Ext Block + Real MIME + Polyglot PHP Tag Scan)
// ----------------------------------------------------------------------------
function nis_handle_upload(array $file, string $bucket = 'auto'): array {
    global $MAX_UPLOAD_MB, $ALLOWED_PHOTO_EXTS, $ALLOWED_FILE_EXTS;

    if (!isset($file['error']) || is_array($file['error'])) {
        return ['ok' => false, 'error' => 'ملف غير صالح للرفع.'];
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'حدث خطأ أثناء رفع الملف (Code: ' . (int)$file['error'] . ').'];
    }

    $maxBytes = max(1, (int)$MAX_UPLOAD_MB) * 1024 * 1024;
    $size = (int)($file['size'] ?? 0);
    if ($size <= 0 || $size > $maxBytes) {
        return ['ok' => false, 'error' => "حجم الملف يجب أن يكون أقل من {$MAX_UPLOAD_MB} MB (حد InfinityFree الآمن)."];
    }

    $origName = basename(preg_replace('/[\x00-\x1F\x7F]+/', '', (string)($file['name'] ?? 'file')));
    if ($origName === '') $origName = 'file';
    // Reject double executable extensions (e.g., evil.php.jpg / shell.phtml.txt)
    if (preg_match('/\.(php|phtml|phar|php[3-8]|cgi|pl|jsp|asp|aspx|exe|sh|bat|js|html|htm|svg)\./i', $origName)) {
        return ['ok' => false, 'error' => 'اسم الملف يحتوي على امتداد غير مسموح به أمنياً.'];
    }

    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    $isPhoto = in_array($ext, $ALLOWED_PHOTO_EXTS, true);
    $isFile  = in_array($ext, $ALLOWED_FILE_EXTS, true);

    if ($bucket === 'quiz_images') {
        if (!$isPhoto) return ['ok' => false, 'error' => 'صور الأسئلة يجب أن تكون بصيغة JPG / PNG / WEBP / GIF فقط.'];
        $subDir = 'quiz_images';
        $kind   = 'photo';
    } elseif ($bucket === 'photos') {
        if (!$isPhoto) return ['ok' => false, 'error' => 'يُسمح فقط بصور JPG / PNG / WEBP / GIF.'];
        $subDir = 'photos';
        $kind   = 'photo';
    } elseif ($bucket === 'files') {
        if (!$isFile) return ['ok' => false, 'error' => 'يُسمح فقط بملفات TXT أو PDF.'];
        $subDir = 'files';
        $kind   = ($ext === 'txt') ? 'txt' : 'pdf';
    } else {
        if ($isPhoto) {
            $subDir = 'photos';
            $kind   = 'photo';
        } elseif ($isFile) {
            $subDir = 'files';
            $kind   = ($ext === 'txt') ? 'txt' : 'pdf';
        } else {
            return ['ok' => false, 'error' => 'نوع الملف غير مدعوم. المسموح: صور (JPG/PNG/WEBP/GIF) أو TXT أو PDF.'];
        }
    }

    $tmp = (string)$file['tmp_name'];

    // Real MIME verification via finfo if available
    if (function_exists('finfo_open')) {
        $finfo = @finfo_open(FILEINFO_MIME_TYPE);
        $realMime = $finfo ? (string)@finfo_file($finfo, $tmp) : '';
        if ($kind === 'photo' && !in_array($realMime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) {
            return ['ok' => false, 'error' => 'محتوى الصورة الفعلي غير مطابق للصيغ المسموحة.'];
        }
        if ($kind === 'pdf' && $realMime !== 'application/pdf') {
            return ['ok' => false, 'error' => 'ملف PDF غير صالح أمنياً.'];
        }
        if ($kind === 'txt' && stripos($realMime, 'text/') !== 0 && $realMime !== 'application/octet-stream' && $realMime !== 'inode/x-empty') {
            return ['ok' => false, 'error' => 'ملف TXT يجب أن يكون نصياً عادياً فقط.'];
        }
    }

    // Deep full-file signature, decompression-bomb & anti-polyglot PHP tag scan
    $fullContent = (string)@file_get_contents($tmp);
    if ($kind === 'photo') {
        $imgInfo = @getimagesize($tmp);
        if ($imgInfo === false || ($imgInfo[0] ?? 0) <= 0 || ($imgInfo[1] ?? 0) <= 0 || ($imgInfo[0] ?? 0) > 12000 || ($imgInfo[1] ?? 0) > 12000) {
            return ['ok' => false, 'error' => 'الملف ليس صورة صالحة أو أبعادها تتجاوز الحد المسموح.'];
        }
        if (preg_match('/<\?php|<\?=/i', $fullContent)) {
            return ['ok' => false, 'error' => 'تم رفض الصورة لاحتوائها على كود غير مصرح به.'];
        }
    } elseif ($kind === 'pdf') {
        if (substr($fullContent, 0, 5) !== '%PDF-') {
            return ['ok' => false, 'error' => 'ملف PDF غير صالح.'];
        }
        if (preg_match('/<\?php|<\?=/i', $fullContent)) {
            return ['ok' => false, 'error' => 'تم رفض ملف PDF لاحتوائه على كود غير مصرح به.'];
        }
    } elseif ($kind === 'txt') {
        if (strpos($fullContent, "\0") !== false) {
            return ['ok' => false, 'error' => 'ملف TXT يحتوي على بيانات ثنائية غير صالحة.'];
        }
        if (preg_match('/<\?php|<\?=/i', $fullContent)) {
            return ['ok' => false, 'error' => 'تم رفض ملف TXT لاحتوائه على كود برمجي غير مسموح.'];
        }
    }

    $destDir = NIS_UPLOADS_DIR . DIRECTORY_SEPARATOR . $subDir;
    if (!is_dir($destDir)) {
        @mkdir($destDir, 0755, true);
    }

    $safeName = date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    $destPath = $destDir . DIRECTORY_SEPARATOR . $safeName;
    if (!move_uploaded_file($tmp, $destPath)) {
        if (!@rename($tmp, $destPath) && !@copy($tmp, $destPath)) {
            return ['ok' => false, 'error' => 'تعذر حفظ الملف على السيرفر.'];
        }
    }

    return [
        'ok'            => true,
        'file_kind'     => $kind,
        'file_ext'      => $ext,
        'stored_path'   => $subDir . '/' . $safeName,
        'original_name' => mb_substr($origName, 0, 170, 'UTF-8'),
        'file_size'     => $size,
    ];
}

function nis_delete_uploaded_file(string $storedPath): void {
    $clean = ltrim(str_replace(['..', '\\'], ['', '/'], $storedPath), '/');
    if ($clean === '' || basename($clean) === '.htaccess') return;
    $uploadsReal = realpath(NIS_UPLOADS_DIR);
    if (!$uploadsReal) return;
    $full = realpath($uploadsReal . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean));
    if ($full && strpos($full, $uploadsReal . DIRECTORY_SEPARATOR) === 0 && is_file($full)) {
        @unlink($full);
    }
}

function nis_audit(PDO $pdo, string $role, int $actorId, string $actorName, string $action, string $targetType = '', int $targetId = 0, array $details = []): void {
    try {
        $stmt = $pdo->prepare(
            "INSERT INTO edu_audit_logs (actor_role, actor_id, actor_name, action, target_type, target_id, details_json, ip_address, created_at)
             VALUES (:r, :aid, :an, :act, :tt, :tid, :det, :ip, :t)"
        );
        $stmt->execute([
            ':r'   => $role,
            ':aid' => $actorId,
            ':an'  => mb_substr($actorName, 0, 175, 'UTF-8'),
            ':act' => $action,
            ':tt'  => $targetType,
            ':tid' => $targetId,
            ':det' => nis_encrypt_field((string)json_encode($details, JSON_UNESCAPED_UNICODE), 'forensics'),
            ':ip'  => nis_client_ip(),
            ':t'   => date('Y-m-d H:i:s'),
        ]);
    } catch (Throwable $e) {}
}

function nis_e(string $str): string {
    return htmlspecialchars($str, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
