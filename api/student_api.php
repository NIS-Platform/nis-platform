<?php
/**
 * ============================================================================
 * منصة نظم المعلومات — Student Portal REST API
 * Handles student login (Name+Code+Group default NG), Udemy subjects/lectures,
 * sequential unlocking, watch progress, boolean-locked quizzes, profanity-filtered
 * comments (with open edits + revision history + CEO deletion requests),
 * student history, and direct Student <-> Group Leader messaging.
 * ============================================================================
 */

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/geo_vpn_guard.php';
require_once dirname(__DIR__) . '/includes/arabic_matcher.php';
require_once dirname(__DIR__) . '/includes/profanity_filter.php';

nis_start_session();
nis_enforce_portal_seal('student', true);
$pdo = nis_db();
nis_enforce_egypt_only($pdo, true, false, 'student');
$action = nis_str($_GET['action'] ?? ($_POST['action'] ?? ''));
nis_register_sync_auto_bump($pdo, $action, ['login', 'logout', 'save_progress'], ['post_comment', 'edit_comment', 'request_delete_comment', 'leader_chat_send', 'teacher_chat_send', 'submit_quiz']);

// Emergency Maintenance Mode Guard (blocks student API cleanly)
$globalSettings = nis_get_settings($pdo);
if (($globalSettings['maintenance_mode'] ?? '0') === '1') {
    nis_json_err(
        $globalSettings['maintenance_message'] ?? 'المنصة قيد التحديث والصيانة المؤقتة. سنعود قريباً.',
        503,
        ['maintenance' => true]
    );
}

// Helper: compute lecture lock state for a student inside a subject
function nis_student_curriculum(PDO $pdo, int $studentId, int $subjectId): array {
    $stSub = $pdo->prepare("SELECT * FROM edu_subjects WHERE id = ? AND is_published = 1 LIMIT 1");
    $stSub->execute([$subjectId]);
    $subject = $stSub->fetch();
    if (!$subject) nis_json_err('المادة غير متاحة حالياً أو قيد المراجعة.', 404);

    $stSec = $pdo->prepare("SELECT * FROM edu_sections WHERE subject_id = ? AND is_published = 1 ORDER BY sort_order, id");
    $stSec->execute([$subjectId]);
    $sections = $stSec->fetchAll();

    $secIds = array_map(fn($s) => (int)$s['id'], $sections);
    $allLectures = [];
    if ($secIds) {
        $in = implode(',', array_fill(0, count($secIds), '?'));
        $stLec = $pdo->prepare("SELECT * FROM edu_lectures WHERE section_id IN ($in) AND is_published = 1 ORDER BY sort_order, id");
        $stLec->execute($secIds);
        $rawLecs = $stLec->fetchAll();
        // Order strictly by section order then lecture order
        $bySec = [];
        foreach ($rawLecs as $l) {
            if (function_exists('nis_decrypt_lecture_row')) $l = nis_decrypt_lecture_row($l);
            $bySec[(int)$l['section_id']][] = $l;
        }
        foreach ($sections as $sec) {
            foreach (($bySec[(int)$sec['id']] ?? []) as $l) {
                $allLectures[] = $l;
            }
        }
    }

    // Load student watch progress for this subject's lectures
    $lecIds = array_map(fn($l) => (int)$l['id'], $allLectures);
    $progressMap = [];
    $attCounts = [];
    $quizMap = [];
    if ($lecIds) {
        $in = implode(',', array_fill(0, count($lecIds), '?'));
        $stWp = $pdo->prepare("SELECT * FROM edu_watch_progress WHERE student_id = ? AND lecture_id IN ($in)");
        $stWp->execute(array_merge([$studentId], $lecIds));
        foreach ($stWp->fetchAll() as $wp) {
            $progressMap[(int)$wp['lecture_id']] = $wp;
        }
        $stAc = $pdo->prepare("SELECT lecture_id, COUNT(*) AS cnt FROM edu_attachments WHERE lecture_id IN ($in) GROUP BY lecture_id");
        $stAc->execute($lecIds);
        foreach ($stAc->fetchAll() as $ac) {
            $attCounts[(int)$ac['lecture_id']] = (int)$ac['cnt'];
        }
    }

    // Load subject quizzes + boolean lock states
    $stQz = $pdo->prepare(
        "SELECT q.*,
                (SELECT COUNT(*) FROM edu_quiz_questions qq WHERE qq.quiz_id = q.id) AS question_count,
                COALESCE(ql.is_taken, 0) AS is_taken,
                COALESCE(ql.retake_unlocked, 0) AS retake_unlocked,
                COALESCE(ql.attempts_count, 0) AS attempts_count,
                (SELECT qa.percent FROM edu_quiz_attempts qa WHERE qa.quiz_id = q.id AND qa.student_id = :sid1 ORDER BY qa.id DESC LIMIT 1) AS last_percent,
                (SELECT qa.passed  FROM edu_quiz_attempts qa WHERE qa.quiz_id = q.id AND qa.student_id = :sid2 ORDER BY qa.id DESC LIMIT 1) AS last_passed
         FROM edu_quizzes q
         LEFT JOIN edu_quiz_locks ql ON ql.quiz_id = q.id AND ql.student_id = :sid3
         WHERE q.subject_id = :sub AND q.is_published = 1
         ORDER BY q.id ASC"
    );
    $stQz->execute([':sid1' => $studentId, ':sid2' => $studentId, ':sid3' => $studentId, ':sub' => $subjectId]);
    $quizzes = $stQz->fetchAll();
    foreach ($quizzes as $qz) {
        if (!empty($qz['lecture_id'])) {
            $quizMap[(int)$qz['lecture_id']][] = $qz;
        }
    }

    // Determine sequential lock state across all lectures in order
    $freeNav = !empty($subject['free_navigation']);
    $prevDone = true;
    $completedCount = 0;
    $lecEnrichedBySec = [];

    foreach ($allLectures as $idx => $lec) {
        $lid = (int)$lec['id'];
        $wp = $progressMap[$lid] ?? null;
        $isCompleted = !empty($wp['is_completed']);
        if ($isCompleted) $completedCount++;

        $isUnlocked = ($idx === 0) || $freeNav || !empty($lec['free_access']) || $prevDone || $isCompleted;

        // If lecture has an attached quiz that wasn't passed yet, lecture completion still controls next unlock
        $lecItem = [
            'id'               => $lid,
            'section_id'       => (int)$lec['section_id'],
            'title'            => $lec['title'],
            'description'      => $lec['description'],
            'duration_label'   => $lec['duration_label'],
            'free_access'      => (int)$lec['free_access'],
            'sort_order'       => (int)$lec['sort_order'],
            'is_unlocked'      => $isUnlocked,
            'is_completed'     => $isCompleted,
            'last_position_sec'=> (int)($wp['last_position_sec'] ?? 0),
            'attachment_count' => $attCounts[$lid] ?? 0,
            'quizzes'          => $quizMap[$lid] ?? [],
        ];
        $lecEnrichedBySec[(int)$lec['section_id']][] = $lecItem;
        $prevDone = $isCompleted;
    }

    foreach ($sections as &$sec) {
        $sec['lectures'] = $lecEnrichedBySec[(int)$sec['id']] ?? [];
    }
    unset($sec);

    $subjectQuizzes = array_values(array_filter($quizzes, fn($q) => empty($q['lecture_id'])));

    return [
        'subject'         => $subject,
        'sections'        => $sections,
        'subject_quizzes' => $subjectQuizzes,
        'stats'           => [
            'total_lectures'     => count($allLectures),
            'completed_lectures' => $completedCount,
            'progress_percent'   => count($allLectures) > 0 ? (int)round(($completedCount / count($allLectures)) * 100) : 0,
        ],
    ];
}

// ============================================================================
// Public Bootstrap (No staff/portal URLs EVER leaked here!)
// ============================================================================
if ($action === 'bootstrap') {
    $settings = nis_get_settings($pdo);
    $groups = $pdo->query("SELECT id, group_code, group_name, is_default FROM edu_groups WHERE is_active = 1 ORDER BY is_default DESC, id ASC")->fetchAll();
    $student = nis_current_student($pdo);
    $csrf = nis_csrf_token('student');
    nis_session_readonly_release();

    nis_json_ok([
        'csrf'     => $csrf,
        'sync_rev' => nis_sync_rev_get($pdo),
        'platform' => [
            'name_ar'              => $settings['platform_name_ar'] ?? 'منصة نظم المعلومات',
            'name_en'              => $settings['platform_name_en'] ?? 'NIS Learning Platform',
            'tagline'              => $settings['platform_tagline'] ?? '',
            'default_theme'        => $settings['default_theme'] ?? 'bright-classroom',
            'extension_guard_mode' => $settings['extension_guard_mode'] ?? 'strict',
            'chat_leader_student'  => ($settings['chat_leader_student_enabled'] ?? '1') === '1',
            'chat_teacher_student' => ($settings['chat_teacher_student_enabled'] ?? '1') === '1',
        ],
        'groups'   => $groups,
        'student'  => $student ? [
            'id'           => (int)$student['id'],
            'full_name'    => $student['full_name'],
            'student_code' => $student['student_code'],
            'group_id'     => $student['group_id'] ? (int)$student['group_id'] : null,
            'group_code'   => $student['group_code'] ?? 'NG',
            'group_name'   => $student['group_name'] ?? 'NG — No Group',
            'group_locked' => (!empty($student['group_id']) && (int)($student['group_is_default'] ?? 1) === 0),
            'status'       => $student['status'],
            'strike_count' => (int)$student['strike_count'],
        ] : null,
    ]);
}

if ($action === 'sync_check') {
    $st = nis_current_student($pdo);
    $unreadCnt = 0;
    if ($st) {
        $uStmt = $pdo->prepare("SELECT COUNT(*) FROM edu_messages WHERE receiver_role = 'student' AND receiver_id = ? AND is_broadcast = 0 AND is_read = 0");
        $uStmt->execute([(int)$st['id']]);
        $unreadCnt = (int)$uStmt->fetchColumn();
    }
    nis_session_readonly_release();
    nis_json_ok([
        'rev'             => nis_sync_rev_get($pdo),
        'authenticated'   => $st !== null,
        'unread_messages' => $unreadCnt,
        'platform'        => [
            'name_ar'              => $globalSettings['platform_name_ar'] ?? 'منصة نظم المعلومات',
            'name_en'              => $globalSettings['platform_name_en'] ?? 'NIS Learning Platform',
            'extension_guard_mode' => $globalSettings['extension_guard_mode'] ?? 'strict',
            'chat_leader_student'  => ($globalSettings['chat_leader_student_enabled'] ?? '1') === '1',
            'chat_teacher_student' => ($globalSettings['chat_teacher_student_enabled'] ?? '1') === '1',
        ],
        'student' => $st ? [
            'id'           => (int)$st['id'],
            'full_name'    => $st['full_name'],
            'student_code' => $st['student_code'],
            'group_id'     => $st['group_id'] ? (int)$st['group_id'] : null,
            'group_code'   => $st['group_code'] ?? 'NG',
            'group_name'   => $st['group_name'] ?? 'NG — No Group',
            'group_locked' => (!empty($st['group_id']) && (int)($st['group_is_default'] ?? 1) === 0),
            'status'       => $st['status'],
            'strike_count' => (int)$st['strike_count'],
        ] : null,
    ]);
}

// ============================================================================
// Student Login (Rate-Limited + Strict One-Time Permanent Non-Default Group Lock)
// ============================================================================
if ($action === 'login') {
    nis_require_csrf('student');
    global $LOGIN_MAX_ATTEMPTS, $LOGIN_WINDOW_SEC;
    $rlKey = 'login_student_' . nis_client_ip();
    $rl = nis_rate_limit_check($pdo, $rlKey, (int)$LOGIN_MAX_ATTEMPTS, (int)$LOGIN_WINDOW_SEC);
    if ($rl['blocked']) {
        $mins = max(1, (int)ceil($rl['retry_after'] / 60));
        nis_json_err("تم تجاوز الحد المسموح لمحاولات الدخول الخاطئة. يرجى الانتظار {$mins} دقيقة ثم المحاولة مجدداً.", 429);
    }

    $in = nis_read_input();
    $name = mb_substr(trim(nis_str($in['full_name'] ?? '')), 0, 180, 'UTF-8');
    $code = mb_substr(trim(nis_str($in['student_code'] ?? '')), 0, 40, 'UTF-8');
    $groupId  = (int)($in['group_id'] ?? 0);
    $deviceFp = trim(nis_str($in['device_fp'] ?? ''));
    $hwId     = trim(nis_str($in['hw_id'] ?? ''));
    $hwSum    = trim(nis_str($in['hw_summary'] ?? ''));

    if ($name === '' || $code === '') {
        nis_json_err('يرجى إدخال الاسم والكود الجامعي بشكل صحيح.');
    }

    $student = nis_match_student_db($pdo, $name, $code);
    if (!$student) {
        nis_rate_limit_hit($pdo, $rlKey, (int)$LOGIN_WINDOW_SEC);
        nis_json_err('الاسم أو الكود غير متطابق مع كشف الطلاب المسجل. تأكد من كتابة اسمك الرباعي أو الخماسي كما في الكشف مع كودك الصحيح.', 401);
    }

    if ($student['status'] === 'banned') {
        $reason = $student['ban_reason'] !== '' ? (' السبب: ' . $student['ban_reason']) : '';
        nis_json_err('تم إيقاف هذا الحساب من قبل إدارة المنصة.' . $reason, 403);
    }

    nis_rate_limit_clear($pdo, $rlKey);

    // STRICT ONE-TIME GROUP LOCK:
    // If student already belongs to a non-default group (is_default == 0), NEVER allow changing it!
    $existingGroupId = $student['group_id'] ? (int)$student['group_id'] : 0;
    $alreadyLocked   = ($existingGroupId > 0) && ((int)($student['group_is_default'] ?? 1) === 0);
    $finalGroupId    = $existingGroupId ?: null;
    $groupLockNotice = '';

    if ($alreadyLocked) {
        if ($groupId > 0 && $groupId !== $existingGroupId) {
            $groupLockNotice = 'مجموعتك مثبتة بالفعل (' . ($student['group_code'] ?? '') . ') ولا يمكن تغييرها إلا عبر المشرف العام.';
        }
    } else {
        if ($groupId > 0) {
            $gCheck = $pdo->prepare("SELECT id, group_code, group_name, is_default FROM edu_groups WHERE id = ? AND is_active = 1");
            $gCheck->execute([$groupId]);
            $gRow = $gCheck->fetch();
            if ($gRow) {
                $finalGroupId = (int)$gRow['id'];
                $student['group_code'] = $gRow['group_code'];
                $student['group_name'] = $gRow['group_name'];
                $alreadyLocked = ((int)$gRow['is_default'] === 0);
            }
        }
        if (!$finalGroupId) {
            $ngRow = $pdo->query("SELECT id, group_code, group_name FROM edu_groups WHERE is_default = 1 OR group_code = 'NG' ORDER BY is_default DESC LIMIT 1")->fetch();
            if ($ngRow) {
                $finalGroupId = (int)$ngRow['id'];
                $student['group_code'] = $ngRow['group_code'];
                $student['group_name'] = $ngRow['group_name'];
            }
        }
    }

    $now = date('Y-m-d H:i:s');
    $pdo->prepare("UPDATE edu_students SET group_id = :gid, last_login_at = :t WHERE id = :id")
        ->execute([':gid' => $finalGroupId, ':t' => $now, ':id' => (int)$student['id']]);

    nis_track_student_device($pdo, (int)$student['id'], $deviceFp, $hwId, $hwSum);
    nis_audit($pdo, 'student', (int)$student['id'], $student['full_name'], 'student_login', 'student', (int)$student['id'], ['code' => $student['student_code'], 'group' => $student['group_code'] ?? 'NG', 'group_locked' => $alreadyLocked]);

    $newCsrf = nis_rotate_session('student');
    $_SESSION['nis_student'] = [
        'id'    => (int)$student['id'],
        'code'  => $student['student_code'],
        'epoch' => (string)(nis_get_settings($pdo)['epoch_student'] ?? '1'),
    ];

    nis_json_ok([
        'csrf'              => $newCsrf,
        'group_lock_notice' => $groupLockNotice,
        'student' => [
            'id'           => (int)$student['id'],
            'full_name'    => $student['full_name'],
            'student_code' => $student['student_code'],
            'group_id'     => $finalGroupId,
            'group_code'   => $student['group_code'] ?? 'NG',
            'group_name'   => $student['group_name'] ?? 'NG — No Group',
            'group_locked' => $alreadyLocked,
            'status'       => $student['status'],
            'strike_count' => (int)$student['strike_count'],
        ],
    ]);
}

if ($action === 'logout') {
    nis_require_csrf('student');
    unset($_SESSION['nis_student']);
    nis_json_ok(['csrf' => nis_invalidate_csrf('student')]);
}

// Client-side extension & capture telemetry alert (rate-limited, logs to edu_security_events)
if ($action === 'security_alert') {
    nis_require_csrf('student');
    $rlKey = 'sec_alert_' . nis_client_ip();
    $rl = nis_rate_limit_check($pdo, $rlKey, 5, 60);
    if (!empty($rl['blocked'])) {
        nis_json_ok(['recorded' => false]);
    }
    nis_rate_limit_hit($pdo, $rlKey, 60);
    $stCur = nis_current_student($pdo);
    $in = nis_read_input();
    $kind = mb_substr(trim(nis_str($in['kind'] ?? 'extension_blocked')), 0, 40, 'UTF-8');
    $reason = mb_substr(trim(nis_str($in['reason'] ?? '')), 0, 180, 'UTF-8');
    $hwId = nis_str($in['hw_id'] ?? '');
    $actor = $stCur ? ($stCur['student_code'] . ' • ' . $stCur['full_name']) : 'Student Portal Visitor';
    nis_log_security_event($pdo, $kind ?: 'extension_blocked', 'student', 'warn', $actor, ['reason' => $reason], $hwId);
    nis_json_ok(['recorded' => true]);
}

// All actions below require authenticated student
$student = nis_require_student($pdo);
$sid = (int)$student['id'];
if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'GET') {
    nis_session_readonly_release();
}

// ============================================================================
// Subjects List (Published Subjects Only)
// ============================================================================
if ($action === 'subjects') {
    $st = $pdo->prepare(
        "SELECT sub.*,
                (SELECT COUNT(*) FROM edu_sections sec WHERE sec.subject_id = sub.id AND sec.is_published = 1) AS section_count,
                (SELECT COUNT(*) FROM edu_lectures l JOIN edu_sections sec2 ON sec2.id = l.section_id WHERE sec2.subject_id = sub.id AND sec2.is_published = 1 AND l.is_published = 1) AS lecture_count,
                (SELECT COUNT(*) FROM edu_watch_progress wp JOIN edu_lectures l2 ON l2.id = wp.lecture_id JOIN edu_sections sec3 ON sec3.id = l2.section_id WHERE sec3.subject_id = sub.id AND wp.student_id = :sid AND wp.is_completed = 1) AS completed_count,
                (SELECT COUNT(*) FROM edu_quizzes q WHERE q.subject_id = sub.id AND q.is_published = 1) AS quiz_count
         FROM edu_subjects sub
         WHERE sub.is_published = 1
         ORDER BY sub.sort_order ASC, sub.id ASC"
    );
    $st->execute([':sid' => $sid]);
    $subjects = $st->fetchAll();

    // Check direct unread messages from group leader / permitted teachers
    $unread = $pdo->prepare(
        "SELECT COUNT(*) FROM edu_messages
         WHERE receiver_role = 'student' AND receiver_id = :sid AND is_broadcast = 0 AND is_read = 0"
    );
    $unread->execute([':sid' => $sid]);

    // Student Analytics Hub (Subject Mastery + Quiz Score Trend + Pass Rate)
    $totLecs = 0;
    $doneLecs = 0;
    $mastery = [];
    foreach ($subjects as $subRow) {
        $lc = (int)($subRow['lecture_count'] ?? 0);
        $dc = (int)($subRow['completed_count'] ?? 0);
        $totLecs += $lc;
        $doneLecs += $dc;
        $mastery[] = [
            'label' => mb_substr((string)($subRow['code_tag'] ?: $subRow['title']), 0, 14, 'UTF-8'),
            'title' => (string)$subRow['title'],
            'value' => $lc > 0 ? (int)round(($dc / $lc) * 100) : 0,
            'done'  => $dc,
            'total' => $lc,
        ];
    }

    $stAt = $pdo->prepare(
        "SELECT qa.percent, qa.passed, q.title
         FROM edu_quiz_attempts qa
         JOIN edu_quizzes q ON q.id = qa.quiz_id
         WHERE qa.student_id = ?
         ORDER BY qa.id DESC LIMIT 12"
    );
    $stAt->execute([$sid]);
    $attRows = array_reverse($stAt->fetchAll());
    $passedCnt = 0;
    $sumPct = 0;
    $trend = [];
    foreach ($attRows as $ar) {
        $pct = (int)$ar['percent'];
        if (!empty($ar['passed'])) $passedCnt++;
        $sumPct += $pct;
        $trend[] = [
            'label'  => mb_substr((string)$ar['title'], 0, 14, 'UTF-8'),
            'value'  => $pct,
            'passed' => !empty($ar['passed']),
        ];
    }

    nis_json_ok([
        'subjects'        => $subjects,
        'unread_messages' => (int)$unread->fetchColumn(),
        'analytics'       => [
            'total_lectures'     => $totLecs,
            'completed_lectures' => $doneLecs,
            'progress_percent'   => $totLecs > 0 ? (int)round(($doneLecs / $totLecs) * 100) : 0,
            'quizzes_taken'      => count($attRows),
            'quizzes_passed'     => $passedCnt,
            'avg_score'          => count($attRows) > 0 ? (int)round($sumPct / count($attRows)) : 0,
            'subject_mastery'    => array_slice($mastery, 0, 8),
            'quiz_trend'         => $trend,
        ],
    ]);
}

// ============================================================================
// Subject Curriculum Detail (Udemy Tree with Sequential Gate)
// ============================================================================
if ($action === 'subject_detail') {
    $subjectId = (int)($_GET['subject_id'] ?? 0);
    if ($subjectId <= 0) nis_json_err('معرف المادة غير صالح.');
    nis_json_ok(nis_student_curriculum($pdo, $sid, $subjectId));
}

// ============================================================================
// Lecture Full Detail (Video, Notes, Attachments + Inline TXT, Comments, Quizzes)
// ============================================================================
if ($action === 'lecture_detail') {
    $lectureId = (int)($_GET['lecture_id'] ?? 0);
    if ($lectureId <= 0) nis_json_err('معرف المحاضرة غير صالح.');

    $st = $pdo->prepare(
        "SELECT l.*, sec.title AS section_title, sec.subject_id, sub.title AS subject_title, sub.is_published AS sub_pub
         FROM edu_lectures l
         JOIN edu_sections sec ON sec.id = l.section_id
         JOIN edu_subjects sub ON sub.id = sec.subject_id
         WHERE l.id = ? AND l.is_published = 1 AND sec.is_published = 1 AND sub.is_published = 1
         LIMIT 1"
    );
    $st->execute([$lectureId]);
    $lec = $st->fetch();
    if (!$lec) nis_json_err('المحاضرة غير موجودة أو غير متاحة.', 404);
    if (function_exists('nis_decrypt_lecture_row')) $lec = nis_decrypt_lecture_row($lec);

    // Enforce sequential gate server-side so URL guessing cannot bypass lock!
    $curr = nis_student_curriculum($pdo, $sid, (int)$lec['subject_id']);
    $isUnlocked = false;
    $lecProgress = null;
    foreach ($curr['sections'] as $sec) {
        foreach ($sec['lectures'] as $item) {
            if ((int)$item['id'] === $lectureId) {
                $isUnlocked = !empty($item['is_unlocked']);
                $lecProgress = $item;
                break 2;
            }
        }
    }
    if (!$isUnlocked) {
        nis_json_err('هذه المحاضرة مقفولة حالياً. يجب إنهاء المحاضرة السابقة أولاً (أو انتظار تفعيل التنقل الحر من المشرف العام).', 403);
    }

    // Attachments (include inline TXT preview text up to 64KB!)
    $stAtt = $pdo->prepare("SELECT * FROM edu_attachments WHERE lecture_id = ? ORDER BY id ASC");
    $stAtt->execute([$lectureId]);
    $attachments = $stAtt->fetchAll();
    foreach ($attachments as &$att) {
        $att['view_url'] = 'download.php?id=' . (int)$att['id'] . '&inline=1';
        $att['download_url'] = 'download.php?id=' . (int)$att['id'];
        if ($att['file_kind'] === 'txt') {
            $fullPath = NIS_UPLOADS_DIR . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $att['stored_path']);
            $att['txt_preview'] = is_file($fullPath) ? mb_substr((string)@file_get_contents($fullPath), 0, 65536, 'UTF-8') : '';
        }
    }
    unset($att);

    // Visible comments + student's own pending comments + replies
    $stCom = $pdo->prepare(
        "SELECT c.*, s.student_code
         FROM edu_comments c
         LEFT JOIN edu_students s ON s.id = c.student_id
         WHERE c.lecture_id = :lid AND c.parent_id IS NULL
           AND (c.status = 'visible' OR (c.status = 'pending' AND c.student_id = :sid))
         ORDER BY c.is_pinned DESC, c.created_at DESC
         LIMIT 150"
    );
    $stCom->execute([':lid' => $lectureId, ':sid' => $sid]);
    $comments = $stCom->fetchAll();

    if ($comments) {
        $cIds = array_map(fn($x) => (int)$x['id'], $comments);
        $in = implode(',', array_fill(0, count($cIds), '?'));
        $stRep = $pdo->prepare("SELECT * FROM edu_comments WHERE parent_id IN ($in) AND status = 'visible' ORDER BY created_at ASC");
        $stRep->execute($cIds);
        $repMap = [];
        foreach ($stRep->fetchAll() as $r) {
            if (function_exists('nis_decrypt_comment_row')) $r = nis_decrypt_comment_row($r);
            $repMap[(int)$r['parent_id']][] = $r;
        }
        foreach ($comments as &$c) {
            if (function_exists('nis_decrypt_comment_row')) $c = nis_decrypt_comment_row($c);
            $c['is_mine'] = ((int)($c['student_id'] ?? 0) === $sid && $c['author_role'] === 'student');
            $c['replies'] = $repMap[(int)$c['id']] ?? [];
        }
        unset($c);
    }

    // Lecture quizzes
    $stQz = $pdo->prepare(
        "SELECT q.*,
                (SELECT COUNT(*) FROM edu_quiz_questions qq WHERE qq.quiz_id = q.id) AS question_count,
                COALESCE(ql.is_taken, 0) AS is_taken,
                COALESCE(ql.retake_unlocked, 0) AS retake_unlocked,
                COALESCE(ql.attempts_count, 0) AS attempts_count,
                (SELECT qa.score FROM edu_quiz_attempts qa WHERE qa.quiz_id = q.id AND qa.student_id = :s1 ORDER BY qa.id DESC LIMIT 1) AS last_score,
                (SELECT qa.total_questions FROM edu_quiz_attempts qa WHERE qa.quiz_id = q.id AND qa.student_id = :s2 ORDER BY qa.id DESC LIMIT 1) AS last_total,
                (SELECT qa.percent FROM edu_quiz_attempts qa WHERE qa.quiz_id = q.id AND qa.student_id = :s3 ORDER BY qa.id DESC LIMIT 1) AS last_percent,
                (SELECT qa.passed  FROM edu_quiz_attempts qa WHERE qa.quiz_id = q.id AND qa.student_id = :s4 ORDER BY qa.id DESC LIMIT 1) AS last_passed
         FROM edu_quizzes q
         LEFT JOIN edu_quiz_locks ql ON ql.quiz_id = q.id AND ql.student_id = :s5
         WHERE q.lecture_id = :lid AND q.is_published = 1
         ORDER BY q.id ASC"
    );
    $stQz->execute([':s1' => $sid, ':s2' => $sid, ':s3' => $sid, ':s4' => $sid, ':s5' => $sid, ':lid' => $lectureId]);
    $quizzes = $stQz->fetchAll();

    $settings = nis_get_settings($pdo);
    $effectiveCommentMode = ($lec['comments_mode'] === 'default') ? ($settings['comment_mode'] ?? 'instant') : $lec['comments_mode'];

    nis_json_ok([
        'lecture'       => $lec,
        'progress'      => $lecProgress,
        'attachments'   => $attachments,
        'comments'      => $comments,
        'comments_mode' => $effectiveCommentMode,
        'quizzes'       => $quizzes,
    ]);
}

// ============================================================================
// Save Watch Progress & Mark Lecture Completed (IDOR / Sequence-Bypass Hardened)
// ============================================================================
if ($action === 'save_progress') {
    nis_require_csrf('student');
    $in = nis_read_input();
    $lectureId = nis_int($in['lecture_id'] ?? 0, 0, 2147483647);
    $posSec    = nis_int($in['position_sec'] ?? 0, 0, 86400);
    $durSec    = nis_int($in['duration_sec'] ?? 0, 0, 86400);
    $completed = !empty($in['mark_completed']) ? 1 : 0;

    if ($lectureId <= 0) nis_json_err('محاضرة غير صالحة.');
    if (!nis_student_can_access_lecture($pdo, $sid, $lectureId)) {
        nis_json_err('لا يمكن تسجيل التقدم على محاضرة مقفولة أو غير مفتوحة.', 403);
    }
    $now = date('Y-m-d H:i:s');

    // Auto-heal blank or placeholder lecture duration from real YouTube duration
    if ($durSec > 0) {
        $fmtDur = nis_format_duration_sec($durSec);
        if ($fmtDur !== '') {
            $pdo->prepare("UPDATE edu_lectures SET duration_label = ? WHERE id = ? AND (duration_label = '' OR duration_label = '--:--')")->execute([$fmtDur, $lectureId]);
        }
    }

    $pdo->prepare(
        "INSERT INTO edu_watch_progress (student_id, lecture_id, last_position_sec, max_watched_sec, is_completed, completed_at, updated_at)
         VALUES (:sid, :lid, :pos, :maxw, :comp, :cat, :up)
         ON DUPLICATE KEY UPDATE
           last_position_sec = VALUES(last_position_sec),
           max_watched_sec   = GREATEST(max_watched_sec, VALUES(max_watched_sec)),
           is_completed      = GREATEST(is_completed, VALUES(is_completed)),
           completed_at      = IF(completed_at IS NULL AND VALUES(is_completed) = 1, VALUES(completed_at), completed_at),
           updated_at        = VALUES(updated_at)"
    )->execute([
        ':sid'  => $sid,
        ':lid'  => $lectureId,
        ':pos'  => $posSec,
        ':maxw' => $posSec,
        ':comp' => $completed,
        ':cat'  => $completed ? $now : null,
        ':up'   => $now,
    ]);

    nis_json_ok(['completed' => (bool)$completed]);
}

// ============================================================================
// Strict Boolean-Locked Quiz: Start & Submit (is_taken = 1 locks until CEO unlocks!)
// ============================================================================
if ($action === 'start_quiz') {
    nis_require_csrf('student');
    $in = nis_read_input();
    $quizId = (int)($in['quiz_id'] ?? 0);
    if ($quizId <= 0) nis_json_err('معرف الاختبار غير صالح.');

    $stQ = $pdo->prepare(
        "SELECT q.*
         FROM edu_quizzes q
         JOIN edu_subjects sub ON sub.id = q.subject_id
         WHERE q.id = ? AND q.is_published = 1 AND sub.is_published = 1
         LIMIT 1"
    );
    $stQ->execute([$quizId]);
    $quiz = $stQ->fetch();
    if (!$quiz) nis_json_err('الاختبار غير متاح.', 404);
    if (!empty($quiz['section_id'])) {
        $stSecPub = $pdo->prepare("SELECT is_published FROM edu_sections WHERE id = ? LIMIT 1");
        $stSecPub->execute([(int)$quiz['section_id']]);
        if ((int)$stSecPub->fetchColumn() !== 1) {
            nis_json_err('هذا القسم غير مفتوح حالياً.', 403);
        }
    }
    if (!empty($quiz['lecture_id']) && !nis_student_can_access_lecture($pdo, $sid, (int)$quiz['lecture_id'])) {
        nis_json_err('يجب فتح المحاضرة المرتبطة بهذا الاختبار أولاً.', 403);
    }

    // Check strict boolean lock
    $stL = $pdo->prepare("SELECT * FROM edu_quiz_locks WHERE student_id = ? AND quiz_id = ? LIMIT 1");
    $stL->execute([$sid, $quizId]);
    $lock = $stL->fetch();
    if ($lock && (int)$lock['is_taken'] === 1 && (int)$lock['retake_unlocked'] === 0) {
        // Return last attempt review instead of allowing retake
        $stLast = $pdo->prepare("SELECT * FROM edu_quiz_attempts WHERE student_id = ? AND quiz_id = ? ORDER BY id DESC LIMIT 1");
        $stLast->execute([$sid, $quizId]);
        $lastAttempt = $stLast->fetch();
        nis_json_err(
            'لقد قمت بأداء هذا الاختبار مسبقاً (مغلق بقفل المرة الواحدة). لا يمكن إعادته إلا بعد فتح الإعادة من المشرف العام.',
            403,
            [
                'locked'       => true,
                'last_attempt' => $lastAttempt ? [
                    'score'           => (int)$lastAttempt['score'],
                    'total_questions' => (int)$lastAttempt['total_questions'],
                    'percent'         => (int)$lastAttempt['percent'],
                    'passed'          => (bool)$lastAttempt['passed'],
                    'submitted_at'    => $lastAttempt['submitted_at'],
                    'show_answers'    => (bool)$quiz['show_answers'],
                    'review'          => !empty($quiz['show_answers']) ? (json_decode(nis_decrypt_field((string)$lastAttempt['frozen_snapshot_json'], 'attempt'), true) ?: []) : [],
                    'answers'         => json_decode(nis_decrypt_field((string)$lastAttempt['answers_json'], 'attempt'), true) ?: [],
                ] : null,
            ]
        );
    }

    $stQs = $pdo->prepare("SELECT * FROM edu_quiz_questions WHERE quiz_id = ? ORDER BY sort_order, id");
    $stQs->execute([$quizId]);
    $questions = $stQs->fetchAll();
    if (empty($questions)) nis_json_err('لا توجد أسئلة مضافة لهذا الاختبار بعد.');

    // Freeze question snapshot in PHP session so edits by teachers mid-exam NEVER corrupt grading!
    $snapshot = [];
    $publicQuestions = [];
    foreach ($questions as $q) {
        if (function_exists('nis_decrypt_question_row')) $q = nis_decrypt_question_row($q);
        $opts = json_decode((string)$q['options_json'], true) ?: [];
        $imgUrl = !empty($q['question_image']) ? ('download.php?qimg=' . urlencode($q['question_image'])) : '';
        $snapshot[] = [
            'id'            => (int)$q['id'],
            'question_type' => $q['question_type'],
            'question_text' => $q['question_text'],
            'question_image'=> $imgUrl,
            'options'       => $opts,
            'correct_index' => (int)$q['correct_index'],
            'explanation'   => $q['explanation'],
        ];
        $publicQuestions[] = [
            'id'            => (int)$q['id'],
            'question_type' => $q['question_type'],
            'question_text' => $q['question_text'],
            'question_image'=> $imgUrl,
            'options'       => $opts,
        ];
    }

    $token = bin2hex(random_bytes(16));
    // Prune expired (>6h) runs and cap active quiz runs per session to 3 (anti-Session-Bloat DoS)
    $existingRuns = (isset($_SESSION['nis_quiz_run']) && is_array($_SESSION['nis_quiz_run'])) ? $_SESSION['nis_quiz_run'] : [];
    $nowTs = time();
    $existingRuns = array_filter($existingRuns, fn($r) => is_array($r) && ($nowTs - (int)($r['started_at'] ?? 0)) < 21600);
    if (count($existingRuns) >= 3) {
        $existingRuns = array_slice($existingRuns, -2, null, true);
    }
    $existingRuns[$token] = [
        'quiz_id'    => $quizId,
        'student_id' => $sid,
        'started_at' => $nowTs,
        'snapshot'   => $snapshot,
    ];
    $_SESSION['nis_quiz_run'] = $existingRuns;

    nis_json_ok([
        'run_token' => $token,
        'quiz'      => [
            'id'             => (int)$quiz['id'],
            'title'          => $quiz['title'],
            'description'    => $quiz['description'],
            'pass_percent'   => (int)$quiz['pass_percent'],
            'time_limit_min' => (int)$quiz['time_limit_min'],
            'show_answers'   => (bool)$quiz['show_answers'],
        ],
        'questions' => $publicQuestions,
    ]);
}

if ($action === 'submit_quiz') {
    nis_require_csrf('student');
    $in = nis_read_input();
    $token = trim(nis_str($in['run_token'] ?? ''));
    $answers = $in['answers'] ?? [];
    if (!is_array($answers)) $answers = [];

    $run = $_SESSION['nis_quiz_run'][$token] ?? null;
    if (!$run || (int)$run['student_id'] !== $sid) {
        nis_json_err('جلسة الاختبار غير صالحة أو تم تسليمها مسبقاً.');
    }

    $quizId = (int)$run['quiz_id'];
    $stQ = $pdo->prepare("SELECT * FROM edu_quizzes WHERE id = ? LIMIT 1");
    $stQ->execute([$quizId]);
    $quiz = $stQ->fetch();
    if (!$quiz) nis_json_err('الاختبار غير موجود.', 404);

    $snapshot = $run['snapshot'];
    $total = count($snapshot);
    $score = 0;
    $gradedAnswers = [];

    foreach ($snapshot as $idx => $q) {
        $qidStr = (string)$q['id'];
        $chosen = array_key_exists($qidStr, $answers) ? nis_int($answers[$qidStr], -1, 20) : (array_key_exists($idx, $answers) ? nis_int($answers[$idx], -1, 20) : -1);
        $isCorrect = ($chosen === (int)$q['correct_index']);
        if ($isCorrect) $score++;
        $gradedAnswers[$qidStr] = $chosen;
    }

    $percent = $total > 0 ? (int)round(($score / $total) * 100) : 0;
    $passed = $percent >= (int)$quiz['pass_percent'] ? 1 : 0;
    $durSec = max(1, time() - (int)$run['started_at']);
    $now = date('Y-m-d H:i:s');

    $pdo->beginTransaction();
    try {
        // Atomic row-level lock inside transaction prevents double-tab / concurrent race submissions!
        $stL = $pdo->prepare("SELECT is_taken, retake_unlocked FROM edu_quiz_locks WHERE student_id = ? AND quiz_id = ? FOR UPDATE");
        $stL->execute([$sid, $quizId]);
        $lock = $stL->fetch();
        if ($lock && (int)$lock['is_taken'] === 1 && (int)$lock['retake_unlocked'] === 0) {
            $pdo->rollBack();
            unset($_SESSION['nis_quiz_run'][$token]);
            nis_json_err('تم تسليم هذا الاختبار بالفعل ولا يمكن التسليم مرة أخرى.', 403);
        }

        // Save immutable attempt with frozen snapshot
        $pdo->prepare(
            "INSERT INTO edu_quiz_attempts (quiz_id, student_id, score, total_questions, percent, passed, duration_sec, frozen_snapshot_json, answers_json, submitted_at)
             VALUES (:qid, :sid, :sc, :tot, :pct, :pas, :dur, :snap, :ans, :t)"
        )->execute([
            ':qid'  => $quizId, ':sid' => $sid, ':sc' => $score, ':tot' => $total,
            ':pct'  => $percent, ':pas' => $passed, ':dur' => $durSec,
            ':snap' => nis_encrypt_field((string)json_encode($snapshot, JSON_UNESCAPED_UNICODE), 'attempt'),
            ':ans'  => nis_encrypt_field((string)json_encode($gradedAnswers, JSON_UNESCAPED_UNICODE), 'attempt'),
            ':t'    => $now,
        ]);

        // Set strict boolean is_taken = 1 AND consume retake_unlocked = 0!
        $pdo->prepare(
            "INSERT INTO edu_quiz_locks (student_id, quiz_id, is_taken, retake_unlocked, attempts_count, updated_at)
             VALUES (:sid, :qid, 1, 0, 1, :t)
             ON DUPLICATE KEY UPDATE
               is_taken = 1,
               retake_unlocked = 0,
               attempts_count = attempts_count + 1,
               updated_at = VALUES(updated_at)"
        )->execute([':sid' => $sid, ':qid' => $quizId, ':t' => $now]);

        // If quiz is attached to a lecture & student passed, auto-mark lecture completed
        if (!empty($quiz['lecture_id']) && $passed) {
            $pdo->prepare(
                "INSERT INTO edu_watch_progress (student_id, lecture_id, last_position_sec, max_watched_sec, is_completed, completed_at, updated_at)
                 VALUES (:sid, :lid, 0, 0, 1, :t1, :t2)
                 ON DUPLICATE KEY UPDATE is_completed = 1, completed_at = COALESCE(completed_at, VALUES(completed_at)), updated_at = VALUES(updated_at)"
            )->execute([':sid' => $sid, ':lid' => (int)$quiz['lecture_id'], ':t1' => $now, ':t2' => $now]);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        nis_json_err('حدث خطأ أثناء حفظ نتيجة الاختبار.', 500);
    }

    unset($_SESSION['nis_quiz_run'][$token]);
    nis_audit($pdo, 'student', $sid, $student['full_name'], 'quiz_submit', 'quiz', $quizId, ['score' => $score, 'total' => $total, 'percent' => $percent]);

    nis_json_ok([
        'result' => [
            'score'           => $score,
            'total_questions' => $total,
            'percent'         => $percent,
            'passed'          => (bool)$passed,
            'duration_sec'    => $durSec,
            'show_answers'    => (bool)$quiz['show_answers'],
            'review'          => !empty($quiz['show_answers']) ? $snapshot : [],
            'answers'         => $gradedAnswers,
        ],
    ]);
}

// ============================================================================
// Comments: Post (Profanity Filtered + Auto-Mute Strikes), Open Edit (with Revision History), Deletion Request (CEO Approves First!)
// ============================================================================
if ($action === 'post_comment') {
    nis_require_csrf('student');
    global $COMMENT_COOLDOWN_SEC;
    $in = nis_read_input();
    $lectureId = nis_int($in['lecture_id'] ?? 0, 0, 2147483647);
    $body = trim(nis_str($in['body'] ?? ''));
    $tsSec = (isset($in['video_timestamp_sec']) && is_scalar($in['video_timestamp_sec']) && $in['video_timestamp_sec'] !== '')
        ? nis_int($in['video_timestamp_sec'], 0, 86400) : null;

    if ($student['status'] === 'muted') {
        nis_json_err('حسابك مكتوم حالياً من كتابة التعليقات بسبب مخالفات سابقة. تواصل مع المشرف العام لفك الكتم.', 403);
    }

    // 10-second anti-spam comment cooldown
    $cRlKey = 'comment_cd_' . $sid;
    $cRl = nis_rate_limit_check($pdo, $cRlKey, 1, (int)$COMMENT_COOLDOWN_SEC);
    if ($cRl['blocked']) {
        nis_json_err("يرجى الانتظار {$cRl['retry_after']} ثانية قبل إرسال تعليق جديد (حماية ضد السبام).", 429);
    }

    if ($lectureId <= 0 || mb_strlen($body, 'UTF-8') < 2) {
        nis_json_err('يرجى كتابة تعليق أو سؤال واضح (حرفين على الأقل).');
    }
    if (mb_strlen($body, 'UTF-8') > 1500) {
        nis_json_err('التعليق طويل جداً (الحد الأقصى 1500 حرف).');
    }
    if (!nis_student_can_access_lecture($pdo, $sid, $lectureId)) {
        nis_json_err('لا يمكنك التعليق على محاضرة مقفولة.', 403);
    }

    $stLec = $pdo->prepare("SELECT id, comments_mode FROM edu_lectures WHERE id = ? AND is_published = 1");
    $stLec->execute([$lectureId]);
    $lec = $stLec->fetch();
    if (!$lec) nis_json_err('المحاضرة غير موجودة.', 404);

    $settings = nis_get_settings($pdo);
    $mode = ($lec['comments_mode'] === 'default') ? ($settings['comment_mode'] ?? 'instant') : $lec['comments_mode'];
    if ($mode === 'disabled') {
        nis_json_err('التعليقات مغلقة مؤقتاً على هذه المحاضرة.', 403);
    }

    // Profanity & Bad-Word Check
    $bad = nis_check_profanity($pdo, $body);
    if ($bad !== null) {
        $now = date('Y-m-d H:i:s');
        $pdo->prepare("INSERT INTO edu_comment_strikes (student_id, lecture_id, attempted_text, matched_word, created_at) VALUES (?, ?, ?, ?, ?)")
            ->execute([$sid, $lectureId, $body, $bad['word'], $now]);

        $newStrikes = (int)$student['strike_count'] + 1;
        $maxStrikes = max(1, (int)($settings['max_strikes'] ?? 3));
        $newStatus = ($newStrikes >= $maxStrikes) ? 'muted' : $student['status'];

        $pdo->prepare("UPDATE edu_students SET strike_count = ?, status = ? WHERE id = ?")
            ->execute([$newStrikes, $newStatus, $sid]);
        nis_audit($pdo, 'student', $sid, $student['full_name'], 'comment_profanity_blocked', 'lecture', $lectureId, ['matched' => $bad['word'], 'strikes' => $newStrikes, 'muted' => $newStatus === 'muted']);

        $msg = $newStatus === 'muted'
            ? "تم رفض التعليق لاحتوائه على ألفاظ غير لائقة، وتم كتم حسابك تلقائياً بعد وصولك لـ {$newStrikes} مخالفات وتسجيل المحاولة للمشرف العام."
            : "تم رفض التعليق لاحتوائه على ألفاظ غير لائقة (مخالفة رقم {$newStrikes} من {$maxStrikes}). تم تسجيل المحاولة وتكرارها يؤدي لكتم الحساب تلقائياً.";
        nis_json_err($msg, 422, ['strike_count' => $newStrikes, 'muted' => $newStatus === 'muted']);
    }

    $status = ($mode === 'approval') ? 'pending' : 'visible';
    $now = date('Y-m-d H:i:s');
    $pdo->prepare(
        "INSERT INTO edu_comments (lecture_id, parent_id, author_role, student_id, author_name, body, video_timestamp_sec, status, created_at, updated_at)
         VALUES (:lid, NULL, 'student', :sid, :an, :b, :ts, :st, :c, :u)"
    )->execute([
        ':lid' => $lectureId, ':sid' => $sid, ':an' => $student['full_name'],
        ':b'   => nis_encrypt_field($body, 'comment'), ':ts' => $tsSec, ':st' => $status, ':c' => $now, ':u' => $now,
    ]);
    $cid = (int)$pdo->lastInsertId();
    nis_rate_limit_hit($pdo, 'comment_cd_' . $sid, (int)$COMMENT_COOLDOWN_SEC);
    nis_json_ok([
        'id'      => $cid,
        'status'  => $status,
        'message' => $status === 'pending' ? 'تم إرسال تعليقك بنجاح وبانتظار مراجعة الإدارة.' : 'تم نشر تعليقك بنجاح.',
    ]);
}

if ($action === 'edit_comment') {
    nis_require_csrf('student');
    $in = nis_read_input();
    $cid = (int)($in['comment_id'] ?? 0);
    $newBody = trim(nis_str($in['body'] ?? ''));

    if ($student['status'] === 'muted') nis_json_err('حسابك مكتوم حالياً.', 403);
    if ($cid <= 0 || mb_strlen($newBody, 'UTF-8') < 2) nis_json_err('اكتب النص الجديد بشكل صحيح.');
    if (mb_strlen($newBody, 'UTF-8') > 1500) nis_json_err('التعليق طويل جداً (الحد الأقصى 1500 حرف).');

    $st = $pdo->prepare("SELECT * FROM edu_comments WHERE id = ? AND student_id = ? AND author_role = 'student' AND status IN ('visible','pending') LIMIT 1");
    $st->execute([$cid, $sid]);
    $row = $st->fetch();
    if (!$row) nis_json_err('التعليق غير موجود أو لا يمكنك تعديله.', 404);
    if (function_exists('nis_decrypt_comment_row')) $row = nis_decrypt_comment_row($row);
    if (!nis_student_can_access_lecture($pdo, $sid, (int)$row['lecture_id'])) {
        nis_json_err('لا يمكن تعديل تعليق على محاضرة مغلقة أو غير متاحة حالياً.', 403);
    }

    if ($row['body'] === $newBody) nis_json_ok(['message' => 'لم يحدث تغيير.']);

    // Check profanity on edited body too!
    $bad = nis_check_profanity($pdo, $newBody);
    if ($bad !== null) {
        $now = date('Y-m-d H:i:s');
        $settings = nis_get_settings($pdo);
        $pdo->prepare("INSERT INTO edu_comment_strikes (student_id, lecture_id, attempted_text, matched_word, created_at) VALUES (?, ?, ?, ?, ?)")
            ->execute([$sid, (int)$row['lecture_id'], '[EDIT] ' . $newBody, $bad['word'], $now]);
        $newStrikes = (int)$student['strike_count'] + 1;
        $maxStrikes = max(1, (int)($settings['max_strikes'] ?? 3));
        $newStatus = ($newStrikes >= $maxStrikes) ? 'muted' : $student['status'];
        $pdo->prepare("UPDATE edu_students SET strike_count = ?, status = ? WHERE id = ?")->execute([$newStrikes, $newStatus, $sid]);
        nis_json_err('تم رفض التعديل لاحتوائه على ألفاظ غير لائقة وتم تسجيل المخالفة.', 422);
    }

    $now = date('Y-m-d H:i:s');
    $pdo->beginTransaction();
    try {
        // Archive previous body permanently for CEO history (encrypted at rest)!
        $pdo->prepare("INSERT INTO edu_comment_revisions (comment_id, previous_body, new_body, edited_at) VALUES (?, ?, ?, ?)")
            ->execute([$cid, nis_encrypt_field((string)$row['body'], 'comment'), nis_encrypt_field($newBody, 'comment'), $now]);
        $pdo->prepare("UPDATE edu_comments SET body = ?, is_edited = 1, updated_at = ? WHERE id = ?")
            ->execute([nis_encrypt_field($newBody, 'comment'), $now, $cid]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        nis_json_err('تعذر حفظ التعديل.', 500);
    }

    nis_json_ok(['message' => 'تم تعديل التعليق بنجاح.']);
}

if ($action === 'request_delete_comment') {
    nis_require_csrf('student');
    $in = nis_read_input();
    $cid = (int)($in['comment_id'] ?? 0);
    $reason = trim(nis_str($in['reason'] ?? 'طلب حذف من الطالب'));

    $st = $pdo->prepare("SELECT * FROM edu_comments WHERE id = ? AND student_id = ? AND author_role = 'student' AND status IN ('visible','pending') LIMIT 1");
    $st->execute([$cid, $sid]);
    $row = $st->fetch();
    if (!$row) nis_json_err('التعليق غير موجود.', 404);

    $now = date('Y-m-d H:i:s');
    $pdo->prepare("UPDATE edu_comments SET delete_requested = 1, delete_reason = ?, delete_requested_at = ?, updated_at = ? WHERE id = ?")
        ->execute([mb_substr($reason, 0, 240, 'UTF-8'), $now, $now, $cid]);
    nis_audit($pdo, 'student', $sid, $student['full_name'], 'comment_delete_request', 'comment', $cid, ['reason' => $reason]);

    nis_json_ok(['message' => 'تم إرسال طلب حذف التعليق للمراجعة بنجاح.']);
}

// ============================================================================
// Student Personal History (Watch Progress + Quiz Scores + Comments + Strikes)
// ============================================================================
if ($action === 'my_history') {
    $watched = $pdo->prepare(
        "SELECT wp.*, l.title AS lecture_title, sec.title AS section_title, sub.title AS subject_title, sub.id AS subject_id
         FROM edu_watch_progress wp
         JOIN edu_lectures l ON l.id = wp.lecture_id
         JOIN edu_sections sec ON sec.id = l.section_id
         JOIN edu_subjects sub ON sub.id = sec.subject_id
         WHERE wp.student_id = ?
         ORDER BY wp.updated_at DESC
         LIMIT 60"
    );
    $watched->execute([$sid]);

    $quizzes = $pdo->prepare(
        "SELECT qa.id, qa.quiz_id, qa.score, qa.total_questions, qa.percent, qa.passed, qa.duration_sec, qa.submitted_at,
                q.title AS quiz_title, sub.title AS subject_title,
                COALESCE(ql.retake_unlocked, 0) AS retake_unlocked
         FROM edu_quiz_attempts qa
         JOIN edu_quizzes q ON q.id = qa.quiz_id
         JOIN edu_subjects sub ON sub.id = q.subject_id
         LEFT JOIN edu_quiz_locks ql ON ql.quiz_id = qa.quiz_id AND ql.student_id = qa.student_id
         WHERE qa.student_id = ?
         ORDER BY qa.submitted_at DESC
         LIMIT 60"
    );
    $quizzes->execute([$sid]);

    $comments = $pdo->prepare(
        "SELECT c.id, c.lecture_id, c.body, c.status, c.is_edited, c.delete_requested, c.created_at,
                l.title AS lecture_title, sub.title AS subject_title,
                (SELECT COUNT(*) FROM edu_comments r WHERE r.parent_id = c.id AND r.status = 'visible') AS reply_count
         FROM edu_comments c
         JOIN edu_lectures l ON l.id = c.lecture_id
         JOIN edu_sections sec ON sec.id = l.section_id
         JOIN edu_subjects sub ON sub.id = sec.subject_id
         WHERE c.student_id = ? AND c.author_role = 'student'
         ORDER BY c.created_at DESC
         LIMIT 60"
    );
    $comments->execute([$sid]);

    $myComRows = $comments->fetchAll();
    foreach ($myComRows as &$mc) {
        if (function_exists('nis_decrypt_comment_row')) $mc = nis_decrypt_comment_row($mc);
    }
    unset($mc);

    nis_json_ok([
        'watched'      => $watched->fetchAll(),
        'quiz_history' => $quizzes->fetchAll(),
        'comments'     => $myComRows,
        'strike_count' => (int)$student['strike_count'],
        'status'       => $student['status'],
    ]);
}

// ============================================================================
// Student <-> Group Leader & Permitted Teachers Direct Messaging (+ CEO Broadcasts)
// ============================================================================
if ($action === 'leader_chat_list') {
    $settings = nis_get_settings($pdo);
    $leaderChatOn  = ($settings['chat_leader_student_enabled'] ?? '1') === '1';
    $teacherChatOn = ($settings['chat_teacher_student_enabled'] ?? '1') === '1';

    $gid = (int)($student['group_id'] ?? 0);
    $leaders = [];
    if ($leaderChatOn && $gid > 0) {
        $stL = $pdo->prepare(
            "SELECT l.id, l.full_name, l.username, l.permissions_json
             FROM edu_leader_groups lg
             JOIN edu_leaders l ON l.id = lg.leader_id
             WHERE lg.group_id = ? AND l.is_active = 1
             ORDER BY l.id"
        );
        $stL->execute([$gid]);
        foreach ($stL->fetchAll() as $lr) {
            $perms = nis_decode_permissions($lr['permissions_json'] ?? '', 'leader');
            if (!empty($perms['can_message_students'])) {
                $leaders[] = ['id' => (int)$lr['id'], 'full_name' => $lr['full_name'], 'username' => $lr['username']];
            }
        }
    }

    $teachers = [];
    if ($teacherChatOn) {
        $allT = $pdo->query("SELECT id, full_name, username, specialty, permissions_json FROM edu_teachers WHERE is_active = 1 ORDER BY id")->fetchAll();
        foreach ($allT as $tr) {
            $perms = nis_decode_permissions($tr['permissions_json'] ?? '', 'teacher');
            if (!empty($perms['can_message_students'])) {
                $teachers[] = ['id' => (int)$tr['id'], 'full_name' => $tr['full_name'], 'username' => $tr['username'], 'specialty' => $tr['specialty']];
            }
        }
    }

    $allowedLeaderIds  = array_map(fn($x) => (int)$x['id'], $leaders);
    $allowedTeacherIds = array_map(fn($x) => (int)$x['id'], $teachers);

    $targetRole = ($_GET['target_role'] ?? '') === 'teacher' ? 'teacher' : 'leader';
    $targetId = (int)($_GET['target_id'] ?? ($_GET['leader_id'] ?? 0));

    // Strictly verify requested target is in currently permitted & open contacts (prevents closed-channel IDOR)
    if ($targetId > 0) {
        $pool = $targetRole === 'teacher' ? $allowedTeacherIds : $allowedLeaderIds;
        if (!in_array($targetId, $pool, true)) {
            $targetId = 0;
        }
    }
    if ($targetId <= 0) {
        if ($targetRole === 'leader' && !empty($leaders)) $targetId = (int)$leaders[0]['id'];
        elseif ($targetRole === 'teacher' && !empty($teachers)) $targetId = (int)$teachers[0]['id'];
        elseif (!empty($leaders)) { $targetRole = 'leader'; $targetId = (int)$leaders[0]['id']; }
        elseif (!empty($teachers)) { $targetRole = 'teacher'; $targetId = (int)$teachers[0]['id']; }
        else { $targetRole = ''; }
    }

    $messages = [];
    if ($targetId > 0) {
        $ch = $targetRole === 'teacher' ? 'teacher_student' : 'leader_student';
        $stM = $pdo->prepare(
            "SELECT * FROM edu_messages
             WHERE channel = :ch
               AND ((sender_role = 'student' AND sender_id = :s1 AND receiver_role = :r1 AND receiver_id = :t1)
                 OR (sender_role = :r2       AND sender_id = :t2 AND receiver_role = 'student' AND receiver_id = :s2))
             ORDER BY created_at ASC
             LIMIT 150"
        );
        $stM->execute([':ch' => $ch, ':s1' => $sid, ':r1' => $targetRole, ':t1' => $targetId, ':r2' => $targetRole, ':t2' => $targetId, ':s2' => $sid]);
        $messages = $stM->fetchAll();
        foreach ($messages as &$m) {
            if (function_exists('nis_decrypt_message_row')) $m = nis_decrypt_message_row($m);
        }
        unset($m);

        $pdo->prepare("UPDATE edu_messages SET is_read = 1 WHERE channel = ? AND sender_role = ? AND sender_id = ? AND receiver_role = 'student' AND receiver_id = ?")
            ->execute([$ch, $targetRole, $targetId, $sid]);
    }

    $broadcasts = $pdo->query("SELECT * FROM edu_messages WHERE is_broadcast = 1 AND receiver_role = 'student' ORDER BY created_at DESC LIMIT 20")->fetchAll();
    foreach ($broadcasts as &$b) {
        if (function_exists('nis_decrypt_message_row')) $b = nis_decrypt_message_row($b);
    }
    unset($b);

    nis_json_ok([
        'group_code'       => $student['group_code'] ?? 'NG',
        'group_name'       => $student['group_name'] ?? 'NG — No Group',
        'leader_chat_on'   => $leaderChatOn,
        'teacher_chat_on'  => $teacherChatOn,
        'leaders'          => $leaders,
        'teachers'         => $teachers,
        'active_role'      => $targetRole,
        'active_target_id' => $targetId,
        'active_leader_id' => $targetRole === 'leader' ? $targetId : 0,
        'messages'         => $messages,
        'broadcasts'       => $broadcasts,
    ]);
}

if ($action === 'leader_chat_send' || $action === 'teacher_chat_send') {
    nis_require_csrf('student');
    $settings = nis_get_settings($pdo);
    $in = nis_read_input();
    $targetRole = ($action === 'teacher_chat_send' || ($in['target_role'] ?? '') === 'teacher') ? 'teacher' : 'leader';
    $targetId   = (int)($in['target_id'] ?? ($in['teacher_id'] ?? ($in['leader_id'] ?? 0)));
    $body       = trim(nis_str($in['body'] ?? ''));

    if ($targetId <= 0 || $body === '') nis_json_err('يرجى اختيار الشخص وكتابة الرسالة.');

    // Anti-spam chat flood guard (max 15 messages per 60s per student)
    $chatRlKey = 'stu_chat_' . $sid;
    $chatRl = nis_rate_limit_check($pdo, $chatRlKey, 15, 60);
    if ($chatRl['blocked']) {
        nis_json_err("تم إرسال رسائل كثيرة بسرعة. يرجى الانتظار {$chatRl['retry_after']} ثانية قبل الإرسال مجدداً.", 429);
    }

    $bad = nis_check_profanity($pdo, $body);
    if ($bad !== null) nis_json_err('لا يُسمح بإرسال ألفاظ غير لائقة في الرسائل.', 422);
    nis_rate_limit_hit($pdo, $chatRlKey, 60);

    if ($targetRole === 'teacher') {
        if (($settings['chat_teacher_student_enabled'] ?? '1') !== '1') {
            nis_json_err('تم إغلاق التواصل بين الطلاب والمدرسين حالياً من قبل المشرف العام.', 403);
        }
        $chk = $pdo->prepare("SELECT id, full_name, permissions_json FROM edu_teachers WHERE id = ? AND is_active = 1 LIMIT 1");
        $chk->execute([$targetId]);
        $tRow = $chk->fetch();
        $tPerms = $tRow ? nis_decode_permissions($tRow['permissions_json'] ?? '', 'teacher') : [];
        if (!$tRow || empty($tPerms['can_message_students'])) {
            nis_json_err('التواصل مع هذا المدرس غير مفتوح حالياً.', 403);
        }
        $pdo->prepare(
            "INSERT INTO edu_messages (channel, sender_role, sender_id, sender_name, receiver_role, receiver_id, receiver_name, body, is_broadcast, is_read, created_at)
             VALUES ('teacher_student', 'student', :sid, :sn, 'teacher', :tid, :tn, :b, 0, 0, :t)"
        )->execute([
            ':sid' => $sid, ':sn' => $student['full_name'], ':tid' => $targetId,
            ':tn'  => $tRow['full_name'], ':b' => nis_encrypt_field(mb_substr($body, 0, 1500, 'UTF-8'), 'message'), ':t' => date('Y-m-d H:i:s'),
        ]);
        nis_json_ok(['id' => (int)$pdo->lastInsertId()]);
    }

    if (($settings['chat_leader_student_enabled'] ?? '1') !== '1') {
        nis_json_err('تم إغلاق التواصل بين الطلاب والقادة حالياً من قبل المشرف العام.', 403);
    }
    $gid = (int)($student['group_id'] ?? 0);
    $chk = $pdo->prepare("SELECT l.id, l.full_name, l.permissions_json FROM edu_leader_groups lg JOIN edu_leaders l ON l.id = lg.leader_id WHERE lg.group_id = ? AND l.id = ? AND l.is_active = 1");
    $chk->execute([$gid, $targetId]);
    $leader = $chk->fetch();
    $lPerms = $leader ? nis_decode_permissions($leader['permissions_json'] ?? '', 'leader') : [];
    if (!$leader || empty($lPerms['can_message_students'])) {
        nis_json_err('هذا القائد غير مرتبط بمجموعتك أو التواصل معه مغلق حالياً.', 403);
    }

    $pdo->prepare(
        "INSERT INTO edu_messages (channel, sender_role, sender_id, sender_name, receiver_role, receiver_id, receiver_name, body, is_broadcast, is_read, created_at)
         VALUES ('leader_student', 'student', :sid, :sn, 'leader', :lid, :ln, :b, 0, 0, :t)"
    )->execute([
        ':sid' => $sid, ':sn' => $student['full_name'], ':lid' => $targetId,
        ':ln'  => $leader['full_name'], ':b' => nis_encrypt_field(mb_substr($body, 0, 1500, 'UTF-8'), 'message'), ':t' => date('Y-m-d H:i:s'),
    ]);

    nis_json_ok(['id' => (int)$pdo->lastInsertId()]);
}

nis_json_err('إجراء غير معروف.', 404);
