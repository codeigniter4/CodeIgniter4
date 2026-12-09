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
 * Class DownloadException
 */
class DownloadException extends RuntimeException
{
    use DebugTraceableTrait;

    public static function forCannotSetFilePath(string $path): static
    {
        return new static(lang('HTTP.cannotSetFilepath', [$path]));
    }

    public static function forCannotSetBinary(): static
    {
        return new static(lang('HTTP.cannotSetBinary'));
    }

    public static function forNotFoundDownloadSource(): static
    {
        return new static(lang('HTTP.notFoundDownloadSource'));
    }

    public static function forCannotSetStatusCode(int $code, string $reason): static
    {
        return new static(lang('HTTP.cannotSetStatusCode', [$code, $reason]));
    }
}
