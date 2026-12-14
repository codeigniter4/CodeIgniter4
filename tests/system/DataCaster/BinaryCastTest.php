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

namespace CodeIgniter\DataCaster;

use CodeIgniter\Database\BinaryValue;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\Database\Postgre\Connection as PostgreConnection;
use CodeIgniter\Database\SQLite3\Connection;
use CodeIgniter\DataCaster\Cast\BinaryCast;
use CodeIgniter\DataConverter\DataConverter;
use CodeIgniter\Entity\Entity;
use CodeIgniter\Exceptions\InvalidArgumentException;
use CodeIgniter\Test\CIUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

/**
 * @internal
 */
#[Group('Others')]
final class BinaryCastTest extends CIUnitTestCase
{
    #[DataProvider('provideCastingPreservesBytesAndBinaryType')]
    public function testCastingPreservesBytesAndBinaryType(string $bytes): void
    {
        $caster = new DataCaster(types: ['payload' => 'binary'], helper: new Connection([]));
        $binary = $caster->castAs($bytes, 'payload', 'set');

        $this->assertInstanceOf(BinaryValue::class, $binary);
        $this->assertSame($bytes, $binary->getValue());
        $this->assertSame($binary, $caster->castAs($binary, 'payload', 'set'));
        $this->assertSame($bytes, $caster->castAs($binary, 'payload'));
        $this->assertSame($bytes, $caster->castAs($bytes, 'payload'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideCastingPreservesBytesAndBinaryType(): iterable
    {
        yield 'empty' => [''];

        yield 'ASCII' => ['123'];

        yield 'UTF-8' => ['żółć'];

        yield 'all bytes' => [implode('', array_map(chr(...), range(0, 255)))];
    }

    public function testNullableCastKeepsNull(): void
    {
        $caster = new DataCaster(types: ['payload' => '?binary']);

        $this->assertNull($caster->castAs(null, 'payload'));
        $this->assertNull($caster->castAs(null, 'payload', 'set'));
    }

    public function testSetRejectsNonStringValues(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new DataCaster(types: ['payload' => 'binary']))->castAs(123, 'payload', 'set');
    }

    public function testReadingNativeDataRequiresConnectionHelper(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The parameter $helper must be BaseConnection.');

        BinaryCast::get('data');
    }

    public function testDecoderRejectsUnsupportedNativeValues(): void
    {
        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessage('Expected a binary string, received int.');

        BinaryCast::get(123, helper: new Connection([]));
    }

    #[RequiresPhpExtension('pgsql')]
    public function testPostgreDecoderSupportsBothByteaOutputFormats(): void
    {
        $caster = new DataCaster(types: ['payload' => 'binary'], helper: new PostgreConnection([]));

        $this->assertSame("a\0\xff\\b", $caster->castAs('\\x6100ff5c62', 'payload'));
        $this->assertSame("a\0\xff\\b", $caster->castAs('a\\000\\377\\\\b', 'payload'));
        $this->assertSame('', $caster->castAs('\\x', 'payload'));
    }

    public function testConverterReconstructsEntityAndExtractsBinaryValue(): void
    {
        $converter = new DataConverter(['payload' => 'binary'], helper: new Connection([]));
        $entity    = $converter->reconstruct(Entity::class, ['payload' => "a\0b"]);

        $this->assertSame("a\0b", $entity->payload);
        $this->assertFalse($entity->hasChanged());
        $entity->payload = 'changed';
        $data            = $converter->extract($entity, true);
        $this->assertInstanceOf(BinaryValue::class, $data['payload']);
        $this->assertSame('changed', $data['payload']->getValue());
    }
}
