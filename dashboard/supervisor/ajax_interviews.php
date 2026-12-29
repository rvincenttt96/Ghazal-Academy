<?php
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/interviews.php';
require_role('supervisor');

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'متد درخواست نامعتبر است.']);
    exit;
}

interviews_ensure_schema($pdo);

$action = trim((string)($_POST['action'] ?? ''));
$user_id = (int)($_SESSION['user_id'] ?? 0);

try {
    if ($action === 'save_eas_interview') {
        $class_id = (int)($_POST['class_id'] ?? 0);
        $res = interviews_save_eas($pdo, $class_id, [
            'has_interview' => !empty($_POST['has_interview']) ? 1 : 0,
            'toggle_only' => !empty($_POST['toggle_only']) ? 1 : 0,
            'interviewer_id' => (int)($_POST['interviewer_id'] ?? 0),
            'interviewer_name' => (string)($_POST['interviewer_name'] ?? ''),
            'interview_date' => (string)($_POST['interview_date'] ?? ''),
            'interview_time' => (string)($_POST['interview_time'] ?? ''),
            'interview_status' => !empty($_POST['interview_status']) ? 1 : 0,
        ]);
        echo json_encode($res, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'toggle_done') {
        $class_id = (int)($_POST['class_id'] ?? 0);
        $done = !empty($_POST['interview_status']) ? 1 : 0;
        if ($class_id <= 0) {
            echo json_encode(['success' => false, 'message' => 'شناسه کلاس نامعتبر است.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $st = $pdo->prepare("SELECT class_id FROM eas_management WHERE class_id = ?");
        $st->execute([$class_id]);
        if ($st->fetch()) {
            $pdo->prepare("UPDATE eas_management SET interview_status = ? WHERE class_id = ?")->execute([$done, $class_id]);
        } else {
            $pdo->prepare("INSERT INTO eas_management (class_id, has_interview, interview_status) VALUES (?, 1, ?)")->execute([$class_id, $done]);
        }
        echo json_encode([
            'success' => true,
            'interview_status' => $done,
            'message' => $done ? 'وضعیت مصاحبه به «انجام شد» تغییر یافت.' : 'وضعیت مصاحبه به «در انتظار انجام» تغییر یافت.',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'request_transfer') {
        $class_id = (int)($_POST['class_id'] ?? 0);
        $to_sup_id = (int)($_POST['to_supervisor_id'] ?? 0);
        $note = trim((string)($_POST['note'] ?? ''));
        $res = interviews_request_transfer($pdo, $class_id, $user_id, $to_sup_id, $note);
        echo json_encode($res, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'respond_transfer') {
        $transfer_id = (int)($_POST['transfer_id'] ?? 0);
        $decision = trim((string)($_POST['decision'] ?? ''));
        $res = interviews_respond_transfer($pdo, $transfer_id, $user_id, $decision);
        echo json_encode($res, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'save_interview_scores') {
        $class_id = (int)($_POST['class_id'] ?? 0);
        $mark_done = !empty($_POST['mark_done']) ? 1 : 0;
        $raw_scores = $_POST['scores_json'] ?? '';
        $scores = json_decode((string)$raw_scores, true);

        if ($class_id <= 0 || !is_array($scores)) {
            echo json_encode(['success' => false, 'message' => 'اطلاعات ارسالی نامعتبر است.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $st_chk = $pdo->prepare("SELECT user_id FROM class_students WHERE class_id = ?");
        $st_chk->execute([$class_id]);
        $valid_sids = array_flip(array_map('intval', $st_chk->fetchAll(PDO::FETCH_COLUMN)));

        $upsert = $pdo->prepare("
            INSERT INTO supervisor_scores (user_id, class_id, supervisor_score)
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE supervisor_score = VALUES(supervisor_score)
        ");

        $saved_count = 0;
        $filled_count = 0;
        foreach ($scores as $sid_raw => $val_raw) {
            $sid = (int)$sid_raw;
            if (!isset($valid_sids[$sid])) {
                continue;
            }
            $val_str = trim(interviews_en_digits((string)$val_raw));
            if ($val_str === '') {
                $upsert->execute([$sid, $class_id, null]);
                $saved_count++;
                continue;
            }
            if (!is_numeric($val_str)) {
                echo json_encode(['success' => false, 'message' => 'لطفاً فقط عدد بین ۰ تا ۱۰۰ وارد کنید.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $num = (float)$val_str;
            if ($num < 0 || $num > 100) {
                echo json_encode(['success' => false, 'message' => 'نمره مصاحبه باید بین ۰ تا ۱۰۰ باشد.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $upsert->execute([$sid, $class_id, $num]);
            $saved_count++;
            $filled_count++;
        }

        if ($mark_done === 1) {
            $st_eas = $pdo->prepare("SELECT class_id FROM eas_management WHERE class_id = ?");
            $st_eas->execute([$class_id]);
            if ($st_eas->fetch()) {
                $pdo->prepare("UPDATE eas_management SET interview_status = 1 WHERE class_id = ?")->execute([$class_id]);
            } else {
                $pdo->prepare("INSERT INTO eas_management (class_id, has_interview, interview_status) VALUES (?, 1, 1)")->execute([$class_id]);
            }
        }

        echo json_encode([
            'success' => true,
            'saved_count' => $saved_count,
            'filled_count' => $filled_count,
            'marked_done' => $mark_done === 1,
            'message' => "نمرات مصاحبه ({$filled_count} نفر) با موفقیت در کارنامه ثبت شد.",
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'preview_interview_sms') {
        $class_id = (int)($_POST['class_id'] ?? 0);
        echo json_encode(interviews_preview_class_reminder($pdo, $class_id), JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'send_interview_sms') {
        $class_id = (int)($_POST['class_id'] ?? 0);
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        echo json_encode(interviews_send_class_reminder_manual(
            $pdo,
            $class_id,
            $user_id,
            trim((string)($_POST['interview_date'] ?? '')),
            trim((string)($_POST['interview_time'] ?? ''))
        ), JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'run_tomorrow_reminders') {
        $summary = interviews_send_tomorrow_reminders($pdo, false);
        echo json_encode([
            'success' => true,
            'summary' => $summary,
            'message' => "بررسی مصاحبه‌های فردا ({$summary['tomorrow_jalali']}) انجام شد: {$summary['classes_matched']} کلاس، {$summary['student_sms_sent']} پیامک زبان‌آموز، {$summary['supervisor_sms_sent']} پیامک سوپروایزر.",
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode(['success' => false, 'message' => 'عملیات ناشناخته است.'], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('ajax_interviews error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'خطای سیستمی: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
