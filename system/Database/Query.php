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

use Override;
use Stringable;

/**
 * Query builder
 */
class Query implements QueryInterface, Stringable
{
    /**
     * The query string, as provided by the user.
     *
     * @var string
     */
    protected $originalQueryString;

    /**
     * The query string if table prefix has been swapped.
     *
     * @var string|null
     */
    protected $swappedQueryString;

    /**
     * The final query string after binding, etc.
     *
     * @var string|null
     */
    protected $finalQueryString;

    /**
     * The binds and their values used for binding.
     *
     * @var array<array-key, array{0: mixed, 1: bool}>
     */
    protected $binds = [];

    /**
     * Bind marker
     *
     * Character used to identify values in a prepared statement.
     *
     * @var string
     */
    protected $bindMarker = '?';

    /**
     * The start time in seconds with microseconds
     * for when this query was executed.
     *
     * @var float|string
     */
    protected $startTime;

    /**
     * The end time in seconds with microseconds
     * for when this query was executed.
     *
     * @var float
     */
    protected $endTime;

    /**
     * The error code, if any.
     *
     * @var int
     */
    protected $errorCode;

    /**
     * The error message, if any.
     *
     * @var string
     */
    protected $errorString = '';

    /**
     * Pointer to database connection.
     * Mainly for escaping features.
     *
     * @var ConnectionInterface
     */
    public $db;

    public function __construct(ConnectionInterface $db)
    {
        $this->db = $db;
    }

    #[Override]
    public function setQuery(string $sql, mixed $binds = null, bool $setEscape = true): self
    {
        $this->originalQueryString = $sql;
        unset($this->swappedQueryString);

        if ($binds !== null) {
            if (! is_array($binds)) {
                $binds = [$binds];
            }

            if ($setEscape) {
                array_walk($binds, static function (&$item): void {
                    $item = [
                        $item,
                        true,
                    ];
                });
            }
            $this->binds = $binds;
        }

        unset($this->finalQueryString);

        return $this;
    }

    /**
     * Will store the variables to bind into the query later.
     *
     * @param array<array-key, mixed> $binds
     *
     * @return $this
     */
    public function setBinds(array $binds, bool $setEscape = true)
    {
        if ($setEscape) {
            array_walk($binds, static function (&$item): void {
                $item = [$item, true];
            });
        }

        $this->binds = $binds;

        unset($this->finalQueryString);

        return $this;
    }

    #[Override]
    public function getQuery(): string
    {
        if (! isset($this->finalQueryString) || $this->finalQueryString === '') {
            $this->compileBinds();
        }

        return $this->finalQueryString;
    }

    /**
     * Compiles SQL with driver-specific names for native binary parameters.
     *
     * @param callable(int, string): string $parameterName
     *
     * @return array{string, array<string, BinaryValue>}
     *
     * @internal
     */
    public function getBinaryQuery(callable $parameterName): array
    {
        $binds      = $this->binds;
        $parameters = [];
        $replacers  = [];

        foreach ($binds as &$bind) {
            $bind[0] = $this->replaceBinaryValue($bind[0], $parameters, $replacers, $parameterName);
        }
        unset($bind);

        // Without binary values the query compiles as usual, only once.
        if ($parameters === []) {
            return [$this->getQuery(), []];
        }

        $query        = clone $this;
        $query->binds = $binds;
        unset($query->finalQueryString);

        $used       = [];
        $sql        = $this->replaceNamedPlaceholders($query->getQuery(), $replacers, $used);
        $parameters = array_filter($parameters, static fn (string $name): bool => isset($used[':' . $name . ':']), ARRAY_FILTER_USE_KEY);

        return [$sql, $parameters];
    }

    /**
     * @param array<string, BinaryValue>    $parameters
     * @param array<string, string>         $replacers
     * @param callable(int, string): string $parameterName
     */
    private function replaceBinaryValue(mixed $value, array &$parameters, array &$replacers, callable $parameterName): mixed
    {
        if (is_array($value)) {
            return array_map(function (mixed $item) use (&$parameters, &$replacers, $parameterName): mixed {
                return $this->replaceBinaryValue($item, $parameters, $replacers, $parameterName);
            }, $value);
        }

        if (! $value instanceof BinaryValue) {
            return $value;
        }

        $name                         = $parameterName(count($parameters), $value->getValue());
        $parameters[$name]            = $value;
        $replacers[':' . $name . ':'] = ':' . $name;

        return new RawSql(':' . $name . ':');
    }

    #[Override]
    public function setDuration(float $start, ?float $end = null): self
    {
        $this->startTime = $start;

        $end ??= microtime(true);

        $this->endTime = $end;

        return $this;
    }

    /**
     * Returns the start time in seconds with microseconds.
     *
     * @return float|string
     */
    public function getStartTime(bool $returnRaw = false, int $decimals = 6)
    {
        if ($returnRaw) {
            return $this->startTime;
        }

        return number_format($this->startTime, $decimals);
    }

    #[Override]
    public function getDuration(int $decimals = 6): string
    {
        return number_format(($this->endTime - $this->startTime), $decimals);
    }

    #[Override]
    public function setError(int $code, string $error): self
    {
        $this->errorCode   = $code;
        $this->errorString = $error;

        return $this;
    }

    #[Override]
    public function hasError(): bool
    {
        return $this->errorString !== '';
    }

    #[Override]
    public function getErrorCode(): int
    {
        return $this->errorCode;
    }

    #[Override]
    public function getErrorMessage(): string
    {
        return $this->errorString;
    }

    #[Override]
    public function isWriteType(): bool
    {
        return $this->db->isWriteType($this->originalQueryString);
    }

    #[Override]
    public function swapPrefix(string $orig, string $swap): self
    {
        $sql = $this->swappedQueryString ?? $this->originalQueryString;

        $from = '/(\W)' . $orig . '(\S)/';
        $to   = '\\1' . $swap . '\\2';

        $this->swappedQueryString = preg_replace($from, $to, $sql);

        unset($this->finalQueryString);

        return $this;
    }

    #[Override]
    public function getOriginalQuery(): string
    {
        return $this->originalQueryString;
    }

    /**
     * Escapes and inserts any binds into the finalQueryString property.
     *
     * @see https://regex101.com/r/EUEhay/5
     *
     * @return void
     */
    protected function compileBinds()
    {
        $sql   = $this->swappedQueryString ?? $this->originalQueryString;
        $binds = $this->binds;

        if ($binds === []) {
            $this->finalQueryString = $sql;

            return;
        }

        if (is_int(array_key_first($binds))) {
            $bindCount = count($binds);
            $ml        = strlen($this->bindMarker);

            $this->finalQueryString = $this->matchSimpleBinds($sql, $binds, $bindCount, $ml);
        } else {
            // Reverse the binds so that duplicate named binds
            // will be processed prior to the original binds.
            $binds = array_reverse($binds);

            $this->finalQueryString = $this->matchNamedBinds($sql, $binds);
        }
    }

    /**
     * @param array<array-key, array{0: mixed, 1: bool}> $binds
     */
    protected function matchNamedBinds(string $sql, array $binds): string
    {
        $replacers = [];

        foreach ($binds as $placeholder => $value) {
            // $value[1] contains the boolean whether should be escaped or not
            $escapedValue = $this->escapeBindValue($value[0], (bool) $value[1]);

            // In order to correctly handle backlashes in saved strings
            // we will need to preg_quote, so remove the wrapping escape characters
            // otherwise it will get escaped.
            if (is_array($value[0])) {
                $escapedValue = '(' . implode(',', $escapedValue) . ')';
            }

            $replacers[":{$placeholder}:"] = (string) $escapedValue;
        }

        return $this->replaceNamedPlaceholders($sql, $replacers);
    }

    private function escapeBindValue(mixed $value, bool $escape): mixed
    {
        // Preserve connection overrides, including custom handling of arrays.
        if ($escape || $value instanceof BinaryValue) {
            return $this->db->escape($value);
        }

        if (is_array($value)) {
            return array_map(fn (mixed $item): mixed => $this->escapeBindValue($item, false), $value);
        }

        return $value;
    }

    /**
     * Works like strtr(), but leaves quoted strings, quoted identifiers
     * and comments untouched, so that values already rendered into the SQL
     * (escaped values, compiled subqueries) are never treated as placeholders.
     *
     * @param array<string, string>    $replacers
     * @param array<string, true>|null $used      Replaced placeholder names
     */
    private function replaceNamedPlaceholders(string $sql, array $replacers, ?array &$used = null): string
    {
        if ($used === null && strpbrk($sql, '\'"`#[$') === false && ! str_contains($sql, '--') && ! str_contains($sql, '/*')) {
            return strtr($sql, $replacers);
        }

        $maxLength = max(array_map(strlen(...), array_keys($replacers)));
        $matches   = (new SqlPlaceholderScanner($this->db))->findUnquotedPlaceholders(
            $sql,
            ':',
            fn (string $query, int $position): ?string => $this->findPlaceholderAt($query, $position, $replacers, $maxLength),
        );

        $result = '';
        $offset = 0;

        foreach ($matches as [$position, $placeholder]) {
            $result .= substr($sql, $offset, $position - $offset) . $replacers[$placeholder];
            $offset = $position + strlen($placeholder);

            if ($used !== null) {
                $used[$placeholder] = true;
            }
        }

        return $result . substr($sql, $offset);
    }

    /**
     * Returns the longest placeholder that starts at the given position,
     * matching the strtr() behavior.
     *
     * @param array<string, string> $replacers
     */
    private function findPlaceholderAt(string $sql, int $position, array $replacers, int $maxLength): ?string
    {
        $candidates = [];
        $colon      = $position;

        while (($colon = strpos($sql, ':', $colon + 1)) !== false && $colon - $position < $maxLength) {
            $candidates[] = substr($sql, $position, $colon - $position + 1);
        }

        foreach (array_reverse($candidates) as $candidate) {
            if (array_key_exists($candidate, $replacers)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * @param array<array-key, array{0: mixed, 1: bool}> $binds
     */
    protected function matchSimpleBinds(string $sql, array $binds, int $bindCount, int $ml): string
    {
        $marker  = $this->bindMarker;
        $matches = (new SqlPlaceholderScanner($this->db))->findUnquotedPlaceholders(
            $sql,
            $marker[0] ?? '',
            static fn (string $query, int $position): ?string => strncasecmp(substr($query, $position, $ml), $marker, $ml) === 0
                ? substr($query, $position, $ml)
                : null,
        );

        // Bind values' count must match the count of markers in the query.
        if (count($matches) !== $bindCount) {
            return $sql;
        }

        for ($c = $bindCount - 1; $c >= 0; $c--) {
            $escapedValue = $this->escapeBindValue($binds[$c][0], (bool) $binds[$c][1]);

            if (is_array($escapedValue)) {
                $escapedValue = '(' . implode(',', $escapedValue) . ')';
            }

            $sql = substr_replace($sql, (string) $escapedValue, $matches[$c][0], $ml);
        }

        return $sql;
    }

    /**
     * Returns string to display in debug toolbar
     */
    public function debugToolbarDisplay(): string
    {
        // Key words we want bolded
        static $highlight = [
            'AND',
            'AS',
            'ASC',
            'AVG',
            'BY',
            'COUNT',
            'DESC',
            'DISTINCT',
            'FROM',
            'GROUP',
            'HAVING',
            'IN',
            'INNER',
            'INSERT',
            'INTO',
            'IS',
            'JOIN',
            'LEFT',
            'LIKE',
            'LIMIT',
            'MAX',
            'MIN',
            'NOT',
            'NULL',
            'OFFSET',
            'ON',
            'OR',
            'ORDER',
            'RIGHT',
            'SELECT',
            'SUM',
            'UPDATE',
            'VALUES',
            'WHERE',
        ];

        $sql = esc($this->getQuery());

        /**
         * @see https://stackoverflow.com/a/20767160
         * @see https://regex101.com/r/hUlrGN/4
         */
        $search = '/\b(?:' . implode('|', $highlight) . ')\b(?![^(&#039;)]*&#039;(?:(?:[^(&#039;)]*&#039;){2})*[^(&#039;)]*$)/';

        return preg_replace_callback($search, static fn ($matches): string => '<strong>' . str_replace(' ', '&nbsp;', $matches[0]) . '</strong>', $sql);
    }

    /**
     * Return text representation of the query
     */
    #[Override]
    public function __toString(): string
    {
        return $this->getQuery();
    }
}
