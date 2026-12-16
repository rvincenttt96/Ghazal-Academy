<?php
$title = 'سازنده قالب ترم‌پلن';
$current_page = 'term-plan.php';
require_once 'layout.php';
require_once '../../includes/db.php';
require_once '../../includes/terms.php';
require_once '../../includes/term-plan.php';
require_once '../../includes/placement.php';
require_role('supervisor');

term_plan_ensure_schema($pdo);
term_plan_custom_ensure_schema($pdo);

$saved_templates = term_plan_all_templates_list($pdo);
$level_suggestions = [];
try {
    $acc_levels = placement_level_names();
    foreach ($acc_levels as $lv) {
        $lv = trim((string)$lv);
        if ($lv !== '') $level_suggestions[$lv] = $lv;
    }
} catch (Throwable $e) {}
try {
    $cls_titles = $pdo->query("SELECT DISTINCT title FROM classes WHERE IFNULL(is_deleted,0)=0 AND TRIM(COALESCE(title,''))<>'' ORDER BY title ASC")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($cls_titles as $ct) {
        $ct = trim((string)$ct);
        if ($ct !== '') $level_suggestions[$ct] = $ct;
    }
} catch (Throwable $e) {}
$level_suggestions = array_values($level_suggestions);
sort($level_suggestions, SORT_NATURAL | SORT_FLAG_CASE);
?>
<link href="../../assets/css/term-plan.css?v=tp3" rel="stylesheet">
<style>
:root {
    --tpb-ease-out: cubic-bezier(0.23, 1, 0.32, 1);
    --tpb-surface: #0f172a;
    --tpb-surface-2: #162033;
    --tpb-border: rgba(255, 255, 255, 0.11);
    --tpb-teal: #51B5B2;
    --tpb-crimson: #e11d48;
}
.tpb-wrap { max-width: 980px; margin: 0 auto; padding-bottom: 48px; }
.tpb-head { display:flex; align-items:flex-start; justify-content:space-between; gap:14px; flex-wrap:wrap; margin-bottom:20px; padding-bottom:16px; border-bottom:1px solid var(--tpb-border); }
.tpb-head h1 { font-size:1.55rem; font-weight:900; margin:0 0 4px; color:#f8fafc; }
.tpb-head h1 span { color:var(--tpb-teal); }
.tpb-head p { margin:0; font-size:.88rem; color:#94a3b8; }

.tpb-btn { border:none; border-radius:11px; padding:10px 16px; font-weight:700; font-size:.86rem; cursor:pointer; display:inline-flex; align-items:center; justify-content:center; gap:7px; text-decoration:none; touch-action:manipulation; user-select:none; transition:transform 130ms var(--tpb-ease-out), background-color 150ms var(--tpb-ease-out), border-color 150ms var(--tpb-ease-out), opacity 150ms var(--tpb-ease-out); }
.tpb-btn:active { transform:scale(0.97); }
.tpb-btn:disabled { opacity:.55; cursor:not-allowed; transform:none; }
.tpb-btn-primary { background:linear-gradient(135deg, #2563eb, #1938B8); color:#fff; box-shadow:0 8px 20px rgba(25,56,184,.32); }
.tpb-btn-teal { background:rgba(81,181,178,.16); color:#99f6e4; border:1px solid rgba(81,181,178,.4); }
.tpb-btn-red { background:#e11d48; color:#fff; }
.tpb-btn-ghost { background:rgba(255,255,255,.06); color:#e2e8f0; border:1px solid var(--tpb-border); }
.tpb-btn-danger-ghost { background:rgba(239,68,68,.12); color:#fca5a5; border:1px solid rgba(239,68,68,.3); }
@media (hover: hover) and (pointer: fine) {
    .tpb-btn-teal:hover:not(:disabled) { background:rgba(81,181,178,.25); }
    .tpb-btn-ghost:hover:not(:disabled) { background:rgba(255,255,255,.11); }
    .tpb-btn-primary:hover:not(:disabled) { background:linear-gradient(135deg, #3b82f6, #1d4ed8); }
}

.tpb-card { background:rgba(15, 23, 42, 0.86); border:1px solid var(--tpb-border); box-shadow:0 18px 42px rgba(0,0,0,.42), inset 0 1px 0 rgba(255,255,255,.08); border-radius:20px; padding:20px; margin-bottom:16px; backdrop-filter:blur(18px); }
.tpb-sec-title { font-size:.9rem; font-weight:800; color:#cbd5e1; margin:0 0 12px; display:flex; align-items:center; justify-content:space-between; gap:8px; flex-wrap:wrap; }

/* Saved templates strip */
.tpb-saved-list { display:flex; flex-wrap:wrap; gap:8px; }
.tpb-saved-chip { display:inline-flex; align-items:center; gap:8px; background:var(--tpb-surface-2); border:1px solid var(--tpb-border); border-radius:12px; padding:7px 11px; font-size:.82rem; color:#f1f5f9; }
.tpb-saved-chip strong { color:#99f6e4; font-weight:800; }
.tpb-saved-chip small { color:#94a3b8; font-variant-numeric:tabular-nums; }
.tpb-mini-act { background:rgba(255,255,255,.07); border:1px solid rgba(255,255,255,.1); color:#e2e8f0; border-radius:7px; padding:3px 8px; font-size:.74rem; font-weight:700; cursor:pointer; touch-action:manipulation; transition:transform 120ms var(--tpb-ease-out), background-color 140ms var(--tpb-ease-out); }
.tpb-mini-act:active { transform:scale(0.95); }
.tpb-mini-act.del { color:#fca5a5; border-color:rgba(239,68,68,.3); background:rgba(239,68,68,.12); }

/* Level picker row */
.tpb-level-row { display:flex; gap:10px; flex-wrap:wrap; align-items:center; }
.tpb-input { flex:1 1 220px; min-height:46px; padding:10px 14px; border-radius:12px; border:1px solid rgba(255,255,255,.16); background:#0b1220; color:#f8fafc; font-family:inherit; font-size:16px; font-weight:700; outline:none; transition:border-color 150ms var(--tpb-ease-out), box-shadow 150ms var(--tpb-ease-out); }
.tpb-input:focus { border-color:var(--tpb-teal); box-shadow:0 0 0 3px rgba(81,181,178,.2); }

/* 13-session horizontal stepper */
.tpb-stepper { display:flex; gap:7px; overflow-x:auto; padding:4px 2px 10px; margin-bottom:14px; scrollbar-width:none; -webkit-overflow-scrolling:touch; }
.tpb-stepper::-webkit-scrollbar { display:none; }
.tpb-step-pill { flex:0 0 auto; min-width:58px; height:48px; border-radius:13px; border:1px solid var(--tpb-border); background:var(--tpb-surface-2); color:#94a3b8; display:flex; flex-direction:column; align-items:center; justify-content:center; gap:2px; cursor:pointer; touch-action:manipulation; user-select:none; font-variant-numeric:tabular-nums; transition:transform 130ms var(--tpb-ease-out), background-color 160ms var(--tpb-ease-out), border-color 160ms var(--tpb-ease-out), color 160ms var(--tpb-ease-out); }
.tpb-step-pill:active { transform:scale(0.95); }
.tpb-step-pill .num { font-size:.86rem; font-weight:800; line-height:1.1; }
.tpb-step-pill .cnt { font-size:.66rem; opacity:.85; }
.tpb-step-pill.has-tasks { border-color:rgba(16,185,129,.45); background:rgba(16,185,129,.12); color:#a7f3d0; }
.tpb-step-pill.active { background:linear-gradient(135deg, #e11d48, #be123c); border-color:#fb7185; color:#fff; box-shadow:0 8px 20px rgba(225,29,72,.35); }

/* Active session card (interruptible transition) */
.tpb-stage { transition:opacity 200ms var(--tpb-ease-out), transform 200ms var(--tpb-ease-out); }
.tpb-stage.is-entering { opacity:0; transform:scale(0.97); }
.tpb-stage-head { display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap; margin-bottom:14px; padding-bottom:12px; border-bottom:1px solid rgba(255,255,255,.08); }
.tpb-stage-title { display:flex; align-items:center; gap:10px; }
.tpb-stage-badge { background:rgba(225,29,72,.18); color:#fda4af; border:1px solid rgba(225,29,72,.4); padding:4px 12px; border-radius:999px; font-size:.82rem; font-weight:800; font-variant-numeric:tabular-nums; }
.tpb-stage-title h2 { margin:0; font-size:1.2rem; font-weight:900; color:#fff; }

/* Quick chips */
.tpb-quick-chips { display:flex; flex-wrap:wrap; gap:6px; margin:10px 0 14px; }
.tpb-qchip { background:rgba(81,181,178,.11); border:1px solid rgba(81,181,178,.28); color:#ccfbf1; padding:5px 10px; border-radius:999px; font-size:.77rem; font-weight:700; cursor:pointer; touch-action:manipulation; user-select:none; transition:transform 120ms var(--tpb-ease-out), background-color 140ms var(--tpb-ease-out); }
.tpb-qchip:active { transform:scale(0.95); }
@media (hover: hover) and (pointer: fine) {
    .tpb-qchip:hover { background:rgba(81,181,178,.24); }
}

/* Task input & list */
.tpb-add-row { display:flex; gap:8px; align-items:center; }
.tpb-task-list { display:flex; flex-direction:column; gap:8px; margin:14px 0 18px; min-height:56px; }
.tpb-task-item { display:flex; align-items:center; gap:10px; background:var(--tpb-surface-2); border:1px solid var(--tpb-border); border-radius:12px; padding:8px 12px; }
.tpb-task-idx { width:24px; height:24px; border-radius:8px; background:rgba(255,255,255,.08); color:#94a3b8; font-size:.75rem; font-weight:800; display:inline-flex; align-items:center; justify-content:center; flex-shrink:0; font-variant-numeric:tabular-nums; }
.tpb-task-edit { flex:1; min-width:0; background:transparent; border:none; color:#f8fafc; font-family:inherit; font-size:.92rem; font-weight:600; outline:none; padding:4px 0; }
.tpb-task-edit:focus { border-bottom:1px solid var(--tpb-teal); }
.tpb-task-del { background:rgba(239,68,68,.14); border:1px solid rgba(239,68,68,.3); color:#fca5a5; width:30px; height:30px; border-radius:8px; cursor:pointer; font-size:1rem; line-height:1; flex-shrink:0; touch-action:manipulation; transition:transform 120ms var(--tpb-ease-out); }
.tpb-task-del:active { transform:scale(0.92); }
.tpb-task-empty { text-align:center; padding:18px 12px; border:1px dashed rgba(255,255,255,.12); border-radius:12px; color:#64748b; font-size:.86rem; }

.tpb-stage-foot { display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap; padding-top:14px; border-top:1px solid rgba(255,255,255,.08); }

/* Overview mini-grid of filled sessions */
.tpb-summary-grid { display:grid; grid-template-columns:repeat(auto-fill, minmax(175px, 1fr)); gap:10px; }
.tpb-mini-card { background:var(--tpb-surface-2); border:1px solid var(--tpb-border); border-radius:14px; padding:11px 13px; cursor:pointer; text-align:right; touch-action:manipulation; transition:transform 130ms var(--tpb-ease-out), border-color 150ms var(--tpb-ease-out); }
.tpb-mini-card:active { transform:scale(0.97); }
.tpb-mini-card.is-cur { border-color:#fb7185; }
.tpb-mini-card-head { display:flex; align-items:center; justify-content:space-between; margin-bottom:6px; font-size:.8rem; font-weight:800; color:#f8fafc; font-variant-numeric:tabular-nums; }
.tpb-mini-card ul { list-style:none; margin:0; padding:0; display:flex; flex-direction:column; gap:3px; font-size:.76rem; color:#cbd5e1; }
.tpb-mini-card li { white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }

/* Final submit bar */
.tpb-submit-bar { display:flex; align-items:center; justify-content:space-between; gap:14px; flex-wrap:wrap; background:rgba(16,185,129,.1); border:1px solid rgba(16,185,129,.35); border-radius:16px; padding:16px 18px; }
.tpb-apply-check { display:flex; align-items:center; gap:9px; font-size:.86rem; font-weight:700; color:#d1fae5; cursor:pointer; user-select:none; }
.tpb-apply-check input { width:18px; height:18px; accent-color:#10b981; }

/* Custom Modal & Sonner Toast */
.tpb-modal-bg { position:fixed; inset:0; z-index:9900; background:rgba(6,8,16,.72); backdrop-filter:blur(6px); display:flex; align-items:center; justify-content:center; padding:16px; opacity:0; pointer-events:none; transition:opacity 200ms var(--tpb-ease-out); }
.tpb-modal-bg.open { opacity:1; pointer-events:auto; }
.tpb-modal-card { width:100%; max-width:410px; background:#0f172a; border:1px solid rgba(255,255,255,.12); box-shadow:0 24px 60px rgba(0,0,0,.6), inset 0 1px 0 rgba(255,255,255,.08); border-radius:18px; padding:22px 20px; color:#f8fafc; transform:scale(0.95); opacity:0; transition:transform 200ms var(--tpb-ease-out), opacity 200ms var(--tpb-ease-out); }
.tpb-modal-bg.open .tpb-modal-card { transform:scale(1); opacity:1; }
.tpb-toast-wrap { position:fixed; bottom:20px; left:20px; z-index:9950; display:flex; flex-direction:column; gap:8px; max-width:360px; pointer-events:none; }
.tpb-toast { pointer-events:auto; background:#0f172a; color:#f8fafc; border:1px solid rgba(255,255,255,.14); border-radius:12px; padding:11px 14px; font-size:.84rem; font-weight:700; box-shadow:0 14px 36px rgba(0,0,0,.5); opacity:0; transform:translateY(8px) scale(0.97); transition:opacity 200ms var(--tpb-ease-out), transform 200ms var(--tpb-ease-out); }
.tpb-toast.show { opacity:1; transform:translateY(0) scale(1); }
.tpb-toast.ok { border-color:rgba(16,185,129,.45); background:#0c231c; color:#a7f3d0; }
.tpb-toast.err { border-color:rgba(239,68,68,.45); background:#2a1219; color:#fecaca; }

@media (max-width: 700px) {
    .tpb-card { padding:16px 14px; }
    .tpb-add-row { flex-direction:column; align-items:stretch; }
    .tpb-stage-foot .tpb-btn { flex:1; }
    .tpb-submit-bar { flex-direction:column; align-items:stretch; }
    .tpb-toast-wrap { left:12px; right:12px; bottom:14px; max-width:none; }
}
@media (prefers-reduced-motion: reduce) {
    .tpb-btn, .tpb-step-pill, .tpb-stage, .tpb-qchip, .tpb-mini-card, .tpb-modal-bg, .tpb-modal-card, .tpb-toast { transition:none !important; }
}
</style>

<div class="tpb-wrap">
    <div class="tpb-head">
        <div>
            <h1><span>Builder</span> سازندهٔ مرحله‌ای قالب ترم‌پلن</h1>
            <p>کارت‌های جلسه را یکی‌یکی پر کنید و یک‌جا به‌عنوان قالب دائمی آن لول ثبت کنید (بدون نیاز به اکسل).</p>
        </div>
        <a class="tpb-btn tpb-btn-ghost" href="term-plan.php">بازگشت به Term Plan</a>
    </div>

    <!-- Saved & Built-in Templates -->
    <div class="tpb-card">
        <div class="tpb-sec-title">
            <span>قالب‌های موجود (سفارشی و پیش‌فرض)</span>
            <span style="font-size:.78rem;color:#94a3b8;font-variant-numeric:tabular-nums;" id="tpbSavedCount"><?= count($saved_templates) ?> قالب</span>
        </div>
        <div class="tpb-saved-list" id="tpbSavedList" style="max-height:190px;overflow-y:auto;padding-left:4px;"></div>
    </div>

    <!-- Step 0: Level Selection -->
    <div class="tpb-card">
        <div class="tpb-sec-title">
            <span>۱. انتخاب یا نوشتن نام لول</span>
            <span id="tpbDraftHint" style="font-size:.76rem;color:#94a3b8;"></span>
        </div>
        <div class="tpb-level-row">
            <input type="text" id="tpbLevelInput" class="tpb-input" list="tpbLevelsList" placeholder="مثلاً B1 یا E2 یا FCE 2..." autocomplete="off">
            <button type="button" class="tpb-btn tpb-btn-teal" id="tpbLoadExistingBtn">بارگذاری قالب موجود این لول</button>
            <button type="button" class="tpb-btn tpb-btn-ghost" id="tpbResetBtn">شروع قالب جدید</button>
        </div>
        <datalist id="tpbLevelsList">
            <?php foreach ($level_suggestions as $lv): ?>
                <option value="<?= htmlspecialchars($lv, ENT_QUOTES, 'UTF-8') ?>"></option>
            <?php endforeach; ?>
        </datalist>
    </div>

    <!-- Stepper Strip (01..13) -->
    <div class="tpb-stepper" id="tpbStepper" role="tablist" aria-label="انتخاب جلسه"></div>

    <!-- Active Session Card (Opens one by one!) -->
    <div class="tpb-card tpb-stage" id="tpbStageCard">
        <div class="tpb-stage-head">
            <div class="tpb-stage-title">
                <span class="tpb-stage-badge" id="tpbSessionBadge">Session 01</span>
                <h2 id="tpbSessionTitle">تسک‌های جلسه ۱</h2>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;">
                <button type="button" class="tpb-btn tpb-btn-ghost" id="tpbCopyPrevBtn" style="padding:7px 12px;font-size:.8rem;display:none;">کپی از جلسه قبل</button>
            </div>
        </div>

        <div class="tpb-add-row">
            <input type="text" id="tpbTaskInput" class="tpb-input" placeholder="عنوان تسک را بنویسید و Enter بزنید... (مثلاً Book pages 20-21)" enterkeyhint="done" autocomplete="off">
            <button type="button" class="tpb-btn tpb-btn-red" id="tpbAddTaskBtn">+ افزودن تسک</button>
        </div>

        <div class="tpb-quick-chips" aria-label="تسک‌های پرتکرار">
            <button type="button" class="tpb-qchip" data-q="REV">+ REV</button>
            <button type="button" class="tpb-qchip" data-q="DVD">+ DVD</button>
            <button type="button" class="tpb-qchip" data-q="Transcribe DVD">+ Transcribe DVD</button>
            <button type="button" class="tpb-qchip" data-q="LEC/PIQ">+ LEC/PIQ</button>
            <button type="button" class="tpb-qchip" data-q="DIS">+ DIS</button>
            <button type="button" class="tpb-qchip" data-q="Book pages ">+ Book pages</button>
            <button type="button" class="tpb-qchip" data-q="Workbook ">+ Workbook</button>
            <button type="button" class="tpb-qchip" data-q="Listening">+ Listening</button>
            <button type="button" class="tpb-qchip" data-q="Speaking">+ Speaking</button>
            <button type="button" class="tpb-qchip" data-q="Quiz">+ Quiz</button>
        </div>

        <div class="tpb-task-list" id="tpbTaskList"></div>

        <div class="tpb-stage-foot">
            <button type="button" class="tpb-btn tpb-btn-ghost" id="tpbPrevSessBtn">→ جلسه قبلی</button>
            <span style="font-size:.8rem;color:#94a3b8;font-variant-numeric:tabular-nums;" id="tpbProgressText">جلسه ۱ از ۱۳</span>
            <button type="button" class="tpb-btn tpb-btn-teal" id="tpbNextSessBtn">جلسه بعدی (+ Session 02) ←</button>
        </div>
    </div>

    <!-- Compact Summary of Filled Sessions -->
    <div class="tpb-card" id="tpbSummaryCard" style="display:none;">
        <div class="tpb-sec-title">
            <span>خلاصه جلسات پرشده (برای ویرایش روی هر جلسه کلیک کنید)</span>
            <span id="tpbTotalsLabel" style="font-size:.8rem;color:#6ee7b7;font-variant-numeric:tabular-nums;"></span>
        </div>
        <div class="tpb-summary-grid" id="tpbSummaryGrid"></div>
    </div>

    <!-- Final Submit Bar -->
    <div class="tpb-submit-bar">
        <label class="tpb-apply-check">
            <input type="checkbox" id="tpbApplyNow" checked>
            <span>اعمال فوری روی کلاس‌های فعلی همین لول (که معلم هنوز تیک نزده)</span>
        </label>
        <button type="button" class="tpb-btn tpb-btn-primary" id="tpbSubmitBtn">ثبت نهایی قالب لول</button>
    </div>
</div>

<div class="tpb-modal-bg" id="tpbConfirmModal" role="dialog" aria-modal="true" aria-labelledby="tpbModalTitle">
    <div class="tpb-modal-card">
        <h5 id="tpbModalTitle" style="margin:0 0 8px;font-weight:800;">تایید عملیات</h5>
        <p id="tpbModalBody" style="margin:0 0 18px;font-size:.88rem;color:#cbd5e1;line-height:1.7;"></p>
        <div style="display:flex;gap:10px;justify-content:flex-end;">
            <button type="button" class="tpb-btn tpb-btn-ghost" id="tpbModalCancel">انصراف</button>
            <button type="button" class="tpb-btn tpb-btn-red" id="tpbModalOk">تایید</button>
        </div>
    </div>
</div>
<div class="tpb-toast-wrap" id="tpbToastWrap" aria-live="polite"></div>

<script>
(function () {
    const TOTAL_SESSIONS = 13;
    const LS_KEY = 'gz_tp_builder_draft_v1';
    let savedList = <?= json_encode($saved_templates, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    let currentSession = 1;
    let sessionsData = {}; // { 1: ['task1', ...], ... }

    const levelInput = document.getElementById('tpbLevelInput');
    const taskInput = document.getElementById('tpbTaskInput');
    const stepperEl = document.getElementById('tpbStepper');
    const stageCard = document.getElementById('tpbStageCard');
    const taskListEl = document.getElementById('tpbTaskList');
    const savedListEl = document.getElementById('tpbSavedList');
    const savedCountEl = document.getElementById('tpbSavedCount');
    const summaryCard = document.getElementById('tpbSummaryCard');
    const summaryGrid = document.getElementById('tpbSummaryGrid');
    const totalsLabel = document.getElementById('tpbTotalsLabel');
    const draftHint = document.getElementById('tpbDraftHint');

    function esc(s) {
        return String(s ?? '').replace(/[&<>"']/g, ch => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]));
    }

    function pad2(n) { return String(n).padStart(2, '0'); }

    function showToast(msg, kind) {
        const wrap = document.getElementById('tpbToastWrap');
        if (!wrap) return;
        const el = document.createElement('div');
        el.className = 'tpb-toast' + (kind ? ' ' + kind : '');
        el.textContent = msg;
        wrap.appendChild(el);
        requestAnimationFrame(() => el.classList.add('show'));
        setTimeout(() => {
            el.classList.remove('show');
            setTimeout(() => el.remove(), 220);
        }, 3600);
    }

    function askConfirm(title, body, okLabel) {
        return new Promise(resolve => {
            const bg = document.getElementById('tpbConfirmModal');
            const t = document.getElementById('tpbModalTitle');
            const b = document.getElementById('tpbModalBody');
            const ok = document.getElementById('tpbModalOk');
            const cancel = document.getElementById('tpbModalCancel');
            t.textContent = title || 'تایید';
            b.textContent = body || '';
            ok.textContent = okLabel || 'تایید';
            const done = val => {
                bg.classList.remove('open');
                ok.onclick = null; cancel.onclick = null; bg.onclick = null;
                document.removeEventListener('keydown', onKey);
                resolve(val);
            };
            const onKey = e => { if (e.key === 'Escape') done(false); };
            ok.onclick = () => done(true);
            cancel.onclick = () => done(false);
            bg.onclick = e => { if (e.target === bg) done(false); };
            document.addEventListener('keydown', onKey);
            bg.classList.add('open');
        });
    }

    function saveDraftLocal() {
        try {
            localStorage.setItem(LS_KEY, JSON.stringify({
                level: levelInput.value.trim(),
                currentSession: currentSession,
                sessions: sessionsData,
                ts: Date.now()
            }));
            draftHint.textContent = 'پیش‌نویس خودکار ذخیره شد';
        } catch (e) {}
    }

    function restoreDraftLocal() {
        try {
            const raw = localStorage.getItem(LS_KEY);
            if (!raw) return;
            const d = JSON.parse(raw);
            if (d && typeof d === 'object') {
                if (d.level) levelInput.value = d.level;
                if (d.sessions && typeof d.sessions === 'object') sessionsData = d.sessions;
                if (d.currentSession >= 1 && d.currentSession <= TOTAL_SESSIONS) currentSession = Number(d.currentSession);
                if (totalTasksCount() > 0) {
                    draftHint.textContent = 'پیش‌نویس قبلی بازیابی شد';
                }
            }
        } catch (e) {}
    }

    function tasksFor(sno) {
        const k = String(sno);
        if (!Array.isArray(sessionsData[k])) sessionsData[k] = [];
        return sessionsData[k];
    }

    function totalTasksCount() {
        let sum = 0;
        for (let i = 1; i <= TOTAL_SESSIONS; i++) sum += tasksFor(i).length;
        return sum;
    }

    function renderSavedTemplates() {
        savedCountEl.textContent = savedList.length + ' قالب';
        if (!savedList.length) {
            savedListEl.innerHTML = '<span style="color:#64748b;font-size:.84rem;">هنوز قالب سفارشی ذخیره نشده است. اولین قالب را پایین بسازید!</span>';
            return;
        }
        savedListEl.innerHTML = savedList.map(t => {
            const isCustom = t.source === 'custom';
            const tag = isCustom
                ? '<span style="font-size:.68rem;padding:1px 6px;border-radius:6px;background:rgba(16,185,129,.18);color:#6ee7b7;font-weight:800;">سفارشی</span>'
                : '<span style="font-size:.68rem;padding:1px 6px;border-radius:6px;background:rgba(148,163,184,.16);color:#cbd5e1;font-weight:700;">پیش‌فرض</span>';
            const delBtn = isCustom
                ? `<button type="button" class="tpb-mini-act del js-del-tpl" data-key="${esc(t.level_key)}" data-lvl="${esc(t.display_label)}" title="حذف قالب سفارشی">×</button>`
                : '';
            return `
            <div class="tpb-saved-chip">
                ${tag}
                <strong><bdi dir="ltr">${esc(t.display_label)}</bdi></strong>
                <small>${t.filled_sessions} جلسه · ${t.task_count} تسک</small>
                <button type="button" class="tpb-mini-act js-edit-tpl" data-lvl="${esc(t.display_label)}">ویرایش</button>
                <button type="button" class="tpb-mini-act js-apply-tpl" data-key="${esc(t.level_key)}" data-lvl="${esc(t.display_label)}">اعمال</button>
                ${delBtn}
            </div>`;
        }).join('');

        savedListEl.querySelectorAll('.js-edit-tpl').forEach(btn => {
            btn.addEventListener('click', () => loadTemplateIntoBuilder(btn.getAttribute('data-lvl')));
        });
        savedListEl.querySelectorAll('.js-apply-tpl').forEach(btn => {
            btn.addEventListener('click', async () => {
                const lvl = btn.getAttribute('data-lvl');
                const key = btn.getAttribute('data-key');
                btn.disabled = true;
                try {
                    const r = await fetch('ajax-term-plan-builder.php', {
                        method: 'POST',
                        headers: {'Content-Type': 'application/json'},
                        credentials: 'same-origin',
                        body: JSON.stringify({ action: 'apply_template', level_key: key })
                    });
                    const d = await r.json();
                    showToast(d.message || (d.success ? 'انجام شد' : 'خطا'), d.success ? 'ok' : 'err');
                } catch (e) {
                    showToast('خطا در ارتباط با سرور.', 'err');
                } finally {
                    btn.disabled = false;
                }
            });
        });
        savedListEl.querySelectorAll('.js-del-tpl').forEach(btn => {
            btn.addEventListener('click', async () => {
                const lvl = btn.getAttribute('data-lvl');
                const key = btn.getAttribute('data-key');
                const ok = await askConfirm('حذف قالب لول ' + lvl, 'قالب سفارشی لول «' + lvl + '» حذف شود؟ (کلاس‌های قبلی دست نمی‌خورند.)', 'حذف قالب');
                if (!ok) return;
                try {
                    const r = await fetch('ajax-term-plan-builder.php', {
                        method: 'POST',
                        headers: {'Content-Type': 'application/json'},
                        credentials: 'same-origin',
                        body: JSON.stringify({ action: 'delete_template', level_key: key })
                    });
                    const d = await r.json();
                    if (d.success) {
                        savedList = d.list || [];
                        renderSavedTemplates();
                        showToast(d.message || 'حذف شد.', 'ok');
                    } else {
                        showToast(d.message || 'خطا در حذف', 'err');
                    }
                } catch (e) {
                    showToast('خطا در ارتباط با سرور.', 'err');
                }
            });
        });
    }

    function renderStepper() {
        let html = '';
        for (let i = 1; i <= TOTAL_SESSIONS; i++) {
            const cnt = tasksFor(i).length;
            const cls = ['tpb-step-pill'];
            if (cnt > 0) cls.push('has-tasks');
            if (i === currentSession) cls.push('active');
            html += `<button type="button" class="${cls.join(' ')}" data-s="${i}" role="tab" aria-selected="${i === currentSession}">
                <span class="num">${pad2(i)}</span>
                <span class="cnt">${cnt > 0 ? (cnt + ' تسک') : '—'}</span>
            </button>`;
        }
        stepperEl.innerHTML = html;
        stepperEl.querySelectorAll('.tpb-step-pill').forEach(p => {
            p.addEventListener('click', () => goToSession(Number(p.getAttribute('data-s'))));
        });
    }

    function renderStage(animate) {
        if (animate) {
            stageCard.classList.add('is-entering');
            requestAnimationFrame(() => stageCard.classList.remove('is-entering'));
        }
        document.getElementById('tpbSessionBadge').textContent = 'Session ' + pad2(currentSession);
        document.getElementById('tpbSessionTitle').textContent = 'تسک‌های جلسه ' + currentSession;
        document.getElementById('tpbProgressText').textContent = 'جلسه ' + currentSession + ' از ' + TOTAL_SESSIONS;

        const prevBtn = document.getElementById('tpbPrevSessBtn');
        const nextBtn = document.getElementById('tpbNextSessBtn');
        const copyPrevBtn = document.getElementById('tpbCopyPrevBtn');
        prevBtn.disabled = currentSession <= 1;
        if (currentSession < TOTAL_SESSIONS) {
            nextBtn.disabled = false;
            nextBtn.textContent = 'جلسه بعدی (+ Session ' + pad2(currentSession + 1) + ') ←';
        } else {
            nextBtn.disabled = true;
            nextBtn.textContent = 'پایان جلسات (جلسه ۱۳)';
        }
        copyPrevBtn.style.display = (currentSession > 1 && tasksFor(currentSession - 1).length > 0) ? '' : 'none';

        const list = tasksFor(currentSession);
        if (!list.length) {
            taskListEl.innerHTML = '<div class="tpb-task-empty">هنوز تسکی برای جلسه ' + currentSession + ' وارد نشده — بالا بنویسید و Enter بزنید یا از چیپ‌های سریع انتخاب کنید.</div>';
        } else {
            taskListEl.innerHTML = list.map((t, idx) => `
                <div class="tpb-task-item">
                    <span class="tpb-task-idx">${idx + 1}</span>
                    <input type="text" class="tpb-task-edit" data-idx="${idx}" value="${esc(t)}">
                    <button type="button" class="tpb-task-del" data-idx="${idx}" aria-label="حذف">×</button>
                </div>
            `).join('');
            taskListEl.querySelectorAll('.tpb-task-edit').forEach(inp => {
                inp.addEventListener('input', () => {
                    const idx = Number(inp.getAttribute('data-idx'));
                    tasksFor(currentSession)[idx] = inp.value;
                    saveDraftLocal();
                    renderSummary();
                });
            });
            taskListEl.querySelectorAll('.tpb-task-del').forEach(btn => {
                btn.addEventListener('click', () => {
                    const idx = Number(btn.getAttribute('data-idx'));
                    tasksFor(currentSession).splice(idx, 1);
                    saveDraftLocal();
                    renderAll(false);
                });
            });
        }
    }

    function renderSummary() {
        let filled = 0;
        let total = 0;
        let html = '';
        for (let i = 1; i <= TOTAL_SESSIONS; i++) {
            const list = tasksFor(i).filter(t => String(t || '').trim() !== '');
            if (!list.length) continue;
            filled++;
            total += list.length;
            const preview = list.slice(0, 3).map(t => '<li>• ' + esc(t) + '</li>').join('') + (list.length > 3 ? ('<li style="color:#94a3b8;">+ ' + (list.length - 3) + ' مورد دیگر</li>') : '');
            html += `<button type="button" class="tpb-mini-card ${i === currentSession ? 'is-cur' : ''}" data-s="${i}">
                <div class="tpb-mini-card-head">
                    <span>Session ${pad2(i)}</span>
                    <span style="color:#6ee7b7;">${list.length} تسک</span>
                </div>
                <ul>${preview}</ul>
            </button>`;
        }
        summaryCard.style.display = filled > 0 ? '' : 'none';
        totalsLabel.textContent = filled + ' جلسه پرشده · ' + total + ' تسک کل';
        summaryGrid.innerHTML = html;
        summaryGrid.querySelectorAll('.tpb-mini-card').forEach(c => {
            c.addEventListener('click', () => {
                goToSession(Number(c.getAttribute('data-s')));
                stageCard.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            });
        });
    }

    function renderAll(animateStage) {
        renderStepper();
        renderStage(animateStage);
        renderSummary();
    }

    function goToSession(n) {
        currentSession = Math.min(TOTAL_SESSIONS, Math.max(1, n));
        saveDraftLocal();
        renderAll(true);
        taskInput.focus();
    }

    function addTaskFromInput() {
        const val = taskInput.value.trim();
        if (!val) return;
        tasksFor(currentSession).push(val);
        taskInput.value = '';
        saveDraftLocal();
        renderAll(false);
        taskInput.focus();
    }

    async function loadTemplateIntoBuilder(lvl) {
        lvl = String(lvl || '').trim();
        if (!lvl) {
            showToast('اول نام لول را وارد کنید.', 'err');
            levelInput.focus();
            return;
        }
        try {
            const r = await fetch('ajax-term-plan-builder.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                credentials: 'same-origin',
                body: JSON.stringify({ action: 'load_template', level: lvl })
            });
            const d = await r.json();
            if (!d.success) {
                showToast(d.message || 'خطا در بارگذاری', 'err');
                return;
            }
            if (!d.found) {
                showToast('برای «' + lvl + '» هنوز قالبی ثبت نشده است؛ می‌توانید از جلسه ۱ بسازید.', 'err');
                return;
            }
            levelInput.value = d.display_label || lvl;
            sessionsData = {};
            Object.keys(d.sessions || {}).forEach(k => {
                sessionsData[String(k)] = Array.isArray(d.sessions[k]) ? d.sessions[k].slice() : [];
            });
            currentSession = 1;
            saveDraftLocal();
            renderAll(true);
            showToast('قالب «' + levelInput.value + '» برای ویرایش بارگذاری شد.', 'ok');
        } catch (e) {
            showToast('خطا در ارتباط با سرور.', 'err');
        }
    }

    document.getElementById('tpbAddTaskBtn').addEventListener('click', addTaskFromInput);
    taskInput.addEventListener('keydown', e => {
        if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) {
            e.preventDefault();
            if (taskInput.value.trim()) addTaskFromInput();
            if (currentSession < TOTAL_SESSIONS) goToSession(currentSession + 1);
            return;
        }
        if (e.key === 'Enter') {
            e.preventDefault();
            addTaskFromInput();
        }
    });

    document.querySelectorAll('.tpb-qchip').forEach(chip => {
        chip.addEventListener('click', () => {
            const q = chip.getAttribute('data-q') || '';
            if (q.endsWith(' ')) {
                taskInput.value = q;
                taskInput.focus();
            } else {
                tasksFor(currentSession).push(q);
                saveDraftLocal();
                renderAll(false);
                taskInput.focus();
            }
        });
    });

    document.getElementById('tpbPrevSessBtn').addEventListener('click', () => {
        if (currentSession > 1) goToSession(currentSession - 1);
    });
    document.getElementById('tpbNextSessBtn').addEventListener('click', () => {
        if (taskInput.value.trim()) addTaskFromInput();
        if (currentSession < TOTAL_SESSIONS) goToSession(currentSession + 1);
    });
    document.getElementById('tpbCopyPrevBtn').addEventListener('click', () => {
        if (currentSession <= 1) return;
        const prev = tasksFor(currentSession - 1);
        if (!prev.length) return;
        sessionsData[String(currentSession)] = prev.slice();
        saveDraftLocal();
        renderAll(false);
        showToast('تسک‌های جلسه ' + (currentSession - 1) + ' کپی شدند.', 'ok');
    });

    levelInput.addEventListener('input', saveDraftLocal);
    document.getElementById('tpbLoadExistingBtn').addEventListener('click', () => loadTemplateIntoBuilder(levelInput.value));
    document.getElementById('tpbResetBtn').addEventListener('click', async () => {
        if (totalTasksCount() > 0) {
            const ok = await askConfirm('شروع قالب جدید؟', 'پیش‌نویس فعلی صفحه پاک می‌شود تا یک لول تازه را از جلسه ۱ شروع کنید.', 'پاک کردن و شروع تازه');
            if (!ok) return;
        }
        levelInput.value = '';
        sessionsData = {};
        currentSession = 1;
        try { localStorage.removeItem(LS_KEY); } catch (e) {}
        draftHint.textContent = '';
        renderAll(true);
        levelInput.focus();
    });

    document.getElementById('tpbSubmitBtn').addEventListener('click', async () => {
        if (taskInput.value.trim()) addTaskFromInput();
        const lvl = levelInput.value.trim();
        if (!lvl) {
            showToast('لطفاً نام لول را وارد کنید (مثلاً B1 یا FCE 2).', 'err');
            levelInput.focus();
            return;
        }
        if (totalTasksCount() === 0) {
            showToast('حداقل یک تسک در یکی از جلسات اضافه کنید.', 'err');
            taskInput.focus();
            return;
        }
        const submitBtn = document.getElementById('tpbSubmitBtn');
        submitBtn.disabled = true;
        submitBtn.textContent = 'در حال ثبت قالب...';
        try {
            const r = await fetch('ajax-term-plan-builder.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                credentials: 'same-origin',
                body: JSON.stringify({
                    action: 'save_template',
                    display_label: lvl,
                    sessions: sessionsData,
                    apply_now: document.getElementById('tpbApplyNow').checked ? 1 : 0
                })
            });
            const d = await r.json();
            if (!d.success) {
                showToast(d.message || 'ذخیره ناموفق بود.', 'err');
                return;
            }
            savedList = d.list || savedList;
            renderSavedTemplates();
            try { localStorage.removeItem(LS_KEY); } catch (e) {}
            draftHint.textContent = 'ذخیره شد ✓';
            showToast(d.message || 'قالب ذخیره شد.', 'ok');
        } catch (e) {
            showToast('خطا در ارتباط با سرور.', 'err');
        } finally {
            submitBtn.disabled = false;
            submitBtn.textContent = 'ثبت نهایی قالب لول';
        }
    });

    restoreDraftLocal();
    renderSavedTemplates();
    renderAll(false);
})();
</script>
<?php require_once 'layout-end.php'; ?>
