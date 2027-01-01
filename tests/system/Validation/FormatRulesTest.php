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

namespace CodeIgniter\Validation;

use CodeIgniter\Test\CIUnitTestCase;
use Generator;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\Validation\TestRules;

/**
 * @internal
 *
 * @no-final
 */
#[Group('Others')]
class FormatRulesTest extends CIUnitTestCase
{
    protected const FORMAT_RULES_CLASS = FormatRules::class;
    public const ALPHABET              = 'abcdefghijklmnopqrstuvwxyzABCDEFGHLIJKLMNOPQRSTUVWXYZ';
    public const ALPHANUMERIC          = 'abcdefghijklmnopqrstuvwxyzABCDEFGHLIJKLMNOPQRSTUVWXYZ0123456789';

    protected Validation $validation;

    /**
     * @var array<string, array<array-key, array<string, string>|string>>
     */
    protected array $config = [
        'ruleSets' => [
            Rules::class,
            FormatRules::class,
            FileRules::class,
            CreditCardRules::class,
            TestRules::class,
        ],
        'groupA' => [
            'foo' => 'required|min_length[5]',
        ],
        'groupA_errors' => [
            'foo' => [
                'min_length' => 'Shame, shame. Too short.',
            ],
        ],
    ];

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->validation = new Validation((object) $this->config, service('renderer'));
        $this->validation->reset();
    }

    public function testRegexMatch(): void
    {
        $data = [
            'foo'   => 'abcde',
            'phone' => '0987654321',
        ];

        $this->validation->setRules([
            'foo'   => 'regex_match[/[a-z]/]',
            'phone' => 'regex_match[/^(01[2689]|09)[0-9]{8}$/]',
        ]);

        $this->assertTrue($this->validation->run($data));
    }

    public function testRegexMatchFalse(): void
    {
        $data = [
            'foo'   => 'abcde',
            'phone' => '09876543214',
        ];

        $this->validation->setRules([
            'foo'   => 'regex_match[\d]',
            'phone' => 'regex_match[/^(01[2689]|09)[0-9]{8}$/]',
        ]);

        $this->assertFalse($this->validation->run($data));
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/9596
     */
    public function testRegexMatchWithArrayData(): void
    {
        $data = [
            ['uid' => '2025/06/000001'],
            ['uid' => '2025/06/000002'],
            ['uid' => '2025/06/000003'],
            ['uid' => '2025/06/000004'],
            ['uid' => '2025/06/000005'],
        ];

        $this->validation->setRules([
            '*.uid' => 'regex_match[/^(\d{4})\/(0[1-9]|1[0-2])\/\d{6}$/]',
        ]);

        $this->assertTrue($this->validation->run($data));
    }

    public function testRegexMatchWithPlaceholder(): void
    {
        $data = [
            'code'       => 'ABC1234',
            'phone'      => '1234567890',
            'prefix'     => 'ABC',
            'min_digits' => 10,
            'max_digits' => 15,
        ];

        $this->validation->setRules([
            'prefix'     => 'required|string',
            'min_digits' => 'required|integer',
            'max_digits' => 'required|integer',
            'code'       => 'required|regex_match[/^{{prefix}}\d{4}$/]',
            'phone'      => 'required|regex_match[/^\d{{{min_digits}},{{max_digits}}}$/]',
        ]);

        $result = $this->validation->run($data);
        $this->assertTrue($result);
    }

    #[DataProvider('provideValidUrl')]
    public function testValidURL(?string $url, bool $isLoose, bool $isStrict): void
    {
        $data = [
            'foo' => $url,
        ];

        $this->validation->setRules([
            'foo' => 'valid_url',
        ]);

        $this->assertSame($isLoose, $this->validation->run($data));
    }

    #[DataProvider('provideValidUrl')]
    public function testValidURLStrict(?string $url, bool $isLoose, bool $isStrict): void
    {
        $data = [
            'foo' => $url,
        ];

        $this->validation->setRules([
            'foo' => 'valid_url_strict',
        ]);

        $this->assertSame($isStrict, $this->validation->run($data));
    }

    /**
     * @return iterable<array{string|null, bool, bool}>
     */
    public static function provideValidUrl(): iterable
    {
        yield from [
            [
                'www.codeigniter.com',
                true,
                false,
            ],
            [
                'http://codeigniter.com',
                true,
                true,
            ],
            // https://bugs.php.net/bug.php?id=51192
            [
                'http://accept-dashes.tld',
                true,
                true,
            ],
            [
                'http://reject_underscores',
                false,
                false,
            ],
            // https://github.com/bcit-ci/CodeIgniter/issues/4415
            [
                'http://[::1]/ipv6',
                true,
                true,
            ],
            [
                'htt://www.codeigniter.com',
                false,
                false,
            ],
            [
                '',
                false,
                false,
            ],
            // https://github.com/codeigniter4/CodeIgniter4/issues/3156
            [
                'codeigniter',
                true,   // What?
                false,
            ],
            [
                'code igniter',
                false,
                false,
            ],
            [
                null,
                false,
                false,
            ],
            [
                'http://',
                true,   // Why?
                false,
            ],
            [
                'http:///oops.com',
                false,
                false,
            ],
            [
                '123.com',
                true,
                false,
            ],
            [
                'abc.123',
                true,
                false,
            ],
            [
                'http:8080//abc.com',
                true,   // Insane?
                false,
            ],
            [
                'mailto:support@codeigniter.com',
                true,
                false,
            ],
            [
                '//example.com',
                false,
                false,
            ],
            [
                "http://www.codeigniter.com\n",
                false,
                false,
            ],
        ];
    }

    public function testValidURLStrictWithSchema(): void
    {
        $data = [
            'foo' => 'http://www.codeigniter.com',
        ];

        $this->validation->setRules([
            'foo' => 'valid_url_strict[https]',
        ]);

        $this->assertFalse($this->validation->run($data));
    }

    #[DataProvider('provideValidEmail')]
    public function testValidEmail(?string $email, bool $expected): void
    {
        $data = [
            'foo' => $email,
        ];

        $this->validation->setRules([
            'foo' => 'valid_email',
        ]);

        $this->assertSame($expected, $this->validation->run($data));
    }

    /**
     * @return iterable<array{string|null, bool}>
     */
    public static function provideValidEmail(): iterable
    {
        yield from [
            [
                'email@sample.com',
                true,
            ],
            [
                'valid_email',
                false,
            ],
            [
                null,
                false,
            ],
        ];

        yield 'IDN longer than 254 bytes' => [
            'a@' . implode('.', [
                str_repeat("\u{00E4}", 50),
                str_repeat("\u{00E4}", 50),
                str_repeat("\u{00E4}", 50),
            ]) . '.com',
            true,
        ];

        // UTS46 removes soft hyphens, leaving a valid ASCII address.
        yield '254 Unicode characters' => ['a@' . str_repeat("\u{00AD}", 241) . 'example.com', true];

        yield '255 Unicode characters' => ['a@' . str_repeat("\u{00AD}", 242) . 'example.com', false];
    }

    public function testValidEmailRejectsInputOver1016Bytes(): void
    {
        $email = 'a@' . str_repeat("\u{00AD}", 502) . 'example.com';
        $this->assertSame(1_017, strlen($email));

        $this->validation->setRules(['foo' => 'valid_email']);

        $this->assertFalse($this->validation->run(['foo' => $email]));
    }

    #[DataProvider('provideValidEmails')]
    public function testValidEmails(?string $email, bool $expected): void
    {
        $data = [
            'foo' => $email,
        ];

        $this->validation->setRules([
            'foo' => 'valid_emails',
        ]);

        $this->assertSame($expected, $this->validation->run($data));
    }

    /**
     * @return iterable<array{string|null, bool}>
     */
    public static function provideValidEmails(): iterable
    {
        yield from [
            [
                '1@sample.com,2@sample.com',
                true,
            ],
            [
                '1@sample.com, 2@sample.com',
                true,
            ],
            [
                'email@sample.com',
                true,
            ],
            [
                '@sample.com,2@sample.com,validemail@email.ca',
                false,
            ],
            [
                null,
                false,
            ],
            [
                ',',
                false,
            ],
        ];

        yield 'oversized email in list' => [
            'first@example.com, a@' . str_repeat("\u{00AD}", 242) . 'example.com',
            false,
        ];
    }

    #[DataProvider('provideValidIP')]
    public function testValidIP(?string $ip, ?string $which, bool $expected): void
    {
        $data = [
            'foo' => $ip,
        ];

        $this->validation->setRules([
            'foo' => "valid_ip[{$which}]",
        ]);

        $this->assertSame($expected, $this->validation->run($data));
    }

    /**
     * @return iterable<array{string|null, string|null, bool}>
     */
    public static function provideValidIP(): iterable
    {
        yield from [
            [
                '127.0.0.1',
                null,
                true,
            ],
            [
                '127.0.0.1',
                'ipv4',
                true,
            ],
            [
                '2001:0db8:85a3:0000:0000:8a2e:0370:7334',
                null,
                true,
            ],
            [
                '2001:0db8:85a3:0000:0000:8a2e:0370:7334',
                'ipv6',
                true,
            ],
            [
                '2001:0db8:85a3:0000:0000:8a2e:0370:7334',
                'ipv4',
                false,
            ],
            [
                '127.0.0.1',
                'ipv6',
                false,
            ],
            [
                'H001:0db8:85a3:0000:0000:8a2e:0370:7334',
                null,
                false,
            ],
            [
                '127.0.0.259',
                null,
                false,
            ],
            [
                null,
                null,
                false,
            ],
        ];
    }

    /**
     * @param int|string $str
     */
    #[DataProvider('provideString')]
    public function testString($str, bool $expected): void
    {
        $data = [
            'foo' => $str,
        ];

        $this->validation->setRules([
            'foo' => 'string',
        ]);

        $this->assertSame($expected, $this->validation->run($data));
    }

    /**
     * @return iterable<array{int|string, bool}>
     */
    public static function provideString(): iterable
    {
        yield from [
            [
                '123',
                true,
            ],
            [
                123,
                false,
            ],
            [
                'hello',
                true,
            ],
        ];
    }

    #[DataProvider('provideAlpha')]
    public function testAlpha(?string $str, bool $expected): void
    {
        $data = [
            'foo' => $str,
        ];

        $this->validation->setRules([
            'foo' => 'alpha',
        ]);

        $this->assertSame($expected, $this->validation->run($data));
    }

    /**
     * @return iterable<array{int|string, bool}>
     */
    public static function provideAlpha(): iterable
    {
        yield from [
            [
                self::ALPHABET,
                true,
            ],
            [
                self::ALPHABET . ' ',
                false,
            ],
            [
                self::ALPHABET . '1',
                false,
            ],
            [
                self::ALPHABET . '*',
                false,
            ],
            [
                null,
                false,
            ],
        ];
    }

    #[DataProvider('provideAlphaSpace')]
    public function testAlphaSpace(?string $value, bool $expected): void
    {
        $data = [
            'foo' => $value,
        ];

        $this->validation->setRules([
            'foo' => 'alpha_space',
        ]);

        $this->assertSame($expected, $this->validation->run($data));
    }

    /**
     * @return iterable<array{string|null, bool}>
     */
    public static function provideAlphaSpace(): iterable
    {
        yield from [
            [
                null,
                true,
            ],
            [
                self::ALPHABET,
                true,
            ],
            [
                self::ALPHABET . ' ',
                true,
            ],
            [
                self::ALPHABET . "\n",
                false,
            ],
            [
                self::ALPHABET . '1',
                false,
            ],
            [
                self::ALPHABET . '*',
                false,
            ],
        ];
    }

    #[DataProvider('alphaNumericProvider')]
    public function testAlphaNumeric(?string $str, bool $expected): void
    {
        $data = [
            'foo' => $str,
        ];

        $this->validation->setRules([
            'foo' => 'alpha_numeric',
        ]);

        $this->assertSame($expected, $this->validation->run($data));
    }

    /**
     * @return iterable<array{string|null, bool}>
     */
    public static function alphaNumericProvider(): iterable
    {
        yield from [
            [
                self::ALPHANUMERIC,
                true,
            ],
            [
                self::ALPHANUMERIC . '\ ',
                false,
            ],
            [
                self::ALPHANUMERIC . '_',
                false,
            ],
            [
                null,
                false,
            ],
        ];
    }

    #[DataProvider('provideAlphaNumericPunct')]
    public function testAlphaNumericPunct(?string $str, bool $expected): void
    {
        $data = [
            'foo' => $str,
        ];

        $this->validation->setRules([
            'foo' => 'alpha_numeric_punct',
        ]);

        $this->assertSame($expected, $this->validation->run($data));
    }

    /**
     * @return iterable<array{string|null, bool}>
     */
    public static function provideAlphaNumericPunct(): iterable
    {
        yield from [
            [
                self::ALPHANUMERIC . ' ~!#$%&*-_+=|:.',
                true,
            ],
            [
                self::ALPHANUMERIC . '`',
                false,
            ],
            [
                self::ALPHANUMERIC . "\n",
                false,
            ],
            [
                self::ALPHANUMERIC . '@',
                false,
            ],
            [
                self::ALPHANUMERIC . '^',
                false,
            ],
            [
                self::ALPHANUMERIC . '(',
                false,
            ],
            [
                self::ALPHANUMERIC . ')',
                false,
            ],
            [
                self::ALPHANUMERIC . '\\',
                false,
            ],
            [
                self::ALPHANUMERIC . '{',
                false,
            ],
            [
                self::ALPHANUMERIC . '}',
                false,
            ],
            [
                self::ALPHANUMERIC . '[',
                false,
            ],
            [
                self::ALPHANUMERIC . ']',
                false,
            ],
            [
                self::ALPHANUMERIC . '"',
                false,
            ],
            [
                self::ALPHANUMERIC . "'",
                false,
            ],
            [
                self::ALPHANUMERIC . '<',
                false,
            ],
            [
                self::ALPHANUMERIC . '>',
                false,
            ],
            [
                self::ALPHANUMERIC . '/',
                false,
            ],
            [
                null,
                false,
            ],
        ];
    }

    #[DataProvider('alphaNumericProvider')]
    public function testAlphaNumericSpace(?string $str, bool $expected): void
    {
        $data = [
            'foo' => $str,
        ];

        $this->validation->setRules([
            'foo' => 'alpha_numeric_space',
        ]);

        $this->assertSame($expected, $this->validation->run($data));
    }

    public function alphaNumericSpaceProvider(): Generator
    {
        yield from [
            [
                ' ' . self::ALPHANUMERIC,
                true,
            ],
            [
                ' ' . self::ALPHANUMERIC . '-',
                false,
            ],
            [
                ' ' . self::ALPHANUMERIC . "\n",
                false,
            ],
            [
                null,
                false,
            ],
        ];
    }

    #[DataProvider('provideAlphaDash')]
    public function testAlphaDash(?string $str, bool $expected): void
    {
        $data = [
            'foo' => $str,
        ];

        $this->validation->setRules([
            'foo' => 'alpha_dash',
        ]);

        $this->assertSame($expected, $this->validation->run($data));
    }

    /**
     * @return iterable<array{string|null, bool}>
     */
    public static function provideAlphaDash(): iterable
    {
        yield from [
            [
                self::ALPHANUMERIC . '-',
                true,
            ],
            [
                self::ALPHANUMERIC . '-\ ',
                false,
            ],
            [
                self::ALPHANUMERIC . "-\n",
                false,
            ],
            [
                null,
                false,
            ],
        ];
    }

    #[DataProvider('provideHex')]
    public function testHex(?string $str, bool $expected): void
    {
        $data = [
            'foo' => $str,
        ];

        $this->validation->setRules([
            'foo' => 'hex',
        ]);

        $this->assertSame($expected, $this->validation->run($data));
    }

    /**
     * @return iterable<array{string|null, bool}>
     */
    public static function provideHex(): iterable
    {
        yield from [
            [
                'abcdefABCDEF0123456789',
                true,
            ],
            [
                self::ALPHANUMERIC,
                false,
            ],
            [
                'asdfjkl;',
                false,
            ],
            [
                null,
                false,
            ],
        ];
    }

    #[DataProvider('provideNumeric')]
    public function testNumeric(?string $str, bool $expected): void
    {
        $data = [
            'foo' => $str,
        ];

        $this->validation->setRules([
            'foo' => 'numeric',
        ]);

        $this->assertSame($expected, $this->validation->run($data));
    }

    /**
     * @return iterable<array{string|null, bool}>
     */
    public static function provideNumeric(): iterable
    {
        yield from [
            [
                '0',
                true,
            ],
            [
                '12314',
                true,
            ],
            [
                '-42',
                true,
            ],
            [
                '+42',
                true,
            ],
            [
                "+42\n",
                false,
            ],
            [
                '123a',
                false,
            ],
            [
                '--1',
                false,
            ],
            [
                null,
                false,
            ],
        ];
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/5374
     *
     * @param bool|list<int>|null $value
     */
    #[DataProvider('provideInvalidIntegerType')]
    public function testIntegerWithInvalidTypeData(array|bool|null $value, bool $expected): void
    {
        $this->validation->setRules([
            'foo' => 'integer',
        ]);

        $data = [
            'foo' => $value,
        ];
        $this->assertSame($expected, $this->validation->run($data));
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/5374
     *
     * @param bool|list<int>|null $value
     */
    #[DataProvider('provideInvalidIntegerType')]
    public function testNumericWithInvalidTypeData(array|bool|null $value, bool $expected): void
    {
        $this->validation->setRules([
            'foo' => 'numeric',
        ]);

        $data = [
            'foo' => $value,
        ];
        $this->assertSame($expected, $this->validation->run($data));
    }

    /**
     * @return iterable<array{mixed, bool}>
     */
    public static function provideInvalidIntegerType(): iterable
    {
        // TypeError : CodeIgniter\Validation\FormatRules::integer(): Argument #1 ($str) must be of type ?string, array given
        // yield 'array with int' => [
        // [555],
        // false,
        // ];

        // TypeError : CodeIgniter\Validation\FormatRules::integer(): Argument #1 ($str) must be of type ?string, array given
        // yield 'empty array' => [
        // [],
        // false,
        // ];

        yield 'bool true' => [
            true,
            true,  // incorrect
        ];

        yield 'bool false' => [
            false,
            false,
        ];

        yield 'null' => [
            null,
            false,
        ];
    }

    #[DataProvider('provideInteger')]
    public function testInteger(?string $str, bool $expected): void
    {
        $data = [
            'foo' => $str,
        ];

        $this->validation->setRules([
            'foo' => 'integer',
        ]);

        $this->assertSame($expected, $this->validation->run($data));
    }

    /**
     * @return iterable<array{string|null, bool}>
     */
    public static function provideInteger(): iterable
    {
        yield from [
            [
                '0',
                true,
            ],
            [
                '42',
                true,
            ],
            [
                '-1',
                true,
            ],
            [
                "+42\n",
                false,
            ],
            [
                '123a',
                false,
            ],
            [
                '1.9',
                false,
            ],
            [
                '--1',
                false,
            ],
            [
                null,
                false,
            ],
        ];
    }

    #[DataProvider('provideNumericAndDecimalDoNotExhaustPcreBacktrackLimit')]
    public function testNumericAndDecimalDoNotExhaustPcreBacktrackLimit(string $rule): void
    {
        $rulesClass = static::FORMAT_RULES_CLASS;
        $rules      = new $rulesClass();

        $previousBacktrackLimit = ini_get('pcre.backtrack_limit');
        ini_set('pcre.backtrack_limit', '1000');

        try {
            $this->assertFalse($rules->{$rule}(str_repeat('7', 2_000) . 'x'));
            $this->assertSame(PREG_NO_ERROR, preg_last_error());
        } finally {
            ini_set('pcre.backtrack_limit', (string) $previousBacktrackLimit);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideNumericAndDecimalDoNotExhaustPcreBacktrackLimit(): iterable
    {
        yield 'numeric' => ['numeric'];

        yield 'decimal' => ['decimal'];
    }

    #[DataProvider('provideDecimal')]
    public function testDecimal(?string $str, bool $expected): void
    {
        $data = [
            'foo' => $str,
        ];

        $this->validation->setRules([
            'foo' => 'decimal',
        ]);

        $this->assertSame($expected, $this->validation->run($data));
    }

    /**
     * @return iterable<array{string|null, bool}>
     */
    public static function provideDecimal(): iterable
    {
        yield from [
            [
                '1.0',
                true,
            ],
            [
                '-0.98',
                true,
            ],
            [
                '0',
                true,
            ],
            [
                "0\n",
                false,
            ],
            [
                '1.0a',
                false,
            ],
            [
                '-i',
                false,
            ],
            [
                '--1',
                false,
            ],
            [
                null,
                false,
            ],
            [
                '.25',
                true,
            ],
        ];
    }

    #[DataProvider('provideNatural')]
    public function testNatural(?string $str, bool $expected): void
    {
        $data = [
            'foo' => $str,
        ];

        $this->validation->setRules([
            'foo' => 'is_natural',
        ]);

        $this->assertSame($expected, $this->validation->run($data));
    }

    /**
     * @return iterable<array{string|null, bool}>
     */
    public static function provideNatural(): iterable
    {
        yield from [
            [
                '0',
                true,
            ],
            [
                '12',
                true,
            ],
            [
                '42a',
                false,
            ],
            [
                '-1',
                false,
            ],
            [
                null,
                false,
            ],
        ];
    }

    #[DataProvider('provideNaturalNoZero')]
    public function testNaturalNoZero(?string $str, bool $expected): void
    {
        $data = [
            'foo' => $str,
        ];

        $this->validation->setRules([
            'foo' => 'is_natural_no_zero',
        ]);

        $this->assertSame($expected, $this->validation->run($data));
    }

    /**
     * @return iterable<array{string|null, bool}>
     */
    public static function provideNaturalNoZero(): iterable
    {
        yield from [
            [
                '0',
                false,
            ],
            [
                '12',
                true,
            ],
            [
                '42a',
                false,
            ],
            [
                '-1',
                false,
            ],
            [
                null,
                false,
            ],
        ];
    }

    #[DataProvider('provideBase64')]
    public function testBase64(?string $str, bool $expected): void
    {
        $data = [
            'foo' => $str,
        ];

        $this->validation->setRules([
            'foo' => 'valid_base64',
        ]);

        $this->assertSame($expected, $this->validation->run($data));
    }

    /**
     * @return iterable<array{string|null, bool}>
     */
    public static function provideBase64(): iterable
    {
        yield from [
            [
                base64_encode('string'),
                true,
            ],
            [
                'FA08GG',
                false,
            ],
            [
                'dGVszdA==',
                false,
            ],
            [
                null,
                false,
            ],
        ];
    }

    #[DataProvider('provideValidInteger')]
    public function testValidInteger(int|string $value, int $expected): void
    {
        $this->validation->setRules(['page' => 'valid_integer']);

        $this->assertTrue($this->validation->run(['page' => $value]));
        $this->assertSame(['page' => $value], $this->validation->getValidated());
        $this->assertSame($expected, $this->validation->getValidatedInput()->integer('page'));
    }

    /**
     * @return iterable<array{int|string, int}>
     */
    public static function provideValidInteger(): iterable
    {
        yield from [
            [0, 0],
            ['0', 0],
            ['+42', 42],
            [' -7 ', -7],
            [(string) PHP_INT_MIN, PHP_INT_MIN],
            [(string) PHP_INT_MAX, PHP_INT_MAX],
        ];
    }

    #[DataProvider('provideValidFloat')]
    public function testValidFloat(float|int|string $value, float $expected): void
    {
        $this->validation->setRules(['rating' => 'valid_float']);

        $this->assertTrue($this->validation->run(['rating' => $value]));
        $this->assertSame($expected, $this->validation->getValidatedInput()->float('rating'));
    }

    /**
     * @return iterable<array{float|int|string, float}>
     */
    public static function provideValidFloat(): iterable
    {
        yield from [
            [0, 0.0],
            [0.00001, 0.00001],
            ['-1.5', -1.5],
            ['1e-5', 0.00001],
            ['.5', 0.5],
        ];
    }

    #[DataProvider('provideValidBoolean')]
    public function testValidBoolean(bool|int|string $value, bool $expected): void
    {
        $this->validation->setRules(['active' => 'field_exists|valid_boolean']);

        $this->assertTrue($this->validation->run(['active' => $value]));
        $this->assertSame($expected, $this->validation->getValidatedInput()->boolean('active'));
    }

    /**
     * @return iterable<array{bool|int|string, bool}>
     */
    public static function provideValidBoolean(): iterable
    {
        foreach ([true, 1, '1', 'true', 'YES', 'on'] as $value) {
            yield [$value, true];
        }

        foreach ([false, 0, '0', 'false', 'No', 'off'] as $value) {
            yield [$value, false];
        }
    }

    #[DataProvider('provideInvalidScalar')]
    public function testInvalidScalar(string $rule, mixed $value): void
    {
        $this->validation->setRules(['item' => $rule]);

        $this->assertFalse($this->validation->run(['item' => $value]));
        $this->assertArrayHasKey('item', $this->validation->getErrors());
    }

    /**
     * @return iterable<array{string, mixed}>
     */
    public static function provideInvalidScalar(): iterable
    {
        foreach (['valid_integer', 'valid_float', 'valid_boolean'] as $rule) {
            foreach ([null, '', '   ', [], ['1'], 'invalid'] as $value) {
                yield [$rule, $value];
            }
        }

        foreach ([true, 1.0, '007', '1e2', PHP_INT_MAX . '0', PHP_INT_MIN . '0'] as $value) {
            yield ['valid_integer', $value];
        }

        foreach ([true, false, INF, -INF, NAN, '1e999', '1,5'] as $value) {
            yield ['valid_float', $value];
        }

        foreach ([1.0, 2, '01'] as $value) {
            yield ['valid_boolean', $value];
        }
    }

    public function testOptionalScalarFieldsRejectSuppliedInvalidValues(): void
    {
        $this->validation->setRules([
            'page'   => 'if_exist|valid_integer',
            'rating' => 'if_exist|valid_float',
            'active' => 'if_exist|valid_boolean',
        ]);

        $this->assertTrue($this->validation->run([]));
        $this->assertSame(1, $this->validation->getValidatedInput()->integer('page', 1));

        $this->assertFalse($this->validation->run(['page' => '', 'rating' => null, 'active' => []]));
        $this->assertSame([
            'page'   => 'The page field must contain a valid integer.',
            'rating' => 'The rating field must contain a finite number.',
            'active' => 'The active field must contain a valid boolean value.',
        ], $this->validation->getErrors());
    }

    #[DataProvider('provideJson')]
    public function testJson(?string $str, bool $expected): void
    {
        $data = [
            'foo' => $str,
        ];

        $this->validation->setRules([
            'foo' => 'valid_json',
        ]);

        $this->assertSame($expected, $this->validation->run($data));
    }

    /**
     * @return iterable<array{string|null, bool}>
     */
    public static function provideJson(): iterable
    {
        yield from [
            [
                'null',
                true,
            ],
            [
                '"null"',
                true,
            ],
            [
                '600100825',
                true,
            ],
            [
                '{"A":"Yay.", "B":[0,5]}',
                true,
            ],
            [
                '[0,"2",2.2,"3.3"]',
                true,
            ],
            [
                null,
                false,
            ],
            [
                '600-Nope. Should not pass.',
                false,
            ],
            [
                '{"A":SHOULD_NOT_PASS}',
                false,
            ],
            [
                '[0,"2",2.2 "3.3"]',
                false,
            ],
        ];
    }

    #[DataProvider('provideTimeZone')]
    public function testTimeZone(?string $str, bool $expected): void
    {
        $data = [
            'foo' => $str,
        ];

        $this->validation->setRules([
            'foo' => 'timezone',
        ]);

        $this->assertSame($expected, $this->validation->run($data));
    }

    /**
     * @return iterable<array{string|null, bool}>
     */
    public static function provideTimeZone(): iterable
    {
        yield from [
            [
                'America/Chicago',
                true,
            ],
            [
                'america/chicago',
                false,
            ],
            [
                'foo/bar',
                false,
            ],
            [
                null,
                false,
            ],
        ];
    }

    #[DataProvider('provideValidDate')]
    public function testValidDate(?string $str, ?string $format, bool $expected): void
    {
        $data = [
            'foo' => $str,
        ];

        $this->validation->setRules([
            'foo' => $format === null ? 'valid_date' : "valid_date[{$format}]",
        ]);

        $this->assertSame($expected, $this->validation->run($data));
    }

    /**
     * @return iterable<array{string|null, string|null, bool}>
     */
    public static function provideValidDate(): iterable
    {
        yield from [
            [
                null,
                'Y-m-d',
                false,
            ],
            [
                "\0",
                null,
                false,
            ],
            [
                "\0January 3, 2025",
                null,
                false,
            ],
            [
                "2025-01-03\0",
                null,
                false,
            ],
            [
                "2025-01-03\0",
                'Y-m-d',
                false,
            ],
            [
                "2025-01-03\0 12:00:00",
                'Y-m-d H:i:s',
                false,
            ],
            [
                '2025-01-03',
                '',
                true,
            ],
            [
                'Sun',
                'D',
                true,
            ],
            [
                'Sun',
                'd',
                false,
            ],
            [
                'Sun',
                null,
                true,
            ],
            [
                '1500',
                'Y',
                true,
            ],
            [
                '1500',
                'y',
                false,
            ],
            [
                '1500',
                null,
                true,
            ],
            [
                '09:26:05',
                'H:i:s',
                true,
            ],
            [
                '09:26:5',
                'H:i:s',
                false,
            ],
            [
                '1992-02-29',
                'Y-m-d',
                true,
            ],
            [
                '1991-02-29',
                'Y-m-d',
                false,
            ],
            [
                '1718-05-10 15:25:59',
                'Y-m-d H:i:s',
                true,
            ],
            [
                '1718-05-10 15:5:59',
                'Y-m-d H:i:s',
                false,
            ],
            [
                'Thu, 31 Oct 2013 13:31:00',
                'D, d M Y H:i:s',
                true,
            ],
            [
                'Thu, 31 Jun 2013 13:31:00',
                'D, d M Y H:i:s',
                false,
            ],
            [
                'Thu, 31 Jun 2013 13:31:00',
                null,
                true,
            ],
            [
                '07.05.03',
                'm.d.y',
                true,
            ],
            [
                '07.05.1803',
                'm.d.y',
                false,
            ],
            [
                '19890109',
                'Ymd',
                true,
            ],
            [
                '198919',
                'Ymd',
                false,
            ],
            [
                '2, 7, 2001',
                'j, n, Y',
                true,
            ],
            [
                '2, 17, 2001',
                'j, n, Y',
                false,
            ],
            [
                '09-42-25, 12-11-17',
                'h-i-s, j-m-y',
                true,
            ],
            [
                '09-42-25, 12-00-17',
                'h-i-s, j-m-y',
                false,
            ],
            [
                '09-42-25, 12-00-17',
                null,
                false,
            ],
            [
                'November 12, 2017, 9:42 am',
                'F j, Y, g:i a',
                true,
            ],
            [
                'November 12, 2017, 19:42 am',
                'F j, Y, g:i a',
                false,
            ],
            [
                'November 12, 2017, 9:42 am',
                null,
                true,
            ],
            [
                'Monday 8th of August 2005 03:12:46 PM',
                'l jS \of F Y h:i:s A',
                true,
            ],
            [
                'Monday 8th of August 2005 13:12:46 PM',
                'l jS \of F Y h:i:s A',
                false,
            ],
            [
                '23:01:59 is now',
                'H:m:s \i\s \n\o\w',
                true,
            ],
            [
                '23:01:59 is now',
                'H:m:s is now',
                false,
            ],
            [
                '12/11/2017',
                'd/m/Y',
                true,
            ],
        ];
    }
}
