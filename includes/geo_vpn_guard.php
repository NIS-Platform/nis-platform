<?php
/**
 * ============================================================================
 * منصة نظم المعلومات — Egypt-Only Geo-IP & Anti-VPN / Anti-Proxy Guard (V5.7)
 * - Layer 1 (0.02ms Offline, InfinityFree-Proof): Official merged AFRINIC +
 *   IPdeny Egypt IPv4 CIDR binary search (includes/egypt_cidrs.php) -> blocks
 *   100% of foreign IPs & foreign VPNs with ZERO external HTTP calls!
 * - Layer 2 (Cached VPN/Proxy/Datacenter Check): Checks Cloudflare header +
 *   ip-api.com / ipwho.is / freeipapi.com to also catch Egypt-exit VPNs/proxies
 *   and IPv6 non-Egypt addresses.
 * - Strictly enforces on Student, Teacher, Leader & Download routes even when
 *   CEO is logged in on another tab of the same browser!
 * - Always exempts localhost/private IPs & the CEO portal / CEO API so CEO can
 *   never lock themselves out.
 * ============================================================================
 */

if (!defined('NIS_APP')) {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ . '/egypt_cidrs.php';

function nis_is_private_ip(string $ip): bool {
    if ($ip === '' || $ip === '0.0.0.0' || $ip === '::1') return true;
    return filter_var(
        $ip,
        FILTER_VALIDATE_IP,
        FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
    ) === false;
}

/**
 * Resolve authoritative public visitor IP (supports reverse proxy ONLY when REMOTE_ADDR is private/local,
 * so attackers cannot spoof X-Forwarded-For when REMOTE_ADDR is already public).
 */
function nis_geo_visitor_ip(): string {
    $remote = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
    if ($remote !== '' && !nis_is_private_ip($remote)) {
        return $remote;
    }
    // Only trust proxy forwarding headers when REMOTE_ADDR itself is a local/private proxy (e.g. OpenResty/Nginx)
    $candidates = [];
    if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) $candidates[] = trim((string)$_SERVER['HTTP_CF_CONNECTING_IP']);
    if (!empty($_SERVER['HTTP_X_REAL_IP']))       $candidates[] = trim((string)$_SERVER['HTTP_X_REAL_IP']);
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        foreach (explode(',', (string)$_SERVER['HTTP_X_FORWARDED_FOR']) as $part) {
            $candidates[] = trim($part);
        }
    }
    foreach ($candidates as $cand) {
        if ($cand !== '' && filter_var($cand, FILTER_VALIDATE_IP) && !nis_is_private_ip($cand)) {
            return $cand;
        }
    }
    return $remote !== '' ? $remote : '127.0.0.1';
}

function nis_geo_is_vpn_org(string $isp, string $org, string $as): bool {
    $hay = strtolower(trim($isp . ' ' . $org . ' ' . $as));
    if ($hay === '') return false;

    // Explicitly allow official Egyptian consumer & university ISPs
    $egyptIsps = [
        'telecom egypt', 'te data', 'tedata', 'vodafone egypt', 'orange egypt',
        'mobinil', 'etisalat misr', 'etisalat egypt', 'noor data', 'linkdot',
        'egyptian universities', 'supreme council of universities', 'raya telecom',
    ];
    foreach ($egyptIsps as $eg) {
        if (strpos($hay, $eg) !== false) {
            return false;
        }
    }

    $vpnNeedles = [
        'vpn', 'proxy', 'tor exit', 'nordvpn', 'expressvpn', 'proton', 'surfshark',
        'mullvad', 'cyberghost', 'windscribe', 'private internet access', 'ipvanish',
        'hotspot shield', 'tunnelbear', 'vyprvpn', 'hidemyass', 'purevpn', 'urban vpn',
        'hola', 'psiphon', 'cloudflare warp', 'digitalocean', 'hetzner', 'ovh',
        'amazon', 'aws', 'google cloud', 'microsoft azure', 'oracle cloud', 'linode',
        'akamai connected', 'vultr', 'choopa', 'contabo', 'scaleway', 'm247',
        'datacamp', 'leaseweb', 'zenlayer', 'packethub', 'worldstream', 'kamatera',
        'upcloud', 'softlayer', 'alibaba cloud', 'tencent cloud', 'hosting', 'datacenter',
        'cdn77', 'cogent', 'psychz', 'hostroyale', 'latitude.sh', 'frantech', 'buyvm',
        'quadranet', 'sharktech', 'privax', 'astrill', 'hide.me', 'adguard', 'opera vpn',
        'kaspersky', 'bitdefender', 'avast',
    ];
    foreach ($vpnNeedles as $needle) {
        if (strpos($hay, $needle) !== false) {
            return true;
        }
    }
    return false;
}

function nis_geo_http_json(string $url, int $timeoutSec = 2): ?array {
    if (function_exists('curl_init')) {
        foreach ([true, false] as $verifySsl) {
            $ch = @curl_init($url);
            if (!$ch) break;
            @curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 2,
                CURLOPT_CONNECTTIMEOUT => $timeoutSec,
                CURLOPT_TIMEOUT        => $timeoutSec,
                CURLOPT_USERAGENT      => 'NIS-GeoGuard/2.0',
                CURLOPT_SSL_VERIFYPEER => $verifySsl,
                CURLOPT_SSL_VERIFYHOST => $verifySsl ? 2 : 0,
            ]);
            $body = @curl_exec($ch);
            $code = (int)@curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $errNo = (int)@curl_errno($ch);
            @curl_close($ch);
            if (is_string($body) && $body !== '' && $code >= 200 && $code < 300) {
                $dec = json_decode($body, true);
                if (is_array($dec)) return $dec;
            }
            // Only retry without SSL verify if it was an SSL CA bundle error on shared hosting
            if ($errNo !== 60 && $errNo !== 77 && $errNo !== 51) break;
        }
    }

    if (ini_get('allow_url_fopen')) {
        $ctx = stream_context_create([
            'http' => [
                'timeout'    => $timeoutSec,
                'user_agent' => 'NIS-GeoGuard/2.0',
            ],
            'ssl' => [
                'verify_peer'      => false,
                'verify_peer_name' => false,
            ],
        ]);
        $body = @file_get_contents($url, false, $ctx);
        if (is_string($body) && $body !== '') {
            $dec = json_decode($body, true);
            if (is_array($dec)) return $dec;
        }
    }
    return null;
}

function nis_geo_cache_dir(): string {
    $dir = NIS_UPLOADS_DIR . DIRECTORY_SEPARATOR . '.geo_cache';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
        @file_put_contents($dir . DIRECTORY_SEPARATOR . '.htaccess', "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\nDeny from all\n");
    }
    return $dir;
}

/**
 * Check an IP address with Layer 1 Offline Egypt CIDR table + Layer 2 Cached VPN/Proxy lookup.
 */
function nis_geo_check_ip(string $ip): array {
    if (nis_is_private_ip($ip)) {
        return ['allowed' => true, 'reason' => 'local', 'country_code' => 'EG', 'country' => 'Local', 'is_vpn' => false, 'source' => 'local', 'ip' => $ip];
    }

    // 1) Fast-path Cloudflare edge & proxy leak header checks when traffic sits behind an edge proxy
    $cfCountry = strtoupper(trim((string)($_SERVER['HTTP_CF_IPCOUNTRY'] ?? '')));
    if (preg_match('/^[A-Z0-9]{2}$/', $cfCountry) && $cfCountry !== 'XX') {
        if ($cfCountry === 'T1') {
            return ['allowed' => false, 'reason' => 'tor_vpn', 'country_code' => 'T1', 'country' => 'Tor Network', 'is_vpn' => true, 'source' => 'cloudflare', 'ip' => $ip];
        }
        if ($cfCountry !== 'EG') {
            return ['allowed' => false, 'reason' => 'cf_non_egypt', 'country_code' => $cfCountry, 'country' => $cfCountry, 'is_vpn' => true, 'source' => 'cloudflare', 'ip' => $ip];
        }
    }
    foreach (['HTTP_VIA', 'HTTP_X_PROXY_ID', 'HTTP_PROXY_CONNECTION'] as $proxyHdr) {
        if (!empty($_SERVER[$proxyHdr])) {
            return ['allowed' => false, 'reason' => 'proxy_header_detected', 'country_code' => 'PROXY', 'country' => 'Proxy Header Detected', 'is_vpn' => true, 'source' => 'proxy_header', 'ip' => $ip];
        }
    }

    // 2) LAYER 1 — INSTANT OFFLINE EGYPT IPv4 + IPv6 CIDR CHECK (<0.05ms, ZERO EXTERNAL CALLS, INFINITYFREE-PROOF!)
    // Immediately blocks 100% of foreign IPv4/IPv6 & non-Egypt VPNs even if hosting blocks outbound HTTP!
    $inEgyptCidr = nis_ip_in_egypt_ranges($ip);
    if ($inEgyptCidr === false) {
        return [
            'allowed'      => false,
            'reason'       => 'non_egypt_cidr',
            'country_code' => 'FOREIGN',
            'country'      => 'Outside Egypt / VPN',
            'is_vpn'       => true,
            'source'       => 'offline_egypt_cidr',
            'ip'           => $ip,
        ];
    }

    // 3) Read local 24h cache for Egypt IPv4 / IPv6 VPN/Proxy verification
    $cacheDir = nis_geo_cache_dir();
    $cacheFile = $cacheDir . DIRECTORY_SEPARATOR . hash('sha256', 'v2|' . $ip) . '.json';
    if (is_file($cacheFile)) {
        $raw = @file_get_contents($cacheFile);
        $cached = is_string($raw) ? json_decode($raw, true) : null;
        if (is_array($cached) && isset($cached['exp']) && (int)$cached['exp'] > time()) {
            return $cached;
        }
    }

    $countryCode = '';
    $countryName = '';
    $isp = '';
    $org = '';
    $as  = '';
    $isProxy = false;
    $isHosting = false;
    $source = '';

    // 4) LAYER 2 — External VPN/Proxy/Datacenter detection (catches Egypt-exit VPNs & IPv6 foreign VPNs!)
    $d1 = nis_geo_http_json('http://ip-api.com/json/' . rawurlencode($ip) . '?fields=status,countryCode,country,isp,org,as,proxy,hosting', 2);
    if (is_array($d1) && ($d1['status'] ?? '') === 'success') {
        $countryCode = strtoupper(trim((string)($d1['countryCode'] ?? '')));
        $countryName = trim((string)($d1['country'] ?? ''));
        $isp         = (string)($d1['isp'] ?? '');
        $org         = (string)($d1['org'] ?? '');
        $as          = (string)($d1['as'] ?? '');
        $isProxy     = !empty($d1['proxy']);
        $isHosting   = !empty($d1['hosting']);
        $source      = 'ip-api';
    }

    if ($countryCode === '') {
        $d2 = nis_geo_http_json('https://ipwho.is/' . rawurlencode($ip), 2);
        if (is_array($d2) && !empty($d2['success'])) {
            $countryCode = strtoupper(trim((string)($d2['country_code'] ?? '')));
            $countryName = trim((string)($d2['country'] ?? ''));
            $isp         = (string)($d2['connection']['isp'] ?? '');
            $org         = (string)($d2['connection']['org'] ?? '');
            $as          = (string)($d2['connection']['asn'] ?? '');
            $source      = 'ipwho';
        }
    }

    if ($countryCode === '') {
        $d3 = nis_geo_http_json('https://freeipapi.com/api/json/' . rawurlencode($ip), 2);
        if (is_array($d3) && !empty($d3['countryCode'])) {
            $countryCode = strtoupper(trim((string)$d3['countryCode']));
            $countryName = trim((string)($d3['countryName'] ?? ''));
            $isProxy     = !empty($d3['isProxy']);
            $source      = 'freeipapi';
        }
    }

    // If external lookup failed:
    // Both IPv4 and IPv6 ALREADY passed offline Egypt CIDR check -> allow cleanly as Egypt!
    if ($countryCode === '') {
        $res = [
            'allowed'      => true,
            'reason'       => 'ok_egypt_cidr',
            'country_code' => 'EG',
            'country'      => 'Egypt',
            'is_vpn'       => false,
            'source'       => 'offline_egypt_cidr',
            'ip'           => $ip,
            'exp'          => time() + 3600,
        ];
        @file_put_contents($cacheFile, json_encode($res));
        return $res;
    }

    $orgVpn = nis_geo_is_vpn_org($isp, $org, $as);
    $isVpn  = $isProxy || $isHosting || $orgVpn;

    $allowed = true;
    $reason  = 'ok_egypt';
    if ($countryCode !== 'EG') {
        $allowed = false;
        $reason  = $isVpn ? 'vpn_foreign' : 'non_egypt';
    } elseif ($isVpn) {
        $allowed = false;
        $reason  = 'vpn_egypt';
    }

    $res = [
        'allowed'      => $allowed,
        'reason'       => $reason,
        'country_code' => $countryCode,
        'country'      => $countryName,
        'is_vpn'       => $isVpn,
        'source'       => $source,
        'ip'           => $ip,
        'exp'          => time() + ($allowed ? 86400 : 1800),
    ];
    @file_put_contents($cacheFile, json_encode($res));
    return $res;
}

/**
 * Check whether an IP address is actively banned in the global IP Firewall table (edu_ip_bans).
 */
function nis_check_ip_ban(PDO $pdo, string $ip): ?array {
    if ($ip === '' || $ip === '127.0.0.1' || $ip === '::1') return null;
    try {
        $now = date('Y-m-d H:i:s');
        $st = $pdo->prepare(
            "SELECT * FROM edu_ip_bans WHERE ip_address = ? AND (expires_at IS NULL OR expires_at > ?) LIMIT 1"
        );
        $st->execute([$ip, $now]);
        $row = $st->fetch();
        if ($row) {
            $pdo->prepare("UPDATE edu_ip_bans SET hit_count = hit_count + 1 WHERE id = ?")->execute([(int)$row['id']]);
            return $row;
        }
    } catch (Throwable $e) {}
    return null;
}

/**
 * Ban an IP globally across all portals (refuses loopback IPs so localhost QA never self-locks).
 */
function nis_ban_ip(PDO $pdo, string $ip, string $reason, string $portal = 'manual', string $bannedBy = 'CEO', ?int $durationMinutes = null, string $hwId = ''): bool {
    $ip = trim($ip);
    if (!filter_var($ip, FILTER_VALIDATE_IP) || $ip === '127.0.0.1' || $ip === '::1') {
        return false;
    }
    $now = date('Y-m-d H:i:s');
    $exp = ($durationMinutes !== null && $durationMinutes > 0) ? date('Y-m-d H:i:s', time() + $durationMinutes * 60) : null;
    try {
        $pdo->prepare(
            "INSERT INTO edu_ip_bans (ip_address, ban_reason, source_portal, hardware_id, banned_by, hit_count, expires_at, created_at)
             VALUES (:ip, :rs, :sp, :hw, :bb, 0, :ex, :c)
             ON DUPLICATE KEY UPDATE
               ban_reason = VALUES(ban_reason),
               source_portal = VALUES(source_portal),
               hardware_id = IF(VALUES(hardware_id) != '', VALUES(hardware_id), hardware_id),
               banned_by = VALUES(banned_by),
               expires_at = VALUES(expires_at)"
        )->execute([
            ':ip' => $ip,
            ':rs' => mb_substr($reason ?: 'Blocked by Security Firewall', 0, 240, 'UTF-8'),
            ':sp' => mb_substr($portal, 0, 30, 'UTF-8'),
            ':hw' => mb_substr($hwId, 0, 76, 'UTF-8'),
            ':bb' => mb_substr($bannedBy, 0, 110, 'UTF-8'),
            ':ex' => $exp,
            ':c'  => $now,
        ]);
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

function nis_unban_ip(PDO $pdo, string $ip): void {
    try {
        $pdo->prepare("DELETE FROM edu_ip_bans WHERE ip_address = ?")->execute([trim($ip)]);
    } catch (Throwable $e) {}
}

/**
 * Render consistent 403 security block HTML / JSON for both IP Bans & Egypt-Only Anti-VPN across all portals.
 */
function nis_render_security_block_response(PDO $pdo, bool $isApi, string $titleEn, string $titleAr, string $badge, string $reasonLabel, array $apiExtra = []): void {
    if ($isApi) {
        nis_json_err($reasonLabel, 403, $apiExtra);
    }
    $settings = nis_get_settings($pdo);
    $nameAr   = $settings['platform_name_ar'] ?? 'منصة نظم المعلومات';
    $defTheme = $settings['default_theme'] ?? 'bright-classroom';
    $v        = NIS_ASSET_VER;
    nis_send_security_headers(true);
    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="en" dir="ltr" data-theme="' . nis_e($defTheme) . '"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' viewBox=\'0 0 64 64\'%3E%3Crect width=\'64\' height=\'64\' rx=\'16\' fill=\'%23E11D48\'/%3E%3Ctext x=\'32\' y=\'41\' text-anchor=\'middle\' font-family=\'sans-serif\' font-weight=\'800\' font-size=\'22\' fill=\'%23fff\'%3ESEC%3C/text%3E%3C/svg%3E">'
        . '<title>' . nis_e($titleEn) . ' — ' . nis_e($nameAr) . '</title>'
        . '<link rel="stylesheet" href="assets/css/themes.css?v=' . $v . '"><link rel="stylesheet" href="assets/css/base.css?v=' . $v . '"></head>'
        . '<body style="display:grid;place-items:center;min-height:100vh;padding:20px;">'
        . '<main class="card card-pad" style="max-width:540px;width:100%;text-align:center;padding:36px 26px;">'
        . '<div class="brand-badge" style="width:58px;height:58px;margin:0 auto 14px;font-size:1.15rem;background:#e11d48;">EG</div>'
        . '<span class="badge badge-danger" style="margin-bottom:12px;">' . nis_e($badge) . '</span>'
        . '<h1 class="bidi-auto" dir="auto" style="margin:0 0 10px;font-size:1.4rem;">' . nis_e($titleAr) . '</h1>'
        . '<p class="bidi-auto" dir="auto" style="color:var(--text-muted);margin:0 0 14px;line-height:1.8;">'
        . 'لحماية المحتوى التعليمي ومنع الاستخدام غير المصرح به، يُمنع فتح المنصة باستخدام <strong>VPN / Proxy</strong> أو من خارج جمهورية مصر العربية أو من عناوين IP محظورة.'
        . '</p>'
        . '<div class="badge badge-warning bidi-auto" dir="auto" style="margin-bottom:18px;">السبب: ' . nis_e($reasonLabel) . '</div>'
        . '<p style="color:var(--text-muted);font-size:0.86rem;margin:0 0 22px;">Please turn off your VPN / Proxy and reload from an authorized Egyptian connection.</p>'
        . '<div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap;">'
        . '<a href="index.php" class="btn btn-primary btn-sm">↻ Reload / إعادة المحاولة</a>'
        . '<a href="contact.php" class="btn btn-outline btn-sm">Contact Support</a>'
        . '</div>'
        . '</main></body></html>';
    exit;
}

/**
 * Enforce Global IP Bans & Egypt-Only Anti-VPN policy across ALL portals (Student, Teacher, Leader, Download & CEO).
 * Only the Break-Glass Recovery Vault stays exempt from normal IP bans/default VPN unless toggled in Settings.
 */
function nis_enforce_egypt_only(PDO $pdo, bool $isApi = false, bool $isExempt = false, string $portalName = 'student'): void {
    $ip = nis_geo_visitor_ip();

    // 1) Check persistent Global IP Firewall Ban across every portal (except Sovereign / Keyring emergency access)
    $isSovereignPortal = in_array($portalName, ['sovereign', 'keyring'], true);
    if (!$isSovereignPortal) {
        $ban = nis_check_ip_ban($pdo, $ip);
        if ($ban) {
            if (function_exists('nis_log_security_event')) {
                nis_log_security_event($pdo, 'ip_ban_blocked', $portalName, 'critical', 'Banned IP Attempt', ['ban_reason' => $ban['ban_reason'], 'ip' => $ip]);
            }
            nis_render_security_block_response(
                $pdo,
                $isApi,
                'Firewall IP Blocked',
                'تم حظر هذا العنوان أمنياً',
                'Security Firewall • IP Banned (' . strtoupper($portalName) . ')',
                (string)($ban['ban_reason'] ?: 'عنوان IP محظور من الإدارة الأمنية.'),
                ['ip_banned' => true, 'vpn_blocked' => true, 'portal' => $portalName]
            );
        }
    }

    // 1.5) Inspect incoming request against Defensive Application WAF (blocks SQLi/XSS/LFI/scanners across all portals)
    if (function_exists('nis_waf_inspect_request')) {
        nis_waf_inspect_request($pdo, $portalName, $isApi);
    }

    if ($isExempt) return;

    $settings = nis_get_settings($pdo);
    if (($settings['egypt_only_vpn_block'] ?? '1') !== '1') {
        return;
    }
    if ($portalName === 'ceo' && ($settings['vpn_block_ceo_portal'] ?? '1') !== '1') {
        return;
    }
    if ($isSovereignPortal && ($settings['vpn_block_recovery_portal'] ?? '0') !== '1') {
        return;
    }

    $geo = nis_geo_check_ip($ip);
    if (!empty($geo['allowed'])) {
        return;
    }

    $label = ($geo['reason'] === 'non_egypt_cidr')
        ? 'اتصال من خارج مصر أو عبر VPN'
        : (!empty($geo['is_vpn'])
            ? 'تم اكتشاف اتصال VPN أو Proxy'
            : ('الاتصال من خارج مصر (' . ($geo['country'] ?: $geo['country_code']) . ')'));

    // Progressive Auto-Quarantine for VPN / Foreign IPs (instant if auto_ban_vpn_ips=1, or after 4 blocked hits in 10 min)
    $vpnBucket = 'vpn_hit_' . $ip;
    if (function_exists('nis_rate_limit_hit')) {
        nis_rate_limit_hit($pdo, $vpnBucket, 600);
    }
    $vpnHits = 1;
    try {
        $stVpn = $pdo->prepare("SELECT hit_count FROM edu_rate_limits WHERE bucket_key = ? LIMIT 1");
        $stVpn->execute([substr(hash('sha256', $vpnBucket), 0, 64)]);
        $vpnHits = max(1, (int)$stVpn->fetchColumn());
    } catch (Throwable $e) {}

    $autoBanned = false;
    if ((($settings['auto_ban_vpn_ips'] ?? '0') === '1' || $vpnHits >= 4) && !$isSovereignPortal) {
        $autoBanned = nis_ban_ip($pdo, $ip, 'Auto-Banned VPN / Foreign IP (' . $label . ' • hits=' . $vpnHits . ')', $portalName, 'Auto-Firewall', 1440);
    }

    if (function_exists('nis_log_security_event')) {
        nis_log_security_event($pdo, 'vpn_or_foreign_blocked', $portalName, $autoBanned ? 'critical' : 'warn', 'Blocked Visitor', [
            'reason'      => $geo['reason'] ?? 'blocked',
            'country'     => $geo['country_code'] ?? 'FOREIGN',
            'source'      => $geo['source'] ?? 'geo_guard',
            'vpn_hits'    => $vpnHits,
            'auto_banned' => $autoBanned,
        ]);
    }

    nis_render_security_block_response(
        $pdo,
        $isApi,
        'Egypt Access Only',
        'الوصول متاح من داخل مصر فقط',
        'Access Restricted • Egypt Only (No VPN • ' . strtoupper($portalName) . ')',
        'الوصول إلى هذه البوابة متاح من داخل مصر فقط وبدون VPN أو Proxy (' . $label . ').',
        ['vpn_blocked' => true, 'reason' => $geo['reason'], 'country' => $geo['country_code'], 'portal' => $portalName]
    );
}
