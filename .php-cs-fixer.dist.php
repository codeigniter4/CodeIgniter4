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

use CodeIgniter\CodingStandard\CodeIgniter4;
use Nexus\CsConfig\Factory;
use PhpCsFixer\Config;
use PhpCsFixer\Finder;
use Utils\PhpCsFixer\CodeIgniterRuleCustomisationPolicy;

$finder = Finder::create()
    ->files()
    ->in([
        __DIR__ . '/system',
        __DIR__ . '/utils',
    ])
    ->exclude([
        'Pager/Views',
        'ThirdParty',
        'Validation/Views',
    ])
    ->append([
        __FILE__,
        __DIR__ . '/.php-cs-fixer.no-header.php',
        __DIR__ . '/.php-cs-fixer.tests.php',
        __DIR__ . '/.php-cs-fixer.user-guide.php',
        __DIR__ . '/phpstan-bootstrap.php',
        __DIR__ . '/preload.php',
        __DIR__ . '/rector.php',
        __DIR__ . '/structarmed.php',
        __DIR__ . '/spark',
    ]);

$overrides = [
    'native_function_invocation' => [
        'include' => [],
        'strict'  => true,
    ],
    'self_accessor' => true,
];

$options = [
    'cacheFile' => 'build/.php-cs-fixer.cache',
    'finder'    => $finder,
];

/** @var Config $config */
$config = Factory::create(new CodeIgniter4(), $overrides, $options)->forLibrary(
    'CodeIgniter 4 framework',
    'CodeIgniter Foundation',
    'admin@codeigniter.com',
);

return $config->setRuleCustomisationPolicy(new CodeIgniterRuleCustomisationPolicy(forTests: false));
