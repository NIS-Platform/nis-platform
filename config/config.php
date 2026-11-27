<?php
/**
 * ============================================================================
 * منصة نظم المعلومات — Main Configuration File (V3 Hardened)
 * عدّل بيانات قاعدة البيانات أدناه فقط عند الرفع على حساب InfinityFree الجديد
 * ============================================================================
 */

if (!defined('NIS_APP')) {
    define('NIS_APP', true);
}

// Production-safe error handling (never leak PHP warnings/stack traces to browsers)
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

// Static Asset Cache-Busting Version (increment after CSS/JS updates)
define('NIS_ASSET_VER', '9.0');

// ----------------------------------------------------------------------------
// 1) بيانات قاعدة البيانات (معدّة للعمل محلياً أو عبر Docker / متغيرات البيئة)
//    انسخ config.local.example.php إلى config.local.php لوضع بيانات السيرفر الحقيقي
// ----------------------------------------------------------------------------
$DB_HOST = getenv('NIS_DB_HOST') ?: '127.0.0.1';
$DB_PORT = getenv('NIS_DB_PORT') ?: '3306';
$DB_NAME = getenv('NIS_DB_NAME') ?: 'nis_platform';
$DB_USER = getenv('NIS_DB_USER') ?: 'root';
$DB_PASS = getenv('NIS_DB_PASS') !== false ? getenv('NIS_DB_PASS') : '';

// ----------------------------------------------------------------------------
// 2) الهوية الأساسية وبيانات صفحة التواصل المستقلة (Contact)
// ----------------------------------------------------------------------------
$PLATFORM_NAME_AR  = 'منصة نظم المعلومات';
$PLATFORM_NAME_EN  = 'NIS Learning Platform';
$PLATFORM_TAGLINE  = 'منصة تعليمية متكاملة لشعبة نظم معلومات الأعمال';

$CONTACT_WHATSAPP  = '201022623041';
$CONTACT_PHONE     = '+20 10 22623041';
$CONTACT_EMAIL     = 'support@nis-platform.edu';
$CONTACT_HOURS     = 'يومياً من 10 صباحاً حتى 10 مساءً (بتوقيت القاهرة)';
$CONTACT_NOTE      = 'للاستفسارات التقنية، مشاكل الأكواد، أو طلبات التواصل الإداري مع إدارة المنصة.';

// ----------------------------------------------------------------------------
// 3) حساب المشرف العام الافتراضي (CEO) — يُنصح بتغيير كلمة المرور بعد أول دخول
// ----------------------------------------------------------------------------
$CEO_DEFAULT_USERNAME = 'ceo';
$CEO_DEFAULT_PASSWORD = 'CEO-NIS-2026';
$CEO_DEFAULT_NAME     = 'المشرف العام (CEO)';

// ----------------------------------------------------------------------------
// 4) الروابط السرية الافتراضية للبوابات المخفية (يقدر الـ CEO يغيرها من داخل لوحته!)
// ----------------------------------------------------------------------------
$DEFAULT_CEO_SLUG     = 'ceo-hq-901';
$DEFAULT_TEACHER_SLUG = 'staff-t-402';
$DEFAULT_LEADER_SLUG  = 'lead-g-303';

// مفتاح طوارئ مستقل لاسترداد بوابة المشرف العام وعرض سجل الأمان إذا نسيت رابط الـ CEO المخصص
$CEO_RECOVERY_SLUG = 'ceo-recovery-nis-9921';

// مفاتيح بوابة الطوارئ والأمن المتقدم
$CEO_RECOVERY_MASTER_KEY  = getenv('NIS_RECOVERY_KEY') ?: 'CHANGE-ME-IN-CONFIG-LOCAL';
$CEO_RECOVERY_DEFAULT_PIN = getenv('NIS_RECOVERY_PIN') ?: '901921';

// مفاتيح بوابة المفاتيح السرية المستقلة (تنفرد بتعديل بيانات وروابط وإعدادات الإشراف الأعلى)
$SOVEREIGN_KEYRING_SLUG     = getenv('NIS_KEYRING_SLUG') ?: 'sovereign-key-nis-7740';
$SOVEREIGN_KEYRING_PASSCODE = getenv('NIS_KEYRING_PASSCODE') ?: 'CHANGE-ME-KEYRING-PASSCODE-IN-CONFIG-LOCAL';

// مفتاح التشفير الرئيسي لقاعدة البيانات والروابط والطلبات (AES-256-GCM DB + Portal Token + API Wire Encryption)
$NIS_CRYPTO_SECRET = getenv('NIS_CRYPTO_KEY') ?: 'CHANGE-ME-CRYPTO-KEY-IN-CONFIG-LOCAL';

// تحميل الإعدادات المحلية الخاصة (غير مرفوعة على GitHub) إن وُجدت
if (is_file(__DIR__ . '/config.local.php')) {
    include __DIR__ . '/config.local.php';
}

// ----------------------------------------------------------------------------
// 5) حدود الرفع والأمان والحماية من الإضافات والسبام
// ----------------------------------------------------------------------------
$MAX_UPLOAD_MB           = 6;         // الحد الأقصى للملف الواحد بالميجابايت (تحت حد 10MB في InfinityFree)
$ALLOWED_PHOTO_EXTS      = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
$ALLOWED_FILE_EXTS       = ['txt', 'pdf'];

$DEFAULT_COMMENT_MODE    = 'instant'; // 'instant' أو 'approval'
$DEFAULT_MAX_STRIKES     = 3;         // مخالفات الشتائم قبل الكتم التلقائي
$DEFAULT_EXTENSION_GUARD = 'strict';  // 'strict' (إيقاف الفيديو حتى تعطيل الإضافات — افتراضي) أو 'strip' (إخفاء تلقائي بدون إزعاج)
$DEFAULT_MAINTENANCE_MSG = 'المنصة قيد التحديث والصيانة المؤقتة لتحسين الخدمة. سنعود للعمل خلال دقائق.';

$LOGIN_MAX_ATTEMPTS      = 8;         // الحد الأقصى لمحاولات الدخول الخاطئة خلال نافذة الحظر
$LOGIN_WINDOW_SEC        = 600;       // 10 دقائق
$COMMENT_COOLDOWN_SEC    = 10;        // 10 ثواني بين كل تعليق والتاني لمنع السبام

date_default_timezone_set('Africa/Cairo');

define('NIS_ROOT', dirname(__DIR__));
define('NIS_UPLOADS_DIR', NIS_ROOT . DIRECTORY_SEPARATOR . 'uploads');
