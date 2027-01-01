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

namespace CodeIgniter\Validation\StrictRules;

use CodeIgniter\Database\BinaryValue;
use CodeIgniter\Exceptions\InvalidArgumentException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Validation\Rules as NonStrictRules;
use CodeIgniter\Validation\Validation;
use Config\Database;
use LogicException;
use Override;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\Validation\TestRules;

/**
 * @internal
 *
 * @no-final
 */
#[Group('DatabaseLive')]
class DatabaseRelatedRulesTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected Validation $validation;

    /**
     * @var array{
     *   ruleSets: list<class-string>,
     *   groupA: array<string, string>,
     *   groupA_errors: array<string, array<string, string>>,
     * }
     */
    protected array $config = [
        'ruleSets' => [
            Rules::class,
            FormatRules::class,
            FileRules::class,
            CreditCardRules::class,
            TestRules::class,
        ],
        'groupA' => [
            'foo' => 'required|min_length[5]',
        ],
        'groupA_errors' => [
            'foo' => [
                'min_length' => 'Shame, shame. Too short.',
            ],
        ],
    ];

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->validation = new Validation((object) $this->config, service('renderer'));
        $this->validation->reset();
    }

    protected function createRules(): NonStrictRules|Rules
    {
        return new Rules();
    }

    public function testUniqueRulesAcceptBinaryValue(): void
    {
        if ($this->db->DBDriver === 'OCI8') {
            $this->markTestSkipped('Oracle LOB equality requires DBMS_LOB.COMPARE.');
        }

        $stored  = new BinaryValue("a'\0b");
        $missing = new BinaryValue("a'\0c");
        $this->hasInDatabase('type_test', ['type_blob' => $stored]);

        foreach ([[$stored, false, true], [$missing, true, false]] as [$value, $unique, $exists]) {
            $this->validation->reset();
            $this->validation->setRules(['blob' => 'is_unique[type_test.type_blob]']);
            $this->assertSame($unique, $this->validation->run(['blob' => $value]));

            $this->validation->reset();
            $this->validation->setRules(['blob' => 'is_not_unique[type_test.type_blob]']);
            $this->assertSame($exists, $this->validation->run(['blob' => $value]));
        }
    }

    public function testUniqueRulesResolveBinaryPlaceholder(): void
    {
        if ($this->db->DBDriver === 'OCI8') {
            $this->markTestSkipped('Oracle LOB equality requires DBMS_LOB.COMPARE.');
        }

        $own   = new BinaryValue("own,]\0");
        $other = new BinaryValue("other\0");
        $this->hasInDatabase('type_test', ['type_varchar' => 'taken', 'type_blob' => $own]);

        $run = function (string $rule, BinaryValue $key, string $field = 'key'): bool {
            $this->validation->reset();
            $this->validation->setRules(['name' => $rule, $field => 'required|max_length[16]']);

            return $this->validation->run(['name' => 'taken', $field => $key]);
        };

        // The row that holds the value is ignored only by its own key.
        $this->assertTrue($run('is_unique[type_test.type_varchar,type_blob,{key}]', $own));
        $this->assertFalse($run('is_unique[type_test.type_varchar,type_blob,{key}]', $other));

        // The value exists only together with its own key.
        $this->assertTrue($run('is_not_unique[type_test.type_varchar,type_blob,{key}]', $own));
        $this->assertFalse($run('is_not_unique[type_test.type_varchar,type_blob,{key}]', $other));

        $this->assertTrue($run('is_unique[type_test.type_varchar,type_blob,{user-id}]', $own, 'user-id'));
        $this->assertTrue($run('is_not_unique[type_test.type_varchar,type_blob,{user-id}]', $own, 'user-id'));
    }

    public function testInvalidBinaryPlaceholderIsNotUsedInUniqueQueries(): void
    {
        if ($this->db->DBDriver === 'OCI8') {
            $this->markTestSkipped('Oracle LOB equality requires DBMS_LOB.COMPARE.');
        }

        $own = new BinaryValue("a\0b");
        $this->hasInDatabase('type_test', ['type_varchar' => 'taken', 'type_blob' => $own]);

        $this->validation->setRules([
            'name' => 'is_unique[type_test.type_varchar,type_blob,{key}]',
            'key'  => 'exact_length[2]',
        ]);
        $this->assertFalse($this->validation->run(['name' => 'taken', 'key' => $own]));
        $this->assertArrayHasKey('key', $this->validation->getErrors());
        $this->assertArrayHasKey('name', $this->validation->getErrors());

        $this->validation->reset()->setRules([
            'key'  => 'exact_length[2]',
            'name' => 'is_not_unique[type_test.type_varchar,type_blob,{key}]',
        ]);
        $this->assertFalse($this->validation->run(['name' => 'taken', 'key' => new BinaryValue('other')]));
        $this->assertSame(['key'], array_keys($this->validation->getErrors()));
    }

    public function testIsUniqueFalse(): void
    {
        Database::connect()
            ->table('user')
            ->insert([
                'name'    => 'Derek Travis',
                'email'   => 'derek@world.com',
                'country' => 'Elbonia',
            ]);

        $data = ['email' => 'derek@world.com'];
        $this->validation->setRules(['email' => 'is_unique[user.email]']);
        $this->assertFalse($this->validation->run($data));
    }

    public function testIsUniqueTrue(): void
    {
        $data = ['email' => 'derek@world.co.uk'];
        $this->validation->setRules(['email' => 'is_unique[user.email]']);
        $this->assertTrue($this->validation->run($data));
    }

    public function testIsUniqueWithDBConnection(): void
    {
        $db = db_connect();
        $this->validation->setRules(['email' => 'is_unique[user.email]']);

        $data   = ['email' => 'derek@world.co.uk'];
        $result = $this->validation->run($data, null, $db);

        $this->assertTrue($result);
    }

    public function testIsUniqueWithDBConnectionAsParameter(): void
    {
        $this->validation->setRules(['email' => 'is_unique[tests.user.email]']);

        $data = ['email' => 'derek@world.co.uk'];

        $result = $this->validation->run($data);

        $this->assertTrue($result);
    }

    public function testIsUniqueWrongParametersThrowInvalidArgumentException(): void
    {
        $this->validation->setRules(['email' => 'is_unique[invalid_parameters]']);

        $data = ['email' => 'derek@world.co.uk'];

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The field must be in the format "table.field" or "dbGroup.table.field".');

        $this->validation->run($data);
    }

    public function testIsUniqueWithInvalidDBGroup(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('"invalidGroup" is not a valid database connection group');

        $this->validation->setRules(['email' => 'is_unique[user.email]']);
        $data = ['email' => 'derek@world.co.uk'];
        $this->assertTrue($this->validation->run($data, null, 'invalidGroup'));
    }

    public function testIsUniqueWithIgnoreValue(): void
    {
        $db = Database::connect();
        $db
            ->table('user')
            ->insert([
                'name'    => 'Developer A',
                'email'   => 'deva@example.com',
                'country' => 'Elbonia',
            ]);
        $row = $db->table('user')
            ->limit(1)
            ->get()
            ->getRow();

        $data = ['email' => 'derek@world.co.uk'];
        $this->validation->setRules(['email' => "is_unique[user.email,id,{$row->id}]"]);
        $this->assertTrue($this->validation->run($data));
    }

    public function testIsUniqueWithIgnoreValuePlaceholder(): void
    {
        $this->hasInDatabase('user', [
            'name'    => 'Derek',
            'email'   => 'derek@world.co.uk',
            'country' => 'GB',
        ]);

        $row = Database::connect()
            ->table('user')
            ->limit(1)
            ->get()
            ->getRow();

        $data = [
            'id'    => $row->id,
            'email' => 'derek@world.co.uk',
        ];

        $this->validation->setRules([
            'id'    => 'is_natural_no_zero',
            'email' => 'is_unique[user.email,id,{id}]',
        ]);
        $this->assertTrue($this->validation->run($data));
    }

    public function testIsUniqueWithPlaceholderAndNoValidationRulesForIt(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('No validation rules for the placeholder: "id". You must set the validation rules for the field.');

        $this->hasInDatabase('user', [
            'name'    => 'Derek',
            'email'   => 'derek@world.co.uk',
            'country' => 'GB',
        ]);

        $row = Database::connect()
            ->table('user')
            ->limit(1)
            ->get()
            ->getRow();

        $data = [
            'id'    => $row->id,
            'email' => 'derek@world.co.uk',
        ];

        $this->validation->setRules([
            'email' => 'is_unique[user.email,id,{id}]',
        ]);
        $this->validation->run($data);
    }

    public function testIsUniqueByManualRun(): void
    {
        Database::connect()
            ->table('user')
            ->insert([
                'name'    => 'Developer A',
                'email'   => 'deva@example.com',
                'country' => 'Elbonia',
            ]);

        $this->assertFalse($this->createRules()->is_unique('deva@example.com', 'user.email,id,{id}', []));
    }

    public function testIsUniqueIntValueByManualRun(): void
    {
        Database::connect()
            ->table('user')
            ->insert([
                'name'    => 'Developer A',
                'email'   => 'deva@example.com',
                'country' => 'Elbonia',
            ]);

        $result = $this->createRules()->is_unique(1, 'user.id', []);

        $this->assertFalse($result);
    }

    public function testIsNotUniqueFalse(): void
    {
        Database::connect()
            ->table('user')
            ->insert([
                'name'    => 'Derek Travis',
                'email'   => 'derek@world.com',
                'country' => 'Elbonia',
            ]);

        $data = ['email' => 'derek1@world.com'];
        $this->validation->setRules(['email' => 'is_not_unique[user.email]']);
        $this->assertFalse($this->validation->run($data));
    }

    public function testIsNotUniqueTrue(): void
    {
        Database::connect()
            ->table('user')
            ->insert([
                'name'    => 'Derek Travis',
                'email'   => 'derek@world.com',
                'country' => 'Elbonia',
            ]);

        $data = ['email' => 'derek@world.com'];
        $this->validation->setRules(['email' => 'is_not_unique[user.email]']);
        $this->assertTrue($this->validation->run($data));
    }

    public function testIsNotUniqueIgnoresParams(): void
    {
        $db = Database::connect();
        $db->table('user')
            ->insert([
                'name'    => 'Developer A',
                'email'   => 'deva@example.com',
                'country' => 'Elbonia',
            ]);

        $row = $db->table('user')
            ->limit(1)
            ->get()
            ->getRow();

        $data = ['email' => 'derek@world.co.uk'];
        $this->validation->setRules(['email' => "is_not_unique[user.email,id,{$row->id}]"]);
        $this->assertFalse($this->validation->run($data));
    }

    public function testIsNotUniqueIgnoresParamsPlaceholders(): void
    {
        $this->hasInDatabase('user', [
            'name'    => 'Derek',
            'email'   => 'derek@world.co.uk',
            'country' => 'GB',
        ]);

        $row = Database::connect()
            ->table('user')
            ->limit(1)
            ->get()
            ->getRow();

        $data = [
            'id'    => $row->id,
            'email' => 'derek@world.co.uk',
        ];
        $this->validation->setRules([
            'id'    => 'is_natural_no_zero',
            'email' => 'is_not_unique[user.email,id,{id}]',
        ]);
        $this->assertTrue($this->validation->run($data));
    }

    public function testIsNotUniqueByManualRun(): void
    {
        Database::connect()
            ->table('user')
            ->insert([
                'name'    => 'Developer A',
                'email'   => 'deva@example.com',
                'country' => 'Elbonia',
            ]);

        $this->assertTrue($this->createRules()->is_not_unique('deva@example.com', 'user.email,id,{id}', []));
    }

    public function testIsNotUniqueWithDBConnectionAsParameter(): void
    {
        Database::connect()
            ->table('user')
            ->insert([
                'name'    => 'Derek Travis',
                'email'   => 'derek@world.com',
                'country' => 'Elbonia',
            ]);

        $data = ['email' => 'derek@world.com'];
        $this->validation->setRules(['email' => 'is_not_unique[tests.user.email]']);
        $this->assertTrue($this->validation->run($data));
    }

    public function testIsNotUniqueWrongParametersThrowInvalidArgumentException(): void
    {
        $this->validation->setRules(['email' => 'is_not_unique[invalid_parameters]']);

        $data = ['email' => 'derek@world.co.uk'];

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The field must be in the format "table.field" or "dbGroup.table.field".');

        $this->validation->run($data);
    }
}
