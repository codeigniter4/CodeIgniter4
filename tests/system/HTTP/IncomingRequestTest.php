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

use CodeIgniter\Config\Factories;
use CodeIgniter\Config\Services;
use CodeIgniter\Exceptions\ConfigException;
use CodeIgniter\Exceptions\InvalidArgumentException;
use CodeIgniter\HTTP\Exceptions\HTTPException;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\Superglobals;
use CodeIgniter\Test\CIUnitTestCase;
use Config\App;
use JsonException;
use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * @internal
 */
#[BackupGlobals(true)]
#[Group('SeparateProcess')]
final class IncomingRequestTest extends CIUnitTestCase
{
    private IncomingRequest $request;

    #[WithoutErrorHandler]
    protected function setUp(): void
    {
        $this->resetServices();
        parent::setUp();

        $_ENV     = [];
        $_SESSION = [];
        service('superglobals')
            ->setPostArray([])
            ->setGetArray([])
            ->setServerArray([])
            ->setRequestArray([])
            ->setCookieArray([]);
        Services::injectMock('superglobals', new Superglobals());

        $config        = new App();
        $this->request = $this->createRequest($config);
    }

    private function createRequest(?App $config = null, false|string|null $body = null, ?string $path = null): IncomingRequest
    {
        $config ??= new App();
        $path ??= '';

        $uri = new SiteURI($config, $path);

        return new IncomingRequest($config, $uri, $body, new UserAgent());
    }

    public function testCanGrabRequestVars(): void
    {
        service('superglobals')->setRequest('TEST', '5');

        $this->assertSame('5', $this->request->getVar('TEST'));
        $this->assertNull($this->request->getVar('TESTY'));
    }

    public function testCanGrabGetVars(): void
    {
        service('superglobals')->setGet('TEST', '5');

        $this->assertSame('5', $this->request->getGet('TEST'));
        $this->assertNull($this->request->getGet('TESTY'));
    }

    public function testCanGrabPostVars(): void
    {
        service('superglobals')->setPost('TEST', '5');

        $this->assertSame('5', $this->request->getPost('TEST'));
        $this->assertNull($this->request->getPost('TESTY'));
    }

    public function testCanGrabPostBeforeGet(): void
    {
        service('superglobals')->setPost('TEST', '5');
        service('superglobals')->setGet('TEST', '3');

        $this->assertSame('5', $this->request->getPostGet('TEST'));
        $this->assertSame('3', $this->request->getGetPost('TEST'));
    }

    public function testCanGrabMultiplePostAndGetVars(): void
    {
        service('superglobals')
            ->setPostArray([
                'post'   => 'post value',
                'shared' => 'post shared value',
            ])
            ->setGetArray([
                'get'    => 'get value',
                'shared' => 'get shared value',
            ]);

        $index = ['post', 'get', 'shared', 'missing'];

        $this->assertSame([
            'post'    => 'post value',
            'get'     => 'get value',
            'shared'  => 'post shared value',
            'missing' => null,
        ], $this->request->getPostGet($index));
        $this->assertSame([
            'post'    => 'post value',
            'get'     => 'get value',
            'shared'  => 'get shared value',
            'missing' => null,
        ], $this->request->getGetPost($index));
    }

    public function testNoOldInput(): void
    {
        $this->assertNull($this->request->getOldInput('name'));
    }

    public function testCanGetOldInput(): void
    {
        $_SESSION['_ci_old_input'] = [
            'get'  => ['one' => 'two'],
            'post' => ['name' => 'foo'],
        ];

        $this->assertSame('foo', $this->request->getOldInput('name'));
        $this->assertSame('two', $this->request->getOldInput('one'));
    }

    public function testCanGetOldInputDotted(): void
    {
        $_SESSION['_ci_old_input'] = [
            'get'  => ['apple' => ['name' => 'two']],
            'post' => ['banana' => ['name' => 'foo']],
        ];

        $this->assertSame('foo', $this->request->getOldInput('banana.name'));
        $this->assertSame('two', $this->request->getOldInput('apple.name'));
    }

    public function testMissingOldInput(): void
    {
        $_SESSION['_ci_old_input'] = [
            'get'  => ['apple' => ['name' => 'two']],
            'post' => ['banana' => ['name' => 'foo']],
        ];

        $this->assertNull($this->request->getOldInput('pineapple.name'));
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/1492
     */
    public function testCanGetOldInputArrayWithSESSION(): void
    {
        $_SESSION['_ci_old_input'] = [
            'get'  => ['apple' => ['name' => 'two']],
            'post' => ['banana' => ['name' => 'foo']],
        ];

        $this->assertSame(['name' => 'two'], $this->request->getOldInput('apple'));
        $this->assertSame(['name' => 'foo'], $this->request->getOldInput('banana'));
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/1492
     */
    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testCanGetOldInputArrayWithSessionService(): void
    {
        $locations = [
            'AB' => 'Alberta',
            'BC' => 'British Columbia',
            'SK' => 'Saskatchewan',
        ];
        $session = service('session');
        $session->set(['_ci_old_input' => ['post' => ['location' => $locations]]]);

        $this->assertSame($locations, $this->request->getOldInput('location'));
    }

    public function testCanGrabServerVars(): void
    {
        $server                   = $this->getPrivateProperty($this->request, 'globals');
        $server['server']['TEST'] = 5;
        $this->setPrivateProperty($this->request, 'globals', $server);

        $this->assertSame('5', $this->request->getServer('TEST'));
        $this->assertNull($this->request->getServer('TESTY'));
    }

    public function testCanGrabEnvVars(): void
    {
        $server                = $this->getPrivateProperty($this->request, 'globals');
        $server['env']['TEST'] = 5;
        $this->setPrivateProperty($this->request, 'globals', $server);

        $this->assertSame('5', $this->request->getEnv('TEST'));
        $this->assertNull($this->request->getEnv('TESTY'));
    }

    public function testCanGrabCookieVars(): void
    {
        service('superglobals')->setCookie('TEST', '5');

        $this->assertSame('5', $this->request->getCookie('TEST'));
        $this->assertNull($this->request->getCookie('TESTY'));
    }

    public function testStoresDefaultLocale(): void
    {
        $config = new App();

        $this->assertSame($config->defaultLocale, $this->request->getDefaultLocale());
        $this->assertSame($config->defaultLocale, $this->request->getLocale());
    }

    public function testSetLocaleSaves(): void
    {
        $config                   = new App();
        $config->supportedLocales = ['en', 'es'];
        $config->defaultLocale    = 'es';
        $config->baseURL          = 'http://example.com/';

        $request = $this->createRequest($config);

        $request->setLocale('en');
        $this->assertSame('en', $request->getLocale());
    }

    public function testSetBadLocale(): void
    {
        $config                   = new App();
        $config->supportedLocales = ['en', 'es'];
        $config->defaultLocale    = 'es';
        $config->baseURL          = 'http://example.com/';

        $request = $this->createRequest($config);

        $request->setLocale('xx');
        $this->assertSame('es', $request->getLocale());
    }

    public function testSetValidLocales(): void
    {
        $config                   = new App();
        $config->supportedLocales = ['en', 'es'];
        $config->defaultLocale    = 'es';
        $config->baseURL          = 'http://example.com/';

        $request = new IncomingRequest($config, new SiteURI($config), null, new UserAgent());

        $request->setValidLocales(['ja']);
        $request->setLocale('ja');

        $this->assertSame('ja', $request->getLocale());
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/2774
     */
    public function testNegotiatesLocale(): void
    {
        service('superglobals')->setServer('HTTP_ACCEPT_LANGUAGE', 'fr-FR; q=1.0, en; q=0.5');

        $config                   = new App();
        $config->negotiateLocale  = true;
        $config->supportedLocales = ['fr', 'en'];
        $config->baseURL          = 'http://example.com/';

        $request = $this->createRequest($config);

        $this->assertSame($config->defaultLocale, $request->getDefaultLocale());
        $this->assertSame('fr', $request->getLocale());
    }

    public function testNegotiatesLocaleOnlyBroad(): void
    {
        service('superglobals')->setServer('HTTP_ACCEPT_LANGUAGE', 'fr; q=1.0, en; q=0.5');

        $config                   = new App();
        $config->negotiateLocale  = true;
        $config->supportedLocales = ['fr', 'en'];
        $config->baseURL          = 'http://example.com/';

        $request = $this->createRequest($config);

        $this->assertSame($config->defaultLocale, $request->getDefaultLocale());
        $this->assertSame('fr', $request->getLocale());
    }

    // The negotiation tests below are not intended to exercise the HTTP\Negotiate class -
    // that is up to the NegotiateTest. These are only to make sure that the requests
    // flow through to the negotiator

    public function testNegotiatesNot(): void
    {
        $this->request->setHeader('Accept-Charset', 'iso-8859-5, unicode-1-1;q=0.8');

        $this->expectException(HTTPException::class);
        $this->request->negotiate('something bogus', ['iso-8859-5', 'unicode-1-1']);
    }

    public function testNegotiatesCharset(): void
    {
        // service('superglobals')->setServer('HTTP_ACCEPT_CHARSET', 'iso-8859-5, unicode-1-1);q=0.8';
        $this->request->setHeader('Accept-Charset', 'iso-8859-5, unicode-1-1;q=0.8');

        $this->assertSame(
            'utf-8',
            $this->request->negotiate('charset', ['iso-8859', 'unicode-1-2']),
        );
    }

    public function testNegotiatesMedia(): void
    {
        $this->request->setHeader('Accept', 'text/plain; q=0.5, text/html, text/x-dvi; q=0.8, text/x-c');
        $this->assertSame(
            'text/html',
            $this->request->negotiate('media', ['text/html', 'text/x-c', 'text/x-dvi', 'text/plain']),
        );
    }

    public function testNegotiatesEncoding(): void
    {
        $this->request->setHeader('Accept-Encoding', 'gzip;q=1.0, identity; q=0.4, compress;q=0.5');
        $this->assertSame('gzip', $this->request->negotiate('encoding', ['gzip', 'compress']));
    }

    public function testNegotiatesLanguage(): void
    {
        $this->request->setHeader('Accept-Language', 'da, en-gb;q=0.8, en;q=0.7');
        $this->assertSame('da', $this->request->negotiate('language', ['en', 'da']));
    }

    public function testCanGrabGetRawJSON(): void
    {
        $json = '{"code":1, "message":"ok"}';

        $expected = ['code' => 1, 'message' => 'ok'];

        $config          = new App();
        $config->baseURL = 'http://example.com/';

        $request = $this->createRequest($config, $json);

        $this->assertSame($expected, $request->getJSON(true));
    }

    public function testCanGetAVariableFromJson(): void
    {
        $jsonObj = [
            'foo'   => 'bar',
            'baz'   => ['fizz' => 'buzz'],
            'int'   => 123,
            'float' => 3.14,
            'true'  => true,
            'false' => false,
            'null'  => null,
        ];
        $json = json_encode($jsonObj);

        $config          = new App();
        $config->baseURL = 'http://example.com/';

        $request = $this->createRequest($config, $json);

        $this->assertSame('bar', $request->getJsonVar('foo'));
        $this->assertNull($request->getJsonVar('notExists'));

        $jsonVar = $request->getJsonVar('baz');
        $this->assertIsObject($jsonVar);
        $this->assertSame('buzz', $jsonVar->fizz);
        $this->assertSame('buzz', $request->getJsonVar('baz.fizz'));
        $this->assertSame(123, $request->getJsonVar('int'));
        $this->assertEqualsWithDelta(3.14, $request->getJsonVar('float'), PHP_FLOAT_EPSILON);
        $this->assertTrue($request->getJsonVar('true'));
        $this->assertFalse($request->getJsonVar('false'));
        $this->assertNull($request->getJsonVar('null'));
    }

    public function testGetJsonVarAsArray(): void
    {
        $jsonObj = [
            'baz' => [
                'fizz'  => 'buzz',
                'foo'   => 'bar',
                'int'   => 123,
                'float' => 3.14,
                'true'  => true,
                'false' => false,
                'null'  => null,
            ],
        ];
        $json = json_encode($jsonObj);

        $config          = new App();
        $config->baseURL = 'http://example.com/';

        $request = $this->createRequest($config, $json);

        $jsonVar = $request->getJsonVar('baz', true);
        $this->assertIsArray($jsonVar);
        $this->assertArrayHasKey('fizz', $jsonVar, 'Existing keys are: ' . implode(', ', array_keys($jsonVar)));
        $this->assertSame('buzz', $jsonVar['fizz']);
        $this->assertArrayHasKey('foo', $jsonVar, 'Existing keys are: ' . implode(', ', array_keys($jsonVar)));
        $this->assertSame('bar', $jsonVar['foo']);
        $this->assertArrayHasKey('int', $jsonVar, 'Existing keys are: ' . implode(', ', array_keys($jsonVar)));
        $this->assertSame(123, $jsonVar['int']);
        $this->assertEqualsWithDelta(3.14, $jsonVar['float'], PHP_FLOAT_EPSILON);
        $this->assertTrue($jsonVar['true']);
        $this->assertFalse($jsonVar['false']);
        $this->assertNull($jsonVar['null']);
    }

    public function testGetJsonVarCanFilter(): void
    {
        $json = json_encode(['foo' => 'bar']);

        $config          = new App();
        $config->baseURL = 'http://example.com/';

        $request = $this->createRequest($config, $json);

        $this->assertFalse($request->getJsonVar('foo', false, FILTER_VALIDATE_INT));
    }

    public function testGetJsonVarCanFilterArray(): void
    {
        $json = json_encode([
            'string'      => 'hello123world',
            'int'         => 123,
            'float'       => 3.14,
            'stringFloat' => 'hello3.14world',
            'array'       => [
                'string' => 'hello123world',
                'int'    => 123,
            ],
        ]);

        $config          = new App();
        $config->baseURL = 'http://example.com/';

        $request = $this->createRequest($config, $json);
        $request->setHeader('Content-Type', 'application/json');

        $expected = [
            'string'      => '123',
            'int'         => 123,
            'float'       => 3.14,
            'stringFloat' => '3.14',
            'array'       => [
                'string' => '123',
                'int'    => 123,
            ],
        ];

        $this->assertSame(
            $expected,
            $request->getJsonVar(null, true, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION),
        );

        $this->assertSame(
            $expected['array'],
            $request->getJsonVar('array', true, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION),
        );

        $this->assertSame(
            ['array' => $expected['array'], 'float' => $expected['float']],
            $request->getJsonVar(['array', 'float'], true, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION),
        );

        $result = $request->getJsonVar(['array', 'float'], false, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
        $this->assertIsObject($result['array']);
        $this->assertSame(
            ['array' => $expected['array'], 'float' => $expected['float']],
            ['array' => json_decode(json_encode($result['array']), true), 'float' => $result['float']],
        );
    }

    public function testGetVarWorksWithJson(): void
    {
        $json = json_encode(['foo' => 'bar', 'fizz' => 'buzz']);

        $config          = new App();
        $config->baseURL = 'http://example.com/';

        $request = $this->createRequest($config, $json);
        $request->setHeader('Content-Type', 'application/json');

        $this->assertSame('bar', $request->getVar('foo'));
        $this->assertSame('buzz', $request->getVar('fizz'));
        $this->assertNull($request->getVar('notExists'));

        $multiple = $request->getVar(['foo', 'fizz']);
        $this->assertIsArray($multiple);
        $this->assertArrayHasKey('foo', $multiple, 'Existing keys are: ' . implode(', ', array_keys($multiple)));
        $this->assertSame('bar', $multiple['foo']);
        $this->assertArrayHasKey('fizz', $multiple, 'Existing keys are: ' . implode(', ', array_keys($multiple)));
        $this->assertSame('buzz', $multiple['fizz']);

        $all = $request->getVar();
        $this->assertIsObject($all);
        $this->assertSame('bar', $all->foo);
        $this->assertSame('buzz', $all->fizz);
    }

    public function testGetVarWorksWithJsonAndGetParams(): void
    {
        $config          = new App();
        $config->baseURL = 'http://example.com/';

        // GET method
        service('superglobals')->setRequest('foo', 'bar');
        service('superglobals')->setRequest('fizz', 'buzz');

        $request = $this->createRequest($config);
        $request = $request->withMethod('GET');

        // JSON type
        $request->setHeader('Content-Type', 'application/json');

        // The body is null, so this works.
        $this->assertSame('bar', $request->getVar('foo'));
        $this->assertSame('buzz', $request->getVar('fizz'));

        $multiple = $request->getVar(['foo', 'fizz']);
        $this->assertIsArray($multiple);
        $this->assertArrayHasKey('foo', $multiple, 'Existing keys are: ' . implode(', ', array_keys($multiple)));
        $this->assertSame('bar', $multiple['foo']);
        $this->assertArrayHasKey('fizz', $multiple, 'Existing keys are: ' . implode(', ', array_keys($multiple)));
        $this->assertSame('buzz', $multiple['fizz']);

        $all = $request->getVar();
        $this->assertIsArray($all);
        $this->assertArrayHasKey('foo', $all, 'Existing keys are: ' . implode(', ', array_keys($all)));
        $this->assertSame('bar', $all['foo']);
        $this->assertArrayHasKey('fizz', $all, 'Existing keys are: ' . implode(', ', array_keys($all)));
        $this->assertSame('buzz', $all['fizz']);
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/5391
     */
    public function testGetJsonVarReturnsNullFromNullBody(): void
    {
        $config          = new App();
        $config->baseURL = 'http://example.com/';
        $json            = null;
        $request         = $this->createRequest($config, $json);

        $this->assertNull($request->getJsonVar('myKey'));
    }

    public function testGetJSONReturnsNullFromNullBody(): void
    {
        $config          = new App();
        $config->baseURL = 'http://example.com/';
        $json            = null;
        $request         = $this->createRequest($config, $json);

        $this->assertNull($request->getJSON());
    }

    public function testGetJSONWithInvalidJSONString(): void
    {
        $this->expectException(HTTPException::class);
        $this->expectExceptionMessage('Failed to parse JSON string. Error: Syntax error');

        $config          = new App();
        $config->baseURL = 'http://example.com/';
        $json            = 'Invalid JSON string';
        $request         = $this->createRequest($config, $json);

        $request->getJSON();
    }

    public function testGetJSONWithJsonThrowOnErrorAndInvalidJSONString(): void
    {
        $this->expectException(JsonException::class);
        $this->expectExceptionMessage('Syntax error');

        $config          = new App();
        $config->baseURL = 'http://example.com/';
        $json            = 'Invalid JSON string';
        $request         = $this->createRequest($config, $json);

        $request->getJSON(false, 512, JSON_THROW_ON_ERROR);
    }

    public function testCanGrabGetRawInput(): void
    {
        $rawstring = 'username=admin001&role=administrator&usepass=0';

        $expected = [
            'username' => 'admin001',
            'role'     => 'administrator',
            'usepass'  => '0',
        ];

        $config          = new App();
        $config->baseURL = 'http://example.com/';

        $request = $this->createRequest($config, $rawstring);

        $this->assertSame($expected, $request->getRawInput());
    }

    /**
     * @param list<string>|string|null                       $var
     * @param array<string, list<string>|string>|string|null $expected
     */
    #[DataProvider('provideCanGrabGetRawInputVar')]
    public function testCanGrabGetRawInputVar(string $rawstring, array|string|null $var, array|string|null $expected, ?int $filter, ?int $flag): void
    {
        $config          = new App();
        $config->baseURL = 'http://example.com/';

        $request = $this->createRequest($config, $rawstring);

        $this->assertSame($expected, $request->getRawInputVar($var, $filter, $flag));
    }

    /**
     * @return iterable<array{string, mixed, mixed, mixed, mixed}>
     */
    public static function provideCanGrabGetRawInputVar(): iterable
    {
        return [
            [
                'username=admin001&role=administrator&usepass=0',
                'username',
                'admin001',
                null,
                null,
            ],
            [
                'username=admin001&role=administrator&usepass=0',
                'username',
                'admin001',
                null,
                FILTER_UNSAFE_RAW,
            ],
            [
                'username=admin001&role=administrator&usepass=0',
                ['role', 'usepass'],
                [
                    'role'    => 'administrator',
                    'usepass' => '0',
                ],
                null,
                null,
            ],
            [
                'username=admin001&role=administrator&usepass=0',
                'not_exists',
                null,
                null,
                null,
            ],
            [
                'username=admin001&role=administrator&usepass=0',
                null,
                [
                    'username' => 'admin001',
                    'role'     => 'administrator',
                    'usepass'  => '0',
                ],
                null,
                null,
            ],
            [
                '',
                null,
                [],
                null,
                null,
            ],
            [
                'username=admin001&role=administrator&usepass=0&foo[]=one&foo[]=two',
                ['username', 'foo'],
                [
                    'username' => 'admin001',
                    'foo'      => ['one', 'two'],
                ],
                null,
                null,
            ],
            [
                'username=admin001&role=administrator&usepass=0&foo[]=one&foo[]=two',
                'foo.0',
                'one',
                null,
                null,
            ],
            [
                'username=admin001&role=administrator&usepass=0&foo[]=one&foo[]=two&bar[baz]=hello',
                'bar.baz',
                'hello',
                null,
                null,
            ],
            [
                'username=admin001&role=administrator&usepass=0&foo[]=one&foo[]=two&bar[baz]=hello6.5world',
                'bar.baz',
                '6.5',
                FILTER_SANITIZE_NUMBER_FLOAT,
                FILTER_FLAG_ALLOW_FRACTION,
            ],
        ];
    }

    #[DataProvider('provideIsHTTPMethods')]
    public function testIsHTTPMethodLowerCase(string $value): void
    {
        $request = $this->request->withMethod($value);

        $this->assertTrue($request->is(strtolower($value)));
    }

    /**
     * @return iterable<array{string}>
     */
    public static function provideIsHTTPMethods(): iterable
    {
        yield from [
            ['GET'],
            ['POST'],
            ['PUT'],
            ['DELETE'],
            ['HEAD'],
            ['PATCH'],
            ['OPTIONS'],
        ];
    }

    #[DataProvider('provideIsHTTPMethods')]
    public function testIsHTTPMethodUpperCase(string $value): void
    {
        $request = $this->request->withMethod($value);

        $this->assertTrue($request->is($value));
    }

    public function testIsHTTPMethodWhenRequestMethodIsNotUppercase(): void
    {
        $request = $this->request->withMethod('post');

        $this->assertSame('post', $request->getMethod());
        $this->assertTrue($request->is('POST'));
        $this->assertFalse($request->is('GET'));
    }

    public function testIsInvalidValue(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown type: invalid');

        $request = $this->request->withMethod('GET');
        $request->is('invalid');
    }

    public function testIsJson(): void
    {
        $request = $this->request->setHeader('Content-Type', 'application/json');

        $this->assertInstanceOf(IncomingRequest::class, $request);
        $this->assertTrue($request->is('json'));
    }

    public function testIsWithAjax(): void
    {
        $request = $this->request->setHeader('X-Requested-With', 'XMLHttpRequest');

        $this->assertInstanceOf(IncomingRequest::class, $request);
        $this->assertTrue($request->is('ajax'));
    }

    public function testIsCLI(): void
    {
        $this->assertFalse($this->request->isCLI());
    }

    public function testIsAJAX(): void
    {
        $this->request->appendHeader('X-Requested-With', 'XMLHttpRequest');
        $this->assertTrue($this->request->isAJAX());
    }

    public function testIsSecure(): void
    {
        service('superglobals')->setServer('HTTPS', 'on');
        $this->assertTrue($this->request->isSecure());
    }

    /**
     * @param array<string, string> $proxyIPs
     */
    #[DataProvider('provideIsSecureWithForwardedHeaders')]
    public function testIsSecureWithForwardedHeaders(
        string $header,
        string $value,
        string $remoteAddr,
        array $proxyIPs,
        bool $expected,
    ): void {
        service('superglobals')->setServer('REMOTE_ADDR', $remoteAddr);

        $config           = new App();
        $config->proxyIPs = $proxyIPs;

        $request = $this->createRequest($config);
        $request->appendHeader($header, $value);

        $this->assertSame($expected, $request->isSecure());
    }

    /**
     * @return iterable<string, array{string, string, string, array<string, string>, bool}>
     */
    public static function provideIsSecureWithForwardedHeaders(): iterable
    {
        yield from [
            'X-Forwarded-Proto trusted proxy IP' => [
                'X-Forwarded-Proto', 'https', '10.0.1.200', ['10.0.1.200' => 'X-Forwarded-For'], true,
            ],
            'X-Forwarded-Proto trusted proxy IP uppercase' => [
                'X-Forwarded-Proto', 'HTTPS', '10.0.1.200', ['10.0.1.200' => 'X-Forwarded-For'], true,
            ],
            'X-Forwarded-Proto trusted proxy IP with surrounding whitespace' => [
                'X-Forwarded-Proto', ' https ', '10.0.1.200', ['10.0.1.200' => 'X-Forwarded-For'], true,
            ],
            'X-Forwarded-Proto no trusted proxies' => [
                'X-Forwarded-Proto', 'https', '10.0.1.200', [], false,
            ],
            'X-Forwarded-Proto untrusted proxy IP' => [
                'X-Forwarded-Proto', 'https', '10.0.1.201', ['10.0.1.200' => 'X-Forwarded-For'], false,
            ],
            'X-Forwarded-Proto trusted subnet' => [
                'X-Forwarded-Proto', 'https', '192.168.5.21', ['192.168.5.0/24' => 'X-Forwarded-For'], true,
            ],
            'X-Forwarded-Proto out of trusted subnet' => [
                'X-Forwarded-Proto', 'https', '192.168.6.21', ['192.168.5.0/24' => 'X-Forwarded-For'], false,
            ],
            'X-Forwarded-Proto trusted IPv6 subnet' => [
                'X-Forwarded-Proto', 'https', '2001:db8::5', ['2001:db8::/32' => 'X-Forwarded-For'], true,
            ],
            'X-Forwarded-Proto out of trusted IPv6 subnet' => [
                'X-Forwarded-Proto', 'https', '2001:db9::5', ['2001:db8::/32' => 'X-Forwarded-For'], false,
            ],
            'X-Forwarded-Proto trusted proxy but http' => [
                'X-Forwarded-Proto', 'http', '10.0.1.200', ['10.0.1.200' => 'X-Forwarded-For'], false,
            ],
            'Front-End-Https trusted proxy IP' => [
                'Front-End-Https', 'on', '10.0.1.200', ['10.0.1.200' => 'X-Forwarded-For'], true,
            ],
            'Front-End-Https no trusted proxies' => [
                'Front-End-Https', 'on', '10.0.1.200', [], false,
            ],
            'Front-End-Https trusted proxy but off' => [
                'Front-End-Https', 'off', '10.0.1.200', ['10.0.1.200' => 'X-Forwarded-For'], false,
            ],
            'invalid proxy IP string' => [
                'X-Forwarded-Proto', 'https', '10.0.1.200', ['not an ip' => 'X-Forwarded-For'], false,
            ],
            'invalid proxy CIDR mask' => [
                'X-Forwarded-Proto', 'https', '192.168.5.21', ['192.168.5.0/foo' => 'X-Forwarded-For'], false,
            ],
            'empty proxy CIDR mask' => [
                'X-Forwarded-Proto', 'https', '192.168.5.21', ['192.168.5.0/' => 'X-Forwarded-For'], false,
            ],
            'negative proxy CIDR mask' => [
                'X-Forwarded-Proto', 'https', '192.168.5.21', ['192.168.5.0/-1' => 'X-Forwarded-For'], false,
            ],
            'out of range IPv4 proxy CIDR mask' => [
                'X-Forwarded-Proto', 'https', '192.168.5.21', ['192.168.5.0/33' => 'X-Forwarded-For'], false,
            ],
            'out of range IPv6 proxy CIDR mask' => [
                'X-Forwarded-Proto', 'https', '2001:db8::5', ['2001:db8::/129' => 'X-Forwarded-For'], false,
            ],
        ];
    }

    public function testIsSecureWithForwardedProtoSingleElementArray(): void
    {
        service('superglobals')->setServer('REMOTE_ADDR', '10.0.1.200');

        $config           = new App();
        $config->proxyIPs = ['10.0.1.200' => 'X-Forwarded-For'];

        $request = $this->createRequest($config);
        $request->setHeader('X-Forwarded-Proto', ['https']);

        $this->assertTrue($request->isSecure());
    }

    public function testIsSecureWithForwardedProtoMultipleValuesIsNotSecure(): void
    {
        service('superglobals')->setServer('REMOTE_ADDR', '10.0.1.200');

        $config           = new App();
        $config->proxyIPs = ['10.0.1.200' => 'X-Forwarded-For'];

        $request = $this->createRequest($config);
        $request->setHeader('X-Forwarded-Proto', ['https', 'http']);

        $this->assertFalse($request->isSecure());
    }

    public function testUserAgent(): void
    {
        service('superglobals')->setServer('HTTP_USER_AGENT', 'Mozilla');

        $config  = new App();
        $request = $this->createRequest($config);

        $this->assertSame('Mozilla', $request->getUserAgent()->__toString());
    }

    public function testFileCollectionFactory(): void
    {
        service('superglobals')->setFilesArray([
            'userfile' => [
                'name'     => 'someFile.txt',
                'type'     => 'text/plain',
                'size'     => 124,
                'tmp_name' => '/tmp/myTempFile.txt',
                'error'    => 0,
            ],
        ]);

        $files = $this->request->getFiles();
        $this->assertCount(1, $files);

        $file = array_shift($files);
        $this->assertInstanceOf(UploadedFile::class, $file);

        $this->assertSame('someFile.txt', $file->getName());
        $this->assertSame(124, $file->getSize());
    }

    public function testGetFileMultiple(): void
    {
        service('superglobals')->setFilesArray([
            'userfile' => [
                'name' => [
                    'someFile.txt',
                    'someFile2.txt',
                ],
                'type' => [
                    'text/plain',
                    'text/plain',
                ],
                'size' => [
                    124,
                    125,
                ],
                'tmp_name' => [
                    '/tmp/myTempFile.txt',
                    '/tmp/myTempFile2.txt',
                ],
                'error' => [
                    0,
                    0,
                ],
            ],
        ]);

        $gotit = $this->request->getFileMultiple('userfile');
        $this->assertSame(124, $gotit[0]->getSize());
        $this->assertSame(125, $gotit[1]->getSize());
    }

    public function testGetFile(): void
    {
        service('superglobals')->setFilesArray([
            'userfile' => [
                'name'     => 'someFile.txt',
                'type'     => 'text/plain',
                'size'     => 124,
                'tmp_name' => '/tmp/myTempFile.txt',
                'error'    => 0,
            ],
        ]);

        $gotit = $this->request->getFile('userfile');
        $this->assertInstanceOf(UploadedFile::class, $gotit);
        $this->assertSame(124, $gotit->getSize());
    }

    public function testGetFileWithCraftedNestedFieldName(): void
    {
        service('superglobals')->setFilesArray([
            'foo' => [
                'name' => [
                    'name' => 'fileA.txt',
                ],
                'type' => [
                    'name' => 'text/plain',
                ],
                'size' => [
                    'name' => 124,
                ],
                'tmp_name' => [
                    'name' => '/tmp/fileA.txt',
                ],
                'error' => [
                    'name' => 0,
                ],
            ],
        ]);

        $files = $this->request->getFiles();
        $this->assertSame(['foo'], array_keys($files));
        $this->assertIsArray($files['foo']);
        $this->assertInstanceOf(UploadedFile::class, $files['foo']['name']);

        $this->assertNull($this->request->getFile('foo'));

        $file = $this->request->getFile('foo.name');
        $this->assertInstanceOf(UploadedFile::class, $file);
        $this->assertSame('fileA.txt', $file->getName());
        $this->assertSame('/tmp/fileA.txt', $file->getTempName());
        $this->assertSame('text/plain', $file->getClientMimeType());
        $this->assertSame(124, $file->getSize());
        $this->assertSame(0, $file->getError());

        $this->assertNull($this->request->getFileMultiple('foo.name'));
    }

    public function testGetFileMultipleWithCraftedNestedFieldName(): void
    {
        service('superglobals')->setFilesArray([
            'foo' => [
                'name' => [
                    'name' => [
                        'fileA.txt',
                        'fileB.txt',
                    ],
                ],
                'type' => [
                    'name' => [
                        'text/plain',
                        'text/csv',
                    ],
                ],
                'size' => [
                    'name' => [
                        124,
                        248,
                    ],
                ],
                'tmp_name' => [
                    'name' => [
                        '/tmp/fileA.txt',
                        '/tmp/fileB.txt',
                    ],
                ],
                'error' => [
                    'name' => [
                        0,
                        0,
                    ],
                ],
            ],
        ]);

        $this->assertNull($this->request->getFile('foo.name'));

        $files = $this->request->getFileMultiple('foo.name');
        $this->assertIsArray($files);
        $this->assertCount(2, $files);

        $this->assertInstanceOf(UploadedFile::class, $files[0]);
        $this->assertSame('fileA.txt', $files[0]->getName());
        $this->assertSame('/tmp/fileA.txt', $files[0]->getTempName());
        $this->assertSame(124, $files[0]->getSize());

        $this->assertInstanceOf(UploadedFile::class, $files[1]);
        $this->assertSame('fileB.txt', $files[1]->getName());
        $this->assertSame('/tmp/fileB.txt', $files[1]->getTempName());
        $this->assertSame(248, $files[1]->getSize());
    }

    public function testSpoofing(): void
    {
        $this->request->setMethod('WINK');
        $this->assertSame('WINK', $this->request->getMethod());
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/2839
     */
    public function testGetPostEmpty(): void
    {
        service('superglobals')
            ->setPost('TEST', '5')
            ->setGet('TEST', '3');

        $this->assertSame(['TEST' => '5'], $this->request->getPostGet());
        $this->assertSame(['TEST' => '3'], $this->request->getGetPost());
    }

    public function testPostGetSecondStream(): void
    {
        service('superglobals')->setGet('get', '3');

        $this->assertSame(['get' => '3'], $this->request->getPostGet());
    }

    public function testGetPostSecondStream(): void
    {
        service('superglobals')->setPost('post', '5');

        $this->assertSame(['post' => '5'], $this->request->getGetPost());
    }

    public function testGetPostSecondStreams(): void
    {
        service('superglobals')
            ->setGet('get', '3')
            ->setPost('post', '5');

        $this->assertSame(['get' => '3', 'post' => '5'], $this->request->getPostGet());
        $this->assertSame(['post' => '5', 'get' => '3'], $this->request->getGetPost());
    }

    public function testGetBodyWithFalseBody(): void
    {
        // Use `false` here to simulate file_get_contents returning a false value
        $request = $this->createRequest(null, false);

        $this->assertNotFalse($request->getBody());
        $this->assertNull($request->getBody());
    }

    public function testGetBodyWithZero(): void
    {
        $request = $this->createRequest(null, '0');

        $this->assertSame('0', $request->getBody());
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/3020
     */
    public function testGetPostIndexNotExists(): void
    {
        service('superglobals')
            ->setPost('TEST', '5')
            ->setGet('TEST', '3');
        $this->assertNull($this->request->getPostGet('gc'));
        $this->assertNull($this->request->getGetPost('gc'));
    }

    public function testGetPath(): void
    {
        $request = $this->createRequest(null, null, 'fruits/banana');

        $this->assertSame('fruits/banana', $request->getPath());
    }

    public function testSetPath(): void
    {
        $config  = new App();
        $request = new IncomingRequest($config, new SiteURI($config), null, new UserAgent());
        $this->assertSame('', $request->getPath());

        $setPath = $this->getPrivateMethodInvoker($request, 'setPath');
        $setPath('foobar');
        $this->assertSame('foobar', $request->getPath());
    }

    #[DataProvider('provideGetPostMaxSize')]
    public function testGetPostMaxSize(string $value, int $expected): void
    {
        $getPostMaxSize = $this->getPrivateMethodInvoker($this->request, 'getPostMaxSize');

        $this->assertSame($expected, $getPostMaxSize($value));
    }

    /**
     * @return iterable<array{string, int}>
     */
    public static function provideGetPostMaxSize(): iterable
    {
        yield 'zero means unlimited' => ['0', PHP_INT_MAX];

        yield 'zero with suffix means unlimited' => ['0K', PHP_INT_MAX];

        yield 'negative means unlimited' => ['-1', PHP_INT_MAX];

        yield 'gigabytes' => ['1G', 1024 ** 3];

        yield 'lowercased gigabytes' => ['1g', 1024 ** 3];

        yield 'megabytes' => ['8M', 8 * 1024 ** 2];

        yield 'lowercased megabytes' => ['8m', 8 * 1024 ** 2];

        yield 'kilobytes' => ['512K', 512 * 1024];

        yield 'lowercased kilobytes' => ['512k', 512 * 1024];

        yield 'hexadecimal' => ['0x10M', 16 * 1024 ** 2];

        yield 'octal' => ['010M', 8 * 1024 ** 2];

        yield 'binary' => ['0b10M', 2 * 1024 ** 2];

        yield 'bytes' => ['12345', 12345];
    }

    public function testGetIPAddressNormal(): void
    {
        $expected = '123.123.123.123';
        service('superglobals')->setServer('REMOTE_ADDR', $expected);

        $request = new Request(new App());
        $request->populateHeaders();

        $ipAddress = $request->getIPAddress();
        $this->assertSame($expected, $ipAddress);
        // call a second time to exercise the initial conditional block in getIPAddress()
        $this->assertSame($expected, $request->getIPAddress());
    }

    public function testGetIPAddressThruProxy(): void
    {
        $expected = '123.123.123.123';
        service('superglobals')
            ->setServer('HTTP_X_FORWARDED_FOR', $expected)
            ->setServer('REMOTE_ADDR', '10.0.1.200');

        $config           = new App();
        $config->proxyIPs = [
            '10.0.1.200'     => 'X-Forwarded-For',
            '192.168.5.0/24' => 'X-Forwarded-For',
        ];
        Factories::injectMock('config', App::class, $config);
        $request = new Request();
        $request->populateHeaders();

        // we should see the original forwarded address
        $this->assertSame($expected, $request->getIPAddress());
    }

    public function testGetIPAddressThruProxyIPv6(): void
    {
        $expected = '123.123.123.123';
        service('superglobals')
            ->setServer('HTTP_X_FORWARDED_FOR', $expected)
            ->setServer('REMOTE_ADDR', '2001:db8::2:1');

        $config           = new App();
        $config->proxyIPs = [
            '2001:db8::2:1' => 'X-Forwarded-For',
        ];
        Factories::injectMock('config', App::class, $config);
        $request = new Request();
        $request->populateHeaders();

        // we should see the original forwarded address
        $this->assertSame($expected, $request->getIPAddress());
    }

    public function testGetIPAddressThruProxyInvalidIPAddress(): void
    {
        service('superglobals')->setServer('HTTP_X_FORWARDED_FOR', '123.456.23.123');
        $expected = '10.0.1.200';
        service('superglobals')->setServer('REMOTE_ADDR', $expected);

        $config           = new App();
        $config->proxyIPs = [
            '10.0.1.200'     => 'X-Forwarded-For',
            '192.168.5.0/24' => 'X-Forwarded-For',
        ];
        $request = new Request($config);
        $request->populateHeaders();

        // spoofed address invalid
        $this->assertSame($expected, $request->getIPAddress());
    }

    public function testGetIPAddressThruProxyInvalidIPAddressIPv6(): void
    {
        service('superglobals')->setServer('HTTP_X_FORWARDED_FOR', '2001:xyz::1');
        $expected = '2001:db8::2:1';
        service('superglobals')->setServer('REMOTE_ADDR', $expected);

        $config           = new App();
        $config->proxyIPs = [
            '2001:db8::2:1' => 'X-Forwarded-For',
        ];
        $request = new Request($config);
        $request->populateHeaders();

        // spoofed address invalid
        $this->assertSame($expected, $request->getIPAddress());
    }

    public function testGetIPAddressThruProxyNotWhitelisted(): void
    {
        $expected = '10.10.1.200';
        service('superglobals')->setServer('REMOTE_ADDR', $expected);
        service('superglobals')->setServer('HTTP_X_FORWARDED_FOR', '123.456.23.123');

        $config           = new App();
        $config->proxyIPs = [
            '10.0.1.200'     => 'X-Forwarded-For',
            '192.168.5.0/24' => 'X-Forwarded-For',
        ];
        $request = new Request($config);
        $request->populateHeaders();

        // spoofed address invalid
        $this->assertSame($expected, $request->getIPAddress());
    }

    public function testGetIPAddressThruProxyNotWhitelistedIPv6(): void
    {
        $expected = '2001:db8::2:2';
        service('superglobals')->setServer('REMOTE_ADDR', $expected);
        service('superglobals')->setServer('HTTP_X_FORWARDED_FOR', '123.456.23.123');

        $config           = new App();
        $config->proxyIPs = [
            '2001:db8::2:1' => 'X-Forwarded-For',
        ];
        $request = new Request($config);
        $request->populateHeaders();

        // spoofed address invalid
        $this->assertSame($expected, $request->getIPAddress());
    }

    public function testGetIPAddressThruProxySubnet(): void
    {
        $expected = '123.123.123.123';
        service('superglobals')->setServer('HTTP_X_FORWARDED_FOR', $expected);
        service('superglobals')->setServer('REMOTE_ADDR', '192.168.5.21');

        $config           = new App();
        $config->proxyIPs = ['192.168.5.0/24' => 'X-Forwarded-For'];
        Factories::injectMock('config', App::class, $config);
        $request = new Request();
        $request->populateHeaders();

        // we should see the original forwarded address
        $this->assertSame($expected, $request->getIPAddress());
    }

    public function testGetIPAddressThruProxySubnetIPv6(): void
    {
        $expected = '123.123.123.123';
        service('superglobals')->setServer('HTTP_X_FORWARDED_FOR', $expected);
        service('superglobals')->setServer('REMOTE_ADDR', '2001:db8:1234:ffff:ffff:ffff:ffff:ffff');

        $config           = new App();
        $config->proxyIPs = ['2001:db8:1234::/48' => 'X-Forwarded-For'];
        Factories::injectMock('config', App::class, $config);
        $request = new Request();
        $request->populateHeaders();

        // we should see the original forwarded address
        $this->assertSame($expected, $request->getIPAddress());
    }

    public function testGetIPAddressThruProxyOutOfSubnet(): void
    {
        $expected = '192.168.5.21';
        service('superglobals')->setServer('REMOTE_ADDR', $expected);
        service('superglobals')->setServer('HTTP_X_FORWARDED_FOR', '123.123.123.123');

        $config           = new App();
        $config->proxyIPs = ['192.168.5.0/28' => 'X-Forwarded-For'];
        $request          = new Request($config);
        $request->populateHeaders();

        // we should see the original forwarded address
        $this->assertSame($expected, $request->getIPAddress());
    }

    public function testGetIPAddressThruProxyOutOfSubnetIPv6(): void
    {
        $expected = '2001:db8:1235:ffff:ffff:ffff:ffff:ffff';
        service('superglobals')->setServer('REMOTE_ADDR', $expected);
        service('superglobals')->setServer('HTTP_X_FORWARDED_FOR', '123.123.123.123');

        $config           = new App();
        $config->proxyIPs = ['2001:db8:1234::/48' => 'X-Forwarded-For'];
        $request          = new Request($config);
        $request->populateHeaders();

        // we should see the original forwarded address
        $this->assertSame($expected, $request->getIPAddress());
    }

    public function testGetIPAddressThruProxyBothIPv4AndIPv6(): void
    {
        $expected = '2001:db8:1235:ffff:ffff:ffff:ffff:ffff';
        service('superglobals')->setServer('REMOTE_ADDR', $expected);
        service('superglobals')->setServer('HTTP_X_FORWARDED_FOR', '123.123.123.123');

        $config           = new App();
        $config->proxyIPs = [
            '192.168.5.0/28'     => 'X-Forwarded-For',
            '2001:db8:1234::/48' => 'X-Forwarded-For',
        ];
        $request = new Request($config);
        $request->populateHeaders();

        // we should see the original forwarded address
        $this->assertSame($expected, $request->getIPAddress());
    }

    public function testGetIPAddressThruProxyInvalidConfigArray(): void
    {
        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage(
            'You must set an array with Proxy IP address key and HTTP header name value in ' . App::class . '::$proxyIPs.',
        );

        $config           = new App();
        $config->proxyIPs = ['192.168.5.0/28']; // @phpstan-ignore assign.propertyType (deliberately keyless, to assert the ConfigException)
        Factories::injectMock('config', App::class, $config);
        $request = new Request();
        $request->populateHeaders();

        $request->getIPAddress();
    }

    // @TODO getIPAddress should have more testing, to 100% code coverage
}
