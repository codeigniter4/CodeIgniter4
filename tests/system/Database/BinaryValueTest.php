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

use CodeIgniter\Test\CIUnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * @internal
 */
#[Group('Others')]
final class BinaryValueTest extends CIUnitTestCase
{
    public function testGetValueReturnsBinaryData(): void
    {
        $binary      = pack('H*', '550e8400e29b41d4a716446655440000');
        $binaryValue = new BinaryValue($binary);

        $this->assertSame($binary, $binaryValue->getValue());
    }

    public function testGetValueReturnsEmptyString(): void
    {
        $binaryValue = new BinaryValue('');

        $this->assertSame('', $binaryValue->getValue());
    }

    public function testGetValueWithNullBytes(): void
    {
        $binary      = "\x00\x01\x02\x03";
        $binaryValue = new BinaryValue($binary);

        $this->assertSame($binary, $binaryValue->getValue());
    }

    public function testIsEmptyOnlyWhenThereAreNoBytes(): void
    {
        $this->assertTrue((new BinaryValue(''))->isEmpty());
        $this->assertFalse((new BinaryValue('0'))->isEmpty());
        $this->assertFalse((new BinaryValue("\0"))->isEmpty());
        $this->assertFalse((new BinaryValue(' '))->isEmpty());
    }

    public function testJsonEncodesEvenValidTextAsBase64(): void
    {
        $this->assertSame('"aGVsbG8="', json_encode(new BinaryValue('hello')));
    }
}
