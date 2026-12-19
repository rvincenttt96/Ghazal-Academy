<?php
$title = 'Roll Call';
$current_page = 'attendance.php';
require_once 'layout.php';
require_once '../../includes/db.php';
require_once '../../includes/terms.php';
require_once '../../includes/term-plan.php';
require_once '../../includes/jdate.php';
require_once '../../includes/rollcall.php';
require_role('supervisor');

date_default_timezone_set('Asia/Tehran');
$today_ymd = date('Y-m-d');
$today_eng_w = (int)date('w');
$today_slot = ($today_eng_w === 5) ? 'friday' : (in_array($today_eng_w, [6, 1, 3], true) ? 'even' : 'odd');

$initial_filter = isset($_GET['tab']) && in_array($_GET['tab'], ['today', 'all', 'odd', 'even', 'offcal'], true)
    ? $_GET['tab']
    : 'today';

$stmt = $pdo->query("
    SELECT c.id, c.title, c.teacher_id, c.schedule, c.schedule_type, c.class_type,
           c.is_off_calendar, c.week_days, c.custom_start_date, c.sessions_per_week, c.created_at,
           u.full_name AS teacher_name,
           t.title AS term_title
    FROM classes c
    JOIN users u ON c.teacher_id = u.id
    LEFT JOIN terms t ON c.term_id = t.id
    WHERE (" . term_sql_teaching('t') . " OR c.term_id IS NULL)
      AND IFNULL(c.is_archived, 0) = 0
      AND c.is_deleted = 0
    ORDER BY c.title ASC
");
$classes = $stmt->fetchAll(PDO::FETCH_ASSOC);

$class_ids = [];
$teachers_list = [];
foreach ($classes as $c) {
    $class_ids[] = (int)$c['id'];
    $tn = trim((string)($c['teacher_name'] ?? ''));
    if ($tn !== '') {
        $teachers_list[$tn] = $tn;
    }
}
ksort($teachers_list);

$students_blob_by_class = [];
$sessions_by_class = [];
$late_counts = [];

if ($class_ids) {
    $ph = implode(',', array_fill(0, count($class_ids), '?'));

    $st_stu = $pdo->prepare("
        SELECT cs.class_id, u.full_name, u.username
        FROM class_students cs
        JOIN users u ON u.id = cs.user_id AND u.role = 'student' AND u.is_deleted = 0
        WHERE cs.class_id IN ($ph)
    ");
    $st_stu->execute($class_ids);
    foreach ($st_stu->fetchAll(PDO::FETCH_ASSOC) as $sr) {
        $students_blob_by_class[(int)$sr['class_id']][] = ($sr['full_name'] ?? '') . ' ' . ($sr['username'] ?? '');
    }

    $st_att = $pdo->prepare("
        SELECT class_id, class_date,
               SUM(CASE WHEN status = 'present' OR is_present = 1 THEN 1 ELSE 0 END) AS present_count,
               COUNT(*) AS total_count
        FROM attendance
        WHERE class_id IN ($ph)
          AND class_date IS NOT NULL
          AND class_date != '0000-00-00'
          AND class_date >= '1900-01-01'
        GROUP BY class_id, class_date
        ORDER BY class_id ASC, class_date ASC
    ");
    $st_att->execute($class_ids);
    foreach ($st_att->fetchAll(PDO::FETCH_ASSOC) as $ar) {
        $cid = (int)$ar['class_id'];
        if (count($sessions_by_class[$cid] ?? []) < 14) {
            $sessions_by_class[$cid][] = [
                'date' => (string)$ar['class_date'],
                'present' => (int)$ar['present_count'],
                'total' => (int)$ar['total_count'],
            ];
        }
    }

    rollcall_ensure_late_sms_log($pdo);
    $st_late = $pdo->prepare("
        SELECT class_id, class_date, COUNT(*) AS late_n
        FROM attendance_late_sms_log
        WHERE class_id IN ($ph)
        GROUP BY class_id, class_date
    ");
    $st_late->execute($class_ids);
    foreach ($st_late->fetchAll(PDO::FETCH_ASSOC) as $lr) {
        $late_counts[(int)$lr['class_id'] . '|' . $lr['class_date']] = (int)$lr['late_n'];
    }
}

function sup_rc_is_today_class(array $class, $today_eng_w, $today_slot, $today_ymd) {
    if ($today_slot === 'friday') {
        return false;
    }
    if (!empty($class['is_off_calendar'])) {
        $cs = trim((string)($class['custom_start_date'] ?? ''));
        if ($cs !== '' && $cs !== '0000-00-00' && $today_ymd < $cs) {
            return false;
        }
        $days = function_exists('term_plan_offcal_weekdays')
            ? term_plan_offcal_weekdays($class, $cs !== '' ? $cs : $today_ymd)
            : [];
        return in_array($today_eng_w, $days, true);
    }
    return strtolower(trim((string)($class['schedule_type'] ?? ''))) === $today_slot;
}
?>

<link href="../../assets/css/supervisor/supervisor-attendance.css?v=rc3" rel="stylesheet">

<div class="rc-cockpit">
    <section class="rc-command">
        <div class="rc-command-top">
            <div class="rc-title-block">
                <span class="rc-eyebrow">Roll Call</span>
                <h1>حضور و غیاب کلاس‌ها</h1>
            </div>
            <div class="rc-legend-row">
                <span class="rc-kpi-chip"><span class="rc-dot is-present"></span>همه حاضر</span>
                <span class="rc-kpi-chip"><span class="rc-dot is-partial"></span>غایب دارد</span>
                <span class="rc-kpi-chip"><span class="rc-dot is-absent"></span>همه غایب</span>
                <span class="rc-kpi-chip" id="rcSupCount"><?= count($classes) ?> کلاس</span>
            </div>
        </div>

        <div class="rc-command-controls">
            <div class="rc-search-box">
                <svg class="rc-search-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="11" cy="11" r="8"></circle>
                    <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                </svg>
                <input type="search" id="rcSupSearch" class="rc-search-input" placeholder="جستجوی کلاس، مدرس یا نام/کد زبان‌آموز..." autocomplete="off">
            </div>

            <select id="rcSupTeacher" class="rc-select" aria-label="فیلتر مدرس">
                <option value="all">همه اساتید</option>
                <?php foreach ($teachers_list as $tn): ?>
                    <option value="<?= htmlspecialchars($tn, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($tn, ENT_QUOTES, 'UTF-8') ?></option>
                <?php endforeach; ?>
            </select>

            <div class="rc-seg-bar" role="group" aria-label="فیلتر روز برگزاری" id="rcSupDayPills">
                <button type="button" class="rc-seg-btn<?= $initial_filter === 'today' ? ' is-on' : '' ?>" data-filter="today">امروز</button>
                <button type="button" class="rc-seg-btn<?= $initial_filter === 'all' ? ' is-on' : '' ?>" data-filter="all">همه</button>
                <button type="button" class="rc-seg-btn<?= $initial_filter === 'odd' ? ' is-on' : '' ?>" data-filter="odd">فرد</button>
                <button type="button" class="rc-seg-btn<?= $initial_filter === 'even' ? ' is-on' : '' ?>" data-filter="even">زوج</button>
                <button type="button" class="rc-seg-btn<?= $initial_filter === 'offcal' ? ' is-on' : '' ?>" data-filter="offcal">آف‌کلندر</button>
            </div>
        </div>
    </section>

    <?php if (empty($classes)): ?>
        <div class="rc-empty">
            <h4>کلاسی برای ترم جاری یافت نشد</h4>
            <p>پس از تعریف کلاس‌ها در ترم جاری، ماتریس حضور و غیاب اینجا نمایش داده می‌شود.</p>
        </div>
    <?php else: ?>
        <section class="rc-matrix-card" id="rcTableCard">
            <div class="rc-table-scroll">
                <table class="rc-matrix">
                    <thead>
                        <tr>
                            <th class="rc-sticky-col">کلاس و مدرس</th>
                            <?php for ($i = 1; $i <= 14; $i++): ?>
                                <th><bdi dir="ltr">S.<?= $i ?></bdi></th>
                            <?php endfor; ?>
                        </tr>
                    </thead>
                    <tbody id="rcTableBody">
                        <?php foreach ($classes as $class):
                            $cid = (int)$class['id'];
                            $is_offcal = !empty($class['is_off_calendar']);
                            $stype = strtolower(trim((string)($class['schedule_type'] ?? '')));
                            $day_key = ($stype === 'even' || $stype === 'odd') ? $stype : 'other';
                            $is_today = sup_rc_is_today_class($class, $today_eng_w, $today_slot, $today_ymd);
                            if ($is_offcal && function_exists('term_plan_offcal_day_names')) {
                                $day_lbl = term_plan_offcal_day_names($class) ?: 'آف‌کلندر';
                            } elseif ($day_key === 'even') {
                                $day_lbl = 'زوج';
                            } elseif ($day_key === 'odd') {
                                $day_lbl = 'فرد';
                            } else {
                                $day_lbl = '';
                            }
                            $stu_blob = implode(' ', $students_blob_by_class[$cid] ?? []);
                            $hay_raw = ($class['title'] ?? '') . ' ' . ($class['teacher_name'] ?? '') . ' ' . $stu_blob;
                            $hay = function_exists('mb_strtolower') ? mb_strtolower($hay_raw, 'UTF-8') : strtolower($hay_raw);
                            $sess_list = $sessions_by_class[$cid] ?? [];
                        ?>
                        <tr data-hay="<?= htmlspecialchars($hay, ENT_QUOTES, 'UTF-8') ?>"
                            data-teacher="<?= htmlspecialchars($class['teacher_name'], ENT_QUOTES, 'UTF-8') ?>"
                            data-day="<?= htmlspecialchars($day_key, ENT_QUOTES, 'UTF-8') ?>"
                            data-offcal="<?= $is_offcal ? '1' : '0' ?>"
                            data-today="<?= $is_today ? '1' : '0' ?>">
                            <td class="rc-sticky-col">
                                <div class="rc-class-title">
                                    <bdi><?= htmlspecialchars($class['title'], ENT_QUOTES, 'UTF-8') ?></bdi><?= class_live_dot($class) ?>
                                </div>
                                <div class="rc-class-sub">
                                    <span><?= htmlspecialchars($class['teacher_name'], ENT_QUOTES, 'UTF-8') ?></span>
                                    <?php if ($day_lbl !== ''): ?>
                                        <span class="rc-tag<?= $is_offcal ? ' is-offcal' : '' ?>"><?= htmlspecialchars($day_lbl, ENT_QUOTES, 'UTF-8') ?></span>
                                    <?php endif; ?>
                                    <?php if (!empty($class['teacher_id'])): ?>
                                        <a href="messages.php?user_id=<?= (int)$class['teacher_id'] ?>" title="پیام به استاد" style="display:inline-flex;align-items:center;justify-content:center;width:22px;height:22px;border-radius:6px;background:rgba(81,181,178,0.16);border:1px solid rgba(81,181,178,0.35);color:#99f6e4;text-decoration:none;flex-shrink:0;" aria-label="پیام به استاد">
                                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <?php for ($i = 0; $i < 14; $i++):
                                $s_item = $sess_list[$i] ?? null;
                                if ($s_item):
                                    $date = $s_item['date'];
                                    $present = $s_item['present'];
                                    $total = $s_item['total'];
                                    $late_n = $late_counts[$cid . '|' . $date] ?? 0;

                                    $state = 'is-empty';
                                    if ($total > 0) {
                                        if ($present === $total) $state = 'is-present';
                                        elseif ($present === 0) $state = 'is-absent';
                                        else $state = 'is-partial';
                                    }
                            ?>
                            <td>
                                <button type="button"
                                        class="rc-tile <?= $state ?>"
                                        data-class-id="<?= $cid ?>"
                                        data-date="<?= htmlspecialchars($date, ENT_QUOTES, 'UTF-8') ?>"
                                        onclick="showAttendanceDetails(<?= $cid ?>, '<?= htmlspecialchars($date, ENT_QUOTES, 'UTF-8') ?>')"
                                        title="جلسه <?= $i + 1 ?> · <?= jdate('Y/m/d', strtotime($date)) ?><?= $late_n > 0 ? (' · ' . $late_n . ' تأخیر') : '' ?>">
                                    <span class="rc-tile-date"><bdi dir="ltr"><?= jdate('m/d', strtotime($date)) ?></bdi></span>
                                    <span class="rc-tile-ratio"><bdi dir="ltr"><?= $present ?>/<?= $total ?></bdi></span>
                                    <?php if ($late_n > 0): ?>
                                        <span class="rc-tile-late" aria-label="<?= $late_n ?> تأخیر"><?= $late_n ?></span>
                                    <?php endif; ?>
                                </button>
                            </td>
                            <?php else: ?>
                            <td>
                                <span class="rc-tile is-empty" aria-hidden="true"><span class="rc-tile-dash">—</span></span>
                            </td>
                            <?php endif; endfor; ?>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <div class="rc-empty" id="rcSupEmpty" hidden>
            <h4><?= $today_slot === 'friday' ? 'امروز جمعه است و کلاسی برگزار نمی‌شود' : 'کلاسی با این فیلتر پیدا نشد' ?></h4>
            <p>برای دیدن همه کلاس‌ها، گزینه «همه» را انتخاب کنید یا عبارت جستجو را تغییر دهید.</p>
        </div>
    <?php endif; ?>
</div>

<div class="modal fade" id="attendanceModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">جزئیات حضور و غیاب جلسه</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="بستن"></button>
            </div>
            <div class="modal-body">
                <div id="attendance-details-content">
                    <div class="text-center py-4">
                        <div class="spinner-border text-light" role="status">
                            <span class="visually-hidden">در حال بارگذاری...</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="rc-sup-toast" id="rcSupToast" role="status" aria-live="polite"></div>

<div class="rc-sup-dialog-bg" id="rcSupDialogBg" aria-hidden="true">
    <div class="rc-sup-dialog-box" role="dialog" aria-modal="true" aria-labelledby="rcSupDialogTitle">
        <h4 id="rcSupDialogTitle">تأیید عملیات</h4>
        <p id="rcSupDialogDesc"></p>
        <div id="rcSupDialogInputWrap" hidden>
            <input type="text" id="rcSupDialogInput" class="rc-dialog-input" placeholder="علت غیبت را بنویسید...">
        </div>
        <div class="rc-sup-dialog-actions">
            <button type="button" class="rc-dlg-cancel" id="rcSupDialogCancel">انصراف</button>
            <button type="button" class="rc-dlg-ok" id="rcSupDialogOk">تأیید</button>
        </div>
    </div>
</div>

<script>
function rcEscapeHtml(value) {
    return String(value == null ? '' : value).replace(/[&<>"']/g, function (ch) {
        return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[ch];
    });
}
function rcJsString(value) {
    return String(value == null ? '' : value).replace(/\\/g, '\\\\').replace(/'/g, "\\'");
}

let rcSupToastTimer = null;
function rcFlash(ok, message) {
    const el = document.getElementById('rcSupToast');
    if (!el) return;
    el.textContent = message || (ok ? 'ذخیره شد.' : 'خطا');
    el.className = 'rc-sup-toast is-open ' + (ok ? 'is-ok' : 'is-err');
    clearTimeout(rcSupToastTimer);
    rcSupToastTimer = setTimeout(function () { el.classList.remove('is-open'); }, 3000);
}

function rcDialog(opts) {
    return new Promise(function (resolve) {
        const bg = document.getElementById('rcSupDialogBg');
        const tEl = document.getElementById('rcSupDialogTitle');
        const dEl = document.getElementById('rcSupDialogDesc');
        const inpWrap = document.getElementById('rcSupDialogInputWrap');
        const inp = document.getElementById('rcSupDialogInput');
        const okBtn = document.getElementById('rcSupDialogOk');
        const cancelBtn = document.getElementById('rcSupDialogCancel');

        tEl.textContent = opts.title || 'تأیید عملیات';
        dEl.textContent = opts.desc || '';
        okBtn.textContent = opts.okLabel || 'تأیید';
        if (opts.withInput) {
            inpWrap.hidden = false;
            inp.value = opts.initialValue || '';
            inp.placeholder = opts.placeholder || 'علت غیبت...';
        } else {
            inpWrap.hidden = true;
            inp.value = '';
        }

        bg.classList.add('is-open');
        bg.setAttribute('aria-hidden', 'false');
        if (opts.withInput) setTimeout(function () { inp.focus(); }, 60);

        function close(confirmed) {
            bg.classList.remove('is-open');
            bg.setAttribute('aria-hidden', 'true');
            document.removeEventListener('keydown', onKey);
            okBtn.onclick = null;
            cancelBtn.onclick = null;
            bg.onclick = null;
            resolve(confirmed ? { ok: true, value: inp.value.trim() } : { ok: false, value: '' });
        }
        function onKey(e) {
            if (e.key === 'Escape') close(false);
            if (e.key === 'Enter' && opts.withInput) close(true);
        }
        document.addEventListener('keydown', onKey);
        okBtn.onclick = function () { close(true); };
        cancelBtn.onclick = function () { close(false); };
        bg.onclick = function (e) { if (e.target === bg) close(false); };
    });
}

function applySessionStats(classId, date, present, total) {
    const tile = document.querySelector('.rc-tile[data-class-id="' + classId + '"][data-date="' + date + '"]');
    if (!tile) return;
    tile.classList.remove('is-present', 'is-absent', 'is-partial', 'is-empty');
    present = Number(present || 0);
    total = Number(total || 0);
    let state = 'is-empty';
    if (total > 0) {
        if (present === total) state = 'is-present';
        else if (present === 0) state = 'is-absent';
        else state = 'is-partial';
    }
    tile.classList.add(state);
    const ratio = tile.querySelector('.rc-tile-ratio');
    if (ratio) ratio.innerHTML = '<bdi dir="ltr">' + present + '/' + total + '</bdi>';
}

function showAttendanceDetails(classId, date) {
    const modalEl = document.getElementById('attendanceModal');
    bootstrap.Modal.getOrCreateInstance(modalEl).show();

    fetch('get-attendance-details.php?class_id=' + encodeURIComponent(classId) + '&date=' + encodeURIComponent(date) + '&_t=' + Date.now(), { cache: 'no-store' })
    .then(function (r) { return r.json(); })
    .then(function (data) {
        if (!data.success) {
            document.getElementById('attendance-details-content').innerHTML =
                '<p class="text-center text-danger py-3">' + rcEscapeHtml(data.message || 'خطا در بارگذاری') + '</p>';
            return;
        }
        if (typeof data.present !== 'undefined') {
            applySessionStats(classId, date, data.present, data.total);
        }
        let html = '<div class="rc-modal-meta">'
            + '<div><strong><bdi>' + rcEscapeHtml(data.class_info.title) + '</bdi></strong> · مدرس: ' + rcEscapeHtml(data.class_info.teacher_name || '—') + '</div>'
            + '<div style="color:#94a3b8;">تاریخ: <bdi dir="ltr">' + rcEscapeHtml(data.jalali_date) + '</bdi></div>'
            + '</div><div class="rc-stu-list">';

        (data.students || []).forEach(function (student) {
            const isPresent = student.status === 'present';
            const isLate = !!student.is_late;
            const safeName = rcJsString(student.full_name);
            const reason = String(student.reason || '').trim();

            html += '<div class="rc-stu-row">'
                + '<div class="rc-stu-info">'
                + '<div class="rc-stu-name">' + rcEscapeHtml(student.full_name)
                + (isLate ? ' <span class="rc-badge-late">تأخیر</span>' : '') + '</div>'
                + '<div class="rc-stu-code">کد پرونده: <bdi dir="ltr">' + rcEscapeHtml(student.student_code) + '</bdi></div>'
                + (!isPresent && reason ? '<div class="rc-stu-reason">علت: ' + rcEscapeHtml(reason) + '</div>' : '')
                + '</div>'
                + '<div class="rc-stu-controls">'
                + (isPresent
                    ? '<button type="button" class="rc-pill-btn is-present" onclick="setAttendanceStatus(' + Number(student.id) + ', ' + Number(classId) + ', \'' + rcJsString(date) + '\', \'absent\', \'' + safeName + '\')">حاضر · تغییر به غایب</button>'
                    : '<button type="button" class="rc-pill-btn is-absent" onclick="setAttendanceStatus(' + Number(student.id) + ', ' + Number(classId) + ', \'' + rcJsString(date) + '\', \'present\', \'' + safeName + '\')">غایب · تغییر به حاضر</button>')
                + '<button type="button" class="rc-pill-btn is-late"' + (isLate ? ' disabled' : '')
                + ' onclick="sendLateSms(' + Number(student.id) + ', ' + Number(classId) + ', \'' + rcJsString(date) + '\', \'' + safeName + '\')">'
                + (isLate ? 'تأخیر ثبت شد' : 'ثبت تأخیر') + '</button>'
                + (!isPresent
                    ? '<button type="button" class="rc-pill-btn" onclick="followUpAbsent(' + Number(student.id) + ', ' + Number(classId) + ', \'' + rcJsString(date) + '\', \'' + rcJsString(reason) + '\')">' + (reason ? 'ویرایش علت' : 'ثبت علت غیبت') + '</button>'
                    : '')
                + '</div></div>';
        });

        html += '</div>';
        document.getElementById('attendance-details-content').innerHTML = html;
    })
    .catch(function () {
        document.getElementById('attendance-details-content').innerHTML =
            '<p class="text-center text-danger py-3">خطا در ارتباط با سرور</p>';
    });
}

async function setAttendanceStatus(studentId, classId, date, status, name) {
    const label = name || 'این دانش‌آموز';
    const goingPresent = status === 'present';
    const res = await rcDialog({
        title: goingPresent ? 'تغییر وضعیت به حاضر' : 'تغییر وضعیت به غایب',
        desc: goingPresent
            ? ('وضعیت «' + label + '» به حاضر تغییر کند؟')
            : ('وضعیت «' + label + '» به غایب تغییر کند؟ (علت غیبت اختیاری است):'),
        okLabel: goingPresent ? 'تغییر به حاضر' : 'ثبت غیبت',
        withInput: !goingPresent,
        placeholder: 'علت غیبت (اختیاری)...'
    });
    if (!res.ok) return;

    fetch('ajax-update-attendance.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            student_id: studentId,
            class_id: classId,
            date: date,
            status: status,
            reason: goingPresent ? null : res.value
        })
    })
    .then(function (r) { return r.json(); })
    .then(function (data) {
        rcFlash(!!(data.ok || data.success), data.message);
        if (data.ok || data.success) {
            applySessionStats(classId, date, data.present, data.total);
            setTimeout(function () { showAttendanceDetails(classId, date); }, 320);
        }
    })
    .catch(function () { rcFlash(false, 'خطا در تغییر وضعیت'); });
}

async function sendLateSms(studentId, classId, date, name) {
    const label = name || 'این دانش‌آموز';
    const res = await rcDialog({
        title: 'ثبت تأخیر و ارسال پیامک',
        desc: 'پیامک تأخیر برای «' + label + '» ارسال و وضعیت او حاضر ثبت شود؟',
        okLabel: 'ارسال پیامک تأخیر'
    });
    if (!res.ok) return;

    fetch('ajax-send-late.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ student_id: studentId, class_id: classId, date: date })
    })
    .then(function (r) { return r.json(); })
    .then(function (data) {
        const ok = !!(data.ok || data.success);
        rcFlash(ok, data.message || (ok ? 'پیامک تأخیر ارسال شد.' : 'خطا در ارسال پیامک تأخیر'));
        if (ok) setTimeout(function () { showAttendanceDetails(classId, date); }, 400);
    })
    .catch(function () { rcFlash(false, 'خطا در ارتباط با سرور'); });
}

async function followUpAbsent(studentId, classId, date, existingReason) {
    const res = await rcDialog({
        title: 'ثبت علت غیبت',
        desc: 'علت غیبت زبان‌آموز را وارد کنید:',
        okLabel: 'ذخیره علت غیبت',
        withInput: true,
        initialValue: existingReason || '',
        placeholder: 'مثلاً بیماری، سفر، مشکل اینترنت...'
    });
    if (!res.ok || !res.value) return;

    fetch('ajax-followup-absence.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ student_id: studentId, class_id: classId, date: date, reason: res.value })
    })
    .then(function (r) { return r.json(); })
    .then(function (data) {
        rcFlash(!!data.success, data.message);
        if (data.success) {
            applySessionStats(classId, date, data.present, data.total);
            setTimeout(function () { showAttendanceDetails(classId, date); }, 360);
        }
    })
    .catch(function () { rcFlash(false, 'خطا در ارتباط با سرور'); });
}

(function () {
    const searchEl = document.getElementById('rcSupSearch');
    const teacherEl = document.getElementById('rcSupTeacher');
    const dayPills = document.getElementById('rcSupDayPills');
    const tbody = document.getElementById('rcTableBody');
    const tableCard = document.getElementById('rcTableCard');
    const emptyEl = document.getElementById('rcSupEmpty');
    const countEl = document.getElementById('rcSupCount');
    if (!tbody) return;

    let activeFilter = <?= json_encode($initial_filter) ?>;

    function applyFilters() {
        const q = searchEl ? (searchEl.value || '').trim().toLowerCase() : '';
        const teacher = teacherEl ? teacherEl.value : 'all';
        let shown = 0;

        tbody.querySelectorAll('tr').forEach(function (tr) {
            const hay = tr.getAttribute('data-hay') || '';
            const cTeacher = tr.getAttribute('data-teacher') || '';
            const cDay = tr.getAttribute('data-day') || '';
            const isOff = tr.getAttribute('data-offcal') === '1';
            const isToday = tr.getAttribute('data-today') === '1';

            const okQ = !q || hay.indexOf(q) !== -1;
            const okT = teacher === 'all' || cTeacher === teacher;
            let okD = true;
            if (activeFilter === 'today') okD = isToday;
            else if (activeFilter === 'offcal') okD = isOff;
            else if (activeFilter === 'odd' || activeFilter === 'even') okD = cDay === activeFilter;

            const vis = okQ && okT && okD;
            tr.hidden = !vis;
            if (vis) shown += 1;
        });

        if (countEl) countEl.textContent = shown + ' کلاس';
        if (tableCard) tableCard.hidden = shown === 0;
        if (emptyEl) emptyEl.hidden = shown > 0;
    }

    if (searchEl) searchEl.addEventListener('input', applyFilters);
    if (teacherEl) teacherEl.addEventListener('change', applyFilters);
    if (dayPills) {
        dayPills.addEventListener('click', function (e) {
            const btn = e.target.closest('[data-filter]');
            if (!btn) return;
            activeFilter = btn.getAttribute('data-filter') || 'all';
            dayPills.querySelectorAll('[data-filter]').forEach(function (b) {
                b.classList.toggle('is-on', b === btn);
            });
            applyFilters();
        });
    }

    applyFilters();
})();
</script>

<?php require_once 'layout-end.php'; ?>
