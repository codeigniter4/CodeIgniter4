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

namespace CodeIgniter;

use CodeIgniter\Config\BaseService;
use CodeIgniter\Config\Factories;
use CodeIgniter\Config\Services as CodeIgniterServices;
use CodeIgniter\Exceptions\RuntimeException;
use CodeIgniter\HTTP\CLIRequest;
use CodeIgniter\HTTP\Exceptions\RedirectException;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\Response;
use CodeIgniter\HTTP\SiteURI;
use CodeIgniter\HTTP\UserAgent;
use CodeIgniter\Router\RouteCollection;
use CodeIgniter\Session\Handlers\FileHandler;
use CodeIgniter\Session\Session;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\Mock\MockIncomingRequest;
use CodeIgniter\Test\Mock\MockSecurity;
use CodeIgniter\Test\Mock\MockSession;
use CodeIgniter\Test\TestLogger;
use Config\App;
use Config\Cookie;
use Config\DocTypes;
use Config\Exceptions as ExceptionsConfig;
use Config\Logger;
use Config\Modules;
use Config\Routing;
use Config\Security as SecurityConfig;
use Config\Services;
use Config\Session as SessionConfig;
use Exception;
use InvalidArgumentException;
use Kint;
use Override;
use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;
use stdClass;
use Tests\Support\Models\JobModel;
use Tests\Support\View\SampleClass;

/**
 * @internal
 */
#[BackupGlobals(true)]
#[Group('SeparateProcess')]
final class CommonFunctionsTest extends CIUnitTestCase
{
    private ?App $config = null;
    private IncomingRequest $request;

    #[Override]
    protected function setUp(): void
    {
        unset($_ENV['foo']);
        service('superglobals')->unsetServer('foo');
        $this->resetServices();

        parent::setUp();

        CodeIgniterServices::injectMock('superglobals', new Superglobals());
    }

    public function testStringifyAttributes(): void
    {
        $this->assertSame(' class="foo" id="bar"', stringify_attributes(['class' => 'foo', 'id' => 'bar']));

        $atts        = new stdClass();
        $atts->class = 'foo';
        $atts->id    = 'bar';
        $this->assertSame(' class="foo" id="bar"', stringify_attributes($atts));

        $atts = new stdClass();
        $this->assertSame('', stringify_attributes($atts));

        $this->assertSame(' class="foo" id="bar"', stringify_attributes('class="foo" id="bar"'));

        $this->assertSame('', stringify_attributes([]));
    }

    public function testStringifyJsAttributes(): void
    {
        $this->assertSame('width=800,height=600', stringify_attributes(['width' => '800', 'height' => '600'], true));

        $atts         = new stdClass();
        $atts->width  = 800;
        $atts->height = 600;
        $this->assertSame('width=800,height=600', stringify_attributes($atts, true));
    }

    public function testEnvReturnsDefault(): void
    {
        $this->assertSame('baz', env('foo', 'baz'));
    }

    public function testEnvGetsFromSERVER(): void
    {
        service('superglobals')->setServer('foo', 'bar');

        $this->assertSame('bar', env('foo', 'baz'));
    }

    public function testEnvGetsFromENV(): void
    {
        $_ENV['foo'] = 'bar';

        $this->assertSame('bar', env('foo', 'baz'));
    }

    public function testEnvBooleans(): void
    {
        $_ENV['p1'] = 'true';
        $_ENV['p2'] = 'false';
        $_ENV['p3'] = 'empty';
        $_ENV['p4'] = 'null';

        $this->assertTrue(env('p1'));
        $this->assertFalse(env('p2'));
        $this->assertEmpty(env('p3'));
        $this->assertNull(env('p4'));
    }

    #[DataProvider('provideEnvReturnsCorrectTypesWithoutTypeError')]
    public function testEnvReturnsCorrectTypesWithoutTypeError(string $source, mixed $value): void
    {
        $key = 'ci_test_var';

        if ($source === 'SERVER' || $source === 'BOTH') {
            service('superglobals')->setServer($key, $value);
        }

        if ($source === 'ENV' || $source === 'BOTH') {
            $_ENV[$key] = $value;
        }

        $this->assertSame($value, env($key));
    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function provideEnvReturnsCorrectTypesWithoutTypeError(): iterable
    {
        yield 'integer from SERVER' => ['SERVER', 2];

        yield 'array from SERVER' => ['SERVER', ['spark', 'migrate']];

        yield 'int 1 is not true' => ['SERVER', 1];

        yield 'int 0 is not false' => ['SERVER', 0];

        yield 'float from SERVER' => ['SERVER', 3.14];

        yield 'integer from ENV' => ['ENV', 42];

        yield 'CLI simulation BOTH' => ['BOTH', 3];
    }

    private function createRouteCollection(): RouteCollection
    {
        return new RouteCollection(Services::locator(), new Modules(), new Routing());
    }

    public function testRedirectReturnsRedirectResponse(): void
    {
        service('superglobals')->setServer('REQUEST_METHOD', 'GET');

        $response = $this->createMock(Response::class);
        Services::injectMock('response', $response);

        $routes = $this->createRouteCollection();
        Services::injectMock('routes', $routes);

        $routes->add('home/base', 'Controller::index', ['as' => 'base']);
        $response->method('redirect')->willReturnArgument(0);

        $this->assertInstanceOf(RedirectResponse::class, redirect('base'));
    }

    public function testRedirectDefault(): void
    {
        $this->assertInstanceOf(RedirectResponse::class, redirect());
    }

    public function testRequestIncomingRequest(): void
    {
        Services::createRequest(new App());

        $request = request();

        $this->assertInstanceOf(IncomingRequest::class, $request);
    }

    public function testRequestCLIRequest(): void
    {
        Services::createRequest(new App(), true);

        $request = request();

        $this->assertInstanceOf(CLIRequest::class, $request);
    }

    public function testResponse(): void
    {
        $response = response();

        $this->assertInstanceOf(Response::class, $response);
    }

    public function testSolidusElement(): void
    {
        $this->assertSame('', _solidus());
    }

    public function testSolidusElementXHTML(): void
    {
        $this->disableHtml5();

        $this->assertSame(' /', _solidus());

        $this->enableHtml5();
    }

    private function disableHtml5(): void
    {
        $doctypes        = new DocTypes();
        $doctypes->html5 = false;
        _solidus($doctypes);
    }

    private function enableHtml5(): void
    {
        $doctypes = new DocTypes();
        _solidus($doctypes);
    }

    public function testView(): void
    {
        $data = [
            'testString' => 'bar',
            'bar'        => 'baz',
        ];
        $expected = '<h1>bar</h1>';
        $this->assertStringContainsString($expected, view('\Tests\Support\View\Views\simple', $data));
    }

    public function testViewSavedData(): void
    {
        $data = [
            'testString' => 'bar',
            'bar'        => 'baz',
        ];
        $expected = '<h1>bar</h1>';
        $this->assertStringContainsString($expected, view('\Tests\Support\View\Views\simple', $data, ['saveData' => true]));
        $this->assertStringContainsString($expected, view('\Tests\Support\View\Views\simple'));
    }

    public function testViewCell(): void
    {
        $expected = 'Hello';
        $this->assertSame($expected, view_cell(SampleClass::class . '::hello'));
    }

    public function testEscapeWithDifferentEncodings(): void
    {
        $this->assertSame('&lt;x', esc('<x', 'html', 'utf-8'));
        $this->assertSame('&lt;x', esc('<x', 'html', 'iso-8859-1'));
        $this->assertSame('&lt;x', esc('<x', 'html', 'windows-1251'));
    }

    public function testEscapeBadContext(): void
    {
        $this->expectException('InvalidArgumentException');
        esc(['width' => '800', 'height' => '600'], 'bogus'); // @phpstan-ignore argument.type
    }

    public function testEscapeBadContextZero(): void
    {
        $this->expectException('InvalidArgumentException');
        esc('<script>', '0'); // @phpstan-ignore argument.type
    }

    public function testEscapeArray(): void
    {
        $data = [
            'a' => [
                'b' => 'c&',
            ],
            'd' => 'e>',
        ];
        $expected           = $data;
        $expected['a']['b'] = 'c&amp;';
        $expected['d']      = 'e&gt;';
        $this->assertSame($expected, esc($data));
    }

    public function testEscapeRecursiveArrayRaw(): void
    {
        $data      = ['a' => 'b', 'c' => 'd'];
        $data['e'] = &$data;
        $this->assertSame($data, esc($data, 'raw'));
    }

    public function testEscapeArrayPropagatesEncoding(): void
    {
        $this->expectException(InvalidArgumentException::class);
        // If encoding is not propagated, it would not instantiate the Escaper with the invalid encoding and wouldn't throw.
        esc(['test'], 'html', 'invalid-encoding');
    }

    public function testEscapeWithChangingArrayEncoding(): void
    {
        $data = [hex2bin('E9')];

        $this->assertSame(['&#xE9;'], esc($data, 'attr', 'iso-8859-1'));
        $this->assertSame(['&#x0439;'], esc($data, 'attr', 'windows-1251'));
        $this->assertSame(['&#xE9;'], esc($data, 'attr', 'iso-8859-1'));
    }

    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    #[WithoutErrorHandler]
    public function testSessionInstance(): void
    {
        $this->injectSessionMock();

        $this->assertInstanceOf(Session::class, session());
    }

    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    #[WithoutErrorHandler]
    public function testSessionVariable(): void
    {
        $this->injectSessionMock();

        $_SESSION['notbogus'] = 'Hi there';

        $this->assertSame('Hi there', session('notbogus'));
    }

    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    #[WithoutErrorHandler]
    public function testSessionVariableNotThere(): void
    {
        $this->injectSessionMock();

        $_SESSION['bogus'] = 'Hi there';
        $this->assertNull(session('notbogus'));
    }

    public function testRouteTo(): void
    {
        // prime the pump
        $routes = service('routes');
        // @TODO Do not put any placeholder after (:any).
        //       Because the number of parameters passed to the controller method may change.
        $routes->add('path/(:any)/to/(:num)', 'myController::goto/$1/$2');

        $this->assertSame('/path/string/to/13', route_to('myController::goto', 'string', 13));
    }

    public function testRouteToInCliWithoutLocaleInRoute(): void
    {
        Services::createRequest(new App(), true);
        $routes = service('routes');
        // @TODO Do not put any placeholder after (:any).
        //       Because the number of parameters passed to the controller method may change.
        $routes->add('path/(:any)/to/(:num)', 'myController::goto/$1/$2');

        $this->assertSame('/path/string/to/13', route_to('myController::goto', 'string', 13));
    }

    public function testRouteToInCliWithLocaleInRoute(): void
    {
        Services::createRequest(new App(), true);
        $routes = service('routes');
        // @TODO Do not put any placeholder after (:any).
        //       Because the number of parameters passed to the controller method may change.
        $routes->add('{locale}/path/(:any)/to/(:num)', 'myController::goto/$1/$2', ['as' => 'path-to']);

        $this->assertSame(
            '/en/path/string/to/13',
            route_to('path-to', 'string', 13, 'en'),
        );
    }

    public function testRouteToWithUnsupportedLocale(): void
    {
        Services::createRequest(new App(), false);
        $routes = service('routes');
        // @TODO Do not put any placeholder after (:any).
        //       Because the number of parameters passed to the controller method may change.
        $routes->add('{locale}/path/(:any)/to/(:num)', 'myController::goto/$1/$2', ['as' => 'path-to']);

        $this->assertSame(
            '/en/path/string/to/13',
            route_to('path-to', 'string', 13, 'invalid'),
        );
    }

    public function testRouteToAndUrlToAcceptNullLocale(): void
    {
        Services::createRequest(new App(), false);
        service('routes')->add('{locale}/items/(:num)', 'myController::show/$1', ['as' => 'item']);

        $this->assertSame('/en/items/1', route_to('item', 1, null));
        $this->assertStringEndsWith('/en/items/1', url_to('item', 1, null));
    }

    public function testInvisible(): void
    {
        $this->assertSame('Javascript', remove_invisible_characters("Java\0script"));
    }

    public function testInvisibleEncoded(): void
    {
        $this->assertSame('Javascript', remove_invisible_characters('Java%0cscript'));
    }

    public function testAppTimezone(): void
    {
        $this->assertSame('UTC', app_timezone());
    }

    public function testCSRFToken(): void
    {
        Services::injectMock('security', new MockSecurity(new SecurityConfig()));

        $this->assertSame('csrf_test_name', csrf_token());
    }

    public function testCSRFHeader(): void
    {
        $this->assertSame('X-CSRF-TOKEN', csrf_header());
    }

    public function testHash(): void
    {
        $this->assertSame(32, strlen(csrf_hash()));
    }

    public function testCSRFField(): void
    {
        $this->assertStringContainsString('<input type="hidden" ', csrf_field());
    }

    public function testCSRFMeta(): void
    {
        $this->assertStringContainsString('<meta name="X-CSRF-TOKEN" ', csrf_meta());
    }

    public function testModelNotExists(): void
    {
        $this->assertNull(model('UnexsistenceClass')); // @phpstan-ignore codeigniter.modelArgumentType
    }

    public function testModelExistsBasename(): void
    {
        $this->assertInstanceOf(JobModel::class, model('JobModel'));
    }

    public function testModelExistsClassname(): void
    {
        $this->assertInstanceOf(JobModel::class, model(JobModel::class));
    }

    public function testModelExistsAbsoluteClassname(): void
    {
        $this->assertInstanceOf(JobModel::class, model(JobModel::class));
    }

    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    #[WithoutErrorHandler]
    public function testOldInput(): void
    {
        $this->injectSessionMock();
        // setup from RedirectResponseTest...
        service('superglobals')->setServer('REQUEST_METHOD', 'GET');

        $this->config          = new App();
        $this->config->baseURL = 'http://example.com/';

        $this->routes = $this->createRouteCollection();
        Services::injectMock('routes', $this->routes);

        $this->request = new MockIncomingRequest($this->config, new SiteURI($this->config), null, new UserAgent());
        Services::injectMock('request', $this->request);

        // setup & ask for a redirect...
        $_SESSION     = [];
        $superglobals = service('superglobals');
        $superglobals->setGetArray(['foo' => 'bar']);
        $superglobals->setPostArray([
            'bar'    => 'baz',
            'zibble' => 'fritz',
        ]);

        $response = new RedirectResponse();
        $response->withInput();

        $this->assertSame('bar', old('foo')); // regular parameter
        $this->assertSame('doo', old('yabba dabba', 'doo')); // non-existing parameter
        $this->assertSame('fritz', old('zibble'));
    }

    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    #[WithoutErrorHandler]
    public function testOldInputSerializeData(): void
    {
        $this->injectSessionMock();
        // setup from RedirectResponseTest...
        service('superglobals')->setServer('REQUEST_METHOD', 'GET');

        $this->config          = new App();
        $this->config->baseURL = 'http://example.com/';

        $this->routes = $this->createRouteCollection();
        Services::injectMock('routes', $this->routes);

        $this->request = new MockIncomingRequest($this->config, new SiteURI($this->config), null, new UserAgent());
        Services::injectMock('request', $this->request);

        // setup & ask for a redirect...
        $_SESSION     = [];
        $superglobals = service('superglobals');
        $superglobals->setGetArray([]);
        $superglobals->setPostArray([
            'zibble' => serialize('fritz'),
        ]);

        $response = new RedirectResponse();
        $response->withInput();

        // serialized parameters are only HTML-escaped.
        $this->assertSame('s:5:&quot;fritz&quot;;', old('zibble'));
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/1492
     */
    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    #[WithoutErrorHandler]
    public function testOldInputArray(): void
    {
        $this->injectSessionMock();
        // setup from RedirectResponseTest...
        service('superglobals')->setServer('REQUEST_METHOD', 'GET');

        $this->config          = new App();
        $this->config->baseURL = 'http://example.com/';

        $this->routes = $this->createRouteCollection();
        Services::injectMock('routes', $this->routes);

        $this->request = new MockIncomingRequest($this->config, new SiteURI($this->config), null, new UserAgent());
        Services::injectMock('request', $this->request);

        $locations = [
            'AB' => 'Alberta',
            'BC' => 'British Columbia',
            'SK' => 'Saskatchewan',
        ];

        // setup & ask for a redirect...
        $_SESSION     = [];
        $superglobals = service('superglobals');
        $superglobals->setGetArray([]);
        $superglobals->setPostArray(['location' => $locations]);

        $response = new RedirectResponse();
        $response->withInput();

        $this->assertSame($locations, old('location'));
    }

    public function testReallyWritable(): void
    {
        // cannot test fully on *nix
        $this->assertTrue(is_really_writable(WRITEPATH));
    }

    public function testSlashItem(): void
    {
        $this->assertSame('en/', slash_item('defaultLocale')); // en
        $this->assertSame('', slash_item('negotiateLocale')); // false
    }

    public function testSlashItemOnInexistentItem(): void
    {
        $this->assertNull(slash_item('foo'));
        $this->assertNull(slash_item('bar'));
        $this->assertNull(slash_item('cookieDomains'));
        $this->assertNull(slash_item('indices'));
    }

    public function testSlashItemThrowsErrorOnNonStringableItem(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Cannot convert "' . App::class . '::$supportedLocales" of type "array" to type "string".');

        slash_item('supportedLocales');
    }

    protected function injectSessionMock(): void
    {
        $sessionConfig = new SessionConfig();

        $defaults = [
            'driver'            => FileHandler::class,
            'cookieName'        => 'ci_session',
            'expiration'        => 7200,
            'savePath'          => '',
            'matchIP'           => false,
            'timeToUpdate'      => 300,
            'regenerateDestroy' => false,
        ];

        foreach ($defaults as $key => $config) {
            $sessionConfig->{$key} = $config;
        }

        $cookie = new Cookie();

        foreach ([
            'prefix'   => '',
            'domain'   => '',
            'path'     => '/',
            'secure'   => false,
            'samesite' => 'Lax',
        ] as $key => $value) {
            $cookie->{$key} = $value;
        }
        Factories::injectMock('config', 'Cookie', $cookie);

        $session = new MockSession(new FileHandler($sessionConfig, '127.0.0.1'), $sessionConfig);
        $session->setLogger(new TestLogger(new Logger()));
        BaseService::injectMock('session', $session);
    }

    // Make sure cookies are set by RedirectResponse this way
    // See https://github.com/codeigniter4/CodeIgniter4/issues/1393
    public function testRedirectResponseCookies1(): void
    {
        $loginTime = time();

        $routes = service('routes');
        $routes->add('user/login', 'Auth::verify', ['as' => 'login']);

        $answer1 = redirect()->route('login')
            ->setCookie('foo', 'onething', YEAR)
            ->setCookie('login_time', (string) $loginTime, YEAR);

        $this->assertTrue($answer1->hasCookie('foo', 'onething'));
        $this->assertTrue($answer1->hasCookie('login_time'));
    }

    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    #[WithoutErrorHandler]
    public function testTrace(): void
    {
        ob_start();
        trace();
        $content = ob_get_clean();

        $this->assertStringContainsString('Debug Backtrace', (string) $content);
    }

    public function testViewNotSaveData(): void
    {
        $data = [
            'testString' => 'bar',
            'bar'        => 'baz',
        ];
        $this->assertStringContainsString('<h1>bar</h1>', view('\Tests\Support\View\Views\simples', $data, ['saveData' => false]));
        $this->assertStringContainsString('<h1>is_not</h1>', view('\Tests\Support\View\Views\simples'));
    }

    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    #[WithoutErrorHandler]
    public function testForceHttpsNullRequestAndResponse(): void
    {
        $this->assertNull(service('response')->header('Location'));

        service('response')->setCookie('force', 'cookie');
        service('response')->setHeader('Force', 'header');
        service('response')->setBody('default body');

        try {
            force_https();
        } catch (Exception $e) {
            $this->assertInstanceOf(RedirectException::class, $e);
            $this->assertSame(
                'https://example.com/index.php/',
                $e->getResponse()->header('Location')->getValue(),
            );
            $this->assertFalse($e->getResponse()->hasCookie('force'));
            $this->assertSame('header', $e->getResponse()->getHeaderLine('Force'));
            $this->assertSame('', $e->getResponse()->getBody());
            $this->assertSame(307, $e->getResponse()->getStatusCode());
        }

        $this->expectException(RedirectException::class);
        force_https();
    }

    public function testForceHttpsSkipsRedirectOnCliOutsideTestingEnvironment(): void
    {
        Services::injectMock('environment', new EnvironmentDetector('production'));

        force_https();

        $this->assertNull(service('response')->header('Location'));
    }

    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    #[WithoutErrorHandler]
    public function testForceHttpsRegeneratesActiveSessionOutsideTestingEnvironment(): void
    {
        session_start();
        is_cli(false);
        Services::injectMock('environment', new EnvironmentDetector('production'));

        $session = $this->createMock(Session::class);
        $session->expects($this->once())->method('regenerate');
        Services::injectMock('session', $session);

        $this->expectException(RedirectException::class);

        force_https();
    }

    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    #[WithoutErrorHandler]
    public function testOldLoadsSessionOutsideTestingEnvironment(): void
    {
        Services::resetSingle('session');
        Services::injectMock('environment', new EnvironmentDetector('production'));

        $this->assertNull(old('foo'));
        $this->assertLogged('debug', 'Session: Initialization under CLI aborted.');
    }

    public function testForceHttpsWithBaseUrlSubFolder(): void
    {
        $config          = config(App::class);
        $config->baseURL = 'https://example.jp/codeIgniter/';
        $uri             = new SiteURI($config, 'en/home?foo=bar');
        $request         = new IncomingRequest($config, $uri, '', new UserAgent());
        Services::injectMock('request', $request);

        try {
            force_https();
        } catch (Exception $e) {
            $this->assertInstanceOf(RedirectException::class, $e);
            $this->assertSame(
                'https://example.jp/codeIgniter/index.php/en/home?foo=bar',
                $e->getResponse()->header('Location')->getValue(),
            );
        }
    }

    #[DataProvider('provideCleanPathActuallyCleaningThePaths')]
    public function testCleanPathActuallyCleaningThePaths(string $input, string $expected): void
    {
        $this->assertSame($expected, clean_path($input));
    }

    /**
     * @return iterable<int, array{string, string}>
     */
    public static function provideCleanPathActuallyCleaningThePaths(): iterable
    {
        $ds = DIRECTORY_SEPARATOR;

        return [
            [
                ROOTPATH . 'spark',
                'ROOTPATH' . $ds . 'spark',
            ],
            [
                APPPATH . 'Config' . $ds . 'App.php',
                'APPPATH' . $ds . 'Config' . $ds . 'App.php',
            ],
            [
                SYSTEMPATH . 'CodeIgniter.php',
                'SYSTEMPATH' . $ds . 'CodeIgniter.php',
            ],
            [
                VENDORPATH . 'autoload.php',
                'VENDORPATH' . $ds . 'autoload.php',
            ],
            [
                FCPATH . 'index.php',
                'FCPATH' . $ds . 'index.php',
            ],
        ];
    }

    public function testIsCli(): void
    {
        $this->assertTrue(is_cli());
    }

    public function testDWithCSP(): void
    {
        $this->resetServices();

        /** @var App $config */
        $config             = config('App');
        $config->CSPEnabled = true;

        // Initialize Kint
        service('autoloader')->initializeKint(CI_DEBUG);

        $cliDetection        = Kint::$cli_detection;
        Kint::$cli_detection = false;

        $this->expectOutputRegex('/<script class="kint-rich-script" nonce="[a-zA-Z0-9+\/-_]+[=]{0,2}">/u');
        d('string');

        // Restore settings
        Kint::$cli_detection = $cliDetection;
    }

    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    #[WithoutErrorHandler]
    public function testTraceWithCSP(): void
    {
        $this->resetServices();

        /** @var App $config */
        $config             = config('App');
        $config->CSPEnabled = true;

        // Initialize Kint
        service('autoloader')->initializeKint(CI_DEBUG);

        Kint::$cli_detection = false;

        $this->expectOutputRegex('/<style class="kint-rich-style" nonce="[a-zA-Z0-9+\/-_]+[=]{0,2}">/u');
        trace();
    }

    public function testCspStyleNonce(): void
    {
        $config             = config('App');
        $config->CSPEnabled = true;

        $this->assertStringStartsWith('nonce="', csp_style_nonce());
    }

    public function testCspScriptNonce(): void
    {
        $config             = config('App');
        $config->CSPEnabled = true;

        $this->assertStringStartsWith('nonce="', csp_script_nonce());
    }

    public function testLangOnCLI(): void
    {
        Services::createRequest(new App(), true);

        $message = lang('CLI.generator.fileCreate', ['TestController.php']);

        $this->assertSame('File created: TestController.php', $message);

        $this->resetServices();
    }

    public function testIsWindows(): void
    {
        $this->assertSame(str_contains(php_uname(), 'Windows'), is_windows());
        $this->assertSame(defined('PHP_WINDOWS_VERSION_MAJOR'), is_windows());
    }

    public function testIsWindowsUsingMock(): void
    {
        is_windows(true);
        $this->assertTrue(is_windows());
        $this->assertNotFalse(is_windows());

        is_windows(false);
        $this->assertFalse(is_windows());
        $this->assertNotTrue(is_windows());

        is_windows(null);
        $this->assertSame(str_contains(php_uname(), 'Windows'), is_windows());
        $this->assertSame(defined('PHP_WINDOWS_VERSION_MAJOR'), is_windows());
    }

    public function testRenderBacktrace(): void
    {
        $trace = [
            ['file' => ROOTPATH . 'caller.php', 'line' => 20, 'class' => 'Connection', 'type' => '->', 'function' => 'query'],
            ['file' => ROOTPATH . 'entry.php', 'line' => 30, 'function' => 'caller', 'args' => [42]],
        ];

        $this->assertSame([
            ' 1 Connection()->query() [internal function]',
            ' 2 caller(42) in caller.php (line 20)',
            ' 3 {main}() in entry.php (line 30)',
        ], explode("\n", render_backtrace($trace)));
        $this->assertStringStartsWith(
            " 1 Connection()->query() in connection.php (line 10)\n",
            render_backtrace($trace, ROOTPATH . 'connection.php', 10),
        );
    }

    public function testRenderBacktraceRedactsArgumentsUsingTheSharedExceptionConfig(): void
    {
        $config = config(ExceptionsConfig::class);
        $saved  = $config->sensitiveDataInTrace;

        $config->sensitiveDataInTrace = ['needle'];

        try {
            $trace = [['function' => 'str_contains', 'args' => ['visible', 'redacted']]];

            $this->assertStringContainsString("str_contains('visible', [redacted])", render_backtrace($trace));
        } finally {
            $config->sensitiveDataInTrace = $saved;
        }
    }

    public function testContext(): void
    {
        service('context')->set('foo', 'bar');

        $this->assertSame('bar', context()->get('foo'));
    }
}
