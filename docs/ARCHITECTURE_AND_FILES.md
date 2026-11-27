# Architecture, Folders & Complete File Mind Map — منصة نظم المعلومات (NIS V7.0)

> Open [`docs/mindmap/index.html`](./mindmap/index.html) in any browser for the live pan-and-zoom interactive mind map of all folders, files, design flows, and 27 database tables.

---

## 1. Visual Architecture Flowchart (5 Isolated Portals + Security Pipeline)

```mermaid
flowchart LR
    U["Visitor Browser"] --> HT[".htaccess (HTTPS 301 + Headers + Cache + Block Internal Dirs)"]
    HT --> FW["IP Firewall + Egypt CIDR Anti-VPN (geo_vpn_guard.php)"]
    FW -->|"Student"| IDX["index.php -> views/student_app.php"]
    FW -->|"gate.php?portal=..."| GATE["gate.php (Slug Resolver + Forensics Radar)"]
    FW -->|"Attachments / Images"| DL["download.php (IDOR + ETag 304 + Sandbox CSP)"]

    GATE -->|"slug_ceo"| CEO["views/ceo_app.php -> api/ceo_api.php"]
    GATE -->|"CEO_RECOVERY_SLUG (3FA)"| VLT["views/ceo_recovery_app.php -> api/recovery_api.php"]
    GATE -->|"slug_teacher"| TCH["views/teacher_app.php -> api/teacher_api.php"]
    GATE -->|"slug_leader"| LDR["views/leader_app.php -> api/leader_api.php"]

    IDX --> CORE["core.js + player.js + student.js"]
    CORE --> SAPI["api/student_api.php"]
    CORE & VLT & TCH & LDR & SAPI & DL --> DB["config/database.php -> MySQL 27 Tables"]
```

---

## 2. Folder Tree & File Explanations

### Root Entry Points
- `.htaccess` — Apache 301 HTTP→HTTPS redirect, HSTS/CSP (non-PHP static assets)/XFO/CORP/COOP headers, 1-year immutable asset caching, blocks `config/`, `includes/`, `sql/`, `views/`, `docs/`, `.md`, `.sql`, and maps clean portal slugs `/slug` to `gate.php?portal=$1`.
- `index.php` — Public student portal entry point (zero staff/admin URLs exposed), enforces IP ban + Egypt-only Anti-VPN, handles `503` Emergency Maintenance Mode, renders SSR authenticated state (`views/student_app.php`).
- `gate.php` — Stealth portal router supporting `gate.php?portal=<slug>` (and auto-canonicalizing `gate.php/?portal=<slug>`), enforces all-portal IP Firewall + Anti-VPN, logs CEO/Recovery visits and unknown slug probes into `edu_security_events`, and routes to CEO, Recovery Vault, Teacher, or Leader views.
- `download.php` — Authenticated media & document server (`photos`, `files`, `quiz_images`), enforces sequential unlock IDOR protection (`nis_student_can_access_lecture`), `realpath()` traversal lock, `ETag`/`304 Not Modified`, and `sandbox` CSP.
- `contact.php` & `privacy.php` — Standalone support desk & GDPR privacy pages sharing the 16-theme picker.
- `robots.txt` — Blocks AI/scraping crawlers (`GPTBot`, `CCBot`, etc.) and hides stealth endpoints.
- `students.php` — Official university directory (~2,223 students) imported once into `edu_students` in fast 150-row bulk chunks.
- `Dockerfile` & `docker-compose.yml` — One-command containerized deployment (`Apache HTTP + PHP 8.3 + MySQL 8.4`) with zero InfinityFree Entry Process limits.

### Per-Folder Deep Guides
- [`config/FOLDER_GUIDE.md`](../config/FOLDER_GUIDE.md) — DB config, 3FA Vault defaults, singleton PDO & auto-migrator.
- [`includes/FOLDER_GUIDE.md`](../includes/FOLDER_GUIDE.md) — Security headers, auth/epochs, Real IP + LAN MAC/HW ID, geo/IP-ban firewall, permissions, staff ops, Arabic matcher, profanity filter.
- [`api/FOLDER_GUIDE.md`](../api/FOLDER_GUIDE.md) — 5 REST endpoints (`student`, `ceo`, `recovery`, `teacher`, `leader`).
- [`views/FOLDER_GUIDE.md`](../views/FOLDER_GUIDE.md) — 5 SSR zero-flash HTML shells.
- [`assets/FOLDER_GUIDE.md`](../assets/FOLDER_GUIDE.md) — 16-palette themes, clean edge-cropped keyboard YouTube player, 6-layer extension shield, adaptive live sync, and all portal controllers.
- [`sql/FOLDER_GUIDE.md`](../sql/FOLDER_GUIDE.md) — All 27 relational MySQL tables.
- [`uploads/FOLDER_GUIDE.md`](../uploads/FOLDER_GUIDE.md) — Zero-direct-access media vault.
