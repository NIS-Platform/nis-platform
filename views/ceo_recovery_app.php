<?php
/**
 * ============================================================================
 * منصة نظم المعلومات — Sovereign Overwatch & Database Control Console UI
 * Full omniscient visibility & operational control across all portals,
 * 1-click portal impersonation, entity/curriculum mover & Database Hard Seal.
 * ============================================================================
 */
if (!defined('NIS_APP')) { http_response_code(403); exit('Forbidden'); }
$nameAr    = $settings['platform_name_ar'] ?? 'منصة نظم المعلومات';
$defTheme  = $settings['default_theme'] ?? 'bright-classroom';
$v         = NIS_ASSET_VER;
$vaultAuth = !empty($initialVault);
$vaultName = $vaultAuth ? (string)($initialVault['full_name'] ?? 'Sovereign Overwatch') : 'Overwatch Locked';
?>
<!DOCTYPE html>
<html lang="en" dir="ltr" data-theme="<?= nis_e($defTheme) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Sovereign Overwatch &amp; Platform Command for <?= nis_e($nameAr) ?>">
    <meta name="theme-color" content="#B91C1C">
    <meta name="csrf-token" content="<?= nis_e($csrf) ?>">
    <meta name="nis-cipher-key" content="<?= nis_e($GLOBALS['NIS_ACTIVE_WIRE_KEY'] ?? '') ?>">
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='16' fill='%23B91C1C'/%3E%3Ctext x='32' y='41' text-anchor='middle' font-family='sans-serif' font-weight='800' font-size='18' fill='%23fff'%3ESOV%3C/text%3E%3C/svg%3E">
    <title>Sovereign Overwatch — <?= nis_e($nameAr) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <script src="assets/js/theme_preload.js?v=<?= $v ?>"></script>
    <link rel="stylesheet" href="assets/css/themes.css?v=<?= $v ?>">
    <link rel="stylesheet" href="assets/css/base.css?v=<?= $v ?>">
    <link rel="stylesheet" href="assets/css/student.css?v=<?= $v ?>">
    <link rel="stylesheet" href="assets/css/admin.css?v=<?= $v ?>">
</head>
<body class="vault-body" data-default-theme="<?= nis_e($defTheme) ?>" data-portal="overwatch">

    <header class="topbar">
        <div class="topbar-inner">
            <div class="brand-lockup">
                <span class="brand-badge vault-badge-crimson">SOV</span>
                <span class="brand-text">
                    <strong class="bidi-auto" dir="auto"><?= nis_e($nameAr) ?> — مركز الإشراف الأعلى والتحكم الشامل</strong>
                    <small>Sovereign Overwatch, Entity Mover &amp; Database Hard Seal</small>
                </span>
            </div>
            <div class="topbar-actions">
                <span class="badge badge-danger mono-num" id="vault-sec-pill">3FA SOVEREIGN</span>
                <button type="button" class="theme-trigger-btn" id="btn-open-themes" aria-label="Choose Theme">Themes</button>
                <span class="badge badge-warning<?= $vaultAuth ? '' : ' hidden' ?>" id="vault-top-badge"><?= nis_e($vaultName) ?></span>
                <button type="button" class="btn btn-outline btn-sm<?= $vaultAuth ? '' : ' hidden' ?>" id="btn-vault-logout">Lock Console</button>
            </div>
        </div>
    </header>

    <!-- 3-FACTOR SOVEREIGN OVERWATCH AUTHENTICATION -->
    <section class="auth-split-wrap<?= $vaultAuth ? ' hidden' : '' ?>" id="vault-login-view">
        <div class="auth-split">
            <div class="auth-showcase" style="background:linear-gradient(155deg,#7f1d1d,#991b1b 55%,#0f172a);">
                <div class="auth-showcase-top">
                    <span class="auth-eyebrow">Sovereign Command Plane</span>
                    <h2>Overwatch &amp; DB Seal</h2>
                    <p class="bidi-auto" dir="auto">السيطرة الكاملة على جميع البوابات، نقل الطلاب والمناهج، القفز المباشر لأي حساب، وقفل قاعدة البيانات بالكامل.</p>
                </div>
                <div class="auth-feature-list">
                    <div class="auth-feature-item">
                        <span class="auth-feature-ico">🌐</span>
                        <div>
                            <strong>Cross-Portal Instant Jump</strong>
                            <small>Inspect CEO, Teachers, Leaders &amp; Students directly in 1 click</small>
                        </div>
                    </div>
                    <div class="auth-feature-item">
                        <span class="auth-feature-ico">🔀</span>
                        <div>
                            <strong>Universal Entity &amp; Course Mover</strong>
                            <small>Bulk group transfers, staff status, curriculum &amp; chat moderation</small>
                        </div>
                    </div>
                    <div class="auth-feature-item">
                        <span class="auth-feature-ico">🗄</span>
                        <div>
                            <strong>Signed Database Hard Seal</strong>
                            <small>Close DB / Read-Only / Lock any portal + 27-Table Raw Inspector</small>
                        </div>
                    </div>
                </div>
            </div>
            <div class="auth-form-pane">
                <div class="auth-header">
                    <div class="brand-badge vault-badge-crimson">3FA</div>
                    <h1>Sovereign Overwatch</h1>
                    <p class="bidi-auto" dir="auto">مصادقة ثلاثية معزولة للدخول إلى وحدة الإشراف الأعلى</p>
                </div>
                <form id="vault-login-form">
                    <div class="form-group">
                        <label for="rec-user">1. Operator Username</label>
                        <input type="text" id="rec-user" class="form-control" autocomplete="username" required>
                    </div>
                    <div class="form-group">
                        <label for="rec-secret">2. Overwatch Password or Access Key</label>
                        <input type="password" id="rec-secret" class="form-control" autocomplete="current-password" required>
                    </div>
                    <div class="form-group">
                        <label for="rec-pin">3. 6-Digit Security PIN</label>
                        <input type="password" id="rec-pin" class="form-control mono-num" inputmode="numeric" minlength="6" placeholder="••••••" required>
                    </div>
                    <button type="submit" class="btn btn-danger btn-block">Authenticate Overwatch (3FA)</button>
                </form>
            </div>
        </div>
    </section>

    <!-- SOVEREIGN OVERWATCH WORKSPACE -->
    <div class="admin-shell<?= $vaultAuth ? '' : ' hidden' ?>" id="vault-app-view">
        <div class="mobile-menu-bar">
            <strong>Overwatch Menu</strong>
            <button type="button" class="btn btn-outline btn-sm" id="btn-vault-mobile-nav">☰ Sections</button>
        </div>
        <aside class="admin-sidebar" id="vault-sidebar">
            <div class="sidebar-profile-box">
                <strong>Sovereign Overwatch</strong>
                <small>All-Portal Command &amp; DB Seal</small>
            </div>
            <div class="sidebar-section-label">Omniscient Control</div>
            <button type="button" class="side-nav-btn active" data-sec="overwatch">🌐 Live Overwatch &amp; Portal Jump</button>
            <button type="button" class="side-nav-btn" data-sec="forensics">👁 All-Portal Radar &amp; Audit Trail</button>
            <button type="button" class="side-nav-btn" data-sec="portal_mover">🔀 Universal People &amp; Course Mover</button>

            <div class="sidebar-section-label">Database &amp; Perimeter</div>
            <button type="button" class="side-nav-btn" data-sec="db_control">🗄 Database Seal &amp; 27-Table Control</button>
            <button type="button" class="side-nav-btn" data-sec="firewall">🛡 Global IP &amp; VPN Firewall</button>
            <button type="button" class="side-nav-btn" data-sec="killswitch">⚡ Session Kill-Switches &amp; DEFCON</button>

            <div class="sidebar-section-label">Subordinate Governance</div>
            <button type="button" class="side-nav-btn" data-sec="recovery">🔗 Subordinate Slugs &amp; CEO Reset</button>
            <button type="button" class="side-nav-btn" data-sec="integrity">🧬 SHA-256 Integrity &amp; Encryption</button>
        </aside>

        <main class="admin-main" id="vault-main-content"></main>
    </div>

    <script defer src="assets/js/core.js?v=<?= $v ?>"></script>
    <script defer src="assets/js/charts.js?v=<?= $v ?>"></script>
    <script defer src="assets/js/ceo_recovery.js?v=<?= $v ?>"></script>
</body>
</html>
