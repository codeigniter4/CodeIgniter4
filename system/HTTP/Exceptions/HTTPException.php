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

namespace CodeIgniter\HTTP\Exceptions;

use CodeIgniter\Exceptions\FrameworkException;
use Override;

/**
 * Things that can go wrong with HTTP
 */
class HTTPException extends FrameworkException implements ExceptionInterface
{
    /**
     * For CurlRequest
     *
     * @codeCoverageIgnore
     */
    public static function forMissingCurl(): static
    {
        return new static(lang('HTTP.missingCurl'));
    }

    /**
     * For CurlRequest
     */
    public static function forSSLCertNotFound(string $cert): static
    {
        return new static(lang('HTTP.sslCertNotFound', [$cert]));
    }

    /**
     * For CurlRequest
     */
    public static function forInvalidSSLKey(string $key): static
    {
        return new static(lang('HTTP.invalidSSLKey', [$key]));
    }

    /**
     * For CurlRequest
     *
     * @codeCoverageIgnore
     */
    public static function forCurlError(string $errorNum, string $error): static
    {
        return new static(lang('HTTP.curlError', [$errorNum, $error]));
    }

    /**
     * For IncomingRequest
     */
    public static function forInvalidNegotiationType(string $type): static
    {
        return new static(lang('HTTP.invalidNegotiationType', [$type]));
    }

    /**
     * Thrown in IncomingRequest when the json_decode() produces
     *  an error code other than JSON_ERROR_NONE.
     *
     * @param string $error The error message
     */
    public static function forInvalidJSON(?string $error = null): static
    {
        return new static(lang('HTTP.invalidJSON', [$error]));
    }

    /**
     * For Message
     */
    public static function forInvalidHTTPProtocol(string $invalidVersion): static
    {
        return new static(lang('HTTP.invalidHTTPProtocol', [$invalidVersion]));
    }

    /**
     * For Negotiate
     */
    public static function forEmptySupportedNegotiations(): static
    {
        return new static(lang('HTTP.emptySupportedNegotiations'));
    }

    /**
     * For RedirectResponse
     */
    public static function forInvalidRedirectRoute(string $route): static
    {
        return new static(lang('HTTP.invalidRoute', [$route]));
    }

    /**
     * For Response
     */
    public static function forMissingResponseStatus(): static
    {
        return new static(lang('HTTP.missingResponseStatus'));
    }

    /**
     * For Response
     */
    public static function forInvalidStatusCode(int $code): static
    {
        return new static(lang('HTTP.invalidStatusCode', [$code]));
    }

    /**
     * For Response
     */
    public static function forUnkownStatusCode(int $code): static
    {
        return new static(lang('HTTP.unknownStatusCode', [$code]));
    }

    /**
     * For URI
     */
    public static function forUnableToParseURI(string $uri): static
    {
        return new static(lang('HTTP.cannotParseURI', [$uri]));
    }

    /**
     * For URI
     */
    public static function forURISegmentOutOfRange(int $segment): static
    {
        return new static(lang('HTTP.segmentOutOfRange', [$segment]));
    }

    /**
     * For URI
     */
    public static function forInvalidPort(int $port): static
    {
        return new static(lang('HTTP.invalidPort', [$port]));
    }

    /**
     * For URI
     */
    public static function forMalformedQueryString(): static
    {
        return new static(lang('HTTP.malformedQueryString'));
    }

    /**
     * For Uploaded file move
     */
    public static function forAlreadyMoved(): static
    {
        return new static(lang('HTTP.alreadyMoved'));
    }

    /**
     * For Uploaded file move
     */
    #[Override]
    public static function forInvalidFile(?string $path = null): static
    {
        return new static(lang('HTTP.invalidFile'));
    }

    /**
     * For Uploaded file move
     */
    public static function forInvalidFileName(): static
    {
        return new static(lang('HTTP.invalidFileName'));
    }

    /**
     * For Uploaded file move
     */
    public static function forMoveFailed(string $source, string $target, string $error): static
    {
        return new static(lang('HTTP.moveFailed', [$source, $target, $error]));
    }

    /**
     * Thrown when the JSON format is not supported.
     * This is specifically for cases where data validation is expected to work with key-value structures.
     */
    public static function forUnsupportedJSONFormat(): static
    {
        return new static(lang('HTTP.unsupportedJSONFormat'));
    }
}
