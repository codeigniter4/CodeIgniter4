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

namespace CodeIgniter\Commands\Encryption;

use CodeIgniter\CLI\AbstractCommand;
use CodeIgniter\CLI\Attributes\Command;
use CodeIgniter\CLI\Input\Option;
use Config\Paths;
use Override;
use SensitiveParameter;

/**
 * Rotates the encryption key, demoting the current key to `previousKeys`.
 */
#[Command(
    name: 'key:rotate',
    description: 'Rotates the encryption key, demoting the current key to `encryption.previousKeys` in the `.env` file.',
    group: 'Encryption',
)]
class RotateKey extends AbstractCommand
{
    /**
     * @var list<string>
     */
    private const array VALID_PREFIXES = ['hex2bin', 'base64'];

    #[Override]
    protected function configure(): void
    {
        $this
            ->addOption(new Option(
                name: 'force',
                shortcut: 'f',
                description: 'Skip the key rotation confirmation.',
            ))
            ->addOption(new Option(
                name: 'length',
                description: 'The length of the random string for the new key, in bytes.',
                requiresValue: true,
                default: '32',
            ))
            ->addOption(new Option(
                name: 'prefix',
                description: 'Prefix for the new key (either hex2bin or base64).',
                requiresValue: true,
                default: 'hex2bin',
            ))
            ->addOption(new Option(
                name: 'keep',
                description: 'Maximum number of previous keys to retain. Older keys are dropped. 0 means unlimited.',
                requiresValue: true,
                default: '0',
            ));
    }

    #[Override]
    protected function interact(array &$arguments, array &$options): void
    {
        $prefix = $this->getUnboundOption('prefix', $options);

        if (is_string($prefix) && ! in_array($prefix, self::VALID_PREFIXES, true)) {
            $options['prefix'] = $this->getPrompt()->select(
                'Please provide a valid prefix to use.',
                array_combine(self::VALID_PREFIXES, self::VALID_PREFIXES),
            );
        }

        if ($this->hasUnboundOption('force', $options)) {
            return;
        }

        if (env('encryption.key', '') === '') {
            return;
        }

        if ($this->getPrompt()->ask('Rotate encryption key? The current key will be moved to `previousKeys`.', ['n', 'y']) === 'y') {
            $options['force'] = null; // simulate the presence of the --force option
        }
    }

    #[Override]
    protected function execute(array $arguments, array $options): int
    {
        $prefix = $options['prefix'];
        $output = $this->getOutput();

        if (! in_array($prefix, self::VALID_PREFIXES, true)) {
            $output->error(sprintf('Invalid prefix "%s". Use either "hex2bin" or "base64".', $prefix));

            return EXIT_ERROR;
        }

        $currentKey = env('encryption.key', '');

        if ($currentKey === '') {
            $output->error('No existing `encryption.key` to rotate. Run `spark key:generate` first.');

            return EXIT_ERROR;
        }

        if ($options['force'] === false) {
            if ($this->isInteractive()) {
                $output->write('Key rotation cancelled.', 'yellow');

                return EXIT_SUCCESS;
            }

            $output->error('Key rotation aborted: pass --force to rotate the encryption key in non-interactive mode.');

            return EXIT_ERROR;
        }

        $keep = $options['keep'];

        if (! is_string($keep) || ! ctype_digit($keep)) {
            $output->error('The --keep option must be a non-negative integer.');

            return EXIT_ERROR;
        }

        $length = $options['length'];

        if (! is_string($length) || ! ctype_digit($length) || (int) $length < 1) {
            $output->error('The --length option must be a positive integer.');

            return EXIT_ERROR;
        }

        $previousKeys = $this->mergePreviousKeys($currentKey, $this->parsePreviousKeys(), (int) $keep);

        // Write previousKeys first. If the subsequent `key:generate` call fails,
        // the worst case is a stale-but-still-decryptable `.env` (the rotated-out
        // key is preserved on disk).
        $envFile = ((new Paths())->envDirectory ?? ROOTPATH) . '.env'; // @phpstan-ignore nullCoalesce.property

        if (! is_file($envFile)) {
            $output->error(sprintf('Cannot rotate: `.env` file not found at %s.', clean_path($envFile)));

            return EXIT_ERROR;
        }

        if (! is_writable($envFile)) {
            $output->error(sprintf('Cannot rotate: `.env` file at %s is not writable.', clean_path($envFile)));

            return EXIT_ERROR;
        }

        if (! $this->writePreviousKeys($previousKeys, $envFile)) {
            // @codeCoverageIgnoreStart
            $output->error(sprintf('Failed to write `encryption.previousKeys` to %s.', clean_path($envFile)));

            return EXIT_ERROR;
            // @codeCoverageIgnoreEnd
        }

        // Clear `encryption.previousKeys` from all env sources so the DotEnv
        // reload triggered by `key:generate` picks up the new value (DotEnv's
        // `setVariable()` skips vars that are already set).
        putenv('encryption.previousKeys');
        unset($_ENV['encryption.previousKeys']);
        service('superglobals')->unsetServer('encryption.previousKeys');

        $exitCode = $this->callSilently('key:generate', options: [
            'force'  => null,
            'prefix' => $prefix,
            'length' => $length,
        ]);

        if ($exitCode !== EXIT_SUCCESS) {
            return $exitCode; // @codeCoverageIgnore
        }

        $count = count($previousKeys);

        $output->write(sprintf(
            'Encryption key rotated. %d %s retained for decryption fallback.',
            $count,
            $count === 1 ? 'previous key' : 'previous keys',
        ), 'green');
        $output->write('Re-encrypt existing data with the new key when ready.', 'yellow');

        return EXIT_SUCCESS;
    }

    /**
     * Reads the existing `encryption.previousKeys` from the environment as a
     * comma-separated list, ignoring blank entries.
     *
     * @return list<string>
     */
    private function parsePreviousKeys(): array
    {
        $raw = env('encryption.previousKeys', '');

        if (! is_string($raw) || $raw === '') {
            return [];
        }

        return array_values(array_filter(
            array_map(trim(...), explode(',', $raw)),
            static fn (string $v): bool => $v !== '',
        ));
    }

    /**
     * Prepends the rotated-out key, deduplicates while preserving newest-first order,
     * and optionally caps the list length.
     *
     * @param list<string> $existing
     *
     * @return list<string>
     */
    private function mergePreviousKeys(#[SensitiveParameter] string $currentKey, #[SensitiveParameter] array $existing, int $keep): array
    {
        $merged = [$currentKey, ...$existing];
        $seen   = [];
        $result = [];

        foreach ($merged as $key) {
            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $result[]   = $key;
        }

        if ($keep > 0) {
            return array_slice($result, 0, $keep);
        }

        return $result;
    }

    /**
     * Replaces or inserts the `encryption.previousKeys` line in the `.env` file.
     * The caller is responsible for ensuring `$envFile` exists and is writable;
     * `key:generate` handles the `encryption.key` line.
     *
     * @param list<string> $previousKeys
     */
    private function writePreviousKeys(#[SensitiveParameter] array $previousKeys, string $envFile): bool
    {
        $contents = (string) file_get_contents($envFile);
        $value    = implode(',', $previousKeys);

        // Match an actual setting line, not a substring buried in a comment. The optional
        // `export` prefix mirrors what DotEnv accepts.
        $previousKeysPattern = '/^(\h*(?:export\h+)?encryption\.previousKeys\h*=\h*)[^\r\n]*$/m';

        if (preg_match($previousKeysPattern, $contents) === 1) {
            $contents = (string) preg_replace($previousKeysPattern, '$1' . $value, $contents, 1);

            return file_put_contents($envFile, $contents) !== false;
        }

        // Insert right after the `encryption.key` line so the two stay grouped.
        $injected = (string) preg_replace(
            '/^(\h*(?:export\h+)?encryption\.key\h*=\h*[^\r\n]*)$/m',
            "$1\nencryption.previousKeys = {$value}",
            $contents,
            1,
        );

        if ($injected === $contents) {
            // Fallback: append to the end. Reachable only when `encryption.key`
            // is set via a non-`.env` source (e.g., server config / `putenv()`),
            // so the regex cannot find it as a line in the file.
            $injected = $contents . "\nencryption.previousKeys = {$value}"; // @codeCoverageIgnore
        }

        return file_put_contents($envFile, $injected) !== false;
    }
}
