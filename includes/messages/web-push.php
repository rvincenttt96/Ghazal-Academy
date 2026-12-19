<?php
/**
 * Pure-PHP Web Push Engine (RFC 8291 aes128gcm + RFC 8292 VAPID ES256)
 * Zero external libraries — works on standard PHP 7.4+/8.x with OpenSSL + cURL.
 */

function push_b64u_encode($bin) {
    return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
}

function push_b64u_decode($str) {
    $str = strtr((string)$str, '-_', '+/');
    $pad = strlen($str) % 4;
    if ($pad) {
        $str .= str_repeat('=', 4 - $pad);
    }
    return base64_decode($str);
}

function push_ensure_schema(PDO $pdo) {
    static $done = false;
    if ($done) return;
    $done = true;

    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS messenger_push_config (
                k VARCHAR(64) PRIMARY KEY,
                v TEXT NOT NULL,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS messenger_push_subscriptions (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                role VARCHAR(32) NOT NULL DEFAULT 'student',
                endpoint VARCHAR(500) NOT NULL,
                p256dh VARCHAR(255) NOT NULL,
                auth VARCHAR(128) NOT NULL,
                user_agent VARCHAR(255) NULL DEFAULT NULL,
                fail_count INT NOT NULL DEFAULT 0,
                last_used_at DATETIME NULL DEFAULT NULL,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_push_endpoint (endpoint(255)),
                KEY idx_push_user (user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS messenger_notification_prefs (
                user_id INT PRIMARY KEY,
                push_enabled TINYINT(1) NOT NULL DEFAULT 1,
                quiet_enabled TINYINT(1) NOT NULL DEFAULT 0,
                quiet_start VARCHAR(5) NOT NULL DEFAULT '22:00',
                quiet_end VARCHAR(5) NOT NULL DEFAULT '07:00',
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        // Session & device management columns (safe, idempotent)
        $cols = $pdo->query("SHOW COLUMNS FROM messenger_push_subscriptions")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('device_key', $cols, true)) {
            $pdo->exec("ALTER TABLE messenger_push_subscriptions ADD COLUMN device_key VARCHAR(64) NULL DEFAULT NULL AFTER role");
        }
        if (!in_array('session_id', $cols, true)) {
            $pdo->exec("ALTER TABLE messenger_push_subscriptions ADD COLUMN session_id VARCHAR(128) NULL DEFAULT NULL AFTER device_key");
        }
        if (!in_array('device_label', $cols, true)) {
            $pdo->exec("ALTER TABLE messenger_push_subscriptions ADD COLUMN device_label VARCHAR(80) NULL DEFAULT NULL AFTER session_id");
        }
        if (!in_array('last_active_at', $cols, true)) {
            $pdo->exec("ALTER TABLE messenger_push_subscriptions ADD COLUMN last_active_at DATETIME NULL DEFAULT NULL AFTER last_used_at");
        }
        if (!in_array('is_mobile_or_pwa', $cols, true)) {
            $pdo->exec("ALTER TABLE messenger_push_subscriptions ADD COLUMN is_mobile_or_pwa TINYINT(1) NOT NULL DEFAULT 0 AFTER device_label");
            // Classify existing rows cleanly: mobile stays always-on; existing desktop tabs default to closed until a live tab pings
            $pdo->exec("UPDATE messenger_push_subscriptions SET is_mobile_or_pwa = 1 WHERE user_agent LIKE '%iPhone%' OR user_agent LIKE '%iPad%' OR user_agent LIKE '%Android%'");
        }
        if (!in_array('tab_open', $cols, true)) {
            $pdo->exec("ALTER TABLE messenger_push_subscriptions ADD COLUMN tab_open TINYINT(1) NOT NULL DEFAULT 0 AFTER is_mobile_or_pwa");
        }
        if (!in_array('viewing_messages', $cols, true)) {
            $pdo->exec("ALTER TABLE messenger_push_subscriptions ADD COLUMN viewing_messages TINYINT(1) NOT NULL DEFAULT 0 AFTER tab_open");
        }
        if (!in_array('allow_bg', $cols, true)) {
            $pdo->exec("ALTER TABLE messenger_push_subscriptions ADD COLUMN allow_bg TINYINT(1) NOT NULL DEFAULT 0 AFTER viewing_messages");
        }
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS messenger_revoked_sessions (
                session_id VARCHAR(128) PRIMARY KEY,
                revoked_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    } catch (Throwable $e) {
        error_log('push_ensure_schema: ' . $e->getMessage());
    }
}

function push_get_or_create_vapid(PDO $pdo) {
    push_ensure_schema($pdo);
    $rows = $pdo->query("SELECT k, v FROM messenger_push_config WHERE k IN ('vapid_public','vapid_private_pem','vapid_subject')")->fetchAll(PDO::FETCH_KEY_PAIR);

    if (!empty($rows['vapid_public']) && !empty($rows['vapid_private_pem'])) {
        return [
            'public' => (string)$rows['vapid_public'],
            'private_pem' => (string)$rows['vapid_private_pem'],
            'subject' => (string)($rows['vapid_subject'] ?: 'mailto:admin@ghazalify.com'),
        ];
    }

    if (!function_exists('openssl_pkey_new')) {
        return null;
    }

    $res = openssl_pkey_new([
        'curve_name' => 'prime256v1',
        'private_key_type' => OPENSSL_KEYTYPE_EC,
    ]);
    if (!$res) {
        return null;
    }
    $priv_pem = '';
    if (!openssl_pkey_export($res, $priv_pem)) {
        return null;
    }
    $det = openssl_pkey_get_details($res);
    if (empty($det['ec']['x']) || empty($det['ec']['y'])) {
        return null;
    }
    $x = str_pad($det['ec']['x'], 32, "\x00", STR_PAD_LEFT);
    $y = str_pad($det['ec']['y'], 32, "\x00", STR_PAD_LEFT);
    $pub_b64 = push_b64u_encode("\x04" . $x . $y);
    $subject = 'mailto:admin@ghazalify.com';

    $st = $pdo->prepare("INSERT INTO messenger_push_config (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)");
    $st->execute(['vapid_public', $pub_b64]);
    $st->execute(['vapid_private_pem', $priv_pem]);
    $st->execute(['vapid_subject', $subject]);

    return [
        'public' => $pub_b64,
        'private_pem' => $priv_pem,
        'subject' => $subject,
    ];
}

function push_der_to_raw_sig($der) {
    $pos = 0;
    if (strlen($der) < 8 || ord($der[0]) !== 0x30) return null;
    $pos++;
    $seqLen = ord($der[$pos++]);
    if ($seqLen & 0x80) {
        $pos += ($seqLen & 0x7f);
    }
    if (ord($der[$pos++]) !== 0x02) return null;
    $rLen = ord($der[$pos++]);
    $r = substr($der, $pos, $rLen);
    $pos += $rLen;
    if (ord($der[$pos++]) !== 0x02) return null;
    $sLen = ord($der[$pos++]);
    $s = substr($der, $pos, $sLen);

    $r = ltrim($r, "\x00");
    $s = ltrim($s, "\x00");
    $r = str_pad($r, 32, "\x00", STR_PAD_LEFT);
    $s = str_pad($s, 32, "\x00", STR_PAD_LEFT);
    return $r . $s;
}

function push_ec_public_to_pem($raw65) {
    // SubjectPublicKeyInfo ASN.1 header for P-256 uncompressed 65-byte point
    $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $raw65;
    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

function push_hkdf($salt, $ikm, $info, $len) {
    $prk = hash_hmac('sha256', $ikm, $salt, true);
    $t = '';
    $okm = '';
    $counter = 1;
    while (strlen($okm) < $len) {
        $t = hash_hmac('sha256', $t . $info . chr($counter), $prk, true);
        $okm .= $t;
        $counter++;
    }
    return substr($okm, 0, $len);
}

/**
 * Encrypts payload using RFC 8291 aes128gcm content encoding.
 */
function push_encrypt_payload($payload_json, $user_pub_b64, $user_auth_b64) {
    if (!function_exists('openssl_pkey_derive')) {
        return null;
    }
    $user_pub = push_b64u_decode($user_pub_b64);
    $user_auth = push_b64u_decode($user_auth_b64);
    if (strlen($user_pub) !== 65 || strlen($user_auth) !== 16) {
        return null;
    }

    $local_res = openssl_pkey_new([
        'curve_name' => 'prime256v1',
        'private_key_type' => OPENSSL_KEYTYPE_EC,
    ]);
    if (!$local_res) return null;
    $det = openssl_pkey_get_details($local_res);
    if (empty($det['ec']['x']) || empty($det['ec']['y'])) return null;
    $local_pub = "\x04"
        . str_pad($det['ec']['x'], 32, "\x00", STR_PAD_LEFT)
        . str_pad($det['ec']['y'], 32, "\x00", STR_PAD_LEFT);

    $peer_pub_pem = push_ec_public_to_pem($user_pub);
    $shared = @openssl_pkey_derive($peer_pub_pem, $local_res, 32);
    if ($shared === false || strlen($shared) !== 32) {
        return null;
    }

    $salt = random_bytes(16);
    $ikm = push_hkdf($user_auth, $shared, "WebPush: info\x00" . $user_pub . $local_pub, 32);
    $cek = push_hkdf($salt, $ikm, "Content-Encoding: aes128gcm\x00", 16);
    $nonce = push_hkdf($salt, $ikm, "Content-Encoding: nonce\x00", 12);

    $plaintext = $payload_json . "\x02"; // record delimiter
    $tag = '';
    $ciphertext = openssl_encrypt($plaintext, 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
    if ($ciphertext === false || strlen($tag) !== 16) {
        return null;
    }

    // Header: salt (16) || rs (4, uint32 BE = 4096) || idlen (1 = 65) || keyid (65)
    $header = $salt . pack('N', 4096) . chr(65) . $local_pub;
    return $header . $ciphertext . $tag;
}

function push_build_vapid_header($endpoint, array $vapid) {
    $parts = parse_url($endpoint);
    if (empty($parts['scheme']) || empty($parts['host'])) {
        return null;
    }
    $aud = $parts['scheme'] . '://' . $parts['host'] . (!empty($parts['port']) ? ':' . $parts['port'] : '');
    $header = push_b64u_encode(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
    $claims = push_b64u_encode(json_encode([
        'aud' => $aud,
        'exp' => time() + 12 * 3600,
        'sub' => $vapid['subject'],
    ]));
    $input = $header . '.' . $claims;
    $der = '';
    $pkey = openssl_pkey_get_private($vapid['private_pem']);
    if (!$pkey || !openssl_sign($input, $der, $pkey, OPENSSL_ALGO_SHA256)) {
        return null;
    }
    $raw_sig = push_der_to_raw_sig($der);
    if (!$raw_sig || strlen($raw_sig) !== 64) {
        return null;
    }
    $jwt = $input . '.' . push_b64u_encode($raw_sig);
    return 'vapid t=' . $jwt . ', k=' . $vapid['public'];
}

function push_is_in_quiet_hours($quiet_enabled, $start_hm, $end_hm) {
    if (!(int)$quiet_enabled) return false;
    try {
        $tz = new DateTimeZone('Asia/Tehran');
        $now = (new DateTime('now', $tz))->format('H:i');
    } catch (Throwable $e) {
        $now = date('H:i');
    }
    $s = preg_match('/^\d{2}:\d{2}$/', (string)$start_hm) ? (string)$start_hm : '22:00';
    $e = preg_match('/^\d{2}:\d{2}$/', (string)$end_hm) ? (string)$end_hm : '07:00';
    if ($s === $e) return false;
    if ($s < $e) {
        return ($now >= $s && $now < $e);
    }
    // Overnight (e.g. 22:00 -> 07:00)
    return ($now >= $s || $now < $e);
}

function push_send_single(array $sub, array $payload, array $vapid) {
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'code' => 0, 'error' => 'curl_missing'];
    }
    $auth_header = push_build_vapid_header($sub['endpoint'], $vapid);
    if (!$auth_header) {
        return ['ok' => false, 'code' => 0, 'error' => 'vapid_sign_failed'];
    }

    $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
    $body = push_encrypt_payload($json, $sub['p256dh'], $sub['auth']);
    $headers = [
        'Authorization: ' . $auth_header,
        'TTL: 86400',
        'Urgency: high',
    ];
    if ($body !== null) {
        $headers[] = 'Content-Encoding: aes128gcm';
        $headers[] = 'Content-Type: application/octet-stream';
        $headers[] = 'Content-Length: ' . strlen($body);
    } else {
        $body = '';
        $headers[] = 'Content-Length: 0';
    }

    $ch = curl_init($sub['endpoint']);
    $curl_opts = [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_CONNECTTIMEOUT => 5,
    ];
    if (defined('CURL_IPRESOLVE_V4')) {
        $curl_opts[CURLOPT_IPRESOLVE] = CURL_IPRESOLVE_V4;
    }
    if (defined('CURL_HTTP_VERSION_2TLS')) {
        $curl_opts[CURLOPT_HTTP_VERSION] = CURL_HTTP_VERSION_2TLS;
    }
    curl_setopt_array($ch, $curl_opts);
    $resp = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    return [
        'ok' => ($code >= 200 && $code < 300),
        'code' => $code,
        'gone' => ($code === 404 || $code === 410),
        'error' => $err ?: ($code >= 300 ? ('HTTP ' . $code . ' ' . substr((string)$resp, 0, 120)) : ''),
    ];
}

function push_is_mobile_ua($ua) {
    $ua = (string)$ua;
    return (bool)preg_match('/iPhone|iPad|iPod|Android|Mobile/i', $ua);
}

function push_device_label($ua) {
    $ua = (string)$ua;
    $os = 'دستگاه';
    if (stripos($ua, 'iPhone') !== false) $os = 'iPhone';
    elseif (stripos($ua, 'iPad') !== false) $os = 'iPad';
    elseif (stripos($ua, 'Android') !== false) $os = 'Android';
    elseif (stripos($ua, 'Windows') !== false) $os = 'Windows';
    elseif (stripos($ua, 'Mac OS') !== false || stripos($ua, 'Macintosh') !== false) $os = 'macOS';
    elseif (stripos($ua, 'Linux') !== false) $os = 'Linux';

    $br = 'Browser';
    if (stripos($ua, 'Edg/') !== false || stripos($ua, 'EdgiOS') !== false || stripos($ua, 'EdgA/') !== false) $br = 'Edge';
    elseif (stripos($ua, 'OPR/') !== false || stripos($ua, 'OPT/') !== false) $br = 'Opera';
    elseif (stripos($ua, 'Firefox/') !== false || stripos($ua, 'FxiOS') !== false) $br = 'Firefox';
    elseif (stripos($ua, 'CriOS') !== false || (stripos($ua, 'Chrome/') !== false && stripos($ua, 'Edg/') === false)) $br = 'Chrome';
    elseif (stripos($ua, 'Safari/') !== false) $br = 'Safari';
    return $br . ' · ' . $os;
}

function push_touch_device(PDO $pdo, $user_id, $device_key = '', $session_id = '', $tab_open = 1, $viewing_messages = 0) {
    $user_id = (int)$user_id;
    if ($user_id < 1) return;
    push_ensure_schema($pdo);
    $tab_open = $tab_open ? 1 : 0;
    $viewing = ($tab_open && $viewing_messages) ? 1 : 0;
    try {
        if ($device_key !== '') {
            $pdo->prepare("
                UPDATE messenger_push_subscriptions
                SET last_active_at = NOW(),
                    tab_open = ?,
                    viewing_messages = ?,
                    session_id = COALESCE(NULLIF(?, ''), session_id)
                WHERE user_id = ? AND device_key = ?
            ")->execute([$tab_open, $viewing, $session_id, $user_id, $device_key]);
        } elseif ($session_id !== '') {
            $pdo->prepare("
                UPDATE messenger_push_subscriptions
                SET last_active_at = NOW(),
                    tab_open = ?,
                    viewing_messages = ?
                WHERE user_id = ? AND session_id = ?
            ")->execute([$tab_open, $viewing, $user_id, $session_id]);
        }
    } catch (Throwable $e) {}
}

function push_mark_tab_closed(PDO $pdo, $user_id, $device_key = '', $session_id = '') {
    $user_id = (int)$user_id;
    if ($user_id < 1) return;
    push_ensure_schema($pdo);
    try {
        if ($device_key !== '') {
            $pdo->prepare("
                UPDATE messenger_push_subscriptions
                SET tab_open = 0, viewing_messages = 0
                WHERE user_id = ? AND device_key = ?
            ")->execute([$user_id, $device_key]);
        } elseif ($session_id !== '') {
            $pdo->prepare("
                UPDATE messenger_push_subscriptions
                SET tab_open = 0, viewing_messages = 0
                WHERE user_id = ? AND session_id = ?
            ")->execute([$user_id, $session_id]);
        }
    } catch (Throwable $e) {}
}

function push_is_session_revoked(PDO $pdo, $session_id) {
    $session_id = trim((string)$session_id);
    if ($session_id === '') return false;
    try {
        $st = $pdo->prepare("SELECT 1 FROM messenger_revoked_sessions WHERE session_id = ? LIMIT 1");
        $st->execute([$session_id]);
        return (bool)$st->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

function push_cleanup_stale(PDO $pdo) {
    static $ran = false;
    if ($ran) return;
    $ran = true;
    try {
        $pdo->exec("DELETE FROM messenger_push_subscriptions WHERE COALESCE(last_active_at, last_used_at, updated_at, created_at) < DATE_SUB(NOW(), INTERVAL 30 DAY)");
        $pdo->exec("DELETE FROM messenger_revoked_sessions WHERE revoked_at < DATE_SUB(NOW(), INTERVAL 7 DAY)");
    } catch (Throwable $e) {}
}

function push_get_user_prefs(PDO $pdo, $user_id) {
    push_ensure_schema($pdo);
    $st = $pdo->prepare("SELECT push_enabled, quiet_enabled, quiet_start, quiet_end FROM messenger_notification_prefs WHERE user_id = ? LIMIT 1");
    $st->execute([(int)$user_id]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return ['push_enabled' => 1, 'quiet_enabled' => 0, 'quiet_start' => '22:00', 'quiet_end' => '07:00'];
    }
    return [
        'push_enabled' => (int)$row['push_enabled'],
        'quiet_enabled' => (int)$row['quiet_enabled'],
        'quiet_start' => (string)$row['quiet_start'],
        'quiet_end' => (string)$row['quiet_end'],
    ];
}

/**
 * Send Web Push notifications to a list of user IDs.
 * Clean presence-aware routing (SQL-based idle seconds, zero timezone drift):
 * - Excludes revoked sessions.
 * - Mobile / standalone PWA devices (`is_mobile_or_pwa = 1`) receive Push even when app is closed.
 * - Desktop browser tabs (`is_mobile_or_pwa = 0`) ONLY receive Push while a panel tab is actually open
 *   (`tab_open = 1 AND idle_sec <= 150`) unless the user explicitly opted into `allow_bg = 1`.
 * - When !$bypass_quiet, if the user is actively focused on messages.php (`viewing_messages = 1 AND idle_sec <= 25`),
 *   OS Push is suppressed because in-app live poll + chime already delivers the message instantly.
 */
function push_notify_users(PDO $pdo, array $user_ids, array $payload, $bypass_quiet = false, $only_device_key = '') {
    $ids = array_values(array_unique(array_filter(array_map('intval', $user_ids), function ($v) { return $v > 0; })));
    if (!$ids) return ['sent' => 0, 'failed' => 0, 'total_subs' => 0];

    push_ensure_schema($pdo);
    $vapid = push_get_or_create_vapid($pdo);
    if (!$vapid) return ['sent' => 0, 'failed' => 0, 'total_subs' => 0];

    $ph = implode(',', array_fill(0, count($ids), '?'));

    // Load preferences
    $prefs_map = [];
    $st_p = $pdo->prepare("SELECT user_id, push_enabled, quiet_enabled, quiet_start, quiet_end FROM messenger_notification_prefs WHERE user_id IN ($ph)");
    $st_p->execute($ids);
    foreach ($st_p->fetchAll(PDO::FETCH_ASSOC) as $p) {
        $prefs_map[(int)$p['user_id']] = $p;
    }

    $allowed_ids = [];
    foreach ($ids as $uid) {
        $pr = $prefs_map[$uid] ?? null;
        if ($pr) {
            if (!(int)$pr['push_enabled']) continue;
            if (!$bypass_quiet && push_is_in_quiet_hours($pr['quiet_enabled'], $pr['quiet_start'], $pr['quiet_end'])) continue;
        }
        $allowed_ids[] = $uid;
    }
    if (!$allowed_ids) return ['sent' => 0, 'failed' => 0, 'total_subs' => 0];

    $aph = implode(',', array_fill(0, count($allowed_ids), '?'));
    push_cleanup_stale($pdo);

    $sql = "
        SELECT s.id, s.user_id, s.role, s.device_key, s.endpoint, s.p256dh, s.auth,
               s.is_mobile_or_pwa, s.tab_open, s.viewing_messages, s.allow_bg,
               TIMESTAMPDIFF(SECOND, COALESCE(s.last_active_at, s.updated_at, s.created_at), NOW()) AS idle_sec
        FROM messenger_push_subscriptions s
        LEFT JOIN messenger_revoked_sessions rs ON rs.session_id = s.session_id
        WHERE s.user_id IN ($aph)
          AND rs.session_id IS NULL
    ";
    $params = $allowed_ids;
    if ($only_device_key !== '') {
        $sql .= " AND s.device_key = ?";
        $params[] = $only_device_key;
    }
    $st_s = $pdo->prepare($sql);
    $st_s->execute($params);
    $raw_subs = $st_s->fetchAll(PDO::FETCH_ASSOC);
    if (!$raw_subs) return ['sent' => 0, 'failed' => 0, 'total_subs' => 0];

    $by_user = [];
    foreach ($raw_subs as $rs) {
        $by_user[(int)$rs['user_id']][] = $rs;
    }

    $subs = [];
    foreach ($by_user as $uid => $ulist) {
        // Per-device smart delivery:
        // - Mobile / Standalone PWA (`is_mobile_or_pwa = 1`): ALWAYS deliver background Web Push (even if a desktop tab is also open!)
        // - Desktop browser tab (`is_mobile_or_pwa = 0`):
        //     * Skip if THIS specific desktop tab is currently focused on messages.php (in-app live poll + chime handles it)
        //     * Deliver only while a panel tab is genuinely open (`tab_open = 1 AND idle_sec <= 150`) OR explicit opt-in `allow_bg = 1`
        foreach ($ulist as $rs) {
            if ($only_device_key !== '') {
                $subs[] = $rs;
                continue;
            }
            $idle = (int)($rs['idle_sec'] ?? 99999);
            $is_mobile = !empty($rs['is_mobile_or_pwa']);
            if ($is_mobile) {
                $subs[] = $rs;
                continue;
            }
            if (!$bypass_quiet && !empty($rs['tab_open']) && !empty($rs['viewing_messages']) && $idle <= 25) {
                continue;
            }
            $is_live_desktop = !empty($rs['tab_open']) && $idle <= 150;
            $has_opt_in_bg = !empty($rs['allow_bg']);
            if ($is_live_desktop || $has_opt_in_bg) {
                $subs[] = $rs;
            }
        }
    }
    if (!$subs) return ['sent' => 0, 'failed' => 0, 'total_subs' => 0];

    $sent = 0;
    $failed = 0;
    $errors = [];
    $del_st = $pdo->prepare("DELETE FROM messenger_push_subscriptions WHERE id = ?");
    $ok_st = $pdo->prepare("UPDATE messenger_push_subscriptions SET last_used_at = NOW(), fail_count = 0 WHERE id = ?");

    // Parallel batch delivery via curl_multi (up to 20 concurrent handles per batch)
    $use_multi = function_exists('curl_multi_init') && count($subs) > 1;
    if ($use_multi) {
        $chunks = array_chunk($subs, 20);
        foreach ($chunks as $chunk) {
            $mh = curl_multi_init();
            $handles = [];
            foreach ($chunk as $sub) {
                $role_path = in_array($sub['role'], ['supervisor', 'teacher', 'student'], true) ? $sub['role'] : 'student';
                $p = $payload;
                if (!empty($p['url_suffix'])) {
                    $p['url'] = '/dashboard/' . $role_path . '/' . ltrim($p['url_suffix'], '/');
                    unset($p['url_suffix']);
                }
                $auth_header = push_build_vapid_header($sub['endpoint'], $vapid);
                if (!$auth_header) {
                    $failed++;
                    $errors[] = 'vapid_sign_failed';
                    continue;
                }
                $json = json_encode($p, JSON_UNESCAPED_UNICODE);
                $body = push_encrypt_payload($json, $sub['p256dh'], $sub['auth']);
                $headers = [
                    'Authorization: ' . $auth_header,
                    'TTL: 86400',
                    'Urgency: high',
                ];
                if ($body !== null) {
                    $headers[] = 'Content-Encoding: aes128gcm';
                    $headers[] = 'Content-Type: application/octet-stream';
                    $headers[] = 'Content-Length: ' . strlen($body);
                } else {
                    $body = '';
                    $headers[] = 'Content-Length: 0';
                }
                $ch = curl_init($sub['endpoint']);
                $m_opts = [
                    CURLOPT_POST => true,
                    CURLOPT_POSTFIELDS => $body,
                    CURLOPT_HTTPHEADER => $headers,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_TIMEOUT => 10,
                    CURLOPT_CONNECTTIMEOUT => 5,
                ];
                if (defined('CURL_IPRESOLVE_V4')) {
                    $m_opts[CURLOPT_IPRESOLVE] = CURL_IPRESOLVE_V4;
                }
                if (defined('CURL_HTTP_VERSION_2TLS')) {
                    $m_opts[CURLOPT_HTTP_VERSION] = CURL_HTTP_VERSION_2TLS;
                }
                curl_setopt_array($ch, $m_opts);
                curl_multi_add_handle($mh, $ch);
                $handles[] = ['ch' => $ch, 'sub' => $sub];
            }

            $running = null;
            do {
                $mrc = curl_multi_exec($mh, $running);
                if ($running && $mrc === CURLM_OK) {
                    curl_multi_select($mh, 0.25);
                }
            } while ($running > 0 && $mrc === CURLM_OK);

            foreach ($handles as $h) {
                $ch = $h['ch'];
                $sub = $h['sub'];
                $resp = curl_multi_getcontent($ch);
                $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $err = curl_error($ch);
                curl_multi_remove_handle($mh, $ch);
                curl_close($ch);

                if ($code >= 200 && $code < 300) {
                    $sent++;
                    try { $ok_st->execute([(int)$sub['id']]); } catch (Throwable $e) {}
                } else {
                    $failed++;
                    $err_msg = $err ?: ($code >= 300 ? ('HTTP ' . $code . ' ' . substr((string)$resp, 0, 120)) : 'push_error');
                    $errors[] = $err_msg;
                    error_log('web-push multi fail uid=' . (int)$sub['user_id'] . ' ep=' . substr((string)$sub['endpoint'], 0, 48) . ' err=' . $err_msg);
                    if ($code === 404 || $code === 410) {
                        try { $del_st->execute([(int)$sub['id']]); } catch (Throwable $e) {}
                    }
                }
            }
            curl_multi_close($mh);
        }
    } else {
        foreach ($subs as $sub) {
            $role_path = in_array($sub['role'], ['supervisor', 'teacher', 'student'], true) ? $sub['role'] : 'student';
            $p = $payload;
            if (!empty($p['url_suffix'])) {
                $p['url'] = '/dashboard/' . $role_path . '/' . ltrim($p['url_suffix'], '/');
                unset($p['url_suffix']);
            }
            $res = push_send_single($sub, $p, $vapid);
            if ($res['ok']) {
                $sent++;
                try { $ok_st->execute([(int)$sub['id']]); } catch (Throwable $e) {}
            } else {
                $failed++;
                if (!empty($res['error'])) {
                    $errors[] = $res['error'];
                    error_log('web-push single fail uid=' . (int)$sub['user_id'] . ' ep=' . substr((string)$sub['endpoint'], 0, 48) . ' err=' . $res['error']);
                }
                if (!empty($res['gone'])) {
                    try { $del_st->execute([(int)$sub['id']]); } catch (Throwable $e) {}
                }
            }
        }
    }
    return ['sent' => $sent, 'failed' => $failed, 'total_subs' => count($subs), 'errors' => $errors];
}
