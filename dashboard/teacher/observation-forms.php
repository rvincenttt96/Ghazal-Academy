<?php
$title = 'فرم‌های نظارت (TOC)';
$current_page = 'observation-forms.php';
require_once 'layout.php';
require_once '../../includes/jdate.php';

$teacher_id = (int)($_SESSION['user_id'] ?? 0);
$err_msg = trim((string)($_GET['error'] ?? ''));

$stmt = $pdo->prepare("
    SELECT
        of.id,
        of.date,
        of.class_level,
        of.number_of_students,
        of.observer_name,
        c.title AS class_title,
        t.title AS term_title
    FROM observation_forms of
    JOIN classes c ON of.class_id = c.id
    JOIN terms t ON c.term_id = t.id
    WHERE of.teacher_id = ?
    ORDER BY of.date DESC, of.created_at DESC
");
$stmt->execute([$teacher_id]);
$forms = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="tc-page-head">
    <div>
        <h1>فرم‌های نظارت کلاس (<bdi dir="ltr">TOC Forms</bdi>)</h1>
        <p>گزارش‌های ارزیابی و نظارت ثبت‌شده توسط سوپروایزر برای کلاس‌های شما</p>
    </div>
</div>

<?php if ($err_msg !== ''): ?>
    <div class="alert alert-danger" style="border-radius:14px;"><?= htmlspecialchars($err_msg, ENT_QUOTES, 'UTF-8') ?></div>
<?php endif; ?>

<?php if (empty($forms)): ?>
    <div class="qb-empty">
        <div class="qb-empty-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
        </div>
        <h5>هنوز فرم نظارتی ثبت نشده است</h5>
        <p>پس از ثبت ارزیابی کلاس توسط سوپروایزر، گزارش آن اینجا نمایش داده می‌شود.</p>
    </div>
<?php else: ?>
    <!-- Mobile Vertical Cards (< 992px) -->
    <div class="tc-mlist d-lg-none">
        <?php foreach ($forms as $form): ?>
            <article class="tc-mcard">
                <div class="tc-mcard-head">
                    <h3 class="tc-mcard-title"><bdi dir="ltr"><?= htmlspecialchars($form['class_title'], ENT_QUOTES, 'UTF-8') ?></bdi></h3>
                    <span class="badge bg-secondary"><bdi dir="ltr"><?= htmlspecialchars(jdate('Y/m/d', strtotime($form['date'])), ENT_QUOTES, 'UTF-8') ?></bdi></span>
                </div>
                <div class="tc-mrow">
                    <span class="tc-mcard-sub">ترم</span>
                    <strong><bdi dir="ltr"><?= htmlspecialchars($form['term_title'], ENT_QUOTES, 'UTF-8') ?></bdi></strong>
                </div>
                <div class="tc-mrow">
                    <span class="tc-mcard-sub">ناظر (Observer)</span>
                    <strong><bdi><?= htmlspecialchars($form['observer_name'], ENT_QUOTES, 'UTF-8') ?></bdi></strong>
                </div>
                <div class="tc-mrow">
                    <span class="tc-mcard-sub">سطح / تعداد دانش‌آموز</span>
                    <strong><bdi dir="ltr"><?= htmlspecialchars($form['class_level'] ?? '—', ENT_QUOTES, 'UTF-8') ?></bdi> · <?= htmlspecialchars((string)($form['number_of_students'] ?? '—'), ENT_QUOTES, 'UTF-8') ?> نفر</strong>
                </div>
                <div class="tc-mcard-actions">
                    <a href="observation-form-view.php?id=<?= (int)$form['id'] ?>" class="btn btn-primary w-100" style="background:#e11d48;border-color:rgba(251,113,133,0.4);">مشاهده جزئیات فرم</a>
                </div>
            </article>
        <?php endforeach; ?>
    </div>

    <!-- Desktop Table (>= 992px) -->
    <div class="tc-card d-none d-lg-block">
        <div class="tc-card-body">
            <div class="table-responsive">
                <table class="table table-bordered align-middle mb-0" style="color:#f8fafc;border-color:rgba(255,255,255,0.08);font-variant-numeric:tabular-nums;">
                    <thead>
                        <tr style="background:#162033;color:#f8fafc;">
                            <th>تاریخ</th>
                            <th>کلاس</th>
                            <th>ترم</th>
                            <th>ناظر</th>
                            <th>سطح</th>
                            <th>تعداد دانش‌آموز</th>
                            <th>عملیات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($forms as $form): ?>
                        <tr>
                            <td><bdi dir="ltr"><?= htmlspecialchars(jdate('Y/m/d', strtotime($form['date'])), ENT_QUOTES, 'UTF-8') ?></bdi></td>
                            <td><bdi dir="ltr"><?= htmlspecialchars($form['class_title'], ENT_QUOTES, 'UTF-8') ?></bdi></td>
                            <td><bdi dir="ltr"><?= htmlspecialchars($form['term_title'], ENT_QUOTES, 'UTF-8') ?></bdi></td>
                            <td><bdi><?= htmlspecialchars($form['observer_name'], ENT_QUOTES, 'UTF-8') ?></bdi></td>
                            <td><bdi dir="ltr"><?= htmlspecialchars($form['class_level'] ?? '—', ENT_QUOTES, 'UTF-8') ?></bdi></td>
                            <td><?= htmlspecialchars((string)($form['number_of_students'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></td>
                            <td>
                                <a href="observation-form-view.php?id=<?= (int)$form['id'] ?>" class="btn btn-sm btn-primary tc-btn" style="background:#e11d48;border-color:rgba(251,113,133,0.4);">مشاهده جزئیات</a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php require_once 'layout-end.php'; ?>
