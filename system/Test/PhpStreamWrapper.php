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

/**
 * StreamWrapper for php protocol
 *
 * This class is used for mocking `php://stdin`.
 *
 * See https://www.php.net/manual/en/class.streamwrapper.php
 */
final class PhpStreamWrapper
{
    /**
     * @var resource|null
     */
    public $context;

    private static string $content = '';
    private int $position          = 0;

    /**
     * @return void
     */
    public static function setContent(string $content)
    {
        self::$content = $content;
    }

    /**
     * @return void
     */
    public static function register()
    {
        stream_wrapper_unregister('php');
        stream_wrapper_register('php', self::class);
    }

    /**
     * @return void
     */
    public static function restore()
    {
        stream_wrapper_restore('php');
    }

    public function stream_open(): bool
    {
        return true;
    }

    /**
     * Returns `false`, since the stream has no descriptor.
     */
    public function stream_cast(): false
    {
        return false;
    }

    /**
     * @return string
     */
    public function stream_read(int $count)
    {
        $return = substr(self::$content, $this->position, $count);
        $this->position += strlen($return);

        return $return;
    }

    /**
     * @return array{}
     */
    public function stream_stat(): array
    {
        return [];
    }

    public function stream_eof(): bool
    {
        return $this->position >= strlen(self::$content);
    }
}
