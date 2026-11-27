<?php
/**
 * ============================================================================
 * منصة نظم المعلومات — Shared Permission-Gated Operations (CEO / Teacher / Leader)
 * ============================================================================
 */

if (!defined('NIS_APP')) { http_response_code(403); exit('Forbidden'); }

require_once __DIR__ . '/auth.php';

function nis_enforce_chat_rate_limit(PDO $pdo, string $bucket, int $max = 30, int $windowSec = 60): void {
    $rlKey = 'staff_chat_' . $bucket;
    $rl = nis_rate_limit_check($pdo, $rlKey, $max, $windowSec);
    if (!empty($rl['blocked'])) {
        nis_json_err("تم إرسال رسائل كثيرة بسرعة. يرجى الانتظار {$rl['retry_after']} ثانية قبل الإرسال مجدداً.", 429);
    }
    nis_rate_limit_hit($pdo, $rlKey, $windowSec);
}

function nis_op_subject_curriculum(PDO $pdo, array $actor, int $subjectId): array {
    if (!nis_can_access_subject($pdo, $actor, $subjectId)) {
        nis_json_err('ليس لديك صلاحية للوصول إلى هذه المادة.', 403);
    }

    $stSub = $pdo->prepare("SELECT * FROM edu_subjects WHERE id = ? LIMIT 1");
    $stSub->execute([$subjectId]);
    $subject = $stSub->fetch();
    if (!$subject) nis_json_err('المادة غير موجودة.', 404);

    $stSec = $pdo->prepare("SELECT * FROM edu_sections WHERE subject_id = ? ORDER BY sort_order, id");
    $stSec->execute([$subjectId]);
    $sections = $stSec->fetchAll();

    $secIds = array_map(fn($s) => (int)$s['id'], $sections);
    $lecturesBySec = [];
    $lecIds = [];
    if ($secIds) {
        $in = implode(',', array_fill(0, count($secIds), '?'));
        $stLec = $pdo->prepare("SELECT * FROM edu_lectures WHERE section_id IN ($in) ORDER BY sort_order, id");
        $stLec->execute($secIds);
        foreach ($stLec->fetchAll() as $l) {
            if (function_exists('nis_decrypt_lecture_row')) $l = nis_decrypt_lecture_row($l);
            $lecturesBySec[(int)$l['section_id']][] = $l;
            $lecIds[] = (int)$l['id'];
        }
    }

    $attsByLec = [];
    if ($lecIds) {
        $in = implode(',', array_fill(0, count($lecIds), '?'));
        $stAtt = $pdo->prepare("SELECT * FROM edu_attachments WHERE lecture_id IN ($in) ORDER BY id DESC");
        $stAtt->execute($lecIds);
        foreach ($stAtt->fetchAll() as $a) {
            $attsByLec[(int)$a['lecture_id']][] = $a;
        }
    }

    foreach ($sections as &$sec) {
        $lecs = $lecturesBySec[(int)$sec['id']] ?? [];
        foreach ($lecs as &$lec) {
            $lec['attachments'] = $attsByLec[(int)$lec['id']] ?? [];
        }
        unset($lec);
        $sec['lectures'] = $lecs;
    }
    unset($sec);

    $stQz = $pdo->prepare(
        "SELECT q.*,
                (SELECT COUNT(*) FROM edu_quiz_questions qq WHERE qq.quiz_id = q.id) AS question_count,
                (SELECT COUNT(*) FROM edu_quiz_attempts qa WHERE qa.quiz_id = q.id) AS attempts_count
         FROM edu_quizzes q
         WHERE q.subject_id = ?
         ORDER BY q.id DESC"
    );
    $stQz->execute([$subjectId]);
    $quizzes = $stQz->fetchAll();

    return [
        'subject'  => $subject,
        'sections' => $sections,
        'quizzes'  => $quizzes,
    ];
}

function nis_op_save_section(PDO $pdo, array $actor, array $in): array {
    if (!nis_has_perm($actor, 'can_manage_content')) {
        nis_json_err('ليس لديك صلاحية إضافة أو تعديل السكاشن.', 403);
    }
    $id = (int)($in['id'] ?? 0);
    $subjectId = (int)($in['subject_id'] ?? 0);
    $title = mb_substr(trim(nis_str($in['title'] ?? '')), 0, 175, 'UTF-8');
    $desc  = mb_substr(trim(nis_str($in['description'] ?? '')), 0, 4000, 'UTF-8');
    $order = nis_int($in['sort_order'] ?? 1, 0, 99999);
    $pub   = isset($in['is_published']) ? (int)(bool)$in['is_published'] : 1;

    if ($title === '') nis_json_err('يرجى إدخال عنوان السكشن.');

    if ($id > 0) {
        $existing = $pdo->prepare("SELECT * FROM edu_sections WHERE id = ?");
        $existing->execute([$id]);
        $row = $existing->fetch();
        if (!$row) nis_json_err('السكشن غير موجود.', 404);
        $subjectId = (int)$row['subject_id'];
        if (!nis_can_access_subject($pdo, $actor, $subjectId)) nis_json_err('غير مصرح لهذه المادة.', 403);

        $pdo->prepare("UPDATE edu_sections SET title = :t, description = :d, sort_order = :o, is_published = :p WHERE id = :id")
            ->execute([':t' => $title, ':d' => $desc, ':o' => $order, ':p' => $pub, ':id' => $id]);
        nis_audit($pdo, $actor['role'], (int)$actor['id'], $actor['full_name'], 'section_update', 'section', $id, ['title' => $title, 'subject_id' => $subjectId]);
        return ['id' => $id];
    }

    if ($subjectId <= 0 || !nis_can_access_subject($pdo, $actor, $subjectId)) {
        nis_json_err('المادة غير صالحة أو غير مصرح بها.', 403);
    }
    if ($order <= 0) {
        $mx = $pdo->prepare("SELECT COALESCE(MAX(sort_order), 0) + 1 FROM edu_sections WHERE subject_id = ?");
        $mx->execute([$subjectId]);
        $order = (int)$mx->fetchColumn();
    }
    $pdo->prepare("INSERT INTO edu_sections (subject_id, title, description, sort_order, is_published, created_at) VALUES (:s, :t, :d, :o, :p, :c)")
        ->execute([':s' => $subjectId, ':t' => $title, ':d' => $desc, ':o' => $order, ':p' => $pub, ':c' => date('Y-m-d H:i:s')]);
    $newId = (int)$pdo->lastInsertId();
    nis_audit($pdo, $actor['role'], (int)$actor['id'], $actor['full_name'], 'section_create', 'section', $newId, ['title' => $title, 'subject_id' => $subjectId]);
    return ['id' => $newId];
}

function nis_op_save_lecture(PDO $pdo, array $actor, array $in): array {
    if (!nis_has_perm($actor, 'can_manage_content')) {
        nis_json_err('ليس لديك صلاحية إضافة أو تعديل المحاضرات.', 403);
    }
    $id = (int)($in['id'] ?? 0);
    $sectionId = (int)($in['section_id'] ?? 0);
    $title = mb_substr(trim(nis_str($in['title'] ?? '')), 0, 185, 'UTF-8');
    $desc  = mb_substr(trim(nis_str($in['description'] ?? '')), 0, 4000, 'UTF-8');
    $ytRaw = trim(nis_str($in['youtube_url'] ?? ($in['youtube_video_id'] ?? '')));
    $ytId  = $ytRaw !== '' ? nis_extract_youtube_id($ytRaw) : '';
    if ($ytRaw !== '' && $ytId === '') {
        nis_json_err('رابط أو معرّف فيديو YouTube غير صالح. الصق رابط اليوتيوب Unlisted أو المعرّف (11 حرفاً).');
    }
    $rawDur = trim(nis_str($in['duration_label'] ?? ''));
    $dur   = $rawDur;
    if ($dur === '' && $ytId !== '') {
        $dur = nis_fetch_youtube_duration_label($ytId);
    }
    if ($dur === '') {
        $dur = '--:--';
    }
    $dur   = mb_substr($dur, 0, 22, 'UTF-8');
    $notes = mb_substr(nis_str($in['notes_text'] ?? ''), 0, 50000, 'UTF-8');
    $free  = !empty($in['free_access']) ? 1 : 0;
    $rawCmode = nis_str($in['comments_mode'] ?? '');
    $cmode = in_array($rawCmode, ['default', 'instant', 'approval', 'disabled'], true) ? $rawCmode : 'default';
    $order = nis_int($in['sort_order'] ?? 0, 0, 99999);
    $pub   = isset($in['is_published']) ? (int)(bool)$in['is_published'] : 1;

    if ($title === '') nis_json_err('يرجى إدخال عنوان المحاضرة.');

    if ($id > 0) {
        $st = $pdo->prepare("SELECT l.*, s.subject_id FROM edu_lectures l JOIN edu_sections s ON s.id = l.section_id WHERE l.id = ?");
        $st->execute([$id]);
        $row = $st->fetch();
        if (!$row) nis_json_err('المحاضرة غير موجودة.', 404);
        if (function_exists('nis_decrypt_lecture_row')) $row = nis_decrypt_lecture_row($row);
        if (!nis_can_access_subject($pdo, $actor, (int)$row['subject_id'])) nis_json_err('غير مصرح لهذه المادة.', 403);

        $targetSec = $sectionId > 0 ? $sectionId : (int)$row['section_id'];
        if ($targetSec !== (int)$row['section_id']) {
            $stNewS = $pdo->prepare("SELECT subject_id FROM edu_sections WHERE id = ? LIMIT 1");
            $stNewS->execute([$targetSec]);
            $newSubId = (int)$stNewS->fetchColumn();
            if ($newSubId <= 0 || !nis_can_access_subject($pdo, $actor, $newSubId)) {
                nis_json_err('السكشن المستهدف غير صالح أو خارج موادك المصرح بها.', 403);
            }
        }
        $finalYt = $ytRaw !== '' ? $ytId : (string)$row['youtube_video_id'];
        if ($rawDur === '' && $finalYt !== '') {
            $dur = mb_substr(nis_fetch_youtube_duration_label($finalYt) ?: '--:--', 0, 22, 'UTF-8');
        }
        $finalOrder = $order > 0 ? $order : (int)$row['sort_order'];

        $encDesc  = nis_encrypt_field($desc, 'lecture');
        $encYt    = nis_encrypt_field($finalYt, 'lecture');
        $encNotes = nis_encrypt_field($notes, 'lecture');
        $pdo->prepare(
            "UPDATE edu_lectures
             SET section_id = :sec, title = :t, description = :d, youtube_video_id = :yt,
                 duration_label = :dur, notes_text = :nt, free_access = :fa, comments_mode = :cm,
                 sort_order = :so, is_published = :pub
             WHERE id = :id"
        )->execute([
            ':sec' => $targetSec, ':t' => $title, ':d' => $encDesc, ':yt' => $encYt,
            ':dur' => $dur, ':nt' => $encNotes, ':fa' => $free, ':cm' => $cmode,
            ':so'  => $finalOrder, ':pub' => $pub, ':id' => $id,
        ]);
        nis_audit($pdo, $actor['role'], (int)$actor['id'], $actor['full_name'], 'lecture_update', 'lecture', $id, ['title' => $title, 'yt' => $finalYt]);
        return ['id' => $id];
    }

    if ($sectionId <= 0) nis_json_err('يرجى اختيار السكشن.');
    $stS = $pdo->prepare("SELECT subject_id FROM edu_sections WHERE id = ?");
    $stS->execute([$sectionId]);
    $subId = (int)$stS->fetchColumn();
    if ($subId <= 0 || !nis_can_access_subject($pdo, $actor, $subId)) {
        nis_json_err('السكشن غير صالح أو غير مصرح به.', 403);
    }
    if ($order <= 0) {
        $mx = $pdo->prepare("SELECT COALESCE(MAX(sort_order), 0) + 1 FROM edu_lectures WHERE section_id = ?");
        $mx->execute([$sectionId]);
        $order = (int)$mx->fetchColumn();
    }
    $pdo->prepare(
        "INSERT INTO edu_lectures (section_id, title, description, youtube_video_id, duration_label, notes_text, free_access, comments_mode, sort_order, is_published, created_at)
         VALUES (:sec, :t, :d, :yt, :dur, :nt, :fa, :cm, :so, :pub, :c)"
    )->execute([
        ':sec' => $sectionId, ':t' => $title,
        ':d'   => nis_encrypt_field($desc, 'lecture'),
        ':yt'  => nis_encrypt_field($ytId, 'lecture'),
        ':dur' => $dur,
        ':nt'  => nis_encrypt_field($notes, 'lecture'),
        ':fa'  => $free, ':cm' => $cmode,
        ':so'  => $order, ':pub' => $pub, ':c' => date('Y-m-d H:i:s'),
    ]);
    $newId = (int)$pdo->lastInsertId();
    nis_audit($pdo, $actor['role'], (int)$actor['id'], $actor['full_name'], 'lecture_create', 'lecture', $newId, ['title' => $title, 'section_id' => $sectionId]);
    return ['id' => $newId];
}

function nis_op_upload_attachment(PDO $pdo, array $actor): array {
    if (!nis_has_perm($actor, 'can_upload_files')) {
        nis_json_err('ليس لديك صلاحية رفع الصور أو الملفات.', 403);
    }
    $lectureId = (int)($_POST['lecture_id'] ?? 0);
    $title = trim(nis_str($_POST['title'] ?? ''));
    if ($lectureId <= 0) nis_json_err('يرجى تحديد المحاضرة.');

    $st = $pdo->prepare("SELECT s.subject_id FROM edu_lectures l JOIN edu_sections s ON s.id = l.section_id WHERE l.id = ?");
    $st->execute([$lectureId]);
    $subId = (int)$st->fetchColumn();
    if ($subId <= 0 || !nis_can_access_subject($pdo, $actor, $subId)) {
        nis_json_err('المحاضرة غير صالحة أو خارج صلاحياتك.', 403);
    }

    if (empty($_FILES['file'])) {
        nis_json_err('يرجى اختيار ملف للرفع.');
    }
    $up = nis_handle_upload($_FILES['file'], 'auto');
    if (empty($up['ok'])) {
        nis_json_err($up['error'] ?? 'فشل رفع الملف.');
    }
    if ($title === '') {
        $title = $up['original_name'];
    }

    $pdo->prepare(
        "INSERT INTO edu_attachments (lecture_id, title, file_kind, file_ext, stored_path, original_name, file_size, uploaded_by_role, uploaded_by_id, created_at)
         VALUES (:lid, :t, :fk, :fe, :sp, :on, :sz, :ur, :uid, :c)"
    )->execute([
        ':lid' => $lectureId, ':t' => mb_substr($title, 0, 175, 'UTF-8'),
        ':fk'  => $up['file_kind'], ':fe' => $up['file_ext'],
        ':sp'  => $up['stored_path'], ':on' => $up['original_name'],
        ':sz'  => $up['file_size'], ':ur' => $actor['role'], ':uid' => (int)$actor['id'],
        ':c'   => date('Y-m-d H:i:s'),
    ]);
    $newId = (int)$pdo->lastInsertId();
    nis_audit($pdo, $actor['role'], (int)$actor['id'], $actor['full_name'], 'attachment_upload', 'attachment', $newId, ['lecture_id' => $lectureId, 'title' => $title, 'kind' => $up['file_kind']]);
    return ['id' => $newId, 'attachment' => array_merge($up, ['id' => $newId, 'title' => $title])];
}

function nis_op_delete_attachment(PDO $pdo, array $actor, int $attId): void {
    if (!nis_has_perm($actor, 'can_upload_files')) {
        nis_json_err('ليس لديك صلاحية حذف الملفات.', 403);
    }
    $st = $pdo->prepare(
        "SELECT a.*, s.subject_id
         FROM edu_attachments a
         JOIN edu_lectures l ON l.id = a.lecture_id
         JOIN edu_sections s ON s.id = l.section_id
         WHERE a.id = ?"
    );
    $st->execute([$attId]);
    $row = $st->fetch();
    if (!$row) nis_json_err('الملف غير موجود.', 404);
    if (!nis_can_access_subject($pdo, $actor, (int)$row['subject_id'])) {
        nis_json_err('غير مصرح لحذف ملف خارج موادك.', 403);
    }

    nis_delete_uploaded_file((string)$row['stored_path']);
    $pdo->prepare("DELETE FROM edu_attachments WHERE id = ?")->execute([$attId]);
    nis_audit($pdo, $actor['role'], (int)$actor['id'], $actor['full_name'], 'attachment_delete', 'attachment', $attId, ['title' => $row['title']]);
}

// ----------------------------------------------------------------------------
// Quizzes & Questions CRUD (Immediate Live + Full Accountability Audit Log)
// ----------------------------------------------------------------------------
function nis_op_list_quizzes(PDO $pdo, array $actor, int $subjectId = 0): array {
    $allowedSubs = nis_get_assigned_subject_ids($pdo, $actor['role'], (int)$actor['id'], !empty($actor['all_subjects']));
    if (empty($allowedSubs)) return [];

    $params = [];
    if ($subjectId > 0) {
        if (!in_array($subjectId, $allowedSubs, true)) nis_json_err('غير مصرح لهذه المادة.', 403);
        $where = "q.subject_id = ?";
        $params[] = $subjectId;
    } else {
        $in = implode(',', array_fill(0, count($allowedSubs), '?'));
        $where = "q.subject_id IN ($in)";
        $params = $allowedSubs;
    }

    $st = $pdo->prepare(
        "SELECT q.*, sub.title AS subject_title, sec.title AS section_title, lec.title AS lecture_title,
                (SELECT COUNT(*) FROM edu_quiz_questions qq WHERE qq.quiz_id = q.id) AS question_count,
                (SELECT COUNT(*) FROM edu_quiz_attempts qa WHERE qa.quiz_id = q.id) AS attempts_count
         FROM edu_quizzes q
         JOIN edu_subjects sub ON sub.id = q.subject_id
         LEFT JOIN edu_sections sec ON sec.id = q.section_id
         LEFT JOIN edu_lectures lec ON lec.id = q.lecture_id
         WHERE $where
         ORDER BY q.id DESC"
    );
    $st->execute($params);
    return $st->fetchAll();
}

function nis_op_quiz_detail(PDO $pdo, array $actor, int $quizId): array {
    if (!nis_has_perm($actor, 'can_edit_quizzes')) {
        nis_json_err('ليس لديك صلاحية عرض أو تعديل أسئلة الامتحان.', 403);
    }
    $st = $pdo->prepare("SELECT * FROM edu_quizzes WHERE id = ?");
    $st->execute([$quizId]);
    $quiz = $st->fetch();
    if (!$quiz) nis_json_err('الاختبار غير موجود.', 404);
    if (!nis_can_access_subject($pdo, $actor, (int)$quiz['subject_id'])) {
        nis_json_err('غير مصرح للوصول لهذا الاختبار.', 403);
    }

    $stQ = $pdo->prepare("SELECT * FROM edu_quiz_questions WHERE quiz_id = ? ORDER BY sort_order, id");
    $stQ->execute([$quizId]);
    $questions = $stQ->fetchAll();
    foreach ($questions as &$q) {
        if (function_exists('nis_decrypt_question_row')) $q = nis_decrypt_question_row($q);
        $q['options'] = json_decode((string)$q['options_json'], true) ?: [];
    }
    unset($q);
    return ['quiz' => $quiz, 'questions' => $questions];
}

function nis_op_save_quiz(PDO $pdo, array $actor, array $in): array {
    if (!nis_has_perm($actor, 'can_edit_quizzes')) {
        nis_json_err('ليس لديك صلاحية إنشاء أو تعديل الامتحانات.', 403);
    }
    $id        = (int)($in['id'] ?? 0);
    $subjectId = (int)($in['subject_id'] ?? 0);
    $sectionId = !empty($in['section_id']) ? (int)$in['section_id'] : null;
    $lectureId = !empty($in['lecture_id']) ? (int)$in['lecture_id'] : null;
    $title     = mb_substr(trim(nis_str($in['title'] ?? '')), 0, 175, 'UTF-8');
    $desc      = mb_substr(trim(nis_str($in['description'] ?? '')), 0, 4000, 'UTF-8');
    $pass      = max(0, min(100, (int)($in['pass_percent'] ?? 50)));
    $timeMin   = max(0, min(300, (int)($in['time_limit_min'] ?? 0)));
    $showAns   = isset($in['show_answers']) ? (int)(bool)$in['show_answers'] : 1;
    $pub       = isset($in['is_published']) ? (int)(bool)$in['is_published'] : 1;

    if ($title === '') nis_json_err('يرجى إدخال عنوان الامتحان.');
    $now = date('Y-m-d H:i:s');

    $verifyQuizLinks = function (int $subId) use ($pdo, &$sectionId, &$lectureId): void {
        if ($sectionId !== null) {
            $stS = $pdo->prepare("SELECT subject_id FROM edu_sections WHERE id = ? LIMIT 1");
            $stS->execute([$sectionId]);
            if ((int)$stS->fetchColumn() !== $subId) {
                nis_json_err('السكشن المختار لا ينتمي إلى هذه المادة.', 403);
            }
        }
        if ($lectureId !== null) {
            $stL = $pdo->prepare("SELECT sec.subject_id, l.section_id FROM edu_lectures l JOIN edu_sections sec ON sec.id = l.section_id WHERE l.id = ? LIMIT 1");
            $stL->execute([$lectureId]);
            $lRow = $stL->fetch();
            if (!$lRow || (int)$lRow['subject_id'] !== $subId) {
                nis_json_err('المحاضرة المختارة لا تنتمي إلى هذه المادة.', 403);
            }
            if ($sectionId === null) {
                $sectionId = (int)$lRow['section_id'];
            }
        }
    };

    if ($id > 0) {
        $ex = $pdo->prepare("SELECT * FROM edu_quizzes WHERE id = ?");
        $ex->execute([$id]);
        $row = $ex->fetch();
        if (!$row) nis_json_err('الاختبار غير موجود.', 404);
        if (!nis_can_access_subject($pdo, $actor, (int)$row['subject_id'])) nis_json_err('غير مصرح لتعديل اختبار خارج موادك.', 403);
        $targetSub = $subjectId > 0 ? $subjectId : (int)$row['subject_id'];
        if (!nis_can_access_subject($pdo, $actor, $targetSub)) nis_json_err('غير مصرح لهذه المادة.', 403);
        $verifyQuizLinks($targetSub);

        $pdo->prepare(
            "UPDATE edu_quizzes
             SET subject_id = :sid, section_id = :sec, lecture_id = :lec, title = :t, description = :d,
                 pass_percent = :pp, time_limit_min = :tm, show_answers = :sa, is_published = :pub, updated_at = :u
             WHERE id = :id"
        )->execute([
            ':sid' => $targetSub, ':sec' => $sectionId, ':lec' => $lectureId,
            ':t'   => $title, ':d' => $desc, ':pp' => $pass, ':tm' => $timeMin,
            ':sa'  => $showAns, ':pub' => $pub, ':u' => $now, ':id' => $id,
        ]);
        nis_audit($pdo, $actor['role'], (int)$actor['id'], $actor['full_name'], 'quiz_update', 'quiz', $id, ['old_title' => $row['title'], 'new_title' => $title]);
        return ['id' => $id];
    }

    if ($subjectId <= 0 || !nis_can_access_subject($pdo, $actor, $subjectId)) {
        nis_json_err('يرجى اختيار مادة مصرح لك بها.', 403);
    }
    $verifyQuizLinks($subjectId);

    $pdo->prepare(
        "INSERT INTO edu_quizzes (subject_id, section_id, lecture_id, title, description, pass_percent, time_limit_min, show_answers, is_published, created_by_role, created_by_id, created_at, updated_at)
         VALUES (:sid, :sec, :lec, :t, :d, :pp, :tm, :sa, :pub, :cr, :cid, :c, :u)"
    )->execute([
        ':sid' => $subjectId, ':sec' => $sectionId, ':lec' => $lectureId,
        ':t'   => $title, ':d' => $desc, ':pp' => $pass, ':tm' => $timeMin,
        ':sa'  => $showAns, ':pub' => $pub, ':cr' => $actor['role'], ':cid' => (int)$actor['id'],
        ':c'   => $now, ':u' => $now,
    ]);
    $newId = (int)$pdo->lastInsertId();
    nis_audit($pdo, $actor['role'], (int)$actor['id'], $actor['full_name'], 'quiz_create', 'quiz', $newId, ['title' => $title, 'subject_id' => $subjectId]);
    return ['id' => $newId];
}

function nis_op_delete_quiz(PDO $pdo, array $actor, int $quizId): void {
    if (!nis_has_perm($actor, 'can_edit_quizzes')) {
        nis_json_err('ليس لديك صلاحية حذف الامتحانات.', 403);
    }
    $ex = $pdo->prepare("SELECT * FROM edu_quizzes WHERE id = ?");
    $ex->execute([$quizId]);
    $row = $ex->fetch();
    if (!$row) nis_json_err('الاختبار غير موجود.', 404);
    if (!nis_can_access_subject($pdo, $actor, (int)$row['subject_id'])) nis_json_err('غير مصرح.', 403);

    $stImgs = $pdo->prepare("SELECT question_image FROM edu_quiz_questions WHERE quiz_id = ? AND question_image != ''");
    $stImgs->execute([$quizId]);
    foreach ($stImgs->fetchAll(PDO::FETCH_COLUMN) as $qImg) {
        nis_delete_uploaded_file((string)$qImg);
    }

    $pdo->prepare("DELETE FROM edu_quizzes WHERE id = ?")->execute([$quizId]);
    nis_audit($pdo, $actor['role'], (int)$actor['id'], $actor['full_name'], 'quiz_delete', 'quiz', $quizId, ['title' => $row['title']]);
}

function nis_op_save_question(PDO $pdo, array $actor, array $in): array {
    if (!nis_has_perm($actor, 'can_edit_quizzes')) {
        nis_json_err('ليس لديك صلاحية تعديل أسئلة الامتحانات.', 403);
    }
    $id     = (int)($in['id'] ?? 0);
    $quizId = (int)($in['quiz_id'] ?? 0);
    $qType  = ($in['question_type'] ?? 'mcq') === 'tf' ? 'tf' : 'mcq';
    $qText  = mb_substr(trim(nis_str($in['question_text'] ?? '')), 0, 4000, 'UTF-8');
    $exp    = mb_substr(trim(nis_str($in['explanation'] ?? '')), 0, 2000, 'UTF-8');
    $cor    = (int)($in['correct_index'] ?? 0);
    $order  = (int)($in['sort_order'] ?? 0);

    if ($qText === '') nis_json_err('يرجى إدخال نص السؤال.');

    $opts = $in['options'] ?? [];
    if (is_string($opts)) {
        $opts = json_decode($opts, true) ?: [];
    }
    if ($qType === 'tf') {
        $opts = ['صح', 'خطأ'];
        $cor = ($cor === 1) ? 1 : 0;
    } else {
        $rawOpts = is_array($opts) ? array_slice($opts, 0, 10) : [];
        $opts = array_values(array_filter(array_map(fn($x) => mb_substr(trim(nis_str($x)), 0, 500, 'UTF-8'), $rawOpts), fn($x) => $x !== ''));
        if (count($opts) < 2) nis_json_err('يرجى إدخال خيارين على الأقل.');
        if ($cor < 0 || $cor >= count($opts)) $cor = 0;
    }

    // Optional uploaded question image (NEVER trust client-supplied file paths!)
    $imgPath = '';
    if (!empty($_FILES['question_image_file']) && ($_FILES['question_image_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $up = nis_handle_upload($_FILES['question_image_file'], 'quiz_images');
        if (empty($up['ok'])) nis_json_err($up['error'] ?? 'فشل رفع صورة السؤال.');
        $imgPath = $up['stored_path'];
    }

    if ($id > 0) {
        $ex = $pdo->prepare("SELECT qq.*, q.subject_id FROM edu_quiz_questions qq JOIN edu_quizzes q ON q.id = qq.quiz_id WHERE qq.id = ?");
        $ex->execute([$id]);
        $row = $ex->fetch();
        if (!$row) nis_json_err('السؤال غير موجود.', 404);
        if (function_exists('nis_decrypt_question_row')) $row = nis_decrypt_question_row($row);
        if (!nis_can_access_subject($pdo, $actor, (int)$row['subject_id'])) nis_json_err('غير مصرح.', 403);

        $finalImg = !empty($in['remove_image']) ? '' : ($imgPath !== '' ? $imgPath : (string)$row['question_image']);
        if (!empty($in['remove_image']) && $row['question_image'] !== '') {
            nis_delete_uploaded_file((string)$row['question_image']);
        }

        $optsEnc = nis_encrypt_field((string)json_encode($opts, JSON_UNESCAPED_UNICODE), 'quiz');
        $pdo->prepare(
            "UPDATE edu_quiz_questions
             SET question_type = :qt, question_text = :txt, question_image = :img,
                 options_json = :opts, correct_index = :cor, explanation = :exp, sort_order = :so
             WHERE id = :id"
        )->execute([
            ':qt'   => $qType, ':txt' => nis_encrypt_field($qText, 'quiz'), ':img' => $finalImg,
            ':opts' => $optsEnc,
            ':cor'  => $cor, ':exp' => nis_encrypt_field($exp, 'quiz'), ':so' => $order > 0 ? $order : (int)$row['sort_order'],
            ':id'   => $id,
        ]);
        nis_audit($pdo, $actor['role'], (int)$actor['id'], $actor['full_name'], 'question_update', 'question', $id, [
            'quiz_id' => (int)$row['quiz_id'], 'old_text' => mb_substr($row['question_text'], 0, 80, 'UTF-8'), 'new_text' => mb_substr($qText, 0, 80, 'UTF-8')
        ]);
        return ['id' => $id];
    }

    $qz = $pdo->prepare("SELECT subject_id FROM edu_quizzes WHERE id = ?");
    $qz->execute([$quizId]);
    $subId = (int)$qz->fetchColumn();
    if ($subId <= 0 || !nis_can_access_subject($pdo, $actor, $subId)) nis_json_err('الاختبار غير صالح أو غير مصرح به.', 403);

    if ($order <= 0) {
        $mx = $pdo->prepare("SELECT COALESCE(MAX(sort_order), 0) + 1 FROM edu_quiz_questions WHERE quiz_id = ?");
        $mx->execute([$quizId]);
        $order = (int)$mx->fetchColumn();
    }

    $pdo->prepare(
        "INSERT INTO edu_quiz_questions (quiz_id, question_type, question_text, question_image, options_json, correct_index, explanation, sort_order, created_at)
         VALUES (:qid, :qt, :txt, :img, :opts, :cor, :exp, :so, :c)"
    )->execute([
        ':qid'  => $quizId, ':qt' => $qType, ':txt' => nis_encrypt_field($qText, 'quiz'), ':img' => $imgPath,
        ':opts' => nis_encrypt_field((string)json_encode($opts, JSON_UNESCAPED_UNICODE), 'quiz'),
        ':cor'  => $cor, ':exp' => nis_encrypt_field($exp, 'quiz'), ':so' => $order, ':c' => date('Y-m-d H:i:s'),
    ]);
    $newId = (int)$pdo->lastInsertId();
    nis_audit($pdo, $actor['role'], (int)$actor['id'], $actor['full_name'], 'question_create', 'question', $newId, ['quiz_id' => $quizId, 'text' => mb_substr($qText, 0, 80, 'UTF-8')]);
    return ['id' => $newId];
}

function nis_op_delete_question(PDO $pdo, array $actor, int $questionId): void {
    if (!nis_has_perm($actor, 'can_edit_quizzes')) nis_json_err('ليس لديك صلاحية حذف الأسئلة.', 403);
    $ex = $pdo->prepare("SELECT qq.*, q.subject_id FROM edu_quiz_questions qq JOIN edu_quizzes q ON q.id = qq.quiz_id WHERE qq.id = ?");
    $ex->execute([$questionId]);
    $row = $ex->fetch();
    if (!$row) nis_json_err('السؤال غير موجود.', 404);
    if (function_exists('nis_decrypt_question_row')) $row = nis_decrypt_question_row($row);
    if (!nis_can_access_subject($pdo, $actor, (int)$row['subject_id'])) nis_json_err('غير مصرح.', 403);

    if (!empty($row['question_image'])) nis_delete_uploaded_file((string)$row['question_image']);
    $pdo->prepare("DELETE FROM edu_quiz_questions WHERE id = ?")->execute([$questionId]);
    nis_audit($pdo, $actor['role'], (int)$actor['id'], $actor['full_name'], 'question_delete', 'question', $questionId, ['quiz_id' => (int)$row['quiz_id'], 'text' => mb_substr($row['question_text'], 0, 80, 'UTF-8')]);
}

// ----------------------------------------------------------------------------
// Comments Feed, Replies & Moderation (Scoped to Assigned Subjects)
// ----------------------------------------------------------------------------
function nis_op_list_comments(PDO $pdo, array $actor, string $filter = 'all', int $subjectId = 0): array {
    if (!nis_has_perm($actor, 'can_reply_comments') && !nis_has_perm($actor, 'can_moderate_comments')) {
        nis_json_err('ليس لديك صلاحية الاطلاع على التعليقات.', 403);
    }
    $allowedSubs = nis_get_assigned_subject_ids($pdo, $actor['role'], (int)$actor['id'], !empty($actor['all_subjects']));
    if (empty($allowedSubs)) return [];

    $where = ["c.parent_id IS NULL"];
    $params = [];

    if ($subjectId > 0) {
        if (!in_array($subjectId, $allowedSubs, true)) nis_json_err('غير مصرح لهذه المادة.', 403);
        $where[] = "sec.subject_id = ?";
        $params[] = $subjectId;
    } else {
        $in = implode(',', array_fill(0, count($allowedSubs), '?'));
        $where[] = "sec.subject_id IN ($in)";
        $params = array_merge($params, $allowedSubs);
    }

    if ($filter === 'pending') {
        $where[] = "c.status = 'pending'";
    } elseif ($filter === 'hidden') {
        $where[] = "c.status = 'hidden'";
    } elseif ($filter === 'delete_requests') {
        $where[] = "c.delete_requested = 1 AND c.status != 'deleted'";
    } elseif ($filter === 'unanswered') {
        $where[] = "c.status = 'visible' AND NOT EXISTS (SELECT 1 FROM edu_comments r WHERE r.parent_id = c.id AND r.status = 'visible')";
    }

    $sql = "SELECT c.*, s.student_code, g.group_code, lec.title AS lecture_title, sub.title AS subject_title, sub.id AS subject_id,
                   (SELECT COUNT(*) FROM edu_comment_revisions cr WHERE cr.comment_id = c.id) AS revision_count
            FROM edu_comments c
            JOIN edu_lectures lec ON lec.id = c.lecture_id
            JOIN edu_sections sec ON sec.id = lec.section_id
            JOIN edu_subjects sub ON sub.id = sec.subject_id
            LEFT JOIN edu_students s ON s.id = c.student_id
            LEFT JOIN edu_groups g ON g.id = s.group_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY c.is_pinned DESC, c.created_at DESC
            LIMIT 150";
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $comments = $st->fetchAll();

    if ($comments) {
        $cIds = array_map(fn($x) => (int)$x['id'], $comments);
        $in = implode(',', array_fill(0, count($cIds), '?'));
        $stR = $pdo->prepare("SELECT * FROM edu_comments WHERE parent_id IN ($in) ORDER BY created_at ASC");
        $stR->execute($cIds);
        $repliesByParent = [];
        foreach ($stR->fetchAll() as $r) {
            if (function_exists('nis_decrypt_comment_row')) $r = nis_decrypt_comment_row($r);
            $repliesByParent[(int)$r['parent_id']][] = $r;
        }
        foreach ($comments as &$c) {
            if (function_exists('nis_decrypt_comment_row')) $c = nis_decrypt_comment_row($c);
            $c['replies'] = $repliesByParent[(int)$c['id']] ?? [];
        }
        unset($c);
    }

    return $comments;
}

function nis_op_reply_comment(PDO $pdo, array $actor, int $parentId, string $body): array {
    if (!nis_has_perm($actor, 'can_reply_comments')) {
        nis_json_err('ليس لديك صلاحية الرد على التعليقات. اطلب الصلاحية من المشرف العام.', 403);
    }
    $body = mb_substr(trim($body), 0, 2000, 'UTF-8');
    if ($body === '') nis_json_err('اكتب الرد أولاً.');

    $st = $pdo->prepare(
        "SELECT c.*, sec.subject_id
         FROM edu_comments c
         JOIN edu_lectures l ON l.id = c.lecture_id
         JOIN edu_sections sec ON sec.id = l.section_id
         WHERE c.id = ? LIMIT 1"
    );
    $st->execute([$parentId]);
    $parent = $st->fetch();
    if (!$parent) nis_json_err('التعليق غير موجود.', 404);
    if (!nis_can_access_subject($pdo, $actor, (int)$parent['subject_id'])) {
        nis_json_err('التعليق خارج المواد المخصصة لك.', 403);
    }

    $now = date('Y-m-d H:i:s');
    $teacherId = $actor['role'] === 'teacher' ? (int)$actor['id'] : null;
    $leaderId  = $actor['role'] === 'leader'  ? (int)$actor['id'] : null;

    $pdo->prepare(
        "INSERT INTO edu_comments (lecture_id, parent_id, author_role, student_id, teacher_id, leader_id, author_name, body, status, created_at, updated_at)
         VALUES (:lid, :pid, :role, NULL, :tid, :ldid, :aname, :body, 'visible', :c, :u)"
    )->execute([
        ':lid'   => (int)$parent['lecture_id'],
        ':pid'   => $parentId,
        ':role'  => $actor['role'],
        ':tid'   => $teacherId,
        ':ldid'  => $leaderId,
        ':aname' => $actor['full_name'],
        ':body'  => nis_encrypt_field($body, 'comment'),
        ':c'     => $now,
        ':u'     => $now,
    ]);
    $newId = (int)$pdo->lastInsertId();
    nis_audit($pdo, $actor['role'], (int)$actor['id'], $actor['full_name'], 'comment_reply', 'comment', $newId, ['parent_id' => $parentId]);
    return ['id' => $newId];
}

function nis_op_moderate_comment(PDO $pdo, array $actor, int $commentId, string $decision, string $reason = ''): void {
    if (!nis_has_perm($actor, 'can_moderate_comments')) {
        nis_json_err('ليس لديك صلاحية إخفاء أو مراجعة التعليقات.', 403);
    }
    $st = $pdo->prepare(
        "SELECT c.*, sec.subject_id
         FROM edu_comments c
         JOIN edu_lectures l ON l.id = c.lecture_id
         JOIN edu_sections sec ON sec.id = l.section_id
         WHERE c.id = ? LIMIT 1"
    );
    $st->execute([$commentId]);
    $row = $st->fetch();
    if (!$row) nis_json_err('التعليق غير موجود.', 404);
    if (!nis_can_access_subject($pdo, $actor, (int)$row['subject_id'])) {
        nis_json_err('التعليق خارج صلاحياتك.', 403);
    }

    $now = date('Y-m-d H:i:s');
    if ($decision === 'pin') {
        $newPin = empty($row['is_pinned']) ? 1 : 0;
        $pdo->prepare("UPDATE edu_comments SET is_pinned = ?, updated_at = ? WHERE id = ?")->execute([$newPin, $now, $commentId]);
        nis_audit($pdo, $actor['role'], (int)$actor['id'], $actor['full_name'], 'comment_pin', 'comment', $commentId, ['pinned' => $newPin]);
        return;
    }

    $statusMap = ['approve' => 'visible', 'restore' => 'visible', 'hide' => 'hidden'];
    if (!isset($statusMap[$decision])) nis_json_err('إجراء غير صالح.');

    $pdo->prepare(
        "UPDATE edu_comments SET status = :st, moderated_by_role = :mr, moderated_reason = :rs, updated_at = :u WHERE id = :id"
    )->execute([
        ':st' => $statusMap[$decision],
        ':mr' => $actor['role'],
        ':rs' => mb_substr($reason, 0, 240, 'UTF-8'),
        ':u'  => $now,
        ':id' => $commentId,
    ]);
    nis_audit($pdo, $actor['role'], (int)$actor['id'], $actor['full_name'], 'comment_' . $decision, 'comment', $commentId, ['reason' => $reason]);
}

// ----------------------------------------------------------------------------
// Quiz Grades & Retake Unlocking (Boolean Lock Management)
// ----------------------------------------------------------------------------
function nis_op_quiz_grades(PDO $pdo, array $actor, int $quizId = 0): array {
    if (!nis_has_perm($actor, 'can_view_grades')) {
        nis_json_err('ليس لديك صلاحية عرض درجات الطلاب.', 403);
    }
    $allowedSubs = nis_get_assigned_subject_ids($pdo, $actor['role'], (int)$actor['id'], !empty($actor['all_subjects']));
    if (empty($allowedSubs)) return [];

    $params = [];
    $where = [];
    if ($quizId > 0) {
        $qz = $pdo->prepare("SELECT subject_id FROM edu_quizzes WHERE id = ?");
        $qz->execute([$quizId]);
        $subId = (int)$qz->fetchColumn();
        if (!$subId || !in_array($subId, $allowedSubs, true)) nis_json_err('غير مصرح.', 403);
        $where[] = "qa.quiz_id = ?";
        $params[] = $quizId;
    } else {
        $in = implode(',', array_fill(0, count($allowedSubs), '?'));
        $where[] = "q.subject_id IN ($in)";
        $params = $allowedSubs;
    }

    // Leaders only see students in their assigned groups (unless CEO/Teacher)
    if ($actor['role'] === 'leader') {
        $gIds = $actor['group_ids'] ?? [];
        if (empty($gIds)) return [];
        $inG = implode(',', array_fill(0, count($gIds), '?'));
        $where[] = "s.group_id IN ($inG)";
        $params = array_merge($params, $gIds);
    }

    $sql = "SELECT qa.id, qa.quiz_id, qa.student_id, qa.score, qa.total_questions, qa.percent, qa.passed, qa.duration_sec, qa.submitted_at,
                   s.student_code, s.full_name AS student_name, g.group_code,
                   q.title AS quiz_title, sub.title AS subject_title,
                   COALESCE(ql.is_taken, 1) AS is_taken, COALESCE(ql.retake_unlocked, 0) AS retake_unlocked, COALESCE(ql.attempts_count, 1) AS attempts_count
            FROM edu_quiz_attempts qa
            JOIN edu_students s ON s.id = qa.student_id
            LEFT JOIN edu_groups g ON g.id = s.group_id
            JOIN edu_quizzes q ON q.id = qa.quiz_id
            JOIN edu_subjects sub ON sub.id = q.subject_id
            LEFT JOIN edu_quiz_locks ql ON ql.student_id = qa.student_id AND ql.quiz_id = qa.quiz_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY qa.submitted_at DESC
            LIMIT 250";
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

function nis_op_toggle_retake(PDO $pdo, array $actor, int $studentId, int $quizId, bool $unlock): void {
    if (!nis_has_perm($actor, 'can_unlock_retakes')) {
        nis_json_err('فتح إعادة الامتحان حصري للمشرف العام (أو من يأذن له بصلاحية فتح الإعادة).', 403);
    }
    $qz = $pdo->prepare("SELECT subject_id, title FROM edu_quizzes WHERE id = ?");
    $qz->execute([$quizId]);
    $qRow = $qz->fetch();
    if (!$qRow || !nis_can_access_subject($pdo, $actor, (int)$qRow['subject_id'])) {
        nis_json_err('الاختبار غير صالح أو غير مصرح به.', 403);
    }
    if (($actor['role'] ?? '') === 'leader') {
        $gIds = $actor['group_ids'] ?? [];
        $stStu = $pdo->prepare("SELECT group_id FROM edu_students WHERE id = ? LIMIT 1");
        $stStu->execute([$studentId]);
        $stuGid = (int)$stStu->fetchColumn();
        if (empty($gIds) || !in_array($stuGid, $gIds, true)) {
            nis_json_err('هذا الطالب خارج المجموعات المخصصة لك.', 403);
        }
    }

    $now = date('Y-m-d H:i:s');
    $val = $unlock ? 1 : 0;
    $stmt = $pdo->prepare(
        "INSERT INTO edu_quiz_locks (student_id, quiz_id, is_taken, retake_unlocked, attempts_count, unlocked_by_role, unlocked_by_name, unlocked_at, updated_at)
         VALUES (:sid, :qid, 1, :ru, 1, :ur, :un, :ua, :up)
         ON DUPLICATE KEY UPDATE
           retake_unlocked = VALUES(retake_unlocked),
           unlocked_by_role = VALUES(unlocked_by_role),
           unlocked_by_name = VALUES(unlocked_by_name),
           unlocked_at = VALUES(unlocked_at),
           updated_at = VALUES(updated_at)"
    );
    $stmt->execute([
        ':sid' => $studentId, ':qid' => $quizId, ':ru' => $val,
        ':ur'  => $actor['role'], ':un' => $actor['full_name'],
        ':ua'  => $unlock ? $now : null, ':up' => $now,
    ]);
    nis_audit($pdo, $actor['role'], (int)$actor['id'], $actor['full_name'], $unlock ? 'quiz_retake_unlock' : 'quiz_retake_relock', 'quiz', $quizId, ['student_id' => $studentId, 'quiz_title' => $qRow['title']]);
}
