<?php
ini_set('display_errors', '0');
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/messenger.php';
require_once __DIR__ . '/web-push.php';

header('Content-Type: application/json; charset=utf-8');

function msg_json($payload, $code = 200) {
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Sends the HTTP JSON response immediately and closes the client connection so
 * background Web Push delivery never blocks send_message latency on hosts without curl_multi.
 */
function msg_json_and_continue($payload, $code = 200) {
    $body = json_encode($payload, JSON_UNESCAPED_UNICODE);
    if ($body === false) $body = '{"status":"success","success":true}';
    ignore_user_abort(true);
    @set_time_limit(45);
    if (session_status() === PHP_SESSION_ACTIVE) {
        @session_write_close();
    }
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Length: ' . strlen($body));
    header('Connection: close');
    echo $body;
    @flush();
    if (function_exists('litespeed_finish_request')) {
        @litespeed_finish_request();
    } elseif (function_exists('fastcgi_finish_request')) {
        @fastcgi_finish_request();
    }
}

$me = msg_current_user($pdo);
if (!$me) {
    msg_json(['status' => 'error', 'success' => false, 'message' => 'دسترسی غیرمجاز. لطفاً دوباره وارد شوید.'], 401);
}

// Enforce remote session revocation ("End session" from Devices list)
if (function_exists('push_is_session_revoked') && push_is_session_revoked($pdo, session_id())) {
    $_SESSION = [];
    @session_destroy();
    msg_json(['status' => 'error', 'success' => false, 'revoked' => true, 'message' => 'این نشست از دستگاه دیگری پایان داده شده است. لطفاً دوباره وارد شوید.'], 401);
}

msg_ensure_schema($pdo);
$action = trim((string)($_GET['action'] ?? $_POST['action'] ?? ''));

// Track active device heartbeat & live tab presence for smart push routing
$req_device_key = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($_GET['device_key'] ?? $_POST['device_key'] ?? ''));
if (in_array($action, ['bootstrap', 'poll', 'unread_count', 'tab_ping'], true)) {
    $is_viewing_msgs = (int)($_GET['viewing'] ?? $_POST['viewing'] ?? 0) === 1;
    push_touch_device($pdo, $me['id'], $req_device_key, session_id(), 1, $is_viewing_msgs ? 1 : 0);
}
if ($action === 'tab_ping') {
    msg_json(['status' => 'success', 'success' => true]);
}
if ($action === 'tab_closed') {
    push_mark_tab_closed($pdo, $me['id'], $req_device_key, session_id());
    msg_json(['status' => 'success', 'success' => true]);
}

// Process any due scheduled messages cleanly
if (in_array($action, ['bootstrap', 'poll', 'unread_count', 'schedule_list'], true)) {
    msg_process_due_scheduled($pdo);
}

try {
    if ($action === 'unread_count') {
        $unread = msg_total_unread($pdo, $me['id']);
        $pending_b = count(msg_user_pending_broadcasts($pdo, $me['id']));
        $latest = null;
        if ($unread > 0) {
            try {
                $st_l = $pdo->prepare("
                    SELECT m.id, m.conversation_id, m.sender_id, m.message, m.attachment_type, u.full_name AS sender_name
                    FROM messages m
                    JOIN conversation_participants cp ON cp.conversation_id = m.conversation_id AND cp.user_id = ?
                    LEFT JOIN users u ON u.id = m.sender_id
                    WHERE m.sender_id != ?
                      AND m.deleted_at IS NULL
                      AND IFNULL(cp.is_muted, 0) = 0
                      AND m.id > COALESCE(cp.last_read_message_id, 0)
                    ORDER BY m.id DESC
                    LIMIT 1
                ");
                $st_l->execute([$me['id'], $me['id']]);
                $lr = $st_l->fetch(PDO::FETCH_ASSOC);
                if ($lr) {
                    $prev = trim((string)($lr['message'] ?? ''));
                    if ($prev === '' && !empty($lr['attachment_type'])) {
                        $prev = $lr['attachment_type'] === 'image'
                            ? 'تصویر ارسال کرد'
                            : ($lr['attachment_type'] === 'audio' ? 'پیام صوتی ارسال کرد' : 'فایل پیوست ارسال کرد');
                    }
                    $latest = [
                        'id' => (int)$lr['id'],
                        'conv_id' => (int)$lr['conversation_id'],
                        'sender_name' => ((int)$lr['sender_id'] === 0) ? msg_bot_name() : (string)($lr['sender_name'] ?: 'کاربر'),
                        'preview' => mb_substr($prev, 0, 80),
                    ];
                }
            } catch (Throwable $e) {}
        }
        msg_json([
            'status' => 'success',
            'success' => true,
            'user_id' => $me['id'],
            'unread' => $unread,
            'pending_broadcasts' => $pending_b,
            'total' => $unread + $pending_b,
            'latest' => $latest,
        ]);
    }

    if ($action === 'bootstrap') {
        msg_sync_class_groups($pdo, $me);
        $convs = msg_list_conversations($pdo, $me);
        $total_unread = 0;
        foreach ($convs as $c) {
            if (empty($c['is_muted'])) $total_unread += (int)$c['unread'];
        }
        msg_json([
            'status' => 'success',
            'success' => true,
            'server_now' => date('Y-m-d H:i:s'),
            'me' => [
                'id' => $me['id'],
                'full_name' => $me['full_name'],
                'role' => $me['role'],
                'role_label' => msg_role_label($me['role']),
            ],
            'conversations' => $convs,
            'total_unread' => $total_unread,
            'pending_broadcasts' => msg_user_pending_broadcasts($pdo, $me['id']),
        ]);
    }

    if ($action === 'poll') {
        $conv_id = (int)($_GET['conversation_id'] ?? 0);
        $after_id = (int)($_GET['after_id'] ?? 0);
        $mark_read = ((string)($_GET['mark_read'] ?? '1') !== '0');
        $since_raw = trim((string)($_GET['since_ts'] ?? ''));
        $server_now = date('Y-m-d H:i:s');
        $since_ts = preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $since_raw)
            ? $since_raw
            : date('Y-m-d H:i:s', time() - 60);
        // Clamp since_ts to max 24h back to keep mutation queries lightweight
        $min_ts = date('Y-m-d H:i:s', time() - 86400);
        if ($since_ts < $min_ts) $since_ts = $min_ts;

        $new_msgs = [];
        $other_max_read = 0;
        $mutated = [];
        if ($conv_id > 0 && msg_can_access_conversation($pdo, $me, $conv_id)) {
            $new_msgs = msg_fetch_messages($pdo, $me, $conv_id, $after_id, 60, !$mark_read);
            $st_seen = $pdo->prepare("SELECT COALESCE(MAX(last_read_message_id), 0) FROM conversation_participants WHERE conversation_id = ? AND user_id != ?");
            $st_seen->execute([$conv_id, $me['id']]);
            $other_max_read = (int)$st_seen->fetchColumn();
            if ($after_id > 0) {
                $st_mut = $pdo->prepare("
                    SELECT id, message, edited_at, deleted_at
                    FROM messages
                    WHERE conversation_id = ? AND id <= ?
                      AND (edited_at >= ? OR deleted_at >= ?)
                    LIMIT 100
                ");
                $st_mut->execute([$conv_id, $after_id, $since_ts, $since_ts]);
                foreach ($st_mut->fetchAll(PDO::FETCH_ASSOC) as $mr) {
                    $mutated[] = [
                        'id' => (int)$mr['id'],
                        'message' => !empty($mr['deleted_at']) ? '' : (string)($mr['message'] ?? ''),
                        'is_edited' => empty($mr['deleted_at']) && !empty($mr['edited_at']),
                        'is_deleted' => !empty($mr['deleted_at']),
                    ];
                }
            }
        }
        $convs = msg_list_conversations($pdo, $me);
        $total_unread = 0;
        foreach ($convs as $c) {
            if (empty($c['is_muted'])) $total_unread += (int)$c['unread'];
        }
        msg_json([
            'status' => 'success',
            'success' => true,
            'server_now' => $server_now,
            'conversations' => $convs,
            'messages' => $new_msgs,
            'other_max_read' => $other_max_read,
            'mutated' => $mutated,
            'total_unread' => $total_unread,
            'pending_broadcasts' => msg_user_pending_broadcasts($pdo, $me['id']),
        ]);
    }

    if ($action === 'get_conversations') {
        msg_sync_class_groups($pdo, $me);
        msg_json([
            'status' => 'success',
            'success' => true,
            'conversations' => msg_list_conversations($pdo, $me),
        ]);
    }

    if ($action === 'get_messages') {
        $conv_id = (int)($_GET['conversation_id'] ?? 0);
        $before_id = (int)($_GET['before_id'] ?? 0);
        $conv = msg_can_access_conversation($pdo, $me, $conv_id);
        if (!$conv) {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'دسترسی به این گفت‌وگو مجاز نیست.'], 403);
        }
        $page_limit = $before_id > 0 ? 50 : 80;
        $fetched = msg_fetch_messages($pdo, $me, $conv_id, 0, $page_limit + 1, $before_id > 0, $before_id);
        $has_more = count($fetched) > $page_limit;
        if ($has_more) {
            $messages = array_slice($fetched, count($fetched) - $page_limit);
        } else {
            $messages = $fetched;
        }

        // Members list for group info drawer
        $st_m = $pdo->prepare("
            SELECT u.id, u.full_name, u.role, u.avatar
            FROM conversation_participants cp
            JOIN users u ON u.id = cp.user_id
            WHERE cp.conversation_id = ?
            ORDER BY FIELD(u.role, 'supervisor', 'teacher', 'student'), u.full_name ASC
        ");
        $st_m->execute([$conv_id]);
        $members = array_map(function ($m) {
            return [
                'id' => (int)$m['id'],
                'full_name' => (string)$m['full_name'],
                'role' => (string)$m['role'],
                'role_label' => msg_role_label($m['role']),
                'avatar' => (string)($m['avatar'] ?? ''),
            ];
        }, $st_m->fetchAll(PDO::FETCH_ASSOC));

        msg_json([
            'status' => 'success',
            'success' => true,
            'server_now' => date('Y-m-d H:i:s'),
            'has_more' => $has_more,
            'conversation' => [
                'id' => (int)$conv['id'],
                'type' => (string)$conv['type'],
                'is_bot' => ((string)$conv['type'] === 'system_bot'),
                'is_readonly' => ((string)$conv['type'] === 'system_bot'),
                'title' => ((string)$conv['type'] === 'system_bot') ? msg_bot_name() : (string)($conv['title'] ?? ''),
                'class_id' => (int)($conv['class_id'] ?? 0),
                'members' => $members,
            ],
            'messages' => $messages,
        ]);
    }

    if ($action === 'contacts') {
        $q = (string)($_GET['q'] ?? '');
        msg_json([
            'status' => 'success',
            'success' => true,
            'contacts' => msg_allowed_contacts($pdo, $me, $q),
        ]);
    }

    if ($action === 'start_dm' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $target_id = (int)($_POST['target_id'] ?? $_POST['receiver_id'] ?? 0);
        $conv_id = msg_get_or_create_dm($pdo, $me, $target_id);
        msg_json([
            'status' => 'success',
            'success' => true,
            'conversation_id' => $conv_id,
            'conversations' => msg_list_conversations($pdo, $me),
        ]);
    }

    if ($action === 'create_group' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if ($me['role'] !== 'supervisor') {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'فقط سوپروایزر می‌تواند گروه جدید بسازد.'], 403);
        }
        $title = trim((string)($_POST['title'] ?? ''));
        $raw_ids = $_POST['member_ids'] ?? '';
        $ids = is_array($raw_ids) ? $raw_ids : explode(',', (string)$raw_ids);
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), function ($v) { return $v > 0; })));
        if ($title === '' || mb_strlen($title) > 120) {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'عنوان گروه را وارد کنید (حداکثر ۱۲۰ کاراکتر).'], 400);
        }
        if (count($ids) < 1) {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'حداقل یک عضو برای گروه انتخاب کنید.'], 400);
        }

        $pdo->prepare("INSERT INTO conversations (type, title, created_by, created_at) VALUES ('group', ?, ?, NOW())")->execute([$title, $me['id']]);
        $conv_id = (int)$pdo->lastInsertId();
        $ins = $pdo->prepare("INSERT INTO conversation_participants (conversation_id, user_id, role) VALUES (?, ?, ?)");
        $ins->execute([$conv_id, $me['id'], 'supervisor']);

        $ph = implode(',', array_fill(0, count($ids), '?'));
        $st_u = $pdo->prepare("SELECT id, role FROM users WHERE id IN ($ph) AND IFNULL(is_deleted, 0) = 0");
        $st_u->execute($ids);
        foreach ($st_u->fetchAll(PDO::FETCH_ASSOC) as $u) {
            if ((int)$u['id'] === $me['id']) continue;
            try { $ins->execute([$conv_id, (int)$u['id'], strtolower((string)$u['role'])]); } catch (Throwable $e) {}
        }

        msg_json([
            'status' => 'success',
            'success' => true,
            'conversation_id' => $conv_id,
            'conversations' => msg_list_conversations($pdo, $me),
        ]);
    }

    if ($action === 'send_message' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $conv_id = (int)($_POST['conversation_id'] ?? 0);
        $receiver_id = (int)($_POST['receiver_id'] ?? 0);
        if ($conv_id < 1 && $receiver_id > 0) {
            $conv_id = msg_get_or_create_dm($pdo, $me, $receiver_id);
        }
        $conv = msg_can_access_conversation($pdo, $me, $conv_id);
        if (!$conv) {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'دسترسی به این گفت‌وگو مجاز نیست.'], 403);
        }
        if ((string)$conv['type'] === 'system_bot') {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'این کانال فقط برای اطلاع‌رسانی خودکار آموزشگاه است و امکان ارسال پیام در آن وجود ندارد.'], 403);
        }

        $text = trim((string)($_POST['message'] ?? ''));
        $reply_to_id = (int)($_POST['reply_to_id'] ?? 0);
        if ($reply_to_id > 0) {
            $chk_r = $pdo->prepare("SELECT id FROM messages WHERE id = ? AND conversation_id = ? LIMIT 1");
            $chk_r->execute([$reply_to_id, $conv_id]);
            if (!$chk_r->fetchColumn()) $reply_to_id = 0;
        }

        $att_path = null;
        $att_name = null;
        $att_type = null;
        $att_size = 0;

        if (!empty($_FILES['attachment']) && !empty($_FILES['attachment']['tmp_name'])) {
            $file = $_FILES['attachment'];
            if ((int)$file['error'] !== UPLOAD_ERR_OK) {
                msg_json(['status' => 'error', 'success' => false, 'message' => 'خطا در آپلود فایل پیوست.'], 400);
            }
            if ((int)$file['size'] > 15 * 1024 * 1024) {
                msg_json(['status' => 'error', 'success' => false, 'message' => 'حجم فایل نباید بیشتر از ۱۵ مگابایت باشد.'], 400);
            }
            $orig = (string)($file['name'] ?? 'file');
            $ext = strtolower((string)pathinfo($orig, PATHINFO_EXTENSION));
            $img_exts = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            $aud_exts = ['mp3', 'm4a', 'mp4', 'ogg', 'wav', 'webm', 'aac'];
            $doc_exts = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'zip'];
            $allowed = array_merge($img_exts, $aud_exts, $doc_exts);
            if (!in_array($ext, $allowed, true)) {
                msg_json(['status' => 'error', 'success' => false, 'message' => 'فرمت فایل مجاز نیست.'], 400);
            }
            $dir = dirname(dirname(__DIR__)) . '/uploads/messages';
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            $fname = 'msg_' . $conv_id . '_' . time() . '_' . bin2hex(random_bytes(5)) . '.' . $ext;
            $target = $dir . '/' . $fname;
            if (!move_uploaded_file($file['tmp_name'], $target)) {
                msg_json(['status' => 'error', 'success' => false, 'message' => 'ذخیره فایل روی سرور ناموفق بود.'], 500);
            }
            $att_path = '../../uploads/messages/' . $fname;
            $att_name = mb_substr($orig, 0, 180);
            $att_type = in_array($ext, $img_exts, true) ? 'image' : (in_array($ext, $aud_exts, true) ? 'audio' : 'file');
            $att_size = (int)$file['size'];
        }

        if ($text === '' && !$att_path) {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'متن پیام یا فایل پیوست را وارد کنید.'], 400);
        }
        if (mb_strlen($text) > 4000) {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'متن پیام خیلی طولانی است (حداکثر ۴۰۰۰ کاراکتر).'], 400);
        }

        $duration_sec = max(0, min(600, (int)($_POST['duration_sec'] ?? 0)));

        $st_ins = $pdo->prepare("
            INSERT INTO messages (conversation_id, sender_id, message, reply_to_id, attachment_path, attachment_name, attachment_type, attachment_size, duration_sec, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        $st_ins->execute([
            $conv_id,
            $me['id'],
            $text,
            $reply_to_id > 0 ? $reply_to_id : null,
            $att_path,
            $att_name,
            $att_type,
            $att_size,
            $duration_sec,
        ]);
        $new_id = (int)$pdo->lastInsertId();

        $pdo->prepare("UPDATE conversations SET updated_at = NOW() WHERE id = ?")->execute([$conv_id]);
        $pdo->prepare("
            UPDATE conversation_participants
            SET last_read_message_id = GREATEST(COALESCE(last_read_message_id, 0), ?)
            WHERE conversation_id = ? AND user_id = ?
        ")->execute([$new_id, $conv_id, $me['id']]);

        $sent = msg_fetch_messages($pdo, $me, $conv_id, $new_id - 1, 5, false);
        $sent_item = null;
        foreach ($sent as $sm) {
            if ((int)$sm['id'] === $new_id) { $sent_item = $sm; break; }
        }
        if (!$sent_item && !empty($sent[0])) $sent_item = $sent[0];

        $convs_after = msg_list_conversations($pdo, $me);

        // Resolve unmuted recipients first; for DMs and small groups (<= 4), deliver Web Push synchronously
        // BEFORE closing the HTTP response so LiteSpeed LSAPI never terminates the worker mid-cURL!
        $rec_ids = [];
        try {
            $st_rec = $pdo->prepare("
                SELECT user_id FROM conversation_participants
                WHERE conversation_id = ? AND user_id != ? AND IFNULL(is_muted, 0) = 0
            ");
            $st_rec->execute([$conv_id, $me['id']]);
            $rec_ids = $st_rec->fetchAll(PDO::FETCH_COLUMN);
        } catch (Throwable $e) {
            error_log('msg push rec_ids: ' . $e->getMessage());
        }

        $push_payload = null;
        if ($rec_ids) {
            $push_title = ($conv['type'] === 'private')
                ? ('پیام جدید از ' . $me['full_name'])
                : ($me['full_name'] . ' در ' . ($conv['title'] ?: 'گروه'));
            $push_body = $text !== ''
                ? mb_substr($text, 0, 140)
                : ($att_type === 'image' ? 'تصویر ارسال کرد' : ($att_type === 'audio' ? 'پیام صوتی ارسال کرد' : 'فایل پیوست ارسال کرد'));
            $push_payload = [
                'title' => $push_title,
                'body' => $push_body,
                'url_suffix' => 'messages.php?conv_id=' . $conv_id,
                'tag' => 'gzm-conv-' . $conv_id,
            ];
        }

        $resp_payload = [
            'status' => 'success',
            'success' => true,
            'conversation_id' => $conv_id,
            'message' => $sent_item,
            'conversations' => $convs_after,
        ];

        if ($push_payload && count($rec_ids) <= 4) {
            try {
                push_notify_users($pdo, $rec_ids, $push_payload, false);
            } catch (Throwable $e) {
                error_log('msg push sync send_message: ' . $e->getMessage());
            }
            msg_json($resp_payload);
        }

        // Large class groups (> 4 recipients): flush JSON immediately, then dispatch in background
        msg_json_and_continue($resp_payload);

        if ($push_payload) {
            try {
                push_notify_users($pdo, $rec_ids, $push_payload, false);
            } catch (Throwable $e) {
                error_log('msg push bg send_message: ' . $e->getMessage());
            }
        }
        exit;
    }

    if ($action === 'edit_message' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $msg_id = (int)($_POST['message_id'] ?? 0);
        $text = trim((string)($_POST['message'] ?? ''));
        if ($msg_id < 1 || $text === '') {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'متن پیام نمی‌تواند خالی باشد.'], 400);
        }
        $st = $pdo->prepare("SELECT id, conversation_id, sender_id, deleted_at FROM messages WHERE id = ? LIMIT 1");
        $st->execute([$msg_id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row || !empty($row['deleted_at']) || (int)$row['sender_id'] !== $me['id']) {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'فقط پیام‌های خودتان قابل ویرایش است.'], 403);
        }
        $pdo->prepare("UPDATE messages SET message = ?, edited_at = NOW() WHERE id = ?")->execute([$text, $msg_id]);
        msg_json(['status' => 'success', 'success' => true, 'message_id' => $msg_id, 'text' => $text]);
    }

    if ($action === 'delete_message' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $msg_id = (int)($_POST['message_id'] ?? 0);
        $st = $pdo->prepare("SELECT id, conversation_id, sender_id, deleted_at FROM messages WHERE id = ? LIMIT 1");
        $st->execute([$msg_id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row || !empty($row['deleted_at'])) {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'پیام یافت نشد.'], 404);
        }
        if ((int)$row['sender_id'] !== $me['id']) {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'فقط پیام‌های خودتان قابل حذف است.'], 403);
        }
        $pdo->prepare("UPDATE messages SET deleted_at = NOW(), deleted_by = ? WHERE id = ?")->execute([$me['id'], $msg_id]);
        msg_json(['status' => 'success', 'success' => true, 'message_id' => $msg_id]);
    }

    if ($action === 'delete_conversation' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if ($me['role'] !== 'supervisor') {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'فقط سوپروایزر اجازه پاک کردن گفت‌وگو را دارد.'], 403);
        }
        $conv_id = (int)($_POST['conversation_id'] ?? 0);
        $conv = msg_can_access_conversation($pdo, $me, $conv_id);
        if (!$conv) {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'گفت‌وگو یافت نشد یا دسترسی مجاز نیست.'], 404);
        }

        // Collect uploaded files to clean up safely from /uploads/messages/
        $st_files = $pdo->prepare("SELECT attachment_path FROM messages WHERE conversation_id = ? AND attachment_path IS NOT NULL AND attachment_path != ''");
        $st_files->execute([$conv_id]);
        $att_paths = $st_files->fetchAll(PDO::FETCH_COLUMN);

        $is_class_group = ((string)$conv['type'] === 'class_group');
        $pdo->beginTransaction();
        try {
            $pdo->prepare("DELETE FROM messages WHERE conversation_id = ?")->execute([$conv_id]);
            if ($is_class_group) {
                $pdo->prepare("UPDATE conversation_participants SET last_read_message_id = 0 WHERE conversation_id = ?")->execute([$conv_id]);
                $pdo->prepare("UPDATE conversations SET updated_at = created_at WHERE id = ?")->execute([$conv_id]);
            } else {
                try {
                    $pdo->prepare("DELETE FROM messenger_scheduled_messages WHERE conversation_id = ?")->execute([$conv_id]);
                } catch (Throwable $e) {}
                $pdo->prepare("DELETE FROM conversation_participants WHERE conversation_id = ?")->execute([$conv_id]);
                $pdo->prepare("DELETE FROM conversations WHERE id = ?")->execute([$conv_id]);
            }
            $pdo->commit();
        } catch (Throwable $txErr) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $txErr;
        }

        // Safely delete attachment files strictly inside /uploads/messages/
        $uploads_root = realpath(dirname(dirname(__DIR__)) . '/uploads/messages');
        if ($uploads_root && $att_paths) {
            $root_prefix = rtrim($uploads_root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
            foreach ($att_paths as $ap) {
                $fname = basename((string)$ap);
                if ($fname === '' || $fname === '.' || $fname === '..') continue;
                $full = realpath($root_prefix . $fname);
                if ($full && strpos($full, $root_prefix) === 0 && is_file($full)) {
                    @unlink($full);
                }
            }
        }

        $convs_after = msg_list_conversations($pdo, $me);
        $total_unread = 0;
        foreach ($convs_after as $c) {
            if (empty($c['is_muted'])) $total_unread += (int)$c['unread'];
        }
        msg_json([
            'status' => 'success',
            'success' => true,
            'mode' => $is_class_group ? 'cleared' : 'deleted',
            'conversation_id' => $conv_id,
            'conversations' => $convs_after,
            'total_unread' => $total_unread,
            'message' => $is_class_group ? 'تمام پیام‌های این گروه کلاسی پاک شد.' : 'گفت‌وگو با موفقیت پاک شد.',
        ]);
    }

    if ($action === 'toggle_pref' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $conv_id = (int)($_POST['conversation_id'] ?? 0);
        $field = (string)($_POST['field'] ?? '');
        if (!in_array($field, ['is_pinned', 'is_muted'], true)) {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'تنظیم نامعتبر.'], 400);
        }
        if (!msg_can_access_conversation($pdo, $me, $conv_id)) {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'دسترسی غیرمجاز.'], 403);
        }
        $pdo->prepare("UPDATE conversation_participants SET `$field` = IF(`$field` = 1, 0, 1) WHERE conversation_id = ? AND user_id = ?")->execute([$conv_id, $me['id']]);
        msg_json(['status' => 'success', 'success' => true, 'conversations' => msg_list_conversations($pdo, $me)]);
    }

    if ($action === 'search_messages') {
        $q = trim((string)($_GET['q'] ?? ''));
        $q_norm = msg_norm_search($q);
        if (mb_strlen($q_norm) < 2) {
            msg_json(['status' => 'success', 'success' => true, 'results' => []]);
        }
        $st = $pdo->prepare("
            SELECT m.id, m.conversation_id, m.sender_id, m.message, m.created_at, u.full_name AS sender_name, c.type, c.title
            FROM messages m
            JOIN conversation_participants cp ON cp.conversation_id = m.conversation_id AND cp.user_id = ?
            JOIN conversations c ON c.id = m.conversation_id
            LEFT JOIN users u ON u.id = m.sender_id
            WHERE m.deleted_at IS NULL AND m.message IS NOT NULL AND m.message != ''
            ORDER BY m.id DESC
            LIMIT 400
        ");
        $st->execute([$me['id']]);
        $hits = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            if (mb_strpos(msg_norm_search($r['message']), $q_norm) !== false) {
                $hits[] = [
                    'id' => (int)$r['id'],
                    'conversation_id' => (int)$r['conversation_id'],
                    'sender_name' => ((int)$r['sender_id'] === 0) ? msg_bot_name() : (string)($r['sender_name'] ?? 'کاربر'),
                    'message' => mb_substr((string)$r['message'], 0, 120),
                    'created_at' => (string)$r['created_at'],
                ];
                if (count($hits) >= 25) break;
            }
        }
        msg_json(['status' => 'success', 'success' => true, 'results' => $hits]);
    }

    // --- Phase 2-A: Web Push Endpoints ---
    if ($action === 'push_config') {
        push_ensure_schema($pdo);
        $vapid = push_get_or_create_vapid($pdo);
        $prefs = push_get_user_prefs($pdo, $me['id']);
        $st_cnt = $pdo->prepare("SELECT COUNT(*) FROM messenger_push_subscriptions WHERE user_id = ?");
        $st_cnt->execute([$me['id']]);
        $allow_bg = 0;
        if ($req_device_key !== '') {
            $st_bg = $pdo->prepare("SELECT allow_bg FROM messenger_push_subscriptions WHERE user_id = ? AND device_key = ? LIMIT 1");
            $st_bg->execute([$me['id'], $req_device_key]);
            $allow_bg = (int)($st_bg->fetchColumn() ?: 0);
        }
        msg_json([
            'status' => 'success',
            'success' => true,
            'supported' => (bool)$vapid,
            'vapid_public' => $vapid ? $vapid['public'] : '',
            'prefs' => $prefs,
            'device_count' => (int)$st_cnt->fetchColumn(),
            'allow_bg' => (bool)$allow_bg,
        ]);
    }

    if ($action === 'push_subscribe' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        push_ensure_schema($pdo);
        $endpoint = trim((string)($_POST['endpoint'] ?? ''));
        $p256dh = trim((string)($_POST['p256dh'] ?? ''));
        $auth = trim((string)($_POST['auth'] ?? ''));
        if ($endpoint === '' || $p256dh === '' || $auth === '') {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'اطلاعات اشتراک اعلان ناقص است.'], 400);
        }
        $ua = mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 240);
        $dkey = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($_POST['device_key'] ?? ''));
        $sid = session_id();
        $dlabel = push_device_label($ua);
        $is_pwa_post = isset($_POST['is_pwa']) ? ((int)$_POST['is_pwa'] === 1) : false;
        $is_mobile_or_pwa = ($is_pwa_post || push_is_mobile_ua($ua)) ? 1 : 0;
        $viewing = !empty($_POST['viewing']) ? 1 : 0;

        // Deduplicate old subscriptions from the exact same browser device_key across ALL users
        // (prevents account-switch notification leaks on shared browsers)
        if ($dkey !== '') {
            $pdo->prepare("DELETE FROM messenger_push_subscriptions WHERE device_key = ? AND endpoint != ?")
                ->execute([$dkey, $endpoint]);
        }

        $st = $pdo->prepare("
            INSERT INTO messenger_push_subscriptions (user_id, role, device_key, session_id, device_label, is_mobile_or_pwa, tab_open, viewing_messages, endpoint, p256dh, auth, user_agent, fail_count, last_used_at, last_active_at)
            VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?, ?, ?, ?, 0, NOW(), NOW())
            ON DUPLICATE KEY UPDATE
                user_id = VALUES(user_id),
                role = VALUES(role),
                device_key = COALESCE(NULLIF(VALUES(device_key), ''), device_key),
                session_id = VALUES(session_id),
                device_label = VALUES(device_label),
                is_mobile_or_pwa = VALUES(is_mobile_or_pwa),
                tab_open = 1,
                viewing_messages = VALUES(viewing_messages),
                p256dh = VALUES(p256dh),
                auth = VALUES(auth),
                user_agent = VALUES(user_agent),
                fail_count = 0,
                last_active_at = NOW(),
                updated_at = NOW()
        ");
        $st->execute([$me['id'], $me['role'], $dkey !== '' ? $dkey : null, $sid, $dlabel, $is_mobile_or_pwa, $viewing, $endpoint, $p256dh, $auth, $ua]);
        $pdo->prepare("
            INSERT INTO messenger_notification_prefs (user_id, push_enabled) VALUES (?, 1)
            ON DUPLICATE KEY UPDATE push_enabled = 1
        ")->execute([$me['id']]);
        msg_json(['status' => 'success', 'success' => true, 'message' => 'اعلان روی این دستگاه فعال شد.']);
    }

    if ($action === 'device_bg_toggle' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        push_ensure_schema($pdo);
        $allow_bg = !empty($_POST['allow_bg']) ? 1 : 0;
        if ($req_device_key !== '') {
            $pdo->prepare("UPDATE messenger_push_subscriptions SET allow_bg = ? WHERE user_id = ? AND device_key = ?")
                ->execute([$allow_bg, $me['id'], $req_device_key]);
        } else {
            $pdo->prepare("UPDATE messenger_push_subscriptions SET allow_bg = ? WHERE user_id = ? AND session_id = ?")
                ->execute([$allow_bg, $me['id'], session_id()]);
        }
        msg_json([
            'status' => 'success',
            'success' => true,
            'allow_bg' => (bool)$allow_bg,
            'message' => $allow_bg ? 'اعلان دسکتاپ با تب بسته برای این مرورگر فعال شد.' : 'اعلان دسکتاپ فقط هنگام باز بودن تب فعال خواهد بود.',
        ]);
    }

    if ($action === 'device_list') {
        push_ensure_schema($pdo);
        $cur_sid = session_id();
        $cur_dk = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($_GET['device_key'] ?? ''));
        $st = $pdo->prepare("
            SELECT id, device_key, session_id, device_label, user_agent, is_mobile_or_pwa, tab_open, allow_bg,
                   last_active_at, last_used_at, created_at,
                   TIMESTAMPDIFF(SECOND, COALESCE(last_active_at, updated_at, created_at), NOW()) AS idle_sec
            FROM messenger_push_subscriptions
            WHERE user_id = ?
            ORDER BY COALESCE(last_active_at, last_used_at, created_at) DESC
            LIMIT 20
        ");
        $st->execute([$me['id']]);
        $items = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $is_cur = ($cur_dk !== '' && (string)$r['device_key'] === $cur_dk)
                || ($cur_sid !== '' && (string)$r['session_id'] === $cur_sid);
            $lbl = trim((string)($r['device_label'] ?? ''));
            if ($lbl === '' || $lbl === 'مرورگر') {
                $lbl = !empty($r['user_agent']) ? push_device_label($r['user_agent']) : 'مرورگر';
            }
            $is_mobile = !empty($r['is_mobile_or_pwa']);
            $is_live = !empty($r['tab_open']) && (int)($r['idle_sec'] ?? 99999) <= 150;
            $has_bg = !empty($r['allow_bg']);
            if ($is_mobile) {
                $status_code = 'mobile';
                $status_label = 'موبایل / اپ';
            } elseif ($is_live) {
                $status_code = 'online';
                $status_label = 'تب باز';
            } elseif ($has_bg) {
                $status_code = 'bg';
                $status_label = 'پس‌زمینه فعال';
            } else {
                $status_code = 'closed';
                $status_label = 'تب بسته · بی‌صدا';
            }
            $items[] = [
                'id' => (int)$r['id'],
                'label' => $lbl,
                'last_active' => (string)($r['last_active_at'] ?: $r['last_used_at'] ?: $r['created_at']),
                'is_current' => $is_cur,
                'is_mobile' => $is_mobile,
                'status_code' => $status_code,
                'status_label' => $status_label,
            ];
        }
        msg_json(['status' => 'success', 'success' => true, 'devices' => $items]);
    }

    if ($action === 'device_revoke' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        push_ensure_schema($pdo);
        $dev_id = (int)($_POST['device_id'] ?? 0);
        if ($dev_id < 1) {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'شناسه دستگاه نامعتبر است.'], 400);
        }
        $st = $pdo->prepare("SELECT id, device_key, session_id FROM messenger_push_subscriptions WHERE id = ? AND user_id = ? LIMIT 1");
        $st->execute([$dev_id, $me['id']]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'دستگاه یافت نشد.'], 404);
        }
        $cur_dk = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($_POST['device_key'] ?? ''));
        $is_current = ($cur_dk !== '' && (string)$row['device_key'] === $cur_dk)
            || (!empty($row['session_id']) && (string)$row['session_id'] === session_id());
        $pdo->prepare("DELETE FROM messenger_push_subscriptions WHERE id = ? AND user_id = ?")->execute([$dev_id, $me['id']]);
        if (!empty($row['session_id']) && (string)$row['session_id'] !== session_id()) {
            try {
                $pdo->prepare("INSERT IGNORE INTO messenger_revoked_sessions (session_id) VALUES (?)")->execute([(string)$row['session_id']]);
            } catch (Throwable $e) {}
        }
        msg_json([
            'status' => 'success',
            'success' => true,
            'is_current' => $is_current,
            'message' => $is_current ? 'اعلان روی این دستگاه قطع شد.' : 'نشست دستگاه با موفقیت پایان یافت و اعلانش قطع شد.',
        ]);
    }

    if ($action === 'push_unsubscribe' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        push_ensure_schema($pdo);
        $endpoint = trim((string)($_POST['endpoint'] ?? ''));
        $dkey = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($_POST['device_key'] ?? ''));
        if ($endpoint !== '') {
            $pdo->prepare("DELETE FROM messenger_push_subscriptions WHERE endpoint = ?")->execute([$endpoint]);
        }
        if ($dkey !== '') {
            $pdo->prepare("DELETE FROM messenger_push_subscriptions WHERE user_id = ? AND device_key = ?")->execute([$me['id'], $dkey]);
        }
        msg_json(['status' => 'success', 'success' => true, 'message' => 'اعلان روی این دستگاه غیرفعال شد.']);
    }

    if ($action === 'push_prefs' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        push_ensure_schema($pdo);
        $push_enabled = !empty($_POST['push_enabled']) ? 1 : 0;
        $quiet_enabled = !empty($_POST['quiet_enabled']) ? 1 : 0;
        $quiet_start = preg_match('/^\d{2}:\d{2}$/', (string)($_POST['quiet_start'] ?? '')) ? (string)$_POST['quiet_start'] : '22:00';
        $quiet_end = preg_match('/^\d{2}:\d{2}$/', (string)($_POST['quiet_end'] ?? '')) ? (string)$_POST['quiet_end'] : '07:00';
        $pdo->prepare("
            INSERT INTO messenger_notification_prefs (user_id, push_enabled, quiet_enabled, quiet_start, quiet_end)
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                push_enabled = VALUES(push_enabled),
                quiet_enabled = VALUES(quiet_enabled),
                quiet_start = VALUES(quiet_start),
                quiet_end = VALUES(quiet_end)
        ")->execute([$me['id'], $push_enabled, $quiet_enabled, $quiet_start, $quiet_end]);
        msg_json(['status' => 'success', 'success' => true, 'message' => 'تنظیمات اعلان ذخیره شد.']);
    }

    if ($action === 'push_test' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $res = push_notify_users($pdo, [$me['id']], [
            'title' => 'تست اعلان پنل غزال',
            'body' => 'اعلان‌های پیام‌رسان روی این دستگاه با موفقیت فعال است.',
            'url_suffix' => 'messages.php',
            'tag' => 'gzm-test',
        ], true, $req_device_key);
        if ($res['sent'] > 0) {
            msg_json(['status' => 'success', 'success' => true, 'message' => 'اعلان تستی با موفقیت ارسال شد.']);
        }
        $detail = !empty($res['errors']) ? (' (' . implode(' | ', array_slice($res['errors'], 0, 2)) . ')') : '';
        msg_json([
            'status' => 'error',
            'success' => false,
            'message' => ((int)($res['total_subs'] ?? 0) === 0
                ? 'این دستگاه هنوز به حساب فعلی شما وصل نشده است؛ دکمه غیرفعال‌سازی و سپس فعال‌سازی را بزنید.'
                : ('ارسال اعلان از سرور به سرویس Push ناموفق بود' . $detail)),
        ], 400);
    }

    // --- Phase 2-A: Targeted Broadcasts with Mandatory Read-Ack ---
    if ($action === 'broadcast_meta') {
        if ($me['role'] !== 'supervisor') {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'دسترسی فقط برای سوپروایزر است.'], 403);
        }
        $term_sql = term_sql_teaching('t');
        $classes = $pdo->query("
            SELECT c.id, c.title, u.full_name AS teacher_name
            FROM classes c
            LEFT JOIN users u ON u.id = c.teacher_id
            LEFT JOIN terms t ON c.term_id = t.id
            WHERE IFNULL(c.is_deleted, 0) = 0 AND IFNULL(c.is_archived, 0) = 0
              AND ($term_sql OR c.term_id IS NULL)
            ORDER BY c.title ASC
        ")->fetchAll(PDO::FETCH_ASSOC);
        $levels = [];
        foreach ($classes as $c) {
            $t = trim((string)$c['title']);
            if ($t !== '') $levels[$t] = $t;
        }
        sort($levels, SORT_NATURAL | SORT_FLAG_CASE);
        msg_json([
            'status' => 'success',
            'success' => true,
            'classes' => $classes,
            'levels' => array_values($levels),
        ]);
    }

    if ($action === 'broadcast_list') {
        if ($me['role'] !== 'supervisor') {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'دسترسی فقط برای سوپروایزر است.'], 403);
        }
        msg_json([
            'status' => 'success',
            'success' => true,
            'broadcasts' => msg_list_broadcasts_supervisor($pdo),
        ]);
    }

    if ($action === 'broadcast_detail') {
        if ($me['role'] !== 'supervisor') {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'دسترسی فقط برای سوپروایزر است.'], 403);
        }
        $bid = (int)($_GET['broadcast_id'] ?? 0);
        msg_broadcast_ensure_schema($pdo);
        $st = $pdo->prepare("
            SELECT r.user_id, r.acked_at, r.reminded_at, u.full_name, u.role
            FROM messenger_broadcast_recipients r
            JOIN users u ON u.id = r.user_id
            WHERE r.broadcast_id = ?
            ORDER BY (r.acked_at IS NULL) DESC, r.acked_at DESC, u.full_name ASC
        ");
        $st->execute([$bid]);
        $acked = [];
        $unacked = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $item = [
                'user_id' => (int)$row['user_id'],
                'full_name' => (string)$row['full_name'],
                'role_label' => msg_role_label($row['role']),
                'acked_at' => (string)($row['acked_at'] ?? ''),
                'reminded_at' => (string)($row['reminded_at'] ?? ''),
            ];
            if ($item['acked_at'] !== '') $acked[] = $item; else $unacked[] = $item;
        }
        msg_json([
            'status' => 'success',
            'success' => true,
            'acked' => $acked,
            'unacked' => $unacked,
        ]);
    }

    if ($action === 'broadcast_create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if ($me['role'] !== 'supervisor') {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'دسترسی فقط برای سوپروایزر است.'], 403);
        }
        msg_broadcast_ensure_schema($pdo);
        $title = trim((string)($_POST['title'] ?? ''));
        $body = trim((string)($_POST['body'] ?? ''));
        $target_type = trim((string)($_POST['target_type'] ?? 'all_teachers'));
        $target_value = trim((string)($_POST['target_value'] ?? ''));
        $require_ack = !empty($_POST['require_ack']) ? 1 : 0;

        if ($title === '' || $body === '') {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'عنوان و متن اطلاعیه را کامل وارد کنید.'], 400);
        }
        list($rec_ids, $target_label) = msg_broadcast_resolve_recipients($pdo, $target_type, $target_value);
        if (!$rec_ids) {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'هیچ مخاطبی برای این شرط پیدا نشد.'], 400);
        }

        $st = $pdo->prepare("
            INSERT INTO messenger_broadcasts (sender_id, title, body, target_type, target_value, target_label, require_ack, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        $st->execute([$me['id'], mb_substr($title, 0, 190), $body, $target_type, $target_value, $target_label, $require_ack]);
        $bid = (int)$pdo->lastInsertId();

        $ins_r = $pdo->prepare("INSERT IGNORE INTO messenger_broadcast_recipients (broadcast_id, user_id) VALUES (?, ?)");
        foreach ($rec_ids as $uid) {
            $ins_r->execute([$bid, $uid]);
        }

        $push_res = ['sent' => 0, 'failed' => 0];
        try {
            $push_res = push_notify_users($pdo, $rec_ids, [
                'title' => 'اطلاعیه مهم: ' . mb_substr($title, 0, 80),
                'body' => mb_substr($body, 0, 140),
                'url_suffix' => 'messages.php',
                'tag' => 'gzm-broadcast-' . $bid,
                'requireInteraction' => (bool)$require_ack,
            ], true);
        } catch (Throwable $e) {}

        msg_json([
            'status' => 'success',
            'success' => true,
            'message' => 'اطلاعیه برای ' . count($rec_ids) . ' نفر ثبت شد (' . $push_res['sent'] . ' اعلان Push ارسال شد).',
            'broadcasts' => msg_list_broadcasts_supervisor($pdo),
        ]);
    }

    if ($action === 'broadcast_remind' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if ($me['role'] !== 'supervisor') {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'دسترسی فقط برای سوپروایزر است.'], 403);
        }
        $bid = (int)($_POST['broadcast_id'] ?? 0);
        msg_broadcast_ensure_schema($pdo);
        $st_b = $pdo->prepare("SELECT id, title, body FROM messenger_broadcasts WHERE id = ? LIMIT 1");
        $st_b->execute([$bid]);
        $b = $st_b->fetch(PDO::FETCH_ASSOC);
        if (!$b) {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'اطلاعیه یافت نشد.'], 404);
        }
        $st_u = $pdo->prepare("SELECT user_id FROM messenger_broadcast_recipients WHERE broadcast_id = ? AND acked_at IS NULL");
        $st_u->execute([$bid]);
        $unacked_ids = $st_u->fetchAll(PDO::FETCH_COLUMN);
        if (!$unacked_ids) {
            msg_json(['status' => 'success', 'success' => true, 'message' => 'همه مخاطبین این اطلاعیه را تأیید کرده‌اند!']);
        }
        $pdo->prepare("UPDATE messenger_broadcast_recipients SET reminded_at = NOW() WHERE broadcast_id = ? AND acked_at IS NULL")->execute([$bid]);
        $push_res = push_notify_users($pdo, $unacked_ids, [
            'title' => 'یادآوری تأیید اطلاعیه: ' . mb_substr((string)$b['title'], 0, 75),
            'body' => mb_substr((string)$b['body'], 0, 140),
            'url_suffix' => 'messages.php',
            'tag' => 'gzm-broadcast-' . $bid,
            'requireInteraction' => true,
        ], true);
        msg_json([
            'status' => 'success',
            'success' => true,
            'message' => 'یادآوری برای ' . count($unacked_ids) . ' نفر نخوانده ثبت شد (' . $push_res['sent'] . ' اعلان Push).',
        ]);
    }

    if ($action === 'broadcast_edit' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if ($me['role'] !== 'supervisor') {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'دسترسی فقط برای سوپروایزر است.'], 403);
        }
        $bid = (int)($_POST['broadcast_id'] ?? 0);
        $title = trim((string)($_POST['title'] ?? ''));
        $body = trim((string)($_POST['body'] ?? ''));
        if ($bid < 1 || $title === '' || $body === '') {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'عنوان و متن اطلاعیه نمی‌تواند خالی باشد.'], 400);
        }
        msg_broadcast_ensure_schema($pdo);
        $pdo->prepare("UPDATE messenger_broadcasts SET title = ?, body = ? WHERE id = ?")->execute([mb_substr($title, 0, 190), $body, $bid]);
        msg_json([
            'status' => 'success',
            'success' => true,
            'message' => 'اطلاعیه ویرایش شد.',
            'broadcasts' => msg_list_broadcasts_supervisor($pdo),
        ]);
    }

    if ($action === 'broadcast_delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if ($me['role'] !== 'supervisor') {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'دسترسی فقط برای سوپروایزر است.'], 403);
        }
        $bid = (int)($_POST['broadcast_id'] ?? 0);
        if ($bid < 1) {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'شناسه اطلاعیه نامعتبر است.'], 400);
        }
        msg_broadcast_ensure_schema($pdo);
        $pdo->prepare("DELETE FROM messenger_broadcast_recipients WHERE broadcast_id = ?")->execute([$bid]);
        $pdo->prepare("DELETE FROM messenger_broadcasts WHERE id = ?")->execute([$bid]);
        msg_json([
            'status' => 'success',
            'success' => true,
            'message' => 'اطلاعیه حذف شد.',
            'broadcasts' => msg_list_broadcasts_supervisor($pdo),
        ]);
    }

    if ($action === 'broadcast_ack' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $bid = (int)($_POST['broadcast_id'] ?? 0);
        msg_broadcast_ensure_schema($pdo);
        $pdo->prepare("UPDATE messenger_broadcast_recipients SET acked_at = NOW() WHERE broadcast_id = ? AND user_id = ?")->execute([$bid, $me['id']]);
        msg_json([
            'status' => 'success',
            'success' => true,
            'pending_broadcasts' => msg_user_pending_broadcasts($pdo, $me['id']),
        ]);
    }

    if ($action === 'open_class_group') {
        $cid = (int)($_GET['class_id'] ?? 0);
        if ($cid < 1) {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'کلاس نامعتبر است.'], 400);
        }
        msg_sync_class_groups($pdo, $me);
        $st = $pdo->prepare("SELECT id FROM conversations WHERE type = 'class_group' AND class_id = ? LIMIT 1");
        $st->execute([$cid]);
        $conv_id = (int)$st->fetchColumn();
        if ($conv_id < 1 || !msg_can_access_conversation($pdo, $me, $conv_id)) {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'گروه این کلاس یافت نشد یا دسترسی ندارید.'], 404);
        }
        msg_json([
            'status' => 'success',
            'success' => true,
            'conversation_id' => $conv_id,
            'conversations' => msg_list_conversations($pdo, $me),
        ]);
    }

    // --- Phase 2-B: Scheduled Messages (Supervisor Only) ---
    if ($action === 'schedule_list') {
        if ($me['role'] !== 'supervisor') {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'دسترسی فقط برای سوپروایزر است.'], 403);
        }
        msg_scheduled_ensure_schema($pdo);
        $st = $pdo->query("
            SELECT id, mode, conversation_id, target_label, title, body, send_at, status, sent_at
            FROM messenger_scheduled_messages
            WHERE status IN ('pending', 'sent')
            ORDER BY (status = 'pending') DESC, send_at ASC
            LIMIT 40
        ");
        msg_json([
            'status' => 'success',
            'success' => true,
            'now_tehran' => msg_tehran_now(),
            'items' => $st->fetchAll(PDO::FETCH_ASSOC),
        ]);
    }

    if ($action === 'schedule_create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if ($me['role'] !== 'supervisor') {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'دسترسی فقط برای سوپروایزر است.'], 403);
        }
        msg_scheduled_ensure_schema($pdo);
        $mode = trim((string)($_POST['mode'] ?? 'conversation'));
        $body = trim((string)($_POST['body'] ?? ''));
        $send_at_raw = str_replace('T', ' ', trim((string)($_POST['send_at'] ?? '')));
        if (strlen($send_at_raw) === 16) $send_at_raw .= ':00';
        if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $send_at_raw)) {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'تاریخ و ساعت ارسال را به‌درستی انتخاب کنید.'], 400);
        }
        if ($body === '') {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'متن پیام نمی‌تواند خالی باشد.'], 400);
        }

        if ($mode === 'broadcast') {
            $title = trim((string)($_POST['title'] ?? ''));
            $btype = trim((string)($_POST['target_type'] ?? 'all_teachers'));
            $bval = trim((string)($_POST['target_value'] ?? ''));
            $req_ack = !empty($_POST['require_ack']) ? 1 : 0;
            if ($title === '') {
                msg_json(['status' => 'error', 'success' => false, 'message' => 'عنوان اطلاعیه را وارد کنید.'], 400);
            }
            list($rec_ids, $tlabel) = msg_broadcast_resolve_recipients($pdo, $btype, $bval);
            if (!$rec_ids) {
                msg_json(['status' => 'error', 'success' => false, 'message' => 'هیچ مخاطبی برای این شرط پیدا نشد.'], 400);
            }
            $pdo->prepare("
                INSERT INTO messenger_scheduled_messages (sender_id, mode, bcast_target_type, bcast_target_value, target_label, title, body, require_ack, send_at, status)
                VALUES (?, 'broadcast', ?, ?, ?, ?, ?, ?, ?, 'pending')
            ")->execute([$me['id'], $btype, $bval, $tlabel, mb_substr($title, 0, 190), $body, $req_ack, $send_at_raw]);
        } else {
            $conv_id = (int)($_POST['conversation_id'] ?? 0);
            $conv = msg_can_access_conversation($pdo, $me, $conv_id);
            if (!$conv) {
                msg_json(['status' => 'error', 'success' => false, 'message' => 'گفت‌وگو یافت نشد.'], 404);
            }
            if ((string)$conv['type'] === 'system_bot') {
                msg_json(['status' => 'error', 'success' => false, 'message' => 'امکان زمان‌بندی پیام در کانال ربات اطلاع‌رسانی وجود ندارد.'], 403);
            }
            $tlabel = trim((string)($_POST['target_label'] ?? '')) ?: ($conv['title'] ?: ('گفت‌وگو #' . $conv_id));
            $pdo->prepare("
                INSERT INTO messenger_scheduled_messages (sender_id, mode, conversation_id, target_label, title, body, require_ack, send_at, status)
                VALUES (?, 'conversation', ?, ?, '', ?, 0, ?, 'pending')
            ")->execute([$me['id'], $conv_id, mb_substr($tlabel, 0, 190), $body, $send_at_raw]);
        }

        msg_json([
            'status' => 'success',
            'success' => true,
            'message' => 'پیام برای تاریخ ' . $send_at_raw . ' زمان‌بندی شد.',
        ]);
    }

    if ($action === 'schedule_cancel' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if ($me['role'] !== 'supervisor') {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'دسترسی فقط برای سوپروایزر است.'], 403);
        }
        $sid = (int)($_POST['schedule_id'] ?? 0);
        msg_scheduled_ensure_schema($pdo);
        $pdo->prepare("UPDATE messenger_scheduled_messages SET status = 'cancelled' WHERE id = ? AND status = 'pending'")->execute([$sid]);
        msg_json(['status' => 'success', 'success' => true, 'message' => 'ارسال زمان‌بندی‌شده لغو شد.']);
    }

    // --- Supervisor-Only Teacher Monitoring ---
    if ($action === 'monitor_teachers') {
        if ($me['role'] !== 'supervisor') {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'دسترسی فقط برای سوپروایزر است.'], 403);
        }
        $st = $pdo->query("SELECT id, full_name FROM users WHERE role = 'teacher' AND IFNULL(is_deleted, 0) = 0 ORDER BY full_name ASC");
        msg_json(['status' => 'success', 'success' => true, 'teachers' => $st->fetchAll(PDO::FETCH_ASSOC)]);
    }

    if ($action === 'monitor_conversations') {
        if ($me['role'] !== 'supervisor') {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'دسترسی فقط برای سوپروایزر است.'], 403);
        }
        $tid = (int)($_GET['teacher_id'] ?? 0);
        if ($tid < 1) {
            msg_json(['status' => 'success', 'success' => true, 'conversations' => []]);
        }
        $st = $pdo->prepare("
            SELECT c.id AS conversation_id, c.type, c.title,
                   u.full_name AS peer_name, u.role AS peer_role,
                   m.message AS last_message, m.created_at AS last_time
            FROM conversations c
            JOIN conversation_participants cp_t ON cp_t.conversation_id = c.id AND cp_t.user_id = ?
            LEFT JOIN conversation_participants cp_o ON cp_o.conversation_id = c.id AND cp_o.user_id != ? AND c.type = 'private'
            LEFT JOIN users u ON u.id = cp_o.user_id
            LEFT JOIN messages m ON m.id = (SELECT MAX(id) FROM messages WHERE conversation_id = c.id AND deleted_at IS NULL)
            ORDER BY COALESCE(m.created_at, c.created_at) DESC
        ");
        $st->execute([$tid, $tid]);
        $rows = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            if ($r['type'] === 'system_bot') {
                $label = 'ربات رسمی: ' . msg_bot_name();
            } elseif ($r['type'] === 'private') {
                $label = (string)($r['peer_name'] ?? 'کاربر') . ' (' . msg_role_label($r['peer_role'] ?? '') . ')';
            } else {
                $label = 'گروه: ' . (string)($r['title'] ?? '');
            }
            $rows[] = [
                'conversation_id' => (int)$r['conversation_id'],
                'label' => $label,
                'last_message' => mb_substr((string)($r['last_message'] ?? ''), 0, 70),
                'last_time' => (string)($r['last_time'] ?? ''),
            ];
        }
        msg_json(['status' => 'success', 'success' => true, 'conversations' => $rows]);
    }

    if ($action === 'monitor_messages') {
        if ($me['role'] !== 'supervisor') {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'دسترسی فقط برای سوپروایزر است.'], 403);
        }
        $conv_id = (int)($_GET['conversation_id'] ?? 0);
        if ($conv_id < 1) {
            msg_json(['status' => 'success', 'success' => true, 'messages' => []]);
        }
        $msgs = msg_fetch_messages($pdo, $me, $conv_id, 0, 120, true);
        msg_json(['status' => 'success', 'success' => true, 'messages' => $msgs]);
    }

    msg_json(['status' => 'error', 'success' => false, 'message' => 'عملیات نامعتبر است.'], 400);
} catch (Throwable $e) {
    msg_json(['status' => 'error', 'success' => false, 'message' => $e->getMessage()], 400);
}
