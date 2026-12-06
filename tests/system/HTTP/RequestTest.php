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
use CodeIgniter\Superglobals;
use CodeIgniter\Test\CIUnitTestCase;
use Config\App;
use Override;
use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * @internal
 */
#[BackupGlobals(true)]
#[Group('Others')]
final class RequestTest extends CIUnitTestCase
{
    private Request $request;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Services::injectMock('superglobals', new Superglobals(null, [], []));

        $this->request = new Request(new App());
    }

    public function testFetchGlobalsSingleValue(): void
    {
        service('superglobals')
            ->setPost('foo', 'bar')
            ->setGet('bar', 'baz');

        $this->assertSame('bar', $this->request->fetchGlobal('post', 'foo'));
        $this->assertSame('baz', $this->request->fetchGlobal('get', 'bar'));
    }

    public function testFetchGlobalsReturnsNullWhenNotFound(): void
    {
        $this->assertNull($this->request->fetchGlobal('post', 'foo'));
    }

    public function testFetchGlobalsFiltersValues(): void
    {
        $this->request->setGlobal('post', [
            'foo' => 'bar<script>',
            'bar' => 'baz',
        ]);

        $this->assertSame('bar%3Cscript%3E', $this->request->fetchGlobal('post', 'foo', FILTER_SANITIZE_ENCODED));
        $this->assertSame('baz', $this->request->fetchGlobal('post', 'bar'));
    }

    public function testFetchGlobalsWithFilterFlag(): void
    {
        $this->request->setGlobal('post', [
            'foo' => '`bar<script>',
            'bar' => 'baz',
        ]);

        $this->assertSame('bar%3Cscript%3E', $this->request->fetchGlobal('post', 'foo', FILTER_SANITIZE_ENCODED, FILTER_FLAG_STRIP_BACKTICK));
        $this->assertSame('baz', $this->request->fetchGlobal('post', 'bar'));
    }

    public function testFetchGlobalReturnsAllWhenEmpty(): void
    {
        $post = [
            'foo' => 'bar',
            'bar' => 'baz',
            'xxx' => 'yyy',
            'yyy' => 'zzz',
        ];
        $this->request->setGlobal('post', $post);

        $this->assertSame($post, $this->request->fetchGlobal('post'));
    }

    public function testFetchGlobalFiltersAllValues(): void
    {
        $post = [
            'foo' => 'bar<script>',
            'bar' => 'baz<script>',
            'xxx' => 'yyy<script>',
            'yyy' => 'zzz<script>',
        ];
        $this->request->setGlobal('post', $post);
        $expected = [
            'foo' => 'bar%3Cscript%3E',
            'bar' => 'baz%3Cscript%3E',
            'xxx' => 'yyy%3Cscript%3E',
            'yyy' => 'zzz%3Cscript%3E',
        ];

        $this->assertSame($expected, $this->request->fetchGlobal('post', null, FILTER_SANITIZE_ENCODED));
    }

    public function testFetchGlobalFilterWithFlagAllValues(): void
    {
        $post = [
            'foo' => '`bar<script>',
            'bar' => '`baz<script>',
            'xxx' => '`yyy<script>',
            'yyy' => '`zzz<script>',
        ];
        $this->request->setGlobal('post', $post);
        $expected = [
            'foo' => 'bar%3Cscript%3E',
            'bar' => 'baz%3Cscript%3E',
            'xxx' => 'yyy%3Cscript%3E',
            'yyy' => 'zzz%3Cscript%3E',
        ];

        $this->assertSame($expected, $this->request->fetchGlobal('post', null, FILTER_SANITIZE_ENCODED, FILTER_FLAG_STRIP_BACKTICK));
    }

    public function testFetchGlobalReturnsSelectedKeys(): void
    {
        $post = [
            'foo' => 'bar',
            'bar' => 'baz',
            'xxx' => 'yyy',
            'yyy' => 'zzz',
        ];
        $this->request->setGlobal('post', $post);
        $expected = [
            'foo' => 'bar',
            'bar' => 'baz',
        ];

        $this->assertSame($expected, $this->request->fetchGlobal('post', ['foo', 'bar']));
    }

    public function testFetchGlobalFiltersSelectedValues(): void
    {
        $post = [
            'foo' => 'bar<script>',
            'bar' => 'baz<script>',
            'xxx' => 'yyy<script>',
            'yyy' => 'zzz<script>',
        ];
        $this->request->setGlobal('post', $post);
        $expected = [
            'foo' => 'bar%3Cscript%3E',
            'bar' => 'baz%3Cscript%3E',
        ];

        $this->assertSame($expected, $this->request->fetchGlobal('post', ['foo', 'bar'], FILTER_SANITIZE_ENCODED));
    }

    public function testFetchGlobalFilterWithFlagSelectedValues(): void
    {
        $post = [
            'foo' => '`bar<script>',
            'bar' => '`baz<script>',
            'xxx' => '`yyy<script>',
            'yyy' => '`zzz<script>',
        ];
        $this->request->setGlobal('post', $post);
        $expected = [
            'foo' => 'bar%3Cscript%3E',
            'bar' => 'baz%3Cscript%3E',
        ];

        $this->assertSame($expected, $this->request->fetchGlobal('post', ['foo', 'bar'], FILTER_SANITIZE_ENCODED, FILTER_FLAG_STRIP_BACKTICK));
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/353
     */
    public function testFetchGlobalReturnsArrayValues(): void
    {
        $post = [
            'ANNOUNCEMENTS' => [
                1 => ['DETAIL' => 'asdf'],
                2 => ['DETAIL' => 'sdfg'],
            ],
            'submit' => 'SAVE',
        ];
        $this->request->setGlobal('post', $post);
        $result = $this->request->fetchGlobal('post');

        $this->assertSame($post, $result);
        $this->assertCount(2, $result['ANNOUNCEMENTS']);
    }

    public function testFetchGlobalReturnsWithListValues(): void
    {
        $post = [
            0 => ['foo' => 0],
            1 => ['bar' => 1],
            2 => ['baz' => 2],
        ];

        $this->request->setGlobal('post', $post);
        $result = $this->request->fetchGlobal('post');

        $this->assertIsList($result);
        $this->assertSame($post, $result);
    }

    public function testFetchGlobalWithArrayTop(): void
    {
        $post = [
            'clients' => [
                'address' => [
                    'zipcode' => 90210,
                ],
            ],
        ];
        $this->request->setGlobal('post', $post);

        $this->assertSame(['address' => ['zipcode' => 90210]], $this->request->fetchGlobal('post', 'clients'));
    }

    public function testFetchGlobalWithArrayChildNumeric(): void
    {
        $post = [
            'clients' => [
                [
                    'address' => [
                        'zipcode' => 90210,
                    ],
                ],
                [
                    'address' => [
                        'zipcode' => 60610,
                    ],
                ],
            ],
        ];
        $this->request->setGlobal('post', $post);

        $this->assertSame(['zipcode' => 60610], $this->request->fetchGlobal('post', 'clients[1][address]'));
    }

    public function testFetchGlobalWithArrayChildElement(): void
    {
        $post = [
            'clients' => [
                'address' => [
                    'zipcode' => 90210,
                ],
            ],
        ];
        $this->request->setGlobal('post', $post);

        $this->assertSame(['zipcode' => 90210], $this->request->fetchGlobal('post', 'clients[address]'));
        $this->assertNull($this->request->fetchGlobal('post', 'clients[zipcode]'));
    }

    public function testFetchGlobalWithKeylessArrayChildElement(): void
    {
        $post = [
            'clients' => [
                'address' => [
                    'zipcode' => 90210,
                ],
                'stuff' => [['a']],
            ],
        ];
        $this->request->setGlobal('post', $post);

        $this->assertSame([['a']], $this->request->fetchGlobal('post', 'clients[stuff]'));
    }

    public function testFetchGlobalWithArrayLastElement(): void
    {
        $post = [
            'clients' => [
                'address' => [
                    'zipcode' => 90210,
                ],
            ],
        ];
        $this->request->setGlobal('post', $post);

        $this->assertSame('90210', $this->request->fetchGlobal('post', 'clients[address][zipcode]'));
    }

    public function testFetchGlobalWithEmptyNotation(): void
    {
        $expected = [
            [
                'address' => [
                    'zipcode' => 90210,
                ],
            ],
            [
                'address' => [
                    'zipcode' => 60610,
                ],
            ],
        ];
        $post = [
            'clients' => $expected,
        ];
        $this->request->setGlobal('post', $post);

        $this->assertSame($expected, $this->request->fetchGlobal('post', 'clients[]'));
    }

    public function testFetchGlobalFiltersWithNull(): void
    {
        $expected = [
            'foo'     => false,
            'number'  => 5,
            'address' => [
                'street'  => false,
                'zipcode' => 91210,
            ],
            'people' => [
                [
                    'name' => false,
                    'age'  => 26,
                    'pets' => [
                        'cats' => [
                            'name' => false,
                            'age'  => 3,
                        ],
                    ],
                ],
                [
                    'name' => false,
                    'age'  => 23,
                    'pets' => [
                        'fishes' => [
                            'name' => false,
                            'age'  => 1,
                        ],
                    ],
                ],
            ],
        ];
        $post = [
            'foo'     => 'bar',
            'number'  => '5',
            'address' => [
                'street'  => 'Beverly Hills',
                'zipcode' => '91210',
            ],
            'people' => [
                [
                    'name' => 'Brandon',
                    'age'  => '26',
                    'pets' => [
                        'cats' => [
                            'name' => 'Simon',
                            'age'  => '3',
                        ],
                    ],
                ],
                [
                    'name' => 'Brenda',
                    'age'  => '23',
                    'pets' => [
                        'fishes' => [
                            'name' => 'Nemo',
                            'age'  => '1',
                        ],
                    ],
                ],
            ],
        ];
        $this->request->setGlobal('post', $post);

        $this->assertSame($expected, $this->request->fetchGlobal('post', null, FILTER_VALIDATE_INT));
    }

    public function testFetchGlobalFiltersWithValue(): void
    {
        $expected = [
            [
                'name' => false,
                'age'  => 26,
                'pets' => [
                    'cats' => [
                        'name' => false,
                        'age'  => 3,
                    ],
                ],
            ],
            [
                'name' => false,
                'age'  => 23,
                'pets' => [
                    'fishes' => [
                        'name' => false,
                        'age'  => 1,
                    ],
                ],
            ],
        ];
        $post = [
            'foo'     => 'bar',
            'number'  => '5',
            'address' => [
                'street'  => 'Beverly Hills',
                'zipcode' => '91210',
            ],
            'people' => [
                [
                    'name' => 'Brandon',
                    'age'  => '26',
                    'pets' => [
                        'cats' => [
                            'name' => 'Simon',
                            'age'  => '3',
                        ],
                    ],
                ],
                [
                    'name' => 'Brenda',
                    'age'  => '23',
                    'pets' => [
                        'fishes' => [
                            'name' => 'Nemo',
                            'age'  => '1',
                        ],
                    ],
                ],
            ],
        ];
        $this->request->setGlobal('post', $post);

        $this->assertSame($expected, $this->request->fetchGlobal('post', 'people', FILTER_VALIDATE_INT));
    }

    public function testFetchGlobalFiltersWithValues(): void
    {
        $expected = [
            'address' => [
                'street'  => false,
                'zipcode' => 91210,
            ],
            'people' => [
                [
                    'name' => false,
                    'age'  => 26,
                    'pets' => [
                        'cats' => [
                            'name' => false,
                            'age'  => 3,
                        ],
                    ],
                ],
                [
                    'name' => false,
                    'age'  => 23,
                    'pets' => [
                        'fishes' => [
                            'name' => false,
                            'age'  => 1,
                        ],
                    ],
                ],
            ],
        ];
        $post = [
            'foo'     => 'bar',
            'number'  => '5',
            'address' => [
                'street'  => 'Beverly Hills',
                'zipcode' => '91210',
            ],
            'people' => [
                [
                    'name' => 'Brandon',
                    'age'  => '26',
                    'pets' => [
                        'cats' => [
                            'name' => 'Simon',
                            'age'  => '3',
                        ],
                    ],
                ],
                [
                    'name' => 'Brenda',
                    'age'  => '23',
                    'pets' => [
                        'fishes' => [
                            'name' => 'Nemo',
                            'age'  => '1',
                        ],
                    ],
                ],
            ],
        ];
        $this->request->setGlobal('post', $post);

        $this->assertSame($expected, $this->request->fetchGlobal('post', ['address', 'people'], FILTER_VALIDATE_INT));
    }

    public function testFetchGlobalFiltersWithArrayChildElement(): void
    {
        $expected = [
            'name' => false,
            'age'  => 26,
            'pets' => [
                'cats' => [
                    'name' => false,
                    'age'  => 3,
                ],
            ],
        ];
        $post = [
            'foo'     => 'bar',
            'number'  => '5',
            'address' => [
                'street'  => 'Beverly Hills',
                'zipcode' => '91210',
            ],
            'people' => [
                [
                    'name' => 'Brandon',
                    'age'  => '26',
                    'pets' => [
                        'cats' => [
                            'name' => 'Simon',
                            'age'  => '3',
                        ],
                    ],
                ],
                [
                    'name' => 'Brenda',
                    'age'  => '23',
                    'pets' => [
                        'fishes' => [
                            'name' => 'Nemo',
                            'age'  => '1',
                        ],
                    ],
                ],
            ],
        ];
        $this->request->setGlobal('post', $post);

        $this->assertSame($expected, $this->request->fetchGlobal('post', 'people[0]', FILTER_VALIDATE_INT));
    }

    public function testGetIPAddressDefault(): void
    {
        $this->assertSame('0.0.0.0', $this->request->getIPAddress());
    }

    public function testGetIPAddressNormal(): void
    {
        $expected = '123.123.123.123';
        service('superglobals')->setServer('REMOTE_ADDR', $expected);
        $this->request = new Request(new App());
        $ipAddress     = $this->request->getIPAddress();
        $this->assertSame($expected, $ipAddress);
        // call a second time to exercise the initial conditional block in getIPAddress()
        $this->assertSame($expected, $this->request->getIPAddress());
    }

    /**
     * @param array<string, string>    $proxyIPs
     * @param list<string>|string|null $forwardedFor
     */
    #[DataProvider('provideGetIPAddressThruProxy')]
    public function testGetIPAddressThruProxy(
        string $expected,
        string $remoteAddr,
        array $proxyIPs,
        array|string|null $forwardedFor,
        string $header = 'X-Forwarded-For',
    ): void {
        service('superglobals')->setServer('REMOTE_ADDR', $remoteAddr);

        if ($forwardedFor !== null) {
            service('superglobals')->setServer('HTTP_' . strtoupper(str_replace('-', '_', $header)), $forwardedFor);
        }

        $config           = new App();
        $config->proxyIPs = $proxyIPs;
        Factories::injectMock('config', App::class, $config);
        $this->request = new Request();
        $this->request->populateHeaders();

        $this->assertSame($expected, $this->request->getIPAddress());
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2: array<string, string>, 3: list<string>|string|null, 4?: string}>
     */
    public static function provideGetIPAddressThruProxy(): iterable
    {
        yield from [
            'attacker supplied prefix' => [
                '203.0.113.195',
                '10.0.1.200',
                ['10.0.1.200' => 'X-Forwarded-For'],
                '127.0.0.1, 203.0.113.195',
            ],
            'multiple trusted proxies' => [
                '203.0.113.195',
                '10.0.1.200',
                ['10.0.1.200' => 'X-Forwarded-For', '192.168.5.0/24' => 'X-Forwarded-For'],
                '127.0.0.1, 203.0.113.195, 192.168.5.21',
            ],
            'mixed IPv4 and IPv6 proxies' => [
                '2001:db8:1::123',
                '10.0.1.200',
                ['10.0.1.200' => 'X-Forwarded-For', '2001:db8:2::/48' => 'X-Forwarded-For'],
                '127.0.0.1, 2001:db8:1::123, 2001:db8:2::5',
            ],
            'IPv6 connection peer with IPv4 proxy' => [
                '203.0.113.195',
                '2001:db8:2::5',
                ['2001:db8:2::/48' => 'X-Forwarded-For', '192.168.5.0/24' => 'X-Forwarded-For'],
                '127.0.0.1, 203.0.113.195, 192.168.5.21',
            ],
            'untrusted intermediate proxy' => [
                '192.168.5.21',
                '10.0.1.200',
                ['10.0.1.200' => 'X-Forwarded-For'],
                '127.0.0.1, 203.0.113.195, 192.168.5.21',
            ],
            'untrusted connection peer with valid header' => [
                '203.0.113.195',
                '203.0.113.195',
                ['10.0.1.200' => 'X-Forwarded-For'],
                '127.0.0.1, 192.168.5.21',
            ],
            'no trusted proxies' => [
                '203.0.113.195',
                '203.0.113.195',
                [],
                '127.0.0.1, 192.168.5.21',
            ],
            'whitespace around chain entries' => [
                '203.0.113.195',
                '10.0.1.200',
                ['10.0.1.200' => 'X-Forwarded-For', '192.168.5.0/24' => 'X-Forwarded-For'],
                "127.0.0.1,\t203.0.113.195 \t, 192.168.5.21\t",
            ],
            'invalid attacker supplied prefix' => [
                '203.0.113.195',
                '10.0.1.200',
                ['10.0.1.200' => 'X-Forwarded-For'],
                'unknown, 203.0.113.195',
            ],
            'empty attacker supplied prefix' => [
                '203.0.113.195',
                '10.0.1.200',
                ['10.0.1.200' => 'X-Forwarded-For'],
                ', 203.0.113.195',
            ],
            'all addresses trusted' => [
                '192.168.5.21',
                '10.0.1.200',
                ['10.0.1.200' => 'X-Forwarded-For', '192.168.5.0/24' => 'X-Forwarded-For'],
                '192.168.5.21, 192.168.5.22',
            ],
            'single address also matches trusted proxy' => [
                '192.168.5.21',
                '10.0.1.200',
                ['10.0.1.200' => 'X-Forwarded-For', '192.168.5.0/24' => 'X-Real-IP'],
                '192.168.5.21',
            ],
            'proxy trusted for a different header' => [
                '192.168.5.21',
                '10.0.1.200',
                ['10.0.1.200' => 'X-Forwarded-For', '192.168.5.0/24' => 'X-Real-IP'],
                '127.0.0.1, 192.168.5.21',
            ],
            'case insensitive configured header names' => [
                '203.0.113.195',
                '10.0.1.200',
                ['10.0.1.200' => 'x-forwarded-for', '192.168.5.0/24' => 'X-FORWARDED-FOR'],
                '127.0.0.1, 203.0.113.195, 192.168.5.21',
            ],
            'custom client IP header' => [
                '203.0.113.195',
                '10.0.1.200',
                ['10.0.1.200' => 'Client-IP'],
                '203.0.113.195',
                'Client-IP',
            ],
            'custom header chain' => [
                '203.0.113.195',
                '10.0.1.200',
                ['10.0.1.200' => 'Client-IP', '192.168.5.0/24' => 'Client-IP'],
                '127.0.0.1, 203.0.113.195, 192.168.5.21',
                'Client-IP',
            ],
            'missing header' => [
                '10.0.1.200',
                '10.0.1.200',
                ['10.0.1.200' => 'X-Forwarded-For'],
                null,
            ],
            'header represented as an array' => [
                '203.0.113.195',
                '10.0.1.200',
                ['10.0.1.200' => 'X-Forwarded-For', '192.168.5.0/24' => 'X-Forwarded-For'],
                ['127.0.0.1, 203.0.113.195', '192.168.5.21'],
            ],
            'single element header array' => [
                '203.0.113.195',
                '10.0.1.200',
                ['10.0.1.200' => 'X-Forwarded-For'],
                ['203.0.113.195'],
            ],
            'trusted proxy IP' => [
                '123.123.123.123',
                '10.0.1.200',
                ['10.0.1.200' => 'X-Forwarded-For', '192.168.5.0/24' => 'X-Forwarded-For'],
                '123.123.123.123',
            ],
            'invalid spoofed address' => [
                '10.0.1.200',
                '10.0.1.200',
                ['10.0.1.200' => 'X-Forwarded-For', '192.168.5.0/24' => 'X-Forwarded-For'],
                '123.456.23.123',
            ],
            'not whitelisted proxy IP' => [
                '10.10.1.200',
                '10.10.1.200',
                ['10.0.1.200' => 'X-Forwarded-For', '192.168.5.0/24' => 'X-Forwarded-For'],
                '123.456.23.123',
            ],
            'trusted subnet' => [
                '123.123.123.123',
                '192.168.5.21',
                ['192.168.5.0/24' => 'X-Forwarded-For'],
                '123.123.123.123',
            ],
            'out of trusted subnet' => [
                '192.168.5.21',
                '192.168.5.21',
                ['192.168.5.0/28' => 'X-Forwarded-For'],
                '123.123.123.123',
            ],
            'trusted IPv6 proxy IP' => [
                '123.123.123.123',
                '2001:db8::2:1',
                ['2001:db8::2:1' => 'X-Forwarded-For'],
                '123.123.123.123',
            ],
            'trusted IPv6 subnet' => [
                '123.123.123.123',
                '2001:db8::2:1',
                ['2001:db8::/32' => 'X-Forwarded-For'],
                '123.123.123.123',
            ],
            'out of trusted IPv6 subnet' => [
                '2001:db9::2:1',
                '2001:db9::2:1',
                ['2001:db8::/32' => 'X-Forwarded-For'],
                '123.123.123.123',
            ],
            'proxy entry IP version mismatch' => [
                '192.168.5.21',
                '192.168.5.21',
                ['2001:db8::/32' => 'X-Forwarded-For'],
                '123.123.123.123',
            ],
            'invalid proxy IP string' => [
                '10.0.1.200',
                '10.0.1.200',
                ['not an ip' => 'X-Forwarded-For'],
                '123.123.123.123',
            ],
            'invalid proxy CIDR mask' => [
                '192.168.5.21',
                '192.168.5.21',
                ['192.168.5.0/foo' => 'X-Forwarded-For'],
                '123.123.123.123',
            ],
            'empty proxy CIDR mask' => [
                '192.168.5.21',
                '192.168.5.21',
                ['192.168.5.0/' => 'X-Forwarded-For'],
                '123.123.123.123',
            ],
            'negative proxy CIDR mask' => [
                '192.168.5.21',
                '192.168.5.21',
                ['192.168.5.0/-1' => 'X-Forwarded-For'],
                '123.123.123.123',
            ],
            'out of range IPv4 proxy CIDR mask' => [
                '192.168.5.21',
                '192.168.5.21',
                ['192.168.5.0/33' => 'X-Forwarded-For'],
                '123.123.123.123',
            ],
            'out of range IPv6 proxy CIDR mask' => [
                '2001:db8::2:1',
                '2001:db8::2:1',
                ['2001:db8::/129' => 'X-Forwarded-For'],
                '123.123.123.123',
            ],
        ];

        foreach (['', 'unknown', '203.0.113.195:4567', '[2001:db8::5]:4567', '123.456.23.123'] as $invalidIP) {
            yield 'invalid rightmost entry: ' . $invalidIP => [
                '10.0.1.200',
                '10.0.1.200',
                ['10.0.1.200' => 'X-Forwarded-For'],
                '127.0.0.1, ' . $invalidIP,
            ];

            yield 'invalid intermediate entry: ' . $invalidIP => [
                '10.0.1.200',
                '10.0.1.200',
                ['10.0.1.200' => 'X-Forwarded-For', '192.168.5.0/24' => 'X-Forwarded-For'],
                '127.0.0.1, ' . $invalidIP . ', 192.168.5.21',
            ];
        }

        foreach (['', " \t", []] as $index => $emptyHeader) {
            yield 'empty header: ' . $index => [
                '10.0.1.200',
                '10.0.1.200',
                ['10.0.1.200' => 'X-Forwarded-For'],
                $emptyHeader,
            ];
        }

        foreach (['X-Real-IP', 'CF-Connecting-IP'] as $header) {
            foreach (['203.0.113.195', '2001:db8:1::123'] as $clientIP) {
                yield $header . ' from a trusted proxy: ' . $clientIP => [
                    $clientIP,
                    '10.0.1.200',
                    ['10.0.1.200' => $header],
                    $clientIP,
                    $header,
                ];
            }

            yield $header . ' from an untrusted peer' => [
                '203.0.113.195',
                '203.0.113.195',
                ['10.0.1.200' => $header],
                '127.0.0.1',
                $header,
            ];

            yield $header . ' not configured for the proxy' => [
                '10.0.1.200',
                '10.0.1.200',
                ['10.0.1.200' => 'X-Forwarded-For'],
                '127.0.0.1',
                $header,
            ];

            yield $header . ' with an invalid address' => [
                '10.0.1.200',
                '10.0.1.200',
                ['10.0.1.200' => $header],
                '203.0.113.195:4567',
                $header,
            ];
        }
    }

    #[DataProvider('provideGetIPAddressUsesConfiguredSingleAddressHeader')]
    public function testGetIPAddressUsesConfiguredSingleAddressHeader(string $header): void
    {
        service('superglobals')
            ->setServer('REMOTE_ADDR', '10.0.1.200')
            ->setServer('HTTP_X_FORWARDED_FOR', '127.0.0.1');

        $config           = new App();
        $config->proxyIPs = ['10.0.1.200' => $header];
        $request          = new Request($config);
        $request->populateHeaders();
        $request->setHeader($header, '203.0.113.195');

        $this->assertSame('203.0.113.195', $request->getIPAddress());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideGetIPAddressUsesConfiguredSingleAddressHeader(): iterable
    {
        yield 'nginx' => ['X-Real-IP'];

        yield 'Cloudflare' => ['CF-Connecting-IP'];
    }

    public function testGetIPAddressRejectsMultipleHeaderObjects(): void
    {
        service('superglobals')->setServer('REMOTE_ADDR', '10.0.1.200');

        $config           = new App();
        $config->proxyIPs = ['10.0.1.200' => 'X-Forwarded-For'];
        $request          = new Request($config);
        $request->addHeader('X-Forwarded-For', '127.0.0.1');
        $request->addHeader('X-Forwarded-For', '203.0.113.195');

        $this->assertSame('10.0.1.200', $request->getIPAddress());
    }

    public function testGetIPAddressCacheIsSpecificToEachRequest(): void
    {
        $config           = new App();
        $config->proxyIPs = ['10.0.1.200' => 'X-Forwarded-For'];

        service('superglobals')
            ->setServer('REMOTE_ADDR', '10.0.1.200')
            ->setServer('HTTP_X_FORWARDED_FOR', '127.0.0.1, 203.0.113.195');

        $firstRequest = new Request($config);
        $firstRequest->populateHeaders();

        $this->assertSame('203.0.113.195', $firstRequest->getIPAddress());

        service('superglobals')->setServer('HTTP_X_FORWARDED_FOR', '127.0.0.1, 203.0.113.196');

        $nextRequest = new Request($config);
        $nextRequest->populateHeaders();

        $this->assertSame('203.0.113.196', $nextRequest->getIPAddress());
        $this->assertSame('203.0.113.195', $firstRequest->getIPAddress());
    }

    // FIXME getIPAddress should have more testing, to 100% code coverage

    public function testMethodReturnsRightStuff(): void
    {
        // Defaults method to GET now.
        $this->assertSame('GET', $this->request->getMethod());
    }
}
