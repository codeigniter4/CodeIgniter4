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

namespace CodeIgniter\Cookie\Exceptions;

use CodeIgniter\Exceptions\FrameworkException;

/**
 * CookieException is thrown for invalid cookies initialization and management.
 */
class CookieException extends FrameworkException
{
    /**
     * Thrown for invalid type given for the "Expires" attribute.
     */
    public static function forInvalidExpiresTime(string $type): static
    {
        return new static(lang('Cookie.invalidExpiresTime', [$type]));
    }

    /**
     * Thrown when the value provided for "Expires" is invalid.
     */
    public static function forInvalidExpiresValue(): static
    {
        return new static(lang('Cookie.invalidExpiresValue'));
    }

    /**
     * Thrown when the cookie name contains invalid characters per RFC 2616.
     */
    public static function forInvalidCookieName(string $name): static
    {
        return new static(lang('Cookie.invalidCookieName', [$name]));
    }

    /**
     * Thrown when the cookie name is empty.
     */
    public static function forEmptyCookieName(): static
    {
        return new static(lang('Cookie.emptyCookieName'));
    }

    /**
     * Thrown when the cookie value contains invalid characters.
     */
    public static function forInvalidCookieValue(): static
    {
        return new static(lang('Cookie.invalidCookieValue'));
    }

    /**
     * Thrown when the cookie path contains invalid characters.
     */
    public static function forInvalidCookiePath(): static
    {
        return new static(lang('Cookie.invalidCookiePath'));
    }

    /**
     * Thrown when the cookie domain contains invalid characters.
     */
    public static function forInvalidCookieDomain(): static
    {
        return new static(lang('Cookie.invalidCookieDomain'));
    }

    /**
     * Thrown when using the `__Secure-` prefix but the `Secure` attribute
     * is not set to true.
     */
    public static function forInvalidSecurePrefix(): static
    {
        return new static(lang('Cookie.invalidSecurePrefix'));
    }

    /**
     * Thrown when using the `__Host-` prefix but the `Secure` flag is not
     * set, the `Domain` is set, and the `Path` is not `/`.
     */
    public static function forInvalidHostPrefix(): static
    {
        return new static(lang('Cookie.invalidHostPrefix'));
    }

    /**
     * Thrown when the `SameSite` attribute given is not of the valid types.
     */
    public static function forInvalidSameSite(string $sameSite): static
    {
        return new static(lang('Cookie.invalidSameSite', [$sameSite]));
    }

    /**
     * Thrown when the `SameSite` attribute is set to `None` but the `Secure`
     * attribute is not set.
     */
    public static function forInvalidSameSiteNone(): static
    {
        return new static(lang('Cookie.invalidSameSiteNone'));
    }

    /**
     * Thrown when the `CookieStore` class is filled with invalid Cookie objects.
     *
     * @param list<int|string> $data
     */
    public static function forInvalidCookieInstance(array $data): static
    {
        return new static(lang('Cookie.invalidCookieInstance', $data));
    }

    /**
     * Thrown when the queried Cookie object does not exist in the cookie collection.
     *
     * @param list<string> $data
     */
    public static function forUnknownCookieInstance(array $data): static
    {
        return new static(lang('Cookie.unknownCookieInstance', $data));
    }
}
