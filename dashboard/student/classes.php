<?php
$title = 'My Classes';
$page_styles = ['../../assets/css/student/student-classes.css?v=alocom-cred2'];
require_once 'layout.php';
require_once '../../includes/db.php';
require_once '../../includes/terms.php';
require_role('student');

$user_id = $_SESSION['user_id'];
require_once '../../includes/alocom-access.php';
$alocom_login = alocom_panel_login_for_student($pdo, $user_id, $username ?? '');

$stmt = $pdo->prepare("
    SELECT 
        c.id, c.title, c.schedule, c.schedule_type, c.class_type, c.online_link,
        u.full_name as teacher_name,
        t.title as term_title
    FROM classes c
    JOIN class_students cs ON c.id = cs.class_id
    JOIN users u ON c.teacher_id = u.id
    JOIN terms t ON c.term_id = t.id
    WHERE cs.user_id = ? AND c.is_deleted = 0 AND IFNULL(c.is_archived, 0) = 0 AND " . term_sql_teaching('t') . "
    ORDER BY c.title
");
$stmt->execute([$user_id]);
$classes = $stmt->fetchAll();

$schedule_types = [
    'odd' => st_t('odd_days', '(یکشنبه/سه‌شنبه/پنجشنبه) روز فرد '),
    'even' => st_t('even_days', 'روز زوج (شنبه/دوشنبه/چهارشنبه) ')
];
?>




<?php if (empty($classes)): ?>
    <div class="qb-empty">
        <div class="qb-empty-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H20v20H6.5a2.5 2.5 0 0 1 0-5H20"/></svg>
        </div>
        <h5><?= st_t('no_classes_found', 'کلاسی برای شما ثبت نشده است') ?></h5>
    </div>
<?php else: ?>
    <div class="st-page-head">
        <div>
            <h1><?= st_t('nav_classes', 'کلاس‌های من') ?></h1>
            <p><?= st_is_en() ? 'Active classes, schedule, and online classroom credentials.' : 'لیست کلاس‌های فعال، برنامه زمانی و اطلاعات ورود به کلاس آنلاین' ?></p>
        </div>
    </div>
    <div class="row g-3">
        <?php foreach ($classes as $class): ?>
        <div class="col-12">
            <div class="card class-card h-100">
                <div class="card-header">
                    <h5 class="mb-0"><bdi dir="ltr"><?= htmlspecialchars($class['title'], ENT_QUOTES, 'UTF-8') ?></bdi><?= class_live_dot($class) ?></h5>
                    <div>
                        <?php if ($class['class_type'] == 'online'): ?>
                            <span class="badge bg-success"><?= st_t('class_online', 'کلاس آنلاین') ?></span>
                        <?php elseif ($class['class_type'] == 'private'): ?>
                            <span class="badge" style="background-color:#7c3aed;"><?= st_t('class_private', 'کلاس خصوصی') ?></span>
                        <?php else: ?>
                            <span class="badge bg-secondary"><?= st_t('class_in_person', 'کلاس حضوری') ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="card-body">
                    <div class="class-info mb-3">
                        <p><strong><?= st_t('term', 'ترم') ?>:</strong> <bdi dir="ltr"><?= htmlspecialchars($class['term_title'], ENT_QUOTES, 'UTF-8') ?></bdi></p>
                        <p><strong><?= st_t('teacher', 'معلم') ?>:</strong> <bdi><?= htmlspecialchars($class['teacher_name'], ENT_QUOTES, 'UTF-8') ?></bdi></p>
                        <p><strong><?= st_t('schedule', 'زمان') ?>:</strong> <bdi dir="ltr"><?= htmlspecialchars($class['schedule'] ?? st_t('not_set', 'تعیین نشده'), ENT_QUOTES, 'UTF-8') ?></bdi></p>
                        <p><strong><?= st_t('day', 'روز') ?>:</strong> <?= htmlspecialchars($schedule_types[$class['schedule_type']] ?? st_t('unknown', 'نامشخص'), ENT_QUOTES, 'UTF-8') ?></p>
                    </div>

                    <?php
                    $class_type = strtolower((string)($class['class_type'] ?? ''));
                    $has_online_link = trim((string)($class['online_link'] ?? '')) !== '';
                    $show_online = $has_online_link;
                    $join_label = $class_type === 'private'
                        ? st_t('join_alocom_room', 'ورود به اتاق الوکام')
                        : ($class_type === 'online' ? st_t('join_online', 'ورود به کلاس آنلاین') : st_t('join_online_event', 'ورود به رویداد آنلاین'));
                    ?>
                    <?php if ($show_online): ?>
                        <div class="alocom-login-box">
                            <span class="alocom-login-kicker"><?= st_t('alocom_kicker', 'نام کاربری و رمز الوکام') ?></span>
                            <div class="alocom-login-grid">
                                <div class="alocom-login-item">
                                    <span class="alocom-login-label"><?= st_t('username', 'نام کاربری') ?></span>
                                    <span class="alocom-login-value" dir="ltr"><?= htmlspecialchars($alocom_login['username'], ENT_QUOTES, 'UTF-8') ?></span>
                                    <button type="button" class="alocom-login-copy" data-copy="<?= htmlspecialchars($alocom_login['username'], ENT_QUOTES, 'UTF-8') ?>" data-orig-label="<?= htmlspecialchars(st_t('copy_username', 'کپی نام کاربری'), ENT_QUOTES, 'UTF-8') ?>"><?= st_t('copy_username', 'کپی نام کاربری') ?></button>
                                </div>
                                <div class="alocom-login-item">
                                    <span class="alocom-login-label"><?= st_t('password', 'رمز عبور') ?></span>
                                    <span class="alocom-login-value" dir="ltr"><?= htmlspecialchars($alocom_login['password'], ENT_QUOTES, 'UTF-8') ?></span>
                                    <button type="button" class="alocom-login-copy" data-copy="<?= htmlspecialchars($alocom_login['password'], ENT_QUOTES, 'UTF-8') ?>" data-orig-label="<?= htmlspecialchars(st_t('copy_password', 'کپی رمز'), ENT_QUOTES, 'UTF-8') ?>"><?= st_t('copy_password', 'کپی رمز') ?></button>
                                </div>
                            </div>
                            <a href="join-online.php?class_id=<?= (int)$class['id'] ?>"
                               class="btn btn-success w-100 alocom-join-btn">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m16 13 5.223 3.482a.5.5 0 0 0 .777-.416V7.87a.5.5 0 0 0-.752-.432L16 10.5"/><rect x="2" y="6" width="14" height="12" rx="2"/></svg>
                                <span><?= htmlspecialchars($join_label, ENT_QUOTES, 'UTF-8') ?></span>
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<script>
(function () {
    var copiedText = <?= json_encode(st_is_en() ? 'Copied' : 'کپی شد', JSON_UNESCAPED_UNICODE) ?>;
    var failedText = <?= json_encode(st_is_en() ? 'Copy failed — please select and copy manually.' : 'کپی خودکار انجام نشد؛ متن را دستی کپی کنید.', JSON_UNESCAPED_UNICODE) ?>;

    function fallbackCopy(val) {
        try {
            var ta = document.createElement('textarea');
            ta.value = val;
            ta.setAttribute('readonly', '');
            ta.style.position = 'fixed';
            ta.style.opacity = '0';
            ta.style.pointerEvents = 'none';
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
                btn.textContent = copiedText;
                if (window.ghazalToast) window.ghazalToast(copiedText, 'success');
                btn._copyTimer = setTimeout(function () {
                    btn.classList.remove('is-copied');
                    btn.textContent = orig;
                }, 1500);
            };
            var fail = function () {
                if (fallbackCopy(value)) {
                    done();
                } else if (window.ghazalToast) {
                    window.ghazalToast(failedText, 'error');
                }
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(value).then(done).catch(fail);
                return;
            }
            fail();
        });
    });
    document.querySelectorAll('.alocom-join-btn').forEach(function (link) {
        var span = link.querySelector('span');
        var origText = span ? span.textContent : link.textContent;
        var origIcon = link.querySelector('svg');
        var reset = function () {
            link.classList.remove('is-loading');
            link.removeAttribute('aria-busy');
            var sp = link.querySelector('.alocom-join-spinner');
            if (sp) sp.remove();
            if (origIcon) origIcon.style.display = '';
            if (span) span.textContent = origText;
            if (link._resetTimer) { clearTimeout(link._resetTimer); link._resetTimer = null; }
        };
        link.addEventListener('click', function () {
            if (link.classList.contains('is-loading')) return;
            link.classList.add('is-loading');
            link.setAttribute('aria-busy', 'true');
            if (origIcon) origIcon.style.display = 'none';
            var sp = document.createElement('span');
            sp.className = 'alocom-join-spinner';
            sp.setAttribute('aria-hidden', 'true');
            link.insertBefore(sp, link.firstChild);
            if (span) span.textContent = <?= json_encode(st_is_en() ? 'Connecting to AloCom...' : 'در حال اتصال به الوکام...', JSON_UNESCAPED_UNICODE) ?>;
            link._resetTimer = setTimeout(reset, 28000);
        });
        window.addEventListener('pageshow', reset);
    });
})();
</script>

<?php require_once 'layout-end.php'; ?>