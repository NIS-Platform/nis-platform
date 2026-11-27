# `api/` Folder Guide — واجهات برمجة التطبيقات الخمسة (5 Isolated REST Endpoints)

Every state-changing (`POST`) endpoint requires a valid per-portal `X-CSRF-Token` header and JSON content checks (`<= 1MB`). Every read-only (`GET`) action releases the PHP session lock via `nis_session_readonly_release()` to prevent Entry Process stalls.

---

## Files Inside `api/`

### 1. [`student_api.php`](./student_api.php)
- **Portal Scope**: Public student login + authenticated student learning API.
- **Security**: Enforces `nis_enforce_egypt_only(..., 'student')`, Maintenance Mode (`503`), IDOR subject/lecture sequence checks, strict 1-time group lock (`NG` vs `G1/G2...`), atomic quiz locking (`edu_quiz_locks`), profanity filtering, and rate-limited `security_alert` logging for extension shield events.

### 2. [`ceo_api.php`](./ceo_api.php)
- **Portal Scope**: Master Admin Command Center API (`ceo` CSRF scope).
- **Security**: Enforces `nis_enforce_egypt_only(..., 'ceo')` (respecting `vpn_block_ceo_portal` & `edu_ip_bans`), logs all CEO login successes/failures to `edu_security_events`, and supports `ip_ban_toggle`, `device_monitor` (Real IP + LAN MAC / Hardware ID), full CRUD across all subjects, students, staff, permissions, profanity, chats, and settings.

### 3. [`recovery_api.php`](./recovery_api.php)
- **Portal Scope**: Isolated Break-Glass & Cyber-Forensics Vault API (`ceo_recovery` CSRF scope).
- **Security**: Requires **3-Factor Auth** (Username + Password or Master Key + 6-Digit PIN), stricter `5 attempts / 15 min` lockout, and 20-minute idle timeout. Powers **CEO Portal Visitor Radar**, **Global IP Firewall**, **Panic Session Epoch Kill-Switches**, **DEFCON Lockdown**, **Credential/Slug Rotation**, and **SHA-256 File Integrity Verification**.

### 4. [`teacher_api.php`](./teacher_api.php)
- **Portal Scope**: Instructor API (`teacher` CSRF scope), enforcing `edu_teacher_subjects` + CEO-granted permissions from `staff_ops.php`, plus Student/Leader/Teacher/CEO messaging.

### 5. [`leader_api.php`](./leader_api.php)
- **Portal Scope**: Group Leader API (`leader` CSRF scope), scoping student rosters & quiz grades strictly to `edu_leader_groups`, subject permissions via `staff_ops.php`, and multi-channel messaging.
