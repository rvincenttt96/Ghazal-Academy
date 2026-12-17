<?php
$raw_input = file_get_contents('php://input');
$input_data = null;
if ($raw_input && strpos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false) {
    $input_data = json_decode($raw_input, true);
} else {
    $input_data = $_POST;
}

// ================================
// AJAX: حذف تاریخ حضور و غیاب
// ================================
if (!empty($input_data['action']) && $input_data['action'] === 'delete_date') {
    require_once '../../includes/auth.php';
    require_once '../../includes/db.php';
    require_once '../../includes/jdate.php';
    require_once '../../includes/rollcall.php';
    require_role('teacher');
    header('Content-Type: application/json; charset=utf-8');
    if (ob_get_length()) ob_clean();

    try {
        $teacher_id = (int)($_SESSION['user_id'] ?? 0);
        $class_id = (int)($input_data['class_id'] ?? 0);
        $jalali_date = trim((string)($input_data['date'] ?? ''));

        if (!$class_id || $jalali_date === '') {
            throw new Exception('داده نامعتبر است.');
        }
        if (!rollcall_teacher_owns_class($pdo, $class_id, $teacher_id)) {
            throw new Exception('دسترسی به این کلاس مجاز نیست.');
        }

        $gregorian_date = jdate_to_gregorian($jalali_date);
        if (!$gregorian_date) {
            throw new Exception('تاریخ شمسی نامعتبر است.');
        }

        $stmt = $pdo->prepare("DELETE FROM attendance WHERE class_id = ? AND class_date = ?");
        $stmt->execute([$class_id, $gregorian_date]);

        echo json_encode(['success' => true, 'message' => 'تاریخ با موفقیت حذف شد.'], JSON_UNESCAPED_UNICODE);
        exit;
    } catch (Exception $e) {
        error_log('Delete Attendance Error: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

// ================================
// AJAX: ثبت تأخیر و ارسال پیامک
// ================================
if (!empty($input_data['action']) && $input_data['action'] === 'send_late') {
    require_once '../../includes/auth.php';
    require_once '../../includes/db.php';
    require_once '../../includes/jdate.php';
    require_once '../../includes/rollcall.php';
    require_role('teacher');
    header('Content-Type: application/json; charset=utf-8');

    $class_id = (int)($input_data['class_id'] ?? 0);
    $user_id = (int)($input_data['user_id'] ?? 0);
    $jalali_date = trim((string)($input_data['date'] ?? ''));
    $teacher_id = (int)($_SESSION['user_id'] ?? 0);

    if ($jalali_date === '') {
        $jalali_date = function_exists('jdate_format') ? jdate_format(date('Y-m-d'), 'Y/m/d') : date('Y/m/d');
    }

    echo json_encode(rollcall_notify_late($pdo, $class_id, $teacher_id, $user_id, $jalali_date), JSON_UNESCAPED_UNICODE);
    exit;
}

// ================================
// AJAX: دریافت حضور و غیاب یک تاریخ برای ویرایش
// ================================
if (!empty($_GET['action']) && $_GET['action'] === 'get_data') {
    require_once '../../includes/auth.php';
    require_once '../../includes/db.php';
    require_once '../../includes/jdate.php';
    require_once '../../includes/rollcall.php';
    require_role('teacher');
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
    if (ob_get_length()) ob_clean();

    $teacher_id = (int)($_SESSION['user_id'] ?? 0);
    $class_id = (int)($_GET['class_id'] ?? 0);
    $jalali_date = trim((string)($_GET['date'] ?? ''));

    if (!$class_id || $jalali_date === '') {
        echo json_encode(['success' => false, 'message' => 'داده نامعتبر است.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (!rollcall_teacher_owns_class($pdo, $class_id, $teacher_id)) {
        echo json_encode(['success' => false, 'message' => 'دسترسی به این کلاس مجاز نیست.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $gregorian_date = jdate_to_gregorian($jalali_date);
    if (!$gregorian_date) {
        echo json_encode(['success' => false, 'message' => 'تاریخ نامعتبر است.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    try {
        rollcall_ensure_late_sms_log($pdo);
        $stmt = $pdo->prepare("
            SELECT
                u.id,
                u.full_name,
                u.username AS student_code,
                a.status AS raw_status,
                a.is_present,
                (ls.user_id IS NOT NULL) AS is_late
            FROM users u
            JOIN class_students cs ON u.id = cs.user_id
            LEFT JOIN attendance a
                ON u.id = a.user_id
                AND a.class_id = ?
                AND a.class_date = ?
            LEFT JOIN attendance_late_sms_log ls
                ON ls.user_id = u.id
                AND ls.class_id = ?
                AND ls.class_date = ?
            WHERE cs.class_id = ?
              AND u.role = 'student'
              AND u.is_deleted = 0
            ORDER BY u.full_name ASC
        ");
        $stmt->execute([$class_id, $gregorian_date, $class_id, $gregorian_date, $class_id]);

        $students = [];
        $attendance = [];
        $late_map = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $uid = (int)$row['id'];
            $students[] = [
                'id' => $uid,
                'full_name' => (string)$row['full_name'],
                'student_code' => (string)$row['student_code'],
            ];
            $attendance[$uid] = rollcall_normalize_status($row['raw_status'] ?? '', $row['is_present'] ?? null);
            $late_map[$uid] = !empty($row['is_late']);
        }

        echo json_encode([
            'success' => true,
            'students' => $students,
            'attendance' => $attendance,
            'late' => $late_map,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'خطا در بارگذاری اطلاعات'], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

// ================================
// AJAX: ذخیره ویرایش حضور و غیاب
// ================================
if (!empty($input_data['action']) && $input_data['action'] === 'save_edit') {
    require_once '../../includes/auth.php';
    require_once '../../includes/db.php';
    require_once '../../includes/jdate.php';
    require_once '../../includes/rollcall.php';
    require_role('teacher');
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
    if (ob_get_length()) ob_clean();

    $teacher_id = (int)($_SESSION['user_id'] ?? 0);
    $class_id = (int)($input_data['class_id'] ?? 0);
    $jalali_date = trim((string)($input_data['date'] ?? ''));
    $attendance = $input_data['attendance'] ?? [];

    if (!$class_id || $jalali_date === '' || !is_array($attendance)) {
        echo json_encode(['success' => false, 'message' => 'داده نامعتبر است.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (!rollcall_teacher_owns_class($pdo, $class_id, $teacher_id)) {
        echo json_encode(['success' => false, 'message' => 'دسترسی به این کلاس مجاز نیست.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $gregorian_date = jdate_to_gregorian($jalali_date);
    if (!$gregorian_date) {
        echo json_encode(['success' => false, 'message' => 'تاریخ شمسی نامعتبر است.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    try {
        rollcall_save_and_notify($pdo, $class_id, $gregorian_date, $jalali_date, $attendance, [
            'is_edit' => true,
            'source' => 'teacher',
        ]);
        echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);
        exit;
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        echo json_encode(['success' => false, 'message' => 'خطا در ذخیره: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

$title = 'Roll Call';
$current_page = 'attendance.php';
require_once 'layout.php';
require_once '../../includes/db.php';
require_once '../../includes/jdate.php';
require_once '../../includes/rollcall.php';
require_role('teacher');

$teacher_id = (int)($_SESSION['user_id'] ?? 0);
$class_id = (int)($_GET['class_id'] ?? 0);

if (!$class_id || !rollcall_teacher_owns_class($pdo, $class_id, $teacher_id)) {
    header('Location: attendance.php?error=' . urlencode('کلاس یافت نشد یا دسترسی مجاز نیست.'));
    exit;
}

$stmt = $pdo->prepare("SELECT title FROM classes WHERE id = ?");
$stmt->execute([$class_id]);
$class_title = (string)$stmt->fetchColumn();

$stmt = $pdo->prepare("
    SELECT u.id, u.full_name, u.username AS student_code
    FROM users u
    JOIN class_students cs ON u.id = cs.user_id
    WHERE cs.class_id = ?
      AND u.role = 'student'
      AND u.is_deleted = 0
    ORDER BY u.full_name ASC
");
$stmt->execute([$class_id]);
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $pdo->prepare("
    SELECT DISTINCT class_date
    FROM attendance
    WHERE class_id = ?
      AND class_date IS NOT NULL
      AND class_date != '0000-00-00'
    ORDER BY class_date DESC
");
$stmt->execute([$class_id]);
$dates = $stmt->fetchAll(PDO::FETCH_ASSOC);

$today = date('Y-m-d');
$today_jalali = jdate_format($today, 'Y/m/d');

$stmt = $pdo->prepare("
    SELECT user_id, status, is_present
    FROM attendance
    WHERE class_id = ? AND class_date = ?
");
$stmt->execute([$class_id, $today]);
$today_attendance = [];
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $today_attendance[(int)$row['user_id']] = rollcall_normalize_status($row['status'] ?? '', $row['is_present'] ?? null);
}
$today_already_recorded = !empty($today_attendance);

rollcall_ensure_late_sms_log($pdo);
$st_late = $pdo->prepare("SELECT user_id FROM attendance_late_sms_log WHERE class_id = ? AND class_date = ?");
$st_late->execute([$class_id, $today]);
$today_late_ids = array_flip(array_map('intval', $st_late->fetchAll(PDO::FETCH_COLUMN)));
?>

<link href="../../assets/css/teacher/attendance.css?v=rc2" rel="stylesheet">
<style>
    .rc-t-toast {
        position: fixed; left: 50%; bottom: 22px; z-index: 10060;
        max-width: min(92vw, 420px); padding: 10px 16px; border-radius: 12px;
        border: 1px solid rgba(255,255,255,0.16); background: rgba(15,23,42,0.96);
        color: #f8fafc; font-size: 0.86rem; font-weight: 700;
        box-shadow: 0 14px 36px rgba(0,0,0,0.5), inset 0 1px 0 rgba(255,255,255,0.08);
        transform: translate(-50%, 16px) scale(0.96); opacity: 0; pointer-events: none;
        transition: transform 200ms cubic-bezier(0.23, 1, 0.32, 1), opacity 200ms cubic-bezier(0.23, 1, 0.32, 1);
    }
    .rc-t-toast.is-open { transform: translate(-50%, 0) scale(1); opacity: 1; }
    .rc-t-toast.is-ok { border-color: rgba(52,211,153,0.55); color: #d1fae5; }
    .rc-t-toast.is-err { border-color: rgba(248,113,113,0.6); color: #fee2e2; }

    .rc-t-confirm-bg {
        position: fixed; inset: 0; z-index: 10055;
        display: flex; align-items: center; justify-content: center; padding: 16px;
        background: rgba(2,6,23,0.72); backdrop-filter: blur(6px);
        opacity: 0; pointer-events: none;
        transition: opacity 200ms cubic-bezier(0.23, 1, 0.32, 1);
    }
    .rc-t-confirm-bg.is-open { opacity: 1; pointer-events: auto; }
    .rc-t-confirm-box {
        width: 100%; max-width: 400px; background: #0f172a;
        border: 1px solid rgba(255,255,255,0.14); border-radius: 18px; padding: 20px 22px; color: #f8fafc;
        box-shadow: 0 20px 50px rgba(0,0,0,0.55), inset 0 1px 0 rgba(255,255,255,0.08);
        transform: scale(0.95); opacity: 0;
        transition: transform 200ms cubic-bezier(0.23, 1, 0.32, 1), opacity 200ms cubic-bezier(0.23, 1, 0.32, 1);
    }
    .rc-t-confirm-bg.is-open .rc-t-confirm-box { transform: scale(1); opacity: 1; }
    .rc-t-confirm-box h4 { margin: 0 0 8px; font-size: 1.05rem; font-weight: 800; color: #fff; }
    .rc-t-confirm-box p { margin: 0 0 18px; font-size: 0.88rem; color: #cbd5e1; line-height: 1.6; }
    .rc-t-confirm-actions { display: flex; justify-content: flex-end; gap: 8px; }
    .rc-t-confirm-actions button {
        min-height: 40px; padding: 8px 16px; border-radius: 10px; font-weight: 700; font-size: 0.86rem;
        cursor: pointer; border: 1px solid rgba(255,255,255,0.14);
        transition: transform 140ms cubic-bezier(0.23, 1, 0.32, 1);
    }
    .rc-t-confirm-actions button:active { transform: scale(0.97); }
    .rc-t-cancel { background: rgba(255,255,255,0.07); color: #e2e8f0; }
    .rc-t-ok { background: #e11d48; border-color: #f43f5e !important; color: #fff; }
    .late-sms-btn.is-sent { opacity: 0.72; pointer-events: none; }
</style>

<div class="modal fade" id="editAttendanceModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">ویرایش حضور و غیاب</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p id="modal-date-display" class="mb-3 text-white"></p>
                <input type="hidden" id="edit-class-id" value="<?= $class_id ?>">
                <input type="hidden" id="edit-class-date">
                <div class="table-responsive">
                    <table class="table table-bordered">
                        <thead>
                            <tr>
                                <th>Learner's name</th>
                                <th>ID</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody id="modal-students-body"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-danger" id="delete-attendance-btn">حذف تاریخ</button>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">انصراف</button>
                <button type="button" class="btn btn-info" id="save-attendance-btn">ذخیره تغییرات</button>
            </div>
        </div>
    </div>
</div>

<div class="card students-card">
    <div class="card-header text-white d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h5 class="mb-0">Roll Call: <bdi><?= htmlspecialchars($class_title, ENT_QUOTES, 'UTF-8') ?></bdi></h5>
        <a href="attendance.php" class="btn btn-sm btn-outline-light">بازگشت به کلاس‌ها</a>
    </div>
    <div class="card-body">
        <?php if (!empty($_GET['saved'])): ?>
            <div class="alert alert-success py-2 px-3 mb-3">حضور و غیاب با موفقیت ثبت شد.</div>
        <?php elseif (!empty($_GET['error'])): ?>
            <div class="alert alert-danger py-2 px-3 mb-3"><?= htmlspecialchars((string)$_GET['error'], ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <div class="mb-4">
            <h6 class="text-info">جلسات ثبت‌شده</h6>
            <?php if (!empty($dates)): ?>
                <div class="d-flex flex-wrap gap-2 btndate">
                    <?php foreach ($dates as $d): ?>
                        <button type="button" class="btn btn-sm btn-outline-secondary"
                                data-bs-toggle="modal" data-bs-target="#editAttendanceModal"
                                onclick="setEditDate('<?= jdate_format($d['class_date'], 'Y/m/d') ?>')">
                            <bdi dir="ltr"><?= jdate_format($d['class_date'], 'Y/m/d') ?></bdi>
                        </button>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="text-muted">هنوز حضور و غیابی ثبت نشده است.</p>
            <?php endif; ?>
        </div>

        <form method="POST" action="save-attendance.php">
            <input type="hidden" name="class_id" value="<?= $class_id ?>">
            <?php if ($today_already_recorded): ?>
                <div class="alert alert-info py-2 px-3 mb-3 d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <span>حضور و غیاب امروز (<bdi dir="ltr"><?= htmlspecialchars($today_jalali, ENT_QUOTES, 'UTF-8') ?></bdi>) قبلاً ثبت شده و آخرین وضعیت زیر نمایش داده شده است.</span>
                    <span class="badge bg-success">ثبت شده</span>
                </div>
            <?php endif; ?>
            <div class="mb-3">
                <label class="form-label" for="class_date">تاریخ جلسه</label>
                <input type="text" name="class_date" id="class_date"
                       value="<?= htmlspecialchars($today_jalali, ENT_QUOTES, 'UTF-8') ?>"
                       class="form-control"
                       placeholder="سال/ماه/روز شمسی"
                       required>
            </div>

            <?php if (!empty($students)): ?>
                <div class="table-responsive">
                    <table class="table table-bordered attendance-table">
                        <thead class="table-light">
                            <tr>
                                <th>Learner's Name</th>
                                <th>ID</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($students as $s):
                                $student_id = (int)$s['id'];
                                $current_att = $today_attendance[$student_id] ?? 'present';
                                $is_present = ($current_att === 'present');
                                $is_late_today = isset($today_late_ids[$student_id]);
                            ?>
                            <tr>
                                <td>
                                    <div class="learner-name-row">
                                        <span><?= htmlspecialchars($s['full_name'], ENT_QUOTES, 'UTF-8') ?></span>
                                        <button type="button" class="btn btn-sm late-sms-btn<?= $is_late_today ? ' is-sent' : '' ?>"
                                                data-user="<?= $student_id ?>"
                                                data-name="<?= htmlspecialchars($s['full_name'], ENT_QUOTES, 'UTF-8') ?>"
                                                <?= $is_late_today ? 'disabled' : '' ?>>
                                            <?= $is_late_today ? 'تاخیر ثبت شد' : 'ثبت تاخیر' ?>
                                        </button>
                                    </div>
                                </td>
                                <td><bdi dir="ltr"><?= htmlspecialchars($s['student_code'], ENT_QUOTES, 'UTF-8') ?></bdi></td>
                                <td>
                                    <div class="d-flex gap-2 flex-wrap">
                                        <button type="button" class="btn btn-attendance btn-present <?= $is_present ? 'active' : '' ?>"
                                                data-user="<?= $student_id ?>" data-status="present"
                                                onclick="setMainStatus(<?= $student_id ?>, 'present')">
                                            Present
                                        </button>
                                        <button type="button" class="btn btn-attendance btn-absent <?= !$is_present ? 'active' : '' ?>"
                                                data-user="<?= $student_id ?>" data-status="absent"
                                                onclick="setMainStatus(<?= $student_id ?>, 'absent')">
                                            Absent
                                        </button>
                                    </div>
                                    <input type="hidden" name="attendance[<?= $student_id ?>]" data-attendance-user="<?= $student_id ?>" value="<?= $is_present ? 'present' : 'absent' ?>">
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <button type="submit" class="btn attendance-action-btn <?= $today_already_recorded ? 'btn-info' : 'btn-warning' ?> mt-3">
                    <?= $today_already_recorded ? 'ویرایش / ذخیره مجدد حضور و غیاب' : 'ثبت حضور و غیاب' ?>
                </button>
            <?php else: ?>
                <p class="text-muted">دانش‌آموزی در این کلاس ثبت نشده است.</p>
            <?php endif; ?>
            <a href="attendance.php" class="btn attendance-action-btn btn-secondary mt-3">بازگشت</a>
        </form>
    </div>
</div>

<div class="rc-t-toast" id="rcTToast" role="status" aria-live="polite"></div>
<div class="rc-t-confirm-bg" id="rcTConfirmBg" aria-hidden="true">
    <div class="rc-t-confirm-box" role="dialog" aria-modal="true" aria-labelledby="rcTConfirmTitle">
        <h4 id="rcTConfirmTitle">تأیید عملیات</h4>
        <p id="rcTConfirmDesc"></p>
        <div class="rc-t-confirm-actions">
            <button type="button" class="rc-t-cancel" id="rcTConfirmCancel">انصراف</button>
            <button type="button" class="rc-t-ok" id="rcTConfirmOk">تأیید</button>
        </div>
    </div>
</div>

<?php require_once 'layout-end.php'; ?>

<script>
function rcTEsc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
        return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
    });
}

let rcTToastTimer = null;
function rcTToast(msg, isErr) {
    const el = document.getElementById('rcTToast');
    if (!el) return;
    el.textContent = msg;
    el.className = 'rc-t-toast is-open ' + (isErr ? 'is-err' : 'is-ok');
    clearTimeout(rcTToastTimer);
    rcTToastTimer = setTimeout(function () { el.classList.remove('is-open'); }, 2800);
}

function rcTConfirm(title, desc, okLabel) {
    return new Promise(function (resolve) {
        const bg = document.getElementById('rcTConfirmBg');
        const tEl = document.getElementById('rcTConfirmTitle');
        const dEl = document.getElementById('rcTConfirmDesc');
        const okBtn = document.getElementById('rcTConfirmOk');
        const cancelBtn = document.getElementById('rcTConfirmCancel');
        tEl.textContent = title;
        dEl.textContent = desc;
        okBtn.textContent = okLabel || 'تأیید';
        bg.classList.add('is-open');
        bg.setAttribute('aria-hidden', 'false');

        function done(val) {
            bg.classList.remove('is-open');
            bg.setAttribute('aria-hidden', 'true');
            document.removeEventListener('keydown', onKey);
            okBtn.onclick = null;
            cancelBtn.onclick = null;
            bg.onclick = null;
            resolve(val);
        }
        function onKey(e) { if (e.key === 'Escape') done(false); }
        document.addEventListener('keydown', onKey);
        okBtn.onclick = function () { done(true); };
        cancelBtn.onclick = function () { done(false); };
        bg.onclick = function (e) { if (e.target === bg) done(false); };
    });
}

function setEditDate(date) {
    document.getElementById('modal-date-display').textContent = 'تاریخ: ' + date;
    document.getElementById('edit-class-date').value = date;
    document.getElementById('delete-attendance-btn').onclick = function () { deleteAttendanceDate(date); };

    const ts = Date.now();
    fetch('?action=get_data&class_id=<?= $class_id ?>&date=' + encodeURIComponent(date) + '&_t=' + ts, { cache: 'no-store' })
        .then(function (r) { return r.json(); })
        .then(function (data) {
            if (!data.success) {
                rcTToast(data.message || 'خطا در بارگذاری', true);
                return;
            }
            const lateMap = data.late || {};
            let html = '';
            (data.students || []).forEach(function (s) {
                const status = String(data.attendance[s.id] || 'absent').toLowerCase();
                const presentActive = status === 'present' ? 'active' : '';
                const absentActive = status === 'absent' ? 'active' : '';
                const isLate = !!lateMap[s.id];
                html += '<tr>'
                    + '<td><div class="learner-name-row"><span>' + rcTEsc(s.full_name) + '</span>'
                    + '<button type="button" class="btn btn-sm late-sms-btn' + (isLate ? ' is-sent' : '') + '" data-user="' + s.id + '" data-name="' + rcTEsc(s.full_name) + '"' + (isLate ? ' disabled' : '') + '>'
                    + (isLate ? 'تاخیر ثبت شد' : 'ثبت تاخیر') + '</button></div></td>'
                    + '<td><bdi dir="ltr">' + rcTEsc(s.student_code) + '</bdi></td>'
                    + '<td><div class="d-flex gap-2 flex-wrap">'
                    + '<button type="button" class="btn btn-attendance btn-present ' + presentActive + '" data-user="' + s.id + '" data-status="present" onclick="toggleStatus(\'' + s.id + '\', \'present\')">حاضر</button>'
                    + '<button type="button" class="btn btn-attendance btn-absent ' + absentActive + '" data-user="' + s.id + '" data-status="absent" onclick="toggleStatus(\'' + s.id + '\', \'absent\')">غایب</button>'
                    + '</div><input type="hidden" id="status-' + s.id + '" value="' + status + '"></td>'
                    + '</tr>';
            });
            document.getElementById('modal-students-body').innerHTML = html;
            document.getElementById('save-attendance-btn').onclick = function () { saveEdit(date); };
        })
        .catch(function () {
            rcTToast('خطا در ارتباط با سرور', true);
        });
}

async function deleteAttendanceDate(date) {
    const ok = await rcTConfirm(
        'حذف تاریخ حضور و غیاب',
        'آیا مطمئن هستید که تاریخ ' + date + ' حذف شود؟ این عمل قابل بازگشت نیست.',
        'حذف تاریخ'
    );
    if (!ok) return;

    fetch('', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'delete_date', class_id: <?= $class_id ?>, date: date })
    })
    .then(function (r) { return r.json(); })
    .then(function (data) {
        rcTToast(data.message || (data.success ? 'حذف شد' : 'خطا'), !data.success);
        if (data.success) {
            const inst = bootstrap.Modal.getInstance(document.getElementById('editAttendanceModal'));
            if (inst) inst.hide();
            setTimeout(function () { location.reload(); }, 450);
        }
    })
    .catch(function () { rcTToast('خطا در حذف تاریخ', true); });
}

function toggleStatus(studentId, newStatus) {
    const hidden = document.getElementById('status-' + studentId);
    if (hidden) hidden.value = newStatus;
    document.querySelectorAll('#modal-students-body .btn-attendance[data-user="' + studentId + '"]').forEach(function (btn) {
        btn.classList.toggle('active', btn.getAttribute('data-status') === newStatus);
    });
}

function setMainStatus(studentId, status) {
    const hiddenInput = document.querySelector('form[action="save-attendance.php"] [data-attendance-user="' + studentId + '"]');
    if (hiddenInput) hiddenInput.value = status;
    document.querySelectorAll('form[action="save-attendance.php"] .btn-attendance[data-user="' + studentId + '"]').forEach(function (btn) {
        btn.classList.toggle('active', btn.getAttribute('data-status') === status);
    });
}

function saveEdit(date) {
    const saveBtn = document.getElementById('save-attendance-btn');
    if (saveBtn) {
        saveBtn.disabled = true;
        saveBtn.textContent = 'در حال ذخیره...';
    }

    const attendance = {};
    document.querySelectorAll('#modal-students-body input[id^="status-"]').forEach(function (input) {
        attendance[input.id.replace('status-', '')] = input.value;
    });

    fetch('?action=save_edit', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'save_edit', class_id: <?= $class_id ?>, date: date, attendance: attendance })
    })
    .then(function (r) { return r.json(); })
    .then(function (data) {
        if (data.success) {
            rcTToast('تغییرات با موفقیت ذخیره شد', false);
            const inst = bootstrap.Modal.getInstance(document.getElementById('editAttendanceModal'));
            if (inst) inst.hide();
            setTimeout(function () { location.reload(); }, 450);
        } else {
            rcTToast(data.message || 'خطا در ذخیره', true);
            if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = 'ذخیره تغییرات'; }
        }
    })
    .catch(function () {
        rcTToast('خطا در ارتباط با سرور', true);
        if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = 'ذخیره تغییرات'; }
    });
}

async function sendLateSms(btn) {
    const userId = btn.getAttribute('data-user');
    const name = btn.getAttribute('data-name') || 'این دانش‌آموز';
    if (!userId) return;
    const ok = await rcTConfirm(
        'ثبت تأخیر و ارسال پیامک',
        'پیامک تأخیر برای «' + name + '» ارسال و وضعیت او حاضر ثبت شود؟',
        'ارسال پیامک تأخیر'
    );
    if (!ok) return;

    const inModal = !!btn.closest('#modal-students-body');
    const dateInput = inModal ? document.getElementById('edit-class-date') : document.getElementById('class_date');
    const date = dateInput && dateInput.value ? dateInput.value : '';
    btn.disabled = true;

    fetch('', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'send_late', class_id: <?= (int)$class_id ?>, user_id: Number(userId), date: date })
    })
    .then(function (r) { return r.json(); })
    .then(function (data) {
        rcTToast(data.message || (data.ok ? 'پیامک تأخیر ارسال شد' : 'خطا در ارسال'), !data.ok);
        if (data.ok) {
            btn.classList.add('is-sent');
            btn.textContent = 'تاخیر ثبت شد';
            setMainStatus(Number(userId), 'present');
            if (inModal) toggleStatus(String(userId), 'present');
        } else {
            btn.disabled = false;
        }
    })
    .catch(function () {
        rcTToast('خطا در ارتباط با سرور', true);
        btn.disabled = false;
    });
}

document.addEventListener('click', function (event) {
    const btn = event.target.closest('.late-sms-btn');
    if (!btn || btn.disabled) return;
    event.preventDefault();
    sendLateSms(btn);
});

document.addEventListener('DOMContentLoaded', function () {
    if (typeof MdPersianDateTimePicker !== 'undefined') {
        new MdPersianDateTimePicker('class_date', {
            targetTextSelector: '#class_date',
            englishNumber: false,
            dateFormat: 'yyyy/mm/dd'
        });
    }
});
</script>
