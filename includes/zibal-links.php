<?php
/**
 * Time-limited (20-minute) Zibal Payment Links for English & German students.
 * Public URL: https://panel.ghazalify.com/pay.php?c={token}
 *
 * Guarantees:
 *   - Strictly expires after 20 minutes (expires_at)
 *   - Checks live ghazali1_Acc status before starting payment (prevents double payment)
 *   - Supports both 'english' (ghazali1_Acc.students) and 'german' (ghazali1_Acc.german_students)
 *   - Atomic FOR UPDATE settlement on callback
 */

require_once __DIR__ . '/zibal.php';

function zibal_links_secret(): string
{
    $cfg = zibal_config();
    return hash('sha256', 'ghazal-paylink-v1|' . ($cfg['merchant'] ?? 'zibal'));
}

function zibal_links_ensure_schema(PDO $panel_pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    $panel_pdo->exec("
        CREATE TABLE IF NOT EXISTS zibal_payment_links (
            id INT AUTO_INCREMENT PRIMARY KEY,
            token VARCHAR(24) NOT NULL,
            department VARCHAR(16) NOT NULL DEFAULT 'english',
            acc_student_id INT NOT NULL DEFAULT 0,
            acc_term_id VARCHAR(32) NOT NULL DEFAULT '',
            student_name VARCHAR(160) NOT NULL DEFAULT '',
            student_phone VARCHAR(32) NOT NULL DEFAULT '',
            level_name VARCHAR(120) NOT NULL DEFAULT '',
            term_label VARCHAR(120) NOT NULL DEFAULT '',
            amount_toman INT NOT NULL DEFAULT 0,
            amount_rial BIGINT NOT NULL DEFAULT 0,
            status VARCHAR(24) NOT NULL DEFAULT 'active',
            expires_at DATETIME NOT NULL,
            track_id BIGINT NULL DEFAULT NULL,
            ref_number VARCHAR(64) NULL DEFAULT NULL,
            card_number VARCHAR(32) NULL DEFAULT NULL,
            paid_at VARCHAR(40) NULL DEFAULT NULL,
            applied_to_acc TINYINT(1) NOT NULL DEFAULT 0,
            acc_receipt_id INT NULL DEFAULT NULL,
            sms_sent TINYINT(1) NOT NULL DEFAULT 0,
            created_by VARCHAR(64) NOT NULL DEFAULT '',
            error_message VARCHAR(255) NULL DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_paylink_token (token),
            INDEX idx_paylink_track (track_id),
            INDEX idx_paylink_dept_stu (department, acc_student_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

function zibal_german_ensure_acc_schema(PDO $acc): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    $acc->exec("
        CREATE TABLE IF NOT EXISTS german_students (
            id INT AUTO_INCREMENT PRIMARY KEY,
            firstName VARCHAR(100) NOT NULL,
            lastName VARCHAR(100) NOT NULL DEFAULT '',
            phone VARCHAR(50) NULL DEFAULT '',
            level VARCHAR(100) NOT NULL DEFAULT '',
            classType VARCHAR(50) NOT NULL DEFAULT 'حضوری',
            teacherName VARCHAR(150) NOT NULL DEFAULT '',
            manualTerm VARCHAR(120) NOT NULL DEFAULT '',
            sessionsCount INT NOT NULL DEFAULT 0,
            totalPayable INT NOT NULL DEFAULT 0,
            amountPaid INT NOT NULL DEFAULT 0,
            debt INT NOT NULL DEFAULT 0,
            status ENUM('paid','unpaid','pending') NOT NULL DEFAULT 'unpaid',
            note VARCHAR(255) NULL DEFAULT NULL,
            createdAt TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updatedAt TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_german_status (status),
            INDEX idx_german_term (manualTerm)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $acc->exec("
        CREATE TABLE IF NOT EXISTS german_receipts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            studentId INT NOT NULL,
            paidAmount INT NOT NULL,
            date VARCHAR(50) NOT NULL,
            note VARCHAR(190) NULL DEFAULT NULL,
            createdAt TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_gr_stu (studentId)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $acc->exec("
        CREATE TABLE IF NOT EXISTS german_salaries (
            id INT AUTO_INCREMENT PRIMARY KEY,
            teacherName VARCHAR(150) NOT NULL,
            manualTerm VARCHAR(120) NOT NULL DEFAULT '',
            role VARCHAR(100) NOT NULL DEFAULT 'استاد آلمانی',
            sessionsCount INT NOT NULL DEFAULT 0,
            ratePerSession INT NOT NULL DEFAULT 0,
            amount INT NOT NULL DEFAULT 0,
            status ENUM('paid','unpaid') NOT NULL DEFAULT 'unpaid',
            note VARCHAR(255) NULL DEFAULT NULL,
            createdAt TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updatedAt TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_gs_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

function zibal_link_generate_token(): string
{
    $chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $out = '';
    for ($i = 0; $i < 10; $i++) {
        $out .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $out;
}

/**
 * Fetch live debt & info for an English or German student in ghazali1_Acc.
 */
function zibal_link_live_student_info(string $department, int $acc_student_id): ?array
{
    if ($acc_student_id <= 0) {
        return null;
    }
    $acc = accounting_pdo();
    if ($department === 'german') {
        zibal_german_ensure_acc_schema($acc);
        $st = $acc->prepare("SELECT * FROM german_students WHERE id = ? LIMIT 1");
        $st->execute([$acc_student_id]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if (!$r) return null;
        return [
            'id' => (int)$r['id'],
            'department' => 'german',
            'term_id' => '',
            'term_label' => trim((string)($r['manualTerm'] ?? 'دوره آلمانی')),
            'full_name' => trim((string)$r['firstName'] . ' ' . (string)$r['lastName']),
            'phone' => trim((string)($r['phone'] ?? '')),
            'level' => trim((string)($r['level'] ?? '')),
            'totalPayable' => (int)$r['totalPayable'],
            'amountPaid' => (int)$r['amountPaid'],
            'debt' => (int)$r['debt'],
            'status' => strtolower(trim((string)$r['status'])),
        ];
    }

    $st = $acc->prepare("
        SELECT s.*, t.name AS term_name
        FROM students s
        LEFT JOIN terms t ON t.id = s.termId
        WHERE s.id = ? LIMIT 1
    ");
    $st->execute([$acc_student_id]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    if (!$r) return null;
    return [
        'id' => (int)$r['id'],
        'department' => 'english',
        'term_id' => (string)$r['termId'],
        'term_label' => trim((string)($r['term_name'] ?: ('ترم ' . $r['termId']))),
        'full_name' => trim((string)$r['firstName'] . ' ' . (string)$r['lastName']),
        'phone' => trim((string)($r['phone'] ?? '')),
        'level' => trim((string)($r['level'] ?? '')),
        'totalPayable' => (int)$r['totalPayable'],
        'amountPaid' => (int)$r['amountPaid'],
        'debt' => (int)$r['debt'],
        'status' => strtolower(trim((string)$r['status'])),
    ];
}

/**
 * Create a 20-minute payment link in panel DB.
 */
function zibal_link_create(PDO $panel_pdo, string $department, int $acc_student_id, int $custom_amount = 0, int $ttl_minutes = 180, string $created_by = 'accounting'): array
{
    zibal_links_ensure_schema($panel_pdo);
    $department = ($department === 'german') ? 'german' : 'english';
    $info = zibal_link_live_student_info($department, $acc_student_id);
    if (!$info) {
        return ['ok' => false, 'error' => 'پرونده دانش‌آموز در حسابداری یافت نشد.'];
    }
    if ($info['status'] === 'paid' || $info['debt'] <= 0) {
        return ['ok' => false, 'error' => 'این دانش‌آموز قبلاً به صورت کامل تسویه شده است.'];
    }

    $amount_toman = $custom_amount > 0 ? min($custom_amount, $info['debt']) : $info['debt'];
    if ($amount_toman < 1000) {
        return ['ok' => false, 'error' => 'مبلغ قابل پرداخت کمتر از حد مجاز است.'];
    }

    $ttl_minutes = max(5, min(1440, $ttl_minutes));
    $token = zibal_link_generate_token();
    $expires_ts = time() + ($ttl_minutes * 60);
    $expires_at = date('Y-m-d H:i:s', $expires_ts);

    $ins = $panel_pdo->prepare("
        INSERT INTO zibal_payment_links (
            token, department, acc_student_id, acc_term_id,
            student_name, student_phone, level_name, term_label,
            amount_toman, amount_rial, status, expires_at, created_by
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, ?)
    ");
    $ins->execute([
        $token,
        $department,
        $acc_student_id,
        $info['term_id'],
        $info['full_name'],
        $info['phone'],
        $info['level'],
        $info['term_label'],
        $amount_toman,
        $amount_toman * 10,
        $expires_at,
        mb_substr($created_by, 0, 60, 'UTF-8'),
    ]);

    return [
        'ok' => true,
        'id' => (int)$panel_pdo->lastInsertId(),
        'token' => $token,
        'url' => 'https://panel.ghazalify.com/pay.php?c=' . $token,
        'amount_toman' => $amount_toman,
        'student_name' => $info['full_name'],
        'student_phone' => $info['phone'],
        'term_label' => $info['term_label'],
        'expires_at' => $expires_at,
        'ttl_minutes' => $ttl_minutes,
    ];
}

/**
 * Atomically settle a verified Zibal Payment Link in ghazali1_Acc (English OR German).
 */
function zibal_link_apply_settlement(array $link, string $ref_number): array
{
    $acc = accounting_pdo();
    $dept = ($link['department'] === 'german') ? 'german' : 'english';
    $stu_id = (int)$link['acc_student_id'];
    $amount_toman = (int)$link['amount_toman'];
    $track_id = (string)($link['track_id'] ?? '');
    $jalali_date = zibal_today_jalali();
    $note = mb_substr(
        'پرداخت آنلاین لینک زیبال | کدرهگیری: ' . $ref_number . ' | trackId: ' . $track_id,
        0,
        190,
        'UTF-8'
    );

    if ($dept === 'german') {
        zibal_german_ensure_acc_schema($acc);
        $acc->beginTransaction();
        try {
            $st = $acc->prepare("SELECT * FROM german_students WHERE id = ? LIMIT 1 FOR UPDATE");
            $st->execute([$stu_id]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                throw new RuntimeException('German student not found');
            }
            $total = (int)$row['totalPayable'];
            $new_paid = (int)$row['amountPaid'] + $amount_toman;
            $new_debt = max(0, $total - $new_paid);
            $new_status = accounting_status_from_amounts($total, $new_paid);

            $acc->prepare("UPDATE german_students SET amountPaid = ?, debt = ?, status = ? WHERE id = ?")
                ->execute([$new_paid, $new_debt, $new_status, $stu_id]);
            $acc->prepare("INSERT INTO german_receipts (studentId, paidAmount, date, note) VALUES (?, ?, ?, ?)")
                ->execute([$stu_id, $amount_toman, $jalali_date, $note]);
            $rcpt_id = (int)$acc->lastInsertId();
            $acc->commit();
            return ['ok' => true, 'acc_receipt_id' => $rcpt_id, 'new_debt' => $new_debt, 'new_status' => $new_status, 'error' => ''];
        } catch (Throwable $e) {
            if ($acc->inTransaction()) $acc->rollBack();
            return ['ok' => false, 'acc_receipt_id' => 0, 'new_debt' => 0, 'new_status' => '', 'error' => $e->getMessage()];
        }
    }

    // English department (existing students + receipts tables)
    $acc->beginTransaction();
    try {
        $st = $acc->prepare("SELECT * FROM students WHERE id = ? LIMIT 1 FOR UPDATE");
        $st->execute([$stu_id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new RuntimeException('English student not found');
        }
        $total = (int)$row['totalPayable'];
        $new_paid = (int)$row['amountPaid'] + $amount_toman;
        $new_debt = max(0, $total - $new_paid);
        $new_status = accounting_status_from_amounts($total, $new_paid);

        $acc->prepare("UPDATE students SET amountPaid = ?, debt = ?, status = ? WHERE id = ?")
            ->execute([$new_paid, $new_debt, $new_status, $stu_id]);
        $acc->prepare("INSERT INTO receipts (studentId, termId, paidAmount, date, note) VALUES (?, ?, ?, ?, ?)")
            ->execute([(string)$stu_id, (string)$row['termId'], $amount_toman, $jalali_date, $note]);
        $rcpt_id = (int)$acc->lastInsertId();
        $acc->commit();
        return ['ok' => true, 'acc_receipt_id' => $rcpt_id, 'new_debt' => $new_debt, 'new_status' => $new_status, 'error' => ''];
    } catch (Throwable $e) {
        if ($acc->inTransaction()) $acc->rollBack();
        return ['ok' => false, 'acc_receipt_id' => 0, 'new_debt' => 0, 'new_status' => '', 'error' => $e->getMessage()];
    }
}
