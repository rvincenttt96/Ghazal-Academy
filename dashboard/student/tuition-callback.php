<?php
/**
 * Zibal IPG Callback Handler (GET)
 * URL: https://panel.ghazalify.com/dashboard/student/tuition-callback.php
 * Query params from Zibal: ?trackId=...&success=1&status=2&orderId=...
 *
 * Security & Accounting Integrity:
 *   - Locks zibal_payments row with SELECT ... FOR UPDATE (idempotent, zero double-credit!)
 *   - Only applies to ghazali1_Acc AFTER Zibal POST /v1/verify returns:
 *       result in (100, 201) AND status === 1 AND amount === amount_rial
 *   - If cancelled or failed, NEVER modifies ghazali1_Acc!
 */

$title = 'نتیجه پرداخت آنلاین';
$current_page = 'tuition.php';
require_once 'layout.php';
require_once '../../includes/accounting.php';
require_once '../../includes/zibal.php';

zibal_ensure_schema($pdo);

$track_id = isset($_GET['trackId']) ? (int)preg_replace('/\D/', '', (string)$_GET['trackId']) : 0;
$success = (string)($_GET['success'] ?? '0');
$cb_status = isset($_GET['status']) ? (int)$_GET['status'] : -2;
$order_id = trim((string)($_GET['orderId'] ?? ''));

$view = [
    'ok' => false,
    'title' => 'تراکنش ناموفق',
    'message' => 'اطلاعات بازگشتی از درگاه پرداخت نامعتبر است.',
    'tx' => null,
    'ref_number' => '',
    'card_number' => '',
    'amount_toman' => 0,
    'new_debt' => null,
    'already_verified' => false,
];

if ($track_id > 0) {
    try {
        $pdo->beginTransaction();
        $st = $pdo->prepare("SELECT * FROM zibal_payments WHERE track_id = ? AND user_id = ? LIMIT 1 FOR UPDATE");
        $st->execute([$track_id, (int)$user_id]);
        $tx = $st->fetch(PDO::FETCH_ASSOC);

        if (!$tx) {
            $pdo->rollBack();
            $view['message'] = 'تراکنش با این شناسه پیگیری برای حساب کاربری شما یافت نشد.';
        } elseif ((int)$tx['applied_to_acc'] === 1 && $tx['status'] === 'verified') {
            // Already verified & applied to accounting — 100% idempotent!
            $pdo->commit();
            $view['ok'] = true;
            $view['already_verified'] = true;
            $view['title'] = 'پرداخت شما با موفقیت ثبت شده است';
            $view['message'] = 'این تراکنش قبلاً تایید و در سیستم حسابداری آموزشگاه ثبت شده است.';
            $view['tx'] = $tx;
            $view['ref_number'] = (string)($tx['ref_number'] ?? '');
            $view['card_number'] = (string)($tx['card_number'] ?? '');
            $view['amount_toman'] = (int)$tx['amount_toman'];
            try {
                $ust = $pdo->prepare("SELECT id, full_name, username, phone FROM users WHERE id = ? LIMIT 1");
                $ust->execute([(int)$user_id]);
                $panel_user = $ust->fetch(PDO::FETCH_ASSOC) ?: ['full_name' => $display_name, 'username' => $username, 'phone' => ''];
                zibal_send_payment_thanks_sms($pdo, [
                    'phone' => (string)($panel_user['phone'] ?? ''),
                    'user_id' => (int)$user_id,
                    'student_code' => (string)($tx['student_code'] ?? ''),
                    'name' => trim((string)($panel_user['full_name'] ?? '')),
                    'amount_toman' => (int)$tx['amount_toman'],
                    'title' => (($tx['payment_type'] ?? '') === 'term_registration') ? 'ثبت‌نام ترم جدید' : 'شهریه',
                    'ref_number' => (string)($tx['ref_number'] ?? $track_id),
                    'track_id' => (string)$track_id,
                ]);
            } catch (Throwable $se) {
                // non-blocking
            }
        } elseif ($success !== '1') {
            $reason = zibal_status_message($cb_status);
            $pdo->prepare("UPDATE zibal_payments SET status = 'cancelled', zibal_status = ?, error_message = ? WHERE id = ?")
                ->execute([$cb_status, mb_substr($reason, 0, 250, 'UTF-8'), (int)$tx['id']]);
            $pdo->commit();
            $view['title'] = 'پرداخت انجام نشد';
            $view['message'] = $reason . ' (هیچ مبلغی از حساب شما کسر نشده است؛ در صورت کسر وجه، ظرف ۷۲ ساعت توسط بانک به حساب شما بازمی‌گردد.)';
            $view['tx'] = $tx;
        } else {
            // Verify with Zibal POST /v1/verify
            $verify = zibal_verify($track_id);
            if (empty($verify['ok'])) {
                $err = (string)($verify['error'] ?? 'خطا در تایید تراکنش با سرور زیبال.');
                $pdo->prepare("UPDATE zibal_payments SET error_message = ? WHERE id = ?")
                    ->execute([mb_substr($err, 0, 250, 'UTF-8'), (int)$tx['id']]);
                $pdo->commit();
                $view['title'] = 'خطا در تایید پرداخت';
                $view['message'] = $err . ' لطفاً شماره پیگیری ' . $track_id . ' را نزد خود نگه دارید و به دفتر آموزشگاه اطلاع دهید.';
                $view['tx'] = $tx;
            } else {
                $v_result = (int)($verify['result'] ?? 0);
                $v_status = (int)($verify['status'] ?? 0);
                $v_amount = (int)($verify['amount'] ?? 0);
                $v_ref = (string)($verify['refNumber'] ?? '');
                $v_card = (string)($verify['cardNumber'] ?? '');
                $v_paid_at = (string)($verify['paidAt'] ?? '');

                $is_valid_result = ($v_result === 100 || $v_result === 201);
                $is_valid_status = ($v_status === 1);
                $is_valid_amount = zibal_amount_matches($v_amount, (int)$tx['amount_rial']);

                if ($is_valid_result && $is_valid_status && $is_valid_amount) {
                    // Fetch panel user info for accounting sync
                    $ust = $pdo->prepare("SELECT id, full_name, username, phone FROM users WHERE id = ? LIMIT 1");
                    $ust->execute([(int)$user_id]);
                    $panel_user = $ust->fetch(PDO::FETCH_ASSOC) ?: ['full_name' => $display_name, 'username' => $username, 'phone' => ''];

                    $apply = zibal_apply_payment_to_accounting($tx, $panel_user, $v_ref !== '' ? $v_ref : (string)$track_id, false);

                    if ($apply['ok']) {
                        $pdo->prepare("
                            UPDATE zibal_payments
                            SET status = 'verified',
                                zibal_result = ?,
                                zibal_status = ?,
                                ref_number = ?,
                                card_number = ?,
                                paid_at = ?,
                                applied_to_acc = 1,
                                acc_student_id = ?,
                                acc_receipt_id = ?,
                                error_message = NULL
                            WHERE id = ?
                        ")->execute([
                            $v_result,
                            $v_status,
                            $v_ref,
                            $v_card,
                            $v_paid_at,
                            (int)$apply['acc_student_id'],
                            (int)$apply['acc_receipt_id'],
                            (int)$tx['id'],
                        ]);
                        $pdo->commit();

                        // R14: Send thank-you SMS AFTER commit so Faraz timeout never holds DB locks
                        try {
                            zibal_send_payment_thanks_sms($pdo, [
                                'phone' => (string)($panel_user['phone'] ?? ''),
                                'user_id' => (int)$user_id,
                                'student_code' => (string)($tx['student_code'] ?? ''),
                                'name' => trim((string)($panel_user['full_name'] ?? '')),
                                'amount_toman' => (int)$tx['amount_toman'],
                                'title' => (($tx['payment_type'] ?? '') === 'term_registration') ? 'ثبت‌نام ترم جدید' : 'شهریه',
                                'ref_number' => $v_ref !== '' ? $v_ref : (string)$track_id,
                                'track_id' => (string)$track_id,
                            ]);
                        } catch (Throwable $se) {
                            // non-blocking
                        }

                        $view['ok'] = true;
                        $view['title'] = 'پرداخت با موفقیت انجام و ثبت شد';
                        $view['message'] = 'مبلغ پرداختی شما تایید شد و به صورت خودکار در سیستم حسابداری آموزشگاه ثبت گردید.';
                        $view['tx'] = $tx;
                        $view['ref_number'] = $v_ref;
                        $view['card_number'] = $v_card;
                        $view['amount_toman'] = (int)$tx['amount_toman'];
                        $view['new_debt'] = (int)$apply['new_debt'];
                    } else {
                        // Verified on Zibal, but local Acc DB write failed — log clearly without losing verification!
                        $pdo->prepare("
                            UPDATE zibal_payments
                            SET status = 'verified',
                                zibal_result = ?,
                                zibal_status = ?,
                                ref_number = ?,
                                card_number = ?,
                                paid_at = ?,
                                applied_to_acc = 0,
                                error_message = ?
                            WHERE id = ?
                        ")->execute([
                            $v_result,
                            $v_status,
                            $v_ref,
                            $v_card,
                            $v_paid_at,
                            mb_substr('Acc apply error: ' . $apply['error'], 0, 250, 'UTF-8'),
                            (int)$tx['id'],
                        ]);
                        $pdo->commit();

                        $view['ok'] = true;
                        $view['title'] = 'پرداخت شما توسط بانک تایید شد';
                        $view['message'] = 'پرداخت شما با موفقیت انجام شد اما در ثبت خودکار حسابداری خطایی رخ داد. لطفاً کد رهگیری زیر را به دفتر آموزشگاه ارائه دهید تا بلافاصله ثبت شود.';
                        $view['tx'] = $tx;
                        $view['ref_number'] = $v_ref;
                        $view['card_number'] = $v_card;
                        $view['amount_toman'] = (int)$tx['amount_toman'];
                    }
                } else {
                    $err_reason = !$is_valid_result
                        ? zibal_result_message($v_result)
                        : (!$is_valid_amount ? 'مبلغ تایید شده با مبلغ سفارش مطابقت ندارد.' : zibal_status_message($v_status));
                    $pdo->prepare("
                        UPDATE zibal_payments
                        SET status = 'failed',
                            zibal_result = ?,
                            zibal_status = ?,
                            error_message = ?
                        WHERE id = ?
                    ")->execute([
                        $v_result,
                        $v_status,
                        mb_substr($err_reason, 0, 250, 'UTF-8'),
                        (int)$tx['id'],
                    ]);
                    $pdo->commit();
                    $view['title'] = 'تایید تراکنش ناموفق بود';
                    $view['message'] = $err_reason;
                    $view['tx'] = $tx;
                }
            }
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if (function_exists('ghazal_error_report')) {
            ghazal_error_report('ZIBAL-CALLBACK', 'خطا در صفحه بازگشت زیبال', $e->getMessage());
        }
        $view['message'] = 'خطای غیرمنتظره در پردازش نتیجه پرداخت رخ داد. لطفاً شماره پیگیری ' . $track_id . ' را ذخیره کرده و با آموزشگاه تماس بگیرید.';
    }
}
?>

<style>
.zibal-receipt-wrap {
    max-width: 600px;
    margin: 18px auto;
}
.zibal-receipt-card {
    background: #0f172a;
    border: 1px solid rgba(255, 255, 255, 0.08);
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.07), 0 14px 32px rgba(0, 0, 0, 0.34);
    border-radius: 22px;
    padding: 26px 20px;
    color: #f8fafc;
    text-align: center;
}
.zibal-status-icon {
    width: 68px;
    height: 68px;
    border-radius: 50%;
    margin: 0 auto 16px;
    display: flex;
    align-items: center;
    justify-content: center;
}
.zibal-status-icon.is-ok {
    background: rgba(16, 185, 129, 0.16);
    border: 2px solid rgba(52, 211, 153, 0.55);
    color: #34d399;
}
.zibal-status-icon.is-fail {
    background: rgba(225, 29, 72, 0.16);
    border: 2px solid rgba(251, 113, 133, 0.55);
    color: #fb7185;
}
.zibal-receipt-rows {
    margin: 20px 0;
    background: #0b0f19;
    border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: 14px;
    padding: 12px 16px;
    text-align: right;
    font-variant-numeric: tabular-nums;
}
.zibal-receipt-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 6px 12px;
    padding: 10px 0;
    border-bottom: 1px solid rgba(255, 255, 255, 0.07);
    font-size: 0.9rem;
}
.zibal-receipt-row:last-child {
    border-bottom: none;
}
.zibal-receipt-label {
    color: #94a3b8;
}
.zibal-receipt-val {
    font-weight: 700;
    color: #f8fafc;
}
.zibal-cb-actions {
    display: flex;
    gap: 10px;
    justify-content: center;
    flex-wrap: wrap;
    margin-top: 18px;
}
.zibal-cb-actions .btn {
    min-height: 44px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 12px;
    font-weight: 700;
}
</style>

<div class="zibal-receipt-wrap">
    <div class="zibal-receipt-card">
        <div class="zibal-status-icon <?= $view['ok'] ? 'is-ok' : 'is-fail' ?>" aria-hidden="true">
            <?php if ($view['ok']): ?>
                <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
            <?php else: ?>
                <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            <?php endif; ?>
        </div>
        <h4 class="mb-2"><?= htmlspecialchars($view['title'], ENT_QUOTES, 'UTF-8') ?></h4>
        <p class="mb-3" style="color: #cbd5e1; line-height: 1.8;">
            <?= htmlspecialchars($view['message'], ENT_QUOTES, 'UTF-8') ?>
        </p>

        <?php if ($view['tx']): ?>
            <div class="zibal-receipt-rows">
                <div class="zibal-receipt-row">
                    <span class="zibal-receipt-label">مبلغ پرداختی</span>
                    <span class="zibal-receipt-val"><?= htmlspecialchars(zibal_format_toman((int)$view['tx']['amount_toman']), ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <div class="zibal-receipt-row">
                    <span class="zibal-receipt-label">شناسه پیگیری درگاه</span>
                    <span class="zibal-receipt-val"><bdi dir="ltr"><?= htmlspecialchars((string)$track_id, ENT_QUOTES, 'UTF-8') ?></bdi></span>
                </div>
                <?php if ($view['ref_number'] !== ''): ?>
                    <div class="zibal-receipt-row">
                        <span class="zibal-receipt-label">شماره مرجع بانکی</span>
                        <span class="zibal-receipt-val"><bdi dir="ltr"><?= htmlspecialchars($view['ref_number'], ENT_QUOTES, 'UTF-8') ?></bdi></span>
                    </div>
                <?php endif; ?>
                <?php if ($view['card_number'] !== ''): ?>
                    <div class="zibal-receipt-row">
                        <span class="zibal-receipt-label">شماره کارت</span>
                        <span class="zibal-receipt-val"><bdi dir="ltr"><?= htmlspecialchars($view['card_number'], ENT_QUOTES, 'UTF-8') ?></bdi></span>
                    </div>
                <?php endif; ?>
                <?php if ($view['new_debt'] !== null): ?>
                    <div class="zibal-receipt-row">
                        <span class="zibal-receipt-label">مانده بدهی جدید</span>
                        <span class="zibal-receipt-val" style="color: <?= $view['new_debt'] <= 0 ? '#34d399' : '#fbbf24' ?>;">
                            <?= $view['new_debt'] <= 0 ? 'تسویه کامل (۰ تومان)' : htmlspecialchars(zibal_format_toman($view['new_debt']), ENT_QUOTES, 'UTF-8') ?>
                        </span>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="zibal-cb-actions">
            <a href="tuition.php" class="btn btn-primary px-4">بازگشت به صفحه ثبت‌نام و شهریه</a>
            <a href="index.php" class="btn btn-outline-light px-4">داشبورد</a>
        </div>
    </div>
</div>

<?php require_once 'layout-end.php'; ?>
