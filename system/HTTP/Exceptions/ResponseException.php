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

namespace CodeIgniter\HTTP\Exceptions;

use CodeIgniter\Exceptions\RuntimeException;
use CodeIgniter\HTTP\ResponsableInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Override;

/**
 * Only a `pre_system` listener can trigger an immediate send by throwing this exception.
 * If a controller or filter throws it, the framework catches it as a
 * ResponsableInterface and processes the response normally.
 */
final class ResponseException extends RuntimeException implements ResponsableInterface
{
    public function __construct(private readonly ResponseInterface $response)
    {
        parent::__construct('The request was ended with a response.');
    }

    #[Override]
    public function getResponse(): ResponseInterface
    {
        return $this->response;
    }
}
