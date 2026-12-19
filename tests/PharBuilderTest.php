<?php

declare(strict_types=1);

use ChernegaSergiy\Gtk4Builder\Config;
use ChernegaSergiy\Gtk4Builder\PharBuilder;
use ChernegaSergiy\Gtk4Builder\Process;

function fixtureConfig(array $extra = [], ?string $root = null): Config
{
    return Config::fromArray($extra + [
        'id' => 'org.example.Hello', 'name' => 'Hello', 'version' => '1.0.0',
        'entry' => 'bin/hello', 'include' => ['src'],
    ], $root ?? __DIR__ . '/fixtures/app');
}

test('phar: collect honours include and default excludes', function (): void {
    // Git cannot track a nested .git directory, so the fixture creates it at runtime.
    $root = tempDir();
    exec('cp -r ' . escapeshellarg(__DIR__ . '/fixtures/app/.') . ' ' . escapeshellarg($root));
    if (!is_dir("$root/.git")) {
        mkdir("$root/.git");
    }
    file_put_contents("$root/.git/HEAD", 'ref: refs/heads/main');
    $files = array_keys((new PharBuilder(fixtureConfig(['include' => ['src', '.git']], $root)))->collect());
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

test('phar: native resources have real paths and temporary files are cleaned up', function (): void {
    $root = tempDir();
    mkdir("$root/assets");
    file_put_contents("$root/assets/style.css", 'body {}');
    file_put_contents("$root/main.php", '<?php echo realpath(__DIR__ . "/assets/style.css");');
    $config = fixtureConfig(['entry' => 'main.php', 'include' => [], 'resources' => ['assets']], $root);
    $path = Process::capture([(new PharBuilder($config))->build(tempDir())]);
    assertTrue(str_ends_with($path, '/assets/style.css'));
    assertTrue(!file_exists(dirname($path, 2)));
});
