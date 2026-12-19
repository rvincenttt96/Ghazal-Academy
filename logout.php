<?php
session_start();

// Disconnect this browser session & device's Web Push subscriptions on logout so it stops receiving alerts
try {
    $cur_sid = session_id();
    $cur_dk = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($_COOKIE['gzm_device_key'] ?? ''));
    if (($cur_sid !== '' || $cur_dk !== '') && is_file(__DIR__ . '/includes/db.php')) {
        require_once __DIR__ . '/includes/db.php';
        if ($cur_sid !== '') {
            $pdo->prepare("DELETE FROM messenger_push_subscriptions WHERE session_id = ?")->execute([$cur_sid]);
        }
        if ($cur_dk !== '') {
            $pdo->prepare("DELETE FROM messenger_push_subscriptions WHERE device_key = ?")->execute([$cur_dk]);
        }
    }
} catch (Throwable $e) {
    // Non-blocking: always complete logout cleanly
}

// پاک کردن session
$_SESSION = array();

if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// پاک کردن کوکی‌های "مرا به خاطر بسپار"
setcookie('remember_username', '', time() - 3600, "/");
setcookie('remember_password', '', time() - 3600, "/");

// تخریب session
session_destroy();

// ریدایرکت به صفحه لاگین
header("Location: index.php?message=با موفقیت خارج شدید.");
exit;
?>