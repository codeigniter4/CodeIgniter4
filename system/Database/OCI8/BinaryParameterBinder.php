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

namespace CodeIgniter\Database\OCI8;

use Closure;
use ErrorException;

/**
 * @internal
 */
final class BinaryParameterBinder
{
    private const int MAX_RAW_LENGTH = 2000;

    private static function requiresLob(string $value): bool
    {
        return $value === '' || strlen($value) > self::MAX_RAW_LENGTH;
    }

    // Oracle caches result metadata by SQL text, so RAW and BLOB binds need distinct names.
    public static function parameterName(int $position, string $value, bool $forceLob = false): string
    {
        return ($forceLob || self::requiresLob($value) ? 'ci_blob_' : 'ci_raw_') . $position;
    }

    /**
     * References must stay alive until the statement has executed. The caller
     * runs every closure in $cleanup, including when binding or execution fails.
     *
     * @param resource                       $connection
     * @param resource                       $statement
     * @param array<string, Closure(): void> $cleanup
     */
    public static function bind($connection, $statement, string $name, string &$value, array &$cleanup, bool $forceLob = false): void
    {
        if (! $forceLob && ! self::requiresLob($value)) {
            // A shorter first bind must not limit later values on the same cached statement.
            $bound = oci_bind_by_name($statement, $name, $value, self::MAX_RAW_LENGTH, SQLT_BIN);
        } else {
            $lob = oci_new_descriptor($connection, OCI_D_LOB);
            if ($lob === false) {
                throw new ErrorException('Unable to allocate a binary LOB descriptor.');
            }
            $cleanup[$name] = static function () use (&$lob): void {
                $lob->free();
            };
            if (! $lob->writeTemporary($value, OCI_TEMP_BLOB)) {
                throw new ErrorException('Unable to write a binary LOB.');
            }
            $bound = oci_bind_by_name($statement, $name, $lob, -1, OCI_B_BLOB);
        }

        if (! $bound) {
            throw new ErrorException('Unable to bind a binary parameter.');
        }
    }
}
