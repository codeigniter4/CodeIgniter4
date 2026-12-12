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

namespace CodeIgniter\Database;

use CodeIgniter\Database\MySQLi\Connection as MySQLiConnection;
use CodeIgniter\Database\OCI8\Connection as OCI8Connection;
use CodeIgniter\Database\Postgre\Connection as PostgreConnection;
use CodeIgniter\Database\SQLite3\Connection as SQLite3Connection;
use CodeIgniter\Database\SQLSRV\Connection as SQLSRVConnection;

/**
 * Finds SQL placeholders using the quoting rules of the active driver.
 *
 * @internal
 */
final readonly class SqlPlaceholderScanner
{
    public function __construct(private ConnectionInterface $db)
    {
    }

    /**
     * Returns the byte offsets of positional placeholders in SQL order.
     *
     * @return list<int>
     */
    public function findPositionalPlaceholders(string $sql): array
    {
        return array_column($this->findUnquotedPlaceholders($sql, '?', static fn (): string => '?'), 0);
    }

    /**
     * Finds placeholders outside quoted strings, identifiers and comments.
     *
     * @param callable(string, int): ?string $findPlaceholder
     *
     * @return list<array{int, string}>
     */
    public function findUnquotedPlaceholders(string $sql, string $start, callable $findPlaceholder): array
    {
        $isMySQL   = $this->db instanceof MySQLiConnection;
        $isSQLSRV  = $this->db instanceof SQLSRVConnection;
        $isPostgre = $this->db instanceof PostgreConnection;
        $isSQLite  = $this->db instanceof SQLite3Connection;
        $isOCI8    = $this->db instanceof OCI8Connection;

        // Backslash escapes matter only when there is a backslash in the SQL.
        $backslashEscapes = str_contains($sql, '\\')
            && $this->db instanceof BaseConnection
            && $this->db->escapeString('\\') !== '\\';

        // Multibyte characters matter only when there is a non-ASCII byte in the SQL.
        $multibyte = preg_match('/[\x80-\xff]/', $sql) === 1
            ? $this->getMultibyteCharPattern($isMySQL, $isPostgre)
            : null;

        $stop         = $start . strtolower($start) . strtoupper($start) . '\'"`-/#[$' . ($multibyte === null ? '' : implode('', array_map(chr(...), range(0x80, 0xFF))));
        $multibyteEnd = -1;
        $length       = strlen($sql);
        $matches      = [];
        $offset       = 0;

        while ($offset < $length) {
            $position = $offset + strcspn($sql, $stop, $offset);

            if ($position >= $length) {
                break;
            }

            $char = $sql[$position];
            $next = $sql[$position + 1] ?? '';
            $end  = $position + 1;

            if ($multibyte !== null && ord($char) >= 0x80) {
                $end          = $position + $this->getCharLength($sql, $position, $multibyte);
                $multibyteEnd = $end;
            } elseif (
                strcasecmp($char, $start) === 0
                && ($placeholder = $findPlaceholder($sql, $position)) !== null
            ) {
                $matches[] = [$position, $placeholder];
                $offset    = $position + strlen($placeholder);

                continue;
            } elseif (
                $char === "'" && $isOCI8
                && preg_match('/(?<![\w$#])[nN]?[qQ]\z/', substr($sql, max(0, $position - 3), min(3, $position))) === 1
                && preg_match('/\S/', $sql[$position + 1] ?? ' ') === 1
            ) {
                // Oracle alternative quoting: q'[...]', q'{...}', q'<...>', q'(...)' or q'X...X'
                $close = strpos($sql, strtr($sql[$position + 1], '[{<(', ']}>)') . "'", $position + 2);
                $end   = $close === false ? $length : $close + 2;
            } elseif ($char === "'") {
                // PostgreSQL E'...' strings always use backslash escapes.
                $isEscapeString = $isPostgre
                    && $position > 0
                    && $multibyteEnd !== $position
                    && ($sql[$position - 1] === 'E' || $sql[$position - 1] === 'e')
                    && ($position === 1 || preg_match('/[\w$\x80-\xff]/', $sql[$position - 2]) !== 1);

                $end = $this->findQuotedEnd($sql, $position, "'", $backslashEscapes || $isEscapeString, $multibyte);
            } elseif ($char === '"') {
                // Only MySQL uses "..." for strings; elsewhere it quotes
                // identifiers, in which a backslash is never an escape.
                $end = $this->findQuotedEnd($sql, $position, '"', $backslashEscapes && $isMySQL, $multibyte);
            } elseif ($char === '`') {
                $end = $this->findQuotedEnd($sql, $position, '`', false);
            } elseif ($char === '[' && ($isSQLSRV || $isSQLite)) {
                $end = $this->findQuotedEnd($sql, $position, ']', false);
            } elseif (
                $char === '$' && $isPostgre
                && ($position === 0 || preg_match('/[\w$\x80-\xff]/', $sql[$position - 1]) !== 1)
                && preg_match('/\G\$(?:[A-Za-z_\x80-\xff][\w\x80-\xff]*)?\$/', $sql, $match, 0, $position) === 1
            ) {
                // PostgreSQL dollar-quoted strings: $$...$$ or $tag$...$tag$
                $close = strpos($sql, $match[0], $position + strlen($match[0]));
                $end   = $close === false ? $length : $close + strlen($match[0]);
            } elseif (
                ($char === '-' && $next === '-' && (! $isMySQL || ord($sql[$position + 2] ?? ' ') <= 32))
                || ($char === '#' && $isMySQL)
            ) {
                // MySQL requires whitespace after "--" and also supports "#" comments.
                // PostgreSQL and SQL Server also end line comments at a carriage return.
                $end = $position + strcspn($sql, $isPostgre || $isSQLSRV ? "\r\n" : "\n", $position);
            } elseif ($char === '/' && $next === '*' && (! $isMySQL || ($sql[$position + 2] ?? '') !== '!')) {
                // MySQL executes /*! ... */ comments, so they are not skipped.
                // PostgreSQL and SQL Server allow nested block comments.
                $end = $this->findCommentEnd($sql, $position, $isPostgre || $isSQLSRV);
            }

            $offset = $end;
        }

        return $matches;
    }

    /**
     * Returns a pattern matching one multibyte character for connection
     * charsets in which a trailing byte may be an ASCII byte, such as
     * a backslash, or null when the charset does not need it.
     */
    private function getMultibyteCharPattern(bool $isMySQL, bool $isPostgre): ?string
    {
        if (! $this->db instanceof BaseConnection) {
            return null;
        }

        // Same rules as my_ismbchar() in MySQL: invalid sequences are single bytes.
        if ($isMySQL) {
            return match (strtolower($this->db->charset)) {
                'big5'          => '/\G[\xa1-\xf9][\x40-\x7e\xa1-\xfe]/',
                'gbk'           => '/\G[\x81-\xfe][\x40-\x7e\x80-\xfe]/',
                'gb18030'       => '/\G[\x81-\xfe](?:[\x30-\x39][\x81-\xfe][\x30-\x39]|[\x40-\x7e\x80-\xfe])/',
                'cp932', 'sjis' => '/\G[\x81-\x9f\xe0-\xfc][\x40-\x7e\x80-\xfc]/',
                default         => null,
            };
        }

        // Same rules as pg_encoding_mblen() in libpq; PostgreSQL ignores case
        // and non-alphanumeric characters in encoding names.
        if ($isPostgre) {
            return match (strtolower((string) preg_replace('/[^A-Za-z0-9]/', '', $this->db->charset))) {
                'big5', 'win950', 'windows950', 'gbk', 'win936', 'windows936'         => '/\G[\x80-\xff][\x00-\xff]/',
                'gb18030'                                                             => '/\G[\x80-\xff](?:[\x30-\x39][\x00-\xff]{2}|[\x00-\xff])/',
                'mskanji', 'shiftjis', 'shiftjis2004', 'sjis', 'win932', 'windows932' => '/\G[\x80-\xa0\xe0-\xff][\x00-\xff]/',
                default                                                               => null,
            };
        }

        return null;
    }

    /**
     * Returns the length in bytes of the character at the given position.
     */
    private function getCharLength(string $sql, int $position, string $multibyte): int
    {
        return preg_match($multibyte, $sql, $match, 0, $position) === 1 ? strlen($match[0]) : 1;
    }

    /**
     * Returns the position just after the end of the block comment
     * that starts at the given position.
     */
    private function findCommentEnd(string $sql, int $position, bool $nested): int
    {
        if (! $nested) {
            $close = strpos($sql, '*/', $position + 2);

            return $close === false ? strlen($sql) : $close + 2;
        }

        $depth  = 0;
        $offset = $position;

        while (preg_match('~/\*|\*/~', $sql, $match, PREG_OFFSET_CAPTURE, $offset) === 1) {
            $offset = $match[0][1] + 2;
            $depth += $match[0][0] === '/*' ? 1 : -1;

            if ($depth === 0) {
                return $offset;
            }
        }

        return strlen($sql);
    }

    /**
     * Returns the position just after the closing quote of the quoted
     * string or identifier that starts at the given position.
     */
    private function findQuotedEnd(string $sql, int $position, string $quote, bool $backslashEscapes, ?string $multibyte = null): int
    {
        $stop   = $backslashEscapes ? $quote . '\\' : $quote;
        $length = strlen($sql);
        $offset = $position + 1;

        if ($multibyte !== null) {
            $stop .= implode('', array_map(chr(...), range(0x80, 0xFF)));
        }

        while ($offset < $length) {
            $offset += strcspn($sql, $stop, $offset);

            if ($offset >= $length) {
                break;
            }

            if ($multibyte !== null && ord($sql[$offset]) >= 0x80) {
                $offset += $this->getCharLength($sql, $offset, $multibyte);

                continue;
            }

            if ($sql[$offset] === '\\') {
                $offset += 2;

                continue;
            }

            if (($sql[$offset + 1] ?? '') === $quote) {
                $offset += 2;

                continue;
            }

            return $offset + 1;
        }

        return $length;
    }
}
