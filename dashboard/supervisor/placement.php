<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);

require_once '../../includes/auth.php';
require_once '../../includes/db.php';
require_once '../../includes/terms.php';
require_once '../../includes/year-program.php';
require_once '../../includes/placement.php';
require_role('supervisor');

$current_page = 'placement.php';
$title = 'کلاس‌بندی';

term_ensure_schema($pdo);
term_promote_due($pdo);
placement_ensure_schema($pdo);

$open_terms = term_open_rows($pdo);
$teaching_term = term_pick_teaching($open_terms);
$upcoming_term = term_pick_upcoming($open_terms);

$visible_terms = [];
if ($teaching_term) {
    $visible_terms[] = $teaching_term;
}
if ($upcoming_term && (!$teaching_term || (int)$upcoming_term['id'] !== (int)$teaching_term['id'])) {
    $visible_terms[] = $upcoming_term;
}

$requested_term = (int)($_GET['term_id'] ?? 0);
$active_term = null;
foreach ($visible_terms as $term) {
    if ((int)$term['id'] === $requested_term) {
        $active_term = $term;
        break;
    }
}
if (!$active_term) {
    $active_term = $teaching_term ?: ($upcoming_term ?: null);
}

$teachers = placement_teacher_rows($pdo);
$interviewers = placement_staff_rows($pdo);
$students_catalog = placement_student_catalog($pdo);
$level_names = placement_level_names();
$classes = $active_term ? placement_load_term_classes($pdo, (int)$active_term['id']) : [];
$previous_payload = $active_term ? placement_previous_term_payload($pdo, $active_term) : ['term_id' => 0, 'title' => '', 'classes' => []];
$initial_draft = $active_term ? placement_load_draft($pdo, (int)$active_term['id'], (int)($_SESSION['user_id'] ?? 0)) : null;
$active_term_title = $active_term ? (function_exists('term_english_title') ? term_english_title($active_term['title'] ?? '') : (string)($active_term['title'] ?? '')) : '';

function placement_h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function placement_type_label($type) {
    $type = strtolower(trim((string)$type));
    if ($type === 'online') {
        return ['online', 'آنلاین', 'type-online'];
    }
    if ($type === 'private') {
        return ['private', 'خصوصی', 'type-private'];
    }
    return ['offline', 'حضوری', 'type-inperson'];
}

function placement_day_label($type) {
    $type = strtolower(trim((string)$type));
    if ($type === 'odd') {
        return ['odd', 'روزهای فرد', 'day-odd'];
    }
    return ['even', 'روزهای زوج', 'day-even'];
}

$page_styles = ['../../assets/css/jalalidatepicker.min.css'];
require_once 'layout.php';
?>


<script type="text/javascript" src="../../assets/js/jalalidatepicker.min.js"></script>

<style>
    :root { --plc-ease-out: cubic-bezier(0.23, 1, 0.32, 1); }
    .plc-header { display:flex; justify-content:space-between; align-items:flex-start; gap:16px; flex-wrap:wrap; margin-bottom:22px; padding-bottom:18px; border-bottom:1px solid rgba(255,255,255,.1); }
    .plc-header h1 { font-size:1.8rem; font-weight:900; margin:0 0 6px; font-family:'YekanBakhFaNum', Tahoma, Arial, sans-serif; display:flex; align-items:center; gap:10px; }
    .plc-header h1 span { color:#e94560; }
    .plc-header p { color:#94a3b8; font-size:.9rem; margin:0; max-width:46rem; }
    .plc-actions { display:flex; gap:10px; flex-wrap:wrap; }
    .plc-btn { border:none; border-radius:10px; padding:9px 16px; font-weight:700; cursor:pointer; font-size:.85rem; text-decoration:none; display:inline-flex; align-items:center; gap:8px; touch-action:manipulation; user-select:none; transition:transform 140ms var(--plc-ease-out), background-color 160ms var(--plc-ease-out), border-color 160ms var(--plc-ease-out), opacity 160ms var(--plc-ease-out); }
    .plc-btn:active { transform:scale(0.97); }
    .plc-btn-primary { background:#e94560; color:#fff; }
    .plc-btn-ghost { background:rgba(255,255,255,.06); color:#fff; border:1px solid rgba(255,255,255,.12); }
    .plc-btn-saveall { background:#2ecc71; color:#0b1b12; }
    .plc-btn-danger-ghost { background:rgba(239,68,68,.12); color:#fca5a5; border:1px solid rgba(239,68,68,.32); }
    .plc-btn:disabled { opacity:.55; cursor:not-allowed; transform:none; }
    @media (hover: hover) and (pointer: fine) {
        .plc-btn:hover:not(:disabled) { transform:translateY(-1px); }
    }
    .plc-source { font-size:.78rem; color:#f3c6ce; background:rgba(233,69,96,.12); border:1px dashed rgba(233,69,96,.35); border-radius:10px; padding:8px 10px; }
    .plc-toolbar-actions { display:flex; gap:8px; flex-wrap:wrap; align-items:center; }
    .plc-tabs { display:flex; gap:10px; flex-wrap:wrap; margin-bottom:16px; }
    .plc-tab { background:rgba(0,0,0,.28); color:#94a3b8; border:1px solid rgba(255,255,255,.1); padding:10px 16px; border-radius:12px; text-decoration:none; font-weight:700; transition:background-color 160ms var(--plc-ease-out), border-color 160ms var(--plc-ease-out), color 160ms var(--plc-ease-out); }
    .plc-tab.active { background:#e94560; color:#fff; border-color:#e94560; }
    .plc-tab small { display:block; font-weight:500; opacity:.85; margin-top:2px; }
    .plc-toolbar { background:rgba(15,23,42,.62); border:1px solid rgba(255,255,255,.09); box-shadow:inset 0 1px 0 rgba(255,255,255,.07); padding:14px 16px; border-radius:16px; margin-bottom:12px; display:flex; flex-direction:column; gap:12px; }
    .plc-toolbar-row { display:flex; gap:10px; align-items:center; flex-wrap:wrap; }
    .plc-search-box { position:relative; flex:1 1 240px; min-width:200px; }
    .plc-search { width:100%; background:rgba(0,0,0,.35); border:1px solid rgba(255,255,255,.12); color:#fff; padding:9px 36px 9px 12px; border-radius:10px; font-size:.88rem; min-height:42px; outline:none; transition:border-color 160ms var(--plc-ease-out), box-shadow 160ms var(--plc-ease-out); }
    .plc-search:focus { border-color:#e94560; box-shadow:0 0 0 3px rgba(233,69,96,.18); }
    .plc-search-icon { position:absolute; right:11px; top:50%; transform:translateY(-50%); color:#94a3b8; pointer-events:none; display:flex; }
    .plc-filter-select { background:rgba(0,0,0,.35); border:1px solid rgba(255,255,255,.12); color:#f1f5f9; padding:8px 12px; border-radius:10px; font-size:.84rem; min-height:42px; min-width:132px; outline:none; cursor:pointer; transition:border-color 160ms var(--plc-ease-out); }
    .plc-filter-select:focus { border-color:#e94560; }
    .plc-count-pill { background:rgba(255,255,255,.07); border:1px solid rgba(255,255,255,.1); color:#cbd5e1; padding:6px 12px; border-radius:999px; font-size:.8rem; font-weight:700; font-variant-numeric:tabular-nums; white-space:nowrap; }
    .plc-time-chips { display:flex; align-items:center; gap:7px; overflow-x:auto; padding:10px 14px; background:rgba(15,23,42,.52); border:1px solid rgba(255,255,255,.07); border-radius:14px; margin-bottom:14px; scrollbar-width:none; -webkit-overflow-scrolling:touch; }
    .plc-time-chips::-webkit-scrollbar { display:none; }
    .plc-time-label { font-size:.8rem; font-weight:700; color:#94a3b8; white-space:nowrap; margin-inline-end:4px; }
    .plc-time-chip { flex:0 0 auto; background:rgba(255,255,255,.06); border:1px solid rgba(255,255,255,.1); color:#cbd5e1; padding:6px 12px; border-radius:999px; font-size:.78rem; font-weight:700; cursor:pointer; touch-action:manipulation; user-select:none; font-variant-numeric:tabular-nums; transition:transform 130ms var(--plc-ease-out), background-color 150ms var(--plc-ease-out), border-color 150ms var(--plc-ease-out), color 150ms var(--plc-ease-out); }
    .plc-time-chip:active { transform:scale(0.96); }
    .plc-time-chip.active { background:#e94560; border-color:#e94560; color:#fff; }
    .plc-draft-bar { display:none; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; background:rgba(245,158,11,.11); border:1px solid rgba(245,158,11,.36); border-radius:14px; padding:12px 16px; margin-bottom:16px; }
    .plc-draft-bar.show { display:flex; }
    .plc-draft-info { display:flex; align-items:center; gap:10px; flex-wrap:wrap; font-size:.86rem; color:#fde68a; font-weight:700; }
    .plc-draft-dot { width:9px; height:9px; border-radius:999px; background:#f59e0b; flex-shrink:0; }
    .plc-draft-dot.synced { background:#34d399; }
    .plc-draft-sub { font-size:.78rem; color:#fcd34d; opacity:.88; font-weight:500; font-variant-numeric:tabular-nums; }
    .plc-cards { display:grid; grid-template-columns:repeat(auto-fill, minmax(min(100%, 360px), 1fr)); gap:22px; }
    .plc-card { background:rgba(14,14,22,.72); border-radius:20px; padding:22px; box-shadow:0 8px 32px rgba(0,0,0,.5); border:1px solid rgba(127,29,29,.32); display:flex; flex-direction:column; gap:16px; backdrop-filter:blur(24px); transition:border-color 180ms var(--plc-ease-out), box-shadow 180ms var(--plc-ease-out); }
    .plc-card.is-new { border-color:rgba(233,69,96,.55); box-shadow:0 10px 30px rgba(233,69,96,.12); }
    .plc-card.is-dirty:not(.is-new) { border-color:rgba(245,158,11,.55); box-shadow:0 10px 28px rgba(245,158,11,.12); }
    .draft-badge { background:rgba(245,158,11,.2); color:#fcd34d; border:1px solid rgba(245,158,11,.45); white-space:nowrap; display:inline-flex; align-items:center; height:26px; padding:0 10px; border-radius:8px; font-size:.73rem; font-weight:800; }
    .plc-card-head { display:flex; justify-content:space-between; gap:12px; align-items:flex-start; border-bottom:1px solid rgba(255,255,255,.06); padding-bottom:14px; }
    .plc-level-wrap { flex:1; min-width:0; }
    .plc-title { width:100%; background:transparent; border:none; border-bottom:1px solid rgba(255,255,255,.15); color:#fff; font-family:'YekanBakhFaNum', Tahoma, Arial, sans-serif; font-size:1.15rem; font-weight:900; padding:2px 0; outline:none; }
    .plc-title:focus { border-color:#e94560; }
    .plc-badges { display:flex; gap:6px; flex-wrap:wrap; justify-content:flex-end; align-items:center; }
    .plc-x { background:rgba(233,69,96,.15); border:1px solid rgba(233,69,96,.35); color:#e94560; width:28px; height:28px; border-radius:8px; cursor:pointer; font-size:1.05rem; line-height:1; }
    .plc-discard { background:transparent; border:1px solid rgba(233,69,96,.45); color:#e94560; border-radius:10px; padding:10px 14px; font-weight:700; cursor:pointer; }
    .type-badge, .day-badge { white-space:nowrap; display:inline-flex; align-items:center; height:26px; padding:0 10px; border-radius:8px; font-size:.75rem; font-weight:700; }
    .type-online { background:rgba(46,204,113,.2); color:#2ecc71; border:1px solid #2ecc71; }
    .type-inperson { background:rgba(142,142,147,.2); color:#ccc; border:1px solid #8e8e93; }
    .type-private { background:rgba(155,89,182,.2); color:#9b59b6; border:1px solid #9b59b6; }
    .day-even { background:rgba(52,152,219,.15); color:#3498db; border:1px solid rgba(52,152,219,.3); }
    .day-odd { background:rgba(155,89,182,.15); color:#9b59b6; border:1px solid rgba(155,89,182,.3); }
    .offcal-badge { background:rgba(233,69,96,.2); color:#ff6b81; border:1px solid rgba(233,69,96,.4); white-space:nowrap; display:inline-flex; align-items:center; height:26px; padding:0 10px; border-radius:8px; font-size:.75rem; font-weight:700; }
    .plc-offcal-section { background:rgba(233,69,96,.06); border:1px solid rgba(233,69,96,.25); border-radius:14px; padding:14px; margin-top:6px; display:flex; flex-direction:column; gap:12px; }
    .plc-offcal-check { display:flex; align-items:flex-start; gap:10px; color:#fecdd3; font-size:.9rem; font-weight:700; cursor:pointer; user-select:none; line-height:1.45; }
    .plc-offcal-check input { width:18px; height:18px; margin-top:2px; flex-shrink:0; accent-color:#e94560; }
    .plc-offcal-check small { display:block; font-weight:500; color:#fda4af; font-size:.78rem; margin-top:2px; }
    .plc-offcal-details { display:flex; flex-direction:column; gap:12px; }
    .plc-offcal-grid { display:grid; grid-template-columns:1fr 1fr; gap:10px; }
    .plc-day-pills { display:grid; grid-template-columns:repeat(3, 1fr); gap:8px; }
    .plc-day-pill { cursor:pointer; display:inline-flex; align-items:center; justify-content:center; gap:6px; background:rgba(255,255,255,.06); padding:8px 6px; border-radius:10px; font-size:.82rem; border:1px solid rgba(255,255,255,.1); user-select:none; color:#cbd5e1; transition:background-color 150ms var(--plc-ease-out), border-color 150ms var(--plc-ease-out), color 150ms var(--plc-ease-out), transform 120ms var(--plc-ease-out); box-sizing:border-box; min-height:38px; touch-action:manipulation; }
    .plc-day-pill:active { transform:scale(0.96); }
    .plc-day-pill:hover { background:rgba(233,69,96,.15); border-color:rgba(233,69,96,.35); }
    .plc-day-pill input { accent-color:#e94560; margin:0; cursor:pointer; width:16px; height:16px; }
    .plc-day-pill.active { background:rgba(233,69,96,.25); border-color:#e94560; color:#fff; font-weight:700; }
    .plc-label { font-size:.8rem; color:#8e8e93; margin-bottom:8px; font-weight:700; display:flex; align-items:center; gap:6px; min-height:18px; white-space:nowrap; }
    .plc-input, .plc-select { width:100%; background:rgba(0,0,0,.3); border:1px solid rgba(255,255,255,.1); color:#fff; padding:8px 12px; border-radius:8px; font-size:.85rem; outline:none; height:42px; min-height:42px; box-sizing:border-box; }
    .plc-input[type="number"] { direction:ltr; text-align:center; font-weight:700; font-variant-numeric:tabular-nums; }
    .plc-input:focus, .plc-select:focus { border-color:#e94560; }
    .plc-input[type="time"] {
        color-scheme: dark;
        direction: ltr;
        min-height: 42px;
        cursor: pointer;
        font-variant-numeric: tabular-nums;
    }
    .plc-input[type="time"]::-webkit-calendar-picker-indicator {
        opacity: 1;
        display: block;
        cursor: pointer;
        filter: invert(1);
        width: 1.15rem;
        height: 1.15rem;
    }
    .plc-grid { display:grid; grid-template-columns:1fr 1fr; gap:10px; }
    .plc-search-wrap { position:relative; }
    .plc-hits { position:absolute; right:0; left:0; top:calc(100% + 4px); background:rgba(15,15,24,.96); border:1px solid rgba(239,68,68,.3); border-radius:16px; max-height:220px; overflow:auto; z-index:20; display:none; }
    .plc-hits.open { display:block; }
    .plc-hit { padding:8px 12px; cursor:pointer; display:flex; justify-content:space-between; gap:8px; font-size:.82rem; }
    .plc-hit:hover { background:rgba(233,69,96,.18); }
    .plc-chips { display:flex; flex-wrap:wrap; gap:8px; min-height:34px; }
    .plc-chip { background:rgba(255,255,255,.05); color:#fff; padding:6px 10px; border-radius:20px; font-size:.8rem; border:1px solid rgba(255,255,255,.1); display:inline-flex; align-items:center; gap:8px; }
    .plc-chip button { background:none; border:none; color:#e94560; cursor:pointer; font-size:1rem; line-height:1; padding:0; }
    .plc-empty-chip { color:#666; border-color:transparent; }
    .interview-box { background:rgba(0,0,0,.2); padding:14px; border-radius:12px; border:1px solid rgba(255,255,255,.05); display:flex; flex-direction:column; gap:10px; }
    .plc-foot { display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; }
    .plc-foot-actions { display:flex; gap:8px; flex-wrap:wrap; }
    .plc-save { background:#2ecc71; color:#0b1b12; border:none; border-radius:10px; padding:10px 14px; font-weight:800; cursor:pointer; }
    .plc-save:disabled { opacity:.6; cursor:wait; }
    .plc-delete { background:transparent; border:1px solid rgba(233,69,96,.45); color:#e94560; border-radius:10px; padding:10px 14px; font-weight:700; cursor:pointer; }
    .plc-delete:disabled { opacity:.6; cursor:wait; }
    .plc-alocom { font-size:.82rem; padding:10px 12px; border-radius:10px; border:1px dashed rgba(46,204,113,.35); color:#8e8e93; }
    .plc-alocom a { color:#2ecc71; font-weight:700; }
    .plc-alocom.ready { border-style:solid; color:#2ecc71; background:rgba(46,204,113,.08); }
    .plc-alocom.pending { border-color:rgba(233,69,96,.35); color:#e8c4cc; }
    .plc-alocom.err { border-color:#e94560; color:#e94560; }
    .plc-alocom-check { display:flex; align-items:flex-start; gap:10px; margin-bottom:8px; color:#e2e8f0; font-size:.9rem; font-weight:700; cursor:pointer; user-select:none; line-height:1.45; }
    .plc-alocom-check input { width:18px; height:18px; margin-top:2px; flex-shrink:0; accent-color:#9b59b6; }
    .plc-alocom-check small { display:block; font-weight:500; color:#94a3b8; font-size:.78rem; margin-top:2px; }
    .plc-alocom-inperson { display:flex; flex-direction:column; gap:8px; margin-bottom:8px; }
    .plc-alocom-hint { margin:0; font-size:.8rem; line-height:1.55; color:#94a3b8; font-weight:500; }
    .plc-alocom-btn { background:#1f6f4a; color:#f4fff8; border:none; border-radius:10px; padding:10px 14px; font-weight:800; cursor:pointer; }
    .plc-alocom-btn:disabled { opacity:.6; cursor:wait; }
    .plc-status { font-size:.8rem; min-height:1.1em; color:#8e8e93; }
    .plc-status.ok { color:#2ecc71; }
    .plc-status.err { color:#e94560; }
    .plc-empty { background:rgba(14,14,22,.72); border-radius:20px; padding:48px 24px; text-align:center; border:1px dashed rgba(127,29,29,.35); color:#94a3b8; grid-column:1 / -1; }
    .plc-empty h3 { color:#fff; margin-bottom:8px; }
    /* Custom Modal (interruptible CSS transition) & Sonner Toast */
    .plc-modal-backdrop { position:fixed; inset:0; z-index:9900; background:rgba(6,8,16,.72); backdrop-filter:blur(6px); display:flex; align-items:center; justify-content:center; padding:16px; opacity:0; pointer-events:none; transition:opacity 200ms var(--plc-ease-out); }
    .plc-modal-backdrop.open { opacity:1; pointer-events:auto; }
    .plc-modal-box { width:100%; max-width:420px; background:#0f172a; border:1px solid rgba(255,255,255,.12); box-shadow:0 24px 60px rgba(0,0,0,.6), inset 0 1px 0 rgba(255,255,255,.08); border-radius:18px; padding:22px 20px; transform:scale(0.95); opacity:0; transition:transform 200ms var(--plc-ease-out), opacity 200ms var(--plc-ease-out); }
    .plc-modal-backdrop.open .plc-modal-box { transform:scale(1); opacity:1; }
    .plc-modal-title { font-size:1.05rem; font-weight:800; color:#f8fafc; margin-bottom:8px; }
    .plc-modal-body { font-size:.88rem; color:#cbd5e1; line-height:1.7; margin-bottom:18px; white-space:pre-line; }
    .plc-modal-actions { display:flex; gap:10px; justify-content:flex-end; }
    .plc-toast-wrap { position:fixed; bottom:20px; left:20px; z-index:9950; display:flex; flex-direction:column; gap:8px; max-width:360px; pointer-events:none; }
    .plc-toast { pointer-events:auto; background:#0f172a; color:#f8fafc; border:1px solid rgba(255,255,255,.14); border-radius:12px; padding:11px 14px; font-size:.84rem; font-weight:700; box-shadow:0 14px 36px rgba(0,0,0,.5); opacity:0; transform:translateY(8px) scale(0.97); transition:opacity 200ms var(--plc-ease-out), transform 200ms var(--plc-ease-out); }
    .plc-toast.show { opacity:1; transform:translateY(0) scale(1); }
    .plc-toast.ok { border-color:rgba(16,185,129,.45); background:#0c231c; color:#a7f3d0; }
    .plc-toast.err { border-color:rgba(239,68,68,.45); background:#2a1219; color:#fecaca; }
    jdp-container { z-index:9999 !important; }
    @media (max-width: 700px) {
        .plc-grid, .plc-offcal-grid { grid-template-columns:1fr; }
        .plc-day-pills { grid-template-columns:repeat(3, minmax(0, 1fr)); }
        .plc-cards { grid-template-columns:1fr; }
        .plc-header { flex-direction:column; align-items:stretch; }
        .plc-header h1 { font-size:1.35rem; word-break:break-word; }
        .plc-header p { max-width:100%; }
        .plc-search-box, .plc-filter-select { width:100%; min-width:0; }
        .plc-input, .plc-select, .plc-search, .plc-filter-select { font-size:16px !important; }
        .plc-card, .plc-toolbar, .plc-tabs, .plc-time-chips, .plc-draft-bar { min-width:0; max-width:100%; }
        .plc-actions { width:100%; }
        .plc-btn { flex:1; justify-content:center; }
        .plc-toast-wrap { left:12px; right:12px; bottom:14px; max-width:none; }
    }
    @media (prefers-reduced-motion: reduce) {
        .plc-btn, .plc-day-pill, .plc-time-chip, .plc-modal-backdrop, .plc-modal-box, .plc-toast { transition:none !important; }
    }
</style>

<div class="plc-header">
    <div>
        <h1><span>Class</span> کلاس‌بندی</h1>
        <p>برای هر کلاس یک کارت: زبان‌آموزان، مدرس، تاریخ و ساعت مصاحبه، مصاحبه‌گر. بالای کارت لول است (مثل FCE 2). کلاس آنلاین اتاق الوکام را خودش می‌سازد و ورود دانش‌آموز تا تسویه شهریه بسته است. کلاس حضوری دکمهٔ ساخت رویداد آنلاین دارد برای روزهایی که آموزشگاه تشکیل نمی‌شود؛ ورود آن رویداد همیشه باز است و به پرداخت وصل نیست. کلاس خصوصی با تیک، اتاق جدا می‌سازد. حذف کلاس، رویداد الوکام همان کلاس را هم پاک می‌کند. برای ترم جدید می‌توانید کلاس‌های ترم قبل را لود کنید، تغییر بدهید و ذخیره کنید. ایمپورت اکسل ترم همچنان از صفحهٔ Terms کار می‌کند.</p>
    </div>
    <div class="plc-actions">
        <a class="plc-btn plc-btn-ghost" href="terms.php">Terms و اکسل</a>
        <a class="plc-btn plc-btn-ghost" href="eas.php">EAS</a>
        <button type="button" class="plc-btn plc-btn-primary" onclick="addNewCard()">+ کلاس تازه</button>
    </div>
</div>

<?php if (!$visible_terms): ?>
    <div class="plc-empty">
        <h3>ترم جاری یا بعدی پیدا نشد</h3>
        <p>اول از صفحهٔ Terms یک ترم بسازید یا تقویم را وارد کنید.</p>
        <a class="plc-btn plc-btn-primary" href="terms.php">رفتن به Terms</a>
    </div>
<?php else: ?>
    <div class="plc-tabs">
        <?php foreach ($visible_terms as $term):
            $is_active = $active_term && (int)$term['id'] === (int)$active_term['id'];
            $kind = term_row_is_upcoming($term) ? 'ثبت‌نام / ترم بعد' : 'در حال تدریس';
            $range = htmlspecialchars(term_display_date($term['starts_on'] ?? '') . ' تا ' . term_display_date($term['ends_on'] ?? ''), ENT_QUOTES, 'UTF-8');
        ?>
            <a class="plc-tab <?= $is_active ? 'active' : '' ?>" href="placement.php?term_id=<?= (int)$term['id'] ?>">
                <?= placement_h(term_english_title($term['title'])) ?>
                <small><?= placement_h($kind) ?> · <?= $range ?></small>
            </a>
        <?php endforeach; ?>
    </div>

    <div class="plc-toolbar">
        <div class="plc-toolbar-row">
            <div class="plc-search-box">
                <span class="plc-search-icon" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                </span>
                <input class="plc-search" id="classSearch" type="search" placeholder="جستجو در لول، مدرس، نام یا شماره پرونده زبان‌آموز..." oninput="filterCards()">
            </div>
            <select class="plc-filter-select" id="plcTeacherFilter" onchange="filterCards()" aria-label="فیلتر مدرس">
                <option value="all">همه مدرسین</option>
            </select>
            <select class="plc-filter-select" id="plcDayFilter" onchange="filterCards()" aria-label="فیلتر روز برگزاری">
                <option value="all">همه روزها</option>
                <option value="even">روزهای زوج</option>
                <option value="odd">روزهای فرد</option>
                <option value="offcal">آف‌کلندر</option>
            </select>
            <select class="plc-filter-select" id="plcTypeFilter" onchange="filterCards()" aria-label="فیلتر نوع کلاس">
                <option value="all">همه انواع</option>
                <option value="online">آنلاین</option>
                <option value="offline">حضوری</option>
                <option value="private">خصوصی</option>
            </select>
            <select class="plc-filter-select" id="plcStateFilter" onchange="filterCards()" aria-label="فیلتر وضعیت پیش‌نویس">
                <option value="all">همه وضعیت‌ها</option>
                <option value="pending">فقط پیش‌نویس / ویرایش‌شده</option>
                <option value="saved">فقط ثبت‌شده</option>
            </select>
        </div>
        <div class="plc-toolbar-row" style="justify-content:space-between;">
            <div class="plc-toolbar-actions">
                <button type="button" class="plc-btn plc-btn-ghost" id="loadPrevBtn" onclick="loadPreviousClasses()" <?= empty($previous_payload['classes']) ? 'disabled' : '' ?>>
                    لود کلاس‌های ترم قبل<?= !empty($previous_payload['title']) ? ' (' . placement_h($previous_payload['title']) . ')' : '' ?>
                </button>
                <button type="button" class="plc-btn plc-btn-saveall" id="saveAllNewBtn" onclick="saveAllPendingCards()" style="display:none">تایید و ثبت نهایی همه</button>
                <button type="button" class="plc-btn plc-btn-ghost" id="plcClearFiltersBtn" onclick="clearAllFilters()" style="display:none">پاک کردن فیلترها</button>
            </div>
            <div class="plc-count-pill" id="classCount">
                <?= count($classes) ?> کلاس در این ترم
            </div>
        </div>
    </div>

    <div class="plc-time-chips" id="plcTimeChips" role="group" aria-label="فیلتر ساعت کلاس">
        <span class="plc-time-label">فیلتر ساعت:</span>
        <button type="button" class="plc-time-chip active" data-time="all" onclick="selectTimeFilter(this)">همه ساعت‌ها</button>
        <button type="button" class="plc-time-chip" data-time="10" onclick="selectTimeFilter(this)">۱۰ به بعد</button>
        <button type="button" class="plc-time-chip" data-time="11" onclick="selectTimeFilter(this)">۱۱ به بعد</button>
        <button type="button" class="plc-time-chip" data-time="12" onclick="selectTimeFilter(this)">۱۲ به بعد</button>
        <button type="button" class="plc-time-chip" data-time="13" onclick="selectTimeFilter(this)">۱۳ به بعد</button>
        <button type="button" class="plc-time-chip" data-time="14" onclick="selectTimeFilter(this)">۱۴ به بعد</button>
        <button type="button" class="plc-time-chip" data-time="15" onclick="selectTimeFilter(this)">۱۵ به بعد</button>
        <button type="button" class="plc-time-chip" data-time="16" onclick="selectTimeFilter(this)">۱۶ به بعد</button>
        <button type="button" class="plc-time-chip" data-time="17" onclick="selectTimeFilter(this)">۱۷ به بعد</button>
        <button type="button" class="plc-time-chip" data-time="18" onclick="selectTimeFilter(this)">۱۸ به بعد</button>
    </div>

    <div class="plc-draft-bar" id="plcDraftBar" role="status" aria-live="polite">
        <div class="plc-draft-info">
            <span class="plc-draft-dot" id="plcDraftDot"></span>
            <span id="plcDraftSummary">پیش‌نویس فعال است</span>
            <span class="plc-draft-sub" id="plcDraftSyncState"></span>
        </div>
        <div class="plc-toolbar-actions">
            <button type="button" class="plc-btn plc-btn-saveall" id="plcDraftPublishBtn" onclick="saveAllPendingCards()">تایید و ثبت نهایی همه</button>
            <button type="button" class="plc-btn plc-btn-danger-ghost" id="plcDraftClearBtn" onclick="confirmClearDraft()">لغو پیش‌نویس</button>
        </div>
    </div>

    <?php if ($level_names): ?>
    <datalist id="levelList">
        <?php foreach ($level_names as $level_name): ?>
            <option value="<?= placement_h($level_name) ?>"></option>
        <?php endforeach; ?>
    </datalist>
    <?php else: ?>
    <datalist id="levelList"></datalist>
    <?php endif; ?>

    <div class="plc-cards" id="cards">
        <?php if (!$classes): ?>
            <div class="plc-empty" id="emptyState">
                <h3>هنوز کلاسی در این ترم نیست</h3>
                <p>کلاس‌های ترم قبل را لود کنید، تغییر بدهید و ذخیره کنید تا در این ترم ثبت شوند. یا از «کلاس تازه» کارت بسازید.</p>
            </div>
        <?php endif; ?>
        <?php foreach ($classes as $class):
            $type = placement_type_label($class['class_type'] ?? '');
            $day = placement_day_label($class['schedule_type'] ?? '');
            $student_json = placement_h(json_encode($class['students'], JSON_UNESCAPED_UNICODE));
            $online_link = trim((string)($class['online_link'] ?? ''));
            $is_online = $type[0] === 'online';
            $is_private = $type[0] === 'private';
            $is_inperson = !$is_online && !$is_private;
            $alocom_checked = $is_online || (($is_private || $is_inperson) && $online_link !== '');
            $is_off_cal = !empty($class['is_off_calendar']);
            $offcal_start = $class['custom_start_date_jalali'] ?? '';
            $total_sess = !empty($class['total_sessions']) ? (int)$class['total_sessions'] : 13;
            $spw = !empty($class['sessions_per_week']) ? (int)$class['sessions_per_week'] : 2;
            $week_days_arr = array_map('trim', explode(',', (string)($class['week_days'] ?? '')));
        ?>
        <article class="plc-card" data-classid="<?= (int)$class['id'] ?>" data-teacher="<?= placement_h($class['teacher_name'] ?? '') ?>">
            <div class="plc-card-head">
                <div class="plc-level-wrap">
                    <div class="plc-label">لول</div>
                    <input class="plc-title js-title" list="levelList" value="<?= placement_h($class['title']) ?>" placeholder="مثلاً FCE 2">
                </div>
                <div class="plc-badges">
                    <span class="draft-badge js-draft-badge" style="display:none">ویرایش‌شده</span>
                    <span class="offcal-badge js-offcal-badge" <?= $is_off_cal ? '' : 'style="display:none"' ?>>آف‌کلندر</span>
                    <span class="type-badge <?= $type[2] ?>"><?= $type[1] ?></span>
                    <span class="day-badge <?= $day[2] ?>"><?= $day[1] ?></span>
                    <button type="button" class="plc-x js-delete-x" title="حذف کلاس">×</button>
                </div>
            </div>

            <div>
                <div class="plc-label">زبان‌آموزان</div>
                <div class="plc-search-wrap">
                    <input class="plc-input js-student-q" type="search" placeholder="جستجو با نام یا شماره پرونده..." data-students="<?= $student_json ?>">
                    <div class="plc-hits"></div>
                </div>
                <div class="plc-chips js-chips" style="margin-top:10px;"></div>
            </div>

            <div>
                <div class="plc-label">مدرس</div>
                <select class="plc-select js-teacher">
                    <option value="">انتخاب مدرس...</option>
                    <?php foreach ($teachers as $teacher): ?>
                        <option value="<?= (int)$teacher['id'] ?>" <?= ((int)$class['teacher_id'] === (int)$teacher['id']) ? 'selected' : '' ?>>
                            <?= placement_h($teacher['full_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="plc-grid">
                <div>
                    <div class="plc-label">نوع کلاس</div>
                    <select class="plc-select js-type">
                        <option value="offline" <?= $type[0] === 'offline' ? 'selected' : '' ?>>حضوری</option>
                        <option value="online" <?= $type[0] === 'online' ? 'selected' : '' ?>>آنلاین</option>
                        <option value="private" <?= $type[0] === 'private' ? 'selected' : '' ?>>خصوصی</option>
                    </select>
                </div>
                <div>
                    <div class="plc-label">روز برگزاری</div>
                    <select class="plc-select js-days">
                        <option value="odd" <?= $day[0] === 'odd' ? 'selected' : '' ?>>فرد (یکشنبه / سه‌شنبه / پنجشنبه)</option>
                        <option value="even" <?= $day[0] === 'even' ? 'selected' : '' ?>>زوج (شنبه / دوشنبه / چهارشنبه)</option>
                    </select>
                </div>
                <div>
                    <div class="plc-label">ساعت کلاس</div>
                    <input type="time" class="plc-input js-schedule" value="<?= placement_h(placement_schedule_for_time_input($class['schedule'] ?? '')) ?>" step="60" dir="ltr">
                </div>
            </div>

            <div class="plc-offcal-section">
                <label class="plc-offcal-check">
                    <input type="checkbox" class="js-offcal-check" <?= $is_off_cal ? 'checked' : '' ?> onchange="toggleOffCal(this)">
                    <span>کلاس آف‌کلندر (Off Calendar)<small>شروع مستقل از تقویم ترم · فوروارد خودکار به ترم بعد</small></span>
                </label>
                <div class="plc-offcal-details js-offcal-details" <?= $is_off_cal ? '' : 'style="display:none"' ?>>
                    <div class="plc-offcal-grid">
                        <div>
                            <div class="plc-label">تاریخ شروع کلاس</div>
                            <input type="text" data-jdp dir="ltr" class="plc-input js-offcal-start" placeholder="1405/10/15" value="<?= placement_h($offcal_start) ?>">
                        </div>
                        <div>
                            <div class="plc-label">تعداد کل جلسات (تا ۳۰)</div>
                            <input type="number" min="1" max="30" class="plc-input js-offcal-total" value="<?= (int)$total_sess ?>" placeholder="13">
                        </div>
                    </div>
                    <div>
                        <div class="plc-label">تعداد جلسه در هفته</div>
                        <select class="plc-select js-offcal-spw">
                            <option value="1" <?= $spw === 1 ? 'selected' : '' ?>>۱ جلسه در هفته</option>
                            <option value="2" <?= $spw === 2 ? 'selected' : '' ?>>۲ جلسه در هفته</option>
                            <option value="3" <?= $spw === 3 ? 'selected' : '' ?>>۳ جلسه در هفته</option>
                        </select>
                    </div>
                    <div>
                        <div class="plc-label">روزهای برگزاری در هفته</div>
                        <div class="plc-day-pills">
                            <label class="plc-day-pill <?= in_array('6', $week_days_arr, true) ? 'active' : '' ?>">
                                <input type="checkbox" class="js-offcal-day" value="6" <?= in_array('6', $week_days_arr, true) ? 'checked' : '' ?> onchange="this.closest('.plc-day-pill').classList.toggle('active', this.checked)">
                                <span>شنبه</span>
                            </label>
                            <label class="plc-day-pill <?= in_array('0', $week_days_arr, true) ? 'active' : '' ?>">
                                <input type="checkbox" class="js-offcal-day" value="0" <?= in_array('0', $week_days_arr, true) ? 'checked' : '' ?> onchange="this.closest('.plc-day-pill').classList.toggle('active', this.checked)">
                                <span>یکشنبه</span>
                            </label>
                            <label class="plc-day-pill <?= in_array('1', $week_days_arr, true) ? 'active' : '' ?>">
                                <input type="checkbox" class="js-offcal-day" value="1" <?= in_array('1', $week_days_arr, true) ? 'checked' : '' ?> onchange="this.closest('.plc-day-pill').classList.toggle('active', this.checked)">
                                <span>دوشنبه</span>
                            </label>
                            <label class="plc-day-pill <?= in_array('2', $week_days_arr, true) ? 'active' : '' ?>">
                                <input type="checkbox" class="js-offcal-day" value="2" <?= in_array('2', $week_days_arr, true) ? 'checked' : '' ?> onchange="this.closest('.plc-day-pill').classList.toggle('active', this.checked)">
                                <span>سه‌شنبه</span>
                            </label>
                            <label class="plc-day-pill <?= in_array('3', $week_days_arr, true) ? 'active' : '' ?>">
                                <input type="checkbox" class="js-offcal-day" value="3" <?= in_array('3', $week_days_arr, true) ? 'checked' : '' ?> onchange="this.closest('.plc-day-pill').classList.toggle('active', this.checked)">
                                <span>چهارشنبه</span>
                            </label>
                            <label class="plc-day-pill <?= in_array('4', $week_days_arr, true) ? 'active' : '' ?>">
                                <input type="checkbox" class="js-offcal-day" value="4" <?= in_array('4', $week_days_arr, true) ? 'checked' : '' ?> onchange="this.closest('.plc-day-pill').classList.toggle('active', this.checked)">
                                <span>پنجشنبه</span>
                            </label>
                        </div>
                    </div>
                </div>
            </div>
            <div class="js-alocom-wrap">
                <label class="plc-alocom-check js-alocom-private-wrap" <?= $is_private ? '' : 'style="display:none"' ?>>
                    <input type="checkbox" class="js-alocom-check" <?= $alocom_checked ? 'checked' : '' ?>>
                    <span>ساخت اتاق الوکام<small>اگر این خصوصی آنلاین برگزار می‌شود. کلاس همچنان خصوصی می‌ماند و با کلاس‌های آنلاین قاطی نمی‌شود.</small></span>
                </label>
                <div class="plc-alocom-inperson js-alocom-inperson-wrap" <?= ($is_inperson && $online_link === '') ? '' : 'style="display:none"' ?>>
                    <p class="plc-alocom-hint">برای روزهایی که کلاس حضوری تشکیل نمی‌شود. ورود این رویداد برای زبان‌آموز همیشه باز است و به تسویه شهریه وصل نیست.</p>
                    <button type="button" class="plc-alocom-btn js-alocom-create">ساخت رویداد آنلاین</button>
                </div>
                <div class="plc-alocom js-alocom <?= $online_link !== '' ? 'ready' : 'pending' ?>" data-link="<?= placement_h($online_link) ?>">
                    <?php if ($online_link !== ''): ?>
                        <?= $is_inperson ? 'رویداد جایگزین حضوری آماده است (ورود بدون تسویه)' : 'اتاق الوکام آماده است' ?> · <a href="<?= placement_h($online_link) ?>" target="_blank" rel="noopener">باز کردن</a>
                    <?php elseif ($is_online || $alocom_checked): ?>
                        با ذخیره، اتاق الوکام ساخته می‌شود
                    <?php elseif ($is_inperson): ?>
                        دکمه را بزنید تا رویداد ساخته شود
                    <?php else: ?>
                        در صورت نیاز تیک را بزنید تا با ذخیره اتاق ساخته شود
                    <?php endif; ?>
                </div>
            </div>

            <div class="interview-box">
                <div class="plc-label" style="margin:0;">وقت مصاحبه</div>
                <div class="plc-grid">
                    <div>
                        <input type="text" data-jdp dir="ltr" class="plc-input js-int-date" placeholder="1405/10/15" value="<?= placement_h($class['interview_date'] ?? '') ?>">
                    </div>
                    <div>
                        <input type="time" class="plc-input js-int-time" value="<?= placement_h(placement_schedule_for_time_input($class['interview_time'] ?? '')) ?>" step="60" dir="ltr">
                    </div>
                </div>
                <div class="plc-label">مصاحبه‌گر</div>
                <select class="plc-select js-interviewer">
                    <option value="">مصاحبه‌گر...</option>
                    <?php
                    $seen_interviewer = false;
                    foreach ($interviewers as $person):
                        $sel = ((int)$class['interviewer_id'] === (int)$person['id']);
                        if ($sel) {
                            $seen_interviewer = true;
                        }
                        $role_fa = ($person['role'] === 'supervisor') ? 'سوپروایزر' : 'مدرس';
                    ?>
                        <option value="<?= (int)$person['id'] ?>" <?= $sel ? 'selected' : '' ?>>
                            <?= placement_h($person['full_name']) ?> · <?= $role_fa ?>
                        </option>
                    <?php endforeach; ?>
                    <?php if (!$seen_interviewer && trim((string)($class['interviewer_name'] ?? '')) !== ''): ?>
                        <option value="0" data-legacy-name="<?= placement_h($class['interviewer_name']) ?>" selected><?= placement_h($class['interviewer_name']) ?> (ثبت‌شده در EAS)</option>
                    <?php endif; ?>
                </select>
            </div>

            <div class="plc-foot">
                <div class="plc-status js-status"></div>
                <div class="plc-foot-actions">
                    <button type="button" class="plc-delete js-delete">حذف کلاس</button>
                    <button type="button" class="plc-save">ذخیره کارت</button>
                </div>
            </div>
        </article>
        <?php endforeach; ?>
        <div class="plc-empty" id="plcFilterEmpty" style="display:none">
            <h3>هیچ کلاسی با فیلترهای انتخابی پیدا نشد</h3>
            <p>فیلترها یا عبارت جستجو را تغییر دهید.</p>
            <button type="button" class="plc-btn plc-btn-ghost" onclick="clearAllFilters()" style="margin-top:10px">پاک کردن فیلترها</button>
        </div>
    </div>
<?php endif; ?>

<div class="plc-modal-backdrop" id="plcConfirmModal" role="dialog" aria-modal="true" aria-labelledby="plcModalTitle">
    <div class="plc-modal-box">
        <div class="plc-modal-title" id="plcModalTitle">تایید عملیات</div>
        <div class="plc-modal-body" id="plcModalBody"></div>
        <div class="plc-modal-actions">
            <button type="button" class="plc-btn plc-btn-ghost" id="plcModalCancel">انصراف</button>
            <button type="button" class="plc-btn plc-btn-primary" id="plcModalOk">تایید</button>
        </div>
    </div>
</div>
<div class="plc-toast-wrap" id="plcToastWrap" aria-live="polite"></div>

<script>
const TERM_ID = <?= (int)($active_term['id'] ?? 0) ?>;
const TERM_TITLE = <?= json_encode($active_term_title, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
const PREVIOUS = <?= json_encode($previous_payload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
const SERVER_DRAFT = <?= json_encode($initial_draft, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
const STUDENTS = <?= json_encode($students_catalog, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
const TEACHERS = <?= json_encode($teachers, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
const INTERVIEWERS = <?= json_encode($interviewers, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
const DRAFT_LS_KEY = 'gz_plc_draft_v1_' + TERM_ID;
let ACTIVE_TIME_FILTER = 'all';
let RESTORING_DRAFT = false;
let DRAFT_SAVE_TIMER = null;

function normFa(s) {
    return String(s || '')
        .replace(/[\u200c\u200f]/g, ' ')
        .replace(/ي/g, 'ی')
        .replace(/ك/g, 'ک')
        .replace(/[۰-۹]/g, d => String('۰۱۲۳۴۵۶۷۸۹'.indexOf(d)))
        .replace(/[٠-٩]/g, d => String('٠١٢٣٤٥٦٧٨٩'.indexOf(d)))
        .replace(/\s+/g, ' ')
        .trim()
        .toLowerCase();
}

function plcToast(msg, kind) {
    const wrap = document.getElementById('plcToastWrap');
    if (!wrap) return;
    const el = document.createElement('div');
    el.className = 'plc-toast' + (kind ? ' ' + kind : '');
    el.textContent = msg;
    wrap.appendChild(el);
    requestAnimationFrame(() => el.classList.add('show'));
    setTimeout(() => {
        el.classList.remove('show');
        setTimeout(() => el.remove(), 220);
    }, 3600);
}

function plcConfirm(title, body, okLabel) {
    return new Promise(resolve => {
        const modal = document.getElementById('plcConfirmModal');
        const titleEl = document.getElementById('plcModalTitle');
        const bodyEl = document.getElementById('plcModalBody');
        const okBtn = document.getElementById('plcModalOk');
        const cancelBtn = document.getElementById('plcModalCancel');
        if (!modal) { resolve(true); return; }
        titleEl.textContent = title || 'تایید عملیات';
        bodyEl.textContent = body || '';
        okBtn.textContent = okLabel || 'تایید';
        const done = (val) => {
            modal.classList.remove('open');
            okBtn.onclick = null;
            cancelBtn.onclick = null;
            modal.onclick = null;
            document.removeEventListener('keydown', onKey);
            resolve(val);
        };
        const onKey = (e) => { if (e.key === 'Escape') done(false); };
        okBtn.onclick = () => done(true);
        cancelBtn.onclick = () => done(false);
        modal.onclick = (e) => { if (e.target === modal) done(false); };
        document.addEventListener('keydown', onKey);
        modal.classList.add('open');
    });
}

function escapeHtml(s) {
    return String(s ?? '').replace(/[&<>"']/g, ch => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]));
}

function scheduleTime(raw) {
    let s = String(raw || '').trim();
    const map = {'۰':'0','۱':'1','۲':'2','۳':'3','۴':'4','۵':'5','۶':'6','۷':'7','۸':'8','۹':'9','٠':'0','١':'1','٢':'2','٣':'3','٤':'4','٥':'5','٦':'6','٧':'7','٨':'8','٩':'9'};
    s = s.replace(/[۰-۹٠-٩]/g, ch => map[ch] || ch).replace(/[.–—]/g, ':');
    let m = s.match(/(\d{1,2}):(\d{2})/);
    if (m) {
        const h = Math.min(23, parseInt(m[1], 10));
        const i = Math.min(59, parseInt(m[2], 10));
        return String(h).padStart(2, '0') + ':' + String(i).padStart(2, '0');
    }
    m = s.match(/^(\d{1,2})$/);
    if (m) {
        return String(Math.min(23, parseInt(m[1], 10))).padStart(2, '0') + ':00';
    }
    return '';
}

function openTimePicker(el) {
    if (el && typeof el.showPicker === 'function') {
        try { el.showPicker(); } catch (e) {}
    }
}

function parseChipData(el) {
    try {
        const raw = el.getAttribute('data-students') || '[]';
        const arr = JSON.parse(raw);
        return Array.isArray(arr) ? arr : [];
    } catch (e) {
        return [];
    }
}

function selectedOf(card) {
    const inp = card.querySelector('.js-student-q');
    if (!inp) {
        return [];
    }
    if (!inp._selected) {
        inp._selected = parseChipData(inp);
    }
    return inp._selected;
}

function renderChips(card) {
    const box = card.querySelector('.js-chips');
    const selected = selectedOf(card);
    if (!selected.length) {
        box.innerHTML = '<span class="plc-chip plc-empty-chip">هنوز کسی اضافه نشده</span>';
        return;
    }
    box.innerHTML = selected.map(st => `
        <span class="plc-chip">
            ${escapeHtml(st.full_name)}
            <small style="opacity:.6">${escapeHtml(st.student_code || '')}</small>
            <button type="button" aria-label="حذف" onclick="removeStudent(this.closest('.plc-card'), ${Number(st.id)})">×</button>
        </span>
    `).join('');
}

function removeStudent(card, id) {
    const inp = card.querySelector('.js-student-q');
    inp._selected = selectedOf(card).filter(st => Number(st.id) !== Number(id));
    renderChips(card);
    markCardDirty(card);
}

function addStudent(card, student) {
    const inp = card.querySelector('.js-student-q');
    const selected = selectedOf(card);
    if (selected.some(st => Number(st.id) === Number(student.id))) {
        return;
    }
    selected.push(student);
    inp._selected = selected;
    inp.value = '';
    card.querySelector('.plc-hits').classList.remove('open');
    renderChips(card);
    markCardDirty(card);
}

function searchStudents(q) {
    q = normFa(q);
    if (q.length < 1) return [];
    const out = [];
    for (const st of STUDENTS) {
        const name = normFa(st.full_name || '');
        const code = normFa(st.student_code || '');
        if (name.includes(q) || code.includes(q)) {
            out.push(st);
            if (out.length >= 12) break;
        }
    }
    return out;
}

function bindCard(card) {
    if (!card || card.dataset.plcBound === '1') {
        return;
    }
    card.dataset.plcBound = '1';
    ensureStatus(card);
    renderChips(card);
    card.querySelectorAll('input[type="time"]').forEach(function (el) {
        el.addEventListener('click', function () { openTimePicker(el); });
        el.addEventListener('focus', function () { openTimePicker(el); });
    });
    const inp = card.querySelector('.js-student-q');
    const hits = card.querySelector('.plc-hits');
    if (inp && hits) {
        inp.addEventListener('input', function () {
            const rows = searchStudents(this.value);
            if (!rows.length) {
                hits.classList.remove('open');
                hits.innerHTML = '';
                return;
            }
            hits.innerHTML = rows.map(st => `
                <div class="plc-hit" data-id="${Number(st.id)}">
                    <span>${escapeHtml(st.full_name)}</span>
                    <span style="opacity:.65">${escapeHtml(st.student_code || '')}</span>
                </div>
            `).join('');
            hits.classList.add('open');
            hits.querySelectorAll('.plc-hit').forEach(hit => {
                hit.addEventListener('click', () => {
                    const id = Number(hit.getAttribute('data-id'));
                    const st = STUDENTS.find(s => Number(s.id) === id);
                    if (st) addStudent(card, st);
                });
            });
        });
        inp.addEventListener('blur', () => setTimeout(() => hits.classList.remove('open'), 180));
    }
    const typeSel = card.querySelector('.js-type');
    if (typeSel) {
        typeSel.addEventListener('change', function () {
            const map = {online:['آنلاین','type-online'], offline:['حضوری','type-inperson'], private:['خصوصی','type-private']};
            const badge = card.querySelector('.type-badge');
            const info = map[this.value] || map.offline;
            if (badge) {
                badge.className = 'type-badge ' + info[1];
                badge.textContent = info[0];
            }
            refreshAlocomNote(card);
        });
    }
    const alocomCheck = card.querySelector('.js-alocom-check');
    if (alocomCheck) {
        alocomCheck.addEventListener('change', function () {
            refreshAlocomNote(card);
        });
    }
    const alocomCreate = card.querySelector('.js-alocom-create');
    if (alocomCreate) {
        alocomCreate.addEventListener('click', function (e) {
            e.preventDefault();
            const check = card.querySelector('.js-alocom-check');
            if (check) check.checked = true;
            refreshAlocomNote(card);
            saveCard(card);
        });
    }
    const daySel = card.querySelector('.js-days');
    if (daySel) {
        daySel.addEventListener('change', function () {
            const badge = card.querySelector('.day-badge');
            if (!badge) return;
            if (this.value === 'odd') {
                badge.className = 'day-badge day-odd';
                badge.textContent = 'روزهای فرد';
            } else {
                badge.className = 'day-badge day-even';
                badge.textContent = 'روزهای زوج';
            }
        });
    }
    const teacherSel = card.querySelector('.js-teacher');
    if (teacherSel) {
        teacherSel.addEventListener('change', function () {
            const txt = this.selectedIndex > 0 ? this.options[this.selectedIndex].text.trim() : '';
            card.setAttribute('data-teacher', txt);
            populateTeacherFilter();
        });
    }
    // Track any user edit for Auto-Draft persistence
    const onCardMutate = function (e) {
        if (e.target && e.target.classList && e.target.classList.contains('js-student-q')) return;
        markCardDirty(card);
    };
    card.addEventListener('change', onCardMutate);
    card.addEventListener('input', function (e) {
        if (e.target && e.target.classList && (e.target.classList.contains('js-title') || e.target.classList.contains('js-schedule') || e.target.classList.contains('js-offcal-start') || e.target.classList.contains('js-offcal-total') || e.target.classList.contains('js-int-date') || e.target.classList.contains('js-int-time'))) {
            markCardDirty(card);
        }
    });
}

function wantsAlocom(card) {
    const type = card.querySelector('.js-type') ? card.querySelector('.js-type').value : '';
    if (type === 'online') return true;
    if (type !== 'private' && type !== 'offline') return false;
    const check = card.querySelector('.js-alocom-check');
    const note = card.querySelector('.js-alocom');
    const link = note ? String(note.getAttribute('data-link') || '') : '';
    return !!(check && check.checked) || link !== '';
}

function refreshAlocomNote(card, opts) {
    const wrap = card.querySelector('.js-alocom-wrap');
    const note = card.querySelector('.js-alocom');
    const checkWrap = card.querySelector('.js-alocom-private-wrap');
    const inpersonWrap = card.querySelector('.js-alocom-inperson-wrap');
    const check = card.querySelector('.js-alocom-check');
    if (!wrap || !note) return;
    const type = card.querySelector('.js-type').value;
    const link = (opts && opts.link != null) ? String(opts.link) : (note.getAttribute('data-link') || '');
    const warning = (opts && opts.warning) || '';
    wrap.style.display = '';
    if (type === 'online') {
        if (checkWrap) checkWrap.style.display = 'none';
        if (inpersonWrap) inpersonWrap.style.display = 'none';
        if (check) check.checked = true;
    } else if (type === 'private') {
        if (checkWrap) checkWrap.style.display = '';
        if (inpersonWrap) inpersonWrap.style.display = 'none';
        if (link && check) check.checked = true;
    } else {
        if (checkWrap) checkWrap.style.display = 'none';
        if (inpersonWrap) inpersonWrap.style.display = link ? 'none' : '';
        if (link && check) check.checked = true;
    }
    if (warning) {
        note.className = 'plc-alocom err js-alocom';
        note.textContent = warning;
        if (link) note.setAttribute('data-link', link);
        return;
    }
    if (link) {
        note.setAttribute('data-link', link);
        note.className = 'plc-alocom ready js-alocom';
        const ready = type === 'offline'
            ? 'رویداد جایگزین حضوری آماده است (ورود بدون تسویه)'
            : 'اتاق الوکام آماده است';
        note.innerHTML = ready + ' · <a href="' + escapeHtml(link) + '" target="_blank" rel="noopener">باز کردن</a>';
        return;
    }
    note.setAttribute('data-link', '');
    const want = type === 'online' || (check && check.checked);
    note.className = 'plc-alocom pending js-alocom';
    if (type === 'offline') {
        note.textContent = want
            ? 'با ذخیره، رویداد آنلاین ساخته می‌شود. ورود بدون تسویه باز است.'
            : 'دکمه را بزنید تا رویداد جایگزین حضوری ساخته شود';
        return;
    }
    note.textContent = want
        ? 'با ذخیره، اتاق الوکام ساخته می‌شود'
        : 'در صورت نیاز تیک را بزنید تا با ذخیره اتاق ساخته شود';
}

function typeMeta(type) {
    const map = {online: ['آنلاین', 'type-online'], offline: ['حضوری', 'type-inperson'], private: ['خصوصی', 'type-private']};
    return map[type] || map.offline;
}

function dayMeta(day) {
    return day === 'even'
        ? ['روزهای زوج', 'day-even']
        : ['روزهای فرد', 'day-odd'];
}

function teacherOptions(selected) {
    return `<option value="">انتخاب مدرس...</option>` + TEACHERS.map(t =>
        `<option value="${Number(t.id)}" ${Number(t.id)===Number(selected)?'selected':''}>${escapeHtml(t.full_name)}</option>`
    ).join('');
}

function interviewerOptions(selected, legacyName) {
    let html = `<option value="">مصاحبه‌گر...</option>` + INTERVIEWERS.map(p => {
        const role = p.role === 'supervisor' ? 'سوپروایزر' : 'مدرس';
        return `<option value="${Number(p.id)}" ${Number(p.id)===Number(selected)?'selected':''}>${escapeHtml(p.full_name)} · ${role}</option>`;
    }).join('');
    if (legacyName && !Number(selected)) {
        html += `<option value="0" data-legacy-name="${escapeHtml(legacyName)}" selected>${escapeHtml(legacyName)} (ثبت‌شده در EAS)</option>`;
    }
    return html;
}

function buildCard(data) {
    data = data || {};
    const type = String(data.class_type || 'offline');
    const day = String(data.schedule_type || 'odd');
    const tMeta = typeMeta(type);
    const dMeta = dayMeta(day);
    const isNew = !Number(data.id || 0);
    const sourceId = Number(data.source_id || 0);
    const isOffCal = Boolean(Number(data.is_off_calendar || 0));
    const offcalStart = escapeHtml(data.custom_start_date_jalali || data.custom_start_date || '');
    const totalSess = Math.min(13, Math.max(1, Number(data.total_sessions || 13)));
    const spw = Number(data.sessions_per_week || 2);
    const weekDaysArr = String(data.week_days || '').split(',').map(s => s.trim());
    const hasDay = d => weekDaysArr.includes(String(d));
    const sourceNote = sourceId
        ? `<div class="plc-source js-source">کپی از ${escapeHtml(PREVIOUS.title || 'ترم قبل')} — با ذخیره در ${escapeHtml(TERM_TITLE || 'این ترم')} ثبت می‌شود. اتاق الوکام ترم قبل کپی نمی‌شود.</div>`
        : '';
    const wrap = document.createElement('div');
    wrap.innerHTML = `
        <article class="plc-card ${isNew ? 'is-new' : ''}" data-classid="${Number(data.id || 0)}" data-teacher="${escapeHtml(data.teacher_name || '')}" data-source-id="${sourceId || ''}">
            <div class="plc-card-head">
                <div class="plc-level-wrap">
                    <div class="plc-label">لول</div>
                    <input class="plc-title js-title" list="levelList" placeholder="مثلاً FCE 2" value="${escapeHtml(data.title || '')}">
                </div>
                <div class="plc-badges">
                    <span class="draft-badge js-draft-badge" style="${isNew ? '' : 'display:none'}">${isNew ? 'پیش‌نویس' : 'ویرایش‌شده'}</span>
                    <span class="offcal-badge js-offcal-badge" style="${isOffCal ? '' : 'display:none'}">آف‌کلندر</span>
                    <span class="type-badge ${tMeta[1]}">${tMeta[0]}</span>
                    <span class="day-badge ${dMeta[1]}">${dMeta[0]}</span>
                    <button type="button" class="plc-x js-delete-x" title="حذف کارت">×</button>
                </div>
            </div>
            ${sourceNote}
            <div>
                <div class="plc-label">زبان‌آموزان</div>
                <div class="plc-search-wrap">
                    <input class="plc-input js-student-q" type="search" placeholder="جستجو با نام یا شماره پرونده...">
                    <div class="plc-hits"></div>
                </div>
                <div class="plc-chips js-chips" style="margin-top:10px;"></div>
            </div>
            <div>
                <div class="plc-label">مدرس</div>
                <select class="plc-select js-teacher">${teacherOptions(data.teacher_id || '')}</select>
            </div>
            <div class="plc-grid">
                <div>
                    <div class="plc-label">نوع کلاس</div>
                    <select class="plc-select js-type">
                        <option value="offline" ${type==='offline'?'selected':''}>حضوری</option>
                        <option value="online" ${type==='online'?'selected':''}>آنلاین</option>
                        <option value="private" ${type==='private'?'selected':''}>خصوصی</option>
                    </select>
                </div>
                <div>
                    <div class="plc-label">روز برگزاری</div>
                    <select class="plc-select js-days">
                        <option value="odd" ${day!=='even'?'selected':''}>فرد (یکشنبه / سه‌شنبه / پنجشنبه)</option>
                        <option value="even" ${day==='even'?'selected':''}>زوج (شنبه / دوشنبه / چهارشنبه)</option>
                    </select>
                </div>
                <div>
                    <div class="plc-label">ساعت کلاس</div>
                    <input type="time" class="plc-input js-schedule" value="${escapeHtml(scheduleTime(data.schedule || ''))}" step="60" dir="ltr">
                </div>
            </div>
            <div class="plc-offcal-section">
                <label class="plc-offcal-check">
                    <input type="checkbox" class="js-offcal-check" ${isOffCal ? 'checked' : ''} onchange="toggleOffCal(this)">
                    <span>کلاس آف‌کلندر (Off Calendar)<small>شروع مستقل از تقویم ترم · فوروارد خودکار به ترم بعد</small></span>
                </label>
                <div class="plc-offcal-details js-offcal-details" style="${isOffCal ? '' : 'display:none'}">
                    <div class="plc-offcal-grid">
                        <div>
                            <div class="plc-label">تاریخ شروع کلاس</div>
                            <input type="text" data-jdp dir="ltr" class="plc-input js-offcal-start" placeholder="1405/10/15" value="${offcalStart}">
                        </div>
                        <div>
                            <div class="plc-label">تعداد کل جلسات (تا ۳۰)</div>
                            <input type="number" min="1" max="30" class="plc-input js-offcal-total" value="${totalSess}" placeholder="13">
                        </div>
                    </div>
                    <div>
                        <div class="plc-label">تعداد جلسه در هفته</div>
                        <select class="plc-select js-offcal-spw">
                            <option value="1" ${spw === 1 ? 'selected' : ''}>۱ جلسه در هفته</option>
                            <option value="2" ${spw === 2 ? 'selected' : ''}>۲ جلسه در هفته</option>
                            <option value="3" ${spw === 3 ? 'selected' : ''}>۳ جلسه در هفته</option>
                        </select>
                    </div>
                    <div>
                        <div class="plc-label">روزهای برگزاری در هفته</div>
                        <div class="plc-day-pills">
                            <label class="plc-day-pill ${hasDay('6') ? 'active' : ''}">
                                <input type="checkbox" class="js-offcal-day" value="6" ${hasDay('6') ? 'checked' : ''} onchange="this.closest('.plc-day-pill').classList.toggle('active', this.checked)">
                                <span>شنبه</span>
                            </label>
                            <label class="plc-day-pill ${hasDay('0') ? 'active' : ''}">
                                <input type="checkbox" class="js-offcal-day" value="0" ${hasDay('0') ? 'checked' : ''} onchange="this.closest('.plc-day-pill').classList.toggle('active', this.checked)">
                                <span>یکشنبه</span>
                            </label>
                            <label class="plc-day-pill ${hasDay('1') ? 'active' : ''}">
                                <input type="checkbox" class="js-offcal-day" value="1" ${hasDay('1') ? 'checked' : ''} onchange="this.closest('.plc-day-pill').classList.toggle('active', this.checked)">
                                <span>دوشنبه</span>
                            </label>
                            <label class="plc-day-pill ${hasDay('2') ? 'active' : ''}">
                                <input type="checkbox" class="js-offcal-day" value="2" ${hasDay('2') ? 'checked' : ''} onchange="this.closest('.plc-day-pill').classList.toggle('active', this.checked)">
                                <span>سه‌شنبه</span>
                            </label>
                            <label class="plc-day-pill ${hasDay('3') ? 'active' : ''}">
                                <input type="checkbox" class="js-offcal-day" value="3" ${hasDay('3') ? 'checked' : ''} onchange="this.closest('.plc-day-pill').classList.toggle('active', this.checked)">
                                <span>چهارشنبه</span>
                            </label>
                            <label class="plc-day-pill ${hasDay('4') ? 'active' : ''}">
                                <input type="checkbox" class="js-offcal-day" value="4" ${hasDay('4') ? 'checked' : ''} onchange="this.closest('.plc-day-pill').classList.toggle('active', this.checked)">
                                <span>پنجشنبه</span>
                            </label>
                        </div>
                    </div>
                </div>
            </div>
            <div class="js-alocom-wrap">
                <label class="plc-alocom-check js-alocom-private-wrap" ${type==='private' ? '' : 'style="display:none"'}>
                    <input type="checkbox" class="js-alocom-check" ${type==='online' || ((type==='private' || type==='offline') && data.online_link) ? 'checked' : ''}>
                    <span>ساخت اتاق الوکام<small>اگر این خصوصی آنلاین برگزار می‌شود. کلاس همچنان خصوصی می‌ماند و با کلاس‌های آنلاین قاطی نمی‌شود.</small></span>
                </label>
                <div class="plc-alocom-inperson js-alocom-inperson-wrap" ${type==='offline' && !data.online_link ? '' : 'style="display:none"'}>
                    <p class="plc-alocom-hint">برای روزهایی که کلاس حضوری تشکیل نمی‌شود. ورود این رویداد برای زبان‌آموز همیشه باز است و به تسویه شهریه وصل نیست.</p>
                    <button type="button" class="plc-alocom-btn js-alocom-create">ساخت رویداد آنلاین</button>
                </div>
                <div class="plc-alocom pending js-alocom" data-link="${escapeHtml(data.online_link || '')}">${(type==='online' || ((type==='private' || type==='offline') && data.online_link)) ? 'با ذخیره، اتاق الوکام ساخته می‌شود' : (type==='offline' ? 'دکمه را بزنید تا رویداد جایگزین حضوری ساخته شود' : 'در صورت نیاز تیک را بزنید تا با ذخیره اتاق ساخته شود')}</div>
            </div>
            <div class="interview-box">
                <div class="plc-label" style="margin:0;">وقت مصاحبه</div>
                <div class="plc-grid">
                    <div><input type="text" data-jdp dir="ltr" class="plc-input js-int-date" placeholder="1405/10/15" value="${escapeHtml(data.interview_date || '')}"></div>
                    <div><input type="time" class="plc-input js-int-time" value="${escapeHtml(scheduleTime(data.interview_time || ''))}" step="60" dir="ltr"></div>
                </div>
                <div class="plc-label">مصاحبه‌گر</div>
                <select class="plc-select js-interviewer">${interviewerOptions(data.interviewer_id || '', data.interviewer_name || '')}</select>
            </div>
            <div class="plc-foot">
                <div class="plc-status js-status">${isNew ? (sourceId ? 'از ترم قبل آمده — هنوز در این ترم ذخیره نشده' : 'کارت تازه — هنوز ذخیره نشده') : ''}</div>
                <div class="plc-foot-actions">
                    <button type="button" class="plc-delete js-delete">${isNew ? 'حذف کارت' : 'حذف کلاس'}</button>
                    <button type="button" class="plc-save">ذخیره کارت</button>
                </div>
            </div>
        </article>`;
    const card = wrap.firstElementChild;
    const students = Array.isArray(data.students) ? data.students.filter(st => Number(st && st.id) > 0) : [];
    const inp = card.querySelector('.js-student-q');
    if (inp) {
        inp.setAttribute('data-students', JSON.stringify(students));
        inp._selected = students.map(st => ({
            id: Number(st.id),
            full_name: String(st.full_name || ''),
            student_code: String(st.student_code || '')
        }));
    }
    bindCard(card);
    refreshAlocomNote(card);
    return card;
}

function cardSnapshot(card) {
    const teacherSel = card.querySelector('select.js-teacher');
    const teacherName = teacherSel && teacherSel.selectedIndex > 0 ? teacherSel.options[teacherSel.selectedIndex].text.trim() : '';
    const interviewerSel = card.querySelector('select.js-interviewer');
    const interviewerOpt = interviewerSel && interviewerSel.selectedIndex >= 0 ? interviewerSel.options[interviewerSel.selectedIndex] : null;
    const offcalCheck = card.querySelector('.js-offcal-check');
    const weekDaysArr = Array.from(card.querySelectorAll('.js-offcal-day:checked')).map(el => el.value);
    const alocomNote = card.querySelector('.js-alocom');
    return {
        id: Number(card.getAttribute('data-classid') || 0),
        source_id: Number(card.getAttribute('data-source-id') || 0),
        title: fieldValue(card, '.js-title'),
        teacher_id: teacherSel ? (parseInt(teacherSel.value, 10) || 0) : 0,
        teacher_name: teacherName,
        class_type: fieldValue(card, 'select.js-type') || 'offline',
        schedule_type: fieldValue(card, 'select.js-days') || 'odd',
        schedule: fieldValue(card, '.js-schedule'),
        online_link: alocomNote ? String(alocomNote.getAttribute('data-link') || '') : '',
        create_alocom: wantsAlocom(card) ? 1 : 0,
        is_off_calendar: offcalCheck && offcalCheck.checked ? 1 : 0,
        custom_start_date: fieldValue(card, '.js-offcal-start'),
        custom_start_date_jalali: fieldValue(card, '.js-offcal-start'),
        total_sessions: Math.min(30, Math.max(1, parseInt(fieldValue(card, '.js-offcal-total'), 10) || 13)),
        sessions_per_week: parseInt(fieldValue(card, '.js-offcal-spw'), 10) || 2,
        week_days: weekDaysArr.join(','),
        students: selectedOf(card).map(st => ({
            id: Number(st.id),
            full_name: String(st.full_name || ''),
            student_code: String(st.student_code || '')
        })),
        interview_date: fieldValue(card, '.js-int-date'),
        interview_time: fieldValue(card, '.js-int-time'),
        interviewer_id: interviewerSel ? (parseInt(interviewerSel.value, 10) || 0) : 0,
        interviewer_name: interviewerOpt ? (interviewerOpt.getAttribute('data-legacy-name') || '').trim() : ''
    };
}

function applySnapshotToCard(card, snap) {
    if (!card || !snap) return;
    const setVal = (sel, val) => { const el = card.querySelector(sel); if (el && val !== undefined && val !== null) el.value = String(val); };
    setVal('.js-title', snap.title || '');
    setVal('select.js-teacher', snap.teacher_id || '');
    const tSel = card.querySelector('select.js-teacher');
    if (tSel) {
        const tName = tSel.selectedIndex > 0 ? tSel.options[tSel.selectedIndex].text.trim() : (snap.teacher_name || '');
        card.setAttribute('data-teacher', tName);
    }
    setVal('select.js-type', snap.class_type || 'offline');
    const typeSel = card.querySelector('select.js-type');
    if (typeSel) {
        const tMeta = typeMeta(typeSel.value);
        const tb = card.querySelector('.type-badge');
        if (tb) { tb.className = 'type-badge ' + tMeta[1]; tb.textContent = tMeta[0]; }
    }
    setVal('select.js-days', snap.schedule_type || 'odd');
    const daySel = card.querySelector('select.js-days');
    if (daySel) {
        const dMeta = dayMeta(daySel.value);
        const db = card.querySelector('.day-badge');
        if (db) { db.className = 'day-badge ' + dMeta[1]; db.textContent = dMeta[0]; }
    }
    setVal('.js-schedule', scheduleTime(snap.schedule || ''));
    const offChk = card.querySelector('.js-offcal-check');
    if (offChk) {
        offChk.checked = !!Number(snap.is_off_calendar || 0);
        toggleOffCal(offChk, true);
    }
    setVal('.js-offcal-start', snap.custom_start_date_jalali || snap.custom_start_date || '');
    setVal('.js-offcal-total', snap.total_sessions || 13);
    setVal('.js-offcal-spw', snap.sessions_per_week || 2);
    const wdArr = String(snap.week_days || '').split(',').map(s => s.trim());
    card.querySelectorAll('.js-offcal-day').forEach(cb => {
        cb.checked = wdArr.includes(String(cb.value));
        const pill = cb.closest('.plc-day-pill');
        if (pill) pill.classList.toggle('active', cb.checked);
    });
    const alChk = card.querySelector('.js-alocom-check');
    if (alChk && snap.create_alocom !== undefined) {
        alChk.checked = !!Number(snap.create_alocom);
    }
    refreshAlocomNote(card);
    setVal('.js-int-date', snap.interview_date || '');
    setVal('.js-int-time', scheduleTime(snap.interview_time || ''));
    setVal('select.js-interviewer', snap.interviewer_id || '');
    if (Array.isArray(snap.students)) {
        const inp = card.querySelector('.js-student-q');
        if (inp) {
            inp._selected = snap.students.map(st => ({
                id: Number(st.id),
                full_name: String(st.full_name || ''),
                student_code: String(st.student_code || '')
            }));
            renderChips(card);
        }
    }
}

function markCardDirty(card) {
    if (!card || RESTORING_DRAFT) return;
    const isNew = card.classList.contains('is-new');
    if (!isNew) {
        card.classList.add('is-dirty');
    }
    const badge = card.querySelector('.js-draft-badge');
    if (badge) {
        badge.style.display = 'inline-flex';
        badge.textContent = isNew ? 'پیش‌نویس' : 'ویرایش‌شده';
    }
    scheduleDraftSave();
    refreshToolbar();
    filterCards();
}

function collectDraftPayload() {
    const newCards = [];
    const edits = {};
    document.querySelectorAll('#cards .plc-card').forEach(card => {
        const id = Number(card.getAttribute('data-classid') || 0);
        if (card.classList.contains('is-new') || id <= 0) {
            newCards.push(cardSnapshot(card));
        } else if (card.classList.contains('is-dirty')) {
            edits[String(id)] = cardSnapshot(card);
        }
    });
    return {
        term_id: TERM_ID,
        saved_at: Date.now(),
        new_cards: newCards,
        edits: edits
    };
}

function setDraftSyncLabel(text, synced) {
    const el = document.getElementById('plcDraftSyncState');
    const dot = document.getElementById('plcDraftDot');
    if (el) el.textContent = text || '';
    if (dot) dot.classList.toggle('synced', !!synced);
}

function nowTimeFa() {
    try {
        return new Date().toLocaleTimeString('fa-IR', { hour: '2-digit', minute: '2-digit' });
    } catch (e) {
        return '';
    }
}

function scheduleDraftSave() {
    if (!TERM_ID || RESTORING_DRAFT) return;
    const draft = collectDraftPayload();
    const hasPending = draft.new_cards.length > 0 || Object.keys(draft.edits).length > 0;
    try {
        if (hasPending) {
            localStorage.setItem(DRAFT_LS_KEY, JSON.stringify(draft));
        } else {
            localStorage.removeItem(DRAFT_LS_KEY);
        }
    } catch (e) {}

    if (hasPending) {
        setDraftSyncLabel('در حال ذخیره پیش‌نویس...', false);
    }
    clearTimeout(DRAFT_SAVE_TIMER);
    DRAFT_SAVE_TIMER = setTimeout(async () => {
        try {
            const action = hasPending ? 'save_draft' : 'clear_draft';
            const res = await fetch('placement-save.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json', 'Accept': 'application/json'},
                credentials: 'same-origin',
                cache: 'no-store',
                body: JSON.stringify(hasPending ? { action, term_id: TERM_ID, draft } : { action, term_id: TERM_ID })
            });
            const json = await res.json();
            if (json && json.success && hasPending) {
                setDraftSyncLabel('ذخیره خودکار در سرور · ' + nowTimeFa(), true);
            }
        } catch (e) {
            if (hasPending) {
                setDraftSyncLabel('ذخیره محلی روی مرورگر · ' + nowTimeFa(), false);
            }
        }
    }, 750);
}

function restoreDraftOnLoad() {
    if (!TERM_ID) return;
    let lsDraft = null;
    try {
        const raw = localStorage.getItem(DRAFT_LS_KEY);
        if (raw) lsDraft = JSON.parse(raw);
    } catch (e) {}

    let chosen = null;
    const sAt = SERVER_DRAFT && Number(SERVER_DRAFT.saved_at || 0);
    const lAt = lsDraft && Number(lsDraft.saved_at || 0);
    if (SERVER_DRAFT && lsDraft) {
        chosen = (lAt > sAt) ? lsDraft : SERVER_DRAFT;
    } else {
        chosen = SERVER_DRAFT || lsDraft;
    }
    if (!chosen) return;

    const newCards = Array.isArray(chosen.new_cards) ? chosen.new_cards : [];
    const edits = (chosen.edits && typeof chosen.edits === 'object') ? chosen.edits : {};
    const editKeys = Object.keys(edits);
    if (!newCards.length && !editKeys.length) return;

    RESTORING_DRAFT = true;
    try {
        const empty = document.getElementById('emptyState');
        if (empty && newCards.length) empty.remove();
        const box = document.getElementById('cards');
        const frag = document.createDocumentFragment();
        newCards.forEach(snap => {
            frag.appendChild(buildCard(snap));
        });
        if (box && newCards.length) {
            box.insertBefore(frag, box.firstChild);
        }
        editKeys.forEach(cid => {
            const card = document.querySelector('#cards .plc-card[data-classid="' + cid + '"]');
            if (card) {
                applySnapshotToCard(card, edits[cid]);
                card.classList.add('is-dirty');
                const badge = card.querySelector('.js-draft-badge');
                if (badge) { badge.style.display = 'inline-flex'; badge.textContent = 'ویرایش‌شده'; }
            }
        });
        if (window.jalaliDatepicker) {
            jalaliDatepicker.startWatch({ minDate: "attr", maxDate: "attr", time: false });
        }
        setDraftSyncLabel('بازیابی‌شده از پیش‌نویس قبلی', true);
        plcToast('پیش‌نویس قبلی شما (' + (newCards.length + editKeys.length) + ' کارت) بازیابی شد.', 'ok');
    } finally {
        RESTORING_DRAFT = false;
    }
}

async function confirmClearDraft() {
    const ok = await plcConfirm(
        'لغو کامل پیش‌نویس؟',
        'همهٔ کارت‌های ذخیره‌نشده و ویرایش‌های تاییدنشدهٔ این ترم پاک می‌شوند و صفحه به آخرین وضعیت ثبت‌شده برمی‌گردد.',
        'بله، پیش‌نویس پاک شود'
    );
    if (!ok) return;
    try { localStorage.removeItem(DRAFT_LS_KEY); } catch (e) {}
    try {
        await fetch('placement-save.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/json', 'Accept': 'application/json'},
            credentials: 'same-origin',
            body: JSON.stringify({ action: 'clear_draft', term_id: TERM_ID })
        });
    } catch (e) {}
    location.reload();
}

function addNewCard() {
    if (!TERM_ID) {
        plcToast('ترم فعالی برای کلاس تازه نیست.', 'err');
        return;
    }
    const empty = document.getElementById('emptyState');
    if (empty) empty.remove();
    const card = buildCard({});
    document.getElementById('cards').prepend(card);
    if (window.jalaliDatepicker) {
        jalaliDatepicker.startWatch({ minDate: "attr", maxDate: "attr", time: false });
    }
    populateTeacherFilter();
    refreshToolbar();
    scheduleDraftSave();
    card.querySelector('.js-title').focus();
}

function loadedSourceIds() {
    const ids = new Set();
    document.querySelectorAll('#cards .plc-card[data-source-id]').forEach(card => {
        const id = Number(card.getAttribute('data-source-id') || 0);
        if (id > 0) ids.add(id);
    });
    return ids;
}

async function loadPreviousClasses() {
    if (!TERM_ID) {
        plcToast('ترم فعالی انتخاب نشده.', 'err');
        return;
    }
    const rows = (PREVIOUS && Array.isArray(PREVIOUS.classes)) ? PREVIOUS.classes : [];
    if (!rows.length) {
        plcToast('برای ترم قبل کلاسی پیدا نشد.', 'err');
        return;
    }
    const prevTitle = PREVIOUS.title || 'ترم قبل';
    const ok = await plcConfirm(
        'لود کلاس‌های ترم قبل',
        'کلاس‌های «' + prevTitle + '» به‌صورت پیش‌نویس روی «' + (TERM_TITLE || 'این ترم') + '» می‌آیند.\nتغییراتتان خودکار در پیش‌نویس ذخیره می‌ماند و تا تایید نهایی نکنید در ترم جدید ثبت نمی‌شوند.',
        'لود به عنوان پیش‌نویس'
    );
    if (!ok) return;

    const empty = document.getElementById('emptyState');
    if (empty) empty.remove();
    const have = loadedSourceIds();
    const frag = document.createDocumentFragment();
    let added = 0;
    let skipped = 0;
    rows.forEach(cls => {
        const sid = Number(cls.source_id || 0);
        if (sid && have.has(sid)) {
            skipped++;
            return;
        }
        frag.appendChild(buildCard(cls));
        if (sid) have.add(sid);
        added++;
    });
    const box = document.getElementById('cards');
    box.insertBefore(frag, box.firstChild);
    if (window.jalaliDatepicker) {
        jalaliDatepicker.startWatch({ minDate: "attr", maxDate: "attr", time: false });
    }
    populateTeacherFilter();
    refreshToolbar();
    filterCards();
    if (!added && skipped) {
        plcToast('این کلاس‌ها از قبل روی صفحه هستند.', 'err');
        return;
    }
    scheduleDraftSave();
    const note = skipped ? (' (' + skipped + ' تا از قبل بود)') : '';
    plcToast(added + ' کلاس از ' + prevTitle + ' به پیش‌نویس اضافه شد' + note, 'ok');
}

async function saveAllPendingCards() {
    const cards = Array.from(document.querySelectorAll('#cards .plc-card.is-new, #cards .plc-card.is-dirty'));
    if (!cards.length) {
        plcToast('تغییر ذخیره‌نشده‌ای برای ثبت نیست.', 'ok');
        return;
    }
    const ok = await plcConfirm(
        'تایید و ثبت نهایی ' + cards.length + ' کلاس',
        'همهٔ کارت‌های پیش‌نویس و ویرایش‌شده در ترم «' + (TERM_TITLE || 'جاری') + '» ثبت نهایی می‌شوند (و برای کلاس‌های آنلاین اتاق الوکام ساخته می‌شود). ادامه می‌دهید؟',
        'تایید و ثبت نهایی'
    );
    if (!ok) return;

    const btn1 = document.getElementById('saveAllNewBtn');
    const btn2 = document.getElementById('plcDraftPublishBtn');
    const orig1 = btn1 ? btn1.textContent : '';
    const orig2 = btn2 ? btn2.textContent : '';
    if (btn1) btn1.disabled = true;
    if (btn2) btn2.disabled = true;

    let savedCnt = 0;
    let failCnt = 0;
    for (let i = 0; i < cards.length; i++) {
        const prog = 'در حال ثبت ' + (i + 1) + ' از ' + cards.length + '...';
        if (btn1) btn1.textContent = prog;
        if (btn2) btn2.textContent = prog;
        const okOne = await saveCard(cards[i]);
        if (okOne) savedCnt++;
        else failCnt++;
    }
    if (btn1) { btn1.disabled = false; btn1.textContent = orig1; }
    if (btn2) { btn2.disabled = false; btn2.textContent = orig2; }
    refreshToolbar();
    scheduleDraftSave();
    plcToast(
        failCnt ? (savedCnt + ' کلاس ثبت شد، ' + failCnt + ' مورد نیاز به بررسی دارد.') : ('همهٔ ' + savedCnt + ' کلاس با موفقیت در ترم ثبت نهایی شدند.'),
        failCnt ? 'err' : 'ok'
    );
}

function refreshToolbar() {
    const allCards = Array.from(document.querySelectorAll('#cards .plc-card'));
    const total = allCards.length;
    const visible = allCards.filter(c => c.style.display !== 'none').length;
    const fresh = document.querySelectorAll('#cards .plc-card.is-new').length;
    const dirty = document.querySelectorAll('#cards .plc-card.is-dirty:not(.is-new)').length;
    const pending = fresh + dirty;

    const count = document.getElementById('classCount');
    if (count) {
        count.textContent = (visible !== total ? ('نمایش ' + visible + ' از ' + total) : (total + ' کلاس')) + (pending ? (' · ' + pending + ' پیش‌نویس') : '');
    }
    const saveAll = document.getElementById('saveAllNewBtn');
    if (saveAll) {
        saveAll.style.display = pending ? '' : 'none';
        saveAll.textContent = 'تایید و ثبت نهایی (' + pending + ')';
    }
    const draftBar = document.getElementById('plcDraftBar');
    const draftSum = document.getElementById('plcDraftSummary');
    if (draftBar) {
        draftBar.classList.toggle('show', pending > 0);
    }
    if (draftSum && pending > 0) {
        const parts = [];
        if (fresh) parts.push(fresh + ' کلاس تازه');
        if (dirty) parts.push(dirty + ' کلاس ویرایش‌شده');
        draftSum.textContent = 'حالت پیش‌نویس فعال است: ' + parts.join(' و ') + ' در انتظار تایید نهایی';
    }
}

function findCard(el) {
    if (!el || !el.closest) return null;
    if (el.classList && el.classList.contains('plc-card') && el.querySelector && el.querySelector('.js-title')) return el;
    const article = el.closest('article.plc-card');
    if (article) return article;
    const any = el.closest('.plc-card');
    if (any && any.querySelector && any.querySelector('.js-title')) return any;
    return null;
}

function ensureStatus(card) {
    if (!card) return null;
    let status = card.querySelector('.js-status');
    if (status) return status;
    status = document.createElement('div');
    status.className = 'plc-status js-status';
    const foot = card.querySelector('.plc-foot');
    if (foot) foot.insertBefore(status, foot.firstChild);
    else card.appendChild(status);
    return status;
}

function setCardStatus(card, kind, text) {
    const status = ensureStatus(card);
    if (!status) return;
    status.className = 'plc-status js-status' + (kind ? ' ' + kind : '');
    status.textContent = text || '';
}

function fieldValue(card, selector) {
    const el = card ? card.querySelector(selector) : null;
    return el ? String(el.value || '').trim() : '';
}

function toggleOffCal(el, silent) {
    const card = el.closest('.plc-card');
    if (!card) return;
    const details = card.querySelector('.js-offcal-details');
    const badge = card.querySelector('.js-offcal-badge');
    if (details) details.style.display = el.checked ? '' : 'none';
    if (badge) badge.style.display = el.checked ? '' : 'none';
    if (el.checked) {
        const startInp = card.querySelector('.js-offcal-start');
        if (startInp && !startInp.value.trim()) {
            const p = new Date().toLocaleDateString('fa-IR-u-nu-latn', { timeZone: 'Asia/Tehran', year: 'numeric', month: '2-digit', day: '2-digit' });
            if (p && /^\d{4}\/\d{2}\/\d{2}$/.test(p)) {
                startInp.value = p;
            }
        }
        if (window.jalaliDatepicker) {
            jalaliDatepicker.startWatch({ minDate: "attr", maxDate: "attr", time: false });
        }
    }
    if (!silent) markCardDirty(card);
}

function payloadOf(card) {
    const selected = selectedOf(card);
    const teacherSel = card.querySelector('select.js-teacher');
    let teacherId = teacherSel ? parseInt(teacherSel.value, 10) || 0 : 0;
    if (!teacherId && teacherSel && teacherSel.selectedIndex > 0) {
        teacherId = parseInt(teacherSel.options[teacherSel.selectedIndex].value, 10) || 0;
    }
    const interviewerSel = card.querySelector('select.js-interviewer');
    const interviewerOpt = interviewerSel && interviewerSel.selectedIndex >= 0
        ? interviewerSel.options[interviewerSel.selectedIndex]
        : null;

    const offcalCheck = card.querySelector('.js-offcal-check');
    const isOffCal = offcalCheck ? (offcalCheck.checked ? 1 : 0) : 0;
    const offcalStart = fieldValue(card, '.js-offcal-start');
    const offcalTotal = Math.min(30, Math.max(1, parseInt(fieldValue(card, '.js-offcal-total'), 10) || 13));
    const offcalSpw = parseInt(fieldValue(card, '.js-offcal-spw'), 10) || 2;
    const weekDaysArr = Array.from(card.querySelectorAll('.js-offcal-day:checked')).map(el => el.value);
    const alocomNote = card.querySelector('.js-alocom-note');

    return {
        action: Number(card.getAttribute('data-classid') || 0) > 0 ? 'save' : 'create',
        class_id: Number(card.getAttribute('data-classid') || 0),
        term_id: TERM_ID,
        title: fieldValue(card, '.js-title'),
        teacher_id: teacherId,
        class_type: fieldValue(card, 'select.js-type') || 'offline',
        online_link: alocomNote ? String(alocomNote.getAttribute('data-link') || '') : '',
        create_alocom: wantsAlocom(card),
        schedule_type: fieldValue(card, 'select.js-days') || 'odd',
        schedule: fieldValue(card, '.js-schedule'),
        is_off_calendar: isOffCal,
        custom_start_date: offcalStart,
        total_sessions: offcalTotal,
        sessions_per_week: offcalSpw,
        week_days: weekDaysArr.join(','),
        roster_ready: true,
        student_ids: selected.map(st => Number(st.id)),
        interview_date: fieldValue(card, '.js-int-date'),
        interview_time: fieldValue(card, '.js-int-time'),
        interviewer_id: interviewerSel ? parseInt(interviewerSel.value, 10) || 0 : 0,
        interviewer_name: interviewerOpt ? (interviewerOpt.getAttribute('data-legacy-name') || '').trim() : ''
    };
}

function discardCard(card) {
    deleteCard(card);
}

async function deleteCard(card) {
    card = findCard(card);
    if (!card) return;
    const id = Number(card.getAttribute('data-classid') || 0);
    if (id <= 0) {
        card.remove();
        populateTeacherFilter();
        refreshToolbar();
        filterCards();
        scheduleDraftSave();
        return;
    }
    const ok = await plcConfirm(
        'حذف کلاس از کلاس‌بندی؟',
        'این کلاس از ترم حذف می‌شود و در صورت داشتن رویداد الوکام، آن رویداد هم پاک خواهد شد.',
        'حذف کلاس'
    );
    if (!ok) return;

    const btn = card.querySelector('.js-delete');
    if (btn) btn.disabled = true;
    setCardStatus(card, '', 'در حال حذف کلاس و رویداد الوکام...');
    const ac = new AbortController();
    const timer = setTimeout(() => ac.abort(), 40000);
    try {
        const res = await fetch('placement-save.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/json', 'Accept': 'application/json'},
            credentials: 'same-origin',
            cache: 'no-store',
            signal: ac.signal,
            body: JSON.stringify({action: 'delete', class_id: id, term_id: TERM_ID})
        });
        const text = await res.text();
        let json;
        try { json = JSON.parse(text); } catch (e) { throw new Error(text.slice(0, 180) || 'پاسخ نامعتبر سرور'); }
        if (!json.success) throw new Error(json.message || 'حذف نشد');
        card.remove();
        populateTeacherFilter();
        refreshToolbar();
        filterCards();
        scheduleDraftSave();
        plcToast(json.message || 'کلاس حذف شد.', 'ok');
    } catch (err) {
        const msg = (err && err.name === 'AbortError') ? 'حذف طولانی شد. دوباره بزنید.' : (err.message || 'خطا در حذف');
        setCardStatus(card, 'err', msg);
        plcToast(msg, 'err');
        if (btn) btn.disabled = false;
    } finally {
        clearTimeout(timer);
    }
}

async function saveCard(card) {
    card = findCard(card);
    if (!card) return false;
    const btn = card.querySelector('.plc-save');
    let data;
    try {
        data = payloadOf(card);
    } catch (e) {
        setCardStatus(card, 'err', 'کارت ناقص است.');
        return false;
    }
    if (!data.title || !data.teacher_id) {
        setCardStatus(card, 'err', 'لول و مدرس را پر کنید.');
        plcToast('لول و مدرس را پر کنید.', 'err');
        return false;
    }
    if (btn) btn.disabled = true;
    const typeNow = fieldValue(card, 'select.js-type') || 'offline';
    setCardStatus(card, '', wantsAlocom(card)
        ? (typeNow === 'offline' ? 'در حال ساخت رویداد آنلاین جایگزین حضوری...' : 'در حال ذخیره و ساخت اتاق الوکام...')
        : 'در حال ذخیره...');
    const ac = new AbortController();
    const timer = setTimeout(() => ac.abort(), 65000);
    try {
        const res = await fetch('placement-save.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/json', 'Accept': 'application/json'},
            credentials: 'same-origin',
            cache: 'no-store',
            signal: ac.signal,
            body: JSON.stringify(data)
        });
        const text = await res.text();
        let json;
        try { json = JSON.parse(text); } catch (e) { throw new Error(text.slice(0, 180) || 'پاسخ نامعتبر سرور'); }
        if (!json.success) throw new Error(json.message || 'ذخیره نشد');
        if (json.class && json.class.id) {
            card.setAttribute('data-classid', json.class.id);
            card.classList.remove('is-new');
            const del = card.querySelector('.js-delete');
            if (del) del.textContent = 'حذف کلاس';
            const source = card.querySelector('.js-source');
            if (source) source.remove();
        }
        card.classList.remove('is-dirty');
        const db = card.querySelector('.js-draft-badge');
        if (db) db.style.display = 'none';
        const teacherSel = card.querySelector('select.js-teacher');
        card.setAttribute('data-teacher', teacherSel && teacherSel.selectedIndex > 0 ? teacherSel.options[teacherSel.selectedIndex].text.trim() : '');
        const cls = json.class || {};
        refreshAlocomNote(card, {
            link: cls.online_link || '',
            warning: cls.alocom_ok === false ? (cls.alocom_warning || json.message) : ''
        });
        const kind = (cls.alocom_ok === false && wantsAlocom(card)) ? 'err' : 'ok';
        setCardStatus(card, kind, json.message);
        populateTeacherFilter();
        refreshToolbar();
        filterCards();
        scheduleDraftSave();
        return true;
    } catch (err) {
        const msg = (err && err.name === 'AbortError') ? 'ذخیره طولانی شد. دوباره بزنید.' : (err.message || 'خطا در ذخیره');
        setCardStatus(card, 'err', msg);
        return false;
    } finally {
        clearTimeout(timer);
        if (btn) btn.disabled = false;
    }
}

function populateTeacherFilter() {
    const sel = document.getElementById('plcTeacherFilter');
    if (!sel) return;
    const prev = sel.value || 'all';
    const names = new Set();
    document.querySelectorAll('#cards .plc-card').forEach(card => {
        const tSel = card.querySelector('select.js-teacher');
        const name = (tSel && tSel.selectedIndex > 0) ? tSel.options[tSel.selectedIndex].text.trim() : (card.getAttribute('data-teacher') || '').trim();
        if (name) names.add(name);
    });
    const sorted = Array.from(names).sort((a, b) => a.localeCompare(b, 'fa'));
    sel.innerHTML = '<option value="all">همه مدرسین</option>' + sorted.map(n =>
        '<option value="' + escapeHtml(n) + '">' + escapeHtml(n) + '</option>'
    ).join('');
    sel.value = sorted.includes(prev) ? prev : 'all';
}

function selectTimeFilter(btn) {
    ACTIVE_TIME_FILTER = btn ? (btn.getAttribute('data-time') || 'all') : 'all';
    document.querySelectorAll('#plcTimeChips .plc-time-chip').forEach(b => {
        b.classList.toggle('active', b === btn);
    });
    filterCards();
}

function clearAllFilters() {
    const s = document.getElementById('classSearch'); if (s) s.value = '';
    const tf = document.getElementById('plcTeacherFilter'); if (tf) tf.value = 'all';
    const df = document.getElementById('plcDayFilter'); if (df) df.value = 'all';
    const ty = document.getElementById('plcTypeFilter'); if (ty) ty.value = 'all';
    const st = document.getElementById('plcStateFilter'); if (st) st.value = 'all';
    ACTIVE_TIME_FILTER = 'all';
    document.querySelectorAll('#plcTimeChips .plc-time-chip').forEach(b => {
        b.classList.toggle('active', b.getAttribute('data-time') === 'all');
    });
    filterCards();
}

function filterCards() {
    const q = normFa(document.getElementById('classSearch') ? document.getElementById('classSearch').value : '');
    const teacherF = document.getElementById('plcTeacherFilter') ? document.getElementById('plcTeacherFilter').value : 'all';
    const dayF = document.getElementById('plcDayFilter') ? document.getElementById('plcDayFilter').value : 'all';
    const typeF = document.getElementById('plcTypeFilter') ? document.getElementById('plcTypeFilter').value : 'all';
    const stateF = document.getElementById('plcStateFilter') ? document.getElementById('plcStateFilter').value : 'all';
    const timeF = ACTIVE_TIME_FILTER;

    const anyActive = !!(q || teacherF !== 'all' || dayF !== 'all' || typeF !== 'all' || stateF !== 'all' || timeF !== 'all');
    const clearBtn = document.getElementById('plcClearFiltersBtn');
    if (clearBtn) clearBtn.style.display = anyActive ? '' : 'none';

    let shown = 0;
    const allCards = document.querySelectorAll('#cards .plc-card');
    allCards.forEach(card => {
        const title = normFa(fieldValue(card, '.js-title'));
        const tSel = card.querySelector('select.js-teacher');
        const teacherRaw = (tSel && tSel.selectedIndex > 0) ? tSel.options[tSel.selectedIndex].text.trim() : (card.getAttribute('data-teacher') || '').trim();
        const teacherNorm = normFa(teacherRaw);
        const typeVal = fieldValue(card, 'select.js-type') || 'offline';
        const dayVal = fieldValue(card, 'select.js-days') || 'odd';
        const isOffCal = !!(card.querySelector('.js-offcal-check') && card.querySelector('.js-offcal-check').checked);
        const isPending = card.classList.contains('is-new') || card.classList.contains('is-dirty');
        const sched = scheduleTime(fieldValue(card, '.js-schedule'));
        const hour = sched ? parseInt(sched.split(':')[0], 10) : -1;

        let ok = true;
        if (q) {
            let match = title.includes(q) || teacherNorm.includes(q);
            if (!match) {
                const students = selectedOf(card);
                for (let i = 0; i < students.length; i++) {
                    if (normFa(students[i].full_name).includes(q) || normFa(students[i].student_code).includes(q)) {
                        match = true;
                        break;
                    }
                }
            }
            if (!match) ok = false;
        }
        if (ok && teacherF !== 'all' && teacherRaw !== teacherF) ok = false;
        if (ok && dayF !== 'all') {
            if (dayF === 'offcal' && !isOffCal) ok = false;
            else if (dayF !== 'offcal' && dayVal !== dayF) ok = false;
        }
        if (ok && typeF !== 'all' && typeVal !== typeF) ok = false;
        if (ok && stateF !== 'all') {
            if (stateF === 'pending' && !isPending) ok = false;
            if (stateF === 'saved' && isPending) ok = false;
        }
        if (ok && timeF !== 'all') {
            const minH = parseInt(timeF, 10);
            if (hour < minH) ok = false;
        }

        card.style.display = ok ? 'flex' : 'none';
        if (ok) shown++;
    });

    const emptyFilter = document.getElementById('plcFilterEmpty');
    if (emptyFilter) {
        emptyFilter.style.display = (allCards.length > 0 && shown === 0) ? 'block' : 'none';
    }
    refreshToolbar();
}

document.querySelectorAll('.plc-card').forEach(bindCard);
restoreDraftOnLoad();
populateTeacherFilter();
filterCards();

const cardsRoot = document.getElementById('cards');
if (cardsRoot) {
    cardsRoot.addEventListener('click', function (e) {
        const saveBtn = e.target.closest('.plc-save');
        if (saveBtn && cardsRoot.contains(saveBtn)) {
            e.preventDefault();
            saveCard(findCard(saveBtn));
            return;
        }
        const delBtn = e.target.closest('.js-delete, .js-delete-x');
        if (delBtn && cardsRoot.contains(delBtn)) {
            e.preventDefault();
            deleteCard(findCard(delBtn));
        }
    });
}
if (window.jalaliDatepicker) {
    jalaliDatepicker.startWatch({ minDate: "attr", maxDate: "attr", time: false });
}
</script>

<?php require_once 'layout-end.php'; ?>
