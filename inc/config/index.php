<?php
/**
 * XDS Zimbabwe — Core Configuration, PDO Connection, Path Constants & Helpers
 * Module: inc/config/index.php
 */

declare(strict_types=1);

if (defined('XDS_CONFIG_LOADED')) {
    return;
}
define('XDS_CONFIG_LOADED', true);

// -----------------------------------------------------------------------------
// 1. Session & Security Bootstrap
// -----------------------------------------------------------------------------
if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (
        (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
        (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443) ||
        (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
    );

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// -----------------------------------------------------------------------------
// 2. Environment, Base URL & Hardcoded Asset Path Constants
//    (DB stores ONLY filenames; PHP injects them onto these base constants.)
// -----------------------------------------------------------------------------
define('ROOT_DIR', realpath(__DIR__ . '/../../') ?: dirname(__DIR__, 2));

$scheme = (
    (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
    (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
) ? 'https' : 'http';

$host = $_SERVER['HTTP_HOST'] ?? 'www.xds.co.zw';
$docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : '';
$basePath = '/';

if ($docRoot && str_starts_with(str_replace('\\', '/', ROOT_DIR), str_replace('\\', '/', $docRoot))) {
    $rel = trim(substr(str_replace('\\', '/', ROOT_DIR), strlen(str_replace('\\', '/', $docRoot))), '/');
    $basePath = $rel === '' ? '/' : '/' . $rel . '/';
}

define('BASE_PATH', $basePath);
define('SITE_ORIGIN', $scheme . '://' . $host);
define('BASE_URL', SITE_ORIGIN . BASE_PATH);
define('CANONICAL_ORIGIN', 'https://xds.co.zw');
define('CANONICAL_BASE_URL', CANONICAL_ORIGIN . '/');

define('ASSETS_URL', BASE_PATH . 'assets/');
define('ASSETS_CSS_URL', ASSETS_URL . 'css/');
define('ASSETS_JS_URL', ASSETS_URL . 'js/');
define('ASSETS_IMAGES_URL', ASSETS_URL . 'images/');
define('ASSETS_SYSTEM_URL', ASSETS_IMAGES_URL . 'system/');
define('ASSETS_ARTICLES_URL', ASSETS_IMAGES_URL . 'articles/');
define('ASSETS_DOCUMENTS_URL', ASSETS_URL . 'documents/');

// -----------------------------------------------------------------------------
// 3. Database Configuration (`inungutech_xds` / `inungutech_admin`)
//    Optional local override file: inc/config/db.local.php
// -----------------------------------------------------------------------------
if (is_file(__DIR__ . '/db.local.php')) {
    require_once __DIR__ . '/db.local.php';
}

if (!defined('DB_HOST')) define('DB_HOST', getenv('XDS_DB_HOST') ?: '127.0.0.1');
if (!defined('DB_PORT')) define('DB_PORT', getenv('XDS_DB_PORT') ?: '3306');
if (!defined('DB_NAME')) define('DB_NAME', getenv('XDS_DB_NAME') ?: 'inungutech_xds');
if (!defined('DB_USER')) define('DB_USER', getenv('XDS_DB_USER') ?: 'inungutech_admin');
if (!defined('DB_PASS')) define('DB_PASS', getenv('XDS_DB_PASS') !== false ? (string)getenv('XDS_DB_PASS') : '');
if (!defined('DB_CHARSET')) define('DB_CHARSET', 'utf8mb4');
if (!defined('DB_SOCKET')) define('DB_SOCKET', getenv('XDS_DB_SOCKET') ?: '/opt/lampp/var/mysql/mysql.sock');

/**
 * Returns a singleton PDO instance or null if database is unreachable.
 * Tries TCP first, then LAMPP Unix socket if present.
 */
function xds_db(): ?PDO
{
    static $pdo = false;
    if ($pdo !== false) {
        return $pdo;
    }

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_TIMEOUT            => 3,
    ];

    $dsns = [
        sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', DB_HOST, DB_PORT, DB_NAME, DB_CHARSET),
    ];

    if (DB_SOCKET !== '' && file_exists(DB_SOCKET)) {
        $dsns[] = sprintf('mysql:unix_socket=%s;dbname=%s;charset=%s', DB_SOCKET, DB_NAME, DB_CHARSET);
    }

    foreach ($dsns as $dsn) {
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
            return $pdo;
        } catch (Throwable $e) {
            error_log('[XDS DB] Connection attempt failed: ' . $e->getMessage());
        }
    }

    $pdo = null;
    return $pdo;
}

function xds_db_connected(): bool
{
    return xds_db() !== null;
}

function xds_portal_href(string $url): string
{
    $trimmed = trim($url);
    if ($trimmed === '') {
        return xds_url('portal/');
    }
    if (preg_match('#^https?://#i', $trimmed)) {
        return $trimmed;
    }
    return xds_url(ltrim($trimmed, '/'));
}

function xds_is_external_url(string $url): bool
{
    return (bool)preg_match('#^https?://#i', trim($url));
}

// -----------------------------------------------------------------------------
// 4. URL, Asset & Escaping Helpers
// -----------------------------------------------------------------------------
function xds_url(string $path = ''): string
{
    $clean = ltrim($path, '/');
    return BASE_PATH . $clean;
}

function xds_canonical(string $path = ''): string
{
    $clean = ltrim($path, '/');
    return CANONICAL_BASE_URL . $clean;
}

function xds_system_asset(string $filename): string
{
    return ASSETS_SYSTEM_URL . rawurlencode(basename($filename));
}

function xds_image_asset(string $filename): string
{
    return ASSETS_IMAGES_URL . rawurlencode(basename($filename));
}

function xds_article_asset(string $slug, string $filename): string
{
    $safeSlug = preg_replace('/[^a-z0-9-]/i', '', $slug) ?: 'default';
    return ASSETS_ARTICLES_URL . $safeSlug . '/' . rawurlencode(basename($filename));
}

function xds_document_asset(string $purpose, string $docFolder, string $filename): string
{
    $safePurpose = preg_replace('/[^a-z0-9_-]/i', '', $purpose) ?: 'general';
    $safeFolder  = preg_replace('/[^a-z0-9_-]/i', '', $docFolder) ?: 'document';
    return ASSETS_DOCUMENTS_URL . $safePurpose . '/' . $safeFolder . '/' . rawurlencode(basename($filename));
}

function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function xds_decode_json($value, array $default = []): array
{
    if (is_array($value)) {
        return $value;
    }
    if (!is_string($value) || trim($value) === '') {
        return $default;
    }
    $decoded = json_decode($value, true);
    return is_array($decoded) ? $decoded : $default;
}

// -----------------------------------------------------------------------------
// 5. CSRF & JSON Response Helpers
// -----------------------------------------------------------------------------
function xds_csrf_token(): string
{
    if (empty($_SESSION['xds_csrf_token'])) {
        $_SESSION['xds_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['xds_csrf_token'];
}

function xds_verify_csrf(?string $token): bool
{
    if (empty($token) || empty($_SESSION['xds_csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['xds_csrf_token'], $token);
}

function xds_json_response(array $payload, int $statusCode = 200): never
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// -----------------------------------------------------------------------------
// 6. Per-Page Data Loaders (PDO with Safe Fallback Defaults)
// -----------------------------------------------------------------------------
require_once __DIR__ . '/defaults.php';

function xds_fetch_single_table(string $table, string $fallbackKey): array
{
    $allowed = [
        'site_system',
        'page_home',
        'page_about',
        'page_credit_services',
        'page_agricultural_services',
        'page_authentication_services',
        'page_data_privacy',
        'page_contact',
    ];
    if (!in_array($table, $allowed, true)) {
        return xds_defaults($fallbackKey);
    }

    $pdo = xds_db();
    if ($pdo !== null) {
        try {
            $stmt = $pdo->query("SELECT * FROM `{$table}` ORDER BY `id` ASC LIMIT 1");
            $row = $stmt ? $stmt->fetch() : false;
            if (is_array($row) && !empty($row)) {
                return array_merge(xds_defaults($fallbackKey), $row);
            }
        } catch (Throwable $e) {
            error_log("[XDS DB] Fallback triggered for {$table}: " . $e->getMessage());
        }
    }

    return xds_defaults($fallbackKey);
}

function xds_get_system(): array
{
    static $system = null;
    if ($system !== null) {
        return $system;
    }
    $row = xds_fetch_single_table('site_system', 'site_system');
    $row['social_links'] = xds_decode_json($row['social_links_json'] ?? null, []);
    $row['regional_links'] = xds_decode_json($row['regional_links_json'] ?? null, []);
    $system = $row;
    return $system;
}

function xds_get_articles(?string $category = null, ?string $search = null, int $page = 1, int $perPage = 12): array
{
    $pdo = xds_db();
    $page = max(1, $page);
    $perPage = max(1, min(50, $perPage));
    $offset = ($page - 1) * $perPage;

    if ($pdo !== null) {
        try {
            $where = ['`is_active` = 1'];
            $params = [];
            if ($category !== null && $category !== '' && strtolower($category) !== 'all') {
                $where[] = '`category` = :category';
                $params[':category'] = $category;
            }
            if ($search !== null && trim($search) !== '') {
                $where[] = '(`title` LIKE :q1 OR `summary` LIKE :q2 OR `category` LIKE :q3)';
                $like = '%' . trim($search) . '%';
                $params[':q1'] = $like;
                $params[':q2'] = $like;
                $params[':q3'] = $like;
            }
            $whereSql = implode(' AND ', $where);

            $countStmt = $pdo->prepare("SELECT COUNT(*) FROM `page_articles` WHERE {$whereSql}");
            $countStmt->execute($params);
            $total = (int)$countStmt->fetchColumn();

            $sql = "SELECT * FROM `page_articles` WHERE {$whereSql} ORDER BY `sort_order` ASC, `published_date` DESC LIMIT :limit OFFSET :offset";
            $stmt = $pdo->prepare($sql);
            foreach ($params as $k => $v) {
                $stmt->bindValue($k, $v, PDO::PARAM_STR);
            }
            $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();
            $items = $stmt->fetchAll();

            $catStmt = $pdo->query("SELECT DISTINCT `category` FROM `page_articles` WHERE `is_active` = 1 ORDER BY `category` ASC");
            $categories = $catStmt ? $catStmt->fetchAll(PDO::FETCH_COLUMN) : [];

            return [
                'items'       => $items,
                'total'       => $total,
                'page'        => $page,
                'per_page'    => $perPage,
                'total_pages' => (int)ceil($total / $perPage),
                'categories'  => $categories,
            ];
        } catch (Throwable $e) {
            error_log('[XDS DB] Articles fallback: ' . $e->getMessage());
        }
    }

    $all = xds_defaults('page_articles');
    $categories = array_values(array_unique(array_column($all, 'category')));
    sort($categories);

    $filtered = array_values(array_filter($all, static function (array $item) use ($category, $search): bool {
        if ($category !== null && $category !== '' && strtolower($category) !== 'all') {
            if (strcasecmp($item['category'], $category) !== 0) {
                return false;
            }
        }
        if ($search !== null && trim($search) !== '') {
            $q = mb_strtolower(trim($search));
            $haystack = mb_strtolower($item['title'] . ' ' . $item['summary'] . ' ' . $item['category']);
            if (!str_contains($haystack, $q)) {
                return false;
            }
        }
        return true;
    }));

    $total = count($filtered);
    return [
        'items'       => array_slice($filtered, $offset, $perPage),
        'total'       => $total,
        'page'        => $page,
        'per_page'    => $perPage,
        'total_pages' => max(1, (int)ceil($total / $perPage)),
        'categories'  => $categories,
    ];
}

function xds_get_article_by_slug(string $slug): ?array
{
    $safeSlug = preg_replace('/[^a-z0-9-]/i', '', $slug) ?: '';
    if ($safeSlug === '') {
        return null;
    }

    $pdo = xds_db();
    if ($pdo !== null) {
        try {
            $stmt = $pdo->prepare("SELECT * FROM `page_articles` WHERE `slug` = :slug AND `is_active` = 1 LIMIT 1");
            $stmt->execute([':slug' => $safeSlug]);
            $row = $stmt->fetch();
            if (is_array($row) && !empty($row)) {
                return $row;
            }
        } catch (Throwable $e) {
            error_log('[XDS DB] Article slug fallback: ' . $e->getMessage());
        }
    }

    foreach (xds_defaults('page_articles') as $item) {
        if ($item['slug'] === $safeSlug) {
            return $item;
        }
    }
    return null;
}

function xds_get_faqs(?string $category = null, ?string $search = null): array
{
    $pdo = xds_db();
    if ($pdo !== null) {
        try {
            $where = ['`is_active` = 1'];
            $params = [];
            if ($category !== null && $category !== '' && strtolower($category) !== 'all') {
                $where[] = '`category` = :category';
                $params[':category'] = $category;
            }
            if ($search !== null && trim($search) !== '') {
                $where[] = '(`question` LIKE :q1 OR `answer` LIKE :q2 OR `category` LIKE :q3)';
                $like = '%' . trim($search) . '%';
                $params[':q1'] = $like;
                $params[':q2'] = $like;
                $params[':q3'] = $like;
            }
            $whereSql = implode(' AND ', $where);
            $stmt = $pdo->prepare("SELECT * FROM `page_faq` WHERE {$whereSql} ORDER BY `sort_order` ASC, `id` ASC");
            $stmt->execute($params);
            $items = $stmt->fetchAll();

            $catStmt = $pdo->query("SELECT DISTINCT `category` FROM `page_faq` WHERE `is_active` = 1 ORDER BY `category` ASC");
            $categories = $catStmt ? $catStmt->fetchAll(PDO::FETCH_COLUMN) : [];

            return [
                'items'      => $items,
                'categories' => $categories,
                'total'      => count($items),
            ];
        } catch (Throwable $e) {
            error_log('[XDS DB] FAQ fallback: ' . $e->getMessage());
        }
    }

    $all = xds_defaults('page_faq');
    $categories = array_values(array_unique(array_column($all, 'category')));
    sort($categories);

    $filtered = array_values(array_filter($all, static function (array $item) use ($category, $search): bool {
        if ($category !== null && $category !== '' && strtolower($category) !== 'all') {
            if (strcasecmp($item['category'], $category) !== 0) {
                return false;
            }
        }
        if ($search !== null && trim($search) !== '') {
            $q = mb_strtolower(trim($search));
            $haystack = mb_strtolower($item['question'] . ' ' . $item['answer'] . ' ' . $item['category']);
            if (!str_contains($haystack, $q)) {
                return false;
            }
        }
        return true;
    }));

    return [
        'items'      => $filtered,
        'categories' => $categories,
        'total'      => count($filtered),
    ];
}

// -----------------------------------------------------------------------------
// 7. Unified Portal & CMS Session / Role Helpers
// -----------------------------------------------------------------------------
function xds_current_user(): ?array
{
    $user = $_SESSION['xds_user'] ?? null;
    return is_array($user) && !empty($user['email']) ? $user : null;
}

function xds_is_logged_in(): bool
{
    return xds_current_user() !== null;
}

function xds_is_admin(): bool
{
    $u = xds_current_user();
    return $u !== null && in_array($u['role'] ?? '', ['admin', 'editor'], true);
}

function xds_is_super_admin(): bool
{
    $u = xds_current_user();
    return $u !== null && ($u['role'] ?? '') === 'admin';
}

function xds_redirect_for_role(string $role): string
{
    if (in_array($role, ['admin', 'editor'], true)) {
        return xds_url('cms/');
    }
    return xds_url('credit-portal/');
}

function xds_require_login(): array
{
    $user = xds_current_user();
    if ($user === null) {
        header('Location: ' . xds_url('portal/'), true, 302);
        exit;
    }
    return $user;
}

function xds_require_admin(): array
{
    $user = xds_require_login();
    if (!in_array($user['role'] ?? '', ['admin', 'editor'], true)) {
        header('Location: ' . xds_url('credit-portal/'), true, 302);
        exit;
    }
    return $user;
}

function xds_log_cms_activity(string $section, string $action, string $summary, ?string $actorName = null): void
{
    $pdo = xds_db();
    if ($pdo === null) {
        return;
    }
    $user = xds_current_user();
    $resolvedName = $actorName !== null && trim($actorName) !== ''
        ? trim($actorName)
        : (string)($user['full_name'] ?? 'System');
    $resolvedUid = ($actorName !== null && trim($actorName) !== '') ? null : ($user['id'] ?? null);

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO `cms_activity_log` (`user_id`, `user_name`, `section`, `action`, `summary`)
             VALUES (:uid, :uname, :sec, :act, :sum)'
        );
        $stmt->execute([
            ':uid'   => $resolvedUid,
            ':uname' => substr($resolvedName, 0, 120),
            ':sec'   => substr($section, 0, 80),
            ':act'   => substr($action, 0, 60),
            ':sum'   => substr($summary, 0, 255),
        ]);
    } catch (Throwable $e) {
        error_log('[XDS CMS Log] ' . $e->getMessage());
    }
}

// -----------------------------------------------------------------------------
// 8. Secret Storage Helpers & Paynow / Billable Services Loaders
// -----------------------------------------------------------------------------
function xds_app_encryption_key(): ?string
{
    $raw = defined('XDS_APP_KEY') ? (string)XDS_APP_KEY : (string)(getenv('XDS_APP_KEY') ?: '');
    $raw = trim($raw);
    if ($raw === '') {
        return null;
    }
    return hash('sha256', $raw, true);
}

function xds_encrypt_secret(string $plaintext): string
{
    $plaintext = trim($plaintext);
    if ($plaintext === '') {
        return '';
    }
    $key = xds_app_encryption_key();
    if ($key === null || !function_exists('openssl_encrypt')) {
        return $plaintext;
    }
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
    if ($cipher === false) {
        return $plaintext;
    }
    return 'enc:v1:' . base64_encode($iv . $tag . $cipher);
}

function xds_decrypt_secret(string $stored): string
{
    $stored = trim($stored);
    if ($stored === '') {
        return '';
    }
    if (!str_starts_with($stored, 'enc:v1:')) {
        return $stored;
    }
    $key = xds_app_encryption_key();
    if ($key === null || !function_exists('openssl_decrypt')) {
        return '';
    }
    $raw = base64_decode(substr($stored, 7), true);
    if ($raw === false || strlen($raw) < 29) {
        return '';
    }
    $iv     = substr($raw, 0, 12);
    $tag    = substr($raw, 12, 16);
    $cipher = substr($raw, 28);
    $plain  = openssl_decrypt($cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
    return $plain === false ? '' : $plain;
}

function xds_mask_secret(string $plaintext): string
{
    $plaintext = trim($plaintext);
    if ($plaintext === '') {
        return '';
    }
    $len = strlen($plaintext);
    if ($len <= 4) {
        return str_repeat('•', 8);
    }
    return str_repeat('•', 8) . substr($plaintext, -4);
}

function xds_normalize_currency(string $currency): ?string
{
    $upper = strtoupper(trim($currency));
    if ($upper === 'USD') {
        return 'USD';
    }
    if ($upper === 'ZIG' || $upper === 'ZWG') {
        return 'ZiG';
    }
    return null;
}

/**
 * Returns active Paynow merchant credentials for 'USD' or 'ZiG', or null if inactive/unconfigured.
 * Environment overrides (XDS_PAYNOW_USD_ID / XDS_PAYNOW_USD_KEY, XDS_PAYNOW_ZIG_ID / XDS_PAYNOW_ZIG_KEY)
 * take precedence over database rows when both ID and Key are present.
 */
function xds_get_paynow_config(string $currency, bool $requireActive = true): ?array
{
    $cur = xds_normalize_currency($currency);
    if ($cur === null) {
        return null;
    }

    $envPrefix = $cur === 'USD' ? 'XDS_PAYNOW_USD' : 'XDS_PAYNOW_ZIG';
    $envId     = trim((string)(getenv($envPrefix . '_ID') ?: ''));
    $envKey    = trim((string)(getenv($envPrefix . '_KEY') ?: ''));
    $envEmail  = trim((string)(getenv($envPrefix . '_EMAIL') ?: 'info@xds.co.zw'));
    $envMode   = strtolower(trim((string)(getenv($envPrefix . '_MODE') ?: 'live'))) === 'test' ? 'test' : 'live';

    if ($envId !== '' && $envKey !== '') {
        return [
            'currency'        => $cur,
            'integration_id'  => $envId,
            'integration_key' => $envKey,
            'merchant_email'  => $envEmail,
            'mode'            => $envMode,
            'is_active'       => 1,
            'source'          => 'env',
        ];
    }

    $pdo = xds_db();
    if ($pdo === null) {
        return null;
    }

    try {
        $sql = 'SELECT * FROM `paynow_settings` WHERE `currency` = :cur';
        if ($requireActive) {
            $sql .= ' AND `is_active` = 1';
        }
        $sql .= ' LIMIT 1';
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':cur' => $cur]);
        $row = $stmt->fetch();
        if (!is_array($row) || empty($row)) {
            return null;
        }

        $id  = trim((string)($row['integration_id'] ?? ''));
        $key = xds_decrypt_secret((string)($row['integration_key'] ?? ''));
        if ($id === '' || $key === '') {
            return null;
        }

        return [
            'id'              => (int)$row['id'],
            'currency'        => $cur,
            'integration_id'  => $id,
            'integration_key' => $key,
            'merchant_email'  => trim((string)($row['merchant_email'] ?? 'info@xds.co.zw')),
            'mode'            => ($row['mode'] ?? 'test') === 'live' ? 'live' : 'test',
            'is_active'       => (int)($row['is_active'] ?? 0),
            'source'          => 'db',
        ];
    } catch (Throwable $e) {
        error_log('[XDS Paynow Config] ' . $e->getMessage());
        return null;
    }
}

/**
 * Returns both USD & ZiG Paynow setting rows for CMS display (masked by default).
 */
function xds_get_all_paynow_settings(bool $masked = true): array
{
    $rows = [];
    $pdo = xds_db();
    if ($pdo !== null) {
        try {
            $stmt = $pdo->query('SELECT * FROM `paynow_settings` ORDER BY FIELD(`currency`, "USD", "ZiG")');
            $rows = $stmt ? $stmt->fetchAll() : [];
        } catch (Throwable $e) {
            error_log('[XDS Paynow Settings] ' . $e->getMessage());
        }
    }

    if (empty($rows)) {
        $rows = xds_defaults('paynow_settings');
    }

    $out = [];
    foreach ($rows as $row) {
        $cur = $row['currency'] ?? 'USD';
        $plainKey = xds_decrypt_secret((string)($row['integration_key'] ?? ''));
        $envPrefix = $cur === 'USD' ? 'XDS_PAYNOW_USD' : 'XDS_PAYNOW_ZIG';
        $envOverride = trim((string)(getenv($envPrefix . '_ID') ?: '')) !== '' && trim((string)(getenv($envPrefix . '_KEY') ?: '')) !== '';

        $item = [
            'id'             => (int)($row['id'] ?? 0),
            'currency'       => $cur,
            'integration_id' => (string)($row['integration_id'] ?? ''),
            'merchant_email' => (string)($row['merchant_email'] ?? 'info@xds.co.zw'),
            'mode'           => ($row['mode'] ?? 'test') === 'live' ? 'live' : 'test',
            'is_active'      => (int)($row['is_active'] ?? 0),
            'has_key'        => $plainKey !== '' || $envOverride,
            'env_override'   => $envOverride,
            'updated_at'     => $row['updated_at'] ?? null,
        ];
        if ($masked) {
            $item['integration_key_masked'] = $plainKey !== '' ? xds_mask_secret($plainKey) : '';
        } else {
            $item['integration_key'] = $plainKey;
        }
        $out[] = $item;
    }

    return $out;
}

function xds_get_active_paynow_currencies(): array
{
    $currencies = [];
    foreach (['USD', 'ZiG'] as $cur) {
        if (xds_get_paynow_config($cur, true) !== null) {
            $currencies[] = $cur;
        }
    }
    return $currencies;
}

/**
 * Loads active CMS-managed billable bureau services (Credit, Commercial, Agricultural, Bundles).
 * Note: E Check is a separate external service and intentionally excluded.
 */
function xds_get_billable_services(?string $audience = null, ?string $category = null, bool $activeOnly = true): array
{
    $pdo = xds_db();
    if ($pdo !== null) {
        try {
            $where = [];
            $params = [];
            if ($activeOnly) {
                $where[] = '`is_active` = 1';
            }
            if ($audience !== null && in_array($audience, ['public', 'subscriber'], true)) {
                $where[] = '(`target_audience` = :aud OR `target_audience` = "both")';
                $params[':aud'] = $audience;
            }
            if ($category !== null && in_array($category, ['credit', 'commercial', 'agricultural', 'bundle'], true)) {
                $where[] = '`category` = :cat';
                $params[':cat'] = $category;
            }
            $whereSql = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';
            $stmt = $pdo->prepare("SELECT * FROM `billable_services` {$whereSql} ORDER BY `sort_order` ASC, `id` ASC");
            $stmt->execute($params);
            return $stmt->fetchAll();
        } catch (Throwable $e) {
            error_log('[XDS Billable Services] Fallback: ' . $e->getMessage());
        }
    }

    $all = xds_defaults('billable_services');
    return array_values(array_filter($all, static function (array $row) use ($audience, $category, $activeOnly): bool {
        if ($activeOnly && (int)($row['is_active'] ?? 1) !== 1) {
            return false;
        }
        if ($audience !== null && in_array($audience, ['public', 'subscriber'], true)) {
            $t = $row['target_audience'] ?? 'both';
            if ($t !== $audience && $t !== 'both') {
                return false;
            }
        }
        if ($category !== null && in_array($category, ['credit', 'commercial', 'agricultural', 'bundle'], true)) {
            if (($row['category'] ?? '') !== $category) {
                return false;
            }
        }
        return true;
    }));
}

