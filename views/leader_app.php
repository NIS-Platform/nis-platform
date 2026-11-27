<?php
if (!defined('NIS_APP')) { http_response_code(403); exit('Forbidden'); }
$nameAr   = $settings['platform_name_ar'] ?? 'منصة نظم المعلومات';
$defTheme = $settings['default_theme'] ?? 'bright-classroom';
$v        = NIS_ASSET_VER;
$ldrAuth  = !empty($initialLeader);
$ldrName  = $ldrAuth ? (string)($initialLeader['full_name'] ?? '') : '';
?>
<!DOCTYPE html>
<html lang="en" dir="ltr" data-theme="<?= nis_e($defTheme) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Group Leader Portal — <?= nis_e($nameAr) ?>">
    <meta name="theme-color" content="#DF5726">
    <meta name="csrf-token" content="<?= nis_e($csrf) ?>">
    <meta name="nis-cipher-key" content="<?= nis_e($GLOBALS['NIS_ACTIVE_WIRE_KEY'] ?? '') ?>">
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='16' fill='%23DF5726'/%3E%3Ctext x='32' y='41' text-anchor='middle' font-family='sans-serif' font-weight='800' font-size='22' fill='%23fff'%3ELDR%3C/text%3E%3C/svg%3E">
    <title>Group Leader Portal — <?= nis_e($nameAr) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <script src="assets/js/theme_preload.js?v=<?= $v ?>"></script>
    <link rel="stylesheet" href="assets/css/themes.css?v=<?= $v ?>">
    <link rel="stylesheet" href="assets/css/base.css?v=<?= $v ?>">
    <link rel="stylesheet" href="assets/css/student.css?v=<?= $v ?>">
    <link rel="stylesheet" href="assets/css/admin.css?v=<?= $v ?>">
</head>
<body data-default-theme="<?= nis_e($defTheme) ?>" data-portal="leader">

    <header class="topbar">
        <div class="topbar-inner">
            <div class="brand-lockup">
                <span class="brand-badge">LDR</span>
                <span class="brand-text">
                    <strong class="bidi-auto" dir="auto"><?= nis_e($nameAr) ?> — بوابة القادة</strong>
                    <small>Group Leader Portal</small>
                </span>
            </div>
            <div class="topbar-actions">
                <button type="button" class="theme-trigger-btn" id="btn-open-themes" aria-label="Choose Theme">Themes</button>
                <span class="badge badge-accent<?= $ldrAuth ? '' : ' hidden' ?>" id="leader-top-badge"><?= nis_e($ldrName) ?></span>
                <button type="button" class="btn btn-outline btn-sm<?= $ldrAuth ? '' : ' hidden' ?>" id="btn-leader-logout">Logout</button>
            </div>
        </div>
    </header>

    <!-- LEADER LOGIN (SPLIT ARCHITECTURAL SHOWCASE) -->
    <section class="auth-split-wrap<?= $ldrAuth ? ' hidden' : '' ?>" id="leader-login-view">
        <div class="auth-split">
            <div class="auth-showcase">
                <div class="auth-showcase-top">
                    <span class="auth-eyebrow">Cohort Leadership</span>
                    <h2>Group Leader Hub</h2>
                    <p class="bidi-auto" dir="auto">متابعة تقدم طلاب مجموعتك، تنسيق التواصل مع المدرسين، والإشراف على الأنشطة اليومية.</p>
                </div>
                <div class="auth-feature-list">
                    <div class="auth-feature-item">
                        <span class="auth-feature-ico">📈</span>
                        <div>
                            <strong>Cohort Engagement Pulse</strong>
                            <small class="bidi-auto" dir="auto">متابعة النشاط ونسب إكمال المحاضرات لطلاب المجموعة</small>
                        </div>
                    </div>
                    <div class="auth-feature-item">
                        <span class="auth-feature-ico">🎓</span>
                        <div>
                            <strong>Direct Student Guidance</strong>
                            <small class="bidi-auto" dir="auto">مراسلة طلاب مجموعتك ومساعدتهم والرد على الأسئلة</small>
                        </div>
                    </div>
                    <div class="auth-feature-item">
                        <span class="auth-feature-ico">🤝</span>
                        <div>
                            <strong>Faculty Coordination</strong>
                            <small class="bidi-auto" dir="auto">التنسيق المباشر مع أعضاء هيئة التدريس وقادة الجروبات</small>
                        </div>
                    </div>
                </div>
            </div>
            <div class="auth-form-pane">
                <div class="auth-header">
                    <div class="brand-badge">LDR</div>
                    <h1>Group Leader Sign In</h1>
                    <p class="bidi-auto" dir="auto">بوابة قادة المجموعات — أدخل بيانات الحساب للمتابعة</p>
                </div>
                <form id="leader-login-form">
                    <div class="form-group">
                        <label for="ldr-user">Username</label>
                        <input type="text" id="ldr-user" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label for="ldr-pass">Password</label>
                        <input type="password" id="ldr-pass" class="form-control" required>
                    </div>
                    <button type="submit" class="btn btn-primary btn-block">Sign In as Leader</button>
                </form>
            </div>
        </div>
    </section>

    <!-- LEADER WORKSPACE -->
    <div class="admin-shell<?= $ldrAuth ? '' : ' hidden' ?>" id="leader-app-view">
        <div class="mobile-menu-bar">
            <strong>Leader Menu</strong>
            <button type="button" class="btn btn-outline btn-sm" id="btn-ldr-mobile-nav">☰ Menu</button>
        </div>
        <aside class="admin-sidebar" id="leader-sidebar">
            <div class="sidebar-profile-box">
                <strong>Group Cohort Hub</strong>
                <small>Student Coordination</small>
            </div>
            <div class="sidebar-section-label">Group Workspace &amp; Chats</div>
            <button type="button" class="side-nav-btn active" data-sec="students">My Group Students</button>
            <button type="button" class="side-nav-btn" data-sec="leader-chat" id="ldr-nav-leader-chat">Chat with Leaders <span class="badge badge-accent hidden" id="ldr-ldr-unread">0</span></button>
            <button type="button" class="side-nav-btn" data-sec="teacher-chat" id="ldr-nav-teacher-chat">Chat with Teachers <span class="badge badge-accent hidden" id="ldr-tch-unread">0</span></button>
            <button type="button" class="side-nav-btn" data-sec="ceo-chat" id="ldr-nav-ceo-chat">Chat with Administration <span class="badge badge-danger hidden" id="ldr-ceo-unread">0</span></button>

            <div class="sidebar-section-label">Assigned Academic Tools</div>
            <button type="button" class="side-nav-btn" data-sec="comments" id="ldr-nav-comments">Lecture Q&amp;A Comments</button>
            <button type="button" class="side-nav-btn" data-sec="quizzes" id="ldr-nav-quizzes">Quizzes &amp; Grades</button>
            <button type="button" class="side-nav-btn" data-sec="content" id="ldr-nav-content">Subjects &amp; Files</button>
            <button type="button" class="side-nav-btn" data-sec="perms">My Active Permissions</button>
        </aside>

        <main class="admin-main" id="leader-main-content"></main>
    </div>

    <script defer src="assets/js/core.js?v=<?= $v ?>"></script>
    <script defer src="assets/js/charts.js?v=<?= $v ?>"></script>
    <script defer src="assets/js/staff_tools.js?v=<?= $v ?>"></script>
    <script defer src="assets/js/leader.js?v=<?= $v ?>"></script>
</body>
</html>
