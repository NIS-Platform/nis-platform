<?php
/**
 * ============================================================================
 * منصة نظم المعلومات — Anti-Bypass Profanity & Bad-Word Filter Engine
 * ============================================================================
 */

if (!defined('NIS_APP')) { http_response_code(403); exit('Forbidden'); }

function nis_profanity_normalize(string $text): string {
    $s = mb_strtolower(mb_substr(trim($text), 0, 4000, 'UTF-8'), 'UTF-8');
    // Remove Arabic diacritics, tatweel, zero-width & BiDi control chars
    $s = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}]/u', '', $s);
    // Normalize Arabic + Persian/Urdu homoglyph variants
    $s = str_replace(['أ','إ','آ','ٱ','ة','ى','ؤ','ئ','ی','ک','گ','پ','چ','ژ'], ['ا','ا','ا','ا','ه','ي','و','ي','ي','ك','ك','ب','ج','ز'], (string)$s);
    // Normalize common English/symbol leetspeak tricks
    $s = str_replace(['@', '$', '!', '|'], ['a', 's', 'i', 'i'], $s);
    // Collapse punctuation to spaces
    $s = preg_replace('/[^\p{Arabic}a-z0-9\s]+/u', ' ', $s);
    // Collapse 2+ consecutive identical letters (e.g. كككللبب -> كلب, fuuuuck -> fuck)
    $s = preg_replace('/(.)\1+/u', '$1', (string)$s);
    return trim((string)preg_replace('/\s+/u', ' ', (string)$s));
}

function nis_check_profanity(PDO $pdo, string $text): ?array {
    $normSpaced = nis_profanity_normalize($text);
    if ($normSpaced === '') return null;
    $normCompact = str_replace(' ', '', $normSpaced);
    $tokens = preg_split('/\s+/u', $normSpaced) ?: [];

    // Also test a Franco-to-English digit map for compact checks
    $words = $pdo->query("SELECT id, word, normalized_word FROM edu_banned_words")->fetchAll();
    foreach ($words as $row) {
        $bw = trim((string)$row['normalized_word']);
        if ($bw === '') continue;
        $bwCompact = str_replace(' ', '', $bw);
        $len = mb_strlen($bwCompact, 'UTF-8');

        // Exact token match
        if (in_array($bw, $tokens, true)) {
            return ['word' => $row['word'], 'normalized' => $bw];
        }

        // Phrase match with spaces
        if (strpos($bw, ' ') !== false && mb_strpos($normSpaced, $bw, 0, 'UTF-8') !== false) {
            return ['word' => $row['word'], 'normalized' => $bw];
        }

        // For 3+ character words, check substring in spaced text (or compact text for >= 4 chars to catch k.a.l.b / f u c k)
        if ($len >= 4) {
            if (mb_strpos($normSpaced, $bwCompact, 0, 'UTF-8') !== false || mb_strpos($normCompact, $bwCompact, 0, 'UTF-8') !== false) {
                return ['word' => $row['word'], 'normalized' => $bw];
            }
        } elseif ($len === 3) {
            // 3-char words: check token match or standalone boundary to avoid false positives inside innocent words
            foreach ($tokens as $tk) {
                if ($tk === $bwCompact || mb_strpos($tk, 'ال' . $bwCompact, 0, 'UTF-8') === 0) {
                    return ['word' => $row['word'], 'normalized' => $bw];
                }
            }
            // Catch spaced-out single letters like "ك ل ب" -> check if surrounded by single-char tokens
            $spacedLetters = implode(' ', preg_split('//u', $bwCompact, -1, PREG_SPLIT_NO_EMPTY));
            if ($spacedLetters !== '' && mb_strpos($normSpaced, $spacedLetters, 0, 'UTF-8') !== false) {
                return ['word' => $row['word'], 'normalized' => $bw];
            }
        }
    }

    return null;
}
