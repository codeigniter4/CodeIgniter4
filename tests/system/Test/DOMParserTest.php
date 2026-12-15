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

use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * @internal
 */
#[Group('Others')]
final class DOMParserTest extends CIUnitTestCase
{
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        if (! extension_loaded('DOM')) {
            $this->markTestSkipped('DOM extension not loaded.');
        }
    }

    public function testCanRoundTripHTML(): void
    {
        $dom = new DOMParser();

        $html     = '<div><h1>Hello</h1></div>';
        $expected = '<!DOCTYPE html PUBLIC "-//W3C//DTD HTML 4.0 Transitional//EN" "http://www.w3.org/TR/REC-html40/loose.dtd">' . "\n"
                . '<html><body><div><h1>Hello</h1></div></body></html>';

        $this->assertSame($expected . "\n", $dom->withString($html)->getBody());
    }

    public function testParseSelectorWithID(): void
    {
        $dom = new DOMParser();

        $selector = $dom->parseSelector('div#row');
        $this->assertArrayHasKey('tag', $selector, 'Existing keys are: ' . implode(', ', array_keys($selector)));

        $this->assertSame('div', $selector['tag']);
        $this->assertArrayHasKey('id', $selector, 'Existing keys are: ' . implode(', ', array_keys($selector)));
        $this->assertSame('row', $selector['id']);
    }

    public function testParseSelectorWithClass(): void
    {
        $dom = new DOMParser();

        $selector = $dom->parseSelector('div.row');
        $this->assertArrayHasKey('tag', $selector, 'Existing keys are: ' . implode(', ', array_keys($selector)));

        $this->assertSame('div', $selector['tag']);
        $this->assertArrayHasKey('class', $selector, 'Existing keys are: ' . implode(', ', array_keys($selector)));
        $this->assertSame('row', $selector['class']);
    }

    public function testParseSelectorWithClassMultiple(): void
    {
        $dom = new DOMParser();

        $selector = $dom->parseSelector('div.row.another');
        $this->assertArrayHasKey('tag', $selector, 'Existing keys are: ' . implode(', ', array_keys($selector)));

        $this->assertSame('div', $selector['tag']);
        $this->assertArrayHasKey('class', $selector, 'Existing keys are: ' . implode(', ', array_keys($selector)));
        // Only parses the first class
        $this->assertSame('row', $selector['class']);
    }

    public function testParseSelectorWithAttribute(): void
    {
        $dom = new DOMParser();

        $selector = $dom->parseSelector('a[ href = http://example.com ]');
        $this->assertArrayHasKey('tag', $selector, 'Existing keys are: ' . implode(', ', array_keys($selector)));

        $this->assertSame('a', $selector['tag']);
        $this->assertArrayHasKey('attr', $selector, 'Existing keys are: ' . implode(', ', array_keys($selector)));
        $this->assertSame(['href' => 'http://example.com'], $selector['attr']);
    }

    /**
     * @param string $text
     */
    #[DataProvider('provideText')]
    public function testSeeText($text): void
    {
        $dom = new DOMParser();

        $html = '<html><body><h1>' . $text . '</h1></body></html>';
        $dom->withString($html);

        $this->assertTrue($dom->see($text));
    }

    public function testSeeHTML(): void
    {
        $dom = new DOMParser();

        $html = '<html><body><h1>Hello World</h1></body></html>';
        $dom->withString($html);

        $this->assertTrue($dom->see('<h1>'));
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/3984
     */
    public function testSeeHTMLOutsideBodyTag(): void
    {
        $dom = new DOMParser();

        $html = '<html><head><title>My Title</title></head><body><h1>Hello World</h1></body></html>';
        $dom->withString($html);

        $this->assertTrue($dom->see('My Title', 'title'));
    }

    public function testSeeFail(): void
    {
        $dom = new DOMParser();

        $html = '<html><body><h1>Hello World</h1></body></html>';
        $dom->withString($html);

        $this->assertFalse($dom->see('Hello Worlds'));
    }

    /**
     * @param string $text
     */
    #[DataProvider('provideText')]
    public function testSeeElement($text): void
    {
        $dom = new DOMParser();

        $html = '<html><body><h1> ' . $text . '</h1></body></html>';
        $dom->withString($html);

        $this->assertTrue($dom->see($text, 'h1'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideText(): iterable
    {
        return [
            'en' => ['Hello World'],
            'sv' => ['Hej, världen'],
            'ja' => ['こんにちは、世界'],
        ];
    }

    public function testSeeElementPartialText(): void
    {
        $dom = new DOMParser();

        $html = '<html><body><h1>Hello World Wide Web</h1></body></html>';
        $dom->withString($html);

        $this->assertTrue($dom->see('Hello World', 'h1'));
    }

    public function testSeeElementID(): void
    {
        $dom = new DOMParser();

        $html = '<html><body><h1 id="heading">Hello World Wide Web</h1></body></html>';
        $dom->withString($html);

        $this->assertTrue($dom->see('Hello World', '#heading'));
    }

    public function testSeeElementIDZero(): void
    {
        $dom = new DOMParser();

        $html = '<html><body><h1 id="0">Hello World Wide Web</h1></body></html>';
        $dom->withString($html);

        $this->assertTrue($dom->see('Hello World', '#0'));
    }

    public function testSeeElementIDFails(): void
    {
        $dom = new DOMParser();

        $html = '<html><body><h1 id="heading">Hello World Wide Web</h1></body></html>';
        $dom->withString($html);

        $this->assertFalse($dom->see('Hello Worlds', '#heading'));
    }

    public function testSeeElementIDWithTag(): void
    {
        $dom = new DOMParser();

        $html = '<html><body><h1 id="heading">Hello World Wide Web</h1></body></html>';
        $dom->withString($html);

        $this->assertTrue($dom->see('Hello World', 'h1#heading'));
    }

    public function testSeeElementIDWithTagFails(): void
    {
        $dom = new DOMParser();

        $html = '<html><body><h2 id="heading">Hello World Wide Web</h2></body></html>';
        $dom->withString($html);

        $this->assertFalse($dom->see('Hello World', 'h1#heading'));
    }

    public function testSeeElementClass(): void
    {
        $dom = new DOMParser();

        $html = '<html><body><h1 class="heading">Hello World Wide Web</h1></body></html>';
        $dom->withString($html);

        $this->assertTrue($dom->see('Hello World', '.heading'));
    }

    public function testSeeElementClassFail(): void
    {
        $dom = new DOMParser();

        $html = '<html><body><h1 class="headings">Hello World Wide Web</h1></body></html>';
        $dom->withString($html);

        $this->assertFalse($dom->see('Hello World', '.heading'));
    }

    public function testSeeElementClassWithTag(): void
    {
        $dom = new DOMParser();

        $html = '<html><body><h1 class="heading">Hello World Wide Web</h1></body></html>';
        $dom->withString($html);

        $this->assertTrue($dom->see('Hello World', 'h1.heading'));
    }

    public function testSeeElementClassWithTagFail(): void
    {
        $dom = new DOMParser();

        $html = '<html><body><h1 class="heading">Hello World Wide Web</h1></body></html>';
        $dom->withString($html);

        $this->assertFalse($dom->see('Hello World', 'h2.heading'));
    }

    public function testSeeElementSuccess(): void
    {
        $dom = new DOMParser();

        $html = '<html><body><h1 id="heading">Hello World Wide Web</h1></body></html>';
        $dom->withString($html);

        $this->assertTrue($dom->seeElement('#heading'));
    }

    public function testSeeElementFail(): void
    {
        $dom = new DOMParser();

        $html = '<html><body><h1 id="heading">Hello World Wide Web</h1></body></html>';
        $dom->withString($html);

        $this->assertFalse($dom->seeElement('#headings'));
    }

    public function testDontSeeElementSuccess(): void
    {
        $dom = new DOMParser();

        $html = '<html><body><h1 id="heading">Hello World Wide Web</h1></body></html>';
        $dom->withString($html);

        $this->assertTrue($dom->dontSeeElement('#head'));
    }

    public function testDontSeeElementFail(): void
    {
        $dom = new DOMParser();

        $html = '<html><body><h1 id="heading">Hello World Wide Web</h1></body></html>';
        $dom->withString($html);

        $this->assertFalse($dom->dontSeeElement('#heading'));
    }

    public function testSeeLinkSuccess(): void
    {
        $dom = new DOMParser();

        $html = '<html><body><a href="http://example.com">Hello</a></body></html>';
        $dom->withString($html);

        $this->assertTrue($dom->seeLink('Hello'));
    }

    public function testSeeLinkFalse(): void
    {
        $dom = new DOMParser();

        $html = '<html><body><a href="http://example.com">Hello</a></body></html>';
        $dom->withString($html);

        $this->assertFalse($dom->seeLink('Hello World!'));
    }

    public function testSeeLinkClassSuccess(): void
    {
        $dom = new DOMParser();

        $html = '<html><body><a class="btn" href="http://example.com">Hello</a></body></html>';
        $dom->withString($html);

        $this->assertTrue($dom->seeLink('Hello', '.btn'));
    }

    public function testSeeLinkClassFail(): void
    {
        $dom = new DOMParser();

        $html = '<html><body><a class="button" href="http://example.com">Hello</a></body></html>';
        $dom->withString($html);

        $this->assertFalse($dom->seeLink('Hello', '.btn'));
    }

    public function testSeeInFieldSuccess(): void
    {
        $dom = new DOMParser();

        $html = '<html><body><input type="text" name="user" value="Foobar"></body></html>';
        $dom->withString($html);

        $this->assertTrue($dom->seeInField('user', 'Foobar'));
    }

    public function testSeeInFieldFail(): void
    {
        $dom = new DOMParser();

        $html = '<html><body><input type="text" name="user" value="Foobar"></body></html>';
        $dom->withString($html);

        $this->assertFalse($dom->seeInField('user', 'Foobars'));
    }

    public function testSeeInFieldSuccessArray(): void
    {
        $dom = new DOMParser();

        $html = '<html><body><input type="text" name="user[name]" value="Foobar"></body></html>';
        $dom->withString($html);

        $this->assertTrue($dom->seeInField('user[name]', 'Foobar'));
    }

    public function testSeeCheckboxIsCheckedByIDTrue(): void
    {
        $dom = new DOMParser();

        $html = '<html><body><input type="checkbox" name="user" id="user" value="1" checked></body></html>';
        $dom->withString($html);

        $this->assertTrue($dom->seeCheckboxIsChecked('#user'));
    }

    public function testSeeCheckboxIsCheckedByIDFail(): void
    {
        $dom = new DOMParser();

        $html = '<html><body><input type="checkbox" name="user" id="users" value="1" checked></body></html>';
        $dom->withString($html);

        $this->assertFalse($dom->seeCheckboxIsChecked('#user'));
    }

    public function testSeeCheckboxIsCheckedByClassTrue(): void
    {
        $dom = new DOMParser();

        $html = '<html><body><input type="checkbox" name="user" class="btn" value="1" checked></body></html>';
        $dom->withString($html);

        $this->assertTrue($dom->seeCheckboxIsChecked('.btn'));
    }

    public function testWithFile(): void
    {
        $dom = new DOMParser();

        $filename = APPPATH . 'index.html';

        $dom->withFile($filename);
        $this->assertTrue($dom->see('Directory access is forbidden.'));
    }

    public function testWithNotFile(): void
    {
        $dom = new DOMParser();

        $filename = APPPATH . 'bogus.html';

        $this->expectException('InvalidArgumentException');
        $dom->withFile($filename);
    }

    public function testSeeAttribute(): void
    {
        $dom = new DOMParser();

        $path     = '[ name = user ]';
        $selector = $dom->parseSelector($path);
        $this->assertArrayHasKey('attr', $selector, 'Existing keys are: ' . implode(', ', array_keys($selector)));

        $this->assertSame(['name' => 'user'], $selector['attr']);

        $html = '<html><body><div name="user">George</div></body></html>';
        $dom->withString($html);

        $this->assertTrue($dom->see(null, '*[ name = user ]'));
        $this->assertFalse($dom->see(null, '*[ name = notthere ]'));
    }

    public function testSeeXPathSuccess(): void
    {
        $dom = new DOMParser();

        $html = '<html><body><h1 class="heading gap-2">Hello World Wide Web</h1></body></html>';
        $dom->withString($html);

        $this->assertTrue($dom->seeXPath('//h1[contains(@class, "heading")]'));
        $this->assertTrue($dom->seeXPath('//h1[contains(@class, "heading")][contains(.,"Hello World")]'));
    }

    public function testSeeXPathFail(): void
    {
        $dom = new DOMParser();

        $html = '<html><body><h1 class="heading gap-2">Hello World Wide Web</h1></body></html>';
        $dom->withString($html);

        $this->assertFalse($dom->seeXPath('//h1[contains(@class, "heading123")]'));
        $this->assertFalse($dom->seeXPath('//h1[contains(@class, "heading")][contains(.,"Hello World 123")]'));
    }

    public function testDontSeeXPathSuccess(): void
    {
        $dom = new DOMParser();

        $html = '<html><body><h1 class="heading gap-2">Hello World Wide Web</h1></body></html>';
        $dom->withString($html);

        $this->assertTrue($dom->dontSeeXPath('//h1[contains(@class, "heading123")]'));
        $this->assertTrue($dom->dontSeeXPath('//h1[contains(@class, "heading")][contains(.,"Hello World 123")]'));
    }

    public function testDontSeeXPathFail(): void
    {
        $dom = new DOMParser();

        $html = '<html><body><h1 class="heading gap-2">Hello World Wide Web</h1></body></html>';
        $dom->withString($html);

        $this->assertFalse($dom->dontSeeXPath('//h1[contains(@class, "heading")]'));
        $this->assertFalse($dom->dontSeeXPath('//h1[contains(@class, "heading")][contains(.,"Hello World")]'));
    }
}
