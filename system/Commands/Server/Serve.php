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

namespace CodeIgniter\Commands\Server;

use CodeIgniter\CLI\AbstractCommand;
use CodeIgniter\CLI\Attributes\Command;
use CodeIgniter\CLI\Input\Option;
use Override;

/**
 * Launches the CodeIgniter PHP-Development Server.
 *
 * @codeCoverageIgnore
 */
#[Command(name: 'serve', description: 'Launches the CodeIgniter PHP-Development Server.', group: 'CodeIgniter')]
class Serve extends AbstractCommand
{
    /**
     * The number of times to retry if the port is already in use.
     */
    private const int RETRIES = 10;

    #[Override]
    protected function configure(): void
    {
        $this
            ->addOption(new Option(name: 'php', description: 'The PHP binary to use.', requiresValue: true, default: PHP_BINARY))
            ->addOption(new Option(name: 'host', description: 'The host to serve on.', requiresValue: true, default: 'localhost'))
            ->addOption(new Option(name: 'port', description: 'The port to serve on.', requiresValue: true, default: '8080'));
    }

    #[Override]
    protected function execute(array $arguments, array $options): int
    {
        $basePort = (int) $options['port'];
        $status   = EXIT_SUCCESS;
        $output   = $this->getOutput();

        for ($offset = 0; $offset <= self::RETRIES; $offset++) {
            $port = $basePort + $offset;

            $output->write(sprintf('CodeIgniter development server started on http://%s:%s', $options['host'], $port), 'green');
            $output->write('Press Control-C to stop.');
            $output->newLine();

            passthru(
                $this->buildServeCommand($options['php'], $options['host'], $port, FCPATH, SYSTEMPATH . 'rewrite.php'),
                $status,
            );

            if ($status === EXIT_SUCCESS) {
                return $status;
            }

            $output->newLine();
        }

        return $status;
    }

    /**
     * Builds the shell command passed to PHP's built-in webserver, escaping
     * every user-influenced argument so it cannot be interpreted by /bin/sh.
     */
    protected function buildServeCommand(string $php, string $host, int $port, string $docroot, string $rewrite): string
    {
        return sprintf(
            '%s -S %s -t %s %s',
            escapeshellarg($php),
            escapeshellarg($host . ':' . $port),
            escapeshellarg($docroot),
            escapeshellarg($rewrite),
        );
    }
}
