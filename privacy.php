<?php
/**
 * ============================================================================
 * منصة نظم المعلومات — Privacy Policy & Data Protection Page (GDPR Compliant)
 * ============================================================================
 */
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

nis_enable_gzip();
nis_start_session();
nis_session_readonly_release();
nis_send_security_headers(true);

$pdo = nis_db();
if (function_exists('nis_waf_inspect_request')) nis_waf_inspect_request($pdo, 'privacy', false);
$settings = nis_get_settings($pdo);

$nameAr   = $settings['platform_name_ar'] ?? 'منصة نظم المعلومات';
$nameEn   = $settings['platform_name_en'] ?? 'NIS Learning Platform';
$email    = $settings['contact_email'] ?? 'support@nis-platform.edu';
$defTheme = $settings['default_theme'] ?? 'bright-classroom';
$v        = NIS_ASSET_VER;
?>
<!DOCTYPE html>
<html lang="en" dir="ltr" data-theme="<?= nis_e($defTheme) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Privacy Policy &amp; Data Protection — <?= nis_e($nameAr) ?>">
    <meta name="theme-color" content="#1D63ED">
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='16' fill='%231D63ED'/%3E%3Ctext x='32' y='41' text-anchor='middle' font-family='sans-serif' font-weight='800' font-size='24' fill='%23fff'%3ENIS%3C/text%3E%3C/svg%3E">
    <title>Privacy Policy — <?= nis_e($nameAr) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <script src="assets/js/theme_preload.js?v=<?= $v ?>"></script>
    <link rel="stylesheet" href="assets/css/themes.css?v=<?= $v ?>">
    <link rel="stylesheet" href="assets/css/base.css?v=<?= $v ?>">
    <link rel="stylesheet" href="assets/css/student.css?v=<?= $v ?>">
</head>
<body data-default-theme="<?= nis_e($defTheme) ?>">
    <header class="topbar">
        <div class="topbar-inner">
            <a href="index.php" class="brand-lockup">
                <span class="brand-badge">NIS</span>
                <span class="brand-text">
                    <strong class="bidi-auto" dir="auto"><?= nis_e($nameAr) ?></strong>
                    <small><?= nis_e($nameEn) ?></small>
                </span>
            </a>
            <div class="topbar-actions">
                <button type="button" class="theme-trigger-btn" id="btn-open-themes" aria-label="Change Theme">Themes</button>
                <a href="contact.php" class="btn btn-ghost btn-sm">Contact</a>
                <a href="index.php" class="btn btn-primary btn-sm">← Back to Platform</a>
            </div>
        </div>
    </header>

    <main class="contact-main">
        <section class="contact-hero card" style="text-align:left;">
            <div class="contact-eyebrow">Privacy &amp; Data Protection</div>
            <h1 class="bidi-auto" dir="auto" style="margin-bottom:8px;">سياسة الخصوصية وحماية البيانات — Privacy Policy</h1>
            <p class="contact-subtitle bidi-auto" dir="auto">
                تلتزم <?= nis_e($nameAr) ?> (<?= nis_e($nameEn) ?>) بحماية خصوصية الطلاب وأعضاء هيئة التدريس وتطبيق أعلى معايير الأمان وحماية البيانات الحديثة.
            </p>

            <div style="display:grid;gap:16px;margin-top:20px;">
                <article class="card card-pad">
                    <h2 style="margin:0 0 8px;font-size:1.05rem;">1. Data We Collect — البيانات التي يتم حفظها</h2>
                    <p class="bidi-auto" dir="auto" style="color:var(--text-muted);line-height:1.75;margin:0;">
                        نحفظ فقط البيانات التعليمية الأساسية اللازمة لتشغيل المنصة: الاسم المسجل بالكشف، الكود الجامعي، المجموعة الدراسية، سجل تقدم مشاهدة المحاضرات، درجات الاختبارات، التعليقات والرسائل التعليمية، ومعرف الجهاز الأمني لمنع مشاركة الحسابات غير المصرح بها.
                    </p>
                </article>

                <article class="card card-pad">
                    <h2 style="margin:0 0 8px;font-size:1.05rem;">2. Strictly Necessary Cookies — ملفات الارتباط الأساسية فقط</h2>
                    <p class="bidi-auto" dir="auto" style="color:var(--text-muted);line-height:1.75;margin:0;">
                        تستخدم المنصة ملفات ارتباط تقنية أساسية فقط لإدارة جلسة الدخول وحماية حساب الطالب من الاستخدام غير المصرح به. لا نستخدم أي ملفات تتبع إعلانية أو ملفات طرف ثالث للتسويق.
                    </p>
                </article>

                <article class="card card-pad">
                    <h2 style="margin:0 0 8px;font-size:1.05rem;">3. Privacy &amp; Data Protection — حماية البيانات والخصوصية</h2>
                    <p class="bidi-auto" dir="auto" style="color:var(--text-muted);line-height:1.75;margin:0;">
                        جميع الاتصالات والبيانات الدراسية وسجلات الحضور والدرجات محفوظة وفق أفضل ممارسات الحماية الرقمية والخصوصية التعليمية لضمان سلامة حسابات الطلاب وأعضاء هيئة التدريس.
                    </p>
                </article>

                <article class="card card-pad">
                    <h2 style="margin:0 0 8px;font-size:1.05rem;">4. Your Rights &amp; Contact — حقوقك والتواصل</h2>
                    <p class="bidi-auto" dir="auto" style="color:var(--text-muted);line-height:1.75;margin:0;">
                        يحق لأي طالب أو مستخدم طلب مراجعة بياناته أو تصحيحها أو الاستفسار عنها عبر <a href="contact.php" style="color:var(--primary);font-weight:700;">صفحة التواصل الرسمية</a> أو عبر البريد الإلكتروني: <strong dir="ltr"><?= nis_e($email) ?></strong>.
                    </p>
                </article>
            </div>
        </section>
    </main>

    <script defer src="assets/js/core.js?v=<?= $v ?>"></script>
    <script defer src="assets/js/contact_init.js?v=<?= $v ?>"></script>
</body>
</html>
