<?php
/**
 * Public Manual Book Payment Page (Zibal Gateway)
 * URL: https://panel.ghazalify.com/book-pay.php?t=<token>
 * 100% Read-Only until user clicks Pay -> Zibal -> /v1/verify in book-pay-callback.php.
 */
date_default_timezone_set('Asia/Tehran');
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/bookstore.php';
require_once __DIR__ . '/includes/bookstore-internal.php';
require_once __DIR__ . '/includes/zibal.php';

bs_ensure_schema($pdo);
bs_book_paylink_ensure_schema($pdo);

$token = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($_GET['t'] ?? $_POST['t'] ?? ''));
$link = null;
$err = '';

if ($token !== '') {
    $st = $pdo->prepare("SELECT * FROM zibal_book_paylinks WHERE token = ? LIMIT 1");
    $st->execute([$token]);
    $link = $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

$is_expired = false;
if ($link && $link['status'] === 'active' && !empty($link['expires_at']) && strtotime((string)$link['expires_at']) < time()) {
    $is_expired = true;
}

$books = $link ? (json_decode((string)$link['books_json'], true) ?: []) : [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $link && $link['status'] === 'active' && !$is_expired) {
    // R1: Do not overwrite an already-paid track_id if user clicks pay twice
    $prev_track = (int)($link['track_id'] ?? 0);
    if ($prev_track > 0) {
        $prev_inq = zibal_inquiry($prev_track);
        $prev_st = isset($prev_inq['status']) ? (int)$prev_inq['status'] : -1;
        if (!empty($prev_inq['ok']) && ($prev_st === 1 || $prev_st === 2)) {
            header('Location: https://panel.ghazalify.com/book-pay-callback.php?t=' . urlencode($token) . '&trackId=' . $prev_track . '&success=1&status=' . $prev_st);
            exit;
        }
    }

    $cb = 'https://panel.ghazalify.com/book-pay-callback.php?t=' . urlencode($token);
    $desc = 'خرید کتاب ' . ($link['package_code'] ?: 'درسی') . ' — ' . $link['student_name'] . ($link['student_code'] ? (' (' . $link['student_code'] . ')') : '');
    $req = zibal_request(
        (int)$link['amount_rial'],
        $cb,
        'BPL-' . $link['id'] . '-' . time(),
        $desc,
        (string)($link['student_phone'] ?? '')
    );
    if (!empty($req['ok']) && (int)($req['result'] ?? 0) === 100 && !empty($req['trackId'])) {
        $pdo->prepare("UPDATE zibal_book_paylinks SET track_id = ? WHERE id = ?")
            ->execute([(int)$req['trackId'], (int)$link['id']]);
        header('Location: https://gateway.zibal.ir/start/' . (int)$req['trackId']);
        exit;
    }
    $err = !empty($req['result']) ? zibal_result_message((int)$req['result']) : (string)($req['error'] ?? 'اتصال به درگاه زیبال ناموفق بود. لطفاً چند لحظه بعد دوباره تلاش کنید.');
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0f172a">
    <title>پرداخت آنلاین کتاب — آکادمی زبان غزال</title>
    <link rel="stylesheet" href="assets/css/font.css">
    <style>
        :root { --ease: cubic-bezier(0.23, 1, 0.32, 1); }
        * { box-sizing: border-box; -webkit-tap-highlight-color: transparent; }
        body {
            margin: 0;
            min-height: 100dvh;
            background: radial-gradient(640px 320px at 10% 0%, rgba(81,181,178,0.18), transparent 65%),
                        radial-gradient(520px 300px at 90% 100%, rgba(225,29,72,0.16), transparent 65%),
                        #0b0f19;
            color: #f8fafc;
            font-family: 'YekanBakhFaNum', Tahoma, Arial, sans-serif;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 18px 14px max(24px, env(safe-area-inset-bottom));
        }
        .bp-card {
            width: 100%;
            max-width: 460px;
            background: #111827;
            border: 1px solid rgba(255,255,255,0.1);
            box-shadow: 0 24px 60px rgba(0,0,0,0.55), inset 0 1px 0 rgba(255,255,255,0.08);
            border-radius: 22px;
            padding: 22px 20px;
        }
        .bp-brand { display: flex; align-items: center; gap: 12px; margin-bottom: 18px; }
        .bp-brand img { width: 44px; height: 44px; border-radius: 12px; background: #fff; padding: 3px; }
        .bp-brand h1 { margin: 0; font-size: 1.08rem; font-weight: 900; color: #fff; }
        .bp-brand p { margin: 2px 0 0; font-size: 0.78rem; color: #94a3b8; }
        .bp-box {
            background: #0b0f19;
            border: 1px solid rgba(255,255,255,0.08);
            border-radius: 14px;
            padding: 13px 14px;
            margin-bottom: 12px;
        }
        .bp-row { display: flex; justify-content: space-between; align-items: center; gap: 10px; font-size: 0.86rem; padding: 5px 0; }
        .bp-row + .bp-row { border-top: 1px dashed rgba(255,255,255,0.08); }
        .bp-muted { color: #94a3b8; }
        .bp-num { font-variant-numeric: tabular-nums; font-weight: 800; }
        .bp-total { font-size: 1.05rem; color: #6ee7b7; font-weight: 900; font-variant-numeric: tabular-nums; }
        .bp-btn {
            width: 100%;
            border: 1px solid rgba(251,113,133,0.45);
            background: linear-gradient(135deg, #e11d48, #be123c);
            color: #fff;
            border-radius: 14px;
            padding: 13px 18px;
            font-family: inherit;
            font-size: 0.96rem;
            font-weight: 800;
            cursor: pointer;
            touch-action: manipulation;
            transition: transform 130ms var(--ease);
        }
        .bp-btn:active { transform: scale(0.97); }
        .bp-alert { padding: 12px 14px; border-radius: 12px; font-size: 0.85rem; line-height: 1.65; margin-bottom: 12px; }
        .bp-err { background: rgba(239,68,68,0.16); border: 1px solid rgba(248,113,113,0.4); color: #fecaca; }
        .bp-ok { background: rgba(16,185,129,0.16); border: 1px solid rgba(52,211,153,0.4); color: #a7f3d0; text-align: center; }
        .bp-pickup { display: inline-block; margin-top: 8px; padding: 6px 20px; border-radius: 12px; background: rgba(0,0,0,0.35); color: #34d399; font-size: 1.8rem; font-weight: 900; letter-spacing: 0.24em; font-variant-numeric: tabular-nums; }
    </style>
</head>
<body>
<div class="bp-card">
    <div class="bp-brand">
        <img src="assets/icons/android-chrome-192x192.png" alt="Ghazal Academy">
        <div>
            <h1>پرداخت آنلاین کتاب درسی</h1>
            <p>آموزشگاه زبان‌های خارجه غزال</p>
        </div>
    </div>

    <?php if (!$link): ?>
        <div class="bp-alert bp-err">لینک پرداخت کتاب یافت نشد یا نامعتبر است. لطفاً با پذیرش آموزشگاه تماس بگیرید.</div>
    <?php elseif ($link['status'] === 'paid'): ?>
        <div class="bp-alert bp-ok">
            <strong>این سفارش کتاب قبلاً با موفقیت پرداخت شده است ✓</strong><br>
            <?php if (!empty($link['pickup_code'])): ?>
                <div>کد ۵ رقمی تحویل کتاب (ارائه به پذیرش):</div>
                <div class="bp-pickup"><bdi dir="ltr"><?= htmlspecialchars((string)$link['pickup_code'], ENT_QUOTES, 'UTF-8') ?></bdi></div>
            <?php endif; ?>
        </div>
    <?php elseif ($is_expired): ?>
        <div class="bp-alert bp-err">مهلت اعتبار این لینک پرداخت به پایان رسیده است. لطفاً از پذیرش آموزشگاه لینک جدید دریافت کنید.</div>
    <?php else: ?>
        <?php if ($err !== ''): ?>
            <div class="bp-alert bp-err"><?= htmlspecialchars($err, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <div class="bp-box">
            <div class="bp-row">
                <span class="bp-muted">زبان‌آموز</span>
                <strong><?= htmlspecialchars((string)$link['student_name'], ENT_QUOTES, 'UTF-8') ?></strong>
            </div>
            <?php if (!empty($link['student_code'])): ?>
            <div class="bp-row">
                <span class="bp-muted">شماره پرونده</span>
                <span class="bp-num"><bdi dir="ltr"><?= htmlspecialchars((string)$link['student_code'], ENT_QUOTES, 'UTF-8') ?></bdi></span>
            </div>
            <?php endif; ?>
            <?php if (!empty($link['package_code'])): ?>
            <div class="bp-row">
                <span class="bp-muted">پکیج سطح</span>
                <span class="bp-num"><bdi dir="ltr"><?= htmlspecialchars((string)$link['package_code'], ENT_QUOTES, 'UTF-8') ?></bdi></span>
            </div>
            <?php endif; ?>
        </div>

        <div class="bp-box">
            <div style="font-size:0.8rem;color:#99f6e4;font-weight:800;margin-bottom:6px;">اقلام کتاب</div>
            <?php foreach ($books as $b): ?>
                <div class="bp-row">
                    <span><bdi dir="ltr"><?= htmlspecialchars((string)($b['title'] ?? ''), ENT_QUOTES, 'UTF-8') ?></bdi></span>
                    <span class="bp-num"><?= number_format((int)($b['price'] ?? 0)) ?> ت</span>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="bp-box">
            <div class="bp-row">
                <span class="bp-muted">مبلغ کتاب‌ها</span>
                <span class="bp-num"><?= number_format((int)$link['sell_total']) ?> تومان</span>
            </div>
            <div class="bp-row">
                <span class="bp-muted">کارمزد درگاه بانکی</span>
                <span class="bp-num"><?= number_format((int)$link['fee_toman']) ?> تومان</span>
            </div>
            <div class="bp-row">
                <span><strong>جمع قابل پرداخت</strong></span>
                <span class="bp-total"><?= number_format((int)$link['sell_total'] + (int)$link['fee_toman']) ?> تومان</span>
            </div>
        </div>

        <form method="post">
            <input type="hidden" name="t" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
            <button type="submit" class="bp-btn">پرداخت آنلاین با درگاه زیبال</button>
        </form>
        <p style="margin:10px 0 0;text-align:center;font-size:0.75rem;color:#94a3b8;">پس از پرداخت موفق، کد ۵ رقمی تحویل کتاب بلافاصله نمایش داده و پیامک می‌شود.</p>
    <?php endif; ?>
</div>
</body>
</html>
