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

namespace CodeIgniter\Log\Handlers;

use CodeIgniter\I18n\Time;
use Exception;
use Override;

/**
 * Log error messages to file system
 *
 * @see FileHandlerTest
 */
class FileHandler extends BaseHandler
{
    /**
     * Folder to hold logs
     *
     * @var string
     */
    protected $path;

    /**
     * Extension to use for log files
     *
     * @var string
     */
    protected $fileExtension;

    /**
     * Permissions for new log files
     *
     * @var int
     */
    protected $filePermissions;

    /**
     * @param array{handles?: list<string>, stopChainOnFailure?: bool, path?: string, fileExtension?: string, filePermissions?: int} $config
     */
    public function __construct(array $config = [])
    {
        parent::__construct($config);

        $defaults = ['path' => WRITEPATH . 'logs/', 'fileExtension' => 'log', 'filePermissions' => 0644];
        $config   = [...$defaults, ...$config];

        $this->path = $config['path'] === '' ? $defaults['path'] : $config['path'];

        $this->fileExtension = $config['fileExtension'] === ''
            ? $defaults['fileExtension']
            : ltrim($config['fileExtension'], '.');

        $this->filePermissions = $config['filePermissions'];
    }

    /**
     * Handles logging the message.
     * If the handler returns false, then execution of handlers
     * will stop. Any handlers that have not run, yet, will not
     * be run.
     *
     * A failed write returns false only when `stopChainOnFailure`
     * is enabled, which is the default.
     *
     * @param string               $level
     * @param string               $message
     * @param array<string, mixed> $context
     *
     * @throws Exception
     */
    #[Override]
    public function handle($level, $message, array $context = []): bool
    {
        $now      = Time::now();
        $filepath = sprintf('%slog-%s.%s', $this->path, $now->format('Y-m-d'), $this->fileExtension);

        $msg = '';

        $newfile = false;
        if (! is_file($filepath)) {
            $newfile = true;

            // Only add protection to php files
            if ($this->fileExtension === 'php') {
                $msg .= "<?php defined('SYSTEMPATH') || exit('No direct script access allowed'); ?>\n\n";
            }
        }

        if (! $fp = @fopen($filepath, 'ab')) {
            return ! $this->stopChainOnFailure;
        }

        if ($context !== []) {
            $message .= ' ' . $this->encodeContext($context);
        }

        $msg .= sprintf("%s - %s --> %s\n", strtoupper($level), $now->format($this->dateFormat), $message);

        flock($fp, LOCK_EX);

        $result = null;

        for ($written = 0, $length = strlen($msg); $written < $length; $written += $result) {
            if (($result = fwrite($fp, substr($msg, $written))) === false) {
                // if we get this far, we'll never see this during unit testing
                break; // @codeCoverageIgnore
            }
        }

        flock($fp, LOCK_UN);
        fclose($fp);

        if ($newfile) {
            // The log entry is already persisted - permission changes are best-effort.
            @chmod($filepath, $this->filePermissions);
        }

        return is_int($result) || ! $this->stopChainOnFailure;
    }
}
