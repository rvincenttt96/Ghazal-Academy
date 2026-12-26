<?php
$title = 'داشبورد مدرس';
$current_page = 'index.php';
require_once 'layout.php';

$teacher_id = (int)($_SESSION['user_id'] ?? 0);
$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM classes c
    LEFT JOIN terms t ON c.term_id = t.id
    WHERE c.teacher_id = ?
      AND c.is_deleted = 0
      AND (" . term_sql_teaching('t') . " OR c.term_id IS NULL)
      AND IFNULL(c.is_archived, 0) = 0
");
$stmt->execute([$teacher_id]);
$active_class_count = (int)$stmt->fetchColumn();

$tiles = [
    [
        'id' => 'classes',
        'url' => 'classes.php',
        'title' => 'کلاس‌های من',
        'sub' => $active_class_count . ' کلاس فعال و لینک الوکام',
        'icon' => $teacher_nav_items[1]['icon'],
    ],
    [
        'id' => 'attendance',
        'url' => 'attendance.php',
        'title' => 'حضور و غیاب',
        'sub' => 'ثبت حضور، غیبت و پیامک تأخیر',
        'icon' => $teacher_nav_items[2]['icon'],
    ],
    [
        'id' => 'assignments',
        'url' => 'assignments.php',
        'title' => 'تکالیف کلاسی',
        'sub' => 'تعریف تکلیف و بررسی پاسخ‌ها',
        'icon' => $teacher_nav_items[3]['icon'],
    ],
    [
        'id' => 'quiz-scores',
        'url' => 'quiz-scores.php',
        'title' => 'نمرات و کارنامه',
        'sub' => 'ثبت نمرات کوییز، حضور و Bonus',
        'icon' => $teacher_nav_items[4]['icon'],
    ],
    [
        'id' => 'quiz-builder',
        'url' => 'quiz-builder.php',
        'title' => 'آزمون‌ساز',
        'sub' => 'طراحی و ارسال کوییز هوشمند',
        'icon' => $teacher_nav_items[5]['icon'],
    ],
    [
        'id' => 'term-plan',
        'url' => 'term-plan.php',
        'title' => 'طرح درس',
        'sub' => 'چک‌لیست جلسات و ویس پلن ترم',
        'icon' => $teacher_nav_items[6]['icon'],
    ],
    [
        'id' => 'qc',
        'url' => 'qc.php',
        'title' => 'کنترل کیفیت (QC)',
        'sub' => 'امتیاز عملکرد و وضعیت ددلاین‌ها',
        'icon' => $teacher_nav_items[7]['icon'],
    ],
    [
        'id' => 'observation-forms',
        'url' => 'observation-forms.php',
        'title' => 'فرم‌های نظارت (TOC)',
        'sub' => 'گزارش‌های ارزیابی کلاس',
        'icon' => $teacher_nav_items[8]['icon'],
    ],
    [
        'id' => 'error-gravity',
        'url' => 'error-gravity.php',
        'title' => 'تخلفات و تذکرات',
        'sub' => 'ثبت و پیگیری گزارش خطاها',
        'icon' => $teacher_nav_items[9]['icon'],
    ],
    [
        'id' => 'material',
        'url' => 'material.php',
        'title' => 'منابع آموزشی',
        'sub' => 'دسترسی به کلود و فایل‌های تدریس',
        'icon' => $teacher_nav_items[10]['icon'],
    ],
    [
        'id' => 'messages',
        'url' => 'messages.php',
        'title' => 'پیام‌رسان و اطلاعیه‌ها',
        'sub' => 'گفت‌وگو با دانش‌آموزان و سوپروایزر',
        'icon' => $teacher_nav_items[11]['icon'],
    ],
    [
        'id' => 'profile',
        'url' => 'profile.php',
        'title' => 'پروفایل',
        'sub' => 'مشخصات و تغییر عکس پروفایل',
        'icon' => $teacher_nav_items[12]['icon'],
    ],
];
?>

<section class="tc-dash-hero">
    <div>
        <h1 class="tc-dash-greeting">سلام، <bdi><?= htmlspecialchars($display_name, ENT_QUOTES, 'UTF-8') ?></bdi></h1>
        <p class="tc-dash-sub">مدیریت سریع کلاس‌ها، حضور و غیاب، تکالیف، نمرات و طرح درس</p>
    </div>
    <div class="tc-dash-kpis">
        <div class="tc-dash-kpi">
            <span>کلاس فعال:</span>
            <strong><?= $active_class_count ?></strong>
        </div>
    </div>
</section>

<section class="tc-dash-grid" aria-label="بخش‌های پنل مدرس">
    <?php foreach ($tiles as $t): ?>
        <a href="<?= htmlspecialchars($t['url'], ENT_QUOTES, 'UTF-8') ?>" class="tc-dash-tile" data-tile="<?= htmlspecialchars($t['id'], ENT_QUOTES, 'UTF-8') ?>">
            <span class="tc-dash-tile-icon" aria-hidden="true"><?= $t['icon'] ?></span>
            <div>
                <h2><?= htmlspecialchars($t['title'], ENT_QUOTES, 'UTF-8') ?></h2>
                <p><?= htmlspecialchars($t['sub'], ENT_QUOTES, 'UTF-8') ?></p>
            </div>
        </a>
    <?php endforeach; ?>
</section>

<?php require_once 'layout-end.php'; ?>
