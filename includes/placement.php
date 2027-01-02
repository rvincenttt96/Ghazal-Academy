<?php
/**
 * Class placement (کلاس‌بندی): students, instructor, interview date/time, interviewer.
 * Interview fields live on eas_management so EAS stays in sync.
 */

function placement_quote_ident_like(PDO $pdo, $name) {
    return $pdo->quote((string)$name);
}

function placement_table_exists(PDO $pdo, $table) {
    $q = $pdo->quote($table);
    try {
        $row = $pdo->query("SHOW TABLES LIKE $q")->fetch();
        return (bool)$row;
    } catch (Exception $e) {
        return false;
    }
}

function placement_column_exists(PDO $pdo, $table, $column) {
    try {
        $q = placement_quote_ident_like($pdo, $column);
        $tbl = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$table);
        $row = $pdo->query("SHOW COLUMNS FROM `{$tbl}` LIKE $q")->fetch();
        return (bool)$row;
    } catch (Exception $e) {
        return false;
    }
}

function placement_ensure_schema(PDO $pdo) {
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    if (!placement_table_exists($pdo, 'eas_management')) {
        try {
            $pdo->exec("
                CREATE TABLE eas_management (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    class_id INT NOT NULL,
                    interview_date VARCHAR(32) NULL DEFAULT NULL,
                    interview_time VARCHAR(16) NULL DEFAULT NULL,
                    interviewer_name VARCHAR(191) NULL DEFAULT NULL,
                    interviewer_id INT NULL DEFAULT NULL,
                    interview_status TINYINT NOT NULL DEFAULT 0,
                    UNIQUE KEY uq_eas_class (class_id)
                )
            ");
        } catch (Exception $e) {
            error_log('placement eas_management create: ' . $e->getMessage());
        }
        return;
    }
    $alters = [
        'interview_time' => "ALTER TABLE eas_management ADD COLUMN interview_time VARCHAR(16) NULL DEFAULT NULL",
        'interviewer_id' => "ALTER TABLE eas_management ADD COLUMN interviewer_id INT NULL DEFAULT NULL",
    ];
    foreach ($alters as $col => $sql) {
        if (!placement_column_exists($pdo, 'eas_management', $col)) {
            try {
                $pdo->exec($sql);
            } catch (Exception $e) {
                error_log('placement alter ' . $col . ': ' . $e->getMessage());
            }
        }
    }
    if (is_file(__DIR__ . '/term-plan.php')) {
        require_once __DIR__ . '/term-plan.php';
        term_plan_ensure_schema($pdo);
    }
    if (is_file(__DIR__ . '/term-plan-tracks.php')) {
        require_once __DIR__ . '/term-plan-tracks.php';
        if (function_exists('term_plan_tracks_ensure_schema')) {
            term_plan_tracks_ensure_schema($pdo);
        }
        if (function_exists('term_plan_custom_ensure_schema')) {
            term_plan_custom_ensure_schema($pdo);
        }
    }
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS placement_drafts (
                id INT AUTO_INCREMENT PRIMARY KEY,
                term_id INT NOT NULL,
                user_id INT NOT NULL,
                draft_json MEDIUMTEXT NOT NULL,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_placement_draft_term_user (term_id, user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    } catch (Throwable $e) {
        error_log('placement_drafts create: ' . $e->getMessage());
    }
}

function placement_load_draft(PDO $pdo, int $term_id, int $user_id): ?array {
    if ($term_id <= 0 || $user_id <= 0) {
        return null;
    }
    placement_ensure_schema($pdo);
    try {
        $st = $pdo->prepare("SELECT draft_json, updated_at FROM placement_drafts WHERE term_id = ? AND user_id = ? LIMIT 1");
        $st->execute([$term_id, $user_id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row || empty($row['draft_json'])) {
            return null;
        }
        $dec = json_decode((string)$row['draft_json'], true);
        if (!is_array($dec)) {
            return null;
        }
        $dec['server_updated_at'] = (string)($row['updated_at'] ?? '');
        return $dec;
    } catch (Throwable $e) {
        error_log('placement_load_draft: ' . $e->getMessage());
        return null;
    }
}

function placement_save_draft(PDO $pdo, int $term_id, int $user_id, array $draft): array {
    if ($term_id <= 0 || $user_id <= 0) {
        throw new Exception('شناسه ترم یا کاربر نامعتبر است.');
    }
    placement_ensure_schema($pdo);
    $newCards = is_array($draft['new_cards'] ?? null) ? array_values($draft['new_cards']) : [];
    $edits = is_array($draft['edits'] ?? null) ? $draft['edits'] : [];
    if (empty($newCards) && empty($edits)) {
        placement_clear_draft($pdo, $term_id, $user_id);
        return ['cleared' => true, 'updated_at' => date('Y-m-d H:i:s')];
    }
    $clean = [
        'term_id' => $term_id,
        'saved_at' => (int)($draft['saved_at'] ?? (time() * 1000)),
        'new_cards' => $newCards,
        'edits' => $edits,
    ];
    $json = json_encode($clean, JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        throw new Exception('خطا در کدگذاری پیش‌نویس.');
    }
    $pdo->prepare("
        INSERT INTO placement_drafts (term_id, user_id, draft_json, updated_at)
        VALUES (?, ?, ?, NOW())
        ON DUPLICATE KEY UPDATE draft_json = VALUES(draft_json), updated_at = NOW()
    ")->execute([$term_id, $user_id, $json]);
    return ['cleared' => false, 'updated_at' => date('Y-m-d H:i:s')];
}

function placement_clear_draft(PDO $pdo, int $term_id, int $user_id): void {
    if ($term_id <= 0 || $user_id <= 0) {
        return;
    }
    placement_ensure_schema($pdo);
    try {
        $pdo->prepare("DELETE FROM placement_drafts WHERE term_id = ? AND user_id = ?")->execute([$term_id, $user_id]);
    } catch (Throwable $e) {
        error_log('placement_clear_draft: ' . $e->getMessage());
    }
}

function placement_staff_rows(PDO $pdo) {
    return $pdo->query("
        SELECT id, full_name, role
        FROM users
        WHERE is_deleted = 0
          AND role IN ('teacher', 'supervisor')
        ORDER BY role ASC, full_name ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
}

function placement_level_names() {
    try {
        if (!function_exists('accounting_pdo')) {
            require_once __DIR__ . '/accounting.php';
        }
        $rows = accounting_pdo()->query('SELECT name FROM levels ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);
        $out = [];
        foreach ((array)$rows as $name) {
            $name = trim((string)$name);
            if ($name !== '') {
                $out[] = $name;
            }
        }
        return $out;
    } catch (Throwable $e) {
        return [];
    }
}

function placement_teacher_rows(PDO $pdo) {
    return $pdo->query("
        SELECT id, full_name
        FROM users
        WHERE role = 'teacher' AND is_deleted = 0
        ORDER BY full_name ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
}

function placement_student_catalog(PDO $pdo) {
    return $pdo->query("
        SELECT id, full_name, username AS student_code
        FROM users
        WHERE role = 'student' AND is_deleted = 0
        ORDER BY full_name ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
}

function placement_normalize_time($raw) {
    $raw = trim((string)$raw);
    if ($raw === '') {
        return '';
    }
    $map = ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9',
            '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9'];
    $raw = strtr($raw, $map);
    if (preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?$/', $raw, $m)) {
        $h = (int)$m[1];
        $i = (int)$m[2];
        if ($h > 23 || $i > 59) {
            return '';
        }
        return sprintf('%02d:%02d', $h, $i);
    }
    return '';
}

function placement_schedule_for_time_input($raw) {
    $direct = placement_normalize_time($raw);
    if ($direct !== '') {
        return $direct;
    }
    $raw = trim((string)$raw);
    if ($raw === '') {
        return '';
    }
    $map = ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9',
            '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9'];
    $raw = strtr($raw, $map);
    $raw = str_replace(['.', '–', '—'], [':', '-', '-'], $raw);
    if (preg_match('/(\d{1,2}):(\d{2})/', $raw, $m)) {
        return placement_normalize_time($m[1] . ':' . $m[2]);
    }
    if (preg_match('/^(\d{1,2})$/', $raw, $m)) {
        return placement_normalize_time($m[1] . ':00');
    }
    return '';
}

function placement_ids_same($a, $b) {
    $a = array_values(array_unique(array_map('intval', (array)$a)));
    $b = array_values(array_unique(array_map('intval', (array)$b)));
    sort($a);
    sort($b);
    return $a === $b;
}

function placement_emit_json(array $payload) {
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        $json = json_encode(['success' => false, 'message' => 'پاسخ ساخته نشد.'], JSON_UNESCAPED_UNICODE);
    }
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Length: ' . strlen($json));
        header('Connection: close');
    }
    echo $json;
    while (ob_get_level() > 0) {
        @ob_end_flush();
    }
    @flush();
    if (function_exists('fastcgi_finish_request')) {
        @fastcgi_finish_request();
    }
}

function placement_int_ids($raw) {
    if (!is_array($raw)) {
        return [];
    }
    $out = [];
    foreach ($raw as $id) {
        $id = (int)$id;
        if ($id > 0) {
            $out[$id] = $id;
        }
    }
    return array_values($out);
}

function placement_class_student_ids(PDO $pdo, $class_id) {
    $stmt = $pdo->prepare("SELECT user_id FROM class_students WHERE class_id = ?");
    $stmt->execute([(int)$class_id]);
    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

function placement_set_students(PDO $pdo, $class_id, array $student_ids) {
    $class_id = (int)$class_id;
    $wanted = placement_int_ids($student_ids);
    $existing = placement_class_student_ids($pdo, $class_id);

    $to_remove = array_values(array_diff($existing, $wanted));
    $to_add = array_values(array_diff($wanted, $existing));

    if ($to_remove) {
        $ph = implode(',', array_fill(0, count($to_remove), '?'));
        $del = $pdo->prepare("DELETE FROM class_students WHERE class_id = ? AND user_id IN ($ph)");
        $del->execute(array_merge([$class_id], $to_remove));
    }
    if ($to_add) {
        $ins = $pdo->prepare("INSERT INTO class_students (class_id, user_id) VALUES (?, ?)");
        foreach ($to_add as $uid) {
            $ins->execute([$class_id, (int)$uid]);
        }
    }
}

function placement_eas_row(PDO $pdo, $class_id) {
    if (!placement_table_exists($pdo, 'eas_management')) {
        return [];
    }
    $stmt = $pdo->prepare("SELECT * FROM eas_management WHERE class_id = ? LIMIT 1");
    $stmt->execute([(int)$class_id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: [];
}

function placement_upsert_interview(PDO $pdo, $class_id, $interview_date, $interview_time, $interviewer_id, $interviewer_name) {
    placement_ensure_schema($pdo);
    $class_id = (int)$class_id;
    $interview_date = trim((string)$interview_date);
    $interview_time = placement_normalize_time($interview_time);
    $interviewer_id = (int)$interviewer_id;
    if ($interviewer_id <= 0) {
        $interviewer_id = null;
    }
    $interviewer_name = trim((string)$interviewer_name);

    $existing = placement_eas_row($pdo, $class_id);
    $has_time = placement_column_exists($pdo, 'eas_management', 'interview_time');
    $has_iid = placement_column_exists($pdo, 'eas_management', 'interviewer_id');

    if ($existing) {
        $sets = ['interview_date = ?', 'interviewer_name = ?'];
        $params = [$interview_date !== '' ? $interview_date : null, $interviewer_name !== '' ? $interviewer_name : null];
        if ($has_time) {
            $sets[] = 'interview_time = ?';
            $params[] = $interview_time !== '' ? $interview_time : null;
        }
        if ($has_iid) {
            $sets[] = 'interviewer_id = ?';
            $params[] = $interviewer_id;
        }
        $params[] = $class_id;
        $pdo->prepare('UPDATE eas_management SET ' . implode(', ', $sets) . ' WHERE class_id = ?')->execute($params);
        return;
    }

    $cols = ['class_id', 'interview_date', 'interviewer_name'];
    $vals = [$class_id, $interview_date !== '' ? $interview_date : null, $interviewer_name !== '' ? $interviewer_name : null];
    if ($has_time) {
        $cols[] = 'interview_time';
        $vals[] = $interview_time !== '' ? $interview_time : null;
    }
    if ($has_iid) {
        $cols[] = 'interviewer_id';
        $vals[] = $interviewer_id;
    }
    $ph = implode(', ', array_fill(0, count($cols), '?'));
    $pdo->prepare('INSERT INTO eas_management (' . implode(', ', $cols) . ') VALUES (' . $ph . ')')->execute($vals);
}

function placement_interviewer_name(PDO $pdo, $interviewer_id) {
    $interviewer_id = (int)$interviewer_id;
    if ($interviewer_id <= 0) {
        return '';
    }
    $stmt = $pdo->prepare("SELECT full_name FROM users WHERE id = ? AND is_deleted = 0 LIMIT 1");
    $stmt->execute([$interviewer_id]);
    return trim((string)$stmt->fetchColumn());
}

function placement_load_term_classes(PDO $pdo, $term_id) {
    placement_ensure_schema($pdo);
    $term_id = (int)$term_id;
    $eas_bits = '';
    if (placement_table_exists($pdo, 'eas_management')) {
        $eas_bits = ', e.interview_date, e.interviewer_name';
        if (placement_column_exists($pdo, 'eas_management', 'interview_status')) {
            $eas_bits .= ', e.interview_status';
        }
        if (placement_column_exists($pdo, 'eas_management', 'interview_time')) {
            $eas_bits .= ', e.interview_time';
        }
        if (placement_column_exists($pdo, 'eas_management', 'interviewer_id')) {
            $eas_bits .= ', e.interviewer_id';
        }
    }
    $join_eas = placement_table_exists($pdo, 'eas_management')
        ? 'LEFT JOIN eas_management e ON e.class_id = c.id'
        : '';
    $stmt = $pdo->prepare("
        SELECT
            c.id,
            c.title,
            c.schedule,
            c.schedule_type,
            c.class_type,
            c.online_link,
            c.teacher_id,
            c.is_off_calendar,
            c.custom_start_date,
            c.total_sessions,
            c.sessions_per_week,
            c.week_days,
            c.forward_next,
            u.full_name AS teacher_name
            $eas_bits
        FROM classes c
        LEFT JOIN users u ON c.teacher_id = u.id
        $join_eas
        WHERE c.term_id = ?
          AND c.is_deleted = 0
          AND (c.is_archived = 0 OR c.is_archived IS NULL)
        ORDER BY
            CASE WHEN c.schedule_type = 'odd' THEN 1 ELSE 2 END,
            c.schedule,
            c.id
    ");
    $stmt->execute([$term_id]);
    $classes = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!$classes) {
        return [];
    }

    $ids = array_map(static function ($row) {
        return (int)$row['id'];
    }, $classes);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $st = $pdo->prepare("
        SELECT cs.class_id, u.id, u.full_name, u.username AS student_code
        FROM class_students cs
        JOIN users u ON u.id = cs.user_id
        WHERE cs.class_id IN ($placeholders)
          AND u.role = 'student'
          AND u.is_deleted = 0
        ORDER BY u.full_name
    ");
    $st->execute($ids);
    $by_class = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $cid = (int)$row['class_id'];
        if (!isset($by_class[$cid])) {
            $by_class[$cid] = [];
        }
        $by_class[$cid][] = [
            'id' => (int)$row['id'],
            'full_name' => (string)$row['full_name'],
            'student_code' => (string)$row['student_code'],
        ];
    }

    foreach ($classes as &$class) {
        $cid = (int)$class['id'];
        $class['students'] = $by_class[$cid] ?? [];
        $class['interview_time'] = placement_normalize_time($class['interview_time'] ?? '');
        $class['teacher_id'] = (int)($class['teacher_id'] ?? 0);
        $class['interviewer_id'] = (int)($class['interviewer_id'] ?? 0);
        $class['is_off_calendar'] = (int)($class['is_off_calendar'] ?? 0);
        $class['custom_start_date'] = (string)($class['custom_start_date'] ?? '');
        if ($class['custom_start_date'] !== '' && function_exists('qc_format_jalali')) {
            $class['custom_start_date_jalali'] = qc_format_jalali($class['custom_start_date']);
        } else {
            $class['custom_start_date_jalali'] = '';
        }
        $class['total_sessions'] = !empty($class['total_sessions']) ? (int)$class['total_sessions'] : 13;
        $class['sessions_per_week'] = !empty($class['sessions_per_week']) ? (int)$class['sessions_per_week'] : 2;
        $class['week_days'] = (string)($class['week_days'] ?? '');
        $class['forward_next'] = (int)($class['forward_next'] ?? 0);
    }
    unset($class);
    return $classes;
}

function placement_term_sort_key(array $term) {
    $on = trim((string)($term['starts_on'] ?? ''));
    if ($on === '' || $on === '0000-00-00') {
        $on = '0000-01-01';
    }
    return $on . ':' . str_pad((string)((int)($term['id'] ?? 0)), 8, '0', STR_PAD_LEFT);
}

function placement_previous_term(PDO $pdo, array $active) {
    $active_id = (int)($active['id'] ?? 0);
    if ($active_id <= 0) {
        return null;
    }
    if (function_exists('term_row_is_upcoming') && term_row_is_upcoming($active) && function_exists('term_open_rows')) {
        $teaching = term_pick_teaching(term_open_rows($pdo));
        if ($teaching && (int)($teaching['id'] ?? 0) !== $active_id) {
            return $teaching;
        }
    }
    $rows = $pdo->query("
        SELECT *
        FROM terms
        WHERE (is_deleted = 0 OR is_deleted IS NULL)
          AND id <> " . $active_id . "
    ")->fetchAll(PDO::FETCH_ASSOC);
    $active_key = placement_term_sort_key($active);
    $best = null;
    $best_key = '';
    foreach ($rows as $row) {
        $key = placement_term_sort_key($row);
        if ($key >= $active_key) {
            continue;
        }
        if ($best === null || $key > $best_key) {
            $best = $row;
            $best_key = $key;
        }
    }
    return $best;
}

function placement_class_copy_payload(array $class) {
    $students = [];
    foreach ($class['students'] ?? [] as $st) {
        $students[] = [
            'id' => (int)($st['id'] ?? 0),
            'full_name' => (string)($st['full_name'] ?? ''),
            'student_code' => (string)($st['student_code'] ?? ''),
        ];
    }
    return [
        'source_id' => (int)($class['id'] ?? 0),
        'title' => (string)($class['title'] ?? ''),
        'teacher_id' => (int)($class['teacher_id'] ?? 0),
        'teacher_name' => (string)($class['teacher_name'] ?? ''),
        'class_type' => (string)($class['class_type'] ?? 'offline'),
        'schedule_type' => (string)($class['schedule_type'] ?? 'odd'),
        'schedule' => (string)($class['schedule'] ?? ''),
        'students' => $students,
        'interview_date' => (string)($class['interview_date'] ?? ''),
        'interview_time' => (string)($class['interview_time'] ?? ''),
        'interviewer_id' => (int)($class['interviewer_id'] ?? 0),
        'interviewer_name' => (string)($class['interviewer_name'] ?? ''),
        'is_off_calendar' => (int)($class['is_off_calendar'] ?? 0),
        'custom_start_date' => (string)($class['custom_start_date'] ?? ''),
        'custom_start_date_jalali' => (string)($class['custom_start_date_jalali'] ?? ''),
        'total_sessions' => (int)($class['total_sessions'] ?? 13),
        'sessions_per_week' => (int)($class['sessions_per_week'] ?? 2),
        'week_days' => (string)($class['week_days'] ?? ''),
        'forward_next' => (int)($class['forward_next'] ?? 0),
    ];
}

function placement_previous_term_payload(PDO $pdo, array $active) {
    $prev = placement_previous_term($pdo, $active);
    if (!$prev) {
        return [
            'term_id' => 0,
            'title' => '',
            'classes' => [],
        ];
    }
    $title = (string)($prev['title'] ?? '');
    if (function_exists('term_english_title')) {
        $title = term_english_title($title);
    }
    $classes = placement_load_term_classes($pdo, (int)$prev['id']);
    $copies = [];
    foreach ($classes as $class) {
        $copies[] = placement_class_copy_payload($class);
    }
    return [
        'term_id' => (int)$prev['id'],
        'title' => $title,
        'count' => count($copies),
        'classes' => $copies,
    ];
}

function placement_sync_identities(PDO $pdo, array $user_ids, array $class_row, $term, $events = null) {
    $user_ids = placement_int_ids($user_ids);
    if (!$user_ids) {
        return;
    }
    try {
        require_once __DIR__ . '/identity-sync.php';
        foreach ($user_ids as $uid) {
            identity_sync_student_classes($pdo, $uid);
        }
    } catch (Throwable $e) {
        error_log('placement identity: ' . $e->getMessage());
    }

    $class_type = (string)($class_row['class_type'] ?? '');
    $online_link = trim((string)($class_row['online_link'] ?? ''));
    if ($class_type !== 'online' && $online_link === '') {
        return;
    }
    try {
        require_once __DIR__ . '/alocom-access.php';
        foreach ($user_ids as $uid) {
            $st = $pdo->prepare("SELECT id, full_name, username, phone FROM users WHERE id = ? LIMIT 1");
            $st->execute([$uid]);
            $student = $st->fetch(PDO::FETCH_ASSOC);
            if (!$student) {
                continue;
            }
            alocom_enroll_panel_student_in_event($pdo, $student, $class_row, $events);
        }
    } catch (Throwable $e) {
        error_log('placement alocom: ' . $e->getMessage());
    }
}

function placement_provision_online(PDO $pdo, array $saved) {
    $saved['alocom_ok'] = true;
    $saved['alocom_created'] = false;
    $saved['alocom_warning'] = '';
    $type = strtolower(trim((string)($saved['class_type'] ?? '')));
    if ($type === 'online') {
        $saved['create_alocom'] = true;
    }
    try {
        require_once __DIR__ . '/alocom-access.php';
        if (!alocom_class_needs_event($saved)) {
            return $saved;
        }
        $event = alocom_ensure_class_event($pdo, [
            'id' => (int)($saved['id'] ?? 0),
            'title' => (string)($saved['title'] ?? ''),
            'class_type' => $type !== '' ? $type : 'online',
            'create_alocom' => true,
            'online_link' => (string)($saved['online_link'] ?? ''),
            'teacher_id' => (int)($saved['teacher_id'] ?? 0),
            'term_id' => (int)($saved['term_id'] ?? 0),
            'schedule' => (string)($saved['schedule'] ?? ''),
            'schedule_type' => (string)($saved['schedule_type'] ?? ''),
        ]);
        if (is_array($event)) {
            $link = trim((string)($event['online_link'] ?? $event['alocom_link'] ?? ''));
            if ($link !== '') {
                $saved['online_link'] = $link;
            }
            $saved['alocom_created'] = !empty($event['created']);
            $saved['alocom_event'] = $event;
        }
        if (trim((string)($saved['online_link'] ?? '')) === '') {
            $saved['alocom_ok'] = false;
            $saved['alocom_warning'] = 'کلاس ذخیره شد ولی لینک اتاق الوکام هنوز نیامد.';
        } else {
            $class_for_roster = [
                'id' => (int)($saved['id'] ?? 0),
                'title' => (string)($saved['title'] ?? ''),
                'class_type' => $type !== '' ? $type : 'online',
                'create_alocom' => true,
                'online_link' => (string)($saved['online_link'] ?? ''),
                'teacher_id' => (int)($saved['teacher_id'] ?? 0),
                'term_id' => (int)($saved['term_id'] ?? 0),
            ];
            $roster = alocom_sync_class_event_roster($pdo, $class_for_roster, is_array($event) ? $event : null);
            $saved['alocom_roster'] = [
                'added' => (int)($roster['added'] ?? 0),
                'students' => (int)($roster['students'] ?? 0),
                'teacher' => !empty($roster['teacher']),
            ];
            $saved['alocom_roster_ok'] = !empty($roster['ok']);
            if (empty($roster['ok']) && (int)($roster['students'] ?? 0) === 0 && empty($roster['teacher'])) {
                $saved['alocom_warning'] = 'اتاق الوکام آماده است ولی اعضا ثبت نشدند. دوباره ذخیره کنید.';
            }
        }
    } catch (Throwable $e) {
        error_log('placement alocom ensure: ' . $e->getMessage());
        if (function_exists('alocom_log')) {
            alocom_log('placement ensure class=' . (int)($saved['id'] ?? 0) . ' ' . $e->getMessage());
        }
        $saved['alocom_ok'] = false;
        $saved['alocom_warning'] = 'کلاس ذخیره شد ولی اتاق الوکام ساخته نشد. دوباره ذخیره کنید.';
    }
    return $saved;
}

function placement_delete_class(PDO $pdo, $class_id) {
    $class_id = (int)$class_id;
    if ($class_id <= 0) {
        throw new Exception('شناسه کلاس نامعتبر است.');
    }
    $stmt = $pdo->prepare("SELECT * FROM classes WHERE id = ? AND is_deleted = 0 LIMIT 1");
    $stmt->execute([$class_id]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$existing) {
        throw new Exception('کلاس یافت نشد.');
    }
    $student_ids = placement_class_student_ids($pdo, $class_id);

    $pdo->prepare("DELETE FROM class_students WHERE class_id = ?")->execute([$class_id]);
    if (placement_table_exists($pdo, 'eas_management')) {
        try {
            $pdo->prepare("DELETE FROM eas_management WHERE class_id = ?")->execute([$class_id]);
        } catch (PDOException $e) {
            if ($e->getCode() !== '42S02') {
                throw $e;
            }
        }
    }
    $pdo->prepare("UPDATE classes SET is_deleted = 1 WHERE id = ?")->execute([$class_id]);

    return [
        'id' => $class_id,
        'student_ids' => $student_ids,
        'term_id' => (int)($existing['term_id'] ?? 0),
        'class_row' => $existing,
    ];
}

function placement_save_class(PDO $pdo, array $input) {
    if (!function_exists('term_load')) {
        require_once __DIR__ . '/terms.php';
    }
    $class_id = (int)($input['class_id'] ?? 0);
    $term_id = (int)($input['term_id'] ?? 0);
    $title = trim((string)($input['title'] ?? $input['class_title'] ?? ''));
    $teacher_id = (int)($input['teacher_id'] ?? 0);
    $class_type = (string)($input['class_type'] ?? '');
    $schedule_type = (string)($input['schedule_type'] ?? '');
    $schedule_raw = trim((string)($input['schedule'] ?? ''));
    $schedule = placement_schedule_for_time_input($schedule_raw);
    if ($schedule === '') {
        $schedule = $schedule_raw;
    }
    $online_link = trim((string)($input['online_link'] ?? ''));
    $create_alocom = !empty($input['create_alocom']);
    if ($class_type === 'online') {
        $create_alocom = true;
    }
    $student_ids = placement_int_ids($input['student_ids'] ?? []);
    $interview_date = trim((string)($input['interview_date'] ?? ''));
    $interview_time = placement_normalize_time($input['interview_time'] ?? '');
    $interviewer_id = (int)($input['interviewer_id'] ?? 0);
    $interviewer_name = trim((string)($input['interviewer_name'] ?? ''));

    $is_off_calendar = !empty($input['is_off_calendar']) ? 1 : 0;
    $custom_start_date = null;
    if ($is_off_calendar && !empty($input['custom_start_date'])) {
        $cs_raw = trim((string)$input['custom_start_date']);
        if (!function_exists('jalali_parse_any_date') && is_file(__DIR__ . '/jalali.php')) {
            require_once __DIR__ . '/jalali.php';
        }
        if (function_exists('term_plan_parse_date_value')) {
            $custom_start_date = term_plan_parse_date_value($cs_raw);
        } elseif (function_exists('jalali_parse_any_date')) {
            $custom_start_date = jalali_parse_any_date($cs_raw);
        }
        if ($cs_raw !== '' && ($custom_start_date === null || $custom_start_date === '')) {
            throw new Exception('فرمت تاریخ شروع کلاس نامعتبر است (مثال: 1405/10/15).');
        }
    }
    if ($is_off_calendar && ($custom_start_date === null || $custom_start_date === '')) {
        $custom_start_date = date('Y-m-d');
    }
    $total_sessions = isset($input['total_sessions']) ? (int)$input['total_sessions'] : ($class_type === 'private' ? 10 : 13);
    if ($total_sessions < 1 || $total_sessions > 30) {
        $total_sessions = $class_type === 'private' ? 10 : 13;
    }
    $sessions_per_week = isset($input['sessions_per_week']) ? (int)$input['sessions_per_week'] : null;
    $week_days_raw = $input['week_days'] ?? null;
    $week_days = null;
    if (is_array($week_days_raw)) {
        $week_days = implode(',', array_filter(array_map('trim', $week_days_raw), 'strlen'));
    } elseif ($week_days_raw !== null) {
        $week_days = trim((string)$week_days_raw);
    }
    // Auto forward if off calendar
    $forward_next = $is_off_calendar ? 1 : (isset($input['forward_next']) ? (int)$input['forward_next'] : null);

    if ($title === '' || $teacher_id <= 0 || !in_array($class_type, ['online', 'offline', 'private'], true) || !in_array($schedule_type, ['odd', 'even'], true)) {
        throw new Exception('لول، مدرس، نوع و روز برگزاری لازم است.');
    }

    if ($interviewer_id > 0) {
        $from_id = placement_interviewer_name($pdo, $interviewer_id);
        if ($from_id !== '') {
            $interviewer_name = $from_id;
        }
    }

    // Idempotency guard: if a client timed out while AloCom was slow and retried create within 10 minutes,
    // reuse the just-created identical class instead of inserting a duplicate row.
    if ($class_id <= 0 && $term_id > 0) {
        $dupStmt = $pdo->prepare("
            SELECT id
            FROM classes
            WHERE term_id = ?
              AND title = ?
              AND teacher_id = ?
              AND schedule_type = ?
              AND IFNULL(schedule, '') = ?
              AND class_type = ?
              AND is_deleted = 0
              AND (is_archived = 0 OR is_archived IS NULL)
              AND created_at >= DATE_SUB(NOW(), INTERVAL 10 MINUTE)
            ORDER BY id DESC
            LIMIT 1
        ");
        $dupStmt->execute([$term_id, $title, $teacher_id, $schedule_type, $schedule, $class_type]);
        $recentId = (int)$dupStmt->fetchColumn();
        if ($recentId > 0) {
            $class_id = $recentId;
        }
    }

    // Prevent scheduling the same teacher for two active classes in the exact same day & time slot
    $conflictTermId = $term_id;
    if ($class_id > 0 && $conflictTermId <= 0) {
        $tStmt = $pdo->prepare("SELECT term_id FROM classes WHERE id = ? LIMIT 1");
        $tStmt->execute([$class_id]);
        $conflictTermId = (int)$tStmt->fetchColumn();
    }
    if ($conflictTermId > 0 && $schedule !== '') {
        $cfStmt = $pdo->prepare("
            SELECT id, title
            FROM classes
            WHERE term_id = ?
              AND teacher_id = ?
              AND schedule_type = ?
              AND schedule = ?
              AND id <> ?
              AND is_deleted = 0
              AND (is_archived = 0 OR is_archived IS NULL)
            LIMIT 1
        ");
        $cfStmt->execute([$conflictTermId, $teacher_id, $schedule_type, $schedule, $class_id]);
        $conflict = $cfStmt->fetch(PDO::FETCH_ASSOC);
        if ($conflict) {
            throw new Exception('این مدرس در همین روز و ساعت کلاس دیگری (' . (string)$conflict['title'] . ') دارد.');
        }
    }

    $term = null;
    if ($class_id > 0) {
        $stmt = $pdo->prepare("SELECT * FROM classes WHERE id = ? AND is_deleted = 0 LIMIT 1");
        $stmt->execute([$class_id]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$existing) {
            throw new Exception('کلاس یافت نشد.');
        }
        $term_id = (int)$existing['term_id'];
        if ($online_link === '') {
            $online_link = trim((string)($existing['online_link'] ?? ''));
        }
        $old_students = placement_class_student_ids($pdo, $class_id);
        $schedule_changed = (
            (int)($existing['is_off_calendar'] ?? 0) !== (int)$is_off_calendar ||
            trim((string)($existing['custom_start_date'] ?? '')) !== trim((string)($custom_start_date ?? '')) ||
            trim((string)($existing['week_days'] ?? '')) !== trim((string)($week_days ?? '')) ||
            (int)($existing['sessions_per_week'] ?? 0) !== (int)($sessions_per_week ?? 0) ||
            (int)($existing['total_sessions'] ?? 0) !== (int)$total_sessions ||
            trim((string)($existing['schedule_type'] ?? '')) !== trim((string)$schedule_type)
        );
        $pdo->prepare("
            UPDATE classes
            SET title = ?, class_type = ?, online_link = ?, schedule = ?, schedule_type = ?, teacher_id = ?,
                is_off_calendar = ?, custom_start_date = ?, total_sessions = ?, sessions_per_week = ?, week_days = ?,
                forward_next = COALESCE(?, forward_next)
            WHERE id = ?
        ")->execute([
            $title, $class_type, $online_link, $schedule, $schedule_type, $teacher_id,
            $is_off_calendar, $custom_start_date, $total_sessions, $sessions_per_week, $week_days,
            $forward_next, $class_id
        ]);
        if ($schedule_changed && placement_table_exists($pdo, 'eas_management') && placement_column_exists($pdo, 'eas_management', 'session_dates_json')) {
            $pdo->prepare("UPDATE eas_management SET session_dates_json = NULL WHERE class_id = ?")->execute([$class_id]);
        }
        if (!$student_ids && $old_students && empty($input['roster_ready']) && empty($input['clear_roster'])) {
            $student_ids = $old_students;
        }
        placement_set_students($pdo, $class_id, $student_ids);
        placement_upsert_interview($pdo, $class_id, $interview_date, $interview_time, $interviewer_id, $interviewer_name);
        $created = false;
        if (function_exists('term_plan_sync_level_template')) {
            try {
                term_plan_sync_level_template($pdo, $class_id, (string)($existing['title'] ?? ''), $title, (int)($input['created_by'] ?? 0), [
                    'id' => $class_id,
                    'title' => $title,
                    'class_type' => $class_type,
                ], false);
            } catch (Throwable $e) {
                error_log('term_plan sync on placement update: ' . $e->getMessage());
            }
        } elseif (function_exists('term_plan_apply_level_template')) {
            try {
                term_plan_apply_level_template($pdo, $class_id, $title, (int)($input['created_by'] ?? 0), [
                    'id' => $class_id,
                    'title' => $title,
                    'class_type' => $class_type,
                ]);
            } catch (Throwable $e) {
                error_log('term_plan apply on placement update: ' . $e->getMessage());
            }
        }
    } else {
        if ($term_id <= 0) {
            throw new Exception('ترم نامعتبر است.');
        }
        $term = term_load($pdo, $term_id);
        if (!$term || (int)($term['is_deleted'] ?? 0) === 1) {
            throw new Exception('ترم یافت نشد.');
        }
        $created_by = (int)($input['created_by'] ?? 0);
        $pdo->prepare("
            INSERT INTO classes (title, term_id, class_type, online_link, schedule, schedule_type, teacher_id, created_by, created_at,
                                 is_off_calendar, custom_start_date, total_sessions, sessions_per_week, week_days, forward_next)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?, ?, ?, ?, ?)
        ")->execute([
            $title, $term_id, $class_type, $online_link, $schedule, $schedule_type, $teacher_id, $created_by,
            $is_off_calendar, $custom_start_date, $total_sessions, $sessions_per_week, $week_days, $forward_next ?? 0
        ]);
        $class_id = (int)$pdo->lastInsertId();
        placement_set_students($pdo, $class_id, $student_ids);
        placement_upsert_interview($pdo, $class_id, $interview_date, $interview_time, $interviewer_id, $interviewer_name);
        $old_students = [];
        $created = true;
        if (function_exists('term_plan_apply_level_template')) {
            try {
                term_plan_apply_level_template($pdo, $class_id, $title, $created_by, [
                    'id' => $class_id,
                    'title' => $title,
                    'class_type' => $class_type,
                ]);
            } catch (Throwable $e) {
                error_log('term_plan apply on placement create: ' . $e->getMessage());
            }
        }
    }

    if (!$term) {
        $term = term_load($pdo, $term_id);
    }

    return [
        'id' => $class_id,
        'title' => $title,
        'teacher_id' => $teacher_id,
        'class_type' => $class_type,
        'schedule_type' => $schedule_type,
        'schedule' => $schedule,
        'online_link' => $online_link,
        'create_alocom' => $create_alocom,
        'interview_date' => $interview_date,
        'interview_time' => $interview_time,
        'interviewer_id' => $interviewer_id,
        'interviewer_name' => $interviewer_name,
        'is_off_calendar' => $is_off_calendar,
        'custom_start_date' => $custom_start_date,
        'custom_start_date_jalali' => ($custom_start_date && function_exists('qc_format_jalali')) ? qc_format_jalali($custom_start_date) : '',
        'total_sessions' => $total_sessions,
        'sessions_per_week' => $sessions_per_week,
        'week_days' => $week_days,
        'forward_next' => $forward_next ?? 0,
        'student_ids' => $student_ids,
        'term_id' => $term_id,
        'created' => $created,
        '_old_students' => $old_students,
        '_term' => $term ?: [],
    ];
}
