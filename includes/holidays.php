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
        try {
            ghazal_holidays_ensure_schema($pdo);
            $rows = $pdo->query("SELECT holiday_date, label FROM academy_holidays")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $r) {
                $d = trim((string)($r['holiday_date'] ?? ''));
                if ($d !== '' && $d !== '0000-00-00') {
                    $db_cache[$d] = (string)($r['label'] ?? 'تعطیل آموزشگاه');
                }
            }
        } catch (Throwable $e) {
            $db_cache = [];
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
