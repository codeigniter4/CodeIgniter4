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

namespace CodeIgniter\Test\Mock;

use CodeIgniter\Autoloader\FileLocator;
use CodeIgniter\Config\BaseService;
use Override;

class MockServices extends BaseService
{
    /**
     * @var array<non-empty-string, non-empty-string>
     */
    public $psr4 = [
        'Tests/Support' => TESTPATH . '_support/',
    ];

    /**
     * @var array<class-string, string>
     */
    public $classmap = [];

    public function __construct()
    {
        // Don't call the parent since we don't want the default mappings.
        // parent::__construct();
    }

    #[Override]
    public static function locator(bool $getShared = true): FileLocator
    {
        return new FileLocator(static::autoloader());
    }
}
