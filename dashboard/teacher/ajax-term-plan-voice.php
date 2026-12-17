<?php
require_once '../../includes/auth.php';
require_once '../../includes/db.php';
require_once '../../includes/qc.php';
require_role('teacher');

header('Content-Type: application/json; charset=utf-8');

$teacher_id = (int)($_SESSION['user_id'] ?? 0);
$class_id = (int)($_POST['class_id'] ?? $_GET['class_id'] ?? 0);

if (!$class_id || !$teacher_id) {
    echo json_encode(['success' => false, 'message' => 'اطلاعات کلاس نامعتبر است.'], JSON_UNESCAPED_UNICODE);
    exit;
}

// Verify class belongs to teacher
$st_chk = $pdo->prepare("SELECT id FROM classes WHERE id = ? AND teacher_id = ? AND IFNULL(is_deleted, 0) = 0");
$st_chk->execute([$class_id, $teacher_id]);
if (!$st_chk->fetch()) {
    echo json_encode(['success' => false, 'message' => 'شما مجاز به ویرایش این کلاس نیستید.'], JSON_UNESCAPED_UNICODE);
    exit;
}

qc_ensure_schema($pdo);

$action = $_POST['action'] ?? $_GET['action'] ?? '';

if ($action === 'upload' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $upload_dir = dirname(dirname(__DIR__)) . '/uploads/term-plan-voices';
    if (!is_dir($upload_dir)) {
        @mkdir($upload_dir, 0755, true);
    }

    $file = $_FILES['audio_file'] ?? null;
    if (!$file || empty($file['tmp_name'])) {
        echo json_encode(['success' => false, 'message' => 'فایل صوتی یافت نشد.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Check size (max 25MB)
    if ($file['size'] > 25 * 1024 * 1024) {
        echo json_encode(['success' => false, 'message' => 'حجم فایل بیشتر از حد مجاز (۲۵ مگابایت) است.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $ext = strtolower((string)pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
    if (!$ext || !in_array($ext, ['mp3', 'm4a', 'mp4', 'wav', 'ogg', 'webm', 'aac'], true)) {
        $ext = 'webm';
    }

    $filename = 'tp_voice_' . $class_id . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $target = $upload_dir . '/' . $filename;

    if (!move_uploaded_file($file['tmp_name'], $target)) {
        echo json_encode(['success' => false, 'message' => 'خطا در ذخیره فایل روی سرور.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $rel_path = '../../uploads/term-plan-voices/' . $filename;
    $orig_name = mb_substr((string)($file['name'] ?? ('voice.' . $ext)), 0, 150);
    $size = (int)$file['size'];

    // Preserve original recorded_at when updating an existing active voice so re-recording after S.3 doesn't unfairly penalize QC
    $st_up = $pdo->prepare("
        INSERT INTO term_plan_voice (class_id, teacher_id, audio_path, original_name, file_size, recorded_at, is_deleted)
        VALUES (?, ?, ?, ?, ?, NOW(), 0)
        ON DUPLICATE KEY UPDATE
            teacher_id = VALUES(teacher_id),
            audio_path = VALUES(audio_path),
            original_name = VALUES(original_name),
            file_size = VALUES(file_size),
            recorded_at = IF(is_deleted = 0 AND recorded_at IS NOT NULL, recorded_at, NOW()),
            is_deleted = 0,
            updated_at = NOW()
    ");
    $st_up->execute([$class_id, $teacher_id, $rel_path, $orig_name, $size]);

    echo json_encode([
        'success' => true,
        'message' => 'ویس پلن کلی با موفقیت ذخیره شد.',
        'audio_path' => $rel_path,
        'recorded_at' => date('Y/m/d H:i'),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $st_del = $pdo->prepare("UPDATE term_plan_voice SET is_deleted = 1 WHERE class_id = ? AND teacher_id = ?");
    $st_del->execute([$class_id, $teacher_id]);

    echo json_encode(['success' => true, 'message' => 'ویس حذف شد.'], JSON_UNESCAPED_UNICODE);
    exit;
}

echo json_encode(['success' => false, 'message' => 'عملیات نامعتبر است.'], JSON_UNESCAPED_UNICODE);
