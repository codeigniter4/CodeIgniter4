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

use CodeIgniter\Cookie\Cookie;
use CodeIgniter\Exceptions\InvalidArgumentException;
use CodeIgniter\Exceptions\LogicException;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\Method;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\I18n\Time;
use CodeIgniter\Security\Exceptions\SecurityException;
use CodeIgniter\Session\SessionInterface;
use Config\Cookie as CookieConfig;
use Config\Security as SecurityConfig;
use JsonException;
use Override;
use Psr\Log\LoggerInterface;
use SensitiveParameter;

/**
 * Provides methods that help protect your site against
 * Cross-Site Request Forgery attacks.
 */
class Security implements SecurityInterface
{
    public const CSRF_PROTECTION_COOKIE          = 'cookie';
    public const CSRF_PROTECTION_SESSION         = 'session';
    private const string FETCH_METADATA_ALLOW    = 'allow';
    private const string FETCH_METADATA_FALLBACK = 'fallback';
    private const string FETCH_METADATA_REJECT   = 'reject';

    /**
     * CSRF hash length in bytes.
     */
    protected const CSRF_HASH_BYTES = 16;

    /**
     * CSRF hash length in hexadecimal characters.
     */
    protected const CSRF_HASH_HEX = self::CSRF_HASH_BYTES * 2;

    /**
     * CSRF Hash (without randomization)
     *
     * Random hash for Cross Site Request Forgery protection.
     *
     * @var string|null
     */
    protected $hash;

    /**
     * @var Cookie
     *
     * @deprecated v4.8.0 Use service('response')->getCookie() instead.
     */
    protected $cookie;

    /**
     * CSRF Cookie Name (with Prefix)
     *
     * Cookie name for Cross Site Request Forgery protection.
     *
     * @var string
     */
    protected $cookieName = 'csrf_cookie_name';

    /**
     * CSRF Cookie Name without Prefix
     */
    private ?string $rawCookieName = null;

    private ?SessionInterface $session = null;

    /**
     * CSRF Hash in Request Cookie
     *
     * The cookie value is always CSRF hash (without randomization) even if
     * $tokenRandomize is true.
     */
    private ?string $hashInCookie = null;

    private readonly LoggerInterface $logger;

    public function __construct(protected SecurityConfig $config, ?LoggerInterface $logger = null)
    {
        $this->logger        = $logger ?? service('logger');
        $this->rawCookieName = $config->cookieName;

        if ($this->isCsrfCookie()) {
            $this->configureCookie(config(CookieConfig::class));
        } else {
            $this->configureSession();
        }

        $hashInCookie       = service('request')->getCookie($this->cookieName);
        $this->hashInCookie = is_string($hashInCookie) ? $hashInCookie : null;

        $this->restoreHash();

        if ($this->hash === null) {
            $this->generateHash();
        }
    }

    #[Override]
    public function verify(RequestInterface $request): static
    {
        $method = strtoupper($request->getMethod());

        // Protect POST, PUT, DELETE, PATCH requests only
        if (! in_array($method, [Method::POST, Method::PUT, Method::DELETE, Method::PATCH], true)) {
            return $this;
        }

        assert($request instanceof IncomingRequest);

        $decision = $this->fetchMetadataDecision($request);

        if ($decision === self::FETCH_METADATA_ALLOW) {
            $this->removeTokenInRequest($request);

            $this->logger->info('CSRF Fetch Metadata verified.');

            return $this;
        }

        if ($decision === self::FETCH_METADATA_REJECT) {
            throw SecurityException::forDisallowedAction();
        }

        $this->verifyToken($request);

        return $this;
    }

    private function verifyToken(IncomingRequest $request): void
    {
        $postedToken = $this->getPostedToken($request);

        try {
            $token = $postedToken !== null && $this->config->tokenRandomize
                ? $this->derandomize($postedToken)
                : $postedToken;
        } catch (InvalidArgumentException) {
            $token = null;
        }

        if (! isset($token, $this->hash) || ! hash_equals($this->hash, $token)) {
            throw SecurityException::forDisallowedAction();
        }

        $this->removeTokenInRequest($request);

        if ($this->config->regenerate) {
            $this->generateHash();
        }

        $this->logger->info('CSRF token verified.');
    }

    #[Override]
    public function getHash(): ?string
    {
        return $this->config->tokenRandomize && isset($this->hash)
            ? $this->randomize($this->hash)
            : $this->hash;
    }

    #[Override]
    public function getTokenName(): string
    {
        return $this->config->tokenName;
    }

    #[Override]
    public function getHeaderName(): string
    {
        return $this->config->headerName;
    }

    #[Override]
    public function getCookieName(): string
    {
        return $this->config->cookieName;
    }

    #[Override]
    public function shouldRedirect(): bool
    {
        return $this->config->redirect;
    }

    public function shouldUseFetchMetadata(): bool
    {
        return $this->config->csrfFetchMetadata ?? false; // @phpstan-ignore nullCoalesce.initializedProperty
    }

    /**
     * @phpstan-assert string $this->hash
     */
    public function generateHash(): string
    {
        $this->hash = bin2hex(random_bytes(static::CSRF_HASH_BYTES));

        if ($this->isCsrfCookie()) {
            $this->saveHashInCookie();
        } else {
            $this->saveHashInSession();
        }

        return $this->hash;
    }

    /**
     * Randomize hash to avoid BREACH attacks.
     */
    protected function randomize(#[SensitiveParameter] string $hash): string
    {
        $keyBinary  = random_bytes(static::CSRF_HASH_BYTES);
        $hashBinary = hex2bin($hash);

        if ($hashBinary === false) {
            throw new LogicException('$hash is invalid: ' . $hash);
        }

        return bin2hex(($hashBinary ^ $keyBinary) . $keyBinary);
    }

    /**
     * Derandomize the token.
     *
     * @throws InvalidArgumentException
     */
    protected function derandomize(#[SensitiveParameter] string $token): string
    {
        // The token should be in the format of `randomizedHash` + `key`,
        // where both `randomizedHash` and `key` are hex strings of length CSRF_HASH_HEX.
        if (strlen($token) !== self::CSRF_HASH_HEX * 2) {
            throw new InvalidArgumentException('Invalid CSRF token.');
        }

        $keyBinary  = hex2bin(substr($token, -self::CSRF_HASH_HEX));
        $hashBinary = hex2bin(substr($token, 0, self::CSRF_HASH_HEX));

        if ($hashBinary === false || $keyBinary === false) {
            throw new InvalidArgumentException('Invalid CSRF token.');
        }

        return bin2hex($hashBinary ^ $keyBinary);
    }

    private function isCsrfCookie(): bool
    {
        return $this->config->csrfProtection === self::CSRF_PROTECTION_COOKIE;
    }

    /**
     * @return self::FETCH_METADATA_*
     */
    private function fetchMetadataDecision(IncomingRequest $request): string
    {
        if (! $this->shouldUseFetchMetadata()) {
            return self::FETCH_METADATA_FALLBACK;
        }

        $fetchSite = strtolower($request->getHeaderLine('Sec-Fetch-Site'));

        if ($fetchSite === 'same-origin') {
            return self::FETCH_METADATA_ALLOW;
        }

        if ($fetchSite === 'cross-site') {
            return self::FETCH_METADATA_REJECT;
        }

        if ($fetchSite === 'same-site') {
            return ($this->config->csrfFetchMetadataRejectSameSite ?? false) // @phpstan-ignore nullCoalesce.initializedProperty
                ? self::FETCH_METADATA_REJECT
                : self::FETCH_METADATA_FALLBACK;
        }

        return self::FETCH_METADATA_FALLBACK;
    }

    /**
     * @phpstan-assert SessionInterface $this->session
     */
    private function configureSession(): void
    {
        $this->session = service('session');
    }

    private function configureCookie(CookieConfig $cookie): void
    {
        $this->cookieName = $cookie->prefix . $this->rawCookieName;

        Cookie::setDefaults($cookie);
    }

    /**
     * Remove token in POST, JSON, or form-encoded data to prevent it from being accidentally leaked.
     */
    private function removeTokenInRequest(IncomingRequest $request): void
    {
        $superglobals = service('superglobals');
        $tokenName    = $this->config->tokenName;

        // If the token is found in POST data, we can safely remove it.
        if (is_string($superglobals->post($tokenName))) {
            $superglobals->unsetPost($tokenName);
            $request->setGlobal('post', $superglobals->getPostArray());

            return;
        }

        $body = $request->getBody() ?? '';

        if ($body === '') {
            return;
        }

        // If the token is found in JSON data, we can safely remove it.
        try {
            $json = json_decode($body, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            // The body is not valid JSON - check for form-encoded data.
            parse_str($body, $result);

            if (! array_key_exists($tokenName, $result)) {
                return;
            }

            unset($result[$tokenName]);
            $request->setBody(http_build_query($result));

            return;
        }

        // Valid JSON never falls through to form-encoded processing.
        if (is_object($json) && property_exists($json, $tokenName)) {
            unset($json->{$tokenName});
            $request->setBody(json_encode($json));
        }
    }

    private function getPostedToken(IncomingRequest $request): ?string
    {
        $tokenName  = $this->config->tokenName;
        $headerName = $this->config->headerName;

        // 1. Check POST data first.
        $token = $request->getPost($tokenName);

        if ($this->isNonEmptyTokenString($token)) {
            return $token;
        }

        // 2. Check header data next.
        if ($request->hasHeader($headerName)) {
            $token = $request->header($headerName)->getValue();

            if ($this->isNonEmptyTokenString($token)) {
                return $token;
            }
        }

        // 3. Finally, check the raw input data for JSON or form-encoded data.
        $body = $request->getBody() ?? '';

        if ($body === '') {
            return null;
        }

        // 3a. Check if a JSON payload exists and contains the token.
        try {
            $json = json_decode($body, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $json = null;
        }

        if (is_object($json) && property_exists($json, $tokenName)) {
            $token = $json->{$tokenName};

            if ($this->isNonEmptyTokenString($token)) {
                return $token;
            }
        }

        // 3b. Check if form-encoded data exists and contains the token.
        parse_str($body, $result);
        $token = $result[$tokenName] ?? null;

        if ($this->isNonEmptyTokenString($token)) {
            return $token;
        }

        return null;
    }

    /**
     * @phpstan-assert-if-true non-empty-string $token
     */
    private function isNonEmptyTokenString(#[SensitiveParameter] mixed $token): bool
    {
        return is_string($token) && $token !== '';
    }

    /**
     * Restore hash from Session or Cookie
     */
    private function restoreHash(): void
    {
        if ($this->isCsrfCookie()) {
            $this->hash = $this->isHashInCookie() ? $this->hashInCookie : null;

            return;
        }

        $tokenName = $this->config->tokenName;

        if ($this->session instanceof SessionInterface && $this->session->has($tokenName)) {
            $this->hash = $this->session->get($tokenName);
        }
    }

    private function isHashInCookie(): bool
    {
        if ($this->hashInCookie === null) {
            return false;
        }

        if (strlen($this->hashInCookie) !== self::CSRF_HASH_HEX) {
            return false;
        }

        return ctype_xdigit($this->hashInCookie);
    }

    private function saveHashInCookie(): void
    {
        $expires = $this->config->expires === 0 ? 0 : Time::now()->getTimestamp() + $this->config->expires;

        $cookie = new Cookie(
            $this->rawCookieName,
            $this->hash,
            compact('expires'),
        );

        service('response')->setCookie($cookie);

        // For backward compatibility, we also set the cookie value to $this->cookie property.
        // @todo v4.8.0 Remove $this->cookie property and its usages.
        $this->cookie = $cookie;
    }

    private function saveHashInSession(): void
    {
        assert($this->session instanceof SessionInterface);
        $this->session->set($this->config->tokenName, $this->hash);
    }
}
