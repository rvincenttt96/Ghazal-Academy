<?php
require_once '../../includes/auth.php';
require_once '../../includes/db.php';
require_once '../../includes/parent-phones.php';
require_role('student');

$user_id = (int)($_SESSION['user_id'] ?? 0);
$avatar_message = '';
$avatar_error = '';
$profile_message = trim((string)($_GET['success'] ?? ''));
$profile_error = trim((string)($_GET['error'] ?? ''));

users_ensure_parent_phone_columns($pdo);

$stmt = $pdo->prepare("SELECT username, full_name, phone, father_phone, mother_phone, avatar FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    header("Location: index.php?error=" . urlencode('کاربر یافت نشد.'));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['avatar'])) {
    $upload_dir = '../../uploads/avatars/';

    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }

    $file = $_FILES['avatar'];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $avatar_error = 'خطا در آپلود فایل.';
    } elseif ($file['size'] > 2 * 1024 * 1024) {
        $avatar_error = 'حجم فایل نباید بیشتر از ۲ مگابایت باشد.';
    } else {
        $mime_map = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ];
        $file_type = mime_content_type($file['tmp_name']);

        if (!isset($mime_map[$file_type])) {
            $avatar_error = 'فقط فرمت‌های JPG، PNG و WebP مجاز هستند.';
        } else {
            $ext = $mime_map[$file_type];
            $new_filename = 'student_' . $user_id . '_' . time() . '.' . $ext;
            $target_path = $upload_dir . $new_filename;

            if (move_uploaded_file($file['tmp_name'], $target_path)) {
                if (!empty($user['avatar']) && file_exists('../../' . ltrim($user['avatar'], '/'))) {
                    @unlink('../../' . ltrim($user['avatar'], '/'));
                }

                $avatar_url_new = '/uploads/avatars/' . $new_filename;
                $stmt = $pdo->prepare("UPDATE users SET avatar = ? WHERE id = ?");
                $stmt->execute([$avatar_url_new, $user_id]);

                $avatar_message = 'عکس پروفایل با موفقیت آپلود شد.';
                $user['avatar'] = $avatar_url_new;
            } else {
                $avatar_error = 'خطا در ذخیره فایل.';
            }
        }
    }
}

$title = 'پروفایل من';
$current_page = 'profile.php';
require_once 'layout.php';
$avatar_preview = !empty($user['avatar']) ? $user['avatar'] : '../../uploads/avatars/daweid-icon-7797704_640.png';
?>
<link href="../../assets/css/student/student-profile.css?v=<?= @filemtime(__DIR__ . '/../../assets/css/student/student-profile.css') ?: 2 ?>" rel="stylesheet">

<div class="row g-3">
    <div class="col-12 col-lg-8">
        <div class="card mb-3">
            <div class="card-header">
                <h5 class="mb-0">آپلود عکس پروفایل</h5>
            </div>
            <div class="card-body">
                <?php if ($avatar_message !== ''): ?>
                    <div class="alert alert-success"><?= htmlspecialchars($avatar_message, ENT_QUOTES, 'UTF-8') ?></div>
                <?php endif; ?>
                <?php if ($avatar_error !== ''): ?>
                    <div class="alert alert-danger"><?= htmlspecialchars($avatar_error, ENT_QUOTES, 'UTF-8') ?></div>
                <?php endif; ?>

                <form method="POST" enctype="multipart/form-data">
                    <div class="mb-3">
                        <label class="form-label" for="avatarInput">انتخاب عکس جدید</label>
                        <input type="file" id="avatarInput" name="avatar" class="form-control" accept="image/jpeg,image/png,image/webp" required>
                        <div class="form-text">فرمت‌های مجاز: JPG، PNG، WebP — حداکثر ۲ مگابایت</div>
                    </div>
                    <button type="submit" class="btn btn-success">آپلود عکس</button>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h5 class="mb-0">اطلاعات پروفایل</h5>
            </div>
            <div class="card-body">
                <?php if ($profile_message !== ''): ?>
                    <div class="alert alert-success"><?= htmlspecialchars($profile_message, ENT_QUOTES, 'UTF-8') ?></div>
                <?php endif; ?>
                <?php if ($profile_error !== ''): ?>
                    <div class="alert alert-danger"><?= htmlspecialchars($profile_error, ENT_QUOTES, 'UTF-8') ?></div>
                <?php endif; ?>
                <form method="POST" action="update-profile.php">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="usernameInput">نام کاربری</label>
                            <input type="text" id="usernameInput" class="form-control" dir="ltr" value="<?= htmlspecialchars((string)$user['username'], ENT_QUOTES, 'UTF-8') ?>" disabled>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="fullNameInput">نام و نام خانوادگی *</label>
                            <input type="text" id="fullNameInput" name="full_name" class="form-control" value="<?= htmlspecialchars((string)$user['full_name'], ENT_QUOTES, 'UTF-8') ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="father_phone">شماره پدر</label>
                            <input type="tel" name="father_phone" id="father_phone" class="form-control" dir="ltr"
                                   inputmode="tel" autocomplete="tel"
                                   value="<?= htmlspecialchars((string)($user['father_phone'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                   placeholder="09123456789">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="mother_phone">شماره مادر</label>
                            <input type="tel" name="mother_phone" id="mother_phone" class="form-control" dir="ltr"
                                   inputmode="tel" autocomplete="tel"
                                   value="<?= htmlspecialchars((string)($user['mother_phone'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                   placeholder="09123456789">
                        </div>
                        <div class="col-md-12">
                            <label class="form-label" for="student_phone">شماره تماس دانش‌آموز</label>
                            <input type="tel" name="phone" id="student_phone" class="form-control" dir="ltr"
                                   inputmode="tel" autocomplete="tel"
                                   value="<?= htmlspecialchars((string)($user['phone'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                   placeholder="09123456789">
                        </div>
                    </div>
                    <p class="form-text mt-3 mb-0">شماره پدر و مادر را جدا وارد کنید تا آموزشگاه بتواند در مواقع ضروری با اولیا تماس بگیرد.</p>
                    <div class="mt-3">
                        <button type="submit" class="btn btn-success">به‌روزرسانی اطلاعات</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-4">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0">پیش‌نمایش پروفایل</h5>
            </div>
            <div class="card-body text-center">
                <div class="profile-avatar-container mb-3">
                    <img src="<?= htmlspecialchars($avatar_preview, ENT_QUOTES, 'UTF-8') ?>"
                         alt="عکس پروفایل"
                         class="profile-avatar"
                         width="132" height="132">
                </div>
                <p class="mb-1 fw-bold" style="color:#f8fafc;"><bdi><?= htmlspecialchars((string)$user['full_name'], ENT_QUOTES, 'UTF-8') ?></bdi></p>
                <small class="text-muted"><bdi dir="ltr"><?= htmlspecialchars((string)$user['username'], ENT_QUOTES, 'UTF-8') ?></bdi></small>
            </div>
        </div>
    </div>
</div>

<?php require_once 'layout-end.php'; ?>
