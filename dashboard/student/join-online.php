<?php
require_once '../../includes/auth.php';
require_once '../../includes/db.php';
require_once '../../includes/terms.php';
require_role('student');
date_default_timezone_set('Asia/Tehran');

$class_id = (int)($_GET['class_id'] ?? 0);
$user_id = (int)$_SESSION['user_id'];

function ghazal_join_fail($message) {
    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><title>ورود به کلاس</title>';
    echo '<style>@font-face{font-family:"YekanBakhFaNum";src:url("/fonts/YekanBakhFaNum-Regular.ttf") format("truetype");font-display:swap}body{font-family:YekanBakhFaNum,Tahoma,sans-serif;background:#0b0f19;color:#f8fafc;display:flex;align-items:center;justify-content:center;min-height:100dvh;margin:0;padding:16px}';
    echo '.box{width:100%;max-width:26rem;background:#0f172a;border:1px solid rgba(255,255,255,.1);border-radius:20px;padding:24px;text-align:center;box-shadow:inset 0 1px 0 rgba(255,255,255,.07),0 16px 40px rgba(0,0,0,.5)}';
    echo '.msg{margin:0 0 20px;line-height:1.75;color:#cbd5e1;font-size:.95rem}.btn{display:inline-flex;align-items:center;justify-content:center;min-height:44px;padding:0 20px;border-radius:12px;background:#e11d48;color:#fff;text-decoration:none;font-weight:700;font-size:.9rem}</style></head><body>';
    echo '<div class="box"><p class="msg">' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p>';
    echo '<a class="btn" href="classes.php">بازگشت به کلاس‌های من</a></div></body></html>';
    exit;
}

function ghazal_join_fallback($message, $direct_url, array $alocom_login, $class_id, $class_title) {
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    $u = htmlspecialchars((string)($alocom_login['username'] ?? ''), ENT_QUOTES, 'UTF-8');
    $p = htmlspecialchars((string)($alocom_login['password'] ?? ''), ENT_QUOTES, 'UTF-8');
    $href = htmlspecialchars((string)$direct_url, ENT_QUOTES, 'UTF-8');
    $title = htmlspecialchars((string)$class_title, ENT_QUOTES, 'UTF-8');
    $msg = htmlspecialchars((string)$message, ENT_QUOTES, 'UTF-8');
    $retry = 'join-online.php?class_id=' . (int)$class_id;
    echo '<!DOCTYPE html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><title>ورود به کلاس آنلاین</title>';
    echo '<style>@font-face{font-family:"YekanBakhFaNum";src:url("/fonts/YekanBakhFaNum-Regular.ttf") format("truetype");font-display:swap}*,*::before,*::after{box-sizing:border-box}body{font-family:YekanBakhFaNum,Tahoma,sans-serif;background:#0b0f19;color:#f8fafc;display:flex;align-items:center;justify-content:center;min-height:100dvh;margin:0;padding:16px}';
    echo '.box{width:100%;max-width:27rem;background:#0f172a;border:1px solid rgba(255,255,255,.1);border-radius:20px;padding:22px;text-align:center;box-shadow:inset 0 1px 0 rgba(255,255,255,.08),0 18px 44px rgba(0,0,0,.55)}';
    echo '.kicker{display:inline-flex;align-items:center;gap:6px;padding:4px 12px;border-radius:999px;background:rgba(245,158,11,.14);color:#fde68a;font-size:.8rem;font-weight:700;margin-bottom:12px}';
    echo 'h1{margin:0 0 8px;font-size:1.1rem;font-weight:800;color:#f8fafc}.msg{margin:0 0 16px;line-height:1.75;color:#cbd5e1;font-size:.9rem}';
    echo '.creds{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin:0 0 16px;text-align:center}.cred{background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.09);border-radius:14px;padding:10px 8px}';
    echo '.cred-lbl{display:block;font-size:.75rem;color:#94a3b8;margin-bottom:4px}.cred-val{display:block;font-size:1.05rem;font-weight:800;color:#fffbeb;letter-spacing:.04em;word-break:break-all;margin-bottom:8px}';
    echo '.copy-btn{width:100%;border:0;border-radius:10px;background:rgba(250,204,21,.16);color:#fde68a;font-family:inherit;font-size:.8rem;font-weight:700;padding:7px 8px;cursor:pointer;transition:transform 140ms cubic-bezier(.23,1,.32,1),background-color 180ms cubic-bezier(.23,1,.32,1)}.copy-btn:active{transform:scale(.97)}.copy-btn.ok{background:rgba(16,185,129,.25);color:#bbf7d0}';
    echo '.actions{display:flex;flex-direction:column;gap:10px}.btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:46px;padding:0 18px;border-radius:13px;text-decoration:none;font-weight:800;font-size:.93rem;transition:transform 140ms cubic-bezier(.23,1,.32,1)}.btn:active{transform:scale(.97)}';
    echo '.btn-primary{background:#10b981;color:#052e16}.btn-sec{background:rgba(255,255,255,.08);color:#f1f5f9;border:1px solid rgba(255,255,255,.12)}.btn-ghost{background:transparent;color:#94a3b8;font-weight:600;min-height:40px;font-size:.86rem}';
    echo '@media (prefers-reduced-motion:reduce){.btn,.copy-btn{transition:none}.btn:active,.copy-btn:active{transform:none}}</style></head><body>';
    echo '<div class="box"><div class="kicker">اتصال جایگزین کلاس آنلاین</div><h1>کلاس <bdi dir="ltr">' . $title . '</bdi></h1><p class="msg">' . $msg . '</p>';
    if ($u !== '' || $p !== '') {
        echo '<div class="creds">';
        echo '<div class="cred"><span class="cred-lbl">نام کاربری الوکام</span><span class="cred-val"><bdi dir="ltr">' . $u . '</bdi></span><button type="button" class="copy-btn" data-copy="' . $u . '">کپی نام کاربری</button></div>';
        echo '<div class="cred"><span class="cred-lbl">رمز عبور الوکام</span><span class="cred-val"><bdi dir="ltr">' . $p . '</bdi></span><button type="button" class="copy-btn" data-copy="' . $p . '">کپی رمز</button></div>';
        echo '</div>';
    }
    echo '<div class="actions">';
    if ($href !== '') {
        echo '<a class="btn btn-primary" href="' . $href . '" rel="noopener noreferrer">ورود مستقیم به کلاس در الوکام</a>';
    }
    echo '<a class="btn btn-sec" href="' . $retry . '">تلاش مجدد ورود خودکار</a>';
    echo '<a class="btn btn-ghost" href="classes.php">بازگشت به کلاس‌های من</a>';
    echo '</div></div>';
    echo '<script>document.querySelectorAll(".copy-btn").forEach(function(b){var orig=b.textContent;b.addEventListener("click",function(){var v=b.getAttribute("data-copy")||"";var done=function(){b.classList.add("ok");b.textContent="کپی شد";setTimeout(function(){b.classList.remove("ok");b.textContent=orig;},1500);};if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(v).then(done).catch(function(){});}});});</script>';
    echo '</body></html>';
    exit;
}

if ($class_id <= 0) {
    ghazal_join_fail('کلاس نامعتبر است.');
}

$stmt = $pdo->prepare("
    SELECT c.id, c.title, c.class_type, c.online_link, c.schedule, c.term_id,
           t.starts_on, t.is_archived, t.is_deleted, t.accounting_term_id,
           u.id AS student_id, u.full_name, u.username, u.phone
    FROM classes c
    JOIN class_students cs ON cs.class_id = c.id
    JOIN users u ON u.id = cs.user_id
    JOIN terms t ON t.id = c.term_id
    WHERE c.id = ?
      AND cs.user_id = ?
      AND u.is_deleted = 0
      AND (cs.is_deleted = 0 OR cs.is_deleted IS NULL)
      AND c.is_deleted = 0
      AND IFNULL(c.is_archived, 0) = 0
    LIMIT 1
");
$stmt->execute([$class_id, $user_id]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$row) {
    ghazal_join_fail('این کلاس برای شما ثبت نشده است.');
}

$term = [
    'id' => (int)$row['term_id'],
    'starts_on' => $row['starts_on'],
    'is_archived' => $row['is_archived'],
    'is_deleted' => $row['is_deleted'],
    'accounting_term_id' => $row['accounting_term_id'],
];
if (!term_row_is_teaching($term)) {
    if (term_row_is_upcoming($term)) {
        ghazal_join_fail('ترم هنوز شروع نشده است. تا تاریخ شروع تدریس نمی‌توانید وارد کلاس آنلاین شوید.');
    }
    ghazal_join_fail('این کلاس مربوط به ترم بایگانی‌شده است.');
}

$class = [
    'id' => (int)$row['id'],
    'title' => $row['title'],
    'class_type' => $row['class_type'],
    'online_link' => $row['online_link'],
    'schedule' => $row['schedule'],
    'term_id' => (int)$row['term_id'],
];
$student = [
    'id' => (int)$row['student_id'],
    'full_name' => $row['full_name'],
    'username' => $row['username'],
    'phone' => $row['phone'],
];

$type = strtolower((string)$class['class_type']);
if ($type !== 'online' && $type !== 'private' && trim((string)$class['online_link']) === '') {
    ghazal_join_fail('این کلاس لینک آنلاین ندارد.');
}

$access_allowed = false;
try {
    require_once __DIR__ . '/../../includes/alocom-access.php';
    require_once __DIR__ . '/../../includes/accounting.php';
    $acc = accounting_match_student_for_access($pdo, $student, $class);
    if (!alocom_event_skips_payment($class) && !($acc && !empty($acc['settled']))) {
        ghazal_join_fail('تا تسویه شهریه این ترم، ورود به کلاس آنلاین باز نمی‌شود.');
    }
    $access_allowed = true;
    $alocom_login = alocom_panel_login_for_student($pdo, $user_id, $student['username'] ?? '');
    $direct_link = trim((string)($class['online_link'] ?? ''));
    $enroll = alocom_enroll_panel_student_in_event($pdo, $student, $class);
    $url = is_array($enroll) ? (string)($enroll['sign_in'] ?? '') : '';
    if ($url === '' || !alocom_url_is_direct_entry($url)) {
        if ($direct_link !== '') {
            ghazal_join_fallback(
                'سرورهای الوکام الان شلوغ هستند و لینک ورود خودکار ساخته نشد. می‌توانید مستقیم وارد کلاس شوید و نام کاربری و رمز زیر را وارد کنید:',
                $direct_link,
                $alocom_login,
                $class_id,
                $class['title']
            );
        }
        ghazal_join_fail('الان نتوانستیم لینک مستقیم ورود الوکام را بسازیم. چند لحظه دیگر دوباره تلاش کنید.');
    }
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
    header('Location: ' . $url, true, 303);
    exit;
} catch (Exception $e) {
    error_log('join-online: ' . $e->getMessage());
    $direct_link = trim((string)($class['online_link'] ?? ''));
    if ($access_allowed && $direct_link !== '' && function_exists('alocom_panel_login_for_student')) {
        $alocom_login = alocom_panel_login_for_student($pdo, $user_id, $student['username'] ?? '');
        ghazal_join_fallback(
            'اتصال خودکار به الوکام به‌دلیل شلوغی سرورهای الوکام زمان‌بر شد. می‌توانید همین الان از دکمه زیر مستقیم وارد کلاس شوید و نام کاربری و رمز زیر را وارد کنید:',
            $direct_link,
            $alocom_login,
            $class_id,
            $class['title']
        );
    }
    ghazal_join_fail('ورود به کلاس آنلاین الان انجام نشد. لطفاً دوباره تلاش کنید.');
}
