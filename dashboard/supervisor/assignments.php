<?php
$title = 'Assignments';
$current_page = 'assignments.php';
require_once 'layout.php';
require_once '../../includes/db.php';
require_once '../../includes/term-plan.php';
require_once '../../includes/assignments.php';
require_role('supervisor');

$schema_error = '';
$classes = [];
$matrix = [];
try {
    assignments_ensure_schema($pdo);
    $classes = assignments_supervisor_classes($pdo);
    $matrix = assignments_supervisor_matrix($pdo);
} catch (Exception $e) {
    error_log('supervisor assignments.php: ' . $e->getMessage());
    $schema_error = 'الان لیست تکلیف در دسترس نیست. صفحه را تازه کنید.';
}

$selected_id = (int)($_GET['class_id'] ?? 0);
$initial_session = max(0, min(assignments_session_max(), (int)($_GET['session'] ?? 0)));
$active_view = (isset($_GET['view']) && $_GET['view'] === 'matrix') ? 'matrix' : 'cards';

$selected = null;
foreach ($classes as $c) {
    if ((int)$c['id'] === $selected_id) {
        $selected = $c;
        break;
    }
}

$rows = [];
$student_count = 0;
if ($selected && $schema_error === '') {
    $rows = assignments_class_rows($pdo, (int)$selected['id'], 0);
    $student_count = assignments_class_student_count($pdo, (int)$selected['id']);
}
$pub = [];
foreach ($rows as $row) {
    $pub[] = assignments_public_teacher($row);
}
$boot = [
    'ajax' => 'ajax-assignments.php',
    'file' => 'assignment-file.php',
    'class_id' => $selected ? (int)$selected['id'] : 0,
    'initial_session' => $initial_session,
    'session_max' => assignments_session_max(),
    'student_count' => $student_count,
    'assignments' => $pub,
    'score_max' => assignments_score_max(),
    'readonly' => true,
];

function asg_sup_day_key(array $class) {
    $st = strtolower(trim((string)($class['schedule_type'] ?? '')));
    if ($st === 'even' || $st === 'odd') {
        return $st;
    }
    $sc = trim((string)($class['schedule'] ?? ''));
    if (stripos($sc, 'even') !== false || mb_strpos($sc, 'زوج') !== false) {
        return 'even';
    }
    if (stripos($sc, 'odd') !== false || mb_strpos($sc, 'فرد') !== false) {
        return 'odd';
    }
    return 'other';
}
?>
<link href="../../assets/css/quiz-builder.css?v=qb7" rel="stylesheet">
<link href="../../assets/css/assignments.css?v=asg7" rel="stylesheet">
<div class="qb-page asg-page" <?= $selected ? 'data-asg-supervisor data-boot="' . assignments_h(json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '"' : 'data-asg-classes' ?>>
    <div class="qb-head">
        <div>
            <h1><span>Assignments</span></h1>
            <p>تکلیفی که معلم برای جلسه گذاشته، عکس‌ها و ویس پاسخ دانش‌آموز، و وضعیت بررسی معلم (کامل، ناقص یا عدم تحویل) به‌صورت یکپارچه اینجا نمایش داده می‌شود.</p>
        </div>
        <?php if ($selected): ?>
            <div class="asg-head-actions">
                <a class="qb-btn qb-btn-ghost" href="assignments.php">نمای کلاس‌ها</a>
                <a class="qb-btn qb-btn-ghost" href="assignments.php?view=matrix">جدول ۱۳ جلسه</a>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($schema_error): ?>
        <div class="qb-empty">
            <h5>لیست تکلیف لود نشد</h5>
            <p><?= assignments_h($schema_error) ?></p>
        </div>
    <?php elseif (!$selected): ?>
        <?php if (!$classes): ?>
            <div class="qb-empty">
                <h5>کلاسی برای این ترم نیست</h5>
                <p>وقتی کلاس فعال باشد، تکلیف معلم‌ها و جدول وضعیت ۱۳ جلسه از اینجا دیده می‌شود.</p>
            </div>
        <?php else: ?>
            <div class="asg-view-bar" role="tablist" aria-label="نمای تکالیف" data-asg-tabs>
                <button type="button"
                        role="tab"
                        id="asgTabCards"
                        aria-selected="<?= $active_view === 'cards' ? 'true' : 'false' ?>"
                        aria-controls="asgPanelCards"
                        class="asg-view-tab<?= $active_view === 'cards' ? ' is-active' : '' ?>"
                        data-view="cards">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <rect x="3" y="3" width="7" height="7" rx="1.5"></rect>
                        <rect x="14" y="3" width="7" height="7" rx="1.5"></rect>
                        <rect x="3" y="14" width="7" height="7" rx="1.5"></rect>
                        <rect x="14" y="14" width="7" height="7" rx="1.5"></rect>
                    </svg>
                    <span>نمای کلاس‌ها و فایل‌ها</span>
                </button>
                <button type="button"
                        role="tab"
                        id="asgTabMatrix"
                        aria-selected="<?= $active_view === 'matrix' ? 'true' : 'false' ?>"
                        aria-controls="asgPanelMatrix"
                        class="asg-view-tab<?= $active_view === 'matrix' ? ' is-active' : '' ?>"
                        data-view="matrix">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <rect x="3" y="4" width="18" height="16" rx="2"></rect>
                        <line x1="3" y1="10" x2="21" y2="10"></line>
                        <line x1="9" y1="4" x2="9" y2="20"></line>
                        <line x1="15" y1="4" x2="15" y2="20"></line>
                    </svg>
                    <span>جدول وضعیت ۱۳ جلسه</span>
                </button>
            </div>

            <div class="asg-toolbar">
                <label class="qb-field asg-filter-field">
                    <span>جستجوی کلاس یا معلم</span>
                    <input type="search" id="asgClassFilter" placeholder="مثلاً PI2 یا نام معلم" autocomplete="off">
                </label>
                <div class="asg-day-pills" role="group" aria-label="فیلتر روز کلاس" data-asg-day-filter>
                    <button type="button" class="asg-chip is-on" data-day="all">همه</button>
                    <button type="button" class="asg-chip" data-day="even">روزهای زوج</button>
                    <button type="button" class="asg-chip" data-day="odd">روزهای فرد</button>
                </div>
            </div>

            <section id="asgPanelCards" role="tabpanel" aria-labelledby="asgTabCards" <?= $active_view === 'matrix' ? 'hidden' : '' ?>>
                <div class="qb-cards" id="asgClassCards">
                    <?php foreach ($classes as $class):
                        $asg_n = (int)$class['assignment_count'];
                        $sub_n = (int)$class['submission_count'];
                        $grd_n = (int)$class['graded_count'];
                        $day_key = asg_sup_day_key($class);
                        $hayRaw = ($class['title'] ?? '') . ' ' . ($class['teacher_name'] ?? '');
                        $hay = function_exists('mb_strtolower') ? mb_strtolower($hayRaw, 'UTF-8') : strtolower($hayRaw);
                    ?>
                        <a class="qb-card" href="assignments.php?class_id=<?= (int)$class['id'] ?>" data-hay="<?= assignments_h($hay) ?>" data-day="<?= assignments_h($day_key) ?>">
                            <div>
                                <h2><bdi><?= assignments_h($class['title']) ?></bdi><?= function_exists('class_live_dot') ? class_live_dot($class) : '' ?></h2>
                                <div class="qb-card-meta asg-num">
                                    <span><?= assignments_h($class['teacher_name']) ?></span>
                                    <span><?= $asg_n ?> تکلیف</span>
                                    <span><?= $sub_n ?> تحویل</span>
                                    <span><?= $grd_n ?> بررسی‌شده</span>
                                </div>
                            </div>
                            <span class="qb-card-go"><?= $asg_n ? 'بررسی تکلیف ←' : 'هنوز تکلیفی نیست ←' ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </section>

            <section id="asgPanelMatrix" role="tabpanel" aria-labelledby="asgTabMatrix" <?= $active_view === 'matrix' ? '' : 'hidden' ?>>
                <div class="asg-mx-legend" aria-label="راهنمای وضعیت جلسات">
                    <span class="asg-mx-leg-item"><span class="asg-mx-dot is-done"></span>بررسی‌شده (کامل)</span>
                    <span class="asg-mx-leg-item"><span class="asg-mx-dot is-mixed"></span>ترکیبی (کامل/ناقص)</span>
                    <span class="asg-mx-leg-item"><span class="asg-mx-dot is-wait"></span>منتظر بررسی معلم</span>
                    <span class="asg-mx-leg-item"><span class="asg-mx-dot is-warn"></span>ناقص / عدم تحویل</span>
                    <span class="asg-mx-leg-item"><span class="asg-mx-dot is-empty"></span>بدون تکلیف</span>
                </div>

                <div class="asg-matrix-wrap">
                    <table class="asg-matrix-table" id="asgMatrixTable">
                        <thead>
                            <tr>
                                <th class="asg-mx-sticky">کلاس و معلم</th>
                                <?php for ($s = 1; $s <= 13; $s++): ?>
                                    <th class="asg-mx-th-s"><bdi dir="ltr">S.<?= $s ?></bdi></th>
                                <?php endfor; ?>
                            </tr>
                        </thead>
                        <tbody id="asgMatrixBody">
                            <?php foreach ($classes as $class):
                                $cid = (int)$class['id'];
                                $stu_n = (int)($class['student_count'] ?? 0);
                                $day_key = asg_sup_day_key($class);
                                $hayRaw = ($class['title'] ?? '') . ' ' . ($class['teacher_name'] ?? '');
                                $hay = function_exists('mb_strtolower') ? mb_strtolower($hayRaw, 'UTF-8') : strtolower($hayRaw);
                                $cSessions = $matrix[$cid] ?? [];
                            ?>
                                <tr data-hay="<?= assignments_h($hay) ?>" data-day="<?= assignments_h($day_key) ?>">
                                    <td class="asg-mx-sticky">
                                        <a class="asg-mx-class-link" href="assignments.php?class_id=<?= $cid ?>">
                                            <span class="asg-mx-class-title"><bdi><?= assignments_h($class['title']) ?></bdi></span>
                                            <span class="asg-mx-class-sub"><?= assignments_h($class['teacher_name']) ?> · <span class="asg-num"><?= $stu_n ?></span> نفر</span>
                                        </a>
                                    </td>
                                    <?php for ($s = 1; $s <= 13; $s++):
                                        $cell = $cSessions[$s] ?? null;
                                        if (!$cell || $cell['asg_count'] === 0): ?>
                                            <td class="asg-mx-td"><span class="asg-mx-empty" aria-label="بدون تکلیف">—</span></td>
                                        <?php else:
                                            $done = (int)$cell['complete_count'];
                                            $inc = (int)$cell['incomplete_count'];
                                            $miss = (int)$cell['not_submitted_count'];
                                            $grd = (int)$cell['graded_count'];
                                            $sub = (int)$cell['sub_count'];
                                            $asgN = (int)$cell['asg_count'];

                                            if ($grd > 0 && $done > 0 && ($inc + $miss) === 0) {
                                                $cls = 'is-done';
                                                $lbl = '✓ ' . $done;
                                            } elseif ($grd > 0 && $done === 0 && ($inc + $miss) > 0) {
                                                $cls = 'is-warn';
                                                $lbl = '! ' . ($inc + $miss);
                                            } elseif ($grd > 0) {
                                                $cls = 'is-mixed';
                                                $lbl = $done . '/' . $grd;
                                            } else {
                                                $cls = 'is-wait';
                                                $lbl = $stu_n > 0 ? ($sub . '/' . $stu_n) : (string)$sub;
                                            }

                                            $tip = "جلسه {$s} · {$asgN} تکلیف · تحویل: {$sub}" . ($stu_n > 0 ? " از {$stu_n}" : '')
                                                . " · کامل: {$done} · ناقص: {$inc} · عدم تحویل: {$miss}";
                                        ?>
                                            <td class="asg-mx-td">
                                                <a class="asg-mx-pill <?= $cls ?>"
                                                   href="assignments.php?class_id=<?= $cid ?>&session=<?= $s ?>"
                                                   title="<?= assignments_h($tip) ?>"
                                                   aria-label="<?= assignments_h($class['title'] . ' - ' . $tip) ?>">
                                                    <bdi dir="ltr"><?= assignments_h($lbl) ?></bdi>
                                                </a>
                                            </td>
                                        <?php endif;
                                    endfor; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <div class="qb-empty" id="asgClassEmpty" hidden>
                <h5>کلاسی با این فیلتر پیدا نشد</h5>
                <p>عبارت جستجو یا فیلتر روز کلاس را تغییر دهید.</p>
            </div>
        <?php endif; ?>
    <?php else: ?>
        <div class="qb-class-bar">
            <div>
                <strong><bdi><?= assignments_h($selected['title']) ?></bdi></strong>
                <span class="qb-pill qb-pill-ready"><?= assignments_h($selected['teacher_name']) ?></span>
                <span class="qb-pill qb-pill-pending asg-num"><?= (int)$student_count ?> دانش‌آموز</span>
            </div>
            <span class="asg-num"><?= (int)$selected['assignment_count'] ?> تکلیف · <?= (int)$selected['submission_count'] ?> تحویل · <?= (int)$selected['graded_count'] ?> بررسی‌شده</span>
        </div>
        <div class="asg-sessions" id="asgSessions"></div>
        <section class="qb-exams asg-list" id="asgListWrap">
            <h2>تکلیف‌های این کلاس</h2>
            <div id="asgList"></div>
        </section>
        <article class="qb-exam-view asg-detail" id="asgDetail" hidden></article>
    <?php endif; ?>
</div>
<script src="../../assets/js/assignments-ui.js?v=asg5"></script>
<script src="../../assets/js/supervisor-assignments.js?v=asg7"></script>
<?php require_once 'layout-end.php'; ?>
