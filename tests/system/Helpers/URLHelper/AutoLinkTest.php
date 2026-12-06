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

namespace CodeIgniter\Helpers\URLHelper;

use CodeIgniter\Test\CIUnitTestCase;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * @internal
 */
#[Group('Others')]
final class AutoLinkTest extends CIUnitTestCase
{
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->resetServices();
    }

    #[DataProvider('provideAutoLinkUrl')]
    public function testAutoLinkUrl(string $in, string $out): void
    {
        $this->assertSame($out, auto_link($in, 'url'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideAutoLinkUrl(): iterable
    {
        return [
            'test01' => [
                'www.codeigniter.com test',
                '<a href="http://www.codeigniter.com">www.codeigniter.com</a> test',
            ],
            'test02' => [
                'This is my noreply@codeigniter.com test',
                'This is my noreply@codeigniter.com test',
            ],
            'test03' => [
                '<br>www.google.com',
                '<br><a href="http://www.google.com">www.google.com</a>',
            ],
            'test04' => [
                'Download CodeIgniter at www.codeigniter.com. Period test.',
                'Download CodeIgniter at <a href="http://www.codeigniter.com">www.codeigniter.com</a>. Period test.',
            ],
            'test05' => [
                'Download CodeIgniter at www.codeigniter.com, comma test',
                'Download CodeIgniter at <a href="http://www.codeigniter.com">www.codeigniter.com</a>, comma test',
            ],
            'test06' => [
                'This one: ://codeigniter.com must not break this one: http://codeigniter.com',
                'This one: ://codeigniter.com must not break this one: <a href="http://codeigniter.com">http://codeigniter.com</a>',
            ],
            'test07' => [
                'Visit example.com or email foo@bar.com',
                'Visit example.com or email foo@bar.com',
            ],
            'test08' => [
                'Visit www.example.com or email foo@bar.com',
                'Visit <a href="http://www.example.com">www.example.com</a> or email foo@bar.com',
            ],
            'trailing slash' => [
                'Trailing slash: https://codeigniter.com/ fubar',
                'Trailing slash: <a href="https://codeigniter.com/">https://codeigniter.com/</a> fubar',
            ],
        ];
    }

    #[DataProvider('provideAutoLinkEmail')]
    public function testAutoLinkEmail(string $in, string $out): void
    {
        $this->assertSame($out, auto_link($in, 'email'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideAutoLinkEmail(): iterable
    {
        return [
            'test01' => [
                'www.codeigniter.com test',
                'www.codeigniter.com test',
            ],
            'test02' => [
                'This is my noreply@codeigniter.com test',
                "This is my <script>var l=new Array();l[0] = '>';l[1] = 'a';l[2] = '/';l[3] = '<';l[4] = '|109';l[5] = '|111';l[6] = '|99';l[7] = '|46';l[8] = '|114';l[9] = '|101';l[10] = '|116';l[11] = '|105';l[12] = '|110';l[13] = '|103';l[14] = '|105';l[15] = '|101';l[16] = '|100';l[17] = '|111';l[18] = '|99';l[19] = '|64';l[20] = '|121';l[21] = '|108';l[22] = '|112';l[23] = '|101';l[24] = '|114';l[25] = '|111';l[26] = '|110';l[27] = '>';l[28] = '\"';l[29] = '|109';l[30] = '|111';l[31] = '|99';l[32] = '|46';l[33] = '|114';l[34] = '|101';l[35] = '|116';l[36] = '|105';l[37] = '|110';l[38] = '|103';l[39] = '|105';l[40] = '|101';l[41] = '|100';l[42] = '|111';l[43] = '|99';l[44] = '|64';l[45] = '|121';l[46] = '|108';l[47] = '|112';l[48] = '|101';l[49] = '|114';l[50] = '|111';l[51] = '|110';l[52] = ':';l[53] = 'o';l[54] = 't';l[55] = 'l';l[56] = 'i';l[57] = 'a';l[58] = 'm';l[59] = '\"';l[60] = '=';l[61] = 'f';l[62] = 'e';l[63] = 'r';l[64] = 'h';l[65] = ' ';l[66] = 'a';l[67] = '<';for (var i = l.length-1; i >= 0; i=i-1) {if (l[i].substring(0, 1) === '|') document.write(\"&#\"+unescape(l[i].substring(1))+\";\");else document.write(unescape(l[i]));}</script> test",
            ],
            'test03' => [
                '<br>www.google.com',
                '<br>www.google.com',
            ],
            'test04' => [
                'Download CodeIgniter at www.codeigniter.com. Period test.',
                'Download CodeIgniter at www.codeigniter.com. Period test.',
            ],
            'test05' => [
                'Download CodeIgniter at www.codeigniter.com, comma test',
                'Download CodeIgniter at www.codeigniter.com, comma test',
            ],
            'test06' => [
                'This one: ://codeigniter.com must not break this one: http://codeigniter.com',
                'This one: ://codeigniter.com must not break this one: http://codeigniter.com',
            ],
            'test07' => [
                'Visit example.com or email foo@bar.com',
                "Visit example.com or email <script>var l=new Array();l[0] = '>';l[1] = 'a';l[2] = '/';l[3] = '<';l[4] = '|109';l[5] = '|111';l[6] = '|99';l[7] = '|46';l[8] = '|114';l[9] = '|97';l[10] = '|98';l[11] = '|64';l[12] = '|111';l[13] = '|111';l[14] = '|102';l[15] = '>';l[16] = '\"';l[17] = '|109';l[18] = '|111';l[19] = '|99';l[20] = '|46';l[21] = '|114';l[22] = '|97';l[23] = '|98';l[24] = '|64';l[25] = '|111';l[26] = '|111';l[27] = '|102';l[28] = ':';l[29] = 'o';l[30] = 't';l[31] = 'l';l[32] = 'i';l[33] = 'a';l[34] = 'm';l[35] = '\"';l[36] = '=';l[37] = 'f';l[38] = 'e';l[39] = 'r';l[40] = 'h';l[41] = ' ';l[42] = 'a';l[43] = '<';for (var i = l.length-1; i >= 0; i=i-1) {if (l[i].substring(0, 1) === '|') document.write(\"&#\"+unescape(l[i].substring(1))+\";\");else document.write(unescape(l[i]));}</script>",
            ],
            'test08' => [
                'Visit www.example.com or email foo@bar.com',
                "Visit www.example.com or email <script>var l=new Array();l[0] = '>';l[1] = 'a';l[2] = '/';l[3] = '<';l[4] = '|109';l[5] = '|111';l[6] = '|99';l[7] = '|46';l[8] = '|114';l[9] = '|97';l[10] = '|98';l[11] = '|64';l[12] = '|111';l[13] = '|111';l[14] = '|102';l[15] = '>';l[16] = '\"';l[17] = '|109';l[18] = '|111';l[19] = '|99';l[20] = '|46';l[21] = '|114';l[22] = '|97';l[23] = '|98';l[24] = '|64';l[25] = '|111';l[26] = '|111';l[27] = '|102';l[28] = ':';l[29] = 'o';l[30] = 't';l[31] = 'l';l[32] = 'i';l[33] = 'a';l[34] = 'm';l[35] = '\"';l[36] = '=';l[37] = 'f';l[38] = 'e';l[39] = 'r';l[40] = 'h';l[41] = ' ';l[42] = 'a';l[43] = '<';for (var i = l.length-1; i >= 0; i=i-1) {if (l[i].substring(0, 1) === '|') document.write(\"&#\"+unescape(l[i].substring(1))+\";\");else document.write(unescape(l[i]));}</script>",
            ],
        ];
    }

    #[DataProvider('provideAutoLinkBoth')]
    public function testAutoLinkBoth(string $in, string $out): void
    {
        $this->assertSame($out, auto_link($in));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideAutoLinkBoth(): iterable
    {
        return [
            'test01' => [
                'www.codeigniter.com test',
                '<a href="http://www.codeigniter.com">www.codeigniter.com</a> test',
            ],
            'test02' => [
                'This is my noreply@codeigniter.com test',
                "This is my <script>var l=new Array();l[0] = '>';l[1] = 'a';l[2] = '/';l[3] = '<';l[4] = '|109';l[5] = '|111';l[6] = '|99';l[7] = '|46';l[8] = '|114';l[9] = '|101';l[10] = '|116';l[11] = '|105';l[12] = '|110';l[13] = '|103';l[14] = '|105';l[15] = '|101';l[16] = '|100';l[17] = '|111';l[18] = '|99';l[19] = '|64';l[20] = '|121';l[21] = '|108';l[22] = '|112';l[23] = '|101';l[24] = '|114';l[25] = '|111';l[26] = '|110';l[27] = '>';l[28] = '\"';l[29] = '|109';l[30] = '|111';l[31] = '|99';l[32] = '|46';l[33] = '|114';l[34] = '|101';l[35] = '|116';l[36] = '|105';l[37] = '|110';l[38] = '|103';l[39] = '|105';l[40] = '|101';l[41] = '|100';l[42] = '|111';l[43] = '|99';l[44] = '|64';l[45] = '|121';l[46] = '|108';l[47] = '|112';l[48] = '|101';l[49] = '|114';l[50] = '|111';l[51] = '|110';l[52] = ':';l[53] = 'o';l[54] = 't';l[55] = 'l';l[56] = 'i';l[57] = 'a';l[58] = 'm';l[59] = '\"';l[60] = '=';l[61] = 'f';l[62] = 'e';l[63] = 'r';l[64] = 'h';l[65] = ' ';l[66] = 'a';l[67] = '<';for (var i = l.length-1; i >= 0; i=i-1) {if (l[i].substring(0, 1) === '|') document.write(\"&#\"+unescape(l[i].substring(1))+\";\");else document.write(unescape(l[i]));}</script> test",
            ],
            'test03' => [
                '<br>www.google.com',
                '<br><a href="http://www.google.com">www.google.com</a>',
            ],
            'test04' => [
                'Download CodeIgniter at www.codeigniter.com. Period test.',
                'Download CodeIgniter at <a href="http://www.codeigniter.com">www.codeigniter.com</a>. Period test.',
            ],
            'test05' => [
                'Download CodeIgniter at www.codeigniter.com, comma test',
                'Download CodeIgniter at <a href="http://www.codeigniter.com">www.codeigniter.com</a>, comma test',
            ],
            'test06' => [
                'This one: ://codeigniter.com must not break this one: http://codeigniter.com',
                'This one: ://codeigniter.com must not break this one: <a href="http://codeigniter.com">http://codeigniter.com</a>',
            ],
            'test07' => [
                'Visit example.com or email foo@bar.com',
                "Visit example.com or email <script>var l=new Array();l[0] = '>';l[1] = 'a';l[2] = '/';l[3] = '<';l[4] = '|109';l[5] = '|111';l[6] = '|99';l[7] = '|46';l[8] = '|114';l[9] = '|97';l[10] = '|98';l[11] = '|64';l[12] = '|111';l[13] = '|111';l[14] = '|102';l[15] = '>';l[16] = '\"';l[17] = '|109';l[18] = '|111';l[19] = '|99';l[20] = '|46';l[21] = '|114';l[22] = '|97';l[23] = '|98';l[24] = '|64';l[25] = '|111';l[26] = '|111';l[27] = '|102';l[28] = ':';l[29] = 'o';l[30] = 't';l[31] = 'l';l[32] = 'i';l[33] = 'a';l[34] = 'm';l[35] = '\"';l[36] = '=';l[37] = 'f';l[38] = 'e';l[39] = 'r';l[40] = 'h';l[41] = ' ';l[42] = 'a';l[43] = '<';for (var i = l.length-1; i >= 0; i=i-1) {if (l[i].substring(0, 1) === '|') document.write(\"&#\"+unescape(l[i].substring(1))+\";\");else document.write(unescape(l[i]));}</script>",
            ],
            'test08' => [
                'Visit www.example.com or email foo@bar.com',
                "Visit <a href=\"http://www.example.com\">www.example.com</a> or email <script>var l=new Array();l[0] = '>';l[1] = 'a';l[2] = '/';l[3] = '<';l[4] = '|109';l[5] = '|111';l[6] = '|99';l[7] = '|46';l[8] = '|114';l[9] = '|97';l[10] = '|98';l[11] = '|64';l[12] = '|111';l[13] = '|111';l[14] = '|102';l[15] = '>';l[16] = '\"';l[17] = '|109';l[18] = '|111';l[19] = '|99';l[20] = '|46';l[21] = '|114';l[22] = '|97';l[23] = '|98';l[24] = '|64';l[25] = '|111';l[26] = '|111';l[27] = '|102';l[28] = ':';l[29] = 'o';l[30] = 't';l[31] = 'l';l[32] = 'i';l[33] = 'a';l[34] = 'm';l[35] = '\"';l[36] = '=';l[37] = 'f';l[38] = 'e';l[39] = 'r';l[40] = 'h';l[41] = ' ';l[42] = 'a';l[43] = '<';for (var i = l.length-1; i >= 0; i=i-1) {if (l[i].substring(0, 1) === '|') document.write(\"&#\"+unescape(l[i].substring(1))+\";\");else document.write(unescape(l[i]));}</script>",
            ],
            'email starting with "www."' => [
                'this is some text that includes www.email@domain.com which is causing an issue',
                'this is some text that includes ' . safe_mailto('www.email@domain.com') . ' which is causing an issue',
            ],
        ];
    }

    #[DataProvider('provideAutoLinkPopup')]
    public function testAutoLinkPopup(string $in, string $out): void
    {
        $this->assertSame($out, auto_link($in, 'url', true));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideAutoLinkPopup(): iterable
    {
        return [
            'test01' => [
                'www.codeigniter.com test',
                '<a href="http://www.codeigniter.com" target="_blank">www.codeigniter.com</a> test',
            ],
            'test02' => [
                'This is my noreply@codeigniter.com test',
                'This is my noreply@codeigniter.com test',
            ],
            'test03' => [
                '<br>www.google.com',
                '<br><a href="http://www.google.com" target="_blank">www.google.com</a>',
            ],
            'test04' => [
                'Download CodeIgniter at www.codeigniter.com. Period test.',
                'Download CodeIgniter at <a href="http://www.codeigniter.com" target="_blank">www.codeigniter.com</a>. Period test.',
            ],
            'test05' => [
                'Download CodeIgniter at www.codeigniter.com, comma test',
                'Download CodeIgniter at <a href="http://www.codeigniter.com" target="_blank">www.codeigniter.com</a>, comma test',
            ],
            'test06' => [
                'This one: ://codeigniter.com must not break this one: http://codeigniter.com',
                'This one: ://codeigniter.com must not break this one: <a href="http://codeigniter.com" target="_blank">http://codeigniter.com</a>',
            ],
            'test07' => [
                'Visit example.com or email foo@bar.com',
                'Visit example.com or email foo@bar.com',
            ],
            'test08' => [
                'Visit www.example.com or email foo@bar.com',
                'Visit <a href="http://www.example.com" target="_blank">www.example.com</a> or email foo@bar.com',
            ],
        ];
    }

    #[DataProvider('provideEscapedUrls')]
    public function testEscapedUrls(string $input, string $expected): void
    {
        $this->assertSame($expected, auto_link($input, 'url'));
        $this->assertSame($expected, auto_link($input));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideEscapedUrls(): iterable
    {
        yield 'attribute injection' => [
            'http://example.com/test"onmouseover="document.body.dataset.pwned=1',
            '<a href="http://example.com/test&quot;onmouseover=&quot;document.body.dataset.pwned=1">http://example.com/test&quot;onmouseover=&quot;document.body.dataset.pwned=1</a>',
        ];

        yield 'reported payload with parentheses' => [
            'http://example.com/test"onmouseover="alert(document.cookie)',
            '<a href="http://example.com/test&quot;onmouseover=&quot;alert">http://example.com/test&quot;onmouseover=&quot;alert</a>(document.cookie)',
        ];

        yield 'single quote in path' => [
            "https://example.com/it's",
            '<a href="https://example.com/it&apos;s">https://example.com/it&apos;s</a>',
        ];

        yield 'query string' => [
            'https://example.com/search?a=1&b=2',
            '<a href="https://example.com/search?a=1&amp;b=2">https://example.com/search?a=1&amp;b=2</a>',
        ];

        yield 'escaped query string' => [
            'https://example.com/search?a=1&amp;b=2',
            '<a href="https://example.com/search?a=1&amp;b=2">https://example.com/search?a=1&amp;b=2</a>',
        ];

        yield 'escaped attribute injection' => [
            'http://example.com/test&quot;onmouseover=&quot;document.body.dataset.pwned=1',
            '<a href="http://example.com/test&quot;onmouseover=&quot;document.body.dataset.pwned=1">http://example.com/test&quot;onmouseover=&quot;document.body.dataset.pwned=1</a>',
        ];

        yield 'numeric entities' => [
            'https://example.com/path&#34;onclick=&#x22;alert',
            '<a href="https://example.com/path&#34;onclick=&#x22;alert">https://example.com/path&#34;onclick=&#x22;alert</a>',
        ];

        yield 'entity at the end' => [
            'https://example.com/path&amp;',
            '<a href="https://example.com/path&amp;">https://example.com/path&amp;</a>',
        ];

        yield 'escaped quote at the end' => [
            'https://example.com/path&quot;',
            '<a href="https://example.com/path">https://example.com/path</a>&quot;',
        ];

        yield 'escaped quotes around url' => [
            esc('"https://example.com/path" and \'https://example.org/path\''),
            '&quot;<a href="https://example.com/path">https://example.com/path</a>&quot; and &#039;<a href="https://example.org/path">https://example.org/path</a>&#039;',
        ];

        yield 'escaped angle brackets around url' => [
            esc('<https://example.com/path>'),
            '&lt;<a href="https://example.com/path">https://example.com/path</a>&gt;',
        ];

        yield 'numeric quote and angle bracket entities at the end' => [
            'https://example.com/a&#34; https://example.com/b&#x27; https://example.com/c&#062; https://example.com/d&#X3C;',
            '<a href="https://example.com/a">https://example.com/a</a>&#34; <a href="https://example.com/b">https://example.com/b</a>&#x27; <a href="https://example.com/c">https://example.com/c</a>&#062; <a href="https://example.com/d">https://example.com/d</a>&#X3C;',
        ];

        yield 'HTML5 entity' => [
            'https://example.com/path&apos;s',
            '<a href="https://example.com/path&apos;s">https://example.com/path&apos;s</a>',
        ];

        yield 'unterminated entity' => [
            'https://example.com/path&#34onclick=alert',
            '<a href="https://example.com/path&amp;#34onclick=alert">https://example.com/path&amp;#34onclick=alert</a>',
        ];

        yield 'invalid UTF-8 is replaced' => [
            "https://example.com/path\xFFx",
            '<a href="https://example.com/path�x">https://example.com/path�x</a>',
        ];

        yield 'escaped markup stays text' => [
            'https://example.com/path&lt;img/src=x/onerror=alert&gt;',
            '<a href="https://example.com/path&lt;img/src=x/onerror=alert">https://example.com/path&lt;img/src=x/onerror=alert</a>&gt;',
        ];

        yield 'percent encoded quotes' => [
            'https://example.com/path%22onclick=%22alert',
            '<a href="https://example.com/path%22onclick=%22alert">https://example.com/path%22onclick=%22alert</a>',
        ];

        yield 'www prefix' => [
            'www.example.com/path"onclick="alert',
            '<a href="http://www.example.com/path&quot;onclick=&quot;alert">www.example.com/path&quot;onclick=&quot;alert</a>',
        ];

        yield 'uppercase www prefix' => [
            'WWW.example.com/path',
            '<a href="http://WWW.example.com/path">WWW.example.com/path</a>',
        ];

        yield 'multiple urls and trailing punctuation' => [
            'https://example.com/path?a=1&b=2, https://example.org/path.',
            '<a href="https://example.com/path?a=1&amp;b=2">https://example.com/path?a=1&amp;b=2</a>, <a href="https://example.org/path">https://example.org/path</a>.',
        ];

        yield 'url surrounded by prose' => [
            "Read the guide at https://example.com/search?a=1&b=2 for more details.\nThe rest of the text stays unchanged.",
            "Read the guide at <a href=\"https://example.com/search?a=1&amp;b=2\">https://example.com/search?a=1&amp;b=2</a> for more details.\nThe rest of the text stays unchanged.",
        ];

        yield 'attribute injection surrounded by prose' => [
            'Before the link: https://example.com/path"onmouseover="document.body.dataset.pwned=1 and after the link.',
            'Before the link: <a href="https://example.com/path&quot;onmouseover=&quot;document.body.dataset.pwned=1">https://example.com/path&quot;onmouseover=&quot;document.body.dataset.pwned=1</a> and after the link.',
        ];

        yield 'unsafe scheme between valid links in prose' => [
            'First visit https://example.com/path then javascript://example.org/%0Aalert`1`//x and finally https://example.net/path for details.',
            'First visit <a href="https://example.com/path">https://example.com/path</a> then javascript://example.org/%0Aalert`1`//x and finally <a href="https://example.net/path">https://example.net/path</a> for details.',
        ];
    }

    #[DataProvider('provideUnsafeSchemes')]
    public function testUnsafeSchemes(string $input, string $type, bool $popup): void
    {
        $this->assertSame($input, auto_link($input, $type, $popup));
        $this->assertSame(esc($input), auto_link(esc($input), $type, $popup));
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function provideUnsafeSchemes(): iterable
    {
        foreach (['javascript', 'JaVaScRiPt', 'vbscript', 'VBSCRIPT', 'data', 'DATA'] as $scheme) {
            foreach (['example.com', 'www.example.com'] as $host) {
                foreach (['url', 'both', 'email'] as $type) {
                    foreach ([false, true] as $popup) {
                        yield $scheme . '-' . $host . '-' . $type . '-' . (int) $popup => [
                            $scheme . '://' . $host . '/%0Adocument.body.dataset.pwned=1',
                            $type,
                            $popup,
                        ];
                    }
                }
            }
        }
    }

    public function testPopupEscapesUrl(): void
    {
        $this->assertSame(
            '<a href="https://example.com/path&quot;onclick=&quot;alert" target="_blank">https://example.com/path&quot;onclick=&quot;alert</a>',
            auto_link('https://example.com/path"onclick="alert', 'url', true),
        );
    }

    public function testOtherSchemesRemainSupported(): void
    {
        foreach (['http', 'https', 'ftp', 'ftps', 'ssh', 'git+ssh', 'custom.scheme-1'] as $scheme) {
            $url = $scheme . '://example.com/path';

            $this->assertSame('<a href="' . $url . '">' . $url . '</a>', auto_link($url, 'url'));
        }
    }

    #[DataProvider('provideDoesNotLinkInsideHtmlTags')]
    public function testDoesNotLinkInsideHtmlTags(string $input): void
    {
        $this->assertSame($input, auto_link($input));
        $this->assertSame($input, auto_link($input, 'url'));
        $this->assertSame($input, auto_link($input, 'email'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideDoesNotLinkInsideHtmlTags(): iterable
    {
        yield 'quoted attribute' => ['<span title="https://example.com/path onmouseover=alert">text</span>'];

        yield 'single quoted attribute' => ["<span title='https://example.com/path'>text</span>"];

        yield 'unquoted attribute' => ['<span title=https://example.com/path>text</span>'];

        yield 'greater than in attribute' => ['<span title=">https://example.com/path onmouseover=alert">text</span>'];

        yield 'email in attribute' => ['<span title="foo@example.com">text</span>'];

        yield 'comment' => ['<!-- > https://example.com/path foo@example.com -->'];

        yield 'unclosed attribute' => ['<span title="https://example.com/path'];

        yield 'unclosed comment' => ['<!-- https://example.com/path'];

        yield 'url-like tag name with attributes' => ['<https://example.com/path title="https://example.org/path onmouseover=alert">text'];

        yield 'unsafe scheme wrapped in angle brackets' => ['<javascript://example.com/%0Aalert>'];

        yield 'unfinished tag before url' => ['x<y https://example.com/path foo@example.com'];
    }

    public function testLinksAfterLessThanSign(): void
    {
        $this->assertSame(
            '1 < 2, see <a href="https://a.com/p">https://a.com/p</a>',
            auto_link('1 < 2, see https://a.com/p'),
        );
    }

    public function testLinksAfterEscapedLessThanSign(): void
    {
        $this->assertSame(
            'a&lt;b, <a href="https://a.com/p">https://a.com/p</a>',
            auto_link(esc('a<b, https://a.com/p')),
        );
    }

    public function testLinksUrlWrappedInAngleBrackets(): void
    {
        $this->assertSame(
            'See <<a href="https://example.com/path/">https://example.com/path/</a>> and <<a href="http://www.example.org">www.example.org</a>>.',
            auto_link('See <https://example.com/path/> and <www.example.org>.', 'url'),
        );
    }

    public function testLinksEmailWrappedInAngleBrackets(): void
    {
        $this->assertSame(
            'Contact <' . safe_mailto('foo@example.com') . '>.',
            auto_link('Contact <foo@example.com>.', 'email'),
        );
    }

    public function testHtmlAndSurroundingText(): void
    {
        $this->assertSame(
            '<span title="https://example.com/path"><a href="https://example.org/path">https://example.org/path</a></span>',
            auto_link('<span title="https://example.com/path">https://example.org/path</span>', 'url'),
        );
    }

    public function testEmailInUrlIsNotProcessedAgain(): void
    {
        $this->assertSame(
            '<a href="https://example.com/foo@example.org">https://example.com/foo@example.org</a>',
            auto_link('https://example.com/foo@example.org'),
        );
    }

    public function testUrlAndEmailInSameText(): void
    {
        $this->assertSame(
            '<a href="https://example.com/path">https://example.com/path</a> ' . safe_mailto('foo@example.org'),
            auto_link('https://example.com/path foo@example.org'),
        );
    }

    public function testLongUrl(): void
    {
        $url = 'https://example.com/' . str_repeat('a', 100_000);

        $this->assertSame('<a href="' . $url . '">' . $url . '</a>', auto_link($url, 'url'));
    }

    public function testLongTagBeforeUrl(): void
    {
        $tag = '<span title=' . str_repeat('a', 100_000) . '>';

        $this->assertSame(
            $tag . '<a href="https://example.com/path">https://example.com/path</a></span>',
            auto_link($tag . 'https://example.com/path</span>', 'url'),
        );
    }

    public function testLongUnfinishedTagAfterUrl(): void
    {
        $tag = 'x<y ' . str_repeat('a', 100_000);

        $this->assertSame(
            '<a href="https://example.com/path">https://example.com/path</a> ' . $tag,
            auto_link('https://example.com/path ' . $tag, 'url'),
        );
    }

    public function testRegexFailureLeavesInputUnchanged(): void
    {
        $limit = ini_set('pcre.backtrack_limit', '1');

        try {
            $input = esc('https://example.com/path"onmouseover="alert');

            $this->assertSame($input, auto_link($input));
        } finally {
            ini_set('pcre.backtrack_limit', $limit);
        }
    }
}
