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

use PhpCsFixer\Config\RuleCustomisationPolicyInterface;
use SplFileInfo;

/**
 * Rule customisation policy for CodeIgniter coding standard.
 *
 * @internal
 */
final class CodeIgniterRuleCustomisationPolicy implements RuleCustomisationPolicyInterface
{
    public function getPolicyVersionForCache(): string
    {
        return hash_file('sha256', __FILE__);
    }

    public function getRuleCustomisers(): array
    {
        return [
            'native_function_casing' => fn (SplFileInfo $file): bool => ! $this->endsWith(
                $file,
                '/tests/system/Database/Live/PreparedQueryTest.php',
            ),
            'native_function_invocation' => fn (SplFileInfo $file): bool => ! $this->endsWith(
                $file,
                '/tests/system/Security/CheckPhpIniTest.php',
                '/tests/system/Session/Handlers/BaseHandlerTest.php',
            ),
            'ordered_imports' => fn (SplFileInfo $file): bool => ! $this->endsWith(
                $file,
                '/tests/_support/Commands/Legacy/Foobar.php',
            ),
            'self_accessor' => fn (SplFileInfo $file): bool => ! $this->endsWith(
                $file,
                '/system/Database/MySQLi/PreparedQuery.php',
                '/system/Database/OCI8/PreparedQuery.php',
                '/system/Database/Postgre/PreparedQuery.php',
                '/system/Database/SQLSRV/PreparedQuery.php',
                '/system/Database/SQLite3/PreparedQuery.php',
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
