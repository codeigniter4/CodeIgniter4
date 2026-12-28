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

namespace CodeIgniter\Models;

use Closure;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\Model;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use stdClass;
use Tests\Support\Models\EventModel;
use Tests\Support\Models\JobModel;
use Tests\Support\Models\UserModel;

/**
 * @internal
 */
#[Group('DatabaseLive')]
final class ReadSettingsModelTest extends LiveModelTestCase
{
    /**
     * @param Closure(Model): mixed $read
     */
    #[DataProvider('provideReads')]
    public function testWithDeletedResetsAfterFailedRead(Closure $read): void
    {
        $model = $this->createModel(UserModel::class);
        $this->assertTrue($model->delete(4));
        $this->assertInstanceOf(stdClass::class, $model->withDeleted()->find(4));

        $this->assertReadFails($model->withDeleted(), $read);

        $this->assertNull($model->find(4));
    }

    /**
     * @param Closure(Model): mixed $read
     */
    #[DataProvider('provideReads')]
    public function testAsArrayResetsAfterFailedRead(Closure $read): void
    {
        $model = $this->createModel(JobModel::class);

        $this->assertReadFails($model->asArray(), $read);

        $this->assertInstanceOf(stdClass::class, $model->find(4));
    }

    /**
     * @param Closure(Model): mixed $read
     */
    #[DataProvider('provideReads')]
    public function testAllowCallbacksResetsAfterFailedRead(Closure $read): void
    {
        $model = $this->createModel(EventModel::class);

        $this->assertReadFails($model->allowCallbacks(false), $read);
        $this->assertFalse($model->hasToken('beforeFind'));

        $model->find(4);

        $this->assertTrue($model->hasToken('beforeFind'));
        $this->assertTrue($model->hasToken('afterFind'));
    }

    /**
     * @return iterable<string, array{Closure(Model): mixed}>
     */
    public static function provideReads(): iterable
    {
        return [
            'find'    => [static fn (Model $model) => $model->find(4)],
            'findAll' => [static fn (Model $model) => $model->findAll()],
            'first'   => [static fn (Model $model) => $model->first()],
        ];
    }

    /**
     * @param Closure(Model): mixed $read
     */
    private function assertReadFails(Model $model, Closure $read): void
    {
        $column = $model->builder()->getTable() . '.missing_model_read_column';
        $this->assertTrue($this->db->transBegin());

        try {
            $read($model->select($column));
            $this->fail('A failed model read must throw a database exception.');
        } catch (DatabaseException) {
            $this->assertFalse($this->db->transStatus());
        } finally {
            $this->db->transRollback();
            $this->db->resetTransStatus();
        }
    }
}
