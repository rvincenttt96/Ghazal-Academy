<?php
$raw_input = file_get_contents('php://input');
$input_data = null;
if ($raw_input && strpos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false) {
    $input_data = json_decode($raw_input, true);
} else {
    $input_data = $_POST;
}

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

        if (!$class_id || $jalali_date === '') throw new Exception('داده نامعتبر است.');
        if (!rollcall_teacher_owns_class($pdo, $class_id, $teacher_id)) throw new Exception('دسترسی به این کلاس مجاز نیست.');

        $gregorian_date = jdate_to_gregorian($jalali_date);
        if (!$gregorian_date) throw new Exception('تاریخ شمسی نامعتبر است.');

        $pdo->prepare("DELETE FROM attendance WHERE class_id = ? AND class_date = ?")->execute([$class_id, $gregorian_date]);
        echo json_encode(['success' => true, 'message' => 'تاریخ با موفقیت حذف شد.'], JSON_UNESCAPED_UNICODE);
        exit;
    } catch (Exception $e) {
        error_log('Delete Attendance Error: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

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

if (!empty($_GET['action']) && $_GET['action'] === 'get_data') {
    require_once '../../includes/auth.php';
    require_once '../../includes/db.php';
    require_once '../../includes/jdate.php';
    require_once '../../includes/rollcall.php';
    require_role('teacher');
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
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
            SELECT u.id, u.full_name, u.username AS student_code,
                   a.status AS raw_status, a.is_present,
                   (ls.user_id IS NOT NULL) AS is_late
            FROM users u
            JOIN class_students cs ON u.id = cs.user_id
            LEFT JOIN attendance a ON u.id = a.user_id AND a.class_id = ? AND a.class_date = ?
            LEFT JOIN attendance_late_sms_log ls ON ls.user_id = u.id AND ls.class_id = ? AND ls.class_date = ?
            WHERE cs.class_id = ? AND u.role = 'student' AND u.is_deleted = 0
            ORDER BY u.full_name ASC
        ");
        $stmt->execute([$class_id, $gregorian_date, $class_id, $gregorian_date, $class_id]);

        $students = [];
        $attendance = [];
        $late_map = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $uid = (int)$row['id'];
            $students[] = ['id' => $uid, 'full_name' => (string)$row['full_name'], 'student_code' => (string)$row['student_code']];
            $attendance[$uid] = rollcall_normalize_status($row['raw_status'] ?? '', $row['is_present'] ?? null);
            $late_map[$uid] = !empty($row['is_late']);
        }
        echo json_encode(['success' => true, 'students' => $students, 'attendance' => $attendance, 'late' => $late_map], JSON_UNESCAPED_UNICODE);
        exit;
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'خطا در بارگذاری اطلاعات'], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

if (!empty($input_data['action']) && $input_data['action'] === 'save_edit') {
    require_once '../../includes/auth.php';
    require_once '../../includes/db.php';
    require_once '../../includes/jdate.php';
    require_once '../../includes/rollcall.php';
    require_role('teacher');
    header('Content-Type: application/json; charset=utf-8');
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
        rollcall_save_and_notify($pdo, $class_id, $gregorian_date, $jalali_date, $attendance, ['is_edit' => true, 'source' => 'teacher']);
        echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);
        exit;
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'خطا در ذخیره: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

require_once '../../includes/auth.php';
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

$title = 'حضور و غیاب';
$current_page = 'attendance.php';
require_once 'layout.php';

$stmt = $pdo->prepare("SELECT title FROM classes WHERE id = ?");
$stmt->execute([$class_id]);
$class_title = (string)$stmt->fetchColumn();

$stmt = $pdo->prepare("
    SELECT u.id, u.full_name, u.username AS student_code
    FROM users u
    JOIN class_students cs ON u.id = cs.user_id
    WHERE cs.class_id = ? AND u.role = 'student' AND u.is_deleted = 0
    ORDER BY u.full_name ASC
");
$stmt->execute([$class_id]);
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $pdo->prepare("
    SELECT DISTINCT class_date
    FROM attendance
    WHERE class_id = ? AND class_date IS NOT NULL AND class_date != '0000-00-00'
    ORDER BY class_date DESC
");
$stmt->execute([$class_id]);
$dates = $stmt->fetchAll(PDO::FETCH_ASSOC);

$today = date('Y-m-d');
$today_jalali = jdate_format($today, 'Y/m/d');

$stmt = $pdo->prepare("SELECT user_id, status, is_present FROM attendance WHERE class_id = ? AND class_date = ?");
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

$init_present = 0;
$init_absent = 0;
foreach ($students as $s) {
    $st_v = $today_attendance[(int)$s['id']] ?? 'present';
    if ($st_v === 'present') $init_present++;
    else $init_absent++;
}
?>

<link href="../../assets/css/teacher/attendance.css?v=rc3" rel="stylesheet">

<div class="trc-shell">
    <section class="trc-panel">
        <div class="trc-head">
            <div class="trc-title-row">
                <span class="trc-eyebrow">Roll Call</span>
                <h1><bdi><?= htmlspecialchars($class_title, ENT_QUOTES, 'UTF-8') ?></bdi></h1>
            </div>
            <div class="trc-kpis">
                <span class="trc-kpi is-present" id="trcPresentCount">حاضر: <?= $init_present ?></span>
                <span class="trc-kpi is-absent" id="trcAbsentCount">غایب: <?= $init_absent ?></span>
                <a href="attendance.php" class="trc-back-btn">بازگشت به کلاس‌ها</a>
            </div>
        </div>
    </section>

    <section class="trc-panel">
        <div class="trc-section-label">جلسات ثبت‌شده (برای ویرایش روی تاریخ کلیک کنید)</div>
        <?php if (!empty($dates)): ?>
            <div class="trc-dates-strip">
                <?php foreach ($dates as $d): ?>
                    <button type="button" class="trc-date-chip"
                            data-bs-toggle="modal" data-bs-target="#editAttendanceModal"
                            onclick="setEditDate('<?= jdate_format($d['class_date'], 'Y/m/d') ?>')">
                        <bdi dir="ltr"><?= jdate_format($d['class_date'], 'Y/m/d') ?></bdi>
                    </button>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p style="margin:0;color:#64748b;font-size:0.84rem;">هنوز حضور و غیابی برای این کلاس ثبت نشده است.</p>
        <?php endif; ?>
    </section>

    <section class="trc-panel">
        <?php if (!empty($_GET['saved'])): ?>
            <div class="trc-banner is-ok">حضور و غیاب با موفقیت ثبت شد.</div>
        <?php elseif (!empty($_GET['error'])): ?>
            <div class="trc-banner is-err"><?= htmlspecialchars((string)$_GET['error'], ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <?php if ($today_already_recorded): ?>
            <div class="trc-banner is-info">حضور و غیاب امروز (<bdi dir="ltr"><?= htmlspecialchars($today_jalali, ENT_QUOTES, 'UTF-8') ?></bdi>) قبلاً ثبت شده و آخرین وضعیت زیر نمایش داده شده است.</div>
        <?php endif; ?>

        <form method="POST" action="save-attendance.php" id="trcMainForm">
            <input type="hidden" name="class_id" value="<?= $class_id ?>">

            <div class="trc-date-bar">
                <div class="trc-date-field">
                    <label for="class_date">تاریخ جلسه:</label>
                    <input type="text" name="class_date" id="class_date"
                           value="<?= htmlspecialchars($today_jalali, ENT_QUOTES, 'UTF-8') ?>"
                           class="trc-date-input" placeholder="سال/ماه/روز" required>
                </div>
            </div>

            <?php if (!empty($students)): ?>
                <div class="trc-stu-list">
                    <?php foreach ($students as $s):
                        $student_id = (int)$s['id'];
                        $current_att = $today_attendance[$student_id] ?? 'present';
                        $is_present = ($current_att === 'present');
                        $is_late_today = isset($today_late_ids[$student_id]);
                    ?>
                    <div class="trc-stu-row">
                        <div class="trc-stu-meta">
                            <span class="trc-stu-name"><?= htmlspecialchars($s['full_name'], ENT_QUOTES, 'UTF-8') ?></span>
                            <span class="trc-stu-code">کد: <bdi dir="ltr"><?= htmlspecialchars($s['student_code'], ENT_QUOTES, 'UTF-8') ?></bdi></span>
                        </div>
                        <div class="trc-stu-actions">
                            <button type="button" class="late-sms-btn<?= $is_late_today ? ' is-sent' : '' ?>"
                                    data-user="<?= $student_id ?>"
                                    data-name="<?= htmlspecialchars($s['full_name'], ENT_QUOTES, 'UTF-8') ?>"
                                    <?= $is_late_today ? 'disabled' : '' ?>>
                                <?= $is_late_today ? 'تأخیر ثبت شد' : 'ثبت تأخیر' ?>
                            </button>
                            <div class="trc-toggle" role="group" aria-label="وضعیت حضور">
                                <button type="button" class="trc-toggle-btn is-present<?= $is_present ? ' active' : '' ?>"
                                        data-user="<?= $student_id ?>" data-status="present"
                                        onclick="setMainStatus(<?= $student_id ?>, 'present')">حاضر</button>
                                <button type="button" class="trc-toggle-btn is-absent<?= !$is_present ? ' active' : '' ?>"
                                        data-user="<?= $student_id ?>" data-status="absent"
                                        onclick="setMainStatus(<?= $student_id ?>, 'absent')">غایب</button>
                            </div>
                            <input type="hidden" name="attendance[<?= $student_id ?>]" data-attendance-user="<?= $student_id ?>" value="<?= $is_present ? 'present' : 'absent' ?>">
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <div class="trc-submit-bar">
                    <button type="submit" class="trc-submit-btn">
                        <?= $today_already_recorded ? 'ذخیره مجدد حضور و غیاب' : 'ثبت حضور و غیاب' ?>
                    </button>
                </div>
            <?php else: ?>
                <p style="margin:0;color:#64748b;">دانش‌آموزی در این کلاس ثبت نشده است.</p>
            <?php endif; ?>
        </form>
    </section>
</div>

<div class="modal fade" id="editAttendanceModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">ویرایش حضور و غیاب</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="بستن"></button>
            </div>
            <div class="modal-body" style="max-height:70dvh;overflow-y:auto;">
                <p id="modal-date-display" style="margin:0 0 12px;color:#94a3b8;font-weight:700;"></p>
                <input type="hidden" id="edit-class-id" value="<?= $class_id ?>">
                <input type="hidden" id="edit-class-date">
                <div class="trc-stu-list" id="modal-students-body"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-danger" id="delete-attendance-btn">حذف تاریخ</button>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">انصراف</button>
                <button type="button" class="btn btn-primary" id="save-attendance-btn">ذخیره تغییرات</button>
            </div>
        </div>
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

function refreshMainCounts() {
    let p = 0, a = 0;
    document.querySelectorAll('#trcMainForm [data-attendance-user]').forEach(function (inp) {
        if (inp.value === 'present') p++;
        else a++;
    });
    const pEl = document.getElementById('trcPresentCount');
    const aEl = document.getElementById('trcAbsentCount');
    if (pEl) pEl.textContent = 'حاضر: ' + p;
    if (aEl) aEl.textContent = 'غایب: ' + a;
}

function setMainStatus(studentId, status) {
    const hiddenInput = document.querySelector('#trcMainForm [data-attendance-user="' + studentId + '"]');
    if (hiddenInput) hiddenInput.value = status;
    document.querySelectorAll('#trcMainForm .trc-toggle-btn[data-user="' + studentId + '"]').forEach(function (btn) {
        btn.classList.toggle('active', btn.getAttribute('data-status') === status);
    });
    refreshMainCounts();
}

function toggleStatus(studentId, newStatus) {
    const hidden = document.getElementById('status-' + studentId);
    if (hidden) hidden.value = newStatus;
    document.querySelectorAll('#modal-students-body .trc-toggle-btn[data-user="' + studentId + '"]').forEach(function (btn) {
        btn.classList.toggle('active', btn.getAttribute('data-status') === newStatus);
    });
}

function setEditDate(date) {
    document.getElementById('modal-date-display').textContent = 'تاریخ: ' + date;
    document.getElementById('edit-class-date').value = date;
    document.getElementById('delete-attendance-btn').onclick = function () { deleteAttendanceDate(date); };

    fetch('?action=get_data&class_id=<?= $class_id ?>&date=' + encodeURIComponent(date) + '&_t=' + Date.now(), { cache: 'no-store' })
        .then(function (r) { return r.json(); })
        .then(function (data) {
            if (!data.success) { rcTToast(data.message || 'خطا در بارگذاری', true); return; }
            const lateMap = data.late || {};
            let html = '';
            (data.students || []).forEach(function (s) {
                const status = String(data.attendance[s.id] || 'absent').toLowerCase();
                const isPresent = status === 'present';
                const isLate = !!lateMap[s.id];
                html += '<div class="trc-stu-row">'
                    + '<div class="trc-stu-meta"><span class="trc-stu-name">' + rcTEsc(s.full_name) + '</span>'
                    + '<span class="trc-stu-code">کد: <bdi dir="ltr">' + rcTEsc(s.student_code) + '</bdi></span></div>'
                    + '<div class="trc-stu-actions">'
                    + '<button type="button" class="late-sms-btn' + (isLate ? ' is-sent' : '') + '" data-user="' + s.id + '" data-name="' + rcTEsc(s.full_name) + '"' + (isLate ? ' disabled' : '') + '>'
                    + (isLate ? 'تأخیر ثبت شد' : 'ثبت تأخیر') + '</button>'
                    + '<div class="trc-toggle">'
                    + '<button type="button" class="trc-toggle-btn is-present' + (isPresent ? ' active' : '') + '" data-user="' + s.id + '" data-status="present" onclick="toggleStatus(\'' + s.id + '\', \'present\')">حاضر</button>'
                    + '<button type="button" class="trc-toggle-btn is-absent' + (!isPresent ? ' active' : '') + '" data-user="' + s.id + '" data-status="absent" onclick="toggleStatus(\'' + s.id + '\', \'absent\')">غایب</button>'
                    + '</div><input type="hidden" id="status-' + s.id + '" value="' + status + '"></div></div>';
            });
            document.getElementById('modal-students-body').innerHTML = html;
            document.getElementById('save-attendance-btn').onclick = function () { saveEdit(date); };
        })
        .catch(function () { rcTToast('خطا در ارتباط با سرور', true); });
}

async function deleteAttendanceDate(date) {
    const ok = await rcTConfirm('حذف تاریخ حضور و غیاب', 'آیا مطمئن هستید که تاریخ ' + date + ' حذف شود؟ این عمل قابل بازگشت نیست.', 'حذف تاریخ');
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
            setTimeout(function () { location.reload(); }, 420);
        }
    })
    .catch(function () { rcTToast('خطا در حذف تاریخ', true); });
}

function saveEdit(date) {
    const saveBtn = document.getElementById('save-attendance-btn');
    if (saveBtn) { saveBtn.disabled = true; saveBtn.textContent = 'در حال ذخیره...'; }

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
            setTimeout(function () { location.reload(); }, 420);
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
    const ok = await rcTConfirm('ثبت تأخیر و ارسال پیامک', 'پیامک تأخیر برای «' + name + '» ارسال و وضعیت او حاضر ثبت شود؟', 'ارسال پیامک تأخیر');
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
            btn.textContent = 'تأخیر ثبت شد';
            if (inModal) {
                toggleStatus(String(userId), 'present');
            } else {
                setMainStatus(Number(userId), 'present');
            }
        } else {
            btn.disabled = false;
        }
    })
    .catch(function () { rcTToast('خطا در ارتباط با سرور', true); btn.disabled = false; });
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
