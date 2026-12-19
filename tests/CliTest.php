<?php

declare(strict_types=1);

use ChernegaSergiy\Gtk4Builder\Cli;

function runCli(array $args): array
{
    $out = fopen('php://memory', 'w+');
    $err = fopen('php://memory', 'w+');
    $code = (new Cli($out, $err))->run($args);
    rewind($out);
    rewind($err);

    return [$code, (string) stream_get_contents($out), (string) stream_get_contents($err)];
}

function fixtureProject(): string
{
    $dir = tempDir();
    exec('cp -r ' . escapeshellarg(__DIR__ . '/fixtures/app/.') . ' ' . escapeshellarg($dir));
    file_put_contents("$dir/gtk4-app.json", json_encode([
        'id' => 'org.example.Hello', 'name' => 'Hello', 'version' => '1.0.0',
        'entry' => 'bin/hello', 'include' => ['src'],
    ]));

    return $dir;
}

test('cli: help, version and errors', function (): void {
    [$code, $out] = runCli(['--help']);
    assertSame(0, $code);
    assertContains('Usage: gtk4-build', $out);
    assertContains('gtk4-build 0.1.0', runCli(['-V'])[1]);
    assertSame(1, runCli([])[0]);
    assertContains('Unknown command', runCli(['nope'])[2]);
    assertContains('Unknown option', runCli(['--zzz'])[2]);
    assertContains('not found', runCli(['phar', '-c', '/nonexistent.json'])[2]);
});

test('cli: phar command writes dist/<slug>.phar', function (): void {
    $dir = fixtureProject();
    [$code, $out] = runCli(['phar', "--config=$dir/gtk4-app.json"]);
    assertSame(0, $code);
    assertContains('Built dist/hello.phar', $out);
    assertTrue(is_executable("$dir/dist/hello.phar"));
});
