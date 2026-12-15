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

namespace CodeIgniter\Database\Live\MySQLi;

use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;
use Override;
use PHPUnit\Framework\Attributes\Group;

/**
 * @internal
 */
#[Group('DatabaseLive')]
final class ErrorTest extends CIUnitTestCase
{
    /**
     * @var array<string, mixed>
     */
    private array $tests;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->tests = config('Database')->tests;

        if ($this->tests['DBDriver'] !== 'MySQLi') {
            $this->markTestSkipped('Only MySQLi can complete this test.');
        }

        $this->tests['DBDebug'] = true;
    }

    public function testErrorIgnoresConnectErrorOfAnotherConnection(): void
    {
        $db = Database::connect($this->tests, false);
        $db->initialize();

        $db->transStart();
        $db->query('SELECT missing FROM no_such_table');
        $expected = $db->error();
        $db->transComplete();

        $this->assertNotSame(0, $expected['code']);

        $other = Database::connect(['database' => 'no_such_database'] + $this->tests, false);

        try {
            $other->initialize();
        } catch (DatabaseException) {
        }

        $db->transStart();
        $db->query('SELECT missing FROM no_such_table');
        $actual = $db->error();
        $db->transComplete();

        $this->assertSame($expected, $actual);
    }

    public function testErrorOfConnectionThatFailedToConnect(): void
    {
        $db = Database::connect(['database' => 'no_such_database'] + $this->tests, false);

        try {
            $db->initialize();
        } catch (DatabaseException) {
        }

        $this->assertSame(1049, $db->error()['code']);
    }

    public function testErrorOfFailedConnectionSurvivesAnotherConnectionConnecting(): void
    {
        $failed = Database::connect(['database' => 'no_such_database'] + $this->tests, false);

        try {
            $failed->initialize();
        } catch (DatabaseException) {
        }

        $expected = $failed->error();

        $healthy = Database::connect($this->tests, false);
        $healthy->initialize();
        $this->assertArrayHasKey('code', $expected, 'Existing keys are: ' . implode(', ', array_keys($expected)));

        $this->assertSame(1049, $expected['code']);
        $this->assertSame($expected, $failed->error());
    }

    public function testErrorOfFailedConnectionDoesNotShowAnotherFailure(): void
    {
        $first = Database::connect(['database' => 'no_such_database'] + $this->tests, false);

        try {
            $first->initialize();
        } catch (DatabaseException) {
        }

        $second = Database::connect(['username' => 'no_such_user'] + $this->tests, false);

        try {
            $second->initialize();
        } catch (DatabaseException) {
        }

        $this->assertSame(1049, $first->error()['code']);
        $this->assertNotSame(1049, $second->error()['code']);
    }
}
