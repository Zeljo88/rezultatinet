<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Reject before starting Laravel, creating a session or rendering Analytics.
require_once __DIR__.'/../app/Support/MainlandAccess.php';
if (\App\Support\MainlandAccess::denied($_SERVER['REMOTE_ADDR'] ?? '')) {
    http_response_code(403);
    header('Cache-Control: private, no-store');
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Forbidden');
}

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require __DIR__.'/../vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
