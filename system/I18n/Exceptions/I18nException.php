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

namespace CodeIgniter\I18n\Exceptions;

use CodeIgniter\Exceptions\FrameworkException;

/**
 * I18nException
 */
class I18nException extends FrameworkException
{
    /**
     * Thrown when createFromFormat fails to receive a valid
     * DateTime back from DateTime::createFromFormat.
     */
    public static function forInvalidFormat(string $format): static
    {
        return new static(lang('Time.invalidFormat', [$format]));
    }

    /**
     * Thrown when the numeric representation of the month falls
     * outside the range of allowed months.
     */
    public static function forInvalidMonth(string $month): static
    {
        return new static(lang('Time.invalidMonth', [$month]));
    }

    /**
     * Thrown when the supplied day falls outside the range
     * of allowed days.
     */
    public static function forInvalidDay(string $day): static
    {
        return new static(lang('Time.invalidDay', [$day]));
    }

    /**
     * Thrown when the day provided falls outside the allowed
     * last day for the given month.
     */
    public static function forInvalidOverDay(string $lastDay, string $day): static
    {
        return new static(lang('Time.invalidOverDay', [$lastDay, $day]));
    }

    /**
     * Thrown when the supplied hour falls outside the
     * range of allowed hours.
     */
    public static function forInvalidHour(string $hour): static
    {
        return new static(lang('Time.invalidHours', [$hour]));
    }

    /**
     * Thrown when the supplied minutes falls outside the
     * range of allowed minutes.
     */
    public static function forInvalidMinutes(string $minutes): static
    {
        return new static(lang('Time.invalidMinutes', [$minutes]));
    }

    /**
     * Thrown when the supplied seconds falls outside the
     * range of allowed seconds.
     */
    public static function forInvalidSeconds(string $seconds): static
    {
        return new static(lang('Time.invalidSeconds', [$seconds]));
    }
}
