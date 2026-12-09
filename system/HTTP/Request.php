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

use Config\App;
use Override;

/**
 * Representation of an incoming, server-side HTTP request.
 */
class Request extends OutgoingRequest implements RequestInterface
{
    use RequestTrait;

    /**
     * Constructor.
     *
     * @param App $config
     */
    public function __construct($config = null)
    {
        $this->config = $config ?? config(App::class);

        if ($this->method === null || $this->method === '') {
            $this->method = $this->getServer('REQUEST_METHOD') ?? Method::GET;
        }

        if (! $this->uri instanceof URI) {
            $this->uri = new URI();
        }
    }

    /**
     * Sets the request method. Used when spoofing the request.
     *
     * @return $this
     *
     * @deprecated 4.0.5 Use withMethod() instead for immutability
     *
     * @codeCoverageIgnore
     */
    #[Override]
    public function setMethod(string $method): static
    {
        $this->method = $method;

        return $this;
    }

    /**
     * Returns an instance with the specified method.
     *
     * @param string $method
     *
     * @return static
     */
    #[Override]
    public function withMethod($method)
    {
        $request = clone $this;

        $request->method = $method;

        return $request;
    }

    /**
     * Retrieves the URI instance.
     *
     * @return URI
     */
    #[Override]
    public function getUri()
    {
        return $this->uri;
    }
}
