<?php

/**
 * CodeIgniter 4 - FrankenPHP Worker Mode Entry Point
 *
 * This file implements the FrankenPHP worker pattern for CodeIgniter 4.
 * The framework boots once and handles multiple requests in the same process,
 * significantly improving performance (30-50% or more).
 *
 * @see https://frankenphp.dev/docs/worker/
 */

use CodeIgniter\Boot;
use CodeIgniter\Config\Services;
use Config\Paths;
use Config\WorkerMode;

/*
 *---------------------------------------------------------------
 * CHECK PHP VERSION
 *---------------------------------------------------------------
 */

$minPhpVersion = '8.3';
if (version_compare(PHP_VERSION, $minPhpVersion, '<')) {
    http_response_code(503);
    exit("PHP {$minPhpVersion}+ required. Current: " . PHP_VERSION);
}

/*
 *---------------------------------------------------------------
 * SET THE CURRENT DIRECTORY
 *---------------------------------------------------------------
 */

if (! defined('FCPATH')) {
    define('FCPATH', __DIR__ . DIRECTORY_SEPARATOR);
}

if (getcwd() . DIRECTORY_SEPARATOR !== FCPATH) {
    chdir(FCPATH);
}

/*
 *---------------------------------------------------------------
 * BOOTSTRAP THE APPLICATION (ONCE)
 *---------------------------------------------------------------
 */

// This is the line that might need to be changed, depending on your folder structure.
require_once FCPATH . '../app/Config/Paths.php';
// ^^^ Change this line if you move your application folder
$paths = new Paths();

require_once $paths->systemDirectory . '/Boot.php';

// One-time boot - loads autoloader, environment, helpers, etc.
$app = Boot::bootWorker($paths);

// Prevent worker termination on client disconnect
ignore_user_abort(true);

/** @var WorkerMode $workerConfig */
$workerConfig = config('WorkerMode');

/*
 *---------------------------------------------------------------
 * REQUEST HANDLER
 *---------------------------------------------------------------
 */

$handler = static function () use ($app, $workerConfig) {
    // Reconnect, reset request-specific state and read the request
    $app->prepareForWorkerRequest();

    try {
        $app->run();
    } catch (Throwable $e) {
        Services::exceptions()->exceptionHandler($e);
    }

    if ($workerConfig->forceGarbageCollection) {
        // Force garbage collection
        gc_collect_cycles();
    }
};

/*
 *---------------------------------------------------------------
 * WORKER REQUEST LOOP
 *---------------------------------------------------------------
 */

while (frankenphp_handle_request($handler)) {
    // Close the session, roll back unfinished transactions, reset services and events
    $app->cleanupAfterWorkerRequest($workerConfig);
}
