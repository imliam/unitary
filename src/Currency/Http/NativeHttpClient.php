<?php

declare(strict_types=1);

namespace Unitary\Currency\Http;

use Unitary\Exceptions\ExchangeRateUnavailableException;
use Unitary\Exceptions\InvalidArgumentException;

/**
 * Dependency-free HTTP GET using PHP's stream wrappers.
 *
 * Error messages never include credentials: query parameters like app_id and
 * key are masked (see Redactor).
 */
final readonly class NativeHttpClient implements HttpClient
{
    /**
     * @param  float  $timeout  seconds to wait for the connection and for each read
     */
    public function __construct(private float $timeout = 10.0)
    {
        if (! is_finite($timeout) || $timeout <= 0) {
            throw new InvalidArgumentException('The HTTP timeout must be a positive number of seconds');
        }
    }

    public function get(string $url, array $headers = []): string
    {
        $headers += ['Accept' => 'application/json, text/xml;q=0.9, */*;q=0.8', 'User-Agent' => 'unitary-php'];
        $headerLines = [];

        foreach ($headers as $name => $value) {
            $headerLines[] = "{$name}: {$value}";
        }

        $context = stream_context_create(['http' => [
            'method' => 'GET',
            'header' => implode("\r\n", $headerLines),
            'timeout' => $this->timeout,
            'ignore_errors' => true,
        ]]);

        // Capture the warning rather than letting it reach error handlers and logs:
        // it repeats the URL, credentials and all.
        $error = null;
        set_error_handler(function (int $level, string $message) use (&$error): bool {
            $error = $message;

            return true;
        });

        try {
            $body = file_get_contents($url, false, $context);
        } finally {
            restore_error_handler();
        }

        // PHP 8.4+ has http_get_last_response_headers(); older versions only fill
        // in the magic $http_response_header local (deprecated as of PHP 8.5).
        $responseHeaders = function_exists('http_get_last_response_headers')
            ? (http_get_last_response_headers() ?? [])
            // @phpstan-ignore nullCoalesce.variable (undefined when no response arrived)
            : ($http_response_header ?? []);

        if ($body === false) {
            throw ExchangeRateUnavailableException::fetchFailed(
                Redactor::redact($url),
                Redactor::redact($error ?? 'request failed'),
            );
        }

        $status = self::status($responseHeaders);

        if ($status !== 0 && ($status < 200 || $status >= 300)) {
            throw ExchangeRateUnavailableException::fetchFailed(Redactor::redact($url), "HTTP {$status}");
        }

        return $body;
    }

    /**
     * The final status code from raw response headers, or 0 when there is none
     * (e.g. a file:// URL).
     *
     * @internal
     *
     * @param  array<array-key, mixed>  $headers
     */
    public static function status(array $headers): int
    {
        $status = 0;

        foreach ($headers as $header) {
            if (is_string($header) && preg_match('#^HTTP/\S+\s+(\d{3})#', $header, $matches)) {
                $status = (int) $matches[1]; // the last status line wins after redirects
            }
        }

        return $status;
    }
}
