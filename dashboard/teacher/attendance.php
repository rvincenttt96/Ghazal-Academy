<?php
$title = 'حضور و غیاب';
$current_page = 'attendance.php';
require_once 'layout.php';
require_once '../../includes/db.php';
require_once '../../includes/terms.php';
require_once '../../includes/term-plan.php';
require_role('teacher');

$teacher_id = (int)$_SESSION['user_id'];

$stmt = $pdo->prepare("
    SELECT c.id, c.title, c.schedule, c.schedule_type, c.is_off_calendar, c.week_days, c.sessions_per_week, c.custom_start_date, c.created_at
    FROM classes c
    LEFT JOIN terms t ON c.term_id = t.id
    WHERE c.teacher_id = ?
      AND c.is_deleted = 0
      AND (" . term_sql_teaching('t') . " OR c.term_id IS NULL)
      AND IFNULL(c.is_archived, 0) = 0
    ORDER BY c.title ASC
");
$stmt->execute([$teacher_id]);
$classes = $stmt->fetchAll(PDO::FETCH_ASSOC);

$odd_classes = [];
$even_classes = [];
$offcal_classes = [];

foreach ($classes as $class) {
    if (!empty($class['is_off_calendar'])) {
        $offcal_classes[] = $class;
    } elseif ($class['schedule_type'] === 'odd') {
        $odd_classes[] = $class;
    } else {
        $even_classes[] = $class;
    }
}

function trc_render_group($label, $dot_cls, array $list, $is_offcal = false) {
    ?>
    <section class="trc-panel">
        <h2 class="trc-group-title"><span class="trc-group-dot <?= $dot_cls ?>"></span><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></h2>
        <?php if (empty($list)): ?>
            <p style="margin:0;color:#64748b;font-size:0.86rem;">کلاسی در این بخش ثبت نشده است.</p>
        <?php else: ?>
            <div class="trc-class-grid">
                <?php foreach ($list as $class):
                    $meta = [];
                    if ($is_offcal && function_exists('term_plan_offcal_day_names')) {
                        $dl = term_plan_offcal_day_names($class);
                        if ($dl !== '') $meta[] = $dl;
                    }
                    if (!empty($class['schedule'])) {
                        $meta[] = $class['schedule'];
                    }
                ?>
                    <a href="attendance-students.php?class_id=<?= (int)$class['id'] ?>" class="trc-class-card">
                        <div>
                            <div class="trc-class-name">
                                <bdi><?= htmlspecialchars($class['title'], ENT_QUOTES, 'UTF-8') ?></bdi><?= class_live_dot($class) ?>
                            </div>
                            <?php if ($meta): ?>
                                <div class="trc-class-meta"><bdi><?= htmlspecialchars(implode(' · ', $meta), ENT_QUOTES, 'UTF-8') ?></bdi></div>
                            <?php endif; ?>
                        </div>
                        <svg class="trc-class-arrow" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <polyline points="15 18 9 12 15 6"></polyline>
                        </svg>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
    <?php
}
?>
<link href="../../assets/css/teacher/attendance.css?v=rc3" rel="stylesheet">

<div class="trc-shell">
    <section class="trc-panel">
        <div class="trc-head">
            <div class="trc-title-row">
                <span class="trc-eyebrow">Roll Call</span>
                <h1>حضور و غیاب کلاس‌های من</h1>
            </div>
            <span class="trc-kpi"><?= count($classes) ?> کلاس فعال</span>
        </div>
    </section>

    <?php trc_render_group('روزهای فرد (Sun / Tue / Thu)', '', $odd_classes, false); ?>
    <?php trc_render_group('روزهای زوج (Sat / Mon / Wed)', 'is-even', $even_classes, false); ?>
    <?php if (!empty($offcal_classes)) trc_render_group('کلاس‌های آف‌کلندر', 'is-offcal', $offcal_classes, true); ?>
</div>

<?php require_once 'layout-end.php'; ?>
