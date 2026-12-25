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
$att_by_class = [];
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

    $st_late = $pdo->prepare("SELECT class_id, class_date FROM attendance_late_sms_log WHERE user_id = ? AND class_id IN ($ph)");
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
        if ($start !== '' && $start !== '0000-00-00' && $start > $today_ymd) continue;
        $active_classes[] = $cl;
    }
}

function student_att_render_cards(array $list, array $att_by_class, array $late_set, $show_term = false) {
    foreach ($list as $class):
        $cid = (int)$class['id'];
        $sessions = $att_by_class[$cid] ?? [];
        $present_n = 0;
        $absent_n = 0;
        $late_n = 0;
        foreach ($sessions as $s) {
            if ($s['status'] === 'present') $present_n++;
            else $absent_n++;
            if (!empty($late_set[$cid . '|' . $s['date']])) $late_n++;
        }
        $total_rec = $present_n + $absent_n;
        $pct = $total_rec > 0 ? (int)round(($present_n / $total_rec) * 100) : null;
    ?>
    <article class="src-class-card">
        <div class="src-class-head">
            <div>
                <div class="src-class-title">
                    <bdi><?= htmlspecialchars($class['title'], ENT_QUOTES, 'UTF-8') ?></bdi><?= class_live_dot($class) ?>
                    <?php if ($show_term && !empty($class['term_title'])): ?>
                        <span class="src-term-chip"><bdi dir="ltr"><?= htmlspecialchars($class['term_title'], ENT_QUOTES, 'UTF-8') ?></bdi></span>
                    <?php endif; ?>
                </div>
                <?php if (!empty($class['teacher_name'])): ?>
                    <div class="src-teacher">مدرس: <?= htmlspecialchars($class['teacher_name'], ENT_QUOTES, 'UTF-8') ?></div>
                <?php endif; ?>
            </div>
            <div class="src-kpis">
                <span class="src-kpi is-present">حاضر: <?= $present_n ?></span>
                <span class="src-kpi is-absent">غایب: <?= $absent_n ?></span>
                <?php if ($late_n > 0): ?>
                    <span class="src-kpi is-late">تأخیر: <?= $late_n ?></span>
                <?php endif; ?>
                <?php if ($pct !== null): ?>
                    <span class="src-kpi">حضور: <bdi dir="ltr"><?= $pct ?>%</bdi></span>
                <?php endif; ?>
            </div>
        </div>

        <div class="src-grid">
            <?php for ($i = 0; $i < 14; $i++):
                $s = $sessions[$i] ?? null;
                if ($s):
                    $is_present = ($s['status'] === 'present');
                    $is_late = !empty($late_set[$cid . '|' . $s['date']]);
                    $date_lbl = st_is_en() ? date('M d', strtotime($s['date'])) : jdate('m/d', strtotime($s['date']));
            ?>
                <div class="src-tile <?= $is_present ? 'is-present' : 'is-absent' ?><?= (!$is_present && $s['reason'] !== '') ? ' has-reason' : '' ?>" <?= (!$is_present && $s['reason'] !== '') ? 'tabindex="0" role="button" data-reason="' . htmlspecialchars($s['reason'], ENT_QUOTES, 'UTF-8') . '"' : '' ?> title="<?= $s['reason'] !== '' ? htmlspecialchars($s['reason'], ENT_QUOTES, 'UTF-8') : '' ?>">
                    <?php if ($is_late): ?>
                        <span class="src-tile-late">تأخیر</span>
                    <?php endif; ?>
                    <span class="src-tile-no"><bdi dir="ltr">S.<?= $i + 1 ?></bdi></span>
                    <span class="src-tile-date"><bdi dir="ltr"><?= htmlspecialchars($date_lbl, ENT_QUOTES, 'UTF-8') ?></bdi></span>
                    <span class="src-tile-status"><?= $is_present ? st_t('status_present', 'حاضر') : st_t('status_absent', 'غایب') ?></span>
                    <?php if (!$is_present && $s['reason'] !== ''): ?>
                        <span class="src-tile-reason"><?= htmlspecialchars($s['reason'], ENT_QUOTES, 'UTF-8') ?></span>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="src-tile is-empty">
                    <span class="src-tile-no"><bdi dir="ltr">S.<?= $i + 1 ?></bdi></span>
                    <span class="src-tile-date">—</span>
                </div>
            <?php endif; endfor; ?>
        </div>
    </article>
    <?php
    endforeach;
}
?>

<link href="../../assets/css/student/student-attendance.css?v=rc3" rel="stylesheet">

<div class="src-shell">
    <section class="src-head-bar">
        <div class="src-title-wrap">
            <span class="src-eyebrow"><?= st_is_en() ? 'Session History' : 'سوابق جلسات' ?></span>
            <h1><?= st_t('nav_attendance', 'حضور و غیاب من') ?></h1>
        </div>
        <div class="src-tabs" role="tablist" id="srcTabs">
            <button type="button" role="tab" id="srcTabActive" aria-controls="srcPanelActive" class="src-tab-btn is-on" data-tab="active" aria-selected="true">ترم جاری</button>
            <button type="button" role="tab" id="srcTabArchived" aria-controls="srcPanelArchived" class="src-tab-btn" data-tab="archived" aria-selected="false">ترم‌های قبلی</button>
        </div>
    </section>

    <div id="srcPanelActive" class="src-panel" role="tabpanel" aria-labelledby="srcTabActive">
        <?php if (empty($active_classes)): ?>
            <div class="src-empty">
                <h4><?= st_t('no_classes_found', 'کلاسی برای ترم جاری ثبت نشده است') ?></h4>
                <p>پس از ثبت‌نام در کلاس‌های ترم جاری، وضعیت جلسات اینجا نمایش داده می‌شود.</p>
            </div>
        <?php else: ?>
            <?php student_att_render_cards($active_classes, $att_by_class, $late_set, false); ?>
        <?php endif; ?>
    </div>

    <div id="srcPanelArchived" class="src-panel" role="tabpanel" aria-labelledby="srcTabArchived" hidden>
        <?php if (empty($archived_classes)): ?>
            <div class="src-empty">
                <h4>سابقه‌ای از ترم‌های قبلی ثبت نشده است</h4>
                <p>حضور و غیاب ترم‌های گذشته‌تان پس از پایان ترم اینجا نگهداری می‌شود.</p>
            </div>
        <?php else: ?>
            <?php student_att_render_cards($archived_classes, $att_by_class, $late_set, true); ?>
        <?php endif; ?>
    </div>
</div>

<script>
(function () {
    const tabs = document.getElementById('srcTabs');
    const pActive = document.getElementById('srcPanelActive');
    const pArchived = document.getElementById('srcPanelArchived');
    if (tabs && pActive && pArchived) {
        tabs.addEventListener('click', function (e) {
            const btn = e.target.closest('[data-tab]');
            if (!btn) return;
            const target = btn.getAttribute('data-tab');
            tabs.querySelectorAll('[data-tab]').forEach(function (b) {
                const on = b === btn;
                b.classList.toggle('is-on', on);
                b.setAttribute('aria-selected', on ? 'true' : 'false');
            });
            pActive.hidden = (target !== 'active');
            pArchived.hidden = (target !== 'archived');
        });
    }
    document.addEventListener('click', function (e) {
        const tile = e.target.closest('.src-tile[data-reason]');
        if (!tile) return;
        const reason = tile.getAttribute('data-reason') || '';
        if (reason && window.ghazalToast) {
            window.ghazalToast('توضیح غیبت: ' + reason, 'info');
        }
    });
})();
</script>

<?php require_once 'layout-end.php'; ?>
