<?php
/**
 * Public Self-Service Tuition & Optional Book Payment Page
 * Fixed URL for accounting to share with parents:
 *   https://panel.ghazalify.com/quick-pay.php
 */

date_default_timezone_set('Asia/Tehran');
require_once __DIR__ . '/includes/quick-pay-lib.php';

qp_ensure_schema($pdo);

// 1) AJAX JSON Lookup Endpoint (100% Read-Only against ghazali1_Acc)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['action'] ?? '') === 'lookup') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    try {
        $res = qp_lookup_student($pdo, (string)($_POST['student_code'] ?? ''), (string)($_POST['phone'] ?? ''));
        echo json_encode($res, JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'خطا در برقراری ارتباط با سرور. لطفاً دوباره تلاش کنید.'], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// 2) Start Zibal Payment Session (Server-side re-validation of all amounts)
$err_msg = trim((string)($_GET['err'] ?? ''));
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['action'] ?? '') === 'pay') {
    try {
        $raw_code = (string)($_POST['student_code'] ?? '');
        $raw_phone = (string)($_POST['phone'] ?? '');
        $include_books = ((string)($_POST['include_books'] ?? '0') === '1');

        $lookup = qp_lookup_student($pdo, $raw_code, $raw_phone);
        if (empty($lookup['ok'])) {
            $err_msg = (string)($lookup['error'] ?? 'اطلاعات دانش‌آموز یافت نشد.');
        } else {
            $stu = $lookup['student'];
            $books = $lookup['books'];

            $tuition_toman = $stu['is_settled'] ? 0 : (int)$stu['debt'];
            $books_toman = 0;
            $book_pkg_code = null;
            $book_titles = [];

            if ($include_books && is_array($books) && empty($books['already_ordered']) && !empty($books['items'])) {
                $books_toman = (int)$books['total'];
                $book_pkg_code = (string)$books['code'];
                foreach ($books['items'] as $bi) {
                    $book_titles[] = (string)$bi['title'];
                }
            } else {
                $include_books = false;
            }

            $base_toman = $tuition_toman + $books_toman;
            if ($base_toman <= 0) {
                $err_msg = 'مبلغ قابل پرداختی برای این پرونده باقی نمانده است.';
            } else {
                $fee_toman = zibal_calc_gateway_fee_tomans($base_toman);
                $total_toman = $base_toman + $fee_toman;
                $amount_rial = $total_toman * 10;

                $token = qp_generate_token();
                $order_id = 'QP-' . $stu['student_code'] . '-' . time();
                $callback_url = 'https://panel.ghazalify.com/quick-pay-callback.php?t=' . urlencode($token);

                $desc_parts = [];
                if ($tuition_toman > 0) $desc_parts[] = 'شهریه ' . $stu['term_name'];
                if ($include_books) $desc_parts[] = 'کتاب ' . $book_pkg_code;
                $desc = 'پرداخت ' . implode(' و ', $desc_parts) . ' - ' . $stu['full_name'] . ' (' . $stu['student_code'] . ')';

                $pdo->prepare("
                    INSERT INTO zibal_quick_pay_sessions
                    (token, student_code, entered_phone, acc_student_id, term_id, term_label, student_name, level_name, class_type,
                     tuition_toman, include_books, book_package_code, books_json, books_toman, fee_toman, total_toman, amount_rial, status)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')
                ")->execute([
                    $token,
                    $stu['student_code'],
                    $stu['entered_phone'],
                    $stu['acc_student_id'],
                    $stu['term_id'],
                    $stu['term_name'],
                    $stu['full_name'],
                    $stu['level'],
                    $stu['class_type'],
                    $tuition_toman,
                    $include_books ? 1 : 0,
                    $book_pkg_code,
                    $book_titles ? json_encode($book_titles, JSON_UNESCAPED_UNICODE) : null,
                    $books_toman,
                    $fee_toman,
                    $total_toman,
                    $amount_rial,
                ]);
                $sess_id = (int)$pdo->lastInsertId();

                $req = zibal_request($amount_rial, $callback_url, $order_id, $desc, $stu['entered_phone']);
                if (!empty($req['ok']) && (int)($req['result'] ?? 0) === 100 && !empty($req['trackId'])) {
                    $track_id = (int)$req['trackId'];
                    $pdo->prepare("UPDATE zibal_quick_pay_sessions SET track_id = ? WHERE id = ?")
                        ->execute([$track_id, $sess_id]);
                    header('Location: ' . zibal_start_url($track_id));
                    exit;
                } else {
                    $pdo->prepare("UPDATE zibal_quick_pay_sessions SET status = 'failed' WHERE id = ?")
                        ->execute([$sess_id]);
                    $err_msg = 'اتصال به درگاه زیبال ناموفق بود: ' . (!empty($req['result']) ? zibal_result_message((int)$req['result']) : (string)($req['error'] ?? 'لطفاً دوباره تلاش کنید.'));
                }
            }
        }
    } catch (Throwable $e) {
        $err_msg = 'خطا در شروع فرآیند پرداخت. لطفاً لحظاتی دیگر دوباره تلاش کنید.';
    }
}

// Fetch target term label for header (read-only)
$target_term_label = 'Winter 1';
try {
    $acc = accounting_pdo();
    $t = qp_find_target_term($acc);
    if ($t && !empty($t['name'])) {
        $target_term_label = (string)$t['name'];
    }
} catch (Throwable $e) {
    // keep default
}

$prefill_code = qp_norm_digits((string)($_GET['code'] ?? ''));
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#1e2532">
    <title>پرداخت آنلاین شهریه | آکادمی زبان غزال</title>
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
            --bg-surface-soft: rgba(255, 255, 255, 0.045);
            --border-subtle: rgba(255, 255, 255, 0.11);
            --border-strong: rgba(255, 255, 255, 0.18);
            --text-primary: #f8fafc;
            --text-secondary: #cbd5e1;
            --text-muted: #94a3b8;
            --brand-blue: #2563eb;
            --brand-blue-deep: #1938B8;
            --brand-teal: #51B5B2;
            --brand-teal-bg: rgba(81, 181, 178, 0.14);
            --brand-teal-border: rgba(81, 181, 178, 0.36);
            --warn-text: #fde68a;
            --warn-bg: rgba(245, 158, 11, 0.14);
            --err-text: #fecaca;
            --err-bg: rgba(239, 68, 68, 0.16);
            --err-border: rgba(239, 68, 68, 0.38);
            --ok-text: #a7f3d0;
            --ok-bg: rgba(16, 185, 129, 0.15);
            --ok-border: rgba(16, 185, 129, 0.35);
        }

        *, *::before, *::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        html {
            -webkit-tap-highlight-color: transparent;
            overscroll-behavior: none;
        }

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

        .qp-shell {
            width: 100%;
            max-width: 460px;
            display: flex;
            flex-direction: column;
            gap: 16px;
        }

        .qp-card {
            background: var(--bg-card);
            border: 1px solid var(--border-subtle);
            border-radius: 22px;
            box-shadow:
                0 24px 54px rgba(8, 12, 22, 0.42),
                inset 0 1px 0 rgba(255, 255, 255, 0.09);
            padding: 24px 20px;
            position: relative;
        }

        .qp-brand {
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            gap: 10px;
            margin-bottom: 20px;
        }

        .qp-logo-ring {
            width: 72px;
            height: 72px;
            border-radius: 20px;
            background: rgba(255, 255, 255, 0.96);
            padding: 6px;
            box-shadow:
                0 10px 26px rgba(0, 0, 0, 0.25),
                0 0 0 4px rgba(81, 181, 178, 0.2);
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .qp-logo-ring img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            border-radius: 14px;
            display: block;
        }

        .qp-title {
            font-size: 1.25rem;
            font-weight: 800;
            color: var(--text-primary);
            letter-spacing: -0.01em;
        }

        .qp-subtitle {
            font-size: 0.9rem;
            color: var(--text-secondary);
            max-width: 340px;
        }

        .qp-term-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: var(--brand-teal-bg);
            border: 1px solid var(--brand-teal-border);
            color: #99f6e4;
            font-size: 0.82rem;
            font-weight: 700;
            padding: 4px 12px;
            border-radius: 999px;
        }

        /* Step indicator */
        .qp-steps {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 8px;
            margin-bottom: 18px;
        }

        .qp-step-item {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            padding: 8px 10px;
            border-radius: 12px;
            font-size: 0.82rem;
            font-weight: 600;
            background: var(--bg-surface-soft);
            border: 1px solid transparent;
            color: var(--text-muted);
            transition: background-color 200ms var(--ease-out), border-color 200ms var(--ease-out), color 200ms var(--ease-out);
        }

        .qp-step-item.active {
            background: rgba(81, 181, 178, 0.14);
            border-color: var(--brand-teal-border);
            color: var(--text-primary);
        }

        .qp-step-item.done {
            color: #6ee7b7;
            background: rgba(16, 185, 129, 0.1);
            border-color: rgba(16, 185, 129, 0.25);
        }

        .qp-step-num {
            width: 20px;
            height: 20px;
            border-radius: 999px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.75rem;
            font-weight: 800;
            background: rgba(255, 255, 255, 0.1);
            font-variant-numeric: tabular-nums;
        }

        .qp-step-item.active .qp-step-num {
            background: var(--brand-teal);
            color: #0b1220;
        }

        /* Modular panels with interruptible CSS transition */
        .qp-panel {
            transition: opacity 200ms var(--ease-out), transform 200ms var(--ease-out);
        }

        .qp-panel.is-hidden {
            display: none;
        }

        .qp-panel.is-entering {
            opacity: 0;
            transform: scale(0.97);
        }

        /* Form fields */
        .qp-field {
            margin-bottom: 14px;
        }

        .qp-label {
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-size: 0.88rem;
            font-weight: 600;
            color: var(--text-secondary);
            margin-bottom: 6px;
        }

        .qp-label-hint {
            font-size: 0.76rem;
            font-weight: 400;
            color: var(--text-muted);
        }

        .qp-input {
            width: 100%;
            height: 50px;
            padding: 0 14px;
            border-radius: 14px;
            border: 1px solid var(--border-strong);
            background: var(--bg-surface);
            color: var(--text-primary);
            font-family: inherit;
            font-size: 16px; /* >= 16px prevents iOS Safari zoom */
            font-weight: 600;
            direction: ltr;
            text-align: center;
            letter-spacing: 0.04em;
            font-variant-numeric: tabular-nums;
            outline: none;
            transition: border-color 160ms var(--ease-out), box-shadow 160ms var(--ease-out), background-color 160ms var(--ease-out);
        }

        .qp-input::placeholder {
            color: #7c8ba3;
            font-weight: 400;
            letter-spacing: 0;
        }

        .qp-input:focus {
            border-color: var(--brand-teal);
            box-shadow: 0 0 0 3px rgba(81, 181, 178, 0.22);
            background: #36435a;
        }

        /* Buttons */
        .qp-btn {
            width: 100%;
            min-height: 52px;
            border: 0;
            border-radius: 14px;
            font-family: inherit;
            font-size: 1rem;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            touch-action: manipulation;
            user-select: none;
            transition: transform 140ms var(--ease-out), background-color 160ms var(--ease-out), opacity 160ms var(--ease-out);
        }

        .qp-btn:active {
            transform: scale(0.97);
        }

        .qp-btn:disabled {
            opacity: 0.6;
            cursor: not-allowed;
            transform: none;
        }

        .qp-btn-primary {
            background: linear-gradient(135deg, var(--brand-blue), var(--brand-blue-deep));
            color: #ffffff;
            box-shadow: 0 10px 24px rgba(25, 56, 184, 0.36);
        }

        @media (hover: hover) and (pointer: fine) {
            .qp-btn-primary:hover:not(:disabled) {
                background: linear-gradient(135deg, #3b82f6, #1d4ed8);
            }
            .qp-link-btn:hover {
                background: rgba(255, 255, 255, 0.1);
                color: var(--text-primary);
            }
        }

        .qp-link-btn {
            background: var(--bg-surface-soft);
            border: 1px solid var(--border-subtle);
            color: var(--text-secondary);
            font-family: inherit;
            font-size: 0.82rem;
            font-weight: 600;
            padding: 6px 12px;
            border-radius: 10px;
            cursor: pointer;
            touch-action: manipulation;
            user-select: none;
            transition: transform 130ms var(--ease-out), background-color 150ms var(--ease-out), color 150ms var(--ease-out);
        }

        .qp-link-btn:active {
            transform: scale(0.97);
        }

        /* Student Summary Card */
        .qp-student-box {
            background: var(--bg-surface);
            border: 1px solid var(--border-subtle);
            border-radius: 16px;
            padding: 14px 16px;
            margin-bottom: 14px;
        }

        .qp-student-top {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 10px;
        }

        .qp-student-name {
            font-size: 1.08rem;
            font-weight: 800;
            color: var(--text-primary);
            word-break: break-word;
        }

        .qp-meta-row {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
        }

        .qp-chip {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 10px;
            border-radius: 8px;
            font-size: 0.8rem;
            font-weight: 600;
            background: rgba(255, 255, 255, 0.07);
            color: var(--text-secondary);
            font-variant-numeric: tabular-nums;
        }

        .qp-chip-level {
            background: var(--brand-teal-bg);
            color: #99f6e4;
            border: 1px solid var(--brand-teal-border);
        }

        /* Amounts box */
        .qp-summary-box {
            background: var(--bg-surface);
            border: 1px solid var(--border-subtle);
            border-radius: 16px;
            padding: 14px 16px;
            margin-bottom: 14px;
            display: flex;
            flex-direction: column;
            gap: 9px;
        }

        .qp-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            font-size: 0.9rem;
            color: var(--text-secondary);
        }

        .qp-row strong {
            color: var(--text-primary);
            font-variant-numeric: tabular-nums;
        }

        .qp-row.qp-total {
            padding-top: 10px;
            margin-top: 2px;
            border-top: 1px dashed var(--border-strong);
            font-size: 1rem;
            font-weight: 800;
            color: var(--text-primary);
        }

        .qp-row.qp-total strong {
            font-size: 1.12rem;
            color: #6ee7b7;
        }

        /* Gentle optional book add-on */
        .qp-book-card {
            background: rgba(81, 181, 178, 0.08);
            border: 1px solid rgba(81, 181, 178, 0.28);
            border-radius: 16px;
            padding: 14px 15px;
            margin-bottom: 14px;
            transition: border-color 180ms var(--ease-out), background-color 180ms var(--ease-out);
        }

        .qp-book-card.is-checked {
            background: rgba(81, 181, 178, 0.14);
            border-color: rgba(81, 181, 178, 0.55);
        }

        .qp-book-toggle {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            cursor: pointer;
            touch-action: manipulation;
            user-select: none;
            min-height: 44px;
        }

        .qp-book-toggle input {
            position: absolute;
            opacity: 0;
            width: 0;
            height: 0;
        }

        .qp-check-box {
            width: 24px;
            height: 24px;
            min-width: 24px;
            border-radius: 8px;
            border: 2px solid rgba(153, 246, 228, 0.55);
            background: rgba(15, 23, 42, 0.35);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin-top: 2px;
            transition: background-color 160ms var(--ease-out), border-color 160ms var(--ease-out), transform 130ms var(--ease-out);
        }

        .qp-book-toggle:active .qp-check-box {
            transform: scale(0.92);
        }

        .qp-book-toggle input:checked + .qp-check-box {
            background: var(--brand-teal);
            border-color: var(--brand-teal);
            color: #0b1220;
        }

        .qp-check-box svg {
            width: 14px;
            height: 14px;
            opacity: 0;
            transform: scale(0.6);
            transition: opacity 140ms var(--ease-out), transform 140ms var(--ease-out);
        }

        .qp-book-toggle input:checked + .qp-check-box svg {
            opacity: 1;
            transform: scale(1);
        }

        .qp-book-head {
            flex: 1;
            min-width: 0;
        }

        .qp-book-title {
            font-size: 0.92rem;
            font-weight: 700;
            color: var(--text-primary);
            margin-bottom: 3px;
        }

        .qp-book-desc {
            font-size: 0.8rem;
            color: var(--text-secondary);
            line-height: 1.55;
        }

        .qp-book-list {
            margin-top: 12px;
            padding-top: 10px;
            border-top: 1px solid rgba(255, 255, 255, 0.08);
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .qp-book-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            font-size: 0.83rem;
            background: rgba(15, 23, 42, 0.25);
            padding: 8px 10px;
            border-radius: 10px;
        }

        .qp-book-item-name {
            display: flex;
            flex-direction: column;
            gap: 2px;
            min-width: 0;
        }

        .qp-book-item-name bdi {
            color: var(--text-primary);
            font-weight: 600;
            word-break: break-word;
        }

        .qp-book-avail {
            font-size: 0.72rem;
            color: #99f6e4;
        }

        .qp-book-avail.is-48h {
            color: #fde68a;
        }

        .qp-book-price {
            white-space: nowrap;
            font-weight: 700;
            color: var(--text-primary);
            font-variant-numeric: tabular-nums;
        }

        /* Status alerts */
        .qp-banner {
            border-radius: 14px;
            padding: 12px 14px;
            font-size: 0.86rem;
            margin-bottom: 14px;
            display: flex;
            align-items: flex-start;
            gap: 10px;
        }

        .qp-banner-err {
            background: var(--err-bg);
            border: 1px solid var(--err-border);
            color: var(--err-text);
        }

        .qp-banner-ok {
            background: var(--ok-bg);
            border: 1px solid var(--ok-border);
            color: var(--ok-text);
        }

        .qp-note {
            text-align: center;
            font-size: 0.78rem;
            color: var(--text-muted);
            margin-top: 12px;
        }

        /* Footer & Enamad */
        .qp-footer {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 10px;
            text-align: center;
            color: var(--text-muted);
            font-size: 0.78rem;
        }

        .qp-enamad {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: rgba(255, 255, 255, 0.08);
            border: 1px solid var(--border-subtle);
            border-radius: 14px;
            padding: 6px 10px;
        }

        .qp-enamad img {
            max-width: 68px;
            height: auto;
            display: block;
        }

        /* Spinner */
        .qp-spin {
            width: 18px;
            height: 18px;
            border-radius: 999px;
            border: 2px solid rgba(255, 255, 255, 0.35);
            border-top-color: #ffffff;
            animation: qp-rot 0.7s linear infinite;
            display: none;
        }

        .qp-btn.is-loading .qp-spin {
            display: inline-block;
        }

        @keyframes qp-rot {
            to { transform: rotate(360deg); }
        }

        /* Sonner-style Toast */
        .qp-toast-wrap {
            position: fixed;
            top: max(16px, env(safe-area-inset-top));
            left: 50%;
            transform: translateX(-50%);
            z-index: 999;
            width: calc(100% - 32px);
            max-width: 420px;
            pointer-events: none;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .qp-toast {
            pointer-events: auto;
            background: #1a2230;
            color: var(--text-primary);
            border: 1px solid var(--border-strong);
            border-radius: 14px;
            padding: 12px 14px;
            font-size: 0.86rem;
            box-shadow: 0 16px 36px rgba(0, 0, 0, 0.45);
            opacity: 0;
            transform: translateY(-10px) scale(0.97);
            transition: opacity 200ms var(--ease-out), transform 200ms var(--ease-out);
        }

        .qp-toast.show {
            opacity: 1;
            transform: translateY(0) scale(1);
        }

        .qp-toast.err {
            border-color: var(--err-border);
            background: #2b1d24;
            color: var(--err-text);
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: 0.01ms !important;
                transition-duration: 0.01ms !important;
            }
        }
    </style>
</head>
<body>
    <div class="qp-toast-wrap" id="qpToastWrap" aria-live="polite"></div>

    <main class="qp-shell">
        <section class="qp-card">
            <header class="qp-brand">
                <div class="qp-logo-ring">
                    <img src="assets/icons/android-chrome-192x192.png" alt="آکادمی زبان غزال" width="60" height="60">
                </div>
                <span class="qp-term-pill">
                    <span>ثبت‌نام ترم</span>
                    <bdi dir="ltr"><?= htmlspecialchars($target_term_label) ?></bdi>
                </span>
                <h1 class="qp-title">پرداخت آنلاین شهریه آکادمی غزال</h1>
                <p class="qp-subtitle">شماره پرونده و شماره همراه خود را وارد کنید تا مبلغ شهریه نمایش داده شود.</p>
            </header>

            <div class="qp-steps" aria-label="مراحل پرداخت">
                <div class="qp-step-item active" id="stepInd1">
                    <span class="qp-step-num">۱</span>
                    <span>استعلام پرونده</span>
                </div>
                <div class="qp-step-item" id="stepInd2">
                    <span class="qp-step-num">۲</span>
                    <span>تایید و پرداخت</span>
                </div>
            </div>

            <?php if ($err_msg !== ''): ?>
                <div class="qp-banner qp-banner-err" role="alert">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="flex-shrink:0;margin-top:2px">
                        <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
                    </svg>
                    <span><?= htmlspecialchars($err_msg) ?></span>
                </div>
            <?php endif; ?>

            <!-- STEP 1: Modular Lookup Form -->
            <form id="qpStep1" class="qp-panel" novalidate>
                <div class="qp-field">
                    <label class="qp-label" for="qpCode">
                        <span>شماره پرونده دانش‌آموز</span>
                        <span class="qp-label-hint">فقط عدد (مثلاً ۱۸۴۹)</span>
                    </label>
                    <input
                        id="qpCode"
                        name="student_code"
                        type="text"
                        inputmode="numeric"
                        autocomplete="off"
                        autocorrect="off"
                        autocapitalize="none"
                        enterkeyhint="next"
                        class="qp-input"
                        placeholder="مثلاً 1849"
                        value="<?= htmlspecialchars($prefill_code) ?>"
                        required
                    >
                </div>

                <div class="qp-field">
                    <label class="qp-label" for="qpPhone">
                        <span>شماره همراه ولی یا دانش‌آموز</span>
                        <span class="qp-label-hint">برای ارسال پیامک رسید</span>
                    </label>
                    <input
                        id="qpPhone"
                        name="phone"
                        type="tel"
                        inputmode="tel"
                        autocomplete="tel"
                        enterkeyhint="go"
                        class="qp-input"
                        placeholder="09123456789"
                        required
                    >
                </div>

                <button type="submit" class="qp-btn qp-btn-primary" id="qpLookupBtn">
                    <span class="qp-spin" aria-hidden="true"></span>
                    <span id="qpLookupLabel">استعلام و مشاهده شهریه</span>
                </button>

                <p class="qp-note">اطلاعات پرونده به صورت لحظه‌ای از سیستم حسابداری آموزشگاه دریافت می‌شود.</p>
            </form>

            <!-- STEP 2: Confirmation, Optional Books, and Zibal Checkout -->
            <form id="qpStep2" class="qp-panel is-hidden" method="POST" action="quick-pay.php">
                <input type="hidden" name="action" value="pay">
                <input type="hidden" name="student_code" id="payCode" value="">
                <input type="hidden" name="phone" id="payPhone" value="">
                <input type="hidden" name="include_books" id="payIncludeBooks" value="0">

                <div class="qp-student-box">
                    <div class="qp-student-top">
                        <div>
                            <div class="qp-student-name" id="stName">—</div>
                        </div>
                        <button type="button" class="qp-link-btn" id="qpBackBtn">تغییر پرونده</button>
                    </div>
                    <div class="qp-meta-row">
                        <span class="qp-chip">پرونده: <bdi dir="ltr" id="stCode">—</bdi></span>
                        <span class="qp-chip qp-chip-level">سطح: <bdi dir="ltr" id="stLevel">—</bdi></span>
                        <span class="qp-chip">ترم: <bdi dir="ltr" id="stTerm">—</bdi></span>
                        <span class="qp-chip" id="stClassWrap" style="display:none"><span id="stClass"></span></span>
                    </div>
                </div>

                <div id="stSettledBanner" class="qp-banner qp-banner-ok" style="display:none">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="flex-shrink:0;margin-top:2px">
                        <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>
                    </svg>
                    <span>شهریهٔ این ترم قبلاً به صورت کامل تسویه شده است.</span>
                </div>

                <!-- Gentle Optional Book Package Card -->
                <div id="qpBookCard" class="qp-book-card" style="display:none">
                    <label class="qp-book-toggle" for="qpBookCheck">
                        <input type="checkbox" id="qpBookCheck">
                        <span class="qp-check-box" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round">
                                <polyline points="20 6 9 17 4 12"/>
                            </svg>
                        </span>
                        <span class="qp-book-head">
                            <div class="qp-book-title">در صورت نیاز به کتاب‌های این ترم (اختیاری)</div>
                            <div class="qp-book-desc" id="qpBookDesc">
                                اگر هنوز کتاب‌های این سطح را تهیه نکرده‌اید، با زدن این تیک هزینهٔ کتاب به پرداخت شما اضافه می‌شود و کد تحویل دریافت می‌کنید.
                            </div>
                        </span>
                    </label>
                    <div class="qp-book-list" id="qpBookList"></div>
                </div>

                <!-- Payment Summary -->
                <div class="qp-summary-box" id="qpSummaryBox">
                    <div class="qp-row" id="rowTotalTuition">
                        <span>شهریه کل ترم</span>
                        <strong id="valTotalTuition">۰ تومان</strong>
                    </div>
                    <div class="qp-row" id="rowPaidSoFar" style="display:none">
                        <span>پرداخت‌شده تا کنون</span>
                        <strong id="valPaidSoFar" style="color:#6ee7b7">۰ تومان</strong>
                    </div>
                    <div class="qp-row" id="rowTuitionDue">
                        <span>شهریه قابل پرداخت</span>
                        <strong id="valTuitionDue">۰ تومان</strong>
                    </div>
                    <div class="qp-row" id="rowBooksCost" style="display:none">
                        <span>بسته کتاب‌های ترم</span>
                        <strong id="valBooksCost" style="color:#99f6e4">۰ تومان</strong>
                    </div>
                    <div class="qp-row" id="rowFee">
                        <span>کارمزد درگاه بانکی زیبال</span>
                        <strong id="valFee">۰ تومان</strong>
                    </div>
                    <div class="qp-row qp-total">
                        <span>جمع کل قابل پرداخت</span>
                        <strong id="valGrandTotal">۰ تومان</strong>
                    </div>
                </div>

                <button type="submit" class="qp-btn qp-btn-primary" id="qpPayBtn">
                    <span class="qp-spin" aria-hidden="true"></span>
                    <span id="qpPayLabel">پرداخت آنلاین از طریق درگاه زیبال</span>
                </button>

                <p class="qp-note">پس از پرداخت موفق، پیامک تایید (و در صورت انتخاب کتاب، کد ۵ رقمی تحویل) به <bdi dir="ltr" id="stPhoneNote"></bdi> ارسال می‌شود.</p>
            </form>
        </section>

        <footer class="qp-footer">
            <div class="qp-enamad">
                <a referrerpolicy='origin' target='_blank' href='https://trustseal.enamad.ir/?id=8842565&Code=7BrEDINQlUOr2TWgJmVsDwTALYmy7Acv'><img referrerpolicy='origin' src='https://trustseal.enamad.ir/logo.aspx?id=8842565&Code=7BrEDINQlUOr2TWgJmVsDwTALYmy7Acv' alt='' style='cursor:pointer' code='7BrEDINQlUOr2TWgJmVsDwTALYmy7Acv'></a>
            </div>
            <div>آکادمی زبان غزال · پرداخت امن از طریق درگاه رسمی زیبال</div>
        </footer>
    </main>

    <script>
    (function () {
        var step1 = document.getElementById('qpStep1');
        var step2 = document.getElementById('qpStep2');
        var stepInd1 = document.getElementById('stepInd1');
        var stepInd2 = document.getElementById('stepInd2');
        var codeInput = document.getElementById('qpCode');
        var phoneInput = document.getElementById('qpPhone');
        var lookupBtn = document.getElementById('qpLookupBtn');
        var lookupLabel = document.getElementById('qpLookupLabel');
        var backBtn = document.getElementById('qpBackBtn');
        var bookCard = document.getElementById('qpBookCard');
        var bookCheck = document.getElementById('qpBookCheck');
        var bookList = document.getElementById('qpBookList');
        var bookDesc = document.getElementById('qpBookDesc');
        var payBtn = document.getElementById('qpPayBtn');
        var payLabel = document.getElementById('qpPayLabel');
        var toastWrap = document.getElementById('qpToastWrap');

        var currentData = null;

        function toEnDigits(str) {
            return String(str || '')
                .replace(/[۰-۹]/g, function (d) { return String('۰۱۲۳۴۵۶۷۸۹'.indexOf(d)); })
                .replace(/[٠-٩]/g, function (d) { return String('٠١٢٣٤٥٦٧٨٩'.indexOf(d)); });
        }

        function fmtToman(n) {
            var num = Math.max(0, Math.round(Number(n) || 0));
            return num.toLocaleString('fa-IR') + ' تومان';
        }

        function calcGatewayFee(baseTomans) {
            if (baseTomans <= 0) return 0;
            var gross = Math.ceil(baseTomans / 0.99);
            var fee = gross - baseTomans;
            if (fee < 2000) fee = 2000;
            if (fee > 20000) fee = 20000;
            return fee;
        }

        function showToast(msg, isErr) {
            var el = document.createElement('div');
            el.className = 'qp-toast' + (isErr ? ' err' : '');
            el.textContent = msg;
            toastWrap.appendChild(el);
            requestAnimationFrame(function () {
                el.classList.add('show');
            });
            setTimeout(function () {
                el.classList.remove('show');
                setTimeout(function () { el.remove(); }, 220);
            }, 3800);
        }

        function switchPanel(showEl, hideEl, stepNum) {
            hideEl.classList.add('is-hidden');
            showEl.classList.remove('is-hidden');
            showEl.classList.add('is-entering');
            requestAnimationFrame(function () {
                showEl.classList.remove('is-entering');
            });
            if (stepNum === 2) {
                stepInd1.classList.remove('active');
                stepInd1.classList.add('done');
                stepInd2.classList.add('active');
            } else {
                stepInd2.classList.remove('active');
                stepInd1.classList.remove('done');
                stepInd1.classList.add('active');
            }
        }

        function updateTotals() {
            if (!currentData) return;
            var s = currentData.student;
            var b = currentData.books;
            var tuitionDue = s.is_settled ? 0 : (Number(s.debt) || 0);
            var includeBooks = !!(bookCheck && bookCheck.checked && b && !b.already_ordered && b.total > 0);
            var booksTotal = includeBooks ? (Number(b.total) || 0) : 0;

            document.getElementById('payIncludeBooks').value = includeBooks ? '1' : '0';
            bookCard.classList.toggle('is-checked', includeBooks);

            var baseTotal = tuitionDue + booksTotal;
            var fee = calcGatewayFee(baseTotal);
            var grand = baseTotal + fee;

            document.getElementById('rowBooksCost').style.display = includeBooks ? 'flex' : 'none';
            document.getElementById('valBooksCost').textContent = fmtToman(booksTotal);
            document.getElementById('rowFee').style.display = baseTotal > 0 ? 'flex' : 'none';
            document.getElementById('valFee').textContent = fmtToman(fee);
            document.getElementById('valGrandTotal').textContent = fmtToman(grand);

            if (baseTotal <= 0) {
                payBtn.disabled = true;
                payLabel.textContent = 'مبلغی برای پرداخت باقی نمانده است';
            } else {
                payBtn.disabled = false;
                payLabel.textContent = 'پرداخت ' + fmtToman(grand) + ' از طریق درگاه زیبال';
            }
        }

        function renderStep2(data) {
            currentData = data;
            var s = data.student;
            var b = data.books;

            document.getElementById('payCode').value = s.student_code;
            document.getElementById('payPhone').value = s.entered_phone;
            document.getElementById('stName').textContent = s.full_name || 'دانش‌آموز';
            document.getElementById('stCode').textContent = s.student_code;
            document.getElementById('stLevel').textContent = s.level || '—';
            document.getElementById('stTerm').textContent = s.term_name || 'Winter 1';
            document.getElementById('stPhoneNote').textContent = s.entered_phone;

            var clsWrap = document.getElementById('stClassWrap');
            if (s.class_type) {
                document.getElementById('stClass').textContent = s.class_type;
                clsWrap.style.display = 'inline-flex';
            } else {
                clsWrap.style.display = 'none';
            }

            document.getElementById('stSettledBanner').style.display = s.is_settled ? 'flex' : 'none';
            document.getElementById('valTotalTuition').textContent = fmtToman(s.total_payable);
            document.getElementById('rowPaidSoFar').style.display = (s.amount_paid > 0 && !s.is_settled) ? 'flex' : 'none';
            document.getElementById('valPaidSoFar').textContent = fmtToman(s.amount_paid);
            document.getElementById('valTuitionDue').textContent = fmtToman(s.is_settled ? 0 : s.debt);

            // Book add-on rendering
            bookCheck.checked = false;
            bookList.innerHTML = '';
            if (b && !b.already_ordered && b.items && b.items.length > 0 && b.total > 0) {
                bookDesc.textContent = 'اگر هنوز کتاب‌های سطح ' + (s.level || b.code) + ' را تهیه نکرده‌اید، می‌توانید با زدن این تیک هزینهٔ کتاب را هم‌زمان اضافه کنید و کد تحویل بگیرید.';
                b.items.forEach(function (it) {
                    var row = document.createElement('div');
                    row.className = 'qp-book-item';

                    var left = document.createElement('div');
                    left.className = 'qp-book-item-name';
                    var bdi = document.createElement('bdi');
                    bdi.dir = 'ltr';
                    bdi.textContent = it.title;
                    var av = document.createElement('span');
                    av.className = 'qp-book-avail' + (it.in_stock ? '' : ' is-48h');
                    av.textContent = it.availability_label;
                    left.appendChild(bdi);
                    left.appendChild(av);

                    var pr = document.createElement('span');
                    pr.className = 'qp-book-price';
                    pr.textContent = fmtToman(it.sell_price);

                    row.appendChild(left);
                    row.appendChild(pr);
                    bookList.appendChild(row);
                });
                bookCard.style.display = 'block';
            } else {
                bookCard.style.display = 'none';
            }

            updateTotals();
            switchPanel(step2, step1, 2);
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        bookCheck.addEventListener('change', updateTotals);

        backBtn.addEventListener('click', function () {
            switchPanel(step1, step2, 1);
            codeInput.focus();
        });

        codeInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                phoneInput.focus();
            }
        });

        step1.addEventListener('submit', function (e) {
            e.preventDefault();
            var code = toEnDigits(codeInput.value).replace(/\s+/g, '');
            var phone = toEnDigits(phoneInput.value).replace(/\D+/g, '');
            if (code.length < 2) {
                showToast('لطفاً شماره پرونده را وارد کنید.', true);
                codeInput.focus();
                return;
            }
            if (phone.length < 10) {
                showToast('لطفاً شماره همراه ۱۱ رقمی معتبر وارد کنید.', true);
                phoneInput.focus();
                return;
            }

            lookupBtn.disabled = true;
            lookupBtn.classList.add('is-loading');
            lookupLabel.textContent = 'در حال استعلام پرونده...';

            var fd = new FormData();
            fd.append('action', 'lookup');
            fd.append('student_code', code);
            fd.append('phone', phone);

            fetch('quick-pay.php', { method: 'POST', body: fd })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (!data || !data.ok) {
                        showToast((data && data.error) ? data.error : 'پرونده‌ای با این شماره یافت نشد.', true);
                        return;
                    }
                    renderStep2(data);
                })
                .catch(function () {
                    showToast('خطا در اتصال به سرور. لطفاً دوباره تلاش کنید.', true);
                })
                .finally(function () {
                    lookupBtn.disabled = false;
                    lookupBtn.classList.remove('is-loading');
                    lookupLabel.textContent = 'استعلام و مشاهده شهریه';
                });
        });

        step2.addEventListener('submit', function () {
            payBtn.disabled = true;
            payBtn.classList.add('is-loading');
            payLabel.textContent = 'در حال انتقال به درگاه زیبال...';
        });
    })();
    </script>
</body>
</html>
