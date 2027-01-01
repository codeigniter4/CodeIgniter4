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

namespace Tests\Support\Database;

use Override;

/**
 * Tracks rows in type_test for the binary database and model tests.
 */
trait BinaryTestRowsTrait
{
    /**
     * @var list<int>
     */
    private array $insertedIds = [];

    private ?string $identityInsertTable = null;

    private function useExplicitIds(int ...$ids): void
    {
        $this->insertedIds = $ids;

        if ($this->db->DBDriver === 'SQLSRV') {
            $this->identityInsertTable = $this->db->protectIdentifiers('type_test', true);
            $this->db->query('SET IDENTITY_INSERT ' . $this->identityInsertTable . ' ON');
        }
    }

    #[Override]
    protected function tearDown(): void
    {
        try {
            if ($this->identityInsertTable !== null) {
                $this->db->query('SET IDENTITY_INSERT ' . $this->identityInsertTable . ' OFF');
            }

            if ($this->insertedIds !== []) {
                $this->db->table('type_test')->whereIn('id', $this->insertedIds)->delete();
            }
        } finally {
            parent::tearDown();
        }
    }
}
