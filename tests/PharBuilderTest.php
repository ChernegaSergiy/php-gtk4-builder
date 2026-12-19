<?php

declare(strict_types=1);

use ChernegaSergiy\Gtk4Builder\Config;
use ChernegaSergiy\Gtk4Builder\PharBuilder;
use ChernegaSergiy\Gtk4Builder\Process;

function fixtureConfig(array $extra = []): Config
{
    return Config::fromArray($extra + [
        'id' => 'org.example.Hello', 'name' => 'Hello', 'version' => '1.0.0',
        'entry' => 'bin/hello', 'include' => ['src'],
    ], __DIR__ . '/fixtures/app');
}

test('phar: collect honours include and default excludes', function (): void {
    $files = array_keys((new PharBuilder(fixtureConfig(['include' => ['src', '.git']])))->collect());
    assertSame(['bin/hello', 'src/Greeter.php'], $files);
});

test('phar: missing include and missing entry are reported', function (): void {
    assertThrows(RuntimeException::class, fn () => (new PharBuilder(fixtureConfig(['include' => ['nope']])))->collect(), 'does not exist');
    assertThrows(RuntimeException::class, fn () => (new PharBuilder(fixtureConfig(['entry' => 'bin/none'])))->collect(), 'does not exist');
});

test('phar: built archive is executable and runs the entry', function (): void {
    $dist = tempDir();
    $phar = (new PharBuilder(fixtureConfig()))->build($dist);
    assertSame("$dist/hello.phar", $phar);
    assertTrue(is_executable($phar));
    assertSame('Hello, Ada!', Process::capture([$phar, 'Ada']));
    assertSame(true, !file_exists("$dist/hello.tmp.phar"));
});

test('phar: stub starts with env php shebang', function (): void {
    assertTrue(str_starts_with((new PharBuilder(fixtureConfig()))->stub(), "#!/usr/bin/env php\n<?php"));
});

test('phar: symlink to the phar still runs (RPM layout)', function (): void {
    $dist = tempDir();
    $phar = (new PharBuilder(fixtureConfig()))->build($dist);
    symlink($phar, "$dist/hello-link");
    assertSame('Hello, world!', Process::capture(["$dist/hello-link"]));
});
