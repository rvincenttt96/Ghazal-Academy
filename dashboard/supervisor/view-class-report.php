<?php
if (isset($_GET['ajax']) ||
    (!empty($_SERVER['CONTENT_TYPE']) && strpos($_SERVER['CONTENT_TYPE'], 'application/json') !== false)) {

    require_once '../../includes/db.php';
    require_once '../../includes/auth.php';
    require_once '../../includes/quizzes.php';
    require_role('supervisor');
    header('Content-Type: application/json; charset=utf-8');
    quizzes_ensure_schema($pdo);

    if (!empty($_SERVER['CONTENT_TYPE']) && strpos($_SERVER['CONTENT_TYPE'], 'application/json') !== false) {
        $input = json_decode(file_get_contents('php://input'), true);
    } else {
        $input = $_POST;
    }

    $action = $input['action'] ?? '';

    try {
        $class_id = (int)($input['class_id'] ?? 0);
        if (!$class_id) {
            throw new Exception('شناسه کلاس نامعتبر است.');
        }

        $stmt = $pdo->prepare("SELECT c.id FROM classes c WHERE c.id = ?");
        $stmt->execute([$class_id]);
        if (!$stmt->fetch()) {
            throw new Exception('دسترسی غیرمجاز.');
        }

        if ($action === 'save_quiz_score') {
            $student_id = (int)($input['student_id'] ?? 0);
            $quiz_num = (int)($input['quiz_num'] ?? 0);
            $score = trim((string)($input['score'] ?? ''));
            $config = quizzes_config();

            if (!$student_id || !isset($config[$quiz_num])) {
                throw new Exception('اطلاعات نامعتبر است.');
            }

            $max_score = (int)$config[$quiz_num]['max'];
            $parsed = quizzes_parse_input($score, $max_score);
            if ($score !== '' && $parsed === null) {
                throw new Exception("نمره باید بین 0 تا $max_score باشد.");
            }

            $quiz_field = 'quiz_' . $quiz_num;
            $stmt = $pdo->prepare("
                INSERT INTO student_quizzes (user_id, class_id, $quiz_field)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE $quiz_field = ?
            ");
            $stmt->execute([$student_id, $class_id, $parsed, $parsed]);

            echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);
            exit;

        } elseif ($action === 'save_supervisor_score') {
            $student_id = (int)($input['student_id'] ?? 0);
            $score = trim((string)($input['score'] ?? ''));

            if (!$student_id) {
                throw new Exception('اطلاعات نامعتبر است.');
            }

            if ($score !== '' && (!is_numeric($score) || $score < 0 || $score > 100)) {
                throw new Exception('نمره سوپروایزر باید بین 0 تا 100 باشد.');
            }

            $stmt = $pdo->prepare("
                INSERT INTO supervisor_scores (user_id, class_id, supervisor_score)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE supervisor_score = ?
            ");
            $val = $score !== '' ? (float)$score : null;
            $stmt->execute([$student_id, $class_id, $val, $val]);

            echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);
            exit;

        } elseif ($action === 'toggle_skip_interview') {
            $skip = !empty($input['skip']) ? 1 : 0;
            $pdo->prepare("UPDATE classes SET skip_interview_in_report = ? WHERE id = ?")
                ->execute([$skip, $class_id]);
            echo json_encode([
                'success' => true,
                'skip_interview' => $skip,
                'message' => $skip
                    ? 'نمره مصاحبه برای این کلاس در کارنامه بی‌اثر شد (نمره نهایی = ۱۰۰٪ نمره کلاسی).'
                    : 'تأثیر نمره مصاحبه در کارنامه این کلاس مجدداً فعال شد.',
            ], JSON_UNESCAPED_UNICODE);
            exit;

        } elseif ($action === 'submit_score') {
            $student_id = (int)($input['student_id'] ?? 0);

            if (!$student_id) {
                throw new Exception('اطلاعات نامعتبر است.');
            }

            $st_skip = $pdo->prepare("SELECT IFNULL(skip_interview_in_report, 0) FROM classes WHERE id = ? LIMIT 1");
            $st_skip->execute([$class_id]);
            $skip_interview = (int)$st_skip->fetchColumn() === 1;

            $stmt = $pdo->prepare("
                SELECT supervisor_score FROM supervisor_scores
                WHERE user_id = ? AND class_id = ?
            ");
            $stmt->execute([$student_id, $class_id]);
            $score_data = $stmt->fetch();

            if (!$skip_interview && (!$score_data || $score_data['supervisor_score'] === null)) {
                throw new Exception('لطفاً ابتدا نمره مصاحبه (Interview Mark) را وارد کنید.');
            }

            if ($score_data) {
                $stmt = $pdo->prepare("
                    UPDATE supervisor_scores
                    SET is_submitted = 1, submitted_at = NOW()
                    WHERE user_id = ? AND class_id = ?
                ");
                $stmt->execute([$student_id, $class_id]);
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO supervisor_scores (user_id, class_id, supervisor_score, is_submitted, submitted_at)
                    VALUES (?, ?, NULL, 1, NOW())
                ");
                $stmt->execute([$student_id, $class_id]);
            }

            try {
                require_once __DIR__ . '/../../includes/messages/messenger.php';
                $ctitle = '';
                $st_ct = $pdo->prepare("SELECT title FROM classes WHERE id = ? LIMIT 1");
                $st_ct->execute([$class_id]);
                $ctitle = (string)($st_ct->fetchColumn() ?: '');
                msg_send_system_notice($pdo, [
                    'exclude_user_id' => (int)($_SESSION['user_id'] ?? 0),
                    'sender_role' => 'supervisor',
                    'target_user_id' => $student_id,
                    'push_title' => 'کارنامه شما تأیید شد' . ($ctitle !== '' ? (' — ' . $ctitle) : ''),
                    'body' => 'کارنامه پایان ترم شما' . ($ctitle !== '' ? (' برای کلاس ' . $ctitle) : '') . ' توسط سوپروایزر تأیید شد و هم‌اکنون در بخش کارنامه (Report Card) قابل مشاهده است.',
                ]);
            } catch (Throwable $e) {}

            echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);
            exit;

        } elseif ($action === 'unsubmit_score') {
            $student_id = (int)($input['student_id'] ?? 0);
            if (!$student_id) {
                throw new Exception('اطلاعات نامعتبر است.');
            }

            $stmt = $pdo->prepare("
                UPDATE supervisor_scores
                SET is_submitted = 0, submitted_at = NULL
                WHERE user_id = ? AND class_id = ?
            ");
            $stmt->execute([$student_id, $class_id]);

            echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);
            exit;

        } else {
            throw new Exception('عملیات نامعتبر است.');
        }

    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

$title = 'کارنامه کلاس';
$current_page = 'report-card.php';
require_once 'layout.php';
require_once '../../includes/db.php';
require_once '../../includes/quizzes.php';
require_once '../../includes/report-card.php';
require_role('supervisor');
quizzes_ensure_schema($pdo);

$class_id = (int)($_GET['class_id'] ?? 0);
if (!$class_id) {
    header('Location: report-card.php');
    exit;
}

$stmt = $pdo->prepare("
    SELECT c.id, c.title, c.term_id, c.schedule, c.schedule_type,
           IFNULL(c.skip_interview_in_report, 0) AS skip_interview_in_report,
           u.full_name AS teacher_name,
           t.title AS term_title
    FROM classes c
    JOIN users u ON c.teacher_id = u.id
    LEFT JOIN terms t ON c.term_id = t.id
    WHERE c.id = ?
");
$stmt->execute([$class_id]);
$class_info = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$class_info) {
    header('Location: report-card.php');
    exit;
}

$back_term_id = (int)($_GET['term_id'] ?? $class_info['term_id'] ?? 0);
$back_url = $back_term_id > 0 ? ('report-card.php?term_id=' . $back_term_id) : 'report-card.php';

$quiz_config = quizzes_config();
$stmt = $pdo->prepare("
    SELECT
        s.id, s.full_name, s.username,
        " . quizzes_sql_columns('sq') . ",
        ss.supervisor_score, ss.is_submitted
    FROM users s
    JOIN class_students cs ON s.id = cs.user_id
    LEFT JOIN student_quizzes sq ON s.id = sq.user_id AND sq.class_id = ?
    LEFT JOIN supervisor_scores ss ON s.id = ss.user_id AND ss.class_id = ?
    WHERE cs.class_id = ? AND s.role = 'student' AND s.is_deleted = 0
    ORDER BY s.full_name ASC
");
$stmt->execute([$class_id, $class_id, $class_id]);
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

$student_ids = array_map(function ($s) { return (int)$s['id']; }, $students);
$histories = report_card_load_student_histories($pdo, $student_ids);
?>

<link href="../../assets/css/supervisor/supervisor-report-card.css?v=rc2" rel="stylesheet">

<?php if (empty($students)): ?>
    <div class="card">
        <div class="card-header bg-danger">
            <div>
                <h1 class="mb-0">Report Card · <bdi><?= htmlspecialchars($class_info['title'], ENT_QUOTES, 'UTF-8') ?></bdi></h1>
                <div class="rc-class-head-meta">
                    <span class="rc-class-head-chip">مدرس: <?= htmlspecialchars($class_info['teacher_name'], ENT_QUOTES, 'UTF-8') ?></span>
                    <?php if (!empty($class_info['term_title'])): ?>
                        <span class="rc-class-head-chip">ترم: <?= htmlspecialchars($class_info['term_title'], ENT_QUOTES, 'UTF-8') ?></span>
                    <?php endif; ?>
                </div>
            </div>
            <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                <label class="rc-skip-int-pill<?= !empty($class_info['skip_interview_in_report']) ? ' is-on' : '' ?>" id="rcSkipInterviewPill" style="display:inline-flex;align-items:center;gap:8px;background:rgba(15,23,42,0.55);border:1px solid rgba(255,255,255,0.22);border-radius:11px;padding:7px 12px;cursor:pointer;font-size:0.8rem;font-weight:700;color:#f8fafc;user-select:none;margin:0;">
                    <input type="checkbox" id="rcSkipInterviewToggle" <?= !empty($class_info['skip_interview_in_report']) ? 'checked' : '' ?> style="width:16px;height:16px;accent-color:#f59e0b;cursor:pointer;">
                    <span>بدون مصاحبه (بی‌اثر در کارنامه)</span>
                </label>
                <a href="<?= htmlspecialchars($back_url, ENT_QUOTES, 'UTF-8') ?>" class="btn btn-light">بازگشت به لیست کلاس‌ها</a>
            </div>
        </div>
        <div class="card-body text-center py-5">
            <h4>دانش‌آموزی در این کلاس یافت نشد</h4>
        </div>
    </div>
<?php else: ?>
    <div class="card">
        <div class="card-header bg-danger">
            <div>
                <h1 class="mb-0">Report Card · <bdi><?= htmlspecialchars($class_info['title'], ENT_QUOTES, 'UTF-8') ?></bdi></h1>
                <div class="rc-class-head-meta">
                    <span class="rc-class-head-chip">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                            <circle cx="12" cy="7" r="4"></circle>
                        </svg>
                        مدرس: <?= htmlspecialchars($class_info['teacher_name'], ENT_QUOTES, 'UTF-8') ?>
                    </span>
                    <?php if (!empty($class_info['term_title'])): ?>
                        <span class="rc-class-head-chip">ترم: <?= htmlspecialchars($class_info['term_title'], ENT_QUOTES, 'UTF-8') ?></span>
                    <?php endif; ?>
                    <span class="rc-class-head-chip"><?= count($students) ?> زبان‌آموز</span>
                </div>
            </div>
            <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                <label class="rc-skip-int-pill<?= !empty($class_info['skip_interview_in_report']) ? ' is-on' : '' ?>" id="rcSkipInterviewPill" style="display:inline-flex;align-items:center;gap:8px;background:rgba(15,23,42,0.55);border:1px solid rgba(255,255,255,0.22);border-radius:11px;padding:7px 12px;cursor:pointer;font-size:0.8rem;font-weight:700;color:#f8fafc;user-select:none;margin:0;">
                    <input type="checkbox" id="rcSkipInterviewToggle" <?= !empty($class_info['skip_interview_in_report']) ? 'checked' : '' ?> style="width:16px;height:16px;accent-color:#f59e0b;cursor:pointer;">
                    <span>بدون مصاحبه (بی‌اثر در کارنامه)</span>
                </label>
                <a href="<?= htmlspecialchars($back_url, ENT_QUOTES, 'UTF-8') ?>" class="btn btn-light">بازگشت به لیست کلاس‌ها</a>
            </div>
        </div>
        <div class="card-body">
            <div class="table-responsive" style="overflow-x: auto; -webkit-overflow-scrolling: touch;">
                <table class="table table-bordered table-striped table-hover report-card-table align-middle" style="min-width: 1360px; font-variant-numeric: tabular-nums;">
                    <thead class="table-light text-center">
                        <tr>
                            <th style="min-width: 150px;">Learners name</th>
                            <th style="min-width: 80px;">ID</th>
                            <?php foreach ($quiz_config as $num => $q): ?>
                            <th style="min-width: 80px;<?= $num === 10 ? ' background:linear-gradient(135deg,#c9a227,#8a5a12);color:#fff;' : '' ?>">
                                <?= htmlspecialchars($q['title'], ENT_QUOTES, 'UTF-8') ?><br>(<?= (int)$q['max'] ?>)
                            </th>
                            <?php endforeach; ?>
                            <th style="min-width: 64px;">Total<br>(100)</th>
                            <th style="min-width: 100px;">Interview Mark</th>
                            <th style="min-width: 195px;">Confirm &amp; Card</th>
                        </tr>
                    </thead>
                    <tbody class="text-center">
                        <?php
                        $class_skip_interview = !empty($class_info['skip_interview_in_report']);
                        foreach ($students as $student):
                            $sid = (int)$student['id'];
                            $student['skip_interview_in_report'] = $class_skip_interview ? 1 : 0;
                            $t = quizzes_grade_totals($student);
                            $progress_series = report_card_build_progress_series(
                                $histories[$sid] ?? [],
                                $class_id,
                                $class_info['title'],
                                $t['final_score']
                            );
                            $prior_only = array_values(array_filter($progress_series, function ($p) {
                                return empty($p['current']);
                            }));
                            $is_sub = !empty($student['is_submitted']);
                        ?>
                        <tr data-student-row="<?= $sid ?>"
                            data-student-name="<?= htmlspecialchars($student['full_name'], ENT_QUOTES, 'UTF-8') ?>"
                            data-student-code="<?= htmlspecialchars($student['username'], ENT_QUOTES, 'UTF-8') ?>"
                            data-submitted="<?= $is_sub ? '1' : '0' ?>"
                            data-prior="<?= htmlspecialchars(json_encode($prior_only, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>">
                            <td class="text-start fw-bold text-nowrap"><?= htmlspecialchars($student['full_name'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><bdi dir="ltr"><?= htmlspecialchars($student['username'], ENT_QUOTES, 'UTF-8') ?></bdi></td>
                            <?php foreach ($quiz_config as $quiz_num => $q):
                                $val = $t['quizzes'][$quiz_num];
                            ?>
                            <td>
                                <input type="number"
                                       class="form-control form-control-sm quiz-input mx-auto text-center"
                                       data-student-id="<?= $sid ?>"
                                       data-quiz-num="<?= $quiz_num ?>"
                                       data-class-id="<?= $class_id ?>"
                                       min="0"
                                       max="<?= (int)$q['max'] ?>"
                                       value="<?= quizzes_filled($val) ? number_format($val, 0) : '' ?>"
                                       style="width: 62px;">
                            </td>
                            <?php endforeach; ?>
                            <td class="total-score fw-bold text-primary fs-5"><?= $t['has_quiz_scores'] ? (int)$t['class_total'] : '—' ?></td>
                            <td>
                                <input type="number"
                                       class="form-control form-control-sm supervisor-input mx-auto text-center"
                                       data-student-id="<?= $sid ?>"
                                       data-class-id="<?= $class_id ?>"
                                       min="0"
                                       max="100"
                                       value="<?= $student['supervisor_score'] !== null ? number_format($student['supervisor_score'], 0) : '' ?>"
                                       placeholder="<?= $class_skip_interview ? 'بدون مصاحبه' : '' ?>"
                                       <?= $class_skip_interview ? 'disabled' : '' ?>
                                       style="width: 72px;<?= $class_skip_interview ? ' opacity:0.45;' : '' ?>">
                            </td>
                            <td>
                                <div class="rc-action-stack" data-action-cell="<?= $sid ?>">
                                    <?php if ($is_sub): ?>
                                        <span class="badge bg-success py-2">Confirmed</span>
                                        <button type="button"
                                                class="rc-btn-icon is-unconfirm js-unsubmit"
                                                data-student-id="<?= $sid ?>"
                                                data-class-id="<?= $class_id ?>"
                                                title="لغو تأیید کارنامه">لغو</button>
                                    <?php else: ?>
                                        <button type="button"
                                                class="rc-btn-icon is-confirm js-submit"
                                                data-student-id="<?= $sid ?>"
                                                data-class-id="<?= $class_id ?>">Confirm</button>
                                    <?php endif; ?>
                                    <button type="button"
                                            class="rc-btn-icon is-card js-preview-card"
                                            data-student-id="<?= $sid ?>"
                                            title="مشاهده و دانلود کارنامه تصویری">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <rect x="3" y="3" width="18" height="18" rx="2"></rect>
                                            <circle cx="8.5" cy="8.5" r="1.5"></circle>
                                            <polyline points="21 15 16 10 5 21"></polyline>
                                        </svg>
                                        <span>Card</span>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="rc-toast" id="rcToast" role="status" aria-live="polite"></div>

<div class="rc-confirm-backdrop" id="rcConfirmBackdrop" aria-hidden="true">
    <div class="rc-confirm-box" role="dialog" aria-modal="true" aria-labelledby="rcConfirmTitle">
        <h4 id="rcConfirmTitle">تأیید عملیات</h4>
        <p id="rcConfirmDesc"></p>
        <div class="rc-confirm-actions">
            <button type="button" class="rc-confirm-cancel" id="rcConfirmCancel">انصراف</button>
            <button type="button" class="rc-confirm-ok" id="rcConfirmOk">تأیید</button>
        </div>
    </div>
</div>

<?php report_card_render_modal(); ?>

<script>
(function () {
    const CLASS_TITLE = <?= json_encode($class_info['title'], JSON_UNESCAPED_UNICODE) ?>;
    const TEACHER_NAME = <?= json_encode($class_info['teacher_name'], JSON_UNESCAPED_UNICODE) ?>;
    const TERM_TITLE = <?= json_encode($class_info['term_title'] ?? '', JSON_UNESCAPED_UNICODE) ?>;
    const CLASS_ID = <?= (int)$class_id ?>;
    let SKIP_INTERVIEW = <?= !empty($class_info['skip_interview_in_report']) ? 'true' : 'false' ?>;

    let toastTimer = null;
    window.rcToast = function (msg, isError) {
        const el = document.getElementById('rcToast');
        if (!el) return;
        el.textContent = msg;
        el.className = 'rc-toast is-open ' + (isError ? 'is-err' : 'is-ok');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () {
            el.classList.remove('is-open');
        }, 2600);
    };

    function rcConfirm(title, desc, okLabel) {
        return new Promise(function (resolve) {
            const bg = document.getElementById('rcConfirmBackdrop');
            const tEl = document.getElementById('rcConfirmTitle');
            const dEl = document.getElementById('rcConfirmDesc');
            const okBtn = document.getElementById('rcConfirmOk');
            const cancelBtn = document.getElementById('rcConfirmCancel');
            tEl.textContent = title;
            dEl.textContent = desc;
            okBtn.textContent = okLabel || 'تأیید';
            bg.classList.add('is-open');
            bg.setAttribute('aria-hidden', 'false');

            function close(val) {
                bg.classList.remove('is-open');
                bg.setAttribute('aria-hidden', 'true');
                document.removeEventListener('keydown', onKey);
                okBtn.onclick = null;
                cancelBtn.onclick = null;
                bg.onclick = null;
                resolve(val);
            }
            function onKey(e) {
                if (e.key === 'Escape') close(false);
            }
            document.addEventListener('keydown', onKey);
            okBtn.onclick = function () { close(true); };
            cancelBtn.onclick = function () { close(false); };
            bg.onclick = function (e) { if (e.target === bg) close(false); };
        });
    }

    function readRowMetrics(row) {
        let quizTotal = 0;
        let presence = 0;
        let activity = 0;
        let bonus = 0;
        let rawTotal = 0;
        let any = false;

        row.querySelectorAll('input.quiz-input').forEach(function (inp) {
            const qn = parseInt(inp.dataset.quizNum, 10);
            if (inp.value !== '') {
                any = true;
                const v = Math.round(parseFloat(inp.value) || 0);
                rawTotal += v;
                if (qn >= 1 && qn <= 7) quizTotal += v;
                else if (qn === 8) presence = v;
                else if (qn === 9) activity = v;
                else if (qn === 10) bonus = v;
            }
        });

        const classTotal = Math.min(100, rawTotal);
        const supInp = row.querySelector('input.supervisor-input');
        const supRaw = supInp ? supInp.value.trim() : '';
        const supScore = supRaw !== '' ? Math.round(parseFloat(supRaw) || 0) : null;
        const finalScore = SKIP_INTERVIEW
            ? classTotal
            : Math.min(100, Math.round((classTotal + ((supScore || 0) * 2)) / 3));

        return {
            any: any,
            quizTotal: quizTotal,
            presence: presence,
            activity: activity,
            bonus: bonus,
            classTotal: classTotal,
            supScore: supScore,
            finalScore: finalScore
        };
    }

    function updateTotalScore(studentId) {
        const row = document.querySelector('tr[data-student-row="' + studentId + '"]');
        if (!row) return;
        const m = readRowMetrics(row);
        row.querySelector('.total-score').textContent = m.any ? String(m.classTotal) : '—';
    }

    function renderActionCell(studentId, isSubmitted) {
        const row = document.querySelector('tr[data-student-row="' + studentId + '"]');
        const cell = document.querySelector('[data-action-cell="' + studentId + '"]');
        if (!row || !cell) return;
        row.setAttribute('data-submitted', isSubmitted ? '1' : '0');
        const cardBtnHtml = '<button type="button" class="rc-btn-icon is-card js-preview-card" data-student-id="' + studentId + '" title="مشاهده و دانلود کارنامه تصویری">'
            + '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"></rect><circle cx="8.5" cy="8.5" r="1.5"></circle><polyline points="21 15 16 10 5 21"></polyline></svg>'
            + '<span>Card</span></button>';
        if (isSubmitted) {
            cell.innerHTML = '<span class="badge bg-success py-2">Confirmed</span>'
                + '<button type="button" class="rc-btn-icon is-unconfirm js-unsubmit" data-student-id="' + studentId + '" data-class-id="' + CLASS_ID + '" title="لغو تأیید کارنامه">لغو</button>'
                + cardBtnHtml;
        } else {
            cell.innerHTML = '<button type="button" class="rc-btn-icon is-confirm js-submit" data-student-id="' + studentId + '" data-class-id="' + CLASS_ID + '">Confirm</button>'
                + cardBtnHtml;
        }
    }

    function postAjax(payload) {
        return fetch('?ajax=1', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        }).then(function (r) { return r.json(); });
    }

    document.querySelectorAll('.quiz-input').forEach(function (input) {
        input.addEventListener('change', function () {
            const self = this;
            const studentId = self.dataset.studentId;
            postAjax({
                action: 'save_quiz_score',
                student_id: studentId,
                class_id: self.dataset.classId,
                quiz_num: self.dataset.quizNum,
                score: self.value
            }).then(function (data) {
                if (data.success) {
                    updateTotalScore(studentId);
                    rcToast('نمره ذخیره شد', false);
                } else {
                    rcToast(data.message || 'خطا در ذخیره نمره', true);
                    self.value = '';
                }
            }).catch(function () {
                rcToast('خطا در ارتباط با سرور', true);
            });
        });
    });

    const skipToggle = document.getElementById('rcSkipInterviewToggle');
    if (skipToggle) {
        skipToggle.addEventListener('change', function () {
            const nextVal = this.checked ? 1 : 0;
            const self = this;
            self.disabled = true;
            postAjax({ action: 'toggle_skip_interview', class_id: CLASS_ID, skip: nextVal })
                .then(function (data) {
                    self.disabled = false;
                    if (data && data.success) {
                        SKIP_INTERVIEW = nextVal === 1;
                        document.querySelectorAll('input.supervisor-input').forEach(function (inp) {
                            inp.disabled = SKIP_INTERVIEW;
                            inp.style.opacity = SKIP_INTERVIEW ? '0.45' : '';
                            inp.placeholder = SKIP_INTERVIEW ? 'بدون مصاحبه' : '';
                        });
                        rcToast(data.message || 'تنظیمات مصاحبه ذخیره شد', false);
                    } else {
                        self.checked = !self.checked;
                        rcToast((data && data.message) || 'خطا در ذخیره تنظیمات', true);
                    }
                })
                .catch(function () {
                    self.disabled = false;
                    self.checked = !self.checked;
                    rcToast('خطا در ارتباط با سرور', true);
                });
        });
    }

    document.querySelectorAll('.supervisor-input').forEach(function (input) {
        input.addEventListener('change', function () {
            const self = this;
            postAjax({
                action: 'save_supervisor_score',
                student_id: self.dataset.studentId,
                class_id: self.dataset.classId,
                score: self.value
            }).then(function (data) {
                if (data.success) {
                    rcToast('نمره مصاحبه ذخیره شد', false);
                } else {
                    rcToast(data.message || 'خطا در ذخیره نمره مصاحبه', true);
                    self.value = '';
                }
            }).catch(function () {
                rcToast('خطا در ارتباط با سرور', true);
            });
        });
    });

    document.addEventListener('click', async function (e) {
        const subBtn = e.target.closest('.js-submit');
        if (subBtn) {
            const studentId = subBtn.dataset.studentId;
            const row = document.querySelector('tr[data-student-row="' + studentId + '"]');
            const sName = row ? row.getAttribute('data-student-name') : '';
            const ok = await rcConfirm(
                'تأیید و انتشار کارنامه',
                'آیا مطمئن هستید که کارنامه «' + sName + '» تأیید و برای زبان‌آموز باز شود؟',
                'تأیید نهایی'
            );
            if (!ok) return;
            subBtn.disabled = true;
            try {
                const data = await postAjax({ action: 'submit_score', student_id: studentId, class_id: CLASS_ID });
                if (data.success) {
                    renderActionCell(studentId, true);
                    rcToast('کارنامه با موفقیت تأیید شد', false);
                } else {
                    subBtn.disabled = false;
                    rcToast(data.message || 'خطا در تأیید کارنامه', true);
                }
            } catch (_) {
                subBtn.disabled = false;
                rcToast('خطا در ارتباط با سرور', true);
            }
            return;
        }

        const unsubBtn = e.target.closest('.js-unsubmit');
        if (unsubBtn) {
            const studentId = unsubBtn.dataset.studentId;
            const row = document.querySelector('tr[data-student-row="' + studentId + '"]');
            const sName = row ? row.getAttribute('data-student-name') : '';
            const ok = await rcConfirm(
                'لغو تأیید کارنامه',
                'تأیید کارنامه «' + sName + '» برداشته شود؟ (تا تأیید مجدد، دکمه دانلود برای زبان‌آموز قفل می‌شود)',
                'لغو تأیید'
            );
            if (!ok) return;
            unsubBtn.disabled = true;
            try {
                const data = await postAjax({ action: 'unsubmit_score', student_id: studentId, class_id: CLASS_ID });
                if (data.success) {
                    renderActionCell(studentId, false);
                    rcToast('تأیید کارنامه لغو شد', false);
                } else {
                    unsubBtn.disabled = false;
                    rcToast(data.message || 'خطا در لغو تأیید', true);
                }
            } catch (_) {
                unsubBtn.disabled = false;
                rcToast('خطا در ارتباط با سرور', true);
            }
            return;
        }

        const cardBtn = e.target.closest('.js-preview-card');
        if (cardBtn) {
            const studentId = cardBtn.dataset.studentId;
            const row = document.querySelector('tr[data-student-row="' + studentId + '"]');
            if (!row) return;
            const m = readRowMetrics(row);
            let prior = [];
            try { prior = JSON.parse(row.getAttribute('data-prior') || '[]'); } catch (_) { prior = []; }
            const progress = prior.concat([{ label: CLASS_TITLE, score: m.finalScore, current: true }]);

            openReportModal({
                student_name: row.getAttribute('data-student-name') || '',
                student_id: row.getAttribute('data-student-code') || '',
                class_name: CLASS_TITLE,
                teacher_name: TEACHER_NAME,
                term_title: TERM_TITLE,
                quiz_total: m.quizTotal,
                class_activity: m.activity,
                presence: m.presence,
                bonus: m.bonus,
                sup_score: m.supScore,
                skip_interview: SKIP_INTERVIEW,
                final_score: m.finalScore,
                is_submitted: row.getAttribute('data-submitted') === '1',
                progress: progress
            });
        }
    });
})();
</script>

<?php require_once 'layout-end.php'; ?>
