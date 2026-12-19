<?php

declare(strict_types=1);

use ChernegaSergiy\Gtk4Builder\Process;
use ChernegaSergiy\Gtk4Builder\ProcessException;

test('process: capture returns stdout without shell interpretation', function (): void {
    assertSame('$HOME; echo pwned', Process::capture(['printf', '%s', '$HOME; echo pwned']));
});

test('process: environment variables and cwd are applied', function (): void {
    $dir = tempDir();
    assertSame('bar', Process::capture(['sh', '-c', 'printf %s "$FOO"'], null, ['FOO' => 'bar']));
    assertSame(realpath($dir), Process::capture(['pwd', '-P'], $dir));
});

test('process: non-zero exit raises ProcessException', function (): void {
    assertThrows(ProcessException::class, fn () => Process::capture(['false']), 'exit code 1');
});

test('process: missing tool raises a readable error', function (): void {
    assertThrows(ProcessException::class, fn () => Process::run(['definitely-not-a-tool-xyz']), 'not found');
});

test('process: which() finds binaries', function (): void {
    assertTrue(Process::which('sh') !== null);
    assertSame(null, Process::which('definitely-not-a-tool-xyz'));
});
