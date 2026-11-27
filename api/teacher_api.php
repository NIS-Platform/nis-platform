<?php
/**
 * ============================================================================
 * منصة نظم المعلومات — Teacher Portal API (V4: Isolated CSRF + Student/Leader/CEO Chats)
 * ============================================================================
 */

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/staff_ops.php';
require_once dirname(__DIR__) . '/includes/geo_vpn_guard.php';

nis_start_session();
nis_enforce_portal_seal('teacher', true);
$pdo = nis_db();
nis_enforce_egypt_only($pdo, true, false, 'teacher');
$action = nis_str($_GET['action'] ?? ($_POST['action'] ?? ''));
nis_register_sync_auto_bump($pdo, $action);

if ($action === 'me') {
    $t = nis_current_teacher($pdo);
    $settings = nis_get_settings($pdo);
    $csrf = nis_csrf_token('teacher');
    nis_session_readonly_release();
    nis_json_ok([
        'csrf'     => $csrf,
        'sync_rev' => nis_sync_rev_get($pdo),
        'platform' => ['name_ar' => $settings['platform_name_ar'] ?? 'منصة نظم المعلومات'],
        'teacher'  => $t,
    ]);
}

if ($action === 'sync_check') {
    $t = nis_current_teacher($pdo);
    $uCeo = $uStu = $uLdr = $uTch = 0;
    if ($t) {
        $tid = (int)$t['id'];
        $uStmt = $pdo->prepare(
            "SELECT sender_role, COUNT(*) AS cnt FROM edu_messages
             WHERE receiver_role = 'teacher' AND receiver_id = ? AND is_read = 0
             GROUP BY sender_role"
        );
        $uStmt->execute([$tid]);
        foreach ($uStmt->fetchAll() as $ur) {
            if ($ur['sender_role'] === 'ceo') $uCeo = (int)$ur['cnt'];
            elseif ($ur['sender_role'] === 'student') $uStu = (int)$ur['cnt'];
            elseif ($ur['sender_role'] === 'leader') $uLdr = (int)$ur['cnt'];
            elseif ($ur['sender_role'] === 'teacher') $uTch = (int)$ur['cnt'];
        }
    }
    nis_session_readonly_release();
    nis_json_ok([
        'rev'             => nis_sync_rev_get($pdo),
        'authenticated'   => $t !== null,
        'unread_ceo'      => $uCeo,
        'unread_students' => $uStu,
        'unread_leaders'  => $uLdr,
        'unread_teachers' => $uTch,
    ]);
}

if ($action === 'login') {
    nis_require_csrf('teacher');
    global $LOGIN_MAX_ATTEMPTS, $LOGIN_WINDOW_SEC;
    $rlKey = 'login_teacher_' . nis_client_ip();
    $rl = nis_rate_limit_check($pdo, $rlKey, (int)$LOGIN_MAX_ATTEMPTS, (int)$LOGIN_WINDOW_SEC);
    if ($rl['blocked']) {
        $mins = max(1, (int)ceil($rl['retry_after'] / 60));
        nis_json_err("محاولات دخول خاطئة متكررة. انتظر {$mins} دقيقة ثم حاول مجدداً.", 429);
    }

    $in = nis_read_input();
    $user = mb_substr(trim(nis_str($in['username'] ?? '')), 0, 60, 'UTF-8');
    $pass = substr(nis_str($in['password'] ?? ''), 0, 72);
    if ($user === '' || $pass === '') nis_json_err('يرجى إدخال اسم المستخدم وكلمة المرور.');

    $st = $pdo->prepare("SELECT * FROM edu_teachers WHERE LOWER(username) = LOWER(?) AND is_active = 1 LIMIT 1");
    $st->execute([$user]);
    $row = $st->fetch();
    $dummyHash = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';
    $valid = password_verify($pass, $row ? (string)$row['password_hash'] : $dummyHash);
    if (!$row || !$valid) {
        nis_rate_limit_hit($pdo, $rlKey, (int)$LOGIN_WINDOW_SEC);
        nis_json_err('بيانات الدخول غير صحيحة أو الحساب معطل.', 401);
    }

    nis_rate_limit_clear($pdo, $rlKey);
    $pdo->prepare("UPDATE edu_teachers SET last_login_at = ? WHERE id = ?")->execute([date('Y-m-d H:i:s'), (int)$row['id']]);
    $newCsrf = nis_rotate_session('teacher');
    $_SESSION['nis_teacher'] = [
        'id'    => (int)$row['id'],
        'epoch' => (string)(nis_get_settings($pdo)['epoch_staff'] ?? '1'),
    ];
    nis_audit($pdo, 'teacher', (int)$row['id'], $row['full_name'], 'teacher_login', 'teacher', (int)$row['id']);
    nis_json_ok(['csrf' => $newCsrf, 'teacher' => nis_current_teacher($pdo)]);
}

if ($action === 'logout') {
    nis_require_csrf('teacher');
    unset($_SESSION['nis_teacher']);
    nis_json_ok(['csrf' => nis_invalidate_csrf('teacher')]);
}

$teacher = nis_require_teacher($pdo);
if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'GET') {
    nis_session_readonly_release();
}
$tid = (int)$teacher['id'];
$settings = nis_get_settings($pdo);
$chatTeacherStudentOn = ($settings['chat_teacher_student_enabled'] ?? '1') === '1';
$chatTeacherLeaderOn  = ($settings['chat_teacher_leader_enabled'] ?? '1') === '1';
$chatTeacherTeacherOn = ($settings['chat_teacher_teacher_enabled'] ?? '1') === '1';

if ($action === 'overview') {
    $subjects = [];
    if (!empty($teacher['subject_ids'])) {
        $in = implode(',', array_fill(0, count($teacher['subject_ids']), '?'));
        $st = $pdo->prepare(
            "SELECT sub.*,
                    (SELECT COUNT(*) FROM edu_sections s WHERE s.subject_id = sub.id) AS section_count,
                    (SELECT COUNT(*) FROM edu_lectures l JOIN edu_sections s2 ON s2.id = l.section_id WHERE s2.subject_id = sub.id) AS lecture_count,
                    (SELECT COUNT(*) FROM edu_quizzes q WHERE q.subject_id = sub.id) AS quiz_count
             FROM edu_subjects sub
             WHERE sub.id IN ($in)
             ORDER BY sub.sort_order, sub.id"
        );
        $st->execute($teacher['subject_ids']);
        $subjects = $st->fetchAll();
    }

    $uCeo = $pdo->prepare("SELECT COUNT(*) FROM edu_messages WHERE channel = 'ceo_teacher' AND receiver_role = 'teacher' AND receiver_id = ? AND is_broadcast = 0 AND is_read = 0");
    $uCeo->execute([$tid]);
    $uStu = $pdo->prepare("SELECT COUNT(*) FROM edu_messages WHERE channel = 'teacher_student' AND receiver_role = 'teacher' AND receiver_id = ? AND is_read = 0");
    $uStu->execute([$tid]);
    $uLdr = $pdo->prepare("SELECT COUNT(*) FROM edu_messages WHERE channel = 'teacher_leader' AND receiver_role = 'teacher' AND receiver_id = ? AND is_read = 0");
    $uLdr->execute([$tid]);
    $uTch = $pdo->prepare("SELECT COUNT(*) FROM edu_messages WHERE channel = 'teacher_teacher' AND receiver_role = 'teacher' AND receiver_id = ? AND is_read = 0");
    $uTch->execute([$tid]);

    // Instructor Analytics Bento & Chart Datasets
    $aLecs = 0; $aQuizzes = 0;
    $subBars = [];
    foreach ($subjects as $sr) {
        $lc = (int)($sr['lecture_count'] ?? 0);
        $qc = (int)($sr['quiz_count'] ?? 0);
        $aLecs += $lc;
        $aQuizzes += $qc;
        $subBars[] = [
            'id'       => (int)$sr['id'],
            'label'    => mb_substr((string)($sr['code_tag'] ?: $sr['title']), 0, 14, 'UTF-8'),
            'lectures' => $lc,
            'quizzes'  => $qc,
            'attempts' => 0,
        ];
    }

    $attemptsTot = 0; $avgPct = 0; $unansweredCom = 0; $answeredCom = 0;
    $buckets = ['90-100%' => 0, '75-89%' => 0, '50-74%' => 0, '<50%' => 0];
    if (!empty($teacher['subject_ids'])) {
        $inSub = implode(',', array_fill(0, count($teacher['subject_ids']), '?'));
        $stAtt = $pdo->prepare(
            "SELECT q.subject_id, qa.percent
             FROM edu_quiz_attempts qa
             JOIN edu_quizzes q ON q.id = qa.quiz_id
             WHERE q.subject_id IN ($inSub)"
        );
        $stAtt->execute($teacher['subject_ids']);
        $sumPct = 0;
        $perSubAtt = [];
        foreach ($stAtt->fetchAll() as $ar) {
            $attemptsTot++;
            $p = (int)$ar['percent'];
            $sumPct += $p;
            $perSubAtt[(int)$ar['subject_id']] = ($perSubAtt[(int)$ar['subject_id']] ?? 0) + 1;
            if ($p >= 90) $buckets['90-100%']++;
            elseif ($p >= 75) $buckets['75-89%']++;
            elseif ($p >= 50) $buckets['50-74%']++;
            else $buckets['<50%']++;
        }
        if ($attemptsTot > 0) $avgPct = (int)round($sumPct / $attemptsTot);
        foreach ($subBars as &$sb) {
            $sb['attempts'] = $perSubAtt[$sb['id']] ?? 0;
            $sb['value'] = $sb['lectures'] + $sb['attempts'];
        }
        unset($sb);

        $stUn = $pdo->prepare(
            "SELECT COUNT(*) FROM edu_comments c
             JOIN edu_lectures l ON l.id = c.lecture_id
             JOIN edu_sections sec ON sec.id = l.section_id
             WHERE sec.subject_id IN ($inSub) AND c.parent_id IS NULL AND c.status = 'visible'
               AND NOT EXISTS (SELECT 1 FROM edu_comments r WHERE r.parent_id = c.id AND r.status = 'visible')"
        );
        $stUn->execute($teacher['subject_ids']);
        $unansweredCom = (int)$stUn->fetchColumn();

        $stAns = $pdo->prepare(
            "SELECT COUNT(*) FROM edu_comments c
             JOIN edu_lectures l ON l.id = c.lecture_id
             JOIN edu_sections sec ON sec.id = l.section_id
             WHERE sec.subject_id IN ($inSub) AND c.parent_id IS NULL AND c.status = 'visible'"
        );
        $stAns->execute($teacher['subject_ids']);
        $totVisCom = (int)$stAns->fetchColumn();
        $answeredCom = max(0, $totVisCom - $unansweredCom);
    }

    nis_json_ok([
        'subjects'        => $subjects,
        'permissions'     => $teacher['permissions'],
        'chat_flags'      => [
            'teacher_student' => $chatTeacherStudentOn && nis_has_perm($teacher, 'can_message_students'),
            'teacher_leader'  => $chatTeacherLeaderOn && nis_has_perm($teacher, 'can_message_leaders'),
            'teacher_teacher' => $chatTeacherTeacherOn && nis_has_perm($teacher, 'can_message_teachers'),
            'teacher_ceo'     => nis_has_perm($teacher, 'can_message_ceo'),
        ],
        'unread_ceo'      => (int)$uCeo->fetchColumn(),
        'unread_students' => (int)$uStu->fetchColumn(),
        'unread_leaders'  => (int)$uLdr->fetchColumn(),
        'unread_teachers' => (int)$uTch->fetchColumn(),
        'analytics'       => [
            'lectures_total'      => $aLecs,
            'quizzes_total'       => $aQuizzes,
            'attempts_total'      => $attemptsTot,
            'avg_score'           => $avgPct,
            'unanswered_comments' => $unansweredCom,
            'answered_comments'   => $answeredCom,
            'grade_buckets'       => [
                ['label' => '90-100% (A)', 'value' => $buckets['90-100%']],
                ['label' => '75-89% (B)',  'value' => $buckets['75-89%']],
                ['label' => '50-74% (C)',  'value' => $buckets['50-74%']],
                ['label' => '<50% (Need)', 'value' => $buckets['<50%']],
            ],
            'subject_bars'        => array_slice($subBars, 0, 8),
        ],
    ]);
}

// ----------------------------------------------------------------------------
// Teacher <-> ALL Students Chat (Searchable by Name/Code — CEO Permission Gated)
// ----------------------------------------------------------------------------
if ($action === 'student_chat_list') {
    if (!$chatTeacherStudentOn || !nis_has_perm($teacher, 'can_message_students')) {
        nis_json_err('تم إغلاق التواصل مع الطلاب لحسابك من قبل المشرف العام.', 403);
    }
    $q = trim(nis_str($_GET['q'] ?? ''));
    $where = "s.status != 'banned'";
    $params = [$tid, $tid, $tid];
    if ($q !== '') {
        $qEsc = nis_like_escape($q);
        $where .= " AND (s.full_name LIKE ? OR s.student_code LIKE ?)";
        $params[] = "%$qEsc%";
        $params[] = "%$qEsc%";
    }
    $st = $pdo->prepare(
        "SELECT s.id, s.student_code, s.full_name, g.group_code,
                (SELECT COUNT(*) FROM edu_messages m WHERE m.channel = 'teacher_student' AND m.sender_role = 'student' AND m.sender_id = s.id AND m.receiver_role = 'teacher' AND m.receiver_id = ? AND m.is_read = 0) AS unread,
                (SELECT MAX(m2.created_at) FROM edu_messages m2 WHERE m2.channel = 'teacher_student' AND ((m2.sender_role='student' AND m2.sender_id=s.id AND m2.receiver_role='teacher' AND m2.receiver_id=?) OR (m2.sender_role='teacher' AND m2.sender_id=? AND m2.receiver_role='student' AND m2.receiver_id=s.id))) AS last_msg_at
         FROM edu_students s
         LEFT JOIN edu_groups g ON g.id = s.group_id
         WHERE $where
         ORDER BY unread DESC, (last_msg_at IS NULL) ASC, last_msg_at DESC, s.id ASC
         LIMIT 120"
    );
    $st->execute($params);
    nis_json_ok(['students' => $st->fetchAll()]);
}

if ($action === 'student_chat_messages') {
    if (!$chatTeacherStudentOn || !nis_has_perm($teacher, 'can_message_students')) {
        nis_json_err('تم إغلاق التواصل مع الطلاب لحسابك من قبل المشرف العام.', 403);
    }
    $studentId = (int)($_GET['student_id'] ?? 0);
    $stS = $pdo->prepare("SELECT id, full_name, student_code FROM edu_students WHERE id = ? LIMIT 1");
    $stS->execute([$studentId]);
    $sRow = $stS->fetch();
    if (!$sRow) nis_json_err('الطالب غير موجود.', 404);

    $stM = $pdo->prepare(
        "SELECT * FROM edu_messages
         WHERE channel = 'teacher_student'
           AND ((sender_role = 'teacher' AND sender_id = :t1 AND receiver_role = 'student' AND receiver_id = :s1)
             OR (sender_role = 'student' AND sender_id = :s2 AND receiver_role = 'teacher' AND receiver_id = :t2))
         ORDER BY created_at ASC LIMIT 150"
    );
    $stM->execute([':t1' => $tid, ':s1' => $studentId, ':s2' => $studentId, ':t2' => $tid]);
    $pdo->prepare("UPDATE edu_messages SET is_read = 1 WHERE channel = 'teacher_student' AND sender_role = 'student' AND sender_id = ? AND receiver_role = 'teacher' AND receiver_id = ?")
        ->execute([$studentId, $tid]);
    $msgs = array_map('nis_decrypt_message_row', $stM->fetchAll());
    nis_json_ok(['student' => $sRow, 'messages' => $msgs]);
}

if ($action === 'student_chat_send') {
    nis_require_csrf('teacher');
    if (!$chatTeacherStudentOn || !nis_has_perm($teacher, 'can_message_students')) {
        nis_json_err('تم إغلاق التواصل مع الطلاب لحسابك من قبل المشرف العام.', 403);
    }
    $in = nis_read_input();
    $studentId = (int)($in['student_id'] ?? 0);
    $body = trim(nis_str($in['body'] ?? ''));
    if ($studentId <= 0 || $body === '') nis_json_err('يرجى اختيار الطالب وكتابة الرسالة.');
    nis_enforce_chat_rate_limit($pdo, 'teacher_' . $tid);

    $stS = $pdo->prepare("SELECT id, full_name FROM edu_students WHERE id = ? AND status != 'banned' LIMIT 1");
    $stS->execute([$studentId]);
    $sRow = $stS->fetch();
    if (!$sRow) nis_json_err('الطالب غير موجود.', 404);

    $pdo->prepare(
        "INSERT INTO edu_messages (channel, sender_role, sender_id, sender_name, receiver_role, receiver_id, receiver_name, body, is_broadcast, is_read, created_at)
         VALUES ('teacher_student', 'teacher', :tid, :tn, 'student', :sid, :sn, :b, 0, 0, :t)"
    )->execute([
        ':tid' => $tid, ':tn' => $teacher['full_name'], ':sid' => $studentId,
        ':sn'  => $sRow['full_name'], ':b' => nis_encrypt_field(mb_substr($body, 0, 2000, 'UTF-8'), 'message'), ':t' => date('Y-m-d H:i:s'),
    ]);
    nis_json_ok(['id' => (int)$pdo->lastInsertId()]);
}

// ----------------------------------------------------------------------------
// Teacher <-> Leaders Chat (CEO Permission & Channel Gated)
// ----------------------------------------------------------------------------
if ($action === 'leader_chat_list') {
    if (!$chatTeacherLeaderOn || !nis_has_perm($teacher, 'can_message_leaders')) {
        nis_json_err('تم إغلاق التواصل مع القادة لحسابك من قبل المشرف العام.', 403);
    }
    $rows = $pdo->prepare(
        "SELECT l.id, l.username, l.full_name, l.permissions_json,
                (SELECT COUNT(*) FROM edu_messages m WHERE m.channel = 'teacher_leader' AND m.sender_role = 'leader' AND m.sender_id = l.id AND m.receiver_role = 'teacher' AND m.receiver_id = ? AND m.is_read = 0) AS unread
         FROM edu_leaders l
         WHERE l.is_active = 1
         ORDER BY unread DESC, l.id ASC"
    );
    $rows->execute([$tid]);
    $leaders = [];
    foreach ($rows->fetchAll() as $r) {
        $lp = nis_decode_permissions($r['permissions_json'] ?? '', 'leader');
        if (!empty($lp['can_message_teachers'])) {
            unset($r['permissions_json']);
            $leaders[] = $r;
        }
    }
    nis_json_ok(['leaders' => $leaders]);
}

if ($action === 'leader_chat_messages') {
    if (!$chatTeacherLeaderOn || !nis_has_perm($teacher, 'can_message_leaders')) {
        nis_json_err('تم إغلاق التواصل مع القادة حالياً.', 403);
    }
    $leaderId = (int)($_GET['leader_id'] ?? 0);
    $stL = $pdo->prepare("SELECT id, full_name, username, permissions_json FROM edu_leaders WHERE id = ? AND is_active = 1 LIMIT 1");
    $stL->execute([$leaderId]);
    $lRow = $stL->fetch();
    $lp = $lRow ? nis_decode_permissions($lRow['permissions_json'] ?? '', 'leader') : [];
    if (!$lRow) nis_json_err('القائد غير موجود.', 404);
    if (empty($lp['can_message_teachers'])) nis_json_err('التواصل مع هذا القائد مغلق حالياً من المشرف العام.', 403);
    unset($lRow['permissions_json']);

    $stM = $pdo->prepare(
        "SELECT * FROM edu_messages
         WHERE channel = 'teacher_leader'
           AND ((sender_role = 'teacher' AND sender_id = :t1 AND receiver_role = 'leader' AND receiver_id = :l1)
             OR (sender_role = 'leader'  AND sender_id = :l2 AND receiver_role = 'teacher' AND receiver_id = :t2))
         ORDER BY created_at ASC LIMIT 150"
    );
    $stM->execute([':t1' => $tid, ':l1' => $leaderId, ':l2' => $leaderId, ':t2' => $tid]);
    $pdo->prepare("UPDATE edu_messages SET is_read = 1 WHERE channel = 'teacher_leader' AND sender_role = 'leader' AND sender_id = ? AND receiver_role = 'teacher' AND receiver_id = ?")
        ->execute([$leaderId, $tid]);
    $msgs = array_map('nis_decrypt_message_row', $stM->fetchAll());
    nis_json_ok(['leader' => $lRow, 'messages' => $msgs]);
}

if ($action === 'leader_chat_send') {
    nis_require_csrf('teacher');
    if (!$chatTeacherLeaderOn || !nis_has_perm($teacher, 'can_message_leaders')) {
        nis_json_err('تم إغلاق التواصل مع القادة لحسابك من قبل المشرف العام.', 403);
    }
    $in = nis_read_input();
    $leaderId = (int)($in['leader_id'] ?? 0);
    $body = trim(nis_str($in['body'] ?? ''));
    if ($leaderId <= 0 || $body === '') nis_json_err('يرجى اختيار القائد وكتابة الرسالة.');
    nis_enforce_chat_rate_limit($pdo, 'teacher_' . $tid);

    $stL = $pdo->prepare("SELECT id, full_name, permissions_json FROM edu_leaders WHERE id = ? AND is_active = 1 LIMIT 1");
    $stL->execute([$leaderId]);
    $lRow = $stL->fetch();
    $lp = $lRow ? nis_decode_permissions($lRow['permissions_json'] ?? '', 'leader') : [];
    if (!$lRow || empty($lp['can_message_teachers'])) {
        nis_json_err('التواصل مع هذا القائد مغلق حالياً من المشرف العام.', 403);
    }

    $pdo->prepare(
        "INSERT INTO edu_messages (channel, sender_role, sender_id, sender_name, receiver_role, receiver_id, receiver_name, body, is_broadcast, is_read, created_at)
         VALUES ('teacher_leader', 'teacher', :tid, :tn, 'leader', :lid, :ln, :b, 0, 0, :t)"
    )->execute([
        ':tid' => $tid, ':tn' => $teacher['full_name'], ':lid' => $leaderId,
        ':ln'  => $lRow['full_name'], ':b' => nis_encrypt_field(mb_substr($body, 0, 2000, 'UTF-8'), 'message'), ':t' => date('Y-m-d H:i:s'),
    ]);
    nis_json_ok(['id' => (int)$pdo->lastInsertId()]);
}

// ----------------------------------------------------------------------------
// Teacher <-> Colleague Teachers Chat (Peer-to-Peer, CEO Permission & Channel Gated)
// ----------------------------------------------------------------------------
if ($action === 'teacher_chat_list') {
    if (!$chatTeacherTeacherOn || !nis_has_perm($teacher, 'can_message_teachers')) {
        nis_json_err('تم إغلاق التواصل بين المدرسين حالياً من قبل المشرف العام.', 403);
    }
    $rows = $pdo->prepare(
        "SELECT t.id, t.username, t.full_name, t.specialty, t.permissions_json,
                (SELECT COUNT(*) FROM edu_messages m WHERE m.channel = 'teacher_teacher' AND m.sender_role = 'teacher' AND m.sender_id = t.id AND m.receiver_role = 'teacher' AND m.receiver_id = ? AND m.is_read = 0) AS unread
         FROM edu_teachers t
         WHERE t.is_active = 1 AND t.id != ?
         ORDER BY unread DESC, t.id ASC"
    );
    $rows->execute([$tid, $tid]);
    $peers = [];
    foreach ($rows->fetchAll() as $r) {
        $tp = nis_decode_permissions($r['permissions_json'] ?? '', 'teacher');
        if (!empty($tp['can_message_teachers'])) {
            unset($r['permissions_json']);
            $peers[] = $r;
        }
    }
    nis_json_ok(['teachers' => $peers]);
}

if ($action === 'teacher_chat_messages') {
    if (!$chatTeacherTeacherOn || !nis_has_perm($teacher, 'can_message_teachers')) {
        nis_json_err('تم إغلاق التواصل بين المدرسين حالياً.', 403);
    }
    $peerId = (int)($_GET['teacher_id'] ?? 0);
    if ($peerId <= 0 || $peerId === $tid) nis_json_err('معرف المدرس غير صالح.');
    $stP = $pdo->prepare("SELECT id, full_name, specialty, username, permissions_json FROM edu_teachers WHERE id = ? AND is_active = 1 LIMIT 1");
    $stP->execute([$peerId]);
    $pRow = $stP->fetch();
    $pp = $pRow ? nis_decode_permissions($pRow['permissions_json'] ?? '', 'teacher') : [];
    if (!$pRow) nis_json_err('المدرس غير موجود.', 404);
    if (empty($pp['can_message_teachers'])) nis_json_err('التواصل مع هذا المدرس غير مفتوح حالياً.', 403);
    unset($pRow['permissions_json']);

    $stM = $pdo->prepare(
        "SELECT * FROM edu_messages
         WHERE channel = 'teacher_teacher'
           AND ((sender_role = 'teacher' AND sender_id = :a1 AND receiver_role = 'teacher' AND receiver_id = :b1)
             OR (sender_role = 'teacher' AND sender_id = :b2 AND receiver_role = 'teacher' AND receiver_id = :a2))
         ORDER BY created_at ASC LIMIT 150"
    );
    $stM->execute([':a1' => $tid, ':b1' => $peerId, ':b2' => $peerId, ':a2' => $tid]);
    $pdo->prepare("UPDATE edu_messages SET is_read = 1 WHERE channel = 'teacher_teacher' AND sender_role = 'teacher' AND sender_id = ? AND receiver_role = 'teacher' AND receiver_id = ?")
        ->execute([$peerId, $tid]);
    $msgs = array_map('nis_decrypt_message_row', $stM->fetchAll());
    nis_json_ok(['teacher' => $pRow, 'messages' => $msgs]);
}

if ($action === 'teacher_chat_send') {
    nis_require_csrf('teacher');
    if (!$chatTeacherTeacherOn || !nis_has_perm($teacher, 'can_message_teachers')) {
        nis_json_err('تم إغلاق التواصل بين المدرسين حالياً من قبل المشرف العام.', 403);
    }
    $in = nis_read_input();
    $peerId = (int)($in['teacher_id'] ?? 0);
    $body = trim(nis_str($in['body'] ?? ''));
    if ($peerId <= 0 || $peerId === $tid || $body === '') nis_json_err('يرجى اختيار مدرس آخر وكتابة الرسالة.');
    nis_enforce_chat_rate_limit($pdo, 'teacher_' . $tid);

    $stP = $pdo->prepare("SELECT id, full_name, permissions_json FROM edu_teachers WHERE id = ? AND is_active = 1 LIMIT 1");
    $stP->execute([$peerId]);
    $pRow = $stP->fetch();
    $pp = $pRow ? nis_decode_permissions($pRow['permissions_json'] ?? '', 'teacher') : [];
    if (!$pRow || empty($pp['can_message_teachers'])) {
        nis_json_err('التواصل مع هذا المدرس غير مفتوح حالياً.', 403);
    }

    $pdo->prepare(
        "INSERT INTO edu_messages (channel, sender_role, sender_id, sender_name, receiver_role, receiver_id, receiver_name, body, is_broadcast, is_read, created_at)
         VALUES ('teacher_teacher', 'teacher', :sid, :sn, 'teacher', :rid, :rn, :b, 0, 0, :t)"
    )->execute([
        ':sid' => $tid, ':sn' => $teacher['full_name'], ':rid' => $peerId,
        ':rn'  => $pRow['full_name'], ':b' => nis_encrypt_field(mb_substr($body, 0, 2000, 'UTF-8'), 'message'), ':t' => date('Y-m-d H:i:s'),
    ]);
    nis_json_ok(['id' => (int)$pdo->lastInsertId()]);
}

// ----------------------------------------------------------------------------
// Teacher <-> CEO Private Chat (+ Broadcasts to Teachers)
// ----------------------------------------------------------------------------
if ($action === 'ceo_chat_messages') {
    $stM = $pdo->prepare(
        "SELECT * FROM edu_messages
         WHERE (channel = 'ceo_teacher' AND ((sender_role = 'teacher' AND sender_id = :t1) OR (receiver_role = 'teacher' AND receiver_id = :t2)))
            OR (is_broadcast = 1 AND receiver_role = 'teacher')
         ORDER BY created_at ASC LIMIT 150"
    );
    $stM->execute([':t1' => $tid, ':t2' => $tid]);
    $pdo->prepare("UPDATE edu_messages SET is_read = 1 WHERE channel = 'ceo_teacher' AND receiver_role = 'teacher' AND receiver_id = ?")->execute([$tid]);
    $msgs = array_map('nis_decrypt_message_row', $stM->fetchAll());
    nis_json_ok(['messages' => $msgs, 'can_send' => nis_has_perm($teacher, 'can_message_ceo')]);
}

if ($action === 'ceo_chat_send') {
    nis_require_csrf('teacher');
    if (!nis_has_perm($teacher, 'can_message_ceo')) {
        nis_json_err('تم إغلاق إرسال الرسائل للمشرف العام لهذا الحساب.', 403);
    }
    $in = nis_read_input();
    $body = trim(nis_str($in['body'] ?? ''));
    if ($body === '') nis_json_err('اكتب رسالتك للمشرف العام أولاً.');
    nis_enforce_chat_rate_limit($pdo, 'teacher_' . $tid);
    $pdo->prepare(
        "INSERT INTO edu_messages (channel, sender_role, sender_id, sender_name, receiver_role, receiver_id, receiver_name, body, is_broadcast, is_read, created_at)
         VALUES ('ceo_teacher', 'teacher', :tid, :tn, 'ceo', 0, 'CEO', :b, 0, 0, :t)"
    )->execute([':tid' => $tid, ':tn' => $teacher['full_name'], ':b' => nis_encrypt_field(mb_substr($body, 0, 2000, 'UTF-8'), 'message'), ':t' => date('Y-m-d H:i:s')]);
    nis_json_ok(['id' => (int)$pdo->lastInsertId()]);
}

// Shared Permission-Gated Operations
if ($action === 'curriculum') { nis_json_ok(nis_op_subject_curriculum($pdo, $teacher, (int)($_GET['subject_id'] ?? 0))); }
if ($action === 'save_section') { nis_require_csrf('teacher'); nis_json_ok(nis_op_save_section($pdo, $teacher, nis_read_input())); }
if ($action === 'save_lecture') { nis_require_csrf('teacher'); nis_json_ok(nis_op_save_lecture($pdo, $teacher, nis_read_input())); }
if ($action === 'upload_attachment') { nis_require_csrf('teacher'); nis_json_ok(nis_op_upload_attachment($pdo, $teacher)); }
if ($action === 'delete_attachment') { nis_require_csrf('teacher'); nis_op_delete_attachment($pdo, $teacher, (int)(nis_read_input()['id'] ?? 0)); nis_json_ok(); }
if ($action === 'comments') { nis_json_ok(['comments' => nis_op_list_comments($pdo, $teacher, nis_str($_GET['filter'] ?? 'all'), (int)($_GET['subject_id'] ?? 0))]); }
if ($action === 'reply_comment') { nis_require_csrf('teacher'); $in = nis_read_input(); nis_json_ok(nis_op_reply_comment($pdo, $teacher, (int)($in['parent_id'] ?? 0), nis_str($in['body'] ?? ''))); }
if ($action === 'moderate_comment') { nis_require_csrf('teacher'); $in = nis_read_input(); nis_op_moderate_comment($pdo, $teacher, (int)($in['comment_id'] ?? 0), nis_str($in['decision'] ?? ''), nis_str($in['reason'] ?? '')); nis_json_ok(); }
if ($action === 'quizzes') { nis_json_ok(['quizzes' => nis_op_list_quizzes($pdo, $teacher, (int)($_GET['subject_id'] ?? 0))]); }
if ($action === 'quiz_detail') { nis_json_ok(nis_op_quiz_detail($pdo, $teacher, (int)($_GET['quiz_id'] ?? 0))); }
if ($action === 'save_quiz') { nis_require_csrf('teacher'); nis_json_ok(nis_op_save_quiz($pdo, $teacher, nis_read_input())); }
if ($action === 'delete_quiz') { nis_require_csrf('teacher'); nis_op_delete_quiz($pdo, $teacher, (int)(nis_read_input()['id'] ?? 0)); nis_json_ok(); }
if ($action === 'save_question') { nis_require_csrf('teacher'); nis_json_ok(nis_op_save_question($pdo, $teacher, nis_read_input())); }
if ($action === 'delete_question') { nis_require_csrf('teacher'); nis_op_delete_question($pdo, $teacher, (int)(nis_read_input()['id'] ?? 0)); nis_json_ok(); }
if ($action === 'quiz_grades') { nis_json_ok(['grades' => nis_op_quiz_grades($pdo, $teacher, (int)($_GET['quiz_id'] ?? 0))]); }
if ($action === 'toggle_retake') { nis_require_csrf('teacher'); $in = nis_read_input(); nis_op_toggle_retake($pdo, $teacher, (int)($in['student_id'] ?? 0), (int)($in['quiz_id'] ?? 0), !empty($in['unlock'])); nis_json_ok(); }

nis_json_err('إجراء غير معروف.', 404);
