<?php
require_once '../../includes/auth.php';
require_once '../../includes/db.php';
require_role('teacher');

$user_id = (int)($_SESSION['user_id'] ?? 0);
$message = '';
$error = '';

$stmt = $pdo->prepare("SELECT full_name, username, avatar FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    header("Location: index.php?error=" . urlencode('کاربر یافت نشد.'));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['avatar'])) {
    $upload_dir = '../../uploads/avatars/';
    if (!is_dir($upload_dir)) {
        @mkdir($upload_dir, 0755, true);
    }
    $file = $_FILES['avatar'];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error = 'خطا در آپلود فایل.';
    } elseif ($file['size'] > 2 * 1024 * 1024) {
        $error = 'حجم فایل نباید بیشتر از ۲ مگابایت باشد.';
    } else {
        $mime_map = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ];
        $real_mime = mime_content_type($file['tmp_name']);
        if (!isset($mime_map[$real_mime])) {
            $error = 'فقط فرمت‌های JPG، PNG و WebP مجاز هستند.';
        } else {
            $ext = $mime_map[$real_mime];
            $new_filename = 'teacher_' . $user_id . '_' . time() . '.' . $ext;
            $target_path = $upload_dir . $new_filename;

            if (move_uploaded_file($file['tmp_name'], $target_path)) {
                if (!empty($user['avatar'])) {
                    $old_path = '../../' . ltrim((string)$user['avatar'], '/');
                    if (is_file($old_path)) {
                        @unlink($old_path);
                    }
                }

                $avatar_url_new = '/uploads/avatars/' . $new_filename;
                $stmt = $pdo->prepare("UPDATE users SET avatar = ? WHERE id = ?");
                $stmt->execute([$avatar_url_new, $user_id]);

                $_SESSION['avatar'] = $avatar_url_new;
                $user['avatar'] = $avatar_url_new;
                $message = 'عکس پروفایل با موفقیت به‌روزرسانی شد.';
            } else {
                $error = 'خطا در ذخیره فایل روی سرور.';
            }
        }
    }
}

$title = 'پروفایل من';
$current_page = 'profile.php';
require_once 'layout.php';
$preview_avatar = !empty($user['avatar']) ? $user['avatar'] : '../../uploads/avatars/daweid-icon-7797704_640.png';
?>

<div class="tc-page-head">
    <div>
        <h1>پروفایل من</h1>
        <p>مشاهده مشخصات و تغییر تصویر پروفایل مدرس</p>
    </div>
    <a href="index.php" class="btn btn-outline-light tc-btn">بازگشت به داشبورد</a>
</div>

<div class="tc-card" style="max-width:680px;margin-inline:auto;">
    <div class="tc-card-body">
        <?php if ($message !== ''): ?>
            <div class="alert alert-success" style="border-radius:12px;"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>
        <?php if ($error !== ''): ?>
            <div class="alert alert-danger" style="border-radius:12px;"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <div class="text-center mb-4">
            <div class="tc-avatar-ring" style="width:116px;height:116px;">
                <img src="<?= htmlspecialchars($preview_avatar, ENT_QUOTES, 'UTF-8') ?>" alt="عکس پروفایل" width="116" height="116">
            </div>
            <h4 class="mt-2 mb-1 fw-bold" style="color:#f8fafc;"><bdi><?= htmlspecialchars((string)$user['full_name'], ENT_QUOTES, 'UTF-8') ?></bdi></h4>
            <?php if (!empty($user['username'])): ?>
                <div style="color:#94a3b8;font-size:0.86rem;font-variant-numeric:tabular-nums;"><bdi dir="ltr"><?= htmlspecialchars((string)$user['username'], ENT_QUOTES, 'UTF-8') ?></bdi></div>
            <?php endif; ?>
        </div>

        <form method="POST" enctype="multipart/form-data">
            <div class="mb-3">
                <label for="teacherAvatarInput" class="form-label fw-bold" style="color:#cbd5e1;">انتخاب عکس پروفایل جدید</label>
                <input type="file" id="teacherAvatarInput" name="avatar" class="form-control" accept="image/jpeg,image/png,image/webp" required style="background:#162033;border:1px solid rgba(255,255,255,0.14);color:#f8fafc;border-radius:12px;min-height:46px;">
                <div class="form-text" style="color:#94a3b8;">فرمت‌های مجاز: JPG، PNG، WebP — حداکثر ۲ مگابایت</div>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                <button type="submit" class="btn btn-success tc-btn flex-fill">آپلود عکس جدید</button>
                <a href="index.php" class="btn btn-outline-light tc-btn">بازگشت</a>
            </div>
        </form>
    </div>
</div>

<?php require_once 'layout-end.php'; ?>
