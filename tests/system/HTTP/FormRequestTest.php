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

use CodeIgniter\Config\Services;
use CodeIgniter\Exceptions\RuntimeException;
use CodeIgniter\Input\ValidatedInput;
use CodeIgniter\Superglobals;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\Mock\MockCodeIgniter;
use Config\App;
use Override;
use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\Support\Controllers\FormRequestController;
use Tests\Support\HTTP\Requests\ValidPostFormRequest;

/**
 * @internal
 */
#[BackupGlobals(true)]
#[Group('Others')]
final class FormRequestTest extends CIUnitTestCase
{
    private MockCodeIgniter $codeigniter;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->resetServices();
        Services::injectMock('superglobals', new Superglobals(get: [], post: []));
        service('superglobals')->setServer('REQUEST_METHOD', 'POST');
        service('superglobals')->setServer('SERVER_PROTOCOL', 'HTTP/1.1');
        service('superglobals')->setServer('SERVER_NAME', 'example.com');
        service('superglobals')->setServer('HTTP_HOST', 'example.com');
        /** @var Response $response */
        $response = service('response');
        $response->pretend(true);
        $this->codeigniter = new MockCodeIgniter(new App());
    }

    #[Override]
    protected function tearDown(): void
    {
        parent::tearDown();

        $this->resetServices();
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * Creates an IncomingRequest.
     * POST data must be set on the superglobals BEFORE calling this.
     */
    private function makeRequest(?string $body = null): IncomingRequest
    {
        $config = new App();

        return new IncomingRequest($config, new SiteURI($config), $body, new UserAgent());
    }

    /**
     * Returns a concrete FormRequest subclass instance that requires
     * 'title' (required|min_length[3]) and 'body' (required).
     */
    private function makeFormRequest(IncomingRequest $request): FormRequest
    {
        return new class ($request) extends FormRequest {
            #[Override]
            public function rules(): array
            {
                return [
                    'title' => 'required|min_length[3]',
                    'body'  => 'required',
                ];
            }
        };
    }

    /**
     * Injects a router pointing at FormRequestController::$method
     * for the given URI, then runs the app and returns the response.
     */
    private function runRequest(string $uri, string $method, string $httpMethod = 'GET'): ResponseInterface
    {
        $superglobals = service('superglobals');
        $superglobals->setServer('REQUEST_METHOD', $httpMethod);
        $superglobals->setServer('REQUEST_URI', $uri);
        $superglobals->setServer('SCRIPT_NAME', '/index.php');
        $superglobals->setServer('argv', ['index.php', ltrim($uri, '/')]);
        $superglobals->setServer('argc', 2);

        $routes = service('routes');
        $routes->setAutoRoute(false);
        $routes->add(ltrim($uri, '/'), '\\' . FormRequestController::class . '::' . $method);

        $router = service('router', $routes, service('incomingrequest'));
        Services::injectMock('router', $router);

        return $this->codeigniter->run(null, true);
    }

    // -------------------------------------------------------------------------
    // Default behaviours
    // -------------------------------------------------------------------------

    public function testDefaultMessagesReturnsEmptyArray(): void
    {
        $formRequest = $this->makeFormRequest($this->makeRequest());

        $this->assertSame([], $formRequest->messages());
    }

    public function testDefaultAuthorizeReturnsTrue(): void
    {
        $formRequest = $this->makeFormRequest($this->makeRequest());

        $this->assertTrue($formRequest->isAuthorized());
    }

    public function testConstructorThrowsWhenFallbackRequestIsNotIncomingRequest(): void
    {
        Services::injectMock('request', new CLIRequest(new App()));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('requires an IncomingRequest instance, got CodeIgniter\HTTP\CLIRequest.');

        new class () extends FormRequest {
            #[Override]
            public function rules(): array
            {
                return [];
            }
        };
    }

    public function testGetValidatedReturnsEmptyArrayBeforeResolution(): void
    {
        $formRequest = $this->makeFormRequest($this->makeRequest());

        $this->assertSame([], $formRequest->getValidated());
    }

    // -------------------------------------------------------------------------
    // Successful resolution
    // -------------------------------------------------------------------------

    public function testResolveRequestPassesWithValidData(): void
    {
        service('superglobals')->setPost('title', 'Hello World');
        service('superglobals')->setPost('body', 'Some body text');

        $formRequest = $this->makeFormRequest($this->makeRequest());
        $this->assertNotInstanceOf(ResponseInterface::class, $formRequest->resolveRequest());

        $this->assertSame(
            ['title' => 'Hello World', 'body' => 'Some body text'],
            $formRequest->getValidated(),
        );
    }

    public function testResolveRequestIgnoresExistingValidationErrors(): void
    {
        $validation = service('validation');
        $validation->setError('email', 'Invalid email.');

        service('superglobals')->setPost('title', 'Hello World');
        service('superglobals')->setPost('body', 'Some body text');

        $formRequest = $this->makeFormRequest($this->makeRequest());

        $this->assertNull($formRequest->resolveRequest());
        $this->assertSame(['email' => 'Invalid email.'], $validation->getErrors());
    }

    public function testResolveRequestPreservesSharedValidationRulesAndData(): void
    {
        $validation = service('validation')->setRules(['page' => 'required|integer']);
        $this->assertTrue($validation->run(['page' => '2']));
        $rules = $validation->getRules();

        service('superglobals')->setPost('title', 'Hello World');
        service('superglobals')->setPost('body', 'Some body text');

        $formRequest = $this->makeFormRequest($this->makeRequest());

        $this->assertNull($formRequest->resolveRequest());
        $this->assertSame($rules, $validation->getRules());
        $this->assertSame(['page' => '2'], $validation->getValidated());
    }

    public function testGetValidatedReturnsOnlyFieldsCoveredByRules(): void
    {
        service('superglobals')->setPost('title', 'Hello World');
        service('superglobals')->setPost('body', 'Some body text');
        service('superglobals')->setPost('extra_field', 'should be excluded');

        $formRequest = $this->makeFormRequest($this->makeRequest());
        $formRequest->resolveRequest();

        $validated = $formRequest->getValidated();

        $this->assertArrayHasKey('title', $validated);
        $this->assertArrayHasKey('body', $validated);
        $this->assertArrayNotHasKey('extra_field', $validated);
    }

    public function testGetValidatedReturnsNestedValidatedData(): void
    {
        service('superglobals')->setPost('post', [
            'title' => 'Hello World',
            'meta'  => [
                'slug' => 'hello-world',
            ],
        ]);

        $formRequest = new class ($this->makeRequest()) extends FormRequest {
            #[Override]
            public function rules(): array
            {
                return [
                    'post.title'     => 'required',
                    'post.meta.slug' => 'required',
                ];
            }
        };

        $formRequest->resolveRequest();

        $this->assertSame(
            [
                'post' => [
                    'title' => 'Hello World',
                    'meta'  => [
                        'slug' => 'hello-world',
                    ],
                ],
            ],
            $formRequest->getValidated(),
        );
    }

    public function testGetValidatedReturnsNullValidatedField(): void
    {
        service('superglobals')->setServer('CONTENT_TYPE', 'application/json');

        $formRequest = new class ($this->makeRequest('{"note":null}')) extends FormRequest {
            #[Override]
            public function rules(): array
            {
                return ['note' => 'permit_empty'];
            }
        };

        $formRequest->resolveRequest();

        $this->assertSame(['note' => null], $formRequest->getValidated());
    }

    public function testGetValidatedInputReturnsValidatedInputObject(): void
    {
        service('superglobals')->setPost('title', 'Hello World');
        service('superglobals')->setPost('body', 'Some body text');

        $formRequest = new ValidPostFormRequest($this->makeRequest());
        $formRequest->resolveRequest();

        $input = $formRequest->getValidatedInput();

        $this->assertInstanceOf(ValidatedInput::class, $input);
        $this->assertSame('Hello World', $input->get('title'));
    }

    // -------------------------------------------------------------------------
    // prepareForValidation hook
    // -------------------------------------------------------------------------

    public function testPrepareForValidationIsCalledBeforeValidation(): void
    {
        service('superglobals')->setPost('title', 'Hi'); // Too short - min_length[3] would normally fail.

        // This FormRequest normalises the title in prepareForValidation so it passes.
        $formRequest = new class ($this->makeRequest()) extends FormRequest {
            public static bool $prepareCalled = false;

            #[Override]
            public function rules(): array
            {
                return ['title' => 'required|min_length[3]'];
            }

            #[Override]
            protected function prepareForValidation(array $data): array
            {
                self::$prepareCalled = true;
                // Extend the title so it meets the min_length rule.
                $data['title'] = 'Hi extended';

                return $data;
            }
        };

        $this->assertNotInstanceOf(ResponseInterface::class, $formRequest->resolveRequest());

        $this->assertTrue($formRequest::$prepareCalled);
        $this->assertSame('Hi extended', $formRequest->getValidated()['title']);
    }

    // -------------------------------------------------------------------------
    // Empty string conversion
    // -------------------------------------------------------------------------

    public function testEmptyStringsArePreservedByDefault(): void
    {
        service('superglobals')->setPost('note', '');

        $formRequest = new class ($this->makeRequest()) extends FormRequest {
            #[Override]
            public function rules(): array
            {
                return ['note' => 'permit_null|string'];
            }
        };

        $this->assertNull($formRequest->resolveRequest());
        $this->assertSame(['note' => ''], $formRequest->getValidated());
    }

    public function testEmptyStringsAsNullConvertsOnlySelectedFieldsAfterPreparation(): void
    {
        service('superglobals')->setPostArray(['age' => '  ', 'note' => '']);

        $request     = $this->makeRequest();
        $formRequest = new class ($request) extends FormRequest {
            protected array $emptyStringsAsNull = ['age', 'rating'];

            #[Override]
            public function rules(): array
            {
                return [
                    'age'    => 'field_exists|permit_null|valid_integer',
                    'rating' => 'permit_null|valid_float',
                    'note'   => 'permit_null|string',
                ];
            }

            #[Override]
            protected function prepareForValidation(array $data): array
            {
                $data['age'] = trim($data['age']);

                return $data;
            }
        };

        $this->assertNull($formRequest->resolveRequest());
        $this->assertSame(['age' => null, 'note' => ''], $formRequest->getValidated());
        $this->assertSame('  ', $request->getPost('age'));

        $input = $formRequest->getValidatedInput();
        $this->assertTrue($input->has('age'));
        $this->assertNull($input->integer('age', 7));
        $this->assertFalse($input->has('rating'));
    }

    public function testEmptyStringsAsNullSupportsNestedJsonFields(): void
    {
        service('superglobals')->setServer('CONTENT_TYPE', 'application/json');
        $request = $this->makeRequest('{"items":[{"quantity":""},{},{"quantity":"0"}]}');

        $formRequest = new class ($request) extends FormRequest {
            protected array $emptyStringsAsNull = ['items.*.quantity'];

            #[Override]
            public function rules(): array
            {
                return ['items.*.quantity' => 'permit_null|valid_integer'];
            }
        };

        $this->assertNull($formRequest->resolveRequest());
        $this->assertSame(
            ['items' => [0 => ['quantity' => null], 2 => ['quantity' => '0']]],
            $formRequest->getValidated(),
        );
    }

    public function testEmptyStringsAsNullCanExtendConfiguredFieldsForCustomData(): void
    {
        $formRequest = new class ($this->makeRequest()) extends FormRequest {
            protected array $emptyStringsAsNull = ['age'];

            #[Override]
            protected function validationData(): array
            {
                return ['age' => '', 'rating' => ''];
            }

            #[Override]
            protected function emptyStringsAsNull(): array
            {
                return [...parent::emptyStringsAsNull(), 'rating'];
            }

            #[Override]
            public function rules(): array
            {
                return [
                    'age'    => 'permit_null|valid_integer',
                    'rating' => 'permit_null|valid_float',
                ];
            }
        };

        $this->assertNull($formRequest->resolveRequest());
        $this->assertSame(['age' => null, 'rating' => null], $formRequest->getValidated());
    }

    public function testEmptyStringsAsNullCanDisableConversionForJson(): void
    {
        service('superglobals')->setServer('CONTENT_TYPE', 'application/json');

        $formRequest = new class ($this->makeRequest('{"age":""}')) extends FormRequest {
            protected array $emptyStringsAsNull = ['age'];

            #[Override]
            protected function emptyStringsAsNull(): array
            {
                return $this->request->is('json') ? [] : parent::emptyStringsAsNull();
            }

            #[Override]
            public function rules(): array
            {
                return ['age' => 'permit_null|valid_integer'];
            }
        };

        $response = $formRequest->resolveRequest();

        $this->assertInstanceOf(ResponseInterface::class, $response);
        $this->assertSame(422, $response->getStatusCode());
        $this->assertArrayHasKey('age', json_decode($response->getBody(), true)['errors']);
    }

    #[RunInSeparateProcess]
    public function testEmptyStringsAsNullPreservesClearedFieldsInOldInput(): void
    {
        /** @var array<string, mixed> $_SESSION */
        $_SESSION = [];

        service('superglobals')->setPost('age', '');

        $formRequest = new class ($this->makeRequest()) extends FormRequest {
            protected array $emptyStringsAsNull = ['age'];

            #[Override]
            public function rules(): array
            {
                return [
                    'age'   => 'permit_null|valid_integer',
                    'title' => 'required',
                ];
            }
        };

        $this->assertInstanceOf(RedirectResponse::class, $formRequest->resolveRequest());
        $this->assertSame(['title'], array_keys($_SESSION['_ci_validation_errors']));
        $this->assertSame('', old('age', '7', false));
        $this->assertSame([], $formRequest->getValidated());
    }

    // -------------------------------------------------------------------------
    // Validation failure
    // -------------------------------------------------------------------------

    #[RunInSeparateProcess]
    public function testFailedValidationFlashesErrorsToSession(): void
    {
        /** @var array<string, mixed> $_SESSION */
        $_SESSION = [];

        // No POST data - both required rules will fail and the default
        // failedValidation() should flash errors to _ci_validation_errors.
        $formRequest = $this->makeFormRequest($this->makeRequest());
        $formRequest->resolveRequest();

        $this->assertArrayHasKey('_ci_validation_errors', $_SESSION);
        $this->assertArrayHasKey('title', $_SESSION['_ci_validation_errors']);
        $this->assertArrayHasKey('body', $_SESSION['_ci_validation_errors']);
    }

    #[RunInSeparateProcess]
    public function testValidationRedirectUsesConfiguredPathForInvalidQuery(): void
    {
        $_SESSION = [];
        helper('form');
        service('superglobals')->setServer('REQUEST_METHOD', Method::GET)->setGet('page', ' invalid ');
        service('session')->set('_ci_previous_url', site_url('search?page=invalid'));

        $formRequest = new class ($this->makeRequest()) extends FormRequest {
            protected ?string $redirectTo = '/search';

            #[Override]
            public function rules(): array
            {
                return ['page' => 'if_exist|integer'];
            }

            #[Override]
            protected function prepareForValidation(array $data): array
            {
                $data['page'] = trim($data['page']);

                return $data;
            }
        };

        $response = $formRequest->resolveRequest();

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame(site_url('search'), $response->getHeaderLine('Location'));
        $this->assertArrayHasKey('page', validation_errors());
        $this->assertSame('invalid', old('page'));
    }

    #[RunInSeparateProcess]
    public function testValidationRedirectCanTargetANamedRoute(): void
    {
        $_SESSION = [];
        helper('form');
        service('routes')->get('posts/(:num)/edit', 'Posts::edit/$1', ['as' => 'edit_post']);
        service('superglobals')->setPost('title', 'Hello World');

        $formRequest = new class ($this->makeRequest()) extends ValidPostFormRequest {
            protected ?string $redirectTo = '/posts';

            #[Override]
            protected function validationRedirect(): RedirectResponse
            {
                return redirect()->route('edit_post', [42]);
            }
        };

        $response = $formRequest->resolveRequest();

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame(303, $response->getStatusCode());
        $this->assertSame(site_url('posts/42/edit'), $response->getHeaderLine('Location'));
        $this->assertArrayHasKey('body', validation_errors());
        $this->assertSame('Hello World', old('title'));
    }

    public function testValidationRedirectIsSkippedWhenJsonIsPreferred(): void
    {
        service('superglobals')
            ->setServer('REQUEST_METHOD', Method::GET)
            ->setServer('HTTP_ACCEPT', 'application/json');

        $formRequest = new class ($this->makeRequest()) extends ValidPostFormRequest {
            #[Override]
            protected function validationRedirect(): RedirectResponse
            {
                throw new RuntimeException('Unexpected validation redirect.');
            }
        };

        $response = $formRequest->resolveRequest();

        $this->assertInstanceOf(ResponseInterface::class, $response);
        $this->assertSame(422, $response->getStatusCode());
        $this->assertFalse($response->hasHeader('Location'));
        $this->assertArrayHasKey('title', json_decode($response->getBody(), true)['errors']);
    }

    #[RunInSeparateProcess]
    public function testFailedValidationFlashesOnlyFormRequestErrors(): void
    {
        $_SESSION = [];
        helper('form');

        $validation = service('validation');
        $validation->setError('email', 'Invalid email.');

        service('superglobals')->setPost('title', 'Hello World');
        $formRequest = $this->makeFormRequest($this->makeRequest());

        $this->assertInstanceOf(RedirectResponse::class, $formRequest->resolveRequest());
        $this->assertSame(['body'], array_keys(validation_errors()));
        $this->assertSame('Hello World', old('title'));
        $this->assertSame(['email' => 'Invalid email.'], $validation->getErrors());
    }

    public function testResolveRequestReturnsResponseOnInvalidData(): void
    {
        // No POST data - both required rules will fail.
        $formRequest = $this->makeFormRequest($this->makeRequest());

        $response = $formRequest->resolveRequest();

        $this->assertInstanceOf(ResponseInterface::class, $response);
    }

    public function testValidationDataCanStopProcessingBeforePreparationAndRules(): void
    {
        $formRequest = new class ($this->makeRequest()) extends FormRequest {
            #[Override]
            protected function validationData(): ResponseInterface
            {
                return service('response')->setStatusCode(415);
            }

            #[Override]
            protected function prepareForValidation(array $data): array
            {
                throw new RuntimeException('Unexpected input preparation.');
            }

            #[Override]
            public function rules(): array
            {
                throw new RuntimeException('Unexpected validation.');
            }
        };

        $response = $formRequest->resolveRequest();

        $this->assertSame(service('response'), $response);
        $this->assertSame(415, $response->getStatusCode());
        $this->assertSame([], $formRequest->getValidated());
    }

    public function testValidationRedirectPreservesResponseCookies(): void
    {
        service('response')->setCookie('test_cookie', 'updated');

        $response = $this->makeFormRequest($this->makeRequest())->resolveRequest();

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertTrue($response->hasCookie('test_cookie', 'updated'));
    }

    public function testValidationRedirectKeepsOwnCookiesWhenSharedResponseHasNone(): void
    {
        redirect()->setCookie('redirect_cookie', 'original');

        $response = $this->makeFormRequest($this->makeRequest())->resolveRequest();

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertTrue($response->hasCookie('redirect_cookie', 'original'));
    }

    public function testValidationRedirectMergesOwnAndResponseCookies(): void
    {
        redirect()->setCookie('own', 'one');
        service('response')->setCookie('shared', 'two');

        $response = $this->makeFormRequest($this->makeRequest())->resolveRequest();

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertTrue($response->hasCookie('own', 'one'));
        $this->assertTrue($response->hasCookie('shared', 'two'));
    }

    public function testValidationRedirectPrefersResponseCookieOnCollision(): void
    {
        redirect()->setCookie('test_cookie', 'stale');
        service('response')->setCookie('test_cookie', 'updated');

        $response = $this->makeFormRequest($this->makeRequest())->resolveRequest();

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertTrue($response->hasCookie('test_cookie', 'updated'));
        $this->assertFalse($response->hasCookie('test_cookie', 'stale'));
    }

    public function testValidationRedirectDoesNotInitializeAnEmptyCookieStore(): void
    {
        $response = $this->makeFormRequest($this->makeRequest())->resolveRequest();

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertNull($this->getPrivateProperty($response, 'cookieStore'));
    }

    public function testFailedValidationResponseContainsErrors(): void
    {
        service('superglobals')->setServer('CONTENT_TYPE', 'application/json');

        $formRequest = new class ($this->makeRequest('{}')) extends FormRequest {
            #[Override]
            public function rules(): array
            {
                return ['title' => 'required'];
            }
        };

        $response = $formRequest->resolveRequest();

        $this->assertInstanceOf(ResponseInterface::class, $response);
        $this->assertSame(422, $response->getStatusCode());

        $body = json_decode($response->getBody(), true);
        $this->assertArrayHasKey('title', $body['errors']);
    }

    public function testResolveRequestReturns422ForJsonRequest(): void
    {
        service('superglobals')->setServer('CONTENT_TYPE', 'application/json');
        $original = service('response');
        $original->setCookie('test_cookie', 'updated');
        // Body is an empty JSON object - no fields provided.
        $formRequest = $this->makeFormRequest($this->makeRequest('{}'));

        $response = $formRequest->resolveRequest();

        $this->assertSame($original, $response);
        $this->assertInstanceOf(ResponseInterface::class, $response);
        $this->assertSame(422, $response->getStatusCode());
        $this->assertTrue($response->hasCookie('test_cookie', 'updated'));
    }

    public function testResolveRequestUsesQueryRawBody(): void
    {
        service('superglobals')
            ->setServer('REQUEST_METHOD', Method::QUERY)
            ->setServer('CONTENT_TYPE', 'application/x-www-form-urlencoded');

        $formRequest = $this->makeFormRequest($this->makeRequest('title=Hello&body=World'));

        $response = $formRequest->resolveRequest();

        $this->assertNotInstanceOf(ResponseInterface::class, $response);
        $this->assertSame([
            'title' => 'Hello',
            'body'  => 'World',
        ], $formRequest->getValidated());
    }

    public function testResolveRequestReturns422WhenJsonIsPreferred(): void
    {
        service('superglobals')->setServer('HTTP_ACCEPT', 'application/json');
        $formRequest = $this->makeFormRequest($this->makeRequest());

        $response = $formRequest->resolveRequest();

        $this->assertInstanceOf(ResponseInterface::class, $response);
        $this->assertSame(422, $response->getStatusCode());

        $body = json_decode($response->getBody(), true);
        $this->assertArrayHasKey('errors', $body);
        $this->assertArrayHasKey('title', $body['errors']);
    }

    public function testResolveRequestRedirectsForAjaxRequest(): void
    {
        service('superglobals')->setServer('HTTP_X_REQUESTED_WITH', 'XMLHttpRequest');
        $formRequest = $this->makeFormRequest($this->makeRequest());

        $response = $formRequest->resolveRequest();

        $this->assertInstanceOf(ResponseInterface::class, $response);
        $this->assertSame(303, $response->getStatusCode());
    }

    public function testResolveRequestReturns422ForAjaxRequestThatPrefersJson(): void
    {
        service('superglobals')->setServer('HTTP_ACCEPT', 'application/json');
        service('superglobals')->setServer('HTTP_X_REQUESTED_WITH', 'XMLHttpRequest');
        $formRequest = $this->makeFormRequest($this->makeRequest());

        $response = $formRequest->resolveRequest();

        $this->assertInstanceOf(ResponseInterface::class, $response);
        $this->assertSame(422, $response->getStatusCode());
    }

    public function testResolveRequestRedirectsForWildcardAcceptHeader(): void
    {
        service('superglobals')->setServer('HTTP_ACCEPT', '*/*');
        $formRequest = $this->makeFormRequest($this->makeRequest());

        $response = $formRequest->resolveRequest();

        $this->assertInstanceOf(ResponseInterface::class, $response);
        $this->assertSame(303, $response->getStatusCode());
    }

    public function testPreparedValidationDataIsPassedToFailedValidationWithoutPreparingAgain(): void
    {
        service('superglobals')->setPost('title', ' Hello World ');

        $formRequest = new class ($this->makeRequest()) extends FormRequest {
            public int $prepareCount = 0;

            /**
             * @var array<string, mixed>
             */
            public array $preparedData = [];

            #[Override]
            public function rules(): array
            {
                return [
                    'title' => 'required',
                    'body'  => 'required',
                ];
            }

            #[Override]
            protected function prepareForValidation(array $data): array
            {
                $this->prepareCount++;
                $data['title'] = trim($data['title'] ?? '');

                return $data;
            }

            #[Override]
            protected function failedValidation(array $errors, array $preparedData): ResponseInterface
            {
                $this->preparedData = $preparedData;

                return service('response')->setStatusCode(422)->setJSON(['errors' => $errors]);
            }
        };

        $formRequest->resolveRequest();

        $this->assertSame(1, $formRequest->prepareCount);
        $this->assertSame(['title' => 'Hello World'], $formRequest->preparedData);
    }

    #[RunInSeparateProcess]
    public function testDefaultFailedValidationFlashesPreparedValidationDataAsOldInput(): void
    {
        /** @var array<string, mixed> $_SESSION */
        $_SESSION = [];

        service('superglobals')->setPost('title', ' Hello World ');

        $formRequest = new class ($this->makeRequest()) extends FormRequest {
            #[Override]
            public function rules(): array
            {
                return [
                    'title' => 'required',
                    'body'  => 'required',
                ];
            }

            #[Override]
            protected function prepareForValidation(array $data): array
            {
                $data['title'] = trim($data['title'] ?? '');

                return $data;
            }
        };

        $formRequest->resolveRequest();

        $this->assertSame(['title' => 'Hello World'], $_SESSION['_ci_old_input']['post']);
    }

    #[RunInSeparateProcess]
    public function testDefaultFailedValidationFlashesPreparedGetDataAsOldInput(): void
    {
        /** @var array<string, mixed> $_SESSION */
        $_SESSION = [];

        service('superglobals')->setServer('REQUEST_METHOD', 'GET');
        service('superglobals')->setGet('title', ' Hello World ');
        service('session')->set('_ci_previous_url', site_url('posts'));

        $formRequest = new class ($this->makeRequest()) extends FormRequest {
            #[Override]
            public function rules(): array
            {
                return [
                    'title' => 'required',
                    'body'  => 'required',
                ];
            }

            #[Override]
            protected function prepareForValidation(array $data): array
            {
                $data['title'] = trim($data['title'] ?? '');

                return $data;
            }
        };

        $response = $formRequest->resolveRequest();

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame(site_url('posts'), $response->getHeaderLine('Location'));
        $this->assertSame(['title' => 'Hello World'], $_SESSION['_ci_old_input']['get']);
        $this->assertSame([], $_SESSION['_ci_old_input']['post']);
    }

    #[RunInSeparateProcess]
    public function testDefaultFailedValidationPreservesGetDataWhenPostDataIsPrepared(): void
    {
        /** @var array<string, mixed> $_SESSION */
        $_SESSION = [];

        service('superglobals')->setGet('category', '2');
        service('superglobals')->setPost('title', ' Hello World ');

        $formRequest = new class ($this->makeRequest()) extends FormRequest {
            #[Override]
            public function rules(): array
            {
                return [
                    'title' => 'required',
                    'body'  => 'required',
                ];
            }

            #[Override]
            protected function prepareForValidation(array $data): array
            {
                $data['title'] = trim($data['title'] ?? '');

                return $data;
            }
        };

        $formRequest->resolveRequest();

        $this->assertSame(['category' => '2'], $_SESSION['_ci_old_input']['get']);
        $this->assertSame(['title' => 'Hello World'], $_SESSION['_ci_old_input']['post']);
    }

    // -------------------------------------------------------------------------
    // Authorization failure
    // -------------------------------------------------------------------------

    public function testResolveRequestReturns403WhenUnauthorized(): void
    {
        $formRequest = new class ($this->makeRequest()) extends FormRequest {
            #[Override]
            public function rules(): array
            {
                return [];
            }

            #[Override]
            public function isAuthorized(): bool
            {
                return false;
            }
        };

        $response = $formRequest->resolveRequest();

        $this->assertInstanceOf(ResponseInterface::class, $response);
        $this->assertSame(403, $response->getStatusCode());
    }

    public function testAuthorizationIsCheckedBeforeValidation(): void
    {
        // Use a static property to record call order without needing a custom constructor.
        $formRequest = new class ($this->makeRequest()) extends FormRequest {
            /**
             * @var list<string>
             */
            public static array $order = [];

            #[Override]
            public function rules(): array
            {
                return ['title' => 'required'];
            }

            #[Override]
            public function isAuthorized(): bool
            {
                self::$order[] = 'authorize';

                return false;
            }

            #[Override]
            protected function prepareForValidation(array $data): array
            {
                self::$order[] = 'prepare';

                return $data;
            }

            #[Override]
            protected function emptyStringsAsNull(): array
            {
                self::$order[] = 'convert';

                return ['title'];
            }
        };

        $formRequest->resolveRequest();

        // isAuthorized() must fire before prepareForValidation(); validation never runs.
        $this->assertSame(['authorize'], $formRequest::$order);
    }

    // -------------------------------------------------------------------------
    // Custom overrides
    // -------------------------------------------------------------------------

    public function testValidationDataOverrideIsUsed(): void
    {
        // No POST data at all - but validationData() supplies its own.
        $formRequest = new class ($this->makeRequest()) extends FormRequest {
            #[Override]
            public function rules(): array
            {
                return ['title' => 'required|min_length[3]'];
            }

            #[Override]
            protected function validationData(): array
            {
                return ['title' => 'Injected Title'];
            }
        };

        $this->assertNotInstanceOf(ResponseInterface::class, $formRequest->resolveRequest());

        $this->assertSame('Injected Title', $formRequest->getValidated()['title']);
    }

    public function testCustomFailedValidationIsRespected(): void
    {
        $formRequest = new class ($this->makeRequest()) extends FormRequest {
            public static bool $called = false;

            #[Override]
            public function rules(): array
            {
                return ['title' => 'required'];
            }

            #[Override]
            protected function failedValidation(array $errors, array $preparedData): ResponseInterface
            {
                self::$called = true;

                return service('response')->setStatusCode(422)->setJSON(['errors' => $errors]);
            }
        };

        $response = $formRequest->resolveRequest();

        $this->assertInstanceOf(ResponseInterface::class, $response);
        $this->assertTrue($formRequest::$called);
    }

    public function testCustomFailedAuthorizationIsRespected(): void
    {
        $formRequest = new class ($this->makeRequest()) extends FormRequest {
            public static bool $called = false;

            #[Override]
            public function rules(): array
            {
                return [];
            }

            #[Override]
            public function isAuthorized(): bool
            {
                return false;
            }

            #[Override]
            protected function failedAuthorization(): ResponseInterface
            {
                self::$called = true;

                return service('response')->setStatusCode(403);
            }
        };

        $response = $formRequest->resolveRequest();

        $this->assertInstanceOf(ResponseInterface::class, $response);
        $this->assertTrue($formRequest::$called);
    }

    // -------------------------------------------------------------------------
    // Integration: BC - methods without FormRequest are unaffected
    // -------------------------------------------------------------------------

    #[RunInSeparateProcess]
    public function testControllerMethodWithoutFormRequestReceivesRouteParam(): void
    {
        $superglobals = service('superglobals');
        $superglobals->setServer('REQUEST_METHOD', 'GET');
        $superglobals->setServer('REQUEST_URI', '/items/42');
        $superglobals->setServer('SCRIPT_NAME', '/index.php');
        $superglobals->setServer('argv', ['index.php', 'items/42']);
        $superglobals->setServer('argc', 2);

        $routes = service('routes');
        $routes->setAutoRoute(false);
        $routes->add('items/(:segment)', '\\' . FormRequestController::class . '::show/$1');

        $router = service('router', $routes, service('incomingrequest'));
        Services::injectMock('router', $router);

        $response = $this->codeigniter->run(null, true);
        $this->assertInstanceOf(ResponseInterface::class, $response);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('item-42', (string) $response->getBody());
    }

    // -------------------------------------------------------------------------
    // Integration: valid FormRequest
    // -------------------------------------------------------------------------

    #[RunInSeparateProcess]
    public function testValidFormRequestInjectedAndControllerReceivesValidatedData(): void
    {
        service('superglobals')->setPost('title', 'My Post');
        service('superglobals')->setPost('body', 'Post content here');

        $response = $this->runRequest('/posts', 'store', 'POST');

        $this->assertSame(200, $response->getStatusCode());

        $body = json_decode((string) $response->getBody(), true);
        $this->assertArrayHasKey('title', $body, 'Existing keys are: ' . implode(', ', array_keys($body)));
        $this->assertSame('My Post', $body['title']);
        $this->assertArrayHasKey('body', $body, 'Existing keys are: ' . implode(', ', array_keys($body)));
        $this->assertSame('Post content here', $body['body']);
    }

    #[RunInSeparateProcess]
    public function testRouteParamAndFormRequestBothReachController(): void
    {
        service('superglobals')->setPost('title', 'Updated Title');
        service('superglobals')->setPost('body', 'Updated body content');

        $superglobals = service('superglobals');
        $superglobals->setServer('REQUEST_METHOD', 'POST');
        $superglobals->setServer('REQUEST_URI', '/posts/99');
        $superglobals->setServer('SCRIPT_NAME', '/index.php');
        $superglobals->setServer('argv', ['index.php', 'posts/99']);
        $superglobals->setServer('argc', 2);

        $routes = service('routes');
        $routes->setAutoRoute(false);
        $routes->add('posts/(:segment)', '\\' . FormRequestController::class . '::update/$1');

        $router = service('router', $routes, service('incomingrequest'));
        Services::injectMock('router', $router);

        $response = $this->codeigniter->run(null, true);
        $this->assertInstanceOf(ResponseInterface::class, $response);

        $this->assertSame(200, $response->getStatusCode());

        $body = json_decode((string) $response->getBody(), true);
        $this->assertArrayHasKey('id', $body, 'Existing keys are: ' . implode(', ', array_keys($body)));
        $this->assertSame('99', $body['id']);
        $this->assertSame('Updated Title', $body['data']['title']);
        $this->assertSame('Updated body content', $body['data']['body']);
    }

    #[RunInSeparateProcess]
    public function testOptionalTrailingParamReceivesDefaultWhenSegmentAbsent(): void
    {
        service('superglobals')->setPost('title', 'Hello');
        service('superglobals')->setPost('body', 'Body text');

        $superglobals = service('superglobals');
        $superglobals->setServer('REQUEST_METHOD', 'POST');
        $superglobals->setServer('REQUEST_URI', '/posts/42');
        $superglobals->setServer('SCRIPT_NAME', '/index.php');
        $superglobals->setServer('argv', ['index.php', 'posts/42']);
        $superglobals->setServer('argc', 2);

        $routes = service('routes');
        $routes->setAutoRoute(false);
        // Route provides only $id; $format is absent so its default 'json' applies.
        $routes->add('posts/(:segment)', '\\' . FormRequestController::class . '::index/$1');

        $router = service('router', $routes, service('incomingrequest'));
        Services::injectMock('router', $router);

        $response = $this->codeigniter->run(null, true);
        $this->assertInstanceOf(ResponseInterface::class, $response);
        $this->assertSame(200, $response->getStatusCode());

        $body = json_decode((string) $response->getBody(), true);
        $this->assertArrayHasKey('id', $body, 'Existing keys are: ' . implode(', ', array_keys($body)));
        $this->assertSame('42', $body['id']);
        $this->assertArrayHasKey('format', $body, 'Existing keys are: ' . implode(', ', array_keys($body)));
        $this->assertSame('json', $body['format']);
        $this->assertSame('Hello', $body['data']['title']);
    }

    #[RunInSeparateProcess]
    public function testVariadicRouteParamsAlongsideFormRequestAreAllCollected(): void
    {
        service('superglobals')->setPost('title', 'Tagged Post');
        service('superglobals')->setPost('body', 'Post body');

        $superglobals = service('superglobals');
        $superglobals->setServer('REQUEST_METHOD', 'POST');
        $superglobals->setServer('REQUEST_URI', '/search/php/ci4');
        $superglobals->setServer('SCRIPT_NAME', '/index.php');
        $superglobals->setServer('argv', ['index.php', 'search/php/ci4']);
        $superglobals->setServer('argc', 2);

        $routes = service('routes');
        $routes->setAutoRoute(false);
        $routes->add('search/(:segment)/(:segment)', '\\' . FormRequestController::class . '::search/$1/$2');

        $router = service('router', $routes, service('incomingrequest'));
        Services::injectMock('router', $router);

        $response = $this->codeigniter->run(null, true);
        $this->assertInstanceOf(ResponseInterface::class, $response);
        $this->assertSame(200, $response->getStatusCode());

        $body = json_decode((string) $response->getBody(), true);
        $this->assertArrayHasKey('tags', $body, 'Existing keys are: ' . implode(', ', array_keys($body)));
        $this->assertSame(['php', 'ci4'], $body['tags']);
        $this->assertSame('Tagged Post', $body['data']['title']);
    }

    #[RunInSeparateProcess]
    public function testClosureRouteWithFormRequestIsInjected(): void
    {
        service('superglobals')->setPost('title', 'Closure Title');
        service('superglobals')->setPost('body', 'Closure body text');

        $superglobals = service('superglobals');
        $superglobals->setServer('REQUEST_METHOD', 'POST');
        $superglobals->setServer('REQUEST_URI', '/closure/55');
        $superglobals->setServer('SCRIPT_NAME', '/index.php');
        $superglobals->setServer('argv', ['index.php', 'closure/55']);
        $superglobals->setServer('argc', 2);

        $routes = service('routes');
        $routes->setAutoRoute(false);
        $routes->add('closure/(:segment)', static fn (string $id, ValidPostFormRequest $request): string => json_encode(['id' => $id, 'data' => $request->getValidated()]));

        $router = service('router', $routes, service('incomingrequest'));
        Services::injectMock('router', $router);

        $response = $this->codeigniter->run(null, true);
        $this->assertInstanceOf(ResponseInterface::class, $response);
        $this->assertSame(200, $response->getStatusCode());

        $body = json_decode((string) $response->getBody(), true);
        $this->assertArrayHasKey('id', $body, 'Existing keys are: ' . implode(', ', array_keys($body)));
        $this->assertSame('55', $body['id']);
        $this->assertSame('Closure Title', $body['data']['title']);
        $this->assertSame('Closure body text', $body['data']['body']);
    }

    // -------------------------------------------------------------------------
    // Integration: validation failure - web redirect
    // -------------------------------------------------------------------------

    #[RunInSeparateProcess]
    public function testInvalidFormRequestRedirectsWebRequest(): void
    {
        service('superglobals')->setServer('HTTP_REFERER', 'http://example.com/posts/create');

        // No POST data → required rules fail.
        $response = $this->runRequest('/posts', 'store', 'POST');

        // For POST requests under HTTP/1.1, CI4 correctly issues 303 See Other (Post/Redirect/Get).
        $this->assertSame(303, $response->getStatusCode());
    }

    // -------------------------------------------------------------------------
    // Integration: validation failure - JSON
    // -------------------------------------------------------------------------

    #[RunInSeparateProcess]
    public function testInvalidFormRequestReturns422ForJsonRequest(): void
    {
        service('superglobals')->setServer('CONTENT_TYPE', 'application/json');

        // No valid POST/JSON data → required rules fail.
        $response = $this->runRequest('/posts', 'store', 'POST');

        $this->assertSame(422, $response->getStatusCode());

        $body = json_decode((string) $response->getBody(), true);
        $this->assertArrayHasKey('errors', $body);
        $this->assertArrayHasKey('title', $body['errors']);
    }

    #[RunInSeparateProcess]
    public function testInvalidFormRequestReturns422WhenJsonIsPreferred(): void
    {
        service('superglobals')->setServer('HTTP_ACCEPT', 'application/json');

        $response = $this->runRequest('/posts', 'store', 'POST');

        $this->assertSame(422, $response->getStatusCode());

        $body = json_decode((string) $response->getBody(), true);
        $this->assertArrayHasKey('errors', $body);
        $this->assertArrayHasKey('title', $body['errors']);
    }

    #[RunInSeparateProcess]
    public function testInvalidFormRequestRedirectsForAjaxRequest(): void
    {
        service('superglobals')->setServer('HTTP_REFERER', 'http://example.com/posts/create');
        service('superglobals')->setServer('HTTP_X_REQUESTED_WITH', 'XMLHttpRequest');

        $response = $this->runRequest('/posts', 'store', 'POST');

        $this->assertSame(303, $response->getStatusCode());
    }

    // -------------------------------------------------------------------------
    // Integration: authorization failure
    // -------------------------------------------------------------------------

    #[RunInSeparateProcess]
    public function testUnauthorizedFormRequestReturns403(): void
    {
        $response = $this->runRequest('/admin/resource', 'restricted', 'POST');

        $this->assertSame(403, $response->getStatusCode());
    }

    // -------------------------------------------------------------------------
    // Integration: getValidated() only returns fields declared in rules()
    // -------------------------------------------------------------------------

    #[RunInSeparateProcess]
    public function testValidatedExcludesFieldsNotInRules(): void
    {
        service('superglobals')->setPost('title', 'A title that is long enough');
        service('superglobals')->setPost('body', 'The body');
        service('superglobals')->setPost('__csrf_token', 'secret');
        service('superglobals')->setPost('extra_noise', 'ignored');

        $response = $this->runRequest('/posts', 'store', 'POST');

        $this->assertSame(200, $response->getStatusCode());

        $body = json_decode((string) $response->getBody(), true);
        $this->assertArrayNotHasKey('__csrf_token', $body);
        $this->assertArrayNotHasKey('extra_noise', $body);
    }
}
