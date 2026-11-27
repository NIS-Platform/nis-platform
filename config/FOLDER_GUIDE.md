# `config/` Folder Guide — ملفات الإعداد والاتصال بقاعدة البيانات

This directory holds database credentials, security constants, platform defaults, and zero-overhead auto-bootstrapping logic. **Direct web access is blocked in `.htaccess` (`403 Forbidden`)**.

---

## Files Inside `config/`

### 1. [`config.php`](./config.php)
- **Role**: Central configuration hub loaded before every database or API call.
- **What it configures**:
  - **Environment-first DB connection** (`$DB_HOST`, `$DB_PORT`, `$DB_NAME`, `$DB_USER`, `$DB_PASS`) supporting `NIS_DB_*` environment variables (and git-ignored `config.local.php` in the GitHub repo edition).
  - **Cache-busting Asset Version** (`NIS_ASSET_VER = '7.0'`), ensuring browsers always fetch updated CSS/JS files cleanly.
  - **Default Stealth Portal Slugs**: `$DEFAULT_CEO_SLUG` (`ceo-hq-901`), `$DEFAULT_TEACHER_SLUG` (`staff-t-402`), `$DEFAULT_LEADER_SLUG` (`lead-g-303`), plus the separate break-glass Recovery Vault slug `$CEO_RECOVERY_SLUG` (`ceo-recovery-nis-9921`).
  - **3-Factor Vault Keys**: `$CEO_RECOVERY_MASTER_KEY` and `$CEO_RECOVERY_DEFAULT_PIN`.
  - **Security & Upload Limits**: `$MAX_UPLOAD_MB` (`6`), `$ALLOWED_PHOTO_EXTS`, `$ALLOWED_FILE_EXTS`, `$LOGIN_MAX_ATTEMPTS`, `$LOGIN_WINDOW_SEC`, and Cairo timezone (`Africa/Cairo`).

### 2. [`database.php`](./database.php)
- **Role**: Singleton PDO MySQL connection + idempotent V7.0 auto-bootstrapper (`nis_db()`, `nis_bootstrap_if_needed()`, `nis_seed_defaults()`, `nis_import_students_from_php()`).
- **Key Features**:
  - Connects with prepared statements (`ATTR_EMULATE_PREPARES => false`) and `SET NAMES utf8mb4`.
  - Emits defensive security headers (`nosniff`, `DENY`, `CSP: default-src 'none'`) even if DB connection fails (`503`).
  - Creates tables from `sql/schema.sql` if missing, applies idempotent V7.0 schema upgrades (`edu_ip_bans`, `edu_security_events`, `real_ip`, `hardware_id`), seeds defaults, and bulk-imports the 2,223 students from `students.php` in 15 chunked batches (`< 0.5s`).
  - Writes a signature lock file `config/.bootstrapped` (never commit to Git) so subsequent normal requests skip schema checks.
