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

use CodeIgniter\Exceptions\RuntimeException;
use CodeIgniter\Helpers\Array\ArrayHelper;
use CodeIgniter\Input\ValidatedInput;
use ReflectionNamedType;
use ReflectionParameter;

abstract class FormRequest
{
    /**
     * The underlying HTTP request instance.
     */
    protected IncomingRequest $request;

    /**
     * Field paths where empty strings are converted to null before validation.
     *
     * @var list<string>
     */
    protected array $emptyStringsAsNull = [];

    /**
     * URI to redirect to on validation failure. Defaults to the previous URL.
     */
    protected ?string $redirectTo = null;

    /**
     * Data that passed validation (only the fields covered by rules()).
     *
     * @var array<string, mixed>
     */
    private array $validatedData = [];

    /**
     * When called by the framework, the current IncomingRequest is injected
     * explicitly. When instantiated manually (e.g. in tests), the constructor
     * falls back to service('request').
     */
    final public function __construct(?Request $request = null)
    {
        $request ??= service('request');

        if (! $request instanceof IncomingRequest) {
            throw new RuntimeException(
                sprintf('%s requires an IncomingRequest instance, got %s.', static::class, $request::class),
            );
        }

        $this->request = $request;
    }

    /**
     * Validation rules for this request.
     *
     * Return an array of field => rules pairs, identical to what you would
     * pass to $this->validate() in a controller:
     *
     *  return [
     *      'title' => 'required|min_length[5]',
     *      'body'  => ['required', 'max_length[10000]'],
     *  ];
     *
     * @return array<string, list<string>|string>
     */
    abstract public function rules(): array;

    /**
     * Custom error messages keyed by field.rule.
     *
     *  return [
     *      'title' => ['required' => 'Post title cannot be empty.'],
     *  ];
     *
     * @return array<string, array<string, string>>
     */
    public function messages(): array
    {
        return [];
    }

    /**
     * Determine if the current user is authorized to make this request.
     *
     * Override in subclasses to add authorization logic:
     *
     *  public function isAuthorized(): bool
     *  {
     *      return auth()->user()->can('create-posts');
     *  }
     */
    public function isAuthorized(): bool
    {
        return true;
    }

    /**
     * Returns the class name when the given reflection parameter is typed as a
     * FormRequest subclass, or null otherwise. Used by the dispatcher and
     * auto-router to distinguish injectable parameters from URI-segment parameters.
     *
     * @internal
     *
     * @return class-string<self>|null
     */
    final public static function getFormRequestClass(ReflectionParameter $param): ?string
    {
        $type = $param->getType();

        if (
            $type instanceof ReflectionNamedType
            && ! $type->isBuiltin()
            && is_subclass_of($type->getName(), self::class)
        ) {
            return $type->getName();
        }

        return null;
    }

    /**
     * Modify the request data before validation rules are applied.
     * Override to normalize or cast input values:
     *
     *  protected function prepareForValidation(array $data): array
     *  {
     *      $data['slug'] = url_title($data['title'] ?? '', '-', true);
     *      return $data;
     *  }
     *
     * Return the prepared data. Empty string conversion runs afterwards
     * on the copy sent to the validator.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    protected function prepareForValidation(array $data): array
    {
        return $data;
    }

    /**
     * Override to select fields for empty string conversion per request.
     *
     * @return list<string>
     */
    protected function emptyStringsAsNull(): array
    {
        return $this->emptyStringsAsNull;
    }

    /**
     * Override to choose a redirect for non-JSON validation failures.
     * The framework adds validation errors and prepared input to the redirect.
     */
    protected function validationRedirect(): RedirectResponse
    {
        return $this->redirectTo === null
            ? redirect()->back()
            : redirect()->to($this->redirectTo);
    }

    /**
     * Called when validation fails. Override to customize the failure response.
     *
     * The default implementation redirects with input and flashes validation
     * errors via the standard ``_ci_validation_errors`` channel (the same channel
     * used by controller-level validation and readable by ``validation_errors()``
     * helpers). For JSON requests or requests that prefer JSON responses, it
     * returns a 422 JSON response instead.
     *
     * @param array<string, string> $errors
     * @param array<string, mixed>  $preparedData The result of prepareForValidation() before empty string conversion.
     */
    protected function failedValidation(array $errors, array $preparedData): ResponseInterface
    {
        if ($this->shouldReturnJsonResponse()) {
            return service('response')->setStatusCode(422)->setJSON(['errors' => $errors]);
        }

        $redirect = $this->validationRedirect();

        // Merge instead of calling withCookies(), which would replace
        // any cookies already set on the redirect.
        foreach (service('response')->getCookies() as $cookie) {
            $redirect->setCookie($cookie);
        }

        $key = in_array($this->request->getMethod(), [Method::GET, Method::HEAD], true)
            ? 'get'
            : 'post';

        $oldInput = [
            'get'  => service('superglobals')->getGetArray(),
            'post' => service('superglobals')->getPostArray(),
        ];
        $oldInput[$key] = $preparedData;

        return $redirect
            ->with('_ci_validation_errors', $errors)
            ->with('_ci_old_input', $oldInput);
    }

    /**
     * Determine whether the default validation failure response should be JSON.
     */
    private function shouldReturnJsonResponse(): bool
    {
        return $this->request->is('json')
            || $this->request->negotiate('media', ['text/html', 'application/json'], true) === 'application/json';
    }

    /**
     * Called when the isAuthorized() check returns false. Override to customize.
     */
    protected function failedAuthorization(): ResponseInterface
    {
        return service('response')->setStatusCode(403);
    }

    /**
     * Returns only the fields that passed validation (those covered by rules()).
     *
     * Prefer this over $this->request->getPost() in controllers to avoid
     * processing fields that were not declared in the rules.
     *
     * @return array<string, mixed>
     */
    public function getValidated(): array
    {
        return $this->validatedData;
    }

    /**
     * Returns the validated data as a typed input object.
     */
    public function getValidatedInput(): ValidatedInput
    {
        return service('inputdatafactory')->createValidated($this->validatedData);
    }

    /**
     * Returns the data to be validated.
     *
     * Override this method to provide custom data or to merge data from
     * multiple sources. By default, data is sourced from the appropriate
     * part of the request based on HTTP method and Content-Type:
     *
     * - JSON (any method)              - decoded JSON body
     * - PUT / PATCH / DELETE / QUERY   - raw body (unless multipart/form-data)
     * - GET / HEAD                     - query-string parameters
     * - Everything else (POST)         - POST body
     *
     * Return a response to stop processing when the request body cannot be used.
     *
     * @return array<string, mixed>|ResponseInterface
     */
    protected function validationData(): array|ResponseInterface
    {
        $contentType = $this->request->getHeaderLine('Content-Type');

        if (str_contains($contentType, 'application/json')) {
            return $this->request->getJSON(true) ?? [];
        }

        if (
            in_array($this->request->getMethod(), [Method::PUT, Method::PATCH, Method::DELETE, Method::QUERY], true)
            && ! str_contains($contentType, 'multipart/form-data')
        ) {
            return $this->request->getRawInput() ?? [];
        }

        if (in_array($this->request->getMethod(), [Method::GET, Method::HEAD], true)) {
            return $this->request->getGet() ?? [];
        }

        return $this->request->getPost() ?? [];
    }

    /**
     * Runs authorization and validation. Called by the framework before
     * injecting the FormRequest into the controller method.
     *
     * Returns null on success, or a ResponseInterface to short-circuit the
     * request when authorization, input collection or validation fails.
     *
     * Do not call this method directly unless you are inside a ``_remap()``
     * method, where automatic injection is not available.
     */
    final public function resolveRequest(): ?ResponseInterface
    {
        $this->validatedData = [];

        if (! $this->isAuthorized()) {
            return $this->failedAuthorization();
        }

        $data = $this->validationData();

        if ($data instanceof ResponseInterface) {
            return $data;
        }

        $preparedData = $this->prepareForValidation($data);

        $validation = service('validation', null, false)
            ->setRules($this->rules(), $this->messages());

        $fields         = $this->emptyStringsAsNull();
        $validationData = $fields === []
            ? $preparedData
            : ArrayHelper::emptyStringsToNull($preparedData, $fields);

        if (! $validation->run($validationData)) {
            return $this->failedValidation($validation->getErrors(), $preparedData);
        }

        $this->validatedData = $validation->getValidated();

        return null;
    }
}
