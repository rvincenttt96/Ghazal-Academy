<?php
require_once '../../includes/auth.php';
require_once '../../includes/db.php';
require_once '../../includes/terms.php';
require_role('teacher');

$teacher_id = (int)($_SESSION['user_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    $class_id = (int)($_POST['class_id'] ?? 0);
    $action = (string)($_POST['action'] ?? '');

    if ($class_id <= 0 || $teacher_id <= 0) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'دسترسی غیرمجاز.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Verify class ownership
    $chk = $pdo->prepare("SELECT id FROM classes WHERE id = ? AND teacher_id = ? AND is_deleted = 0 LIMIT 1");
    $chk->execute([$class_id, $teacher_id]);
    if (!$chk->fetch()) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'شما به این کلاس دسترسی ندارید.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'save') {
        $content = trim((string)($_POST['content'] ?? ''));
        if ($content === '') {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'متن گزارش نمی‌تواند خالی باشد.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        try {
            $stmt = $pdo->prepare("
                INSERT INTO error_gravity (class_id, teacher_id, content, is_deleted)
                VALUES (?, ?, ?, 0)
                ON DUPLICATE KEY UPDATE
                    content = VALUES(content),
                    is_deleted = 0,
                    deleted_by = NULL,
                    deleted_at = NULL,
                    updated_at = NOW()
            ");
            $stmt->execute([$class_id, $teacher_id, $content]);
            echo json_encode(['success' => true, 'message' => 'گزارش نقاط قوت و ضعف با موفقیت ذخیره شد.'], JSON_UNESCAPED_UNICODE);
            exit;
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'خطا در ذخیره‌سازی گزارش.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'عملیات نامعتبر.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$stmt = $pdo->prepare("
    SELECT c.id, c.title, c.schedule, c.schedule_type
    FROM classes c
    LEFT JOIN terms t ON c.term_id = t.id
    WHERE c.teacher_id = ?
      AND c.is_deleted = 0
      AND (" . term_sql_teaching('t') . " OR c.term_id IS NULL)
      AND IFNULL(c.is_archived, 0) = 0
    ORDER BY c.title
");
$stmt->execute([$teacher_id]);
$classes = $stmt->fetchAll(PDO::FETCH_ASSOC);

$selected_class_id = (int)($_GET['class_id'] ?? 0);
$class_title = '';
$content = '';

if ($selected_class_id > 0) {
    $stmt = $pdo->prepare("SELECT title FROM classes WHERE id = ? AND teacher_id = ? AND is_deleted = 0");
    $stmt->execute([$selected_class_id, $teacher_id]);
    $class_title = (string)$stmt->fetchColumn();

    if ($class_title === '') {
        header("Location: error-gravity.php?error=" . urlencode('دسترسی غیرمجاز.'));
        exit;
    }

    $stmt = $pdo->prepare("SELECT content FROM error_gravity WHERE class_id = ? AND teacher_id = ? AND is_deleted = 0");
    $stmt->execute([$selected_class_id, $teacher_id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    $content = $row ? (string)$row['content'] : '';
}

$err_msg = trim((string)($_GET['error'] ?? ''));
$title = 'تخلفات و تذکرات (Error Gravity)';
$current_page = 'error-gravity.php';
require_once 'layout.php';
?>

<div class="tc-page-head">
    <div>
        <h1>نقاط ضعف و خطاهای پرتکرار (<bdi dir="ltr">Error Gravity</bdi>)</h1>
        <p><?= $selected_class_id ? ('کلاس انتخاب‌شده: <bdi dir="ltr">' . htmlspecialchars($class_title, ENT_QUOTES, 'UTF-8') . '</bdi>') : 'کلاس مورد نظر را برای ثبت یا ویرایش گزارش خطاها انتخاب کنید.' ?></p>
    </div>
    <?php if ($selected_class_id): ?>
        <a href="error-gravity.php" class="btn btn-outline-light tc-btn">تغییر کلاس</a>
    <?php endif; ?>
</div>

<?php if ($err_msg !== ''): ?>
    <div class="alert alert-danger" style="border-radius:14px;"><?= htmlspecialchars($err_msg, ENT_QUOTES, 'UTF-8') ?></div>
<?php endif; ?>

<?php if (empty($classes)): ?>
    <div class="qb-empty">
        <h5>کلاس فعالی برای شما ثبت نشده است</h5>
    </div>
<?php elseif (!$selected_class_id): ?>
    <div class="tc-mlist">
        <?php foreach ($classes as $class): ?>
            <a href="error-gravity.php?class_id=<?= (int)$class['id'] ?>" class="tc-mcard text-decoration-none" style="color:#f8fafc;">
                <div class="tc-mrow">
                    <strong><bdi dir="ltr"><?= htmlspecialchars($class['title'], ENT_QUOTES, 'UTF-8') ?></bdi><?= class_live_dot($class) ?></strong>
                    <span style="color:#94a3b8;font-size:0.82rem;">ثبت / ویرایش ←</span>
                </div>
            </a>
        <?php endforeach; ?>
    </div>
<?php else: ?>
    <div class="tc-card">
        <div class="tc-card-body">
            <form id="save-form">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="class_id" value="<?= (int)$selected_class_id ?>">
                <div class="mb-3">
                    <label for="egContent" class="form-label fw-bold" style="color:#cbd5e1;">شرح خطاهای پرتکرار و جزئیات کلاس:</label>
                    <textarea id="egContent" name="content" class="form-control" rows="6" style="background:#162033;border:1px solid rgba(255,255,255,0.14);color:#f8fafc;border-radius:12px;" placeholder="مثال: دانش‌آموزان فعال بودند ولی در گرامر present perfect مشکل دارند…"><?= htmlspecialchars($content, ENT_QUOTES, 'UTF-8') ?></textarea>
                </div>
                <div class="d-flex gap-2 flex-wrap">
                    <button type="submit" id="submit-btn" class="btn btn-primary tc-btn" style="background:#e11d48;border-color:rgba(251,113,133,0.4);">ذخیره گزارش</button>
                    <a href="error-gravity.php" class="btn btn-outline-light tc-btn">تغییر کلاس</a>
                </div>
            </form>
        </div>
    </div>

    <script>
    (function () {
        var form = document.getElementById('save-form');
        var btn = document.getElementById('submit-btn');
        if (!form || !btn) return;
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            btn.disabled = true;
            btn.textContent = 'در حال ذخیره…';
            fetch('', { method: 'POST', body: new FormData(form), credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (window.ghazalToast) window.ghazalToast(data.message || 'انجام شد', data.success ? 'success' : 'error');
                    btn.disabled = false;
                    btn.textContent = 'ذخیره گزارش';
                })
                .catch(function () {
                    if (window.ghazalToast) window.ghazalToast('خطا در ارتباط با سرور.', 'error');
                    btn.disabled = false;
                    btn.textContent = 'ذخیره گزارش';
                });
        });
    })();
    </script>
<?php endif; ?>

<?php require_once 'layout-end.php'; ?>
