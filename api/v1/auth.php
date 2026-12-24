<?php
require_once __DIR__ . '/bootstrap.php';

$action = trim((string)($_GET['action'] ?? $_POST['action'] ?? ''));

try {
    if ($action === 'login') {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            api_error('روش درخواست نامعتبر است.', 405);
        }
        $in = api_input();
        $username = trim(ghazal_normalize_digits((string)($in['username'] ?? '')));
        $password = ghazal_normalize_digits((string)($in['password'] ?? ''));
        $device_name = mb_substr(trim((string)($in['device_name'] ?? 'Android')), 0, 120, 'UTF-8');
        $platform = in_array(($in['platform'] ?? ''), ['android', 'ios', 'web'], true)
            ? (string)$in['platform']
            : 'android';

        if ($username === '' || $password === '') {
            api_error('لطفاً نام کاربری و رمز عبور را وارد کنید.', 422);
        }

        $st = $pdo->prepare("
            SELECT id, username, password, role, full_name, phone, avatar
            FROM users
            WHERE username = ? AND is_deleted = 0
            LIMIT 1
        ");
        $st->execute([$username]);
        $user = $st->fetch(PDO::FETCH_ASSOC);

        if (!$user || !password_verify($password, (string)$user['password'])) {
            api_error('نام کاربری یا رمز عبور اشتباه است.', 401);
        }
        if ((string)$user['role'] !== 'student') {
            api_error('نسخه اول اپلیکیشن فعلاً مخصوص دانش‌آموزان است. اساتید و سوپروایزرها به‌زودی اضافه می‌شوند.', 403, ['code' => 'ROLE_NOT_SUPPORTED']);
        }

        api_ensure_token_table($pdo);
        $raw_token = bin2hex(random_bytes(32));
        $token_hash = hash('sha256', $raw_token);
        $expires = date('Y-m-d H:i:s', time() + 60 * 86400); // 60 days

        $pdo->prepare("
            INSERT INTO mobile_api_tokens (user_id, token_hash, device_name, platform, expires_at)
            VALUES (?, ?, ?, ?, ?)
        ")->execute([(int)$user['id'], $token_hash, $device_name, $platform, $expires]);

        api_json([
            'ok' => true,
            'token' => $raw_token,
            'expires_at' => $expires,
            'user' => [
                'id' => (int)$user['id'],
                'username' => (string)$user['username'],
                'full_name' => (string)($user['full_name'] ?? ''),
                'phone' => (string)($user['phone'] ?? ''),
                'avatar' => api_avatar_url($user['avatar'] ?? null),
                'role' => (string)$user['role'],
            ],
        ]);
    }

    if ($action === 'me') {
        $me = api_authenticate($pdo, ['student']);
        unset($me['token_id']);
        api_json(['ok' => true, 'user' => $me]);
    }

    if ($action === 'logout') {
        $me = api_authenticate($pdo, ['student']);
        $pdo->prepare("UPDATE mobile_api_tokens SET revoked_at = NOW() WHERE id = ?")
            ->execute([$me['token_id']]);
        api_json(['ok' => true]);
    }

    if ($action === 'push_token') {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            api_error('روش درخواست نامعتبر است.', 405);
        }
        $me = api_authenticate($pdo, ['student']);
        $in = api_input();
        $push_token = mb_substr(trim((string)($in['push_token'] ?? '')), 0, 255, 'UTF-8');
        $pdo->prepare("UPDATE mobile_api_tokens SET push_token = ? WHERE id = ?")
            ->execute([$push_token, $me['token_id']]);
        api_json(['ok' => true]);
    }

    api_error('عملیات درخواستی معتبر نیست.', 404);
} catch (Throwable $e) {
    error_log('mobile api auth: ' . $e->getMessage());
    api_error('خطای داخلی سرور. لطفاً دوباره تلاش کنید.', 500);
}
