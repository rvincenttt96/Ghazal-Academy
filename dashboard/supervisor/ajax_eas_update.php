<?php
require_once '../../includes/db.php';
require_once '../../includes/auth.php';
require_once '../../includes/qc.php';
require_once '../../includes/interviews.php';
require_once '../../includes/holidays.php';
require_role('supervisor');
interviews_ensure_schema($pdo);
ghazal_holiday_holds_ensure_schema($pdo);

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $class_id = (int)($_POST['class_id'] ?? 0);
    $field = $_POST['field'] ?? '';
    $value = $_POST['value'] ?? '';

    // لیست فیلدهای مجاز برای جلوگیری از هک (SQL Injection)
    $allowed_fields = [
        'session_1', 'session_2', 'session_3', 'session_4', 'session_5',
        'session_6', 'session_7', 'session_8', 'session_9', 'session_10',
        'session_11', 'session_12', 'session_13',
        'poll_status', 'observation_status', 'interview_status', 'has_interview',
        'interview_date', 'interview_time', 'interviewer_id', 'interviewer_name',
        'pending_students', 'admin_note',
        'session_dates_json', 'makeup_sessions_json', 'holiday_holds_json',
        'salary_calculated', 'salary_paid'
    ];

    if (!$class_id || !in_array($field, $allowed_fields, true)) {
        echo json_encode(['success' => false, 'message' => 'فیلد نامعتبر است']);
        exit;
    }

    if (preg_match('/^session_\d+$/', $field) && !in_array((string)$value, ['0', '1', '2'], true)) {
        echo json_encode(['success' => false, 'message' => 'وضعیت جلسه نامعتبر است']);
        exit;
    }

    $flag_fields = ['poll_status', 'observation_status', 'interview_status', 'has_interview', 'salary_calculated', 'salary_paid'];
    if (in_array($field, $flag_fields, true) && !in_array((string)$value, ['0', '1'], true)) {
        echo json_encode(['success' => false, 'message' => 'مقدار نامعتبر است']);
        exit;
    }

    try {
        $st_class = $pdo->prepare("
            SELECT c.id
            FROM classes c
            JOIN terms t ON c.term_id = t.id
            WHERE c.id = ?
              AND c.is_deleted = 0
              AND (c.is_archived = 0 OR c.is_archived IS NULL)
              AND " . term_sql_teaching('t') . "
            LIMIT 1
        ");
        $st_class->execute([$class_id]);
        if (!$st_class->fetchColumn()) {
            echo json_encode(['success' => false, 'message' => 'کلاس در ترم جاری پیدا نشد']);
            exit;
        }

        if ($field === 'holiday_holds_json') {
            $value = ghazal_holiday_holds_json_for_save($value, $pdo);
        }

        if ($field === 'session_dates_json' || $field === 'makeup_sessions_json') {
            $decoded = json_decode((string)$value, true);
            if (!is_array($decoded)) {
                echo json_encode(['success' => false, 'message' => 'تاریخ‌ها نامعتبر است']);
                exit;
            }
        }

        $stmt_check = $pdo->prepare("SELECT class_id, session_dates_json FROM eas_management WHERE class_id = ?");
        $stmt_check->execute([$class_id]);
        $existing = $stmt_check->fetch(PDO::FETCH_ASSOC);

        if ($field === 'session_dates_json') {
            $incoming = json_decode((string)$value, true) ?: [];
            $st_cl = $pdo->prepare("
                SELECT c.*, t.starts_on, t.ends_on, e.session_1, e.session_2, e.session_3, e.session_4,
                       e.session_5, e.session_6, e.session_7, e.session_8, e.session_9, e.session_10,
                       e.session_11, e.session_12, e.session_13, e.makeup_sessions_json
                FROM classes c
                JOIN terms t ON c.term_id = t.id
                LEFT JOIN eas_management e ON c.id = e.class_id
                WHERE c.id = ?
            ");
            $st_cl->execute([$class_id]);
            $cl_row = $st_cl->fetch(PDO::FETCH_ASSOC) ?: [];
            $existing_dates = [];
            if ($existing && !empty($existing['session_dates_json'])) {
                $existing_dates = json_decode((string)$existing['session_dates_json'], true) ?: [];
            }
            // صفحه ممکن است همه تاریخ‌های دیده‌شده را بفرستد. فقط تاریخ متفاوت از تقویم دستی می‌ماند.
            $merged = $existing_dates;
            foreach ($incoming as $key => $val) {
                $merged[$key] = $val;
            }
            $manual = eas_manual_session_dates_json($pdo, $cl_row, $merged);
            $value = $manual ? json_encode($manual, JSON_UNESCAPED_UNICODE) : null;
        }

        if ($existing) {
            $stmt = $pdo->prepare("UPDATE eas_management SET `$field` = ? WHERE class_id = ?");
            $stmt->execute([$value, $class_id]);
        } else {
            $stmt = $pdo->prepare("INSERT INTO eas_management (class_id, `$field`) VALUES (?, ?)");
            $stmt->execute([$class_id, $value]);
        }

        // تاریخ خودکار دوباره حساب می‌شود و روی صفحه برمی‌گردد. تاریخ تقویم در دیتابیس قفل نمی‌شود.
        $new_dates = [];
        if (preg_match('/^session_\d+$/', $field) || $field === 'makeup_sessions_json' || $field === 'session_dates_json') {
            $st_cl = $pdo->prepare("
                SELECT c.*, t.starts_on, t.ends_on,
                       e.session_1, e.session_2, e.session_3, e.session_4, e.session_5,
                       e.session_6, e.session_7, e.session_8, e.session_9, e.session_10,
                       e.session_11, e.session_12, e.session_13,
                       e.session_dates_json, e.makeup_sessions_json
                FROM classes c
                JOIN terms t ON c.term_id = t.id
                LEFT JOIN eas_management e ON c.id = e.class_id
                WHERE c.id = ?
            ");
            $st_cl->execute([$class_id]);
            $cl_row = $st_cl->fetch(PDO::FETCH_ASSOC);
            if ($cl_row) {
                $comp = eas_compute_class_session_dates($pdo, $cl_row);
                foreach ($comp as $num => $info) {
                    $new_dates[$num] = $info['date_jalali'];
                }
                if (eas_saved_session_dates_are_redundant($pdo, $cl_row)) {
                    $pdo->prepare("UPDATE eas_management SET session_dates_json = NULL WHERE class_id = ?")->execute([$class_id]);
                }
            }
        }

        echo json_encode(['success' => true, 'new_dates' => $new_dates]);
    } catch (PDOException $e) {
        error_log('ajax_eas_update: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'ذخیره انجام نشد']);
    }
}
