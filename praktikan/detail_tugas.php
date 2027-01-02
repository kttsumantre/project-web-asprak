<?php
declare(strict_types=1);

$id = (int)($_GET['id'] ?? 0);
header('Location: assignment_detail.php' . ($id > 0 ? '?id=' . $id : ''));
exit;
