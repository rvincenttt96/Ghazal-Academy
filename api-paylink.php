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
    require_once __DIR__ . '/includes/bookstore-internal.php';
    if (is_file(__DIR__ . '/includes/terms.php')) {
        require_once __DIR__ . '/includes/terms.php';
    }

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

    $from_date = ($term_id === 'all') ? '' : (($matched && !empty($matched['starts_on'])) ? substr((string)$matched['starts_on'], 0, 10) : date('Y-m-01'));
    $to_date = ($term_id === 'all') ? '' : (($next_term && !empty($next_term['starts_on']) && (string)$next_term['starts_on'] <= $today)
        ? substr((string)$next_term['starts_on'], 0, 10)
        : '');

    $sum = bs_profit_summary($pdo, $from_date, $to_date);
    $sell_total = (int)$sum['sales_total'];
    $buy_total = (int)$sum['buy_total'];
    $profit_total = (int)$sum['net_profit'];
    $margin_pct = $sell_total > 0 ? round(($profit_total / $sell_total) * 100, 1) : 0.0;

    $fmt_jalali = static function (string $ymd): string {
        if ($ymd === '') return 'همه تاریخ‌ها';
        $ts = strtotime($ymd);
        if (!$ts) return $ymd;
        [$jy, $jm, $jd] = jalali_from_gregorian((int)date('Y', $ts), (int)date('m', $ts), (int)date('d', $ts));
        return sprintf('%04d/%02d/%02d', $jy, $jm, $jd);
    };

    echo json_encode([
        'ok' => true,
        'term_title' => $term_id === 'all' ? 'کل دوره‌ها' : (string)($matched['title'] ?? 'ترم جاری'),
        'date_from' => $from_date,
        'date_to' => $to_date,
        'date_from_jalali' => $fmt_jalali($from_date),
        'date_to_jalali' => $to_date !== '' ? $fmt_jalali($to_date) : 'تا امروز',
        'orders_count' => (int)$sum['order_count'],
        'books_count' => (int)$sum['books_count'],
        'sell_total' => $sell_total,
        'buy_total' => $buy_total,
        'profit_total' => $profit_total,
        'margin_pct' => $margin_pct,
        'postage_total' => (int)$sum['postage_total'],
        'locked_count' => (int)$sum['order_count'],
        'pending_pickup' => (int)$sum['pending_pickup'],
        'warehouse_copies' => (int)$sum['warehouse_copies'],
        'warehouse_buy_value' => (int)$sum['warehouse_buy_value'],
        'warehouse_sell_value' => (int)$sum['warehouse_sell_value'],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'bookstore_admin') {
    require_once __DIR__ . '/includes/bookstore-internal.php';
    bs_ensure_schema($pdo);

    $sub = trim((string)($input['sub'] ?? 'dashboard'));
    $actor = trim((string)($input['actor'] ?? 'حسابداری'));

    if ($sub === 'dashboard') {
        $books = $pdo->query('SELECT id, title, category, buy_price, sell_price, stock, is_active, updated_at FROM bs_books ORDER BY stock DESC, title ASC')->fetchAll(PDO::FETCH_ASSOC);
        $rawOrders = $pdo->query('SELECT * FROM bs_orders ORDER BY id DESC LIMIT 200')->fetchAll(PDO::FETCH_ASSOC);
        $orders = [];
        foreach ($rawOrders as $r) {
            $items = json_decode((string)$r['items_json'], true);
            if (!is_array($items)) $items = [];
            $refunds = json_decode((string)($r['zibal_refund_json'] ?? ''), true);
            if (!is_array($refunds)) $refunds = [];
            $r['id'] = (int)$r['id'];
            $r['sell_total'] = (int)$r['sell_total'];
            $r['buy_total'] = (int)$r['buy_total'];
            $r['postage_fee'] = (int)$r['postage_fee'];
            $r['grand_total'] = (int)$r['grand_total'];
            $r['refund_total'] = (int)($r['refund_total'] ?? 0);
            $r['zibal_track_id'] = !empty($r['zibal_track_id']) ? (int)$r['zibal_track_id'] : null;
            $r['return_reason'] = (string)($r['return_reason'] ?? '');
            $r['zibal_refunds'] = $refunds;
            $r['items'] = $items;
            $r['status_label'] = bs_order_status_label((string)$r['status']);
            unset($r['items_json'], $r['zibal_refund_json']);
            $orders[] = $r;
        }
        $zibalRefundEnabled = false;
        try {
            if (!function_exists('zibal_config') && is_file(__DIR__ . '/includes/zibal.php')) {
                require_once __DIR__ . '/includes/zibal.php';
            }
            if (function_exists('zibal_config')) {
                $zc = zibal_config();
                $zibalRefundEnabled = !empty($zc['api_key']);
            }
        } catch (Throwable $e) {}
        $restock = bs_restock_summary($pdo);
        $summary = bs_profit_summary($pdo);
        $packages = bs_get_packages($pdo);
        echo json_encode([
            'ok' => true,
            'books' => $books,
            'orders' => $orders,
            'packages' => $packages,
            'restock' => $restock,
            'summary' => $summary,
            'zibal_refund_enabled' => $zibalRefundEnabled,
            'mm_channel_id' => bs_get_setting($pdo, 'mm_bookstore_channel_id', ''),
            'last_digest_date' => bs_get_setting($pdo, 'last_digest_date', ''),
            'last_supplier_order_at' => bs_get_setting($pdo, 'last_supplier_order_at', ''),
            'last_price_sync_at' => bs_get_setting($pdo, 'last_price_sync_at', ''),
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($sub === 'save_package') {
        $code = trim((string)($input['package_code'] ?? ''));
        $titles = is_array($input['books'] ?? null) ? $input['books'] : [];
        $res = bs_save_package($pdo, $code, $titles);
        if (empty($res['ok'])) http_response_code(400);
        echo json_encode($res, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($sub === 'delete_package') {
        $code = trim((string)($input['package_code'] ?? ''));
        $res = bs_delete_package($pdo, $code);
        if (empty($res['ok'])) http_response_code(400);
        echo json_encode($res, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($sub === 'sync_prices') {
        $res = bs_sync_legacy_and_inja($pdo, true);
        echo json_encode($res, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($sub === 'next_term_forecast') {
        echo json_encode(['ok' => true, 'forecast' => bs_next_term_forecast($pdo)], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($sub === 'create_book_paylink') {
        require_once __DIR__ . '/includes/zibal.php';
        require_once __DIR__ . '/includes/sms.php';
        bs_book_paylink_ensure_schema($pdo);

        $stu_name = trim((string)($input['student_name'] ?? ''));
        $stu_code = trim((string)($input['student_code'] ?? ''));
        $stu_phone = zibal_link_resolve_phone($pdo, (string)($input['student_phone'] ?? ''), $stu_code);
        $pkg_code = trim((string)($input['package_code'] ?? ''));
        $books_in = is_array($input['books'] ?? null) ? $input['books'] : [];
        $ttl = max(60, min(10080, (int)($input['ttl_minutes'] ?? 2880)));
        $send_sms = !empty($input['send_sms']);

        $clean_books = [];
        $sell_total = 0;
        $st_b = $pdo->prepare('SELECT title, sell_price FROM bs_books WHERE title = ? LIMIT 1');
        foreach ($books_in as $bt) {
            $t = trim((string)$bt);
            if ($t === '') continue;
            $st_b->execute([$t]);
            $br = $st_b->fetch(PDO::FETCH_ASSOC);
            $price = $br ? (int)$br['sell_price'] : (function_exists('bookstore_sell_price') ? (int)(bookstore_sell_price($t, 0) ?? 0) : 0);
            $clean_books[] = ['title' => $t, 'price' => $price];
            $sell_total += $price;
        }
        if (!$clean_books || $sell_total <= 0) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'حداقل یک کتاب با قیمت معتبر انتخاب کنید.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($stu_name === '') {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'نام زبان‌آموز را وارد کنید.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $fee_toman = zibal_calc_gateway_fee_tomans($sell_total);
        $total_toman = $sell_total + $fee_toman;
        $amount_rial = $total_toman * 10;
        $token = substr(str_replace(['+', '/', '='], '', base64_encode(random_bytes(10))), 0, 10);
        $expires_at = date('Y-m-d H:i:s', time() + ($ttl * 60));

        $pdo->prepare("
            INSERT INTO zibal_book_paylinks
                (token, student_code, student_name, student_phone, package_code, books_json, sell_total, fee_toman, amount_rial, status, ttl_minutes, expires_at, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, ?, ?)
        ")->execute([
            $token,
            $stu_code,
            $stu_name,
            $stu_phone,
            $pkg_code,
            json_encode($clean_books, JSON_UNESCAPED_UNICODE),
            $sell_total,
            $fee_toman,
            $amount_rial,
            $ttl,
            $expires_at,
            $actor,
        ]);

        $url = 'https://panel.ghazalify.com/book-pay.php?t=' . $token;
        $sms_ok = false;
        $sms_mode = '';
        if ($send_sms && $stu_phone !== '') {
            $pkg_lbl = $pkg_code !== '' ? $pkg_code : 'کتاب درسی';
            $book_pat = 'uJw2OsN1Hr';
            $vars = [
                'name' => mb_substr($stu_name, 0, 30, 'UTF-8'),
                'package' => mb_substr($pkg_lbl, 0, 25, 'UTF-8'),
                'amount' => mb_substr(number_format($sell_total), 0, 25, 'UTF-8'),
                'code' => mb_substr($token, 0, 20, 'UTF-8'),
            ];
            $fallback_msg = "{$stu_name} گرامی\n"
                . "لینک پرداخت آنلاین کتاب ({$pkg_lbl}) به مبلغ " . number_format($sell_total) . " تومان برای شما ایجاد شد:\n"
                . "panel.ghazalify.com/book-pay.php?t={$token}\n"
                . "پس از پرداخت، کد ۵ رقمی تحویل کتاب برایتان پیامک می‌شود.\n"
                . "آموزشگاه زبان‌های خارجه غزال";

            $sr = null;
            if (function_exists('sendFarazSMS')) {
                $sr = sendFarazSMS($stu_phone, $book_pat, $vars);
                $api_st = is_array($sr['response'] ?? null) ? (string)($sr['response']['status'] ?? '') : '';
                if ((int)($sr['http_code'] ?? 0) >= 200 && (int)($sr['http_code'] ?? 0) < 300 && ($api_st === '' || $api_st === 'success')) {
                    $sms_ok = true;
                    $sms_mode = 'pattern';
                }
            }
            if (!$sms_ok && function_exists('sms_send_once')) {
                $sr = sms_send_once($stu_phone, $fallback_msg);
                $sms_ok = !empty($sr['ok']);
                $sms_mode = 'simple';
            }
            try {
                if (function_exists('sms_ensure_schema')) {
                    sms_ensure_schema($pdo);
                }
                $respStr = is_array($sr['response'] ?? null)
                    ? (string)json_encode($sr['response'], JSON_UNESCAPED_UNICODE)
                    : (string)($sr['response'] ?? ($sr['curl_error'] ?? ''));
                $pdo->prepare("
                    INSERT INTO sms_manual_logs (
                        sender_id, send_type, pattern_code, recipient_phone, recipient_name,
                        recipient_role, message_text, variables_json, status, response_info, created_at
                    ) VALUES (0, ?, ?, ?, ?, 'student', ?, ?, ?, ?, ?)
                ")->execute([
                    $sms_mode ?: 'simple',
                    $sms_mode === 'pattern' ? $book_pat : null,
                    $stu_phone,
                    $stu_name,
                    $fallback_msg,
                    json_encode($vars, JSON_UNESCAPED_UNICODE),
                    $sms_ok ? 'sent' : 'failed',
                    mb_substr($respStr, 0, 450, 'UTF-8'),
                    date('Y-m-d H:i:s'),
                ]);
            } catch (Throwable $e) {}
        }

        echo json_encode([
            'ok' => true,
            'token' => $token,
            'url' => $url,
            'sell_total' => $sell_total,
            'fee_toman' => $fee_toman,
            'total_toman' => $total_toman,
            'sms_sent' => $sms_ok,
            'sms_mode' => $sms_mode,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($sub === 'send_book_sms') {
        $recipients = is_array($input['recipients'] ?? null) ? $input['recipients'] : [];
        if (!$recipients) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'حداقل یک دانش‌آموز را انتخاب کنید.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if (!function_exists('sms_send_once') && is_file(__DIR__ . '/includes/sms.php')) {
            require_once __DIR__ . '/includes/sms.php';
        }
        if (!function_exists('sms_send_once')) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => 'سرویس پیامک فعال نیست.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if (function_exists('sms_ensure_schema')) {
            try { sms_ensure_schema($pdo); } catch (Throwable $e) {}
        }
        $smsLog = json_decode(bs_get_setting($pdo, 'book_sms_log', '{}'), true);
        if (!is_array($smsLog)) $smsLog = [];

        $patternCode = trim((string)bs_get_setting($pdo, 'book_sms_pattern_code', 'iToBiE58Zc'));
        if ($patternCode === '') $patternCode = 'iToBiE58Zc';

        $sent = 0;
        $failed = 0;
        $results = [];
        foreach (array_slice($recipients, 0, 120) as $rec) {
            $uid = (int)($rec['user_id'] ?? 0);
            $name = trim((string)($rec['full_name'] ?? 'دانش‌آموز'));
            $pkg = trim((string)($rec['next_package'] ?? ''));
            $rawPhone = trim((string)($rec['phone'] ?? ''));
            $phone = function_exists('sms_normalize_phone') ? sms_normalize_phone($rawPhone) : preg_replace('/\D+/', '', $rawPhone);
            if ($phone === '' || strlen($phone) < 10) {
                $failed++;
                $results[] = ['user_id' => $uid, 'ok' => false, 'error' => 'شماره موبایل نامعتبر'];
                continue;
            }
            $vars = [
                'name' => mb_substr($name, 0, 30, 'UTF-8'),
                'level' => mb_substr($pkg, 0, 25, 'UTF-8'),
            ];
            $text = "زبان‌آموز گرامی {$vars['name']}\nکتاب‌های ترم جدید شما (سطح {$vars['level']}) آماده سفارش آنلاین است.\nجهت دریافت کتاب در روز اول کلاس، از طریق پنل آموزشی بخش Book Store اقدام فرمایید:\npanel.ghazalify.com\nآموزشگاه زبان‌های خارجه غزال";

            $sendType = 'pattern';
            $usedPattern = $patternCode;
            if (function_exists('sendFarazSMS')) {
                $r = sendFarazSMS($phone, $patternCode, $vars);
                $apiStatus = is_array($r['response'] ?? null) ? (string)($r['response']['status'] ?? '') : '';
                $ok = ((int)($r['http_code'] ?? 0) >= 200 && (int)($r['http_code'] ?? 0) < 300 && ($apiStatus === '' || $apiStatus === 'success'));
            } else {
                $ok = false;
                $r = ['response' => 'sendFarazSMS unavailable'];
            }
            if (!$ok && function_exists('sms_send_once')) {
                // Fallback to simple SMS only if pattern is still pending approval
                $sendType = 'simple';
                $usedPattern = null;
                $r = sms_send_once($phone, $text);
                $ok = !empty($r['ok']);
            }
            if ($ok) {
                $sent++;
                if ($uid > 0 && $pkg !== '') {
                    $smsLog[$uid . '|' . $pkg] = date('Y-m-d H:i');
                }
            } else {
                $failed++;
            }
            try {
                $respStr = is_array($r['response'] ?? null)
                    ? (string)json_encode($r['response'], JSON_UNESCAPED_UNICODE)
                    : (string)($r['response'] ?? ($r['error'] ?? ($r['curl_error'] ?? '')));
                $pdo->prepare("INSERT INTO sms_manual_logs (sender_id, send_type, pattern_code, recipient_phone, recipient_name, recipient_role, message_text, variables_json, status, response_info, created_at) VALUES (0, ?, ?, ?, ?, 'student', ?, ?, ?, ?, ?)")
                    ->execute([$sendType, $usedPattern, $phone, $name, $text, json_encode($vars, JSON_UNESCAPED_UNICODE), $ok ? 'sent' : 'failed', mb_substr($respStr, 0, 450, 'UTF-8'), date('Y-m-d H:i:s')]);
            } catch (Throwable $e) {}
            $results[] = ['user_id' => $uid, 'ok' => $ok, 'mode' => $sendType];
        }
        bs_set_setting($pdo, 'book_sms_log', json_encode($smsLog, JSON_UNESCAPED_UNICODE));
        echo json_encode(['ok' => true, 'sent' => $sent, 'failed' => $failed, 'results' => $results], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($sub === 'verify_code') {
        $res = bs_verify_and_deliver($pdo, (string)($input['pickup_code'] ?? ''), $actor, 0);
        if (empty($res['ok'])) http_response_code(400);
        echo json_encode($res, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($sub === 'deliver_manual') {
        $res = bs_verify_and_deliver($pdo, '', $actor, (int)($input['order_id'] ?? 0));
        if (empty($res['ok'])) http_response_code(400);
        echo json_encode($res, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($sub === 'return_order') {
        $res = bs_return_order($pdo, (int)($input['order_id'] ?? 0), $actor, [
            'item_indices' => is_array($input['item_indices'] ?? null) ? $input['item_indices'] : [],
            'reason' => trim((string)($input['reason'] ?? '')),
            'zibal_refund' => !empty($input['zibal_refund']),
            'refund_amount_toman' => isset($input['refund_amount_toman']) ? (int)$input['refund_amount_toman'] : 0,
            'refund_card_number' => trim((string)($input['refund_card_number'] ?? '')),
        ]);
        if (empty($res['ok'])) http_response_code(400);
        echo json_encode($res, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($sub === 'walkin_order') {
        $res = bs_create_order($pdo, [
            'source' => 'walkin',
            'student_name' => trim((string)($input['student_name'] ?? 'فروش حضوری')),
            'student_code' => trim((string)($input['student_code'] ?? '')),
            'student_phone' => trim((string)($input['student_phone'] ?? '')),
            'package_code' => trim((string)($input['package_code'] ?? 'فروش حضوری')),
            'books' => is_array($input['books'] ?? null) ? $input['books'] : [],
            'delivery_type' => 'pickup',
            'delivered_now' => !empty($input['delivered_now']),
            'note' => trim((string)($input['note'] ?? '')),
            'actor' => $actor,
        ]);
        if (empty($res['ok'])) http_response_code(400);
        echo json_encode($res, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($sub === 'adjust_stock') {
        $bookId = (int)($input['book_id'] ?? 0);
        $delta = isset($input['delta']) ? (int)$input['delta'] : null;
        $exact = isset($input['stock']) ? (int)$input['stock'] : null;
        $reason = trim((string)($input['reason'] ?? 'ویرایش دستی انبار'));
        if ($bookId <= 0) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'شناسه کتاب نامعتبر است.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $st = $pdo->prepare('SELECT id, title, stock FROM bs_books WHERE id = ? LIMIT 1');
        $st->execute([$bookId]);
        $book = $st->fetch(PDO::FETCH_ASSOC);
        if (!$book) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'کتاب یافت نشد.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $oldStock = (int)$book['stock'];
        $newStock = ($exact !== null) ? max(0, $exact) : max(0, $oldStock + (int)$delta);
        $realDelta = $newStock - $oldStock;
        $pdo->prepare('UPDATE bs_books SET stock = ? WHERE id = ?')->execute([$newStock, $bookId]);
        if ($realDelta !== 0) {
            $pdo->prepare('INSERT INTO bs_stock_logs (book_id, book_title, delta, stock_after, reason, actor) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([$bookId, (string)$book['title'], $realDelta, $newStock, $reason, $actor]);
        }
        echo json_encode(['ok' => true, 'book_id' => $bookId, 'stock' => $newStock], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($sub === 'save_book') {
        $bookId = (int)($input['id'] ?? 0);
        $title = trim((string)($input['title'] ?? ''));
        $buy = max(0, (int)($input['buy_price'] ?? 0));
        $sell = max(0, (int)($input['sell_price'] ?? 0));
        $stock = max(0, (int)($input['stock'] ?? 0));
        $category = trim((string)($input['category'] ?? 'course'));
        $isActive = isset($input['is_active']) ? ((int)$input['is_active'] ? 1 : 0) : 1;
        if ($title === '') {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'عنوان کتاب الزامی است.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($bookId > 0) {
            $pdo->prepare('UPDATE bs_books SET title = ?, category = ?, buy_price = ?, sell_price = ?, stock = ?, is_active = ? WHERE id = ?')
                ->execute([$title, $category, $buy, $sell, $stock, $isActive, $bookId]);
        } else {
            $pdo->prepare('INSERT INTO bs_books (title, category, buy_price, sell_price, stock, is_active) VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE buy_price = VALUES(buy_price), sell_price = VALUES(sell_price), stock = VALUES(stock), is_active = VALUES(is_active)')
                ->execute([$title, $category, $buy, $sell, $stock, $isActive]);
            $bookId = (int)$pdo->lastInsertId();
        }
        echo json_encode(['ok' => true, 'id' => $bookId], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($sub === 'mark_ordered') {
        echo json_encode(bs_mark_supplier_ordered($pdo, $actor), JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($sub === 'mark_arrived') {
        echo json_encode(bs_mark_supplier_arrived($pdo, $actor), JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($sub === 'send_digest_now') {
        echo json_encode(bs_send_daily_digest($pdo, true), JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($sub === 'setup_mattermost') {
        $cid = bs_ensure_mattermost_channel($pdo);
        echo json_encode(['ok' => $cid !== '', 'channel_id' => $cid], JSON_UNESCAPED_UNICODE);
        exit;
    }

    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'unknown_sub_action'], JSON_UNESCAPED_UNICODE);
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
    if (($link['status'] ?? '') === 'paid' || (int)($link['applied_to_acc'] ?? 0) === 1) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'این لینک پرداخت قبلاً تسویه شده است.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (($link['status'] ?? '') !== 'active' || (!empty($link['expires_at']) && strtotime((string)$link['expires_at']) <= time())) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'مهلت اعتبار این لینک پرداخت به پایان رسیده است. لطفاً لینک جدید بسازید.'], JSON_UNESCAPED_UNICODE);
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

    $build_simple_text = static function () use ($breakdown_lines, $link, $ttl_label): string {
        if (!empty($breakdown_lines)) {
            return $link['student_name'] . " عزیز\nلینک پرداخت تجمیعی شهریه آموزشگاه زبان غزال به مبلغ کل " . number_format((int)$link['amount_toman']) . " تومان:\n"
                . implode("\n", $breakdown_lines)
                . "\npanel.ghazalify.com/pay.php?c=" . $link['token']
                . "\nمهلت اعتبار لینک: " . $ttl_label;
        }
        return $link['student_name'] . " عزیز\nلینک پرداخت آنلاین شهریه آموزشگاه زبان غزال (" . ($link['term_label'] ?: 'شهریه') . ") به مبلغ " . number_format((int)$link['amount_toman']) . " تومان:\npanel.ghazalify.com/pay.php?c=" . $link['token'] . "\nمهلت اعتبار لینک: " . $ttl_label;
    };

    $ok = false;
    $send_type = 'simple';
    $used_pattern = null;
    $sms_res = [];
    if ($pattern_code !== '' && function_exists('sendFarazSMS')) {
        $send_type = 'pattern';
        $used_pattern = $pattern_code;
        $sms_res = sendFarazSMS($phone, $pattern_code, $sms_vars);
        $api_status = is_array($sms_res['response'] ?? null) ? (string)($sms_res['response']['status'] ?? '') : '';
        $ok = ((int)($sms_res['http_code'] ?? 0) >= 200 && (int)($sms_res['http_code'] ?? 0) < 300 && ($api_status === '' || $api_status === 'success'));
    }
    if (!$ok && function_exists('sms_send_once')) {
        $send_type = 'simple';
        $used_pattern = null;
        $sms_res = sms_send_once($phone, $build_simple_text());
        $ok = !empty($sms_res['ok']);
    } elseif (!$ok && !function_exists('sendFarazSMS') && !function_exists('sms_send_once')) {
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
            $used_pattern,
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
            'mode' => $send_type,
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
