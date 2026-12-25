<?php
$title = 'Assignments';
$current_page = 'assignments.php';
require_once 'layout.php';
require_once '../../includes/db.php';
require_once '../../includes/assignments.php';
require_role('student');

$student_id = (int)$_SESSION['user_id'];
$list_error = '';
$groups = [];
try {
    assignments_ensure_schema($pdo);
    $rows = assignments_student_list($pdo, $student_id);
    foreach ($rows as $row) {
        $key = (string)($row['class_title'] ?? 'کلاس');
        $groups[$key][] = assignments_public_student($row);
    }
} catch (Exception $e) {
    error_log('student assignments.php: ' . $e->getMessage());
    $list_error = 'الان لیست تکلیف در دسترس نیست. یک بار دیگر صفحه را تازه کنید.';
}
?>
<link href="../../assets/css/quiz-builder.css?v=qb7" rel="stylesheet">
<link href="../../assets/css/assignments.css?v=asg5" rel="stylesheet">
<div class="qb-page asg-page">
    <div class="qb-head">
        <div>
            <h1><span><?= st_t('nav_assignments', 'تکالیف من') ?></span></h1>
            <p>تکلیفی که معلم برای جلسه کلاس گذاشته اینجا می‌آید. تا ۵ عکس و ویس می‌توانید آپلود کنید. وضعیت بررسی معلم (کامل، ناقص یا عدم تحویل) همین‌جا دیده می‌شود.</p>
        </div>
    </div>

    <?php if ($list_error): ?>
        <div class="qb-empty">
            <div class="qb-empty-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
            </div>
            <h5>لیست تکلیف لود نشد</h5>
            <p><?= assignments_h($list_error) ?></p>
        </div>
    <?php elseif (!$groups): ?>
        <div class="qb-empty">
            <div class="qb-empty-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m21.44 11.05-9.19 9.19a6 6 0 0 1-8.49-8.49l8.57-8.57A4 4 0 1 1 18 8.84l-8.59 8.57a2 2 0 0 1-2.83-2.83l8.49-8.48"/></svg>
            </div>
            <h5>هنوز تکلیفی گذاشته نشده</h5>
            <p>وقتی معلم برای جلسه‌ای تکلیف تعریف کند، اینجا نمایش داده می‌شود.</p>
        </div>
    <?php else: ?>
        <?php foreach ($groups as $class_title => $items): ?>
            <section class="qb-exams">
                <h2><bdi dir="ltr"><?= assignments_h($class_title) ?></bdi></h2>
                <div class="qb-cards">
                    <?php foreach ($items as $item):
                        $pill = $item['status_key'] === 'submitted' ? 'ready' : ($item['status_key'] === 'late' ? 'draft' : ($item['status_key'] === 'overdue' ? 'failed' : 'pending'));
                    ?>
                        <a class="qb-card" href="assignment.php?id=<?= (int)$item['id'] ?>">
                            <div>
                                <h2><bdi><?= assignments_h($item['title']) ?></bdi></h2>
                                <div class="qb-card-meta">
                                    <span class="qb-pill qb-pill-<?= assignments_h($pill) ?>"><?= assignments_h($item['status_label']) ?></span>
                                    <span><bdi dir="ltr">S.<?= (int)$item['session_no'] ?></bdi></span>
                                    <?php if (!empty($item['file_count'])): ?>
                                        <span><?= (int)$item['file_count'] ?> فایل</span>
                                    <?php endif; ?>
                                    <?php if ($item['due_label'] !== ''): ?>
                                        <span>مهلت <bdi dir="ltr"><?= assignments_h($item['due_label']) ?></bdi></span>
                                    <?php endif; ?>
                                    <?php if ($item['has_teacher_file']): ?>
                                        <span>پیوست معلم</span>
                                    <?php endif; ?>
                                    <?php if (!empty($item['graded'])):
                                        $revPill = ($item['review_status'] ?? '') === 'complete'
                                            ? 'ready'
                                            : ((($item['review_status'] ?? '') === 'incomplete') ? 'draft' : 'failed');
                                    ?>
                                        <span class="qb-pill qb-pill-<?= assignments_h($revPill) ?>">نتیجه معلم: <?= assignments_h($item['score_label']) ?></span>
                                    <?php elseif (!empty($item['submitted'])): ?>
                                        <span class="qb-pill qb-pill-pending">در انتظار بررسی معلم</span>
                                    <?php endif; ?>
                                </div>
                                <?php if (!empty($item['graded']) && trim((string)($item['feedback'] ?? '')) !== ''): ?>
                                    <p class="qb-hint" style="margin:6px 0 0;color:#cbd5e1;">توضیح معلم: <?= assignments_h($item['feedback']) ?></p>
                                <?php endif; ?>
                            </div>
                            <span class="qb-card-go"><?= assignments_h($item['cta']) ?> ←</span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
<?php require_once 'layout-end.php'; ?>
