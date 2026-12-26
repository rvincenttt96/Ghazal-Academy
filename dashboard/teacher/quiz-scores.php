<?php
require_once '../../includes/auth.php';
require_once '../../includes/db.php';
require_once '../../includes/terms.php';
require_once '../../includes/quizzes.php';
require_role('teacher');

$teacher_id = (int)($_SESSION['user_id'] ?? 0);
quizzes_ensure_schema($pdo);
$quiz_config = quizzes_config();

$stmt = $pdo->prepare("
    SELECT
        c.id,
        c.title,
        c.schedule,
        c.schedule_type,
        c.class_type,
        COUNT(cs.user_id) as student_count
    FROM classes c
    LEFT JOIN class_students cs ON c.id = cs.class_id
    LEFT JOIN terms t ON c.term_id = t.id
    WHERE c.teacher_id = ?
      AND c.is_deleted = 0
      AND (" . term_sql_teaching('t') . " OR c.term_id IS NULL)
      AND IFNULL(c.is_archived, 0) = 0
    GROUP BY c.id, c.title, c.schedule, c.schedule_type, c.class_type
    ORDER BY c.title ASC
");
$stmt->execute([$teacher_id]);
$classes = $stmt->fetchAll(PDO::FETCH_ASSOC);

$students = [];
$quiz_data = [];
$selected_class_id = null;
$class_title = '';

if (!empty($_GET['class_id'])) {
    $selected_class_id = (int)$_GET['class_id'];
    $stmt = $pdo->prepare("SELECT title FROM classes WHERE id = ? AND teacher_id = ? AND is_deleted = 0");
    $stmt->execute([$selected_class_id, $teacher_id]);
    $class_title = $stmt->fetchColumn();

    if (!$class_title) {
        $_SESSION['error_message'] = 'کلاس یافت نشد یا دسترسی مجاز نیست.';
        header('Location: quiz-scores.php');
        exit;
    }

    quizzes_sync_builder_scores_for_class($pdo, $selected_class_id);

    $stmt = $pdo->prepare("
        SELECT u.id, u.full_name, u.username AS student_code
        FROM users u
        JOIN class_students cs ON u.id = cs.user_id
        WHERE cs.class_id = ? AND u.role = 'student' AND u.is_deleted = 0
        ORDER BY u.full_name
    ");
    $stmt->execute([$selected_class_id]);
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->prepare("
        SELECT user_id, " . quizzes_sql_columns('') . "
        FROM student_quizzes
        WHERE class_id = ?
    ");
    $stmt->execute([$selected_class_id]);
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $vals = [];
        foreach ($quiz_config as $num => $q) {
            $vals[$num] = $row['quiz_' . $num] ?? null;
        }
        $quiz_data[$row['user_id']] = $vals;
    }
}

$title = 'نمرات و کارنامه';
$current_page = 'quiz-scores.php';
require_once 'layout.php';
?>

<style>
.qs-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
    gap: 12px;
}
.qs-class-card {
    display: flex;
    flex-direction: column;
    gap: 10px;
    padding: 16px;
    border-radius: 18px;
    background: #0f172a;
    border: 1px solid rgba(255,255,255,0.08);
    box-shadow: inset 0 1px 0 rgba(255,255,255,0.06);
    text-decoration: none !important;
    color: #f8fafc !important;
    transition: transform 130ms cubic-bezier(0.23,1,0.32,1), border-color 150ms cubic-bezier(0.23,1,0.32,1);
}
.qs-class-card:active { transform: scale(0.97); }
@media (hover: hover) and (pointer: fine) {
    .qs-class-card:hover { border-color: rgba(251,113,133,0.45); background: #162033; }
}
.qs-stu-list {
    display: flex;
    flex-direction: column;
    gap: 14px;
}
.qs-stu-card {
    background: #0f172a;
    border: 1px solid rgba(255,255,255,0.09);
    border-radius: 18px;
    padding: 15px 16px;
    box-shadow: inset 0 1px 0 rgba(255,255,255,0.06);
    font-variant-numeric: tabular-nums;
}
.qs-stu-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    flex-wrap: wrap;
    padding-bottom: 12px;
    margin-bottom: 12px;
    border-bottom: 1px solid rgba(255,255,255,0.08);
}
.qs-stu-name {
    font-weight: 800;
    font-size: 0.98rem;
    color: #f8fafc;
}
.qs-stu-code {
    font-size: 0.78rem;
    color: #94a3b8;
    margin-top: 2px;
}
.qs-total-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: rgba(16,185,129,0.14);
    border: 1px solid rgba(52,211,153,0.36);
    color: #6ee7b7;
    border-radius: 999px;
    padding: 6px 12px;
    font-size: 0.84rem;
    font-weight: 800;
}
.qs-inputs-grid {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 10px;
}
@media (max-width: 991.98px) {
    .qs-inputs-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 9px;
    }
}
.qs-field {
    background: #0b0f19;
    border: 1px solid rgba(255,255,255,0.08);
    border-radius: 12px;
    padding: 9px 10px;
    display: flex;
    flex-direction: column;
    gap: 5px;
}
.qs-field.is-bonus {
    border-color: rgba(251,191,36,0.34);
    background: rgba(245,158,11,0.08);
}
.qs-field label {
    font-size: 0.76rem;
    font-weight: 700;
    color: #cbd5e1;
    display: flex;
    justify-content: space-between;
    gap: 6px;
    margin: 0;
}
.qs-field label span.qs-max {
    color: #94a3b8;
    font-weight: 600;
}
.qs-field input {
    min-height: 44px;
    background: #162033 !important;
    border: 1px solid rgba(255,255,255,0.14) !important;
    color: #f8fafc !important;
    border-radius: 10px !important;
    text-align: center;
    font-weight: 800;
    font-variant-numeric: tabular-nums;
    appearance: textfield;
    -moz-appearance: textfield;
}
.qs-field input:focus {
    border-color: rgba(251,113,133,0.6) !important;
    box-shadow: 0 0 0 3px rgba(225,29,72,0.2) !important;
}
.qs-sticky-save {
    position: sticky;
    bottom: calc(12px + env(safe-area-inset-bottom, 0px));
    z-index: 20;
    margin-top: 18px;
    padding: 12px;
    border-radius: 16px;
    background: rgba(15,23,42,0.95);
    border: 1px solid rgba(255,255,255,0.12);
    backdrop-filter: blur(10px);
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}
</style>

<?php if (!empty($_SESSION['success_message'])): ?>
    <div class="alert alert-success" style="border-radius:14px;"><?= htmlspecialchars((string)$_SESSION['success_message'], ENT_QUOTES, 'UTF-8'); unset($_SESSION['success_message']); ?></div>
<?php endif; ?>

<?php if (!empty($_SESSION['error_message'])): ?>
    <div class="alert alert-danger" style="border-radius:14px;"><?= htmlspecialchars((string)$_SESSION['error_message'], ENT_QUOTES, 'UTF-8'); unset($_SESSION['error_message']); ?></div>
<?php endif; ?>

<?php if (empty($selected_class_id)): ?>
    <div class="tc-page-head">
        <div>
            <h1>ثبت نمرات و کارنامه</h1>
            <p>کلاس مورد نظر را انتخاب کنید تا نمرات کوییزها، حضور، فعالیت کلاسی و Bonus را ثبت یا ویرایش کنید.</p>
        </div>
    </div>

    <?php if (empty($classes)): ?>
        <div class="qb-empty">
            <h5>کلاس فعالی برای شما ثبت نشده است</h5>
        </div>
    <?php else: ?>
        <div class="qs-grid">
            <?php foreach ($classes as $class): ?>
                <a href="?class_id=<?= (int)$class['id'] ?>" class="qs-class-card">
                    <div class="d-flex justify-content-between align-items-start gap-2">
                        <strong style="font-size:1.02rem;"><bdi dir="ltr"><?= htmlspecialchars($class['title'], ENT_QUOTES, 'UTF-8') ?></bdi><?= class_live_dot($class) ?></strong>
                        <span class="badge bg-secondary" style="font-variant-numeric:tabular-nums;"><?= (int)$class['student_count'] ?> نفر</span>
                    </div>
                    <div class="d-flex flex-wrap gap-2 align-items-center" style="font-size:0.8rem;color:#94a3b8;">
                        <span><bdi dir="ltr"><?= htmlspecialchars($class['schedule'] ?? '—', ENT_QUOTES, 'UTF-8') ?></bdi></span>
                        <span>·</span>
                        <?php if ($class['class_type'] == 'online'): ?>
                            <span class="badge bg-success">آنلاین</span>
                        <?php elseif ($class['class_type'] == 'private'): ?>
                            <span class="badge" style="background:#7c3aed;color:#fff;">خصوصی</span>
                        <?php else: ?>
                            <span class="badge bg-secondary">حضوری</span>
                        <?php endif; ?>
                        <?php if ($class['schedule_type'] == 'odd'): ?>
                            <span class="badge" style="background:rgba(245,158,11,0.18);color:#fcd34d;">روز فرد</span>
                        <?php else: ?>
                            <span class="badge" style="background:rgba(56,189,248,0.18);color:#7dd3fc;">روز زوج</span>
                        <?php endif; ?>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
<?php else: ?>
    <div class="tc-page-head">
        <div>
            <h1>نمرات کلاس <bdi dir="ltr"><?= htmlspecialchars($class_title, ENT_QUOTES, 'UTF-8') ?></bdi></h1>
            <p>نمرات آزمون‌ساز برای کوییز ۱ تا ۷ و دو R/W خودکار می‌آید؛ حضور، فعالیت کلاسی و Bonus را دستی ثبت کنید.</p>
        </div>
        <a href="quiz-scores.php" class="btn btn-outline-light tc-btn">بازگشت به لیست کلاس‌ها</a>
    </div>

    <?php if (empty($students)): ?>
        <div class="qb-empty">
            <h5>دانش‌آموزی در این کلاس ثبت نشده است</h5>
        </div>
    <?php else: ?>
        <form method="POST" action="save-quizzes.php" id="qsForm">
            <input type="hidden" name="class_id" value="<?= (int)$selected_class_id ?>">
            <div class="qs-stu-list">
                <?php foreach ($students as $student):
                    $sid = (int)$student['id'];
                    $row_vals = $quiz_data[$sid] ?? [];
                    $row_total = quizzes_grade_totals([
                        'quiz_1' => $row_vals[1] ?? null,
                        'quiz_2' => $row_vals[2] ?? null,
                        'quiz_3' => $row_vals[3] ?? null,
                        'quiz_4' => $row_vals[4] ?? null,
                        'quiz_5' => $row_vals[5] ?? null,
                        'quiz_6' => $row_vals[6] ?? null,
                        'quiz_7' => $row_vals[7] ?? null,
                        'quiz_8' => $row_vals[8] ?? null,
                        'quiz_9' => $row_vals[9] ?? null,
                        'quiz_10' => $row_vals[10] ?? null,
                    ]);
                    $shown_total = $row_total['has_quiz_scores'] ? (int)$row_total['class_total'] : '';
                ?>
                <article class="qs-stu-card">
                    <div class="qs-stu-head">
                        <div>
                            <div class="qs-stu-name"><bdi><?= htmlspecialchars($student['full_name'], ENT_QUOTES, 'UTF-8') ?></bdi></div>
                            <div class="qs-stu-code">کد: <bdi dir="ltr"><?= htmlspecialchars($student['student_code'], ENT_QUOTES, 'UTF-8') ?></bdi></div>
                        </div>
                        <div class="qs-total-pill">
                            <span>جمع:</span>
                            <span class="quiz-total-cell" data-student="<?= $sid ?>"><bdi dir="ltr"><?= $shown_total === '' ? '—' : $shown_total ?> / 100</bdi></span>
                        </div>
                    </div>

                    <div class="qs-inputs-grid">
                        <?php foreach ($quiz_config as $num => $q):
                            $val = $row_vals[$num] ?? '';
                            $val = ($val !== null && $val !== '') ? number_format($val, 0) : '';
                            $fid = 'q_' . $sid . '_' . $num;
                        ?>
                            <div class="qs-field<?= $num === 10 ? ' is-bonus' : '' ?>">
                                <label for="<?= $fid ?>">
                                    <span><?= htmlspecialchars($q['title'], ENT_QUOTES, 'UTF-8') ?></span>
                                    <span class="qs-max"><bdi dir="ltr">/<?= (int)$q['max'] ?></bdi></span>
                                </label>
                                <input type="number"
                                       id="<?= $fid ?>"
                                       name="quizzes[<?= $sid ?>][<?= (int)$num ?>]"
                                       value="<?= htmlspecialchars($val, ENT_QUOTES, 'UTF-8') ?>"
                                       min="0"
                                       max="<?= (int)$q['max'] ?>"
                                       step="1"
                                       dir="ltr"
                                       inputmode="numeric"
                                       class="form-control quiz-input"
                                       data-student="<?= $sid ?>"
                                       placeholder="0-<?= (int)$q['max'] ?>">
                            </div>
                        <?php endforeach; ?>
                    </div>
                </article>
                <?php endforeach; ?>
            </div>

            <div class="qs-sticky-save">
                <button type="submit" class="btn btn-primary tc-btn flex-fill" style="background:#e11d48;border-color:rgba(251,113,133,0.4);">ذخیره نمرات کلاس</button>
                <a href="quiz-scores.php" class="btn btn-outline-light tc-btn">بازگشت</a>
            </div>
        </form>
        <script>
        (function () {
            function recap(studentId) {
                var sum = 0;
                var any = false;
                document.querySelectorAll('.quiz-input[data-student="' + studentId + '"]').forEach(function (inp) {
                    var raw = (inp.value || '').trim();
                    if (raw === '') return;
                    any = true;
                    var n = parseInt(raw, 10);
                    if (isNaN(n)) n = 0;
                    var max = parseInt(inp.getAttribute('max') || '0', 10);
                    if (n < 0) n = 0;
                    if (max && n > max) n = max;
                    sum += n;
                });
                var cell = document.querySelector('.quiz-total-cell[data-student="' + studentId + '"]');
                if (cell) cell.innerHTML = '<bdi dir="ltr">' + (any ? (Math.min(100, sum) + ' / 100') : '— / 100') + '</bdi>';
            }
            document.querySelectorAll('.quiz-input').forEach(function (inp) {
                inp.addEventListener('input', function () {
                    recap(inp.getAttribute('data-student'));
                });
            });
        })();
        </script>
    <?php endif; ?>
<?php endif; ?>

<?php require_once 'layout-end.php'; ?>
