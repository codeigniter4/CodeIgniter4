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

namespace CodeIgniter\Cache\Exceptions;

use CodeIgniter\Exceptions\DebugTraceableTrait;
use CodeIgniter\Exceptions\RuntimeException;

class CacheException extends RuntimeException
{
    use DebugTraceableTrait;

    /**
     * Thrown when handler has no permission to write cache.
     */
    public static function forUnableToWrite(string $path): static
    {
        return new static(lang('Cache.unableToWrite', [$path]));
    }

    /**
     * Thrown when an unrecognized handler is used.
     */
    public static function forInvalidHandlers(): static
    {
        return new static(lang('Cache.invalidHandlers'));
    }

    /**
     * Thrown when no backup handler is setup in config.
     */
    public static function forNoBackup(): static
    {
        return new static(lang('Cache.noBackup'));
    }

    /**
     * Thrown when specified handler was not found.
     */
    public static function forHandlerNotFound(): static
    {
        return new static(lang('Cache.handlerNotFound'));
    }

    /**
     * Thrown when the handler cannot provide a lock store.
     */
    public static function forUnsupportedLockStore(): static
    {
        return new static(lang('Cache.unsupportedLockStore'));
    }
}
