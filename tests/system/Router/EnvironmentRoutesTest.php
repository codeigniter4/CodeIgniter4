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

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\Method;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Feature;
use Config\Modules;
use Config\Routing;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Tests\Support\Controllers\Newautorouting;

/**
 * @internal
 */
#[Group('Others')]
final class EnvironmentRoutesTest extends CIUnitTestCase
{
    private RouteCollection $collection;

    #[Override]
    protected function setUp(): void
    {
        $this->resetServices();
        parent::setUp();
        config(Feature::class)->autoRoutesImproved = true;
        service('request')->setMethod(Method::GET);
        $modules                   = new Modules();
        $modules->enabled          = false;
        $routing                   = new Routing();
        $routing->autoRoute        = true;
        $routing->defaultNamespace = 'Tests\\Support\\Controllers';
        $this->collection          = new RouteCollection(service('locator'), $modules, $routing);
    }

    public function testInactiveEnvironmentProtectsControllerWithoutRegisteringItsRoute(): void
    {
        $this->collection->environment('development', static function (RouteCollection $routes): void {
            $routes->get('builder', 'Newautorouting::getIndex', ['as' => 'builder', 'filter' => 'auth']);
        });
        $this->assertSame(['\\' . Newautorouting::class], $this->collection->getRegisteredControllers('*'));
        $this->assertSame([], $this->collection->getRoutes(Method::GET));
        $this->assertSame([], $this->collection->getFiltersForRoute('builder'));
        $this->assertFalse($this->collection->reverseRoute('builder'));

        $router = new Router($this->collection, service('request'));
        $this->expectException(PageNotFoundException::class);
        $this->expectExceptionMessage('Cannot access the controller in Defined Routes.');
        $router->handle('newautorouting');
    }

    public function testMatchingEnvironmentRegistersTheRoute(): void
    {
        $this->collection->environment(ENVIRONMENT, static function (RouteCollection $routes): void {
            $routes->get('builder', 'Newautorouting::getIndex', ['filter' => 'auth']);
        });
        $router = new Router($this->collection, service('request'));
        $this->assertSame('\\' . Newautorouting::class, $router->handle('builder'));
        $this->assertSame(['auth'], $router->getFilters());
    }

    public function testDefinedRouteDoesNotExecuteInactiveCallback(): void
    {
        $calls = 0;
        $this->collection->get('normal', 'Newautorouting::getIndex');
        $this->collection->environment('development', static function () use (&$calls): void {
            $calls++;
        });

        $router = new Router($this->collection, service('request'));
        $this->assertSame('\\' . Newautorouting::class, $router->handle('normal'));
        $this->assertSame(0, $calls);
    }

    public function testAutoRoutedRequestExecutesInactiveCallbackOnce(): void
    {
        $calls = 0;
        $this->collection->environment('development', static function () use (&$calls): void {
            $calls++;
        });

        $router = new Router($this->collection, service('request'));
        $this->assertSame('\\' . Newautorouting::class, $router->handle('newautorouting'));
        $router->handle('newautorouting');
        $this->assertSame(1, $calls);
    }

    public function testCapturedCollectionCannotRegisterInactiveRoutes(): void
    {
        $routes = $this->collection;
        $routes->environment('development', static function () use ($routes): void {
            $routes->get('builder', 'Newautorouting::getIndex');
        });
        $this->assertSame([], $routes->getRoutes(Method::GET));
        $this->assertSame(['\\' . Newautorouting::class], $routes->getRegisteredControllers('*'));
    }

    public function testNestedEnvironmentsDoNotRegisterInactiveRoutes(): void
    {
        $this->collection->environment('development', static function (RouteCollection $routes): void {
            $routes->group('tools', ['namespace' => 'Tools'], static function (RouteCollection $routes): void {
                $routes->environment(ENVIRONMENT, static function (RouteCollection $routes): void {
                    $routes->get('builder', 'Builder::getIndex');
                });
                $routes->environment('other', static function (RouteCollection $routes): void {
                    $routes->get('other', 'Other::getIndex');
                });
            });
        });
        $this->assertSame([], $this->collection->getRoutes(Method::GET));
        $this->assertSame(['\\Tools\\Builder', '\\Tools\\Other'], $this->collection->getRegisteredControllers('*'));
    }

    public function testExceptionRestoresRegistrationAndGroupState(): void
    {
        try {
            $this->collection->environment('development', static function (RouteCollection $routes): void {
                $routes->group('tools', ['namespace' => 'Tools', 'filter' => 'auth'], static function (RouteCollection $routes): void {
                    $routes->get('builder', 'Builder::getIndex');

                    throw new RuntimeException('callback failed');
                });
            });
            $this->collection->getRegisteredControllers('*');
            $this->fail('The callback exception must propagate.');
        } catch (RuntimeException $exception) {
            $this->assertSame('callback failed', $exception->getMessage());
        }
        $this->collection->get('normal', 'Newautorouting::getIndex');
        $this->assertSame(['normal' => '\\' . Newautorouting::class . '::getIndex'], $this->collection->getRoutes(Method::GET));
        $this->assertSame([], $this->collection->getFiltersForRoute('normal'));
    }

    public function testOrdinaryAutoRoutingStillWorks(): void
    {
        $this->collection->environment('development', static function (RouteCollection $routes): void {
            $routes->get('builder', '\\Tools\\Builder::getIndex');
        });
        $router = new Router($this->collection, service('request'));
        $this->assertSame('\\' . Newautorouting::class, $router->handle('newautorouting'));
    }

    public function testAutoRoutingCanBeEnabledAfterEnvironmentDeclarations(): void
    {
        $this->collection->setAutoRoute(false);
        $this->collection->environment('development', static function (RouteCollection $routes): void {
            $routes->get('builder', 'Newautorouting::getIndex');
        });
        $this->collection->setAutoRoute(true);
        $router = new Router($this->collection, service('request'));
        $this->expectException(PageNotFoundException::class);
        $router->handle('newautorouting');
    }

    public function testEnvironmentDeclarationsAddedAfterRoutingAreProtected(): void
    {
        $router = new Router($this->collection, service('request'));
        $this->assertSame('\\' . Newautorouting::class, $router->handle('newautorouting'));

        $this->collection->environment('development', static function (RouteCollection $routes): void {
            $routes->get('builder', 'Newautorouting::getIndex');
        });
        $this->expectException(PageNotFoundException::class);

        $router->handle('newautorouting');
    }

    public function testDisabledAutoRoutingDoesNotExecuteInactiveCallback(): void
    {
        $this->collection->setAutoRoute(false);
        $calls = 0;
        $this->collection->environment('development', static function () use (&$calls): void {
            $calls++;
        });
        $router = new Router($this->collection, service('request'));

        try {
            $router->handle('newautorouting');
            $this->fail('Auto-routing must be disabled.');
        } catch (PageNotFoundException) {
            $this->assertSame(0, $calls);
        }
    }

    public function testLegacyModeDoesNotExecuteInactiveCallback(): void
    {
        config(Feature::class)->autoRoutesImproved = false;
        $calls                                     = 0;
        $this->collection->environment('development', static function () use (&$calls): void {
            $calls++;
        });
        $router = new Router($this->collection, service('request'));

        try {
            $router->handle('newautorouting');
        } catch (PageNotFoundException) {
            // The legacy auto-router may not find the method; only the callback matters.
        }

        $this->assertSame(0, $calls);
    }

    public function testInactiveCallbackIsCollectedOnlyOnce(): void
    {
        $calls = 0;
        $this->collection->environment('development', static function (RouteCollection $routes) use (&$calls): void {
            $calls++;
            $routes->get('builder', 'Newautorouting::getIndex');
        });

        $this->assertSame(['\\' . Newautorouting::class], $this->collection->getRegisteredControllers('*'));
        $this->collection->getRegisteredControllers('*');
        $this->assertSame(1, $calls);
    }

    public function testInactiveCallbackRetainsItsDeclarationContext(): void
    {
        $this->collection->group('tools', ['namespace' => 'Tools', 'filter' => 'auth'], static function (RouteCollection $routes): void {
            $routes->environment('development', static function (RouteCollection $routes): void {
                $routes->get('builder', 'Builder::getIndex');
            });
        });
        $this->collection->setDefaultNamespace('Other');

        $this->assertSame(['\\Tools\\Builder'], $this->collection->getRegisteredControllers('*'));
        $this->assertSame('Other\\', $this->collection->getDefaultNamespace());
        $this->collection->get('normal', 'Normal::getIndex');
        $this->assertSame(['normal' => '\\Other\\Normal::getIndex'], $this->collection->getRoutes(Method::GET));
        $this->assertSame([], $this->collection->getFiltersForRoute('normal'));
    }

    public function testInactiveCallbackDoesNotChangeSettings(): void
    {
        $this->collection->setHTTPVerb(Method::GET);
        $this->collection->set404Override('Tests\\Support\\Errors::show404');
        $this->collection->addPlaceholder('code', '[A-Z]{3}');
        $this->collection->environment('development', static function (RouteCollection $routes): void {
            $routes->setDefaultNamespace('Dev');
            $routes->setDefaultController('Dev');
            $routes->setDefaultMethod('dev');
            $routes->setTranslateURIDashes(true);
            $routes->set404Override('Tests\\Support\\Controllers\\Popcorn::pop');
            $routes->addPlaceholder('code', '[0-9]+');
            $routes->setDefaultConstraint('code');
            $routes->setPrioritize();
            $routes->useSupportedLocalesOnly(true);
            $routes->setHTTPVerb(Method::POST);
            $routes->get('builder', 'Builder::getIndex');
            $routes->setAutoRoute(false);
        });

        $this->assertSame(['\\Dev\\Builder'], $this->collection->getRegisteredControllers('*'));
        $this->assertSame('Tests\\Support\\Controllers\\', $this->collection->getDefaultNamespace());
        $this->assertSame('Home', $this->collection->getDefaultController());
        $this->assertSame('index', $this->collection->getDefaultMethod());
        $this->assertFalse($this->collection->shouldTranslateURIDashes());
        $this->assertSame('Tests\\Support\\Errors::show404', $this->collection->get404Override());
        $this->assertSame('[A-Z]{3}', $this->collection->getPlaceholders()['code']);
        $this->assertTrue($this->collection->shouldAutoRoute());
        $this->assertFalse($this->collection->shouldUseSupportedLocalesOnly());
        $this->assertSame(Method::GET, $this->collection->getHTTPVerb());

        $this->collection->resource('photos');
        $this->assertArrayHasKey('photos/(.*)', $this->collection->getRoutes(Method::GET));
    }

    public function testFailedInactiveCallbackDoesNotChangeSettings(): void
    {
        $this->collection->environment('development', static function (RouteCollection $routes): void {
            $routes->set404Override('Tests\\Support\\Controllers\\Popcorn::pop');
            $routes->setAutoRoute(false);

            throw new RuntimeException('callback failed');
        });

        try {
            $this->collection->getRegisteredControllers('*');
            $this->fail('The callback exception must propagate.');
        } catch (RuntimeException $exception) {
            $this->assertSame('callback failed', $exception->getMessage());
        }

        $this->assertNull($this->collection->get404Override());
        $this->assertTrue($this->collection->shouldAutoRoute());
    }

    #[DataProvider('provideDirectCallDoesNotExecuteInactiveCallbackWithoutAutoRoutesImproved')]
    public function testDirectCallDoesNotExecuteInactiveCallbackWithoutAutoRoutesImproved(bool $autoRoute, bool $autoRoutesImproved): void
    {
        $this->collection->setAutoRoute($autoRoute);
        config(Feature::class)->autoRoutesImproved = $autoRoutesImproved;

        $calls = 0;
        $this->collection->environment('development', static function (RouteCollection $routes) use (&$calls): void {
            $calls++;
            $routes->get('builder', 'Newautorouting::getIndex');
        });

        $this->assertSame([], $this->collection->getRegisteredControllers('*'));
        $this->assertSame(0, $calls);

        // The callback stays pending until Auto Routing (Improved) is enabled.
        $this->collection->setAutoRoute(true);
        config(Feature::class)->autoRoutesImproved = true;

        $this->assertSame(['\\' . Newautorouting::class], $this->collection->getRegisteredControllers('*'));
    }

    /**
     * @return iterable<string, array{bool, bool}>
     */
    public static function provideDirectCallDoesNotExecuteInactiveCallbackWithoutAutoRoutesImproved(): iterable
    {
        yield 'auto-routing disabled' => [false, true];

        yield 'legacy auto-routing' => [true, false];
    }

    public function testFailedCallbackDoesNotAccumulateHandlers(): void
    {
        $this->collection->get('normal', 'Newautorouting::getIndex');
        $this->collection->environment('development', static function (RouteCollection $routes): void {
            $routes->get('builder', '\\Tools\\Builder::getIndex');

            throw new RuntimeException('callback failed');
        });

        for ($i = 0; $i < 3; $i++) {
            try {
                $this->collection->getRegisteredControllers('*');
                $this->fail('The callback exception must propagate.');
            } catch (RuntimeException $exception) {
                $this->assertSame('callback failed', $exception->getMessage());
            }
        }

        $this->assertSame(
            ['\\' . Newautorouting::class . '::getIndex'],
            $this->getPrivateProperty($this->collection, 'definedHandlers'),
        );
    }

    public function testFailedCallbackRemainsPendingUntilReset(): void
    {
        $calls = 0;
        $this->collection->environment('development', static function () use (&$calls): void {
            $calls++;

            throw new RuntimeException('callback failed');
        });

        for ($i = 0; $i < 2; $i++) {
            try {
                $this->collection->getRegisteredControllers('*');
                $this->fail('An incomplete controller list must not be returned.');
            } catch (RuntimeException $exception) {
                $this->assertSame('callback failed', $exception->getMessage());
            }
        }

        $this->assertSame(2, $calls);
        $this->collection->resetRoutes();
        $this->assertSame([], $this->collection->getRegisteredControllers('*'));
        $this->assertSame(2, $calls);
    }

    public function testFailedCallbackDoesNotAccumulateNestedCallbacks(): void
    {
        $nestedCalls = 0;
        $this->collection->environment('development', static function (RouteCollection $routes) use (&$nestedCalls): void {
            static $attempt = 0;

            $attempt++;
            $routes->environment('other', static function (RouteCollection $routes) use (&$nestedCalls): void {
                $nestedCalls++;
                $routes->get('builder', 'Newautorouting::getIndex');
            });

            if ($attempt < 3) {
                throw new RuntimeException('callback failed');
            }
        });

        for ($i = 0; $i < 2; $i++) {
            try {
                $this->collection->getRegisteredControllers('*');
                $this->fail('The callback exception must propagate.');
            } catch (RuntimeException $exception) {
                $this->assertSame('callback failed', $exception->getMessage());
            }
        }

        $this->assertSame(['\\' . Newautorouting::class], $this->collection->getRegisteredControllers('*'));
        $this->assertSame(1, $nestedCalls);
    }
}
