<?php

declare(strict_types=1);

/**
 * This file is part of CodeIgniter 4 framework.
 *
 * (c) CodeIgniter Foundation <admin@codeigniter.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

use CodeIgniter\Router\RouteCollection;
use Tests\Support\Controllers\Newautorouting;

/** @var RouteCollection $routes */
$routes->get('private-module', '\\' . Newautorouting::class . '::getIndex', ['filter' => 'auth']);
