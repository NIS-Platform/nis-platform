<?php
/**
 * ============================================================================
 * منصة نظم المعلومات — CEO Master Control Center API (سيطرة تامة)
 * Full management of Subjects, Sections, Lectures, Files, Quizzes, Retake Unlocks,
 * Students, Groups, Teachers, Leaders, Granular Permissions Matrix, Comments &
 * Deletion Approvals, Profanity Engine, Multi-Device Monitor, Chats, Custom Slugs & Logs.
 * ============================================================================
 */

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/staff_ops.php';
require_once dirname(__DIR__) . '/includes/geo_vpn_guard.php';
require_once dirname(__DIR__) . '/includes/arabic_matcher.php';
require_once dirname(__DIR__) . '/includes/profanity_filter.php';

nis_start_session();
nis_enforce_portal_seal('ceo', true);
$pdo = nis_db();
nis_enforce_egypt_only($pdo, true, false, 'ceo');
$action = nis_str($_GET['action'] ?? ($_POST['action'] ?? ''));
nis_register_sync_auto_bump($pdo, $action);

if ($action === 'me') {
    $ceo = nis_current_ceo($pdo);
    $settings = nis_get_settings($pdo);
    $csrf = nis_csrf_token('ceo');
    nis_session_readonly_release();
    nis_json_ok([
        'csrf'     => $csrf,
        'sync_rev' => nis_sync_rev_get($pdo),
        'platform' => ['name_ar' => $settings['platform_name_ar'] ?? 'منصة نظم المعلومات'],
        'ceo'      => $ceo,
    ]);
}

if ($action === 'sync_check') {
    $c = nis_current_ceo($pdo);
    $delReq = 0;
    $unread = 0;
    if ($c) {
        $delReq = (int)$pdo->query("SELECT COUNT(*) FROM edu_comments WHERE delete_requested = 1 AND status != 'deleted'")->fetchColumn();
        $unread = (int)$pdo->query("SELECT COUNT(*) FROM edu_messages WHERE receiver_role = 'ceo' AND is_read = 0")->fetchColumn();
    }
    nis_session_readonly_release();
    nis_json_ok([
        'rev'             => nis_sync_rev_get($pdo),
        'authenticated'   => $c !== null,
        'delete_requests' => $delReq,
        'unread_messages' => $unread,
    ]);
}

if ($action === 'login') {
    nis_require_csrf('ceo');
    global $LOGIN_MAX_ATTEMPTS, $LOGIN_WINDOW_SEC;
    $rlKey = 'login_ceo_' . nis_client_ip();
    $rl = nis_rate_limit_check($pdo, $rlKey, (int)$LOGIN_MAX_ATTEMPTS, (int)$LOGIN_WINDOW_SEC);
    if ($rl['blocked']) {
        $mins = max(1, (int)ceil($rl['retry_after'] / 60));
        nis_json_err("تم قفل المحاولات مؤقتاً لحماية لوحة المشرف العام. انتظر {$mins} دقيقة.", 429);
    }

    $in = nis_read_input();
    $user = mb_substr(trim(nis_str($in['username'] ?? '')), 0, 80, 'UTF-8');
    $pass = substr(nis_str($in['password'] ?? ''), 0, 72);
    $hwId = nis_str($in['hw_id'] ?? '');

    $settings = nis_get_settings($pdo, true);
    $expUser = (string)($settings['ceo_username'] ?? 'ceo');
    $expHash = (string)($settings['ceo_password_hash'] ?? '');

    $userMatch = hash_equals(strtolower($expUser), strtolower($user));
    $passMatch = password_verify($pass, $expHash);
    if (!$userMatch || !$passMatch) {
        nis_rate_limit_hit($pdo, $rlKey, (int)$LOGIN_WINDOW_SEC);
        nis_log_security_event($pdo, 'ceo_login_failed', 'ceo', 'critical', $user ?: 'Unknown', ['attempted_user' => $user], $hwId);
        nis_json_err('بيانات دخول المشرف العام غير صحيحة.', 401);
    }

    nis_rate_limit_clear($pdo, $rlKey);
    $newCsrf = nis_rotate_session('ceo');
    $_SESSION['nis_ceo'] = [
        'authenticated' => true,
        'login_at'      => date('Y-m-d H:i:s'),
        'epoch'         => (string)($settings['epoch_ceo'] ?? '1'),
    ];
    nis_log_security_event($pdo, 'ceo_login_success', 'ceo', 'warn', $settings['ceo_name'] ?? $user, ['username' => $user], $hwId);
    nis_audit($pdo, 'ceo', 0, $settings['ceo_name'] ?? 'CEO', 'ceo_login', 'system', 0);
    nis_json_ok(['csrf' => $newCsrf, 'ceo' => nis_current_ceo($pdo)]);
}

if ($action === 'logout') {
    nis_require_csrf('ceo');
    nis_log_security_event($pdo, 'ceo_logout', 'ceo', 'info', 'CEO', []);
    unset($_SESSION['nis_ceo']);
    nis_json_ok(['csrf' => nis_invalidate_csrf('ceo')]);
}

$ceo = nis_require_ceo($pdo);
if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'GET') {
    nis_session_readonly_release();
}

// ============================================================================
// 1) Dashboard Overview KPIs
// ============================================================================
if ($action === 'dashboard') {
    $stats = [
        'students_total'      => (int)$pdo->query("SELECT COUNT(*) FROM edu_students")->fetchColumn(),
        'students_active'     => (int)$pdo->query("SELECT COUNT(*) FROM edu_students WHERE status = 'active'")->fetchColumn(),
        'students_muted'      => (int)$pdo->query("SELECT COUNT(*) FROM edu_students WHERE status = 'muted'")->fetchColumn(),
        'students_banned'     => (int)$pdo->query("SELECT COUNT(*) FROM edu_students WHERE status = 'banned'")->fetchColumn(),
        'groups_total'        => (int)$pdo->query("SELECT COUNT(*) FROM edu_groups")->fetchColumn(),
        'teachers_total'      => (int)$pdo->query("SELECT COUNT(*) FROM edu_teachers")->fetchColumn(),
        'leaders_total'       => (int)$pdo->query("SELECT COUNT(*) FROM edu_leaders")->fetchColumn(),
        'subjects_total'      => (int)$pdo->query("SELECT COUNT(*) FROM edu_subjects")->fetchColumn(),
        'subjects_published'  => (int)$pdo->query("SELECT COUNT(*) FROM edu_subjects WHERE is_published = 1")->fetchColumn(),
        'subjects_draft'      => (int)$pdo->query("SELECT COUNT(*) FROM edu_subjects WHERE is_published = 0")->fetchColumn(),
        'lectures_total'      => (int)$pdo->query("SELECT COUNT(*) FROM edu_lectures")->fetchColumn(),
        'attachments_total'   => (int)$pdo->query("SELECT COUNT(*) FROM edu_attachments")->fetchColumn(),
        'quizzes_total'       => (int)$pdo->query("SELECT COUNT(*) FROM edu_quizzes")->fetchColumn(),
        'attempts_total'      => (int)$pdo->query("SELECT COUNT(*) FROM edu_quiz_attempts")->fetchColumn(),
        'comments_total'      => (int)$pdo->query("SELECT COUNT(*) FROM edu_comments WHERE parent_id IS NULL AND status != 'deleted'")->fetchColumn(),
        'delete_requests'     => (int)$pdo->query("SELECT COUNT(*) FROM edu_comments WHERE delete_requested = 1 AND status != 'deleted'")->fetchColumn(),
        'strikes_total'       => (int)$pdo->query("SELECT COUNT(*) FROM edu_comment_strikes")->fetchColumn(),
        'multi_device_alerts' => (int)$pdo->query("SELECT COUNT(*) FROM (SELECT student_id FROM edu_student_devices GROUP BY student_id HAVING COUNT(*) >= 2) t")->fetchColumn(),
        'unread_messages'     => (int)$pdo->query("SELECT COUNT(*) FROM edu_messages WHERE receiver_role = 'ceo' AND is_read = 0")->fetchColumn(),
    ];

    $recentLogs = array_map('nis_decrypt_event_row', $pdo->query(
        "SELECT * FROM edu_audit_logs WHERE actor_role NOT IN ('ceo_recovery','sovereign','keyring') ORDER BY id DESC LIMIT 12"
    )->fetchAll());
    $settings = nis_get_settings($pdo);
    $stBans = $pdo->prepare("SELECT COUNT(*) FROM edu_ip_bans WHERE expires_at IS NULL OR expires_at > ?");
    $stBans->execute([date('Y-m-d H:i:s')]);
    $stats['ip_bans_active'] = (int)$stBans->fetchColumn();
    $stats['security_events'] = (int)$pdo->query(
        "SELECT COUNT(*) FROM edu_security_events WHERE portal NOT IN ('ceo_recovery','sovereign','keyring') AND event_type NOT LIKE 'recovery_%' AND event_type NOT LIKE 'keyring_%'"
    )->fetchColumn();

    // Executive Bento Chart Datasets
    $grpRows = $pdo->query(
        "SELECT g.group_code, g.group_name, COUNT(s.id) AS students
         FROM edu_groups g
         LEFT JOIN edu_students s ON s.group_id = g.id
         GROUP BY g.id, g.group_code, g.group_name
         ORDER BY students DESC, g.id ASC LIMIT 8"
    )->fetchAll();
    $groupsChart = array_map(fn($g) => [
        'label' => (string)$g['group_code'],
        'title' => (string)$g['group_name'],
        'value' => (int)$g['students'],
    ], $grpRows);

    $subRows = $pdo->query(
        "SELECT sub.title, sub.code_tag,
                (SELECT COUNT(*) FROM edu_lectures l JOIN edu_sections sc ON sc.id = l.section_id WHERE sc.subject_id = sub.id) AS lectures,
                (SELECT COUNT(*) FROM edu_quiz_attempts qa JOIN edu_quizzes q ON q.id = qa.quiz_id WHERE q.subject_id = sub.id) AS attempts
         FROM edu_subjects sub ORDER BY sub.sort_order ASC LIMIT 8"
    )->fetchAll();
    $subjectsChart = array_map(fn($s) => [
        'label'    => mb_substr((string)($s['code_tag'] ?: $s['title']), 0, 14, 'UTF-8'),
        'title'    => (string)$s['title'],
        'lectures' => (int)$s['lectures'],
        'attempts' => (int)$s['attempts'],
        'value'    => (int)$s['lectures'] + (int)$s['attempts'],
    ], $subRows);

    $wafCnt  = (int)$pdo->query("SELECT COUNT(*) FROM edu_security_events WHERE portal NOT IN ('ceo_recovery','sovereign','keyring') AND event_type IN ('waf_attack_blocked','waf_scanner_blocked')")->fetchColumn();
    $vpnCnt  = (int)$pdo->query("SELECT COUNT(*) FROM edu_security_events WHERE portal NOT IN ('ceo_recovery','sovereign','keyring') AND event_type IN ('vpn_or_foreign_blocked','ip_ban_blocked')")->fetchColumn();
    $extCnt  = (int)$pdo->query("SELECT COUNT(*) FROM edu_security_events WHERE portal NOT IN ('ceo_recovery','sovereign','keyring') AND event_type = 'extension_blocked'")->fetchColumn();
    $failCnt = (int)$pdo->query("SELECT COUNT(*) FROM edu_security_events WHERE portal = 'ceo' AND event_type = 'ceo_login_failed'")->fetchColumn();
    $stats['waf_blocks'] = $wafCnt;

    nis_json_ok([
        'stats'       => $stats,
        'recent_logs' => $recentLogs,
        'visitor_net' => nis_resolve_network_identity(),
        'slugs'       => [
            'ceo'     => $settings['slug_ceo'] ?? '',
            'teacher' => $settings['slug_teacher'] ?? '',
            'leader'  => $settings['slug_leader'] ?? '',
        ],
        'charts'      => [
            'groups_breakdown'   => $groupsChart,
            'subjects_breakdown' => $subjectsChart,
            'security_breakdown' => [
                ['label' => 'WAF Attacks',   'value' => $wafCnt],
                ['label' => 'VPN / IP Bans', 'value' => $vpnCnt],
                ['label' => 'Ext Alerts',    'value' => $extCnt],
                ['label' => 'Auth Fails',    'value' => $failCnt],
            ],
        ],
    ]);
}

// ============================================================================
// 2) Subjects CRUD (New subjects default Draft=0; live editable while Open!)
// ============================================================================
if ($action === 'subjects_list') {
    $rows = $pdo->query(
        "SELECT sub.*,
                (SELECT COUNT(*) FROM edu_sections s WHERE s.subject_id = sub.id) AS section_count,
                (SELECT COUNT(*) FROM edu_lectures l JOIN edu_sections s2 ON s2.id = l.section_id WHERE s2.subject_id = sub.id) AS lecture_count,
                (SELECT COUNT(*) FROM edu_quizzes q WHERE q.subject_id = sub.id) AS quiz_count
         FROM edu_subjects sub
         ORDER BY sub.sort_order ASC, sub.id ASC"
    )->fetchAll();
    nis_json_ok(['subjects' => $rows]);
}

if ($action === 'subject_save') {
    nis_require_csrf('ceo');
    $in = nis_read_input();
    $id    = (int)($in['id'] ?? 0);
    $title = mb_substr(trim(nis_str($in['title'] ?? '')), 0, 155, 'UTF-8');
    $code  = mb_substr(trim(nis_str($in['code_tag'] ?? '')), 0, 36, 'UTF-8');
    $desc  = mb_substr(trim(nis_str($in['description'] ?? '')), 0, 4000, 'UTF-8');
    $color = nis_safe_hex_color(nis_str($in['accent_color'] ?? '#1D63ED'));
    $icon  = trim(nis_str($in['icon_label'] ?? 'NIS')) ?: 'NIS';
    $pub   = isset($in['is_published']) ? (int)(bool)$in['is_published'] : 0; // Draft by default!
    $fnav  = !empty($in['free_navigation']) ? 1 : 0;
    $order = nis_int($in['sort_order'] ?? 0, 0, 99999);

    if ($title === '') nis_json_err('يرجى إدخال اسم المادة.');
    $now = date('Y-m-d H:i:s');

    if ($id > 0) {
        $pdo->prepare(
            "UPDATE edu_subjects
             SET title = :t, code_tag = :ct, description = :d, accent_color = :ac, icon_label = :ic,
                 is_published = :pub, free_navigation = :fn, sort_order = :so, updated_at = :u
             WHERE id = :id"
        )->execute([
            ':t' => $title, ':ct' => $code, ':d' => $desc, ':ac' => $color, ':ic' => mb_substr($icon, 0, 20, 'UTF-8'),
            ':pub' => $pub, ':fn' => $fnav, ':so' => max(1, $order), ':u' => $now, ':id' => $id,
        ]);
        nis_audit($pdo, 'ceo', 0, $ceo['full_name'], 'subject_update', 'subject', $id, ['title' => $title, 'published' => $pub, 'free_nav' => $fnav]);
        nis_json_ok(['id' => $id]);
    }

    if ($order <= 0) {
        $order = (int)$pdo->query("SELECT COALESCE(MAX(sort_order), 0) + 1 FROM edu_subjects")->fetchColumn();
    }
    $pdo->prepare(
        "INSERT INTO edu_subjects (title, code_tag, description, accent_color, icon_label, is_published, free_navigation, sort_order, created_at, updated_at)
         VALUES (:t, :ct, :d, :ac, :ic, :pub, :fn, :so, :c, :u)"
    )->execute([
        ':t' => $title, ':ct' => $code, ':d' => $desc, ':ac' => $color, ':ic' => mb_substr($icon, 0, 20, 'UTF-8'),
        ':pub' => $pub, ':fn' => $fnav, ':so' => $order, ':c' => $now, ':u' => $now,
    ]);
    $newId = (int)$pdo->lastInsertId();
    nis_audit($pdo, 'ceo', 0, $ceo['full_name'], 'subject_create', 'subject', $newId, ['title' => $title, 'published' => $pub]);
    nis_json_ok(['id' => $newId]);
}

if ($action === 'subject_toggle') {
    nis_require_csrf('ceo');
    $in = nis_read_input();
    $id = (int)($in['id'] ?? 0);
    $field = ($in['field'] ?? '') === 'free_navigation' ? 'free_navigation' : 'is_published';
    $val = !empty($in['value']) ? 1 : 0;
    if ($id <= 0) nis_json_err('مادة غير صالحة.');
    $pdo->prepare("UPDATE edu_subjects SET {$field} = ?, updated_at = ? WHERE id = ?")->execute([$val, date('Y-m-d H:i:s'), $id]);
    nis_audit($pdo, 'ceo', 0, $ceo['full_name'], 'subject_toggle_' . $field, 'subject', $id, ['value' => $val]);
    nis_json_ok();
}

if ($action === 'subject_delete') {
    nis_require_csrf('ceo');
    $in = nis_read_input();
    $id = (int)($in['id'] ?? 0);
    if ($id <= 0) nis_json_err('مادة غير صالحة.');
    // Clean up physical files belonging to this subject's lectures
    $stF = $pdo->prepare(
        "SELECT a.stored_path FROM edu_attachments a
         JOIN edu_lectures l ON l.id = a.lecture_id
         JOIN edu_sections s ON s.id = l.section_id
         WHERE s.subject_id = ?"
    );
    $stF->execute([$id]);
    foreach ($stF->fetchAll(PDO::FETCH_COLUMN) as $fp) nis_delete_uploaded_file((string)$fp);

    $stQi = $pdo->prepare(
        "SELECT qq.question_image FROM edu_quiz_questions qq
         JOIN edu_quizzes q ON q.id = qq.quiz_id
         WHERE q.subject_id = ? AND qq.question_image != ''"
    );
    $stQi->execute([$id]);
    foreach ($stQi->fetchAll(PDO::FETCH_COLUMN) as $qi) nis_delete_uploaded_file((string)$qi);

    $pdo->prepare("DELETE FROM edu_subjects WHERE id = ?")->execute([$id]);
    nis_audit($pdo, 'ceo', 0, $ceo['full_name'], 'subject_delete', 'subject', $id);
    nis_json_ok();
}

// ============================================================================
// 3) Curriculum, Sections, Lectures & Files (Using Shared Ops + Delete)
// ============================================================================
if ($action === 'curriculum') {
    nis_json_ok(nis_op_subject_curriculum($pdo, $ceo, (int)($_GET['subject_id'] ?? 0)));
}
if ($action === 'save_section') {
    nis_require_csrf('ceo');
    nis_json_ok(nis_op_save_section($pdo, $ceo, nis_read_input()));
}
if ($action === 'delete_section') {
    nis_require_csrf('ceo');
    $id = (int)(nis_read_input()['id'] ?? 0);
    if ($id <= 0) nis_json_err('سكشن غير صالح.');
    $stF = $pdo->prepare("SELECT a.stored_path FROM edu_attachments a JOIN edu_lectures l ON l.id = a.lecture_id WHERE l.section_id = ?");
    $stF->execute([$id]);
    foreach ($stF->fetchAll(PDO::FETCH_COLUMN) as $fp) nis_delete_uploaded_file((string)$fp);
    $pdo->prepare("DELETE FROM edu_sections WHERE id = ?")->execute([$id]);
    nis_audit($pdo, 'ceo', 0, $ceo['full_name'], 'section_delete', 'section', $id);
    nis_json_ok();
}
if ($action === 'save_lecture') {
    nis_require_csrf('ceo');
    nis_json_ok(nis_op_save_lecture($pdo, $ceo, nis_read_input()));
}
if ($action === 'delete_lecture') {
    nis_require_csrf('ceo');
    $id = (int)(nis_read_input()['id'] ?? 0);
    if ($id <= 0) nis_json_err('محاضرة غير صالحة.');
    $stF = $pdo->prepare("SELECT stored_path FROM edu_attachments WHERE lecture_id = ?");
    $stF->execute([$id]);
    foreach ($stF->fetchAll(PDO::FETCH_COLUMN) as $fp) nis_delete_uploaded_file((string)$fp);
    $pdo->prepare("DELETE FROM edu_lectures WHERE id = ?")->execute([$id]);
    nis_audit($pdo, 'ceo', 0, $ceo['full_name'], 'lecture_delete', 'lecture', $id);
    nis_json_ok();
}
if ($action === 'upload_attachment') {
    nis_require_csrf('ceo');
    nis_json_ok(nis_op_upload_attachment($pdo, $ceo));
}
if ($action === 'delete_attachment') {
    nis_require_csrf('ceo');
    nis_op_delete_attachment($pdo, $ceo, (int)(nis_read_input()['id'] ?? 0));
    nis_json_ok();
}

// ============================================================================
// 4) Quizzes, Questions, Grades & Boolean Retake Unlocks
// ============================================================================
if ($action === 'quizzes') {
    nis_json_ok(['quizzes' => nis_op_list_quizzes($pdo, $ceo, (int)($_GET['subject_id'] ?? 0))]);
}
if ($action === 'quiz_detail') {
    nis_json_ok(nis_op_quiz_detail($pdo, $ceo, (int)($_GET['quiz_id'] ?? 0)));
}
if ($action === 'save_quiz') {
    nis_require_csrf('ceo');
    nis_json_ok(nis_op_save_quiz($pdo, $ceo, nis_read_input()));
}
if ($action === 'delete_quiz') {
    nis_require_csrf('ceo');
    nis_op_delete_quiz($pdo, $ceo, (int)(nis_read_input()['id'] ?? 0));
    nis_json_ok();
}
if ($action === 'save_question') {
    nis_require_csrf('ceo');
    nis_json_ok(nis_op_save_question($pdo, $ceo, nis_read_input()));
}
if ($action === 'delete_question') {
    nis_require_csrf('ceo');
    nis_op_delete_question($pdo, $ceo, (int)(nis_read_input()['id'] ?? 0));
    nis_json_ok();
}
if ($action === 'quiz_grades') {
    nis_json_ok(['grades' => nis_op_quiz_grades($pdo, $ceo, (int)($_GET['quiz_id'] ?? 0))]);
}
if ($action === 'toggle_retake') {
    nis_require_csrf('ceo');
    $in = nis_read_input();
    nis_op_toggle_retake($pdo, $ceo, (int)($in['student_id'] ?? 0), (int)($in['quiz_id'] ?? 0), !empty($in['unlock']));
    nis_json_ok();
}

// ============================================================================
// 5) Dynamic Groups CRUD (Protects NG Default Group!)
// ============================================================================
if ($action === 'groups_list') {
    $rows = $pdo->query(
        "SELECT g.*,
                (SELECT COUNT(*) FROM edu_students s WHERE s.group_id = g.id) AS student_count,
                (SELECT COUNT(*) FROM edu_leader_groups lg WHERE lg.group_id = g.id) AS leader_count
         FROM edu_groups g
         ORDER BY g.is_default DESC, g.id ASC"
    )->fetchAll();
    nis_json_ok(['groups' => $rows]);
}

if ($action === 'group_save') {
    nis_require_csrf('ceo');
    $in = nis_read_input();
    $id   = (int)($in['id'] ?? 0);
    $code = mb_substr(strtoupper(trim(nis_str($in['group_code'] ?? ''))), 0, 36, 'UTF-8');
    $name = mb_substr(trim(nis_str($in['group_name'] ?? '')), 0, 115, 'UTF-8');
    $act  = isset($in['is_active']) ? (int)(bool)$in['is_active'] : 1;

    if ($code === '' || $name === '') nis_json_err('يرجى إدخال كود واسم المجموعة.');

    if ($id > 0) {
        $ex = $pdo->prepare("SELECT * FROM edu_groups WHERE id = ?");
        $ex->execute([$id]);
        $row = $ex->fetch();
        if (!$row) nis_json_err('المجموعة غير موجودة.', 404);
        if (!empty($row['is_default'])) {
            $code = 'NG'; // Keep NG immutable as code
            $act = 1;
        }
        $pdo->prepare("UPDATE edu_groups SET group_code = ?, group_name = ?, is_active = ? WHERE id = ?")
            ->execute([$code, $name, $act, $id]);
        nis_audit($pdo, 'ceo', 0, $ceo['full_name'], 'group_update', 'group', $id, ['code' => $code, 'name' => $name]);
        nis_json_ok(['id' => $id]);
    }

    try {
        $pdo->prepare("INSERT INTO edu_groups (group_code, group_name, is_default, is_active, created_at) VALUES (?, ?, 0, ?, ?)")
            ->execute([$code, $name, $act, date('Y-m-d H:i:s')]);
    } catch (Throwable $e) {
        nis_json_err('كود المجموعة موجود مسبقاً.');
    }
    $newId = (int)$pdo->lastInsertId();
    nis_audit($pdo, 'ceo', 0, $ceo['full_name'], 'group_create', 'group', $newId, ['code' => $code, 'name' => $name]);
    nis_json_ok(['id' => $newId]);
}

if ($action === 'group_delete') {
    nis_require_csrf('ceo');
    $id = (int)(nis_read_input()['id'] ?? 0);
    $ex = $pdo->prepare("SELECT * FROM edu_groups WHERE id = ?");
    $ex->execute([$id]);
    $row = $ex->fetch();
    if (!$row) nis_json_err('المجموعة غير موجودة.', 404);
    if (!empty($row['is_default'])) {
        nis_json_err('لا يمكن حذف المجموعة الافتراضية NG (No Group).');
    }
    $ngId = (int)$pdo->query("SELECT id FROM edu_groups WHERE is_default = 1 LIMIT 1")->fetchColumn();
    if ($ngId > 0) {
        $pdo->prepare("UPDATE edu_students SET group_id = ? WHERE group_id = ?")->execute([$ngId, $id]);
    }
    $pdo->prepare("DELETE FROM edu_groups WHERE id = ?")->execute([$id]);
    nis_audit($pdo, 'ceo', 0, $ceo['full_name'], 'group_delete', 'group', $id, ['code' => $row['group_code']]);
    nis_json_ok();
}

// ============================================================================
// 6) Students CRUD + 2,223 Sync + Full Student Diagnostic Profile
// ============================================================================
if ($action === 'students_list') {
    $q       = trim(nis_str($_GET['q'] ?? ''));
    $groupId = nis_int($_GET['group_id'] ?? 0, 0, 2147483647);
    $status  = trim(nis_str($_GET['status'] ?? ''));
    $page    = nis_int($_GET['page'] ?? 1, 1, 10000);
    $perPage = 30;
    $offset  = ($page - 1) * $perPage;

    $where = ['1=1'];
    $params = [];
    if ($q !== '') {
        $qEsc  = nis_like_escape($q);
        $qNorm = nis_like_escape(nis_normalize_ar($q));
        $where[] = "(s.student_code LIKE ? OR s.full_name LIKE ? OR s.normalized_name LIKE ?)";
        $params[] = "%$qEsc%";
        $params[] = "%$qEsc%";
        $params[] = "%$qNorm%";
    }
    if ($groupId > 0) {
        $where[] = "s.group_id = ?";
        $params[] = $groupId;
    }
    if (in_array($status, ['active', 'muted', 'banned'], true)) {
        $where[] = "s.status = ?";
        $params[] = $status;
    }

    $wSql = implode(' AND ', $where);
    $stCnt = $pdo->prepare("SELECT COUNT(*) FROM edu_students s WHERE $wSql");
    $stCnt->execute($params);
    $total = (int)$stCnt->fetchColumn();

    $st = $pdo->prepare(
        "SELECT s.*, g.group_code, g.group_name,
                (SELECT COUNT(*) FROM edu_student_devices d WHERE d.student_id = s.id) AS device_count,
                (SELECT COUNT(*) FROM edu_quiz_attempts qa WHERE qa.student_id = s.id) AS quiz_count
         FROM edu_students s
         LEFT JOIN edu_groups g ON g.id = s.group_id
         WHERE $wSql
         ORDER BY s.last_login_at DESC, s.id ASC
         LIMIT $perPage OFFSET $offset"
    );
    $st->execute($params);

    nis_json_ok([
        'students'    => $st->fetchAll(),
        'total'       => $total,
        'page'        => $page,
        'total_pages' => max(1, (int)ceil($total / $perPage)),
    ]);
}

if ($action === 'student_save') {
    nis_require_csrf('ceo');
    $in = nis_read_input();
    $id     = (int)($in['id'] ?? 0);
    $code   = mb_substr(nis_normalize_digits(nis_str($in['student_code'] ?? '')), 0, 36, 'UTF-8');
    $name   = mb_substr(trim(nis_str($in['full_name'] ?? '')), 0, 175, 'UTF-8');
    $gid    = (int)($in['group_id'] ?? 0);
    $phone  = mb_substr(trim(nis_str($in['phone'] ?? '')), 0, 30, 'UTF-8');
    $rawStatus = nis_str($in['status'] ?? '');
    $status = in_array($rawStatus, ['active', 'muted', 'banned'], true) ? $rawStatus : 'active';
    $banR   = mb_substr(trim(nis_str($in['ban_reason'] ?? '')), 0, 250, 'UTF-8');
    $resetS = !empty($in['reset_strikes']);

    if ($code === '' || $name === '') nis_json_err('يرجى إدخال الاسم والكود.');
    if ($gid <= 0) {
        $gid = (int)$pdo->query("SELECT id FROM edu_groups WHERE is_default = 1 LIMIT 1")->fetchColumn();
    }
    $norm = mb_substr(nis_normalize_ar($name), 0, 175, 'UTF-8');

    if ($id > 0) {
        $sql = "UPDATE edu_students SET student_code = :c, full_name = :n, normalized_name = :nm, group_id = :g, phone = :p, status = :s, ban_reason = :br"
             . ($resetS ? ", strike_count = 0" : "")
             . " WHERE id = :id";
        try {
            $pdo->prepare($sql)->execute([
                ':c' => $code, ':n' => $name, ':nm' => $norm, ':g' => $gid ?: null,
                ':p' => $phone, ':s' => $status, ':br' => $banR, ':id' => $id,
            ]);
        } catch (Throwable $e) {
            nis_json_err('كود الطالب مستخدم لطالب آخر بالفعل.');
        }
        nis_audit($pdo, 'ceo', 0, $ceo['full_name'], 'student_update', 'student', $id, ['code' => $code, 'status' => $status]);
        nis_json_ok(['id' => $id]);
    }

    try {
        $pdo->prepare(
            "INSERT INTO edu_students (student_code, full_name, normalized_name, group_id, phone, status, ban_reason, strike_count, created_at)
             VALUES (:c, :n, :nm, :g, :p, :s, :br, 0, :t)"
        )->execute([
            ':c' => $code, ':n' => $name, ':nm' => $norm, ':g' => $gid ?: null,
            ':p' => $phone, ':s' => $status, ':br' => $banR, ':t' => date('Y-m-d H:i:s'),
        ]);
    } catch (Throwable $e) {
        nis_json_err('كود الطالب موجود مسبقاً في قاعدة البيانات.');
    }
    $newId = (int)$pdo->lastInsertId();
    nis_audit($pdo, 'ceo', 0, $ceo['full_name'], 'student_create', 'student', $newId, ['code' => $code, 'name' => $name]);
    nis_json_ok(['id' => $newId]);
}

if ($action === 'student_delete') {
    nis_require_csrf('ceo');
    $id = (int)(nis_read_input()['id'] ?? 0);
    if ($id <= 0) nis_json_err('طالب غير صالح.');
    $pdo->prepare("DELETE FROM edu_students WHERE id = ?")->execute([$id]);
    nis_audit($pdo, 'ceo', 0, $ceo['full_name'], 'student_delete', 'student', $id);
    nis_json_ok();
}

if ($action === 'sync_students_file') {
    nis_require_csrf('ceo');
    $res = nis_import_students_from_php($pdo);
    nis_audit($pdo, 'ceo', 0, $ceo['full_name'], 'students_sync_php', 'system', 0, $res);
    nis_json_ok($res);
}

if ($action === 'student_profile') {
    $sid = (int)($_GET['student_id'] ?? 0);
    $st = $pdo->prepare("SELECT s.*, g.group_code, g.group_name FROM edu_students s LEFT JOIN edu_groups g ON g.id = s.group_id WHERE s.id = ?");
    $st->execute([$sid]);
    $student = $st->fetch();
    if (!$student) nis_json_err('الطالب غير موجود.', 404);

    $devices = $pdo->prepare("SELECT * FROM edu_student_devices WHERE student_id = ? ORDER BY last_seen_at DESC");
    $devices->execute([$sid]);
    $attempts = $pdo->prepare(
        "SELECT qa.*, q.title AS quiz_title, sub.title AS subject_title, COALESCE(ql.retake_unlocked, 0) AS retake_unlocked
         FROM edu_quiz_attempts qa
         JOIN edu_quizzes q ON q.id = qa.quiz_id
         JOIN edu_subjects sub ON sub.id = q.subject_id
         LEFT JOIN edu_quiz_locks ql ON ql.quiz_id = qa.quiz_id AND ql.student_id = qa.student_id
         WHERE qa.student_id = ? ORDER BY qa.submitted_at DESC LIMIT 40"
    );
    $attempts->execute([$sid]);
    $strikes = $pdo->prepare("SELECT * FROM edu_comment_strikes WHERE student_id = ? ORDER BY created_at DESC LIMIT 30");
    $strikes->execute([$sid]);
    $watch = $pdo->prepare(
        "SELECT wp.*, l.title AS lecture_title, sub.title AS subject_title
         FROM edu_watch_progress wp
         JOIN edu_lectures l ON l.id = wp.lecture_id
         JOIN edu_sections sec ON sec.id = l.section_id
         JOIN edu_subjects sub ON sub.id = sec.subject_id
         WHERE wp.student_id = ? ORDER BY wp.updated_at DESC LIMIT 40"
    );
    $watch->execute([$sid]);

    $attemptRows = $attempts->fetchAll();
    foreach ($attemptRows as &$ar) {
        if (function_exists('nis_decrypt_field')) {
            $ar['frozen_snapshot_json'] = nis_decrypt_field((string)$ar['frozen_snapshot_json'], 'attempt');
            $ar['answers_json'] = nis_decrypt_field((string)$ar['answers_json'], 'attempt');
        }
    }
    unset($ar);

    nis_json_ok([
        'student'  => $student,
        'devices'  => $devices->fetchAll(),
        'attempts' => $attemptRows,
        'strikes'  => $strikes->fetchAll(),
        'watched'  => $watch->fetchAll(),
    ]);
}

// ============================================================================
// 7) Teachers CRUD
// ============================================================================
if ($action === 'teachers_list') {
    $rows = $pdo->query("SELECT * FROM edu_teachers ORDER BY id DESC")->fetchAll();
    foreach ($rows as &$r) {
        unset($r['password_hash']);
        $r['permissions'] = nis_decode_permissions($r['permissions_json'] ?? '', 'teacher');
        $stS = $pdo->prepare("SELECT subject_id FROM edu_teacher_subjects WHERE teacher_id = ?");
        $stS->execute([(int)$r['id']]);
        $r['subject_ids'] = array_map('intval', $stS->fetchAll(PDO::FETCH_COLUMN));
    }
    unset($r);
    nis_json_ok(['teachers' => $rows]);
}

if ($action === 'teacher_save') {
    nis_require_csrf('ceo');
    $in = nis_read_input();
    $id     = (int)($in['id'] ?? 0);
    $user   = mb_substr(trim(nis_str($in['username'] ?? '')), 0, 55, 'UTF-8');
    $name   = mb_substr(trim(nis_str($in['full_name'] ?? '')), 0, 135, 'UTF-8');
    $pass   = substr(nis_str($in['password'] ?? ''), 0, 72);
    $spec   = mb_substr(trim(nis_str($in['specialty'] ?? '')), 0, 115, 'UTF-8');
    $allSub = !empty($in['all_subjects']) ? 1 : 0;
    $active = isset($in['is_active']) ? (int)(bool)$in['is_active'] : 1;
    $subIds = array_values(array_unique(array_filter(array_map('intval', is_array($in['subject_ids'] ?? null) ? $in['subject_ids'] : []))));

    if ($user === '' || $name === '') nis_json_err('يرجى إدخال اسم المستخدم والاسم الكامل للمدرس.');

    if ($id > 0) {
        $sql = "UPDATE edu_teachers SET username = :u, full_name = :n, specialty = :s, all_subjects = :a, is_active = :act";
        $params = [':u' => $user, ':n' => $name, ':s' => $spec, ':a' => $allSub, ':act' => $active, ':id' => $id];
        if ($pass !== '') {
            $sql .= ", password_hash = :ph";
            $params[':ph'] = password_hash($pass, PASSWORD_DEFAULT);
        }
        $sql .= " WHERE id = :id";
        try {
            $pdo->prepare($sql)->execute($params);
        } catch (Throwable $e) {
            nis_json_err('اسم المستخدم مستخدم لمدرس آخر.');
        }
        $pdo->prepare("DELETE FROM edu_teacher_subjects WHERE teacher_id = ?")->execute([$id]);
        $insS = $pdo->prepare("INSERT IGNORE INTO edu_teacher_subjects (teacher_id, subject_id) VALUES (?, ?)");
        foreach ($subIds as $sid) $insS->execute([$id, $sid]);
        nis_audit($pdo, 'ceo', 0, $ceo['full_name'], 'teacher_update', 'teacher', $id, ['username' => $user]);
        nis_json_ok(['id' => $id]);
    }

    if (strlen($pass) < 4) nis_json_err('يرجى تحديد كلمة مرور لا تقل عن 4 أحرف للمدرس الجديد.');
    $permsJson = json_encode(nis_default_permissions('teacher'));
    try {
        $pdo->prepare(
            "INSERT INTO edu_teachers (username, full_name, password_hash, specialty, all_subjects, permissions_json, is_active, created_at)
             VALUES (:u, :n, :ph, :s, :a, :pm, :act, :c)"
        )->execute([
            ':u' => $user, ':n' => $name, ':ph' => password_hash($pass, PASSWORD_DEFAULT),
            ':s' => $spec, ':a' => $allSub, ':pm' => $permsJson, ':act' => $active, ':c' => date('Y-m-d H:i:s'),
        ]);
    } catch (Throwable $e) {
        nis_json_err('اسم المستخدم مستخدم مسبقاً.');
    }
    $newId = (int)$pdo->lastInsertId();
    $insS = $pdo->prepare("INSERT IGNORE INTO edu_teacher_subjects (teacher_id, subject_id) VALUES (?, ?)");
    foreach ($subIds as $sid) $insS->execute([$newId, $sid]);
    nis_audit($pdo, 'ceo', 0, $ceo['full_name'], 'teacher_create', 'teacher', $newId, ['username' => $user]);
    nis_json_ok(['id' => $newId]);
}

if ($action === 'teacher_delete') {
    nis_require_csrf('ceo');
    $id = (int)(nis_read_input()['id'] ?? 0);
    $pdo->prepare("DELETE FROM edu_teachers WHERE id = ?")->execute([$id]);
    nis_audit($pdo, 'ceo', 0, $ceo['full_name'], 'teacher_delete', 'teacher', $id);
    nis_json_ok();
}

// ============================================================================
// 8) Leaders CRUD (Group Leaders — Above Students, Below Teachers)
// ============================================================================
if ($action === 'leaders_list') {
    $rows = $pdo->query("SELECT * FROM edu_leaders ORDER BY id DESC")->fetchAll();
    foreach ($rows as &$r) {
        unset($r['password_hash']);
        $r['permissions'] = nis_decode_permissions($r['permissions_json'] ?? '', 'leader');
        $stG = $pdo->prepare("SELECT group_id FROM edu_leader_groups WHERE leader_id = ?");
        $stG->execute([(int)$r['id']]);
        $r['group_ids'] = array_map('intval', $stG->fetchAll(PDO::FETCH_COLUMN));
        $stS = $pdo->prepare("SELECT subject_id FROM edu_leader_subjects WHERE leader_id = ?");
        $stS->execute([(int)$r['id']]);
        $r['subject_ids'] = array_map('intval', $stS->fetchAll(PDO::FETCH_COLUMN));
    }
    unset($r);
    nis_json_ok(['leaders' => $rows]);
}

if ($action === 'leader_save') {
    nis_require_csrf('ceo');
    $in = nis_read_input();
    $id     = (int)($in['id'] ?? 0);
    $user   = mb_substr(trim(nis_str($in['username'] ?? '')), 0, 55, 'UTF-8');
    $name   = mb_substr(trim(nis_str($in['full_name'] ?? '')), 0, 135, 'UTF-8');
    $pass   = substr(nis_str($in['password'] ?? ''), 0, 72);
    $stCode = mb_substr(trim(nis_str($in['student_code'] ?? '')), 0, 36, 'UTF-8');
    $allSub = !empty($in['all_subjects']) ? 1 : 0;
    $active = isset($in['is_active']) ? (int)(bool)$in['is_active'] : 1;
    $grpIds = array_values(array_unique(array_filter(array_map('intval', is_array($in['group_ids'] ?? null) ? $in['group_ids'] : []))));
    $subIds = array_values(array_unique(array_filter(array_map('intval', is_array($in['subject_ids'] ?? null) ? $in['subject_ids'] : []))));

    if ($user === '' || $name === '') nis_json_err('يرجى إدخال اسم المستخدم والاسم الكامل للقائد.');

    if ($id > 0) {
        $sql = "UPDATE edu_leaders SET username = :u, full_name = :n, student_code = :sc, all_subjects = :a, is_active = :act";
        $params = [':u' => $user, ':n' => $name, ':sc' => $stCode, ':a' => $allSub, ':act' => $active, ':id' => $id];
        if ($pass !== '') {
            $sql .= ", password_hash = :ph";
            $params[':ph'] = password_hash($pass, PASSWORD_DEFAULT);
        }
        $sql .= " WHERE id = :id";
        try {
            $pdo->prepare($sql)->execute($params);
        } catch (Throwable $e) {
            nis_json_err('اسم المستخدم مستخدم لقائد آخر.');
        }
        $pdo->prepare("DELETE FROM edu_leader_groups WHERE leader_id = ?")->execute([$id]);
        $insG = $pdo->prepare("INSERT IGNORE INTO edu_leader_groups (leader_id, group_id) VALUES (?, ?)");
        foreach ($grpIds as $gid) $insG->execute([$id, $gid]);

        $pdo->prepare("DELETE FROM edu_leader_subjects WHERE leader_id = ?")->execute([$id]);
        $insS = $pdo->prepare("INSERT IGNORE INTO edu_leader_subjects (leader_id, subject_id) VALUES (?, ?)");
        foreach ($subIds as $sid) $insS->execute([$id, $sid]);

        nis_audit($pdo, 'ceo', 0, $ceo['full_name'], 'leader_update', 'leader', $id, ['username' => $user]);
        nis_json_ok(['id' => $id]);
    }

    if (strlen($pass) < 4) nis_json_err('يرجى تحديد كلمة مرور لا تقل عن 4 أحرف للقائد الجديد.');
    $permsJson = json_encode(nis_default_permissions('leader'));
    try {
        $pdo->prepare(
            "INSERT INTO edu_leaders (username, full_name, password_hash, student_code, all_subjects, permissions_json, is_active, created_at)
             VALUES (:u, :n, :ph, :sc, :a, :pm, :act, :c)"
        )->execute([
            ':u' => $user, ':n' => $name, ':ph' => password_hash($pass, PASSWORD_DEFAULT),
            ':sc' => $stCode, ':a' => $allSub, ':pm' => $permsJson, ':act' => $active, ':c' => date('Y-m-d H:i:s'),
        ]);
    } catch (Throwable $e) {
        nis_json_err('اسم المستخدم مستخدم مسبقاً.');
    }
    $newId = (int)$pdo->lastInsertId();
    $insG = $pdo->prepare("INSERT IGNORE INTO edu_leader_groups (leader_id, group_id) VALUES (?, ?)");
    foreach ($grpIds as $gid) $insG->execute([$newId, $gid]);
    $insS = $pdo->prepare("INSERT IGNORE INTO edu_leader_subjects (leader_id, subject_id) VALUES (?, ?)");
    foreach ($subIds as $sid) $insS->execute([$newId, $sid]);

    nis_audit($pdo, 'ceo', 0, $ceo['full_name'], 'leader_create', 'leader', $newId, ['username' => $user]);
    nis_json_ok(['id' => $newId]);
}

if ($action === 'leader_delete') {
    nis_require_csrf('ceo');
    $id = (int)(nis_read_input()['id'] ?? 0);
    $pdo->prepare("DELETE FROM edu_leaders WHERE id = ?")->execute([$id]);
    nis_audit($pdo, 'ceo', 0, $ceo['full_name'], 'leader_delete', 'leader', $id);
    nis_json_ok();
}

// ============================================================================
// 9) Granular CEO Permission Control Center (قسم الصلاحيات — سيطرة تامة!)
// ============================================================================
if ($action === 'permissions_overview') {
    $teachers = $pdo->query("SELECT id, username, full_name, specialty, permissions_json, is_active FROM edu_teachers ORDER BY id")->fetchAll();
    foreach ($teachers as &$t) {
        $t['permissions'] = nis_decode_permissions($t['permissions_json'] ?? '', 'teacher');
        unset($t['permissions_json']);
    }
    unset($t);

    $leaders = $pdo->query("SELECT id, username, full_name, student_code, permissions_json, is_active FROM edu_leaders ORDER BY id")->fetchAll();
    foreach ($leaders as &$l) {
        $l['permissions'] = nis_decode_permissions($l['permissions_json'] ?? '', 'leader');
        unset($l['permissions_json']);
    }
    unset($l);

    nis_json_ok([
        'catalog'  => nis_permission_catalog(),
        'teachers' => $teachers,
        'leaders'  => $leaders,
    ]);
}

if ($action === 'permissions_save') {
    nis_require_csrf('ceo');
    $in = nis_read_input();
    $role = ($in['target_role'] ?? '') === 'leader' ? 'leader' : 'teacher';
    $id = (int)($in['target_id'] ?? 0);
    $perms = nis_sanitize_permissions(is_array($in['permissions'] ?? null) ? $in['permissions'] : []);
    if ($id <= 0) nis_json_err('معرف الحساب غير صالح.');

    $table = ($role === 'leader') ? 'edu_leaders' : 'edu_teachers';
    $pdo->prepare("UPDATE {$table} SET permissions_json = ? WHERE id = ?")->execute([json_encode($perms), $id]);
    nis_audit($pdo, 'ceo', 0, $ceo['full_name'], 'permissions_update', $role, $id, $perms);
    nis_json_ok(['permissions' => $perms]);
}

// ============================================================================
// 10) Comments, Edit Revisions & CEO Deletion Requests Approval Queue
// ============================================================================
if ($action === 'comments') {
    nis_json_ok(['comments' => nis_op_list_comments($pdo, $ceo, nis_str($_GET['filter'] ?? 'all'), (int)($_GET['subject_id'] ?? 0))]);
}
if ($action === 'reply_comment') {
    nis_require_csrf('ceo');
    $in = nis_read_input();
    nis_json_ok(nis_op_reply_comment($pdo, $ceo, (int)($in['parent_id'] ?? 0), nis_str($in['body'] ?? '')));
}
if ($action === 'moderate_comment') {
    nis_require_csrf('ceo');
    $in = nis_read_input();
    nis_op_moderate_comment($pdo, $ceo, (int)($in['comment_id'] ?? 0), nis_str($in['decision'] ?? ''), nis_str($in['reason'] ?? ''));
    nis_json_ok();
}
if ($action === 'comment_revisions') {
    $cid = (int)($_GET['comment_id'] ?? 0);
    $st = $pdo->prepare("SELECT * FROM edu_comment_revisions WHERE comment_id = ? ORDER BY edited_at DESC");
    $st->execute([$cid]);
    $revs = $st->fetchAll();
    foreach ($revs as &$rv) {
        if (function_exists('nis_decrypt_field')) {
            $rv['previous_body'] = nis_decrypt_field((string)$rv['previous_body'], 'comment');
            $rv['new_body'] = nis_decrypt_field((string)$rv['new_body'], 'comment');
        }
    }
    unset($rv);
    nis_json_ok(['revisions' => $revs]);
}
if ($action === 'deletion_request_resolve') {
    nis_require_csrf('ceo');
    $in = nis_read_input();
    $cid = (int)($in['comment_id'] ?? 0);
    $decision = ($in['decision'] ?? '') === 'approve' ? 'approve' : 'reject';
    $now = date('Y-m-d H:i:s');

    if ($decision === 'approve') {
        // Soft-delete so full audit archive remains permanently in DB
        $pdo->prepare("UPDATE edu_comments SET status = 'deleted', delete_requested = 0, moderated_by_role = 'ceo', moderated_reason = 'Approved student delete request', updated_at = ? WHERE id = ?")
            ->execute([$now, $cid]);
    } else {
        $pdo->prepare("UPDATE edu_comments SET delete_requested = 0, moderated_by_role = 'ceo', moderated_reason = 'Rejected delete request', updated_at = ? WHERE id = ?")
            ->execute([$now, $cid]);
    }
    nis_audit($pdo, 'ceo', 0, $ceo['full_name'], 'comment_delete_' . $decision, 'comment', $cid);
    nis_json_ok();
}

// ============================================================================
// 11) Bad-Word Dictionary & Profanity Strikes
// ============================================================================
if ($action === 'banned_words_list') {
    $words = $pdo->query("SELECT * FROM edu_banned_words ORDER BY id DESC")->fetchAll();
    $strikes = $pdo->query(
        "SELECT cs.*, s.full_name AS student_name, s.student_code, s.status AS student_status, s.strike_count, l.title AS lecture_title
         FROM edu_comment_strikes cs
         JOIN edu_students s ON s.id = cs.student_id
         LEFT JOIN edu_lectures l ON l.id = cs.lecture_id
         ORDER BY cs.created_at DESC LIMIT 120"
    )->fetchAll();
    nis_json_ok(['words' => $words, 'strikes' => $strikes]);
}
if ($action === 'banned_word_add') {
    nis_require_csrf('ceo');
    $word = trim(nis_str(nis_read_input()['word'] ?? ''));
    $norm = nis_profanity_normalize($word);
    if ($word === '' || $norm === '') nis_json_err('اكتب الكلمة المراد حظرها.');
    $pdo->prepare("INSERT IGNORE INTO edu_banned_words (word, normalized_word, created_at) VALUES (?, ?, ?)")
        ->execute([mb_substr($word, 0, 95, 'UTF-8'), mb_substr($norm, 0, 95, 'UTF-8'), date('Y-m-d H:i:s')]);
    nis_audit($pdo, 'ceo', 0, $ceo['full_name'], 'banned_word_add', 'profanity', 0, ['word' => $word]);
    nis_json_ok();
}
if ($action === 'banned_word_delete') {
    nis_require_csrf('ceo');
    $id = (int)(nis_read_input()['id'] ?? 0);
    $pdo->prepare("DELETE FROM edu_banned_words WHERE id = ?")->execute([$id]);
    nis_json_ok();
}
if ($action === 'student_unmute') {
    nis_require_csrf('ceo');
    $sid = (int)(nis_read_input()['student_id'] ?? 0);
    $pdo->prepare("UPDATE edu_students SET status = 'active', strike_count = 0 WHERE id = ?")->execute([$sid]);
    nis_audit($pdo, 'ceo', 0, $ceo['full_name'], 'student_unmute', 'student', $sid);
    nis_json_ok();
}

// ============================================================================
// 12) Multi-Device Security Monitor (How many devices logged into each account!)
// ============================================================================
if ($action === 'device_monitor') {
    $minDev = nis_int($_GET['min_devices'] ?? 1, 1, 1000);
    $st = $pdo->prepare(
        "SELECT s.id AS student_id, s.student_code, s.full_name, s.status, g.group_code,
                COUNT(d.id) AS device_count, SUM(d.login_count) AS total_logins, MAX(d.last_seen_at) AS last_activity
         FROM edu_student_devices d
         JOIN edu_students s ON s.id = d.student_id
         LEFT JOIN edu_groups g ON g.id = s.group_id
         GROUP BY s.id, s.student_code, s.full_name, s.status, g.group_code
         HAVING COUNT(d.id) >= ?
         ORDER BY device_count DESC, last_activity DESC
         LIMIT 150"
    );
    $st->execute([$minDev]);
    $accounts = $st->fetchAll();

    // Load individual devices for each listed student
    if ($accounts) {
        $sIds = array_map(fn($a) => (int)$a['student_id'], $accounts);
        $in = implode(',', array_fill(0, count($sIds), '?'));
        $stD = $pdo->prepare("SELECT * FROM edu_student_devices WHERE student_id IN ($in) ORDER BY last_seen_at DESC");
        $stD->execute($sIds);
        $devMap = [];
        foreach ($stD->fetchAll() as $d) {
            $devMap[(int)$d['student_id']][] = $d;
        }
        foreach ($accounts as &$a) {
            $a['devices'] = $devMap[(int)$a['student_id']] ?? [];
        }
        unset($a);
    }

    nis_json_ok(['accounts' => $accounts]);
}

if ($action === 'device_clear') {
    nis_require_csrf('ceo');
    $sid = (int)(nis_read_input()['student_id'] ?? 0);
    $pdo->prepare("DELETE FROM edu_student_devices WHERE student_id = ?")->execute([$sid]);
    nis_audit($pdo, 'ceo', 0, $ceo['full_name'], 'student_devices_clear', 'student', $sid);
    nis_json_ok();
}

if ($action === 'ip_ban_toggle') {
    nis_require_csrf('ceo');
    $in = nis_read_input();
    $ip = trim(nis_str($in['ip'] ?? ''));
    $ban = isset($in['ban']) ? (bool)$in['ban'] : true;
    $hwId = nis_sanitize_hw_id(nis_str($in['hw_id'] ?? ''));
    $reason = mb_substr(trim(nis_str($in['reason'] ?? 'Blocked by CEO Device Monitor')), 0, 240, 'UTF-8');
    $mins = (int)($in['duration_min'] ?? 1440);
    if (!filter_var($ip, FILTER_VALIDATE_IP)) {
        nis_json_err('عنوان IP غير صالح.');
    }
    if ($ban) {
        if ($ip === '127.0.0.1' || $ip === '::1') {
            nis_json_err('لا يمكن حظر عنوان localhost.');
        }
        nis_ban_ip($pdo, $ip, $reason, 'ceo', $ceo['full_name'], $mins > 0 ? $mins : null, $hwId);
        nis_log_security_event($pdo, 'ip_banned', 'ceo', 'warn', $ceo['full_name'], ['banned_ip' => $ip, 'reason' => $reason]);
        nis_audit($pdo, 'ceo', 0, $ceo['full_name'], 'ip_ban', 'security', 0, ['ip' => $ip, 'reason' => $reason]);
        nis_json_ok(['banned' => true, 'message' => "تم حظر $ip عبر جدار الحماية لجميع البوابات."]);
    } else {
        nis_unban_ip($pdo, $ip);
        nis_log_security_event($pdo, 'ip_unbanned', 'ceo', 'info', $ceo['full_name'], ['unbanned_ip' => $ip]);
        nis_audit($pdo, 'ceo', 0, $ceo['full_name'], 'ip_unban', 'security', 0, ['ip' => $ip]);
        nis_json_ok(['banned' => false, 'message' => "تم رفع الحظر عن $ip."]);
    }
}

// ============================================================================
// 13) Unified CEO Messaging Hub (Teachers + Leaders + Broadcasts)
// ============================================================================
if ($action === 'messages_contacts') {
    $teachers = $pdo->query(
        "SELECT t.id, t.full_name, t.username, 'teacher' AS role,
                (SELECT COUNT(*) FROM edu_messages m WHERE m.channel = 'ceo_teacher' AND m.sender_role = 'teacher' AND m.sender_id = t.id AND m.receiver_role = 'ceo' AND m.is_read = 0) AS unread
         FROM edu_teachers t ORDER BY unread DESC, t.id ASC"
    )->fetchAll();
    $leaders = $pdo->query(
        "SELECT l.id, l.full_name, l.username, 'leader' AS role,
                (SELECT COUNT(*) FROM edu_messages m WHERE m.channel = 'ceo_leader' AND m.sender_role = 'leader' AND m.sender_id = l.id AND m.receiver_role = 'ceo' AND m.is_read = 0) AS unread
         FROM edu_leaders l ORDER BY unread DESC, l.id ASC"
    )->fetchAll();
    $s = nis_get_settings($pdo, true);
    nis_json_ok([
        'teachers'   => $teachers,
        'leaders'    => $leaders,
        'chat_flags' => [
            'chat_teacher_student_enabled' => ($s['chat_teacher_student_enabled'] ?? '1') === '1',
            'chat_teacher_leader_enabled'  => ($s['chat_teacher_leader_enabled'] ?? '1') === '1',
            'chat_leader_student_enabled'  => ($s['chat_leader_student_enabled'] ?? '1') === '1',
            'chat_teacher_teacher_enabled' => ($s['chat_teacher_teacher_enabled'] ?? '1') === '1',
            'chat_leader_leader_enabled'   => ($s['chat_leader_leader_enabled'] ?? '1') === '1',
        ],
    ]);
}

if ($action === 'chat_channels_toggle') {
    nis_require_csrf('ceo');
    $in = nis_read_input();
    $allowed = [
        'chat_teacher_student_enabled', 'chat_teacher_leader_enabled', 'chat_leader_student_enabled',
        'chat_teacher_teacher_enabled', 'chat_leader_leader_enabled',
    ];
    $key = nis_str($in['channel_key'] ?? '');
    if (!in_array($key, $allowed, true)) nis_json_err('قناة غير صالحة.');
    $val = !empty($in['enabled']) ? '1' : '0';
    nis_set_setting($pdo, $key, $val);
    nis_audit($pdo, 'ceo', 0, $ceo['full_name'], 'chat_channel_toggle', 'system', 0, ['channel' => $key, 'enabled' => $val === '1']);
    nis_json_ok(['channel_key' => $key, 'enabled' => $val === '1']);
}

if ($action === 'messages_thread') {
    $role = ($_GET['role'] ?? '') === 'leader' ? 'leader' : 'teacher';
    $id = (int)($_GET['id'] ?? 0);
    $channel = $role === 'leader' ? 'ceo_leader' : 'ceo_teacher';
    $st = $pdo->prepare(
        "SELECT * FROM edu_messages
         WHERE channel = :ch AND ((sender_role = :r1 AND sender_id = :i1) OR (receiver_role = :r2 AND receiver_id = :i2))
         ORDER BY created_at ASC LIMIT 150"
    );
    $st->execute([':ch' => $channel, ':r1' => $role, ':i1' => $id, ':r2' => $role, ':i2' => $id]);
    $pdo->prepare("UPDATE edu_messages SET is_read = 1 WHERE channel = ? AND sender_role = ? AND sender_id = ? AND receiver_role = 'ceo'")
        ->execute([$channel, $role, $id]);
    $msgs = array_map('nis_decrypt_message_row', $st->fetchAll());
    nis_json_ok(['messages' => $msgs]);
}

if ($action === 'message_send') {
    nis_require_csrf('ceo');
    $in = nis_read_input();
    $role = ($in['role'] ?? '') === 'leader' ? 'leader' : 'teacher';
    $id = nis_int($in['id'] ?? 0, 0, 2147483647);
    $body = trim(nis_str($in['body'] ?? ''));
    if ($id <= 0 || $body === '') nis_json_err('يرجى كتابة الرسالة.');
    $tbl = $role === 'leader' ? 'edu_leaders' : 'edu_teachers';
    $stChk = $pdo->prepare("SELECT full_name FROM {$tbl} WHERE id = ? LIMIT 1");
    $stChk->execute([$id]);
    $recName = $stChk->fetchColumn();
    if ($recName === false) nis_json_err('المستلم غير موجود.', 404);
    $channel = $role === 'leader' ? 'ceo_leader' : 'ceo_teacher';

    $pdo->prepare(
        "INSERT INTO edu_messages (channel, sender_role, sender_id, sender_name, receiver_role, receiver_id, receiver_name, body, is_broadcast, is_read, created_at)
         VALUES (:ch, 'ceo', 0, :sn, :rr, :rid, :rn, :b, 0, 0, :t)"
    )->execute([
        ':ch' => $channel, ':sn' => $ceo['full_name'], ':rr' => $role,
        ':rid' => $id, ':rn' => (string)$recName, ':b' => nis_encrypt_field(mb_substr($body, 0, 2000, 'UTF-8'), 'message'), ':t' => date('Y-m-d H:i:s'),
    ]);
    nis_json_ok(['id' => (int)$pdo->lastInsertId()]);
}

if ($action === 'broadcast_send') {
    nis_require_csrf('ceo');
    $in = nis_read_input();
    $target = in_array(($in['target_role'] ?? ''), ['teacher', 'leader', 'student'], true) ? $in['target_role'] : 'student';
    $body = trim(nis_str($in['body'] ?? ''));
    if ($body === '') nis_json_err('اكتب نص الإعلان الجماعي أولاً.');

    $pdo->prepare(
        "INSERT INTO edu_messages (channel, sender_role, sender_id, sender_name, receiver_role, receiver_id, receiver_name, body, is_broadcast, is_read, created_at)
         VALUES (:ch, 'ceo', 0, :sn, :rr, 0, 'ALL', :b, 1, 0, :t)"
    )->execute([
        ':ch' => 'broadcast_' . $target, ':sn' => $ceo['full_name'], ':rr' => $target,
        ':b'  => nis_encrypt_field(mb_substr($body, 0, 2000, 'UTF-8'), 'message'), ':t' => date('Y-m-d H:i:s'),
    ]);
    nis_audit($pdo, 'ceo', 0, $ceo['full_name'], 'broadcast_send', $target, 0, ['preview' => mb_substr($body, 0, 80, 'UTF-8')]);
    nis_json_ok(['id' => (int)$pdo->lastInsertId()]);
}

// ============================================================================
// 14) Settings, Standalone Contact Info, Custom Hidden Portal Slugs & CEO Auth
// ============================================================================
if ($action === 'settings_get') {
    $s = nis_get_settings($pdo, true);
    unset(
        $s['ceo_password_hash'],
        $s['ceo_recovery_pin_hash'],
        $s['recovery_password_hash'],
        $s['recovery_username'],
        $s['slug_recovery'],
        $s['slug_keyring'],
        $s['keyring_username'],
        $s['keyring_passcode_hash'],
        $s['keyring_master_hash'],
        $s['vpn_block_recovery_portal'],
        $s['recovery_timeout_sec'],
        $s['recovery_allow_master_key'],
        $s['recovery_allow_ceo_pass'],
        $s['epoch_recovery'],
        $s['epoch_keyring']
    );
    nis_json_ok(['settings' => $s]);
}

if ($action === 'geo_diag') {
    $ip = nis_geo_visitor_ip();
    $geo = nis_geo_check_ip($ip);
    $s = nis_get_settings($pdo, true);
    nis_json_ok([
        'enabled'      => ($s['egypt_only_vpn_block'] ?? '1') === '1',
        'visitor_ip'   => $ip,
        'remote_addr'  => (string)($_SERVER['REMOTE_ADDR'] ?? ''),
        'egypt_cidr'   => nis_ip_in_egypt_ranges($ip),
        'geo'          => $geo,
        'student_would_be' => !empty($geo['allowed']) ? 'ALLOWED' : 'BLOCKED',
    ]);
}

if ($action === 'settings_save') {
    nis_require_csrf('ceo');
    $in = nis_read_input();

    $slugCeo     = nis_sanitize_slug(nis_str($in['slug_ceo'] ?? ''));
    $slugTeacher = nis_sanitize_slug(nis_str($in['slug_teacher'] ?? ''));
    $slugLeader  = nis_sanitize_slug(nis_str($in['slug_leader'] ?? ''));

    if ($slugCeo === '' || $slugTeacher === '' || $slugLeader === '') {
        nis_json_err('روابط البوابات السرية يجب أن تحتوي على 3 إلى 60 حرفاً/رقماً إنجليزياً (بدون مسافات أو أسماء محجوزة).');
    }
    if (count(array_unique([strtolower($slugCeo), strtolower($slugTeacher), strtolower($slugLeader)])) < 3) {
        nis_json_err('يجب أن يكون لكل بوابة (CEO / Teacher / Leader) رابط سري مختلف عن الآخر.');
    }
    $curSettings = nis_get_settings($pdo, true);
    foreach ([strtolower($slugCeo), strtolower($slugTeacher), strtolower($slugLeader)] as $candSlug) {
        if ($candSlug !== '' && (
            $candSlug === strtolower((string)($curSettings['slug_recovery'] ?? '')) ||
            $candSlug === strtolower((string)($curSettings['slug_keyring'] ?? ''))
        )) {
            nis_json_err('هذا الرابط محجوز ولا يمكن استخدامه.');
        }
    }

    $allowedThemes = [
        'bright-classroom', 'focus-mode', 'campus', 'play-learn', 'nordic-sky', 'royal-plum', 'desert-sand', 'rose-studio',
        'bright-dark', 'focus-dark', 'campus-dark', 'play-dark', 'midnight-indigo', 'emerald-carbon', 'amethyst-dark', 'arctic-slate',
    ];
    $rawTheme = trim(nis_str($in['default_theme'] ?? 'bright-classroom'));
    $safeTheme = in_array($rawTheme, $allowedThemes, true) ? $rawTheme : 'bright-classroom';
    $rawEmail = trim(nis_str($in['contact_email'] ?? ''));
    if ($rawEmail !== '' && !filter_var($rawEmail, FILTER_VALIDATE_EMAIL)) {
        nis_json_err('صيغة البريد الإلكتروني في صفحة التواصل غير صالحة.');
    }

    $rawCmode = nis_str($in['comment_mode'] ?? '');
    $safeCmode = in_array($rawCmode, ['instant', 'approval'], true) ? $rawCmode : 'instant';

    $fields = [
        'platform_name_ar'     => mb_substr(trim(nis_str($in['platform_name_ar'] ?? 'منصة نظم المعلومات')), 0, 120, 'UTF-8'),
        'platform_name_en'     => mb_substr(trim(nis_str($in['platform_name_en'] ?? 'NIS Learning Platform')), 0, 120, 'UTF-8'),
        'platform_tagline'     => mb_substr(trim(nis_str($in['platform_tagline'] ?? '')), 0, 240, 'UTF-8'),
        'contact_whatsapp'     => preg_replace('/[^0-9]/', '', nis_str($in['contact_whatsapp'] ?? '')),
        'contact_phone'        => mb_substr(trim(nis_str($in['contact_phone'] ?? '')), 0, 40, 'UTF-8'),
        'contact_email'        => mb_substr($rawEmail, 0, 120, 'UTF-8'),
        'contact_hours'        => mb_substr(trim(nis_str($in['contact_hours'] ?? '')), 0, 180, 'UTF-8'),
        'contact_note'         => mb_substr(trim(nis_str($in['contact_note'] ?? '')), 0, 400, 'UTF-8'),
        'comment_mode'         => $safeCmode,
        'max_strikes'          => (string)max(1, min(10, (int)($in['max_strikes'] ?? 3))),
        'default_theme'        => $safeTheme,
        'extension_guard_mode' => (($in['extension_guard_mode'] ?? 'strict') === 'strip') ? 'strip' : 'strict',
        'egypt_only_vpn_block' => !empty($in['egypt_only_vpn_block']) ? '1' : '0',
        'vpn_block_ceo_portal' => isset($in['vpn_block_ceo_portal']) ? (!empty($in['vpn_block_ceo_portal']) ? '1' : '0') : '1',
        'auto_ban_vpn_ips'     => !empty($in['auto_ban_vpn_ips']) ? '1' : '0',
        'maintenance_mode'     => !empty($in['maintenance_mode']) ? '1' : '0',
        'maintenance_message'  => mb_substr(trim(nis_str($in['maintenance_message'] ?? 'المنصة قيد التحديث والصيانة المؤقتة. سنعود للعمل قريباً.')), 0, 400, 'UTF-8'),
        'slug_ceo'             => $slugCeo,
        'slug_teacher'         => $slugTeacher,
        'slug_leader'          => $slugLeader,
    ];

    if (!empty($in['ceo_name'])) $fields['ceo_name'] = mb_substr(trim(nis_str($in['ceo_name'])), 0, 120, 'UTF-8');
    if (!empty($in['ceo_username'])) $fields['ceo_username'] = mb_substr(trim(nis_str($in['ceo_username'])), 0, 60, 'UTF-8');
    if (!empty($in['ceo_new_password'])) {
        $newCeoPass = substr(nis_str($in['ceo_new_password']), 0, 72);
        if (strlen($newCeoPass) < 6) {
            nis_json_err('كلمة مرور المشرف العام الجديدة يجب ألا تقل عن 6 أحرف.');
        }
        $fields['ceo_password_hash'] = password_hash($newCeoPass, PASSWORD_DEFAULT);
    }

    foreach ($fields as $k => $v) {
        nis_set_setting($pdo, $k, $v);
    }

    nis_audit($pdo, 'ceo', 0, $ceo['full_name'], 'settings_update', 'system', 0, ['slugs_updated' => true, 'comment_mode' => $fields['comment_mode']]);
    nis_json_ok([
        'message' => 'تم حفظ إعدادات المنصة والروابط السرية بنجاح.',
        'slugs'   => ['ceo' => $slugCeo, 'teacher' => $slugTeacher, 'leader' => $slugLeader],
    ]);
}

// ============================================================================
// 15) Global Audit Logs
// ============================================================================
if ($action === 'audit_logs') {
    $role = trim(nis_str($_GET['role'] ?? ''));
    $where = "actor_role NOT IN ('ceo_recovery','sovereign','keyring')";
    $params = [];
    if (in_array($role, ['ceo', 'teacher', 'leader', 'student'], true)) {
        $where .= ' AND actor_role = ?';
        $params[] = $role;
    }
    $st = $pdo->prepare("SELECT * FROM edu_audit_logs WHERE $where ORDER BY id DESC LIMIT 200");
    $st->execute($params);
    $logs = array_map('nis_decrypt_event_row', $st->fetchAll());
    nis_json_ok(['logs' => $logs]);
}

nis_json_err('إجراء غير معروف.', 404);
