<?php
$title = 'پیام‌رسان و اطلاعیه‌ها';
$current_page = 'messages.php';
$page_styles = ['../../assets/css/messenger.css?v=msg17'];
$messenger_css_in_head = true;
require_once 'layout.php';
require_role('teacher');

$msg_role = 'teacher';
$msg_user_id = (int)($_SESSION['user_id'] ?? 0);
require_once __DIR__ . '/../../includes/messages/messenger-view.php';

require_once 'layout-end.php';
