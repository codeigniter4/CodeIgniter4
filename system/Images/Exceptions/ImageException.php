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

namespace CodeIgniter\Images\Exceptions;

use CodeIgniter\Exceptions\FrameworkException;

class ImageException extends FrameworkException
{
    /**
     * Thrown when the image is not found.
     */
    public static function forMissingImage(): static
    {
        return new static(lang('Images.sourceImageRequired'));
    }

    /**
     * Thrown when the file specific is not following the role.
     */
    public static function forFileNotSupported(): static
    {
        return new static(lang('Images.fileNotSupported'));
    }

    /**
     * Thrown when the angle is undefined.
     */
    public static function forMissingAngle(): static
    {
        return new static(lang('Images.rotationAngleRequired'));
    }

    /**
     * Thrown when the crop width or height is missing.
     */
    public static function forMissingCropDimensions(): static
    {
        return new static(lang('Images.cropDimensionsRequired'));
    }

    /**
     * Thrown when the direction property is invalid.
     */
    public static function forInvalidDirection(?string $dir = null): static
    {
        return new static(lang('Images.invalidDirection', [$dir]));
    }

    /**
     * Thrown when the path property is invalid.
     */
    public static function forInvalidPath(): static
    {
        return new static(lang('Images.invalidPath'));
    }

    /**
     * Thrown when the EXIF function is not supported.
     */
    public static function forEXIFUnsupported(): static
    {
        return new static(lang('Images.exifNotSupported'));
    }

    /**
     * Thrown when the image specific is invalid.
     */
    public static function forInvalidImageCreate(?string $extra = null): static
    {
        return new static(lang('Images.unsupportedImageCreate') . ' ' . $extra);
    }

    /**
     * Thrown when the image save failed.
     */
    public static function forSaveFailed(): static
    {
        return new static(lang('Images.saveFailed'));
    }

    /**
     * Thrown when the image library path is invalid.
     *
     * @deprecated 4.7.0 No longer used.
     */
    public static function forInvalidImageLibraryPath(?string $path = null): static
    {
        return new static(lang('Images.libPathInvalid', [$path]));
    }

    /**
     * Thrown when the image process failed.
     */
    public static function forImageProcessFailed(): static
    {
        return new static(lang('Images.imageProcessFailed'));
    }
}
