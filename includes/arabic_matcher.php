<?php
/**
 * ============================================================================
 * منصة نظم المعلومات — Smart Arabic Name Normalizer & Student Matcher
 * ============================================================================
 */

if (!defined('NIS_APP')) { http_response_code(403); exit('Forbidden'); }

function nis_normalize_digits(string $str): string {
    $s = preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}\x{2066}-\x{2069}\x{FEFF}\s]+/u', '', $str);
    return str_replace(
        ['٠','١','٢','٣','٤','٥','٦','٧','٨','٩','۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'],
        ['0','1','2','3','4','5','6','7','8','9','0','1','2','3','4','5','6','7','8','9'],
        (string)$s
    );
}

function nis_normalize_ar(string $str): string {
    // Strip invisible bidi/zero-width marks & non-breaking spaces (common when copy-pasting from PDF/WhatsApp)
    $s = preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}\x{2066}-\x{2069}\x{FEFF}]/u', '', $str);
    $s = str_replace("\xC2\xA0", ' ', (string)$s);
    $s = preg_replace('/\s+/u', ' ', trim($s));
    // Remove Arabic tashkeel & tatweel
    $s = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', (string)$s);
    $s = str_replace(['أ','إ','آ','ٱ','ة','ى','ؤ','ئ','ی','ک'], ['ا','ا','ا','ا','ه','ي','و','ي','ي','ك'], $s);
    // Normalize common Egyptian spelling variation (يحيي <-> يحي)
    $s = preg_replace('/\bيحيي\b/u', 'يحي', $s);
    // Merge common Egyptian compound names (عبد X, ابو X, X الله, X الدين, etc.)
    $s = preg_replace('/\b(عبد|ابو)\s+([\p{Arabic}]{2,})/u', '$1$2', (string)$s);
    $s = preg_replace('/\b([\p{Arabic}]{2,})\s+(الله|الدين)\b/u', '$1$2', (string)$s);
    $s = preg_replace('/\b(سيد|نور|عز|بدر|محي|شمس|زين|سيف|جمال|صلاح|عماد|حسام|علاء|بهاء|ضياء|فخر|نجم|خير|تاج)\s+(ال|احمد)/u', '$1$2', (string)$s);
    $s = mb_strtolower((string)$s, 'UTF-8');
    return preg_replace('/\s+/u', ' ', trim($s));
}

function nis_ar_tokens_equal(string $a, string $b): bool {
    if ($a === $b) return true;
    $sa = (mb_strlen($a, 'UTF-8') >= 5 && mb_substr($a, 0, 2, 'UTF-8') === 'ال') ? mb_substr($a, 2, null, 'UTF-8') : $a;
    $sb = (mb_strlen($b, 'UTF-8') >= 5 && mb_substr($b, 0, 2, 'UTF-8') === 'ال') ? mb_substr($b, 2, null, 'UTF-8') : $b;
    return $sa === $sb;
}

function nis_names_match(string $inputName, string $registeredName): bool {
    $inNorm  = nis_normalize_ar($inputName);
    $regNorm = nis_normalize_ar($registeredName);
    if ($inNorm === '' || $regNorm === '') return false;

    if ($inNorm === $regNorm) return true;
    if (str_replace(' ', '', $inNorm) === str_replace(' ', '', $regNorm)) return true;

    $inToks  = preg_split('/\s+/u', $inNorm);
    $regToks = preg_split('/\s+/u', $regNorm);
    if (!$inToks || !$regToks) return false;

    // Allow 3+ word (or full if registered is shorter) ordered subsequence matching same first name
    $minTokens = min(3, count($regToks));
    if (count($inToks) >= $minTokens && nis_ar_tokens_equal($inToks[0], $regToks[0])) {
        $pos = 0;
        $matched = 0;
        foreach ($inToks as $tk) {
            for ($j = $pos; $j < count($regToks); $j++) {
                if (nis_ar_tokens_equal($regToks[$j], $tk)) {
                    $matched++;
                    $pos = $j + 1;
                    break;
                }
            }
        }
        if ($matched === count($inToks) && $matched >= $minTokens) {
            return true;
        }
    }

    return false;
}

function nis_match_student_db(PDO $pdo, string $inputName, string $inputCode): ?array {
    $code = nis_normalize_digits($inputCode);
    if ($code === '') return null;

    $stmt = $pdo->prepare(
        "SELECT s.*, g.group_code, g.group_name, COALESCE(g.is_default, 1) AS group_is_default
         FROM edu_students s
         LEFT JOIN edu_groups g ON g.id = s.group_id
         WHERE LOWER(s.student_code) = LOWER(:code)
         LIMIT 1"
    );
    $stmt->execute([':code' => $code]);
    $row = $stmt->fetch();

    // Self-heal guard: if edu_students is completely empty (e.g. previous host timeout or stale .bootstrapped),
    // fast-import students.php in chunked batches (< 0.3s) and retry once!
    if (!$row) {
        $hasAny = (bool)$pdo->query("SELECT 1 FROM edu_students LIMIT 1")->fetchColumn();
        if (!$hasAny && function_exists('nis_import_students_from_php')) {
            try {
                nis_import_students_from_php($pdo);
                $stmt->execute([':code' => $code]);
                $row = $stmt->fetch();
            } catch (Throwable $e) {}
        }
    }

    if (!$row) return null;

    if (!nis_names_match($inputName, (string)$row['full_name'])) {
        return null;
    }

    return $row;
}
