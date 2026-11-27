<?php
/**
 * ============================================================================
 * منصة نظم المعلومات — Granular CEO Permission Matrix Engine (V4)
 * Controls exact per-Teacher and per-Leader capabilities + chat channels
 * ============================================================================
 */

if (!defined('NIS_APP')) { http_response_code(403); exit('Forbidden'); }

function nis_permission_catalog(): array {
    return [
        'can_reply_comments'    => ['label_ar' => 'الرد على تعليقات الطلاب',         'label_en' => 'Reply to Comments'],
        'can_moderate_comments' => ['label_ar' => 'إخفاء ومراجعة التعليقات',         'label_en' => 'Moderate Comments'],
        'can_edit_quizzes'      => ['label_ar' => 'إنشاء وتعديل وحذف الامتحانات',    'label_en' => 'Manage Quizzes'],
        'can_upload_files'      => ['label_ar' => 'رفع صور وملفات TXT / PDF',        'label_en' => 'Upload Files'],
        'can_manage_content'    => ['label_ar' => 'إضافة وتعديل السكاشن والمحاضرات',  'label_en' => 'Manage Lectures'],
        'can_unlock_retakes'    => ['label_ar' => 'فتح إعادة الامتحان للطلاب',       'label_en' => 'Unlock Quiz Retakes'],
        'can_view_grades'       => ['label_ar' => 'الاطلاع على درجات الامتحانات',     'label_en' => 'View Quiz Grades'],
        'can_message_students'  => ['label_ar' => 'التواصل والمحادثة مع الطلاب',     'label_en' => 'Chat with Students'],
        'can_message_leaders'   => ['label_ar' => 'التواصل مع القادة',               'label_en' => 'Chat with Leaders'],
        'can_message_teachers'  => ['label_ar' => 'التواصل مع المدرسين',             'label_en' => 'Chat with Teachers'],
        'can_message_ceo'       => ['label_ar' => 'التواصل الخاص مع المشرف العام',   'label_en' => 'Chat with CEO'],
    ];
}

function nis_default_permissions(string $role): array {
    if ($role === 'teacher') {
        return [
            'can_reply_comments'    => true,
            'can_moderate_comments' => true,
            'can_edit_quizzes'      => true,
            'can_upload_files'      => false,
            'can_manage_content'    => false,
            'can_unlock_retakes'    => false,
            'can_view_grades'       => true,
            'can_message_students'  => true,
            'can_message_leaders'   => true,
            'can_message_teachers'  => true,
            'can_message_ceo'       => true,
        ];
    }
    if ($role === 'leader') {
        return [
            'can_reply_comments'    => true,
            'can_moderate_comments' => false,
            'can_edit_quizzes'      => false,
            'can_upload_files'      => false,
            'can_manage_content'    => false,
            'can_unlock_retakes'    => false,
            'can_view_grades'       => true,
            'can_message_students'  => true,
            'can_message_leaders'   => true,
            'can_message_teachers'  => true,
            'can_message_ceo'       => true,
        ];
    }
    $all = [];
    foreach (array_keys(nis_permission_catalog()) as $k) {
        $all[$k] = true;
    }
    return $all;
}

function nis_decode_permissions(?string $json, string $role): array {
    $base = nis_default_permissions($role);
    if (!$json) return $base;
    $decoded = json_decode($json, true);
    if (!is_array($decoded)) return $base;
    foreach ($base as $k => $v) {
        if (array_key_exists($k, $decoded)) {
            $base[$k] = (bool)$decoded[$k];
        }
    }
    return $base;
}

function nis_sanitize_permissions(array $input): array {
    $clean = [];
    foreach (array_keys(nis_permission_catalog()) as $k) {
        $clean[$k] = !empty($input[$k]);
    }
    return $clean;
}

function nis_has_perm(array $actor, string $perm): bool {
    if (($actor['role'] ?? '') === 'ceo') return true;
    return !empty($actor['permissions'][$perm]);
}

function nis_get_assigned_subject_ids(PDO $pdo, string $role, int $userId, bool $allSubjects = false): array {
    if ($role === 'ceo' || $allSubjects) {
        return array_map('intval', $pdo->query("SELECT id FROM edu_subjects ORDER BY sort_order, id")->fetchAll(PDO::FETCH_COLUMN));
    }
    if ($role === 'teacher') {
        $st = $pdo->prepare("SELECT subject_id FROM edu_teacher_subjects WHERE teacher_id = ?");
        $st->execute([$userId]);
        return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    }
    if ($role === 'leader') {
        $st = $pdo->prepare("SELECT subject_id FROM edu_leader_subjects WHERE leader_id = ?");
        $st->execute([$userId]);
        return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    }
    return [];
}

function nis_can_access_subject(PDO $pdo, array $actor, int $subjectId): bool {
    if (($actor['role'] ?? '') === 'ceo') return true;
    if (!empty($actor['all_subjects'])) return true;
    $ids = nis_get_assigned_subject_ids($pdo, (string)$actor['role'], (int)$actor['id'], false);
    return in_array($subjectId, $ids, true);
}
