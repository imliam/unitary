<?php

declare(strict_types=1);

use Unitary\Cli\FileRateCache;

function rateCacheDirectory(): string
{
    return sys_get_temp_dir().'/unitary-cache-test-'.bin2hex(random_bytes(6));
}

function removeRateCacheDirectory(string $directory): void
{
    if (is_link($directory)) {
        unlink($directory);

        return;
    }

    array_map('unlink', glob($directory.'/{,.}[!.]*', GLOB_BRACE) ?: []);
    @rmdir($directory);
}

it('uses a per-user cache directory, never the shared temp directory', function () {
    expect(FileRateCache::defaultDirectory(['XDG_CACHE_HOME' => '/home/me/.cache', 'HOME' => '/home/me']))->toBe('/home/me/.cache/unitary');

    $home = FileRateCache::defaultDirectory(['HOME' => '/home/me']);

    expect($home)->toBe(PHP_OS_FAMILY === 'Darwin' ? '/home/me/Library/Caches/unitary' : '/home/me/.cache/unitary')
        ->and($home)->not->toStartWith(sys_get_temp_dir());
})->skipOnWindows();

it('creates the cache directory private to the user and writes entries atomically', function () {
    $directory = rateCacheDirectory();
    $cache = new FileRateCache($directory.'/nested');

    $cache->set('ecb', ['base' => 'EUR'], 60);

    expect(fileperms($directory.'/nested') & 0o777)->toBe(0o700)
        ->and(array_map('basename', glob($directory.'/nested/{,.}[!.]*', GLOB_BRACE) ?: []))->toBe([md5('ecb').'.json'])
        ->and(fileperms($directory.'/nested/'.md5('ecb').'.json') & 0o077)->toBe(0)
        ->and($cache->get('ecb'))->toBe(['base' => 'EUR']);

    removeRateCacheDirectory($directory.'/nested');
    rmdir($directory);
})->skipOnWindows();

it('locks down a cache directory others can write to', function () {
    $directory = rateCacheDirectory();
    mkdir($directory);
    chmod($directory, 0o777);

    (new FileRateCache($directory))->set('ecb', ['base' => 'EUR'], 60);
    clearstatcache();

    expect(fileperms($directory) & 0o777)->toBe(0o700);

    removeRateCacheDirectory($directory);
})->skipOnWindows();

it('ignores a cache directory that is a symlink', function () {
    $target = rateCacheDirectory();
    $link = rateCacheDirectory();
    mkdir($target, 0o700);
    symlink($target, $link);
    file_put_contents($target.'/'.md5('ecb').'.json', json_encode(['expires' => time() + 3600, 'value' => ['planted' => true]]));

    $cache = new FileRateCache($link);
    $cache->set('frankfurter', ['base' => 'EUR'], 60);

    expect($cache->get('ecb'))->toBeNull()
        ->and(file_exists($target.'/'.md5('frankfurter').'.json'))->toBeFalse();

    removeRateCacheDirectory($link);
    removeRateCacheDirectory($target);
})->skipOnWindows();

it('treats a corrupt or malformed entry as a miss and deletes it', function (string $contents) {
    $directory = rateCacheDirectory();
    $cache = new FileRateCache($directory);
    $cache->set('other', ['base' => 'EUR'], 60);
    $path = $directory.'/'.md5('ecb').'.json';
    file_put_contents($path, $contents);

    expect($cache->get('ecb'))->toBeNull()
        ->and(file_exists($path))->toBeFalse();

    removeRateCacheDirectory($directory);
})->with([
    'not JSON' => ['<html>502 Bad Gateway</html>'],
    'truncated' => ['{"expires":'],
    'no expiry' => ['{"value":{"base":"EUR"}}'],
    'value not a table' => ['{"expires":9999999999,"value":"EUR"}'],
    'a list' => ['[1,2,3]'],
]);
