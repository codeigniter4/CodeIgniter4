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

namespace CodeIgniter\Images;

use CodeIgniter\Config\Services;
use CodeIgniter\Images\Exceptions\ImageException;
use CodeIgniter\Images\Handlers\BaseHandler;
use CodeIgniter\Test\CIUnitTestCase;
use org\bovigo\vfs\vfsStream;
use org\bovigo\vfs\vfsStreamDirectory;
use org\bovigo\vfs\vfsStreamFile;
use Override;
use PHPUnit\Framework\Attributes\Group;
use Throwable;

/**
 * Unit testing for the GD image handler.
 * It is impractical to programmatically inspect the results of the
 * different transformations, so we have to rely on the underlying package.
 * We can make sure that we can call it without blowing up,
 * and we can make sure the code coverage is good.
 *
 * Was unable to test fontPath & related logic.
 *
 * @internal
 */
#[Group('Others')]
final class GDHandlerTest extends CIUnitTestCase
{
    private vfsStreamDirectory $root;
    private string $origin;
    private string $start;
    private string $path;
    private BaseHandler $handler;

    #[Override]
    protected function setUp(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('The GD extension is not available.');
        }

        // create virtual file system
        $this->root = vfsStream::setup();
        // copy our support files
        $this->origin = SUPPORTPATH . 'Images/';
        // make subfolders
        $structure = [
            'work'     => [],
            'wontwork' => [],
        ];
        vfsStream::create($structure);
        // with one of them read only
        $this->root->getChild('wontwork')->chmod(0400);

        $this->start = $this->root->url() . '/';

        $this->path    = $this->origin . 'ci-logo.png';
        $this->handler = Services::image('gd', null, false);
    }

    public function testGetVersion(): void
    {
        $version = $this->handler->getVersion();
        // make sure that the call worked
        $this->assertNotFalse($version);
        // we should have a numeric version, with 3 digits
        $this->assertGreaterThan(100, $version);
        $this->assertLessThan(999, $version);
    }

    public function testImageProperties(): void
    {
        $this->handler->withFile($this->path);
        $file  = $this->handler->getFile();
        $props = $file->getProperties(true);

        $this->assertSame(155, $this->handler->getWidth());
        $this->assertArrayHasKey('width', $props, 'Existing keys are: ' . implode(', ', array_keys($props)));
        $this->assertSame(155, $props['width']);
        $this->assertSame(155, $file->origWidth);

        $this->assertSame(200, $this->handler->getHeight());
        $this->assertArrayHasKey('height', $props, 'Existing keys are: ' . implode(', ', array_keys($props)));
        $this->assertSame(200, $props['height']);
        $this->assertSame(200, $file->origHeight);
        $this->assertArrayHasKey('size_str', $props, 'Existing keys are: ' . implode(', ', array_keys($props)));

        $this->assertSame('width="155" height="200"', $props['size_str']);
    }

    public function testImageTypeProperties(): void
    {
        $this->handler->withFile($this->path);
        $file  = $this->handler->getFile();
        $props = $file->getProperties(true);
        $this->assertArrayHasKey('image_type', $props, 'Existing keys are: ' . implode(', ', array_keys($props)));

        $this->assertSame(IMAGETYPE_PNG, $props['image_type']);
        $this->assertArrayHasKey('mime_type', $props, 'Existing keys are: ' . implode(', ', array_keys($props)));
        $this->assertSame('image/png', $props['mime_type']);
    }

    public function testResizeIgnored(): void
    {
        $this->handler->withFile($this->path);
        $this->handler->resize(155, 200); // 155x200 result
        $this->assertSame(155, $this->handler->getWidth());
        $this->assertSame(200, $this->handler->getHeight());
    }

    public function testResizeAbsolute(): void
    {
        $this->handler->withFile($this->path);
        $this->handler->resize(123, 456, false); // 123x456 result
        $this->assertSame(123, $this->handler->getWidth());
        $this->assertSame(456, $this->handler->getHeight());
    }

    public function testResizeAspect(): void
    {
        $this->handler->withFile($this->path);
        $this->handler->resize(123, 456, true); // 123x159 result
        $this->assertSame(123, $this->handler->getWidth());
        $this->assertSame(159, $this->handler->getHeight());
    }

    public function testResizeAspectWidth(): void
    {
        $this->handler->withFile($this->path);
        $this->handler->resize(123, 0, true); // 123x159 result
        $this->assertSame(123, $this->handler->getWidth());
        $this->assertSame(159, $this->handler->getHeight());
    }

    public function testResizeAspectHeight(): void
    {
        $this->handler->withFile($this->path);
        $this->handler->resize(0, 456, true); // 354x456 result
        $this->assertSame(354, $this->handler->getWidth());
        $this->assertSame(456, $this->handler->getHeight());
    }

    public function testCropTopLeft(): void
    {
        $this->handler->withFile($this->path);
        $this->handler->crop(100, 100); // 100x100 result
        $this->assertSame(100, $this->handler->getWidth());
        $this->assertSame(100, $this->handler->getHeight());
    }

    public function testCropMiddle(): void
    {
        $this->handler->withFile($this->path);
        $this->handler->crop(100, 100, 50, 50, false); // 100x100 result
        $this->assertSame(100, $this->handler->getWidth());
        $this->assertSame(100, $this->handler->getHeight());
    }

    public function testCropMiddlePreserved(): void
    {
        $this->handler->withFile($this->path);
        $this->handler->crop(100, 100, 50, 50, true); // 78x100 result
        $this->assertSame(78, $this->handler->getWidth());
        $this->assertSame(100, $this->handler->getHeight());
    }

    public function testCropTopLeftPreserveAspect(): void
    {
        $this->handler->withFile($this->path);
        $this->handler->crop(100, 100); // 100x100 result
        $this->assertSame(100, $this->handler->getWidth());
        $this->assertSame(100, $this->handler->getHeight());
    }

    public function testCropNothing(): void
    {
        $this->handler->withFile($this->path);
        $this->handler->crop(155, 200); // 155x200 result
        $this->assertSame(155, $this->handler->getWidth());
        $this->assertSame(200, $this->handler->getHeight());
    }

    public function testCropOutOfBounds(): void
    {
        $this->handler->withFile($this->path);
        $this->handler->crop(100, 100, 100); // 55x100 result in 100x100
        $this->assertSame(100, $this->handler->getWidth());
        $this->assertSame(100, $this->handler->getHeight());
    }

    public function testCropMaintainRatioCalculatesHeight(): void
    {
        $this->handler->withFile($this->path);
        $this->handler->crop(100, null, 0, 0, true); // 100x130 result
        $this->assertSame(100, $this->handler->getWidth());
        $this->assertSame(130, $this->handler->getHeight());
    }

    public function testCropMissingHeightWithMaintainRatioAndOffset(): void
    {
        $this->handler->withFile($this->path);
        $this->handler->crop(50, null, 0, 150, true); // 50x65 result
        $this->assertSame(50, $this->handler->getWidth());
        $this->assertSame(65, $this->handler->getHeight());
    }

    public function testCropMissingWidthWithMaintainRatioAndOffset(): void
    {
        $this->handler->withFile($this->path);
        $this->handler->crop(null, 50, 120, 0, true); // 39x50 result
        $this->assertSame(39, $this->handler->getWidth());
        $this->assertSame(50, $this->handler->getHeight());
    }

    public function testCropMissingHeightWithoutMaintainRatioThrowsImageException(): void
    {
        $this->handler->withFile($this->path);

        $this->expectException(ImageException::class);
        $this->expectExceptionMessage(lang('Images.cropDimensionsRequired'));

        $this->handler->crop(100);
    }

    public function testCropMissingWidthWithoutMaintainRatioThrowsImageException(): void
    {
        $this->handler->withFile($this->path);

        $this->expectException(ImageException::class);
        $this->expectExceptionMessage(lang('Images.cropDimensionsRequired'));

        $this->handler->crop(null, 100);
    }

    public function testCropMissingBothDimensionsThrowsImageException(): void
    {
        $this->handler->withFile($this->path);

        $this->expectException(ImageException::class);
        $this->expectExceptionMessage(lang('Images.cropDimensionsRequired'));

        $this->handler->crop();
    }

    public function testCropMissingBothDimensionsWithMaintainRatioThrowsImageException(): void
    {
        $this->handler->withFile($this->path);

        $this->expectException(ImageException::class);
        $this->expectExceptionMessage(lang('Images.cropDimensionsRequired'));

        $this->handler->crop(null, null, 0, 0, true);
    }

    public function testCropWithoutWithFileThrowsMissingImageException(): void
    {
        $this->expectException(ImageException::class);
        $this->expectExceptionMessage(lang('Images.sourceImageRequired'));

        $this->handler->crop(100);
    }

    public function testCropExceptionDoesNotLeakOffsetsToSubsequentCrop(): void
    {
        $this->handler->withFile($this->path);

        try {
            $this->handler->crop(100, null, 25, 25);
            $this->fail('Expected ImageException was not thrown.');
        } catch (ImageException $e) {
            $this->assertSame(lang('Images.cropDimensionsRequired'), $e->getMessage());
        }

        $this->assertSame(155, $this->handler->getWidth());
        $this->assertSame(200, $this->handler->getHeight());
        $this->assertSame('auto', $this->getPrivateProperty($this->handler, 'masterDim'));
        $this->assertSame(0, $this->getPrivateProperty($this->handler, 'xAxis'));
        $this->assertSame(0, $this->getPrivateProperty($this->handler, 'yAxis'));

        $this->handler->crop(50, 50);
        $this->assertSame(50, $this->handler->getWidth());
        $this->assertSame(50, $this->handler->getHeight());
    }

    public function testCropExceptionWithMaintainRatioRestoresHandlerState(): void
    {
        $this->handler->withFile($this->path);

        try {
            $this->handler->crop(null, null, 25, 25, true, 'height');
            $this->fail('Expected ImageException was not thrown.');
        } catch (ImageException $e) {
            $this->assertSame(lang('Images.cropDimensionsRequired'), $e->getMessage());
        }

        $this->assertSame(155, $this->handler->getWidth());
        $this->assertSame(200, $this->handler->getHeight());
        $this->assertSame('auto', $this->getPrivateProperty($this->handler, 'masterDim'));
        $this->assertSame(0, $this->getPrivateProperty($this->handler, 'xAxis'));
        $this->assertSame(0, $this->getPrivateProperty($this->handler, 'yAxis'));

        $this->handler->crop(50, 50);
        $this->assertSame(50, $this->handler->getWidth());
        $this->assertSame(50, $this->handler->getHeight());
    }

    public function testRotate(): void
    {
        $this->handler->withFile($this->path); // 155x200
        $this->assertSame(155, $this->handler->getWidth());
        $this->assertSame(200, $this->handler->getHeight());

        // first rotation
        $this->handler->rotate(90); // 200x155
        $this->assertSame(200, $this->handler->getWidth());

        // check image size again after another rotation
        $this->handler->rotate(180); // 200x155
        $this->assertSame(200, $this->handler->getWidth());
    }

    public function testRotateBadAngle(): void
    {
        $this->handler->withFile($this->path);
        $this->expectException(ImageException::class);
        $this->handler->rotate(77);
    }

    public function testFlatten(): void
    {
        $this->handler->withFile($this->path);
        $this->handler->flatten();
        $this->assertSame(155, $this->handler->getWidth());
        $this->assertSame(200, $this->handler->getHeight());
    }

    public function testFlip(): void
    {
        $this->handler->withFile($this->path);
        $this->handler->flip();
        $this->assertSame(155, $this->handler->getWidth());
        $this->assertSame(200, $this->handler->getHeight());
    }

    public function testHorizontal(): void
    {
        $this->handler->withFile($this->path);
        $this->handler->flip('horizontal');
        $this->assertSame(155, $this->handler->getWidth());
        $this->assertSame(200, $this->handler->getHeight());
    }

    public function testFlipVertical(): void
    {
        $this->handler->withFile($this->path);
        $this->handler->flip('vertical');
        $this->assertSame(155, $this->handler->getWidth());
        $this->assertSame(200, $this->handler->getHeight());
    }

    public function testFlipUnknown(): void
    {
        $this->handler->withFile($this->path);
        $this->expectException(ImageException::class);
        $this->handler->flip('bogus');
    }

    public function testFit(): void
    {
        $this->handler->withFile($this->path);
        $this->handler->fit(100, 100);
        $this->assertSame(100, $this->handler->getWidth());
        $this->assertSame(100, $this->handler->getHeight());
    }

    public function testFitTaller(): void
    {
        $this->handler->withFile($this->path);
        $this->handler->fit(100, 400);
        $this->assertSame(100, $this->handler->getWidth());
        $this->assertSame(400, $this->handler->getHeight());
    }

    public function testFitAutoHeight(): void
    {
        $this->handler->withFile($this->path);
        $this->handler->fit(100);
        $this->assertSame(100, $this->handler->getWidth());
        $this->assertSame(129, $this->handler->getHeight());
    }

    public function testFitPositions(): void
    {
        $choices = [
            'top-left',
            'top',
            'top-right',
            'left',
            'center',
            'right',
            'bottom-left',
            'bottom',
            'bottom-right',
        ];
        $this->handler->withFile($this->path);

        foreach ($choices as $position) {
            $this->handler->fit(100, 100, $position);
            $this->assertSame(100, $this->handler->getWidth(), 'Position ' . $position . ' failed');
            $this->assertSame(100, $this->handler->getHeight(), 'Position ' . $position . ' failed');
        }
    }

    public function testText(): void
    {
        $this->handler->withFile($this->path);
        $this->handler->text(
            'vertical',
            ['hAlign' => 'right', 'vAlign' => 'bottom', 'opacity' => 0.5],
        );
        $this->assertSame(155, $this->handler->getWidth());
        $this->assertSame(200, $this->handler->getHeight());
    }

    public function testMoreText(): void
    {
        $this->handler->withFile($this->path);
        $this->handler->text('vertical', ['vAlign' => 'middle', 'withShadow' => 'sure', 'shadowOffset' => 3]);
        $this->assertSame(155, $this->handler->getWidth());
        $this->assertSame(200, $this->handler->getHeight());
    }

    public function testImageCreation(): void
    {
        foreach (['gif', 'jpeg', 'png', 'webp', 'avif'] as $type) {
            if ($type === 'webp' && ! function_exists('imagecreatefromwebp')) {
                $this->expectException(ImageException::class);
                $this->expectExceptionMessage('Your server does not support the GD function required to process a webp image.');
            }
            if ($type === 'avif' && ! function_exists('imagecreatefromavif')) {
                $this->expectException(ImageException::class);
                $this->expectExceptionMessage('Your server does not support the GD function required to process an avif image.');
            }

            $this->handler->withFile($this->origin . 'ci-logo.' . $type);
            $this->handler->text('vertical');
            $this->assertSame(155, $this->handler->getWidth());
            $this->assertSame(200, $this->handler->getHeight());
        }
    }

    public function testImageCopy(): void
    {
        foreach (['gif', 'jpeg', 'png', 'webp', 'avif'] as $type) {
            if ($type === 'webp' && ! function_exists('imagecreatefromwebp')) {
                $this->expectException(ImageException::class);
                $this->expectExceptionMessage('Your server does not support the GD function required to process a webp image.');
            }
            if ($type === 'avif' && ! function_exists('imagecreatefromavif')) {
                $this->expectException(ImageException::class);
                $this->expectExceptionMessage('Your server does not support the GD function required to process an avif image.');
            }

            $this->handler->withFile($this->origin . 'ci-logo.' . $type);
            $this->handler->save($this->start . 'work/ci-logo.' . $type);
            $this->assertTrue($this->root->hasChild('work/ci-logo.' . $type));

            /** @var vfsStreamFile $child */
            $child = $this->root->getChild('work/ci-logo.' . $type);

            $this->assertNotSame(
                file_get_contents($this->origin . 'ci-logo.' . $type),
                $child->getContent(),
            );
        }
    }

    public function testImageCopyWithNoTargetAndMaxQuality(): void
    {
        foreach (['gif', 'jpeg', 'png', 'webp', 'avif'] as $type) {
            $this->handler->withFile($this->origin . 'ci-logo.' . $type);
            $this->handler->save(null, 100);
            $this->assertFileExists($this->origin . 'ci-logo.' . $type);

            $this->assertSame(
                file_get_contents($this->origin . 'ci-logo.' . $type),
                file_get_contents($this->origin . 'ci-logo.' . $type),
            );
        }
    }

    public function testImageCompressionGetResource(): void
    {
        foreach (['gif', 'jpeg', 'png', 'webp', 'avif'] as $type) {
            if ($type === 'webp' && ! function_exists('imagecreatefromwebp')) {
                $this->expectException(ImageException::class);
                $this->expectExceptionMessage('Your server does not support the GD function required to process a webp image.');
            }
            if ($type === 'avif' && ! function_exists('imagecreatefromavif')) {
                $this->expectException(ImageException::class);
                $this->expectExceptionMessage('Your server does not support the GD function required to process an avif image.');
            }

            $this->handler->withFile($this->origin . 'ci-logo.' . $type);
            $this->handler->getResource(); // make sure resource is loaded
            $this->handler->save($this->start . 'work/ci-logo.' . $type);
            $this->assertTrue($this->root->hasChild('work/ci-logo.' . $type));

            /** @var vfsStreamFile $child */
            $child = $this->root->getChild('work/ci-logo.' . $type);

            $this->assertNotSame(
                file_get_contents($this->origin . 'ci-logo.' . $type),
                $child->getContent(),
            );
        }
    }

    public function testImageCompressionWithResource(): void
    {
        foreach (['gif', 'jpeg', 'png', 'webp', 'avif'] as $type) {
            if ($type === 'webp' && ! function_exists('imagecreatefromwebp')) {
                $this->expectException(ImageException::class);
                $this->expectExceptionMessage('Your server does not support the GD function required to process a webp image.');
            }
            if ($type === 'avif' && ! function_exists('imagecreatefromavif')) {
                $this->expectException(ImageException::class);
                $this->expectExceptionMessage('Your server does not support the GD function required to process an avif image.');
            }

            $this->handler->withFile($this->origin . 'ci-logo.' . $type)
                ->withResource() // make sure resource is loaded
                ->save($this->start . 'work/ci-logo.' . $type);

            $this->assertTrue($this->root->hasChild('work/ci-logo.' . $type));

            /** @var vfsStreamFile $child */
            $child = $this->root->getChild('work/ci-logo.' . $type);

            $this->assertNotSame(
                file_get_contents($this->origin . 'ci-logo.' . $type),
                $child->getContent(),
            );
        }
    }

    public function testImageConvert(): void
    {
        $this->handler->withFile($this->origin . 'ci-logo.jpeg');
        $this->handler->convert(IMAGETYPE_PNG);
        $this->handler->save($this->start . 'work/ci-logo.png');
        $this->assertSame(IMAGETYPE_PNG, exif_imagetype($this->start . 'work/ci-logo.png'));
    }

    public function testImageConvertPngToWebp(): void
    {
        $this->handler->withFile($this->origin . 'rocket.png');
        $this->handler->convert(IMAGETYPE_WEBP);
        $saved = $this->start . 'work/rocket.webp';
        $this->handler->save($saved);
        $this->assertSame(IMAGETYPE_WEBP, exif_imagetype($saved));
    }

    public function testImageConvertPngToAvif(): void
    {
        $this->handler->withFile($this->origin . 'rocket.png');
        $this->handler->convert(IMAGETYPE_AVIF);
        $saved = $this->start . 'work/rocket.avif';
        $this->handler->save($saved);
        $this->assertSame(IMAGETYPE_AVIF, exif_imagetype($saved));
    }

    public function testImageReorientLandscape(): void
    {
        for ($i = 0; $i <= 8; $i++) {
            $source = $this->origin . 'EXIFsamples/landscape_' . $i . '.jpg';

            $this->handler->withFile($source);
            $this->handler->reorient();

            $resource = $this->handler->getResource();
            $point    = imagecolorat($resource, 0, 0);
            $rgb      = imagecolorsforindex($resource, $point);

            $this->assertSame(['red' => 62, 'green' => 62, 'blue' => 62, 'alpha' => 0], $rgb);
        }
    }

    public function testImageReorientPortrait(): void
    {
        for ($i = 0; $i <= 8; $i++) {
            $source = $this->origin . 'EXIFsamples/portrait_' . $i . '.jpg';

            $this->handler->withFile($source);
            $this->handler->reorient();

            $resource = $this->handler->getResource();
            $point    = imagecolorat($resource, 0, 0);
            $rgb      = imagecolorsforindex($resource, $point);

            $this->assertSame(['red' => 62, 'green' => 62, 'blue' => 62, 'alpha' => 0], $rgb);
        }
    }

    public function testClearMetadataReturnsSelf(): void
    {
        $this->handler->withFile($this->path);

        $result = $this->handler->clearMetadata();

        $this->assertSame($this->handler, $result);
    }

    public function testSaveFailed(): void
    {
        foreach (['gif', 'jpeg', 'png', 'webp'] as $type) {
            if ($type === 'webp' && ! function_exists('imagecreatefromwebp')) {
                $this->markTestSkipped('webp is not supported.');
            }

            $this->handler->withFile($this->origin . 'ci-logo.' . $type);
            $this->handler->getResource(); // make sure resource is loaded

            try {
                $this->handler->save($this->start . 'wontwork/ci-logo.' . $type);
                $this->fail('Exception should have been thrown for ' . $type);
            } catch (Throwable $e) {
                $this->assertInstanceOf(ImageException::class, $e);
                $this->assertSame(lang('Images.saveFailed'), $e->getMessage());
            }
        }
    }

    public function testImageCopyTargetWithMaxQuality(): void
    {
        foreach (['gif', 'jpeg', 'png', 'webp'] as $type) {
            $this->handler->withFile($this->origin . 'ci-logo.' . $type);
            $this->assertTrue($this->handler->save($this->start . 'work/ci-logo.' . $type, 100));
            $this->assertTrue($this->root->hasChild('work/ci-logo.' . $type));

            /** @var vfsStreamFile $child */
            $child = $this->root->getChild('work/ci-logo.' . $type);

            $this->assertSame(
                file_get_contents($this->origin . 'ci-logo.' . $type),
                $child->getContent(),
            );
        }
    }

    public function testProcessUnsupportedImageType(): void
    {
        $this->handler->withFile($this->path);

        // Force an invalid image type to trigger getImageResource() default case
        $image            = $this->handler->getFile();
        $image->imageType = 9999;

        $this->expectException(ImageException::class);
        $this->expectExceptionMessage(lang('Images.unsupportedImageCreate'));

        // resize() calls ensureResource() -> getImageResource(), which should throw
        $this->handler->resize(10, 10);
    }
}
