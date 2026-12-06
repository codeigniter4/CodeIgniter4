# Upgrading from 4.7.6 to 4.7.7

Please refer to the upgrade instructions corresponding to your installation method.

- [Composer Installation App Starter Upgrading](installing_composer.md#upgrading)
- [Composer Installation Adding CodeIgniter4 to an Existing Project Upgrading](installing_composer.md#upgrading_1)
- [Manual Installation Upgrading](installing_manual.md#upgrading)

## Breaking Changes

### Wildcard Validation

Wildcard rules now check every matching value, including values under empty or dotted array keys and array-valued leaves. A top-level `*` rule now checks every input field. Input that previously passed because these values were skipped may now fail validation.

For wildcard errors, dots and backslashes inside array keys are now escaped in the keys returned by `getErrors()`. If your application maps those error keys to form fields, account for the escaped characters. See [Setting Rules for Array Data](../libraries/validation.md#setting-rules-for-array-data).

Concrete `$field` values passed to custom rules and the keys returned by `getErrors()` identify matched fields, but they are not always valid `dot_array_search()` paths. Review custom rules that derive related-field paths from `$field`. See [Using Closure Rule](../libraries/validation.md#using-closure-rule) for the affected key shapes.

### Double-Encoded URI Paths

URI normalization now encodes any percent signs remaining after its first decoding pass. The router can no longer decode them into additional path characters. For example, a request for `/%2569nternal` no longer matches a route defined as `/internal`.

When `Config\App::$uriProtocol` is set to `PATH_INFO`, percent signs in the already-decoded server value are treated as literal characters and are not decoded again.

Applications that deliberately use double-encoded path characters in route URLs should update those URLs to use single encoding. If an application needs literal percent-encoded text as a route parameter, handle and validate that parameter explicitly instead of relying on the router to decode it again. Continue to validate file paths independently before opening files.

### Positional Binds Are No Longer Replaced Inside Quoted Values

For security reasons, positional bind markers (`?`) are now replaced only outside quoted strings, quoted identifiers, and SQL comments. This corrects the overly broad statement in the 4.7.6 upgrade guide that question mark binds had always ignored markers inside quoted strings: some SQL quoting forms and escaped quotes were not handled correctly. See the [Security advisory GHSA-fwrw-3m6c-cwjh](https://github.com/codeigniter4/CodeIgniter4/security/advisories/GHSA-fwrw-3m6c-cwjh) for details.

Queries that relied on replacing markers in these locations need to be updated. For example, PostgreSQL `DO $$ BEGIN PERFORM ?; END $$; SELECT ?` with two binds now has one eligible marker. Because the bind count does not match, the query remains unchanged. A marker inside a quoted identifier, such as ``SELECT * FROM `?` `` with escaping disabled, is also left untouched. The same applies when an unescaped bind or `RawSql` value was used inside a quoted string.

Move value markers outside quotes and bind complete values instead. For dynamic identifiers or SQL bodies, construct the SQL explicitly from trusted or validated inputs using the appropriate identifier escaping. A bind marker inside a quoted identifier or body is not a parameter.

### File Cache Rejects Directory Separators

For security reasons, `FileHandler::validateKey()` now rejects `/`, `\` and null bytes in the cache item file name, independently of the `Config\Cache::$reservedCharacters` setting. A cache key can no longer point outside the cache directory when that setting is relaxed.

With the default configuration most applications are unaffected, because `/`, `\` and `:` are already reserved characters. Applications that emptied `$reservedCharacters` to share one key namespace between handlers and used directory separators in File cache keys now get an `InvalidArgumentException`. Build keys from identifiers with a controlled format, or hash the input, instead of relaxing `$reservedCharacters`. See [Caching](../libraries/caching.md).

### Environment Route Callbacks

When both `Config\Routing::$autoRoute` and `Config\Feature::$autoRoutesImproved` are `true`, callbacks passed to `$routes->environment()` for other environments are now executed, only to find the controllers they use, when the controllers used in defined routes are collected, for example when an automatically routed request is checked against the defined routes or when `php spark routes` is run. A callback that completes is not executed again; a callback that throws remains pending and is retried the next time the controllers are collected. Their routes, names and filters are not registered, and route settings they change, like `set404Override()`, `setAutoRoute()` or `addPlaceholder()`, are restored afterwards. This prevents, for example, development-only controllers from being reached through Auto Routing (Improved) in production.

You do not need to change the route declarations. If a callback does more than declare routes, move that work outside the callback and guard it with an environment check, like `ENVIRONMENT === 'development'`. Other side effects of the callback, outside the route collection, are not rolled back, and exceptions it throws are not caught.

Callbacks for other environments are not executed when auto-routing is disabled or Auto Routing (Legacy) is used.

### Client IP Resolution Behind Proxies

`getIPAddress()` no longer selects the leftmost address unconditionally from a comma-separated client IP header. This prevents a client from spoofing its address by supplying a header that a trusted reverse proxy preserves and appends to.

The immediate connection peer must still match `Config\App::$proxyIPs` before any client IP header is used. The selected header is now read from right to left, skipping only proxy addresses configured for that same header name, compared case-insensitively. The first address that does not match such a proxy is returned. If every address matches, the leftmost address is returned as before.

To recover the original client address behind multiple proxies, register every trusted intermediate proxy that maintains the selected header. For example:

```
public array $proxyIPs = [
    '10.0.1.200'     => 'X-Forwarded-For',
    '192.168.5.0/24' => 'X-Forwarded-For',
];
```

With this configuration and `REMOTE_ADDR` set to `10.0.1.200`, a header containing `127.0.0.1, 203.0.113.195, 192.168.5.21` returns `203.0.113.195`. If the intermediate proxy `192.168.5.21` is not registered for `X-Forwarded-For`, its address is returned instead. An entry configured for a different header, such as `X-Real-IP`, does not authorize traversal through that proxy in the `X-Forwarded-For` chain.

For a trusted CDN in front of a load balancer, register the CDN's address ranges for the same header. Otherwise, clients behind the same CDN node share the reported IP, affecting throttling keyed by `getIPAddress()`.

Alternatively, configure the proxy that receives connections directly from clients to set a single-address header that overwrites any client-supplied value, and use that header instead. For example, with nginx:

```nginx
proxy_set_header X-Real-IP $remote_addr;
```

```
public array $proxyIPs = [
    '10.0.1.200' => 'X-Real-IP',
];
```

Any downstream proxies must preserve this verified value and prevent requests that bypass the proxy setting it.

For CDN-specific headers such as Cloudflare's `CF-Connecting-IP`, see [Reverse Proxies](../incoming/request.md#reverse-proxies) for the required trust configuration.

Each address examined must be a bare IPv4 or IPv6 address. An invalid or empty entry encountered during traversal causes that header to be ignored; entries are never skipped to search farther left. Addresses containing ports, such as `203.0.113.195:4567` or `[2001:db8::5]:4567`, are not supported. Configure the proxy to supply addresses without ports or use a separate authoritative client IP header. If no usable configured header is found, `getIPAddress()` falls back to the connection peer's address, or `0.0.0.0` if that address is invalid.

Review applications that use the returned address for access control, throttling, session IP matching, or logging, since a different address may now be returned for existing proxy chains. Single-address headers such as `X-Real-IP` continue to work. The default empty `$proxyIPs` configuration is unchanged.

Only trust proxy addresses or networks whose handling of the selected header you can rely on. Do not include client networks in the trusted proxy list. A trusted proxy must append the observed connection peer to the chain or replace untrusted header contents with an independently verified address; forwarding a client-supplied header unchanged is not sufficient.

### Session IDs Are Now Validated

The built-in session handlers now validate client-supplied IDs, so the `session.use_strict_mode` setting already enabled by CodeIgniter is effective. If a request supplies an ID that does not exist in the session store, PHP generates a new ID instead of accepting it. Existing server-issued sessions that are still present in the store continue to work.

Validation is performed for each client-supplied session ID. The database, Redis and Memcached handlers therefore make an additional existence check before reading an existing session.

Applications that deliberately set an unissued session ID must let the server create a session instead.

Custom handlers extending `BaseHandler` that do not define `validateId()` or `updateTimestamp()` need no changes. The default `validateId()` still accepts any ID. Override it to enforce strict mode for a custom store. `BaseHandler` now implements `SessionUpdateTimestampHandlerInterface`. If a subclass already defines either method, its signature must be compatible with `validateId(string $id): bool` or `updateTimestamp(string $id, string $data): bool`. An incompatible signature, including a missing `bool` return type, causes a fatal error when PHP loads the class. Update such methods before upgrading.

## Behavior Changes

### Form Helper Escaping in `form_open()`

`form_open()` now escapes the `$action` attribute value using `esc()`.

Previously, `form_open()` concatenated `$action` directly into `<form action="...">` without escaping. `form_open()` now expects an unescaped URL or URI string. Applications that previously HTML-escaped `$action` (for example, pre-escaped with `esc()` or `htmlspecialchars()`) should remove that escaping, otherwise values such as `&amp;` will be double-escaped (becoming `&amp;amp;`).

### HTML Helper Escaping in `img()` and `script_tag()`

`img()` and `script_tag()` now escape `src` and attribute values using `esc()`:

- `img()` escapes `src` (including relative URIs) and attribute values from the `$src` array, matching `stringify_attributes()` used for `$attributes`.
- `script_tag()` escapes `src` and non-`null` attribute values from `$src`.

Previously, `img()` did not escape relative `src` strings or values in the `$src` array, and `script_tag()` did not escape `src` or any attribute values. Applications that passed already HTML-escaped values (for example, pre-escaped with `esc()` or `htmlspecialchars()`) will now see them double-escaped (such as `&amp;` becoming `&amp;amp;`). Pass raw, unescaped values instead so the helpers escape them once.

### URL Helper Escaping in Link Functions

`anchor()`, `anchor_popup()` and `mailto()` now escape the URL or email address with `esc()` in the `href` attribute, and `anchor_popup()` also escapes it for the JavaScript string in `onclick`. When no title is given, the URL or email address used as the title is escaped too.

Previously these values were inserted as raw HTML. Applications that passed an already HTML-escaped URL (for example `a?x=1&amp;y=2`) will now see it double-escaped. Pass the raw URL instead. The `$title` argument is still inserted as raw HTML.

### URL Helper `auto_link()`

For security reasons, `auto_link()` no longer creates links for URLs using the
`javascript`, `vbscript`, or `data` schemes. Other URI schemes followed by
`://` and URLs starting with `www.` remain supported.

Matched URLs are now HTML-escaped in both the `href` attribute and link text,
without double-escaping existing HTML entities. The resulting HTML source may
differ for URLs containing quotes or ampersands. URLs and e-mail addresses inside
HTML tags or comments, including unclosed ones, are no longer converted, and an
e-mail address inside a generated URL link is no longer processed separately.

`auto_link()` still preserves existing HTML and is not an HTML sanitizer. For
untrusted text, apply [esc()](../general/common_functions.md) before linkifying it:

```php
echo auto_link(esc($userText));
```

### Non-uppercase HTTP Methods Now Run Method Filters and CSRF Protection

On servers that pass non-uppercase HTTP methods through to PHP, requests such as `post` were routed to `POST` handlers but skipped filters configured in `Config\Filters::$methods['POST']` and CSRF verification. These requests now run the same method-specific filters and CSRF checks as uppercase requests. `IncomingRequest::is()` and automatic redirect status selection also treat them consistently. `getMethod()` still returns the method as received.

For non-JSON, non-multipart `PUT`, `PATCH`, and `DELETE` requests, `Validation::withRequest()` now reads the raw body when the method is non-uppercase, rather than `$_REQUEST`.

Applications with clients that send non-uppercase methods should send standard uppercase methods and supply a valid CSRF token where required. A request previously accepted without that token may now receive a 403 response. Global and route-specific filters remain unaffected.

## Project Files

Some files in the **project space** (root, app, public, writable) received updates. Due to these files being outside of the **system** scope they will not be changed without your intervention.

!!! note "Note"
    There are some third-party CodeIgniter modules available to assist with merging changes to the project space: [Explore on Packagist](https://packagist.org/explore/?query=codeigniter4%20updates).

### Content Changes

The following files received significant changes (including deprecations or visual adjustments) and it is recommended that you merge the updated versions with your application:

#### Config

- app/Config/App.php
- app/Config/Boot/development.php
- app/Config/Boot/production.php
- app/Config/Boot/testing.php
- app/Config/Constants.php
- app/Config/Events.php
- app/Config/Modules.php
- app/Config/WorkerMode.php
    - The default `$persistentServices` no longer contains `routes`. Existing installations keep their own copy of this file. If you use the `hostname` or `subdomain` route options in Worker Mode, remove `routes` from `$persistentServices` so routes are reloaded for each request. See [Persistent Services](worker_mode.md#persistent-services).

### All Changes

This is a list of all files in the **project space** that received changes; many will be simple comments or formatting that have no effect on the runtime:

- app/Config/App.php
- app/Config/Boot/development.php
- app/Config/Boot/production.php
- app/Config/Boot/testing.php
- app/Config/Constants.php
- app/Config/Events.php
- app/Config/Modules.php
- app/Config/WorkerMode.php
