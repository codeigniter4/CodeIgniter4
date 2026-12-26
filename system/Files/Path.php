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

namespace CodeIgniter\Files;

final class Path
{
    /**
     * Convert the path string to Unix format, using a forward slash "/" as a delimiter.
     * Does not check whether the file actually exists.
     */
    public static function normalize(string $path): string
    {
        return trim(preg_replace('#[\\\\/]+#', '/', $path));
    }

    /**
     * Converts the path string and checks the actual existence of the file;
     * otherwise, it returns `false`.
     */
    public static function realpath(string $path): false|string
    {
        // The double conversion str_replace()
        // is necessary for the proper operation of mixed slashes,
        // as "C:\Dir\/www/\file.png"
        $realpath = realpath(
            trim(str_replace('\\', '/', $path)),
        );

        return $realpath === false ? false : str_replace('\\', '/', $realpath);
    }

    /**
     * Converts the path string and checks the actual existence of the file;
     * otherwise, it returns empty string.
     */
    public static function realpathOrEmpty(string $path): string
    {
        $realpath = self::realpath($path);

        return $realpath === false ? '' : $realpath;
    }
}
