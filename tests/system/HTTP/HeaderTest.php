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

namespace CodeIgniter\HTTP;

use CodeIgniter\Exceptions\InvalidArgumentException;
use CodeIgniter\Test\CIUnitTestCase;
use Error;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use stdClass;

/**
 * @internal
 */
#[Group('Others')]
final class HeaderTest extends CIUnitTestCase
{
    public function testHeaderStoresBasics(): void
    {
        $name  = 'foo';
        $value = 'bar';

        $header = new Header($name, $value);

        $this->assertSame($name, $header->getName());
        $this->assertSame($value, $header->getValue());
    }

    public function testHeaderStoresBasicsWithNull(): void
    {
        $name  = 'foo';
        $value = null;

        $header = new Header($name, $value);

        $this->assertSame($name, $header->getName());
        $this->assertSame('', $header->getValue());
    }

    public function testHeaderStoresBasicWithInt(): void
    {
        $name  = 'foo';
        $value = 123;

        $header = new Header($name, $value);

        $this->assertSame($name, $header->getName());
        $this->assertSame((string) $value, $header->getValue());
    }

    public function testHeaderStoresBasicWithObject(): void
    {
        $this->expectException(Error::class);
        $this->expectExceptionMessage('Object of class stdClass could not be converted to string');

        $name  = 'foo';
        $value = new stdClass();

        new Header($name, $value); // @phpstan-ignore argument.type
    }

    public function testHeaderStoresArrayValues(): void
    {
        $name  = 'foo';
        $value = [
            'bar',
            'baz',
        ];

        $header = new Header($name, $value);

        $this->assertSame($name, $header->getName());
        $this->assertSame($value, $header->getValue());
    }

    public function testHeaderStoresArrayKeyValue(): void
    {
        $name  = 'foo';
        $value = [
            'key' => 'val',
        ];

        $header = new Header($name, $value);

        $this->assertSame($name, $header->getName());
        $this->assertSame($value, $header->getValue());
        $this->assertSame('key=val', $header->getValueLine());
    }

    public function testHeaderSetters(): void
    {
        $name  = 'foo';
        $value = [
            'bar',
            123,
        ];

        $header = new Header($name);
        $this->assertSame($name, $header->getName());
        $this->assertEmpty($header->getValue());
        $this->assertSame($name . ': ', (string) $header);

        $name = 'foo2';
        $header->setName($name)->setValue($value);
        $this->assertSame($name, $header->getName());
        $this->assertSame($value, $header->getValue());
        $this->assertSame($name . ': bar, 123', (string) $header);
    }

    public function testHeaderAppendsValueSkippedForNull(): void
    {
        $name     = 'foo';
        $value    = 'bar';
        $expected = 'bar';

        $header = new Header($name, $value);

        $header->appendValue();

        $this->assertSame($name, $header->getName());
        $this->assertSame($expected, $header->getValue());
    }

    public function testHeaderConvertsSingleToArray(): void
    {
        $name  = 'foo';
        $value = 'bar';

        $expected = [
            'bar',
            'baz',
        ];

        $header = new Header($name, $value);

        $header->appendValue('baz');

        $this->assertSame($name, $header->getName());
        $this->assertSame($expected, $header->getValue());
    }

    public function testHeaderPrependsValueSkippedForNull(): void
    {
        $name     = 'foo';
        $value    = 'bar';
        $expected = 'bar';

        $header = new Header($name, $value);

        $header->prependValue();

        $this->assertSame($name, $header->getName());
        $this->assertSame($expected, $header->getValue());
    }

    public function testHeaderPrependsValue(): void
    {
        $name  = 'foo';
        $value = 'bar';

        $expected = [
            'baz',
            'bar',
        ];

        $header = new Header($name, $value);

        $header->prependValue('baz');

        $this->assertSame($name, $header->getName());
        $this->assertSame($expected, $header->getValue());
    }

    public function testHeaderLineSimple(): void
    {
        $name  = 'foo';
        $value = [
            'bar',
            'baz',
        ];

        $expected = 'bar, baz';

        $header = new Header($name, $value);

        $this->assertSame($name, $header->getName());
        $this->assertSame($expected, $header->getValueLine());
    }

    public function testHeaderSetValueWithNullWillMarkAsEmptyString(): void
    {
        $name     = 'foo';
        $expected = '';

        $header = new Header($name);
        $header->setValue('bar')->setValue();

        $this->assertSame($name, $header->getName());
        $this->assertSame($expected, $header->getValueLine());
    }

    public function testHeaderLineWithArrayValues(): void
    {
        $name = 'foo';

        $expected = 'bar, baz=fuzz';

        $header = new Header($name);

        $header->setValue('bar')->appendValue(['baz' => 'fuzz']);

        $this->assertSame($name, $header->getName());
        $this->assertSame($expected, $header->getValueLine());
    }

    public function testHeaderToStringShowsEntireHeader(): void
    {
        $name = 'foo';

        $expected = 'foo: bar, baz=fuzz';

        $header = new Header($name);

        $header->setValue('bar')->appendValue(['baz' => 'fuzz']);

        $this->assertSame($expected, (string) $header);
    }

    /**
     * @param string $name
     */
    #[DataProvider('provideInvalidHeaderNames')]
    public function testInvalidHeaderNames($name): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Header($name, 'text/html');
    }

    /**
     * @return list<list<string>>
     */
    public static function provideInvalidHeaderNames(): iterable
    {
        return [
            ["Content-Type\r\n\r\n"],
            ["Content-Type\r\n"],
            ["Content-Type\n"],
            ["\tContent-Type\t"],
            ["\n\nContent-Type\n\n"],
            ["\r\nContent-Type"],
            ["\nContent-Type"],
            ["Content\r\n-Type"],
            ["\n"],
            ["\r\n"],
            ["\t"],
            ['   Content-Type   '],
            ['Content - Type'],
            ["Content\x00Type"],
            [':Content-Type'],
            ['Content-Type:'],
            [''],
        ];
    }

    /**
     * @param array<array-key, array<string, string>|string>|string|null $value
     */
    #[DataProvider('provideInvalidHeaderValues')]
    public function testInvalidHeaderValues($value): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Header('X-Test-Header', $value);
    }

    /**
     * @return list<list<array<array-key, string>|string>>
     */
    public static function provideInvalidHeaderValues(): iterable
    {
        return [
            ["Header\n Value"],
            ["Header\r\n Value"],
            ["Header\r Value"],
            ["Header Value\n"],
            ["\nHeader Value"],
            ["Header Value\r\n"],
            ["\n\rHeader Value"],
            ["\n\nHeader Value\n\n"],
            [
                ["Header\n Value"],
                ["Header\r\n Value"],
            ],
            [
                [
                    "Header\n" => 'Value',
                ],
            ],
            [
                [
                    'Header' => "Value\r\n",
                ],
            ],
        ];
    }

    /**
     * @param array<array-key, mixed> $value
     */
    #[DataProvider('provideInvalidNestedArrayHeaderValues')]
    public function testInvalidNestedArrayHeaderValues(array $value): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The header value is not valid: nested arrays must not be empty or contain other arrays.');

        new Header('X-Test-Header', $value);
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>}>
     */
    public static function provideInvalidNestedArrayHeaderValues(): iterable
    {
        yield 'empty nested array' => [[[]]];

        yield 'keyed empty nested array' => [['bar' => []]];

        yield 'deeply nested list' => [[['a' => ['b' => 'c']]]];

        yield 'deeply nested map' => [['a' => ['b' => ['c' => 'd']]]];
    }

    /**
     * @param array<array-key, mixed> $value
     */
    #[DataProvider('provideAppendAndPrependInvalidArrayHeaderValues')]
    public function testAppendAndPrependInvalidArrayHeaderValues(array $value): void
    {
        $header = new Header('X-Test-Header', 'bar');

        try {
            $header->appendValue($value);
            $this->fail('Expected InvalidArgumentException on appendValue().');
        } catch (InvalidArgumentException $e) {
            $this->assertSame(
                'The header value is not valid: nested arrays must not be empty or contain other arrays.',
                $e->getMessage(),
            );
        }

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The header value is not valid: nested arrays must not be empty or contain other arrays.');

        $header->prependValue($value);
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>}>
     */
    public static function provideAppendAndPrependInvalidArrayHeaderValues(): iterable
    {
        yield 'empty array' => [[]];

        yield 'nested array in list' => [[['a' => 'b']]];

        yield 'nested array in map' => [['a' => ['b' => 'c']]];
    }
}
