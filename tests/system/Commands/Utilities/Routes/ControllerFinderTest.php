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

namespace CodeIgniter\Commands\Utilities\Routes;

use CodeIgniter\Test\CIUnitTestCase;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\Controllers\FormRequestController;
use Tests\Support\Controllers\Hello;

/**
 * @internal
 */
#[Group('Others')]
final class ControllerFinderTest extends CIUnitTestCase
{
    public function testFind(): void
    {
        $namespace = 'Tests\Support\Controllers';
        $finder    = new ControllerFinder($namespace);

        $controllers = $finder->find();

        $this->assertCount(5, $controllers);
        $this->assertArrayHasKey(0, $controllers, 'Existing keys are: ' . implode(', ', array_keys($controllers)));
        $this->assertSame(FormRequestController::class, $controllers[0]);
        $this->assertArrayHasKey(1, $controllers, 'Existing keys are: ' . implode(', ', array_keys($controllers)));
        $this->assertSame(Hello::class, $controllers[1]);
    }
}
