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

use CodeIgniter\Cache\LockStoreInterface;
use CodeIgniter\Cache\LockStoreProviderInterface;
use CodeIgniter\Cache\LockStores\PredisLockStore;
use CodeIgniter\Exceptions\CriticalError;
use CodeIgniter\I18n\Time;
use Config\Cache;
use Exception;
use Override;
use Predis\Client;
use Predis\Collection\Iterator\Keyspace;
use Predis\Response\ServerException;
use Predis\Response\Status;

/**
 * Predis cache handler
 */
class PredisHandler extends BaseHandler implements LockStoreProviderInterface
{
    /**
     * Lua script to execute HMSET and EXPIREAT in a single round trip.
     *
     * Both commands run through pcall and their error reply is returned as-is,
     * so an HMSET error (e.g. WRONGTYPE) stops the script before EXPIREAT and
     * every error keeps its original type and message. Predis raises
     * ServerException for such a reply, which save() only swallows when it is
     * about EVAL itself, so an ACL denial is never retried sequentially.
     *
     * If HMSET succeeds and EXPIREAT is rejected, the hash is stored without a
     * TTL, exactly as with the previous sequential implementation (Redis does
     * not roll back script effects).
     */
    private const string SAVE_SCRIPT = <<<'LUA'
        local res = redis.pcall('HMSET', KEYS[1], '__ci_type', ARGV[2], '__ci_value', ARGV[3])
        if type(res) == 'table' and res.err then
            return res
        end
        local exp = redis.pcall('EXPIREAT', KEYS[1], ARGV[1])
        if type(exp) == 'table' and exp.err then
            return exp
        end
        return 1
        LUA;

    /**
     * Default config
     *
     * @var array{
     *   scheme: string,
     *   host: string,
     *   password: string|null,
     *   port: int,
     *   async: bool,
     *   persistent: bool,
     *   timeout: int
     * }
     */
    protected $config = [
        'scheme'     => 'tcp',
        'host'       => '127.0.0.1',
        'password'   => null,
        'port'       => 6379,
        'async'      => false,
        'persistent' => false,
        'timeout'    => 0,
    ];

    /**
     * Predis connection
     *
     * @var Client
     */
    protected $redis;

    private ?LockStoreInterface $lockStore = null;

    /**
     * Note: Use `CacheFactory::getHandler()` to instantiate.
     */
    public function __construct(Cache $config)
    {
        $this->prefix = $config->prefix;

        $this->config = array_merge($this->config, $config->redis);
    }

    #[Override]
    public function initialize(): void
    {
        try {
            $this->redis     = new Client($this->config, ['prefix' => $this->prefix]);
            $this->lockStore = null;
            $this->redis->time();
        } catch (Exception $e) {
            throw new CriticalError('Cache: Predis connection refused (' . $e->getMessage() . ').', $e->getCode(), $e);
        }
    }

    #[Override]
    public function get(string $key): mixed
    {
        $key = static::validateKey($key);

        $data = array_combine(
            ['__ci_type', '__ci_value'],
            $this->redis->hmget($key, ['__ci_type', '__ci_value']),
        );

        if (! isset($data['__ci_type'], $data['__ci_value']) || $data['__ci_value'] === false) {
            return null;
        }

        return match ($data['__ci_type']) {
            'array', 'object'                                => unserialize($data['__ci_value']),
            'boolean', 'integer', 'double', 'string', 'NULL' => settype($data['__ci_value'], $data['__ci_type']) ? $data['__ci_value'] : null,
            default                                          => null,
        };
    }

    #[Override]
    public function save(string $key, mixed $value, int $ttl = 60): bool
    {
        $key = static::validateKey($key);

        switch ($dataType = gettype($value)) {
            case 'array':
            case 'object':
                $value = serialize($value);
                break;

            case 'boolean':
            case 'integer':
            case 'double':
            case 'string':
            case 'NULL':
                break;

            case 'resource':
            default:
                return false;
        }

        $fields = ['__ci_type' => $dataType, '__ci_value' => $value];

        if ($ttl === 0) {
            return $this->redis->hmset($key, $fields) instanceof Status;
        }

        $expiresAt = Time::now()->getTimestamp() + $ttl;

        try {
            return (bool) $this->redis->eval(
                self::SAVE_SCRIPT,
                1,
                $key,
                (string) $expiresAt,
                $dataType,
                (string) $value,
            );
        } catch (ServerException $e) {
            if (! self::isEvalUnavailable($e->getMessage())) {
                throw $e;
            }
        }

        // EVAL is unavailable (renamed command or ACL denial): run both commands sequentially.
        if (! $this->redis->hmset($key, $fields) instanceof Status) {
            return false;
        }

        $this->redis->expireat($key, $expiresAt);

        return true;
    }

    /**
     * Checks whether the exception only means that the EVAL command itself is not
     * available to this client, either because it was renamed or because ACL denies it.
     *
     * Keep the patterns in sync with RedisHandler::isEvalUnavailable().
     */
    private static function isEvalUnavailable(string $message): bool
    {
        return preg_match("/unknown command [`']?eval\\b/i", $message) === 1
            || preg_match("/no permissions to run the [`']eval[`'] command/i", $message) === 1;
    }

    #[Override]
    public function delete(string $key): bool
    {
        $key = static::validateKey($key);

        return $this->redis->del($key) === 1;
    }

    #[Override]
    public function deleteMatching(string $pattern): int
    {
        $matchedKeys  = [];
        $prefixLength = strlen($this->prefix);

        // Predis does not apply the client prefix to SCAN MATCH arguments.
        // Escape meta chars in the prefix
        $match = addcslashes($this->prefix, '\\*?[]') . $pattern;

        foreach (new Keyspace($this->redis, $match) as $key) {
            if ($prefixLength > 0 && ! str_starts_with($key, $this->prefix)) {
                continue;
            }

            $matchedKeys[] = $prefixLength > 0 ? substr($key, $prefixLength) : $key;
        }

        if ($matchedKeys === []) {
            return 0;
        }

        return $this->redis->del($matchedKeys);
    }

    #[Override]
    public function increment(string $key, int $offset = 1): int
    {
        $key = static::validateKey($key);

        return $this->redis->hincrby($key, '__ci_value', $offset);
    }

    #[Override]
    public function decrement(string $key, int $offset = 1): int
    {
        $key = static::validateKey($key);

        return $this->redis->hincrby($key, '__ci_value', -$offset);
    }

    #[Override]
    public function clean(): bool
    {
        return $this->redis->flushdb()->getPayload() === 'OK';
    }

    #[Override]
    public function getCacheInfo(): array
    {
        return $this->redis->info();
    }

    #[Override]
    public function getMetaData(string $key): ?array
    {
        $key = static::validateKey($key);

        $data = array_combine(['__ci_value'], $this->redis->hmget($key, ['__ci_value']));

        if (isset($data['__ci_value']) && $data['__ci_value'] !== false) {
            $time = Time::now()->getTimestamp();
            $ttl  = $this->redis->ttl($key);

            return [
                'expire' => $ttl > 0 ? $time + $ttl : null,
                'mtime'  => $time,
                'data'   => $data['__ci_value'],
            ];
        }

        return null;
    }

    #[Override]
    public function isSupported(): bool
    {
        return class_exists(Client::class);
    }

    #[Override]
    public function lockStore(): LockStoreInterface
    {
        // Predis applies the configured prefix at the client level.
        return $this->lockStore ??= new PredisLockStore($this->redis);
    }

    #[Override]
    public function ping(): bool
    {
        try {
            $result = $this->redis->ping();

            if (is_object($result)) {
                return $result->getPayload() === 'PONG';
            }

            return $result === 'PONG';
        } catch (Exception) {
            return false;
        }
    }

    #[Override]
    public function reconnect(): bool
    {
        try {
            $this->redis->disconnect();
        } catch (Exception) {
            // Connection already dead, that's fine
        }

        try {
            $this->initialize();

            return true;
        } catch (CriticalError $e) {
            log_message('error', 'Cache: Predis reconnection failed: ' . $e->getMessage());

            return false;
        }
    }
}
