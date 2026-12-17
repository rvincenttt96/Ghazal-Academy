<?php
$title = 'Term Plan';
$current_page = 'term-plan.php';
require_once 'layout.php';
require_once '../../includes/db.php';
require_once '../../includes/terms.php';
require_once '../../includes/term-plan.php';
require_role('supervisor');

term_plan_ensure_schema($pdo);
$classes = term_plan_supervisor_classes($pdo);
$class_ids = array_map(function ($c) { return (int)$c['id']; }, $classes);
$stats_map = term_plan_classes_stats($pdo, $class_ids);

$teachers_list = [];
foreach ($classes as $c) {
    $tn = trim((string)($c['teacher_name'] ?? ''));
    if ($tn !== '') {
        $teachers_list[$tn] = $tn;
    }
}
asort($teachers_list, SORT_NATURAL | SORT_FLAG_CASE);

$today_type = function_exists('class_live_today_type') ? class_live_today_type() : '';
$success = trim((string)($_GET['success'] ?? ''));
$error = trim((string)($_GET['error'] ?? ''));
?>
<link href="../../assets/css/term-plan.css?v=tp4" rel="stylesheet">
<div class="tp-page" id="tpSupListPage">
    <div class="tp-head">
        <div>
            <h1><span>Term</span> Plan</h1>
            <p>برنامهٔ ۱۳ جلسهٔ کلاس‌های ترم جاری، وضعیت تکمیل تسک‌ها و ویس پلن کلی اساتید</p>
        </div>
        <div class="tp-head-actions">
            <a class="tp-btn tp-btn-teal" href="term-plan-builder.php">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14"/><path d="M5 12h14"/></svg>
                <span>ساخت قالب جدید</span>
            </a>
            <a class="tp-btn tp-btn-green" href="term-plan-export.php">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                <span>خروجی اکسل</span>
            </a>
            <a class="tp-btn tp-btn-ghost" href="term-plan-template.php">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                <span>قالب نمونه</span>
            </a>
            <form action="term-plan-import.php" method="post" enctype="multipart/form-data" style="display:inline">
                <label class="tp-btn tp-btn-red" style="margin:0">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                    <span>ورود اکسل</span>
                    <input class="tp-file" type="file" name="excel_file" accept=".xlsx" onchange="if(this.files.length) this.form.submit();">
                </label>
            </form>
        </div>
    </div>

    <?php if ($success !== ''): ?>
        <div class="tp-alert tp-alert-ok"><?= term_plan_h($success) ?></div>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
        <div class="tp-alert tp-alert-err"><?= term_plan_h($error) ?></div>
    <?php endif; ?>

    <?php if (!$classes): ?>
        <div class="tp-empty">
            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="1.6"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
            <h5>کلاس فعالی برای این ترم نیست</h5>
            <p class="mb-0">پس از ساخت کلاس‌ها در Placement، کارت‌های Term Plan اینجا نمایش داده می‌شوند.</p>
        </div>
    <?php else: ?>
        <div class="tp-toolbar">
            <div class="tp-toolbar-row">
                <div class="tp-search-box">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                    <input type="search" id="tpSearchInput" class="tp-search-input" placeholder="جستجو بر اساس نام کلاس یا استاد..." autocomplete="off">
                </div>
                <select id="tpTeacherFilter" class="tp-filter-select" aria-label="فیلتر استاد">
                    <option value="">همه اساتید</option>
                    <?php foreach ($teachers_list as $tn): ?>
                        <option value="<?= term_plan_h(mb_strtolower($tn, 'UTF-8')) ?>"><?= term_plan_h($tn) ?></option>
                    <?php endforeach; ?>
                </select>
                <span class="tp-count-pill" id="tpVisibleCount"><?= count($classes) ?> کلاس</span>
            </div>
            <div class="tp-seg-group" id="tpSegFilters" role="tablist" aria-label="فیلتر سریع">
                <button type="button" class="tp-seg-btn is-active" data-filter="all">همه کلاس‌ها</button>
                <button type="button" class="tp-seg-btn" data-filter="today">امروز</button>
                <button type="button" class="tp-seg-btn" data-filter="even">روزهای زوج</button>
                <button type="button" class="tp-seg-btn" data-filter="odd">روزهای فرد</button>
                <button type="button" class="tp-seg-btn" data-filter="offcal">آف‌کلندر</button>
                <button type="button" class="tp-seg-btn" data-filter="no-voice">بدون ویس</button>
            </div>
        </div>

        <div class="tp-cards" id="tpCardsGrid">
            <?php foreach ($classes as $class):
                $cid = (int)$class['id'];
                $progress = term_plan_progress($class);
                $badge = term_plan_day_badge($class);
                $time = term_plan_display_time($class);
                $st = $stats_map[$cid] ?? ['total_tasks' => 0, 'checked_tasks' => 0, 'done_tasks' => 0, 'missed_tasks' => 0, 'has_voice' => false];
                $t_total = (int)$st['total_tasks'];
                $t_chk = (int)$st['checked_tasks'];
                $t_pct = $t_total > 0 ? (int)round(($t_chk / $t_total) * 100) : 0;
                $has_voice = !empty($st['has_voice']);
                $sched_type = strtolower((string)($class['schedule_type'] ?? ''));
                $is_offcal = !empty($class['is_off_calendar']) ? '1' : '0';
                $is_today = ($today_type !== '' && $sched_type === $today_type) ? '1' : '0';
                $search_blob = mb_strtolower(trim(($class['title'] ?? '') . ' ' . ($class['teacher_name'] ?? '')), 'UTF-8');
                $teacher_key = mb_strtolower(trim((string)($class['teacher_name'] ?? '')), 'UTF-8');
            ?>
            <a class="tp-card"
               href="term-plan-details.php?class_id=<?= $cid ?>"
               data-search="<?= term_plan_h($search_blob) ?>"
               data-teacher="<?= term_plan_h($teacher_key) ?>"
               data-sched="<?= term_plan_h($sched_type) ?>"
               data-offcal="<?= $is_offcal ?>"
               data-today="<?= $is_today ?>"
               data-voice="<?= $has_voice ? '1' : '0' ?>">
                <div class="tp-card-header">
                    <div>
                        <h2><bdi dir="ltr"><?= term_plan_h($class['title']) ?></bdi><?= class_live_dot($class) ?></h2>
                        <div class="tp-teacher">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                            <span><?= term_plan_h($class['teacher_name'] ?? '—') ?></span>
                        </div>
                    </div>
                    <div class="tp-meta">
                        <div class="tp-badges">
                            <?= term_plan_type_badge_html($class) ?>
                            <span class="day-badge <?= $badge[0] ?>"><?= term_plan_h($badge[1]) ?></span>
                            <span class="tp-voice-chip <?= $has_voice ? 'has-voice' : 'no-voice' ?>">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"/><path d="M19 10v2a7 7 0 0 1-14 0v-2"/></svg>
                                <span><?= $has_voice ? 'ویس ثبت شده' : 'بدون ویس' ?></span>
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
                        <span>تکمیل تسک‌های معلم</span>
                        <span><?= $t_total > 0 ? ($t_chk . ' از ' . $t_total . ' (' . $t_pct . '%)') : 'بدون تسک' ?></span>
                    </div>
                    <div class="tp-task-bar">
                        <div class="tp-task-bar-fill" style="width: <?= $t_pct ?>%;"></div>
                    </div>
                </div>
            </a>
            <?php endforeach; ?>
        </div>

        <div class="tp-empty" id="tpNoMatch" style="display:none;">
            <h5>کلاسی با این فیلتر پیدا نشد</h5>
            <p class="mb-0">عبارت جستجو یا فیلتر انتخاب‌شده را تغییر دهید.</p>
        </div>
    <?php endif; ?>
</div>
<script>
(function () {
    const searchEl = document.getElementById('tpSearchInput');
    const teacherEl = document.getElementById('tpTeacherFilter');
    const segWrap = document.getElementById('tpSegFilters');
    const grid = document.getElementById('tpCardsGrid');
    const countEl = document.getElementById('tpVisibleCount');
    const emptyEl = document.getElementById('tpNoMatch');
    if (!grid) return;

    let activeSeg = 'all';
    const cards = Array.from(grid.querySelectorAll('.tp-card'));

    function applyFilters() {
        const q = (searchEl ? searchEl.value : '').trim().toLowerCase();
        const t = teacherEl ? teacherEl.value : '';
        let shown = 0;

        cards.forEach(card => {
            let ok = true;
            if (q && (card.dataset.search || '').indexOf(q) === -1) ok = false;
            if (ok && t && (card.dataset.teacher || '') !== t) ok = false;
            if (ok && activeSeg === 'today' && card.dataset.today !== '1') ok = false;
            if (ok && activeSeg === 'even' && card.dataset.sched !== 'even') ok = false;
            if (ok && activeSeg === 'odd' && card.dataset.sched !== 'odd') ok = false;
            if (ok && activeSeg === 'offcal' && card.dataset.offcal !== '1') ok = false;
            if (ok && activeSeg === 'no-voice' && card.dataset.voice !== '0') ok = false;

            card.style.display = ok ? '' : 'none';
            if (ok) shown++;
        });

        if (countEl) countEl.textContent = shown + ' کلاس';
        if (emptyEl) emptyEl.style.display = shown === 0 ? '' : 'none';
    }

    if (searchEl) searchEl.addEventListener('input', applyFilters);
    if (teacherEl) teacherEl.addEventListener('change', applyFilters);
    if (segWrap) {
        segWrap.querySelectorAll('.tp-seg-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                segWrap.querySelectorAll('.tp-seg-btn').forEach(b => b.classList.remove('is-active'));
                btn.classList.add('is-active');
                activeSeg = btn.getAttribute('data-filter') || 'all';
                applyFilters();
            });
        });
    }
})();
</script>
<?php require_once 'layout-end.php'; ?>
