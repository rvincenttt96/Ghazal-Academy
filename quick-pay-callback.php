<?php
/**
 * Public Quick-Pay Zibal Return Callback
 * URL: https://panel.ghazalify.com/quick-pay-callback.php?t={token}&trackId=...&success=1&status=2
 */

date_default_timezone_set('Asia/Tehran');
require_once __DIR__ . '/includes/quick-pay-lib.php';

qp_ensure_schema($pdo);
if (function_exists('bs_ensure_schema')) {
    bs_ensure_schema($pdo);
}

$token = preg_replace('/[^a-zA-Z0-9]/', '', (string)($_GET['t'] ?? ''));
$track_id = isset($_GET['trackId']) ? (int)preg_replace('/\D/', '', (string)$_GET['trackId']) : 0;
$success = (string)($_GET['success'] ?? '0');
$cb_status = isset($_GET['status']) ? (int)$_GET['status'] : -2;

$ok = false;
$title = 'پرداخت انجام نشد';
$message = 'اطلاعات بازگشتی از درگاه پرداخت نامعتبر است.';
$sess = null;
$ref_number = '';
$card_number = '';
$pickup_code = '';
$sms_ok = false;

if ($token !== '' && $track_id > 0) {
    try {
        $pdo->beginTransaction();
        $st = $pdo->prepare("SELECT * FROM zibal_quick_pay_sessions WHERE token = ? LIMIT 1 FOR UPDATE");
        $st->execute([$token]);
        $sess = $st->fetch(PDO::FETCH_ASSOC) ?: null;

        if (!$sess) {
            $pdo->rollBack();
            $message = 'تراکنش مورد نظر یافت نشد.';
        } elseif (!zibal_callback_track_matches($sess['track_id'] ?? 0, $track_id)) {
            $pdo->commit();
            $message = 'شناسه پیگیری بازگشتی با تراکنش این نشست مطابقت ندارد.';
        } elseif ($sess['status'] === 'paid' && (int)$sess['applied_to_acc'] === 1) {
            $pdo->commit();
            $ok = true;
            $title = 'پرداخت شما با موفقیت ثبت شده است';
            $message = 'این پرداخت قبلاً تایید و در سیستم حسابداری آکادمی غزال ثبت شده است.';
            $ref_number = (string)($sess['ref_number'] ?? '');
            $card_number = (string)($sess['card_number'] ?? '');
            $pickup_code = (string)($sess['book_pickup_code'] ?? '');
            try {
                $smsRes = qp_send_confirmation_sms($sess, $ref_number !== '' ? $ref_number : (string)$track_id, $pickup_code);
                $sms_ok = !empty($smsRes['ok']);
                $pdo->prepare("UPDATE zibal_quick_pay_sessions SET sms_sent = ?, sms_response = ? WHERE id = ?")
                    ->execute([
                        $sms_ok ? 1 : 0,
                        mb_substr(json_encode($smsRes, JSON_UNESCAPED_UNICODE), 0, 1000, 'UTF-8'),
                        (int)$sess['id'],
                    ]);
            } catch (Throwable $se) {
                $sms_ok = ((int)($sess['sms_sent'] ?? 0) === 1);
            }
        } elseif ($success !== '1') {
            $pdo->prepare("UPDATE zibal_quick_pay_sessions SET status = 'failed' WHERE id = ?")
                ->execute([(int)$sess['id']]);
            $pdo->commit();
            $title = 'پرداخت لغو شد';
            $message = zibal_status_message($cb_status) . ' (هیچ مبلغی از حساب شما کسر نشده است.)';
        } else {
            // Mandatory Zibal /v1/verify before ANY write to ghazali1_Acc or bookstore
            $ver = zibal_verify($track_id);
            $vr = (int)($ver['result'] ?? 0);
            $vs = (int)($ver['status'] ?? 0);
            $va = (int)($ver['amount'] ?? 0);

            if (!empty($ver['ok']) && ($vr === 100 || $vr === 201) && $vs === 1 && zibal_amount_matches($va, (int)$sess['amount_rial'])) {
                $ref_number = (string)($ver['refNumber'] ?? $track_id);
                $card_number = (string)($ver['cardNumber'] ?? '');
                $acc_receipt_id = null;
                $bs_order_id = null;
                $tuition_toman = (int)$sess['tuition_toman'];
                $books_toman = (int)$sess['books_toman'];
                $include_books = ((int)$sess['include_books'] === 1);
                $sess['record_phone_snapshot'] = qp_student_record_phone($sess);

                // 1) Settle tuition in ghazali1_Acc (if tuition_toman > 0)
                $acc_applied = ($tuition_toman <= 0);
                if ($tuition_toman > 0) {
                    $acc = accounting_pdo();
                    $acc->beginTransaction();
                    try {
                        // R2: Idempotency check on trackId before crediting amountPaid
                        $dupSt = $acc->prepare("SELECT id FROM receipts WHERE note LIKE ? LIMIT 1");
                        $dupSt->execute(['%trackId: ' . $track_id . '%']);
                        $dupId = (int)$dupSt->fetchColumn();
                        if ($dupId > 0) {
                            $acc_receipt_id = $dupId;
                            $acc_applied = true;
                        } else {
                            $ast = $acc->prepare("SELECT * FROM students WHERE id = ? LIMIT 1 FOR UPDATE");
                            $ast->execute([(int)$sess['acc_student_id']]);
                            $arow = $ast->fetch(PDO::FETCH_ASSOC);
                            if ($arow) {
                                $total = (int)$arow['totalPayable'];
                                $new_paid = (int)$arow['amountPaid'] + $tuition_toman;
                                $new_debt = max(0, $total - $new_paid);
                                $new_status = accounting_status_from_amounts($total, $new_paid);

                                $acc->prepare("UPDATE students SET amountPaid = ?, debt = ?, status = ? WHERE id = ?")
                                    ->execute([$new_paid, $new_debt, $new_status, (int)$arow['id']]);

                                $jalali_date = zibal_today_jalali();
                                $note = mb_substr(
                                    'پرداخت آنلاین سریع زیبال | کدرهگیری: ' . $ref_number . ' | trackId: ' . $track_id,
                                    0,
                                    190,
                                    'UTF-8'
                                );
                                $acc->prepare("INSERT INTO receipts (studentId, termId, paidAmount, date, note) VALUES (?, ?, ?, ?, ?)")
                                    ->execute([(string)$arow['id'], (string)($arow['termId'] ?? ''), $tuition_toman, $jalali_date, $note]);
                                $acc_receipt_id = (int)$acc->lastInsertId();
                                $acc_applied = true;
                            }
                        }
                        $acc->commit();
                    } catch (Throwable $ae) {
                        if ($acc->inTransaction()) $acc->rollBack();
                        throw $ae;
                    }
                }

                // 2) Create Bookstore Order + 5-digit Pickup Code + Mattermost #bookstore alert (if books selected)
                $books_failed = false;
                if ($include_books && !empty($sess['books_json'])) {
                    $book_titles = json_decode((string)$sess['books_json'], true);
                    if (is_array($book_titles) && !empty($book_titles)) {
                        $bookPhone = (string)($sess['record_phone_snapshot'] ?: $sess['entered_phone']);
                        $bsRes = bs_create_order($pdo, [
                            'source' => 'online',
                            'delivery_type' => 'pickup',
                            'student_code' => (string)$sess['student_code'],
                            'student_name' => (string)$sess['student_name'],
                            'student_phone' => $bookPhone,
                            'level_name' => (string)($sess['book_package_code'] ?: $sess['level_name']),
                            'books' => $book_titles,
                            'zibal_track_id' => $track_id,
                            'zibal_ref' => $ref_number,
                            'actor' => 'پرداخت سریع آنلاین',
                            'note' => 'ثبت خودکار همراه با پرداخت شهریه ' . $sess['term_label'],
                        ]);
                        if (!empty($bsRes['ok'])) {
                            $bs_order_id = (int)($bsRes['order_id'] ?? 0);
                            $pickup_code = (string)($bsRes['pickup_code'] ?? '');
                        } else {
                            $books_failed = true;
                        }
                    }
                }

                // 3) Mark quick-pay session paid & applied (R4: applied_to_acc = 1 ONLY if accounting row actually applied)
                $pdo->prepare("
                    UPDATE zibal_quick_pay_sessions
                    SET status = 'paid',
                        applied_to_acc = ?,
                        track_id = ?,
                        ref_number = ?,
                        card_number = ?,
                        acc_receipt_id = ?,
                        bs_order_id = ?,
                        book_pickup_code = ?,
                        paid_at = NOW()
                    WHERE id = ?
                ")->execute([
                    $acc_applied ? 1 : 0,
                    $track_id,
                    $ref_number,
                    $card_number,
                    $acc_receipt_id,
                    $bs_order_id,
                    $pickup_code !== '' ? $pickup_code : null,
                    (int)$sess['id'],
                ]);
                if ($pdo->inTransaction()) {
                    $pdo->commit();
                }

                $ok = true;
                if (!$acc_applied) {
                    $title = 'پرداخت توسط بانک تایید شد';
                    $message = 'پرداخت بانکی شما انجام شد اما پرونده شما در حسابداری یافت نشد. لطفاً کد رهگیری زیر را به واحد حسابداری اعلام فرمایید.';
                } elseif ($books_failed) {
                    $title = 'پرداخت انجام شد — نیازمند پیگیری کد کتاب';
                    $message = 'شهریه شما در حسابداری ثبت شد اما ثبت خودکار سفارش کتاب با خطا مواجه شد. لطفاً کد رهگیری زیر را به پذیرش آموزشگاه اعلام فرمایید.';
                } else {
                    $title = 'پرداخت با موفقیت انجام شد';
                    $message = $pickup_code !== ''
                        ? 'شهریه و سفارش کتاب شما با موفقیت ثبت شد. کد ۵ رقمی تحویل کتاب را هنگام مراجعه به آموزشگاه ارائه دهید.'
                        : 'شهریه شما با موفقیت تایید و در سیستم حسابداری آکادمی غزال ثبت شد.';
                }

                // 4) Send Faraz Confirmation SMS ONLY when settlement & book order succeeded (non-blocking)
                if ($acc_applied && !$books_failed) {
                    try {
                        $sess['track_id'] = $track_id;
                        $smsRes = qp_send_confirmation_sms($sess, $ref_number, $pickup_code);
                        $sms_ok = !empty($smsRes['ok']);
                        $pdo->prepare("UPDATE zibal_quick_pay_sessions SET sms_sent = ?, sms_response = ? WHERE id = ?")
                            ->execute([
                                $sms_ok ? 1 : 0,
                                mb_substr(json_encode($smsRes, JSON_UNESCAPED_UNICODE), 0, 1000, 'UTF-8'),
                                (int)$sess['id'],
                            ]);
                    } catch (Throwable $se) {
                        // non-blocking
                    }
                }

                // 5) Notify Mattermost Transaction Agent (non-blocking)
                if (function_exists('zibal_notify_mattermost')) {
                    try {
                        $net_toman = (int)$sess['tuition_toman'] + (int)$sess['books_toman'];
                        $paid_rial_val = (int)($ver['amount'] ?? (($net_toman + (int)$sess['fee_toman']) * 10));
                        $detail_parts = [];
                        if (trim((string)($sess['term_label'] ?? '')) !== '') {
                            $detail_parts[] = trim((string)$sess['term_label']);
                        }
                        if (trim((string)($sess['level_name'] ?? '')) !== '') {
                            $detail_parts[] = 'لول ' . trim((string)$sess['level_name']);
                        }
                        if ($include_books) {
                            $detail_parts[] = 'همراه با کتاب' . ($pickup_code !== '' ? (' | کد تحویل: ' . $pickup_code) : '');
                        }
                        zibal_notify_mattermost([
                            'section' => 'لینک پرداخت سریع اولیا',
                            'payer' => (string)($sess['student_name'] ?: '—'),
                            'code' => (string)($sess['student_code'] ?? ''),
                            'detail' => implode(' — ', $detail_parts),
                            'base_toman' => $net_toman,
                            'paid_rial' => $paid_rial_val,
                            'track_id' => (string)$track_id,
                            'ref_number' => (string)$ref_number,
                            'card_number' => (string)$card_number,
                        ]);
                    } catch (Throwable $me) {
                        // non-blocking
                    }
                }
            } else {
                $pdo->prepare("UPDATE zibal_quick_pay_sessions SET status = 'failed' WHERE id = ?")
                    ->execute([(int)$sess['id']]);
                $pdo->commit();
                $title = 'تایید پرداخت ناموفق بود';
                $message = 'تایید نهایی از درگاه زیبال انجام نشد. در صورت کسر وجه، مبلغ ظرف ۷۲ ساعت به حساب شما بازمی‌گردد.';
            }
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $title = 'خطا در ثبت پرداخت';
        $message = 'در ثبت نهایی تراکنش خطایی رخ داد. لطفاً کد پیگیری را به واحد حسابداری اعلام کنید.';
    }
}

$retry_url = 'quick-pay.php' . (!empty($sess['student_code']) ? ('?code=' . urlencode((string)$sess['student_code'])) : '');
$book_titles_disp = ($sess && !empty($sess['books_json'])) ? (json_decode((string)$sess['books_json'], true) ?: []) : [];
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#1e2532">
    <title><?= htmlspecialchars($title) ?> | آکادمی زبان غزال</title>
    <link rel="icon" type="image/png" href="assets/icons/android-chrome-192x192.png">
    <style>
        @font-face {
            font-family: "YekanBakhFaNum";
            src: url("fonts/YekanBakhFaNum-Regular.ttf") format("truetype");
            font-style: normal;
            font-weight: 100 900;
            font-display: swap;
        }
        :root {
            --ease-out: cubic-bezier(0.23, 1, 0.32, 1);
            --bg-canvas: #1e2532;
            --bg-card: #283142;
            --bg-surface: #313c50;
            --border-subtle: rgba(255, 255, 255, 0.11);
            --text-primary: #f8fafc;
            --text-secondary: #cbd5e1;
            --text-muted: #94a3b8;
            --brand-teal: #51B5B2;
            --brand-blue: #2563eb;
            --brand-blue-deep: #1938B8;
        }
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        html { -webkit-tap-highlight-color: transparent; overscroll-behavior: none; }
        body {
            font-family: "YekanBakhFaNum", Tahoma, system-ui, -apple-system, sans-serif;
            background:
                radial-gradient(640px 420px at 88% -8%, rgba(81, 181, 178, 0.14), transparent 60%),
                radial-gradient(640px 420px at 12% 105%, rgba(25, 56, 184, 0.18), transparent 60%),
                var(--bg-canvas);
            color: var(--text-primary);
            min-height: 100dvh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: max(20px, env(safe-area-inset-top)) 16px max(28px, env(safe-area-inset-bottom));
            line-height: 1.65;
            overflow-x: hidden;
        }
        .rc-shell { width: 100%; max-width: 460px; }
        .rc-card {
            background: var(--bg-card);
            border: 1px solid var(--border-subtle);
            border-radius: 22px;
            box-shadow: 0 24px 54px rgba(8, 12, 22, 0.42), inset 0 1px 0 rgba(255, 255, 255, 0.09);
            padding: 26px 20px;
            text-align: center;
        }
        .rc-logo {
            width: 56px;
            height: 56px;
            border-radius: 16px;
            background: rgba(255, 255, 255, 0.96);
            padding: 5px;
            margin: 0 auto 14px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .rc-logo img { width: 100%; height: 100%; object-fit: contain; border-radius: 11px; }
        .rc-badge {
            width: 60px;
            height: 60px;
            border-radius: 999px;
            margin: 0 auto 12px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .rc-badge.ok { background: rgba(16, 185, 129, 0.16); color: #34d399; border: 1px solid rgba(16, 185, 129, 0.36); }
        .rc-badge.err { background: rgba(239, 68, 68, 0.16); color: #f87171; border: 1px solid rgba(239, 68, 68, 0.36); }
        .rc-title { font-size: 1.2rem; font-weight: 800; margin-bottom: 6px; }
        .rc-msg { font-size: 0.88rem; color: var(--text-secondary); margin-bottom: 18px; }

        .rc-pickup {
            background: rgba(81, 181, 178, 0.14);
            border: 1px solid rgba(81, 181, 178, 0.45);
            border-radius: 16px;
            padding: 16px;
            margin-bottom: 16px;
        }
        .rc-pickup-label { font-size: 0.82rem; color: #99f6e4; font-weight: 700; margin-bottom: 6px; }
        .rc-pickup-code {
            font-size: 2rem;
            font-weight: 900;
            letter-spacing: 0.24em;
            color: #ffffff;
            direction: ltr;
            font-variant-numeric: tabular-nums;
            margin-bottom: 10px;
        }
        .rc-copy-btn {
            background: rgba(255, 255, 255, 0.12);
            border: 1px solid rgba(255, 255, 255, 0.2);
            color: #ffffff;
            font-family: inherit;
            font-size: 0.82rem;
            font-weight: 700;
            padding: 8px 16px;
            border-radius: 10px;
            cursor: pointer;
            touch-action: manipulation;
            transition: transform 130ms var(--ease-out), background-color 150ms var(--ease-out);
        }
        .rc-copy-btn:active { transform: scale(0.97); }

        .rc-details {
            background: var(--bg-surface);
            border: 1px solid var(--border-subtle);
            border-radius: 16px;
            padding: 14px 16px;
            text-align: right;
            display: flex;
            flex-direction: column;
            gap: 8px;
            margin-bottom: 16px;
        }
        .rc-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            font-size: 0.88rem;
            color: var(--text-secondary);
        }
        .rc-row strong { color: var(--text-primary); font-variant-numeric: tabular-nums; }
        .rc-sms-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 0.8rem;
            color: #a7f3d0;
            background: rgba(16, 185, 129, 0.12);
            border: 1px solid rgba(16, 185, 129, 0.28);
            border-radius: 999px;
            padding: 5px 12px;
            margin-bottom: 16px;
        }
        .rc-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            min-height: 48px;
            border-radius: 14px;
            text-decoration: none;
            font-family: inherit;
            font-size: 0.95rem;
            font-weight: 700;
            background: linear-gradient(135deg, var(--brand-blue), var(--brand-blue-deep));
            color: #ffffff;
            touch-action: manipulation;
            transition: transform 140ms var(--ease-out);
        }
        .rc-btn:active { transform: scale(0.97); }
    </style>
</head>
<body>
    <main class="rc-shell">
        <section class="rc-card">
            <div class="rc-logo">
                <img src="assets/icons/android-chrome-192x192.png" alt="آکادمی زبان غزال">
            </div>

            <div class="rc-badge <?= $ok ? 'ok' : 'err' ?>" aria-hidden="true">
                <?php if ($ok): ?>
                    <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                <?php else: ?>
                    <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                <?php endif; ?>
            </div>

            <h1 class="rc-title"><?= htmlspecialchars($title) ?></h1>
            <p class="rc-msg"><?= htmlspecialchars($message) ?></p>

            <?php if ($ok && $pickup_code !== ''): ?>
                <div class="rc-pickup">
                    <div class="rc-pickup-label">کد ۵ رقمی تحویل کتاب در آموزشگاه</div>
                    <div class="rc-pickup-code" id="pickupCodeVal"><bdi dir="ltr"><?= htmlspecialchars($pickup_code) ?></bdi></div>
                    <button type="button" class="rc-copy-btn" id="copyPickupBtn">کپی کردن کد تحویل</button>
                </div>
            <?php endif; ?>

            <?php if ($sess): ?>
                <div class="rc-details">
                    <div class="rc-row">
                        <span>نام دانش‌آموز</span>
                        <strong><?= htmlspecialchars((string)$sess['student_name']) ?></strong>
                    </div>
                    <div class="rc-row">
                        <span>شماره پرونده</span>
                        <strong><bdi dir="ltr"><?= htmlspecialchars((string)$sess['student_code']) ?></bdi></strong>
                    </div>
                    <div class="rc-row">
                        <span>ترم و سطح</span>
                        <strong><bdi dir="ltr"><?= htmlspecialchars((string)$sess['term_label']) ?><?= !empty($sess['level_name']) ? ' · ' . htmlspecialchars((string)$sess['level_name']) : '' ?></bdi></strong>
                    </div>
                    <?php if ((int)$sess['tuition_toman'] > 0): ?>
                        <div class="rc-row">
                            <span>شهریه پرداختی</span>
                            <strong><?= qp_format_toman((int)$sess['tuition_toman']) ?> تومان</strong>
                        </div>
                    <?php endif; ?>
                    <?php if ((int)$sess['books_toman'] > 0): ?>
                        <div class="rc-row">
                            <span>بسته کتاب (<?= count($book_titles_disp) ?> جلد)</span>
                            <strong><?= qp_format_toman((int)$sess['books_toman']) ?> تومان</strong>
                        </div>
                    <?php endif; ?>
                    <?php if ($ok && $ref_number !== ''): ?>
                        <div class="rc-row">
                            <span>کد رهگیری زیبال</span>
                            <strong><bdi dir="ltr"><?= htmlspecialchars($ref_number) ?></bdi></strong>
                        </div>
                    <?php endif; ?>
                    <?php if ($track_id > 0): ?>
                        <div class="rc-row">
                            <span>شماره پیگیری تراکنش</span>
                            <strong><bdi dir="ltr"><?= htmlspecialchars((string)$track_id) ?></bdi></strong>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php if ($ok && $sms_ok && !empty($sess['entered_phone'])): ?>
                <div class="rc-sms-pill">
                    <span>پیامک تایید به</span>
                    <bdi dir="ltr"><?= htmlspecialchars((string)$sess['entered_phone']) ?></bdi>
                    <span>ارسال شد</span>
                </div>
            <?php endif; ?>

            <a class="rc-btn" href="<?= htmlspecialchars($retry_url) ?>">
                <?= $ok ? 'بازگشت به صفحه پرداخت' : 'تلاش مجدد برای پرداخت' ?>
            </a>
        </section>
    </main>

    <?php if ($ok && $pickup_code !== ''): ?>
    <script>
        (function () {
            var btn = document.getElementById('copyPickupBtn');
            var code = <?= json_encode($pickup_code) ?>;
            if (btn && navigator.clipboard) {
                btn.addEventListener('click', function () {
                    navigator.clipboard.writeText(code).then(function () {
                        btn.textContent = 'کپی شد ✓';
                        setTimeout(function () { btn.textContent = 'کپی کردن کد تحویل'; }, 2200);
                    });
                });
            }
        })();
    </script>
    <?php endif; ?>
</body>
</html>
