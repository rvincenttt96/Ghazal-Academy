<?php
if (!empty($_GET['action']) && $_GET['action'] == 'get_students') {
    require_once '../../includes/db.php';
    require_once '../../includes/terms.php';
    require_once '../../includes/auth.php';
    require_role('teacher');
    header('Content-Type: application/json; charset=utf-8');

    try {
        $class_id = (int)($_GET['class_id'] ?? 0);
        if (!$class_id) {
            throw new Exception('شناسه کلاس نامعتبر است.');
        }

        $stmt = $pdo->prepare("SELECT id FROM classes WHERE id = ? AND teacher_id = ?");
        $stmt->execute([$class_id, $_SESSION['user_id']]);
        if (!$stmt->fetch()) {
            throw new Exception('دسترسی غیرمجاز.');
        }

        $stmt = $pdo->prepare("
            SELECT c.title, u.full_name as teacher_name, u.phone as teacher_phone
            FROM classes c
            JOIN users u ON c.teacher_id = u.id
            WHERE c.id = ?
        ");
        $stmt->execute([$class_id]);
        $class_info = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$class_info) {
            throw new Exception('کلاس یافت نشد.');
        }

        require_once '../../includes/class-roster.php';
        class_roster_restore_if_empty($pdo, $class_id);

        $stmt = $pdo->prepare("
            SELECT u.id, u.full_name, u.username as student_code, u.phone
            FROM users u
            JOIN class_students cs ON u.id = cs.user_id
            WHERE cs.class_id = ? AND u.role = 'student' AND u.is_deleted = 0
            ORDER BY u.full_name
        ");
        $stmt->execute([$class_id]);
        $students = $stmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode([
            'success' => true,
            'class_info' => $class_info,
            'students' => $students
        ], JSON_UNESCAPED_UNICODE);
        exit;

    } catch (Exception $e) {
        echo json_encode([
            'success' => false,
            'message' => $e->getMessage()
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

$title = 'کلاس‌های من';
$current_page = 'classes.php';
require_once 'layout.php';
require_once '../../includes/alocom-access.php';
$alocom_login = alocom_panel_login_for_teacher($pdo, (int)$_SESSION['user_id'], $panel_username ?? '');

$stmt = $pdo->prepare("
    SELECT c.id, c.title, c.class_type, c.online_link, c.schedule, c.schedule_type
    FROM classes c
    LEFT JOIN terms t ON c.term_id = t.id
    WHERE c.teacher_id = ?
      AND c.is_deleted = 0
      AND (" . term_sql_teaching('t') . " OR c.term_id IS NULL)
      AND IFNULL(c.is_archived, 0) = 0
    ORDER BY c.title
");
$stmt->execute([$_SESSION['user_id']]);
$classes = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<link href="../../assets/css/teacher/classes.css?v=<?= @filemtime(__DIR__ . '/../../assets/css/teacher/classes.css') ?: 2 ?>" rel="stylesheet">

<div class="tc-page-head">
    <div>
        <h1>کلاس‌های من</h1>
        <p>لیست کلاس‌های فعال، اطلاعات ورود به الوکام، اسامی دانش‌آموزان و یادداشت‌های کلاسی</p>
    </div>
</div>

<?php if (!empty($alocom_login['username'])): ?>
    <div class="alocom-login-box">
        <span class="alocom-login-kicker">نام کاربری و رمز الوکام</span>
        <div class="alocom-login-grid">
            <div class="alocom-login-item">
                <span class="alocom-login-label">نام کاربری</span>
                <span class="alocom-login-value" dir="ltr"><?= htmlspecialchars($alocom_login['username'], ENT_QUOTES, 'UTF-8') ?></span>
                <button type="button" class="alocom-login-copy" data-copy="<?= htmlspecialchars($alocom_login['username'], ENT_QUOTES, 'UTF-8') ?>" data-orig-label="کپی نام کاربری">کپی نام کاربری</button>
            </div>
            <div class="alocom-login-item">
                <span class="alocom-login-label">رمز عبور</span>
                <span class="alocom-login-value" dir="ltr"><?= htmlspecialchars($alocom_login['password'], ENT_QUOTES, 'UTF-8') ?></span>
                <button type="button" class="alocom-login-copy" data-copy="<?= htmlspecialchars($alocom_login['password'], ENT_QUOTES, 'UTF-8') ?>" data-orig-label="کپی رمز">کپی رمز</button>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php if (empty($classes)): ?>
    <div class="qb-empty">
        <div class="qb-empty-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H20v20H6.5a2.5 2.5 0 0 1 0-5H20"/></svg>
        </div>
        <h5>کلاس فعالی برای شما ثبت نشده است</h5>
        <p>پس از تخصیص کلاس در ترم جاری، اینجا نمایش داده می‌شود.</p>
    </div>
<?php else: ?>
    <!-- Mobile Vertical Cards (< 992px) -->
    <div class="tc-mlist d-lg-none">
        <?php foreach ($classes as $class):
            $join_lbl = $class['class_type'] === 'private' ? 'ورود به اتاق الوکام' : ($class['class_type'] === 'online' ? 'ورود به کلاس آنلاین' : 'ورود به اتاق پشتیبان');
        ?>
        <article class="tc-mcard">
            <div class="tc-mcard-head">
                <h3 class="tc-mcard-title"><bdi dir="ltr"><?= htmlspecialchars($class['title'], ENT_QUOTES, 'UTF-8') ?></bdi><?= class_live_dot($class) ?></h3>
                <?php if ($class['class_type'] == 'online'): ?>
                    <span class="badge bg-success">آنلاین</span>
                <?php elseif ($class['class_type'] == 'private'): ?>
                    <span class="badge" style="background-color:#7c3aed;color:#fff;">خصوصی</span>
                <?php else: ?>
                    <span class="badge bg-secondary">حضوری</span>
                <?php endif; ?>
            </div>
            <?php if (!empty($class['schedule'])): ?>
                <div class="tc-mcard-sub">زمان کلاس: <bdi dir="ltr"><?= htmlspecialchars($class['schedule'], ENT_QUOTES, 'UTF-8') ?></bdi></div>
            <?php endif; ?>
            <div class="tc-mcard-actions">
                <button type="button" class="btn btn-outline-light flex-fill" onclick="showStudents(<?= (int)$class['id'] ?>)">لیست دانش‌آموزان</button>
                <a href="remarks.php?class_id=<?= (int)$class['id'] ?>" class="btn btn-outline-light flex-fill">یادداشت‌ها</a>
                <?php if (!empty($class['online_link'])): ?>
                    <a href="<?= htmlspecialchars($class['online_link'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer" class="btn btn-success w-100"><?= htmlspecialchars($join_lbl, ENT_QUOTES, 'UTF-8') ?></a>
                <?php endif; ?>
            </div>
        </article>
        <?php endforeach; ?>
    </div>

    <!-- Desktop Table (>= 992px) -->
    <div class="tc-card d-none d-lg-block">
        <div class="tc-card-body">
            <div class="table-responsive">
                <table class="table table-bordered align-middle mb-0" style="color:#f8fafc;border-color:rgba(255,255,255,0.08);">
                    <thead>
                        <tr style="background:#162033;color:#f8fafc;">
                            <th>نام کلاس</th>
                            <th>نوع کلاس</th>
                            <th>عملیات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($classes as $class):
                            $join_lbl = $class['class_type'] === 'private' ? 'ورود به اتاق الوکام' : ($class['class_type'] === 'online' ? 'ورود به کلاس آنلاین' : 'ورود به اتاق پشتیبان');
                        ?>
                        <tr>
                            <td><bdi dir="ltr"><?= htmlspecialchars($class['title'], ENT_QUOTES, 'UTF-8') ?></bdi><?= class_live_dot($class) ?></td>
                            <td>
                                <?php if ($class['class_type'] == 'online'): ?>
                                    <span class="badge bg-success">آنلاین</span>
                                <?php elseif ($class['class_type'] == 'private'): ?>
                                    <span class="badge" style="background-color:#7c3aed;color:#fff;">خصوصی</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">حضوری</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="d-flex flex-wrap gap-2">
                                    <button type="button" class="btn btn-sm btn-outline-light tc-btn" onclick="showStudents(<?= (int)$class['id'] ?>)">لیست دانش‌آموزان</button>
                                    <a href="remarks.php?class_id=<?= (int)$class['id'] ?>" class="btn btn-sm btn-outline-light tc-btn">یادداشت‌ها</a>
                                    <?php if (!empty($class['online_link'])): ?>
                                        <a href="<?= htmlspecialchars($class['online_link'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-success tc-btn"><?= htmlspecialchars($join_lbl, ENT_QUOTES, 'UTF-8') ?></a>
                                    <?php endif; ?>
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

<div class="modal fade" id="studentsModal" tabindex="-1" aria-labelledby="studentsModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content" style="background:#0f172a;color:#f8fafc;border:1px solid rgba(255,255,255,0.12);border-radius:18px;">
            <div class="modal-header" style="border-bottom:1px solid rgba(255,255,255,0.08);">
                <h5 class="modal-title" id="studentsModalTitle">لیست دانش‌آموزان</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="بستن"></button>
            </div>
            <div class="modal-body">
                <div id="students-list-content">
                    <div class="lg-student-status">در حال بارگذاری…</div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function showStudents(classId) {
    var box = document.getElementById('students-list-content');
    box.innerHTML = '<div class="lg-student-status">در حال بارگذاری…</div>';
    fetch('classes.php?action=get_students&class_id=' + encodeURIComponent(classId), {
        headers: { 'Accept': 'application/json' },
        credentials: 'same-origin'
    })
    .then(function (response) { return response.json(); })
    .then(function (data) {
        if (window.lgRenderParticipants) {
            window.lgRenderParticipants('students-list-content', data, { label: 'کلاس' });
            return;
        }
        box.innerHTML = data && data.success
            ? '<div class="lg-student-status">' + (data.students || []).length + ' دانش‌آموز</div>'
            : '<div class="lg-student-status is-error">خطا در بارگذاری اطلاعات کلاس</div>';
    })
    .catch(function () {
        box.innerHTML = '<div class="lg-student-status is-error">خطا در ارتباط با سرور</div>';
    });

    bootstrap.Modal.getOrCreateInstance(document.getElementById('studentsModal')).show();
}

(function () {
    function fallbackCopy(val) {
        try {
            var ta = document.createElement('textarea');
            ta.value = val;
            ta.setAttribute('readonly', '');
            ta.style.position = 'fixed';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.select();
            ta.setSelectionRange(0, val.length);
            var ok = document.execCommand('copy');
            document.body.removeChild(ta);
            return !!ok;
        } catch (e) {
            return false;
        }
    }

    document.querySelectorAll('.alocom-login-copy').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var value = btn.getAttribute('data-copy') || '';
            var orig = btn.getAttribute('data-orig-label') || btn.textContent;
            var done = function () {
                if (btn._copyTimer) clearTimeout(btn._copyTimer);
                btn.classList.add('is-copied');
                btn.textContent = 'کپی شد';
                if (window.ghazalToast) window.ghazalToast('کپی شد', 'success');
                btn._copyTimer = setTimeout(function () {
                    btn.classList.remove('is-copied');
                    btn.textContent = orig;
                }, 1500);
            };
            var fail = function () {
                if (fallbackCopy(value)) {
                    done();
                } else if (window.ghazalToast) {
                    window.ghazalToast('کپی خودکار انجام نشد؛ متن را دستی کپی کنید.', 'error');
                }
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(value).then(done).catch(fail);
                return;
            }
            fail();
        });
    });
})();
</script>

<?php require_once 'layout-end.php'; ?>
