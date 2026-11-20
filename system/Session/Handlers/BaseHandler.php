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

namespace CodeIgniter\Session\Handlers;

use CodeIgniter\Cookie\Cookie;
use Config\Cookie as CookieConfig;
use Config\Session as SessionConfig;
use Override;
use Psr\Log\LoggerAwareTrait;
use SessionHandlerInterface;
use SessionUpdateTimestampHandlerInterface;

/**
 * Base class for session handling.
 */
abstract class BaseHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    use LoggerAwareTrait;

    /**
     * The Data fingerprint.
     *
     * @var string
     */
    protected $fingerprint;

    /**
     * Lock placeholder.
     *
     * @var bool|string
     */
    protected $lock = false;

    /**
     * Cookie prefix.
     *
     * The Config\Cookie::$prefix setting is completely ignored.
     * See https://codeigniter.com/user_guide/libraries/sessions.html#session-preferences
     *
     * @var string
     */
    protected $cookiePrefix = '';

    /**
     * Cookie domain.
     *
     * @var string
     */
    protected $cookieDomain = '';

    /**
     * Cookie path.
     *
     * @var string
     */
    protected $cookiePath = '/';

    /**
     * Cookie secure?
     *
     * @var bool
     */
    protected $cookieSecure = false;

    /**
     * Cookie SameSite setting.
     *
     * @var ''|'Lax'|'None'|'Strict'
     */
    protected string $cookieSameSite = '';

    /**
     * Cookie name to use.
     *
     * @var string
     */
    protected $cookieName;

    /**
     * Match IP addresses for cookies?
     *
     * @var bool
     */
    protected $matchIP = false;

    /**
     * Current session ID.
     *
     * @var string|null
     */
    protected $sessionID;

    /**
     * The 'save path' for the session
     * varies between.
     *
     * @var array<string, mixed>|string
     */
    protected $savePath;

    /**
     * User's IP address.
     *
     * @var string
     */
    protected $ipAddress;

    public function __construct(SessionConfig $config, string $ipAddress)
    {
        // Store Session configurations
        $this->cookieName = $config->cookieName;
        $this->matchIP    = $config->matchIP;
        $this->savePath   = $config->savePath;

        $cookie = config(CookieConfig::class);

        // Session cookies have no prefix.
        $this->cookieDomain   = $cookie->domain;
        $this->cookiePath     = $cookie->path;
        $this->cookieSecure   = $cookie->secure;
        $this->cookieSameSite = $cookie->samesite;

        $this->ipAddress = $ipAddress;
    }

    /**
     * Preserve the previous behavior for custom handlers.
     */
    #[Override]
    public function validateId(string $id): bool
    {
        return true;
    }

    #[Override]
    public function updateTimestamp(string $id, string $data): bool
    {
        return $this->write($id, $data);
    }

    /**
     * Generates a session ID of 32 hexadecimal characters, as enforced by `Session::configure()`.
     */
    public function create_sid(): string
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * Internal method to force removal of a cookie by the client
     * when session_destroy() is called.
     */
    protected function destroyCookie(): bool
    {
        $samesite = $this->cookieSameSite === ''
            ? Cookie::SAMESITE_LAX
            : ucfirst(strtolower($this->cookieSameSite));

        return setcookie(
            $this->cookieName,
            '',
            [
                'expires'  => 1,
                'path'     => $this->cookiePath,
                'domain'   => $this->cookieDomain,
                'secure'   => $this->cookieSecure,
                'httponly' => true,
                'samesite' => $samesite,
            ],
        );
    }

    /**
     * A dummy method allowing drivers with no locking functionality
     * (databases other than PostgreSQL and MySQL) to act as if they
     * do acquire a lock.
     */
    protected function lockSession(string $sessionID): bool
    {
        $this->lock = true;

        return true;
    }

    /**
     * Releases the lock, if any.
     */
    protected function releaseLock(): bool
    {
        $this->lock = false;

        return true;
    }

    /**
     * Drivers other than the 'files' one don't (need to) use the
     * session.save_path INI setting, but that leads to confusing
     * error messages emitted by PHP when open() or write() fail,
     * as the message contains session.save_path ...
     *
     * To work around the problem, the drivers will call this method
     * so that the INI is set just in time for the error message to
     * be properly generated.
     */
    protected function fail(): bool
    {
        ini_set('session.save_path', $this->savePath);

        return false;
    }
}
