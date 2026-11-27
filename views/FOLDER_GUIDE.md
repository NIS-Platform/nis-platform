# `views/` Folder Guide — قوالب الواجهات الستة المعزولة (SSR Auth + Zero-Flash)

Files inside `views/` render semantic HTML skeletons server-side so refreshing (`F5`) never flashes a login card when a user is already authenticated. **Direct HTTP requests to `views/` are denied by `.htaccess`**.

---

## Files Inside `views/`

| File | Loaded By | Theme / Purpose |
| :--- | :--- | :--- |
| [`student_app.php`](./student_app.php) | `index.php` | Public Student login gate + Udemy-style Subject Catalog, Shielded Lecture Player, Notes/Files/Quiz/Q&A tabs, Activity History, and Leader/Teacher Messaging. |
| [`ceo_app.php`](./ceo_app.php) | `gate.php?portal=<slug_ceo>` | Executive Command Center with KPIs, Live Session Network Box, Curriculum/Quizzes, Students/Staff/Permissions CRUD, Multi-Device + IP Ban Monitor, Chats, Settings, and Audit Logs. |
| [`ceo_recovery_app.php`](./ceo_recovery_app.php) | `gate.php?portal=<slug_recovery>` | Distinct crimson/obsidian **3-Factor Sovereign Overwatch & DB Seal** showing cross-portal analytics, 1-click portal jump, entity/course mover, IP bans, DEFCON controls, and 27-table Raw/Decrypted explorer. |
| [`sovereign_keyring_app.php`](./sovereign_keyring_app.php) | `gate.php?portal=<slug_keyring>` | Isolated amber/obsidian **4-Factor Root Keyring Custody Gate** exclusively managing Overwatch credentials, PIN, timeout, and stealth slug. |
| [`teacher_app.php`](./teacher_app.php) | `gate.php?portal=<slug_teacher>` | Instructor dashboard scoped to assigned subjects & CEO permissions, with Student/Teacher/Leader/CEO chats. |
| [`leader_app.php`](./leader_app.php) | `gate.php?portal=<slug_leader>` | Group Leader workspace scoped to assigned study groups & subjects, with group grades & communication tabs. |
