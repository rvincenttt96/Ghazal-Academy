<?php
/**
 * Ghazal Academy — Internal Messenger Core (Phase 1)
 * Supports Private DMs, Auto-synced Class Groups, Custom Groups (Supervisor),
 * Attachments, Replies, Edit/Soft-Delete, Read Receipts, Search, and Strict RBAC.
 */

if (!function_exists('term_sql_teaching')) {
    require_once __DIR__ . '/../terms.php';
}

function msg_h($v) {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function msg_norm_search($s) {
    $s = mb_strtolower(trim((string)$s), 'UTF-8');
    $s = str_replace(
        ['ي', 'ك', 'ة', 'ؤ', 'إ', 'أ', '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹', '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'],
        ['ی', 'ک', 'ه', 'و', 'ا', 'ا', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9'],
        $s
    );
    return preg_replace('/\s+/u', ' ', $s);
}

function msg_has_column(PDO $pdo, $table, $column) {
    try {
        $st = $pdo->prepare("
            SELECT 1
            FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?
            LIMIT 1
        ");
        $st->execute([$table, $column]);
        return (bool)$st->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

function msg_ensure_schema(PDO $pdo) {
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS conversations (
                id INT AUTO_INCREMENT PRIMARY KEY,
                type VARCHAR(32) NOT NULL DEFAULT 'private',
                title VARCHAR(191) NULL DEFAULT NULL,
                class_id INT NULL DEFAULT NULL,
                created_by INT NULL DEFAULT NULL,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_conv_type (type),
                KEY idx_conv_class (class_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS conversation_participants (
                id INT AUTO_INCREMENT PRIMARY KEY,
                conversation_id INT NOT NULL,
                user_id INT NOT NULL,
                role VARCHAR(32) NULL DEFAULT NULL,
                last_read_message_id INT NOT NULL DEFAULT 0,
                is_muted TINYINT(1) NOT NULL DEFAULT 0,
                is_pinned TINYINT(1) NOT NULL DEFAULT 0,
                joined_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_cp_conv (conversation_id),
                KEY idx_cp_user (user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS messages (
                id INT AUTO_INCREMENT PRIMARY KEY,
                conversation_id INT NOT NULL,
                sender_id INT NOT NULL,
                message TEXT NULL,
                reply_to_id INT NULL DEFAULT NULL,
                attachment_path VARCHAR(255) NULL DEFAULT NULL,
                attachment_name VARCHAR(255) NULL DEFAULT NULL,
                attachment_type VARCHAR(32) NULL DEFAULT NULL,
                attachment_size INT NOT NULL DEFAULT 0,
                is_read TINYINT(1) NOT NULL DEFAULT 0,
                edited_at DATETIME NULL DEFAULT NULL,
                deleted_at DATETIME NULL DEFAULT NULL,
                deleted_by INT NULL DEFAULT NULL,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_msg_conv_id (conversation_id, id),
                KEY idx_msg_sender (sender_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // Upgrade existing legacy tables safely
        $conv_alters = [
            'title' => "ALTER TABLE conversations ADD COLUMN title VARCHAR(191) NULL DEFAULT NULL",
            'class_id' => "ALTER TABLE conversations ADD COLUMN class_id INT NULL DEFAULT NULL",
            'created_by' => "ALTER TABLE conversations ADD COLUMN created_by INT NULL DEFAULT NULL",
            'dm_key' => "ALTER TABLE conversations ADD COLUMN dm_key VARCHAR(64) NULL DEFAULT NULL",
            'updated_at' => "ALTER TABLE conversations ADD COLUMN updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP",
        ];
        foreach ($conv_alters as $col => $sql) {
            if (!msg_has_column($pdo, 'conversations', $col)) {
                try { $pdo->exec($sql); } catch (Throwable $e) {}
            }
        }
        // Ensure conversations.type can hold 'class_group' (in case it was ENUM('private','group'))
        try {
            $colInfo = $pdo->query("SHOW COLUMNS FROM conversations LIKE 'type'")->fetch(PDO::FETCH_ASSOC);
            if ($colInfo && stripos((string)($colInfo['Type'] ?? ''), 'enum') !== false && stripos((string)$colInfo['Type'], 'class_group') === false) {
                $pdo->exec("ALTER TABLE conversations MODIFY COLUMN type VARCHAR(32) NOT NULL DEFAULT 'private'");
            }
        } catch (Throwable $e) {}

        $cp_alters = [
            'last_read_message_id' => "ALTER TABLE conversation_participants ADD COLUMN last_read_message_id INT NOT NULL DEFAULT 0",
            'is_muted' => "ALTER TABLE conversation_participants ADD COLUMN is_muted TINYINT(1) NOT NULL DEFAULT 0",
            'is_pinned' => "ALTER TABLE conversation_participants ADD COLUMN is_pinned TINYINT(1) NOT NULL DEFAULT 0",
            'joined_at' => "ALTER TABLE conversation_participants ADD COLUMN joined_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP",
        ];
        foreach ($cp_alters as $col => $sql) {
            if (!msg_has_column($pdo, 'conversation_participants', $col)) {
                try { $pdo->exec($sql); } catch (Throwable $e) {}
            }
        }

        $msg_alters = [
            'reply_to_id' => "ALTER TABLE messages ADD COLUMN reply_to_id INT NULL DEFAULT NULL",
            'attachment_path' => "ALTER TABLE messages ADD COLUMN attachment_path VARCHAR(255) NULL DEFAULT NULL",
            'attachment_name' => "ALTER TABLE messages ADD COLUMN attachment_name VARCHAR(255) NULL DEFAULT NULL",
            'attachment_type' => "ALTER TABLE messages ADD COLUMN attachment_type VARCHAR(32) NULL DEFAULT NULL",
            'attachment_size' => "ALTER TABLE messages ADD COLUMN attachment_size INT NOT NULL DEFAULT 0",
            'duration_sec' => "ALTER TABLE messages ADD COLUMN duration_sec INT NOT NULL DEFAULT 0",
            'is_read' => "ALTER TABLE messages ADD COLUMN is_read TINYINT(1) NOT NULL DEFAULT 0",
            'edited_at' => "ALTER TABLE messages ADD COLUMN edited_at DATETIME NULL DEFAULT NULL",
            'deleted_at' => "ALTER TABLE messages ADD COLUMN deleted_at DATETIME NULL DEFAULT NULL",
            'deleted_by' => "ALTER TABLE messages ADD COLUMN deleted_by INT NULL DEFAULT NULL",
        ];
        foreach ($msg_alters as $col => $sql) {
            if (!msg_has_column($pdo, 'messages', $col)) {
                try { $pdo->exec($sql); } catch (Throwable $e) {}
            }
        }

        // Ensure unique (conversation_id, user_id) on conversation_participants so unread counts never double
        try {
            $has_uq_cp = (bool)$pdo->query("SHOW INDEX FROM conversation_participants WHERE Key_name = 'uq_cp_conv_user'")->fetch();
            if (!$has_uq_cp) {
                $pdo->exec("
                    DELETE cp1 FROM conversation_participants cp1
                    INNER JOIN conversation_participants cp2
                      ON cp1.conversation_id = cp2.conversation_id
                     AND cp1.user_id = cp2.user_id
                     AND cp1.id > cp2.id
                ");
                $pdo->exec("ALTER TABLE conversation_participants ADD UNIQUE KEY uq_cp_conv_user (conversation_id, user_id)");
            }
        } catch (Throwable $e) {}

        // Ensure unique dm_key on conversations so two users can NEVER have duplicate private DMs
        try {
            $has_uq_dm = (bool)$pdo->query("SHOW INDEX FROM conversations WHERE Key_name = 'uq_conv_dm_key'")->fetch();
            if (!$has_uq_dm) {
                msg_deduplicate_private_dms($pdo);
                $pdo->exec("ALTER TABLE conversations ADD UNIQUE KEY uq_conv_dm_key (dm_key)");
            }
        } catch (Throwable $e) {}
    } catch (Throwable $e) {
        error_log('msg_ensure_schema: ' . $e->getMessage());
    }
}

function msg_make_dm_key($u1, $u2) {
    $a = (int)$u1;
    $b = (int)$u2;
    if ($a < 1 || $b < 1 || $a === $b) return null;
    return 'dm:' . min($a, $b) . ':' . max($a, $b);
}

/**
 * Cleans up orphan 1-member DMs (with 0 messages), merges any duplicate private DMs for the same user pair,
 * and backfills conversations.dm_key.
 */
function msg_deduplicate_private_dms(PDO $pdo) {
    try {
        $rows = $pdo->query("
            SELECT c.id,
                   GROUP_CONCAT(DISTINCT cp.user_id ORDER BY cp.user_id SEPARATOR ',') AS uids,
                   (SELECT COUNT(*) FROM messages m WHERE m.conversation_id = c.id) AS msg_cnt
            FROM conversations c
            LEFT JOIN conversation_participants cp ON cp.conversation_id = c.id
            WHERE c.type = 'private'
            GROUP BY c.id
            ORDER BY c.id ASC
        ")->fetchAll(PDO::FETCH_ASSOC);

        $seen_keys = [];
        foreach ($rows as $r) {
            $cid = (int)$r['id'];
            $uids = array_values(array_filter(array_map('intval', explode(',', (string)($r['uids'] ?? '')))));
            $msg_cnt = (int)$r['msg_cnt'];
            if (count($uids) < 2) {
                if ($msg_cnt === 0) {
                    $pdo->prepare("DELETE FROM conversation_participants WHERE conversation_id = ?")->execute([$cid]);
                    $pdo->prepare("DELETE FROM conversations WHERE id = ?")->execute([$cid]);
                }
                continue;
            }
            if (count($uids) > 2) continue;
            $key = msg_make_dm_key($uids[0], $uids[1]);
            if (!$key) continue;
            if (!isset($seen_keys[$key])) {
                $seen_keys[$key] = $cid;
                $pdo->prepare("UPDATE conversations SET dm_key = ? WHERE id = ?")->execute([$key, $cid]);
            } else {
                // Merge duplicate private conversation into primary
                $primary = $seen_keys[$key];
                $pdo->prepare("UPDATE messages SET conversation_id = ? WHERE conversation_id = ?")->execute([$primary, $cid]);
                $pdo->prepare("DELETE FROM conversation_participants WHERE conversation_id = ?")->execute([$cid]);
                $pdo->prepare("DELETE FROM conversations WHERE id = ?")->execute([$cid]);
            }
        }
    } catch (Throwable $e) {
        error_log('msg_deduplicate_private_dms: ' . $e->getMessage());
    }
}

function msg_current_user(PDO $pdo) {
    $uid = (int)($_SESSION['user_id'] ?? 0);
    if ($uid < 1) {
        return null;
    }
    $st = $pdo->prepare("SELECT id, full_name, username, role, avatar FROM users WHERE id = ? AND IFNULL(is_deleted, 0) = 0 LIMIT 1");
    $st->execute([$uid]);
    $u = $st->fetch(PDO::FETCH_ASSOC);
    if (!$u) {
        return null;
    }
    $u['id'] = (int)$u['id'];
    $u['role'] = strtolower(trim((string)($u['role'] ?? '')));
    return $u;
}

function msg_role_label($role) {
    $r = strtolower(trim((string)$role));
    if ($r === 'bot' || $r === 'system_bot') return 'ربات رسمی';
    if ($r === 'supervisor') return 'سوپروایزر';
    if ($r === 'teacher') return 'استاد';
    if ($r === 'student') return 'زبان‌آموز';
    return $role;
}

function msg_bot_name() {
    return 'بات اطلاع‌رسانی غزال';
}

/**
 * Returns (or atomically creates) the single dedicated read-only Ghazal Notification Bot
 * conversation (`type = 'system_bot'`, `dm_key = 'bot:<user_id>'`) for a given user.
 */
function msg_get_or_create_bot_conv(PDO $pdo, $target_user_id) {
    $tid = (int)$target_user_id;
    if ($tid < 1) return 0;
    $bot_key = 'bot:' . $tid;
    $st = $pdo->prepare("SELECT id FROM conversations WHERE dm_key = ? LIMIT 1");
    $st->execute([$bot_key]);
    $conv_id = (int)$st->fetchColumn();
    if ($conv_id < 1) {
        try {
            $pdo->prepare("INSERT INTO conversations (type, dm_key, title, created_by, created_at) VALUES ('system_bot', ?, ?, 0, NOW())")
                ->execute([$bot_key, msg_bot_name()]);
            $conv_id = (int)$pdo->lastInsertId();
        } catch (Throwable $e) {
            $st->execute([$bot_key]);
            $conv_id = (int)$st->fetchColumn();
        }
    }
    if ($conv_id > 0) {
        $st_r = $pdo->prepare("SELECT role FROM users WHERE id = ? LIMIT 1");
        $st_r->execute([$tid]);
        $trole = strtolower(trim((string)($st_r->fetchColumn() ?: 'student')));
        try {
            $pdo->prepare("INSERT IGNORE INTO conversation_participants (conversation_id, user_id, role, joined_at) VALUES (?, ?, ?, NOW())")
                ->execute([$conv_id, $tid, $trole]);
        } catch (Throwable $e) {}
    }
    return $conv_id;
}

/**
 * Strict RBAC: Can $me start or send a private DM to $target?
 * - Supervisor: anyone (supervisor, teacher, student)
 * - Teacher: supervisors, teachers, or students in their active classes
 * - Student: ONLY supervisors or teachers of their active classes (NEVER other students)
 */
function msg_can_dm(PDO $pdo, array $me, array $target) {
    $my_id = (int)$me['id'];
    $target_id = (int)$target['id'];
    if ($my_id < 1 || $target_id < 1 || $my_id === $target_id) {
        return false;
    }
    $my_role = $me['role'];
    $t_role = strtolower(trim((string)($target['role'] ?? '')));

    if (!in_array($t_role, ['supervisor', 'teacher', 'student'], true)) {
        return false;
    }

    if ($my_role === 'supervisor') {
        return true;
    }

    if ($my_role === 'teacher') {
        if ($t_role === 'supervisor' || $t_role === 'teacher') {
            return true;
        }
        // Student must be in one of this teacher's active classes
        $st = $pdo->prepare("
            SELECT 1
            FROM classes c
            JOIN class_students cs ON cs.class_id = c.id
            WHERE c.teacher_id = ? AND cs.user_id = ?
              AND IFNULL(c.is_deleted, 0) = 0 AND IFNULL(c.is_archived, 0) = 0
            LIMIT 1
        ");
        $st->execute([$my_id, $target_id]);
        return (bool)$st->fetchColumn();
    }

    if ($my_role === 'student') {
        if ($t_role === 'supervisor') {
            return true;
        }
        if ($t_role === 'teacher') {
            $st = $pdo->prepare("
                SELECT 1
                FROM classes c
                JOIN class_students cs ON cs.class_id = c.id
                WHERE cs.user_id = ? AND c.teacher_id = ?
                  AND IFNULL(c.is_deleted, 0) = 0 AND IFNULL(c.is_archived, 0) = 0
                LIMIT 1
            ");
            $st->execute([$my_id, $target_id]);
            return (bool)$st->fetchColumn();
        }
        // Students cannot DM other students
        return false;
    }

    return false;
}

/**
 * Returns contacts the current user is permitted to start a DM with.
 */
function msg_allowed_contacts(PDO $pdo, array $me, $q = '') {
    $my_id = (int)$me['id'];
    $role = $me['role'];
    $rows = [];

    if ($role === 'supervisor') {
        $st = $pdo->prepare("
            SELECT id, full_name, username, role, avatar
            FROM users
            WHERE id != ? AND IFNULL(is_deleted, 0) = 0 AND role IN ('supervisor', 'teacher', 'student')
            ORDER BY FIELD(role, 'supervisor', 'teacher', 'student'), full_name ASC
        ");
        $st->execute([$my_id]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($role === 'teacher') {
        // Supervisors + other teachers + own active class students
        $st = $pdo->prepare("
            SELECT DISTINCT u.id, u.full_name, u.username, u.role, u.avatar
            FROM users u
            WHERE u.id != ? AND IFNULL(u.is_deleted, 0) = 0
              AND (
                  u.role IN ('supervisor', 'teacher')
                  OR (
                      u.role = 'student' AND EXISTS (
                          SELECT 1 FROM classes c
                          JOIN class_students cs ON cs.class_id = c.id
                          WHERE c.teacher_id = ? AND cs.user_id = u.id
                            AND IFNULL(c.is_deleted, 0) = 0 AND IFNULL(c.is_archived, 0) = 0
                      )
                  )
              )
            ORDER BY FIELD(u.role, 'supervisor', 'teacher', 'student'), u.full_name ASC
        ");
        $st->execute([$my_id, $my_id]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($role === 'student') {
        // Only supervisors + teachers of student's active classes
        $st = $pdo->prepare("
            SELECT DISTINCT u.id, u.full_name, u.username, u.role, u.avatar
            FROM users u
            WHERE u.id != ? AND IFNULL(u.is_deleted, 0) = 0
              AND (
                  u.role = 'supervisor'
                  OR (
                      u.role = 'teacher' AND EXISTS (
                          SELECT 1 FROM classes c
                          JOIN class_students cs ON cs.class_id = c.id
                          WHERE cs.user_id = ? AND c.teacher_id = u.id
                            AND IFNULL(c.is_deleted, 0) = 0 AND IFNULL(c.is_archived, 0) = 0
                      )
                  )
              )
            ORDER BY FIELD(u.role, 'teacher', 'supervisor'), u.full_name ASC
        ");
        $st->execute([$my_id, $my_id]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    }

    // Map existing private DMs so UI can show "چت باز" badge and prevent confusion across multi-role accounts
    $existing_dm_map = [];
    try {
        $st_dm = $pdo->prepare("
            SELECT cp2.user_id AS peer_id, c.id AS conv_id
            FROM conversations c
            JOIN conversation_participants cp1 ON cp1.conversation_id = c.id AND cp1.user_id = ?
            JOIN conversation_participants cp2 ON cp2.conversation_id = c.id AND cp2.user_id != ?
            WHERE c.type = 'private'
        ");
        $st_dm->execute([$my_id, $my_id]);
        foreach ($st_dm->fetchAll(PDO::FETCH_ASSOC) as $dmr) {
            $existing_dm_map[(int)$dmr['peer_id']] = (int)$dmr['conv_id'];
        }
    } catch (Throwable $e) {}

    $q_norm = msg_norm_search($q);
    $out = [];
    foreach ($rows as $r) {
        if ($q_norm !== '') {
            $hay = msg_norm_search(($r['full_name'] ?? '') . ' ' . ($r['username'] ?? '') . ' ' . msg_role_label($r['role'] ?? ''));
            if (mb_strpos($hay, $q_norm) === false) {
                continue;
            }
        }
        $uid = (int)$r['id'];
        $out[] = [
            'id' => $uid,
            'full_name' => (string)$r['full_name'],
            'username' => (string)($r['username'] ?? ''),
            'role' => (string)$r['role'],
            'role_label' => msg_role_label($r['role'] ?? ''),
            'avatar' => (string)($r['avatar'] ?? ''),
            'existing_conv_id' => (int)($existing_dm_map[$uid] ?? 0),
        ];
    }
    return $out;
}

/**
 * Auto-sync active teaching classes into `class_group` conversations and keep participants in sync.
 */
function msg_sync_class_groups(PDO $pdo, array $me) {
    $my_id = (int)$me['id'];
    $role = $me['role'];
    $term_sql = term_sql_teaching('t');

    if ($role === 'supervisor') {
        $sql = "
            SELECT c.id, c.title, c.teacher_id
            FROM classes c
            LEFT JOIN terms t ON c.term_id = t.id
            WHERE IFNULL(c.is_deleted, 0) = 0
              AND IFNULL(c.is_archived, 0) = 0
              AND ($term_sql OR c.term_id IS NULL)
            ORDER BY c.title ASC
        ";
        $classes = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($role === 'teacher') {
        $st = $pdo->prepare("
            SELECT c.id, c.title, c.teacher_id
            FROM classes c
            LEFT JOIN terms t ON c.term_id = t.id
            WHERE c.teacher_id = ?
              AND IFNULL(c.is_deleted, 0) = 0
              AND IFNULL(c.is_archived, 0) = 0
              AND ($term_sql OR c.term_id IS NULL)
            ORDER BY c.title ASC
        ");
        $st->execute([$my_id]);
        $classes = $st->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($role === 'student') {
        $st = $pdo->prepare("
            SELECT DISTINCT c.id, c.title, c.teacher_id
            FROM classes c
            JOIN class_students cs ON cs.class_id = c.id
            LEFT JOIN terms t ON c.term_id = t.id
            WHERE cs.user_id = ?
              AND IFNULL(c.is_deleted, 0) = 0
              AND IFNULL(c.is_archived, 0) = 0
              AND ($term_sql OR c.term_id IS NULL)
            ORDER BY c.title ASC
        ");
        $st->execute([$my_id]);
        $classes = $st->fetchAll(PDO::FETCH_ASSOC);
    } else {
        return;
    }

    if (!$classes) {
        return;
    }

    $class_ids = array_map(function ($c) { return (int)$c['id']; }, $classes);
    $ph = implode(',', array_fill(0, count($class_ids), '?'));

    // Load existing class_group conversations
    $existing_map = [];
    $st_ex = $pdo->prepare("SELECT id, class_id, title FROM conversations WHERE type = 'class_group' AND class_id IN ($ph)");
    $st_ex->execute($class_ids);
    foreach ($st_ex->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $existing_map[(int)$row['class_id']] = $row;
    }

    // Load enrolled students per class in one query
    $students_by_class = [];
    $st_cs = $pdo->prepare("SELECT class_id, user_id FROM class_students WHERE class_id IN ($ph)");
    $st_cs->execute($class_ids);
    foreach ($st_cs->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $students_by_class[(int)$row['class_id']][] = (int)$row['user_id'];
    }

    $ins_conv = $pdo->prepare("INSERT INTO conversations (type, title, class_id, created_at) VALUES ('class_group', ?, ?, NOW())");
    $upd_title = $pdo->prepare("UPDATE conversations SET title = ? WHERE id = ?");
    $get_parts = $pdo->prepare("SELECT user_id, role FROM conversation_participants WHERE conversation_id = ?");
    $ins_part = $pdo->prepare("INSERT IGNORE INTO conversation_participants (conversation_id, user_id, role) VALUES (?, ?, ?)");
    $del_part = $pdo->prepare("DELETE FROM conversation_participants WHERE conversation_id = ? AND user_id = ?");

    foreach ($classes as $c) {
        $cid = (int)$c['id'];
        $ctitle = trim((string)$c['title']) ?: ('کلاس #' . $cid);
        $tid = (int)$c['teacher_id'];

        if (isset($existing_map[$cid])) {
            $conv_id = (int)$existing_map[$cid]['id'];
            if ((string)$existing_map[$cid]['title'] !== $ctitle) {
                $upd_title->execute([$ctitle, $conv_id]);
            }
        } else {
            $ins_conv->execute([$ctitle, $cid]);
            $conv_id = (int)$pdo->lastInsertId();
        }

        // Desired participants: teacher + enrolled students (+ current supervisor if viewing)
        $desired = [];
        if ($tid > 0) {
            $desired[$tid] = 'teacher';
        }
        foreach ($students_by_class[$cid] ?? [] as $sid) {
            if ($sid > 0 && !isset($desired[$sid])) {
                $desired[$sid] = 'student';
            }
        }

        $get_parts->execute([$conv_id]);
        $current = [];
        foreach ($get_parts->fetchAll(PDO::FETCH_ASSOC) as $p) {
            $current[(int)$p['user_id']] = (string)($p['role'] ?? '');
        }

        // Add missing teacher/students
        foreach ($desired as $uid => $urole) {
            if (!isset($current[$uid])) {
                try { $ins_part->execute([$conv_id, $uid, $urole]); } catch (Throwable $e) {}
            }
        }
        // Ensure current supervisor is attached so unread/pin/mute work cleanly
        if ($role === 'supervisor' && !isset($current[$my_id])) {
            try { $ins_part->execute([$conv_id, $my_id, 'supervisor']); } catch (Throwable $e) {}
        }

        // Remove students who left this class (never remove supervisors)
        foreach ($current as $uid => $urole) {
            if ($urole === 'supervisor') continue;
            if (!isset($desired[$uid])) {
                try { $del_part->execute([$conv_id, $uid]); } catch (Throwable $e) {}
            }
        }
    }
}

function msg_get_or_create_dm(PDO $pdo, array $me, $target_id) {
    $target_id = (int)$target_id;
    $st_t = $pdo->prepare("SELECT id, full_name, username, role, avatar FROM users WHERE id = ? AND IFNULL(is_deleted, 0) = 0 LIMIT 1");
    $st_t->execute([$target_id]);
    $target = $st_t->fetch(PDO::FETCH_ASSOC);
    if (!$target) {
        throw new Exception('کاربر مورد نظر یافت نشد.');
    }
    if (!msg_can_dm($pdo, $me, $target)) {
        throw new Exception('شما مجاز به شروع گفت‌وگوی خصوصی با این کاربر نیستید.');
    }

    $my_id = (int)$me['id'];
    $dm_key = msg_make_dm_key($my_id, $target_id);

    // 1. Fast deterministic lookup by dm_key
    if ($dm_key) {
        $st_k = $pdo->prepare("SELECT id FROM conversations WHERE dm_key = ? LIMIT 1");
        $st_k->execute([$dm_key]);
        $existing = $st_k->fetchColumn();
        if ($existing) {
            $conv_id = (int)$existing;
            $ins_p = $pdo->prepare("INSERT IGNORE INTO conversation_participants (conversation_id, user_id, role) VALUES (?, ?, ?)");
            $ins_p->execute([$conv_id, $my_id, $me['role']]);
            $ins_p->execute([$conv_id, $target_id, strtolower((string)$target['role'])]);
            return $conv_id;
        }
    }

    // 2. Fallback join lookup for any legacy private DM missing dm_key
    $st = $pdo->prepare("
        SELECT c.id
        FROM conversations c
        JOIN conversation_participants cp1 ON cp1.conversation_id = c.id AND cp1.user_id = ?
        JOIN conversation_participants cp2 ON cp2.conversation_id = c.id AND cp2.user_id = ?
        WHERE c.type = 'private'
        ORDER BY c.id ASC
        LIMIT 1
    ");
    $st->execute([$my_id, $target_id]);
    $existing = $st->fetchColumn();
    if ($existing) {
        $conv_id = (int)$existing;
        if ($dm_key) {
            try { $pdo->prepare("UPDATE conversations SET dm_key = ? WHERE id = ? AND dm_key IS NULL")->execute([$dm_key, $conv_id]); } catch (Throwable $e) {}
        }
        return $conv_id;
    }

    // 3. Atomic race-safe create with UNIQUE dm_key
    try {
        $pdo->prepare("INSERT INTO conversations (type, dm_key, created_by, created_at) VALUES ('private', ?, ?, NOW())")
            ->execute([$dm_key, $my_id]);
        $conv_id = (int)$pdo->lastInsertId();
    } catch (Throwable $e) {
        if ($dm_key) {
            $st_k = $pdo->prepare("SELECT id FROM conversations WHERE dm_key = ? LIMIT 1");
            $st_k->execute([$dm_key]);
            $conv_id = (int)$st_k->fetchColumn();
            if ($conv_id > 0) return $conv_id;
        }
        throw $e;
    }

    $ins = $pdo->prepare("INSERT IGNORE INTO conversation_participants (conversation_id, user_id, role) VALUES (?, ?, ?)");
    $ins->execute([$conv_id, $my_id, $me['role']]);
    $ins->execute([$conv_id, $target_id, strtolower((string)$target['role'])]);
    return $conv_id;
}

function msg_can_access_conversation(PDO $pdo, array $me, $conv_id) {
    $conv_id = (int)$conv_id;
    $my_id = (int)$me['id'];
    if ($conv_id < 1 || $my_id < 1) {
        return null;
    }
    $st = $pdo->prepare("SELECT id, type, title, class_id, created_by FROM conversations WHERE id = ? LIMIT 1");
    $st->execute([$conv_id]);
    $conv = $st->fetch(PDO::FETCH_ASSOC);
    if (!$conv) {
        return null;
    }

    $st_p = $pdo->prepare("SELECT id, last_read_message_id, is_muted, is_pinned FROM conversation_participants WHERE conversation_id = ? AND user_id = ? LIMIT 1");
    $st_p->execute([$conv_id, $my_id]);
    $part = $st_p->fetch(PDO::FETCH_ASSOC);

    if ($part) {
        $conv['participant'] = $part;
        return $conv;
    }

    // Supervisor can always access class_group conversations
    if ($me['role'] === 'supervisor' && $conv['type'] === 'class_group') {
        try {
            $pdo->prepare("INSERT IGNORE INTO conversation_participants (conversation_id, user_id, role) VALUES (?, ?, 'supervisor')")->execute([$conv_id, $my_id]);
        } catch (Throwable $e) {}
        $conv['participant'] = ['last_read_message_id' => 0, 'is_muted' => 0, 'is_pinned' => 0];
        return $conv;
    }

    return null;
}

function msg_list_conversations(PDO $pdo, array $me) {
    $my_id = (int)$me['id'];
    $term_sql = term_sql_teaching('t');

    $st = $pdo->prepare("
        SELECT c.id, c.type, c.title, c.class_id, c.created_at, c.updated_at,
               cp.last_read_message_id, cp.is_muted, cp.is_pinned
        FROM conversations c
        JOIN conversation_participants cp ON cp.conversation_id = c.id AND cp.user_id = ?
        LEFT JOIN classes cl ON c.type = 'class_group' AND cl.id = c.class_id
        LEFT JOIN terms t ON cl.term_id = t.id
        WHERE c.type != 'class_group'
           OR (cl.id IS NOT NULL AND IFNULL(cl.is_deleted, 0) = 0 AND IFNULL(cl.is_archived, 0) = 0 AND ($term_sql OR cl.term_id IS NULL))
        ORDER BY cp.is_pinned DESC, COALESCE(c.updated_at, c.created_at) DESC, c.id DESC
    ");
    $st->execute([$my_id]);
    $convs = $st->fetchAll(PDO::FETCH_ASSOC);
    if (!$convs) {
        return [];
    }

    $conv_ids = array_map(function ($c) { return (int)$c['id']; }, $convs);
    $ph = implode(',', array_fill(0, count($conv_ids), '?'));

    // Batch load participants
    $parts_by_conv = [];
    $st_p = $pdo->prepare("
        SELECT cp.conversation_id, cp.user_id, cp.last_read_message_id, u.full_name, u.username, u.role, u.avatar
        FROM conversation_participants cp
        JOIN users u ON u.id = cp.user_id
        WHERE cp.conversation_id IN ($ph)
    ");
    $st_p->execute($conv_ids);
    foreach ($st_p->fetchAll(PDO::FETCH_ASSOC) as $p) {
        $parts_by_conv[(int)$p['conversation_id']][] = $p;
    }

    // Batch load last message per conversation
    $last_by_conv = [];
    $st_last = $pdo->prepare("
        SELECT m.id, m.conversation_id, m.sender_id, m.message, m.attachment_type, m.attachment_name, m.deleted_at, m.created_at,
               u.full_name AS sender_name
        FROM messages m
        JOIN (
            SELECT conversation_id, MAX(id) AS max_id
            FROM messages
            WHERE conversation_id IN ($ph)
            GROUP BY conversation_id
        ) mx ON mx.max_id = m.id
        LEFT JOIN users u ON u.id = m.sender_id
    ");
    $st_last->execute($conv_ids);
    foreach ($st_last->fetchAll(PDO::FETCH_ASSOC) as $m) {
        $last_by_conv[(int)$m['conversation_id']] = $m;
    }

    // Batch load unread counts per conversation
    $unread_by_conv = [];
    $st_u = $pdo->prepare("
        SELECT m.conversation_id, COUNT(*) AS cnt
        FROM messages m
        JOIN conversation_participants cp ON cp.conversation_id = m.conversation_id AND cp.user_id = ?
        WHERE m.conversation_id IN ($ph)
          AND m.sender_id != ?
          AND m.deleted_at IS NULL
          AND m.id > COALESCE(cp.last_read_message_id, 0)
        GROUP BY m.conversation_id
    ");
    $st_u->execute(array_merge([$my_id], $conv_ids, [$my_id]));
    foreach ($st_u->fetchAll(PDO::FETCH_ASSOC) as $u) {
        $unread_by_conv[(int)$u['conversation_id']] = (int)$u['cnt'];
    }

    // Batch load class teacher names for class_group subtitle
    $class_ids = [];
    foreach ($convs as $c) {
        if (!empty($c['class_id'])) $class_ids[] = (int)$c['class_id'];
    }
    $class_meta = [];
    if ($class_ids) {
        $cph = implode(',', array_fill(0, count($class_ids), '?'));
        $st_cm = $pdo->prepare("
            SELECT c.id, c.title, u.full_name AS teacher_name
            FROM classes c
            LEFT JOIN users u ON u.id = c.teacher_id
            WHERE c.id IN ($cph)
        ");
        $st_cm->execute($class_ids);
        foreach ($st_cm->fetchAll(PDO::FETCH_ASSOC) as $cm) {
            $class_meta[(int)$cm['id']] = $cm;
        }
    }

    $out = [];
    foreach ($convs as $c) {
        $cid = (int)$c['id'];
        $type = (string)$c['type'];
        $parts = $parts_by_conv[$cid] ?? [];
        $last = $last_by_conv[$cid] ?? null;

        $display_title = trim((string)($c['title'] ?? ''));
        $subtitle = '';
        $teacher_name = '';
        $avatar = '';
        $peer_id = 0;
        $peer_role = '';
        $peer_username = '';

        if ($type === 'system_bot') {
            $display_title = msg_bot_name();
            $subtitle = 'اطلاع‌رسانی خودکار آموزشگاه';
        } elseif ($type === 'private') {
            foreach ($parts as $p) {
                if ((int)$p['user_id'] !== $my_id) {
                    $peer_id = (int)$p['user_id'];
                    $peer_role = (string)$p['role'];
                    $peer_username = (string)($p['username'] ?? '');
                    $display_title = (string)$p['full_name'];
                    $subtitle = msg_role_label($peer_role);
                    $avatar = (string)($p['avatar'] ?? '');
                    break;
                }
            }
            if ($display_title === '') {
                continue; // skip broken orphan DM
            }
        } elseif ($type === 'class_group') {
            $cm = $class_meta[(int)($c['class_id'] ?? 0)] ?? null;
            if ($display_title === '' && $cm) $display_title = (string)$cm['title'];
            $teacher_name = $cm ? trim((string)($cm['teacher_name'] ?? '')) : '';
            $subtitle = count($parts) . ' عضو';
        } else {
            if ($display_title === '') $display_title = 'گروه #' . $cid;
            $subtitle = count($parts) . ' عضو';
        }

        $preview = '';
        $last_time = '';
        $last_ts = 0;
        if ($last) {
            if (!empty($last['deleted_at'])) {
                $preview = 'پیام حذف شده است';
            } elseif (!empty($last['attachment_type'])) {
                $lbl = $last['attachment_type'] === 'image' ? 'تصویر' : ($last['attachment_type'] === 'audio' ? 'فایل صوتی' : 'فایل پیوست');
                $txt = trim((string)($last['message'] ?? ''));
                $preview = $txt !== '' ? ($lbl . ': ' . $txt) : $lbl;
            } else {
                $preview = trim((string)($last['message'] ?? ''));
            }
            if ($type !== 'private' && $type !== 'system_bot') {
                if ((int)$last['sender_id'] === 0) {
                    $preview = msg_bot_name() . ': ' . $preview;
                } elseif (!empty($last['sender_name'])) {
                    $prefix = ((int)$last['sender_id'] === $my_id) ? 'شما' : (string)$last['sender_name'];
                    $preview = $prefix . ': ' . $preview;
                }
            }
            if (mb_strlen($preview) > 64) {
                $preview = mb_substr($preview, 0, 64) . '…';
            }
            $last_time = (string)$last['created_at'];
            $last_ts = strtotime($last_time) ?: 0;
        } else {
            $last_ts = strtotime((string)($c['updated_at'] ?: $c['created_at'])) ?: 0;
        }

        $out[] = [
            'id' => $cid,
            'type' => $type,
            'is_bot' => ($type === 'system_bot'),
            'is_readonly' => ($type === 'system_bot'),
            'title' => $display_title,
            'subtitle' => $subtitle,
            'teacher_name' => $teacher_name,
            'avatar' => $avatar,
            'peer_id' => $peer_id,
            'peer_role' => $peer_role,
            'peer_role_label' => $peer_role ? msg_role_label($peer_role) : '',
            'peer_username' => $peer_username,
            'class_id' => (int)($c['class_id'] ?? 0),
            'member_count' => count($parts),
            'unread' => (int)($unread_by_conv[$cid] ?? 0),
            'is_pinned' => (int)$c['is_pinned'] === 1,
            'is_muted' => (int)$c['is_muted'] === 1,
            'last_message' => $preview,
            'last_time' => $last_time,
            'last_ts' => $last_ts,
        ];
    }

    // Detect duplicate peer names (e.g. a staff member with separate teacher & supervisor accounts)
    $name_counts = [];
    foreach ($out as $row) {
        if ($row['type'] === 'private') {
            $nk = msg_norm_search($row['title']);
            $name_counts[$nk] = ($name_counts[$nk] ?? 0) + 1;
        }
    }
    foreach ($out as &$row) {
        if ($row['type'] === 'private') {
            $nk = msg_norm_search($row['title']);
            $row['has_dup_name'] = (($name_counts[$nk] ?? 0) > 1);
        } else {
            $row['has_dup_name'] = false;
        }
    }
    unset($row);

    usort($out, function ($a, $b) {
        if ($a['is_pinned'] !== $b['is_pinned']) {
            return $a['is_pinned'] ? -1 : 1;
        }
        if ($a['last_ts'] !== $b['last_ts']) {
            return $b['last_ts'] <=> $a['last_ts'];
        }
        return $b['id'] <=> $a['id'];
    });

    return $out;
}

function msg_fetch_messages(PDO $pdo, array $me, $conv_id, $after_id = 0, $limit = 80, $readonly = false, $before_id = 0) {
    $conv_id = (int)$conv_id;
    $my_id = (int)$me['id'];
    $after_id = (int)$after_id;
    $before_id = (int)$before_id;
    $limit = max(1, min(150, (int)$limit));

    if ($after_id > 0) {
        $st = $pdo->prepare("
            SELECT m.*, u.full_name AS sender_name, u.role AS sender_role, u.avatar AS sender_avatar,
                   r.message AS reply_message, r.attachment_type AS reply_attachment_type, r.deleted_at AS reply_deleted_at,
                   ru.full_name AS reply_sender_name
            FROM messages m
            LEFT JOIN users u ON u.id = m.sender_id
            LEFT JOIN messages r ON r.id = m.reply_to_id
            LEFT JOIN users ru ON ru.id = r.sender_id
            WHERE m.conversation_id = ? AND m.id > ?
            ORDER BY m.id ASC
            LIMIT $limit
        ");
        $st->execute([$conv_id, $after_id]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($before_id > 0) {
        $st = $pdo->prepare("
            SELECT * FROM (
                SELECT m.*, u.full_name AS sender_name, u.role AS sender_role, u.avatar AS sender_avatar,
                       r.message AS reply_message, r.attachment_type AS reply_attachment_type, r.deleted_at AS reply_deleted_at,
                       ru.full_name AS reply_sender_name
                FROM messages m
                LEFT JOIN users u ON u.id = m.sender_id
                LEFT JOIN messages r ON r.id = m.reply_to_id
                LEFT JOIN users ru ON ru.id = r.sender_id
                WHERE m.conversation_id = ? AND m.id < ?
                ORDER BY m.id DESC
                LIMIT $limit
            ) sub
            ORDER BY sub.id ASC
        ");
        $st->execute([$conv_id, $before_id]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $st = $pdo->prepare("
            SELECT * FROM (
                SELECT m.*, u.full_name AS sender_name, u.role AS sender_role, u.avatar AS sender_avatar,
                       r.message AS reply_message, r.attachment_type AS reply_attachment_type, r.deleted_at AS reply_deleted_at,
                       ru.full_name AS reply_sender_name
                FROM messages m
                LEFT JOIN users u ON u.id = m.sender_id
                LEFT JOIN messages r ON r.id = m.reply_to_id
                LEFT JOIN users ru ON ru.id = r.sender_id
                WHERE m.conversation_id = ?
                ORDER BY m.id DESC
                LIMIT $limit
            ) sub
            ORDER BY sub.id ASC
        ");
        $st->execute([$conv_id]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    }

    // Max read receipt from other participants
    $st_seen = $pdo->prepare("
        SELECT COALESCE(MAX(last_read_message_id), 0)
        FROM conversation_participants
        WHERE conversation_id = ? AND user_id != ?
    ");
    $st_seen->execute([$conv_id, $my_id]);
    $other_max_read = (int)$st_seen->fetchColumn();

    // Mark as read for current user
    $max_id = 0;
    foreach ($rows as $r) {
        if ((int)$r['id'] > $max_id) $max_id = (int)$r['id'];
    }
    if (!$readonly && $max_id > 0) {
        $pdo->prepare("
            UPDATE conversation_participants
            SET last_read_message_id = GREATEST(COALESCE(last_read_message_id, 0), ?)
            WHERE conversation_id = ? AND user_id = ?
        ")->execute([$max_id, $conv_id, $my_id]);
        $pdo->prepare("
            UPDATE messages SET is_read = 1
            WHERE conversation_id = ? AND sender_id != ? AND id <= ?
        ")->execute([$conv_id, $my_id, $max_id]);
    }

    $out = [];
    foreach ($rows as $r) {
        $mid = (int)$r['id'];
        $sid = (int)$r['sender_id'];
        $is_bot_msg = ($sid === 0);
        $is_mine = (!$is_bot_msg && $sid === $my_id);
        $is_deleted = !empty($r['deleted_at']);
        $reply = null;
        if (!empty($r['reply_to_id'])) {
            $rtxt = !empty($r['reply_deleted_at'])
                ? 'پیام حذف شده'
                : (trim((string)($r['reply_message'] ?? '')) ?: (!empty($r['reply_attachment_type']) ? 'فایل پیوست' : ''));
            if (mb_strlen($rtxt) > 90) $rtxt = mb_substr($rtxt, 0, 90) . '…';
            $reply = [
                'id' => (int)$r['reply_to_id'],
                'sender_name' => !empty($r['reply_sender_name']) ? (string)$r['reply_sender_name'] : msg_bot_name(),
                'text' => $rtxt,
            ];
        }
        $dur_sec = $is_deleted ? 0 : (int)($r['duration_sec'] ?? 0);
        $dur_hint = '';
        if ($dur_sec > 0) {
            $dur_hint = floor($dur_sec / 60) . ':' . str_pad((string)($dur_sec % 60), 2, '0', STR_PAD_LEFT);
        }
        $att_ext = (!$is_deleted && !empty($r['attachment_path']))
            ? strtolower((string)pathinfo((string)$r['attachment_path'], PATHINFO_EXTENSION))
            : '';
        $out[] = [
            'id' => $mid,
            'conversation_id' => $conv_id,
            'sender_id' => $sid,
            'is_bot' => $is_bot_msg,
            'sender_name' => $is_bot_msg ? msg_bot_name() : (string)($r['sender_name'] ?? 'کاربر'),
            'sender_role' => $is_bot_msg ? 'bot' : (string)($r['sender_role'] ?? ''),
            'sender_role_label' => $is_bot_msg ? 'ربات رسمی' : msg_role_label($r['sender_role'] ?? ''),
            'sender_avatar' => $is_bot_msg ? '' : (string)($r['sender_avatar'] ?? ''),
            'is_mine' => $is_mine,
            'message' => $is_deleted ? '' : (string)($r['message'] ?? ''),
            'attachment_path' => $is_deleted ? '' : (string)($r['attachment_path'] ?? ''),
            'media_url' => (!$is_deleted && !empty($r['attachment_path'])) ? ('message-media.php?id=' . $mid) : '',
            'attachment_name' => $is_deleted ? '' : (string)($r['attachment_name'] ?? ''),
            'attachment_type' => $is_deleted ? '' : (string)($r['attachment_type'] ?? ''),
            'attachment_ext' => $att_ext,
            'attachment_size' => $is_deleted ? 0 : (int)($r['attachment_size'] ?? 0),
            'duration_sec' => $dur_sec,
            'duration_hint' => $dur_hint,
            'reply' => $reply,
            'is_edited' => !$is_deleted && !empty($r['edited_at']),
            'is_deleted' => $is_deleted,
            'is_seen' => $is_mine && ($mid <= $other_max_read || (int)($r['is_read'] ?? 0) === 1),
            'can_edit' => !$readonly && !$is_deleted && $is_mine,
            'can_delete' => !$readonly && !$is_deleted && $is_mine,
            'created_at' => (string)$r['created_at'],
            'time_hm' => date('H:i', strtotime((string)$r['created_at']) ?: time()),
        ];
    }
    return $out;
}

function msg_total_unread(PDO $pdo, $user_id) {
    $user_id = (int)$user_id;
    if ($user_id < 1) return 0;
    try {
        $term_sql = term_sql_teaching('t');
        $st = $pdo->prepare("
            SELECT COUNT(*)
            FROM messages m
            JOIN conversation_participants cp ON cp.conversation_id = m.conversation_id AND cp.user_id = ?
            JOIN conversations c ON c.id = m.conversation_id
            LEFT JOIN classes cl ON c.type = 'class_group' AND cl.id = c.class_id
            LEFT JOIN terms t ON cl.term_id = t.id
            WHERE m.sender_id != ?
              AND m.deleted_at IS NULL
              AND IFNULL(cp.is_muted, 0) = 0
              AND m.id > COALESCE(cp.last_read_message_id, 0)
              AND (c.type != 'class_group' OR (cl.id IS NOT NULL AND IFNULL(cl.is_deleted, 0) = 0 AND IFNULL(cl.is_archived, 0) = 0 AND ($term_sql OR cl.term_id IS NULL)))
        ");
        $st->execute([$user_id, $user_id]);
        return (int)$st->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

/* ==========================================================================
 * Phase 2-A: Targeted Supervisor Broadcasts with Mandatory Read-Ack
 * ========================================================================== */

function msg_broadcast_ensure_schema(PDO $pdo) {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS messenger_broadcasts (
                id INT AUTO_INCREMENT PRIMARY KEY,
                sender_id INT NOT NULL,
                title VARCHAR(191) NOT NULL,
                body TEXT NOT NULL,
                target_type VARCHAR(40) NOT NULL DEFAULT 'all_teachers',
                target_value VARCHAR(191) NULL DEFAULT NULL,
                target_label VARCHAR(191) NULL DEFAULT NULL,
                require_ack TINYINT(1) NOT NULL DEFAULT 1,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_br_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS messenger_broadcast_recipients (
                id INT AUTO_INCREMENT PRIMARY KEY,
                broadcast_id INT NOT NULL,
                user_id INT NOT NULL,
                acked_at DATETIME NULL DEFAULT NULL,
                reminded_at DATETIME NULL DEFAULT NULL,
                UNIQUE KEY uq_br_user (broadcast_id, user_id),
                KEY idx_br_uid (user_id, acked_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    } catch (Throwable $e) {
        error_log('msg_broadcast_ensure_schema: ' . $e->getMessage());
    }
}

function msg_broadcast_resolve_recipients(PDO $pdo, $target_type, $target_value = '') {
    $term_sql = term_sql_teaching('t');
    $ids = [];
    $label = '';

    if ($target_type === 'all_teachers') {
        $ids = $pdo->query("SELECT id FROM users WHERE role = 'teacher' AND IFNULL(is_deleted, 0) = 0")->fetchAll(PDO::FETCH_COLUMN);
        $label = 'همه اساتید';
    } elseif ($target_type === 'no_voice_teachers') {
        $st = $pdo->query("
            SELECT DISTINCT c.teacher_id
            FROM classes c
            LEFT JOIN terms t ON c.term_id = t.id
            WHERE IFNULL(c.is_deleted, 0) = 0 AND IFNULL(c.is_archived, 0) = 0
              AND ($term_sql OR c.term_id IS NULL)
              AND c.teacher_id > 0
              AND NOT EXISTS (
                  SELECT 1 FROM term_plan_voice v
                  WHERE v.class_id = c.id AND IFNULL(v.is_deleted, 0) = 0
              )
        ");
        $ids = $st ? $st->fetchAll(PDO::FETCH_COLUMN) : [];
        $label = 'اساتید بدون ویس پلن کلی';
    } elseif ($target_type === 'class') {
        $cid = (int)$target_value;
        $st_c = $pdo->prepare("SELECT id, title, teacher_id FROM classes WHERE id = ? AND IFNULL(is_deleted, 0) = 0 LIMIT 1");
        $st_c->execute([$cid]);
        $c = $st_c->fetch(PDO::FETCH_ASSOC);
        if ($c) {
            if ((int)$c['teacher_id'] > 0) $ids[] = (int)$c['teacher_id'];
            $st_s = $pdo->prepare("SELECT user_id FROM class_students WHERE class_id = ?");
            $st_s->execute([$cid]);
            foreach ($st_s->fetchAll(PDO::FETCH_COLUMN) as $sid) $ids[] = (int)$sid;
            $label = 'کلاس ' . (string)$c['title'];
        }
    } elseif ($target_type === 'level') {
        $lvl = trim((string)$target_value);
        if ($lvl !== '') {
            $st_c = $pdo->prepare("
                SELECT c.id, c.teacher_id
                FROM classes c
                LEFT JOIN terms t ON c.term_id = t.id
                WHERE IFNULL(c.is_deleted, 0) = 0 AND IFNULL(c.is_archived, 0) = 0
                  AND ($term_sql OR c.term_id IS NULL)
                  AND TRIM(c.title) = ?
            ");
            $st_c->execute([$lvl]);
            $cids = [];
            foreach ($st_c->fetchAll(PDO::FETCH_ASSOC) as $c) {
                $cids[] = (int)$c['id'];
                if ((int)$c['teacher_id'] > 0) $ids[] = (int)$c['teacher_id'];
            }
            if ($cids) {
                $ph = implode(',', array_fill(0, count($cids), '?'));
                $st_s = $pdo->prepare("SELECT user_id FROM class_students WHERE class_id IN ($ph)");
                $st_s->execute($cids);
                foreach ($st_s->fetchAll(PDO::FETCH_COLUMN) as $sid) $ids[] = (int)$sid;
            }
            $label = 'لول ' . $lvl;
        }
    } elseif ($target_type === 'all_students') {
        $st = $pdo->query("
            SELECT DISTINCT cs.user_id
            FROM class_students cs
            JOIN classes c ON c.id = cs.class_id
            LEFT JOIN terms t ON c.term_id = t.id
            WHERE IFNULL(c.is_deleted, 0) = 0 AND IFNULL(c.is_archived, 0) = 0
              AND ($term_sql OR c.term_id IS NULL)
        ");
        $ids = $st ? $st->fetchAll(PDO::FETCH_COLUMN) : [];
        $label = 'همه زبان‌آموزان فعال';
    }

    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), function ($v) { return $v > 0; })));
    return [$ids, $label];
}

function msg_user_pending_broadcasts(PDO $pdo, $user_id) {
    msg_broadcast_ensure_schema($pdo);
    $st = $pdo->prepare("
        SELECT b.id, b.title, b.body, b.require_ack, b.created_at, u.full_name AS sender_name
        FROM messenger_broadcast_recipients r
        JOIN messenger_broadcasts b ON b.id = r.broadcast_id
        LEFT JOIN users u ON u.id = b.sender_id
        WHERE r.user_id = ? AND r.acked_at IS NULL
        ORDER BY b.id DESC
        LIMIT 10
    ");
    $st->execute([(int)$user_id]);
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $out[] = [
            'id' => (int)$row['id'],
            'title' => (string)$row['title'],
            'body' => (string)$row['body'],
            'require_ack' => (int)$row['require_ack'] === 1,
            'sender_name' => (string)($row['sender_name'] ?: 'سوپروایزر'),
            'created_at' => (string)$row['created_at'],
        ];
    }
    return $out;
}

function msg_list_broadcasts_supervisor(PDO $pdo) {
    msg_broadcast_ensure_schema($pdo);
    $st = $pdo->query("
        SELECT b.id, b.title, b.body, b.target_type, b.target_label, b.require_ack, b.created_at,
               u.full_name AS sender_name,
               COUNT(r.id) AS total_cnt,
               SUM(CASE WHEN r.acked_at IS NOT NULL THEN 1 ELSE 0 END) AS acked_cnt
        FROM messenger_broadcasts b
        LEFT JOIN users u ON u.id = b.sender_id
        LEFT JOIN messenger_broadcast_recipients r ON r.broadcast_id = b.id
        GROUP BY b.id
        ORDER BY b.id DESC
        LIMIT 40
    ");
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $tot = (int)$row['total_cnt'];
        $ack = (int)$row['acked_cnt'];
        $out[] = [
            'id' => (int)$row['id'],
            'title' => (string)$row['title'],
            'body' => (string)$row['body'],
            'target_label' => (string)($row['target_label'] ?: $row['target_type']),
            'require_ack' => (int)$row['require_ack'] === 1,
            'sender_name' => (string)($row['sender_name'] ?: 'سوپروایزر'),
            'total_count' => $tot,
            'acked_count' => $ack,
            'unacked_count' => max(0, $tot - $ack),
            'created_at' => (string)$row['created_at'],
        ];
    }
    return $out;
}

/* ==========================================================================
 * Phase 2-B: Scheduled Messages & Automatic System Notices (Not Replacing SMS)
 * ========================================================================== */

function msg_tehran_now() {
    try {
        $dt = new DateTime('now', new DateTimeZone('Asia/Tehran'));
        return $dt->format('Y-m-d H:i:s');
    } catch (Throwable $e) {
        return date('Y-m-d H:i:s');
    }
}

function msg_scheduled_ensure_schema(PDO $pdo) {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS messenger_scheduled_messages (
                id INT AUTO_INCREMENT PRIMARY KEY,
                sender_id INT NOT NULL,
                mode VARCHAR(20) NOT NULL DEFAULT 'conversation',
                conversation_id INT NULL DEFAULT NULL,
                bcast_target_type VARCHAR(40) NULL DEFAULT NULL,
                bcast_target_value VARCHAR(191) NULL DEFAULT NULL,
                target_label VARCHAR(191) NULL DEFAULT NULL,
                title VARCHAR(191) NULL DEFAULT NULL,
                body TEXT NOT NULL,
                require_ack TINYINT(1) NOT NULL DEFAULT 1,
                send_at DATETIME NOT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'pending',
                sent_at DATETIME NULL DEFAULT NULL,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_sched_due (status, send_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    } catch (Throwable $e) {
        error_log('msg_scheduled_ensure_schema: ' . $e->getMessage());
    }
}

function msg_process_due_scheduled(PDO $pdo) {
    static $ran = false;
    if ($ran) return 0;
    $ran = true;
    msg_scheduled_ensure_schema($pdo);
    $now = msg_tehran_now();
    $dispatched = 0;

    try {
        $st = $pdo->prepare("
            SELECT * FROM messenger_scheduled_messages
            WHERE status = 'pending' AND send_at <= ?
            ORDER BY send_at ASC
            LIMIT 10
        ");
        $st->execute([$now]);
        $due = $st->fetchAll(PDO::FETCH_ASSOC);
        if (!$due) return 0;

        if (!function_exists('push_notify_users')) {
            @require_once __DIR__ . '/web-push.php';
        }

        foreach ($due as $row) {
            $sid = (int)$row['id'];
            // Atomic claim to prevent duplicate delivery on concurrent requests
            $claim = $pdo->prepare("UPDATE messenger_scheduled_messages SET status = 'sending' WHERE id = ? AND status = 'pending'");
            $claim->execute([$sid]);
            if ($claim->rowCount() === 0) continue;

            $sender_id = (int)$row['sender_id'];
            $body = trim((string)$row['body']);
            $mode = (string)$row['mode'];

            try {
                if ($mode === 'broadcast') {
                    msg_broadcast_ensure_schema($pdo);
                    $title = trim((string)$row['title']) ?: 'اطلاعیه زمان‌بندی‌شده';
                    $btype = (string)($row['bcast_target_type'] ?: 'all_teachers');
                    $bval = (string)($row['bcast_target_value'] ?? '');
                    $req_ack = (int)$row['require_ack'] === 1 ? 1 : 0;
                    list($rec_ids, $tlabel) = msg_broadcast_resolve_recipients($pdo, $btype, $bval);
                    if ($rec_ids) {
                        $ins = $pdo->prepare("
                            INSERT INTO messenger_broadcasts (sender_id, title, body, target_type, target_value, target_label, require_ack, created_at)
                            VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
                        ");
                        $ins->execute([$sender_id, mb_substr($title, 0, 190), $body, $btype, $bval, $tlabel, $req_ack]);
                        $bid = (int)$pdo->lastInsertId();
                        $ins_r = $pdo->prepare("INSERT IGNORE INTO messenger_broadcast_recipients (broadcast_id, user_id) VALUES (?, ?)");
                        foreach ($rec_ids as $uid) $ins_r->execute([$bid, $uid]);
                        if (function_exists('push_notify_users')) {
                            @push_notify_users($pdo, $rec_ids, [
                                'title' => 'اطلاعیه مهم: ' . mb_substr($title, 0, 80),
                                'body' => mb_substr($body, 0, 140),
                                'url_suffix' => 'messages.php',
                                'tag' => 'gzm-broadcast-' . $bid,
                                'requireInteraction' => (bool)$req_ack,
                            ], true);
                        }
                    }
                } else {
                    $conv_id = (int)$row['conversation_id'];
                    if ($conv_id > 0 && $body !== '') {
                        $ins = $pdo->prepare("
                            INSERT INTO messages (conversation_id, sender_id, message, created_at)
                            VALUES (?, ?, ?, NOW())
                        ");
                        $ins->execute([$conv_id, $sender_id, $body]);
                        $msg_id = (int)$pdo->lastInsertId();
                        $pdo->prepare("UPDATE conversations SET updated_at = NOW() WHERE id = ?")->execute([$conv_id]);
                        $pdo->prepare("
                            UPDATE conversation_participants
                            SET last_read_message_id = GREATEST(COALESCE(last_read_message_id, 0), ?)
                            WHERE conversation_id = ? AND user_id = ?
                        ")->execute([$msg_id, $conv_id, $sender_id]);

                        $st_rec = $pdo->prepare("
                            SELECT user_id FROM conversation_participants
                            WHERE conversation_id = ? AND user_id != ? AND IFNULL(is_muted, 0) = 0
                        ");
                        $st_rec->execute([$conv_id, $sender_id]);
                        $rec_ids = $st_rec->fetchAll(PDO::FETCH_COLUMN);
                        if ($rec_ids && function_exists('push_notify_users')) {
                            $st_s = $pdo->prepare("SELECT full_name FROM users WHERE id = ? LIMIT 1");
                            $st_s->execute([$sender_id]);
                            $sname = (string)($st_s->fetchColumn() ?: 'سوپروایزر');
                            @push_notify_users($pdo, $rec_ids, [
                                'title' => 'پیام جدید از ' . $sname,
                                'body' => mb_substr($body, 0, 140),
                                'url_suffix' => 'messages.php?conv_id=' . $conv_id,
                                'tag' => 'gzm-conv-' . $conv_id,
                            ], false);
                        }
                    }
                }
                $pdo->prepare("UPDATE messenger_scheduled_messages SET status = 'sent', sent_at = ? WHERE id = ?")->execute([$now, $sid]);
                $dispatched++;
            } catch (Throwable $inner) {
                error_log('msg_process_due_scheduled item #' . $sid . ': ' . $inner->getMessage());
                $pdo->prepare("UPDATE messenger_scheduled_messages SET status = 'failed' WHERE id = ?")->execute([$sid]);
            }
        }
    } catch (Throwable $e) {
        error_log('msg_process_due_scheduled: ' . $e->getMessage());
    }
    return $dispatched;
}

/**
 * Send an automatic system notice as "بات اطلاع‌رسانی غزال" (sender_id = 0, never impersonating a staff member).
 * - target_user_id: delivers into the recipient's personal read-only Ghazal Notification Bot channel (`system_bot`).
 * - class_id: delivers into the class group as "بات اطلاع‌رسانی غزال" (excluding actor from push if exclude_user_id/sender_id is set).
 */
function msg_send_system_notice(PDO $pdo, array $opts) {
    try {
        msg_ensure_schema($pdo);
        $actor_id = (int)($opts['exclude_user_id'] ?? $opts['sender_id'] ?? 0);
        $actor_role = strtolower(trim((string)($opts['sender_role'] ?? 'supervisor')));
        $body = trim((string)($opts['body'] ?? ''));
        if ($body === '') return false;

        $conv_id = 0;
        $is_group_notice = false;

        if (!empty($opts['class_id'])) {
            $cid = (int)$opts['class_id'];
            $is_group_notice = true;
            if ($actor_id > 0) {
                msg_sync_class_groups($pdo, ['id' => $actor_id, 'role' => $actor_role]);
            }
            $st = $pdo->prepare("SELECT id FROM conversations WHERE type = 'class_group' AND class_id = ? LIMIT 1");
            $st->execute([$cid]);
            $conv_id = (int)$st->fetchColumn();
        } elseif (!empty($opts['target_user_id'])) {
            $tid = (int)$opts['target_user_id'];
            if ($tid > 0) {
                $conv_id = msg_get_or_create_bot_conv($pdo, $tid);
            }
        }

        if ($conv_id < 1) return false;

        // Always record system notices with sender_id = 0 ("بات اطلاع‌رسانی غزال")
        $pdo->prepare("INSERT INTO messages (conversation_id, sender_id, message, created_at) VALUES (?, 0, ?, NOW())")
            ->execute([$conv_id, $body]);
        $msg_id = (int)$pdo->lastInsertId();

        $pdo->prepare("UPDATE conversations SET updated_at = NOW() WHERE id = ?")->execute([$conv_id]);

        // For class-group notices, mark the triggering teacher/supervisor as having already seen it
        if ($is_group_notice && $actor_id > 0) {
            $pdo->prepare("
                UPDATE conversation_participants
                SET last_read_message_id = GREATEST(COALESCE(last_read_message_id, 0), ?)
                WHERE conversation_id = ? AND user_id = ?
            ")->execute([$msg_id, $conv_id, $actor_id]);
        }

        if (!function_exists('push_notify_users')) {
            @require_once __DIR__ . '/web-push.php';
        }
        if (function_exists('push_notify_users')) {
            if ($is_group_notice && $actor_id > 0) {
                $st_rec = $pdo->prepare("
                    SELECT user_id FROM conversation_participants
                    WHERE conversation_id = ? AND user_id != ? AND IFNULL(is_muted, 0) = 0
                ");
                $st_rec->execute([$conv_id, $actor_id]);
            } else {
                $st_rec = $pdo->prepare("
                    SELECT user_id FROM conversation_participants
                    WHERE conversation_id = ? AND IFNULL(is_muted, 0) = 0
                ");
                $st_rec->execute([$conv_id]);
            }
            $rec_ids = $st_rec->fetchAll(PDO::FETCH_COLUMN);
            if ($rec_ids) {
                $ptitle = trim((string)($opts['push_title'] ?? msg_bot_name()));
                @push_notify_users($pdo, $rec_ids, [
                    'title' => mb_substr($ptitle, 0, 90),
                    'body' => mb_substr($body, 0, 140),
                    'url_suffix' => 'messages.php?conv_id=' . $conv_id,
                    'tag' => 'gzm-conv-' . $conv_id,
                ], false);
            }
        }
        return true;
    } catch (Throwable $e) {
        error_log('msg_send_system_notice: ' . $e->getMessage());
        return false;
    }
}
