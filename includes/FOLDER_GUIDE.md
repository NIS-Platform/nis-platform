# `includes/` Folder Guide — مكتبة الحماية والصلاحيات والعمليات المشتركة

This folder stores reusable server-side PHP libraries. **Direct HTTP requests to `includes/` are blocked by `.htaccess` (`403 Forbidden`)**.

---

## Files Inside `includes/`

| File | Primary Responsibility | Key Functions & Security Role |
| :--- | :--- | :--- |
| [`security.php`](./security.php) | HTTP Security Headers, GZIP & Rate Limiter | Sets `HSTS`, `CSP` (`default-src 'self'` or `'none'`), `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy`, `COOP`, `CORP`, plus DB rate-limiting (`edu_rate_limits`). |
| [`crypto_vault.php`](./crypto_vault.php) | Standalone V8.0 Cryptography Vault (DB + Portals + Wire) | Encrypts/decrypts sensitive DB fields with authenticated `AES-256-GCM` (`ENCv1$...`), issues & verifies encrypted portal links (`gate.php?token=PTK1_...`), and wraps browser<->API JSON envelopes with per-session `HMAC-SHA256-CTR` (`X-NIS-Cipher: v1`). |
| [`waf_shield.php`](./waf_shield.php) | Defensive Application WAF & Attacker Quarantine | Inspects GET/POST params, HTTP methods, null bytes, and scanner User-Agents (`sqlmap`, `nikto`, `nuclei`); immediately drops attacks (`HTTP 403` + `Connection: close`), logs forensics to `edu_security_events`, and auto-quarantines repeat attackers into `edu_ip_bans`. |
| [`auth.php`](./auth.php) | Sessions, CSRF, Epochs, Multi-Device & 3FA Vault Guards | Starts strict cookies (`HttpOnly`, `SameSite=Lax`, `Secure`), manages per-portal CSRF rotation, releases session file locks early via `nis_session_readonly_release()`, enforces kill-switch epochs (`epoch_student`, `epoch_staff`, `epoch_ceo`), validates 20-min Vault timeout (`nis_current_ceo_recovery`), and resolves `gate.php?portal=...` slugs. |
| [`helpers.php`](./helpers.php) | JSON API, Network Identity, Uploads, IDOR, Sync & Audit | Provides `nis_json_ok` / `nis_json_err`, `nis_sync_rev_*`, `nis_resolve_network_identity` (Real IP + LAN ARP MAC / Hardware ID), `nis_log_security_event` (`edu_security_events`), `nis_student_can_access_lecture` IDOR check, polyglot-safe `nis_handle_upload`, and `nis_audit`. |
| [`geo_vpn_guard.php`](./geo_vpn_guard.php) | All-Portal IP Firewall & Egypt-Only Anti-VPN | Combines global `edu_ip_bans` checks, proxy leak headers, Layer 1 offline Egypt CIDR check (`egypt_cidrs.php`), and Layer 2 cached ISP/ASN VPN check; enforces across Student, Teacher, Leader, Download & CEO portals. |
| [`egypt_cidrs.php`](./egypt_cidrs.php) | Embedded Offline Egypt IP Database | Stores 177 merged AFRINIC/IPdeny Egypt IPv4 ranges (binary search) + 21 official Egypt IPv6 prefixes (`inet_pton` bitwise match) for sub-millisecond offline foreign/VPN detection. |
| [`permissions.php`](./permissions.php) | Granular RBAC Permissions Matrix | Defines the 11 boolean staff capabilities (`can_reply_comments`, `can_edit_quizzes`, `can_unlock_retakes`, etc.) and enforces subject assignment rules (`edu_teacher_subjects`, `edu_leader_subjects`). |
| [`staff_ops.php`](./staff_ops.php) | Shared Staff Curriculum, Quiz & Moderation Engine | Implements reusable handlers shared by CEO, Teacher, and Leader portals (sections, lectures with auto YouTube duration, attachments, quizzes, questions, Q&A moderation, grades, retake locks). |
| [`arabic_matcher.php`](./arabic_matcher.php) | Smart Arabic Student Name Matcher | Normalizes hamzas (`أ/إ/آ -> ا`), `يحيي/يحي`, `السيد/سيد`, compound `عبد الله`/`الدين`, strips invisible bidi marks, and converts Arabic-Indic digits (`٠-٩`) for reliable login matching. |
| [`profanity_filter.php`](./profanity_filter.php) | Comment & Chat Bad-Word Defense | Normalizes spaced/leetspeak bypass attempts and matches against `edu_banned_words`, recording strike evidence (`edu_comment_strikes`) and auto-muting offenders after `max_strikes`. |
