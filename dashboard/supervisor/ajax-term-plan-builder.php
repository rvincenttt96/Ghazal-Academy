<?php
ini_set('display_errors', '0');
require_once '../../includes/auth.php';
require_once '../../includes/db.php';
require_once '../../includes/terms.php';
require_once '../../includes/term-plan.php';
require_role('supervisor');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

term_plan_ensure_schema($pdo);
term_plan_custom_ensure_schema($pdo);

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('درخواست نامعتبر است.');
    }
    $raw = file_get_contents('php://input');
    $in = json_decode((string)$raw, true);
    if (!is_array($in) || !$in) {
        $in = $_POST;
    }
    $action = trim((string)($in['action'] ?? ''));
    $uid = (int)($_SESSION['user_id'] ?? 0);

    if ($action === 'save_template') {
        $label = trim((string)($in['display_label'] ?? $in['level'] ?? ''));
        $sessions = is_array($in['sessions'] ?? null) ? $in['sessions'] : [];
        $apply_now = !empty($in['apply_now']);
        $saved = term_plan_custom_save($pdo, $label, $sessions, $uid);
        $apply_res = ['applied' => 0, 'skipped_checked' => 0];
        if ($apply_now) {
            $apply_res = term_plan_custom_apply_to_matching_classes($pdo, $saved['level_key'], $uid);
        }
        $msg = 'قالب لول «' . $saved['display_label'] . '» (' . $saved['task_count'] . ' تسک در ' . $saved['filled_sessions'] . ' جلسه) ذخیره شد.';
        if ($apply_now) {
            if ($apply_res['applied'] > 0) {
                $msg .= ' روی ' . $apply_res['applied'] . ' کلاس فعال اعمال شد.';
            }
            if ($apply_res['skipped_checked'] > 0) {
                $msg .= ' (' . $apply_res['skipped_checked'] . ' کلاس به‌دلیل داشتن تیک معلم دست‌نخورده ماند.)';
            }
        }
        echo json_encode([
            'success' => true,
            'message' => $msg,
            'template' => $saved,
            'applied' => $apply_res,
            'list' => term_plan_all_templates_list($pdo),
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'load_template') {
        $level = trim((string)($in['level'] ?? ''));
        $resolved = term_plan_resolve_template_for_title($pdo, $level);
        if (!$resolved) {
            echo json_encode(['success' => true, 'found' => false, 'sessions' => []], JSON_UNESCAPED_UNICODE);
            exit;
        }
        echo json_encode([
            'success' => true,
            'found' => true,
            'source' => $resolved['source'],
            'level_key' => $resolved['level_key'],
            'display_label' => $resolved['display_label'],
            'sessions' => $resolved['sessions'],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'delete_template') {
        $level = trim((string)($in['level_key'] ?? $in['level'] ?? ''));
        term_plan_custom_delete($pdo, $level);
        echo json_encode([
            'success' => true,
            'message' => 'قالب حذف شد.',
            'list' => term_plan_all_templates_list($pdo),
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'apply_template') {
        $level = trim((string)($in['level_key'] ?? $in['level'] ?? ''));
        $res = term_plan_custom_apply_to_matching_classes($pdo, $level, $uid);
        $msg = $res['applied'] > 0
            ? ('قالب روی ' . $res['applied'] . ' کلاس فعال اعمال شد.' . ($res['skipped_checked'] > 0 ? (' (' . $res['skipped_checked'] . ' کلاس با تیک معلم رد شد.)') : ''))
            : ($res['skipped_checked'] > 0
                ? 'همهٔ کلاس‌های این لول قبلاً توسط معلم تیک خورده‌اند (می‌توانید از داخل خود صفحه کلاس دکمه بارگذاری را بزنید).'
                : 'کلاس فعالی با این لول پیدا نشد.');
        echo json_encode(['success' => true, 'message' => $msg, 'applied' => $res], JSON_UNESCAPED_UNICODE);
        exit;
    }

    throw new Exception('عملیات نامعتبر است.');
} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
