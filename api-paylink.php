<?php
/**
 * Server-to-Server API for acccounting.ghazalify.com to create 20-minute Zibal Payment Links
 * and optionally send SMS via Faraz SMS.
 */

date_default_timezone_set('Asia/Tehran');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/zibal-links.php';
if (is_file(__DIR__ . '/includes/sms.php')) {
    require_once __DIR__ . '/includes/sms.php';
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'method_not_allowed']);
    exit;
}

$given_secret = (string)($_SERVER['HTTP_X_GHAZAL_PAYLINK'] ?? '');
if ($given_secret === '' || !hash_equals(zibal_links_secret(), $given_secret)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'forbidden']);
    exit;
}

$input = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = $_POST;
}

$dept = trim((string)($input['department'] ?? 'english'));
$acc_student_id = (int)($input['student_id'] ?? 0);
$custom_amount = (int)($input['amount'] ?? 0);
$ttl = (int)($input['ttl_minutes'] ?? 20);
if ($ttl <= 0) $ttl = 20;
$created_by = trim((string)($input['created_by'] ?? 'accounting'));

$res = zibal_link_create($pdo, $dept, $acc_student_id, $custom_amount, $ttl, $created_by);
if (empty($res['ok'])) {
    http_response_code(400);
    echo json_encode($res, JSON_UNESCAPED_UNICODE);
    exit;
}

echo json_encode($res, JSON_UNESCAPED_UNICODE);
