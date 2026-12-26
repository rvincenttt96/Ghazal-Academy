<?php
require_once '../../includes/auth.php';
require_once '../../includes/db.php';
require_role('teacher');

$teacher_id = (int)($_SESSION['user_id'] ?? 0);
$class_id = (int)($_GET['class_id'] ?? 0);

if (!$class_id) {
    header("Location: classes.php?error=" . urlencode('کلاسی انتخاب نشده است.'));
    exit;
}

$stmt = $pdo->prepare("SELECT title FROM classes WHERE id = ? AND teacher_id = ? AND is_deleted = 0");
$stmt->execute([$class_id, $teacher_id]);
$class_title = $stmt->fetchColumn();

if (!$class_title) {
    header("Location: classes.php?error=" . urlencode('کلاس یافت نشد یا دسترسی مجاز نیست.'));
    exit;
}

$stmt = $pdo->prepare("
    SELECT u.full_name, u.username AS student_code
    FROM users u
    JOIN class_students cs ON u.id = cs.user_id
    WHERE cs.class_id = ?
      AND u.role = 'student'
      AND u.is_deleted = 0
    ORDER BY u.full_name
");
$stmt->execute([$class_id]);
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

$title = 'دانش‌آموزان کلاس';
$current_page = 'classes.php';
require_once 'layout.php';
?>

<div class="tc-page-head">
    <div>
        <h1>دانش‌آموزان کلاس <bdi dir="ltr"><?= htmlspecialchars($class_title, ENT_QUOTES, 'UTF-8') ?></bdi></h1>
        <p>تعداد کل: <strong style="font-variant-numeric:tabular-nums;"><?= count($students) ?></strong> نفر</p>
    </div>
    <a href="classes.php" class="btn btn-outline-light tc-btn">بازگشت به کلاس‌ها</a>
</div>

<?php if (empty($students)): ?>
    <div class="qb-empty">
        <h5>دانش‌آموزی در این کلاس ثبت نشده است</h5>
    </div>
<?php else: ?>
    <div class="tc-mlist">
        <?php foreach ($students as $student): ?>
            <article class="tc-mcard">
                <div class="tc-mrow">
                    <strong style="color:#f8fafc;"><bdi><?= htmlspecialchars($student['full_name'], ENT_QUOTES, 'UTF-8') ?></bdi></strong>
                    <span class="badge bg-secondary" style="font-variant-numeric:tabular-nums;"><bdi dir="ltr"><?= htmlspecialchars($student['student_code'], ENT_QUOTES, 'UTF-8') ?></bdi></span>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require_once 'layout-end.php'; ?>
