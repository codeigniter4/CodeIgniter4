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

namespace Utils\PhpCsFixer;

use Override;
use PhpCsFixer\Config\RuleCustomisationPolicyInterface;
use SplFileInfo;

/**
 * Rule customisation policy for CodeIgniter coding standard.
 *
 * @internal
 */
final readonly class CodeIgniterRuleCustomisationPolicy implements RuleCustomisationPolicyInterface
{
    public function __construct(private bool $forTests = true)
    {
    }

    #[Override]
    public function getPolicyVersionForCache(): string
    {
        return hash_file('sha256', __FILE__) . ($this->forTests ? '-tests' : '-source');
    }

    #[Override]
    public function getRuleCustomisers(): array
    {
        // SQLSRV declares its type functions in uppercase, but get_defined_functions() lists them in lowercase.
        if (! $this->forTests) {
            return [
                'native_function_casing' => fn (SplFileInfo $file): bool => ! $this->endsWith(
                    $file,
                    '/system/Database/SQLSRV/PreparedQuery.php',
                ),
            ];
        }

        return [
            'native_function_casing' => fn (SplFileInfo $file): bool => ! $this->endsWith(
                $file,
                '/tests/system/Database/Live/PreparedQueryTest.php',
                '/tests/system/Database/SQLSRV/BinaryPreparedQueryTest.php',
            ),
            'native_function_invocation' => fn (SplFileInfo $file): bool => ! $this->endsWith(
                $file,
                '/tests/system/Database/OCI8/BinaryPreparedQueryTest.php',
                '/tests/system/Database/SQLSRV/BinaryPreparedQueryTest.php',
                '/tests/system/Security/CheckPhpIniTest.php',
                '/tests/system/Session/Handlers/BaseHandlerTest.php',
            ),
            'ordered_imports' => fn (SplFileInfo $file): bool => ! $this->endsWith(
                $file,
                '/tests/_support/Commands/Legacy/Foobar.php',
            ),
        ];
    }

    /**
     * Whether the normalised path of the file ends with any of the suffixes.
     */
    private function endsWith(SplFileInfo $file, string ...$suffixes): bool
    {
        $path = str_replace('\\', '/', $file->getPathname());

        foreach ($suffixes as $suffix) {
            if (str_ends_with($path, $suffix)) {
                return true;
            }
        }

        return false;
    }
}
