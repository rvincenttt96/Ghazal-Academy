<?php
$title = 'Messages';
$current_page = 'messages.php';
require_once 'layout.php';
require_role('supervisor');

$msg_role = 'supervisor';
$msg_user_id = (int)($_SESSION['user_id'] ?? 0);
require_once __DIR__ . '/../../includes/messages/messenger-view.php';

require_once 'layout-end.php';
