/**
 * ============================================================================
 * NIS Learning Platform (V7.0) — Interactive Pan & Zoom Mind-Map Engine
 * Works 100% offline via file:// or HTTP with zero external dependencies.
 * Views:
 *   1) files    : Complete Folders & Every File Mind Map
 *   2) design   : 5-Portal Architecture, Security Pipeline & Client Shield Design
 *   3) database : All 27 MySQL Relational Tables, Foreign Keys & Why Connected
 * ============================================================================
 */
(() => {
    const DATASETS = {
        files: {
            width: 2250,
            height: 1550,
            nodes: [
                { id: 'root', x: 960, y: 40, tag: 'ROOT', color: 'c-purple', title: 'nis-platform/ (V7.0)', sub: 'Graduation Project Root Entry & Static Files', path: '/',
                  why: 'Top-level web root hosting public student entry, stealth portal router, authenticated downloads, Docker config, and strict .htaccess security barriers.',
                  items: ['index.php', 'gate.php', 'download.php', 'contact.php', 'privacy.php', 'robots.txt', 'students.php', '.htaccess', 'Dockerfile', 'docker-compose.yml'] },

                { id: 'f_entry', x: 90, y: 220, tag: 'PUBLIC', color: 'c-blue', title: 'Public Entry Scripts', sub: 'index.php, contact.php, privacy.php, robots.txt', path: '/index.php',
                  why: 'Serves the student portal without exposing any staff/admin links. Handles 503 Maintenance gate, Egypt-Only IP check, GDPR compliance notice, and anti-scraper robots.txt.',
                  items: ['index.php -> views/student_app.php', 'contact.php (WhatsApp/Phone/Email)', 'privacy.php (GDPR Policy)', 'robots.txt (Disallow GPTBot & private APIs)'] },

                { id: 'f_gate', x: 390, y: 220, tag: 'ROUTER', color: 'c-red', title: 'gate.php & .htaccess', sub: 'Stealth portal routing (?portal=) + Apache Rules', path: '/gate.php',
                  why: 'Routes customizable hidden slugs (/ceo-hq-901 or gate.php?portal=...) to CEO, Recovery Vault, Teacher, or Leader views while logging every CEO visit and blocking internal folders.',
                  items: ['gate.php?portal=<slug>', 'Auto-fixes gate.php/?portal= trailing slash', 'Logs ceo_portal_visit & recovery_vault_visit', '.htaccess (HSTS, Cache 1yr, HTTPS 301)'] },

                { id: 'f_dl', x: 690, y: 220, tag: 'MEDIA GATE', color: 'c-teal', title: 'download.php & students.php', sub: 'IDOR ETag Downloader + 2,223 Student List', path: '/download.php',
                  why: 'Streams uploads securely only after validating login, Egypt IP firewall, and sequential lecture unlock status. Emits ETag 304 caching and sandbox CSP.',
                  items: ['download.php (IDOR + realpath + 304 ETag + Sandbox CSP)', 'students.php (2,223 student codes + Arabic names)'] },

                // Folder nodes
                { id: 'dir_config', x: 160, y: 460, tag: 'FOLDER', color: 'c-amber', title: 'config/', sub: 'Credentials & Bootstrap Engine (Blocked Web)', path: 'config/FOLDER_GUIDE.md',
                  why: 'Central DB connection and zero-overhead installer/upgrader. Strictly blocked from direct web browsing by .htaccess.',
                  items: ['config.php (DB creds, slugs, 3FA master key/PIN)', 'database.php (Singleton PDO + auto V7.0 migrator)'] },

                { id: 'dir_includes', x: 480, y: 460, tag: 'FOLDER', color: 'c-red', title: 'includes/', sub: '11 Core Security, Crypto & Logic Libraries', path: 'includes/FOLDER_GUIDE.md',
                  why: 'Shared server-side security, AES-256-GCM cryptography, WAF shield, and business logic engine powering every API and page.',
                  items: ['security.php', 'crypto_vault.php (AES-256-GCM + Wire)', 'waf_shield.php (GET/POST WAF)', 'auth.php', 'helpers.php', 'geo_vpn_guard.php', 'egypt_cidrs.php', 'permissions.php', 'staff_ops.php', 'arabic_matcher.php', 'profanity_filter.php'] },

                { id: 'dir_api', x: 960, y: 460, tag: 'FOLDER', color: 'c-blue', title: 'api/', sub: '5 Role-Isolated REST JSON Endpoints', path: 'api/FOLDER_GUIDE.md',
                  why: 'Separates student, CEO, Recovery Vault, teacher, and leader requests with strict CSRF scopes and early session_write_close() lock release.',
                  items: ['student_api.php', 'ceo_api.php', 'recovery_api.php', 'teacher_api.php', 'leader_api.php'] },

                { id: 'dir_views', x: 1360, y: 460, tag: 'FOLDER', color: 'c-teal', title: 'views/', sub: '5 Zero-Flash SSR Portal Templates', path: 'views/FOLDER_GUIDE.md',
                  why: 'Renders initial login vs authenticated workspace state server-side so F5 never flashes the login box.',
                  items: ['student_app.php', 'ceo_app.php', 'ceo_recovery_app.php', 'teacher_app.php', 'leader_app.php'] },

                { id: 'dir_assets', x: 1680, y: 460, tag: 'FOLDER', color: 'c-green', title: 'assets/', sub: '4 CSS Modules + 11 Vanilla JS Modules', path: 'assets/FOLDER_GUIDE.md',
                  why: 'Modular zero-framework frontend with Bento grids, native SVG charts, 16 themes, keyboard YouTube player, 6-layer extension shield, and adaptive polling.',
                  items: ['css/themes.css, base.css, student.css, admin.css', 'js/theme_preload.js, core.js, charts.js, player.js, staff_tools.js', 'js/student.js, ceo.js, ceo_recovery.js, teacher.js, leader.js'] },

                { id: 'dir_sql', x: 1960, y: 220, tag: 'FOLDER', color: 'c-purple', title: 'sql/ & uploads/', sub: '27-Table Schema + Protected Media Vault', path: 'sql/FOLDER_GUIDE.md',
                  why: 'sql/schema.sql defines all 27 tables; uploads/ stores user photos/PDF/TXT files with Require all denied in uploads/.htaccess.',
                  items: ['sql/schema.sql (27 tables)', 'uploads/.htaccess (403 direct access)', 'uploads/files, photos, quiz_images'] },

                { id: 'dir_docs', x: 1960, y: 460, tag: 'FOLDER', color: 'c-amber', title: 'docs/', sub: 'Docs, Collaboration Guide & Live Mind Map', path: 'docs/ARCHITECTURE_AND_FILES.md',
                  why: 'Complete technical documentation for your graduation defense and GitHub team collaboration.',
                  items: ['ARCHITECTURE_AND_FILES.md', 'DATABASE_GUIDE.md', 'SECURITY_AND_LIGHTHOUSE.md', 'GITHUB_COLLABORATION_GUIDE.md', 'docs/mindmap/*'] },

                // Detailed files inside includes/
                { id: 'inc_sec', x: 120, y: 760, tag: 'PHP LIB', color: 'c-red', title: 'crypto_vault, waf_shield & security', sub: 'AES-256-GCM DB + GET/POST WAF + HSTS/CSP + Egypt CIDRs', path: 'includes/crypto_vault.php',
                  why: 'Encrypts DB fields (ENCv1$), portal tokens (PTK1_), & API wire envelopes, drops SQLi/XSS/LFI/scanners via WAF, and emits HSTS/CSP headers.',
                  items: ['nis_encrypt_field() / nis_decrypt_field()', 'nis_waf_inspect_request() + auto-ban', 'nis_send_security_headers() + egypt_cidrs.php'] },

                { id: 'inc_geo', x: 400, y: 760, tag: 'PHP LIB', color: 'c-red', title: 'geo_vpn_guard.php & helpers.php', sub: 'All-Portal IP Firewall + Real IP + LAN MAC + Security Events', path: 'includes/geo_vpn_guard.php',
                  why: 'Blocks banned IPs & non-Egypt/VPN traffic across EVERY portal (including CEO when enabled), captures LAN MAC or HW signature, and writes edu_security_events.',
                  items: ['nis_check_ip_ban() / nis_ban_ip()', 'nis_enforce_egypt_only()', 'nis_resolve_network_identity()', 'nis_log_security_event()', 'nis_student_can_access_lecture()'] },

                { id: 'inc_auth', x: 680, y: 760, tag: 'PHP LIB', color: 'c-red', title: 'auth.php & staff_ops.php', sub: 'CSRF, Epochs, 3FA Vault Guard & Shared Staff CRUD', path: 'includes/auth.php',
                  why: 'Verifies sessions against global epoch kill-switches, releases PHP session file locks on read-only requests, validates 20m Vault timeout, and powers Teacher/Leader/CEO operations.',
                  items: ['nis_session_readonly_release()', 'nis_current_ceo_recovery()', 'nis_track_student_device()', 'permissions.php', 'arabic_matcher.php', 'profanity_filter.php'] },

                // Detailed APIs & Frontend JS
                { id: 'api_rec', x: 960, y: 760, tag: '3FA API', color: 'c-red', title: 'api/recovery_api.php', sub: 'Separated 3-Factor Recovery & Forensics API', path: 'api/recovery_api.php',
                  why: 'Completely isolated from ceo_api.php! Enforces 3FA (Username + Password/Master Key + 6-digit PIN), shows CEO portal visitors, bans IPs, kills session epochs, and scans SHA-256.',
                  items: ['forensics (CEO visits/failed auth/VPN/EXT)', 'ban_ip / unban_ip / firewall_policy', 'kill_sessions / defcon_lockdown', 'integrity (SHA-256 + 27 table counts)'] },

                { id: 'api_others', x: 1240, y: 760, tag: 'REST APIs', color: 'c-blue', title: 'student / ceo / teacher / leader APIs', sub: 'Role-gated JSON endpoints', path: 'api/student_api.php',
                  why: 'Each portal talks strictly to its own API file with an isolated CSRF token scope (student, ceo, teacher, leader).',
                  items: ['student_api.php (quiz lock + progress + security_alert)', 'ceo_api.php (CRUD + device_monitor + ip_ban_toggle)', 'teacher_api.php & leader_api.php'] },

                { id: 'js_core', x: 1540, y: 760, tag: 'JS CORE', color: 'c-green', title: 'core.js & player.js', sub: 'HW Signature + 6-Layer Ext Shield + Clean Keyboard Player', path: 'assets/js/core.js',
                  why: 'Handles WebGL/HW signature generation, video honeypot + prototype hook detection, GET deduplication, adaptive polling, edge-cropped 16:9 stage, and Arabic/English keyboard shortcuts.',
                  items: ['NIS.getHardwareId()', 'NIS.startExtensionGuard()', 'NIS.startLiveSync() (25s/60s)', 'NISPlayer (Space/K/J/L/Arrows/</>/0-9)'] },

                { id: 'js_portals', x: 1840, y: 760, tag: 'JS APPS', color: 'c-green', title: 'Portal Controllers (5 SPAs)', sub: 'student.js, ceo.js, ceo_recovery.js, teacher.js, leader.js', path: 'assets/js/ceo_recovery.js',
                  why: 'Each controller drives its corresponding SSR view using NIS.api(), NISStaffTools (for staff portals), and 16-theme modal persistence.',
                  items: ['student.js', 'ceo.js', 'ceo_recovery.js', 'teacher.js', 'leader.js', 'staff_tools.js'] },
            ],
            edges: [
                ['root', 'f_entry'], ['root', 'f_gate'], ['root', 'f_dl'], ['root', 'dir_sql'],
                ['root', 'dir_config'], ['root', 'dir_includes'], ['root', 'dir_api'], ['root', 'dir_views'], ['root', 'dir_assets'], ['root', 'dir_docs'],
                ['dir_includes', 'inc_sec'], ['dir_includes', 'inc_geo'], ['dir_includes', 'inc_auth'],
                ['dir_api', 'api_rec'], ['dir_api', 'api_others'],
                ['dir_assets', 'js_core'], ['dir_assets', 'js_portals'],
                ['f_gate', 'api_rec', '3FA Route'], ['f_entry', 'api_others', 'Boot/Sync'], ['dir_views', 'js_portals', 'defer JS']
            ],
        },

        design: {
            width: 2250,
            height: 1350,
            nodes: [
                { id: 'd_browser', x: 80, y: 360, tag: 'STEP 1', color: 'c-blue', title: 'Visitor Request', sub: 'HTTPS Browser / Mobile / API Client', path: '.htaccess',
                  why: 'Every HTTP request is first normalized to HTTPS (301 redirect in production) and inspected by Apache rules.',
                  items: ['Force HTTPS 301', 'Block /config /includes /sql /views /docs .md .sql', 'Cache static CSS/JS 1 year immutable'] },

                { id: 'd_headers', x: 370, y: 360, tag: 'STEP 2', color: 'c-teal', title: 'Security Headers Layer', sub: 'includes/security.php (Strict CSP + HSTS)', path: 'includes/security.php',
                  why: 'Prevents clickjacking, MIME sniffing, referrer leaks, unauthorized scripts/frames, and downgrade attacks before any page renders.',
                  items: ['X-Frame-Options: DENY', 'HSTS Preload (1yr)', 'Tailored CSP per route (HTML vs API vs Sandbox)', 'COOP + CORP: same-origin'] },

                { id: 'd_fw', x: 670, y: 360, tag: 'STEP 3', color: 'c-red', title: 'IP Firewall & Anti-VPN Guard', sub: 'All-Portal Enforcement (geo_vpn_guard.php)', path: 'includes/geo_vpn_guard.php',
                  why: 'Blocks banned IPs (edu_ip_bans) & foreign/VPN traffic across Student, Teacher, Leader, Download AND CEO portals (<0.4ms offline CIDR + cached ASN/proxy checks).',
                  items: ['1. Persistent IP Ban check (edu_ip_bans)', '2. CF-IPCountry + Proxy leak headers', '3. 177 IPv4 + 21 IPv6 Egypt CIDRs', '4. ISP/VPN ASN classifier + Auto-Ban option'] },

                { id: 'd_gate', x: 990, y: 200, tag: 'ROUTER', color: 'c-amber', title: 'gate.php?portal=...', sub: 'Stealth Portal Router & Forensics Probe', path: 'gate.php',
                  why: 'Resolves active secret slugs cleanly (canonicalizing gate.php/?portal=...) and records every CEO/Recovery visit or unknown slug attempt into edu_security_events.',
                  items: ['Matches slug_ceo -> CEO Portal', 'Matches CEO_RECOVERY_SLUG -> 3FA Vault', 'Matches slug_teacher / slug_leader', 'Returns 404 for unknown slugs + logs probe'] },

                { id: 'd_stu_portal', x: 990, y: 530, tag: 'PORTAL 1', color: 'c-blue', title: 'Student Portal (index.php)', sub: 'Subjects, Keyboard Player, 1x Quizzes & Q&A', path: 'views/student_app.php',
                  why: 'Public learning experience with zero staff hints. Enforces sequential lecture unlock IDOR protection and 1-attempt Boolean quiz locks.',
                  items: ['Arabic smart login + 1-time Group Lock', 'YouTube edge-cropped keyboard player', '6-Layer browser extension shield', 'Profanity-filtered Q&A + edit revisions'] },

                { id: 'd_ceo_portal', x: 1350, y: 60, tag: 'PORTAL 2', color: 'c-purple', title: 'CEO Command Center', sub: 'Full LMS Control + Device & IP Monitor', path: 'views/ceo_app.php',
                  why: 'Executes all academic & administrative control: drafts/subjects, students roster, RBAC permissions matrix, Real IP + HW ID device monitor, and 1-click IP ban.',
                  items: ['CSRF Scope: ceo', 'Subjects / Curriculum / Retake Unlocks', 'Multi-Device Real IP + LAN MAC/HW ID', 'Protected by Egypt-VPN policy too'] },

                { id: 'd_rec_vault', x: 1350, y: 260, tag: 'PORTAL 3 (3FA)', color: 'c-red', title: 'Recovery & Forensics Vault', sub: 'Distinct Break-Glass Cyber Console (ceo_recovery)', path: 'views/ceo_recovery_app.php',
                  why: 'Completely isolated from normal CEO portal. Requires Username + Password/Master Key + 6-Digit PIN. Shows every CEO visitor & intruder with panic controls.',
                  items: ['CSRF Scope: ceo_recovery (20m timeout)', 'CEO Visitor Radar + 1-Click Ban', 'Session Epoch Kill-Switches + DEFCON', 'SHA-256 Core File & 27-Table Scanner'] },

                { id: 'd_staff', x: 1350, y: 450, tag: 'PORTALS 4 & 5', color: 'c-teal', title: 'Teacher & Leader Portals', sub: 'Subject- & Group-Scoped Operations', path: 'views/teacher_app.php',
                  why: 'Strict least-privilege staff views governed by CEO-controlled 11-boolean permissions matrix and subject/group junction tables.',
                  items: ['Teacher: Assigned subjects + grades + Q&A', 'Leader: Assigned group(s) + student support chats', 'Isolated CSRF scopes: teacher / leader'] },

                { id: 'd_client', x: 1350, y: 680, tag: 'CLIENT ENGINE', color: 'c-green', title: 'Player + Extension Shield + Sync', sub: 'core.js + player.js (Zero-Framework)', path: 'assets/js/player.js',
                  why: 'Combines smooth Udemy-style UX (16 themes, full keyboard shortcuts, adaptive polling) with client tamper monitoring.',
                  items: ['Edge-cropped 16:9 iframe (no YouTube icons)', 'In-viewport #nis-ext-bait honeypot', 'Shadow DOM + playbackRate hook check', 'session_write_close() lock-free REST APIs'] },

                { id: 'd_db', x: 1740, y: 360, tag: 'STORAGE', color: 'c-amber', title: 'PDO MySQL + Uploads Vault', sub: '27 Normalized Tables + download.php IDOR Gate', path: 'config/database.php',
                  why: 'Prepared SQL statements eliminate SQLi; transaction FOR UPDATE locks stop quiz submission races; downloads stream only after realpath & permission checks.',
                  items: ['27 Tables (utf8mb4_unicode_ci)', 'FOR UPDATE atomic quiz submission lock', 'uploads/.htaccess 403 -> download.php 304 ETag'] },
            ],
            edges: [
                ['d_browser', 'd_headers'],
                ['d_headers', 'd_fw'],
                ['d_fw', 'd_gate', 'Staff / Admin'],
                ['d_fw', 'd_stu_portal', 'Students'],
                ['d_gate', 'd_ceo_portal'],
                ['d_gate', 'd_rec_vault', '3FA Slug'],
                ['d_gate', 'd_staff'],
                ['d_stu_portal', 'd_client'],
                ['d_ceo_portal', 'd_db'],
                ['d_rec_vault', 'd_db', 'Forensics & Bans'],
                ['d_staff', 'd_db'],
                ['d_stu_portal', 'd_db'],
                ['d_client', 'd_db', 'Sync & Alerts']
            ],
        },

        database: {
            width: 2450,
            height: 1580,
            nodes: [
                // Cluster 1: Identity & RBAC (y=40..470)
                { id: 'edu_settings', cluster: 'identity', x: 60, y: 50, tag: 'CONFIG', color: 'c-amber', title: 'edu_settings', sub: 'PK: setting_key',
                  why: 'Global platform configuration store: portal slugs, hashed CEO/Vault PIN credentials, VPN/ban switches, session kill-switch epochs (epoch_*), and sync_version.',
                  cols: ['setting_key (PK)', 'setting_value (LONGTEXT)', 'updated_at'] },

                { id: 'edu_groups', cluster: 'identity', x: 350, y: 50, tag: 'IDENTITY', color: 'c-blue', title: 'edu_groups', sub: 'PK: id • UK: group_code',
                  why: 'Study cohorts (default NG, G1, G2...). Anchors student 1-time group locking and isolates Group Leader dashboards.',
                  cols: ['id (PK)', 'group_code (UK)', 'group_name', 'is_default', 'is_active'] },

                { id: 'edu_students', cluster: 'identity', x: 660, y: 50, tag: 'CORE USER', color: 'c-blue', title: 'edu_students', sub: 'PK: id • UK: student_code • FK -> edu_groups',
                  why: 'Master roster of 2,223+ university students imported from students.php. Tracks moderation status (active/muted/banned) and profanity strike counter.',
                  cols: ['id (PK)', 'student_code (UK)', 'full_name', 'normalized_name', 'group_id (FK -> edu_groups ON SET NULL)', 'status', 'strike_count'] },

                { id: 'edu_student_devices', cluster: 'identity', x: 980, y: 50, tag: 'V7 SECURITY', color: 'c-red', title: 'edu_student_devices', sub: 'FK -> edu_students (CASCADE) • Real IP + HW/MAC',
                  why: 'Prevents account sharing by recording unique browser fingerprints, User-Agent, socket ip_address, Real IP (real_ip), and LAN MAC / HW signature (hardware_id).',
                  cols: ['id (PK)', 'student_id (FK -> edu_students)', 'device_hash', 'real_ip', 'hardware_id', 'login_count', 'last_seen_at'] },

                { id: 'edu_teachers', cluster: 'identity', x: 350, y: 265, tag: 'STAFF RBAC', color: 'c-teal', title: 'edu_teachers', sub: 'PK: id • UK: username',
                  why: 'Instructor accounts authenticated with bcrypt and governed by CEO JSON capability toggles (permissions_json).',
                  cols: ['id (PK)', 'username (UK)', 'full_name', 'password_hash', 'all_subjects', 'permissions_json', 'is_active'] },

                { id: 'edu_leaders', cluster: 'identity', x: 660, y: 265, tag: 'STAFF RBAC', color: 'c-teal', title: 'edu_leaders', sub: 'PK: id • UK: username',
                  why: 'Group Leader student coordinators with fine-grained CEO permissions.',
                  cols: ['id (PK)', 'username (UK)', 'full_name', 'student_code', 'all_subjects', 'permissions_json'] },

                { id: 'edu_leader_groups', cluster: 'identity', x: 980, y: 265, tag: 'M:N BRIDGE', color: 'c-purple', title: 'edu_leader_groups', sub: 'PK: (leader_id, group_id)',
                  why: 'Many-to-Many bridge ensuring each Leader only views/messages students inside their assigned study groups.',
                  cols: ['leader_id (PK, FK -> edu_leaders)', 'group_id (PK, FK -> edu_groups)'] },

                { id: 'edu_subjects', cluster: 'identity', x: 1320, y: 150, tag: 'COURSE ROOT', color: 'c-green', title: 'edu_subjects', sub: 'PK: id • Draft Gate & Navigation Mode',
                  why: 'Root academic courses. Starts as Draft (is_published=0) until approved, and controls sequential vs free navigation.',
                  cols: ['id (PK)', 'title', 'code_tag', 'is_published', 'free_navigation', 'sort_order'] },

                { id: 'edu_teacher_subjects', cluster: 'identity', x: 1000, y: 430, tag: 'M:N BRIDGE', color: 'c-purple', title: 'edu_teacher_subjects', sub: 'PK: (teacher_id, subject_id)',
                  why: 'Assigns specific subjects to Teachers so they can only edit quizzes/files or reply in their own courses.',
                  cols: ['teacher_id (PK, FK -> edu_teachers)', 'subject_id (PK, FK -> edu_subjects)'] },

                { id: 'edu_leader_subjects', cluster: 'identity', x: 1320, y: 430, tag: 'M:N BRIDGE', color: 'c-purple', title: 'edu_leader_subjects', sub: 'PK: (leader_id, subject_id)',
                  why: 'Assigns specific subjects to Leaders when CEO grants them curriculum/Q&A/quiz permissions.',
                  cols: ['leader_id (PK, FK -> edu_leaders)', 'subject_id (PK, FK -> edu_subjects)'] },

                // Cluster 2: Content & Media (y=580..800)
                { id: 'edu_sections', cluster: 'content', x: 1660, y: 150, tag: 'CURRICULUM', color: 'c-green', title: 'edu_sections', sub: 'FK -> edu_subjects (CASCADE)',
                  why: 'Ordered chapters organizing lectures cleanly inside each subject.',
                  cols: ['id (PK)', 'subject_id (FK -> edu_subjects)', 'title', 'sort_order', 'is_published'] },

                { id: 'edu_lectures', cluster: 'content', x: 1990, y: 150, tag: 'VIDEO UNIT', color: 'c-green', title: 'edu_lectures', sub: 'FK -> edu_sections (CASCADE)',
                  why: 'Core video unit storing YouTube Unlisted ID, auto-detected duration, summary notes, free_access bypass flag, and comment moderation override.',
                  cols: ['id (PK)', 'section_id (FK -> edu_sections)', 'title', 'youtube_video_id', 'duration_label', 'free_access', 'comments_mode'] },

                { id: 'edu_attachments', cluster: 'content', x: 1990, y: 390, tag: 'MEDIA META', color: 'c-green', title: 'edu_attachments', sub: 'FK -> edu_lectures (CASCADE)',
                  why: 'Indexes protected photos, TXT, and PDF files on disk so download.php enforces IDOR checks before streaming.',
                  cols: ['id (PK)', 'lecture_id (FK -> edu_lectures)', 'title', 'file_kind', 'stored_path', 'file_size'] },

                // Cluster 3: Quizzes & Progress (y=580..950)
                { id: 'edu_watch_progress', cluster: 'quiz', x: 1660, y: 620, tag: 'TRACKER', color: 'c-blue', title: 'edu_watch_progress', sub: 'UK: (student_id, lecture_id)',
                  why: 'Tracks resume timestamps and completion (>=80% watched or marked completed) to unlock the next lecture sequentially.',
                  cols: ['id (PK)', 'student_id (FK -> edu_students)', 'lecture_id (FK -> edu_lectures)', 'last_position_sec', 'is_completed'] },

                { id: 'edu_quizzes', cluster: 'quiz', x: 1320, y: 660, tag: 'ASSESSMENT', color: 'c-blue', title: 'edu_quizzes', sub: 'FK -> subject / section / lecture',
                  why: 'Holds lecture-level or subject-wide exams with pass_percent threshold and optional countdown timer.',
                  cols: ['id (PK)', 'subject_id (FK)', 'section_id (FK NULL)', 'lecture_id (FK NULL)', 'pass_percent', 'time_limit_min'] },

                { id: 'edu_quiz_questions', cluster: 'quiz', x: 1320, y: 890, tag: 'QUESTIONS', color: 'c-blue', title: 'edu_quiz_questions', sub: 'FK -> edu_quizzes (CASCADE)',
                  why: 'Stores MCQ/TF options (JSON array), correct_index, explanation, and optional protected illustration image.',
                  cols: ['id (PK)', 'quiz_id (FK -> edu_quizzes)', 'question_type', 'options_json', 'correct_index', 'question_image'] },

                { id: 'edu_quiz_locks', cluster: 'quiz', x: 980, y: 660, tag: 'ATOMIC LOCK', color: 'c-red', title: 'edu_quiz_locks', sub: 'UK: (student_id, quiz_id)',
                  why: 'Enforces strict 1-attempt exam rule via InnoDB FOR UPDATE row lock so parallel tabs cannot double-submit; records CEO retake unlocks.',
                  cols: ['id (PK)', 'student_id (FK)', 'quiz_id (FK)', 'is_taken', 'retake_unlocked', 'unlocked_by_name'] },

                { id: 'edu_quiz_attempts', cluster: 'quiz', x: 980, y: 890, tag: 'SNAPSHOT', color: 'c-blue', title: 'edu_quiz_attempts', sub: 'FK -> quiz, student (Immutable History)',
                  why: 'Archives each exam score with frozen_snapshot_json so editing questions later never alters historical student reviews.',
                  cols: ['id (PK)', 'quiz_id (FK)', 'student_id (FK)', 'score', 'percent', 'frozen_snapshot_json', 'answers_json'] },

                // Cluster 4: Q&A & Profanity (y=620..1120)
                { id: 'edu_comments', cluster: 'qa', x: 640, y: 620, tag: 'Q&A TREE', color: 'c-teal', title: 'edu_comments', sub: 'FK -> lecture, parent_id (Self), author',
                  why: 'Threaded lecture Q&A supporting timestamps, staff pins, student open editing, and CEO-approved delete requests.',
                  cols: ['id (PK)', 'lecture_id (FK)', 'parent_id (Self FK)', 'student/teacher/leader_id', 'status', 'delete_requested'] },

                { id: 'edu_comment_revisions', cluster: 'qa', x: 640, y: 860, tag: 'AUDIT TRAIL', color: 'c-teal', title: 'edu_comment_revisions', sub: 'FK -> edu_comments (CASCADE)',
                  why: 'Preserves previous_body & new_body permanently whenever a student edits a comment (stops abuse-then-hide attacks).',
                  cols: ['id (PK)', 'comment_id (FK -> edu_comments)', 'previous_body', 'new_body', 'edited_at'] },

                { id: 'edu_banned_words', cluster: 'qa', x: 340, y: 620, tag: 'DICTIONARY', color: 'c-amber', title: 'edu_banned_words', sub: 'UK: normalized_word',
                  why: 'CEO-managed Arabic/English bad-word list matched against normalized student comment & chat submissions.',
                  cols: ['id (PK)', 'word', 'normalized_word (UK)', 'created_at'] },

                { id: 'edu_comment_strikes', cluster: 'qa', x: 340, y: 860, tag: 'STRIKES', color: 'c-red', title: 'edu_comment_strikes', sub: 'FK -> student, lecture',
                  why: 'Records exact blocked profanity evidence per student; hitting max_strikes triggers automatic account mute.',
                  cols: ['id (PK)', 'student_id (FK)', 'lecture_id (FK NULL)', 'attempted_text', 'matched_word'] },

                // Cluster 5: Comms & V7.0 Cyber Firewall (y=1140..1450)
                { id: 'edu_messages', cluster: 'sec', x: 60, y: 1180, tag: 'MESSAGING', color: 'c-teal', title: 'edu_messages', sub: '6 Channels + Global Broadcasts',
                  why: 'Unified encrypted-in-transit inbox linking CEO<->Teacher, CEO<->Leader, Leader<->Student, Teacher<->Student, and peer chats.',
                  cols: ['id (PK)', 'channel', 'sender_role/id', 'receiver_role/id', 'is_broadcast', 'is_read'] },

                { id: 'edu_audit_logs', cluster: 'sec', x: 420, y: 1180, tag: 'ACCOUNTABILITY', color: 'c-amber', title: 'edu_audit_logs', sub: 'Every Staff & Student Action Recorded',
                  why: 'Immutable accountability log tracking creates, updates, deletes, quiz unlocks, and logins with actor IP.',
                  cols: ['id (PK)', 'actor_role', 'actor_id', 'action', 'target_type/id', 'details_json', 'ip_address'] },

                { id: 'edu_rate_limits', cluster: 'sec', x: 780, y: 1180, tag: 'ANTI-BRUTE', color: 'c-purple', title: 'edu_rate_limits', sub: 'PK: bucket_key',
                  why: 'Stops brute-force login guessing and comment/chat spamming across fixed sliding time windows.',
                  cols: ['bucket_key (PK)', 'hit_count', 'window_start', 'expires_at'] },

                { id: 'edu_ip_bans', cluster: 'sec', x: 1140, y: 1180, tag: 'V7 FIREWALL', color: 'c-red', title: 'edu_ip_bans', sub: 'UK: ip_address • Enforced on All Portals',
                  why: 'New in V7.0! Stores manual & auto-banned IPs enforced across Student, Teacher, Leader, Download & CEO portals (recoverable only via 3FA Vault).',
                  cols: ['id (PK)', 'ip_address (UK)', 'ban_reason', 'source_portal', 'hardware_id', 'hit_count', 'expires_at'] },

                { id: 'edu_security_events', cluster: 'sec', x: 1520, y: 1180, tag: 'V7 RADAR', color: 'c-red', title: 'edu_security_events', sub: 'CEO Visitor Radar, VPN Blocks & Extension Alerts',
                  why: 'New in V7.0! Logs every visit to CEO/Recovery portals, failed logins, VPN blocks, and extension detections with Real IP & Hardware/MAC ID.',
                  cols: ['id (PK)', 'event_type', 'portal', 'severity', 'real_ip', 'socket_ip', 'country_code', 'hardware_id'] },
            ],
            edges: [
                ['edu_groups', 'edu_students', '1:N group_id'],
                ['edu_students', 'edu_student_devices', '1:N CASCADE'],
                ['edu_leaders', 'edu_leader_groups', '1:N CASCADE'],
                ['edu_groups', 'edu_leader_groups', '1:N CASCADE'],
                ['edu_teachers', 'edu_teacher_subjects', '1:N CASCADE'],
                ['edu_subjects', 'edu_teacher_subjects', '1:N CASCADE'],
                ['edu_leaders', 'edu_leader_subjects', '1:N CASCADE'],
                ['edu_subjects', 'edu_leader_subjects', '1:N CASCADE'],
                ['edu_subjects', 'edu_sections', '1:N CASCADE'],
                ['edu_sections', 'edu_lectures', '1:N CASCADE'],
                ['edu_lectures', 'edu_attachments', '1:N CASCADE'],
                ['edu_students', 'edu_watch_progress', '1:N CASCADE'],
                ['edu_lectures', 'edu_watch_progress', '1:N CASCADE'],
                ['edu_subjects', 'edu_quizzes', '1:N subject_id'],
                ['edu_lectures', 'edu_quizzes', '0:N lecture_id'],
                ['edu_quizzes', 'edu_quiz_questions', '1:N CASCADE'],
                ['edu_students', 'edu_quiz_locks', '1:N CASCADE'],
                ['edu_quizzes', 'edu_quiz_locks', '1:N CASCADE'],
                ['edu_quizzes', 'edu_quiz_attempts', '1:N CASCADE'],
                ['edu_students', 'edu_quiz_attempts', '1:N CASCADE'],
                ['edu_lectures', 'edu_comments', '1:N CASCADE'],
                ['edu_students', 'edu_comments', '1:N SET NULL'],
                ['edu_comments', 'edu_comment_revisions', '1:N CASCADE'],
                ['edu_students', 'edu_comment_strikes', '1:N CASCADE'],
                ['edu_banned_words', 'edu_comment_strikes', 'filters text'],
                ['edu_ip_bans', 'edu_security_events', 'triggers ip_ban_blocked'],
                ['edu_settings', 'edu_security_events', 'epochs & policies']
            ],
        },
    };

    const $ = id => document.getElementById(id);
    const viewport = $('mm-viewport');
    const stage = $('mm-stage');
    const edgesSvg = $('mm-edges');
    const nodesEl = $('mm-nodes');
    const dbFilters = $('mm-db-filters');
    const workspace = document.querySelector('.mm-workspace');

    const state = {
        mode: 'files',
        cluster: 'all',
        scale: 0.72,
        panX: 40,
        panY: 30,
        dragging: false,
        dragStartX: 0,
        dragStartY: 0,
        selectedId: null,
        nodeRects: {},
    };

    function applyTransform() {
        stage.style.transform = `translate(${state.panX}px, ${state.panY}px) scale(${state.scale})`;
        $('zoom-label').textContent = Math.round(state.scale * 100) + '%';
    }

    function fitToScreen() {
        const ds = DATASETS[state.mode];
        const vw = viewport.clientWidth || 1000;
        const vh = viewport.clientHeight || 700;
        const sx = (vw - 60) / ds.width;
        const sy = (vh - 60) / ds.height;
        state.scale = Math.max(0.32, Math.min(1.0, Math.min(sx, sy)));
        state.panX = Math.max(16, (vw - ds.width * state.scale) / 2);
        state.panY = 20;
        applyTransform();
    }

    function getNeighbors(ds, nodeId) {
        const adj = new Set([nodeId]);
        ds.edges.forEach(([a, b]) => {
            if (a === nodeId) adj.add(b);
            if (b === nodeId) adj.add(a);
        });
        return adj;
    }

    function highlightNode(nodeId) {
        const ds = DATASETS[state.mode];
        const adj = nodeId ? getNeighbors(ds, nodeId) : null;
        nodesEl.querySelectorAll('.mm-node').forEach(el => {
            const id = el.dataset.id;
            el.classList.toggle('dim', Boolean(adj && !adj.has(id)));
            el.classList.toggle('neighbor', Boolean(adj && adj.has(id) && id !== nodeId));
        });
        edgesSvg.querySelectorAll('.mm-edge').forEach(path => {
            const a = path.dataset.from;
            const b = path.dataset.to;
            const hit = nodeId && (a === nodeId || b === nodeId);
            path.classList.toggle('highlight', Boolean(hit));
            path.classList.toggle('dim', Boolean(nodeId && !hit));
        });
    }

    function selectNode(nodeId) {
        const ds = DATASETS[state.mode];
        const n = ds.nodes.find(x => x.id === nodeId);
        if (!n) return;
        state.selectedId = nodeId;
        nodesEl.querySelectorAll('.mm-node').forEach(el => el.classList.toggle('selected', el.dataset.id === nodeId));
        highlightNode(nodeId);

        $('insp-badge').textContent = n.tag;
        $('insp-title').textContent = n.title;

        const linked = [];
        ds.edges.forEach(([a, b, lbl]) => {
            if (a === nodeId) {
                const target = ds.nodes.find(x => x.id === b);
                if (target) linked.push({ id: b, title: target.title, rel: lbl || 'connects to' });
            } else if (b === nodeId) {
                const src = ds.nodes.find(x => x.id === a);
                if (src) linked.push({ id: a, title: src.title, rel: (lbl ? '<- ' + lbl : 'referenced by') });
            }
        });

        const pills = n.cols || n.items || [];
        $('insp-body').innerHTML = `
            ${n.path ? `<div class="mm-section-box"><h5>Location / File</h5><div class="mm-pill">${n.path}</div></div>` : ''}
            <div class="mm-section-box">
                <h5>Purpose &amp; Why It Connects</h5>
                <p style="margin:0;">${n.why}</p>
            </div>
            ${pills.length ? `
                <div class="mm-section-box">
                    <h5>${n.cols ? 'Key Schema Columns & FKs' : 'Key Contents / Features'}</h5>
                    <div class="mm-pill-list">${pills.map(c => `<span class="mm-pill">${c}</span>`).join('')}</div>
                </div>
            ` : ''}
            ${linked.length ? `
                <div class="mm-section-box">
                    <h5>Connected Nodes (${linked.length}) — Click to Jump</h5>
                    <div class="mm-pill-list">
                        ${linked.map(l => `<button type="button" class="mm-jump-btn" data-jump="${l.id}">${l.title} (${l.rel})</button>`).join('')}
                    </div>
                </div>
            ` : ''}
        `;
        $('insp-body').querySelectorAll('.mm-jump-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                focusNode(btn.dataset.jump);
            });
        });
    }

    function focusNode(nodeId) {
        const ds = DATASETS[state.mode];
        const n = ds.nodes.find(x => x.id === nodeId);
        if (!n) return;
        if (state.mode === 'database' && state.cluster !== 'all' && n.cluster !== state.cluster) {
            state.cluster = 'all';
            render();
        }
        const vw = viewport.clientWidth || 900;
        const vh = viewport.clientHeight || 600;
        state.scale = Math.max(state.scale, 0.85);
        state.panX = vw / 2 - (n.x + 110) * state.scale;
        state.panY = vh / 2 - (n.y + 45) * state.scale;
        applyTransform();
        selectNode(nodeId);
    }

    function render() {
        const ds = DATASETS[state.mode];
        const isDb = state.mode === 'database';
        dbFilters.classList.toggle('hidden', !isDb);
        workspace.classList.toggle('with-filter', isDb);
        if (isDb) {
            dbFilters.querySelectorAll('.mm-chip').forEach(c => c.classList.toggle('active', c.dataset.cluster === state.cluster));
        }

        stage.style.width = ds.width + 'px';
        stage.style.height = ds.height + 'px';
        edgesSvg.setAttribute('width', ds.width);
        edgesSvg.setAttribute('height', ds.height);

        const visibleNodes = isDb && state.cluster !== 'all'
            ? ds.nodes.filter(n => n.cluster === state.cluster)
            : ds.nodes;
        const visibleSet = new Set(visibleNodes.map(n => n.id));

        nodesEl.innerHTML = '';
        state.nodeRects = {};

        visibleNodes.forEach(n => {
            const el = document.createElement('div');
            el.className = 'mm-node' + (state.selectedId === n.id ? ' selected' : '');
            el.dataset.id = n.id;
            el.style.left = n.x + 'px';
            el.style.top = n.y + 'px';
            el.innerHTML = `
                <span class="mm-node-tag ${n.color}">${n.tag}</span>
                <h4>${n.title}</h4>
                <p>${n.sub}</p>
            `;
            el.addEventListener('click', (e) => {
                e.stopPropagation();
                selectNode(n.id);
            });
            el.addEventListener('mouseenter', () => {
                if (!state.selectedId) highlightNode(n.id);
            });
            el.addEventListener('mouseleave', () => {
                highlightNode(state.selectedId);
            });
            nodesEl.appendChild(el);
            state.nodeRects[n.id] = { x: n.x, y: n.y, w: el.offsetWidth || 210, h: el.offsetHeight || 86 };
        });

        let svgHtml = '';
        ds.edges.forEach(([a, b, label]) => {
            if (!visibleSet.has(a) || !visibleSet.has(b)) return;
            const ra = state.nodeRects[a];
            const rb = state.nodeRects[b];
            if (!ra || !rb) return;
            const x1 = ra.x + ra.w / 2;
            const y1 = ra.y + ra.h / 2;
            const x2 = rb.x + rb.w / 2;
            const y2 = rb.y + rb.h / 2;
            const dx = (x2 - x1) * 0.45;
            const d = `M ${x1} ${y1} C ${x1 + dx} ${y1}, ${x2 - dx} ${y2}, ${x2} ${y2}`;
            svgHtml += `<path class="mm-edge" data-from="${a}" data-to="${b}" d="${d}" />`;
            if (label) {
                svgHtml += `<text class="mm-edge-label" x="${(x1 + x2) / 2}" y="${(y1 + y2) / 2 - 4}" text-anchor="middle">${label}</text>`;
            }
        });
        edgesSvg.innerHTML = svgHtml;
        if (state.selectedId && visibleSet.has(state.selectedId)) {
            highlightNode(state.selectedId);
        }
    }

    // Events
    document.querySelectorAll('.mm-tab').forEach(btn => {
        btn.addEventListener('click', () => {
            document.querySelectorAll('.mm-tab').forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
            state.mode = btn.dataset.mode;
            state.cluster = 'all';
            state.selectedId = null;
            render();
            fitToScreen();
            const first = DATASETS[state.mode].nodes[0];
            if (first) selectNode(first.id);
        });
    });

    dbFilters.querySelectorAll('.mm-chip').forEach(ch => {
        ch.addEventListener('click', () => {
            state.cluster = ch.dataset.cluster;
            state.selectedId = null;
            render();
            fitToScreen();
        });
    });

    viewport.addEventListener('pointerdown', (e) => {
        if (e.target.closest('.mm-node')) return;
        state.dragging = true;
        state.dragStartX = e.clientX - state.panX;
        state.dragStartY = e.clientY - state.panY;
        viewport.setPointerCapture?.(e.pointerId);
    });
    viewport.addEventListener('pointermove', (e) => {
        if (!state.dragging) return;
        state.panX = e.clientX - state.dragStartX;
        state.panY = e.clientY - state.dragStartY;
        applyTransform();
    });
    viewport.addEventListener('pointerup', () => { state.dragging = false; });

    viewport.addEventListener('wheel', (e) => {
        e.preventDefault();
        const factor = e.deltaY < 0 ? 1.1 : 0.9;
        const nextScale = Math.max(0.28, Math.min(2.0, state.scale * factor));
        const rect = viewport.getBoundingClientRect();
        const mx = e.clientX - rect.left;
        const my = e.clientY - rect.top;
        state.panX = mx - (mx - state.panX) * (nextScale / state.scale);
        state.panY = my - (my - state.panY) * (nextScale / state.scale);
        state.scale = nextScale;
        applyTransform();
    }, { passive: false });

    $('btn-zoom-in').addEventListener('click', () => { state.scale = Math.min(2.0, state.scale * 1.15); applyTransform(); });
    $('btn-zoom-out').addEventListener('click', () => { state.scale = Math.max(0.28, state.scale * 0.85); applyTransform(); });
    $('btn-fit').addEventListener('click', fitToScreen);
    $('btn-theme').addEventListener('click', () => {
        const cur = document.documentElement.getAttribute('data-theme') || 'dark';
        document.documentElement.setAttribute('data-theme', cur === 'dark' ? 'light' : 'dark');
    });
    $('btn-close-insp').addEventListener('click', () => {
        state.selectedId = null;
        nodesEl.querySelectorAll('.mm-node').forEach(el => el.classList.remove('selected'));
        highlightNode(null);
    });

    const searchInp = $('mm-search');
    const searchBox = $('mm-search-results');
    searchInp.addEventListener('input', () => {
        const q = searchInp.value.trim().toLowerCase();
        if (!q) { searchBox.classList.add('hidden'); return; }
        const matches = [];
        Object.entries(DATASETS).forEach(([mode, ds]) => {
            ds.nodes.forEach(n => {
                const hay = `${n.title} ${n.sub} ${n.path || ''} ${(n.cols || []).join(' ')} ${(n.items || []).join(' ')}`.toLowerCase();
                if (hay.includes(q)) matches.push({ mode, n });
            });
        });
        if (!matches.length) {
            searchBox.innerHTML = '<div class="mm-search-item mm-muted">No matches found</div>';
        } else {
            searchBox.innerHTML = matches.slice(0, 14).map(m =>
                `<button type="button" class="mm-search-item" data-mode="${m.mode}" data-id="${m.n.id}"><strong>[${m.mode.toUpperCase()}]</strong> ${m.n.title}</button>`
            ).join('');
            searchBox.querySelectorAll('button[data-id]').forEach(b => {
                b.addEventListener('click', () => {
                    searchBox.classList.add('hidden');
                    if (state.mode !== b.dataset.mode) {
                        document.querySelector(`.mm-tab[data-mode="${b.dataset.mode}"]`)?.click();
                    }
                    setTimeout(() => focusNode(b.dataset.id), 30);
                });
            });
        }
        searchBox.classList.remove('hidden');
    });
    document.addEventListener('click', (e) => {
        if (!e.target.closest('.mm-tools')) searchBox.classList.add('hidden');
    });

    // Expose read-only count helper for verification tests
    window.NISMindMapData = DATASETS;

    render();
    fitToScreen();
    selectNode('root');
})();
