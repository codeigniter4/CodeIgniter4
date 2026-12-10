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

namespace CodeIgniter\View\Exceptions;

use CodeIgniter\Exceptions\FrameworkException;

class ViewException extends FrameworkException
{
    public static function forInvalidCellMethod(string $class, string $method): static
    {
        return new static(lang('View.invalidCellMethod', ['class' => $class, 'method' => $method]));
    }

    public static function forMissingCellParameters(string $class, string $method): static
    {
        return new static(lang('View.missingCellParameters', ['class' => $class, 'method' => $method]));
    }

    public static function forInvalidCellParameter(string $key): static
    {
        return new static(lang('View.invalidCellParameter', [$key]));
    }

    public static function forNoCellClass(): static
    {
        return new static(lang('View.noCellClass'));
    }

    public static function forInvalidCellClass(?string $class = null): static
    {
        return new static(lang('View.invalidCellClass', [$class]));
    }

    public static function forTagSyntaxError(string $output): static
    {
        return new static(lang('View.tagSyntaxError', [$output]));
    }

    public static function forRestrictedConditional(string $tag): static
    {
        return new static(lang('View.restrictedConditional', [$tag]));
    }

    public static function forInvalidDecorator(string $className): static
    {
        return new static(lang('View.invalidDecoratorClass', [$className]));
    }
}
