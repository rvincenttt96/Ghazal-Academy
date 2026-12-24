<?php
/**
 * Ghazal Academy Mobile API v1 — shared bootstrap & Bearer token auth.
 * Strictly read/write scoped; never modifies existing web session behavior.
 */

ini_set('display_errors', '0');
error_reporting(E_ALL & ~E_NOTICE & ~E_DEPRECATED);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, no-cache, must-revalidate');

// Allow Expo Go / local dev testing cleanly
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '') {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
    header('Access-Control-Allow-Credentials: true');
    header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Auth-Token');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/digits.php';

function api_json(array $payload, int $status = 200): void {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function api_error(string $message, int $status = 400, array $extra = []): void {
    api_json(array_merge(['ok' => false, 'error' => $message], $extra), $status);
}

function api_input(): array {
    $ct = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($ct, 'application/json') !== false) {
        $raw = file_get_contents('php://input');
        $decoded = json_decode((string)$raw, true);
        if (is_array($decoded)) {
            return $decoded;
        }
    }
    return $_POST ?: [];
}

function api_ensure_token_table(PDO $pdo): void {
    static $done = false;
    if ($done) {
        return;
    }
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS mobile_api_tokens (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            token_hash CHAR(64) NOT NULL UNIQUE,
            device_name VARCHAR(120) NOT NULL DEFAULT '',
            platform VARCHAR(20) NOT NULL DEFAULT 'android',
            push_token VARCHAR(255) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            last_used_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            expires_at DATETIME NOT NULL,
            revoked_at DATETIME DEFAULT NULL,
            INDEX idx_user_active (user_id, revoked_at, expires_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    $done = true;
}

function api_extract_bearer_token(): string {
    $candidates = [
        $_SERVER['HTTP_AUTHORIZATION'] ?? '',
        $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '',
        $_SERVER['HTTP_X_AUTH_TOKEN'] ?? '',
    ];
    if (function_exists('getallheaders')) {
        $headers = getallheaders();
        if (is_array($headers)) {
            foreach ($headers as $k => $v) {
                $lk = strtolower((string)$k);
                if ($lk === 'authorization' || $lk === 'x-auth-token') {
                    $candidates[] = (string)$v;
                }
            }
        }
    }
    foreach ($candidates as $val) {
        $val = trim((string)$val);
        if ($val === '') {
            continue;
        }
        if (stripos($val, 'Bearer ') === 0) {
            return trim(substr($val, 7));
        }
        if (preg_match('/^[a-f0-9]{64}$/i', $val)) {
            return $val;
        }
    }
    return '';
}

function api_avatar_url(?string $avatar): ?string {
    $avatar = trim((string)$avatar);
    if ($avatar === '') {
        return null;
    }
    if (preg_match('#^https?://#i', $avatar)) {
        return $avatar;
    }
    return 'https://panel.ghazalify.com/' . ltrim($avatar, '/');
}

function api_authenticate(PDO $pdo, array $allowed_roles = ['student']): array {
    api_ensure_token_table($pdo);
    $raw = api_extract_bearer_token();
    if ($raw === '' || strlen($raw) < 32) {
        api_error('لطفاً وارد حساب کاربری خود شوید.', 401, ['code' => 'UNAUTHORIZED']);
    }
    $hash = hash('sha256', $raw);
    $st = $pdo->prepare("
        SELECT t.id AS token_id, t.user_id, t.expires_at, t.revoked_at,
               u.username, u.full_name, u.phone, u.avatar, u.role
        FROM mobile_api_tokens t
        JOIN users u ON u.id = t.user_id
        WHERE t.token_hash = ?
          AND u.is_deleted = 0
        LIMIT 1
    ");
    $st->execute([$hash]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row || !empty($row['revoked_at']) || strtotime((string)$row['expires_at']) < time()) {
        api_error('نشست شما منقضی شده است. لطفاً دوباره وارد شوید.', 401, ['code' => 'TOKEN_EXPIRED']);
    }
    if ($allowed_roles && !in_array((string)$row['role'], $allowed_roles, true)) {
        api_error('این نسخه فعلاً مخصوص دانش‌آموزان است.', 403, ['code' => 'ROLE_NOT_SUPPORTED']);
    }
    try {
        $pdo->prepare("UPDATE mobile_api_tokens SET last_used_at = NOW() WHERE id = ?")
            ->execute([(int)$row['token_id']]);
    } catch (Throwable $e) {
        // non-fatal
    }
    return [
        'token_id' => (int)$row['token_id'],
        'id' => (int)$row['user_id'],
        'username' => (string)$row['username'],
        'full_name' => (string)($row['full_name'] ?? ''),
        'phone' => (string)($row['phone'] ?? ''),
        'avatar' => api_avatar_url($row['avatar'] ?? null),
        'role' => (string)$row['role'],
    ];
}
