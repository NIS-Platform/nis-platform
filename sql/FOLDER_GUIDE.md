# `sql/` Folder Guide — هيكل قاعدة البيانات (27 Tables)

This directory stores the authoritative relational MySQL/MariaDB schema. **Direct web access is blocked in `.htaccess` (`403 Forbidden`)**.

---

## [`schema.sql`](./schema.sql)
- **27 Normalized InnoDB-compatible Tables (`utf8mb4_unicode_ci`)** with primary keys, unique constraints, composite indexes, and explicit foreign keys (`ON DELETE CASCADE` / `ON DELETE SET NULL`):
  - **Core Platform & Identity**: `edu_settings`, `edu_groups`, `edu_students`, `edu_student_devices` (includes `real_ip` & `hardware_id`).
  - **RBAC & Staff**: `edu_teachers`, `edu_leaders`, `edu_leader_groups`, `edu_teacher_subjects`, `edu_leader_subjects`.
  - **Learning Content**: `edu_subjects`, `edu_sections`, `edu_lectures`, `edu_attachments`.
  - **Assessments & Locking**: `edu_quizzes`, `edu_quiz_questions`, `edu_quiz_locks` (1-attempt Boolean lock), `edu_quiz_attempts` (immutable `frozen_snapshot_json`), `edu_watch_progress`.
  - **Q&A & Profanity Defense**: `edu_comments`, `edu_comment_revisions`, `edu_banned_words`, `edu_comment_strikes`.
  - **Messaging & Forensics**: `edu_messages`, `edu_audit_logs`, `edu_rate_limits`, `edu_ip_bans` (Global IP Firewall), `edu_security_events` (CEO & Security Visitor Radar).
- On a brand-new database, `config/database.php` can run `schema.sql` automatically; for GitHub/Docker (`docker-compose.yml`), it mounts directly into MySQL initialization, and `config/database.php` also auto-migrates V7.0 columns/tables on live InfinityFree/Ubuntu upgrades.
- Explore every table visually in [`docs/mindmap/index.html`](../docs/mindmap/index.html).
