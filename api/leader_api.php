<?php
/**
 * ============================================================================
 * منصة نظم المعلومات — Group Leader Portal API (V4: Isolated CSRF + Teachers/Students/CEO Chats)
 * ============================================================================
 */

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/staff_ops.php';
require_once dirname(__DIR__) . '/includes/geo_vpn_guard.php';

nis_start_session();
nis_enforce_portal_seal('leader', true);
$pdo = nis_db();
nis_enforce_egypt_only($pdo, true, false, 'leader');
$action = nis_str($_GET['action'] ?? ($_POST['action'] ?? ''));
nis_register_sync_auto_bump($pdo, $action);

if ($action === 'me') {
    $l = nis_current_leader($pdo);
    $settings = nis_get_settings($pdo);
    $csrf = nis_csrf_token('leader');
    nis_session_readonly_release();
    nis_json_ok([
        'csrf'     => $csrf,
        'sync_rev' => nis_sync_rev_get($pdo),
        'platform' => ['name_ar' => $settings['platform_name_ar'] ?? 'منصة نظم المعلومات'],
        'leader'   => $l,
    ]);
}

if ($action === 'sync_check') {
    $l = nis_current_leader($pdo);
    $uCeo = $uTch = $uLdr = 0;
    if ($l) {
        $lid = (int)$l['id'];
        $uStmt = $pdo->prepare(
            "SELECT sender_role, COUNT(*) AS cnt FROM edu_messages
             WHERE receiver_role = 'leader' AND receiver_id = ? AND is_read = 0
             GROUP BY sender_role"
        );
        $uStmt->execute([$lid]);
        foreach ($uStmt->fetchAll() as $ur) {
            if ($ur['sender_role'] === 'ceo') $uCeo = (int)$ur['cnt'];
            elseif ($ur['sender_role'] === 'teacher') $uTch = (int)$ur['cnt'];
            elseif ($ur['sender_role'] === 'leader') $uLdr = (int)$ur['cnt'];
        }
    }
    nis_session_readonly_release();
    nis_json_ok([
        'rev'             => nis_sync_rev_get($pdo),
        'authenticated'   => $l !== null,
        'unread_ceo'      => $uCeo,
        'unread_teachers' => $uTch,
        'unread_leaders'  => $uLdr,
    ]);
}

if ($action === 'login') {
    nis_require_csrf('leader');
    global $LOGIN_MAX_ATTEMPTS, $LOGIN_WINDOW_SEC;
    $rlKey = 'login_leader_' . nis_client_ip();
    $rl = nis_rate_limit_check($pdo, $rlKey, (int)$LOGIN_MAX_ATTEMPTS, (int)$LOGIN_WINDOW_SEC);
    if ($rl['blocked']) {
        $mins = max(1, (int)ceil($rl['retry_after'] / 60));
        nis_json_err("محاولات دخول خاطئة متكررة. انتظر {$mins} دقيقة ثم حاول مجدداً.", 429);
    }

    $in = nis_read_input();
    $user = mb_substr(trim(nis_str($in['username'] ?? '')), 0, 60, 'UTF-8');
    $pass = substr(nis_str($in['password'] ?? ''), 0, 72);
    if ($user === '' || $pass === '') nis_json_err('يرجى إدخال اسم المستخدم وكلمة المرور.');

    $st = $pdo->prepare("SELECT * FROM edu_leaders WHERE LOWER(username) = LOWER(?) AND is_active = 1 LIMIT 1");
    $st->execute([$user]);
    $row = $st->fetch();
    $dummyHash = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';
    $valid = password_verify($pass, $row ? (string)$row['password_hash'] : $dummyHash);
    if (!$row || !$valid) {
        nis_rate_limit_hit($pdo, $rlKey, (int)$LOGIN_WINDOW_SEC);
        nis_json_err('بيانات الدخول غير صحيحة أو الحساب غير مفعل.', 401);
    }

    nis_rate_limit_clear($pdo, $rlKey);
    $pdo->prepare("UPDATE edu_leaders SET last_login_at = ? WHERE id = ?")->execute([date('Y-m-d H:i:s'), (int)$row['id']]);
    $newCsrf = nis_rotate_session('leader');
    $_SESSION['nis_leader'] = [
        'id'    => (int)$row['id'],
        'epoch' => (string)(nis_get_settings($pdo)['epoch_staff'] ?? '1'),
    ];
    nis_audit($pdo, 'leader', (int)$row['id'], $row['full_name'], 'leader_login', 'leader', (int)$row['id']);
    nis_json_ok(['csrf' => $newCsrf, 'leader' => nis_current_leader($pdo)]);
}

if ($action === 'logout') {
    nis_require_csrf('leader');
    unset($_SESSION['nis_leader']);
    nis_json_ok(['csrf' => nis_invalidate_csrf('leader')]);
}

$leader = nis_require_leader($pdo);
if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'GET') {
    nis_session_readonly_release();
}
$lid = (int)$leader['id'];
$gIds = $leader['group_ids'];
$settings = nis_get_settings($pdo);
$chatLeaderStudentOn = ($settings['chat_leader_student_enabled'] ?? '1') === '1';
$chatTeacherLeaderOn = ($settings['chat_teacher_leader_enabled'] ?? '1') === '1';
$chatLeaderLeaderOn  = ($settings['chat_leader_leader_enabled'] ?? '1') === '1';

// ============================================================================
// Dashboard & Group Students Roster
// ============================================================================
if ($action === 'group_students') {
    $q = trim(nis_str($_GET['q'] ?? ''));
    $students = [];
    if ($gIds) {
        $in = implode(',', array_fill(0, count($gIds), '?'));
        $params = $gIds;
        $where = "s.group_id IN ($in)";
        if ($q !== '') {
            $qEsc = nis_like_escape($q);
            $where .= " AND (s.full_name LIKE ? OR s.student_code LIKE ?)";
            $params[] = "%$qEsc%";
            $params[] = "%$qEsc%";
        }
        $st = $pdo->prepare(
            "SELECT s.id, s.student_code, s.full_name, s.status, s.strike_count, s.last_login_at,
                    g.group_code, g.group_name,
                    (SELECT COUNT(*) FROM edu_watch_progress wp WHERE wp.student_id = s.id AND wp.is_completed = 1) AS completed_lectures,
                    (SELECT COUNT(*) FROM edu_quiz_attempts qa WHERE qa.student_id = s.id) AS quizzes_taken,
                    (SELECT COUNT(*) FROM edu_messages m WHERE m.channel = 'leader_student' AND m.sender_role = 'student' AND m.sender_id = s.id AND m.receiver_role = 'leader' AND m.receiver_id = ? AND m.is_read = 0) AS unread_from_student
             FROM edu_students s
             LEFT JOIN edu_groups g ON g.id = s.group_id
             WHERE $where
             ORDER BY unread_from_student DESC, s.last_login_at DESC, s.id ASC
             LIMIT 300"
        );
        $st->execute(array_merge([$lid], $params));
        $students = $st->fetchAll();
    }

    $subjects = [];
    if (!empty($leader['subject_ids'])) {
        $inS = implode(',', array_fill(0, count($leader['subject_ids']), '?'));
        $stS = $pdo->prepare("SELECT * FROM edu_subjects WHERE id IN ($inS) ORDER BY sort_order, id");
        $stS->execute($leader['subject_ids']);
        $subjects = $stS->fetchAll();
    }

    $unreadCeo = $pdo->prepare("SELECT COUNT(*) FROM edu_messages WHERE channel = 'ceo_leader' AND receiver_role = 'leader' AND receiver_id = ? AND is_broadcast = 0 AND is_read = 0");
    $unreadCeo->execute([$lid]);
    $unreadTch = $pdo->prepare("SELECT COUNT(*) FROM edu_messages WHERE channel = 'teacher_leader' AND receiver_role = 'leader' AND receiver_id = ? AND is_read = 0");
    $unreadTch->execute([$lid]);
    $unreadLdr = $pdo->prepare("SELECT COUNT(*) FROM edu_messages WHERE channel = 'leader_leader' AND receiver_role = 'leader' AND receiver_id = ? AND is_read = 0");
    $unreadLdr->execute([$lid]);

    // Cohort Analytics for Assigned Group(s)
    $cohortAnalytics = [
        'students_total'   => 0,
        'active_logged_in' => 0,
        'never_logged_in'  => 0,
        'muted_or_banned'  => 0,
        'completed_total'  => 0,
        'quizzes_total'    => 0,
        'status_donut'     => [],
        'top_students'     => [],
    ];
    if ($gIds) {
        $inC = implode(',', array_fill(0, count($gIds), '?'));
        $stAll = $pdo->prepare(
            "SELECT s.id, s.full_name, s.status, s.last_login_at,
                    (SELECT COUNT(*) FROM edu_watch_progress wp WHERE wp.student_id = s.id AND wp.is_completed = 1) AS completed_lectures,
                    (SELECT COUNT(*) FROM edu_quiz_attempts qa WHERE qa.student_id = s.id) AS quizzes_taken
             FROM edu_students s WHERE s.group_id IN ($inC)"
        );
        $stAll->execute($gIds);
        $topPool = [];
        foreach ($stAll->fetchAll() as $sr) {
            $cohortAnalytics['students_total']++;
            $cl = (int)$sr['completed_lectures'];
            $qt = (int)$sr['quizzes_taken'];
            $cohortAnalytics['completed_total'] += $cl;
            $cohortAnalytics['quizzes_total'] += $qt;
            if ($sr['status'] === 'muted' || $sr['status'] === 'banned') {
                $cohortAnalytics['muted_or_banned']++;
            } elseif (!empty($sr['last_login_at'])) {
                $cohortAnalytics['active_logged_in']++;
            } else {
                $cohortAnalytics['never_logged_in']++;
            }
            $score = $cl + ($qt * 2);
            if ($score > 0 || !empty($sr['last_login_at'])) {
                $parts = preg_split('/\s+/u', trim((string)$sr['full_name']));
                $short = implode(' ', array_slice($parts ?: [$sr['full_name']], 0, 2));
                $topPool[] = ['label' => mb_substr($short, 0, 18, 'UTF-8'), 'value' => $score, 'lectures' => $cl, 'quizzes' => $qt];
            }
        }
        usort($topPool, fn($a, $b) => $b['value'] <=> $a['value']);
        $cohortAnalytics['top_students'] = array_slice($topPool, 0, 6);
        $cohortAnalytics['status_donut'] = [
            ['label' => 'Active Learners',  'value' => $cohortAnalytics['active_logged_in']],
            ['label' => 'Not Logged Yet',   'value' => $cohortAnalytics['never_logged_in']],
            ['label' => 'Muted / Banned',   'value' => $cohortAnalytics['muted_or_banned']],
        ];
    }

    nis_json_ok([
        'groups'          => $leader['groups'],
        'students'        => $students,
        'subjects'        => $subjects,
        'unread_ceo'      => (int)$unreadCeo->fetchColumn(),
        'unread_teachers' => (int)$unreadTch->fetchColumn(),
        'unread_leaders'  => (int)$unreadLdr->fetchColumn(),
        'permissions'     => $leader['permissions'],
        'analytics'       => $cohortAnalytics,
        'chat_flags'      => [
            'leader_student' => $chatLeaderStudentOn && nis_has_perm($leader, 'can_message_students'),
            'teacher_leader' => $chatTeacherLeaderOn && nis_has_perm($leader, 'can_message_teachers'),
            'leader_leader'  => $chatLeaderLeaderOn && nis_has_perm($leader, 'can_message_leaders'),
            'leader_ceo'     => nis_has_perm($leader, 'can_message_ceo'),
        ],
    ]);
}

// ============================================================================
// Leader <-> Student Direct Messaging (Scoped to Leader's Group(s))
// ============================================================================
if ($action === 'student_chat_messages') {
    if (!$chatLeaderStudentOn || !nis_has_perm($leader, 'can_message_students')) {
        nis_json_err('تم إغلاق التواصل مع الطلاب حالياً من قبل المشرف العام.', 403);
    }
    $studentId = (int)($_GET['student_id'] ?? 0);
    if ($studentId <= 0 || empty($gIds)) nis_json_err('طالب غير صالح.');

    $in = implode(',', array_fill(0, count($gIds), '?'));
    $chk = $pdo->prepare("SELECT id, full_name, student_code FROM edu_students WHERE id = ? AND group_id IN ($in) LIMIT 1");
    $chk->execute(array_merge([$studentId], $gIds));
    $stRow = $chk->fetch();
    if (!$stRow) nis_json_err('هذا الطالب ليس ضمن مجموعاتك.', 403);

    $stM = $pdo->prepare(
        "SELECT * FROM edu_messages
         WHERE channel = 'leader_student'
           AND ((sender_role = 'leader' AND sender_id = :l1 AND receiver_role = 'student' AND receiver_id = :s1)
             OR (sender_role = 'student' AND sender_id = :s2 AND receiver_role = 'leader' AND receiver_id = :l2))
         ORDER BY created_at ASC LIMIT 150"
    );
    $stM->execute([':l1' => $lid, ':s1' => $studentId, ':s2' => $studentId, ':l2' => $lid]);
    $pdo->prepare("UPDATE edu_messages SET is_read = 1 WHERE channel = 'leader_student' AND sender_role = 'student' AND sender_id = ? AND receiver_role = 'leader' AND receiver_id = ?")
        ->execute([$studentId, $lid]);

    $msgs = array_map('nis_decrypt_message_row', $stM->fetchAll());
    nis_json_ok([
        'student'  => $stRow,
        'messages' => $msgs,
        'can_send' => $chatLeaderStudentOn && nis_has_perm($leader, 'can_message_students'),
    ]);
}

if ($action === 'student_chat_send') {
    nis_require_csrf('leader');
    if (!$chatLeaderStudentOn || !nis_has_perm($leader, 'can_message_students')) {
        nis_json_err('صلاحية مراسلة الطلاب مغلقة حالياً من قبل المشرف العام.', 403);
    }
    $in = nis_read_input();
    $studentId = (int)($in['student_id'] ?? 0);
    $body = trim(nis_str($in['body'] ?? ''));
    if ($studentId <= 0 || $body === '' || empty($gIds)) nis_json_err('بيانات الرسالة غير مكتملة.');
    nis_enforce_chat_rate_limit($pdo, 'leader_' . $lid);

    $inG = implode(',', array_fill(0, count($gIds), '?'));
    $chk = $pdo->prepare("SELECT id, full_name FROM edu_students WHERE id = ? AND group_id IN ($inG) LIMIT 1");
    $chk->execute(array_merge([$studentId], $gIds));
    $stRow = $chk->fetch();
    if (!$stRow) nis_json_err('هذا الطالب ليس ضمن مجموعاتك.', 403);

    $pdo->prepare(
        "INSERT INTO edu_messages (channel, sender_role, sender_id, sender_name, receiver_role, receiver_id, receiver_name, body, is_broadcast, is_read, created_at)
         VALUES ('leader_student', 'leader', :lid, :ln, 'student', :sid, :sn, :b, 0, 0, :t)"
    )->execute([
        ':lid' => $lid, ':ln' => $leader['full_name'], ':sid' => $studentId,
        ':sn'  => $stRow['full_name'], ':b' => nis_encrypt_field(mb_substr($body, 0, 2000, 'UTF-8'), 'message'), ':t' => date('Y-m-d H:i:s'),
    ]);
    nis_json_ok(['id' => (int)$pdo->lastInsertId()]);
}

// ============================================================================
// Leader <-> Teachers Direct Messaging (CEO Permission & Channel Gated)
// ============================================================================
if ($action === 'teacher_chat_list') {
    if (!$chatTeacherLeaderOn || !nis_has_perm($leader, 'can_message_teachers')) {
        nis_json_err('تم إغلاق التواصل مع المدرسين لحسابك من قبل المشرف العام.', 403);
    }
    $rows = $pdo->prepare(
        "SELECT t.id, t.username, t.full_name, t.specialty, t.permissions_json,
                (SELECT COUNT(*) FROM edu_messages m WHERE m.channel = 'teacher_leader' AND m.sender_role = 'teacher' AND m.sender_id = t.id AND m.receiver_role = 'leader' AND m.receiver_id = ? AND m.is_read = 0) AS unread
         FROM edu_teachers t
         WHERE t.is_active = 1
         ORDER BY unread DESC, t.id ASC"
    );
    $rows->execute([$lid]);
    $teachers = [];
    foreach ($rows->fetchAll() as $r) {
        $tp = nis_decode_permissions($r['permissions_json'] ?? '', 'teacher');
        if (!empty($tp['can_message_leaders'])) {
            unset($r['permissions_json']);
            $teachers[] = $r;
        }
    }
    nis_json_ok(['teachers' => $teachers]);
}

if ($action === 'teacher_chat_messages') {
    if (!$chatTeacherLeaderOn || !nis_has_perm($leader, 'can_message_teachers')) {
        nis_json_err('تم إغلاق التواصل مع المدرسين حالياً.', 403);
    }
    $teacherId = (int)($_GET['teacher_id'] ?? 0);
    $stT = $pdo->prepare("SELECT id, full_name, specialty, permissions_json FROM edu_teachers WHERE id = ? AND is_active = 1 LIMIT 1");
    $stT->execute([$teacherId]);
    $tRow = $stT->fetch();
    $tp = $tRow ? nis_decode_permissions($tRow['permissions_json'] ?? '', 'teacher') : [];
    if (!$tRow) nis_json_err('المدرس غير موجود.', 404);
    if (empty($tp['can_message_leaders'])) nis_json_err('التواصل مع هذا المدرس مغلق حالياً من المشرف العام.', 403);
    unset($tRow['permissions_json']);

    $stM = $pdo->prepare(
        "SELECT * FROM edu_messages
         WHERE channel = 'teacher_leader'
           AND ((sender_role = 'leader'  AND sender_id = :l1 AND receiver_role = 'teacher' AND receiver_id = :t1)
             OR (sender_role = 'teacher' AND sender_id = :t2 AND receiver_role = 'leader'  AND receiver_id = :l2))
         ORDER BY created_at ASC LIMIT 150"
    );
    $stM->execute([':l1' => $lid, ':t1' => $teacherId, ':t2' => $teacherId, ':l2' => $lid]);
    $pdo->prepare("UPDATE edu_messages SET is_read = 1 WHERE channel = 'teacher_leader' AND sender_role = 'teacher' AND sender_id = ? AND receiver_role = 'leader' AND receiver_id = ?")
        ->execute([$teacherId, $lid]);
    $msgs = array_map('nis_decrypt_message_row', $stM->fetchAll());
    nis_json_ok(['teacher' => $tRow, 'messages' => $msgs]);
}

if ($action === 'teacher_chat_send') {
    nis_require_csrf('leader');
    if (!$chatTeacherLeaderOn || !nis_has_perm($leader, 'can_message_teachers')) {
        nis_json_err('تم إغلاق التواصل مع المدرسين لحسابك من قبل المشرف العام.', 403);
    }
    $in = nis_read_input();
    $teacherId = (int)($in['teacher_id'] ?? 0);
    $body = trim(nis_str($in['body'] ?? ''));
    if ($teacherId <= 0 || $body === '') nis_json_err('يرجى اختيار المدرس وكتابة الرسالة.');
    nis_enforce_chat_rate_limit($pdo, 'leader_' . $lid);

    $stT = $pdo->prepare("SELECT id, full_name, permissions_json FROM edu_teachers WHERE id = ? AND is_active = 1 LIMIT 1");
    $stT->execute([$teacherId]);
    $tRow = $stT->fetch();
    $tp = $tRow ? nis_decode_permissions($tRow['permissions_json'] ?? '', 'teacher') : [];
    if (!$tRow || empty($tp['can_message_leaders'])) {
        nis_json_err('التواصل مع هذا المدرس مغلق حالياً من المشرف العام.', 403);
    }

    $pdo->prepare(
        "INSERT INTO edu_messages (channel, sender_role, sender_id, sender_name, receiver_role, receiver_id, receiver_name, body, is_broadcast, is_read, created_at)
         VALUES ('teacher_leader', 'leader', :lid, :ln, 'teacher', :tid, :tn, :b, 0, 0, :t)"
    )->execute([
        ':lid' => $lid, ':ln' => $leader['full_name'], ':tid' => $teacherId,
        ':tn'  => $tRow['full_name'], ':b' => nis_encrypt_field(mb_substr($body, 0, 2000, 'UTF-8'), 'message'), ':t' => date('Y-m-d H:i:s'),
    ]);
    nis_json_ok(['id' => (int)$pdo->lastInsertId()]);
}

// ============================================================================
// Leader <-> Colleague Leaders Direct Messaging (Peer-to-Peer, CEO Gated)
// ============================================================================
if ($action === 'leader_chat_list') {
    if (!$chatLeaderLeaderOn || !nis_has_perm($leader, 'can_message_leaders')) {
        nis_json_err('تم إغلاق التواصل بين القادة حالياً من قبل المشرف العام.', 403);
    }
    $rows = $pdo->prepare(
        "SELECT l.id, l.username, l.full_name, l.permissions_json,
                (SELECT COUNT(*) FROM edu_messages m WHERE m.channel = 'leader_leader' AND m.sender_role = 'leader' AND m.sender_id = l.id AND m.receiver_role = 'leader' AND m.receiver_id = ? AND m.is_read = 0) AS unread
         FROM edu_leaders l
         WHERE l.is_active = 1 AND l.id != ?
         ORDER BY unread DESC, l.id ASC"
    );
    $rows->execute([$lid, $lid]);
    $peers = [];
    foreach ($rows->fetchAll() as $r) {
        $lp = nis_decode_permissions($r['permissions_json'] ?? '', 'leader');
        if (!empty($lp['can_message_leaders'])) {
            unset($r['permissions_json']);
            $peers[] = $r;
        }
    }
    nis_json_ok(['leaders' => $peers]);
}

if ($action === 'leader_chat_messages') {
    if (!$chatLeaderLeaderOn || !nis_has_perm($leader, 'can_message_leaders')) {
        nis_json_err('تم إغلاق التواصل بين القادة حالياً.', 403);
    }
    $peerId = (int)($_GET['leader_id'] ?? 0);
    if ($peerId <= 0 || $peerId === $lid) nis_json_err('معرف القائد غير صالح.');
    $stP = $pdo->prepare("SELECT id, full_name, username, permissions_json FROM edu_leaders WHERE id = ? AND is_active = 1 LIMIT 1");
    $stP->execute([$peerId]);
    $pRow = $stP->fetch();
    $pp = $pRow ? nis_decode_permissions($pRow['permissions_json'] ?? '', 'leader') : [];
    if (!$pRow) nis_json_err('القائد غير موجود.', 404);
    if (empty($pp['can_message_leaders'])) nis_json_err('التواصل مع هذا القائد غير مفتوح حالياً.', 403);
    unset($pRow['permissions_json']);

    $stM = $pdo->prepare(
        "SELECT * FROM edu_messages
         WHERE channel = 'leader_leader'
           AND ((sender_role = 'leader' AND sender_id = :a1 AND receiver_role = 'leader' AND receiver_id = :b1)
             OR (sender_role = 'leader' AND sender_id = :b2 AND receiver_role = 'leader' AND receiver_id = :a2))
         ORDER BY created_at ASC LIMIT 150"
    );
    $stM->execute([':a1' => $lid, ':b1' => $peerId, ':b2' => $peerId, ':a2' => $lid]);
    $pdo->prepare("UPDATE edu_messages SET is_read = 1 WHERE channel = 'leader_leader' AND sender_role = 'leader' AND sender_id = ? AND receiver_role = 'leader' AND receiver_id = ?")
        ->execute([$peerId, $lid]);
    $msgs = array_map('nis_decrypt_message_row', $stM->fetchAll());
    nis_json_ok(['leader' => $pRow, 'messages' => $msgs]);
}

if ($action === 'leader_chat_send') {
    nis_require_csrf('leader');
    if (!$chatLeaderLeaderOn || !nis_has_perm($leader, 'can_message_leaders')) {
        nis_json_err('تم إغلاق التواصل بين القادة حالياً من قبل المشرف العام.', 403);
    }
    $in = nis_read_input();
    $peerId = (int)($in['leader_id'] ?? 0);
    $body = trim(nis_str($in['body'] ?? ''));
    if ($peerId <= 0 || $peerId === $lid || $body === '') nis_json_err('يرجى اختيار قائد آخر وكتابة الرسالة.');
    nis_enforce_chat_rate_limit($pdo, 'leader_' . $lid);

    $stP = $pdo->prepare("SELECT id, full_name, permissions_json FROM edu_leaders WHERE id = ? AND is_active = 1 LIMIT 1");
    $stP->execute([$peerId]);
    $pRow = $stP->fetch();
    $pp = $pRow ? nis_decode_permissions($pRow['permissions_json'] ?? '', 'leader') : [];
    if (!$pRow || empty($pp['can_message_leaders'])) {
        nis_json_err('التواصل مع هذا القائد غير مفتوح حالياً.', 403);
    }

    $pdo->prepare(
        "INSERT INTO edu_messages (channel, sender_role, sender_id, sender_name, receiver_role, receiver_id, receiver_name, body, is_broadcast, is_read, created_at)
         VALUES ('leader_leader', 'leader', :sid, :sn, 'leader', :rid, :rn, :b, 0, 0, :t)"
    )->execute([
        ':sid' => $lid, ':sn' => $leader['full_name'], ':rid' => $peerId,
        ':rn'  => $pRow['full_name'], ':b' => nis_encrypt_field(mb_substr($body, 0, 2000, 'UTF-8'), 'message'), ':t' => date('Y-m-d H:i:s'),
    ]);
    nis_json_ok(['id' => (int)$pdo->lastInsertId()]);
}

// ============================================================================
// Leader <-> CEO Private Messaging (+ Broadcasts to Leaders)
// ============================================================================
if ($action === 'ceo_chat_messages') {
    $stM = $pdo->prepare(
        "SELECT * FROM edu_messages
         WHERE (channel = 'ceo_leader' AND ((sender_role = 'leader' AND sender_id = :l1) OR (receiver_role = 'leader' AND receiver_id = :l2)))
            OR (is_broadcast = 1 AND receiver_role = 'leader')
         ORDER BY created_at ASC LIMIT 150"
    );
    $stM->execute([':l1' => $lid, ':l2' => $lid]);
    $pdo->prepare("UPDATE edu_messages SET is_read = 1 WHERE channel = 'ceo_leader' AND receiver_role = 'leader' AND receiver_id = ?")->execute([$lid]);
    $msgs = array_map('nis_decrypt_message_row', $stM->fetchAll());
    nis_json_ok(['messages' => $msgs, 'can_send' => nis_has_perm($leader, 'can_message_ceo')]);
}

if ($action === 'ceo_chat_send') {
    nis_require_csrf('leader');
    if (!nis_has_perm($leader, 'can_message_ceo')) {
        nis_json_err('تم إغلاق إرسال الرسائل للمشرف العام لهذا الحساب.', 403);
    }
    $in = nis_read_input();
    $body = trim(nis_str($in['body'] ?? ''));
    if ($body === '') nis_json_err('اكتب رسالتك للمشرف العام أولاً.');
    nis_enforce_chat_rate_limit($pdo, 'leader_' . $lid);
    $pdo->prepare(
        "INSERT INTO edu_messages (channel, sender_role, sender_id, sender_name, receiver_role, receiver_id, receiver_name, body, is_broadcast, is_read, created_at)
         VALUES ('ceo_leader', 'leader', :lid, :ln, 'ceo', 0, 'CEO', :b, 0, 0, :t)"
    )->execute([':lid' => $lid, ':ln' => $leader['full_name'], ':b' => nis_encrypt_field(mb_substr($body, 0, 2000, 'UTF-8'), 'message'), ':t' => date('Y-m-d H:i:s')]);
    nis_json_ok(['id' => (int)$pdo->lastInsertId()]);
}

// Permission-Gated Shared Tools
if ($action === 'curriculum') { nis_json_ok(nis_op_subject_curriculum($pdo, $leader, (int)($_GET['subject_id'] ?? 0))); }
if ($action === 'save_section') { nis_require_csrf('leader'); nis_json_ok(nis_op_save_section($pdo, $leader, nis_read_input())); }
if ($action === 'save_lecture') { nis_require_csrf('leader'); nis_json_ok(nis_op_save_lecture($pdo, $leader, nis_read_input())); }
if ($action === 'upload_attachment') { nis_require_csrf('leader'); nis_json_ok(nis_op_upload_attachment($pdo, $leader)); }
if ($action === 'delete_attachment') { nis_require_csrf('leader'); nis_op_delete_attachment($pdo, $leader, (int)(nis_read_input()['id'] ?? 0)); nis_json_ok(); }
if ($action === 'comments') { nis_json_ok(['comments' => nis_op_list_comments($pdo, $leader, nis_str($_GET['filter'] ?? 'all'), (int)($_GET['subject_id'] ?? 0))]); }
if ($action === 'reply_comment') { nis_require_csrf('leader'); $in = nis_read_input(); nis_json_ok(nis_op_reply_comment($pdo, $leader, (int)($in['parent_id'] ?? 0), nis_str($in['body'] ?? ''))); }
if ($action === 'moderate_comment') { nis_require_csrf('leader'); $in = nis_read_input(); nis_op_moderate_comment($pdo, $leader, (int)($in['comment_id'] ?? 0), nis_str($in['decision'] ?? ''), nis_str($in['reason'] ?? '')); nis_json_ok(); }
if ($action === 'quizzes') { nis_json_ok(['quizzes' => nis_op_list_quizzes($pdo, $leader, (int)($_GET['subject_id'] ?? 0))]); }
if ($action === 'quiz_detail') { nis_json_ok(nis_op_quiz_detail($pdo, $leader, (int)($_GET['quiz_id'] ?? 0))); }
if ($action === 'save_quiz') { nis_require_csrf('leader'); nis_json_ok(nis_op_save_quiz($pdo, $leader, nis_read_input())); }
if ($action === 'delete_quiz') { nis_require_csrf('leader'); nis_op_delete_quiz($pdo, $leader, (int)(nis_read_input()['id'] ?? 0)); nis_json_ok(); }
if ($action === 'save_question') { nis_require_csrf('leader'); nis_json_ok(nis_op_save_question($pdo, $leader, nis_read_input())); }
if ($action === 'delete_question') { nis_require_csrf('leader'); nis_op_delete_question($pdo, $leader, (int)(nis_read_input()['id'] ?? 0)); nis_json_ok(); }
if ($action === 'quiz_grades') { nis_json_ok(['grades' => nis_op_quiz_grades($pdo, $leader, (int)($_GET['quiz_id'] ?? 0))]); }
if ($action === 'toggle_retake') { nis_require_csrf('leader'); $in = nis_read_input(); nis_op_toggle_retake($pdo, $leader, (int)($in['student_id'] ?? 0), (int)($in['quiz_id'] ?? 0), !empty($in['unlock'])); nis_json_ok(); }

nis_json_err('إجراء غير معروف.', 404);
