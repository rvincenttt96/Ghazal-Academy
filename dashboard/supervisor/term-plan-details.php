<?php
require_once '../../includes/auth.php';
require_once '../../includes/db.php';
require_once '../../includes/terms.php';
require_once '../../includes/term-plan.php';
require_role('supervisor');

$class_id = (int)($_GET['class_id'] ?? 0);
$class = $class_id ? term_plan_find_class($pdo, $class_id) : null;
if (!$class) {
    header('Location: term-plan.php?error=' . urlencode('کلاس یافت نشد.'));
    exit;
}

$title = 'Term Plan';
$current_page = 'term-plan-details.php';
require_once 'layout.php';

list($progress, $sessions) = term_plan_sessions_payload($pdo, $class);
$badge = term_plan_day_badge($class);
$time = term_plan_display_time($class);
$tpl_resolved = function_exists('term_plan_resolve_template_for_title') ? term_plan_resolve_template_for_title($pdo, (string)($class['title'] ?? '')) : null;
$tpl_level_key = $tpl_resolved ? (string)($tpl_resolved['display_label'] ?: $tpl_resolved['level_key']) : '';

// Load General Term Plan voice if any
require_once '../../includes/qc.php';
qc_ensure_schema($pdo);
$st_v = $pdo->prepare("SELECT * FROM term_plan_voice WHERE class_id = ? AND IFNULL(is_deleted, 0) = 0 ORDER BY id DESC LIMIT 1");
$st_v->execute([(int)$class['id']]);
$tp_voice = $st_v->fetch(PDO::FETCH_ASSOC);
?>
<link href="../../assets/css/term-plan.css?v=tp3" rel="stylesheet">
<style>
.tp-voice-card {
    background: rgba(255, 255, 255, 0.04);
    border: 1px solid rgba(255, 255, 255, 0.12);
    backdrop-filter: blur(12px);
    border-radius: 18px;
    padding: 20px 24px;
    margin-bottom: 24px;
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
}
.tp-voice-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 14px;
}
.tp-voice-head h2 {
    font-size: 1.15rem;
    font-weight: 800;
    margin: 0;
    display: flex;
    align-items: center;
    gap: 8px;
    color: #fff;
}
.tp-voice-pill {
    background: rgba(225, 29, 72, 0.15);
    color: #fb7185;
    border: 1px solid rgba(225, 29, 72, 0.3);
    padding: 4px 12px;
    border-radius: 20px;
    font-size: 0.8rem;
    font-weight: 700;
}
.tp-audio-player {
    width: 100%;
    max-width: 500px;
    border-radius: 30px;
}
:root { --tp-ease-out: cubic-bezier(0.23, 1, 0.32, 1); }
.tp-reload-btn {
    background: rgba(81, 181, 178, 0.14);
    color: #99f6e4;
    border: 1px solid rgba(81, 181, 178, 0.38);
    border-radius: 10px;
    padding: 8px 13px;
    font-size: 0.82rem;
    font-weight: 700;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    touch-action: manipulation;
    user-select: none;
    transition: transform 130ms var(--tp-ease-out), background-color 150ms var(--tp-ease-out), border-color 150ms var(--tp-ease-out);
}
.tp-reload-btn:active { transform: scale(0.97); }
.tp-reload-btn:disabled { opacity: 0.6; cursor: not-allowed; transform: none; }
@media (hover: hover) and (pointer: fine) {
    .tp-reload-btn:hover:not(:disabled) { background: rgba(81, 181, 178, 0.24); border-color: rgba(81, 181, 178, 0.6); }
}
.tp-modal-bg {
    position: fixed; inset: 0; z-index: 9900;
    background: rgba(6, 8, 16, 0.72); backdrop-filter: blur(6px);
    display: flex; align-items: center; justify-content: center; padding: 16px;
    opacity: 0; pointer-events: none;
    transition: opacity 200ms var(--tp-ease-out);
}
.tp-modal-bg.open { opacity: 1; pointer-events: auto; }
.tp-modal-card {
    width: 100%; max-width: 420px; background: #0f172a;
    border: 1px solid rgba(255, 255, 255, 0.12);
    box-shadow: 0 24px 60px rgba(0, 0, 0, 0.6), inset 0 1px 0 rgba(255, 255, 255, 0.08);
    border-radius: 18px; padding: 22px 20px; color: #f8fafc;
    transform: scale(0.95); opacity: 0;
    transition: transform 200ms var(--tp-ease-out), opacity 200ms var(--tp-ease-out);
}
.tp-modal-bg.open .tp-modal-card { transform: scale(1); opacity: 1; }
.tp-toast-wrap { position: fixed; bottom: 20px; left: 20px; z-index: 9950; display: flex; flex-direction: column; gap: 8px; max-width: 340px; pointer-events: none; }
.tp-toast { pointer-events: auto; background: #0f172a; color: #f8fafc; border: 1px solid rgba(255,255,255,.14); border-radius: 12px; padding: 10px 14px; font-size: .84rem; font-weight: 700; box-shadow: 0 14px 36px rgba(0,0,0,.5); opacity: 0; transform: translateY(8px) scale(0.97); transition: opacity 200ms var(--tp-ease-out), transform 200ms var(--tp-ease-out); }
.tp-toast.show { opacity: 1; transform: translateY(0) scale(1); }
.tp-toast.ok { border-color: rgba(16,185,129,.45); background: #0c231c; color: #a7f3d0; }
.tp-toast.err { border-color: rgba(239,68,68,.45); background: #2a1219; color: #fecaca; }
@media (prefers-reduced-motion: reduce) {
    .tp-reload-btn, .tp-modal-bg, .tp-modal-card, .tp-toast { transition: none !important; }
}
</style>
<div class="tp-page"
     data-tp-root
     data-role="supervisor"
     data-class-id="<?= (int)$class['id'] ?>"
     data-ajax="ajax-term-plan.php"
     data-methods="<?= term_plan_h(json_encode(term_plan_methods(), JSON_UNESCAPED_UNICODE)) ?>">

    <div class="tp-head">
        <div class="tp-crumb">
            <a class="tp-btn tp-btn-ghost" href="term-plan.php">بازگشت</a>
            <div>
                <h1><span>Term</span> Plan</h1>
                <p><?= term_plan_h($class['title']) ?> · <?= term_plan_h($class['teacher_name'] ?? '') ?></p>
            </div>
        </div>
        <div class="tp-meta">
            <div class="tp-badges">
                <?= term_plan_type_badge_html($class) ?>
                <span class="day-badge <?= $badge[0] ?>"><?= term_plan_h($badge[1]) ?></span>
                <span class="time-badge"><?= term_plan_h($time) ?></span>
                <?php if ($tpl_level_key !== ''): ?>
                    <button type="button" class="tp-reload-btn" id="tpReloadTplBtn">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>
                        <span>بارگذاری ترم‌پلن لول <bdi dir="ltr"><?= term_plan_h($tpl_level_key) ?></bdi></span>
                    </button>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- General Term Plan Voice Section (QC Item) -->
    <div class="tp-voice-card">
        <div class="tp-voice-head">
            <h2>🎙 General Term Plan Voice (ویس پلن کلی ترم معلم)</h2>
            <div class="d-flex align-items-center gap-2">
                <span class="tp-voice-pill">مهلت: قبل از جلسه ۳ (۱۰ نمره QC)</span>
                <?php if ($tp_voice): ?>
                    <span class="badge bg-success">✓ بارگذاری شده</span>
                <?php else: ?>
                    <span class="badge bg-danger">هنوز بارگذاری نشده</span>
                <?php endif; ?>
            </div>
        </div>
        <div>
            <?php if ($tp_voice): ?>
                <div class="d-flex align-items-center gap-3 flex-wrap">
                    <audio class="tp-audio-player" controls src="<?= htmlspecialchars($tp_voice['audio_path']) ?>"></audio>
                    <?php if (!empty($tp_voice['recorded_at'])): ?>
                        <small class="text-info">تاریخ ثبت: <?= htmlspecialchars($tp_voice['recorded_at']) ?></small>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <p class="text-muted small mb-0">معلم هنوز ویس پلن کلی را برای این کلاس آپلود/ضبط نکرده است.</p>
            <?php endif; ?>
        </div>
    </div>

    <div class="tp-sessions">
        <?php foreach ($sessions as $session):
            $n = (int)$session['session_no'];
            $elapsed_cls = !empty($session['elapsed']) ? ' is-elapsed' : '';
        ?>
        <article class="tp-session<?= $elapsed_cls ?>" data-session="<?= $n ?>">
            <div class="tp-session-top">
                <h3 class="tp-session-no">Session <em><?= sprintf('%02d', $n) ?></em></h3>
                <?php if ($session['date_label'] !== ''): ?>
                    <div class="tp-session-date"><?= term_plan_h($session['date_label']) ?></div>
                <?php endif; ?>
            </div>

            <div class="tp-sup-box<?= trim((string)$session['supervisor_remark']) !== '' ? ' has-remark' : '' ?>">
                <div class="tp-sup-head">
                    <label>Supervisor Remark</label>
                    <span class="tp-sup-save-status" aria-live="polite"></span>
                </div>
                <textarea class="tp-sup-remark" rows="3" placeholder="ریمارک این جلسه برای معلم"><?= term_plan_h($session['supervisor_remark']) ?></textarea>
                <button type="button" class="tp-btn tp-btn-red tp-sup-save">ذخیره ریمارک</button>
            </div>

            <div class="tp-tasks">
                <?php if (!$session['tasks']): ?>
                    <p class="tp-no-tasks tp-sup-empty">هنوز تسکی برای این جلسه نیست. از اکسل یا Add Task اضافه کنید.</p>
                <?php else: ?>
                    <?php foreach ($session['tasks'] as $task): ?>
                        <?= term_plan_render_task_row($task, 'supervisor') ?>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <div class="tp-add">
                <input class="tp-input tp-add-input" placeholder="تسک جدید برای این جلسه">
                <button type="button" class="tp-btn tp-btn-red tp-add-btn">Add Task</button>
            </div>
        </article>
        <?php endforeach; ?>
    </div>
</div>
<div class="tp-modal-bg" id="tpReloadModal" role="dialog" aria-modal="true" aria-labelledby="tpReloadTitle">
    <div class="tp-modal-card">
        <h5 id="tpReloadTitle" style="margin:0 0 8px;font-weight:800;">بارگذاری ترم‌پلن پیش‌فرض لول <bdi dir="ltr"><?= term_plan_h($tpl_level_key) ?></bdi></h5>
        <p style="margin:0 0 18px;font-size:.88rem;color:#cbd5e1;line-height:1.7;">تسک‌های پیش‌فرض سوپروایزر برای این کلاس با قالب استاندارد لول <bdi dir="ltr"><?= term_plan_h($tpl_level_key) ?></bdi> جایگزین می‌شوند. ادامه می‌دهید؟</p>
        <div style="display:flex;gap:10px;justify-content:flex-end;">
            <button type="button" class="tp-btn tp-btn-ghost" id="tpReloadCancel">انصراف</button>
            <button type="button" class="tp-btn tp-btn-red" id="tpReloadConfirm">تایید و بارگذاری</button>
        </div>
    </div>
</div>
<div class="tp-toast-wrap" id="tpToastWrap" aria-live="polite"></div>

<script src="../../assets/js/term-plan.js?v=tp3"></script>
<script>
(function () {
    var btn = document.getElementById('tpReloadTplBtn');
    var modal = document.getElementById('tpReloadModal');
    var cancelBtn = document.getElementById('tpReloadCancel');
    var confirmBtn = document.getElementById('tpReloadConfirm');
    var toastWrap = document.getElementById('tpToastWrap');
    if (!btn || !modal) return;

    function showToast(msg, kind) {
        if (!toastWrap) return;
        var el = document.createElement('div');
        el.className = 'tp-toast' + (kind ? ' ' + kind : '');
        el.textContent = msg;
        toastWrap.appendChild(el);
        requestAnimationFrame(function () { el.classList.add('show'); });
        setTimeout(function () {
            el.classList.remove('show');
            setTimeout(function () { el.remove(); }, 220);
        }, 3200);
    }

    function closeModal() { modal.classList.remove('open'); }
    btn.addEventListener('click', function () { modal.classList.add('open'); });
    cancelBtn.addEventListener('click', closeModal);
    modal.addEventListener('click', function (e) { if (e.target === modal) closeModal(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeModal(); });

    confirmBtn.addEventListener('click', function () {
        confirmBtn.disabled = true;
        btn.disabled = true;
        var fd = new FormData();
        fd.append('action', 'reload_level_template');
        fd.append('class_id', <?= (int)$class['id'] ?>);
        fetch('ajax-term-plan.php', { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                closeModal();
                showToast((data && data.message) ? data.message : (data && data.success ? 'انجام شد' : 'خطا'), (data && data.success) ? 'ok' : 'err');
                if (data && data.success) {
                    setTimeout(function () { location.reload(); }, 600);
                } else {
                    confirmBtn.disabled = false;
                    btn.disabled = false;
                }
            })
            .catch(function () {
                closeModal();
                showToast('خطا در ارتباط با سرور.', 'err');
                confirmBtn.disabled = false;
                btn.disabled = false;
            });
    });
})();
</script>
<?php require_once 'layout-end.php'; ?>
