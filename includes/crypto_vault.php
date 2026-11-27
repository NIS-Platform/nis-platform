<?php
/**
 * ============================================================================
 * منصة نظم المعلومات — Standalone Cryptography Vault (V8.0)
 * وحدة التشفير المتكاملة لقاعدة البيانات + روابط البوابات + تشفير اتصالات الـ API
 *
 * WHY REAL CRYPTOGRAPHY (AES-256-GCM) INSTEAD OF SIMPLE LETTER SUBSTITUTION?
 *   A simple letter-substitution cipher (e.g. swapping a->m or Caesar shift)
 *   is broken in seconds via frequency analysis, whereas AES-256-GCM turns
 *   every value (including Arabic UTF-8, JSON, YouTube IDs & URL slugs) into
 *   authenticated, high-entropy randomized ASCII tokens (`ENCv1$...`) with a
 *   fresh 96-bit random IV and 128-bit integrity tag on every write — so two
 *   identical words produce completely different ciphertext in MySQL, and any
 *   tampering in the database immediately fails integrity verification!
 *
 * ماذا يشفر هذا الملف؟
 *   1. حقول قاعدة البيانات الحساسة (الملاحظات، معرفات الفيديوهات، الأسئلة
 *      والخيارات، التعليقات، الرسائل، تفاصيل السجلات الأمنية، والروابط السرية).
 *   2. روابط دخول البوابات المشفرة: gate.php?token=PTK1_...
 *   3. تشفير طلبات وردود الـ API بين المتصفح والسيرفر (X-NIS-Cipher: v1) باستخدام
 *      مفتاح جلسة مؤقت لكل مستخدم + توقيع HMAC-SHA256 لمنع التعديل أو الفحص العشوائي.
 * ============================================================================
 */

if (!defined('NIS_APP')) {
    http_response_code(403);
    exit('Forbidden');
}

/**
 * Derive a purpose-isolated 256-bit (32-byte) binary subkey via HKDF-SHA256.
 * Using separate subkeys ensures DB encryption, portal tokens, and audit logs
 * never reuse the same cryptographic key material.
 */
function nis_crypto_subkey(string $purpose): string {
    global $NIS_CRYPTO_SECRET, $DB_PASS;
    static $cache = [];
    if (isset($cache[$purpose])) {
        return $cache[$purpose];
    }

    $master = !empty($NIS_CRYPTO_SECRET)
        ? (string)$NIS_CRYPTO_SECRET
        : ('NIS-FALLBACK-' . hash('sha256', (string)($DB_PASS ?? 'nis')));

    if (function_exists('hash_hkdf')) {
        $key = hash_hkdf('sha256', $master, 32, 'nis-v8-' . $purpose);
    } else {
        $key = hash_hmac('sha256', 'nis-v8-' . $purpose, $master, true);
    }

    $cache[$purpose] = $key;
    return $key;
}

function nis_b64url_encode(string $bin): string {
    return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
}

function nis_b64url_decode(string $str): ?string {
    $b64 = strtr($str, '-_', '+/');
    $rem = strlen($b64) % 4;
    if ($rem > 0) {
        $b64 .= str_repeat('=', 4 - $rem);
    }
    $dec = base64_decode($b64, true);
    return is_string($dec) ? $dec : null;
}

/**
 * Check if a stored string is already encrypted in ENCv1 (GCM) or ENCv1C (CBC+HMAC).
 */
function nis_is_encrypted_field(?string $val): bool {
    if (!is_string($val)) return false;
    return strncmp($val, 'ENCv1$', 6) === 0 || strncmp($val, 'ENCv1C$', 7) === 0;
}

/**
 * Encrypt plaintext into authenticated database storage format: ENCv1$<base64url(IV|TAG|CIPHERTEXT)>.
 * Returns empty string as-is, and avoids double-encrypting values that already carry ENCv1$.
 */
function nis_encrypt_field(string $plain, string $context = 'db'): string {
    if ($plain === '' || nis_is_encrypted_field($plain)) {
        return $plain;
    }

    $key = nis_crypto_subkey('field');
    if (function_exists('openssl_encrypt')) {
        $methods = openssl_get_cipher_methods(true);
        if (in_array('aes-256-gcm', $methods, true) || in_array('AES-256-GCM', $methods, true)) {
            $iv = random_bytes(12);
            $tag = '';
            $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, $context, 16);
            if ($cipher !== false && strlen($tag) === 16) {
                return 'ENCv1$' . nis_b64url_encode($iv . $tag . $cipher);
            }
        }
        // Fallback: AES-256-CBC + Encrypt-then-MAC (HMAC-SHA256)
        $iv = random_bytes(16);
        $cipher = openssl_encrypt($plain, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
        if ($cipher !== false) {
            $macKey = nis_crypto_subkey('field-mac');
            $mac = hash_hmac('sha256', $context . '|' . $iv . $cipher, $macKey, true);
            return 'ENCv1C$' . nis_b64url_encode($iv . $mac . $cipher);
        }
    }

    // Pure-PHP counter-stream + HMAC fallback if host disables OpenSSL extension
    $iv = random_bytes(16);
    $ivHex = bin2hex($iv);
    $keyHex = bin2hex($key);
    $cipher = nis_wire_cipher_stream($plain, $keyHex, $ivHex);
    $macKey = nis_crypto_subkey('field-mac');
    $mac = hash_hmac('sha256', $context . '|' . $iv . $cipher, $macKey, true);
    return 'ENCv1S$' . nis_b64url_encode($iv . $mac . $cipher);
}

/**
 * Decrypt a stored DB field back into original UTF-8 text.
 * - Backward compatible: legacy plaintext rows (not starting with ENCv1) are returned cleanly as-is.
 * - Tamper safe: invalid MAC or wrong context returns '' so tampered blobs never break rendering.
 */
function nis_decrypt_field(?string $stored, string $context = 'db'): string {
    if (!is_string($stored) || $stored === '') {
        return '';
    }

    if (strncmp($stored, 'ENCv1$', 6) === 0) {
        $raw = nis_b64url_decode(substr($stored, 6));
        if ($raw === null || strlen($raw) < 28 || !function_exists('openssl_decrypt')) {
            return '';
        }
        $iv = substr($raw, 0, 12);
        $tag = substr($raw, 12, 16);
        $cipher = substr($raw, 28);
        $key = nis_crypto_subkey('field');
        $plain = openssl_decrypt($cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, $context);
        return is_string($plain) ? $plain : '';
    }

    if (strncmp($stored, 'ENCv1C$', 7) === 0) {
        $raw = nis_b64url_decode(substr($stored, 7));
        if ($raw === null || strlen($raw) < 48 || !function_exists('openssl_decrypt')) {
            return '';
        }
        $iv = substr($raw, 0, 16);
        $mac = substr($raw, 16, 32);
        $cipher = substr($raw, 48);
        $macKey = nis_crypto_subkey('field-mac');
        $expected = hash_hmac('sha256', $context . '|' . $iv . $cipher, $macKey, true);
        if (!hash_equals($expected, $mac)) {
            return '';
        }
        $plain = openssl_decrypt($cipher, 'aes-256-cbc', nis_crypto_subkey('field'), OPENSSL_RAW_DATA, $iv);
        return is_string($plain) ? $plain : '';
    }

    if (strncmp($stored, 'ENCv1S$', 7) === 0) {
        $raw = nis_b64url_decode(substr($stored, 7));
        if ($raw === null || strlen($raw) < 48) {
            return '';
        }
        $iv = substr($raw, 0, 16);
        $mac = substr($raw, 16, 32);
        $cipher = substr($raw, 48);
        $macKey = nis_crypto_subkey('field-mac');
        $expected = hash_hmac('sha256', $context . '|' . $iv . $cipher, $macKey, true);
        if (!hash_equals($expected, $mac)) {
            return '';
        }
        return nis_wire_cipher_stream($cipher, bin2hex(nis_crypto_subkey('field')), bin2hex($iv));
    }

    // Legacy plaintext row prior to encryption activation
    return $stored;
}

// ----------------------------------------------------------------------------
// Row-Level Decryption Helpers (Keep API & View Code Clean and Bug-Free)
// ----------------------------------------------------------------------------
function nis_decrypt_lecture_row(array $row): array {
    foreach (['youtube_video_id', 'description', 'notes_text'] as $col) {
        if (array_key_exists($col, $row) && is_string($row[$col])) {
            $row[$col] = nis_decrypt_field($row[$col], 'lecture');
        }
    }
    return $row;
}

function nis_decrypt_question_row(array $row): array {
    foreach (['question_text', 'options_json', 'explanation'] as $col) {
        if (array_key_exists($col, $row) && is_string($row[$col])) {
            $row[$col] = nis_decrypt_field($row[$col], 'quiz');
        }
    }
    return $row;
}

function nis_decrypt_comment_row(array $row): array {
    if (array_key_exists('body', $row) && is_string($row['body'])) {
        $row['body'] = nis_decrypt_field($row['body'], 'comment');
    }
    return $row;
}

function nis_decrypt_message_row(array $row): array {
    if (array_key_exists('body', $row) && is_string($row['body'])) {
        $row['body'] = nis_decrypt_field($row['body'], 'message');
    }
    return $row;
}

function nis_decrypt_event_row(array $row): array {
    if (array_key_exists('details_json', $row) && is_string($row['details_json'])) {
        $row['details_json'] = nis_decrypt_field($row['details_json'], 'forensics');
    }
    return $row;
}

// ----------------------------------------------------------------------------
// Encrypted Stealth Portal Tokens: gate.php?token=PTK1_...
// ----------------------------------------------------------------------------
function nis_encrypt_portal_token(string $slug): string {
    $slug = trim($slug);
    if ($slug === '') return '';
    $key = nis_crypto_subkey('portal-token');

    if (function_exists('openssl_encrypt')) {
        $methods = openssl_get_cipher_methods(true);
        if (in_array('aes-256-gcm', $methods, true) || in_array('AES-256-GCM', $methods, true)) {
            $iv = random_bytes(12);
            $tag = '';
            $cipher = openssl_encrypt($slug, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, 'portal-slug', 16);
            if ($cipher !== false && strlen($tag) === 16) {
                return 'PTK1_' . nis_b64url_encode($iv . $tag . $cipher);
            }
        }
    }

    $iv = random_bytes(16);
    $cipher = nis_wire_cipher_stream($slug, bin2hex($key), bin2hex($iv));
    $mac = hash_hmac('sha256', 'portal-slug|' . $iv . $cipher, nis_crypto_subkey('portal-mac'), true);
    return 'PTK2_' . nis_b64url_encode($iv . $mac . $cipher);
}

function nis_decrypt_portal_token(string $token): string {
    $token = trim($token);
    if ($token === '') return '';
    $key = nis_crypto_subkey('portal-token');

    if (strncmp($token, 'PTK1_', 5) === 0 && function_exists('openssl_decrypt')) {
        $raw = nis_b64url_decode(substr($token, 5));
        if ($raw === null || strlen($raw) < 28) return '';
        $iv = substr($raw, 0, 12);
        $tag = substr($raw, 12, 16);
        $cipher = substr($raw, 28);
        $plain = openssl_decrypt($cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, 'portal-slug');
        return is_string($plain) ? trim($plain) : '';
    }

    if (strncmp($token, 'PTK2_', 5) === 0) {
        $raw = nis_b64url_decode(substr($token, 5));
        if ($raw === null || strlen($raw) < 48) return '';
        $iv = substr($raw, 0, 16);
        $mac = substr($raw, 16, 32);
        $cipher = substr($raw, 48);
        $expected = hash_hmac('sha256', 'portal-slug|' . $iv . $cipher, nis_crypto_subkey('portal-mac'), true);
        if (!hash_equals($expected, $mac)) return '';
        return trim(nis_wire_cipher_stream($cipher, bin2hex($key), bin2hex($iv)));
    }

    return '';
}

// ----------------------------------------------------------------------------
// Per-Session Portal Wire Encryption (X-NIS-Cipher: v1) — HMAC-SHA256 CTR + MAC
// Works identically over both localhost HTTP and production HTTPS without WebCrypto limits!
// ----------------------------------------------------------------------------
function nis_session_wire_key(): string {
    if (session_status() === PHP_SESSION_ACTIVE) {
        if (empty($_SESSION['nis_wire_key']) || !preg_match('/^[0-9a-f]{64}$/', (string)$_SESSION['nis_wire_key'])) {
            $_SESSION['nis_wire_key'] = bin2hex(random_bytes(32));
        }
        $GLOBALS['NIS_ACTIVE_WIRE_KEY'] = (string)$_SESSION['nis_wire_key'];
        return $GLOBALS['NIS_ACTIVE_WIRE_KEY'];
    }
    return (string)($GLOBALS['NIS_ACTIVE_WIRE_KEY'] ?? '');
}

/**
 * Counter-mode SHA-256 HMAC keystream XOR cipher matching NIS.wireCrypt() in assets/js/core.js.
 */
function nis_wire_cipher_stream(string $bytes, string $hexKey, string $ivHex): string {
    $rawKey = @hex2bin($hexKey);
    if (!is_string($rawKey) || $rawKey === '') {
        return '';
    }
    $len = strlen($bytes);
    if ($len === 0) return '';

    $out = '';
    $blocks = (int)ceil($len / 32);
    for ($blk = 0; $blk < $blocks; $blk++) {
        $pad = hash_hmac('sha256', $ivHex . ':' . $blk, $rawKey, true);
        $slice = substr($bytes, $blk * 32, 32);
        $out .= ($slice ^ substr($pad, 0, strlen($slice)));
    }
    return $out;
}

function nis_wire_encrypt_payload(array $payload, string $hexKey): array {
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
    if (!is_string($json)) $json = '{}';
    $ivHex = bin2hex(random_bytes(16));
    $cipherBytes = nis_wire_cipher_stream($json, $hexKey, $ivHex);
    $b64 = base64_encode($cipherBytes);
    $rawKey = hex2bin($hexKey);
    $mac = hash_hmac('sha256', 'v1|' . $ivHex . '|' . $b64, $rawKey);
    return [
        '_nis_cipher' => 'v1',
        'iv'          => $ivHex,
        'data'        => $b64,
        'mac'         => $mac,
    ];
}

function nis_wire_decrypt_payload(array $env, string $hexKey): ?array {
    if (($env['_nis_cipher'] ?? '') !== 'v1') return null;
    $ivHex = (string)($env['iv'] ?? '');
    $b64   = (string)($env['data'] ?? '');
    $mac   = strtolower((string)($env['mac'] ?? ''));
    if (!preg_match('/^[0-9a-f]{32}$/i', $ivHex) || $b64 === '' || !preg_match('/^[0-9a-f]{64}$/', $mac)) {
        return null;
    }
    $rawKey = @hex2bin($hexKey);
    if (!is_string($rawKey) || $rawKey === '') return null;
    $expectedMac = strtolower(hash_hmac('sha256', 'v1|' . $ivHex . '|' . $b64, $rawKey));
    if (!hash_equals($expectedMac, $mac)) {
        return null;
    }
    $cipherBytes = base64_decode($b64, true);
    if (!is_string($cipherBytes)) return null;
    $json = nis_wire_cipher_stream($cipherBytes, $hexKey, $ivHex);
    $dec = json_decode($json, true);
    return is_array($dec) ? $dec : null;
}

/**
 * Idempotently encrypt any legacy/seeded plaintext rows across core sensitive tables.
 */
function nis_encrypt_existing_db_rows(PDO $pdo): array {
    $counts = [
        'settings'   => 0,
        'lectures'   => 0,
        'questions'  => 0,
        'attempts'   => 0,
        'comments'   => 0,
        'revisions'  => 0,
        'messages'   => 0,
    ];

    try {
        // 1) Stealth Portal Slugs & Sovereign Usernames in edu_settings
        $stS = $pdo->query("SELECT setting_key, setting_value FROM edu_settings WHERE setting_key IN ('slug_ceo', 'slug_teacher', 'slug_leader', 'slug_recovery', 'slug_keyring', 'recovery_username', 'keyring_username')");
        $updS = $pdo->prepare("UPDATE edu_settings SET setting_value = ? WHERE setting_key = ?");
        foreach ($stS->fetchAll() as $r) {
            $val = (string)$r['setting_value'];
            if ($val !== '' && !nis_is_encrypted_field($val)) {
                $updS->execute([nis_encrypt_field($val, 'setting:' . $r['setting_key']), $r['setting_key']]);
                $counts['settings']++;
            }
        }

        // 2) Lectures (YouTube ID + description + notes)
        $stL = $pdo->query("SELECT id, youtube_video_id, description, notes_text FROM edu_lectures");
        $updL = $pdo->prepare("UPDATE edu_lectures SET youtube_video_id = ?, description = ?, notes_text = ? WHERE id = ?");
        foreach ($stL->fetchAll() as $r) {
            $y = (string)$r['youtube_video_id'];
            $d = (string)$r['description'];
            $n = (string)$r['notes_text'];
            if (($y !== '' && !nis_is_encrypted_field($y)) || ($d !== '' && !nis_is_encrypted_field($d)) || ($n !== '' && !nis_is_encrypted_field($n))) {
                $updL->execute([
                    nis_encrypt_field($y, 'lecture'),
                    nis_encrypt_field($d, 'lecture'),
                    nis_encrypt_field($n, 'lecture'),
                    (int)$r['id'],
                ]);
                $counts['lectures']++;
            }
        }

        // 3) Quiz Questions (question_text + options_json + explanation)
        $stQ = $pdo->query("SELECT id, question_text, options_json, explanation FROM edu_quiz_questions");
        $updQ = $pdo->prepare("UPDATE edu_quiz_questions SET question_text = ?, options_json = ?, explanation = ? WHERE id = ?");
        foreach ($stQ->fetchAll() as $r) {
            $qt = (string)$r['question_text'];
            $op = (string)$r['options_json'];
            $ex = (string)$r['explanation'];
            if (($qt !== '' && !nis_is_encrypted_field($qt)) || ($op !== '' && !nis_is_encrypted_field($op)) || ($ex !== '' && !nis_is_encrypted_field($ex))) {
                $updQ->execute([
                    nis_encrypt_field($qt, 'quiz'),
                    nis_encrypt_field($op, 'quiz'),
                    nis_encrypt_field($ex, 'quiz'),
                    (int)$r['id'],
                ]);
                $counts['questions']++;
            }
        }

        // 4) Quiz Attempts (frozen_snapshot_json + answers_json)
        $stA = $pdo->query("SELECT id, frozen_snapshot_json, answers_json FROM edu_quiz_attempts");
        $updA = $pdo->prepare("UPDATE edu_quiz_attempts SET frozen_snapshot_json = ?, answers_json = ? WHERE id = ?");
        foreach ($stA->fetchAll() as $r) {
            $sn = (string)$r['frozen_snapshot_json'];
            $an = (string)$r['answers_json'];
            if (($sn !== '' && !nis_is_encrypted_field($sn)) || ($an !== '' && !nis_is_encrypted_field($an))) {
                $updA->execute([
                    nis_encrypt_field($sn, 'attempt'),
                    nis_encrypt_field($an, 'attempt'),
                    (int)$r['id'],
                ]);
                $counts['attempts']++;
            }
        }

        // 5) Comments & Revisions
        $stC = $pdo->query("SELECT id, body FROM edu_comments");
        $updC = $pdo->prepare("UPDATE edu_comments SET body = ? WHERE id = ?");
        foreach ($stC->fetchAll() as $r) {
            $b = (string)$r['body'];
            if ($b !== '' && !nis_is_encrypted_field($b)) {
                $updC->execute([nis_encrypt_field($b, 'comment'), (int)$r['id']]);
                $counts['comments']++;
            }
        }

        $stR = $pdo->query("SELECT id, previous_body, new_body FROM edu_comment_revisions");
        $updR = $pdo->prepare("UPDATE edu_comment_revisions SET previous_body = ?, new_body = ? WHERE id = ?");
        foreach ($stR->fetchAll() as $r) {
            $pb = (string)$r['previous_body'];
            $nb = (string)$r['new_body'];
            if (($pb !== '' && !nis_is_encrypted_field($pb)) || ($nb !== '' && !nis_is_encrypted_field($nb))) {
                $updR->execute([
                    nis_encrypt_field($pb, 'comment'),
                    nis_encrypt_field($nb, 'comment'),
                    (int)$r['id'],
                ]);
                $counts['revisions']++;
            }
        }

        // 6) Private & Broadcast Messages
        $stM = $pdo->query("SELECT id, body FROM edu_messages");
        $updM = $pdo->prepare("UPDATE edu_messages SET body = ? WHERE id = ?");
        foreach ($stM->fetchAll() as $r) {
            $b = (string)$r['body'];
            if ($b !== '' && !nis_is_encrypted_field($b)) {
                $updM->execute([nis_encrypt_field($b, 'message'), (int)$r['id']]);
                $counts['messages']++;
            }
        }
    } catch (Throwable $e) {}

    return $counts;
}
