<?php
$title = 'کارنامه';
$current_page = 'report-card.php';
require_once 'layout.php';
require_once '../../includes/db.php';
require_once '../../includes/terms.php';
require_once '../../includes/term-plan.php';
require_once '../../includes/jdate.php';
require_role('supervisor');

// Find current teaching term
$current_term_stmt = $pdo->query("SELECT id, title FROM terms t WHERE " . term_sql_teaching('t') . " ORDER BY id DESC LIMIT 1");
$current_term = $current_term_stmt->fetch(PDO::FETCH_ASSOC);
$current_term_id = $current_term ? (int)$current_term['id'] : 0;

// All terms that have classes, ordered by id DESC
$terms_stmt = $pdo->query("
    SELECT t.id, t.title, t.is_archived, COUNT(c.id) AS class_count
    FROM terms t
    JOIN classes c ON c.term_id = t.id AND c.is_deleted = 0
    WHERE t.is_deleted = 0
    GROUP BY t.id, t.title, t.is_archived
    ORDER BY t.id DESC
");
$available_terms = $terms_stmt->fetchAll(PDO::FETCH_ASSOC);

if (!$current_term_id && !empty($available_terms)) {
    $current_term_id = (int)$available_terms[0]['id'];
}

$previous_term_id = 0;
foreach ($available_terms as $t) {
    if ((int)$t['id'] < $current_term_id) {
        $previous_term_id = (int)$t['id'];
        break;
    }
}

$selected_term_id = isset($_GET['term_id']) ? (int)$_GET['term_id'] : $current_term_id;
$valid_term_ids = array_map('intval', array_column($available_terms, 'id'));
if (!in_array($selected_term_id, $valid_term_ids, true) && !empty($valid_term_ids)) {
    $selected_term_id = $current_term_id;
}

// Optional initial day filter from legacy ?tab=odd|even links
$initial_day = isset($_GET['tab']) && in_array($_GET['tab'], ['odd', 'even', 'offcal'], true)
    ? $_GET['tab']
    : 'all';

$stmt = $pdo->prepare("
    SELECT
        c.id,
        c.title,
        c.teacher_id,
        c.schedule,
        c.schedule_type,
        c.class_type,
        c.is_off_calendar,
        c.week_days,
        c.sessions_per_week,
        c.custom_start_date,
        c.created_at,
        u.full_name AS teacher_name,
        t.title AS term_title,
        (SELECT COUNT(*) FROM class_students cs
         JOIN users su ON su.id = cs.user_id AND su.role = 'student' AND IFNULL(su.is_deleted, 0) = 0
         WHERE cs.class_id = c.id) AS student_count,
        (SELECT COUNT(*) FROM supervisor_scores ss
         JOIN class_students cs2 ON cs2.user_id = ss.user_id AND cs2.class_id = ss.class_id
         JOIN users su2 ON su2.id = cs2.user_id AND su2.role = 'student' AND IFNULL(su2.is_deleted, 0) = 0
         WHERE ss.class_id = c.id AND ss.is_submitted = 1) AS confirmed_count
    FROM classes c
    JOIN users u ON c.teacher_id = u.id
    LEFT JOIN terms t ON c.term_id = t.id
    WHERE c.term_id = :term_id
      AND c.is_deleted = 0
    ORDER BY c.title ASC
");
$stmt->execute([':term_id' => $selected_term_id]);
$classes = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Load student names/codes for search matching
$students_blob_by_class = [];
$teachers_list = [];
$class_ids = array_map(function ($c) { return (int)$c['id']; }, $classes);
foreach ($classes as $c) {
    $tn = trim((string)($c['teacher_name'] ?? ''));
    if ($tn !== '') {
        $teachers_list[$tn] = $tn;
    }
}
ksort($teachers_list);

if ($class_ids) {
    $ph = implode(',', array_fill(0, count($class_ids), '?'));
    $st_stu = $pdo->prepare("
        SELECT cs.class_id, u.full_name, u.username
        FROM class_students cs
        JOIN users u ON u.id = cs.user_id AND u.role = 'student' AND IFNULL(u.is_deleted, 0) = 0
        WHERE cs.class_id IN ($ph)
    ");
    $st_stu->execute($class_ids);
    foreach ($st_stu->fetchAll(PDO::FETCH_ASSOC) as $sr) {
        $cid = (int)$sr['class_id'];
        $students_blob_by_class[$cid][] = ($sr['full_name'] ?? '') . ' ' . ($sr['username'] ?? '');
    }
}
?>

<link href="../../assets/css/supervisor/supervisor-report-card.css?v=rc2" rel="stylesheet">

<div class="rc-sup-shell">
    <div class="rc-sup-head">
        <div>
            <h1><span>Report Card</span> کارنامه کلاس‌ها</h1>
            <p>جستجو بر اساس نام کلاس، مدرس یا زبان‌آموز؛ با کلیک روی هر کلاس می‌توانید نمرات را ثبت، تأیید یا کارنامه تصویری صادر کنید.</p>
        </div>
        <div class="rc-count-pill" id="rcVisibleCount"><?= count($classes) ?> کلاس</div>
    </div>

    <div class="report-card-top-bar mb-4">
        <div class="rc-controls-row">
            <div class="rc-control-field">
                <label for="termSelect" class="term-label">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <rect x="3" y="4" width="18" height="18" rx="2"></rect>
                        <line x1="16" y1="2" x2="16" y2="6"></line>
                        <line x1="8" y1="2" x2="8" y2="6"></line>
                        <line x1="3" y1="10" x2="21" y2="10"></line>
                    </svg>
                    ترم:
                </label>
                <select id="termSelect" class="form-select custom-term-select" onchange="switchTerm(this.value)">
                    <?php foreach ($available_terms as $t):
                        $t_title = htmlspecialchars($t['title'], ENT_QUOTES, 'UTF-8');
                        $extra = '';
                        if ((int)$t['id'] === $current_term_id) {
                            $extra = ' (ترم جاری)';
                        } elseif ((int)$t['id'] === $previous_term_id) {
                            $extra = ' (ترم قبل)';
                        }
                    ?>
                        <option value="<?= (int)$t['id'] ?>" <?= $selected_term_id === (int)$t['id'] ? 'selected' : '' ?>>
                            <?= $t_title . $extra ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="rc-control-field rc-search-wrap">
                <label for="rcSearchInput" class="term-label">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="11" cy="11" r="8"></circle>
                        <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                    </svg>
                    جستجو:
                </label>
                <input type="search" id="rcSearchInput" class="rc-search-input" placeholder="نام کلاس، مدرس یا نام/کد زبان‌آموز..." autocomplete="off">
            </div>

            <div class="rc-control-field">
                <label for="rcTeacherFilter" class="term-label">مدرس:</label>
                <select id="rcTeacherFilter" class="form-select custom-term-select">
                    <option value="all">همه اساتید</option>
                    <?php foreach ($teachers_list as $tname): ?>
                        <option value="<?= htmlspecialchars($tname, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($tname, ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="rc-day-pills" role="group" aria-label="فیلتر روز برگزاری" id="rcDayPills">
            <button type="button" class="rc-day-pill<?= $initial_day === 'all' ? ' is-on' : '' ?>" data-day="all">همه</button>
            <button type="button" class="rc-day-pill<?= $initial_day === 'odd' ? ' is-on' : '' ?>" data-day="odd">روزهای فرد (Sun/Tue/Thu)</button>
            <button type="button" class="rc-day-pill<?= $initial_day === 'even' ? ' is-on' : '' ?>" data-day="even">روزهای زوج (Sat/Mon/Wed)</button>
            <button type="button" class="rc-day-pill<?= $initial_day === 'offcal' ? ' is-on' : '' ?>" data-day="offcal">آف‌کلندر</button>
        </div>
    </div>

    <?php if (empty($classes)): ?>
        <div class="card">
            <div class="card-body text-center py-5">
                <h4>کلاسی در این ترم یافت نشد</h4>
                <p class="text-muted mb-0">ترم دیگری را از منوی بالا انتخاب کنید.</p>
            </div>
        </div>
    <?php else: ?>
        <div class="rc-cards-grid" id="rcCardsGrid">
            <?php foreach ($classes as $class):
                $cid = (int)$class['id'];
                $is_offcal = !empty($class['is_off_calendar']);
                $stype = strtolower(trim((string)($class['schedule_type'] ?? '')));
                $day_key = ($stype === 'even' || $stype === 'odd') ? $stype : 'other';
                if ($is_offcal && function_exists('term_plan_offcal_day_names')) {
                    $day_label = term_plan_offcal_day_names($class) ?: 'آف‌کلندر';
                } elseif ($day_key === 'even') {
                    $day_label = 'روزهای زوج';
                } elseif ($day_key === 'odd') {
                    $day_label = 'روزهای فرد';
                } else {
                    $day_label = 'نامشخص';
                }
                $stu_n = (int)$class['student_count'];
                $conf_n = (int)$class['confirmed_count'];
                $all_done = ($stu_n > 0 && $conf_n >= $stu_n);
                $stu_blob = implode(' ', $students_blob_by_class[$cid] ?? []);
                $hay_raw = ($class['title'] ?? '') . ' ' . ($class['teacher_name'] ?? '') . ' ' . $stu_blob;
                $hay = function_exists('mb_strtolower') ? mb_strtolower($hay_raw, 'UTF-8') : strtolower($hay_raw);
            ?>
            <article class="report-card-class"
                     data-hay="<?= htmlspecialchars($hay, ENT_QUOTES, 'UTF-8') ?>"
                     data-teacher="<?= htmlspecialchars($class['teacher_name'], ENT_QUOTES, 'UTF-8') ?>"
                     data-day="<?= htmlspecialchars($day_key, ENT_QUOTES, 'UTF-8') ?>"
                     data-offcal="<?= $is_offcal ? '1' : '0' ?>">
                <div class="class-header">
                    <div class="rc-card-title-row">
                        <h5 class="mb-0"><bdi><?= htmlspecialchars($class['title'], ENT_QUOTES, 'UTF-8') ?></bdi><?= function_exists('class_live_dot') ? class_live_dot($class) : '' ?></h5>
                        <div class="rc-card-badges">
                            <?php if ($is_offcal): ?>
                                <span class="rc-pill rc-pill-offcal">آف‌کلندر</span>
                            <?php endif; ?>
                            <span class="rc-pill rc-pill-day"><?= htmlspecialchars($day_label, ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                    </div>
                    <div class="rc-card-meta">
                        <span class="rc-teacher-line">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                                <circle cx="12" cy="7" r="4"></circle>
                            </svg>
                            مدرس: <strong><?= htmlspecialchars($class['teacher_name'], ENT_QUOTES, 'UTF-8') ?></strong>
                            <?php if (!empty($class['teacher_id'])): ?>
                                <a href="messages.php?user_id=<?= (int)$class['teacher_id'] ?>" title="پیام به استاد" style="display:inline-flex;align-items:center;justify-content:center;width:24px;height:24px;border-radius:7px;background:rgba(81,181,178,0.15);border:1px solid rgba(81,181,178,0.35);color:#99f6e4;text-decoration:none;margin-inline-start:6px;" aria-label="پیام به استاد">
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                                </a>
                            <?php endif; ?>
                        </span>
                        <span class="rc-status-pill <?= $all_done ? 'is-done' : '' ?>">
                            <?= $conf_n ?> از <?= $stu_n ?> تأیید شده
                        </span>
                    </div>
                </div>
                <div class="class-body">
                    <a href="view-class-report.php?class_id=<?= $cid ?>&term_id=<?= $selected_term_id ?>" class="btn btn-primary w-100 rc-open-btn">
                        <span>مشاهده و ثبت کارنامه</span>
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <line x1="19" y1="12" x2="5" y2="12"></line>
                            <polyline points="12 19 5 12 12 5"></polyline>
                        </svg>
                    </a>
                </div>
            </article>
            <?php endforeach; ?>
        </div>

        <div class="card" id="rcEmptyFilter" hidden>
            <div class="card-body text-center py-5">
                <h4>کلاسی با این فیلتر پیدا نشد</h4>
                <p class="text-muted mb-0">عبارت جستجو یا فیلتر روز/مدرس را تغییر دهید.</p>
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
function switchTerm(termId) {
    const url = new URL(window.location.href);
    url.searchParams.set('term_id', termId);
    url.searchParams.delete('tab');
    window.location.href = url.toString();
}

(function () {
    const searchEl = document.getElementById('rcSearchInput');
    const teacherEl = document.getElementById('rcTeacherFilter');
    const dayPills = document.getElementById('rcDayPills');
    const grid = document.getElementById('rcCardsGrid');
    const countEl = document.getElementById('rcVisibleCount');
    const emptyEl = document.getElementById('rcEmptyFilter');
    if (!grid) return;

    let activeDay = <?= json_encode($initial_day) ?>;

    function applyFilters() {
        const q = searchEl ? (searchEl.value || '').trim().toLowerCase() : '';
        const teacher = teacherEl ? teacherEl.value : 'all';
        let shown = 0;

        grid.querySelectorAll('.report-card-class').forEach(function (card) {
            const hay = card.getAttribute('data-hay') || '';
            const cTeacher = card.getAttribute('data-teacher') || '';
            const cDay = card.getAttribute('data-day') || '';
            const isOff = card.getAttribute('data-offcal') === '1';

            const okQ = !q || hay.indexOf(q) !== -1;
            const okT = teacher === 'all' || cTeacher === teacher;
            let okD = true;
            if (activeDay === 'offcal') {
                okD = isOff;
            } else if (activeDay === 'odd' || activeDay === 'even') {
                okD = cDay === activeDay;
            }

            const visible = okQ && okT && okD;
            card.hidden = !visible;
            if (visible) shown += 1;
        });

        if (countEl) countEl.textContent = shown + ' کلاس';
        if (emptyEl) emptyEl.hidden = shown > 0;
    }

    if (searchEl) searchEl.addEventListener('input', applyFilters);
    if (teacherEl) teacherEl.addEventListener('change', applyFilters);
    if (dayPills) {
        dayPills.addEventListener('click', function (e) {
            const btn = e.target.closest('[data-day]');
            if (!btn) return;
            activeDay = btn.getAttribute('data-day') || 'all';
            dayPills.querySelectorAll('[data-day]').forEach(function (b) {
                b.classList.toggle('is-on', b === btn);
            });
            applyFilters();
        });
    }

    applyFilters();
})();
</script>

<?php require_once 'layout-end.php'; ?>
