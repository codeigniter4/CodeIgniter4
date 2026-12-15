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

use App\Controllers\Home;
use App\Controllers\Product;
use Closure;
use CodeIgniter\Config\Services;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\InvalidArgumentException;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\Method;
use CodeIgniter\Superglobals;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Feature;
use Config\Modules;
use Config\Routing;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\Controllers\Hello;
use Tests\Support\Router\Controllers\CallableController;
use Tests\Support\Router\RouteCollectionSubclass;

/**
 * @internal
 */
#[Group('Others')]
final class RouteCollectionTest extends CIUnitTestCase
{
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->resetServices(true);
        $this->resetFactories();

        Services::injectMock('superglobals', new Superglobals());
    }

    /**
     * @param array<non-empty-string, list<non-empty-string>|non-empty-string> $config
     * @param array<array-key, mixed>                                          $files
     */
    protected function getCollector(array $config = [], array $files = [], ?Modules $moduleConfig = null): RouteCollection
    {
        $defaults = [
            'Config' => APPPATH . 'Config',
            'App'    => APPPATH,
        ];
        $config = array_merge($config, $defaults);

        service('autoloader')->addNamespace($config);

        $loader = service('locator');

        if (! $moduleConfig instanceof Modules) {
            $moduleConfig          = new Modules();
            $moduleConfig->enabled = false;
        }

        $routerConfig                   = new Routing();
        $routerConfig->defaultNamespace = '\\';

        return (new RouteCollection($loader, $moduleConfig, $routerConfig))->setHTTPVerb(Method::GET);
    }

    public function testBasicAdd(): void
    {
        $routes = $this->getCollector();

        $routes->add('home', '\my\controller');

        $expects = [
            'home' => '\my\controller',
        ];

        $routes = $routes->getRoutes();

        $this->assertSame($expects, $routes);
    }

    public function testSetHTTPVerbRejectsLowercaseMethod(): void
    {
        $routes = $this->getCollector();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('HTTP method names must be uppercase, "post" given.');

        $routes->setHTTPVerb('post');
    }

    #[DataProvider('provideMatchRejectsNonUppercaseMethod')]
    public function testMatchRejectsNonUppercaseMethod(string $verb): void
    {
        $routes = $this->getCollector();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(sprintf('HTTP method names must be uppercase, "%s" given.', $verb));

        $routes->match([$verb], 'home', '\my\controller');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideMatchRejectsNonUppercaseMethod(): iterable
    {
        yield 'lowercase' => ['post'];

        yield 'mixed case' => ['Post'];
    }

    public function testBasicAddCallable(): void
    {
        $routes = $this->getCollector();

        $routes->add('home', [Hello::class, 'index']);

        $routes  = $routes->getRoutes();
        $expects = [
            'home' => '\Tests\Support\Controllers\Hello::index',
        ];
        $this->assertSame($expects, $routes);
    }

    public function testBasicAddCallableWithParamsString(): void
    {
        $routes = $this->getCollector();

        $routes->add('product/(:num)/(:num)', [[Hello::class, 'index'], '$2/$1']);

        $routes  = $routes->getRoutes();
        $expects = [
            'product/([0-9]+)/([0-9]+)' => '\Tests\Support\Controllers\Hello::index/$2/$1',
        ];
        $this->assertSame($expects, $routes);
    }

    public function testBasicAddCallableWithParamsWithoutString(): void
    {
        $routes = $this->getCollector();

        $routes->add('product/(:num)/(:num)', [Hello::class, 'index']);

        $routes  = $routes->getRoutes();
        $expects = [
            'product/([0-9]+)/([0-9]+)' => '\Tests\Support\Controllers\Hello::index/$1/$2',
        ];
        $this->assertSame($expects, $routes);
    }

    public function testAddPrefixesDefaultNamespaceWhenNoneExist(): void
    {
        $routes = $this->getCollector();

        $routes->add('home', 'controller');

        $expects = [
            'home' => '\controller',
        ];

        $routes = $routes->getRoutes();

        $this->assertSame($expects, $routes);
    }

    public function testAddIgnoresDefaultNamespaceWhenExists(): void
    {
        $routes = $this->getCollector();

        $routes->add('home', 'my\controller');

        $expects = [
            'home' => '\my\controller',
        ];

        $routes = $routes->getRoutes();

        $this->assertSame($expects, $routes);
    }

    public function testAddWorksWithCurrentHTTPMethods(): void
    {
        service('request')->setMethod(Method::GET);

        $routes = $this->getCollector();

        $routes->match(['GET'], 'home', 'controller');

        $expects = [
            'home' => '\controller',
        ];

        $routes = $routes->getRoutes();

        $this->assertSame($expects, $routes);
    }

    public function testAddWithLeadingSlash(): void
    {
        $routes = $this->getCollector();

        $routes->add('/home', 'controller');

        $expects = [
            'home' => '\controller',
        ];

        $routes = $routes->getRoutes();

        $this->assertSame($expects, $routes);
    }

    public function testMatchIgnoresInvalidHTTPMethods(): void
    {
        service('request')->setMethod(Method::GET);

        $routes = $this->getCollector();

        $routes->match(['PUT'], 'home', 'controller');

        $routes = $routes->getRoutes();

        $this->assertSame([], $routes);
    }

    public function testAddWorksWithArrayOfHTTPMethods(): void
    {
        service('request')->setMethod(Method::POST);

        $routes = $this->getCollector();

        $routes->add('home', 'controller');

        $expects = [
            'home' => '\controller',
        ];

        $routes = $routes->getRoutes();

        $this->assertSame($expects, $routes);
    }

    public function testAddReplacesDefaultPlaceholders(): void
    {
        $routes = $this->getCollector();

        $routes->add('home/(:any)', 'controller');

        $expects = [
            'home/(.*)' => '\controller',
        ];

        $routes = $routes->getRoutes();

        $this->assertSame($expects, $routes);
    }

    public function testAddReplacesCustomPlaceholders(): void
    {
        $routes = $this->getCollector();
        $routes->addPlaceholder('smiley', ':-)');

        $routes->add('home/(:smiley)', 'controller');

        $expects = [
            'home/(:-))' => '\controller',
        ];

        $routes = $routes->getRoutes();

        $this->assertSame($expects, $routes);
    }

    public function testAddWithoutPlaceholdersKeepsExactKey(): void
    {
        $routes = $this->getCollector();

        $routes->add('users/profile-edit', 'controller');
        $routes->add('products/([a-z]+)/(\d+)', 'controller');

        $expects = [
            'users/profile-edit'      => '\controller',
            'products/([a-z]+)/(\d+)' => '\controller',
        ];

        $this->assertSame($expects, $routes->getRoutes());
    }

    public function testAddReplacesCustomNonCapturingPlaceholderMixedWithDefaults(): void
    {
        $routes = $this->getCollector();
        $routes->addPlaceholder('slug', '(?:[a-z]+-)*[a-z]+');

        $routes->add('blog/(:num)/(:slug)/(:segment)', 'controller');

        $expects = [
            'blog/([0-9]+)/((?:[a-z]+-)*[a-z]+)/([^/]+)' => '\controller',
        ];

        $this->assertSame($expects, $routes->getRoutes());
    }

    public function testAddReplacesPlaceholdersCaseInsensitivelyWithoutParentheses(): void
    {
        $routes = $this->getCollector();

        $routes->add('users/(:NUM)', 'controller');
        $routes->add('posts/:segment', 'controller');

        $expects = [
            'users/([0-9]+)' => '\controller',
            'posts/[^/]+'    => '\controller',
        ];

        $this->assertSame($expects, $routes->getRoutes());
    }

    public function testAddRecognizesCustomNamespaces(): void
    {
        $routes = $this->getCollector();
        $routes->setDefaultNamespace('\CodeIgniter');

        $routes->add('home', 'Controller');

        $expects = [
            'home' => '\\' . Controller::class,
        ];

        $routes = $routes->getRoutes();

        $this->assertSame($expects, $routes);
    }

    public function testSetDefaultControllerStoresIt(): void
    {
        $routes = $this->getCollector();
        $routes->setDefaultController('godzilla');

        $this->assertSame('godzilla', $routes->getDefaultController());
    }

    public function testSetDefaultControllerPreservesSpecialCharacters(): void
    {
        $routes = $this->getCollector();
        $routes->setDefaultController('Foo&Bar');

        $this->assertSame('Foo&Bar', $routes->getDefaultController());
    }

    public function testSetDefaultMethodStoresIt(): void
    {
        $routes = $this->getCollector();
        $routes->setDefaultMethod('biggerBox');

        $this->assertSame('biggerBox', $routes->getDefaultMethod());
    }

    public function testSetDefaultMethodPreservesSpecialCharacters(): void
    {
        $routes = $this->getCollector();
        $routes->setDefaultMethod('get&set');

        $this->assertSame('get&set', $routes->getDefaultMethod());
    }

    public function testSetDefaultNamespacePreservesSpecialCharacters(): void
    {
        $routes = $this->getCollector();
        $routes->setDefaultNamespace('App\Controllers&Services');

        $this->assertSame('App\Controllers&Services\\', $routes->getDefaultNamespace());
    }

    public function testTranslateURIDashesWorks(): void
    {
        $routes = $this->getCollector();
        $routes->setTranslateURIDashes(true);

        $this->assertTrue($routes->shouldTranslateURIDashes());
    }

    public function testAutoRouteStoresIt(): void
    {
        $routes = $this->getCollector();
        $routes->setAutoRoute(true);

        $this->assertTrue($routes->shouldAutoRoute());
    }

    public function testGroupingWorks(): void
    {
        $routes = $this->getCollector();

        $routes->group(
            'admin',
            static function ($routes): void {
                $routes->add('users/list', '\Users::list');
            },
        );

        $expected = [
            'admin/users/list' => '\Users::list',
        ];

        $this->assertSame($expected, $routes->getRoutes());
    }

    public function testGroupingPassesSubclassToNestedCallbacks(): void
    {
        $modules                  = new Modules();
        $modules->enabled         = false;
        $config                   = new Routing();
        $config->defaultNamespace = '\\';
        $routes                   = new RouteCollectionSubclass(service('locator'), $modules, $config);
        $routes->setHTTPVerb(Method::GET);

        $routes->group('admin', ['namespace' => 'Admin', 'filter' => ['csrf']], function (RouteCollectionSubclass $group) use ($routes): void {
            $this->assertSame($routes, $group);

            $group->group('profile', ['filter' => ['honeypot']], function (RouteCollectionSubclass $nested) use ($routes): void {
                $this->assertSame($routes, $nested);
                $nested->get('show', 'Profile::show');
            });

            $group->get('dashboard', 'Dashboard::index');
        });

        $routes->get('home', 'Home::index');

        $this->assertSame([
            'admin/profile/show' => '\\Admin\\Profile::show',
            'admin/dashboard'    => '\\Admin\\Dashboard::index',
            'home'               => '\\Home::index',
        ], $routes->getRoutes(Method::GET));
        $this->assertSame(['csrf', 'honeypot'], $routes->getFiltersForRoute('admin/profile/show'));
        $this->assertSame(['csrf'], $routes->getFiltersForRoute('admin/dashboard'));
        $this->assertFalse($routes->isFiltered('home'));
    }

    public function testGroupGetsSanitized(): void
    {
        $routes = $this->getCollector();

        $routes->group(
            '<script>admin',
            static function ($routes): void {
                $routes->add('users/list', '\Users::list');
            },
        );

        $expected = [
            'admin/users/list' => '\Users::list',
        ];

        $this->assertSame($expected, $routes->getRoutes());
    }

    public function testGroupSetsOptions(): void
    {
        $routes = $this->getCollector();

        $routes->group(
            'admin',
            ['namespace' => 'Admin'],
            static function ($routes): void {
                $routes->add('users/list', 'Users::list');
            },
        );

        $expected = [
            'admin/users/list' => '\Admin\Users::list',
        ];

        $this->assertSame($expected, $routes->getRoutes());
    }

    public function testGroupNestedWithOuterOptionsWithoutInnerOptions(): void
    {
        $routes = $this->getCollector();

        $routes->group(
            'admin',
            ['namespace' => 'Admin', 'filter' => ['csrf']],
            static function ($routes): void {
                $routes->get('dashboard', static function (): void {
                });

                $routes->group('profile', static function ($routes): void {
                    $routes->get('/', static function (): void {
                    });
                });
            },
        );

        $expected = [
            'admin/dashboard' => [
                'namespace' => 'Admin',
                'filter'    => ['csrf'],
            ],
            'admin/profile' => [
                'namespace' => 'Admin',
                'filter'    => ['csrf'],
            ],
        ];
        $this->assertSame($expected, $routes->getRoutesOptions());
    }

    public function testGroupNestedWithOuterAndInnerOption(): void
    {
        $routes = $this->getCollector();

        $routes->group(
            'admin',
            ['filter' => ['csrf']],
            static function ($routes): void {
                $routes->get('dashboard', static function (): void {
                });

                $routes->group(
                    'profile',
                    ['filter' => ['honeypot']],
                    static function ($routes): void {
                        $routes->get('/', static function (): void {
                        });
                    },
                );
            },
        );

        $expected = [
            'admin/dashboard' => [
                'filter' => ['csrf'],
            ],
            'admin/profile' => [
                'filter' => ['csrf', 'honeypot'],
            ],
        ];
        $this->assertSame($expected, $routes->getRoutesOptions());
    }

    public function testGroupNestedWithoutOuterOptionWithInnerOption(): void
    {
        $routes = $this->getCollector();

        $routes->group(
            'admin',
            ['filter' => 'csrf'],
            static function ($routes): void {
                $routes->get('dashboard', static function (): void {
                });

                $routes->group(
                    'profile',
                    ['namespace' => 'Admin'],
                    static function ($routes): void {
                        $routes->get('/', static function (): void {
                        });
                    },
                );
            },
        );

        $expected = [
            'admin/dashboard' => [
                'filter' => ['csrf'],
            ],
            'admin/profile' => [
                'filter'    => ['csrf'],
                'namespace' => 'Admin',
            ],
        ];
        $this->assertSame($expected, $routes->getRoutesOptions());
    }

    public function testGroupFilterAndRouteFilter(): void
    {
        $routes = $this->getCollector();

        $routes->group('admin', ['filter' => ['csrf']], static function ($routes): void {
            $routes->get('profile', 'Admin\Profile::index', ['filter' => ['honeypot']]);
        });

        $expected = [
            'admin/profile' => [
                'filter' => ['csrf', 'honeypot'],
            ],
        ];
        $this->assertSame($expected, $routes->getRoutesOptions());
    }

    public function testGroupingWorksWithEmptyStringPrefix(): void
    {
        $routes = $this->getCollector();

        $routes->group(
            '',
            static function ($routes): void {
                $routes->add('users/list', '\Users::list');
            },
        );

        $expected = [
            'users/list' => '\Users::list',
        ];

        $this->assertSame($expected, $routes->getRoutes());
    }

    public function testNestedGroupingWorksWithEmptyPrefix(): void
    {
        $routes = $this->getCollector();

        $routes->add('verify/begin', '\VerifyController::begin');

        $routes->group('admin', static function ($routes): void {
            $routes->group(
                '',
                static function ($routes): void {
                    $routes->add('users/list', '\Users::list');

                    $routes->group('delegate', static function ($routes): void {
                        $routes->add('foo', '\Users::foo');
                    });
                },
            );
        });

        $expected = [
            'verify/begin'       => '\VerifyController::begin',
            'admin/users/list'   => '\Users::list',
            'admin/delegate/foo' => '\Users::foo',
        ];

        $this->assertSame($expected, $routes->getRoutes());
    }

    /**
     * @param array<string, string> $expected
     */
    #[DataProvider('provideNestedGroupingWorksWithRootPrefix')]
    public function testNestedGroupingWorksWithRootPrefix(
        string $group,
        string $subgroup,
        array $expected,
    ): void {
        $routes = $this->getCollector();

        $routes->group($group, static function ($routes) use ($subgroup): void {
            $routes->group(
                $subgroup,
                static function ($routes): void {
                    $routes->add('users/list', '\Users::list');

                    $routes->group('delegate', static function ($routes): void {
                        $routes->add('foo', '\Users::foo');
                    });
                },
            );
        });

        $this->assertSame($expected, $routes->getRoutes());
    }

    /**
     * @return iterable<int, array{string, string, array<string, string>}>
     */
    public static function provideNestedGroupingWorksWithRootPrefix(): iterable
    {
        yield from [
            ['admin', '/', [
                'admin/users/list'   => '\Users::list',
                'admin/delegate/foo' => '\Users::foo',
            ]],
            ['/', '', [
                'users/list'   => '\Users::list',
                'delegate/foo' => '\Users::foo',
            ]],
            ['', '', [
                'users/list'   => '\Users::list',
                'delegate/foo' => '\Users::foo',
            ]],
            ['', '/', [
                'users/list'   => '\Users::list',
                'delegate/foo' => '\Users::foo',
            ]],
        ];
    }

    public function testHostnameOption(): void
    {
        service('superglobals')->setServer('HTTP_HOST', 'example.com');

        $routes = $this->getCollector();

        $routes->add('from', 'to', ['hostname' => 'example.com']);
        $routes->add('foo', 'bar', ['hostname' => 'foobar.com']);

        $expected = [
            'from' => '\to',
        ];

        $this->assertSame($expected, $routes->getRoutes());
    }

    public function testResourceScaffoldsCorrectly(): void
    {
        $routes = $this->getCollector();
        $routes->setHTTPVerb(Method::GET);

        $routes->resource('photos');

        $expected = [
            'photos'           => '\Photos::index',
            'photos/new'       => '\Photos::new',
            'photos/(.*)/edit' => '\Photos::edit/$1',
            'photos/(.*)'      => '\Photos::show/$1',
        ];

        $this->assertSame($expected, $routes->getRoutes());

        $routes = $this->getCollector();
        $routes->setHTTPVerb(Method::POST);
        $routes->resource('photos');

        $expected = [
            'photos' => '\Photos::create',
        ];

        $this->assertSame($expected, $routes->getRoutes());

        $routes = $this->getCollector();
        $routes->setHTTPVerb(Method::PUT);
        $routes->resource('photos');

        $expected = [
            'photos/(.*)' => '\Photos::update/$1',
        ];

        $this->assertSame($expected, $routes->getRoutes());

        $routes = $this->getCollector();
        $routes->setHTTPVerb(Method::PATCH);
        $routes->resource('photos');

        $expected = [
            'photos/(.*)' => '\Photos::update/$1',
        ];

        $this->assertSame($expected, $routes->getRoutes());

        $routes = $this->getCollector();
        $routes->setHTTPVerb(Method::DELETE);
        $routes->resource('photos');

        $expected = [
            'photos/(.*)' => '\Photos::delete/$1',
        ];

        $this->assertSame($expected, $routes->getRoutes());
    }

    // Similar to the above, but with a more typical endpoint

    public function testResourceAPIScaffoldsCorrectly(): void
    {
        $routes = $this->getCollector();
        $routes->setHTTPVerb(Method::GET);

        $routes->resource('api/photos', ['controller' => 'Photos']);

        $expected = [
            'api/photos'           => '\Photos::index',
            'api/photos/new'       => '\Photos::new',
            'api/photos/(.*)/edit' => '\Photos::edit/$1',
            'api/photos/(.*)'      => '\Photos::show/$1',
        ];

        $this->assertSame($expected, $routes->getRoutes());

        $routes = $this->getCollector();
        $routes->setHTTPVerb(Method::POST);
        $routes->resource('api/photos', ['controller' => 'Photos']);

        $expected = [
            'api/photos' => '\Photos::create',
        ];

        $this->assertSame($expected, $routes->getRoutes());

        $routes = $this->getCollector();
        $routes->setHTTPVerb(Method::PUT);
        $routes->resource('api/photos', ['controller' => 'Photos']);

        $expected = [
            'api/photos/(.*)' => '\Photos::update/$1',
        ];

        $this->assertSame($expected, $routes->getRoutes());

        $routes = $this->getCollector();
        $routes->setHTTPVerb(Method::PATCH);
        $routes->resource('api/photos', ['controller' => 'Photos']);

        $expected = [
            'api/photos/(.*)' => '\Photos::update/$1',
        ];

        $this->assertSame($expected, $routes->getRoutes());

        $routes = $this->getCollector();
        $routes->setHTTPVerb(Method::DELETE);
        $routes->resource('api/photos', ['controller' => 'Photos']);

        $expected = [
            'api/photos/(.*)' => '\Photos::delete/$1',
        ];

        $this->assertSame($expected, $routes->getRoutes());
    }

    public function testPresenterScaffoldsCorrectly(): void
    {
        $routes = $this->getCollector();
        $routes->setHTTPVerb(Method::GET);

        $routes->presenter('photos');

        $expected = [
            'photos'             => '\Photos::index',
            'photos/show/(.*)'   => '\Photos::show/$1',
            'photos/new'         => '\Photos::new',
            'photos/edit/(.*)'   => '\Photos::edit/$1',
            'photos/remove/(.*)' => '\Photos::remove/$1',
            'photos/(.*)'        => '\Photos::show/$1',
        ];

        $this->assertSame($expected, $routes->getRoutes());

        $routes = $this->getCollector();
        $routes->setHTTPVerb(Method::POST);
        $routes->presenter('photos');

        $expected = [
            'photos/create'      => '\Photos::create',
            'photos/update/(.*)' => '\Photos::update/$1',
            'photos/delete/(.*)' => '\Photos::delete/$1',
            'photos'             => '\Photos::create',
        ];

        $this->assertSame($expected, $routes->getRoutes());
    }

    public function testResourcesWithCustomController(): void
    {
        service('request')->setMethod(Method::GET);
        $routes = $this->getCollector();

        $routes->resource('photos', ['controller' => 'gallery']);

        $expected = [
            'photos'           => '\Gallery::index',
            'photos/new'       => '\Gallery::new',
            'photos/(.*)/edit' => '\Gallery::edit/$1',
            'photos/(.*)'      => '\Gallery::show/$1',
        ];

        $this->assertSame($expected, $routes->getRoutes());
    }

    public function testPresenterWithCustomController(): void
    {
        service('request')->setMethod(Method::GET);
        $routes = $this->getCollector();

        $routes->presenter('photos', ['controller' => 'gallery']);

        $expected = [
            'photos'             => '\Gallery::index',
            'photos/show/(.*)'   => '\Gallery::show/$1',
            'photos/new'         => '\Gallery::new',
            'photos/edit/(.*)'   => '\Gallery::edit/$1',
            'photos/remove/(.*)' => '\Gallery::remove/$1',
            'photos/(.*)'        => '\Gallery::show/$1',
        ];

        $this->assertSame($expected, $routes->getRoutes());
    }

    #[DataProvider('provideGeneratedRouteDoesNotTransformCustomController')]
    public function testGeneratedRouteDoesNotTransformCustomController(string $method): void
    {
        service('request')->setMethod(Method::GET);
        $routes = $this->getCollector();

        $routes->{$method}('photos', [
            'controller' => 'gallery&<b>archive</b>',
        ]);

        $this->assertSame(
            '\Gallery&<b>archive</b>::index',
            $routes->getRoutes()['photos'],
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideGeneratedRouteDoesNotTransformCustomController(): iterable
    {
        yield 'resource' => ['resource'];

        yield 'presenter' => ['presenter'];
    }

    public function testResourcesWithCustomPlaceholder(): void
    {
        service('request')->setMethod(Method::GET);
        $routes = $this->getCollector();

        $routes->resource('photos', ['placeholder' => ':num']);

        $expected = [
            'photos'               => '\Photos::index',
            'photos/new'           => '\Photos::new',
            'photos/([0-9]+)/edit' => '\Photos::edit/$1',
            'photos/([0-9]+)'      => '\Photos::show/$1',
        ];

        $this->assertSame($expected, $routes->getRoutes());
    }

    public function testResourcesWithDefaultPlaceholder(): void
    {
        service('request')->setMethod(Method::GET);
        $routes = $this->getCollector();

        $routes->setDefaultConstraint('num');
        $routes->resource('photos');

        $expected = [
            'photos'               => '\Photos::index',
            'photos/new'           => '\Photos::new',
            'photos/([0-9]+)/edit' => '\Photos::edit/$1',
            'photos/([0-9]+)'      => '\Photos::show/$1',
        ];

        $this->assertSame($expected, $routes->getRoutes());
    }

    public function testResourcesWithBogusDefaultPlaceholder(): void
    {
        service('request')->setMethod(Method::GET);
        $routes = $this->getCollector();

        $routes->setDefaultConstraint(':num');
        $routes->resource('photos');

        $expected = [
            'photos'           => '\Photos::index',
            'photos/new'       => '\Photos::new',
            'photos/(.*)/edit' => '\Photos::edit/$1',
            'photos/(.*)'      => '\Photos::show/$1',
        ];

        $this->assertSame($expected, $routes->getRoutes());
    }

    public function testResourcesWithOnly(): void
    {
        service('request')->setMethod(Method::GET);
        $routes = $this->getCollector();

        $routes->resource('photos', ['only' => 'index']);

        $expected = [
            'photos' => '\Photos::index',
        ];

        $this->assertSame($expected, $routes->getRoutes());
    }

    public function testResourcesWithExcept(): void
    {
        service('request')->setMethod(Method::GET);
        $routes = $this->getCollector();

        $routes->resource('photos', ['except' => 'edit,new']);

        $expected = [
            'photos'      => '\Photos::index',
            'photos/(.*)' => '\Photos::show/$1',
        ];

        $this->assertSame($expected, $routes->getRoutes());
    }

    public function testResourcesWithWebsafe(): void
    {
        $routes = $this->getCollector();
        $routes->setHTTPVerb(Method::POST);

        $routes->resource('photos', ['websafe' => true]);

        $expected = [
            'photos'             => '\Photos::create',
            'photos/(.*)/delete' => '\Photos::delete/$1',
            'photos/(.*)'        => '\Photos::update/$1',
        ];

        $this->assertSame($expected, $routes->getRoutes());
    }

    public function testMatchSupportsMultipleMethods(): void
    {
        service('request')->setMethod(Method::GET);
        $routes = $this->getCollector();

        $expected = ['here' => '\there'];

        $routes->match(['GET', 'POST', 'QUERY'], 'here', 'there');
        $this->assertSame($expected, $routes->getRoutes());

        service('request')->setMethod(Method::POST);
        $routes = $this->getCollector();
        $routes->match(['GET', 'POST', 'QUERY'], 'here', 'there');
        $this->assertSame($expected, $routes->getRoutes());

        service('request')->setMethod(Method::QUERY);
        $routes = $this->getCollector();
        $routes->match(['GET', 'POST', 'QUERY'], 'here', 'there');
        $this->assertSame($expected, $routes->getRoutes());
    }

    public function testGet(): void
    {
        service('request')->setMethod(Method::GET);
        $routes = $this->getCollector();

        $expected = ['here' => '\there'];

        $routes->get('here', 'there');
        $this->assertSame($expected, $routes->getRoutes());
    }

    public function testPost(): void
    {
        $routes = $this->getCollector();
        $routes->setHTTPVerb(Method::POST);

        $expected = ['here' => '\there'];

        $routes->post('here', 'there');
        $this->assertSame($expected, $routes->getRoutes());
    }

    public function testGetDoesntAllowOtherMethods(): void
    {
        $routes = $this->getCollector();
        $routes->setHTTPVerb(Method::GET);

        $expected = ['here' => '\there'];

        $routes->get('here', 'there');
        $routes->post('from', 'to');
        $this->assertSame($expected, $routes->getRoutes());
    }

    public function testPut(): void
    {
        $routes = $this->getCollector();
        $routes->setHTTPVerb(Method::PUT);

        $expected = ['here' => '\there'];

        $routes->put('here', 'there');
        $this->assertSame($expected, $routes->getRoutes());
    }

    public function testDelete(): void
    {
        $routes = $this->getCollector();
        $routes->setHTTPVerb(Method::DELETE);

        $expected = ['here' => '\there'];

        $routes->delete('here', 'there');
        $this->assertSame($expected, $routes->getRoutes());
    }

    public function testHead(): void
    {
        $routes = $this->getCollector();
        $routes->setHTTPVerb(Method::HEAD);

        $expected = ['here' => '\there'];

        $routes->head('here', 'there');
        $this->assertSame($expected, $routes->getRoutes());
    }

    public function testQuery(): void
    {
        $routes = $this->getCollector();
        $routes->setHTTPVerb(Method::QUERY);

        $expected = ['here' => '\there'];

        $routes->query('here', 'there');
        $this->assertSame($expected, $routes->getRoutes());
    }

    public function testPatch(): void
    {
        $routes = $this->getCollector();
        $routes->setHTTPVerb(Method::PATCH);

        $expected = ['here' => '\there'];

        $routes->patch('here', 'there');
        $this->assertSame($expected, $routes->getRoutes());
    }

    public function testOptions(): void
    {
        $routes = $this->getCollector();
        $routes->setHTTPVerb(Method::OPTIONS);

        $expected = ['here' => '\there'];

        $routes->options('here', 'there');
        $this->assertSame($expected, $routes->getRoutes());
    }

    public function testCLI(): void
    {
        $routes = $this->getCollector();

        $expected = ['here' => '\there'];

        $routes->cli('here', 'there');
        $this->assertSame($expected, $routes->getRoutes('CLI'));
    }

    public function testView(): void
    {
        $routes = $this->getCollector();

        $routes->view('here', 'hello');

        $route = $routes->getRoutes(Method::GET)['here'];
        $this->assertIsCallable($route);

        // Test that the route is not available in any other verb
        $this->assertArrayNotHasKey('here', $routes->getRoutes('*'));
        $this->assertArrayNotHasKey('here', $routes->getRoutes('options'));
        $this->assertArrayNotHasKey('here', $routes->getRoutes('head'));
        $this->assertArrayNotHasKey('here', $routes->getRoutes('post'));
        $this->assertArrayNotHasKey('here', $routes->getRoutes('put'));
        $this->assertArrayNotHasKey('here', $routes->getRoutes('delete'));
        $this->assertArrayNotHasKey('here', $routes->getRoutes('trace'));
        $this->assertArrayNotHasKey('here', $routes->getRoutes('connect'));
        $this->assertArrayNotHasKey('here', $routes->getRoutes('cli'));
    }

    public function testEnvironmentRestricts(): void
    {
        // ENVIRONMENT should be 'testing'

        service('request')->setMethod(Method::GET);
        $routes = $this->getCollector();

        $expected = ['here' => '\there'];

        $routes->environment(
            'testing',
            static function ($routes): void {
                $routes->get('here', 'there');
            },
        );

        $routes->environment(
            'badenvironment',
            static function ($routes): void {
                $routes->get('from', 'to');
            },
        );

        $this->assertSame($expected, $routes->getRoutes());
    }

    public function testNamedRoutes(): void
    {
        $routes = $this->getCollector();

        $routes->add('users', 'Users::index', ['as' => 'namedRoute']);

        $this->assertSame('/users', $routes->reverseRoute('namedRoute'));
    }

    public function testNamedRoutesWithLocale(): void
    {
        $routes = $this->getCollector();

        $routes->add('{locale}/users', 'Users::index', ['as' => 'namedRoute']);

        $this->assertSame('/en/users', $routes->reverseRoute('namedRoute'));
    }

    public function testNamedRoutesFillInParams(): void
    {
        $routes = $this->getCollector();

        // @TODO Do not put any placeholder after (:any).
        //       Because the number of parameters passed to the controller method may change.
        $routes->add('path/(:any)/to/(:num)', 'myController::goto/$1/$2', ['as' => 'namedRoute']);

        $match = $routes->reverseRoute('namedRoute', 'string', 13);

        $this->assertSame('/path/string/to/13', $match);
    }

    public function testNamedRoutesWithLocaleAndFillInParams(): void
    {
        $routes = $this->getCollector();

        // @TODO Do not put any placeholder after (:any).
        //       Because the number of parameters passed to the controller method may change.
        $routes->add('{locale}/path/(:any)/to/(:num)', 'myController::goto/$1/$2', ['as' => 'namedRoute']);

        $match = $routes->reverseRoute('namedRoute', 'string', 13);

        $this->assertSame('/en/path/string/to/13', $match);
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/642
     */
    public function testNamedRoutesWithSameURIDifferentMethods(): void
    {
        $routes = $this->getCollector();

        $routes->get('user/insert', 'myController::goto/$1/$2', ['as' => 'namedRoute1']);
        $routes->post(
            'user/insert',
            static function (): void {},
            ['as' => 'namedRoute2'],
        );
        $routes->put(
            'user/insert',
            static function (): void {},
            ['as' => 'namedRoute3'],
        );

        $match1 = $routes->reverseRoute('namedRoute1');
        $match2 = $routes->reverseRoute('namedRoute2');
        $match3 = $routes->reverseRoute('namedRoute3');

        $this->assertSame('/user/insert', $match1);
        $this->assertSame('/user/insert', $match2);
        $this->assertSame('/user/insert', $match3);
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/642
     */
    public function testNamedRoutesWithLocaleAndWithSameURIDifferentMethods(): void
    {
        $routes = $this->getCollector();

        $routes->get('{locale}/user/insert', 'myController::goto/$1/$2', ['as' => 'namedRoute1']);
        $routes->post(
            '{locale}/user/insert',
            static function (): void {
            },
            ['as' => 'namedRoute2'],
        );
        $routes->put(
            '{locale}/user/insert',
            static function (): void {
            },
            ['as' => 'namedRoute3'],
        );

        $match1 = $routes->reverseRoute('namedRoute1');
        $match2 = $routes->reverseRoute('namedRoute2');
        $match3 = $routes->reverseRoute('namedRoute3');

        $this->assertSame('/en/user/insert', $match1);
        $this->assertSame('/en/user/insert', $match2);
        $this->assertSame('/en/user/insert', $match3);
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/3048
     */
    public function testNamedRoutesWithPipesInRegex(): void
    {
        $routes = $this->getCollector();

        $routes->get('/system/(this|that)', 'myController::system/$1', ['as' => 'pipedRoute']);

        $this->assertSame('/system/this', $routes->reverseRoute('pipedRoute', 'this'));
        $this->assertSame('/system/that', $routes->reverseRoute('pipedRoute', 'that'));
    }

    public function testAddRedirect(): void
    {
        $routes = $this->getCollector();

        // The second parameter is either the new URI to redirect to, or the name of a named route.
        $routes->addRedirect('users', 'users/index', 307);

        $expected = [
            'users' => 'users/index',
        ];

        $this->assertSame($expected, $routes->getRoutes());
        $this->assertTrue($routes->isRedirect('users'));
        $this->assertSame(307, $routes->getRedirectCode('users'));
        $this->assertSame(0, $routes->getRedirectCode('bosses'));
    }

    public function testAddRedirectNamed(): void
    {
        $routes = $this->getCollector();

        $routes->add('zombies', 'Zombies::index', ['as' => 'namedRoute']);
        $routes->addRedirect('users', 'namedRoute', 307);

        $expected = [
            'zombies' => '\Zombies::index',
            'users'   => ['zombies' => '\Zombies::index'],
        ];

        $this->assertSame($expected, $routes->getRoutes());
        $this->assertTrue($routes->isRedirect('users'));
        $this->assertSame(307, $routes->getRedirectCode('users'));
    }

    public function testAddRedirectGetMethod(): void
    {
        $routes = $this->getCollector();

        $routes->get('zombies', 'Zombies::index', ['as' => 'namedRoute']);
        $routes->addRedirect('users', 'namedRoute', 307);

        $expected = [
            'zombies' => '\Zombies::index',
            'users'   => ['zombies' => '\Zombies::index'],
        ];

        $this->assertSame($expected, $routes->getRoutes());
        $this->assertTrue($routes->isRedirect('users'));
        $this->assertSame(307, $routes->getRedirectCode('users'));
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/497
     */
    public function testWithSubdomain(): void
    {
        service('superglobals')->setServer('HTTP_HOST', 'adm.example.com');

        $routes = $this->getCollector();

        $routes->add('/objects/(:alphanum)', 'Admin::objectsList/$1', ['subdomain' => 'adm']);
        $routes->add('/objects/(:alphanum)', 'App::objectsList/$1');

        $expects = [
            'objects/([a-zA-Z0-9]+)' => '\Admin::objectsList/$1',
        ];
        $this->assertSame($expects, $routes->getRoutes());
    }

    public function testWithSubdomainMissing(): void
    {
        service('superglobals')->setServer('HTTP_HOST', 'www.example.com');

        $routes = $this->getCollector();

        $routes->add('/objects/(:alphanum)', 'Admin::objectsList/$1', ['subdomain' => 'adm']);
        $routes->add('/objects/(:alphanum)', 'App::objectsList/$1');

        $expects = [
            'objects/([a-zA-Z0-9]+)' => '\App::objectsList/$1',
        ];
        $this->assertSame($expects, $routes->getRoutes());
    }

    public function testWithDifferentSubdomain(): void
    {
        service('superglobals')->setServer('HTTP_HOST', 'adm.example.com');

        $routes = $this->getCollector();

        $routes->add('/objects/(:alphanum)', 'Admin::objectsList/$1', ['subdomain' => 'sales']);
        $routes->add('/objects/(:alphanum)', 'App::objectsList/$1');

        $expects = [
            'objects/([a-zA-Z0-9]+)' => '\App::objectsList/$1',
        ];
        $this->assertSame($expects, $routes->getRoutes());
    }

    public function testWithWWWSubdomain(): void
    {
        $routes = $this->getCollector();

        service('superglobals')->setServer('HTTP_HOST', 'www.example.com');

        $routes->add('/objects/(:alphanum)', 'Admin::objectsList/$1', ['subdomain' => 'sales']);
        $routes->add('/objects/(:alphanum)', 'App::objectsList/$1');

        $expects = [
            'objects/([a-zA-Z0-9]+)' => '\App::objectsList/$1',
        ];

        $this->assertSame($expects, $routes->getRoutes());
    }

    public function testWithDotCoSubdomain(): void
    {
        $routes = $this->getCollector();

        service('superglobals')->setServer('HTTP_HOST', 'example.co.uk');

        $routes->add('/objects/(:alphanum)', 'Admin::objectsList/$1', ['subdomain' => 'sales']);
        $routes->add('/objects/(:alphanum)', 'App::objectsList/$1');

        $expects = [
            'objects/([a-zA-Z0-9]+)' => '\App::objectsList/$1',
        ];

        $this->assertSame($expects, $routes->getRoutes());
    }

    public function testWithDifferentSubdomainMissing(): void
    {
        service('superglobals')->setServer('HTTP_HOST', 'adm.example.com');

        $routes = $this->getCollector();

        $routes->add('/objects/(:alphanum)', 'Admin::objectsList/$1', ['subdomain' => 'nothere']);
        $routes->add('/objects/(:alphanum)', 'App::objectsList/$1', ['subdomain' => '*']);

        $expects = [
            'objects/([a-zA-Z0-9]+)' => '\App::objectsList/$1',
        ];

        $this->assertSame($expects, $routes->getRoutes());
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/5959
     */
    public function testWithNoSubdomainAndDot(): void
    {
        service('superglobals')->setServer('HTTP_HOST', 'example.com');

        $routes = $this->getCollector();

        $routes->add('/objects/(:alphanum)', 'App::objectsList/$1', ['subdomain' => '*']);

        $this->assertSame([], $routes->getRoutes());
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/1692
     */
    public function testWithSubdomainOrdered(): void
    {
        service('superglobals')->setServer('HTTP_HOST', 'adm.example.com');

        $routes = $this->getCollector();

        $routes->add('/objects/(:alphanum)', 'App::objectsList/$1');
        $routes->add('/objects/(:alphanum)', 'Admin::objectsList/$1', ['subdomain' => 'adm']);

        $expects = [
            'objects/([a-zA-Z0-9]+)' => '\Admin::objectsList/$1',
        ];

        $this->assertSame($expects, $routes->getRoutes());
    }

    public function testWillDiscoverLocal(): void
    {
        $config = ['SampleSpace' => TESTPATH . '_support'];

        $moduleConfig          = new Modules();
        $moduleConfig->enabled = true;

        $routes = $this->getCollector($config, [], $moduleConfig);

        $match = $routes->getRoutes();

        $this->assertArrayHasKey('testing', $match);
        $this->assertSame('\TestController::index', $match['testing']);
    }

    public function testDiscoverLocalAllowsConfigToOverridePackages(): void
    {
        $config = [
            'SampleSpace' => TESTPATH . '_support',
        ];

        $moduleConfig          = new Modules();
        $moduleConfig->enabled = true;

        $routes = $this->getCollector($config, [], $moduleConfig);

        $routes->add('testing', 'MainRoutes::index', ['as' => 'testing-index']);

        $match = $routes->getRoutes();

        $this->assertArrayHasKey('testing', $match);
        $this->assertSame('\MainRoutes::index', $match['testing']);
    }

    public function testRoutesOptions(): void
    {
        $routes = $this->getCollector();

        // options need to be declared separately, to not confuse PHPCBF
        $options = [
            'as'  => 'admin',
            'foo' => 'baz',
        ];
        $routes->add(
            'administrator',
            static function (): void {},
            $options,
        );

        $options = $routes->getRoutesOptions('administrator');

        $this->assertSame(['as' => 'admin', 'foo' => 'baz'], $options);
    }

    /**
     * @param array<string, string> $options1
     * @param array<string, string> $options2
     */
    #[DataProvider('provideRoutesOptionsWithSameFromTwoRoutes')]
    public function testRoutesOptionsWithSameFromTwoRoutes(array $options1, array $options2): void
    {
        $routes = $this->getCollector();

        // This is the first route for `administrator`.
        $routes->get(
            'administrator',
            static function (): void {},
            $options1,
        );
        // The second route for `administrator` should be ignored.
        $routes->get(
            'administrator',
            static function (): void {},
            $options2,
        );

        $options = $routes->getRoutesOptions('administrator');

        $this->assertSame($options, $options1);
    }

    /**
     * @return iterable<int, array{array<string, string>, array<string, string>}>
     */
    public static function provideRoutesOptionsWithSameFromTwoRoutes(): iterable
    {
        yield from [
            [
                [
                    'foo' => 'options1',
                ],
                [
                    'foo' => 'options2',
                ],
            ],
            [
                [
                    'as'  => 'admin',
                    'foo' => 'options1',
                ],
                [
                    'foo' => 'options2',
                ],
            ],
            [
                [
                    'foo' => 'options1',
                ],
                [
                    'as'  => 'admin',
                    'foo' => 'options2',
                ],
            ],
            [
                [
                    'as'  => 'admin',
                    'foo' => 'options1',
                ],
                [
                    'as'  => 'admin',
                    'foo' => 'options2',
                ],
            ],
        ];
    }

    public function testRoutesOptionsForDifferentVerbs(): void
    {
        $routes = $this->getCollector();

        // options need to be declared separately, to not confuse PHPCBF
        $options1 = [
            'as'  => 'admin1',
            'foo' => 'baz1',
        ];
        $options2 = [
            'as'  => 'admin2',
            'foo' => 'baz2',
        ];
        $options3 = [
            'bar' => 'baz',
        ];
        $routes->get(
            'administrator',
            static function (): void {},
            $options1,
        );
        $routes->post(
            'administrator',
            static function (): void {},
            $options2,
        );
        $routes->add(
            'administrator',
            static function (): void {},
            $options3,
        );

        $options = $routes->getRoutesOptions('administrator');

        $this->assertSame(['as' => 'admin1', 'foo' => 'baz1', 'bar' => 'baz'], $options);

        $options = $routes->setHTTPVerb(Method::POST)->getRoutesOptions('administrator');

        $this->assertSame(['as' => 'admin2', 'foo' => 'baz2', 'bar' => 'baz'], $options);

        $options = $routes->setHTTPVerb(Method::GET)->getRoutesOptions('administrator', Method::POST);

        $this->assertSame(['as' => 'admin2', 'foo' => 'baz2', 'bar' => 'baz'], $options);
    }

    public function testRouteGroupWithFilterSimple(): void
    {
        service('request')->setMethod(Method::GET);
        $routes = $this->getCollector();

        $routes->group(
            'admin',
            ['filter' => 'role'],
            static function ($routes): void {
                $routes->add('users', '\Users::list');
            },
        );

        $this->assertTrue($routes->isFiltered('admin/users'));
        $this->assertFalse($routes->isFiltered('admin/franky'));
        $this->assertSame(['role'], $routes->getFiltersForRoute('admin/users'));
        $this->assertSame([], $routes->getFiltersForRoute('admin/bosses'));
    }

    public function testRouteGroupWithFilterWithParams(): void
    {
        service('request')->setMethod(Method::GET);
        $routes = $this->getCollector();

        $routes->group(
            'admin',
            ['filter' => 'role:admin,manager'],
            static function ($routes): void {
                $routes->add('users', '\Users::list');
            },
        );

        $this->assertTrue($routes->isFiltered('admin/users'));
        $this->assertFalse($routes->isFiltered('admin/franky'));
        $this->assertSame(['role:admin,manager'], $routes->getFiltersForRoute('admin/users'));
    }

    public function test404OverrideNot(): void
    {
        service('request')->setMethod(Method::GET);
        $routes = $this->getCollector();

        $this->assertNull($routes->get404Override());
    }

    public function test404OverrideString(): void
    {
        service('request')->setMethod(Method::GET);
        $routes = $this->getCollector();

        $routes->set404Override('Explode');
        $this->assertSame('Explode', $routes->get404Override());
    }

    public function test404OverrideCallable(): void
    {
        service('request')->setMethod(Method::GET);
        $routes = $this->getCollector();

        $routes->set404Override(static function (): void {
            echo 'Explode now';
        });
        $this->assertIsCallable($routes->get404Override());
    }

    public function testOffsetParameters(): void
    {
        service('request')->setMethod(Method::GET);
        $routes = $this->getCollector();

        $routes->get('users/(:num)', 'users/show/$1', ['offset' => 1]);
        $expected = ['users/([0-9]+)' => '\users/show/$2'];
        $this->assertSame($expected, $routes->getRoutes());
    }

    /**
     * Battery of tests for reported issue
     *
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/1697
     */
    public function testRouteToWithSubdomainMatch(): void
    {
        service('superglobals')->setServer('HTTP_HOST', 'doc.example.com');
        service('request')->setMethod(Method::GET);

        $routes = $this->getCollector();

        $routes->get('i/(:any)', 'App\Controllers\Site\CDoc::item/$1', ['subdomain' => 'doc', 'as' => 'doc_item']);

        $this->assertSame('/i/sth', $routes->reverseRoute('doc_item', 'sth'));
    }

    public function testRouteToWithSubdomainMismatch(): void
    {
        service('superglobals')->setServer('HTTP_HOST', 'dev.example.com');
        service('request')->setMethod(Method::GET);

        $routes = $this->getCollector();

        $routes->get('i/(:any)', 'App\Controllers\Site\CDoc::item/$1', ['subdomain' => 'doc', 'as' => 'doc_item']);

        $this->assertFalse($routes->reverseRoute('doc_item', 'sth'));
    }

    public function testRouteToWithSubdomainNot(): void
    {
        service('superglobals')->setServer('HTTP_HOST', 'example.com');
        service('request')->setMethod(Method::GET);

        $routes = $this->getCollector();

        $routes->get('i/(:any)', 'App\Controllers\Site\CDoc::item/$1', ['subdomain' => 'doc', 'as' => 'doc_item']);

        $this->assertFalse($routes->reverseRoute('doc_item', 'sth'));
    }

    public function testRouteToWithGenericSubdomainMatch(): void
    {
        service('superglobals')->setServer('HTTP_HOST', 'doc.example.com');
        service('request')->setMethod(Method::GET);

        $routes = $this->getCollector();

        $routes->get('i/(:any)', 'App\Controllers\Site\CDoc::item/$1', ['subdomain' => '*', 'as' => 'doc_item']);

        $this->assertSame('/i/sth', $routes->reverseRoute('doc_item', 'sth'));
    }

    public function testRouteToWithGenericSubdomainMismatch(): void
    {
        service('superglobals')->setServer('HTTP_HOST', 'dev.example.com');
        service('request')->setMethod(Method::GET);

        $routes = $this->getCollector();

        $routes->get('i/(:any)', 'App\Controllers\Site\CDoc::item/$1', ['subdomain' => '*', 'as' => 'doc_item']);

        $this->assertSame('/i/sth', $routes->reverseRoute('doc_item', 'sth'));
    }

    public function testRouteToWithGenericSubdomainNot(): void
    {
        service('superglobals')->setServer('HTTP_HOST', 'example.com');
        service('request')->setMethod(Method::GET);

        $routes = $this->getCollector();

        $routes->get('i/(:any)', 'App\Controllers\Site\CDoc::item/$1', ['subdomain' => '*', 'as' => 'doc_item']);

        $this->assertFalse($routes->reverseRoute('doc_item', 'sth'));
    }

    public function testRouteToWithoutSubdomainMatch(): void
    {
        service('superglobals')->setServer('HTTP_HOST', 'doc.example.com');
        service('request')->setMethod(Method::GET);

        $routes = $this->getCollector();

        $routes->get('i/(:any)', 'App\Controllers\Site\CDoc::item/$1', ['hostname' => 'example.com', 'as' => 'doc_item']);

        $this->assertFalse($routes->reverseRoute('doc_item', 'sth'));
    }

    public function testRouteToWithoutSubdomainMismatch(): void
    {
        service('superglobals')->setServer('HTTP_HOST', 'dev.example.com');
        service('request')->setMethod(Method::GET);

        $routes = $this->getCollector();

        $routes->get('i/(:any)', 'App\Controllers\Site\CDoc::item/$1', ['hostname' => 'example.com', 'as' => 'doc_item']);

        $this->assertFalse($routes->reverseRoute('doc_item', 'sth'));
    }

    public function testRouteToWithoutSubdomainNot(): void
    {
        service('superglobals')->setServer('HTTP_HOST', 'example.com');
        service('request')->setMethod(Method::GET);

        $routes = $this->getCollector();

        $routes->get('i/(:any)', 'App\Controllers\Site\CDoc::item/$1', ['hostname' => 'example.com', 'as' => 'doc_item']);

        $this->assertSame('/i/sth', $routes->reverseRoute('doc_item', 'sth'));
    }

    /**
     * Tests for router overwritting issue
     *
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/1692
     */
    public function testRouteOverwritingDifferentSubdomains(): void
    {
        service('superglobals')->setServer('HTTP_HOST', 'doc.domain.com');
        service('request')->setMethod(Method::GET);

        $routes = $this->getCollector();
        $router = new Router($routes, service('request'));

        $routes->setDefaultNamespace('App\Controllers');
        $routes->setDefaultController('Home');
        $routes->setDefaultMethod('index');
        $routes->setHTTPVerb(Method::GET);

        $routes->get('/', '\App\Controllers\Site\CDoc::index', ['subdomain' => 'doc', 'as' => 'doc_index']);
        $routes->get('/', 'Home::index', ['subdomain' => 'dev']);

        $expects = '\App\Controllers\Site\CDoc';

        $this->assertSame($expects, $router->handle('/'));
    }

    public function testRouteOverwritingTwoRules(): void
    {
        service('superglobals')->setServer('HTTP_HOST', 'doc.domain.com');
        service('request')->setMethod(Method::GET);

        $routes = $this->getCollector();
        $router = new Router($routes, service('request'));

        $routes->setDefaultNamespace('App\Controllers');
        $routes->setDefaultController('Home');
        $routes->setDefaultMethod('index');

        // The subdomain of the current URL is `doc`, so this route is registered.
        $routes->get('/', '\App\Controllers\Site\CDoc::index', ['subdomain' => 'doc', 'as' => 'doc_index']);
        // The subdomain route is already registered, so this route is not registered.
        $routes->get('/', 'Home::index');

        $expects = '\App\Controllers\Site\CDoc';
        $this->assertSame($expects, $router->handle('/'));
    }

    public function testRouteOverwritingTwoRulesLastApplies(): void
    {
        service('superglobals')->setServer('HTTP_HOST', 'doc.domain.com');
        service('request')->setMethod(Method::GET);

        $routes = $this->getCollector();
        $router = new Router($routes, service('request'));

        $routes->setDefaultNamespace('App\Controllers');
        $routes->setDefaultController('Home');
        $routes->setDefaultMethod('index');

        $routes->get('/', 'Home::index');
        $routes->get('/', '\App\Controllers\Site\CDoc::index', ['subdomain' => 'doc', 'as' => 'doc_index']);

        $expects = '\App\Controllers\Site\CDoc';

        $this->assertSame($expects, $router->handle('/'));
    }

    public function testRouteOverwritingMatchingSubdomain(): void
    {
        service('superglobals')->setServer('HTTP_HOST', 'doc.domain.com');
        service('request')->setMethod(Method::GET);

        $routes = $this->getCollector();
        $router = new Router($routes, service('request'));

        $routes->setDefaultNamespace('App\Controllers');
        $routes->setDefaultController('Home');
        $routes->setDefaultMethod('index');

        $routes->get('/', 'Home::index', ['as' => 'ddd']);
        $routes->get('/', '\App\Controllers\Site\CDoc::index', ['subdomain' => 'doc', 'as' => 'doc_index']);

        $expects = '\App\Controllers\Site\CDoc';

        $this->assertSame($expects, $router->handle('/'));
    }

    public function testRouteOverwritingMatchingHost(): void
    {
        service('superglobals')->setServer('HTTP_HOST', 'doc.domain.com');
        service('request')->setMethod(Method::GET);

        $routes = $this->getCollector();
        $router = new Router($routes, service('request'));

        $routes->setDefaultNamespace('App\Controllers');
        $routes->setDefaultController('Home');
        $routes->setDefaultMethod('index');

        $routes->get('/', 'Home::index', ['as' => 'ddd']);
        $routes->get('/', '\App\Controllers\Site\CDoc::index', ['hostname' => 'doc.domain.com', 'as' => 'doc_index']);

        $expects = '\App\Controllers\Site\CDoc';

        $this->assertSame($expects, $router->handle('/'));
    }

    public function testRouteMatchingHostMultipleCorrect(): void
    {
        service('superglobals')->setServer('HTTP_HOST', 'two.domain.com');
        service('request')->setMethod(Method::GET);

        $routes = $this->getCollector();
        $router = new Router($routes, service('request'));

        $routes->setDefaultNamespace('App\Controllers');
        $routes->setDefaultController('Home');
        $routes->setDefaultMethod('index');

        $routes->get('/', 'Home::index', ['as' => 'home']);
        $routes->get('/', '\App\Controllers\Site\CDoc::index', ['hostname' => ['one.domain.com', 'two.domain.com', 'three.domain.com']]);

        $expect = '\App\Controllers\Site\CDoc';

        $this->assertSame($expect, $router->handle('/'));
    }

    public function testRouteMatchingHostMultipleFail(): void
    {
        service('superglobals')->setServer('HTTP_HOST', 'doc.domain.com');
        service('request')->setMethod(Method::GET);

        $routes = $this->getCollector();
        $router = new Router($routes, service('request'));

        $routes->setDefaultNamespace('App\Controllers');
        $routes->setDefaultController('Home');
        $routes->setDefaultMethod('index');

        $routes->get('/', 'Home::index', ['as' => 'home']);
        $routes->get('/', '\App\Controllers\Site\CDoc::index', ['hostname' => ['one.domain.com', 'two.domain.com', 'three.domain.com']]);

        $expect = '\\' . Home::class;

        $this->assertSame($expect, $router->handle('/'));
    }

    /**
     * Tests for router DefaultNameSpace issue
     *
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/2423
     */
    public function testRouteDefaultNameSpace(): void
    {
        service('request')->setMethod(Method::GET);
        $routes = $this->getCollector();
        $router = new Router($routes, service('request'));

        $routes->setDefaultNamespace('App\Controllers');
        $routes->get('/', 'Core\Home::index');

        $expects = '\App\Controllers\Core\Home';

        $this->assertSame($expects, $router->handle('/'));
    }

    public function testZeroAsURIPath(): void
    {
        service('request')->setMethod(Method::GET);
        $routes = $this->getCollector();
        $router = new Router($routes, service('request'));

        $routes->setDefaultNamespace('App\Controllers');
        $routes->get('/0', 'Core\Home::index');

        $expects = '\App\Controllers\Core\Home';

        $this->assertSame($expects, $router->handle('/0'));
    }

    #[DataProvider('provideRouteDefaultNamespace')]
    public function testAutoRoutesControllerNameReturnsFQCN(string $namespace): void
    {
        $featureConfig                     = config(Feature::class);
        $featureConfig->autoRoutesImproved = false;

        $routes = $this->getCollector();
        $routes->setAutoRoute(true);
        $routes->setDefaultNamespace($namespace);

        copy(TESTPATH . '_support/_controller/Product.php', APPPATH . 'Controllers/Product.php');

        $router = new Router($routes, service('request'));
        $router->handle('/product');

        unlink(APPPATH . 'Controllers/Product.php');

        $this->assertSame('\\' . Product::class, $router->controllerName());
    }

    #[DataProvider('provideRouteDefaultNamespace')]
    public function testRoutesControllerNameReturnsFQCN(string $namespace): void
    {
        service('request')->setMethod(Method::GET);
        $routes = $this->getCollector();
        $routes->setAutoRoute(false);
        $routes->setDefaultNamespace($namespace);
        $routes->get('/product', 'Product');

        copy(TESTPATH . '_support/_controller/Product.php', APPPATH . 'Controllers/Product.php');

        $router = new Router($routes, service('request'));
        $router->handle('/product');

        unlink(APPPATH . 'Controllers/Product.php');

        $this->assertSame('\\' . Product::class, $router->controllerName());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideRouteDefaultNamespace(): iterable
    {
        return [
            'with \\ prefix'    => ['\App\Controllers'],
            'without \\ prefix' => ['App\Controllers'],
        ];
    }

    public function testRoutePriorityDetected(): void
    {
        $collection = $this->getCollector();

        $this->assertFalse($this->getPrivateProperty($collection, 'prioritizeDetected'));

        $collection->add('/', 'Controller::method', ['priority' => 0]);

        $this->assertFalse($this->getPrivateProperty($collection, 'prioritizeDetected'));

        $collection->add('priority', 'Controller::method', ['priority' => 1]);

        $this->assertTrue($this->getPrivateProperty($collection, 'prioritizeDetected'));
    }

    public function testRoutePriorityValue(): void
    {
        $collection = $this->getCollector();

        $collection->add('string', 'Controller::method', ['priority' => 'string']);
        $this->assertSame(0, $collection->getRoutesOptions('string')['priority']);

        $collection->add('negative-integer', 'Controller::method', ['priority' => -1]);
        $this->assertSame(1, $collection->getRoutesOptions('negative-integer')['priority']);

        $collection->add('string-negative-integer', 'Controller::method', ['priority' => '-1']);
        $this->assertSame(1, $collection->getRoutesOptions('string-negative-integer')['priority']);
    }

    public function testGetRegisteredControllersReturnsControllerForHTTPverb(): void
    {
        $collection = $this->getCollector();
        $collection->get('test', '\App\Controllers\Hello::get');
        $collection->post('test', '\App\Controllers\Hello::post');

        $routes = $collection->getRegisteredControllers(Method::GET);

        $expects = [
            '\App\Controllers\Hello',
        ];
        $this->assertSame($expects, $routes);

        $routes = $collection->getRegisteredControllers(Method::POST);

        $expects = [
            '\App\Controllers\Hello',
        ];
        $this->assertSame($expects, $routes);
    }

    public function testGetRegisteredControllersReturnsNothingForLowercaseHTTPVerb(): void
    {
        $collection = $this->getCollector();
        $collection->post('test', '\App\Controllers\Hello::post');

        $this->assertSame([], $collection->getRegisteredControllers('pOsT'));
    }

    public function testGetRegisteredControllersReturnsTwoControllers(): void
    {
        $collection = $this->getCollector();
        $collection->post('test', '\App\Controllers\Test::post');
        $collection->post('hello', '\App\Controllers\Hello::post');

        $routes = $collection->getRegisteredControllers(Method::POST);

        $expects = [
            '\App\Controllers\Test',
            '\App\Controllers\Hello',
        ];
        $this->assertSame($expects, $routes);
    }

    public function testGetRegisteredControllersReturnsOneControllerWhenTwoRoutsWithDiffernetMethods(): void
    {
        $collection = $this->getCollector();
        $collection->post('test', '\App\Controllers\Test::test');
        $collection->post('hello', '\App\Controllers\Test::hello');

        $routes = $collection->getRegisteredControllers(Method::POST);

        $expects = [
            '\App\Controllers\Test',
        ];
        $this->assertSame($expects, $routes);
    }

    public function testGetRegisteredControllersReturnsAllControllers(): void
    {
        $collection = $this->getCollector();
        $collection->get('test', '\App\Controllers\HelloGet::get');
        $collection->post('test', '\App\Controllers\HelloPost::post');
        $collection->post('hello', '\App\Controllers\TestPost::hello');
        $collection->add('test', '\App\Controllers\HelloAny::getIndex');
        $collection->map(['mapped' => '\App\Controllers\HelloMap::getIndex']);
        $collection->add('duplicate', '\App\Controllers\HelloGet::get');

        $routes = $collection->getRegisteredControllers('*');

        $expects = [
            '\App\Controllers\HelloGet',
            '\App\Controllers\HelloPost',
            '\App\Controllers\TestPost',
            '\App\Controllers\HelloAny',
            '\App\Controllers\HelloMap',
        ];
        $this->assertSame($expects, $routes);
    }

    public function testGetRegisteredControllersReturnsControllerByAddMethod(): void
    {
        $collection = $this->getCollector();
        $collection->get('test', '\App\Controllers\Hello::get');
        $collection->add('hello', '\App\Controllers\Test::hello');

        $routes = $collection->getRegisteredControllers(Method::GET);

        $expects = [
            '\App\Controllers\Hello',
            '\App\Controllers\Test',
        ];
        $this->assertSame($expects, $routes);
    }

    public function testGetRegisteredControllersIncludesControllersForOtherHosts(): void
    {
        service('superglobals')->setServer('HTTP_HOST', 'example.com');

        $collection = $this->getCollector();
        $collection->setDefaultNamespace('App\Controllers');
        $collection->get('admin', 'Admin::getIndex', ['hostname' => 'admin.example.com']);
        $collection->post('callable', [Hello::class, 'index'], ['hostname' => 'admin.example.com']);
        $collection->group('admin', ['namespace' => 'Admin\Controllers', 'subdomain' => 'admin'], static function (RouteCollection $routes): void {
            $routes->map(['dashboard' => 'Dashboard::getIndex']);
        });

        $this->assertSame([
            '\App\Controllers\Admin',
            '\\' . Hello::class,
            '\Admin\Controllers\Dashboard',
        ], $collection->getRegisteredControllers('*'));
        $this->assertSame([], $collection->getRegisteredControllers(Method::GET));
        $this->assertSame([], $collection->getRoutes(Method::GET));
        $this->assertSame([], $collection->getRoutes(Method::POST));
    }

    public function testGetRegisteredControllersIncludesOverwrittenControllers(): void
    {
        service('superglobals')->setServer('HTTP_HOST', 'example.com');

        $collection = $this->getCollector();
        $collection->get('admin', '\App\Controllers\General::getIndex');
        $collection->get('admin', '\App\Controllers\Admin::getIndex', ['hostname' => 'example.com']);

        $this->assertSame([
            '\App\Controllers\General',
            '\App\Controllers\Admin',
        ], $collection->getRegisteredControllers('*'));
        $this->assertSame(['\App\Controllers\Admin'], $collection->getRegisteredControllers(Method::GET));
    }

    public function testGetRegisteredControllersResetsWithRoutes(): void
    {
        service('superglobals')->setServer('HTTP_HOST', 'example.com');

        $collection = $this->getCollector();
        $collection->get('first', '\App\Controllers\First::getIndex');
        $collection->add('duplicate', '\App\Controllers\First::getOther');
        $collection->get('admin', '\App\Controllers\Admin::getIndex', ['hostname' => 'admin.example.com']);

        $this->assertSame([
            '\App\Controllers\First',
            '\App\Controllers\Admin',
        ], $collection->getRegisteredControllers('*'));

        $collection->resetRoutes();

        $this->assertSame([], $collection->getRegisteredControllers('*'));
        $this->assertSame([], $collection->getRegisteredControllers(Method::GET));

        $collection->add('next', '\App\Controllers\Next::getIndex');

        $this->assertSame(['\App\Controllers\Next'], $collection->getRegisteredControllers('*'));
    }

    public function testGetRegisteredControllersDoesNotReturnClosures(): void
    {
        $collection = $this->getCollector();
        $collection->get('feed', static function (): void {
        });
        $collection->add('any-feed', static function (): void {
        });
        $collection->map(['mapped-feed' => static function (): void {
        }]);
        $collection->get('host-feed', static function (): void {
        }, ['hostname' => 'admin.example.com']);
        $collection->addRedirect('old-feed', 'feed');

        $routes = $collection->getRegisteredControllers('*');

        $expects = [];
        $this->assertSame($expects, $routes);
    }

    /**
     * @param Closure(): mixed $handler
     * @param list<string>     $expected
     */
    #[DataProvider('provideGetRegisteredControllersRecognizesNamedClosures')]
    public function testGetRegisteredControllersRecognizesNamedClosures(Closure $handler, array $expected): void
    {
        $collection = $this->getCollector();
        $collection->get('feed/(:segment)', $handler);

        $this->assertSame($expected, $collection->getRegisteredControllers('*'));
        $this->assertSame($expected, $collection->getRegisteredControllers(Method::GET));
    }

    /**
     * @return iterable<string, array{Closure(): mixed, list<string>}>
     */
    public static function provideGetRegisteredControllersRecognizesNamedClosures(): iterable
    {
        yield 'instance method' => [(new Hello())->index(...), ['\\' . Hello::class]];

        yield 'from callable' => [Closure::fromCallable([new Hello(), 'index']), ['\\' . Hello::class]];

        yield 'static method' => [CallableController::getIndex(...), ['\\' . CallableController::class]];

        yield 'function' => [phpversion(...), []];
    }

    public function testAnonymousClosureDoesNotProtectItsBoundScope(): void
    {
        $handler = Closure::bind(static fn (): string => 'anonymous', null, CallableController::class);
        $this->assertInstanceOf(Closure::class, $handler);
        $collection = $this->getCollector();
        $collection->get('feed', $handler);

        $this->assertSame([], $collection->getRegisteredControllers('*'));
    }

    public function testUseSupportedLocalesOnly(): void
    {
        config('App')->supportedLocales = ['en'];

        $routes = $this->getCollector();
        $routes->useSupportedLocalesOnly(true);
        $routes->get('{locale}/products', 'Products::list');

        $router = new Router($routes, service('request'));

        $this->expectException(PageNotFoundException::class);
        $router->handle('fr/products');
    }
}
