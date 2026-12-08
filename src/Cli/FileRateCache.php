<?php

declare(strict_types=1);

namespace Unitary\Cli;

use Unitary\Currency\Cache\RateCache;

/**
 * Keeps fetched rate tables on disk between CLI invocations, in a cache
 * directory only the current user can write to. Failures to read or write
 * are ignored; the worst case is a fresh fetch.
 */
final readonly class FileRateCache implements RateCache
{
    private ?string $directory;

    /**
     * @param  string|null  $directory  Defaults to the user's cache directory (see forEnvironment()).
     */
    public function __construct(?string $directory = null)
    {
        $directory ??= self::defaultDirectory(getenv());
        $this->directory = $directory === null ? null : rtrim($directory, '/\\');
    }

    /**
     * @param  array<string, string>  $env
     */
    public static function forEnvironment(array $env): self
    {
        return new self(self::defaultDirectory($env) ?? '');
    }

    /**
     * $XDG_CACHE_HOME/unitary, else ~/Library/Caches/unitary on macOS,
     * %LOCALAPPDATA%\unitary on Windows, or ~/.cache/unitary. Never the shared
     * temp directory, where anyone could plant rates.
     *
     * @param  array<string, string>  $env
     */
    public static function defaultDirectory(array $env): ?string
    {
        $nonEmpty = fn (string $name): ?string => isset($env[$name]) && $env[$name] !== '' ? $env[$name] : null;

        if (($xdg = $nonEmpty('XDG_CACHE_HOME')) !== null) {
            return $xdg.DIRECTORY_SEPARATOR.'unitary';
        }

        if (PHP_OS_FAMILY === 'Windows') {
            $base = $nonEmpty('LOCALAPPDATA') ?? $nonEmpty('APPDATA');

            return $base === null ? null : $base.DIRECTORY_SEPARATOR.'unitary';
        }

        $home = $nonEmpty('HOME') ?? (function_exists('posix_getpwuid') && function_exists('posix_geteuid') ? (posix_getpwuid(posix_geteuid())['dir'] ?? null) : null);

        if (! is_string($home) || $home === '') {
            return null;
        }

        return PHP_OS_FAMILY === 'Darwin'
            ? $home.'/Library/Caches/unitary'
            : $home.'/.cache/unitary';
    }

    public function get(string $key): ?array
    {
        $directory = $this->directory();
        $path = $directory === null ? null : $this->path($directory, $key);

        if ($path === null || ! is_file($path)) {
            return null;
        }

        if (is_link($path) || ! self::ownedByCurrentUser($path)) {
            return null;
        }

        $contents = @file_get_contents($path);
        $item = $contents === false ? null : json_decode($contents, true);

        if (! is_array($item) || ! is_int($item['expires'] ?? null) || ! is_array($item['value'] ?? null)) {
            // Unreadable or corrupt: drop it so the next fetch replaces it.
            @unlink($path);

            return null;
        }

        return $item['expires'] < time() ? null : $item['value'];
    }

    public function set(string $key, array $value, int $ttl): void
    {
        $directory = $this->directory(create: true);
        $json = json_encode(['expires' => time() + $ttl, 'value' => $value]);

        if ($directory === null || $json === false) {
            return;
        }

        // A unique, unpredictable name in our own directory, then an atomic rename.
        $temporary = @tempnam($directory, 'rates');

        if ($temporary === false || dirname($temporary) !== $directory) {
            if (is_string($temporary)) {
                @unlink($temporary);
            }

            return;
        }

        if (@file_put_contents($temporary, $json) === false || ! @rename($temporary, $this->path($directory, $key))) {
            @unlink($temporary);
        }
    }

    /**
     * The cache directory, if it's safe to use: a real directory owned by the
     * current user that nobody else can write to.
     */
    private function directory(bool $create = false): ?string
    {
        $directory = $this->directory;

        if ($directory === null || $directory === '') {
            return null;
        }

        if ($create && ! is_dir($directory)) {
            $umask = umask(0o077);
            @mkdir($directory, 0o700, true);
            umask($umask);
        }

        if (! is_dir($directory) || is_link($directory) || ! self::ownedByCurrentUser($directory)) {
            return null;
        }

        $permissions = @fileperms($directory);

        if ($permissions !== false && ($permissions & 0o022) !== 0 && ! @chmod($directory, 0o700)) {
            return null;
        }

        clearstatcache(true, $directory);
        $realpath = realpath($directory);

        return $realpath === false ? null : $realpath;
    }

    private static function ownedByCurrentUser(string $path): bool
    {
        if (! function_exists('posix_geteuid')) {
            return true;
        }

        return @fileowner($path) === posix_geteuid();
    }

    private function path(string $directory, string $key): string
    {
        return $directory.DIRECTORY_SEPARATOR.md5($key).'.json';
    }
}
