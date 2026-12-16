# Caching Driver

CodeIgniter features wrappers around some of the most popular forms of fast and dynamic caching. All but file-based caching have specific server requirements, and a Fatal Exception will be thrown if server requirements are not met.

## Example Usage

The following example shows a common usage pattern within your controllers.

```php
<?php

$foo = cache('foo');

if ($foo === null) {
    echo 'Saving to the cache!<br>';
    $foo = 'foobarbaz!';

    // Save into the cache for 5 minutes
    cache()->save('foo', $foo, 300);
}

echo $foo;
```

You can grab an instance of the cache engine directly through the global function `service()`:

```php
<?php

$cache = service('cache');

$foo = $cache->get('foo');
```

!!! warning "Warning"
    Cached values are restored with PHP's native unserialization, which can load classes and instantiate objects. Anyone able to write to the cache storage (the cache directory, Redis, or Memcached) may therefore be able to execute code in your application. Never share the storage with untrusted parties, and only read values that were written through the Cache library.

## Configuring the Cache

All configuration for the cache engine is done in **app/Config/Cache.php**. In that file, the following items are available.

### $handler

This is the name of the handler that should be used as the primary handler when starting up the engine. Available names are: apcu, dummy, file, memcached, redis, predis, wincache.

### $backupHandler

In the case that the first choice `$handler` is not available, this is the next cache handler to load. This is commonly the `File` handler since the file system is always available, but may not fit more complex, multi-server setups.

### $prefix

If you have more than one application using the same cache storage, you can add a custom prefix string here that is prepended to all key names.

### $ttl

The default number of seconds to save items when none is specified.

WARNING: This is not used by framework handlers where 60 seconds is hard-coded, but may be useful to projects and modules. This will replace the hard-coded value in a future release.

### $reservedCharacters

A string of characters that are not allowed in cache keys or tags. Handlers throw an `InvalidArgumentException` when a key contains one of them. The default, `{}()/\@:`, is required for PSR-6 compliance.

Relaxing `$reservedCharacters` relaxes key validation for every cache handler. The File handler still rejects `/`, `\` and null bytes in the resulting file name, so a cache key cannot point outside the cache directory. The characters left in `$reservedCharacters` still keep keys from being interpreted differently by a handler or by the file system.

On Windows, keep `:` reserved: it separates an NTFS alternate data stream, so a key such as `file:stream` refers to a stream of a file in the cache directory rather than to a new cache item.

Do not use unvalidated user input directly as a cache key. Build keys from identifiers with a controlled format, or hash the input:

```php
$key = 'search_' . hash('sha256', $userInput);
```

### $file

This is an array of settings specific to the **File** handler to determine how it should save the cache files.

Cache files whose names start with a dot are not fully supported by the File handler: `getCacheInfo()` does not report them, `deleteMatching()` wildcard patterns do not match them, and `clean()` / `cache:clear` do not delete them. Avoid keys and prefixes that produce a leading dot.

### $memcached

This is an array of servers that will be used when using the **Memcached** handler.

### $redis

The settings for the Redis server that you wish to use when using the **Redis** and **Predis** handlers.

## Command-Line Tools

CodeIgniter ships with several [commands](../cli/spark_commands.md) that are available from the command line to help you work with Cache. These tools are not required to use the Cache driver, but might help you.

### cache:clear

Clears the current system caches:

```console
php spark cache:clear
```

### cache:info

Shows file cache information in the current system:

```console
php spark cache:info
```

!!! note "Note"
    This command only supports the File cache handler.

## Class Reference

## CodeIgniter\Cache

### CacheInterface

#### isSupported()

- **Returns**: `true` if supported, `false` if not
- **Return type**: `bool`

#### get($key): mixed

- **Parameters**  
    - **$key** `string` Cache item name

- **Returns**: Item value or `null` if not found

- **Return type**: `mixed`

This method will attempt to fetch an item from the cache store. If the item does not exist, the method will return null.

Example:

```php
<?php

$foo = $cache->get('my_cached_item');
```

#### remember(string $key, callable|int $ttl, Closure $callback)

- **Parameters**  
    - **$key** `string` Cache item name
    - **$ttl** `callable|int` Time to live in seconds
    - **$callback** `Closure` Callback to invoke when the cache item returns null

- **Returns**: The value of the cache item

- **Return type**: `mixed`

Gets an item from the cache. If `null` was returned, this will invoke the callback and save the result. Either way, this will return the value.

The `$ttl` parameter may also be a callable, allowing the TTL to be determined dynamically at runtime. This is especially useful when the expiration time depends on the computed value or requires an expensive calculation.

When a callable is provided, it is executed only on a cache miss, after the callback has been invoked. The callable always receives the computed value as its first argument:

```php
<?php

// Simple dynamic TTL
$cache->remember('key', static fn ($value) => 60, static fn () => fetchData());

// Value-aware TTL
$cache->remember(
    'key',
    static fn ($value) => $value->expires_at - time(),
    static fn () => fetchData(),
);
```

This ensures that TTL computation is deferred until necessary and avoids unnecessary overhead when the cache item already exists.

!!! note "Note"
    Prior to v4.8.0, the second parameter only accepted an integer TTL value. The ability to pass a callable was added in v4.8.0.

!!! note "Note"
    When using the APCu cache handler, providing a callable TTL disables the use of `apcu_entry()` and falls back to a manual cache retrieval and storage process. As a result, the operation is no longer atomic and may be subject to race conditions under high concurrency.

    If atomic behavior is required, use an integer TTL value.

#### save(string $key, $data[, int $ttl = 60])

- **Parameters**  
    - **$key** `string` Cache item name
    - **$data** `mixed` the data to save
    - **$ttl** `int` Time To Live, in seconds (default 60)

- **Returns**: `true` on success, `false` on failure

- **Return type**: `bool`

This method will save an item to the cache store. If saving fails, the method will return `false`.

Example:

```php
<?php

$cache->save('cache_item_id', 'data_to_cache');
```

#### delete($key): bool

- **Parameters**  
    - **$key** `string` name of cached item

- **Returns**: `true` on success, `false` on failure

- **Return type**: `bool`

This method will delete a specific item from the cache store. If item deletion fails, the method will return false.

Example:

```php
<?php

$cache->delete('cache_item_id');
```

#### deleteMatching($pattern): integer

- **Parameters**  
    - **$pattern** `string` glob-style pattern to match cached item keys

- **Returns**: number of deleted items

- **Return type**: `integer`

This method will delete multiple items from the cache store at once by matching their keys against a glob-style pattern. It will return the total number of deleted items.

!!! important "Important"
    This method is only implemented for the File, Redis and Predis handlers. Due to limitations, it couldn't be implemented for the Memcached and Wincache handlers.

!!! note "Note"
    With the File handler, the pattern is matched against cache file names only and cannot match files in subdirectories. A pattern containing a forward slash (`/`) therefore never matches.

Example:

```php
<?php

$cache->deleteMatching('prefix_*'); // deletes all items of which keys start with "prefix_"
$cache->deleteMatching('*_suffix'); // deletes all items of which keys end with "_suffix"
```

For more information on glob-style syntax, please see [Glob (programming)](https://en.wikipedia.org/wiki/Glob_(programming)#Syntax).

#### increment($key[, $offset = 1]): mixed

- **Parameters**  
    - **$key** `string` Cache ID
    - **$offset** `int` Step/value to add

- **Returns**: New value on success, `false` on failure

- **Return type**: `mixed`

Performs atomic incrementation of a raw stored value.

Example:

```php
<?php

// 'iterator' has a value of 2
$cache->increment('iterator'); // 'iterator' is now 3
$cache->increment('iterator', 3); // 'iterator' is now 6
```

#### decrement($key[, $offset = 1]): mixed

- **Parameters**  
    - **$key** `string` Cache ID
    - **$offset** `int` Step/value to reduce by

- **Returns**: New value on success, `false` on failure

- **Return type**: `mixed`

Performs atomic decrementation of a raw stored value.

Example:

```php
<?php

// 'iterator' has a value of 6
$cache->decrement('iterator'); // 'iterator' is now 5
$cache->decrement('iterator', 2); // 'iterator' is now 3
```

!!! important "Important"
    Memcached counters are unsigned and saturate at `0` instead of going negative. Decrementing a key that does not yet exist initializes it to `0` (rather than `-$offset`, as the File, Redis, and Predis handlers do), and decrementing an existing counter below `0` clamps it at `0`.

#### clean()

- **Returns**: `true` on success, `false` on failure
- **Return type**: `bool`

This method will 'clean' the entire cache. If the deletion of the cache files fails, the method will return false.

Example:

```php
<?php

$cache->clean();
```

#### getCacheInfo()

- **Returns**: Information on the entire cache database
- **Return type**: `mixed`

This method will return information on the entire cache.

Example:

```php
<?php

var_dump($cache->getCacheInfo());
```

!!! note "Note"
    The information returned and the structure of the data are dependent on which adapter is being used.

#### getMetadata(string $key)

- **Parameters**  
    - **$key** `string` Cache item name

- **Returns**: Metadata for the cached item. `null` for missing items, or an array with at least the "expire" key for absolute epoch expiry (`null` for never expires).

- **Return type**: `array|null`

This method will return detailed information on a specific item in the cache.

Example:

```php
<?php

var_dump($cache->getMetadata('my_cached_item'));
```

!!! note "Note"
    The information returned and the structure of the data are dependent on which adapter is being used. Some adapters (File, Memcached, Wincache) still return `false` for missing items.

#### validateKey(string $key, string $prefix)

- **Parameters**  
    - **$key** `string` Potential cache key
    - **$prefix** `string` Optional prefix

- **Returns**: The verified and prefixed key. If the key exceeds the driver's max key length it will be hashed.

- **Return type**: `string`

This method is used by handler methods to check that keys are valid. It will throw an `InvalidArgumentException` for non-strings, invalid characters, and empty lengths. The File handler additionally rejects `/`, `\` and null bytes in the resulting file name, even when `Config\Cache::$reservedCharacters` is relaxed.

Example:

```php
<?php

use CodeIgniter\Cache\Handlers\BaseHandler;

$prefixedKey = BaseHandler::validateKey($key, $prefix);
```

## Drivers

### APCu Caching

APCu is an in-memory key-value store for PHP.

To use it, you need the [APCu PHP extension](https://www.php.net/apcu).

### File-based Caching

This requires a cache directory to be writable by the application.

Use this with care, and make sure to benchmark your application, as a point can come where disk I/O will negate positive gains from caching.

### Memcached Caching

Memcached servers can be specified in the cache configuration file. Available options are:

```php
<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

class Cache extends BaseConfig
{
    // ...

    /**
     * @var array{host?: string, port?: int, weight?: int, raw?: bool}
     */
    public array $memcached = [
        'host'   => '127.0.0.1',
        'port'   => 11211,
        'weight' => 1,
        'raw'    => false,
    ];

    // ...
}
```

For more information on Memcached, please see [https://www.php.net/memcached](https://www.php.net/memcached).

### WinCache Caching

Under Windows, you can also utilize the WinCache driver.

For more information on WinCache, please see [https://www.php.net/wincache](https://www.php.net/wincache).

### Redis Caching

Redis is an in-memory key-value store which can operate in LRU cache mode. To use it, you need the [Redis server and phpredis PHP extension](https://github.com/phpredis/phpredis).

Config options to connect to the Redis server are stored in the cache configuration file. Available options are:

```php
<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

class Cache extends BaseConfig
{
    // ...

    /**
     * @var array{
     *     host?: string,
     *     password?: string|null,
     *     port?: int,
     *     timeout?: int,
     *     async?: bool,
     *     persistent?: bool,
     *     database?: int
     * }
     */
    public array $redis = [
        'host'       => '127.0.0.1',
        'password'   => null,
        'port'       => 6379,
        'async'      => false, // specific to Predis and ignored by the native Redis extension
        'persistent' => false,
        'timeout'    => 0,
        'database'   => 0,
    ];

    // ...
}
```

For more information on Redis, please see [https://redis.io](https://redis.io).

### Predis Caching

Predis is a flexible and feature-complete PHP client library for the Redis key-value store. To use it, run the following from the command line inside your project root:

```console
composer require predis/predis
```

For more information on Predis, please see [https://github.com/nrk/predis](https://github.com/nrk/predis).

### Dummy Cache

This is a caching backend that will always 'miss.' It stores no data, but lets you keep your caching code in place in environments that don't support your chosen cache.
