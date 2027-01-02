<?php
/**
 * Sauber Digital Menu — Shared Helper Functions
 */

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
    session_start();
    if (isset($_SESSION['admin_id']) && function_exists('getDB')) {
        refreshAccount();
    }
}

function refreshAccount(): void
{
    $stmt = getDB()->prepare('SELECT full_name, role FROM admins WHERE id = ? AND session_version = ? AND is_active = 1');
    $stmt->execute([$_SESSION['admin_id'], $_SESSION['session_version'] ?? 0]);
    $account = $stmt->fetch();
    if ($account) {
        $_SESSION['admin_name'] = $account['full_name'];
        $_SESSION['admin_role'] = $account['role'];
    } else {
        unset($_SESSION['admin_id'], $_SESSION['admin_name'], $_SESSION['admin_role']);
        session_regenerate_id(true);
    }
}

function jsonResponse(array $data, int $statusCode = 200): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function getJsonInput(): array
{
    if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0])) !== 'application/json') jsonResponse(['success'=>false,'message'=>'JSON required'],415);
    $raw = file_get_contents('php://input', false, null, 0, 65537);
    if (strlen((string)$raw) > 65536) jsonResponse(['success'=>false,'message'=>'Request too large'],413);
    if (!$raw) {
        return [];
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) jsonResponse(['success' => false, 'message' => 'Invalid JSON'], 400);
    return $decoded;
}

function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function brandIconUrl(string $prefix = ''): string
{
    $version = systemSettings()['logo_version'];
    if ($version) return $prefix . 'brand-logo.php?v=' . $version;
    $path = 'assets/images/brand_icon.png';
    return $prefix . $path . '?v=' . filemtime(dirname(__DIR__) . '/' . $path);
}

function formatPrice($amount): string
{
    return APP_CURRENCY . number_format((float)$amount, 2);
}

// Persistent anonymous customer identifier, scoped to this installation.
function customerRef(): string
{
    $token = $_COOKIE['sauber_guest'] ?? '';
    if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D', $token)) {
        $token = bin2hex(random_bytes(32));
        $path = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
        $path = preg_replace('#/(api|admin|service|cashier)$#', '', $path);
        $path = implode('/', array_map('rawurlencode', array_map('rawurldecode', explode('/', $path))));
        setcookie('sauber_guest', $token, [
            'expires' => time() + 30 * 86400,
            'path' => rtrim($path, '/') . '/',
            'httponly' => true,
            'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'samesite' => 'Lax',
        ]);
        $_COOKIE['sauber_guest'] = $token;
    }
    return hash('sha256', $token);
}

function generateOrderCode(): string
{
    return 'SB-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(8)));
}

function requireAdminAuth(bool $api = false): void
{
    if (empty($_SESSION['admin_id'])) {
        if ($api) jsonResponse(['success' => false, 'message' => 'Login required'], 401);
        header('Location: login');
        exit;
    }
    if (!empty($_SESSION['must_change_password'])) {
        if ($api) jsonResponse(['success' => false, 'message' => 'Password change required'], 403);
        header('Location: password');
        exit;
    }
    if (($_SESSION['admin_role'] ?? '') !== 'owner') {
        if ($api) jsonResponse(['success' => false, 'message' => 'Owner access required'], 403);
        header('Location: ../service/dashboard');
        exit;
    }
}

function requireServiceAuth(bool $api = false, bool $allowPasswordChange = false, string $next = 'service'): void
{
    if (empty($_SESSION['admin_id']) || !in_array($_SESSION['admin_role'] ?? '', ['owner', 'staff'], true)) {
        if ($api) jsonResponse(['success' => false, 'message' => 'Login required'], 401);
        header('Location: ../admin/login?next=' . (in_array($next,['kitchen','cashier'],true) ? $next : 'service'));
        exit;
    }
    if (!$allowPasswordChange && !empty($_SESSION['must_change_password'])) {
        if ($api) jsonResponse(['success' => false, 'message' => 'Password change required'], 403);
        header('Location: ../admin/password'); exit;
    }
}

function csrfToken(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function verifyCsrf(bool $api = false): void
{
    $token = $api ? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '') : ($_POST['csrf_token'] ?? '');
    if (!is_string($token) || !hash_equals(csrfToken(), $token)) {
        if ($api) jsonResponse(['success' => false, 'message' => 'Invalid CSRF token'], 403);
        http_response_code(403);
        exit('Invalid CSRF token');
    }
}

function activeTable(PDO $pdo, string $code, bool $lock = false)
{
    $stmt = $pdo->prepare('SELECT id, table_code, table_name, seats, qr_token, qr_session_version FROM dining_tables WHERE table_code = ? AND is_active = 1' . ($lock ? ' FOR UPDATE' : ''));
    $stmt->execute([$code]);
    return $stmt->fetch();
}

function newTableQrToken(): string
{
    return bin2hex(random_bytes(32));
}

// Older installations and fresh seed rows receive their keys on the owner QR page.
function ensureTableQrTokens(PDO $pdo): void
{
    $ids = $pdo->query('SELECT id FROM dining_tables WHERE qr_token IS NULL')->fetchAll(PDO::FETCH_COLUMN);
    $stmt = $pdo->prepare('UPDATE dining_tables SET qr_token=? WHERE id=? AND qr_token IS NULL');
    foreach ($ids as $id) {
        $stmt->execute([newTableQrToken(), $id]);
    }
}

function tableQrQuery(array $table): string
{
    return http_build_query(['table'=>$table['table_code'], 'key'=>$table['qr_token']], '', '&', PHP_QUERY_RFC3986);
}

function grantCustomerTable(PDO $pdo, string $code, $key): bool
{
    if (!is_string($key) || !preg_match('/^[a-f0-9]{64}$/D', $key)) return false;
    $table = activeTable($pdo, $code);
    if (!$table || $table['table_code'] !== $code || !is_string($table['qr_token']) || !hash_equals($table['qr_token'], $key)) return false;
    $access = [
        'id'=>(int)$table['id'], 'code'=>$table['table_code'],
        'key_hash'=>hash('sha256', $table['qr_token']), 'version'=>(int)$table['qr_session_version']
    ];
    if (($_SESSION['customer_table_access'] ?? null) !== $access) {
        session_regenerate_id(true);
        $_SESSION['customer_table_access'] = $access;
    }
    return true;
}

// Match the current browser grant against the database on every customer operation.
// Returned fields are public; QR secrets are never included in API responses.
function authorizedCustomerTable(PDO $pdo, string $code, bool $lock = false): ?array
{
    $access = $_SESSION['customer_table_access'] ?? null;
    if (!is_array($access) || ($access['code'] ?? null) !== $code) return null;
    $table = activeTable($pdo, $code, $lock);
    if (!$table || $table['table_code'] !== $code || !is_string($table['qr_token']) ||
        (int)$table['id'] !== $access['id'] || (int)$table['qr_session_version'] !== $access['version'] ||
        !hash_equals($access['key_hash'], hash('sha256', $table['qr_token']))) {
        return null;
    }
    return ['table_code'=>$table['table_code'], 'table_name'=>$table['table_name'], 'seats'=>$table['seats']];
}

function denyCustomerTable(): void
{
    jsonResponse(['success'=>false, 'code'=>'TABLE_ACCESS_REQUIRED',
        'message'=>'សូម Scan QR Code នៅលើតុរបស់អ្នកម្ដងទៀត។'], 403);
}

// The caller holds the dining table lock while recording customer activity.
function markTableOccupied(PDO $pdo, string $tableCode): void
{
    $stmt = $pdo->prepare('UPDATE dining_tables SET occupied_since=COALESCE(occupied_since,NOW()) WHERE table_code=?');
    $stmt->execute([$tableCode]);
}

function ensureDefaultAdmin(PDO $pdo): bool
{
    $count = (int)$pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();
    if ($count === 0) {
        if (!defined("INITIAL_ADMIN_PASSWORD") || strlen(INITIAL_ADMIN_PASSWORD) < 12 || strlen(INITIAL_ADMIN_PASSWORD) > 72) return false;
        $stmt = $pdo->prepare(
            'INSERT INTO admins (username, password_hash, full_name, role) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([
            'admin',
            password_hash(INITIAL_ADMIN_PASSWORD, PASSWORD_DEFAULT),
            'Sauber Administrator',
            'owner',
        ]);
    }
    return true;
}

require_once __DIR__ . '/settings.php';

function getBaseUrl(): string
{
    $configured = systemSettings()['public_base_url'];
    if ($configured !== '') return rtrim($configured, '/');
    if (defined('PUBLIC_BASE_URL') && PUBLIC_BASE_URL !== '') return rtrim(PUBLIC_BASE_URL, '/');
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $scriptDir = dirname($_SERVER['SCRIPT_NAME'] ?? '');
    // Normalize if called from /admin, /service, /cashier, or /api
    $baseDir = preg_replace('#/(admin|service|cashier|api)$#', '', str_replace('\\', '/', $scriptDir));
    $baseDir = implode('/', array_map('rawurlencode', array_map('rawurldecode', explode('/', $baseDir))));
    return rtrim($scheme . '://' . $host . $baseDir, '/');
}
