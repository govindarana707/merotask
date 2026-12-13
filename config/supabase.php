<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once dirname(__DIR__) . '/app/Support/Supabase.php';

return new \MeroTask\Support\SupabaseHttpClient(\MeroTask\Support\SupabaseConfig::fromEnvironment());
