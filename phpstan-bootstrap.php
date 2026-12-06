<?php

/**
 * This file is part of CodeIgniter 4 framework.
 *
 * (c) CodeIgniter Foundation <admin@codeigniter.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

// Analyse under the testing environment so the Tests\Support namespace is available
// and its migrations are discovered for schema introspection.
$_SERVER['CI_ENVIRONMENT'] = 'testing';

require __DIR__ . '/system/util_bootstrap.php';

if (! defined('OCI_COMMIT_ON_SUCCESS')) {
    define('OCI_COMMIT_ON_SUCCESS', 32);
}

foreach (['app/Config'] as $directory) {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory));

    /** @var SplFileInfo $file */
    foreach ($iterator as $file) {
        if ($file->isFile() && $file->getExtension() === 'php') {
            require_once $file->getRealPath();
        }
    }
}
