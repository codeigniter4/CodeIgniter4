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

namespace CodeIgniter\Helpers;

use ArrayObject;
use CodeIgniter\Exceptions\InvalidArgumentException;
use CodeIgniter\Test\CIUnitTestCase;
use DateTimeImmutable;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use stdClass;
use Tests\Support\SomeEntity;
use ValueError;

/**
 * @internal
 */
#[Group('Others')]
final class ArrayHelperTest extends CIUnitTestCase
{
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        helper('array');
    }

    public function testArrayDotSimple(): void
    {
        $data = [
            'foo' => [
                'bar' => 23,
            ],
        ];

        $this->assertSame(23, dot_array_search('foo.bar', $data));
    }

    public function testDotArraySetAndHas(): void
    {
        $data = [];

        dot_array_set($data, 'foo.bar', 23);

        $this->assertSame(['foo' => ['bar' => 23]], $data);
        $this->assertTrue(dot_array_has('foo.bar', $data));
    }

    public function testDotArraySetWithWildcard(): void
    {
        $data = [
            'foo' => [
                ['bar' => 23],
                ['bar' => 42],
            ],
        ];

        dot_array_set($data, 'foo.*.baz', 99);

        $this->assertSame(99, $data['foo'][0]['baz']);
        $this->assertSame(99, $data['foo'][1]['baz']);
    }

    public function testDotArrayHasSupportsWildcard(): void
    {
        $data = [
            'foo' => [
                ['bar' => 23],
                ['bar' => 42],
            ],
        ];

        $this->assertTrue(dot_array_has('foo.*.bar', $data));
    }

    public function testDotArrayUnset(): void
    {
        $data = ['foo' => ['bar' => 23, 'baz' => 42]];

        $this->assertTrue(dot_array_unset($data, 'foo.bar'));

        $this->assertFalse(dot_array_has('foo.bar', $data));
        $this->assertTrue(dot_array_has('foo.baz', $data));
    }

    public function testDotArrayUnsetWithWildcard(): void
    {
        $data = [
            'foo' => [
                ['bar' => 23, 'baz' => 1],
                ['bar' => 42, 'baz' => 2],
            ],
        ];

        $this->assertTrue(dot_array_unset($data, 'foo.*.bar'));
        $this->assertFalse(dot_array_has('foo.*.bar', $data));
        $this->assertTrue(dot_array_has('foo.*.baz', $data));
    }

    public function testDotArrayUnsetSupportsEndingWildcard(): void
    {
        $data = [
            'foo' => [
                'bar' => 23,
                'baz' => 42,
            ],
            'meta' => ['request_id' => 'abc'],
        ];

        $this->assertTrue(dot_array_unset($data, 'foo.*'));
        $this->assertSame(['foo' => [], 'meta' => ['request_id' => 'abc']], $data);
    }

    public function testDotArraySetThrowsExceptionForInvalidWildcardPattern(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('You must set key right after "*". Invalid index: "users.*"');

        $data = [];
        dot_array_set($data, 'users.*', 'member');
    }

    public function testDotArrayUnsetThrowsExceptionForInvalidWildcardPattern(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('You must set key right after "*". Invalid index: "users.*.*.id"');

        $data = [];
        dot_array_unset($data, 'users.*.*.id');
    }

    public function testDotArrayOnly(): void
    {
        $data = [
            'user' => [
                'id'   => 123,
                'name' => 'john',
            ],
            'meta' => ['request_id' => 'abc'],
        ];

        $expected = [
            'user' => [
                'id' => 123,
            ],
        ];

        $this->assertSame($expected, dot_array_only($data, 'user.id'));
    }

    public function testDotArrayOnlySupportsEndingWildcard(): void
    {
        $data = [
            'user' => [
                'id'   => 123,
                'name' => 'john',
            ],
            'meta' => ['request_id' => 'abc'],
        ];

        $expected = [
            'user' => [
                'id'   => 123,
                'name' => 'john',
            ],
        ];

        $this->assertSame($expected, dot_array_only($data, 'user.*'));
    }

    public function testDotArrayOnlyWithObjectValues(): void
    {
        $data = (object) [
            'user' => (object) [
                'id'      => 123,
                'profile' => (object) [
                    'name' => 'john',
                ],
            ],
            'meta' => ['request_id' => 'abc'],
        ];

        $expected = [
            'user' => [
                'profile' => [
                    'name' => 'john',
                ],
            ],
        ];

        $this->assertSame($expected, dot_array_only($data, 'user.profile.name'));
    }

    public function testDotArrayOnlyWildcardWithEntityRows(): void
    {
        $a      = new SomeEntity();
        $a->foo = 1;
        $a->bar = 2;

        $b      = new SomeEntity();
        $b->foo = 3;
        $b->bar = 4;

        $this->assertSame(
            [
                'rows' => [
                    ['foo' => 1],
                    ['foo' => 3],
                ],
            ],
            dot_array_only(['rows' => [$a, $b]], 'rows.*.foo'),
        );
    }

    public function testDotArrayOnlyPreservesWholeSelectedObject(): void
    {
        $user = (object) ['id' => 1, 'name' => 'Ada'];

        // Selecting the object as a whole returns it untouched.
        $this->assertSame(['user' => $user], dot_array_only(['user' => $user], 'user'));
    }

    public function testDotArrayOnlyProjectsPartialObjectAsArray(): void
    {
        $created = new DateTimeImmutable();

        $data = [
            'user' => (object) [
                'id'      => 123,
                'created' => $created,
            ],
        ];

        // A partial projection must fabricate array structure for "user"...
        $this->assertSame(['user' => ['id' => 123]], dot_array_only($data, 'user.id'));

        // ...while the value-object leaf is preserved as-is.
        $this->assertSame(['user' => ['created' => $created]], dot_array_only($data, 'user.created'));
    }

    public function testDotArrayExcept(): void
    {
        $data = [
            'user' => [
                'id'   => 123,
                'name' => 'john',
            ],
            'meta' => ['request_id' => 'abc'],
        ];

        $expected = [
            'user' => [
                'name' => 'john',
            ],
            'meta' => ['request_id' => 'abc'],
        ];

        $this->assertSame($expected, dot_array_except($data, 'user.id'));
    }

    public function testDotArrayExceptSupportsEndingWildcard(): void
    {
        $data = [
            'user' => [
                'id'   => 123,
                'name' => 'john',
            ],
            'meta' => ['request_id' => 'abc'],
        ];

        $expected = [
            'user' => [],
            'meta' => ['request_id' => 'abc'],
        ];

        $this->assertSame($expected, dot_array_except($data, 'user.*'));
    }

    public function testDotArrayExceptWithObjectValues(): void
    {
        $meta = (object) ['request_id' => 'abc'];
        $data = (object) [
            'user' => (object) [
                'id'   => 123,
                'name' => 'john',
            ],
            'meta' => $meta,
        ];

        $result = dot_array_except($data, 'user.id');

        // "user" is partially excluded, so it is rebuilt as an array...
        $this->assertArrayHasKey('user', $result, 'Existing keys are: ' . implode(', ', array_keys($result)));
        $this->assertSame(['name' => 'john'], $result['user']);

        // ...but the untouched "meta" object is preserved as-is.
        $this->assertArrayHasKey('meta', $result, 'Existing keys are: ' . implode(', ', array_keys($result)));
        $this->assertSame($meta, $result['meta']);
    }

    public function testDotArrayExceptWildcardWithObjectValues(): void
    {
        $data = (object) [
            'user' => (object) [
                'id'   => 123,
                'name' => 'john',
            ],
            'meta' => ['request_id' => 'abc'],
        ];

        $expected = [
            'user' => [],
            'meta' => ['request_id' => 'abc'],
        ];

        $this->assertSame($expected, dot_array_except($data, 'user.*'));
    }

    public function testDotArrayExceptPreservesUntouchedObject(): void
    {
        $user = (object) ['id' => 1, 'name' => 'Ada'];

        // The path does not touch "user", so the object is returned untouched.
        $this->assertSame(['user' => $user], dot_array_except(['user' => $user], 'other'));
    }

    public function testDotArrayExceptPreservesValueObjects(): void
    {
        $created = new DateTimeImmutable();

        $data = [
            'user'    => ['id' => 1],
            'created' => $created,
        ];

        $result = dot_array_except($data, 'user.id');
        $this->assertArrayHasKey('user', $result, 'Existing keys are: ' . implode(', ', array_keys($result)));

        $this->assertSame([], $result['user']);
        $this->assertArrayHasKey('created', $result, 'Existing keys are: ' . implode(', ', array_keys($result)));
        // Untouched value-objects must survive instead of collapsing to [].
        $this->assertSame($created, $result['created']);
    }

    public function testDotArrayExceptPreservesTraversableKeys(): void
    {
        $data = new ArrayObject([
            'user' => ['id' => 1, 'name' => 'Ada'],
            'meta' => 'm',
        ]);

        $expected = [
            'user' => ['name' => 'Ada'],
            'meta' => 'm',
        ];

        $this->assertSame($expected, dot_array_except($data, 'user.id'));
    }

    public function testDotArrayOnlyAndExceptAgreeOnPublicPropertyObjects(): void
    {
        $user = new class () {
            public int $id      = 1;
            public string $name = 'Ada';
        };

        // Both helpers treat a public-property object as a container.
        $this->assertSame(['user' => ['id' => 1]], dot_array_only(['user' => $user], 'user.id'));
        $this->assertSame(['user' => ['name' => 'Ada']], dot_array_except(['user' => $user], 'user.id'));
    }

    public function testDotArrayMapPreservesKeysAndOriginalValues(): void
    {
        $data = [
            'items' => [
                2     => ['name' => ' Ada ', 'id' => 1],
                'x.y' => ['name' => ' Bob '],
                7     => ['id' => 3],
            ],
            'meta.title' => ' Title ',
        ];

        $result = dot_array_map($data, ['items.*.name', 'meta\.title'], trim(...));

        $this->assertSame([
            'items' => [
                2     => ['name' => 'Ada', 'id' => 1],
                'x.y' => ['name' => 'Bob'],
                7     => ['id' => 3],
            ],
            'meta.title' => 'Title',
        ], $result);
        $this->assertSame(' Ada ', $data['items'][2]['name']);
        $this->assertArrayHasKey('meta.title', $data, 'Existing keys are: ' . implode(', ', array_keys($data)));
        $this->assertSame(' Title ', $data['meta.title']);
    }

    public function testDotArrayMapAppliesOverlappingPathsInOrder(): void
    {
        $data = ['tags' => [0 => 'a', 3 => 'b']];

        $seen   = [];
        $result = dot_array_map($data, ['tags.*', 'tags.0'], static function ($value) use (&$seen): string {
            $seen[] = $value;

            return $value . '!';
        });

        $this->assertSame(['a', 'b', 'a!'], $seen);
        $this->assertSame(['tags' => [0 => 'a!!', 3 => 'b!']], $result);
    }

    public function testDotArrayMapTargetsWholeValuesAtTheSelectedLevel(): void
    {
        $data = ['tags' => ['a', 'b'], 'other' => null];

        $this->assertSame(['tags' => 2, 'other' => null], dot_array_map($data, 'tags', count(...)));
        $this->assertSame(['tags' => 'array', 'other' => 'null'], dot_array_map($data, '*', get_debug_type(...)));
    }

    public function testDotArrayMapSkipsMissingPathsAndNonArrayParents(): void
    {
        $data = ['items' => [['id' => null], [], 'text', (object) ['id' => 2]]];
        $seen = [];

        $result = dot_array_map($data, ['missing.id', 'items.*.id'], static function ($value) use (&$seen): int {
            $seen[] = $value;

            return 1;
        });

        $this->assertSame([null], $seen);
        $this->assertSame(1, $result['items'][0]['id']);
        $this->assertArrayNotHasKey('missing', $result);
        $this->assertSame([], $result['items'][1]);
        $this->assertSame('text', $result['items'][2]);
        $this->assertSame($data['items'][3], $result['items'][3]);
    }

    public function testDotArrayMapSkipsEmptyPathsAndArrays(): void
    {
        $data = ['title' => ' test ', 'items' => []];

        $this->assertSame($data, dot_array_map($data, [], trim(...)));
        $this->assertSame($data, dot_array_map($data, ['', 'items.*'], trim(...)));
        $this->assertSame([], dot_array_map([], '*', trim(...)));
    }

    public function testDotArrayMapRejectsConsecutiveWildcards(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('You must set key right after "*". Invalid index: "items.*.*.name"');

        dot_array_map([], 'items.*.*.name', trim(...));
    }

    public function testDotArrayMapRejectsConsecutiveWildcardsSeparatedByEmptySegment(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('You must set key right after "*". Invalid index: "items.*..*.name"');

        dot_array_map([], 'items.*..*.name', trim(...));
    }

    public function testDotArrayMapTreatsKeyStartingWithAsteriskAsLiteral(): void
    {
        $data = ['items' => [['*name' => ' Pen ', 'name' => ' Ink '], ['*name' => ' Cap ']]];

        $result = dot_array_map($data, ['items.*.*name', 'items.*\.*'], trim(...));

        $this->assertSame(['items' => [['*name' => 'Pen', 'name' => ' Ink '], ['*name' => 'Cap']]], $result);
    }

    public function testDotArrayMapPropagatesCallbackExceptions(): void
    {
        $this->expectException(ValueError::class);
        $this->expectExceptionMessage('Invalid entry');

        dot_array_map(['name' => ''], 'name', static fn (): never => throw new ValueError('Invalid entry'));
    }

    public function testArrayEmptyStringsToNullOnlyConvertsEmptyStrings(): void
    {
        $data = ['values' => ['', ' ', '0', 0, false, null, [], ['']], 'other' => ''];

        $result = array_empty_strings_to_null($data, 'values.*');

        $this->assertSame(['values' => [null, ' ', '0', 0, false, null, [], ['']], 'other' => ''], $result);
        $this->assertSame('', $data['values'][0]);
    }

    public function testArrayEmptyStringsToNullWithNestedWildcards(): void
    {
        $data = [
            'age'    => '',
            'orders' => [
                ['items' => [['price' => ''], [], ['price' => '10']]],
                ['items' => [['price' => '']]],
            ],
        ];

        $result = array_empty_strings_to_null($data, ['age', 'orders.*.items.*.price']);

        $this->assertSame([
            'age'    => null,
            'orders' => [
                ['items' => [['price' => null], [], ['price' => '10']]],
                ['items' => [['price' => null]]],
            ],
        ], $result);
    }

    public function testArrayEmptyStringsToNullRejectsConsecutiveWildcards(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('You must set key right after "*". Invalid index: "items.*.*"');

        array_empty_strings_to_null([], 'items.*.*');
    }

    public function testArrayEmptyStringsToNullRejectsConsecutiveWildcardsSeparatedByEmptySegment(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('You must set key right after "*". Invalid index: "items.*..*"');

        array_empty_strings_to_null([], 'items.*..*');
    }

    public function testArrayDotTooManyLevels(): void
    {
        $data = [
            'foo' => [
                'bar' => 23,
            ],
        ];

        $this->assertNull(dot_array_search('foo.bar.baz', $data));
    }

    public function testArrayDotTooManyLevelsWithWildCard(): void
    {
        $data = [
            'a' => [],
        ];

        $this->assertNull(dot_array_search('a.*.c', $data));
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/5369
     */
    public function testArrayDotValueIsListArray(): void
    {
        $data = [
            'arr' => [1, 2, 3],
        ];

        $this->assertNull(dot_array_search('arr.*.index', $data));
    }

    public function testArrayDotEscape(): void
    {
        $data = [
            'foo' => [
                'bar.baz' => 23,
            ],
            'foo.bar' => [
                'baz' => 42,
            ],
        ];

        $this->assertSame(23, dot_array_search('foo.bar\.baz', $data));
        $this->assertSame(42, dot_array_search('foo\.bar.baz', $data));
    }

    public function testArraySearchDotMultiLevels(): void
    {
        $data1 = [
            'bar' => [
                ['foo' => 'baz'],
            ],
        ];
        $this->assertSame('baz', dot_array_search('bar.*.foo', $data1));

        $data2 = [
            'bar' => [
                ['foo' => 'bizz'],
                ['foo' => 'buzz'],
            ],
        ];
        $this->assertSame(['bizz', 'buzz'], dot_array_search('bar.*.foo', $data2));

        $data3 = [
            'baz' => 'none',
        ];
        $this->assertNull(dot_array_search('bar.*.foo', $data3));
    }

    public function testArrayDotReturnNullEmptyArray(): void
    {
        $data = [];

        $this->assertNull(dot_array_search('foo.bar', $data));
    }

    public function testArrayDotReturnNullMissingValue(): void
    {
        $data = [
            'foo' => [
                'bar' => 23,
            ],
        ];

        $this->assertNull(dot_array_search('foo.baz', $data));
    }

    public function testArrayDotReturnNullEmptyIndex(): void
    {
        $data = [
            'foo' => [
                'bar' => 23,
            ],
        ];

        $this->assertNull(dot_array_search('', $data));
    }

    public function testArrayDotEarlyIndex(): void
    {
        $data = [
            'foo' => [
                'bar' => 23,
            ],
        ];

        $this->assertSame(['bar' => 23], dot_array_search('foo', $data));
    }

    public function testArrayDotWildcard(): void
    {
        $data = [
            'foo' => [
                'bar' => [
                    'baz' => 23,
                ],
            ],
        ];

        $this->assertSame(23, dot_array_search('foo.*.baz', $data));
    }

    public function testArrayDotWildcardWithMultipleChoices(): void
    {
        $data = [
            'foo' => [
                'buzz' => [
                    'fizz' => 11,
                ],
                'bar' => [
                    'baz' => 23,
                ],
            ],
        ];

        $this->assertSame(11, dot_array_search('foo.*.fizz', $data));
        $this->assertSame(23, dot_array_search('foo.*.baz', $data));
    }

    public function testArrayDotNestedNotFound(): void
    {
        $data = [
            'foo' => [
                'buzz' => [
                    'fizz' => 11,
                ],
                'bar' => [
                    'baz' => 23,
                ],
            ],
        ];

        $this->assertNull(dot_array_search('foo.*.notthere', $data));
    }

    public function testArrayDotIgnoresLastWildcard(): void
    {
        $data = [
            'foo' => [
                'bar' => [
                    'baz' => 23,
                ],
            ],
        ];

        $this->assertSame(['baz' => 23], dot_array_search('foo.bar.*', $data));
    }

    public function testArrayDotWithObjectValues(): void
    {
        $data = [
            'user' => (object) [
                'profile' => (object) [
                    'name' => 'Jane',
                ],
            ],
        ];

        $this->assertSame('Jane', dot_array_search('user.profile.name', $data));
    }

    public function testArrayDotWithMagicObjectValues(): void
    {
        $data = [
            'user' => new class () {
                /**
                 * @var array<string, array<string, string>>
                 */
                private array $values = [
                    'profile' => [
                        'name' => 'Jane',
                    ],
                ];

                public function __isset(string $key): bool
                {
                    return array_key_exists($key, $this->values);
                }

                public function __get(string $key): mixed
                {
                    return $this->values[$key];
                }
            },
        ];

        $this->assertSame('Jane', dot_array_search('user.profile.name', $data));
    }

    public function testArrayDotWithArrayAccessValues(): void
    {
        $data = [
            'user' => new ArrayObject([
                'profile' => [
                    'name' => 'Jane',
                ],
            ]),
        ];

        $this->assertSame('Jane', dot_array_search('user.profile.name', $data));
    }

    public function testArrayDotWithEntityValues(): void
    {
        $entity      = new SomeEntity();
        $entity->foo = 'value';

        $this->assertSame('value', dot_array_search('user.foo', ['user' => $entity]));
    }

    public function testArrayDotWildcardWithObjectValues(): void
    {
        $data = [
            'users' => [
                (object) ['name' => 'John'],
                (object) ['name' => 'Maria'],
            ],
        ];

        $this->assertSame(['John', 'Maria'], dot_array_search('users.*.name', $data));
    }

    public function testDotArrayHasWithObjectValues(): void
    {
        $data = [
            'user' => (object) [
                'profile' => (object) [
                    'name' => 'Jane',
                ],
            ],
        ];

        $this->assertTrue(dot_array_has('user.profile.name', $data));
        $this->assertFalse(dot_array_has('user.profile.email', $data));
    }

    public function testDotArrayHasWithMagicObjectValues(): void
    {
        $data = [
            'user' => new class () {
                /**
                 * @var array<string, array<string, string>>
                 */
                private array $values = [
                    'profile' => [
                        'name' => 'Jane',
                    ],
                ];

                public function __isset(string $key): bool
                {
                    return array_key_exists($key, $this->values);
                }

                public function __get(string $key): mixed
                {
                    return $this->values[$key];
                }
            },
        ];

        $this->assertTrue(dot_array_has('user.profile.name', $data));
    }

    public function testDotArrayHasWithArrayAccessValues(): void
    {
        $data = [
            'user' => new ArrayObject([
                'profile' => [
                    'name' => 'Jane',
                ],
            ]),
        ];

        $this->assertTrue(dot_array_has('user.profile.name', $data));
    }

    public function testDotArrayHasWithEntityValues(): void
    {
        $entity      = new SomeEntity();
        $entity->foo = 'value';

        $this->assertTrue(dot_array_has('user.foo', ['user' => $entity]));
        $this->assertFalse(dot_array_has('user._options', ['user' => $entity]));
    }

    public function testDotArrayHasWildcardWithEntityValues(): void
    {
        $a      = new SomeEntity();
        $a->foo = 1;

        $b      = new SomeEntity();
        $b->foo = 2;

        $this->assertTrue(dot_array_has('rows.*.foo', ['rows' => [$a, $b]]));
        $this->assertFalse(dot_array_has('rows.*._cast', ['rows' => [$a, $b]]));
    }

    /**
     * @param array<array-key, mixed>|string|null $expected
     */
    #[DataProvider('provideArrayDeepSearch')]
    public function testArrayDeepSearch(int|string $key, array|string|null $expected): void
    {
        $data = [
            'key1' => 'Value 1',
            'key5' => [
                'key51' => 'Value 5.1',
            ],
            'key6' => [
                'key61' => [
                    'key61' => 'Value 6.1',
                    'key64' => [
                        42       => 'Value 42',
                        'key641' => 'Value 6.4.1',
                        'key644' => [
                            'key6441' => 'Value 6.4.4.1',
                        ],
                    ],
                ],
            ],
        ];

        $result = array_deep_search($key, $data);

        $this->assertSame($expected, $result);
    }

    /**
     * @return iterable<array{int|string, array<array-key, mixed>|string|null}>
     */
    public static function provideArrayDeepSearch(): iterable
    {
        return [
            [
                'key6441',
                'Value 6.4.4.1',
            ],
            [
                'key64421',
                null,
            ],
            [
                42,
                'Value 42',
            ],
            [
                'key644',
                ['key6441' => 'Value 6.4.4.1'],
            ],
            [
                '',
                null,
            ],
        ];
    }

    public function testArrayDeepSearchReturnNullEmptyArray(): void
    {
        $data = [];

        $this->assertNull(array_deep_search('key644', $data));
    }

    /**
     * @param array<array-key, mixed> $data
     */
    #[DataProvider('provideDotArrayHas')]
    public function testDotArrayHas(string $index, array $data, bool $expected): void
    {
        $this->assertSame($expected, dot_array_has($index, $data));
    }

    /**
     * @return iterable<string, array{index: string, data: array<array-key, mixed>, expected: bool}>
     */
    public static function provideDotArrayHas(): iterable
    {
        yield from [
            'non-existent numeric key' => [
                'index'    => '0.name',
                'data'     => ['other' => 'x'],
                'expected' => false,
            ],
            'existing numeric key' => [
                'index'    => '0.name',
                'data'     => [['name' => 'a']],
                'expected' => true,
            ],
            'null value at leaf' => [
                'index'    => 'user.score',
                'data'     => ['user' => ['score' => null]],
                'expected' => true,
            ],
            'zero value at leaf' => [
                'index'    => 'user.score',
                'data'     => ['user' => ['score' => 0]],
                'expected' => true,
            ],
            'escaped dot in key' => [
                'index'    => 'config.api\.version',
                'data'     => ['config' => ['api.version' => 'v1']],
                'expected' => true,
            ],
        ];
    }

    public function testDotArraySetAndUnsetWithNumericKey(): void
    {
        $data = [['name' => 'a'], ['name' => 'b']];

        dot_array_set($data, '0.role', 'admin');

        $this->assertSame('admin', $data[0]['role']);
        $this->assertFalse(dot_array_has('1.role', $data));

        $this->assertTrue(dot_array_unset($data, '0.role'));
        $this->assertFalse(dot_array_has('0.role', $data));
    }

    /**
     * @param list<array{name: string, position: int, team: array{order: int}}> $data
     * @param array<string, int>                                                $sortColumns
     * @param list<string>                                                      $expected
     */
    #[DataProvider('provideSortByMultipleKeys')]
    public function testArraySortByMultipleKeysWithArray(array $data, array $sortColumns, array $expected): void
    {
        $success = array_sort_by_multiple_keys($data, $sortColumns);

        $this->assertTrue($success);
        $this->assertSame($expected, array_column($data, 'name'));
    }

    /**
     * @param list<array{name: string, position: int, team: array{order: int}}> $data
     * @param array<string, int>                                                $sortColumns
     * @param list<string>                                                      $expected
     */
    #[DataProvider('provideSortByMultipleKeys')]
    public function testArraySortByMultipleKeysWithObjects(array $data, array $sortColumns, array $expected): void
    {
        // Morph to objects
        foreach ($data as $index => $dataSet) {
            $data[$index] = (object) $dataSet;
        }

        $success = array_sort_by_multiple_keys($data, $sortColumns);

        $this->assertTrue($success);
        $this->assertSame($expected, array_column($data, 'name'));
    }

    /**
     * @param list<array{name: string, position: int, team: array{order: int}}> $data
     * @param array<string, int>                                                $sortColumns
     * @param list<string>                                                      $expected
     */
    #[DataProvider('provideSortByMultipleKeys')]
    public function testArraySortByMultipleKeysFailsEmptyParameter(array $data, array $sortColumns, array $expected): void
    {
        // Both filled
        $success = array_sort_by_multiple_keys($data, $sortColumns);

        $this->assertTrue($success);

        // Empty $sortColumns
        $success = array_sort_by_multiple_keys($data, []);

        $this->assertFalse($success);

        // Empty &$array
        $data    = [];
        $success = array_sort_by_multiple_keys($data, $sortColumns);

        $this->assertFalse($success);
    }

    /**
     * @param list<array<string, mixed>> $data
     */
    #[DataProvider('provideSortByMultipleKeys')]
    public function testArraySortByMultipleKeysFailsInconsistentArraySizes(array $data): void
    {
        $this->expectException(ValueError::class);
        $this->expectExceptionMessage('Array sizes are inconsistent');

        $sortColumns = [
            'team.orders' => SORT_ASC,
            'positions'   => SORT_ASC,
        ];

        array_sort_by_multiple_keys($data, $sortColumns);
    }

    /**
     * @return iterable<array{list<array{name: string, position: int, team: array{order: int}}>, array<string, int>, list<string>}>
     */
    public static function provideSortByMultipleKeys(): iterable
    {
        $seed = [
            0 => [
                'name'     => 'John',
                'position' => 3,
                'team'     => [
                    'order' => 2,
                ],
            ],
            1 => [
                'name'     => 'Maria',
                'position' => 4,
                'team'     => [
                    'order' => 1,
                ],
            ],
            2 => [
                'name'     => 'Frank',
                'position' => 1,
                'team'     => [
                    'order' => 1,
                ],
            ],
        ];

        return [
            [
                $seed,
                [
                    'name' => SORT_STRING,
                ],
                [
                    'Frank',
                    'John',
                    'Maria',
                ],
            ],
            [
                $seed,
                [
                    'team.order' => SORT_ASC,
                    'position'   => SORT_ASC,
                ],
                [
                    'Frank',
                    'Maria',
                    'John',
                ],
            ],
        ];
    }

    /**
     * @param array<array-key, mixed> $input
     * @param array<array-key, mixed> $expected
     */
    #[DataProvider('provideArrayFlattening')]
    public function testArrayFlattening(array $input, array $expected): void
    {
        $this->assertSame($expected, array_flatten_with_dots($input));
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>, array<array-key, mixed>}>
     */
    public static function provideArrayFlattening(): iterable
    {
        yield 'normal' => [
            [
                'id'   => '12',
                'user' => [
                    'first_name' => 'john',
                    'last_name'  => 'smith',
                    'age'        => '26 years',
                ],
            ],
            [
                'id'              => '12',
                'user.first_name' => 'john',
                'user.last_name'  => 'smith',
                'user.age'        => '26 years',
            ],
        ];

        yield 'numeric-key-before-nested-array' => [
            [
                5        => 'first',
                'nested' => ['name' => 'john'],
                0        => 'last',
            ],
            [
                5             => 'first',
                'nested.name' => 'john',
                0             => 'last',
            ],
        ];

        yield 'list-with-nested-array' => [
            ['first', ['name' => 'john'], 'last'],
            [0 => 'first', '1.name' => 'john', 2 => 'last'],
        ];

        yield 'numeric-key-with-empty-array' => [
            [
                -2       => [],
                'nested' => ['name' => null],
                7        => false,
                'other'  => ['active' => true],
            ],
            [
                -2             => [],
                'nested.name'  => null,
                7              => false,
                'other.active' => true,
            ],
        ];

        yield 'many-levels' => [
            [
                'foo' => 1,
                'bar' => [
                    'bax' => [
                        'baz' => 2,
                        'biz' => 3,
                    ],
                ],
                'baz' => [
                    'fizz' => 4,
                ],
            ],
            [
                'foo'         => 1,
                'bar.bax.baz' => 2,
                'bar.bax.biz' => 3,
                'baz.fizz'    => 4,
            ],
        ];

        yield 'with-empty-arrays' => [
            [
                'foo' => 'bar',
                'baz' => [],
                'bar' => [
                    'fizz' => 'buzz',
                    'nope' => 'yeah',
                    'why'  => [],
                ],
            ],
            [
                'foo'      => 'bar',
                'baz'      => [],
                'bar.fizz' => 'buzz',
                'bar.nope' => 'yeah',
                'bar.why'  => [],
            ],
        ];

        yield 'with-empty-string-index' => [
            [
                'foo' => 1,
                ''    => [
                    'bar' => 2,
                    'baz' => 3,
                ],
                ['fizz' => 4],
                ['buzz' => 5],
            ],
            [
                'foo'    => 1,
                '.bar'   => 2,
                '.baz'   => 3,
                '0.fizz' => 4,
                '1.buzz' => 5,
            ],
        ];

        yield 'empty-array-and-lists' => [
            [
                'bar' => [
                    ['foo' => 'baz'],
                    ['foo' => []],
                ],
            ],
            [
                'bar.0.foo' => 'baz',
                'bar.1.foo' => [],
            ],
        ];
    }

    /**
     * @param list<string>            $indexes
     * @param array<array-key, mixed> $data
     * @param array<array-key, mixed> $expected
     */
    #[DataProvider('provideArrayGroupByIncludeEmpty')]
    public function testArrayGroupByIncludeEmpty(array $indexes, array $data, array $expected): void
    {
        $actual = array_group_by($data, $indexes, true);

        $this->assertSame($expected, $actual, 'array including empty not the same');
    }

    /**
     * @return iterable<string, array{list<string>, array<array-key, mixed>, array<array-key, mixed>}>
     */
    public static function provideArrayGroupByIncludeEmpty(): iterable
    {
        yield 'simple group-by test' => [
            ['color'],
            [
                [
                    'id'    => 1,
                    'item'  => 'ball',
                    'color' => 'blue',
                ],
                [
                    'id'    => 2,
                    'item'  => 'book',
                    'color' => 'red',
                ],
                [
                    'id'   => 3,
                    'item' => 'bird',
                    'age'  => 5,
                ],
                [
                    'id'    => 4,
                    'item'  => 'jeans',
                    'color' => 'blue',
                ],
            ],
            [
                'blue' => [
                    [
                        'id'    => 1,
                        'item'  => 'ball',
                        'color' => 'blue',
                    ],
                    [
                        'id'    => 4,
                        'item'  => 'jeans',
                        'color' => 'blue',
                    ],
                ],
                'red' => [
                    [
                        'id'    => 2,
                        'item'  => 'book',
                        'color' => 'red',
                    ],
                ],
                '' => [
                    [
                        'id'   => 3,
                        'item' => 'bird',
                        'age'  => 5,
                    ],
                ],
            ],
        ];

        yield '2 index data' => [
            ['gender', 'country'],
            [
                [
                    'id'         => 1,
                    'first_name' => 'Scarface',
                    'gender'     => 'Male',
                    'country'    => 'Germany',
                ],
                [
                    'id'         => 2,
                    'first_name' => 'Fletch',
                    'gender'     => 'Male',
                    'country'    => 'France',
                ],
                [
                    'id'         => 3,
                    'first_name' => 'Wrennie',
                    'gender'     => 'Female',
                    'country'    => 'France',
                ],
                [
                    'id'         => 4,
                    'first_name' => 'Virgilio',
                    'gender'     => 'Male',
                    'country'    => 'France',
                ],
                [
                    'id'         => 5,
                    'first_name' => 'Cathlene',
                    'gender'     => 'Polygender',
                    'country'    => 'France',
                ],
                [
                    'id'         => 6,
                    'first_name' => 'Far',
                    'gender'     => 'Male',
                    'country'    => 'Canada',
                ],
                [
                    'id'         => 7,
                    'first_name' => 'Dolores',
                    'gender'     => 'Female',
                    'country'    => 'Canada',
                ],
                [
                    'id'         => 8,
                    'first_name' => 'Sissy',
                    'gender'     => 'Female',
                    'country'    => null,
                ],
                [
                    'id'         => 9,
                    'first_name' => 'Chlo',
                    'gender'     => 'Female',
                    'country'    => 'France',
                ],
                [
                    'id'         => 10,
                    'first_name' => 'Gabbie',
                    'gender'     => 'Male',
                    'country'    => 'Canada',
                ],
            ],
            [
                'Male' => [
                    'Germany' => [
                        [
                            'id'         => 1,
                            'first_name' => 'Scarface',
                            'gender'     => 'Male',
                            'country'    => 'Germany',
                        ],
                    ],
                    'France' => [
                        [
                            'id'         => 2,
                            'first_name' => 'Fletch',
                            'gender'     => 'Male',
                            'country'    => 'France',
                        ],
                        [
                            'id'         => 4,
                            'first_name' => 'Virgilio',
                            'gender'     => 'Male',
                            'country'    => 'France',
                        ],
                    ],
                    'Canada' => [
                        [
                            'id'         => 6,
                            'first_name' => 'Far',
                            'gender'     => 'Male',
                            'country'    => 'Canada',
                        ],
                        [
                            'id'         => 10,
                            'first_name' => 'Gabbie',
                            'gender'     => 'Male',
                            'country'    => 'Canada',
                        ],
                    ],
                ],
                'Female' => [
                    'France' => [
                        [
                            'id'         => 3,
                            'first_name' => 'Wrennie',
                            'gender'     => 'Female',
                            'country'    => 'France',
                        ],
                        [
                            'id'         => 9,
                            'first_name' => 'Chlo',
                            'gender'     => 'Female',
                            'country'    => 'France',
                        ],
                    ],
                    'Canada' => [
                        [
                            'id'         => 7,
                            'first_name' => 'Dolores',
                            'gender'     => 'Female',
                            'country'    => 'Canada',
                        ],
                    ],
                    '' => [
                        [
                            'id'         => 8,
                            'first_name' => 'Sissy',
                            'gender'     => 'Female',
                            'country'    => null,
                        ],
                    ],
                ],
                'Polygender' => [
                    'France' => [
                        [
                            'id'         => 5,
                            'first_name' => 'Cathlene',
                            'gender'     => 'Polygender',
                            'country'    => 'France',
                        ],
                    ],
                ],
            ],
        ];

        yield 'nested data with dot syntax' => [
            ['gender', 'hr.department'],
            [
                [
                    'id'         => 1,
                    'first_name' => 'Urbano',
                    'gender'     => null,
                    'hr'         => [
                        'country'    => 'Canada',
                        'department' => 'Engineering',
                    ],
                ],
                [
                    'id'         => 2,
                    'first_name' => 'Case',
                    'gender'     => 'Male',
                    'hr'         => [
                        'country'    => null,
                        'department' => 'Marketing',
                    ],
                ],
                [
                    'id'         => 3,
                    'first_name' => 'Emera',
                    'gender'     => 'Female',
                    'hr'         => [
                        'country'    => 'France',
                        'department' => 'Engineering',
                    ],
                ],
                [
                    'id'         => 4,
                    'first_name' => 'Richy',
                    'gender'     => null,
                    'hr'         => [
                        'country'    => null,
                        'department' => 'Sales',
                    ],
                ],
                [
                    'id'         => 5,
                    'first_name' => 'Mandy',
                    'gender'     => null,
                    'hr'         => [
                        'country'    => 'France',
                        'department' => 'Sales',
                    ],
                ],
                [
                    'id'         => 6,
                    'first_name' => 'Risa',
                    'gender'     => 'Female',
                    'hr'         => [
                        'country'    => null,
                        'department' => 'Engineering',
                    ],
                ],
                [
                    'id'         => 7,
                    'first_name' => 'Alfred',
                    'gender'     => 'Male',
                    'hr'         => [
                        'country'    => 'France',
                        'department' => 'Engineering',
                    ],
                ],
                [
                    'id'         => 8,
                    'first_name' => 'Tabby',
                    'gender'     => 'Male',
                    'hr'         => [
                        'country'    => 'France',
                        'department' => 'Marketing',
                    ],
                ],
                [
                    'id'         => 9,
                    'first_name' => 'Ario',
                    'gender'     => 'Male',
                    'hr'         => [
                        'country'    => null,
                        'department' => 'Sales',
                    ],
                ],
                [
                    'id'         => 10,
                    'first_name' => 'Somerset',
                    'gender'     => 'Male',
                    'hr'         => [
                        'country'    => 'Germany',
                        'department' => 'Marketing',
                    ],
                ],
            ],
            [
                '' => [
                    'Engineering' => [
                        [
                            'id'         => 1,
                            'first_name' => 'Urbano',
                            'gender'     => null,
                            'hr'         => [
                                'country'    => 'Canada',
                                'department' => 'Engineering',
                            ],
                        ],
                    ],
                    'Sales' => [
                        [
                            'id'         => 4,
                            'first_name' => 'Richy',
                            'gender'     => null,
                            'hr'         => [
                                'country'    => null,
                                'department' => 'Sales',
                            ],
                        ],
                        [
                            'id'         => 5,
                            'first_name' => 'Mandy',
                            'gender'     => null,
                            'hr'         => [
                                'country'    => 'France',
                                'department' => 'Sales',
                            ],
                        ],
                    ],
                ],
                'Male' => [
                    'Marketing' => [
                        [
                            'id'         => 2,
                            'first_name' => 'Case',
                            'gender'     => 'Male',
                            'hr'         => [
                                'country'    => null,
                                'department' => 'Marketing',
                            ],
                        ],
                        [
                            'id'         => 8,
                            'first_name' => 'Tabby',
                            'gender'     => 'Male',
                            'hr'         => [
                                'country'    => 'France',
                                'department' => 'Marketing',
                            ],
                        ],
                        [
                            'id'         => 10,
                            'first_name' => 'Somerset',
                            'gender'     => 'Male',
                            'hr'         => [
                                'country'    => 'Germany',
                                'department' => 'Marketing',
                            ],
                        ],
                    ],
                    'Engineering' => [
                        [
                            'id'         => 7,
                            'first_name' => 'Alfred',
                            'gender'     => 'Male',
                            'hr'         => [
                                'country'    => 'France',
                                'department' => 'Engineering',
                            ],
                        ],
                    ],
                    'Sales' => [
                        [
                            'id'         => 9,
                            'first_name' => 'Ario',
                            'gender'     => 'Male',
                            'hr'         => [
                                'country'    => null,
                                'department' => 'Sales',
                            ],
                        ],
                    ],
                ],
                'Female' => [
                    'Engineering' => [
                        [
                            'id'         => 3,
                            'first_name' => 'Emera',
                            'gender'     => 'Female',
                            'hr'         => [
                                'country'    => 'France',
                                'department' => 'Engineering',
                            ],
                        ],
                        [
                            'id'         => 6,
                            'first_name' => 'Risa',
                            'gender'     => 'Female',
                            'hr'         => [
                                'country'    => null,
                                'department' => 'Engineering',
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * @param list<string>            $indexes
     * @param array<array-key, mixed> $data
     * @param array<array-key, mixed> $expected
     */
    #[DataProvider('provideArrayGroupByExcludeEmpty')]
    public function testArrayGroupByExcludeEmpty(array $indexes, array $data, array $expected): void
    {
        $actual = array_group_by($data, $indexes, false);

        $this->assertSame($expected, $actual, 'array excluding empty not the same');
    }

    /**
     * @return iterable<string, array{list<string>, array<array-key, mixed>, array<array-key, mixed>}>
     */
    public static function provideArrayGroupByExcludeEmpty(): iterable
    {
        yield 'simple group-by test' => [
            ['color'],
            [
                [
                    'id'    => 1,
                    'item'  => 'ball',
                    'color' => 'blue',
                ],
                [
                    'id'    => 2,
                    'item'  => 'book',
                    'color' => 'red',
                ],
                [
                    'id'   => 3,
                    'item' => 'bird',
                    'age'  => 5,
                ],
                [
                    'id'    => 4,
                    'item'  => 'jeans',
                    'color' => 'blue',
                ],
            ],
            [
                'blue' => [
                    [
                        'id'    => 1,
                        'item'  => 'ball',
                        'color' => 'blue',
                    ],
                    [
                        'id'    => 4,
                        'item'  => 'jeans',
                        'color' => 'blue',
                    ],
                ],
                'red' => [
                    [
                        'id'    => 2,
                        'item'  => 'book',
                        'color' => 'red',
                    ],
                ],
            ],
        ];

        yield '2 index data' => [
            ['gender', 'country'],
            [
                [
                    'id'         => 1,
                    'first_name' => 'Scarface',
                    'gender'     => 'Male',
                    'country'    => 'Germany',
                ],
                [
                    'id'         => 2,
                    'first_name' => 'Fletch',
                    'gender'     => 'Male',
                    'country'    => 'France',
                ],
                [
                    'id'         => 3,
                    'first_name' => 'Wrennie',
                    'gender'     => 'Female',
                    'country'    => 'France',
                ],
                [
                    'id'         => 4,
                    'first_name' => 'Virgilio',
                    'gender'     => 'Male',
                    'country'    => 'France',
                ],
                [
                    'id'         => 5,
                    'first_name' => 'Cathlene',
                    'gender'     => 'Polygender',
                    'country'    => 'France',
                ],
                [
                    'id'         => 6,
                    'first_name' => 'Far',
                    'gender'     => 'Male',
                    'country'    => 'Canada',
                ],
                [
                    'id'         => 7,
                    'first_name' => 'Dolores',
                    'gender'     => 'Female',
                    'country'    => 'Canada',
                ],
                [
                    'id'         => 8,
                    'first_name' => 'Sissy',
                    'gender'     => 'Female',
                    'country'    => null,
                ],
                [
                    'id'         => 9,
                    'first_name' => 'Chlo',
                    'gender'     => 'Female',
                    'country'    => 'France',
                ],
                [
                    'id'         => 10,
                    'first_name' => 'Gabbie',
                    'gender'     => 'Male',
                    'country'    => 'Canada',
                ],
            ],
            [
                'Male' => [
                    'Germany' => [
                        [
                            'id'         => 1,
                            'first_name' => 'Scarface',
                            'gender'     => 'Male',
                            'country'    => 'Germany',
                        ],
                    ],
                    'France' => [
                        [
                            'id'         => 2,
                            'first_name' => 'Fletch',
                            'gender'     => 'Male',
                            'country'    => 'France',
                        ],
                        [
                            'id'         => 4,
                            'first_name' => 'Virgilio',
                            'gender'     => 'Male',
                            'country'    => 'France',
                        ],
                    ],
                    'Canada' => [
                        [
                            'id'         => 6,
                            'first_name' => 'Far',
                            'gender'     => 'Male',
                            'country'    => 'Canada',
                        ],
                        [
                            'id'         => 10,
                            'first_name' => 'Gabbie',
                            'gender'     => 'Male',
                            'country'    => 'Canada',
                        ],
                    ],
                ],
                'Female' => [
                    'France' => [
                        [
                            'id'         => 3,
                            'first_name' => 'Wrennie',
                            'gender'     => 'Female',
                            'country'    => 'France',
                        ],
                        [
                            'id'         => 9,
                            'first_name' => 'Chlo',
                            'gender'     => 'Female',
                            'country'    => 'France',
                        ],
                    ],
                    'Canada' => [
                        [
                            'id'         => 7,
                            'first_name' => 'Dolores',
                            'gender'     => 'Female',
                            'country'    => 'Canada',
                        ],
                    ],
                ],
                'Polygender' => [
                    'France' => [
                        [
                            'id'         => 5,
                            'first_name' => 'Cathlene',
                            'gender'     => 'Polygender',
                            'country'    => 'France',
                        ],
                    ],
                ],
            ],
        ];

        yield 'nested data with dot syntax' => [
            ['gender', 'hr.department'],
            [
                [
                    'id'         => 1,
                    'first_name' => 'Urbano',
                    'gender'     => null,
                    'hr'         => [
                        'country'    => 'Canada',
                        'department' => 'Engineering',
                    ],
                ],
                [
                    'id'         => 2,
                    'first_name' => 'Case',
                    'gender'     => 'Male',
                    'hr'         => [
                        'country'    => null,
                        'department' => 'Marketing',
                    ],
                ],
                [
                    'id'         => 3,
                    'first_name' => 'Emera',
                    'gender'     => 'Female',
                    'hr'         => [
                        'country'    => 'France',
                        'department' => 'Engineering',
                    ],
                ],
                [
                    'id'         => 4,
                    'first_name' => 'Richy',
                    'gender'     => null,
                    'hr'         => [
                        'country'    => null,
                        'department' => 'Sales',
                    ],
                ],
                [
                    'id'         => 5,
                    'first_name' => 'Mandy',
                    'gender'     => null,
                    'hr'         => [
                        'country'    => 'France',
                        'department' => 'Sales',
                    ],
                ],
                [
                    'id'         => 6,
                    'first_name' => 'Risa',
                    'gender'     => 'Female',
                    'hr'         => [
                        'country'    => null,
                        'department' => 'Engineering',
                    ],
                ],
                [
                    'id'         => 7,
                    'first_name' => 'Alfred',
                    'gender'     => 'Male',
                    'hr'         => [
                        'country'    => 'France',
                        'department' => 'Engineering',
                    ],
                ],
                [
                    'id'         => 8,
                    'first_name' => 'Tabby',
                    'gender'     => 'Male',
                    'hr'         => [
                        'country'    => 'France',
                        'department' => 'Marketing',
                    ],
                ],
                [
                    'id'         => 9,
                    'first_name' => 'Ario',
                    'gender'     => 'Male',
                    'hr'         => [
                        'country'    => null,
                        'department' => 'Sales',
                    ],
                ],
                [
                    'id'         => 10,
                    'first_name' => 'Somerset',
                    'gender'     => 'Male',
                    'hr'         => [
                        'country'    => 'Germany',
                        'department' => 'Marketing',
                    ],
                ],
            ],
            [
                'Male' => [
                    'Marketing' => [
                        [
                            'id'         => 2,
                            'first_name' => 'Case',
                            'gender'     => 'Male',
                            'hr'         => [
                                'country'    => null,
                                'department' => 'Marketing',
                            ],
                        ],
                        [
                            'id'         => 8,
                            'first_name' => 'Tabby',
                            'gender'     => 'Male',
                            'hr'         => [
                                'country'    => 'France',
                                'department' => 'Marketing',
                            ],
                        ],
                        [
                            'id'         => 10,
                            'first_name' => 'Somerset',
                            'gender'     => 'Male',
                            'hr'         => [
                                'country'    => 'Germany',
                                'department' => 'Marketing',
                            ],
                        ],
                    ],
                    'Engineering' => [
                        [
                            'id'         => 7,
                            'first_name' => 'Alfred',
                            'gender'     => 'Male',
                            'hr'         => [
                                'country'    => 'France',
                                'department' => 'Engineering',
                            ],
                        ],
                    ],
                    'Sales' => [
                        [
                            'id'         => 9,
                            'first_name' => 'Ario',
                            'gender'     => 'Male',
                            'hr'         => [
                                'country'    => null,
                                'department' => 'Sales',
                            ],
                        ],
                    ],
                ],
                'Female' => [
                    'Engineering' => [
                        [
                            'id'         => 3,
                            'first_name' => 'Emera',
                            'gender'     => 'Female',
                            'hr'         => [
                                'country'    => 'France',
                                'department' => 'Engineering',
                            ],
                        ],
                        [
                            'id'         => 6,
                            'first_name' => 'Risa',
                            'gender'     => 'Female',
                            'hr'         => [
                                'country'    => null,
                                'department' => 'Engineering',
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/10225
     */
    public function testArrayGroupByWithObjectRows(): void
    {
        $json = <<<'JSON'
            [
                { "id": 1, "name": "Giraffe", "group": "Mammals" },
                { "id": 2, "name": "Zebra", "group": "Mammals" },
                { "id": 3, "name": "Crow", "group": "Birds" }
            ]
            JSON;
        $data = json_decode($json);

        $this->assertIsArray($data);

        $actual = array_group_by($data, ['group']);

        $this->assertSame(
            [
                'Mammals' => [$data[0], $data[1]],
                'Birds'   => [$data[2]],
            ],
            $actual,
        );
        $this->assertInstanceOf(stdClass::class, $actual['Mammals'][0]);
    }

    public function testArrayGroupByWithNestedObjectRows(): void
    {
        $data = [
            (object) [
                'id' => 1,
                'hr' => (object) [
                    'department' => 'Engineering',
                ],
            ],
            (object) [
                'id' => 2,
                'hr' => (object) [
                    'department' => 'Marketing',
                ],
            ],
            (object) [
                'id' => 3,
                'hr' => (object) [
                    'department' => 'Engineering',
                ],
            ],
        ];

        $actual = array_group_by($data, ['hr.department']);

        $this->assertSame(
            [
                'Engineering' => [$data[0], $data[2]],
                'Marketing'   => [$data[1]],
            ],
            $actual,
        );
    }

    public function testArrayGroupByWithEntityRows(): void
    {
        $a      = new SomeEntity();
        $a->foo = 'A';
        $a->bar = 'x';

        $b      = new SomeEntity();
        $b->foo = 'B';
        $b->bar = 'y';

        $c      = new SomeEntity();
        $c->foo = 'A';
        $c->bar = 'z';

        $actual = array_group_by([$a, $b, $c], ['foo']);

        $this->assertSame(
            [
                'A' => [$a, $c],
                'B' => [$b],
            ],
            $actual,
        );
        $this->assertSame($a, $actual['A'][0]);
    }

    public function testArrayGroupByFloatKey(): void
    {
        $originalPrecision          = ini_get('precision');
        $originalSerializePrecision = ini_get('serialize_precision');

        ini_set('precision', '14');
        ini_set('serialize_precision', '14');

        try {
            $data = [
                ['id' => 1, 'score' => 1.5],
                ['id' => 2, 'score' => 1.9],
                ['id' => 3, 'score' => 1.5],
                ['id' => 4, 'score' => 100_000_000_000_001.0],
                ['id' => 5, 'score' => 100_000_000_000_002.0],
                ['id' => 6, 'score' => 100_000_000_000_000.5],
                ['id' => 10, 'score' => 100_000_000_000_001.5],
                ['id' => 7, 'score' => INF],
                ['id' => 8, 'score' => -INF],
                ['id' => 9, 'score' => NAN],
            ];

            $expected = [
                '1.5' => [
                    ['id' => 1, 'score' => 1.5],
                    ['id' => 3, 'score' => 1.5],
                ],
                '1.9' => [
                    ['id' => 2, 'score' => 1.9],
                ],
                100_000_000_000_001 => [
                    ['id' => 4, 'score' => 100_000_000_000_001.0],
                ],
                100_000_000_000_002 => [
                    ['id' => 5, 'score' => 100_000_000_000_002.0],
                ],
                '100000000000000.5' => [
                    ['id' => 6, 'score' => 100_000_000_000_000.5],
                ],
                '100000000000001.5' => [
                    ['id' => 10, 'score' => 100_000_000_000_001.5],
                ],
                'INF' => [
                    ['id' => 7, 'score' => INF],
                ],
                '-INF' => [
                    ['id' => 8, 'score' => -INF],
                ],
                'NAN' => [
                    ['id' => 9, 'score' => NAN],
                ],
            ];

            $actual = array_group_by($data, ['score']);

            $this->assertSame(array_keys($expected), array_keys($actual));
            $this->assertSame(array_slice($expected, 0, -1, true), array_slice($actual, 0, -1, true));
            $this->assertCount(1, $actual['NAN']);
            $this->assertSame(9, $actual['NAN'][0]['id']);
            $this->assertNan($actual['NAN'][0]['score']);
        } finally {
            if ($originalPrecision !== false) {
                ini_set('precision', $originalPrecision);
            }

            if ($originalSerializePrecision !== false) {
                ini_set('serialize_precision', $originalSerializePrecision);
            }
        }
    }
}
