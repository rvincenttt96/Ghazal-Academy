<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);

require_once '../../includes/auth.php';
require_once '../../includes/db.php';
require_once '../../includes/terms.php';
require_once '../../includes/qc.php';
require_once '../../includes/interviews.php';
require_once '../../includes/rollcall.php';
require_once '../../includes/alocom.php';
require_once '../../includes/accounting.php';
require_role('supervisor');
interviews_ensure_schema($pdo);
require_once '../../includes/holidays.php';
ghazal_holiday_holds_ensure_schema($pdo);
$interview_supervisors = interviews_supervisors_catalog($pdo); 

$current_page = 'eas.php';
$title = 'EAS Dashboard';

try {
    $stmt = $pdo->prepare("
        SELECT 
            c.id as main_class_id,
            c.term_id,
            c.title as class_title,
            c.schedule_type,
            c.class_type,
            c.schedule, 
            c.class_time,
            c.is_off_calendar,
            c.custom_start_date,
            c.total_sessions,
            c.sessions_per_week,
            c.week_days,
            c.forward_next,
            c.created_at,
            u_teacher.full_name as teacher_name,
            e.*,
            c.teacher_id,
            c.online_link as class_online_link,
            t.starts_on,
            t.ends_on
        FROM classes c
        JOIN terms t ON c.term_id = t.id
        LEFT JOIN users u_teacher ON c.teacher_id = u_teacher.id
        LEFT JOIN eas_management e ON c.id = e.class_id
        WHERE c.is_deleted = 0 AND " . term_sql_teaching('t') . " AND (c.is_archived = 0 OR c.is_archived IS NULL)
        ORDER BY c.id DESC
    ");
    $stmt->execute();
    $classes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $students_by_class = [];
    $class_ids = [];
    foreach ($classes as $row) {
        $cid = (int)($row['main_class_id'] ?? 0);
        if ($cid > 0) {
            $class_ids[$cid] = $cid;
        }
    }
    if ($class_ids) {
        $ids = array_values($class_ids);
        $place = implode(',', array_fill(0, count($ids), '?'));
        $st_students = $pdo->prepare("
            SELECT u.id, u.full_name, u.username, u.phone, cs.class_id
            FROM users u
            JOIN class_students cs ON u.id = cs.user_id
            WHERE cs.class_id IN ($place)
              AND u.role = 'student'
              AND IFNULL(u.is_deleted, 0) = 0
            ORDER BY u.full_name
        ");
        $st_students->execute($ids);
        foreach ($st_students->fetchAll(PDO::FETCH_ASSOC) as $student_row) {
            $students_by_class[(int)$student_row['class_id']][] = $student_row;
        }
    }

    // Read-only batch tuition settlement + teacher payroll sync per class term from ghazali1_Acc
    $unpaid_by_class_student = [];
    $salary_sync_by_class = [];
    try {
        $acc_term_by_panel_term = [];
        $acc_pool_by_term = [];
        $acc_salaries_by_term = [];
        $apdo_eas = accounting_pdo();
        foreach ($classes as $cls_row) {
            $cid = (int)($cls_row['main_class_id'] ?? 0);
            $tid = (int)($cls_row['term_id'] ?? 0);
            if ($cid <= 0 || $tid <= 0) {
                continue;
            }
            if (!array_key_exists($tid, $acc_term_by_panel_term)) {
                $t_obj = term_load($pdo, $tid);
                $acc_term_by_panel_term[$tid] = $t_obj ? (string)term_find_accounting_id($t_obj) : '';
            }
            $acc_tid = $acc_term_by_panel_term[$tid];
            if ($acc_tid === '') {
                continue;
            }
            if (!array_key_exists($acc_tid, $acc_pool_by_term)) {
                $acc_pool_by_term[$acc_tid] = accounting_students_for_term($acc_tid);
            }
            if (!array_key_exists($acc_tid, $acc_salaries_by_term)) {
                $st_sal = $apdo_eas->prepare("
                    SELECT teacherName, status
                    FROM salaries
                    WHERE termId = ? AND kind = 'teacher'
                ");
                $st_sal->execute([$acc_tid]);
                $sal_map = [];
                foreach ($st_sal->fetchAll(PDO::FETCH_ASSOC) as $srow) {
                    $tnorm = mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string)($srow['teacherName'] ?? ''))), 'UTF-8');
                    if ($tnorm === '') continue;
                    $is_p = strtolower(trim((string)($srow['status'] ?? ''))) === 'paid';
                    if (!isset($sal_map[$tnorm])) {
                        $sal_map[$tnorm] = ['calculated' => true, 'paid' => $is_p, 'raw' => (string)$srow['teacherName']];
                    } else {
                        if ($is_p) $sal_map[$tnorm]['paid'] = true;
                    }
                }
                $acc_salaries_by_term[$acc_tid] = $sal_map;
            }

            // Match teacher salary for this class
            $t_raw = trim((string)($cls_row['teacher_name'] ?? ''));
            $t_norm = mb_strtolower(preg_replace('/\s+/u', ' ', $t_raw), 'UTF-8');
            $sal_hit = null;
            if ($t_norm !== '') {
                if (isset($acc_salaries_by_term[$acc_tid][$t_norm])) {
                    $sal_hit = $acc_salaries_by_term[$acc_tid][$t_norm];
                } elseif (function_exists('alocom_names_similar')) {
                    foreach ($acc_salaries_by_term[$acc_tid] as $cand) {
                        if (alocom_names_similar($t_raw, $cand['raw'])) {
                            $sal_hit = $cand;
                            break;
                        }
                    }
                }
            }
            if ($sal_hit) {
                $salary_sync_by_class[$cid] = $sal_hit;
                $need_calc = !empty($sal_hit['calculated']) && empty($cls_row['salary_calculated']);
                $need_paid = !empty($sal_hit['paid']) && empty($cls_row['salary_paid']);
                if ($need_calc || $need_paid) {
                    try {
                        $st_ex = $pdo->prepare("SELECT class_id FROM eas_management WHERE class_id = ?");
                        $st_ex->execute([$cid]);
                        $set_calc = (!empty($cls_row['salary_calculated']) || !empty($sal_hit['calculated'])) ? 1 : 0;
                        $set_paid = (!empty($cls_row['salary_paid']) || !empty($sal_hit['paid'])) ? 1 : 0;
                        if ($st_ex->fetch()) {
                            $pdo->prepare("UPDATE eas_management SET salary_calculated = ?, salary_paid = ? WHERE class_id = ?")
                                ->execute([$set_calc, $set_paid, $cid]);
                        } else {
                            $pdo->prepare("INSERT INTO eas_management (class_id, salary_calculated, salary_paid) VALUES (?, ?, ?)")
                                ->execute([$cid, $set_calc, $set_paid]);
                        }
                    } catch (Throwable $sync_e) {
                        error_log('eas salary sync write: ' . $sync_e->getMessage());
                    }
                }
            }

            $base_pool = $acc_pool_by_term[$acc_tid];
            $is_private = strtolower(trim((string)($cls_row['class_type'] ?? ''))) === 'private';
            foreach ($students_by_class[$cid] ?? [] as $stu) {
                $sid = (int)$stu['id'];
                $pool_copy = $base_pool;
                $hit = accounting_match_student($stu, $pool_copy);
                if ($is_private) {
                    $is_unpaid = ($hit !== null && empty($hit['settled']));
                } else {
                    $is_unpaid = (!$hit || empty($hit['settled']));
                }
                if ($is_unpaid) {
                    $unpaid_by_class_student[$cid . ':' . $sid] = true;
                }
            }
        }
    } catch (Throwable $acc_e) {
        error_log('eas tuition/salary badge: ' . $acc_e->getMessage());
    }

} catch (PDOException $e) {
    error_log('eas.php load: ' . $e->getMessage());
    die("<div style='background:#e74c3c; color:white; padding:20px; border-radius:10px; margin:20px;'>
            <h3>بارگذاری پنل انجام نشد</h3><p>لطفاً صفحه را تازه کنید. اگر خطا ماند، به مدیر سیستم خبر دهید.</p>
         </div>");
}

function getDayBadgeClass($type) {
    $type = strtolower($type ?? '');
    if ($type == 'even' || strpos($type, 'زوج') !== false) return ['day-even', 'روزهای زوج', 'even'];
    if ($type == 'odd' || strpos($type, 'فرد') !== false) return ['day-odd', 'روزهای فرد', 'odd'];
    if ($type == 'private' || strpos($type, 'خصوصی') !== false) return ['day-private', 'خصوصی', 'private'];
    return ['day-even', 'نامشخص', 'all']; 
}

$page_styles = ['../../assets/css/jalalidatepicker.min.css', '../../assets/css/supervisor/eas.css?v=eas5'];
require_once 'layout.php';
?>


<div class="eas-shell" id="easShell">
    <div class="dashboard-header">
        <div class="header-title">
            <h1><span>EAS</span> مدیریت داخلی</h1>
            <p>Educational Administration System</p>
        </div>

        <div class="header-right">
            <div class="eas-count-pill" id="easVisibleCount">نمایش <?= count($classes) ?> کلاس</div>
            <div class="live-clock-container" id="liveClockContainer">
                <div class="live-time" id="liveTime">00<span>:</span>00</div>
                <div class="live-date" id="liveDate">در حال بارگذاری...</div>
            </div>
        </div>
    </div>

    <div class="controls-section">
        <div class="filters-left">
            <div class="filter-group">
                <label for="easSearchInput">جستجو:</label>
                <input type="text" class="eas-search-input" id="easSearchInput" placeholder="نام کلاس، مدرس یا زبان‌آموز..." oninput="filterCards()">
            </div>
            <div class="filter-group">
                <label for="teacherFilter">مدرس:</label>
                <select class="custom-select" id="teacherFilter" onchange="filterCards()">
                    <option value="all">همه مدرسین</option>
                    <?php 
                        $teachers = array_unique(array_column($classes, 'teacher_name'));
                        foreach($teachers as $teacher) {
                            if($teacher) echo "<option value='".htmlspecialchars($teacher, ENT_QUOTES, 'UTF-8')."'>".htmlspecialchars($teacher, ENT_QUOTES, 'UTF-8')."</option>";
                        }
                    ?>
                </select>
            </div>
            <div class="filter-group">
                <label for="dayFilter">برگزاری:</label>
                <select class="custom-select" id="dayFilter" onchange="filterCards()">
                    <option value="all">همه روزها</option>
                    <option value="today" style="color: #be123c; font-weight: bold;">امروز</option>
                    <option value="even">زوج</option>
                    <option value="odd">فرد</option>
                    <option value="private">خصوصی</option>
                </select>
            </div>
            <div class="filter-group">
                <label for="typeFilter">نوع کلاس:</label>
                <select class="custom-select" id="typeFilter" onchange="filterCards()">
                    <option value="all">همه</option>
                    <option value="online">آنلاین</option>
                    <option value="offline">حضوری</option>
                    <option value="private">خصوصی</option>
                </select>
            </div>
        </div>

        <div>
            <button class="export-excel-btn" onclick="exportToExcel()">
                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="8" y1="13" x2="16" y2="13"></line><line x1="8" y1="17" x2="16" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg>
                خروجی اکسل جامع
            </button>
        </div>
    </div>

    <div class="time-chips-container" id="timeChipsContainer">
        <label>فیلتر ساعت:</label>
        <span class="time-chip active" data-time="all" onclick="selectTimeFilter(this)">همه کلاس‌ها</span>
        <span class="time-chip" data-time="10" onclick="selectTimeFilter(this)">۱۰ به بعد</span>
        <span class="time-chip" data-time="11" onclick="selectTimeFilter(this)">۱۱ به بعد</span>
        <span class="time-chip" data-time="12" onclick="selectTimeFilter(this)">۱۲ به بعد</span>
        <span class="time-chip" data-time="13" onclick="selectTimeFilter(this)">۱۳ به بعد</span>
        <span class="time-chip" data-time="14" onclick="selectTimeFilter(this)">۱۴ به بعد</span>
        <span class="time-chip" data-time="15" onclick="selectTimeFilter(this)">۱۵ به بعد</span>
        <span class="time-chip" data-time="16" onclick="selectTimeFilter(this)">۱۶ به بعد</span>
        <span class="time-chip" data-time="17" onclick="selectTimeFilter(this)">۱۷ به بعد</span>
        <span class="time-chip" data-time="18" onclick="selectTimeFilter(this)">۱۸ به بعد</span>
    </div>

    <div class="cards-container" id="cardsContainer">
        <div class="eas-empty-state" id="easEmptyState">هیچ کلاسی مطابق فیلترهای انتخابی یافت نشد.</div>

        <?php
        $eas_redundant_date_classes = [];
        foreach ($classes as $class): 
            $badgeInfo = getDayBadgeClass($class['schedule_type']);
            if (!empty($class['is_off_calendar']) && function_exists('term_plan_offcal_day_names')) {
                $offDaysLbl = term_plan_offcal_day_names($class);
                if ($offDaysLbl !== '') {
                    $badgeInfo[1] = $offDaysLbl;
                }
            }
            $teacherName = $class['teacher_name'] ?? 'بدون مدرس';
            
            $classTypeKey = strtolower(trim((string)($class['class_type'] ?? '')));
            if ($classTypeKey === '' || in_array($classTypeKey, ['inperson', 'in-person', 'حضوری'], true)) {
                $classTypeKey = 'offline';
            }

            if ($classTypeKey === 'online') {
                $classTypeBadge = "<span class='type-badge type-online'>آنلاین</span>";
            } elseif ($classTypeKey === 'private') {
                $classTypeBadge = "<span class='type-badge type-private'>خصوصی</span>";
            } else {
                $classTypeBadge = "<span class='type-badge type-inperson'>حضوری</span>";
            }

            $dayKey = $badgeInfo[2];
            if ($classTypeKey === 'private' && $dayKey === 'all') {
                $dayKey = 'private';
            }

            $meet_days = [];
            $probe = strtotime('2026-01-03 12:00:00'); // Saturday
            for ($di = 0; $di < 7; $di++) {
                $probe_ts = strtotime('+' . $di . ' day', $probe);
                if (term_plan_day_matches($class, $probe_ts)) {
                    $meet_days[] = (int)date('w', $probe_ts);
                }
            }
            
            $total_sessions = !empty($class['total_sessions']) ? (int)$class['total_sessions'] : (($classTypeKey === 'private') ? 10 : 13);
            if ($total_sessions > 13) $total_sessions = 13;
            if ($total_sessions < 1) $total_sessions = 13;
            
            $students = $students_by_class[(int)$class['main_class_id']] ?? [];
            $online_link = trim((string)($class['class_online_link'] ?? ''));
            $teacher_id = (int)($class['teacher_id'] ?? 0);

            $session_dates = json_decode($class['session_dates_json'] ?? '{}', true);
            $makeup_sessions = json_decode($class['makeup_sessions_json'] ?? '{}', true);
            
            $display_time = !empty($class['schedule']) ? $class['schedule'] : (!empty($class['class_time']) ? $class['class_time'] : 'تنظیم نشده');
            $student_search_blob = implode(' ', array_map(function($s) {
                return ($s['full_name'] ?? '') . ' ' . ($s['username'] ?? '');
            }, $students));
            $search_blob = mb_strtolower(trim($class['class_title'] . ' ' . $teacherName . ' ' . $student_search_blob), 'UTF-8');
        ?>
        
        <div class="eas-card"
             data-teacher="<?= htmlspecialchars($teacherName, ENT_QUOTES, 'UTF-8') ?>"
             data-day="<?= htmlspecialchars($dayKey, ENT_QUOTES, 'UTF-8') ?>"
             data-weekdays="<?= htmlspecialchars(implode(',', $meet_days), ENT_QUOTES, 'UTF-8') ?>"
             data-time="<?= htmlspecialchars($display_time, ENT_QUOTES, 'UTF-8') ?>"
             data-classtype="<?= htmlspecialchars($classTypeKey, ENT_QUOTES, 'UTF-8') ?>"
             data-classid="<?= (int)$class['main_class_id'] ?>"
             data-search="<?= htmlspecialchars($search_blob, ENT_QUOTES, 'UTF-8') ?>">
            
            <div class="card-header">
                <div class="class-info">
                    <h2><?= htmlspecialchars($class['class_title']) ?><?= class_live_dot([
                        'schedule' => $class['schedule'] ?: ($class['class_time'] ?? ''),
                        'class_time' => $class['class_time'] ?? '',
                        'schedule_type' => $class['schedule_type'] ?? '',
                        'class_type' => $class['class_type'] ?? '',
                        'is_off_calendar' => $class['is_off_calendar'] ?? 0,
                        'week_days' => $class['week_days'] ?? '',
                        'sessions_per_week' => $class['sessions_per_week'] ?? 0,
                        'custom_start_date' => $class['custom_start_date'] ?? '',
                        'created_at' => $class['created_at'] ?? '',
                        'starts_on' => $class['starts_on'] ?? '',
                        'id' => (int)$class['main_class_id'],
                        'holiday_holds_json' => $class['holiday_holds_json'] ?? '',
                    ]) ?></h2>
                    <div class="teacher<?= $teacher_id > 0 ? ' eas-teacher' : '' ?>"
                         data-teachername="<?= htmlspecialchars($teacherName, ENT_QUOTES, 'UTF-8') ?>"
                         <?php if ($teacher_id > 0): ?>
                         data-teacher-id="<?= $teacher_id ?>"
                         title="دبل‌کلیک: Teachers' Information"
                         ondblclick="openTeacherProfile(<?= $teacher_id ?>)"
                         <?php endif; ?>
                    >
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                        <bdi dir="ltr"><?= htmlspecialchars($teacherName) ?></bdi>
                    </div>
                    <div class="eas-quick-links">
                        <?php if ($teacher_id > 0): ?>
                            <a href="messages.php?user_id=<?= $teacher_id ?>" class="eas-qlink is-teal" title="پیام خصوصی به استاد">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                                <span>پیام به استاد</span>
                            </a>
                        <?php endif; ?>
                        <a href="messages.php?class_id=<?= (int)$class['main_class_id'] ?>" class="eas-qlink" title="ورود به گروه این کلاس">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                            <span>گروه کلاس</span>
                        </a>
                        <a href="term-plan-details.php?class_id=<?= (int)$class['main_class_id'] ?>" class="eas-qlink" title="مشاهده ترم‌پلن کلاس">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/></svg>
                            <span>ترم‌پلن</span>
                        </a>
                        <?php if ($online_link !== ''): ?>
                            <a class="eas-join-btn" href="<?= htmlspecialchars($online_link, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener"><?= $classTypeKey === 'offline' ? 'ورود به رویداد آنلاین' : 'ورود به کلاس' ?></a>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="meta-info">
                    <div class="badges-wrapper">
                        <?php if (!empty($class['is_off_calendar'])): ?>
                            <span class="type-badge type-offcal">آف‌کلندر</span>
                        <?php endif; ?>
                        <?= $classTypeBadge ?>
                        <span class="day-badge <?= $badgeInfo[0] ?>" data-daytext="<?= $badgeInfo[1] ?>"><?= $badgeInfo[1] ?></span>
                    </div>
                    <span class="time-badge"><bdi dir="ltr"><?= htmlspecialchars($display_time) ?></bdi></span>
                </div>
            </div>

            <div class="eas-section-box">
                <div class="section-title">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                    <span>زبان‌آموزان فعلی (<?= count($students) ?>)</span>
                </div>
                <div class="student-badges">
                    <?php if(empty($students)): ?>
                        <span class="student-badge student-badge-empty">ثبت نشده</span>
                    <?php else: ?>
                        <?php foreach($students as $student):
                            $stu_unpaid = !empty($unpaid_by_class_student[(int)$class['main_class_id'] . ':' . (int)$student['id']]);
                        ?>
                            <span class="student-badge eas-student<?= $stu_unpaid ? ' is-unpaid' : '' ?>"
                                  data-student-id="<?= (int)$student['id'] ?>"
                                  title="دبل‌کلیک: Students' Information"
                                  ondblclick="openStudentProfile(<?= (int)$student['id'] ?>)">
                                <?= htmlspecialchars($student['full_name']) ?>
                                <?php if (trim((string)($student['username'] ?? '')) !== ''): ?>
                                    <span class="student-file"><?= htmlspecialchars($student['username']) ?></span>
                                <?php endif; ?>
                                <?php if ($stu_unpaid): ?>
                                    <span class="eas-unpaid-flag"
                                          tabindex="0"
                                          role="button"
                                          title=""
                                          aria-label="شهریه این ترم هنوز پرداخت نشده"
                                          onclick="event.stopPropagation(); this.classList.toggle('is-open');"
                                          ondblclick="event.stopPropagation();">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="12" y1="7" x2="12" y2="13"/><circle cx="12" cy="17" r="0.8" fill="currentColor" stroke="none"/></svg>
                                        <span class="eas-unpaid-tip" role="tooltip">شهریه این ترم هنوز پرداخت نشده</span>
                                    </span>
                                <?php endif; ?>
                            </span>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <div class="sessions-container">
                <div class="sessions-head">
                    <div class="section-title">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                        <span>تشکیل جلسه (<?= $total_sessions ?> جلسه‌ای)</span>
                    </div>
                    <button type="button" class="zoom-btn" onclick="openZoomModal(<?= $class['main_class_id'] ?>)">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/><line x1="11" y1="8" x2="11" y2="14"/><line x1="8" y1="11" x2="14" y2="11"/></svg>
                        <span>بزرگنمایی</span>
                    </button>
                </div>
                
                <div id="placeholder-<?= $class['main_class_id'] ?>">
                    <div class="sessions-grid" id="grid-<?= $class['main_class_id'] ?>">
                        <?php 
                            $computed_sessions = eas_compute_class_session_dates($pdo, $class, $total_sessions);
                            if (eas_saved_session_dates_are_redundant($pdo, $class, $total_sessions)) {
                                $eas_redundant_date_classes[] = (int)$class['main_class_id'];
                            }
                            $holiday_slots = function_exists('term_plan_class_holiday_slots')
                                ? term_plan_class_holiday_slots($pdo, $class, $computed_sessions)
                                : [];
                            $holiday_slot_index = 0;
                            $render_holiday_slot = static function(array $slot) use ($class) {
                                $held = !empty($slot['held']);
                                $ymd = htmlspecialchars((string)$slot['ymd'], ENT_QUOTES, 'UTF-8');
                                $jalali = htmlspecialchars((string)$slot['jalali'], ENT_QUOTES, 'UTF-8');
                                $label = htmlspecialchars((string)$slot['label'], ENT_QUOTES, 'UTF-8');
                                $kind = (($slot['kind'] ?? '') === 'academy') ? 'academy' : 'official';
                                $held_class = $held ? ' is-held' : '';
                                $kind_class = $kind === 'academy' ? ' is-academy' : '';
                                $checked = $held ? ' checked' : '';
                                $state = $held ? 'برگزاری' : ($kind === 'academy' ? 'آموزشگاه' : 'تعطیل');
                                $closed = $kind === 'academy' ? 'تعطیل آموزشگاه' : 'تعطیل رسمی';
                                echo "<div class='session-item holiday-item{$held_class}{$kind_class}' data-holiday-ymd='{$ymd}' data-holiday-kind='{$kind}' data-holiday-closed='{$closed}'>
                                        <div class='session-box status-holiday' title='{$label}'>{$state}</div>
                                        <input type='text' readonly class='date-input holiday-date' value='{$jalali}' title='{$label}'>
                                        <label class='holiday-hold'>
                                            <input type='checkbox' class='holiday-hold-input' data-holiday-ymd='{$ymd}'{$checked} onchange='saveHolidayHold(this)'>
                                            <span>برگزاری</span>
                                        </label>
                                      </div>";
                            };
                            for($i=1; $i<=$total_sessions; $i++) {
                                $session_status = $class['session_'.$i] ?? 0;
                                $status_class = ($session_status == 1) ? 'status-tick' : (($session_status == 2) ? 'status-cross' : '');
                                $content = ($session_status == 1) ? '✔' : (($session_status == 2) ? '✖' : $i);
                                $saved_date = $computed_sessions[$i]['date_jalali'] ?? ($session_dates['date_'.$i] ?? '');
                                $auto_date = $computed_sessions[$i]['auto_jalali'] ?? $saved_date;
                                $session_ymd = (string)($computed_sessions[$i]['date_ymd'] ?? '');

                                while ($holiday_slot_index < count($holiday_slots) && $session_ymd !== '' && $holiday_slots[$holiday_slot_index]['ymd'] < $session_ymd) {
                                    $render_holiday_slot($holiday_slots[$holiday_slot_index]);
                                    $holiday_slot_index++;
                                }

                                $session_holiday = ($session_ymd !== '' && ghazal_is_holiday($session_ymd, $pdo));
                                $session_held = $session_holiday && ghazal_class_holiday_is_held($class, $session_ymd, $pdo);
                                $holiday_note = '';
                                $holiday_kind = 'official';
                                $holiday_closed = 'تعطیل رسمی';
                                if ($session_holiday) {
                                    $academy_holiday = function_exists('ghazal_holiday_is_academy') && ghazal_holiday_is_academy($session_ymd, $pdo);
                                    $holiday_kind = $academy_holiday ? 'academy' : 'official';
                                    $holiday_closed = $academy_holiday ? 'تعطیل آموزشگاه' : 'تعطیل رسمی';
                                    $status_class .= ' status-holiday-session' . ($academy_holiday ? ' is-academy' : '');
                                    $holiday_label = ghazal_holiday_label($session_ymd, $pdo) ?: $holiday_closed;
                                    $checked = $session_held ? ' checked' : '';
                                    $holiday_note = "<span class='holiday-session-label'>" . htmlspecialchars($session_held ? 'برگزاری در تعطیل' : $holiday_label, ENT_QUOTES, 'UTF-8') . "</span>
                                        <label class='holiday-hold'>
                                            <input type='checkbox' class='holiday-hold-input' data-holiday-ymd='" . htmlspecialchars($session_ymd, ENT_QUOTES, 'UTF-8') . "'{$checked} onchange='saveHolidayHold(this)'>
                                            <span>برگزاری</span>
                                        </label>";
                                }
                                
                                echo "<div class='session-item" . ($session_holiday ? ' is-holiday-session' : '') . ($session_holiday && $holiday_kind === 'academy' ? ' is-academy-holiday' : '') . "'" . ($session_holiday ? " data-holiday-kind='{$holiday_kind}' data-holiday-closed='{$holiday_closed}'" : '') . ">
                                        <div class='session-box {$status_class}' data-num='{$i}' onclick='toggleSession(this)'>{$content}</div>
                                        <input type='text' data-jdp readonly class='date-input regular-date' data-session='{$i}' data-auto-date='".htmlspecialchars($auto_date, ENT_QUOTES, 'UTF-8')."' placeholder='تاریخ' value='".htmlspecialchars($saved_date, ENT_QUOTES, 'UTF-8')."'>
                                        {$holiday_note}
                                      </div>";
                                      
                                if(isset($makeup_sessions['makeup_'.$i])) {
                                    echo "<div class='session-item makeup-item'>
                                            <div class='session-box makeup-box' title='جبرانی جلسه {$i}'>M</div>
                                            <input type='text' data-jdp readonly class='date-input makeup-date' data-num='{$i}' value='".htmlspecialchars($makeup_sessions['makeup_'.$i], ENT_QUOTES, 'UTF-8')."'>
                                          </div>";
                                }
                            }
                            while ($holiday_slot_index < count($holiday_slots)) {
                                $render_holiday_slot($holiday_slots[$holiday_slot_index]);
                                $holiday_slot_index++;
                            }
                        ?>
                    </div>
                </div>
            </div>

            <div class="actions-wrapper">
                <div class="action-row">
                    <div class="action-box">
                        <span>نظرسنجی</span>
                        <input type="checkbox" class="custom-checkbox" onchange="saveEasCheck(this, <?= $class['main_class_id'] ?>, 'poll_status')" <?= (isset($class['poll_status']) && $class['poll_status'] == 1) ? 'checked' : '' ?>>
                    </div>
                    <div class="action-box">
                        <span>ارزیابی</span>
                        <input type="checkbox" class="custom-checkbox" onchange="saveEasCheck(this, <?= $class['main_class_id'] ?>, 'observation_status')" <?= (isset($class['observation_status']) && $class['observation_status'] == 1) ? 'checked' : '' ?>>
                    </div>
                </div>
                <?php
                $sal_sync = $salary_sync_by_class[(int)$class['main_class_id']] ?? null;
                $is_sal_calc = (isset($class['salary_calculated']) && $class['salary_calculated'] == 1) || !empty($sal_sync['calculated']);
                $is_sal_paid = (isset($class['salary_paid']) && $class['salary_paid'] == 1) || !empty($sal_sync['paid']);
                ?>
                <div class="action-row">
                    <div class="action-box"<?= !empty($sal_sync['calculated']) ? ' title="تیک خورده به‌صورت خودکار از پنل حسابداری"' : '' ?>>
                        <span>محاسبه حقوق</span>
                        <input type="checkbox" class="custom-checkbox" onchange="saveEasCheck(this, <?= $class['main_class_id'] ?>, 'salary_calculated')" <?= $is_sal_calc ? 'checked' : '' ?>>
                    </div>
                    <div class="action-box"<?= !empty($sal_sync['paid']) ? ' title="پرداخت‌شده در پنل حسابداری"' : '' ?>>
                        <span>پرداخت حقوق</span>
                        <input type="checkbox" class="custom-checkbox" onchange="saveEasCheck(this, <?= $class['main_class_id'] ?>, 'salary_paid')" <?= $is_sal_paid ? 'checked' : '' ?>>
                    </div>
                </div>
            </div>

            <?php
            $cid_int = (int)$class['main_class_id'];
            $resolved_sup = interviews_find_supervisor($pdo, $class['interviewer_id'] ?? ($class['interviewer_name'] ?? ''));
            $resolved_sup_id = $resolved_sup ? (int)$resolved_sup['id'] : 0;
            $resolved_sup_name = $resolved_sup ? $resolved_sup['name'] : trim((string)($class['interviewer_name'] ?? ''));
            $resolved_time = interviews_normalize_time($class['interview_time'] ?? '');
            if ($resolved_time === '' && !empty($class['interviewer_name'])) {
                $resolved_time = interviews_extract_legacy_time((string)$class['interviewer_name']);
            }
            $has_int = !empty($class['has_interview']);
            $int_done = !empty($class['interview_status']) && (int)$class['interview_status'] === 1;
            ?>
            <div class="interview-box <?= $has_int ? 'is-active' : '' ?>" id="interview-box-<?= $cid_int ?>">
                <div class="interview-head">
                    <label class="interview-toggle-label">
                        <input type="checkbox" class="custom-checkbox js-has-interview" onchange="toggleEasInterview(<?= $cid_int ?>, this)" <?= $has_int ? 'checked' : '' ?>>
                        <span>🎙 مصاحبه (Interview)</span>
                    </label>
                    <span class="interview-collapsed-pill js-int-collapsed-pill" style="<?= $has_int ? 'display:none;' : '' ?>">بدون مصاحبه</span>
                    <label class="interview-done-label js-int-done-wrap" style="<?= $has_int ? '' : 'display:none;' ?>">
                        <span>انجام شد</span>
                        <input type="checkbox" class="custom-checkbox js-interview-status" onchange="saveEasCheck(this, <?= $cid_int ?>, 'interview_status')" <?= $int_done ? 'checked' : '' ?>>
                    </label>
                </div>
                <div class="interview-body">
                    <div>
                        <label class="interview-field-label">👤 شخص مصاحبه‌گیرنده (Interviewer)</label>
                        <?php
                        $cur_sup_label = 'انتخاب سوپروایزر...';
                        if ($resolved_sup) {
                            $cur_sup_label = $resolved_sup['fa_name'] . ' (' . $resolved_sup['name'] . ')';
                        }
                        ?>
                        <div class="eas-custom-dropdown" id="sup-dropdown-<?= $cid_int ?>">
                            <button type="button" class="eas-dropdown-toggle" onclick="toggleEasSupDropdown(<?= $cid_int ?>, event)">
                                <span class="eas-dropdown-label"><?= htmlspecialchars($cur_sup_label) ?></span>
                                <svg class="eas-dropdown-chevron" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd"/></svg>
                            </button>
                            <div class="eas-dropdown-menu">
                                <div class="eas-dropdown-item <?= ($resolved_sup_id === 0) ? 'is-selected' : '' ?>" onclick="selectEasSupervisor(<?= $cid_int ?>, '', 'انتخاب سوپروایزر...', '')">
                                    <span>انتخاب سوپروایزر...</span>
                                    <?php if ($resolved_sup_id === 0): ?><span class="eas-item-check">✓</span><?php endif; ?>
                                </div>
                                <?php foreach ($interview_supervisors as $sup): 
                                    $is_sel = ($resolved_sup_id === (int)$sup['id']);
                                    $disp_item = $sup['fa_name'] . ' (' . $sup['name'] . ')';
                                ?>
                                    <div class="eas-dropdown-item <?= $is_sel ? 'is-selected' : '' ?>" 
                                         data-id="<?= (int)$sup['id'] ?>"
                                         data-name="<?= htmlspecialchars($sup['name']) ?>"
                                         onclick="selectEasSupervisor(<?= $cid_int ?>, '<?= (int)$sup['id'] ?>', '<?= htmlspecialchars($disp_item, ENT_QUOTES) ?>', '<?= htmlspecialchars($sup['name'], ENT_QUOTES) ?>')">
                                        <span><?= htmlspecialchars($sup['fa_name']) ?> <span class="eas-sup-en">(<?= htmlspecialchars($sup['name']) ?>)</span></span>
                                        <?php if ($is_sel): ?><span class="eas-item-check">✓</span><?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <input type="hidden" class="interview-supervisor-select interview-name-input" 
                                   value="<?= $resolved_sup_id > 0 ? $resolved_sup_id : '' ?>"
                                   data-name="<?= htmlspecialchars($resolved_sup ? $resolved_sup['name'] : '') ?>"
                                   data-display="<?= htmlspecialchars($cur_sup_label) ?>">
                        </div>
                    </div>
                    <div class="interview-datetime-row">
                        <div style="flex: 1.15;">
                            <label class="interview-field-label">📅 تاریخ مصاحبه</label>
                            <input type="text" data-jdp readonly class="eas-input interview-date-input" style="text-align: center; direction: ltr;" placeholder="انتخاب تاریخ..." value="<?= htmlspecialchars($class['interview_date'] ?? '') ?>">
                        </div>
                        <div style="flex: 1;">
                            <label class="interview-field-label">⏰ ساعت مصاحبه</label>
                            <input type="time" class="eas-input interview-time-input" style="text-align: center; direction: ltr;" step="60" value="<?= htmlspecialchars($resolved_time) ?>">
                        </div>
                    </div>
                    <?php
                    $int_sent_for = interviews_normalize_jdate(str_replace('manual:', '', (string)($class['interview_reminder_sent_for'] ?? '')));
                    $int_cur_date = interviews_normalize_jdate($class['interview_date'] ?? '');
                    $int_sms_sent = ($int_sent_for !== '' && $int_cur_date !== '' && $int_sent_for === $int_cur_date);
                    $int_sms_ready = ($has_int && $int_cur_date !== '');
                    ?>
                    <div class="interview-submit-row">
                        <div class="interview-actions-bar">
                            <button type="button" class="interview-submit-btn" onclick="submitEasInterview(<?= $cid_int ?>, this)">
                                💾 ثبت و ذخیره مصاحبه
                            </button>
                            <button type="button"
                                    class="interview-sms-btn <?= $int_sms_sent ? 'is-sent' : '' ?>"
                                    id="int-sms-btn-<?= $cid_int ?>"
                                    data-sent-for="<?= htmlspecialchars($int_sent_for) ?>"
                                    <?= $int_sms_ready ? '' : 'disabled' ?>
                                    onclick="openEasInterviewSmsModal(<?= $cid_int ?>)"
                                    title="<?= $int_sms_ready ? 'ارسال پیامک یادآوری مصاحبه به زبان‌آموزان کلاس' : 'ابتدا تاریخ مصاحبه را ثبت و ذخیره کنید' ?>">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/><path d="M8 10h8"/><path d="M8 14h4"/></svg>
                                <span><?= $int_sms_sent ? 'یادآوری ارسال شد' : 'یادآوری پیامکی' ?></span>
                            </button>
                        </div>
                        <div class="interview-saved-badge" id="int-badge-<?= $cid_int ?>">
                            <?php
                            $disp_badge_name = '';
                            if ($resolved_sup) {
                                $disp_badge_name = $resolved_sup['fa_name'] . ' (' . $resolved_sup['name'] . ')';
                            } elseif ($resolved_sup_name !== '') {
                                $disp_badge_name = $resolved_sup_name;
                            }
                            ?>
                            <?php if ($disp_badge_name !== '' && !empty($class['interview_date'])): ?>
                                ✅ ثبت شده: <strong><?= htmlspecialchars($disp_badge_name) ?></strong> | <?= htmlspecialchars($class['interview_date']) ?><?= $resolved_time !== '' ? ' ساعت ' . htmlspecialchars($resolved_time) : '' ?>
                            <?php else: ?>
                                <span style="color:#64748b;">پس از انتخاب مصاحبه‌گیرنده، تاریخ و ساعت، دکمه ثبت را بزنید</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="text-fields">
                <div class="eas-section-box">
                    <div class="section-title">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                        <span>در انتظار ثبت‌نام</span>
                    </div>
                    <textarea class="eas-textarea pending-text" onblur="saveEasData(<?= $class['main_class_id'] ?>, 'pending_students', this.value)" placeholder="اسامی افراد در صف انتظار..."><?= htmlspecialchars($class['pending_students'] ?? '') ?></textarea>
                </div>
                <div class="eas-section-box">
                    <div class="section-title">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                        <span>یادداشت مدیر</span>
                    </div>
                    <textarea class="eas-textarea admin-note-text" onblur="saveEasData(<?= $class['main_class_id'] ?>, 'admin_note', this.value)" placeholder="نکات مربوط به کلاس..."><?= htmlspecialchars($class['admin_note'] ?? '') ?></textarea>
                </div>
            </div>
        </div>
        <?php endforeach;
        if (!empty($eas_redundant_date_classes)) {
            try {
                $eas_redundant_date_classes = array_values(array_unique($eas_redundant_date_classes));
                $place = implode(',', array_fill(0, count($eas_redundant_date_classes), '?'));
                $pdo->prepare("UPDATE eas_management SET session_dates_json = NULL WHERE class_id IN ($place)")
                    ->execute($eas_redundant_date_classes);
            } catch (Throwable $e) {
                error_log('eas redundant session dates: ' . $e->getMessage());
            }
        }
        ?>
    </div>
</div>

<div class="eas-save-toast" id="easSaveToast"></div>

<style id="eas-int-sms-css">
.interview-actions-bar{display:flex;flex-wrap:wrap;align-items:center;gap:8px;width:100%;}
.interview-actions-bar .interview-submit-btn{flex:1 1 155px;}
.interview-sms-btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:38px;padding:8px 13px;border-radius:11px;border:1px solid rgba(245,158,11,0.42);background:linear-gradient(135deg,rgba(245,158,11,0.18),rgba(217,119,6,0.12));color:#fde68a;font-size:0.8rem;font-weight:700;font-family:inherit;cursor:pointer;white-space:nowrap;box-shadow:inset 0 1px 0 rgba(255,255,255,0.09);transition:transform 130ms cubic-bezier(0.23,1,0.32,1),background-color 150ms ease,border-color 150ms ease,color 150ms ease,opacity 150ms ease;touch-action:manipulation;}
.interview-sms-btn:active:not(:disabled){transform:scale(0.97);}
.interview-sms-btn:disabled{opacity:0.42;cursor:not-allowed;filter:grayscale(0.4);}
.interview-sms-btn.is-sent{border-color:rgba(16,185,129,0.46);background:rgba(16,185,129,0.14);color:#6ee7b7;}
@media (hover:hover) and (pointer:fine){
  .interview-sms-btn:hover:not(:disabled){border-color:rgba(251,191,36,0.7);background:rgba(245,158,11,0.26);color:#fef3c7;}
  .interview-sms-btn.is-sent:hover:not(:disabled){border-color:rgba(52,211,153,0.7);background:rgba(16,185,129,0.22);}
}
.eas-sms-bg{position:fixed;inset:0;z-index:10050;background:rgba(2,6,23,0.74);backdrop-filter:blur(7px);-webkit-backdrop-filter:blur(7px);display:flex;align-items:center;justify-content:center;padding:16px;direction:rtl;opacity:0;visibility:hidden;pointer-events:none;transition:opacity 200ms cubic-bezier(0.23,1,0.32,1),visibility 0s linear 200ms;}
.eas-sms-bg.is-open{opacity:1;visibility:visible;pointer-events:auto;transition:opacity 200ms cubic-bezier(0.23,1,0.32,1),visibility 0s;}
.eas-sms-modal{width:100%;max-width:480px;background:#0f172a;border:1px solid rgba(255,255,255,0.14);box-shadow:0 24px 64px rgba(0,0,0,0.68),inset 0 1px 0 rgba(255,255,255,0.09);border-radius:20px;padding:20px;color:#f8fafc;transform:scale(0.95);opacity:0;transition:transform 200ms cubic-bezier(0.23,1,0.32,1),opacity 200ms cubic-bezier(0.23,1,0.32,1);max-height:88dvh;overflow-y:auto;}
.eas-sms-bg.is-open .eas-sms-modal{transform:scale(1);opacity:1;}
.eas-sms-head{display:flex;align-items:flex-start;justify-content:space-between;gap:10px;margin-bottom:14px;}
.eas-sms-head h3{margin:0;font-size:1.02rem;font-weight:800;display:flex;align-items:center;gap:8px;color:#f8fafc;}
.eas-sms-head p{margin:4px 0 0;font-size:0.8rem;color:#94a3b8;}
.eas-sms-x{width:34px;height:34px;border-radius:10px;border:1px solid rgba(255,255,255,0.12);background:rgba(255,255,255,0.06);color:#e2e8f0;cursor:pointer;font-size:0.9rem;}
.eas-sms-stats{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:12px;font-variant-numeric:tabular-nums;}
.eas-sms-stat{background:#0b0f19;border:1px solid rgba(255,255,255,0.09);border-radius:12px;padding:10px 12px;}
.eas-sms-stat small{display:block;font-size:0.74rem;color:#94a3b8;margin-bottom:3px;}
.eas-sms-stat strong{font-size:0.9rem;color:#f8fafc;font-weight:800;}
.eas-sms-preview{background:#0b0f19;border:1px solid rgba(255,255,255,0.11);border-radius:13px;padding:12px 14px;font-size:0.83rem;line-height:1.85;color:#cbd5e1;white-space:pre-line;margin-bottom:12px;}
.eas-sms-warn{background:rgba(245,158,11,0.12);border:1px solid rgba(245,158,11,0.34);color:#fde68a;border-radius:11px;padding:9px 12px;font-size:0.78rem;line-height:1.65;margin-bottom:12px;}
.eas-sms-foot{display:flex;align-items:center;justify-content:flex-end;gap:8px;margin-top:14px;}
.eas-sms-btn-cancel{min-height:42px;padding:0 16px;border-radius:11px;border:1px solid rgba(255,255,255,0.14);background:rgba(255,255,255,0.06);color:#cbd5e1;font-weight:700;font-size:0.84rem;cursor:pointer;font-family:inherit;transition:transform 130ms cubic-bezier(0.23,1,0.32,1);}
.eas-sms-btn-send{min-height:42px;padding:0 18px;border-radius:11px;border:0;background:linear-gradient(135deg,#e11d48,#be123c);color:#ffffff;font-weight:800;font-size:0.85rem;cursor:pointer;font-family:inherit;box-shadow:0 8px 20px rgba(225,29,72,0.32);transition:transform 130ms cubic-bezier(0.23,1,0.32,1),opacity 150ms ease;}
.eas-sms-btn-cancel:active,.eas-sms-btn-send:active:not(:disabled){transform:scale(0.97);}
.eas-sms-btn-send:disabled{opacity:0.55;cursor:not-allowed;}
@media (max-width:520px){
  .eas-sms-foot{display:grid;grid-template-columns:1fr 1fr;}
  .interview-actions-bar{flex-direction:column;align-items:stretch;}
  .interview-sms-btn{width:100%;min-height:42px;}
}
@media (prefers-reduced-motion:reduce){
  .interview-sms-btn,.eas-sms-bg,.eas-sms-modal,.eas-sms-btn-cancel,.eas-sms-btn-send{transition-duration:0.01ms!important;}
}
</style>

<div class="eas-sms-bg" id="easSmsModal" role="dialog" aria-modal="true" aria-labelledby="easSmsTitle" inert>
    <div class="eas-sms-modal">
        <div class="eas-sms-head">
            <div>
                <h3 id="easSmsTitle">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#fbbf24" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/><path d="M8 10h8"/><path d="M8 14h4"/></svg>
                    <span>ارسال پیامک یادآوری مصاحبه</span>
                </h3>
                <p id="easSmsSub">در حال بارگذاری اطلاعات کلاس...</p>
            </div>
            <button type="button" class="eas-sms-x" onclick="closeEasInterviewSmsModal()" aria-label="بستن">✕</button>
        </div>
        <div id="easSmsBody"></div>
        <div class="eas-sms-foot">
            <button type="button" class="eas-sms-btn-cancel" onclick="closeEasInterviewSmsModal()">انصراف</button>
            <button type="button" class="eas-sms-btn-send" id="easSmsConfirmBtn" disabled onclick="confirmSendEasInterviewSms()">ارسال پیامک</button>
        </div>
    </div>
</div>

<div class="modal fade" id="zoomModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">جزئیات جلسات</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="zoomModalBody">
            </div>
        </div>
    </div>
</div>

<script src="../../assets/js/jalalidatepicker.min.js"></script>
<script>
    if (window.jalaliDatepicker) {
        jalaliDatepicker.startWatch({ minDate: "attr", maxDate: "attr", time: false });
    }

    document.addEventListener("jdp:change", function (e) {
        const inp = e.target;
        const classId = inp.closest('.eas-card') ? inp.closest('.eas-card').getAttribute('data-classid') : currentZoomClassId;
        if(!classId) return;

        if (inp.classList.contains('regular-date')) {
            saveDateUI(classId, inp);
        } else if (inp.classList.contains('makeup-date')) {
            saveMakeupUI(classId);
        } else if (inp.classList.contains('interview-date-input')) {
            // Saved explicitly when clicking the Submit button
        }
    });

    function updateLiveClock() {
        const now = new Date();
        let hours = now.getHours().toString().padStart(2, '0');
        let minutes = now.getMinutes().toString().padStart(2, '0');
        const persianDate = now.toLocaleDateString('fa-IR', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' });
        document.getElementById('liveTime').innerHTML = `${hours}<span>:</span>${minutes}`;
        document.getElementById('liveDate').innerText = persianDate;
    }
    setInterval(updateLiveClock, 1000);
    updateLiveClock();

    function openStudentProfile(id) {
        id = parseInt(id, 10);
        if (!id) return;
        window.location.href = 'students-info-view.php?id=' + id;
    }

    function openTeacherProfile(id) {
        id = parseInt(id, 10);
        if (!id) return;
        window.location.href = 'teachers-info-view.php?id=' + id;
    }

    let easToastTimer = null;
    function showEasToast(text, isError) {
        const el = document.getElementById('easSaveToast');
        if (!el) return;
        el.textContent = text;
        el.className = 'eas-save-toast show ' + (isError ? 'err' : 'ok');
        clearTimeout(easToastTimer);
        easToastTimer = setTimeout(() => { el.classList.remove('show'); }, 2200);
    }

    function toggleEasSupDropdown(classId, e) {
        if (e) { e.preventDefault(); e.stopPropagation(); }
        const dropdown = document.getElementById('sup-dropdown-' + classId);
        if (!dropdown) return;
        const wasOpen = dropdown.classList.contains('is-open');
        document.querySelectorAll('.eas-custom-dropdown.is-open').forEach(d => {
            if (d !== dropdown) d.classList.remove('is-open');
        });
        dropdown.classList.toggle('is-open', !wasOpen);
    }

    function selectEasSupervisor(classId, supId, displayLabel, supName) {
        const dropdown = document.getElementById('sup-dropdown-' + classId);
        if (!dropdown) return;
        const labelEl = dropdown.querySelector('.eas-dropdown-label');
        const hiddenInp = dropdown.querySelector('.interview-supervisor-select');
        if (labelEl) labelEl.textContent = displayLabel;
        if (hiddenInp) {
            hiddenInp.value = supId;
            hiddenInp.setAttribute('data-name', supName);
            hiddenInp.setAttribute('data-display', displayLabel);
        }
        dropdown.querySelectorAll('.eas-dropdown-item').forEach(item => {
            item.classList.remove('is-selected');
            const check = item.querySelector('.eas-item-check');
            if (check) check.remove();
            if ((!supId && !item.getAttribute('data-id')) || (supId && item.getAttribute('data-id') === String(supId))) {
                item.classList.add('is-selected');
                item.insertAdjacentHTML('beforeend', '<span class="eas-item-check">✓</span>');
            }
        });
        dropdown.classList.remove('is-open');
    }

    document.addEventListener('click', function(e) {
        if (!e.target.closest('.eas-custom-dropdown')) {
            document.querySelectorAll('.eas-custom-dropdown.is-open').forEach(d => d.classList.remove('is-open'));
        }
    });

    function toggleEasInterview(classId, checkbox) {
        const box = document.getElementById('interview-box-' + classId);
        if (!box) return;
        const enabled = checkbox.checked ? 1 : 0;
        const pill = box.querySelector('.js-int-collapsed-pill');
        const doneWrap = box.querySelector('.js-int-done-wrap');
        if (enabled) {
            box.classList.add('is-active');
            if (pill) pill.style.display = 'none';
            if (doneWrap) doneWrap.style.display = '';
        } else {
            box.classList.remove('is-active');
            if (pill) pill.style.display = '';
            if (doneWrap) doneWrap.style.display = 'none';
        }
        let fd = new FormData();
        fd.append('action', 'save_eas_interview');
        fd.append('class_id', classId);
        fd.append('has_interview', enabled);
        fd.append('toggle_only', 1);
        fetch('ajax_interviews.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                if (res && res.success) {
                    if (!enabled) {
                        selectEasSupervisor(classId, '', 'انتخاب سوپروایزر...', '');
                        box.querySelector('.interview-date-input').value = '';
                        box.querySelector('.interview-time-input').value = '';
                        const doneChk = box.querySelector('.js-interview-status');
                        if (doneChk) doneChk.checked = false;
                        const badge = document.getElementById('int-badge-' + classId);
                        if (badge) badge.innerHTML = '<span style="color:#64748b;">پس از انتخاب مصاحبه‌گیرنده، تاریخ و ساعت، دکمه ثبت را بزنید</span>';
                        const smsBtn = document.getElementById('int-sms-btn-' + classId);
                        if (smsBtn) {
                            smsBtn.disabled = true;
                            smsBtn.title = 'ابتدا تاریخ مصاحبه را ثبت و ذخیره کنید';
                            setEasSmsBtnSent(smsBtn, false);
                        }
                    }
                    showEasToast(enabled ? '✓ بخش مصاحبه فعال شد' : '✓ مصاحبه برای این کلاس غیرفعال شد', false);
                    return;
                }
                checkbox.checked = !enabled;
                toggleEasInterviewView(box, checkbox.checked);
                showEasToast((res && res.message) ? res.message : 'تغییر وضعیت مصاحبه ذخیره نشد', true);
            })
            .catch(() => {
                checkbox.checked = !enabled;
                toggleEasInterviewView(box, checkbox.checked);
                showEasToast('تغییر وضعیت مصاحبه ذخیره نشد', true);
            });
    }

    function toggleEasInterviewView(box, enabled) {
        const pill = box.querySelector('.js-int-collapsed-pill');
        const doneWrap = box.querySelector('.js-int-done-wrap');
        if (enabled) {
            box.classList.add('is-active');
            if (pill) pill.style.display = 'none';
            if (doneWrap) doneWrap.style.display = '';
        } else {
            box.classList.remove('is-active');
            if (pill) pill.style.display = '';
            if (doneWrap) doneWrap.style.display = 'none';
        }
    }

    function submitEasInterview(classId, btn) {
        const box = document.getElementById('interview-box-' + classId);
        if (!box) return;
        const supSel = box.querySelector('.interview-supervisor-select');
        const dateInp = box.querySelector('.interview-date-input');
        const timeInp = box.querySelector('.interview-time-input');
        const doneChk = box.querySelector('.js-interview-status');
        const badge = document.getElementById('int-badge-' + classId);

        const interviewerId = supSel ? supSel.value : '';
        const interviewDate = dateInp ? dateInp.value.trim() : '';
        const interviewTime = timeInp ? timeInp.value.trim() : '';
        const interviewStatus = (doneChk && doneChk.checked) ? 1 : 0;

        if (!interviewerId) {
            showEasToast('لطفاً شخص مصاحبه‌گیرنده را انتخاب کنید', true);
            return;
        }
        if (!interviewDate) {
            showEasToast('لطفاً تاریخ مصاحبه را انتخاب کنید', true);
            return;
        }
        if (!interviewTime) {
            showEasToast('لطفاً ساعت مصاحبه را وارد کنید', true);
            return;
        }

        const origHtml = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '⏳ در حال ثبت...';

        let fd = new FormData();
        fd.append('action', 'save_eas_interview');
        fd.append('class_id', classId);
        fd.append('has_interview', 1);
        fd.append('interviewer_id', interviewerId);
        fd.append('interview_date', interviewDate);
        fd.append('interview_time', interviewTime);
        fd.append('interview_status', interviewStatus);

        fetch('ajax_interviews.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                btn.disabled = false;
                btn.innerHTML = origHtml;
                if (res && res.success) {
                    showEasToast('✓ ' + (res.message || 'مصاحبه ثبت شد'), false);
                    if (badge && res.data) {
                        const dispName = (res.data.interviewer_fa_name && res.data.interviewer_name) ? (res.data.interviewer_fa_name + ' (' + res.data.interviewer_name + ')') : (res.data.interviewer_fa_name || res.data.interviewer_name);
                        badge.innerHTML = '✅ ثبت شده: <strong>' + dispName + '</strong> | ' + res.data.interview_date + (res.data.interview_time ? ' ساعت ' + res.data.interview_time : '');
                        const smsBtn = document.getElementById('int-sms-btn-' + classId);
                        if (smsBtn && res.data.interview_date) {
                            smsBtn.disabled = false;
                            smsBtn.title = 'ارسال پیامک یادآوری مصاحبه به زبان‌آموزان کلاس';
                            setEasSmsBtnSent(smsBtn, smsBtn.dataset.sentFor === res.data.interview_date);
                        }
                    }
                } else {
                    showEasToast((res && res.message) ? res.message : 'خطا در ثبت مصاحبه', true);
                }
            })
            .catch(() => {
                btn.disabled = false;
                btn.innerHTML = origHtml;
                showEasToast('خطا در ارتباط با سرور', true);
            });
    }

    let easSmsClassId = 0;
    let easSmsRequest = 0;
    let easSmsSending = false;
    let easSmsPreview = null;

    function setEasSmsBtnSent(btn, sent) {
        btn.classList.toggle('is-sent', sent);
        const sp = btn.querySelector('span');
        if (sp) sp.textContent = sent ? 'یادآوری ارسال شد' : 'یادآوری پیامکی';
    }

    function openEasInterviewSmsModal(classId) {
        if (easSmsSending) return;
        const ov = document.getElementById('easSmsModal');
        const sub = document.getElementById('easSmsSub');
        const body = document.getElementById('easSmsBody');
        const sendBtn = document.getElementById('easSmsConfirmBtn');
        if (!ov) return;
        easSmsClassId = classId;
        easSmsPreview = null;
        const reqId = ++easSmsRequest;
        sub.textContent = 'در حال بررسی لیست زبان‌آموزان...';
        body.innerHTML = '<div style="padding:18px;text-align:center;color:#94a3b8;font-size:0.85rem;">در حال دریافت اطلاعات...</div>';
        sendBtn.disabled = true;
        sendBtn.textContent = 'ارسال پیامک';
        ov.inert = false;
        ov.classList.add('is-open');
        ov.querySelector('.eas-sms-btn-cancel').focus();

        const fd = new FormData();
        fd.append('action', 'preview_interview_sms');
        fd.append('class_id', classId);
        fetch('ajax_interviews.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                if (reqId !== easSmsRequest) return;
                if (!res || !res.success) {
                    sub.textContent = 'امکان ارسال وجود ندارد';
                    body.innerHTML = '<div class="eas-sms-warn">' + escapeHtmlEas((res && res.message) ? res.message : 'خطا در دریافت اطلاعات کلاس') + '</div>';
                    return;
                }
                const readyCnt = (res.students_ready || []).length;
                const miss = res.students_missing_phone || [];
                sub.innerHTML = 'کلاس <strong>' + escapeHtmlEas(res.class_title) + '</strong>';
                let html = '<div class="eas-sms-stats">'
                    + '<div class="eas-sms-stat"><small>تاریخ و ساعت مصاحبه</small><strong><bdi dir="ltr">' + escapeHtmlEas(res.interview_date) + ' · ' + escapeHtmlEas(res.interview_time) + '</bdi></strong></div>'
                    + '<div class="eas-sms-stat"><small>گیرندگان معتبر (زبان‌آموزان)</small><strong style="color:#6ee7b7;">' + readyCnt + ' نفر</strong></div>'
                    + '</div>';
                if (res.already_sent) {
                    html += '<div class="eas-sms-warn">⚠️ برای این تاریخ قبلاً پیامک یادآوری ارسال شده است. در صورت نیاز می‌توانید مجدداً ارسال کنید.</div>';
                }
                if (miss.length > 0) {
                    html += '<div class="eas-sms-warn">شماره موبایل ثبت‌نشده (' + miss.length + ' نفر): ' + escapeHtmlEas(miss.join('، ')) + '</div>';
                }
                html += '<div class="eas-sms-preview">' + escapeHtmlEas(res.preview_text || '') + '</div>';
                if (readyCnt === 0) {
                    html = '<div class="eas-sms-warn">هیچ زبان‌آموزی با شماره موبایل معتبر در این کلاس ثبت نشده است.</div>' + html;
                }
                body.innerHTML = html;
                if (readyCnt > 0) {
                    easSmsPreview = { date: res.interview_date, time: res.interview_time };
                    sendBtn.disabled = false;
                    sendBtn.textContent = 'ارسال پیامک به ' + readyCnt + ' زبان‌آموز';
                }
            })
            .catch(() => {
                if (reqId !== easSmsRequest) return;
                sub.textContent = 'خطا در ارتباط';
                body.innerHTML = '<div class="eas-sms-warn">خطا در ارتباط با سرور. لطفاً دوباره تلاش کنید.</div>';
            });
    }

    function closeEasInterviewSmsModal() {
        const ov = document.getElementById('easSmsModal');
        if (!ov || !ov.classList.contains('is-open') || easSmsSending) return;
        const cardBtn = document.getElementById('int-sms-btn-' + easSmsClassId);
        easSmsRequest++;
        easSmsClassId = 0;
        easSmsPreview = null;
        document.getElementById('easSmsConfirmBtn').disabled = true;
        ov.classList.remove('is-open');
        ov.inert = true;
        if (cardBtn) cardBtn.focus();
    }

    function confirmSendEasInterviewSms() {
        if (!easSmsClassId || !easSmsPreview || easSmsSending) return;
        const classId = easSmsClassId;
        easSmsSending = true;
        const sendBtn = document.getElementById('easSmsConfirmBtn');
        sendBtn.disabled = true;
        sendBtn.textContent = 'در حال ارسال...';
        const fd = new FormData();
        fd.append('action', 'send_interview_sms');
        fd.append('class_id', classId);
        fd.append('interview_date', easSmsPreview.date);
        fd.append('interview_time', easSmsPreview.time);
        fetch('ajax_interviews.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                easSmsSending = false;
                closeEasInterviewSmsModal();
                if (res && res.success) {
                    showEasToast('✓ ' + (res.message || 'پیامک یادآوری ارسال شد'), false);
                    const cardBtn = document.getElementById('int-sms-btn-' + classId);
                    if (cardBtn) {
                        cardBtn.dataset.sentFor = res.sent_for || '';
                        setEasSmsBtnSent(cardBtn, true);
                    }
                } else {
                    showEasToast((res && res.message) ? res.message : 'ارسال پیامک ناموفق بود', true);
                }
            })
            .catch(() => {
                easSmsSending = false;
                closeEasInterviewSmsModal();
                showEasToast('پاسخ سرور دریافت نشد. پیش از ارسال دوباره، وضعیت پیامک را بررسی کنید.', true);
            });
    }

    function escapeHtmlEas(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    document.addEventListener('keydown', function(ev) {
        if (ev.key === 'Escape') closeEasInterviewSmsModal();
    });
    document.getElementById('easSmsModal')?.addEventListener('click', function(ev) {
        if (ev.target === this) closeEasInterviewSmsModal();
    });

    function saveEasCheck(el, classId, field) {
        const next = el.checked ? 1 : 0;
        saveEasData(classId, field, next).then(ok => {
            if (!ok) el.checked = !el.checked;
        });
    }

    function saveEasData(classId, field, value) {
        let formData = new FormData();
        formData.append('class_id', classId);
        formData.append('field', field);
        formData.append('value', value);

        return fetch('ajax_eas_update.php', { method: 'POST', body: formData })
            .then(r => {
                if (!r.ok) throw new Error('HTTP ' + r.status);
                return r.json();
            })
            .then(data => {
                if (!data || !data.success) {
                    showEasToast((data && data.message) ? data.message : 'ذخیره انجام نشد', true);
                    return false;
                }
                showEasToast('✓ تغییرات ذخیره شد', false);
                if (data.new_dates) {
                    const grid = document.getElementById('grid-' + classId);
                    if (grid) {
                        const inputs = grid.querySelectorAll('.regular-date');
                        Object.keys(data.new_dates).forEach(num => {
                            const idx = parseInt(num, 10) - 1;
                            if (inputs[idx]) {
                                inputs[idx].value = data.new_dates[num];
                            }
                        });
                    }
                }
                return true;
            })
            .catch(() => {
                showEasToast('خطا در ذخیره‌سازی تغییرات', true);
                return false;
            });
    }

    let currentTimeFilterVal = 'all';

    function selectTimeFilter(el) {
        document.querySelectorAll('.time-chip').forEach(c => c.classList.remove('active'));
        el.classList.add('active');
        currentTimeFilterVal = el.getAttribute('data-time');
        filterCards();
    }

    function toEnglishDigits(str) {
        return String(str || '').replace(/[۰-۹]/g, function (d) {
            return '۰۱۲۳۴۵۶۷۸۹'.indexOf(d);
        }).replace(/[٠-٩]/g, function (d) {
            return '٠١٢٣٤٥٦٧٨٩'.indexOf(d);
        });
    }

    function parseTimeStr(timeStr) {
        if (!timeStr || timeStr === 'تنظیم نشده') return 9999;
        const s = toEnglishDigits(timeStr);
        const match = s.match(/(\d{1,2})(?::(\d{1,2}))?/);
        if (!match) return 9999;
        const h = parseInt(match[1], 10);
        const m = match[2] ? parseInt(match[2], 10) : 0;
        if (h > 23 || m > 59) return 9999;
        return h * 60 + m;
    }

    function tehranDayOfWeek() {
        const wd = new Intl.DateTimeFormat('en-US', { timeZone: 'Asia/Tehran', weekday: 'short' }).format(new Date());
        return { Sun: 0, Mon: 1, Tue: 2, Wed: 3, Thu: 4, Fri: 5, Sat: 6 }[wd] ?? new Date().getDay();
    }

    function filterCards() {
        const teacherFilter = document.getElementById('teacherFilter').value;
        const dayFilter = document.getElementById('dayFilter').value;
        const typeFilter = document.getElementById('typeFilter').value;
        const searchQuery = (document.getElementById('easSearchInput')?.value || '').trim().toLowerCase();
        const cardsContainer = document.getElementById('cardsContainer');
        const cards = Array.from(document.querySelectorAll('.eas-card'));
        
        const dayOfWeek = tehranDayOfWeek();

        let visibleCards = [];

        cards.forEach(card => {
            const cardTeacher = card.getAttribute('data-teacher');
            const cardDay = card.getAttribute('data-day');
            const cardTimeStr = card.getAttribute('data-time');
            const cardType = (card.getAttribute('data-classtype') || 'offline').toLowerCase();
            const cardSearch = (card.getAttribute('data-search') || '').toLowerCase();
            const cardMinutes = parseTimeStr(cardTimeStr);
            
            const matchTeacher = (teacherFilter === 'all' || cardTeacher === teacherFilter);
            const matchSearch = (searchQuery === '' || cardSearch.includes(searchQuery));
            
            const weekdays = (card.getAttribute('data-weekdays') || '').split(',').filter(Boolean).map(Number);
            let matchDay = false;
            if (dayFilter === 'all') {
                matchDay = true;
            } else if (dayFilter === 'today') {
                matchDay = weekdays.indexOf(dayOfWeek) !== -1;
            } else if (dayFilter === 'private') {
                matchDay = (cardType === 'private' || cardDay === 'private');
            } else if (dayFilter === 'even') {
                matchDay = weekdays.some(d => d === 6 || d === 1 || d === 3);
            } else if (dayFilter === 'odd') {
                matchDay = weekdays.some(d => d === 0 || d === 2 || d === 4);
            } else {
                matchDay = (cardDay === dayFilter);
            }

            let matchTime = true;
            if (currentTimeFilterVal !== 'all') {
                const filterMinutes = parseInt(currentTimeFilterVal, 10) * 60;
                matchTime = (cardMinutes >= filterMinutes && cardMinutes < 9999);
            }

            const normalizedType = (typeFilter === 'offline' && cardType === '') ? 'offline' : cardType;
            const matchType = (typeFilter === 'all' || normalizedType === typeFilter);

            if (matchTeacher && matchDay && matchTime && matchType && matchSearch) {
                card.style.display = 'flex';
                visibleCards.push({el: card, time: cardMinutes});
            } else {
                card.style.display = 'none';
            }
        });

        if(currentTimeFilterVal !== 'all') {
            visibleCards.sort((a, b) => a.time - b.time);
            visibleCards.forEach(item => cardsContainer.appendChild(item.el));
        }

        const countEl = document.getElementById('easVisibleCount');
        if (countEl) countEl.textContent = `نمایش ${visibleCards.length} کلاس`;
        const emptyEl = document.getElementById('easEmptyState');
        if (emptyEl) emptyEl.style.display = visibleCards.length === 0 ? 'block' : 'none';
    }

    function loadXlsx() {
        return new Promise(function (resolve, reject) {
            if (window.XLSX) {
                resolve(window.XLSX);
                return;
            }
            var s = document.createElement('script');
            s.src = '../../assets/js/xlsx.full.min.js';
            s.onload = function () { window.XLSX ? resolve(window.XLSX) : reject(new Error('xlsx')); };
            s.onerror = function () { reject(new Error('xlsx')); };
            document.head.appendChild(s);
        });
    }

    async function exportToExcel() {
        var btn = document.querySelector('.export-excel-btn');
        if (btn) {
            btn.disabled = true;
        }
        try {
            await loadXlsx();
        let exportData = [];
        
        document.querySelectorAll('.eas-card').forEach(card => {
            if (card.style.display === 'none') return;
            
            const className = card.querySelector('.class-info h2').childNodes[0].nodeValue.trim();
            const typeBadge = card.querySelector('.type-badge.type-online, .type-badge.type-inperson, .type-badge.type-private');
            const classType = typeBadge ? typeBadge.innerText.trim() : '';
            const teacher = card.getAttribute('data-teacher');
            const time = card.getAttribute('data-time');
            const dayStr = card.querySelector('.day-badge').innerText.trim();
            
            let studentsArr = [];
            card.querySelectorAll('.student-badge').forEach(badge => {
                const clone = badge.cloneNode(true);
                clone.querySelectorAll('.eas-unpaid-flag').forEach(flag => flag.remove());
                let text = clone.innerText.trim();
                if(text !== 'ثبت نشده') studentsArr.push(text);
            });
            const studentsStr = studentsArr.length > 0 ? studentsArr.join('، ') : 'بدون زبان‌آموز';

            const actionBoxes = card.querySelectorAll('.action-box');
            const pollStatus = (actionBoxes[0] && actionBoxes[0].querySelector('.custom-checkbox').checked) ? 'انجام شده' : 'خیر';
            const obsStatus = (actionBoxes[1] && actionBoxes[1].querySelector('.custom-checkbox').checked) ? 'انجام شده' : 'خیر';
            const calcStatus = (actionBoxes[2] && actionBoxes[2].querySelector('.custom-checkbox').checked) ? 'انجام شده' : 'خیر';
            const paidStatus = (actionBoxes[3] && actionBoxes[3].querySelector('.custom-checkbox').checked) ? 'انجام شده' : 'خیر';

            const intBox = card.querySelector('.interview-box');
            const hasIntChk = intBox.querySelector('.js-has-interview');
            const doneChk = intBox.querySelector('.js-interview-status');
            const intStatus = (!hasIntChk || !hasIntChk.checked) ? 'ندارد' : ((doneChk && doneChk.checked) ? 'انجام شده' : 'در انتظار');
            const intDateVal = card.querySelector('.interview-date-input')?.value.trim() || '';
            const intTimeVal = card.querySelector('.interview-time-input')?.value.trim() || '';
            const intDate = (!hasIntChk || !hasIntChk.checked) ? '-' : (intDateVal + (intTimeVal ? ' ' + intTimeVal : ''));
            const supSel = card.querySelector('.interview-supervisor-select');
            const intName = (!hasIntChk || !hasIntChk.checked) ? '-' : (supSel ? (supSel.getAttribute('data-display') || supSel.getAttribute('data-name') || supSel.value || '') : '');

            const pendingStudents = card.querySelector('.pending-text').value.trim();
            const adminNote = card.querySelector('.admin-note-text').value.trim();

            let rowData = {
                "نام کلاس": className,
                "مدرس": teacher,
                "روز برگزاری": dayStr,
                "ساعت": time,
                "نوع کلاس": classType,
                "محاسبه حقوق": calcStatus,
                "پرداخت حقوق": paidStatus,
                "وضعیت نظرسنجی": pollStatus,
                "وضعیت ارزیابی": obsStatus,
                "وضعیت مصاحبه": intStatus,
                "تاریخ مصاحبه": intDate,
                "مصاحبه‌کننده": intName,
                "زبان‌آموزان فعلی": studentsStr,
                "در انتظار ثبت‌نام": pendingStudents,
                "یادداشت مدیر": adminNote
            };

            for (let i = 1; i <= 13; i++) {
                let sessionBox = card.querySelector(`.session-box[data-num="${i}"]`);
                if (sessionBox) {
                    let status = "ثبت نشده";
                    if (sessionBox.classList.contains('status-tick')) status = "برگزار شد";
                    else if (sessionBox.classList.contains('status-cross')) status = "لغو شد";

                    let dateInput = sessionBox.closest('.session-item').querySelector('.regular-date');
                    let dateVal = dateInput ? dateInput.value.trim() : '';

                    let makeupStr = "";
                    let makeupInput = card.querySelector(`.makeup-date[data-num="${i}"]`);
                    if (makeupInput) {
                        makeupStr = makeupInput.value.trim();
                    }

                    let finalStr = status;
                    if (dateVal) finalStr += ` (${dateVal})`;
                    if (makeupStr) finalStr += ` [جبرانی: ${makeupStr}]`;
                    const sessionItem = sessionBox.closest('.session-item');
                    if (sessionItem && sessionItem.classList.contains('is-holiday-session')) {
                        const hold = sessionItem.querySelector('.holiday-hold-input');
                        const closedLabel = sessionItem.getAttribute('data-holiday-closed') || 'تعطیل رسمی';
                        finalStr += (hold && hold.checked) ? ' [تعطیل، برگزاری]' : (' [' + closedLabel + ']');
                    }

                    rowData[`جلسه ${i}`] = finalStr;
                }
            }

            const holidayBits = [];
            card.querySelectorAll('.holiday-item').forEach(item => {
                const dateVal = item.querySelector('.holiday-date')?.value.trim() || '';
                const hold = item.querySelector('.holiday-hold-input');
                if (!dateVal) return;
                const closedLabel = item.getAttribute('data-holiday-closed') || 'تعطیل';
                holidayBits.push(dateVal + (hold && hold.checked ? ' برگزاری' : (' ' + closedLabel)));
            });
            if (holidayBits.length) rowData['تعطیلی'] = holidayBits.join('، ');

            exportData.push(rowData);
        });

        if(exportData.length === 0) {
            showEasToast("هیچ کلاسی برای خروجی یافت نشد!", true);
            return;
        }

        const worksheet = XLSX.utils.json_to_sheet(exportData);
        const workbook = XLSX.utils.book_new();
        XLSX.utils.book_append_sheet(workbook, worksheet, "EAS_Classes");
        
        const date = new Date().toLocaleDateString('fa-IR').replace(/\//g, '-');
        XLSX.writeFile(workbook, `Ghazal_EAS_Classes_${date}.xlsx`);
        } catch (err) {
            showEasToast('خروجی اکسل لود نشد. صفحه را تازه کنید و دوباره بزنید.', true);
        } finally {
            if (btn) btn.disabled = false;
        }
    }

    function saveDateUI(classId, changedInput) {
        const grid = document.getElementById('grid-' + classId);
        const inputs = grid.querySelectorAll('.regular-date');
        let datesObj = {};
        inputs.forEach((inp, index) => {
            const sessionNo = inp.getAttribute('data-session') || String(index + 1);
            const value = inp.value.trim();
            const autoDate = (inp.getAttribute('data-auto-date') || '').trim();
            if (value !== '' && value !== autoDate) {
                datesObj['date_' + sessionNo] = value;
            }
        });
        if (changedInput) {
            const sessionNo = changedInput.getAttribute('data-session');
            if (sessionNo) datesObj['date_' + sessionNo] = changedInput.value.trim();
        }
        const previous = changedInput ? (changedInput.getAttribute('data-prev-date') || changedInput.getAttribute('data-auto-date') || '') : '';
        saveEasData(classId, 'session_dates_json', JSON.stringify(datesObj)).then(ok => {
            if (!ok && changedInput) {
                changedInput.value = previous;
                return;
            }
            if (changedInput) changedInput.setAttribute('data-prev-date', changedInput.value.trim());
        });
    }

    function saveMakeupUI(classId) {
        const grid = document.getElementById('grid-' + classId);
        const inputs = grid.querySelectorAll('.makeup-date');
        let obj = {};
        inputs.forEach(inp => {
            if(inp.value.trim() !== '') obj['makeup_' + inp.getAttribute('data-num')] = inp.value;
        });
        saveEasData(classId, 'makeup_sessions_json', JSON.stringify(obj));
    }

    function holidayHoldMap(card) {
        const map = {};
        card.querySelectorAll('.holiday-hold-input').forEach(inp => {
            const ymd = inp.getAttribute('data-holiday-ymd') || '';
            if (ymd && inp.checked) map[ymd] = 1;
        });
        return map;
    }

    function holidayHoldCard(inp) {
        const direct = inp.closest('.eas-card');
        if (direct) return direct;
        const placeholder = document.getElementById('placeholder-' + currentZoomClassId);
        return placeholder ? placeholder.closest('.eas-card') : null;
    }

    function saveHolidayHold(inp) {
        const card = holidayHoldCard(inp);
        if (!card) return;
        const classId = card.getAttribute('data-classid');
        const ymd = inp.getAttribute('data-holiday-ymd') || '';
        const previous = !inp.checked;
        const grid = document.getElementById('grid-' + classId) || card;
        const map = {};
        grid.querySelectorAll('.holiday-hold-input').forEach(item => {
            const key = item.getAttribute('data-holiday-ymd') || '';
            if (key && item.checked) map[key] = 1;
        });
        saveEasData(classId, 'holiday_holds_json', JSON.stringify(map)).then(ok => {
            if (!ok) {
                inp.checked = previous;
                return;
            }
            grid.querySelectorAll('.holiday-hold-input').forEach(other => {
                if ((other.getAttribute('data-holiday-ymd') || '') !== ymd) return;
                other.checked = inp.checked;
                const item = other.closest('.holiday-item');
                if (item) {
                    item.classList.toggle('is-held', other.checked);
                    const box = item.querySelector('.session-box');
                    const closed = item.getAttribute('data-holiday-kind') === 'academy' ? 'آموزشگاه' : 'تعطیل';
                    if (box) box.textContent = other.checked ? 'برگزاری' : closed;
                }
                const sessionItem = other.closest('.session-item');
                const label = sessionItem ? sessionItem.querySelector('.holiday-session-label') : null;
                if (label) label.textContent = other.checked ? 'برگزاری در تعطیل' : (sessionItem.getAttribute('data-holiday-closed') || 'تعطیل رسمی');
            });
        });
    }

    function toggleSession(el) {
        const num = el.getAttribute('data-num');
        const card = el.closest('.eas-card') || document.getElementById('placeholder-' + currentZoomClassId).closest('.eas-card');
        const classId = card.getAttribute('data-classid');
        const prevHtml = el.innerHTML;
        const prevTick = el.classList.contains('status-tick');
        const prevCross = el.classList.contains('status-cross');
        let newValue = 0;
        let addedMakeup = null;
        let removedMakeup = null;

        if (el.classList.contains('status-tick')) {
            el.classList.remove('status-tick');
            el.classList.add('status-cross');
            el.innerHTML = '✖';
            newValue = 2;

            const nextEl = el.closest('.session-item').nextElementSibling;
            if (!(nextEl && nextEl.classList.contains('makeup-item'))) {
                let makeupBox = `
                <div class="session-item makeup-item">
                    <div class="session-box makeup-box" title="جبرانی جلسه ${num}">M</div>
                    <input type="text" data-jdp readonly class="date-input makeup-date" data-num="${num}" placeholder="تاریخ">
                </div>`;
                el.closest('.session-item').insertAdjacentHTML('afterend', makeupBox);
                addedMakeup = el.closest('.session-item').nextElementSibling;
                if (window.jalaliDatepicker) jalaliDatepicker.startWatch();
            }
        }
        else if (el.classList.contains('status-cross')) {
            el.classList.remove('status-cross');
            el.innerHTML = num;
            newValue = 0;
            let nextEl = el.closest('.session-item').nextElementSibling;
            if(nextEl && nextEl.classList.contains('makeup-item')) {
                removedMakeup = nextEl;
                nextEl.remove();
            }
        }
        else {
            el.classList.add('status-tick');
            el.innerHTML = '✔';
            newValue = 1;
        }

        saveEasData(classId, 'session_' + num, newValue).then(ok => {
            if (ok) {
                if (removedMakeup) saveMakeupUI(classId);
                return;
            }
            el.classList.remove('status-tick', 'status-cross');
            if (prevTick) el.classList.add('status-tick');
            if (prevCross) el.classList.add('status-cross');
            el.innerHTML = prevHtml;
            if (addedMakeup) addedMakeup.remove();
            if (removedMakeup) el.closest('.session-item').insertAdjacentElement('afterend', removedMakeup);
        });
    }

    let currentZoomClassId = null;
    function openZoomModal(classId) {
        currentZoomClassId = classId;
        const grid = document.getElementById('grid-' + classId);
        const modalBody = document.getElementById('zoomModalBody');
        
        modalBody.appendChild(grid); 
        grid.classList.add('zoomed-mode'); 
        
        new bootstrap.Modal(document.getElementById('zoomModal')).show();
    }

    document.getElementById('zoomModal').addEventListener('hidden.bs.modal', function () {
        if (currentZoomClassId) {
            const grid = document.getElementById('grid-' + currentZoomClassId);
            grid.classList.remove('zoomed-mode');
            document.getElementById('placeholder-' + currentZoomClassId).appendChild(grid); 
            currentZoomClassId = null;
        }
    });

    document.addEventListener('click', function (e) {
        const clickedFlag = e.target && e.target.closest ? e.target.closest('.eas-unpaid-flag') : null;
        document.querySelectorAll('.eas-unpaid-flag.is-open').forEach(function (el) {
            if (el !== clickedFlag) el.classList.remove('is-open');
        });
    });

</script>

<?php require_once 'layout-end.php'; ?>
