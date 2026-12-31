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

namespace CodeIgniter\Database;

use JsonSerializable;
use Override;

/**
 * Explicit binary data, encoded or bound by the database driver.
 */
final readonly class BinaryValue implements JsonSerializable
{
    public function __construct(private string $binary)
    {
    }

    public function getValue(): string
    {
        return $this->binary;
    }

    public function isEmpty(): bool
    {
        return $this->binary === '';
    }

    #[Override]
    public function jsonSerialize(): string
    {
        return base64_encode($this->binary);
    }
}
