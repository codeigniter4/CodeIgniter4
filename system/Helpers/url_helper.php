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

use CodeIgniter\HTTP\CLIRequest;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\SiteURI;
use CodeIgniter\HTTP\URI;
use CodeIgniter\Router\Exceptions\RouterException;
use Config\App;
use Config\Hostnames;

// CodeIgniter URL Helpers

if (! function_exists('site_url')) {
    /**
     * Returns a site URL as defined by the App config.
     *
     * @param list<string>|string $relativePath URI string or array of URI segments.
     * @param string|null         $scheme       URI scheme. E.g., http, ftp. If empty
     *                                          string '' is set, a protocol-relative
     *                                          link is returned.
     * @param App|null            $config       Alternate configuration to use.
     */
    function site_url($relativePath = '', ?string $scheme = null, ?App $config = null): string
    {
        $currentURI = service('request')->getUri();

        assert($currentURI instanceof SiteURI);

        return $currentURI->siteUrl($relativePath, $scheme, $config);
    }
}

if (! function_exists('base_url')) {
    /**
     * Returns the base URL as defined by the App config.
     * Base URLs are trimmed site URLs without the index page.
     *
     * @param list<string>|string $relativePath URI string or array of URI segments.
     * @param string|null         $scheme       URI scheme. E.g., http, ftp. If empty
     *                                          string '' is set, a protocol-relative
     *                                          link is returned.
     */
    function base_url($relativePath = '', ?string $scheme = null): string
    {
        $currentURI = service('request')->getUri();

        assert($currentURI instanceof SiteURI);

        return $currentURI->baseUrl($relativePath, $scheme);
    }
}

if (! function_exists('current_url')) {
    /**
     * Returns the current full URL based on the Config\App settings and IncomingRequest.
     *
     * @param bool                 $returnObject True to return an object instead of a string
     * @param IncomingRequest|null $request      A request to use when retrieving the path
     *
     * @return ($returnObject is true ? URI : string) When returning string, the query and fragment parts are removed.
     *                                                When returning URI, the query and fragment parts are preserved.
     */
    function current_url(bool $returnObject = false, ?IncomingRequest $request = null): string|URI
    {
        $request ??= service('request');
        /** @var CLIRequest|IncomingRequest $request */
        $uri = $request->getUri();

        return $returnObject ? $uri : URI::createURIString($uri->getScheme(), $uri->getAuthority(), $uri->getPath());
    }
}

if (! function_exists('previous_url')) {
    /**
     * Returns the previous URL the current visitor was on. For security reasons
     * we first check in a saved session variable, if it exists, and use that.
     * If that's not available, however, we'll use a sanitized url from $_SERVER['HTTP_REFERER']
     * which can be set by the user so is untrusted and not set by certain browsers/servers.
     *
     * @return ($returnObject is true ? URI : string)
     */
    function previous_url(bool $returnObject = false): string|URI
    {
        // Grab from the session first, if we have it,
        // since it's more reliable and safer.
        if (isset($_SESSION)) {
            $referer = session('_ci_previous_url');
        }

        // Otherwise, grab a sanitized version from $_SERVER.
        $referer ??= request()->getServer('HTTP_REFERER', FILTER_SANITIZE_URL) ?? site_url('/');

        return $returnObject ? new URI($referer) : $referer;
    }
}

if (! function_exists('uri_string')) {
    /**
     * URL String
     *
     * Returns the path part (relative to baseURL) of the current URL
     */
    function uri_string(): string
    {
        // The value of service('request')->getUri()->getPath() returns
        // full URI path.
        $uri = service('request')->getUri();

        $path = $uri instanceof SiteURI ? $uri->getRoutePath() : $uri->getPath();

        return ltrim($path, '/');
    }
}

if (! function_exists('index_page')) {
    /**
     * Index page
     *
     * Returns the "index_page" from your config file
     *
     * @param App|null $altConfig Alternate configuration to use
     */
    function index_page(?App $altConfig = null): string
    {
        // use alternate config if provided, else default one
        $config = $altConfig ?? config(App::class);

        return $config->indexPage;
    }
}

if (! function_exists('anchor')) {
    /**
     * Anchor Link
     *
     * Creates an anchor based on the local URL.
     *
     * @param list<string>|string                      $uri        URI string or array of URI segments
     * @param string                                   $title      The link title
     * @param array<string, scalar|null>|object|string $attributes Any attributes
     * @param App|null                                 $altConfig  Alternate configuration to use
     */
    function anchor($uri = '', string $title = '', $attributes = '', ?App $altConfig = null): string
    {
        // use alternate config if provided, else default one
        $config = $altConfig ?? config(App::class);

        $siteUrl = is_array($uri) ? site_url($uri, null, $config) : (preg_match('#^(\w+:)?//#i', $uri) ? $uri : site_url($uri, null, $config));
        $siteUrl = rtrim($siteUrl, '/');

        if ($title === '') {
            $title = esc($siteUrl);
        }

        if ($attributes !== '') {
            $attributes = stringify_attributes($attributes);
        }

        return sprintf('<a href="%s"%s>%s</a>', esc($siteUrl), $attributes, $title);
    }
}

if (! function_exists('anchor_popup')) {
    /**
     * Anchor Link - Pop-up version
     *
     * Creates an anchor based on the local URL. The link
     * opens a new window based on the attributes specified.
     *
     * @param string                                         $uri        the URL
     * @param string                                         $title      the link title
     * @param array<string, scalar|null>|false|object|string $attributes any attributes
     * @param App|null                                       $altConfig  Alternate configuration to use
     */
    function anchor_popup($uri = '', string $title = '', $attributes = false, ?App $altConfig = null): string
    {
        $config = $altConfig ?? config(App::class);

        $siteUrl = preg_match('#^(\w+:)?//#i', $uri) ? $uri : site_url($uri, null, $config);
        $siteUrl = rtrim($siteUrl, '/');

        if ($title === '') {
            $title = esc($siteUrl);
        }

        if ($attributes === false) {
            return sprintf(
                '<a href="%s" onclick="window.open(\'%s\', \'_blank\'); return false;">%s</a>',
                esc($siteUrl),
                esc($siteUrl, 'js'),
                $title,
            );
        }

        if (! is_array($attributes)) {
            $attributes = [$attributes];
            // Ref: http://www.w3schools.com/jsref/met_win_open.asp
            $windowName = '_blank';
        } elseif (($attributes['window_name'] ?? '') !== '') {
            $windowName = $attributes['window_name'];
            unset($attributes['window_name']);
        } else {
            $windowName = '_blank';
        }

        $atts = [];

        foreach (['width' => '800', 'height' => '600', 'scrollbars' => 'yes', 'menubar' => 'no', 'status' => 'yes', 'resizable' => 'yes', 'screenx' => '0', 'screeny' => '0'] as $key => $val) {
            $atts[$key] = $attributes[$key] ?? $val;
            unset($attributes[$key]);
        }

        $attributes = stringify_attributes($attributes);

        return sprintf(
            '<a href="%s" onclick="window.open(\'%s\', \'%s\', \'%s\'); return false;"%s>%s</a>',
            esc($siteUrl),
            esc($siteUrl, 'js'),
            esc($windowName, 'js'),
            stringify_attributes($atts, true),
            $attributes,
            $title,
        );
    }
}

if (! function_exists('mailto')) {
    /**
     * Mailto Link
     *
     * @param string                                   $email      the email address
     * @param string                                   $title      the link title
     * @param array<string, scalar|null>|object|string $attributes any attributes
     */
    function mailto(string $email, string $title = '', $attributes = ''): string
    {
        if (trim($title) === '') {
            $title = esc($email);
        }

        return sprintf('<a href="mailto:%s"%s>%s</a>', esc($email), stringify_attributes($attributes), $title);
    }
}

if (! function_exists('safe_mailto')) {
    /**
     * Encoded Mailto Link
     *
     * Create a spam-protected mailto link written in Javascript
     *
     * @param string                                   $email      the email address
     * @param string                                   $title      the link title
     * @param array<string, scalar|null>|object|string $attributes any attributes
     */
    function safe_mailto(string $email, string $title = '', $attributes = ''): string
    {
        $count = 0;
        if (trim($title) === '') {
            $title = $email;
        }

        $x = str_split('<a href="mailto:', 1);

        for ($i = 0, $l = strlen($email); $i < $l; $i++) {
            $x[] = '|' . ord($email[$i]);
        }

        $x[] = '"';

        if ($attributes !== '') {
            if (is_array($attributes)) {
                foreach ($attributes as $key => $val) {
                    if (preg_match('/\A[a-zA-Z_:][-a-zA-Z0-9_:.]*\z/', (string) $key) !== 1) {
                        continue;
                    }

                    $x[] = ' ' . $key . '="';

                    for ($i = 0, $l = strlen($val); $i < $l; $i++) {
                        $x[] = '|' . ord($val[$i]);
                    }

                    $x[] = '"';
                }
            } else {
                for ($i = 0, $l = mb_strlen($attributes); $i < $l; $i++) {
                    $x[] = mb_substr($attributes, $i, 1);
                }
            }
        }

        $x[] = '>';

        $temp = [];

        for ($i = 0, $l = strlen($title); $i < $l; $i++) {
            $ordinal = ord($title[$i]);

            if ($ordinal < 128) {
                $x[] = '|' . $ordinal;
            } else {
                if ($temp === []) {
                    $count = ($ordinal < 224) ? 2 : 3;
                }

                $temp[] = $ordinal;

                if (count($temp) === $count) {
                    $number = ($count === 3) ? (($temp[0] % 16) * 4096) + (($temp[1] % 64) * 64) + ($temp[2] % 64) : (($temp[0] % 32) * 64) + ($temp[1] % 64);
                    $x[]    = '|' . $number;
                    $count  = 1;
                    $temp   = [];
                }
            }
        }

        $x[] = '<';
        $x[] = '/';
        $x[] = 'a';
        $x[] = '>';

        $x = array_reverse($x);

        // improve obfuscation by eliminating newlines & whitespace
        $cspNonce = csp_script_nonce();
        $cspNonce = $cspNonce !== '' ? ' ' . $cspNonce : $cspNonce;
        $output   = '<script' . $cspNonce . '>'
                . 'var l=new Array();';

        foreach ($x as $i => $value) {
            $output .= 'l[' . $i . "] = '" . $value . "';";
        }

        return $output . ('for (var i = l.length-1; i >= 0; i=i-1) {'
                . "if (l[i].substring(0, 1) === '|') document.write(\"&#\"+unescape(l[i].substring(1))+\";\");"
                . 'else document.write(unescape(l[i]));'
                . '}'
                . '</script>');
    }
}

if (! function_exists('auto_link')) {
    /**
     * Auto-linker
     *
     * Automatically links URL and Email addresses.
     * Note: There's a bit of extra code here to deal with
     * URLs or emails that end in a period. We'll strip these
     * off and add them after the link.
     *
     * @param string $str   the string
     * @param string $type  the type: email, url, or both
     * @param bool   $popup whether to create pop-up links
     */
    function auto_link(string $str, string $type = 'both', bool $popup = false): string
    {
        // Keep complete HTML entities together so escaped input is not split or escaped twice.
        $entity = '&(?:\#[0-9]+|\#x[0-9a-f]+|[a-z][a-z0-9]*);';
        // Escaped quotes and angle brackets around a URL are not part of it, as with unescaped input.
        $end    = '(?:\w|(?!&(?:quot|apos|lt|gt|\#0*(?:34|39|60|62)|\#x0*(?:22|27|3c|3e));)' . $entity . ')';
        $scheme = '[a-z][a-z0-9+\-.]*://|www\.';
        // Repeat runs of plain characters rather than single characters, so long input does not exhaust the PCRE stack.
        $chars = '[^\s()<>;&]*';
        $path  = $chars . '(?:(?>' . $entity . '|&)' . $chars . ')*' . $end;
        $rest  = '[a-z0-9]+(?:-+[a-z0-9]+)*(?:\.[a-z0-9]+(?:-+[a-z0-9]+)*)+(?:/(?:' . $path . ')?/?)?';
        $email = '[\w\.\-\+]+@[a-z0-9\-]+\.[a-z0-9\-\.]+[^[:punct:]\s]';

        // A link or e-mail address wrapped as <...> is linked: the generated tag
        // turns the "<" into text, and there are no attributes to inject into.
        $wrapped = [];

        if ($type !== 'email') {
            $wrapped[] = '(?!(?:javascript|vbscript|data)://)(?:' . $scheme . ')' . $rest . '>';
        }

        if ($type !== 'url') {
            $wrapped[] = $email . '>';
        }

        // Never insert links inside HTML tags or comments, including unfinished ones.
        $pattern = '#<(?!' . implode('|', $wrapped) . ')(?:!--[\s\S]*?(?:-->|$)|[a-z/!?](?:"[^"]*+(?:"|$)|\'[^\']*+(?:\'|$)|[^\'">]++)*+(?:>|$))(*SKIP)(*F)';

        if ($type !== 'email') {
            $pattern .= '|(?<url>(?<prefix>' . $scheme . ')' . $rest . ')';
        }

        if ($type !== 'url') {
            $pattern .= '|(?<email>' . $email . ')';
        }

        // Use one pass so email replacement cannot introduce HTML into a generated link.
        return preg_replace_callback($pattern . '#i', static function (array $match) use ($popup): string {
            if (($match['url'] ?? '') !== '') {
                if (in_array(strtolower($match['prefix']), ['javascript://', 'vbscript://', 'data://'], true)) {
                    return $match[0];
                }

                $url    = htmlspecialchars($match['url'], ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8', false);
                $prefix = strcasecmp($match['prefix'], 'www.') === 0 ? 'http://' : '';
                $target = $popup ? ' target="_blank"' : '';

                return '<a href="' . $prefix . $url . '"' . $target . '>' . $url . '</a>';
            }

            return filter_var($match['email'], FILTER_VALIDATE_EMAIL) !== false ? safe_mailto($match['email']) : $match[0];
        }, $str) ?? $str;
    }
}

if (! function_exists('prep_url')) {
    /**
     * Prep URL - Simply adds the http:// or https:// part if no scheme is included.
     *
     * Formerly used URI, but that does not play nicely with URIs missing
     * the scheme.
     *
     * @param string $str    the URL
     * @param bool   $secure set true if you want to force https://
     */
    function prep_url(string $str = '', bool $secure = false): string
    {
        if (in_array($str, ['http://', 'https://', '//', ''], true)) {
            return '';
        }

        if (parse_url($str, PHP_URL_SCHEME) === null) {
            $str = 'http://' . ltrim($str, '/');
        }

        // force replace http:// with https://
        if ($secure) {
            return preg_replace('/^(?:http):/i', 'https:', $str);
        }

        return $str;
    }
}

if (! function_exists('url_title')) {
    /**
     * Create URL Title
     *
     * Takes a "title" string as input and creates a
     * human-friendly URL string with a "separator" string
     * as the word separator.
     *
     * @param string $str       Input string
     * @param string $separator Word separator (usually '-' or '_')
     * @param bool   $lowercase Whether to transform the output string to lowercase
     */
    function url_title(string $str, string $separator = '-', bool $lowercase = false): string
    {
        $qSeparator = preg_quote($separator, '#');

        $trans = [
            '&.+?;'                  => '',
            '[^\w\d\pL\pM _-]'       => '',
            '\s+'                    => $separator,
            '(' . $qSeparator . ')+' => $separator,
        ];

        $str = strip_tags($str);

        foreach ($trans as $key => $val) {
            $str = preg_replace('#' . $key . '#iu', $val, $str);
        }

        if ($lowercase) {
            $str = mb_strtolower($str);
        }

        return trim(trim($str, $separator));
    }
}

if (! function_exists('mb_url_title')) {
    /**
     * Create URL Title that takes into account accented characters
     *
     * Takes a "title" string as input and creates a
     * human-friendly URL string with a "separator" string
     * as the word separator.
     *
     * @param string $str       Input string
     * @param string $separator Word separator (usually '-' or '_')
     * @param bool   $lowercase Whether to transform the output string to lowercase
     */
    function mb_url_title(string $str, string $separator = '-', bool $lowercase = false): string
    {
        helper('text');

        return url_title(convert_accented_characters($str), $separator, $lowercase);
    }
}

if (! function_exists('url_to')) {
    /**
     * Get the full, absolute URL to a route name or controller method
     * (with additional arguments)
     *
     * NOTE: This requires the controller/method to
     * have a route defined in the routes Config file.
     *
     * @param string     $controller Route name or Controller::method
     * @param int|string ...$args    One or more parameters to be passed to the route.
     *                               The last parameter allows you to set the locale.
     *
     * @throws RouterException
     */
    function url_to(string $controller, ...$args): string
    {
        if (! $route = route_to($controller, ...$args)) {
            $explode = explode('::', $controller);

            if (isset($explode[1])) {
                throw RouterException::forControllerNotFound($explode[0], $explode[1]);
            }

            throw RouterException::forInvalidRoute($controller);
        }

        return site_url($route);
    }
}

if (! function_exists('url_is')) {
    /**
     * Determines if current url path contains
     * the given path. It may contain a wildcard (*)
     * which will allow any valid character.
     *
     * Example:
     *   if (url_is('admin*')) ...
     */
    function url_is(string $path): bool
    {
        // Setup our regex to allow wildcards
        $path        = '/' . trim(str_replace('*', '(\S)*', $path), '/ ');
        $currentPath = '/' . trim(uri_string(), '/ ');

        return (bool) preg_match("|^{$path}$|", $currentPath, $matches);
    }
}

if (! function_exists('parse_subdomain')) {
    /**
     * Parses the subdomain from the current host name.
     *
     * @param string|null $host The hostname to parse. If null, uses the current request's host.
     *
     * @return string The subdomain, or an empty string if none exists.
     */
    function parse_subdomain(?string $host = null): string
    {
        $host ??= service('request')->getUri()->getHost();

        // Handle IPv6 enclosed in brackets, with or without port: e.g. [::1] or [::1]:8080
        if (str_starts_with($host, '[')) {
            return '';
        }

        // If host has a port (e.g. host:8080 or 192.168.1.1:8080), strip the port.
        // IPv6 addresses without brackets have multiple colons and are handled by FILTER_VALIDATE_IP.
        if (substr_count($host, ':') === 1) {
            $host = explode(':', $host, 2)[0];
        }

        // Handle localhost and IP addresses - they don't have subdomains
        if ($host === 'localhost' || filter_var($host, FILTER_VALIDATE_IP)) {
            return '';
        }

        $parts     = explode('.', $host);
        $partCount = count($parts);

        // Need at least 3 parts for a subdomain (subdomain.domain.tld)
        // e.g., api.example.com
        if ($partCount < 3) {
            return '';
        }

        // Check if we have a two-part TLD (e.g., co.uk, com.au)
        $lastTwoParts = $parts[$partCount - 2] . '.' . $parts[$partCount - 1];

        if (in_array($lastTwoParts, Hostnames::TWO_PART_TLDS, true)) {
            // For two-part TLD, need at least 4 parts for subdomain
            // e.g., api.example.co.uk (4 parts)
            if ($partCount < 4) {
                return ''; // No subdomain, just domain.co.uk
            }

            // Remove the two-part TLD and domain name (last 3 parts)
            // e.g., admin.api.example.co.uk -> admin.api
            return implode('.', array_slice($parts, 0, $partCount - 3));
        }

        // Standard TLD: Remove TLD and domain (last 2 parts)
        // e.g., admin.api.example.com -> admin.api
        return implode('.', array_slice($parts, 0, $partCount - 2));
    }
}
