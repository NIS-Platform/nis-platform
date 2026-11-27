<?php
/**
 * ============================================================================
 * منصة نظم المعلومات — Security Hardening, CSP Headers, GZIP & Rate Limiter
 * ============================================================================
 */

if (!defined('NIS_APP')) {
    http_response_code(403);
    exit('Forbidden');
}

function nis_send_security_headers(bool $isHtml = true): void {
    if (headers_sent()) return;

    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: no-referrer');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), display-capture=(), payment=(), usb=()');
    header('Cross-Origin-Opener-Policy: same-origin-allow-popups');
    header('Cross-Origin-Resource-Policy: same-origin');
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
    if ($isHttps) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains; preload');
    }
    header_remove('X-Powered-By');

    if ($isHtml) {
        // Strict Content-Security-Policy blocking unauthorized injected scripts/frames
        $cspParts = [
            "default-src 'self'",
            "script-src 'self' https://www.youtube.com https://s.ytimg.com",
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
            "font-src 'self' https://fonts.gstatic.com data:",
            "img-src 'self' data: blob: https://i.ytimg.com https://img.youtube.com",
            "media-src 'self' blob: data:",
            "frame-src https://www.youtube-nocookie.com https://www.youtube.com",
            "connect-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ];
        if ($isHttps) {
            $cspParts[] = 'upgrade-insecure-requests';
        }
        header('Content-Security-Policy: ' . implode('; ', $cspParts));
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    } else {
        header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    }
}

function nis_enable_gzip(): void {
    if (PHP_SAPI === 'cli' || headers_sent()) return;
    $ae = (string)($_SERVER['HTTP_ACCEPT_ENCODING'] ?? '');
    if (stripos($ae, 'gzip') !== false && extension_loaded('zlib') && !ini_get('zlib.output_compression')) {
        @ob_start('ob_gzhandler');
    }
}

function nis_safe_hex_color(string $raw, string $fallback = '#1D63ED'): string {
    $c = trim($raw);
    return preg_match('/^#[0-9A-Fa-f]{6}$/', $c) ? strtoupper($c) : $fallback;
}

// ----------------------------------------------------------------------------
// DB-Backed Rate Limiter (Brute-Force Login & Comment Spam Protection)
// ----------------------------------------------------------------------------
function nis_rate_limit_check(PDO $pdo, string $bucket, int $maxHits, int $windowSec): array {
    $now = time();
    $key = substr(hash('sha256', $bucket), 0, 64);

    // Opportunistic expired cleanup (~2% chance so zero overhead on normal traffic)
    if (mt_rand(1, 50) === 1) {
        try {
            $pdo->prepare("DELETE FROM edu_rate_limits WHERE expires_at < ?")->execute([$now]);
        } catch (Throwable $e) {}
    }

    try {
        $st = $pdo->prepare("SELECT hit_count, expires_at FROM edu_rate_limits WHERE bucket_key = ? LIMIT 1");
        $st->execute([$key]);
        $row = $st->fetch();
        if ($row && (int)$row['expires_at'] > $now && (int)$row['hit_count'] >= $maxHits) {
            return [
                'blocked'    => true,
                'retry_after'=> max(1, (int)$row['expires_at'] - $now),
            ];
        }
    } catch (Throwable $e) {}

    return ['blocked' => false, 'retry_after' => 0];
}

function nis_rate_limit_hit(PDO $pdo, string $bucket, int $windowSec): void {
    $now = time();
    $exp = $now + $windowSec;
    $key = substr(hash('sha256', $bucket), 0, 64);
    try {
        $st = $pdo->prepare("SELECT hit_count, expires_at FROM edu_rate_limits WHERE bucket_key = ? LIMIT 1");
        $st->execute([$key]);
        $row = $st->fetch();
        if (!$row || (int)$row['expires_at'] <= $now) {
            $pdo->prepare(
                "INSERT INTO edu_rate_limits (bucket_key, hit_count, window_start, expires_at)
                 VALUES (:k, 1, :ws, :ex)
                 ON DUPLICATE KEY UPDATE hit_count = 1, window_start = VALUES(window_start), expires_at = VALUES(expires_at)"
            )->execute([':k' => $key, ':ws' => $now, ':ex' => $exp]);
        } else {
            $pdo->prepare("UPDATE edu_rate_limits SET hit_count = hit_count + 1 WHERE bucket_key = ?")->execute([$key]);
        }
    } catch (Throwable $e) {}
}

function nis_rate_limit_clear(PDO $pdo, string $bucket): void {
    $key = substr(hash('sha256', $bucket), 0, 64);
    try {
        $pdo->prepare("DELETE FROM edu_rate_limits WHERE bucket_key = ?")->execute([$key]);
    } catch (Throwable $e) {}
}
