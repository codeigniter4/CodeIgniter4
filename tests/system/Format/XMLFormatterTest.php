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

namespace CodeIgniter\Format;

use CodeIgniter\Format\Exceptions\FormatException;
use CodeIgniter\Test\CIUnitTestCase;
use DOMDocument;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use stdClass;
use Stringable;

/**
 * @internal
 */
#[Group('Others')]
final class XMLFormatterTest extends CIUnitTestCase
{
    private XMLFormatter $xmlFormatter;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->xmlFormatter = new XMLFormatter();
    }

    public function testBasicXML(): void
    {
        $data = [
            'foo' => 'bar',
        ];

        $expected = <<<'EOH'
            <?xml version="1.0"?>
            <response><foo>bar</foo></response>

            EOH;

        $this->assertSame($expected, $this->xmlFormatter->format($data));
    }

    public function testFormatXMLWithMultilevelArray(): void
    {
        $data = [
            'foo' => ['bar'],
        ];

        $expected = <<<'EOH'
            <?xml version="1.0"?>
            <response><foo><item0>bar</item0></foo></response>

            EOH;

        $this->assertSame($expected, $this->xmlFormatter->format($data));
    }

    public function testFormatXMLWithMultilevelArrayAndNumericKey(): void
    {
        $data = [
            ['foo'],
        ];

        $expected = <<<'EOH'
            <?xml version="1.0"?>
            <response><item0><item0>foo</item0></item0></response>

            EOH;

        $this->assertSame($expected, $this->xmlFormatter->format($data));
    }

    public function testStringFormatting(): void
    {
        $data     = ['Something'];
        $expected = <<<'EOH'
            <?xml version="1.0"?>
            <response><item0>Something</item0></response>

            EOH;

        $this->assertSame($expected, $this->xmlFormatter->format($data));
    }

    public function testValidatingXmlTags(): void
    {
        $data = [
            'BBB096630BD' => 'foo',
            '096630FR'    => 'bar',
        ];
        $expected = <<<'EOH'
            <?xml version="1.0"?>
            <response><BBB096630BD>foo</BBB096630BD><item096630FR>bar</item096630FR></response>

            EOH;

        $this->assertSame($expected, $this->xmlFormatter->format($data));
    }

    /**
     * @param array<string, string> $input
     */
    #[DataProvider('provideValidatingInvalidTags')]
    public function testValidatingInvalidTags(string $expected, array $input): void
    {
        $expectedXML = <<<EOH
            <?xml version="1.0"?>
            <response><{$expected}>bar</{$expected}></response>

            EOH;

        $this->assertSame($expectedXML, $this->xmlFormatter->format($input));
    }

    /**
     * @return iterable<int, array{0: string, 1: array<string, string>}>
     */
    public static function provideValidatingInvalidTags(): iterable
    {
        return [
            [
                'foo',
                [' foo ' => 'bar'],
            ],
            [
                'foobar',
                ['foo:bar' => 'bar'],
            ],
            [
                'foobar',
                ['foo bar' => 'bar'],
            ],
            [
                'itemxmltest',
                ['xmltest' => 'bar'],
            ],
            [
                'itemXMLtest',
                ['XMLtest' => 'bar'],
            ],
            [
                'itemXmltest',
                ['Xmltest' => 'bar'],
            ],
        ];
    }

    public function testEmptyTagNameAfterSanitization(): void
    {
        $data = [
            '!@#' => 'value',
        ];

        $expected = <<<'EOH'
            <?xml version="1.0"?>
            <response><item>value</item></response>

            EOH;

        $this->assertSame($expected, $this->xmlFormatter->format($data));
    }

    /**
     * @param array<string, string> $input
     */
    #[DataProvider('provideTagNameWithInvalidUTF8Bytes')]
    public function testTagNameWithInvalidUTF8Bytes(string $expectedTag, array $input): void
    {
        $expectedXML = <<<EOH
            <?xml version="1.0"?>
            <response><{$expectedTag}>ok</{$expectedTag}></response>

            EOH;

        $this->assertSame($expectedXML, $this->xmlFormatter->format($input));
    }

    /**
     * @return iterable<int, array{0: string, 1: array<string, string>}>
     */
    public static function provideTagNameWithInvalidUTF8Bytes(): iterable
    {
        return [
            [
                'k',
                ["k\xFF" => 'ok'],
            ],
            [
                'item',
                ["\xFF" => 'ok'],
            ],
            [
                'itemxml',
                ["\xFFxml" => 'ok'],
            ],
            [
                'ke',
                ["ke\xC3" => 'ok'],
            ],
            [
                'item',
                ["\xF4\x90\x80\x80" => 'ok'],
            ],
            [
                'ab',
                ["a\xC3\x28b" => 'ok'],
            ],
        ];
    }

    public function testTagNameSanitizationIsIndependentOfMbSubstituteCharacter(): void
    {
        $originalSubstitute = mb_substitute_character();
        mb_substitute_character(0xFFFD);

        try {
            $expectations = [
                ["k\xFF", 'k'],
                ["\xFF", 'item'],
                ["\xFFxml", 'itemxml'],
            ];

            foreach ($expectations as [$key, $expectedTag]) {
                $expectedXML = <<<EOH
                    <?xml version="1.0"?>
                    <response><{$expectedTag}>ok</{$expectedTag}></response>

                    EOH;

                $this->assertSame($expectedXML, $this->xmlFormatter->format([$key => 'ok']));
                $this->assertSame(0xFFFD, mb_substitute_character());
            }
        } finally {
            mb_substitute_character($originalSubstitute);
        }
    }

    public function testValidUTF8TagNameIsPreserved(): void
    {
        $data = [
            'żółć' => 'ok',
        ];

        $expected = <<<'EOH'
            <?xml version="1.0"?>
            <response><żółć>ok</żółć></response>

            EOH;

        $this->assertSame($expected, $this->xmlFormatter->format($data));
    }

    public function testStringableObjectValue(): void
    {
        $value = new class () implements Stringable {
            #[Override]
            public function __toString(): string
            {
                return 'bar';
            }
        };

        $data = [
            'foo' => $value,
        ];

        $expected = <<<'EOH'
            <?xml version="1.0"?>
            <response><foo>bar</foo></response>

            EOH;

        $this->assertSame($expected, $this->xmlFormatter->format($data));
    }

    public function testNonStringableObjectValueThrows(): void
    {
        $this->expectException(FormatException::class);
        $this->expectExceptionMessage('Cannot convert the value of type "stdClass" to a string for XML output.');

        $this->xmlFormatter->format(['foo' => new stdClass()]);
    }

    public function testDeepNestedArrayToXml(): void
    {
        $data = [
            'data' => [
                'master' => [
                    'name'       => 'Foo',
                    'email'      => 'foo@bar.com',
                    'dependents' => [],
                ],
                'vote' => [
                    'list' => [],
                ],
                'user' => [
                    'account' => [
                        'demo' => [
                            'info' => [
                                'is_banned'     => 'true',
                                'last_login'    => '2020-08-31',
                                'last_login_ip' => '127.0.0.1',
                            ],
                        ],
                    ],
                ],
                'xml' => [
                    'xml_version'  => '1.0',
                    'xml_encoding' => 'utf-8',
                ],
                [
                    'misc' => 'miscellaneous',
                ],
                [
                    'misc_data' => 'miscellaneous data',
                ],
            ],
        ];

        // do not change to tabs!!
        $expectedXML = <<<'EOF'
            <?xml version="1.0"?>
            <response>
              <data>
                <master>
                  <name>Foo</name>
                  <email>foo@bar.com</email>
                  <dependents/>
                </master>
                <vote>
                  <list/>
                </vote>
                <user>
                  <account>
                    <demo>
                      <info>
                        <is_banned>true</is_banned>
                        <last_login>2020-08-31</last_login>
                        <last_login_ip>127.0.0.1</last_login_ip>
                      </info>
                    </demo>
                  </account>
                </user>
                <itemxml>
                  <itemxml_version>1.0</itemxml_version>
                  <itemxml_encoding>utf-8</itemxml_encoding>
                </itemxml>
                <item0>
                  <misc>miscellaneous</misc>
                </item0>
                <item1>
                  <misc_data>miscellaneous data</misc_data>
                </item1>
              </data>
            </response>

            EOF;

        $dom                     = new DOMDocument('1.0');
        $dom->preserveWhiteSpace = false;
        $dom->formatOutput       = true;
        $dom->loadXML($this->xmlFormatter->format($data));

        $this->assertSame($expectedXML, $dom->saveXML());
    }
}
