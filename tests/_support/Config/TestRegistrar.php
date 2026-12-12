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

namespace Tests\Support\Config;

/**
 * Class Registrar
 *
 * Provides a basic registrar class for testing BaseConfig registration functions.
 */
class TestRegistrar
{
    /**
     * @return array<string, array<int, string>>
     */
    public static function RegistrarConfig(): array
    {
        return [
            'bar' => [
                'first',
                'second',
            ],
        ];
    }
}
