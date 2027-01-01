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
use Predis\Client;
use Predis\Response\ServerException;
use ReflectionClass;
use Throwable;

/**
 * @internal
 */
#[Group('CacheLive')]
final class PredisHandlerTest extends AbstractHandlerTestCase
{
    private Cache $config;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->config  = $this->cacheConfig();
        $this->handler = CacheFactory::getHandler($this->config, 'predis');
    }

    #[Override]
    protected function tearDown(): void
    {
        if (isset($this->handler)) {
            // Prefer deleteMatching over clean()/FLUSHDB so we only remove this
            // process prefix and do not rely on production clean() semantics.
            $this->handler->deleteMatching('*');
        }

        parent::tearDown();
    }

    public function testNew(): void
    {
        $this->assertInstanceOf(PredisHandler::class, $this->handler);
    }

    public function testDestruct(): void
    {
        $this->handler = CacheFactory::getHandler($this->config, 'predis');
        $this->assertInstanceOf(PredisHandler::class, $this->handler);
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

        $metadata = $this->handler->getMetaData(self::$key1);
        $this->assertIsArray($metadata);
        $this->assertNull($metadata['expire']);
        $this->assertLessThanOrEqual(1, $metadata['mtime'] - Time::now()->getTimestamp());
        $this->assertArrayHasKey('data', $metadata, 'Existing keys are: ' . implode(', ', array_keys($metadata)));
        $this->assertSame('value', $metadata['data']);

        $this->assertTrue($this->handler->delete(self::$key1));
    }

    public function testDelete(): void
    {
        $this->handler->save(self::$key1, 'value');

        $this->assertTrue($this->handler->delete(self::$key1));
        $this->assertFalse($this->handler->delete(self::$dummy));
    }

    public function testDeleteMatchingPrefix(): void
    {
        // Save 101 items to match on
        for ($i = 1; $i <= 101; $i++) {
            $this->handler->save('key_' . $i, 'value' . $i);
        }

        // Checking that given the prefix "key_1", deleteMatching deletes 13 keys:
        // (key_1, key_10, key_11, key_12, key_13, key_14, key_15, key_16, key_17, key_18, key_19, key_100, key_101)
        $this->assertSame(13, $this->handler->deleteMatching('key_1*'));
        $this->assertSame(88, $this->handler->deleteMatching('key_*'));
    }

    public function testDeleteMatchingSuffix(): void
    {
        // Save 101 items to match on
        for ($i = 1; $i <= 101; $i++) {
            $this->handler->save('key_' . $i, 'value' . $i);
        }

        // Checking that given the suffix "1", deleteMatching deletes 11 keys:
        // (key_1, key_11, key_21, key_31, key_41, key_51, key_61, key_71, key_81, key_91, key_101)
        $this->assertSame(11, $this->handler->deleteMatching('*1'));
        $this->assertSame(90, $this->handler->deleteMatching('key_*'));
    }

    public function testDeleteMatchingNothing(): void
    {
        $this->assertSame(0, $this->handler->deleteMatching('user_1_info*'));
    }

    #[DataProvider('provideDeleteMatchingEscapesGlobCharactersInPrefix')]
    public function testDeleteMatchingEscapesGlobCharactersInPrefix(string $prefix, string $otherPrefix): void
    {
        $config = $this->cacheConfig();
        $config->prefix .= $prefix;
        $handler = CacheFactory::getHandler($config, 'predis');

        $otherConfig = $this->cacheConfig();
        $otherConfig->prefix .= $otherPrefix;
        $otherHandler = CacheFactory::getHandler($otherConfig, 'predis');

        try {
            $this->assertTrue($handler->save('item', 'value'));
            $this->assertTrue($handler->save('other', 'keep'));
            $this->assertTrue($otherHandler->save('item', 'unrelated'));

            $this->assertSame('value', $handler->get('item'));
            $this->assertSame(1, $handler->deleteMatching('it*'));
            $this->assertNull($handler->get('item'));
            $this->assertSame('keep', $handler->get('other'));
            $this->assertSame('unrelated', $otherHandler->get('item'));
        } finally {
            $handler->deleteMatching('*');
            $otherHandler->deleteMatching('*');
        }
    }

    /**
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function provideDeleteMatchingEscapesGlobCharactersInPrefix(): iterable
    {
        return [
            'brackets'  => ['app[1]_', 'app1_'],
            'star'      => ['app*_', 'appX_'],
            'question'  => ['app?_', 'appX_'],
            'backslash' => ['app\\_', 'app_'],
        ];
    }

    public function testIncrementAndDecrement(): void
    {
        $this->handler->save('counter', 100);

        foreach (range(1, 10) as $step) {
            $this->handler->increment('counter', $step);
        }

        $this->assertSame(155, $this->handler->get('counter'));

        $this->assertSame(135, $this->handler->decrement('counter', 20));
        $this->assertSame(135, $this->handler->get('counter'));

        $this->assertSame(140, $this->handler->increment('counter', 5));
        $this->assertSame(140, $this->handler->get('counter'));
    }

    public function testClean(): void
    {
        $this->handler->save(self::$key1, 1);
        $this->handler->save(self::$key2, 'value');

        $this->assertTrue($this->handler->clean());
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

    public function testSaveThrowsServerExceptionOnNonHashKeyPreservingValueAndTtl(): void
    {
        /** @var Client $redis */
        $redis = $this->getPrivateProperty($this->handler, 'redis');

        $originalClient = $redis;
        $prefix         = $this->config->prefix;

        $spy = new class ($originalClient->getConnection()->getParameters(), ['prefix' => $prefix]) extends Client {
            /**
             * @var list<string>
             */
            public array $commands = [];

            /**
             * @param string                   $commandID
             * @param array<int|string, mixed> $arguments
             */
            #[Override]
            public function __call($commandID, $arguments)
            {
                $this->commands[] = strtolower($commandID);

                return parent::__call($commandID, $arguments);
            }
        };

        // Client already applies prefix
        $redis->set('non_hash_key', 'raw_string_value');
        $redis->expire('non_hash_key', 300);

        try {
            $this->setPrivateProperty($this->handler, 'redis', $spy);

            try {
                $this->handler->save('non_hash_key', 'new_value', 60);
                $this->fail('Predis\Response\ServerException was not thrown for a non-hash key.');
            } catch (ServerException $e) {
                $this->assertSame('WRONGTYPE', $e->getErrorType());
            }

            // The Lua script must be the only command attempted.
            $this->assertSame(['eval'], $spy->commands);

            $this->assertSame('raw_string_value', $redis->get('non_hash_key'));
            $this->assertGreaterThan(250, $redis->ttl('non_hash_key'));

            // Handler remains usable for subsequent operations
            $this->assertTrue($this->handler->save(self::$key1, 'usable_value'));
            $this->assertSame('usable_value', $this->handler->get(self::$key1));
        } finally {
            $this->setPrivateProperty($this->handler, 'redis', $originalClient);
            $redis->del(['non_hash_key']);
        }
    }

    public function testSaveFallbackWhenEvalThrowsException(): void
    {
        /** @var Client $originalClient */
        $originalClient = $this->getPrivateProperty($this->handler, 'redis');

        $prefix = $this->config->prefix;

        $failingClient = new class ($originalClient->getConnection()->getParameters(), ['prefix' => $prefix]) extends Client {
            /**
             * @var list<string>
             */
            public array $commands = [];

            public ?Throwable $evalException = null;

            /**
             * @param string                   $commandID
             * @param array<int|string, mixed> $arguments
             */
            #[Override]
            public function __call($commandID, $arguments)
            {
                $this->commands[] = strtolower($commandID);

                if (strtolower($commandID) === 'eval' && $this->evalException instanceof Throwable) {
                    throw $this->evalException;
                }

                return parent::__call($commandID, $arguments);
            }
        };

        $failingClient->evalException = new ServerException("ERR unknown command 'EVAL', with args beginning with: 'local res = redis.pcall(...)");

        try {
            $this->setPrivateProperty($this->handler, 'redis', $failingClient);

            $this->assertTrue($this->handler->save(self::$key1, 'fallback_value', 120));
            $this->assertSame(['eval', 'hmset', 'expireat'], $failingClient->commands);

            $this->assertSame('fallback_value', $this->handler->get(self::$key1));
        } finally {
            $this->setPrivateProperty($this->handler, 'redis', $originalClient);
        }
    }

    public function testSaveFallsBackWhenEvalIsDeniedByAcl(): void
    {
        /** @var Client $originalClient */
        $originalClient = $this->getPrivateProperty($this->handler, 'redis');

        $prefix = $this->config->prefix;

        $failingClient = new class ($originalClient->getConnection()->getParameters(), ['prefix' => $prefix]) extends Client {
            /**
             * @var list<string>
             */
            public array $commands = [];

            public ?Throwable $evalException = null;

            /**
             * @param string                   $commandID
             * @param array<int|string, mixed> $arguments
             */
            #[Override]
            public function __call($commandID, $arguments)
            {
                $this->commands[] = strtolower($commandID);

                if (strtolower($commandID) === 'eval' && $this->evalException instanceof Throwable) {
                    throw $this->evalException;
                }

                return parent::__call($commandID, $arguments);
            }
        };

        $failingClient->evalException = new ServerException("NOPERM this user has no permissions to run the 'eval' command");

        try {
            $this->setPrivateProperty($this->handler, 'redis', $failingClient);

            $this->assertTrue($this->handler->save(self::$key1, 'acl_fallback_value', 120));
            $this->assertSame(['eval', 'hmset', 'expireat'], $failingClient->commands);

            $this->assertSame('acl_fallback_value', $this->handler->get(self::$key1));
        } finally {
            $this->setPrivateProperty($this->handler, 'redis', $originalClient);
        }
    }

    public function testSaveRethrowsWhenHmsetIsDeniedInsideScript(): void
    {
        /** @var Client $originalClient */
        $originalClient = $this->getPrivateProperty($this->handler, 'redis');

        $prefix = $this->config->prefix;

        $failingClient = new class ($originalClient->getConnection()->getParameters(), ['prefix' => $prefix]) extends Client {
            /**
             * @var list<string>
             */
            public array $commands = [];

            public ?Throwable $evalException = null;

            /**
             * @param string                   $commandID
             * @param array<int|string, mixed> $arguments
             */
            #[Override]
            public function __call($commandID, $arguments)
            {
                $this->commands[] = strtolower($commandID);

                if (strtolower($commandID) === 'eval' && $this->evalException instanceof Throwable) {
                    throw $this->evalException;
                }

                return parent::__call($commandID, $arguments);
            }
        };

        $failingClient->evalException = new ServerException("NOPERM this user has no permissions to run the 'hmset' command");

        try {
            $this->setPrivateProperty($this->handler, 'redis', $failingClient);

            try {
                $this->handler->save(self::$key1, 'denied_value', 120);
                $this->fail('Predis\Response\ServerException was not thrown when HMSET is denied inside the script.');
            } catch (ServerException $e) {
                $this->assertStringContainsString("no permissions to run the 'hmset' command", $e->getMessage());
            }

            // Only the script ran: no sequential fallback was attempted.
            $this->assertSame(['eval'], $failingClient->commands);
        } finally {
            $this->setPrivateProperty($this->handler, 'redis', $originalClient);
        }
    }

    public function testSaveRethrowsWhenExpireatIsDeniedInsideScript(): void
    {
        /** @var Client $originalClient */
        $originalClient = $this->getPrivateProperty($this->handler, 'redis');

        $prefix = $this->config->prefix;

        $failingClient = new class ($originalClient->getConnection()->getParameters(), ['prefix' => $prefix]) extends Client {
            /**
             * @var list<string>
             */
            public array $commands = [];

            public ?Throwable $evalException = null;

            /**
             * @param string                   $commandID
             * @param array<int|string, mixed> $arguments
             */
            #[Override]
            public function __call($commandID, $arguments)
            {
                $this->commands[] = strtolower($commandID);

                if (strtolower($commandID) === 'eval' && $this->evalException instanceof Throwable) {
                    throw $this->evalException;
                }

                return parent::__call($commandID, $arguments);
            }
        };

        $failingClient->evalException = new ServerException("ERR ACL failure in script: User foo has no permissions to run the 'expireat' command");

        try {
            $this->setPrivateProperty($this->handler, 'redis', $failingClient);

            try {
                $this->handler->save(self::$key1, 'denied_value', 120);
                $this->fail('Predis\\Response\\ServerException was not thrown when EXPIREAT is denied inside the script.');
            } catch (ServerException $e) {
                $this->assertStringContainsString("no permissions to run the 'expireat' command", $e->getMessage());
            }

            // Only the script ran: no sequential fallback was attempted.
            $this->assertSame(['eval'], $failingClient->commands);
        } finally {
            $this->setPrivateProperty($this->handler, 'redis', $originalClient);
        }
    }

    public function testSaveUsesConfiguredPrefixInScript(): void
    {
        $config = $this->cacheConfig();
        $config->prefix .= 'ci4_';
        $handler = CacheFactory::getHandler($config, 'predis');

        try {
            $this->assertTrue($handler->save('prefixed_key', 'prefixed_value', 120));
            $this->assertSame('prefixed_value', $handler->get('prefixed_key'));

            $metadata = $handler->getMetaData('prefixed_key');
            $this->assertNotNull($metadata);
            $this->assertNotNull($metadata['expire']);
        } finally {
            $handler->deleteMatching('*');
        }
    }

    public function testSaveScriptUsesPcallForDataCommands(): void
    {
        $reflection = new ReflectionClass(PredisHandler::class);
        $script     = $reflection->getConstant('SAVE_SCRIPT');
        $this->assertStringContainsString("redis.pcall('HMSET'", (string) $script);
        $this->assertStringContainsString("redis.pcall('EXPIREAT'", (string) $script);
        $this->assertStringNotContainsString("redis.call('HMSET'", (string) $script);
        $this->assertStringNotContainsString("redis.call('EXPIREAT'", (string) $script);
    }
}
