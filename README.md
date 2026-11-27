# منصة نظم المعلومات (NIS Learning Platform — V9.0 Sovereign Edition)

> 🗺 **Interactive Visual Mind Maps (Open Offline in Browser):** [`docs/mindmap/index.html`](./docs/mindmap/index.html)
> 📚 **Documentation:** [Architecture & Files](./docs/ARCHITECTURE_AND_FILES.md) • [Database (27 Tables)](./docs/DATABASE_GUIDE.md) • [Security & Lighthouse](./docs/SECURITY_AND_LIGHTHOUSE.md) • [GitHub Partner Guide](./docs/GITHUB_COLLABORATION_GUIDE.md)

منصة تعليمية متكاملة متعددة الملفات (`PHP 8 + MySQL Relational 27 Tables + CSS + JS`) مصممة للعمل بأعلى سرعة وأمان على الاستضافات الحقيقية / Docker / **InfinityFree** مع مشغل **YouTube Unlisted محمي** و **16 ثيم ألوان (8 فاتح + 8 غامق) داخل Modal**.

---

## V9.0 Upgrades (Sovereign Overwatch, Keyring Custody, Signed DB Seal & OPSEC Separation)
- **Strict Role & OPSEC Compartmentalization:** Public, Student, Teacher, Leader, and CEO portals contain zero awareness of backend encryption telemetry, hidden recovery portals, or keyring gates (`seo/404` hardened + zero `'ceo_recovery'` role exposure).
- **Sovereign Overwatch & Entity Mover:** 3FA command plane with cross-portal analytics & Bento SVG charts, live visitor/intrusion radar, complete decrypted audit logs, **1-click instant portal impersonation**, **Universal Student/Staff/Curriculum/Message Mover**, and **Signed Database Hard Seal** (`config/.nis_db_seal.json`: Close DB / Read-Only / Lock any portal + 27-table Raw vs Decrypted Explorer).
- **Isolated 4-Factor Root Keyring Gate:** Dedicated credential custody portal separated from Overwatch itself; exclusively authorizes rotation of Overwatch's password, 6-digit PIN, stealth slug, session timeout, and epoch kill-switch.

## V8.0 Upgrades (Cryptography Engine, Defensive WAF, Interactive Charts & Bento UI)
- **Standalone Crypto Engine (`includes/crypto_vault.php`)**: Authenticated **`AES-256-GCM`** encryption-at-rest (`ENCv1$...`) for DB notes, video IDs, quiz questions/attempts, comments, messages, stealth portal slugs, & forensic logs + **Encrypted Portal Links (`gate.php?token=PTK1_...`)** + per-session **API Wire Cipher (`X-NIS-Cipher: v1`)**.
- **Defensive WAF Shield (`includes/waf_shield.php`) + Progressive Quarantine**: Zero-overhead `<0.2ms` GET/POST attack & scanner blocker + auto-ban into `edu_ip_bans` for repeat SQLi/XSS/LFI attackers and repeat VPN offenders.
- **Complex Bento Analytics + Native SVG Charts (`assets/js/charts.js`)**: Custom theme-reactive SVG charts (`radialGauge`, `donut`, `bar`, `area`, `radar`) across **Student**, **Teacher**, **Leader**, **CEO**, and **Sovereign Overwatch** dashboards.

## V7.0 Core Security & Performance
- **Isolated Portals (`gate.php?portal=...`)**:
  - **Student Portal:** `index.php`
  - **CEO Command Center / Teacher / Leader / Sovereign / Keyring:** Configured via `config/config.local.php` and environment variables (`NIS_RECOVERY_KEY`, `NIS_RECOVERY_PIN`, `NIS_KEYRING_PASSCODE`, `NIS_CRYPTO_KEY`) — never hardcode production secrets in Git!
- **All-Portal VPN & IP Ban Firewall (`edu_ip_bans` + `edu_security_events`)**: Enforces Egypt-Only Anti-VPN across Student, Teacher, Leader, Download, AND CEO portals.
- **Session Lock Release, ETag 304 & Lighthouse**: Releases PHP session file locks early on read-only endpoints (`nis_session_readonly_release()`), deduplicates in-flight `GET`s, caches downloads with `ETag`, defers scripts, and includes lazy image decoding + `<meta>` tags.
- **Folder Guides & Interactive Mind Map**: Every folder has a `FOLDER_GUIDE.md`, plus [`docs/mindmap/index.html`](./docs/mindmap/index.html) with interactive pan/zoom diagrams for Folders/Files, 5-Portal Design, and all **27 Relational Tables**.

---

## 1. خطوات الرفع على InfinityFree أو Docker / VPS (حساب وقاعدة بيانات جديدة)

- **Via Docker (`docker compose up -d --build`)**: Opens immediately on `http://localhost:8080/` with MySQL 8.4 importing `sql/schema.sql` (**27 Tables**) automatically.
- **Via Shared Hosting / InfinityFree**:
1. أنشئ قاعدة بيانات جديدة في لوحة InfinityFree.
2. افتح الملف `config/config.php` وعدّل بيانات قاعدة البيانات في الأعلى (`$DB_HOST`, `$DB_NAME`, `$DB_USER`, `$DB_PASS`).
3. ارفع كامل محتويات مجلد `nis-platform` داخل `htdocs/` (أو مجلد فرعي مثل `htdocs/platform/`).
4. **استيراد قاعدة البيانات:**
   - إما عبر `phpMyAdmin` ← استيراد `sql/schema.sql` (**27 جدول مرتبطين بـ Foreign Keys**)،
   - أو افتح الموقع مباشرة وسيقوم النظام بإنشاء الجداول وزرع **2,223 طالب** من `students.php` تلقائياً ثم إنشاء ملف `config/.bootstrapped` لإلغاء أي حمل زائد على القاعدة!

## 2. البوابات الأربعة والبيانات الافتراضية (كلها قابلة للتخصيص من لوحة الـ CEO)

- **بوابة الطلاب (العامة):** `index.php` — اسم + كود + اختيار مجموعة لمرة واحدة بعد `NG`
- **صفحة التواصل المستقلة:** `contact.php`
- **بوابة المشرف العام (CEO — مخفية):** `gate.php?p=ceo-hq-901` *(أو `/ceo-hq-901`)* — `ceo` / `CEO-NIS-2026`
- **بوابة المدرسين (Teacher — مخفية):** `gate.php?p=staff-t-402` *(أو `/staff-t-402`)* — `teacher1` / `Teacher@2026`
- **بوابة القادة (Leader — مخفية):** `gate.php?p=lead-g-303` *(أو `/lead-g-303`)* — `leader1` / `Leader@2026`

## 3. أبرز ميزات الأمان والأداء في V5.3
- **حماية 30 محور أمان (OWASP Hardened):** `session.use_strict_mode=1`، `HttpOnly + SameSite=Lax + Secure`، عزل CSRF لكل بوابة على حدة مع إبطاله عند تسجيل الخروج ورفض طلبات `GET` على نقاط التعديل (`405`)، قفل `SELECT ... FOR UPDATE` الذري لمنع تسليم الامتحان مرتين بالتوازي، قفل IDOR صارم على المواد والسكاشن والمحاضرات والملفات (`uploads/.htaccess` `Require all denied`)، فحص شامل لملفات الصور ضد Polyglot PHP وقنابل الأبعاد، حماية Brute-Force غير قابلة للتزوير (`REMOTE_ADDR`)، حد أقصى `1MB` لطلبات JSON (`413`)، ومقارنات زمنية ثابتة (`hash_equals` + `password_verify`).
- **تحكم شامل بالمحادثات (5 قنوات):** `المدرسون ↔ الطلاب`، `المدرسون ↔ القادة`، `القادة ↔ الطلاب`، `المدرسون ↔ بعضهم`، `القادة ↔ بعضهم` — كل قناة لها مفتاح عام + صلاحية فردية لكل حساب.
- **مقاومة إضافات المتصفح:** إزالة تلقائية لعناصر إضافات الفيديو (مثل Video Speed Controller / IDM) مع إمكانية تحويلها من لوحة الـ CEO لوضع الإيقاف الصارم (`Strict`).
- **تصميم متجاوب بالكامل (`320px–360px`):** جميع جداول المنصة تتحول تلقائياً لبطاقات رأسية نظيفة على الموبايل بدون قص أو انضغاط، مع 16 ثيم ألوان (8 فاتح + 8 غامق).
- **أداء وكاش InfinityFree:** ضغط GZIP + تخزين مؤقت 7 أيام للـ CSS/JS + علامة `.bootstrapped` + أيقونة SVG مدمجة (صفر `404` في `F12 Network`).
- **وضع الصيانة الطارئ (Maintenance Mode):** إيقاف مؤقت للمنصة على الطلاب (`503`) برسالة مخصصة مع بقاء لوحة الـ CEO والـ Contact شغالين.
