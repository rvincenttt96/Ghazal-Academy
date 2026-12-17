<?php
$title = 'Roll Call';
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
?>
<link href="../../assets/css/teacher/attendance.css?v=rc2" rel="stylesheet">
<div class="card attendance-main-card">
    <div class="card-header">
        <h5 class="mb-0 text-white">Roll Call</h5>
    </div>
    <div class="card-body">
        <h6 class="text-white mb-3">Sun / Tue / Thu</h6>
        <?php if (!empty($odd_classes)): ?>
            <div class="row g-3">
                <?php foreach ($odd_classes as $class): ?>
                <div class="col-12 col-md-6 col-lg-4">
                    <a href="attendance-students.php?class_id=<?= (int)$class['id'] ?>" class="d-block text-decoration-none">
                        <div class="card h-100 attendance-card text-white">
                            <div class="card-body text-center">
                                <h6 class="card-title mb-1"><bdi><?= htmlspecialchars($class['title'], ENT_QUOTES, 'UTF-8') ?></bdi><?= class_live_dot($class) ?></h6>
                                <?php if (!empty($class['schedule'])): ?>
                                    <small class="text-white-50"><bdi dir="ltr"><?= htmlspecialchars($class['schedule'], ENT_QUOTES, 'UTF-8') ?></bdi></small>
                                <?php endif; ?>
                            </div>
                        </div>
                    </a>
                </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="text-muted">No classes available</p>
        <?php endif; ?>

        <hr>
        <div class="attendance-divider"></div>

        <h6 class="text-white mb-3">Sat / Mon / Wed</h6>
        <?php if (!empty($even_classes)): ?>
            <div class="row g-3">
                <?php foreach ($even_classes as $class): ?>
                <div class="col-12 col-md-6 col-lg-4">
                    <a href="attendance-students.php?class_id=<?= (int)$class['id'] ?>" class="d-block text-decoration-none">
                        <div class="card h-100 attendance-card text-white">
                            <div class="card-body text-center">
                                <h6 class="card-title mb-1"><bdi><?= htmlspecialchars($class['title'], ENT_QUOTES, 'UTF-8') ?></bdi><?= class_live_dot($class) ?></h6>
                                <?php if (!empty($class['schedule'])): ?>
                                    <small class="text-white-50"><bdi dir="ltr"><?= htmlspecialchars($class['schedule'], ENT_QUOTES, 'UTF-8') ?></bdi></small>
                                <?php endif; ?>
                            </div>
                        </div>
                    </a>
                </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="text-muted">No classes available</p>
        <?php endif; ?>

        <?php if (!empty($offcal_classes)): ?>
            <hr>
            <div class="attendance-divider"></div>
            <h6 class="text-white mb-3">Off-Calendar Classes</h6>
            <div class="row g-3">
                <?php foreach ($offcal_classes as $class):
                    $days_lbl = function_exists('term_plan_offcal_day_names') ? term_plan_offcal_day_names($class) : '';
                ?>
                <div class="col-12 col-md-6 col-lg-4">
                    <a href="attendance-students.php?class_id=<?= (int)$class['id'] ?>" class="d-block text-decoration-none">
                        <div class="card h-100 attendance-card text-white">
                            <div class="card-body text-center">
                                <h6 class="card-title mb-1"><bdi><?= htmlspecialchars($class['title'], ENT_QUOTES, 'UTF-8') ?></bdi><?= class_live_dot($class) ?></h6>
                                <small class="text-white-50">
                                    <?= htmlspecialchars($days_lbl !== '' ? $days_lbl : 'آف‌کلندر', ENT_QUOTES, 'UTF-8') ?>
                                    <?php if (!empty($class['schedule'])): ?> · <bdi dir="ltr"><?= htmlspecialchars($class['schedule'], ENT_QUOTES, 'UTF-8') ?></bdi><?php endif; ?>
                                </small>
                            </div>
                        </div>
                    </a>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once 'layout-end.php'; ?>
