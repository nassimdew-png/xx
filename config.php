<?php
/* ========= Clinic PRO – config.php (موحّد) ========= */

define('APP_ENV', 'dev'); // ضع 'prod' عند التشغيل الحقيقي
date_default_timezone_set('Africa/Algiers');

/** عرض الأخطاء حسب البيئة */
if (APP_ENV === 'dev') {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(0);
}

/** الجلسة: اضبط الكوكي قبل البدء */
if (session_status() === PHP_SESSION_NONE) {
    session_name('clinicpro');
    $cookieParams = [
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true,
        'samesite' => 'Lax',
    ];
    if (PHP_VERSION_ID >= 70300) {
        session_set_cookie_params($cookieParams);
    } else {
        session_set_cookie_params(
            $cookieParams['lifetime'],
            $cookieParams['path'].'; samesite='.$cookieParams['samesite'],
            $cookieParams['domain'],
            $cookieParams['secure'],
            $cookieParams['httponly']
        );
    }
    session_start();
}

/** إعدادات قاعدة البيانات */
define('DB_HOST', 'localhost');
define('DB_NAME', 'nassvkwi_blood1');
define('DB_USER', 'nassvkwi_blood1');
define('DB_PASS', 'u?L#I@)J[bNm');

/** اتصال PDO واحد (db()) */
function db(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;

    $dsn = 'mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4';
    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (PDOException $e) {
        if (APP_ENV === 'dev') {
            die('Erreur connexion DB: '.$e->getMessage());
        }
        die('Erreur connexion DB.');
    }
    return $pdo;
}

/** دوال مساعدة أساسية */
function e($s): string { return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }

function base_url(string $path=''): string {
    // غيّرها إذا تغيّر مجلد المشروع
    $base = '/123';
    return rtrim($base, '/').'/'.ltrim($path, '/');
}

// Alias pour compatibilité (صفحات قديمة تستعمل url())
if (!function_exists('url')) {
    function url(string $path = ''): string {
        return base_url($path);
    }
}

function redirect(string $path): void {
    header('Location: '.$path);
    exit;
}

/** دخول */
function require_login(): void {
    if (empty($_SESSION['user_id'])) {
        if (APP_ENV === 'dev') {
            $_SESSION['user_id']   = 1;
            $_SESSION['user_name'] = 'admin';
        } else {
            redirect(base_url('login.php'));
        }
    }
}

/** CSRF (اختياري) */
function csrf_token(): string {
    if (empty($_SESSION['_csrf'])) { $_SESSION['_csrf'] = bin2hex(random_bytes(16)); }
    return $_SESSION['_csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="'.e(csrf_token()).'">'; }
function csrf_verify(): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $ok = isset($_POST['_csrf'], $_SESSION['_csrf']) && hash_equals($_SESSION['_csrf'], $_POST['_csrf']);
        if (!$ok) { http_response_code(400); die('Invalid CSRF token'); }
    }
}

/* === Assistant IA (قابل للتهيئة) === */
define('AI_ENABLED', false);          // غيّرها إلى true بعد ضبط الإعدادات أدناه
define('AI_ENDPOINT', 'https://api.openai.com/v1/chat/completions'); // Endpoint OpenAI
define('AI_API_KEY', '');             // ضع مفتاح OpenAI API هنا
define('AI_MODEL', 'gpt-4o-mini');    // النموذج الافتراضي
