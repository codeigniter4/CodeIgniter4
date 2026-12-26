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
use CodeIgniter\Database\Exceptions\DataException;
use CodeIgniter\Entity\Entity;
use CodeIgniter\Model;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\Database\BinaryTestRowsTrait;

/**
 * @internal
 */
#[Group('DatabaseLive')]
final class BinaryCastModelTest extends LiveModelTestCase
{
    use BinaryTestRowsTrait;

    #[DataProvider('provideCastReadsAndWritesModelValues')]
    public function testCastReadsAndWritesModelValues(?string $bytes, string $returnType): void
    {
        $model = $this->binaryModel()->setAllowedFields(['type_blob']);
        $id    = $model->insert(['type_blob' => $bytes]);
        $this->assertIsInt($id);
        $this->insertedIds[] = $id;
        $row                 = $returnType === 'array' ? $model->find($id) : $model->asObject($returnType)->find($id);

        if (is_array($row)) {
            $this->assertSame($bytes, $row['type_blob']);
            $row['type_blob'] = "changed\0\xff";
        } else {
            $this->assertIsObject($row);
            $this->assertSame($bytes, $row->type_blob);
            $row->type_blob = "changed\0\xff";
        }

        $this->assertTrue($model->save($row));
        $saved = $model->find($id);
        $this->assertArrayHasKey('type_blob', $saved, 'Existing keys are: ' . implode(', ', array_keys($saved)));
        $this->assertSame("changed\0\xff", $saved['type_blob']);
    }

    /**
     * @return iterable<string, array{?string, string}>
     */
    public static function provideCastReadsAndWritesModelValues(): iterable
    {
        foreach (['array', 'object', Entity::class] as $returnType) {
            foreach ([null, '', '123', "a\0\xff", str_repeat('bytes', 12000)] as $index => $bytes) {
                yield $returnType . '-' . $index => [$bytes, $returnType];
            }
        }
    }

    public function testCastSupportsBinaryValuesAndBatchOperations(): void
    {
        $model = $this->binaryModel();
        $this->useExplicitIds(90020, 90021);

        // Batch data is embedded as literals, which Oracle limits to non-empty RAW values of 2000 bytes.
        $oracle = $this->db->DBDriver === 'OCI8';
        $short  = $oracle ? "\0" : '';
        $long   = str_repeat('large', $oracle ? 400 : 12000);

        $this->assertSame(2, $model->insertBatch([
            ['id' => 90020, 'type_blob' => new BinaryValue($short)],
            ['id' => 90021, 'type_blob' => "a\0b"],
        ]));
        $this->assertSame($short, $model->find(90020)['type_blob']);
        $this->assertSame("a\0b", $model->find(90021)['type_blob']);
        $this->assertSame(2, $model->updateBatch([
            new Entity(['id' => 90020, 'type_blob' => $long]),
            new Entity(['id' => 90021, 'type_blob' => null]),
        ], 'id'));
        $this->assertSame($long, $model->find(90020)['type_blob']);
        $this->assertNull($model->find(90021)['type_blob']);
    }

    public function testChunkReadersReturnDriverValues(): void
    {
        $model = $this->binaryModel();
        $this->useExplicitIds(90020, 90021);
        $model->insert(['id' => 90020, 'type_blob' => "a\0b"]);
        $model->insert(['id' => 90021, 'type_blob' => '']);

        foreach (['chunk', 'chunkById'] as $method) {
            $values = [];
            $model->whereIn('id', $this->insertedIds)->{$method}(1, function (array $row) use (&$values): void {
                $this->assertNotInstanceOf(BinaryValue::class, $row['type_blob']);
                $values[] = $this->db->decodeBinary($row['type_blob']);
            });
            $this->assertSame(["a\0b", ''], $values);
        }
    }

    public function testValidationRulesReceiveBinaryValues(): void
    {
        $model = $this->binaryModel();
        $this->useExplicitIds(90020, 90021);
        // Oracle cannot compare LOB values with the equality used by is_unique.
        $unique = $this->db->DBDriver === 'OCI8' ? '' : '|is_unique[type_test.type_blob]';
        $model->setValidationRules(['type_blob' => 'required|exact_length[3]' . $unique]);

        $this->assertNotFalse($model->insert(['id' => 90020, 'type_blob' => "a\0b"]));
        $this->assertFalse($model->insert(['id' => 90021, 'type_blob' => "long\0"]));
        $this->assertArrayHasKey('type_blob', $model->errors());
        $this->assertFalse($model->insert(['id' => 90021, 'type_blob' => '']));

        if ($unique !== '') {
            $this->assertFalse($model->insert(['id' => 90021, 'type_blob' => "a\0b"]));
        }

        $this->assertNotFalse($model->insert(['id' => 90021, 'type_blob' => "c\0d"]));
        $this->assertSame("c\0d", $model->find(90021)['type_blob']);
    }

    public function testCallbackSetsBinaryValue(): void
    {
        $this->useExplicitIds(90020);
        $model = new class ($this->db) extends Model {
            protected $table         = 'type_test';
            protected $allowedFields = ['id', 'type_blob'];
            protected array $casts   = ['id' => 'int', 'type_blob' => '?binary']; // @phpstan-ignore codeigniter.castHandlerNotRegistered (binary is registered in DataCaster; phpstan-codeigniter's built-in list predates it.)
            protected $beforeInsert  = ['generateBlob'];

            /**
             * @param array{data: array<string, mixed>} $data
             *
             * @return array{data: array<string, mixed>}
             */
            protected function generateBlob(array $data): array
            {
                $data['data']['type_blob'] ??= new BinaryValue("generated\0");

                return $data;
            }
        };

        $this->assertNotFalse($model->insert(['id' => 90020]));
        $this->assertSame("generated\0", $model->find(90020)['type_blob']);
    }

    public function testReplaceCastsBinaryDataBeforeValidation(): void
    {
        $model = $this->binaryModel();
        $this->useExplicitIds(90020);
        $model->insert(['id' => 90020, 'type_blob' => 'before']);
        $model->setValidationRules(['type_blob' => 'exact_length[4]']);

        $this->assertNotFalse($model->replace(['id' => 90020, 'type_blob' => "a\0ą"]));
        $this->assertSame("a\0ą", $model->find(90020)['type_blob']);
    }

    public function testCallbackCanClearNullableBinaryField(): void
    {
        $model = $this->binaryModel();
        $this->useExplicitIds(90020);
        $model->insert(['id' => 90020, 'type_blob' => 'before']);
        $this->setPrivateProperty($model, 'beforeUpdate', ['clearBlob']);

        $this->assertTrue($model->update(90020, ['type_blob' => 'input']));
        $this->assertNull($model->find(90020)['type_blob']);
    }

    public function testFirstOrInsertFindsNonKeyBinaryField(): void
    {
        if ($this->db->DBDriver === 'OCI8') {
            $this->markTestSkipped('Oracle LOB equality requires DBMS_LOB.COMPARE.');
        }

        $model = $this->binaryModel();
        $this->useExplicitIds(90020, 90021);
        $model->insert(['id' => 90020, 'type_blob' => "match\0"]);
        $row = $model->firstOrInsert(['type_blob' => "match\0"], ['id' => 90021]);

        $this->assertIsArray($row);
        $this->assertArrayHasKey('id', $row, 'Existing keys are: ' . implode(', ', array_keys($row)));
        $this->assertSame(90020, $row['id']);
        $this->dontSeeInDatabase('type_test', ['id' => 90021]);
    }

    /**
     * @param 'insert'|'insertBatch'|'update'|'updateBatch' $method
     */
    #[DataProvider('provideCallbackCannotWritePlainBytes')]
    public function testCallbackCannotWritePlainBytes(string $method): void
    {
        $model = $this->binaryModel();
        $this->useExplicitIds(90020, 90021);
        $model->insert(['id' => 90020, 'type_blob' => 'before']);
        $this->setPrivateProperty($model, 'before' . ucfirst($method), ['writeBytes']);
        $row = ['id' => 90021, 'type_blob' => 'input'];

        try {
            match ($method) {
                'insert'      => $model->insert($row),
                'insertBatch' => $model->insertBatch([$row]),
                'update'      => $model->update(90020, ['type_blob' => 'input']),
                'updateBatch' => $model->updateBatch([['id' => 90020, 'type_blob' => 'input']], 'id'),
            };
            $this->fail('Expected an exception before writing plain bytes.');
        } catch (DataException $e) {
            $this->assertStringContainsString('type_blob', $e->getMessage());
            $this->assertStringContainsString('BinaryValue', $e->getMessage());
        }

        $this->assertSame('before', $model->find(90020)['type_blob']);
        $this->assertNull($model->find(90021));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideCallbackCannotWritePlainBytes(): iterable
    {
        foreach (['insert', 'insertBatch', 'update', 'updateBatch'] as $method) {
            yield $method => [$method];
        }
    }

    private function binaryModel(): Model
    {
        return new class ($this->db) extends Model {
            protected $table         = 'type_test';
            protected $allowedFields = ['id', 'type_blob'];
            protected array $casts   = ['id' => 'int', 'type_blob' => '?binary']; // @phpstan-ignore codeigniter.castHandlerNotRegistered (binary is registered in DataCaster; phpstan-codeigniter's built-in list predates it.)

            /**
             * @param array<string, mixed> $event
             *
             * @return array<string, mixed>
             */
            protected function writeBytes(array $event): array
            {
                if (isset($event['data'][0])) {
                    $event['data'][0]['type_blob'] = "y\0z";
                } else {
                    $event['data']['type_blob'] = "y\0z";
                }

                return $event;
            }

            /**
             * @param array<string, mixed> $event
             *
             * @return array<string, mixed>
             */
            protected function clearBlob(array $event): array
            {
                $event['data']['type_blob'] = null;

                return $event;
            }
        };
    }
}
