# `assets/` Folder Guide — ملفات التصميم (`CSS`) والواجهات والمنطق (`JS`)

All static assets use cache-busting query strings (`?v=<?= NIS_ASSET_VER ?>`) and `1-year immutable` HTTP caching in `.htaccess`. All scripts load with `defer` except `theme_preload.js`, which runs synchronously in `<head>` to prevent white/dark flashes.

---

## Stylesheets (`assets/css/`)

- [`css/themes.css`](./css/themes.css) — CSS variable tokens for all **16 palettes** (8 Light + 8 Dark).
- [`css/base.css`](./css/base.css) — Core typography, responsive grids, buttons, cards, badges, tables, mobile stacked cards, toast notifications, and modal boxes.
- [`css/student.css`](./css/student.css) — Course catalog cards, Udemy-style split layout, edge-cropped clean `16:9` `.player-stage`, keyboard OSD pill `.player-osd`, fullscreen rules, extension/privacy/end curtains, gallery/TXT reader, comments, quiz cards, and chat styling.
- [`css/admin.css`](./css/admin.css) — Shared admin sidebar/main grids for CEO, Teacher, Leader, plus distinct crimson Vault security overrides (`.vault-body`, `.vault-danger-banner`).

## JavaScript Modules (`assets/js/`)

- [`js/theme_preload.js`](./js/theme_preload.js) — Zero-flash preloader applying `localStorage.getItem('nis_theme')` before first paint.
- [`js/core.js`](./js/core.js) — `window.NIS` shared runtime: 16-theme modal picker, `getDeviceFp()`, deterministic `getHardwareId()` + `getHardwareSummary()`, 6-layer browser extension shield (`#nis-ext-bait` honeypot, Shadow DOM & `playbackRate` prototype hook detector), transparent `X-NIS-Cipher: v1` wire encryption (`wireEncrypt`/`wireDecrypt`), deduplicated/timeout `api()`, adaptive `startLiveSync()` (25s active / 60s idle + cross-tab `storage`), and `reportSecurityAlert()`.
- [`js/charts.js`](./js/charts.js) — `window.NISCharts` zero-CDN 16-theme-reactive interactive SVG visualization engine (`radialGauge`, `donut`, `bar`, `area`, `radar`) with floating pointer tooltips powering the Student, Teacher, Leader & CEO Bento Analytics Hubs.
- [`js/player.js`](./js/player.js) — `window.NISPlayer` shielded YouTube (`youtube-nocookie.com`) player with anti-capture shortcuts (`PrintScreen`/`F12` blur, PiP/`getDisplayMedia` trap), speed-extension wall-clock drift defense, AND full viewer keyboard controls (`Space/K`, `←/→`, `J/L`, `↑/↓`, `M`, `F`, `< / >`, `0-9`, `Home/End`) across English & Arabic keyboard layouts.
- [`js/staff_tools.js`](./js/staff_tools.js) — Shared curriculum tree, automatic YouTube duration probe, file upload modal, quiz/question builder, retake unlocking, and Q&A moderation used by CEO, Teacher, and Leader.
- [`js/student.js`](./js/student.js) — Student SPA state, login (`device_fp` + `hw_id`), catalog, lecture tabs, quiz timer runner, comment edits/delete requests, and Live Sync.
- [`js/ceo.js`](./js/ceo.js) — CEO dashboard controller, Device Monitor with Real IP / Hardware ID / Ban button, Permissions Matrix, Geo/VPN settings, and Audit Logs.
- [`js/ceo_recovery.js`](./js/ceo_recovery.js) — Controller for the isolated 3-Factor Recovery Vault: Visitor Radar, IP Firewall, Session Epoch Kill-Switches, DEFCON Lockdown, Auth/Slug Recovery, and SHA-256 Integrity Console.
- [`js/teacher.js`](./js/teacher.js) — Teacher workspace, grades, Q&A moderation, and 4-way chat hub.
- [`js/leader.js`](./js/leader.js) — Group Leader roster monitor, chats, and CEO-permitted tabs.
- [`js/contact_init.js`](./js/contact_init.js) — Lightweight theme initializer for `contact.php` and `privacy.php`.
