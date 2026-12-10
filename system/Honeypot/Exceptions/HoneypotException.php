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

namespace CodeIgniter\Honeypot\Exceptions;

use CodeIgniter\Exceptions\ConfigException;
use CodeIgniter\Exceptions\HTTPExceptionInterface;

class HoneypotException extends ConfigException implements HTTPExceptionInterface
{
    /**
     * Thrown when the template value of config is empty.
     */
    public static function forNoTemplate(): static
    {
        return new static(lang('Honeypot.noTemplate'), 500);
    }

    /**
     * Thrown when the name value of config is empty.
     */
    public static function forNoNameField(): static
    {
        return new static(lang('Honeypot.noNameField'), 500);
    }

    /**
     * Thrown when there are no data in the request of honeypot field.
     */
    public static function isBot(): static
    {
        return new static(lang('Honeypot.theClientIsABot'), 403);
    }
}
