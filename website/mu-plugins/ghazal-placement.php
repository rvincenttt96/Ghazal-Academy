<?php
/**
 * Plugin Name: Ghazal Placement Test & Zibal Gateway
 * Description: Modern, friendly placement test booking form with Zibal payment (250,000 Toman) and WP Admin dashboard for Ghazal Academy.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;

define('GHAZAL_PLACEMENT_FEE_TOMAN', 250000);

function ghazal_placement_table_name() {
    global $wpdb;
    return $wpdb->prefix . 'ghazal_placement_orders';
}

function ghazal_placement_ensure_table() {
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    global $wpdb;
    $table = ghazal_placement_table_name();
    $charset = $wpdb->get_charset_collate();
    $wpdb->query("
        CREATE TABLE IF NOT EXISTS `$table` (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            full_name VARCHAR(160) NOT NULL,
            phone VARCHAR(32) NOT NULL,
            language VARCHAR(40) NOT NULL DEFAULT 'انگلیسی',
            age_group VARCHAR(60) NOT NULL DEFAULT 'بزرگسال (۱۷ سال به بالا)',
            mode VARCHAR(40) NOT NULL DEFAULT 'حضوری در شهرری',
            preferred_time VARCHAR(60) NOT NULL DEFAULT 'بعدازظهر',
            note TEXT NULL,
            amount_toman INT UNSIGNED NOT NULL DEFAULT 250000,
            track_id VARCHAR(64) NULL,
            ref_number VARCHAR(64) NULL,
            card_number VARCHAR(32) NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            created_at DATETIME NOT NULL,
            paid_at DATETIME NULL,
            PRIMARY KEY (id),
            KEY idx_status (status),
            KEY idx_track (track_id)
        ) $charset;
    ");
}

function ghazal_placement_zibal_merchant() {
    $m = trim((string) get_option('ghazal_zibal_merchant', ''));
    if ($m !== '') {
        return $m;
    }
    $secret_file = WP_CONTENT_DIR . '/ghazal-zibal-secret.php';
    if (is_file($secret_file)) {
        $cfg = include $secret_file;
        if (is_array($cfg) && !empty($cfg['merchant'])) {
            return trim((string) $cfg['merchant']);
        }
    }
    return '';
}

function ghazal_placement_zibal_post($endpoint, array $payload) {
    $ch = curl_init('https://gateway.zibal.ir/v1/' . ltrim($endpoint, '/'));
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Accept: application/json',
        ],
    ]);
    $raw = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);
    if ($raw === false || $err !== '') {
        return ['ok' => false, 'error' => 'خطا در ارتباط با درگاه زیبال: ' . $err];
    }
    $dec = json_decode((string) $raw, true);
    if (!is_array($dec)) {
        return ['ok' => false, 'error' => 'پاسخ نامعتبر از درگاه زیبال دریافت شد.'];
    }
    return ['ok' => true, 'data' => $dec];
}

function ghazal_placement_norm_phone($raw) {
    $d = strtr((string) $raw, [
        '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9',
        '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9',
    ]);
    $d = preg_replace('/\D+/', '', $d);
    if (strpos($d, '98') === 0 && strlen($d) === 12) {
        $d = '0' . substr($d, 2);
    }
    if (strlen($d) === 10 && $d[0] === '9') {
        $d = '0' . $d;
    }
    return $d;
}

// Handle POST form submission + Zibal callback before headers are sent
add_action('template_redirect', static function () {
    if (is_admin()) {
        return;
    }
    $GLOBALS['gz_placement_flash'] = null;

    // 1. Handle Zibal callback
    if (!empty($_GET['gz_placement_cb']) && !empty($_GET['oid'])) {
        ghazal_placement_ensure_table();
        global $wpdb;
        $table = ghazal_placement_table_name();
        $oid = (int) $_GET['oid'];
        $track_id = preg_replace('/\D+/', '', (string) ($_GET['trackId'] ?? ''));
        $success = (string) ($_GET['success'] ?? '0');

        $order = $wpdb->get_row($wpdb->prepare("SELECT * FROM `$table` WHERE id = %d LIMIT 1", $oid), ARRAY_A);
        if (!$order) {
            $GLOBALS['gz_placement_flash'] = ['type' => 'error', 'msg' => 'سفارش مورد نظر پیدا نشد. لطفاً دوباره تلاش کنید.'];
            return;
        }
        if ($order['status'] === 'paid') {
            $GLOBALS['gz_placement_flash'] = ['type' => 'success', 'order' => $order];
            return;
        }
        if ($success !== '1' || $track_id === '') {
            $wpdb->update($table, ['status' => 'failed'], ['id' => $oid]);
            $GLOBALS['gz_placement_flash'] = ['type' => 'error', 'msg' => 'پرداخت تکمیل نشد یا توسط شما لغو شد. هر زمان آماده بودید می‌توانید دوباره اقدام کنید.'];
            return;
        }

        $merchant = ghazal_placement_zibal_merchant();
        $ver = ghazal_placement_zibal_post('verify', [
            'merchant' => $merchant,
            'trackId' => (int) $track_id,
        ]);
        $vdata = $ver['data'] ?? [];
        $vcode = (int) ($vdata['result'] ?? 0);

        if (!empty($ver['ok']) && in_array($vcode, [100, 201], true)) {
            $ref = (string) ($vdata['refNumber'] ?? $track_id);
            $card = (string) ($vdata['cardNumber'] ?? '');
            $wpdb->update($table, [
                'status' => 'paid',
                'track_id' => $track_id,
                'ref_number' => $ref,
                'card_number' => $card,
                'paid_at' => current_time('mysql'),
            ], ['id' => $oid]);
            $order = $wpdb->get_row($wpdb->prepare("SELECT * FROM `$table` WHERE id = %d LIMIT 1", $oid), ARRAY_A);

            // Notify admin by email
            $admin_email = get_option('admin_email');
            if ($admin_email) {
                $subj = 'ثبت‌نام تعیین سطح جدید (پرداخت‌شده) — ' . $order['full_name'];
                $body = "درخواست تعیین سطح جدید با پرداخت موفق زیبال ثبت شد:\n\n"
                    . "نام و نام خانوادگی: {$order['full_name']}\n"
                    . "شماره تماس: {$order['phone']}\n"
                    . "زبان: {$order['language']}\n"
                    . "رده سنی: {$order['age_group']}\n"
                    . "نحوه برگزاری: {$order['mode']}\n"
                    . "زمان پیشنهادی: {$order['preferred_time']}\n"
                    . "توضیحات: {$order['note']}\n"
                    . "مبلغ پرداختی: " . number_format((int) $order['amount_toman']) . " تومان\n"
                    . "کد پیگیری زیبال: {$ref}\n";
                @wp_mail($admin_email, $subj, $body);
            }

            $GLOBALS['gz_placement_flash'] = ['type' => 'success', 'order' => $order];
        } else {
            $wpdb->update($table, ['status' => 'failed'], ['id' => $oid]);
            $msg = !empty($vdata['message']) ? (string) $vdata['message'] : 'تأیید تراکنش از سوی درگاه انجام نشد.';
            $GLOBALS['gz_placement_flash'] = ['type' => 'error', 'msg' => 'پرداخت تأیید نشد (' . $msg . '). اگر مبلغی کسر شده باشد، خودکار ظرف ۷۲ ساعت به حسابتان برمی‌گردد.'];
        }
        return;
    }

    // 2. Handle new placement booking POST
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['gz_placement_submit'])) {
        if (empty($_POST['gz_placement_nonce']) || !wp_verify_nonce((string) $_POST['gz_placement_nonce'], 'gz_placement_form')) {
            $GLOBALS['gz_placement_flash'] = ['type' => 'error', 'msg' => 'نشست فرم منقضی شده است؛ لطفاً یک بار صفحه را رفرش کنید و دوباره بزنید.'];
            return;
        }
        $full_name = sanitize_text_field(wp_unslash((string) ($_POST['full_name'] ?? '')));
        $phone = ghazal_placement_norm_phone(wp_unslash((string) ($_POST['phone'] ?? '')));
        $language = sanitize_text_field(wp_unslash((string) ($_POST['language'] ?? 'انگلیسی')));
        $age_group = sanitize_text_field(wp_unslash((string) ($_POST['age_group'] ?? 'بزرگسال (۱۷ سال به بالا)')));
        $mode = sanitize_text_field(wp_unslash((string) ($_POST['mode'] ?? 'حضوری در شهرری')));
        $pref_time = sanitize_text_field(wp_unslash((string) ($_POST['preferred_time'] ?? 'بعدازظهر')));
        $note = sanitize_textarea_field(wp_unslash((string) ($_POST['note'] ?? '')));

        if (mb_strlen($full_name) < 3) {
            $GLOBALS['gz_placement_flash'] = ['type' => 'error', 'msg' => 'لطفاً نام و نام خانوادگی خودتان را کامل وارد کنید.'];
            return;
        }
        if (!preg_match('/^09\d{9}$/', $phone)) {
            $GLOBALS['gz_placement_flash'] = ['type' => 'error', 'msg' => 'شماره موبایل معتبر نیست (مثال: 09123456789).'];
            return;
        }

        $merchant = ghazal_placement_zibal_merchant();
        if ($merchant === '') {
            $GLOBALS['gz_placement_flash'] = ['type' => 'error', 'msg' => 'تنظیمات درگاه پرداخت هنوز کامل نشده است. لطفاً با ۰۲۱-۵۵۹۱۲۲۰۶ تماس بگیرید.'];
            return;
        }

        ghazal_placement_ensure_table();
        global $wpdb;
        $table = ghazal_placement_table_name();
        $amount_toman = GHAZAL_PLACEMENT_FEE_TOMAN;
        $wpdb->insert($table, [
            'full_name' => $full_name,
            'phone' => $phone,
            'language' => $language,
            'age_group' => $age_group,
            'mode' => $mode,
            'preferred_time' => $pref_time,
            'note' => $note,
            'amount_toman' => $amount_toman,
            'status' => 'pending',
            'created_at' => current_time('mysql'),
        ]);
        $oid = (int) $wpdb->insert_id;

        $cb_url = add_query_arg(['gz_placement_cb' => '1', 'oid' => $oid], home_url('/تعیین-سطح/'));
        $req = ghazal_placement_zibal_post('request', [
            'merchant' => $merchant,
            'amount' => $amount_toman * 10, // Toman -> Rial
            'callbackUrl' => $cb_url,
            'description' => 'هزینه تعیین سطح زبان (' . $language . ') — ' . $full_name,
            'orderId' => 'PL-' . $oid,
            'mobile' => $phone,
        ]);

        $rdata = $req['data'] ?? [];
        if (!empty($req['ok']) && (int) ($rdata['result'] ?? 0) === 100 && !empty($rdata['trackId'])) {
            $tid = (string) $rdata['trackId'];
            $wpdb->update($table, ['track_id' => $tid], ['id' => $oid]);
            wp_redirect('https://gateway.zibal.ir/start/' . rawurlencode($tid));
            exit;
        }

        $err_msg = !empty($rdata['message']) ? (string) $rdata['message'] : ($req['error'] ?? 'اتصال به درگاه زیبال برقرار نشد.');
        $GLOBALS['gz_placement_flash'] = ['type' => 'error', 'msg' => 'متأسفانه الان اتصال به درگاه پرداخت برقرار نشد (' . $err_msg . '). لطفاً چند لحظه بعد دوباره امتحان کنید یا با ۰۲۱-۵۵۹۱۲۲۰۶ تماس بگیرید.'];
    }
});

// Prevent LiteSpeed caching on callback or POST
add_action('init', static function () {
    if (!empty($_GET['gz_placement_cb']) || ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['gz_placement_submit']))) {
        if (!defined('LSCACHE_NO_CACHE')) {
            define('LSCACHE_NO_CACHE', true);
        }
    }
});

add_shortcode('ghazal_placement_form', static function () {
    $flash = $GLOBALS['gz_placement_flash'] ?? null;
    $fee_fa = '۲۵۰,۰۰۰';
    $nonce = wp_create_nonce('gz_placement_form');
    $old_name = esc_attr(wp_unslash((string) ($_POST['full_name'] ?? '')));
    $old_phone = esc_attr(wp_unslash((string) ($_POST['phone'] ?? '')));
    $old_note = esc_textarea(wp_unslash((string) ($_POST['note'] ?? '')));

    ob_start();
    ?>
<style id="gz-placement-css">
.gz-pl-wrap{--gz-ease:cubic-bezier(0.23,1,0.32,1);max-width:1080px;margin:8px auto 36px;direction:rtl;font-family:inherit;color:#1e293b;}
.gz-pl-wrap *{box-sizing:border-box;}
.gz-pl-hero{background:linear-gradient(135deg,#0f172a 0%,#1e1b2e 55%,#3b0d1f 100%);color:#f8fafc;border-radius:24px;padding:30px 28px;margin-bottom:24px;box-shadow:0 18px 44px rgba(15,23,42,0.16),inset 0 1px 0 rgba(255,255,255,0.1);position:relative;overflow:hidden;}
.gz-pl-kicker{display:inline-flex;align-items:center;gap:8px;background:rgba(225,29,72,0.2);border:1px solid rgba(251,113,133,0.4);color:#fecdd3;border-radius:999px;padding:5px 14px;font-size:0.82rem;font-weight:700;margin-bottom:14px;}
.gz-pl-hero h1{margin:0 0 12px!important;font-size:1.75rem!important;font-weight:900!important;line-height:1.45!important;color:#ffffff!important;border:0!important;padding:0!important;}
.gz-pl-hero p{margin:0!important;font-size:1rem!important;line-height:1.95!important;color:#e2e8f0!important;max-width:760px;}
.gz-pl-badges{display:flex;flex-wrap:wrap;gap:10px;margin-top:18px;}
.gz-pl-badge{background:rgba(255,255,255,0.08);border:1px solid rgba(255,255,255,0.14);border-radius:12px;padding:8px 14px;font-size:0.86rem;color:#f8fafc;font-weight:700;font-variant-numeric:tabular-nums;}
.gz-pl-badge strong{color:#fda4af;}
.gz-pl-grid{display:grid;grid-template-columns:1.15fr 0.85fr;gap:22px;align-items:start;}
.gz-pl-card{background:#ffffff;border:1px solid #e2e8f0;border-radius:22px;padding:26px 24px;box-shadow:0 10px 30px rgba(15,23,42,0.06);}
.gz-pl-card h2{margin:0 0 14px!important;font-size:1.22rem!important;font-weight:800!important;color:#0f172a!important;border-bottom:2px solid rgba(225,29,72,0.16)!important;padding-bottom:10px!important;}
.gz-pl-field{margin-bottom:16px;}
.gz-pl-field label.gz-pl-lbl{display:block;font-size:0.88rem;font-weight:700;color:#334155;margin-bottom:7px;}
.gz-pl-input,.gz-pl-select,.gz-pl-textarea{width:100%;background:#f8fafc;border:1.5px solid #cbd5e1;border-radius:13px;padding:12px 14px;font-size:16px!important;color:#0f172a;font-family:inherit;outline:none;transition:border-color 150ms ease,box-shadow 150ms ease,background-color 150ms ease;}
.gz-pl-input:focus,.gz-pl-select:focus,.gz-pl-textarea:focus{background:#ffffff;border-color:#e11d48;box-shadow:0 0 0 3px rgba(225,29,72,0.14);}
.gz-pl-textarea{min-height:84px;resize:vertical;}
.gz-pl-pills{display:grid;grid-template-columns:1fr 1fr;gap:10px;}
.gz-pl-pill{position:relative;}
.gz-pl-pill input{position:absolute;opacity:0;pointer-events:none;}
.gz-pl-pill span{display:flex;align-items:center;justify-content:center;min-height:46px;padding:10px 12px;border-radius:13px;border:1.5px solid #cbd5e1;background:#f8fafc;color:#334155;font-size:0.9rem;font-weight:700;cursor:pointer;text-align:center;transition:transform 130ms var(--gz-ease),border-color 150ms ease,background-color 150ms ease,color 150ms ease;}
.gz-pl-pill input:checked + span{border-color:#e11d48;background:#fff1f2;color:#be123c;box-shadow:0 4px 12px rgba(225,29,72,0.12);}
.gz-pl-pill span:active,.gz-pl-btn:active{transform:scale(0.97);}
.gz-pl-summary{display:flex;align-items:center;justify-content:space-between;background:#f8fafc;border:1px dashed #cbd5e1;border-radius:14px;padding:13px 16px;margin:18px 0;font-variant-numeric:tabular-nums;}
.gz-pl-summary small{display:block;color:#64748b;font-size:0.8rem;}
.gz-pl-summary strong{font-size:1.15rem;color:#0f172a;font-weight:900;}
.gz-pl-btn{width:100%;min-height:52px;border:0;border-radius:14px;background:linear-gradient(135deg,#e11d48,#be123c);color:#ffffff;font-size:1rem;font-weight:800;font-family:inherit;cursor:pointer;box-shadow:0 10px 24px rgba(225,29,72,0.28);transition:transform 140ms var(--gz-ease),box-shadow 150ms ease,opacity 150ms ease;touch-action:manipulation;}
.gz-pl-btn:hover{box-shadow:0 14px 30px rgba(225,29,72,0.36);}
.gz-pl-note{margin-top:10px!important;font-size:0.8rem!important;color:#64748b!important;text-align:center;line-height:1.7!important;}
.gz-pl-steps{list-style:none!important;padding:0!important;margin:0 0 18px!important;}
.gz-pl-steps li{display:flex;align-items:flex-start;gap:12px;margin-bottom:14px!important;line-height:1.85!important;color:#334155!important;font-size:0.92rem;}
.gz-pl-step-num{flex-shrink:0;width:28px;height:28px;border-radius:9px;background:#fff1f2;color:#be123c;border:1px solid #fecdd3;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:0.85rem;margin-top:3px;}
.gz-pl-contact{background:#f8fafc;border:1px solid #e2e8f0;border-radius:16px;padding:16px;font-size:0.88rem;line-height:1.95;color:#334155;}
.gz-pl-contact a{color:#be123c!important;font-weight:700;text-decoration:none!important;}
.gz-pl-alert{border-radius:16px;padding:18px 20px;margin-bottom:20px;line-height:1.9;font-size:0.94rem;}
.gz-pl-alert--ok{background:#ecfdf5;border:1.5px solid #6ee7b7;color:#065f46;}
.gz-pl-alert--err{background:#fef2f2;border:1.5px solid #fca5a5;color:#991b1b;}
.gz-pl-receipt{margin-top:12px;background:#ffffff;border:1px solid #a7f3d0;border-radius:12px;padding:12px 14px;display:grid;grid-template-columns:1fr 1fr;gap:8px 14px;font-size:0.88rem;color:#0f172a;font-variant-numeric:tabular-nums;}
@media (max-width: 820px){
  .gz-pl-grid{grid-template-columns:1fr;}
  .gz-pl-hero{padding:22px 18px;border-radius:18px;}
  .gz-pl-hero h1{font-size:1.35rem!important;}
  .gz-pl-card{padding:20px 16px;border-radius:18px;}
  .gz-pl-receipt{grid-template-columns:1fr;}
}
@media (prefers-reduced-motion: reduce){
  .gz-pl-wrap *{transition-duration:0.01ms!important;}
}
</style>

<div class="gz-pl-wrap">
  <section class="gz-pl-hero">
    <div class="gz-pl-kicker">آموزشگاه زبان غزال • حضوری در شهرری و آنلاین زنده</div>
    <h1>تعیین سطح تخصصی زبان انگلیسی و آلمانی</h1>
    <p>خیالتان راحت باشد؛ هیچ‌وقت برای شروع دیر نیست! برای اینکه نه در کلاسی ساده‌تر از سطح خودتان وقت بگذارید و نه در کلاسی سخت‌تر اذیت شوید، یک جلسه تعیین سطح کوتاه و دقیق (حدود ۱۵ تا ۲۰ دقیقه) با اساتید غزال داریم تا بهترین سطح و مسیر آموزشی را دقیقاً متناسب با هدف خودتان انتخاب کنیم.</p>
    <div class="gz-pl-badges">
      <span class="gz-pl-badge">هزینه تعیین سطح: <strong><?php echo $fee_fa; ?> تومان</strong></span>
      <span class="gz-pl-badge">مدت جلسه: <strong>۱۵ تا ۲۰ دقیقه</strong></span>
      <span class="gz-pl-badge">هماهنگی تماس: <strong>حداکثر تا ۱ روز کاری</strong></span>
    </div>
  </section>

  <?php if (is_array($flash) && ($flash['type'] ?? '') === 'success' && !empty($flash['order'])): $ord = $flash['order']; ?>
    <div class="gz-pl-alert gz-pl-alert--ok" role="status">
      <strong>پرداخت شما با موفقیت انجام شد و نوبت تعیین سطحتان ثبت شد! 🎉</strong><br>
      همکاران ما در آموزشگاه غزال حداکثر ظرف ۱ روز کاری با شماره <bdi dir="ltr"><?php echo esc_html($ord['phone']); ?></bdi> تماس می‌گیرند تا ساعت دقیق جلسه را با شما هماهنگ کنند. لطفاً کد پیگیری زیر را نزد خودتان نگه دارید:
      <div class="gz-pl-receipt">
        <div><strong>نام و نام خانوادگی:</strong> <?php echo esc_html($ord['full_name']); ?></div>
        <div><strong>کد پیگیری زیبال:</strong> <bdi dir="ltr"><?php echo esc_html($ord['ref_number'] ?: $ord['track_id']); ?></bdi></div>
        <div><strong>زبان و شیوه:</strong> <?php echo esc_html($ord['language'] . ' — ' . $ord['mode']); ?></div>
        <div><strong>مبلغ پرداختی:</strong> <?php echo number_format((int) $ord['amount_toman']); ?> تومان</div>
      </div>
    </div>
  <?php elseif (is_array($flash) && ($flash['type'] ?? '') === 'error'): ?>
    <div class="gz-pl-alert gz-pl-alert--err" role="alert">
      <strong><?php echo esc_html($flash['msg']); ?></strong>
    </div>
  <?php endif; ?>

  <div class="gz-pl-grid">
    <div class="gz-pl-card">
      <h2>فرم رزرو تعیین سطح</h2>
      <form method="post" action="<?php echo esc_url(home_url('/تعیین-سطح/')); ?>" id="gzPlacementForm" novalidate>
        <input type="hidden" name="gz_placement_submit" value="1">
        <input type="hidden" name="gz_placement_nonce" value="<?php echo esc_attr($nonce); ?>">

        <div class="gz-pl-field">
          <label class="gz-pl-lbl" for="gzPlName">نام و نام خانوادگی</label>
          <input class="gz-pl-input" id="gzPlName" name="full_name" type="text" required placeholder="مثلاً سارا محمدی" value="<?php echo $old_name; ?>">
        </div>

        <div class="gz-pl-field">
          <label class="gz-pl-lbl" for="gzPlPhone">شماره موبایل (برای هماهنگی ساعت آزمون)</label>
          <input class="gz-pl-input" id="gzPlPhone" name="phone" type="tel" inputmode="tel" dir="ltr" required placeholder="09123456789" value="<?php echo $old_phone; ?>">
        </div>

        <div class="gz-pl-field">
          <label class="gz-pl-lbl">کدام زبان را می‌خواهید تعیین سطح شوید؟</label>
          <div class="gz-pl-pills">
            <label class="gz-pl-pill">
              <input type="radio" name="language" value="انگلیسی" checked>
              <span>زبان انگلیسی</span>
            </label>
            <label class="gz-pl-pill">
              <input type="radio" name="language" value="آلمانی">
              <span>زبان آلمانی</span>
            </label>
          </div>
        </div>

        <div class="gz-pl-field">
          <label class="gz-pl-lbl">شیوه برگزاری تعیین سطح</label>
          <div class="gz-pl-pills">
            <label class="gz-pl-pill">
              <input type="radio" name="mode" value="حضوری در شهرری" checked>
              <span>حضوری در شهرری</span>
            </label>
            <label class="gz-pl-pill">
              <input type="radio" name="mode" value="آنلاین زنده">
              <span>آنلاین زنده</span>
            </label>
          </div>
        </div>

        <div class="gz-pl-field">
          <label class="gz-pl-lbl" for="gzPlAge">رده سنی زبان‌آموز</label>
          <select class="gz-pl-select" id="gzPlAge" name="age_group">
            <option value="کودک (۷ تا ۱۰ سال)">کودک (۷ تا ۱۰ سال — غزال اسکول)</option>
            <option value="نوجوان (۱۱ تا ۱۶ سال)">نوجوان (۱۱ تا ۱۶ سال — Wider World)</option>
            <option value="بزرگسال (۱۷ سال به بالا)" selected>بزرگسال (۱۷ سال به بالا — Connectivity / آلمانی)</option>
          </select>
        </div>

        <div class="gz-pl-field">
          <label class="gz-pl-lbl" for="gzPlTime">چه ساعتی برای تماس و تعیین سطح راحت‌ترید؟</label>
          <select class="gz-pl-select" id="gzPlTime" name="preferred_time">
            <option value="صبح (۹ تا ۱۳)">صبح (۹ تا ۱۳)</option>
            <option value="بعدازظهر (۱۳ تا ۱۷)" selected>بعدازظهر (۱۳ تا ۱۷)</option>
            <option value="عصر (۱۷ تا ۲۱)">عصر (۱۷ تا ۲۱)</option>
          </select>
        </div>

        <div class="gz-pl-field">
          <label class="gz-pl-lbl" for="gzPlNote">اگر توضیح یا هدف خاصی دارید بنویسید (اختیاری)</label>
          <textarea class="gz-pl-textarea" id="gzPlNote" name="note" placeholder="مثلاً آمادگی آیلتس، مهاجرت آلمان، یا سابقه کلاس قبلی..."><?php echo $old_note; ?></textarea>
        </div>

        <div class="gz-pl-summary">
          <div>
            <strong>هزینه تعیین سطح و مشاوره</strong>
            <small>پرداخت امن آنلاین از طریق درگاه بانکی زیبال</small>
          </div>
          <strong><?php echo $fee_fa; ?> تومان</strong>
        </div>

        <button type="submit" class="gz-pl-btn" id="gzPlBtn">پرداخت <?php echo $fee_fa; ?> تومان و رزرو نوبت</button>
        <p class="gz-pl-note">پس از پرداخت موفق، کد پیگیری به شما نمایش داده می‌شود و تیم پذیرش غزال برای هماهنگی ساعت دقیق با شما تماس می‌گیرد.</p>
      </form>
    </div>

    <div class="gz-pl-card">
      <h2>روند تعیین سطح چطور است؟</h2>
      <ul class="gz-pl-steps">
        <li><span class="gz-pl-step-num">۱</span><span><strong>ثبت فرم و پرداخت آنلاین:</strong> اطلاعات بالا را پر می‌کنید و هزینه ۲۵۰,۰۰۰ تومان را از درگاه امن زیبال پرداخت می‌کنید.</span></li>
        <li><span class="gz-pl-step-num">۲</span><span><strong>هماهنگی تلفنی سریع:</strong> حداکثر ظرف ۱ روز کاری با شما تماس می‌گیریم و ساعت دقیق جلسه (حضوری یا آنلاین) را هماهنگ می‌کنیم.</span></li>
        <li><span class="gz-pl-step-num">۳</span><span><strong>ارزیابی واقعی در ۱۵ تا ۲۰ دقیقه:</strong> به‌جای تست‌های خشک، مکالمه، شنیداری و گرامر شما توسط کارشناس آموزشی به‌صورت دقیق و صمیمی سنجیده می‌شود.</span></li>
        <li><span class="gz-pl-step-num">۴</span><span><strong>اعلام سطح و مشاوره مسیر:</strong> همان روز سطح دقیق شما، کتاب مناسب و برنامه کلاس‌های ترم جدید (حضوری شهرری یا <a href="/دوره-آنلاین/">آنلاین زنده</a>) به شما پیشنهاد می‌شود.</span></li>
      </ul>

      <div class="gz-pl-contact">
        <strong>سوالی دارید یا می‌خواهید تلفنی هماهنگ کنید؟</strong><br>
        تلفن آموزشگاه: <a href="tel:+982155912206"><bdi dir="ltr">021-55912206</bdi></a> (شنبه تا پنجشنبه، ۹ تا ۲۱)<br>
        پشتیبانی در ایتا: <bdi dir="ltr">@ghazalteam</bdi><br>
        آدرس شعبه شهرری: خیابان ۲۴ متری، خیابان پیلغوش، خیابان شیرمحمدی (آرد ایران)، پلاک ۱۴
      </div>
    </div>
  </div>
</div>
<?php
    return ob_get_clean();
});

// WP Admin submenu to review paid & pending placement test requests
add_action('admin_menu', static function () {
    add_menu_page(
        'درخواست‌های تعیین سطح',
        'تعیین سطح‌ها',
        'manage_options',
        'ghazal-placements',
        static function () {
            ghazal_placement_ensure_table();
            global $wpdb;
            $table = ghazal_placement_table_name();
            $rows = $wpdb->get_results("SELECT * FROM `$table` ORDER BY id DESC LIMIT 100", ARRAY_A);
            echo '<div class="wrap" dir="rtl"><h1>درخواست‌های تعیین سطح (زیبال)</h1>';
            echo '<table class="widefat striped" style="margin-top:16px;"><thead><tr><th>#</th><th>نام و نام خانوادگی</th><th>موبایل</th><th>زبان</th><th>رده سنی</th><th>شیوه</th><th>زمان مناسب</th><th>مبلغ</th><th>وضعیت</th><th>کد پیگیری</th><th>تاریخ</th></tr></thead><tbody>';
            if (empty($rows)) {
                echo '<tr><td colspan="11">هنوز درخواستی ثبت نشده است.</td></tr>';
            } else {
                foreach ($rows as $r) {
                    $st = $r['status'] === 'paid' ? '<span style="color:#059669;font-weight:700;">پرداخت‌شده ✅</span>' : ($r['status'] === 'failed' ? '<span style="color:#dc2626;">ناموفق</span>' : 'در انتظار پرداخت');
                    echo '<tr>'
                        . '<td>' . (int) $r['id'] . '</td>'
                        . '<td><strong>' . esc_html($r['full_name']) . '</strong>' . ($r['note'] ? '<br><small style="color:#64748b;">' . esc_html($r['note']) . '</small>' : '') . '</td>'
                        . '<td dir="ltr">' . esc_html($r['phone']) . '</td>'
                        . '<td>' . esc_html($r['language']) . '</td>'
                        . '<td>' . esc_html($r['age_group']) . '</td>'
                        . '<td>' . esc_html($r['mode']) . '</td>'
                        . '<td>' . esc_html($r['preferred_time']) . '</td>'
                        . '<td>' . number_format((int) $r['amount_toman']) . ' ت</td>'
                        . '<td>' . $st . '</td>'
                        . '<td dir="ltr">' . esc_html($r['ref_number'] ?: $r['track_id'] ?: '—') . '</td>'
                        . '<td dir="ltr">' . esc_html($r['created_at']) . '</td>'
                        . '</tr>';
                }
            }
            echo '</tbody></table></div>';
        },
        'dashicons-welcome-learn-more',
        26
    );
});
