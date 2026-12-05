<?php
$title = 'وضعیت تکالیف';
require_once 'layout.php';
require_once '../../includes/db.php';
require_once '../../includes/terms.php';
require_once '../../includes/jdate.php';
require_role('student');

$user_id = $_SESSION['user_id'];

$stmt = $pdo->prepare("
    SELECT c.id, c.title, c.schedule, c.schedule_type
    FROM classes c
    JOIN class_students cs ON c.id = cs.class_id
    JOIN terms t ON c.term_id = t.id
    WHERE cs.user_id = ? AND c.is_deleted = 0 AND IFNULL(c.is_archived, 0) = 0 AND " . term_sql_teaching('t') . "
    ORDER BY c.title
");
$stmt->execute([$user_id]);
$classes = $stmt->fetchAll();

$class_sessions = [];
foreach ($classes as $class) {
    $stmt = $pdo->prepare("
        SELECT DISTINCT class_date 
        FROM attendance 
        WHERE class_date != '0000-00-00' 
        AND class_date IS NOT NULL
        AND class_date >= '1900-01-01'
        AND class_id = ?
        ORDER BY class_date ASC
        LIMIT 14
    ");
    $stmt->execute([$class['id']]);
    $sessions = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    sort($sessions);
    while (count($sessions) < 14) {
        $sessions[] = null;
    }
    $class_sessions[$class['id']] = $sessions;
}
?>

<link href="../../assets/css/student/student-homework.css?v=<?= time() ?>" rel="stylesheet">


<?php if (empty($classes)): ?>
    <div class="card">
        <div class="card-body text-center py-5">
            <div style="font-size: 3rem; margin-bottom: 20px;">📝</div>
            <h4>کلاسی برای شما ثبت نشده است</h4>
        </div>
    </div>
<?php else: ?>
    <?php foreach ($classes as $class): ?>
    <div class="card mb-4">
        <div class="card-header text-white">
            <h5 class="mb-0"><?= htmlspecialchars($class['title']) ?><?= class_live_dot($class) ?></h5>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered">
                    <thead class="table-light">
                        <tr>
                            <?php for ($i = 1; $i <= 14; $i++): ?>
                                <th><?= st_t('homework_item', 'تکلیف') ?> <?= $i ?></th>
                            <?php endfor; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
						<?php
						// Also load assignment review_status by session_no (1..14) so teacher grades in Assignments show immediately even before attendance date exists
						$asgReviews = [];
						try {
							$asgSt = $pdo->prepare("
								SELECT a.session_no, s.review_status, s.feedback, a.id AS asg_id
								FROM assignments a
								JOIN assignment_submissions s ON s.assignment_id = a.id AND s.student_id = ?
								WHERE a.class_id = ? AND a.status = 'published' AND s.review_status IS NOT NULL AND s.review_status <> ''
								ORDER BY a.id DESC
							");
							$asgSt->execute([$user_id, $class['id']]);
							foreach ($asgSt->fetchAll(PDO::FETCH_ASSOC) as $ar) {
								$sn = (int)$ar['session_no'];
								if ($sn >= 1 && $sn <= 14 && !isset($asgReviews[$sn])) {
									$asgReviews[$sn] = $ar;
								}
							}
						} catch (Throwable $e) {}
						?>
						<?php for ($i = 0; $i < 14; $i++): ?>
							<?php 
							$date = $class_sessions[$class['id']][$i];
							$asgRev = $asgReviews[$i + 1] ?? null;
							$status = false;
							if ($date) {
								$stmt = $pdo->prepare("
									SELECT status FROM homework_status 
									WHERE class_id = ? AND user_id = ? AND homework_date = ?
								");
								$stmt->execute([$class['id'], $user_id, $date]);
								$status = $stmt->fetchColumn();
							}
							if ((!$status || $status === '') && $asgRev) {
								$status = $asgRev['review_status'];
							}
							if ($date || $asgRev):
								$status_class = '';
								$status_text = '';
								switch($status) {
									case 'complete':
										$status_class = 'bg-success';
										$status_text = st_t('hw_done', 'کامل / انجام شده');
										break;
									case 'incomplete':
										$status_class = 'bg-warning';
										$status_text = st_t('hw_incomplete', 'ناقص');
										break;
									case 'not_submitted':
										$status_class = 'bg-danger';
										$status_text = st_t('hw_not_submitted', 'عدم تحویل');
										break;
									default:
										$status_class = 'bg-secondary';
										$status_text = st_t('hw_none', 'بدون تکلیف');
								}
							?>
							<td class="text-center <?= $status_class ?> text-white"<?= ($asgRev && !empty($asgRev['feedback'])) ? (' title="' . htmlspecialchars((string)$asgRev['feedback'], ENT_QUOTES, 'UTF-8') . '"') : '' ?>>
								<div><?= $date ? (st_is_en() ? date('M d', strtotime($date)) : jdate('m/d', strtotime($date))) : ('جلسه ' . ($i + 1)) ?></div>
								<small><?= $status_text ?></small>
							</td>
							<?php else: ?>
							<td class="text-center text-muted">-</td>
							<?php endif; ?>
						<?php endfor; ?>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
<?php endif; ?>

<?php require_once 'layout-end.php'; ?>