# Relational Database Schema & Design Guide (27 Tables) — [`sql/schema.sql`](../sql/schema.sql)

> Interactive visual ER Mind Map with search & relationship highlighting: open [`docs/mindmap/index.html`](./mindmap/index.html) and click **Database & 27 Tables**.

---

## 1. High-Level Entity Relationship Diagram

```mermaid
erDiagram
    edu_groups ||--o{ edu_students : "enrolls"
    edu_students ||--o{ edu_student_devices : "tracks real_ip + hw_id"
    edu_students ||--o{ edu_watch_progress : "records progress"
    edu_students ||--o{ edu_quiz_locks : "1-attempt boolean lock"
    edu_students ||--o{ edu_quiz_attempts : "immutable exam snapshot"
    edu_students ||--o{ edu_comments : "authors Q&A"
    edu_students ||--o{ edu_comment_strikes : "profanity strikes"

    edu_subjects ||--o{ edu_sections : "contains"
    edu_sections ||--o{ edu_lectures : "contains"
    edu_lectures ||--o{ edu_attachments : "attaches photos/txt/pdf"
    edu_lectures ||--o{ edu_watch_progress : "tracked per student"
    edu_lectures ||--o{ edu_comments : "hosts discussion"
    edu_comments ||--o{ edu_comment_revisions : "archives edits forever"

    edu_subjects ||--o{ edu_quizzes : "evaluates"
    edu_quizzes ||--o{ edu_quiz_questions : "holds MCQ/TF"
    edu_quizzes ||--o{ edu_quiz_locks : "locks per student"
    edu_quizzes ||--o{ edu_quiz_attempts : "stores grades"

    edu_teachers ||--o{ edu_teacher_subjects : "assigned subjects"
    edu_subjects ||--o{ edu_teacher_subjects : "granted to"
    edu_leaders ||--o{ edu_leader_groups : "manages groups"
    edu_groups ||--o{ edu_leader_groups : "assigned leaders"
    edu_leaders ||--o{ edu_leader_subjects : "assigned subjects"
    edu_subjects ||--o{ edu_leader_subjects : "granted to"
```

---

## 2. All 27 Tables Explained (What Each Table Does & Why It Connects)

### Identity, Config & RBAC (Tables 1–10)
1. **`edu_settings`** (`setting_key` PK) — Stores platform branding, contact info, customizable secret slugs (`slug_ceo`, `slug_teacher`, `slug_leader`), hashed CEO password & Recovery Vault 6-digit PIN, VPN firewall switches, active session kill-switch epochs (`epoch_*`), and `sync_version` for cross-portal real-time updates.
2. **`edu_groups`** (`id` PK, `uk_group_code`) — Study sections (`NG` default "No Group", `G1`, `G2`...). Connected to `edu_students` (`SET NULL` on delete) and `edu_leader_groups` so a student locks to a real group once while leaders remain scoped to their groups.
3. **`edu_students`** (`id` PK, `uk_student_code`, `fk_student_group -> edu_groups.id`) — University roster of 2,223+ students with normalized Arabic name indexing (`idx_student_norm`), `status` (`active` / `muted` / `banned`), and profanity strike count.
4. **`edu_student_devices`** (`id` PK, `uk_student_device`, `fk_device_student -> edu_students.id CASCADE`) — Anti-account-sharing tracker storing `device_hash`, `device_label`, socket `ip_address`, **`real_ip`**, and **LAN MAC / Hardware Signature (`hardware_id`)** for CEO monitoring.
5. **`edu_teachers`** (`id` PK, `uk_teacher_user`) — Instructor accounts with bcrypt `password_hash`, `all_subjects` flag, and JSON granular capabilities matrix (`permissions_json`).
6. **`edu_leaders`** (`id` PK, `uk_leader_user`) — Group Leaders above students and below teachers; also links their optional `student_code` and `permissions_json`.
7. **`edu_leader_groups`** (`leader_id, group_id` composite PK, `CASCADE` FKs) — M:N junction linking Leaders to specific Groups so Group 1 leaders cannot inspect Group 2 student grades.
8. **`edu_subjects`** (`id` PK) — Courses starting safely in Draft (`is_published = 0`) until reviewed, with sequential vs free navigation toggle (`free_navigation`).
9. **`edu_teacher_subjects`** (`teacher_id, subject_id` composite PK, `CASCADE` FKs) — M:N RBAC bridge restricting each teacher's access exclusively to their assigned subjects.
10. **`edu_leader_subjects`** (`leader_id, subject_id` composite PK, `CASCADE` FKs) — M:N RBAC bridge restricting each leader's curriculum/Q&A tools strictly to assigned subjects.

### Curriculum & Media Vault (Tables 11–13)
11. **`edu_sections`** (`id` PK, `fk_section_subject -> edu_subjects.id CASCADE`) — Ordered Udemy-style chapters inside each subject.
12. **`edu_lectures`** (`id` PK, `fk_lecture_section -> edu_sections.id CASCADE`) — Individual video lessons storing YouTube Unlisted video ID, auto-detected duration, lecture summary notes, `free_access` override, and per-lecture comment moderation mode.
13. **`edu_attachments`** (`id` PK, `fk_attachment_lecture -> edu_lectures.id CASCADE`) — Metadata for secure files stored in `uploads/` (`photo`, `txt`, `pdf`) so `download.php` enforces subject/sequential IDOR checks before streaming.

### Quizzes, Grading & Progress (Tables 14–18)
14. **`edu_quizzes`** (`id` PK, FKs to `edu_subjects`, `edu_sections`, `edu_lectures`) — Flexible quizzes attached either to a lecture or a full subject, holding pass percentage and countdown minutes.
15. **`edu_quiz_questions`** (`id` PK, `fk_qq_quiz -> edu_quizzes.id CASCADE`) — Individual MCQ/True-False questions, JSON options array, correct option index, explanation, and optional protected image.
16. **`edu_quiz_locks`** (`id` PK, `uk_ql_student_quiz`, FKs to `edu_students`, `edu_quizzes`) — **Atomic 1-attempt Boolean Lock** (`is_taken = 1`, `retake_unlocked = 0`). Prevents parallel multi-tab race submissions via transaction row locking (`FOR UPDATE`) and tracks who unlocked a retake.
17. **`edu_quiz_attempts`** (`id` PK, FKs to `edu_quizzes`, `edu_students`) — Permanent graded attempt log storing **`frozen_snapshot_json`** so editing quiz questions later never corrupts historical student scores.
18. **`edu_watch_progress`** (`id` PK, `uk_wp_student_lecture`, FKs to `edu_students`, `edu_lectures`) — Tracks `last_position_sec`, `max_watched_sec`, and `is_completed` to drive sequential lecture unlocking and Udemy completion percentages.

### Lecture Discussions & Profanity Defense (Tables 19–21)
19. **`edu_comments`** (`id` PK, FKs to `edu_lectures`, self `parent_id`, `edu_students`, `edu_teachers`, `edu_leaders`) — Threaded Q&A comments supporting open student editing, pinning, moderation (`visible`/`hidden`/`pending`), and CEO approval workflow for deletion requests (`delete_requested`).
20. **`edu_comment_revisions`** (`id` PK, `fk_cr_comment -> edu_comments.id CASCADE`) — Immutable edit history preserving `previous_body` and `new_body` every time a student edits a comment (preventing abuse-then-edit hiding).
21. **`edu_banned_words`** (`id` PK, `uk_bw_norm`) — Dictionary of normalized banned Arabic/English words used by `profanity_filter.php`.
22. **`edu_comment_strikes`** (`id` PK, FKs to `edu_students`, `edu_lectures`) — Audit evidence of blocked profanity attempts triggering automatic mutes at `max_strikes`.

### Messaging, Auditing, Rate Limiting & V7.0 Cyber-Firewall (Tables 23–27)
23. **`edu_messages`** (`id` PK) — Unified real-time hub supporting 6 isolated channels (`ceo_teacher`, `ceo_leader`, `leader_student`, `teacher_student`, `teacher_teacher`, `leader_leader`) plus global broadcasts (`is_broadcast = 1`).
24. **`edu_audit_logs`** (`id` PK) — Complete accountability trail recording every mutation (`actor_role`, `actor_id`, `action`, `details_json`, `ip_address`) across all 4 portals + Recovery Vault.
25. **`edu_rate_limits`** (`bucket_key` PK) — DB-backed sliding window counter stopping brute-force logins (8/10m normal portals, 5/15m Recovery Vault) and comment/chat flooding.
26. **`edu_ip_bans`** *(New in V7.0)* (`id` PK, `uk_ban_ip`) — Persistent global IP firewall table enforcing timed or permanent IP bans across Student, Teacher, Leader, Download, and CEO portals, tracking hit counts (`hit_count`) and hardware signatures.
27. **`edu_security_events`** *(New in V7.0)* (`id` PK) — High-resolution cyber-forensics radar logging every CEO portal visit, Recovery Vault unlock attempt, failed login, VPN/IP block, extension tamper alert, and unknown slug probe — recording `real_ip`, `socket_ip`, `country_code`, `hardware_id` (LAN MAC / WebGL HW signature), `device_label`, and JSON evidence.
