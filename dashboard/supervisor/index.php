<?php
// ======================================================================
// 1. بخش درخواست‌های AJAX (باید دقیقاً در ابتدای فایل و قبل از HTML باشد)
// ======================================================================
if (!empty($_GET['action']) && $_GET['action'] == 'get_students_list') {
    require_once '../../includes/db.php';
    require_once '../../includes/terms.php';
    require_once '../../includes/auth.php';

    ini_set('display_errors', 0);
    header('Content-Type: application/json');

    try {
        $class_id = (int)($_GET['class_id'] ?? 0);
        if (!$class_id) {
            throw new Exception('شناسه کلاس نامعتبر است.');
        }

        $stmt = $pdo->prepare("
            SELECT u.id, u.full_name, u.username as student_code, u.phone
            FROM users u
            JOIN class_students cs ON u.id = cs.user_id
            WHERE cs.class_id = ? AND u.role = 'student' AND u.is_deleted = 0
            ORDER BY u.full_name
        ");
        $stmt->execute([$class_id]);
        $students = $stmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode(['success' => true, 'students' => $students]);
        exit;
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit;
    }
}

// ======================================================================
// 2. بخش لود صفحه اصلی داشبورد (Command Center UI)
// ======================================================================
$title = 'داشبورد سوپروایزر';
require_once 'layout.php';
require_once '../../includes/db.php';
require_once '../../includes/terms.php';
require_once '../../includes/class-live.php';
if (is_file(__DIR__ . '/../../includes/jalali.php')) {
    require_once '../../includes/jalali.php';
}

require_role('supervisor');
date_default_timezone_set('Asia/Tehran');

$sup_id = (int)($_SESSION['user_id'] ?? 0);
$sup_name = trim((string)($_SESSION['full_name'] ?? 'سوپروایزر'));
$hour_now = (int)date('G');
if ($hour_now < 12) {
    $greeting = 'صبح بخیر';
} elseif ($hour_now < 17) {
    $greeting = 'ظهر بخیر';
} elseif ($hour_now < 21) {
    $greeting = 'عصر بخیر';
} else {
    $greeting = 'شب بخیر';
}

$fa_weekdays = ['یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه', 'شنبه'];
$today_weekday_fa = $fa_weekdays[(int)date('w')] ?? '';
$today_jalali = function_exists('jalali_pretty') ? jalali_pretty(date('Y-m-d')) : date('Y-m-d');
$today_type = class_live_today_type(); // 'even' | 'odd' | null (Friday)
$today_type_label = $today_type === 'even' ? 'روزهای زوج (شنبه · دوشنبه · چهارشنبه)'
    : ($today_type === 'odd' ? 'روزهای فرد (یکشنبه · سه‌شنبه · پنجشنبه)' : 'جمعه — تعطیل پایان هفته');

// Live Operational Metrics (100% Read-Only & Fail-Safe)
$active_term_title = 'ترم جاری';
$active_term_id = 0;
$total_classes = 0;
$today_classes = [];
$live_now_count = 0;
$total_students = 0;
$total_teachers = 0;
$voice_done_count = 0;
$voice_missing_classes = [];
$rc_total = 0;
$rc_confirmed = 0;
$unread_messages = 0;
$recent_convs = [];

try {
    $term_sql = term_sql_teaching('t');
    $st_term = $pdo->query("SELECT id, title FROM terms t WHERE {$term_sql} ORDER BY id DESC LIMIT 1");
    if ($st_term) {
        $trow = $st_term->fetch(PDO::FETCH_ASSOC);
        if ($trow) {
            $active_term_id = (int)$trow['id'];
            $active_term_title = trim((string)$trow['title']) ?: 'ترم جاری';
        }
    }

    // Active teaching classes with student count & voice status
    $st_cls = $pdo->query("
        SELECT c.id, c.title, c.teacher_id, c.schedule, c.schedule_type, c.class_type,
               c.is_off_calendar, c.week_days,
               u.full_name AS teacher_name,
               (SELECT COUNT(*) FROM class_students cs
                JOIN users su ON su.id = cs.user_id AND su.role = 'student' AND IFNULL(su.is_deleted, 0) = 0
                WHERE cs.class_id = c.id) AS student_count,
               (SELECT COUNT(*) FROM term_plan_voice v
                WHERE v.class_id = c.id AND IFNULL(v.is_deleted, 0) = 0) AS has_voice
        FROM classes c
        LEFT JOIN users u ON u.id = c.teacher_id
        LEFT JOIN terms t ON c.term_id = t.id
        WHERE IFNULL(c.is_deleted, 0) = 0
          AND IFNULL(c.is_archived, 0) = 0
          AND ({$term_sql} OR c.term_id IS NULL)
        ORDER BY c.schedule ASC, c.title ASC
    ");
    $all_classes = $st_cls ? $st_cls->fetchAll(PDO::FETCH_ASSOC) : [];
    $total_classes = count($all_classes);

    $teacher_set = [];
    $today_w = (int)date('w'); // 0=Sun..6=Sat
    $day_map = [6 => 'sat', 0 => 'sun', 1 => 'mon', 2 => 'tue', 3 => 'wed', 4 => 'thu', 5 => 'fri'];
    $today_en = $day_map[$today_w] ?? '';

    foreach ($all_classes as $c) {
        if ((int)$c['teacher_id'] > 0) {
            $teacher_set[(int)$c['teacher_id']] = true;
        }
        if ((int)$c['has_voice'] > 0) {
            $voice_done_count++;
        } else {
            $voice_missing_classes[] = $c;
        }

        $is_today = false;
        $stype = strtolower(trim((string)($c['schedule_type'] ?? '')));
        if (!empty($c['is_off_calendar']) && !empty($c['week_days'])) {
            $wd = strtolower((string)$c['week_days']);
            if ($today_en !== '' && strpos($wd, $today_en) !== false) {
                $is_today = true;
            }
        } elseif ($today_type !== null && $stype === $today_type) {
            $is_today = true;
        }

        if ($is_today) {
            $live_html = class_live_dot($c);
            $c['_live_html'] = $live_html;
            if ($live_html !== '') {
                $live_now_count++;
            }
            $today_classes[] = $c;
        }
    }
    $total_teachers = count($teacher_set);

    // Distinct enrolled students in active term
    $st_stu = $pdo->query("
        SELECT COUNT(DISTINCT cs.user_id)
        FROM class_students cs
        JOIN classes c ON c.id = cs.class_id
        JOIN users su ON su.id = cs.user_id AND su.role = 'student' AND IFNULL(su.is_deleted, 0) = 0
        LEFT JOIN terms t ON c.term_id = t.id
        WHERE IFNULL(c.is_deleted, 0) = 0
          AND IFNULL(c.is_archived, 0) = 0
          AND ({$term_sql} OR c.term_id IS NULL)
    ");
    if ($st_stu) {
        $total_students = (int)$st_stu->fetchColumn();
    }

    // Report card progress for active term
    if ($active_term_id > 0) {
        $st_rc = $pdo->prepare("
            SELECT
                (SELECT COUNT(*) FROM class_students cs
                 JOIN classes c ON c.id = cs.class_id
                 JOIN users su ON su.id = cs.user_id AND su.role = 'student' AND IFNULL(su.is_deleted, 0) = 0
                 WHERE c.term_id = ? AND IFNULL(c.is_deleted, 0) = 0) AS total_enr,
                (SELECT COUNT(*) FROM supervisor_scores ss
                 JOIN classes c2 ON c2.id = ss.class_id
                 JOIN class_students cs2 ON cs2.user_id = ss.user_id AND cs2.class_id = ss.class_id
                 JOIN users su2 ON su2.id = cs2.user_id AND su2.role = 'student' AND IFNULL(su2.is_deleted, 0) = 0
                 WHERE c2.term_id = ? AND IFNULL(c2.is_deleted, 0) = 0 AND ss.is_submitted = 1) AS conf_enr
        ");
        $st_rc->execute([$active_term_id, $active_term_id]);
        $rc_row = $st_rc->fetch(PDO::FETCH_ASSOC);
        if ($rc_row) {
            $rc_total = (int)$rc_row['total_enr'];
            $rc_confirmed = (int)$rc_row['conf_enr'];
        }
    }
} catch (Throwable $e) {
    // Non-blocking: render cleanly with fallback zeros
}

// Messenger live unread & recent conversations
try {
    if (is_file(__DIR__ . '/../../includes/messages/messenger.php')) {
        require_once __DIR__ . '/../../includes/messages/messenger.php';
        $me_msg = ['id' => $sup_id, 'role' => 'supervisor', 'name' => $sup_name];
        $unread_messages = msg_total_unread($pdo, $sup_id);
        $all_convs = msg_list_conversations($pdo, $me_msg);
        $recent_convs = array_slice($all_convs, 0, 4);
    }
} catch (Throwable $e) {
    $recent_convs = [];
}

$voice_pct = $total_classes > 0 ? (int)round(($voice_done_count / $total_classes) * 100) : 0;
$voice_missing_count = max(0, $total_classes - $voice_done_count);
$rc_pct = $rc_total > 0 ? (int)round(($rc_confirmed / $rc_total) * 100) : 0;
$rc_pending = max(0, $rc_total - $rc_confirmed);

// Quick-launch modules organized cleanly
$tool_groups = [
    [
        'title' => 'کلاس‌ها و برنامه‌ریزی',
        'en' => 'Classes & Planning',
        'accent' => 'teal',
        'items' => [
            ['href' => 'eas.php', 'title' => 'EAS Panel', 'sub' => 'نمای زنده کلاس‌ها و اساتید', 'icon' => 'sliders'],
            ['href' => 'term-plan.php', 'title' => 'Term Plan', 'sub' => 'پلن ۱۳ جلسه‌ای و ویس کلی', 'icon' => 'grid'],
            ['href' => 'placement.php', 'title' => 'Placement', 'sub' => 'چیدمان و تعیین سطح ترم', 'icon' => 'layers'],
            ['href' => 'terms.php', 'title' => 'Terms & Classes', 'sub' => 'مدیریت ترم‌ها و تعریف کلاس', 'icon' => 'calendar'],
            ['href' => 'classes.php', 'title' => 'Class Lists', 'sub' => 'فهرست کلاس‌ها و اعضا', 'icon' => 'list'],
        ],
    ],
    [
        'title' => 'نظارت، ارزیابی و تکالیف',
        'en' => 'Supervision & Assessment',
        'accent' => 'crimson',
        'items' => [
            ['href' => 'attendance.php', 'title' => 'Roll Call', 'sub' => 'حضور و غیاب و تأخیرها', 'icon' => 'check-users'],
            ['href' => 'report-card.php', 'title' => 'Report Card', 'sub' => 'نمرات و تأیید کارنامه ترم', 'icon' => 'chart'],
            ['href' => 'my-interviews.php', 'title' => 'My Interviews', 'sub' => 'مصاحبه‌های فاینال و سطح', 'icon' => 'mic'],
            ['href' => 'assignments.php', 'title' => 'Assignments', 'sub' => 'تکالیف کلاس‌ها و وضعیت تحویل', 'icon' => 'file-plus'],
            ['href' => 'observation-forms.php', 'title' => 'Observation Forms', 'sub' => 'فرم‌های آبزرویشن اساتید', 'icon' => 'clipboard'],
            ['href' => 'error-gravity.php', 'title' => 'Error Gravity', 'sub' => 'ثبت و بررسی خطاهای آموزشی', 'icon' => 'alert'],
            ['href' => 'quiz-books.php', 'title' => 'Coursebooks', 'sub' => 'منابع و کتاب‌های درسی', 'icon' => 'book'],
        ],
    ],
    [
        'title' => 'افراد و ارتباطات',
        'en' => 'People & Comms',
        'accent' => 'amber',
        'items' => [
            ['href' => 'messages.php', 'title' => 'Messages', 'sub' => 'پیام‌رسان داخلی و اعلان همگانی', 'icon' => 'message'],
            ['href' => 'students-info.php', 'title' => "Students' Information", 'sub' => 'پرونده و شماره‌های تماس', 'icon' => 'folder'],
            ['href' => 'teachers-info.php', 'title' => "Teachers' Information", 'sub' => 'اطلاعات و سوابق اساتید', 'icon' => 'user-tie'],
            ['href' => 'users.php', 'title' => "Users' Classification", 'sub' => 'مدیریت و دسته‌بندی کاربران', 'icon' => 'users'],
            ['href' => 'profile.php', 'title' => 'Profile', 'sub' => 'تنظیمات حساب سوپروایزر', 'icon' => 'id-card'],
        ],
    ],
];

function sup_dash_svg(string $name): string {
    switch ($name) {
        case 'sliders':
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="4" y1="21" x2="4" y2="14"/><line x1="4" y1="10" x2="4" y2="3"/><line x1="12" y1="21" x2="12" y2="12"/><line x1="12" y1="8" x2="12" y2="3"/><line x1="20" y1="21" x2="20" y2="16"/><line x1="20" y1="12" x2="20" y2="3"/><line x1="1" y1="14" x2="7" y2="14"/><line x1="9" y1="8" x2="15" y2="8"/><line x1="17" y1="16" x2="23" y2="16"/></svg>';
        case 'grid':
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/></svg>';
        case 'layers':
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/></svg>';
        case 'calendar':
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>';
        case 'list':
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>';
        case 'check-users':
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><polyline points="17 11 19 13 23 9"/></svg>';
        case 'chart':
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>';
        case 'mic':
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"/><path d="M19 10v2a7 7 0 0 1-14 0v-2"/><line x1="12" y1="19" x2="12" y2="23"/><line x1="8" y1="23" x2="16" y2="23"/></svg>';
        case 'file-plus':
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="12" y1="18" x2="12" y2="12"/><line x1="9" y1="15" x2="15" y2="15"/></svg>';
        case 'clipboard':
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><rect x="8" y="2" width="8" height="4" rx="1"/></svg>';
        case 'alert':
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>';
        case 'book':
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>';
        case 'message':
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>';
        case 'folder':
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>';
        case 'user-tie':
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>';
        case 'users':
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>';
        default:
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="4" width="20" height="16" rx="2"/><circle cx="8" cy="11" r="2"/><path d="M14 10h4"/><path d="M14 14h4"/></svg>';
    }
}
?>

<link href="../../assets/css/supervisor/supervisor-dashboard.css?v=sd2" rel="stylesheet">

<div class="sd-wrap">
    <!-- 1. Command Hero Header -->
    <section class="sd-hero">
        <div class="sd-hero-copy">
            <div class="sd-hero-kicker">
                <span class="sd-live-chip">
                    <span class="sd-pulse-dot" aria-hidden="true"></span>
                    <span>ترم فعال: <bdi dir="ltr"><?= htmlspecialchars($active_term_title, ENT_QUOTES, 'UTF-8') ?></bdi></span>
                </span>
                <span class="sd-date-chip"><?= htmlspecialchars($today_weekday_fa . '، ' . $today_jalali, ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <h1 class="sd-hero-title"><?= htmlspecialchars($greeting, ENT_QUOTES, 'UTF-8') ?>، <bdi dir="auto"><?= htmlspecialchars($sup_name, ENT_QUOTES, 'UTF-8') ?></bdi></h1>
            <p class="sd-hero-sub"><?= htmlspecialchars($today_type_label, ENT_QUOTES, 'UTF-8') ?> · نمای لحظه‌ای وضعیت آموزشی و کارهای امروز</p>
        </div>
        <div class="sd-hero-actions">
            <a href="eas.php" class="sd-btn sd-btn-primary">
                <?= sup_dash_svg('sliders') ?>
                <span>پنل EAS</span>
            </a>
            <a href="attendance.php" class="sd-btn sd-btn-ghost">
                <?= sup_dash_svg('check-users') ?>
                <span>Roll Call امروز</span>
            </a>
            <a href="messages.php" class="sd-btn sd-btn-ghost">
                <?= sup_dash_svg('message') ?>
                <span>پیام‌رسان</span>
                <?php if ($unread_messages > 0): ?>
                    <span class="sd-btn-badge"><?= $unread_messages ?></span>
                <?php endif; ?>
            </a>
        </div>
    </section>

    <!-- 2. Live KPI Bento Strip -->
    <section class="sd-kpi-grid" aria-label="آمار لحظه‌ای ترم">
        <a href="eas.php" class="sd-kpi-card sd-kpi-teal">
            <div class="sd-kpi-head">
                <span class="sd-kpi-label">کلاس‌های فعال ترم</span>
                <span class="sd-kpi-ico"><?= sup_dash_svg('calendar') ?></span>
            </div>
            <div class="sd-kpi-val"><?= number_format($total_classes) ?></div>
            <div class="sd-kpi-foot">
                <span><strong><?= count($today_classes) ?></strong> کلاس امروز</span>
                <?php if ($live_now_count > 0): ?>
                    <span class="sd-tag-live"><?= $live_now_count ?> در حال برگزاری</span>
                <?php endif; ?>
            </div>
        </a>

        <a href="students-info.php" class="sd-kpi-card sd-kpi-blue">
            <div class="sd-kpi-head">
                <span class="sd-kpi-label">زبان‌آموزان و اساتید</span>
                <span class="sd-kpi-ico"><?= sup_dash_svg('users') ?></span>
            </div>
            <div class="sd-kpi-val"><?= number_format($total_students) ?></div>
            <div class="sd-kpi-foot">
                <span>در <strong><?= $total_teachers ?></strong> استاد فعال این ترم</span>
            </div>
        </a>

        <a href="term-plan.php" class="sd-kpi-card sd-kpi-amber">
            <div class="sd-kpi-head">
                <span class="sd-kpi-label">ویس پلن کلی (QC)</span>
                <span class="sd-kpi-ico"><?= sup_dash_svg('mic') ?></span>
            </div>
            <div class="sd-kpi-val"><?= $voice_pct ?>%</div>
            <div class="sd-kpi-bar"><div class="sd-kpi-bar-fill is-amber" style="width:<?= $voice_pct ?>%;"></div></div>
            <div class="sd-kpi-foot">
                <span><?= $voice_done_count ?> از <?= $total_classes ?> کلاس</span>
                <?php if ($voice_missing_count > 0): ?>
                    <span class="sd-tag-warn"><?= $voice_missing_count ?> ثبت‌نشده</span>
                <?php else: ?>
                    <span class="sd-tag-ok">تکمیل ✓</span>
                <?php endif; ?>
            </div>
        </a>

        <a href="report-card.php" class="sd-kpi-card sd-kpi-crimson">
            <div class="sd-kpi-head">
                <span class="sd-kpi-label">کارنامه‌های تأییدشده</span>
                <span class="sd-kpi-ico"><?= sup_dash_svg('chart') ?></span>
            </div>
            <div class="sd-kpi-val"><?= $rc_pct ?>%</div>
            <div class="sd-kpi-bar"><div class="sd-kpi-bar-fill is-crimson" style="width:<?= $rc_pct ?>%;"></div></div>
            <div class="sd-kpi-foot">
                <span><?= $rc_confirmed ?> از <?= $rc_total ?> زبان‌آموز</span>
                <?php if ($rc_pending > 0): ?>
                    <span><?= $rc_pending ?> در انتظار</span>
                <?php endif; ?>
            </div>
        </a>
    </section>

    <!-- 3. Asymmetric Operational Grid: Today's Classes + Radar & Recent Messages -->
    <section class="sd-ops-grid">
        <!-- Today's Classes -->
        <div class="sd-panel sd-today-panel">
            <div class="sd-panel-head">
                <div>
                    <h2>کلاس‌های امروز</h2>
                    <p><?= count($today_classes) ?> کلاس در برنامه <?= htmlspecialchars($today_weekday_fa, ENT_QUOTES, 'UTF-8') ?></p>
                </div>
                <a href="eas.php" class="sd-link-more">مشاهده همه در EAS ←</a>
            </div>

            <?php if (empty($today_classes)): ?>
                <div class="sd-empty-box">
                    <div class="sd-empty-ico"><?= sup_dash_svg('calendar') ?></div>
                    <strong>امروز کلاس برنامه‌ریزی‌شده‌ای ثبت نشده است</strong>
                    <span>برای مشاهده تمام کلاس‌های ترم فعال وارد پنل EAS شوید.</span>
                </div>
            <?php else: ?>
                <div class="sd-class-list">
                    <?php foreach (array_slice($today_classes, 0, 10) as $cls): ?>
                        <div class="sd-class-row">
                            <div class="sd-class-main">
                                <div class="sd-class-title">
                                    <bdi dir="ltr"><?= htmlspecialchars((string)$cls['title'], ENT_QUOTES, 'UTF-8') ?></bdi>
                                    <?= $cls['_live_html'] ?>
                                    <?php if ((int)$cls['has_voice'] === 0): ?>
                                        <span class="sd-mini-warn" title="ویس پلن کلی ثبت نشده">بدون ویس</span>
                                    <?php endif; ?>
                                </div>
                                <div class="sd-class-meta">
                                    <span><bdi dir="ltr"><?= htmlspecialchars((string)($cls['teacher_name'] ?: 'بدون استاد'), ENT_QUOTES, 'UTF-8') ?></bdi></span>
                                    <span class="sd-dot-sep">·</span>
                                    <span class="sd-tabular"><bdi dir="ltr"><?= htmlspecialchars((string)($cls['schedule'] ?: '—'), ENT_QUOTES, 'UTF-8') ?></bdi></span>
                                    <span class="sd-dot-sep">·</span>
                                    <span class="sd-tabular"><?= (int)$cls['student_count'] ?> نفر</span>
                                </div>
                            </div>
                            <div class="sd-class-acts">
                                <a href="term-plan-details.php?class_id=<?= (int)$cls['id'] ?>" class="sd-row-btn" title="ترم‌پلن کلاس">پلن</a>
                                <?php if ((int)$cls['teacher_id'] > 0): ?>
                                    <a href="messages.php?user_id=<?= (int)$cls['teacher_id'] ?>" class="sd-row-btn is-teal" title="پیام خصوصی به استاد">پیام</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php if (count($today_classes) > 10): ?>
                    <div class="sd-panel-foot-note">
                        <a href="eas.php">نمایش <?= count($today_classes) - 10 ?> کلاس دیگر امروز در EAS ←</a>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <!-- Right Side Stack: Action Radar + Recent Messages -->
        <div class="sd-side-stack">
            <!-- Action Radar -->
            <div class="sd-panel">
                <div class="sd-panel-head">
                    <div>
                        <h2>رادار پیگیری سریع</h2>
                        <p>موارد نیازمند توجه در ترم جاری</p>
                    </div>
                </div>
                <div class="sd-radar-list">
                    <a href="messages.php" class="sd-radar-item <?= $unread_messages > 0 ? 'is-crimson' : 'is-ok' ?>">
                        <div class="sd-radar-ico"><?= sup_dash_svg('message') ?></div>
                        <div class="sd-radar-body">
                            <strong><?= $unread_messages > 0 ? ($unread_messages . ' پیام خوانده‌نشده در پیام‌رسان') : 'همه پیام‌ها خوانده شده‌اند' ?></strong>
                            <span>ورود به صندوق گفت‌وگوها و اعلان همگانی</span>
                        </div>
                    </a>

                    <a href="term-plan.php" class="sd-radar-item <?= $voice_missing_count > 0 ? 'is-amber' : 'is-ok' ?>">
                        <div class="sd-radar-ico"><?= sup_dash_svg('mic') ?></div>
                        <div class="sd-radar-body">
                            <strong><?= $voice_missing_count > 0 ? ($voice_missing_count . ' کلاس بدون ویس پلن کلی (QC)') : 'ویس پلن کلی همه کلاس‌ها ثبت شده ✓' ?></strong>
                            <span>بررسی ترم‌پلن و یادآوری به اساتید</span>
                        </div>
                    </a>

                    <a href="report-card.php" class="sd-radar-item <?= $rc_pending > 0 ? 'is-teal' : 'is-ok' ?>">
                        <div class="sd-radar-ico"><?= sup_dash_svg('chart') ?></div>
                        <div class="sd-radar-body">
                            <strong><?= $rc_pending > 0 ? ($rc_pending . ' کارنامه در انتظار تأیید نهایی') : 'تمام کارنامه‌های ترم تأیید شده‌اند ✓' ?></strong>
                            <span>مشاهده و تأیید نمرات مصاحبه</span>
                        </div>
                    </a>
                </div>
            </div>

            <!-- Recent Messenger Conversations -->
            <div class="sd-panel">
                <div class="sd-panel-head">
                    <div>
                        <h2>آخرین گفت‌وگوها</h2>
                        <p>پیام‌رسان داخلی آموزشگاه</p>
                    </div>
                    <a href="messages.php" class="sd-link-more">همه پیام‌ها ←</a>
                </div>
                <?php if (empty($recent_convs)): ?>
                    <div class="sd-empty-mini">هنوز گفت‌وگویی ثبت نشده است.</div>
                <?php else: ?>
                    <div class="sd-msg-list">
                        <?php foreach ($recent_convs as $cv): ?>
                            <a href="messages.php?conv_id=<?= (int)$cv['id'] ?>" class="sd-msg-row">
                                <div class="sd-msg-av"><?= htmlspecialchars(mb_substr((string)$cv['title'], 0, 1, 'UTF-8'), ENT_QUOTES, 'UTF-8') ?></div>
                                <div class="sd-msg-body">
                                    <div class="sd-msg-top">
                                        <strong><bdi dir="auto"><?= htmlspecialchars((string)$cv['title'], ENT_QUOTES, 'UTF-8') ?></bdi></strong>
                                        <?php if (!empty($cv['unread'])): ?>
                                            <span class="sd-msg-unread"><?= (int)$cv['unread'] ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <p><?= htmlspecialchars(mb_substr((string)($cv['last_message'] ?: $cv['subtitle'] ?: 'شروع گفت‌وگو…'), 0, 58, 'UTF-8'), ENT_QUOTES, 'UTF-8') ?></p>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <!-- 4. Compact Quick-Launch Modules -->
    <section class="sd-modules">
        <?php foreach ($tool_groups as $grp): ?>
            <div class="sd-mod-group sd-accent-<?= htmlspecialchars($grp['accent'], ENT_QUOTES, 'UTF-8') ?>">
                <div class="sd-mod-head">
                    <h3><?= htmlspecialchars($grp['title'], ENT_QUOTES, 'UTF-8') ?></h3>
                    <span class="sd-mod-en"><bdi dir="ltr"><?= htmlspecialchars($grp['en'], ENT_QUOTES, 'UTF-8') ?></bdi></span>
                </div>
                <div class="sd-mod-grid">
                    <?php foreach ($grp['items'] as $it): ?>
                        <a href="<?= htmlspecialchars($it['href'], ENT_QUOTES, 'UTF-8') ?>" class="sd-mod-card">
                            <span class="sd-mod-ico"><?= sup_dash_svg($it['icon']) ?></span>
                            <span class="sd-mod-txt">
                                <strong><bdi dir="ltr"><?= htmlspecialchars($it['title'], ENT_QUOTES, 'UTF-8') ?></bdi></strong>
                                <small><?= htmlspecialchars($it['sub'], ENT_QUOTES, 'UTF-8') ?></small>
                            </span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </section>
</div>

<?php require_once 'layout-end.php'; ?>
