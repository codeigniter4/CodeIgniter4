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

namespace CodeIgniter\Helpers;

use CodeIgniter\Test\CIUnitTestCase;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * @internal
 */
#[Group('Others')]
final class InflectorHelperTest extends CIUnitTestCase
{
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        helper('inflector');
    }

    public function testSingular(): void
    {
        $strings = [
            'matrices'   => 'matrix',
            'vertices'   => 'vertex',
            'indices'    => 'index',
            'apices'     => 'apex',
            'appendices' => 'appendix',
            'codices'    => 'codex',
            'cortices'   => 'cortex',
            'latices'    => 'latex',
            'murices'    => 'murex',
            'vortices'   => 'vortex',
            'complexes'  => 'complex',
            'sexes'      => 'sex',
            'annexes'    => 'annex',
            'duplexes'   => 'duplex',
            'oxen'       => 'ox',
            'aliases'    => 'alias',
            'octupus'    => 'octupus',
            'shoes'      => 'shoe',
            'buses'      => 'bus',
            'campus'     => 'campus',
            'campuses'   => 'campus',
            'mice'       => 'mouse',
            'movies'     => 'movie',
            'series'     => 'series',
            'hives'      => 'hive',
            'lives'      => 'life',
            'analyses'   => 'analysis',
            'men'        => 'man',
            'people'     => 'person',
            'children'   => 'child',
            'statuses'   => 'status',
            'news'       => 'news',
            'us'         => 'us',
            'tests'      => 'test',
            'queries'    => 'query',
            'dogs'       => 'dog',
            'cats'       => 'cat',
            'families'   => 'family',
            'countries'  => 'country',
        ];

        foreach ($strings as $pluralizedString => $singularizedString) {
            $singular = singular($pluralizedString);
            $this->assertSame($singular, $singularizedString);
        }
    }

    public function testPlural(): void
    {
        $strings = [
            'searches'   => 'search',
            'matrices'   => 'matrix',
            'vertices'   => 'vertex',
            'indices'    => 'index',
            'apices'     => 'apex',
            'appendices' => 'appendix',
            'codices'    => 'codex',
            'cortices'   => 'cortex',
            'latices'    => 'latex',
            'murices'    => 'murex',
            'vortices'   => 'vortex',
            'complexes'  => 'complex',
            'sexes'      => 'sex',
            'annexes'    => 'annex',
            'duplexes'   => 'duplex',
            'matrix_ids' => 'matrix_id',
            'oxen'       => 'ox',
            'aliases'    => 'alias',
            'octupus'    => 'octupus',
            'shoes'      => 'shoe',
            'buses'      => 'bus',
            'mice'       => 'mouse',
            'movies'     => 'movie',
            'series'     => 'series',
            'hives'      => 'hive',
            'lives'      => 'life',
            'analyses'   => 'analysis',
            'men'        => 'man',
            'people'     => 'person',
            'children'   => 'child',
            'statuses'   => 'status',
            'news'       => 'news',
            'us'         => 'us',
            'tests'      => 'test',
            'queries'    => 'query',
            'dogs'       => 'dog',
            'cats'       => 'cat',
            'families'   => 'family',
            'countries'  => 'country',
        ];

        foreach ($strings as $pluralizedString => $singularizedString) {
            $plural = plural($singularizedString);
            $this->assertSame($plural, $pluralizedString);
        }
    }

    public function testCounted(): void
    {
        $triplets = [
            [
                3,
                'cat',
                '3 cats',
            ],
            [
                1,
                'cat',
                '1 cat',
            ],
            [
                0,
                'cat',
                '0 cats',
            ],
            [
                3,
                'cats',
                '3 cats',
            ],
            [
                1,
                'cats',
                '1 cat',
            ],
            [
                0,
                'cats',
                '0 cats',
            ],
            [
                3,
                'fish',
                '3 fish',
            ],
            [
                1,
                'fish',
                '1 fish',
            ],
            [
                0,
                'fish',
                '0 fish',
            ],
        ];

        foreach ($triplets as $triplet) {
            $result = counted($triplet[0], $triplet[1]);
            $this->assertSame($triplet[2], $result);
        }
    }

    public function testCamelize(): void
    {
        $strings = [
            'hello from codeIgniter 4' => 'helloFromCodeIgniter4',
            'hello_world'              => 'helloWorld',
        ];

        foreach ($strings as $lowerCasedString => $camelizedString) {
            $camelized = camelize($lowerCasedString);
            $this->assertSame($camelized, $camelizedString);
        }
    }

    public function testPascalize(): void
    {
        $strings = [
            'hello from codeIgniter 4' => 'HelloFromCodeIgniter4',
            'hello_world'              => 'HelloWorld',
        ];

        foreach ($strings as $lowerCasedString => $pascalizedString) {
            $pascalized = pascalize($lowerCasedString);
            $this->assertSame($pascalized, $pascalizedString);
        }
    }

    public function testUnderscore(): void
    {
        $strings = [
            'Hello From CodeIgniter 4' => 'Hello_From_CodeIgniter_4',
            'hello world'              => 'hello_world',
        ];

        foreach ($strings as $spaced => $underscore) {
            $underscored = underscore($spaced);
            $this->assertSame($underscored, $underscore);
        }
    }

    public function testHumanize(): void
    {
        $underscored = [
            'Hello_From_CodeIgniter_4',
            'Hello From CodeIgniter 4',
        ];
        $dashed = [
            'hello-world',
            'Hello World',
        ];

        $humanizedUnderscore = humanize($underscored[0]);
        $humanizedDash       = humanize($dashed[0], '-');
        $this->assertArrayHasKey(1, $underscored, 'Existing keys are: ' . implode(', ', array_keys($underscored)));

        $this->assertSame($humanizedUnderscore, $underscored[1]);
        $this->assertArrayHasKey(1, $dashed, 'Existing keys are: ' . implode(', ', array_keys($dashed)));
        $this->assertSame($humanizedDash, $dashed[1]);

        $this->assertSame('Hello World', humanize('hello/world', '/'));
        $this->assertSame('Hello World', humanize('hello]world', ']'));
        $this->assertSame('Hello World', humanize('hello^world', '^'));
        $this->assertSame('Hello World', humanize('hello\\world', '\\'));
        $this->assertSame('Hello_world', humanize('hello_world', ''));
    }

    public function testIsCountable(): void
    {
        $words = [
            'tip'        => 'advice',
            'fight'      => 'bravery',
            'thing'      => 'equipment',
            'deocration' => 'jewelry',
            'line'       => 'series',
            'letter'     => 'spelling',
        ];

        foreach ($words as $countable => $unCountable) {
            $this->assertTrue(is_pluralizable($countable));
            $this->assertFalse(is_pluralizable($unCountable));
        }
    }

    public function testDasherize(): void
    {
        $strings = [
            'hello_world'              => 'hello-world',
            'Hello_From_CodeIgniter_4' => 'Hello-From-CodeIgniter-4',
        ];

        foreach ($strings as $underscored => $dashed) {
            $dasherized = dasherize($underscored);
            $this->assertSame($dasherized, $dashed);
        }
    }

    #[DataProvider('provideOrdinal')]
    public function testOrdinal(string $suffix, int $number): void
    {
        $this->assertSame($suffix, ordinal($number));
    }

    /**
     * @return iterable<array{string, int}>
     */
    public static function provideOrdinal(): iterable
    {
        return [
            ['st', 1],
            ['nd', 2],
            ['rd', 3],
            ['th', 4],
            ['th', 11],
            ['th', 20],
            ['st', 21],
            ['nd', 22],
            ['rd', 23],
            ['th', 24],
            ['th', 0],
            ['st', -1],
            ['nd', -2],
            ['rd', -3],
            ['th', -4],
            ['th', -11],
            ['th', -12],
            ['th', -13],
            ['st', -21],
            ['th', PHP_INT_MIN],
        ];
    }

    /**
     * Regression test ensuring PHP_INT_MIN does not trigger float promotion
     * or implicit float-to-int conversion diagnostics (E_DEPRECATED / E_WARNING)
     * via abs(PHP_INT_MIN).
     */
    public function testOrdinalPhpIntMinDoesNotTriggerConversionError(): void
    {
        $diagnosticTriggered = false;

        set_error_handler(static function (int $errno) use (&$diagnosticTriggered): bool {
            if (in_array($errno, [E_DEPRECATED, E_WARNING], true)) {
                $diagnosticTriggered = true;

                return true;
            }

            return false;
        });

        try {
            $result = ordinal(PHP_INT_MIN);
        } finally {
            restore_error_handler();
        }

        $this->assertFalse($diagnosticTriggered);
        $this->assertSame('th', $result);
    }

    public function testOrdinalize(): void
    {
        $suffixedNumbers = [
            '1st'   => 1,
            '2nd'   => 2,
            '3rd'   => 3,
            '4th'   => 4,
            '11th'  => 11,
            '20th'  => 20,
            '21st'  => 21,
            '22nd'  => 22,
            '23rd'  => 23,
            '24th'  => 24,
            '0th'   => 0,
            '-1st'  => -1,
            '-11th' => -11,
            '-22nd' => -22,
        ];

        foreach ($suffixedNumbers as $suffixed => $number) {
            $ordinalized = ordinalize($number);
            $this->assertSame($suffixed, $ordinalized);
        }
    }

    public function testDecamelizeToSnakeCase(): void
    {
        $strings = [
            'simpleTest'      => 'simple_test',
            'easy'            => 'easy',
            'HTML'            => 'html',
            'simpleXML'       => 'simple_xml',
            'PDFLoad'         => 'pdf_load',
            'startMIDDLELast' => 'start_middle_last',
            'AString'         => 'a_string',
            'Some4Numbers234' => 'some4_numbers234',
            'TEST123String'   => 'test123_string',
            'hello_world'     => 'hello_world',
            'hello___world'   => 'hello___world',
            '_hello_world_'   => '_hello_world_',
            'HelloWorld'      => 'hello_world',
            'helloWorldFoo'   => 'hello_world_foo',
            'hello_World'     => 'hello_world',
            'hello-world'     => 'hello-world',
            'myHTMLFiLe'      => 'my_html_fi_le',
            'aBaBaB'          => 'a_ba_ba_b',
            'BaBaBa'          => 'ba_ba_ba',
            'libC'            => 'lib_c',
            'a'               => 'a',
            'A'               => 'a',
            'aB'              => 'a_b',
            'AB'              => 'ab',
            'ab'              => 'ab',
            'Ab'              => 'ab',
        ];

        foreach ($strings as $camelized => $expects) {
            $underscored = decamelize($camelized);
            $this->assertSame($expects, $underscored);
        }
    }
}
