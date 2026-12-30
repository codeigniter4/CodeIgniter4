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
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\Mock\MockFileLogger;
use CodeIgniter\Test\Mock\MockLogger as LoggerConfig;
use org\bovigo\vfs\vfsStream;
use Override;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\Log\Handlers\TestHandler;

/**
 * @internal
 */
#[Group('Others')]
final class FileHandlerTest extends CIUnitTestCase
{
    private string $start;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $root        = vfsStream::setup('root');
        $this->start = $root->url() . '/';
    }

    #[Override]
    protected function tearDown(): void
    {
        Time::setTestNow();
        parent::tearDown();
    }

    public function testHandleUsesTestNowForFileNameAndTimestamp(): void
    {
        Time::setTestNow('2001-02-03 04:05:06.789012');

        $config                                       = new LoggerConfig();
        $config->handlers[TestHandler::class]['path'] = $this->start;
        $logger                                       = new MockFileLogger($config->handlers[TestHandler::class]);

        $logger->setDateFormat('Y-m-d H:i:s.u');
        $logger->handle('warning', 'Test message');

        $this->assertSame(sprintf('%slog-2001-02-03.log', $this->start), $logger->destination);
        $this->assertSame(
            "WARNING - 2001-02-03 04:05:06.789012 --> Test message\n",
            file_get_contents($logger->destination),
        );
    }

    public function testHandle(): void
    {
        $config = new LoggerConfig();

        $config->handlers[TestHandler::class]['handles'] = ['critical'];

        $logger = new MockFileLogger($config->handlers[TestHandler::class]);
        $logger->setDateFormat('Y-m-d H:i:s:u');
        $this->assertTrue($logger->handle('warning', 'This is a test log'));
    }

    public function testBasicHandle(): void
    {
        $config                                          = new LoggerConfig();
        $config->handlers[TestHandler::class]['path']    = $this->start . 'charlie/';
        $config->handlers[TestHandler::class]['handles'] = ['critical'];

        $logger = new MockFileLogger($config->handlers[TestHandler::class]);
        $logger->setDateFormat('Y-m-d H:i:s:u');
        $expected = sprintf('log-%s.log', Time::now()->format('Y-m-d'));
        vfsStream::newFile($expected)->at(vfsStream::setup('root/charlie'))->withContent('This is a test log');
        $this->assertTrue($logger->handle('warning', 'This is a test log'));
    }

    public function testHandleCreateFile(): void
    {
        $config                                       = new LoggerConfig();
        $config->handlers[TestHandler::class]['path'] = $this->start;
        $logger                                       = new MockFileLogger($config->handlers[TestHandler::class]);

        $logger->setDateFormat('Y-m-d H:i:s:u');
        $expected = sprintf('log-%s.log', Time::now()->format('Y-m-d'));
        vfsStream::newFile($expected)->at(vfsStream::setup('root'))->withContent('This is a test log');
        $logger->handle('warning', 'This is a test log');

        $fp   = fopen($config->handlers[TestHandler::class]['path'] . $expected, 'rb');
        $line = fgets($fp);
        fclose($fp);

        // did the log file get created?
        $expectedResult = 'This is a test log';
        $this->assertStringContainsString($expectedResult, (string) $line);
    }

    public function testHandleAppendsContextAsJson(): void
    {
        $config                                       = new LoggerConfig();
        $config->handlers[TestHandler::class]['path'] = $this->start;
        $logger                                       = new MockFileLogger($config->handlers[TestHandler::class]);

        $logger->setDateFormat('Y-m-d');
        $expected = 'log-' . date('Y-m-d') . '.log';
        vfsStream::newFile($expected)->at(vfsStream::setup('root'))->withContent('');
        $logger->handle('debug', 'Test message', [HandlerInterface::GLOBAL_CONTEXT_KEY => ['foo' => 'bar']]);

        $fp   = fopen($config->handlers[TestHandler::class]['path'] . $expected, 'rb');
        $line = fgets($fp);
        fclose($fp);

        $this->assertStringContainsString('Test message {"_ci_context":{"foo":"bar"}}', (string) $line);
    }

    public function testHandleDateTimeCorrectly(): void
    {
        $config                                       = new LoggerConfig();
        $config->handlers[TestHandler::class]['path'] = $this->start;
        $logger                                       = new MockFileLogger($config->handlers[TestHandler::class]);

        $logger->setDateFormat('Y-m-d');
        $expected = sprintf('log-%s.log', Time::now()->format('Y-m-d'));
        vfsStream::newFile($expected)->at(vfsStream::setup('root'))->withContent('Test message');
        $logger->handle('debug', 'Test message');
        $fp   = fopen($config->handlers[TestHandler::class]['path'] . $expected, 'rb');
        $line = fgets($fp); // and get the second line
        fclose($fp);

        $expectedResult = 'Test message';
        $this->assertStringContainsString($expectedResult, (string) $line);
    }

    public function testHandleReturnsFalseOnFailedWriteByDefault(): void
    {
        $logger = new FileHandler(['path' => $this->start . 'missing/']);

        $this->assertFalse($logger->handle('warning', 'This is a test log'));
    }

    public function testHandleReturnsFalseOnFailedWriteWhenStopChainOnFailureIsEnabled(): void
    {
        $logger = new FileHandler(['path' => $this->start . 'missing/', 'stopChainOnFailure' => true]);

        $this->assertFalse($logger->handle('warning', 'This is a test log'));
    }

    public function testHandleReturnsTrueOnFailedWriteWhenStopChainOnFailureIsDisabled(): void
    {
        $logger = new FileHandler(['path' => $this->start . 'missing/', 'stopChainOnFailure' => false]);

        $this->assertTrue($logger->handle('warning', 'This is a test log'));
        $this->assertDirectoryDoesNotExist($this->start . 'missing/');
    }

    public function testHandleReturnsTrueOnSuccessfulWriteWhenStopChainOnFailureIsDisabled(): void
    {
        $logger = new FileHandler(['path' => $this->start, 'stopChainOnFailure' => false]);

        $this->assertTrue($logger->handle('warning', 'This is a test log'));
        $this->assertFileExists($this->start . 'log-' . date('Y-m-d') . '.log');
    }
}
