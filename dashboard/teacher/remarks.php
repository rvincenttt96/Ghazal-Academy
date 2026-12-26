<?php
require_once '../../includes/auth.php';
require_once '../../includes/db.php';
require_role('teacher');

$teacher_id = (int)($_SESSION['user_id'] ?? 0);
$class_id = (int)($_GET['class_id'] ?? 0);
if ($class_id <= 0) {
    header("Location: classes.php?error=" . urlencode('کلاسی انتخاب نشده است.'));
    exit;
}

$stmt = $pdo->prepare("
    SELECT c.title, u.full_name AS teacher_name
    FROM classes c
    JOIN users u ON c.teacher_id = u.id
    WHERE c.id = ? AND c.teacher_id = ? AND c.is_deleted = 0
");
$stmt->execute([$class_id, $teacher_id]);
$class_info = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$class_info) {
    header("Location: classes.php?error=" . urlencode('کلاس یافت نشد یا دسترسی مجاز نیست.'));
    exit;
}

$remarks = [];
for ($i = 1; $i <= 13; $i++) {
    $remarks[$i] = '';
}

$stmt = $pdo->prepare("SELECT remark_number, content FROM remarks WHERE class_id = ?");
$stmt->execute([$class_id]);
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $remarks[(int)$row['remark_number']] = (string)$row['content'];
}

$success_message = $_GET['success'] ?? null;
$error_message = $_GET['error'] ?? null;

$title = 'یادداشت‌های کلاس';
$current_page = 'classes.php';
require_once 'layout.php';
?>

<div class="tc-page-head">
    <div>
        <h1>یادداشت‌های کلاس <bdi dir="ltr"><?= htmlspecialchars($class_info['title'], ENT_QUOTES, 'UTF-8') ?></bdi></h1>
        <p>مدرس: <bdi><?= htmlspecialchars($class_info['teacher_name'], ENT_QUOTES, 'UTF-8') ?></bdi></p>
    </div>
    <a href="classes.php" class="btn btn-outline-light tc-btn">بازگشت به کلاس‌ها</a>
</div>

<?php if ($success_message): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert" style="border-radius:14px;">
        یادداشت‌ها با موفقیت ذخیره شدند.
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="بستن"></button>
    </div>
<?php endif; ?>

<?php if ($error_message): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert" style="border-radius:14px;">
        <?= htmlspecialchars((string)$error_message, ENT_QUOTES, 'UTF-8') ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="بستن"></button>
    </div>
<?php endif; ?>

<div class="tc-card">
    <div class="tc-card-body">
        <form method="POST" action="save-remarks.php">
            <input type="hidden" name="class_id" value="<?= (int)$class_id ?>">
            <div class="row g-3">
                <?php for ($i = 1; $i <= 13; $i++): ?>
                <div class="col-12 col-md-6 col-lg-4">
                    <label for="remark_<?= $i ?>" class="form-label fw-bold" style="color:#cbd5e1;">یادداشت جلسه <?= $i ?></label>
                    <textarea id="remark_<?= $i ?>" name="remarks[<?= $i ?>]" class="form-control" rows="3" style="background:#162033;border:1px solid rgba(255,255,255,0.14);color:#f8fafc;border-radius:12px;" placeholder="توضیح جلسه <?= $i ?>…"><?= htmlspecialchars($remarks[$i], ENT_QUOTES, 'UTF-8') ?></textarea>
                </div>
                <?php endfor; ?>
            </div>
            <div class="d-flex gap-2 flex-wrap mt-4">
                <button type="submit" class="btn btn-primary tc-btn" style="background:#e11d48;border-color:rgba(251,113,133,0.4);">ذخیره یادداشت‌ها</button>
                <a href="classes.php" class="btn btn-outline-light tc-btn">بازگشت</a>
            </div>
        </form>
    </div>
</div>

<?php require_once 'layout-end.php'; ?>
