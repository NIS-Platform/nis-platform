<?php
if (!defined('NIS_APP')) { http_response_code(403); exit('Forbidden'); }
$nameAr   = $settings['platform_name_ar'] ?? 'منصة نظم المعلومات';
$defTheme = $settings['default_theme'] ?? 'bright-classroom';
$v        = NIS_ASSET_VER;
$tchAuth  = !empty($initialTeacher);
$tchName  = $tchAuth ? (string)($initialTeacher['full_name'] ?? '') : '';
?>
<!DOCTYPE html>
<html lang="en" dir="ltr" data-theme="<?= nis_e($defTheme) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Teacher Portal — <?= nis_e($nameAr) ?>">
    <meta name="theme-color" content="#0F6F63">
    <meta name="csrf-token" content="<?= nis_e($csrf) ?>">
    <meta name="nis-cipher-key" content="<?= nis_e($GLOBALS['NIS_ACTIVE_WIRE_KEY'] ?? '') ?>">
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='16' fill='%230F6F63'/%3E%3Ctext x='32' y='41' text-anchor='middle' font-family='sans-serif' font-weight='800' font-size='22' fill='%23fff'%3ETCH%3C/text%3E%3C/svg%3E">
    <title>Teacher Portal — <?= nis_e($nameAr) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <script src="assets/js/theme_preload.js?v=<?= $v ?>"></script>
    <link rel="stylesheet" href="assets/css/themes.css?v=<?= $v ?>">
    <link rel="stylesheet" href="assets/css/base.css?v=<?= $v ?>">
    <link rel="stylesheet" href="assets/css/student.css?v=<?= $v ?>">
    <link rel="stylesheet" href="assets/css/admin.css?v=<?= $v ?>">
</head>
<body data-default-theme="<?= nis_e($defTheme) ?>" data-portal="teacher">

    <header class="topbar">
        <div class="topbar-inner">
            <div class="brand-lockup">
                <span class="brand-badge">TCH</span>
                <span class="brand-text">
                    <strong class="bidi-auto" dir="auto"><?= nis_e($nameAr) ?> — بوابة المدرسين</strong>
                    <small>Instructor Workspace</small>
                </span>
            </div>
            <div class="topbar-actions">
                <button type="button" class="theme-trigger-btn" id="btn-open-themes" aria-label="Choose Theme">Themes</button>
                <span class="badge badge-primary<?= $tchAuth ? '' : ' hidden' ?>" id="teacher-top-badge"><?= nis_e($tchName) ?></span>
                <button type="button" class="btn btn-outline btn-sm<?= $tchAuth ? '' : ' hidden' ?>" id="btn-teacher-logout">Logout</button>
            </div>
        </div>
    </header>

    <!-- TEACHER LOGIN (SPLIT ARCHITECTURAL SHOWCASE) -->
    <section class="auth-split-wrap<?= $tchAuth ? ' hidden' : '' ?>" id="teacher-login-view">
        <div class="auth-split">
            <div class="auth-showcase">
                <div class="auth-showcase-top">
                    <span class="auth-eyebrow">Faculty Studio</span>
                    <h2>Teacher Workspace</h2>
                    <p class="bidi-auto" dir="auto">إدارة المواد والاختبارات، متابعة تحصيل الطلاب عبر الرسوم البيانية، والرد على الاستفسارات الأكاديمية.</p>
                </div>
                <div class="auth-feature-list">
                    <div class="auth-feature-item">
                        <span class="auth-feature-ico">📊</span>
                        <div>
                            <strong>Cohort Grade Analytics</strong>
                            <small class="bidi-auto" dir="auto">متابعة نسب النجاح وتوزيع الدرجات لجميع الاختبارات</small>
                        </div>
                    </div>
                    <div class="auth-feature-item">
                        <span class="auth-feature-ico">📝</span>
                        <div>
                            <strong>Quizzes &amp; Curriculum Hub</strong>
                            <small class="bidi-auto" dir="auto">تعديل المحاضرات ورفع الملفات وبناء بنوك الأسئلة</small>
                        </div>
                    </div>
                    <div class="auth-feature-item">
                        <span class="auth-feature-ico">💬</span>
                        <div>
                            <strong>Faculty &amp; Student Messaging</strong>
                            <small class="bidi-auto" dir="auto">تواصل منظم مع الطلاب وقادة المجموعات والأساتذة</small>
                        </div>
                    </div>
                </div>
            </div>
            <div class="auth-form-pane">
                <div class="auth-header">
                    <div class="brand-badge">TCH</div>
                    <h1>Teacher Sign In</h1>
                    <p class="bidi-auto" dir="auto">بوابة السادة أعضاء هيئة التدريس — أدخل بيانات الحساب للدخول</p>
                </div>
                <form id="teacher-login-form">
                    <div class="form-group">
                        <label for="tch-user">Username</label>
                        <input type="text" id="tch-user" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label for="tch-pass">Password</label>
                        <input type="password" id="tch-pass" class="form-control" required>
                    </div>
                    <button type="submit" class="btn btn-primary btn-block">Sign In as Teacher</button>
                </form>
            </div>
        </div>
    </section>

    <!-- TEACHER WORKSPACE -->
    <div class="admin-shell<?= $tchAuth ? '' : ' hidden' ?>" id="teacher-app-view">
        <div class="mobile-menu-bar">
            <strong>Instructor Menu</strong>
            <button type="button" class="btn btn-outline btn-sm" id="btn-tch-mobile-nav">☰ Menu</button>
        </div>
        <aside class="admin-sidebar" id="teacher-sidebar">
            <div class="sidebar-profile-box">
                <strong>Instructor Workspace</strong>
                <small>Faculty Course Hub</small>
            </div>
            <div class="sidebar-section-label">Teaching</div>
            <button type="button" class="side-nav-btn active" data-sec="subjects">My Assigned Subjects</button>
            <button type="button" class="side-nav-btn" data-sec="quizzes" id="tch-nav-quizzes">Quizzes &amp; Grades</button>
            <button type="button" class="side-nav-btn" data-sec="comments" id="tch-nav-comments">Q&amp;A &amp; Comments</button>
            <button type="button" class="side-nav-btn" data-sec="curriculum" id="tch-nav-curriculum">Lectures &amp; Files</button>

            <div class="sidebar-section-label">Management &amp; Chats</div>
            <button type="button" class="side-nav-btn" data-sec="student-chat" id="tch-nav-student-chat">Chat with Students <span class="badge badge-accent hidden" id="tch-stu-unread">0</span></button>
            <button type="button" class="side-nav-btn" data-sec="teacher-chat" id="tch-nav-teacher-chat">Chat with Teachers <span class="badge badge-accent hidden" id="tch-tch-unread">0</span></button>
            <button type="button" class="side-nav-btn" data-sec="leader-chat" id="tch-nav-leader-chat">Chat with Leaders <span class="badge badge-accent hidden" id="tch-ldr-unread">0</span></button>
            <button type="button" class="side-nav-btn" data-sec="ceo-chat" id="tch-nav-ceo-chat">Chat with CEO <span class="badge badge-danger hidden" id="tch-ceo-unread">0</span></button>
            <button type="button" class="side-nav-btn" data-sec="perms">My Active Permissions</button>
        </aside>

        <main class="admin-main" id="teacher-main-content"></main>
    </div>

    <script defer src="assets/js/core.js?v=<?= $v ?>"></script>
    <script defer src="assets/js/charts.js?v=<?= $v ?>"></script>
    <script defer src="assets/js/staff_tools.js?v=<?= $v ?>"></script>
    <script defer src="assets/js/teacher.js?v=<?= $v ?>"></script>
</body>
</html>
