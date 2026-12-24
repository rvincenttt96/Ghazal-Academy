<?php
/**
 * Automatic & Dry-Run Storage Cleanup for Ended Terms & Off-Calendar Classes
 * - Normal classes: cleaned after their term ends (is_archived=1 or ends_on < today).
 * - Off-calendar classes (is_off_calendar=1): cleaned ONLY after their own computed last session date < today.
 * - Never touches active/upcoming terms (e.g. Winter 1), never touches DB grades/reviews, quiz-books, avatars, or german-receipts.
 */

require_once __DIR__ . '/terms.php';
require_once __DIR__ . '/qc.php';
require_once __DIR__ . '/assignments.php';

function storage_cleanup_class_status(PDO $pdo, array $c, string $today_ymd): array {
    $is_deleted = !empty($c['is_deleted']);
    $is_offcal = !empty($c['is_off_calendar']);
    $term_archived = !empty($c['term_is_archived']);
    $class_archived = !empty($c['is_archived']);
    $term_starts = trim((string)($c['starts_on'] ?? ''));
    $term_ends = trim((string)($c['ends_on'] ?? ''));
    if ($term_starts === '0000-00-00') $term_starts = '';
    if ($term_ends === '0000-00-00') $term_ends = '';

    if ($is_offcal) {
        $sessions = eas_compute_class_session_dates($pdo, $c);
        $last_ymd = '';
        foreach ($sessions as $s) {
            $d = (string)($s['date_ymd'] ?? '');
            if ($d !== '' && $d > $last_ymd) $last_ymd = $d;
            $m = (string)($s['makeup_ymd'] ?? '');
            if ($m !== '' && $m > $last_ymd) $last_ymd = $m;
        }
        if ($last_ymd === '') {
            // Never delete an off-calendar class whose end date cannot be verified
            return ['ended' => false, 'reason' => 'offcal_unknown_end', 'end_ymd' => ''];
        }
        if ($last_ymd < $today_ymd) {
            return ['ended' => true, 'reason' => 'offcal_ended', 'end_ymd' => $last_ymd];
        }
        return ['ended' => false, 'reason' => 'offcal_active', 'end_ymd' => $last_ymd];
    }

    // Normal on-calendar class: NEVER delete files while parent term is active or upcoming
    if ($term_starts !== '' && $term_starts > $today_ymd && !$term_archived) {
        return ['ended' => false, 'reason' => 'term_upcoming', 'end_ymd' => $term_ends];
    }
    if (!$term_archived && ($term_ends === '' || $term_ends >= $today_ymd)) {
        return ['ended' => false, 'reason' => 'term_active', 'end_ymd' => $term_ends];
    }
    if ($is_deleted || $term_archived || $class_archived || ($term_ends !== '' && $term_ends < $today_ymd)) {
        return ['ended' => true, 'reason' => $term_archived ? 'archived' : 'term_ended', 'end_ymd' => $term_ends];
    }
    return ['ended' => false, 'reason' => 'term_active', 'end_ymd' => $term_ends];
}

/**
 * Scan ended classes and return full dry-run report (never deletes anything).
 */
function storage_cleanup_scan(PDO $pdo): array {
    $today_ymd = date('Y-m-d');
    $asg_dir = dirname(__DIR__) . '/uploads/assignments';
    $tpv_dir = dirname(__DIR__) . '/uploads/term-plan-voices';

    $sql = "
        SELECT c.id, c.title, c.term_id, c.class_type, c.schedule, c.schedule_type,
               c.class_time, c.is_off_calendar, c.custom_start_date, c.total_sessions,
               c.sessions_per_week, c.week_days, c.created_at, c.is_deleted, c.is_archived,
               t.title AS term_title, t.starts_on, t.ends_on, t.is_archived AS term_is_archived,
               e.session_dates_json, e.makeup_sessions_json,
               e.session_1, e.session_2, e.session_3, e.session_4, e.session_5,
               e.session_6, e.session_7, e.session_8, e.session_9, e.session_10,
               e.session_11, e.session_12, e.session_13
        FROM classes c
        LEFT JOIN terms t ON t.id = c.term_id
        LEFT JOIN eas_management e ON e.class_id = c.id
        ORDER BY c.term_id ASC, c.id ASC
    ";
    $classes = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

    $class_meta = [];
    $ended_class_ids = [];
    $protected_class_ids = [];

    foreach ($classes as $c) {
        $cid = (int)$c['id'];
        $st = storage_cleanup_class_status($pdo, $c, $today_ymd);
        $class_meta[$cid] = [
            'class_id' => $cid,
            'title' => (string)($c['title'] ?? ''),
            'term_id' => (int)($c['term_id'] ?? 0),
            'term_title' => (string)($c['term_title'] ?? 'بدون ترم'),
            'is_off_calendar' => !empty($c['is_off_calendar']),
            'ended' => $st['ended'],
            'reason' => $st['reason'],
            'end_ymd' => $st['end_ymd'],
        ];
        if ($st['ended']) {
            $ended_class_ids[$cid] = true;
        } else {
            $protected_class_ids[$cid] = true;
        }
    }

    // Collect all DB-referenced assignment files and term-plan voice files
    $protected_paths = [];
    $candidate_files = []; // path => ['class_id', 'category', 'size']

    $register = function (int $cid, string $full_path, string $category) use (
        $ended_class_ids,
        &$protected_paths,
        &$candidate_files
    ) {
        $real = @realpath($full_path);
        if (!$real || !is_file($real)) {
            return;
        }
        if (empty($ended_class_ids[$cid])) {
            $protected_paths[$real] = true;
            return;
        }
        if (!isset($candidate_files[$real])) {
            $candidate_files[$real] = [
                'path' => $real,
                'class_id' => $cid,
                'category' => $category,
                'size' => (int)@filesize($real),
            ];
        }
    };

    // 1. assignment_submission_files
    try {
        $q = $pdo->query("
            SELECT a.class_id, f.stored_name
            FROM assignment_submission_files f
            JOIN assignments a ON a.id = f.assignment_id
            WHERE f.stored_name IS NOT NULL AND f.stored_name <> ''
        ");
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $base = basename((string)$r['stored_name']);
            if ($base !== '') {
                $register((int)$r['class_id'], $asg_dir . '/' . $base, 'assignment_student');
            }
        }
    } catch (Throwable $e) {}

    // 2. assignment_submissions (legacy single file column)
    try {
        $q = $pdo->query("
            SELECT class_id, stored_name
            FROM assignment_submissions
            WHERE stored_name IS NOT NULL AND stored_name <> ''
        ");
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $base = basename((string)$r['stored_name']);
            if ($base !== '') {
                $register((int)$r['class_id'], $asg_dir . '/' . $base, 'assignment_student');
            }
        }
    } catch (Throwable $e) {}

    // 3. assignments (teacher attachment)
    try {
        $q = $pdo->query("
            SELECT class_id, teacher_stored_name
            FROM assignments
            WHERE teacher_stored_name IS NOT NULL AND teacher_stored_name <> ''
        ");
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $base = basename((string)$r['teacher_stored_name']);
            if ($base !== '') {
                $register((int)$r['class_id'], $asg_dir . '/' . $base, 'assignment_teacher');
            }
        }
    } catch (Throwable $e) {}

    // 4. term_plan_voice (teacher voice plan)
    try {
        $q = $pdo->query("
            SELECT class_id, audio_path
            FROM term_plan_voice
            WHERE audio_path IS NOT NULL AND audio_path <> ''
        ");
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $base = basename((string)$r['audio_path']);
            if ($base !== '') {
                $register((int)$r['class_id'], $tpv_dir . '/' . $base, 'term_plan_voice');
            }
        }
    } catch (Throwable $e) {}

    // Also match replaced old voice files on disk named tp_voice_{class_id}_... for ended classes
    if (is_dir($tpv_dir)) {
        foreach (scandir($tpv_dir) as $fn) {
            if (preg_match('/^tp_voice_(\d+)_/', $fn, $m)) {
                $cid = (int)$m[1];
                if (isset($class_meta[$cid])) {
                    $register($cid, $tpv_dir . '/' . $fn, 'term_plan_voice');
                }
            }
        }
    }

    // Filter out any file referenced by a protected class
    $to_delete = [];
    $by_term = [];
    $offcal_ended = [];
    $offcal_protected = [];
    $total_bytes = 0;
    $cat_totals = [
        'assignment_student' => ['files' => 0, 'bytes' => 0],
        'assignment_teacher' => ['files' => 0, 'bytes' => 0],
        'term_plan_voice' => ['files' => 0, 'bytes' => 0],
    ];

    foreach ($candidate_files as $real => $item) {
        if (isset($protected_paths[$real])) {
            continue;
        }
        $to_delete[] = $item;
        $cid = $item['class_id'];
        $meta = $class_meta[$cid] ?? ['term_id' => 0, 'term_title' => 'نامشخص', 'title' => '#' . $cid, 'is_off_calendar' => false, 'end_ymd' => ''];
        $tid = (int)$meta['term_id'];
        $tkey = $tid . '|' . $meta['term_title'];
        if (!isset($by_term[$tkey])) {
            $by_term[$tkey] = [
                'term_id' => $tid,
                'term_title' => $meta['term_title'],
                'files' => 0,
                'bytes' => 0,
                'classes' => [],
            ];
        }
        $by_term[$tkey]['files']++;
        $by_term[$tkey]['bytes'] += $item['size'];
        $by_term[$tkey]['classes'][$cid] = $meta['title'];

        if (!empty($meta['is_off_calendar'])) {
            if (!isset($offcal_ended[$cid])) {
                $offcal_ended[$cid] = [
                    'class_id' => $cid,
                    'title' => $meta['title'],
                    'term_title' => $meta['term_title'],
                    'end_ymd' => $meta['end_ymd'],
                    'files' => 0,
                    'bytes' => 0,
                ];
            }
            $offcal_ended[$cid]['files']++;
            $offcal_ended[$cid]['bytes'] += $item['size'];
        }

        $cat = $item['category'];
        if (isset($cat_totals[$cat])) {
            $cat_totals[$cat]['files']++;
            $cat_totals[$cat]['bytes'] += $item['size'];
        }
        $total_bytes += $item['size'];
    }

    // Summary of protected terms & protected off-calendar classes for transparency
    $protected_terms = [];
    foreach ($class_meta as $cid => $m) {
        if (!$m['ended']) {
            $protected_terms[$m['term_id']] = $m['term_title'];
            if ($m['is_off_calendar']) {
                $offcal_protected[] = [
                    'class_id' => $cid,
                    'title' => $m['title'],
                    'term_title' => $m['term_title'],
                    'end_ymd' => $m['end_ymd'],
                ];
            }
        }
    }

    $terms_summary = [];
    foreach ($by_term as $row) {
        $terms_summary[] = [
            'term_id' => $row['term_id'],
            'term_title' => $row['term_title'],
            'class_count' => count($row['classes']),
            'classes' => array_values($row['classes']),
            'files' => $row['files'],
            'mb' => round($row['bytes'] / 1048576, 2),
        ];
    }

    foreach ($cat_totals as &$ct) {
        $ct['mb'] = round($ct['bytes'] / 1048576, 2);
    }
    unset($ct);

    foreach ($offcal_ended as &$oe) {
        $oe['mb'] = round($oe['bytes'] / 1048576, 2);
    }
    unset($oe);

    return [
        'today_ymd' => $today_ymd,
        'total_files' => count($to_delete),
        'total_mb' => round($total_bytes / 1048576, 2),
        'categories' => $cat_totals,
        'by_term' => $terms_summary,
        'offcal_ended' => array_values($offcal_ended),
        'offcal_protected' => $offcal_protected,
        'protected_terms' => $protected_terms,
        'protected_files_count' => count($protected_paths),
        'files' => $to_delete,
    ];
}

function storage_cleanup_execute(PDO $pdo): array {
    $scan = storage_cleanup_scan($pdo);
    $deleted = 0;
    $freed = 0;
    $failed = 0;
    foreach ($scan['files'] as $f) {
        $p = $f['path'];
        if (is_file($p) && @unlink($p)) {
            $deleted++;
            $freed += (int)$f['size'];
        } else {
            $failed++;
        }
    }
    return [
        'ok' => true,
        'today_ymd' => $scan['today_ymd'],
        'deleted_files' => $deleted,
        'failed_files' => $failed,
        'freed_mb' => round($freed / 1048576, 2),
        'by_term' => $scan['by_term'],
        'protected_terms' => $scan['protected_terms'],
    ];
}
