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

use CodeIgniter\I18n\Time;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Cache;

/**
 * @internal
 */
abstract class AbstractHandlerTestCase extends CIUnitTestCase
{
    protected BaseHandler $handler;
    protected static string $key1  = 'key1';
    protected static string $key2  = 'key2';
    protected static string $key3  = 'key3';
    protected static string $dummy = 'dymmy';

    /**
     * Isolate live handlers from Session and from other phpunit workers:
     * per-process key prefix + a Redis logical DB other than Session (DB 0).
     */
    protected function cacheConfig(): Cache
    {
        $config         = new Cache();
        $config->prefix = 'cicache_p' . getmypid() . '_';
        // Dedicated Redis DB so testClean()/FLUSHDB cannot wipe Session on DB 0,
        // and parallel Cache workers do not flush each other.
        $config->redis['database'] = 1 + (getmypid() % 15);

        return $config;
    }

    public function testGetMetaDataMiss(): void
    {
        $this->assertNull($this->handler->getMetaData(self::$dummy));
    }

    public function testGetMetaData(): void
    {
        $time = Time::now()->getTimestamp();
        $this->handler->save(self::$key1, 'value');

        $actual = $this->handler->getMetaData(self::$key1);
        $this->assertIsArray($actual);

        // This test is time-dependent, and depending on the timing,
        // seconds in `$time` (e.g. 12:00:00.9999) and seconds of
        // `$this->memcachedHandler->save()` (e.g. 12:00:01.0000)
        // may be off by one second. In that case, the following calculation
        // will result in maximum of (60 + 1).
        $this->assertLessThanOrEqual(60 + 1, $actual['expire'] - $time);
        $this->assertLessThanOrEqual(1, $actual['mtime'] - $time);
        $this->assertArrayHasKey('data', $actual, 'Existing keys are: ' . implode(', ', array_keys($actual)));
        $this->assertSame('value', $actual['data']);
    }
}
