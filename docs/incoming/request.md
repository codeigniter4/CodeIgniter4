# Request Class

The request class is an object-oriented representation of an HTTP request. This is meant to work for both incoming, such as a request to the application from a browser, and outgoing requests, like those used to send a request from the application to a third-party application.

This class provides the common functionality they both need, but both cases have custom classes that extend from the Request class to add specific functionality. In practice, you will need to use these classes.

See the documentation for the [IncomingRequest Class](incomingrequest.md) and [CURLRequest Class](../libraries/curlrequest.md) for more usage details.

## Class Reference

## CodeIgniter\HTTP

### Request

#### getIPAddress()

- **Returns**: The user's IP address, if it can be detected. If the IP address  
    is not a valid IP address, it will return `0.0.0.0`.

- **Return type**: `string`

Returns the IP address for the current user. If the IP address is not valid, the method will return `0.0.0.0`:

```php
<?php

echo $request->getIPAddress();
```

!!! important "Important"
    This method takes into account the `Config\App::$proxyIPs` setting and will return the client IP address reported by the HTTP header for the allowed IP address.

##### Reverse Proxies

By default, `getIPAddress()` uses the connection peer's address (`REMOTE_ADDR`). To obtain the client address behind a reverse proxy, configure `Config\App::$proxyIPs` with the proxy addresses or CIDR ranges and the client IP header each proxy maintains:

```
public array $proxyIPs = [
    '10.0.1.200'     => 'X-Forwarded-For',
    '192.168.5.0/24' => 'X-Forwarded-For',
];
```

The connection peer must match a configured proxy before its associated header is used.

!!! note "Changed in version 4.7.7"
    Comma-separated address lists are read from right to left. Proxy addresses configured for the same header name, compared case-insensitively, are skipped. The first address that does not match such a proxy is returned. If every address matches, the leftmost address is returned.

For example, when the connection peer is `10.0.1.200` and the header is:

```http
X-Forwarded-For: 127.0.0.1, 203.0.113.195, 192.168.5.21
```

the configuration above makes `getIPAddress()` return `203.0.113.195`. The earlier value `127.0.0.1` could have been supplied by the client and is not used. If `192.168.5.21` is not registered for `X-Forwarded-For`, its address is returned instead. Registering it for a different header, such as `X-Real-IP`, does not authorize traversal through it in this chain.

Only bare IPv4 and IPv6 addresses are supported. An invalid or empty entry encountered during traversal causes that header to be ignored; the method does not skip it and continue to earlier entries. Addresses with ports, such as `203.0.113.195:4567` or `[2001:db8::5]:4567`, are not supported. If no usable configured header is found, the connection peer's address is used, or `0.0.0.0` if that address is invalid.

Single-address headers such as `X-Real-IP` or Cloudflare's `CF-Connecting-IP` can also be configured in `$proxyIPs`. For direct connections from a CDN, trust only the CDN's addresses for that header. If a trusted load balancer sits between the CDN and the application, it must accept this header only from verified CDN traffic and remove or replace it on other paths.

!!! warning "Trusted Proxy Configuration"
    Trust only proxies that append the observed connection peer to the selected header or replace untrusted header contents with an independently verified client address. Simply passing through a client-supplied header does not make it trustworthy. Register all trusted intermediate proxies that maintain the selected header, and avoid ranges that also include untrusted clients.

#### isValidIP($ip[, $which = ''])

!!! danger "Deprecated since version 4.0.5"
    Use [Validation](../libraries/validation.md) instead.

!!! important "Important"
    This method is deprecated. It will be removed in future releases.

- **Parameters**  
    - **$ip** `string` IP address
    - **$which** `string` IP protocol (`ipv4` or `ipv6`)

- **Returns**: true if the address is valid, false if not

- **Return type**: `bool`

Takes an IP address as input and returns true or false (boolean) depending on whether it is valid or not.

!!! note "Note"
    The `$request->getIPAddress()` method above automatically validates the IP address.

    ```php
    <?php

    if (! $request->isValidIP($ip)) {
        echo 'Not Valid';
    } else {
        echo 'Valid';
    }
    ```

Accepts an optional second string parameter of `ipv4` or `ipv6` to specify an IP format. The default checks for both formats.

#### getMethod()

- **Returns**: HTTP request method
- **Return type**: `string`

Returns the `$_SERVER['REQUEST_METHOD']`.

```php
<?php

echo $request->getMethod(); // Outputs: POST
```

#### setMethod($method)

!!! danger "Deprecated since version 4.0.5"
    Use `CodeIgniter\HTTP\Request::withMethod()` instead.

- **Parameters**  
    - **$method** `string` Sets the request method. Used when spoofing the request.

- **Returns**: This request

- **Return type**: `Request`

#### withMethod($method)

!!! success "Available from version 4.0.5"

- **Parameters**  
    - **$method** `string` Sets the request method.

- **Returns**: New request instance

- **Return type**: `Request`

#### getServer([$index = null[, $filter = null[, $flags = null]]])

- **Parameters**  
    - **$index** `mixed` Value name
    - **$filter** `int` The type of filter to apply. A list of filters can be found in the [PHP manual](https://www.php.net/manual/en/filters.php).
    - **$flags** `int|array` Flags to apply. A list of flags can be found in the [PHP manual](https://www.php.net/manual/en/filter.constants.php#filter.constants.flags.generic).

- **Returns**: `$_SERVER` item value if found, null if not

- **Return type**: `mixed`

This method is identical to the `getPost()`, `getGet()` and `getCookie()` methods from the [IncomingRequest Class](incomingrequest.md), only it fetches server data (`$_SERVER`):

```php
<?php

$request->getServer('some_data');
```

To return an array of multiple `$_SERVER` values, pass all the required keys as an array.

```php
<?php

$request->getServer(['SERVER_PROTOCOL', 'REQUEST_URI']);
```

#### getEnv([$index = null[, $filter = null[, $flags = null]]])

!!! danger "Deprecated since version 4.4.4"
    This method has never worked. Use `env()` instead.

- **Parameters**  
    - **$index** `mixed` Value name
    - **$filter** `int` The type of filter to apply. A list of filters can be found in the [PHP manual](https://www.php.net/manual/en/filters.php).
    - **$flags** `int|array` Flags to apply. A list of flags can be found in the [PHP manual](https://www.php.net/manual/en/filter.constants.php#filter.constants.flags.generic).

- **Returns**: `$_ENV` item value if found, null if not

- **Return type**: `mixed`

This method is identical to the `getPost()`, `getGet()` and `getCookie()` methods from the [IncomingRequest Class](incomingrequest.md), only it fetches env data (`$_ENV`):

```php
<?php

$request->getEnv('some_data');
```

To return an array of multiple `$_ENV` values, pass all the required keys as an array.

```php
<?php

$request->getEnv(['CI_ENVIRONMENT', 'S3_BUCKET']);
```

#### setGlobal($method, $value)

- **Parameters**  
    - **$method** `string` Method name
    - **$value** `mixed` Data to be added

- **Returns**: This request

- **Return type**: `Request`

Allows manually setting the value of a PHP global, like `$_GET`, `$_POST`, etc.

#### fetchGlobal($method [, $index = null[, $filter = null[, $flags = null]]])

- **Parameters**  
    - **$method** `string` Input filter constant
    - **$index** `mixed` Value name
    - **$filter** `int` The type of filter to apply. A list of filters can be found in the [PHP manual](https://www.php.net/manual/en/filters.php).
    - **$flags** `int|array` Flags to apply. A list of flags can be found in the [PHP manual](https://www.php.net/manual/en/filter.constants.php#filter.constants.flags.generic).

- **Return type**: `mixed`

Fetches one or more items from a global, like cookies, get, post, etc. Can optionally filter the input when you retrieve it by passing in a filter.
