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

namespace CodeIgniter\Security;

use CodeIgniter\Config\Factories;
use CodeIgniter\Config\Services;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\Method;
use CodeIgniter\HTTP\SiteURI;
use CodeIgniter\HTTP\UserAgent;
use CodeIgniter\Security\Exceptions\SecurityException;
use CodeIgniter\Superglobals;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\Mock\MockAppConfig;
use CodeIgniter\Test\Mock\MockSecurity;
use Config\Security as SecurityConfig;
use Override;
use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\LoggerInterface;

/**
 * @internal
 */
#[BackupGlobals(true)]
#[Group('Others')]
final class SecurityTest extends CIUnitTestCase
{
    private const string CORRECT_CSRF_HASH = '8b9218a55906f9dcc1dc263dce7f005a';
    private const string INVALID_CSRF_HASH = '8b9218a55906f9dcc1dc263dce7f005b';

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->resetServices();

        // Ensure that POST and COOKIE superglobals are reset for each test to prevent cross-test pollution.
        Services::injectMock('superglobals', new Superglobals(post: [], cookie: []));
    }

    private static function createMockSecurity(SecurityConfig $config = new SecurityConfig()): MockSecurity
    {
        return new MockSecurity($config);
    }

    private static function createIncomingRequest(): IncomingRequest
    {
        $config = new MockAppConfig();

        return new IncomingRequest($config, new SiteURI($config), null, new UserAgent());
    }

    public function testBasicConfigIsSaved(): void
    {
        $security = $this->createMockSecurity();

        $hash = $security->getHash();

        $this->assertSame(32, strlen($hash));
        $this->assertSame('csrf_test_name', $security->getTokenName());
    }

    public function testHashIsReadFromCookie(): void
    {
        service('superglobals')->setCookie('csrf_cookie_name', self::CORRECT_CSRF_HASH);

        $security = $this->createMockSecurity();

        $this->assertSame(self::CORRECT_CSRF_HASH, $security->getHash());
    }

    public function testGetHashSetsCookieWhenGetWithoutCsrfCookie(): void
    {
        $security = $this->createMockSecurity();

        service('superglobals')->setServer('REQUEST_METHOD', 'GET');

        $security->verify($this->createIncomingRequest());

        $cookie = service('response')->getCookie('csrf_cookie_name');
        $this->assertSame($security->getHash(), $cookie->getValue());
    }

    public function testGetHashReturnsCsrfCookieWhenGetWithCsrfCookie(): void
    {
        service('superglobals')
            ->setServer('REQUEST_METHOD', 'GET')
            ->setCookie('csrf_cookie_name', self::CORRECT_CSRF_HASH);

        $security = $this->createMockSecurity();

        $security->verify($this->createIncomingRequest());

        $this->assertSame(self::CORRECT_CSRF_HASH, $security->getHash());
    }

    public function testCsrfVerifyQueryReturnsSelf(): void
    {
        service('superglobals')->setServer('REQUEST_METHOD', Method::QUERY);

        $security = $this->createMockSecurity();
        $request  = $this->createIncomingRequest();

        $this->assertSame($security, $security->verify($request));
    }

    public function testCsrfVerifyPostThrowsExceptionOnNoMatch(): void
    {
        service('superglobals')
            ->setServer('REQUEST_METHOD', 'POST')
            ->setPost('csrf_test_name', self::CORRECT_CSRF_HASH)
            ->setCookie('csrf_cookie_name', self::INVALID_CSRF_HASH);

        $security = $this->createMockSecurity();
        $request  = $this->createIncomingRequest();

        $this->expectException(SecurityException::class);
        $security->verify($request);
    }

    #[DataProvider('provideCsrfVerifyNonUppercaseMethodRejectsMissingToken')]
    public function testCsrfVerifyNonUppercaseMethodRejectsMissingToken(string $method): void
    {
        service('superglobals')->setServer('REQUEST_METHOD', $method);

        $security = $this->createMockSecurity();
        $request  = $this->createIncomingRequest();

        $this->assertSame($method, $request->getMethod());
        $this->expectException(SecurityException::class);
        $security->verify($request);
    }

    /**
     * @return iterable<array{string}>
     */
    public static function provideCsrfVerifyNonUppercaseMethodRejectsMissingToken(): iterable
    {
        yield ['post'];

        yield ['pOsT'];

        yield ['put'];

        yield ['patch'];

        yield ['delete'];
    }

    public function testCsrfVerifyNonUppercaseMethodAcceptsValidToken(): void
    {
        service('superglobals')
            ->setServer('REQUEST_METHOD', 'pOsT')
            ->setCookie('csrf_cookie_name', self::CORRECT_CSRF_HASH);

        $security = $this->createMockSecurity();
        $request  = $this->createIncomingRequest();
        $request->setHeader('X-CSRF-TOKEN', self::CORRECT_CSRF_HASH);

        $this->assertSame($security, $security->verify($request));
    }

    public function testCsrfVerifyPostReturnsSelfOnMatch(): void
    {
        service('superglobals')
            ->setServer('REQUEST_METHOD', 'POST')
            ->setPost('foo', 'bar')
            ->setPost('csrf_test_name', self::CORRECT_CSRF_HASH)
            ->setCookie('csrf_cookie_name', self::CORRECT_CSRF_HASH);

        $security = $this->createMockSecurity();
        $request  = $this->createIncomingRequest();

        $this->assertInstanceOf(Security::class, $security->verify($request));
        $this->assertLogged('info', 'CSRF token verified.');

        $this->assertCount(1, service('superglobals')->getPostArray());
    }

    public function testCsrfVerifyHeaderThrowsExceptionOnNoMatch(): void
    {
        service('superglobals')
            ->setServer('REQUEST_METHOD', 'POST')
            ->setCookie('csrf_cookie_name', self::INVALID_CSRF_HASH);

        $security = $this->createMockSecurity();
        $request  = $this->createIncomingRequest();

        $request->setHeader('X-CSRF-TOKEN', self::CORRECT_CSRF_HASH);

        $this->expectException(SecurityException::class);
        $security->verify($request);
    }

    public function testCsrfVerifyHeaderReturnsSelfOnMatch(): void
    {
        service('superglobals')
            ->setServer('REQUEST_METHOD', 'POST')
            ->setPost('foo', 'bar')
            ->setCookie('csrf_cookie_name', self::CORRECT_CSRF_HASH);

        $security = $this->createMockSecurity();
        $request  = $this->createIncomingRequest();

        $request->setHeader('X-CSRF-TOKEN', self::CORRECT_CSRF_HASH);

        $this->assertInstanceOf(Security::class, $security->verify($request));
        $this->assertLogged('info', 'CSRF token verified.');

        $this->assertSame(['foo' => 'bar'], service('superglobals')->getPostArray());
    }

    public function testCsrfVerifyJsonThrowsExceptionOnNoMatch(): void
    {
        service('superglobals')
            ->setServer('REQUEST_METHOD', 'POST')
            ->setCookie('csrf_cookie_name', self::INVALID_CSRF_HASH);

        $security = $this->createMockSecurity();
        $request  = $this->createIncomingRequest();

        $request->setBody(
            '{"csrf_test_name":"' . self::CORRECT_CSRF_HASH . '"}',
        );

        $this->expectException(SecurityException::class);
        $security->verify($request);
    }

    public function testCsrfVerifyJsonReturnsSelfOnMatch(): void
    {
        service('superglobals')
            ->setServer('REQUEST_METHOD', 'POST')
            ->setCookie('csrf_cookie_name', self::CORRECT_CSRF_HASH);

        $security = $this->createMockSecurity();
        $request  = $this->createIncomingRequest();

        $request->setBody(
            '{"csrf_test_name":"' . self::CORRECT_CSRF_HASH . '","foo":"bar"}',
        );

        $this->assertInstanceOf(Security::class, $security->verify($request));
        $this->assertLogged('info', 'CSRF token verified.');

        $this->assertSame('{"foo":"bar"}', $request->getBody());
    }

    public function testCsrfVerifyHeaderWithJsonBodyPreservesBody(): void
    {
        service('superglobals')
            ->setServer('REQUEST_METHOD', 'POST')
            ->setCookie('csrf_cookie_name', self::CORRECT_CSRF_HASH);

        $security = $this->createMockSecurity();
        $request  = $this->createIncomingRequest();
        $body     = '{"foo":"bar"}';

        $request->setHeader('X-CSRF-TOKEN', self::CORRECT_CSRF_HASH);
        $request->setBody($body);

        $this->assertInstanceOf(Security::class, $security->verify($request));
        $this->assertSame($body, $request->getBody());
    }

    public function testCsrfVerifyHeaderWithJsonBodyStripsTokenFromBody(): void
    {
        service('superglobals')
            ->setServer('REQUEST_METHOD', 'POST')
            ->setCookie('csrf_cookie_name', self::CORRECT_CSRF_HASH);

        $security = $this->createMockSecurity();
        $request  = $this->createIncomingRequest();

        $request->setHeader('X-CSRF-TOKEN', self::CORRECT_CSRF_HASH);
        $request->setBody('{"csrf_test_name":"' . self::CORRECT_CSRF_HASH . '","foo":"bar"}');

        $this->assertInstanceOf(Security::class, $security->verify($request));
        $this->assertSame('{"foo":"bar"}', $request->getBody());
    }

    public function testCsrfVerifyFetchMetadataSameOriginReturnsSelf(): void
    {
        service('superglobals')->setServer('REQUEST_METHOD', 'POST');

        $security = $this->createMockSecurity();
        $request  = $this->createIncomingRequest()->setHeader('Sec-Fetch-Site', 'same-origin');

        $this->assertInstanceOf(Security::class, $security->verify($request));
        $this->assertLogged('info', 'CSRF Fetch Metadata verified.');
    }

    public function testCsrfVerifyFetchMetadataRemovesTokenButDoesNotRegenerate(): void
    {
        service('superglobals')
            ->setServer('REQUEST_METHOD', 'POST')
            ->setPost('foo', 'bar')
            ->setPost('csrf_test_name', self::CORRECT_CSRF_HASH)
            ->setCookie('csrf_cookie_name', self::CORRECT_CSRF_HASH);

        $security = $this->createMockSecurity();
        $request  = $this->createIncomingRequest()->setHeader('Sec-Fetch-Site', 'same-origin');

        $oldHash = $security->getHash();
        $security->verify($request);
        $newHash = $security->getHash();

        $this->assertSame($oldHash, $newHash);
        $this->assertSame(['foo' => 'bar'], service('superglobals')->getPostArray());
    }

    public function testCsrfVerifyFetchMetadataPreservesRawBodyWithoutToken(): void
    {
        service('superglobals')->setServer('REQUEST_METHOD', 'POST');

        $security = $this->createMockSecurity();
        $request  = $this->createIncomingRequest()
            ->setHeader('Sec-Fetch-Site', 'same-origin')
            ->setBody('<payload><value>unchanged</value></payload>');

        $security->verify($request);

        $this->assertSame('<payload><value>unchanged</value></payload>', $request->getBody());
    }

    public function testCsrfVerifyFetchMetadataSameSiteFallsBackToTokenByDefault(): void
    {
        service('superglobals')
            ->setServer('REQUEST_METHOD', 'POST')
            ->setPost('csrf_test_name', self::CORRECT_CSRF_HASH)
            ->setCookie('csrf_cookie_name', self::CORRECT_CSRF_HASH);

        $security = $this->createMockSecurity();
        $request  = $this->createIncomingRequest()->setHeader('Sec-Fetch-Site', 'same-site');

        $this->assertInstanceOf(Security::class, $security->verify($request));
        $this->assertLogged('info', 'CSRF token verified.');
    }

    #[DataProvider('provideCsrfVerifyFetchMetadataSameSiteFallsBackToTokenFailureByDefault')]
    public function testCsrfVerifyFetchMetadataSameSiteFallsBackToTokenFailureByDefault(?string $token, ?string $cookie): void
    {
        service('superglobals')->setServer('REQUEST_METHOD', 'POST');

        if ($token !== null) {
            service('superglobals')->setPost('csrf_test_name', $token);
        }

        if ($cookie !== null) {
            service('superglobals')->setCookie('csrf_cookie_name', $cookie);
        }

        $security = $this->createMockSecurity();
        $request  = $this->createIncomingRequest()->setHeader('Sec-Fetch-Site', 'same-site');

        $this->expectException(SecurityException::class);
        $security->verify($request);
    }

    /**
     * @return iterable<string, array{string|null, string|null}>
     */
    public static function provideCsrfVerifyFetchMetadataSameSiteFallsBackToTokenFailureByDefault(): iterable
    {
        yield 'missing' => [null, null];

        yield 'invalid' => [self::INVALID_CSRF_HASH, self::CORRECT_CSRF_HASH];
    }

    public function testCsrfVerifyFetchMetadataSameSiteThrowsExceptionWhenRejected(): void
    {
        service('superglobals')
            ->setServer('REQUEST_METHOD', 'POST')
            ->setPost('csrf_test_name', self::CORRECT_CSRF_HASH)
            ->setCookie('csrf_cookie_name', self::CORRECT_CSRF_HASH);

        $config                                  = new SecurityConfig();
        $config->csrfFetchMetadataRejectSameSite = true;
        $security                                = $this->createMockSecurity($config);
        $request                                 = $this->createIncomingRequest()->setHeader('Sec-Fetch-Site', 'same-site');

        $this->expectException(SecurityException::class);
        $security->verify($request);
    }

    public function testCsrfVerifyFetchMetadataCrossSiteThrowsExceptionEvenWithValidToken(): void
    {
        service('superglobals')
            ->setServer('REQUEST_METHOD', 'POST')
            ->setPost('csrf_test_name', self::CORRECT_CSRF_HASH)
            ->setCookie('csrf_cookie_name', self::CORRECT_CSRF_HASH);

        $security = $this->createMockSecurity();
        $request  = $this->createIncomingRequest()->setHeader('Sec-Fetch-Site', 'cross-site');

        $this->expectException(SecurityException::class);
        $security->verify($request);
    }

    #[DataProvider('provideCsrfVerifyFetchMetadataFallsBackToToken')]
    public function testCsrfVerifyFetchMetadataFallsBackToToken(?string $fetchSite): void
    {
        service('superglobals')
            ->setServer('REQUEST_METHOD', 'POST')
            ->setPost('csrf_test_name', self::CORRECT_CSRF_HASH)
            ->setCookie('csrf_cookie_name', self::CORRECT_CSRF_HASH);

        $security = $this->createMockSecurity();
        $request  = $this->createIncomingRequest();

        if ($fetchSite !== null) {
            $request->setHeader('Sec-Fetch-Site', $fetchSite);
        }

        $this->assertInstanceOf(Security::class, $security->verify($request));
        $this->assertLogged('info', 'CSRF token verified.');
    }

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function provideCsrfVerifyFetchMetadataFallsBackToToken(): iterable
    {
        yield 'missing' => [null];

        yield 'none' => ['none'];

        yield 'unknown' => ['future-value'];
    }

    public function testCsrfVerifyTokenOnlyIgnoresFetchMetadata(): void
    {
        service('superglobals')
            ->setServer('REQUEST_METHOD', 'POST')
            ->setPost('csrf_test_name', self::CORRECT_CSRF_HASH)
            ->setCookie('csrf_cookie_name', self::CORRECT_CSRF_HASH);

        $config                    = new SecurityConfig();
        $config->csrfFetchMetadata = false;
        $security                  = $this->createMockSecurity($config);
        $request                   = $this->createIncomingRequest()->setHeader('Sec-Fetch-Site', 'cross-site');

        $this->assertInstanceOf(Security::class, $security->verify($request));
        $this->assertLogged('info', 'CSRF token verified.');
    }

    public function testCsrfVerifyMissingFetchMetadataConfigFallsBackToTokenOnly(): void
    {
        service('superglobals')
            ->setServer('REQUEST_METHOD', 'POST')
            ->setPost('csrf_test_name', self::CORRECT_CSRF_HASH)
            ->setCookie('csrf_cookie_name', self::CORRECT_CSRF_HASH);

        $config = new SecurityConfig();
        unset($config->csrfFetchMetadata);

        $security = $this->createMockSecurity($config);
        $request  = $this->createIncomingRequest()->setHeader('Sec-Fetch-Site', 'cross-site');

        $this->assertInstanceOf(Security::class, $security->verify($request));
        $this->assertLogged('info', 'CSRF token verified.');
    }

    #[DataProvider('provideCsrfVerifyPreservesNonObjectJsonBody')]
    public function testCsrfVerifyPreservesNonObjectJsonBody(string $body): void
    {
        service('superglobals')
            ->setServer('REQUEST_METHOD', 'POST')
            ->setCookie('csrf_cookie_name', self::CORRECT_CSRF_HASH);

        $security = $this->createMockSecurity();
        $request  = $this->createIncomingRequest();

        $request->setHeader('X-CSRF-TOKEN', self::CORRECT_CSRF_HASH);
        $request->setBody($body);

        $this->assertInstanceOf(Security::class, $security->verify($request));
        $this->assertSame($body, $request->getBody());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideCsrfVerifyPreservesNonObjectJsonBody(): iterable
    {
        yield 'JSON array' => ['[{"foo":"bar"}]'];

        yield 'JSON array of scalars' => ['[1, 2, 3]'];

        yield 'JSON number' => ['123'];

        yield 'JSON boolean' => ['true'];

        yield 'JSON null' => ['null'];

        yield 'JSON string' => ['"foo"'];
    }

    public function testCsrfVerifyPutBodyThrowsExceptionOnNoMatch(): void
    {
        service('superglobals')
            ->setServer('REQUEST_METHOD', 'PUT')
            ->setCookie('csrf_cookie_name', self::INVALID_CSRF_HASH);

        $security = $this->createMockSecurity();
        $request  = $this->createIncomingRequest();

        $request->setBody(
            'csrf_test_name=' . self::CORRECT_CSRF_HASH,
        );

        $this->expectException(SecurityException::class);
        $security->verify($request);
    }

    public function testCsrfVerifyPutBodyReturnsSelfOnMatch(): void
    {
        service('superglobals')
            ->setServer('REQUEST_METHOD', 'PUT')
            ->setCookie('csrf_cookie_name', self::CORRECT_CSRF_HASH);

        $security = $this->createMockSecurity();
        $request  = $this->createIncomingRequest();

        $request->setBody(
            'csrf_test_name=' . self::CORRECT_CSRF_HASH . '&foo=bar',
        );

        $this->assertInstanceOf(Security::class, $security->verify($request));
        $this->assertLogged('info', 'CSRF token verified.');

        $this->assertSame('foo=bar', $request->getBody());
    }

    public function testRegenerateWithFalseSecurityRegenerateProperty(): void
    {
        service('superglobals')
            ->setServer('REQUEST_METHOD', 'POST')
            ->setPost('csrf_test_name', self::CORRECT_CSRF_HASH)
            ->setCookie('csrf_cookie_name', self::CORRECT_CSRF_HASH);

        $config             = new SecurityConfig();
        $config->regenerate = false;
        Factories::injectMock('config', 'Security', $config);

        $security = new MockSecurity($config);
        $request  = $this->createIncomingRequest();

        $oldHash = $security->getHash();
        $security->verify($request);
        $newHash = $security->getHash();

        $this->assertSame($oldHash, $newHash);
    }

    public function testRegenerateWithFalseSecurityRegeneratePropertyManually(): void
    {
        service('superglobals')
            ->setServer('REQUEST_METHOD', 'POST')
            ->setPost('csrf_test_name', self::CORRECT_CSRF_HASH)
            ->setCookie('csrf_cookie_name', self::CORRECT_CSRF_HASH);

        $config             = new SecurityConfig();
        $config->regenerate = false;
        Factories::injectMock('config', 'Security', $config);

        $security = $this->createMockSecurity($config);
        $request  = $this->createIncomingRequest();

        $oldHash = $security->getHash();
        $security->verify($request);
        $security->generateHash();
        $newHash = $security->getHash();

        $this->assertNotSame($oldHash, $newHash);
    }

    public function testRegenerateWithTrueSecurityRegenerateProperty(): void
    {
        service('superglobals')
            ->setServer('REQUEST_METHOD', 'POST')
            ->setPost('csrf_test_name', self::CORRECT_CSRF_HASH)
            ->setCookie('csrf_cookie_name', self::CORRECT_CSRF_HASH);

        $config             = new SecurityConfig();
        $config->regenerate = true;
        Factories::injectMock('config', 'Security', $config);

        $security = $this->createMockSecurity($config);
        $request  = $this->createIncomingRequest();

        $oldHash = $security->getHash();
        $security->verify($request);
        $newHash = $security->getHash();

        $this->assertNotSame($oldHash, $newHash);
    }

    public function testGetters(): void
    {
        $security = $this->createMockSecurity();

        $this->assertSame(32, strlen($security->getHash()));
        $this->assertSame('csrf_test_name', $security->getTokenName());
        $this->assertSame('X-CSRF-TOKEN', $security->getHeaderName());
        $this->assertSame('csrf_cookie_name', $security->getCookieName());
        $this->assertFalse($security->shouldRedirect());
    }

    public function testGetPostedTokenReturnsTokenFromPost(): void
    {
        service('superglobals')->setPost('csrf_test_name', self::CORRECT_CSRF_HASH);
        $request = $this->createIncomingRequest();
        $method  = self::getPrivateMethodInvoker($this->createMockSecurity(), 'getPostedToken');

        $this->assertSame(self::CORRECT_CSRF_HASH, $method($request));
    }

    public function testGetPostedTokenReturnsTokenFromHeader(): void
    {
        $request = $this->createIncomingRequest()->setHeader('X-CSRF-TOKEN', self::CORRECT_CSRF_HASH);
        $method  = self::getPrivateMethodInvoker($this->createMockSecurity(), 'getPostedToken');

        $this->assertSame(self::CORRECT_CSRF_HASH, $method($request));
    }

    public function testGetPostedTokenReturnsTokenFromJsonBody(): void
    {
        $jsonBody = json_encode(['csrf_test_name' => self::CORRECT_CSRF_HASH]);
        $request  = $this->createIncomingRequest()->setBody($jsonBody);
        $method   = self::getPrivateMethodInvoker($this->createMockSecurity(), 'getPostedToken');

        $this->assertSame(self::CORRECT_CSRF_HASH, $method($request));
    }

    public function testGetPostedTokenReturnsTokenFromFormBody(): void
    {
        $formBody = 'csrf_test_name=' . self::CORRECT_CSRF_HASH;
        $request  = $this->createIncomingRequest()->setBody($formBody);
        $method   = self::getPrivateMethodInvoker($this->createMockSecurity(), 'getPostedToken');

        $this->assertSame(self::CORRECT_CSRF_HASH, $method($request));
    }

    #[DataProvider('provideGetPostedTokenReturnsNullForInvalidInputs')]
    public function testGetPostedTokenReturnsNullForInvalidInputs(IncomingRequest $request): void
    {
        $getPostedToken = self::getPrivateMethodInvoker($this->createMockSecurity(), 'getPostedToken');

        $this->assertNull($getPostedToken($request));
    }

    /**
     * @return iterable<string, array{IncomingRequest}>
     */
    public static function provideGetPostedTokenReturnsNullForInvalidInputs(): iterable
    {
        yield 'empty_post' => [self::createIncomingRequest()];

        yield 'invalid_post_data' => [self::createIncomingRequest()->setGlobal('post', ['csrf_test_name' => ['invalid' => 'data']])];

        yield 'empty_header' => [self::createIncomingRequest()->setHeader('X-CSRF-TOKEN', '')];

        yield 'invalid_json_data' => [self::createIncomingRequest()->setBody(json_encode(['csrf_test_name' => ['invalid' => 'data']]))];

        yield 'invalid_json' => [self::createIncomingRequest()->setBody('{invalid json}')];

        yield 'missing_token_in_body' => [self::createIncomingRequest()->setBody('other=value&another=test')];

        yield 'invalid_form_data' => [self::createIncomingRequest()->setBody('csrf_test_name[]=invalid')];
    }

    public function testVerifyLogsThroughInjectedLogger(): void
    {
        service('superglobals')
            ->setServer('REQUEST_METHOD', 'POST')
            ->setPost('csrf_test_name', self::CORRECT_CSRF_HASH)
            ->setCookie('csrf_cookie_name', self::CORRECT_CSRF_HASH);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('info')->with('CSRF token verified.');

        $security = new MockSecurity(new SecurityConfig(), $logger);

        $security->verify($this->createIncomingRequest());
    }

    public function testConstructorHandlesArrayCookieWithoutTypeError(): void
    {
        service('superglobals')
            ->setServer('REQUEST_METHOD', 'GET')
            ->setCookie('csrf_cookie_name', ['malicious' => 'array']);

        $config   = new SecurityConfig();
        $security = new Security($config);

        $this->assertIsString($security->getHash());
        $this->assertSame(32, strlen($security->getHash()));
    }
}
