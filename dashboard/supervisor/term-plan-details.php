<?php
require_once '../../includes/auth.php';
require_once '../../includes/db.php';
require_once '../../includes/terms.php';
require_once '../../includes/term-plan.php';
require_role('supervisor');

$class_id = (int)($_GET['class_id'] ?? 0);
$class = $class_id ? term_plan_find_class($pdo, $class_id) : null;
if (!$class) {
    header('Location: term-plan.php?error=' . urlencode('کلاس مورد نظر یافت نشد.'));
    exit;
}

$title = 'Term Plan';
$current_page = 'term-plan-details.php';
require_once 'layout.php';

list($progress, $sessions) = term_plan_sessions_payload($pdo, $class);
$badge = term_plan_day_badge($class);
$time = term_plan_display_time($class);
$detected_tpl = function_exists('term_plan_resolve_template_for_title')
    ? term_plan_resolve_template_for_title($pdo, (string)($class['title'] ?? ''))
    : null;
$detected_tpl_key = $detected_tpl ? (string)($detected_tpl['display_label'] ?: $detected_tpl['level_key']) : '';

// Load General Term Plan voice if any
require_once '../../includes/qc.php';
qc_ensure_schema($pdo);
$st_v = $pdo->prepare("SELECT * FROM term_plan_voice WHERE class_id = ? AND IFNULL(is_deleted, 0) = 0 ORDER BY id DESC LIMIT 1");
$st_v->execute([(int)$class['id']]);
$tp_voice = $st_v->fetch(PDO::FETCH_ASSOC);

$cur_session_no = max(1, min((int)$progress['total'], (int)$progress['elapsed']));
?>
<link href="../../assets/css/term-plan.css?v=tp4" rel="stylesheet">

<div class="tp-page"
     data-tp-root
     data-role="supervisor"
     data-class-id="<?= (int)$class['id'] ?>"
     data-ajax="ajax-term-plan.php"
     data-methods="<?= term_plan_h(json_encode(term_plan_methods(), JSON_UNESCAPED_UNICODE)) ?>">

    <div class="tp-head">
        <div class="tp-crumb">
            <a class="tp-btn tp-btn-ghost" href="term-plan.php">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
                <span>بازگشت</span>
            </a>
            <div>
                <h1><span>Term</span> Plan · <bdi dir="ltr"><?= term_plan_h($class['title']) ?></bdi></h1>
                <p>استاد: <?= term_plan_h($class['teacher_name'] ?? '—') ?> · جلسه <?= (int)$progress['elapsed'] ?> از <?= (int)$progress['total'] ?></p>
            </div>
        </div>
        <div class="tp-meta">
            <div class="tp-badges">
                <?php if ($detected_tpl_key !== ''): ?>
                    <button type="button"
                            class="tp-btn tp-btn-teal"
                            id="tpResyncBtn"
                            data-level-key="<?= term_plan_h($detected_tpl_key) ?>"
                            style="padding:6px 11px;font-size:.78rem;">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>
                        <span>اعمال قالب پیش‌فرض <bdi dir="ltr"><?= term_plan_h($detected_tpl_key) ?></bdi></span>
                    </button>
                <?php endif; ?>
                <?= term_plan_type_badge_html($class) ?>
                <span class="day-badge <?= $badge[0] ?>"><?= term_plan_h($badge[1]) ?></span>
                <span class="time-badge"><bdi dir="ltr"><?= term_plan_h($time) ?></bdi></span>
                <?php if (!empty($class['teacher_id'])): ?>
                    <a href="messages.php?user_id=<?= (int)$class['teacher_id'] ?>" style="display:inline-flex;align-items:center;gap:5px;padding:5px 10px;border-radius:9px;background:rgba(81,181,178,0.16);border:1px solid rgba(81,181,178,0.38);color:#99f6e4;font-size:.76rem;font-weight:800;text-decoration:none;">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                        <span>پیام به استاد</span>
                    </a>
                <?php endif; ?>
                <a href="messages.php?class_id=<?= (int)$class['id'] ?>" style="display:inline-flex;align-items:center;gap:5px;padding:5px 10px;border-radius:9px;background:rgba(255,255,255,0.06);border:1px solid rgba(255,255,255,0.16);color:#e2e8f0;font-size:.76rem;font-weight:800;text-decoration:none;">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
                    <span>گروه کلاس</span>
                </a>
            </div>
        </div>
    </div>

    <!-- General Term Plan Voice Section (Read-Only for Supervisor) -->
    <div class="tp-voice-card">
        <div class="tp-voice-head">
            <h2>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"/><path d="M19 10v2a7 7 0 0 1-14 0v-2"/><line x1="12" y1="19" x2="12" y2="23"/><line x1="8" y1="23" x2="16" y2="23"/></svg>
                <span>ویس پلن کلی ترم (General Term Plan Voice)</span>
            </h2>
            <div class="tp-badges">
                <span class="tp-voice-pill">آیتم QC (قبل از جلسه ۳ · ۱۰ نمره)</span>
                <span class="tp-voice-chip <?= $tp_voice ? 'has-voice' : 'no-voice' ?>">
                    <span><?= $tp_voice ? 'ثبت شده' : 'ثبت نشده' ?></span>
                </span>
            </div>
        </div>
        <div class="tp-voice-body">
            <?php if ($tp_voice): ?>
                <div class="tp-voice-controls">
                    <audio class="tp-audio-player" controls src="<?= htmlspecialchars($tp_voice['audio_path'], ENT_QUOTES, 'UTF-8') ?>"></audio>
                    <?php if (!empty($tp_voice['recorded_at'])): ?>
                        <span class="tp-count-pill" style="margin:0;">تاریخ ثبت: <bdi dir="ltr"><?= htmlspecialchars($tp_voice['recorded_at'], ENT_QUOTES, 'UTF-8') ?></bdi></span>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <p class="tp-voice-desc">معلم هنوز ویس پلن کلی ترم را برای این کلاس ضبط یا آپلود نکرده است.</p>
            <?php endif; ?>
        </div>
    </div>

    <!-- Sticky 13-Session Quick-Jump & Filter Bar -->
    <div class="tp-jump-bar" id="tpJumpBar">
        <div class="tp-jump-strip" role="navigation" aria-label="پرش سریع به جلسه">
            <?php foreach ($sessions as $s):
                $sno = (int)$s['session_no'];
                $s_tasks = $s['tasks'] ?? [];
                $s_total = count($s_tasks);
                $s_checked = 0;
                foreach ($s_tasks as $tk) {
                    if (in_array($tk['status'] ?? 'pending', ['done', 'missed'], true)) $s_checked++;
                }
                $pill_cls = 'tp-jump-pill';
                if ($sno === $cur_session_no) $pill_cls .= ' is-current';
                elseif ($s_total > 0 && $s_checked === $s_total) $pill_cls .= ' is-done';
                elseif (!empty($s['elapsed']) && $s_total > 0 && $s_checked < $s_total) $pill_cls .= ' is-warn';
            ?>
                <button type="button" class="<?= $pill_cls ?>" data-jump-session="<?= $sno ?>">S.<?= sprintf('%02d', $sno) ?></button>
            <?php endforeach; ?>
        </div>
        <div class="tp-jump-filters">
            <div class="tp-seg-group" id="tpDetailFilters">
                <button type="button" class="tp-seg-btn is-active" data-dfilter="all">همه جلسات</button>
                <button type="button" class="tp-seg-btn" data-dfilter="incomplete">جلسات ناقص</button>
                <button type="button" class="tp-seg-btn" data-dfilter="remark">دارای ریمارک</button>
            </div>
        </div>
    </div>

    <div class="tp-sessions" id="tpSessionsGrid">
        <?php foreach ($sessions as $session):
            $n = (int)$session['session_no'];
            $elapsed_cls = !empty($session['elapsed']) ? ' is-elapsed' : '';
            $s_tasks = $session['tasks'] ?? [];
            $has_inc = false;
            foreach ($s_tasks as $tk) {
                if (!in_array($tk['status'] ?? 'pending', ['done', 'missed'], true)) {
                    $has_inc = true;
                    break;
                }
            }
            $has_rem = trim((string)$session['supervisor_remark']) !== '';
        ?>
        <article class="tp-session<?= $elapsed_cls ?>"
                 id="tp-sess-<?= $n ?>"
                 data-session="<?= $n ?>"
                 data-incomplete="<?= $has_inc ? '1' : '0' ?>"
                 data-has-remark="<?= $has_rem ? '1' : '0' ?>">
            <div class="tp-session-top">
                <h3 class="tp-session-no">Session <em><?= sprintf('%02d', $n) ?></em></h3>
                <?php if ($session['date_label'] !== ''): ?>
                    <div class="tp-session-date"><?= term_plan_h($session['date_label']) ?></div>
                <?php endif; ?>
            </div>

            <div class="tp-sup-box<?= $has_rem ? ' has-remark' : '' ?>">
                <div class="tp-sup-head">
                    <label>Supervisor Remark</label>
                    <span class="tp-sup-save-status"></span>
                </div>
                <textarea class="tp-sup-remark" rows="2" placeholder="ریمارک این جلسه برای معلم..."><?= term_plan_h($session['supervisor_remark']) ?></textarea>
                <button type="button" class="tp-btn tp-btn-red tp-sup-save">ذخیره ریمارک</button>
            </div>

            <div class="tp-tasks">
                <?php if (!$s_tasks): ?>
                    <p class="tp-no-tasks tp-sup-empty">هنوز تسکی برای این جلسه ثبت نشده.</p>
                <?php else: ?>
                    <?php foreach ($s_tasks as $task): ?>
                        <?= term_plan_render_task_row($task, 'supervisor') ?>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <div class="tp-add">
                <input class="tp-input tp-add-input" placeholder="تسک جدید برای این جلسه...">
                <button type="button" class="tp-btn tp-btn-red tp-add-btn">افزودن تسک</button>
            </div>
        </article>
        <?php endforeach; ?>
    </div>
</div>

<!-- Custom Modal for Resync Confirmation -->
<div class="tp-modal-backdrop" id="tpResyncModal" aria-hidden="true">
    <div class="tp-modal-box" role="dialog" aria-modal="true" aria-labelledby="tpResyncModalTitle">
        <h3 id="tpResyncModalTitle">اعمال قالب پیش‌فرض لول</h3>
        <p id="tpResyncModalDesc">تسک‌های سوپروایزر این کلاس با قالب پیش‌فرض لول <strong id="tpResyncLevelLabel"></strong> جایگزین می‌شوند. تسک‌هایی که معلم اضافه کرده باقی می‌مانند. ادامه می‌دهید؟</p>
        <div class="tp-modal-actions">
            <button type="button" class="tp-btn tp-btn-ghost" id="tpResyncCancel">انصراف</button>
            <button type="button" class="tp-btn tp-btn-red" id="tpResyncConfirm">بله، اعمال کن</button>
        </div>
    </div>
</div>

<style>
.tp-modal-backdrop {
    position: fixed;
    inset: 0;
    z-index: 9900;
    background: rgba(6, 10, 20, 0.72);
    backdrop-filter: blur(6px);
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 16px;
    opacity: 0;
    pointer-events: none;
    transition: opacity 200ms cubic-bezier(0.23, 1, 0.32, 1);
}
.tp-modal-backdrop.is-open { opacity: 1; pointer-events: auto; }
.tp-modal-box {
    width: 100%;
    max-width: 420px;
    background: #0f172a;
    border: 1px solid rgba(255, 255, 255, 0.12);
    box-shadow: 0 24px 60px rgba(0, 0, 0, 0.6), inset 0 1px 0 rgba(255, 255, 255, 0.08);
    border-radius: 18px;
    padding: 22px 20px;
    color: #f8fafc;
    transform: scale(0.95);
    opacity: 0;
    transition: transform 200ms cubic-bezier(0.23, 1, 0.32, 1), opacity 200ms cubic-bezier(0.23, 1, 0.32, 1);
}
.tp-modal-backdrop.is-open .tp-modal-box { transform: scale(1); opacity: 1; }
.tp-modal-box h3 { margin: 0 0 10px; font-size: 1.05rem; font-weight: 800; }
.tp-modal-box p { margin: 0 0 18px; font-size: 0.88rem; color: #cbd5e1; line-height: 1.65; }
.tp-modal-actions { display: flex; gap: 10px; justify-content: flex-end; }
</style>

<script src="../../assets/js/term-plan.js?v=tp4"></script>
<script>
(function () {
    // Quick-jump & session filter
    const jumpBar = document.getElementById('tpJumpBar');
    const sessionsGrid = document.getElementById('tpSessionsGrid');
    if (jumpBar && sessionsGrid) {
        jumpBar.querySelectorAll('[data-jump-session]').forEach(btn => {
            btn.addEventListener('click', () => {
                const sno = btn.getAttribute('data-jump-session');
                const card = document.getElementById('tp-sess-' + sno);
                if (!card) return;
                if (card.style.display === 'none') {
                    sessionsGrid.querySelectorAll('.tp-session').forEach(c => c.style.display = '');
                    jumpBar.querySelectorAll('[data-dfilter]').forEach(b => b.classList.toggle('is-active', b.getAttribute('data-dfilter') === 'all'));
                }
                card.scrollIntoView({ behavior: 'smooth', block: 'start' });
                card.classList.add('is-highlight');
                setTimeout(() => card.classList.remove('is-highlight'), 1400);
            });
        });

        jumpBar.querySelectorAll('[data-dfilter]').forEach(btn => {
            btn.addEventListener('click', () => {
                jumpBar.querySelectorAll('[data-dfilter]').forEach(b => b.classList.remove('is-active'));
                btn.classList.add('is-active');
                const mode = btn.getAttribute('data-dfilter');
                sessionsGrid.querySelectorAll('.tp-session').forEach(card => {
                    let show = true;
                    if (mode === 'incomplete') show = card.dataset.incomplete === '1';
                    if (mode === 'remark') show = card.dataset.hasRemark === '1';
                    card.style.display = show ? '' : 'none';
                });
            });
        });
    }

    // Resync Template Modal
    const btn = document.getElementById('tpResyncBtn');
    const modal = document.getElementById('tpResyncModal');
    const lvlLabel = document.getElementById('tpResyncLevelLabel');
    const cancelBtn = document.getElementById('tpResyncCancel');
    const confirmBtn = document.getElementById('tpResyncConfirm');
    if (!btn || !modal) return;

    function openModal() {
        lvlLabel.textContent = btn.getAttribute('data-level-key') || '';
        modal.classList.add('is-open');
        modal.setAttribute('aria-hidden', 'false');
    }
    function closeModal() {
        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden', 'true');
    }
    btn.addEventListener('click', openModal);
    cancelBtn.addEventListener('click', closeModal);
    modal.addEventListener('click', function (e) { if (e.target === modal) closeModal(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && modal.classList.contains('is-open')) closeModal(); });

    confirmBtn.addEventListener('click', async function () {
        confirmBtn.disabled = true;
        confirmBtn.textContent = 'در حال اعمال...';
        try {
            const fd = new FormData();
            fd.append('action', 'resync_template');
            fd.append('class_id', '<?= (int)$class['id'] ?>');
            const res = await fetch('ajax-term-plan.php', { method: 'POST', body: fd, credentials: 'same-origin' });
            const data = await res.json();
            if (!data.success) throw new Error(data.message || 'خطا در همگام‌سازی');
            closeModal();
            if (window.tpToast) window.tpToast('قالب پیش‌فرض با موفقیت اعمال شد.', 'ok');
            setTimeout(() => location.reload(), 600);
        } catch (err) {
            if (window.tpToast) window.tpToast(err.message || 'خطا در ارتباط با سرور', 'err');
            confirmBtn.disabled = false;
            confirmBtn.textContent = 'بله، اعمال کن';
        }
    });
})();
</script>
<?php require_once 'layout-end.php'; ?>
