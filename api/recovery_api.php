<?php
/**
 * ============================================================================
 * منصة نظم المعلومات — Sovereign Overwatch, Entity Mover & DB Seal API
 * Role scope: 'sovereign'. Has full visibility & movement across all portals
 * and Database Hard Seal control, while Overwatch's own PIN/password/slug
 * mutations remain strictly locked to the isolated Root Keyring endpoint.
 * ============================================================================
 */

define('NIS_SOVEREIGN_DB_BYPASS', true);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/geo_vpn_guard.php';
require_once dirname(__DIR__) . '/includes/arabic_matcher.php';

nis_start_session();
$pdo = nis_db();
nis_enforce_egypt_only($pdo, true, false, 'sovereign');

$action = nis_str($_GET['action'] ?? ($_POST['action'] ?? ''));
nis_register_sync_auto_bump(
    $pdo,
    $action,
    ['login', 'logout', 'me', 'sync_check', 'overwatch', 'forensics', 'firewall_list', 'recovery_info', 'integrity', 'export_report', 'mover_snapshot', 'db_table_browse']
);

if ($action === 'me') {
    $vault = nis_current_ceo_recovery($pdo);
    $csrf = nis_csrf_token('sovereign');
    $net = nis_resolve_network_identity();
    nis_session_readonly_release();
    nis_json_ok([
        'csrf'        => $csrf,
        'sync_rev'    => nis_sync_rev_get($pdo),
        'vault'       => $vault,
        'visitor_net' => $net,
    ]);
}

if ($action === 'sync_check') {
    $vault = nis_current_ceo_recovery($pdo);
    $evCnt = 0;
    $banCnt = 0;
    if ($vault) {
        $evCnt = (int)$pdo->query("SELECT COUNT(*) FROM edu_security_events")->fetchColumn();
        $stB = $pdo->prepare("SELECT COUNT(*) FROM edu_ip_bans WHERE expires_at IS NULL OR expires_at > ?");
        $stB->execute([date('Y-m-d H:i:s')]);
        $banCnt = (int)$stB->fetchColumn();
    }
    nis_session_readonly_release();
    nis_json_ok([
        'rev'           => nis_sync_rev_get($pdo),
        'authenticated' => $vault !== null,
        'events_count'  => $evCnt,
        'banned_count'  => $banCnt,
    ]);
}

if ($action === 'login') {
    nis_require_csrf('sovereign');
    $rlKey = 'recovery_login_' . nis_client_ip();
    $rl = nis_rate_limit_check($pdo, $rlKey, 5, 900);
    if (!empty($rl['blocked'])) {
        $mins = max(1, (int)ceil($rl['retry_after'] / 60));
        nis_json_err("تم قفل وحدة الإشراف مؤقتاً بعد 5 محاولات خاطئة. انتظر {$mins} دقيقة.", 429);
    }

    $in = nis_read_input();
    $user   = mb_substr(trim(nis_str($in['username'] ?? '')), 0, 80, 'UTF-8');
    $secret = substr(nis_str($in['secret'] ?? ($in['password'] ?? '')), 0, 120);
    $pin    = trim(substr(nis_str($in['pin'] ?? ''), 0, 32));
    $hwId   = nis_str($in['hw_id'] ?? '');

    global $CEO_RECOVERY_MASTER_KEY, $CEO_RECOVERY_DEFAULT_PIN;
    $settings = nis_get_settings($pdo, true);

    $expRecUser = !empty($settings['recovery_username']) ? (string)$settings['recovery_username'] : (string)($settings['ceo_username'] ?? 'ceo');
    $expCeoUser = (string)($settings['ceo_username'] ?? 'ceo');
    $recPassHash = (string)($settings['recovery_password_hash'] ?? '');
    $ceoPassHash = (string)($settings['ceo_password_hash'] ?? '');
    $expPinHash  = (string)($settings['ceo_recovery_pin_hash'] ?? '');
    $allowMaster = ($settings['recovery_allow_master_key'] ?? '1') === '1';
    $allowCeoPwd = ($settings['recovery_allow_ceo_pass'] ?? '1') === '1';

    $userMatch = ($user !== '') && (
        hash_equals(strtolower($expRecUser), strtolower($user)) ||
        (empty($settings['recovery_username']) && hash_equals(strtolower($expCeoUser), strtolower($user)))
    );

    $recPassMatch = ($recPassHash !== '') && password_verify($secret, $recPassHash);
    $masterMatch  = $allowMaster && !empty($CEO_RECOVERY_MASTER_KEY) && hash_equals((string)$CEO_RECOVERY_MASTER_KEY, $secret);
    $ceoPassMatch = ($recPassHash === '') && $allowCeoPwd && ($ceoPassHash !== '') && password_verify($secret, $ceoPassHash);
    $secretMatch  = $recPassMatch || $masterMatch || $ceoPassMatch;

    $pinMatch = ($expPinHash !== '')
        ? password_verify($pin, $expPinHash)
        : (!empty($CEO_RECOVERY_DEFAULT_PIN) && hash_equals((string)$CEO_RECOVERY_DEFAULT_PIN, $pin));

    if (!$userMatch || !$secretMatch || !$pinMatch) {
        nis_rate_limit_hit($pdo, $rlKey, 900);
        nis_log_security_event($pdo, 'recovery_login_failed', 'sovereign', 'critical', $user ?: 'Unknown', [
            'user_ok'   => $userMatch,
            'secret_ok' => $secretMatch,
            'pin_ok'    => $pinMatch,
        ], $hwId);
        nis_audit($pdo, 'sovereign', 0, $user ?: 'Unknown', 'recovery_login_failed', 'security', 0);
        nis_json_err('فشلت المصادقة الثلاثية لوحدة الإشراف الأعلى (تأكد من الاسم، كلمة السر أو المفتاح، ورمز الـ PIN).', 401);
    }

    nis_rate_limit_clear($pdo, $rlKey);
    $newCsrf = nis_rotate_session('sovereign');
    $_SESSION['nis_ceo_recovery'] = [
        'authenticated' => true,
        'login_at'      => date('Y-m-d H:i:s'),
        'last_active'   => time(),
        'via_master'    => $masterMatch,
        'epoch'         => (string)($settings['epoch_recovery'] ?? '1'),
    ];
    nis_log_security_event($pdo, 'recovery_login_success', 'sovereign', 'warn', $expRecUser, [
        'auth_mode' => $recPassMatch ? 'dedicated_password' : ($masterMatch ? 'master_key' : 'ceo_password'),
    ], $hwId);
    nis_audit($pdo, 'sovereign', 0, $expRecUser, 'recovery_login_success', 'security', 0, ['via_master' => $masterMatch]);

    nis_json_ok([
        'csrf'  => $newCsrf,
        'vault' => nis_current_ceo_recovery($pdo),
    ]);
}

if ($action === 'logout') {
    nis_require_csrf('sovereign');
    nis_log_security_event($pdo, 'recovery_logout', 'sovereign', 'info', 'Sovereign Operator', []);
    unset($_SESSION['nis_ceo_recovery']);
    nis_json_ok(['csrf' => nis_invalidate_csrf('sovereign')]);
}

$vault = nis_require_ceo_recovery($pdo);

// ============================================================================
// 1) Omniscient Live Overwatch, Crypto Telemetry, Charts & Portal Jump Rosters
// ============================================================================
if ($action === 'overwatch') {
    nis_session_readonly_release();
    $s = nis_get_settings($pdo, true);
    global $CEO_RECOVERY_SLUG;
    $recSlug = !empty($s['slug_recovery']) ? (string)$s['slug_recovery'] : (string)($CEO_RECOVERY_SLUG ?? 'ceo-recovery-nis-9921');

    $stBans = $pdo->prepare("SELECT COUNT(*) FROM edu_ip_bans WHERE expires_at IS NULL OR expires_at > ?");
    $stBans->execute([date('Y-m-d H:i:s')]);

    $kpis = [
        'students_total'  => (int)$pdo->query("SELECT COUNT(*) FROM edu_students")->fetchColumn(),
        'students_active' => (int)$pdo->query("SELECT COUNT(*) FROM edu_students WHERE status = 'active'")->fetchColumn(),
        'students_muted'  => (int)$pdo->query("SELECT COUNT(*) FROM edu_students WHERE status = 'muted'")->fetchColumn(),
        'students_banned' => (int)$pdo->query("SELECT COUNT(*) FROM edu_students WHERE status = 'banned'")->fetchColumn(),
        'groups_total'    => (int)$pdo->query("SELECT COUNT(*) FROM edu_groups")->fetchColumn(),
        'teachers_total'  => (int)$pdo->query("SELECT COUNT(*) FROM edu_teachers")->fetchColumn(),
        'leaders_total'   => (int)$pdo->query("SELECT COUNT(*) FROM edu_leaders")->fetchColumn(),
        'subjects_open'   => (int)$pdo->query("SELECT COUNT(*) FROM edu_subjects WHERE is_published = 1")->fetchColumn(),
        'subjects_draft'  => (int)$pdo->query("SELECT COUNT(*) FROM edu_subjects WHERE is_published = 0")->fetchColumn(),
        'lectures_total'  => (int)$pdo->query("SELECT COUNT(*) FROM edu_lectures")->fetchColumn(),
        'quizzes_total'   => (int)$pdo->query("SELECT COUNT(*) FROM edu_quizzes")->fetchColumn(),
        'attempts_total'  => (int)$pdo->query("SELECT COUNT(*) FROM edu_quiz_attempts")->fetchColumn(),
        'messages_total'  => (int)$pdo->query("SELECT COUNT(*) FROM edu_messages")->fetchColumn(),
        'comments_total'  => (int)$pdo->query("SELECT COUNT(*) FROM edu_comments WHERE status != 'deleted'")->fetchColumn(),
        'ceo_visits'      => (int)$pdo->query("SELECT COUNT(*) FROM edu_security_events WHERE event_type = 'ceo_portal_visit'")->fetchColumn(),
        'failed_auths'    => (int)$pdo->query("SELECT COUNT(*) FROM edu_security_events WHERE event_type IN ('ceo_login_failed','recovery_login_failed','keyring_login_failed')")->fetchColumn(),
        'waf_blocks'      => (int)$pdo->query("SELECT COUNT(*) FROM edu_security_events WHERE event_type IN ('waf_attack_blocked','waf_scanner_blocked')")->fetchColumn(),
        'vpn_blocks'      => (int)$pdo->query("SELECT COUNT(*) FROM edu_security_events WHERE event_type IN ('vpn_or_foreign_blocked','ip_ban_blocked')")->fetchColumn(),
        'ext_alerts'      => (int)$pdo->query("SELECT COUNT(*) FROM edu_security_events WHERE event_type = 'extension_blocked'")->fetchColumn(),
        'active_bans'     => (int)$stBans->fetchColumn(),
        'sec_events'      => (int)$pdo->query("SELECT COUNT(*) FROM edu_security_events")->fetchColumn(),
    ];

    $grpRows = $pdo->query(
        "SELECT g.group_code, g.group_name, COUNT(s.id) AS cnt
         FROM edu_groups g LEFT JOIN edu_students s ON s.group_id = g.id
         GROUP BY g.id, g.group_code, g.group_name ORDER BY cnt DESC, g.id ASC LIMIT 8"
    )->fetchAll();
    $groupsBreakdown = array_map(fn($g) => ['label' => (string)$g['group_code'], 'title' => (string)$g['group_name'], 'value' => (int)$g['cnt']], $grpRows);

    $portalActivity = [
        ['label' => 'Students', 'value' => $kpis['students_active']],
        ['label' => 'Teachers', 'value' => $kpis['teachers_total']],
        ['label' => 'Leaders',  'value' => $kpis['leaders_total']],
        ['label' => 'Lectures', 'value' => $kpis['lectures_total']],
        ['label' => 'Attempts', 'value' => $kpis['attempts_total']],
        ['label' => 'Messages', 'value' => $kpis['messages_total']],
    ];
    $secBreakdown = [
        ['label' => 'WAF Attacks',   'value' => $kpis['waf_blocks']],
        ['label' => 'VPN / IP Bans', 'value' => $kpis['vpn_blocks']],
        ['label' => 'Ext Alerts',    'value' => $kpis['ext_alerts']],
        ['label' => 'Auth Fails',    'value' => $kpis['failed_auths']],
    ];

    $teachers = $pdo->query("SELECT id, username, full_name, is_active FROM edu_teachers ORDER BY id ASC LIMIT 80")->fetchAll();
    $leaders  = $pdo->query("SELECT id, username, full_name, is_active FROM edu_leaders ORDER BY id ASC LIMIT 80")->fetchAll();
    $students = $pdo->query(
        "SELECT s.id, s.student_code, s.full_name, s.status, COALESCE(g.group_code,'NG') AS group_code
         FROM edu_students s LEFT JOIN edu_groups g ON g.id = s.group_id
         WHERE s.status != 'banned'
         ORDER BY s.id ASC LIMIT 60"
    )->fetchAll();

    nis_json_ok([
        'kpis'         => $kpis,
        'db_seal'      => nis_db_seal_read(),
        'visitor_net'  => nis_resolve_network_identity(),
        'slugs'        => [
            'ceo'       => $s['slug_ceo'] ?? '',
            'teacher'   => $s['slug_teacher'] ?? '',
            'leader'    => $s['slug_leader'] ?? '',
            'sovereign' => $recSlug,
        ],
        'portal_tokens' => [
            'ceo'       => nis_encrypt_portal_token((string)($s['slug_ceo'] ?? '')),
            'teacher'   => nis_encrypt_portal_token((string)($s['slug_teacher'] ?? '')),
            'leader'    => nis_encrypt_portal_token((string)($s['slug_leader'] ?? '')),
            'sovereign' => nis_encrypt_portal_token($recSlug),
        ],
        'crypto'        => [
            'db_cipher'   => 'AES-256-GCM',
            'wire_cipher' => 'HMAC-SHA256-CTR-v1',
            'waf_active'  => true,
        ],
        'charts'        => [
            'groups_breakdown'   => $groupsBreakdown,
            'portal_activity'    => $portalActivity,
            'security_breakdown' => $secBreakdown,
        ],
        'jump_rosters'  => [
            'teachers' => $teachers,
            'leaders'  => $leaders,
            'students' => $students,
        ],
    ]);
}

// ============================================================================
// 1B) Instant 1-Click Portal Jump (Session Minting for CEO / Teacher / Leader / Student)
// ============================================================================
if ($action === 'impersonate_portal') {
    nis_require_csrf('sovereign');
    $in = nis_read_input();
    $target = nis_str($in['target_portal'] ?? '');
    $targetId = (int)($in['target_id'] ?? 0);
    $studentCode = trim(nis_str($in['student_code'] ?? ''));
    $s = nis_get_settings($pdo, true);

    if ($target === 'ceo') {
        nis_rotate_session('ceo');
        $_SESSION['nis_ceo'] = [
            'authenticated' => true,
            'login_at'      => date('Y-m-d H:i:s'),
            'epoch'         => (string)($s['epoch_ceo'] ?? '1'),
        ];
        nis_audit($pdo, 'sovereign', 0, $vault['full_name'], 'impersonate_ceo', 'portal', 0);
        nis_json_ok([
            'redirect_url' => 'gate.php?portal=' . rawurlencode((string)($s['slug_ceo'] ?? '')),
            'label'        => 'CEO Command Center',
        ]);
    }

    if ($target === 'teacher') {
        $st = $pdo->prepare("SELECT id, full_name FROM edu_teachers WHERE id = ? AND is_active = 1 LIMIT 1");
        $st->execute([$targetId]);
        $row = $st->fetch();
        if (!$row) nis_json_err('حساب المدرس غير موجود أو معطل.', 404);
        nis_rotate_session('teacher');
        $_SESSION['nis_teacher'] = [
            'id'    => (int)$row['id'],
            'epoch' => (string)($s['epoch_staff'] ?? '1'),
        ];
        nis_audit($pdo, 'sovereign', 0, $vault['full_name'], 'impersonate_teacher', 'teacher', (int)$row['id'], ['name' => $row['full_name']]);
        nis_json_ok([
            'redirect_url' => 'gate.php?portal=' . rawurlencode((string)($s['slug_teacher'] ?? '')),
            'label'        => 'Teacher: ' . $row['full_name'],
        ]);
    }

    if ($target === 'leader') {
        $st = $pdo->prepare("SELECT id, full_name FROM edu_leaders WHERE id = ? AND is_active = 1 LIMIT 1");
        $st->execute([$targetId]);
        $row = $st->fetch();
        if (!$row) nis_json_err('حساب القائد غير موجود أو معطل.', 404);
        nis_rotate_session('leader');
        $_SESSION['nis_leader'] = [
            'id'    => (int)$row['id'],
            'epoch' => (string)($s['epoch_staff'] ?? '1'),
        ];
        nis_audit($pdo, 'sovereign', 0, $vault['full_name'], 'impersonate_leader', 'leader', (int)$row['id'], ['name' => $row['full_name']]);
        nis_json_ok([
            'redirect_url' => 'gate.php?portal=' . rawurlencode((string)($s['slug_leader'] ?? '')),
            'label'        => 'Leader: ' . $row['full_name'],
        ]);
    }

    if ($target === 'student') {
        if ($targetId > 0) {
            $st = $pdo->prepare("SELECT id, full_name, student_code FROM edu_students WHERE id = ? AND status != 'banned' LIMIT 1");
            $st->execute([$targetId]);
        } else {
            $st = $pdo->prepare("SELECT id, full_name, student_code FROM edu_students WHERE student_code = ? AND status != 'banned' LIMIT 1");
            $st->execute([nis_normalize_digits($studentCode)]);
        }
        $row = $st->fetch();
        if (!$row) nis_json_err('حساب الطالب غير موجود أو محظور.', 404);
        nis_rotate_session('student');
        $_SESSION['nis_student'] = [
            'id'    => (int)$row['id'],
            'epoch' => (string)($s['epoch_student'] ?? '1'),
        ];
        nis_audit($pdo, 'sovereign', 0, $vault['full_name'], 'impersonate_student', 'student', (int)$row['id'], ['code' => $row['student_code']]);
        nis_json_ok([
            'redirect_url' => 'index.php',
            'label'        => 'Student: ' . $row['full_name'],
        ]);
    }

    nis_json_err('بوابة غير صالحة للفتح المباشر.', 400);
}

// ============================================================================
// 2) All-Portal Intrusion Forensics Radar + Complete Unfiltered Audit Trail
// ============================================================================
if ($action === 'forensics') {
    $filter = nis_str($_GET['filter'] ?? 'all');
    nis_session_readonly_release();

    $where = '1=1';
    if ($filter === 'ceo') {
        $where = "portal = 'ceo' OR event_type IN ('ceo_portal_visit','ceo_login_success','ceo_login_failed','ceo_logout')";
    } elseif ($filter === 'logins') {
        $where = "event_type LIKE '%login%' OR event_type LIKE '%logout%'";
    } elseif ($filter === 'failed') {
        $where = "event_type IN ('ceo_login_failed','recovery_login_failed','keyring_login_failed')";
    } elseif ($filter === 'vpn') {
        $where = "event_type IN ('vpn_or_foreign_blocked','ip_ban_blocked')";
    } elseif ($filter === 'waf') {
        $where = "event_type IN ('waf_attack_blocked','waf_scanner_blocked')";
    } elseif ($filter === 'ext') {
        $where = "event_type = 'extension_blocked'";
    } elseif ($filter === 'probes') {
        $where = "event_type = 'unknown_portal_probe'";
    }

    $stActiveBans = $pdo->prepare("SELECT COUNT(*) FROM edu_ip_bans WHERE expires_at IS NULL OR expires_at > ?");
    $stActiveBans->execute([date('Y-m-d H:i:s')]);
    $kpis = [
        'ceo_visits'      => (int)$pdo->query("SELECT COUNT(*) FROM edu_security_events WHERE event_type = 'ceo_portal_visit'")->fetchColumn(),
        'ceo_logins_ok'   => (int)$pdo->query("SELECT COUNT(*) FROM edu_security_events WHERE event_type = 'ceo_login_success'")->fetchColumn(),
        'ceo_logins_fail' => (int)$pdo->query("SELECT COUNT(*) FROM edu_security_events WHERE event_type IN ('ceo_login_failed','recovery_login_failed','keyring_login_failed')")->fetchColumn(),
        'vpn_blocks'      => (int)$pdo->query("SELECT COUNT(*) FROM edu_security_events WHERE event_type IN ('vpn_or_foreign_blocked','ip_ban_blocked')")->fetchColumn(),
        'waf_blocks'      => (int)$pdo->query("SELECT COUNT(*) FROM edu_security_events WHERE event_type IN ('waf_attack_blocked','waf_scanner_blocked')")->fetchColumn(),
        'active_bans'     => (int)$stActiveBans->fetchColumn(),
        'ext_alerts'      => (int)$pdo->query("SELECT COUNT(*) FROM edu_security_events WHERE event_type = 'extension_blocked'")->fetchColumn(),
    ];

    $events = array_map('nis_decrypt_event_row', $pdo->query("SELECT * FROM edu_security_events WHERE $where ORDER BY id DESC LIMIT 200")->fetchAll());
    $audits = array_map('nis_decrypt_event_row', $pdo->query("SELECT * FROM edu_audit_logs ORDER BY id DESC LIMIT 120")->fetchAll());
    $settings = nis_get_settings($pdo);
    nis_json_ok([
        'kpis'        => $kpis,
        'events'      => $events,
        'audit_logs'  => $audits,
        'visitor_net' => nis_resolve_network_identity(),
        'ceo_slug'    => $settings['slug_ceo'] ?? '',
    ]);
}

// ============================================================================
// 3) Universal People, Curriculum & Communications Mover
// ============================================================================
if ($action === 'mover_snapshot') {
    nis_session_readonly_release();
    $q = trim(nis_str($_GET['q'] ?? ''));
    $gid = nis_int($_GET['group_id'] ?? 0, 0);
    $statusF = nis_str($_GET['status'] ?? '');

    $groups = $pdo->query(
        "SELECT g.*, (SELECT COUNT(*) FROM edu_students s WHERE s.group_id = g.id) AS student_count
         FROM edu_groups g ORDER BY g.is_default DESC, g.id ASC"
    )->fetchAll();

    $where = ['1=1'];
    $params = [];
    if ($q !== '') {
        $like = '%' . nis_like_escape($q) . '%';
        $normLike = '%' . nis_like_escape(nis_normalize_ar($q)) . '%';
        $where[] = '(s.student_code LIKE ? OR s.full_name LIKE ? OR s.normalized_name LIKE ?)';
        $params[] = $like; $params[] = $like; $params[] = $normLike;
    }
    if ($gid > 0) {
        $where[] = 's.group_id = ?';
        $params[] = $gid;
    }
    if (in_array($statusF, ['active', 'muted', 'banned'], true)) {
        $where[] = 's.status = ?';
        $params[] = $statusF;
    }
    $wSql = implode(' AND ', $where);
    $stStu = $pdo->prepare(
        "SELECT s.id, s.student_code, s.full_name, s.group_id, s.status, s.strike_count,
                COALESCE(g.group_code,'NG') AS group_code,
                (SELECT COUNT(*) FROM edu_student_devices d WHERE d.student_id = s.id) AS device_count
         FROM edu_students s LEFT JOIN edu_groups g ON g.id = s.group_id
         WHERE $wSql ORDER BY s.id ASC LIMIT 150"
    );
    $stStu->execute($params);
    $students = $stStu->fetchAll();

    $teachers = $pdo->query("SELECT id, username, full_name, specialty, all_subjects, is_active FROM edu_teachers ORDER BY id ASC")->fetchAll();
    $leaders  = $pdo->query("SELECT id, username, full_name, student_code, all_subjects, is_active FROM edu_leaders ORDER BY id ASC")->fetchAll();
    foreach ($leaders as &$ld) {
        $stLg = $pdo->prepare("SELECT group_id FROM edu_leader_groups WHERE leader_id = ?");
        $stLg->execute([(int)$ld['id']]);
        $ld['group_ids'] = array_map('intval', $stLg->fetchAll(PDO::FETCH_COLUMN));
    }
    unset($ld);

    $subjects = $pdo->query(
        "SELECT id, title, code_tag, is_published, free_navigation, sort_order FROM edu_subjects ORDER BY sort_order ASC, id ASC"
    )->fetchAll();
    $sections = $pdo->query(
        "SELECT sec.id, sec.subject_id, sec.title, sec.is_published, sec.sort_order, sub.title AS subject_title
         FROM edu_sections sec JOIN edu_subjects sub ON sub.id = sec.subject_id
         ORDER BY sub.sort_order ASC, sec.sort_order ASC, sec.id ASC"
    )->fetchAll();
    $lectures = $pdo->query(
        "SELECT l.id, l.section_id, l.title, l.is_published, l.free_access, l.duration_label, l.sort_order,
                sec.title AS section_title, sec.subject_id, sub.title AS subject_title
         FROM edu_lectures l
         JOIN edu_sections sec ON sec.id = l.section_id
         JOIN edu_subjects sub ON sub.id = sec.subject_id
         ORDER BY sub.sort_order ASC, sec.sort_order ASC, l.sort_order ASC, l.id ASC LIMIT 300"
    )->fetchAll();
    $quizzes = $pdo->query(
        "SELECT q.id, q.subject_id, q.lecture_id, q.title, q.is_published, q.pass_percent, sub.title AS subject_title
         FROM edu_quizzes q JOIN edu_subjects sub ON sub.id = q.subject_id
         ORDER BY q.id DESC LIMIT 120"
    )->fetchAll();

    $messages = array_map('nis_decrypt_message_row', $pdo->query("SELECT * FROM edu_messages ORDER BY id DESC LIMIT 80")->fetchAll());
    $comments = array_map('nis_decrypt_comment_row', $pdo->query(
        "SELECT c.*, s.full_name AS student_name, s.student_code, l.title AS lecture_title
         FROM edu_comments c
         LEFT JOIN edu_students s ON s.id = c.student_id
         LEFT JOIN edu_lectures l ON l.id = c.lecture_id
         ORDER BY c.id DESC LIMIT 80"
    )->fetchAll());

    nis_json_ok([
        'groups'         => $groups,
        'students'       => $students,
        'students_total' => (int)$pdo->query("SELECT COUNT(*) FROM edu_students")->fetchColumn(),
        'teachers'       => $teachers,
        'leaders'        => $leaders,
        'subjects'       => $subjects,
        'sections'       => $sections,
        'lectures'       => $lectures,
        'quizzes'        => $quizzes,
        'messages'       => $messages,
        'comments'       => $comments,
    ]);
}

if ($action === 'mover_student_op') {
    nis_require_csrf('sovereign');
    $in = nis_read_input();
    $op = nis_str($in['op'] ?? '');
    $ids = array_values(array_unique(array_filter(array_map('intval', is_array($in['student_ids'] ?? null) ? $in['student_ids'] : [(int)($in['student_id'] ?? 0)]))));

    if ($op === 'move_group') {
        $gid = (int)($in['group_id'] ?? 0);
        if (!$ids || $gid <= 0) nis_json_err('اختر طالباً واحداً على الأقل ومجموعة مستهدفة.');
        $chkG = $pdo->prepare("SELECT group_code FROM edu_groups WHERE id = ? LIMIT 1");
        $chkG->execute([$gid]);
        $gCode = $chkG->fetchColumn();
        if (!$gCode) nis_json_err('المجموعة غير موجودة.', 404);
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $st = $pdo->prepare("UPDATE edu_students SET group_id = ? WHERE id IN ($ph)");
        $st->execute(array_merge([$gid], $ids));
        nis_audit($pdo, 'sovereign', 0, $vault['full_name'], 'mover_student_group', 'student', $ids[0], ['count' => count($ids), 'group' => $gCode]);
        nis_json_ok(['message' => 'تم نقل ' . count($ids) . " طالب إلى مجموعة $gCode بنجاح."]);
    }

    if ($op === 'set_status') {
        $status = nis_str($in['status'] ?? 'active');
        if (!$ids || !in_array($status, ['active', 'muted', 'banned'], true)) nis_json_err('بيانات حالة غير صالحة.');
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $st = $pdo->prepare("UPDATE edu_students SET status = ? WHERE id IN ($ph)");
        $st->execute(array_merge([$status], $ids));
        nis_audit($pdo, 'sovereign', 0, $vault['full_name'], 'mover_student_status', 'student', $ids[0], ['status' => $status, 'count' => count($ids)]);
        nis_json_ok(['message' => 'تم تحديث حالة الطالب بنجاح إلى ' . strtoupper($status) . '.']);
    }

    if ($op === 'clear_devices') {
        if (!$ids) nis_json_err('اختر طالباً.');
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $pdo->prepare("DELETE FROM edu_student_devices WHERE student_id IN ($ph)")->execute($ids);
        nis_audit($pdo, 'sovereign', 0, $vault['full_name'], 'mover_clear_devices', 'student', $ids[0]);
        nis_json_ok(['message' => 'تم تصفير سجل أجهزة الطالب بنجاح.']);
    }

    if ($op === 'unlock_exams') {
        if (!$ids) nis_json_err('اختر طالباً.');
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $st = $pdo->prepare("UPDATE edu_quiz_attempts SET retake_unlocked = 1 WHERE student_id IN ($ph)");
        $st->execute($ids);
        nis_audit($pdo, 'sovereign', 0, $vault['full_name'], 'mover_unlock_exams', 'student', $ids[0]);
        nis_json_ok(['message' => 'تم فتح إعادة الاختبارات للطالب المحدد بنجاح.']);
    }

    nis_json_err('عملية غير معروفة على الطالب.', 400);
}

if ($action === 'mover_staff_op') {
    nis_require_csrf('sovereign');
    $in = nis_read_input();
    $op = nis_str($in['op'] ?? '');
    $role = ($in['staff_role'] ?? '') === 'leader' ? 'leader' : 'teacher';
    $tbl = $role === 'leader' ? 'edu_leaders' : 'edu_teachers';
    $id = (int)($in['id'] ?? 0);

    if ($op === 'create_group') {
        $code = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', nis_str($in['group_code'] ?? '')));
        $name = trim(nis_str($in['group_name'] ?? ''));
        if ($code === '' || $name === '') nis_json_err('أدخل كود المجموعة واسمها.');
        $pdo->prepare("INSERT INTO edu_groups (group_code, group_name, is_default, is_active, created_at) VALUES (?, ?, 0, 1, ?)")
            ->execute([$code, $name, date('Y-m-d H:i:s')]);
        nis_audit($pdo, 'sovereign', 0, $vault['full_name'], 'mover_create_group', 'group', (int)$pdo->lastInsertId(), ['code' => $code]);
        nis_json_ok(['message' => "تم إنشاء المجموعة $code بنجاح."]);
    }

    if ($id <= 0) nis_json_err('معرف الحساب غير صالح.');

    if ($op === 'toggle_active') {
        $act = !empty($in['is_active']) ? 1 : 0;
        $pdo->prepare("UPDATE `$tbl` SET is_active = ? WHERE id = ?")->execute([$act, $id]);
        nis_audit($pdo, 'sovereign', 0, $vault['full_name'], 'mover_staff_active', $role, $id, ['active' => $act]);
        nis_json_ok(['message' => $act ? 'تم تفعيل الحساب.' : 'تم إيقاف الحساب مؤقتاً.']);
    }

    if ($op === 'toggle_all_subjects') {
        $all = !empty($in['all_subjects']) ? 1 : 0;
        $pdo->prepare("UPDATE `$tbl` SET all_subjects = ? WHERE id = ?")->execute([$all, $id]);
        nis_audit($pdo, 'sovereign', 0, $vault['full_name'], 'mover_staff_all_sub', $role, $id, ['all' => $all]);
        nis_json_ok(['message' => $all ? 'تم منح صلاحية كل المواد.' : 'تم إلغاء صلاحية كل المواد.']);
    }

    if ($op === 'reset_password') {
        $pw = substr(nis_str($in['password'] ?? ''), 0, 72);
        if (strlen($pw) < 6) nis_json_err('كلمة المرور يجب ألا تقل عن 6 أحرف.');
        $pdo->prepare("UPDATE `$tbl` SET password_hash = ? WHERE id = ?")->execute([password_hash($pw, PASSWORD_DEFAULT), $id]);
        nis_audit($pdo, 'sovereign', 0, $vault['full_name'], 'mover_staff_pw', $role, $id);
        nis_json_ok(['message' => 'تم تعيين كلمة المرور الجديدة بنجاح.']);
    }

    if ($op === 'assign_leader_groups' && $role === 'leader') {
        $gIds = array_values(array_unique(array_filter(array_map('intval', is_array($in['group_ids'] ?? null) ? $in['group_ids'] : []))));
        $pdo->prepare("DELETE FROM edu_leader_groups WHERE leader_id = ?")->execute([$id]);
        $ins = $pdo->prepare("INSERT IGNORE INTO edu_leader_groups (leader_id, group_id) VALUES (?, ?)");
        foreach ($gIds as $gId) $ins->execute([$id, $gId]);
        nis_audit($pdo, 'sovereign', 0, $vault['full_name'], 'mover_leader_groups', 'leader', $id, ['groups' => $gIds]);
        nis_json_ok(['message' => 'تم تحديث مجموعات القائد بنجاح.']);
    }

    nis_json_err('عملية غير معروفة على حساب الموظف.', 400);
}

if ($action === 'mover_curriculum_op') {
    nis_require_csrf('sovereign');
    $in = nis_read_input();
    $op = nis_str($in['op'] ?? '');
    $id = (int)($in['id'] ?? 0);
    if ($id <= 0) nis_json_err('معرف العنصر غير صالح.');

    if ($op === 'toggle_subject_pub') {
        $pub = !empty($in['is_published']) ? 1 : 0;
        $pdo->prepare("UPDATE edu_subjects SET is_published = ?, updated_at = ? WHERE id = ?")->execute([$pub, date('Y-m-d H:i:s'), $id]);
        nis_audit($pdo, 'sovereign', 0, $vault['full_name'], 'mover_subject_pub', 'subject', $id, ['published' => $pub]);
        nis_json_ok(['message' => $pub ? 'تم نشر المادة للطلاب.' : 'تم تحويل المادة لمسودة.']);
    }
    if ($op === 'move_section') {
        $targetSub = (int)($in['target_subject_id'] ?? 0);
        if ($targetSub <= 0) nis_json_err('اختر المادة المستهدفة.');
        $chk = $pdo->prepare("SELECT 1 FROM edu_subjects WHERE id = ? LIMIT 1");
        $chk->execute([$targetSub]);
        if (!$chk->fetchColumn()) nis_json_err('المادة المستهدفة غير موجودة.', 404);
        $pdo->prepare("UPDATE edu_sections SET subject_id = ? WHERE id = ?")->execute([$targetSub, $id]);
        nis_audit($pdo, 'sovereign', 0, $vault['full_name'], 'mover_section_subject', 'section', $id, ['target_subject_id' => $targetSub]);
        nis_json_ok(['message' => 'تم نقل السكشن للمادة المختارة بنجاح.']);
    }
    if ($op === 'toggle_section_pub') {
        $pub = !empty($in['is_published']) ? 1 : 0;
        $pdo->prepare("UPDATE edu_sections SET is_published = ? WHERE id = ?")->execute([$pub, $id]);
        nis_json_ok(['message' => $pub ? 'تم فتح السكشن.' : 'تم إخفاء السكشن.']);
    }
    if ($op === 'move_lecture') {
        $targetSec = (int)($in['target_section_id'] ?? 0);
        if ($targetSec <= 0) nis_json_err('اختر السكشن المستهدف.');
        $chk = $pdo->prepare("SELECT 1 FROM edu_sections WHERE id = ? LIMIT 1");
        $chk->execute([$targetSec]);
        if (!$chk->fetchColumn()) nis_json_err('السكشن المستهدف غير موجود.', 404);
        $pdo->prepare("UPDATE edu_lectures SET section_id = ? WHERE id = ?")->execute([$targetSec, $id]);
        nis_audit($pdo, 'sovereign', 0, $vault['full_name'], 'mover_lecture_section', 'lecture', $id, ['target_section_id' => $targetSec]);
        nis_json_ok(['message' => 'تم نقل المحاضرة للسكشن المختار بنجاح.']);
    }
    if ($op === 'toggle_lecture_pub') {
        $pub = !empty($in['is_published']) ? 1 : 0;
        $pdo->prepare("UPDATE edu_lectures SET is_published = ? WHERE id = ?")->execute([$pub, $id]);
        nis_json_ok(['message' => $pub ? 'تم نشر المحاضرة.' : 'تم إخفاء المحاضرة.']);
    }
    if ($op === 'toggle_lecture_free') {
        $fa = !empty($in['free_access']) ? 1 : 0;
        $pdo->prepare("UPDATE edu_lectures SET free_access = ? WHERE id = ?")->execute([$fa, $id]);
        nis_json_ok(['message' => $fa ? 'تم فتح المحاضرة بدون تسلسل إجباري.' : 'تم تطبيق الفتح المتسلسل على المحاضرة.']);
    }
    if ($op === 'toggle_quiz_pub') {
        $pub = !empty($in['is_published']) ? 1 : 0;
        $pdo->prepare("UPDATE edu_quizzes SET is_published = ? WHERE id = ?")->execute([$pub, $id]);
        nis_json_ok(['message' => $pub ? 'تم نشر الكويز.' : 'تم إخفاء الكويز.']);
    }

    nis_json_err('عملية غير معروفة على المنهج.', 400);
}

if ($action === 'mover_comm_delete') {
    nis_require_csrf('sovereign');
    $in = nis_read_input();
    $kind = nis_str($in['kind'] ?? '');
    $id = (int)($in['id'] ?? 0);
    if ($id <= 0) nis_json_err('معرف غير صالح.');
    if ($kind === 'message') {
        $pdo->prepare("DELETE FROM edu_messages WHERE id = ?")->execute([$id]);
        nis_audit($pdo, 'sovereign', 0, $vault['full_name'], 'mover_delete_message', 'message', $id);
        nis_json_ok(['message' => 'تم حذف الرسالة نهائياً.']);
    }
    if ($kind === 'comment') {
        $pdo->prepare("DELETE FROM edu_comments WHERE id = ?")->execute([$id]);
        nis_audit($pdo, 'sovereign', 0, $vault['full_name'], 'mover_delete_comment', 'comment', $id);
        nis_json_ok(['message' => 'تم حذف التعليق نهائياً.']);
    }
    nis_json_err('نوع عنصر غير صالح.', 400);
}

// ============================================================================
// 4) Database Hard Seal ("Close DB" / Read-Only / Portal Locks) & 27-Table Control
// ============================================================================
if ($action === 'db_seal_set') {
    nis_require_csrf('sovereign');
    $in = nis_read_input();
    $mode = in_array(($in['mode'] ?? 'open'), ['open', 'readonly', 'closed'], true) ? (string)$in['mode'] : 'open';
    $locked = is_array($in['locked_portals'] ?? null) ? $in['locked_portals'] : [];
    $msg = nis_str($in['message'] ?? '');

    $saved = nis_db_seal_write([
        'mode'           => $mode,
        'locked_portals' => $locked,
        'message'        => $msg,
    ], $pdo);

    nis_log_security_event($pdo, 'db_seal_updated', 'sovereign', $mode === 'closed' ? 'critical' : 'warn', $vault['full_name'], [
        'mode'           => $saved['mode'],
        'locked_portals' => $saved['locked_portals'],
    ]);
    nis_audit($pdo, 'sovereign', 0, $vault['full_name'], 'db_seal_' . $saved['mode'], 'database', 0, ['locked' => $saved['locked_portals']]);

    nis_json_ok([
        'db_seal' => $saved,
        'message' => $saved['mode'] === 'closed'
            ? 'تم إغلاق قاعدة البيانات وجميع البوابات الاعتيادية فوراً (Sovereign يظل متاحاً لفتحها).'
            : ($saved['mode'] === 'readonly'
                ? 'تم تفعيل وضع القراءة فقط على قاعدة البيانات.'
                : (!empty($saved['locked_portals'])
                    ? 'تم قفل البوابات المختارة بنجاح.'
                    : 'تم فتح قاعدة البيانات وجميع البوابات للعمل الطبيعي.')),
    ]);
}

if ($action === 'db_table_browse') {
    nis_session_readonly_release();
    $tbl = trim(nis_str($_GET['table'] ?? 'edu_settings'));
    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array($tbl, $tables, true)) {
        nis_json_err('الجدول المطلوب غير موجود.', 404);
    }

    $colsMeta = $pdo->query("SHOW COLUMNS FROM `{$tbl}`")->fetchAll();
    $cols = array_map(fn($c) => (string)$c['Field'], $colsMeta);
    $orderCol = $cols[0] ?? '';
    $orderSql = ($orderCol !== '' && preg_match('/^[A-Za-z0-9_]+$/', $orderCol)) ? "ORDER BY `{$orderCol}` DESC" : '';
    $rawRows = $pdo->query("SELECT * FROM `{$tbl}` {$orderSql} LIMIT 50")->fetchAll();

    $decRows = [];
    foreach ($rawRows as $r) {
        $dr = [];
        foreach ($r as $k => $v) {
            if (is_string($v) && nis_is_encrypted_field($v)) {
                $ctx = 'db';
                if ($tbl === 'edu_settings') $ctx = 'setting:' . ($r['setting_key'] ?? '');
                elseif ($tbl === 'edu_lectures') $ctx = 'lecture';
                elseif ($tbl === 'edu_quiz_questions') $ctx = 'quiz';
                elseif ($tbl === 'edu_quiz_attempts') $ctx = 'attempt';
                elseif ($tbl === 'edu_comments' || $tbl === 'edu_comment_revisions') $ctx = 'comment';
                elseif ($tbl === 'edu_messages') $ctx = 'message';
                elseif ($tbl === 'edu_security_events' || $tbl === 'edu_audit_logs') $ctx = 'forensics';
                $dr[$k] = nis_decrypt_field($v, $ctx);
            } else {
                $dr[$k] = $v;
            }
        }
        $decRows[] = $dr;
    }

    nis_json_ok([
        'table'          => $tbl,
        'tables'         => $tables,
        'columns'        => $cols,
        'raw_rows'       => $rawRows,
        'decrypted_rows' => $decRows,
        'total_rows'     => (int)$pdo->query("SELECT COUNT(*) FROM `{$tbl}`")->fetchColumn(),
    ]);
}

if ($action === 'db_maintenance_op') {
    nis_require_csrf('sovereign');
    $op = nis_str(nis_read_input()['op'] ?? '');

    if ($op === 'purge_expired_bans') {
        $st = $pdo->prepare("DELETE FROM edu_ip_bans WHERE expires_at IS NOT NULL AND expires_at <= ?");
        $st->execute([date('Y-m-d H:i:s')]);
        nis_json_ok(['message' => 'تم تنظيف حالات حظر الـ IP المنتهية.']);
    }
    if ($op === 'clear_all_strikes') {
        $pdo->exec("DELETE FROM edu_comment_strikes");
        $pdo->exec("UPDATE edu_students SET strike_count = 0");
        nis_audit($pdo, 'sovereign', 0, $vault['full_name'], 'clear_all_strikes', 'database', 0);
        nis_json_ok(['message' => 'تم تصفير جميع مخالفات الكلمات المسيئة.']);
    }
    if ($op === 'clear_all_devices') {
        $pdo->exec("DELETE FROM edu_student_devices");
        nis_audit($pdo, 'sovereign', 0, $vault['full_name'], 'clear_all_devices', 'database', 0);
        nis_json_ok(['message' => 'تم تصفير سجلات جميع الأجهزة المسجلة.']);
    }
    if ($op === 'export_full_db') {
        $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
        $dump = [];
        foreach ($tables as $tbl) {
            if (!preg_match('/^[A-Za-z0-9_]+$/', (string)$tbl)) continue;
            $rows = $pdo->query("SELECT * FROM `{$tbl}` LIMIT 5000")->fetchAll();
            if ($tbl === 'edu_settings') {
                $rows = array_values(array_filter($rows, fn($r) => !in_array($r['setting_key'] ?? '', ['slug_keyring', 'keyring_username', 'keyring_passcode_hash', 'keyring_master_hash', 'ceo_recovery_pin_hash', 'recovery_password_hash'], true)));
            }
            $dump[$tbl] = $rows;
        }
        nis_audit($pdo, 'sovereign', 0, $vault['full_name'], 'export_full_db', 'database', 0, ['tables' => count($dump)]);
        nis_json_ok(['exported_at' => date('c'), 'table_count' => count($dump), 'tables' => $dump]);
    }

    nis_json_err('عملية صيانة غير معروفة.', 400);
}

// ============================================================================
// 5) Global IP Firewall & All-Portal VPN Policy
// ============================================================================
if ($action === 'firewall_list') {
    nis_session_readonly_release();
    $s = nis_get_settings($pdo, true);
    $bans = $pdo->query("SELECT * FROM edu_ip_bans ORDER BY id DESC LIMIT 200")->fetchAll();
    nis_json_ok([
        'bans'   => $bans,
        'policy' => [
            'egypt_only_vpn_block'      => ($s['egypt_only_vpn_block'] ?? '1') === '1',
            'vpn_block_ceo_portal'      => ($s['vpn_block_ceo_portal'] ?? '1') === '1',
            'vpn_block_recovery_portal' => ($s['vpn_block_recovery_portal'] ?? '0') === '1',
            'auto_ban_vpn_ips'          => ($s['auto_ban_vpn_ips'] ?? '0') === '1',
            'maintenance_mode'          => ($s['maintenance_mode'] ?? '0') === '1',
            'extension_guard_mode'      => $s['extension_guard_mode'] ?? 'strict',
        ],
    ]);
}

if ($action === 'ban_ip') {
    nis_require_csrf('sovereign');
    $in = nis_read_input();
    $ip = trim(nis_str($in['ip'] ?? ''));
    $reason = mb_substr(trim(nis_str($in['reason'] ?? 'Banned from Sovereign Overwatch')), 0, 240, 'UTF-8');
    $hwId = nis_sanitize_hw_id(nis_str($in['hw_id'] ?? ''));
    $mins = (int)($in['duration_min'] ?? 1440);
    if (!filter_var($ip, FILTER_VALIDATE_IP) || $ip === '127.0.0.1' || $ip === '::1') {
        nis_json_err('عنوان IP غير صالح للحظر (لا يمكن حظر localhost).');
    }
    nis_ban_ip($pdo, $ip, $reason, 'sovereign', 'Sovereign Overwatch', $mins > 0 ? $mins : null, $hwId);
    nis_log_security_event($pdo, 'ip_banned', 'sovereign', 'warn', $vault['full_name'], ['banned_ip' => $ip, 'reason' => $reason, 'minutes' => $mins]);
    nis_audit($pdo, 'sovereign', 0, $vault['full_name'], 'ip_ban', 'security', 0, ['ip' => $ip, 'reason' => $reason]);
    nis_json_ok(['message' => "تم حظر العنوان $ip على جميع بوابات المنصة فوراً."]);
}

if ($action === 'unban_ip') {
    nis_require_csrf('sovereign');
    $in = nis_read_input();
    $ip = trim(nis_str($in['ip'] ?? ''));
    if ($ip === '') nis_json_err('يرجى تحديد عنوان الـ IP.');
    nis_unban_ip($pdo, $ip);
    nis_log_security_event($pdo, 'ip_unbanned', 'sovereign', 'info', $vault['full_name'], ['unbanned_ip' => $ip]);
    nis_audit($pdo, 'sovereign', 0, $vault['full_name'], 'ip_unban', 'security', 0, ['ip' => $ip]);
    nis_json_ok(['message' => "تم رفع الحظر عن $ip بنجاح."]);
}

if ($action === 'firewall_policy') {
    nis_require_csrf('sovereign');
    $in = nis_read_input();
    $map = [
        'egypt_only_vpn_block' => !empty($in['egypt_only_vpn_block']) ? '1' : '0',
        'vpn_block_ceo_portal' => !empty($in['vpn_block_ceo_portal']) ? '1' : '0',
        'auto_ban_vpn_ips'     => !empty($in['auto_ban_vpn_ips']) ? '1' : '0',
    ];
    foreach ($map as $k => $v) nis_set_setting($pdo, $k, $v);
    nis_log_security_event($pdo, 'firewall_policy_updated', 'sovereign', 'warn', $vault['full_name'], $map);
    nis_audit($pdo, 'sovereign', 0, $vault['full_name'], 'firewall_policy', 'system', 0, $map);
    nis_json_ok(['message' => 'تم تحديث سياسات جدار الحماية والـ VPN لجميع البوابات الاعتيادية.']);
}

// ============================================================================
// 6) Panic Session Kill-Switches & DEFCON Lockdown
// ============================================================================
if ($action === 'kill_sessions') {
    nis_require_csrf('sovereign');
    $in = nis_read_input();
    $target = nis_str($in['target'] ?? 'all');
    $newEpoch = (string)round(microtime(true) * 100);
    $updated = [];

    if ($target === 'ceo' || $target === 'all') {
        nis_set_setting($pdo, 'epoch_ceo', $newEpoch);
        unset($_SESSION['nis_ceo']);
        $updated[] = 'epoch_ceo';
    }
    if ($target === 'staff' || $target === 'all') {
        nis_set_setting($pdo, 'epoch_staff', $newEpoch);
        unset($_SESSION['nis_teacher'], $_SESSION['nis_leader']);
        $updated[] = 'epoch_staff';
    }
    if ($target === 'student' || $target === 'all') {
        nis_set_setting($pdo, 'epoch_student', $newEpoch);
        unset($_SESSION['nis_student']);
        $updated[] = 'epoch_student';
    }

    nis_log_security_event($pdo, 'sessions_killed', 'sovereign', 'critical', $vault['full_name'], ['target' => $target, 'new_epoch' => $newEpoch]);
    nis_audit($pdo, 'sovereign', 0, $vault['full_name'], 'kill_sessions_' . $target, 'system', 0, ['epochs' => $updated]);
    nis_json_ok(['message' => 'تم إنهاء الجلسات النشطة المحددة فوراً (' . strtoupper($target) . ').', 'epoch' => $newEpoch]);
}

if ($action === 'clear_rate_limits') {
    nis_require_csrf('sovereign');
    $pdo->exec("DELETE FROM edu_rate_limits");
    nis_log_security_event($pdo, 'rate_limits_cleared', 'sovereign', 'info', $vault['full_name'], []);
    nis_json_ok(['message' => 'تم مسح جميع قيود محاولات الدخول المؤقتة.']);
}

if ($action === 'defcon_lockdown') {
    nis_require_csrf('sovereign');
    $enable = !empty(nis_read_input()['enable']);
    $newEpoch = (string)round(microtime(true) * 100);
    if ($enable) {
        nis_set_setting($pdo, 'maintenance_mode', '1');
        nis_set_setting($pdo, 'extension_guard_mode', 'strict');
        nis_set_setting($pdo, 'egypt_only_vpn_block', '1');
        nis_set_setting($pdo, 'vpn_block_ceo_portal', '1');
        nis_set_setting($pdo, 'epoch_ceo', $newEpoch);
        nis_set_setting($pdo, 'epoch_staff', $newEpoch);
        nis_set_setting($pdo, 'epoch_student', $newEpoch);
        nis_log_security_event($pdo, 'defcon_lockdown_enabled', 'sovereign', 'critical', $vault['full_name'], ['new_epoch' => $newEpoch]);
        nis_json_ok(['message' => 'تم تفعيل وضع الطوارئ القصوى (DEFCON Lockdown) وإغلاق جميع الجلسات مؤقتاً.']);
    } else {
        nis_set_setting($pdo, 'maintenance_mode', '0');
        nis_log_security_event($pdo, 'defcon_lockdown_lifted', 'sovereign', 'info', $vault['full_name'], []);
        nis_json_ok(['message' => 'تم رفع وضع الطوارئ القصوى واستئناف عمل المنصة.']);
    }
}

// ============================================================================
// 7) Subordinate Auth & Stealth Slugs Recovery (Self Credentials LOCKED!)
// ============================================================================
if ($action === 'recovery_info') {
    nis_session_readonly_release();
    $s = nis_get_settings($pdo, true);
    nis_json_ok([
        'ceo_username' => $s['ceo_username'] ?? 'ceo',
        'ceo_name'     => $s['ceo_name'] ?? 'المشرف العام (CEO)',
        'slug_ceo'     => $s['slug_ceo'] ?? '',
        'slug_teacher' => $s['slug_teacher'] ?? '',
        'slug_leader'  => $s['slug_leader'] ?? '',
        'portal_tokens' => [
            'ceo'     => nis_encrypt_portal_token((string)($s['slug_ceo'] ?? '')),
            'teacher' => nis_encrypt_portal_token((string)($s['slug_teacher'] ?? '')),
            'leader'  => nis_encrypt_portal_token((string)($s['slug_leader'] ?? '')),
        ],
        'epochs'       => [
            'ceo'     => $s['epoch_ceo'] ?? '1',
            'staff'   => $s['epoch_staff'] ?? '1',
            'student' => $s['epoch_student'] ?? '1',
        ],
    ]);
}

if ($action === 'recovery_save_auth') {
    nis_require_csrf('sovereign');
    $in = nis_read_input();

    // STRICT SEPARATION: Sovereign cannot alter its own PIN, dedicated password, username, or slug!
    if (
        trim(nis_str($in['new_pin'] ?? '')) !== '' ||
        nis_str($in['recovery_password'] ?? '') !== '' ||
        nis_str($in['new_recovery_password'] ?? '') !== '' ||
        trim(nis_str($in['slug_recovery'] ?? '')) !== '' ||
        trim(nis_str($in['recovery_username'] ?? '')) !== ''
    ) {
        nis_log_security_event($pdo, 'sovereign_self_mutation_blocked', 'sovereign', 'critical', $vault['full_name'], []);
        nis_json_err('غير مصرح بتعديل مفاتيح الدخول أو الرابط السري لهذه البوابة من داخلها.', 403, ['keyring_only' => true]);
    }

    $slugCeo     = nis_sanitize_slug(nis_str($in['slug_ceo'] ?? ''));
    $slugTeacher = nis_sanitize_slug(nis_str($in['slug_teacher'] ?? ''));
    $slugLeader  = nis_sanitize_slug(nis_str($in['slug_leader'] ?? ''));
    if ($slugCeo === '' || $slugTeacher === '' || $slugLeader === '') {
        nis_json_err('روابط البوابات يجب أن تكون بين 3 و60 حرفاً/رقماً إنجليزياً.');
    }
    if (count(array_unique([strtolower($slugCeo), strtolower($slugTeacher), strtolower($slugLeader)])) < 3) {
        nis_json_err('يجب أن تكون الروابط للبوابات الثلاث مختلفة عن بعضها.');
    }

    $curS = nis_get_settings($pdo, true);
    foreach ([strtolower($slugCeo), strtolower($slugTeacher), strtolower($slugLeader)] as $cand) {
        if ($cand !== '' && (
            $cand === strtolower((string)($curS['slug_recovery'] ?? '')) ||
            $cand === strtolower((string)($curS['slug_keyring'] ?? ''))
        )) {
            nis_json_err('أحد الروابط المحددة محجوز ولا يمكن استخدامه هنا.');
        }
    }

    nis_set_setting($pdo, 'slug_ceo', $slugCeo);
    nis_set_setting($pdo, 'slug_teacher', $slugTeacher);
    nis_set_setting($pdo, 'slug_leader', $slugLeader);

    $user = mb_substr(trim(nis_str($in['ceo_username'] ?? '')), 0, 60, 'UTF-8');
    if ($user !== '') nis_set_setting($pdo, 'ceo_username', $user);

    $newPass = substr(nis_str($in['ceo_new_password'] ?? ''), 0, 72);
    if ($newPass !== '') {
        if (strlen($newPass) < 6) nis_json_err('كلمة مرور الـ CEO الجديدة يجب ألا تقل عن 6 أحرف.');
        nis_set_setting($pdo, 'ceo_password_hash', password_hash($newPass, PASSWORD_DEFAULT));
    }

    nis_log_security_event($pdo, 'recovery_credentials_rotated', 'sovereign', 'warn', $vault['full_name'], [
        'pass_changed' => $newPass !== '',
        'slugs_saved'  => true,
    ]);
    nis_audit($pdo, 'sovereign', 0, $vault['full_name'], 'recovery_save_auth', 'system', 0, ['pass_changed' => $newPass !== '']);
    nis_json_ok([
        'message' => 'تم تحديث روابط البوابات وبيانات حساب الـ CEO بنجاح.',
        'slugs'   => ['ceo' => $slugCeo, 'teacher' => $slugTeacher, 'leader' => $slugLeader],
    ]);
}

// ============================================================================
// 8) Core File SHA-256 Integrity & Database Health Scanner
// ============================================================================
if ($action === 'integrity') {
    nis_session_readonly_release();
    $files = [
        'index.php', 'gate.php', 'download.php', 'contact.php', 'privacy.php', '.htaccess',
        'config/config.php', 'config/database.php',
        'includes/auth.php', 'includes/security.php', 'includes/helpers.php', 'includes/geo_vpn_guard.php',
        'includes/crypto_vault.php', 'includes/waf_shield.php',
        'api/ceo_api.php', 'api/recovery_api.php', 'api/keyring_api.php', 'api/student_api.php', 'api/teacher_api.php', 'api/leader_api.php',
        'views/ceo_recovery_app.php', 'views/sovereign_keyring_app.php',
        'assets/js/core.js', 'assets/js/charts.js', 'assets/js/player.js', 'assets/js/ceo_recovery.js', 'assets/js/sovereign_keyring.js',
        'sql/schema.sql',
    ];
    $fileRows = [];
    foreach ($files as $rel) {
        $full = NIS_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
        $exists = is_file($full);
        $fileRows[] = [
            'path'   => $rel,
            'exists' => $exists,
            'size'   => $exists ? filesize($full) : 0,
            'sha256' => $exists ? hash_file('sha256', $full) : '',
            'mtime'  => $exists ? date('Y-m-d H:i:s', filemtime($full)) : '',
        ];
    }

    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    $tableStats = [];
    foreach ($tables as $tbl) {
        if (!preg_match('/^[A-Za-z0-9_]+$/', (string)$tbl)) continue;
        $cnt = (int)$pdo->query("SELECT COUNT(*) FROM `{$tbl}`")->fetchColumn();
        $tableStats[] = ['table' => $tbl, 'rows' => $cnt];
    }

    nis_json_ok([
        'files'       => $fileRows,
        'tables'      => $tableStats,
        'table_count' => count($tableStats),
        'php_version' => PHP_VERSION,
        'server_time' => date('Y-m-d H:i:s'),
    ]);
}

if ($action === 'export_report') {
    nis_session_readonly_release();
    $s = nis_get_settings($pdo, true);
    unset(
        $s['ceo_password_hash'],
        $s['ceo_recovery_pin_hash'],
        $s['recovery_password_hash'],
        $s['slug_keyring'],
        $s['keyring_username'],
        $s['keyring_passcode_hash'],
        $s['keyring_master_hash']
    );
    $events = array_map('nis_decrypt_event_row', $pdo->query("SELECT * FROM edu_security_events ORDER BY id DESC LIMIT 300")->fetchAll());
    $bans   = $pdo->query("SELECT * FROM edu_ip_bans ORDER BY id DESC LIMIT 200")->fetchAll();
    $audits = array_map('nis_decrypt_event_row', $pdo->query("SELECT * FROM edu_audit_logs ORDER BY id DESC LIMIT 150")->fetchAll());
    nis_json_ok([
        'generated_at' => date('c'),
        'settings'     => $s,
        'events'       => $events,
        'bans'         => $bans,
        'audits'       => $audits,
    ]);
}

nis_json_err('إجراء غير معروف في وحدة الإشراف الأعلى.', 404);
