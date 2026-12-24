<?php
/**
 * Daily cron / manual endpoint for cleaning up ended-term & ended-off-calendar media files.
 * - Pass ?dry_run=1 for safe read-only preview (deletes nothing).
 * - CLI execution (cron) runs cleanup automatically once a term or off-calendar class has ended.
 */

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/storage-cleanup.php';

$is_cli = (PHP_SAPI === 'cli');
if (!$is_cli) {
    header('Content-Type: application/json; charset=utf-8');
    $cron_key = 'gz_clean_9e4b2c7a1f8d3e6a5b0c4d2e9f1a7c3b';
    $provided = (string)($_GET['key'] ?? $_POST['key'] ?? '');
    if ($provided !== $cron_key) {
        require_once __DIR__ . '/../../includes/auth.php';
        require_role('supervisor');
    }
}

$dry_run = !$is_cli && (isset($_GET['dry_run']) ? ((string)$_GET['dry_run'] !== '0') : true);

if ($dry_run) {
    $scan = storage_cleanup_scan($pdo);
    unset($scan['files']); // keep JSON concise
    echo json_encode(['ok' => true, 'dry_run' => true, 'report' => $scan], JSON_UNESCAPED_UNICODE);
    exit;
}

$res = storage_cleanup_execute($pdo);
echo json_encode($res, JSON_UNESCAPED_UNICODE);
