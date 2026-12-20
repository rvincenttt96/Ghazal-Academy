<?php
/**
 * Quick-Pay (Self-Service Tuition + Optional Book Package) Helper Library
 * Public URL: https://panel.ghazalify.com/quick-pay.php
 *
 * CRITICAL ACCOUNTING RULES:
 *  - Lookup is 100% READ-ONLY against ghazali1_Acc.
 *  - Never write to ghazali1_Acc.students or receipts before Zibal /v1/verify
 *    returns result === 100 (or 201) AND status === 1 AND exact Rial amount matches.
 *  - All amounts in ghazali1_Acc are in TOMANS; Zibal API uses RIALS (Tomans * 10).
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/zibal.php';
require_once __DIR__ . '/sms.php';
require_once __DIR__ . '/bookstore.php';
require_once __DIR__ . '/bookstore-internal.php';

function qp_ensure_schema(PDO $panel_pdo): void
{
    static $done = false;
    if ($done) return;
    $done = true;

    $panel_pdo->exec("
        CREATE TABLE IF NOT EXISTS zibal_quick_pay_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            student_code VARCHAR(40) NOT NULL,
            entered_phone VARCHAR(32) NOT NULL,
            acc_student_id INT NULL,
            term_id INT NULL,
            term_name VARCHAR(80) NULL,
            student_name VARCHAR(160) NULL,
            ip_address VARCHAR(64) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_code (student_code),
            KEY idx_phone (entered_phone),
            KEY idx_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $panel_pdo->exec("
        CREATE TABLE IF NOT EXISTS zibal_quick_pay_sessions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            token VARCHAR(48) NOT NULL UNIQUE,
            student_code VARCHAR(40) NOT NULL,
            entered_phone VARCHAR(32) NOT NULL,
            acc_student_id INT NOT NULL,
            term_id INT NOT NULL,
            term_label VARCHAR(80) NOT NULL,
            student_name VARCHAR(160) NOT NULL,
            level_name VARCHAR(80) NOT NULL DEFAULT '',
            class_type VARCHAR(60) NOT NULL DEFAULT '',
            tuition_toman INT NOT NULL DEFAULT 0,
            include_books TINYINT(1) NOT NULL DEFAULT 0,
            book_package_code VARCHAR(80) NULL,
            books_json MEDIUMTEXT NULL,
            books_toman INT NOT NULL DEFAULT 0,
            fee_toman INT NOT NULL DEFAULT 0,
            total_toman INT NOT NULL DEFAULT 0,
            amount_rial BIGINT NOT NULL DEFAULT 0,
            track_id BIGINT NULL,
            ref_number VARCHAR(64) NULL,
            card_number VARCHAR(32) NULL,
            status ENUM('pending','paid','failed') NOT NULL DEFAULT 'pending',
            applied_to_acc TINYINT(1) NOT NULL DEFAULT 0,
            acc_receipt_id INT NULL,
            bs_order_id INT NULL,
            book_pickup_code VARCHAR(16) NULL,
            sms_sent TINYINT(1) NOT NULL DEFAULT 0,
            sms_response TEXT NULL,
            paid_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_track (track_id),
            KEY idx_code (student_code),
            KEY idx_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

function qp_norm_digits(string $s): string
{
    $s = strtr(trim($s), [
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
    ]);
    return preg_replace('/\s+/', '', $s);
}

function qp_norm_level_key(string $level): string
{
    $s = qp_norm_digits($level);
    $s = strtoupper($s);
    $s = preg_replace('/[^A-Z0-9]+/', '', $s);
    return $s;
}

/**
 * Expand common Ghazal Academy level abbreviations into canonical bs_packages keys.
 * e.g. CE1 -> CONNECTIVITYE1, CPI1 -> CONNECTIVITYPI1, CI1 -> CONNECTIVITYI1, WT5 -> WIDERWORLDT5, PH1 -> PHONICS1, SP4 -> SPROUT4
 */
function qp_level_candidates(string $level): array
{
    $norm = qp_norm_level_key($level);
    if ($norm === '') return [];
    $cands = [$norm];

    if (preg_match('/^C(B|E|PI|I|UI|ADV)(\d+)$/', $norm, $m)) {
        $cands[] = 'CONNECTIVITY' . $m[1] . $m[2];
    } elseif (preg_match('/^CONNECTIVITY(B|E|PI|I|UI|ADV)(\d+)$/', $norm, $m)) {
        $cands[] = 'C' . $m[1] . $m[2];
    }
    if (preg_match('/^W{1,2}T(\d+)$/', $norm, $m)) {
        $cands[] = 'WIDERWORLDT' . $m[1];
    }
    if (preg_match('/^PH(\d+)$/', $norm, $m)) {
        $cands[] = 'PHONICS' . $m[1];
    }
    if (preg_match('/^SP(\d+)$/', $norm, $m)) {
        $cands[] = 'SPROUT' . $m[1];
    }
    if (preg_match('/^CPE\d*$/', $norm)) {
        $cands[] = 'CPE';
    }
    return array_values(array_unique($cands));
}

/**
 * Find the target term for Quick-Pay:
 * 1) Prefers an upcoming/registration term (e.g. Winter 1) if present with highest numeric id.
 * 2) Otherwise picks the newest term by numeric id (CAST(id AS UNSIGNED) DESC) so future terms work automatically.
 */
function qp_find_target_term(PDO $acc): ?array
{
    $rows = $acc->query("SELECT id, name, status FROM terms ORDER BY CAST(id AS UNSIGNED) DESC, id DESC")->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) return null;

    // 1) Prefer any term explicitly marked as registration/upcoming
    foreach ($rows as $r) {
        $st = strtolower(trim((string)($r['status'] ?? '')));
        if ($st === 'registration' || $st === 'upcoming' || $st === 'registering') {
            return $r;
        }
    }
    // 2) Prefer Winter 1 if present (upcoming term during Fall 3)
    foreach ($rows as $r) {
        $n = strtolower(qp_norm_digits((string)($r['name'] ?? '')));
        if (strpos($n, 'winter1') !== false || strpos($n, 'winter 1') !== false) {
            return $r;
        }
    }
    // 3) Otherwise newest term by numeric id
    return $rows[0];
}

/**
 * Match a student's level string (e.g. "B2", "PI 1", "UI3", "K2") against bs_packages catalog.
 */
function qp_match_book_package(PDO $panel_pdo, string $level, string $student_code): ?array
{
    $cands = qp_level_candidates($level);
    if (!$cands) return null;

    $catalog = bs_student_priced_catalog($panel_pdo);
    $matched = null;
    foreach ($catalog as $pkgCode => $pkg) {
        if (strpos((string)$pkgCode, 'سایر') !== false) continue;
        $pNorm = qp_norm_level_key((string)$pkgCode);
        if ($pNorm !== '' && in_array($pNorm, $cands, true)) {
            $matched = $pkg;
            break;
        }
    }
    // Secondary match: try prefix without trailing spaces/dashes or common aliases (e.g. FCE 1 -> FCE1)
    if (!$matched) {
        $norm = $cands[0];
        foreach ($catalog as $pkgCode => $pkg) {
            if (strpos((string)$pkgCode, 'سایر') !== false) continue;
            $pNorm = qp_norm_level_key((string)$pkgCode);
            if ($pNorm !== '' && (strpos($norm, $pNorm) === 0 || strpos($pNorm, $norm) === 0)) {
                if (abs(strlen($norm) - strlen($pNorm)) <= 1) {
                    $matched = $pkg;
                    break;
                }
            }
        }
    }
    if (!$matched || empty($matched['items']) || (int)$matched['total'] <= 0) {
        return null;
    }

    // Check if student already ordered this exact package recently (last 60 days, non-returned)
    $pkgCode = (string)$matched['code'];
    $st = $panel_pdo->prepare("
        SELECT id, pickup_code, items_json, status, created_at
        FROM bs_orders
        WHERE student_code = ?
          AND status <> 'returned'
          AND created_at >= DATE_SUB(NOW(), INTERVAL 60 DAY)
        ORDER BY id DESC
        LIMIT 10
    ");
    $st->execute([$student_code]);
    $recentOrders = $st->fetchAll(PDO::FETCH_ASSOC);
    $pkgTitles = array_map(static function ($it) { return trim((string)$it['title']); }, $matched['items']);
    foreach ($recentOrders as $ord) {
        $itemsDec = json_decode((string)($ord['items_json'] ?? '[]'), true);
        if (!is_array($itemsDec)) $itemsDec = [];
        $orderedTitles = [];
        foreach ($itemsDec as $it) {
            if (is_array($it) && !empty($it['title'])) {
                $orderedTitles[] = trim((string)$it['title']);
            } elseif (is_string($it) && trim($it) !== '') {
                $orderedTitles[] = trim($it);
            }
        }
        if ($pkgTitles && count(array_intersect($pkgTitles, $orderedTitles)) === count($pkgTitles)) {
            return [
                'already_ordered' => true,
                'pickup_code' => (string)($ord['pickup_code'] ?? ''),
                'code' => $pkgCode,
            ];
        }
    }

    return [
        'already_ordered' => false,
        'code' => $pkgCode,
        'items' => $matched['items'],
        'total' => (int)$matched['total'],
        'total_label' => (string)$matched['total_label'],
    ];
}

/**
 * Lookup English student in target term (Winter 1) by studentCode ONLY (read-only on ghazali1_Acc).
 */
function qp_lookup_student(PDO $panel_pdo, string $raw_code, string $raw_phone): array
{
    qp_ensure_schema($panel_pdo);

    $code = qp_norm_digits($raw_code);
    $phone = sms_normalize_phone($raw_phone);

    if ($code === '' || !preg_match('/^[0-9A-Za-z\-]{2,24}$/', $code)) {
        return ['ok' => false, 'error' => 'لطفاً شماره پرونده را به درستی وارد کنید.'];
    }
    if ($phone === '') {
        return ['ok' => false, 'error' => 'لطفاً شماره همراه معتبر (۱۱ رقمی با شروع ۰۹) وارد کنید.'];
    }

    $acc = accounting_pdo();
    $term = qp_find_target_term($acc);
    if (!$term) {
        return ['ok' => false, 'error' => 'ترم فعالی در سیستم حسابداری یافت نشد.'];
    }
    $termId = (int)$term['id'];
    $termName = (string)$term['name'];

    $st = $acc->prepare("
        SELECT id, firstName, lastName, studentCode, phone, level, classType, totalPayable, amountPaid, debt, status, termId
        FROM students
        WHERE termId = ? AND TRIM(studentCode) = ?
        ORDER BY id DESC
        LIMIT 1
    ");
    $st->execute([$termId, $code]);
    $row = $st->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        // Check if this studentCode exists in any other term for a friendlier message
        $stAny = $acc->prepare("SELECT firstName, lastName FROM students WHERE TRIM(studentCode) = ? ORDER BY id DESC LIMIT 1");
        $stAny->execute([$code]);
        $any = $stAny->fetch(PDO::FETCH_ASSOC);

        // Log lookup attempt in panel DB (never touches ghazali1_Acc)
        $panel_pdo->prepare("INSERT INTO zibal_quick_pay_logs (student_code, entered_phone, term_id, term_name, ip_address) VALUES (?, ?, ?, ?, ?)")
            ->execute([$code, $phone, $termId, $termName, (string)($_SERVER['REMOTE_ADDR'] ?? '')]);

        if ($any) {
            return [
                'ok' => false,
                'error' => "پروندهٔ شماره {$code} هنوز برای ترم {$termName} در سیستم ثبت نشده است. لطفاً به واحد حسابداری پیام دهید.",
            ];
        }
        return [
            'ok' => false,
            'error' => "شماره پرونده {$code} در سیستم یافت نشد. لطفاً شماره پرونده را مجدداً بررسی کنید.",
        ];
    }

    // R5: Verify entered phone against registered student/parent phones before disclosing name, debt, or pickup code
    $allowedPhones = qp_student_allowed_phones($panel_pdo, [
        'acc_student_id' => (int)$row['id'],
        'student_code' => $code,
        'acc_phone' => (string)($row['phone'] ?? ''),
    ]);
    if (!empty($allowedPhones) && !in_array($phone, $allowedPhones, true)) {
        try {
            $panel_pdo->prepare("INSERT INTO zibal_quick_pay_logs (student_code, entered_phone, term_id, term_name, ip_address) VALUES (?, ?, ?, ?, ?)")
                ->execute([$code, $phone, $termId, $termName, (string)($_SERVER['REMOTE_ADDR'] ?? '')]);
        } catch (Throwable $e) {}
        return [
            'ok' => false,
            'error' => 'شماره پرونده یا شماره همراه با اطلاعات ثبت‌شده در آموزشگاه مطابقت ندارد. لطفاً با شماره ثبت‌شده در پرونده (خود زبان‌آموز، پدر یا مادر) تلاش کنید.',
        ];
    }

    $fullName = trim((string)($row['firstName'] ?? '') . ' ' . (string)($row['lastName'] ?? ''));
    $level = trim((string)($row['level'] ?? ''));
    $classType = trim((string)($row['classType'] ?? ''));
    $totalPayable = max(0, (int)($row['totalPayable'] ?? 0));
    $amountPaid = max(0, (int)($row['amountPaid'] ?? 0));
    $debt = max(0, (int)($row['debt'] ?? max(0, $totalPayable - $amountPaid)));
    $isSettled = (strtolower((string)($row['status'] ?? '')) === 'paid' || $debt <= 0);

    // Log lookup in panel DB (captures parent phone for DB without touching ghazali1_Acc)
    try {
        $panel_pdo->prepare("
            INSERT INTO zibal_quick_pay_logs (student_code, entered_phone, acc_student_id, term_id, term_name, student_name, ip_address)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ")->execute([$code, $phone, (int)$row['id'], $termId, $termName, $fullName, (string)($_SERVER['REMOTE_ADDR'] ?? '')]);
    } catch (Throwable $e) {
        // non-blocking
    }

    $bookPkg = qp_match_book_package($panel_pdo, $level, $code);

    return [
        'ok' => true,
        'student' => [
            'acc_student_id' => (int)$row['id'],
            'student_code' => $code,
            'full_name' => $fullName,
            'level' => $level,
            'class_type' => $classType,
            'term_id' => $termId,
            'term_name' => $termName,
            'entered_phone' => $phone,
            'total_payable' => $totalPayable,
            'amount_paid' => $amountPaid,
            'debt' => $debt,
            'is_settled' => $isSettled,
        ],
        'books' => $bookPkg,
    ];
}

function qp_generate_token(): string
{
    return bin2hex(random_bytes(16));
}

function qp_format_toman(int $amount): string
{
    return number_format($amount, 0, '.', ',');
}

function qp_student_allowed_phones(?PDO $panel_pdo, array $sess): array
{
    $phones = [];
    $add = static function ($raw) use (&$phones): void {
        $n = sms_normalize_phone((string)$raw);
        if ($n !== '' && !in_array($n, $phones, true)) {
            $phones[] = $n;
        }
    };

    if (!empty($sess['acc_phone'])) {
        $add($sess['acc_phone']);
    }

    $acc_id = (int)($sess['acc_student_id'] ?? 0);
    if (empty($phones) && $acc_id > 0 && function_exists('accounting_pdo')) {
        try {
            $acc = accounting_pdo();
            $st = $acc->prepare('SELECT phone FROM students WHERE id = ? LIMIT 1');
            $st->execute([$acc_id]);
            $add($st->fetchColumn());
        } catch (Throwable $e) {}
    }

    $code = trim((string)($sess['student_code'] ?? ''));
    $pdo_ref = ($panel_pdo instanceof PDO) ? $panel_pdo : ((isset($GLOBALS['pdo']) && ($GLOBALS['pdo'] instanceof PDO)) ? $GLOBALS['pdo'] : null);
    if ($code !== '' && ($pdo_ref instanceof PDO)) {
        try {
            $st = $pdo_ref->prepare('SELECT phone, father_phone, mother_phone FROM users WHERE username = ? LIMIT 1');
            $st->execute([$code]);
            $u = $st->fetch(PDO::FETCH_ASSOC);
            if ($u) {
                $add($u['phone'] ?? '');
                $add($u['father_phone'] ?? '');
                $add($u['mother_phone'] ?? '');
            }
        } catch (Throwable $e) {}
    }

    return $phones;
}

function qp_student_record_phone(array $sess): string
{
    $all = qp_student_allowed_phones(null, $sess);
    return $all[0] ?? '';
}

function qp_send_confirmation_sms(array $sess, string $ref_number, string $pickup_code = ''): array
{
    $entered = sms_normalize_phone((string)($sess['entered_phone'] ?? ''));
    $allowed = qp_student_allowed_phones(null, $sess);
    if (empty($allowed)) {
        return ['ok' => false, 'reason' => 'missing_record_phone'];
    }
    if ($entered !== '' && in_array($entered, $allowed, true)) {
        $phone = $entered;
    } elseif ($entered === '') {
        $phone = $allowed[0];
    } else {
        return ['ok' => false, 'reason' => 'phone_mismatch'];
    }
    $name = trim((string)($sess['student_name'] ?? ''));
    $term = trim((string)($sess['term_label'] ?? ''));
    $total_int = (int)($sess['tuition_toman'] ?? 0) + (int)($sess['books_toman'] ?? 0);
    $track_id = trim((string)($sess['track_id'] ?? ''));
    $panel_pdo = (isset($GLOBALS['pdo']) && ($GLOBALS['pdo'] instanceof PDO)) ? $GLOBALS['pdo'] : null;

    if ($pickup_code !== '' && function_exists('bs_send_pickup_code_sms')) {
        $pkg_lbl = trim((string)($sess['book_package_code'] ?: $sess['level_name'] ?: $term));
        return bs_send_pickup_code_sms($phone, $name, $pkg_lbl, $pickup_code, $total_int, $track_id, $panel_pdo);
    }

    if (function_exists('zibal_send_payment_thanks_sms')) {
        $title = $term !== '' ? ('شهریه ' . $term) : 'شهریه';
        return zibal_send_payment_thanks_sms($panel_pdo, [
            'phone' => $phone,
            'student_code' => (string)($sess['student_code'] ?? ''),
            'name' => $name,
            'amount_toman' => $total_int,
            'title' => $title,
            'ref_number' => $ref_number,
            'track_id' => $track_id,
        ]);
    }

    $total = qp_format_toman($total_int);
    $text = "{$name} گرامی\n"
        . "پرداخت شما به مبلغ {$total} تومان بابت شهریه {$term} با موفقیت انجام شد.\n"
        . "شماره پیگیری: {$ref_number}\n"
        . "از همراهی و اعتماد شما سپاسگزاریم.\n"
        . "این پیام جهت اطلاع شما ارسال شده و نیازی به ارسال رسید به واحد حسابداری وجود ندارد.\n"
        . "آموزشگاه زبان‌های خارجه غزال";
    return sms_send_once($phone, $text);
}
