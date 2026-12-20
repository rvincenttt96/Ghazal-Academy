<?php
/**
 * Nextcloud (cloud.ghazalify.com) automatic teacher account sync.
 * Reads Nextcloud DB config from local server config (never hardcoded in Git).
 */

function cloud_sync_load_config(): ?array
{
    $override = __DIR__ . '/cloud-config.php';
    if (is_file($override)) {
        $cfg = require $override;
        if (is_array($cfg) && !empty($cfg['dbname']) && !empty($cfg['dbuser'])) {
            return $cfg;
        }
    }

    // Read Nextcloud's own config/config.php on the same host (sets $CONFIG array)
    $candidates = [
        dirname(__DIR__, 3) . '/cloud.ghazalify.com/public_html/config/config.php',
        '/home/ghazali1/domains/cloud.ghazalify.com/public_html/config/config.php',
    ];
    foreach ($candidates as $path) {
        if (is_file($path) && is_readable($path)) {
            $CONFIG = [];
            try {
                include $path;
            } catch (Throwable $e) {
                continue;
            }
            if (is_array($CONFIG) && !empty($CONFIG['dbname']) && !empty($CONFIG['dbuser'])) {
                return [
                    'dbhost' => (string)($CONFIG['dbhost'] ?? 'localhost'),
                    'dbname' => (string)$CONFIG['dbname'],
                    'dbuser' => (string)$CONFIG['dbuser'],
                    'dbpassword' => (string)($CONFIG['dbpassword'] ?? ''),
                    'dbtableprefix' => (string)($CONFIG['dbtableprefix'] ?? 'oc_'),
                ];
            }
        }
    }

    return null;
}

function cloud_sync_hash_password(string $plain): string
{
    if (defined('PASSWORD_ARGON2ID')) {
        $h = @password_hash($plain, PASSWORD_ARGON2ID);
        if (is_string($h) && $h !== '') {
            return '3|' . $h;
        }
    }
    return '1|' . password_hash($plain, PASSWORD_BCRYPT);
}

/**
 * Ensures a teacher has a Nextcloud account in `oc_users` and belongs to group `teachers`.
 * Strictly idempotent: existing passwords are NEVER overwritten.
 */
function cloud_sync_ensure_teacher(string $username, string $full_name, ?string $password = null): array
{
    $uid = trim($username);
    if ($uid === '') {
        return ['ok' => false, 'reason' => 'empty_username'];
    }
    $cfg = cloud_sync_load_config();
    if (!$cfg) {
        return ['ok' => false, 'reason' => 'cloud_config_unavailable'];
    }

    $prefix = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($cfg['dbtableprefix'] ?? 'oc_'));
    if ($prefix === '') {
        $prefix = 'oc_';
    }

    try {
        $cpdo = new PDO(
            'mysql:host=' . $cfg['dbhost'] . ';dbname=' . $cfg['dbname'] . ';charset=utf8mb4',
            $cfg['dbuser'],
            $cfg['dbpassword'],
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]
        );

        $uid_lower = function_exists('mb_strtolower') ? mb_strtolower($uid, 'UTF-8') : strtolower($uid);
        $display = trim($full_name) !== '' ? trim($full_name) : $uid;
        $pw_plain = ($password !== null && $password !== '') ? $password : $uid;

        $st = $cpdo->prepare("SELECT uid FROM `{$prefix}users` WHERE uid_lower = ? LIMIT 1");
        $st->execute([$uid_lower]);
        $existing_uid = $st->fetchColumn();

        $created = false;
        if ($existing_uid === false) {
            $hash = cloud_sync_hash_password($pw_plain);
            $ins = $cpdo->prepare("INSERT INTO `{$prefix}users` (uid, displayname, password, uid_lower) VALUES (?, ?, ?, ?)");
            $ins->execute([$uid, $display, $hash, $uid_lower]);
            $target_uid = $uid;
            $created = true;
        } else {
            $target_uid = (string)$existing_uid;
        }

        // Ensure membership in `teachers` group so shared material folders are visible immediately
        $grp = $cpdo->prepare("INSERT IGNORE INTO `{$prefix}group_user` (gid, uid) VALUES ('teachers', ?)");
        $grp->execute([$target_uid]);

        return [
            'ok' => true,
            'uid' => $target_uid,
            'created' => $created,
            'group' => 'teachers',
        ];
    } catch (Throwable $e) {
        error_log('cloud_sync_ensure_teacher: ' . $e->getMessage());
        return ['ok' => false, 'reason' => $e->getMessage()];
    }
}
