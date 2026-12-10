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

namespace CodeIgniter\Encryption\Exceptions;

use CodeIgniter\Exceptions\DebugTraceableTrait;
use CodeIgniter\Exceptions\RuntimeException;

/**
 * Encryption exception
 */
class EncryptionException extends RuntimeException
{
    use DebugTraceableTrait;

    /**
     * Thrown when no driver is present in the active encryption session.
     */
    public static function forNoDriverRequested(): static
    {
        return new static(lang('Encryption.noDriverRequested'));
    }

    /**
     * Thrown when the handler requested is not available.
     */
    public static function forNoHandlerAvailable(string $handler): static
    {
        return new static(lang('Encryption.noHandlerAvailable', [$handler]));
    }

    /**
     * Thrown when the handler requested is unknown.
     */
    public static function forUnKnownHandler(?string $driver = null): static
    {
        return new static(lang('Encryption.unKnownHandler', [$driver]));
    }

    /**
     * Thrown when no starter key is provided for the current encryption session.
     */
    public static function forNeedsStarterKey(): static
    {
        return new static(lang('Encryption.starterKeyNeeded'));
    }

    /**
     * Thrown during data decryption when a problem or error occurred.
     */
    public static function forAuthenticationFailed(): static
    {
        return new static(lang('Encryption.authenticationFailed'));
    }

    /**
     * Thrown during data encryption when a problem or error occurred.
     */
    public static function forEncryptionFailed(): static
    {
        return new static(lang('Encryption.encryptionFailed'));
    }
}
