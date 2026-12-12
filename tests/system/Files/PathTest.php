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

namespace CodeIgniter\Files;

use CodeIgniter\Test\CIUnitTestCase;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * @internal
 */
#[Group('Others')]
final class PathTest extends CIUnitTestCase
{
    private static string $symlinkFile = __DIR__ . '/PathTestSymlink.php';

    #[Override]
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        if (! is_link(self::$symlinkFile)) {
            symlink(__FILE__, self::$symlinkFile);
        }
    }

    #[Override]
    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();

        if (is_link(self::$symlinkFile)) {
            unlink(self::$symlinkFile);
        }
    }

    #[DataProvider('provideNormalize')]
    public function testNormalize(string $path, string $expected): void
    {
        $this->assertSame($expected, Path::normalize($path));
    }

    /**
     * @return iterable<array<int, string>>
     */
    public static function provideNormalize(): iterable
    {
        yield ['\\home\\Pictures', '/home/Pictures'];

        yield ['home\\Pictures\\', 'home/Pictures/'];

        yield ['..//.././/home///Pictures///', '../.././home/Pictures/'];

        yield ['..\\\\..\\.\\home\\\\Pictures\\\\\\', '../.././home/Pictures/'];

        yield ['home\\\\//Pictures\\///', 'home/Pictures/'];

        yield ['C:\\home//Pictures/', 'C:/home/Pictures/'];

        yield ['C:\\Код//Проект/', 'C:/Код/Проект/'];

        yield ['   \\..//Files\\PathTest.php   ', '/../Files/PathTest.php'];

        // Working with other types of paths may be unexpected.
        yield ['file:///', 'file:/'];

        yield ['https:///example.com/dir\\/file.png', 'https:/example.com/dir/file.png'];

        yield ['file:///home/var', 'file:/home/var'];
    }

    #[DataProvider('provideRealpath')]
    public function testRealpath(string $path, false|string $expected): void
    {
        $this->assertSame($expected, Path::realpath($path));
    }

    #[DataProvider('provideRealpath')]
    public function testRealpathOrEmpty(string $path, false|string $expected): void
    {
        $expected = $expected === false ? '' : $expected;

        $this->assertSame($expected, Path::realpathOrEmpty($path));
    }

    /**
     * @return iterable<array<int, false|string>>
     */
    public static function provideRealpath(): iterable
    {
        yield [__DIR__ . '///PathTest.php', __DIR__ . '/PathTest.php'];

        yield [__DIR__ . '\\..//Files\\PathTest.php', __DIR__ . '/PathTest.php'];

        yield ['   ' . __DIR__ . '\\..//Files\\PathTest.php   ', __DIR__ . '/PathTest.php'];

        yield [__DIR__ . '/NotFoundDir\\', false];

        yield ['file://var/', false];

        yield ['', getcwd()];

        if (! is_windows()) {
            yield ['\\//var\/log//\\', '/var/log'];
        }
        // @todo Add real Windows paths
    }
}
