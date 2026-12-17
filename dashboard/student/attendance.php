<?php
$title = 'Roll Call';
$current_page = 'attendance.php';
require_once 'layout.php';
require_once '../../includes/db.php';
require_once '../../includes/terms.php';
require_once '../../includes/jdate.php';
require_once '../../includes/rollcall.php';
require_role('student');

$user_id = (int)$_SESSION['user_id'];
rollcall_ensure_reason_column($pdo);
rollcall_ensure_late_sms_log($pdo);

// 1. Single query: all student classes across current & archived terms
$stmt = $pdo->prepare("
    SELECT c.id, c.title, c.schedule, c.schedule_type,
           t.title AS term_title, t.is_archived, t.starts_on,
           u.full_name AS teacher_name
    FROM classes c
    JOIN class_students cs ON c.id = cs.class_id
    JOIN terms t ON c.term_id = t.id
    LEFT JOIN users u ON u.id = c.teacher_id
    WHERE cs.user_id = ?
      AND c.is_deleted = 0
      AND t.is_deleted = 0
    ORDER BY t.created_at DESC, c.title ASC
");
$stmt->execute([$user_id]);
$all_classes = $stmt->fetchAll(PDO::FETCH_ASSOC);

$class_ids = array_map(function ($c) { return (int)$c['id']; }, $all_classes);

// 2. Single query: all attendance records for this student
$att_by_class = [];
// 3. Single query: all late records for this student
$late_set = [];

if ($class_ids) {
    $ph = implode(',', array_fill(0, count($class_ids), '?'));
    $params = array_merge([$user_id], $class_ids);

    $st_att = $pdo->prepare("
        SELECT class_id, class_date, status, is_present, reason
        FROM attendance
        WHERE user_id = ?
          AND class_id IN ($ph)
          AND class_date IS NOT NULL
          AND class_date != '0000-00-00'
          AND class_date >= '1900-01-01'
        ORDER BY class_date ASC
    ");
    $st_att->execute($params);
    foreach ($st_att->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $cid = (int)$row['class_id'];
        if (count($att_by_class[$cid] ?? []) < 14) {
            $att_by_class[$cid][] = [
                'date' => (string)$row['class_date'],
                'status' => rollcall_normalize_status($row['status'] ?? '', $row['is_present'] ?? null),
                'reason' => trim((string)($row['reason'] ?? '')),
            ];
        }
    }

    $st_late = $pdo->prepare("
        SELECT class_id, class_date
        FROM attendance_late_sms_log
        WHERE user_id = ? AND class_id IN ($ph)
    ");
    $st_late->execute($params);
    foreach ($st_late->fetchAll(PDO::FETCH_ASSOC) as $lr) {
        $late_set[(int)$lr['class_id'] . '|' . $lr['class_date']] = true;
    }
}

$today_ymd = date('Y-m-d');
$active_classes = [];
$archived_classes = [];
foreach ($all_classes as $cl) {
    if (!empty($cl['is_archived'])) {
        $archived_classes[] = $cl;
    } else {
        $start = trim((string)($cl['starts_on'] ?? ''));
        if ($start !== '' && $start !== '0000-00-00' && $start > $today_ymd) {
            continue;
        }
        $active_classes[] = $cl;
    }
}

function student_att_render_list(array $list, array $att_by_class, array $late_set, $show_term = false) {
    foreach ($list as $class):
        $cid = (int)$class['id'];
        $sessions = $att_by_class[$cid] ?? [];
        $present_n = 0;
        $absent_n = 0;
        $late_n = 0;
        foreach ($sessions as $s) {
            if ($s['status'] === 'present') {
                $present_n++;
            } else {
                $absent_n++;
            }
            if (!empty($late_set[$cid . '|' . $s['date']])) {
                $late_n++;
            }
        }
    ?>
    <div class="card mb-4">
        <div class="card-header text-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0">
                    <bdi><?= htmlspecialchars($class['title'], ENT_QUOTES, 'UTF-8') ?></bdi><?= class_live_dot($class) ?>
                    <?php if ($show_term && !empty($class['term_title'])): ?>
                        <small class="opacity-75 ms-2">(<?= htmlspecialchars($class['term_title'], ENT_QUOTES, 'UTF-8') ?>)</small>
                    <?php endif; ?>
                </h5>
                <?php if (!empty($class['teacher_name'])): ?>
                    <small class="opacity-75">مدرس: <?= htmlspecialchars($class['teacher_name'], ENT_QUOTES, 'UTF-8') ?></small>
                <?php endif; ?>
            </div>
            <div class="d-flex flex-wrap gap-2 st-att-summary">
                <span class="st-att-pill is-present">حاضر: <?= $present_n ?></span>
                <span class="st-att-pill is-absent">غایب: <?= $absent_n ?></span>
                <?php if ($late_n > 0): ?>
                    <span class="st-att-pill is-late">تأخیر: <?= $late_n ?></span>
                <?php endif; ?>
            </div>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered" style="font-variant-numeric: tabular-nums;">
                    <thead class="table-light">
                        <tr>
                            <?php for ($i = 1; $i <= 14; $i++): ?>
                                <th><?= st_t('session', 'جلسه') ?> <?= $i ?></th>
                            <?php endfor; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <?php for ($i = 0; $i < 14; $i++):
                                $s = $sessions[$i] ?? null;
                                if ($s):
                                    $is_present = ($s['status'] === 'present');
                                    $is_late = !empty($late_set[$cid . '|' . $s['date']]);
                                    $status_class = $is_present ? 'bg-success' : 'bg-danger';
                                    $status_text = $is_present ? st_t('status_present', 'حاضر') : st_t('status_absent', 'غایب');
                                    $date_lbl = st_is_en() ? date('M d', strtotime($s['date'])) : jdate('m/d', strtotime($s['date']));
                            ?>
                                <td class="text-center <?= $status_class ?> text-white">
                                    <div><bdi dir="ltr"><?= htmlspecialchars($date_lbl, ENT_QUOTES, 'UTF-8') ?></bdi></div>
                                    <small><?= htmlspecialchars($status_text, ENT_QUOTES, 'UTF-8') ?></small>
                                    <?php if ($is_late): ?>
                                        <div><span class="st-late-badge">تأخیر</span></div>
                                    <?php endif; ?>
                                    <?php if (!$is_present && $s['reason'] !== ''): ?>
                                        <div class="st-reason-note" title="<?= htmlspecialchars($s['reason'], ENT_QUOTES, 'UTF-8') ?>">
                                            <?= htmlspecialchars($s['reason'], ENT_QUOTES, 'UTF-8') ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                            <?php else: ?>
                                <td class="text-center text-muted">—</td>
                            <?php endif; endfor; ?>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php
    endforeach;
}
?>

<link href="../../assets/css/student/student-attendance.css?v=rc2" rel="stylesheet">
<style>
    .st-att-summary { font-variant-numeric: tabular-nums; }
    .st-att-pill {
        padding: 4px 10px;
        border-radius: 999px;
        font-size: 0.78rem;
        font-weight: 700;
        border: 1px solid rgba(255, 255, 255, 0.2);
        background: rgba(11, 15, 25, 0.34);
        color: #fff;
    }
    .st-att-pill.is-present { border-color: rgba(52, 211, 153, 0.55); color: #a7f3d0; }
    .st-att-pill.is-absent { border-color: rgba(248, 113, 113, 0.55); color: #fecaca; }
    .st-att-pill.is-late { border-color: rgba(251, 191, 36, 0.55); color: #fde68a; }
    .st-late-badge {
        display: inline-block;
        margin-top: 3px;
        padding: 1px 6px;
        border-radius: 999px;
        font-size: 0.68rem;
        font-weight: 700;
        background: rgba(245, 158, 11, 0.28);
        color: #fef08a;
        border: 1px solid rgba(251, 191, 36, 0.5);
    }
    .st-reason-note {
        margin-top: 4px;
        font-size: 0.7rem;
        color: #fef08a;
        max-width: 110px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        margin-inline: auto;
    }
</style>

<ul class="nav nav-tabs mb-4">
    <li class="nav-item">
        <a class="nav-link active" href="#att-active-terms" data-bs-toggle="tab">ترم جاری</a>
    </li>
    <li class="nav-item">
        <a class="nav-link" href="#att-archived-terms" data-bs-toggle="tab">ترم‌های قبلی</a>
    </li>
</ul>

<div class="tab-content">
    <div class="tab-pane fade show active" id="att-active-terms">
        <?php if (empty($active_classes)): ?>
            <div class="card">
                <div class="card-body text-center py-5">
                    <h4><?= st_t('no_classes_found', 'کلاسی برای ترم جاری ثبت نشده است') ?></h4>
                </div>
            </div>
        <?php else: ?>
            <?php student_att_render_list($active_classes, $att_by_class, $late_set, false); ?>
        <?php endif; ?>
    </div>

    <div class="tab-pane fade" id="att-archived-terms">
        <?php if (empty($archived_classes)): ?>
            <div class="card">
                <div class="card-body text-center py-5">
                    <h4>سابقه‌ای از ترم‌های قبلی ثبت نشده است</h4>
                </div>
            </div>
        <?php else: ?>
            <?php student_att_render_list($archived_classes, $att_by_class, $late_set, true); ?>
        <?php endif; ?>
    </div>
</div>

<?php require_once 'layout-end.php'; ?>
