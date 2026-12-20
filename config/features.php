<?php
declare(strict_types=1);

// Keep account data available; opt in to background sync only after its workflow is ready.
return [
    'application_data' => true,
    'automatic_sync' => false,
    'break_mode' => true,
];
