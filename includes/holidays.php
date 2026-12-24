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
