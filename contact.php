<?php
/**
 * ============================================================================
 * منصة نظم المعلومات — Dedicated Standalone Contact Page (V3 Hardened + Modal Themes)
 * ============================================================================
 */
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

nis_enable_gzip();
nis_start_session();
nis_session_readonly_release();
nis_send_security_headers(true);

$pdo = nis_db();
if (function_exists('nis_waf_inspect_request')) nis_waf_inspect_request($pdo, 'contact', false);
$settings = nis_get_settings($pdo);

$nameAr   = $settings['platform_name_ar'] ?? 'منصة نظم المعلومات';
$nameEn   = $settings['platform_name_en'] ?? 'NIS Learning Platform';
$waNum    = preg_replace('/[^0-9]/', '', (string)($settings['contact_whatsapp'] ?? '201022623041'));
$phone    = $settings['contact_phone'] ?? '+20 10 22623041';
$email    = $settings['contact_email'] ?? 'support@nis-platform.edu';
$hours    = $settings['contact_hours'] ?? '';
$note     = $settings['contact_note'] ?? '';
$defTheme = $settings['default_theme'] ?? 'bright-classroom';
$v        = NIS_ASSET_VER;
?>
<!DOCTYPE html>
<html lang="en" dir="ltr" data-theme="<?= nis_e($defTheme) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Official Support Desk — <?= nis_e($nameAr) ?>">
    <meta name="theme-color" content="#1D63ED">
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='16' fill='%231D63ED'/%3E%3Ctext x='32' y='41' text-anchor='middle' font-family='sans-serif' font-weight='800' font-size='24' fill='%23fff'%3ENIS%3C/text%3E%3C/svg%3E">
    <title>Contact — <?= nis_e($nameAr) ?></title>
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
                <button type="button" class="btn btn-ghost btn-sm theme-trigger-btn" id="btn-open-themes" aria-label="Change Theme">Themes</button>
                <a href="privacy.php" class="btn btn-ghost btn-sm">Privacy</a>
                <a href="index.php" class="btn btn-primary btn-sm">← Back to Platform</a>
            </div>
        </div>
    </header>

    <main class="contact-main">
        <section class="contact-hero card">
            <div class="contact-eyebrow">Official Support Desk</div>
            <h1 class="bidi-auto" dir="auto">تواصل مع إدارة <?= nis_e($nameAr) ?></h1>
            <p class="contact-subtitle bidi-auto" dir="auto"><?= nis_e($note) ?></p>

            <div class="contact-grid">
                <div class="contact-card">
                    <div class="contact-icon wa">WA</div>
                    <div class="contact-meta">
                        <span class="contact-label">WhatsApp Direct</span>
                        <strong class="mono-num" dir="ltr"><?= nis_e($phone) ?></strong>
                        <a class="btn btn-primary btn-sm" target="_blank" rel="noopener noreferrer"
                           href="https://wa.me/<?= nis_e($waNum) ?>?text=<?= rawurlencode('السلام عليكم، أحتاج مساعدة بخصوص ' . $nameAr) ?>">
                            Open WhatsApp Chat
                        </a>
                    </div>
                </div>

                <div class="contact-card">
                    <div class="contact-icon tel">TEL</div>
                    <div class="contact-meta">
                        <span class="contact-label">Phone Call</span>
                        <strong class="mono-num" dir="ltr"><?= nis_e($phone) ?></strong>
                        <a class="btn btn-outline btn-sm" href="tel:<?= nis_e(preg_replace('/[^0-9+]/', '', $phone)) ?>">
                            Call Now
                        </a>
                    </div>
                </div>

                <div class="contact-card">
                    <div class="contact-icon mail">@</div>
                    <div class="contact-meta">
                        <span class="contact-label">Email Support</span>
                        <strong dir="ltr"><?= nis_e($email) ?></strong>
                        <a class="btn btn-outline btn-sm" href="mailto:<?= nis_e($email) ?>">
                            Send Email
                        </a>
                    </div>
                </div>
            </div>

            <?php if ($hours !== ''): ?>
            <div class="contact-hours-box">
                <span class="badge badge-info">Working Hours</span>
                <span class="bidi-auto" dir="auto"><?= nis_e($hours) ?></span>
            </div>
            <?php endif; ?>
        </section>
    </main>

    <script defer src="assets/js/core.js?v=<?= $v ?>"></script>
    <script defer src="assets/js/contact_init.js?v=<?= $v ?>"></script>
</body>
</html>
