<?php

declare(strict_types=1);

use ChernegaSergiy\Gtk4Builder\PharBuilder;
use ChernegaSergiy\Gtk4Builder\Process;

final class PharBuilderTest extends \PHPUnit\Framework\TestCase
{
    public function testCollectHonoursIncludeAndDefaultExcludes(): void
    {
        // Git cannot track a nested .git directory, so the fixture creates it at runtime.
        $root = tempDir();
        exec('cp -r ' . escapeshellarg(__DIR__ . '/fixtures/app/.') . ' ' . escapeshellarg($root));
        if (!is_dir("$root/.git")) {
            mkdir("$root/.git");
        }
        file_put_contents("$root/.git/HEAD", 'ref: refs/heads/main');
        $files = array_keys((new PharBuilder(fixtureConfig(['include' => ['src', '.git']], $root)))->collect());
        self::assertSame(['bin/hello', 'src/Greeter.php'], $files);
    }

    public function testMissingIncludeAndMissingEntryAreReported(): void
    {
        assertThrows(RuntimeException::class, fn () => (new PharBuilder(fixtureConfig(['include' => ['nope']])))->collect(), 'does not exist');
        assertThrows(RuntimeException::class, fn () => (new PharBuilder(fixtureConfig(['entry' => 'bin/none'])))->collect(), 'does not exist');
    }

    public function testBuiltArchiveIsExecutableAndRunsTheEntry(): void
    {
        $dist = tempDir();
        $phar = (new PharBuilder(fixtureConfig()))->build($dist);
        self::assertSame("$dist/hello.phar", $phar);
        self::assertTrue(is_executable($phar));
        self::assertSame('Hello, Ada!', Process::capture([$phar, 'Ada']));
        self::assertSame(true, !file_exists("$dist/hello.tmp.phar"));
    }

    public function testStubStartsWithEnvPhpShebang(): void
    {
        self::assertTrue(str_starts_with((new PharBuilder(fixtureConfig()))->stub(), "#!/usr/bin/env php\n<?php"));
    }

    public function testSymlinkToThePharStillRunsRPMLayout(): void
    {
        $dist = tempDir();
        $phar = (new PharBuilder(fixtureConfig()))->build($dist);
        symlink($phar, "$dist/hello-link");
        self::assertSame('Hello, world!', Process::capture(["$dist/hello-link"]));
    }

    public function testNativeResourcesHaveRealPathsAndTemporaryFilesAreCleanedUp(): void
    {
        $root = tempDir();
        mkdir("$root/assets");
        file_put_contents("$root/assets/style.css", 'body {}');
        file_put_contents("$root/main.php", '<?php echo realpath(__DIR__ . "/assets/style.css");');
        $config = fixtureConfig(['entry' => 'main.php', 'include' => [], 'resources' => ['assets']], $root);
        $path = Process::capture([(new PharBuilder($config))->build(tempDir())]);
        self::assertTrue(str_ends_with($path, '/assets/style.css'));
        self::assertTrue(!file_exists(dirname($path, 2)));
    }
}
