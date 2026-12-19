<?php

declare(strict_types=1);

use ChernegaSergiy\Gtk4Builder\ConfigException;
use ChernegaSergiy\Gtk4Builder\PhpSource;

$sha = str_repeat('ab', 32);

test('php source: pinned sha256 needs no network', function () use ($sha): void {
    $never = function (string $u): string {
        throw new LogicException('network used');
    };
    $s = PhpSource::resolve(fixtureConfig(), ['php' => ['version' => '8.3.10', 'sha256' => strtoupper($sha)]], $never, $never);
    assertSame($sha, $s->sha256);
    assertSame('https://www.php.net/distributions/php-8.3.10.tar.xz', $s->url);
});

test('php source: sha256 comes from php.net release metadata', function () use ($sha): void {
    $fetch = fn (string $u): string => json_encode(['source' => [
        ['filename' => 'php-8.4.29.tar.gz', 'sha256' => str_repeat('00', 32)],
        ['filename' => 'php-8.4.29.tar.xz', 'sha256' => $sha],
    ]]);
    assertSame($sha, PhpSource::resolve(fixtureConfig(), [], $fetch)->sha256);
});

test('php source: falls back to hashing the download', function () use ($sha): void {
    $fetch = fn (string $u): string => 'not json';
    assertSame($sha, PhpSource::resolve(fixtureConfig(), [], $fetch, fn (string $u): string => $sha)->sha256);
});

test('php source: validates version against php.minVersion', function (): void {
    $c = fixtureConfig(['php' => ['minVersion' => '8.4']]);
    assertThrows(ConfigException::class, fn () => PhpSource::resolve($c, ['php' => ['version' => '8.3.1', 'sha256' => str_repeat('a', 64)]]), 'older');
    assertThrows(ConfigException::class, fn () => PhpSource::resolve($c, ['php' => ['version' => 'latest']]), 'must look like');
});
