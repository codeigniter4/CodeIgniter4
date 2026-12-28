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

namespace CodeIgniter\Cache;

use CodeIgniter\Cache\FactoriesCache\FileVarExportHandler;
use Override;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\Cache\IsolatedCacheTrait;

/**
 * @internal
 */
#[Group('Others')]
final class FactoriesCacheFileVarExportHandlerTest extends AbstractFactoriesCacheHandlerTestCase
{
    use IsolatedCacheTrait;

    #[Override]
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        self::setUpBeforeClassIsolatedCache();
    }

    #[Override]
    public static function tearDownAfterClass(): void
    {
        self::tearDownAfterClassIsolatedCache();

        parent::tearDownAfterClass();
    }

    #[Override]
    protected function createFactoriesCache(): void
    {
        $this->handler = $this->getIsolatedCacheHandler();
        $this->cache   = new FactoriesCache($this->handler);
    }

    public function testUsesTheWritableCacheDirectoryByDefault(): void
    {
        $handler = new FileVarExportHandler();

        $this->assertSame(WRITEPATH . 'cache', $this->getPrivateProperty($handler, 'path'));
    }

    public function testSaveCreatesDirectoryAndFileWithCorrectPermissions(): void
    {
        $dir      = WRITEPATH . 'cache_test_dir_' . uniqid('', true);
        $oldUmask = umask(0000);

        try {
            $handler = new FileVarExportHandler($dir);

            $handler->save('test_key', ['data']);

            $this->assertDirectoryExists($dir);

            if (! is_windows()) {
                $dirPerms = fileperms($dir) & 0777;
                $this->assertSame(0755, $dirPerms);

                $filePerms = fileperms($dir . '/test_key') & 0777;
                $this->assertSame(0644, $filePerms);
            }
        } finally {
            umask($oldUmask);

            if (is_dir($dir)) {
                delete_files($dir);
                rmdir($dir);
            }
        }
    }

    public function testSaveAndDeleteInvalidateTheCopyHeldByOpcache(): void
    {
        if (! function_exists('opcache_get_status') || opcache_get_status(false) === false) {
            $this->markTestSkipped('OPcache is not enabled for the CLI (opcache.enable_cli=1).');
        }

        $dir     = WRITEPATH . 'cache_test_dir_' . uniqid('', true);
        $oldInis = [
            'opcache.validate_timestamps'    => ini_set('opcache.validate_timestamps', '0'),
            'opcache.file_update_protection' => ini_set('opcache.file_update_protection', '0'),
        ];

        try {
            $handler = new FileVarExportHandler($dir);

            $handler->save('test_key', ['version' => 1]);
            $this->assertSame(['version' => 1], $handler->get('test_key'));
            $this->assertTrue(opcache_is_script_cached($dir . '/test_key'));

            $handler->save('test_key', ['version' => 2]);
            $this->assertSame(['version' => 2], $handler->get('test_key'));
            $this->assertTrue(opcache_is_script_cached($dir . '/test_key'));

            $handler->delete('test_key');
            $this->assertFalse($handler->get('test_key'));
        } finally {
            foreach ($oldInis as $name => $value) {
                if ($value !== false) {
                    ini_set($name, $value);
                }
            }

            if (is_dir($dir)) {
                delete_files($dir);
                rmdir($dir);
            }
        }
    }
}
