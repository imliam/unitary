<?php

declare(strict_types=1);

/**
 * The data refresh scripts, run against a copy of the repository layout so
 * the real resources/ are never touched, with downloads faked by a stream
 * wrapper (no network).
 */
function updateScriptSandbox(string $script, string $resources): string
{
    $root = dirname(__DIR__, 2);
    $sandbox = sys_get_temp_dir().'/unitary-update-'.bin2hex(random_bytes(6));

    mkdir($sandbox.'/bin', 0o700, true);
    mkdir($sandbox.'/vendor', 0o700, true);
    mkdir($sandbox.'/resources/'.$resources, 0o700, true);
    copy($root.'/bin/'.$script, $sandbox.'/bin/'.$script);
    file_put_contents($sandbox.'/vendor/autoload.php', '<?php return require '.var_export($root.'/vendor/autoload.php', true).';');

    foreach (glob($root.'/resources/'.$resources.'/*.php') ?: [] as $file) {
        copy($file, $sandbox.'/resources/'.$resources.'/'.basename($file));
    }

    // Every https:// download returns the same error page.
    file_put_contents($sandbox.'/fake-https.php', <<<'PHP'
        <?php
        final class FakeHttps
        {
            public $context;
            private int $position = 0;
            private string $body = "<!DOCTYPE html><html><body>503 Service Unavailable</body></html>";
            public function stream_open($path, $mode, $options, &$opened): bool { return true; }
            public function stream_read(int $count): string { $chunk = substr($this->body, $this->position, $count); $this->position += strlen($chunk); return $chunk; }
            public function stream_eof(): bool { return $this->position >= strlen($this->body); }
            public function stream_stat(): array { return []; }
            public function stream_set_option(int $option, int $arg1, ?int $arg2): bool { return false; }
        }
        stream_wrapper_unregister('https');
        stream_wrapper_register('https', FakeHttps::class);
        PHP);

    return $sandbox;
}

/**
 * @return array{code: int, changed: list<string>, output: string}
 */
function runUpdateScript(string $sandbox, string $script, string $resources, string $argument = ''): array
{
    $before = [];

    foreach (glob($sandbox.'/resources/'.$resources.'/*.php') ?: [] as $file) {
        $before[basename($file)] = (string) file_get_contents($file);
    }

    exec(sprintf(
        '%s -d auto_prepend_file=%s %s %s 2>&1',
        escapeshellarg(PHP_BINARY),
        escapeshellarg($sandbox.'/fake-https.php'),
        escapeshellarg($sandbox.'/bin/'.$script),
        $argument === '' ? '' : escapeshellarg($argument),
    ), $output, $code);

    $changed = [];

    foreach ($before as $name => $contents) {
        if ((string) file_get_contents($sandbox.'/resources/'.$resources.'/'.$name) !== $contents) {
            $changed[$name] = $name;
        }
    }

    exec('rm -rf '.escapeshellarg($sandbox));

    return ['code' => $code, 'changed' => array_values($changed), 'output' => implode("\n", $output)];
}

it('refuses to overwrite the inflation data with an empty download', function () {
    $sandbox = updateScriptSandbox('update-inflation-data.php', 'inflation');
    $result = runUpdateScript($sandbox, 'update-inflation-data.php', 'inflation');

    expect($result['code'])->not->toBe(0)
        ->and($result['changed'])->toBe([])
        ->and($result['output'])->toContain('no annual figures and no monthly figures');
})->skipOnWindows();

it('refuses to overwrite the CLDR data from a page that is not units.xml', function () {
    $sandbox = updateScriptSandbox('update-cldr-data.php', 'cldr');
    file_put_contents($sandbox.'/units.xml', '<?xml version="1.0"?><supplementalData><version number="0"/></supplementalData>');
    $result = runUpdateScript($sandbox, 'update-cldr-data.php', 'cldr', $sandbox.'/units.xml');

    expect($result['code'])->not->toBe(0)
        ->and($result['changed'])->toBe([])
        ->and($result['output'])->toContain('No unit preferences found');
})->skipOnWindows();
