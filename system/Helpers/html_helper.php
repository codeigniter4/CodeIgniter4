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

use CodeIgniter\Files\Exceptions\FileNotFoundException;
use Config\DocTypes;
use Config\Mimes;

// CodeIgniter HTML Helpers

if (! function_exists('ul')) {
    /**
     * Unordered List
     *
     * Generates an HTML unordered list from a single or
     * multidimensional array.
     *
     * @param array<array-key, array<array-key, mixed>|string> $list
     * @param array<string, scalar|null>|object|string         $attributes
     */
    function ul(array $list, $attributes = ''): string
    {
        return _list('ul', $list, $attributes);
    }
}

if (! function_exists('ol')) {
    /**
     * Ordered List
     *
     * Generates an HTML ordered list from a single or multidimensional array.
     *
     * @param array<array-key, array<array-key, mixed>|string> $list
     * @param array<string, scalar|null>|object|string         $attributes
     */
    function ol(array $list, $attributes = ''): string
    {
        return _list('ol', $list, $attributes);
    }
}

if (! function_exists('_list')) {
    /**
     * Generates the list
     *
     * Generates an HTML ordered list from a single or multidimensional array.
     *
     * @param array<array-key, array<array-key, mixed>|string> $list
     * @param array<string, scalar|null>|object|string         $attributes
     */
    function _list(string $type = 'ul', $list = [], $attributes = '', int $depth = 0): string
    {
        // Set the indentation based on the depth
        $out = str_repeat(' ', $depth)
                // Write the opening list tag
                . '<' . $type . stringify_attributes($attributes) . ">\n";

        // Cycle through the list elements.  If an array is
        // encountered we will recursively call _list()

        foreach ($list as $key => $val) {
            $out .= str_repeat(' ', $depth + 2) . '<li>';

            if (! is_array($val)) {
                $out .= $val;
            } else {
                $out .= $key
                    . "\n"
                    . _list($type, $val, '', $depth + 4)
                    . str_repeat(' ', $depth + 2);
            }

            $out .= "</li>\n";
        }

        // Set the indentation for the closing tag and apply it
        return $out . str_repeat(' ', $depth) . '</' . $type . ">\n";
    }
}

if (! function_exists('img')) {
    /**
     * Image
     *
     * Generates an image element
     *
     * @param array<string, scalar|null>|string        $src        An array holds attributes, including src
     * @param bool                                     $indexPage  Whether to add `Config\App::$indexPage` to the path
     * @param array<string, scalar|null>|object|string $attributes
     */
    function img($src = '', bool $indexPage = false, $attributes = ''): string
    {
        if (! is_array($src)) {
            $src = ['src' => $src];
        }

        $fallback = $attributes instanceof ArrayAccess ? $attributes : null;

        if (is_object($attributes)) {
            // An override of stringify_attributes() receives this array, so non-public properties are dropped here.
            $attributes = array_filter(
                (array) $attributes,
                static fn (int|string $key): bool => ! str_starts_with((string) $key, "\0"),
                ARRAY_FILTER_USE_KEY,
            );
        }

        $fallback ??= $attributes;

        $src['src'] ??= $fallback['src'] ?? '';
        $src['alt'] ??= $fallback['alt'] ?? '';

        $img = '<img';

        // Check for a relative URI
        if (preg_match('#^([a-z]+:)?//#i', $src['src']) !== 1 && ! str_starts_with($src['src'], 'data:')) {
            if ($indexPage) {
                $img .= ' src="' . esc(site_url($src['src'])) . '"';
            } else {
                $img .= ' src="' . esc(slash_item('baseURL') . $src['src']) . '"';
            }

            unset($src['src']);
        }

        // Append any other values
        foreach ($src as $key => $value) {
            $img .= ' ' . $key . '="' . esc($value) . '"';
        }

        // Prevent passing completed values to stringify_attributes
        if (is_array($attributes)) {
            unset($attributes['alt'], $attributes['src']);
        }

        return $img . stringify_attributes($attributes) . _solidus() . '>';
    }
}

if (! function_exists('img_data')) {
    /**
     * Image (data)
     *
     * Generates a src-ready string from an image using the "data:" protocol
     *
     * @param string|null $mime Null guesses from the file extension
     */
    function img_data(string $path, ?string $mime = null): string
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw FileNotFoundException::forFileNotFound($path);
        }

        // Read in file binary data
        $data = file_get_contents($path);

        if ($data === false) {
            throw FileNotFoundException::forFileNotFound($path);
        }

        // Encode as base64
        $data = base64_encode($data);

        // Figure out the type (Hail Mary to JPEG)
        $mime ??= Mimes::guessTypeFromExtension(pathinfo($path, PATHINFO_EXTENSION)) ?? 'image/jpg';

        return 'data:' . $mime . ';base64,' . $data;
    }
}

if (! function_exists('doctype')) {
    /**
     * Generates a page document type declaration
     *
     * Examples of valid options: html5, xhtml-11, xhtml-strict, xhtml-trans,
     * xhtml-frame, html4-strict, html4-trans, and html4-frame.
     * All values are saved in the doctypes config file.
     */
    function doctype(string $type = 'html5'): string
    {
        $config   = new DocTypes();
        $doctypes = $config->list;

        return $doctypes[$type] ?? '';
    }
}

if (! function_exists('script_tag')) {
    /**
     * Script
     *
     * Generates link to a JS file
     *
     * @param array<string, scalar|null>|string $src
     * @param bool                              $indexPage Whether to add `Config\App::$indexPage` to the path
     */
    function script_tag(array|string $src = '', bool $indexPage = false): string
    {
        $cspNonce = csp_script_nonce();
        $cspNonce = $cspNonce !== '' ? ' ' . $cspNonce : $cspNonce;
        $script   = '<script' . $cspNonce . ' ';
        if (! is_array($src)) {
            $src = ['src' => $src];
        }

        foreach ($src as $k => $v) {
            if ($k === 'src' && preg_match('#^([a-z]+:)?//#i', $v) !== 1) {
                if ($indexPage) {
                    $script .= 'src="' . esc(site_url($v)) . '" ';
                } else {
                    $script .= 'src="' . esc(slash_item('baseURL') . $v) . '" ';
                }
            } else {
                // for attributes without values, like async or defer, use NULL.
                $script .= $k . (null === $v ? ' ' : '="' . esc($v) . '" ');
            }
        }

        return rtrim($script) . '></script>';
    }
}

if (! function_exists('link_tag')) {
    /**
     * Link
     *
     * Generates link tag
     *
     * @param array<string, bool|string>|string $href
     * @param bool                              $indexPage Whether to add `Config\App::$indexPage` to the path
     */
    function link_tag(
        array|string $href = '',
        string $rel = 'stylesheet',
        string $type = 'text/css',
        string $title = '',
        string $media = '',
        bool $indexPage = false,
        string $hreflang = '',
    ): string {
        $attributes = [];
        // extract fields if needed
        if (is_array($href)) {
            $rel       = $href['rel'] ?? $rel;
            $type      = $href['type'] ?? $type;
            $title     = $href['title'] ?? $title;
            $media     = $href['media'] ?? $media;
            $hreflang  = $href['hreflang'] ?? '';
            $indexPage = $href['indexPage'] ?? $indexPage;
            $href      = $href['href'] ?? '';
        }

        if (preg_match('#^([a-z]+:)?//#i', $href) !== 1) {
            $attributes['href'] = $indexPage ? site_url($href) : slash_item('baseURL') . $href;
        } else {
            $attributes['href'] = $href;
        }

        if ($hreflang !== '') {
            $attributes['hreflang'] = $hreflang;
        }

        $attributes['rel'] = $rel;

        if ($type !== '' && $rel !== 'canonical' && $hreflang === '' && ! ($rel === 'alternate' && $media !== '')) {
            $attributes['type'] = $type;
        }

        if ($media !== '') {
            $attributes['media'] = $media;
        }

        if ($title !== '') {
            $attributes['title'] = $title;
        }

        return '<link' . stringify_attributes($attributes) . _solidus() . '>';
    }
}

if (! function_exists('video')) {
    /**
     * Generates a video element to embed videos. The video element can
     * contain one or more video sources
     *
     * @param list<string>|string $src
     * @param list<string>        $tracks    Track elements
     * @param bool                $indexPage Whether to add `Config\App::$indexPage` to the path
     */
    function video(array|string $src, string $unsupportedMessage = '', string $attributes = '', array $tracks = [], bool $indexPage = false): string
    {
        if (is_array($src)) {
            return _media('video', $src, $unsupportedMessage, $attributes, $tracks);
        }

        $video = '<video';

        if (_has_protocol($src)) {
            $video .= ' src="' . esc($src, 'html') . '"';
        } elseif ($indexPage) {
            $video .= ' src="' . esc(site_url($src), 'html') . '"';
        } else {
            $video .= ' src="' . esc(slash_item('baseURL') . $src, 'html') . '"';
        }

        if ($attributes !== '') {
            $video .= ' ' . $attributes;
        }

        $video .= ">\n";

        foreach ($tracks as $track) {
            $video .= _space_indent() . $track . "\n";
        }

        if ($unsupportedMessage !== '') {
            $video .= _space_indent()
                    . $unsupportedMessage
                    . "\n";
        }

        return $video . "</video>\n";
    }
}

if (! function_exists('audio')) {
    /**
     * Generates an audio element to embed sounds
     *
     * @param list<string>|string $src
     * @param list<string>        $tracks    Track elements
     * @param bool                $indexPage Whether to add `Config\App::$indexPage` to the path
     */
    function audio(array|string $src, string $unsupportedMessage = '', string $attributes = '', array $tracks = [], bool $indexPage = false): string
    {
        if (is_array($src)) {
            return _media('audio', $src, $unsupportedMessage, $attributes, $tracks);
        }

        $audio = '<audio';

        if (_has_protocol($src)) {
            $audio .= ' src="' . esc($src, 'html') . '"';
        } elseif ($indexPage) {
            $audio .= ' src="' . esc(site_url($src), 'html') . '"';
        } else {
            $audio .= ' src="' . esc(slash_item('baseURL') . $src, 'html') . '"';
        }

        if ($attributes !== '') {
            $audio .= ' ' . $attributes;
        }

        $audio .= '>';

        foreach ($tracks as $track) {
            $audio .= "\n" . _space_indent() . $track;
        }

        if ($unsupportedMessage !== '') {
            $audio .= "\n" . _space_indent() . $unsupportedMessage . "\n";
        }

        return $audio . "</audio>\n";
    }
}

if (! function_exists('_media')) {
    /**
     * Generate media based tag
     *
     * @param list<string> $types  Source elements
     * @param list<string> $tracks Track elements
     */
    function _media(string $name, array $types = [], string $unsupportedMessage = '', string $attributes = '', array $tracks = []): string
    {
        $media = '<' . $name;

        if ($attributes === '') {
            $media .= '>';
        } else {
            $media .= ' ' . $attributes . '>';
        }

        $media .= "\n";

        foreach ($types as $option) {
            $media .= _space_indent() . $option . "\n";
        }

        foreach ($tracks as $track) {
            $media .= _space_indent() . $track . "\n";
        }

        if ($unsupportedMessage !== '') {
            $media .= _space_indent() . $unsupportedMessage . "\n";
        }

        return $media . ('</' . $name . ">\n");
    }
}

if (! function_exists('source')) {
    /**
     * Generates a source element that specifies multiple media resources
     * for either audio or video element
     *
     * @param string $type      MIME type, with optional codecs
     * @param bool   $indexPage Whether to add `Config\App::$indexPage` to the path
     */
    function source(string $src, string $type = 'unknown', string $attributes = '', bool $indexPage = false): string
    {
        if (! _has_protocol($src)) {
            $src = $indexPage ? site_url($src) : slash_item('baseURL') . $src;
        }

        $source = '<source src="' . esc($src, 'html')
                . '" type="' . esc($type, 'html') . '"';

        if ($attributes !== '') {
            $source .= ' ' . $attributes;
        }

        return $source . _solidus() . '>';
    }
}

if (! function_exists('track')) {
    /**
     * Generates a track element to specify timed tracks. The tracks are
     * formatted in WebVTT format.
     *
     * @param string $src Path of a .vtt file
     */
    function track(string $src, string $kind, string $srcLanguage, string $label): string
    {
        return '<track src="' . esc($src, 'html')
                . '" kind="' . esc($kind, 'html')
                . '" srclang="' . esc($srcLanguage, 'html')
                . '" label="' . esc($label, 'html')
                . '"' . _solidus() . '>';
    }
}

if (! function_exists('object')) {
    /**
     * Generates an object element that represents the media
     * as either image or a resource plugin such as audio, video,
     * Java applets, ActiveX, PDF and Flash
     *
     * @param string       $data      URL of the resource
     * @param string       $type      MIME type
     * @param list<string> $params    Param elements
     * @param bool         $indexPage Whether to add `Config\App::$indexPage` to the path
     */
    function object(string $data, string $type = 'unknown', string $attributes = '', array $params = [], bool $indexPage = false): string
    {
        if (! _has_protocol($data)) {
            $data = $indexPage ? site_url($data) : slash_item('baseURL') . $data;
        }

        $object = '<object data="' . esc($data, 'html') . '" '
                . $attributes . '>';

        if ($params !== []) {
            $object .= "\n";
        }

        foreach ($params as $param) {
            $object .= _space_indent() . $param . "\n";
        }

        return $object . "</object>\n";
    }
}

if (! function_exists('param')) {
    /**
     * Generates a param element that defines parameters
     * for the object element.
     *
     * @param string $type MIME type
     */
    function param(string $name, string $value, string $type = 'ref', string $attributes = ''): string
    {
        return '<param name="' . esc($name, 'html')
                . '" type="' . esc($type, 'html')
                . '" value="' . esc($value, 'html')
                . '" ' . $attributes . _solidus() . '>';
    }
}

if (! function_exists('embed')) {
    /**
     * Generates an embed element
     *
     * @param string $type      MIME type
     * @param bool   $indexPage Whether to add `Config\App::$indexPage` to the path
     */
    function embed(string $src, string $type = 'unknown', string $attributes = '', bool $indexPage = false): string
    {
        if (! _has_protocol($src)) {
            $src = $indexPage ? site_url($src) : slash_item('baseURL') . $src;
        }

        return '<embed src="' . esc($src, 'html')
                . '" type="' . esc($type, 'html') . '" '
                . $attributes . _solidus() . ">\n";
    }
}

if (! function_exists('_has_protocol')) {
    /**
     * Test the protocol of a URI.
     */
    function _has_protocol(string $url): false|int
    {
        return preg_match('#^([a-z]+:)?//#i', $url);
    }
}

if (! function_exists('_space_indent')) {
    /**
     * Provide space indenting.
     */
    function _space_indent(int $depth = 2): string
    {
        return str_repeat(' ', $depth);
    }
}
