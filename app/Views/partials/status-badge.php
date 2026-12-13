<?php
$statusLabels = [
    'pending' => 'Pending',
    'in_progress' => 'In Progress',
    'completed' => 'Completed',
];
?>
<span class="status-badge status-badge--<?= e($task['status']) ?>"><?= e($statusLabels[$task['status']]) ?></span>
