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

namespace CodeIgniter\Format\Exceptions;

use CodeIgniter\Exceptions\DebugTraceableTrait;
use CodeIgniter\Exceptions\RuntimeException;

/**
 * FormatException
 */
class FormatException extends RuntimeException
{
    use DebugTraceableTrait;

    /**
     * Thrown when the instantiated class does not exist.
     */
    public static function forInvalidFormatter(string $class): static
    {
        return new static(lang('Format.invalidFormatter', [$class]));
    }

    /**
     * Thrown in JSONFormatter when the json_encode produces
     * an error code other than JSON_ERROR_NONE and JSON_ERROR_RECURSION.
     *
     * @param string|null $error The error message
     */
    public static function forInvalidJSON(?string $error = null): static
    {
        return new static(lang('Format.invalidJSON', [$error]));
    }

    /**
     * Thrown when the supplied MIME type has no
     * defined Formatter class.
     */
    public static function forInvalidMime(string $mime): static
    {
        return new static(lang('Format.invalidMime', [$mime]));
    }

    /**
     * Thrown in XMLFormatter when a value cannot be converted
     * to a string.
     */
    public static function forInvalidXMLValue(string $type): static
    {
        return new static(lang('Format.invalidXMLValue', [$type]));
    }

    /**
     * Thrown on XMLFormatter when the `simplexml` extension
     * is not installed.
     *
     * @codeCoverageIgnore
     */
    public static function forMissingExtension(): static
    {
        return new static(lang('Format.missingExtension'));
    }
}
