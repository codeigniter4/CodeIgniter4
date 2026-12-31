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
use CodeIgniter\Database\Exceptions\DataException;
use CodeIgniter\Events\Events;
use CodeIgniter\Exceptions\InvalidArgumentException;
use CodeIgniter\I18n\Time;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\Models\EntityModel;
use Tests\Support\Models\JobModel;
use Tests\Support\Models\SimpleEntity;
use Tests\Support\Models\UserModel;
use Tests\Support\Models\ValidModel;

/**
 * @internal
 */
#[Group('DatabaseLive')]
final class MiscellaneousModelTest extends LiveModelTestCase
{
    public function testChunk(): void
    {
        $rowCount = 0;

        $this->createModel(UserModel::class)->chunk(2, static function ($row) use (&$rowCount): void {
            $rowCount++;
        });

        $this->assertSame(4, $rowCount);
    }

    public function testChunkThrowsOnZeroSize(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('$size must be a positive integer.');

        $this->createModel(UserModel::class)->chunk(0, static function ($row): void {});
    }

    public function testChunkThrowsOnNegativeSize(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('$size must be a positive integer.');

        $this->createModel(UserModel::class)->chunk(-1, static function ($row): void {});
    }

    public function testChunkEarlyExit(): void
    {
        $rowCount = 0;

        $this->createModel(UserModel::class)->chunk(2, static function ($row) use (&$rowCount): bool {
            $rowCount++;

            return false;
        });

        $this->assertSame(1, $rowCount);
    }

    public function testChunkDoesNotRunExtraQuery(): void
    {
        $queryCount = 0;
        $listener   = static function () use (&$queryCount): void {
            $queryCount++;
        };

        Events::on('DBQuery', $listener);
        $this->createModel(UserModel::class)->chunk(4, static function ($row): void {});
        Events::removeListener('DBQuery', $listener);

        $this->assertSame(2, $queryCount);
    }

    public function testChunkEmptyTable(): void
    {
        $this->db->table('user')->truncate();

        $rowCount = 0;

        $this->createModel(UserModel::class)->chunk(2, static function ($row) use (&$rowCount): void {
            $rowCount++;
        });

        $this->assertSame(0, $rowCount);
    }

    public function testChunkRows(): void
    {
        $chunkCount     = 0;
        $numRowsInChunk = [];

        $this->createModel(UserModel::class)->chunkRows(2, static function ($rows) use (&$chunkCount, &$numRowsInChunk): void {
            $chunkCount++;
            $numRowsInChunk[] = count($rows);
        });

        $this->assertSame(2, $chunkCount);
        $this->assertSame([2, 2], $numRowsInChunk);
    }

    public function testChunkRowsThrowsOnZeroSize(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('$size must be a positive integer.');

        $this->createModel(UserModel::class)->chunkRows(0, static function ($row): void {});
    }

    public function testChunkRowsThrowsOnNegativeSize(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('$size must be a positive integer.');

        $this->createModel(UserModel::class)->chunkRows(-1, static function ($row): void {});
    }

    public function testChunkRowsEarlyExit(): void
    {
        $rowCount = 0;

        $this->createModel(UserModel::class)->chunkRows(2, static function ($rows) use (&$rowCount): bool {
            $rowCount++;

            return false;
        });

        $this->assertSame(1, $rowCount);
    }

    public function testChunkRowsDoesNotRunExtraQuery(): void
    {
        $queryCount = 0;
        $listener   = static function () use (&$queryCount): void {
            $queryCount++;
        };

        Events::on('DBQuery', $listener);
        $this->createModel(UserModel::class)->chunkRows(4, static function ($rows): void {});
        Events::removeListener('DBQuery', $listener);

        $this->assertSame(2, $queryCount);
    }

    public function testChunkRowsEmptyTable(): void
    {
        $this->db->table('user')->truncate();

        $rowCount = 0;

        $this->createModel(UserModel::class)->chunkRows(2, static function ($row) use (&$rowCount): void {
            $rowCount++;
        });

        $this->assertSame(0, $rowCount);
    }

    /**
     * @param 'chunk'|'chunkRows'                   $method
     * @param 'default'|'onlyDeleted'|'withDeleted' $scope
     * @param list<int>                             $deleted
     * @param list<int>                             $expected
     */
    #[DataProvider('provideOffsetChunksSoftDeleteScope')]
    public function testOffsetChunksFollowSoftDeleteScope(string $method, string $scope, array $deleted, array $expected): void
    {
        $model = $this->createModel(UserModel::class);
        $this->prepareSoftDeleteScope($model, $scope, $deleted);

        $queryCount = 0;
        $listener   = static function () use (&$queryCount): void {
            $queryCount++;
        };

        Events::on('DBQuery', $listener);
        $ids = $this->collectChunkedIds($model, $method);
        Events::removeListener('DBQuery', $listener);

        $this->assertSame($expected, $ids);
        $this->assertSame(count($expected) + 1, $queryCount);
    }

    /**
     * @param 'chunk'|'chunkRows'                   $method
     * @param 'default'|'onlyDeleted'|'withDeleted' $scope
     * @param list<int>                             $deleted
     * @param list<int>                             $expected
     */
    #[DataProvider('provideOffsetChunksSoftDeleteScope')]
    public function testOffsetChunksKeepScopeWhenCallbackQueriesModel(string $method, string $scope, array $deleted, array $expected): void
    {
        $model = $this->createModel(UserModel::class);
        $this->prepareSoftDeleteScope($model, $scope, $deleted);

        $ids = $this->collectChunkedIds($model, $method, static function (int $id) use ($model): void {
            $model->find($id);
        });

        $this->assertSame($expected, $ids);
    }

    /**
     * @return iterable<string, array{string, string, list<int>, list<int>}>
     */
    public static function provideOffsetChunksSoftDeleteScope(): iterable
    {
        foreach (['chunk', 'chunkRows'] as $method) {
            yield "{$method}: default scope" => [$method, 'default', [1, 3], [2, 4]];

            yield "{$method}: with deleted" => [$method, 'withDeleted', [1, 3], [1, 2, 3, 4]];

            yield "{$method}: only deleted" => [$method, 'onlyDeleted', [1, 3], [1, 3]];

            yield "{$method}: default scope, all deleted" => [$method, 'default', [1, 2, 3, 4], []];

            yield "{$method}: with deleted, all deleted" => [$method, 'withDeleted', [1, 2, 3, 4], [1, 2, 3, 4]];

            yield "{$method}: only deleted, all deleted" => [$method, 'onlyDeleted', [1, 2, 3, 4], [1, 2, 3, 4]];

            yield "{$method}: only deleted, none deleted" => [$method, 'onlyDeleted', [], []];
        }
    }

    /**
     * @param 'default'|'onlyDeleted'|'withDeleted' $scope
     * @param list<int>                             $deleted
     */
    private function prepareSoftDeleteScope(UserModel $model, string $scope, array $deleted): void
    {
        if ($deleted !== []) {
            $model->delete($deleted);
        }

        match ($scope) {
            'default'     => null,
            'onlyDeleted' => $model->onlyDeleted(),
            'withDeleted' => $model->withDeleted(),
        };
    }

    /**
     * @param 'chunk'|'chunkRows'       $method
     * @param (Closure(int): void)|null $onId
     *
     * @return list<int>
     */
    private function collectChunkedIds(UserModel $model, string $method, ?Closure $onId = null): array
    {
        $ids     = [];
        $collect = static function (object $row) use ($model, $onId, &$ids): void {
            $id    = (int) $model->getIdValue($row);
            $ids[] = $id;

            if ($onId instanceof Closure) {
                $onId($id);
            }
        };

        $model->orderBy('id');

        if ($method === 'chunk') {
            $model->chunk(1, $collect);
        } else {
            $model->chunkRows(1, static function (array $rows) use ($collect): void {
                array_map($collect, $rows);
            });
        }

        return $ids;
    }

    public function testCanCreateAndSaveEntityClasses(): void
    {
        $model  = $this->createModel(EntityModel::class);
        $entity = $model->where('name', 'Developer')->first();

        $this->assertInstanceOf(SimpleEntity::class, $entity);
        $this->assertSame('Developer', $entity->name);
        $this->assertSame('Awesome job, but sometimes makes you bored', $entity->description);

        $time = time();

        $entity->name       = 'Senior Developer';
        $entity->created_at = $time;

        $this->assertTrue($model->save($entity));

        $result = $model->where('name', 'Senior Developer')->first();
        $this->assertSame(
            Time::createFromTimestamp($time)->toDateTimeString(),
            $result->created_at->toDateTimeString(),
        );
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/580
     */
    public function testPasswordsStoreCorrectly(): void
    {
        $data = [
            'name'    => password_hash('secret123', PASSWORD_BCRYPT),
            'email'   => 'foo@example.com',
            'country' => 'US',
        ];

        $this->createModel(UserModel::class)->insert($data);
        $this->seeInDatabase('user', $data);
    }

    public function testReplaceObject(): void
    {
        $data = [
            'id'          => 1,
            'name'        => 'my name',
            'description' => 'some description',
        ];

        $this->createModel(ValidModel::class)->replace($data);
        $this->seeInDatabase('job', ['id' => 1, 'name' => 'my name']);
    }

    public function testGetValidationMessagesForReplace(): void
    {
        $jobData = [
            'name'        => 'Comedian',
            'description' => null,
        ];

        $this->createModel(JobModel::class);
        $this->setPrivateProperty($this->model, 'validationRules', ['description' => 'required']);
        $this->assertFalse($this->model->replace($jobData));

        $error = $this->model->errors();
        $this->assertArrayHasKey('description', $error);
    }

    public function testUndefinedTypeInTransformDataToArray(): void
    {
        $this->expectException('InvalidArgumentException');
        $this->expectExceptionMessage('Invalid type "whatever" used upon transforming data to array.');

        $this->createModel(JobModel::class);
        $method = self::getPrivateMethodInvoker($this->model, 'transformDataToArray');
        $method([], 'whatever');
    }

    public function testEmptyDataInTransformDataToArray(): void
    {
        $this->expectException(DataException::class);
        $this->expectExceptionMessage('There is no data to insert.');

        $this->createModel(JobModel::class);
        $method = self::getPrivateMethodInvoker($this->model, 'transformDataToArray');
        $method([], 'insert');
    }
}
