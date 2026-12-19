<?php
/**
 * Authenticated HTTP 206 Partial Content (Range) media proxy for messenger attachments.
 * Ensures iPhone/Safari audio seeking & playback work reliably on hosts where Apache
 * ignores Range headers for WebM/MP3 or when serving private chat media.
 */
ini_set('display_errors', '0');
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/messenger.php';

$me = msg_current_user($pdo);
if (!$me) {
    http_response_code(401);
    exit('Unauthorized');
}

$msg_id = (int)($_GET['id'] ?? 0);
if ($msg_id < 1) {
    http_response_code(400);
    exit('Invalid ID');
}

$st = $pdo->prepare("
    SELECT id, conversation_id, attachment_path, attachment_name, attachment_type, deleted_at
    FROM messages
    WHERE id = ?
    LIMIT 1
");
$st->execute([$msg_id]);
$row = $st->fetch(PDO::FETCH_ASSOC);
if (!$row || !empty($row['deleted_at']) || empty($row['attachment_path'])) {
    http_response_code(404);
    exit('Not found');
}

$conv_id = (int)$row['conversation_id'];
$can_access = msg_can_access_conversation($pdo, $me, $conv_id) || ($me['role'] === 'supervisor');
if (!$can_access) {
    http_response_code(403);
    exit('Forbidden');
}

$base_dir = realpath(dirname(dirname(__DIR__)) . '/uploads/messages');
$basename = basename((string)$row['attachment_path']);
$full_path = $base_dir ? realpath($base_dir . DIRECTORY_SEPARATOR . $basename) : false;

if (!$base_dir || !$full_path || strpos($full_path, $base_dir) !== 0 || !is_file($full_path)) {
    http_response_code(404);
    exit('File missing');
}

$ext = strtolower(pathinfo($full_path, PATHINFO_EXTENSION));
$mime_map = [
    'mp3' => 'audio/mpeg',
    'm4a' => 'audio/mp4',
    'mp4' => 'audio/mp4',
    'aac' => 'audio/aac',
    'ogg' => 'audio/ogg',
    'wav' => 'audio/wav',
    'webm' => 'audio/webm',
    'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png' => 'image/png',
    'gif' => 'image/gif',
    'webp' => 'image/webp',
    'pdf' => 'application/pdf',
];
$mime = $mime_map[$ext] ?? 'application/octet-stream';
$size = (int)filesize($full_path);

// Clear any accidental output buffers so byte counts match exactly
while (ob_get_level() > 0) {
    @ob_end_clean();
}

$start = 0;
$end = max(0, $size - 1);
$is_partial = false;

if ($size > 0 && isset($_SERVER['HTTP_RANGE'])) {
    if (preg_match('/bytes=(\d*)-(\d*)/i', (string)$_SERVER['HTTP_RANGE'], $m)) {
        if ($m[1] === '' && $m[2] !== '') {
            // Suffix range: bytes=-N
            $suffix = (int)$m[2];
            $start = max(0, $size - $suffix);
            $end = $size - 1;
        } else {
            $start = $m[1] !== '' ? (int)$m[1] : 0;
            $end = $m[2] !== '' ? (int)$m[2] : ($size - 1);
        }
        if ($start > $end || $start >= $size) {
            http_response_code(416);
            header("Content-Range: bytes */$size");
            exit;
        }
        $end = min($end, $size - 1);
        $is_partial = true;
    }
}

$length = ($size > 0) ? ($end - $start + 1) : 0;

if ($is_partial) {
    http_response_code(206);
    header("Content-Range: bytes $start-$end/$size");
} else {
    http_response_code(200);
}

header('Content-Type: ' . $mime);
header('Accept-Ranges: bytes');
header('Content-Length: ' . $length);
header('Cache-Control: private, max-age=604800');
header('X-Content-Type-Options: nosniff');
$disp_name = trim((string)($row['attachment_name'] ?? '')) ?: $basename;
$disp_name = str_replace(["\r", "\n", '"', '\\'], '', $disp_name);
$ascii_fallback = preg_replace('/[^a-zA-Z0-9._-]/', '_', $disp_name) ?: ('file.' . $ext);
$inline_exts = ['mp3', 'm4a', 'mp4', 'aac', 'ogg', 'wav', 'webm', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf'];
$disp_type = in_array($ext, $inline_exts, true) ? 'inline' : 'attachment';
header('Content-Disposition: ' . $disp_type . '; filename="' . $ascii_fallback . '"; filename*=UTF-8\'\'' . rawurlencode($disp_name));

if ($_SERVER['REQUEST_METHOD'] === 'HEAD' || $length === 0) {
    exit;
}

$fp = fopen($full_path, 'rb');
if (!$fp) {
    http_response_code(500);
    exit;
}

if ($start > 0) {
    fseek($fp, $start);
}

$remaining = $length;
$chunk_size = 65536;
while ($remaining > 0 && !feof($fp) && !connection_aborted()) {
    $read = ($remaining > $chunk_size) ? $chunk_size : $remaining;
    $buf = fread($fp, $read);
    if ($buf === false || $buf === '') break;
    echo $buf;
    flush();
    $remaining -= strlen($buf);
}
fclose($fp);
exit;
