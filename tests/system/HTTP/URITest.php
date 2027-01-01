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

namespace CodeIgniter\HTTP;

use CodeIgniter\Config\Factories;
use CodeIgniter\Config\Services;
use CodeIgniter\HTTP\Exceptions\HTTPException;
use CodeIgniter\Test\CIUnitTestCase;
use Config\App;
use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * @internal
 */
#[BackupGlobals(true)]
#[Group('Others')]
final class URITest extends CIUnitTestCase
{
    public function testConstructorSetsAllParts(): void
    {
        $uri = new URI('http://username:password@hostname:9090/path?arg=value#anchor');

        $this->assertSame('http', $uri->getScheme());
        $this->assertSame('username', $uri->getUserInfo());
        $this->assertSame('hostname', $uri->getHost());
        $this->assertSame('/path', $uri->getPath());
        $this->assertSame('arg=value', $uri->getQuery());
        $this->assertSame(9090, $uri->getPort());
        $this->assertSame('anchor', $uri->getFragment());

        // Password ignored by default for security reasons.
        $this->assertSame('username@hostname:9090', $uri->getAuthority());

        $this->assertSame(['path'], $uri->getSegments());
    }

    public function testSegmentsIsPopulatedRightForMultipleSegments(): void
    {
        $uri = new URI('http://hostname/path/to/script');

        $this->assertSame(['path', 'to', 'script'], $uri->getSegments());
        $this->assertSame('path', $uri->getSegment(1));
        $this->assertSame('to', $uri->getSegment(2));
        $this->assertSame('script', $uri->getSegment(3));
        $this->assertSame('', $uri->getSegment(4));

        $this->assertSame(3, $uri->getTotalSegments());
    }

    public function testSegmentOutOfRange(): void
    {
        $this->expectException(HTTPException::class);

        $uri = new URI('http://hostname/path/to/script');
        $uri->getSegment(5);
    }

    public function testSegmentOutOfRangeWithDefaultValue(): void
    {
        $this->expectException(HTTPException::class);

        $url = 'http://abc.com/a123/b/c';
        $uri = new URI($url);
        $uri->getSegment(22, 'something');
    }

    public function testCanCastAsString(): void
    {
        $url = 'http://username:password@hostname:9090/path?arg=value#anchor';
        $uri = new URI($url);

        $expected = 'http://username@hostname:9090/path?arg=value#anchor';
        $this->assertSame($expected, (string) $uri);
    }

    #[DataProvider('provideSimpleUri')]
    public function testSimpleUri(string $url, string $expectedURL, string $expectedPath): void
    {
        $uri = new URI($url);

        $this->assertSame($expectedURL, (string) $uri);
        $this->assertSame($expectedPath, $uri->getPath());
    }

    /**
     * @return iterable<array{string, string, string}>
     */
    public static function provideSimpleUri(): iterable
    {
        return [
            '' => [
                'http://example.com', // url
                'http://example.com', // expectedURL
                '',                   // expectedPath
            ],
            '/' => [
                'http://example.com/',
                'http://example.com/',
                '/',
            ],
            '/one/two' => [
                'http://example.com/one/two',
                'http://example.com/one/two',
                '/one/two',
            ],
            '/one/two/' => [
                'http://example.com/one/two/',
                'http://example.com/one/two/',
                '/one/two/',
            ],
            '/one/two//' => [
                'http://example.com/one/two//',
                'http://example.com/one/two/',
                '/one/two/',
            ],
            '//one/two//' => [
                'http://example.com//one/two//',
                'http://example.com/one/two/',
                '/one/two/',
            ],
            '//one//two//' => [
                'http://example.com//one//two//',
                'http://example.com/one/two/',
                '/one/two/',
            ],
            '///one/two' => [
                'http://example.com///one/two', // url
                'http://example.com/one/two',   // expectedURL
                '/one/two',                     // expectedPath
            ],
            '/one/two///' => [
                'http://example.com/one/two///',
                'http://example.com/one/two/',
                '/one/two/',
            ],
        ];
    }

    public function testEmptyUri(): void
    {
        $url = '';
        $uri = new URI($url);

        $this->assertSame('http://', (string) $uri);

        $url = '/';
        $uri = new URI($url);

        $this->assertSame('http://', (string) $uri);
    }

    public function testMalformedUri(): void
    {
        $this->expectException(HTTPException::class);

        $url = 'http://abc:a123';
        new URI($url);
    }

    public function testMissingScheme(): void
    {
        $url = 'http://foo.bar/baz';
        $uri = new URI($url);

        $this->assertSame('http', $uri->getScheme());
        $this->assertSame('foo.bar', $uri->getAuthority());
        $this->assertSame('/baz', $uri->getPath());
        $this->assertSame($url, (string) $uri);
    }

    public function testSchemeSub(): void
    {
        $uri = (new URI('http://example.com'))->withScheme('x');

        $this->assertSame('x://example.com', (string) $uri);
    }

    public function testWithScheme(): void
    {
        $uri = new URI('http://example.com');
        $new = $uri->withScheme('x');

        $this->assertSame('x://example.com', (string) $new);
        $this->assertSame('http://example.com', (string) $uri);
    }

    public function testWithSchemeSetsHttps(): void
    {
        $url = 'http://example.com/path';
        $uri = new URI($url);

        $new = $uri->withScheme('https');

        $this->assertSame('https', $new->getScheme());
        $this->assertSame('http', $uri->getScheme());

        $expected = 'https://example.com/path';
        $this->assertSame($expected, (string) $new);
        $expected = 'http://example.com/path';
        $this->assertSame($expected, (string) $uri);
    }

    public function testWithSchemeSetsEmpty(): void
    {
        $url = 'example.com';
        $uri = new URI('http://' . $url);

        $new = $uri->withScheme('');

        $this->assertSame($url, (string) $new);
        $this->assertSame('http://' . $url, (string) $uri);
    }

    public function testSetUserInfoSetsValue(): void
    {
        $url = 'http://example.com/path';
        $uri = new URI($url);

        $uri->setUserInfo('user', 'password');

        $this->assertSame('user', $uri->getUserInfo());
        $expected = 'http://user@example.com/path';
        $this->assertSame($expected, (string) $uri);
    }

    public function testUserInfoCanShowPassword(): void
    {
        $url = 'http://example.com/path';
        $uri = new URI($url);

        $uri->setUserInfo('user', 'password');

        $this->assertSame('user', $uri->getUserInfo());
        $expected = 'http://user@example.com/path';
        $this->assertSame($expected, (string) $uri);

        $uri->showPassword();

        $this->assertSame('user:password', $uri->getUserInfo());
        $expected = 'http://user:password@example.com/path';
        $this->assertSame($expected, (string) $uri);
    }

    public function testSetHostSetsValue(): void
    {
        $url = 'http://example.com/path';
        $uri = new URI($url);

        $uri->setHost('another.com');

        $this->assertSame('another.com', $uri->getHost());
        $expected = 'http://another.com/path';
        $this->assertSame($expected, (string) $uri);
    }

    public function testSetPortSetsValue(): void
    {
        $url = 'http://example.com/path';
        $uri = new URI($url);

        $uri->setPort(9000);

        $this->assertSame(9000, $uri->getPort());
        $expected = 'http://example.com:9000/path';
        $this->assertSame($expected, (string) $uri);
    }

    public function testSetPortInvalidValues(): void
    {
        $url = 'http://example.com/path';
        $uri = new URI($url);

        $errorString = lang('HTTP.invalidPort', [70000]);
        $this->assertNotEmpty($errorString);

        $this->expectException(HTTPException::class);
        $this->expectExceptionMessage(lang('HTTP.invalidPort', ['70000']));

        $uri->setPort(70000);
    }

    public function testSetPortTooSmall(): void
    {
        $url = 'http://example.com/path';
        $uri = new URI($url);

        $this->expectException(HTTPException::class);
        $this->expectExceptionMessage(lang('HTTP.invalidPort', [-1]));

        $uri->setPort(-1);
    }

    public function testSetPortZero(): void
    {
        $url = 'http://example.com/path';
        $uri = new URI($url);

        $this->expectException(HTTPException::class);
        $this->expectExceptionMessage(lang('HTTP.invalidPort', [0]));

        $uri->setPort(0);
    }

    public function testCatchesBadPort(): void
    {
        $this->expectException(HTTPException::class);

        new URI('http://username:password@hostname:90909/path?arg=value#anchor');
    }

    public function testSetPathSetsValue(): void
    {
        $url = 'http://example.com/path';
        $uri = new URI($url);

        $uri->setPath('somewhere/else');

        $this->assertSame('somewhere/else', $uri->getPath());
        $expected = 'http://example.com/somewhere/else';
        $this->assertSame($expected, (string) $uri);
    }

    #[DataProvider('provideSetPath')]
    public function testSetPath(string $path, string $expectedURL, string $expectedPath): void
    {
        $url = 'http://example.com/';
        $uri = new URI($url);

        $uri->setPath($path);

        $this->assertSame($expectedURL, (string) $uri);
        $this->assertSame($expectedPath, $uri->getPath());
    }

    /**
     * @return iterable<array{string, string, string}>
     */
    public static function provideSetPath(): iterable
    {
        return [
            '' => [
                '',                   // path
                'http://example.com', // expectedURL
                '',                   // expectedPath
            ],
            '/' => [
                '/',
                'http://example.com/',
                '/',
            ],
            '/one/two' => [
                '/one/two',
                'http://example.com/one/two',
                '/one/two',
            ],
            '//one/two' => [
                '//one/two',
                'http://example.com/one/two',
                '/one/two',
            ],
            '/one/two/' => [
                '/one/two/',
                'http://example.com/one/two/',
                '/one/two/',
            ],
            '/one/two//' => [
                '/one/two//',
                'http://example.com/one/two/',
                '/one/two/',
            ],
            '//one/two//' => [
                '//one/two//',
                'http://example.com/one/two/',
                '/one/two/',
            ],
            '//one//two//' => [
                '//one//two//',
                'http://example.com/one/two/',
                '/one/two/',
            ],
            '///one/two' => [
                '///one/two',
                'http://example.com/one/two',
                '/one/two',
            ],
            '/one/two///' => [
                '/one/two///',                 // path
                'http://example.com/one/two/', // expectedURL
                '/one/two/',                   // expectedPath
            ],
        ];
    }

    #[DataProvider('providePathGetsFiltered')]
    public function testPathGetsFiltered(string $path, string $expected): void
    {
        $uri = new URI();
        $uri->setPath($path);

        $this->assertSame($expected, $uri->getPath());
    }

    /**
     * @return iterable<array{string, string}>
     */
    public static function providePathGetsFiltered(): iterable
    {
        return [
            'dot-segment' => [
                '/./path/to/nowhere', // path
                '/path/to/nowhere',   // expectedPath
            ],
            'double-dots' => [
                '/../path/to/nowhere',
                '/path/to/nowhere',
            ],
            'start-dot' => [
                './path/to/nowhere',
                '/path/to/nowhere',
            ],
            'start-double-dot' => [
                '../path/to/nowhere',
                '/path/to/nowhere',
            ],
            'decode-percent-encoded-chars' => [
                '/%41path',
                '/Apath',
            ],
            'decode-slash' => [
                '/a%2Fb',
                '/a/b',
            ],
            'do-not-expose-double-encoded-dot-segment' => [
                '/download/%252e%252e%252fprivate%252fmarker.txt',
                '/download/%252e%252e%252fprivate%252fmarker.txt',
            ],
            'do-not-expose-double-encoded-route-name' => [
                '/%2569nternal/stats',
                '/%2569nternal/stats',
            ],
            'encode-unreserved-chars' => [
                '/path^here',
                '/path%5Ehere',
            ],
            'encode-multibyte-chars' => [
                '/あいう',
                '/%E3%81%82%E3%81%84%E3%81%86',
            ],
            'encode-invalid-percent-encoding' => [
                '/pa%2-th',
                '/pa%252-th',
            ],
        ];
    }

    public function testSetFragmentSetsValue(): void
    {
        $url = 'http://example.com/path';
        $uri = new URI($url);

        $uri->setFragment('#good-stuff');

        $this->assertSame('good-stuff', $uri->getFragment());
        $expected = 'http://example.com/path#good-stuff';
        $this->assertSame($expected, (string) $uri);
    }

    public function testSetQuerySetsValue(): void
    {
        $url = 'http://example.com/path';
        $uri = new URI($url);

        $uri->setQuery('?key=value&second.key=value.2');

        $this->assertSame('key=value&second_key=value.2', $uri->getQuery());
        $expected = 'http://example.com/path?key=value&second_key=value.2';
        $this->assertSame($expected, (string) $uri);
    }

    public function testWithQuerySetsQueryWithoutMutatingOriginal(): void
    {
        $url = 'http://example.com/path?foo=bar#fragment';
        $uri = new URI($url);

        $new = $uri->withQuery('?key=value&second.key=value.2');

        $this->assertNotSame($uri, $new);
        $this->assertSame('key=value&second_key=value.2', $new->getQuery());
        $this->assertSame('http://example.com/path?key=value&second_key=value.2#fragment', (string) $new);
        $this->assertSame($url, (string) $uri);
    }

    public function testUseRawQueryStringAtConstructor(): void
    {
        $url = 'http://example.com/path?key=value&second.key=value.2';
        $uri = new URI($url, true);

        $this->assertSame('key=value&second.key=value.2', $uri->getQuery());
        $this->assertSame($url, (string) $uri);
    }

    public function testUseRawQueryStringAtSetter(): void
    {
        $url = 'http://example.com/path';
        $uri = new URI($url);

        $uri->useRawQueryString()->setQuery('?key=value&second.key=value.2');

        $this->assertSame('key=value&second.key=value.2', $uri->getQuery());
        $this->assertSame('http://example.com/path?key=value&second.key=value.2', (string) $uri);
    }

    public function testSetQueryWithUseRawQueryStringDoesNotChangeValuesThatContainKeys(): void
    {
        $uri = new URI('http://example.com/path');

        $uri->useRawQueryString()->setQuery('foo=foo&foo.bar=value.foo.bar');

        $this->assertSame('foo=foo&foo.bar=value.foo.bar', $uri->getQuery());
    }

    /**
     * @param array<int|string, mixed> $expectedQuery
     */
    #[DataProvider('provideSetQueryWithUseRawQueryStringParsesEdgeCases')]
    public function testSetQueryWithUseRawQueryStringParsesEdgeCases(
        string $query,
        string $expectedQueryString,
        array $expectedQuery,
    ): void {
        $uri = (new URI('http://example.com/path'))->useRawQueryString()->setQuery($query);

        $this->assertSame($expectedQueryString, $uri->getQuery());
        $this->assertSame($expectedQuery, $this->getPrivateProperty($uri, 'query'));
    }

    /**
     * @return iterable<string, array{string, string, array<int|string, mixed>}>
     */
    public static function provideSetQueryWithUseRawQueryStringParsesEdgeCases(): iterable
    {
        return [
            'empty value and regular pair' => [
                '?foo=&bar=1',
                'foo=&bar=1',
                ['foo' => '', 'bar' => '1'],
            ],
            'bare key' => [
                '?debug',
                'debug=',
                ['debug' => ''],
            ],
            'trailing equals' => [
                '?ab=',
                'ab=',
                ['ab' => ''],
            ],
            'empty key ignored' => [
                '=bar',
                '',
                [],
            ],
            'equals inside value' => [
                '?foo=a=b',
                'foo=a%3Db',
                ['foo' => 'a=b'],
            ],
            'encoded ampersand and equals inside value' => [
                'foo=a%26ab=1',
                'foo=a%26ab%3D1',
                ['foo' => 'a&ab=1'],
            ],
            'encoded equals in key' => [
                'a%3Db=c',
                'a%3Db=c',
                ['a=b' => 'c'],
            ],
            'encoded plus in key and value' => [
                'a%2Bb=c%2Bd',
                'a%2Bb=c%2Bd',
                ['a+b' => 'c+d'],
            ],
            'double-encoded space in key and value' => [
                'a%2520b=c%2520d',
                'a%2520b=c%2520d',
                ['a%20b' => 'c%20d'],
            ],
            'encoded list brackets' => [
                'foo%5B%5D=a&foo%5B%5D=b',
                'foo%5B0%5D=a&foo%5B1%5D=b',
                ['foo' => ['a', 'b']],
            ],
            'encoded associative brackets' => [
                'foo%5Bbar%5D=baz',
                'foo%5Bbar%5D=baz',
                ['foo' => ['bar' => 'baz']],
            ],
            'nested brackets' => [
                'foo[bar][baz]=1',
                'foo%5Bbar%5D%5Bbaz%5D=1',
                ['foo' => ['bar' => ['baz' => '1']]],
            ],
            'extra closing bracket' => [
                'foo[bar]]=1',
                'foo%5Bbar%5D=1',
                ['foo' => ['bar' => '1']],
            ],
            'double opening bracket' => [
                'foo[[a]]=1',
                'foo%5B%5Ba%5D=1',
                ['foo' => ['[a' => '1']],
            ],
            'trailing text after closing bracket' => [
                'foo[bar]baz=1',
                'foo%5Bbar%5D=1',
                ['foo' => ['bar' => '1']],
            ],
            'unclosed bracket' => [
                'foo[bar=baz',
                'foo%5Bbar=baz',
                ['foo[bar' => 'baz'],
            ],
            'encoded ampersand inside brackets' => [
                'foo[a%26b]=1',
                'foo%5Ba%26b%5D=1',
                ['foo' => ['a&b' => '1']],
            ],
            'encoded plus inside brackets' => [
                'foo[a%2Bb]=1',
                'foo%5Ba%2Bb%5D=1',
                ['foo' => ['a+b' => '1']],
            ],
            'duplicate scalar key overwrites' => [
                'foo=1&foo=2',
                'foo=2',
                ['foo' => '2'],
            ],
            'numeric key preserved as int' => [
                '123=abc',
                '123=abc',
                [123 => 'abc'],
            ],
        ];
    }

    public function testSetQueryWithUseRawQueryStringRoundTrip(): void
    {
        $cases = [
            [
                'foo%5B%5D=a&foo%5B%5D=b&a%2Bb=c%2Bd&debug',
                'foo%5B0%5D=a&foo%5B1%5D=b&a%2Bb=c%2Bd&debug=',
                ['foo' => ['a', 'b'], 'a+b' => 'c+d', 'debug' => ''],
            ],
            [
                'foo.bar%5B%5D=1&foo.bar%5B%5D=2',
                'foo.bar%5B0%5D=1&foo.bar%5B1%5D=2',
                ['foo.bar' => ['1', '2']],
            ],
        ];

        foreach ($cases as [$rawQuery, $expectedQueryString, $expectedQuery]) {
            $firstUri     = (new URI('http://example.com/path'))->useRawQueryString()->setQuery($rawQuery);
            $encodedQuery = $firstUri->getQuery();
            $parsedQuery  = $this->getPrivateProperty($firstUri, 'query');

            $this->assertSame($expectedQueryString, $encodedQuery);
            $this->assertSame($expectedQuery, $parsedQuery);

            $secondUri = (new URI('http://example.com/path'))->useRawQueryString()->setQuery($encodedQuery);

            $this->assertSame($encodedQuery, $secondUri->getQuery());
            $this->assertSame($parsedQuery, $this->getPrivateProperty($secondUri, 'query'));
        }
    }

    public function testSetQueryArraySetsValue(): void
    {
        $url = 'http://example.com/path';
        $uri = new URI($url);

        $uri->setQueryArray(['key' => 'value', 'second.key' => 'value.2']);

        $this->assertSame('key=value&second_key=value.2', $uri->getQuery());
        $expected = 'http://example.com/path?key=value&second_key=value.2';
        $this->assertSame($expected, (string) $uri);
    }

    public function testWithQueryArraySetsQueryWithoutMutatingOriginal(): void
    {
        $url = 'http://example.com/path?foo=bar#fragment';
        $uri = new URI($url);

        $new = $uri->withQueryArray(['key' => 'value', 'second.key' => 'value.2']);

        $this->assertNotSame($uri, $new);
        $this->assertSame('key=value&second_key=value.2', $new->getQuery());
        $this->assertSame('http://example.com/path?key=value&second_key=value.2#fragment', (string) $new);
        $this->assertSame($url, (string) $uri);
    }

    public function testWithQueryArraySetsQueryWithUseRawQueryStringWithoutMutatingOriginal(): void
    {
        $url = 'http://example.com/path?foo=bar#fragment';
        $uri = new URI($url, true);

        $new = $uri->withQueryArray(['key' => 'value', 'second.key' => 'value.2']);

        $this->assertNotSame($uri, $new);
        $this->assertSame('key=value&second.key=value.2', $new->getQuery());
        $this->assertSame('http://example.com/path?key=value&second.key=value.2#fragment', (string) $new);
        $this->assertSame($url, (string) $uri);
    }

    public function testSetQueryArraySetsValueWithUseRawQueryString(): void
    {
        $url = 'http://example.com/path';
        $uri = new URI($url);

        $uri->useRawQueryString()->setQueryArray(['key' => 'value', 'second.key' => 'value.2']);

        $this->assertSame('key=value&second.key=value.2', $uri->getQuery());
        $expected = 'http://example.com/path?key=value&second.key=value.2';
        $this->assertSame($expected, (string) $uri);
    }

    public function testSetQueryThrowsErrorWhenFragmentPresent(): void
    {
        $url = 'http://example.com/path';
        $uri = new URI($url);

        $this->expectException(HTTPException::class);

        $uri->setQuery('?key=value#fragment');
    }

    public function testWithQueryThrowsErrorWhenFragmentPresentWithoutMutatingOriginal(): void
    {
        $url = 'http://example.com/path?foo=bar';
        $uri = new URI($url);

        $this->expectException(HTTPException::class);

        try {
            $uri->withQuery('?key=value#fragment');
        } finally {
            $this->assertSame($url, (string) $uri);
        }
    }

    #[DataProvider('provideAuthorityReturnsExceptedValues')]
    public function testAuthorityReturnsExceptedValues(string $url, string $expected): void
    {
        $uri = new URI($url);

        $this->assertSame($expected, $uri->getAuthority());
    }

    /**
     * @return iterable<array{string, string}>
     */
    public static function provideAuthorityReturnsExceptedValues(): iterable
    {
        return [
            'host-only' => [
                'http://foo.com/bar',
                'foo.com',
            ],
            'host-port' => [
                'http://foo.com:3000/bar',
                'foo.com:3000',
            ],
            'user-host' => [
                'http://me@foo.com/bar',
                'me@foo.com',
            ],
            'user-host-port' => [
                'http://me@foo.com:3000/bar',
                'me@foo.com:3000',
            ],
            'rtsp-with-port' => [
                'rtsp://localhost:1234/stream',
                'localhost:1234',
            ],
            'rtsp-no-port' => [
                'rtsp://localhost/stream',
                'localhost',
            ],
            'custom-scheme-with-port' => [
                'myscheme://server:9999/resource',
                'server:9999',
            ],
            'custom-scheme-no-port' => [
                'myscheme://server/resource',
                'server',
            ],
        ];
    }

    #[DataProvider('provideAuthorityRemovesDefaultPorts')]
    public function testAuthorityRemovesDefaultPorts(string $scheme, int $port): void
    {
        $url = "{$scheme}://example.com:{$port}/path";
        $uri = new URI($url);

        $expected = "{$scheme}://example.com/path";
        $this->assertSame($expected, (string) $uri);
    }

    /**
     * @return iterable<array{string, int}>
     */
    public static function provideAuthorityRemovesDefaultPorts(): iterable
    {
        return [
            'http' => [
                'http',
                80,
            ],
            'https' => [
                'https',
                443,
            ],
        ];
    }

    public function testSetAuthorityReconstitutes(): void
    {
        $authority = 'me@foo.com:3000';

        $uri = new URI();
        $uri->setAuthority($authority);

        $this->assertSame($authority, $uri->getAuthority());
    }

    #[DataProvider('provideRemoveDotSegments')]
    public function testRemoveDotSegments(string $path, string $expected): void
    {
        $this->assertSame($expected, URI::removeDotSegments($path));
    }

    /**
     * @return iterable<array{string, string}>
     */
    public static function provideRemoveDotSegments(): iterable
    {
        return [
            [
                '',
                '',
            ],
            [
                '/',
                '/',
            ],
            [
                '.',
                '',
            ],
            [
                '..',
                '',
            ],
            [
                '/.',
                '/',
            ],
            [
                '/..',
                '/',
            ],
            [
                '//',
                '/',
            ],
            [
                '/foo/..',
                '/',
            ],
            [
                '//foo//..',
                '/',
            ],
            [
                '/foo/../..',
                '/',
            ],
            [
                '/foo/../.',
                '/',
            ],
            [
                '/./foo/..',
                '/',
            ],
            [
                '/./foo',
                '/foo',
            ],
            [
                '/./foo/',
                '/foo/',
            ],
            [
                '/./foo/bar/baz/pho/../..',
                '/foo/bar',
            ],
            [
                '*',
                '*',
            ],
            [
                '/foo',
                '/foo',
            ],
            [
                '/abc/123/../foo/',
                '/abc/foo/',
            ],
            [
                '/a/b/c/./../../g',
                '/a/g',
            ],
            [
                '/b/c/./../../g',
                '/g',
            ],
            [
                '/b/c/./../../g',
                '/g',
            ],
            [
                '/c/./../../g',
                '/g',
            ],
            [
                '/./../../g',
                '/g',
            ],
        ];
    }

    #[DataProvider('defaultResolutions')]
    public function testResolveRelativeURI(string $rel, string $expected): void
    {
        $base = 'http://a/b/c/d';
        $uri  = new URI($base);

        $new = $uri->resolveRelativeURI($rel);

        $this->assertSame($expected, (string) $new);
    }

    #[DataProvider('defaultResolutions')]
    public function testResolveRelativeURIHTTPS(string $rel, string $expected): void
    {
        $base     = 'https://a/b/c/d';
        $expected = str_replace('http:', 'https:', $expected);

        $uri = new URI($base);

        $new = $uri->resolveRelativeURI($rel);

        $this->assertSame($expected, (string) $new);
    }

    /**
     * @return iterable<array{string, string}>
     */
    public static function defaultResolutions(): iterable
    {
        return [
            [
                'g',
                'http://a/b/c/g',
            ],
            [
                'g/',
                'http://a/b/c/g/',
            ],
            [
                '/g',
                'http://a/g',
            ],
            [
                '#s',
                'http://a/b/c/d#s',
            ],
            [
                'http://abc.com/x',
                'http://abc.com/x',
            ],
            [
                '?fruit=banana',
                'http://a/b/c/d?fruit=banana',
            ],
        ];
    }

    public function testResolveRelativeURIWithNoBase(): void
    {
        $base = 'http://a';
        $uri  = new URI($base);

        $new = $uri->resolveRelativeURI('x');

        $this->assertSame('http://a/x', (string) $new);
    }

    public function testAddQueryVar(): void
    {
        $base = 'http://example.com/foo';
        $uri  = new URI($base);

        $uri->addQuery('bar', 'baz');

        $this->assertSame('http://example.com/foo?bar=baz', (string) $uri);
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/pull/954
     */
    public function testSetQueryDecode(): void
    {
        $base    = 'http://example.com/foo';
        $uri     = new URI($base);
        $encoded = urlencode('you+alice+to+the+little');

        $uri->setQuery("q={$encoded}");

        // Should NOT be double-encoded, since http_build_query
        // will encode the value again.
        $this->assertSame("q={$encoded}", $uri->getQuery());
    }

    public function testAddQueryVarRespectsExistingQueryVars(): void
    {
        $base = 'http://example.com/foo?bar=baz';
        $uri  = new URI($base);

        $uri->addQuery('baz', 'foz');

        $this->assertSame('http://example.com/foo?bar=baz&baz=foz', (string) $uri);
    }

    public function testWithQueryVarAddsQueryVarWithoutMutatingOriginal(): void
    {
        $base = 'http://example.com/foo';
        $uri  = new URI($base);

        $new = $uri->withQueryVar('bar', 'baz');

        $this->assertNotSame($uri, $new);
        $this->assertSame('http://example.com/foo?bar=baz', (string) $new);
        $this->assertSame('http://example.com/foo', (string) $uri);
    }

    public function testWithQueryVarReplacesQueryVarAndPreservesFragment(): void
    {
        $base = 'http://example.com/foo?bar=baz#section';
        $uri  = new URI($base);

        $new = $uri->withQueryVar('bar', 'foz');

        $this->assertNotSame($uri, $new);
        $this->assertSame('http://example.com/foo?bar=foz#section', (string) $new);
        $this->assertSame('http://example.com/foo?bar=baz#section', (string) $uri);
    }

    public function testWithQueryVarKeepsEmptyStringQueryVar(): void
    {
        $base = 'http://example.com/foo?bar=baz';
        $uri  = new URI($base);

        $new = $uri->withQueryVar('bar', '');

        $this->assertNotSame($uri, $new);
        $this->assertSame('http://example.com/foo?bar=', (string) $new);
        $this->assertSame('http://example.com/foo?bar=baz', (string) $uri);
    }

    public function testWithQueryVarsAddsAndReplacesWithoutMutatingOriginal(): void
    {
        $base = 'http://example.com/foo?foo=bar&bar=baz&baz=foz#section';
        $uri  = new URI($base);

        $new = $uri->withQueryVars([
            'baz' => 'updated',
            'new' => 'value',
        ]);

        $this->assertNotSame($uri, $new);
        $this->assertSame('http://example.com/foo?foo=bar&bar=baz&baz=updated&new=value#section', (string) $new);
        $this->assertSame('http://example.com/foo?foo=bar&bar=baz&baz=foz#section', (string) $uri);
    }

    public function testStripQueryVars(): void
    {
        $base = 'http://example.com/foo?foo=bar&bar=baz&baz=foz';
        $uri  = new URI($base);

        $uri->stripQuery('bar', 'baz');

        $this->assertSame('http://example.com/foo?foo=bar', (string) $uri);
    }

    public function testWithoutQueryVarsRemovesQueryVarsWithoutMutatingOriginal(): void
    {
        $base = 'http://example.com/foo?foo=bar&bar=baz&baz=foz#section';
        $uri  = new URI($base);

        $new = $uri->withoutQueryVars('bar', 'baz');

        $this->assertNotSame($uri, $new);
        $this->assertSame('http://example.com/foo?foo=bar#section', (string) $new);
        $this->assertSame($base, (string) $uri);
    }

    public function testKeepQueryVars(): void
    {
        $base = 'http://example.com/foo?foo=bar&bar=baz&baz=foz';
        $uri  = new URI($base);

        $uri->keepQuery('bar', 'baz');

        $this->assertSame('http://example.com/foo?bar=baz&baz=foz', (string) $uri);
    }

    public function testWithOnlyQueryVarsKeepsQueryVarsWithoutMutatingOriginal(): void
    {
        $base = 'http://example.com/foo?foo=bar&bar=baz&baz=foz#section';
        $uri  = new URI($base);

        $new = $uri->withOnlyQueryVars('bar', 'baz');

        $this->assertNotSame($uri, $new);
        $this->assertSame('http://example.com/foo?bar=baz&baz=foz#section', (string) $new);
        $this->assertSame($base, (string) $uri);
    }

    public function testEmptyQueryVars(): void
    {
        $base = 'http://example.com/foo';
        $uri  = new URI($base);

        $uri->setQuery('foo=&bar=baz&baz=foz');

        $this->assertSame('http://example.com/foo?foo=&bar=baz&baz=foz', (string) $uri);
    }

    public function testGetQueryExcept(): void
    {
        $base = 'http://example.com/foo?foo=bar&bar=baz&baz=foz';
        $uri  = new URI($base);

        $this->assertSame('foo=bar&baz=foz', $uri->getQuery(['except' => ['bar']]));
    }

    public function testGetQueryOnly(): void
    {
        $base = 'http://example.com/foo?foo=bar&bar=baz&baz=foz';
        $uri  = new URI($base);

        $this->assertSame('bar=baz', $uri->getQuery(['only' => ['bar']]));
        $this->assertSame('foo=bar&baz=foz', $uri->getQuery(['except' => 'bar']));
    }

    public function testGetQueryWithStrings(): void
    {
        $base = 'http://example.com/foo?foo=bar&bar=baz&baz=foz';
        $uri  = new URI($base);

        $this->assertSame('bar=baz', $uri->getQuery(['only' => 'bar']));
    }

    /**
     * @see   https://github.com/codeigniter4/CodeIgniter4/issues/331
     */
    public function testNoExtraSlashes(): void
    {
        $this->assertSame(
            'http://entirely.different.com/subfolder',
            (string) (new URI('entirely.different.com/subfolder')),
        );
        $this->assertSame(
            'http://localhost/subfolder',
            (string) (new URI('localhost/subfolder')),
        );
        $this->assertSame(
            'http://localtest.me/subfolder',
            (string) (new URI('localtest.me/subfolder')),
        );
    }

    public function testSetSegment(): void
    {
        $base = 'http://example.com/foo/bar/baz';
        $uri  = new URI($base);

        $uri->setSegment(2, 'banana');

        $this->assertSame('foo/banana/baz', $uri->getPath());
    }

    public function testSetSegmentNewOne(): void
    {
        $base = 'http://example.com';
        $uri  = new URI($base);

        // Can set the next segment.
        $uri->setSegment(1, 'first');
        // Can set the next segment.
        $uri->setSegment(2, 'third');

        $this->assertSame('first/third', $uri->getPath());

        // Can replace the existing segment.
        $uri->setSegment(2, 'second');

        $this->assertSame('first/second', $uri->getPath());

        // Can set the next segment.
        $uri->setSegment(3, 'third');

        $this->assertSame('first/second/third', $uri->getPath());

        // Can set the next segment.
        $uri->setSegment(4, 'fourth');

        $this->assertSame('first/second/third/fourth', $uri->getPath());

        // Cannot set the next next segment.
        $this->expectException(HTTPException::class);

        $uri->setSegment(6, 'six');
    }

    public function testSetBadSegment(): void
    {
        $this->expectException(HTTPException::class);

        $base = 'http://example.com/foo/bar/baz';
        $uri  = new URI($base);

        $uri->setSegment(6, 'banana');
    }

    // Exploratory testing, investigating https://github.com/codeigniter4/CodeIgniter4/issues/2016

    public function testBasedNoIndex(): void
    {
        service('superglobals')->setServer('REQUEST_URI', '/ci/v4/controller/method');
        service('superglobals')->setServer('SCRIPT_NAME', '/ci/v4/index.php');
        service('superglobals')->setServer('QUERY_STRING', '');
        service('superglobals')->setServer('HTTP_HOST', 'example.com');
        service('superglobals')->setServer('PATH_INFO', '/controller/method');

        $this->resetServices();

        $config            = new App();
        $config->baseURL   = 'http://example.com/ci/v4/';
        $config->indexPage = '';
        Factories::injectMock('config', 'App', $config);

        $request = service('request', $config);
        Services::injectMock('request', $request);

        // going through request
        $this->assertSame(
            'http://example.com/ci/v4/controller/method',
            (string) $request->getUri(),
        );
        $this->assertSame('/ci/v4/controller/method', $request->getUri()->getPath());

        $requestUri = $request->getUri();
        $this->assertInstanceOf(SiteURI::class, $requestUri);
        $this->assertSame('controller/method', $requestUri->getRoutePath());

        // standalone
        $uri = new URI('http://example.com/ci/v4/controller/method');
        $this->assertSame('http://example.com/ci/v4/controller/method', (string) $uri);
        $this->assertSame('/ci/v4/controller/method', $uri->getPath());

        $this->assertSame($uri->getPath(), $request->getUri()->getPath());
    }

    public function testBasedWithIndex(): void
    {
        service('superglobals')->setServer('REQUEST_URI', '/ci/v4/index.php/controller/method');
        service('superglobals')->setServer('SCRIPT_NAME', '/ci/v4/index.php');
        service('superglobals')->setServer('QUERY_STRING', '');
        service('superglobals')->setServer('HTTP_HOST', 'example.com');
        service('superglobals')->setServer('PATH_INFO', '/controller/method');

        $this->resetServices();

        $config            = new App();
        $config->baseURL   = 'http://example.com/ci/v4/';
        $config->indexPage = 'index.php';
        Factories::injectMock('config', 'App', $config);

        $request = service('request', $config);
        Services::injectMock('request', $request);

        // going through request
        $this->assertSame(
            'http://example.com/ci/v4/index.php/controller/method',
            (string) $request->getUri(),
        );
        $this->assertSame(
            '/ci/v4/index.php/controller/method',
            $request->getUri()->getPath(),
        );

        // standalone
        $uri = new URI('http://example.com/ci/v4/index.php/controller/method');
        $this->assertSame(
            'http://example.com/ci/v4/index.php/controller/method',
            (string) $uri,
        );
        $this->assertSame('/ci/v4/index.php/controller/method', $uri->getPath());

        $this->assertSame($uri->getPath(), $request->getUri()->getPath());
    }

    public function testForceGlobalSecureRequests(): void
    {
        $this->resetServices();

        service('superglobals')->setServer('REQUEST_URI', '/ci/v4/controller/method');
        service('superglobals')->setServer('SCRIPT_NAME', '/ci/v4/index.php');
        service('superglobals')->setServer('QUERY_STRING', '');
        service('superglobals')->setServer('HTTP_HOST', 'example.com');
        service('superglobals')->setServer('PATH_INFO', '/controller/method');

        $config                            = new App();
        $config->baseURL                   = 'http://example.com/ci/v4';
        $config->indexPage                 = '';
        $config->forceGlobalSecureRequests = true;
        Factories::injectMock('config', 'App', $config);

        $request = service('request', $config);
        Services::injectMock('request', $request);

        // Detected by request
        $this->assertSame(
            'https://example.com/ci/v4/controller/method',
            (string) $request->getUri(),
        );

        // Standalone
        $uri = new URI('http://example.com/ci/v4/controller/method');
        $this->assertSame('http://example.com/ci/v4/controller/method', (string) $uri);

        $this->assertSame(
            trim($uri->getPath(), '/'),
            trim($request->getUri()->getPath(), '/'),
        );
    }

    public function testStringCastDoesNotApplyBaseURL(): void
    {
        $config          = new App();
        $config->baseURL = 'http://example.com/ci/v4/';

        $config->forceGlobalSecureRequests = true;
        Factories::injectMock('config', 'App', $config);

        $uri = new URI('http://example.com/page');
        $this->assertSame('http://example.com/page', (string) $uri);
    }

    public function testZeroAsURIPath(): void
    {
        $url = 'http://example.com/0';
        $uri = new URI($url);

        $this->assertSame($url, (string) $uri);
        $this->assertSame('/0', $uri->getPath());
    }

    public function testEmptyURIPath(): void
    {
        $url = 'http://example.com/';
        $uri = new URI($url);

        $this->assertSame('/', $uri->getPath());
        $this->assertSame([], $uri->getSegments());
        $this->assertSame(0, $uri->getTotalSegments());
    }

    public function testSetURI(): void
    {
        $this->expectException(HTTPException::class);
        $this->expectExceptionMessage(lang('HTTP.cannotParseURI', [':']));

        new URI(':');
    }

    public function testCreateURIStringNoArguments(): void
    {
        $uri = URI::createURIString();

        $expected = '';
        $this->assertSame($expected, $uri);
    }

    public function testCreateURIStringOnlyAuthority(): void
    {
        $uri = URI::createURIString(null, 'example.com');

        $expected = 'example.com';
        $this->assertSame($expected, $uri);
    }

    public function testCreateURIString(): void
    {
        $uri = URI::createURIString('https', 'example.com', '/');

        $expected = 'https://example.com/';
        $this->assertSame($expected, $uri);
    }

    public function testCreateURIStringAuthorityMisuseEndWithSlash(): void
    {
        $uri = URI::createURIString('https', 'example.com/', '/');

        $expected = 'https://example.com/';
        $this->assertSame($expected, $uri);
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/5728
     */
    public function testForceGlobalSecureRequestsAndNonHTTPProtocol(): void
    {
        $config                            = new App();
        $config->forceGlobalSecureRequests = true;
        $config->baseURL                   = 'https://localhost/';
        Factories::injectMock('config', 'App', $config);

        $expected = 'ftp://localhost/path/to/test.txt';
        $uri      = new URI($expected);

        $this->assertSame($expected, (string) $uri);
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/9604
     */
    public function testAuthorityIncludesPortForCustomSchemes(): void
    {
        $url = 'rtsp://localhost:1234/stream';
        $uri = new URI($url);

        $this->assertSame('rtsp://localhost:1234/stream', (string) $uri);
        $this->assertSame('localhost:1234', $uri->getAuthority());
        $this->assertSame(1234, $uri->getPort());
    }
}
