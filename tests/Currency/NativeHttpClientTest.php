<?php

declare(strict_types=1);

use Unitary\Currency\Http\NativeHttpClient;
use Unitary\Exceptions\ExchangeRateUnavailableException;
use Unitary\Exceptions\InvalidArgumentException;
use Unitary\Exceptions\UnitaryException;

/**
 * Starts `php -S` on a free local port with tests/Currency/Fixtures/http-stub.php
 * (once per process) and returns its base URL. No external network is used.
 */
function localHttpStub(): string
{
    static $url = null;

    if ($url !== null) {
        return $url;
    }

    $probe = stream_socket_server('tcp://127.0.0.1:0');
    $port = (int) substr((string) stream_socket_get_name($probe, false), strrpos((string) stream_socket_get_name($probe, false), ':') + 1);
    fclose($probe);

    $process = proc_open(
        [PHP_BINARY, '-S', "127.0.0.1:{$port}", __DIR__.'/Fixtures/http-stub.php'],
        [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']],
        $pipes,
        null,
        ['PHP_CLI_SERVER_WORKERS' => '2'],
    );

    register_shutdown_function(fn () => is_resource($process) ? proc_terminate($process) : null);

    for ($attempt = 0; $attempt < 100; $attempt++) {
        set_error_handler(fn () => true);
        $socket = fsockopen('127.0.0.1', $port, $errno, $errstr, 0.05);
        restore_error_handler();

        if ($socket !== false) {
            fclose($socket);

            return $url = "http://127.0.0.1:{$port}";
        }

        usleep(20000);
    }

    throw new RuntimeException('The local HTTP stub did not start');
}

it('returns the body of successful responses', function () {
    expect((new NativeHttpClient())->get(localHttpStub().'/status/200'))->toBe('{"status":200}');
});

it('rejects error status codes', function (int $status) {
    expect(fn () => (new NativeHttpClient())->get(localHttpStub()."/status/{$status}"))
        ->toThrow(ExchangeRateUnavailableException::class, "HTTP {$status}");
})->with([404, 500, 503]);

it('reads the final status line from raw headers, as PHP 8.2 and 8.3 provide them', function () {
    expect(NativeHttpClient::status(['HTTP/1.1 301 Moved Permanently', 'Location: /x', 'HTTP/1.1 500 Internal Server Error']))->toBe(500)
        ->and(NativeHttpClient::status(['HTTP/1.0 200 OK', 'Content-Type: text/xml']))->toBe(200)
        ->and(NativeHttpClient::status([]))->toBe(0);
});

it('keeps API keys out of error messages', function () {
    try {
        (new NativeHttpClient(timeout: 1))->get('http://127.0.0.1:1/api/latest.json?show_alternative=0&app_id=SECRET123');
        $this->fail('Expected the request to fail');
    } catch (ExchangeRateUnavailableException $e) {
        expect($e->getMessage())->not->toContain('SECRET123')
            ->and($e->getMessage())->toContain('app_id=[redacted]');
    }

    try {
        (new NativeHttpClient())->get(localHttpStub().'/status/401?app_id=SECRET123&key=OTHER456');
        $this->fail('Expected the request to fail');
    } catch (ExchangeRateUnavailableException $e) {
        expect($e->getMessage())->not->toContain('SECRET123')
            ->and($e->getMessage())->not->toContain('OTHER456')
            ->and($e->getMessage())->toContain('HTTP 401');
    }
});

it('gives up after the timeout', function () {
    $start = microtime(true);

    expect(fn () => (new NativeHttpClient(timeout: 0.5))->get(localHttpStub().'/slow'))
        ->toThrow(ExchangeRateUnavailableException::class)
        ->and(microtime(true) - $start)->toBeLessThan(2.5);
});

it('refuses a timeout that is not positive', function () {
    expect(fn () => new NativeHttpClient(0))->toThrow(InvalidArgumentException::class)
        ->and(new InvalidArgumentException())->toBeInstanceOf(UnitaryException::class);
});
