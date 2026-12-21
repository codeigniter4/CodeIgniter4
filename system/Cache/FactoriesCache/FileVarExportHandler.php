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

namespace CodeIgniter\Cache\FactoriesCache;

final readonly class FileVarExportHandler
{
    private string $path;

    /**
     * @param string|null $path The directory where the cache files are stored.
     *                          Defaults to the "writable/cache" directory.
     */
    public function __construct(?string $path = null)
    {
        $this->path = rtrim($path ?? WRITEPATH . 'cache', '/');
    }

    public function save(string $key, mixed $val): void
    {
        $val = var_export($val, true);

        // Two processes may try to create the directory at the same time.
        // is_dir() confirms it exists, so suppressing the warning is safe.
        if (! is_dir($this->path) && ! @mkdir($this->path, 0755, true) && ! is_dir($this->path)) {
            log_message('error', 'FactoriesCache: cannot create cache directory: ' . $this->path);

            return;
        }

        // Write to temp file first to ensure atomicity
        $tmp = $this->path . "/{$key}." . uniqid('', true) . '.tmp';
        if (file_put_contents($tmp, '<?php return ' . $val . ';', LOCK_EX) === false) {
            log_message('warning', 'FactoriesCache: failed to write temp file for key: ' . $key);

            return;
        }

        @chmod($tmp, 0644);

        // Another process may have wiped the directory. Clean up on failure.
        if (! @rename($tmp, $this->path . "/{$key}")) {
            log_message('warning', 'FactoriesCache: failed to commit cache file for key: ' . $key);

            @unlink($tmp);

            return;
        }

        // The file is read back with `include`, so OPcache may hold a compiled
        // copy of the previous version. With `opcache.validate_timestamps=0`
        // that copy is never refreshed, and every later get() returns stale data.
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($this->path . "/{$key}", true);
        }
    }

    public function delete(string $key): void
    {
        $file = $this->path . "/{$key}";

        @unlink($file);

        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($file, true);
        }
    }

    public function get(string $key): mixed
    {
        return @include $this->path . "/{$key}";
    }
}
