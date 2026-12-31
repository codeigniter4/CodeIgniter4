# Worker Mode

!!! success "Available from version 4.7.0"

!!! important "Important"
    Worker Mode is currently **experimental**. The only officially supported worker implementation is **FrankenPHP**, which is backed by the PHP Foundation.

## Introduction

### What is Worker Mode?

Worker Mode is a performance optimization feature that allows CodeIgniter to handle multiple HTTP requests within the same bootstrapped application. PHP-FPM also reuses worker processes, but normally initializes and tears down the application for each request.

#### Traditional PHP vs Worker Mode

**Traditional PHP (PHP-FPM)**

In traditional PHP, each HTTP request goes through this cycle:

1.  Web server receives the request and passes it to an available PHP-FPM worker process
2.  PHP loads the required files, using cached bytecode when OPcache is enabled
3.  Framework bootstraps: autoloader, configuration, services, routes
4.  Database connections are established
5.  Request is processed and response is sent
6.  Request resources are released, including non-persistent connections
7.  Application state is torn down, and the worker process can handle another request

This "shared nothing" architecture is simple and safe, but inefficient for high-traffic applications because steps 2-4 repeat for every single request.

**Worker Mode**

In Worker Mode, the lifecycle changes dramatically:

1.  Worker process starts and performs one-time initialization:
    - Loads and parses all required files (cached in OPcache)
    - Bootstraps framework: autoloader, configuration, services
    - Establishes database and cache connections
2.  For each incoming request:
    - Reuses existing connections and cached resources
    - Resets only request-specific state (superglobals, request/response objects)
    - Reloads the route definitions, so the routes limited with the `hostname` or `subdomain` options are matched against the current request
    - Processes request and sends response
    - Cleans up request-specific data
3.  Worker continues running, ready for the next request

This approach eliminates redundant initialization work and connection overhead, resulting in **2-3x performance improvements** for typical database-driven applications.

### How CodeIgniter Manages State

The key challenge in Worker Mode is preventing state from leaking between requests. CodeIgniter handles this through several mechanisms:

**Services Reset**  
Most services are destroyed and recreated for each request. Only services listed in `$persistentServices` survive between requests.

**Factories Reset**  
All Factories (Models, Config instances) are reset between requests, ensuring fresh instances without stale data.

**Superglobals Isolation**  
Request data (`$_GET`, `$_POST`, `$_SERVER`, etc.) is properly isolated per request through the Superglobals service.

**Connection Persistence**  
Database and cache connections are validated at request start and reused if healthy. Unhealthy connections are automatically re-established.

## Getting Started

### Installation

1.  Install FrankenPHP following the [official documentation](https://frankenphp.dev/)

    You can use a static binary or Docker. Here, we assume a static binary, which can be [downloaded directly](https://github.com/php/frankenphp/releases/).

2.  Install the Worker Mode template files using the spark command:

    ```console
    php spark worker:install
    ```

    This command creates two files:

    - **Caddyfile** - FrankenPHP configuration file with worker mode enabled
    - **public/frankenphp-worker.php** - Worker entry point that handles the request loop

3.  Configure your worker settings in **app/Config/WorkerMode.php** if needed. The defaults are recommended for most applications.

!!! note "Note"
    When changing the project directory, see the section [Renaming or Relocating the Application Directory](../general/managing_apps.md#renaming-or-relocating-the-application-directory) and update your **public/frankenphp-worker.php**.

### Running the Worker

Start FrankenPHP using the generated Caddyfile:

```console
frankenphp run
```

The server will start with worker mode enabled, handling requests through the worker entry point.

To run in the background (daemon mode):

```console
frankenphp start
```

### Uninstalling

To remove the Worker Mode template files:

```console
php spark worker:uninstall
```

This removes the **Caddyfile** and **public/frankenphp-worker.php** files.

### Running on Other Worker Servers

**public/frankenphp-worker.php** drives the request loop with two methods of the application returned by `Boot::bootWorker()`. A worker for another long-running server calls them in the same places:

```php
$app = Boot::bootWorker($paths);
// Under the CLI SAPI (RoadRunner, Swoole), bootWorker() sets the context to
// 'php-cli', so set it to 'web' to build an IncomingRequest.
$app->setContext('web');
$workerConfig = config('WorkerMode');

// For each request, once the server has filled the superglobals:
$app->prepareForWorkerRequest();
$app->run();

// Once the response has been sent:
$app->cleanupAfterWorkerRequest($workerConfig);
```

`prepareForWorkerRequest()` reconnects the database and cache, reads the request from `$_SERVER`, `$_GET`, `$_POST`, `$_COOKIE`, `$_FILES`, and `$_REQUEST`, and resets the request-specific state. `cleanupAfterWorkerRequest()` closes the session, rolls back unfinished transactions, and resets Factories, non-persistent services, the event listeners in `$resetEventListeners`, and the Debug Toolbar.

`Boot::bootWorker()` determines the application context with `is_cli()`. Under the CLI SAPI, used by servers such as RoadRunner and Swoole, that gives `php-cli` even when the superglobals hold an HTTP request, and `CodeIgniter::getRequestObject()` then creates a `CLIRequest`. Call `$app->setContext('web')` once after `Boot::bootWorker()`, as in the example. The two methods only cover CodeIgniter's own state: the worker runtime remains responsible for filling the superglobals from its HTTP request and for sending CodeIgniter's response back through the server.

## Performance Benchmarks

Worker Mode typically provides **2-3x performance improvements** for database-driven applications. The actual gains depend on your application's characteristics:

| Scenario | Expected Improvement |
|----|----|
| **Simple endpoints** | Applications returning minimal JSON responses show modest improvements (10-30%), as there's little bootstrap overhead to eliminate. |
| **Database queries** | Endpoints performing database queries typically see **2-3x** improvements from connection reuse and reduced initialization overhead. |
| **Complex bootstrap** | Applications with many services or configuration see the largest gains, as this overhead is eliminated entirely. |

### Worker Count Considerations

Total throughput scales with worker count. Match worker count to your typical concurrency patterns and available CPU cores. Too few workers limit concurrency; too many waste memory.

### First Request Latency

The initial request to each worker is slower due to bootstrap and connection establishment. Subsequent requests benefit from cached resources and persistent connections.

## Configuration

All worker mode configuration is managed through the **app/Config/WorkerMode.php** file.

### Configuration Options

| Option | Type | Description |
|----|----|----|
| **$persistentServices** | array | Services that persist across requests and are not reset. Services not in this list are destroyed after each request to prevent state leakage. Default: `['autoloader', 'locator', 'exceptions', 'commands', 'codeigniter', 'superglobals', 'cache']` |
| **$resetEventListeners** | array | Event names whose listeners are removed between requests. Use this when you register event listeners inside other event callbacks rather than at the top level of **Config/Events.php**, which would cause them to accumulate across requests. Default: `[]` |
| **$forceGarbageCollection** | bool | Whether to force garbage collection after each request. `true` (default, recommended): Prevents memory leaks. `false`: Relies on PHP's automatic garbage collection. |

### Persistent Services

The `$persistentServices` array controls which services survive between requests. The default configuration includes:

| Service | Purpose |
|----|----|
| `autoloader` | PSR-4 autoloading configuration. Safe to persist as class maps don't change. |
| `locator` | File locator for finding framework files. Caches file paths for performance. |
| `exceptions` | Exception handler. Its request state is cleared before each request. |
| `commands` | CLI commands registry. Only used during worker startup. |
| `codeigniter` | Main application instance. Orchestrates the request/response cycle. |
| `superglobals` | Superglobals wrapper. Properly isolated per request internally. |
| `cache` | Cache service. Maintains connections to cache backends (Redis, Memcached). |

!!! note "Note"
    The `routes` service is **not** persistent by default. `RouteCollection` reads the request host while it loads the route definitions, and drops the routes limited with the `hostname` or `subdomain` options that do not match the current request. A persistent route collection would keep the decision made for the first request the worker served, so the routes restricted to a hostname would be reachable from any host, or not reachable at all, until the worker restarted. The route definitions are therefore loaded again for each request, as in traditional PHP.

!!! warning "Warning"
    Adding services to `$persistentServices` without understanding their state management can cause data leakage between requests. Only persist services that are truly stateless or manage their own request isolation. A persistent service also keeps the dependencies it was created with, such as the logger, even when those services are reset between requests.

### Reset Event Listeners

!!! success "Available from version 4.7.1"

Event listeners registered at the top level of **Config/Events.php** are loaded once at worker startup and persist correctly across requests. However, if you register a listener inside another event's callback, it will be re-registered on every request and accumulate:

```php
<?php

use CodeIgniter\Events\Events;

// This runs every request — the 'my_event' listener stacks up indefinitely
Events::on('pre_system', static function (): void {
    Events::on('my_event', 'MyClass::myMethod');
});
```

To clean up such listeners between requests, add the event name to `$resetEventListeners` in **app/Config/WorkerMode.php**:

```php
<?php

namespace Config;

class WorkerMode
{
    // ...

    /**
     * @var list<string>
     */
    public array $resetEventListeners = ['my_event'];
}
```

!!! note "Note"
    The recommended approach is to register listeners at the top level of **Config/Events.php** instead of inside callbacks. Use `$resetEventListeners` only when registering inside a callback is unavoidable.

## Optimize Configuration

The `app/Config/Optimize.php` configuration options (Config Caching and File Locator Caching) should **NOT** be used with Worker Mode.

These optimizations were designed for traditional PHP where each request starts fresh. In Worker Mode, the persistent process already provides these benefits naturally, and enabling them can cause issues with stale data.

!!! warning "Warning"
    Do not enable `$configCacheEnabled` or `$locatorCacheEnabled` in **app/Config/Optimize.php** when using Worker Mode.

### OPcache Settings

Worker Mode benefits significantly from OPcache. Ensure it's enabled and properly configured:

```ini
opcache.enable=1
opcache.memory_consumption=256
opcache.max_accelerated_files=20000
opcache.validate_timestamps=0  ; In production only
```

## Important Considerations

### State Management

Since the PHP process persists across requests, careful attention to state management is essential:

- **Avoid static properties** for request-specific data, as these persist between requests
- **Be cautious with singletons** that might retain request state
- **Clean up resources** like file handles and database cursors after each request
- **Don't store user data** in class properties that persist across requests

PHP's default locale and default timezone are restored to the values in `Config\App` between requests, so a request that changes either of them does not affect the next one.

### Registrars

Config registrars (`Config/Registrar.php` files) work correctly in Worker Mode. Registrar files are discovered once when the worker starts, and registrar logic is applied every time a Config class is instantiated. Each request gets a fresh Config instance with registrars applied.

### Memory Management

Monitor memory usage:

```console
ps aux | grep frankenphp
```

If memory grows continuously:

- Verify garbage collection is enabled (`$forceGarbageCollection = true`)
- Ensure resources are properly closed after use
- Unset large objects when no longer needed
- Check for circular references that prevent garbage collection

### Debugging

Worker Mode can make debugging more challenging since the process persists across requests:

- **Restart workers after code changes** - workers don't auto-reload modified files
- **Check logs** in **writable/logs/** for connection and state-related issues
- **Use logging liberally** to trace request flow across the persistent process

### Error Handling

When a request ends with an uncaught exception, such as a `PageNotFoundException`, the exception handler displays the error and returns to the worker loop, which cleans up after the request as usual. The worker does not restart.

If you use a custom exception handler (see [Custom Exception Handlers](../general/errors.md#custom-exception-handlers)), do not call `exit()` in it. In Worker Mode, `exit()` ends the worker script, and FrankenPHP has to boot a new one.

### Session and Cache Handlers

**File-based handlers** may experience file locking contention between workers. For production environments, consider using:

- **Redis** or **Memcached** for sessions and cache
- These provide better concurrency and automatic connection persistence

### Database Connections

Database connections are automatically managed:

- Connections persist across requests for performance
- Connections are validated at the start of each request
- Failed connections are automatically re-established
- Uncommitted transactions are rolled back at the end of each request, and an error is logged
- If rollback fails, the connection is closed and reconnection is attempted before the next request
