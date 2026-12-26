<?php
// error_reporting(E_ALL);
// ini_set('display_errors', 1);
require_once __DIR__ . '/../../includes/auth.php';
require_once '../../includes/db.php';
require_once '../../includes/terms.php';
require_once '../../includes/class-live.php';
if (is_file(__DIR__ . '/../../includes/term-plan.php')) {
    require_once __DIR__ . '/../../includes/term-plan.php';
    try {
        term_plan_ensure_schema($pdo);
    } catch (Throwable $e) {
        error_log('term_plan bootstrap from layout: ' . $e->getMessage());
    }
} 
if (!function_exists('ghazal_error_report') && is_file(__DIR__ . '/../../includes/error-log.php')) {
    require_once __DIR__ . '/../../includes/error-log.php';
}
if (is_file(__DIR__ . '/../../includes/panel-robots.php')) {
    require_once __DIR__ . '/../../includes/panel-robots.php';
}
require_role('supervisor');
require_once __DIR__ . '/../../includes/panel-wallpaper.php';


$avatar_url = null;
$user_data = [];
if (isset($_SESSION['user_id'])) {
    $stmt = $pdo->prepare("SELECT avatar, full_name, username FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user_data = $stmt->fetch() ?: [];
    if ($user_data) {
        if (!isset($_SESSION['full_name']) && $user_data['full_name']) {
            $_SESSION['full_name'] = $user_data['full_name'];
        }
        if (!isset($_SESSION['username']) && !empty($user_data['username'])) {
            $_SESSION['username'] = $user_data['username'];
        }
        if (!isset($_SESSION['avatar']) && $user_data['avatar']) {
            $_SESSION['avatar'] = $user_data['avatar'];
        }
    }
}

$display_name = $_SESSION['full_name'] ?? 'کاربر';
$avatar_url = $_SESSION['avatar'] ?? null;
$panel_username = trim((string)($user_data['username'] ?? $_SESSION['username'] ?? ''));
$wall_class = 'lg-supervisor-landscape';
if (!isset($current_page) || $current_page === '') {
    $current_page = basename($_SERVER['PHP_SELF'] ?? '');
}
if (!isset($title) || $title === '') {
    $title = 'پنل آموزشی';
}
$lg_nav_aliases = [
    'session-plan-details.php' => 'session-plan.php',
    'term-plan-details.php' => 'term-plan.php',
    'term-plan-import.php' => 'term-plan.php',
    'term-plan-export.php' => 'term-plan.php',
    'term-plan-template.php' => 'term-plan.php',
    'assignment-file.php' => 'assignments.php',
];
if (isset($lg_nav_aliases[$current_page])) {
    $current_page = $lg_nav_aliases[$current_page];
}
$students_info_active = in_array($current_page, [
    'students-info.php',
    'students-info-view.php',
    'students-info-import.php',
    'students-info-export.php',
], true);
$teachers_info_active = in_array($current_page, [
    'teachers-info.php',
    'teachers-info-view.php',
], true);
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl" class="<?= htmlspecialchars($wall_class) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover, interactive-widget=resizes-content">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#0b0f19">
    <meta name="application-name" content="پنل غزال">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="پنل غزال">
    <link rel="manifest" href="manifest.json?v=pwa4" crossorigin="use-credentials">
    <link rel="icon" type="image/png" href="/assets/icons/favicon-32x32.png">
    <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png?v=4">
    <title>پنل غزال — <?= htmlspecialchars($title) ?></title>
    <style>
        html, body { background: #0b0f19; color: #f1f5f9; }
        @media (max-width: 991.98px) {
            #sidebar, .sidebar { display: none !important; }
            .mobile-sidebar:not(.show) { visibility: hidden !important; pointer-events: none !important; }
        }
    </style>
    <link href="/assets/css/bootstrap.rtl.min.css" rel="stylesheet">
    <link href="/assets/css/dashboard-style.css?v=<?= @filemtime(__DIR__ . '/../../assets/css/dashboard-style.css') ?: 1 ?>" rel="stylesheet">
    <link href="/assets/css/liquid-glass.css?v=lg27" rel="stylesheet">
    <link href="/assets/css/supervisor/supervisor-landscape.css?v=s4" rel="stylesheet">
    <link href="/assets/css/supervisor/supervisor-ai.css?v=a7" rel="stylesheet">
    <link href="/assets/css/pwa-native.css?v=pwa5" rel="stylesheet">
    <?php if (!empty($page_styles) && is_array($page_styles)): ?>
        <?php foreach ($page_styles as $_ps_href): ?>
    <link href="<?= htmlspecialchars($_ps_href, ENT_QUOTES, 'UTF-8') ?>" rel="stylesheet">
        <?php endforeach; ?>
    <?php endif; ?>
    
<style>
    body, input, button, select, textarea, .form-control {
       
    }
    html, body {
        max-width: 100%;
        overflow-x: hidden;
    }
    :root {
        --sidebar-width: 280px;
    }
    .dashboard-layout {
        display: flex;
        min-height: 100vh;
        width: 100%;
        max-width: 100%;
        background: transparent;
        overflow-x: hidden;
    }
    .main-content {
        padding: 10px;
        transition: padding 0.3s ease;
        min-height: 100vh;
        min-width: 0;
        max-width: 100%;
        overflow-x: hidden;
    }
    .sidebar {
        display: flex;
        flex-direction: column;
        width: var(--sidebar-width);
        z-index: 1000;
        position: sticky;
        top: 0;
        height: 100vh;
        max-height: 100dvh;
        overflow: hidden;
        flex-shrink: 0;
    }
    .sidebar-header {
        padding: 24px 20px;
        color: white;
        text-align: center;
    }
    .sidebar-nav {
        padding: 16px 0 28px;
        flex: 1 1 auto;
        min-height: 0;
        overflow-y: auto;
        overflow-x: hidden;
        -webkit-overflow-scrolling: touch;
    }
    .nav-icon svg {
        width: 22px;
        height: 22px;
        display: block;
    }
    .sidebar-nav .nav-item {
        padding: 14px 24px;
        display: flex;
        align-items: center;
        gap: 12px;
        color: #fff;
        text-decoration: none;
        border-right: 3px solid transparent;
        transition: all 0.2s;
        flex-shrink: 0;
    }
    .nav-icon {
        font-size: 1.4rem;
        width: 28px;
        text-align: center;
    }
    
    /* ============= Navbar موبایل ============= */
    .mobile-navbar {
        padding: 12px 0;
        position: sticky;
        top: 0;
        z-index: 1000;
    }
    .btn-menu {
        background: rgba(255,255,255,0.2);
        border: none;
        width: 40px;
        height: 40px;
        border-radius: 8px;
        color: white;
        font-size: 1.2rem;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: all 0.2s;
    }
    .btn-menu:hover {
        background: rgba(255,255,255,0.3);
        transform: scale(1.05);
    }
    .navbar-brand {
        margin: 0 auto;
        text-align: center;
        color: white !important;
        font-weight: bold;
        font-size: 1.25rem;
    }
    .main-content-wrapper {
        background: transparent;
        background-image: none !important;
        flex: 1;
        min-width: 0;
        max-width: 100%;
        height: 100vh;
        overflow-y: auto;
        overflow-x: hidden;
    }
    /* ============= منوی موبایل overlay ============= */
    .mobile-sidebar {
        position: fixed;
        top: 0;
        right: -280px;
        left: auto;
        width: 280px;
        height: 100vh;
        transform: none;
        transition: right 0.3s ease;
        z-index: 1040;
        overflow-y: auto;
    }
    .mobile-sidebar.show {
        right: 0;
        transform: none;
    }
    .mobile-sidebar .sidebar-header {
        padding: 20px 16px;
    }
    .mobile-sidebar .nav-item {
        padding: 10px 20px;
        font-size: 0.95rem;
    }
    
    /* ============= ماسک پس‌زمینه ============= */
    .sidebar-backdrop {
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: rgba(0,0,0,0.5);
        z-index: 1000;
        display: none;
    }
    .sidebar-backdrop.show {
        display: block;
    }
    
    /* ============= تنظیمات responsive ============= */
    @media (max-width: 991.98px) {    
        .sidebar {
            display: none !important;
        }
        .main-content {
            padding: 12px 10px 28px;
        }
        .dashboard-header {
            flex-wrap: wrap;
            gap: 10px;
        }
        .dashboard-header h1,
        .main-content h1 {
            font-size: clamp(1.2rem, 6vw, 1.7rem);
            line-height: 1.25;
            word-break: break-word;
            overflow-wrap: anywhere;
            white-space: normal;
            max-width: 100%;
        }
        .nav-tabs {
            flex-wrap: wrap;
            overflow: visible;
        }
        .nav-tabs .nav-link {
            white-space: nowrap;
        }
        .card,
        .term-management-card,
        .edu-cal-card {
            max-width: 100%;
            min-width: 0;
        }
        .title-nav {
            font-size: 0.95rem;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
    }
    

</style>

<script>
 if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('sw.js')
            .then(registration => {
                console.log('SW registered: ', registration.scope);
            })
            .catch(registrationError => {
                console.log('SW registration failed: ', registrationError);
            });
    });
    }
</script>
</head>
<body class="lg-app <?= htmlspecialchars($wall_class) ?>">
    <div class="lg-orbs" aria-hidden="true">
        <span class="lg-orb lg-orb-a"></span>
        <span class="lg-orb lg-orb-b"></span>
        <span class="lg-orb lg-orb-c"></span>
    </div>
    <?php require_once __DIR__ . '/../../includes/welcome-overlay.php'; ?>
    <nav class="mobile-navbar d-lg-none">
        <div class="container-fluid">
            <div class="d-flex justify-content-between align-items-center w-100">
                <div class="col">            
                   <button class="btn btn-menu" id="mobileMenuToggle">
                    ☰
                </button>
                </div>
                <div class="title-nav col text-center"><?= $title ?></div>
                <div class="col "><img class="float-end" width="40" height="40" src="../../assets/icons/android-chrome-192x192.png">
                </div>
            </div>
        </div>
    </nav>

    <div class="dashboard-layout">
        <div class="sidebar d-none d-lg-block" id="sidebar">
            <div class="sidebar-header text-center py-4 px-2">
                <div class="position-relative d-inline-block mb-2">
                    <img src="<?= $avatar_url ? htmlspecialchars($avatar_url) : '../../uploads/avatars/daweid-icon-7797704_640.png' ?>" 
                         alt="عکس سوپروایزر" 
                         class="rounded-circle" 
                         width="80" height="80"
                         style="object-fit: cover;">
                </div>
                <div class="text-white mt-1">
                    <div class="fw-bold fs-6"><?= htmlspecialchars($display_name) ?></div>
                    <small class="opacity-90">Supervisor</small>
                </div>
            </div>
           
                        <div class="sidebar-nav">
                <a href="index.php" class="nav-item <?= $current_page == 'index.php' ? 'active' : '' ?>">
                    <span class="nav-icon">🏠</span> Dashboard
                </a>
                <a href="ai-assistance.php" class="nav-item <?= $current_page == 'ai-assistance.php' ? 'active' : '' ?>">
                    <span class="nav-icon">💬</span> AI Assistant
                </a>
                <a href="eas.php" class="nav-item <?= $current_page == 'eas.php' ? 'active' : '' ?>">
                    <span class="nav-icon">📋</span> EAS
                </a>
                <a href="my-interviews.php" class="nav-item <?= $current_page == 'my-interviews.php' ? 'active' : '' ?>">
                    <span class="nav-icon">🎙️</span> My Interviews
                </a>
                <a href="classes.php" class="nav-item <?= $current_page == 'classes.php' ? 'active' : '' ?>">
                    <span class="nav-icon">📚</span> Class Portfolio
                </a>
                <a href="attendance.php" class="nav-item <?= $current_page == 'attendance.php' ? 'active' : '' ?>">
                    <span class="nav-icon">👥</span> Roll Call
                </a>
                <a href="report-card.php" class="nav-item <?= $current_page == 'report-card.php' ? 'active' : '' ?>">
                    <span class="nav-icon">📊</span> Report Card
                </a>
                <a href="assignments.php" class="nav-item <?= $current_page == 'assignments.php' ? 'active' : '' ?>">
                    <span class="nav-icon">📎</span> Assignments
                </a>
                <a href="term-plan.php" class="nav-item <?= $current_page == 'term-plan.php' ? 'active' : '' ?>">
                    <span class="nav-icon">🗓️</span> Term Plan
                </a>
                <a href="quiz-books.php" class="nav-item <?= $current_page == 'quiz-books.php' ? 'active' : '' ?>">
                    <span class="nav-icon">📚</span> Coursebooks
                </a>
                <a href="study-plan.php" class="nav-item <?= $current_page == 'study-plan.php' ? 'active' : '' ?>">
                    <span class="nav-icon">📚</span> Study Plan
                </a>
                <a href="error-gravity.php" class="nav-item <?= $current_page == 'error-gravity.php' ? 'active' : '' ?>">
                    <span class="nav-icon">⚠️</span> Error Gravity
                </a>
                <a href="observation-forms.php" class="nav-item <?= $current_page == 'observation-forms.php' ? 'active' : '' ?>">
                    <span class="nav-icon">📋</span> Observation Forms
                </a>

                <a href="users.php" class="nav-item <?= $current_page == 'users.php' ? 'active' : '' ?>">
                    <span class="nav-icon">👥</span> Users' Classification
                </a>
                <a href="students-info.php" class="nav-item <?= !empty($students_info_active) ? 'active' : '' ?>">
                    <span class="nav-icon">🗂️</span> Students' Information
                </a>
                <a href="teachers-info.php" class="nav-item <?= !empty($teachers_info_active) ? 'active' : '' ?>">
                    <span class="nav-icon">👩‍🏫</span> Teachers' Information
                </a>
                <a href="terms.php" class="nav-item <?= $current_page == 'terms.php' ? 'active' : '' ?>">
                    <span class="nav-icon">🗓️</span> Terms & Classes
                </a>
                <a href="qc.php" class="nav-item <?= $current_page == 'qc.php' ? 'active' : '' ?>">
                    <span class="nav-icon">⭐</span> Teachers' QC
                </a>
                <a href="messages.php" class="nav-item <?= $current_page == 'messages.php' ? 'active' : '' ?>">
                    <span class="nav-icon">✉️</span> Messages
                </a>
                <a href="sms-center.php" class="nav-item <?= $current_page == 'sms-center.php' ? 'active' : '' ?>">
                    <span class="nav-icon">💬</span> SMS Center
                </a>
                <hr class="my-2 mx-3">
                <a href="../../logout.php" class="nav-item">
                    <span class="nav-icon">🚪</span> Exit
                </a>
            </div>
        </div>
        
        <div class="mobile-sidebar d-lg-none" id="mobileSidebar">
            <div class="sidebar-header text-center py-4 px-2">
                <div class="position-relative d-inline-block mb-2">
                    <img src="<?= $avatar_url ? htmlspecialchars($avatar_url) : '../../uploads/avatars/daweid-icon-7797704_640.png' ?>" 
                         alt="عکس سوپروایزر" 
                         class="rounded-circle" 
                         width="60" height="60"
                         style="object-fit: cover;">
                </div>
                <div class="text-white mt-1">
                    <div class="fw-bold fs-6"><?= htmlspecialchars($display_name) ?></div>
                    <small class="opacity-90">Supervisor</small>
                </div>
            </div>
            
                        <div class="sidebar-nav">
                <a href="index.php" class="nav-item <?= $current_page == 'index.php' ? 'active' : '' ?>">
                    <span class="nav-icon">🏠</span> Dashboard
                </a>
                <a href="ai-assistance.php" class="nav-item <?= $current_page == 'ai-assistance.php' ? 'active' : '' ?>">
                    <span class="nav-icon">💬</span> AI Assistant
                </a>
                <a href="eas.php" class="nav-item <?= $current_page == 'eas.php' ? 'active' : '' ?>">
                    <span class="nav-icon">📋</span> EAS
                </a>
                <a href="my-interviews.php" class="nav-item <?= $current_page == 'my-interviews.php' ? 'active' : '' ?>">
                    <span class="nav-icon">🎙️</span> My Interviews
                </a>
                <a href="classes.php" class="nav-item <?= $current_page == 'classes.php' ? 'active' : '' ?>">
                    <span class="nav-icon">📚</span> Class Portfolio
                </a>
                <a href="attendance.php" class="nav-item <?= $current_page == 'attendance.php' ? 'active' : '' ?>">
                    <span class="nav-icon">👥</span> Roll Call
                </a>
                <a href="report-card.php" class="nav-item <?= $current_page == 'report-card.php' ? 'active' : '' ?>">
                    <span class="nav-icon">📊</span> Report Card
                </a>
                <a href="assignments.php" class="nav-item <?= $current_page == 'assignments.php' ? 'active' : '' ?>">
                    <span class="nav-icon">📎</span> Assignments
                </a>
                <a href="term-plan.php" class="nav-item <?= $current_page == 'term-plan.php' ? 'active' : '' ?>">
                    <span class="nav-icon">🗓️</span> Term Plan
                </a>
                <a href="quiz-books.php" class="nav-item <?= $current_page == 'quiz-books.php' ? 'active' : '' ?>">
                    <span class="nav-icon">📚</span> Coursebooks
                </a>
                <a href="study-plan.php" class="nav-item <?= $current_page == 'study-plan.php' ? 'active' : '' ?>">
                    <span class="nav-icon">📚</span> Study Plan
                </a>
                <a href="error-gravity.php" class="nav-item <?= $current_page == 'error-gravity.php' ? 'active' : '' ?>">
                    <span class="nav-icon">⚠️</span> Error Gravity
                </a>
                <a href="observation-forms.php" class="nav-item <?= $current_page == 'observation-forms.php' ? 'active' : '' ?>">
                    <span class="nav-icon">📋</span> Observation Forms
                </a>

                <a href="users.php" class="nav-item <?= $current_page == 'users.php' ? 'active' : '' ?>">
                    <span class="nav-icon">👥</span> Users' Classification
                </a>
                <a href="students-info.php" class="nav-item <?= !empty($students_info_active) ? 'active' : '' ?>">
                    <span class="nav-icon">🗂️</span> Students' Information
                </a>
                <a href="teachers-info.php" class="nav-item <?= !empty($teachers_info_active) ? 'active' : '' ?>">
                    <span class="nav-icon">👩‍🏫</span> Teachers' Information
                </a>
                <a href="terms.php" class="nav-item <?= $current_page == 'terms.php' ? 'active' : '' ?>">
                    <span class="nav-icon">🗓️</span> Terms & Classes
                </a>
                <a href="qc.php" class="nav-item <?= $current_page == 'qc.php' ? 'active' : '' ?>">
                    <span class="nav-icon">⭐</span> Teachers' QC
                </a>
                <a href="messages.php" class="nav-item <?= $current_page == 'messages.php' ? 'active' : '' ?>">
                    <span class="nav-icon">✉️</span> Messages
                </a>
                <a href="sms-center.php" class="nav-item <?= $current_page == 'sms-center.php' ? 'active' : '' ?>">
                    <span class="nav-icon">💬</span> SMS Center
                </a>
                <hr class="my-2 mx-3">
                <a href="../../logout.php" class="nav-item">
                    <span class="nav-icon">🚪</span> Exit
                </a>
            </div>
        </div>
        
        <script src="/assets/js/bootstrap.min.js"></script>
        <div class="main-content-wrapper">
            <div class="main-content supervisor-main-content">
                <?php if (!empty($title) && ($current_page ?? '') !== 'ai-assistance.php'): ?>
                    <div class="d-flex justify-content-between align-items-center mb-4">
                    </div>
                <?php endif; ?>