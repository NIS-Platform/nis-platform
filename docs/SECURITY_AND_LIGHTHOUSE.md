# Security Architecture (4-Layer Verification), Network & Lighthouse Guide (V7.0)

---

## 1. Multi-Layer Security Stack Across All 5 Portals

0. **V8.0 Cryptography Vault (`includes/crypto_vault.php`) & Defensive WAF (`includes/waf_shield.php`)**
   - **Database-at-Rest Encryption (`AES-256-GCM`)**: Encrypts lecture YouTube IDs/descriptions/notes, quiz questions/options/explanations, frozen quiz attempt snapshots, Q&A comments + edit revisions, private/broadcast messages, forensic details, and secret portal slugs into authenticated `ENCv1$...` tokens with random 96-bit IVs and 128-bit GCM auth tags (`nis_encrypt_field` / `nis_decrypt_field`).
   - **Encrypted Portal Entry & Wire Envelopes**: Issues encrypted portal entry links (`gate.php?token=PTK1_...`) alongside slugs, and transparently encrypts JSON API requests/responses using per-session `HMAC-SHA256-CTR` (`X-NIS-Cipher: v1`).
   - **Defensive Application WAF & Progressive Quarantine**: Blocks GET/POST SQLi, XSS, LFI traversal, null bytes, HTTP method tampering, and scanner User-Agents (`sqlmap`, `nikto`, `nuclei`) immediately with `HTTP 403` + `Connection: close`, logging forensic telemetry and auto-banning repeat attackers (3 WAF strikes) or repeat VPN/foreign IPs (4 blocked hits in 10 min) into `edu_ip_bans`.

1. **HTTP Transport & Browser Isolation (`.htaccess` + `includes/security.php`)**
   - Production `HTTP -> HTTPS` 301 redirect + `Strict-Transport-Security: max-age=31536000; includeSubDomains; preload`.
   - Tailored `Content-Security-Policy` per endpoint (`default-src 'self'` on HTML pages with YouTube allowlist, `default-src 'none'; sandbox; frame-ancestors 'none'` on `download.php`, and `default-src 'none'` on JSON APIs).
   - `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: no-referrer`, `Permissions-Policy`, `COOP: same-origin-allow-popups`, and `CORP: same-origin`.

2. **All-Portal Global IP Firewall & Egypt-Only Anti-VPN (`includes/geo_vpn_guard.php`)**
   - Enforced on **Student**, **Teacher**, **Leader**, **Download**, AND **CEO Portal** (`vpn_block_ceo_portal = 1`).
   - Checks persistent **`edu_ip_bans`** first, then Cloudflare/proxy leak headers (`CF-IPCountry`, `Via`, `X-Proxy-ID`, `Proxy-Connection`), **Layer 1 Offline Egypt IPv4 (177 CIDRs) + IPv6 (21 prefixes)** binary/bitwise check (`< 0.4ms`), and **Layer 2 Cached ISP/ASN VPN/Datacenter lookup**.
   - Optional **`auto_ban_vpn_ips`** automatically adds detected VPN/foreign attackers into `edu_ip_bans` for 24 hours across all portals.

3. **3-Factor Break-Glass Recovery & Forensics Vault (`gate.php?portal=<CEO_RECOVERY_SLUG>`)**
   - Separated cleanly from `ceo_app.php` / `ceo_api.php` into `views/ceo_recovery_app.php` & `api/recovery_api.php`.
   - Requires **3 simultaneous factors**: CEO Username + (CEO Password OR offline `$CEO_RECOVERY_MASTER_KEY`) + 6-digit hashed Vault PIN (`ceo_recovery_pin_hash`), locked after 5 failed attempts and auto-locking after 20 minutes of inactivity.
   - Records every visit (`ceo_portal_visit`, `recovery_vault_visit`), failed login, VPN block, student extension alert, and unknown slug probe into `edu_security_events` so the owner sees **who opened the CEO portal**, their **Real IP**, **Country**, **Hardware ID / LAN MAC**, and **Browser/Device**, and can **Ban IP**, **Kill All Active Sessions** (`epoch_*` rotation), trigger **DEFCON Lockdown**, rotate stealth slugs, or verify **SHA-256 core file checksums**.

4. **Real IP + LAN MAC vs Hardware Signature (Technical Reality for Thesis Defense)**
   - **Important Networking Fact**: Modern browsers (RFC / W3C Web security sandbox) strictly forbid websites over HTTPS/Internet from reading a client device's hardware NIC MAC address remotely.
   - How NIS V7.0 handles both scenarios accurately:
     - **On Same Campus / Local Wi-Fi (Private LAN IPv4)**: `nis_try_lan_arp_mac()` parses the server's LAN ARP neighbor table (`MAC:AA:BB:CC:DD:EE:FF`) alongside the client's socket IP.
     - **Over Public Internet / Reverse Proxy (HTTPS / Cloudflare / InfinityFree)**: `nis_resolve_network_identity()` resolves the visitor's unspoofed **Real IP** (`CF-Connecting-IP` / `X-Real-IP` / `REMOTE_ADDR`) paired with a deterministic 48-bit **Hardware Signature (`HW:XX:XX:XX:XX:XX:XX`)** computed from WebGL GPU Renderer + CPU cores + device memory + screen geometry + timezone (`NIS.getHardwareId()` in `assets/js/core.js`).

5. **Zero-Bypass Extension Shield & Clean Keyboard Player (`assets/js/core.js` + `assets/js/player.js`)**
   - Uses an in-viewport `<video id="nis-ext-bait">` (`240x135`) fed by `canvas.captureStream(1)` + dedicated unconstrained `MutationObserver` + `HTMLMediaElement.prototype.playbackRate` hook detection + `performance.getEntriesByType('resource')` scanner + YouTube wall-clock speed-drift monitor.
   - Edge-cropped `16:9` stage (`top: -140px; height: calc(100% + 280px)`) clips YouTube chrome icons cleanly without covering the video, while `e.code` shortcuts work smoothly in **Arabic and English keyboard layouts**.

---

## 2. Network, Session Lock Release, Cache & Lighthouse Optimizations

- **Session Lock Release (`nis_session_readonly_release()`)**: Every read-only API `GET` (`sync_check`, `subjects`, `lecture_detail`, `dashboard`, `forensics`, `download.php`) calls `session_write_close()` right after reading session identity so parallel AJAX tabs never block each other or exhaust shared hosting PHP workers.
- **In-Flight `GET` Deduplication & 15s Timeout (`core.js`)**: `NIS.api()` shares identical in-flight `GET` promises and attaches an `AbortController` timeout.
- **Adaptive Smart Sync (`core.js`)**: Polls `sync_check` every `25s` when active, slows to `60s` when idle (`>2m`), pauses offline or in background tabs, and triggers at `0ms` via `focus`, `visibilitychange`, and cross-tab `localStorage` broadcasts.
- **HTTP ETag + Immutable Asset Caching**: `download.php` supports `ETag` + `Last-Modified` + `304 Not Modified`; `.htaccess` sets `1-year immutable` + `Vary: Accept-Encoding` on versioned CSS/JS/images.
- **Lighthouse Best Practices**: `<meta name="description">`, `<meta name="theme-color">`, `defer` on all non-critical body scripts, `loading="lazy" decoding="async"` on uploaded lecture photos/quiz images, and `aria-label` accessibility attributes.
