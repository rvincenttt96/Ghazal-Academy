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

if ($action === 'bookstore_profit') {
    if (is_file(__DIR__ . '/includes/bookstore.php')) {
        require_once __DIR__ . '/includes/bookstore.php';
    }
    if (is_file(__DIR__ . '/includes/terms.php')) {
        require_once __DIR__ . '/includes/terms.php';
    }
    zibal_bookstore_ensure_schema($pdo);

    $term_id = trim((string)($input['term_id'] ?? ''));
    $all_terms = [];
    try {
        $all_terms = $pdo->query("SELECT id, title, starts_on, ends_on, accounting_term_id FROM terms WHERE starts_on IS NOT NULL ORDER BY starts_on ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $all_terms = [];
    }

    $matched = null;
    $next_term = null;
    $today = date('Y-m-d');
    if ($term_id !== '' && $term_id !== 'all') {
        foreach ($all_terms as $idx => $t) {
            if (trim((string)($t['accounting_term_id'] ?? '')) === $term_id) {
                $matched = $t;
                $next_term = $all_terms[$idx + 1] ?? null;
                break;
            }
        }
    }
    if (!$matched && !empty($all_terms)) {
        // Default to latest term whose starts_on <= today
        foreach ($all_terms as $idx => $t) {
            if ((string)$t['starts_on'] <= $today) {
                $matched = $t;
                $next_term = $all_terms[$idx + 1] ?? null;
            }
        }
        if (!$matched) {
            $matched = end($all_terms);
        }
    }

    $from_date = ($matched && !empty($matched['starts_on'])) ? substr((string)$matched['starts_on'], 0, 10) : date('Y-m-01');
    $to_date = ($next_term && !empty($next_term['starts_on']) && (string)$next_term['starts_on'] <= $today)
        ? substr((string)$next_term['starts_on'], 0, 10)
        : '';
    $from_ts = strtotime($from_date . ' 00:00:00') ?: 0;
    $to_ts = $to_date !== '' ? (strtotime($to_date . ' 00:00:00') ?: null) : null;

    // Load locked buy_total snapshots from verified Zibal bookstore orders
    $snapByTrack = [];
    try {
        $zrows = $pdo->query("SELECT books_tracking_code, sell_total, buy_total, postage_fee, books_json, created_at FROM zibal_bookstore_orders WHERE status = 'verified'")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($zrows as $zr) {
            $tc = trim((string)($zr['books_tracking_code'] ?? ''));
            if ($tc !== '') {
                $snapByTrack[$tc] = $zr;
            }
        }
    } catch (Throwable $e) {}

    // Fetch approved & ordered orders from books.ghazalify.com
    $shop_orders = [];
    if (function_exists('bookstore_api_url') && function_exists('bookstore_http')) {
        $u = bookstore_api_url('acc-orders.php');
        if ($u !== '') {
            $sep = str_contains($u, '?') ? '&' : '?';
            $hit = bookstore_http($u . $sep . 'status=approved,ordered', ['timeout' => 15]);
            if (!empty($hit['ok']) && is_array($hit['json']['orders'] ?? null)) {
                $shop_orders = $hit['json']['orders'];
            }
        }
    }

    $orders_count = 0;
    $books_count = 0;
    $sell_total = 0;
    $buy_total = 0;
    $postage_total = 0;
    $locked_count = 0;

    foreach ($shop_orders as $o) {
        if (!is_array($o)) continue;
        $raw_dt = (string)($o['created_at'] ?? ($o['approved_at'] ?? ($o['date'] ?? '')));
        $ots = $raw_dt !== '' ? strtotime($raw_dt) : false;
        if (!$ots) continue;
        if ($ots < $from_ts) continue;
        if ($to_ts !== null && $ots >= $to_ts) continue;

        $titles = [];
        if (is_array($o['books'] ?? null)) {
            foreach ($o['books'] as $b) {
                if (is_string($b) && trim($b) !== '') $titles[] = trim($b);
                elseif (is_array($b) && !empty($b['title'])) $titles[] = trim((string)$b['title']);
            }
        } elseif (is_array($o['items'] ?? null)) {
            foreach ($o['items'] as $b) {
                if (is_string($b) && trim($b) !== '') $titles[] = trim($b);
                elseif (is_array($b) && !empty($b['title'])) $titles[] = trim((string)$b['title']);
            }
        }

        $tc = trim((string)($o['tracking_code'] ?? ''));
        $snap = ($tc !== '' && isset($snapByTrack[$tc])) ? $snapByTrack[$tc] : null;

        $o_postage = (int)($o['postage_fee'] ?? ($snap['postage_fee'] ?? 0));
        $o_sell = (int)($o['sell_total'] ?? 0);
        if ($o_sell <= 0 && !empty($o['grand_total'])) {
            $o_sell = max(0, (int)$o['grand_total'] - $o_postage);
        }
        if ($o_sell <= 0 && $snap) {
            $o_sell = (int)$snap['sell_total'];
        }
        if ($o_sell <= 0 && $titles && function_exists('bookstore_selected_sell_total')) {
            $o_sell = (int)bookstore_selected_sell_total($titles);
        }

        $o_buy = 0;
        if ($snap && (int)$snap['buy_total'] > 0) {
            $o_buy = (int)$snap['buy_total'];
            $locked_count++;
        } elseif ($titles && function_exists('bookstore_selected_buy_total')) {
            $o_buy = (int)bookstore_selected_buy_total($titles);
        } elseif ($o_sell > 0) {
            $o_buy = (int)round($o_sell / 1.35);
        }

        $orders_count++;
        $books_count += max(1, count($titles));
        $sell_total += $o_sell;
        $buy_total += $o_buy;
        $postage_total += $o_postage;
    }

    $profit_total = $sell_total - $buy_total;
    $margin_pct = $sell_total > 0 ? round(($profit_total / $sell_total) * 100, 1) : 0.0;

    $fmt_jalali = static function (string $ymd): string {
        if ($ymd === '') return 'تا امروز';
        $ts = strtotime($ymd);
        if (!$ts) return $ymd;
        [$jy, $jm, $jd] = jalali_from_gregorian((int)date('Y', $ts), (int)date('m', $ts), (int)date('d', $ts));
        return sprintf('%04d/%02d/%02d', $jy, $jm, $jd);
    };

    echo json_encode([
        'ok' => true,
        'term_title' => (string)($matched['title'] ?? 'ترم جاری'),
        'date_from' => $from_date,
        'date_to' => $to_date,
        'date_from_jalali' => $fmt_jalali($from_date),
        'date_to_jalali' => $to_date !== '' ? $fmt_jalali($to_date) : 'تا امروز',
        'orders_count' => $orders_count,
        'books_count' => $books_count,
        'sell_total' => $sell_total,
        'buy_total' => $buy_total,
        'profit_total' => $profit_total,
        'margin_pct' => $margin_pct,
        'postage_total' => $postage_total,
        'locked_count' => $locked_count,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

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
    $ttl_label = zibal_link_ttl_label((int)($link['ttl_minutes'] ?? 180));
    $items_dec = !empty($link['items_json']) ? json_decode((string)$link['items_json'], true) : [];
    $breakdown_lines = [];
    $breakdown_inline = [];
    if (is_array($items_dec) && count($items_dec) > 1) {
        foreach ($items_dec as $it) {
            $tl = trim((string)($it['term_label'] ?? 'ترم'));
            $am = number_format((int)($it['amount_toman'] ?? 0));
            $breakdown_lines[] = $tl . ': ' . $am . ' تومان';
            $breakdown_inline[] = $tl . ': ' . $am;
        }
    }
    $details_var = !empty($breakdown_inline)
        ? implode(' + ', $breakdown_inline)
        : (string)($link['term_label'] ?: 'شهریه');

    // Pattern Oe0yh2ExaG expects exact 4 variables: name (<=30), term (<=25), amount (<=25), code (<=20).
    $term_var = (is_array($items_dec) && count($items_dec) > 1)
        ? ('تجمیعی ' . count($items_dec) . ' ترم')
        : (string)($link['term_label'] ?: 'شهریه');
    $sms_vars = [
        'name' => mb_substr((string)$link['student_name'], 0, 30, 'UTF-8'),
        'term' => mb_substr($term_var, 0, 25, 'UTF-8'),
        'amount' => mb_substr(number_format((int)$link['amount_toman']), 0, 25, 'UTF-8'),
        'code' => mb_substr((string)$link['token'], 0, 20, 'UTF-8'),
    ];
    $log_text = 'لینک پرداخت شهریه (' . $details_var . ') — ' . number_format((int)$link['amount_toman']) . ' تومان | مهلت: ' . $ttl_label . ' | panel.ghazalify.com/pay.php?c=' . $link['token'];

    if ($pattern_code !== '' && function_exists('sendFarazSMS')) {
        $send_type = 'pattern';
        $sms_res = sendFarazSMS($phone, $pattern_code, $sms_vars);
        $api_status = is_array($sms_res['response'] ?? null) ? (string)($sms_res['response']['status'] ?? '') : '';
        $ok = ((int)($sms_res['http_code'] ?? 0) >= 200 && (int)($sms_res['http_code'] ?? 0) < 300 && ($api_status === '' || $api_status === 'success'));
    } elseif (function_exists('sms_send_once')) {
        $send_type = 'simple';
        if (!empty($breakdown_lines)) {
            $text = $link['student_name'] . " عزیز\nلینک پرداخت تجمیعی شهریه آموزشگاه زبان غزال به مبلغ کل " . number_format((int)$link['amount_toman']) . " تومان:\n"
                . implode("\n", $breakdown_lines)
                . "\npanel.ghazalify.com/pay.php?c=" . $link['token']
                . "\nمهلت اعتبار لینک: " . $ttl_label;
        } else {
            $text = $link['student_name'] . " عزیز\nلینک پرداخت آنلاین شهریه آموزشگاه زبان غزال (" . ($link['term_label'] ?: 'شهریه') . ") به مبلغ " . number_format((int)$link['amount_toman']) . " تومان:\npanel.ghazalify.com/pay.php?c=" . $link['token'] . "\nمهلت اعتبار لینک: " . $ttl_label;
        }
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
            mb_substr(
                is_array($sms_res['response'] ?? null)
                    ? (string)json_encode($sms_res['response'], JSON_UNESCAPED_UNICODE)
                    : (string)($sms_res['response'] ?? ($sms_res['error'] ?? '')),
                0,
                500,
                'UTF-8'
            ),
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
$student_ids = is_array($input['student_ids'] ?? null) ? $input['student_ids'] : [];
$acc_student_id = (int)($input['student_id'] ?? 0);
$custom_amount = (int)($input['amount'] ?? 0);
$ttl = (int)($input['ttl_minutes'] ?? 180);
if ($ttl <= 0) $ttl = 180;
$created_by = trim((string)($input['created_by'] ?? 'accounting'));

if (!empty($student_ids)) {
    $res = zibal_link_create_consolidated($pdo, $dept, $student_ids, $ttl, $created_by);
} else {
    $res = zibal_link_create($pdo, $dept, $acc_student_id, $custom_amount, $ttl, $created_by);
}
if (empty($res['ok'])) {
    http_response_code(400);
    echo json_encode($res, JSON_UNESCAPED_UNICODE);
    exit;
}

echo json_encode($res, JSON_UNESCAPED_UNICODE);
