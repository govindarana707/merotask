<?php
declare(strict_types=1);
ini_set('display_errors','0');
require_once dirname(__DIR__).'/app/Views/helpers.php';
require_once dirname(__DIR__).'/app/Support/RewardImages.php';
header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');
try {
    $user=\MeroTask\Support\ApiSecurity::requireAuthenticatedUser();
    $key=$_GET['image']??null;
    if(!is_string($key))throw new RuntimeException();
    $path=\MeroTask\Support\RewardImages::path($user,$key);
    if(!is_file($path))throw new RuntimeException();
    header('Content-Type: image/webp');header('Content-Length: '.filesize($path));readfile($path);
}catch(Throwable){http_response_code(404);echo 'Image unavailable.';}
