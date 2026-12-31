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

use CodeIgniter\Database\BinaryValue;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\Database\Exceptions\DataException;
use CodeIgniter\Database\RawSql;
use CodeIgniter\Entity\Entity;
use CodeIgniter\Exceptions\InvalidArgumentException;
use CodeIgniter\Model;
use Config\Database;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use stdClass;
use Tests\Support\Entity\Cast\CastBase64;
use Tests\Support\Entity\Member;
use Tests\Support\Entity\MemberStrict;
use Tests\Support\Entity\User;
use Tests\Support\Entity\UUID;
use Tests\Support\Models\EventModel;
use Tests\Support\Models\JobModel;
use Tests\Support\Models\SecondaryModel;
use Tests\Support\Models\UserCastsTimestampModel;
use Tests\Support\Models\UserModel;
use Tests\Support\Models\UserTimestampModel;
use Tests\Support\Models\UUIDPkeyModel;
use Tests\Support\Models\ValidModel;
use Tests\Support\Models\WithoutAutoIncrementModel;

/**
 * @internal
 */
#[Group('DatabaseLive')]
final class UpdateModelTest extends LiveModelTestCase
{
    public function testSetWorksWithUpdate(): void
    {
        $this->dontSeeInDatabase('user', [
            'email' => 'foo@example.com',
        ]);

        $this->createModel(UserModel::class);

        $userId = $this->model->insert([
            'email'   => 'foo@example.com',
            'name'    => 'Foo Bar',
            'country' => 'US',
        ]);

        $this->model->set([
            'name' => 'Fred Flintstone',
        ])->update($userId);

        $this->seeInDatabase('user', [
            'id'    => $userId,
            'email' => 'foo@example.com',
            'name'  => 'Fred Flintstone',
        ]);
    }

    public function testSetWorksWithUpdateNoId(): void
    {
        $this->dontSeeInDatabase('user', [
            'email' => 'foo@example.com',
        ]);

        $this->createModel(UserModel::class);

        $userId = $this->model->insert([
            'email'   => 'foo@example.com',
            'name'    => 'Foo Bar',
            'country' => 'US',
        ]);

        $this->model->where('id', $userId)->set([
            'name' => 'Fred Flintstone',
        ])->update();

        $this->seeInDatabase('user', [
            'id'    => $userId,
            'email' => 'foo@example.com',
            'name'  => 'Fred Flintstone',
        ]);
    }

    public function testUpdateArray(): void
    {
        $data = [
            'name'    => 'Foo',
            'email'   => 'foo@example.com',
            'country' => 'US',
            'deleted' => 0,
        ];

        $this->createModel(UserModel::class);
        $this->model->insert($data); // @phpstan-ignore codeigniter.modelFieldNotAllowed

        $result = $this->model->update([1, 2], ['name' => 'Foo Bar']);
        $this->assertTrue($result);
        $this->seeInDatabase('user', ['id' => 1, 'name' => 'Foo Bar']);
        $this->seeInDatabase('user', ['id' => 2, 'name' => 'Foo Bar']);
    }

    public function testUpdateWithRawSql(): void
    {
        $this->createModel(UserModel::class);

        // RawSql objects should be allowed as primary key values
        $result = $this->model->update(new RawSql('1'), ['name' => 'RawSql User']);
        $this->assertTrue($result);
        $this->seeInDatabase('user', ['id' => 1, 'name' => 'RawSql User']);
    }

    public function testUpdateResultFail(): void
    {
        // WARNING this value will persist! take care to roll it back.
        $this->disableDBDebug();
        $this->createModel(UserModel::class);

        $data = [
            'name'    => 'Foo',
            'email'   => 'foo@example.com',
            'country' => 'US',
            'deleted' => 0,
        ];
        $this->model->insert($data); // @phpstan-ignore codeigniter.modelFieldNotAllowed

        $this->setPrivateProperty($this->model, 'allowedFields', ['name123']);

        $result = $this->model->update(1, ['name123' => 'Foo Bar 1']); // @phpstan-ignore codeigniter.modelFieldNotAllowed

        $this->assertFalse($result);
        $this->dontSeeInDatabase('user', ['id' => 1, 'name' => 'Foo Bar 1']);

        $this->enableDBDebug();
    }

    public function testUpdateBatchSuccess(): void
    {
        $data = [
            [
                'name'    => 'Derek Jones',
                'country' => 'Greece',
            ],
            [
                'name'    => 'Ahmadinejad',
                'country' => 'Greece',
            ],
        ];

        $this->createModel(UserModel::class)->updateBatch($data, 'name');

        $this->seeInDatabase('user', [
            'name'    => 'Derek Jones',
            'country' => 'Greece',
        ]);
        $this->seeInDatabase('user', [
            'name'    => 'Ahmadinejad',
            'country' => 'Greece',
        ]);
    }

    public function testUpdateBatchInvalidIndex(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'The index ("not_exist") for updateBatch() is missing in the data: {"name":"Derek Jones","country":"Greece"}',
        );

        $data = [
            [
                'name'    => 'Derek Jones',
                'country' => 'Greece',
            ],
            [
                'name'    => 'Ahmadinejad',
                'country' => 'Greece',
            ],
        ];

        $this->createModel(UserModel::class)->updateBatch($data, 'not_exist');
    }

    public function testUpdateBatchValidationFail(): void
    {
        $data = [
            [
                'name'    => 'Derek Jones',
                'country' => null,
            ],
        ];

        $this->createModel(UserModel::class);
        $this->setPrivateProperty($this->model, 'validationRules', ['country' => 'required']);
        $this->assertFalse($this->model->updateBatch($data, 'name'));

        $error = $this->model->errors();
        $this->assertArrayHasKey('country', $error);
    }

    public function testUpdateBatchWithEntity(): void
    {
        $entity1 = new class () extends Entity {
            protected $attributes = [
                'id'         => null,
                'name'       => null,
                'country'    => null,
                'deleted_at' => null,
            ];
            protected $dates = [
                'created_at',
                'updated_at',
                'deleted_at',
            ];
        };

        $entity2 = clone $entity1;

        $entity1->id         = 1;
        $entity1->name       = 'Jones Martin';
        $entity1->country    = 'India';
        $entity1->deleted_at = null;
        $entity1->syncOriginal();
        // Update the entity.
        $entity1->country = 'China';

        // This entity is not updated.
        $entity2->id         = 4;
        $entity2->name       = 'Jones Martin';
        $entity2->country    = 'India';
        $entity2->deleted_at = null;
        $entity2->syncOriginal();

        $model = $this->createModel(UserModel::class);
        $this->setPrivateProperty($model, 'updateOnlyChanged', false);
        $this->assertSame(2, $model->updateBatch([$entity1, $entity2], 'id'));
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/9943
     */
    public function testUpdateBatchWithEntityAndUpdateOnlyChanged(): void
    {
        $entity1          = new User();
        $entity1->id      = 1;
        $entity1->name    = 'Derek Jones';
        $entity1->email   = 'derek@world.com';
        $entity1->country = 'US';
        $entity1->syncOriginal();
        $entity1->country = 'Greece';

        $entity2          = new User();
        $entity2->id      = 4;
        $entity2->name    = 'Chris Martin';
        $entity2->email   = 'chris@world.com';
        $entity2->country = 'UK';
        $entity2->syncOriginal();
        $entity2->country = 'Finland';

        // updateOnlyChanged is true by default. The index field 'id' is
        // unchanged but must be preserved for the batch WHERE clause.
        $model = $this->createModel(UserModel::class);
        $this->assertTrue($this->getPrivateProperty($model, 'updateOnlyChanged'));
        $this->assertSame(2, $model->updateBatch([$entity1, $entity2], 'id'));

        $this->seeInDatabase('user', [
            'name'    => 'Derek Jones',
            'country' => 'Greece',
        ]);
        $this->seeInDatabase('user', [
            'name'    => 'Chris Martin',
            'country' => 'Finland',
        ]);
    }

    public function testUpdateNoPrimaryKey(): void
    {
        $this->db->table('secondary')->insert([
            'key'   => 'foo',
            'value' => 'bar',
        ]);

        $this->dontSeeInDatabase('secondary', [
            'key'   => 'bar',
            'value' => 'baz',
        ]);

        $this->createModel(SecondaryModel::class)
            ->where('key', 'foo')
            ->update(null, ['key' => 'bar', 'value' => 'baz']);

        $this->seeInDatabase('secondary', [
            'key'   => 'bar',
            'value' => 'baz',
        ]);
    }

    public function testUpdateObject(): void
    {
        $this->createModel(ValidModel::class);

        $testModel = new JobModel();

        $testModel->name        = 'my name';
        $testModel->description = 'some description';

        $this->setPrivateProperty($this->model, 'useTimestamps', true);
        $this->model->update(1, $testModel);
        $this->seeInDatabase('job', ['id' => 1]);
    }

    public function testUpdateArrayWithDataException(): void
    {
        $this->createModel(EventModel::class);

        $data = [
            'name'    => 'Foo',
            'email'   => 'foo@example.com',
            'country' => 'US',
            'deleted' => 0,
        ];

        $id = $this->model->insert($data); // @phpstan-ignore codeigniter.modelFieldNotAllowed

        $this->expectException(DataException::class);
        $this->expectExceptionMessage('There is no data to update.');
        $this->model->update($id, []);
    }

    public function testUpdateObjectWithDataException(): void
    {
        $this->createModel(EventModel::class);

        $data = (object) [
            'name'    => 'Foo',
            'email'   => 'foo@example.com',
            'country' => 'US',
            'deleted' => 0,
        ];

        $id = $this->model->insert($data);

        $data = new stdClass();

        $this->expectException(DataException::class);
        $this->expectExceptionMessage('There is no data to update.');
        $this->model->update($id, $data);
    }

    public function testUpdateArrayWithDataExceptionNoAllowedFields(): void
    {
        $this->createModel(EventModel::class);

        $data = [
            'name'    => 'Foo',
            'email'   => 'foo@example.com',
            'country' => 'US',
            'deleted' => 0,
        ];

        $id = $this->model->insert($data); // @phpstan-ignore codeigniter.modelFieldNotAllowed

        $this->expectException(DataException::class);
        $this->expectExceptionMessage('There is no data to update.');
        $this->model->update($id, ['thisKeyIsNotAllowed' => 'Bar']);
    }

    public function testUpdateWithEntityNoAllowedFields(): void
    {
        $this->createModel(UserModel::class);

        $entity = new class () extends Entity {
            protected $attributes = [
                'id'         => null,
                'name'       => null,
                'email'      => null,
                'country'    => null,
                'deleted_at' => null,
                'created_at' => null,
                'updated_at' => null,
            ];
            protected $dates = [
                'created_at',
                'updated_at',
                'deleted_at',
            ];
        };

        $entity->id         = 1;
        $entity->name       = 'Jones Martin';
        $entity->email      = 'jones@example.org';
        $entity->country    = 'India';
        $entity->deleted_at = null;

        $id = $this->model->insert($entity);

        $entity->syncOriginal();

        $entity->fill(['thisKeyIsNotAllowed' => 'Bar']);

        $this->expectException(DataException::class);
        $this->expectExceptionMessage('There is no data to update.');
        $this->model->update($id, $entity);
    }

    public function testUpdateSetObject(): void
    {
        $this->createModel(UserModel::class);

        $object          = new stdClass();
        $object->name    = 'Jones Martin';
        $object->email   = 'jones@example.org';
        $object->country = 'India';

        /** @var int|string $id */
        $id = $this->model->insert($object);

        $object       = $this->model->find($id);
        $object->name = 'John Smith';

        $return = $this->model->where('id', $id)->set($object)->update();

        $this->assertTrue($return);
    }

    public function testUpdateSetEntity(): void
    {
        $this->createModel(UserModel::class);

        $object          = new stdClass();
        $object->id      = 1;
        $object->name    = 'Jones Martin';
        $object->email   = 'jones@example.org';
        $object->country = 'India';

        $id = $this->model->insert($object);

        $entity = new Entity([
            'id'      => 1,
            'name'    => 'John Smith',
            'email'   => 'john@example.org',
            'country' => 'India',
        ]);

        $return = $this->model->where('id', $id)->set($entity)->update();

        $this->assertTrue($return);
    }

    public function testUpdateEntityWithPrimaryKeyCast(): void
    {
        $this->createUuidTable();

        $model = $this->createModel(UUIDPkeyModel::class);

        $entity        = new UUID();
        $entity->id    = '550e8400-e29b-41d4-a716-446655440000';
        $entity->value = 'test1';

        $id     = $model->insert($entity);
        $entity = $model->find($id);
        $this->assertSame('550e8400-e29b-41d4-a716-446655440000', $entity->id);

        $entity->value = 'id';

        $result = $model->save($entity);
        $this->assertTrue($result);

        $entity = $model->find($id);
        $this->assertSame('id', $entity->value);
    }

    public function testUpdateBatchEntityWithPrimaryKeyCast(): void
    {
        $this->createUuidTable();

        $this->createModel(UUIDPkeyModel::class);

        $entity1        = new UUID();
        $entity1->id    = '550e8400-e29b-41d4-a716-446655440000';
        $entity1->value = 'test1';
        $id1            = $this->model->insert($entity1);

        $entity2        = new UUID();
        $entity2->id    = 'bd59cff1-7a24-dde5-ac10-7b929db6da8c';
        $entity2->value = 'test2';
        $id2            = $this->model->insert($entity2);

        $entity1 = $this->model->find($id1);
        $entity2 = $this->model->find($id2);

        $entity1->value = 'update1';
        $entity2->value = 'update2';

        $data = [
            $entity1,
            $entity2,
        ];
        $this->model->updateBatch($data, 'id');

        $this->seeInDatabase('uuid', [
            'value' => 'update1',
        ]);
        $this->seeInDatabase('uuid', [
            'value' => 'update2',
        ]);
    }

    public function testBinaryModelCrudWithMultipleKeys(): void
    {
        $this->createUuidTable();
        $model  = $this->createModel(UUIDPkeyModel::class);
        $first  = new UUID(['id' => '550e8400-e29b-41d4-a716-446655440000', 'value' => 'first']);
        $second = new UUID(['id' => 'bd59cff1-7a24-dde5-ac10-7b929db6da8c', 'value' => 'second']);
        $a      = $model->insert($first);
        $b      = $model->insert($second);

        $this->assertInstanceOf(BinaryValue::class, $a);
        $this->assertInstanceOf(BinaryValue::class, $b);
        $this->assertCount(2, $model->find([$a, $b]));
        $this->assertTrue($model->update([$a, $b], ['value' => 'changed']));
        $row = $model->find($a);
        $this->assertInstanceOf(UUID::class, $row);
        $this->assertSame('changed', $row->value);
        $this->assertTrue($model->delete([$a, $b]));
        $this->assertNull($model->find($a));
        $this->assertSame([], $model->find([$a, $b]));
    }

    public function testBinaryKeyCastAcceptsPlainStringIds(): void
    {
        $this->createUuidTable(true);
        $model = new class ($this->db) extends UUIDPkeyModel {
            protected $afterInsert  = ['record'];
            protected $beforeFind   = ['record'];
            protected $afterFind    = ['record'];
            protected $beforeUpdate = ['record'];
            protected $afterUpdate  = ['record'];
            protected $beforeDelete = ['record'];
            protected $afterDelete  = ['record'];
            public ?string $foundId = null;

            /**
             * @var list<mixed>
             */
            public array $ids = [];

            /**
             * @param array<string, mixed> $eventData
             *
             * @return array<string, mixed>
             */
            protected function record(array $eventData): array
            {
                $this->ids[] = $eventData['id'];
                if (isset($eventData['method'], $eventData['data']['id'])) {
                    $this->foundId = $eventData['data']['id'];
                }

                return $eventData;
            }
        };
        // "0" is a valid binary key, although it is not a valid text key.
        $a = $model->insert(['id' => new BinaryValue('0'), 'value' => 'first'])->getValue(); // @phpstan-ignore codeigniter.modelFieldNotAllowed (insert() keeps the primary key when useAutoIncrement is false)
        $b = $model->insert(new UUID(['id' => 'bd59cff1-7a24-dde5-ac10-7b929db6da8c', 'value' => 'second']))->getValue();

        $this->assertSame('first', $model->asArray()->find($a)['value']);
        $this->assertSame($a, $model->foundId);
        $this->assertCount(2, $model->find([$a, new BinaryValue($b)]));
        $this->assertTrue($model->update($a, ['value' => 'changed']));
        $this->assertSame('changed', $model->asArray()->find(new BinaryValue($a))['value']); // @phpstan-ignore offsetAccess.notFound (a BinaryValue ID finds a single row)
        $this->assertTrue($model->delete([$a, $b]));
        $this->assertSame([], $model->find([$a, $b]));

        // Events receive the IDs the way they are used in the query.
        $this->assertCount(14, $model->ids);

        foreach ($model->ids as $ids) {
            $this->assertContainsOnlyInstancesOf(BinaryValue::class, is_array($ids) ? $ids : [$ids]);
        }
    }

    /**
     * @param 'delete'|'find'|'getIdValue'|'insert'|'update'|'updateList' $method
     */
    #[DataProvider('provideBinaryKeyCastRejectsIntegerIds')]
    public function testBinaryKeyCastRejectsIntegerIds(string $method): void
    {
        $this->createUuidTable(true);
        $model = $this->createModel(UUIDPkeyModel::class);
        $row   = new Entity(['id' => 123, 'value' => 'invalid']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid value type: int');

        match ($method) {
            'insert'     => $model->insert($row),
            'getIdValue' => $model->getIdValue($row),
            'find'       => $model->find(123),
            'update'     => $model->update(123, ['value' => 'changed']),
            'updateList' => $model->update(['valid', 123], ['value' => 'changed']),
            'delete'     => $model->delete(123),
        };
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideBinaryKeyCastRejectsIntegerIds(): iterable
    {
        foreach (['insert', 'getIdValue', 'find', 'update', 'updateList', 'delete'] as $method) {
            yield $method => [$method];
        }
    }

    public function testBinaryKeyInASingleRowCannotBeAList(): void
    {
        $model = $this->createModel(UUIDPkeyModel::class);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid value type: array');
        $model->getIdValue(['id' => ['a', 'b']]);
    }

    public function testBinaryKeyCastPreservesRawSqlAndQueriesWithoutAnId(): void
    {
        $this->createUuidTable(true);
        $model = $this->createModel(UUIDPkeyModel::class);
        $id    = new BinaryValue('123');
        $rawId = new RawSql($this->db->escape($id));
        $model->insert(new Entity(['id' => $id, 'value' => 'original']));

        $this->assertTrue($model->update($rawId, ['value' => 'changed']));
        $this->assertSame('changed', $model->asArray()->find('123')['value']);
        $this->assertTrue($model->where('id', $id)->update(null, ['value' => 'updated']));
        $this->assertSame('updated', $model->asArray()->find()[0]['value']);
        $this->assertTrue($model->delete($rawId));
        $this->assertNull($model->find($id));
    }

    public function testBeforeFindCanReturnCachedDataForBinaryId(): void
    {
        $model = new class ($this->db) extends UUIDPkeyModel {
            protected $beforeFind = ['cached'];
            protected $afterFind  = ['shouldNotRun'];

            /**
             * @param array<string, mixed> $event
             *
             * @return array<string, mixed>
             */
            protected function cached(array $event): array
            {
                $event['returnData'] = true;
                $event['data']       = ['id' => $event['id']->getValue(), 'value' => 'cached'];

                return $event;
            }
        };

        $this->assertSame(['id' => "a\0b", 'value' => 'cached'], $model->asArray()->find("a\0b"));
    }

    public function testBinaryBatchIndexSurvivesChangeTrackingAndCallbacks(): void
    {
        $this->createUuidTable();
        $model = new class ($this->db) extends UUIDPkeyModel {
            protected $beforeInsertBatch = ['record'];
            protected $afterInsertBatch  = ['record'];
            protected $beforeUpdateBatch = ['record'];
            protected $afterUpdateBatch  = ['record'];

            /**
             * @var list<BinaryValue>
             */
            public array $ids = [];

            /**
             * @param array<string, mixed> $event
             *
             * @return array<string, mixed>
             */
            protected function record(array $event): array
            {
                $this->ids[] = $event['data'][0]['id'];

                return $event;
            }
        };
        $bytes = str_repeat("a\0", 8);
        $this->assertSame(1, $model->insertBatch([new Entity(['id' => $bytes, 'value' => 'original'])]));
        $row = $model->asObject(Entity::class)->find($bytes);
        $this->assertInstanceOf(Entity::class, $row);
        $row->value = 'changed';
        $this->assertFalse($row->hasChanged('id'));
        $this->assertArrayNotHasKey('id', $row->toRawArray(true));
        $this->assertSame(1, $model->updateBatch([$row], 'id'));
        $this->assertSame('changed', $model->asArray()->find($bytes)['value']);
        $this->assertCount(4, $model->ids);

        foreach ($model->ids as $id) {
            $this->assertSame($bytes, $id->getValue());
        }
    }

    public function testCustomBinaryHandlerKeepsExplicitIdsUnchanged(): void
    {
        $model = new class ($this->db) extends WithoutAutoIncrementModel {
            protected array $casts        = ['key' => 'binary'];
            protected array $castHandlers = ['binary' => CastBase64::class];
        };
        $key = base64_encode('original');
        $this->assertSame(123, $model->getIdValue(['key' => 123]));
        $this->db->table('without_auto_increment')->insert(['key' => $key, 'value' => 'original']);

        $this->assertSame('original', $model->find($key)['value']);
        $this->assertTrue($model->update($key, ['value' => 'changed']));
        $this->seeInDatabase('without_auto_increment', ['key' => $key, 'value' => 'changed']);
        $this->assertTrue($model->delete($key));
        $this->dontSeeInDatabase('without_auto_increment', ['key' => $key]);
    }

    public function testSaveAndBatchKeepExistingCustomCastKeys(): void
    {
        $model = new class ($this->db) extends WithoutAutoIncrementModel {
            protected array $casts        = ['key' => 'base64'];
            protected array $castHandlers = ['base64' => CastBase64::class];
        };
        $key = base64_encode('original');
        $this->db->table('without_auto_increment')->insertBatch([
            ['key' => $key, 'value' => 'original'],
            ['key' => base64_encode($key), 'value' => 'untouched'],
        ]);
        $row = ['key' => $key, 'value' => 'saved'];
        $this->assertSame($key, $model->getIdValue($row));
        $this->assertTrue($model->save(new Entity($row)));
        $this->seeInDatabase('without_auto_increment', $row);

        $row['value'] = 'batched';
        $this->assertSame(1, $model->updateBatch([$row], 'key'));
        $this->seeInDatabase('without_auto_increment', $row);
        $this->seeInDatabase('without_auto_increment', ['key' => base64_encode($key), 'value' => 'untouched']);
    }

    public function testFirstOrInsertFindsBinaryKeyForEveryRowType(): void
    {
        $this->createUuidTable();
        $model = new class ($this->db) extends UUIDPkeyModel {
            protected $returnType = 'array';
        };
        $bytes = str_repeat("a\0", 8);
        $row   = $model->firstOrInsert(['id' => $bytes], ['value' => 'original']);
        $this->assertIsArray($row);
        $this->assertArrayHasKey('id', $row, 'Existing keys are: ' . implode(', ', array_keys($row)));
        $this->assertSame($bytes, $row['id']);

        foreach ([['id' => $bytes], (object) ['id' => $bytes], new Entity(['id' => $bytes])] as $attributes) {
            $this->assertSame($row, $model->firstOrInsert($attributes, ['value' => 'duplicate']));
        }
        $this->assertSame(1, $model->countAllResults());
    }

    /**
     * @param 'delete'|'insert'|'insertBatch'|'update' $method
     */
    #[DataProvider('provideIdValidationRejectsEmptyBinaryKeys')]
    public function testIdValidationRejectsEmptyBinaryKeys(string $method): void
    {
        $this->createUuidTable();
        $model = $this->createModel(UUIDPkeyModel::class);
        $row   = new Entity(['id' => '', 'value' => 'empty']);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid primary key');

        match ($method) {
            'insert'      => $model->insert($row),
            'insertBatch' => $model->insertBatch([$row]),
            'update'      => $model->update(['valid', ''], ['value' => 'empty']),
            'delete'      => $model->delete(new BinaryValue('')),
        };
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideIdValidationRejectsEmptyBinaryKeys(): iterable
    {
        foreach (['insert', 'insertBatch', 'update', 'delete'] as $method) {
            yield $method => [$method];
        }
    }

    public function testBeforeUpdatePassesBinaryKeysToTheBuilder(): void
    {
        $model = new class ($this->db) extends UUIDPkeyModel {
            protected $beforeUpdate     = ['changeKey'];
            public ?BinaryValue $newKey = null;

            #[Override]
            protected function initialize(): void
            {
                $this->casts['id'] = '?binary';
            }

            /**
             * @param array<string, mixed> $event
             *
             * @return array<string, mixed>
             */
            protected function changeKey(array $event): array
            {
                $event['data']['id'] = $this->newKey;

                return $event;
            }
        };
        $builder = $model->builder()->testMode();

        // Check the values passed to the builder independently of database constraints.
        foreach ([new BinaryValue(''), null] as $key) {
            $model->newKey = $key;
            $this->assertTrue($model->update('a', ['value' => 'changed']));
            $sql = $builder->getCompiledUpdate();
            $this->assertIsString($sql);
            $this->assertStringContainsString($this->db->escape($key), $sql);
        }
    }

    public function testUpdateBatchCompilesAnEmptyBinaryKey(): void
    {
        $this->createUuidTable(true);
        $model = $this->createModel(UUIDPkeyModel::class);
        $row   = ['id' => '', 'value' => 'updated'];

        $sql = $model->updateBatch([$row], 'id', returnSQL: true);
        $this->assertIsArray($sql);
        $this->assertStringContainsString($this->db->escape(new BinaryValue('')), $sql[0]);
    }

    public function testReplaceCompilesAnEmptyBinaryKey(): void
    {
        $this->createUuidTable(true);
        $model = $this->createModel(UUIDPkeyModel::class);

        $this->assertIsString($model->replace(['id' => '', 'value' => 'replaced'], true));
    }

    public function testNonBinaryKeyCastLeavesExplicitIdsUnchanged(): void
    {
        $model = new class ($this->db) extends Model {
            protected $table       = 'user';
            protected $returnType  = 'array';
            protected array $casts = ['id' => 'int'];
            protected $beforeFind  = ['record'];
            public mixed $id       = null;

            /**
             * @param array<string, mixed> $eventData
             *
             * @return array<string, mixed>
             */
            protected function record(array $eventData): array
            {
                $this->id = $eventData['id'];

                return $eventData;
            }
        };

        $this->assertSame(1, $model->find('1')['id']);
        $this->assertSame('1', $model->id);
    }

    #[DataProvider('provideBinaryKeyCastSupportsSavingFetchedRows')]
    public function testBinaryKeyCastSupportsSavingFetchedRows(string $returnType): void
    {
        $this->createUuidTable();
        $model = $this->createModel(UUIDPkeyModel::class);
        $id    = $model->insert(new UUID(['id' => '550e8400-e29b-41d4-a716-446655440000', 'value' => 'before']));
        $row   = $returnType === 'array' ? $model->asArray()->find($id) : $model->asObject($returnType)->find($id);

        if (is_array($row)) {
            $this->assertIsString($row['id']);
            $row['value'] = 'after';
        } else {
            $this->assertIsObject($row);
            $this->assertIsString($row->id);
            $row->value = 'after';
        }

        $key = $model->getIdValue($row);
        $this->assertInstanceOf(BinaryValue::class, $key);
        $this->assertSame($id->getValue(), $key->getValue());
        $this->assertTrue($model->save($row));
        $saved = $model->asArray()->find($id);
        $this->assertArrayHasKey('value', $saved, 'Existing keys are: ' . implode(', ', array_keys($saved)));
        $this->assertSame('after', $saved['value']);
    }

    /**
     * @return iterable<string, array{'array'|'object'|class-string}>
     */
    public static function provideBinaryKeyCastSupportsSavingFetchedRows(): iterable
    {
        yield 'array' => ['array'];

        yield 'object' => ['object'];

        yield 'Entity' => [UUID::class];
    }

    public function testBinaryKeyCastPreservesAbsentId(): void
    {
        $model = $this->createModel(UUIDPkeyModel::class);

        foreach ([[], new stdClass(), new UUID(), ['id' => null]] as $row) {
            $this->assertNull($model->getIdValue($row));
        }
    }

    public function testBinaryKeyCastSupportsChunkReaders(): void
    {
        $this->createUuidTable();
        $model  = $this->createModel(UUIDPkeyModel::class);
        $first  = $model->insert(new UUID(['id' => '550e8400-e29b-41d4-a716-446655440000', 'value' => 'first']));
        $second = $model->insert(new UUID(['id' => 'bd59cff1-7a24-dde5-ac10-7b929db6da8c', 'value' => 'second']));

        // Chunk rows are not cast, so the key arrives in the driver's format,
        // while chunkById() still has to page past it.
        foreach (['chunk', 'chunkById'] as $method) {
            $ids = [];
            $model->asArray()->{$method}(1, function (array $row) use (&$ids): void {
                $ids[] = $this->db->decodeBinary($row['id']);
            });
            $this->assertEqualsCanonicalizing([$first->getValue(), $second->getValue()], $ids);
        }
    }

    public function testBinaryKeyCastSupportsUniqueRuleIgnoringOwnRow(): void
    {
        $this->createUuidTable();
        $model  = $this->createModel(UUIDPkeyModel::class);
        $first  = $model->insert(new UUID(['id' => '550e8400-e29b-41d4-a716-446655440000', 'value' => 'first']));
        $second = $model->insert(new UUID(['id' => 'bd59cff1-7a24-dde5-ac10-7b929db6da8c', 'value' => 'second']));
        $model->setValidationRules([
            'id'    => 'required|exact_length[16]',
            'value' => 'required|is_unique[uuid.value,id,{id}]',
        ]);

        $this->assertTrue($model->update($first, ['id' => $first->getValue(), 'value' => 'first'])); // @phpstan-ignore codeigniter.modelFieldNotAllowed (id feeds the {id} placeholder)
        $this->assertFalse($model->update($second, ['id' => $second->getValue(), 'value' => 'first'])); // @phpstan-ignore codeigniter.modelFieldNotAllowed (id feeds the {id} placeholder)
        $this->assertArrayHasKey('value', $model->errors());
    }

    public function testBinaryKeyCastSupportsLockedRow(): void
    {
        if ($this->db->DBDriver === 'SQLite3') {
            $this->markTestSkipped('SQLite3 does not support lockForUpdate().');
        }

        $this->createUuidTable();
        $model = $this->createModel(UUIDPkeyModel::class);
        $id    = $model->insert(new UUID(['id' => '550e8400-e29b-41d4-a716-446655440000', 'value' => 'locked']));

        $this->assertSame('locked', $model->withLockedRow($id, static fn (UUID $row): string => $row->value));
        $this->assertFalse($this->db->inTransaction());
    }

    private function createUuidTable(bool $variableLength = false): void
    {
        $forge = Database::forge($this->DBGroup);
        $forge->dropTable('uuid', true);
        $forge->addField([
            'id' => match ($this->db->DBDriver) {
                'Postgre' => ['type' => 'BYTEA'],
                'SQLite3' => ['type' => 'BLOB'],
                'OCI8'    => ['type' => 'RAW', 'constraint' => 16],
                default   => ['type' => $variableLength ? 'VARBINARY' : 'BINARY', 'constraint' => 16],
            },
            'value' => ['type' => 'VARCHAR', 'constraint' => 400, 'null' => true],
        ])->addKey('id', true)->createTable('uuid', true);
    }

    public function testUseAutoIncrementSetToFalseUpdate(): void
    {
        $key = 'key';

        $update = [
            'value' => 'some different value',
        ];

        $this->createModel(WithoutAutoIncrementModel::class)->update($key, $update);
        $this->seeInDatabase('without_auto_increment', ['key' => $key, 'value' => $update['value']]);
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/4087
     */
    public function testUpdateWithSetAndEscape(): void
    {
        $userData = [
            'name' => 'Scott',
        ];

        $this->createModel(UserModel::class);

        $this->assertTrue($this->model->set('country', '2+2', false)->set('email', '1+1')->update(1, $userData));

        $this->seeInDatabase('user', [
            'name'    => 'Scott',
            'country' => '4',
            'email'   => '1+1',
        ]);
    }

    /**
     * @param bool|int|string|null $id
     * @param class-string         $exception
     */
    #[DataProvider('provideUpdateThrowDatabaseExceptionWithoutWhereClause')]
    public function testUpdateThrowDatabaseExceptionWithoutWhereClause($id, string $exception, string $exceptionMessage): void
    {
        $this->expectException($exception);
        $this->expectExceptionMessage($exceptionMessage);

        // $useSoftDeletes = false
        $this->createModel(JobModel::class);

        $this->model->update($id, ['name' => 'Foo Bar']);
    }

    /**
     * @return iterable<string, array{mixed, class-string, string}>
     */
    public static function provideUpdateThrowDatabaseExceptionWithoutWhereClause(): iterable
    {
        yield from [
            'null' => [
                null,
                DatabaseException::class,
                'Updates are not allowed unless they contain a "where" or "like" clause.',
            ],
            'false' => [
                false,
                InvalidArgumentException::class,
                'Invalid primary key: boolean false is not allowed.',
            ],
            'true' => [
                true,
                InvalidArgumentException::class,
                'Invalid primary key: boolean true is not allowed.',
            ],
            '0 integer' => [
                0,
                InvalidArgumentException::class,
                'Invalid primary key: 0 is not allowed.',
            ],
            "'0' string" => [
                '0',
                InvalidArgumentException::class,
                "Invalid primary key: '0' is not allowed.",
            ],
            'empty string' => [
                '',
                InvalidArgumentException::class,
                "Invalid primary key: '' is not allowed.",
            ],
            'empty array' => [
                [],
                InvalidArgumentException::class,
                'Invalid primary key: cannot be an empty array.',
            ],
            'nested array' => [
                [[1, 2]],
                InvalidArgumentException::class,
                'Invalid primary key at index 0: nested arrays are not allowed.',
            ],
            'array with null' => [
                [1, null, 3],
                InvalidArgumentException::class,
                'Invalid primary key: NULL is not allowed.',
            ],
            'array with 0' => [
                [1, 0, 3],
                InvalidArgumentException::class,
                'Invalid primary key: 0 is not allowed.',
            ],
            "array with '0'" => [
                [1, '0', 3],
                InvalidArgumentException::class,
                "Invalid primary key: '0' is not allowed.",
            ],
            'array with empty string' => [
                [1, '', 3],
                InvalidArgumentException::class,
                "Invalid primary key: '' is not allowed.",
            ],
            'array with boolean' => [
                [1, false, 3],
                InvalidArgumentException::class,
                'Invalid primary key: boolean false is not allowed.',
            ],
        ];
    }

    public function testUpdateEntityUpdateOnlyChangedFalse(): void
    {
        $model = new class () extends UserTimestampModel {
            protected $returnType             = User::class;
            protected bool $updateOnlyChanged = false;
        };

        $user           = $model->find(1);
        $updateAtBefore = $user->updated_at;
        $this->assertInstanceOf(User::class, $user);

        // updates the Entity without changes.
        $result = $model->update(1, $user);

        $user          = $model->find(1);
        $updateAtAfter = $user->updated_at;

        $this->assertTrue($result);
        $this->assertNotSame($updateAtBefore, $updateAtAfter);
    }

    /**
     * @param array<string, mixed> $selectedMember
     * @param array<string, mixed> $updatedMember
     */
    #[DataProvider('provideUpdateOnlyChangedAndMergeAttributesOnInjectFlags')]
    public function testUpdateOnlyChangedAndMergeAttributesOnInjectFlags(UserModel $model, array $selectedMember, array $updatedMember): void
    {
        $member = $model->select('id, name')
            ->select('\'new property\' AS ' . $model->db->escapeIdentifier('virtual'), false)
            ->find(1);

        $this->assertInstanceOf(Member::class, $member);
        $this->assertSame($selectedMember, $member->toRawArray());

        $this->assertSame('new property', $member->virtual);

        $member->name = 'Truman Burbank';
        $result       = $model->update(1, $member);

        $this->assertTrue($result);
        $memberSilentOverwrite = $model->find(1);

        $this->assertSame($updatedMember, $memberSilentOverwrite->toRawArray());
    }

    /**
     * @return iterable<string, array{0: UserModel, 1: array<string, mixed>, 2: array<string, mixed>}>
     */
    public static function provideUpdateOnlyChangedAndMergeAttributesOnInjectFlags(): iterable
    {
        yield 'updateOnlyChanged=true and mergeAttributesOnInject=false' => [
            new class () extends UserModel {
                protected $returnType             = Member::class;
                protected bool $updateOnlyChanged = true;
                protected array $casts            = [
                    'id' => '?int',
                ];
            },
            [
                'id'      => 1,
                'name'    => 'Derek Jones',
                'virtual' => 'new property',
            ],
            [
                'id'         => 1,
                'name'       => 'Truman Burbank',
                'email'      => 'derek@world.com',
                'country'    => 'US',
                'created_at' => null,
                'updated_at' => null,
                'deleted_at' => null,
            ],
        ];

        yield 'updateOnlyChanged=true and mergeAttributesOnInject=true' => [
            new class () extends UserModel {
                protected $returnType             = MemberStrict::class;
                protected bool $updateOnlyChanged = true;
                protected array $casts            = [
                    'id' => '?int',
                ];
            },
            [
                'id'         => 1,
                'name'       => 'Derek Jones',
                'email'      => 'unknown',
                'country'    => 'unknown',
                'created_at' => '2026-11-10 14:50:00',
                'updated_at' => '2026-11-10 14:50:00',
                'deleted_at' => null,
                'profile'    => 'profile',
                'virtual'    => 'new property',
            ],
            [
                'id'         => 1,
                'name'       => 'Truman Burbank',
                'email'      => 'derek@world.com',
                'country'    => 'US',
                'created_at' => null,
                'updated_at' => null,
                'deleted_at' => null,
                'profile'    => 'profile',
            ],
        ];

        yield 'updateOnlyChanged=false and mergeAttributesOnInject=false' => [
            new class () extends UserModel {
                protected $returnType             = Member::class;
                protected bool $updateOnlyChanged = false;
                protected array $casts            = [
                    'id' => '?int',
                ];
            },
            [
                'id'      => 1,
                'name'    => 'Derek Jones',
                'virtual' => 'new property',
            ],
            [
                'id'         => 1,
                'name'       => 'Truman Burbank',
                'email'      => 'derek@world.com',
                'country'    => 'US',
                'created_at' => null,
                'updated_at' => null,
                'deleted_at' => null,
            ],
        ];

        yield 'updateOnlyChanged=false and mergeAttributesOnInject=true' => [
            new class () extends UserModel {
                protected $returnType             = MemberStrict::class;
                protected bool $updateOnlyChanged = false;
                protected array $casts            = [
                    'id' => '?int',
                ];
            },
            [
                'id'         => 1,
                'name'       => 'Derek Jones',
                'email'      => 'unknown',
                'country'    => 'unknown',
                'created_at' => '2026-11-10 14:50:00',
                'updated_at' => '2026-11-10 14:50:00',
                'deleted_at' => null,
                'profile'    => 'profile',
                'virtual'    => 'new property',
            ],
            [
                'id'         => 1,
                'name'       => 'Truman Burbank',
                'email'      => 'unknown',
                'country'    => 'unknown',
                'created_at' => null,
                'updated_at' => null,
                'deleted_at' => null,
                'profile'    => 'profile',
            ],
        ];

        yield 'An exceptional case: updateOnlyChanged=true and mergeAttributesOnInject=true with cleanValidationRules=false' => [
            new class () extends UserModel {
                protected $returnType             = MemberStrict::class;
                protected bool $updateOnlyChanged = true;
                protected array $casts            = [
                    'id' => '?int',
                ];
                protected $skipValidation       = false;
                protected $cleanValidationRules = false;
                protected $validationRules      = [
                    'id'   => 'integer',
                    'name' => 'string',
                ];
            },
            [
                'id'         => 1,
                'name'       => 'Derek Jones',
                'email'      => 'unknown',
                'country'    => 'unknown',
                'created_at' => '2026-11-10 14:50:00',
                'updated_at' => '2026-11-10 14:50:00',
                'deleted_at' => null,
                'profile'    => 'profile',
                'virtual'    => 'new property',
            ],
            [
                'id'         => 1,
                'name'       => 'Truman Burbank',
                'email'      => 'unknown',
                'country'    => 'unknown',
                'created_at' => null,
                'updated_at' => null,
                'deleted_at' => null,
                'profile'    => 'profile',
            ],
        ];
    }

    public function testUpdateBatchWithCasts(): void
    {
        $this->createModel(UserCastsTimestampModel::class);

        $rows = $this->db->table('user')->limit(2)->orderBy('id', 'asc')->get()->getResultArray();

        $this->assertNotEmpty($rows);
        $this->assertCount(2, $rows);

        $row1 = $rows[0];
        $row2 = $rows[1];

        $this->assertNotNull($row1);
        $this->assertNotNull($row2);

        $updateData = [
            [
                'id'    => $row1['id'],
                'email' => [
                    'personal' => 'email1.new@country.com',
                    'work'     => 'email1.new@company.com',
                ],
            ],
            [
                'id'    => $row2['id'],
                'email' => [
                    'personal' => 'email2.new@country.com',
                    'work'     => 'email2.new@company.com',
                ],
            ],
        ];

        $numRows = $this->model->updateBatch($updateData, 'id');
        $this->assertSame(2, $numRows);

        $this->seeInDatabase('user', ['email' => json_encode($updateData[0]['email'])]);
        $this->seeInDatabase('user', ['email' => json_encode($updateData[1]['email'])]);
    }
}
