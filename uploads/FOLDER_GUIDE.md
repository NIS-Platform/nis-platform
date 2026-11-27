# `uploads/` Folder Guide — ملفات المحاضرات والصور المحمية

Every file uploaded by staff (`photos/`, `files/`, `quiz_images/`) lives here. **100% of direct HTTP access to `uploads/` is blocked** by [`uploads/.htaccess`](./.htaccess) (`Require all denied` + `Options -Indexes -ExecCGI`).

---

## Subfolders & Access Control

- `photos/` — Lecture diagrams and images (`jpg`, `jpeg`, `png`, `webp`, `gif`).
- `files/` — Lecture handouts and documents (`txt`, `pdf`).
- `quiz_images/` — Question illustration images linked in `edu_quiz_questions.question_image`.
- `.geo_cache/` *(runtime cache, git-ignored)* — Local cached GeoIP/VPN JSON verdicts keyed by SHA-256 of visitor IP.

## How Files Are Served Safely
1. Clients NEVER download directly from `/uploads/...` (blocked `403`).
2. Every download/preview goes through [`download.php`](../download.php), which checks:
   - IP Firewall Ban + Egypt-Only Anti-VPN
   - Authenticated session (`student`, `teacher`, `leader`, or `ceo`)
   - Subject assignment (for staff) OR Published + Sequential Unlock IDOR check (`nis_student_can_access_lecture`)
   - `realpath()` boundary guard preventing directory traversal
   - Strict `ETag` / `304 Not Modified` caching + `Content-Security-Policy: default-src 'none'; sandbox; frame-ancestors 'none'`.
