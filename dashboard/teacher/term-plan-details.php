<?php
require_once '../../includes/auth.php';
require_once '../../includes/db.php';
require_once '../../includes/terms.php';
require_once '../../includes/term-plan.php';
require_role('teacher');

$teacher_id = (int)($_SESSION['user_id'] ?? 0);
$class_id = (int)($_GET['class_id'] ?? 0);
$class = $class_id ? term_plan_find_class($pdo, $class_id, $teacher_id) : null;
if (!$class) {
    header('Location: term-plan.php?error=' . urlencode('کلاس مورد نظر یافت نشد.'));
    exit;
}

$title = 'طرح درس';
$current_page = 'term-plan-details.php';
require_once 'layout.php';

list($progress, $sessions) = term_plan_sessions_payload($pdo, $class);
$badge = term_plan_day_badge($class);
$time = term_plan_display_time($class);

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
     data-role="teacher"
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
                <p>جلسه <?= (int)$progress['elapsed'] ?> از <?= (int)$progress['total'] ?> · ثبت وضعیت تسک‌ها و روش ارائه</p>
            </div>
        </div>
        <div class="tp-meta">
            <div class="tp-badges">
                <?= term_plan_type_badge_html($class) ?>
                <span class="day-badge <?= $badge[0] ?>"><?= term_plan_h($badge[1]) ?></span>
                <span class="time-badge"><bdi dir="ltr"><?= term_plan_h($time) ?></bdi></span>
            </div>
        </div>
    </div>

    <!-- General Term Plan Voice Section (QC Item: 10 marks before S.3) -->
    <div class="tp-voice-card" id="tpVoiceSection">
        <div class="tp-voice-head">
            <h2>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"/><path d="M19 10v2a7 7 0 0 1-14 0v-2"/><line x1="12" y1="19" x2="12" y2="23"/><line x1="8" y1="23" x2="16" y2="23"/></svg>
                <span>ویس پلن کلی ترم (<bdi dir="ltr">General Term Plan Voice</bdi>)</span>
            </h2>
            <div class="tp-badges">
                <span class="tp-voice-pill">مهلت: قبل از جلسه ۳ (۱۰ نمره QC)</span>
                <span class="tp-voice-chip <?= $tp_voice ? 'has-voice' : 'no-voice' ?>" id="tpVoiceStatusBadge">
                    <span><?= $tp_voice ? 'ثبت شده' : 'در انتظار ضبط' ?></span>
                </span>
            </div>
        </div>
        <div class="tp-voice-body">
            <p class="tp-voice-desc">معلم گرامی، لطفاً پلن کلی ترم، روش ارائه و اهداف آموزشی کلاس را در قالب ویس ضبط یا آپلود فرمایید.</p>

            <div id="tpVoicePlayerWrap" style="<?= $tp_voice ? '' : 'display:none;' ?>">
                <div class="tp-voice-controls">
                    <audio id="tpVoiceAudio" class="tp-audio-player" controls src="<?= $tp_voice ? htmlspecialchars($tp_voice['audio_path'], ENT_QUOTES, 'UTF-8') : '' ?>"></audio>
                    <?php if ($tp_voice && !empty($tp_voice['recorded_at'])): ?>
                        <span class="tp-count-pill" style="margin:0;">تاریخ ثبت: <bdi dir="ltr"><?= htmlspecialchars($tp_voice['recorded_at'], ENT_QUOTES, 'UTF-8') ?></bdi></span>
                    <?php endif; ?>
                    <button type="button" class="tp-btn tp-btn-ghost" onclick="toggleReRecord()">تغییر ویس</button>
                </div>
            </div>

            <div id="tpVoiceRecordWrap" style="<?= $tp_voice ? 'display:none;' : '' ?>">
                <div class="tp-voice-controls">
                    <button type="button" class="tp-rec-btn" id="btnRecordToggle" onclick="toggleMicRecording()">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="6" fill="currentColor"/></svg>
                        <span id="recText">شروع ضبط مستقیم</span>
                    </button>
                    <span class="tp-voice-timer" id="tpTimer">00:00</span>

                    <label class="tp-btn tp-btn-ghost" style="margin:0;">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                        <span>انتخاب فایل صوتی</span>
                        <input type="file" id="audioFileInput" accept="audio/*" style="display:none;" onchange="handleAudioFileSelect(this)">
                    </label>

                    <button type="button" class="tp-btn tp-btn-green" id="btnSaveVoice" style="display:none;" onclick="saveSelectedAudio()">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                        <span>ذخیره و ارسال ویس</span>
                    </button>
                </div>
                <div id="previewWrap" style="display:none;margin-top:10px;">
                    <p class="tp-voice-desc" style="margin-bottom:6px;">پیش‌نمایش قبل از ارسال:</p>
                    <audio id="tpVoicePreview" class="tp-audio-player" controls></audio>
                </div>
            </div>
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
                <button type="button" class="tp-seg-btn" data-dfilter="incomplete">جلسات تکمیل‌نشده</button>
                <button type="button" class="tp-seg-btn" data-dfilter="remark">دارای ریمارک سوپروایزر</button>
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
            $sup_remark = trim((string)$session['supervisor_remark']);
        ?>
        <article class="tp-session<?= $elapsed_cls ?>"
                 id="tp-sess-<?= $n ?>"
                 data-session="<?= $n ?>"
                 data-incomplete="<?= $has_inc ? '1' : '0' ?>"
                 data-has-remark="<?= $sup_remark !== '' ? '1' : '0' ?>">
            <div class="tp-session-top">
                <h3 class="tp-session-no">Session <em><?= sprintf('%02d', $n) ?></em></h3>
                <?php if ($session['date_label'] !== ''): ?>
                    <div class="tp-session-date"><?= term_plan_h($session['date_label']) ?></div>
                <?php endif; ?>
            </div>

            <div class="tp-sup-box<?= $sup_remark !== '' ? ' has-remark' : '' ?>">
                <label>Supervisor Remark</label>
                <?php if ($sup_remark !== ''): ?>
                    <div class="tp-sup-text"><?= nl2br(term_plan_h($sup_remark), false) ?></div>
                <?php else: ?>
                    <p class="tp-sup-empty">سوپروایزر هنوز ریمارکی برای این جلسه ننوشته.</p>
                <?php endif; ?>
            </div>

            <div class="tp-tasks">
                <?php if (!$s_tasks): ?>
                    <p class="tp-no-tasks tp-sup-empty">سوپروایزر تسکی تعیین نکرده. از افزودن تسک استفاده کنید.</p>
                <?php else: ?>
                    <?php foreach ($s_tasks as $task): ?>
                        <?= term_plan_render_task_row($task, 'teacher') ?>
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
<script src="../../assets/js/term-plan.js?v=tp4"></script>
<script>
let mediaRecorder = null;
let audioChunks = [];
let recordedBlob = null;
let recordedExt = 'webm';
let selectedFile = null;
let timerInterval = null;
let recordSeconds = 0;

function notify(msg, kind) {
    if (window.tpToast) window.tpToast(msg, kind);
}

function toggleReRecord() {
    document.getElementById('tpVoiceRecordWrap').style.display = 'block';
}

function updateTimerDisplay() {
    const m = String(Math.floor(recordSeconds / 60)).padStart(2, '0');
    const s = String(recordSeconds % 60).padStart(2, '0');
    document.getElementById('tpTimer').textContent = m + ':' + s;
}

function pickSupportedAudioMime() {
    if (typeof MediaRecorder === 'undefined' || !MediaRecorder.isTypeSupported) {
        return { mime: '', ext: 'mp4' };
    }
    const candidates = [
        { mime: 'audio/mp4', ext: 'mp4' },
        { mime: 'audio/webm;codecs=opus', ext: 'webm' },
        { mime: 'audio/webm', ext: 'webm' },
        { mime: 'audio/ogg;codecs=opus', ext: 'ogg' }
    ];
    for (const c of candidates) {
        if (MediaRecorder.isTypeSupported(c.mime)) return c;
    }
    return { mime: '', ext: 'mp4' };
}

let previewObjUrl = null;
function setPreviewBlob(blob) {
    const preview = document.getElementById('tpVoicePreview');
    if (!preview) return;
    if (previewObjUrl) {
        try { URL.revokeObjectURL(previewObjUrl); } catch (_) {}
    }
    previewObjUrl = URL.createObjectURL(blob);
    preview.src = previewObjUrl;
}

async function toggleMicRecording() {
    const btn = document.getElementById('btnRecordToggle');
    const timer = document.getElementById('tpTimer');
    const recText = document.getElementById('recText');

    if (mediaRecorder && mediaRecorder.state === 'recording') {
        mediaRecorder.stop();
        btn.classList.remove('is-recording');
        recText.textContent = 'ضبط مجدد';
        clearInterval(timerInterval);
        return;
    }

    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        notify('ضبط مستقیم در این مرورگر پشتیبانی نمی‌شود؛ می‌توانید فایل صوتی آماده آپلود کنید.', 'err');
        return;
    }

    try {
        const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
        audioChunks = [];
        const picked = pickSupportedAudioMime();
        recordedExt = picked.ext;
        mediaRecorder = picked.mime ? new MediaRecorder(stream, { mimeType: picked.mime }) : new MediaRecorder(stream);

        mediaRecorder.ondataavailable = e => {
            if (e.data && e.data.size > 0) audioChunks.push(e.data);
        };

        mediaRecorder.onstop = () => {
            stream.getTracks().forEach(t => t.stop());
            const blobType = picked.mime || (audioChunks[0] && audioChunks[0].type) || 'audio/mp4';
            recordedBlob = new Blob(audioChunks, { type: blobType });
            selectedFile = null;

            setPreviewBlob(recordedBlob);
            document.getElementById('previewWrap').style.display = 'block';
            document.getElementById('btnSaveVoice').style.display = 'inline-flex';
        };

        mediaRecorder.start();
        btn.classList.add('is-recording');
        recText.textContent = 'توقف ضبط';
        timer.style.display = 'inline-block';
        recordSeconds = 0;
        updateTimerDisplay();
        timerInterval = setInterval(() => {
            recordSeconds++;
            updateTimerDisplay();
        }, 1000);

    } catch (err) {
        notify('دسترسی به میکروفون امکان‌پذیر نشد. لطفاً دسترسی مرورگر را بررسی کنید.', 'err');
    }
}

function handleAudioFileSelect(input) {
    if (input.files && input.files[0]) {
        selectedFile = input.files[0];
        recordedBlob = null;
        setPreviewBlob(selectedFile);
        document.getElementById('previewWrap').style.display = 'block';
        document.getElementById('btnSaveVoice').style.display = 'inline-flex';
    }
}

function saveSelectedAudio() {
    const btn = document.getElementById('btnSaveVoice');
    if (!recordedBlob && !selectedFile) {
        notify('لطفاً ابتدا ویس ضبط کنید یا فایل صوتی انتخاب کنید.', 'err');
        return;
    }

    btn.disabled = true;
    btn.querySelector('span').textContent = 'در حال ذخیره‌سازی...';

    const fd = new FormData();
    fd.append('action', 'upload');
    fd.append('class_id', '<?= (int)$class['id'] ?>');

    if (recordedBlob) {
        fd.append('audio_file', recordedBlob, 'general_plan_voice.' + recordedExt);
    } else if (selectedFile) {
        fd.append('audio_file', selectedFile);
    }

    fetch('ajax-term-plan-voice.php', {
        method: 'POST',
        body: fd,
        credentials: 'same-origin'
    })
    .then(r => {
        if (!r.ok) throw new Error('HTTP ' + r.status);
        return r.json();
    })
    .then(data => {
        if (data.success) {
            notify(data.message || 'ویس با موفقیت ثبت شد.', 'ok');
            setTimeout(() => location.reload(), 650);
        } else {
            notify(data.message || 'خطا در ذخیره ویس', 'err');
            btn.disabled = false;
            btn.querySelector('span').textContent = 'ذخیره و ارسال ویس';
        }
    })
    .catch(() => {
        notify('خطا در برقراری ارتباط با سرور.', 'err');
        btn.disabled = false;
        btn.querySelector('span').textContent = 'ذخیره و ارسال ویس';
    });
}

(function () {
    const jumpBar = document.getElementById('tpJumpBar');
    const sessionsGrid = document.getElementById('tpSessionsGrid');
    if (!jumpBar || !sessionsGrid) return;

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
})();
</script>
<?php require_once 'layout-end.php'; ?>
