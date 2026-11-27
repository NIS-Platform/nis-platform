<?php
/**
 * ============================================================================
 * منصة نظم المعلومات — Isolated Root Keyring Gate UI (4-Factor Control)
 * Exclusively manages credentials, PIN, timeout, and stealth slug of the
 * Sovereign Overwatch portal. Hidden completely from all other portals.
 * ============================================================================
 */
if (!defined('NIS_APP')) { http_response_code(403); exit('Forbidden'); }
$nameAr    = $settings['platform_name_ar'] ?? 'منصة نظم المعلومات';
$defTheme  = $settings['default_theme'] ?? 'bright-classroom';
$v         = NIS_ASSET_VER;
$krAuth    = !empty($initialKeyring);
$krName    = $krAuth ? (string)($initialKeyring['full_name'] ?? 'Sovereign Keyring') : 'Keyring Locked';
?>
<!DOCTYPE html>
<html lang="en" dir="ltr" data-theme="<?= nis_e($defTheme) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Isolated Root Keyring Console — <?= nis_e($nameAr) ?>">
    <meta name="theme-color" content="#D97706">
    <meta name="csrf-token" content="<?= nis_e($csrf) ?>">
    <meta name="nis-cipher-key" content="<?= nis_e($GLOBALS['NIS_ACTIVE_WIRE_KEY'] ?? '') ?>">
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='16' fill='%23B45309'/%3E%3Ctext x='32' y='41' text-anchor='middle' font-family='sans-serif' font-weight='800' font-size='18' fill='%23fff'%3EKEY%3C/text%3E%3C/svg%3E">
    <title>Sovereign Root Keyring — <?= nis_e($nameAr) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <script src="assets/js/theme_preload.js?v=<?= $v ?>"></script>
    <link rel="stylesheet" href="assets/css/themes.css?v=<?= $v ?>">
    <link rel="stylesheet" href="assets/css/base.css?v=<?= $v ?>">
    <link rel="stylesheet" href="assets/css/student.css?v=<?= $v ?>">
    <link rel="stylesheet" href="assets/css/admin.css?v=<?= $v ?>">
</head>
<body class="keyring-body" data-default-theme="<?= nis_e($defTheme) ?>" data-portal="keyring">

    <header class="topbar">
        <div class="topbar-inner">
            <div class="brand-lockup">
                <span class="brand-badge keyring-badge-amber">KEY</span>
                <span class="brand-text">
                    <strong class="bidi-auto" dir="auto"><?= nis_e($nameAr) ?> — خزنة المفاتيح الجذرية</strong>
                    <small>4-Factor Isolated Credential &amp; Policy Keyring</small>
                </span>
            </div>
            <div class="topbar-actions">
                <span class="badge badge-warning mono-num">4FA KEYRING</span>
                <button type="button" class="theme-trigger-btn" id="btn-open-themes" aria-label="Choose Theme">Themes</button>
                <span class="badge badge-primary<?= $krAuth ? '' : ' hidden' ?>" id="kr-top-badge"><?= nis_e($krName) ?></span>
                <button type="button" class="btn btn-outline btn-sm<?= $krAuth ? '' : ' hidden' ?>" id="btn-kr-logout">Lock Keyring</button>
            </div>
        </div>
    </header>

    <!-- 4-FACTOR KEYRING LOGIN -->
    <section class="auth-split-wrap<?= $krAuth ? ' hidden' : '' ?>" id="kr-login-view">
        <div class="auth-split keyring-auth-split">
            <div class="auth-showcase keyring-showcase">
                <div class="auth-showcase-top">
                    <span class="auth-eyebrow">4-Factor Root Custody</span>
                    <h2>Sovereign Root Keyring</h2>
                    <p class="bidi-auto" dir="auto">البوابة الوحيدة على المنصة المخولة بتغيير كلمة سر أو رمز PIN أو رابط بوابة الإشراف الأعلى.</p>
                </div>
                <div class="auth-feature-list">
                    <div class="auth-feature-item">
                        <span class="auth-feature-ico">🔐</span>
                        <div>
                            <strong>Strict Credential Separation</strong>
                            <small>Overwatch cannot alter its own PIN, password, or secret URL</small>
                        </div>
                    </div>
                    <div class="auth-feature-item">
                        <span class="auth-feature-ico">⏱</span>
                        <div>
                            <strong>Instant Epoch Rotation</strong>
                            <small>Rotating keys terminates active Overwatch sessions immediately</small>
                        </div>
                    </div>
                    <div class="auth-feature-item">
                        <span class="auth-feature-ico">🗄</span>
                        <div>
                            <strong>Seal-Proof Access</strong>
                            <small>Accessible even while the main platform database is closed</small>
                        </div>
                    </div>
                </div>
            </div>
            <div class="auth-form-pane">
                <div class="auth-header">
                    <div class="brand-badge keyring-badge-amber">4FA</div>
                    <h1>Unlock Root Keyring</h1>
                    <p class="bidi-auto" dir="auto">تحقق رباعي معزول (4 محاولات كل 30 دقيقة)</p>
                </div>
                <form id="kr-login-form">
                    <div class="form-group">
                        <label for="kr-user">1. Root Keyring Username</label>
                        <input type="text" id="kr-user" class="form-control" autocomplete="username" required>
                    </div>
                    <div class="form-group">
                        <label for="kr-master">2. Master Root Key</label>
                        <input type="password" id="kr-master" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label for="kr-passcode">3. Keyring Secret Passcode</label>
                        <input type="password" id="kr-passcode" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label for="kr-pin">4. 6-Digit Security PIN</label>
                        <input type="password" id="kr-pin" class="form-control mono-num" inputmode="numeric" minlength="6" required>
                    </div>
                    <button type="submit" class="btn btn-primary btn-block">Authenticate Root Keyring (4FA)</button>
                </form>
            </div>
        </div>
    </section>

    <!-- KEYRING WORKSPACE -->
    <div class="admin-shell<?= $krAuth ? '' : ' hidden' ?>" id="kr-app-view">
        <div class="mobile-menu-bar">
            <strong>Keyring Custody Menu</strong>
            <button type="button" class="btn btn-outline btn-sm" id="btn-kr-mobile-nav">☰ Sections</button>
        </div>
        <aside class="admin-sidebar" id="kr-sidebar">
            <div class="sidebar-profile-box">
                <strong>Sovereign Root Keyring</strong>
                <small>4-Factor Custody Authority</small>
            </div>
            <div class="sidebar-section-label">Key Custody</div>
            <button type="button" class="side-nav-btn active" data-sec="overwatch_keys">🔑 Overwatch Credentials &amp; Policy</button>
            <button type="button" class="side-nav-btn" data-sec="self_rotate">🛡 Keyring Self-Rotation</button>
            <button type="button" class="side-nav-btn" data-sec="custody_logs">👁 Custody Access Logs</button>
        </aside>
        <main class="admin-main" id="kr-main-content"></main>
    </div>

    <script defer src="assets/js/core.js?v=<?= $v ?>"></script>
    <script defer src="assets/js/sovereign_keyring.js?v=<?= $v ?>"></script>
</body>
</html>
