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

namespace CodeIgniter\Session\Handlers;

use Override;
use SensitiveParameter;

/**
 * Session handler using static array for storage.
 * Intended only for use during testing.
 */
class ArrayHandler extends BaseHandler
{
    /**
     * @var array<string, mixed>
     */
    protected static $cache = [];

    /**
     * Re-initialize existing session, or creates a new one.
     *
     * @param string $path The path where to store/retrieve the session.
     * @param string $name The session name.
     */
    #[Override]
    public function open($path, $name): bool
    {
        return true;
    }

    /**
     * Reads the session data from the session storage, and returns the results.
     *
     * @param string $id The session ID.
     */
    #[Override]
    public function read(#[SensitiveParameter] $id): string
    {
        return '';
    }

    /**
     * Writes the session data to the session storage.
     *
     * @param string $id   The session ID.
     * @param string $data The encoded session data.
     */
    #[Override]
    public function write(#[SensitiveParameter] $id, $data): bool
    {
        return true;
    }

    #[Override]
    public function validateId(#[SensitiveParameter] string $id): bool
    {
        // No session ID persists beyond the current request.
        return false;
    }

    /**
     * Closes the current session.
     */
    #[Override]
    public function close(): bool
    {
        return true;
    }

    /**
     * Destroys a session.
     *
     * @param string $id The session ID being destroyed.
     */
    #[Override]
    public function destroy(#[SensitiveParameter] $id): bool
    {
        return true;
    }

    /**
     * Cleans up expired sessions.
     *
     * @param int $max_lifetime Sessions that have not updated
     *                          for the last max_lifetime seconds will be removed.
     */
    #[Override]
    public function gc(int $max_lifetime): int
    {
        return 1;
    }
}
