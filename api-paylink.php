<?php
/**
 * Server-to-Server API for acccounting.ghazalify.com to create 20-minute Zibal Payment Links
 * and optionally send SMS via Faraz SMS.
 */

date_default_timezone_set('Asia/Tehran');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/zibal-links.php';
if (is_file(__DIR__ . '/includes/sms.php')) {
    require_once __DIR__ . '/includes/sms.php';
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'method_not_allowed']);
    exit;
}

$given_secret = (string)($_SERVER['HTTP_X_GHAZAL_PAYLINK'] ?? '');
if ($given_secret === '' || !hash_equals(zibal_links_secret(), $given_secret)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'forbidden']);
    exit;
}

$input = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = $_POST;
}

$action = trim((string)($input['action'] ?? 'create'));

if ($action === 'send_sms') {
    $token = preg_replace('/[^a-zA-Z0-9]/', '', (string)($input['token'] ?? ''));
    if ($token === '') {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'توکن لینک نامعتبر است.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    zibal_links_ensure_schema($pdo);
    $st = $pdo->prepare("SELECT * FROM zibal_payment_links WHERE token = ? LIMIT 1");
    $st->execute([$token]);
    $link = $st->fetch(PDO::FETCH_ASSOC);
    if (!$link) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'لینک پرداخت یافت نشد.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $phone = function_exists('sms_normalize_phone')
        ? sms_normalize_phone((string)($input['phone'] ?? $link['student_phone'] ?? ''))
        : trim((string)($input['phone'] ?? $link['student_phone'] ?? ''));
    if ($phone === '') {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'شماره موبایل معتبر برای این دانش‌آموز ثبت نشده است.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $cfg = zibal_config();
    $pattern_code = trim((string)($cfg['sms_pattern_code'] ?? ''));
    $sms_vars = [
        'name' => (string)$link['student_name'],
        'term' => (string)($link['term_label'] ?: 'شهریه'),
        'amount' => number_format((int)$link['amount_toman']),
        'code' => (string)$link['token'],
    ];
    $log_text = 'لینک پرداخت شهریه (' . ($link['term_label'] ?: 'شهریه') . ') — ' . number_format((int)$link['amount_toman']) . ' تومان | panel.ghazalify.com/pay.php?c=' . $link['token'];

    if ($pattern_code !== '' && function_exists('sendFarazSMS')) {
        $send_type = 'pattern';
        $sms_res = sendFarazSMS($phone, $pattern_code, $sms_vars);
        $ok = ((int)($sms_res['http_code'] ?? 0) >= 200 && (int)($sms_res['http_code'] ?? 0) < 300);
    } elseif (function_exists('sms_send_once')) {
        $send_type = 'simple';
        $text = $link['student_name'] . " عزیز\nلینک پرداخت آنلاین شهریه آموزشگاه زبان غزال (" . ($link['term_label'] ?: 'شهریه') . ") به مبلغ " . number_format((int)$link['amount_toman']) . " تومان:\npanel.ghazalify.com/pay.php?c=" . $link['token'] . "\nمهلت اعتبار لینک: ۲۰ دقیقه";
        $sms_res = sms_send_once($phone, $text);
        $ok = !empty($sms_res['ok']);
    } else {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'سرویس پیامک فعال نیست.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Record immediately in sms_manual_logs so Supervisor SMS Center displays it in real time
    try {
        if (function_exists('sms_ensure_schema')) {
            sms_ensure_schema($pdo);
        }
        $pdo->prepare("
            INSERT INTO sms_manual_logs (
                sender_id, send_type, pattern_code, recipient_phone, recipient_name,
                recipient_role, message_text, variables_json, status, response_info, created_at
            ) VALUES (0, ?, ?, ?, ?, 'student', ?, ?, ?, ?, ?)
        ")->execute([
            $send_type,
            $pattern_code !== '' ? $pattern_code : null,
            $phone,
            (string)$link['student_name'],
            $log_text,
            json_encode($sms_vars, JSON_UNESCAPED_UNICODE),
            $ok ? 'sent' : 'failed',
            mb_substr((string)($sms_res['response'] ?? ($sms_res['error'] ?? '')), 0, 500, 'UTF-8'),
            date('Y-m-d H:i:s'),
        ]);
    } catch (Throwable $e) {}

    if ($ok) {
        $pdo->prepare("UPDATE zibal_payment_links SET sms_sent = 1 WHERE id = ?")->execute([(int)$link['id']]);
        echo json_encode([
            'ok' => true,
            'phone' => $phone,
            'mode' => $pattern_code !== '' ? 'pattern' : 'simple',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    http_response_code(400);
    echo json_encode([
        'ok' => false,
        'error' => 'ارسال پیامک با خطا مواجه شد.',
        'detail' => $sms_res['response'] ?? ($sms_res['curl_error'] ?? ''),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$dept = trim((string)($input['department'] ?? 'english'));
$acc_student_id = (int)($input['student_id'] ?? 0);
$custom_amount = (int)($input['amount'] ?? 0);
$ttl = (int)($input['ttl_minutes'] ?? 20);
if ($ttl <= 0) $ttl = 20;
$created_by = trim((string)($input['created_by'] ?? 'accounting'));

$res = zibal_link_create($pdo, $dept, $acc_student_id, $custom_amount, $ttl, $created_by);
if (empty($res['ok'])) {
    http_response_code(400);
    echo json_encode($res, JSON_UNESCAPED_UNICODE);
    exit;
}

echo json_encode($res, JSON_UNESCAPED_UNICODE);
