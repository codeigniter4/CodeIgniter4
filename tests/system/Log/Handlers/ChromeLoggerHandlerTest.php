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

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\Mock\MockLogger as LoggerConfig;
use CodeIgniter\Test\Mock\MockResponse;
use Config\Services;
use PHPUnit\Framework\Attributes\Group;
use stdClass;

/**
 * @internal
 */
#[Group('Others')]
final class ChromeLoggerHandlerTest extends CIUnitTestCase
{
    public function testCanHandleLogLevel(): void
    {
        $config = new LoggerConfig();

        $config->handlers['CodeIgniter\Log\Handlers\TestHandler']['handles'] = ['critical'];

        $logger = new ChromeLoggerHandler($config->handlers['CodeIgniter\Log\Handlers\TestHandler']);
        $this->assertFalse($logger->canHandle('foo'));
    }

    public function testHandle(): void
    {
        $config = new LoggerConfig();

        $config->handlers['CodeIgniter\Log\Handlers\TestHandler']['handles'] = ['critical'];

        $logger = new ChromeLoggerHandler($config->handlers['CodeIgniter\Log\Handlers\TestHandler']);
        $this->assertTrue($logger->handle('warning', 'This a log test'));
    }

    public function testSendLogs(): void
    {
        $config = new LoggerConfig();

        $config->handlers['CodeIgniter\Log\Handlers\TestHandler']['handles'] = ['critical'];

        $logger = new ChromeLoggerHandler($config->handlers['CodeIgniter\Log\Handlers\TestHandler']);
        $logger->sendLogs();

        $response = service('response', null, true);

        $this->assertTrue($response->hasHeader('X-ChromeLogger-Data'));
    }

    public function testSetDateFormat(): void
    {
        $config = new LoggerConfig();

        $config->handlers['CodeIgniter\Log\Handlers\TestHandler']['handles'] = ['critical'];

        $logger = new ChromeLoggerHandler($config->handlers['CodeIgniter\Log\Handlers\TestHandler']);

        $result = $logger->setDateFormat('F j, Y');

        $this->assertSame('F j, Y', $this->getPrivateProperty($result, 'dateFormat'));
        $this->assertSame('F j, Y', $this->getPrivateProperty($logger, 'dateFormat'));
    }

    public function testHandleIncludesContextInRow(): void
    {
        Services::injectMock('response', new MockResponse());
        $response = service('response');

        $config                                                              = new LoggerConfig();
        $config->handlers['CodeIgniter\Log\Handlers\TestHandler']['handles'] = ['debug'];

        $logger = new ChromeLoggerHandler($config->handlers['CodeIgniter\Log\Handlers\TestHandler']);
        $logger->handle('debug', 'Test message', [HandlerInterface::GLOBAL_CONTEXT_KEY => ['foo' => 'bar']]);

        $this->assertTrue($response->hasHeader('X-ChromeLogger-Data'));

        $decoded = json_decode(base64_decode($response->getHeaderLine('X-ChromeLogger-Data'), true), true);
        $logArgs = $decoded['rows'][0][0];

        $this->assertArrayHasKey(0, $logArgs, 'Existing keys are: ' . implode(', ', array_keys($logArgs)));
        $this->assertSame('Test message', $logArgs[0]);
        $this->assertArrayHasKey(1, $logArgs, 'Existing keys are: ' . implode(', ', array_keys($logArgs)));
        $this->assertSame([HandlerInterface::GLOBAL_CONTEXT_KEY => ['foo' => 'bar']], $logArgs[1]);
    }

    public function testChromeLoggerHeaderSent(): void
    {
        Services::injectMock('response', new MockResponse());
        $response = service('response');

        $config = new LoggerConfig();

        $config->handlers['CodeIgniter\Log\Handlers\TestHandler']['handles'] = ['critical'];

        $logger = new ChromeLoggerHandler($config->handlers['CodeIgniter\Log\Handlers\TestHandler']);

        $data              = new stdClass();
        $data->code        = 123;
        $data->explanation = "That's no moon, it's a pumpkin";
        $logger->setDateFormat('F j, Y');

        $logger->handle('warning', $data);

        $this->assertTrue($response->hasHeader('x-chromelogger-data'));
    }
}
