# Upgrading from 4.7.6 to 4.7.7

Please refer to the upgrade instructions corresponding to your installation method.

- [Composer Installation App Starter Upgrading](installing_composer.md#upgrading)
- [Composer Installation Adding CodeIgniter4 to an Existing Project Upgrading](installing_composer.md#upgrading_1)
- [Manual Installation Upgrading](installing_manual.md#upgrading)

## Mandatory File Changes

## Breaking Changes

### File Cache Rejects Directory Separators

For security reasons, `FileHandler::validateKey()` now rejects `/`, `\` and null bytes in the cache item file name, independently of the `Config\Cache::$reservedCharacters` setting. A cache key can no longer point outside the cache directory when that setting is relaxed.

With the default configuration most applications are unaffected, because `/`, `\` and `:` are already reserved characters. Applications that emptied `$reservedCharacters` to share one key namespace between handlers and used directory separators in File cache keys now get an `InvalidArgumentException`. Build keys from identifiers with a controlled format, or hash the input, instead of relaxing `$reservedCharacters`. See [Caching](../libraries/caching.md).

### Environment Route Callbacks

When both `Config\Routing::$autoRoute` and `Config\Feature::$autoRoutesImproved` are `true`, callbacks passed to `$routes->environment()` for other environments are now executed, only to find the controllers they use, when the controllers used in defined routes are collected, for example when an automatically routed request is checked against the defined routes or when `php spark routes` is run. A callback that completes is not executed again; a callback that throws remains pending and is retried the next time the controllers are collected. Their routes, names and filters are not registered, and route settings they change, like `set404Override()`, `setAutoRoute()` or `addPlaceholder()`, are restored afterwards. This prevents, for example, development-only controllers from being reached through Auto Routing (Improved) in production.

You do not need to change the route declarations. If a callback does more than declare routes, move that work outside the callback and guard it with an environment check, like `ENVIRONMENT === 'development'`. Other side effects of the callback, outside the route collection, are not rolled back, and exceptions it throws are not caught.

Callbacks for other environments are not executed when auto-routing is disabled or Auto Routing (Legacy) is used.

## Breaking Enhancements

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

## Project Files

Some files in the **project space** (root, app, public, writable) received updates. Due to these files being outside of the **system** scope they will not be changed without your intervention.

!!! note "Note"
    There are some third-party CodeIgniter modules available to assist with merging changes to the project space: [Explore on Packagist](https://packagist.org/explore/?query=codeigniter4%20updates).

### Content Changes

The following files received significant changes (including deprecations or visual adjustments) and it is recommended that you merge the updated versions with your application:

#### Config

- **app/Config/WorkerMode.php**
    - The default `$persistentServices` no longer contains `routes`. Existing installations keep their own copy of this file. If you use the `hostname` or `subdomain` route options in Worker Mode, remove `routes` from `$persistentServices` so routes are reloaded for each request. See [Persistent Services](worker_mode.md#persistent-services).

### All Changes

This is a list of all files in the **project space** that received changes; many will be simple comments or formatting that have no effect on the runtime:

- @TODO
