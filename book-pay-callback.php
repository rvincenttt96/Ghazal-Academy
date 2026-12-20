<?php
/**
 * Callback for Manual Book Payment Link (book-pay.php)
 * Strictly verifies via Zibal /v1/verify BEFORE creating bs_orders record or sending pickup code SMS.
 */
date_default_timezone_set('Asia/Tehran');
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/bookstore.php';
require_once __DIR__ . '/includes/bookstore-internal.php';
require_once __DIR__ . '/includes/zibal.php';

bs_ensure_schema($pdo);
bs_book_paylink_ensure_schema($pdo);

$token = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($_GET['t'] ?? ''));
$track_id = (int)preg_replace('/\D/', '', (string)($_GET['trackId'] ?? ''));
$success = (string)($_GET['success'] ?? '0');
$cb_status = isset($_GET['status']) ? (int)$_GET['status'] : -2;

$ok = false;
$title = 'پرداخت انجام نشد';
$msg = 'اطلاعات بازگشتی از درگاه نامعتبر است.';
$pickup_code = '';
$tracking_code = '';
$ref_number = '';

if ($token !== '' && $track_id > 0) {
    try {
        $pdo->beginTransaction();
        $st = $pdo->prepare("SELECT * FROM zibal_book_paylinks WHERE token = ? LIMIT 1 FOR UPDATE");
        $st->execute([$token]);
        $link = $st->fetch(PDO::FETCH_ASSOC);

        if (!$link) {
            $pdo->rollBack();
            $msg = 'لینک پرداخت یافت نشد.';
        } elseif (!zibal_callback_track_matches($link['track_id'] ?? 0, $track_id)) {
            $pdo->commit();
            $msg = 'شناسه پیگیری بازگشتی با تراکنش این لینک مطابقت ندارد.';
        } elseif ($link['status'] === 'paid') {
            $pdo->commit();
            $ok = true;
            $title = 'پرداخت کتاب قبلاً تأیید شده است';
            $msg = 'سفارش کتاب شما ثبت شده است. کد ۵ رقمی زیر را به پذیرش آموزشگاه ارائه دهید.';
            $pickup_code = (string)($link['pickup_code'] ?? '');
            $tracking_code = (string)($link['books_tracking_code'] ?? '');
            $ref_number = (string)($link['ref_number'] ?? '');
            if ($pickup_code !== '' && !empty($link['student_phone'])) {
                try {
                    bs_send_pickup_code_sms(
                        (string)$link['student_phone'],
                        (string)$link['student_name'],
                        (string)($link['package_code'] ?: 'کتاب درسی'),
                        $pickup_code,
                        (int)($link['sell_total'] ?? 0),
                        (string)$track_id,
                        $pdo
                    );
                } catch (Throwable $se) {}
            }
        } elseif ($success !== '1') {
            $pdo->commit();
            $msg = zibal_status_message($cb_status) . ' (سفارشی ثبت نشد و مبلغی کسر نشده است.)';
        } else {
            $ver = zibal_verify($track_id);
            $vr = (int)($ver['result'] ?? 0);
            $vs = (int)($ver['status'] ?? 0);
            $va = (int)($ver['amount'] ?? 0);

            if (!empty($ver['ok']) && ($vr === 100 || $vr === 201) && $vs === 1 && zibal_amount_matches($va, (int)$link['amount_rial'])) {
                $ref_number = (string)($ver['refNumber'] ?? '');
                $card_number = (string)($ver['cardNumber'] ?? '');
                $books = json_decode((string)$link['books_json'], true) ?: [];
                $book_titles = array_values(array_filter(array_map(static function ($b) {
                    return is_array($b) ? trim((string)($b['title'] ?? '')) : trim((string)$b);
                }, $books)));

                $sub = bs_create_order($pdo, [
                    'source' => 'online',
                    'delivery_type' => 'pickup',
                    'student_code' => (string)$link['student_code'],
                    'student_name' => (string)$link['student_name'],
                    'student_phone' => (string)$link['student_phone'],
                    'package_code' => (string)$link['package_code'],
                    'books' => $book_titles,
                    'sell_total' => (int)$link['sell_total'],
                    'zibal_track_id' => $track_id,
                    'zibal_ref_number' => $ref_number,
                    'actor' => 'لینک پرداخت کتاب (' . ($link['created_by'] ?: 'پذیرش') . ')',
                ]);

                $bs_ok = !empty($sub['ok']);
                $bs_order_id = (int)($sub['order_id'] ?? 0);
                $tracking_code = (string)($sub['tracking_code'] ?? '');
                $pickup_code = (string)($sub['pickup_code'] ?? '');

                if ($bs_ok) {
                    $pdo->prepare("
                        UPDATE zibal_book_paylinks
                        SET status = 'paid', track_id = ?, ref_number = ?, card_number = ?, paid_at = NOW(),
                            bs_order_id = ?, books_tracking_code = ?, pickup_code = ?
                        WHERE id = ?
                    ")->execute([$track_id, $ref_number, $card_number, $bs_order_id ?: null, $tracking_code, $pickup_code, (int)$link['id']]);
                    $pdo->commit();

                    // Send merged payment thank-you + 5-digit pickup code SMS AFTER commit
                    if ($pickup_code !== '' && !empty($link['student_phone'])) {
                        try {
                            bs_send_pickup_code_sms(
                                (string)$link['student_phone'],
                                (string)$link['student_name'],
                                (string)($link['package_code'] ?: 'کتاب درسی'),
                                $pickup_code,
                                (int)($link['sell_total'] ?? 0),
                                (string)$track_id,
                                $pdo
                            );
                        } catch (Throwable $se) {}
                    }

                    // Notify Mattermost #zibal-transactions
                    try {
                        zibal_notify_mattermost([
                            'section' => 'لینک پرداخت آنلاین کتاب',
                            'payer' => (string)$link['student_name'],
                            'code' => (string)$link['student_code'],
                            'detail' => ($link['package_code'] ? ('پکیج ' . $link['package_code'] . ' — ') : '') . count($book_titles) . ' جلد' . ($pickup_code !== '' ? (' | کد تحویل: ' . $pickup_code) : ''),
                            'base_toman' => (int)$link['sell_total'],
                            'paid_rial' => $va > 0 ? $va : (int)$link['amount_rial'],
                            'track_id' => (string)$track_id,
                            'ref_number' => $ref_number,
                            'card_number' => $card_number,
                        ]);
                    } catch (Throwable $me) {}

                    $ok = true;
                    $title = 'پرداخت کتاب با موفقیت انجام شد';
                    $msg = 'سفارش کتاب شما ثبت شد. کد ۵ رقمی تحویل زیر را هنگام دریافت کتاب به پذیرش آموزشگاه اعلام فرمایید.';
                } else {
                    $pdo->commit();
                    $ok = true;
                    $title = 'پرداخت توسط بانک تایید شد';
                    $msg = 'پرداخت بانکی شما انجام شد اما ثبت خودکار سفارش کتاب با خطا مواجه شد. لطفاً شماره پیگیری ' . ($ref_number ?: $track_id) . ' را به پذیرش آموزشگاه اعلام فرمایید.';
                }
            } else {
                $pdo->commit();
                $msg = !empty($ver['result']) ? zibal_result_message($vr) : 'تایید تراکنش بانکی ناموفق بود.';
            }
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $msg = 'خطا در پردازش پرداخت. لطفاً شماره پیگیری ' . $track_id . ' را به پذیرش اطلاع دهید.';
    }
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0f172a">
    <title><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="stylesheet" href="assets/css/font.css">
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0; min-height: 100dvh; background: #0b0f19; color: #f8fafc;
            font-family: 'YekanBakhFaNum', Tahoma, Arial, sans-serif;
            display: flex; align-items: center; justify-content: center; padding: 18px 14px;
        }
        .bp-card {
            width: 100%; max-width: 440px; background: #111827;
            border: 1px solid rgba(255,255,255,0.12); border-radius: 22px; padding: 26px 20px; text-align: center;
            box-shadow: 0 24px 60px rgba(0,0,0,0.55), inset 0 1px 0 rgba(255,255,255,0.08);
        }
        .bp-ico { width: 58px; height: 58px; border-radius: 50%; margin: 0 auto 14px; display: flex; align-items: center; justify-content: center; font-size: 1.6rem; font-weight: 900; }
        .bp-ico.ok { background: rgba(16,185,129,0.2); color: #34d399; border: 1.5px solid rgba(52,211,153,0.45); }
        .bp-ico.err { background: rgba(239,68,68,0.18); color: #f87171; border: 1.5px solid rgba(248,113,113,0.45); }
        h1 { margin: 0 0 8px; font-size: 1.18rem; font-weight: 900; }
        p { margin: 0 0 14px; font-size: 0.86rem; color: #cbd5e1; line-height: 1.7; }
        .bp-pickup { display: inline-block; margin: 6px 0 14px; padding: 8px 24px; border-radius: 14px; background: rgba(16,185,129,0.14); border: 1.5px dashed rgba(52,211,153,0.5); color: #34d399; font-size: 2rem; font-weight: 900; letter-spacing: 0.26em; font-variant-numeric: tabular-nums; }
        .bp-meta { font-size: 0.78rem; color: #94a3b8; font-variant-numeric: tabular-nums; line-height: 1.8; }
    </style>
</head>
<body>
<div class="bp-card">
    <div class="bp-ico <?= $ok ? 'ok' : 'err' ?>"><?= $ok ? '✓' : '×' ?></div>
    <h1><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></h1>
    <p><?= htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') ?></p>
    <?php if ($ok && $pickup_code !== ''): ?>
        <div style="font-size:0.78rem;color:#94a3b8;">کد ۵ رقمی تحویل کتاب:</div>
        <div class="bp-pickup"><bdi dir="ltr"><?= htmlspecialchars($pickup_code, ENT_QUOTES, 'UTF-8') ?></bdi></div>
    <?php endif; ?>
    <div class="bp-meta">
        <?php if ($tracking_code !== ''): ?><div>کد سفارش: <bdi dir="ltr"><?= htmlspecialchars($tracking_code, ENT_QUOTES, 'UTF-8') ?></bdi></div><?php endif; ?>
        <?php if ($ref_number !== ''): ?><div>مرجع بانکی: <bdi dir="ltr"><?= htmlspecialchars($ref_number, ENT_QUOTES, 'UTF-8') ?></bdi></div><?php endif; ?>
        <?php if ($track_id > 0): ?><div>کد پیگیری زیبال: <bdi dir="ltr"><?= $track_id ?></bdi></div><?php endif; ?>
    </div>
</div>
</body>
</html>
