<?php
if (!defined('NIS_APP')) { http_response_code(403); exit('Forbidden'); }
$nameAr   = $settings['platform_name_ar'] ?? 'منصة نظم المعلومات';
$defTheme = $settings['default_theme'] ?? 'bright-classroom';
$v        = NIS_ASSET_VER;
$ceoAuth  = !empty($initialCeo);
$ceoName  = $ceoAuth ? (string)($initialCeo['full_name'] ?? 'CEO') : 'CEO';
?>
<!DOCTYPE html>
<html lang="en" dir="ltr" data-theme="<?= nis_e($defTheme) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="CEO Master Command Center — <?= nis_e($nameAr) ?>">
    <meta name="theme-color" content="#1D63ED">
    <meta name="csrf-token" content="<?= nis_e($csrf) ?>">
    <meta name="nis-cipher-key" content="<?= nis_e($GLOBALS['NIS_ACTIVE_WIRE_KEY'] ?? '') ?>">
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='16' fill='%231D63ED'/%3E%3Ctext x='32' y='41' text-anchor='middle' font-family='sans-serif' font-weight='800' font-size='22' fill='%23fff'%3ECEO%3C/text%3E%3C/svg%3E">
    <title>CEO Command Center — <?= nis_e($nameAr) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <script src="assets/js/theme_preload.js?v=<?= $v ?>"></script>
    <link rel="stylesheet" href="assets/css/themes.css?v=<?= $v ?>">
    <link rel="stylesheet" href="assets/css/base.css?v=<?= $v ?>">
    <link rel="stylesheet" href="assets/css/student.css?v=<?= $v ?>">
    <link rel="stylesheet" href="assets/css/admin.css?v=<?= $v ?>">
</head>
<body data-default-theme="<?= nis_e($defTheme) ?>" data-portal="ceo">

    <header class="topbar">
        <div class="topbar-inner">
            <div class="brand-lockup">
                <span class="brand-badge">CEO</span>
                <span class="brand-text">
                    <strong class="bidi-auto" dir="auto"><?= nis_e($nameAr) ?> — لوحة المشرف العام</strong>
                    <small>CEO Master Command Center</small>
                </span>
            </div>
            <div class="topbar-actions">
                <button type="button" class="theme-trigger-btn" id="btn-open-themes" aria-label="Choose Theme">Themes</button>
                <a href="index.php" target="_blank" rel="noopener noreferrer" class="btn btn-ghost btn-sm">Student View ↗</a>
                <a href="contact.php" target="_blank" rel="noopener noreferrer" class="btn btn-ghost btn-sm">Contact Page ↗</a>
                <span class="badge badge-danger<?= $ceoAuth ? '' : ' hidden' ?>" id="ceo-top-badge"><?= nis_e($ceoName) ?></span>
                <button type="button" class="btn btn-outline btn-sm<?= $ceoAuth ? '' : ' hidden' ?>" id="btn-ceo-logout">Logout</button>
            </div>
        </div>
    </header>

    <!-- CEO LOGIN (EXECUTIVE SPLIT ARCHITECTURAL SHOWCASE) -->
    <section class="auth-split-wrap<?= $ceoAuth ? ' hidden' : '' ?>" id="ceo-login-view">
        <div class="auth-split">
            <div class="auth-showcase">
                <div class="auth-showcase-top">
                    <span class="auth-eyebrow">Executive Governance</span>
                    <h2>CEO Command Center</h2>
                    <p class="bidi-auto" dir="auto">السيطرة المركزية الكاملة على المناهج، الطلاب، الصلاحيات، جدار الحماية، والبوابات الإدارية.</p>
                </div>
                <div class="auth-feature-list">
                    <div class="auth-feature-item">
                        <span class="auth-feature-ico">📚</span>
                        <div>
                            <strong>Curriculum &amp; Academic Control</strong>
                            <small>Manage subjects, sections, lectures, exams &amp; retake policies</small>
                        </div>
                    </div>
                    <div class="auth-feature-item">
                        <span class="auth-feature-ico">📊</span>
                        <div>
                            <strong>Live Executive Telemetry</strong>
                            <small>Cohort analytics, device monitor, &amp; RBAC matrix control</small>
                        </div>
                    </div>
                    <div class="auth-feature-item">
                        <span class="auth-feature-ico">🛡</span>
                        <div>
                            <strong>Security &amp; Portal Firewall</strong>
                            <small>Real IP / HW tracking, Geo-IP guard &amp; strict academic rules</small>
                        </div>
                    </div>
                </div>
            </div>
            <div class="auth-form-pane">
                <div class="auth-header">
                    <div class="brand-badge">CEO</div>
                    <h1>Authenticate as CEO</h1>
                    <p class="bidi-auto" dir="auto">بوابة الإدارة العليا — تسجيل دخول المشرف العام</p>
                </div>
                <form id="ceo-login-form">
                    <div class="form-group">
                        <label for="ceo-user">CEO Username</label>
                        <input type="text" id="ceo-user" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label for="ceo-pass">CEO Password</label>
                        <input type="password" id="ceo-pass" class="form-control" required>
                    </div>
                    <button type="submit" class="btn btn-primary btn-block">Authenticate as CEO</button>
                </form>
            </div>
        </div>
    </section>

    <!-- CEO WORKSPACE -->
    <div class="admin-shell<?= $ceoAuth ? '' : ' hidden' ?>" id="ceo-app-view">
        <div class="mobile-menu-bar">
            <strong>CEO Command Menu</strong>
            <button type="button" class="btn btn-outline btn-sm" id="btn-ceo-mobile-nav">☰ Sections</button>
        </div>

        <aside class="admin-sidebar" id="ceo-sidebar">
            <div class="sidebar-profile-box">
                <strong>CEO Command Center</strong>
                <small>Executive &amp; Security Control</small>
            </div>
            <div class="sidebar-section-label">Executive Overview</div>
            <button type="button" class="side-nav-btn active" data-sec="dashboard">Dashboard &amp; KPIs</button>

            <div class="sidebar-section-label">Education Content</div>
            <button type="button" class="side-nav-btn" data-sec="subjects">Subjects &amp; Draft Gate</button>
            <button type="button" class="side-nav-btn" data-sec="curriculum">Sections, Lectures &amp; Files</button>
            <button type="button" class="side-nav-btn" data-sec="quizzes">Quizzes &amp; Retake Unlocks</button>

            <div class="sidebar-section-label">People &amp; Access Control</div>
            <button type="button" class="side-nav-btn" data-sec="students">Students Roster (2,223+)</button>
            <button type="button" class="side-nav-btn" data-sec="groups">Study Groups (NG+)</button>
            <button type="button" class="side-nav-btn" data-sec="teachers">Teachers Directory</button>
            <button type="button" class="side-nav-btn" data-sec="leaders">Group Leaders</button>
            <button type="button" class="side-nav-btn" data-sec="permissions">Permissions Control Matrix</button>

            <div class="sidebar-section-label">Moderation &amp; Security</div>
            <button type="button" class="side-nav-btn" data-sec="comments">Comments &amp; Delete Queue <span class="badge badge-danger hidden" id="ceo-del-badge">0</span></button>
            <button type="button" class="side-nav-btn" data-sec="profanity">Bad-Word Filter &amp; Strikes</button>
            <button type="button" class="side-nav-btn" data-sec="devices">Multi-Device Monitor <span class="badge badge-warning hidden" id="ceo-dev-badge">0</span></button>

            <div class="sidebar-section-label">Communication &amp; System</div>
            <button type="button" class="side-nav-btn" data-sec="messages">Chats &amp; Broadcasts <span class="badge badge-danger hidden" id="ceo-msg-badge">0</span></button>
            <button type="button" class="side-nav-btn" data-sec="settings">Settings &amp; Hidden Portals</button>
            <button type="button" class="side-nav-btn" data-sec="logs">Global Audit Logs</button>
        </aside>

        <main class="admin-main" id="ceo-main-content"></main>
    </div>

    <script defer src="assets/js/core.js?v=<?= $v ?>"></script>
    <script defer src="assets/js/charts.js?v=<?= $v ?>"></script>
    <script defer src="assets/js/staff_tools.js?v=<?= $v ?>"></script>
    <script defer src="assets/js/ceo.js?v=<?= $v ?>"></script>
</body>
</html>
