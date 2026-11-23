<?php
// Session plan is deprecated in favor of Term Plan
$class_id = (int)($_GET['class_id'] ?? 0);
if ($class_id > 0) {
    header("Location: term-plan-details.php?class_id=" . $class_id, true, 301);
} else {
    header("Location: term-plan.php", true, 301);
}
exit;
