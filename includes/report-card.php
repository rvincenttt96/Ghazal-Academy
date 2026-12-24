<?php
/**
 * Shared Report Card helpers:
 * - Real per-student historical Term Progress (never hardcoded)
 * - Unified downloadable Report Card modal (used by both Student & Supervisor)
 */

if (!function_exists('quizzes_ensure_schema')) {
    require_once __DIR__ . '/quizzes.php';
}

/**
 * Fetch real historical final scores for a list of student IDs across all non-deleted classes/terms.
 * Returns [student_id => [ ['class_id' => int, 'term_id' => int, 'label' => string, 'score' => int, 'submitted' => bool, 'sort' => string], ... ]]
 * ordered oldest -> newest.
 */
function report_card_load_student_histories(PDO $pdo, array $student_ids) {
    $ids = array_values(array_unique(array_filter(array_map('intval', $student_ids), function ($v) {
        return $v > 0;
    })));
    if (!$ids) {
        return [];
    }
    quizzes_ensure_schema($pdo);
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $sql = "
        SELECT
            cs.user_id AS student_id,
            c.id AS class_id,
            c.title AS class_title,
            c.term_id,
            IFNULL(c.skip_interview_in_report, 0) AS skip_interview_in_report,
            t.title AS term_title,
            t.starts_on,
            t.created_at AS term_created_at,
            " . quizzes_sql_columns('sq') . ",
            ss.supervisor_score,
            ss.is_submitted
        FROM class_students cs
        JOIN classes c ON c.id = cs.class_id AND c.is_deleted = 0
        JOIN terms t ON t.id = c.term_id AND t.is_deleted = 0
        LEFT JOIN student_quizzes sq ON sq.user_id = cs.user_id AND sq.class_id = c.id
        LEFT JOIN supervisor_scores ss ON ss.user_id = cs.user_id AND ss.class_id = c.id
        WHERE cs.user_id IN ($ph)
        ORDER BY COALESCE(t.starts_on, DATE(t.created_at)) ASC, t.id ASC, c.id ASC
    ";
    $st = $pdo->prepare($sql);
    $st->execute($ids);
    $by_student = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $t = quizzes_grade_totals($row);
        if (!$t['has_quiz_scores'] && $t['supervisor_score'] === null) {
            continue;
        }
        $sid = (int)$row['student_id'];
        $by_student[$sid][] = [
            'class_id' => (int)$row['class_id'],
            'term_id' => (int)$row['term_id'],
            'label' => trim((string)($row['class_title'] ?: $row['term_title'])),
            'term_title' => trim((string)($row['term_title'] ?? '')),
            'score' => (int)$t['final_score'],
            'submitted' => !empty($t['is_submitted']),
        ];
    }
    return $by_student;
}

/**
 * Build up to 3 chronological bars ending at $target_class_id: up to 2 prior real terms + current.
 */
function report_card_build_progress_series(array $student_history, $target_class_id, $current_label, $current_score) {
    $target_class_id = (int)$target_class_id;
    $prior = [];
    foreach ($student_history as $item) {
        if ((int)$item['class_id'] === $target_class_id) {
            break;
        }
        // Prefer submitted records for history, or any graded record if older archived term
        if ($item['submitted'] || $item['score'] > 0) {
            $prior[] = [
                'label' => $item['label'] !== '' ? $item['label'] : ($item['term_title'] ?: 'Prev'),
                'score' => (int)$item['score'],
                'current' => false,
            ];
        }
    }
    $last_two = array_slice($prior, -2);
    $series = $last_two;
    $series[] = [
        'label' => $current_label !== '' ? $current_label : 'Current',
        'score' => (int)$current_score,
        'current' => true,
    ];
    return $series;
}

/**
 * Base64 logo URI so html2canvas exports cleanly without CORS/taint issues.
 */
function report_card_logo_data_uri() {
    $logo_path = dirname(__DIR__) . '/assets/images/2000-2000.jpg';
    if (is_file($logo_path)) {
        return 'data:image/jpeg;base64,' . base64_encode(file_get_contents($logo_path));
    }
    return '../../assets/images/2000-2000.jpg';
}

/**
 * Render the shared downloadable Report Card modal + JS (html2canvas).
 * Works identically in Student and Supervisor panels.
 */
function report_card_render_modal() {
    $logo_base64 = report_card_logo_data_uri();
    $issued_date = date('F j, Y');
    ?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
<style>
    #reportCardModal .modal-content {
        background: transparent;
        border: none;
        box-shadow: none;
    }
    #reportCardModal .modal-body {
        display: flex;
        flex-direction: column;
        align-items: center;
        padding: 12px;
    }
    .rc-modal-bar {
        width: 100%;
        max-width: 580px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        margin-bottom: 14px;
    }
    .rc-download-btn {
        background: linear-gradient(135deg, #e11d48, #be123c);
        color: #fff;
        border: 1px solid rgba(255, 255, 255, 0.16);
        padding: 10px 20px;
        border-radius: 12px;
        font-size: 0.92rem;
        font-weight: 700;
        cursor: pointer;
        box-shadow: 0 8px 22px rgba(225, 29, 72, 0.38), inset 0 1px 0 rgba(255, 255, 255, 0.2);
        display: inline-flex;
        align-items: center;
        gap: 8px;
        min-height: 44px;
        touch-action: manipulation;
        -webkit-tap-highlight-color: transparent;
        transition: transform 140ms cubic-bezier(0.23, 1, 0.32, 1), opacity 160ms cubic-bezier(0.23, 1, 0.32, 1);
    }
    .rc-download-btn:active { transform: scale(0.97); }
    .rc-download-btn:disabled { opacity: 0.65; cursor: wait; }
    .rc-close-btn {
        background: rgba(15, 23, 42, 0.88);
        color: #e2e8f0;
        border: 1px solid rgba(255, 255, 255, 0.16);
        border-radius: 12px;
        width: 44px;
        height: 44px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        touch-action: manipulation;
        transition: transform 140ms cubic-bezier(0.23, 1, 0.32, 1), background-color 160ms cubic-bezier(0.23, 1, 0.32, 1);
    }
    .rc-close-btn:active { transform: scale(0.95); }

    .report-canvas {
        direction: ltr !important;
        text-align: left !important;
        unicode-bidi: isolate;
        width: 100%;
        max-width: 580px;
        font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif !important;
        background: linear-gradient(145deg, #0b0f19 0%, #151126 100%);
        border-radius: 24px;
        padding: 28px;
        color: #fff;
        box-shadow: 0 22px 54px rgba(0, 0, 0, 0.55), inset 0 1px 0 rgba(255, 255, 255, 0.08);
        border: 1px solid rgba(255, 255, 255, 0.08);
        position: relative;
        overflow: hidden;
        box-sizing: border-box;
        font-variant-numeric: tabular-nums;
    }
    .report-canvas * { box-sizing: border-box; }
    .rc-glow {
        position: absolute; width: 220px; height: 220px;
        background: #e11d48; filter: blur(100px); opacity: 0.3;
        top: -60px; left: -60px; border-radius: 50%; z-index: 0; pointer-events: none;
    }
    .rc-glow.right { background: #1d4ed8; top: auto; bottom: -60px; right: -60px; left: auto; opacity: 0.28; }
    .rc-content { position: relative; z-index: 1; }

    .rc-header { text-align: center; margin-bottom: 22px; }
    .rc-logo-box {
        display: inline-flex; align-items: center; justify-content: center;
        background: #140d21; width: 84px; height: 84px; border-radius: 50%;
        margin-bottom: 10px; box-shadow: 0 10px 25px rgba(225, 29, 72, 0.35);
        border: 3px solid #e11d48; padding: 4px; overflow: hidden;
    }
    .rc-logo-box img { width: 100%; height: 100%; object-fit: cover; border-radius: 50%; display: block; }
    .rc-header h1 { font-size: 1.5rem; font-weight: 900; letter-spacing: 1.5px; margin: 0 0 4px; color: #fff; }
    .rc-header p { color: #94a3b8; font-size: 0.8rem; text-transform: uppercase; letter-spacing: 2px; margin: 0; }

    .rc-student-info {
        display: grid; grid-template-columns: 1fr 1fr; gap: 12px;
        background: rgba(255, 255, 255, 0.04); border-radius: 16px; padding: 16px 18px;
        margin-bottom: 18px; border: 1px solid rgba(255, 255, 255, 0.07);
    }
    .rc-info-item p { color: #94a3b8; font-size: 0.72rem; margin: 0 0 3px; text-transform: uppercase; letter-spacing: 0.5px; }
    .rc-info-item h4 { font-size: 1rem; font-weight: 700; color: #fff; margin: 0; overflow-wrap: anywhere; }

    .rc-grades-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; margin-bottom: 18px; }
    .rc-grades-grid.has-bonus { grid-template-columns: repeat(4, 1fr); }
    .rc-grade-card {
        background: rgba(255, 255, 255, 0.04); border-radius: 14px; padding: 12px 10px;
        text-align: center; border: 1px solid rgba(255, 255, 255, 0.07);
    }
    .rc-grade-card.is-bonus {
        background: linear-gradient(135deg, rgba(245, 158, 11, 0.16), rgba(180, 83, 9, 0.12));
        border-color: rgba(251, 191, 36, 0.4);
    }
    .rc-grade-card p { color: #94a3b8; font-size: 0.68rem; font-weight: 700; margin: 0 0 6px; text-transform: uppercase; letter-spacing: 0.4px; }
    .rc-grade-card.is-bonus p { color: #fde68a; }
    .rc-grade-card h2 { font-size: 1.3rem; font-weight: 900; margin: 0; color: #fff; }
    .rc-grade-card.is-bonus h2 { color: #fcd34d; }
    .rc-grade-card h2 span { font-size: 0.78rem; color: #94a3b8; font-weight: 500; }

    .rc-highlight-card {
        grid-column: 1 / -1; display: flex; justify-content: space-between; align-items: center;
        background: linear-gradient(135deg, rgba(225, 29, 72, 0.22), rgba(29, 78, 216, 0.2));
        border: 1px solid rgba(244, 63, 94, 0.4); padding: 16px 22px; border-radius: 16px;
    }
    .rc-highlight-card p { color: #fda4af; margin: 0 0 4px; font-size: 0.74rem; font-weight: 700; letter-spacing: 0.6px; }
    .rc-final-score { font-size: 2.35rem; font-weight: 900; color: #fb7185; line-height: 1; }

    .rc-stats-section { margin-bottom: 20px; }
    .rc-stats-card {
        background: rgba(255, 255, 255, 0.04); border-radius: 16px; padding: 18px 22px;
        border: 1px solid rgba(255, 255, 255, 0.07); display: flex; flex-direction: column;
    }
    .rc-stats-card h3 { font-size: 0.9rem; font-weight: 700; color: #f8fafc; margin: 0 0 16px; text-align: center; letter-spacing: 0.3px; }
    .rc-chart-area { display: flex; align-items: flex-end; justify-content: space-around; gap: 18px; border-bottom: 1px solid rgba(255, 255, 255, 0.1); padding-bottom: 4px; }
    .rc-chart-col { flex: 1; max-width: 110px; display: flex; flex-direction: column; justify-content: flex-end; align-items: center; }
    .rc-chart-val { font-size: 0.84rem; font-weight: 800; margin-bottom: 6px; color: #fff; }
    .rc-chart-track { width: 100%; height: 90px; display: flex; align-items: flex-end; justify-content: center; background: rgba(255, 255, 255, 0.03); border-radius: 8px 8px 0 0; overflow: hidden; }
    .rc-chart-fill { width: 100%; background: #1e3a8a; border-radius: 8px 8px 0 0; min-height: 6px; }
    .rc-chart-fill.current { background: linear-gradient(180deg, #f43f5e 0%, #1d4ed8 100%); }
    .rc-chart-labels { display: flex; justify-content: space-around; gap: 18px; margin-top: 8px; }
    .rc-chart-label { flex: 1; max-width: 110px; text-align: center; font-size: 0.74rem; color: #94a3b8; font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

    .rc-footer {
        display: flex; justify-content: space-between; align-items: center; gap: 12px;
        border-top: 1px solid rgba(255, 255, 255, 0.08); padding-top: 16px;
    }
    .rc-footer .date p { margin: 0; color: #94a3b8; font-size: 0.72rem; }
    .rc-footer .date h5 { margin: 2px 0 0; color: #fff; font-size: 0.9rem; font-weight: 700; }
    .rc-verified {
        background: rgba(16, 185, 129, 0.14); color: #6ee7b7; padding: 6px 14px;
        border-radius: 999px; font-size: 0.78rem; font-weight: 700; display: inline-flex; align-items: center; gap: 6px;
        border: 1px solid rgba(52, 211, 153, 0.35);
    }
    .rc-verified.is-draft {
        background: rgba(245, 158, 11, 0.14); color: #fde68a;
        border-color: rgba(251, 191, 36, 0.38);
    }

    @media (max-width: 576px) {
        .report-canvas { padding: 18px; border-radius: 18px; }
        .rc-grades-grid.has-bonus { grid-template-columns: repeat(2, 1fr); }
        .rc-final-score { font-size: 1.95rem; }
    }
</style>

<div class="modal fade" id="reportCardModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-body">
                <div class="rc-modal-bar">
                    <button type="button" class="rc-download-btn" id="rcDownloadBtn" onclick="downloadReportCardImage()">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="7 10 12 15 17 10"></polyline>
                            <line x1="12" y1="15" x2="12" y2="3"></line>
                        </svg>
                        <span>Save as Image</span>
                    </button>
                    <button type="button" class="rc-close-btn" data-bs-dismiss="modal" aria-label="بستن">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <line x1="18" y1="6" x2="6" y2="18"></line>
                            <line x1="6" y1="6" x2="18" y2="18"></line>
                        </svg>
                    </button>
                </div>

                <div class="report-canvas" id="export-target">
                    <div class="rc-glow"></div>
                    <div class="rc-glow right"></div>
                    <div class="rc-content">
                        <div class="rc-header">
                            <div class="rc-logo-box">
                                <img src="<?= $logo_base64 ?>" alt="Ghazal Academy Logo" id="academy-logo">
                            </div>
                            <h1>GHAZAL ACADEMY</h1>
                            <p id="rc-term-subtitle">Term Performance Report</p>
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

                        <div class="rc-grades-grid" id="rc-grades-grid">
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
                            <div class="rc-grade-card is-bonus" id="rc-bonus-card" hidden>
                                <p>Bonus</p>
                                <h2 id="rc-bonus">+0</h2>
                            </div>

                            <div class="rc-highlight-card">
                                <div>
                                    <p>FINAL SCORE</p>
                                    <div class="rc-final-score" id="rc-final">0</div>
                                </div>
                                <div id="rc-sup-wrap" style="text-align: right;">
                                    <p>INTERVIEW MARK</p>
                                    <h2 style="font-size: 1.7rem; margin: 0; font-weight: 800;" id="rc-sup">0 <span style="font-size: 0.95rem; color: #94a3b8; font-weight: 500;">/ 100</span></h2>
                                </div>
                            </div>
                        </div>

                        <div class="rc-stats-section" id="rc-stats-section">
                            <div class="rc-stats-card">
                                <h3>Term Progress</h3>
                                <div class="rc-chart-area" id="rc-chart-area"></div>
                                <div class="rc-chart-labels" id="rc-chart-labels"></div>
                            </div>
                        </div>

                        <div class="rc-footer">
                            <div class="date">
                                <p>Issued Date</p>
                                <h5><?= htmlspecialchars($issued_date, ENT_QUOTES, 'UTF-8') ?></h5>
                            </div>
                            <div class="rc-verified" id="rc-verified-badge">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <polyline points="20 6 9 17 4 12"></polyline>
                                </svg>
                                <span id="rc-verified-text">Officially Verified</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    let currentRcFileName = 'Ghazal_Academy_Report.jpg';

    function rcEsc(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    window.openReportModal = function (data) {
        if (!data) return;
        document.getElementById('rc-student-name').textContent = data.student_name || '—';
        document.getElementById('rc-student-id').textContent = data.student_id || '—';
        document.getElementById('rc-class-name').textContent = data.class_name || '—';
        document.getElementById('rc-instructor').textContent = data.teacher_name || 'N/A';
        document.getElementById('rc-term-subtitle').textContent = data.term_title
            ? ('Term Performance Report · ' + data.term_title)
            : 'Term Performance Report';

        document.getElementById('rc-quiz').innerHTML = Number(data.quiz_total || 0) + ' <span>/ 66</span>';
        document.getElementById('rc-activity').innerHTML = Number(data.class_activity || 0) + ' <span>/ 30</span>';
        document.getElementById('rc-presence').innerHTML = Number(data.presence || 0) + ' <span>/ 4</span>';

        const bonus = Number(data.bonus || 0);
        const grid = document.getElementById('rc-grades-grid');
        const bonusCard = document.getElementById('rc-bonus-card');
        if (bonus > 0) {
            bonusCard.hidden = false;
            grid.classList.add('has-bonus');
            document.getElementById('rc-bonus').textContent = '+' + bonus;
        } else {
            bonusCard.hidden = true;
            grid.classList.remove('has-bonus');
        }

        const supWrap = document.getElementById('rc-sup-wrap');
        if (supWrap) {
            supWrap.hidden = !!data.skip_interview;
        }
        const supVal = (data.sup_score === null || data.sup_score === undefined || data.sup_score === '')
            ? '—'
            : Number(data.sup_score);
        document.getElementById('rc-sup').innerHTML = supVal + ' <span style="font-size: 0.95rem; color: #94a3b8; font-weight: 500;">/ 100</span>';
        document.getElementById('rc-final').textContent = Number(data.final_score || 0);

        const badge = document.getElementById('rc-verified-badge');
        const badgeText = document.getElementById('rc-verified-text');
        if (data.is_submitted) {
            badge.classList.remove('is-draft');
            badgeText.textContent = 'Officially Verified';
        } else {
            badge.classList.add('is-draft');
            badgeText.textContent = 'Draft Preview';
        }

        // Real Term Progress chart from student history
        const series = Array.isArray(data.progress) && data.progress.length
            ? data.progress
            : [{ label: data.class_name || 'Current', score: Number(data.final_score || 0), current: true }];
        const chartArea = document.getElementById('rc-chart-area');
        const chartLabels = document.getElementById('rc-chart-labels');
        chartArea.innerHTML = series.map(function (pt) {
            const pct = Math.min(100, Math.max(0, Number(pt.score || 0)));
            return '<div class="rc-chart-col">'
                + '<span class="rc-chart-val">' + pct + '</span>'
                + '<div class="rc-chart-track"><div class="rc-chart-fill' + (pt.current ? ' current' : '') + '" style="height:' + pct + '%;"></div></div>'
                + '</div>';
        }).join('');
        chartLabels.innerHTML = series.map(function (pt) {
            return '<span class="rc-chart-label" title="' + rcEsc(pt.label) + '">' + rcEsc(pt.label) + '</span>';
        }).join('');

        const safeName = String(data.student_name || 'Report').replace(/[^\w\u0600-\u06FF-]+/g, '_');
        const safeClass = String(data.class_name || 'Class').replace(/[^\w\u0600-\u06FF-]+/g, '_');
        currentRcFileName = 'Ghazal_Report_' + safeName + '_' + safeClass + '.jpg';

        const modalEl = document.getElementById('reportCardModal');
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    };

    window.downloadReportCardImage = function () {
        const btn = document.getElementById('rcDownloadBtn');
        const origHtml = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span>Generating...</span>';

        const element = document.getElementById('export-target');
        html2canvas(element, {
            scale: 2,
            backgroundColor: '#0b0f19',
            useCORS: true,
            allowTaint: false,
            logging: false,
            scrollX: 0,
            scrollY: 0,
            windowWidth: 650
        }).then(function (canvas) {
            const link = document.createElement('a');
            link.download = currentRcFileName;
            link.href = canvas.toDataURL('image/jpeg', 0.95);
            link.click();
            btn.innerHTML = origHtml;
            btn.disabled = false;
        }).catch(function (err) {
            console.error('Report card export error:', err);
            btn.innerHTML = origHtml;
            btn.disabled = false;
            if (typeof window.rcToast === 'function') {
                window.rcToast('خطا در ایجاد تصویر کارنامه. دوباره تلاش کنید.', true);
            }
        });
    };
})();
</script>
    <?php
}
