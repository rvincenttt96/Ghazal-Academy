<?php
require_once '../../includes/auth.php';
require_once '../../includes/db.php';
require_once '../../includes/terms.php';
require_once '../../includes/class-live.php';
if (!function_exists('ghazal_error_report') && is_file(__DIR__ . '/../../includes/error-log.php')) {
    require_once __DIR__ . '/../../includes/error-log.php';
}
if (is_file(__DIR__ . '/../../includes/panel-robots.php')) {
    require_once __DIR__ . '/../../includes/panel-robots.php';
}
require_role('teacher');
require_once __DIR__ . '/../../includes/panel-wallpaper.php';

$avatar_url = null;
$user_data = [];
if (isset($_SESSION['user_id'])) {
    $stmt = $pdo->prepare("SELECT avatar, full_name, username FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user_data = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    if ($user_data) {
        if (!empty($user_data['full_name'])) {
            $_SESSION['full_name'] = $user_data['full_name'];
        }
        if (!empty($user_data['username'])) {
            $_SESSION['username'] = $user_data['username'];
        }
        if (isset($user_data['avatar']) && $user_data['avatar'] !== '') {
            $_SESSION['avatar'] = $user_data['avatar'];
        }
    }
}

$display_name = $_SESSION['full_name'] ?? 'مدرس';
$avatar_url = !empty($user_data['avatar']) ? $user_data['avatar'] : ($_SESSION['avatar'] ?? null);
$panel_username = trim((string)($user_data['username'] ?? $_SESSION['username'] ?? ''));
$wall = ghazal_panel_wallpaper($panel_username);
$wall_class = $wall['class'] ?? '';
$moon_theme = ($wall_class === 'lg-moon-5011');
if (!isset($title) || $title === '') {
    $title = 'پنل مدرس';
}
if (!isset($current_page) || $current_page === '') {
    $current_page = basename($_SERVER['PHP_SELF'] ?? '');
}
$lg_nav_aliases = [
    'attendance-students.php' => 'attendance.php',
    'save-attendance.php' => 'attendance.php',
    'homework.php' => 'assignments.php',
    'homework-students.php' => 'assignments.php',
    'save-homework.php' => 'assignments.php',
    'assignment-file.php' => 'assignments.php',
    'class-students.php' => 'classes.php',
    'remarks.php' => 'classes.php',
    'session-plan.php' => 'term-plan.php',
    'session-plan-details.php' => 'term-plan.php',
    'term-plan-details.php' => 'term-plan.php',
    'observation-form-view.php' => 'observation-forms.php',
];
if (isset($lg_nav_aliases[$current_page])) {
    $current_page = $lg_nav_aliases[$current_page];
}

$teacher_nav_items = [
    [
        'id' => 'dashboard',
        'url' => 'index.php',
        'title' => 'داشبورد',
        'active' => ($current_page === 'index.php'),
        'icon' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640"><path opacity=".4" fill="currentColor" d="M144.5 266.2L144.5 512C144.5 529.7 158.8 544 176.5 544L240.5 544L240.5 432C240.5 396.7 269.2 368 304.5 368L336.5 368C371.8 368 400.5 396.7 400.5 432L400.5 544L464.5 544C482.2 544 496.5 529.7 496.5 512L496.5 266.2L320.5 101.9L144.5 266.2z"/><path fill="currentColor" d="M309.6 68.3C315.7 62.6 325.3 62.6 331.4 68.3L571.4 292.3C577.9 298.3 578.2 308.5 572.2 314.9C566.2 321.3 556 321.7 549.6 315.7L528.5 296L528.5 512C528.5 547.3 499.8 576 464.5 576L176.5 576C141.2 576 112.5 547.3 112.5 512L112.5 296L91.4 315.7C84.9 321.7 74.8 321.4 68.8 314.9C62.8 308.4 63.1 298.3 69.6 292.3L309.6 68.3z"/></svg>',
    ],
    [
        'id' => 'classes',
        'url' => 'classes.php',
        'title' => 'کلاس‌های من',
        'active' => ($current_page === 'classes.php'),
        'icon' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512"><path opacity=".4" fill="currentColor" d="M32 96l0 320c0 17.7 14.3 32 32 32l320 0c17.7 0 32-14.3 32-32l0-320c0-17.7-14.3-32-32-32L64 64C46.3 64 32 78.3 32 96z"/><path fill="currentColor" d="M64 64C46.3 64 32 78.3 32 96l0 320c0 17.7 14.3 32 32 32l320 0c17.7 0 32-14.3 32-32l0-320c0-17.7-14.3-32-32-32L64 64zM0 96C0 60.7 28.7 32 64 32l320 0c35.3 0 64 28.7 64 64l0 320c0 35.3-28.7 64-64 64L64 480c-35.3 0-64-28.7-64-64L0 96zm104 64a24 24 0 1 1 48 0 24 24 0 1 1 -48 0zm88 0c0-8.8 7.2-16 16-16l128 0c8.8 0 16 7.2 16 16s-7.2 16-16 16l-128 0c-8.8 0-16-7.2-16-16zm0 96c0-8.8 7.2-16 16-16l128 0c8.8 0 16 7.2 16 16s-7.2 16-16 16l-128 0c-8.8 0-16-7.2-16-16zm0 96c0-8.8 7.2-16 16-16l128 0c8.8 0 16 7.2 16 16s-7.2 16-16 16l-128 0c-8.8 0-16-7.2-16-16z"/></svg>',
    ],
    [
        'id' => 'attendance',
        'url' => 'attendance.php',
        'title' => 'حضور و غیاب',
        'active' => ($current_page === 'attendance.php'),
        'icon' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640"><path opacity=".4" fill="currentColor" d="M48.5 576C57.3 576 64.5 568.8 64.5 560L64.5 544C64.5 464.5 129 400 208.5 400L304.5 400C384 400 448.5 464.5 448.5 544L448.5 560C448.5 568.8 455.7 576 464.5 576L48.5 576zM352.5 192C352.5 245 309.5 288 256.5 288C203.5 288 160.5 245 160.5 192C160.5 139 203.5 96 256.5 96C309.5 96 352.5 139 352.5 192z"/><path fill="currentColor" d="M304.5 368C401.7 368 480.5 446.8 480.5 544L480.5 560C480.5 568.8 473.3 576 464.5 576C455.7 576 448.5 568.8 448.5 560L448.5 544C448.5 464.5 384 400 304.5 400L208.5 400C129 400 64.5 464.5 64.5 544L64.5 560C64.5 568.8 57.3 576 48.5 576C39.7 576 32.5 568.8 32.5 560L32.5 544C32.5 446.8 111.3 368 208.5 368L304.5 368zM595.6 170.2C600.8 163.1 610.8 161.5 617.9 166.7C625 171.9 626.6 181.9 621.4 189L515.8 334.2C513 338 508.7 340.4 504 340.7C499.3 341 494.7 339.3 491.4 335.9L437 279.6C430.9 273.2 431 263.1 437.4 257C443.8 250.9 453.9 251.1 460 257.4L501.2 300L595.6 170.2z"/></svg>',
    ],
    [
        'id' => 'assignments',
        'url' => 'assignments.php',
        'title' => 'تکالیف کلاسی',
        'active' => ($current_page === 'assignments.php'),
        'icon' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 384 512"><path opacity=".4" fill="currentColor" d="M64 0C28.7 0 0 28.7 0 64L0 448c0 35.3 28.7 64 64 64l256 0c35.3 0 64-28.7 64-64l0-288-96 0c-17.7 0-32-14.3-32-32L256 0 64 0z"/><path fill="currentColor" d="M256 0l0 96c0 17.7 14.3 32 32 32l96 0L256 0zM136 240c-13.3 0-24 10.7-24 24s10.7 24 24 24l48 0 0 72c0 13.3 10.7 24 24 24s24-10.7 24-24l0-72 48 0c13.3 0 24-10.7 24-24s-10.7-24-24-24l-48 0 0-48c0-13.3-10.7-24-24-24s-24 10.7-24 24l0 48-48 0z"/></svg>',
    ],
    [
        'id' => 'quiz-scores',
        'url' => 'quiz-scores.php',
        'title' => 'نمرات و کارنامه',
        'active' => ($current_page === 'quiz-scores.php'),
        'icon' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512"><path opacity=".4" fill="currentColor" d="M32 256l0 144c0 26.5 21.5 48 48 48l368 0 0-80c0 8.8-7.2 16-16 16s-16-7.2-16-16l0-265.6-54.4 76.2c-6 8.4-15.7 13.4-26 13.4l-6.7 0c-5.8 0-11.5-1.6-16.5-4.6L256 153.6 256 368c0 8.8-7.2 16-16 16s-16-7.2-16-16l0-201.6-54.4 76.2c-6 8.4-15.7 13.4-26 13.4L32 256z"/><path fill="currentColor" d="M16 32c8.8 0 16 7.2 16 16l0 352c0 26.5 21.5 48 48 48l416 0c8.8 0 16 7.2 16 16s-7.2 16-16 16L80 480c-44.2 0-80-35.8-80-80L0 48c0-8.8 7.2-16 16-16zM144 256c8.8 0 16 7.2 16 16l0 96c0 8.8-7.2 16-16 16s-16-7.2-16-16l0-96c0-8.8 7.2-16 16-16zM256 144l0 224c0 8.8-7.2 16-16 16s-16-7.2-16-16l0-224c0-8.8 7.2-16 16-16s16 7.2 16 16zm80 48c8.8 0 16 7.2 16 16l0 160c0 8.8-7.2 16-16 16s-16-7.2-16-16l0-160c0-8.8 7.2-16 16-16zM448 80l0 288c0 8.8-7.2 16-16 16s-16-7.2-16-16l0-288c0-8.8 7.2-16 16-16s16 7.2 16 16z"/></svg>',
    ],
    [
        'id' => 'quiz-builder',
        'url' => 'quiz-builder.php',
        'title' => 'آزمون‌ساز',
        'active' => ($current_page === 'quiz-builder.php'),
        'icon' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 384 512"><path opacity=".4" fill="currentColor" d="M64 0C28.7 0 0 28.7 0 64L0 448c0 35.3 28.7 64 64 64l256 0c35.3 0 64-28.7 64-64l0-288-96 0c-17.7 0-32-14.3-32-32L256 0 64 0z"/><path fill="currentColor" d="M256 0l0 96c0 17.7 14.3 32 32 32l96 0L256 0zM88 256c0-13.3 10.7-24 24-24l160 0c13.3 0 24 10.7 24 24s-10.7 24-24 24l-160 0c-13.3 0-24-10.7-24-24zm24 72c-13.3 0-24 10.7-24 24s10.7 24 24 24l160 0c13.3 0 24-10.7 24-24s-10.7-24-24-24l-160 0z"/></svg>',
    ],
    [
        'id' => 'term-plan',
        'url' => 'term-plan.php',
        'title' => 'طرح درس (Term Plan)',
        'active' => ($current_page === 'term-plan.php'),
        'icon' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512"><path opacity=".4" fill="currentColor" d="M32 96c0-35.3 28.7-64 64-64l96 0c35.3 0 64 28.7 64 64l0 96c0 35.3-28.7 64-64 64l-96 0c-35.3 0-64-28.7-64-64L32 96z"/><path fill="currentColor" d="M256 96c0-35.3 28.7-64 64-64l96 0c35.3 0 64 28.7 64 64l0 96c0 35.3-28.7 64-64 64l-96 0c-35.3 0-64-28.7-64-64l0-96zM32 320c0-35.3 28.7-64 64-64l96 0c35.3 0 64 28.7 64 64l0 96c0 35.3-28.7 64-64 64l-96 0c-35.3 0-64-28.7-64-64l0-96zm224 0c0-35.3 28.7-64 64-64l96 0c35.3 0 64 28.7 64 64l0 96c0 35.3-28.7 64-64 64l-96 0c-35.3 0-64-28.7-64-64l0-96z"/></svg>',
    ],
    [
        'id' => 'qc',
        'url' => 'qc.php',
        'title' => 'کنترل کیفیت (QC)',
        'active' => ($current_page === 'qc.php'),
        'icon' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 576 512"><path opacity=".4" fill="currentColor" d="M316.9 18C311.6 7 300.4 0 288.1 0s-23.4 7-28.8 18L195 150.3 51.4 171.5c-12 1.8-22 10.2-25.7 21.7s-.7 24.2 7.9 32.7L137.8 329 113.2 474.7c-2 12 3 24.2 12.9 31.3s23 8 33.8 2.3l128.3-68.5 128.3 68.5c10.8 5.7 23.9 4.9 33.8-2.3s14.9-19.3 12.9-31.3L438.5 329 542.7 225.9c8.6-8.5 11.7-21.2 7.9-32.7s-13.7-19.9-25.7-21.7L381.2 150.3 316.9 18z"/><path fill="currentColor" d="M288.1 0c12.3 0 23.5 7 28.8 18l64.3 132.3 143.6 21.2c12 1.8 22 10.2 25.7 21.7s.7 24.2-7.9 32.7L438.5 329l24.6 145.7c2 12-3 24.2-12.9 31.3s-23 8-33.8 2.3L288.1 439.8 288.1 0z"/></svg>',
    ],
    [
        'id' => 'observation-forms',
        'url' => 'observation-forms.php',
        'title' => 'فرم‌های نظارت (TOC)',
        'active' => ($current_page === 'observation-forms.php'),
        'icon' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512"><path opacity=".4" fill="currentColor" d="M32 64l0 384c0 17.7 14.3 32 32 32l256 0c17.7 0 32-14.3 32-32l0-256-96 0c-35.3 0-64-28.7-64-64l0-96-128 0C46.3 32 32 46.3 32 64z"/><path fill="currentColor" d="M64 0C28.7 0 0 28.7 0 64L0 448c0 35.3 28.7 64 64 64l256 0c35.3 0 64-28.7 64-64l0-261.5c0-17-6.7-33.3-18.7-45.3L242.7 18.7C230.7 6.7 214.5 0 197.5 0L64 0zm48 256c-8.8 0-16 7.2-16 16s7.2 16 16 16l160 0c8.8 0 16-7.2 16-16s-7.2-16-16-16l-160 0zm0 96c-8.8 0-16 7.2-16 16s7.2 16 16 16l160 0c8.8 0 16-7.2 16-16s-7.2-16-16-16l-160 0z"/></svg>',
    ],
    [
        'id' => 'error-gravity',
        'url' => 'error-gravity.php',
        'title' => 'تخلفات و تذکرات',
        'active' => ($current_page === 'error-gravity.php'),
        'icon' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512"><path opacity=".4" fill="currentColor" d="M32 256a224 224 0 1 0 448 0 224 224 0 1 0 -448 0z"/><path fill="currentColor" d="M256 512a256 256 0 1 1 0-512 256 256 0 1 1 0 512zm0-480a224 224 0 1 0 0 448 224 224 0 1 0 0-448zm0 352a24 24 0 1 1 0-48 24 24 0 1 1 0 48zm0-256c13.5 0 24.3 11.4 23.5 24.9l-7.6 136c-.5 8.5-7.5 15.1-16 15.1s-15.5-6.6-16-15.1l-7.6-136c-.8-13.5 10-24.9 23.5-24.9z"/></svg>',
    ],
    [
        'id' => 'material',
        'url' => 'material.php',
        'title' => 'منابع آموزشی (Material)',
        'active' => ($current_page === 'material.php'),
        'icon' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 512"><path opacity=".4" fill="currentColor" d="M144 480c-79.5 0-144-64.5-144-144c0-67.9 47.1-124.8 110.8-140.2C130.6 84.8 217.9 0 320 0c102.1 0 189.4 84.8 209.2 195.8C592.9 211.2 640 268.1 640 336c0 79.5-64.5 144-144 144l-352 0z"/><path fill="currentColor" d="M308.7 203.3c6.2-6.2 16.4-6.2 22.6 0l80 80c6.2 6.2 6.2 16.4 0 22.6s-16.4 6.2-22.6 0L336 253.3V384c0 8.8-7.2 16-16 16s-16-7.2-16-16V253.3l-52.7 52.7c-6.2 6.2-16.4 6.2-22.6 0s-6.2-16.4 0-22.6l80-80z"/></svg>',
    ],
    [
        'id' => 'messages',
        'url' => 'messages.php',
        'title' => 'پیام‌رسان و اطلاعیه‌ها',
        'active' => ($current_page === 'messages.php'),
        'icon' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512"><path opacity=".4" fill="currentColor" d="M32 128l0 224c0 35.3 28.7 64 64 64l40 0c13.3 0 24 10.7 24 24l0 68 112-84c6.9-5.2 15.3-8 24-8l120 0c35.3 0 64-28.7 64-64l0-224c0-35.3-28.7-64-64-64L96 64c-35.3 0-64 28.7-64 64z"/><path fill="currentColor" d="M179.2 533.6l112-84c1.4-1 3.1-1.6 4.8-1.6l120 0c53 0 96-43 96-96l0-224c0-53-43-96-96-96L96 32C43 32 0 75 0 128L0 352c0 53 43 96 96 96l32 0 0 68c0 15.5 12.5 28 28 28 6.1 0 12-2 16.8-5.6l6.4-4.8z"/></svg>',
    ],
    [
        'id' => 'profile',
        'url' => 'profile.php',
        'title' => 'پروفایل',
        'active' => ($current_page === 'profile.php'),
        'icon' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 576 512"><path opacity=".4" fill="currentColor" d="M32 96l0 320c0 17.7 14.3 32 32 32l448 0c17.7 0 32-14.3 32-32l0-320c0-17.7-14.3-32-32-32L64 64C46.3 64 32 78.3 32 96z"/><path fill="currentColor" d="M64 32C28.7 32 0 60.7 0 96L0 416c0 35.3 28.7 64 64 64l448 0c35.3 0 64-28.7 64-64l0-320c0-35.3-28.7-64-64-64L64 32zm96 160a32 32 0 1 1 64 0 32 32 0 1 1 -64 0zm96 0a64 64 0 1 0 -128 0 64 64 0 1 0 128 0zM112 368c0-26.5 21.5-48 48-48l64 0c26.5 0 48 21.5 48 48 0 8.8 7.2 16 16 16s16-7.2 16-16c0-44.2-35.8-80-80-80l-64 0c-44.2 0-80 35.8-80 80 0 8.8 7.2 16 16 16s16-7.2 16-16zM352 160c-8.8 0-16 7.2-16 16s7.2 16 16 16l128 0c8.8 0 16-7.2 16-16s-7.2-16-16-16l-128 0zm0 96c-8.8 0-16 7.2-16 16s7.2 16 16 16l128 0c8.8 0 16-7.2 16-16s-7.2-16-16-16l-128 0z"/></svg>',
    ],
];
$teacher_exit_icon = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640"><path opacity=".4" fill="currentColor" d="M259.3 320L384 444.7L384 368C384 359.2 391.2 352 400 352L528 352C536.8 352 544 344.8 544 336L544 304C544 295.2 536.8 288 528 288L400 288C391.2 288 384 280.8 384 272L384 195.3L259.3 320z"/><path fill="currentColor" d="M375 159L231 303C221.6 312.4 221.6 327.6 231 336.9L375 481C381.9 487.9 392.2 489.9 401.2 486.2C410.2 482.5 416 473.7 416 464L416 384L528 384C554.5 384 576 362.5 576 336L576 304C576 277.5 554.5 256 528 256L416 256L416 176C416 166.3 410.2 157.5 401.2 153.8C392.2 150.1 381.9 152.2 375 159zM240 512L160 512C124.7 512 96 483.3 96 448L96 192C96 156.7 124.7 128 160 128L240 128C248.8 128 256 120.8 256 112C256 103.2 248.8 96 240 96L160 96C107 96 64 139 64 192L64 448C64 501 107 544 160 544L240 544C248.8 544 256 536.8 256 528C256 519.2 248.8 512 240 512z"/></svg>';
$avatar_src = ($avatar_url && trim((string)$avatar_url) !== '') ? $avatar_url : '../../uploads/avatars/daweid-icon-7797704_640.png';
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl"<?= $wall_class !== '' ? ' class="' . htmlspecialchars($wall_class, ENT_QUOTES, 'UTF-8') . '"' : '' ?>>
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
    <title>پنل غزال — <?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></title>
    <style>
        html, body { background: #0b0f19; color: #f1f5f9; }
        @media (max-width: 991.98px) {
            #sidebar, .sidebar { display: none !important; }
            .mobile-sidebar:not(.show) { visibility: hidden !important; transform: translateX(105%) !important; pointer-events: none !important; }
        }
    </style>
    <link href="../../assets/css/bootstrap.rtl.min.css" rel="stylesheet">
    <link href="../../assets/css/dashboard-style.css?v=<?= @filemtime(__DIR__ . '/../../assets/css/dashboard-style.css') ?: 1 ?>" rel="stylesheet">
    <link href="/assets/css/liquid-glass.css?v=lg27" rel="stylesheet">
    <link href="/assets/css/pwa-native.css?v=pwa5" rel="stylesheet">
    <?php if (!empty($page_styles) && is_array($page_styles)): ?>
        <?php foreach ($page_styles as $_ps_href): ?>
    <link href="<?= htmlspecialchars($_ps_href, ENT_QUOTES, 'UTF-8') ?>" rel="stylesheet">
        <?php endforeach; ?>
    <?php endif; ?>
    <link href="../../assets/css/teacher/teacher-redesign.css?v=<?= @filemtime(__DIR__ . '/../../assets/css/teacher/teacher-redesign.css') ?: 1 ?>" rel="stylesheet">
    <?php if (!empty($wall) && !empty($wall['css'])): ?>
    <link href="<?= htmlspecialchars($wall['css'], ENT_QUOTES, 'UTF-8') ?>" rel="stylesheet">
    <?php endif; ?>
</head>
<body class="lg-app tc-panel-body<?= $wall_class !== '' ? ' ' . htmlspecialchars($wall_class, ENT_QUOTES, 'UTF-8') : '' ?>">
    <?php require_once __DIR__ . '/../../includes/welcome-overlay.php'; ?>
    <nav class="mobile-navbar d-lg-none" aria-label="منوی اصلی">
        <div class="tc-topbar-inner">
            <button type="button" class="btn-menu" id="mobileMenuToggle" aria-label="باز کردن منو" aria-expanded="false" aria-controls="mobileSidebar">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="4" y1="6" x2="20" y2="6"/><line x1="4" y1="12" x2="20" y2="12"/><line x1="4" y1="18" x2="20" y2="18"/></svg>
            </button>
            <div class="tc-topbar-title"><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></div>
            <img class="tc-topbar-logo" width="36" height="36" src="../../assets/icons/android-chrome-192x192.png" alt="Ghazal Academy">
        </div>
    </nav>

    <div class="dashboard-layout">
        <aside class="sidebar" id="sidebar" aria-label="منوی مدرس">
            <div class="sidebar-header text-center">
                <div class="tc-avatar-ring">
                    <img src="<?= htmlspecialchars($avatar_src, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($display_name, ENT_QUOTES, 'UTF-8') ?>" width="66" height="66">
                </div>
                <div class="tc-user-name"><bdi><?= htmlspecialchars($display_name, ENT_QUOTES, 'UTF-8') ?></bdi></div>
                <div class="tc-user-role">مدرس</div>
            </div>
            <nav class="sidebar-nav">
                <?php foreach ($teacher_nav_items as $item): ?>
                    <a href="<?= htmlspecialchars($item['url'], ENT_QUOTES, 'UTF-8') ?>" class="nav-item <?= $item['active'] ? 'active' : '' ?>" data-nav-id="<?= htmlspecialchars($item['id'], ENT_QUOTES, 'UTF-8') ?>" <?= $item['active'] ? 'aria-current="page"' : '' ?>>
                        <span class="nav-icon" aria-hidden="true"><?= $item['icon'] ?></span>
                        <span><?= htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8') ?></span>
                    </a>
                <?php endforeach; ?>
                <hr>
                <a href="../../logout.php" class="nav-item is-logout">
                    <span class="nav-icon" aria-hidden="true"><?= $teacher_exit_icon ?></span>
                    <span>خروج</span>
                </a>
            </nav>
        </aside>

        <aside class="mobile-sidebar d-lg-none" id="mobileSidebar" aria-hidden="true" aria-label="منوی موبایل مدرس">
            <div class="sidebar-header text-center">
                <button type="button" class="tc-drawer-close" id="mobileSidebarClose" aria-label="بستن منو">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                </button>
                <div class="tc-avatar-ring">
                    <img src="<?= htmlspecialchars($avatar_src, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($display_name, ENT_QUOTES, 'UTF-8') ?>" width="66" height="66">
                </div>
                <div class="tc-user-name"><bdi><?= htmlspecialchars($display_name, ENT_QUOTES, 'UTF-8') ?></bdi></div>
                <div class="tc-user-role">مدرس</div>
            </div>
            <nav class="sidebar-nav">
                <?php foreach ($teacher_nav_items as $item): ?>
                    <a href="<?= htmlspecialchars($item['url'], ENT_QUOTES, 'UTF-8') ?>" class="nav-item <?= $item['active'] ? 'active' : '' ?>" data-nav-id="<?= htmlspecialchars($item['id'], ENT_QUOTES, 'UTF-8') ?>" <?= $item['active'] ? 'aria-current="page"' : '' ?>>
                        <span class="nav-icon" aria-hidden="true"><?= $item['icon'] ?></span>
                        <span><?= htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8') ?></span>
                    </a>
                <?php endforeach; ?>
                <hr>
                <a href="../../logout.php" class="nav-item is-logout">
                    <span class="nav-icon" aria-hidden="true"><?= $teacher_exit_icon ?></span>
                    <span>خروج</span>
                </a>
            </nav>
        </aside>

        <div class="main-content-wrapper lg-stage">
            <main class="main-content teacher-main-content">
