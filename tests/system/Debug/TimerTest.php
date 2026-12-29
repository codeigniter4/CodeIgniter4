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

namespace CodeIgniter\Debug;

use ArgumentCountError;
use CodeIgniter\Exceptions\RuntimeException;
use CodeIgniter\Test\CIUnitTestCase;
use Nexus\PHPUnit\Tachycardia\Attribute\TimeLimit;
use PHPUnit\Framework\Attributes\Group;

/**
 * @internal
 */
#[Group('Others')]
final class TimerTest extends CIUnitTestCase
{
    /**
     * We do most of our tests in this one method. While I usually frown
     * on this, it's handy here so that we don't stall the tests any
     * longer then needed.
     */
    #[TimeLimit(1.5)]
    public function testStoresTimers(): void
    {
        $timer = new Timer();

        $timer->start('test1');
        sleep(1);
        $timer->stop('test1');

        $timers = $timer->getTimers();

        $this->assertCount(1, $timers, 'No timers were stored.');
        $this->assertArrayHasKey('test1', $timers, 'No "test1" array found.');
        $this->assertArrayHasKey('start', $timers['test1'], 'No "start" value found.');
        $this->assertArrayHasKey('end', $timers['test1'], 'No "end" value found.');

        // Since the timer has been stopped - it will have a value. In this
        // case it should be over 1 second.
        $this->assertArrayHasKey('duration', $timers['test1'], 'No duration was calculated.');
        $this->assertGreaterThanOrEqual(1.0, $timers['test1']['duration']);
    }

    #[TimeLimit(1.5)]
    public function testAutoCalcsTimerEnd(): void
    {
        $timer = new Timer();

        $timer->start('test1');
        sleep(1);

        $timers = $timer->getTimers();

        $this->assertArrayHasKey('duration', $timers['test1'], 'No duration was calculated.');
        $this->assertGreaterThanOrEqual(1.0, $timers['test1']['duration']);
    }

    #[TimeLimit(1.5)]
    public function testElapsedTimeGivesSameResultAsTimersArray(): void
    {
        $timer = new Timer();

        $timer->start('test1');
        sleep(1);
        $timer->stop('test1');

        $timers = $timer->getTimers();

        $expected = $timers['test1']['duration'];

        $this->assertSame($expected, $timer->getElapsedTime('test1'));
    }

    public function testStartWithZeroTime(): void
    {
        $timer = new Timer();
        $timer->start('test1', 0.0);

        $timers = $timer->getTimers();

        $this->assertEqualsWithDelta(0.0, $timers['test1']['start'], PHP_FLOAT_EPSILON);
    }

    public function testGetTimersLongDurationDoesNotTruncateAtThousandsSeparator(): void
    {
        $timer = new Timer();
        $timer->start('long', microtime(true) - 1234.5678);
        $timer->stop('long');

        $timers = $timer->getTimers();

        $this->assertEqualsWithDelta(1234.5678, $timers['long']['duration'], 1.0);
        $this->assertSame($timer->getElapsedTime('long'), $timers['long']['duration']);

        $timers2 = $timer->getTimers(2);
        $this->assertGreaterThanOrEqual(1000.0, $timers2['long']['duration']);
        $this->assertSame($timer->getElapsedTime('long', 2), $timers2['long']['duration']);

        $timers0 = $timer->getTimers(0);
        $this->assertGreaterThanOrEqual(1000.0, $timers0['long']['duration']);
        $this->assertSame($timer->getElapsedTime('long', 0), $timers0['long']['duration']);
    }

    public function testGetTimersRunningLongDuration(): void
    {
        $timer = new Timer();
        $timer->start('running', microtime(true) - 6600.0);

        $timers = $timer->getTimers();

        $this->assertEqualsWithDelta(6600.0, $timers['running']['duration'], 1.0);
    }

    public function testGetTimersNegativeLongDuration(): void
    {
        $timer = new Timer();
        $timer->start('future', microtime(true) + 1234.5678);
        $timer->stop('future');

        $timers = $timer->getTimers();

        $this->assertEqualsWithDelta(-1234.5678, $timers['future']['duration'], 1.0);
        $this->assertSame($timer->getElapsedTime('future'), $timers['future']['duration']);
    }

    public function testThrowsExceptionStoppingNonTimer(): void
    {
        $this->expectException('RunTimeException');

        $timer = new Timer();

        $timer->stop('test1');
    }

    /**
     * This test might fail if your timezone has Daylight Saving Time.
     * See https://github.com/codeigniter4/CodeIgniter4/issues/6823
     */
    public function testLongExecutionTime(): void
    {
        $timer = new Timer();
        $timer->start('longjohn', strtotime('-110 minutes'));
        $this->assertCloseEnough(110 * 60, $timer->getElapsedTime('longjohn'));
    }

    public function testLongExecutionTimeThroughCommonFunc(): void
    {
        $timer = new Timer();
        $timer->start('longjohn', strtotime('-11 minutes'));
        $this->assertCloseEnough(11 * 60, $timer->getElapsedTime('longjohn'));
    }

    #[TimeLimit(1.5)]
    public function testCommonStartStop(): void
    {
        timer('test1');
        sleep(1);
        timer('test1');

        $this->assertGreaterThanOrEqual(1.0, timer()->getElapsedTime('test1'));
    }

    public function testReturnsNullGettingElapsedTimeOfNonTimer(): void
    {
        $timer = new Timer();

        $this->assertNull($timer->getElapsedTime('test1'));
    }

    public function testRecordFunctionNoReturn(): void
    {
        $timer       = new Timer();
        $returnValue = $timer->record('longjohn', static function (): void { usleep(100000); });

        $this->assertGreaterThanOrEqual(0.1, $timer->getElapsedTime('longjohn'));
        $this->assertNull($returnValue);
    }

    public function testRecordFunctionWithReturn(): void
    {
        $timer       = new Timer();
        $returnValue = $timer->record('longjohn', static function (): string {
            usleep(100000);

            return 'test';
        });

        $this->assertGreaterThanOrEqual(0.1, $timer->getElapsedTime('longjohn'));
        $this->assertSame('test', $returnValue);
    }

    public function testRecordArrowFunction(): void
    {
        $timer       = new Timer();
        $returnValue = $timer->record('longjohn', static fn (): int => strlen('CI4'));

        $this->assertLessThan(0.1, $timer->getElapsedTime('longjohn'));
        $this->assertSame(3, $returnValue);
    }

    public function testRecordThrowsException(): void
    {
        $this->expectException(RuntimeException::class);

        $timer = new Timer();
        $timer->record('ex', static function (): never { throw new RuntimeException(); });
    }

    public function testRecordThrowsErrorOnCallableWithParams(): void
    {
        $this->expectException(ArgumentCountError::class);

        $timer = new Timer();
        $timer->record('error', 'strlen'); // @phpstan-ignore argument.type (Needed for testing)
    }

    public function testCommonNoNameExpectTimer(): void
    {
        $returnValue = timer();

        $this->assertInstanceOf(Timer::class, $returnValue);
    }

    public function testCommonWithNameExpectTimer(): void
    {
        $returnValue = timer('test');

        $this->assertInstanceOf(Timer::class, $returnValue);
        $this->assertTrue($returnValue->has('test'));
    }

    public function testCommonNoNameCallableExpectTimer(): void
    {
        $returnValue = timer(null, static fn (): int => strlen('CI4'));

        $this->assertInstanceOf(Timer::class, $returnValue);
    }

    public function testCommonCallableExpectNoReturn(): void
    {
        $returnValue = timer('common', static function (): void { usleep(100000); });

        $this->assertNotInstanceOf(Timer::class, $returnValue);
        $this->assertNull($returnValue);
        $this->assertGreaterThanOrEqual(0.1, timer()->getElapsedTime('common'));
    }

    public function testCommonCallableExpectWithReturn(): void
    {
        $returnValue = timer('common', static fn (): int => strlen('CI4'));

        $this->assertNotInstanceOf(Timer::class, $returnValue);
        $this->assertSame(3, $returnValue);
        $this->assertLessThanOrEqual(0.1, timer()->getElapsedTime('common'));
    }
}
