# Queries

## Query Basics

!!! note "Note"
    CodeIgniter doesn't support dots (`.`) in the table and column names. Since v4.5.0, database names with dots are supported.

### Regular Queries

#### $db->query()

To submit a query, use the `query()` method:

```php
<?php

$db = db_connect();
$db->query('YOUR QUERY HERE');
```

The `query()` method returns a database result **object** when "read" type queries are run, and you can use that object to [show your results](results.md). When "write" type queries are run, it simply returns true or false depending on success or failure. When retrieving data, you will typically assign the query to your own variable, like this:

```php
<?php

$query = $db->query('YOUR QUERY HERE');
```

!!! note "Note"
    If you are using the OCI8 driver, SQL statements should not end with a semi-colon (`;`). PL/SQL statements should end with a semi-colon (`;`).

### Simplified Queries

#### $db->simpleQuery()

The `simpleQuery()` method is a simplified version of the `$db->query()` method. It DOES NOT return a database result set, nor does it set the query timer, or compile bind data, or store your query for debugging. It simply lets you submit a query. Most users will rarely use this function.

It returns whatever the database driver's "execute" function returns. That typically is true/false on success or failure for write type queries such as INSERT, DELETE or UPDATE statements (which is what it really should be used for) and a resource/object on success for queries with fetchable results.

```php
<?php

if ($db->simpleQuery('YOUR QUERY')) {
    echo 'Success!';
} else {
    echo 'Query failed!';
}
```

!!! note "Note"
    PostgreSQL's `pg_exec()` function (for example) always returns a resource on success even for write type queries. So keep that in mind if you're looking for a boolean value.

## Working with Database Prefixes Manually

### $db->prefixTable()

If you have configured a database prefix and would like to prepend it to a table name for use in a native SQL query, for example, then you can use the following:

```php
<?php

$db->prefixTable('tablename'); // outputs prefix_tablename
```

### $db->setPrefix()

If for any reason you would like to change the prefix programmatically without needing to create a new connection, you can use this method:

```php
<?php

$db->setPrefix('newprefix_');
$db->prefixTable('tablename'); // outputs newprefix_tablename
```

### $db->getPrefix()

You can get the current prefix any time with this method:

```php
<?php

$DBPrefix = $db->getPrefix();
```

## Protecting Identifiers

### $db->protectIdentifiers()

In many databases, it is advisable to protect table and field names - for example with backticks in MySQL. **Query Builder queries are automatically protected**, but if you need to manually protect an identifier you can use:

```php
<?php

$db->protectIdentifiers('table_name');
```

!!! important "Important"
    Although the Query Builder will try its best to properly quote any field and table names that you feed it, note that it is NOT designed to work with arbitrary user input. DO NOT feed it with unsanitized user data.

This function will also add a **table prefix** to your table, assuming you have a prefix specified in your database config file. To enable prefixing, set `true` (boolean) via the second parameter:

```php
<?php

$db->protectIdentifiers('table_name', true);
```

## Escaping Values

It's a very good security practice to escape your data before submitting it into your database. CodeIgniter has three methods that help you do this:

### 1. $db->escape()

This function determines the data type so that it can escape only string data. It also automatically adds single quotes around the data so you don't have to:

```php
<?php

$sql = 'INSERT INTO table (title) VALUES(' . $db->escape($title) . ')';
```

!!! success "Available from version 4.8.0"
    `$db->escape()` accepts PHP `BackedEnum` values and escapes their backing values.

### 2. $db->escapeString()

This function escapes the data passed to it, regardless of type. Most of the time you'll use the above function rather than this one. Use the function like this:

```php
<?php

$sql = "INSERT INTO table (title) VALUES('" . $db->escapeString($title) . "')";
```

### 3. $db->escapeLikeString()

This method should be used when strings are to be used in LIKE conditions so that LIKE wildcards (`%`, `_`) in the string are also properly escaped.

```php
<?php

$search = '20% raise';
$sql    = "SELECT id FROM table WHERE column LIKE '%" . $db->escapeLikeString($search) . "%' ESCAPE '!'";
```

!!! important "Important"
    The `escapeLikeString()` method uses `'!'` (exclamation mark) to escape special characters for `LIKE` conditions. Because this method escapes partial strings that you would wrap in quotes yourself, it cannot automatically add the `ESCAPE '!'` condition for you, and so you'll have to manually do that.

## Binary Values

Since v4.8.0, use `CodeIgniter\Database\BinaryValue` to explicitly mark a string as binary data. The string can contain any bytes, including NUL, or no bytes at all. Binary data does not have to contain NUL or invalid UTF-8. Ordinary strings keep their existing behavior.

`BinaryValue::isEmpty()` returns `true` only when the value contains no bytes. Both `'0'` and `"\0"` contain one byte.

```php
<?php

use CodeIgniter\Database\BinaryValue;

$bytes = file_get_contents('document.bin');

$db->table('documents')->insert(['payload' => new BinaryValue($bytes)]);
$db->query('INSERT INTO documents (payload) VALUES (?)', [new BinaryValue($bytes)]);
$db->query('INSERT INTO documents (payload) VALUES (:payload:)', ['payload' => new BinaryValue($bytes)]);

$statement = $db->prepare(static fn ($db) => $db->table('documents')->insert(['payload' => 'placeholder']));

try {
    $statement->execute(new BinaryValue($bytes));
} finally {
    $statement->close();
}
```

`BinaryValue` tells the driver to encode the bytes as a SQL expression or bind them as a parameter, even when an escaping flag is set to `false`. You can use it in Query Builder inserts, updates, batch operations, subqueries, and supported binary comparisons. Wrap the bytes explicitly in Query Builder conditions, for example `$builder->where('id', new BinaryValue($id))`. A Model whose primary key uses the [`binary` field cast](../models/model.md#binary) wraps the IDs passed to `find()`, `update()`, or `delete()` for you.

The `escape()` method also accepts `BinaryValue`. When building SQL manually, `$db->escape(new BinaryValue($bytes))` returns a complete driver-specific expression; do not surround that expression with quotes. `escapeString()` and `escapeLikeString()` remain text APIs.

When you call `json_encode()`, each `BinaryValue` becomes a Base64 string, even inside an Entity. For example, `json_encode(new BinaryValue("\0\xff"))` returns `"AP8="`. PHP's `serialize()` preserves the original bytes. Use `getValue()` to access them.

The [Model's `binary` cast](../models/model.md#binary) returns raw bytes as a PHP string when reading from the database. If you need Base64 in a JSON response, call `base64_encode()` on that string before encoding the response.

Use a suitable database column type: `BLOB`/`VARBINARY` for MySQL, `bytea` for PostgreSQL, `BLOB` for SQLite, `varbinary` for SQL Server, and `RAW` or `BLOB` for Oracle. Database restrictions still apply, such as a fixed-length column's size or Oracle's requirement to use `DBMS_LOB.COMPARE` instead of ordinary equality for LOB values.

On Oracle, `query()` and the Query Builder's `insert()`, `update()`, `delete()`, and `where()` conditions bind `BinaryValue` parameters natively, including large and empty BLOBs. Batch data, subqueries, `escape()`, and `getCompiled*()` embed the value as a SQL literal instead, which Oracle limits to a non-empty `RAW` value of 2000 bytes. Write larger or empty Oracle binary values with a regular `insert()` or `update()`, or with a prepared query.

Query Builder and direct queries return binary results in the driver's native format. Use `decodeBinary($value)` to obtain the original bytes. For example, PostgreSQL returns `bytea` in its configured output format, which can be decoded with `pg_unescape_bytea()`, and Oracle may return an `OCILob`, whose contents can be read with `load()`. Models can automate both directions with the [`binary` field cast](../models/model.md#binary), including when returning Entities. Keep Entity casts focused on the PHP representation, such as formatting a binary UUID.

!!! warning "Warning"
    When a driver embeds binary data in the SQL as hexadecimal text, each byte takes two characters. Prefer a [prepared query](#prepared-queries) for large values to keep the data out of the SQL text. Limit the size of binary data that comes from user input.

    Every query, prepared or not, is passed to the `DBQuery` event. Anything that renders it, such as the Debug Toolbar or a query logger, shows the value as a hexadecimal literal, so binary secrets such as tokens or keys appear there.

Custom drivers extending `BaseConnection` can override the protected `_escapeBinary()` method to add binary literal support, and `decodeBinary()` if their binary results are not plain strings. The default `_escapeBinary()` reports that binary values are unsupported; the default `decodeBinary()` accepts plain strings. No new method is required on existing `ConnectionInterface` implementations.

## Query Bindings

Bindings enable you to simplify your query syntax by letting the system put the queries together for you. Consider the following example:

```php
<?php

$sql = 'SELECT * FROM some_table WHERE id = ? AND status = ? AND author = ?';
$db->query($sql, [3, 'live', 'Rick']);
```

The question marks in the query are automatically replaced with the values in the array in the second parameter of the query function.

!!! note "Note"
    Placeholders (`?` and `:name:`) are only recognized where the SQL parser would see them as part of the query. A placeholder inside a quoted string, a quoted identifier, or a SQL comment is left untouched. To bind a string value, such as a `LIKE` pattern, put the whole value in the bind array (for example, `['%Rick%']` or `['name' => '%Rick%']`) and leave the placeholder unquoted.

Bindings also work with arrays, which will be transformed to IN sets:

```php
<?php

$sql = 'SELECT * FROM some_table WHERE id IN ? AND status = ? AND author = ?';
$db->query($sql, [[3, 6], 'live', 'Rick']);
```

The resulting query will be:

```
SELECT * FROM some_table WHERE id IN (3,6) AND status = 'live' AND author = 'Rick'
```

The secondary benefit of using binds is that the values are automatically escaped, producing safer queries. You don't have to remember to manually escape data - the engine does it automatically for you.

!!! success "Available from version 4.8.0"
    Query bindings, prepared query values, and Query Builder bound values accept PHP `BackedEnum` values. CodeIgniter uses the enum backing value before escaping or passing the value to the database driver.

```php
<?php

$db->table('users')->where('status', UserStatus::Active)->get();

$db->query(
    'SELECT * FROM users WHERE status = ?',
    [UserStatus::Active],
);
```

### Named Bindings

Instead of using the question mark to mark the location of the bound values, you can name the bindings, allowing the keys of the values passed in to match placeholders in the query:

```php
<?php

$sql = 'SELECT * FROM some_table WHERE id = :id: AND status = :status: AND author = :name:';
$db->query($sql, [
    'id'     => 3,
    'status' => 'live',
    'name'   => 'Rick',
]);
```

!!! note "Note"
    Each name in the query MUST be surrounded by colons.

## Handling Errors

!!! note "Note"
    It is strongly recommended to keep `DBDebug` set to `true` (the default). This ensures all query failures surface immediately as exceptions, preventing silent data corruption. Setting it to `false` is considered legacy behavior and may be deprecated in a future version.

### DBDebug Enabled (Recommended)

When [DBDebug](configuration.md#description-of-values) is `true` (the default), any query failure throws a `DatabaseException` or one of its subclasses, which you can catch and handle:

```php
<?php

use CodeIgniter\Database\Exceptions\ConstraintViolationException;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\Database\Exceptions\ForeignKeyConstraintViolationException;
use CodeIgniter\Database\Exceptions\UniqueConstraintViolationException;

try {
    $db->table('users')->insert(['email' => 'duplicate@example.com']);
} catch (UniqueConstraintViolationException $e) {
    // Handle duplicate key violation.
} catch (ForeignKeyConstraintViolationException $e) {
    // Handle missing or referenced parent row.
} catch (ConstraintViolationException $e) {
    // Handle another known database constraint violation.
} catch (DatabaseException $e) {
    // Handle another database error.
}
```

#### Constraint Violation Exceptions

!!! success "Available from version 4.8.0"

Database constraint violations are reported as `ConstraintViolationException` or one of its subclasses when CodeIgniter can identify the native driver error:

- `UniqueConstraintViolationException`
- `ForeignKeyConstraintViolationException`
- `NotNullConstraintViolationException`
- `CheckConstraintViolationException`

These exceptions allow you to handle common integrity errors without inspecting raw driver-specific error codes. If a driver reports a constraint violation that CodeIgniter cannot safely classify more precisely, it throws the parent `ConstraintViolationException`.

Some database engines report certain constraint failures with a generic integrity-constraint code. In those cases CodeIgniter uses the parent `ConstraintViolationException` rather than guessing the more specific subtype.

### DBDebug Disabled

When `DBDebug` is `false`, query and prepared query execution failures return `false` instead of throwing. Two methods are available to inspect what went wrong.

#### $db->error()

The `error()` method returns an array with `code` and `message` keys describing the last error. Error codes are driver-specific (an **int** for MySQLi, SQLite3, and OCI8; a SQLSTATE **string** for Postgre and SQLSRV):

```php
<?php

if (! $db->simpleQuery('SELECT `example_field` FROM `example_table`')) {
    $error = $db->error(); // Has keys 'code' and 'message'
}
```

#### $db->getLastException()

!!! success "Available from version 4.8.0"

`getLastException()` returns the typed exception that would have been thrown had `DBDebug` been `true`. This is the recommended way to distinguish between failure types (e.g., a constraint violation vs. another database error) without enabling `DBDebug`:

```php
<?php

use CodeIgniter\Database\Exceptions\UniqueConstraintViolationException;

$inserted = $db->table('users')->insert(['email' => 'duplicate@example.com']);

if (! $inserted && $db->getLastException() instanceof UniqueConstraintViolationException) {
    // Handle duplicate key violation.
}
```

!!! note "Note"
    `getLastException()` is reset to `null` at the start of every query or prepared query execution. Inspect it immediately after the failed operation.

## Prepared Queries

Most database engines support some form of prepared statements that allow you to prepare a query once, and then run that query multiple times with new sets of data. This eliminates the possibility of SQL injection since the data is passed to the database in a different format than the query itself. When you need to run the same query multiple times, it can be quite a bit faster, too. However, to use it for every query can have major performance hits, since you're calling out to the database twice as often. Since the Query Builder and Database connections already handle escaping the data for you, the safety aspect is already taken care of for you. There will be times, though, when you need the ability to optimize the query by running a prepared statement, or prepared query.

### Preparing the Query

This can be easily done with the `prepare()` method. This takes a single parameter, which is a Closure that returns a query object. Query objects are automatically generated by any of the "final" type queries, including **insert**, **update**, **delete**, **replace**, and **get**. The easiest way to handle this is to use the Query Builder to run a query. The query is not actually run, and the values don't matter since they're never applied, acting instead as placeholders. This returns a PreparedQuery object:

```php
<?php

$pQuery = $db->prepare(static fn ($db) => $db->table('user')->insert([
    'name'    => 'x',
    'email'   => 'y',
    'country' => 'US',
]));
```

If you don't want to use the Query Builder, you can create the Query object manually using question marks for value placeholders:

```php
<?php

use CodeIgniter\Database\Query;

$pQuery = $db->prepare(static function ($db) {
    $sql = 'INSERT INTO user (name, email, country) VALUES (?, ?, ?)';

    return (new Query($db))->setQuery($sql);
});
```

Prepared queries recognize placeholders outside quoted strings, quoted identifiers, and SQL comments. The text inside them is preserved.

If the database requires an array of options passed to it during the prepare statement phase, you can pass that array through in the second parameter:

```php
<?php

use CodeIgniter\Database\Query;

$pQuery = $db->prepare(static function ($db) {
    $sql = 'INSERT INTO user (name, email, country) VALUES (?, ?, ?)';

    return (new Query($db))->setQuery($sql);
}, $options);
```

!!! note "Note"
    Currently, the only database that actually uses the array of options is SQLSRV.

### Executing the Query

Once you have a prepared query, you can use the `execute()` method to actually run the query. You can pass in as many variables as you need in the query parameters. The number of parameters you pass must match the number of placeholders in the query. They must also be passed in the same order as the placeholders appear in the original query:

```php
<?php

// Prepare the Query
$pQuery = $db->prepare(static fn ($db) => $db->table('user')->insert([
    'name'    => 'x',
    'email'   => 'y',
    'country' => 'US',
]));

// Collect the Data
$name    = 'John Doe';
$email   = 'j.doe@example.com';
$country = 'US';

// Run the Query
$results = $pQuery->execute($name, $email, $country);
```

!!! success "Available from version 4.8.0"
    Prepared query values accept PHP `BackedEnum` values and pass their backing values to the database driver.

Pass binary data as a [`BinaryValue`](#binary-values) when calling `execute()`. The driver supplies the parameter in the format expected by the database. For example, the PostgreSQL driver encodes the bytes in the hexadecimal input format for `bytea`.

```php
<?php

use CodeIgniter\Database\BinaryValue;

$pQuery = $db->prepare(static fn ($db) => $db->table('documents')->insert([
    'name'    => 'x',
    'payload' => 'y',
]));

try {
    $pQuery->execute('example.bin', new BinaryValue("a\0b"));
} finally {
    $pQuery->close();
}
```

!!! note "Note"
    For backward compatibility, MySQLi, Postgre, SQLite3, and OCI8 still treat a plain string as binary when it is not valid UTF-8. This detection cannot recognize an empty value or bytes that happen to be valid UTF-8, such as ASCII data. Do not rely on it for new code.

    SQLSRV has no such detection: a plain string is binary only when you set the parameter's type in the options passed to `prepare()`. A `BinaryValue` needs no options.

For queries of type "write", it returns true or false, indicating the success or failure of the query. For queries of type "read", it returns a standard [result set](results.md).

### Other Methods

In addition to these two primary methods, the prepared query object also has the following methods:

#### close()

While PHP does a pretty good job of closing all open statements with the database, it's always a good idea to close out the prepared statement when you're done with it:

```php
<?php

if ($pQuery->close()) {
    echo 'Success!';
} else {
    echo 'Deallocation of prepared statements failed!';
}
```

!!! note "Note"
    Since v4.3.0, the `close()` method deallocates the prepared statement in all DBMS. Previously, they were not deallocated in Postgre, SQLSRV and OCI8.

#### getQueryString()

This returns the prepared query as a string.

#### hasError()

Returns boolean true/false if the last `execute()` call created any errors.

#### getErrorCode()

#### getErrorMessage()

If any errors were encountered, these methods can be used to retrieve the error code and string.

## Working with Query Objects

Internally, all queries are processed and stored as instances of `CodeIgniter\Database\Query`. This class is responsible for binding the parameters, otherwise preparing the query, and storing performance data about its query.

### $db->getLastQuery()

When you just need to retrieve the last Query object, use the `getLastQuery()` method:

```php
<?php

$query = $db->getLastQuery();
echo (string) $query;
```

### The Query Class

Each query object stores several pieces of information about the query itself. This is used, in part, by the Timeline feature, but is available for your use as well.

#### getQuery()

Returns the final query after all processing has happened. This is the exact query that was sent to the database:

```php
<?php

$sql = $query->getQuery();
```

This same value can be retrieved by casting the Query object to a string:

```php
<?php

$sql = (string) $query;
```

#### getOriginalQuery()

Returns the raw SQL that was passed into the object. This will not have any binds in it, or prefixes swapped out, etc.:

```php
<?php

$sql = $query->getOriginalQuery();
```

#### hasError()

If an error was encountered during the execution of this query, this method will return true:

```php
<?php

if ($query->hasError()) {
    echo 'Code: ' . $query->getErrorCode();
    echo 'Error: ' . $query->getErrorMessage();
}
```

#### isWriteType()

Returns true if the query was determined to be a write-type query (i.e., INSERT, UPDATE, DELETE, etc.):

```php
<?php

if ($query->isWriteType()) {
    // ... do something
}
```

#### swapPrefix()

Replaces one table prefix with another value in the SQL. The first parameter is the original prefix that you want replaced, and the second parameter is the value you want it replaced with:

```php
<?php

$sql = $query->swapPrefix('ci3_', 'ci4_');
```

#### getStartTime()

Gets the time the query was executed in seconds with microseconds:

```php
<?php

$microtime = $query->getStartTime();
```

#### getDuration()

Returns a float with the duration of the query in seconds with microseconds:

```php
<?php

$microtime = $query->getDuration();
```
