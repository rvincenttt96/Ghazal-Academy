<?php
$title = 'طرح درس';
$current_page = 'term-plan.php';
require_once 'layout.php';
require_once '../../includes/db.php';
require_once '../../includes/terms.php';
require_once '../../includes/term-plan.php';
require_role('teacher');

$teacher_id = (int)$_SESSION['user_id'];
term_plan_ensure_schema($pdo);
$classes = term_plan_teacher_classes($pdo, $teacher_id);
$class_ids = array_map(function ($c) { return (int)$c['id']; }, $classes);
$stats_map = term_plan_classes_stats($pdo, $class_ids);
$tp_error = trim((string)($_GET['error'] ?? ''));
?>
<link href="../../assets/css/term-plan.css?v=tp4" rel="stylesheet">
<div class="tp-page">
    <div class="tp-head">
        <div>
            <h1>طرح درس <span style="opacity:.75;font-size:.82em">(<bdi dir="ltr">Term Plan</bdi>)</span></h1>
            <p>برنامهٔ جلسات هر کلاس، وضعیت ثبت روش ارائه و ویس پلن کلی ترم</p>
        </div>
        <span class="tp-count-pill tc-num"><?= count($classes) ?> کلاس فعال</span>
    </div>

    <?php if ($tp_error !== ''): ?>
        <div class="alert alert-danger mb-3" role="alert" aria-live="polite"><?= term_plan_h($tp_error) ?></div>
    <?php endif; ?>

    <?php if (!$classes): ?>
        <div class="tp-empty">
            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="1.6"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
            <h5>کلاسی برای این ترم نیست</h5>
            <p class="mb-0">وقتی کلاسی به شما وصل باشد، کارت‌های ترم اینجا نمایش داده می‌شود.</p>
        </div>
    <?php else: ?>
        <div class="tp-cards">
            <?php foreach ($classes as $class):
                $cid = (int)$class['id'];
                $progress = term_plan_progress($class);
                $badge = term_plan_day_badge($class);
                $time = term_plan_display_time($class);
                $st = $stats_map[$cid] ?? ['total_tasks' => 0, 'checked_tasks' => 0, 'has_voice' => false];
                $t_total = (int)$st['total_tasks'];
                $t_chk = (int)$st['checked_tasks'];
                $t_pct = $t_total > 0 ? (int)round(($t_chk / $t_total) * 100) : 0;
                $has_voice = !empty($st['has_voice']);
            ?>
            <a class="tp-card" href="term-plan-details.php?class_id=<?= $cid ?>">
                <div class="tp-card-header">
                    <div>
                        <h2><bdi dir="ltr"><?= term_plan_h($class['title']) ?></bdi><?= class_live_dot($class) ?></h2>
                    </div>
                    <div class="tp-meta">
                        <div class="tp-badges">
                            <?= term_plan_type_badge_html($class) ?>
                            <span class="day-badge <?= $badge[0] ?>"><?= term_plan_h($badge[1]) ?></span>
                            <span class="tp-voice-chip <?= $has_voice ? 'has-voice' : 'no-voice' ?>">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"/><path d="M19 10v2a7 7 0 0 1-14 0v-2"/></svg>
                                <span><?= $has_voice ? 'ویس ثبت شده' : 'در انتظار ویس' ?></span>
                            </span>
                        </div>
                        <span class="time-badge"><bdi dir="ltr"><?= term_plan_h($time) ?></bdi></span>
                    </div>
                </div>
                <div class="tp-progress">
                    <?= term_plan_progress_ring_html($progress) ?>
                </div>
                <div class="tp-card-foot">
                    <div class="tp-card-foot-top">
                        <span>تسک‌های تکمیل‌شده</span>
                        <span><?= $t_total > 0 ? ($t_chk . ' از ' . $t_total . ' (' . $t_pct . '%)') : 'بدون تسک' ?></span>
                    </div>
                    <div class="tp-task-bar">
                        <div class="tp-task-bar-fill" style="width: <?= $t_pct ?>%;"></div>
                    </div>
                </div>
            </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<?php require_once 'layout-end.php'; ?>
