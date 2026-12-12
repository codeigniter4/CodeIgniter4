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

namespace CodeIgniter\Database\OCI8;

use CodeIgniter\Database\BaseResult;
use CodeIgniter\Entity\Entity;
use Override;
use stdClass;

/**
 * Result for OCI8
 *
 * @extends BaseResult<resource, resource>
 */
class Result extends BaseResult
{
    #[Override]
    public function getFieldCount(): int
    {
        return oci_num_fields($this->resultID);
    }

    #[Override]
    public function getFieldNames(): array
    {
        return array_map(fn ($fieldIndex): false|string => oci_field_name($this->resultID, $fieldIndex), range(1, $this->getFieldCount()));
    }

    #[Override]
    public function getFieldData(): array
    {
        return array_map(fn ($fieldIndex): stdClass => (object) [
            'name'       => oci_field_name($this->resultID, $fieldIndex),
            'type'       => oci_field_type($this->resultID, $fieldIndex),
            'max_length' => oci_field_size($this->resultID, $fieldIndex),
        ], range(1, $this->getFieldCount()));
    }

    #[Override]
    public function freeResult(): void
    {
        if (is_resource($this->resultID)) {
            oci_free_statement($this->resultID);
            $this->resultID = false;
        }
    }

    /**
     * @return false
     */
    #[Override]
    public function dataSeek(int $n = 0): bool
    {
        // We can't support data seek by oci
        return false;
    }

    /**
     * @return array<string, mixed>|false
     */
    #[Override]
    protected function fetchAssoc(): array|false
    {
        return oci_fetch_assoc($this->resultID);
    }

    #[Override]
    protected function fetchObject(string $className = stdClass::class)
    {
        $row = oci_fetch_object($this->resultID);

        if ($className === 'stdClass' || ! $row) {
            return $row;
        }
        if (is_subclass_of($className, Entity::class)) {
            return (new $className())->injectRawData((array) $row);
        }

        $instance = new $className();

        foreach (get_object_vars($row) as $key => $value) {
            $instance->{$key} = $value;
        }

        return $instance;
    }
}
