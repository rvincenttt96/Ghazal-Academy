<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../../includes/terms.php';

$me = api_authenticate($pdo, ['student']);
$user_id = (int)$me['id'];
$username = (string)$me['username'];
$action = trim((string)($_GET['action'] ?? $_POST['action'] ?? 'dashboard'));

try {
    if ($action === 'dashboard') {
        // Active classes
        $st = $pdo->prepare("
            SELECT c.id, c.title, c.schedule, c.schedule_type, c.class_type, c.online_link,
                   u.full_name AS teacher_name, t.title AS term_title
            FROM classes c
            JOIN class_students cs ON c.id = cs.class_id
            JOIN users u ON c.teacher_id = u.id
            JOIN terms t ON c.term_id = t.id
            WHERE cs.user_id = ? AND c.is_deleted = 0 AND IFNULL(c.is_archived, 0) = 0
              AND " . term_sql_teaching('t') . "
            ORDER BY c.title
        ");
        $st->execute([$user_id]);
        $classes = $st->fetchAll(PDO::FETCH_ASSOC);

        // Unread messages count
        $unread_messages = 0;
        try {
            if (is_file(__DIR__ . '/../../includes/messages/messenger.php')) {
                require_once __DIR__ . '/../../includes/messages/messenger.php';
                $unread_messages = (int)msg_total_unread($pdo, $user_id);
            }
        } catch (Throwable $e) {
            $unread_messages = 0;
        }

        // Pending assignments count
        $pending_assignments = 0;
        try {
            if (is_file(__DIR__ . '/../../includes/assignments.php')) {
                require_once __DIR__ . '/../../includes/assignments.php';
                assignments_ensure_schema($pdo);
                $rows = assignments_student_list($pdo, $user_id);
                foreach ($rows as $row) {
                    $pub = assignments_public_student($row);
                    if (empty($pub['submitted'])) {
                        $pending_assignments++;
                    }
                }
            }
        } catch (Throwable $e) {
            $pending_assignments = 0;
        }

        // Next-term book suggestion
        $next_book = null;
        try {
            if (is_file(__DIR__ . '/../../includes/bookstore-internal.php')) {
                require_once __DIR__ . '/../../includes/bookstore-internal.php';
                $next_book = bs_student_next_book_suggestion($pdo, $user_id, $username);
            }
        } catch (Throwable $e) {
            $next_book = null;
        }

        api_json([
            'ok' => true,
            'user' => [
                'id' => $user_id,
                'username' => $username,
                'full_name' => $me['full_name'],
                'phone' => $me['phone'],
                'avatar' => $me['avatar'],
            ],
            'stats' => [
                'active_classes' => count($classes),
                'unread_messages' => $unread_messages,
                'pending_assignments' => $pending_assignments,
            ],
            'classes' => $classes,
            'next_book_suggestion' => $next_book,
        ]);
    }

    if ($action === 'classes') {
        require_once __DIR__ . '/../../includes/alocom-access.php';
        $alocom_login = alocom_panel_login_for_student($pdo, $user_id, $username);

        $st = $pdo->prepare("
            SELECT c.id, c.title, c.schedule, c.schedule_type, c.class_type, c.online_link,
                   u.full_name AS teacher_name, t.title AS term_title
            FROM classes c
            JOIN class_students cs ON c.id = cs.class_id
            JOIN users u ON c.teacher_id = u.id
            JOIN terms t ON c.term_id = t.id
            WHERE cs.user_id = ? AND c.is_deleted = 0 AND IFNULL(c.is_archived, 0) = 0
              AND " . term_sql_teaching('t') . "
            ORDER BY c.title
        ");
        $st->execute([$user_id]);
        $classes = $st->fetchAll(PDO::FETCH_ASSOC);

        api_json([
            'ok' => true,
            'alocom_login' => $alocom_login,
            'classes' => $classes,
        ]);
    }

    if ($action === 'assignments') {
        require_once __DIR__ . '/../../includes/assignments.php';
        assignments_ensure_schema($pdo);
        $rows = assignments_student_list($pdo, $user_id);
        $items = [];
        foreach ($rows as $row) {
            $pub = assignments_public_student($row);
            $pub['class_title'] = (string)($row['class_title'] ?? 'کلاس');
            $items[] = $pub;
        }
        api_json(['ok' => true, 'assignments' => $items]);
    }

    if ($action === 'attendance') {
        require_once __DIR__ . '/../../includes/rollcall.php';
        rollcall_ensure_reason_column($pdo);
        rollcall_ensure_late_sms_log($pdo);

        $st = $pdo->prepare("
            SELECT c.id, c.title, c.schedule, c.schedule_type,
                   t.title AS term_title, t.is_archived, t.starts_on,
                   u.full_name AS teacher_name
            FROM classes c
            JOIN class_students cs ON c.id = cs.class_id
            JOIN terms t ON c.term_id = t.id
            LEFT JOIN users u ON u.id = c.teacher_id
            WHERE cs.user_id = ? AND c.is_deleted = 0 AND t.is_deleted = 0
            ORDER BY t.created_at DESC, c.title ASC
        ");
        $st->execute([$user_id]);
        $all_classes = $st->fetchAll(PDO::FETCH_ASSOC);
        $class_ids = array_map(fn($c) => (int)$c['id'], $all_classes);

        $att_by_class = [];
        $late_set = [];
        if ($class_ids) {
            $ph = implode(',', array_fill(0, count($class_ids), '?'));
            $params = array_merge([$user_id], $class_ids);

            $st_att = $pdo->prepare("
                SELECT class_id, class_date, status, is_present, reason
                FROM attendance
                WHERE user_id = ? AND class_id IN ($ph)
                  AND class_date IS NOT NULL AND class_date != '0000-00-00' AND class_date >= '1900-01-01'
                ORDER BY class_date ASC
            ");
            $st_att->execute($params);
            foreach ($st_att->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $cid = (int)$row['class_id'];
                if (count($att_by_class[$cid] ?? []) < 14) {
                    $att_by_class[$cid][] = [
                        'date' => (string)$row['class_date'],
                        'status' => rollcall_normalize_status($row['status'] ?? '', $row['is_present'] ?? null),
                        'reason' => trim((string)($row['reason'] ?? '')),
                    ];
                }
            }

            $st_late = $pdo->prepare("SELECT class_id, class_date FROM attendance_late_sms_log WHERE user_id = ? AND class_id IN ($ph)");
            $st_late->execute($params);
            foreach ($st_late->fetchAll(PDO::FETCH_ASSOC) as $lr) {
                $late_set[(int)$lr['class_id'] . '|' . $lr['class_date']] = true;
            }
        }

        $out = [];
        foreach ($all_classes as $c) {
            $cid = (int)$c['id'];
            $sessions = $att_by_class[$cid] ?? [];
            $present = 0;
            $absent = 0;
            $late = 0;
            foreach ($sessions as &$s) {
                $s['is_late'] = !empty($late_set[$cid . '|' . $s['date']]);
                if ($s['status'] === 'present') {
                    $present++;
                } else {
                    $absent++;
                }
                if ($s['is_late']) {
                    $late++;
                }
            }
            unset($s);
            $total = $present + $absent;
            $out[] = [
                'class_id' => $cid,
                'title' => (string)$c['title'],
                'term_title' => (string)($c['term_title'] ?? ''),
                'teacher_name' => (string)($c['teacher_name'] ?? ''),
                'is_archived' => !empty($c['is_archived']),
                'present' => $present,
                'absent' => $absent,
                'late' => $late,
                'percent' => $total > 0 ? (int)round(($present / $total) * 100) : null,
                'sessions' => $sessions,
            ];
        }
        api_json(['ok' => true, 'attendance' => $out]);
    }

    if ($action === 'report_card') {
        require_once __DIR__ . '/../../includes/quizzes.php';
        require_once __DIR__ . '/../../includes/report-card.php';
        term_ensure_schema($pdo);
        quizzes_ensure_schema($pdo);

        $st = $pdo->prepare("
            SELECT c.id AS class_id, c.title AS class_title,
                   IFNULL(c.skip_interview_in_report, 0) AS skip_interview_in_report,
                   u_teacher.full_name AS teacher_name,
                   t.title AS term_title, t.is_archived,
                   " . quizzes_sql_columns('sq') . ",
                   ss.supervisor_score, ss.is_submitted, ss.submitted_at
            FROM classes c
            JOIN terms t ON c.term_id = t.id
            JOIN class_students cs ON c.id = cs.class_id
            LEFT JOIN users u_teacher ON c.teacher_id = u_teacher.id
            LEFT JOIN student_quizzes sq ON cs.user_id = sq.user_id AND c.id = sq.class_id
            LEFT JOIN supervisor_scores ss ON cs.user_id = ss.user_id AND c.id = ss.class_id
            WHERE cs.user_id = ? AND c.is_deleted = 0 AND t.is_deleted = 0
            ORDER BY t.created_at DESC, c.title
        ");
        $st->execute([$user_id]);
        $grades = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $g) {
            $t = quizzes_grade_totals($g);
            $grades[] = [
                'class_id' => (int)$g['class_id'],
                'class_title' => (string)$g['class_title'],
                'teacher_name' => (string)($g['teacher_name'] ?? ''),
                'term_title' => (string)($g['term_title'] ?? ''),
                'is_archived' => !empty($g['is_archived']),
                'quiz_total' => $t['quiz_total'],
                'activity' => $t['activity'],
                'presence' => $t['presence'],
                'bonus' => $t['bonus'],
                'supervisor_score' => $t['supervisor_score'],
                'skip_interview' => !empty($t['skip_interview']),
                'final_score' => $t['final_score'],
                'is_submitted' => (bool)$t['is_submitted'],
            ];
        }
        api_json(['ok' => true, 'grades' => $grades]);
    }

    if ($action === 'bookstore') {
        require_once __DIR__ . '/../../includes/bookstore.php';
        require_once __DIR__ . '/../../includes/bookstore-internal.php';

        $catalog = bs_student_priced_catalog($pdo);
        $orders = bs_student_orders($pdo, $username, $user_id);
        $sug = bs_student_next_book_suggestion($pdo, $user_id, $username);

        api_json([
            'ok' => true,
            'postage_fee' => bookstore_postage_fee(),
            'suggested_package' => $sug['next_package'] ?? null,
            'catalog' => array_values($catalog),
            'orders' => $orders,
        ]);
    }

    api_error('عملیات درخواستی معتبر نیست.', 404);
} catch (Throwable $e) {
    error_log('mobile api student: ' . $e->getMessage());
    api_error('خطای داخلی سرور. لطفاً دوباره تلاش کنید.', 500);
}
