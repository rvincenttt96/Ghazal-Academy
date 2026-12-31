<?php
/**
 * Ghazal Academy Official & Custom Holidays Calendar
 * - Automatically skips official holidays in session date generation, Roll Call alerts, and QC SMS/scoring.
 * - Supports additional custom/emergency holidays (e.g. snow days) via `academy_holidays` table.
 */

if (!function_exists('jalali_parse_any_date')) {
    require_once __DIR__ . '/jalali.php';
}

/**
 * Built-in official Ghazal Academy holidays (Jalali YYYY-MM-DD => Persian label).
 * Converted dynamically to Gregorian YYYY-MM-DD via jalali_parse_any_date() to avoid manual date-conversion drift.
 */
function ghazal_builtin_holidays_jalali(): array {
    return [
        // زمستان ۱ (۱۴۰۵)
        '1405-10-02' => 'تعطیل رسمی (زمستان ۱)',
        '1405-10-03' => 'تعطیل آموزشگاه (زمستان ۱)',
        '1405-10-16' => 'تعطیل رسمی (زمستان ۱)',

        // زمستان ۲ (۱۴۰۵)
        '1405-11-04' => 'تعطیل رسمی (زمستان ۲)',
        '1405-11-05' => 'تعطیل آموزشگاه (زمستان ۲)',
        '1405-11-22' => 'تعطیل رسمی ۲۲ بهمن (زمستان ۲)',
    ];
}

function ghazal_holidays_ensure_schema(PDO $pdo): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS academy_holidays (
                holiday_date DATE NOT NULL PRIMARY KEY,
                label VARCHAR(160) NOT NULL DEFAULT '',
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    } catch (Throwable $e) {
        error_log('ghazal_holidays_ensure_schema: ' . $e->getMessage());
    }
}

/**
 * Returns associative map [ 'YYYY-MM-DD' => 'label' ] of all active holidays (built-in + DB).
 */
function ghazal_holidays_map(?PDO $pdo = null): array {
    static $builtin_cache = null;
    static $db_cache = null;

    if ($builtin_cache === null) {
        $builtin_cache = [];
        foreach (ghazal_builtin_holidays_jalali() as $jdate => $label) {
            $ymd = jalali_parse_any_date($jdate);
            if ($ymd && preg_match('/^\d{4}-\d{2}-\d{2}$/', $ymd)) {
                $builtin_cache[$ymd] = $label;
            }
        }
    }

    if ($pdo instanceof PDO && $db_cache === null) {
        $db_cache = [];
        $GLOBALS['ghazal_academy_holiday_dates'] = [];
        try {
            ghazal_holidays_ensure_schema($pdo);
            $rows = $pdo->query("SELECT holiday_date, label FROM academy_holidays")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $r) {
                $d = trim((string)($r['holiday_date'] ?? ''));
                if ($d !== '' && $d !== '0000-00-00') {
                    $db_cache[$d] = (string)($r['label'] ?? 'تعطیل آموزشگاه');
                    $GLOBALS['ghazal_academy_holiday_dates'][$d] = true;
                }
            }
        } catch (Throwable $e) {
            $db_cache = [];
            $GLOBALS['ghazal_academy_holiday_dates'] = [];
        }
    }

    return $db_cache ? array_merge($builtin_cache, $db_cache) : $builtin_cache;
}

function ghazal_is_holiday(string $ymd, ?PDO $pdo = null): bool {
    $ymd = trim($ymd);
    if ($ymd === '') return false;
    $map = ghazal_holidays_map($pdo);
    return isset($map[$ymd]);
}

function ghazal_holiday_label(string $ymd, ?PDO $pdo = null): string {
    $map = ghazal_holidays_map($pdo);
    return $map[$ymd] ?? '';
}

function ghazal_holiday_jalali(string $ymd): string {
    $parts = function_exists('jalali_from_ymd') ? jalali_from_ymd($ymd) : null;
    if (!$parts) {
        return $ymd;
    }
    return $parts[0] . '/' . str_pad((string)$parts[1], 2, '0', STR_PAD_LEFT) . '/' . str_pad((string)$parts[2], 2, '0', STR_PAD_LEFT);
}

/**
 * تعطیل اعلام‌شده توسط آموزشگاه، جدا از تعطیل رسمی تقویم.
 */
function ghazal_holiday_is_academy(string $ymd, ?PDO $pdo = null): bool {
    $ymd = trim($ymd);
    if ($ymd === '' || !ghazal_is_holiday($ymd, $pdo)) {
        return false;
    }
    if (!empty($GLOBALS['ghazal_academy_holiday_dates'][$ymd])) {
        return true;
    }
    $label = ghazal_holiday_label($ymd, $pdo);
    return strpos($label, 'آموزشگاه') !== false;
}

function ghazal_academy_holidays_list(PDO $pdo): array {
    ghazal_holidays_ensure_schema($pdo);
    $out = [];
    try {
        $rows = $pdo->query("SELECT holiday_date, label FROM academy_holidays ORDER BY holiday_date ASC")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return [];
    }
    foreach ($rows as $row) {
        $ymd = trim((string)($row['holiday_date'] ?? ''));
        if ($ymd === '' || $ymd === '0000-00-00') {
            continue;
        }
        $out[] = [
            'ymd' => $ymd,
            'jalali' => ghazal_holiday_jalali($ymd),
            'label' => (string)($row['label'] ?? 'تعطیل آموزشگاه'),
        ];
    }
    return $out;
}

function ghazal_academy_holiday_add(PDO $pdo, string $raw_date): array {
    $ymd = jalali_parse_any_date($raw_date);
    if (!$ymd || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $ymd)) {
        throw new Exception('تاریخ تعطیلی نامعتبر است.');
    }
    $builtin = [];
    foreach (ghazal_builtin_holidays_jalali() as $jdate => $label) {
        $builtin_ymd = jalali_parse_any_date($jdate);
        if ($builtin_ymd) {
            $builtin[$builtin_ymd] = $label;
        }
    }
    if (isset($builtin[$ymd])) {
        throw new Exception('این تاریخ از قبل در تقویم تعطیلی ثبت شده است.');
    }
    ghazal_holidays_ensure_schema($pdo);
    $stmt = $pdo->prepare("
        INSERT INTO academy_holidays (holiday_date, label)
        VALUES (?, ?)
        ON DUPLICATE KEY UPDATE label = VALUES(label)
    ");
    $stmt->execute([$ymd, 'تعطیل آموزشگاه']);
    return [
        'ymd' => $ymd,
        'jalali' => ghazal_holiday_jalali($ymd),
        'label' => 'تعطیل آموزشگاه',
    ];
}

function ghazal_academy_holiday_remove(PDO $pdo, string $raw_date): void {
    $ymd = jalali_parse_any_date($raw_date);
    if (!$ymd || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $ymd)) {
        throw new Exception('تاریخ تعطیلی نامعتبر است.');
    }
    ghazal_holidays_ensure_schema($pdo);
    $stmt = $pdo->prepare("DELETE FROM academy_holidays WHERE holiday_date = ?");
    $stmt->execute([$ymd]);
}

function ghazal_holiday_holds_ensure_schema(PDO $pdo): void {
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        $col = $pdo->query("SHOW COLUMNS FROM eas_management LIKE 'holiday_holds_json'")->fetch();
        if (!$col) {
            $pdo->exec("ALTER TABLE eas_management ADD COLUMN holiday_holds_json TEXT NULL");
        }
    } catch (Throwable $e) {
        error_log('ghazal_holiday_holds_ensure_schema: ' . $e->getMessage());
    }
}

function ghazal_holiday_holds_map($raw): array {
    if (is_array($raw)) {
        $decoded = $raw;
    } else {
        $decoded = json_decode((string)$raw, true);
    }
    if (!is_array($decoded)) {
        return [];
    }
    $out = [];
    foreach ($decoded as $key => $val) {
        $ymd = trim((string)$key);
        if (function_exists('jalali_parse_any_date')) {
            $parsed = jalali_parse_any_date($ymd);
            if ($parsed) {
                $ymd = $parsed;
            }
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $ymd)) {
            continue;
        }
        if ((string)$val === '1' || $val === 1 || $val === true) {
            $out[$ymd] = 1;
        }
    }
    return $out;
}

function ghazal_class_holiday_is_held(array $class, string $ymd, ?PDO $pdo = null): bool {
    $ymd = trim($ymd);
    if ($ymd === '') {
        return false;
    }
    $raw = $class['holiday_holds_json'] ?? null;
    if (($raw === null || $raw === '') && $pdo instanceof PDO) {
        $cid = (int)($class['id'] ?? $class['main_class_id'] ?? $class['class_id'] ?? 0);
        if ($cid > 0) {
            static $cache = [];
            if (!array_key_exists($cid, $cache)) {
                $cache[$cid] = '';
                try {
                    ghazal_holiday_holds_ensure_schema($pdo);
                    $st = $pdo->prepare("SELECT holiday_holds_json FROM eas_management WHERE class_id = ? LIMIT 1");
                    $st->execute([$cid]);
                    $cache[$cid] = (string)($st->fetchColumn() ?: '');
                } catch (Throwable $e) {
                    $cache[$cid] = '';
                }
            }
            $raw = $cache[$cid];
        }
    }
    $map = ghazal_holiday_holds_map($raw);
    return !empty($map[$ymd]);
}

function ghazal_holiday_holds_json_for_save($raw, ?PDO $pdo = null): ?string {
    $map = ghazal_holiday_holds_map($raw);
    $clean = [];
    foreach ($map as $ymd => $on) {
        if ($on && ghazal_is_holiday($ymd, $pdo)) {
            $clean[$ymd] = 1;
        }
    }
    return $clean ? json_encode($clean, JSON_UNESCAPED_UNICODE) : null;
}
