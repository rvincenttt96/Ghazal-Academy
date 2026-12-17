<?php
require_once '../../includes/db.php';
require_once '../../includes/jdate.php';
require_once '../../includes/auth.php';
require_once '../../includes/rollcall.php';

require_role('teacher');

try {
    $teacher_id = (int)($_SESSION['user_id'] ?? 0);
    $class_id = (int)($_POST['class_id'] ?? 0);
    $jalali_date = trim((string)($_POST['class_date'] ?? ''));
    $attendance = $_POST['attendance'] ?? [];

    if (!$class_id || $jalali_date === '' || empty($attendance) || !is_array($attendance)) {
        throw new Exception('اطلاعات ناقص است.');
    }

    if (!rollcall_teacher_owns_class($pdo, $class_id, $teacher_id)) {
        throw new Exception('دسترسی به این کلاس مجاز نیست.');
    }

    $gregorian_date = jdate_to_gregorian($jalali_date);
    if (!$gregorian_date) {
        throw new Exception('تاریخ شمسی نامعتبر است.');
    }

    rollcall_save_and_notify($pdo, $class_id, $gregorian_date, $jalali_date, $attendance, [
        'source' => 'teacher',
    ]);

    header("Location: attendance-students.php?class_id=$class_id&saved=1");
    exit;

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($e instanceof PDOException && function_exists('ghazal_error_report')) {
        ghazal_error_report('DB-SAVE', 'ثبت حضورغیاب در دیتابیس ناموفق بود.', ghazal_error_trim($e->getMessage()));
    }

    $cid = (int)($_POST['class_id'] ?? 0);
    header("Location: attendance-students.php?class_id=$cid&error=" . urlencode($e->getMessage()));
    exit;
}
