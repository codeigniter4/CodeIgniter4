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

namespace CodeIgniter\Router;

use Closure;
use CodeIgniter\Autoloader\FileLocatorInterface;
use CodeIgniter\Config\Factories;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\Exceptions\BadRequestException;
use CodeIgniter\HTTP\Exceptions\RedirectException;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\Method;
use CodeIgniter\HTTP\SiteURI;
use CodeIgniter\Router\Attributes\Filter;
use CodeIgniter\Router\Exceptions\RouterException;
use CodeIgniter\Test\CIUnitTestCase;
use Config\App;
use Config\Feature;
use Config\Modules;
use Config\Routing;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Psr\Log\LoggerInterface;
use Tests\Support\Controllers\Hello;
use Tests\Support\Controllers\Newautorouting;
use Tests\Support\Filters\CustomFilter;
use Tests\Support\Router\Controllers\CallableController;
use Tests\Support\Router\Controllers\InvalidAttributeController;

/**
 * @internal
 */
#[Group('Others')]
final class RouterTest extends CIUnitTestCase
{
    private RouteCollection $collection;
    private IncomingRequest $request;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->disableAutoRoutesImproved();
        $this->createRouteCollection();

        $this->request = service('request')->withMethod(Method::GET);
    }

    private function disableAutoRoutesImproved(): void
    {
        $featureConfig                     = config(Feature::class);
        $featureConfig->autoRoutesImproved = false;
    }

    private function createRouteCollection(?Routing $routingConfig = null): void
    {
        $moduleConfig          = new Modules();
        $moduleConfig->enabled = false;

        $routingConfig ??= new Routing();
        $routingConfig->defaultNamespace = '\\';

        $this->collection = new RouteCollection(service('locator'), $moduleConfig, $routingConfig);

        $routes = [
            '/'                                               => 'Home::index',
            'users'                                           => 'Users::index',
            'user-setting/show-list'                          => 'User_setting::show_list',
            'user-setting/(:segment)'                         => 'User_setting::detail/$1',
            'posts'                                           => 'Blog::posts',
            'pages'                                           => 'App\Pages::list_all',
            'posts/(:num)'                                    => 'Blog::show/$1',
            'posts/(:num)/edit'                               => 'Blog::edit/$1',
            'books/(:num)/(:alpha)/(:num)'                    => 'Blog::show/$3/$1',
            'closure/(:num)/(:alpha)'                         => static fn ($num, $str): string => $num . '-' . $str,
            'closure-dash/(:num)/(:alpha)'                    => static fn ($num, $str): string => $num . '-' . $str,
            '{locale}/pages'                                  => 'App\Pages::list_all',
            'test/(:any)/lang/{locale}'                       => 'App\Pages::list_all',
            'admin/admins'                                    => 'App\Admin\Admins::list_all',
            'admin/admins/edit/(:any)'                        => 'App/Admin/Admins::edit_show/$1',
            '/some/slash'                                     => 'App\Slash::index',
            'objects/(:segment)/sort/(:segment)/([A-Z]{3,7})' => 'AdminList::objectsSortCreate/$1/$2/$3',
            '(:segment)/(:segment)/(:segment)'                => '$2::$3/$1',
        ];
        $this->collection->map($routes);
    }

    public function testEmptyURIMatchesRoot(): void
    {
        $router = new Router($this->collection, $this->request);

        $router->handle('');

        $this->assertSame('\Home', $router->controllerName());
        $this->assertSame('index', $router->methodName());
    }

    public function testZeroAsURIPath(): void
    {
        $router = new Router($this->collection, $this->request);

        $this->expectException(PageNotFoundException::class);

        $router->handle('0');
    }

    #[DataProvider('provideAutoRoutesImprovedProtectsDefinedControllers')]
    public function testAutoRoutesImprovedProtectsDefinedControllers(string $registrationMethod): void
    {
        config(Feature::class)->autoRoutesImproved = true;

        $this->collection->resetRoutes();
        $this->collection->setAutoRoute(true);
        $this->collection->setDefaultNamespace('Tests\Support\Controllers');

        $handler = '\\' . Newautorouting::class . '::getIndex';
        $options = ['filter' => 'auth'];

        if ($registrationMethod === 'map') {
            $this->collection->map(['backoffice' => $handler], $options);
        } else {
            $this->collection->{$registrationMethod}('backoffice', $handler, $options);
        }

        $router = new Router($this->collection, $this->request);

        $this->assertSame('\\' . Newautorouting::class, $router->handle('backoffice'));
        $this->assertSame('getIndex', $router->methodName());
        $this->assertSame(['auth'], $router->getFilters());

        $this->expectException(PageNotFoundException::class);
        $this->expectExceptionMessage(
            'Cannot access the controller in Defined Routes. Controller: \\' . Newautorouting::class,
        );

        $router->handle('newautorouting');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideAutoRoutesImprovedProtectsDefinedControllers(): iterable
    {
        yield 'get' => ['get'];

        yield 'add' => ['add'];

        yield 'map' => ['map'];
    }

    /**
     * @param Closure(): mixed $handler
     * @param class-string     $controller
     */
    #[DataProvider('provideAutoRoutesImprovedProtectsNamedClosures')]
    public function testAutoRoutesImprovedProtectsNamedClosures(Closure $handler, string $controller, string $uri): void
    {
        config(Feature::class)->autoRoutesImproved = true;
        $this->collection->resetRoutes();
        $this->collection->setAutoRoute(true);
        $this->collection->setDefaultNamespace(substr($controller, 0, strrpos($controller, '\\')));
        $this->collection->get('backoffice', $handler, ['filter' => 'auth']);

        $router = new Router($this->collection, $this->request);
        $this->assertSame($handler, $router->handle('backoffice'));
        $this->assertSame(['auth'], $router->getFilters());
        $this->expectException(PageNotFoundException::class);
        $this->expectExceptionMessage('Cannot access the controller in Defined Routes.');

        $router->handle($uri);
    }

    /**
     * @return iterable<string, array{Closure(): mixed, class-string, string}>
     */
    public static function provideAutoRoutesImprovedProtectsNamedClosures(): iterable
    {
        yield 'first class method' => [(new Newautorouting())->getIndex(...), Newautorouting::class, 'newautorouting'];

        yield 'from callable' => [Closure::fromCallable([new Newautorouting(), 'getIndex']), Newautorouting::class, 'newautorouting'];

        yield 'static method' => [CallableController::getIndex(...), CallableController::class, 'callable-controller'];
    }

    public function testAutoRoutesImprovedProtectsDeclaredClassAlias(): void
    {
        config(Feature::class)->autoRoutesImproved = true;
        class_alias(Newautorouting::class, 'Tests\Support\Controllers\DeclaredRoutingAlias');
        $this->collection->resetRoutes();
        $this->collection->setAutoRoute(true);
        $this->collection->setDefaultNamespace('Tests\Support\Controllers');
        $this->collection->get('backoffice', '\Tests\Support\Controllers\DeclaredRoutingAlias::getIndex', ['filter' => 'auth']);

        $router = new Router($this->collection, $this->request);
        $this->assertSame(['auth'], $this->collection->getFiltersForRoute('backoffice'));
        $this->expectException(PageNotFoundException::class);
        $this->expectExceptionMessage('Cannot access the controller in Defined Routes.');

        $router->handle('newautorouting');
    }

    public function testAutoRoutesImprovedProtectsAliasLoadedAfterRouterConstruction(): void
    {
        config(Feature::class)->autoRoutesImproved = true;
        $this->collection->resetRoutes();
        $this->collection->setAutoRoute(true);
        $this->collection->setDefaultNamespace('Tests\Support\Controllers');
        $this->collection->get('backoffice', '\Tests\Support\Controllers\LateRoutingAlias::getIndex', ['filter' => 'auth']);
        $router = new Router($this->collection, $this->request);
        class_alias(Newautorouting::class, 'Tests\Support\Controllers\LateRoutingAlias');
        $this->expectException(PageNotFoundException::class);

        $router->handle('newautorouting');
    }

    public function testAutoRoutesImprovedProtectsAutoRoutedClassAlias(): void
    {
        config(Feature::class)->autoRoutesImproved      = true;
        config(Routing::class)->translateUriToCamelCase = false;
        class_alias(Newautorouting::class, 'Tests\Support\Controllers\AutoRoutingAlias');
        $this->collection->resetRoutes();
        $this->collection->setAutoRoute(true);
        $this->collection->setDefaultNamespace('Tests\Support\Controllers');
        $this->collection->get('backoffice', '\\' . Newautorouting::class . '::getIndex', ['filter' => 'auth']);
        $router = new Router($this->collection, $this->request);
        $this->expectException(PageNotFoundException::class);

        $router->handle('autoRoutingAlias');
    }

    public function testAutoRoutesImprovedProtectsControllersAddedAfterRouting(): void
    {
        config(Feature::class)->autoRoutesImproved = true;
        $this->collection->resetRoutes();
        $this->collection->setAutoRoute(true);
        $this->collection->setDefaultNamespace('Tests\Support\Controllers');
        $router = new Router($this->collection, $this->request);
        $this->assertSame('\\' . Newautorouting::class, $router->handle('newautorouting'));

        $this->collection->get('backoffice', '\\' . Newautorouting::class . '::getIndex', ['filter' => 'auth']);
        $this->expectException(PageNotFoundException::class);

        $router->handle('newautorouting');
    }

    public function testAutoRoutesImprovedUsesRoutesAfterReset(): void
    {
        config(Feature::class)->autoRoutesImproved = true;
        $this->collection->resetRoutes();
        $this->collection->setAutoRoute(true);
        $this->collection->setDefaultNamespace('Tests\Support\Controllers');
        $this->collection->get('backoffice', '\\' . Newautorouting::class . '::getIndex', ['filter' => 'auth']);
        $router = new Router($this->collection, $this->request);

        $this->collection->resetRoutes();

        $this->assertSame('\\' . Newautorouting::class, $router->handle('newautorouting'));
        $this->assertSame([], $router->getFilters());
    }

    public function testAutoRoutesImprovedProtectsDiscoveredModuleControllers(): void
    {
        config(Feature::class)->autoRoutesImproved = true;
        $locator                                   = $this->createMock(FileLocatorInterface::class);
        $locator->expects($this->once())->method('search')->with('Config/Routes.php')
            ->willReturn([SUPPORTPATH . 'Router/Config/Routes.php']);
        $modules                   = new Modules();
        $modules->enabled          = true;
        $modules->aliases          = ['routes'];
        $routing                   = new Routing();
        $routing->autoRoute        = true;
        $routing->defaultNamespace = 'Tests\Support\Controllers';
        $collection                = new RouteCollection($locator, $modules, $routing);
        $router                    = new Router($collection, $this->request);

        $this->assertSame('\\' . Newautorouting::class, $router->handle('private-module'));
        $this->assertSame(['auth'], $router->getFilters());
        $this->expectException(PageNotFoundException::class);
        $this->expectExceptionMessage('Cannot access the controller in Defined Routes.');

        $router->handle('newautorouting');
    }

    public function testAutoRoutesImprovedPreservesCustomControllerProtection(): void
    {
        config(Feature::class)->autoRoutesImproved = true;
        $modules                                   = new Modules();
        $modules->enabled                          = false;
        $routing                                   = new Routing();
        $routing->autoRoute                        = true;
        $routing->defaultNamespace                 = 'Tests\Support\Controllers';
        $collection                                = new class (service('locator'), $modules, $routing) extends RouteCollection {
            public int $calls = 0;

            #[Override]
            public function getRegisteredControllers(?string $verb = '*'): array
            {
                $this->calls++;

                return [...parent::getRegisteredControllers($verb), '\\' . Newautorouting::class];
            }
        };

        $router = new Router($collection, $this->request);
        $this->assertSame(0, $collection->calls);
        $this->expectException(PageNotFoundException::class);
        $this->expectExceptionMessage('Cannot access the controller in Defined Routes.');

        try {
            $router->handle('newautorouting');
        } finally {
            $this->assertSame(1, $collection->calls);
        }
    }

    /**
     * @param array{hostname?: string, subdomain?: string} $options
     */
    #[DataProvider('provideAutoRoutesImprovedProtectsHostRestrictedControllers')]
    public function testAutoRoutesImprovedProtectsHostRestrictedControllers(string $registrationMethod, array $options, bool $hostMatches): void
    {
        config(Feature::class)->autoRoutesImproved = true;
        $server                                    = service('superglobals')->getServerArray();
        $this->request->setGlobal('server', array_replace($server, ['HTTP_HOST' => 'www.example.com']));

        try {
            $this->createRouteCollection();
            $this->collection->resetRoutes();
            $this->collection->setAutoRoute(true);
            $this->collection->setDefaultNamespace('Tests\Support\Controllers');

            $handler           = 'Newautorouting::getIndex';
            $options['filter'] = 'auth';

            if ($registrationMethod === 'map') {
                $this->collection->map(['newautorouting' => $handler], $options);
            } else {
                $this->collection->{$registrationMethod}('newautorouting', $handler, $options);
            }

            $router = new Router($this->collection, $this->request);

            if ($hostMatches) {
                $this->assertSame('\\' . Newautorouting::class, $router->handle('newautorouting'));
                $this->assertSame('getIndex', $router->methodName());
                $this->assertSame(['auth'], $router->getFilters());
            } else {
                $this->assertSame([], $this->collection->getRoutes(Method::GET));
            }

            $this->expectException(PageNotFoundException::class);
            $this->expectExceptionMessage(
                'Cannot access the controller in Defined Routes. Controller: \\' . Newautorouting::class,
            );

            $router->handle($hostMatches ? 'newautorouting/extra' : 'newautorouting');
        } finally {
            $this->request->setGlobal('server', $server);
        }
    }

    /**
     * @return iterable<string, array{string, array{hostname?: string, subdomain?: string}, bool}>
     */
    public static function provideAutoRoutesImprovedProtectsHostRestrictedControllers(): iterable
    {
        foreach (['get', 'add', 'map'] as $method) {
            yield $method . ' matching hostname' => [$method, ['hostname' => 'www.example.com'], true];

            yield $method . ' other hostname' => [$method, ['hostname' => 'admin.example.com'], false];

            yield $method . ' matching subdomain' => [$method, ['subdomain' => 'www'], true];

            yield $method . ' other subdomain' => [$method, ['subdomain' => 'admin'], false];
        }
    }

    public function testAutoRoutesImprovedAllowsControllersOutsideDefinedRoutes(): void
    {
        config(Feature::class)->autoRoutesImproved = true;

        $this->collection->resetRoutes();
        $this->collection->setAutoRoute(true);
        $this->collection->setDefaultNamespace('Tests\Support\Controllers');
        $this->collection->add('backoffice', '\\' . Hello::class . '::index', ['filter' => 'auth']);

        $router = new Router($this->collection, $this->request);

        $this->assertSame('\\' . Newautorouting::class, $router->handle('newautorouting'));
        $this->assertSame('getIndex', $router->methodName());
        $this->assertSame([], $router->getFilters());
    }

    public function testNotPermittedChars(): void
    {
        $router = new Router($this->collection, $this->request);

        $this->expectException(BadRequestException::class);
        $this->expectExceptionMessage('The URI you submitted has disallowed characters: "<a>"');

        $router->handle('test/%3Ca%3E');
    }

    public function testURIMapsToController(): void
    {
        $router = new Router($this->collection, $this->request);

        $router->handle('users');

        $this->assertSame('\Users', $router->controllerName());
        $this->assertSame('index', $router->methodName());
    }

    public function testURIWithTrailingSlashMapsToController(): void
    {
        $router = new Router($this->collection, $this->request);

        $router->handle('users/');

        $this->assertSame('\Users', $router->controllerName());
        $this->assertSame('index', $router->methodName());
    }

    public function testURIMapsToControllerAltMethod(): void
    {
        $router = new Router($this->collection, $this->request);

        $router->handle('posts');

        $this->assertSame('\Blog', $router->controllerName());
        $this->assertSame('posts', $router->methodName());
    }

    public function testURIMapsToNamespacedController(): void
    {
        $router = new Router($this->collection, $this->request);

        $router->handle('pages');

        $this->assertSame('\App\Pages', $router->controllerName());
        $this->assertSame('list_all', $router->methodName());
    }

    public function testURIMapsParamsToBackReferences(): void
    {
        $router = new Router($this->collection, $this->request);

        $router->handle('posts/123');

        $this->assertSame('show', $router->methodName());
        $this->assertSame(['123'], $router->params());
    }

    public function testURIMapsParamsToRearrangedBackReferences(): void
    {
        $router = new Router($this->collection, $this->request);

        $router->handle('posts/123/edit');

        $this->assertSame('edit', $router->methodName());
        $this->assertSame(['123'], $router->params());
    }

    public function testURIMapsParamsToBackReferencesWithUnused(): void
    {
        $router = new Router($this->collection, $this->request);

        $router->handle('books/123/sometitle/456');

        $this->assertSame('show', $router->methodName());
        $this->assertSame(['456', '123'], $router->params());
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/672
     */
    public function testURIMapsParamsWithMany(): void
    {
        $router = new Router($this->collection, $this->request);

        $router->handle('objects/123/sort/abc/FOO');

        $this->assertSame('objectsSortCreate', $router->methodName());
        $this->assertSame(['123', 'abc', 'FOO'], $router->params());
    }

    public function testURIWithTrailingSlashMapsParamsWithMany(): void
    {
        $router = new Router($this->collection, $this->request);

        $router->handle('objects/123/sort/abc/FOO/');

        $this->assertSame('objectsSortCreate', $router->methodName());
        $this->assertSame(['123', 'abc', 'FOO'], $router->params());
    }

    public function testClosures(): void
    {
        $router = new Router($this->collection, $this->request);

        $router->handle('closure/123/alpha');

        $closure = $router->controllerName();

        $actual = $closure(...$router->params());

        $this->assertIsCallable($router->controllerName());
        $this->assertSame('123-alpha', $actual);
    }

    public function testDoubleEncodedDotSegmentsRemainEncodedInRouteParameter(): void
    {
        $this->collection->get('download/(:any)', static fn (): string => 'download');

        $uri = new SiteURI(new App(), 'download/%252e%252e%252fprivate%252fmarker.txt');

        $router = new Router($this->collection, $this->request);
        $router->handle($uri->getRoutePath());

        $this->assertSame(['%2e%2e%2fprivate%2fmarker.txt'], $router->params());
    }

    public function testDoubleEncodedRouteNameDoesNotMatchProtectedRoute(): void
    {
        $this->collection->get('internal/stats', static fn (): string => 'private');
        $this->collection->setAutoRoute(false);

        $uri = new SiteURI(new App(), '%2569nternal/stats');

        $router = new Router($this->collection, $this->request);

        $this->expectException(PageNotFoundException::class);

        $router->handle($uri->getRoutePath());
    }

    public function testLiteralPercentSignBeforeHexDigitsRemainsInRouteParameter(): void
    {
        $this->collection->get('files/(:any)', static fn (): string => 'files');

        $uri = new SiteURI(new App(), 'files/a%25ab');

        $router = new Router($this->collection, $this->request);
        $router->handle($uri->getRoutePath());

        $this->assertSame(['a%ab'], $router->params());
    }

    public function testClosuresWithTranslateURIDashes(): void
    {
        $this->collection->setTranslateURIDashes(true);
        $router = new Router($this->collection, $this->request);

        $router->handle('closure-dash/123/alpha');
        $closure = $router->controllerName();

        $this->assertInstanceOf(Closure::class, $closure);

        $actual = $closure(...$router->params());

        $this->assertIsCallable($router->controllerName());
        $this->assertSame('123-alpha', $actual);
    }

    public function testAutoRouteFindsDefaultControllerAndMethod(): void
    {
        $this->collection->setAutoRoute(true);
        $this->collection->setDefaultController('Mycontroller');
        $this->collection->setDefaultMethod('getSomemethod');
        $router = new Router($this->collection, $this->request);

        copy(TESTPATH . '_support/_controller/Mycontroller.php', APPPATH . 'Controllers/Mycontroller.php');

        $router->autoRoute('/');

        unlink(APPPATH . 'Controllers/Mycontroller.php');

        $this->assertSame('Mycontroller', $router->controllerName());
        $this->assertSame('getSomemethod', $router->methodName());
    }

    public function testAutoRouteFindsControllerWithFileAndMethod(): void
    {
        $this->collection->setAutoRoute(true);
        $router = new Router($this->collection, $this->request);

        copy(TESTPATH . '_support/_controller/Mycontroller.php', APPPATH . 'Controllers/Mycontroller.php');

        $router->autoRoute('mycontroller/getSomemethod');

        unlink(APPPATH . 'Controllers/Mycontroller.php');

        $this->assertSame('Mycontroller', $router->controllerName());
        $this->assertSame('getSomemethod', $router->methodName());
    }

    public function testAutoRouteFindsControllerWithFile(): void
    {
        $this->collection->setAutoRoute(true);
        $router = new Router($this->collection, $this->request);

        copy(TESTPATH . '_support/_controller/Mycontroller.php', APPPATH . 'Controllers/Mycontroller.php');

        $router->autoRoute('mycontroller');

        unlink(APPPATH . 'Controllers/Mycontroller.php');

        $this->assertSame('Mycontroller', $router->controllerName());
        $this->assertSame('index', $router->methodName());
    }

    public function testAutoRouteFindsControllerWithSubfolder(): void
    {
        $this->collection->setAutoRoute(true);
        $router = new Router($this->collection, $this->request);

        mkdir(APPPATH . 'Controllers/Subfolder');

        copy(TESTPATH . '_support/_controller/Subfolder/Mycontroller.php', APPPATH . 'Controllers/Subfolder/Mycontroller.php');

        $router->autoRoute('subfolder/mycontroller/getSomemethod');

        unlink(APPPATH . 'Controllers/Subfolder/Mycontroller.php');

        rmdir(APPPATH . 'Controllers/Subfolder');

        $this->assertSame('Mycontroller', $router->controllerName());
        $this->assertSame('getSomemethod', $router->methodName());
    }

    public function testAutoRouteFindsDashedSubfolder(): void
    {
        $this->collection->setAutoRoute(true)->setTranslateURIDashes(true);
        $router = new Router($this->collection, $this->request);

        mkdir(APPPATH . 'Controllers/Dash_folder');
        copy(TESTPATH . '_support/_controller/Dash_folder/Mycontroller.php', APPPATH . 'Controllers/Dash_folder/Mycontroller.php');

        $router->autoRoute('dash-folder/mycontroller/somemethod');

        unlink(APPPATH . 'Controllers/Dash_folder/Mycontroller.php');
        rmdir(APPPATH . 'Controllers/Dash_folder');

        $this->assertSame('Dash_folder/', $router->directory());
        $this->assertSame('Mycontroller', $router->controllerName());
        $this->assertSame('somemethod', $router->methodName());
    }

    public function testAutoRouteFindsDashedController(): void
    {
        $this->collection->setAutoRoute(true)->setTranslateURIDashes(true);
        $router = new Router($this->collection, $this->request);

        mkdir(APPPATH . 'Controllers/Dash_folder');
        copy(TESTPATH . '_support/_controller/Dash_folder/Dash_controller.php', APPPATH . 'Controllers/Dash_folder/Dash_controller.php');

        $router->autoRoute('dash-folder/dash-controller/getSomemethod');

        unlink(APPPATH . 'Controllers/Dash_folder/Dash_controller.php');
        rmdir(APPPATH . 'Controllers/Dash_folder');

        $this->assertSame('Dash_folder/', $router->directory());
        $this->assertSame('Dash_controller', $router->controllerName());
        $this->assertSame('getSomemethod', $router->methodName());
    }

    public function testAutoRouteFindsDashedMethod(): void
    {
        $this->collection->setAutoRoute(true)->setTranslateURIDashes(true);
        $router = new Router($this->collection, $this->request);

        mkdir(APPPATH . 'Controllers/Dash_folder');
        copy(TESTPATH . '_support/_controller/Dash_folder/Dash_controller.php', APPPATH . 'Controllers/Dash_folder/Dash_controller.php');

        $router->autoRoute('dash-folder/dash-controller/getDash_method');

        unlink(APPPATH . 'Controllers/Dash_folder/Dash_controller.php');
        rmdir(APPPATH . 'Controllers/Dash_folder');

        $this->assertSame('Dash_folder/', $router->directory());
        $this->assertSame('Dash_controller', $router->controllerName());
        $this->assertSame('getDash_method', $router->methodName());
    }

    public function testAutoRouteFindsDefaultDashFolder(): void
    {
        $this->collection->setAutoRoute(true)->setTranslateURIDashes(true);
        $router = new Router($this->collection, $this->request);

        mkdir(APPPATH . 'Controllers/Dash_folder');
        copy(TESTPATH . '_support/_controller/Dash_folder/Home.php', APPPATH . 'Controllers/Dash_folder/Home.php');

        $router->autoRoute('dash-folder');

        unlink(APPPATH . 'Controllers/Dash_folder/Home.php');
        rmdir(APPPATH . 'Controllers/Dash_folder');

        $this->assertSame('Dash_folder/', $router->directory());
        $this->assertSame('Home', $router->controllerName());
        $this->assertSame('index', $router->methodName());
    }

    public function testAutoRouteFindsMByteDir(): void
    {
        $this->collection->setAutoRoute(true)->setTranslateURIDashes(true);
        $router = new Router($this->collection, $this->request);

        mkdir(APPPATH . 'Controllers/Φ');
        copy(TESTPATH . '_support/_controller/Φ/Home.php', APPPATH . 'Controllers/Φ/Home.php');

        $router->autoRoute('Φ');

        unlink(APPPATH . 'Controllers/Φ/Home.php');
        rmdir(APPPATH . 'Controllers/Φ');

        $this->assertSame('Φ/', $router->directory());
        $this->assertSame('Home', $router->controllerName());
        $this->assertSame('index', $router->methodName());
    }

    public function testAutoRouteFindsMByteController(): void
    {
        $this->collection->setAutoRoute(true)->setTranslateURIDashes(true);
        $router = new Router($this->collection, $this->request);

        copy(TESTPATH . '_support/_controller/Φ.php', APPPATH . 'Controllers/Φ.php');

        $router->autoRoute('Φ');

        unlink(APPPATH . 'Controllers/Φ.php');

        $this->assertSame('Φ', $router->controllerName());
        $this->assertSame('index', $router->methodName());
    }

    /**
     * With open_basedir set, PHP emits a warning for a path longer than
     * PHP_MAXPATHLEN, which must not surface as an ErrorException (500).
     */
    #[DataProvider('provideAutoRouteTreatsTooLongControllerPathAsNotFound')]
    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testAutoRouteTreatsTooLongControllerPathAsNotFound(string $uri): void
    {
        $this->collection->setAutoRoute(true);
        $router = new Router($this->collection, $this->request);

        ini_set('open_basedir', ROOTPATH . PATH_SEPARATOR . sys_get_temp_dir());

        $this->expectException(PageNotFoundException::class);

        $router->autoRoute($uri);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideAutoRouteTreatsTooLongControllerPathAsNotFound(): iterable
    {
        yield 'ascii' => [str_repeat('a', PHP_MAXPATHLEN)];

        yield 'multibyte' => [str_repeat('ё', intdiv(PHP_MAXPATHLEN, 2))];
    }

    public function testAutoRouteRejectsSingleDot(): void
    {
        $this->collection->setAutoRoute(true)->setTranslateURIDashes(true);
        $router = new Router($this->collection, $this->request);

        $this->expectException(PageNotFoundException::class);

        $router->autoRoute('.');
    }

    public function testAutoRouteRejectsDoubleDot(): void
    {
        $this->collection->setAutoRoute(true)->setTranslateURIDashes(true);
        $router = new Router($this->collection, $this->request);

        $this->expectException(PageNotFoundException::class);

        $router->autoRoute('..');
    }

    public function testAutoRouteRejectsMidDot(): void
    {
        $this->collection->setAutoRoute(true)->setTranslateURIDashes(true);
        $router = new Router($this->collection, $this->request);

        $this->expectException(PageNotFoundException::class);

        $router->autoRoute('Foo.bar');
    }

    public function testAutoRouteRejectsInitController(): void
    {
        $this->collection->setAutoRoute(true)->setTranslateURIDashes(true);
        $router = new Router($this->collection, $this->request);

        $this->expectException(PageNotFoundException::class);

        $router->autoRoute('home/initController');
    }

    public function testExceptionMessageWhenRouteNotFound(): void
    {
        $router = new Router($this->collection, $this->request);

        $this->expectException(PageNotFoundException::class);
        $this->expectExceptionMessage("Can't find a route for 'GET: url/not-exists'");

        $router->handle('url/not-exists');
    }

    public function testDetectsLocales(): void
    {
        $router = new Router($this->collection, $this->request);

        $router->handle('fr/pages');

        $this->assertTrue($router->hasLocale());
        $this->assertSame('fr', $router->getLocale());

        $router->handle('test/123/lang/bg');

        $this->assertTrue($router->hasLocale());
        $this->assertSame('bg', $router->getLocale());
    }

    public function testRouteResource(): void
    {
        $router = new Router($this->collection, $this->request);

        $router->handle('admin/admins');

        $this->assertSame('\App\Admin\Admins', $router->controllerName());
        $this->assertSame('list_all', $router->methodName());
    }

    public function testRouteWithSlashInControllerName(): void
    {
        $this->expectExceptionMessage(
            'The namespace delimiter is a backslash (\), not a slash (/). Route handler: "\App/Admin/Admins::edit_show/$1"',
        );

        $router = new Router($this->collection, $this->request);

        $router->handle('admin/admins/edit/1');
    }

    public function testRouteWithLeadingSlash(): void
    {
        $router = new Router($this->collection, $this->request);

        $router->handle('some/slash');

        $this->assertSame('\App\Slash', $router->controllerName());
        $this->assertSame('index', $router->methodName());
    }

    public function testRouteWithDynamicController(): void
    {
        $this->expectException(RouterException::class);
        $this->expectExceptionMessage('A dynamic controller is not allowed for security reasons. Route handler: "\$2::$3/$1"');

        $router = new Router($this->collection, $this->request);

        $router->handle('en/zoo/bar');
    }

    // options need to be declared separately, to not confuse PHPCBF
    public function testMatchedRouteOptions(): void
    {
        $optionsFoo = [
            'as'  => 'login',
            'foo' => 'baz',
        ];
        $this->collection->add('foo', static function (): void {
        }, $optionsFoo);
        $optionsBaz = [
            'as'  => 'admin',
            'foo' => 'bar',
        ];
        $this->collection->add('baz', static function (): void {
        }, $optionsBaz);

        $router = new Router($this->collection, $this->request);

        $router->handle('foo');

        $this->assertSame(['as' => 'login', 'foo' => 'baz'], $router->getMatchedRouteOptions());
    }

    public function testRouteWorksWithFilters(): void
    {
        $collection = $this->collection;

        $collection->group('foo', ['filter' => 'test'], static function ($routes): void {
            $routes->add('bar', 'TestController::foobar');
        });

        $router = new Router($collection, $this->request);

        $router->handle('foo/bar');

        $this->assertSame('\TestController', $router->controllerName());
        $this->assertSame('foobar', $router->methodName());
        $this->assertSame(['test'], $router->getFilters());
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/1247
     */
    public function testGroupedResourceRoutesWithFilters(): void
    {
        $group = [
            'api',
            [
                'namespace' => 'App\Controllers\Api',
                'filter'    => 'api-auth',
            ],
            static function (RouteCollection $routes): void {
                $routes->resource('posts', [
                    'controller' => 'PostController',
                ]);
            },
        ];

        // GET
        $this->collection->group(...$group);

        $router = new Router($this->collection, $this->request);

        $router->handle('api/posts');

        $this->assertSame('\App\Controllers\Api\PostController', $router->controllerName());
        $this->assertSame('index', $router->methodName());
        $this->assertSame(['api-auth'], $router->getFilters());

        $router->handle('api/posts/new');

        $this->assertSame('\App\Controllers\Api\PostController', $router->controllerName());
        $this->assertSame('new', $router->methodName());
        $this->assertSame(['api-auth'], $router->getFilters());

        $router->handle('api/posts/50');

        $this->assertSame('\App\Controllers\Api\PostController', $router->controllerName());
        $this->assertSame('show', $router->methodName());
        $this->assertSame(['api-auth'], $router->getFilters());

        $router->handle('api/posts/50/edit');

        $this->assertSame('\App\Controllers\Api\PostController', $router->controllerName());
        $this->assertSame('edit', $router->methodName());
        $this->assertSame(['api-auth'], $router->getFilters());

        // POST
        $this->collection->group(...$group);

        $router = new Router($this->collection, $this->request);
        $this->collection->setHTTPVerb(Method::POST);

        $router->handle('api/posts');

        $this->assertSame('\App\Controllers\Api\PostController', $router->controllerName());
        $this->assertSame('create', $router->methodName());
        $this->assertSame(['api-auth'], $router->getFilters());

        // PUT
        $this->collection->group(...$group);

        $router = new Router($this->collection, $this->request);
        $this->collection->setHTTPVerb(Method::PUT);

        $router->handle('api/posts/50');

        $this->assertSame('\App\Controllers\Api\PostController', $router->controllerName());
        $this->assertSame('update', $router->methodName());
        $this->assertSame(['api-auth'], $router->getFilters());

        // PATCH
        $this->collection->group(...$group);

        $router = new Router($this->collection, $this->request);
        $this->collection->setHTTPVerb(Method::PATCH);

        $router->handle('api/posts/50');

        $this->assertSame('\App\Controllers\Api\PostController', $router->controllerName());
        $this->assertSame('update', $router->methodName());
        $this->assertSame(['api-auth'], $router->getFilters());

        // DELETE
        $this->collection->group(...$group);

        $router = new Router($this->collection, $this->request);
        $this->collection->setHTTPVerb(Method::DELETE);

        $router->handle('api/posts/50');

        $this->assertSame('\App\Controllers\Api\PostController', $router->controllerName());
        $this->assertSame('delete', $router->methodName());
        $this->assertSame(['api-auth'], $router->getFilters());
    }

    public function testRouteWorksWithClassnameFilter(): void
    {
        $collection = $this->collection;

        $collection->add('foo', 'TestController::foo', ['filter' => CustomFilter::class]);
        $router = new Router($collection, $this->request);

        $router->handle('foo');

        $this->assertSame('\TestController', $router->controllerName());
        $this->assertSame('foo', $router->methodName());
        $this->assertSame([CustomFilter::class], $router->getFilters());

        $this->resetServices();
    }

    public function testRouteWorksWithMultipleFilters(): void
    {
        $collection = $this->collection;

        $collection->add('foo', 'TestController::foo', ['filter' => ['filter1', 'filter2:param']]);
        $router = new Router($collection, $this->request);

        $router->handle('foo');

        $this->assertSame('\TestController', $router->controllerName());
        $this->assertSame('foo', $router->methodName());
        $this->assertSame(['filter1', 'filter2:param'], $router->getFilters());
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/1240
     */
    public function testMatchesCorrectlyWithMixedVerbs(): void
    {
        $this->collection->setHTTPVerb(Method::GET);

        $this->collection->add('/', 'Home::index');
        $this->collection->get('news', 'News::index');
        $this->collection->get('news/(:segment)', 'News::view/$1');
        $this->collection->add('(:any)', 'Pages::view/$1');

        $router = new Router($this->collection, $this->request);

        $router->handle('/');
        $this->assertSame('\Home', $router->controllerName());
        $this->assertSame('index', $router->methodName());

        $router->handle('news');
        $this->assertSame('\News', $router->controllerName());
        $this->assertSame('index', $router->methodName());

        $router->handle('news/daily');
        $this->assertSame('\News', $router->controllerName());
        $this->assertSame('view', $router->methodName());

        $router->handle('about');
        $this->assertSame('\Pages', $router->controllerName());
        $this->assertSame('view', $router->methodName());
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/1354
     */
    public function testRouteOrder(): void
    {
        $this->collection->post('auth', 'Main::auth_post');
        $this->collection->add('auth', 'Main::index');

        $router = new Router($this->collection, $this->request);
        $this->collection->setHTTPVerb(Method::POST);

        $router->handle('auth');
        $this->assertSame('\Main', $router->controllerName());
        $this->assertSame('auth_post', $router->methodName());
    }

    public function testRoutePriorityOrder(): void
    {
        $this->collection->add('main', 'Main::index');
        $this->collection->add('(.*)', 'Main::wildcard', ['priority' => 1]);
        $this->collection->add('module', 'Module::index');

        $router = new Router($this->collection, $this->request);

        $this->collection->setHTTPVerb(Method::GET);

        $router->handle('module');
        $this->assertSame('\Main', $router->controllerName());
        $this->assertSame('wildcard', $router->methodName());

        $this->collection->setPrioritize();

        $router->handle('module');
        $this->assertSame('\Module', $router->controllerName());
        $this->assertSame('index', $router->methodName());
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/1564
     */
    public function testTranslateURIDashes(): void
    {
        $this->collection->setTranslateURIDashes(true);
        $router = new Router($this->collection, $this->request);

        $router->handle('user-setting/show-list');

        $this->assertSame('\User_setting', $router->controllerName());
        $this->assertSame('show_list', $router->methodName());
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/1564
     */
    public function testTranslateURIDashesForParams(): void
    {
        $this->collection->setTranslateURIDashes(true);
        $router = new Router($this->collection, $this->request);

        $router->handle('user-setting/2018-12-02');

        $this->assertSame('\User_setting', $router->controllerName());
        $this->assertSame('detail', $router->methodName());
        $this->assertSame(['2018-12-02'], $router->params());
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/1564
     */
    public function testTranslateURIDashesForAutoRoute(): void
    {
        $this->collection->setAutoRoute(true)->setTranslateURIDashes(true);
        $router = new Router($this->collection, $this->request);

        copy(TESTPATH . '_support/_controller/Admin_user.php', APPPATH . 'Controllers/Admin_user.php');

        $router->autoRoute('admin_user/show_list');

        unlink(APPPATH . 'Controllers/Admin_user.php');

        $this->assertSame('Admin_user', $router->controllerName());
        $this->assertSame('show_list', $router->methodName());
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/2032
     */
    public function testAutoRouteMatchesZeroParams(): void
    {
        $this->collection->setAutoRoute(true);
        $router = new Router($this->collection, $this->request);

        copy(TESTPATH . '_support/_controller/Mycontroller.php', APPPATH . 'Controllers/Mycontroller.php');

        $router->autoRoute('mycontroller/getSomemethod/0/abc');

        $this->assertSame('Mycontroller', $router->controllerName());
        $this->assertSame('getSomemethod', $router->methodName());

        unlink(APPPATH . 'Controllers/Mycontroller.php');

        $expected = [
            '0',
            'abc',
        ];
        $this->assertSame($expected, $router->params());
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/2965
     */
    public function testAutoRouteMethodEmpty(): void
    {
        $this->collection->setAutoRoute(true);
        $router = new Router($this->collection, $this->request);
        $this->collection->setAutoRoute(true);

        $router->handle('Home/');

        $this->assertSame('Home', $router->controllerName());
        $this->assertSame('index', $router->methodName());
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/3169
     */
    public function testRegularExpressionWithUnicode(): void
    {
        $config                    = config(App::class);
        $config->permittedURIChars = 'a-z 0-9~%.:_\-\x{0980}-\x{09ff}';

        $this->collection->get('news/([a-z0-9\x{0980}-\x{09ff}-]+)', 'News::view/$1');

        $router = new Router($this->collection, $this->request);

        $router->handle('news/a0%E0%A6%80%E0%A7%BF-');
        $this->assertSame('\News', $router->controllerName());
        $this->assertSame('view', $router->methodName());

        $expected = [
            'a0ঀ৿-',
        ];
        $this->assertSame($expected, $router->params());
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/3169
     */
    public function testRegularExpressionPlaceholderWithUnicode(): void
    {
        $config                    = config(App::class);
        $config->permittedURIChars = 'a-z 0-9~%.:_\-\x{0980}-\x{09ff}';

        $this->collection->addPlaceholder('custom', '[a-z0-9\x{0980}-\x{09ff}-]+');
        $this->collection->get('news/(:custom)', 'News::view/$1');

        $router = new Router($this->collection, $this->request);

        $router->handle('news/a0%E0%A6%80%E0%A7%BF-');
        $this->assertSame('\News', $router->controllerName());
        $this->assertSame('view', $router->methodName());

        $expected = [
            'a0ঀ৿-',
        ];
        $this->assertSame($expected, $router->params());
    }

    public function testAutoRouteDoesNotCarryDirectoryIntoNextRoute(): void
    {
        $this->collection->setAutoRoute(true);
        $router = new Router($this->collection, $this->request);

        mkdir(APPPATH . 'Controllers/Dash_folder');
        copy(TESTPATH . '_support/_controller/Dash_folder/Mycontroller.php', APPPATH . 'Controllers/Dash_folder/Mycontroller.php');
        copy(TESTPATH . '_support/_controller/Mycontroller.php', APPPATH . 'Controllers/Mycontroller.php');

        $router->autoRoute('Dash_folder/Mycontroller/getSomemethod');
        $firstDirectory = $router->directory();
        $router->autoRoute('Mycontroller/getSomemethod');

        unlink(APPPATH . 'Controllers/Dash_folder/Mycontroller.php');
        rmdir(APPPATH . 'Controllers/Dash_folder');
        unlink(APPPATH . 'Controllers/Mycontroller.php');

        $this->assertSame('Dash_folder/', $firstDirectory);
        $this->assertSame('', $router->directory());
    }

    public function testLowercaseRequestMethodMatchesUppercaseRoute(): void
    {
        $this->collection->post('submit', 'Home::submit');
        $router = new Router($this->collection, $this->request->withMethod('post'));

        $router->handle('submit');

        $this->assertSame('submit', $router->methodName());
        $this->assertSame(Method::POST, $this->collection->getHTTPVerb());
    }

    #[DataProvider('provideRedirectRoute')]
    public function testRedirectRoute(
        string $route,
        string $redirectFrom,
        string $redirectTo,
        string $url,
        string $expectedPath,
        string $alias,
        int $status = 302,
    ): void {
        $collection = clone $this->collection;
        $collection->resetRoutes();

        $collection->get($route, 'Controller::method', ['as' => $alias]);
        $collection->addRedirect($redirectFrom, $redirectTo, $status);

        $this->expectException(RedirectException::class);
        $this->expectExceptionMessage($expectedPath);
        $this->expectExceptionCode($status);

        $router = new Router($collection, $this->request);
        $router->handle($url);
    }

    /**
     * @return iterable<int, array{string, string, string, string, string, string, 6?: int}>
     */
    public static function provideRedirectRoute(): iterable
    {
        // [$route, $redirectFrom, $redirectTo, $url, $expectedPath, $alias, $status]
        return [
            ['posts', 'articles', 'posts', '/articles', 'posts', 'alias'],
            ['posts', 'articles', 'alias', '/articles', 'posts', 'alias'],
            ['post/(:num)', 'article/(:num)', 'post/$1', '/article/1', 'post/1', 'alias'],
            ['post/(:num)', 'article/(:num)', 'alias', '/article/1', 'post/1', 'alias'],
            ['post/(:num)/comment/(:any)', 'article/(:num)/(:any)', 'post/$1/comment/$2', '/article/1/2', 'post/1/comment/2', 'alias'],
            ['post/(:segment)/comment/(:any)', 'article/(:num)/(:any)', 'alias', '/article/1/2', 'post/1/comment/2', 'alias'],
            ['posts', '{locale}/articles', 'posts', '/en/articles', 'posts', 'alias'],
            ['{locale}/posts', '{locale}/articles', '{locale}/posts', '/en/articles', 'en/posts', 'alias'],
            ['{locale}/posts', '{locale}/articles', '{locale}/posts', '/en/articles', 'en/posts', 'alias', 301],
            ['{locale}/posts', '{locale}/articles', 'alias', '/en/articles', 'en/posts', 'alias'],
            ['{locale}/post/(:num)', '{locale}/article/(:num)', '{locale}/post/$1', '/en/article/1', 'en/post/1', 'alias'],
            ['{locale}/post/(:num)', '{locale}/article/(:num)', 'alias', '/en/article/1', 'en/post/1', 'alias'],
        ];
    }

    public function testRedirectRouteWithUnsupportedLocale(): void
    {
        $config                   = config(App::class);
        $config->supportedLocales = ['en'];

        $collection = clone $this->collection;
        $collection->resetRoutes();
        $collection->useSupportedLocalesOnly(true);

        $collection->get('{locale}/posts', 'Controller::method');
        $collection->addRedirect('{locale}/articles', '{locale}/posts');

        $this->expectException(PageNotFoundException::class);

        $router = new Router($collection, $this->request);
        $router->handle('/fr/articles');
    }

    public function testRoutePlaceholderAnyWithMultipleSegmentsParamFalse(): void
    {
        $this->createRouteCollection();
        $this->collection->get('product/(:any)', 'Catalog::productLookup/$1');
        $router = new Router($this->collection, $this->request);

        $router->handle('product/123/456');

        $this->assertSame('\Catalog', $router->controllerName());
        $this->assertSame('productLookup', $router->methodName());
        $this->assertSame(['123', '456'], $router->params());
    }

    public function testRoutePlaceholderAnyWithMultipleSegmentsParamTrue(): void
    {
        $routingConfig                           = new Routing();
        $routingConfig->multipleSegmentsOneParam = true;
        Factories::injectMock('config', Routing::class, $routingConfig);

        $this->createRouteCollection($routingConfig);
        $this->collection->get('product/(:any)', 'Catalog::productLookup/$1');
        $router = new Router($this->collection, $this->request);

        $router->handle('product/123/456');

        $this->assertSame('\Catalog', $router->controllerName());
        $this->assertSame('productLookup', $router->methodName());
        $this->assertSame(['123/456'], $router->params());
    }

    /**
     * @param list<string> $expectedParams
     */
    #[DataProvider('provideMultipleSegmentsParamTrueWithManyPlaceholders')]
    public function testMultipleSegmentsParamTrueWithManyPlaceholders(
        string $route,
        string $handler,
        string $uri,
        array $expectedParams,
    ): void {
        $routingConfig                           = new Routing();
        $routingConfig->multipleSegmentsOneParam = true;
        Factories::injectMock('config', Routing::class, $routingConfig);

        $this->createRouteCollection($routingConfig);
        $this->collection->get($route, $handler);
        $router = new Router($this->collection, $this->request);

        $router->handle($uri);

        $this->assertSame('\Catalog', $router->controllerName());
        $this->assertSame('lookup', $router->methodName());
        $this->assertSame($expectedParams, $router->params());
    }

    /**
     * @return iterable<string, array{string, string, string, list<string>}>
     */
    public static function provideMultipleSegmentsParamTrueWithManyPlaceholders(): iterable
    {
        $nineSegments = implode('/', array_fill(0, 9, '(:segment)'));
        $tenSegments  = implode('/', array_fill(0, 10, '(:segment)'));

        yield 'nine placeholders (boundary)' => [
            $nineSegments,
            'Catalog::lookup/$1/$2/$3/$4/$5/$6/$7/$8/$9',
            'a/b/c/d/e/f/g/h/i',
            ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i'],
        ];

        yield 'ten placeholders' => [
            $tenSegments,
            'Catalog::lookup/$1/$2/$3/$4/$5/$6/$7/$8/$9/$10',
            'a/b/c/d/e/f/g/h/i/j',
            ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i', 'j'],
        ];

        yield 'out-of-range reference resolves to empty string' => [
            $tenSegments,
            'Catalog::lookup/$1/$2/$3/$4/$5/$6/$7/$8/$9/$10/$11',
            'a/b/c/d/e/f/g/h/i/j',
            ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i', 'j', ''],
        ];

        yield 'single capture with out-of-range multi-digit reference' => [
            'product/(:segment)',
            'Catalog::lookup/$10',
            'product/foo',
            [''],
        ];

        yield 'reference $0 resolves to entire matched path' => [
            $nineSegments,
            'Catalog::lookup/$0/$1',
            'a/b/c/d/e/f/g/h/i',
            ['a/b/c/d/e/f/g/h/i', 'a'],
        ];
    }

    public function testLogsRouteAttributeInstantiationFailureWithContext(): void
    {
        $collection = clone $this->collection;
        $collection->resetRoutes();
        $collection->get(
            'invalid-attribute',
            InvalidAttributeController::class . '::invalidMultipleFilters',
        );

        $router = new Router($collection, $this->request);

        $router->handle('invalid-attribute');

        $this->assertSame(
            '\\' . InvalidAttributeController::class,
            $router->controllerName(),
        );
        $this->assertSame('invalidMultipleFilters', $router->methodName());
        $this->assertSame([], $router->getFilters());
        $this->assertLogContains('error', 'Failed to instantiate route attribute "' . Filter::class . '" on "\Tests\Support\Router\Controllers\InvalidAttributeController::invalidMultipleFilters()":');
        $this->assertLogContains('error', 'must be of type string');
    }

    public function testLogsRouteAttributeInstantiationFailureThroughInjectedLogger(): void
    {
        $collection = clone $this->collection;
        $collection->resetRoutes();
        $collection->get(
            'invalid-attribute',
            InvalidAttributeController::class . '::invalidMultipleFilters',
        );

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->atLeastOnce())->method('error');

        $router = new Router($collection, $this->request, $logger);

        $router->handle('invalid-attribute');
    }
}
