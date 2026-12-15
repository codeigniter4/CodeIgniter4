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
use CodeIgniter\I18n\Time;
use Config\Cache;
use Nexus\PHPUnit\Tachycardia\Attribute\TimeLimit;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Redis;
use RedisException;
use ReflectionClass;

/**
 * @internal
 */
#[Group('CacheLive')]
final class RedisHandlerTest extends AbstractHandlerTestCase
{
    private Cache $config;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        if (! extension_loaded('redis')) {
            $this->markTestSkipped('redis extension not loaded.');
        }

        $this->config  = new Cache();
        $this->handler = CacheFactory::getHandler($this->config, 'redis');
    }

    #[Override]
    protected function tearDown(): void
    {
        if (isset($this->handler)) {
            $this->handler->clean();
        }

        parent::tearDown();
    }

    public function testNew(): void
    {
        $this->assertInstanceOf(RedisHandler::class, $this->handler);
    }

    public function testDestruct(): void
    {
        $this->handler = CacheFactory::getHandler($this->config, 'redis');
        $this->assertInstanceOf(RedisHandler::class, $this->handler);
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

    #[DataProvider('provideDeleteMatching')]
    public function testDeleteMatching(string $pattern, int $expectedDeleteCount, string $prefix = ''): void
    {
        $cache = new Cache();

        if ($prefix !== '') {
            $cache->prefix = $prefix;
        }

        /** @var RedisHandler $handler */
        $handler = CacheFactory::getHandler($cache, 'redis');

        for ($i = 1; $i <= 101; $i++) {
            $handler->save('key_' . $i, 'value_' . $i);
        }

        $cacheInfo = $handler->getCacheInfo();
        $this->assertIsArray($cacheInfo);
        $this->assertArrayHasKey('db0', $cacheInfo);
        $this->assertIsString($cacheInfo['db0']);
        $this->assertMatchesRegularExpression('/^keys=(?P<count>\d+)/', $cacheInfo['db0']);

        preg_match('/^keys=(?P<count>\d+)/', $cacheInfo['db0'], $matches);
        $this->assertSame(101, (int) $matches['count']);

        $this->assertSame($expectedDeleteCount, $handler->deleteMatching($pattern));

        $cacheInfo = $handler->getCacheInfo();
        $this->assertIsArray($cacheInfo);
        $this->assertArrayHasKey('db0', $cacheInfo);
        $this->assertIsString($cacheInfo['db0']);
        $this->assertMatchesRegularExpression('/^keys=(?P<count>\d+)/', $cacheInfo['db0']);

        preg_match('/^keys=(?P<count>\d+)/', $cacheInfo['db0'], $matches);
        $this->assertSame(101 - $expectedDeleteCount, (int) $matches['count']);

        $handler->deleteMatching('key_*');
    }

    /**
     * @return iterable<string, array{0: string, 1: int, 2?: string}>
     */
    public static function provideDeleteMatching(): iterable
    {
        // Given the key "key_1*", deleteMatching() should delete 13 keys:
        // key_1, key_10, key_11, key_12, key_13, key_14, key_15, key_16, key_17, key_18, key_19, key_100, key_101
        yield 'prefix' => ['key_1*', 13];

        // Given the key "*1", deleteMatching() should delete 11 keys:
        // key_1, key_11, key_21, key_31, key_41, key_51, key_61, key_71, key_81, key_91, key_101
        yield 'suffix' => ['*1', 11];

        yield 'cache-prefix' => ['key_1*', 13, 'foo_'];
    }

    public function testDeleteMatchingNothing(): void
    {
        $this->assertSame(0, $this->handler->deleteMatching('user_1_info*'));
    }

    public function testIncrementAndDecrement(): void
    {
        $this->handler->save('counter', 100);

        foreach (range(1, 10) as $step) {
            $this->handler->increment('counter', $step);
        }

        $this->assertSame(155, $this->handler->get('counter'));

        $this->handler->decrement('counter', 20);
        $this->assertSame(135, $this->handler->get('counter'));

        $this->handler->increment('counter', 5);
        $this->assertSame(140, $this->handler->get('counter'));
    }

    public function testClean(): void
    {
        $this->handler->save(self::$key1, 1);

        $this->assertTrue($this->handler->clean());
    }

    public function testGetCacheInfo(): void
    {
        $this->handler->save(self::$key1, 'value');

        $this->assertIsArray($this->handler->getCacheInfo());
    }

    public function testGetMetadataNotNull(): void
    {
        $this->handler->save(self::$key1, 'value');

        $metadata = $this->handler->getMetaData(self::$key1);

        $this->assertNotNull($metadata);
    }

    public function testIsSupported(): void
    {
        $this->assertTrue($this->handler->isSupported());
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

    public function testSaveFailsOnNonHashKeyPreservingValueAndTtl(): void
    {
        /** @var Redis $redis */
        $redis = $this->getPrivateProperty($this->handler, 'redis');

        $prefixedKey = $this->config->prefix . 'non_hash_key';
        $redis->set($prefixedKey, 'raw_string_value');
        $redis->expire($prefixedKey, 300);

        $this->assertFalse($this->handler->save('non_hash_key', 'new_value', 60));

        $this->assertSame('raw_string_value', $redis->get($prefixedKey));
        $this->assertGreaterThan(250, $redis->ttl($prefixedKey));

        // Handler remains usable for subsequent operations
        $this->assertTrue($this->handler->save(self::$key1, 'usable_value'));
        $this->assertSame('usable_value', $this->handler->get(self::$key1));

        $redis->del($prefixedKey);
    }

    public function testSaveIgnoresStaleLastErrorOnSuccessfulEval(): void
    {
        /** @var Redis $originalRedis */
        $originalRedis = $this->getPrivateProperty($this->handler, 'redis');

        $failingRedis = $this->createMock(Redis::class);
        $failingRedis->expects($this->once())
            ->method('clearLastError')
            ->willReturn(true);
        $failingRedis->expects($this->once())
            ->method('eval')
            ->willReturn(1);
        // A message left behind by an earlier command on the same connection must not be read.
        $failingRedis->expects($this->never())
            ->method('getLastError')
            ->willReturn("ERR unknown command 'EVAL', with args beginning with: 'local res = redis.pcall(...)");
        $failingRedis->expects($this->never())
            ->method('hMset');
        $failingRedis->expects($this->never())
            ->method('expireAt');

        try {
            $this->setPrivateProperty($this->handler, 'redis', $failingRedis);

            $this->assertTrue($this->handler->save(self::$key1, 'stale_error_value', 120));
        } finally {
            $this->setPrivateProperty($this->handler, 'redis', $originalRedis);
        }
    }

    public function testSaveFallbackWhenEvalThrowsException(): void
    {
        /** @var Redis $originalRedis */
        $originalRedis = $this->getPrivateProperty($this->handler, 'redis');

        $failingRedis = $this->createMock(Redis::class);
        $failingRedis->expects($this->once())
            ->method('clearLastError')
            ->willReturn(true);
        $failingRedis->expects($this->once())
            ->method('eval')
            ->willThrowException(new RedisException("ERR unknown command 'EVAL', with args beginning with: 'local res = redis.pcall(...)"));
        $failingRedis->expects($this->once())
            ->method('hMset')
            ->willReturn(true);
        $failingRedis->expects($this->once())
            ->method('expireAt')
            ->willReturn(true);

        try {
            $this->setPrivateProperty($this->handler, 'redis', $failingRedis);

            $this->assertTrue($this->handler->save(self::$key1, 'fallback_value', 120));
        } finally {
            $this->setPrivateProperty($this->handler, 'redis', $originalRedis);
        }
    }

    public function testSaveFallbackWhenEvalReturnsFalse(): void
    {
        /** @var Redis $originalRedis */
        $originalRedis = $this->getPrivateProperty($this->handler, 'redis');

        $failingRedis = $this->createMock(Redis::class);
        $failingRedis->expects($this->once())
            ->method('clearLastError')
            ->willReturn(true);
        $failingRedis->expects($this->once())
            ->method('eval')
            ->willReturn(false);
        $failingRedis->expects($this->once())
            ->method('getLastError')
            ->willReturn("ERR unknown command 'EVAL', with args beginning with: 'local res = redis.pcall(...)");
        $failingRedis->expects($this->once())
            ->method('hMset')
            ->willReturn(true);
        $failingRedis->expects($this->once())
            ->method('expireAt')
            ->willReturn(true);

        try {
            $this->setPrivateProperty($this->handler, 'redis', $failingRedis);

            $this->assertTrue($this->handler->save(self::$key1, 'fallback_value', 120));
        } finally {
            $this->setPrivateProperty($this->handler, 'redis', $originalRedis);
        }
    }

    public function testSaveReturnsFalseWithoutFallbackWhenScriptReportsHmsetError(): void
    {
        /** @var Redis $originalRedis */
        $originalRedis = $this->getPrivateProperty($this->handler, 'redis');

        $failingRedis = $this->createMock(Redis::class);
        $failingRedis->expects($this->once())
            ->method('clearLastError')
            ->willReturn(true);
        $failingRedis->expects($this->once())
            ->method('eval')
            ->willReturn(false);
        $failingRedis->expects($this->once())
            ->method('getLastError')
            ->willReturn('WRONGTYPE Operation against a key holding the wrong kind of value');
        $failingRedis->expects($this->never())
            ->method('hMset');
        $failingRedis->expects($this->never())
            ->method('expireAt');

        try {
            $this->setPrivateProperty($this->handler, 'redis', $failingRedis);

            $this->assertFalse($this->handler->save(self::$key1, 'new_value', 60));
        } finally {
            $this->setPrivateProperty($this->handler, 'redis', $originalRedis);
        }
    }

    public function testSaveReturnsFalseWithoutFallbackWhenEvalFailsWithoutError(): void
    {
        /** @var Redis $originalRedis */
        $originalRedis = $this->getPrivateProperty($this->handler, 'redis');

        $failingRedis = $this->createMock(Redis::class);
        $failingRedis->expects($this->once())
            ->method('clearLastError')
            ->willReturn(true);
        $failingRedis->expects($this->once())
            ->method('eval')
            ->willReturn(false);
        $failingRedis->expects($this->once())
            ->method('getLastError')
            ->willReturn(null);
        $failingRedis->expects($this->never())
            ->method('hMset');
        $failingRedis->expects($this->never())
            ->method('expireAt');

        try {
            $this->setPrivateProperty($this->handler, 'redis', $failingRedis);

            $this->assertFalse($this->handler->save(self::$key1, 'new_value', 60));
        } finally {
            $this->setPrivateProperty($this->handler, 'redis', $originalRedis);
        }
    }

    public function testSaveThrowsWithoutFallbackWhenHmsetIsDeniedInsideScript(): void
    {
        /** @var Redis $originalRedis */
        $originalRedis = $this->getPrivateProperty($this->handler, 'redis');

        $failingRedis = $this->createMock(Redis::class);
        $failingRedis->expects($this->once())
            ->method('clearLastError')
            ->willReturn(true);
        $failingRedis->expects($this->once())
            ->method('eval')
            ->willReturn(false);
        $failingRedis->expects($this->once())
            ->method('getLastError')
            ->willReturn("NOPERM this user has no permissions to run the 'hmset' command");
        $failingRedis->expects($this->never())
            ->method('hMset');
        $failingRedis->expects($this->never())
            ->method('expireAt');

        $this->expectException(RedisException::class);
        $this->expectExceptionMessage("no permissions to run the 'hmset' command");

        try {
            $this->setPrivateProperty($this->handler, 'redis', $failingRedis);

            $this->handler->save(self::$key1, 'new_value', 60);
        } finally {
            $this->setPrivateProperty($this->handler, 'redis', $originalRedis);
        }
    }

    public function testSaveThrowsWithoutFallbackWhenExpireatIsDeniedInsideScript(): void
    {
        /** @var Redis $originalRedis */
        $originalRedis = $this->getPrivateProperty($this->handler, 'redis');

        $failingRedis = $this->createMock(Redis::class);
        $failingRedis->expects($this->once())
            ->method('clearLastError')
            ->willReturn(true);
        $failingRedis->expects($this->once())
            ->method('eval')
            ->willReturn(false);
        $failingRedis->expects($this->once())
            ->method('getLastError')
            ->willReturn("NOPERM this user has no permissions to run the 'expireat' command");
        $failingRedis->expects($this->never())
            ->method('hMset');
        $failingRedis->expects($this->never())
            ->method('expireAt');

        $this->expectException(RedisException::class);
        $this->expectExceptionMessage("no permissions to run the 'expireat' command");

        try {
            $this->setPrivateProperty($this->handler, 'redis', $failingRedis);

            $this->handler->save(self::$key1, 'new_value', 60);
        } finally {
            $this->setPrivateProperty($this->handler, 'redis', $originalRedis);
        }
    }

    public function testSaveRethrowsRedisExceptionFromEval(): void
    {
        /** @var Redis $originalRedis */
        $originalRedis = $this->getPrivateProperty($this->handler, 'redis');

        $failingRedis = $this->createMock(Redis::class);
        $failingRedis->expects($this->once())
            ->method('clearLastError')
            ->willReturn(true);
        $failingRedis->expects($this->once())
            ->method('eval')
            ->willThrowException(new RedisException('WRONGTYPE Operation against a key holding the wrong kind of value'));
        $failingRedis->expects($this->never())
            ->method('hMset');
        $failingRedis->expects($this->never())
            ->method('expireAt');

        $this->expectException(RedisException::class);
        $this->expectExceptionMessage('WRONGTYPE');

        try {
            $this->setPrivateProperty($this->handler, 'redis', $failingRedis);

            $this->handler->save(self::$key1, 'new_value', 60);
        } finally {
            $this->setPrivateProperty($this->handler, 'redis', $originalRedis);
        }
    }

    public function testSaveRethrowsWhenHmsetIsDeniedInsideScript(): void
    {
        /** @var Redis $originalRedis */
        $originalRedis = $this->getPrivateProperty($this->handler, 'redis');

        $failingRedis = $this->createMock(Redis::class);
        $failingRedis->expects($this->once())
            ->method('clearLastError')
            ->willReturn(true);
        $failingRedis->expects($this->once())
            ->method('eval')
            ->willThrowException(new RedisException("NOPERM this user has no permissions to run the 'hmset' command"));
        $failingRedis->expects($this->never())
            ->method('hMset');
        $failingRedis->expects($this->never())
            ->method('expireAt');

        $this->expectException(RedisException::class);
        $this->expectExceptionMessage('NOPERM');

        try {
            $this->setPrivateProperty($this->handler, 'redis', $failingRedis);

            $this->handler->save(self::$key1, 'new_value', 60);
        } finally {
            $this->setPrivateProperty($this->handler, 'redis', $originalRedis);
        }
    }

    public function testSaveFallsBackWhenEvalIsDeniedByAcl(): void
    {
        /** @var Redis $originalRedis */
        $originalRedis = $this->getPrivateProperty($this->handler, 'redis');

        $failingRedis = $this->createMock(Redis::class);
        $failingRedis->expects($this->once())
            ->method('clearLastError')
            ->willReturn(true);
        $failingRedis->expects($this->once())
            ->method('eval')
            ->willThrowException(new RedisException("NOPERM this user has no permissions to run the 'eval' command"));
        $failingRedis->expects($this->once())
            ->method('hMset')
            ->willReturn(true);
        $failingRedis->expects($this->once())
            ->method('expireAt')
            ->willReturn(true);

        try {
            $this->setPrivateProperty($this->handler, 'redis', $failingRedis);

            $this->assertTrue($this->handler->save(self::$key1, 'fallback_value', 120));
        } finally {
            $this->setPrivateProperty($this->handler, 'redis', $originalRedis);
        }
    }

    public function testSaveThrowsWhenAclFailureInScriptReturnedAsFalse(): void
    {
        /** @var Redis $originalRedis */
        $originalRedis = $this->getPrivateProperty($this->handler, 'redis');

        $failingRedis = $this->createMock(Redis::class);
        $failingRedis->expects($this->once())
            ->method('clearLastError')
            ->willReturn(true);
        $failingRedis->expects($this->once())
            ->method('eval')
            ->willReturn(false);
        $failingRedis->expects($this->once())
            ->method('getLastError')
            ->willReturn('ERR ACL failure in script: No permissions to access a key');
        $failingRedis->expects($this->never())
            ->method('hMset');
        $failingRedis->expects($this->never())
            ->method('expireAt');

        $this->expectException(RedisException::class);
        $this->expectExceptionMessage('ACL failure in script');

        try {
            $this->setPrivateProperty($this->handler, 'redis', $failingRedis);

            $this->handler->save(self::$key1, 'new_value', 60);
        } finally {
            $this->setPrivateProperty($this->handler, 'redis', $originalRedis);
        }
    }

    public function testSaveFallsBackWhenEvalDeniedByAclReturnedAsFalse(): void
    {
        /** @var Redis $originalRedis */
        $originalRedis = $this->getPrivateProperty($this->handler, 'redis');

        $failingRedis = $this->createMock(Redis::class);
        $failingRedis->expects($this->once())
            ->method('clearLastError')
            ->willReturn(true);
        $failingRedis->expects($this->once())
            ->method('eval')
            ->willReturn(false);
        $failingRedis->expects($this->once())
            ->method('getLastError')
            ->willReturn("NOPERM this user has no permissions to run the 'eval' command");
        $failingRedis->expects($this->once())
            ->method('hMset')
            ->willReturn(true);
        $failingRedis->expects($this->once())
            ->method('expireAt')
            ->willReturn(true);

        try {
            $this->setPrivateProperty($this->handler, 'redis', $failingRedis);

            $this->assertTrue($this->handler->save(self::$key1, 'fallback_value', 120));
        } finally {
            $this->setPrivateProperty($this->handler, 'redis', $originalRedis);
        }
    }

    public function testSaveScriptUsesPcallForDataCommands(): void
    {
        $reflection = new ReflectionClass(RedisHandler::class);
        $script     = $reflection->getConstant('SAVE_SCRIPT');
        $this->assertStringContainsString("redis.pcall('HMSET'", (string) $script);
        $this->assertStringContainsString("redis.pcall('EXPIREAT'", (string) $script);
        $this->assertStringNotContainsString("redis.call('HMSET'", (string) $script);
        $this->assertStringNotContainsString("redis.call('EXPIREAT'", (string) $script);
    }
}
