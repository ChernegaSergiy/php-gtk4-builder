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

final class CliTest extends \PHPUnit\Framework\TestCase
{
    public function testHelpVersionAndErrors(): void
    {
        [$code, $out] = runCli(['--help']);
        self::assertSame(0, $code);
        self::assertStringContainsString('Usage: gtk4-build', $out);
        self::assertStringContainsString('gtk4-build 0.2.0', runCli(['-V'])[1]);
        self::assertSame(1, runCli([])[0]);
        self::assertStringContainsString('Unknown command', runCli(['nope'])[2]);
        self::assertStringContainsString('Unknown option', runCli(['--zzz'])[2]);
        self::assertStringContainsString('not found', runCli(['phar', '-c', '/nonexistent.json'])[2]);
    }

    public function testPharCommandWritesDistSlugPhar(): void
    {
        $dir = fixtureProject();
        [$code, $out] = runCli(['phar', "--config=$dir/gtk4-app.json"]);
        self::assertSame(0, $code);
        self::assertStringContainsString('Built dist/hello.phar', $out);
        self::assertTrue(is_executable("$dir/dist/hello.phar"));
    }
}
