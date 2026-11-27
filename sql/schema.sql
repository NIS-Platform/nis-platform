-- ============================================================================
-- منصة نظم المعلومات (NIS Learning Platform) — Relational MySQL Schema
-- Brand-new standalone database schema (InfinityFree & MySQL 5.7/8/9 & MariaDB safe)
-- 22 Normalized Tables with Primary Keys, Unique Indexes & Foreign Key Relations
-- ============================================================================

-- 1) Platform Global Settings (Branding, Contact, Custom Hidden Portal Slugs, CEO Auth)
CREATE TABLE IF NOT EXISTS `edu_settings` (
    `setting_key` VARCHAR(80) NOT NULL PRIMARY KEY,
    `setting_value` LONGTEXT NOT NULL,
    `updated_at` DATETIME NOT NULL
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2) Dynamic Student Groups (Default 'NG' = No Group, CEO can Add/Edit/Delete)
CREATE TABLE IF NOT EXISTS `edu_groups` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `group_code` VARCHAR(40) NOT NULL,
    `group_name` VARCHAR(120) NOT NULL,
    `is_default` TINYINT(1) NOT NULL DEFAULT 0,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL,
    UNIQUE KEY `uk_group_code` (`group_code`),
    KEY `idx_group_active` (`is_active`)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3) Students Directory (Auto-seeded from students.php + Full CEO CRUD)
CREATE TABLE IF NOT EXISTS `edu_students` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `student_code` VARCHAR(40) NOT NULL,
    `full_name` VARCHAR(180) NOT NULL,
    `normalized_name` VARCHAR(180) NOT NULL,
    `group_id` INT UNSIGNED NULL,
    `phone` VARCHAR(32) NOT NULL DEFAULT '',
    `status` VARCHAR(20) NOT NULL DEFAULT 'active',
    `ban_reason` VARCHAR(255) NOT NULL DEFAULT '',
    `strike_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `last_login_at` DATETIME NULL,
    `created_at` DATETIME NOT NULL,
    UNIQUE KEY `uk_student_code` (`student_code`),
    KEY `idx_student_norm` (`normalized_name`),
    KEY `idx_student_group` (`group_id`),
    KEY `idx_student_status` (`status`),
    CONSTRAINT `fk_student_group` FOREIGN KEY (`group_id`) REFERENCES `edu_groups` (`id`) ON DELETE SET NULL
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4) Multi-Device Tracker per Student Account (CEO Security Monitor + Real IP & Hardware Signature)
CREATE TABLE IF NOT EXISTS `edu_student_devices` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `student_id` INT UNSIGNED NOT NULL,
    `device_hash` VARCHAR(80) NOT NULL,
    `device_label` VARCHAR(160) NOT NULL DEFAULT '',
    `user_agent` VARCHAR(255) NOT NULL DEFAULT '',
    `ip_address` VARCHAR(64) NOT NULL DEFAULT '',
    `real_ip` VARCHAR(64) NOT NULL DEFAULT '',
    `hardware_id` VARCHAR(80) NOT NULL DEFAULT '',
    `login_count` INT UNSIGNED NOT NULL DEFAULT 1,
    `first_seen_at` DATETIME NOT NULL,
    `last_seen_at` DATETIME NOT NULL,
    UNIQUE KEY `uk_student_device` (`student_id`, `device_hash`),
    KEY `idx_device_last_seen` (`last_seen_at`),
    CONSTRAINT `fk_device_student` FOREIGN KEY (`student_id`) REFERENCES `edu_students` (`id`) ON DELETE CASCADE
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5) Teachers Directory + Granular CEO-Controlled Permissions
CREATE TABLE IF NOT EXISTS `edu_teachers` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(60) NOT NULL,
    `full_name` VARCHAR(140) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `specialty` VARCHAR(120) NOT NULL DEFAULT '',
    `all_subjects` TINYINT(1) NOT NULL DEFAULT 0,
    `permissions_json` TEXT NOT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `last_login_at` DATETIME NULL,
    `created_at` DATETIME NOT NULL,
    UNIQUE KEY `uk_teacher_user` (`username`),
    KEY `idx_teacher_active` (`is_active`)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6) Group Leaders Directory (Above Students, Below Teachers) + Granular Permissions
CREATE TABLE IF NOT EXISTS `edu_leaders` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(60) NOT NULL,
    `full_name` VARCHAR(140) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `student_code` VARCHAR(40) NOT NULL DEFAULT '',
    `all_subjects` TINYINT(1) NOT NULL DEFAULT 0,
    `permissions_json` TEXT NOT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `last_login_at` DATETIME NULL,
    `created_at` DATETIME NOT NULL,
    UNIQUE KEY `uk_leader_user` (`username`),
    KEY `idx_leader_active` (`is_active`)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7) Many-to-Many: Leaders <-> Groups
CREATE TABLE IF NOT EXISTS `edu_leader_groups` (
    `leader_id` INT UNSIGNED NOT NULL,
    `group_id` INT UNSIGNED NOT NULL,
    PRIMARY KEY (`leader_id`, `group_id`),
    KEY `idx_lg_group` (`group_id`),
    CONSTRAINT `fk_lg_leader` FOREIGN KEY (`leader_id`) REFERENCES `edu_leaders` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_lg_group` FOREIGN KEY (`group_id`) REFERENCES `edu_groups` (`id`) ON DELETE CASCADE
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8) School Subjects (Starts Draft is_published=0 until CEO opens; editable live while open!)
CREATE TABLE IF NOT EXISTS `edu_subjects` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `title` VARCHAR(160) NOT NULL,
    `code_tag` VARCHAR(40) NOT NULL DEFAULT '',
    `description` TEXT NOT NULL,
    `accent_color` VARCHAR(24) NOT NULL DEFAULT '#1D63ED',
    `icon_label` VARCHAR(24) NOT NULL DEFAULT 'NIS',
    `is_published` TINYINT(1) NOT NULL DEFAULT 0,
    `free_navigation` TINYINT(1) NOT NULL DEFAULT 0,
    `sort_order` INT NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NOT NULL,
    KEY `idx_subject_pub_order` (`is_published`, `sort_order`)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9) Many-to-Many: Teachers <-> Subjects
CREATE TABLE IF NOT EXISTS `edu_teacher_subjects` (
    `teacher_id` INT UNSIGNED NOT NULL,
    `subject_id` INT UNSIGNED NOT NULL,
    PRIMARY KEY (`teacher_id`, `subject_id`),
    KEY `idx_ts_subject` (`subject_id`),
    CONSTRAINT `fk_ts_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `edu_teachers` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ts_subject` FOREIGN KEY (`subject_id`) REFERENCES `edu_subjects` (`id`) ON DELETE CASCADE
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10) Many-to-Many: Leaders <-> Subjects
CREATE TABLE IF NOT EXISTS `edu_leader_subjects` (
    `leader_id` INT UNSIGNED NOT NULL,
    `subject_id` INT UNSIGNED NOT NULL,
    PRIMARY KEY (`leader_id`, `subject_id`),
    KEY `idx_ls_subject` (`subject_id`),
    CONSTRAINT `fk_ls_leader` FOREIGN KEY (`leader_id`) REFERENCES `edu_leaders` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ls_subject` FOREIGN KEY (`subject_id`) REFERENCES `edu_subjects` (`id`) ON DELETE CASCADE
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11) Udemy-Style Sections inside each Subject
CREATE TABLE IF NOT EXISTS `edu_sections` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `subject_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(180) NOT NULL,
    `description` TEXT NOT NULL,
    `sort_order` INT NOT NULL DEFAULT 1,
    `is_published` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL,
    KEY `idx_sec_subject_order` (`subject_id`, `sort_order`),
    CONSTRAINT `fk_section_subject` FOREIGN KEY (`subject_id`) REFERENCES `edu_subjects` (`id`) ON DELETE CASCADE
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12) Lectures inside each Section (YouTube Unlisted Video + Notes + Access Control)
CREATE TABLE IF NOT EXISTS `edu_lectures` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `section_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(190) NOT NULL,
    `description` TEXT NOT NULL,
    `youtube_video_id` VARCHAR(255) NOT NULL DEFAULT '',
    `duration_label` VARCHAR(24) NOT NULL DEFAULT '15:00',
    `notes_text` LONGTEXT NOT NULL,
    `free_access` TINYINT(1) NOT NULL DEFAULT 0,
    `comments_mode` VARCHAR(20) NOT NULL DEFAULT 'default',
    `sort_order` INT NOT NULL DEFAULT 1,
    `is_published` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL,
    KEY `idx_lec_section_order` (`section_id`, `sort_order`),
    CONSTRAINT `fk_lecture_section` FOREIGN KEY (`section_id`) REFERENCES `edu_sections` (`id`) ON DELETE CASCADE
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13) Lecture Attachments (Photos, TXT, PDF)
CREATE TABLE IF NOT EXISTS `edu_attachments` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `lecture_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(180) NOT NULL,
    `file_kind` VARCHAR(16) NOT NULL DEFAULT 'file',
    `file_ext` VARCHAR(12) NOT NULL DEFAULT 'txt',
    `stored_path` VARCHAR(190) NOT NULL,
    `original_name` VARCHAR(180) NOT NULL,
    `file_size` INT UNSIGNED NOT NULL DEFAULT 0,
    `uploaded_by_role` VARCHAR(20) NOT NULL DEFAULT 'ceo',
    `uploaded_by_id` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL,
    KEY `idx_att_lecture` (`lecture_id`),
    CONSTRAINT `fk_attachment_lecture` FOREIGN KEY (`lecture_id`) REFERENCES `edu_lectures` (`id`) ON DELETE CASCADE
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 14) Quizzes & Exams (Attached to Lecture, Section, or Full Subject)
CREATE TABLE IF NOT EXISTS `edu_quizzes` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `subject_id` INT UNSIGNED NOT NULL,
    `section_id` INT UNSIGNED NULL,
    `lecture_id` INT UNSIGNED NULL,
    `title` VARCHAR(180) NOT NULL,
    `description` TEXT NOT NULL,
    `pass_percent` TINYINT UNSIGNED NOT NULL DEFAULT 50,
    `time_limit_min` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `show_answers` TINYINT(1) NOT NULL DEFAULT 1,
    `is_published` TINYINT(1) NOT NULL DEFAULT 1,
    `created_by_role` VARCHAR(20) NOT NULL DEFAULT 'ceo',
    `created_by_id` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NOT NULL,
    KEY `idx_quiz_subject` (`subject_id`),
    KEY `idx_quiz_section` (`section_id`),
    KEY `idx_quiz_lecture` (`lecture_id`),
    CONSTRAINT `fk_quiz_subject` FOREIGN KEY (`subject_id`) REFERENCES `edu_subjects` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_quiz_section` FOREIGN KEY (`section_id`) REFERENCES `edu_sections` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_quiz_lecture` FOREIGN KEY (`lecture_id`) REFERENCES `edu_lectures` (`id`) ON DELETE SET NULL
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 15) Quiz Questions (MCQ / True-False + Optional Image)
CREATE TABLE IF NOT EXISTS `edu_quiz_questions` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `quiz_id` INT UNSIGNED NOT NULL,
    `question_type` VARCHAR(16) NOT NULL DEFAULT 'mcq',
    `question_text` TEXT NOT NULL,
    `question_image` VARCHAR(190) NOT NULL DEFAULT '',
    `options_json` TEXT NOT NULL,
    `correct_index` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `explanation` TEXT NOT NULL,
    `sort_order` INT NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL,
    KEY `idx_qq_quiz_order` (`quiz_id`, `sort_order`),
    CONSTRAINT `fk_qq_quiz` FOREIGN KEY (`quiz_id`) REFERENCES `edu_quizzes` (`id`) ON DELETE CASCADE
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 16) Strict Boolean Exam Lock (is_taken = 1 locks exam until CEO unlocks retake!)
CREATE TABLE IF NOT EXISTS `edu_quiz_locks` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `student_id` INT UNSIGNED NOT NULL,
    `quiz_id` INT UNSIGNED NOT NULL,
    `is_taken` TINYINT(1) NOT NULL DEFAULT 0,
    `retake_unlocked` TINYINT(1) NOT NULL DEFAULT 0,
    `attempts_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `unlocked_by_role` VARCHAR(20) NOT NULL DEFAULT '',
    `unlocked_by_name` VARCHAR(120) NOT NULL DEFAULT '',
    `unlocked_at` DATETIME NULL,
    `updated_at` DATETIME NOT NULL,
    UNIQUE KEY `uk_ql_student_quiz` (`student_id`, `quiz_id`),
    KEY `idx_ql_quiz` (`quiz_id`),
    CONSTRAINT `fk_ql_student` FOREIGN KEY (`student_id`) REFERENCES `edu_students` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ql_quiz` FOREIGN KEY (`quiz_id`) REFERENCES `edu_quizzes` (`id`) ON DELETE CASCADE
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 17) Quiz Attempts with Frozen Snapshot (Never drifts when quiz questions are edited later!)
CREATE TABLE IF NOT EXISTS `edu_quiz_attempts` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `quiz_id` INT UNSIGNED NOT NULL,
    `student_id` INT UNSIGNED NOT NULL,
    `score` INT UNSIGNED NOT NULL DEFAULT 0,
    `total_questions` INT UNSIGNED NOT NULL DEFAULT 0,
    `percent` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `passed` TINYINT(1) NOT NULL DEFAULT 0,
    `duration_sec` INT UNSIGNED NOT NULL DEFAULT 0,
    `frozen_snapshot_json` LONGTEXT NOT NULL,
    `answers_json` LONGTEXT NOT NULL,
    `submitted_at` DATETIME NOT NULL,
    KEY `idx_qa_student` (`student_id`, `submitted_at`),
    KEY `idx_qa_quiz` (`quiz_id`, `submitted_at`),
    CONSTRAINT `fk_qa_quiz` FOREIGN KEY (`quiz_id`) REFERENCES `edu_quizzes` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_qa_student` FOREIGN KEY (`student_id`) REFERENCES `edu_students` (`id`) ON DELETE CASCADE
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 18) Watch Progress & Sequential Completion Tracker
CREATE TABLE IF NOT EXISTS `edu_watch_progress` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `student_id` INT UNSIGNED NOT NULL,
    `lecture_id` INT UNSIGNED NOT NULL,
    `last_position_sec` INT UNSIGNED NOT NULL DEFAULT 0,
    `max_watched_sec` INT UNSIGNED NOT NULL DEFAULT 0,
    `is_completed` TINYINT(1) NOT NULL DEFAULT 0,
    `completed_at` DATETIME NULL,
    `updated_at` DATETIME NOT NULL,
    UNIQUE KEY `uk_wp_student_lecture` (`student_id`, `lecture_id`),
    KEY `idx_wp_lecture` (`lecture_id`),
    CONSTRAINT `fk_wp_student` FOREIGN KEY (`student_id`) REFERENCES `edu_students` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_wp_lecture` FOREIGN KEY (`lecture_id`) REFERENCES `edu_lectures` (`id`) ON DELETE CASCADE
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 19) Lecture Q&A Comments (Open Student Edits + CEO-Approved Deletion Requests)
CREATE TABLE IF NOT EXISTS `edu_comments` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `lecture_id` INT UNSIGNED NOT NULL,
    `parent_id` INT UNSIGNED NULL,
    `author_role` VARCHAR(20) NOT NULL,
    `student_id` INT UNSIGNED NULL,
    `teacher_id` INT UNSIGNED NULL,
    `leader_id` INT UNSIGNED NULL,
    `author_name` VARCHAR(180) NOT NULL,
    `body` TEXT NOT NULL,
    `video_timestamp_sec` INT UNSIGNED NULL,
    `status` VARCHAR(20) NOT NULL DEFAULT 'visible',
    `is_pinned` TINYINT(1) NOT NULL DEFAULT 0,
    `is_edited` TINYINT(1) NOT NULL DEFAULT 0,
    `delete_requested` TINYINT(1) NOT NULL DEFAULT 0,
    `delete_reason` VARCHAR(255) NOT NULL DEFAULT '',
    `delete_requested_at` DATETIME NULL,
    `moderated_by_role` VARCHAR(20) NOT NULL DEFAULT '',
    `moderated_reason` VARCHAR(255) NOT NULL DEFAULT '',
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NOT NULL,
    KEY `idx_com_lecture_status` (`lecture_id`, `status`, `created_at`),
    KEY `idx_com_parent` (`parent_id`),
    KEY `idx_com_student` (`student_id`),
    KEY `idx_com_del_req` (`delete_requested`, `status`),
    CONSTRAINT `fk_com_lecture` FOREIGN KEY (`lecture_id`) REFERENCES `edu_lectures` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_com_parent` FOREIGN KEY (`parent_id`) REFERENCES `edu_comments` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_com_student` FOREIGN KEY (`student_id`) REFERENCES `edu_students` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_com_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `edu_teachers` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_com_leader` FOREIGN KEY (`leader_id`) REFERENCES `edu_leaders` (`id`) ON DELETE SET NULL
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 20) Comment Edit History (Every Student Edit Archived Forever for CEO!)
CREATE TABLE IF NOT EXISTS `edu_comment_revisions` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `comment_id` INT UNSIGNED NOT NULL,
    `previous_body` TEXT NOT NULL,
    `new_body` TEXT NOT NULL,
    `edited_at` DATETIME NOT NULL,
    KEY `idx_cr_comment` (`comment_id`),
    CONSTRAINT `fk_cr_comment` FOREIGN KEY (`comment_id`) REFERENCES `edu_comments` (`id`) ON DELETE CASCADE
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 21) Profanity Filter Dictionary & Blocked Strike Evidence
CREATE TABLE IF NOT EXISTS `edu_banned_words` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `word` VARCHAR(100) NOT NULL,
    `normalized_word` VARCHAR(100) NOT NULL,
    `created_at` DATETIME NOT NULL,
    UNIQUE KEY `uk_bw_norm` (`normalized_word`)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `edu_comment_strikes` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `student_id` INT UNSIGNED NOT NULL,
    `lecture_id` INT UNSIGNED NULL,
    `attempted_text` TEXT NOT NULL,
    `matched_word` VARCHAR(100) NOT NULL,
    `created_at` DATETIME NOT NULL,
    KEY `idx_cs_student` (`student_id`, `created_at`),
    CONSTRAINT `fk_cs_student` FOREIGN KEY (`student_id`) REFERENCES `edu_students` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_cs_lecture` FOREIGN KEY (`lecture_id`) REFERENCES `edu_lectures` (`id`) ON DELETE SET NULL
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 22) Unified Multi-Channel Messaging (CEO<->Teacher, CEO<->Leader, Leader<->Student + Broadcasts)
CREATE TABLE IF NOT EXISTS `edu_messages` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `channel` VARCHAR(32) NOT NULL,
    `sender_role` VARCHAR(20) NOT NULL,
    `sender_id` INT UNSIGNED NOT NULL DEFAULT 0,
    `sender_name` VARCHAR(180) NOT NULL,
    `receiver_role` VARCHAR(20) NOT NULL,
    `receiver_id` INT UNSIGNED NOT NULL DEFAULT 0,
    `receiver_name` VARCHAR(180) NOT NULL DEFAULT '',
    `body` TEXT NOT NULL,
    `is_broadcast` TINYINT(1) NOT NULL DEFAULT 0,
    `is_read` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL,
    KEY `idx_msg_channel` (`channel`, `created_at`),
    KEY `idx_msg_receiver` (`receiver_role`, `receiver_id`, `is_read`),
    KEY `idx_msg_sender` (`sender_role`, `sender_id`)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 23) Global Accountability & Audit Logs (Every Important Action by CEO, Teacher, Leader, Student)
CREATE TABLE IF NOT EXISTS `edu_audit_logs` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `actor_role` VARCHAR(20) NOT NULL,
    `actor_id` INT UNSIGNED NOT NULL DEFAULT 0,
    `actor_name` VARCHAR(180) NOT NULL,
    `action` VARCHAR(80) NOT NULL,
    `target_type` VARCHAR(40) NOT NULL DEFAULT '',
    `target_id` INT UNSIGNED NOT NULL DEFAULT 0,
    `details_json` TEXT NOT NULL,
    `ip_address` VARCHAR(64) NOT NULL DEFAULT '',
    `created_at` DATETIME NOT NULL,
    KEY `idx_audit_role_time` (`actor_role`, `created_at`),
    KEY `idx_audit_action` (`action`)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 24) Brute-Force Login & Comment Flood Rate Limiter
CREATE TABLE IF NOT EXISTS `edu_rate_limits` (
    `bucket_key` VARCHAR(120) NOT NULL PRIMARY KEY,
    `hit_count` INT UNSIGNED NOT NULL DEFAULT 1,
    `window_start` INT UNSIGNED NOT NULL,
    `expires_at` INT UNSIGNED NOT NULL,
    KEY `idx_rl_expires` (`expires_at`)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 25) Global IP & VPN Firewall Bans (Enforced Across Every Portal)
CREATE TABLE IF NOT EXISTS `edu_ip_bans` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ip_address` VARCHAR(64) NOT NULL,
    `ban_reason` VARCHAR(255) NOT NULL DEFAULT '',
    `source_portal` VARCHAR(32) NOT NULL DEFAULT 'manual',
    `hardware_id` VARCHAR(80) NOT NULL DEFAULT '',
    `banned_by` VARCHAR(120) NOT NULL DEFAULT 'CEO',
    `hit_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `expires_at` DATETIME NULL,
    `created_at` DATETIME NOT NULL,
    UNIQUE KEY `uk_ban_ip` (`ip_address`),
    KEY `idx_ban_expires` (`expires_at`)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 26) Security & CEO Portal Access Forensics Log (Tracks Every CEO/Recovery Visit, VPN Block & Extension Alert)
CREATE TABLE IF NOT EXISTS `edu_security_events` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `event_type` VARCHAR(50) NOT NULL,
    `portal` VARCHAR(32) NOT NULL DEFAULT '',
    `severity` VARCHAR(16) NOT NULL DEFAULT 'info',
    `actor_label` VARCHAR(160) NOT NULL DEFAULT '',
    `real_ip` VARCHAR(64) NOT NULL DEFAULT '',
    `socket_ip` VARCHAR(64) NOT NULL DEFAULT '',
    `country_code` VARCHAR(12) NOT NULL DEFAULT '',
    `isp_org` VARCHAR(160) NOT NULL DEFAULT '',
    `hardware_id` VARCHAR(80) NOT NULL DEFAULT '',
    `device_label` VARCHAR(160) NOT NULL DEFAULT '',
    `user_agent` VARCHAR(255) NOT NULL DEFAULT '',
    `details_json` TEXT NOT NULL,
    `created_at` DATETIME NOT NULL,
    KEY `idx_se_type_time` (`event_type`, `created_at`),
    KEY `idx_se_portal_time` (`portal`, `created_at`),
    KEY `idx_se_real_ip` (`real_ip`)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
