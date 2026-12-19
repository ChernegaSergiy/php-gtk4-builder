<?php

declare(strict_types=1);

use ChernegaSergiy\Gtk4Builder\ConfigException;
use ChernegaSergiy\Gtk4Builder\PhpSource;

final class PhpSourceTest extends \PHPUnit\Framework\TestCase
{
    public function testPinnedSha256NeedsNoNetwork(): void
    {
        $sha = str_repeat('ab', 32);
        $never = function (string $u): string {
            throw new LogicException('network used');
        };
        $s = PhpSource::resolve(fixtureConfig(), ['php' => ['version' => '8.3.10', 'sha256' => strtoupper($sha)]], $never, $never);
        self::assertSame($sha, $s->sha256);
        self::assertSame('https://www.php.net/distributions/php-8.3.10.tar.xz', $s->url);
    }

    public function testSha256ComesFromPhpNetReleaseMetadata(): void
    {
        $sha = str_repeat('ab', 32);
        $fetch = fn (string $u): string => json_encode(['source' => [
            ['filename' => 'php-8.4.29.tar.gz', 'sha256' => str_repeat('00', 32)],
            ['filename' => 'php-8.4.29.tar.xz', 'sha256' => $sha],
        ]]);
        self::assertSame($sha, PhpSource::resolve(fixtureConfig(), [], $fetch)->sha256);
    }

    public function testFallsBackToHashingTheDownload(): void
    {
        $sha = str_repeat('ab', 32);
        $fetch = fn (string $u): string => 'not json';
        self::assertSame($sha, PhpSource::resolve(fixtureConfig(), [], $fetch, fn (string $u): string => $sha)->sha256);
    }

    public function testValidatesVersionAgainstPhpMinVersion(): void
    {
        $c = fixtureConfig(['php' => ['minVersion' => '8.4']]);
        assertThrows(ConfigException::class, fn () => PhpSource::resolve($c, ['php' => ['version' => '8.3.1', 'sha256' => str_repeat('a', 64)]]), 'older');
        assertThrows(ConfigException::class, fn () => PhpSource::resolve($c, ['php' => ['version' => 'latest']]), 'must look like');
    }
}
