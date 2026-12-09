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

namespace CodeIgniter\Exceptions;

/**
 * Class FrameworkException
 *
 * A collection of exceptions thrown by the framework
 * that can only be determined at run time.
 */
class FrameworkException extends RuntimeException
{
    use DebugTraceableTrait;

    public static function forEnabledZlibOutputCompression(): static
    {
        return new static(lang('Core.enabledZlibOutputCompression'));
    }

    /**
     * @return static
     */
    public static function forInvalidFile(string $path)
    {
        return new static(lang('Core.invalidFile', [$path]));
    }

    public static function forInvalidDirectory(string $path): static
    {
        return new static(lang('Core.invalidDirectory', [$path]));
    }

    public static function forCopyError(string $path): static
    {
        return new static(lang('Core.copyError', [$path]));
    }

    public static function forNoHandlers(string $class): static
    {
        return new static(lang('Core.noHandlers', [$class]));
    }

    public static function forFabricatorCreateFailed(string $table, string $reason): static
    {
        return new static(lang('Fabricator.createFailed', [$table, $reason]));
    }
}
