# Form Requests

!!! success "Available from version 4.8.0"

A **FormRequest** is a dedicated class that encapsulates the validation rules, custom error messages, and authorization logic for a single HTTP request. Instead of writing validation code inside every controller method, you define it once in a FormRequest class and type-hint it in the controller method signature - the framework resolves, authorizes, and validates the request automatically before your method body runs.

## Creating a Form Request

Use the `make:request` Spark command to generate a new FormRequest class:

```
php spark make:request StorePostRequest
```

This creates **app/Requests/StorePostRequest.php**. Fill in the `rules()` method with the same field/rule pairs you would normally pass to [Running Validation](../libraries/validation.md#running-validation):

```php
namespace App\Requests;

use CodeIgniter\HTTP\FormRequest;
use Override;

class StorePostRequest extends FormRequest
{
    #[Override]
    public function rules(): array
    {
        return [
            'title' => 'required|min_length[3]|max_length[255]',
            'body'  => 'required',
        ];
    }
}
```

## Using a Form Request in a Controller

Type-hint the FormRequest class as a parameter of your controller method. The framework instantiates it, runs authorization and validation, and passes the resolved object to your method. If validation fails, the default behavior redirects back with errors for web requests or returns a 422 JSON response for JSON request bodies or requests that prefer `application/json` - the method body is never reached.

```php
namespace App\Controllers;

use App\Requests\StorePostRequest;

class Posts extends BaseController
{
    public function store(StorePostRequest $request): string
    {
        // $request->getValidated() returns only the fields declared in rules().
        $data = $request->getValidated();

        // save to database

        return redirect()->to('/posts');
    }
}
```

## Accessing Validated Data

Each FormRequest uses its own validator. Errors from earlier calls to the shared `service('validation')` cannot cause the FormRequest to fail, and the FormRequest leaves the shared validator's rules, errors, and validated data unchanged.

`getValidated()` returns an array containing only the fields that were declared in `rules()`. Fields submitted by the client that are not covered by a rule are silently discarded, protecting against mass-assignment.

```php
$data = $request->getValidated();
// ['title' => 'My post title', 'body' => 'Body text']
```

Use `getValidatedInput()` when you want to read a single validated field or check whether a validated key exists, including keys whose value is `null`. The input object supports dot-array syntax for nested validated data:

```php
$input = $request->getValidatedInput();

$title = $input->get('title');
$slug  = $input->get('post.meta.slug', 'draft');

if ($input->has('note')) {
    // 'note' was validated, even if its value is null
}
```

### Typed Validated Input

`getValidatedInput()` returns the same validated data as a typed input object. This complements `getValidated()` by making common controller values easier to read after validation has succeeded.

After the FormRequest has been validated, read the successful values in the controller:

```php
use App\Enums\PostStatus;

$input = $request->getValidatedInput();

$page        = $input->integer('page', 1);
$rating      = $input->float('rating', 0.0);
$active      = $input->boolean('active', false);
$publishedAt = $input->date('published_at', 'Y-m-d');
$status      = $input->enum('status', PostStatus::class, PostStatus::DRAFT);
```

These typed methods do not replace validation rules. They only make accepted values easier to consume in the controller. See [Typed Validated Input](../libraries/validation.md#typed-validated-input) for the full behavior of the typed input methods.

### Accessing Other Request Data

For anything not covered by `getValidated()` - uploaded files, request headers, the client IP address, raw input, and so on - use `$this->request` as usual. It is the same [IncomingRequest](incomingrequest.md) instance that the FormRequest uses internally:

```php
namespace App\Controllers;

use App\Requests\StorePostRequest;

class Posts extends BaseController
{
    public function store(StorePostRequest $request): string
    {
        $data  = $request->getValidated();
        $files = $this->request->getFiles();

        // ...
    }
}
```

## Route Parameters Alongside a Form Request

Required scalar route parameters come first, then the FormRequest, then any optional scalar parameters. The framework matches URI segments to scalar parameters positionally and injects the FormRequest wherever the type hint appears. Parameters declared with PHP's `...` syntax capture all remaining URI segments. Optional scalar parameters after the FormRequest get their default values when no URI segment is left to fill them.

```php
namespace App\Controllers;

use App\Requests\UpdatePostRequest;

class Posts extends BaseController
{
    // Route parameters come first; FormRequest follows.
    public function update(int $id, UpdatePostRequest $request): string
    {
        $data = $request->getValidated();

        // update post $id with $data

        return redirect()->to('/posts/' . $id);
    }
}
```

## Closure Routes

FormRequest injection works identically in closure routes and follows the same signature shape: route parameters first, then the FormRequest, then optional scalar parameters. The framework resolves it the same way it does for controller methods.

```php
use App\Requests\StorePostRequest;
use App\Requests\UpdatePostRequest;

// In app/Config/Routes.php

// FormRequest only - no route parameters.
$routes->post('posts', static function (StorePostRequest $request): string {
    $data = $request->getValidated();

    // save to database

    return redirect()->to('/posts');
});

// Route parameter before a FormRequest - same convention as controller methods.
$routes->post('posts/(:num)', static function (int $id, UpdatePostRequest $request): string {
    $data = $request->getValidated();

    // update post $id with $data

    return redirect()->to('/posts/' . $id);
});
```

## `_remap()` Methods

Automatic FormRequest injection is **not** supported for controller methods that use `_remap()`. Because `_remap()` has a fixed signature `($method, ...$params)`, there is no typed position for the framework to inject a FormRequest into.

Instantiate the FormRequest manually inside `_remap()` and call `resolveRequest()` yourself. The method returns `null` on success or a `ResponseInterface` when authorization or validation fails:

```php
namespace App\Controllers;

use App\Requests\UpdatePostRequest;
use CodeIgniter\HTTP\ResponseInterface;

class Posts extends BaseController
{
    public function _remap(string $method, string ...$params): mixed
    {
        // FormRequest is not injected automatically into _remap().
        // Instantiate it manually and call resolveRequest() yourself.
        if ($method === 'update') {
            $request  = new UpdatePostRequest();
            $response = $request->resolveRequest();

            if ($response instanceof ResponseInterface) {
                // Authorization or validation failed - send the response.
                return $response;
            }

            return $this->update($request, ...$params);
        }

        return $this->{$method}(...$params);
    }

    private function update(UpdatePostRequest $request, string $id): string
    {
        $data = $request->getValidated();

        // update post $id with $data

        return redirect()->to('/posts/' . $id);
    }
}
```

## Custom Error Messages

Override `messages()` to return field-specific error messages. The format is identical to the `$errors` argument of [Saving Sets of Validation Rules to the Config File](../libraries/validation.md#saving-sets-of-validation-rules-to-the-config-file):

```php
namespace App\Requests;

use CodeIgniter\HTTP\FormRequest;
use Override;

class StorePostRequest extends FormRequest
{
    #[Override]
    public function rules(): array
    {
        return [
            'title' => 'required|min_length[3]|max_length[255]',
            'body'  => 'required',
        ];
    }

    #[Override]
    public function messages(): array
    {
        return [
            'title' => [
                'required'   => 'Post title cannot be empty.',
                'min_length' => 'Post title must be at least {param} characters long.',
            ],
            'body' => [
                'required' => 'Post body cannot be empty.',
            ],
        ];
    }
}
```

## Authorization

Override `isAuthorized()` to control whether the current user is allowed to make this request. Return `false` to reject the request with a 403 Forbidden response before validation even runs.

```php
namespace App\Requests;

use CodeIgniter\HTTP\FormRequest;
use Override;

class StorePostRequest extends FormRequest
{
    #[Override]
    public function rules(): array
    {
        return [
            'title' => 'required|min_length[3]',
            'body'  => 'required',
        ];
    }

    #[Override]
    public function isAuthorized(): bool
    {
        // Only authenticated users may submit posts.
        return auth()->loggedIn();
    }
}
```

!!! note "Note"
    The `isAuthorized()` check runs before `prepareForValidation()` and before validation itself. An unauthorized request never reaches the validation stage.

## Preparing Data Before Validation

Override `prepareForValidation(array $data): array` to normalize or derive input values before the validation rules are applied. The method receives the array from `validationData()` and must return the prepared array. This is useful for computed fields such as slugs, normalized phone numbers, or trimmed strings.

```php
namespace App\Requests;

use CodeIgniter\HTTP\FormRequest;
use Override;

class StorePostRequest extends FormRequest
{
    #[Override]
    public function rules(): array
    {
        return [
            'title' => 'required|min_length[3]',
            'slug'  => 'required|is_unique[posts.slug]',
        ];
    }

    #[Override]
    protected function prepareForValidation(array $data): array
    {
        // Derive the slug from the title so it is available for the
        // is_unique rule before validation runs.
        $data['slug'] = url_title($data['title'] ?? '', '-', true);

        return $data;
    }
}
```

!!! note "Note"
    When validation fails and the default redirect response is used, `old()` returns the prepared validation data. Use `getValidated()` to access the processed data after a successful request.

### Converting Empty Strings to Null

HTML forms submit cleared text and number fields as empty strings. The [`permit_null`](../libraries/validation.md#allowing-null-values) rule still applies the remaining validation rules to an empty string, so a cleared field can fail `valid_integer`. List the fields in `$emptyStringsAsNull` to convert `''` to `null` after `prepareForValidation()` and before validation. The list is empty by default.

```php
namespace App\Requests;

use CodeIgniter\HTTP\FormRequest;
use Override;

class UpdateOrderRequest extends FormRequest
{
    protected array $emptyStringsAsNull = ['discount', 'items.*.quantity'];

    #[Override]
    public function rules(): array
    {
        return [
            'discount'         => 'permit_null|valid_float',
            'items.*.quantity' => 'permit_null|valid_integer',
        ];
    }
}
```

Paths follow the same rules as `array_empty_strings_to_null()` in the [Array Helper](../helpers/array_helper.md). Only `''` is converted. Whitespace and `'0'` keep their values, and missing keys stay absent.

If the user clears `discount` and validation succeeds, `getValidated()` contains `'discount' => null` and `getValidatedInput()->has('discount')` returns `true`. If another field fails validation, the default redirect preserves the empty string so that `old('discount', '10')` displays the cleared field.

The list applies to every data source, including JSON. Override `emptyStringsAsNull()` to choose the paths for each request. Its return value replaces the list for that request. For example, add this method to the class above to preserve empty strings in JSON and use the configured list for other requests.

```php
#[Override]
protected function emptyStringsAsNull(): array
{
    return $this->request->is('json') ? [] : parent::emptyStringsAsNull();
}
```

## Customizing the Data Source

By default `validationData()` selects the appropriate data source automatically based on the HTTP method and `Content-Type` header:

- **JSON request** (`Content-Type: application/json`) -> decoded JSON body
- **PUT / PATCH / DELETE / QUERY** (non-multipart) -> raw body via `getRawInput()`
- **GET / HEAD** -> query-string parameters via `getGet()`
- **Everything else** (POST, multipart) -> POST body via `getPost()`

This avoids the pitfalls of [withRequest()](../libraries/validation.md#withrequest), which mixes GET and POST data via `getVar()`.

Override `validationData()` when you need a different data source - for example, to merge GET and POST parameters:

```php
namespace App\Requests;

use CodeIgniter\HTTP\FormRequest;
use Override;

class SearchRequest extends FormRequest
{
    #[Override]
    public function rules(): array
    {
        return ['q' => 'required|min_length[2]'];
    }

    // Merge query-string parameters and POST body for this endpoint.
    #[Override]
    protected function validationData(): array
    {
        return array_merge(
            $this->request->getGet() ?? [],
            $this->request->getPost() ?? [],
        );
    }
}
```

If `validationData()` returns a `ResponseInterface`, the framework returns that response without calling `prepareForValidation()`, running validation rules or invoking the controller method.

For example, an endpoint that expects a JSON object can reject an unsupported content type (415), an empty or malformed body (400), or a valid JSON value of the wrong type (422). Decode the body with `getJSON()` so you can distinguish an object from an array before passing its fields to the validator.

```php
namespace App\Requests;

use CodeIgniter\HTTP\Exceptions\HTTPException;
use CodeIgniter\HTTP\FormRequest;
use CodeIgniter\HTTP\ResponseInterface;
use Override;

class JsonPostRequest extends FormRequest
{
    #[Override]
    public function rules(): array
    {
        return ['title' => 'required|string'];
    }

    #[Override]
    protected function validationData(): array|ResponseInterface
    {
        if (! $this->request->is('json')) {
            return response()->setStatusCode(415)->setJSON(['errors' => ['body' => 'Expected application/json.']]);
        }

        if ($this->request->getBody() === null) {
            return response()->setStatusCode(400)->setJSON(['errors' => ['body' => 'Expected a request body.']]);
        }

        try {
            $json = $this->request->getJSON();
        } catch (HTTPException) {
            return response()->setStatusCode(400)->setJSON(['errors' => ['body' => 'Malformed JSON.']]);
        }

        if (! is_object($json)) {
            return response()->setStatusCode(422)->setJSON(['errors' => ['body' => 'Expected a JSON object.']]);
        }

        return (array) $json;
    }
}
```

## Customizing Failure Behavior

Override `failedValidation()` and `failedAuthorization()` to take full control of what happens when a request is rejected. Both methods return a `ResponseInterface` that the framework sends to the client:

```php
namespace App\Requests;

use CodeIgniter\HTTP\FormRequest;
use CodeIgniter\HTTP\ResponseInterface;
use Override;

class StorePostRequest extends FormRequest
{
    #[Override]
    public function rules(): array
    {
        return [
            'title' => 'required|min_length[3]',
            'body'  => 'required',
        ];
    }

    // Always respond with JSON, regardless of the request type.
    #[Override]
    protected function failedValidation(array $errors, array $preparedData): ResponseInterface
    {
        return service('response')->setStatusCode(422)->setJSON(['errors' => $errors]);
    }

    // Always respond with 403, regardless of the request type.
    #[Override]
    protected function failedAuthorization(): ResponseInterface
    {
        return service('response')->setStatusCode(403);
    }
}
```

The default `failedValidation()` returns a 422 JSON response for JSON request bodies or requests that prefer `application/json` through the `Accept` header. Otherwise, it redirects back with input and validation errors. The redirect also receives the cookies set on the shared response, including a regenerated CSRF cookie. Cookies already set on the redirect are kept; when both have the same cookie, the one from the shared response is used.

!!! note "Note"
    The `X-Requested-With: XMLHttpRequest` header alone does not select a JSON response. If an AJAX client expects JSON validation errors, send an `Accept: application/json` header. If your application needs HTML fragments for AJAX form failures, override `failedValidation()`.

### Customizing the Validation Redirect

By default, browsers are redirected back to the previous URL when validation fails. For a GET request, that URL may contain the same invalid query parameters and cause a redirect loop. Set `$redirectTo` to a path that can display the form without those parameters.

```php
namespace App\Requests;

use CodeIgniter\HTTP\FormRequest;
use Override;

class SearchRequest extends FormRequest
{
    protected ?string $redirectTo = '/search';

    #[Override]
    public function rules(): array
    {
        return ['page' => 'if_exist|valid_integer|greater_than[0]'];
    }
}
```

For example, a request to `/search?page=abc` redirects to `/search`. The `if_exist` rule allows the request without `page` to pass validation. The view can use `old('page')` and `validation_show_error('page')` to display the submitted value and its error.

For a [named route](routing.md#named-routes) or a dynamic destination, override `validationRedirect()`. The default implementation uses `redirect()->to($this->redirectTo)` when the property is set and `redirect()->back()` otherwise.

For example, name the route that displays the search form in **app/Config/Routes.php**.

```php
$routes->get('search', 'Search::index', ['as' => 'search_form']);
```

In `SearchRequest`, import `CodeIgniter\HTTP\RedirectResponse` and replace the `$redirectTo` property with the following method.

```php
#[Override]
protected function validationRedirect(): RedirectResponse
{
    return redirect()->route('search_form');
}
```

The default `failedValidation()` automatically flashes validation errors and prepared input for both approaches. It returns a 422 JSON response before calling `validationRedirect()` when the request body is JSON or the client prefers JSON.

### Flashing Normalized Input

If your `prepareForValidation()` transforms visible form fields (for example, trimming strings or canonicalizing values), the default redirect response flashes the prepared validation data as old input.

If you override `failedValidation()` to return a custom redirect, flash the `$errors` argument explicitly so that `validation_errors()` can read it after the redirect. Calling `withInput()` alone would flash errors from the shared validator. Build the redirect with `validationRedirect()` to keep honoring `$redirectTo`.

Use the second argument, `$preparedData`, to preserve the result of `prepareForValidation()` before any [empty string conversion](#converting-empty-strings-to-null).

```php
namespace App\Requests;

use CodeIgniter\HTTP\FormRequest;
use CodeIgniter\HTTP\ResponseInterface;
use Override;

class StorePostRequest extends FormRequest
{
    #[Override]
    public function rules(): array
    {
        return [
            'title' => 'required|min_length[3]',
            'slug'  => 'required|is_unique[posts.slug]',
        ];
    }

    #[Override]
    protected function prepareForValidation(array $data): array
    {
        $data['slug'] = url_title($data['title'] ?? '', '-', true);

        return $data;
    }

    // Override while still flashing the prepared values on redirect.
    #[Override]
    protected function failedValidation(array $errors, array $preparedData): ResponseInterface
    {
        if (
            $this->request->is('json')
            || $this->request->negotiate('media', ['text/html', 'application/json'], true) === 'application/json'
        ) {
            return service('response')->setStatusCode(422)->setJSON(['errors' => $errors]);
        }

        return $this->validationRedirect()
            ->with('_ci_validation_errors', $errors)
            ->with('_ci_old_input', [
                'get'  => [],
                'post' => $preparedData,
            ]);
    }
}
```

The prepared data has not passed validation. After successful validation, use `getValidated()` or `getValidatedInput()` for trusted values.

## How the Framework Resolves Form Requests

When the router dispatches a controller method or closure route, the framework inspects the callable's parameter list using reflection. For each parameter whose type extends `FormRequest`:

1.  A new instance is created with the current request injected via the constructor.
2.  `isAuthorized()` is called. If it returns `false`, `failedAuthorization()` is called, and its response is returned to the client.
3.  `validationData()` collects the data to validate. If it returns a response, the framework sends that response and skips the remaining steps.
4.  `prepareForValidation()` receives that data and may modify it before the rules are applied.
5.  `emptyStringsAsNull()` selects the fields where empty strings become `null` in the data sent to the validator.
6.  `run()` executes the validation rules. If it fails, `failedValidation()` receives the errors and the prepared data from step 4, and its response is returned to the client.
7.  The validated data is stored internally and available via `getValidated()` and `getValidatedInput()`.
8.  The resolved FormRequest object is injected into the controller method or closure.

The callable is never invoked if authorization or validation fails. Non-FormRequest parameters consume URI route segments in declaration order; variadic parameters receive all remaining segments.

!!! note "Note"
    Automatic injection does not apply to `_remap()` methods. See [\_remap() Methods](#\_remap-methods) above for the manual workaround.
