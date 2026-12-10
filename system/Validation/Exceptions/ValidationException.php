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

namespace CodeIgniter\Validation\Exceptions;

use CodeIgniter\Exceptions\FrameworkException;

class ValidationException extends FrameworkException
{
    /**
     * Throws when the validation rule is not found.
     */
    public static function forRuleNotFound(?string $rule = null): static
    {
        return new static(lang('Validation.ruleNotFound', [$rule]));
    }

    /**
     * Throws when the group value of config is not set.
     */
    public static function forGroupNotFound(?string $group = null): static
    {
        return new static(lang('Validation.groupNotFound', [$group]));
    }

    /**
     * Throws when the group value of config is not array type.
     */
    public static function forGroupNotArray(?string $group = null): static
    {
        return new static(lang('Validation.groupNotArray', [$group]));
    }

    /**
     * Throws when the template of config is invalid.
     */
    public static function forInvalidTemplate(?string $template = null): static
    {
        return new static(lang('Validation.invalidTemplate', [$template]));
    }

    /**
     * Throws when there is no any rule set.
     */
    public static function forNoRuleSets(): static
    {
        return new static(lang('Validation.noRuleSets'));
    }
}
