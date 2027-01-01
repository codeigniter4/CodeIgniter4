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

namespace Tests\Support\Mock;

final class BinaryLob
{
    public string $bytes       = '';
    public bool $freed         = false;
    public bool $writeSucceeds = true;

    public function writeTemporary(string $bytes): bool
    {
        $this->bytes = $bytes;

        return $this->writeSucceeds;
    }

    public function free(): bool
    {
        $this->freed = true;

        return true;
    }
}
