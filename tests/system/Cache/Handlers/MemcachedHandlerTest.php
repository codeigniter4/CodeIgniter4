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

namespace CodeIgniter\Cache\Handlers;

use CodeIgniter\Cache\CacheFactory;
use CodeIgniter\CLI\CLI;
use CodeIgniter\Exceptions\BadMethodCallException;
use CodeIgniter\I18n\Time;
use Memcached;
use Nexus\PHPUnit\Tachycardia\Attribute\TimeLimit;
use Override;
use PHPUnit\Framework\Attributes\Group;

/**
 * @internal
 */
#[Group('CacheLive')]
final class MemcachedHandlerTest extends AbstractHandlerTestCase
{
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        if (! extension_loaded('memcached')) {
            $this->markTestSkipped('Memcached extension not loaded.');
        }

        $this->handler = CacheFactory::getHandler($this->cacheConfig(), 'memcached');
    }

    #[Override]
    protected function tearDown(): void
    {
        // avoid clean all on tearDown, it creates problem on racing tests
        if (isset($this->handler)) {
            foreach ([self::$key1, self::$key2, self::$key3, self::$dummy] as $key) {
                $this->handler->delete($key);
            }
        }

        parent::tearDown();
    }

    public function testNew(): void
    {
        $this->assertInstanceOf(MemcachedHandler::class, $this->handler);
    }

    /**
     * This test waits for 3 seconds before last assertion so this
     * is naturally a "slow" test on the perspective of the default limit.
     */
    #[TimeLimit(3.5)]
    public function testGet(): void
    {
        $this->handler->save(self::$key1, 'value', 2);

        $this->assertSame('value', $this->handler->get(self::$key1));
        $this->assertNull($this->handler->get(self::$dummy));

        CLI::wait(3);
        $this->assertNull($this->handler->get(self::$key1));
    }

    /**
     * This test waits for 3 seconds before last assertion so this
     * is naturally a "slow" test on the perspective of the default limit.
     */
    #[TimeLimit(3.5)]
    public function testRemember(): void
    {
        $this->handler->remember(self::$key1, 2, static fn (): string => 'value');

        $this->assertSame('value', $this->handler->get(self::$key1));
        $this->assertNull($this->handler->get(self::$dummy));

        CLI::wait(3);
        $this->assertNull($this->handler->get(self::$key1));
    }

    public function testSave(): void
    {
        $this->assertTrue($this->handler->save(self::$key1, 'value'));
    }

    public function testSavePermanent(): void
    {
        $this->assertTrue($this->handler->save(self::$key1, 'value', 0));
        $metaData = $this->handler->getMetaData(self::$key1);

        $this->assertNull($metaData['expire']);
        $this->assertLessThanOrEqual(1, $metaData['mtime'] - Time::now()->getTimestamp());
        $this->assertArrayHasKey('data', $metaData, 'Existing keys are: ' . implode(', ', array_keys($metaData)));
        $this->assertSame('value', $metaData['data']);

        $this->assertTrue($this->handler->delete(self::$key1));
    }

    public function testDelete(): void
    {
        $this->handler->save(self::$key1, 'value');

        $this->assertTrue($this->handler->delete(self::$key1));
        $this->assertFalse($this->handler->delete(self::$dummy));
    }

    public function testDeleteMatching(): void
    {
        // Not implemented for Memcached, should throw an exception
        $this->expectException(BadMethodCallException::class);

        $this->handler->deleteMatching('key*');
    }

    public function testIncrement(): void
    {
        $this->handler->save(self::$key1, 1);

        $this->assertFalse($this->handler->increment(self::$key1, 10));

        $config                   = $this->cacheConfig();
        $config->memcached['raw'] = true;

        $memcachedHandler = CacheFactory::getHandler($config, 'memcached');
        $memcachedHandler->save(self::$key1, 1);
        $memcachedHandler->save(self::$key2, 'value');

        try {
            $this->assertSame(11, $memcachedHandler->increment(self::$key1, 10));
            $this->assertFalse($memcachedHandler->increment(self::$key2, 10));
            $this->assertSame(10, $memcachedHandler->increment(self::$key3, 10));
        } finally {
            foreach ([self::$key1, self::$key2, self::$key3] as $key) {
                $memcachedHandler->delete($key);
            }
        }
    }

    public function testDecrement(): void
    {
        $this->handler->save(self::$key1, 10);

        $this->assertFalse($this->handler->decrement(self::$key1, 1));

        $config                   = $this->cacheConfig();
        $config->memcached['raw'] = true;

        $memcachedHandler = CacheFactory::getHandler($config, 'memcached');
        $memcachedHandler->save(self::$key1, 10);
        $memcachedHandler->save(self::$key2, 'value');

        try {
            $this->assertSame(9, $memcachedHandler->decrement(self::$key1, 1));
            $this->assertFalse($memcachedHandler->decrement(self::$key2, 1));
            // A key that doesn't exist yet starts at 0, not at the offset
            // (Memcached counters are unsigned, so it can't start negative).
            $this->assertSame(0, $memcachedHandler->decrement(self::$key3, 5));
            // Memcached stores counter values as decimal strings on the wire, so
            // a plain get() on a counter key returns a string, not an int.
            $this->assertSame('0', $memcachedHandler->get(self::$key3));
        } finally {
            foreach ([self::$key1, self::$key2, self::$key3] as $key) {
                $memcachedHandler->delete($key);
            }
        }
    }

    public function testCleanDelegatesToFlush(): void
    {
        $handler = CacheFactory::getHandler($this->cacheConfig(), 'memcached');

        if (! $handler instanceof MemcachedHandler) {
            $this->markTestSkipped('Memcached is not available.');
        }

        $client = $this->createMock(Memcached::class);
        $client->expects($this->once())->method('flush')->willReturn(true);
        $this->setPrivateProperty($handler, 'memcached', $client);

        $this->assertTrue($handler->clean());
    }

    public function testCleanReturnsFalseWhenFlushFails(): void
    {
        $handler = CacheFactory::getHandler($this->cacheConfig(), 'memcached');

        if (! $handler instanceof MemcachedHandler) {
            $this->markTestSkipped('Memcached is not available.');
        }

        $client = $this->createMock(Memcached::class);
        $client->expects($this->once())->method('flush')->willReturn(false);
        $this->setPrivateProperty($handler, 'memcached', $client);

        $this->assertFalse($handler->clean());
    }

    public function testGetCacheInfo(): void
    {
        $this->handler->save(self::$key1, 'value');

        $this->assertIsArray($this->handler->getCacheInfo());
    }

    public function testIsSupported(): void
    {
        $this->assertTrue($this->handler->isSupported());
    }

    #[Override]
    public function testGetMetaDataMiss(): void
    {
        $this->assertNull($this->handler->getMetaData(self::$dummy));
    }

    public function testPing(): void
    {
        $this->assertTrue($this->handler->ping());
    }

    public function testReconnect(): void
    {
        $this->handler->save(self::$key1, 'value');
        $this->assertSame('value', $this->handler->get(self::$key1));

        $this->assertTrue($this->handler->reconnect());

        $this->assertSame('value', $this->handler->get(self::$key1));
    }
}
