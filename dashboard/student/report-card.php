<?php
require_once '../../includes/auth.php';
require_role('student'); 

require_once '../../includes/db.php';
require_once '../../includes/terms.php';
require_once '../../includes/quizzes.php';
term_ensure_schema($pdo);
quizzes_ensure_schema($pdo);

$user_id = $_SESSION['user_id'];
$current_page = 'report-card.php';
$title = 'Report Card';

// دریافت اطلاعات پایه زبان‌آموز (نام و نام کاربری/کد زبان‌آموزی)
$stmt_user = $pdo->prepare("SELECT full_name, username FROM users WHERE id = ?");
$stmt_user->execute([$user_id]);
$student_info = $stmt_user->fetch(PDO::FETCH_ASSOC);

$logo_path = __DIR__ . '/../../assets/images/2000-2000.jpg';
$logo_base64 = file_exists($logo_path) 
    ? 'data:image/jpeg;base64,' . base64_encode(file_get_contents($logo_path)) 
    : '../../assets/images/2000-2000.jpg';

require_once 'layout.php';

// کوئری جامع دریافت نمرات، اطلاعات کلاس، ترم و مدرس (هم ترم جاری و هم ترم‌های قبل)
$stmt = $pdo->prepare("
    SELECT 
        c.id as class_id,
        c.title as class_title,
        c.teacher_id,
        u_teacher.full_name as teacher_name,
        t.title as term_title,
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
$grades = $stmt->fetchAll();
?>

<script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>

<link href="../../assets/css/student/student-report-card.css?v=<?= time() ?>" rel="stylesheet">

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
            $active_grades = array_filter($grades, function($grade) {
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
                        <div style="font-size: 3rem; margin-bottom: 20px;">📊</div>
                        <h4>نمره‌ای برای نمایش وجود ندارد</h4>
                        <p class="text-muted">نمرات شما پس از ثبت توسط معلم نمایش داده می‌شود.</p>
                    </div>
                </div>
            <?php else: ?>
                <div class="card">
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-bordered">
                                <thead class="table-light">
                                    <tr>
                                        <th>کلاس</th>
                                        <?php foreach (quizzes_config() as $q): ?>
                                            <th><?= htmlspecialchars($q['report']) ?><br>(<?= (int)$q['max'] ?>)</th>
                                        <?php endforeach; ?>
                                        <th>جمع<br>(100)</th>
                                        <th>نمره سوپروایزر</th>
                                        <th>وضعیت</th>
                                        <th>عملیات</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($active_grades as $grade):
                                        $t = quizzes_grade_totals($grade);
                                        $quizzes = $t['quizzes'];
                                        $has_quiz_scores = $t['has_quiz_scores'];
                                        $is_submitted = $t['is_submitted'];
                                        $gen_data = htmlspecialchars(json_encode([
                                            'student_name' => $student_info['full_name'],
                                            'student_id' => $student_info['username'],
                                            'class_name' => $grade['class_title'],
                                            'teacher_name' => $grade['teacher_name'] ?? 'N/A',
                                            'quiz_total' => $t['quiz_total'],
                                            'class_activity' => $t['activity'],
                                            'presence' => $t['presence'],
                                            'sup_score' => (int)$t['supervisor_score'],
                                            'final_score' => $t['final_score'],
                                            'ml_score' => $t['ml_score']
                                        ], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                                    ?>
                                    <tr>
                                        <td><?= htmlspecialchars($grade['class_title']) ?></td>
                                        <?php if ($has_quiz_scores): ?>
                                            <?php foreach ($quizzes as $quiz): ?>
                                                <td><?= quizzes_filled($quiz) ? number_format($quiz, 0) : '-' ?></td>
                                            <?php endforeach; ?>
                                            <td><?= number_format($t['class_total'], 0) ?></td>
                                            <td><?= $t['supervisor_score'] !== null ? number_format($t['supervisor_score'], 0) : '-' ?></td>
                                            <td>
                                                <?php if ($is_submitted): ?>
                                                    <span class="badge bg-success">تأیید شده</span>
                                                <?php else: ?>
                                                    <span class="badge bg-warning">در انتظار تأیید</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <button class="btn btn-sm btn-primary" onclick="openReportModal(<?= $gen_data ?>)">
                                                    Generate ReportCard
                                                </button>
                                            </td>
                                        <?php else: ?>
                                            <td colspan="<?= quizzes_count() + 4 ?>" class="text-center text-muted">نمراتی ثبت نشده است</td>
                                        <?php endif; ?>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <div class="tab-pane fade" id="archived-terms">
            <?php
            $archived_grades = array_filter($grades, function($grade) {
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
                <div class="card">
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-bordered">
                                <thead class="table-light">
                                    <tr>
                                        <th>ترم</th>
                                        <th>کلاس</th>
                                        <?php foreach (quizzes_config() as $q): ?>
                                            <th><?= htmlspecialchars($q['report']) ?><br>(<?= (int)$q['max'] ?>)</th>
                                        <?php endforeach; ?>
                                        <th>جمع<br>(100)</th>
                                        <th>نمره سوپروایزر</th>
                                        <th>وضعیت</th>
                                        <th>عملیات</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($archived_grades as $grade):
                                        $t = quizzes_grade_totals($grade);
                                        $quizzes = $t['quizzes'];
                                        $has_quiz_scores = $t['has_quiz_scores'];
                                        $is_submitted = $t['is_submitted'];
                                        $gen_data = htmlspecialchars(json_encode([
                                            'student_name' => $student_info['full_name'],
                                            'student_id' => $student_info['username'],
                                            'class_name' => $grade['class_title'],
                                            'teacher_name' => $grade['teacher_name'] ?? 'N/A',
                                            'quiz_total' => $t['quiz_total'],
                                            'class_activity' => $t['activity'],
                                            'presence' => $t['presence'],
                                            'sup_score' => (int)$t['supervisor_score'],
                                            'final_score' => $t['final_score'],
                                            'ml_score' => $t['ml_score']
                                        ], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                                    ?>
                                    <tr>
                                        <td><?= htmlspecialchars($grade['term_title']) ?></td>
                                        <td><?= htmlspecialchars($grade['class_title']) ?></td>
                                        <?php if ($has_quiz_scores): ?>
                                            <?php foreach ($quizzes as $quiz): ?>
                                                <td><?= quizzes_filled($quiz) ? number_format($quiz, 0) : '-' ?></td>
                                            <?php endforeach; ?>
                                            <td><?= number_format($t['class_total'], 0) ?></td>
                                            <td><?= $t['supervisor_score'] !== null ? number_format($t['supervisor_score'], 0) : '-' ?></td>
                                            <td>
                                                <?php if ($is_submitted): ?>
                                                    <span class="badge bg-success">تأیید شده</span>
                                                <?php else: ?>
                                                    <span class="badge bg-warning">در انتظار تأیید</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <button class="btn btn-sm btn-primary" onclick="openReportModal(<?= $gen_data ?>)">
                                                    Generate ReportCard
                                                </button>
                                            </td>
                                        <?php else: ?>
                                            <td colspan="<?= quizzes_count() + 4 ?>" class="text-center text-muted">نمراتی ثبت نشده است</td>
                                        <?php endif; ?>
                                    </tr>
                                    <?php endforeach; ?>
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

<style>
    #reportCardModal .modal-content {
        background: transparent;
        border: none;
    }
    #reportCardModal .modal-body {
        display: flex;
        flex-direction: column;
        align-items: center;
        padding: 15px;
    }
    
    .download-btn {
        background: linear-gradient(45deg, #e94560, #ff2e63);
        color: white; border: none; padding: 12px 25px; border-radius: 12px;
        font-size: 1rem; font-weight: 700; cursor: pointer; margin-bottom: 20px;
        box-shadow: 0 5px 15px rgba(233, 69, 96, 0.4); transition: transform 0.2s;
        display: flex; align-items: center; gap: 8px; z-index: 10;
    }

    .report-canvas {
        direction: ltr !important;
        text-align: left !important;
        unicode-bidi: isolate;
        width: 100%; max-width: 580px;
        font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif !important;
        background: linear-gradient(145deg, #0c0a12 0%, #161022 100%);
        border-radius: 24px; padding: 30px; color: #fff;
        box-shadow: 0 20px 50px rgba(0,0,0,0.5);
        border: 1px solid rgba(255, 255, 255, 0.05);
        position: relative; overflow: hidden;
        box-sizing: border-box;
    }

    .report-canvas * {
        box-sizing: border-box;
    }

    .rc-glow {
        position: absolute; width: 220px; height: 220px;
        background: #e94560; filter: blur(100px); opacity: 0.35;
        top: -60px; left: -60px; border-radius: 50%; z-index: 0; pointer-events: none;
    }
    .rc-glow.right { background: #0f3460; top: auto; bottom: -60px; right: -60px; left: auto; }
    .rc-content { position: relative; z-index: 1; }

    .rc-header { text-align: center; margin-bottom: 25px; }
    .rc-logo-box {
        display: inline-flex; align-items: center; justify-content: center;
        background: #140d21; width: 90px; height: 90px; border-radius: 50%;
        margin-bottom: 12px; box-shadow: 0 10px 25px rgba(233, 69, 96, 0.4);
        border: 3px solid #e94560; padding: 4px; overflow: hidden;
    }
    .rc-logo-box img { width: 100%; height: 100%; object-fit: cover; border-radius: 50%; display: block; }
    .rc-header h1 { font-size: 1.6rem; font-weight: 900; letter-spacing: 1.5px; margin-bottom: 4px; color: #fff; }
    .rc-header p { color: #8e8e93; font-size: 0.85rem; text-transform: uppercase; letter-spacing: 2px; margin: 0; }

    .rc-student-info {
        display: grid; grid-template-columns: 1fr 1fr; gap: 12px;
        background: rgba(255, 255, 255, 0.03); border-radius: 16px; padding: 18px;
        margin-bottom: 20px; border: 1px solid rgba(255, 255, 255, 0.05);
    }
    .rc-info-item p { color: #8e8e93; font-size: 0.75rem; margin-bottom: 3px; text-transform: uppercase; letter-spacing: 0.5px; }
    .rc-info-item h4 { font-size: 1.05rem; font-weight: 700; color: #fff; margin:0; }

    .rc-grades-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; margin-bottom: 20px; }
    .rc-grade-card {
        background: rgba(255, 255, 255, 0.03); border-radius: 16px; padding: 14px;
        text-align: center; border: 1px solid rgba(255, 255, 255, 0.05);
    }
    .rc-grade-card p { color: #8e8e93; font-size: 0.72rem; font-weight: 600; margin-bottom: 6px; text-transform: uppercase; letter-spacing: 0.5px; }
    .rc-grade-card h2 { font-size: 1.4rem; font-weight: 900; margin:0; color: #fff; }
    .rc-grade-card h2 span { font-size: 0.85rem; color: #8e8e93; font-weight: 500; }

    .rc-highlight-card {
        grid-column: span 3; display: flex; justify-content: space-between; align-items: center;
        background: linear-gradient(135deg, rgba(233, 69, 96, 0.2), rgba(15, 52, 96, 0.2));
        border: 1px solid rgba(233, 69, 96, 0.35); padding: 18px 24px; border-radius: 16px;
    }
    .rc-highlight-card p { color: #e94560; margin-bottom: 4px; font-size: 0.78rem; font-weight: 700; letter-spacing: 0.5px; }
    .rc-final-score { font-size: 2.4rem; font-weight: 900; color: #e94560; line-height: 1; text-shadow: 0 0 20px rgba(233, 69, 96, 0.5); }

    .rc-stats-section { margin-bottom: 25px; }
    .rc-stats-card {
        background: rgba(255, 255, 255, 0.03); border-radius: 16px; padding: 20px 24px;
        border: 1px solid rgba(255, 255, 255, 0.05); display: flex; flex-direction: column;
    }
    .rc-stats-card h3 { font-size: 0.95rem; font-weight: 700; color: #fff; margin-bottom: 18px; text-align: center; }

    /* چارت پیشرفت ترم */
    .rc-chart-area { display: flex; align-items: flex-end; justify-content: space-around; gap: 20px; border-bottom: 1px solid rgba(255,255,255,0.1); padding-bottom: 4px; }
    .rc-chart-col { flex: 1; max-width: 90px; display: flex; flex-direction: column; justify-content: flex-end; align-items: center; }
    .rc-chart-val { font-size: 0.85rem; font-weight: 800; margin-bottom: 6px; color: #fff; }
    .rc-chart-track { width: 100%; height: 95px; display: flex; align-items: flex-end; justify-content: center; background: rgba(255,255,255,0.02); border-radius: 6px 6px 0 0; }
    .rc-chart-fill { width: 100%; background: #0f3460; border-radius: 6px 6px 0 0; min-height: 4px; }
    .rc-chart-fill.current { background: linear-gradient(180deg, #e94560 0%, #0f3460 100%); box-shadow: 0 0 15px rgba(233,69,96,0.4); }
    .rc-chart-labels { display: flex; justify-content: space-around; gap: 20px; margin-top: 10px; }
    .rc-chart-label { flex: 1; max-width: 90px; text-align: center; font-size: 0.75rem; color: #8e8e93; font-weight: 600; }

    .rc-footer {
        display: flex; justify-content: space-between; align-items: center;
        border-top: 1px solid rgba(255, 255, 255, 0.05); padding-top: 18px;
    }
    .rc-footer .date p { margin: 0; color: #8e8e93; font-size: 0.75rem; }
    .rc-footer .date h5 { margin: 2px 0 0 0; color: #fff; font-size: 0.95rem; font-weight: 700; }
    .rc-verified {
        background: rgba(46, 204, 113, 0.1); color: #2ecc71; padding: 6px 14px;
        border-radius: 30px; font-size: 0.8rem; font-weight: 700; display: flex; align-items: center; gap: 6px;
        border: 1px solid rgba(46, 204, 113, 0.25);
    }
</style>

<div class="modal fade" id="reportCardModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-body">
                
                <button class="download-btn" onclick="downloadReport()">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                        <path d="M.5 9.9a.5.5 0 0 1 .5.5v2.5a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-2.5a.5.5 0 0 1 1 0v2.5a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2v-2.5a.5.5 0 0 1 .5-.5z"/>
                        <path d="M7.646 11.854a.5.5 0 0 0 .708 0l3-3a.5.5 0 0 0-.708-.708L8.5 10.293V1.5a.5.5 0 0 0-1 0v8.793L5.354 8.146a.5.5 0 1 0-.708.708l3 3z"/>
                    </svg>
                    Save as Image
                </button>

                <div class="report-canvas" id="export-target">
                    <div class="rc-glow"></div>
                    <div class="rc-glow right"></div>

                    <div class="rc-content">
                        
                        <div class="rc-header">
                            <div class="rc-logo-box">
                                <img src="<?= $logo_base64 ?>" alt="Ghazal Academy Logo" id="academy-logo">
                            </div>
                            <h1>GHAZAL ACADEMY</h1>
                            <p>Term Performance Report</p>
                        </div>

                        <div class="rc-student-info">
                            <div class="rc-info-item">
                                <p>Learner</p>
                                <h4 id="rc-student-name"></h4>
                            </div>
                            <div class="rc-info-item">
                                <p>Class / Level</p>
                                <h4 id="rc-class-name"></h4>
                            </div>
                            <div class="rc-info-item">
                                <p>Student ID</p>
                                <h4 id="rc-student-id"></h4>
                            </div>
                            <div class="rc-info-item">
                                <p>Instructor</p>
                                <h4 id="rc-instructor"></h4>
                            </div>
                        </div>

                        <div class="rc-grades-grid">
                            <div class="rc-grade-card">
                                <p>Quiz Total</p>
                                <h2 id="rc-quiz">0 <span>/ 66</span></h2>
                            </div>
                            <div class="rc-grade-card">
                                <p>Class Activity</p>
                                <h2 id="rc-activity">0 <span>/ 30</span></h2>
                            </div>
                            <div class="rc-grade-card">
                                <p>Presence</p>
                                <h2 id="rc-presence">0 <span>/ 4</span></h2>
                            </div>
                            
                            <div class="rc-highlight-card">
                                <div>
                                    <p>FINAL SCORE</p>
                                    <div class="rc-final-score" id="rc-final">0</div>
                                </div>
                                <div style="text-align: right;">
                                    <p>SUPERVISOR MARK</p>
                                    <h2 style="font-size: 1.8rem; margin: 0; font-weight: 800;" id="rc-sup">0 <span style="font-size: 1rem; color: #8e8e93; font-weight: 500;">/ 100</span></h2>
                                </div>
                            </div>
                        </div>

                        <div class="rc-stats-section">
                            <div class="rc-stats-card">
                                <h3>📈 Term Progress</h3>
                                <div class="rc-chart-area">
                                    <div class="rc-chart-col">
                                        <span class="rc-chart-val">82</span>
                                        <div class="rc-chart-track"><div class="rc-chart-fill" style="height: 82%;"></div></div>
                                    </div>
                                    <div class="rc-chart-col">
                                        <span class="rc-chart-val">88</span>
                                        <div class="rc-chart-track"><div class="rc-chart-fill" style="height: 88%;"></div></div>
                                    </div>
                                    <div class="rc-chart-col">
                                        <span class="rc-chart-val" id="rc-chart-current-val">0</span>
                                        <div class="rc-chart-track"><div class="rc-chart-fill current" id="rc-chart-current-fill" style="height: 0%;"></div></div>
                                    </div>
                                </div>
                                <div class="rc-chart-labels">
                                    <span class="rc-chart-label">Term -2</span>
                                    <span class="rc-chart-label">Term -1</span>
                                    <span class="rc-chart-label">Current</span>
                                </div>
                            </div>
                        </div>

                        <div class="rc-footer">
                            <div class="date">
                                <p style="margin:0;">Issued Date</p>
                                <h5 style="margin:0; color:#fff;"><?= date("F j, Y") ?></h5>
                            </div>
                            <div class="rc-verified">
                                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                                    <path d="M10.97 4.97a.75.75 0 0 1 1.07 1.05l-3.99 4.99a.75.75 0 0 1-1.08.02L4.324 8.384a.75.75 0 1 1 1.06-1.06l2.094 2.093 3.473-4.425a.267.267 0 0 1 .02-.022z"/>
                                </svg>
                                Officially Verified
                            </div>
                        </div>

                    </div>
                </div>

            </div>
        </div>
    </div>
</div>

<script>
    function openReportModal(data) {
        document.getElementById('rc-student-name').innerText = data.student_name;
        document.getElementById('rc-student-id').innerText = data.student_id;
        document.getElementById('rc-class-name').innerText = data.class_name;
        document.getElementById('rc-instructor').innerText = data.teacher_name;
        
        document.getElementById('rc-quiz').innerHTML = data.quiz_total + ' <span>/ 66</span>';
        document.getElementById('rc-activity').innerHTML = data.class_activity + ' <span>/ 30</span>';
        document.getElementById('rc-presence').innerHTML = data.presence + ' <span>/ 4</span>';
        
        document.getElementById('rc-sup').innerHTML = data.sup_score + ' <span style="font-size: 1rem; color: #8e8e93;">/ 100</span>';
        document.getElementById('rc-final').innerText = data.final_score;

        document.getElementById('rc-chart-current-val').innerText = data.final_score;
        document.getElementById('rc-chart-current-fill').style.height = Math.min(100, Math.max(0, data.final_score)) + '%';

        new bootstrap.Modal(document.getElementById('reportCardModal')).show();
    }

    function downloadReport() {
        const btn = document.querySelector('.download-btn');
        btn.innerHTML = 'Processing...';
        btn.disabled = true;

        const element = document.getElementById('export-target');

        html2canvas(element, {
            scale: 2, 
            backgroundColor: '#0c0a12',
            useCORS: true,
            allowTaint: false,
            logging: false,
            scrollX: 0,
            scrollY: 0,
            windowWidth: 650
        }).then(canvas => {
            const link = document.createElement('a');
            link.download = 'Ghazal_Academy_Report.jpg';
            link.href = canvas.toDataURL('image/jpeg', 0.95);
            link.click();
            
            btn.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16"><path d="M.5 9.9a.5.5 0 0 1 .5.5v2.5a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-2.5a.5.5 0 0 1 1 0v2.5a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2v-2.5a.5.5 0 0 1 .5-.5z"/><path d="M7.646 11.854a.5.5 0 0 0 .708 0l3-3a.5.5 0 0 0-.708-.708L8.5 10.293V1.5a.5.5 0 0 0-1 0v8.793L5.354 8.146a.5.5 0 1 0-.708.708l3 3z"/></svg> Save as Image';
            btn.disabled = false;
        }).catch(err => {
            console.error("Error generating image:", err);
            alert("خطا در ایجاد تصویر. لطفاً مجددا تلاش کنید.");
            btn.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16"><path d="M.5 9.9a.5.5 0 0 1 .5.5v2.5a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-2.5a.5.5 0 0 1 1 0v2.5a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2v-2.5a.5.5 0 0 1 .5-.5z"/><path d="M7.646 11.854a.5.5 0 0 0 .708 0l3-3a.5.5 0 0 0-.708-.708L8.5 10.293V1.5a.5.5 0 0 0-1 0v8.793L5.354 8.146a.5.5 0 1 0-.708.708l3 3z"/></svg> Save as Image';
            btn.disabled = false;
        });
    }
</script>

<?php require_once 'layout-end.php'; ?>