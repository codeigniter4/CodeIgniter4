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

namespace CodeIgniter\AutoReview;

use FilesystemIterator;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * @internal
 */
#[CoversNothing]
#[Group('AutoReview')]
final class CreateNewChangelogTest extends TestCase
{
    private string $currentVersion;
    private string $project;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        exec('git describe --tags --abbrev=0 2>&1', $output, $exitCode);

        if ($exitCode !== 0) {
            $this->markTestSkipped(sprintf(
                "Unable to get the latest git tag.\nOutput: %s",
                implode("\n", $output),
            ));
        }

        // Current tag should already have the next patch docs done, so for testing purposes,
        // we will treat the next patch version as the current version.
        $this->currentVersion = $this->incrementVersion(trim($output[0], 'v'));

        // The script rewrites system/CodeIgniter.php, which the components tested in parallel
        // with this one load, so run it on a copy of the files it uses.
        $this->project = sys_get_temp_dir() . '/ci4-new-changelog-' . bin2hex(random_bytes(4));

        mkdir($this->project . '/admin', 0777, true);
        mkdir($this->project . '/system');

        foreach ([
            'admin/create-new-changelog.php',
            'admin/next-changelog-minor.md',
            'admin/next-changelog-patch.md',
            'admin/next-upgrading-guide.md',
            'admin/update-docs-nav.php',
            'system/CodeIgniter.php',
        ] as $file) {
            copy(ROOTPATH . $file, $this->project . '/' . $file);
        }

        $this->copyDirectory(ROOTPATH . 'docs', $this->project . '/docs');
    }

    #[Override]
    protected function tearDown(): void
    {
        if (isset($this->project)) {
            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($this->project, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST,
            );

            foreach ($files as $file) {
                $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
            }

            rmdir($this->project);
        }

        parent::tearDown();
    }

    #[DataProvider('provideCreateNewChangelog')]
    public function testCreateNewChangelog(string $mode): void
    {
        $currentVersion     = $this->currentVersion;
        $newVersion         = $this->incrementVersion($currentVersion, $mode);
        $versionWithoutDots = str_replace('.', '', $newVersion);
        $changelogPath      = "{$this->project}/docs/changelogs/v{$newVersion}.md";
        $upgradePath        = "{$this->project}/docs/installation/upgrade_{$versionWithoutDots}.md";
        $original           = $this->getContents(ROOTPATH . 'system/CodeIgniter.php');

        exec(
            sprintf(
                'php %s %s %s --dry-run 2>&1',
                escapeshellarg($this->project . '/admin/create-new-changelog.php'),
                $currentVersion,
                $newVersion,
            ),
            $output,
            $exitCode,
        );

        $this->assertSame(0, $exitCode, "Script exited with code {$exitCode}. Output: " . implode("\n", $output));

        $this->assertStringContainsString(
            "public const CI_VERSION = '{$newVersion}-dev';",
            $this->getContents($this->project . '/system/CodeIgniter.php'),
        );

        $this->assertFileExists($changelogPath);
        $this->assertStringContainsString(
            "# Version {$newVersion}\n",
            $this->getContents($changelogPath),
        );
        $this->assertStringContainsString(
            "**{$newVersion} release of CodeIgniter4**",
            $this->getContents($changelogPath),
        );
        $this->assertStringContainsString(
            "- [Version {$newVersion}](v{$newVersion}.md)",
            $this->getContents($this->project . '/docs/changelogs/index.md'),
        );
        $this->assertStringContainsString(
            "changelogs/v{$newVersion}.md",
            $this->getContents($this->project . '/docs/.nav.yml'),
        );

        $this->assertFileExists($upgradePath);
        $this->assertStringContainsString(
            "# Upgrading from {$currentVersion} to {$newVersion}\n",
            $this->getContents($upgradePath),
        );
        $this->assertStringContainsString(
            "(upgrade_{$versionWithoutDots}.md)",
            $this->getContents($this->project . '/docs/installation/upgrading.md'),
        );
        $this->assertStringContainsString(
            "installation/upgrade_{$versionWithoutDots}.md",
            $this->getContents($this->project . '/docs/.nav.yml'),
        );
        $this->assertStringEqualsFile(ROOTPATH . 'system/CodeIgniter.php', $original);
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function provideCreateNewChangelog(): iterable
    {
        yield 'patch update' => ['patch'];

        yield 'minor update' => ['minor'];

        yield 'major update' => ['major'];
    }

    private function incrementVersion(string $version, string $mode = 'patch'): string
    {
        $parts = explode('.', $version);

        return match ($mode) {
            'major' => sprintf('%d.0.0', ++$parts[0]),
            'minor' => sprintf('%d.%d.0', $parts[0], ++$parts[1]),
            'patch' => sprintf('%d.%d.%d', $parts[0], $parts[1], ++$parts[2]),
            default => $this->fail('Invalid version increment mode. Use "major", "minor", or "patch".'),
        };
    }

    private function copyDirectory(string $source, string $target): void
    {
        mkdir($target);

        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST,
        );

        foreach ($files as $file) {
            $path = $target . '/' . $files->getSubPathname();

            $file->isDir() ? mkdir($path) : copy($file->getPathname(), $path);
        }
    }

    private function getContents(string $path): string
    {
        $contents = @file_get_contents($path);

        if ($contents === false) {
            $this->fail("Failed to read file contents from {$path}.");
        }

        return $contents;
    }
}
