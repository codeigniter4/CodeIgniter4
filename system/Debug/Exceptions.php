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

namespace CodeIgniter\Debug;

use CodeIgniter\API\ResponseTrait;
use CodeIgniter\Debug\Inspection\Frames;
use CodeIgniter\Debug\Inspection\Inspector;
use CodeIgniter\Exceptions\HasExitCodeInterface;
use CodeIgniter\Exceptions\HTTPExceptionInterface;
use CodeIgniter\HTTP\CLIRequest;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Exceptions as ExceptionsConfig;
use ErrorException;
use Throwable;

/**
 * Exceptions manager
 */
class Exceptions
{
    use ResponseTrait;

    /**
     * Config for debug exceptions.
     *
     * @var ExceptionsConfig
     */
    protected $config;

    /**
     * @var CLIRequest|IncomingRequest|null
     */
    protected $request;

    /**
     * The outgoing response.
     *
     * @var ResponseInterface|null
     */
    protected $response;

    private ?Throwable $exceptionCaughtByExceptionHandler = null;

    public function __construct(ExceptionsConfig $config)
    {
        $this->config = $config;
    }

    /**
     * Responsible for registering the error, exception and shutdown
     * handling of our application.
     *
     * @return void
     */
    public function initialize()
    {
        set_exception_handler($this->exceptionHandler(...));
        set_error_handler($this->errorHandler(...));
        register_shutdown_function($this->shutdownHandler(...));
    }

    /**
     * The callback to be registered to `set_exception_handler()`.
     *
     * @return void
     */
    public function exceptionHandler(Throwable $exception)
    {
        $this->exceptionCaughtByExceptionHandler = $exception;

        [$statusCode, $exitCode] = $this->determineCodes($exception);

        $this->request = service('request');

        if ($this->config->log && ! in_array($statusCode, $this->config->ignoreCodes, true)) {
            $uri = $this->request->getPath() === '' ? '/' : $this->request->getPath();

            log_message('critical', "{exClass}: {message}\n{routeInfo}\nin {exFile} on line {exLine}.\n{trace}", [
                'exClass'   => $exception::class,
                'message'   => $exception->getMessage(),
                'routeInfo' => sprintf('[Method: %s, Route: %s]', $this->request->getMethod(), $uri),
                'exFile'    => clean_path($exception->getFile()), // {file} refers to THIS file
                'exLine'    => $exception->getLine(), // {line} refers to THIS line
                'trace'     => render_backtrace(
                    $exception->getTrace(),
                    $exception->getFile(),
                    $exception->getLine(),
                    $this->config->sensitiveDataInTrace,
                ),
            ]);

            foreach (array_slice((new Inspector($exception))->chain(), 1) as $prevException) {
                log_message('critical', "[Caused by] {exClass}: {message}\nin {exFile} on line {exLine}.\n{trace}", [
                    'exClass' => $prevException::class,
                    'message' => $prevException->getMessage(),
                    'exFile'  => clean_path($prevException->getFile()), // {file} refers to THIS file
                    'exLine'  => $prevException->getLine(), // {line} refers to THIS line
                    'trace'   => render_backtrace(
                        $prevException->getTrace(),
                        $prevException->getFile(),
                        $prevException->getLine(),
                        $this->config->sensitiveDataInTrace,
                    ),
                ]);
            }
        }

        $this->response = service('response');

        $handler = $this->config->handler($statusCode, $exception);
        $handler->handle($exception, $this->request, $this->response, $statusCode, $exitCode);
    }

    /**
     * Clears the state of the previous request in worker mode.
     *
     * @internal
     */
    public function resetForWorkerMode(): void
    {
        $this->config                            = config(ExceptionsConfig::class);
        $this->exceptionCaughtByExceptionHandler = null;
        $this->request                           = null;
        $this->response                          = null;
    }

    /**
     * The callback to be registered to `set_error_handler()`.
     *
     * @return bool
     *
     * @throws ErrorException
     */
    public function errorHandler(int $severity, string $message, ?string $file = null, ?int $line = null)
    {
        if ($this->isDeprecationError($severity)) {
            if ($this->isSessionSidDeprecationError($message) || $this->isSplObjectHashDeprecationError($message, $file)) {
                return $this->handleDeprecationError($message, $file, $line);
            }

            if (! $this->config->logDeprecations || (bool) env('CODEIGNITER_SCREAM_DEPRECATIONS')) {
                throw new ErrorException($message, 0, $severity, $file, $line);
            }

            return $this->handleDeprecationError($message, $file, $line);
        }

        if ((error_reporting() & $severity) !== 0) {
            throw new ErrorException($message, 0, $severity, $file, $line);
        }

        return false; // return false to propagate the error to PHP standard error handler
    }

    /**
     * Checks to see if any errors have happened during shutdown that
     * need to be caught and handle them.
     *
     * @return void
     */
    public function shutdownHandler()
    {
        $error = error_get_last();

        if ($error === null) {
            return;
        }

        ['type' => $type, 'message' => $message, 'file' => $file, 'line' => $line] = $error;

        if (! in_array($type, [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_PARSE], true)) {
            return;
        }

        if ($this->exceptionCaughtByExceptionHandler instanceof Throwable) {
            $previous = $this->exceptionCaughtByExceptionHandler;
            $details  = sprintf("【Previous Exception】\n%s\n%s", $previous::class, $previous->getMessage());
            $message .= "\n" . $details;

            if (defined('SHOW_DEBUG_BACKTRACE') && SHOW_DEBUG_BACKTRACE) {
                $message .= "\n" . implode("\n", Backtrace::lines(Frames::fromException($previous), includeArguments: false));
            } elseif ($this->config->log && ! in_array(ResponseInterface::HTTP_INTERNAL_SERVER_ERROR, $this->config->ignoreCodes, true)) {
                // Keep the previous trace in the log when the rendered error hides backtraces.
                log_message('critical', "{details}\n{trace}", [
                    'details' => $details,
                    'trace'   => implode("\n", Backtrace::lines(Frames::fromException($previous), includeArguments: false)),
                ]);
            }
        }

        $this->exceptionHandler(new ErrorException($message, 0, $type, $file, $line));
    }

    /**
     * Detects the `session.sid_length` and `session.sid_bits_per_character` deprecations in PHP 8.4.
     */
    private function isSessionSidDeprecationError(string $message): bool
    {
        return PHP_VERSION_ID >= 80400 && str_contains($message, 'session.sid_');
    }

    /**
     * Detects the `spl_object_hash()` deprecation in PHP 8.6 raised by `mikey179/vfsstream` and `kint-php/kint`.
     */
    private function isSplObjectHashDeprecationError(string $message, ?string $file = null): bool
    {
        if (! str_contains($message, 'spl_object_hash()')) {
            return false;
        }

        $file = str_replace('\\', '/', $file ?? '');

        return str_contains($file, '/mikey179/vfsstream/')
            // @todo 4.8.0 Remove these checks once Kint v7 is released
            || str_contains($file, '/kint-php/kint/')
            || str_contains($file, '/system/ThirdParty/Kint/');
    }

    /**
     * Determines the HTTP status code and the exit status code for this request.
     *
     * @return array{int, int}
     */
    protected function determineCodes(Throwable $exception): array
    {
        $statusCode = 500;
        $exitStatus = EXIT_ERROR;

        if ($exception instanceof HTTPExceptionInterface) {
            $statusCode = $exception->getCode();
        }

        if ($exception instanceof HasExitCodeInterface) {
            $exitStatus = $exception->getExitCode();
        }

        return [$statusCode, $exitStatus];
    }

    private function isDeprecationError(int $error): bool
    {
        $deprecations = E_DEPRECATED | E_USER_DEPRECATED;

        return ($error & $deprecations) !== 0;
    }

    private function handleDeprecationError(string $message, ?string $file = null, ?int $line = null): true
    {
        // Remove the trace of the error handler.
        $trace = array_slice(debug_backtrace(), 2);

        log_message(
            $this->config->deprecationLogLevel,
            "[DEPRECATED] {message} in {errFile} on line {errLine}.\n{trace}",
            [
                'message' => $message,
                'errFile' => clean_path($file ?? ''),
                'errLine' => $line ?? 0,
                'trace'   => render_backtrace($trace, $file, $line, $this->config->sensitiveDataInTrace),
            ],
        );

        return true;
    }
}
