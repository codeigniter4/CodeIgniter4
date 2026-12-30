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

namespace CodeIgniter\Test;

use CodeIgniter\CLI\CLI;
use CodeIgniter\Events\Events;
use CodeIgniter\Exceptions\RuntimeException;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\Test\TestForReflectionHelper;

/**
 * @internal
 */
#[Group('Others')]
final class TestCaseTest extends CIUnitTestCase
{
    use StreamFilterTrait;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        CLI::resetLastWrite();
    }

    public function testSetUpClearsEarlierLogRecords(): void
    {
        log_message('error', 'A record of an earlier test.');

        $this->getPrivateMethodInvoker($this->createTestCase(), 'setUp')();

        $this->assertFalse(TestLogger::didLog('error', 'A record of an earlier test.'));
    }

    public function testSetUpClearsEarlierEventRecords(): void
    {
        Events::on('earlier', static fn (): bool => true);
        Events::trigger('earlier');
        Events::removeAllListeners('earlier');

        $this->getPrivateMethodInvoker($this->createTestCase(), 'setUp')();

        $this->assertSame([], Events::getPerformanceLogs());
    }

    #[DataProvider('provideTearDownRestoresEventSimulation')]
    public function testTearDownRestoresEventSimulation(bool $simulate): void
    {
        $testCase = $this->createTestCase();
        Events::simulate($simulate);
        $this->getPrivateMethodInvoker($testCase, 'setUp')();

        Events::simulate(! $simulate);
        $this->getPrivateMethodInvoker($testCase, 'tearDown')();

        $this->assertSame($simulate, $this->getPrivateProperty(Events::class, 'simulate'));
        Events::simulate(false);
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function provideTearDownRestoresEventSimulation(): iterable
    {
        yield 'turned on during the test' => [false];

        yield 'turned on before the test' => [true];
    }

    public function testTearDownRestoresEventSimulationWhenATeardownMethodThrows(): void
    {
        $testCase = new class ('probe') extends CIUnitTestCase {
            protected $tearDownMethods = ['failTearDown'];

            protected function failTearDown(): never
            {
                throw new RuntimeException('Teardown failed.');
            }
        };
        $this->getPrivateMethodInvoker($testCase, 'setUp')();
        Events::simulate(true);

        try {
            $this->getPrivateMethodInvoker($testCase, 'tearDown')();
            $thrown = false;
        } catch (RuntimeException) {
            $thrown = true;
        }

        $this->assertTrue($thrown);
        $this->assertFalse($this->getPrivateProperty(Events::class, 'simulate'));
    }

    private function createTestCase(): CIUnitTestCase
    {
        return new class ('probe') extends CIUnitTestCase {};
    }

    public function testGetPrivatePropertyWithObject(): void
    {
        $obj    = new TestForReflectionHelper();
        $actual = $this->getPrivateProperty($obj, 'private');
        $this->assertSame('secret', $actual);
    }

    public function testLogging(): void
    {
        log_message('error', 'Some variable did not contain a value.');
        $this->assertLogged('error', 'Some variable did not contain a value.');
    }

    public function testAssertLogContains(): void
    {
        log_message('error', 'Some variable did not contain a value.');
        $this->assertLogContains('error', 'variable did not');
    }

    public function testEventTriggering(): void
    {
        $result = '';

        Events::on('foo', static function ($arg) use (&$result): void {
            $result = $arg;
        });

        Events::trigger('foo', 'bar');

        $this->assertEventTriggered('foo');
        $this->assertSame('bar', $result);
    }

    public function testEventTriggeringIgnoresCase(): void
    {
        $listener = static function (): void {};

        Events::on('mixedCaseEvent', $listener);
        Events::trigger('mixedCaseEvent');
        Events::removeListener('mixedCaseEvent', $listener);

        $this->assertEventTriggered('mixedCaseEvent');
        $this->assertEventTriggered('mixedcaseevent');
    }

    public function testStreamFilter(): void
    {
        CLI::write('first.');
        $expected = PHP_EOL . 'first.' . PHP_EOL;
        $this->assertSame($expected, $this->getStreamFilterBuffer());
    }

    public function testCloseEnough(): void
    {
        $this->assertCloseEnough(1, 1);
        $this->assertCloseEnough(1, 0);
        $this->assertCloseEnough(1, 2);
    }

    public function testCloseEnoughString(): void
    {
        $this->assertCloseEnoughString(strtotime('10:00:00'), strtotime('09:59:59'));
        $this->assertCloseEnoughString(strtotime('10:00:00'), strtotime('10:00:00'));
        $this->assertCloseEnoughString(strtotime('10:00:00'), strtotime('10:00:01'));
    }

    public function testCloseEnoughStringBadLength(): void
    {
        $result = $this->assertCloseEnoughString('apples & oranges', 'apples');
        $this->assertFalse($result, 'Different string lengths should have returned false');
    }

    public function testAssertSameSqlIgnoresNewlinesInActualSql(): void
    {
        $expected = 'SELECT * FROM "jobs" WHERE "id" = 1';
        $actual   = <<<'SQL'
            SELECT * FROM "jobs"
            WHERE "id" = 1
            SQL;

        $this->assertSameSql($expected, $actual);
    }

    public function testAssertSameSqlIgnoresCrLfInActualSql(): void
    {
        $expected = 'SELECT * FROM "jobs" WHERE "id" = 1';
        $actual   = "SELECT * FROM \"jobs\"\r\nWHERE \"id\" = 1";

        $this->assertSameSql($expected, $actual);
    }

    public function testTearDownResetsIsWindowsMock(): void
    {
        $testCase = new class ('test') extends CIUnitTestCase {
            protected $tearDownMethods = ['customTearDown'];

            protected function customTearDown(): void
            {
                // Intentionally empty: invoked dynamically via $tearDownMethods.
            }

            public function triggerTearDown(): void
            {
                $this->tearDown();
            }
        };

        $default = DIRECTORY_SEPARATOR === '\\';

        is_windows(! $default);
        $this->assertSame(! $default, is_windows());

        $testCase->triggerTearDown();

        $this->assertSame($default, is_windows());
    }
}
