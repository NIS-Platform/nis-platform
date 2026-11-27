<?php
/**
 * ============================================================================
 * منصة نظم المعلومات — Defensive Application WAF & Progressive Quarantine (V8.0)
 * جدار حماية الطلبات (GET / POST / Headers) ضد ثغرات الحقن وأدوات الفحص العشوائي
 *
 * SECURITY DESIGN PRINCIPLE:
 *   When an attacker probes GET/POST parameters with SQLi, XSS, LFI, null bytes,
 *   or automated exploit scanners (`sqlmap`, `nikto`, `nuclei`, etc.), the server
 *   NEVER sends CPU/browser "overload" bombs (which are unsafe and waste hosting
 *   Entry Processes). Instead, it drops the request in < 0.2ms with HTTP 403 +
 *   `Connection: close`, logs full IP/HW/UA forensics into `edu_security_events`,
 *   and progressively auto-quarantines repeat attackers into `edu_ip_bans`!
 * ============================================================================
 */

if (!defined('NIS_APP')) {
    http_response_code(403);
    exit('Forbidden');
}

/**
 * Inspect an associative array of input keys (route/identifier fields get full SQLi/XSS/LFI checks;
 * educational rich-text fields only reject null bytes & PHP wrapper exploits to avoid false positives).
 */
function nis_waf_scan_fields(array $data, bool $strictAllKeys = false): ?array {
    $routingKeys = [
        'action', 'portal', 'p', 'token', 'username', 'student_code', 'ip',
        'slug_ceo', 'slug_teacher', 'slug_leader', 'channel_key', 'target_role',
        'role', 'filter', 'decision', 'run_token', 'hw_id', 'device_fp',
        'min_devices', 'qimg', 'id', 'quiz_id', 'lecture_id', 'subject_id',
        'section_id', 'student_id', 'teacher_id', 'leader_id', 'comment_id',
    ];

    $sqliRe = '/(?:\bunion\b[\s\/\*]+\b(?:all[\s\/\*]+)?select\b|\binformation_schema\b|\b(?:sleep|benchmark)\s*\(|\bwaitfor\s+delay\b|\binto\s+(?:outfile|dumpfile)\b|\bload_file\s*\(|(?:\'|\"|\b1\s*=\s*1)\s*(?:or|and)\s*(?:\'1\'\s*=\s*\'1|\"1\"\s*=\s*\"1|1\s*=\s*1))/i';
    $xssRe  = '/(?:<\s*script\b|javascript\s*:|vbscript\s*:|on(?:error|load|mouseover|focus|toggle|click)\s*=|<\s*(?:iframe|object|embed|svg)\b[^>]*on)/i';
    $lfiRe  = '/(?:\.\.\/|\.\.\\\\|\/etc\/passwd\b|\/proc\/self\b|(?:php|phar|expect|zip|data):\/\/(?:filter|input))/i';
    $wrapRe = '/(?:php|phar|expect):\/\/filter/i';

    foreach ($data as $k => $v) {
        $keyStr = is_string($k) ? $k : (string)$k;
        if ($strictAllKeys && (strpos($keyStr, "\0") !== false || preg_match($sqliRe, $keyStr) || preg_match($xssRe, $keyStr) || preg_match($lfiRe, $keyStr))) {
            return ['rule' => 'malicious_param_key', 'sample' => substr($keyStr, 0, 100)];
        }

        if (is_array($v)) {
            $sub = nis_waf_scan_fields($v, $strictAllKeys);
            if ($sub !== null) return $sub;
            continue;
        }
        if (!is_scalar($v)) continue;

        $val = (string)$v;
        if ($val === '') continue;

        if (strpos($val, "\0") !== false || preg_match($wrapRe, $val)) {
            return ['rule' => 'null_or_stream_wrapper', 'sample' => substr($val, 0, 100)];
        }

        $isStrictKey = $strictAllKeys || in_array(strtolower($keyStr), $routingKeys, true);
        if ($isStrictKey) {
            if (preg_match($sqliRe, $val)) {
                return ['rule' => 'sqli_probe', 'sample' => substr($keyStr . '=' . $val, 0, 100)];
            }
            if (preg_match($xssRe, $val)) {
                return ['rule' => 'xss_probe', 'sample' => substr($keyStr . '=' . $val, 0, 100)];
            }
            if (preg_match($lfiRe, $val)) {
                return ['rule' => 'lfi_traversal_probe', 'sample' => substr($keyStr . '=' . $val, 0, 100)];
            }
        }
    }

    return null;
}

/**
 * Trigger immediate HTTP 403 WAF drop, log forensic evidence, and auto-ban repeat attackers.
 */
function nis_waf_drop(PDO $pdo, string $portal, bool $isApi, string $rule, string $sample = '', bool $immediateBan = false): void {
    $ip = function_exists('nis_geo_visitor_ip') ? nis_geo_visitor_ip() : nis_client_ip();

    // Record strike counter in DB (auto-bans at 3 strikes in 15 min, or instantly for exploit scanners)
    $strikeKey = 'waf_strike_' . $ip;
    $bannedNow = false;
    if (function_exists('nis_rate_limit_hit')) {
        nis_rate_limit_hit($pdo, $strikeKey, 900);
    }

    $strikeCount = 1;
    try {
        $bk = substr(hash('sha256', $strikeKey), 0, 64);
        $st = $pdo->prepare("SELECT hit_count FROM edu_rate_limits WHERE bucket_key = ? LIMIT 1");
        $st->execute([$bk]);
        $strikeCount = max(1, (int)$st->fetchColumn());
    } catch (Throwable $e) {}

    if (($immediateBan || $strikeCount >= 3) && !in_array($portal, ['sovereign', 'keyring'], true) && function_exists('nis_ban_ip')) {
        $bannedNow = nis_ban_ip(
            $pdo,
            $ip,
            'Auto-Banned by WAF Shield (' . $rule . ' • strikes=' . $strikeCount . ')',
            $portal,
            'WAF-Shield',
            1440
        );
    }

    if (function_exists('nis_log_security_event')) {
        nis_log_security_event($pdo, $immediateBan ? 'waf_scanner_blocked' : 'waf_attack_blocked', $portal, 'critical', 'Blocked Attacker', [
            'rule'       => $rule,
            'strikes'    => $strikeCount,
            'auto_banned'=> $bannedNow,
            'sample'     => mb_substr($sample, 0, 100, 'UTF-8'),
            'method'     => (string)($_SERVER['REQUEST_METHOD'] ?? ''),
            'uri'        => substr((string)($_SERVER['REQUEST_URI'] ?? ''), 0, 160),
        ]);
    }

    if (!headers_sent()) {
        header('Connection: close');
    }
    if ($isApi) {
        nis_json_err('تعذر إتمام الطلب غير المصرح به.', 403, [
            'waf_blocked' => true,
            'rule'        => $rule,
            'auto_banned' => $bannedNow,
        ]);
    }

    nis_send_security_headers(true);
    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>403 Access Denied</title>'
        . '<style>body{margin:0;min-height:100vh;display:grid;place-items:center;font-family:system-ui,sans-serif;background:#090d16;color:#f8fafc;padding:20px}main{max-width:480px;text-align:center;background:#111827;border:1px solid #ef4444;border-radius:16px;padding:28px}span{display:inline-block;padding:4px 10px;border-radius:999px;background:#7f1d1d;color:#fecaca;font-size:12px;font-weight:700}p{color:#94a3b8;line-height:1.6}</style></head>'
        . '<body><main><span>HTTP 403 • ACCESS DENIED</span><h1>Request Denied</h1>'
        . '<p>Your request could not be completed. Please return to the platform homepage or contact support.</p>'
        . '</main></body></html>';
    exit;
}

/**
 * Inspect incoming HTTP request (Method, Query, Headers, Scanner UA & Payload).
 */
function nis_waf_inspect_request(PDO $pdo, string $portal = 'public', bool $isApi = false): void {
    static $alreadyChecked = false;
    if ($alreadyChecked) return;
    $alreadyChecked = true;

    // 1) Restrict HTTP methods strictly
    $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if (!in_array($method, ['GET', 'POST', 'HEAD', 'OPTIONS'], true)) {
        nis_waf_drop($pdo, $portal, $isApi, 'method_tamper', $method, true);
    }

    // 2) Reject binary null-bytes or huge malformed query strings
    $rawUri = (string)($_SERVER['REQUEST_URI'] ?? '');
    $rawQs  = (string)($_SERVER['QUERY_STRING'] ?? '');
    if (stripos($rawUri, '%00') !== false || strpos($rawUri, "\0") !== false || strpos($rawQs, "\0") !== false) {
        nis_waf_drop($pdo, $portal, $isApi, 'null_byte_uri', substr($rawUri, 0, 100), true);
    }
    if (strlen($rawQs) > 2048) {
        nis_waf_drop($pdo, $portal, $isApi, 'oversized_query', 'len=' . strlen($rawQs), false);
    }

    // 3) Automated vulnerability scanner detection (instant 24h quarantine)
    $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    if ($ua !== '' && preg_match('/\b(sqlmap|nikto|acunetix|nessus|havij|nmap|masscan|zgrab|dirbuster|gobuster|nuclei|wfuzz|commix)\b/i', $ua, $um)) {
        nis_waf_drop($pdo, $portal, $isApi, 'scanner_ua:' . strtolower($um[1]), substr($ua, 0, 100), true);
    }

    // 4) Inspect all $_GET parameters & raw decoded query string strictly
    if (!empty($_GET)) {
        $hit = nis_waf_scan_fields($_GET, true);
        if ($hit !== null) {
            nis_waf_drop($pdo, $portal, $isApi, $hit['rule'], $hit['sample'], false);
        }
    }
    $decodedQs = urldecode($rawQs);
    if ($decodedQs !== '' && preg_match('/(?:\.\.\/|\.\.\\\\|\/etc\/passwd\b|<\s*script\b|\bunion\b[\s\/\*]+\bselect\b)/i', $decodedQs)) {
        nis_waf_drop($pdo, $portal, $isApi, 'raw_qs_exploit', substr($decodedQs, 0, 100), false);
    }

    // 5) Inspect POST / plaintext JSON payload cleanly (encrypted _nis_cipher envelopes are inspected post-decrypt in nis_read_input)
    if ($method === 'POST') {
        if (!empty($_POST)) {
            $hitP = nis_waf_scan_fields($_POST, false);
            if ($hitP !== null) {
                nis_waf_drop($pdo, $portal, $isApi, $hitP['rule'], $hitP['sample'], false);
            }
        }
        $ct = (string)($_SERVER['CONTENT_TYPE'] ?? '');
        if (stripos($ct, 'application/json') !== false) {
            if (!array_key_exists('NIS_RAW_INPUT_CACHE', $GLOBALS)) {
                $GLOBALS['NIS_RAW_INPUT_CACHE'] = (string)file_get_contents('php://input', false, null, 0, 1048577);
            }
            $rawBody = (string)$GLOBALS['NIS_RAW_INPUT_CACHE'];
            if (strlen($rawBody) <= 1048576) {
                $dec = json_decode($rawBody, true);
                if (is_array($dec)) {
                    if (isset($dec['_nis_cipher'])) {
                        $wireKey = function_exists('nis_session_wire_key') ? nis_session_wire_key() : '';
                        $plainArr = ($wireKey !== '' && function_exists('nis_wire_decrypt_payload'))
                            ? nis_wire_decrypt_payload($dec, $wireKey)
                            : null;
                        if ($plainArr === null) {
                            if (function_exists('nis_log_security_event')) {
                                nis_log_security_event($pdo, 'waf_cipher_tamper', $portal, 'critical', 'Cipher Tamper Attempt', ['uri' => substr($rawUri, 0, 140)]);
                            }
                            nis_json_err('فشل التحقق من التشفير الأمني للطلب (Invalid Cipher Envelope).', 400, ['cipher_error' => true, 'waf_blocked' => true]);
                        }
                        $GLOBALS['NIS_DECODED_INPUT_CACHE'] = $plainArr;
                        $hitJ = nis_waf_scan_fields($plainArr, false);
                        if ($hitJ !== null) {
                            nis_waf_drop($pdo, $portal, $isApi, $hitJ['rule'], $hitJ['sample'], false);
                        }
                    } else {
                        $hitJ = nis_waf_scan_fields($dec, false);
                        if ($hitJ !== null) {
                            nis_waf_drop($pdo, $portal, $isApi, $hitJ['rule'], $hitJ['sample'], false);
                        }
                    }
                }
            }
        }
    }
}
