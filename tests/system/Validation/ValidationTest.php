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

use CodeIgniter\Config\Services;
use CodeIgniter\Database\Config as DatabaseConfig;
use CodeIgniter\Exceptions\InvalidArgumentException;
use CodeIgniter\HTTP\Exceptions\HTTPException;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\SiteURI;
use CodeIgniter\HTTP\UserAgent;
use CodeIgniter\Input\ValidatedInput;
use CodeIgniter\Superglobals;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Validation\Exceptions\ValidationException;
use Config\App;
use Override;
use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\ExpectationFailedException;
use stdClass;
use Tests\Support\Validation\TestRules;
use Throwable;

/**
 * @internal
 *
 * @no-final
 */
#[BackupGlobals(true)]
#[Group('Others')]
class ValidationTest extends CIUnitTestCase
{
    protected Validation $validation;

    /**
     * @var array<string, array<array-key, array<string, array<string, string>|string>|string>|string>
     */
    protected static array $config = [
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
        'login' => [
            'username' => [
                'label'  => 'Username',
                'rules'  => 'required',
                'errors' => [
                    'required' => 'custom username required error msg.',
                ],
            ],
            'password' => [
                'label'  => 'Password',
                'rules'  => 'required',
                'errors' => [
                    'required' => 'custom password required error msg.',
                ],
            ],
        ],
        'groupA_errors' => [
            'foo' => [
                'min_length' => 'Shame, shame. Too short.',
            ],
        ],
        'groupX'    => 'Not an array, so not a real group',
        'templates' => [
            'list'   => 'CodeIgniter\Validation\Views\list',
            'single' => 'CodeIgniter\Validation\Views\single',
        ],
    ];

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->resetServices();
        // resetServices() does not clear Database::$instances; drop shared
        // connections so later DatabaseLive tests cannot reuse a stale handle.
        $this->closeSharedDatabaseConnections();
        $this->app = $this->createApplication();

        Services::injectMock('superglobals', new Superglobals());

        $this->validation = new Validation((object) static::$config, service('renderer'));
        $this->validation->reset();
    }

    #[Override]
    protected function tearDown(): void
    {
        parent::tearDown();

        $this->closeSharedDatabaseConnections();
    }

    private function closeSharedDatabaseConnections(): void
    {
        foreach (DatabaseConfig::getConnections() as $connection) {
            $connection->close();
        }

        $this->setPrivateProperty(DatabaseConfig::class, 'instances', []);
    }

    public function testSetRulesStoresRules(): void
    {
        $rules = [
            'foo' => 'bar|baz',
            'bar' => 'baz|belch',
        ];
        $this->validation->setRules($rules);

        $expected = [
            'foo' => ['rules' => ['bar', 'baz']],
            'bar' => ['rules' => ['baz', 'belch']],
        ];
        $this->assertSame($expected, $this->validation->getRules());
    }

    public function testSetRuleStoresRule(): void
    {
        $this->validation->setRules([]);
        $this->validation->setRule('foo', null, 'bar|baz');

        $this->assertSame([
            'foo' => [
                'label' => null,
                'rules' => ['bar', 'baz'],
            ],
        ], $this->validation->getRules());
    }

    public function testSetRuleMultipleWithIndividual(): void
    {
        $this->validation->setRule('username', 'Username', 'required|min_length[3]');
        $this->validation->setRule('password', 'Password', ['required', 'min_length[8]', 'alpha_numeric_punct']);

        $this->assertSame([
            'username' => [
                'label' => 'Username',
                'rules' => ['required', 'min_length[3]'],
            ],
            'password' => [
                'label' => 'Password',
                'rules' => [
                    'required',
                    'min_length[8]',
                    'alpha_numeric_punct',
                ],
            ],
        ], $this->validation->getRules());
    }

    public function testSetRuleAddsRule(): void
    {
        $this->validation->setRules([
            'bar' => [
                'label' => null,
                'rules' => 'bar|baz',
            ],
        ]);
        $this->validation->setRule('foo', null, 'foo|foz');

        $this->assertSame([
            'bar' => [
                'label' => null,
                'rules' => ['bar', 'baz'],
            ],
            'foo' => [
                'label' => null,
                'rules' => ['foo', 'foz'],
            ],
        ], $this->validation->getRules());
    }

    public function testSetRuleOverwritesRule(): void
    {
        $this->validation->setRules([
            'foo' => [
                'label' => null,
                'rules' => 'bar|baz',
            ],
        ]);
        $this->validation->setRule('foo', null, 'foo|foz');

        $this->assertSame([
            'foo' => [
                'label' => null,
                'rules' => ['foo', 'foz'],
            ],
        ], $this->validation->getRules());
    }

    public function testSetRuleOverwritesRuleReverse(): void
    {
        $this->validation->setRule('foo', null, 'foo|foz');
        $this->validation->setRules([
            'foo' => [
                'label' => null,
                'rules' => 'bar|baz',
            ],
        ]);

        $this->assertSame([
            'foo' => [
                'label' => null,
                'rules' => ['bar', 'baz'],
            ],
        ], $this->validation->getRules());
    }

    /**
     * @param list<string>|stdClass|string|Validation $rules
     */
    #[DataProvider('provideSetRuleRulesFormat')]
    public function testSetRuleRulesFormat(bool $expected, array|stdClass|string|Validation $rules): void
    {
        if (! $expected) {
            $this->expectException(InvalidArgumentException::class);
            $this->expectExceptionMessage('$rules must be of type string|array');
        }

        $this->validation->setRule('foo', null, $rules);
        $this->addToAssertionCount(1);
    }

    /**
     * @return iterable<array{bool, mixed}>
     */
    public static function provideSetRuleRulesFormat(): iterable
    {
        yield 'fail-simple-object' => [
            false,
            (object) ['required'],
        ];

        yield 'pass-single-string' => [
            true,
            'required',
        ];

        yield 'pass-single-array' => [
            true,
            ['required'],
        ];

        yield 'fail-deep-object' => [
            false,
            new Validation((object) static::$config, service('renderer')),
        ];

        yield 'pass-multiple-string' => [
            true,
            'required|alpha',
        ];

        yield 'pass-multiple-array' => [
            true,
            ['required', 'alpha'],
        ];
    }

    public function testRunReturnsFalseWithNothingToDo(): void
    {
        $this->validation->setRules([]);
        $this->assertFalse($this->validation->run([]));
        $this->assertSame([], $this->validation->getValidated());
    }

    public function testGetValidatedInputReturnsValidatedInputObject(): void
    {
        $this->validation->setRules(['role' => 'required']);
        $this->assertTrue($this->validation->run(['role' => 'administrator']));

        $input = $this->validation->getValidatedInput();

        $this->assertInstanceOf(ValidatedInput::class, $input);
        $this->assertSame('administrator', $input->get('role'));
    }

    public function testPermitNullPreservesExplicitNullAndOmitsMissingFields(): void
    {
        $this->validation->setRules([
            'profile.age'   => 'permit_null|integer',
            'profile.score' => 'permit_null|integer',
        ]);

        $data = ['profile' => ['age' => null]];
        $this->assertTrue($this->validation->run($data));
        $this->assertSame($data, $this->validation->getValidated());

        $input = $this->validation->getValidatedInput();
        $this->assertNull($input->integer('profile.age', 18));
        $this->assertSame(0, $input->integer('profile.score', 0));
    }

    public function testPermitNullEnforcesConditionalRequirements(): void
    {
        $this->validation->setRules([
            'discount' => 'decimal|permit_null|required_with[coupon]',
            'email'    => 'permit_null|valid_email|required_without[profile.phone]',
        ], [
            'discount' => ['required_with' => 'Discount required.'],
            'email'    => ['required_without' => 'Email required.'],
        ]);

        $this->assertTrue($this->validation->run(['discount' => null, 'profile' => ['phone' => '123']]));
        $this->assertFalse($this->validation->run(['coupon' => 'SALE', 'email' => null]));
        $this->assertSame([
            'discount' => 'Discount required.',
            'email'    => 'Email required.',
        ], $this->validation->getErrors());
    }

    public function testPermitNullSkipsCustomRulesAndPreservesCallbackErrorKeys(): void
    {
        $this->validation->setRules([
            'foo' => ['permit_null', static fn (mixed $value): bool => $value === 'abc'],
            'bar' => [$this->rule1(...), 'permit_null'],
            'baz' => ['customError', 'permit_null'],
        ], [
            'foo' => [1 => 'Closure failed.'],
            'bar' => [0 => 'Callable failed.'],
        ]);

        $this->assertTrue($this->validation->run(['foo' => null, 'bar' => null, 'baz' => null]));
        $this->assertFalse($this->validation->run(['foo' => 'xyz', 'bar' => 'xyz', 'baz' => 'xyz']));
        $this->assertSame([
            'foo' => 'Closure failed.',
            'bar' => 'Callable failed.',
            'baz' => 'My lovely error',
        ], $this->validation->getErrors());
    }

    public function testRuleClassesInstantiatedOnce(): void
    {
        $this->validation->setRules([]);
        $this->validation->run([]);
        $count1 = count(
            $this->getPrivateProperty($this->validation, 'ruleSetInstances'),
        );

        $this->validation->run([]);
        $count2 = count(
            $this->getPrivateProperty($this->validation, 'ruleSetInstances'),
        );

        $this->assertSame($count1, $count2);
    }

    public function testRunDoesTheBasics(): void
    {
        $data = ['foo' => 'notanumber'];
        $this->validation->setRules(['foo' => 'is_numeric']);

        $this->assertFalse($this->validation->run($data));
        $this->assertSame([], $this->validation->getValidated());
    }

    public function testRunWithNumericFieldName(): void
    {
        // The array key will be int.
        $data = ['123' => 'notanumber'];
        $this->validation->setRules(['123' => 'is_numeric']);

        $this->assertFalse($this->validation->run($data));
        $this->assertSame([], $this->validation->getValidated());
    }

    public function testClosureRule(): void
    {
        $this->validation->setRules(
            [
                'foo' => ['required', static fn ($value): bool => $value === 'abc'],
            ],
            [
                // Errors
                'foo' => [
                    // Specify the array key for the closure rule.
                    1 => 'The value is not "abc"',
                ],
            ],
        );

        $data   = ['foo' => 'xyz'];
        $result = $this->validation->run($data);

        $this->assertFalse($result);
        $this->assertSame(
            ['foo' => 'The value is not "abc"'],
            $this->validation->getErrors(),
        );
        $this->assertSame([], $this->validation->getValidated());
    }

    public function testClosureRuleWithParamError(): void
    {
        $this->validation->setRules([
            'foo' => [
                'required',
                static function ($value, $data, &$error, $field): bool {
                    if ($value !== 'abc') {
                        $error = 'The ' . $field . ' value is not "abc"';

                        return false;
                    }

                    return true;
                },
            ],
        ]);

        $data   = ['foo' => 'xyz'];
        $result = $this->validation->run($data);

        $this->assertFalse($result);
        $this->assertSame(
            ['foo' => 'The foo value is not "abc"'],
            $this->validation->getErrors(),
        );
        $this->assertSame([], $this->validation->getValidated());
    }

    public function testClosureRuleWithParamErrorPlaceholders(): void
    {
        $this->validation->setRules([
            'status' => [
                'label' => 'Status',
                'rules' => [
                    static function ($value, $data, &$error, $field): bool {
                        if ($value !== 'active') {
                            $error = 'The field {field} must be one of: {param}. Received: {value}';

                            return false;
                        }

                        return true;
                    },
                ],
            ],
        ]);

        $data   = ['status' => 'invalid'];
        $result = $this->validation->run($data);

        $this->assertFalse($result);
        $this->assertSame(
            ['status' => 'The field Status must be one of: . Received: invalid'],
            $this->validation->getErrors(),
        );
    }

    public function testClosureRuleWithLabel(): void
    {
        $this->validation->setRules([
            'secret' => [
                'label'  => 'シークレット',
                'rules'  => ['required', static fn ($value): bool => $value === 'abc'],
                'errors' => [
                    // Specify the array key for the closure rule.
                    1 => 'The {field} is invalid',
                ],
            ],
        ]);

        $data   = ['secret' => 'xyz'];
        $result = $this->validation->run($data);

        $this->assertFalse($result);
        $this->assertSame(
            ['secret' => 'The シークレット is invalid'],
            $this->validation->getErrors(),
        );
    }

    /**
     * Validation rule1
     *
     * @param mixed $value
     */
    public function rule1($value): bool
    {
        return $value === 'abc';
    }

    public function testCallableRule(): void
    {
        $this->validation->setRules(
            [
                'foo' => ['required', $this->rule1(...)],
            ],
            [
                // Errors
                'foo' => [
                    // Specify the array key for the callable rule.
                    1 => 'The value is not "abc"',
                ],
            ],
        );

        $data   = ['foo' => 'xyz'];
        $result = $this->validation->run($data);

        $this->assertFalse($result);
        $this->assertSame(
            ['foo' => 'The value is not "abc"'],
            $this->validation->getErrors(),
        );
        $this->assertSame([], $this->validation->getValidated());
    }

    /**
     * Validation rule2
     *
     * @param array<array-key, mixed> $data
     */
    public function rule2(mixed $value, array $data, ?string &$error, string $field): bool
    {
        if ($value !== 'abc') {
            $error = 'The ' . $field . ' value is not "abc"';

            return false;
        }

        return true;
    }

    /**
     * Validation rule3
     *
     * @param array<string, mixed> $data
     */
    public function rule3(mixed $value, array $data, ?string &$error, string $field): bool
    {
        if ($value !== 'active') {
            $error = 'The field {field} must be one of: {param}. Received: {value}';

            return false;
        }

        return true;
    }

    public function testCallableRuleWithParamError(): void
    {
        $this->validation->setRules([
            'foo' => [
                'required',
                $this->rule2(...),
            ],
        ]);

        $data   = ['foo' => 'xyz'];
        $result = $this->validation->run($data);

        $this->assertFalse($result);
        $this->assertSame(
            ['foo' => 'The foo value is not "abc"'],
            $this->validation->getErrors(),
        );
        $this->assertSame([], $this->validation->getValidated());
    }

    public function testCallableRuleWithParamErrorPlaceholders(): void
    {
        $this->validation->setRules([
            'status' => [
                'label' => 'Status',
                'rules' => [$this->rule3(...)],
            ],
        ]);

        $data   = ['status' => 'invalid'];
        $result = $this->validation->run($data);

        $this->assertFalse($result);
        $this->assertSame(
            ['status' => 'The field Status must be one of: . Received: invalid'],
            $this->validation->getErrors(),
        );
    }

    public function testRuleSetRuleWithParamErrorPlaceholders(): void
    {
        $this->validation->setRules([
            'status' => [
                'label' => 'Status',
                'rules' => 'custom_error_with_param[active,inactive]',
            ],
        ]);

        $data   = ['status' => 'invalid'];
        $result = $this->validation->run($data);

        $this->assertFalse($result);
        $this->assertSame(
            ['status' => 'The Status must be one of: active,inactive. Got: invalid'],
            $this->validation->getErrors(),
        );
    }

    public function testClosureRuleErrorWithUnknownPlaceholderPreserved(): void
    {
        $this->validation->setRules([
            'status' => [
                'rules' => [
                    static function ($value, $data, &$error, $field): bool {
                        $error = 'Value {value} is invalid. See {link} for details.';

                        return false;
                    },
                ],
            ],
        ]);

        $data   = ['status' => 'bad'];
        $result = $this->validation->run($data);

        $this->assertFalse($result);
        $this->assertSame(
            ['status' => 'Value bad is invalid. See {link} for details.'],
            $this->validation->getErrors(),
        );
    }

    public function testCallableRuleWithLabel(): void
    {
        $this->validation->setRules([
            'secret' => [
                'label'  => 'シークレット',
                'rules'  => ['required', $this->rule1(...)],
                'errors' => [
                    // Specify the array key for the callable rule.
                    1 => 'The {field} is invalid',
                ],
            ],
        ]);

        $data   = ['secret' => 'xyz'];
        $result = $this->validation->run($data);

        $this->assertFalse($result);
        $this->assertSame(
            ['secret' => 'The シークレット is invalid'],
            $this->validation->getErrors(),
        );
    }

    public static function ruleAlwaysPass(): bool
    {
        return true;
    }

    public function testPermitEmptyWithCallableArrayRuleAndEmptyValue(): void
    {
        $method = 'rule1';

        $this->validation->setRules([
            // Keep callable-array syntax so Rector does not convert it to a Closure.
            'foo' => ['permit_empty', [$this, $method]],
        ]);

        $this->assertTrue($this->validation->run(['foo' => '']));
    }

    public function testPermitEmptyWithRequiredWithAndCallableArrayRule(): void
    {
        $this->validation->setRules([
            'foo' => ['permit_empty', 'required_with[bar]', [self::class, 'ruleAlwaysPass']],
        ]);

        $this->assertFalse($this->validation->run(['foo' => '', 'bar' => '1']));

        $errors = $this->validation->getErrors();

        $this->assertArrayHasKey('foo', $errors);
        $this->assertSame('The foo field is required when bar is present.', $errors['foo']);
    }

    public function testPermitEmptyWithCallableArrayRuleAndNonEmptyValue(): void
    {
        $method = 'rule1';

        $this->validation->setRules(
            [
                // Keep callable-array syntax so Rector does not convert it to a Closure.
                'foo' => ['permit_empty', [$this, $method]],
            ],
            [
                'foo' => [
                    // Specify the array key for the callable rule.
                    1 => 'The value is not "abc"',
                ],
            ],
        );

        $this->assertFalse($this->validation->run(['foo' => 'xyz']));
        $this->assertSame(
            ['foo' => 'The value is not "abc"'],
            $this->validation->getErrors(),
        );
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/5368
     *
     * @param array<int|string, int|string>|bool|int|string|null $value
     */
    #[DataProvider('provideCanValidatetArrayData')]
    public function testCanValidatetArrayData(array|bool|int|string|null $value, bool $expected): void
    {
        $data = [];
        $this->validation->setRules(['arr' => 'is_array']);

        $data['arr'] = $value;
        $this->assertSame($expected, $this->validation->run($data));
    }

    /**
     * @return iterable<array{mixed, bool}>
     */
    public static function provideCanValidatetArrayData(): iterable
    {
        yield 'list array' => [
            [1, 2, 3, 4, 5],
            true,
        ];

        yield 'associative array' => [
            [
                'username' => 'admin001',
                'role'     => 'administrator',
                'usepass'  => 0,
            ],
            true,
        ];

        yield 'int' => [
            0,
            false,
        ];

        yield 'string int' => [
            '0',
            false,
        ];

        yield 'bool' => [
            false,
            false,
        ];

        yield 'null' => [
            null,
            false,
        ];
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/5374
     *
     * @param bool|list<int>|null $value
     */
    #[DataProvider('provideIsIntWithInvalidTypeData')]
    public function testIsIntWithInvalidTypeData(array|bool|null $value, bool $expected): void
    {
        $this->validation->setRules(['foo' => 'is_int']);

        $data = ['foo' => $value];
        $this->assertSame($expected, $this->validation->run($data));
    }

    /**
     * @return iterable<array{mixed, bool}>
     */
    public static function provideIsIntWithInvalidTypeData(): iterable
    {
        yield 'array with int' => [
            [555],
            false,
        ];

        yield 'empty array' => [
            [],
            false,
        ];

        yield 'bool true' => [
            true,
            false,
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

    public function testRunReturnsLocalizedErrors(): void
    {
        $data = ['foo' => 'notanumber'];
        $this->validation->setRules(['foo' => 'is_numeric']);
        $this->assertFalse($this->validation->run($data));
        $this->assertSame('Validation.is_numeric', $this->validation->getError('foo'));
    }

    public function testRunWithCustomErrors(): void
    {
        $data = [
            'foo' => 'notanumber',
            'bar' => 'notanumber',
        ];
        $messages = [
            'foo' => [
                'is_numeric' => 'Nope. Not a number.',
            ],
            'bar' => [
                'is_numeric' => 'No. Not a number.',
            ],
        ];
        $this->validation->setRules(['foo' => 'is_numeric', 'bar' => 'is_numeric'], $messages);
        $result = $this->validation->run($data);

        $this->assertFalse($result);
        $this->assertSame('Nope. Not a number.', $this->validation->getError('foo'));
        $this->assertSame('No. Not a number.', $this->validation->getError('bar'));
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/6239
     */
    public function testSetRuleWithCustomErrors(): void
    {
        $data = [
            'foo' => 'notanumber',
            'bar' => 'notanumber',
        ];
        $this->validation->setRule(
            'foo',
            'Foo',
            ['foo' => 'is_numeric'],
            ['is_numeric' => 'Nope. Not a number.'],
        );
        $this->validation->setRule(
            'bar',
            'Bar',
            ['bar' => 'is_numeric'],
            ['is_numeric' => 'Nope. Not a number.'],
        );
        $result = $this->validation->run($data);

        $this->assertFalse($result);
        $this->assertSame('Nope. Not a number.', $this->validation->getError('foo'));
        $this->assertSame('Nope. Not a number.', $this->validation->getError('bar'));
    }

    public function testCheck(): void
    {
        $this->assertFalse($this->validation->check('notanumber', 'is_numeric'));
    }

    public function testCheckLocalizedError(): void
    {
        $this->assertFalse($this->validation->check('notanumber', 'is_numeric'));
        $this->assertSame('Validation.is_numeric', $this->validation->getError());
    }

    public function testCheckCustomError(): void
    {
        $this->validation->check('notanumber', 'is_numeric', [
            'is_numeric' => 'Nope. Not a number.',
        ]);
        $this->assertSame('Nope. Not a number.', $this->validation->getError());
    }

    public function testGetErrors(): void
    {
        $data = ['foo' => 'notanumber'];
        $this->validation->setRules(['foo' => 'is_numeric']);
        $result = $this->validation->run($data);

        $this->assertFalse($result);
        $this->assertSame(['foo' => 'Validation.is_numeric'], $this->validation->getErrors());
    }

    public function testGetErrorsWhenNone(): void
    {
        $data = ['foo' => 123];
        $this->validation->setRules(['foo' => 'is_numeric']);
        $result = $this->validation->run($data);

        $this->assertTrue($result);
        $this->assertSame([], $this->validation->getErrors());
    }

    public function testSetErrors(): void
    {
        $this->validation->setRules(['foo' => 'is_numeric']);
        $this->validation->setError('foo', 'Nadda');
        $this->assertSame(['foo' => 'Nadda'], $this->validation->getErrors());
    }

    public function testRulesReturnErrors(): void
    {
        $this->validation->setRules(['foo' => 'customError']);
        $this->assertFalse($this->validation->run(['foo' => 'bar']));
        $this->assertSame(['foo' => 'My lovely error'], $this->validation->getErrors());
    }

    public function testGroupsReadFromConfig(): void
    {
        $data = ['foo' => 'bar'];
        $this->assertFalse($this->validation->run($data, 'groupA'));
        $this->assertSame('Shame, shame. Too short.', $this->validation->getError('foo'));
    }

    public function testGroupsReadFromConfigValid(): void
    {
        $data = ['foo' => 'barsteps'];
        $this->assertTrue($this->validation->run($data, 'groupA'));
    }

    public function testGetRuleGroup(): void
    {
        $this->assertSame([
            'foo' => 'required|min_length[5]',
        ], $this->validation->getRuleGroup('groupA'));
    }

    public function testGetRuleGroupException(): void
    {
        $this->expectException(ValidationException::class);
        $this->validation->getRuleGroup('groupZ');
    }

    public function testSetRuleGroup(): void
    {
        $this->validation->setRuleGroup('groupA');
        $this->assertSame([
            'foo' => ['rules' => ['required', 'min_length[5]']],
        ], $this->validation->getRules());
    }

    public function testSetRuleGroupException(): void
    {
        $this->expectException(ValidationException::class);
        $this->validation->setRuleGroup('groupZ');
    }

    public function testSetRuleGroupWithCustomErrorMessage(): void
    {
        $this->validation->reset();
        $this->validation->setRuleGroup('login');
        $this->validation->run(['username' => 'codeigniter']);

        $this->assertSame([
            'password' => 'custom password required error msg.',
        ], $this->validation->getErrors());
    }

    public function testRunGroupWithCustomErrorMessage(): void
    {
        $this->validation->reset();
        $this->validation->run([
            'username' => 'codeigniter',
        ], 'login');

        $this->assertSame([
            'password' => 'custom password required error msg.',
        ], $this->validation->getErrors());
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/6245
     */
    public function testRunWithCustomErrorsAndAsteriskField(): void
    {
        $data = [
            'foo' => [
                ['bar' => null],
                ['bar' => null],
            ],
        ];
        $this->validation->setRules(
            ['foo.*.bar' => ['label' => 'foo bar', 'rules' => 'required']],
            ['foo.*.bar' => ['required' => 'Required']],
        );
        $this->validation->run($data);
        $this->assertSame([
            'foo.0.bar' => 'Required',
            'foo.1.bar' => 'Required',
        ], $this->validation->getErrors());
    }

    /**
     * @param list<string>|string $rules
     * @param string              $expected
     */
    /**
     * @param array<array-key, array<array-key, mixed>|string> $errors
     * @param mixed                                            $rules
     * @param mixed                                            $expected
     */
    #[DataProvider('provideRulesSetup')]
    public function testRulesSetup($rules, $expected, array $errors = []): void
    {
        $data = ['foo' => ''];
        $this->validation->setRules(['foo' => $rules], $errors);
        $this->validation->run($data);

        $this->assertSame($expected, $this->validation->getError('foo'));
    }

    /**
     * @return iterable<array{list<string>|string, string, array<array-key, array<array-key, mixed>|string>}>
     */
    public static function provideRulesSetup(): iterable
    {
        yield from [
            [
                'min_length[10]',
                'The foo field must be at least 10 characters in length.',
            ],
            [
                'min_length[10]',
                'The foo field is very short.',
                ['foo' => ['min_length' => 'The {field} field is very short.']],
            ],
            [
                ['min_length[10]'],
                'The foo field must be at least 10 characters in length.',
            ],
            [
                ['min_length[10]'],
                'The foo field is very short.',
                ['foo' => ['min_length' => 'The {field} field is very short.']],
            ],
            [
                ['rules' => 'min_length[10]'],
                'The foo field must be at least 10 characters in length.',
            ],
            [
                ['rules' => ['min_length[10]']],
                'The foo field must be at least 10 characters in length.',
            ],
            [
                [
                    'label' => 'Foo Bar',
                    'rules' => 'min_length[10]',
                ],
                'The Foo Bar field must be at least 10 characters in length.',
            ],
            [
                [
                    'label' => 'Foo Bar',
                    'rules' => ['min_length[10]'],
                ],
                'The Foo Bar field must be at least 10 characters in length.',
            ],
            [
                [
                    'label' => 'Foo Bar',
                    'rules' => 'min_length[10]',
                ],
                'The Foo Bar field is very short.',
                ['foo' => ['min_length' => 'The {field} field is very short.']],
            ],
            [
                [
                    'label'  => 'Foo Bar',
                    'rules'  => 'min_length[10]',
                    'errors' => ['min_length' => 'The {field} field is very short.'],
                ],
                'The Foo Bar field is very short.',
            ],
        ];
    }

    public function testSetRulesRemovesErrorsArray(): void
    {
        $rules = [
            'foo' => [
                'label'  => 'Foo Bar',
                'rules'  => 'min_length[10]',
                'errors' => [
                    'min_length' => 'The {field} field is very short.',
                ],
            ],
        ];

        $this->validation->setRules($rules, []);
        $this->validation->run(['foo' => 'abc']);
        $this->assertSame('The Foo Bar field is very short.', $this->validation->getError('foo'));
    }

    public function testInvalidRule(): void
    {
        $this->expectException(ValidationException::class);

        $rules = [
            'foo' => 'bar|baz',
            'bar' => 'baz|belch',
        ];
        $this->validation->setRules($rules);

        $data = ['foo' => ''];
        $this->validation->run($data);
    }

    #[DataProvider('provideRawInput')]
    public function testRawInput(string $method): void
    {
        $rawstring       = 'username=admin001&role=administrator&usepass=0';
        $config          = new App();
        $config->baseURL = 'http://example.com/';
        $request         = new IncomingRequest($config, new SiteURI($config), $rawstring, new UserAgent());

        $rules = [
            'role' => 'required|min_length[5]',
        ];
        $result = $this->validation->withRequest($request->withMethod($method))->setRules($rules)->run();

        $this->assertTrue($result);
        $this->assertSame([], $this->validation->getErrors());
        $this->assertSame(['role' => 'administrator'], $this->validation->getValidated());
    }

    /**
     * @return iterable<string, list<string>>
     */
    public static function provideRawInput(): iterable
    {
        yield 'PATCH' => ['PATCH'];

        yield 'QUERY' => ['QUERY'];
    }

    #[BackupGlobals(true)]
    #[DataProvider('provideRawInputIsValidatedForNonUppercaseMethod')]
    public function testRawInputIsValidatedForNonUppercaseMethod(string $method): void
    {
        service('superglobals')->setRequest('role', 'reader');

        $config          = new App();
        $config->baseURL = 'http://example.com/';
        $request         = new IncomingRequest($config, new SiteURI($config), 'role=administrator', new UserAgent());

        $result = $this->validation
            ->withRequest($request->withMethod($method))
            ->setRules(['role' => 'in_list[reader]'])
            ->run();

        $this->assertFalse($result);
    }

    /**
     * @return iterable<array{string}>
     */
    public static function provideRawInputIsValidatedForNonUppercaseMethod(): iterable
    {
        yield ['put'];

        yield ['pAtCh'];

        yield ['delete'];
    }

    public function testJsonInput(): void
    {
        service('superglobals')->setServer('CONTENT_TYPE', 'application/json');

        $data = [
            'username' => 'admin001',
            'role'     => 'administrator',
            'usepass'  => 0,
        ];
        $json            = json_encode($data);
        $config          = new App();
        $config->baseURL = 'http://example.com/';
        $request         = new IncomingRequest($config, new SiteURI($config), $json, new UserAgent());

        $rules = [
            'role' => 'required|min_length[5]',
        ];
        $result = $this->validation
            ->withRequest($request->withMethod('PATCH'))
            ->setRules($rules)
            ->run();

        $this->assertTrue($result);
        $this->assertSame([], $this->validation->getErrors());
        $this->assertSame(['role' => 'administrator'], $this->validation->getValidated());

        service('superglobals')->unsetServer('CONTENT_TYPE');
    }

    /**
     * @param array<string, string> $rules
     * @param array<string, mixed>  $expectedValidated
     */
    #[DataProvider('provideGetValidatedWithNullValue')]
    public function testGetValidatedWithNullValue(
        array $rules,
        bool $expectedResult,
        array $expectedValidated,
    ): void {
        $data = [
            'role' => null,
        ];

        $result = $this->validation->setRules($rules)->run($data);

        $this->assertSame($expectedResult, $result);
        $this->assertSame($expectedValidated, $this->validation->getValidated());
        $this->assertSame($expectedResult ? [] : ['role'], array_keys($this->validation->getErrors()));
    }

    /**
     * @return iterable<string, array{
     *     0: array<string, string>,
     *     1: bool,
     *     2: array<string, mixed>
     * }>
     */
    public static function provideGetValidatedWithNullValue(): iterable
    {
        yield 'permit_empty preserves null' => [
            ['role' => 'permit_empty|string'],
            true,
            ['role' => null],
        ];

        yield 'string fails on null' => [
            ['role' => 'string'],
            false,
            [],
        ];
    }

    public function testJsonInputInvalid(): void
    {
        $this->expectException(HTTPException::class);
        $this->expectExceptionMessage('Failed to parse JSON string. Error: Syntax error');

        $config  = new App();
        $json    = 'invalid';
        $request = new IncomingRequest($config, new SiteURI($config), $json, new UserAgent());
        $request->setHeader('Content-Type', 'application/json');

        $rules = [
            'role' => 'if_exist|max_length[5]',
        ];
        $this->validation
            ->withRequest($request->withMethod('POST'))
            ->setRules($rules)
            ->run();
    }

    public function testJsonInputNotKeyValue(): void
    {
        $this->expectException(HTTPException::class);
        $this->expectExceptionMessage('The provided JSON format is not supported.');

        $config  = new App();
        $json    = '4';
        $request = new IncomingRequest($config, new SiteURI($config), $json, new UserAgent());
        $request->setHeader('Content-Type', 'application/json');

        $rules = [
            'role' => 'if_exist|max_length[5]',
        ];
        $this->validation
            ->withRequest($request->withMethod('POST'))
            ->setRules($rules)
            ->run();
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/6466
     */
    public function testJsonInputObjectArray(): void
    {
        $json = <<<'EOL'
            {
                "p": [
                    {
                        "id": "xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx"
                    }
                ]
            }
            EOL;

        service('superglobals')->setServer('CONTENT_TYPE', 'application/json');

        $config          = new App();
        $config->baseURL = 'http://example.com/';

        $request = new IncomingRequest($config, new SiteURI($config), $json, new UserAgent());

        $rules = [
            'p' => 'required|array_count[2]',
        ];
        $result = $this->validation
            ->withRequest($request->withMethod('PATCH'))
            ->setRules($rules)
            ->run();

        $this->assertFalse($result);
        $this->assertSame(['p' => 'Validation.array_count'], $this->validation->getErrors());

        service('superglobals')->unsetServer('CONTENT_TYPE');
    }

    public function testHasRule(): void
    {
        $this->validation->setRuleGroup('groupA');
        $this->assertTrue($this->validation->hasRule('foo'));
    }

    public function testNotARealGroup(): void
    {
        $this->expectException(ValidationException::class);
        $this->validation->setRuleGroup('groupX');
        $this->validation->getRuleGroup('groupX');
    }

    public function testBadTemplate(): void
    {
        $this->expectException(ValidationException::class);
        $this->validation->listErrors('obviouslyBadTemplate');
    }

    public function testShowNonError(): void
    {
        $this->validation->setRules(['foo' => 'is_numeric']);
        $this->validation->setError('foo', 'Nadda');
        $this->assertSame('', $this->validation->showError('bogus'));
    }

    public function testShowBadTemplate(): void
    {
        $this->expectException(ValidationException::class);
        $this->validation->setRules(['foo' => 'is_numeric']);
        $this->validation->setError('foo', 'Nadda');
        $this->assertSame('We should never get here', $this->validation->showError('foo', 'bogus_template'));
    }

    public function testNoRuleSetsSetup(): void
    {
        $rulesets = static::$config['ruleSets'];

        try {
            static::$config['ruleSets'] = null;
            (new Validation((object) static::$config, service('renderer')))
                ->reset()
                ->run(['foo' => '']);

            $this->fail(sprintf('%s should throw %s.', __METHOD__, ValidationException::class));
        } catch (Throwable $e) {
            $this->assertInstanceOf(ValidationException::class, $e);
        } finally {
            static::$config['ruleSets'] = $rulesets;
        }
    }

    public function testNotCustomRuleGroup(): void
    {
        $this->expectException(ValidationException::class);
        $data = ['foo' => ''];
        $this->validation->run($data, 'GeorgeRules');
    }

    public function testNotRealCustomRule(): void
    {
        $this->expectException(ValidationException::class);
        $data = ['foo' => ''];
        $this->validation->run($data, 'groupX');
    }

    public function testHasError(): void
    {
        $data = [
            'foo' => 'notanumber',
            'bar' => [
                ['baz' => 'string'],
                ['baz' => ''],
            ],
        ];

        $this->validation->setRules([
            'foo'       => 'is_numeric',
            'bar.*.baz' => 'required',
        ]);

        $this->validation->run($data);
        $this->assertTrue($this->validation->hasError('foo'));
        $this->assertTrue($this->validation->hasError('bar.*.baz'));
        $this->assertFalse($this->validation->hasError('bar.0.baz'));
        $this->assertTrue($this->validation->hasError('bar.1.baz'));
    }

    public function testSplitRulesTrue(): void
    {
        $this->validation->setRules([
            'phone' => 'required|regex_match[/^(01[2689]|09)[0-9]{8}$/]|numeric',
        ]);
        $this->assertTrue($this->validation->run(['phone' => '0987654321']));
    }

    public function testSplitRulesFalse(): void
    {
        $this->validation->setRules([
            'phone' => 'required|regex_match[/^(01[2689]|09)[0-9]{8}$/]|numeric',
        ]);
        $this->assertFalse($this->validation->run(['phone' => '09876543214']));
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/1201
     */
    public function testSplitNotRegex(): void
    {
        $method = self::getPrivateMethodInvoker($this->validation, 'splitRules');
        $result = $method('uploaded[avatar]|max_size[avatar,1024]');
        $this->assertArrayHasKey(0, $result, 'Existing keys are: ' . implode(', ', array_keys($result)));
        $this->assertSame('uploaded[avatar]', $result[0]);
    }

    public function testSplitRegex(): void
    {
        $method = self::getPrivateMethodInvoker($this->validation, 'splitRules');
        $result = $method('required|regex_match[/^[0-9]{4}[\-\.\[\/][0-9]{2}[\-\.\[\/][0-9]{2}/]|max_length[10]');
        $this->assertArrayHasKey(1, $result, 'Existing keys are: ' . implode(', ', array_keys($result)));
        $this->assertSame('regex_match[/^[0-9]{4}[\-\.\[\/][0-9]{2}[\-\.\[\/][0-9]{2}/]', $result[1]);
    }

    public function testTagReplacement(): void
    {
        $data = ['Username' => 'Pizza'];
        $this->validation->setRules(
            ['Username' => 'min_length[6]'],
            ['Username' => [
                'min_length' => 'Supplied value ({value}) for {field} must have at least {param} characters.',
            ]],
        );
        $result = $this->validation->run($data);

        $this->assertFalse($result);

        $errors = $this->validation->getErrors();

        if (! isset($errors['Username'])) {
            $this->fail('Unable to find "Username"');
        }

        $expected = 'Supplied value (Pizza) for Username must have at least 6 characters.';
        $this->assertArrayHasKey('Username', $errors, 'Existing keys are: ' . implode(', ', array_keys($errors)));
        $this->assertSame($expected, $errors['Username']);
    }

    public function testValuePlaceholderForNan(): void
    {
        $this->validation->setRules(
            ['name' => 'string'],
            ['name' => ['string' => '{value} is not a string.']],
        );

        $this->assertFalse($this->validation->run(['name' => NAN]));
        $this->assertSame('NAN is not a string.', $this->validation->getError('name'));
    }

    public function testRulesForObjectField(): void
    {
        $this->validation->setRules([
            'configuration' => 'required|check_object_rule',
        ]);

        $data   = (object) ['configuration' => (object) ['first' => 1, 'second' => 2]];
        $result = $this->validation->run((array) $data);

        $this->assertTrue($result);
        $this->assertSame([], $this->validation->getErrors());

        $this->validation->reset();
        $this->validation->setRules([
            'configuration' => 'required|check_object_rule',
        ]);

        $data   = (object) ['configuration' => (object) ['first1' => 1, 'second' => 2]];
        $result = $this->validation->run((array) $data);

        $this->assertFalse($result);
        $this->assertSame([
            'configuration' => 'Validation.check_object_rule',
        ], $this->validation->getErrors());
    }

    /**
     * @param array<array-key, mixed>                          $body
     * @param array<array-key, array<array-key, mixed>|string> $rules
     * @param array<array-key, mixed>                          $results
     */
    #[DataProvider('provideRulesForArrayField')]
    public function testRulesForArrayField(array $body, array $rules, array $results): void
    {
        $config          = new App();
        $config->baseURL = 'http://example.com/';

        $request = new IncomingRequest($config, new SiteURI($config), http_build_query($body), new UserAgent());

        $this->validation->setRules($rules);
        $this->validation->withRequest($request->withMethod('POST'))->run($body);
        $this->assertSame($results, $this->validation->getErrors());
    }

    /**
     * @return iterable<string, array{body: array<array-key, mixed>, rules: array<array-key, array<array-key, mixed>|string>, results: array<array-key, mixed>}>
     */
    public static function provideRulesForArrayField(): iterable
    {
        yield from [
            'all_rules_should_pass' => [
                'body' => [
                    'foo' => [
                        'a',
                        'b',
                        'c',
                    ],
                ],
                'rules' => [
                    'foo.0' => 'required|alpha|max_length[2]',
                    'foo.1' => 'required|alpha|max_length[2]',
                    'foo.2' => 'required|alpha|max_length[2]',
                ],
                'results' => [],
            ],
            'first_field_will_return_required_error' => [
                'body' => [
                    'foo' => [
                        '',
                        'b',
                        'c',
                    ],
                ],
                'rules' => [
                    'foo.0' => 'required|alpha|max_length[2]',
                    'foo.1' => 'required|alpha|max_length[2]',
                    'foo.2' => 'required|alpha|max_length[2]',
                ],
                'results' => [
                    'foo.0' => 'The foo.0 field is required.',
                ],
            ],
            'first_and second_field_will_return_required_and_min_length_error' => [
                'body' => [
                    'foo' => [
                        '',
                        'b',
                        'c',
                    ],
                ],
                'rules' => [
                    'foo.0' => 'required|alpha|max_length[2]',
                    'foo.1' => 'required|alpha|min_length[2]|max_length[4]',
                    'foo.2' => 'required|alpha|max_length[2]',
                ],
                'results' => [
                    'foo.0' => 'The foo.0 field is required.',
                    'foo.1' => 'The foo.1 field must be at least 2 characters in length.',
                ],
            ],
        ];
    }

    public function testRulesForSingleRuleWithAsteriskWillReturnNoError(): void
    {
        $config          = new App();
        $config->baseURL = 'http://example.com/';

        service('superglobals')->setRequestArray([
            'id_user' => [
                1,
                3,
            ],
            'name_user' => [
                'abc123',
                'xyz098',
            ],
        ]);

        $request = new IncomingRequest($config, new SiteURI($config), 'php://input', new UserAgent());

        $this->validation->setRules([
            'id_user.*'   => 'numeric',
            'name_user.*' => 'alpha_numeric',
        ]);

        $this->validation->withRequest($request->withMethod('POST'))->run();
        $this->assertSame([], $this->validation->getErrors());
    }

    public function testRulesForSingleRuleWithAsteriskWillReturnError(): void
    {
        $config          = new App();
        $config->baseURL = 'http://example.com/';

        service('superglobals')->setRequestArray([
            'id_user' => [
                '1dfd',
                3,
            ],
            'name_user' => [
                123,
                'alpha',
                'xyz098',
            ],
            'contacts' => [
                'friends' => [
                    ['name' => ''],
                    ['name' => 'John'],
                ],
            ],
        ]);

        $request = new IncomingRequest($config, new SiteURI($config), 'php://input', new UserAgent());

        $this->validation->setRules([
            'id_user.*'               => 'numeric',
            'name_user.*'             => 'alpha',
            'contacts.friends.*.name' => 'required',
        ]);

        $this->validation->withRequest($request->withMethod('POST'))->run();
        $this->assertSame([
            'id_user.0'               => 'The id_user.* field must contain only numbers.',
            'name_user.0'             => 'The name_user.* field may only contain alphabetical characters.',
            'name_user.2'             => 'The name_user.* field may only contain alphabetical characters.',
            'contacts.friends.0.name' => 'The contacts.friends.*.name field is required.',
        ], $this->validation->getErrors());

        $this->assertSame(
            "The name_user.* field may only contain alphabetical characters.\n"
            . 'The name_user.* field may only contain alphabetical characters.',
            $this->validation->getError('name_user.*'),
        );
        $this->assertSame(
            'The contacts.friends.*.name field is required.',
            $this->validation->getError('contacts.friends.*.name'),
        );
    }

    public function testRulesForSingleRuleWithSingleValue(): void
    {
        $config          = new App();
        $config->baseURL = 'http://example.com/';

        service('superglobals')->setRequestArray([
            'id_user' => 'gh',
        ]);

        $request = new IncomingRequest($config, new SiteURI($config), 'php://input', new UserAgent());

        $this->validation->setRules([
            'id_user' => 'numeric',
        ]);

        $this->validation->withRequest($request->withMethod('POST'))->run();
        $this->assertSame([
            'id_user' => 'The id_user field must contain only numbers.',
        ], $this->validation->getErrors());
    }

    public function testTranslatedLabel(): void
    {
        $rules = [
            'foo' => [
                'label' => 'Foo.bar',
                'rules' => 'min_length[10]',
            ],
        ];

        $this->validation->setRules($rules, []);
        $this->validation->run(['foo' => 'abc']);
        $this->assertSame('The Foo Bar Translated field must be at least 10 characters in length.', $this->validation->getError('foo'));
    }

    public function testTranslatedLabelIsMissing(): void
    {
        $rules = [
            'foo' => [
                'label' => 'Foo.bar.is.missing',
                'rules' => 'min_length[10]',
            ],
        ];

        $this->validation->setRules($rules, []);
        $this->validation->run(['foo' => 'abc']);
        $this->assertSame('The Foo.bar.is.missing field must be at least 10 characters in length.', $this->validation->getError('foo'));
    }

    public function testTranslatedLabelWithCustomErrorMessage(): void
    {
        $rules = [
            'foo' => [
                'label'  => 'Foo.bar',
                'rules'  => 'min_length[10]',
                'errors' => [
                    'min_length' => 'Foo.bar.min_length1',
                ],
            ],
        ];

        $this->validation->setRules($rules, []);
        $this->validation->run(['foo' => 'abc']);
        $this->assertSame('The Foo Bar Translated field is very short.', $this->validation->getError('foo'));
    }

    public function testTranslatedLabelWithCustomErrorMessageAndComplexLanguageString(): void
    {
        // Lithuanian language used as an example
        $rules = [
            'foo' => [
                'label'  => 'Lauko pavadinimas',
                'rules'  => 'min_length[5]',
                'errors' => [
                    'min_length' => '{param, plural,
                        =0 {Lauke „{field}" negali būti mažiau nei nulis ženklų}
                        =1 {Lauke „{field}" negali būti mažiau nei vienas ženklas}
                        one {Lauke „{field}" negali būti mažiau nei # ženklas}
                        few {Lauke „{field}" negali būti mažiau nei # ženklai}
                        other {Lauke „{field}" negali būti mažiau nei # ženklų}
                    }',
                ],
            ],
        ];

        $this->validation->setRules($rules, []);
        $this->validation->run(['foo' => 'abc']);
        $this->assertSame('Lauke „Lauko pavadinimas" negali būti mažiau nei 5 ženklų', $this->validation->getError('foo'));
    }

    public function testTranslatedLabelTagReplacement(): void
    {
        $data = ['Username' => 'Pizza'];
        $this->validation->setRules(
            ['Username' => [
                'label' => 'Foo.bar',
                'rules' => 'min_length[6]',
            ]],
            ['Username' => [
                'min_length' => 'Foo.bar.min_length2',
            ]],
        );
        $result = $this->validation->run($data);

        $this->assertFalse($result);

        $errors = $this->validation->getErrors();

        if (! isset($errors['Username'])) {
            $this->fail('Unable to find "Username"');
        }

        $expected = 'Supplied value (Pizza) for Foo Bar Translated must have at least 6 characters.';
        $this->assertArrayHasKey('Username', $errors, 'Existing keys are: ' . implode(', ', array_keys($errors)));
        $this->assertSame($expected, $errors['Username']);
    }

    /** @see https://github.com/codeigniter4/CodeIgniter4/issues/4521 */
    /**
     * @param array<array-key, array<array-key, mixed>|string> $rules
     * @param array<array-key, mixed>                          $data
     */
    #[DataProvider('provideIfExistRuleWithAsterisk')]
    public function testIfExistRuleWithAsterisk(bool $expected, array $rules, array $data): void
    {
        $actual = $this->validation->setRules($rules)->run($data);
        $this->assertSame($expected, $actual);
    }

    /**
     * @return iterable<array{bool, array<array-key, array<array-key, mixed>|string>, array<array-key, mixed>}>
     */
    public static function provideIfExistRuleWithAsterisk(): iterable
    {
        yield 'dot-on-end-fail' => [
            false,
            ['status.*' => 'if_exist|in_list[status_1,status_2]'],
            ['status' => ['bad-status']],
        ];

        yield 'dot-on-end-pass' => [
            true,
            ['status.*' => 'if_exist|in_list[status_1,status_2]'],
            ['status' => ['status_1']],
        ];

        yield 'dot-on-middle-fail' => [
            false,
            ['fizz.*.baz' => 'if_exist|numeric'],
            [
                'fizz' => [
                    'bar' => ['baz' => 'yes'],
                ],
            ],
        ];

        yield 'dot-on-middle-pass' => [
            true,
            ['fizz.*.baz' => 'if_exist|numeric'],
            [
                'fizz' => [
                    'bar' => ['baz' => 30],
                ],
            ],
        ];

        yield 'dot-multiple-fail' => [
            false,
            ['fizz.*.bar.*' => 'if_exist|numeric'],
            ['fizz' => [
                'bos' => [
                    'bar' => [
                        'bub' => 'noo',
                    ],
                ],
            ]],
        ];

        yield 'dot-multiple-pass' => [
            true,
            ['fizz.*.bar.*' => 'if_exist|numeric'],
            ['fizz' => [
                'bos' => [
                    'bar' => [
                        'bub' => 5,
                    ],
                ],
            ]],
        ];
    }

    /** @see https://github.com/codeigniter4/CodeIgniter4/issues/4510 */
    /**
     * @param array<array-key, array<array-key, mixed>|string> $rules
     * @param array<array-key, mixed>                          $data
     */
    #[DataProvider('provideValidationOfArrayData')]
    public function testValidationOfArrayData(bool $expected, array $rules, array $data): void
    {
        $actual = $this->validation->setRules($rules)->run($data);
        $this->assertSame($expected, $actual);
    }

    /**
     * @return iterable<array{bool, array<array-key, array<array-key, mixed>|string>, array<array-key, mixed>}>
     */
    public static function provideValidationOfArrayData(): iterable
    {
        yield 'fail-empty-string' => [
            false,
            ['bar.*.foo' => 'required'],
            ['bar' => [
                ['foo' => 'baz'],
                ['foo' => ''],
            ]],
        ];

        yield 'pass-nonempty-string' => [
            true,
            ['bar.*.foo' => 'required'],
            ['bar' => [
                ['foo' => 'baz'],
                ['foo' => 'boz'],
            ]],
        ];

        yield 'fail-empty-array' => [
            false,
            ['bar.*.foo' => 'required'],
            ['bar' => [
                ['foo' => 'baz'],
                ['foo' => []],
            ]],
        ];

        yield 'pass-nonempty-array' => [
            true,
            ['bar.*.foo' => 'required'],
            ['bar' => [
                ['foo' => 'baz'],
                ['foo' => ['boz']],
            ]],
        ];

        yield 'leading-asterisk' => [
            true,
            ['*.foo' => 'required'],
            [['foo' => 'bar']],
        ];
    }

    /** @see https://github.com/codeigniter4/CodeIgniter4/issues/4929 */
    /**
     * @param array<array-key, mixed> $expected
     */
    #[DataProvider('provideSplittingOfComplexStringRules')]
    public function testSplittingOfComplexStringRules(string $input, array $expected): void
    {
        $splitter = self::getPrivateMethodInvoker($this->validation, 'splitRules');
        $this->assertSame($expected, $splitter($input));
    }

    /**
     * @return iterable<array{string, array<array-key, mixed>}>
     */
    public static function provideSplittingOfComplexStringRules(): iterable
    {
        yield [
            'required',
            ['required'],
        ];

        yield [
            'required|numeric',
            ['required', 'numeric'],
        ];

        yield [
            'required|max_length[500]|hex',
            ['required', 'max_length[500]', 'hex'],
        ];

        yield [
            'required|numeric|regex_match[/[a-zA-Z]+/]',
            ['required', 'numeric', 'regex_match[/[a-zA-Z]+/]'],
        ];

        yield [
            'required|max_length[500]|regex_match[/^;"\'{}\[\]^<>=/]',
            ['required', 'max_length[500]', 'regex_match[/^;"\'{}\[\]^<>=/]'],
        ];

        yield [
            'regex_match[/^;"\'{}\[\]^<>=/]|regex_match[/[^a-z0-9.\|_]+/]',
            ['regex_match[/^;"\'{}\[\]^<>=/]', 'regex_match[/[^a-z0-9.\|_]+/]'],
        ];

        yield [
            'required|regex_match[/^(01[2689]|09)[0-9]{8}$/]|numeric',
            ['required', 'regex_match[/^(01[2689]|09)[0-9]{8}$/]', 'numeric'],
        ];

        yield [
            'required|regex_match[/^[0-9]{4}[\-\.\[\/][0-9]{2}[\-\.\[\/][0-9]{2}/]|max_length[10]',
            ['required', 'regex_match[/^[0-9]{4}[\-\.\[\/][0-9]{2}[\-\.\[\/][0-9]{2}/]', 'max_length[10]'],
        ];

        yield [
            'required|regex_match[/^(01|2689|09)[0-9]{8}$/]|numeric',
            ['required', 'regex_match[/^(01|2689|09)[0-9]{8}$/]', 'numeric'],
        ];
    }

    /**
     * internal method to simplify placeholder replacement test
     * REQUIRES THE RULES TO BE SET FOR THE FIELD "foo"
     *
     * @param array<array-key, mixed>|null $data Optional POST data, needs to contain the key $placeholderField to pass
     *
     * @source https://github.com/codeigniter4/CodeIgniter4/pull/3910#issuecomment-784922913
     */
    protected function placeholderReplacementResultDetermination(string $placeholder = 'id', ?array $data = null): void
    {
        $data ??= [$placeholder => '12'];

        $validationRules = self::getPrivateMethodInvoker($this->validation, 'fillPlaceholders')($this->validation->getRules(), $data);
        $fieldRules      = $validationRules['foo']['rules'] ?? $validationRules['foo'];
        if (is_string($fieldRules)) {
            $fieldRules = self::getPrivateMethodInvoker($this->validation, 'splitRules')($fieldRules);
        }

        // loop all rules for this field
        foreach ($fieldRules as $rule) {
            // only string type rules are supported
            if (is_string($rule)) {
                $this->assertStringNotContainsString('{' . $placeholder . '}', $rule);
            }
        }
    }

    /**
     * @see ValidationTest::placeholderReplacementResultDetermination()
     */
    public function testPlaceholderReplacementTestFails(): void
    {
        // to test if placeholderReplacementResultDetermination() works we provoke and expect an exception
        $this->expectException(ExpectationFailedException::class);
        $this->expectExceptionMessage(
            'Failed asserting that \'filter[{id}]\' [ASCII](length: 12) does not contain "{id}" [ASCII](length: 4).',
        );

        $this->validation->setRule('foo', 'foo-label', 'required|filter[{id}]');

        // calling with empty $data should produce an exception since {id} can't be replaced
        $this->placeholderReplacementResultDetermination('id', []);
    }

    public function testPlaceholderReplacementSetSingleRuleString(): void
    {
        $this->validation->setRule('id', null, 'required|is_natural_no_zero');
        $this->validation->setRule('foo', null, 'required|filter[{id}]');

        $this->placeholderReplacementResultDetermination();
    }

    public function testPlaceholderReplacementSetSingleRuleArray(): void
    {
        $this->validation->setRule('id', null, ['required', 'is_natural_no_zero']);
        $this->validation->setRule('foo', null, ['required', 'filter[{id}]']);

        $this->placeholderReplacementResultDetermination();
    }

    public function testPlaceholderReplacementSetMultipleRulesSimpleString(): void
    {
        $this->validation->setRules([
            'id'  => 'required|is_natural_no_zero',
            'foo' => 'required|filter[{id}]',
        ]);

        $this->placeholderReplacementResultDetermination();
    }

    public function testPlaceholderReplacementSetMultipleRulesSimpleArray(): void
    {
        $this->validation->setRules([
            'id'  => ['required', 'is_natural_no_zero'],
            'foo' => ['required', 'filter[{id}]'],
        ]);

        $this->placeholderReplacementResultDetermination();
    }

    public function testPlaceholderReplacementSetMultipleRulesComplexString(): void
    {
        $this->validation->setRules([
            'id' => [
                'rules' => 'required|is_natural_no_zero',
            ],
            'foo' => [
                'rules' => 'required|filter[{id}]',
            ],
        ]);

        $this->placeholderReplacementResultDetermination();
    }

    public function testPlaceholderReplacementSetMultipleRulesComplexArray(): void
    {
        $this->validation->setRules([
            'id' => [
                'rules' => ['required', 'is_natural_no_zero'],
            ],
            'foo' => [
                'rules' => ['required', 'filter[{id}]'],
            ],
        ]);

        $this->placeholderReplacementResultDetermination();
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/5922
     */
    public function testNestedArrayThrowsException(): void
    {
        $rule = [
            'customer_account_number' => [
                'label' => 'ACCOUNT NUMBER',
                'rules' => 'required|exact_length[5]',
            ],
            'debit_amount' => [
                'label' => 'DEBIT AMOUNT',
                'rules' => 'required|decimal|is_natural_no_zero',
            ],
            'beneficiaries_accounts.*.account_number' => [
                'label' => 'BENEFICIARY ACCOUNT NUMBER',
                'rules' => 'exact_length[5]',
            ],
            'beneficiaries_accounts.*.credit_amount' => [
                'label' => 'CREDIT AMOUNT',
                'rules' => 'required|decimal|is_natural_no_zero',
            ],
            'beneficiaries_accounts.*.purpose' => [
                'label' => 'PURPOSE',
                'rules' => 'required_without[beneficiaries_accounts.*.account_number]|min_length[3]|max_length[255]',
            ],
        ];

        $this->validation->setRules($rule);
        $data = [
            'customer_account_number' => 'A_490',
            'debit_amount'            => '1500',
            'beneficiaries_accounts'  => [],
        ];
        $result = $this->validation->run($data);

        $this->assertFalse($result);
        $this->assertSame([
            'beneficiaries_accounts.*.account_number' => 'The BENEFICIARY ACCOUNT NUMBER field must be exactly 5 characters in length.',
            'beneficiaries_accounts.*.credit_amount'  => 'The CREDIT AMOUNT field is required.',
            'beneficiaries_accounts.*.purpose'        => 'The PURPOSE field is required when BENEFICIARY ACCOUNT NUMBER is not present.',
        ], $this->validation->getErrors());

        $this->validation->reset();
        $this->validation->setRules($rule);
        $data = [
            'customer_account_number' => 'A_490',
            'debit_amount'            => '1500',
            'beneficiaries_accounts'  => [
                'account_1' => [
                    'account_number' => 'A_103',
                    'credit_amount'  => 1000,
                    'purpose'        => 'Personal',
                ],
                'account_2' => [
                    'account_number' => 'A_258',
                    'credit_amount'  => null,
                    'purpose'        => 'A',
                ],
                'account_3' => [
                    'account_number' => '',
                    'credit_amount'  => 2000,
                    'purpose'        => '',
                ],
            ],
        ];
        $result = $this->validation->run($data);

        $this->assertFalse($result);
        $this->assertSame([
            'beneficiaries_accounts.account_3.account_number' => 'The BENEFICIARY ACCOUNT NUMBER field must be exactly 5 characters in length.',
            'beneficiaries_accounts.account_2.credit_amount'  => 'The CREDIT AMOUNT field is required.',
            'beneficiaries_accounts.account_2.purpose'        => 'The PURPOSE field must be at least 3 characters in length.',
            'beneficiaries_accounts.account_3.purpose'        => 'The PURPOSE field is required when BENEFICIARY ACCOUNT NUMBER is not present.',
        ], $this->validation->getErrors());
    }

    public function testRuleWithLeadingAsterisk(): void
    {
        $data = [
            ['foo' => 1],
            ['foo' => null],
        ];

        $this->validation->setRules(['*.foo' => 'required'], ['1.foo' => ['required' => 'Required {field}']]);

        $this->assertFalse($this->validation->run($data));
        $this->assertSame('Required *.foo', $this->validation->getError('*.foo'));
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/5942
     */
    public function testRequireWithoutWithAsterisk(): void
    {
        $data = [
            'a' => [
                ['b' => 1, 'c' => 2],
                ['c' => ''],
            ],
        ];

        $this->validation->setRules([
            'a.*.c' => 'required_without[a.*.b]',
        ])->run($data);

        $this->assertSame(
            'The a.*.c field is required when a.*.b is not present.',
            $this->validation->getError('a.1.c'),
        );
    }

    /**
     * Test that `required_without` checks all fields in dot-notation when there are multiple fields.
     */
    public function testRequireWithoutMultipleWithAsterisk(): void
    {
        $data = [
            'a' => [
                ['b' => 1, 'c' => 2, 'd' => ''],
                ['b' => 1, 'c' => '', 'd' => ''],
            ],
        ];

        $this->validation->setRules([
            'a.*.d' => 'required_without[a.*.b,a.*.c]',
        ])->run($data);

        $this->assertSame(
            'The a.*.d field is required when a.*.b,a.*.c is not present.',
            $this->validation->getError('a.1.d'),
        );
    }

    /**
     * Test that `required_without` handles a non-asterisk field checked against an asterisk field
     * without throwing undefined array key warnings for `$fieldSplitArray[1]`.
     */
    public function testRequireWithoutAsteriskOnNonAsteriskField(): void
    {
        $data = [
            'foo' => '',
            'a'   => [
                ['b' => ''],
            ],
        ];

        $this->validation->setRules([
            'foo' => 'required_without[a.*.b]',
        ])->run($data);

        $this->assertSame(
            'The foo field is required when a.*.b is not present.',
            $this->validation->getError('foo'),
        );
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/8128
     */
    public function testRuleWithAsteriskToMultiDimensionalArray(): void
    {
        $data = [
            'contacts' => [
                'name' => 'Joe Smith',
                'just' => [
                    'friends' => [
                        [
                            'name' => 'Fred Flinstone',
                        ],
                        [
                            'name' => 'Wilma',
                        ],
                    ],
                ],
            ],
        ];

        $this->validation->setRules(
            ['contacts.just.friends.*.name' => 'required|max_length[1]'],
        );
        $this->assertFalse($this->validation->run($data));
        $this->assertSame(
            [
                'contacts.just.friends.0.name' => 'The contacts.just.friends.*.name field cannot exceed 1 characters in length.',
                'contacts.just.friends.1.name' => 'The contacts.just.friends.*.name field cannot exceed 1 characters in length.',
            ],
            $this->validation->getErrors(),
        );

        $this->validation->reset();
        $this->validation->setRules(
            ['contacts.*.name' => 'required|max_length[1]'],
        );
        $this->assertFalse($this->validation->run($data));
        $this->assertSame(
            // `contacts.just` exists but has no `name` key, so null is injected
            // and the error is reported on the concrete path.
            ['contacts.just.name' => 'The contacts.*.name field is required.'],
            $this->validation->getErrors(),
        );
    }

    public function testRequiredWildcardFailsWhenSomeElementsMissingKey(): void
    {
        $data = [
            'contacts' => [
                'friends' => [
                    ['name' => 'Fred', 'age' => 20],
                    ['age' => 21],
                ],
            ],
        ];

        $this->validation->setRules(['contacts.friends.*.name' => 'required']);
        $this->assertFalse($this->validation->run($data));
        $this->assertSame(
            ['contacts.friends.1.name' => 'The contacts.friends.*.name field is required.'],
            $this->validation->getErrors(),
        );
    }

    /**
     * @param array<array-key, mixed> $data
     * @param array<string, string>   $rules
     */
    #[DataProvider('provideWildcardValidatesKeysReturnedByGetValidated')]
    public function testWildcardValidatesKeysReturnedByGetValidated(
        array $data,
        array $rules,
        string $ruleField,
        string $errorField,
    ): void {
        $this->validation->setRules($rules);

        $this->assertFalse($this->validation->run($data));
        $this->assertArrayHasKey($errorField, $this->validation->getErrors());
        $this->assertTrue($this->validation->hasError($ruleField));
        $this->assertSame([], $this->validation->getValidated());
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>, array<string, string>, string, string}>
     */
    public static function provideWildcardValidatesKeysReturnedByGetValidated(): iterable
    {
        yield 'empty key' => [
            ['members' => [0 => ['role' => 'user'], '' => ['role' => 'admin']]],
            ['members.*.role' => 'in_list[user,editor]'],
            'members.*.role',
            'members..role',
        ];

        yield 'dotted key' => [
            ['members' => [0 => ['role' => 'user'], 'x.y' => ['role' => 'admin']]],
            ['members.*.role' => 'in_list[user,editor]'],
            'members.*.role',
            'members.x\\.y.role',
        ];

        yield 'backslash key' => [
            ['members' => [0 => ['role' => 'user'], 'x\\y' => ['role' => 'admin']]],
            ['members.*.role' => 'in_list[user,editor]'],
            'members.*.role',
            'members.x\\\\y.role',
        ];

        yield 'nested wildcard' => [
            ['members' => [0 => ['inner' => ['role' => 'user']], 'x.y' => ['inner' => ['role' => 'admin']]]],
            ['members.*.*.role' => 'in_list[user,editor]'],
            'members.*.*.role',
            'members.x\\.y.inner.role',
        ];

        yield 'if_exist' => [
            ['members' => [0 => ['role' => 'user'], 'x.y' => ['role' => 'admin']]],
            ['members.*.role' => 'if_exist|in_list[user,editor]'],
            'members.*.role',
            'members.x\\.y.role',
        ];

        yield 'only empty key' => [
            ['members' => ['' => ['role' => 'admin']]],
            ['members.*.role' => 'in_list[user,editor]'],
            'members.*.role',
            'members..role',
        ];
    }

    public function testWildcardKeepsValidValuesUnderUnusualKeys(): void
    {
        $data = ['members' => [0 => ['role' => 'user'], '' => ['role' => 'editor'], 'x.y' => ['role' => 'user']]];

        $this->validation->setRules(['members.*.role' => 'in_list[user,editor]']);

        $this->assertTrue($this->validation->run($data));
        $this->assertSame($data, $this->validation->getValidated());
    }

    public function testWildcardValidatesArrayValuedLeaf(): void
    {
        $data = ['members' => [['role' => 'user'], ['role' => ['admin', 'x']]]];

        $this->validation->setRules(['members.*.role' => 'required|string|in_list[user,editor]']);

        $this->assertFalse($this->validation->run($data));
        $this->assertArrayHasKey('members.1.role', $this->validation->getErrors());
        $this->assertSame([], $this->validation->getValidated());
    }

    public function testWildcardAtTopLevelDoesNotIncludeInternalDBGroup(): void
    {
        $data = ['name' => 'Alice'];

        $this->validation->setRules(['*' => 'required|in_list[Alice]']);

        $this->assertTrue($this->validation->run($data, null, 'default'));
        $this->assertSame($data, $this->validation->getValidated());

        $this->validation->reset();
        $this->validation->setRules(['*' => 'in_list[Alice]']);

        $this->assertFalse($this->validation->run(['DBGroup' => 'admin'], null, 'default'));
        $this->assertArrayHasKey('DBGroup', $this->validation->getErrors());
        $this->assertTrue($this->validation->hasError('*'));
        $this->assertNotSame('', $this->validation->getError('*'));
    }

    #[DataProvider('provideTopLevelWildcardValidatesEveryField')]
    public function testTopLevelWildcardValidatesEveryField(string $rule): void
    {
        $this->validation->setRules(['*' => $rule]);

        $this->assertFalse($this->validation->run(['name' => 'Bob', 'role' => 'admin']));
        $this->assertArrayHasKey('name', $this->validation->getErrors());
        $this->assertArrayHasKey('role', $this->validation->getErrors());
        $this->assertSame([], $this->validation->getValidated());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideTopLevelWildcardValidatesEveryField(): iterable
    {
        yield 'permit_empty' => ['permit_empty|in_list[Alice]'];

        yield 'if_exist' => ['if_exist|in_list[Alice]'];
    }

    public function testWildcardParsesEscapedDotInRule(): void
    {
        $this->validation->setRules(['data\\.x.*.role' => 'if_exist|in_list[user]']);

        $this->assertFalse($this->validation->run(['data.x' => [['role' => 'admin']]]));
        $this->assertArrayHasKey('data\\.x.0.role', $this->validation->getErrors());
        $this->assertTrue($this->validation->hasError('data\\.x.*.role'));
    }

    public function testWildcardErrorLookupDoesNotConsumePathSeparatorAfterBackslash(): void
    {
        $data = ['members' => ['a\\' => ['x' => ['role' => 'admin']]]];

        $this->validation->setRules(['members.*.*.role' => 'in_list[user]']);

        $this->assertFalse($this->validation->run($data));
        $this->assertArrayHasKey('members.a\\\\.x.role', $this->validation->getErrors());
        $this->assertFalse($this->validation->hasError('members.*.role'));
        $this->assertSame('', $this->validation->getError('members.*.role'));
        $this->assertTrue($this->validation->hasError('members.*.*.role'));
    }

    public function testWildcardErrorLookupHandlesLongBackslashKey(): void
    {
        $key  = str_repeat('\\', 20_000) . 'x';
        $data = ['members' => [$key => ['role' => 'admin']]];

        $this->validation->setRules(['members.*.role' => 'in_list[user]']);

        $this->assertFalse($this->validation->run($data));
        $this->assertTrue($this->validation->hasError('members.*.role'));
        $this->assertNotSame('', $this->validation->getError('members.*.role'));
    }

    public function testRequiredWildcardFailsForEachMissingElement(): void
    {
        // One element has the key (creating a non-empty initial match set),
        // the other two are missing it - each missing element gets its own error.
        $data = [
            'contacts' => [
                'friends' => [
                    ['name' => 'Fred', 'age' => 20],
                    ['age' => 21],
                    ['age' => 22],
                ],
            ],
        ];

        $this->validation->setRules(['contacts.friends.*.name' => 'required']);
        $this->assertFalse($this->validation->run($data));
        $this->assertSame(
            [
                'contacts.friends.1.name' => 'The contacts.friends.*.name field is required.',
                'contacts.friends.2.name' => 'The contacts.friends.*.name field is required.',
            ],
            $this->validation->getErrors(),
        );
    }

    public function testWildcardNonRequiredRuleFiresForMissingElements(): void
    {
        // A missing key is treated as null, consistent with non-wildcard behaviour.
        // Use `if_exist` or `permit_empty` to explicitly skip absent keys.
        $data = [
            'contacts' => [
                'friends' => [
                    ['name' => 'Fred'],  // passes in_list
                    ['age' => 21],       // key absent - null injected, in_list fails
                ],
            ],
        ];

        $this->validation->setRules(['contacts.friends.*.name' => 'in_list[Fred,Wilma]']);
        $this->assertFalse($this->validation->run($data));
        $this->assertSame(
            ['contacts.friends.1.name' => 'The contacts.friends.*.name field must be one of: Fred,Wilma.'],
            $this->validation->getErrors(),
        );
    }

    public function testWildcardIfExistRequiredSkipsMissingElements(): void
    {
        // `if_exist` must short-circuit before `required` fires for elements
        // whose key is absent from the data structure.
        $data = [
            'contacts' => [
                'friends' => [
                    ['name' => 'Fred'],  // exists and non-empty - passes
                    ['age' => 21],       // key absent - if_exist skips it
                ],
            ],
        ];

        $this->validation->setRules(['contacts.friends.*.name' => 'if_exist|required']);
        $this->assertTrue($this->validation->run($data));
        $this->assertSame([], $this->validation->getErrors());
    }

    public function testWildcardPermitNullChecksEachSuppliedValue(): void
    {
        $this->validation->setRules(['users.*.age' => 'permit_null|integer']);

        $users = [['age' => null], [], ['age' => '42']];
        $this->assertTrue($this->validation->run(['users' => $users]));
        $this->assertSame(['users' => [0 => ['age' => null], 2 => ['age' => '42']]], $this->validation->getValidated());

        $users[] = ['age' => ''];
        $this->assertFalse($this->validation->run(['users' => $users]));
        $this->assertSame(['users.3.age'], array_keys($this->validation->getErrors()));
    }

    public function testWildcardPermitNullRespectsFieldExists(): void
    {
        $this->validation->setRules(['users.*.age' => 'permit_null|field_exists|integer']);

        $this->assertTrue($this->validation->run(['users' => [['age' => null]]]));
        $this->assertFalse($this->validation->run(['users' => [['age' => null], []]]));
        $this->assertArrayHasKey('users.*.age', $this->validation->getErrors());
    }

    public function testWildcardPermitEmptySkipsMissingElements(): void
    {
        // `permit_empty` treats null as empty and short-circuits remaining rules,
        // so both an explicitly empty value and an absent key (injected as null) pass.
        $data = [
            'contacts' => [
                'friends' => [
                    ['name' => ''],  // exists but empty - permit_empty lets it through
                    ['age' => 21],   // key absent - null injected, permit_empty lets it through
                ],
            ],
        ];

        $this->validation->setRules(['contacts.friends.*.name' => 'permit_empty|min_length[2]']);
        $this->assertTrue($this->validation->run($data));
        $this->assertSame([], $this->validation->getErrors());
    }

    public function testWildcardRequiredWithFailsForMissingElementWhenConditionMet(): void
    {
        // The missing key is injected as null. When the condition field is present
        // the rule fires and the missing element generates an error.
        $data = [
            'has_friends' => '1',
            'contacts'    => [
                'friends' => [
                    ['name' => 'Fred', 'age' => 20],  // passes
                    ['age' => 21],                    // missing name, condition met - error
                ],
            ],
        ];

        $this->validation->setRules(['contacts.friends.*.name' => 'required_with[has_friends]']);
        $this->assertFalse($this->validation->run($data));
        $this->assertSame(
            ['contacts.friends.1.name' => 'The contacts.friends.*.name field is required when has_friends is present.'],
            $this->validation->getErrors(),
        );
    }

    public function testWildcardRequiredWithPassesForMissingElementWhenConditionNotMet(): void
    {
        // The missing key is injected as null, but required_with passes because
        // the condition field is absent, so no error is generated.
        $data = [
            'contacts' => [
                'friends' => [
                    ['name' => 'Fred', 'age' => 20],  // passes
                    ['age' => 21],                    // missing name, condition absent - ok
                ],
            ],
        ];

        $this->validation->setRules(['contacts.friends.*.name' => 'required_with[has_friends]']);
        $this->assertTrue($this->validation->run($data));
        $this->assertSame([], $this->validation->getErrors());
    }

    public function testWildcardRequiredNoFalsePositiveForMissingIntermediateSegment(): void
    {
        // users.1 has no `contacts` key at all - an intermediate segment is
        // absent, not the leaf. Only the leaf-absent branch (users.0.contacts.1)
        // should produce an error; the entirely-missing branch must be silent.
        $data = [
            'users' => [
                [
                    'contacts' => [
                        ['name' => 'Alice'],  // leaf present
                        ['age' => 20],        // leaf absent - error
                    ],
                ],
                ['age' => 30],  // intermediate segment `contacts` missing - no error
            ],
        ];

        $this->validation->setRules(['users.*.contacts.*.name' => 'required']);
        $this->assertFalse($this->validation->run($data));
        $this->assertSame(
            ['users.0.contacts.1.name' => 'The users.*.contacts.*.name field is required.'],
            $this->validation->getErrors(),
        );
    }

    public function testWildcardFieldExistsFailsWhenSomeElementsMissingKey(): void
    {
        // field_exists uses dotKeyExists against the whole wildcard pattern, so
        // it reports on the template field rather than individual concrete paths
        // (unlike `required`, which reports per concrete path).
        $data = [
            'contacts' => [
                'friends' => [
                    ['name' => 'Fred', 'age' => 20],
                    ['age' => 21],  // 'name' key absent
                ],
            ],
        ];

        $this->validation->setRules(['contacts.friends.*.name' => 'field_exists']);
        $this->assertFalse($this->validation->run($data));
        $this->assertSame(
            ['contacts.friends.*.name' => 'The contacts.friends.*.name field must exist.'],
            $this->validation->getErrors(),
        );
    }

    public function testWildcardFieldExistsPassesWhenAllElementsHaveKey(): void
    {
        $data = [
            'contacts' => [
                'friends' => [
                    ['name' => 'Fred', 'age' => 20],
                    ['name' => 'Wilma', 'age' => 25],
                ],
            ],
        ];

        $this->validation->setRules(['contacts.friends.*.name' => 'field_exists']);
        $this->assertTrue($this->validation->run($data));
        $this->assertSame([], $this->validation->getErrors());
    }

    /**
     * @param array<string, mixed>  $data
     * @param array<string, string> $rules
     * @param array<string, mixed>  $expectedData
     *
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/9219
     */
    #[DataProvider('provideRuleWithMultipleAsterisk')]
    public function testRuleWithMultipleAsterisk(
        array $data = [],
        array $rules = [],
        bool $expectedCheck = false,
        array $expectedData = [],
    ): void {
        $this->validation->setRules($rules);

        $this->assertSame($expectedCheck, $this->validation->run($data));
        $this->assertSame($expectedData, $this->validation->getValidated());
    }

    /**
     * @return iterable<string, array{
     *     0: array<string, mixed>,
     *     1: array<string, string>,
     *     2: bool,
     *     3: array<string, mixed>
     * }>
     */
    public static function provideRuleWithMultipleAsterisk(): iterable
    {
        yield 'success' => [
            [
                'dates' => [
                    23 => [
                        45 => 'Its Mee!',
                    ],
                ],
                'foo' => [
                    'bar' => [
                        'data' => [
                            'name'     => 'John Doe',
                            'age'      => 29,
                            'location' => 'Indonesia',
                        ],
                    ],
                ],
            ],
            [
                'dates.*.*' => 'required',
                'foo.*.*.*' => 'required',
            ],
            true,
            [
                'dates' => [
                    23 => [
                        45 => 'Its Mee!',
                    ],
                ],
                'foo' => [
                    'bar' => [
                        'data' => [
                            'name'     => 'John Doe',
                            'age'      => 29,
                            'location' => 'Indonesia',
                        ],
                    ],
                ],
            ],
        ];

        yield 'failed' => [
            [
                'foo' => [
                    'bar' => [
                        'data' => [
                            'name'     => '',
                            'age'      => 29,
                            'location' => 'Indonesia',
                        ],
                    ],
                ],
            ],
            ['foo.*.*.*' => 'required'],
            false,
            [],
        ];
    }
}
