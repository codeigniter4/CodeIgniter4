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

namespace CodeIgniter\DataCaster\Cast;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\BinaryValue;
use CodeIgniter\Exceptions\InvalidArgumentException;
use Override;

/**
 * @extends BaseCast<BinaryValue|string, mixed>
 */
final class BinaryCast extends BaseCast
{
    #[Override]
    public static function get(mixed $value, array $params = [], ?object $helper = null): string
    {
        if ($value instanceof BinaryValue) {
            return $value->getValue();
        }

        if (! $helper instanceof BaseConnection) {
            throw new InvalidArgumentException('The parameter $helper must be BaseConnection.');
        }

        return $helper->decodeBinary($value);
    }

    #[Override]
    public static function set(mixed $value, array $params = [], ?object $helper = null): BinaryValue
    {
        if ($value instanceof BinaryValue) {
            return $value;
        }

        if (! is_string($value)) {
            self::invalidTypeValueError($value);
        }

        return new BinaryValue($value);
    }
}
