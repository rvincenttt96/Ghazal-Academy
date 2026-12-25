<?php
require_once '../../includes/auth.php';
require_role('student');

require_once '../../includes/db.php';
require_once '../../includes/terms.php';
require_once '../../includes/quizzes.php';
require_once '../../includes/report-card.php';
term_ensure_schema($pdo);
quizzes_ensure_schema($pdo);

$user_id = (int)$_SESSION['user_id'];
$current_page = 'report-card.php';
$title = 'Report Card';

$stmt_user = $pdo->prepare("SELECT full_name, username FROM users WHERE id = ?");
$stmt_user->execute([$user_id]);
$student_info = $stmt_user->fetch(PDO::FETCH_ASSOC) ?: ['full_name' => '', 'username' => ''];

require_once 'layout.php';

$stmt = $pdo->prepare("
    SELECT
        c.id AS class_id,
        c.title AS class_title,
        c.teacher_id,
        IFNULL(c.skip_interview_in_report, 0) AS skip_interview_in_report,
        u_teacher.full_name AS teacher_name,
        t.title AS term_title,
        t.is_archived,
        t.starts_on,
        " . quizzes_sql_columns('sq') . ",
        ss.supervisor_score,
        ss.is_submitted,
        ss.submitted_at,
        ml.communication_dev, ml.learning_eng, ml.learning_cons, ml.personal_growth
    FROM classes c
    JOIN terms t ON c.term_id = t.id
    JOIN class_students cs ON c.id = cs.class_id
    LEFT JOIN users u_teacher ON c.teacher_id = u_teacher.id
    LEFT JOIN student_quizzes sq ON cs.user_id = sq.user_id AND c.id = sq.class_id
    LEFT JOIN supervisor_scores ss ON cs.user_id = ss.user_id AND c.id = ss.class_id
    LEFT JOIN mind_lingo ml ON cs.user_id = ml.student_id AND c.id = ml.class_id
    WHERE cs.user_id = ? AND c.is_deleted = 0 AND t.is_deleted = 0
    ORDER BY t.created_at DESC, c.title
");
$stmt->execute([$user_id]);
$grades = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Real chronological history for this student (for Term Progress chart)
$all_histories = report_card_load_student_histories($pdo, [$user_id]);
$my_history = $all_histories[$user_id] ?? [];

function student_rc_render_rows(array $rows, array $student_info, array $my_history, $show_term_col = false) {
    foreach ($rows as $grade):
        $t = quizzes_grade_totals($grade);
        $quizzes = $t['quizzes'];
        $has_quiz_scores = $t['has_quiz_scores'];
        $is_submitted = $t['is_submitted'];
        $progress = report_card_build_progress_series(
            $my_history,
            (int)$grade['class_id'],
            (string)$grade['class_title'],
            (int)$t['final_score']
        );
        $gen_data = htmlspecialchars(json_encode([
            'student_name' => $student_info['full_name'],
            'student_id' => $student_info['username'],
            'class_name' => $grade['class_title'],
            'teacher_name' => $grade['teacher_name'] ?? 'N/A',
            'term_title' => $grade['term_title'] ?? '',
            'quiz_total' => $t['quiz_total'],
            'class_activity' => $t['activity'],
            'presence' => $t['presence'],
            'bonus' => $t['bonus'],
            'sup_score' => $t['supervisor_score'],
            'skip_interview' => !empty($t['skip_interview']),
            'final_score' => $t['final_score'],
            'is_submitted' => $is_submitted,
            'progress' => $progress,
        ], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
    ?>
    <tr>
        <?php if ($show_term_col): ?>
            <td><bdi dir="ltr"><?= htmlspecialchars($grade['term_title'], ENT_QUOTES, 'UTF-8') ?></bdi></td>
        <?php endif; ?>
        <td><bdi><?= htmlspecialchars($grade['class_title'], ENT_QUOTES, 'UTF-8') ?></bdi></td>
        <?php if ($has_quiz_scores): ?>
            <?php foreach ($quizzes as $quiz): ?>
                <td><?= quizzes_filled($quiz) ? number_format($quiz, 0) : '-' ?></td>
            <?php endforeach; ?>
            <td><?= number_format($t['class_total'], 0) ?></td>
            <td>
                <?php if (!empty($t['skip_interview'])): ?>
                    <span class="badge bg-secondary">بدون مصاحبه</span>
                <?php else: ?>
                    <?= $t['supervisor_score'] !== null ? number_format($t['supervisor_score'], 0) : '-' ?>
                <?php endif; ?>
            </td>
            <td>
                <?php if ($is_submitted): ?>
                    <span class="badge bg-success">تأیید شده</span>
                <?php else: ?>
                    <span class="badge bg-warning">در انتظار تأیید</span>
                <?php endif; ?>
            </td>
            <td>
                <?php if ($is_submitted): ?>
                    <button type="button" class="btn btn-sm btn-primary rc-st-gen-btn" onclick="openReportModal(<?= $gen_data ?>)">
                        مشاهده و دانلود کارنامه
                    </button>
                <?php else: ?>
                    <button type="button" class="btn btn-sm btn-secondary rc-st-locked-btn" disabled title="پس از تأیید سوپروایزر فعال می‌شود">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect x="3" y="11" width="18" height="11" rx="2"></rect>
                            <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                        </svg>
                        <span>در انتظار تأیید</span>
                    </button>
                <?php endif; ?>
            </td>
        <?php else: ?>
            <td colspan="<?= quizzes_count() + 4 ?>" class="text-center text-muted">نمراتی ثبت نشده است</td>
        <?php endif; ?>
    </tr>
    <?php
    endforeach;
}

function student_rc_render_mobile_cards(array $rows, array $student_info, array $my_history, $show_term = false) {
    $q_cfg = quizzes_config();
    foreach ($rows as $grade):
        $t = quizzes_grade_totals($grade);
        $quizzes = $t['quizzes'];
        $has_quiz_scores = $t['has_quiz_scores'];
        $is_submitted = $t['is_submitted'];
        $progress = report_card_build_progress_series(
            $my_history,
            (int)$grade['class_id'],
            (string)$grade['class_title'],
            (int)$t['final_score']
        );
        $gen_data = htmlspecialchars(json_encode([
            'student_name' => $student_info['full_name'],
            'student_id' => $student_info['username'],
            'class_name' => $grade['class_title'],
            'teacher_name' => $grade['teacher_name'] ?? 'N/A',
            'term_title' => $grade['term_title'] ?? '',
            'quiz_total' => $t['quiz_total'],
            'class_activity' => $t['activity'],
            'presence' => $t['presence'],
            'bonus' => $t['bonus'],
            'sup_score' => $t['supervisor_score'],
            'skip_interview' => !empty($t['skip_interview']),
            'final_score' => $t['final_score'],
            'is_submitted' => $is_submitted,
            'progress' => $progress,
        ], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
    ?>
    <article class="rc-mcard">
        <div class="rc-mcard-head">
            <div class="rc-mcard-ident">
                <h3 class="rc-mcard-class"><bdi dir="ltr"><?= htmlspecialchars($grade['class_title'], ENT_QUOTES, 'UTF-8') ?></bdi></h3>
                <?php if ($show_term && !empty($grade['term_title'])): ?>
                    <span class="rc-mcard-term"><bdi dir="ltr"><?= htmlspecialchars($grade['term_title'], ENT_QUOTES, 'UTF-8') ?></bdi></span>
                <?php endif; ?>
            </div>
            <?php if ($has_quiz_scores): ?>
                <?php if ($is_submitted): ?>
                    <span class="badge bg-success">تأیید شده</span>
                <?php else: ?>
                    <span class="badge bg-warning">در انتظار تأیید</span>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <?php if ($has_quiz_scores): ?>
            <div class="rc-mcard-kpis">
                <div class="rc-mkpi">
                    <span class="rc-mkpi-label">جمع نمرات کلاس</span>
                    <strong class="rc-mkpi-val"><bdi dir="ltr"><?= number_format($t['class_total'], 0) ?> / 100</bdi></strong>
                </div>
                <div class="rc-mkpi">
                    <span class="rc-mkpi-label">نمره سوپروایزر</span>
                    <?php if (!empty($t['skip_interview'])): ?>
                        <span class="badge bg-secondary mt-1">بدون مصاحبه</span>
                    <?php else: ?>
                        <strong class="rc-mkpi-val"><bdi dir="ltr"><?= $t['supervisor_score'] !== null ? number_format($t['supervisor_score'], 0) : '—' ?></bdi></strong>
                    <?php endif; ?>
                </div>
            </div>

            <details class="rc-mcard-details">
                <summary class="rc-mcard-summary">
                    <span>مشاهده ریزنمرات کوییزها</span>
                    <svg class="rc-mcard-chev" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>
                </summary>
                <div class="rc-mcard-scores">
                    <?php
                    $idx = 0;
                    foreach ($quizzes as $quiz):
                        $cfg = $q_cfg[$idx] ?? ['report' => 'Quiz ' . ($idx + 1), 'max' => 10];
                        $idx++;
                    ?>
                        <div class="rc-mscore-item">
                            <span class="rc-mscore-name"><?= htmlspecialchars($cfg['report'], ENT_QUOTES, 'UTF-8') ?></span>
                            <span class="rc-mscore-val">
                                <bdi dir="ltr"><?= quizzes_filled($quiz) ? number_format($quiz, 0) : '—' ?> / <?= (int)$cfg['max'] ?></bdi>
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </details>

            <div class="rc-mcard-actions">
                <?php if ($is_submitted): ?>
                    <button type="button" class="btn btn-primary rc-st-gen-btn w-100" onclick="openReportModal(<?= $gen_data ?>)">
                        مشاهده و دانلود کارنامه
                    </button>
                <?php else: ?>
                    <button type="button" class="btn btn-secondary rc-st-locked-btn w-100 justify-content-center" disabled>
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect x="3" y="11" width="18" height="11" rx="2"></rect>
                            <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                        </svg>
                        <span>در انتظار تأیید سوپروایزر</span>
                    </button>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <p class="rc-mcard-empty mb-0">هنوز نمره‌ای برای این کلاس ثبت نشده است.</p>
        <?php endif; ?>
    </article>
    <?php
    endforeach;
}
?>

<link href="../../assets/css/student/student-report-card.css?v=<?= @filemtime(__DIR__ . '/../../assets/css/student/student-report-card.css') ?: 3 ?>" rel="stylesheet">
<style>
    .table { font-variant-numeric: tabular-nums; }
    .rc-st-gen-btn {
        min-height: 40px;
        padding: 6px 14px;
        font-weight: 700;
        border-radius: 10px;
        background: #e11d48;
        border-color: rgba(251, 113, 133, 0.4);
        transition: transform 140ms cubic-bezier(0.23, 1, 0.32, 1), background-color 150ms cubic-bezier(0.23, 1, 0.32, 1);
    }
    .rc-st-gen-btn:active { transform: scale(0.97); }
    .rc-st-locked-btn {
        min-height: 40px;
        padding: 6px 12px;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        opacity: 0.78;
        cursor: not-allowed;
        border-radius: 10px;
        font-size: 0.8rem;
    }
    .rc-toast {
        position: fixed; left: 50%; bottom: calc(20px + env(safe-area-inset-bottom, 0px)); z-index: 10060;
        max-width: min(92vw, 420px); padding: 10px 16px; border-radius: 12px;
        border: 1px solid rgba(255,255,255,0.15); background: rgba(15,23,42,0.96);
        color: #f8fafc; font-size: 0.86rem; font-weight: 700;
        transform: translate(-50%, 16px) scale(0.96); opacity: 0; pointer-events: none;
        transition: transform 200ms cubic-bezier(0.23, 1, 0.32, 1), opacity 200ms cubic-bezier(0.23, 1, 0.32, 1);
    }
    .rc-toast.is-open { transform: translate(-50%, 0) scale(1); opacity: 1; }
    .rc-toast.is-err { border-color: rgba(248,113,113,0.6); color: #fee2e2; }
</style>

<div class="card">
  <div class="card-header">
    <h1 class="mb-0">کارنامه من</h1>
  </div>
  <div class="card-body">
    <ul class="nav nav-tabs mb-4">
        <li class="nav-item">
            <a class="nav-link active" href="#active-terms" data-bs-toggle="tab">ترم جاری</a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="#archived-terms" data-bs-toggle="tab">ترم‌های قبلی</a>
        </li>
    </ul>

    <div class="tab-content">
        <div class="tab-pane fade show active" id="active-terms">
            <?php
            $active_grades = array_filter($grades, function ($grade) {
                if (!empty($grade['is_archived'])) {
                    return false;
                }
                $start = $grade['starts_on'] ?? null;
                if ($start && $start !== '0000-00-00' && $start > date('Y-m-d')) {
                    return false;
                }
                return true;
            });
            ?>

            <?php if (empty($active_grades)): ?>
                <div class="card">
                    <div class="card-body text-center py-5">
                        <h4>نمره‌ای برای نمایش وجود ندارد</h4>
                        <p class="text-muted">نمرات شما پس از ثبت توسط معلم نمایش داده می‌شود.</p>
                    </div>
                </div>
            <?php else: ?>
                <div class="rc-mobile-list d-lg-none">
                    <?php student_rc_render_mobile_cards($active_grades, $student_info, $my_history, false); ?>
                </div>
                <div class="card d-none d-lg-block">
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-bordered">
                                <thead class="table-light">
                                    <tr>
                                        <th>کلاس</th>
                                        <?php foreach (quizzes_config() as $q): ?>
                                            <th><?= htmlspecialchars($q['report'], ENT_QUOTES, 'UTF-8') ?><br>(<?= (int)$q['max'] ?>)</th>
                                        <?php endforeach; ?>
                                        <th>جمع<br>(100)</th>
                                        <th>نمره سوپروایزر</th>
                                        <th>وضعیت</th>
                                        <th>عملیات</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php student_rc_render_rows($active_grades, $student_info, $my_history, false); ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <div class="tab-pane fade" id="archived-terms">
            <?php
            $archived_grades = array_filter($grades, function ($grade) {
                return !empty($grade['is_archived']);
            });
            ?>

            <?php if (empty($archived_grades)): ?>
                <div class="card">
                    <div class="card-body text-center py-5">
                        <h4>ترم قبلی‌ای وجود ندارد</h4>
                    </div>
                </div>
            <?php else: ?>
                <div class="rc-mobile-list d-lg-none">
                    <?php student_rc_render_mobile_cards($archived_grades, $student_info, $my_history, true); ?>
                </div>
                <div class="card d-none d-lg-block">
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-bordered">
                                <thead class="table-light">
                                    <tr>
                                        <th>ترم</th>
                                        <th>کلاس</th>
                                        <?php foreach (quizzes_config() as $q): ?>
                                            <th><?= htmlspecialchars($q['report'], ENT_QUOTES, 'UTF-8') ?><br>(<?= (int)$q['max'] ?>)</th>
                                        <?php endforeach; ?>
                                        <th>جمع<br>(100)</th>
                                        <th>نمره سوپروایزر</th>
                                        <th>وضعیت</th>
                                        <th>عملیات</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php student_rc_render_rows($archived_grades, $student_info, $my_history, true); ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
  </div>
</div>

<div class="rc-toast" id="rcToast" role="status" aria-live="polite"></div>
<script>
window.rcToast = function (msg, isError) {
    const el = document.getElementById('rcToast');
    if (!el) return;
    el.textContent = msg;
    el.className = 'rc-toast is-open ' + (isError ? 'is-err' : '');
    clearTimeout(el._t);
    el._t = setTimeout(function () { el.classList.remove('is-open'); }, 2600);
};
</script>

<?php report_card_render_modal(); ?>
<?php require_once 'layout-end.php'; ?>
