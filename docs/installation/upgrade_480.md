# Upgrading from 4.7.x to 4.8.0

Please refer to the upgrade instructions corresponding to your installation method.

- [Composer Installation App Starter Upgrading](installing_composer.md#upgrading)
- [Composer Installation Adding CodeIgniter4 to an Existing Project Upgrading](installing_composer.md#upgrading_1)
- [Manual Installation Upgrading](installing_manual.md#upgrading)

## Mandatory File Changes

## Breaking Changes

### Query Builder Bindings

`getCompiledSelect()`, `getCompiledInsert()`, `getCompiledUpdate()`, `getCompiledDelete()`, `delete()` and `countAllResults()` now clear their bindings and binding counters after compilation or execution when their reset parameter is enabled (the default). This prevents accumulation when a builder is reused, but `getBinds()` now returns an empty array after these calls. Bindings are also cleared when the database query returns `false`.

The [getCompiledSelect() documentation](../database/query_builder.md#builder-getcompiledselect) already states that the default reset should work just like `get()`. Clearing the bindings corrects that inconsistency while changing the observable result of `getBinds()`.

To retain the query and its bindings, pass `false` as the first argument to any of the compiled methods or `countAllResults()`, or as the third argument to `delete()`: `$builder->delete('', null, false)`. This also retains query clauses such as WHERE and LIMIT.

If you only need a snapshot of the bindings, read them before compilation or execution instead. When passing conditions directly to `delete()`, move them into `where()` first so their bindings are available before execution.

Test mode retains bindings needed by the placeholders in its returned raw SQL. In particular, `getCompiledDelete()` needs these bindings to finish compilation and clears them afterwards according to its own reset parameter.

### Query Builder JOIN Overrides

`BaseBuilder::join()` and `BaseBuilder::compileJoinTable()` now accept `RawSql|string` for the table argument. If a custom Query Builder subclass overrides either method, change its `$table` parameter type from `string` to `RawSql|string`. The method body must also handle `RawSql` without escaping or prefixing it.

### Soft Deletes in chunk()

`Model::chunk()` now follows the model's [soft delete](../models/model.md#usesoftdeletes) setting, so soft-deleted rows are no longer passed to the callback by default. To include them, call `withDeleted()` before `chunk()`.

`chunk()` adds the soft delete condition to your query. If you combine conditions with `orWhere()`, group them with `groupStart()` and `groupEnd()`, or soft-deleted rows can still reach the callback.

`chunk()` pages through the results by offset. If the callback soft-deletes rows, those rows leave the results while `chunk()` is still paging through them, so later rows are silently skipped. Use [chunkById() or chunkRowsById()](../models/model.md#chunkbyid) for callbacks that modify or delete rows. These methods page by primary key, so the primary key must be selected, and they cannot be used with `orderBy()`, `groupBy()`, `limit()`, `offset()` or `union()`.

`chunk()` also builds its query once, before the first chunk. A query run through the same model inside the callback, such as `find()`, no longer changes the conditions of later chunks.

### Custom Session Handler ID Validation

`CodeIgniter\Session\Handlers\BaseHandler` no longer provides a default `validateId()` implementation. It still implements `SessionUpdateTimestampHandlerInterface`, which requires the method. Custom session handlers extending `BaseHandler` must provide an implementation with this signature, unless they inherit one from another handler:

```php
public function validateId(string $id): bool
```

Return `true` only when a session with the given ID exists in the handler's storage, and `false` otherwise. Check for the existence of the session record, not whether its data is nonempty: `read($id) !== ''` incorrectly rejects valid sessions containing an empty string. The built-in handlers already implement this method and require no changes.

Previously, the default implementation accepted every ID for backward compatibility. With PHP's strict session mode enabled, this caused extra ID generation retries during `session_regenerate_id()`, while `session_create_id()` emitted a warning and returned `false` during an active session. Removing the default implementation requires each handler to validate IDs against its own storage instead of inheriting this permissive behavior.

A concrete handler that does not implement this method now causes a fatal error when PHP loads the class. Update custom handlers before upgrading.

If your custom handler calls `parent::validateId()` and the parent method resolves to `BaseHandler`, that call now throws an `Error` because no concrete implementation exists. Replace the call with a check against your handler's storage. Calls that resolve to an implementation in another handler, such as a built-in handler, remain valid.

### Custom Session Handler ID Generation

For PHP 8.6 compatibility, `CodeIgniter\Session\Handlers\BaseHandler` now defines `create_sid()`. If your custom session handler extends `BaseHandler` and already defines this method, use the following signature.

```php
public function create_sid(): string
```

An incompatible signature, including a missing return type, causes a fatal error when PHP loads the class, even on PHP versions earlier than 8.6.

### Console Exit Codes

Previously, returning a non-integer value from a command run through `spark` would be treated as a successful execution (exit code `0`). Starting with v4.8.0, this behavior is still supported but will trigger a deprecation notice. Commands should now return an integer exit code to ensure proper behavior across all platforms.

### Command Alternatives Visibility

`CodeIgniter\CLI\Commands::getCommandAlternatives()` is now `public`. If you extend `Commands` and override this method, change the override's visibility from `protected` to `public`.

### CLI Error Output

Uncaught exceptions in `spark`, and errors shown with `BaseCommand::showError()` or `AbstractCommand::renderThrowable()`, are now printed to STDERR instead of STDOUT, so they no longer mix with output read by another program. The exit code is unchanged.

If you redirect only STDOUT to a log file (`php spark my:command > my.log`), errors no longer reach that file. Redirect STDERR as well to keep them (`php spark my:command > my.log 2>&1`).

A custom CLI error view that writes with `echo` instead of the `CLI` class still prints to STDOUT.

### CLI Output Classes

The static `CLI` class now delegates its output methods to instance classes: `Output`, `Terminal`, `ProgressBar`, `Table`, and `Color`. Calling the static methods keeps working, and the output is byte-identical, except that `CLI::beep()` now goes through the `InputOutput` transport and that `CLI::print()` of text ending in a line feed, or a progress bar drawn with `CLI::showProgress()`, no longer adds a blank line before the next `CLI::write()`.

If you extend `CLI` and override `color()`, or read the `$lastWrite`, `$isColored`, `$io`, `$height`, `$width`, `$foreground_colors`, or `$background_colors` properties, those overrides and reads no longer take effect. The properties are still declared but unused. An override of `write()` is still reached by `newLine()`, `table()`, and `clearScreen()`, and an override of `fwrite()` by `wait()` and `clearScreen()`, but no longer by `print()`, `error()`, `beep()`, or `showProgress()`. Replace a transport override with `CLI::setInputOutput()`, and a color or terminal override with an `Output` or `Terminal` subclass passed to `CLI::setOutput()`. Overriding `Output::color()` covers `print()`, `write()`, and `error()` as well, since they color through it.

Tests that reached those properties through reflection should use the instances returned by `CLI::getOutput()` and `CLI::getTerminal()` instead.

### CLI Prompt

`CLI::prompt()`, `CLI::promptByKey()`, and `CLI::promptByMultipleKeys()` now delegate to the `Prompt` class, and ask and answer exactly as before.

If you extend `CLI` and override `validate()`, the prompts no longer call it. Extend `Prompt` and override its `validate()` instead, then return your subclass from `getPrompt()`: the static `CLI::getPrompt()` in your `CLI` subclass, or `AbstractCommand::getPrompt()` in a modern command. To change only the validation, pass a validation instance of your own to the `Prompt` constructor. An override of `CLI::prompt()` is still reached by calls to `CLI::prompt()`, but no longer by `promptByKey()` or `promptByMultipleKeys()`.

### Uploaded File Move Return Type

`CodeIgniter\HTTP\Files\UploadedFileInterface::move()` now returns `static` instead of `bool`, matching `CodeIgniter\Files\File::move()` which `UploadedFile` extends.

If you have a custom implementation of `UploadedFileInterface`, or a class extending `UploadedFile` that overrides `move()`, return the instance instead of `true`:

```php
// Before
public function move(string $targetPath, ?string $name = null, bool $overwrite = false)
{
    // ...

    return true;
}

// After
public function move(string $targetPath, ?string $name = null, bool $overwrite = false)
{
    // ...

    return $this;
}
```

Calling code that only tests the result, such as `if ($file->move($path))`, needs no change because the returned instance is truthy. Code comparing the result strictly against `true` must be updated.

### Outgoing Request Constructor

`CodeIgniter\HTTP\OutgoingRequest::__construct()` now requires the `$uri` parameter, which was previously `?URI $uri = null`. Consequently `OutgoingRequest::getUri()` now returns `URI` instead of `URI|null`.

Passing `null` only worked when a `Host` header was supplied in the same call, because the constructor's host check short-circuits before dereferencing the URI. Such calls must now pass a `URI`:

```php
// Before
$request = new OutgoingRequest('GET', null, ['Host' => 'example.com']);

// After
$request = new OutgoingRequest('GET', new URI('http://example.com'), ['Host' => 'example.com']);
```

Any other call that omitted `$uri` or passed `null` already failed with `Call to a member function getHost() on null`, so it needs no migration.

### RedirectException Default Status Code

`CodeIgniter\HTTP\Exceptions\RedirectException` no longer redeclares the inherited `$code` property to store the status applied to a `Response` whose status is outside the 301-308 range. If you have a subclass that overrode `$code` for this purpose, override the new `$defaultStatusCode` property instead:

```php
// Before
class MyRedirectException extends RedirectException
{
    protected $code = 307;
}

// After
class MyRedirectException extends RedirectException
{
    protected int $defaultStatusCode = 307;
}
```

### Config Environment Lookups

`BaseConfig` now reads the environment once and reuses the result, instead of looking up every property of every config class. The matching rules and their order are unchanged. One edge case behaves differently: a `putenv()` call that does not also write `$_ENV` or `$_SERVER`, made after the first config class was built, may not be seen by config classes built later until `BaseConfig::reset()` runs. This applies whether the variable is added, changed, or removed. In Worker Mode, this cache persists across requests, so such changes may not be seen in later requests either. To make the change visible, also set the value in `$_ENV` (or unset it there), or call `BaseConfig::reset()`. Values loaded from the **.env** file are not affected, since they are written to `$_ENV` and `$_SERVER` as well.

Config classes that override `getEnvValue()` or `initEnvValue()` keep the previous behavior.

### RouteCollection Identifier Transformation

`RouteCollection` no longer applies `esc(strip_tags())` to namespace, controller, and method values, including custom controllers passed to `resource()` and `presenter()`. Applications relying on HTML tags being stripped or special characters being HTML-encoded must preprocess these values before passing them to the router. Values originating from untrusted sources should be restricted to an explicit allowlist of permitted handlers.

### Lowercase HTTP Method Names in RouteCollection

`RouteCollection::match()` and `RouteCollection::setHTTPVerb()` now throw an `InvalidArgumentException` for HTTP method names that are not uppercase. `RouteCollection::getRegisteredControllers()` no longer converts them to uppercase, so a lowercase name matches no routes. Pass uppercase names such as `GET` and `POST`, for example `$routes->match(['GET', 'POST'], 'users', 'Users::index')`. Incoming requests are not affected, since the router still converts the request method to uppercase.

### Removed Request setMethod()

The deprecated `setMethod()` method of `Request` and `OutgoingRequest` has been removed. Use `withMethod()`, which returns a new instance and leaves the original unchanged:

```php
$request = $request->withMethod('PUT');
```

For the same reason, method spoofing now replaces the shared `request` service with a new instance. If you keep a reference to the request from before `CodeIgniter::run()`, call `service('request')` again to see the spoofed method.

### Removed TimeLegacy and Time::instance()

The deprecated `TimeLegacy` class has been removed. Use `Time`. It is immutable, so assign the result of methods that changed a `TimeLegacy` object in place, such as `modify()`, `add()` and `sub()`:

```php
// Before
$time = new TimeLegacy('2025-01-01');
$time->modify('+1 day'); // $time is 2025-01-02

// After
$time = new Time('2025-01-01');
$time = $time->modify('+1 day'); // $time is 2025-01-02
```

The deprecated `Time::instance()` method has also been removed. Use `Time::createFromInstance()` instead.

### URI String Casting

Casting a `URI` to a string now returns the URI as it is. Previously, an `http` or `https` URI with the same host as `Config\App::$baseURL` got the `baseURL` subfolder added to its path, and its scheme changed to `https` when `forceGlobalSecureRequests` was enabled.

If you build URLs for your application this way, use `base_url()` instead. With `$baseURL` set to `http://example.com/ci/`:

```php
// Before
$url = (string) new URI('http://example.com/users'); // http://example.com/ci/users

// After
$url = (string) new URI('http://example.com/users'); // http://example.com/users
$url = base_url('users'); // http://example.com/ci/users
```

Both `base_url()` and the old behavior use `https` when `forceGlobalSecureRequests` is enabled.

### Detailed Exception Responses

Detailed API error responses keep the `trace` field. It is empty when `SHOW_DEBUG_BACKTRACE` is disabled. When enabled, each frame contains call and source metadata. Remove any dependency on the former `args` field in API clients.

After a fatal shutdown error, the log retains the previous exception's trace with argument values omitted. The rendered error includes that trace only when `SHOW_DEBUG_BACKTRACE` is enabled.

The detailed HTML error page masks known credential headers in requests and responses. Add custom sensitive header names to `Config\Exceptions::$sensitiveDataInTrace`. Query, form, and cookie values require an entry in `Config\Exceptions::$diagnosticValues`. See [Error Reporting](../general/errors.md#error-reporting).

CLI error output and logs now show bounded array previews. Formatted traces display instance calls as `Class()->method()`. Diagnostic fields and trace arguments use `[redacted]` for masked values. Update any snapshots or scripts that expect the previous call syntax, asterisks for masked values, or `[...]` for every nonempty trace argument array.

### Injected Logger in Framework Classes

`AbstractGeneratorCommand`, `Email`, `Language`, `MigrationRunner`, `RouteCollection`, `Router`, `Security`, `Terminal`, and `Toolbar` now log through an injected PSR-3 logger instead of calling `log_message()`.

If you replaced `log_message()` with your own function, override the `logger` service instead. If you extend one of these classes and override its constructor, call `parent::__construct()`.

### Debug Toolbar Responses

`CodeIgniter\Debug\Toolbar::respond()` now throws `CodeIgniter\HTTP\Exceptions\ResponseException` for the toolbar's own requests instead of calling `exit`. The `pre_system` listener in **app/Config/Events.php** needs no change. If you call `respond()` anywhere else, catch the exception and send its `getResponse()`.

## Breaking Enhancements

### ConnectionInterface Methods

`CodeIgniter\Database\ConnectionInterface` now requires the `afterCommit()`, `afterRollback()`, `getFieldData()`, `getLastException()`, `insertID()`, `inTransaction()`, `protectIdentifiers()`, and `transaction()` methods. If your application implements the interface without extending `BaseConnection`, add these methods to your class.

The following methods also have native return types now. A class that implements the interface, or that overrides these methods of `BaseConnection`, must declare compatible types:

- `protectIdentifiers(): array|string`
- `getFieldData(): array`
- `insertID(): int|string` (a narrower `int` is also compatible)

### Custom Validation Rules

The validator now handles [`permit_null`](../libraries/validation.md#allowing-null-values) before calling custom rules. If your application uses a custom rule named `permit_null`, rename it and update its references in validation rules and error messages to keep your existing behavior.

### Log Handler Interface

`CodeIgniter\Log\Handlers\HandlerInterface::handle()` now accepts a third parameter `array $context = []`.

If you have a custom log handler that overrides the `handle()` method (whether implementing `HandlerInterface` directly or extending a built-in handler class), you must update your `handle()` method signature:

```php
// Before
public function handle($level, $message): bool

// After
public function handle($level, $message, array $context = []): bool
```

The context array may contain the CI global context data under the `HandlerInterface::GLOBAL_CONTEXT_KEY` (`'_ci_context'`) key when `$logGlobalContext` is enabled in `Config\Logger`.

### Validation Rule Name Conflicts

Both Strict and Traditional Rules now include `valid_integer`, `valid_float`, and `valid_boolean`.

If a custom rule uses one of these names, the validator calls the first matching method in the order listed in `Config\Validation::$ruleSets`. If the built-in `FormatRules` class comes first, the validator skips your custom rule. To preserve its behavior, rename the custom method and update the rule name in your validation rules and custom error messages.

## Project Files

Some files in the **project space** (root, app, public, writable) received updates. Due to these files being outside of the **system** scope they will not be changed without your intervention.

!!! note "Note"
    There are some third-party CodeIgniter modules available to assist with merging changes to the project space: [Explore on Packagist](https://packagist.org/explore/?query=codeigniter4%20updates).

### Worker Mode Entry Point

**public/frankenphp-worker.php** now calls `CodeIgniter::prepareForWorkerRequest()` and `CodeIgniter::cleanupAfterWorkerRequest()` instead of running each step inline. An entry point generated by an earlier version keeps working, but it will not pick up later changes to these steps. To switch to the new entry point, re-run the install command once:

```console
php spark worker:install --force
```

### Content Changes

The following files received significant changes (including deprecations or visual adjustments) and it is recommended that you merge the updated versions with your application:

#### Config

- **app/Config/Exceptions.php**  
    - Added `$diagnosticValues` to choose which query, form, and cookie values the detailed HTML error page shows.

- **app/Config/Filters.php**  
    - Added a new filter named `requestid` that adds a unique request ID to each request in the application's context.

- **app/Config/Generators.php**  
    - `Config\Generators::$views` added entries for `make:request`, `make:test`, and `make:transformer`, and dropped the stale `session:migration` entry.

- **app/Config/Kint.php**  
    - Added `$fileLinkFormat` to configure editor links in the Debug Toolbar and detailed error page. It defaults to `null`, so existing Xdebug link settings continue to apply.

- **app/Config/Logger.php**  
    - `Config\Logger::$handlers` added a new key `stopChainOnFailure` to the `FileHandler` and `ErrorlogHandler` settings.

- **app/Config/Mimes.php**  
    - `Config\Mimes::$mimes` added a new key `md` for Markdown files.

- **app/Config/Modules.php**  
    - `Config\Modules::$aliases` no longer lists `filters`, since the auto-discovery of Filters was removed.

- **app/Config/Routing.php**  
    - `Config\Routing::$placeholderSamples` was added to provide sample values for custom route placeholders so the `spark routes` command can resolve their filters.

- **app/Config/Security.php**  
    - `Config\Security::$csrfFetchMetadata` and `Config\Security::$csrfFetchMetadataRejectSameSite` were added for Fetch Metadata based CSRF protection.

#### Error Views

- **app/Views/errors/cli/error_exception.php**  
    - Shows the backtrace also when the command runs with `-v`.

- **app/Views/errors/html/error_exception.php**
    - Refreshed the detailed HTML exception page with selectable stack frames and request, response, server, file, and memory diagnostics. Merge this view together with **exception.css** and **error_report.php** to adopt the new layout.

- **app/Views/errors/html/exception.css**
    - Added styles for the detailed HTML exception page.

- **app/Views/errors/html/error_report.php**  
    - Added a Markdown error report partial used by **Copy Details**. It includes an excerpt from the first frame if its source is available and lists stack frame names when backtraces are enabled.

### All Changes

This is a list of all files in the **project space** that received changes; many will be simple comments or formatting that have no effect on the runtime:

- @TODO
