<?php
if (!defined('NIS_APP')) { http_response_code(403); exit('Forbidden'); }
$nameAr   = $settings['platform_name_ar'] ?? 'منصة نظم المعلومات';
$nameEn   = $settings['platform_name_en'] ?? 'NIS Learning Platform';
$tagline  = $settings['platform_tagline'] ?? '';
$defTheme = $settings['default_theme'] ?? 'bright-classroom';
$v        = NIS_ASSET_VER;
$stAuth   = !empty($initialStudent);
$stBadge  = $stAuth ? (($initialStudent['student_code'] ?? '') . ' • ' . ($initialStudent['group_code'] ?? 'NG')) : '';
$stName   = $stAuth ? (string)($initialStudent['full_name'] ?? '') : '';
$stCode   = $stAuth ? ('Code: ' . ($initialStudent['student_code'] ?? '')) : '';
$stGroup  = $stAuth ? (string)($initialStudent['group_name'] ?? 'NG — No Group') : '';
?>
<!DOCTYPE html>
<html lang="en" dir="ltr" data-theme="<?= nis_e($defTheme) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="<?= nis_e($nameEn) ?> — <?= nis_e($nameAr) ?> (Protected Lectures, Quizzes &amp; Q&amp;A)">
    <meta name="theme-color" content="#1D63ED">
    <meta name="csrf-token" content="<?= nis_e($csrf) ?>">
    <meta name="nis-cipher-key" content="<?= nis_e($GLOBALS['NIS_ACTIVE_WIRE_KEY'] ?? '') ?>">
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='16' fill='%231D63ED'/%3E%3Ctext x='32' y='41' text-anchor='middle' font-family='sans-serif' font-weight='800' font-size='24' fill='%23fff'%3ENIS%3C/text%3E%3C/svg%3E">
    <title><?= nis_e($nameAr) ?> — <?= nis_e($nameEn) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <script src="assets/js/theme_preload.js?v=<?= $v ?>"></script>
    <link rel="stylesheet" href="assets/css/themes.css?v=<?= $v ?>">
    <link rel="stylesheet" href="assets/css/base.css?v=<?= $v ?>">
    <link rel="stylesheet" href="assets/css/student.css?v=<?= $v ?>">
</head>
<body data-default-theme="<?= nis_e($defTheme) ?>" data-portal="student">

    <header class="topbar">
        <div class="topbar-inner">
            <a href="index.php" class="brand-lockup">
                <span class="brand-badge">NIS</span>
                <span class="brand-text">
                    <strong class="bidi-auto" dir="auto" id="brand-name-ar"><?= nis_e($nameAr) ?></strong>
                    <small id="brand-name-en"><?= nis_e($nameEn) ?></small>
                </span>
            </a>
            <div class="topbar-actions">
                <button type="button" class="theme-trigger-btn" id="btn-open-themes" aria-label="Choose Theme">Themes</button>
                <a href="contact.php" class="btn btn-ghost btn-sm">Contact</a>
                <a href="privacy.php" class="btn btn-ghost btn-sm">Privacy</a>
                <span class="badge badge-primary<?= $stAuth ? '' : ' hidden' ?>" id="top-student-badge"><?= nis_e($stBadge) ?></span>
                <button type="button" class="btn btn-outline btn-sm<?= $stAuth ? '' : ' hidden' ?>" id="btn-student-logout">Logout</button>
            </div>
        </div>
    </header>

    <!-- ==================== LOGIN GATE (SPLIT ARCHITECTURAL SHOWCASE) ==================== -->
    <section class="auth-split-wrap<?= $stAuth ? ' hidden' : '' ?>" id="student-login-view">
        <div class="auth-split">
            <div class="auth-showcase">
                <div class="auth-showcase-top">
                    <span class="auth-eyebrow">NIS Learning Studio</span>
                    <h2 class="bidi-auto" dir="auto"><?= nis_e($nameAr) ?></h2>
                    <p class="bidi-auto" dir="auto"><?= nis_e($tagline ?: 'تجربة تعليمية حديثة لمتابعة المحاضرات، التقييمات التفاعلية، والتواصل المباشر مع الأساتذة وقادة المجموعات.') ?></p>
                </div>
                <div class="auth-feature-list">
                    <div class="auth-feature-item">
                        <span class="auth-feature-ico">▶</span>
                        <div>
                            <strong>Interactive Video Studio</strong>
                            <small class="bidi-auto" dir="auto">مشاهدة المحاضرات المتسلسلة مع متابعة التقدم والملاحظات</small>
                        </div>
                    </div>
                    <div class="auth-feature-item">
                        <span class="auth-feature-ico">✓</span>
                        <div>
                            <strong>Smart Course Assessments</strong>
                            <small class="bidi-auto" dir="auto">اختبارات تفاعلية وتقارير فورية للدرجات والأداء</small>
                        </div>
                    </div>
                    <div class="auth-feature-item">
                        <span class="auth-feature-ico">💬</span>
                        <div>
                            <strong>Direct Faculty &amp; Group Q&amp;A</strong>
                            <small class="bidi-auto" dir="auto">اسأل أساتذتك وقائد مجموعتك وتابع الإجابات بسهولة</small>
                        </div>
                    </div>
                </div>
            </div>

            <div class="auth-form-pane">
                <div class="auth-header">
                    <div class="brand-badge">NIS</div>
                    <h1>Student Sign In</h1>
                    <p class="bidi-auto" dir="auto">سجّل الدخول بالاسم والكود الجامعي لفتح بوابة المواد الخاصة بك</p>
                </div>

                <form id="student-login-form" autocomplete="on">
                    <div class="form-group">
                        <label for="st-full-name">
                            <span>Full Name <span class="bidi-auto" dir="rtl">(الاسم كما في الكشف)</span></span>
                            <span class="badge badge-muted">Required</span>
                        </label>
                        <input type="text" id="st-full-name" class="form-control bidi-auto" dir="auto"
                               placeholder="اكتب اسمك الرباعي أو الخماسي كما في الكشف" required>
                    </div>

                    <div class="form-group">
                        <label for="st-code">
                            <span>Student Code <span class="bidi-auto" dir="rtl">(الكود الجامعي)</span></span>
                            <span class="badge badge-muted">Required</span>
                        </label>
                        <input type="text" id="st-code" class="form-control mono-num" inputmode="numeric"
                               placeholder="e.g. 1260001" required>
                    </div>

                    <div class="form-group">
                        <label for="st-group">
                            <span>Study Group <span class="bidi-auto" dir="rtl">(المجموعة)</span></span>
                            <span class="badge badge-info">Default: NG</span>
                        </label>
                        <select id="st-group" class="form-control bidi-auto" dir="auto">
                            <option value="0">NG — No Group (بدون مجموعة)</option>
                        </select>
                        <span class="form-hint bidi-auto" dir="rtl" style="text-align:right;">ملاحظة: اختيار المجموعة متاح لمرة واحدة فقط بعد الخروج من <span class="mono-num">NG</span>، وبعدها يثبت جروبك نهائياً ولا يتغير إلا عبر إدارة المنصة.</span>
                    </div>

                    <button type="submit" class="btn btn-primary btn-block" id="btn-st-login">
                        Sign In to Platform — دخول المنصة
                    </button>
                    <div style="text-align:center;margin-top:14px;font-size:0.78rem;color:var(--text-muted);">
                        <a href="privacy.php" style="color:var(--primary);text-decoration:none;font-weight:700;">Privacy Policy • سياسة الخصوصية</a>
                    </div>
                </form>
            </div>
        </div>
    </section>

    <!-- ==================== AUTHENTICATED STUDENT WORKSPACE ==================== -->
    <main class="student-shell<?= $stAuth ? '' : ' hidden' ?>" id="student-app-view">
        <nav class="student-nav-tabs" id="student-nav-tabs">
            <button type="button" class="nav-tab active" data-view="catalog"><span>📚</span><span>Courses &amp; Subjects</span></button>
            <button type="button" class="nav-tab hidden" data-view="course" id="tab-active-course"><span>▶</span><span>Active Course</span></button>
            <button type="button" class="nav-tab" data-view="history"><span>📊</span><span>My History &amp; Grades</span></button>
            <button type="button" class="nav-tab" data-view="leader-chat">
                <span>💬</span><span>Messages (Leaders &amp; Teachers)</span> <span class="badge badge-accent hidden" id="st-unread-badge">0</span>
            </button>
        </nav>

        <!-- VIEW 1: SUBJECTS CATALOG -->
        <section id="view-catalog">
            <div class="catalog-hero">
                <div>
                    <h2 class="bidi-auto" dir="auto" id="catalog-hero-title">مرحباً بك في <?= nis_e($nameAr) ?></h2>
                    <p class="bidi-auto" dir="auto">اختر المادة لفتح السكاشن والمحاضرات والاختبارات التفاعلية.</p>
                </div>
                <div class="student-chip">
                    <small>Logged in as</small>
                    <strong class="bidi-auto" dir="auto" id="hero-student-name"><?= nis_e($stName) ?></strong>
                    <div class="flex-gap" style="margin-top:8px;">
                        <span class="badge badge-accent mono-num" id="hero-student-code"><?= nis_e($stCode) ?></span>
                        <span class="badge badge-muted bidi-auto" dir="auto" id="hero-student-group"><?= nis_e($stGroup) ?></span>
                    </div>
                </div>
            </div>
            <div id="student-analytics-hub" class="bento-grid hidden"></div>
            <div class="subjects-grid" id="subjects-grid"><?= $stAuth ? '<div class="empty-state">Loading subjects...</div>' : '' ?></div>
        </section>

        <!-- VIEW 2: UDEMY-STYLE COURSE PLAYER -->
        <section id="view-course" class="hidden">
            <div class="flex-between" style="margin-bottom:14px;">
                <button type="button" class="btn btn-ghost btn-sm" id="btn-back-catalog">← All Subjects</button>
                <div class="flex-gap">
                    <span class="badge badge-primary bidi-auto" dir="auto" id="course-breadcrumb"></span>
                    <span class="badge badge-success mono-num" id="course-progress-pill">0%</span>
                </div>
            </div>

            <div class="udemy-layout">
                <!-- MAIN THEATER + TABS -->
                <div class="udemy-main">
                    <div id="lecture-player-mount"></div>

                    <div class="card lecture-meta-bar">
                        <div style="min-width:0;flex:1;">
                            <span class="badge badge-muted bidi-auto" dir="auto" id="lec-section-badge"></span>
                            <h2 class="bidi-auto" dir="auto" id="lec-title" style="margin-top:6px;">Select a lecture</h2>
                            <p class="bidi-auto" dir="auto" id="lec-desc" style="margin:4px 0 0;color:var(--text-muted);font-size:0.88rem;"></p>
                        </div>
                        <div class="flex-gap">
                            <button type="button" class="btn btn-success btn-sm hidden" id="btn-mark-complete">✓ Mark Completed</button>
                        </div>
                    </div>

                    <div class="card" style="margin-top:16px;overflow:hidden;">
                        <div class="lecture-tabs" id="lecture-tabs">
                            <button type="button" class="lec-tab-btn active" data-ltab="overview">Overview &amp; Notes</button>
                            <button type="button" class="lec-tab-btn" data-ltab="files">Photos &amp; Files <span class="badge badge-muted" id="cnt-files">0</span></button>
                            <button type="button" class="lec-tab-btn" data-ltab="quiz">Quizzes &amp; Exams <span class="badge badge-muted" id="cnt-quizzes">0</span></button>
                            <button type="button" class="lec-tab-btn" data-ltab="comments">Q&amp;A Comments <span class="badge badge-muted" id="cnt-comments">0</span></button>
                        </div>
                        <div class="lec-tab-panel" id="lec-tab-overview"></div>
                        <div class="lec-tab-panel hidden" id="lec-tab-files"></div>
                        <div class="lec-tab-panel hidden" id="lec-tab-quiz"></div>
                        <div class="lec-tab-panel hidden" id="lec-tab-comments"></div>
                    </div>
                </div>

                <!-- RIGHT COLLAPSIBLE CURRICULUM SIDEBAR -->
                <aside class="card udemy-sidebar">
                    <div class="curriculum-head">
                        <h3 class="bidi-auto" dir="auto" id="sidebar-subject-title">Course Content</h3>
                        <div class="flex-between" style="font-size:0.78rem;color:var(--text-muted);margin-bottom:8px;">
                            <span id="sidebar-nav-mode">Sequential Unlock</span>
                            <span class="mono-num" id="sidebar-completed-txt">0 / 0</span>
                        </div>
                        <div class="progress-bar-track">
                            <div class="progress-bar-fill" id="sidebar-progress-bar" style="width:0%"></div>
                        </div>
                    </div>
                    <div id="curriculum-accordion"></div>
                    <div id="subject-exams-sidebar" style="padding:12px;border-top:1px solid var(--border);" class="hidden"></div>
                </aside>
            </div>
        </section>

        <!-- VIEW 3: STUDENT HISTORY -->
        <section id="view-history" class="hidden"></section>

        <!-- VIEW 4: GROUP LEADER CHAT & BROADCASTS -->
        <section id="view-leader-chat" class="hidden"></section>
    </main>

    <script defer src="assets/js/core.js?v=<?= $v ?>"></script>
    <script defer src="assets/js/charts.js?v=<?= $v ?>"></script>
    <script defer src="assets/js/player.js?v=<?= $v ?>"></script>
    <script defer src="assets/js/student.js?v=<?= $v ?>"></script>
</body>
</html>
