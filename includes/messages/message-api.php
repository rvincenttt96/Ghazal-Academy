<?php
ini_set('display_errors', '0');
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/messenger.php';

header('Content-Type: application/json; charset=utf-8');

function msg_json($payload, $code = 200) {
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

$me = msg_current_user($pdo);
if (!$me) {
    msg_json(['status' => 'error', 'success' => false, 'message' => 'دسترسی غیرمجاز. لطفاً دوباره وارد شوید.'], 401);
}

msg_ensure_schema($pdo);
$action = trim((string)($_GET['action'] ?? $_POST['action'] ?? ''));

try {
    if ($action === 'unread_count') {
        msg_json([
            'status' => 'success',
            'success' => true,
            'unread' => msg_total_unread($pdo, $me['id']),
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
            'me' => [
                'id' => $me['id'],
                'full_name' => $me['full_name'],
                'role' => $me['role'],
                'role_label' => msg_role_label($me['role']),
            ],
            'conversations' => $convs,
            'total_unread' => $total_unread,
        ]);
    }

    if ($action === 'poll') {
        $conv_id = (int)($_GET['conversation_id'] ?? 0);
        $after_id = (int)($_GET['after_id'] ?? 0);
        $new_msgs = [];
        $other_max_read = 0;
        $mutated = [];
        if ($conv_id > 0 && msg_can_access_conversation($pdo, $me, $conv_id)) {
            $new_msgs = msg_fetch_messages($pdo, $me, $conv_id, $after_id, 60, false);
            $st_seen = $pdo->prepare("SELECT COALESCE(MAX(last_read_message_id), 0) FROM conversation_participants WHERE conversation_id = ? AND user_id != ?");
            $st_seen->execute([$conv_id, $me['id']]);
            $other_max_read = (int)$st_seen->fetchColumn();
            if ($after_id > 0) {
                $st_mut = $pdo->prepare("
                    SELECT id, message, edited_at, deleted_at
                    FROM messages
                    WHERE conversation_id = ? AND id <= ?
                      AND (edited_at >= DATE_SUB(NOW(), INTERVAL 30 SECOND) OR deleted_at >= DATE_SUB(NOW(), INTERVAL 30 SECOND))
                ");
                $st_mut->execute([$conv_id, $after_id]);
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
            'conversations' => $convs,
            'messages' => $new_msgs,
            'other_max_read' => $other_max_read,
            'mutated' => $mutated,
            'total_unread' => $total_unread,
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
        $conv = msg_can_access_conversation($pdo, $me, $conv_id);
        if (!$conv) {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'دسترسی به این گفت‌وگو مجاز نیست.'], 403);
        }
        $messages = msg_fetch_messages($pdo, $me, $conv_id, 0, 100, false);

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
            'conversation' => [
                'id' => (int)$conv['id'],
                'type' => (string)$conv['type'],
                'title' => (string)($conv['title'] ?? ''),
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
            $aud_exts = ['mp3', 'm4a', 'ogg', 'wav', 'webm'];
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

        $st_ins = $pdo->prepare("
            INSERT INTO messages (conversation_id, sender_id, message, reply_to_id, attachment_path, attachment_name, attachment_type, attachment_size, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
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
        ]);
        $new_id = (int)$pdo->lastInsertId();

        $pdo->prepare("UPDATE conversations SET updated_at = NOW() WHERE id = ?")->execute([$conv_id]);
        $pdo->prepare("
            UPDATE conversation_participants
            SET last_read_message_id = GREATEST(COALESCE(last_read_message_id, 0), ?)
            WHERE conversation_id = ? AND user_id = ?
        ")->execute([$new_id, $conv_id, $me['id']]);

        $sent = msg_fetch_messages($pdo, $me, $conv_id, $new_id - 1, 5, false);
        msg_json([
            'status' => 'success',
            'success' => true,
            'conversation_id' => $conv_id,
            'message' => $sent[0] ?? null,
            'conversations' => msg_list_conversations($pdo, $me),
        ]);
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
        if ((int)$row['sender_id'] !== $me['id'] && $me['role'] !== 'supervisor') {
            msg_json(['status' => 'error', 'success' => false, 'message' => 'شما مجاز به حذف این پیام نیستید.'], 403);
        }
        $pdo->prepare("UPDATE messages SET deleted_at = NOW(), deleted_by = ? WHERE id = ?")->execute([$me['id'], $msg_id]);
        msg_json(['status' => 'success', 'success' => true, 'message_id' => $msg_id]);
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
            SELECT m.id, m.conversation_id, m.message, m.created_at, u.full_name AS sender_name, c.type, c.title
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
                    'sender_name' => (string)($r['sender_name'] ?? 'کاربر'),
                    'message' => mb_substr((string)$r['message'], 0, 120),
                    'created_at' => (string)$r['created_at'],
                ];
                if (count($hits) >= 25) break;
            }
        }
        msg_json(['status' => 'success', 'success' => true, 'results' => $hits]);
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
            $label = $r['type'] === 'private' ? ((string)($r['peer_name'] ?? 'کاربر') . ' (' . msg_role_label($r['peer_role'] ?? '') . ')') : ('گروه: ' . (string)($r['title'] ?? ''));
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
