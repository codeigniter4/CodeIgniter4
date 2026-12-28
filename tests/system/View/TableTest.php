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

namespace CodeIgniter\View;

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\Mock\MockTable;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\Attributes\Group;
use stdClass;

/**
 * @internal
 */
#[Group('Others')]
final class TableTest extends CIUnitTestCase
{
    private Table $table;
    private string $styleTableOne = 'background:#F99;text-align:right;width:5em;';
    private string $styleTableTwo = 'background:cyan;color:white;text-align:right;width:5em;';

    #[Override]
    protected function setUp(): void
    {
        $this->table = new MockTable();
    }

    // Setter Methods

    public function testSetTemplate(): void
    {
        $this->assertFalse($this->table->setTemplate('not an array'));

        $template = ['a' => 'b'];

        $this->table->setTemplate($template);
        $this->assertSame($template, $this->table->template);
    }

    public function testSetEmpty(): void
    {
        $this->table->setEmpty('nada');
        $this->assertSame('nada', $this->table->emptyCells);
    }

    public function testSetCaption(): void
    {
        $this->table->setCaption('awesome cap');
        $this->assertSame('awesome cap', $this->table->caption);
    }

    #[Depends('testPrepArgs')]
    public function testSetHeading(): void
    {
        // uses _prep_args internally, so we'll just do a quick
        // check to verify that func_get_args and prep_args are
        // being called.

        $this->table->setHeading('name', 'color', 'size');

        $this->assertSame(
            [
                ['data' => 'name'],
                ['data' => 'color'],
                ['data' => 'size'],
            ],
            $this->table->heading,
        );
    }

    public function testSetFooting(): void
    {
        // uses _prep_args internally, so we'll just do a quick
        // check to verify that func_get_args and prep_args are
        // being called.

        $subtotal = 12345;

        $this->table->setFooting('Subtotal', $subtotal);

        $this->assertSame(
            [
                ['data' => 'Subtotal'],
                ['data' => $subtotal],
            ],
            $this->table->footing,
        );
    }

    public function testSetHeadingWithStyle(): void
    {
        $template = [
            'heading_cell_start' => '<td>',
            'heading_cell_end'   => '</td>',
        ];

        $this->table->setTemplate($template);
        $this->table->setHeading([['data' => 'Name', 'class' => 'tdh'], ['data' => 'Amount', 'class' => 'tdf', 'style' => $this->styleTableOne]]);

        $this->assertSame(
            [
                [
                    'data'  => 'Name',
                    'class' => 'tdh',
                ],
                [
                    'data'  => 'Amount',
                    'class' => 'tdf',
                    'style' => $this->styleTableOne,
                ],
            ],
            $this->table->heading,
        );
    }

    public function testSetFootingWithStyle(): void
    {
        $template = [
            'footing_cell_start' => '<td>',
            'footing_cell_end'   => '</td>',
        ];

        $this->table->setTemplate($template);
        $this->table->setFooting([['data' => 'Total', 'class' => 'tdf'], ['data' => 3, 'class' => 'tdh', 'style' => $this->styleTableTwo]]);

        $this->assertSame(
            [
                [
                    'data'  => 'Total',
                    'class' => 'tdf',
                ],
                [
                    'data'  => 3,
                    'class' => 'tdh',
                    'style' => $this->styleTableTwo,
                ],
            ],
            $this->table->footing,
        );
    }

    #[Depends('testPrepArgs')]
    public function testAddRow(): void
    {
        // uses _prep_args internally, so we'll just do a quick
        // check to verify that func_get_args and prep_args are
        // being called.

        $this->table->addRow('my', 'pony', 'sings');
        $this->table->addRow('your', 'pony', 'stinks');
        $this->table->addRow('my pony', '>', 'your pony');

        $this->assertCount(3, $this->table->rows);

        $this->assertSame(
            [
                ['data' => 'your'],
                ['data' => 'pony'],
                ['data' => 'stinks'],
            ],
            $this->table->rows[1],
        );
    }

    public function testAddRowAndRowWithAttributes(): void
    {
        $cell = ['data' => 'Blue', 'class' => 'highlight', 'colspan' => 2];
        $this->table->addRow($cell, 'Red', 'Green');
        // If there is only one column `$this->table->addRow($cell)`,
        // this test will fail.
        // See https://github.com/codeigniter4/CodeIgniter4/issues/8361

        $expected = '<table border="0" cellpadding="4" cellspacing="0">
<tbody>
<tr>
<td colspan="2" class="highlight">Blue</td><td>Red</td><td>Green</td></tr>
</tbody>
</table>';
        $this->assertSame($expected, $this->table->generate());
    }

    // Utility Methods

    public function testPrepArgs(): void
    {
        $expected = [
            ['data' => 'name'],
            ['data' => 'color'],
            ['data' => 'size'],
        ];

        $this->assertSame(
            $expected,
            $this->table->prepArgs(['name', 'color', 'size']), // @phpstan-ignore method.notFound (Testing MockTable::__call() fallback)
        );

        // with cell attributes
        // need to add that new argument row to our expected outcome
        $expected[] = [
            'data'  => 'weight',
            'class' => 'awesome',
        ];

        $this->assertSame(
            $expected,
            $this->table->prepArgs(['name', 'color', 'size', ['data' => 'weight', 'class' => 'awesome']]), // @phpstan-ignore method.notFound (Testing MockTable::__call() fallback)
        );
    }

    public function testDefaultTemplateKeys(): void
    {
        $keys = [
            'table_open',
            'thead_open',
            'thead_close',
            'heading_row_start',
            'heading_row_end',
            'heading_cell_start',
            'heading_cell_end',
            'tbody_open',
            'tbody_close',
            'row_start',
            'row_end',
            'cell_start',
            'cell_end',
            'row_alt_start',
            'row_alt_end',
            'cell_alt_start',
            'cell_alt_end',
            'table_close',
        ];

        foreach ($keys as $key) {
            $this->assertArrayHasKey($key, $this->table->defaultTemplate()); // @phpstan-ignore method.notFound (Testing MockTable::__call() fallback)
        }
    }

    public function testCompileTemplate(): void
    {
        $this->assertFalse($this->table->setTemplate('invalid_junk'));

        // non default key
        $this->table->setTemplate(['nonsense' => 'foo']);
        $this->table->compileTemplate(); // @phpstan-ignore method.notFound (Testing MockTable::__call() fallback)

        $this->assertArrayHasKey('nonsense', $this->table->template);
        $this->assertSame('foo', $this->table->template['nonsense']);

        // override default
        $this->table->setTemplate(['table_close' => '</table junk>']);
        $this->table->compileTemplate(); // @phpstan-ignore method.notFound (Testing MockTable::__call() fallback)

        $this->assertArrayHasKey('table_close', $this->table->template);
        $this->assertSame('</table junk>', $this->table->template['table_close']);
    }

    public function testMakeColumns(): void
    {
        // Test bogus parameters
        $this->assertFalse($this->table->makeColumns('invalid_junk')); // @phpstan-ignore argument.type (deliberately wrong type)
        $this->assertFalse($this->table->makeColumns([]));
        $this->assertFalse($this->table->makeColumns(['one', 'two'], '2.5')); // @phpstan-ignore argument.type (deliberately wrong type)
        $this->assertFalse($this->table->makeColumns(['one', 'two', 'three'], -1));
        $this->assertFalse($this->table->makeColumns(['one', 'two'], -5));

        // Now on to the actual column creation

        $fiveValues = [
            'Laura',
            'Red',
            '15',
            'Katie',
            'Blue',
        ];

        // No column count - no changes to the array
        $this->assertSame(
            $fiveValues,
            $this->table->makeColumns($fiveValues),
        );

        // Column count of 3 leaves us with one &nbsp;
        $this->assertSame(
            [
                ['Laura', 'Red', '15'],
                ['Katie', 'Blue', '&nbsp;'],
            ],
            $this->table->makeColumns($fiveValues, 3),
        );
    }

    public function testClear(): void
    {
        $this->table->setHeading('Name', 'Color', 'Size');

        // Make columns changes auto_heading
        $rows = $this->table->makeColumns([
            'Laura',
            'Red',
            '15',
            'Katie',
            'Blue',
        ], 3);

        foreach ($rows as $row) {
            $this->table->addRow($row);
        }

        $this->assertFalse($this->table->autoHeading);
        $this->assertCount(3, $this->table->heading);
        $this->assertCount(2, $this->table->rows);

        $this->table->clear();

        $this->assertTrue($this->table->autoHeading);
        $this->assertEmpty($this->table->heading);
        $this->assertEmpty($this->table->rows);
    }

    public function testSetFromArray(): void
    {
        $data = [
            [
                'name',
                'color',
                'number',
            ],
            [
                'Laura',
                'Red',
                '22',
            ],
            [
                'Katie',
                'Blue',
            ],
        ];

        $this->table->autoHeading = false;
        $this->table->setFromArray($data); // @phpstan-ignore method.notFound (Testing MockTable::__call() fallback)
        $this->assertEmpty($this->table->heading);

        $this->table->clear();

        $this->table->setFromArray($data); // @phpstan-ignore method.notFound (Testing MockTable::__call() fallback)
        $this->assertCount(2, $this->table->rows);

        $expected = [
            ['data' => 'name'],
            ['data' => 'color'],
            ['data' => 'number'],
        ];

        $this->assertSame($expected, $this->table->heading);

        $expected = [
            ['data' => 'Katie'],
            ['data' => 'Blue'],
        ];

        $this->assertSame($expected, $this->table->rows[1]);
    }

    public function testSetFromObject(): void
    {
        // This needs to be passed by reference to CI_DB_result::__construct()
        $dummy           = new stdClass();
        $dummy->connID   = null;
        $dummy->resultID = null;

        $DBResult = new DBResultDummy($dummy->connID, $dummy->resultID); // @phpstan-ignore argument.type, argument.type (deliberately null, exercising the fallback path)

        $this->table->setFromDBResult($DBResult); // @phpstan-ignore method.notFound (Testing MockTable::__call() fallback)

        $expected = [
            ['data' => 'name'],
            ['data' => 'email'],
        ];

        $this->assertSame($expected, $this->table->heading);

        $expected = [
            'name'  => ['data' => 'Foo Bar'],
            'email' => ['data' => 'foo@bar.com'],
        ];

        $this->assertSame($expected, $this->table->rows[1]);
    }

    public function testSetFromObjectWithSyncRowsWithHeading(): void
    {
        $dummy           = new stdClass();
        $dummy->connID   = null;
        $dummy->resultID = null;

        $DBResult = new DBResultDummy($dummy->connID, $dummy->resultID); // @phpstan-ignore argument.type, argument.type

        $this->table->setSyncRowsWithHeading(true)
            ->setHeading(['email' => 'Email'])
            ->setFromDBResult($DBResult); // @phpstan-ignore method.notFound

        $this->assertSame(
            [
                'email' => [
                    'data' => 'Email',
                ],
            ],
            $this->table->heading,
        );

        $this->assertSame([
            ['email' => ['data' => 'john@doe.com']],
            ['email' => ['data' => 'foo@bar.com']],
        ], $this->table->rows);
    }

    public function testGenerate(): void
    {
        // Prepare the data
        $data = [
            [
                'Name',
                'Color',
                'Size',
            ],
            [
                'Fred',
                'Blue',
                'Small',
            ],
            [
                [
                    'data'  => 'Mary',
                    'class' => 'cssMary',
                ],
                [
                    'data'  => 'Red',
                    'class' => 'cssRed',
                ],
                [
                    'data'  => 'Large',
                    'class' => 'cssLarge',
                ],
            ],
            [
                'John',
                'Green',
                'Medium',
            ],
        ];

        $this->table->setCaption('Awesome table');

        $subtotal = 12345;

        $this->table->setFooting('Subtotal', $subtotal);

        $table = $this->table->generate($data);

        // Test the table header
        $this->assertStringContainsString('<th>Name</th>', $table);
        $this->assertStringContainsString('<th>Color</th>', $table);
        $this->assertStringContainsString('<th>Size</th>', $table);

        // Test the first entry
        $this->assertStringContainsString('<td>Fred</td>', $table);
        $this->assertStringContainsString('<td>Blue</td>', $table);
        $this->assertStringContainsString('<td>Small</td>', $table);

        // Test entry with attribute
        $this->assertStringContainsString('<td class="cssMary">Mary</td>', $table);
        $this->assertStringContainsString('<td class="cssRed">Red</td>', $table);
        $this->assertStringContainsString('<td class="cssLarge">Large</td>', $table);

        // Check for the caption
        $this->assertStringContainsString('<caption>Awesome table</caption>', $table);

        // Test the table footing
        $this->assertStringContainsString('<td>Subtotal</td>', $table);
        $this->assertStringContainsString('<td>12345</td>', $table);
    }

    public function testGenerateTdWithClassStyle(): void
    {
        $template = [
            'table_open'         => '<table border="1" cellpadding="4" cellspacing="0">',
            'thead_open'         => '<thead>',
            'thead_close'        => '</thead>',
            'heading_row_start'  => '<tr>',
            'heading_row_end'    => '</tr>',
            'heading_cell_start' => '<td>',
            'heading_cell_end'   => '</td>',
            'tfoot_open'         => '<tfoot>',
            'tfoot_close'        => '</tfoot>',
            'footing_row_start'  => '<tr>',
            'footing_row_end'    => '</tr>',
            'footing_cell_start' => '<td>',
            'footing_cell_end'   => '</td>',
            'tbody_open'         => '<tbody>',
            'tbody_close'        => '</tbody>',
            'row_start'          => '<tr>',
            'row_end'            => '</tr>',
            'cell_start'         => '<td>',
            'cell_end'           => '</td>',
            'row_alt_start'      => '<tr>',
            'row_alt_end'        => '</tr>',
            'cell_alt_start'     => '<td>',
            'cell_alt_end'       => '</td>',
            'table_close'        => '</table>',
        ];

        $this->table->setTemplate($template);
        $this->table->setHeading([['data' => 'Name', 'class' => 'tdk'], ['data' => 'Amount', 'class' => 'tdr', 'style' => $this->styleTableOne]]);

        $this->table->addRow(['Fred', 1]);
        $this->table->addRow(['Mary', 3]);
        $this->table->addRow(['John', 6]);

        $this->table->setFooting([['data' => 'Total', 'class' => 'thk'], ['data' => '<small class="text-light">IDR <span class="badge badge-info">10</span></small>', 'class' => 'thr', 'style' => $this->styleTableTwo]]);

        $table = $this->table->generate();

        // Header
        $this->assertStringContainsString('<td class="tdk">Name</td>', $table);
        $this->assertStringContainsString('<td style="' . $this->styleTableOne . '" class="tdr">Amount</td>', $table);

        // Footer
        $this->assertStringContainsString('<td class="thk">Total</td>', $table);
        $this->assertStringContainsString('<td style="' . $this->styleTableTwo . '" class="thr"><small class="text-light">IDR <span class="badge badge-info">10</span></small></td>', $table);
    }

    public function testGenerateThWithClassStyle(): void
    {
        $template = [
            'table_open'         => '<table border="1" cellpadding="4" cellspacing="0">',
            'thead_open'         => '<thead>',
            'thead_close'        => '</thead>',
            'heading_row_start'  => '<tr>',
            'heading_row_end'    => '</tr>',
            'heading_cell_start' => '<th>',
            'heading_cell_end'   => '</th>',
            'tfoot_open'         => '<tfoot>',
            'tfoot_close'        => '</tfoot>',
            'footing_row_start'  => '<tr>',
            'footing_row_end'    => '</tr>',
            'footing_cell_start' => '<th>',
            'footing_cell_end'   => '</th>',
            'tbody_open'         => '<tbody>',
            'tbody_close'        => '</tbody>',
            'row_start'          => '<tr>',
            'row_end'            => '</tr>',
            'cell_start'         => '<td>',
            'cell_end'           => '</td>',
            'row_alt_start'      => '<tr>',
            'row_alt_end'        => '</tr>',
            'cell_alt_start'     => '<td>',
            'cell_alt_end'       => '</td>',
            'table_close'        => '</table>',
        ];

        $this->table->setTemplate($template);
        $this->table->setHeading([['data' => 'Name', 'class' => 'tdk'], ['data' => 'Amount', 'class' => 'tdr', 'style' => $this->styleTableOne]]);

        $this->table->addRow(['Fred', 1]);
        $this->table->addRow(['Mary', 3]);
        $this->table->addRow(['John', 6]);

        $this->table->setFooting([['data' => 'Total', 'class' => 'thk'], ['data' => '<small class="text-light">IDR <span class="badge badge-info">10</span></small>', 'class' => 'thr', 'style' => $this->styleTableTwo]]);

        $table = $this->table->generate();

        // Header
        $this->assertStringContainsString('<th class="tdk">Name</th>', $table);
        $this->assertStringContainsString('<th style="' . $this->styleTableOne . '" class="tdr">Amount</th>', $table);

        // Footer
        $this->assertStringContainsString('<th class="thk">Total</th>', $table);
        $this->assertStringContainsString('<th style="' . $this->styleTableTwo . '" class="thr"><small class="text-light">IDR <span class="badge badge-info">10</span></small></th>', $table);
    }

    public function testGenerateInvalidHeadingFooting(): void
    {
        $template = [
            'table_open'         => '<table border="1" cellpadding="4" cellspacing="0">',
            'thead_open'         => '<thead>',
            'thead_close'        => '</thead>',
            'heading_row_start'  => '<tr>',
            'heading_row_end'    => '</tr>',
            'heading_cell_start' => '<header>',
            'heading_cell_end'   => '</header>',
            'tfoot_open'         => '<tfoot>',
            'tfoot_close'        => '</tfoot>',
            'footing_row_start'  => '<tr>',
            'footing_row_end'    => '</tr>',
            'footing_cell_start' => '<footer>',
            'footing_cell_end'   => '</footer>',
            'tbody_open'         => '<tbody>',
            'tbody_close'        => '</tbody>',
            'row_start'          => '<tr>',
            'row_end'            => '</tr>',
            'cell_start'         => '<td>',
            'cell_end'           => '</td>',
            'row_alt_start'      => '<tr>',
            'row_alt_end'        => '</tr>',
            'cell_alt_start'     => '<td>',
            'cell_alt_end'       => '</td>',
            'table_close'        => '</table>',
        ];

        $this->table->setTemplate($template);
        $this->table->setHeading([['data' => 'Name', 'class' => 'tdk'], ['data' => 'Amount', 'class' => 'tdr', 'style' => $this->styleTableOne]]);

        $this->table->addRow(['Fred', 1]);
        $this->table->addRow(['Mary', 3]);
        $this->table->addRow(['John', 6]);

        $this->table->setFooting([['data' => 'Total', 'class' => 'thk'], ['data' => '<small class="text-light">IDR <span class="badge badge-info">10</span></small>', 'class' => 'thr', 'style' => $this->styleTableTwo]]);

        $table = $this->table->generate();

        // Header
        $this->assertStringContainsString('<header>Name</header>', $table);
        $this->assertStringContainsString('<header>Amount</header>', $table);

        // Footer
        $this->assertStringContainsString('<footer>Total</footer>', $table);
        $this->assertStringContainsString('<footer><small class="text-light">IDR <span class="badge badge-info">10</span></small></footer>', $table);
    }

    public function testGenerateInvalidHeadingFootingHTML(): void
    {
        $template = [
            'table_open'         => '<table border="1" cellpadding="4" cellspacing="0">',
            'thead_open'         => '<thead>',
            'thead_close'        => '</thead>',
            'heading_row_start'  => '<tr>',
            'heading_row_end'    => '</tr>',
            'heading_cell_start' => 'th>',
            'heading_cell_end'   => '</th>',
            'tfoot_open'         => '<tfoot>',
            'tfoot_close'        => '</tfoot>',
            'footing_row_start'  => '<tr>',
            'footing_row_end'    => '</tr>',
            'footing_cell_start' => 'td>',
            'footing_cell_end'   => '</td>',
            'tbody_open'         => '<tbody>',
            'tbody_close'        => '</tbody>',
            'row_start'          => '<tr>',
            'row_end'            => '</tr>',
            'cell_start'         => '<td>',
            'cell_end'           => '</td>',
            'row_alt_start'      => '<tr>',
            'row_alt_end'        => '</tr>',
            'cell_alt_start'     => '<td>',
            'cell_alt_end'       => '</td>',
            'table_close'        => '</table>',
        ];

        $this->table->setTemplate($template);
        $this->table->setHeading([['data' => 'Name', 'class' => 'tdk'], ['data' => 'Amount', 'class' => 'tdr', 'style' => $this->styleTableOne]]);

        $this->table->addRow(['Fred', 1]);
        $this->table->addRow(['Mary', 3]);
        $this->table->addRow(['John', 6]);

        $this->table->setFooting([['data' => 'Total', 'class' => 'thk'], ['data' => '<small class="text-light">IDR <span class="badge badge-info">10</span></small>', 'class' => 'thr', 'style' => $this->styleTableTwo]]);

        $table = $this->table->generate();

        // Header
        $this->assertStringContainsString('th>Name</th>', $table);
        $this->assertStringContainsString('th>Amount</th>', $table);

        // Footer
        $this->assertStringContainsString('td>Total</td>', $table);
        $this->assertStringContainsString('td><small class="text-light">IDR <span class="badge badge-info">10</span></small></td>', $table);
    }

    public function testGenerateEmptyCell(): void
    {
        // Prepare the data
        $data = [
            [
                'Name',
                'Color',
                'Size',
            ],
            [
                'Fred',
                'Blue',
                'Small',
            ],
            [
                'Mary',
                'Red',
                null,
            ],
            [
                'John',
                'Green',
                'Medium',
            ],
        ];

        $this->table->setCaption('Awesome table');
        $this->table->setEmpty('Huh?');
        $table = $this->table->generate($data);

        $this->assertStringContainsString('<td>Huh?</td>', $table);
    }

    public function testWithConfig(): void
    {
        $customSettings = [
            'table_open' => '<table border="1" cellpadding="2" cellspacing="1" class="mytable">',
        ];

        $table = new Table($customSettings);

        // Prepare the data
        $data = [
            [
                'Name',
                'Color',
                'Size',
            ],
            [
                'Fred',
                'Blue',
                'Small',
            ],
            [
                'Mary',
                'Red',
                'Large',
            ],
            [
                'John',
                'Green',
                'Medium',
            ],
        ];

        $generated = $table->generate($data);

        $this->assertStringContainsString('<table border="1" cellpadding="2" cellspacing="1" class="mytable">', $generated);
    }

    public function testGenerateFromDBResult(): void
    {
        // This needs to be passed by reference to CI_DB_result::__construct()
        $dummy           = new stdClass();
        $dummy->connID   = null;
        $dummy->resultID = null;
        $DBResult        = new DBResultDummy($dummy->connID, $dummy->resultID); // @phpstan-ignore argument.type, argument.type (deliberately null, exercising the fallback path)

        $table = $this->table->generate($DBResult);

        // Test the table header
        $this->assertStringContainsString('<th>name</th>', $table);
        $this->assertStringContainsString('<th>email</th>', $table);

        // Test the first entry
        $this->assertStringContainsString('<td>John Doe</td>', $table);
        $this->assertStringContainsString('<td>foo@bar.com</td>', $table);
    }

    public function testUndefined(): void
    {
        // Prepare the data
        $data = [];

        $table = $this->table->generate($data);

        $this->assertSame('Undefined table data', $table);
    }

    public function testCallback(): void
    {
        $this->table->setHeading('Name', 'Color', 'Size');
        $this->table->addRow('Fred', '<strong>Blue</strong>', 'Small');

        $this->table->function = 'htmlspecialchars';

        $generated = $this->table->generate();

        $this->assertStringContainsString('<td>Fred</td><td>&lt;strong&gt;Blue&lt;/strong&gt;</td><td>Small</td>', $generated);
    }

    public function testInvalidCallback(): void
    {
        $this->table->setHeading('Name', 'Color', 'Size');
        $this->table->addRow('Fred', '<strong>Blue</strong>', 'Small');

        $this->table->function = 'ticklemyfancy'; // @phpstan-ignore assign.propertyType (needed for testing)

        $generated = $this->table->generate();

        $this->assertStringContainsString('<td>Fred</td><td><strong>Blue</strong></td><td>Small</td>', $generated);
    }

    /**
     * @param array<string, string>     $heading
     * @param array<string, int|string> $row
     */
    #[DataProvider('orderedColumnUsecases')]
    public function testAddRowAndGenerateOrderedColumns(array $heading, array $row, string $expectContainsString): void
    {
        $this->table->setHeading($heading);
        $this->table->setSyncRowsWithHeading(true);
        $this->table->addRow($row);

        $generated = $this->table->generate();

        $this->assertStringContainsString($expectContainsString, $generated);
    }

    /**
     * @param array<string, string>     $heading
     * @param array<string, int|string> $row
     */
    #[DataProvider('orderedColumnUsecases')]
    public function testGenerateOrderedColumns(array $heading, array $row, string $expectContainsString): void
    {
        $this->table->setHeading($heading);
        $this->table->setSyncRowsWithHeading(true);

        $generated = $this->table->generate([$row]);
        $this->assertStringContainsString($expectContainsString, $generated);
    }

    /**
     * @return iterable<string, array{heading: array<string, string>, row: array<string, int|string>, expectContainsString: string}>
     */
    public static function orderedColumnUsecases(): iterable
    {
        yield from [
            'reorder example #1' => [
                'heading'              => ['id' => 'ID', 'name' => 'Name', 'age' => 'Age'],
                'row'                  => ['name' => 'Max', 'age' => 30, 'id' => 5],
                'expectContainsString' => '<td>5</td><td>Max</td><td>30</td>',
            ],
            'reorder example #2' => [
                'heading'              => ['id' => 'ID', 'age' => 'Age', 'name' => 'Name'],
                'row'                  => ['name' => 'Fred', 'age' => 30, 'id' => 5],
                'expectContainsString' => '<td>5</td><td>30</td><td>Fred</td>',
            ],
            '2 col heading, 3 col data row' => [
                'heading'              => ['id' => 'ID', 'name' => 'Name'],
                'row'                  => ['name' => 'Fred', 'age' => 30, 'id' => 5],
                'expectContainsString' => '<td>5</td><td>Fred</td>',
            ],
            '3 col heading, 2 col data row' => [
                'heading'              => ['id' => 'ID', 'age' => 'Age', 'name' => 'Name'],
                'row'                  => ['name' => 'Fred', 'id' => 5],
                'expectContainsString' => '<td>5</td><td></td><td>Fred</td>',
            ],
            '(critical case) heading is list, data is assoc array' => [
                'heading'              => ['ID', 'Age', 'Name'],
                'row'                  => ['name' => 'Fred', 'id' => 5, 'age' => 30],
                'expectContainsString' => '<td></td><td></td><td></td>',
            ],
            '(critical case) heading is list, data is list' => [
                'heading'              => ['ID', 'Age', 'Name'],
                'row'                  => ['Fred', 5, 30],
                'expectContainsString' => '<td>Fred</td><td>5</td><td>30</td>',
            ],
            '(critical case) heading is list has more than data list' => [
                'heading'              => ['ID', 'Age'],
                'row'                  => ['Fred', 5, 30],
                'expectContainsString' => '<td>Fred</td><td>5</td>',
            ],
            '(critical case) heading is list has less than data list' => [
                'heading'              => ['ID', 'Age', 'Name'],
                'row'                  => [30, 'Fred'],
                'expectContainsString' => '<td>30</td><td>Fred</td><td></td>',
            ],
        ];
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/8051
     */
    public function testGenerateTableWithHeadingContainFieldNamedData(): void
    {
        $table = new Table();
        $table->setHeading([
            'codigo'         => 'Codigo Orçamento',
            'data'           => 'Data do Orçamento',
            'tipo_desconto'  => 'Tipo de Desconto',
            'valor_desconto' => 'Valor do Desconto',
        ])->setSyncRowsWithHeading(true);

        $sampleData = [
            [
                'id'             => 1,
                'id_cliente'     => 1,
                'codigo'         => 'codigo1',
                'data'           => '2023-10-16 21:53:25',
                'tipo_desconto'  => 'NENHUM',
                'valor_desconto' => '',
                'created_at'     => '2023-10-16 21:53:25',
                'updated_at'     => '2023-10-16 21:53:25',
                'deleted_at'     => '',
            ],
            [
                'id'             => 2,
                'id_cliente'     => 2,
                'codigo'         => 'codigo2',
                'data'           => '2023-10-16 21:53:25',
                'tipo_desconto'  => 'REAL',
                'valor_desconto' => 10.00,
                'created_at'     => '2023-10-16 21:53:25',
                'updated_at'     => '2023-10-16 21:53:25',
                'deleted_at'     => '',
            ],
            [
                'id'             => 3,
                'id_cliente'     => 3,
                'codigo'         => 'codigo3',
                'data'           => '2023-10-16 21:53:25',
                'tipo_desconto'  => 'PERCENTUAL',
                'valor_desconto' => 10.00,
                'created_at'     => '2023-10-16 21:53:25',
                'updated_at'     => '2023-10-16 21:53:25',
                'deleted_at'     => '',
            ],
        ];

        $generated = $table->generate($sampleData);

        $this->assertStringContainsString('<th>Codigo Orçamento</th><th>Data do Orçamento</th><th>Tipo de Desconto</th><th>Valor do Desconto</th>', $generated);

        $this->assertStringContainsString('<td>codigo1</td><td>2023-10-16 21:53:25</td><td>NENHUM</td><td></td>', $generated);
        $this->assertStringContainsString('<td>codigo2</td><td>2023-10-16 21:53:25</td><td>REAL</td><td>10</td>', $generated);
        $this->assertStringContainsString('<td>codigo3</td><td>2023-10-16 21:53:25</td><td>PERCENTUAL</td><td>10</td>', $generated);
    }

    public function testAddStringableRowData(): void
    {
        $valueObject = new class ('') extends stdClass {
            public function __construct(public int|string $value)
            {
            }

            #[Override]
            public function __toString(): string
            {
                return (string) $this->value;
            }
        };

        $this->table->setHeading(new $valueObject('Name'), new $valueObject('Color'), new $valueObject('Size'))
            ->addRow(new $valueObject('Fred'), new $valueObject('<strong>Blue</strong>'), new $valueObject(46));

        $generated = $this->table->generate(
            [
                [new $valueObject('Ivan'), new $valueObject('<strong>Green</strong>'), new $valueObject(52)],
            ],
        );

        $this->assertSame(
            <<<'HTML'
                <table border="0" cellpadding="4" cellspacing="0">
                <thead>
                <tr>
                <th>Name</th><th>Color</th><th>Size</th></tr>
                </thead>
                <tbody>
                <tr>
                <td>Fred</td><td><strong>Blue</strong></td><td>46</td></tr>
                <tr>
                <td>Ivan</td><td><strong>Green</strong></td><td>52</td></tr>
                </tbody>
                </table>
                HTML,
            $generated,
        );
    }

    public function testSyncRowsWithHeadingFalseAndAutoHeadingTrue(): void
    {
        $this->table->autoHeading = true;
        $this->table->setSyncRowsWithHeading(false);

        $generatedDefault = $this->table->generate([
            ['Id', 'Name', 'Age'],
            ['name' => 'Fred', 'age' => 30, 'id' => 5],
        ]);
        $expectedDefault = <<<'HTML'
            <table border="0" cellpadding="4" cellspacing="0">
            <thead>
            <tr>
            <th>Id</th><th>Name</th><th>Age</th></tr>
            </thead>
            <tbody>
            <tr>
            <td>Fred</td><td>30</td><td>5</td></tr>
            </tbody>
            </table>
            HTML;
        $this->assertSame($expectedDefault, $generatedDefault);
    }

    public function testGenerateFromDBResultWithSyncAndAutoHeading(): void
    {
        $dummy           = new stdClass();
        $dummy->connID   = null;
        $dummy->resultID = null;
        $result          = new DBResultDummy($dummy->connID, $dummy->resultID); // @phpstan-ignore argument.type, argument.type (deliberately null, exercising the fallback path)

        $this->table->autoHeading = true;
        $this->table->setSyncRowsWithHeading(true);

        $generated = $this->table->generate($result);

        $expected = <<<'HTML'
            <table border="0" cellpadding="4" cellspacing="0">
            <thead>
            <tr>
            <th>name</th><th>email</th></tr>
            </thead>
            <tbody>
            <tr>
            <td>John Doe</td><td>john@doe.com</td></tr>
            <tr>
            <td>Foo Bar</td><td>foo@bar.com</td></tr>
            </tbody>
            </table>
            HTML;
        $this->assertSame($expected, $generated);
    }

    public function testUnexpectedIfSyncRowsWithHeadingTrueAndAutoHeadingTrue(): void
    {
        $this->table->autoHeading = true;
        $this->table->setSyncRowsWithHeading(true);

        $generatedSynced = $this->table->generate([
            ['name' => 'Fred', 'age' => 30, 'id' => 5],
            ['age' => 25, 'name' => 'John', 'id' => 7],
        ]);
        $expectedSynced = <<<'HTML'
            <table border="0" cellpadding="4" cellspacing="0">
            <thead>
            <tr>
            <th>Fred</th><th>30</th><th>5</th></tr>
            </thead>
            <tbody>
            <tr>
            <td>John</td><td>25</td><td>7</td></tr>
            </tbody>
            </table>
            HTML;
        $this->assertSame($expectedSynced, $generatedSynced);
    }
}
