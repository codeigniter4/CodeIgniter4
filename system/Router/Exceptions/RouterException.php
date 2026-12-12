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

namespace CodeIgniter\Router\Exceptions;

use CodeIgniter\Exceptions\FrameworkException;

/**
 * RouterException
 */
class RouterException extends FrameworkException implements ExceptionInterface
{
    /**
     * Thrown when the actual parameter type does not match
     * the expected types.
     */
    public static function forInvalidParameterType(): static
    {
        return new static(lang('Router.invalidParameter'));
    }

    /**
     * Thrown when a default route is not set.
     *
     * @deprecated 4.2.0 No longer used.
     */
    public static function forMissingDefaultRoute(): static
    {
        return new static(lang('Router.missingDefaultRoute'));
    }

    /**
     * Throw when controller or its method is not found.
     */
    public static function forControllerNotFound(string $controller, string $method): static
    {
        return new static(lang('HTTP.controllerNotFound', [$controller, $method]));
    }

    /**
     * Throw when route is not valid.
     */
    public static function forInvalidRoute(string $route): static
    {
        return new static(lang('HTTP.invalidRoute', [$route]));
    }

    /**
     * Throw when dynamic controller.
     */
    public static function forDynamicController(string $handler): static
    {
        return new static(lang('Router.invalidDynamicController', [$handler]));
    }

    /**
     * Throw when controller name has `/`.
     */
    public static function forInvalidControllerName(string $handler): static
    {
        return new static(lang('Router.invalidControllerName', [$handler]));
    }
}
